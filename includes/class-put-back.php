<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Once: what turning Unique off (Songpress_UniqueOff, 0.72.350) replaced in fields that are now a version's own (Songpress_Fields) goes
 * back on the version, from the record that pass kept in its history. It starts when that pass has finished, and a backup is taken before
 * the first change; without one nothing is changed. A field edited on the version since the record was made is left as it is.
 */
class Songpress_PutBack {
	const OPTION = 'songpress_put_back';
	const WAIT   = 'songpress_put_back_wait'; // after a backup that failed, the next try is an hour later
	const ACTION = 'put_back';

	private static function state() {
		$st = get_option( self::OPTION, array() );
		return is_array( $st ) ? $st : array();
	}

	public static function done() {
		return ! empty( self::state()['done'] );
	}

	/** Looks at $limit versions that have a record. Returns true once all have been looked at. */
	public static function batch( $limit = 50 ) {
		global $wpdb;
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( ! Songpress_UniqueOff::done() ) {
			return false;
		}
		$h   = Songpress_Install::table( 'history' );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT song_id FROM {$h} WHERE action = %s AND song_id > %d ORDER BY song_id LIMIT %d", Songpress_UniqueOff::HELD, (int) ( $st['after'] ?? 0 ), (int) $limit ) ) ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $id ) {
			if ( ! Songpress_Songs::lock_family( $id ) ) {
				return false; // somebody is saving it: carry on from here on the next request
			}
			$song = Songpress_Songs::get( $id );
			$set  = $song && 0 !== (int) $song->version_no ? self::plan( $song ) : array();
			if ( $set && empty( $st['backup'] ) ) {
				$file = class_exists( 'Songpress_Backup' ) ? (string) Songpress_Backup::snapshot( 'before versions got their own details back' ) : '';
				if ( '' === $file ) {
					Songpress_Songs::unlock_family();
					set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
					return false;
				}
				$st['backup'] = $file;
			}
			if ( $set ) {
				self::apply( $song, $set );
			}
			Songpress_Songs::unlock_family();
			$st['after'] = $id;
			update_option( self::OPTION, $st, false );
		}
		if ( count( $ids ) < (int) $limit ) {
			$st['done'] = 1;
			update_option( self::OPTION, $st, false );
			return true;
		}
		return false;
	}

	/** What goes back on a version: field => value. */
	private static function plan( $song ) {
		$set = array();
		foreach ( Songpress_UniqueOff::records( (int) $song->id ) as $r ) { // oldest first, so the newest record of a field wins
			foreach ( $r['data'] as $f => $text ) {
				if ( 'people' !== $f && ! in_array( $f, Songpress_Fields::same( 'version' ), true ) ) {
					$set[ $f ] = array( $text, $r['id'] );
				}
			}
		}
		foreach ( $set as $f => $x ) {
			if ( (string) $song->$f === (string) $x[0] || self::changed_since( (int) $song->id, $f, $x[1] ) ) {
				unset( $set[ $f ] );
			} else {
				$set[ $f ] = $x[0];
			}
		}
		return $set;
	}

	/** Was a field typed on the version, or put back already, after this history row? */
	private static function changed_since( $id, $field, $row ) {
		global $wpdb;
		$h = Songpress_Install::table( 'history' );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT detail FROM {$h} WHERE song_id = %d AND id > %d AND action IN ('edited', %s)", $id, $row, self::ACTION ) ) as $d ) { // phpcs:ignore WordPress.DB
			if ( array_key_exists( $field, (array) json_decode( (string) $d, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function apply( $song, array $set ) {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		if ( class_exists( 'Songpress_LyricVersions' ) ) {
			Songpress_LyricVersions::record( $song, $set );
		}
		$set['updated_at'] = current_time( 'mysql', true );
		$set['revision']   = (int) $song->revision + 1; // an editor page still open on the version is turned away as out of date
		if ( false !== $wpdb->update( $t, $set, array( 'id' => (int) $song->id ) ) ) {
			Songpress_History::log( (int) $song->id, self::ACTION, Songpress_History::diff( $song, $set, Songpress_Songs::FIELDS ) );
		}
	}

	/** The fields that went back on a version. */
	public static function fields( $song_id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT detail FROM ' . Songpress_Install::table( 'history' ) . ' WHERE song_id = %d AND action = %s', (int) $song_id, self::ACTION ) ) as $d ) { // phpcs:ignore WordPress.DB
			$out += (array) json_decode( (string) $d, true );
		}
		return $out;
	}

	/** One line for Health, under the report on turning Unique off. */
	public static function report_line() {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT song_id) FROM ' . Songpress_Install::table( 'history' ) . ' WHERE action = %s', self::ACTION ) ); // phpcs:ignore WordPress.DB
		if ( ! $n ) {
			return '';
		}
		return '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: versions, 2: file name */ __( 'Versions given what is their own again: %1$d. Backup taken first: %2$s.', 'songpress' ), $n, (string) ( self::state()['backup'] ?? '' ) ) ) . '</p>';
	}
}
