<?php
defined( 'ABSPATH' ) || exit;

/**
 * When a cover's mechanical license ends. The license and its end date are a version's own (Songpress_VersionInfo); this lists the
 * versions by when their license ends and puts a notice in Notifications 60 days before, 14 days before and once it has ended.
 * A license with no end date is listed as such and never makes a notice. Nothing here changes a work.
 */
class Songpress_Licenses {
	const SOON  = 60; // days: the first notice, and "Ends soon" on the list
	const CLOSE = 14; // days: the second notice
	const TOLD  = 'songpress_license_told'; // song id => "date:stage" of its last notice, so none comes twice and a new date starts over
	const DAY   = 'songpress_license_day'; // the last day that was looked at

	public static function init() {
		add_action( 'init', array( __CLASS__, 'daily' ), 20, 0 ); // after the database is up to date (priority 1)
	}

	public static function url() {
		return Songpress_Screens::url( 'licenses' );
	}

	private static function today() {
		return substr( (string) current_time( 'Y-m-d' ), 0, 10 );
	}

	/** Whole days from today to the day it ends: 0 on that day, below 0 after it, null with no date. Pure. */
	public static function days_left( $end, $today ) {
		$a = strtotime( $end . ' 00:00:00 UTC' );
		$b = strtotime( $today . ' 00:00:00 UTC' );
		return '' === (string) $end || false === $a || false === $b ? null : (int) round( ( $a - $b ) / 86400 );
	}

	/** Pure. */
	public static function left_words( $n ) {
		if ( 0 === $n ) {
			return __( 'Ends today', 'songpress' );
		}
		if ( abs( $n ) === 1 ) {
			return $n > 0 ? __( 'Ends tomorrow', 'songpress' ) : __( 'Ended yesterday', 'songpress' );
		}
		return sprintf( /* translators: %s: how many days */ $n > 0 ? __( 'Ends in %s days', 'songpress' ) : __( 'Ended %s days ago', 'songpress' ), number_format_i18n( abs( $n ) ) );
	}

	/** ended, soon, later or none. It still holds on its last day. Pure. */
	public static function state( $end, $today ) {
		$n = self::days_left( $end, $today );
		return null === $n ? 'none' : ( $n < 0 ? 'ended' : ( $n <= self::SOON ? 'soon' : 'later' ) );
	}

	/** The words beside the date in the editor, when it ends soon or has ended. */
	public static function note( $end, $today = null ) {
		$today = $today ?? self::today();
		return in_array( self::state( $end, $today ), array( 'ended', 'soon' ), true ) ? self::left_words( self::days_left( $end, $today ) ) : '';
	}

	private static function name( $r ) {
		return $r->serial . ' ' . ( '' !== trim( (string) $r->release_title ) ? $r->release_title : $r->title );
	}

	private static function show_date( $d ) {
		return date_i18n( 'M j, Y', strtotime( $d . ' 00:00:00 UTC' ) );
	}

	/** Every live version with a license or an end date, as ended (latest first), soon, later (soonest first) and none. */
	public static function groups( $today = null ) {
		global $wpdb;
		$today = $today ?? self::today();
		$out   = array( 'ended' => array(), 'soon' => array(), 'later' => array(), 'none' => array() );
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title, release_title, artist, license_info, license_end FROM ' . Songpress_Install::table( 'songs' ) . " WHERE archived_at IS NULL AND version_no > 0 AND ( license_info <> '' OR license_end <> '' ) ORDER BY license_end, serial" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ self::state( $r->license_end, $today ) ][] = $r;
		}
		$out['ended'] = array_reverse( $out['ended'] );
		return $out;
	}

	public static function due_count( $today = null ) {
		$g = self::groups( $today );
		return count( $g['ended'] ) + count( $g['soon'] );
	}

	/** For the menu: how many ended or end soon, or null when the page is not for this person or there is no license to list. */
	public static function menu( $today = null ) {
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			return null;
		}
		$g = self::groups( $today );
		return array_filter( $g ) ? count( $g['ended'] ) + count( $g['soon'] ) : null;
	}

	public static function render( $today = null ) {
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$today  = $today ?? self::today();
		$groups = self::groups( $today );
		$heads  = array(
			'ended' => array( __( 'Ended', 'songpress' ), 'red' ),
			'soon'  => array( __( 'Ends soon', 'songpress' ), 'gold' ),
			'later' => array( __( 'Later', 'songpress' ), 'green' ),
			'none'  => array( __( 'No end date', 'songpress' ), '' ),
		);
		$o = '<div class="songpress sp-app sp-editor sp-lic"><div class="spe-top"><h2>' . esc_html__( 'Cover licenses', 'songpress' ) . '</h2></div>'
			. '<p class="songpress-note">' . esc_html( sprintf( /* translators: 1, 2: how many days */ __( 'You get a notice in Notifications %1$s days before a license ends, %2$s days before, and once it has ended. A license with no end date gets no notice.', 'songpress' ), self::SOON, self::CLOSE ) ) . '</p>';
		if ( ! array_filter( $groups ) ) {
			return $o . '<p class="songpress-note">' . esc_html__( 'No version has a mechanical license yet. Add one in the Release section of a version marked Outside cover.', 'songpress' ) . '</p></div>';
		}
		foreach ( array_filter( $groups ) as $k => $rows ) {
			$o .= '<section class="slc-group"><h3>' . esc_html( $heads[ $k ][0] ) . ' <small>' . count( $rows ) . '</small></h3>';
			foreach ( $rows as $r ) {
				$o .= '<a class="slc-row" href="' . esc_url( Songpress_Editor::edit_url( (int) $r->id ) ) . '"><span class="slc-who"><b>' . esc_html( self::name( $r ) ) . '</b><small>' . esc_html( implode( ' · ', array_filter( array( $r->artist, $r->license_info ), 'strlen' ) ) ) . '</small></span>'
					. ( 'none' === $k ? '' : '<span class="slc-when"><b>' . esc_html( self::show_date( $r->license_end ) ) . '</b> <span class="spr-chip ' . $heads[ $k ][1] . '">' . esc_html( self::left_words( self::days_left( $r->license_end, $today ) ) ) . '</span></span>' ) . '</a>';
			}
			$o .= '</section>';
		}
		return $o . '</div>';
	}

	/** Look once a day, on the first request of that day. Two requests at once: only one looks. */
	public static function daily( $today = null ) {
		global $wpdb;
		$today = $today ?? self::today();
		if ( get_option( self::DAY ) === $today ) {
			return;
		}
		$lock = $wpdb->prefix . 'songpress_licenses';
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return;
		}
		update_option( self::DAY, $today );
		self::check( $today );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	/** The notice each license is due, if it has not had it. Several on one day make one notice. */
	public static function check( $today ) {
		$had  = (array) get_option( self::TOLD, array() );
		$told = array();
		$new  = array();
		$g    = self::groups( $today );
		foreach ( array_merge( $g['ended'], $g['soon'] ) as $r ) {
			$n                    = self::days_left( $r->license_end, $today );
			$told[ (int) $r->id ] = $r->license_end . ':' . ( $n < 0 ? 'ended' : ( $n <= self::CLOSE ? self::CLOSE : self::SOON ) );
			if ( ( $had[ (int) $r->id ] ?? '' ) !== $told[ (int) $r->id ] ) {
				$new[] = $r;
			}
		}
		if ( $told !== $had ) {
			update_option( self::TOLD, $told );
		}
		if ( 1 === count( $new ) ) {
			$r   = $new[0];
			$n   = self::days_left( $r->license_end, $today );
			$lic = '' !== $r->license_info ? sprintf( /* translators: %s: the license, as noted */ __( 'the license (%s)', 'songpress' ), $r->license_info ) : __( 'the license', 'songpress' );
			if ( $n < 0 ) {
				Songpress_Push::alert( __( 'Cover license ended', 'songpress' ), sprintf( /* translators: 1: a version, 2: "the license (HFA 1)", 3: a date */ __( '%1$s: %2$s ended %3$s.', 'songpress' ), self::name( $r ), $lic, self::show_date( $r->license_end ) ), self::url() );
				return;
			}
			$when = 0 === $n ? __( 'That is today.', 'songpress' ) : ( 1 === $n ? __( 'That is tomorrow.', 'songpress' ) : sprintf( /* translators: %s: how many days */ __( 'That is in %s days.', 'songpress' ), $n ) );
			Songpress_Push::alert( __( 'Cover license ends soon', 'songpress' ), sprintf( /* translators: 1: a version, 2: "the license (HFA 1)", 3: a date, 4: "That is in 14 days." */ __( '%1$s: %2$s ends %3$s. %4$s', 'songpress' ), self::name( $r ), $lic, self::show_date( $r->license_end ), $when ), self::url() );
		} elseif ( $new ) {
			$say = array();
			foreach ( array_slice( $new, 0, 3 ) as $r ) {
				$say[] = sprintf( /* translators: 1: a version, 2: a date */ $r->license_end < $today ? __( '%1$s ended %2$s', 'songpress' ) : __( '%1$s ends %2$s', 'songpress' ), self::name( $r ), self::show_date( $r->license_end ) );
			}
			if ( count( $new ) > 3 ) {
				$say[] = sprintf( /* translators: %s: how many more */ __( 'and %s more', 'songpress' ), count( $new ) - 3 );
			}
			Songpress_Push::alert( sprintf( /* translators: %s: how many */ __( '%s cover licenses need a look', 'songpress' ), count( $new ) ), implode( '; ', $say ) . '.', self::url() );
		}
	}
}
