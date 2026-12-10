<?php
defined( 'ABSPATH' ) || exit;

/**
 * Writing sessions, inside the SongPress app: a dated get-together with its people, notes, lyrics, an audio link
 * and a chat. Managers see every session; a writer sees the sessions they are in. Sessions are kept apart from the
 * works list. The session page is live: everyone in it sees the lyrics, notes and chat change within about a second,
 * and who else has it open. Lyrics two people change at once are merged (assets/session-merge.js). People join from
 * the session's link. The old S&P Catalog sessions and their chat can be loaded once from its file.
 */
class Songpress_Sessions {

	/** Seconds since a person's page last checked in, for them to count as here. */
	const HERE_FOR = 20;
	/** The longest lyrics or notes a session keeps, in characters. */
	const MAX_TEXT = 200000;

	public static function init() {
		add_action( 'admin_post_songpress_session_new', array( __CLASS__, 'handle_new' ) );
		add_action( 'admin_post_songpress_session_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_songpress_session_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_songpress_session_chat', array( __CLASS__, 'handle_chat' ) );
		add_action( 'wp_ajax_songpress_session_live', array( __CLASS__, 'ajax_live' ) );
		add_action( 'admin_post_songpress_session_live', array( __CLASS__, 'ajax_live' ) ); // admin-ajax.php is blocked on some hosts
	}

	private static function t( $n = 'sessions' ) {
		return Songpress_Install::table( $n );
	}

	/* ---------- pure helpers ---------- */

	/** Lines like "Adam Page | 123456789 | 50" into people. Blank lines are skipped. */
	public static function parse_people( $text ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$p = array_map( 'trim', explode( '|', $line ) );
			if ( '' === $p[0] ) {
				continue;
			}
			$out[] = array( 'name' => $p[0], 'ipi' => $p[1] ?? '', 'share' => $p[2] ?? '' );
		}
		return $out;
	}

	public static function people_text( array $people ) {
		$lines = array();
		foreach ( $people as $p ) {
			$lines[] = rtrim( $p->name . ' | ' . $p->ipi . ' | ' . $p->share, ' |' );
		}
		return implode( "\n", $lines );
	}

	/** A chat line for display. Old lyric edits were saved as {"from":"...","to":"..."}. */
	public static function chat_text( $kind, $body ) {
		if ( 'lyric' === $kind ) {
			$j = json_decode( (string) $body, true );
			if ( is_array( $j ) ) {
				$from = (string) ( $j['from'] ?? '' );
				$to   = (string) ( $j['to'] ?? '' );
				return '' === $from ? 'Lyric: ' . $to : 'Lyric changed: "' . $from . '" to "' . $to . '"';
			}
		}
		return (string) $body;
	}

	/* ---------- access ---------- */

	public static function can_see( $sid, $user_id = 0 ) {
		global $wpdb;
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( Songpress_Caps::can( 'edit_any', $user_id ) ) {
			return true;
		}
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT owner_user_id FROM ' . self::t() . ' WHERE id = %d', $sid ) ); // phpcs:ignore WordPress.DB
		if ( ! $s ) {
			return false;
		}
		if ( (int) $s->owner_user_id === (int) $user_id ) {
			return true;
		}
		$u   = get_userdata( $user_id );
		$key = $u ? Songpress_People::key_for( $u->display_name ) : '';
		$n   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_people' ) . ' WHERE session_id = %d AND ( user_id = %d OR person_key = %s )', $sid, $user_id, $key ) ); // phpcs:ignore WordPress.DB
		return $n > 0;
	}

	public static function people( $sid ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_people' ) . ' WHERE session_id = %d ORDER BY id', $sid ) ); // phpcs:ignore WordPress.DB
	}

	public static function chat( $sid ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_chat' ) . ' WHERE session_id = %d ORDER BY created_at, id', $sid ) ); // phpcs:ignore WordPress.DB
	}

	public static function set_people( $sid, array $people ) {
		global $wpdb;
		$wpdb->delete( self::t( 'session_people' ), array( 'session_id' => $sid ) );
		$seen = array();
		foreach ( $people as $p ) {
			$k = Songpress_People::key_for( $p['name'] );
			if ( '' === $k || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$uid        = (int) ( $p['user_id'] ?? 0 );
			if ( ! $uid ) {
				$found = get_users( array( 'meta_key' => Songpress_People::KEY_META, 'meta_value' => $k, 'number' => 1, 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				if ( $found ) {
					$uid = (int) $found[0];
				}
			}
			$wpdb->insert( self::t( 'session_people' ), array( 'session_id' => $sid, 'name' => $p['name'], 'person_key' => $k, 'user_id' => $uid, 'ipi' => $p['ipi'], 'share' => $p['share'] ) );
		}
	}

	/* ---------- import ---------- */

	/** Old writing sessions, their writers and chat. Safe to run again: sessions and chat lines already here are kept. */
	public static function import_pdo( PDO $pdo ) {
		global $wpdb;
		$has = $pdo->query( "SELECT 1 FROM sqlite_master WHERE type='table' AND name='writing_sessions'" )->fetchColumn();
		if ( ! $has ) {
			return 0;
		}
		$n   = 0;
		$tbl = Songpress_Install::table( 'songs' );
		$cols = array();
		foreach ( $pdo->query( 'PRAGMA table_info(writing_sessions)' ) as $c ) {
			$cols[ $c['name'] ] = true;
		}
		foreach ( $pdo->query( 'SELECT * FROM writing_sessions ORDER BY id' ) as $r ) {
			$key = 'old:' . (int) $r['id'];
			$sid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE source_key = %s', $key ) ); // phpcs:ignore WordPress.DB
			if ( ! $sid ) {
				$serial  = trim( (string) ( $r['work_serial'] ?? '' ) );
				$song_id = '' === $serial ? 0 : (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE serial = %s", $serial ) ); // phpcs:ignore WordPress.DB
				$wpdb->insert( self::t(), array(
					'session_date' => preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $r['session_date'] ) ? substr( $r['session_date'], 0, 10 ) : gmdate( 'Y-m-d' ),
					'session_time' => substr( (string) ( $r['session_time'] ?? '' ), 0, 8 ),
					'title' => (string) $r['title'], 'song_id' => $song_id, 'location' => (string) $r['location'],
					'notes' => (string) $r['notes'], 'lyrics' => (string) $r['lyrics'], 'audio_url' => (string) ( $r['audio_url'] ?? '' ),
					'owner_user_id' => 0, 'source_key' => $key,
					'created_at' => $r['created_at'] ? (string) $r['created_at'] : current_time( 'mysql' ), 'updated_at' => $r['updated_at'] ? (string) $r['updated_at'] : current_time( 'mysql' ),
				) );
				$sid = (int) $wpdb->insert_id;
				++$n;
				$ppl = array();
				for ( $i = 1; $i <= 10; $i++ ) {
					if ( ! empty( $cols[ 'writer_name_' . $i ] ) && '' !== trim( (string) $r[ 'writer_name_' . $i ] ) ) {
						$ppl[] = array( 'name' => trim( $r[ 'writer_name_' . $i ] ), 'ipi' => trim( (string) $r[ 'writer_ipi_' . $i ] ), 'share' => trim( (string) $r[ 'writer_share_' . $i ] ) );
					}
				}
				foreach ( preg_split( '/\s*,\s*/', (string) $r['writers'] ) as $w ) {
					$ppl[] = array( 'name' => $w, 'ipi' => '', 'share' => '' );
				}
				$mem = $pdo->prepare( 'SELECT name FROM writing_session_members WHERE session_id = ?' );
				$mem->execute( array( (int) $r['id'] ) );
				foreach ( $mem->fetchAll( PDO::FETCH_COLUMN ) as $w ) {
					$ppl[] = array( 'name' => (string) $w, 'ipi' => '', 'share' => '' );
				}
				self::set_people( $sid, $ppl );
			}
			$ch = $pdo->prepare( 'SELECT * FROM writing_session_chat WHERE session_id = ? ORDER BY id' );
			$ch->execute( array( (int) $r['id'] ) );
			foreach ( $ch->fetchAll( PDO::FETCH_ASSOC ) as $c ) {
				$ck = 'old:' . (int) $c['id'];
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'session_chat' ) . ' WHERE source_key = %s', $ck ) ) ) { // phpcs:ignore WordPress.DB
					continue;
				}
				$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => $sid, 'author' => (string) $c['author'], 'kind' => in_array( $c['kind'], array( 'text', 'lyric', 'audio' ), true ) ? $c['kind'] : 'text', 'body' => (string) $c['body'], 'audio_url' => (string) $c['audio_url'], 'source_key' => $ck, 'created_at' => (string) $c['created_at'] ) );
			}
		}
		return $n;
	}

	/* ---------- live helpers (pure where they can be) ---------- */

	/** Lyrics and notes as typed: valid UTF-8, plain newlines, no control characters, capped in length. Tags are kept as text; the page escapes them. */
	public static function clean_text( $s ) {
		$s = (string) $s;
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$s = wp_check_invalid_utf8( $s, true );
		}
		$s = str_replace( array( "\r\n", "\r" ), "\n", $s );
		$s = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s );
		if ( null === $s ) {
			return '';
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, self::MAX_TEXT ) : substr( $s, 0, self::MAX_TEXT );
	}

	/** A string's length as the browser counts it (UTF-16 code units), so who-wrote-what runs line up with the text. */
	public static function js_len( $s ) {
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (int) ( strlen( mb_convert_encoding( (string) $s, 'UTF-16LE', 'UTF-8' ) ) / 2 );
		}
		$n = preg_match_all( '/[\x00-\x7F\xC0-\xFF]/', (string) $s ); // characters, then one more for each that needs two UTF-16 units
		return (int) $n + (int) preg_match_all( '/[\xF0-\xF7]/', (string) $s );
	}

	/** Who wrote which characters: [[length, person key], ...] covering the text exactly, or '' when it does not fit. */
	public static function clean_runs( $json, $text ) {
		$runs = is_array( $json ) ? $json : json_decode( (string) $json, true );
		if ( ! is_array( $runs ) ) {
			return '';
		}
		$out = array();
		$sum = 0;
		foreach ( $runs as $r ) {
			if ( ! is_array( $r ) || ! isset( $r[0] ) || (int) $r[0] < 1 ) {
				return '';
			}
			$k   = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $r[1] ?? '' ) ) ), 0, 64 );
			$len = (int) $r[0];
			$sum += $len;
			if ( $out && $out[ count( $out ) - 1 ][1] === $k ) {
				$out[ count( $out ) - 1 ][0] += $len;
			} else {
				$out[] = array( $len, $k );
			}
		}
		return $sum === self::js_len( $text ) ? wp_json_encode( $out ) : '';
	}

	/**
	 * Lyrics saved by the old S&P sessions are HTML with each person's words in <span data-who="name" style="color:...">.
	 * Returns array( plain text, runs JSON ). Text that is not HTML comes back as it is, with no runs.
	 */
	public static function from_html( $html ) {
		$html = (string) $html;
		if ( ! preg_match( '/<(span|div|br|p|font)\b/i', $html ) ) {
			return array( $html, '' );
		}
		$html  = preg_replace( '/<br\s*\/?>/i', "\n", $html );
		$html  = preg_replace( '/<\/(div|p)>/i', "\n", $html );
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$stack = array( '' );
		$text  = '';
		$runs  = array();
		foreach ( $parts as $part ) {
			if ( '<' === $part[0] ) {
				if ( preg_match( '/^<\s*(span|font)\b/i', $part ) ) {
					$who     = preg_match( '/data-who\s*=\s*["\']([^"\']*)/i', $part, $m ) ? Songpress_People::key_for( html_entity_decode( $m[1], ENT_QUOTES ) ) : end( $stack );
					$stack[] = $who;
				} elseif ( preg_match( '/^<\s*\/\s*(span|font)\b/i', $part ) && count( $stack ) > 1 ) {
					array_pop( $stack );
				} elseif ( preg_match( '/^<\s*(div|p)\b/i', $part ) && '' !== $text && "\n" !== substr( $text, -1 ) ) { // a new line in the old editor
					$text  .= "\n";
					$runs[] = array( 1, '' );
				}
				continue;
			}
			$t = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$t = str_replace( "\xC2\xA0", ' ', $t );
			if ( '' === $t ) {
				continue;
			}
			$text  .= $t;
			$runs[] = array( self::js_len( $t ), end( $stack ) );
		}
		$trim = rtrim( $text, "\n" );
		$cut  = self::js_len( $text ) - self::js_len( $trim );
		while ( $cut > 0 && $runs ) {
			$last = count( $runs ) - 1;
			$take = min( $cut, $runs[ $last ][0] );
			$runs[ $last ][0] -= $take;
			$cut              -= $take;
			if ( $runs[ $last ][0] < 1 ) {
				array_pop( $runs );
			}
		}
		return array( $trim, self::clean_runs( $runs, $trim ) );
	}

	/** The people a session's page should show as here now: seen within HERE_FOR seconds, newest first, one per person. */
	public static function here_from( array $rows, $now, $me = 0 ) {
		$out = array();
		foreach ( $rows as $r ) {
			$r = (object) $r;
			if ( (int) $r->seen < $now - self::HERE_FOR ) {
				continue;
			}
			$out[] = array( 'name' => (string) $r->name, 'key' => Songpress_People::key_for( (string) $r->name ), 'doing' => (string) $r->doing, 'me' => (int) $r->user_id === (int) $me, 'seen' => (int) $r->seen );
		}
		usort( $out, function ( $a, $b ) {
			return $b['seen'] - $a['seen'];
		} );
		return array_map( function ( $h ) {
			unset( $h['seen'] );
			return $h;
		}, $out );
	}

	/** May this person change the session's title, date, place, song, audio and people? Its starter and Managers. */
	public static function full_access( $s, $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		return Songpress_Caps::can( 'edit_any', $user_id ) || ( $s && (int) $s->owner_user_id === (int) $user_id );
	}

	private static function me_name() {
		$u = get_userdata( get_current_user_id() );
		return $u ? (string) $u->display_name : '';
	}

	/** One session. Lyrics still in the old app's HTML are turned into plain text with their colors, once. */
	public static function get( $id ) {
		global $wpdb;
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( $s && '' === (string) $s->lyrics_who && '' !== (string) $s->lyrics ) {
			list( $text, $runs ) = self::from_html( $s->lyrics );
			if ( $text !== (string) $s->lyrics || '' !== $runs ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET lyrics = %s, lyrics_who = %s, lyrics_rev = lyrics_rev + 1 WHERE id = %d', $text, $runs, $id ) ); // phpcs:ignore WordPress.DB
				$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
			}
		}
		return $s;
	}

	/** The session's join link, made the first time it is asked for. */
	public static function share_token( $id, $fresh = false ) {
		global $wpdb;
		$tok = $fresh ? '' : (string) $wpdb->get_var( $wpdb->prepare( 'SELECT share_token FROM ' . self::t() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( '' === $tok ) {
			$tok = bin2hex( random_bytes( 16 ) );
			$wpdb->update( self::t(), array( 'share_token' => $tok ), array( 'id' => $id ) );
		}
		return $tok;
	}

	/** Put the current user in a session's people, by their login, unless they are there already. */
	public static function add_me( $id ) {
		global $wpdb;
		$uid  = get_current_user_id();
		$name = self::me_name();
		$key  = Songpress_People::key_for( $name );
		$n    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_people' ) . ' WHERE session_id = %d AND ( user_id = %d OR person_key = %s )', $id, $uid, $key ) ); // phpcs:ignore WordPress.DB
		if ( $n || '' === $key ) {
			return false;
		}
		$wpdb->insert( self::t( 'session_people' ), array( 'session_id' => $id, 'name' => $name, 'person_key' => $key, 'user_id' => $uid, 'ipi' => '', 'share' => '' ) );
		$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => $id, 'author' => $name, 'user_id' => $uid, 'kind' => 'join', 'body' => __( 'joined the session', 'songpress' ), 'created_at' => current_time( 'mysql' ) ) );
		return true;
	}

	/** One chat row as the page shows it. */
	public static function chat_out( $c ) {
		$c   = (object) $c;
		$out = array( 'id' => (int) $c->id, 'who' => (string) $c->author, 'kind' => (string) $c->kind, 'body' => (string) $c->body, 'audio' => (string) $c->audio_url, 'at' => (string) $c->created_at, 'mine' => (int) $c->user_id && (int) $c->user_id === get_current_user_id(), 'key' => Songpress_People::key_for( (string) $c->author ) );
		if ( 'lyric' === $c->kind ) {
			$j           = json_decode( (string) $c->body, true );
			$out['from'] = is_array( $j ) ? (string) ( $j['from'] ?? '' ) : '';
			$out['to']   = is_array( $j ) ? (string) ( $j['to'] ?? '' ) : '';
			$out['body'] = '';
		}
		return $out;
	}

	/* ---------- handlers ---------- */

	private static function guard( $nonce ) {
		check_admin_referer( $nonce );
		if ( ! Songpress_Caps::can( 'sessions' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	private static function go( $args = array() ) {
		$ret  = isset( $_POST['sp_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sp_return'] ) ), '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$base = '' !== $ret ? $ret : Songpress_Editor::list_url();
		wp_safe_redirect( add_query_arg( array_merge( array( 'sp_page' => 'sessions' ), $args ), remove_query_arg( array( 'session', 's_ok', 'join' ), $base ) ) );
		exit;
	}

	/** Start a session: today, the starter in it, then straight to its live page. */
	public static function handle_new() {
		self::guard( 'songpress_session_new' );
		global $wpdb;
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$wpdb->insert( self::t(), array(
			'session_date' => current_time( 'Y-m-d' ), 'session_time' => current_time( 'H:i' ), 'title' => $title, 'song_id' => 0, 'location' => '', 'notes' => '', 'lyrics' => '', 'audio_url' => '',
			'owner_user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ),
		) );
		$id = (int) $wpdb->insert_id;
		$me = self::me_name();
		if ( $id && '' !== $me ) {
			self::set_people( $id, array( array( 'name' => $me, 'ipi' => '', 'share' => '', 'user_id' => get_current_user_id() ) ) );
		}
		self::go( array( 'session' => $id ) );
	}

	/** The old one-form save. The live page saves as you type; this stays for links and pages made before it. */
	public static function handle_save() {
		self::guard( 'songpress_session_save' );
		global $wpdb;
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- cleaned below.
		$id = absint( $in['session_id'] ?? 0 );
		if ( $id && ! self::can_see( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$ser = trim( (string) ( $in['serial'] ?? '' ) );
		$sid = '' === $ser ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $ser ) ); // phpcs:ignore WordPress.DB
		$row = array(
			'session_date' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in['session_date'] ?? '' ) ) ? $in['session_date'] : gmdate( 'Y-m-d' ),
			'session_time' => preg_match( '/^\d{1,2}:\d{2}$/', (string) ( $in['session_time'] ?? '' ) ) ? $in['session_time'] : '',
			'title'        => sanitize_text_field( $in['title'] ?? '' ),
			'song_id'      => $sid,
			'location'     => sanitize_text_field( $in['location'] ?? '' ),
			'notes'        => self::clean_text( $in['notes'] ?? '' ),
			'lyrics'       => self::clean_text( $in['lyrics'] ?? '' ),
			'audio_url'    => esc_url_raw( $in['audio_url'] ?? '' ),
			'updated_at'   => current_time( 'mysql' ),
		);
		if ( $id ) {
			$wpdb->update( self::t(), $row, array( 'id' => $id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET lyrics_rev = lyrics_rev + 1 WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->insert( self::t(), array_merge( $row, array( 'owner_user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ) ) ) );
			$id = (int) $wpdb->insert_id;
		}
		if ( isset( $in['people'] ) ) {
			$ppl = self::parse_people( $in['people'] );
			$me  = get_userdata( get_current_user_id() );
			if ( ! $ppl && $me ) {
				$ppl[] = array( 'name' => $me->display_name, 'ipi' => '', 'share' => '' );
			}
			self::set_people( $id, $ppl );
		}
		self::go( array( 'session' => $id, 's_ok' => __( 'Session saved.', 'songpress' ) ) );
	}

	public static function handle_delete() {
		self::guard( 'songpress_session_delete' );
		global $wpdb;
		$id = absint( $_POST['session_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		if ( $id && Songpress_Caps::can( 'edit_any' ) ) {
			$wpdb->delete( self::t(), array( 'id' => $id ) );
			$wpdb->delete( self::t( 'session_people' ), array( 'session_id' => $id ) );
			$wpdb->delete( self::t( 'session_chat' ), array( 'session_id' => $id ) );
			$wpdb->delete( self::t( 'session_here' ), array( 'session_id' => $id ) );
		}
		self::go( array( 's_ok' => __( 'Session deleted.', 'songpress' ) ) );
	}

	/** The chat form for pages without JavaScript. */
	public static function handle_chat() {
		self::guard( 'songpress_session_chat' );
		global $wpdb;
		$id   = absint( $_POST['session_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$body = trim( sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id && '' !== $body && self::can_see( $id ) ) {
			$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => $id, 'author' => self::me_name(), 'user_id' => get_current_user_id(), 'kind' => 'text', 'body' => $body, 'created_at' => current_time( 'mysql' ) ) );
		}
		self::go( array( 'session' => $id ) );
	}

	/**
	 * Everything the live page does, as op=...: pull (what changed, and I am here), lyrics (save with the revision it
	 * was based on; refused with the newer text when someone saved first, so the page can merge and send again),
	 * field, chat, people and link.
	 */
	public static function ajax_live() {
		if ( ! check_ajax_referer( 'songpress_session_live', 'n', false ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'This page has expired. Reload it.', 'songpress' ), 'reload' => true ), 403 );
		}
		if ( ! Songpress_Caps::can( 'sessions' ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'Not allowed.', 'songpress' ) ), 403 );
		}
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked above, cleaned per field.
		$id = absint( $in['id'] ?? 0 );
		$s  = $id ? self::get( $id ) : null;
		if ( ! $s || ! self::can_see( $id ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'That session was not found.', 'songpress' ) ), 404 );
		}
		wp_send_json( self::live_op( $s, sanitize_key( $in['op'] ?? 'pull' ), $in ) );
	}

	/** One live request, already checked. Returns the reply. Public for the tests. */
	public static function live_op( $s, $op, array $in ) {
		global $wpdb;
		$id   = (int) $s->id;
		$full = self::full_access( $s );
		$now  = current_time( 'mysql' );
		switch ( $op ) {
			case 'lyrics':
				$text = self::clean_text( $in['text'] ?? '' );
				$who  = self::clean_runs( $in['who'] ?? '', $text );
				$rev  = absint( $in['rev'] ?? 0 );
				$done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET lyrics = %s, lyrics_who = %s, lyrics_rev = lyrics_rev + 1, updated_at = %s WHERE id = %d AND lyrics_rev = %d', $text, $who, $now, $id, $rev ) ); // phpcs:ignore WordPress.DB
				$cur  = $wpdb->get_row( $wpdb->prepare( 'SELECT lyrics, lyrics_who, lyrics_rev FROM ' . self::t() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
				if ( 1 === (int) $done ) {
					return array( 'ok' => true, 'rev' => (int) $cur->lyrics_rev );
				}
				return array( 'ok' => false, 'conflict' => true, 'rev' => (int) $cur->lyrics_rev, 'lyrics' => (string) $cur->lyrics, 'who' => self::runs_out( $cur ) );

			case 'field':
				$name = sanitize_key( $in['name'] ?? '' );
				$val  = (string) ( $in['value'] ?? '' );
				$row  = array();
				if ( 'notes' === $name ) {
					$row['notes'] = self::clean_text( $val );
				} elseif ( $full && in_array( $name, array( 'title', 'location' ), true ) ) {
					$row[ $name ] = sanitize_text_field( $val );
				} elseif ( $full && 'session_date' === $name && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
					$row['session_date'] = $val;
				} elseif ( $full && 'session_time' === $name && preg_match( '/^(\d{1,2}:\d{2})?$/', $val ) ) {
					$row['session_time'] = $val;
				} elseif ( $full && 'audio_url' === $name ) {
					$row['audio_url'] = esc_url_raw( $val );
				} elseif ( $full && 'serial' === $name ) {
					$ser = trim( sanitize_text_field( $val ) );
					$sid = '' === $ser ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $ser ) ); // phpcs:ignore WordPress.DB
					if ( '' !== $ser && ! $sid ) {
						return array( 'ok' => false, 'error' => sprintf( /* translators: %s: a serial number */ __( 'No work has the serial %s.', 'songpress' ), $ser ) );
					}
					$row['song_id'] = $sid;
				} else {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can change that.', 'songpress' ) );
				}
				$row['updated_at'] = $now;
				$wpdb->update( self::t(), $row, array( 'id' => $id ) );
				return array( 'ok' => true );

			case 'chat':
				$kind = 'lyric' === ( $in['kind'] ?? '' ) ? 'lyric' : 'text';
				if ( 'lyric' === $kind ) {
					$from = trim( self::clean_text( $in['from'] ?? '' ) );
					$to   = trim( self::clean_text( $in['to'] ?? '' ) );
					if ( '' === $from && '' === $to ) {
						return array( 'ok' => false );
					}
					$body = wp_json_encode( array( 'from' => mb_substr( $from, 0, 500 ), 'to' => mb_substr( $to, 0, 500 ) ) );
				} else {
					$body = trim( sanitize_textarea_field( $in['body'] ?? '' ) );
					if ( '' === $body ) {
						return array( 'ok' => false, 'error' => __( 'Write a message first.', 'songpress' ) );
					}
				}
				$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => $id, 'author' => self::me_name(), 'user_id' => get_current_user_id(), 'kind' => $kind, 'body' => $body, 'audio_url' => '', 'created_at' => $now ) );
				return array( 'ok' => true, 'id' => (int) $wpdb->insert_id );

			case 'people':
				if ( ! $full ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can change who is in it.', 'songpress' ) );
				}
				$list = json_decode( (string) ( $in['people'] ?? '[]' ), true );
				$ppl  = array();
				foreach ( is_array( $list ) ? $list : array() as $p ) {
					if ( ! is_array( $p ) ) {
						continue;
					}
					$name = sanitize_text_field( (string) ( $p['name'] ?? '' ) );
					if ( '' === $name ) {
						continue;
					}
					$share = trim( sanitize_text_field( (string) ( $p['share'] ?? '' ) ) );
					$ppl[] = array( 'name' => $name, 'ipi' => sanitize_text_field( (string) ( $p['ipi'] ?? '' ) ), 'share' => '' === $share || is_numeric( $share ) ? $share : '', 'user_id' => absint( $p['uid'] ?? 0 ) );
				}
				self::set_people( $id, $ppl );
				return array( 'ok' => true, 'people' => self::people_out( $id ) );

			case 'link':
				if ( ! $full ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can share it.', 'songpress' ) );
				}
				return array( 'ok' => true, 'url' => add_query_arg( 'join', self::share_token( $id, ! empty( $in['fresh'] ) ), self::url() ) );
		}

		// pull: say I am here, then send what changed since the page last asked.
		$uid   = get_current_user_id();
		$doing = 'lyrics' === ( $in['doing'] ?? '' ) ? 'lyrics' : ( 'chat' === ( $in['doing'] ?? '' ) ? 'chat' : '' );
		$t     = time();
		$hid   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'session_here' ) . ' WHERE session_id = %d AND user_id = %d', $id, $uid ) ); // phpcs:ignore WordPress.DB
		if ( $hid ) {
			$wpdb->update( self::t( 'session_here' ), array( 'seen' => $t, 'doing' => $doing, 'name' => self::me_name() ), array( 'id' => $hid ) );
		} else {
			$quiet = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false; // two tabs can race to make the row
			$wpdb->insert( self::t( 'session_here' ), array( 'session_id' => $id, 'user_id' => $uid, 'name' => self::me_name(), 'doing' => $doing, 'seen' => $t ) );
			if ( method_exists( $wpdb, 'suppress_errors' ) ) {
				$wpdb->suppress_errors( $quiet );
			}
		}
		$since = absint( $in['since'] ?? 0 );
		$chat  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_chat' ) . ' WHERE session_id = %d AND id > %d ORDER BY id LIMIT 300', $id, $since ) ); // phpcs:ignore WordPress.DB
		$here  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_here' ) . ' WHERE session_id = %d AND seen >= %d', $id, $t - self::HERE_FOR ) ); // phpcs:ignore WordPress.DB
		$out   = array(
			'ok'     => true,
			'rev'    => (int) $s->lyrics_rev,
			'fields' => array(
				'title' => (string) $s->title, 'notes' => (string) $s->notes, 'location' => (string) $s->location, 'session_date' => (string) $s->session_date,
				'session_time' => (string) $s->session_time, 'audio_url' => (string) $s->audio_url, 'serial' => self::serial_of( $s ),
			),
			'chat'   => array_map( array( __CLASS__, 'chat_out' ), $chat ),
			'here'   => self::here_from( $here, $t, $uid ),
			'people' => self::people_out( $id ),
		);
		if ( absint( $in['rev'] ?? 0 ) !== (int) $s->lyrics_rev ) {
			$out['lyrics'] = (string) $s->lyrics;
			$out['who']    = self::runs_out( $s );
		}
		return $out;
	}

	private static function runs_out( $s ) {
		$r = json_decode( (string) $s->lyrics_who, true );
		return is_array( $r ) ? $r : array();
	}

	private static function people_out( $id ) {
		return array_map( function ( $p ) {
			return array( 'name' => (string) $p->name, 'ipi' => (string) $p->ipi, 'share' => (string) $p->share, 'uid' => (int) $p->user_id, 'key' => (string) $p->person_key );
		}, self::people( $id ) );
	}

	private static function serial_of( $s ) {
		global $wpdb;
		return (int) $s->song_id ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT serial FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE id = %d', $s->song_id ) ) : ''; // phpcs:ignore WordPress.DB
	}

	/* ---------- screens ---------- */

	public static function render() {
		if ( ! Songpress_Caps::can( 'sessions' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'You do not have access to sessions.', 'songpress' ) . '</p></div>';
		}
		$o = '<div class="songpress sp-app sp-editor sp-money spss">';
		if ( ! empty( $_GET['s_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note ok">' . esc_html( sanitize_text_field( wp_unslash( $_GET['s_ok'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$join = isset( $_GET['join'] ) ? sanitize_key( wp_unslash( $_GET['join'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the token is the permission.
		if ( '' !== $join ) {
			global $wpdb;
			$jid = preg_match( '/^[a-f0-9]{32}$/', $join ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE share_token = %s', $join ) ) : 0; // phpcs:ignore WordPress.DB
			if ( ! $jid ) {
				return $o . '<div class="spe-top"><h2>' . esc_html__( 'Writing sessions', 'songpress' ) . '</h2></div><p class="spe-note bad">' . esc_html__( 'That session link no longer works. Ask for a new one.', 'songpress' ) . '</p>' . self::render_list() . '</div>';
			}
			if ( self::add_me( $jid ) ) {
				Songpress_Audit::log( 'sessions', 'Joined a session', (string) self::get( $jid )->title );
			}
			return $o . self::render_one( $jid ) . '</div>';
		}
		$one = isset( $_GET['session'] ) ? absint( $_GET['session'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return $o . ( $one ? self::render_one( $one ) : '<div class="spe-top"><h2>' . esc_html__( 'Writing sessions', 'songpress' ) . '</h2></div>' . self::render_list() ) . '</div>';
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => 'sessions' ), $args ), remove_query_arg( array( 'session', 'join', 's_ok', 'q' ), Songpress_Editor::list_url() ) );
	}

	private static function render_list() {
		global $wpdb;
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$where = '1=1';
		$args  = array();
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$where .= ' AND ( s.title LIKE %s OR s.notes LIKE %s OR s.lyrics LIKE %s OR s.location LIKE %s )';
			array_push( $args, $like, $like, $like, $like );
		}
		$sql  = 'SELECT s.*, so.serial FROM ' . self::t() . ' s LEFT JOIN ' . Songpress_Install::table( 'songs' ) . " so ON so.id = s.song_id WHERE {$where} ORDER BY s.session_date DESC, s.id DESC LIMIT 300";
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB
		$o    = Songpress_Money::form_open( 'songpress_session_new', 'spss-form' ) . '<input type="text" name="title" placeholder="' . esc_attr__( 'Name the session (you can change it later)', 'songpress' ) . '" aria-label="' . esc_attr__( 'Session name', 'songpress' ) . '"><button class="spe-save" type="submit">' . esc_html__( 'Start a session', 'songpress' ) . '</button></form>';
		$o   .= '<form method="get" class="spe-search"><input type="hidden" name="sp_page" value="sessions"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search sessions', 'songpress' ) . '"> <button class="spe-btn" type="submit">' . esc_html__( 'Search', 'songpress' ) . '</button></form>';
		$here  = $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, COUNT(*) AS n FROM ' . self::t( 'session_here' ) . ' WHERE seen >= %d GROUP BY session_id', time() - self::HERE_FOR ) ); // phpcs:ignore WordPress.DB
		$live  = array();
		foreach ( $here as $h ) {
			$live[ (int) $h->session_id ] = (int) $h->n;
		}
		$shown = 0;
		$tb    = '<div class="spm-scroll"><table class="spm-table"><thead><tr><th>' . esc_html__( 'Date', 'songpress' ) . '</th><th>' . esc_html__( 'Session', 'songpress' ) . '</th><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th>' . esc_html__( 'With', 'songpress' ) . '</th><th>' . esc_html__( 'Chat', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( ! self::can_see( (int) $r->id ) ) {
				continue;
			}
			++$shown;
			$names = array();
			foreach ( self::people( (int) $r->id ) as $p ) {
				$names[] = $p->name;
			}
			$cn   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_chat' ) . ' WHERE session_id = %d', $r->id ) ); // phpcs:ignore WordPress.DB
			$now  = $live[ (int) $r->id ] ?? 0;
			$tb  .= '<tr><td>' . esc_html( $r->session_date ) . '</td><td><a href="' . esc_url( self::url( array( 'session' => (int) $r->id ) ) ) . '">' . esc_html( '' !== $r->title ? $r->title : __( '(untitled)', 'songpress' ) ) . '</a>' . ( $now ? ' <span class="spl-livetag">' . esc_html( sprintf( /* translators: %d: number of people */ _n( '%d here now', '%d here now', $now, 'songpress' ), $now ) ) . '</span>' : '' ) . '</td><td>' . esc_html( (string) $r->serial ) . '</td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>' . (int) $cn . '</td></tr>';
		}
		return $o . ( $shown ? $tb . '</tbody></table></div>' : '<p class="spe-help">' . esc_html__( 'No sessions yet. Start one above, then send its link to the people writing with you.', 'songpress' ) . '</p>' );
	}

	/** People who could be added to a session: everyone with a SongPress class that includes sessions. */
	private static function candidates() {
		$out = array();
		foreach ( get_users( array( 'number' => 500, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			if ( Songpress_Caps::can( 'sessions', (int) $u->ID ) ) {
				$out[] = array( 'uid' => (int) $u->ID, 'name' => (string) $u->display_name );
			}
		}
		return $out;
	}

	private static function render_one( $id ) {
		$s = $id ? self::get( $id ) : null;
		if ( ! $s || ! self::can_see( $id ) ) {
			return '<div class="spe-top">' . Songpress_Screens::back( self::url(), __( 'Sessions', 'songpress' ) ) . '<h2>' . esc_html__( 'Writing session', 'songpress' ) . '</h2></div><p class="spe-note bad">' . esc_html__( 'That session was not found, or you are not in it. Ask someone in it for its link.', 'songpress' ) . '</p>';
		}
		$full = self::full_access( $s );
		$ro   = $full ? '' : ' readonly';
		$o    = '<div class="spe-top spl-top">' . Songpress_Screens::back( self::url(), __( 'Sessions', 'songpress' ) );
		$o   .= '<input id="spl-title" class="spl-title" value="' . esc_attr( $s->title ) . '" placeholder="' . esc_attr__( 'Untitled session', 'songpress' ) . '" aria-label="' . esc_attr__( 'Session name', 'songpress' ) . '"' . $ro . '>';
		$o   .= '<span id="spl-state" class="spl-state" role="status" aria-live="polite"></span>';
		if ( Songpress_Caps::can( 'edit_any' ) ) {
			$o .= Songpress_Money::form_open( 'songpress_session_delete', 'spl-del' ) . '<input type="hidden" name="session_id" value="' . (int) $id . '"><button class="spe-btn" type="submit" onclick="return confirm(\'' . esc_js( __( 'Delete this session and its chat? This cannot be undone.', 'songpress' ) ) . '\')">' . esc_html__( 'Delete', 'songpress' ) . '</button></form>';
		}
		$o .= '</div>';

		$f   = function ( $label, $html, $cls = '' ) {
			return '<label class="spe-field ' . esc_attr( $cls ) . '"><span>' . esc_html( $label ) . '</span>' . $html . '</label>';
		};
		$o  .= '<div class="spl" id="spl">';
		$o  .= '<section class="spl-main">';
		$o  .= '<div class="spl-meta">';
		$o  .= $f( __( 'Date', 'songpress' ), '<input type="date" data-f="session_date" value="' . esc_attr( $s->session_date ) . '"' . $ro . '>' );
		$o  .= $f( __( 'Time', 'songpress' ), '<input type="time" data-f="session_time" value="' . esc_attr( $s->session_time ) . '"' . $ro . '>' );
		$o  .= $f( __( 'Where', 'songpress' ), '<input data-f="location" value="' . esc_attr( $s->location ) . '"' . $ro . '>', 'grow' );
		$o  .= $f( __( 'Work serial', 'songpress' ), '<input data-f="serial" size="8" placeholder="0378" value="' . esc_attr( self::serial_of( $s ) ) . '"' . $ro . '>' );
		$o  .= '</div>';
		$o  .= '<label class="spe-field spl-lyrics-lab"><span>' . esc_html__( 'Lyrics', 'songpress' ) . ' <small class="spl-hint">' . esc_html__( 'Everyone here can type at once. Chords in [brackets] work.', 'songpress' ) . '</small></span><span class="spl-ink" id="spl-ink"><span class="spl-back" id="spl-back" aria-hidden="true"></span><textarea id="spl-lyrics" class="spl-lyrics" spellcheck="true" rows="18" placeholder="' . esc_attr__( 'Start writing…', 'songpress' ) . '">' . esc_textarea( (string) $s->lyrics ) . '</textarea></span></label>';
		$o  .= '<label class="spl-quiet spl-colorsw"><input type="checkbox" id="spl-colors" checked> ' . esc_html__( 'Color each person\'s words', 'songpress' ) . '</label>';
		$o  .= $f( __( 'Notes', 'songpress' ), '<textarea data-f="notes" rows="4">' . esc_textarea( (string) $s->notes ) . '</textarea>' );
		$o  .= '<details class="spl-audio"' . ( '' !== (string) $s->audio_url ? ' open' : '' ) . '><summary>' . esc_html__( 'Audio', 'songpress' ) . '</summary>';
		$o  .= $f( __( 'Audio link (Media Library or any link)', 'songpress' ), '<input type="url" data-f="audio_url" value="' . esc_attr( $s->audio_url ) . '"' . $ro . '>' );
		$o  .= '<audio id="spl-player" controls preload="none"' . ( '' !== (string) $s->audio_url ? ' src="' . esc_url( $s->audio_url ) . '"' : ' hidden' ) . '></audio></details>';
		$o  .= '</section>';

		$o .= '<aside class="spl-side">';
		$o .= '<div class="spl-here" id="spl-here" aria-label="' . esc_attr__( 'Here now', 'songpress' ) . '"></div>';
		$o .= '<section class="spl-chat"><h3>' . esc_html__( 'Chat', 'songpress' ) . '</h3><div class="spl-log" id="spl-log" aria-live="polite"></div>';
		$o .= '<form class="spl-say" id="spl-say">' . '<textarea id="spl-msg" rows="2" placeholder="' . esc_attr__( 'Message (Enter sends)', 'songpress' ) . '" aria-label="' . esc_attr__( 'Message', 'songpress' ) . '"></textarea><button class="spe-save" type="submit">' . esc_html__( 'Send', 'songpress' ) . '</button></form>';
		$o .= '<label class="spl-quiet"><input type="checkbox" id="spl-quiet"> ' . esc_html__( 'Hide lyric changes', 'songpress' ) . '</label></section>';
		$o .= '<details class="spl-people" open><summary>' . esc_html__( 'People in this session', 'songpress' ) . '</summary><div id="spl-people"></div>';
		if ( $full ) {
			$o .= '<div class="spl-add"><select id="spl-pick" aria-label="' . esc_attr__( 'Add a person', 'songpress' ) . '"><option value="">' . esc_html__( 'Add someone with a login…', 'songpress' ) . '</option></select>';
			$o .= '<input id="spl-addname" placeholder="' . esc_attr__( 'or type a name', 'songpress' ) . '" aria-label="' . esc_attr__( 'Name', 'songpress' ) . '"><button type="button" class="spe-btn" id="spl-add">' . esc_html__( 'Add', 'songpress' ) . '</button></div>';
			$o .= '<p class="spe-help">' . esc_html__( 'Shares are percentages and carry over when the session becomes a work.', 'songpress' ) . '</p>';
			$o .= '<div class="spl-link"><button type="button" class="spe-btn" id="spl-share">' . esc_html__( 'Copy the join link', 'songpress' ) . '</button> <button type="button" class="spe-btn spl-quietbtn" id="spl-reshare">' . esc_html__( 'Make a new link', 'songpress' ) . '</button>';
			$o .= '<p class="spe-help">' . esc_html__( 'Anyone with a SongPress login who opens the link joins this session. A new link stops the old one working.', 'songpress' ) . '</p></div>';
		}
		$o .= '</details></aside></div>';

		$o .= '<noscript>' . Songpress_Money::form_open( 'songpress_session_chat', 'spss-say' ) . '<input type="hidden" name="session_id" value="' . (int) $id . '"><textarea name="body" rows="2" required></textarea><button class="spe-btn" type="submit">' . esc_html__( 'Send', 'songpress' ) . '</button></form></noscript>';

		$cfg = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'alt'   => admin_url( 'admin-post.php' ),
			'n'     => wp_create_nonce( 'songpress_session_live' ),
			'id'    => (int) $id,
			'rev'   => (int) $s->lyrics_rev,
			'who'   => self::runs_out( $s ),
			'key'   => Songpress_People::key_for( self::me_name() ),
			'full'  => $full,
			'me'    => self::me_name(),
			'every' => 1200,
			'users' => $full ? self::candidates() : array(),
			'i'     => array(
				'saving' => __( 'Saving…', 'songpress' ), 'saved' => __( 'Saved', 'songpress' ), 'offline' => __( 'Not connected. Your typing is kept and will be sent when the connection is back.', 'songpress' ),
				'merged' => __( 'Merged with changes from someone else', 'songpress' ), 'here' => __( 'Here now', 'songpress' ), 'you' => __( 'you', 'songpress' ), 'typing' => __( 'writing lyrics', 'songpress' ), 'chatting' => __( 'typing a message', 'songpress' ),
				'changed' => __( 'changed', 'songpress' ), 'to' => __( 'to', 'songpress' ), 'added' => __( 'added', 'songpress' ), 'removed' => __( 'removed', 'songpress' ), 'nochat' => __( 'No messages yet. Say hello.', 'songpress' ),
				'name' => __( 'Name', 'songpress' ), 'ipi' => __( 'IPI', 'songpress' ), 'share' => __( 'Share %', 'songpress' ), 'remove' => __( 'Remove', 'songpress' ), 'login' => __( 'has a login', 'songpress' ), 'nologin' => __( 'no login', 'songpress' ),
				'copied' => __( 'Link copied. Send it to the people writing with you.', 'songpress' ), 'copy' => __( 'Copy this link:', 'songpress' ), 'renew' => __( 'Make a new link? The old link will stop working.', 'songpress' ), 'total' => __( 'Shares add up to %s%%', 'songpress' ), 'nobody' => __( 'Nobody yet.', 'songpress' ),
			),
		);
		$o .= '<script>window.SP_SS=' . wp_json_encode( $cfg ) . ';</script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/session-merge.js?v=' . SONGPRESS_VERSION ) . '"></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/sessions.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		return $o;
	}
}
