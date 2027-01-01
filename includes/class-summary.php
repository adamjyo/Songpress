<?php
/**
 * A printable earnings summary for one person: what they earned and what was paid to them in a quarter, a year or all time.
 * Every figure comes from the same places the Money screen reads, so the two always say the same. It is for a person to read,
 * not an official form, and it sends nothing: a Manager prints or saves it.
 */
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

class Songpress_Summary {

	/** The address of the page. With no period it opens on the newest year with money in it. */
	public static function url( $name, $period = '' ) {
		return Songpress_Export::url( 'summary', array_filter( array( 'who' => Songpress_Money::person_key( $name ), 'period' => $period ), 'strlen' ) );
	}

	/** Whoever may open the Money screen may open this: it shows the same money. */
	public static function allowed() {
		return Songpress_Caps::can( 'money' );
	}

	/** 'all', a year ('2026') or a quarter ('2026-Q3'); '' for anything else. Pure. */
	public static function period( $p ) {
		$p = trim( (string) $p );
		return 'all' === $p || preg_match( '/^\d{4}$/', $p ) ? $p : Songpress_Money::quarter( $p );
	}

	/** Is a quarter inside a period? Pure. */
	public static function within( $quarter, $period ) {
		return 'all' === $period || (string) $quarter === $period || ( 4 === strlen( $period ) && substr( (string) $quarter, 0, 4 ) === $period );
	}

	/**
	 * What is left of $earned after $paid. Payments are whole cents and earnings are not, so each paid quarter can leave a fraction
	 * of a cent behind: that is rounding, not money owed. $n: how many quarters had a payment. Pure.
	 */
	public static function left( $earned, $paid, $n ) {
		$d = round( $earned - $paid, 2 );
		return abs( $d ) <= 0.005 * $n + 1e-9 ? 0.0 : $d;
	}

	/**
	 * One person's money in a period. Pure.
	 * $rows: earnings (quarter, src, total) as the Money screen reads them. $paid: quarter => amount paid toward that quarter.
	 * Nothing is rounded before it is added, so the quarters add up to the year and the years to all time.
	 */
	public static function of( array $rows, array $paid, $period ) {
		$out = array( 'earned' => 0.0, 'paid' => 0.0, 'src' => array(), 'parts' => array(), 'all_earned' => 0.0, 'all_paid' => 0.0 );
		$key = function ( $q ) use ( $period ) { // a year is shown by quarter, all time by year
			return 'all' === $period ? substr( (string) $q, 0, 4 ) : (string) $q;
		};
		foreach ( $rows as $r ) {
			$v                  = (float) $r->total;
			$out['all_earned'] += $v;
			if ( ! self::within( $r->quarter, $period ) ) {
				continue;
			}
			$out['earned']        += $v;
			$out['src'][ $r->src ] = ( $out['src'][ $r->src ] ?? 0.0 ) + $v;
			$k                     = $key( $r->quarter );
			$out['parts'][ $k ]    = $out['parts'][ $k ] ?? array( 'earned' => 0.0, 'paid' => 0.0, 'n' => 0 );
			$out['parts'][ $k ]['earned'] += $v;
		}
		foreach ( $paid as $q => $v ) {
			$out['all_paid'] += (float) $v;
			if ( ! self::within( $q, $period ) ) {
				continue;
			}
			$out['paid']        += (float) $v;
			$k                   = $key( $q );
			$out['parts'][ $k ]  = $out['parts'][ $k ] ?? array( 'earned' => 0.0, 'paid' => 0.0, 'n' => 0 );
			$out['parts'][ $k ]['paid'] += (float) $v;
			++$out['parts'][ $k ]['n'];
		}
		ksort( $out['parts'], SORT_STRING );
		arsort( $out['src'] );
		// All time is the Money screen's own Owed, to the cent; only a stray cent the other way is dropped.
		$all             = round( $out['all_earned'] - $out['all_paid'], 2 );
		$out['all_left'] = $all < 0 ? self::left( $out['all_earned'], $out['all_paid'], count( $paid ) ) : $all;
		$out['left']     = 'all' === $period ? $out['all_left'] : self::left( $out['earned'], $out['paid'], array_sum( array_column( $out['parts'], 'n' ) ) );
		return $out;
	}

	/**
	 * The payments behind the paid figure, oldest quarter first: rows of quarter, date and amount. Pure.
	 * Quarters up to $through are counted as paid in full whatever was entered, so they are not listed one by one.
	 * A quarter keeps one running row; the dated lines in its notes are its separate payments, used only when they add up to it.
	 */
	public static function payments( array $rows, $period, $through ) {
		$out = array();
		foreach ( $rows as $r ) {
			$q = $r->pay_year . '-Q' . $r->pay_quarter;
			if ( strcmp( $q, $through ) <= 0 || 'Correction' === trim( (string) $r->notes ) || ! self::within( $q, $period ) ) {
				continue;
			}
			$each = array();
			$sum  = 0.0;
			if ( preg_match_all( '/^(\d{4}-\d{2}-\d{2}): (\d+(?:\.\d+)?)(?=\s|$)/m', (string) $r->notes, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $x ) {
					$each[] = array( 'quarter' => $q, 'on' => $x[1], 'amount' => (float) $x[2] );
					$sum   += (float) $x[2];
				}
			}
			if ( ! $each || abs( $sum - (float) $r->amount ) > 0.004 ) {
				$each = array( array( 'quarter' => $q, 'on' => (string) $r->paid_on, 'amount' => (float) $r->amount ) );
			}
			$out = array_merge( $out, $each );
		}
		usort( $out, function ( $a, $b ) {
			return strcmp( $a['quarter'] . $a['on'], $b['quarter'] . $b['on'] );
		} );
		return $out;
	}

	/** '2026 Q3', '2026' or 'All time'. */
	public static function label( $period ) {
		return 'all' === $period ? __( 'All time', 'songpress' ) : str_replace( '-', ' ', (string) $period );
	}

	/** The months a period covers, in words. $have: the quarters with money, for all time. */
	private static function span( $period, array $have ) {
		if ( 'all' === $period ) {
			sort( $have );
			return $have ? sprintf( /* translators: 1: first quarter, 2: last quarter */ __( '%1$s to %2$s', 'songpress' ), self::label( $have[0] ), self::label( end( $have ) ) ) : '';
		}
		$year = substr( $period, 0, 4 );
		$m    = array( __( 'January to March', 'songpress' ), __( 'April to June', 'songpress' ), __( 'July to September', 'songpress' ), __( 'October to December', 'songpress' ) );
		return ( 4 === strlen( $period ) ? __( 'January to December', 'songpress' ) : $m[ (int) substr( $period, -1 ) - 1 ] ) . ' ' . $year;
	}

	/** A signed amount: money paid beyond what was earned reads as −$5.00. */
	private static function money( $n ) {
		$n = round( (float) $n, 2 );
		return ( $n < 0 ? '−' : '' ) . Songpress_Money::money( abs( $n ) );
	}

	private static function source( $src ) {
		return Songpress_Money::STREAMS[ $src ] ?? ( '' === (string) $src ? __( 'Other', 'songpress' ) : strtoupper( $src ) );
	}

	private static function day( $on ) {
		$t = preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $on ) && '0000' !== substr( (string) $on, 0, 4 ) ? strtotime( substr( $on, 0, 10 ) . ' 12:00:00 UTC' ) : false;
		return $t ? gmdate( 'M j, Y', $t ) : __( 'No date', 'songpress' );
	}

	/** The whole page, selector and all. */
	public static function page() {
		$grid  = Songpress_Money::person_grid();
		$paid  = Songpress_Money::paid_cells();
		$names = array();
		$have  = array(); // person => the quarters with money
		foreach ( $grid as $r ) {
			$names[ $r->person_key ]                = $r->person;
			$have[ $r->person_key ][ $r->quarter ] = 1;
		}
		foreach ( $paid as $k => $qs ) {
			$names[ $k ] = $names[ $k ] ?? $k; // as on the Money screen
			$have[ $k ]  = ( $have[ $k ] ?? array() ) + array_fill_keys( array_keys( $qs ), 1 );
		}
		uasort( $names, 'strcasecmp' );
		$who = Songpress_Money::person_key( sanitize_text_field( wp_unslash( $_GET['who'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by Songpress_Export::page().
		$all = array();
		foreach ( $have as $qs ) {
			$all += $qs;
		}
		$all = array_filter( array_map( 'strval', array_keys( $all ) ), 'strlen' );
		rsort( $all );
		$mine = array_filter( array_map( 'strval', array_keys( $have[ $who ] ?? array() ) ), 'strlen' );
		$per  = self::period( sanitize_text_field( wp_unslash( $_GET['period'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $per ) {
			$per = $mine ? substr( max( $mine ), 0, 4 ) : 'all';
		}
		$body = isset( $names[ $who ] )
			? self::body( $names[ $who ], $per, self::of( array_values( array_filter( $grid, function ( $r ) use ( $who ) {
				return (string) $r->person_key === $who;
			} ) ), $paid[ $who ] ?? array(), $per ), self::payments( (array) Songpress_Money::payments_of( $who ), $per, Songpress_Money::band_settled_through() ), $mine )
			: '<p class="mut">' . esc_html( $names ? __( 'Choose a person above.', 'songpress' ) : __( 'No earnings yet. They appear when statements are loaded on the Upload / Download page.', 'songpress' ) ) . '</p>';
		$title = isset( $names[ $who ] ) ? sprintf( /* translators: 1: person, 2: period */ __( 'Earnings summary, %1$s, %2$s', 'songpress' ), $names[ $who ], self::label( $per ) ) : __( 'Earnings summary', 'songpress' );
		return Songpress_Export::shell( $body, 'portrait', $title, self::picker( $names, $who, $all, $per ), add_query_arg( array( 'sp_page' => 'money' ), Songpress_Access::app_url() ) );
	}

	/** The person and the period, in the bar that is not printed. Changing either opens that summary. */
	private static function picker( array $names, $who, array $quarters, $per ) {
		$opt = function ( $v, $label ) use ( $per ) {
			return '<option value="' . esc_attr( $v ) . '"' . ( (string) $v === $per ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		};
		$years = array_values( array_unique( array_map( function ( $q ) {
			return substr( $q, 0, 4 );
		}, $quarters ) ) );
		if ( 4 === strlen( $per ) && ! in_array( $per, $years, true ) ) {
			$years[] = $per;
		} elseif ( 7 === strlen( $per ) && ! in_array( $per, $quarters, true ) ) {
			$quarters[] = $per;
		}
		rsort( $years );
		rsort( $quarters );
		$o = '<form method="get" class="pick" action="' . esc_url( home_url( '/' ) ) . '"><input type="hidden" name="sp_export" value="summary"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'songpress_export' ) ) . '">'
			. '<label>' . esc_html__( 'Person', 'songpress' ) . ' <select name="who" onchange="this.form.submit()">';
		if ( ! isset( $names[ $who ] ) ) {
			$o .= '<option value="" selected>' . esc_html__( 'Choose', 'songpress' ) . '</option>';
		}
		foreach ( $names as $k => $n ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . ( (string) $k === $who ? ' selected' : '' ) . '>' . esc_html( $n ) . '</option>';
		}
		$o .= '</select></label><label>' . esc_html__( 'Period', 'songpress' ) . ' <select name="period" onchange="this.form.submit()">' . $opt( 'all', self::label( 'all' ) ) . '<optgroup label="' . esc_attr__( 'Year', 'songpress' ) . '">';
		foreach ( $years as $y ) {
			$o .= $opt( $y, $y );
		}
		$o .= '</optgroup><optgroup label="' . esc_attr__( 'Quarter', 'songpress' ) . '">';
		foreach ( $quarters as $q ) {
			$o .= $opt( $q, self::label( $q ) );
		}
		return $o . '</optgroup></select></label></form>';
	}

	private static function body( $name, $per, array $s, array $pays, array $mine ) {
		$through = Songpress_Money::band_settled_through();
		$span    = self::span( $per, $mine );
		$o       = '<section class="sumry"><header><div class="hd"><div class="lab">' . esc_html__( 'Earnings summary', 'songpress' ) . '</div><h1>' . esc_html( $name ) . '</h1><div class="meta">' . esc_html( get_bloginfo( 'name' ) ) . '</div></div>'
			. '<div class="r"><h1>' . esc_html( self::label( $per ) ) . '</h1><div class="meta">' . esc_html( $span ) . '</div></div></header>';
		$o .= '<div class="figs"><div><span>' . esc_html__( 'Earned', 'songpress' ) . '</span><b>' . esc_html( self::money( $s['earned'] ) ) . '</b></div><div><span>' . esc_html__( 'Paid', 'songpress' ) . '</span><b>' . esc_html( self::money( $s['paid'] ) ) . '</b></div>'
			. '<div><span>' . esc_html( $s['left'] < 0 ? __( 'Paid ahead', 'songpress' ) : __( 'Still owed', 'songpress' ) ) . '</span><b>' . esc_html( Songpress_Money::money( abs( $s['left'] ) ) ) . '</b></div></div>';
		if ( ! $s['parts'] ) {
			$o .= '<p class="mut note">' . esc_html__( 'Nothing was earned or paid for this period.', 'songpress' ) . '</p>';
		}
		$off = false; // do the printed cents add up to the printed total?
		$sum = function ( array $list, $total ) use ( &$off ) {
			$c = 0;
			foreach ( $list as $v ) {
				$c += (int) round( 100 * round( (float) $v, 2 ) );
			}
			$off = $off || $c !== (int) round( 100 * round( (float) $total, 2 ) );
		};
		$foot = '<tr class="tot"><td>' . esc_html__( 'Total', 'songpress' ) . '</td>';
		if ( $s['src'] ) {
			$o .= '<div class="lab">' . esc_html__( 'Where it came from', 'songpress' ) . '</div><table class="grid"><thead><tr><th>' . esc_html__( 'Source', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Earned', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $s['src'] as $k => $v ) {
				$o .= '<tr><td>' . esc_html( self::source( $k ) ) . '</td><td class="r">' . esc_html( self::money( $v ) ) . '</td></tr>';
			}
			$sum( $s['src'], $s['earned'] );
			$o .= $foot . '<td class="r">' . esc_html( self::money( $s['earned'] ) ) . '</td></tr></tbody></table>';
		}
		if ( $s['parts'] && 7 !== strlen( $per ) ) {
			$o .= '<div class="lab">' . esc_html( 'all' === $per ? __( 'Year by year', 'songpress' ) : __( 'Quarter by quarter', 'songpress' ) ) . '</div><table class="grid"><thead><tr><th>' . esc_html( 'all' === $per ? __( 'Year', 'songpress' ) : __( 'Quarter', 'songpress' ) ) . '</th><th class="r">' . esc_html__( 'Earned', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Paid', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Still owed', 'songpress' ) . '</th></tr></thead><tbody>';
			$left = array();
			foreach ( $s['parts'] as $k => $p ) {
				$left[] = self::left( $p['earned'], $p['paid'], $p['n'] );
				$o     .= '<tr><td>' . esc_html( '' === (string) $k ? __( 'No date', 'songpress' ) : self::label( $k ) ) . '</td><td class="r">' . esc_html( self::money( $p['earned'] ) ) . '</td><td class="r">' . esc_html( self::money( $p['paid'] ) ) . '</td><td class="r">' . esc_html( self::money( end( $left ) ) ) . '</td></tr>';
			}
			$sum( array_column( $s['parts'], 'earned' ), $s['earned'] );
			$sum( array_column( $s['parts'], 'paid' ), $s['paid'] );
			$sum( $left, $s['left'] );
			$o .= $foot . '<td class="r">' . esc_html( self::money( $s['earned'] ) ) . '</td><td class="r">' . esc_html( self::money( $s['paid'] ) ) . '</td><td class="r">' . esc_html( self::money( $s['left'] ) ) . '</td></tr></tbody></table>';
		}
		$listed  = array_sum( array_column( $pays, 'amount' ) );
		$settled = round( $s['paid'] - $listed, 2 );
		if ( $pays || $settled > 0.004 ) {
			$o .= '<div class="lab">' . esc_html__( 'Payments', 'songpress' ) . '</div><table class="grid"><thead><tr><th>' . esc_html__( 'Date paid', 'songpress' ) . '</th><th>' . esc_html__( 'For', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Amount', 'songpress' ) . '</th></tr></thead><tbody>';
			if ( $settled > 0.004 ) {
				$o .= '<tr><td>' . esc_html__( 'Paid in full', 'songpress' ) . '</td><td>' . esc_html( 7 === strlen( $per ) ? self::label( $per ) : sprintf( /* translators: %s: quarter */ __( 'Through %s', 'songpress' ), self::label( 4 === strlen( $per ) ? min( $per . '-Q4', $through ) : $through ) ) ) . '</td><td class="r">' . esc_html( self::money( $settled ) ) . '</td></tr>';
			}
			foreach ( $pays as $p ) {
				$o .= '<tr><td>' . esc_html( self::day( $p['on'] ) ) . '</td><td>' . esc_html( self::label( $p['quarter'] ) ) . '</td><td class="r">' . esc_html( self::money( $p['amount'] ) ) . '</td></tr>';
			}
			$o .= '<tr class="tot"><td colspan="2">' . esc_html__( 'Total', 'songpress' ) . '</td><td class="r">' . esc_html( self::money( $s['paid'] ) ) . '</td></tr></tbody></table>';
		}
		if ( 'all' !== $per ) {
			$o .= '<p class="bal">' . esc_html( $s['all_left'] < 0 ? sprintf( /* translators: %s: money */ __( 'Paid ahead over all quarters: %s', 'songpress' ), Songpress_Money::money( abs( $s['all_left'] ) ) ) : sprintf( /* translators: %s: money */ __( 'Still owed over all quarters: %s', 'songpress' ), Songpress_Money::money( $s['all_left'] ) ) ) . '</p>';
		}
		$notes = array( __( 'A payment counts in the quarter it was paid for, even when it was sent later.', 'songpress' ) );
		if ( $settled > 0.004 ) {
			$notes[] = sprintf( /* translators: %s: quarter */ __( 'Everything earned through %s counts as paid in full.', 'songpress' ), self::label( $through ) );
		}
		if ( $off ) {
			$notes[] = __( 'Lines are rounded to the cent, so they can differ from a total by a cent or two.', 'songpress' );
		}
		return $o . '<p class="mut note">' . esc_html( implode( ' ', $notes ) ) . ' ' . esc_html( sprintf( /* translators: %s: date */ __( 'Prepared %s.', 'songpress' ), wp_date( 'M j, Y' ) ) ) . '</p></section>';
	}
}
