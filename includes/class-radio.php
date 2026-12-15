<?php
/**
 * Radio: playlists of works that have audio, played one after another.
 *
 * A playlist belongs to one person. They can share it so everyone who can see the works can play it. There is also
 * "Everything", a shuffled playlist of every work you can see that has audio. Playing is done in the browser with one
 * audio element; the list, the edits and the sharing are saved through admin-ajax (admin-post is blocked on some hosts).
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Radio {

	const NAME_MAX = 120;
	const ALL_MAX  = 300;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'shared_page' ), 1 );
		add_action( 'wp_ajax_songpress_radio', array( __CLASS__, 'ajax' ) );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_radio' => 1 ), $args ), Songpress_Editor::list_url() );
	}

	/* ---------- data ---------- */

	private static function t( $n ) {
		return Songpress_Install::table( $n );
	}

	/** The playlist behind a public link token, or null. */
	public static function by_token( $tok ) {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9]{24}$/', (string) $tok ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'playlists' ) . ' WHERE share_token = %s', $tok ) ) ?: null; // phpcs:ignore WordPress.DB
	}

	/** Every song in a playlist that has audio, in order, whoever is asking: this is what a link grants. */
	public static function link_tracks( $id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT song_id FROM ' . self::t( 'playlist_songs' ) . ' WHERE playlist_id = %d ORDER BY position ASC, id ASC', (int) $id ) ) as $sid ) { // phpcs:ignore WordPress.DB
			$s = Songpress_Songs::get( (int) $sid );
			if ( $s && '' !== Songpress_Media::audio_url( $s ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'playlists' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function visible( $pl ) {
		return $pl && ( (int) $pl->user_id === get_current_user_id() || (int) $pl->shared );
	}

	public static function can_edit( $pl ) {
		return $pl && ( (int) $pl->user_id === get_current_user_id() || Songpress_Caps::can( 'settings' ) );
	}

	/** Mine first, then the ones other people shared. */
	public static function lists() {
		global $wpdb;
		$uid = get_current_user_id();
		return $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'SELECT p.*, (SELECT COUNT(*) FROM ' . self::t( 'playlist_songs' ) . ' x WHERE x.playlist_id = p.id) AS n FROM ' . self::t( 'playlists' ) . ' p WHERE p.user_id = %d OR p.shared = 1 ORDER BY (p.user_id = %d) DESC, p.name ASC',
			$uid,
			$uid
		) );
	}

	/** Songs in a playlist, in order, that this person may see and that have audio. */
	public static function tracks( $id ) {
		global $wpdb;
		$out  = array();
		$pl   = self::get( $id );
		$viaL = $pl && '' !== (string) $pl->src_token; // a copy of a playlist shared by link keeps all its songs playable
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT song_id FROM ' . self::t( 'playlist_songs' ) . ' WHERE playlist_id = %d ORDER BY position ASC, id ASC', (int) $id ) ) as $sid ) { // phpcs:ignore WordPress.DB
			$s = Songpress_Songs::get( (int) $sid );
			if ( $s && ( $viaL || Songpress_Caps::can_see_song( (int) $s->id ) ) && '' !== Songpress_Media::audio_url( $s ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/** Every released work this person can see that has audio, newest release first. */
	/** The works this person can see, newest release first (up to ALL_MAX). Asked once per page: the lists and the player share it. */
	private static function newest() {
		static $memo = array();
		$uid = Songpress_Caps::can( 'view_all' ) ? 0 : get_current_user_id();
		if ( ! isset( $memo[ $uid ] ) ) {
			$memo[ $uid ] = Songpress_Songs::query( array( 'per_page' => self::ALL_MAX, 'order' => 'release', 'dir' => 'desc', 'user_id' => $uid ) );
		}
		return $memo[ $uid ];
	}

	public static function everything() {
		$res   = self::newest();
		$today = current_time( 'Y-m-d' );
		$out   = array();
		foreach ( $res['rows'] as $s ) {
			$d = trim( (string) $s->release_date );
			if ( '' !== $d && $d <= $today && '' !== Songpress_Media::audio_url( $s ) ) { // released works only, newest first
				$out[] = $s;
			}
		}
		return $out;
	}

	/** The band or act, or the writers' names when the work has none. */
	public static function by( $s ) {
		if ( '' !== trim( (string) $s->artist ) ) { // the band or act on the work
			return (string) $s->artist;
		}
		foreach ( Songpress_Songs::credits( (int) $s->id ) as $c ) {
			if ( in_array( $c->role, array( 'band', 'artist' ), true ) && '' !== trim( (string) $c->name ) ) {
				return (string) $c->name;
			}
		}
		return Songpress_Songs::authors_line( (int) $s->id, 0 ); // no band: the writers
	}

	/* ---------- changes (admin-ajax) ---------- */

	public static function ajax() {
		check_ajax_referer( 'songpress_radio', 'n' );
		if ( ! is_user_logged_in() || ! Songpress_Caps::can_view() ) {
			wp_send_json_error( array( 'msg' => __( 'Not allowed.', 'songpress' ) ), 403 );
		}
		global $wpdb;
		$op   = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$id   = absint( $_POST['id'] ?? 0 );
		$sid  = absint( $_POST['song'] ?? 0 );
		$pl   = $id ? self::get( $id ) : null;
		$pt   = self::t( 'playlists' );
		$st   = self::t( 'playlist_songs' );
		if ( 'create' === $op ) {
			$name = mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) ), 0, self::NAME_MAX );
			if ( '' === $name ) {
				wp_send_json_error( array( 'msg' => __( 'Give the playlist a name.', 'songpress' ) ) );
			}
			$wpdb->insert( $pt, array( 'user_id' => get_current_user_id(), 'name' => $name, 'shared' => 0, 'created_at' => current_time( 'mysql' ) ) );
			$new = (int) $wpdb->insert_id; // read it now: logging the use is another insert, and it would replace this number
			Songpress_Usage::log( 'playlist_new' );
			wp_send_json_success( array( 'id' => $new ) );
		}
		if ( 'save' === $op ) { // keep a playlist someone shared by link, as one of your own
			$src = self::by_token( sanitize_text_field( wp_unslash( $_POST['tok'] ?? '' ) ) );
			if ( ! $src ) {
				wp_send_json_error( array( 'msg' => __( 'This link is no longer active.', 'songpress' ) ) );
			}
			$have = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$pt} WHERE user_id = %d AND src_token = %s", get_current_user_id(), (string) $src->share_token ) ); // phpcs:ignore WordPress.DB
			if ( ! $have ) {
				$wpdb->insert( $pt, array( 'user_id' => get_current_user_id(), 'name' => (string) $src->name, 'shared' => 0, 'src_token' => (string) $src->share_token, 'created_at' => current_time( 'mysql' ) ) );
				$have = (int) $wpdb->insert_id;
				foreach ( self::link_tracks( (int) $src->id ) as $k => $s ) {
					$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$st} (playlist_id, song_id, position) VALUES (%d, %d, %d)", $have, (int) $s->id, $k + 1 ) ); // phpcs:ignore WordPress.DB
				}
				Songpress_Usage::log( 'playlist_save' );
			}
			wp_send_json_success( array( 'id' => $have, 'name' => (string) $src->name, 'ids' => array_map( function ( $s ) {
				return (int) $s->id;
			}, self::tracks( $have ) ) ) );
		}
		if ( ! $pl || ! self::can_edit( $pl ) ) {
			wp_send_json_error( array( 'msg' => __( 'That playlist is not yours to change.', 'songpress' ) ), 403 );
		}
		switch ( $op ) {
			case 'rename':
				$name = mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) ), 0, self::NAME_MAX );
				if ( '' === $name ) {
					wp_send_json_error( array( 'msg' => __( 'Give the playlist a name.', 'songpress' ) ) );
				}
				$wpdb->update( $pt, array( 'name' => $name ), array( 'id' => $id ) );
				break;
			case 'share':
				$wpdb->update( $pt, array( 'shared' => empty( $_POST['on'] ) ? 0 : 1 ), array( 'id' => $id ) );
				break;
			case 'link': // a public link anyone can open, no account needed
				if ( '' === (string) $pl->share_token ) {
					$wpdb->update( $pt, array( 'share_token' => wp_generate_password( 24, false, false ) ), array( 'id' => $id ) );
				}
				$tok = (string) $wpdb->get_var( $wpdb->prepare( "SELECT share_token FROM {$pt} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
				wp_send_json_success( array( 'ok' => 1, 'url' => add_query_arg( 'sp_list', $tok, home_url( '/' ) ), 'name' => (string) $pl->name ) );
				break;
			case 'unlink': // turn the public link off; a new one is made if they share again
				$wpdb->update( $pt, array( 'share_token' => '' ), array( 'id' => $id ) );
				break;
			case 'delete':
				$wpdb->delete( $st, array( 'playlist_id' => $id ) );
				$wpdb->delete( $pt, array( 'id' => $id ) );
				break;
			case 'add':
				$s = $sid ? Songpress_Songs::get( $sid ) : null;
				if ( ! $s || ! Songpress_Caps::can_see_song( $sid ) || '' === Songpress_Media::audio_url( $s ) ) {
					wp_send_json_error( array( 'msg' => __( 'That work has no audio you can play.', 'songpress' ) ) );
				}
				$pos = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(position), 0) FROM {$st} WHERE playlist_id = %d", $id ) ) + 1; // phpcs:ignore WordPress.DB
				$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$st} (playlist_id, song_id, position) VALUES (%d, %d, %d)", $id, $sid, $pos ) ); // phpcs:ignore WordPress.DB
				Songpress_Usage::log( 'playlist_add', $sid );
				break;
			case 'remove':
				$wpdb->delete( $st, array( 'playlist_id' => $id, 'song_id' => $sid ) );
				break;
			case 'order': // the whole order at once, after a drag
				$ids = array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) wp_unslash( $_POST['ids'] ?? '' ) ) ) ) ) );
				$own = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT song_id FROM {$st} WHERE playlist_id = %d", $id ) ) ); // phpcs:ignore WordPress.DB
				foreach ( array_values( array_intersect( $ids, $own ) ) as $k => $one ) {
					$wpdb->update( $st, array( 'position' => $k + 1 ), array( 'playlist_id' => $id, 'song_id' => $one ) );
				}
				break;
			case 'move':
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT song_id FROM {$st} WHERE playlist_id = %d ORDER BY position ASC, id ASC", $id ) ) ); // phpcs:ignore WordPress.DB
				$i   = array_search( $sid, $ids, true );
				$j   = false === $i ? false : $i + ( empty( $_POST['dir'] ) || (int) $_POST['dir'] < 0 ? -1 : 1 );
				if ( false !== $i && isset( $ids[ $j ] ) ) {
					$tmp = $ids[ $i ]; $ids[ $i ] = $ids[ $j ]; $ids[ $j ] = $tmp;
					foreach ( $ids as $k => $one ) {
						$wpdb->update( $st, array( 'position' => $k + 1 ), array( 'playlist_id' => $id, 'song_id' => $one ) );
					}
				}
				break;
			default:
				wp_send_json_error( array( 'msg' => __( 'Unknown action.', 'songpress' ) ) );
		}
		wp_send_json_success( array( 'ok' => 1 ) );
	}

	/** A playlist's public page: /?sp_list=TOKEN. No login. Names, art and a player; nothing about money, splits or notes. */
	public static function shared_page() {
		if ( empty( $_GET['sp_list'] ) || ! empty( $_GET['sp_radio'] ) ) { // the app's own Radio page also carries sp_list
			return;
		}
		global $wpdb;
		$tok = sanitize_text_field( wp_unslash( $_GET['sp_list'] ) );
		$pl  = self::by_token( $tok );
		if ( $pl && is_user_logged_in() && Songpress_Caps::can_view() ) { // someone with the app opens it there: the usual player, with a Save button
			$cat = Songpress_Frontend::main_id( 'catalog' );
			wp_safe_redirect( add_query_arg( array( 'sp_radio' => 1, 'sp_list' => $tok ), $cat ? get_permalink( $cat ) : home_url( '/' ) ) );
			exit;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! $pl ) {
			status_header( 404 );
		}
		$rows = array();
		if ( $pl ) {
			foreach ( self::link_tracks( (int) $pl->id ) as $s ) {
				$rows[] = array( 'u' => Songpress_Media::audio_url( $s ), 't' => Songpress_Songs::display_title( $s ), 'b' => self::by( $s ), 'a' => Songpress_Media::art_url( $s, 'medium' ) );
			}
		}
		$title = $pl ? (string) $pl->name : __( 'Playlist not found', 'songpress' );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . Songpress_Textsize::html_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
		echo '<title>' . esc_html( $title ) . '</title>';
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '"><meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">';
		if ( $rows && '' !== $rows[0]['a'] ) {
			echo '<meta property="og:image" content="' . esc_url( $rows[0]['a'] ) . '"><meta name="twitter:card" content="summary_large_image">';
		}
		echo '<style>body{margin:0;background:#0f1012;color:#e9eaec;font:16px/1.4 system-ui,-apple-system,Segoe UI,sans-serif}main{max-width:560px;margin:0 auto;padding:18px 16px 40px}img.lg{display:block;width:44px;height:44px;margin:0 0 14px}h1{font-size:26px;margin:0 0 4px}p.s{margin:0 0 18px;color:#9aa0a6}button.r{display:flex;align-items:center;gap:12px;width:100%;text-align:left;background:#16181c;color:inherit;border:1px solid #23262b;border-radius:14px;padding:10px;margin:0 0 8px;font:inherit;cursor:pointer}button.r.on{border-color:#f5a524}.ar{flex:0 0 52px;width:52px;height:52px;border-radius:10px;background:#0c0d0f center/cover;display:flex;align-items:center;justify-content:center;color:#f5a524;font-size:20px}.tx{min-width:0}.tx b{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.tx small{color:#9aa0a6}audio{width:100%;margin:6px 0 16px}</style></head><body><main>';
		echo '<img class="lg" src="' . esc_url( SONGPRESS_URL . 'assets/seal-amber.svg' ) . '" alt="SongPress">';
		if ( $pl && $rows ) {
			echo '<h1>' . esc_html( $title ) . '</h1><p class="s">' . esc_html( sprintf( /* translators: %d: number of songs */ _n( '%d song', '%d songs', count( $rows ), 'songpress' ), count( $rows ) ) ) . '</p><audio id="a" controls preload="none"></audio><div id="l">';
			foreach ( $rows as $i => $r ) {
				echo '<button type="button" class="r" data-i="' . (int) $i . '"><span class="ar"' . ( '' !== $r['a'] ? ' style="background-image:url(' . esc_url( $r['a'] ) . ')"' : '' ) . '>' . ( '' === $r['a'] ? '&#9835;' : '' ) . '</span><span class="tx"><b>' . esc_html( $r['t'] ) . '</b><small>' . esc_html( $r['b'] ) . '</small></span></button>';
			}
			echo '</div><script>var T=' . wp_json_encode( array_column( $rows, 'u' ) ) . ',a=document.getElementById("a"),B=document.querySelectorAll("#l .r"),k=-1;function go(i){if(i<0||i>=T.length)return;k=i;a.src=T[i];a.play();B.forEach(function(b,j){b.classList.toggle("on",j===i)})}B.forEach(function(b,i){b.onclick=function(){go(i)}});a.onended=function(){go(k+1)};</script>';
		} else {
			echo '<p>' . esc_html__( 'This link is no longer active.', 'songpress' ) . '</p>';
		}
		echo '</main></body></html>';
		exit;
	}

	/* ---------- built-in playlists ---------- */

	/** The 25 most recently released works this person can see that have audio. */
	public static function recent() {
		$res = self::newest();
		$today = current_time( 'Y-m-d' );
		$out   = array();
		foreach ( $res['rows'] as $s ) {
			$d = trim( (string) $s->release_date );
			if ( '' === $d || $d > $today || '' === Songpress_Media::audio_url( $s ) ) {
				continue;
			}
			$out[] = $s;
			if ( count( $out ) >= 25 ) {
				break;
			}
		}
		return $out;
	}

	/** The works this person favorited that they can still play, newest favorite first. */
	public static function favorites() {
		$out = array();
		foreach ( Songpress_Reactions::favorite_ids() as $sid ) {
			$s = Songpress_Songs::get( $sid );
			if ( $s && Songpress_Caps::can_see_song( $sid ) && '' !== Songpress_Media::audio_url( $s ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/* ---------- the screen ---------- */

	/** Everything a Radio screen needs: the tracks, the lists, and what the person thinks of each song. */
	public static function data() {
		$me     = get_current_user_id();
		$tracks = array();
		$add    = function ( $s ) use ( &$tracks ) {
			$id = (int) $s->id;
			if ( ! isset( $tracks[ $id ] ) ) {
				$tok = (string) $s->share_token;
				$tracks[ $id ] = array(
					't'  => Songpress_Songs::display_title( $s ),
					'n'  => (string) $s->serial,
					'g'  => (string) $s->genre,
					'al' => (string) $s->album,
					'd'  => (string) $s->release_date,
					'b'  => self::by( $s ),
					'a'  => Songpress_Media::art_url( $s, 'medium' ),
					's'  => Songpress_Media::audio_url( $s ),
					'sh' => '' !== $tok ? add_query_arg( 'sp_share', $tok, home_url( '/' ) ) : '',
					'u'  => add_query_arg( 'sp_song', $id, Songpress_Editor::list_url() ),
				);
			}
			return $id;
		};
		$ids   = function ( array $rows ) use ( $add ) {
			return array_map( $add, $rows );
		};
		$lists   = array();
		$lists[] = array( 'k' => 'all', 'name' => __( 'All releases', 'songpress' ), 'ids' => $ids( self::everything() ), 'b' => 'all' );
		$lists[] = array( 'k' => 'new', 'name' => __( 'Recent releases', 'songpress' ), 'ids' => $ids( self::recent() ), 'b' => 'new' );
		$lists[] = array( 'k' => 'fav', 'name' => __( 'Favorites', 'songpress' ), 'ids' => $ids( self::favorites() ), 'b' => 'fav' );
		foreach ( self::lists() as $p ) {
			$lists[] = array(
				'k'      => 'p' . (int) $p->id,
				'id'     => (int) $p->id,
				'name'   => (string) $p->name,
				'shared' => (int) $p->shared,
				'mine'   => (int) $p->user_id === $me,
				'by'     => (int) $p->user_id === $me ? '' : (string) get_the_author_meta( 'display_name', (int) $p->user_id ),
				'edit'   => self::can_edit( $p ),
				'ids'    => $ids( self::tracks( $p->id ) ),
			);
		}
		global $wpdb;
		$open = '';
		if ( ! empty( $_GET['sp_list'] ) && ( $lp = self::by_token( sanitize_text_field( wp_unslash( $_GET['sp_list'] ) ) ) ) ) {
			$mine = null;
			$copy = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'playlists' ) . ' WHERE user_id = %d AND src_token = %s', get_current_user_id(), (string) $lp->share_token ) ); // phpcs:ignore WordPress.DB
			foreach ( $lists as $one ) {
				if ( ! empty( $one['id'] ) && ( (int) $one['id'] === (int) $lp->id || ( $copy && (int) $one['id'] === $copy ) ) ) { // yours, or you already saved it
					$mine = $one;
				}
			}
			if ( $mine ) {
				$open = $mine['k'];
			} else {
				$open    = 'x' . (int) $lp->id;
				$lists[] = array( 'k' => $open, 'name' => (string) $lp->name, 'by' => (string) get_the_author_meta( 'display_name', (int) $lp->user_id ), 'link' => 1, 'tok' => (string) $lp->share_token, 'mine' => false, 'edit' => false, 'shared' => 0, 'ids' => $ids( self::link_tracks( (int) $lp->id ) ) );
			}
		}
		// every work with audio that this person can see can play in the full player, released or not, with or without art
		$res = self::newest();
		foreach ( $res['rows'] as $s ) {
			if ( '' !== Songpress_Media::audio_url( $s ) ) {
				$add( $s );
			}
		}
		$faces = array(); // a band's or a person's profile photo, for the desktop's Artists view
		foreach ( $tracks as $t ) {
			$nm = trim( (string) $t['b'] );
			if ( '' === $nm || isset( $faces[ $nm ] ) ) {
				continue;
			}
			$pf            = Songpress_Profiles::find( $nm, 'band' );
			$pf            = $pf ? $pf : Songpress_Profiles::find( $nm, 'person' );
			$faces[ $nm ]  = $pf ? Songpress_Profiles::photo_url( $pf ) : '';
		}
		$state = Songpress_Reactions::bulk( array_keys( $tracks ) );
		$cfg   = array(
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'logo'   => SONGPRESS_URL . 'assets/seal-amber.svg',
			'n'      => wp_create_nonce( 'songpress_radio' ),
			'un'     => wp_create_nonce( 'songpress_use' ),
			'rn'     => wp_create_nonce( 'songpress_react' ),
			'tracks' => (object) $tracks,
			'faces'  => (object) array_filter( $faces ),
			'st'     => (object) $state,
			'lists'  => $lists,
			'open'   => $open,
			'max'    => self::NAME_MAX,
			'i'      => self::strings(),
		);
		return $cfg;
	}

	/** The player engine and its settings, for the desktop shell: the bar plays on every page. */
	public static function player_tag() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		$cfg  = array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'n'       => wp_create_nonce( 'songpress_radio' ),
			'un'      => wp_create_nonce( 'songpress_use' ),
			'rn'      => wp_create_nonce( 'songpress_react' ),
			'persist' => 1,
			'radio'   => self::url(),
			'i'       => self::strings(),
		);
		return '<script>window.SP_PLAYER=' . wp_json_encode( $cfg ) . ';</script><script src="' . esc_url( SONGPRESS_URL . 'assets/player.js?v=' . SONGPRESS_VERSION ) . '"></script><script src="' . esc_url( SONGPRESS_URL . 'assets/pbar.js?v=' . SONGPRESS_VERSION ) . '"></script>';
	}

	/** Radio on the desktop: a music app of its own, laid out like a desktop music player (sidebar, song table, player on top). */
	public static function render_desktop() {
		$cfg = self::data();
		return '<div class="sp-rdd" id="sp-rdd"><noscript><p class="songpress-note">' . esc_html__( 'Radio needs JavaScript.', 'songpress' ) . '</p></noscript></div><script>window.SP_RADIO=' . wp_json_encode( $cfg ) . ';</script>' . Songpress_Reactions::boot() . '<script src="' . esc_url( SONGPRESS_URL . 'assets/player.js?v=' . SONGPRESS_VERSION ) . '" defer></script><script src="' . esc_url( SONGPRESS_URL . 'assets/radio-desk.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
	}

	/** One page holds every list, so the music keeps playing while you move between lists and the player. */
	public static function render() {
		$cfg = self::data();
		return Songpress_Push::offline_tag() . '<div class="sp-rd" id="sp-rd"><noscript><p class="songpress-note">' . esc_html__( 'Radio needs JavaScript.', 'songpress' ) . '</p></noscript></div><script>window.SP_RADIO=' . wp_json_encode( $cfg ) . ';</script>' . Songpress_Reactions::boot() . Songpress_Reactions::banner() . '<script src="' . esc_url( SONGPRESS_URL . 'assets/player.js?v=' . SONGPRESS_VERSION ) . '" defer></script><script src="' . esc_url( SONGPRESS_URL . 'assets/radio.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
	}

	private static function strings() {
		return array(
			'radio' => __( 'Radio', 'songpress' ), 'builtin' => __( 'Playlists', 'songpress' ), 'mine' => __( 'My playlists', 'songpress' ), 'shared' => __( 'Shared with you', 'songpress' ), 'sharedtag' => __( 'Shared', 'songpress' ),
			'songs' => __( 'songs', 'songpress' ), 'song1' => __( '1 song', 'songpress' ), 'by' => __( 'by', 'songpress' ), 'play' => __( 'Play', 'songpress' ), 'pause' => __( 'Pause', 'songpress' ), 'shuffle' => __( 'Shuffle', 'songpress' ), 'edit' => __( 'Edit', 'songpress' ), 'done' => __( 'Done', 'songpress' ),
			'savepl' => __( 'Save to my playlists', 'songpress' ), 'saved' => __( 'Saved to your playlists', 'songpress' ), 'sharelink' => __( 'Share link', 'songpress' ), 'linkoff' => __( 'Turn off the public link', 'songpress' ), 'linkoffdone' => __( 'Public link turned off', 'songpress' ), 'copied' => __( 'Link copied', 'songpress' ),
			'newpl' => __( 'New playlist', 'songpress' ), 'name' => __( 'Name', 'songpress' ), 'create' => __( 'Create', 'songpress' ), 'share' => __( 'Share with everyone who can see these works', 'songpress' ),
			'remove' => __( 'Remove', 'songpress' ), 'drag' => __( 'Drag to reorder', 'songpress' ), 'addworks' => __( 'Add works', 'songpress' ), 'search' => __( 'Search works', 'songpress' ), 'nomore' => __( 'No more works with audio match.', 'songpress' ),
			'del' => __( 'Delete playlist', 'songpress' ), 'delarm' => __( 'Tap again to delete the playlist', 'songpress' ), 'empty' => __( 'Nothing here yet.', 'songpress' ), 'emptyfav' => __( 'Tap the heart on a song and it lands here.', 'songpress' ), 'emptyedit' => __( 'No works yet. Add some below.', 'songpress' ),
			'allsub' => __( 'Every released song', 'songpress' ), 'newsub' => __( 'The 25 newest releases', 'songpress' ), 'favsub' => __( 'Songs you hearted', 'songpress' ),
			'prev' => __( 'Previous', 'songpress' ), 'next' => __( 'Next', 'songpress' ), 'close' => __( 'Close player', 'songpress' ), 'open' => __( 'Open player', 'songpress' ),
			'fav' => __( 'Favorite', 'songpress' ), 'unfav' => __( 'Remove favorite', 'songpress' ), 'rate' => __( 'Rate', 'songpress' ), 'more' => __( 'More', 'songpress' ), 'vol' => __( 'Volume', 'songpress' ), 'pos' => __( 'Position', 'songpress' ),
			'shon' => __( 'Shuffle on', 'songpress' ), 'shoff' => __( 'Shuffle off', 'songpress' ), 'rpoff' => __( 'Repeat off', 'songpress' ), 'rpall' => __( 'Repeat all', 'songpress' ), 'rpone' => __( 'Repeat one', 'songpress' ), 'queue' => __( 'Up next', 'songpress' ), 'nothing' => __( 'Nothing playing', 'songpress' ),
			'searchlib' => __( 'Search', 'songpress' ), 'library' => __( 'Library', 'songpress' ), 'artists' => __( 'Artists', 'songpress' ), 'albums' => __( 'Albums', 'songpress' ), 'allpl' => __( 'All playlists', 'songpress' ), 'playlist' => __( 'Playlist', 'songpress' ),
			'rename' => __( 'Rename', 'songpress' ), 'delask' => __( 'Delete this playlist?', 'songpress' ), 'title' => __( 'Title', 'songpress' ), 'artist' => __( 'Artist', 'songpress' ), 'album' => __( 'Album', 'songpress' ), 'genre' => __( 'Genre', 'songpress' ), 'time' => __( 'Time', 'songpress' ),
			'add' => __( 'Add', 'songpress' ), 'single' => __( 'Single', 'songpress' ), 'results' => __( 'Results for', 'songpress' ), 'songsh' => __( 'Songs', 'songpress' ), 'noresults' => __( 'Nothing matches that.', 'songpress' ),
			'playnext' => __( 'Play next', 'songpress' ), 'playlater' => __( 'Play later', 'songpress' ), 'queued' => __( 'Added to Up next', 'songpress' ), 'addpl' => __( 'Add to playlist', 'songpress' ), 'goartist' => __( 'Go to artist', 'songpress' ), 'goalbum' => __( 'Go to album', 'songpress' ),
			'openwork' => __( 'Open the work', 'songpress' ), 'sharesong' => __( 'Copy the song link', 'songpress' ), 'removefrom' => __( 'Remove from this playlist', 'songpress' ), 'already' => __( 'Already in', 'songpress' ), 'addedto' => __( 'Added to', 'songpress' ),
			'from' => __( 'Playing from', 'songpress' ), 'hr' => __( 'hr', 'songpress' ), 'min' => __( 'min', 'songpress' ), 'player' => __( 'Player', 'songpress' ), 'openradio' => __( 'Open in Radio', 'songpress' ), 'stop' => __( 'Stop and close the player', 'songpress' ),
			'leave' => __( 'Leave this page? Changes you made may not be saved.', 'songpress' ), 'works' => __( 'Works', 'songpress' ),
			'err' => __( 'Could not save that.', 'songpress' ), 'skip' => __( 'Could not play that one. Skipping.', 'songpress' ), 'tap' => __( 'Tap play to start.', 'songpress' ), 'back' => __( 'Back', 'songpress' ),
		);
	}
}
