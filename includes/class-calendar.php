<?php
defined( 'ABSPATH' ) || exit;

/**
 * Writing calendar: a year of songwriting at a glance, like the Calendar tab of the old catalog sheet. One column per
 * month, one row per day, and beside each day the number of works written that day. A work's day is its "Written on"
 * date, which every version of the work shares, so a work counts once however many versions it has. Archived works
 * are left out. Hovering (or tabbing to) a day lists its works, each a link to the editor.
 */
class Songpress_Calendar {

	/**
	 * A written date as YYYY-MM-DD, or '' when it is not a whole, real day. Reads the same forms as the date fields in
	 * the editor (assets/datefields.js): 2026-03-08, 2026/3/8, 3/8/2026, 3/8/26, Mar 8, 2026, 8 March 2026, 20260308.
	 * A year or a month alone (2019, 2019-05) is not a day. Pure.
	 */
	public static function day( $s ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return '';
		}
		$mon = array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
		$fmt = function ( $y, $m, $d ) {
			$y = (int) $y;
			if ( $y < 100 ) {
				$y += 2000;
			}
			return checkdate( (int) $m, (int) $d, $y ) ? sprintf( '%04d-%02d-%02d', $y, (int) $m, (int) $d ) : '';
		};
		if ( preg_match( '~(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})~', $s, $m ) ) {
			return $fmt( $m[1], $m[2], $m[3] );
		}
		if ( preg_match( '~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})\b~', $s, $m ) ) {
			return $fmt( $m[3], $m[1], $m[2] );
		}
		if ( preg_match( '~([a-z]{3})[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})~i', $s, $m ) && isset( $mon[ strtolower( $m[1] ) ] ) ) {
			return $fmt( $m[3], $mon[ strtolower( $m[1] ) ], $m[2] );
		}
		if ( preg_match( '~(\d{1,2})(?:st|nd|rd|th)?\s+([a-z]{3})[a-z]*\.?,?\s+(\d{4})~i', $s, $m ) && isset( $mon[ strtolower( $m[2] ) ] ) ) {
			return $fmt( $m[3], $mon[ strtolower( $m[2] ) ], $m[1] );
		}
		if ( preg_match( '~^(\d{4})(\d{2})(\d{2})$~', $s, $m ) ) {
			return $fmt( $m[1], $m[2], $m[3] );
		}
		return '';
	}

	/**
	 * Works by the day they were written. $rows are songs (id, family_id, version_no, serial, title, release_title,
	 * writing_date). A work's day is the original's date, or, when the original has none, the first version that has one.
	 * Returns array(
	 *   'days'    => array( 'YYYY-MM-DD' => array( array( 'id', 'serial', 'title' ), ... ) ), works sorted by serial,
	 *   'years'   => array( YYYY => works written that year ), newest first,
	 *   'undated' => works with no whole day written on them,
	 *   'works'   => works in all,
	 * ). Pure.
	 */
	public static function tally( array $rows ) {
		$fam = array();
		foreach ( $rows as $r ) {
			$r = (object) $r;
			$fam[ (int) $r->family_id ][] = $r;
		}
		$days    = array();
		$years   = array();
		$undated = 0;
		foreach ( $fam as $list ) {
			usort( $list, function ( $a, $b ) {
				return (int) $a->version_no - (int) $b->version_no;
			} );
			$pick = null;
			$day  = '';
			foreach ( $list as $r ) {
				$d = self::day( $r->writing_date ?? '' );
				if ( '' !== $d ) {
					$pick = $r;
					$day  = $d;
					break;
				}
			}
			if ( '' === $day ) {
				$undated++;
				continue;
			}
			$root  = 0 === (int) $list[0]->version_no ? $list[0] : $pick; // link to the original when there is one
			$title = trim( (string) ( $root->title ?? '' ) );
			if ( '' === $title ) {
				$title = trim( (string) ( $pick->title ?? '' ) );
			}
			if ( '' === $title ) {
				$title = trim( (string) ( $pick->release_title ?? '' ) );
			}
			$days[ $day ][] = array(
				'id'     => (int) $root->id,
				'serial' => (string) $root->serial,
				'title'  => $title,
			);
			$y           = (int) substr( $day, 0, 4 );
			$years[ $y ] = ( $years[ $y ] ?? 0 ) + 1;
		}
		foreach ( $days as $d => $list ) {
			usort( $list, function ( $a, $b ) {
				return strcmp( $a['serial'], $b['serial'] );
			} );
			$days[ $d ] = $list;
		}
		ksort( $days );
		krsort( $years );
		return array( 'days' => $days, 'years' => $years, 'undated' => $undated, 'works' => count( $fam ) );
	}

	/** How strong a day's cell is: 1 for one work, 2 for two or three, 3 for four to six, 4 for seven or more. Pure. */
	public static function level( $n ) {
		$n = (int) $n;
		return $n <= 0 ? 0 : ( $n < 2 ? 1 : ( $n < 4 ? 2 : ( $n < 7 ? 3 : 4 ) ) );
	}

	/** The years the year menu offers: every year with writing, this year and the one shown, newest first. Pure. */
	public static function year_choices( array $years, $this_year, $shown ) {
		$all = array_keys( $years );
		$all[] = (int) $this_year;
		$all[] = (int) $shown;
		$all   = array_values( array_unique( array_map( 'intval', $all ) ) );
		rsort( $all );
		return $all;
	}

	/** The numbers over the calendar for one year: works written, days with writing, the busiest day. Pure. */
	public static function summary( array $days, $year ) {
		$works = 0;
		$on    = 0;
		$best  = '';
		$most  = 0;
		$pre   = sprintf( '%04d-', (int) $year );
		foreach ( $days as $d => $list ) {
			if ( 0 !== strpos( $d, $pre ) ) {
				continue;
			}
			$n = count( $list );
			$works += $n;
			$on++;
			if ( $n > $most ) {
				$most = $n;
				$best = $d;
			}
		}
		return array( 'works' => $works, 'days' => $on, 'best' => $best, 'most' => $most );
	}

	/** Every work that is not archived, with what the calendar needs. */
	public static function rows() {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT id, family_id, version_no, serial, title, release_title, writing_date FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE archived_at IS NULL' ); // phpcs:ignore WordPress.DB
	}

	private static function url( $year ) {
		return Songpress_Screens::url( 'calendar', array( 'sp_year' => (int) $year ) );
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'view_all' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'You do not have access to this screen.', 'songpress' ) . '</p></div>';
		}
		$t    = self::tally( self::rows() );
		$now  = (int) ( function_exists( 'current_time' ) ? current_time( 'Y' ) : gmdate( 'Y' ) );
		$year = isset( $_GET['sp_year'] ) ? (int) $_GET['sp_year'] : $now; // phpcs:ignore WordPress.Security.NonceVerification -- only picks a year to show.
		$year = ( $year >= 1900 && $year <= 2200 ) ? $year : $now;
		return self::page( $t, $year, $now );
	}

	/** The page for one year. Separate from render() so it can be tested without a database. */
	public static function page( array $t, $year, $now ) {
		$sum   = self::summary( $t['days'], $year );
		$today = function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$menu = '<form method="get" class="spcal-yform" action="' . esc_url( Songpress_Screens::url( 'calendar' ) ) . '">'
			. '<input type="hidden" name="sp_page" value="calendar">'
			. '<a class="spcal-step" href="' . esc_url( self::url( $year - 1 ) ) . '" title="' . esc_attr( (string) ( $year - 1 ) ) . '" aria-label="' . esc_attr__( 'Year before', 'songpress' ) . '">&lsaquo;</a>'
			. '<label class="spcal-ylab"><select name="sp_year" class="spcal-year" aria-label="' . esc_attr__( 'Year', 'songpress' ) . '" onchange="this.form.submit()">';
		foreach ( self::year_choices( $t['years'], $now, $year ) as $y ) {
			$n     = (int) ( $t['years'][ $y ] ?? 0 );
			$menu .= '<option value="' . (int) $y . '"' . ( $y === (int) $year ? ' selected' : '' ) . '>' . (int) $y . ( $n ? ' · ' . esc_html( number_format_i18n( $n ) ) : '' ) . '</option>';
		}
		$menu .= '</select></label>'
			. '<a class="spcal-step" href="' . esc_url( self::url( $year + 1 ) ) . '" title="' . esc_attr( (string) ( $year + 1 ) ) . '" aria-label="' . esc_attr__( 'Year after', 'songpress' ) . '">&rsaquo;</a>'
			. '<noscript><button type="submit" class="spe-btn">' . esc_html__( 'Show', 'songpress' ) . '</button></noscript></form>';
		$cards = '<ul class="songpress-stats spm-cards"><li>' . esc_html__( 'Works written', 'songpress' ) . '<strong>' . esc_html( number_format_i18n( $sum['works'] ) ) . '</strong></li>'
			. '<li>' . esc_html__( 'Days with writing', 'songpress' ) . '<strong>' . esc_html( number_format_i18n( $sum['days'] ) ) . '</strong></li>'
			. '<li>' . esc_html__( 'Busiest day', 'songpress' ) . '<strong>' . ( '' !== $sum['best'] ? esc_html( gmdate( 'M j', strtotime( $sum['best'] . ' 00:00:00 UTC' ) ) . ' · ' . $sum['most'] ) : '&ndash;' ) . '</strong></li></ul>';
		$o = '<div class="songpress sp-app sp-editor spcal"><div class="spe-top spm-topcards"><h2>' . esc_html__( 'Writing calendar', 'songpress' ) . '</h2>' . $menu . $cards . '</div>';
		if ( $t['undated'] > 0 ) {
			$o .= '<p class="spe-help spcal-note">' . esc_html( sprintf( /* translators: %s: how many works */ _n( '%s work has no Written on date, so it is not on the calendar.', '%s works have no Written on date, so they are not on the calendar.', $t['undated'], 'songpress' ), number_format_i18n( $t['undated'] ) ) ) . '</p>';
		}
		$o .= '<div class="spcal-scroll"><div class="spcal-grid">';
		for ( $m = 1; $m <= 12; $m++ ) {
			$first = strtotime( sprintf( '%04d-%02d-01 00:00:00 UTC', $year, $m ) );
			$last  = (int) gmdate( 't', $first );
			$mtot  = 0;
			$cells = '';
			for ( $d = 1; $d <= $last; $d++ ) {
				$key   = sprintf( '%04d-%02d-%02d', $year, $m, $d );
				$at    = $first + ( $d - 1 ) * 86400;
				$list  = $t['days'][ $key ] ?? array();
				$n     = count( $list );
				$mtot += $n;
				$wd    = gmdate( 'D', $at );
				$cells .= '<div class="spcal-d' . ( $n ? ' has' : '' ) . ( in_array( $wd, array( 'Sat', 'Sun' ), true ) ? ' we' : '' ) . ( $m > 6 ? ' r' : '' ) . ( $d > 20 ? ' up' : '' ) . ( $key === $today ? ' td' : '' ) . '"><span class="spcal-dn"><i>' . esc_html( $wd ) . '</i><b>' . (int) $d . '</b></span>';
				if ( $n ) {
					$long   = gmdate( 'l, F j, Y', $at );
					$cells .= '<button type="button" class="spcal-n spcal-l' . self::level( $n ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: a day, 2: how many works */ _n( '%1$s: %2$s work', '%1$s: %2$s works', $n, 'songpress' ), $long, number_format_i18n( $n ) ) ) . '">' . (int) $n . '</button>'
						. '<div class="spcal-pop" role="group" aria-label="' . esc_attr( $long ) . '"><b>' . esc_html( $long ) . '</b><ul>';
					foreach ( $list as $w ) {
						$cells .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( $w['id'] ) ) . '"><span class="sp-serial">' . esc_html( $w['serial'] ) . '</span> ' . esc_html( '' !== $w['title'] ? $w['title'] : __( '(no title)', 'songpress' ) ) . '</a></li>';
					}
					$cells .= '</ul></div>';
				} else {
					$cells .= '<span class="spcal-n"></span>';
				}
				$cells .= '</div>';
			}
			$o .= '<section class="spcal-m"><h3>' . esc_html( gmdate( 'F', $first ) ) . ( $mtot ? ' <small>' . esc_html( number_format_i18n( $mtot ) ) . '</small>' : '' ) . '</h3>' . $cells . '</section>';
		}
		return $o . '</div></div></div>';
	}
}
