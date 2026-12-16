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
		$nf   = 0;
		foreach ( $tmps as $i => $tmp ) {
			if ( '' === (string) $tmp || ! is_uploaded_file( $tmp ) ) {
				continue;
			}
			++$nf;
			$name = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			$got  = Songpress_Uploads::statement_file( $src, $name, $tmp, $q );
			if ( is_string( $got ) || ! $got ) {
				$skip[] = $name . ': ' . ( is_string( $got ) ? $got : __( 'no statement lines found', 'songpress' ) );
				continue;
			}
			Songpress_Statements::keep_file( $src, $name, $tmp );
			foreach ( $got as $n => $l ) {
				$l['file']               = $name;
				$l['line']               = $n + 1;
				$byq[ $l['quarter'] ][] = $l;
			}
		}
		if ( ! $nf ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'No file was received. The files may be bigger than this server takes in one upload.', 'songpress' ) ) );
		}
		if ( ! $byq ) {
			wp_send_json( array( 'ok' => false, 'error' => __( 'No statement lines were found.', 'songpress' ) . ' ' . implode( '; ', $skip ) ) );
		}
		ksort( $byq );
		$label = Songpress_Uploads::STATEMENTS[ $src ][0];
		$steps = array();
		$job   = self::begin( 'load', array(), array( 'src' => $src, 'files' => $nf, 'skip' => $skip ) );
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
					$lines = json_decode( (string) file_get_contents( self::dir() . '/' . $s['file'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				} else {
					$lines = Songpress_Statements::lines( $s['src'], $s['q'] );
				}
				$lines = is_array( $lines ) ? $lines : array();
				if ( ! $lines ) {
					break;
				}
				Songpress_Uploads::$quiet = true;
				$r                        = Songpress_Uploads::apply( $s['src'], $lines );
				Songpress_Uploads::$quiet = false;
				if ( '' !== $s['file'] ) {
					Songpress_Statements::keep( $s['src'], $lines );
				}
				if ( 'mlc' === $s['src'] ) {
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
		foreach ( (array) glob( self::dir() . '/*.json' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		delete_option( self::OPT );
		if ( 'load' === $job['kind'] ) {
			$qs  = array_values( array_unique( (array) ( $t['quarters'] ?? array() ) ) );
			$msg = sprintf( /* translators: 1: lines, 2: files, 3: quarters, 4: unmatched lines, 5: their money */ __( 'Read %1$d lines from %2$d files for %3$s. %4$d lines had no matching song (%5$s).', 'songpress' ), (int) ( $t['lines'] ?? 0 ), (int) $job['files'], implode( ', ', $qs ), (int) ( $t['unmatched'] ?? 0 ), Songpress_Money::money( (float) ( $t['unmatched_amount'] ?? 0 ) ) );
			if ( ! empty( $t['misc'] ) ) {
				$msg .= ' ' . sprintf( /* translators: %s: money */ __( '%s went to Misc income.', 'songpress' ), Songpress_Money::money( (float) $t['misc'] ) );
			}
			if ( $job['skip'] ) {
				$msg .= ' ' . __( 'Skipped:', 'songpress' ) . ' ' . implode( '; ', $job['skip'] );
			}
			return $msg;
		}
		$r = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'moved' => (int) ( $t['moved'] ?? 0 ), 'moved_amt' => (float) ( $t['moved_amt'] ?? 0 ), 'learned' => (int) ( $t['learned'] ?? 0 ), 'misc' => (float) ( $t['misc_out'] ?? 0 ), 'merged' => (int) ( $t['merged'] ?? 0 ) );
		update_option( Songpress_Reconcile::LAST, $r, false );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'money', 'rebuild' === $job['kind'] ? 'Rebuild and reconcile' : 'Reconcile', '', array( 'lines moved' => $r['moved'], 'ISRCs added' => $r['learned'], 'to Misc' => round( $r['misc'], 2 ), 'versions merged' => $r['merged'] ) );
		}
		$pre = 'rebuild' === $job['kind'] ? sprintf( /* translators: %d: lines */ __( 'Redid the money from %d kept statement lines.', 'songpress' ), (int) ( $t['lines'] ?? 0 ) ) . ' ' : '';
		return $pre . __( 'Reconcile finished.', 'songpress' );
	}
}
