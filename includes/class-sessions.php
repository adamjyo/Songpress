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

	/** Longest take, in minutes. Keeps one upload a sensible size. */
	const MAX_TAKE_MIN = 20;

	public static function init() {
		add_action( 'admin_post_songpress_session_new', array( __CLASS__, 'handle_new' ) );
		add_action( 'admin_post_songpress_session_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_songpress_session_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_songpress_session_restore', array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_songpress_session_purge', array( __CLASS__, 'handle_purge' ) );
		add_action( 'admin_post_songpress_session_chat', array( __CLASS__, 'handle_chat' ) );
		add_action( 'wp_ajax_songpress_session_live', array( __CLASS__, 'ajax_live' ) );
		add_action( 'admin_post_songpress_session_live', array( __CLASS__, 'ajax_live' ) ); // admin-ajax.php is blocked on some hosts
		add_action( 'template_redirect', array( __CLASS__, 'handle_join_new' ), 5 ); // before the app page draws
		add_filter( 'query', array( __CLASS__, 'watch_writes' ) );
	}

	/** Option holding a stamp that changes whenever any session's details, people, tracks or takes are written. */
	const STAMP = 'songpress_live_stamp';

	/** Set when this request wrote to a session table; the stamp is renewed once, at the end of the request. */
	private static $wrote = false;

	/** Pure: does this SQL write to a session's details, people, tracks or takes (not "who is here" or chat)? */
	public static function is_session_write( $sql, $prefix ) {
		$sql = (string) $sql;
		if ( false === stripos( $sql, $prefix . 'songpress_session' ) || ! preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) {
			return false;
		}
		return ! preg_match( '/' . preg_quote( $prefix, '/' ) . 'songpress_session_(here|chat)\b/i', $sql );
	}

	/** Every database write passes here: one to the session tables means checks must read the session afresh. */
	public static function watch_writes( $sql ) {
		global $wpdb;
		if ( ! self::$wrote && $wpdb && self::is_session_write( $sql, $wpdb->prefix ) ) {
			self::$wrote = true;
			add_action( 'shutdown', array( __CLASS__, 'renew_stamp' ), 0 );
		}
		return $sql;
	}

	public static function renew_stamp() {
		update_option( self::STAMP, uniqid( '', true ), true );
	}

	/** May the current user start sessions? Contributors only join the ones they are invited to. */
	public static function can_start() {
		return Songpress_Caps::can( 'sessions' ) && ( Songpress_Caps::can( 'create' ) || Songpress_Caps::can( 'edit_any' ) );
	}

	/** The session a join link opens, or null. */
	public static function by_token( $token ) {
		global $wpdb;
		$token = (string) $token;
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, title FROM ' . self::t() . ' WHERE share_token = %s AND archived_at IS NULL', $token ) ); // phpcs:ignore WordPress.DB
	}

	/** What a new guest typed, checked. Returns array( name, email, error ). Pure but for the email check. */
	public static function check_new_guest( $name, $email, $pass ) {
		$name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
		$email = trim( sanitize_email( (string) $email ) );
		if ( '' === Songpress_People::key_for( $name ) || mb_strlen( $name ) > 80 ) {
			return array( $name, $email, __( 'Type your name as it should appear in the credits.', 'songpress' ) );
		}
		if ( ! is_email( $email ) ) {
			return array( $name, $email, __( 'That email address does not look right.', 'songpress' ) );
		}
		if ( strlen( (string) $pass ) < 8 ) {
			return array( $name, $email, __( 'Choose a password of at least 8 characters.', 'songpress' ) );
		}
		return array( $name, $email, '' );
	}

	/**
	 * Someone with no login opened a join link and filled in "Make my account and join": make them a user and a person
	 * profile, give them the Contributor class (which sees only the sessions they are in), sign them in and take them to the session. Name and email must not already belong to someone, so a link can
	 * never be used to get into another person's account. At most 5 new accounts an hour from one address.
	 */
	public static function handle_join_new() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['sp_join_new'] ) || is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
			return;
		}
		$token = sanitize_key( wp_unslash( $_POST['sp_join_new'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$back  = function ( $err, $name = '', $email = '' ) use ( $token ) {
			set_transient( 'sp_join_err_' . md5( $token . self::ip() ), array( $err, $name, $email ), 300 );
			wp_safe_redirect( add_query_arg( array( 'join' => $token, 'sp_join' => 'new' ), remove_query_arg( array( 'sp_join' ) ) ) );
			exit;
		};
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'songpress_join_' . $token ) ) {
			$back( __( 'This page was open too long. Try again.', 'songpress' ) );
		}
		$s = self::by_token( $token );
		if ( ! $s ) {
			$back( __( 'That session link no longer works. Ask for a new one.', 'songpress' ) );
		}
		if ( '' !== (string) ( $_POST['website'] ?? '' ) ) { // a field people never see: only robots fill it in
			$back( '' );
		}
		list( $name, $email, $err ) = self::check_new_guest( wp_unslash( $_POST['name'] ?? '' ), wp_unslash( $_POST['email'] ?? '' ), (string) wp_unslash( $_POST['password'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked there; a password is not changed.
		if ( '' !== $err ) {
			$back( $err, $name, $email );
		}
		if ( email_exists( $email ) ) {
			$back( __( 'That email already has an account here. Log in below instead.', 'songpress' ), $name, '' );
		}
		$taken = get_users( array( 'meta_key' => Songpress_People::KEY_META, 'meta_value' => Songpress_People::key_for( $name ), 'number' => 1, 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$same = get_user_by( 'login', Songpress_People::username_for( $name ) ); // an older account under this name, not yet linked to a person
		if ( ! $taken && $same && Songpress_People::key_for( $same->display_name ) === Songpress_People::key_for( $name ) ) {
			$taken = array( (int) $same->ID );
		}
		if ( $taken ) {
			$back( __( 'Someone with that name already has an account here. Log in below, or ask the person who sent the link for a password link.', 'songpress' ), $name, $email );
		}
		$rate = 'sp_join_rate_' . md5( self::ip() );
		$made = (int) get_transient( $rate );
		if ( $made >= 5 ) {
			$back( __( 'Too many new accounts from here in the last hour. Try again later.', 'songpress' ), $name, $email );
		}
		$uid = Songpress_People::ensure_user( $name );
		if ( ! $uid ) {
			$back( __( 'The account could not be made. Ask the person who sent the link to add you.', 'songpress' ), $name, $email );
		}
		wp_update_user( array( 'ID' => $uid, 'user_email' => $email, 'user_pass' => (string) wp_unslash( $_POST['password'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password is stored as typed (hashed by WordPress).
		Songpress_Caps::assign( $uid, 'contributor' );
		Songpress_Profiles::upsert( 'person', $name, array( 'email' => $email ) );
		set_transient( $rate, $made + 1, HOUR_IN_SECONDS );
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true );
		self::add_me( (int) $s->id );
		Songpress_Audit::log( 'sessions', 'Made an account from a session link', (string) $s->title, array( 'name' => $name ), $uid );
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'sessions', 'session' => (int) $s->id ), remove_query_arg( array( 'join', 'sp_join' ) ) ) );
		exit;
	}

	private static function ip() {
		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}

	/** The page a join link shows to someone not signed in: log in, or make an account and join. '' when the link is not a session's. */
	public static function join_screen( $token ) {
		$s = self::by_token( $token );
		if ( ! $s ) {
			return '';
		}
		$e    = get_transient( 'sp_join_err_' . md5( $token . self::ip() ) );
		$e    = is_array( $e ) ? $e : array( '', '', '' );
		$here = remove_query_arg( array( 'sp_login', 'sp_join' ) );
		$t    = '' !== trim( (string) $s->title ) ? $s->title : __( 'a writing session', 'songpress' );
		$o    = '<div class="sp-login"><main><img class="sp-login-logo" src="' . esc_url( SONGPRESS_URL . 'assets/stacked-amber.svg' ) . '" alt="SongPress">';
		$o   .= '<section class="sp-card"><h1>' . esc_html__( 'You are invited to write', 'songpress' ) . '</h1><p class="sp-sub">' . sprintf( /* translators: %s: session name */ esc_html__( 'Join %s: the lyrics, the chat and the people writing it.', 'songpress' ), '<b>' . esc_html( $t ) . '</b>' ) . '</p>';
		if ( '' !== $e[0] ) {
			$o .= '<p class="sp-err" role="alert">' . esc_html( $e[0] ) . '</p>';
		}
		if ( isset( $_GET['sp_login'] ) && 'failed' === $_GET['sp_login'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="sp-err" role="alert">' . esc_html__( 'That username or password did not work. Check them and try again.', 'songpress' ) . '</p>';
		}
		$o .= '<h2 class="sp-join-h">' . esc_html__( 'New here? Make an account', 'songpress' ) . '</h2>';
		$o .= '<form method="post" action="' . esc_url( $here ) . '">' . wp_nonce_field( 'songpress_join_' . $token, '_wpnonce', false, false ) . '<input type="hidden" name="sp_join_new" value="' . esc_attr( $token ) . '">';
		$o .= '<label for="sp-jn">' . esc_html__( 'Your name, as it should appear in the credits', 'songpress' ) . '</label><input id="sp-jn" name="name" type="text" required autocomplete="name" value="' . esc_attr( $e[1] ) . '">';
		$o .= '<label for="sp-je">' . esc_html__( 'Email', 'songpress' ) . '</label><input id="sp-je" name="email" type="email" required autocomplete="email" value="' . esc_attr( $e[2] ) . '">';
		$o .= '<label for="sp-jp">' . esc_html__( 'Choose a password (8 characters or more)', 'songpress' ) . '</label><input id="sp-jp" name="password" type="password" minlength="8" required autocomplete="new-password">';
		$o .= '<input name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">';
		$o .= '<button type="submit">' . esc_html__( 'Make my account and join', 'songpress' ) . '</button>';
		$o .= '<p class="sp-sub">' . esc_html__( 'You join as a Contributor: you can see the catalog and the sessions you are invited to.', 'songpress' ) . '</p></form>';
		$o .= '<h2 class="sp-join-h">' . esc_html__( 'Already have a login?', 'songpress' ) . '</h2>';
		$o .= '<form method="post" action="' . esc_url( site_url( 'wp-login.php', 'login_post' ) ) . '"><label for="sp-u">' . esc_html__( 'Username or email', 'songpress' ) . '</label><input id="sp-u" name="log" type="text" required autocomplete="username"><label for="sp-p">' . esc_html__( 'Password', 'songpress' ) . '</label><input id="sp-p" name="pwd" type="password" required autocomplete="current-password">';
		$o .= '<input type="hidden" name="rememberme" value="forever"><input type="hidden" name="sp_app" value="1"><input type="hidden" name="redirect_to" value="' . esc_url( $here ) . '"><button type="submit">' . esc_html__( 'Log in and join', 'songpress' ) . '</button></form>';
		return $o . '</section></main></div>';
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

	/**
	 * The cowriter split sheet for the work this session made: an agreement with a signing link for each writer, the
	 * same as Agreements makes, so it is listed there too. Made once; asking again returns the same links.
	 */
	public static function split_sheet( $s ) {
		global $wpdb;
		$song = (int) $s->song_id ? Songpress_Songs::get( (int) $s->song_id ) : null;
		if ( ! $song ) {
			return array( 'ok' => false, 'error' => __( 'Make it a work first: the split sheet lists the writers and shares on the work.', 'songpress' ) );
		}
		$aid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'agreements' ) . " WHERE song_id = %d AND kind = 'split' ORDER BY id DESC LIMIT 1", (int) $song->id ) ); // phpcs:ignore WordPress.DB
		$new = false;
		if ( ! $aid ) {
			$aid = Songpress_Agreements::create( (int) $song->id, 'split' );
			$new = true;
			if ( $aid ) {
				Songpress_Audit::log( 'agreements', 'Started a split sheet from a session', (string) $song->serial );
			}
		}
		$out = array();
		foreach ( (array) Songpress_Agreements::signers( $aid ) as $g ) {
			$out[] = array( 'name' => (string) $g->name, 'share' => (string) $g->share, 'signed' => ! empty( $g->signed_at ), 'url' => Songpress_Agreements::sign_url( (string) $g->token ) );
		}
		if ( ! $out ) {
			return array( 'ok' => false, 'error' => __( 'The work has no writers yet. Add the people in the session, then update the work.', 'songpress' ) );
		}
		return array( 'ok' => true, 'new' => $new, 'serial' => (string) $song->serial, 'signers' => $out );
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
		if ( 'work' === $kind ) {
			$j = json_decode( (string) $body, true );
			return is_array( $j ) ? ( empty( $j['new'] ) ? 'Updated work ' : 'Made it a work: ' ) . ( $j['serial'] ?? '' ) . ' ' . ( $j['title'] ?? '' ) : (string) $body;
		}
		if ( 'take' === $kind ) {
			return 'Recorded a take: ' . (string) $body;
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
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT owner_user_id, archived_at FROM ' . self::t() . ' WHERE id = %d', $sid ) ); // phpcs:ignore WordPress.DB
		if ( ! $s || ! empty( $s->archived_at ) ) {
			return false; // an archived session is only for Managers, who can bring it back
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

	/** Does a pull need to write "I am here"? Only when what I am doing changed, or the last write is getting old. Pure. */
	public static function here_due( $seen, $was, $now, $doing ) {
		return $was !== $doing || $now - $seen >= self::HERE_EVERY;
	}

	/** Seconds between "I am here" writes. Well inside HERE_FOR, so nobody drops off the list between writes. */
	const HERE_EVERY = 8;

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
		if ( 'work' === $c->kind ) {
			$j           = json_decode( (string) $c->body, true );
			$out['body'] = is_array( $j ) ? trim( ( $j['serial'] ?? '' ) . ' ' . ( $j['title'] ?? '' ) ) : '';
			$out['new']  = is_array( $j ) && ! empty( $j['new'] );
		}
		if ( 'lyric' === $c->kind ) {
			$j           = json_decode( (string) $c->body, true );
			$out['from'] = is_array( $j ) ? (string) ( $j['from'] ?? '' ) : '';
			$out['to']   = is_array( $j ) ? (string) ( $j['to'] ?? '' ) : '';
			$out['body'] = '';
		}
		return $out;
	}

	/* ---------- takes ---------- */

	public static function takes( $sid ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_takes' ) . ' WHERE session_id = %d ORDER BY id', $sid ) ); // phpcs:ignore WordPress.DB
	}

	public static function take( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_takes' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	/** One take as the page shows it. */
	public static function take_out( $t ) {
		$t = (object) $t;
		return array(
			'id' => (int) $t->id, 'name' => (string) $t->name, 'who' => (string) $t->author, 'key' => Songpress_People::key_for( (string) $t->author ), 'url' => (string) $t->url,
			'ms' => (int) $t->duration_ms, 'lag' => (int) $t->lag_ms, 'bpm' => (int) $t->bpm, 'at' => (string) $t->created_at, 'mine' => (int) $t->user_id && (int) $t->user_id === get_current_user_id(),
			'rate' => (int) ( $t->rate ?? 0 ), 'off' => (int) ( $t->offset_ms ?? 0 ), 'tin' => (int) ( $t->trim_in_ms ?? 0 ), 'tout' => (int) ( $t->trim_out_ms ?? 0 ),
			'fin' => (int) ( $t->fade_in_ms ?? 0 ), 'fout' => (int) ( $t->fade_out_ms ?? 0 ), 'loop' => (int) ( $t->loop_ms ?? 0 ), 'comp' => (int) ( $t->comp_of ?? 0 ),
			'gain' => isset( $t->gain ) ? (int) $t->gain : 100, 'mute' => ! empty( $t->muted ), 'mix' => ! empty( $t->is_mix ), 'track' => (int) ( $t->track_id ?? 0 ), 'bin' => ! empty( $t->binned ),
			'rev' => (int) ( $t->rev ?? 0 ),
		);
	}

	/** Keep a take that is already in the Media Library, and say so in the chat. Public for the tests. */
	public static function add_take( $sid, $att, $url, $name, $ms, $lag, $bpm, $more = array() ) {
		global $wpdb;
		$now  = current_time( 'mysql' );
		$who  = self::me_name();
		$name = trim( sanitize_text_field( (string) $name ) );
		if ( '' === $name ) {
			$name = sprintf( /* translators: %d: a number */ __( 'Take %d', 'songpress' ), 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_takes' ) . ' WHERE session_id = %d', $sid ) ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->insert(
			self::t( 'session_takes' ),
			array(
				'session_id' => (int) $sid, 'user_id' => get_current_user_id(), 'author' => $who, 'name' => mb_substr( $name, 0, 190 ), 'attachment_id' => (int) $att, 'url' => esc_url_raw( $url ),
				'duration_ms' => max( 0, min( self::MAX_TAKE_MIN * 60000, (int) $ms ) ), 'lag_ms' => max( 0, min( 2000, (int) $lag ) ), 'bpm' => max( 0, min( 400, (int) $bpm ) ), 'created_at' => $now,
			) + self::track_fields( $more )
		);
		$tid = (int) $wpdb->insert_id;
		$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => (int) $sid, 'author' => $who, 'user_id' => get_current_user_id(), 'kind' => 'take', 'body' => $name, 'audio_url' => esc_url_raw( $url ), 'created_at' => $now ) );
		$wpdb->update( self::t(), array( 'updated_at' => $now ), array( 'id' => (int) $sid ) );
		return $tid;
	}

	/* ---------- tracks ---------- */

	const COLORS = array( '#7dffb3', '#7eb6ff', '#ff9900', '#c79bff', '#ff7eb6', '#ffe27e', '#7ef0ff', '#ff9f7e' );

	/** The session's tracks, top to bottom. Takes from before there were tracks each get one, once. */
	public static function tracks( $sid ) {
		global $wpdb;
		$loose = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, author, is_mix FROM ' . self::t( 'session_takes' ) . ' WHERE session_id = %d AND track_id = 0 ORDER BY id', $sid ) ); // phpcs:ignore WordPress.DB
		foreach ( $loose as $tk ) {
			$tr = self::add_track( $sid, $tk->is_mix ? __( 'Bounces', 'songpress' ) : ( '' !== (string) $tk->name ? $tk->name : $tk->author ), '', $tk->is_mix ? 1 : 0 );
			$wpdb->update( self::t( 'session_takes' ), array( 'track_id' => $tr ), array( 'id' => (int) $tk->id ) );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_tracks' ) . ' WHERE session_id = %d ORDER BY position, id', $sid ) ); // phpcs:ignore WordPress.DB
	}

	public static function track( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_tracks' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	/** A new track at the bottom, in the next color. */
	public static function add_track( $sid, $name, $color = '', $muted = 0 ) {
		global $wpdb;
		$n    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_tracks' ) . ' WHERE session_id = %d', $sid ) ); // phpcs:ignore WordPress.DB
		$pos  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . self::t( 'session_tracks' ) . ' WHERE session_id = %d', $sid ) ); // phpcs:ignore WordPress.DB
		$name = trim( sanitize_text_field( (string) $name ) );
		$wpdb->insert(
			self::t( 'session_tracks' ),
			array(
				'session_id' => (int) $sid, 'name' => mb_substr( '' !== $name ? $name : sprintf( /* translators: %d: a number */ __( 'Track %d', 'songpress' ), $n + 1 ), 0, 190 ),
				'color' => preg_match( '/^#[0-9a-f]{6}$/i', (string) $color ) ? $color : self::COLORS[ $n % count( self::COLORS ) ],
				'gain' => 100, 'pan' => 0, 'muted' => $muted ? 1 : 0, 'position' => $n ? $pos + 1 : 0, 'user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * The session's drum loop, kept tidy: on or off, its volume, and a row of steps (1 = hit) for each drum (kick,
	 * snare, side stick, hi-hat, open hat, ride, crash, tom, floor tom), up to 32 steps of sixteenth notes.
	 * Anything else is dropped.
	 */
	public static function clean_drums( $json ) {
		$d = json_decode( (string) $json, true );
		if ( ! is_array( $d ) ) {
			return '';
		}
		$out = array( 'on' => empty( $d['on'] ) ? 0 : 1, 'vol' => max( 0, min( 150, (int) ( $d['vol'] ?? 80 ) ) ) );
		foreach ( array( 'k', 's', 'x', 'h', 'o', 'r', 'c', 't', 'f' ) as $v ) {
			$out[ $v ] = substr( preg_replace( '/[^01]/', '', (string) ( $d[ $v ] ?? '' ) ), 0, 32 );
		}
		return wp_json_encode( $out );
	}

	/**
	 * Markers on the timeline, shared by everyone: a JSON list of { t: start in milliseconds from bar 1, e: end (optional,
	 * after t), n: name }, sorted by
	 * time, at most 200, names up to 40 characters. Anything else is dropped. Returns '' when there are none.
	 */
	public static function clean_markers( $json ) {
		$d = json_decode( (string) $json, true );
		if ( ! is_array( $d ) ) {
			return '';
		}
		$out = array();
		foreach ( $d as $m ) {
			if ( ! is_array( $m ) || ! isset( $m['t'] ) || ! is_numeric( $m['t'] ) ) {
				continue;
			}
			$n     = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) ( $m['n'] ?? '' ) ) ) );
			$t     = max( 0, min( self::MAX_TAKE_MIN * 60000 * 4, (int) round( (float) $m['t'] ) ) );
			$one   = array( 't' => $t, 'n' => mb_substr( $n, 0, 40 ) );
			if ( isset( $m['e'] ) && is_numeric( $m['e'] ) && (int) round( (float) $m['e'] ) > $t ) { // the section's end, when it has one
				$one['e'] = min( self::MAX_TAKE_MIN * 60000 * 4, (int) round( (float) $m['e'] ) );
			}
			if ( isset( $m['c'] ) && preg_match( '/^#[0-9a-f]{6}$/i', (string) $m['c'] ) ) { // its color, when not the usual one
				$one['c'] = strtolower( (string) $m['c'] );
			}
			$out[] = $one;
			if ( count( $out ) >= 200 ) {
				break;
			}
		}
		usort( $out, function ( $a, $b ) {
			return $a['t'] - $b['t'];
		} );
		return $out ? wp_json_encode( $out ) : '';
	}

	/** A tempo written in a file name, such as "Night drive 92bpm.mp3", "beat_140_BPM.wav" or "BPM 85 - idea.mp3"; 0 when there is none. */
	public static function bpm_in_name( $name ) {
		if ( preg_match( '/(?<![0-9])([0-9]{2,3}(?:\.[0-9]+)?)\s*[-_ ]?\s*bpm/i', (string) $name, $m ) || preg_match( '/bpm\s*[-_ :=]?\s*([0-9]{2,3}(?:\.[0-9]+)?)(?![0-9])/i', (string) $name, $m ) ) {
			$b = (int) round( (float) $m[1] );
			return $b >= 30 && $b <= 300 ? $b : 0;
		}
		return 0;
	}

	/** The file name at the end of an address, decoded: "Night%20drive.mp3" becomes "Night drive.mp3". */
	public static function file_name( $url ) {
		$path = (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( (string) $url, PHP_URL_PATH ) : parse_url( (string) $url, PHP_URL_PATH ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return sanitize_text_field( rawurldecode( basename( $path ) ) );
	}

	/**
	 * The name the starter's region carries: the file's own name, with the tempo in it. A name that already says its
	 * tempo is kept as it is; otherwise the tempo goes in before the extension: "Night drive (92 BPM).mp3".
	 */
	public static function starter_file_label( $url, $tempo ) {
		$f = self::file_name( $url );
		if ( '' === $f || self::bpm_in_name( $f ) || $tempo < 30 || $tempo > 300 ) {
			return $f;
		}
		$dot = strrpos( $f, '.' );
		$ext = false !== $dot && $dot > 0 ? substr( $f, $dot ) : '';
		$at  = '' !== $ext ? substr( $f, 0, $dot ) : $f;
		/* translators: 1: file name without its extension, 2: tempo in beats per minute, 3: the extension, such as .mp3 */
		return sprintf( __( '%1$s (%2$d BPM)%3$s', 'songpress' ), $at, (int) $tempo, $ext );
	}

	public static function track_out( $t ) {
		$t    = (object) $t;
		$icon = (string) ( $t->icon ?? '' );
		$pic  = self::icon_pic( $icon );
		return array( 'id' => (int) $t->id, 'name' => (string) $t->name, 'color' => (string) $t->color, 'gain' => (int) $t->gain, 'pan' => (int) $t->pan, 'mute' => ! empty( $t->muted ), 'pos' => (int) $t->position, 'icon' => $pic ? $icon : ( 0 === strpos( $icon, 'g:' ) ? $icon : '' ), 'iurl' => $pic ? $pic[0] : '', 'icrop' => $pic ? $pic[1] : false, 'song' => (int) ( $t->song_id ?? 0 ), 'rev' => (int) ( $t->rev ?? 0 ) );
	}

	/**
	 * A change made offline (offline=1) names the rev of the take or track it was made on (base). When someone else
	 * changed it since, the change is refused with what it is now and who changed it, so the page can ask: use mine,
	 * or keep theirs. Changes made online are not checked: the newest wins, as always. null when the change can go.
	 */
	public static function stale( $row, $in, $kind ) {
		$by = (int) ( $row->rev_by ?? 0 );
		if ( empty( $in['offline'] ) || ! isset( $in['base'] ) || '' === $in['base'] || (int) $in['base'] === (int) ( $row->rev ?? 0 ) || ( $by && get_current_user_id() === $by ) ) {
			return null; // my own newer change (an earlier one from the same outbox) does not count
		}
		$who = $by && function_exists( 'get_userdata' ) && ( $u = get_userdata( $by ) ) ? (string) $u->display_name : '';
		return array(
			'ok'       => false,
			'conflict' => true,
			'rev'      => (int) ( $row->rev ?? 0 ),
			'who'      => $who,
			$kind      => 'take' === $kind ? self::take_out( $row ) : self::track_out( $row ),
		);
	}

	/** The change counter for an edit someone makes to a take or track row. */
	public static function bump( $row ) {
		return array( 'rev' => 1 + (int) ( $row->rev ?? 0 ), 'rev_by' => get_current_user_id() );
	}

	/* ---------- the starter: a work's audio to write over ---------- */

	/** The audio a work can lend a session: its Media Library file, or a link to a sound file. '' when it has none. */
	public static function starter_audio( $w ) {
		if ( (int) ( $w->audio_id ?? 0 ) && function_exists( 'wp_get_attachment_url' ) ) {
			$u = (string) wp_get_attachment_url( (int) $w->audio_id );
			if ( '' !== $u ) {
				return $u;
			}
		}
		$u = trim( (string) ( $w->audio_url ?? '' ) );
		return preg_match( '~^https?://[^\s]+\.(mp3|wav|m4a|aac|ogg|oga|opus|flac|webm)(\?[^\s]*)?$~i', $u ) ? esc_url_raw( $u ) : '';
	}

	/** Works whose writing stage (or older status) is Starter, newest first, with their audio. */
	public static function starters() {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$rows = $wpdb->get_results( "SELECT id, serial, title, stage, status, tempo, time_signature, musical_key, audio_id, audio_url, updated_at FROM {$t} WHERE archived_at IS NULL AND ( LOWER(stage) = 'starter' OR ( stage = '' AND status = 'starter' ) ) ORDER BY updated_at DESC, id DESC LIMIT 300" ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $w ) {
			$url   = self::starter_audio( $w );
			$info  = '' !== $url ? Songpress_Media::audio_info_for( (int) $w->audio_id, $url ) : array( 'tempo' => 0, 'key' => '' ); // "... Suno | 106bpm | G (Punk)"
			$inf   = $info['tempo'] ? $info['tempo'] : self::bpm_in_name( self::file_name( $url ) );
			$tempo = $inf ? $inf : (int) $w->tempo; // the tempo in the file's name or title wins: it is the file's own tempo
			$key   = '' !== $info['key'] ? $info['key'] : (string) $w->musical_key; // so does its key
			$out[] = array( 'id' => (int) $w->id, 'serial' => (string) $w->serial, 'title' => '' !== trim( (string) $w->title ) ? (string) $w->title : __( 'Untitled', 'songpress' ), 'url' => $url, 'tempo' => $tempo, 'key' => $key, 'file' => '' !== $url ? self::starter_file_label( $url, $tempo ) : '' );
		}
		return $out;
	}

	/** A starter track's name: its audio file's full name (the name it was uploaded with, else the saved file name), without the extension. */
	public static function starter_track_name( $w ) {
		$wr  = Songpress_Songs::get( (int) $w['id'] );
		$att = $wr ? (int) $wr->audio_id : 0;
		$n   = $att && function_exists( 'get_the_title' ) ? trim( html_entity_decode( (string) get_the_title( $att ), ENT_QUOTES ) ) : '';
		if ( '' === $n ) {
			$n = trim( preg_replace( '/\.[a-z0-9]{2,4}$/i', '', self::file_name( (string) $w['url'] ) ) );
		}
		return '' !== $n ? $n : sprintf( /* translators: %s: work title */ __( 'Starter: %s', 'songpress' ), $w['title'] );
	}

	/** The session's starter track, if it has one. */
	public static function starter_track( $sid ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_tracks' ) . ' WHERE session_id = %d AND song_id > 0 ORDER BY id LIMIT 1', $sid ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Put a starter work's audio on the session's starter track, at the top, replacing the starter it had: a
	 * session has one starter. The region points at the work's own file, which deleting the region never removes.
	 * A session with nothing recorded yet takes the starter's tempo and key (the ones in its file's name or title first, then the work's) and time signature.
	 */
	public static function set_starter( $s, $song_id ) {
		global $wpdb;
		$id = (int) $s->id;
		$w  = null;
		foreach ( self::starters() as $x ) {
			if ( $x['id'] === (int) $song_id ) {
				$w = $x;
			}
		}
		if ( ! $w ) {
			return __( 'That work is not a starter any more.', 'songpress' );
		}
		if ( '' === $w['url'] ) {
			return __( 'That starter has no audio. Add an MP3 to the work first.', 'songpress' );
		}
		$name  = self::starter_track_name( $w ); // the audio file's full name, as Adam names his files
		$other = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_takes' ) . ' WHERE session_id = %d', $id ) ); // phpcs:ignore WordPress.DB
		$tr    = self::starter_track( $id );
		if ( $tr ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_takes' ) . ' WHERE track_id = %d', $tr->id ) ) as $tk ) { // phpcs:ignore WordPress.DB
				self::drop_take( $tk );
				--$other;
			}
			$wpdb->update( self::t( 'session_tracks' ), array( 'song_id' => (int) $w['id'], 'name' => mb_substr( $name, 0, 190 ) ), array( 'id' => (int) $tr->id ) );
			$tid = (int) $tr->id;
		} else {
			$tid = self::add_track( $id, $name, '#e9eaec' );
			$top = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(position) FROM ' . self::t( 'session_tracks' ) . ' WHERE session_id = %d', $id ) ); // phpcs:ignore WordPress.DB
			$wpdb->update( self::t( 'session_tracks' ), array( 'song_id' => (int) $w['id'], 'position' => $top - 1, 'icon' => 'g:loop' ), array( 'id' => $tid ) );
		}
		$ms = 0;
		$wr = Songpress_Songs::get( (int) $w['id'] );
		if ( $wr && (int) $wr->audio_id && function_exists( 'wp_get_attachment_metadata' ) ) {
			$meta = wp_get_attachment_metadata( (int) $wr->audio_id );
			$ms   = isset( $meta['length'] ) ? (int) round( (float) $meta['length'] * 1000 ) : 0;
		}
		self::add_take( $id, 0, $w['url'], '' !== $w['file'] ? $w['file'] : $name, $ms, 0, $w['tempo'], array( 'track' => $tid ) );
		if ( $other <= 0 && $wr ) {
			$row = array();
			if ( $w['tempo'] >= 30 && $w['tempo'] <= 300 ) {
				$row['tempo'] = $w['tempo'];
			}
			if ( preg_match( '/^(\d{1,2})\/(2|4|8|16)$/', trim( (string) $wr->time_signature ) ) ) {
				$row['meter'] = trim( (string) $wr->time_signature );
			}
			if ( '' !== trim( (string) $w['key'] ) ) {
				$row['musical_key'] = mb_substr( trim( (string) $w['key'] ), 0, 12 );
			}
			if ( $row ) {
				$wpdb->update( self::t(), $row, array( 'id' => $id ) );
			}
		}
		return $tid;
	}

	/* ---------- track icons ---------- */

	/** The built-in track icons. The pictures are drawn by the page (session-daw.js); these are their names. */
	const ICONS = array( 'vox', 'choir', 'guitar', 'acoustic', 'bass', 'keys', 'synth', 'drums', 'perc', 'strings', 'brass', 'sax', 'wave', 'loop', 'fx', 'head' );

	/** Images uploaded as track icons carry this, so the picker can offer them again. */
	const ICON_META = '_sp_track_icon';

	/**
	 * A track icon, checked: '' (none), 'g:name' (built in), 'a:ID' (an image in the Media Library) or 'p:ID'
	 * (a SongPress profile's photo). Null when it is none of those.
	 */
	public static function clean_icon( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^g:([a-z]+)$/', $v, $m ) ) {
			return in_array( $m[1], self::ICONS, true ) ? $v : null;
		}
		if ( preg_match( '/^([ap]):(\d{1,18})$/', $v, $m ) ) {
			return self::icon_pic( $m[1] . ':' . (int) $m[2] ) ? $m[1] . ':' . (int) $m[2] : null;
		}
		return null;
	}

	/** The picture for an 'a:' or 'p:' icon: its URL, and whether it is a picture-maker image to crop to its circle. */
	public static function icon_pic( $v ) {
		if ( ! preg_match( '/^([ap]):(\d+)$/', (string) $v, $m ) ) {
			return null;
		}
		$id = (int) $m[2];
		if ( 'p' === $m[1] ) {
			global $wpdb;
			$p = $wpdb->get_row( $wpdb->prepare( 'SELECT id, photo_id, photo_url FROM ' . Songpress_Install::table( 'profiles' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
			if ( ! $p ) {
				return null;
			}
			if ( ! (int) $p->photo_id ) {
				$u = esc_url_raw( (string) $p->photo_url );
				return '' !== $u ? array( $u, false ) : null;
			}
			$id = (int) $p->photo_id;
		}
		if ( ! function_exists( 'wp_attachment_is_image' ) || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$u = wp_get_attachment_image_url( $id, 'thumbnail' );
		return $u ? array( (string) $u, (bool) get_post_meta( $id, '_sp_icon', true ) ) : null;
	}

	/** What the icon picker offers beyond the built-in set: icons people uploaded for tracks, and profile photos. */
	public static function icon_choices() {
		global $wpdb;
		$up = array();
		$ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 60, 'fields' => 'ids', 'meta_key' => self::ICON_META, 'orderby' => 'ID', 'order' => 'DESC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( (array) $ids as $aid ) {
			$pic = self::icon_pic( 'a:' . (int) $aid );
			if ( $pic ) {
				$up[] = array( 'icon' => 'a:' . (int) $aid, 'url' => $pic[0], 'crop' => $pic[1], 'name' => (string) get_the_title( $aid ) );
			}
		}
		$db = array();
		$rows = $wpdb->get_results( 'SELECT id, kind, name, photo_id, photo_url FROM ' . Songpress_Install::table( 'profiles' ) . " WHERE kind IN ('person','band') AND ( photo_id > 0 OR ( photo_url IS NOT NULL AND photo_url <> '' ) ) ORDER BY kind DESC, name LIMIT 400" ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $p ) {
			$pic = self::icon_pic( 'p:' . (int) $p->id );
			if ( $pic ) {
				$db[] = array( 'icon' => 'p:' . (int) $p->id, 'url' => $pic[0], 'crop' => $pic[1], 'name' => (string) $p->name, 'kind' => (string) $p->kind );
			}
		}
		return array( 'uploaded' => $up, 'songpress' => $db );
	}

	/** An image from the page, saved to the Media Library as a track icon. Returns its attachment id, or an error to show. */
	private static function upload_icon( $sid ) {
		if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return __( 'The picture did not arrive. Try again.', 'songpress' );
		}
		if ( (int) $_FILES['file']['size'] > 4 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return __( 'That picture is too big. Use one under 4 MB.', 'songpress' );
		}
		$info  = @getimagesize( $_FILES['file']['tmp_name'] ); // phpcs:ignore
		$types = array( IMAGETYPE_PNG => array( 'png', 'image/png' ), IMAGETYPE_JPEG => array( 'jpg', 'image/jpeg' ), IMAGETYPE_GIF => array( 'gif', 'image/gif' ) );
		if ( defined( 'IMAGETYPE_WEBP' ) ) {
			$types[ IMAGETYPE_WEBP ] = array( 'webp', 'image/webp' );
		}
		if ( ! $info || ! isset( $types[ $info[2] ] ) || $info[0] > 4000 || $info[1] > 4000 ) {
			return __( 'That is not a picture SongPress can use. Use a PNG, JPG, GIF or WebP.', 'songpress' );
		}
		$t = $types[ $info[2] ];
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$name = isset( $_FILES['file']['name'] ) ? pathinfo( sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ), PATHINFO_FILENAME ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_FILES['file']['name'] = sanitize_file_name( 'track-icon-' . ( '' !== $name ? $name : $sid ) . '.' . $t[0] );
		$_FILES['file']['type'] = $t[1];
		$att = media_handle_upload( 'file', 0, array( 'post_title' => '' !== $name ? $name : __( 'Track icon', 'songpress' ) ), array( 'test_form' => false, 'mimes' => array( $t[0] => $t[1] ) ) );
		if ( is_wp_error( $att ) ) {
			return $att->get_error_message();
		}
		update_post_meta( $att, self::ICON_META, (int) $sid );
		return (int) $att;
	}

	/** Track settings from the page, kept in range: where it starts, what is cut from each end, volume, mute. */
	public static function track_fields( array $in ) {
		$row = array();
		$cap = self::MAX_TAKE_MIN * 60000 * 3;
		foreach ( array( 'off' => 'offset_ms', 'tin' => 'trim_in_ms', 'tout' => 'trim_out_ms', 'fin' => 'fade_in_ms', 'fout' => 'fade_out_ms', 'loop' => 'loop_ms' ) as $k => $col ) {
			if ( isset( $in[ $k ] ) && '' !== $in[ $k ] ) {
				$row[ $col ] = max( 0, min( $cap, (int) $in[ $k ] ) );
			}
		}
		if ( isset( $in['gain'] ) && '' !== $in['gain'] ) {
			$row['gain'] = max( 0, min( 200, (int) $in['gain'] ) );
		}
		if ( isset( $in['mute'] ) && '' !== $in['mute'] ) {
			$row['muted'] = $in['mute'] && 'false' !== $in['mute'] ? 1 : 0;
		}
		if ( isset( $in['track'] ) && absint( $in['track'] ) ) {
			$row['track_id'] = absint( $in['track'] );
		}
		if ( isset( $in['rate'] ) && in_array( (int) $in['rate'], array( 8000, 11025, 12000, 16000, 22050, 24000, 32000, 44100, 48000 ), true ) ) {
			$row['rate'] = (int) $in['rate'];
		}
		return $row;
	}

	/**
	 * Quick Swipe Comping, the way Logic does it. A track's takes stay whole; what plays is the comp: pieces of the
	 * takes (regions with comp_of = the take they come from). Putting from $a to $b (ms on the timeline) of take
	 * $take into the comp cuts that stretch out of the pieces already there and puts a piece of the take in its
	 * place, with a 10 ms crossfade at each join. The first time, the takes that were playing become comp pieces
	 * and every take is muted. Returns true, or an error string.
	 */
	public static function comp( $s, $take, $a, $b ) {
		global $wpdb;
		$tk = self::take( $take );
		if ( ! $tk || (int) $tk->session_id !== (int) $s->id || (int) $tk->comp_of || (int) $tk->is_mix || (int) $tk->binned ) {
			return __( 'That take is gone.', 'songpress' );
		}
		$len = (int) $tk->duration_ms - (int) $tk->trim_in_ms - (int) $tk->trim_out_ms;
		$t0  = (int) $tk->offset_ms;
		$a   = max( $t0, min( $a, $t0 + $len ) );
		$b   = max( $t0, min( $b, $t0 + $len ) );
		if ( $b - $a < 30 ) {
			return __( 'Swipe a little further along the take.', 'songpress' );
		}
		$x   = 10; // crossfade at the joins, ms
		$tbl = self::t( 'session_takes' );
		$on  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE track_id = %d AND binned = 0 AND is_mix = 0", $tk->track_id ) ); // phpcs:ignore WordPress.DB
		$has = false;
		foreach ( $on as $r ) {
			$has = $has || (int) $r->comp_of > 0;
		}
		if ( ! $has ) { // the first swipe: what was playing becomes the comp, and the takes are kept whole, muted
			foreach ( $on as $r ) {
				if ( ! (int) $r->muted ) {
					$c            = (array) $r;
					$c['comp_of'] = (int) $r->id;
					unset( $c['id'] );
					$wpdb->insert( $tbl, $c );
				}
				$wpdb->update( $tbl, array( 'muted' => 1 ), array( 'id' => (int) $r->id ) );
			}
		}
		$pieces = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE track_id = %d AND binned = 0 AND comp_of > 0", $tk->track_id ) ); // phpcs:ignore WordPress.DB
		foreach ( $pieces as $p ) {
			$ps = (int) $p->offset_ms;
			$pl = max( (int) $p->loop_ms, (int) $p->duration_ms - (int) $p->trim_in_ms - (int) $p->trim_out_ms );
			$pe = $ps + $pl;
			if ( $b <= $ps || $a >= $pe ) {
				continue;
			}
			if ( $a <= $ps && $b >= $pe ) { // all of it is replaced: the piece goes (its file stays with its take)
				$wpdb->delete( $tbl, array( 'id' => (int) $p->id ) );
			} elseif ( $a <= $ps ) { // its front is replaced
				$wpdb->update( $tbl, array( 'trim_in_ms' => (int) $p->trim_in_ms + ( $b - $ps ), 'offset_ms' => $b, 'fade_in_ms' => $x, 'loop_ms' => 0 ), array( 'id' => (int) $p->id ) );
			} elseif ( $b >= $pe ) { // its end is replaced
				$wpdb->update( $tbl, array( 'trim_out_ms' => (int) $p->trim_out_ms + ( $pe - $a ), 'fade_out_ms' => $x, 'loop_ms' => 0 ), array( 'id' => (int) $p->id ) );
			} else { // the middle is replaced: two pieces either side
				$c = (array) $p;
				unset( $c['id'] );
				$c['trim_in_ms'] = (int) $p->trim_in_ms + ( $b - $ps );
				$c['offset_ms']  = $b;
				$c['fade_in_ms'] = $x;
				$c['loop_ms']    = 0;
				$wpdb->insert( $tbl, $c );
				$wpdb->update( $tbl, array( 'trim_out_ms' => (int) $p->trim_out_ms + ( $pe - $a ), 'fade_out_ms' => $x, 'loop_ms' => 0 ), array( 'id' => (int) $p->id ) );
			}
		}
		$c = (array) $tk;
		unset( $c['id'] );
		$c['comp_of']     = (int) $tk->id;
		$c['muted']       = 0;
		$c['offset_ms']   = $a;
		$c['trim_in_ms']  = (int) $tk->trim_in_ms + ( $a - $t0 );
		$c['trim_out_ms'] = (int) $tk->trim_out_ms + ( $t0 + $len - $b );
		$c['fade_in_ms']  = $a > $t0 ? $x : (int) $tk->fade_in_ms;
		$c['fade_out_ms'] = $b < $t0 + $len ? $x : (int) $tk->fade_out_ms;
		$c['loop_ms']     = 0;
		$wpdb->insert( $tbl, $c );
		$wpdb->update( $tbl, array( 'muted' => 1 ), array( 'id' => (int) $tk->id ) );
		$wpdb->update( self::t(), array( 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $s->id ) );
		return true;
	}

	/** A take goes with its file in the Media Library. */
	private static function drop_take( $t ) {
		global $wpdb;
		$shared = (int) $t->attachment_id ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_takes' ) . ' WHERE attachment_id = %d AND id <> %d', $t->attachment_id, $t->id ) ) : 0; // phpcs:ignore WordPress.DB
		if ( (int) $t->attachment_id && ! $shared && function_exists( 'wp_delete_attachment' ) ) { // a split region shares its file: the file goes with the last piece
			wp_delete_attachment( (int) $t->attachment_id, true );
		}
		$wpdb->delete( self::t( 'session_takes' ), array( 'id' => (int) $t->id ) );
	}

	/** The recorded file from the page: an MP3 only, put in the Media Library. Returns array( id, url ) or an error string. */
	private static function upload_take( $sid, $name ) {
		if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$err = isset( $_FILES['file']['error'] ) ? (int) $_FILES['file']['error'] : 4;
			return in_array( $err, array( 1, 2 ), true ) ? sprintf( /* translators: %s: a size like 8 MB */ __( 'The take is bigger than this site allows (%s). Record a shorter take, or ask the site owner to raise the upload limit.', 'songpress' ), size_format( wp_max_upload_size() ) ) : __( 'The take did not arrive. Try again.', 'songpress' );
		}
		$head = (string) file_get_contents( $_FILES['file']['tmp_name'], false, null, 0, 3 ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.Security.ValidatedSanitizedInput
		if ( 'ID3' !== $head && ( strlen( $head ) < 2 || 0xFF !== ord( $head[0] ) || 0xE0 !== ( ord( $head[1] ) & 0xE0 ) ) ) {
			return __( 'That is not an MP3.', 'songpress' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$_FILES['file']['name'] = sanitize_file_name( 'session-' . $sid . '-' . gmdate( 'Ymd-His' ) . '.mp3' );
		$_FILES['file']['type'] = 'audio/mpeg';
		$att = media_handle_upload( 'file', 0, array( 'post_title' => $name ), array( 'test_form' => false, 'mimes' => array( 'mp3' => 'audio/mpeg' ) ) );
		if ( is_wp_error( $att ) ) {
			return $att->get_error_message();
		}
		update_post_meta( $att, '_songpress_session', (int) $sid );
		return array( (int) $att, (string) wp_get_attachment_url( $att ) );
	}

	/* ---------- make it a work ---------- */

	/** May the current user turn this session into a work, or update the work it is linked to? */
	public static function can_make_work( $s ) {
		if ( ! self::full_access( $s ) ) {
			return false;
		}
		return (int) $s->song_id ? Songpress_Caps::can_edit_song( (int) $s->song_id ) : ( Songpress_Caps::can( 'create' ) || Songpress_Caps::can( 'edit_any' ) );
	}

	/**
	 * The session becomes a work: its title, lyrics (a chart too, when they carry [chords]), its audio and its writers with
	 * IPI and shares. A session already linked to a work updates that work instead: lyrics and audio are replaced when the
	 * session has them, the writers are replaced, and publishers, labels and the rest are kept. The session stays, linked.
	 * Returns array( song id, serial, true when it was new ) or an error string.
	 */
	public static function make_work( $s ) {
		global $wpdb;
		$lyrics = trim( (string) $s->lyrics );
		$data   = array();
		if ( '' !== $lyrics ) {
			$plain          = trim( preg_replace( '/[ \t]{2,}/', ' ', preg_replace( '/\[[^\]\n]{1,12}\]/', '', $lyrics ) ) );
			$data['lyrics'] = sanitize_textarea_field( $plain );
			if ( $plain !== $lyrics ) {
				$data['chordpro'] = sanitize_textarea_field( $lyrics );
			}
		}
		if ( '' !== (string) $s->audio_url ) {
			$data['audio_url'] = esc_url_raw( $s->audio_url );
		}
		$writers = array();
		foreach ( self::people( (int) $s->id ) as $p ) {
			$writers[] = array( 'role' => 'writer', 'name' => (string) $p->name, 'ipi' => (string) $p->ipi, 'share' => (string) $p->share, 'user_id' => (int) $p->user_id );
		}
		$sid = (int) $s->song_id;
		$new = ! $sid || ! Songpress_Songs::get( $sid );
		if ( $new ) {
			$title = trim( (string) $s->title );
			$data += array(
				'title'        => '' !== $title ? $title : __( 'Untitled', 'songpress' ),
				'writing_date' => (string) $s->session_date,
				'stage'        => 'Starter',
				'notes'        => sprintf( /* translators: 1: session name, 2: date */ __( 'From the writing session "%1$s" on %2$s.', 'songpress' ), $title, $s->session_date ) . ( '' !== trim( (string) $s->notes ) ? "\n\n" . trim( (string) $s->notes ) : '' ),
			);
			$sid = Songpress_Songs::create( $data, (int) $s->owner_user_id ? (int) $s->owner_user_id : get_current_user_id() );
			if ( is_wp_error( $sid ) ) {
				return $sid->get_error_message();
			}
			Songpress_Songs::replace_credits( $sid, $writers );
		} else {
			if ( $data ) {
				Songpress_Songs::update( $sid, $data );
			}
			$keep = array();
			foreach ( Songpress_Songs::credits( $sid ) as $c ) {
				if ( 'writer' !== $c->role ) {
					$keep[] = array( 'role' => $c->role, 'name' => $c->name, 'ipi' => $c->ipi, 'share' => null === $c->share ? '' : (string) $c->share, 'user_id' => (int) $c->user_id );
				}
			}
			if ( $writers ) {
				Songpress_Songs::replace_credits( $sid, array_merge( $writers, $keep ) );
			}
			Songpress_Songs::sync_shared( $sid ); // the other versions of the work get the lyrics and writers too
		}
		$song = Songpress_Songs::get( $sid );
		$now  = current_time( 'mysql' );
		$wpdb->update( self::t(), array( 'song_id' => (int) $sid, 'updated_at' => $now ), array( 'id' => (int) $s->id ) );
		$wpdb->insert( self::t( 'session_chat' ), array( 'session_id' => (int) $s->id, 'author' => self::me_name(), 'user_id' => get_current_user_id(), 'kind' => 'work', 'body' => wp_json_encode( array( 'serial' => (string) $song->serial, 'title' => (string) $song->title, 'new' => $new ) ), 'audio_url' => '', 'created_at' => $now ) );
		Songpress_Audit::log( 'sessions', $new ? 'Made a work from a session' : 'Updated a work from a session', (string) $song->serial . ' ' . $song->title );
		return array( (int) $sid, (string) $song->serial, $new );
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
		wp_safe_redirect( add_query_arg( array_merge( array( 'sp_page' => 'sessions' ), $args ), remove_query_arg( array( 'session', 's_ok', 'join', 'archived' ), $base ) ) );
		exit;
	}

	/** Start a session: today, the starter in it, then straight to its live page. */
	public static function handle_new() {
		self::guard( 'songpress_session_new' );
		if ( ! self::can_start() ) {
			wp_die( esc_html__( 'Your account can join sessions it is invited to, but not start them.', 'songpress' ), '', 403 );
		}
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

	/** "Delete" archives: the session leaves the list and its link stops working, and a Manager can bring it back. */
	public static function handle_delete() {
		self::guard( 'songpress_session_delete' );
		global $wpdb;
		$id = absint( $_POST['session_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		if ( $id && Songpress_Caps::can( 'edit_any' ) ) {
			self::archive( $id );
		}
		self::go( array( 's_ok' => __( 'Session archived. Find it under Archived sessions to bring it back.', 'songpress' ) ) );
	}

	/** Archive a session (null brings it back). Public for the tests. */
	public static function archive( $id, $when = 'now' ) {
		global $wpdb;
		$s = self::get( $id );
		if ( ! $s ) {
			return;
		}
		$wpdb->update( self::t(), array( 'archived_at' => null === $when ? null : current_time( 'mysql' ) ), array( 'id' => (int) $id ) );
		if ( null !== $when ) {
			$wpdb->delete( self::t( 'session_here' ), array( 'session_id' => (int) $id ) );
		}
		Songpress_Audit::log( 'sessions', null === $when ? 'Brought back a session' : 'Archived a session', (string) $s->title );
	}

	public static function handle_restore() {
		self::guard( 'songpress_session_restore' );
		$id = absint( $_POST['session_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		if ( $id && Songpress_Caps::can( 'edit_any' ) ) {
			self::archive( $id, null );
		}
		self::go( array( 'session' => $id, 's_ok' => __( 'Session brought back.', 'songpress' ) ) );
	}

	/** Delete for good: only an archived session, with its people, chat, tracks and recorded takes. */
	public static function handle_purge() {
		self::guard( 'songpress_session_purge' );
		$id = absint( $_POST['session_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$s  = $id ? self::get( $id ) : null;
		if ( $s && ! empty( $s->archived_at ) && Songpress_Caps::can( 'edit_any' ) ) {
			Songpress_Audit::log( 'sessions', 'Deleted a session for good', (string) $s->title );
			self::purge( $id );
		}
		self::go( array( 'archived' => 1, 's_ok' => __( 'Session deleted for good.', 'songpress' ) ) );
	}

	/** Remove a session and everything in it. Public for the tests. */
	public static function purge( $id ) {
		global $wpdb;
		$wpdb->delete( self::t(), array( 'id' => $id ) );
		$wpdb->delete( self::t( 'session_people' ), array( 'session_id' => $id ) );
		$wpdb->delete( self::t( 'session_chat' ), array( 'session_id' => $id ) );
		$wpdb->delete( self::t( 'session_here' ), array( 'session_id' => $id ) );
		foreach ( self::takes( $id ) as $tk ) {
			self::drop_take( $tk );
		}
		$wpdb->delete( self::t( 'session_tracks' ), array( 'session_id' => $id ) );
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
				} elseif ( 'tempo' === $name ) {
					$row['tempo'] = max( 30, min( 300, (int) $val ) );
				} elseif ( 'meter' === $name && preg_match( '/^(\d{1,2})\/(2|4|8|16)$/', trim( $val ), $mm ) && (int) $mm[1] >= 1 ) {
					$row['meter'] = trim( $val );
				} elseif ( 'musical_key' === $name ) {
					$row['musical_key'] = mb_substr( sanitize_text_field( $val ), 0, 12 );
				} elseif ( 'drums' === $name ) {
					$row['drums'] = self::clean_drums( $val );
				} elseif ( 'markers' === $name ) {
					$row['markers'] = self::clean_markers( $val );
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

			case 'take':
				$name = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
				$up   = self::upload_take( $id, '' !== $name ? $name : $s->title );
				if ( ! is_array( $up ) ) {
					return array( 'ok' => false, 'error' => $up );
				}
				$mix  = ! empty( $in['mix'] );
				$tr   = self::track( absint( $in['track'] ?? 0 ) );
				if ( $mix ) {
					$bounce = __( 'Bounces', 'songpress' );
					foreach ( self::tracks( $id ) as $x ) {
						if ( $bounce === $x->name ) {
							$tr = $x;
						}
					}
					$tr = $tr && $bounce === $tr->name ? $tr : self::track( self::add_track( $id, $bounce, '#e9eaec', 1 ) );
				} elseif ( ! $tr || (int) $tr->session_id !== $id ) {
					$tr = self::track( self::add_track( $id, '' !== $name ? $name : self::me_name() ) );
				}
				$more = array( 'track' => (int) $tr->id ) + array_intersect_key( $in, array( 'off' => 1, 'rate' => 1 ) );
				$tid  = self::add_take( $id, $up[0], $up[1], $name, $in['ms'] ?? 0, $in['lag'] ?? 0, $in['bpm'] ?? 0, $more );
				$out  = array( 'ok' => true, 'take' => self::take_out( self::take( $tid ) ) );
				if ( $mix ) {
					$wpdb->update( self::t( 'session_takes' ), array( 'is_mix' => 1 ), array( 'id' => $tid ) );
					$out['take']['mix'] = true;
					if ( $full ) { // the starter's bounce becomes the session's audio, which goes with it into the work
						$wpdb->update( self::t(), array( 'audio_url' => esc_url_raw( $up[1] ), 'updated_at' => $now ), array( 'id' => $id ) );
						$out['audio'] = $up[1];
					}
				}
				return $out;

			case 'take_set': // the mix is everyone's: anyone in the session can move, trim, mute or turn a track up or down
				$tk = self::take( absint( $in['take'] ?? 0 ) );
				if ( ! $tk || (int) $tk->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That take is gone.', 'songpress' ) );
				}
				$late = self::stale( $tk, $in, 'take' );
				if ( $late ) {
					return $late;
				}
				$row = self::track_fields( $in );
				unset( $row['rate'] );
				if ( ! (int) $tk->duration_ms && isset( $in['ms'] ) && (int) $in['ms'] > 0 ) { // a starter's length, learned by the page from the file
					$row['duration_ms'] = min( self::MAX_TAKE_MIN * 60000 * 3, (int) $in['ms'] );
				}
				if ( isset( $row['track_id'] ) && ( ! ( $to = self::track( $row['track_id'] ) ) || (int) $to->session_id !== $id ) ) {
					unset( $row['track_id'] );
				}
				if ( $row ) {
					$wpdb->update( self::t( 'session_takes' ), $row + self::bump( $tk ), array( 'id' => (int) $tk->id ) );
				}
				return array( 'ok' => true, 'take' => self::take_out( self::take( (int) $tk->id ) ) );

			case 'take_split': // one region becomes two at a point on the timeline, both playing the same file
				$tk = self::take( absint( $in['take'] ?? 0 ) );
				if ( ! $tk || (int) $tk->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That take is gone.', 'songpress' ) );
				}
				$at  = (int) ( $in['at'] ?? 0 ) - (int) $tk->offset_ms; // ms into the region
				$len = (int) $tk->duration_ms - (int) $tk->trim_in_ms - (int) $tk->trim_out_ms;
				if ( (int) ( $tk->loop_ms ?? 0 ) > $len ) {
					return array( 'ok' => false, 'error' => __( 'A looped region can\'t be split. Drag its loop back in first.', 'songpress' ) );
				}
				if ( $at < 50 || $at > $len - 50 ) {
					return array( 'ok' => false, 'error' => __( 'Put the playhead inside the region to split it.', 'songpress' ) );
				}
				$copy = (array) $tk;
				unset( $copy['id'] );
				$copy['trim_in_ms'] = (int) $tk->trim_in_ms + $at;
				$copy['offset_ms']  = (int) $tk->offset_ms + $at;
				$copy['created_at'] = $now;
				if ( array_key_exists( 'fade_in_ms', $copy ) ) { // the fade in stays on the first piece, the fade out goes with the second
					$copy['fade_in_ms'] = 0;
				}
				$wpdb->insert( self::t( 'session_takes' ), $copy );
				$nid  = (int) $wpdb->insert_id;
				$left = array( 'trim_out_ms' => (int) $tk->trim_out_ms + ( $len - $at ) );
				if ( property_exists( $tk, 'fade_out_ms' ) ) {
					$left['fade_out_ms'] = 0;
				}
				$wpdb->update( self::t( 'session_takes' ), $left, array( 'id' => (int) $tk->id ) );
				return array( 'ok' => true, 'takes' => array( self::take_out( self::take( (int) $tk->id ) ), self::take_out( self::take( $nid ) ) ) );

			case 'comp': // Quick Swipe Comping: a stretch of one take goes into the track's comp
				$r = self::comp( $s, absint( $in['take'] ?? 0 ), (int) ( $in['a'] ?? 0 ), (int) ( $in['b'] ?? 0 ) );
				return is_string( $r ) ? array( 'ok' => false, 'error' => $r ) : array( 'ok' => true, 'takes' => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ) );

			case 'comp_flatten': // the comp becomes plain regions; the takes go to the Pool
			case 'comp_unpack': // every take onto a track of its own; the comp stays as plain regions
				$tr = self::track( absint( $in['track'] ?? 0 ) );
				if ( ! $tr || (int) $tr->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That track is gone.', 'songpress' ) );
				}
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_takes' ) . ' WHERE track_id = %d AND binned = 0 AND is_mix = 0 ORDER BY id', $tr->id ) ); // phpcs:ignore WordPress.DB
				$comped = false;
				foreach ( $rows as $x ) {
					$comped = $comped || (int) $x->comp_of > 0;
				}
				foreach ( $rows as $x ) {
					if ( (int) $x->comp_of > 0 ) {
						$wpdb->update( self::t( 'session_takes' ), array( 'comp_of' => 0 ), array( 'id' => (int) $x->id ) );
					} elseif ( 'comp_unpack' === $op ) {
						$nt = self::add_track( $id, '' !== (string) $x->name ? (string) $x->name : (string) $x->author );
						$wpdb->update( self::t( 'session_takes' ), array( 'track_id' => $nt, 'muted' => 0 ), array( 'id' => (int) $x->id ) );
					} elseif ( $comped || (int) $x->muted ) { // a take not in use; with no comp, the takes that play stay
						$wpdb->update( self::t( 'session_takes' ), array( 'binned' => 1 ), array( 'id' => (int) $x->id ) );
					}
				}
				return array( 'ok' => true, 'tracks' => array_map( array( __CLASS__, 'track_out' ), self::tracks( $id ) ), 'takes' => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ) );

			case 'take_copy': // the same audio again somewhere else: a new region over the same file
			case 'take_back': // from the audio pool back onto a track
				$tk = self::take( absint( $in['take'] ?? 0 ) );
				if ( ! $tk || (int) $tk->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That take is gone.', 'songpress' ) );
				}
				$tr = self::track( absint( $in['track'] ?? 0 ) );
				if ( ! $tr || (int) $tr->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'Pick a track for it first: click a region on that track, or arm it.', 'songpress' ) );
				}
				$put = array( 'offset_ms' => max( 0, min( 6 * 3600000, (int) ( $in['off'] ?? 0 ) ) ), 'track_id' => (int) $tr->id, 'binned' => 0, 'muted' => 0 );
				if ( 'take_back' === $op ) {
					$wpdb->update( self::t( 'session_takes' ), $put, array( 'id' => (int) $tk->id ) );
					return array( 'ok' => true, 'take' => self::take_out( self::take( (int) $tk->id ) ) );
				}
				$copy = array_merge( (array) $tk, $put );
				unset( $copy['id'] );
				$copy['user_id']    = get_current_user_id();
				$copy['created_at'] = $now;
				$wpdb->insert( self::t( 'session_takes' ), $copy );
				return array( 'ok' => true, 'take' => self::take_out( self::take( (int) $wpdb->insert_id ) ) );

			case 'take_purge': // delete for good, from the audio pool only
				$tk = self::take( absint( $in['take'] ?? 0 ) );
				if ( ! $tk || (int) $tk->session_id !== $id || ! (int) $tk->binned ) {
					return array( 'ok' => false, 'error' => __( 'Only audio in the pool can be deleted for good.', 'songpress' ) );
				}
				if ( ! $full && (int) $tk->user_id !== get_current_user_id() ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who recorded a take, the person who started the session, or a Manager can change it.', 'songpress' ) );
				}
				self::drop_take( $tk );
				return array( 'ok' => true );

			case 'track_add':
				$tid = self::add_track( $id, (string) ( $in['name'] ?? '' ) );
				return array( 'ok' => true, 'track' => self::track_out( self::track( $tid ) ) );

			case 'track_dup': // a copy of a track just below it: its look and level, and every region on it (over the same files)
				$tr = self::track( absint( $in['track'] ?? 0 ) );
				if ( ! $tr || (int) $tr->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That track is gone.', 'songpress' ) );
				}
				$tt  = self::t( 'session_tracks' );
				$wpdb->query( $wpdb->prepare( "UPDATE {$tt} SET position = position + 1 WHERE session_id = %d AND position > %d", $id, (int) $tr->position ) ); // phpcs:ignore WordPress.DB
				/* translators: %s: the name of the track being copied */
				$tid = self::add_track( $id, mb_substr( sprintf( __( '%s copy', 'songpress' ), preg_replace( '/^Starter:\s*/', '', (string) $tr->name ) ), 0, 190 ), (string) $tr->color, (int) $tr->muted );
				$wpdb->update( $tt, array( 'gain' => (int) $tr->gain, 'pan' => (int) $tr->pan, 'icon' => (string) ( $tr->icon ?? '' ), 'position' => (int) $tr->position + 1 ), array( 'id' => $tid ) );
				$map = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'session_takes' ) . ' WHERE track_id = %d AND binned = 0 ORDER BY id', (int) $tr->id ) ) as $tk ) { // phpcs:ignore WordPress.DB
					$copy = (array) $tk;
					unset( $copy['id'] );
					$copy['track_id']   = $tid;
					$copy['user_id']    = get_current_user_id();
					$copy['created_at'] = $now;
					$wpdb->insert( self::t( 'session_takes' ), $copy );
					$map[ (int) $tk->id ] = (int) $wpdb->insert_id;
				}
				foreach ( $map as $from => $to ) { // comp pieces point at the copies of their takes
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'session_takes' ) . ' SET comp_of = %d WHERE track_id = %d AND comp_of = %d', $to, $tid, $from ) ); // phpcs:ignore WordPress.DB
				}
				return array( 'ok' => true, 'track' => $tid, 'tracks' => array_map( array( __CLASS__, 'track_out' ), self::tracks( $id ) ), 'takes' => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ) );

			case 'icons':
				return array( 'ok' => true ) + self::icon_choices();

			case 'starters':
				$cur = self::starter_track( $id );
				return array( 'ok' => true, 'starters' => self::starters(), 'current' => $cur ? (int) $cur->song_id : 0 );

			case 'starter':
				$tid = self::set_starter( $s, absint( $in['song'] ?? 0 ) );
				if ( ! is_int( $tid ) ) {
					return array( 'ok' => false, 'error' => $tid );
				}
				return array( 'ok' => true, 'track' => $tid, 'tracks' => array_map( array( __CLASS__, 'track_out' ), self::tracks( $id ) ), 'takes' => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ) );

			case 'track_icon':
				$tr = self::track( absint( $in['track'] ?? 0 ) );
				if ( ! $tr || (int) $tr->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That track is gone.', 'songpress' ) );
				}
				$att = self::upload_icon( $id );
				if ( ! is_int( $att ) ) {
					return array( 'ok' => false, 'error' => $att );
				}
				$wpdb->update( self::t( 'session_tracks' ), array( 'icon' => 'a:' . $att ), array( 'id' => (int) $tr->id ) );
				return array( 'ok' => true, 'track' => self::track_out( self::track( (int) $tr->id ) ) );

			case 'track_set':
			case 'track_del':
				$tr = self::track( absint( $in['track'] ?? 0 ) );
				if ( ! $tr || (int) $tr->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That track is gone.', 'songpress' ) );
				}
				$late = self::stale( $tr, $in, 'track' );
				if ( $late ) {
					return $late;
				}
				if ( 'track_del' === $op ) {
					$mine = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_takes' ) . ' WHERE track_id = %d AND user_id <> %d', $tr->id, get_current_user_id() ) ); // phpcs:ignore WordPress.DB
					if ( ! $full && $mine ) {
						return array( 'ok' => false, 'error' => __( 'This track has someone else\'s takes on it. Only the person who started the session, or a Manager, can delete it.', 'songpress' ) );
					}
					// Non-destructive: the track's takes go to the session's audio pool, not away. Pull them back onto any track.
					$wpdb->update( self::t( 'session_takes' ), array( 'binned' => 1 ), array( 'track_id' => (int) $tr->id ) );
					$wpdb->delete( self::t( 'session_tracks' ), array( 'id' => (int) $tr->id ) );
					return array( 'ok' => true );
				}
				$row = array();
				if ( isset( $in['name'] ) && '' !== trim( sanitize_text_field( (string) $in['name'] ) ) ) {
					$row['name'] = mb_substr( trim( sanitize_text_field( (string) $in['name'] ) ), 0, 190 );
				}
				if ( isset( $in['color'] ) && preg_match( '/^#[0-9a-f]{6}$/i', (string) $in['color'] ) ) {
					$row['color'] = (string) $in['color'];
				}
				if ( isset( $in['gain'] ) && '' !== $in['gain'] ) {
					$row['gain'] = max( 0, min( 200, (int) $in['gain'] ) );
				}
				if ( isset( $in['pan'] ) && '' !== $in['pan'] ) {
					$row['pan'] = max( -100, min( 100, (int) $in['pan'] ) );
				}
				if ( isset( $in['mute'] ) && '' !== $in['mute'] ) {
					$row['muted'] = $in['mute'] && 'false' !== $in['mute'] ? 1 : 0;
				}
				if ( isset( $in['pos'] ) && '' !== $in['pos'] ) {
					$row['position'] = (int) $in['pos'];
				}
				if ( isset( $in['icon'] ) ) {
					$icon = self::clean_icon( $in['icon'] );
					if ( null === $icon ) {
						return array( 'ok' => false, 'error' => __( 'That icon is not there any more. Pick another.', 'songpress' ) );
					}
					$row['icon'] = $icon;
				}
				if ( $row ) {
					$wpdb->update( self::t( 'session_tracks' ), $row + self::bump( $tr ), array( 'id' => (int) $tr->id ) );
				}
				return array( 'ok' => true, 'track' => self::track_out( self::track( (int) $tr->id ) ) );

			case 'take_name':
			case 'take_del':
				$tk = self::take( absint( $in['take'] ?? 0 ) );
				if ( ! $tk || (int) $tk->session_id !== $id ) {
					return array( 'ok' => false, 'error' => __( 'That take is gone.', 'songpress' ) );
				}
				if ( ! $full && (int) $tk->user_id !== get_current_user_id() ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who recorded a take, the person who started the session, or a Manager can change it.', 'songpress' ) );
				}
				$late = self::stale( $tk, $in, 'take' );
				if ( $late ) {
					return $late;
				}
				if ( 'take_del' === $op ) { // non-destructive: off the timeline and into the session's audio pool
					$wpdb->update( self::t( 'session_takes' ), array( 'binned' => 1 ) + self::bump( $tk ), array( 'id' => (int) $tk->id ) );
					return array( 'ok' => true, 'take' => self::take_out( self::take( (int) $tk->id ) ) );
				}
				$name = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
				if ( '' === $name ) {
					return array( 'ok' => false, 'error' => __( 'Give the take a name.', 'songpress' ) );
				}
				$wpdb->update( self::t( 'session_takes' ), array( 'name' => mb_substr( $name, 0, 190 ) ) + self::bump( $tk ), array( 'id' => (int) $tk->id ) );
				return array( 'ok' => true );

			case 'work':
				if ( ! self::can_make_work( $s ) ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can make it a work.', 'songpress' ) );
				}
				$w = self::make_work( $s );
				if ( ! is_array( $w ) ) {
					return array( 'ok' => false, 'error' => $w );
				}
				return array( 'ok' => true, 'serial' => $w[1], 'new' => $w[2], 'url' => self::work_url( $w[0] ) );

			case 'split':
				if ( ! self::can_make_work( $s ) ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can start the split sheet.', 'songpress' ) );
				}
				return self::split_sheet( $s );

			case 'link':
				if ( ! $full ) {
					return array( 'ok' => false, 'error' => __( 'Only the person who started this session, or a Manager, can share it.', 'songpress' ) );
				}
				return array( 'ok' => true, 'url' => add_query_arg( 'join', self::share_token( $id, ! empty( $in['fresh'] ) ), self::url() ) );
		}

		// pull: say I am here, then send what changed since the page last asked.
		$uid   = get_current_user_id();
		$doing = in_array( $in['doing'] ?? '', array( 'lyrics', 'chat', 'recording' ), true ) ? (string) $in['doing'] : '';
		$t     = time();
		$mine  = $wpdb->get_row( $wpdb->prepare( 'SELECT id, seen, doing FROM ' . self::t( 'session_here' ) . ' WHERE session_id = %d AND user_id = %d', $id, $uid ) ); // phpcs:ignore WordPress.DB
		$hid   = $mine ? (int) $mine->id : 0;
		if ( $hid && ! self::here_due( (int) $mine->seen, (string) $mine->doing, $t, $doing ) ) {
			// Seen a moment ago and doing the same thing: nothing to write. Most pulls end up here.
		} elseif ( $hid ) {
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
		// Nothing in any session was written since this page last had the whole session: skip reading it again.
		$stamp = (string) get_option( self::STAMP, '0' );
		if ( ! empty( $in['h'] ) && isset( $in['st'] ) && (string) $in['st'] === $stamp ) {
			$out  = array( 'ok' => true, 'rev' => (int) $s->lyrics_rev, 'chat' => array_map( array( __CLASS__, 'chat_out' ), $chat ), 'here' => self::here_from( $here, $t, $uid ), 'h' => (string) $in['h'], 'st' => $stamp, 'same' => true );
			if ( absint( $in['rev'] ?? 0 ) !== (int) $s->lyrics_rev ) {
				$out['lyrics'] = (string) $s->lyrics;
				$out['who']    = self::runs_out( $s );
			}
			return $out;
		}
		$state = array(
			'fields' => array(
				'title' => (string) $s->title, 'notes' => (string) $s->notes, 'location' => (string) $s->location, 'session_date' => (string) $s->session_date,
				'session_time' => (string) $s->session_time, 'audio_url' => (string) $s->audio_url, 'serial' => self::serial_of( $s ),
				'tempo' => (string) (int) ( $s->tempo ?? 120 ), 'meter' => (string) ( $s->meter ?? '4/4' ), 'musical_key' => (string) ( $s->musical_key ?? '' ),
				'drums' => (string) ( $s->drums ?? '' ), 'markers' => (string) ( $s->markers ?? '' ),
			),
			'people' => self::people_out( $id ),
			'tracks' => array_map( array( __CLASS__, 'track_out' ), self::tracks( $id ) ),
			'takes'  => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ),
		);
		$out = array(
			'ok'   => true,
			'rev'  => (int) $s->lyrics_rev,
			'chat' => array_map( array( __CLASS__, 'chat_out' ), $chat ),
			'here' => self::here_from( $here, $t, $uid ),
		);
		// The tracks, takes, people and fields are sent only when they changed since this page last had them (h).
		// With many takes they are most of every reply, and most checks find nothing new.
		$out['h']  = self::state_hash( $state );
		$out['st'] = $stamp;
		if ( isset( $in['h'] ) && (string) $in['h'] === $out['h'] ) {
			$out['same'] = true;
		} else {
			$out += $state;
		}
		if ( absint( $in['rev'] ?? 0 ) !== (int) $s->lyrics_rev ) {
			$out['lyrics'] = (string) $s->lyrics;
			$out['who']    = self::runs_out( $s );
		}
		return $out;
	}

	/** A short fingerprint of what a pull would send about the session (everything but chat, here and lyrics). Pure. */
	public static function state_hash( array $state ) {
		return substr( md5( (string) wp_json_encode( $state ) ), 0, 16 );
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

	/** Where the work opens: the editor for people who can change it, its page otherwise. */
	private static function work_url( $song_id ) {
		return Songpress_Caps::can_edit_song( $song_id ) ? Songpress_Editor::edit_url( $song_id ) : add_query_arg( 'sp_song', (int) $song_id, Songpress_Editor::list_url() );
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
		$o = '<div class="songpress sp-app sp-editor sp-money spss' . ( Songpress_Caps::is_phone() ? ' spss-phone' : '' ) . '">' . Songpress_Frontend::phone_top( 'sessions' );
		$tabs = Songpress_Frontend::phone_tabs( 'sessions' );
		if ( ! empty( $_GET['s_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note ok">' . esc_html( sanitize_text_field( wp_unslash( $_GET['s_ok'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$join = isset( $_GET['join'] ) ? sanitize_key( wp_unslash( $_GET['join'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the token is the permission.
		if ( '' !== $join ) {
			global $wpdb;
				$js  = self::by_token( $join );
			$jid = $js ? (int) $js->id : 0;
			if ( ! $jid ) {
				return $o . '<div class="spe-top"><h2>' . esc_html__( 'Writing sessions', 'songpress' ) . '</h2></div><p class="spe-note bad">' . esc_html__( 'That session link no longer works. Ask for a new one.', 'songpress' ) . '</p>' . self::render_list() . $tabs . '</div>';
			}
			if ( self::add_me( $jid ) ) {
				Songpress_Audit::log( 'sessions', 'Joined a session', (string) self::get( $jid )->title );
			}
			return $o . self::render_one( $jid ) . $tabs . '</div>';
		}
		$one = isset( $_GET['session'] ) ? absint( $_GET['session'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return $o . ( $one ? self::render_one( $one ) : '<div class="spe-top"><h2>' . esc_html__( 'Writing sessions', 'songpress' ) . '</h2></div>' . self::render_list() ) . $tabs . '</div>';
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => 'sessions' ), $args ), remove_query_arg( array( 'session', 'join', 's_ok', 'q', 'archived' ), Songpress_Editor::list_url() ) );
	}

	private static function render_list() {
		global $wpdb;
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$arch  = ! empty( $_GET['archived'] ) && Songpress_Caps::can( 'edit_any' ); // phpcs:ignore WordPress.Security.NonceVerification -- only picks a view.
		$where = $arch ? 's.archived_at IS NOT NULL' : 's.archived_at IS NULL';
		$args  = array();
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$where .= ' AND ( s.title LIKE %s OR s.notes LIKE %s OR s.lyrics LIKE %s OR s.location LIKE %s )';
			array_push( $args, $like, $like, $like, $like );
		}
		$sql  = 'SELECT s.*, so.serial FROM ' . self::t() . ' s LEFT JOIN ' . Songpress_Install::table( 'songs' ) . " so ON so.id = s.song_id WHERE {$where} ORDER BY s.session_date DESC, s.id DESC LIMIT 300";
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB
		$o    = ! self::can_start() ? '' : Songpress_Money::form_open( 'songpress_session_new', 'spss-form' ) . '<input type="text" name="title" placeholder="' . esc_attr__( 'Name the session (you can change it later)', 'songpress' ) . '" aria-label="' . esc_attr__( 'Session name', 'songpress' ) . '"><button class="spe-save" type="submit">' . esc_html__( 'Start a session', 'songpress' ) . '</button></form>';
		$o   .= '<form method="get" class="spe-search"><input type="hidden" name="sp_page" value="sessions">' . ( $arch ? '<input type="hidden" name="archived" value="1">' : '' ) . '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search sessions', 'songpress' ) . '"> <button class="spe-btn" type="submit">' . esc_html__( 'Search', 'songpress' ) . '</button>';
		if ( Songpress_Caps::can( 'edit_any' ) ) {
			$na = $arch ? 0 : (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t() . ' WHERE archived_at IS NOT NULL' ); // phpcs:ignore WordPress.DB
			if ( $arch ) {
				$o .= ' <a class="spe-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to sessions', 'songpress' ) . '</a>';
			} elseif ( $na ) {
				$o .= ' <a class="spe-btn" href="' . esc_url( self::url( array( 'archived' => 1 ) ) ) . '">' . esc_html( sprintf( /* translators: %d: archived sessions */ __( 'Archived sessions (%d)', 'songpress' ), $na ) ) . '</a>';
			}
		}
		$o .= '</form>';
		if ( $arch ) {
			$o .= '<p class="spe-help">' . esc_html__( 'Archived sessions are hidden from everyone else and their links do not work. Bring one back, or delete it for good with its tracks and recordings.', 'songpress' ) . '</p>';
		}
		$here  = $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, COUNT(*) AS n FROM ' . self::t( 'session_here' ) . ' WHERE seen >= %d GROUP BY session_id', time() - self::HERE_FOR ) ); // phpcs:ignore WordPress.DB
		$live  = array();
		foreach ( $here as $h ) {
			$live[ (int) $h->session_id ] = (int) $h->n;
		}
		$shown = 0;
		$tb    = '<div class="spm-scroll"><table class="spm-table"><thead><tr><th>' . esc_html__( 'Date', 'songpress' ) . '</th><th>' . esc_html__( 'Session', 'songpress' ) . '</th><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th>' . esc_html__( 'With', 'songpress' ) . '</th><th>' . esc_html__( 'Chat', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( ! $arch && ! self::can_see( (int) $r->id ) ) {
				continue;
			}
			++$shown;
			$names = array();
			foreach ( self::people( (int) $r->id ) as $p ) {
				$names[] = $p->name;
			}
			$cn   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'session_chat' ) . ' WHERE session_id = %d', $r->id ) ); // phpcs:ignore WordPress.DB
			$now  = $live[ (int) $r->id ] ?? 0;
			$tb  .= '<tr><td>' . esc_html( $r->session_date ) . '</td><td><a href="' . esc_url( self::url( array( 'session' => (int) $r->id ) ) ) . '">' . esc_html( '' !== $r->title ? $r->title : __( '(untitled)', 'songpress' ) ) . '</a>' . ( $arch ? ' ' . self::archived_buttons( (int) $r->id ) : '' ) . ( $now ? ' <span class="spl-livetag">' . esc_html( sprintf( /* translators: %d: number of people */ _n( '%d here now', '%d here now', $now, 'songpress' ), $now ) ) . '</span>' : '' ) . '</td><td>' . esc_html( (string) $r->serial ) . '</td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>' . (int) $cn . '</td></tr>';
		}
		if ( $arch && ! $shown ) {
			return $o . '<p class="spe-help">' . esc_html__( 'No archived sessions.', 'songpress' ) . '</p>';
		}
		return $o . ( $shown ? $tb . '</tbody></table></div>' : '<p class="spe-help">' . ( self::can_start() ? esc_html__( 'No sessions yet. Start one above, then send its link to the people writing with you.', 'songpress' ) : esc_html__( 'No sessions yet. When someone sends you a session link, it will be listed here.', 'songpress' ) ) . '</p>' );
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

	/** A small line icon for the transport. */
	private static function icon( $n ) {
		$p = array(
			'home'  => '<path d="M3.5 3v10" stroke-width="1.8"/><path d="M13 3.5v9L6.5 8z" fill="currentColor" stroke="none"/>',
			'stop'  => '<rect x="4" y="4" width="8" height="8" rx="1" fill="currentColor" stroke="none"/>',
			'play'  => '<path d="M5 3.2v9.6L13 8z" fill="currentColor" stroke="none"/>',
			'rec'   => '<circle cx="8" cy="8" r="4.6" fill="currentColor" stroke="none"/>',
			'loop'  => '<path d="M3 7.5V7a3 3 0 0 1 3-3h6.5M11 2l2 2-2 2M13 8.5V9a3 3 0 0 1-3 3H3.5M5 14l-2-2 2-2"/>',
			'click' => '<path d="M6.3 2.5h3.4L12.8 13.5H3.2z"/><path d="M8 10.5l3.2-6"/>',
			'side'  => '<rect x="2" y="3" width="12" height="10" rx="1.5"/><path d="M10 3v10"/>',
			'mark'  => '<path d="M4 14V2.5h7.5l-1.8 2.8 1.8 2.8H4"/>',
		);
		return '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[ $n ] . '</svg>';
	}

	/** One icon button for the transport. */
	private static function tb( $id, $glyph, $label, $cls = '' ) {
		return '<button type="button" class="spd-tb ' . esc_attr( $cls ) . '" id="' . esc_attr( $id ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">' . $glyph . '</button>';
	}

	/** The transport bar: play, stop, record, loop, the counter, tempo, time signature, key, click, count-in, the interface, and the delay. */
	private static function transport( $s ) {
		$o  = '<div class="spd-trans">';
		$o .= '<div class="spd-deck"><div class="spd-tgroup spd-btns">' . self::tb( 'spd-home', self::icon( 'home' ), __( 'Back to the start (Home)', 'songpress' ) ) . self::tb( 'spd-stop', self::icon( 'stop' ), __( 'Stop', 'songpress' ) ) . self::tb( 'spd-play', self::icon( 'play' ), __( 'Play (Space)', 'songpress' ), 'play' ) . self::tb( 'spd-rec', self::icon( 'rec' ), __( 'Record on the armed tracks (R)', 'songpress' ), 'rec' ) . self::tb( 'spd-loop', self::icon( 'loop' ), __( 'Loop (L). Drag along the ruler to set it.', 'songpress' ) ) . self::tb( 'spd-mark', self::icon( 'mark' ), __( 'Add a marker at the playhead (M). Click a marker to jump to it, drag it to move it, drag its edges to resize it, double-click it to rename or remove it. , and . jump to the previous and next marker.', 'songpress' ) ) . '</div>';
		$o .= '<div class="spd-lcd" aria-live="off"><b id="spd-bb">1.1.1</b><small>' . esc_html__( 'Bar', 'songpress' ) . '</small><b id="spd-t">0:00.0</b><small>' . esc_html__( 'Time', 'songpress' ) . '</small></div></div>';
		$o .= '<div class="spd-tgroup spd-timeg">';
		$o .= '<label class="spd-pill" title="' . esc_attr__( 'Tempo (everyone)', 'songpress' ) . '"><input type="number" id="spd-tempo" data-f="tempo" min="30" max="300" inputmode="numeric" value="' . (int) ( $s->tempo ? $s->tempo : 120 ) . '" aria-label="' . esc_attr__( 'Tempo', 'songpress' ) . '"><span>' . esc_html__( 'BPM', 'songpress' ) . '</span></label>';
		$o .= '<button type="button" class="spd-pill spd-tap" id="spd-tap" title="' . esc_attr__( 'Tap tempo (T): the whole screen becomes a tap pad. Tap in time; press any key when done.', 'songpress' ) . '">' . esc_html__( 'Tap', 'songpress' ) . '</button>';
		$o .= '<label class="spd-pill" title="' . esc_attr__( 'Time signature (everyone)', 'songpress' ) . '"><select id="spd-meter" data-f="meter" aria-label="' . esc_attr__( 'Time signature', 'songpress' ) . '">';
		$m  = (string) ( $s->meter ? $s->meter : '4/4' );
		foreach ( array_unique( array( '4/4', '3/4', '2/4', '6/8', '5/4', '7/8', '12/8', $m ) ) as $v ) {
			$o .= '<option' . selected( $m, $v, false ) . '>' . esc_html( $v ) . '</option>';
		}
		$o .= '</select></label>';
		$o .= '<label class="spd-pill" title="' . esc_attr__( 'Key (everyone)', 'songpress' ) . '"><input id="spd-key" data-f="musical_key" maxlength="12" size="5" placeholder="' . esc_attr__( 'Key', 'songpress' ) . '" value="' . esc_attr( (string) $s->musical_key ) . '" aria-label="' . esc_attr__( 'Key', 'songpress' ) . '"></label>';
		$o .= self::tb( 'spd-click', self::icon( 'click' ), __( 'Click (C)', 'songpress' ) );
		$o .= '<button type="button" class="spd-pill spd-drumbtn" id="spd-drums" aria-expanded="false" aria-controls="spd-drumpad" title="' . esc_attr__( 'Drum loop (D): a beat to play along to, shared with everyone', 'songpress' ) . '">' . esc_html__( 'Drums', 'songpress' ) . '</button>';
		$o .= '<label class="spd-pill" title="' . esc_attr__( 'Count-in before recording', 'songpress' ) . '"><select id="spd-count" aria-label="' . esc_attr__( 'Count-in', 'songpress' ) . '"><option value="0">' . esc_html__( 'No count-in', 'songpress' ) . '</option><option value="1" selected>' . esc_html__( 'Count 1 bar', 'songpress' ) . '</option><option value="2">' . esc_html__( 'Count 2 bars', 'songpress' ) . '</option></select></label>';
		$o .= '</div>';
		$o .= '<div class="spd-tgroup spd-io">';
		$o .= '<label class="spd-pill spd-dev" title="' . esc_attr__( 'Your audio interface or mic. Each track picks its input on it.', 'songpress' ) . '"><span>' . esc_html__( 'Interface', 'songpress' ) . '</span><select id="spr-in"><option value="">' . esc_html__( 'Default microphone', 'songpress' ) . '</option></select></label>';
		$o .= '<button type="button" class="spd-pill spd-on" id="spr-on">' . esc_html__( 'Turn on input', 'songpress' ) . '</button>';
		$o .= '<span class="spd-inmeter" aria-hidden="true"><i id="spr-lvl"></i><b id="spr-clip" hidden>' . esc_html__( 'CLIP', 'songpress' ) . '</b></span>';
		$o .= '<button type="button" class="spd-pill spd-lat" id="spr-measure" aria-expanded="false" aria-controls="spr-cal" title="' . esc_attr__( 'Delay: how late your headphones and input are. Takes are moved by this much.', 'songpress' ) . '">&#127911; <b id="spr-lag">0 ms</b></button>';
		$o .= '</div>';
		$o .= '<div class="spd-cal" id="spr-cal" hidden>';
		$o .= '<p><b>' . esc_html__( 'Line up your takes', 'songpress' ) . '</b></p>';
		$o .= '<p>' . esc_html__( 'Your interface, your headphones (AirPods and other Bluetooth headphones most of all) and the browser each add a little delay, so a take would land behind the beat. Measure it once for each interface and pair of headphones; every take is then moved to line up with the click.', 'songpress' ) . '</p>';
		$o .= '<p>' . esc_html__( 'With an interface: run a cable from an output to the input of the first armed track (or hold the headphones to the mic), then press Start. You will hear 8 clicks. With AirPods, hold one right next to the mic. If the mic cannot hear them, tap the mic or say "ta" with each click.', 'songpress' ) . '</p>';
		$o .= '<p><button type="button" class="spe-save" id="spr-calgo">' . esc_html__( 'Start', 'songpress' ) . '</button> <span id="spr-calread" role="status"></span></p>';
		$o .= '<label class="spr-f"><span>' . esc_html__( 'Or type it (ms)', 'songpress' ) . '</span><input type="number" id="spr-lagms" min="0" max="2000" inputmode="numeric" placeholder="' . esc_attr__( 'auto', 'songpress' ) . '"></label>';
		$o .= '<p class="spe-help">' . esc_html__( 'To hear yourself with no delay while recording, turn on your interface\'s direct (zero-latency) monitoring. The browser never plays your input back, so there is no second, late copy in your headphones.', 'songpress' ) . '</p>';
		$o .= '</div>';
		return $o . '</div>';
	}

	/** What the recorder needs to know. */
	private static function recorder_cfg( $id ) {
		$max    = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
		$tracks = array_map( array( __CLASS__, 'track_out' ), self::tracks( $id ) ); // first: it gives loose takes a track
		return array(
			'max'     => $max,
			'maxtext' => $max ? size_format( $max ) : '',
			'maxmin'  => self::MAX_TAKE_MIN,
			'kbps'    => 192,
			'kit'     => SONGPRESS_URL . 'assets/drums/',
			'lame'    => SONGPRESS_URL . 'assets/lame.min.js?v=' . SONGPRESS_VERSION, // loaded by session-daw.js when a take or a bounce is first saved
			'tracks'  => $tracks,
			'takes'   => array_map( array( __CLASS__, 'take_out' ), self::takes( $id ) ),
			'i'       => array(
				'input' => __( 'Input', 'songpress' ), 'defmic' => __( 'Default microphone', 'songpress' ), 'inputon' => __( 'Input on', 'songpress' ),
				/* translators: %s: device name */
				'sysdef' => __( 'System default (%s)', 'songpress' ),
				/* translators: %s: device name */
				'listento' => __( 'Listening to: %s', 'songpress' ),
				/* translators: 1: the device picked, 2: the one used instead */
				'ingone' => __( '"%1$s" could not be opened (unplugged, or in use by another app), so the browser is using "%2$s". Pick it again once it is connected.', 'songpress' ),
				'inshort' => __( 'In', 'songpress' ), 'stereo' => __( '(stereo)', 'songpress' ), 'trackin' => __( 'Input for this track', 'songpress' ),
				'nomic' => __( 'This browser cannot record. Use Chrome, Edge, Firefox or Safari on a computer or phone.', 'songpress' ),
				'denied' => __( 'The microphone is blocked. Allow it for this site in the browser (the icon by the address), then try again.', 'songpress' ),
				'ready' => __( 'Input on. Keep the levels out of the red. To hear yourself with no delay, use your interface\'s direct monitoring.', 'songpress' ),
				'btwarn' => __( 'These look like wireless headphones (AirPods or Bluetooth). Press the delay button once so your takes land on the beat.', 'songpress' ),
				'guessed' => __( 'A guess from the browser. Press to measure the real delay.', 'songpress' ), 'measured' => __( 'Measured on this device', 'songpress' ),
				'listening' => __( 'Listening…', 'songpress' ),
				/* translators: %s: milliseconds */
				'calok' => __( '%s ms. Takes from now on are moved by that much.', 'songpress' ),
				'calfail' => __( 'The mic did not hear the clicks clearly. Hold the headphone closer to the mic, or tap along, and try again.', 'songpress' ),
				'counting' => __( 'Count-in…', 'songpress' ), 'recording' => __( 'Recording. Press Stop (or R) when done.', 'songpress' ), 'tooshort' => __( 'That take was too short to keep.', 'songpress' ),
				'encoding' => __( 'Making the MP3…', 'songpress' ), 'encfail' => __( 'Could not make the MP3. Reload the page and try again.', 'songpress' ), 'uploading' => __( 'Saving the take…', 'songpress' ),
				'upfail' => __( 'The take was not saved (no connection?). It is still here: try again, or download it.', 'songpress' ),
				/* translators: %s: a size like 8 MB */
				'toobig' => __( 'This take is bigger than the site allows (%s). Download it, or record a shorter take.', 'songpress' ),
				/* translators: %s: take name */
				'saved' => __( 'Saved "%s" to the session.', 'songpress' ), 'retry' => __( 'Try saving again', 'songpress' ), 'download' => __( 'Download', 'songpress' ),
				'takename' => __( 'Region name', 'songpress' ), 'take' => __( 'Take', 'songpress' ), 'recshort' => __( 'Recording…', 'songpress' ),
				/* translators: %s: region name */
				/* translators: %s: milliseconds */
				'lagged' => __( 'moved %s ms', 'songpress' ),
				'mute' => __( 'Mute for everyone', 'songpress' ), 'solo' => __( 'Solo (just for you)', 'songpress' ), 'arm' => __( 'Arm for recording (just for you)', 'songpress' ),
				'volume' => __( 'Volume', 'songpress' ), 'pan' => __( 'Pan', 'songpress' ), 'master' => __( 'Master', 'songpress' ),
				'track' => __( 'Track', 'songpress' ), 'addtrack' => __( 'Add a track', 'songpress' ), 'duptrack' => __( 'Duplicate a track: the one you last clicked, or the one with the selected region', 'songpress' ), 'm_duptrack' => __( 'Duplicate track', 'songpress' ), 'onetrack' => __( 'track', 'songpress' ), 'tracks' => __( 'tracks', 'songpress' ),
				'notracks' => __( 'No tracks yet. Add one, arm it (R) and press record. Or just press record: a track is made for you.', 'songpress' ),
				/* translators: %s: track name */
				'iconfor' => __( 'Icon for %s', 'songpress' ), 'close' => __( 'Close', 'songpress' ),
				'icbuiltin' => __( 'Built in', 'songpress' ), 'icuploaded' => __( 'Uploaded', 'songpress' ), 'icsongpress' => __( 'From SongPress', 'songpress' ),
				'icauto' => __( 'Automatic', 'songpress' ), 'icpeople' => __( 'People', 'songpress' ), 'icbands' => __( 'Bands', 'songpress' ), 'icupload' => __( 'Upload a picture', 'songpress' ), 'icloading' => __( 'Loading…', 'songpress' ),
				'icnoup' => __( 'No icons uploaded yet. Upload a picture above: it is kept in the Media Library for every session.', 'songpress' ),
				'icnodb' => __( 'No profile photos yet. Add photos to people and bands, and they show up here.', 'songpress' ),
				'iconup' => __( 'Uploading the icon…', 'songpress' ), 'iconsaved' => __( 'Icon saved.', 'songpress' ), 'icontoobig' => __( 'That picture is too big. Use one under 4 MB.', 'songpress' ),
				'ic_vox' => __( 'Vocals', 'songpress' ), 'ic_choir' => __( 'Backing', 'songpress' ), 'ic_guitar' => __( 'Electric', 'songpress' ), 'ic_acoustic' => __( 'Acoustic', 'songpress' ),
				'ic_bass' => __( 'Bass', 'songpress' ), 'ic_keys' => __( 'Keys', 'songpress' ), 'ic_synth' => __( 'Synth', 'songpress' ), 'ic_drums' => __( 'Drums', 'songpress' ),
				'ic_perc' => __( 'Percussion', 'songpress' ), 'ic_strings' => __( 'Strings', 'songpress' ), 'ic_brass' => __( 'Brass', 'songpress' ), 'ic_sax' => __( 'Winds', 'songpress' ),
				'ic_wave' => __( 'Audio', 'songpress' ), 'ic_loop' => __( 'Loop', 'songpress' ), 'ic_fx' => __( 'Effects', 'songpress' ), 'ic_head' => __( 'Monitor', 'songpress' ),
				'starter' => __( 'Starter', 'songpress' ), 'startertip' => __( 'Bring in the audio of a work marked Starter to write over. One per session.', 'songpress' ),
				'starterhead' => __( 'Starters', 'songpress' ), 'nostarters' => __( 'No starters yet. In the Works list, set a work\'s status to Starter and give it audio, and it shows up here.', 'songpress' ),
				'noaudio' => __( 'no audio', 'songpress' ), 'current' => __( 'in this session', 'songpress' ), 'starterin' => __( 'Bringing in the starter…', 'songpress' ),
				/* translators: 1: the starter in the session now, 2: the new one */
				'starterswap' => __( 'Replace the starter "%1$s" with "%2$s"? A session has one starter.', 'songpress' ),
				/* translators: %s: work title */
				'starterok' => __( 'Starter "%s" is on the top track.', 'songpress' ),
				'trackname' => __( 'Track name', 'songpress' ), 'deltrack' => __( 'Delete the track', 'songpress' ),
				/* translators: %s: track name */
				'deltrackask' => __( 'Delete the track "%s"? Its regions go to the audio pool, so you can put them back.', 'songpress' ),
				'nosplit' => __( 'Put the playhead over a region to split it (S).', 'songpress' ),
				'nothing' => __( 'No tracks to play. Unmute one, or record a take.', 'songpress' ), 'loadfail' => __( 'A track could not be loaded. Reload the page and try again.', 'songpress' ),
				'mixing' => __( 'Mixing the tracks…', 'songpress' ),
				'nopick' => __( 'Select a take first: click it.', 'songpress' ), 'inuse' => __( 'That take is already the one in use.', 'songpress' ), 'picked' => __( 'Using %s here. The other takes are muted and stay in the take folder.', 'songpress' ),
				'cutdone' => __( 'Cut. It is in the audio pool until you paste it (Ctrl+V or Cmd+V) at the playhead.', 'songpress' ), 'copydone' => __( 'Copied. Move the playhead and paste (Ctrl+V or Cmd+V).', 'songpress' ), 'nopaste' => __( 'Nothing to paste. Select a region and cut or copy it first.', 'songpress' ),
				/* translators: %s: track name */ 'folder' => __( 'Take folder: %s', 'songpress' ), 'foldertip' => __( 'Every take on this track. Pick the one that plays; the others stay here, muted. Split at the phrases (S) to use the best piece of each.', 'songpress' ),
				/* translators: %s: bar number */ 'barat' => __( 'bar %s', 'songpress' ), 'tkon' => __( 'playing', 'songpress' ), 'tkoff' => __( 'in the folder', 'songpress' ),
				'pool' => __( 'Audio pool', 'songpress' ), 'pooltip' => __( 'Audio taken off the timeline is kept here. Put it back at the playhead on the selected or armed track.', 'songpress' ), 'poolnone' => __( 'Nothing here. Deleted regions and the takes of deleted tracks land here, so nothing is lost.', 'songpress' ),
				'putback' => __( 'Put back', 'songpress' ), 'forgood' => __( 'Delete for good', 'songpress' ), /* translators: %s: take name */ 'forgoodask' => __( 'Delete "%s" and its audio for good? This cannot be undone.', 'songpress' ),
				/* translators: %s: take name */ 'binned' => __( '%s is in the audio pool. Open the pool to put it back.', 'songpress' ), 'notrack' => __( 'Make a track first.', 'songpress' ),
				'stemsing' => __( 'Making stems…', 'songpress' ), 'stemsdone' => __( 'Stems downloaded: %d files.', 'songpress' ),
				'drums' => __( 'Drums', 'songpress' ), 'drumson' => __( 'Play the drum loop', 'songpress' ), 'pattern' => __( 'Pattern', 'songpress' ), 'custom' => __( 'Your own', 'songpress' ),
				'kick' => __( 'Kick', 'songpress' ), 'snare' => __( 'Snare', 'songpress' ), 'hat' => __( 'Hi-hat', 'songpress' ), 'open' => __( 'Open hat', 'songpress' ), 'stick' => __( 'Side stick', 'songpress' ), 'ride' => __( 'Ride', 'songpress' ), 'crash' => __( 'Crash', 'songpress' ), 'tom' => __( 'Tom', 'songpress' ), 'floor' => __( 'Floor tom', 'songpress' ), 'clear' => __( 'Clear', 'songpress' ),
				'drumhelp' => __( 'Tap the squares to make your own beat. It plays with the tracks and while you record, everyone in the session hears the same loop, and it goes into a bounce.', 'songpress' ),
				'p_rock' => __( 'Rock', 'songpress' ), 'p_four' => __( 'Four on the floor', 'songpress' ), 'p_half' => __( 'Half-time', 'songpress' ), 'p_hip' => __( 'Hip-hop', 'songpress' ), 'p_ballad' => __( 'Ballad', 'songpress' ), 'p_ride' => __( 'Rock on the ride', 'songpress' ), 'p_waltz' => __( 'Waltz (3/4)', 'songpress' ), 'p_six' => __( '6/8', 'songpress' ),
				/* translators: %d: beats per minute */
				'tapnow' => __( 'Tap anywhere, in time', 'songpress' ), 'tapend' => __( 'Press any key when done', 'songpress' ),
				/* translators: %d: a number */
				'mixname' => __( 'Mix %d', 'songpress' ),
				/* translators: %s: mix name */
				'bounced' => __( 'Bounced "%s". It is now the session\'s audio, and goes with it into the work.', 'songpress' ),
				/* translators: %s: mix name */
				'bouncedme' => __( 'Bounced "%s". It is on the Bounces track, muted. The person who started the session can make it the session\'s audio.', 'songpress' ),
				/* translators: %s: file name */
				'bouncedl' => __( 'Bounced. "%s" is saved to your computer (your Downloads folder).', 'songpress' ),
				'bouncedto' => __( 'Bounced. Saved as "%s".', 'songpress' ),
				'bouncename' => __( 'Name the bounced MP3:', 'songpress' ),
				'marker' => __( 'Marker', 'songpress' ), 'markname' => __( 'Name the marker (Intro, Verse, Chorus…)', 'songpress' ),
				'markedit' => __( 'Rename the marker. Clear the name to remove it.', 'songpress' ), 'markjump' => __( 'Click to jump here, Shift-click to loop it. Drag the middle to move it, drag an edge to resize it. Double-click to rename or remove.', 'songpress' ),
				/* translators: %s: marker name */
				'markgone' => __( 'Removed the marker "%s".', 'songpress' ),
				/* translators: %d: number of inputs */
				'chans' => __( '%d inputs', 'songpress' ), 'chan1' => __( '1 input', 'songpress' ),
				/* translators: %d: number of inputs */
				'chanstip' => __( 'Your browser passes %d inputs from this interface to the page. Chrome and Edge pass at most 2 from any interface; Firefox can pass more. Each track picks one of these, or a stereo pair.', 'songpress' ),
				/* translators: %d: number of inputs */
				'natchans' => __( 'The SongPress app records all %d inputs of this interface itself. Each track picks one of these, or a stereo pair.', 'songpress' ),
				'takewait' => __( 'Waiting to upload', 'songpress' ),
				/* translators: %s: take name */
				'takewaits' => __( 'Not connected: "%s" is kept on this device and will upload when the connection is back. Keep this page open, or come back to this session later.', 'songpress' ),
				'fit' => __( 'Fit', 'songpress' ),
				'fadein' => __( 'Fade in: drag right', 'songpress' ), 'fadeout' => __( 'Fade out: drag left', 'songpress' ),
				'm_cut' => __( 'Cut', 'songpress' ), 'm_copy' => __( 'Copy', 'songpress' ), 'm_paste' => __( 'Paste here', 'songpress' ), 'm_dup' => __( 'Duplicate', 'songpress' ),
				'm_split' => __( 'Split here', 'songpress' ), 'm_delete' => __( 'Delete (to the Pool)', 'songpress' ),
				'm_fin1' => __( 'Fade in: 1 beat', 'songpress' ), 'm_fin2' => __( 'Fade in: 1 bar', 'songpress' ), 'm_fout1' => __( 'Fade out: 1 beat', 'songpress' ), 'm_fout2' => __( 'Fade out: 1 bar', 'songpress' ), 'm_nofade' => __( 'Remove fades', 'songpress' ),
				'm_loop4' => __( 'Loop it 4 times', 'songpress' ), 'm_unloop' => __( 'Stop looping', 'songpress' ),
				'm_use' => __( 'Use this take', 'songpress' ), 'm_mute' => __( 'Mute', 'songpress' ), 'm_unmute' => __( 'Unmute', 'songpress' ), 'm_rename' => __( 'Rename…', 'songpress' ),
				'm_loopplay' => __( 'Loop playback over it', 'songpress' ), 'm_head' => __( 'Move the playhead here', 'songpress' ),
				'm_addmark' => __( 'Add a marker here…', 'songpress' ), 'm_startph' => __( 'Start at the playhead', 'songpress' ), 'm_endph' => __( 'End at the playhead', 'songpress' ),
				'm_loopsec' => __( 'Loop this section', 'songpress' ), 'm_playsec' => __( 'Play from here', 'songpress' ), 'm_delmark' => __( 'Delete the marker', 'songpress' ),
				'm_markloop' => __( 'Make the loop a marker…', 'songpress' ), 'm_delall' => __( 'Delete all markers…', 'songpress' ), 'm_delallq' => __( 'Delete every marker in this session?', 'songpress' ),
				'm_icon' => __( 'Change the icon…', 'songpress' ), 'm_arm' => __( 'Arm for recording', 'songpress' ), 'm_disarm' => __( 'Disarm', 'songpress' ),
				/* translators: %s: take name */
				'compin' => __( 'Swiped "%s" into the comp.', 'songpress' ), 'take' => __( 'Take', 'songpress' ),
				'qscon' => __( 'Swipe: on', 'songpress' ), 'qscoff' => __( 'Swipe: off', 'songpress' ), 'qsctip' => __( 'Quick Swipe Comping: drag across a take to put that part in the comp; click a take to use all of it. Turn it off to select takes instead.', 'songpress' ),
				'm_usewhole' => __( 'Use the whole take', 'songpress' ), 'm_deltake' => __( 'Delete the take (to the Pool)', 'songpress' ),
				'm_qscon' => __( 'Turn on Quick Swipe Comping', 'songpress' ), 'm_qscoff' => __( 'Turn off Quick Swipe Comping', 'songpress' ),
				'm_flatten' => __( 'Flatten (keep the comp)', 'songpress' ), 'm_flattenq' => __( 'Flatten the take folder? The comp stays as plain regions; the takes go to the Pool.', 'songpress' ),
				'm_unpack' => __( 'Unpack the takes to new tracks', 'songpress' ), 'm_openf' => __( 'Open the take folder', 'songpress' ), 'm_closef' => __( 'Close the take folder', 'songpress' ), 'm_takelist' => __( 'Take list…', 'songpress' ),
				'm_solo' => __( 'Solo', 'songpress' ), 'm_unsolo' => __( 'Unsolo', 'songpress' ), 'm_deltrack' => __( 'Delete the track…', 'songpress' ),
			),
		);
	}

	/** Bring back and Delete for good, for an archived session. */
	private static function archived_buttons( $id ) {
		return Songpress_Money::form_open( 'songpress_session_restore', 'spl-restore' ) . '<input type="hidden" name="session_id" value="' . (int) $id . '"><button class="spe-btn" type="submit">' . esc_html__( 'Bring back', 'songpress' ) . '</button></form> '
			. Songpress_Money::form_open( 'songpress_session_purge', 'spl-purge' ) . '<input type="hidden" name="session_id" value="' . (int) $id . '"><button class="spe-btn quiet" type="submit" onclick="return confirm(\'' . esc_js( __( 'Delete this session for good, with its tracks, recordings and chat? This cannot be undone.', 'songpress' ) ) . '\')">' . esc_html__( 'Delete for good', 'songpress' ) . '</button></form>';
	}

	private static function render_one( $id ) {
		$s = $id ? self::get( $id ) : null;
		if ( $s && ! empty( $s->archived_at ) && Songpress_Caps::can( 'edit_any' ) ) {
			return '<div class="spe-top">' . Songpress_Screens::back( self::url( array( 'archived' => 1 ) ), __( 'Archived sessions', 'songpress' ) ) . '<h2>' . esc_html( '' !== (string) $s->title ? $s->title : __( '(untitled)', 'songpress' ) ) . '</h2></div><p class="spe-note">' . esc_html__( 'This session is archived. Bring it back to open it.', 'songpress' ) . '</p><div class="spl-archived">' . self::archived_buttons( (int) $s->id ) . '</div>';
		}
		if ( ! $s || ! self::can_see( $id ) ) {
			return '<div class="spe-top">' . Songpress_Screens::back( self::url(), __( 'Sessions', 'songpress' ) ) . '<h2>' . esc_html__( 'Writing session', 'songpress' ) . '</h2></div><p class="spe-note bad">' . esc_html__( 'That session was not found, or you are not in it. Ask someone in it for its link.', 'songpress' ) . '</p>';
		}
		$full = self::full_access( $s );
		$ro   = $full ? '' : ' readonly';
		$f    = function ( $label, $html, $cls = '' ) {
			return '<label class="spe-field ' . esc_attr( $cls ) . '"><span>' . esc_html( $label ) . '</span>' . $html . '</label>';
		};

		$o  = '<div class="spd" id="spl"><div class="spd-box" id="spr">';
		// the top bar: back, name, save state, bounce, make it a work, delete
		$o .= '<div class="spd-bar">' . Songpress_Screens::back( self::url(), __( 'Sessions', 'songpress' ) );
		$o .= '<input id="spl-title" class="spd-title" value="' . esc_attr( $s->title ) . '" placeholder="' . esc_attr__( 'Untitled session', 'songpress' ) . '" aria-label="' . esc_attr__( 'Session name', 'songpress' ) . '"' . $ro . '>';
		$o .= '<span id="spl-state" class="spl-state" role="status" aria-live="polite"></span><span class="spd-grow"></span>';
		$o .= '<button type="button" class="spd-btn spd-ico" id="spd-sidebtn" aria-controls="spd-side" aria-pressed="true" title="' . esc_attr__( 'Show or hide lyrics and chat', 'songpress' ) . '">' . self::icon( 'side' ) . '<span>' . esc_html__( 'Lyrics and chat', 'songpress' ) . '</span></button>';
		$o .= '<button type="button" class="spd-btn" id="spd-bounce" title="' . esc_attr__( 'Mix what you hear to one MP3 and save it to your computer', 'songpress' ) . '">' . esc_html__( 'Bounce', 'songpress' ) . '</button>';
		$o .= '<button type="button" class="spd-btn" id="spd-pool" title="' . esc_attr__( 'Audio taken off the timeline: put it back on any track', 'songpress' ) . '">' . esc_html__( 'Pool', 'songpress' ) . ' <span>0</span></button>';
		$o .= '<button type="button" class="spd-btn" id="spd-use" title="' . esc_attr__( 'Use the selected take here: other takes on its track that overlap it are muted, not deleted (U)', 'songpress' ) . '">' . esc_html__( 'Use this take', 'songpress' ) . '</button>';
		$o .= '<button type="button" class="spd-btn" id="spd-stems" title="' . esc_attr__( 'Download one WAV file per track, all starting at bar 1, for a producer or another program', 'songpress' ) . '">' . esc_html__( 'Stems', 'songpress' ) . '</button>';
		if ( self::can_make_work( $s ) ) {
			$ser = self::serial_of( $s );
			$o  .= '<button type="button" class="spd-btn acc" id="spl-work" data-serial="' . esc_attr( $ser ) . '">' . esc_html( '' !== $ser ? sprintf( /* translators: %s: serial number */ __( 'Update work %s', 'songpress' ), $ser ) : __( 'Make it a work', 'songpress' ) ) . '</button>';
			$o  .= '<button type="button" class="spd-btn" id="spl-split" title="' . esc_attr__( 'A cowriter split sheet for the work, with a signing link for each writer', 'songpress' ) . '"' . ( '' === $ser ? ' hidden' : '' ) . '>' . esc_html__( 'Split sheet', 'songpress' ) . '</button>';
		}
		if ( Songpress_Caps::can( 'edit_any' ) ) {
			$o .= Songpress_Money::form_open( 'songpress_session_delete', 'spl-del' ) . '<input type="hidden" name="session_id" value="' . (int) $id . '"><button class="spd-btn quiet" type="submit" onclick="return confirm(\'' . esc_js( __( 'Archive this session? It leaves the list and its link stops working. A Manager can bring it back from Archived sessions.', 'songpress' ) ) . '\')">' . esc_html__( 'Archive', 'songpress' ) . '</button></form>';
		}
		$o .= '</div>';
		$o .= self::transport( $s );

		$o .= '<div class="spd-main"><div class="spd-arr">';
		$o .= '<div class="spd-drumpad" id="spd-drumpad" hidden></div><input type="hidden" id="spd-drumsval" data-f="drums" value="' . esc_attr( (string) ( $s->drums ?? '' ) ) . '"><input type="hidden" id="spd-marksval" data-f="markers" value="' . esc_attr( (string) ( $s->markers ?? '' ) ) . '">';
		$o .= '<div class="spd-scroll" id="spd-scroll" tabindex="-1"></div>';
		$o .= '<div class="spd-foot"><label class="spd-zl"><span>' . esc_html__( 'Zoom', 'songpress' ) . '</span><input type="range" id="spd-zoom" min="0" max="1000" step="1" aria-label="' . esc_attr__( 'Zoom', 'songpress' ) . '"></label>';
		$o .= '<button type="button" class="spd-fit" id="spd-fit" title="' . esc_attr__( 'Zoom out to show the whole song (Z)', 'songpress' ) . '">' . esc_html__( 'Fit', 'songpress' ) . '</button>';
		$o .= '<label class="spd-zl"><span>' . esc_html__( 'Snap', 'songpress' ) . '</span><select id="spd-snap"><option value="beat">' . esc_html__( 'Beat', 'songpress' ) . '</option><option value="bar">' . esc_html__( 'Bar', 'songpress' ) . '</option><option value="off">' . esc_html__( 'Off', 'songpress' ) . '</option></select></label>';
		$o .= '<p class="spr-say" id="spr-say" role="status" aria-live="polite"></p>';
		$o .= '</div>';
		$o .= '</div>';

		// the side: lyrics, chat, and the session's details and people
		$o .= '<aside class="spd-side" id="spd-side"><div class="spd-tabs" role="tablist">';
		foreach ( array( 'lyrics' => __( 'Lyrics', 'songpress' ), 'chat' => __( 'Chat', 'songpress' ), 'info' => __( 'Session', 'songpress' ) ) as $k => $label ) {
			$o .= '<button type="button" role="tab" class="spd-tab' . ( 'lyrics' === $k ? ' on' : '' ) . '" data-tab="' . $k . '" aria-selected="' . ( 'lyrics' === $k ? 'true' : 'false' ) . '">' . esc_html( $label ) . ( 'chat' === $k ? ' <b class="spd-badge" id="spd-unread" hidden></b>' : '' ) . '</button>';
		}
		$o .= '</div>';
		$o .= '<section class="spd-pane on" data-pane="lyrics"><span class="spl-hint">' . esc_html__( 'Everyone here can type at once. Chords in [brackets] work.', 'songpress' ) . '</span>';
		$o .= '<span class="spl-ink" id="spl-ink"><span class="spl-back" id="spl-back" aria-hidden="true"></span><textarea id="spl-lyrics" class="spl-lyrics" spellcheck="true" rows="18" aria-label="' . esc_attr__( 'Lyrics', 'songpress' ) . '" placeholder="' . esc_attr__( 'Start writing…', 'songpress' ) . '">' . esc_textarea( (string) $s->lyrics ) . '</textarea></span>';
		$o .= '<label class="spl-quiet spl-colorsw"><input type="checkbox" id="spl-colors" checked> ' . esc_html__( 'Color each person\'s words', 'songpress' ) . '</label></section>';
		$o .= '<section class="spd-pane spl-chat" data-pane="chat" hidden><div class="spl-log" id="spl-log" aria-live="polite"></div>';
		$o .= '<form class="spl-say" id="spl-say"><textarea id="spl-msg" rows="2" placeholder="' . esc_attr__( 'Message (Enter sends)', 'songpress' ) . '" aria-label="' . esc_attr__( 'Message', 'songpress' ) . '"></textarea><button class="spe-save" type="submit">' . esc_html__( 'Send', 'songpress' ) . '</button></form>';
		$o .= '<label class="spl-quiet"><input type="checkbox" id="spl-quiet"> ' . esc_html__( 'Hide lyric changes', 'songpress' ) . '</label></section>';
		$o .= '<section class="spd-pane" data-pane="info" hidden>';
		$o .= '<div class="spl-meta">';
		$o .= $f( __( 'Date', 'songpress' ), '<input type="date" data-f="session_date" value="' . esc_attr( $s->session_date ) . '"' . $ro . '>' );
		$o .= $f( __( 'Time', 'songpress' ), '<input type="time" data-f="session_time" value="' . esc_attr( $s->session_time ) . '"' . $ro . '>' );
		$o .= $f( __( 'Where', 'songpress' ), '<input data-f="location" value="' . esc_attr( $s->location ) . '"' . $ro . '>', 'grow' );
		$o .= $f( __( 'Work serial', 'songpress' ), '<input data-f="serial" size="8" placeholder="0378" value="' . esc_attr( self::serial_of( $s ) ) . '"' . $ro . '>' );
		$o .= '</div>';
		$o .= $f( __( 'Notes', 'songpress' ), '<textarea data-f="notes" rows="4">' . esc_textarea( (string) $s->notes ) . '</textarea>' );
		$o .= $f( __( 'Session audio (a bounce, or any link)', 'songpress' ), '<input type="url" data-f="audio_url" value="' . esc_attr( $s->audio_url ) . '"' . $ro . '>' );
		$o .= '<audio id="spl-player" controls preload="none"' . ( '' !== (string) $s->audio_url ? ' src="' . esc_url( $s->audio_url ) . '"' : ' hidden' ) . '></audio>';
		$o .= '<h4>' . esc_html__( 'People in this session', 'songpress' ) . '</h4><div id="spl-people"></div>';
		if ( $full ) {
			$o .= '<div class="spl-add"><select id="spl-pick" aria-label="' . esc_attr__( 'Add a person', 'songpress' ) . '"><option value="">' . esc_html__( 'Add someone with a login…', 'songpress' ) . '</option></select>';
			$o .= '<input id="spl-addname" placeholder="' . esc_attr__( 'or type a name', 'songpress' ) . '" aria-label="' . esc_attr__( 'Name', 'songpress' ) . '"><button type="button" class="spe-btn" id="spl-add">' . esc_html__( 'Add', 'songpress' ) . '</button></div>';
			$o .= '<p class="spe-help">' . esc_html__( 'Shares are percentages and carry over when the session becomes a work.', 'songpress' ) . '</p>';
			$o .= '<div class="spl-link"><button type="button" class="spe-btn" id="spl-share">' . esc_html__( 'Copy the join link', 'songpress' ) . '</button> <button type="button" class="spe-btn spl-quietbtn" id="spl-reshare">' . esc_html__( 'Make a new link', 'songpress' ) . '</button>';
			$o .= '<p class="spe-help">' . esc_html__( 'Anyone you send the link to can join. People with a login log in; people without one make an account and join as a Contributor. A new link stops the old one working.', 'songpress' ) . '</p></div>';
		}
		$o .= '</section>';
		$o .= '<div class="spl-here" id="spl-here" aria-label="' . esc_attr__( 'Here now', 'songpress' ) . '"></div>';
		$o .= '</aside></div>';
		$o .= '</div></div>';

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
			'idle'  => 5000,
			'users' => $full ? self::candidates() : array(),
			'rec'   => self::recorder_cfg( $id ),
			'i'     => array(
				'saving' => __( 'Saving…', 'songpress' ), 'saved' => __( 'Saved', 'songpress' ), 'offline' => __( 'Not connected. Your typing is kept and will be sent when the connection is back.', 'songpress' ),
				/* translators: %d: number of changes */
				'waiting' => __( 'Not connected. %d changes are kept on this device and will be sent when the connection is back.', 'songpress' ),
				/* translators: %d: number of changes */
				'sentup' => __( 'Back online: %d changes made offline were sent.', 'songpress' ),
				/* translators: 1: a person's name, 2: a take or track name */
				'overtaken' => __( '%1$s changed "%2$s" while you were offline, so your change to it was not made.', 'songpress' ),
				/* translators: 1: a person's name, 2: a take or track name */
				'keptdel' => __( '%1$s changed "%2$s" while you were offline, so it was not deleted.', 'songpress' ),
				/* translators: %s: the reason */
				'notsent' => __( 'A change made offline could not be made: %s', 'songpress' ),
				'usemine' => __( 'Use mine', 'songpress' ), 'keeptheirs' => __( 'Keep theirs', 'songpress' ), 'delanyway' => __( 'Delete anyway', 'songpress' ), 'ok' => __( 'OK', 'songpress' ), 'someone' => __( 'Someone', 'songpress' ),
				'merged' => __( 'Merged with changes from someone else', 'songpress' ), 'here' => __( 'Here now', 'songpress' ), 'you' => __( 'you', 'songpress' ), 'typing' => __( 'writing lyrics', 'songpress' ), 'chatting' => __( 'typing a message', 'songpress' ),
				'changed' => __( 'changed', 'songpress' ), 'to' => __( 'to', 'songpress' ), 'added' => __( 'added', 'songpress' ), 'removed' => __( 'removed', 'songpress' ), 'nochat' => __( 'No messages yet. Say hello.', 'songpress' ),
				'name' => __( 'Name', 'songpress' ), 'ipi' => __( 'IPI', 'songpress' ), 'share' => __( 'Share %', 'songpress' ), 'remove' => __( 'Remove', 'songpress' ), 'login' => __( 'has a login', 'songpress' ), 'nologin' => __( 'no login', 'songpress' ),
				'copied' => __( 'Link copied. Send it to the people writing with you.', 'songpress' ), 'copy' => __( 'Copy this link:', 'songpress' ), 'renew' => __( 'Make a new link? The old link will stop working.', 'songpress' ), 'total' => __( 'Shares add up to %s%%', 'songpress' ), 'nobody' => __( 'Nobody yet.', 'songpress' ),
				'recording' => __( 'recording', 'songpress' ), 'recorded' => __( 'recorded', 'songpress' ),
				'madework' => __( 'made it a work:', 'songpress' ), 'updwork' => __( 'updated work', 'songpress' ), 'openwork' => __( 'Open it', 'songpress' ),
				'askwork' => __( 'Make this session a work in the Works list? Its title, lyrics, audio and the people here with their IPI and shares go into it. The session stays.', 'songpress' ),
				/* translators: %s: serial number */
				'askupd' => __( 'Update work %s from this session? Its lyrics and audio are replaced with the session\'s (when the session has them), and its writers with the people here. Publishers and labels stay.', 'songpress' ),
				/* translators: %s: serial number */
				'workmade' => __( 'Work %s is in the Works list.', 'songpress' ), 'workupd' => __( 'Work %s is updated.', 'songpress' ),
				/* translators: %s: serial number */
				'updbtn' => __( 'Update work %s', 'songpress' ),
				'splith' => __( 'Split sheet for %s: send each writer their link to sign', 'songpress' ), 'signed' => __( 'signed', 'songpress' ), 'copylink' => __( 'Copy link', 'songpress' ), 'copied1' => __( 'Copied', 'songpress' ), 'close' => __( 'Close', 'songpress' ),
			),
		);
		$o .= '<script>window.SP_SS=' . wp_json_encode( $cfg ) . ';</script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/session-merge.js?v=' . SONGPRESS_VERSION ) . '"></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/outbox.js?v=' . SONGPRESS_VERSION ) . '"></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/sessions.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/session-recorder.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/session-daw.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		$o .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/writing-tools.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		return $o;
	}
}
