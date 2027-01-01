<?php
/**
 * Statements kept whole (Adam, 2026-12-15: "keep all data from uploads, not just pertinent info for syncing").
 * Every line of every statement loaded is stored with all of its columns (statement_lines.row_data), and the file
 * itself is kept in SongPress's private folder. A later reload of a quarter replaces that quarter's lines, like the
 * money does; an ASCAP or CCLI quarter comes in several files, so there a reload replaces that file's lines only, and an MLC
 * quarter in three monthly ones, so there it replaces that month's. The money can be rebuilt from the stored lines at any time (Reconcile), without the files.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Statements {

	private static function t() {
		return Songpress_Install::table( 'statement_lines' );
	}

	/** Keep a copy of an uploaded statement file: private folder, statements/<source>/<time>-<name>. */
	public static function keep_file( $src, $name, $path ) {
		$base = class_exists( 'Songpress_Import' ) ? Songpress_Import::private_dir() : '';
		if ( '' === $base || ! is_readable( $path ) ) {
			return '';
		}
		if ( preg_match( '/\.(csv|txt)$/i', $name ) && Songpress_Ccli_Statement::is_csv( $raw = (string) file_get_contents( $path ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, Squiz.PHP.DisallowMultipleAssignments -- the owner's home address is in CCLI's CSV: the copy goes without it
			$path = wp_tempnam( 'ccli' );
			file_put_contents( $path, Songpress_Ccli_Statement::without_address( $raw ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$to = self::keep_copy( $base, $src, $name, $path );
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return $to;
		}
		return self::keep_copy( $base, $src, $name, $path );
	}

	private static function keep_copy( $base, $src, $name, $path ) {
		$dir = $base . '/statements/' . sanitize_key( $src );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$name = sanitize_file_name( '' !== $name ? $name : 'statement' );
		$name = strlen( $name ) > 200 ? substr( $name, -200 ) : $name; // the end says what it is
		$had  = array_filter( (array) glob( $dir . '/*' ), function ( $f ) use ( $name ) { return substr( basename( $f ), 16 ) === $name; } );
		sort( $had );
		if ( $had && md5_file( end( $had ) ) === md5_file( $path ) ) { // the newest copy already says the same: no second one
			return end( $had );
		}
		$at = time();
		do {
			$to = $dir . '/' . gmdate( 'Ymd-His', $at++ ) . '-' . $name; // two files with one name in the same second both stay
		} while ( file_exists( $to ) );
		return @copy( $path, $to ) ? $to : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/** The folder for files that could not be told: kept so a later version can read them without another upload. */
	const UNKNOWN = 'unknown';

	/**
	 * The kept files that may hold money not loaded yet: ASCAP's, CCLI's and the ones that could not be told. The MLC and
	 * DistroKid files were read when they came. Place (folder/file) => array( kind, name, path, older ), where older means a
	 * newer file has the same name and says something else. Copies with the same content are listed once.
	 */
	public static function kept_files() {
		$base = class_exists( 'Songpress_Import' ) ? Songpress_Import::private_dir() : '';
		$out  = array();
		$sum  = array();
		foreach ( '' === $base ? array() : array_merge( self::ADD, array( self::UNKNOWN ) ) as $kind ) {
			$files = array_filter( (array) glob( $base . '/statements/' . $kind . '/*' ), function ( $f ) { return is_file( $f ) && preg_match( '/^\d{8}-\d{6}-.*\.(csv|tsv|txt|pdf)$/i', basename( $f ) ); } );
			rsort( $files ); // newest first
			$name = array();
			foreach ( $files as $f ) {
				$n = substr( basename( $f ), 16 );
				$m = md5_file( $f );
				if ( isset( $sum[ $m ] ) ) {
					continue;
				}
				$sum[ $m ]                         = 1;
				$out[ $kind . '/' . basename( $f ) ] = array( 'kind' => $kind, 'name' => $n, 'path' => $f, 'older' => isset( $name[ $n ] ) );
				$name[ $n ]                        = 1;
			}
		}
		return $out;
	}

	/** Whether these lines of one ASCAP or CCLI file are loaded already, under any file name. */
	public static function is_loaded( $src, array $lines, $name = '' ) {
		$byq = array();
		foreach ( $lines as $l ) {
			$c = strtolower( (string) ( $l['currency'] ?? '' ) );
			$byq[ $src . ( '' === $c || 'usd' === $c ? '' : '_' . $c ) ][ $l['quarter'] ][] = $l;
		}
		foreach ( $byq as $to => $qs ) {
			foreach ( $qs as $q => $ls ) {
				if ( ! in_array( self::mark( $ls, $name ), array_map( array( __CLASS__, 'mark' ), array_values( self::by_file( self::lines( $to, $q ) ) ) ), true ) ) {
					return false;
				}
			}
		}
		return (bool) $byq;
	}

	/** Store statement lines whole. The quarters in them, and the ones in $also, replace what this source held for those quarters. */
	public static function keep( $src, array $lines, array $also = array() ) {
		global $wpdb;
		$t  = self::t();
		$qs = array_values( array_unique( array_merge( $also, array_map( function ( $l ) { return (string) $l['quarter']; }, $lines ) ) ) );
		foreach ( $qs as $q ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE src = %s AND quarter = %s", $src, $q ) ); // phpcs:ignore WordPress.DB
		}
		list( $isr, $tit ) = Songpress_Money::lookups();
		$cod  = Songpress_Money::by_code( preg_match( self::OTHER, $src, $m ) ? $m[1] : $src );
		$now  = current_time( 'mysql', true );
		$rows = array();
		$n    = 0;
		foreach ( $lines as $l ) {
			$isrc = (string) ( $l['isrc'] ?? '' );
			$id   = (int) ( $cod[ Songpress_Money::code( $l['code'] ?? '' ) ] ?? 0 );
			$id   = $id ? $id : ( ( '' !== $isrc && isset( $isr[ $isrc ] ) ) ? (int) $isr[ $isrc ] : (int) ( $tit[ Songpress_Money::norm_title( $l['title'] ?? '' ) ] ?? 0 ) );
			$raw  = isset( $l['raw'] ) ? $l['raw'] : $l;
			$rows[] = $wpdb->prepare( '(%s,%s,%s,%s,%d,%s,%s,%s,%s,%s,%d,%f,%d,%s,%s)', $src, (string) $l['quarter'], (string) ( $l['month'] ?? '' ), mb_substr( (string) ( $l['file'] ?? '' ), 0, 190 ), (int) ( $l['line'] ?? 0 ), mb_substr( (string) ( $l['title'] ?? '' ), 0, 255 ), mb_substr( $isrc, 0, 24 ), mb_substr( (string) ( $l['iswc'] ?? '' ), 0, 24 ), mb_substr( (string) ( $l['code'] ?? '' ), 0, 40 ), mb_substr( (string) ( $l['store'] ?? '' ), 0, 64 ), (int) ( $l['units'] ?? 0 ), (float) $l['amount'], $id, (string) wp_json_encode( $raw ), $now );
			if ( count( $rows ) >= 200 ) {
				$n   += self::flush( $rows );
				$rows = array();
			}
		}
		return $n + self::flush( $rows );
	}

	private static function flush( array $rows ) {
		global $wpdb;
		if ( ! $rows ) {
			return 0;
		}
		$wpdb->query( 'INSERT INTO ' . self::t() . ' (src, quarter, month, file_name, line_no, title, isrc, iswc, code, store, units, amount, song_id, row_data, loaded_at) VALUES ' . implode( ',', $rows ) ); // phpcs:ignore WordPress.DB
		return count( $rows );
	}

	/** What is stored: per source, lines, quarters, first and last quarter, total. */
	public static function summary() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT src, COUNT(*) AS n, COUNT(DISTINCT quarter) AS qn, MIN(quarter) AS lo, MAX(quarter) AS hi, SUM(amount) AS a FROM ' . self::t() . ' GROUP BY src' ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r->src ] = $r;
		}
		return $out;
	}

	/** Stored lines of one source and quarter, as statement lines again. */
	public static function lines( $src, $q ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE src = %s AND quarter = %s ORDER BY id', $src, $q ) ) as $r ) { // phpcs:ignore WordPress.DB
			$out[] = array( 'title' => (string) $r->title, 'isrc' => (string) $r->isrc, 'amount' => (float) $r->amount, 'quarter' => (string) $r->quarter, 'month' => (string) $r->month, 'store' => (string) $r->store, 'units' => (int) $r->units, 'iswc' => (string) $r->iswc, 'code' => (string) $r->code,
				'file' => (string) $r->file_name, 'line' => (int) $r->line_no, 'raw' => (array) json_decode( (string) $r->row_data, true ) );
		}
		return $out;
	}

	/** The stored lines of a source and quarter that count as money: all of them, but for CCLI only what has arrived. */
	public static function counted( $src, $q ) {
		return 'ccli' === $src ? Songpress_Ccli_Unpaid::counted( $q ) : self::lines( $src, $q );
	}

	/* ---------- ASCAP and CCLI: several files for one quarter ---------- */

	/** ASCAP has domestic, international, writer and publisher files for a quarter; CCLI one for each programme and territory. */
	const ADD = array( 'ascap', 'ccli' );

	/** The source name under which lines in another currency are kept: ccli_gbp. Nothing that counts money reads it. */
	const OTHER = '/^(ascap|ccli)_([a-z]{3})$/';

	/** A mark of what a file's lines say, whatever the file is called. A CCLI statement's PDF and CSV have the same one. */
	private static function mark( array $lines, $name = '' ) {
		if ( isset( $lines[0]['raw']['programme'], $lines[0]['raw']['statement'] ) ) {
			return Songpress_Ccli_Statement::mark( $lines, '' !== $name ? $name : (string) ( $lines[0]['file'] ?? '' ) );
		}
		$h = '';
		foreach ( $lines as $l ) {
			$h .= md5( (string) wp_json_encode( array_values( (array) ( $l['raw'] ?? array( $l['title'] ?? '', $l['amount'] ?? 0 ) ) ) ) );
		}
		return md5( $h );
	}

	/** Whose statement a file is, so two files that happen to share a name are told apart from a file sent again. */
	private static function whose( array $lines ) {
		$r = (array) ( $lines[0]['raw'] ?? array() );
		$o = '';
		foreach ( array( 'file_type', 'statement_recipient_id', 'statement_recipient_name', 'party_id', 'statement', 'programme', 'territory' ) as $k ) {
			$o .= '|' . ( isset( $r[ $k ] ) && is_scalar( $r[ $k ] ) ? $r[ $k ] : '' );
		}
		return $o;
	}

	/** A name not in use yet: "x.csv", "x.csv (2)". */
	private static function free_name( $name, array $used ) {
		$to = $name;
		for ( $i = 2; in_array( $to, $used, true ); $i++ ) {
			$to = $name . ' (' . $i . ')';
		}
		return $to;
	}

	/**
	 * One file's lines with their file name and numbers. An ASCAP, CCLI or MLC file that says the same as one already read in
	 * this load comes back as a sentence saying so. $seen (mark => name) carries what was read.
	 */
	public static function from_file( $src, array $lines, $name, array &$seen ) {
		if ( 'mlc' === $src || in_array( $src, self::ADD, true ) ) {
			$m = self::mark( $lines, $name );
			if ( isset( $seen[ $m ] ) ) {
				Songpress_Uploads::$fine = true;
				/* translators: %s: file name */
				return sprintf( __( 'the same statement as %s, counted once', 'songpress' ), $seen[ $m ] );
			}
			$name       = self::free_name( $name, $seen ); // two different files with one name, from two folders
			$seen[ $m ] = $name;
		}
		foreach ( $lines as $n => $l ) {
			$lines[ $n ]['file'] = $name;
			$lines[ $n ]['line'] = $n + 1;
		}
		return $lines;
	}

	private static function by_file( array $lines ) {
		$out = array();
		foreach ( $lines as $l ) {
			$out[ mb_substr( (string) ( $l['file'] ?? '' ), 0, 190 ) ][] = $l;
		}
		return $out;
	}

	/**
	 * New lines of one quarter with the lines kept from its other files. A statement loaded again (the same content under
	 * any name, or the same person's file of the same name) takes the place of what it gave before.
	 * Returns array( lines, names of the files they joined ).
	 */
	private static function merge( $src, $q, array $new ) {
		$files = self::by_file( $new );
		$marks = array();
		foreach ( $files as $ls ) {
			$marks[ self::mark( $ls ) ] = 1;
		}
		$old = array();
		foreach ( self::by_file( self::lines( $src, $q ) ) as $name => $ls ) {
			if ( isset( $marks[ self::mark( $ls ) ] ) || ( isset( $files[ $name ] ) && self::whose( $files[ $name ] ) === self::whose( $ls ) ) ) {
				continue;
			}
			$old[ $name ] = $ls;
		}
		$out = array();
		foreach ( $old as $ls ) {
			$out = array_merge( $out, $ls );
		}
		foreach ( $files as $name => $ls ) {
			$to = self::free_name( (string) $name, array_map( 'strval', array_merge( array_keys( $old ), array_diff( array_keys( $files ), array( $name ) ) ) ) );
			foreach ( $ls as $l ) {
				$l['file'] = $to;
				$out[]     = $l;
			}
		}
		return array( $out, array_map( 'strval', array_keys( $old ) ) );
	}

	/**
	 * Save new statement lines as money, and whole. ASCAP and CCLI lines join the other files kept for their quarter, MLC
	 * lines the other months; for DistroKid they replace the quarter. Lines in another currency are kept apart and never counted as
	 * dollars. Returns what Songpress_Uploads::apply() does, with 'lines' the new counted ones, 'other' currency => amount
	 * 'joined' the files loaded before that they were added to, and 'notes' sentences about what is worth a look.
	 */
	public static function load( $src, array $lines ) {
		if ( 'mlc' === $src ) {
			return self::load_mlc( $lines );
		}
		if ( ! in_array( $src, self::ADD, true ) ) {
			$r = Songpress_Uploads::apply( $src, $lines );
			self::keep( $src, $lines );
			return $r;
		}
		$byc = array();
		$sum = array();
		foreach ( $lines as $l ) {
			$c = strtoupper( (string) ( $l['currency'] ?? '' ) );
			$c = 'USD' === $c ? '' : $c;
			$byc[ $c ][ $l['quarter'] ][] = $l;
			if ( '' !== $c ) {
				$sum[ $c ] = ( $sum[ $c ] ?? 0 ) + (float) $l['amount'];
			}
		}
		$all    = array();
		$joined = array();
		$n      = 0;
		foreach ( $byc as $c => $qs ) {
			foreach ( $qs as $q => $ls ) {
				$to = '' === $c ? $src : $src . '_' . strtolower( $c );
				list( $m, $with ) = self::merge( $to, $q, $ls );
				if ( '' !== $c ) {
					self::keep( $to, $m );
					continue;
				}
				$n     += count( $ls );
				$all    = array_merge( $all, $m );
				$joined = array_merge( $joined, $with );
			}
		}
		if ( $all ) {
			self::keep( $src, $all );
		}
		if ( 'ccli' === $src ) { // some of it may not have arrived yet, and some that came in another currency may have
			$qs = array();
			foreach ( $byc as $c ) {
				$qs = array_merge( $qs, array_map( 'strval', array_keys( $c ) ) );
			}
			$r = Songpress_Ccli_Unpaid::save( $qs );
		} else {
			$r = Songpress_Uploads::apply( $src, $all );
		}
		$r['lines']  = $n;
		$r['other']  = $sum;
		$r['joined'] = array_values( array_unique( $joined ) );
		return $r;
	}

	/* ---------- The MLC: a statement a month ---------- */

	/** Lines by the statement they are from, the month paid and the payee, and then by file. Lines that name no month are under ''. */
	private static function by_month( array $lines ) {
		$out = array();
		foreach ( $lines as $l ) {
			$r   = (array) ( $l['raw'] ?? array() );
			$who = (string) ( $r['payee_mlc_number'] ?? '' );
			$who = strtoupper( trim( '' !== $who ? $who : (string) ( $r['payee_name'] ?? '' ) ) );
			$out[ '' === (string) ( $l['month'] ?? '' ) ? '' : $l['month'] . '|' . $who ][ (string) ( $l['file'] ?? '' ) ][] = $l;
		}
		return $out;
	}

	/** The statement in $have that $k ("2025-05|PAYEE") is, or ''. A file that names no payee is the one of its month. */
	private static function same_month( array $have, $k ) {
		list( $m, $who ) = explode( '|', $k, 2 );
		foreach ( array_map( 'strval', array_keys( $have ) ) as $h ) {
			if ( $h === $k || ( '' !== $h && strtok( $h, '|' ) === $m && ( '' === $who || $m . '|' === $h ) ) ) {
				return $h;
			}
		}
		return '';
	}

	private static function total( array $lines ) {
		return (float) array_sum( array_column( $lines, 'amount' ) );
	}

	/** Two readings of one month's statement into the one to count: the same money, then the one with ISRCs, or the first; other money, then the second. */
	private static function better( array $a, array $b ) {
		if ( abs( self::total( $a ) - self::total( $b ) ) >= 0.005 ) {
			return $b;
		}
		return array_filter( array_column( $b, 'isrc' ) ) && ! array_filter( array_column( $a, 'isrc' ) ) ? $b : $a;
	}

	/**
	 * MLC lines, a month at a time. The MLC has given the same statement in two layouts, every detail and a line for each
	 * work, so a month counts once whatever file it is in, and loading one leaves the quarter's other months as they are.
	 * Lines that name no month cannot be told apart, so they and the months of their quarter replace each other.
	 */
	private static function load_mlc( array $lines ) {
		global $wpdb;
		$notes = array();
		$new   = array();
		foreach ( self::by_month( $lines ) as $k => $files ) {
			if ( '' === $k ) {
				$new[ $k ] = array_merge( ...array_values( $files ) );
				continue;
			}
			foreach ( $files as $ls ) {
				$at = self::same_month( $new, $k );
				$a  = '' === $at ? $ls : $new[ $at ];
				$at = '' === $at ? $k : $at;
				if ( abs( self::total( $a ) - self::total( $ls ) ) >= 0.005 ) {
					/* translators: 1: month, 2: file, 3: money, 4: file, 5: money */
					$notes[] = sprintf( __( 'Two MLC files say something else for %1$s: %2$s (%3$s) is used and %4$s (%5$s) is left out.', 'songpress' ), strtok( $k, '|' ), (string) ( $ls[0]['file'] ?? '' ), Songpress_Money::money( self::total( $ls ) ), (string) ( $a[0]['file'] ?? '' ), Songpress_Money::money( self::total( $a ) ) );
				}
				$new[ $at ] = self::better( $a, $ls );
			}
		}
		$qs  = array_values( array_unique( array_column( array_merge( ...array_values( $new ) ), 'quarter' ) ) );
		$all = $qs; // and the quarters that hold one of these months by a quarter chosen by hand
		foreach ( array_filter( array_keys( $new ) ) as $k ) {
			$all = array_merge( $all, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT quarter FROM ' . self::t() . " WHERE src = 'mlc' AND month = %s", strtok( $k, '|' ) ) ) ); // phpcs:ignore WordPress.DB
		}
		$all    = array_values( array_unique( $all ) );
		$whole  = array_column( $new[''] ?? array(), 'quarter', 'quarter' ); // quarters these lines replace whole
		$had    = array();
		$stay   = array();
		$joined = array();
		foreach ( $all as $q ) {
			$old       = self::lines( 'mlc', $q );
			$had[ $q ] = $old ? self::total( $old ) : (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . Songpress_Install::table( 'earnings' ) . " WHERE src = 'mlc' AND quarter = %s", $q ) ); // phpcs:ignore WordPress.DB
			foreach ( self::by_month( $old ) as $k => $files ) {
				$ls = array_merge( ...array_values( $files ) );
				if ( isset( $whole[ $q ] ) || ( '' === $k && in_array( $q, $qs, true ) ) ) {
					continue;
				}
				$at = '' === $k ? '' : self::same_month( $new, $k );
				if ( '' !== $at ) {
					$new[ $at ] = $q === $new[ $at ][0]['quarter'] ? self::better( $ls, $new[ $at ] ) : $new[ $at ];
					continue;
				}
				$stay   = array_merge( $stay, $ls );
				$joined = in_array( $q, $qs, true ) ? array_merge( $joined, array_map( 'strval', array_keys( $files ) ) ) : $joined;
			}
		}
		$put = array_merge( $stay, ...array_values( $new ) );
		self::keep( 'mlc', $put, $all );
		if ( class_exists( 'Songpress_Reconcile' ) ) {
			Songpress_Reconcile::keep_mlc( $put, $all ); // MLC song codes and ISWCs, for the duplicate check on Reconcile
		}
		$r = Songpress_Uploads::apply( 'mlc', $put, $all );
		foreach ( $all as $q ) {
			$is = self::total( array_filter( $put, function ( $l ) use ( $q ) { return $q === $l['quarter']; } ) );
			if ( $had[ $q ] - $is >= 0.005 ) {
				/* translators: 1: quarter, 2: money, 3: money */
				$notes[] = sprintf( __( 'MLC %1$s was %2$s before and is %3$s now.', 'songpress' ), $q, Songpress_Money::money( $had[ $q ] ), Songpress_Money::money( $is ) );
			}
		}
		$r['lines']  = count( $lines );
		$r['joined'] = array_values( array_unique( $joined ) );
		$r['notes']  = $notes;
		return $r;
	}

	/** What a load did besides counting dollars, as sentences with a space in front, or ''. */
	public static function load_note( array $other, array $joined, array $notes = array() ) {
		$o = '';
		if ( $joined ) {
			/* translators: %s: file names */
			$o .= ' ' . sprintf( __( 'Added to what these files gave for the same quarters before: %s.', 'songpress' ), implode( ', ', array_slice( $joined, 0, 8 ) ) . ( count( $joined ) > 8 ? ' …' : '' ) );
		}
		if ( $other ) {
			/* translators: %s: amounts with their currencies */
			$o .= ' ' . sprintf( __( 'In other currencies, kept apart on Reconcile until it arrives in US dollars: %s.', 'songpress' ), Songpress_Ccli_Unpaid::own( $other ) );
		}
		foreach ( $notes as $n ) {
			$o .= ' ' . $n;
		}
		return $o;
	}

	/** Kept lines in other currencies, CCLI's aside (see Songpress_Ccli_Unpaid): currency, quarter, song, number at CCLI, programme and territory, amount. */
	public static function other_lines() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT src, quarter, title, code, store, amount FROM ' . self::t() . " WHERE src NOT IN ('distrokid','mlc','ascap','ccli') ORDER BY src, quarter, store, title" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( preg_match( self::OTHER, $r->src, $m ) && 'ccli' !== $m[1] ) {
				$out[] = array( strtoupper( $m[2] ), (string) $r->quarter, (string) $r->title, (string) $r->code, (string) $r->store, (float) $r->amount );
			}
		}
		return $out;
	}

	/**
	 * Rebuild the money from the stored lines: each source's quarters are applied again, as if every statement were
	 * uploaded again. Returns lines and quarters per source.
	 */
	public static function rebuild() {
		global $wpdb;
		$res = array();
		Songpress_Uploads::$quiet = true;
		foreach ( array_keys( Songpress_Uploads::STATEMENTS ) as $src ) {
			$qs = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT quarter FROM ' . self::t() . ' WHERE src = %s ORDER BY quarter', $src ) ); // phpcs:ignore WordPress.DB
			foreach ( 'ccli' === $src ? Songpress_Ccli_Unpaid::quarters() : $qs as $q ) {
				$lines = self::counted( $src, $q );
				if ( ! $lines ) {
					continue;
				}
				Songpress_Uploads::apply( $src, $lines );
				if ( 'mlc' === $src && class_exists( 'Songpress_Reconcile' ) ) {
					Songpress_Reconcile::keep_mlc( $lines );
				}
				$res[ $src ]['lines']    = ( $res[ $src ]['lines'] ?? 0 ) + count( $lines );
				$res[ $src ]['quarters'] = ( $res[ $src ]['quarters'] ?? 0 ) + 1;
			}
		}
		Songpress_Uploads::$quiet = false;
		return $res;
	}
}
