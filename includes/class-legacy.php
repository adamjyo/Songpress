<?php
defined( 'ABSPATH' ) || exit;

/**
 * The old catalog's rows, kept as JSON in SongPress's own database (songpress_legacy_rows) by earlier versions.
 * Reading old catalog files was removed in 0.72.294 (Adam, 2026-12-15); these readers still use what was stored.
 */
class Songpress_Legacy {

	private static function table() {
		return Songpress_Install::table( 'legacy_rows' );
	}

	/* ---------- pure helpers ---------- */

	/** A stored value back to what it was: "base64:..." becomes the binary string again. */
	public static function unpack_value( $v ) {
		if ( is_string( $v ) && 0 === strpos( $v, 'base64:' ) ) {
			$d = base64_decode( substr( $v, 7 ), true );
			return false === $d ? $v : $d;
		}
		return $v;
	}

	/** The rows stored for one old table, as arrays. */
	public static function stored_rows( $name ) {
		global $wpdb;
		$out  = array();
		$last = 0;
		$t    = self::table();
		while ( true ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, row_data FROM {$t} WHERE source_table = %s AND id > %d ORDER BY id LIMIT 1000", $name, $last ) ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $r ) {
				$last = (int) $r->id;
				$d    = json_decode( $r->row_data, true );
				if ( is_array( $d ) ) {
					$out[] = $d;
				}
			}
		}
		return $out;
	}

	/** Bring the old payment lines across from the rows already stored, with no new upload. Returns new payment rows made. */
	public static function payments_from_stored() {
		$st = self::stored();
		if ( empty( $st['paid_entry'] ) && empty( $st['pay_board'] ) ) {
			return 0;
		}
		return Songpress_Money::import_payments( self::stored_rows( 'paid_entry' ), self::stored_rows( 'pay_board' ) );
	}

	/** What is stored so far: source table => rows. */
	public static function stored() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT source_table, COUNT(*) AS n FROM ' . self::table() . ' GROUP BY source_table ORDER BY source_table' ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r->source_table ] = (int) $r->n;
		}
		return $out;
	}

}
