<?php
/**
 * The Filter & columns button on the Works list. Its panel filters by Status, Genre, Writer, Band, Registered and Year
 * written, on their own or together with each other and with the search box, and ticks which columns show. Every place that reads the list (the list itself, its pages, Export catalog,
 * Previous / Next in the editor) asks here, so they all mean the same works.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Songpress_Filters {

	/** Address parameter => the name Songpress_Songs::query() knows it by. The order is the order on the panel. */
	const KEYS = array(
		'sp_stage'  => 'stage',
		'sp_genre'  => 'genre',
		'sp_writer' => 'writer',
		'sp_band'   => 'band',
		'sp_reg'    => 'registered',
		'sp_year'   => 'year',
	);

	/** What the address asks for, as address parameters; blanks and nonsense left out. */
	public static function params() {
		$out = array();
		foreach ( array_keys( self::KEYS ) as $k ) {
			$v = isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only filters a list.
			if ( 'sp_year' === $k && ! preg_match( '/^\d{4}$/', $v ) ) {
				$v = '';
			}
			if ( 'sp_reg' === $k && ( ! self::reg( $v ) || ! Songpress_Caps::can( 'registrations' ) ) ) {
				$v = '';
			}
			if ( '' !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/** The same, as arguments for Songpress_Songs::query(). */
	public static function args() {
		$out = array();
		foreach ( self::params() as $k => $v ) {
			$out[ self::KEYS[ $k ] ] = $v;
		}
		return $out;
	}

	/** The registries, in the order of the badges on the list. */
	public static function registries() {
		$out = array();
		foreach ( Songpress_Registrations::SOCIETIES as $k => $d ) {
			$out[ $k ] = $d[0];
		}
		return $out + array( 'chordpro' => 'ChordPro', 'links' => __( 'Links', 'songpress' ) );
	}

	/** 'mlc:no' as array( 'mlc', 'no' ), or null when it is not one of the choices. */
	public static function reg( $v ) {
		if ( ! preg_match( '/^([a-z]+):(yes|part|no)$/', (string) $v, $m ) || ! isset( self::registries()[ $m[1] ] ) || ( 'part' === $m[2] && ! isset( Songpress_Registrations::SOCIETIES[ $m[1] ] ) ) ) {
			return null;
		}
		return array( $m[1], $m[2] );
	}

	private static function reg_label( $v ) {
		$r = self::reg( $v );
		$w = array( 'yes' => __( 'done', 'songpress' ), 'part' => __( 'in progress', 'songpress' ), 'no' => __( 'not yet', 'songpress' ) );
		return $r ? self::registries()[ $r[0] ] . ': ' . $w[ $r[1] ] : '';
	}

	/** Reads the same facts as the badges: a code counts for the whole family of a work, a link only for its own version. Returns array( sql, values ). */
	public static function reg_sql( $v ) {
		$r = self::reg( $v );
		if ( ! $r ) {
			return array( '1=1', array() );
		}
		list( $k, $want ) = $r;
		$s = Songpress_Install::table( 'songs' );
		if ( 'links' === $k ) {
			$has = 's.id IN (SELECT lf.song_id FROM ' . Songpress_Install::table( 'links' ) . " lf WHERE TRIM(lf.url) <> '')";
			return array( 'yes' === $want ? $has : "NOT {$has}", array() );
		}
		if ( 'chordpro' === $k ) {
			$has = "s.family_id IN (SELECT cf.family_id FROM {$s} cf WHERE cf.archived_at IS NULL AND cf.chordpro IS NOT NULL AND TRIM(cf.chordpro) <> '')";
			return array( 'yes' === $want ? $has : "NOT {$has}", array() );
		}
		$kinds = Songpress_Registrations::SOCIETIES[ $k ][1];
		$code  = "s.family_id IN (SELECT kf.family_id FROM {$s} kf JOIN " . Songpress_Install::table( 'identifiers' ) . ' ki ON ki.song_id = kf.id WHERE ki.kind IN (' . implode( ',', array_fill( 0, count( $kinds ), '%s' ) ) . ") AND TRIM(ki.value) <> '')";
		if ( 'yes' === $want ) {
			return array( $code, $kinds );
		}
		$mark = 's.family_id IN (SELECT rf.family_id FROM ' . Songpress_Install::table( 'registrations' ) . ' rf WHERE rf.society = %s AND rf.in_progress = 1)';
		return array( "(NOT {$code} AND " . ( 'part' === $want ? '' : 'NOT ' ) . "{$mark})", array_merge( $kinds, array( $k ) ) );
	}

	/** The choices for each field, from the works this person can see. */
	private static function options( $uid ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$c    = Songpress_Install::table( 'credits' );
		$own  = ( Songpress_Caps::can( 'view_all' ) ? '' : $wpdb->prepare( " AND s.id IN (SELECT song_id FROM {$c} WHERE user_id = %d)", $uid ) ) . ( Songpress_Songs::ARCHIVING ? ' AND s.archived_at IS NULL' : '' ); // phpcs:ignore WordPress.DB
		$list = function ( $sql ) use ( $wpdb ) {
			$out = array();
			foreach ( (array) $wpdb->get_col( $sql ) as $v ) { // phpcs:ignore WordPress.DB
				$v = trim( (string) $v );
				if ( '' !== $v && ! isset( $out[ strtolower( $v ) ] ) ) {
					$out[ strtolower( $v ) ] = $v;
				}
			}
			$out = array_values( $out );
			return $out ? array_combine( $out, $out ) : array();
		};
		$have = array(); // the Status each work shows, as the editor and the list show it, in the usual order
		foreach ( (array) $wpdb->get_results( "SELECT DISTINCT s.stage, s.status FROM {$t} s WHERE 1=1{$own}" ) as $r ) { // phpcs:ignore WordPress.DB
			$st = trim( (string) Songpress_Songs::effective_status( $r ) );
			if ( '' !== $st ) {
				$have[ strtolower( $st ) ] = $have[ strtolower( $st ) ] ?? $st;
			}
		}
		$stage = array();
		foreach ( Songpress_Songs::stages() as $st ) {
			if ( isset( $have[ strtolower( $st ) ] ) ) {
				$stage[ $st ] = $st;
				unset( $have[ strtolower( $st ) ] );
			}
		}
		foreach ( $have as $st ) {
			$stage[ $st ] = $st;
		}
		$out = array(
			'sp_stage'  => array( __( 'Status', 'songpress' ), $stage ),
			'sp_genre'  => array( __( 'Genre', 'songpress' ), $list( "SELECT DISTINCT s.genre FROM {$t} s WHERE TRIM(s.genre) <> ''{$own} ORDER BY s.genre" ) ),
			'sp_writer' => array( __( 'Writer', 'songpress' ), $list( "SELECT DISTINCT w.name FROM {$c} w JOIN {$t} s ON s.id = w.song_id WHERE w.role = 'writer' AND TRIM(w.name) <> ''{$own} ORDER BY w.name" ) ),
			'sp_band'   => array( __( 'Band', 'songpress' ), $list( "SELECT DISTINCT s.artist FROM {$t} s WHERE TRIM(s.artist) <> ''{$own} ORDER BY s.artist" ) ),
		);
		if ( Songpress_Caps::can( 'registrations' ) ) {
			$regs = array();
			foreach ( self::registries() as $k => $name ) {
				foreach ( array( 'yes', 'part', 'no' ) as $w ) {
					if ( self::reg( "{$k}:{$w}" ) ) {
						$regs[ $name ][ "{$k}:{$w}" ] = self::reg_label( "{$k}:{$w}" );
					}
				}
			}
			$out['sp_reg'] = array( __( 'Registered', 'songpress' ), $regs );
		}
		$out['sp_year'] = array( __( 'Year written', 'songpress' ), array_filter( $list( "SELECT DISTINCT SUBSTR(s.writing_date, 1, 4) AS y FROM {$t} s WHERE s.writing_date IS NOT NULL{$own} ORDER BY y DESC" ), function ( $y ) {
			return (bool) preg_match( '/^[1-9]\d{3}$/', $y );
		} ) );
		return $out;
	}

	/** The columns that can be hidden. The names go into sp-hc-* classes and into what each browser has saved, so they stay as they are. */
	private static function columns() {
		return array( 'genre' => __( 'Genre', 'songpress' ), 'inc' => __( 'Income', 'songpress' ), 'wr' => __( 'Writers', 'songpress' ), 'band' => __( 'Band', 'songpress' ), 'regs' => __( 'Registered', 'songpress' ) );
	}

	/** The Filter & columns button and its panel. $total is how many works the list shows now; $keep is what else is in the address (search, sort, page size). */
	public static function ui( $uid, $total, array $keep ) {
		$on = self::params();
		$n  = count( $on );
		$o  = '<div class="sp-filt"><button type="button" class="sp-colbtn sp-filtbtn' . ( $n ? ' on' : '' ) . '" aria-expanded="false" aria-controls="sp-filtmenu"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4 2v-8z"/></svg><span class="sp-filtlong">' . esc_html__( 'Filter & columns', 'songpress' ) . '</span><span class="sp-filtshort">' . esc_html__( 'Filter', 'songpress' ) . '</span><b class="sp-filtn"' . ( $n ? '' : ' hidden' ) . '>' . (int) $n . '</b></button>';
		$o .= '<form method="get" class="sp-filtmenu" id="sp-filtmenu" hidden role="group" aria-label="' . esc_attr__( 'Filter the works and pick columns', 'songpress' ) . '"><div class="sp-filtgrid">';
		foreach ( self::options( $uid ) as $k => $d ) {
			$v = $on[ $k ] ?? '';
			$o .= '<label><span>' . esc_html( $d[0] ) . '</span><select name="' . esc_attr( $k ) . '"' . ( '' !== $v ? ' class="on"' : '' ) . '><option value="">' . esc_html__( 'Any', 'songpress' ) . '</option>' . self::choices( $d[1], $v ) . '</select></label>';
		}
		$o .= '</div><fieldset class="sp-filtcols"><legend>' . esc_html__( 'Show columns', 'songpress' ) . '</legend>';
		foreach ( self::columns() as $k => $l ) { // no name, so the address never carries them; filters.js ticks and keeps them
			$o .= '<label><input type="checkbox" value="' . esc_attr( $k ) . '" checked><span>' . esc_html( $l ) . '</span></label>';
		}
		$o .= '</fieldset>';
		foreach ( $keep as $k => $v ) {
			if ( '' !== (string) $v ) {
				$o .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
			}
		}
		$o .= '<div class="sp-filtfoot"><span class="sp-filtcount" aria-live="polite">' . esc_html( self::count_text( $total ) ) . '</span><a class="spe-btn sp-filtclear" href="' . esc_url( self::without( array_keys( self::KEYS ) ) ) . '"' . ( $n ? '' : ' hidden' ) . '>' . esc_html__( 'Clear filters', 'songpress' ) . '</a><button type="submit" class="spe-save sp-filtdone">' . esc_html__( 'Done', 'songpress' ) . '</button></div></form></div>';
		return $o . self::js();
	}

	private static function choices( array $list, $v ) {
		$o    = '';
		$seen = '' === $v;
		foreach ( $list as $k => $label ) {
			if ( is_array( $label ) ) {
				$o .= '<optgroup label="' . esc_attr( $k ) . '">';
				foreach ( $label as $kk => $l ) {
					$seen = $seen || $kk === $v;
					$o   .= '<option value="' . esc_attr( $kk ) . '"' . selected( $v, $kk, false ) . '>' . esc_html( $l ) . '</option>';
				}
				$o .= '</optgroup>';
				continue;
			}
			$is   = 0 === strcasecmp( (string) $k, (string) $v );
			$seen = $seen || $is;
			$o   .= '<option value="' . esc_attr( $k ) . '"' . ( $is ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		return $o . ( $seen ? '' : '<option value="' . esc_attr( $v ) . '" selected>' . esc_html( $v ) . '</option>' ); // an old address may ask for something no work has now
	}

	/** What is on, above the list; each one has a cross that takes it off. Always printed, so the list can follow without a page load. */
	public static function chips() {
		$o = '';
		foreach ( self::params() as $k => $v ) {
			$l  = 'sp_reg' === $k ? self::reg_label( $v ) : $v;
			$o .= '<a class="sp-chip" href="' . esc_url( self::without( array( $k ) ) ) . '" title="' . esc_attr( sprintf( /* translators: %s: a filter, such as a genre */ __( 'Take off %s', 'songpress' ), $l ) ) . '"><span>' . esc_html( $l ) . '</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></a>';
		}
		return '<span class="sp-chips">' . $o . '</span>';
	}

	private static function without( array $keys ) {
		return remove_query_arg( array_merge( $keys, array( 'sp_pg' ) ) );
	}

	private static function count_text( $n ) {
		return sprintf( /* translators: %s: how many works match */ _n( '%s work', '%s works', $n, 'songpress' ), number_format_i18n( $n ) );
	}

	private static function js() {
		$f = SONGPRESS_DIR . 'assets/filters.js';
		return is_readable( $f ) ? '<script>' . file_get_contents( $f ) . '</script>' : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
