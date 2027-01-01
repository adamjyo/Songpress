<?php
/**
 * Serial numbers. The original work is just NNNN (version 0). Each version after it is NNNN-VV: 0012, 0012-01, 0012-02.
 * NNNN is the family (one song idea), VV the version of it. The original carries no release information.
 * Pure functions plus an allocator that reserves the next number under a database lock.
 */
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

class Songpress_Serial {

	/** @return array{family:int,version:int}|null */
	public static function parse( $serial ) {
		$serial = trim( (string) $serial );
		if ( preg_match( '/^(\d{1,6})(?:\s*-\s*(\d{1,3}))?$/', $serial, $m ) ) {
			return array( 'family' => (int) $m[1], 'version' => isset( $m[2] ) ? (int) $m[2] : 0 );
		}
		return null;
	}

	/** Version 0 is the original work and has no suffix. */
	public static function format( $family, $version ) {
		return $version > 0 ? sprintf( '%04d-%02d', (int) $family, (int) $version ) : sprintf( '%04d', (int) $family );
	}

	/** Pure: the lowest version number from 1 up that is not in use (a gap left by a deleted version is filled first). */
	public static function lowest_free( array $used ) {
		$v = 1;
		while ( in_array( $v, $used, true ) ) {
			$v++;
		}
		return $v;
	}

	/** Normalizes "12", "0012-00", "12-3" and "0012 - 03" to "0012" or "0012-03". Returns null if it is not a serial. */
	public static function normalize( $serial ) {
		$p = self::parse( $serial );
		return $p ? self::format( $p['family'], $p['version'] ) : null;
	}

	/**
	 * Song numbers (0012, 0013...) nobody else may get: every number a song has, its versions and archived songs included,
	 * and the number of a song that was merged into another, for as long as that merge can be undone.
	 * @return array number => true
	 */
	public static function taken() {
		global $wpdb;
		$out = self::held();
		foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT f.family_no FROM ' . Songpress_Install::table( 'families' ) . ' f JOIN ' . Songpress_Install::table( 'songs' ) . ' s ON s.family_id = f.id' ) as $n ) { // phpcs:ignore WordPress.DB
			$out[ (int) $n ] = true;
		}
		foreach ( (array) $wpdb->get_col( 'SELECT serial FROM ' . Songpress_Install::table( 'songs' ) ) as $s ) { // phpcs:ignore WordPress.DB
			$p = self::parse( $s );
			if ( $p ) {
				$out[ $p['family'] ] = true;
			}
		}
		return $out;
	}

	/** The numbers of songs merged into another one that a merge Undo would bring back: number => true. */
	public static function held() {
		if ( ! class_exists( 'Songpress_Merge' ) ) {
			return array();
		}
		$out  = array();
		$gone = array(); // songs an Undo can bring back; newest merge first, so a song merged on is known before what was merged into it
		foreach ( Songpress_Merge::records() as $r ) {
			$p = empty( $r['undone'] ) ? self::parse( $r['from']['serial'] ) : null;
			if ( $p && ( isset( $gone[ (int) $r['to']['id'] ] ) || Songpress_Songs::get( (int) $r['to']['id'] ) ) ) {
				$gone[ (int) $r['from']['id'] ] = true;
				$out[ $p['family'] ]            = true;
			}
		}
		return $out;
	}

	/** The number the next new song gets: the lowest one from 1 up that is free. */
	public static function next_family() {
		$taken = self::taken();
		$n     = 1;
		while ( isset( $taken[ $n ] ) ) {
			++$n;
		}
		return $n;
	}

	/**
	 * An empty row for this number, and its id. A song that had the number and is gone left its row behind, with its old words and
	 * registrations pointing at it; that row goes, so none of that lands on the song that gets the number now. Call it while holding
	 * the lock, and only for a number no song has. Returns 0 when it could not be made.
	 */
	public static function fresh_family( $family_no ) {
		global $wpdb;
		$f = Songpress_Install::table( 'families' );
		$wpdb->delete( $f, array( 'family_no' => (int) $family_no ) );
		return $wpdb->insert( $f, array( 'family_no' => (int) $family_no, 'created_at' => current_time( 'mysql', true ) ) ) ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Reserve the next number and run $insert( $family_id, $family_no, $version_no, $serial ) while holding the lock.
	 * $new_family true: the lowest song number that is free. false: the next version of $family_id.
	 *
	 * @return mixed whatever $insert returns, or WP_Error when the lock cannot be taken.
	 */
	public static function allocate( $new_family, $family_id, callable $insert ) {
		global $wpdb;
		$families = Songpress_Install::table( 'families' );
		$songs    = Songpress_Install::table( 'songs' );
		$lock     = 'songpress_serial_' . $wpdb->prefix;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'songpress_lock', __( 'Another save is in progress. Try again in a moment.', 'songpress' ) );
		}
		try {
			if ( $new_family ) {
				$family_no = self::next_family();
				$family_id = self::fresh_family( $family_no );
				$version   = 0;
				if ( ! $family_id ) {
					return new WP_Error( 'songpress_family', __( 'The song could not get a number. Try again in a moment.', 'songpress' ) );
				}
			} else {
				$family_no = (int) $wpdb->get_var( $wpdb->prepare( "SELECT family_no FROM {$families} WHERE id = %d", $family_id ) );
				if ( ! $family_no ) {
					return new WP_Error( 'songpress_family', __( 'That song family does not exist.', 'songpress' ) );
				}
				$version = self::lowest_free( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT version_no FROM {$songs} WHERE family_id = %d", $family_id ) ) ) );
			}
			return $insert( $family_id, $family_no, $version, self::format( $family_no, $version ) );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
