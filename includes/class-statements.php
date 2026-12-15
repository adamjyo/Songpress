<?php
/**
 * Statements kept whole (Adam, 2026-12-15: "keep all data from uploads, not just pertinent info for syncing").
 * Every line of every statement loaded is stored with all of its columns (statement_lines.row_data), and the file
 * itself is kept in SongPress's private folder. A later reload of a quarter replaces that quarter's lines, like the
 * money does. The money can be rebuilt from the stored lines at any time (Reconcile), without the files.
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
		$dir = $base . '/statements/' . sanitize_key( $src );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$to = $dir . '/' . gmdate( 'Ymd-His' ) . '-' . sanitize_file_name( '' !== $name ? $name : 'statement' );
		return @copy( $path, $to ) ? $to : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/** Store statement lines whole. The quarters in them replace what this source held for those quarters. */
	public static function keep( $src, array $lines ) {
		global $wpdb;
		$t  = self::t();
		$qs = array_values( array_unique( array_map( function ( $l ) { return (string) $l['quarter']; }, $lines ) ) );
		foreach ( $qs as $q ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE src = %s AND quarter = %s", $src, $q ) ); // phpcs:ignore WordPress.DB
		}
		list( $isr, $tit ) = Songpress_Money::lookups();
		$now  = current_time( 'mysql', true );
		$rows = array();
		$n    = 0;
		foreach ( $lines as $l ) {
			$isrc = (string) ( $l['isrc'] ?? '' );
			$id   = ( '' !== $isrc && isset( $isr[ $isrc ] ) ) ? (int) $isr[ $isrc ] : (int) ( $tit[ Songpress_Money::norm_title( $l['title'] ?? '' ) ] ?? 0 );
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
			$out[] = array( 'title' => (string) $r->title, 'isrc' => (string) $r->isrc, 'amount' => (float) $r->amount, 'quarter' => (string) $r->quarter, 'month' => (string) $r->month, 'store' => (string) $r->store, 'units' => (int) $r->units, 'iswc' => (string) $r->iswc, 'code' => (string) $r->code );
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
			foreach ( $qs as $q ) {
				$lines = self::lines( $src, $q );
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
