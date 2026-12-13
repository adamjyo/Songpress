<?php
defined( 'ABSPATH' ) || exit;

/**
 * Notes, inside the SongPress app (the old S&P Catalog notes app): dated notes about the work, searchable, with pinning,
 * archiving, key, tempo, authors and place, and links to the songs a note mentions (^0378 or #0378). Managers only.
 * The old notes and song ratings can be loaded once from the catalog file.
 */
class Songpress_Journal {

	const PER_PAGE = 40;
	const KINDS    = array( 'day' => 'Day', 'note' => 'Note', 'idea' => 'Idea', 'session' => 'Session', 'log' => 'Log' );
	const LOG_MARK = '--- Your notes: write below this line, it is kept ---';

	public static function init() {
		add_action( 'admin_post_songpress_journal_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_songpress_journal_flag', array( __CLASS__, 'handle_flag' ) );
		add_action( 'admin_post_songpress_journal_ajax', array( __CLASS__, 'handle_ajax' ) );
		add_action( 'wp_ajax_songpress_journal_ajax', array( __CLASS__, 'handle_ajax' ) );
	}

	private static function t() {
		return Songpress_Install::table( 'journal' );
	}

	/** Pull a serial like 0378 or 0258-01 off the front of a title. Pure. */
	public static function serial_in( $text ) {
		if ( preg_match( '/^\s*#?(\d{3,5})(?:-(\d{1,2}))?\b/', (string) $text, $m ) ) {
			return Songpress_Serial::format( (int) $m[1], isset( $m[2] ) ? (int) $m[2] : 0 );
		}
		return '';
	}

	/** Serials a note mentions as ^0378, ^0378-00 or #0378-02, normalized and without repeats. Pure. */
	public static function serials_in( $text ) {
		$out = array();
		if ( preg_match_all( '/[\^#](\d{3,5})(?:-(\d{1,2}))?\b/', (string) $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$out[ Songpress_Serial::format( (int) $x[1], isset( $x[2] ) ? (int) $x[2] : 0 ) ] = true;
			}
		}
		return array_keys( $out );
	}

	/** The single song a note names, or 0 when it names none or several. $byser maps serial to song id. */
	public static function sole_song( $text, array $byser ) {
		$ids = array();
		foreach ( self::serials_in( $text ) as $s ) {
			if ( isset( $byser[ $s ] ) ) {
				$ids[ $byser[ $s ] ] = true;
			}
		}
		return 1 === count( $ids ) ? (int) array_key_first( $ids ) : 0;
	}

	/** Songs a note mentions: rows of id, serial, title. */
	public static function mentioned( $text ) {
		global $wpdb;
		$ser = self::serials_in( $text );
		if ( ! $ser ) {
			return array();
		}
		$ph = implode( ',', array_fill( 0, count( $ser ), '%s' ) );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, serial, title FROM ' . Songpress_Install::table( 'songs' ) . " WHERE serial IN ({$ph}) ORDER BY serial", $ser ) ); // phpcs:ignore WordPress.DB
	}

	public static function kind( $k ) {
		return isset( self::KINDS[ $k ] ) ? $k : 'day';
	}

	/* ---------- import ---------- */

	/** Load the old journal and ratings. $pdo is an open connection to the old catalog file. Safe to run again. */
	public static function import_pdo( PDO $pdo ) {
		global $wpdb;
		$out = array( 'journal' => 0, 'ratings' => 0, 'activity' => 0 );
		$has = function ( $table ) use ( $pdo ) {
			$q = $pdo->prepare( "SELECT 1 FROM sqlite_master WHERE type='table' AND name = ?" );
			$q->execute( array( $table ) );
			return (bool) $q->fetchColumn();
		};
		$songs = Songpress_Install::table( 'songs' );
		$byser = array();
		$bylegacy = array();
		foreach ( $wpdb->get_results( "SELECT id, serial, legacy_id FROM {$songs}" ) as $r ) { // phpcs:ignore WordPress.DB
			$byser[ $r->serial ] = (int) $r->id;
			if ( $r->legacy_id ) {
				$bylegacy[ (int) $r->legacy_id ] = (int) $r->id;
			}
		}
		$j = self::t();
		if ( $has( 'work_log' ) ) {
			$rows = array();
			foreach ( $pdo->query( 'SELECT * FROM work_log' ) as $r ) {
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $r['log_date'] ) ) {
					continue;
				}
				$key   = 'old:' . (int) $r['id'];
				$title = trim( (string) ( $r['title'] ?? '' ) );
				$sid   = 0;
				$ser   = self::serial_in( $title );
				if ( '' !== $ser && isset( $byser[ $ser ] ) ) {
					$sid = $byser[ $ser ];
				}
				if ( ! $sid ) {
					$sid = self::sole_song( (string) ( $r['notes'] ?? '' ), $byser );
				}
				$rows[] = array( $key, substr( $r['log_date'], 0, 10 ), self::kind( (string) ( $r['kind'] ?? '' ) ), mb_substr( $title, 0, 255 ), self::clean_text( (string) ( $r['notes'] ?? '' ) )[0], mb_substr( (string) ( $r['place'] ?? '' ), 0, 191 ), $sid, (int) ! empty( $r['pinned'] ), (int) ! empty( $r['archived'] ),
					mb_substr( trim( (string) ( $r['song_key'] ?? '' ) ), 0, 16 ), mb_substr( trim( (string) ( $r['song_tempo'] ?? '' ) ), 0, 16 ), mb_substr( trim( (string) ( $r['authors'] ?? '' ) ), 0, 255 ), mb_substr( trim( (string) ( $r['latitude'] ?? '' ) ), 0, 24 ), mb_substr( trim( (string) ( $r['longitude'] ?? '' ) ), 0, 24 ), preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', (string) ( $r['created_at'] ?? '' ) ) ? str_replace( 'T', ' ', substr( $r['created_at'], 0, 19 ) ) : current_time( 'mysql' ) );
			}
			// only entries not already here, so a second load never doubles or overwrites edits
			$have = array_flip( $wpdb->get_col( "SELECT source_key FROM {$j} WHERE source_key IS NOT NULL" ) ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $r ) {
				if ( isset( $have[ $r[0] ] ) ) {
					// entries loaded before key, tempo, authors and place existed: fill only what is still blank
					foreach ( array( 9 => 'song_key', 10 => 'tempo', 11 => 'authors', 12 => 'latitude', 13 => 'longitude' ) as $i => $col ) {
						if ( '' !== $r[ $i ] ) {
							$wpdb->query( $wpdb->prepare( "UPDATE {$j} SET {$col} = %s WHERE source_key = %s AND {$col} = ''", $r[ $i ], $r[0] ) ); // phpcs:ignore WordPress.DB -- $col is one of five literals.
						}
					}
					continue;
				}
				$wpdb->insert( $j, array( 'source_key' => $r[0], 'log_date' => $r[1], 'kind' => $r[2], 'title' => $r[3], 'notes' => $r[4], 'place' => $r[5], 'song_id' => $r[6], 'pinned' => $r[7], 'archived' => $r[8], 'song_key' => $r[9], 'tempo' => $r[10], 'authors' => $r[11], 'latitude' => $r[12], 'longitude' => $r[13], 'user_id' => 0, 'created_at' => $r[14] ) );
				$out['journal']++;
			}
		}
		if ( $has( 'work_activity' ) ) {
			$at   = Songpress_Install::table( 'activity' );
			$seen = array_flip( $wpdb->get_col( "SELECT source_key FROM {$at} WHERE source_key <> ''" ) ); // phpcs:ignore WordPress.DB
			foreach ( $pdo->query( 'SELECT * FROM work_activity ORDER BY id' ) as $r ) {
				$k = 'old:' . (int) $r['id'];
				if ( isset( $seen[ $k ] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $r['day'] ) ) {
					continue;
				}
				$sr   = self::serials_in( '#' . (string) $r['serial_number'] );
				$sr   = $sr ? $sr[0] : '';
				$kind = in_array( $r['kind'], array( 'worked', 'wrote', 'released' ), true ) ? $r['kind'] : 'worked';
				$wpdb->insert( $at, array( 'day' => substr( $r['day'], 0, 10 ), 'kind' => $kind, 'song_id' => $byser[ $sr ] ?? 0, 'serial' => $sr, 'title' => mb_substr( (string) $r['song_title'], 0, 255 ), 'detail' => (string) $r['detail'], 'source_key' => $k, 'created_at' => (string) ( $r['created_at'] ?: current_time( 'mysql' ) ) ) );
				$out['activity'] = ( $out['activity'] ?? 0 ) + 1;
			}
		}
		if ( $has( 'song_ratings' ) ) {
			$rt = Songpress_Install::table( 'ratings' );
			foreach ( $pdo->query( 'SELECT song_id, voter, stars, created_at FROM song_ratings' ) as $r ) {
				$sid = $bylegacy[ (int) $r['song_id'] ] ?? 0;
				$st  = (int) $r['stars'];
				if ( ! $sid || $st < 1 || $st > 5 || '' === (string) $r['voter'] ) {
					continue;
				}
				$wpdb->query( $wpdb->prepare( "REPLACE INTO {$rt} (song_id, voter, stars, created_at) VALUES (%d, %s, %d, %s)", $sid, substr( (string) $r['voter'], 0, 64 ), $st, substr( str_replace( 'T', ' ', (string) $r['created_at'] ), 0, 19 ) ) ); // phpcs:ignore WordPress.DB
				$out['ratings']++;
			}
		}
		return $out;
	}

	/* ---------- queries ---------- */

	public static function search( $q, $show, $page ) {
		global $wpdb;
		$j     = self::t();
		$where = array( 'archived = ' . ( 'archived' === $show ? 1 : 0 ) );
		$args  = array();
		if ( '' !== $q ) {
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = '(title LIKE %s OR notes LIKE %s OR place LIKE %s OR authors LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		$w     = implode( ' AND ', $where );
		$count = "SELECT COUNT(*) FROM {$j} WHERE {$w}";
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count, $args ) ) : $wpdb->get_var( $count ) ); // phpcs:ignore WordPress.DB
		$sql   = "SELECT * FROM {$j} WHERE {$w} ORDER BY pinned DESC, log_date DESC, id DESC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( self::PER_PAGE, max( 0, $page - 1 ) * self::PER_PAGE ) ) ) ); // phpcs:ignore WordPress.DB
		return array( 'rows' => $rows, 'total' => $total );
	}

	public static function top_rated( $limit = 10 ) {
		global $wpdb;
		$r = Songpress_Install::table( 'ratings' );
		$s = Songpress_Install::table( 'songs' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT s.id, s.serial, s.title, AVG(r.stars) AS avg_stars, COUNT(*) AS votes FROM {$r} r JOIN {$s} s ON s.id = r.song_id GROUP BY s.id, s.serial, s.title ORDER BY avg_stars DESC, votes DESC LIMIT %d", (int) $limit ) ); // phpcs:ignore WordPress.DB
	}

	/* ---------- handlers ---------- */

	private static function guard( $nonce ) {
		check_admin_referer( $nonce );
		if ( ! Songpress_Caps::can( 'journal' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	private static function go( $args = array() ) {
		$ret  = isset( $_POST['sp_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sp_return'] ) ), '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$base = '' !== $ret ? $ret : Songpress_Editor::list_url();
		wp_safe_redirect( add_query_arg( array_merge( array( 'sp_page' => 'notes' ), $args ), $base ) );
		exit;
	}

	/** Save one entry from posted fields. Returns array( id, err ). Shared by the form handler and the Notes screen. */
	public static function persist( array $in ) {
		global $wpdb;
		$id    = absint( $in['entry_id'] ?? 0 );
		$notes = (string) ( $in['notes'] ?? '' );
		$title = sanitize_text_field( $in['title'] ?? '' );
		if ( '' === trim( $notes ) && '' === $title && ! $id ) {
			return array( 0, __( 'Write something first.', 'songpress' ) );
		}
		$ser = self::serial_in( $title );
		$sid = 0;
		if ( '' !== $ser ) {
			$sid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $ser ) ); // phpcs:ignore WordPress.DB
		}
		$row = array(
			'log_date' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in['log_date'] ?? '' ) ) ? $in['log_date'] : gmdate( 'Y-m-d' ),
			'kind'     => self::kind( (string) ( $in['kind'] ?? '' ) ),
			'title'    => $title,
			'notes'    => sanitize_textarea_field( $notes ),
			'place'    => sanitize_text_field( $in['place'] ?? '' ),
			'song_id'  => $sid,
			'song_key' => mb_substr( sanitize_text_field( $in['song_key'] ?? '' ), 0, 16 ),
			'tempo'    => mb_substr( sanitize_text_field( $in['tempo'] ?? '' ), 0, 16 ),
			'authors'  => mb_substr( sanitize_text_field( $in['authors'] ?? '' ), 0, 255 ),
		);
		if ( array_key_exists( 'lat', $in ) ) {
			$la = is_numeric( $in['lat'] ?? '' ) ? (float) $in['lat'] : null;
			$lo = is_numeric( $in['lng'] ?? '' ) ? (float) $in['lng'] : null;
			$ok = null !== $la && null !== $lo && abs( $la ) <= 90 && abs( $lo ) <= 180;
			$row['latitude']  = $ok ? (string) round( $la, 6 ) : '';
			$row['longitude'] = $ok ? (string) round( $lo, 6 ) : '';
		}
		if ( ! $sid ) {
			$byser = array();
			foreach ( self::serials_in( $notes ) as $sr ) {
				$byser[ $sr ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $sr ) ); // phpcs:ignore WordPress.DB
			}
			$row['song_id'] = self::sole_song( $notes, array_filter( $byser ) );
		}
		$cr = '';
		if ( isset( $in['created_at'] ) && preg_match( '/^(\d{4}-\d{2}-\d{2})/', (string) $in['created_at'], $cm ) ) {
			// Only the day is shown; keep the stored time of day so ordering inside a day does not change.
			$old = $id ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT created_at FROM ' . self::t() . ' WHERE id = %d', $id ) ) : '';
			$tod = preg_match( '/^\d{4}-\d{2}-\d{2} (\d{2}:\d{2}:\d{2})/', $old, $tm ) ? $tm[1] : substr( current_time( 'mysql' ), 11, 8 );
			$cr  = $cm[1] . ' ' . $tod;
		}
		if ( $id ) {
			if ( '' !== $cr ) {
				$row['created_at'] = $cr;
			}
			self::keep_version( $id, $row['title'], $row['notes'] );
			$wpdb->update( self::t(), $row, array( 'id' => $id ) );
			return array( $id, '' );
		}
		$wpdb->insert( self::t(), array_merge( $row, array( 'user_id' => get_current_user_id(), 'created_at' => '' !== $cr ? $cr : current_time( 'mysql' ) ) ) );
		return array( (int) $wpdb->insert_id, '' );
	}

	public static function handle_save() {
		self::guard( 'songpress_journal_save' );
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- cleaned in persist().
		list( $id, $err ) = self::persist( $in );
		if ( '' !== $err ) {
			self::go( array( 'j_err' => $err ) );
		}
		self::go( array( 'j_ok' => absint( $in['entry_id'] ?? 0 ) ? __( 'Entry saved.', 'songpress' ) : __( 'Entry added.', 'songpress' ) ) );
	}

	/** The shape the Notes screen works with. */
	const VERSION_GAP = 300;
	const VERSION_KEEP = 30;

	/** Before a note is overwritten, keep what it said (at most one copy every five minutes; the newest 30 stay). */
	/** How many characters in the text look like file bytes read as writing: control characters, accented-byte letters, the replacement character and the symbols a wrong text encoding produces. Curly quotes and dashes are writing. */
	private static function bad_chars( $text ) {
		return (int) @preg_match_all( '/[\x{0080}-\x{00BF}\x{00C0}-\x{00FF}\x{FFFD}\x{E000}-\x{F8FF}\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2020}-\x{2022}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}\x{201A}\x{201E}]/u', (string) $text );
	}

	/** A note that is mostly file bytes: a real share of its characters are byte-like, and there are plenty of them. Ordinary accented lyrics stay far under this. */
	public static function is_binary_note( $text ) {
		$text = (string) $text;
		if ( 1 !== @preg_match( '//u', $text ) ) {
			return true;
		}
		$bad = self::bad_chars( $text );
		if ( $bad >= 40 && $bad / max( 1, mb_strlen( $text ) ) >= 0.02 ) {
			return true;
		}
		// Plain-letter scraps (o6, DA4, y_nF!): a note where many of the lines are such scraps.
		$lines = 0;
		$scrap = 0;
		foreach ( explode( "\n", $text ) as $l ) {
			if ( '' === trim( $l ) ) {
				continue;
			}
			$lines++;
			if ( self::scrap_line( $l ) ) {
				$scrap++;
			}
		}
		return $scrap >= 25 && $scrap / max( 1, $lines ) >= 0.35;
	}

	/** A short line that is not a word or a phrase: up to 8 characters, and not a plain word of four or more letters or a couple of short words. */
	public static function scrap_line( $line ) {
		$t = trim( rtrim( (string) $line, "\r" ) );
		if ( '' === $t || mb_strlen( $t ) > 8 ) {
			return false;
		}
		if ( preg_match( '/^[A-G][#b]?(m|maj|min|sus|dim|aug|add)?\d*(\/[A-G][#b]?)?$/', $t ) || preg_match( '/^\d{1,3}$/', $t ) ) { // a chord or a plain number
			return false;
		}
		if ( preg_match( "/^\p{Lu}?\p{Ll}{3,}[.,!?]?$/u", $t ) || preg_match( "/^\p{L}{2,}[.,!?]? \p{L}{2,}[.,!?]?$/u", $t ) ) {
			return false;
		}
		return true;
	}

	/** In a note that is mostly file bytes, a line that is not writing: any byte-like character, or a scrap too short to be a word. */
	public static function junk_line( $line ) {
		$line = rtrim( (string) $line, "\r" );
		if ( '' === trim( $line ) ) {
			return false;
		}
		if ( 1 !== @preg_match( '//u', $line ) ) {
			return true;
		}
		$bad = self::bad_chars( $line );
		if ( $bad > 0 ) { // an accented lyric line in the middle stays: long, mostly letters, only a few accents
			$words = (int) preg_match_all( '/\p{L}{2,}/u', $line );
			return ! ( mb_strlen( $line ) >= 15 && $words >= 3 && $bad / mb_strlen( $line ) < 0.12 );
		}
		return self::scrap_line( $line ) || ( mb_strlen( trim( $line ) ) <= 4 && 1 !== preg_match( '/[A-Za-z0-9]{2,}/', $line ) );
	}

	/** The text with its unreadable lines taken out: array( clean text, number of lines removed ). Only notes that are mostly file bytes are touched. */
	public static function clean_text( $text ) {
		if ( ! self::is_binary_note( $text ) ) {
			return array( (string) $text, 0 );
		}
		$out = array();
		$n   = 0;
		foreach ( explode( "\n", (string) $text ) as $line ) {
			if ( self::junk_line( $line ) ) {
				$n++;
				continue;
			}
			$out[] = $line;
		}
		return array( trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) ), $n );
	}

	public static function keep_version( $id, $new_title, $new_notes ) {
		global $wpdb;
		$old = self::row( $id );
		if ( ! $old || ( (string) $old->title === (string) $new_title && (string) $old->notes === (string) $new_notes ) ) {
			return false;
		}
		$vt   = Songpress_Install::table( 'note_versions' );
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT saved_at FROM {$vt} WHERE entry_id = %d ORDER BY id DESC LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB
		if ( $last && ( strtotime( current_time( 'mysql' ) ) - strtotime( (string) $last ) ) < self::VERSION_GAP ) {
			return false;
		}
		$wpdb->insert( $vt, array( 'entry_id' => $id, 'title' => (string) $old->title, 'notes' => (string) $old->notes, 'user_id' => get_current_user_id(), 'saved_at' => current_time( 'mysql' ) ) );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$vt} WHERE entry_id = %d ORDER BY id DESC", $id ) ); // phpcs:ignore WordPress.DB
		foreach ( array_slice( (array) $ids, self::VERSION_KEEP ) as $gone ) {
			$wpdb->delete( $vt, array( 'id' => (int) $gone ) );
		}
		return true;
	}

	public static function shape( $e ) {
		return array(
			'id'       => (int) $e->id,
			'date'     => (string) $e->log_date,
			'kind'     => (string) $e->kind,
			'title'    => (string) $e->title,
			'notes'    => (string) $e->notes,
			'place'    => (string) $e->place,
			'key'      => (string) $e->song_key,
			'tempo'    => (string) $e->tempo,
			'authors'  => (string) $e->authors,
			'lat'      => (string) $e->latitude,
			'lng'      => (string) $e->longitude,
			'created'  => $e->created_at ? substr( (string) $e->created_at, 0, 10 ) : '',
			'pinned'   => (int) $e->pinned,
			'archived' => (int) $e->archived,
		);
	}

	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $s ) : strlen( (string) $s );
	}

	/** What moved between two copies of a note: changed fields as old and new, and how many characters of text came and went. Empty when nothing changed. */
	public static function changes( $a, $b ) {
		$out = array();
		foreach ( array( 'title' => 'title', 'log_date' => 'date', 'kind' => 'kind', 'place' => 'place', 'authors' => 'authors', 'song_key' => 'key', 'tempo' => 'tempo' ) as $col => $name ) {
			$x = (string) ( $a->$col ?? '' );
			$y = (string) ( $b->$col ?? '' );
			if ( $x !== $y ) {
				$out[ $name ] = array( function_exists( 'mb_substr' ) ? mb_substr( $x, 0, 40 ) : substr( $x, 0, 40 ), function_exists( 'mb_substr' ) ? mb_substr( $y, 0, 40 ) : substr( $y, 0, 40 ) );
			}
		}
		$o = (string) ( $a->notes ?? '' );
		$n = (string) ( $b->notes ?? '' );
		if ( $o !== $n ) {
			$p = 0;
			$m = min( strlen( $o ), strlen( $n ) );
			while ( $p < $m && $o[ $p ] === $n[ $p ] ) {
				$p++;
			}
			$q = 0;
			while ( $q < $m - $p && $o[ strlen( $o ) - 1 - $q ] === $n[ strlen( $n ) - 1 - $q ] ) {
				$q++;
			}
			$out['added']   = self::len( substr( $n, $p, strlen( $n ) - $p - $q ) );
			$out['removed'] = self::len( substr( $o, $p, strlen( $o ) - $p - $q ) );
		}
		return $out;
	}

	/** A note for the list: no body, just what the list needs (a short preview and the #tags), so the page stays small. The full text is fetched when a note is opened. */
	public static function shape_slim( $e ) {
		$a    = self::shape( $e );
		$body = (string) $a['notes'];
		$prose = preg_replace( '/```[\s\S]*?```/', ' ', $body );
		$tags  = array();
		if ( preg_match_all( '/(?:^|[\s(])#([A-Za-z][A-Za-z0-9\/_-]*)/', (string) $prose, $m ) ) {
			foreach ( $m[1] as $t ) {
				$tags[ strtolower( $t ) ] = $t;
			}
		}
		$head = function_exists( 'mb_substr' ) ? mb_substr( (string) $prose, 0, 600 ) : substr( (string) $prose, 0, 600 );
		$pv   = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[#*_>`\[\]]/', '', $head ) ) );
		$a['notes'] = '';
		$a['pv']    = function_exists( 'mb_substr' ) ? mb_substr( $pv, 0, 240 ) : substr( $pv, 0, 240 );
		$a['tags']  = array_values( $tags );
		$a['slim']  = 1;
		return $a;
	}

	private static function row( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/** One action from the Notes screen: save, pin, archive, delete or songs. Returns the reply as an array. */
	public static function ajax_op( array $in ) {
		global $wpdb;
		$op = (string) ( $in['op'] ?? '' );
		$id = absint( $in['entry_id'] ?? 0 );
		if ( 'save' === $op ) {
			$before = $id ? self::row( $id ) : null;
			list( $nid, $err ) = self::persist( $in );
			if ( '' !== $err ) {
				return array( 'ok' => false, 'error' => $err );
			}
			$nrow = self::row( $nid );
			if ( ! $before ) {
				Songpress_Audit::log( 'notes', 'Added a note', $nrow->title, array( 'entry_id' => $nid, 'added' => self::len( $nrow->notes ) ) );
			} else {
				$ch = self::changes( $before, $nrow );
				if ( $ch ) {
					Songpress_Audit::log_change( 'notes', array( 'Edited a note', 'Added a note' ), (string) $nrow->title, 'entry_id', $nid, $ch );
				}
			}
			return array( 'ok' => true, 'note' => self::shape( $nrow ) );
		}
		if ( 'flag' === $op && $id ) {
			$what = 'archived' === ( $in['flag'] ?? '' ) ? 'archived' : 'pinned';
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . " SET {$what} = 1 - {$what} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB -- one of two literals.
			Songpress_Audit::log( 'notes', ( 'archived' === $what ? 'Archived or restored' : 'Pinned or unpinned' ) . ' a note', (string) ( self::row( $id )->title ?? '' ), array( 'entry_id' => $id ) );
			return array( 'ok' => true, 'note' => self::shape( self::row( $id ) ) );
		}
		if ( 'get' === $op && $id ) {
			$r = self::row( $id );
			return $r ? array( 'ok' => true, 'note' => self::shape( $r ) ) : array( 'ok' => false, 'error' => 'That note is gone.' );
		}
		if ( 'getmany' === $op ) {
			$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) ( $in['ids'] ?? '' ) ) ) ) ) ), 0, 100 );
			$out = array();
			foreach ( $ids as $gid ) {
				$r = self::row( $gid );
				if ( $r ) {
					$out[] = self::shape( $r );
				}
			}
			return array( 'ok' => true, 'notes' => $out );
		}
		if ( 'find' === $op ) {
			$q = trim( (string) ( $in['q'] ?? '' ) );
			if ( strlen( $q ) < 2 ) {
				return array( 'ok' => true, 'ids' => array() );
			}
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE notes LIKE %s OR title LIKE %s LIMIT 800', $like, $like ) ); // phpcs:ignore WordPress.DB
			return array( 'ok' => true, 'ids' => array_map( 'intval', (array) $ids ) );
		}
		if ( 'delete_many' === $op ) {
			$ids = array_filter( array_map( 'absint', explode( ',', (string) ( $in['ids'] ?? '' ) ) ) );
			$ids = array_slice( array_values( array_unique( $ids ) ), 0, 500 );
			foreach ( $ids as $gid ) {
				$wpdb->delete( self::t(), array( 'id' => $gid ) );
				$wpdb->delete( Songpress_Install::table( 'note_versions' ), array( 'entry_id' => $gid ) );
			}
			if ( $ids ) {
				Songpress_Audit::log( 'notes', 'Deleted notes', (string) count( $ids ), array( 'entry_ids' => implode( ',', $ids ) ) );
			}
			return array( 'ok' => true, 'deleted' => $ids );
		}
		if ( 'daily_build' === $op ) {
			return array( 'ok' => true ) + self::build_logs();
		}
		if ( 'junk_scan' === $op || 'junk_clean' === $op ) {
			$after = absint( $in['after'] ?? 0 );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id > %d ORDER BY id LIMIT 60', $after ) ); // phpcs:ignore WordPress.DB
			$notes = 0;
			$lines = 0;
			$last  = $after;
			$names = array();
			foreach ( (array) $rows as $r ) {
				$last = (int) $r->id;
				list( $clean, $n ) = self::clean_text( $r->notes );
				if ( ! $n ) {
					continue;
				}
				$notes++;
				$lines += $n;
				if ( count( $names ) < 4 ) {
					$names[] = mb_substr( trim( (string) $r->title ) ?: (string) $r->log_date, 0, 40 );
				}
				if ( 'junk_clean' === $op ) {
					$vt = Songpress_Install::table( 'note_versions' ); // one copy of the original stays under Earlier versions
					$wpdb->insert( $vt, array( 'entry_id' => (int) $r->id, 'title' => (string) $r->title, 'notes' => (string) $r->notes, 'user_id' => get_current_user_id(), 'saved_at' => current_time( 'mysql' ) ) );
					$wpdb->update( self::t(), array( 'notes' => $clean ), array( 'id' => (int) $r->id ) );
				}
			}
			if ( 'junk_clean' === $op && $notes ) {
				Songpress_Audit::log( 'notes', 'Removed unreadable lines from notes', $notes . ' notes', array( 'lines' => $lines, 'upto' => $last ) );
			}
			return array( 'ok' => true, 'notes' => $notes, 'lines' => $lines, 'seen' => count( (array) $rows ), 'names' => $names, 'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t() ), 'next' => count( (array) $rows ) < 60 ? 0 : $last ); // phpcs:ignore WordPress.DB
		}
		if ( 'delete' === $op && $id ) {
			$gone = self::row( $id );
			$wpdb->delete( self::t(), array( 'id' => $id ) );
			$wpdb->delete( Songpress_Install::table( 'note_versions' ), array( 'entry_id' => $id ) );
			Songpress_Audit::log( 'notes', 'Deleted a note', $gone ? (string) $gone->title : '', array( 'entry_id' => $id ) );
			return array( 'ok' => true, 'deleted' => $id );
		}
		if ( 'versions' === $op && $id ) {
			$vt  = Songpress_Install::table( 'note_versions' );
			$out = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title, notes, saved_at FROM {$vt} WHERE entry_id = %d ORDER BY id DESC", $id ) ) as $v ) { // phpcs:ignore WordPress.DB
				$out[] = array( 'id' => (int) $v->id, 'at' => str_replace( ' ', 'T', substr( (string) $v->saved_at, 0, 16 ) ), 'title' => (string) $v->title, 'notes' => (string) $v->notes );
			}
			return array( 'ok' => true, 'versions' => $out );
		}
		if ( 'media' === $op ) {
			// Every word you type must be in the title or file name, so the list narrows as you type.
			$terms = array_filter( preg_split( '/[\s_\-]+/', sanitize_text_field( (string) ( $in['q'] ?? '' ) ) ) );
			$where = '';
			$args  = array();
			foreach ( array_slice( $terms, 0, 8 ) as $tm ) {
				$like    = '%' . $wpdb->esc_like( $tm ) . '%';
				$where  .= ' AND ( post_title LIKE %s OR post_name LIKE %s OR guid LIKE %s OR post_excerpt LIKE %s )';
				$args[]  = $like;
				$args[]  = $like;
				$args[]  = $like;
				$args[]  = $like;
			}
			$mime = 'img' === ( $in['kind'] ?? '' ) ? "( post_mime_type LIKE 'image/%' OR post_mime_type = 'application/pdf' )" : "post_mime_type LIKE 'audio/%'";
			$sql  = "SELECT ID, post_title, post_mime_type FROM {$wpdb->posts} WHERE post_type = 'attachment' AND {$mime}{$where} ORDER BY post_date DESC LIMIT 18";
			$rows = $wpdb->get_results( $args ? $wpdb->prepare( str_replace( '/%\'', '/%%\'', $sql ), $args ) : $sql ); // phpcs:ignore WordPress.DB
			$out  = array();
			foreach ( (array) $rows as $p ) {
				$pdf   = 'application/pdf' === $p->post_mime_type;
				$out[] = array( 'title' => (string) $p->post_title, 'url' => (string) wp_get_attachment_url( (int) $p->ID ), 'type' => $pdf ? 'pdf' : ( 0 === strpos( (string) $p->post_mime_type, 'image/' ) ? 'img' : 'aud' ), 'thumb' => $pdf ? '' : (string) wp_get_attachment_image_url( (int) $p->ID, 'thumbnail' ) );
			}
			return array( 'ok' => true, 'items' => $out );
		}
		if ( 'songs' === $op ) {
			$out = array();
			foreach ( self::mentioned( (string) ( $in['text'] ?? '' ) ) as $m ) {
				$out[] = array( 'serial' => (string) $m->serial, 'title' => (string) $m->title, 'url' => Songpress_Editor::edit_url( (int) $m->id ) );
			}
			return array( 'ok' => true, 'songs' => $out );
		}
		return array( 'ok' => false, 'error' => 'Unknown action.' );
	}

	public static function handle_ajax() {
		check_admin_referer( 'songpress_journal_ajax' );
		if ( ! Songpress_Caps::can( 'journal' ) ) {
			wp_send_json( array( 'ok' => false, 'error' => 'Not allowed.' ), 403 );
		}
		wp_send_json( self::ajax_op( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- cleaned in persist().
	}

	public static function handle_flag() {
		self::guard( 'songpress_journal_flag' );
		global $wpdb;
		$id   = absint( $_POST['entry_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by guard().
		$what = 'archived' === ( $_POST['flag'] ?? '' ) ? 'archived' : 'pinned'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . " SET {$what} = 1 - {$what} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB -- $what is one of two literals.
		}
		self::go();
	}

	/* ---------- screen ---------- */

	private static function form_open( $action, $class = '' ) {
		return '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="sp_return" value="' . esc_attr( Songpress_Editor::list_url() ) . '">';
	}

	private static function fields( $e = null ) {
		$o  = '<div class="spe-grid"><label class="spe-field"><span>' . esc_html__( 'Created', 'songpress' ) . '</span><input type="date" name="created_at" value="' . esc_attr( $e && $e->created_at ? substr( $e->created_at, 0, 10 ) : substr( current_time( 'mysql' ), 0, 10 ) ) . '"></label><label class="spe-field"><span>' . esc_html__( 'Date', 'songpress' ) . '</span><input type="date" name="log_date" value="' . esc_attr( $e ? $e->log_date : gmdate( 'Y-m-d' ) ) . '"></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Kind', 'songpress' ) . '</span><select name="kind">';
		foreach ( self::KINDS as $k => $label ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $e ? $e->kind : 'day', $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$o .= '</select></label><label class="spe-field"><span>' . esc_html__( 'Title (start with a serial to link a song)', 'songpress' ) . '</span><input name="title" value="' . esc_attr( $e ? $e->title : '' ) . '"></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Place', 'songpress' ) . '</span><input name="place" value="' . esc_attr( $e ? $e->place : '' ) . '"></label></div>';
		$o .= '<div class="spe-grid"><label class="spe-field"><span>' . esc_html__( 'Key', 'songpress' ) . '</span><input name="song_key" size="6" value="' . esc_attr( $e ? $e->song_key : '' ) . '"></label><label class="spe-field"><span>' . esc_html__( 'Tempo', 'songpress' ) . '</span><input name="tempo" size="6" value="' . esc_attr( $e ? $e->tempo : '' ) . '"></label><label class="spe-field"><span>' . esc_html__( 'Authors', 'songpress' ) . '</span><input name="authors" value="' . esc_attr( $e ? $e->authors : '' ) . '"></label></div>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Notes (write ^0378 to link a song)', 'songpress' ) . '</span><textarea name="notes" rows="' . ( $e ? 8 : 4 ) . '">' . esc_textarea( $e ? $e->notes : '' ) . '</textarea></label>';
		return $o;
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'journal' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$base = Songpress_Editor::list_url();
		$view = isset( $_GET['jview'] ) && in_array( $_GET['jview'], array( 'days', 'map' ), true ) ? sanitize_key( wp_unslash( $_GET['jview'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'list' !== $view ) {
			$o  = '<div class="songpress sp-app sp-editor sp-journal"><div class="spe-top"><h2>' . esc_html( 'days' === $view ? __( 'Days', 'songpress' ) : __( 'Map', 'songpress' ) ) . '</h2></div>';
			$o .= '<p class="spj-tabs"><a class="spe-btn" href="' . esc_url( add_query_arg( 'sp_page', 'notes', $base ) ) . '">&larr; ' . esc_html__( 'Notes', 'songpress' ) . '</a> ';
			foreach ( array( 'days' => __( 'Days', 'songpress' ), 'map' => __( 'Map', 'songpress' ) ) as $vk => $vl ) {
				$o .= '<a class="spe-btn' . ( $view === $vk ? ' on' : '' ) . '" href="' . esc_url( add_query_arg( array( 'sp_page' => 'notes', 'jview' => $vk ), $base ) ) . '">' . esc_html( $vl ) . '</a> ';
			}
			return $o . '</p>' . ( 'days' === $view ? self::days_html() : self::map_html() ) . '</div>';
		}
		global $wpdb;
		try { // the daily logs: everything once, then the last two days each time the screen opens
			if ( '1' !== get_option( 'songpress_daily_built2' ) ) {
				update_option( 'songpress_daily_built2', '1' );
				self::build_logs();
			} else {
				self::build_logs( gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -1 day UTC' ) ), current_time( 'Y-m-d' ) );
			}
		} catch ( \Throwable $e ) {
			Songpress_Audit::log( 'notes', 'Daily log failed', mb_substr( $e->getMessage(), 0, 200 ) );
		}
		// Read the notes in small slices and encode each at once, so thousands of notes never sit in memory three times over.
		$fl    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
		$parts = array();
		for ( $off = 0; $off < 3000; $off += 250 ) {
			$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t() . ' ORDER BY pinned DESC, log_date DESC, id DESC LIMIT 250 OFFSET ' . (int) $off ); // phpcs:ignore WordPress.DB
			if ( empty( $rows ) ) {
				break;
			}
			foreach ( $rows as $e ) {
				$parts[] = wp_json_encode( self::shape_slim( $e ), $fl );
			}
			$n = count( $rows );
			unset( $rows );
			if ( $n < 250 ) {
				break;
			}
		}
		$data = array(
			'today' => gmdate( 'Y-m-d' ),
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'songpress_journal_ajax' ),
			'aj'    => admin_url( 'admin-ajax.php' ),
			'upnon' => wp_create_nonce( 'songpress_upload' ),
			'canup' => Songpress_Caps::can( 'upload' ),
			'kinds' => self::KINDS,
			'urls'  => array(
				'import' => add_query_arg( array( 'sp_page' => 'uploads', 'type' => 'notes_files' ), $base ),
				'days'   => add_query_arg( array( 'sp_page' => 'notes', 'jview' => 'days' ), $base ),
				'map'    => add_query_arg( array( 'sp_page' => 'notes', 'jview' => 'map' ), $base ),
				'md'     => wp_nonce_url( admin_url( 'admin-post.php?action=songpress_download&table=notes_md' ), 'songpress_download' ),
				'bear'   => wp_nonce_url( admin_url( 'admin-post.php?action=songpress_download&table=notes_bear' ), 'songpress_download' ),
				'tb'     => wp_nonce_url( admin_url( 'admin-post.php?action=songpress_download&table=notes_textbundle' ), 'songpress_download' ),
				'tool'   => class_exists( 'Songpress_ChordTool' ) ? Songpress_ChordTool::url() : '',
			),
		);
		$json = '{"notes":[' . implode( ',', $parts ) . '],' . substr( wp_json_encode( $data, $fl ), 1 );
		unset( $parts );
		$tally = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t() ); // phpcs:ignore WordPress.DB
		$o    = '<div class="songpress sp-app spn-wrap"><div class="spe-top spn-heading"><h2>' . esc_html__( 'Notes', 'songpress' ) . '</h2><span class="sp-total" id="spn-tally">' . esc_html( sprintf( /* translators: %s: number of notes in the library */ _n( '%s note in the library', '%s notes in the library', $tally, 'songpress' ), number_format_i18n( $tally ) ) ) . '</span></div><div class="spn" id="spn">';
		$o   .= '<div class="spn-tags" id="spn-tags"></div>';
		$o   .= '<div class="spn-side"><div class="spn-top">';
		foreach ( array( 'new' => array( '+', __( 'New note', 'songpress' ) ), 'imp' => array( '↓', __( 'Import notes (.bear, .md, .txt)', 'songpress' ) ), 'exp' => array( '↑', __( 'Export the open or selected notes as .md', 'songpress' ) ), 'sel' => array( '☑', __( 'Select several', 'songpress' ) ), 'sort' => array( '↕', __( 'Sort newest / oldest', 'songpress' ) ), 'foc' => array( '⛶', __( 'Focus: hide everything but the note', 'songpress' ) ), 'lay' => array( '▤', __( 'Show or hide the tag column', 'songpress' ) ) ) as $k => $b ) {
			$o .= '<button type="button" class="spn-btn" data-act="' . esc_attr( $k ) . '" title="' . esc_attr( $b[1] ) . '" aria-label="' . esc_attr( $b[1] ) . '">' . esc_html( $b[0] ) . '</button>';
		}		$o .= '<div class="spn-pop" id="spn-pop" hidden><button type="button" data-go="sel">' . esc_html__( 'Open or selected notes (.md)', 'songpress' ) . '</button><button type="button" data-go="md">' . esc_html__( 'All as .md', 'songpress' ) . '</button><button type="button" data-go="bear">' . esc_html__( 'All as .bear', 'songpress' ) . '</button><button type="button" data-go="tb">' . esc_html__( 'All for Bear (.textbundle)', 'songpress' ) . '</button><i></i><button type="button" data-go="days">' . esc_html__( 'Days', 'songpress' ) . '</button><button type="button" data-go="map">' . esc_html__( 'Map', 'songpress' ) . '</button>' . ( class_exists( 'Songpress_ChordTool' ) ? '<button type="button" data-go="tool">' . esc_html__( 'ChordPro tool', 'songpress' ) . '</button>' : '' ) . '</div>';

		$o .= '<div class="spn-cal" id="spn-cal"></div>';
		$o .= '<input class="spn-search" id="spn-search" type="search" placeholder="' . esc_attr__( 'Search', 'songpress' ) . '"></div><div class="spn-list" id="spn-list"></div></div>';
		$o .= '<div class="spn-main"><button type="button" class="spn-tgl spn-tgl-list" data-act="list" title="' . esc_attr__( 'Show or hide the list', 'songpress' ) . '">◧</button><button type="button" class="spn-tgl spn-tgl-info" data-act="info" title="' . esc_attr__( 'Show or hide the details', 'songpress' ) . '">◨</button>';
		$o .= '<div class="spn-editor" id="spn-editor"><input class="spn-title" id="spn-title" placeholder="' . esc_attr__( 'Title', 'songpress' ) . '"><div class="spn-card"><div class="spn-auds" id="spn-auds"></div><textarea class="spn-body" id="spn-body" placeholder="' . esc_attr__( 'Write here. ^0378 links a song, #tag adds a tag.', 'songpress' ) . '"></textarea><div class="spn-prev" id="spn-prev" hidden></div><div class="spn-audbox" id="spn-audbox" hidden><button type="button" class="spn-audx" id="spn-audx" aria-label="' . esc_attr__( 'Close', 'songpress' ) . '">×</button><div class="spn-drop" id="spn-drop" tabindex="0" role="button">' . esc_html__( 'Drop audio here to add it to WordPress media, or click to search or upload', 'songpress' ) . '</div><div class="spn-audpick" id="spn-audpick" hidden><input type="search" id="spn-audq" placeholder="' . esc_attr__( 'Search WordPress media', 'songpress' ) . '"><div id="spn-audres" class="spn-audres"></div><button type="button" id="spn-audup" class="spn-audupb">' . esc_html__( 'Upload from this computer…', 'songpress' ) . '</button></div></div>';
		$o .= '<div class="spn-bar" id="spn-bar">';
		foreach ( array( array( 'b', 'B', 'Bold' ), array( 'i', 'I', 'Italic' ), array( 'h', 'H', 'Heading' ), array( 'ul', '•', 'List' ), array( 'a', '🔗', 'Link' ), array( 'cp', '♫', 'ChordPro block' ), array( 'img', '▣', 'Image' ), array( 'aud', '♪', 'Audio' ), array( 'eye', '👁', 'Preview' ), '-', array( 'pin', '📌', 'Pin' ), array( 'arch', '🗄', 'Archive' ), array( 'del', '🗑', 'Delete' ) ) as $b ) {
			$o .= is_array( $b ) ? '<button type="button" data-t="' . esc_attr( $b[0] ) . '" title="' . esc_attr( $b[2] ) . '" aria-label="' . esc_attr( $b[2] ) . '">' . esc_html( $b[1] ) . '</button>' : '<i class="spn-sep"></i>';
		}
		$o .= '</div><span class="spn-status" id="spn-status"></span></div></div>';
		$o .= '<aside class="spn-info" id="spn-info">';
		foreach ( array(
			array( 'date', __( 'Date', 'songpress' ), 'date' ),
			array( 'created', __( 'Created', 'songpress' ), 'date' ),
			array( 'place', __( 'Location', 'songpress' ), 'text' ),
			array( 'authors', __( 'Authors', 'songpress' ), 'text' ),
		) as $f ) {
			$o .= '<label><span>' . esc_html( $f[1] ) . '</span><input type="' . esc_attr( $f[2] ) . '" id="spn-f-' . esc_attr( $f[0] ) . '"' . ( 'authors' === $f[0] ? ' list="spn-authors"' : '' ) . '></label>';
		}
		$o .= '<div class="spn-two"><label><span>' . esc_html__( 'Key', 'songpress' ) . '</span><input id="spn-f-key"></label><label><span>' . esc_html__( 'Tempo', 'songpress' ) . '</span><input id="spn-f-tempo"></label></div>';
		$o .= '<label><span>' . esc_html__( 'Kind', 'songpress' ) . '</span><select id="spn-f-kind"></select></label>';
		$o .= '<div class="spn-songs"><span>' . esc_html__( 'Songs mentioned', 'songpress' ) . '</span><div id="spn-songs"></div></div>';
		$o .= '<div class="spn-chips" id="spn-chips"></div><datalist id="spn-authors"></datalist>';
		$o .= '<div class="spn-hist"><span>' . esc_html__( 'Earlier versions', 'songpress' ) . ' <a href="#" id="spn-hist-show">' . esc_html__( 'show', 'songpress' ) . '</a></span><div id="spn-hist" hidden></div></div>';
		$o .= '<label><span>' . esc_html( "#'s" ) . '</span><input id="spn-f-tag" placeholder="' . esc_attr__( '# then a tag, Enter to add', 'songpress' ) . '"></label>';
		$o .= '<div class="spn-pos spn-pos-end"><span>' . esc_html__( 'Position', 'songpress' ) . ' <a href="#" id="spn-pos-here">' . esc_html__( 'here', 'songpress' ) . '</a> <a href="#" id="spn-pos-clear">' . esc_html__( 'clear', 'songpress' ) . '</a></span><small id="spn-pos-txt"></small><div id="spn-map"></div></div>';
		$o .= '</aside></div>';
		$o .= '<script type="application/json" id="spn-data">' . $json . '</script>' . self::script() . '</div></div>';
		return $o;
	}

	private static function script() {
		return '<script src="' . esc_url( SONGPRESS_URL . 'assets/notes.js?v=' . SONGPRESS_VERSION ) . '"></script>' . Songpress_Editor::date_js();
	}

	/** Each day: what was written, worked on and released, with links to the songs, newest first. */
	public static function days_html() {
		global $wpdb;
		$at   = Songpress_Install::table( 'activity' );
		$days = $wpdb->get_col( "SELECT DISTINCT day FROM {$at} ORDER BY day DESC LIMIT 90" ); // phpcs:ignore WordPress.DB
		if ( ! $days ) {
			return '<p class="spe-help">' . esc_html__( 'No days yet. Load the old catalog file on Upload / Download to bring the history across.', 'songpress' ) . '</p>';
		}
		$ph   = implode( ',', array_fill( 0, count( $days ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$at} WHERE day IN ({$ph}) ORDER BY day DESC, id", $days ) ); // phpcs:ignore WordPress.DB
		$by   = array();
		foreach ( $rows as $r ) {
			$by[ $r->day ][ $r->kind ][] = $r;
		}
		$lab = array( 'wrote' => __( 'Wrote', 'songpress' ), 'worked' => __( 'Worked on', 'songpress' ), 'released' => __( 'Released', 'songpress' ) );
		$o   = '<div class="spj-days">';
		foreach ( $days as $d ) {
			$o .= '<div class="spj-day"><h4>' . esc_html( $d ) . ' <small>' . esc_html( gmdate( 'l', strtotime( $d . ' 12:00:00 UTC' ) ) ) . '</small></h4>';
			foreach ( $lab as $k => $l ) {
				if ( empty( $by[ $d ][ $k ] ) ) {
					continue;
				}
				$items = array();
				foreach ( $by[ $d ][ $k ] as $r ) {
					$txt     = ( '' !== $r->serial ? $r->serial . ' ' : '' ) . $r->title;
					$items[] = (int) $r->song_id ? '<a href="' . esc_url( Songpress_Editor::edit_url( (int) $r->song_id ) ) . '">' . esc_html( $txt ) . '</a>' : esc_html( $txt );
				}
				$o .= '<p><b>' . esc_html( $l ) . ':</b> ' . implode( ', ', $items ) . '</p>';
			}
			$o .= '</div>';
		}
		return $o . '</div>';
	}

	/** Notes that have a position, on a map. Leaflet and OpenStreetMap tiles load from their own sites. */
	public static function map_html() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, log_date, title, place, latitude, longitude FROM ' . self::t() . " WHERE latitude <> '' AND longitude <> '' AND archived = 0 ORDER BY log_date DESC LIMIT 500" ); // phpcs:ignore WordPress.DB
		$pts  = array();
		foreach ( $rows as $r ) {
			$la = (float) $r->latitude;
			$lo = (float) $r->longitude;
			if ( abs( $la ) <= 90 && abs( $lo ) <= 180 && ( 0.0 !== $la || 0.0 !== $lo ) ) {
				$pts[] = array( $la, $lo, $r->log_date . ' ' . ( '' !== $r->title ? $r->title : $r->place ) );
			}
		}
		if ( ! $pts ) {
			return '<p class="spe-help">' . esc_html__( 'No notes have a position yet.', 'songpress' ) . '</p>';
		}
		return '<link rel="stylesheet" href="' . esc_url( SONGPRESS_URL . 'assets/vendor/leaflet/leaflet.css' ) . '"><div id="spj-map" style="height:460px;border-radius:10px"></div><script src="' . esc_url( SONGPRESS_URL . 'assets/vendor/leaflet/leaflet.js' ) . '"></script><script>(function(){var P=' . wp_json_encode( $pts, JSON_HEX_TAG | JSON_HEX_AMP ) . ';if(!window.L)return;var m=L.map("spj-map");L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png",{maxZoom:18,attribution:"&copy; OpenStreetMap"}).addTo(m);var b=[];P.forEach(function(p){b.push([p[0],p[1]]);L.marker([p[0],p[1]]).addTo(m).bindPopup(document.createTextNode(p[2]).textContent);});m.fitBounds(b,{padding:[30,30],maxZoom:14});})();</script><p class="spe-help">' . esc_html( sprintf( /* translators: %d: notes */ _n( '%d note with a position.', '%d notes with a position.', count( $pts ), 'songpress' ), count( $pts ) ) ) . '</p>';
	}

	/* ---------- daily logs ---------- */

	/**
	 * One note per day that had something happen: new songs and versions, edits, releases, scheduling, payments and other activity.
	 * The text above the "Your notes" line is rebuilt each time; whatever is written below the line is kept. Days with nothing get no note.
	 * Returns array( days, created, updated ). $from / $to (YYYY-MM-DD) limit the days rebuilt.
	 */
	public static function build_logs( $from = '', $to = '' ) {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$h  = Songpress_Install::table( 'history' );
		$a  = Songpress_Install::table( 'audit' );
		$pt = Songpress_Install::table( 'payments' );
		$st = Songpress_Install::table( 'songs' );
		$j  = self::t();
		$in = function ( $day ) use ( $from, $to ) {
			return ( '' === $from || $day >= $from ) && ( '' === $to || $day <= $to );
		};
		$loc = function ( $gmt ) {
			return function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( (string) $gmt, 'Y-m-d H:i:s' ) : (string) $gmt;
		};
		$lo = '' !== $from ? gmdate( 'Y-m-d H:i:s', strtotime( $from . ' 00:00:00 UTC' ) - 86400 ) : '0000-00-00 00:00:00';
		$hi = '' !== $to ? gmdate( 'Y-m-d H:i:s', strtotime( $to . ' 23:59:59 UTC' ) + 86400 ) : '9999-12-31 23:59:59';
		$songs = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, family_id, version_no, serial, title, release_title, created_at, writing_date, release_date, production_date, scheduled_at FROM {$st}" ) as $r ) { // phpcs:ignore WordPress.DB
			$songs[ (int) $r->id ] = $r;
		}
		$label = function ( $sid ) use ( &$songs ) {
			if ( ! isset( $songs[ $sid ] ) ) {
				return __( '(a song that was removed)', 'songpress' );
			}
			return trim( $songs[ $sid ]->serial . ' ' . ( '' !== trim( (string) $songs[ $sid ]->title ) ? $songs[ $sid ]->title : $songs[ $sid ]->release_title ) );
		};
		$ev      = array();
		$edits   = array();
		$created = array();
		$add     = function ( $day, $sec, $line ) use ( &$ev, $in ) {
			if ( $in( $day ) ) {
				$ev[ $day ][ $sec ][ $line ] = true;
			}
		};
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, song_id, action, detail, created_at FROM {$h} WHERE created_at >= %s AND created_at <= %s ORDER BY id", $lo, $hi ) ) as $r ) { // phpcs:ignore WordPress.DB
			$when = $loc( $r->created_at );
			$day  = substr( $when, 0, 10 );
			$sid  = (int) $r->song_id;
			$d    = '' !== (string) $r->detail ? json_decode( $r->detail, true ) : array();
			$d    = is_array( $d ) ? $d : array();
			$name = $label( $sid );
			switch ( $r->action ) {
				case 'created':
					$created[ $sid ] = true;
					$add( $day, 'New songs', $name );
					break;
				case 'version':
					$created[ $sid ] = true;
					$add( $day, 'New versions', $name );
					break;
				case 'edited':
					foreach ( array_keys( $d ) as $f ) {
						$edits[ $day ][ $sid ][ ucfirst( str_replace( '_', ' ', (string) $f ) ) ] = true;
					}
					break;
				case 'released':
					$add( $day, 'Released', $name . ( ! empty( $d['date'] ) ? ' (' . $d['date'] . ')' : '' ) );
					break;
				case 'scheduled':
					$add( $day, 'Scheduled', $name . ( ! empty( $d['at'] ) ? ' — scheduled ' . $d['at'] : '' ) . ( ! empty( $d['date'] ) ? ', release date ' . $d['date'] : '' ) );
					break;
				default:
					$add( $day, 'Other song changes', $name . ' — ' . Songpress_History::describe( $r ) );
			}
		}
		foreach ( $edits as $day => $by ) {
			foreach ( $by as $sid => $fields ) {
				$add( $day, 'Edited songs', $label( $sid ) . ' — ' . implode( ', ', array_keys( $fields ) ) );
			}
		}
		foreach ( $songs as $sid => $r ) { // songs that came in without a history line
			if ( empty( $created[ $sid ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $r->created_at ) ) {
				$add( substr( $r->created_at, 0, 10 ), 'New songs', $label( $sid ) );
			}
		}
		$today = function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$isday = function ( $d ) {
			return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d );
		};
		$root = array();
		foreach ( $songs as $sid => $r ) {
			if ( 0 === (int) $r->version_no ) {
				$root[ (int) $r->family_id ] = $sid;
			}
			if ( $isday( $r->writing_date ) ) {
				$add( $r->writing_date, 'Wrote', $label( $sid ) );
			}
			if ( $isday( $r->production_date ) ) {
				$add( $r->production_date, 'Produced', $label( $sid ) );
			}
			if ( $isday( $r->release_date ) ) {
				$add( $r->release_date, $r->release_date <= $today ? 'Released' : 'Release dates (upcoming)', $label( $sid ) );
			}
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $r->scheduled_at ) ) {
				$add( substr( $r->scheduled_at, 0, 10 ), 'Scheduled', $label( $sid ) . ' — scheduled ' . $r->scheduled_at . ( $isday( $r->release_date ) ? ', release date ' . $r->release_date : '' ) );
			}
		}
		$labels = array( 'wrote' => 'Wrote', 'worked' => 'Worked on', 'released' => 'Released' );
		foreach ( (array) $wpdb->get_results( 'SELECT day, kind, song_id, serial, title FROM ' . Songpress_Install::table( 'activity' ) ) as $r ) { // phpcs:ignore WordPress.DB
			$add( substr( (string) $r->day, 0, 10 ), $labels[ $r->kind ] ?? 'Worked on', (int) $r->song_id && isset( $songs[ (int) $r->song_id ] ) ? $label( (int) $r->song_id ) : trim( $r->serial . ' ' . $r->title ) );
		}
		foreach ( (array) $wpdb->get_results( 'SELECT spent_on, payee, category, amount FROM ' . Songpress_Install::table( 'expenses' ) ) as $r ) { // phpcs:ignore WordPress.DB
			$add( substr( (string) $r->spent_on, 0, 10 ), 'Expenses', trim( $r->payee . ' — $' . number_format( (float) $r->amount, 2 ) . ( '' !== $r->category ? ' (' . $r->category . ')' : '' ) ) );
		}
		foreach ( (array) $wpdb->get_results( 'SELECT family_id, society, started_on, reference FROM ' . Songpress_Install::table( 'registrations' ) . ' WHERE started_on IS NOT NULL' ) as $r ) { // phpcs:ignore WordPress.DB
			$add( substr( (string) $r->started_on, 0, 10 ), 'Registrations', strtoupper( $r->society ) . ' — ' . ( isset( $root[ (int) $r->family_id ] ) ? $label( $root[ (int) $r->family_id ] ) : 'work ' . (int) $r->family_id ) . ( '' !== $r->reference ? ' (' . $r->reference . ')' : '' ) );
		}
		foreach ( (array) $wpdb->get_results( "SELECT pay_year, pay_quarter, kind, party, amount, paid_on FROM {$pt} WHERE paid = 1 AND paid_on IS NOT NULL" ) as $r ) { // phpcs:ignore WordPress.DB
			$add( substr( (string) $r->paid_on, 0, 10 ), 'Payments', $r->party . ' — $' . number_format( (float) $r->amount, 2 ) . ' (Q' . (int) $r->pay_quarter . ' ' . (int) $r->pay_year . ', ' . $r->kind . ')' );
		}
		$cnt = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, area, action, subject, created_at FROM {$a} WHERE area NOT IN ('songs','login','notes') AND created_at >= %s AND created_at <= %s ORDER BY id", $lo, $hi ) ) as $r ) { // phpcs:ignore WordPress.DB
			$day = substr( $loc( $r->created_at ), 0, 10 );
			$u   = ( (int) $r->user_id && function_exists( 'get_userdata' ) ) ? get_userdata( (int) $r->user_id ) : false;
			$k   = $day . "\n" . $r->action . ' — ' . ( '' !== $r->subject ? $r->subject . ' ' : '' ) . '(' . ( $u ? $u->display_name : 'system' ) . ')';
			$cnt[ $k ] = ( $cnt[ $k ] ?? 0 ) + 1;
		}
		foreach ( $cnt as $k => $n ) {
			list( $day, $line ) = explode( "\n", $k, 2 );
			$add( $day, 'Other activity', $line . ( $n > 1 ? ' ×' . $n : '' ) );
		}
		$order = array( 'New songs', 'New versions', 'Wrote', 'Worked on', 'Produced', 'Edited songs', 'Released', 'Scheduled', 'Release dates (upcoming)', 'Registrations', 'Payments', 'Expenses', 'Other song changes', 'Other activity' );
		$have  = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, source_key, title, notes FROM {$j} WHERE source_key LIKE 'daily:%'" ) as $r ) { // phpcs:ignore WordPress.DB
			$have[ $r->source_key ] = $r;
		}
		$out = array( 'days' => 0, 'created' => 0, 'updated' => 0 );
		krsort( $ev );
		foreach ( $ev as $day => $secs ) {
			$title = 'Daily log — ' . gmdate( 'l, F j, Y', strtotime( $day . ' 12:00:00 UTC' ) );
			$body  = '';
			foreach ( $order as $sec ) {
				if ( empty( $secs[ $sec ] ) ) {
					continue;
				}
				$body .= '## ' . $sec . "\n";
				foreach ( array_keys( $secs[ $sec ] ) as $line ) {
					$body .= '- ' . $line . "\n";
				}
				$body .= "\n";
			}
			if ( '' === $body ) {
				continue;
			}
			++$out['days'];
			$key = 'daily:' . $day;
			if ( isset( $have[ $key ] ) ) {
				$old  = (string) $have[ $key ]->notes;
				$pos  = strpos( $old, self::LOG_MARK );
				$tail = false === $pos ? '' : ltrim( substr( $old, $pos + strlen( self::LOG_MARK ) ), "\n" );
				$full = rtrim( $body ) . "\n\n" . self::LOG_MARK . "\n" . $tail;
				if ( $full !== $old ) {
					self::keep_version( (int) $have[ $key ]->id, $title, $full );
					$wpdb->update( $j, array( 'notes' => $full, 'title' => $title ), array( 'id' => (int) $have[ $key ]->id ) );
					++$out['updated'];
				}
				continue;
			}
			$n = array( 'title' => $title, 'date' => $day, 'kind' => 'log', 'pinned' => 0, 'archived' => 0, 'song_key' => '', 'tempo' => '', 'authors' => '', 'place' => '', 'latitude' => '', 'longitude' => '', 'notes' => rtrim( $body ) . "\n\n" . self::LOG_MARK . "\n" );
			if ( self::add_note( $n, $key ) ) {
				++$out['created'];
			}
		}
		return $out;
	}

	/* ---------- note files (.bear, .md, .txt) ---------- */

	/** One note file into a note. Understands front matter (--- title: ... ---), Bear exports ("# Title", authors, "key | tempo | date") and plain text. Pure. */
	public static function parse_note_file( $name, $text ) {
		$base = preg_replace( '/\.(bear|md|txt|markdown)$/i', '', basename( (string) $name ) );
		$text = str_replace( array( "\r\n", "\r" ), "\n", preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text ) );
		$text = preg_replace( '/\[([^\]\n]*)\]\(bear:\/\/[^)\s]*\)/', '$1', $text ); // Bear's links to other notes and people mean nothing here; keep their words
		$n    = array( 'title' => '', 'date' => '', 'kind' => 'note', 'pinned' => 0, 'archived' => 0, 'song_key' => '', 'tempo' => '', 'authors' => '', 'place' => '', 'latitude' => '', 'longitude' => '', 'notes' => '' );
		if ( preg_match( '/^---\n(.*?)\n---\n?(.*)$/s', $text, $m ) ) {
			foreach ( explode( "\n", $m[1] ) as $line ) {
				if ( ! preg_match( '/^([A-Za-z_]+):\s*(.*)$/', $line, $k ) ) {
					continue;
				}
				$v = trim( $k[2] );
				$v = preg_replace( '/^([\'"])(.*)\1$/', '$2', $v );
				switch ( strtolower( $k[1] ) ) {
					case 'title':
						$n['title'] = $v;
						break;
					case 'date':
						$n['date'] = $v;
						break;
					case 'kind':
						$n['kind'] = self::kind( $v );
						break;
					case 'pinned':
						$n['pinned'] = 'true' === strtolower( $v ) ? 1 : 0;
						break;
					case 'archived':
						$n['archived'] = 'true' === strtolower( $v ) ? 1 : 0;
						break;
					case 'key':
						$n['song_key'] = $v;
						break;
					case 'tempo':
						$n['tempo'] = $v;
						break;
					case 'authors':
						$n['authors'] = $v;
						break;
					case 'place':
						$n['place'] = $v;
						break;
					case 'lat':
					case 'latitude':
						$n['latitude'] = $v;
						break;
					case 'lng':
					case 'longitude':
						$n['longitude'] = $v;
						break;
				}
			}
			$n['notes'] = rtrim( $m[2] );
			if ( '' === $n['title'] ) {
				$n['title'] = $base;
			}
			return $n;
		}
		$lines = explode( "\n", $text );
		if ( isset( $lines[0], $lines[2] ) && preg_match( '/^#+\s/', $lines[0] ) && false !== strpos( $lines[2], '|' ) ) {
			// Bear: "# Title", then authors, then "key | tempo | date", then the note
			$n['title'] = trim( preg_replace( '/^#+\s*/', '', $lines[0] ) );
			$i          = 1;
			if ( false === strpos( $lines[1], '|' ) ) {
				$n['authors'] = trim( $lines[1] );
				$i            = 2;
			}
			if ( isset( $lines[ $i ] ) && false !== strpos( $lines[ $i ], '|' ) ) {
				$p = array_map( 'trim', explode( '|', $lines[ $i ] ) );
				$n['song_key'] = ( '?' === ( $p[0] ?? '' ) ) ? '' : ( $p[0] ?? '' );
				$n['tempo']    = preg_match( '/^\?\s*(bpm)?$/i', $p[1] ?? '' ) ? '' : ( $p[1] ?? '' );
				$d             = $p[2] ?? '';
				if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $d, $dm ) ) {
					$n['date'] = $dm[1];
				} elseif ( preg_match( '/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $d, $dm ) ) {
					$n['date'] = sprintf( '%04d-%02d-%02d', $dm[3], $dm[1], $dm[2] );
				}
				++$i;
			}
			$n['notes'] = rtrim( implode( "\n", array_slice( $lines, $i ) ) );
			if ( '' === $n['title'] ) {
				$n['title'] = $base;
			}
			return $n;
		}
		$n['title'] = $base;
		$n['notes'] = rtrim( $text );
		if ( isset( $lines[0] ) && preg_match( '/^#\s+(.+)$/', $lines[0], $h ) ) {
			$n['title'] = trim( $h[1] );
			$n['notes'] = rtrim( ltrim( implode( "\n", array_slice( $lines, 1 ) ), "\n" ) );
		}
		return $n;
	}

	/** A note as a Markdown file (front matter, then the text). Pure. */
	public static function note_to_md( $e ) {
		$fm = array( 'title' => $e->title, 'date' => $e->log_date, 'kind' => $e->kind, 'pinned' => (int) $e->pinned ? 'true' : 'false', 'archived' => (int) $e->archived ? 'true' : 'false', 'key' => $e->song_key, 'tempo' => $e->tempo, 'authors' => $e->authors, 'place' => $e->place, 'latitude' => $e->latitude, 'longitude' => $e->longitude );
		$o  = "---\n";
		foreach ( $fm as $k => $v ) {
			if ( '' !== (string) $v ) {
				$o .= $k . ': ' . str_replace( "\n", ' ', (string) $v ) . "\n";
			}
		}
		return $o . "---\n" . (string) $e->notes . "\n";
	}

	/** A note in the Bear layout: "# Title", authors, "key | tempo | date", then the note. Always has the authors line so it reads back. Pure. */
	public static function note_to_bear( $e ) {
		return '# ' . str_replace( "\n", ' ', (string) $e->title ) . "\n" . str_replace( "\n", ' ', (string) $e->authors ) . "\n" . $e->song_key . ' | ' . $e->tempo . ' | ' . $e->log_date . "\n\n" . (string) $e->notes . "\n";
	}

	/** A note as a TextBundle (the folder format Bear imports): info.json and text.md. Untitled notes are named after their date. Pure. */
	public static function note_to_textbundle( $e ) {
		$c = clone $e;
		if ( '' === trim( (string) $c->title ) ) {
			$c->title = ucfirst( (string) $c->kind ) . ' ' . $c->log_date;
		}
		return array(
			'info' => wp_json_encode( array( 'version' => 2, 'type' => 'net.daringfireball.markdown', 'transient' => true, 'creatorIdentifier' => 'com.songpress' ) ),
			'text' => self::note_to_bear( $c ),
		);
	}

	/** Add one parsed note. A note with the same source key is not added twice. Returns true when it was added. */
	public static function add_note( array $n, $source_key = '' ) {
		global $wpdb;
		$j = self::t();
		if ( '' !== $source_key && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$j} WHERE source_key = %s", $source_key ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		$byser = array();
		foreach ( self::serials_in( $n['title'] . "\n" . $n['notes'] ) as $sr ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $sr ) ); // phpcs:ignore WordPress.DB
			if ( $id ) {
				$byser[ $sr ] = $id;
			}
		}
		$wpdb->insert( $j, array(
			'log_date' => preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $n['date'] ) ? substr( $n['date'], 0, 10 ) : gmdate( 'Y-m-d' ),
			'kind' => self::kind( (string) $n['kind'] ), 'title' => mb_substr( (string) $n['title'], 0, 255 ), 'notes' => (string) $n['notes'],
			'place' => mb_substr( (string) $n['place'], 0, 191 ), 'song_id' => self::sole_song( $n['title'] . "\n" . $n['notes'], $byser ),
			'pinned' => (int) $n['pinned'], 'archived' => (int) $n['archived'], 'song_key' => mb_substr( (string) $n['song_key'], 0, 16 ), 'tempo' => mb_substr( (string) $n['tempo'], 0, 16 ),
			'authors' => mb_substr( (string) $n['authors'], 0, 255 ), 'latitude' => mb_substr( (string) $n['latitude'], 0, 24 ), 'longitude' => mb_substr( (string) $n['longitude'], 0, 24 ),
			'source_key' => '' === $source_key ? null : $source_key, 'user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ),
		) );
		return true;
	}
}

