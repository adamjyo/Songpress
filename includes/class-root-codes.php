<?php
/**
 * Once (0.72.352): UPC and DistroKid numbers that a save took off a new original are put back.
 *
 * Since 0.72.345 a version without an ISRC can become its family's original (Songpress_Songs::make_root()). It kept its numbers
 * then, but until 0.72.352 the next save of its page dropped the UPC and DistroKid ones. Adam wants them kept (2026-12-28).
 * The backup taken before the originals were made still has them, and the work's history shows whether a save took them off.
 */

defined( 'ABSPATH' ) || exit;

class Songpress_RootCodes {

	const OPTION = 'songpress_root_codes_back';
	const WAIT   = 'songpress_root_codes_wait';

	private static function state() {
		$st = get_option( self::OPTION, array() );
		return is_array( $st ) ? $st : array();
	}

	public static function done() {
		return ! empty( self::state()['done'] );
	}

	/** Puts the lost numbers back. A backup comes first; without one nothing is changed and it is tried again in an hour. Returns true when finished. */
	public static function run() {
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		list( $lost, $unsure ) = self::lost();
		if ( ( $lost && empty( $st['backup'] ) ) || ( $unsure && '' === (string) Songpress_Backup::dir() ) ) { // with no backup folder there is nothing to check against either
			$file = (string) Songpress_Backup::snapshot( 'before release numbers were put back on originals' );
			if ( '' === $file ) {
				update_option( self::OPTION, array( 'no_backup' => 1 ), false );
				set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
				return false;
			}
			$st = array( 'backup' => $file );
			update_option( self::OPTION, $st, false );
		}
		global $wpdb;
		foreach ( $lost as $id => $codes ) {
			foreach ( $codes as $c ) {
				$wpdb->insert( Songpress_Install::table( 'identifiers' ), array( 'song_id' => $id, 'kind' => $c[0], 'value' => $c[1] ) );
			}
			Songpress_History::log( $id, 'codes_put_back', array( 'codes' => $codes ) );
		}
		$st['unsure'] = $unsure;
		$st['done']   = 1;
		update_option( self::OPTION, $st, false );
		return true;
	}

	/**
	 * array( song id => array( array( kind, value ), ... ) of what a save took off, song ids where that can no longer be told ).
	 * Only versions that became originals are looked at. An original copied from a version never had these numbers.
	 */
	private static function lost() {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$it   = Songpress_Install::table( 'identifiers' );
		$made = (array) get_option( 'songpress_roots_made', array() );
		$ids  = array();
		foreach ( (array) ( $made['made'] ?? array() ) as $m ) {
			if ( 'moved' === ( $m[3] ?? '' ) ) {
				$ids[] = (int) $m[0];
			}
		}
		if ( ! $ids ) {
			return array( array(), array() );
		}
		// Still an original, and Remove release info was not pressed on it (that sets rollup).
		$in  = implode( ',', $ids );
		$fam = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, family_id FROM {$t} WHERE id IN ({$in}) AND version_no = 0 AND COALESCE(rollup, 0) = 0" ) as $r ) { // phpcs:ignore WordPress.DB
			$fam[ (int) $r->id ] = (int) $r->family_id;
		}
		$was   = array(); // the codes as last saved before it became the original
		$saved = array(); // and as first saved after that
		$turn  = array();
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, action, detail, created_at FROM ' . Songpress_Install::table( 'history' ) . " WHERE song_id IN ({$in}) AND action IN ('version_to_original','codes') ORDER BY id" ) as $h ) { // phpcs:ignore WordPress.DB
			$id = (int) $h->song_id;
			if ( 'codes' !== $h->action ) {
				$turn[ $id ] = true;
				continue;
			}
			$text = (string) ( json_decode( (string) $h->detail, true )['after'] ?? '' );
			if ( mb_strlen( $text ) >= 480 || preg_match( '/ \((from |Corrections\))| taken off, kept on | was here twice/', $text ) ) {
				continue; // cut short, or a line about one code instead of the whole list
			}
			if ( empty( $turn[ $id ] ) ) {
				$was[ $id ] = array( self::read( $text ), (string) $h->created_at );
			} elseif ( ! isset( $saved[ $id ] ) ) {
				$saved[ $id ] = self::read( $text );
			}
		}
		$saved = array_intersect_key( $saved, $fam );
		if ( ! $saved ) {
			return array( array(), array() ); // none was saved since
		}
		$file = (string) ( $made['backup'] ?? '' );
		$time = preg_match( '/^backup-(\d{8})-(\d{6})/', $file, $m ) ? gmdate( 'Y-m-d H:i:s', strtotime( $m[1] . 'T' . $m[2] . 'Z' ) ) : '';
		$kept = self::from_backup( $file, array_keys( $saved ) );
		$here = array();
		foreach ( (array) $wpdb->get_results( "SELECT s.family_id, i.kind, i.value FROM {$it} i JOIN {$t} s ON s.id = i.song_id WHERE s.family_id IN (" . implode( ',', array_map( 'intval', array_intersect_key( $fam, $saved ) ) ) . ')' ) as $r ) { // phpcs:ignore WordPress.DB
			$here[ (int) $r->family_id ][ self::key( $r->kind, $r->value ) ] = 1;
		}
		$lost   = array();
		$unsure = array();
		foreach ( $saved as $id => $after ) {
			if ( isset( $was[ $id ] ) && ( null === $kept || $was[ $id ][1] >= $time ) ) {
				$had = $was[ $id ][0]; // the backup is gone, or the codes were changed between the backup and becoming the original
			} elseif ( null !== $kept ) {
				$had = $kept[ $id ] ?? array();
			} else {
				$unsure[] = $id;
				continue;
			}
			// Taken off by that save, and not on it now or typed since on a version of the same song.
			$gone = array_diff_key( $had, $after, $here[ $fam[ $id ] ] ?? array() );
			if ( $gone ) {
				$lost[ $id ] = array_values( $gone );
			}
		}
		return array( $lost, $unsure );
	}

	private static function key( $kind, $value ) {
		return strtolower( trim( (string) $kind ) ) . ' ' . trim( (string) $value );
	}

	/** The UPC and DistroKid numbers among "kind value" pairs, as key => array( kind, value ). */
	private static function pick( array $pairs ) {
		$out = array();
		foreach ( $pairs as $p ) {
			$kind = strtolower( trim( (string) $p[0] ) );
			if ( in_array( $kind, Songpress_Songs::ROOT_KEEPS, true ) && '' !== trim( (string) ( $p[1] ?? '' ) ) ) {
				$out[ self::key( $kind, $p[1] ) ] = array( $kind, trim( (string) $p[1] ) );
			}
		}
		return $out;
	}

	/** From a history line, "iswc T-1, upc 777". */
	private static function read( $text ) {
		return self::pick( array_map( function ( $x ) {
			return explode( ' ', $x, 2 );
		}, explode( ', ', $text ) ) );
	}

	/** From a backup: song id => its numbers, or null when the file is no longer there or cannot be read. */
	private static function from_backup( $file, array $ids ) {
		$path = Songpress_Backup::dir() . '/' . $file;
		$gz   = Songpress_Backup::valid_name( $file ) && is_file( $path ) ? gzopen( $path, 'rb' ) : false;
		if ( ! $gz ) {
			return null;
		}
		$pairs = array();
		$cols  = null;
		while ( false !== ( $line = gzgets( $gz ) ) ) {
			if ( false === strpos( substr( $line, 0, 40 ), '"identifiers"' ) ) {
				if ( null !== $cols ) {
					break; // past the codes
				}
				continue;
			}
			$d = json_decode( $line, true );
			if ( isset( $d['cols'] ) ) {
				$cols = array_flip( $d['cols'] );
			}
			foreach ( $cols ? (array) ( $d['rows'] ?? array() ) : array() as $r ) {
				if ( in_array( (int) $r[ $cols['song_id'] ], $ids, true ) ) {
					$pairs[ (int) $r[ $cols['song_id'] ] ][] = array( $r[ $cols['kind'] ], $r[ $cols['value'] ] );
				}
			}
		}
		gzclose( $gz );
		return null === $cols ? null : array_map( array( __CLASS__, 'pick' ), $pairs );
	}

	/** "UPC 777, DistroKid 9" from the history line's detail. */
	public static function line( $codes ) {
		return implode( ', ', array_map( function ( $c ) {
			return ( 'upc' === $c[0] ? 'UPC ' : 'DistroKid ' ) . $c[1];
		}, (array) $codes ) );
	}

	/** On Health: the works that got numbers back, the backup taken first, and any that could not be checked. */
	public static function report_html() {
		global $wpdb;
		$st   = self::state();
		$head = '<div id="root-codes"><h3>' . esc_html__( 'UPC and DistroKid numbers put back', 'songpress' ) . '</h3><p class="spe-help">';
		if ( ! empty( $st['no_backup'] ) ) {
			return $head . esc_html__( 'Not done yet: a backup has to come first, and it could not be made. SongPress tries again every hour, and nothing changes until then.', 'songpress' ) . '</p></div>';
		}
		$t    = Songpress_Install::table( 'songs' );
		$link = function ( $r, $text ) {
			return '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $r->id ) ) . '"><b>' . esc_html( $r->serial . ' ' . $r->title ) . '</b></a> ' . esc_html( $text ) . '</li>';
		};
		$o    = '';
		if ( ! empty( $st['backup'] ) ) {
			$li = '';
			foreach ( (array) $wpdb->get_results( 'SELECT s.id, s.serial, s.title, h.detail FROM ' . Songpress_Install::table( 'history' ) . " h JOIN {$t} s ON s.id = h.song_id WHERE h.action = 'codes_put_back' ORDER BY s.serial" ) as $r ) { // phpcs:ignore WordPress.DB
				$li .= $link( $r, self::line( json_decode( (string) $r->detail, true )['codes'] ?? array() ) );
			}
			$o .= $head . esc_html( sprintf( /* translators: %s: file name */ __( 'These versions became original works, and saving them had removed the numbers. Backup taken first: %s.', 'songpress' ), (string) $st['backup'] ) ) . '</p><ul class="spa-list">' . $li . '</ul></div>';
		}
		if ( ! empty( $st['unsure'] ) ) {
			$li = '';
			foreach ( (array) $wpdb->get_results( "SELECT id, serial, title FROM {$t} WHERE id IN (" . implode( ',', array_map( 'intval', $st['unsure'] ) ) . ') ORDER BY serial' ) as $r ) { // phpcs:ignore WordPress.DB
				$li .= $link( $r, '' );
			}
			$o .= '<div id="root-codes-unsure"><h3>' . esc_html__( 'May have lost a UPC or DistroKid number', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'These versions became original works and were saved since. The backup that would show their old numbers is gone, so SongPress could not check them.', 'songpress' ) . '</p><ul class="spa-list">' . $li . '</ul></div>';
		}
		return $o;
	}
}
