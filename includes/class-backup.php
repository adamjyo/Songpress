<?php
defined( 'ABSPATH' ) || exit;

/**
 * Backups and rollback. A snapshot is every SongPress table saved to one compressed file in a folder the web server will not
 * serve. One is taken automatically before the risky things (loading the old catalog, statements, tidying logins, deleting),
 * at most every ten minutes, and you can take one by hand. Restoring one first takes a snapshot of how things are now.
 * The activity log and song history are never rewound: they are the record of what happened, including the restore.
 * Copies kept off this server are class-backup-copies.php.
 */
class Songpress_Backup {

	const KEEP       = 12; // the newest backups of any kind
	const KEEP_OTHER = 5;  // and the newest that were not taken before a delete, so a run of deletes cannot push them out
	const KEEP_DAYS  = 7;  // and the last backup of each of the past seven days
	const SKIP     = array( 'audit', 'history', 'session_here', 'statement_lines' ); // statement lines are kept whole, with their files, and never changed by a fix
	const RISKY    = array( 'songpress_statement', 'songpress_notes_import', 'songpress_person_tidy', 'songpress_person_rename', 'songpress_money_pay_csv', 'songpress_session_delete', 'songpress_delete', 'songpress_agreement_delete', 'songpress_art_delete', 'songpress_make_accounts', 'songpress_link_writers', 'songpress_start_fresh' );
	const THROTTLE = 600;

	public static function init() {
		add_action( 'check_admin_referer', array( __CLASS__, 'before_risky' ), 5, 2 );
		add_action( 'admin_post_songpress_backup_make', array( __CLASS__, 'handle_make' ) );
		add_action( 'admin_post_songpress_backup_restore', array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_songpress_backup_work', array( __CLASS__, 'handle_work' ) );
		add_action( 'admin_post_songpress_backup_download', array( __CLASS__, 'handle_download' ) );
	}

	/** Pure: does this admin-post action change a lot at once? */
	public static function is_risky( $action ) {
		$action = (string) $action;
		return in_array( $action, self::RISKY, true ) || 0 === strpos( $action, 'songpress_money_' );
	}

	public static function before_risky( $action, $result ) {
		$act = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only decides whether to take a backup.
		if ( ! $result || ! self::is_risky( $act ) || ! is_user_logged_in() ) {
			return;
		}
		$last = (int) get_option( 'songpress_last_auto_backup', 0 );
		if ( 'songpress_delete' !== $act && time() - $last < self::THROTTLE ) { // deleting a work always gets a fresh backup first
			return;
		}
		update_option( 'songpress_last_auto_backup', time() );
		self::snapshot( self::reason_for( $act ) );
	}

	/** What a backup taken before an admin-post action is called. A deleted work is named by its serial number, so backups before deletes can be told apart. */
	public static function reason_for( $act, $song = null ) {
		$act = str_replace( 'songpress_', '', (string) $act );
		if ( 'delete' === $act ) {
			if ( null === $song ) {
				$id   = isset( $_POST['song_id'] ) ? absint( $_POST['song_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- only names the backup.
				$song = $id && class_exists( 'Songpress_Songs' ) ? Songpress_Songs::get( $id ) : null;
			}
			if ( $song && '' !== (string) $song->serial ) {
				return 'before deleting ' . $song->serial;
			}
			return 'before deleting a work';
		}
		return 'before ' . str_replace( '_', ' ', $act );
	}

	public static function dir() {
		$base = Songpress_Import::private_dir();
		if ( '' === $base ) {
			return '';
		}
		$d = $base . '/backups';
		return ( is_dir( $d ) || wp_mkdir_p( $d ) ) ? $d : '';
	}

	public static function tables() {
		return array_values( array_diff( Songpress_Install::table_names(), self::SKIP ) );
	}

	/** Rows read and written at a time. A snapshot never holds more than this in memory, however big the tables are. */
	const CHUNK = 400;

	/** Rows read per query while backing up. Tests make it small to cross many pages. */
	public static $chunk = self::CHUNK;

	/**
	 * Take a snapshot. Returns the file name, or '' if it could not be written.
	 * Written as it is read, a table in slices (one JSON line each) straight into the compressed file, so a large catalog
	 * cannot run the server out of memory. Line 1 is the header; then per table a { t, cols } line and { t, rows } lines.
	 */
	public static function snapshot( $reason ) {
		global $wpdb;
		$dir = self::dir();
		if ( '' === $dir || ! function_exists( 'gzopen' ) ) {
			return '';
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$slug = substr( trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $reason ) ), '-' ), 0, 40 );
		$name = 'backup-' . gmdate( 'Ymd-His' ) . ( '' !== $slug ? '-' . $slug : '' ) . '.json.gz';
		$n    = 2;
		$base = $name;
		while ( file_exists( $dir . '/' . $name ) ) {
			$name = str_replace( '.json.gz', '-' . $n++ . '.json.gz', $base );
		}
		$tmp = $dir . '/' . $name . '.part';
		$gz  = gzopen( $tmp, 'wb6' );
		if ( ! $gz ) {
			return '';
		}
		$created = gmdate( 'Y-m-d H:i:s' );
		gzwrite( $gz, wp_json_encode( array( 'fmt' => 2, 'v' => 1, 'plugin' => SONGPRESS_VERSION, 'db' => SONGPRESS_DB_VERSION, 'created' => $created, 'reason' => (string) $reason ) ) . "\n" );
		$counts = array();
		$ok     = true;
		foreach ( self::tables() as $t ) {
			$tn   = Songpress_Install::table( $t );
			$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$tn}", 0 ); // phpcs:ignore WordPress.DB
			if ( ! $cols ) {
				$counts[ $t ] = 0;
				continue;
			}
			gzwrite( $gz, wp_json_encode( array( 't' => $t, 'cols' => $cols ) ) . "\n" );
			// Tables with an id are read page by page from the last id seen. Skipping rows with OFFSET made each page
			// slower than the last, so a backup of a big catalog took about half a minute, and every delete waits for one.
			$key    = array_search( 'id', $cols, true );
			$order  = false !== $key ? 'id' : $cols[0];
			$chunk  = max( 1, (int) self::$chunk );
			$offset = 0;
			$last   = 0;
			$count  = 0;
			while ( true ) {
				if ( false !== $key ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tn} WHERE id > %d ORDER BY id LIMIT %d", $last, $chunk ), ARRAY_N ); // phpcs:ignore WordPress.DB
				} else {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tn} ORDER BY {$order} LIMIT %d OFFSET %d", $chunk, $offset ), ARRAY_N ); // phpcs:ignore WordPress.DB
				}
				if ( '' !== (string) $wpdb->last_error ) {
					$ok = false;
					break 2;
				}
				if ( ! $rows ) {
					break;
				}
				gzwrite( $gz, wp_json_encode( array( 't' => $t, 'rows' => $rows ) ) . "\n" );
				$count  += count( $rows );
				$offset += $chunk;
				$done    = count( $rows ) < $chunk;
				if ( false !== $key ) {
					$last = (int) $rows[ count( $rows ) - 1 ][ $key ];
				}
				unset( $rows );
				$wpdb->flush();
				if ( $done ) {
					break;
				}
			}
			$counts[ $t ] = $count;
		}
		gzclose( $gz );
		if ( ! $ok || ! @rename( $tmp, $dir . '/' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return '';
		}
		file_put_contents( $dir . '/' . $name . '.meta', wp_json_encode( array( 'created' => $created, 'reason' => (string) $reason, 'plugin' => SONGPRESS_VERSION, 'db' => SONGPRESS_DB_VERSION, 'counts' => $counts ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::prune();
		return $name;
	}

	/** One whole line from a compressed file (lines can be longer than one read), or false at the end. */
	private static function read_line( $gz ) {
		$line = '';
		while ( ! gzeof( $gz ) ) {
			$part = gzgets( $gz, 65536 );
			if ( false === $part ) {
				break;
			}
			$line .= $part;
			if ( "\n" === substr( $part, -1 ) ) {
				break;
			}
		}
		return '' === $line ? false : $line;
	}

	/** Pure: file names, newest first, that fall outside the newest $keep. */
	public static function to_prune( array $names, $keep ) {
		rsort( $names );
		return array_slice( $names, (int) $keep );
	}

	/** Pure: was this backup taken before something was deleted? Read from its file name. */
	public static function is_delete_backup( $name ) {
		return (bool) preg_match( '/^backup-\d{8}-\d{6}-before-[a-z0-9-]*delet/', (string) $name );
	}

	/**
	 * Pure: which backups to remove. Kept: the newest $keep of any kind; the newest $other that were not taken before a
	 * delete; and the newest backup of each of the last $days days (counted back from the newest backup). So fifteen deletes
	 * in a row cannot push out yesterday's backup or the one taken before a statement was loaded.
	 */
	public static function prune_plan( array $names, $keep = self::KEEP, $other = self::KEEP_OTHER, $days = self::KEEP_DAYS ) {
		rsort( $names );
		$names = array_values( $names );
		$stay  = array();
		foreach ( array_slice( $names, 0, (int) $keep ) as $n ) {
			$stay[ $n ] = true;
		}
		$left = (int) $other;
		foreach ( $names as $n ) {
			if ( $left <= 0 ) {
				break;
			}
			if ( ! self::is_delete_backup( $n ) ) {
				$stay[ $n ] = true;
				$left--;
			}
		}
		$newest = $names && preg_match( '/^backup-(\d{8})-/', $names[0], $m ) ? strtotime( $m[1] . ' UTC' ) : 0;
		$seen   = array();
		foreach ( $names as $n ) {
			if ( ! preg_match( '/^backup-(\d{8})-/', $n, $m ) ) {
				continue;
			}
			$day = strtotime( $m[1] . ' UTC' );
			if ( $newest - $day >= (int) $days * 86400 ) {
				continue;
			}
			if ( ! isset( $seen[ $m[1] ] ) ) {
				$seen[ $m[1] ] = true;
				$stay[ $n ]    = true;
			}
		}
		return array_values( array_filter( $names, function ( $n ) use ( $stay ) {
			return ! isset( $stay[ $n ] );
		} ) );
	}

	private static function prune() {
		$dir  = self::dir();
		$all  = self::all();
		$keep = array(); // put back from a Mac in the last week: they are old by name, and somebody just asked for them
		foreach ( $all as $b ) {
			if ( $b['added'] > time() - 7 * 86400 ) {
				$keep[] = $b['file'];
			}
		}
		foreach ( array_diff( self::prune_plan( array_map( function ( $b ) { return $b['file']; }, $all ) ), $keep ) as $f ) {
			@unlink( $dir . '/' . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@unlink( $dir . '/' . $f . '.meta' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}

	public static function valid_name( $n ) {
		return (bool) preg_match( '/^backup-\d{8}-\d{6}[a-z0-9-]*\.json\.gz$/', (string) $n );
	}

	/** The name of the newest backup, or ''. Reads only the folder, so any page can ask. */
	public static function newest() {
		$dir   = self::dir();
		$names = '' === $dir ? array() : array_filter( array_map( 'basename', (array) glob( $dir . '/backup-*.json.gz' ) ), array( __CLASS__, 'valid_name' ) );
		return $names ? max( $names ) : '';
	}

	/** Pure: when a backup was taken, read from its name. */
	public static function taken( $name ) {
		return preg_match( '/^backup-(\d{8})-(\d{6})/', (string) $name, $m ) ? (int) strtotime( $m[1] . 'T' . $m[2] . 'Z' ) : 0;
	}

	/** A backup's SHA-256, worked out once and kept beside it. */
	public static function checksum( $name ) {
		$p = self::dir() . '/' . $name;
		if ( ! self::valid_name( $name ) || ! is_file( $p ) ) {
			return '';
		}
		$m = is_file( $p . '.meta' ) ? json_decode( (string) file_get_contents( $p . '.meta' ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$m = is_array( $m ) ? $m : array();
		if ( empty( $m['sha256'] ) ) {
			$m['sha256'] = (string) hash_file( 'sha256', $p );
			file_put_contents( $p . '.meta', wp_json_encode( $m ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return (string) $m['sha256'];
	}

	/**
	 * Read a backup file from start to end without changing anything. Returns what its .meta would say
	 * (created, reason, plugin, db, counts), or null when it is damaged, cut short or not a SongPress backup.
	 */
	public static function read_through( $path ) {
		$in = function_exists( 'inflate_init' ) ? @fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $in ) {
			return null;
		}
		$z = inflate_init( ZLIB_ENCODING_GZIP );
		while ( ! feof( $in ) ) {
			if ( false === @inflate_add( $z, (string) fread( $in, 65536 ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				break;
			}
		}
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ZLIB_STREAM_END !== inflate_get_status( $z ) ) { // cut short, or its own checksum does not match
			return null;
		}
		$gz   = gzopen( $path, 'rb' );
		$line = $gz ? self::read_line( $gz ) : false;
		$head = false === $line ? null : json_decode( $line, true );
		$ok   = is_array( $head ) && 2 === ( $head['fmt'] ?? 0 ) && isset( $head['db'], $head['created'] ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $head['created'] );
		$cur  = '';
		$wide = 0;
		$n    = array();
		while ( $ok && false !== ( $line = self::read_line( $gz ) ) ) {
			$o = json_decode( $line, true );
			if ( ! is_array( $o ) || ! is_string( $o['t'] ?? null ) ) {
				$ok = false;
			} elseif ( isset( $o['cols'] ) ) { // column names go into SQL as they are, so nothing but names will do
				$cur  = $o['t'];
				$wide = is_array( $o['cols'] ) ? count( $o['cols'] ) : 0;
				$ok   = $wide && ! isset( $n[ $cur ] ) && ! array_filter( $o['cols'], function ( $c ) { return ! is_string( $c ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $c ); } );
				$n[ $cur ] = 0;
			} else {
				$ok = $o['t'] === $cur && is_array( $o['rows'] ?? null ) && ! array_filter( $o['rows'], function ( $r ) use ( $wide ) { return ! is_array( $r ) || count( $r ) !== $wide || array_filter( $r, 'is_array' ); } );
				$n[ $cur ] = $ok ? $n[ $cur ] + count( $o['rows'] ) : 0;
			}
		}
		if ( $gz ) {
			gzclose( $gz );
		}
		return $ok && isset( $n['songs'] ) ? array( 'created' => (string) $head['created'], 'reason' => substr( sanitize_text_field( (string) ( $head['reason'] ?? '' ) ), 0, 200 ), 'plugin' => sanitize_text_field( (string) ( $head['plugin'] ?? '' ) ), 'db' => sanitize_text_field( (string) $head['db'] ), 'counts' => $n ) : null;
	}

	/** Every backup, newest first: array( file, created, reason, plugin, db, counts, size, added ). */
	public static function all() {
		$dir = self::dir();
		$out = array();
		if ( '' === $dir ) {
			return $out;
		}
		foreach ( (array) glob( $dir . '/backup-*.json.gz' ) as $p ) {
			$f = basename( $p );
			if ( ! self::valid_name( $f ) ) {
				continue;
			}
			$m     = is_file( $p . '.meta' ) ? json_decode( (string) file_get_contents( $p . '.meta' ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out[] = array(
				'file'    => $f,
				'created' => (string) ( $m['created'] ?? '' ),
				'reason'  => (string) ( $m['reason'] ?? '' ),
				'plugin'  => (string) ( $m['plugin'] ?? '' ),
				'db'      => (string) ( $m['db'] ?? '' ),
				'counts'  => (array) ( $m['counts'] ?? array() ),
				'size'    => (int) filesize( $p ),
				'added'   => (int) ( $m['added'] ?? 0 ),
			);
		}
		usort( $out, function ( $a, $b ) { return strcmp( $b['file'], $a['file'] ); } );
		return $out;
	}

	/** Put a backup back. Returns array( ok, message ). Takes a snapshot of the present first. Reads the file a line at a time. */
	public static function restore( $file ) {
		global $wpdb;
		$dir = self::dir();
		if ( ! self::valid_name( $file ) || '' === $dir || ! is_file( $dir . '/' . $file ) || ! function_exists( 'gzopen' ) ) {
			return array( false, __( 'That backup was not found.', 'songpress' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$gz   = gzopen( $dir . '/' . $file, 'rb' );
		$line = $gz ? self::read_line( $gz ) : false;
		$head = false === $line ? null : json_decode( $line, true );
		if ( ! is_array( $head ) ) {
			return array( false, __( 'That backup could not be read.', 'songpress' ) );
		}
		$old = empty( $head['fmt'] ); // the first kind of backup was one JSON document on one line
		if ( $old && empty( $head['tables'] ) ) {
			gzclose( $gz );
			return array( false, __( 'That backup could not be read.', 'songpress' ) );
		}
		if ( (string) ( $head['db'] ?? '' ) !== (string) SONGPRESS_DB_VERSION ) {
			gzclose( $gz );
			return array( false, sprintf( /* translators: 1: backup database version, 2: this site's */ __( 'That backup was made on database version %1$s and this site is on %2$s, so it cannot be put back safely.', 'songpress' ), (string) ( $head['db'] ?? '?' ), (string) SONGPRESS_DB_VERSION ) );
		}
		$safe = self::snapshot( 'before restoring ' . $file );
		if ( '' === $safe ) {
			gzclose( $gz );
			return array( false, __( 'Could not save how things are now first, so nothing was changed.', 'songpress' ) );
		}
		$known = self::tables();
		$n     = 0;
		if ( $old ) {
			foreach ( $known as $t ) {
				if ( ! isset( $head['tables'][ $t ] ) ) {
					continue;
				}
				$tn = Songpress_Install::table( $t );
				$wpdb->query( "DELETE FROM {$tn}" ); // phpcs:ignore WordPress.DB
				if ( $head['tables'][ $t ]['cols'] && $head['tables'][ $t ]['rows'] ) {
					$n += self::insert_rows( $tn, $head['tables'][ $t ]['cols'], $head['tables'][ $t ]['rows'] );
				}
			}
		} else {
			$cols = array();
			$cur  = '';
			while ( false !== ( $line = self::read_line( $gz ) ) ) {
				$o = json_decode( $line, true );
				if ( ! is_array( $o ) || empty( $o['t'] ) || ! in_array( $o['t'], $known, true ) ) {
					continue;
				}
				$tn = Songpress_Install::table( $o['t'] );
				if ( isset( $o['cols'] ) ) { // a table starts: clear it, then its rows follow
					$cur  = $o['t'];
					$cols = (array) $o['cols'];
					$wpdb->query( "DELETE FROM {$tn}" ); // phpcs:ignore WordPress.DB
				} elseif ( isset( $o['rows'] ) && $o['t'] === $cur && $cols ) {
					$n += self::insert_rows( $tn, $cols, $o['rows'] );
				}
			}
		}
		gzclose( $gz );
		Songpress_Audit::log( 'other', 'Restored a backup', $file, array( 'rows' => $n, 'saved_first' => $safe ) );
		return array( true, sprintf( /* translators: 1: rows, 2: backup taken first */ __( 'Restored %1$d rows. How things were just before is saved as %2$s.', 'songpress' ), $n, $safe ) );
	}

	/** Tables whose rows belong to one song (by song_id) and come back with it. */
	const SONG_TABLES = array( 'credits', 'identifiers', 'links', 'ratings', 'favorites', 'playlist_songs', 'earnings', 'person_earnings', 'pitch_kits' );

	/**
	 * Bring back one work, with all of its versions that are missing now, from a backup, and touch nothing else.
	 * The serial may be the original (0012) or any version (0012-03); the whole family is looked up. Songs that exist now are left alone.
	 * Song history is not in backups, so it does not come back.
	 * When another song has its number by now, it comes back under the lowest free one; a version whose place is taken gets the next place.
	 * Its money comes back on both sides, statement income and people's shares.
	 * @return array [ bool ok, string message ]
	 */
	public static function restore_work( $file, $serial ) {
		global $wpdb;
		$dir = self::dir();
		$p   = Songpress_Serial::parse( $serial );
		if ( ! $p || $p['family'] < 1 ) {
			return array( false, __( 'A serial number looks like 0012 or 0012-03.', 'songpress' ) );
		}
		if ( ! self::valid_name( $file ) || '' === $dir || ! is_file( $dir . '/' . $file ) || ! function_exists( 'gzopen' ) ) {
			return array( false, __( 'That backup was not found.', 'songpress' ) );
		}
		$gz   = gzopen( $dir . '/' . $file, 'rb' );
		$line = $gz ? self::read_line( $gz ) : false;
		$head = false === $line ? null : json_decode( $line, true );
		if ( ! is_array( $head ) || empty( $head['fmt'] ) ) {
			return array( false, __( 'That backup could not be read.', 'songpress' ) );
		}
		if ( (string) ( $head['db'] ?? '' ) !== (string) SONGPRESS_DB_VERSION ) {
			gzclose( $gz );
			return array( false, __( 'That backup was made on a different database version, so one work cannot be put back from it safely.', 'songpress' ) );
		}
		$safe = self::snapshot( 'before bringing back ' . $p['family'] );
		if ( '' === $safe ) {
			gzclose( $gz );
			return array( false, __( 'Could not save how things are now first, so nothing was changed.', 'songpress' ) );
		}
		$lock = 'songpress_serial_' . $wpdb->prefix; // no new song may take a number while this one looks for its own
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			gzclose( $gz );
			return array( false, __( 'Another save is in progress. Try again in a moment.', 'songpress' ) );
		}
		$no    = (int) $p['family']; // the number it has when it is back
		$fam   = 0;
		$ids   = array();
		$songs = 0;
		$cols  = array();
		$cur   = '';
		$other = 0;
		$left  = array(); // ISRCs another work has now
		$codes = array();
		$tn    = function ( $t ) {
			return Songpress_Install::table( $t );
		};
		while ( false !== ( $line = self::read_line( $gz ) ) ) {
			$o = json_decode( $line, true );
			if ( ! is_array( $o ) || empty( $o['t'] ) ) {
				continue;
			}
			if ( isset( $o['cols'] ) ) {
				$cur  = (string) $o['t'];
				$cols = (array) $o['cols'];
				continue;
			}
			if ( ! isset( $o['rows'] ) || $o['t'] !== $cur || ! $cols ) {
				continue;
			}
			$t    = $cur;
			$pick = array();
			if ( 'families' === $t ) {
				$ci = array_search( 'family_no', $cols, true );
				$ii = array_search( 'id', $cols, true );
				foreach ( $o['rows'] as $r ) {
					if ( false !== $ci && false !== $ii && (int) $r[ $ci ] === (int) $p['family'] ) {
						$fam = (int) $r[ $ii ];
						$now = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT family_no FROM ' . $tn( 'families' ) . ' WHERE id = %d', $fam ) ); // phpcs:ignore WordPress.DB
						if ( $now ) {
							$no = $now;
							continue;
						}
						if ( isset( Songpress_Serial::taken()[ $no ] ) ) { // a newer song has the number
							$no = Songpress_Serial::next_family();
						}
						$wpdb->delete( $tn( 'families' ), array( 'family_no' => $no ) ); // an empty row at most
						$r[ $ci ] = $no;
						$pick[]   = $r;
					}
				}
			} elseif ( 'songs' === $t && $fam ) {
				$fi = array_search( 'family_id', $cols, true );
				$ii = array_search( 'id', $cols, true );
				$vn = array_search( 'version_no', $cols, true );
				$sn = array_search( 'serial', $cols, true );
				foreach ( $o['rows'] as $r ) {
					if ( false !== $fi && false !== $ii && (int) $r[ $fi ] === $fam && ! self::song_exists( (int) $r[ $ii ] ) ) {
						if ( false !== $vn && false !== $sn ) {
							$used = $used ?? array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT version_no FROM ' . $tn( 'songs' ) . ' WHERE family_id = %d', $fam ) ) ); // phpcs:ignore WordPress.DB
							if ( in_array( (int) $r[ $vn ], $used, true ) ) {
								$r[ $vn ] = Songpress_Serial::lowest_free( $used );
							}
							$used[]   = (int) $r[ $vn ];
							$r[ $sn ] = Songpress_Serial::format( $no, (int) $r[ $vn ] );
						}
						$pick[] = $r;
						$ids[]  = (int) $r[ $ii ];
					}
				}
			} elseif ( in_array( $t, self::SONG_TABLES, true ) && $ids ) {
				$si = array_search( 'song_id', $cols, true );
				$ki = 'identifiers' === $t ? array_search( 'kind', $cols, true ) : false;
				$vi = array_search( 'value', $cols, true );
				$mi = in_array( $t, array( 'earnings', 'person_earnings' ), true ) ? array_search( 'id', $cols, true ) : false;
				foreach ( $o['rows'] as $r ) {
					if ( false !== $si && in_array( (int) $r[ $si ], $ids, true ) ) {
						if ( 'person_earnings' === $t && self::link_left_line( array_combine( $cols, $r ) ) ) {
							continue;
						}
						if ( false !== $mi ) {
							$r[ $mi ] = null; // a new row: its old number may be another line's now
						}
						if ( false !== $ki && false !== $vi && 'isrc' === $r[ $ki ] ) { // one ISRC, one work
							$code = Songpress_Isrc::norm( $r[ $vi ] );
							$has  = $codes[ $code ] ?? Songpress_Isrc::other_holder( $code, (int) $r[ $si ] );
							if ( $has ) {
								if ( (int) $has !== (int) $r[ $si ] ) {
									$left[] = Songpress_Isrc::taken_text( (string) $r[ $vi ], $has );
								}
								continue;
							}
							$codes[ $code ] = (int) $r[ $si ];
							Songpress_Isrc::off_root( $code, (int) $r[ $si ] );
						}
						$pick[] = $r;
					}
				}
			} elseif ( 'registrations' === $t && $fam ) {
				$fi = array_search( 'family_id', $cols, true );
				$have = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $tn( 'registrations' ) . ' WHERE family_id = %d', $fam ) ); // phpcs:ignore WordPress.DB
				foreach ( $o['rows'] as $r ) {
					if ( ! $have && false !== $fi && (int) $r[ $fi ] === $fam ) {
						$pick[] = $r;
					}
				}
			}
			if ( $pick ) {
				$n = self::insert_rows( $tn( $t ), $cols, $pick );
				if ( 'songs' === $t ) {
					$songs += $n;
				} else {
					$other += $n;
				}
			}
		}
		gzclose( $gz );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		if ( ! $fam ) {
			return array( false, sprintf( /* translators: %s: serial number */ __( '%s was not in that backup, so nothing was changed.', 'songpress' ), Songpress_Serial::format( $p['family'], 0 ) ) );
		}
		if ( ! $songs ) {
			return array( false, __( 'Nothing to bring back: every song of that work in the backup is already here.', 'songpress' ) );
		}
		Songpress_Songs::reset_lists();
		Songpress_Audit::log( 'songs', 'Brought a work back from a backup', Songpress_Serial::format( $p['family'], 0 ) . ' ' . $file, array( 'songs' => $songs, 'rows' => $other, 'saved_first' => $safe ) + ( $no !== (int) $p['family'] ? array( 'number now' => Songpress_Serial::format( $no, 0 ) ) : array() ) + ( $left ? array( 'isrcs left out' => implode( '; ', $left ) ) : array() ) );
		return array( true, sprintf( /* translators: 1: songs, 2: serial number */ _n( 'Brought back %1$d song of %2$s.', 'Brought back %1$d songs of %2$s.', $songs, 'songpress' ), $songs, Songpress_Serial::format( $p['family'], 0 ) ) . ( $no !== (int) $p['family'] ? ' ' . sprintf( /* translators: 1: old number, 2: new number */ __( 'Another song has %1$s now, so it is %2$s.', 'songpress' ), Songpress_Serial::format( $p['family'], 0 ), Songpress_Serial::format( $no, 0 ) ) : '' ) . ( $left ? ' ' . __( 'Left out:', 'songpress' ) . ' ' . implode( '; ', $left ) . '.' : '' ) );
	}

	/**
	 * An older SongPress left people's lines behind, unlinked, when it deleted a work. When this line from the backup is still there it is linked
	 * to its song again, so it does not count twice. $row: song_id, person_key, work_title, quarter, src, amount. False when there is none.
	 */
	private static function link_left_line( array $row ) {
		global $wpdb;
		$p  = Songpress_Install::table( 'person_earnings' );
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$p} WHERE song_id = 0 AND person_key = %s AND work_title = %s AND quarter = %s AND src = %s AND ABS(amount - %f) < 0.0051 ORDER BY id LIMIT 1", $row['person_key'], $row['work_title'], $row['quarter'], $row['src'], (float) $row['amount'] ) ); // phpcs:ignore WordPress.DB
		if ( $id ) {
			$wpdb->update( $p, array( 'song_id' => (int) $row['song_id'] ), array( 'id' => $id ) );
		}
		return (bool) $id;
	}

	private static function song_exists( $id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/** Put rows back exactly as saved, keeping NULL as NULL (a blank is not the same: share links are unique). */
	private static function insert_rows( $table, array $cols, array $rows ) {
		global $wpdb;
		$n = 0;
		foreach ( array_chunk( $rows, 300 ) as $chunk ) {
			$vals = array();
			foreach ( $chunk as $r ) {
				$parts = array();
				foreach ( $r as $v ) {
					$parts[] = null === $v ? 'NULL' : $wpdb->prepare( '%s', (string) $v );
				}
				$vals[] = '(' . implode( ',', $parts ) . ')';
			}
			$wpdb->query( 'REPLACE INTO ' . $table . ' (' . implode( ',', $cols ) . ') VALUES ' . implode( ',', $vals ) ); // phpcs:ignore WordPress.DB -- our table and column names; values prepared above.
			$n += count( $chunk );
		}
		return $n;
	}

	/* ---------- handlers ---------- */

	private static function guard( $nonce ) {
		check_admin_referer( $nonce );
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	public static function back( $args ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'sp_page' => 'health' ), $args ), Songpress_Editor::list_url() ) . '#backups' );
		exit;
	}

	public static function handle_make() {
		self::guard( 'songpress_backup_make' );
		$f = self::snapshot( 'by hand' );
		Songpress_Audit::log( 'other', 'Made a backup', $f );
		self::back( '' !== $f ? array( 'b_ok' => rawurlencode( __( 'Backup saved.', 'songpress' ) ) ) : array( 'b_err' => rawurlencode( __( 'Could not save a backup. Check that the uploads folder is writable.', 'songpress' ) ) ) );
	}

	public static function handle_restore() {
		self::guard( 'songpress_backup_restore' );
		if ( empty( $_POST['sure'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::back( array( 'b_err' => rawurlencode( __( 'Tick the box to confirm the restore.', 'songpress' ) ) ) );
		}
		list( $ok, $msg ) = self::restore( sanitize_text_field( wp_unslash( $_POST['file'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		self::back( array( $ok ? 'b_ok' : 'b_err' => rawurlencode( $msg ) ) );
	}

	public static function handle_work() {
		self::guard( 'songpress_backup_work' );
		list( $ok, $msg ) = self::restore_work( sanitize_text_field( wp_unslash( $_POST['file'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['serial'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		self::back( array( $ok ? 'b_ok' : 'b_err' => rawurlencode( $msg ) ) );
	}

	public static function handle_download() {
		self::guard( 'songpress_backup_download' );
		$f   = sanitize_text_field( wp_unslash( $_GET['file'] ?? '' ) );
		$dir = self::dir();
		if ( ! self::valid_name( $f ) || '' === $dir || ! is_file( $dir . '/' . $f ) ) {
			wp_die( esc_html__( 'That backup was not found.', 'songpress' ), '', 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/gzip' );
		header( 'Content-Disposition: attachment; filename="' . $f . '"' );
		readfile( $dir . '/' . $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ---------- screen ---------- */

	public static function render() {
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$o = '<div class="songpress sp-app sp-editor sp-backups"><div class="spe-top"><h2>' . esc_html__( 'Backups', 'songpress' ) . '</h2></div>';
		if ( ! empty( $_GET['b_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note ok">' . esc_html( sanitize_text_field( wp_unslash( $_GET['b_ok'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! empty( $_GET['b_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note bad" role="alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['b_err'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$o .= Songpress_BackupCopies::render_top() . '<h3>' . esc_html__( 'Backups on this server', 'songpress' ) . '</h3>';
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: newest kept, 2: newest kept that are not before a delete, 3: days */ __( 'A backup is taken for you before the risky things (loading the old catalog, statements, tidying logins, deleting), at most every ten minutes. Kept: the newest %1$d, the newest %2$d that were not taken before a delete, and the last one of each of the past %3$d days, so a run of deletes cannot push out older backups. Restoring a backup first saves how things are now, so a restore can be undone. The activity log and song history are never rewound.', 'songpress' ), self::KEEP, self::KEEP_OTHER, self::KEEP_DAYS ) ) . '</p>';
		$o .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_backup_make', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_backup_make"><button class="spe-save" type="submit">' . esc_html__( 'Back up now', 'songpress' ) . '</button></form>';
		$all  = self::all();
		$held = Songpress_BackupCopies::held();
		if ( $all ) {
			$o .= '<form method="post" class="spe-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h3>' . esc_html__( 'Bring back one work', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Puts a deleted work and its missing versions back from a backup, and changes nothing else. Song history does not come back.', 'songpress' ) . '</p>' . wp_nonce_field( 'songpress_backup_work', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_backup_work"><label class="spe-field"><span>' . esc_html__( 'Serial number', 'songpress' ) . '</span><input type="text" name="serial" placeholder="0012" required></label><label class="spe-field"><span>' . esc_html__( 'From this backup', 'songpress' ) . '</span><select name="file">';
			foreach ( $all as $b ) {
				$o .= '<option value="' . esc_attr( $b['file'] ) . '">' . esc_html( ( $b['created'] ? get_date_from_gmt( $b['created'], 'Y-m-d H:i' ) : $b['file'] ) . ' · ' . ( '' !== $b['reason'] ? $b['reason'] : __( 'backup', 'songpress' ) ) . ' · ' . (int) ( $b['counts']['songs'] ?? 0 ) . ' songs' ) . '</option>';
			}
			$o .= '</select></label><button class="spe-save" type="submit">' . esc_html__( 'Bring it back', 'songpress' ) . '</button></form>';
		}
		$o .= Songpress_BackupCopies::render_add();
		if ( ! $all ) {
			return $o . '<p class="spe-help">' . esc_html__( 'No backups yet.', 'songpress' ) . '</p></div>';
		}
		$o .= '<ul class="spa-list">';
		foreach ( $all as $b ) {
			$songs = (int) ( $b['counts']['songs'] ?? 0 );
			$o    .= '<li><time>' . esc_html( $b['created'] ? get_date_from_gmt( $b['created'], 'Y-m-d H:i' ) : $b['file'] ) . '</time> <b>' . esc_html( '' !== $b['reason'] ? $b['reason'] : __( 'backup', 'songpress' ) ) . '</b> <span class="spa-area">' . esc_html( size_format( $b['size'] ) ) . '</span>' . ( isset( $held[ $b['file'] ] ) ? ' <span class="spa-area sp-bk-held">' . esc_html__( 'On your Mac', 'songpress' ) . '</span>' : '' ) . '<small>' . esc_html( sprintf( /* translators: 1: songs, 2: version */ __( '%1$d songs · plugin %2$s', 'songpress' ), $songs, $b['plugin'] ) ) . '</small>';
			$o    .= ' <a class="spe-btn" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=songpress_backup_download&file=' . rawurlencode( $b['file'] ) ), 'songpress_backup_download' ) ) . '">' . esc_html__( 'Download', 'songpress' ) . '</a>';
			$o    .= '<form method="post" class="spj-flag" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_backup_restore', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_backup_restore"><input type="hidden" name="file" value="' . esc_attr( $b['file'] ) . '"><label><input type="checkbox" name="sure" value="1"> ' . esc_html__( 'I am sure', 'songpress' ) . '</label> <button class="spe-btn" type="submit">' . esc_html__( 'Restore this', 'songpress' ) . '</button></form></li>';
		}
		return $o . '</ul></div>';
	}
}
