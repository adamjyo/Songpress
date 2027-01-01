<?php
/**
 * Reconcile runs in steps with a progress bar (Adam, 2026-12-15: "this really needs some sort of progress display").
 * Loading statements, Rebuild from kept statements and Reconcile everything each become a job of small steps (one
 * source quarter at a time, then each check), driven from the page through admin-ajax.php. The job and the lines it
 * loads live in SongPress's private folder until it ends. Without JavaScript the old one-request forms still work.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Reconcile_Job {

	const OPT = 'songpress_rc_job';

	public static function init() {
		add_action( 'wp_ajax_songpress_rc_load', array( __CLASS__, 'ajax_load' ) );
		add_action( 'wp_ajax_songpress_rc_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_songpress_rc_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_songpress_rc_stage', array( __CLASS__, 'ajax_stage' ) );
		add_action( 'wp_ajax_songpress_rc_plan', array( __CLASS__, 'ajax_plan' ) );
		add_action( 'wp_ajax_songpress_rc_kept', array( __CLASS__, 'ajax_kept' ) );
		add_action( 'wp_ajax_songpress_rc_kept_file', array( __CLASS__, 'ajax_kept_file' ) );
	}

	private static function dir() {
		$base = Songpress_Import::private_dir();
		if ( '' === $base ) {
			return '';
		}
		$d = $base . '/rc-job';
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		return $d;
	}

	private static function guard( $nonce ) {
		if ( ! check_ajax_referer( $nonce, '_wpnonce', false ) || ! Songpress_Caps::can( 'money' ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'Not allowed. Reload the page and try again.', 'songpress' ) ) );
		}
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_raise_memory_limit( 'admin' );
	}

	/** A fresh job: clears the last one's files. */
	private static function begin( $kind, array $steps, array $extra = array() ) {
		$d = self::dir();
		foreach ( (array) glob( $d . '/*.json' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$job = array_merge( array( 'kind' => $kind, 'steps' => $steps, 'i' => 0, 'at' => gmdate( 'Y-m-d H:i:s' ), 'tot' => array(), 'skip' => array() ), $extra );
		update_option( self::OPT, $job, false );
		return $job;
	}

	/** Steps shared by Rebuild and Reconcile: the checks, in order. */
	private static function check_steps() {
		return array(
			array( 't' => 'fix', 'label' => __( 'Moving DistroKid lines to the work holding their ISRC', 'songpress' ) ),
			array( 't' => 'misc', 'label' => __( 'Moving songwriter money for other titles to Misc income', 'songpress' ) ),
			array( 't' => 'merge', 'label' => __( 'Merging leftover versions into their release', 'songpress' ) ),
			array( 't' => 'fix2', 'label' => __( 'Checking ISRCs once more', 'songpress' ) ),
		);
	}

	const STAGE = 'songpress_rc_stage';

	/** Append lines to a staged file, one JSON line each. */
	private static function append( $file, array $lines ) {
		$fh = fopen( self::dir() . '/' . $file, 'a' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $lines as $l ) {
			fwrite( $fh, wp_json_encode( $l ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Read a staged file: .jsonl (one line each) or .json (one list). */
	private static function read( $file ) {
		$p = self::dir() . '/' . basename( $file );
		if ( ! is_readable( $p ) ) {
			return array();
		}
		if ( '.jsonl' === substr( $file, -6 ) ) {
			$out = array();
			$fh  = fopen( $p, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			while ( false !== ( $ln = fgets( $fh ) ) ) {
				$j = json_decode( $ln, true );
				if ( is_array( $j ) ) {
					$out[] = $j;
				}
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $out;
		}
		$j = json_decode( (string) file_get_contents( $p ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $j ) ? $j : array();
	}

	/**
	 * A folder, a few files per request: each file is told apart by its columns and name, read, and its lines staged
	 * by source and quarter. first=1 starts over. Returns what each file was taken to be.
	 */
	public static function ajax_stage() {
		self::guard( 'songpress_rc_start' );
		if ( ! empty( $_POST['first'] ) ) {
			self::clear();
			update_option( self::STAGE, array( 'files' => array() ), false );
		}
		$st    = get_option( self::STAGE, array( 'files' => array() ) );
		$seen  = isset( $st['seen'] ) && is_array( $st['seen'] ) ? $st['seen'] : array(); // ASCAP and CCLI statements read so far, so a copy counts once
		$texts = Songpress_Uploads::posted_texts();
		$fin   = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps  = isset( $fin['tmp_name'] ) ? (array) $fin['tmp_name'] : array();
		$nms   = isset( $fin['name'] ) ? (array) $fin['name'] : array();
		$paths = isset( $_POST['paths'] ) ? (array) json_decode( wp_unslash( (string) $_POST['paths'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$out   = array();
		$known = isset( $_POST['not_needed'] ) ? (array) json_decode( wp_unslash( (string) $_POST['not_needed'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_filter( $known, 'is_string' ) as $full ) { // files of a CCLI payout package that the page did not even send
			$what = Songpress_Ccli_Statement::not_needed( $full );
			if ( '' !== $what ) {
				$out[] = array( sanitize_text_field( $full ), 'CCLI ' . $what, Songpress_Uploads::not_needed_text() );
			}
		}
		$out    = array_merge( $out, self::activities() );
		$unsent = isset( $_POST['unsent'] ) ? (array) json_decode( wp_unslash( (string) $_POST['unsent'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_filter( $unsent, 'is_array' ) as $u ) { // files in the folder that the page could not send
			if ( isset( $u[0], $u[1] ) && is_string( $u[0] ) ) {
				$out[] = array( sanitize_text_field( $u[0] ), '', 'big' === $u[1] ? sprintf( /* translators: %s: size */ __( 'too big: this server takes up to %s in one upload', 'songpress' ), size_format( wp_max_upload_size() ) ) : __( 'SongPress reads CSV, TSV, TXT and PDF files. Save this one as CSV and load it again', 'songpress' ), 1 );
			}
		}
		foreach ( $tmps as $i => $tmp ) {
			$name  = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			$full  = sanitize_text_field( (string) ( $paths[ $i ] ?? $name ) );
			$out[] = '' === (string) $tmp || ! is_uploaded_file( $tmp ) ? array( $full, '', __( 'not received', 'songpress' ), 1 ) : self::stage_file( $full, $name, $tmp, $texts[ $i ] ?? '', $seen );
		}
		$st['seen']  = $seen;
		$st['files'] = array_merge( (array) $st['files'], $out );
		self::tell( $out );
		update_option( self::STAGE, $st, false );
		wp_send_json( array( 'ok' => true, 'files' => $out ) );
	}

	/** The Account Activities in this upload. The page read them and sent only the regions, days and amounts, not the files. */
	public static function activities() {
		$in  = isset( $_POST['activity'] ) ? (array) json_decode( wp_unslash( (string) $_POST['activity'] ), true ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked by guard(); only parsed
		$out = array();
		foreach ( $in as $a ) {
			if ( isset( $a[0], $a[1] ) && is_string( $a[0] ) && is_string( $a[1] ) ) {
				$out[] = array( sanitize_text_field( $a[0] ), 'CCLI Account Activity', Songpress_Ccli_Unpaid::keep_activity( $a[1] ) ? Songpress_Uploads::activity_text() : Songpress_Uploads::not_needed_text() );
			}
		}
		return $out;
	}

	/**
	 * One file: told apart, read, and its lines staged. Returns a report row: file, taken as, result, 1 when it could not
	 * be used, and 1 when something of it waits to be saved. $kept: the file is a copy SongPress kept from an earlier upload, so only ASCAP and CCLI statements that
	 * are not loaded yet are read (a file of the other sources would replace its quarter), and it is not copied again.
	 */
	public static function stage_file( $full, $name, $path, $pdf_text, array &$seen, $kept = false ) {
		$kinds = Songpress_Reconcile::kinds();
		$text  = '';
		$what  = Songpress_Ccli_Statement::not_needed( $full );
		if ( '' === $what ) {
			$text = ! preg_match( '/\.pdf$/i', $name ) ? (string) file_get_contents( $path ) : ( '' !== trim( (string) $pdf_text ) ? (string) $pdf_text : Songpress_Uploads::pdf_text( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$what = Songpress_Ccli_Statement::not_needed( $full, $text );
		}
		if ( '' !== $what ) {
			return array( $full, 'CCLI ' . $what, Songpress_Uploads::not_needed_text() );
		}
		$kind = Songpress_Reconcile::detect( $full, $text );
		$adds = in_array( $kind, Songpress_Statements::ADD, true );
		if ( $kept && '' !== $kind && ! $adds ) {
			return array( $full, $kinds[ $kind ], __( 'load this one again from its folder: its quarter would replace what is loaded now', 'songpress' ), 1 );
		}
		if ( '' === $kind ) {
			$safe = $kept || '' !== Songpress_Statements::keep_file( Songpress_Statements::UNKNOWN, str_replace( array( '/', '\\' ), '__', $full ), $path ); // its folders stay in the name: they can say what it is
			return array( $full, '', __( 'could not tell what this is: skipped', 'songpress' ) . ( $safe ? __( ', but kept, so a later version can read it', 'songpress' ) : '' ), 1 );
		}
		if ( ! $adds ) {
			Songpress_Statements::keep_file( $kind, $name, $path );
		}
		if ( '_works' === substr( $kind, -6 ) ) {
			$fn   = array( 'ascap_works' => 'ascap_rows', 'mlc_works' => 'mlc_rows', 'ccli_works' => 'ccli_rows' )[ $kind ];
			$rows = Songpress_Reconcile::$fn( $text );
			foreach ( $rows as $n => $r ) {
				$rows[ $n ]['file'] = $name;
			}
			self::append( 'w-' . $kind . '.jsonl', $rows );
			$row = array( $full, $kinds[ $kind ], sprintf( /* translators: %d: rows */ __( '%d works', 'songpress' ), count( $rows ) ) );
			return $rows ? array_merge( $row, array( 0, 1 ) ) : array_merge( $row, array( 1 ) );
		}
		$q   = Songpress_Reconcile::quarter_in_name( $full );
		$got = Songpress_Uploads::statement_file( $kind, $name, $path, $q, $text );
		if ( $kept && ! $got && ! Songpress_Uploads::$fine && Songpress_Uploads::statement_file( $kind, $name, $path, '2000-Q1', $text ) ) {
			return array( $full, $kinds[ $kind ], __( 'its quarter is not in the file or its name, and the folder it came from is not known: load this one again from its folder', 'songpress' ), 1 );
		}
		if ( $kept && is_array( $got ) && Songpress_Statements::is_loaded( $kind, $got, $name ) ) {
			return array( $full, $kinds[ $kind ], __( 'already loaded, left as it is', 'songpress' ) );
		}
		if ( is_array( $got ) && $got ) {
			$seen[ $kind ] = $seen[ $kind ] ?? array();
			$got           = Songpress_Statements::from_file( $kind, $got, $name, $seen[ $kind ] );
		}
		if ( $adds && ! $kept && ! ( is_string( $got ) && Songpress_Uploads::$fine ) ) {
			Songpress_Statements::keep_file( $kind, $name, $path ); // also when it could not be read, so a later version can; a second copy is not kept
		}
		if ( is_string( $got ) || ! $got ) {
			$row = array( $full, $kinds[ $kind ], is_string( $got ) ? $got : ( Songpress_Uploads::$fine ? __( 'no songs were paid on this statement', 'songpress' ) : __( 'no statement lines found', 'songpress' ) ) );
			if ( ! Songpress_Uploads::$fine ) {
				$row[] = 1;
			}
			return $row;
		}
		$byq = array();
		foreach ( $got as $l ) {
			$byq[ $l['quarter'] ][] = $l;
		}
		foreach ( $byq as $quarter => $lines ) {
			self::append( 's-' . $kind . '-' . $quarter . '.jsonl', $lines );
		}
		/* translators: 1: lines, 2: quarters */
		return array( $full, $kinds[ $kind ], sprintf( __( '%1$d lines, %2$s', 'songpress' ), count( $got ), implode( ', ', array_keys( $byq ) ) ) . ( '' !== Songpress_Uploads::$said ? '. ' . Songpress_Uploads::$said : ( $adds ? ', ' . Songpress_Money::money( (float) array_sum( array_column( $got, 'amount' ) ) ) : '' ) ) . ( '' !== Songpress_Uploads::$note ? '; ' . Songpress_Uploads::$note : '' ), 0, 1 );
	}

	/** Files with nothing to save are known now, so the warning about unread files is right even if the page is closed; the others are when their money is in. */
	private static function tell( array $rows ) {
		Songpress_Unread::note( array_filter( $rows, function ( $r ) { return empty( $r[4] ); } ) );
	}

	/** A folder with nothing in it to save ends here; a run ends in finish(). */
	private static function report( array $rows ) {
		Songpress_Unread::note( $rows ); // first: on its first use it still reads the last folder's list
		update_option( 'songpress_rc_folder_report', array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'files' => $rows ), false );
		delete_option( self::STAGE );
	}

	/**
	 * The statement files already on the server, a few per request, staged like a folder. Nothing is saved: the page shows
	 * what was found and the person starts the run (ajax_plan). files: their places from Songpress_Statements::kept_files().
	 */
	public static function ajax_kept() {
		self::guard( 'songpress_rc_start' );
		$all = Songpress_Statements::kept_files();
		$out = array();
		$st  = get_option( self::STAGE, array( 'files' => array() ) );
		if ( ! empty( $_POST['first'] ) ) {
			self::clear();
			$st = array( 'files' => array() );
			foreach ( $all as $k ) {
				if ( $k['older'] ) {
					$out[] = array( $k['name'], '', __( 'an older file with the same name as a newer one: not used. If it is another statement, load it by itself', 'songpress' ), 1 );
				}
			}
		}
		$seen  = isset( $st['seen'] ) && is_array( $st['seen'] ) ? $st['seen'] : array();
		$texts = Songpress_Uploads::posted_texts();
		$want  = isset( $_POST['files'] ) ? (array) json_decode( wp_unslash( (string) $_POST['files'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only looked up in the list
		foreach ( $want as $i => $at ) {
			if ( is_string( $at ) && isset( $all[ $at ] ) && ! $all[ $at ]['older'] ) {
				$out[] = self::stage_file( str_replace( '__', '/', $all[ $at ]['name'] ), $all[ $at ]['name'], $all[ $at ]['path'], $texts[ $i ] ?? '', $seen, true );
			}
		}
		$st['seen']  = $seen;
		$st['files'] = array_merge( (array) $st['files'], $out );
		self::tell( $out );
		update_option( self::STAGE, $st, false );
		wp_send_json( array( 'ok' => true, 'files' => $out, 'ready' => count( (array) glob( self::dir() . '/s-*.jsonl' ) ) ) );
	}

	/** One kept PDF, for the page to read its words. */
	public static function ajax_kept_file() {
		self::guard( 'songpress_rc_start' );
		$all = Songpress_Statements::kept_files();
		$at  = isset( $_POST['file'] ) ? wp_unslash( (string) $_POST['file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only looked up in the list
		if ( ! isset( $all[ $at ] ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'That file is not there any more.', 'songpress' ) ) );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $all[ $at ]['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Forget what was staged or planned. */
	private static function clear() {
		foreach ( (array) glob( self::dir() . '/*.json*' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		delete_option( self::OPT );
	}

	/** After the last files: plan the run. Works lists that fix codes first, then statements, then the checks. */
	public static function ajax_plan() {
		self::guard( 'songpress_rc_start' );
		$d     = self::dir();
		$kinds = Songpress_Reconcile::kinds();
		$steps = array( array( 't' => 'backup', 'label' => __( 'Taking a backup', 'songpress' ) ) );
		foreach ( array( 'ascap_works', 'ccli_works' ) as $k ) {
			if ( is_file( $d . '/w-' . $k . '.jsonl' ) ) {
				/* translators: %s: kind */
				$steps[] = array( 't' => $k, 'file' => 'w-' . $k . '.jsonl', 'label' => sprintf( __( 'Fixing codes from the %s', 'songpress' ), $kinds[ $k ] ) );
			}
		}
		$sf = (array) glob( $d . '/s-*.jsonl' );
		sort( $sf );
		foreach ( $sf as $f ) {
			if ( ! preg_match( '/^s-([a-z]+)-(\d{4}-Q\d)\.jsonl$/', basename( $f ), $m ) ) {
				continue;
			}
			$n = 0;
			$fh = fopen( $f, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			while ( false !== fgets( $fh ) ) {
				++$n;
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			/* translators: 1: source, 2: quarter, 3: lines */
			$steps[] = array( 't' => 'apply', 'src' => $m[1], 'q' => $m[2], 'file' => basename( $f ), 'label' => sprintf( __( 'Saving %1$s %2$s (%3$s lines)', 'songpress' ), Songpress_Uploads::STATEMENTS[ $m[1] ][0] ?? $m[1], $m[2], number_format_i18n( $n ) ) );
		}
		if ( is_file( $d . '/w-mlc_works.jsonl' ) ) {
			$steps[] = array( 't' => 'mlc_works', 'file' => 'w-mlc_works.jsonl', 'label' => __( 'Reading the MLC works list', 'songpress' ) );
		}
		if ( 1 === count( $steps ) ) {
			self::report( (array) ( get_option( self::STAGE, array() )['files'] ?? array() ) );
			Songpress_Ccli_Unpaid::settle();
			$seen = in_array( 'CCLI Account Activity', array_column( (array) ( get_option( self::STAGE, array() )['files'] ?? array() ), 1 ), true );
			wp_send_json( array( 'ok' => false, 'error' => $seen ? __( 'Read which regions CCLI has paid. The folder has no statements with songs in it.', 'songpress' ) : __( 'None of the files could be used.', 'songpress' ) ) );
		}
		$steps = array_merge( $steps, self::check_steps() );
		$st    = get_option( self::STAGE, array( 'files' => array() ) );
		$keep  = array();
		foreach ( (array) glob( $d . '/*.jsonl' ) as $f ) {
			$keep[] = basename( $f );
		}
		self::begin( 'folder', $steps, array( 'files' => count( (array) $st['files'] ), 'report' => (array) $st['files'] ) );
		wp_send_json( array( 'ok' => true, 'total' => count( $steps ), 'label' => $steps[0]['label'] ) );
	}

	/** Upload: read every file, group its lines by quarter, save them, then return the steps. */
	public static function ajax_load() {
		self::guard( 'songpress_statement' );
		$src = isset( $_POST['src'] ) ? sanitize_key( wp_unslash( $_POST['src'] ) ) : '';
		if ( ! isset( Songpress_Uploads::STATEMENTS[ $src ] ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'Choose which statement this is.', 'songpress' ) ) );
		}
		$qin = isset( $_POST['quarter'] ) ? sanitize_text_field( wp_unslash( $_POST['quarter'] ) ) : '';
		$q   = Songpress_Money::quarter( $qin );
		if ( '' !== $qin && '' === $q ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'Write the quarter like 2026 Q2.', 'songpress' ) ) );
		}
		$fin  = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps = isset( $fin['tmp_name'] ) ? (array) $fin['tmp_name'] : array();
		$nms  = isset( $fin['name'] ) ? (array) $fin['name'] : array();
		$byq  = array();
		$skip = array();
		$look = array();
		$seen = array();
		$text = Songpress_Uploads::posted_texts();
		$nf   = 0;
		$rows = array();
		foreach ( $tmps as $i => $tmp ) {
			if ( '' === (string) $tmp || ! is_uploaded_file( $tmp ) ) {
				if ( '' !== (string) ( $nms[ $i ] ?? '' ) ) {
					$rows[] = array( sanitize_file_name( wp_unslash( (string) $nms[ $i ] ) ), '', __( 'not received', 'songpress' ), 1 );
				}
				continue;
			}
			++$nf;
			$name = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			$got  = Songpress_Uploads::statement_file( $src, $name, $tmp, $q, $text[ $i ] ?? '' );
			$got  = is_array( $got ) && $got ? Songpress_Statements::from_file( $src, $got, $name, $seen ) : $got;
			if ( '' !== Songpress_Uploads::$note ) {
				$look[] = $name . ': ' . Songpress_Uploads::$note;
			}
			if ( is_string( $got ) || ! $got ) {
				$skip[] = Songpress_Unread::skipped( $rows, $src, $name, $tmp, $got );
				continue;
			}
			$rows[] = array( $name, $src, '', 0, 1 );
			Songpress_Statements::keep_file( $src, $name, $tmp );
			foreach ( $got as $l ) {
				$byq[ $l['quarter'] ][] = $l;
			}
		}
		self::activities();
		self::tell( $rows );
		if ( ! $nf ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'No file was received. The files may be bigger than this server takes in one upload.', 'songpress' ) ) );
		}
		if ( ! $byq ) {
			Songpress_Ccli_Unpaid::settle();
			wp_send_json( array( 'ok' => false, 'error' => __( 'No statement lines were found.', 'songpress' ) . ' ' . implode( '; ', $skip ) ) );
		}
		ksort( $byq );
		$label = Songpress_Uploads::STATEMENTS[ $src ][0];
		$steps = array();
		$job   = self::begin( 'load', array(), array( 'src' => $src, 'files' => $nf, 'skip' => $skip, 'look' => $look, 'report' => $rows ) );
		$d     = self::dir();
		$n     = 0;
		foreach ( $byq as $qq => $lines ) {
			file_put_contents( $d . '/q' . $n . '.json', wp_json_encode( $lines ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			/* translators: 1: source, 2: quarter, 3: lines */
			$steps[] = array( 't' => 'apply', 'src' => $src, 'q' => $qq, 'file' => 'q' . $n . '.json', 'label' => sprintf( __( 'Saving %1$s %2$s (%3$s lines)', 'songpress' ), $label, $qq, number_format_i18n( count( $lines ) ) ) );
			++$n;
		}
		if ( 'distrokid' === $src ) {
			$steps[] = array( 't' => 'fix', 'label' => __( 'Moving DistroKid lines to the work holding their ISRC', 'songpress' ) );
		}
		$job['steps'] = $steps;
		update_option( self::OPT, $job, false );
		wp_send_json( array( 'ok' => true, 'total' => count( $steps ), 'label' => $steps[0]['label'] ) );
	}

	/** Rebuild or Reconcile: plan the steps. */
	public static function ajax_start() {
		self::guard( 'songpress_rc_start' );
		$kind  = isset( $_POST['kind'] ) && 'rebuild' === $_POST['kind'] ? 'rebuild' : 'reconcile';
		$steps = array( array( 't' => 'backup', 'label' => __( 'Taking a backup', 'songpress' ) ) );
		if ( 'rebuild' === $kind ) {
			global $wpdb;
			$t = Songpress_Install::table( 'statement_lines' );
			foreach ( (array) $wpdb->get_results( "SELECT src, quarter, COUNT(*) AS n FROM {$t} GROUP BY src, quarter ORDER BY src, quarter" ) as $r ) { // phpcs:ignore WordPress.DB
				if ( ! isset( Songpress_Uploads::STATEMENTS[ $r->src ] ) ) { // the ASCAP works list is kept here too, but is not money
					continue;
				}
				$label   = Songpress_Uploads::STATEMENTS[ $r->src ][0] ?? $r->src;
				/* translators: 1: source, 2: quarter, 3: lines */
				$steps[] = array( 't' => 'apply', 'src' => $r->src, 'q' => $r->quarter, 'file' => '', 'label' => sprintf( __( 'Redoing %1$s %2$s (%3$s lines)', 'songpress' ), $label, $r->quarter, number_format_i18n( (int) $r->n ) ) );
			}
		}
		$steps = array_merge( $steps, self::check_steps() );
		self::begin( $kind, $steps );
		wp_send_json( array( 'ok' => true, 'total' => count( $steps ), 'label' => $steps[0]['label'] ) );
	}

	/** Run the next step. */
	public static function ajax_step() {
		self::guard( 'songpress_rc_step' );
		$job = get_option( self::OPT );
		if ( ! is_array( $job ) || empty( $job['steps'] ) ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'Nothing is running.', 'songpress' ) ) );
		}
		$i = (int) $job['i'];
		if ( $i < count( $job['steps'] ) ) {
			try {
				$job = self::run_step( $job, $job['steps'][ $i ] );
			} catch ( \Throwable $e ) {
				wp_send_json( array( 'ok' => false, 'error' => sprintf( /* translators: 1: step, 2: error */ __( '%1$s stopped: %2$s', 'songpress' ), $job['steps'][ $i ]['label'], $e->getMessage() ) ) );
			}
			$job['i'] = $i + 1;
			update_option( self::OPT, $job, false );
		}
		$n = count( $job['steps'] );
		if ( $job['i'] < $n ) {
			wp_send_json( array( 'ok' => true, 'go' => true, 'done' => (int) $job['i'], 'total' => $n, 'label' => $job['steps'][ $job['i'] ]['label'] ) );
		}
		$msg = self::finish( $job );
		wp_send_json( array( 'ok' => true, 'go' => false, 'done' => $n, 'total' => $n, 'msg' => $msg ) );
	}

	/** One step. Returns the job with its totals updated. */
	public static function run_step( array $job, array $s ) {
		$tot = &$job['tot'];
		switch ( $s['t'] ) {
			case 'backup':
				if ( class_exists( 'Songpress_Backup' ) ) {
					Songpress_Backup::snapshot( 'rebuild' === $job['kind'] ? 'before rebuilding money from stored statements' : 'before reconcile' );
				}
				break;
			case 'apply':
				if ( '' !== $s['file'] ) {
					$lines = self::read( $s['file'] );
				} else {
					$lines = Songpress_Statements::counted( $s['src'], $s['q'] );
				}
				$lines = is_array( $lines ) ? $lines : array();
				if ( ! $lines ) {
					break;
				}
				Songpress_Uploads::$quiet = true;
				$r                        = '' !== $s['file'] ? Songpress_Statements::load( $s['src'], $lines ) : Songpress_Uploads::apply( $s['src'], $lines );
				Songpress_Uploads::$quiet = false;
				foreach ( $r['other'] ?? array() as $c => $a ) {
					$tot['other'][ $c ] = ( $tot['other'][ $c ] ?? 0 ) + $a;
				}
				$tot['joined'] = array_values( array_unique( array_merge( $tot['joined'] ?? array(), $r['joined'] ?? array() ) ) );
				$tot['notes']  = array_merge( $tot['notes'] ?? array(), $r['notes'] ?? array() );
				if ( 'mlc' === $s['src'] && '' === $s['file'] ) { // a load does this itself
					Songpress_Reconcile::keep_mlc( $lines );
				}
				foreach ( array( 'lines', 'unmatched', 'unmatched_amount', 'misc' ) as $k ) {
					$tot[ $k ] = ( $tot[ $k ] ?? 0 ) + ( $r[ $k ] ?? 0 );
				}
				$tot['quarters'][] = $s['q'];
				break;
			case 'fix':
			case 'fix2':
				$a                = Songpress_Isrc::fix_all();
				$tot['moved']     = ( $tot['moved'] ?? 0 ) + (int) ( $a['moved_lines'] ?? 0 );
				$tot['moved_amt'] = ( $tot['moved_amt'] ?? 0 ) + (float) ( $a['moved_amount'] ?? 0 );
				$tot['learned']   = ( $tot['learned'] ?? 0 ) + count( (array) ( $a['learned'] ?? array() ) );
				break;
			case 'ascap_works':
				$rows = self::read( $s['file'] );
				Songpress_Statements::keep( 'ascap_works', $rows );
				$a                   = Songpress_Reconcile::apply_ascap( $rows );
				$tot['iswc_set']     = count( $a['set'] );
				$tot['iswc_changed'] = count( $a['changed'] );
				break;
			case 'ccli_works':
				$rows                = self::read( $s['file'] );
				Songpress_Statements::keep( 'ccli_works', $rows );
				$c                   = Songpress_Reconcile::apply_ccli( $rows );
				$tot['ccli_set']     = count( $c['set'] );
				$tot['ccli_changed'] = count( $c['changed'] );
				break;
			case 'mlc_works':
				$rows = self::read( $s['file'] );
				Songpress_Statements::keep( 'mlc_works', $rows );
				Songpress_Reconcile::keep_mlc( $rows );
				break;
			case 'misc':
				$tot['misc_out'] = (float) Songpress_Isrc::misc_out();
				break;
			case 'merge':
				$tot['merged'] = (int) Songpress_Songs::merge_leftovers();
				break;
		}
		unset( $tot );
		return $job;
	}

	/** The job is over: write down the result, clear the files, say what happened. */
	private static function finish( array $job ) {
		$t = $job['tot'];
		foreach ( (array) glob( self::dir() . '/*.json*' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		delete_option( self::OPT );
		Songpress_Ccli_Unpaid::settle( 'rebuild' === $job['kind'] );
		if ( 'load' === $job['kind'] ) {
			$qs  = array_values( array_unique( (array) ( $t['quarters'] ?? array() ) ) );
			$msg = sprintf( /* translators: 1: lines, 2: files, 3: quarters, 4: unmatched lines, 5: their money */ __( 'Read %1$d lines from %2$d files for %3$s. %4$d lines had no matching song (%5$s).', 'songpress' ), (int) ( $t['lines'] ?? 0 ), (int) $job['files'], implode( ', ', $qs ), (int) ( $t['unmatched'] ?? 0 ), Songpress_Money::money( (float) ( $t['unmatched_amount'] ?? 0 ) ) );
			if ( ! empty( $t['misc'] ) ) {
				$msg .= ' ' . sprintf( /* translators: %s: money */ __( '%s went to Misc income.', 'songpress' ), Songpress_Money::money( (float) $t['misc'] ) );
			}
			$msg .= Songpress_Statements::load_note( $t['other'] ?? array(), $t['joined'] ?? array(), $t['notes'] ?? array() );
			Songpress_Unread::note( (array) ( $job['report'] ?? array() ) );
			if ( $job['skip'] ) {
				$msg .= ' ' . __( 'Skipped:', 'songpress' ) . ' ' . implode( '; ', $job['skip'] ) . '.';
			}
			if ( ! empty( $job['look'] ) ) {
				$msg .= ' ' . implode( '; ', $job['look'] ) . '.';
			}
			return $msg;
		}
		$r = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'moved' => (int) ( $t['moved'] ?? 0 ), 'moved_amt' => (float) ( $t['moved_amt'] ?? 0 ), 'learned' => (int) ( $t['learned'] ?? 0 ), 'misc' => (float) ( $t['misc_out'] ?? 0 ), 'merged' => (int) ( $t['merged'] ?? 0 ) );
		update_option( Songpress_Reconcile::LAST, $r, false );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'money', 'rebuild' === $job['kind'] ? 'Rebuild and reconcile' : 'Reconcile', '', array( 'lines moved' => $r['moved'], 'ISRCs added' => $r['learned'], 'to Misc' => round( $r['misc'], 2 ), 'versions merged' => $r['merged'] ) );
		}
		if ( 'folder' === $job['kind'] ) {
			self::report( (array) $job['report'] );
			$bad = count( array_filter( (array) $job['report'], function ( $f ) { return ! empty( $f[3] ); } ) );
			return sprintf( /* translators: 1: files, 2: lines, 3: ISWCs, 4: CCLI numbers */ __( 'Loaded %1$d files, %2$d statement lines. %3$d ISWCs and %4$d CCLI numbers added or corrected. Reconcile finished. The list of files and what each was taken for is below.', 'songpress' ), (int) $job['files'], (int) ( $t['lines'] ?? 0 ), (int) ( $t['iswc_set'] ?? 0 ) + (int) ( $t['iswc_changed'] ?? 0 ), (int) ( $t['ccli_set'] ?? 0 ) + (int) ( $t['ccli_changed'] ?? 0 ) )
				. Songpress_Statements::load_note( $t['other'] ?? array(), $t['joined'] ?? array(), $t['notes'] ?? array() )
				/* translators: %d: files */
				. ( $bad ? ' ' . sprintf( _n( '%d file could not be read: see above.', '%d files could not be read: see above.', $bad, 'songpress' ), $bad ) : '' );
		}
		$pre = 'rebuild' === $job['kind'] ? sprintf( /* translators: %d: lines */ __( 'Redid the money from %d kept statement lines.', 'songpress' ), (int) ( $t['lines'] ?? 0 ) ) . ' ' : '';
		return $pre . __( 'Reconcile finished.', 'songpress' );
	}
}
