<?php
defined( 'ABSPATH' ) || exit;

/**
 * What a version holds about its own publishing: that it is co-published, or a cover by an outside artist whose publisher is a
 * different one, with those publishers, who owns the recording, the mechanical license and the day that license ends.
 *
 * These are notes about the version, kept in columns of its own row. They are not credits: nothing here marks a version Unique,
 * replaces the writers and publishers it takes from the original work, or changes how income is split. The performing artist, ISRC,
 * release date and people are the version's ordinary fields.
 */
class Songpress_VersionInfo {
	/** version_deal: "copub", "cover", or both with a comma. version_pubs: the publishers as JSON, a list of ROW. license_end: YYYY-MM-DD, or empty for none. */
	const FIELDS = array( 'version_deal', 'version_pubs', 'rec_owner', 'license_info', 'license_end' );
	/** One publisher. share is their share of the song in percent; admin is named only when somebody else administers it. */
	const ROW = array( 'name', 'ipi', 'pro', 'share', 'admin', 'admin_ipi', 'writers' );

	public static function kind_names() {
		return array( 'copub' => __( 'Co-published', 'songpress' ), 'cover' => __( 'Outside cover', 'songpress' ) );
	}

	public static function labels() {
		return array( 'version_deal' => __( 'Version type', 'songpress' ), 'version_pubs' => __( 'Version publishers', 'songpress' ), 'rec_owner' => __( 'Recording owner', 'songpress' ), 'license_info' => __( 'Mechanical license', 'songpress' ), 'license_end' => __( 'License end date', 'songpress' ) );
	}

	/** The kinds a version is marked with: none, "copub", "cover" or both. */
	public static function kinds( $song ) {
		$have = explode( ',', (string) ( $song->version_deal ?? '' ) );
		return array_values( array_intersect( array_keys( self::kind_names() ), $have ) );
	}

	/** Its publishers, each with every key of ROW. Text that cannot be read is no publishers. */
	public static function publishers( $song ) {
		return self::clean( json_decode( (string) ( $song->version_pubs ?? '' ), true ) );
	}

	public static function has( $song ) {
		foreach ( self::FIELDS as $f ) {
			if ( '' !== (string) ( $song->$f ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Rows as they are kept: no name is no row, a share is a number from 0 to 100 or empty, an administrator's IPI needs the administrator. */
	private static function clean( $rows ) {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$c = array();
			foreach ( self::ROW as $k ) {
				$v       = is_array( $r ) ? ( $r[ $k ] ?? '' ) : '';
				$c[ $k ] = is_scalar( $v ) ? trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) ) : '';
			}
			if ( '' === $c['name'] ) {
				continue;
			}
			$n          = str_replace( array( '%', ' ', ',' ), array( '', '', '.' ), $c['share'] );
			$c['share'] = ( is_numeric( $n ) && $n >= 0 && $n <= 100 ) ? self::number( $n ) : '';
			if ( '' === $c['admin'] ) {
				$c['admin_ipi'] = '';
			}
			$out[] = $c;
		}
		return $out;
	}

	private static function number( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 4, '.', '' ), '0' ), '.' );
	}

	private static function pack( $rows ) {
		$rows = self::clean( $rows );
		return $rows ? (string) wp_json_encode( $rows ) : '';
	}

	/** Publishers about to be saved, without a tool's name (Songpress_NotPeople), as publisher, administrator or writer. One the version already has under that name stays. */
	public static function without_tools( $value, $was = null ) {
		$had = array();
		foreach ( $was ? self::publishers( $was ) : array() as $r ) {
			$had[ strtolower( $r['name'] ) ] = 1;
		}
		$out = array();
		foreach ( self::clean( json_decode( (string) $value, true ) ) as $r ) {
			if ( ! isset( $had[ strtolower( $r['name'] ) ] ) ) {
				$r['name'] = Songpress_NotPeople::clean( $r['name'] );
			}
			$r['admin']   = Songpress_NotPeople::clean( $r['admin'] );
			$r['writers'] = Songpress_NotPeople::clean( $r['writers'] );
			$out[]        = $r; // one with no name left is dropped by pack()
		}
		return self::pack( $out );
	}

	/** These columns from the editor's form, or nothing when that form did not show them (vi_seen), so another form can never empty them. */
	public static function from_post( array $in ) {
		if ( empty( $in['vi_seen'] ) ) {
			return array();
		}
		$in   = wp_unslash( $in );
		$deal = is_array( $in['vi_deal'] ?? null ) ? array_filter( $in['vi_deal'], 'is_string' ) : array();
		$out  = array( 'version_deal' => implode( ',', array_intersect( array_keys( self::kind_names() ), $deal ) ), 'version_pubs' => self::pack( $in['vi_pubs'] ?? array() ) );
		foreach ( array( 'rec_owner', 'license_info' ) as $f ) {
			$v         = $in[ $f ] ?? '';
			$out[ $f ] = is_scalar( $v ) ? mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 191 ) : '';
		}
		$end                = $in['license_end'] ?? '';
		$out['license_end'] = is_scalar( $end ) ? Songpress_Calendar::day( $end ) : '';
		return $out;
	}

	/** What this person may save: like the credits, these are not for a Contributor to change. */
	public static function allowed( array $data ) {
		return Songpress_Caps::can( 'create' ) || Songpress_Caps::can( 'edit_any' ) ? $data : array_diff_key( $data, array_flip( self::FIELDS ) );
	}

	/**
	 * Keep these publishers on a version (each a list of ROW; only the name is needed), in place of the ones it has. No kind is
	 * guessed: the version is not marked co-published or a cover. It does not make the version Unique, touch its credits or change
	 * any split. False for an original work.
	 */
	public static function set_publishers( $id, array $rows ) {
		$song = Songpress_Songs::get( (int) $id );
		if ( ! $song || 0 === (int) $song->version_no ) {
			return false;
		}
		return (bool) Songpress_Songs::update( (int) $id, array( 'version_pubs' => self::pack( $rows ) ) );
	}

	/** A publisher named on a version joins the Publishers list, so it is offered next time. What the list already has is not changed. */
	public static function remember_publishers( $song ) {
		foreach ( self::publishers( $song ) as $r ) {
			Songpress_Profiles::upsert( 'publisher', $r['name'], array( 'ipi' => $r['ipi'], 'pro' => $r['pro'], 'keep' => 1 ) );
		}
	}

	/** One of these columns in words, for the history, the CSV and the list of what an original still holds. */
	public static function text( $field, $value ) {
		if ( 'version_deal' === $field ) {
			return implode( ', ', array_intersect_key( self::kind_names(), array_flip( self::kinds( (object) array( 'version_deal' => $value ) ) ) ) );
		}
		if ( 'version_pubs' !== $field ) {
			return (string) $value;
		}
		$out = array();
		foreach ( self::publishers( (object) array( 'version_pubs' => $value ) ) as $r ) {
			$more = array_filter( array(
				'' !== $r['ipi'] ? 'IPI ' . $r['ipi'] : '',
				$r['pro'],
				'' !== $r['admin'] ? trim( sprintf( /* translators: %s: a publisher */ __( 'administered by %s', 'songpress' ), $r['admin'] ) . ( '' !== $r['admin_ipi'] ? ' IPI ' . $r['admin_ipi'] : '' ) ) : '',
				'' !== $r['writers'] ? sprintf( /* translators: %s: writers' names */ __( 'for %s', 'songpress' ), $r['writers'] ) : '',
			), 'strlen' );
			$out[] = $r['name'] . ( '' !== $r['share'] ? ' ' . $r['share'] . '%' : '' ) . ( $more ? ' (' . implode( ', ', $more ) . ')' : '' );
		}
		return implode( '; ', $out );
	}
}
