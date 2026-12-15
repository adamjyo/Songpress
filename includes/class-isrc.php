<?php
/**
 * ISRC check (Adam, 2026-12-15: "look for inconsistencies throughout the system based on ISRC and fix them").
 *
 * An ISRC names one recording, so every DistroKid line that carries it belongs to the work that holds that ISRC.
 * Statement lines whose ISRC was not entered yet were matched by title instead, and land on the oldest work with that
 * title, usually the original. This pass goes through every DistroKid line by its ISRC:
 *  - held by one work: lines (and their money) sitting on any other work move to it;
 *  - held by no work: when its lines sit on one version that has no ISRC, that version gets it; when they sit on an
 *    original whose family has exactly one version without an ISRC, that version gets it and the lines move there;
 *  - held by several works: nothing is guessed; it is listed on the Health screen.
 * Money moves by quarter (DistroKid earnings), and people's DistroKid shares follow it.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Isrc {

	/** A code with only letters and digits, upper case. */
	public static function norm( $code ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	/** 'YYYY-MM' to 'YYYY-Qn'. */
	public static function quarter_of_month( $month ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})/', (string) $month, $m ) ) {
			return '';
		}
		return $m[1] . '-Q' . (int) ceil( (int) $m[2] / 3 );
	}

	/** ISRC => list of song ids that hold it. */
	public static function holders() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT i.song_id, i.value FROM ' . self::t( 'identifiers' ) . ' i JOIN ' . self::t( 'songs' ) . " s ON s.id = i.song_id WHERE i.kind = 'isrc'" ) as $r ) { // phpcs:ignore WordPress.DB
			$c = self::norm( $r->value );
			if ( '' !== $c && ! in_array( (int) $r->song_id, $out[ $c ] ?? array(), true ) ) {
				$out[ $c ][] = (int) $r->song_id;
			}
		}
		return $out;
	}

	/**
	 * Move DistroKid money of $amt for $quarter from one work to another, with people's shares.
	 */
	public static function shift( $from, $to, $quarter, $amt ) {
		global $wpdb;
		$e   = self::t( 'earnings' );
		$p   = self::t( 'person_earnings' );
		if ( ! (int) $from ) {
			$old  = (float) $amt; // nothing to take away: the line was never counted
			$left = $old;
		} else {
			$old  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT amount FROM {$e} WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", (int) $from, $quarter ) ); // phpcs:ignore WordPress.DB
			$amt  = min( (float) $amt, max( 0.0, $old ) );
			$left = $old - $amt;
		}
		if ( $amt <= 0 ) {
			return 0.0;
		}
		if ( ! (int) $from ) {
			// nothing on another work changes
		} elseif ( $left < 0.005 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$e} WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", (int) $from, $quarter ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$e} SET amount = %f WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", $left, (int) $from, $quarter ) ); // phpcs:ignore WordPress.DB
		}
		$has = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$e} WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", (int) $to, $quarter ) ); // phpcs:ignore WordPress.DB
		if ( $has ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$e} SET amount = amount + %f WHERE id = %d", $amt, (int) $has ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->insert( $e, array( 'song_id' => (int) $to, 'quarter' => $quarter, 'src' => 'distrokid', 'amount' => $amt ) );
		}
		// People's shares: the old work's shares shrink in proportion; the new work's are worked out from its own credits.
		$frac = $old > 0 ? $left / $old : 0;
		if ( ! (int) $from ) {
			// no shares to shrink
		} elseif ( $left < 0.005 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$p} WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", (int) $from, $quarter ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$p} SET amount = amount * %f WHERE song_id = %d AND quarter = %s AND src = 'distrokid'", $frac, (int) $from, $quarter ) ); // phpcs:ignore WordPress.DB
		}
		if ( class_exists( 'Songpress_Uploads' ) ) {
			foreach ( Songpress_Uploads::people_rows( (int) $to, $quarter, 'distrokid', $amt ) as $row ) {
				$wpdb->insert( $p, array_combine( array( 'person', 'person_key', 'work_title', 'song_id', 'quarter', 'src', 'amount' ), $row ) );
			}
		}
		return $amt;
	}

	/**
	 * Run the whole check. Returns and stores the report (option songpress_isrc_report).
	 */
	public static function fix_all() {
		global $wpdb;
		$st      = self::t( 'stats' );
		$songs   = self::t( 'songs' );
		$holders = self::holders();
		$rep     = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'moved_lines' => 0, 'moved_amount' => 0.0, 'learned' => array(), 'several' => array(), 'unplaced' => array() );
		$lines   = (array) $wpdb->get_results( "SELECT id, isrc, song_id, month, earnings, title FROM {$st} WHERE isrc <> ''" ); // phpcs:ignore WordPress.DB
		$by      = array();
		foreach ( $lines as $l ) {
			$c = self::norm( $l->isrc );
			if ( '' !== $c ) {
				$by[ $c ][] = $l;
			}
		}
		foreach ( $by as $code => $ls ) {
			$h = $holders[ $code ] ?? array();
			if ( count( $h ) > 1 ) {
				$rep['several'][ $code ] = $h;
				continue;
			}
			if ( ! $h ) {
				$on = array_values( array_unique( array_map( function ( $l ) {
					return (int) $l->song_id;
				}, $ls ) ) );
				$home = 0;
				if ( 1 === count( $on ) && $on[0] ) {
					$s = $wpdb->get_row( $wpdb->prepare( "SELECT id, family_id, version_no, serial FROM {$songs} WHERE id = %d", $on[0] ) ); // phpcs:ignore WordPress.DB
					if ( $s ) {
						$free = function ( $id ) use ( $wpdb ) {
							return ! $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t( 'identifiers' ) . " WHERE song_id = %d AND kind = 'isrc' AND TRIM(value) <> '' LIMIT 1", (int) $id ) ); // phpcs:ignore WordPress.DB
						};
						if ( (int) $s->version_no > 0 && $free( $s->id ) ) {
							$home = (int) $s->id;
						} elseif ( 0 === (int) $s->version_no ) {
							$cands = array_values( array_filter( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$songs} WHERE family_id = %d AND version_no > 0", (int) $s->family_id ) ) ), $free ) ); // phpcs:ignore WordPress.DB
							if ( 1 === count( $cands ) ) {
								$home = $cands[0];
							}
						}
					}
				}
				if ( ! $home ) {
					$rep['unplaced'][ $code ] = array( (string) $ls[0]->title, $on, round( array_sum( array_map( function ( $l ) {
						return (float) $l->earnings;
					}, $ls ) ), 2 ) );
					continue;
				}
				$wpdb->insert( self::t( 'identifiers' ), array( 'song_id' => $home, 'kind' => 'isrc', 'value' => $code ) );
				$holders[ $code ]  = array( $home );
				$h                 = array( $home );
				$rep['learned'][]  = array( $code, (string) $wpdb->get_var( $wpdb->prepare( "SELECT serial FROM {$songs} WHERE id = %d", $home ) ) ); // phpcs:ignore WordPress.DB
			}
			$to  = (int) $h[0];
			$sum = array();
			foreach ( $ls as $l ) {
				if ( (int) $l->song_id === $to ) {
					continue;
				}
				$q = self::quarter_of_month( $l->month );
				if ( '' !== $q && (int) $l->song_id ) { // a line no work matched (song 0) only gets its store figures placed: its money may be counted elsewhere already (old catalog import), so none is added
					$sum[ (int) $l->song_id . '|' . $q ] = ( $sum[ (int) $l->song_id . '|' . $q ] ?? 0 ) + (float) $l->earnings;
				}
				$wpdb->update( $st, array( 'song_id' => $to ), array( 'id' => (int) $l->id ) );
				++$rep['moved_lines'];
			}
			foreach ( $sum as $k => $amt ) {
				list( $from, $q )     = explode( '|', $k );
				$rep['moved_amount'] += self::shift( (int) $from, $to, $q, $amt );
			}
		}
		// The same ISRC typed on more than one work, even with no sales lines yet.
		foreach ( $holders as $code => $h ) {
			if ( count( $h ) > 1 ) {
				$rep['several'][ $code ] = $h;
			}
		}
		uasort( $rep['unplaced'], function ( $a, $b ) {
			return $b[2] <=> $a[2];
		} );
		$rep['moved_amount'] = round( $rep['moved_amount'], 2 );
		update_option( 'songpress_isrc_report', $rep, false );
		if ( class_exists( 'Songpress_Audit' ) && ( $rep['moved_lines'] || $rep['learned'] ) ) {
			Songpress_Audit::log( 'money', 'ISRC check', '', array( 'lines moved' => $rep['moved_lines'], 'money moved' => $rep['moved_amount'], 'ISRCs added' => count( $rep['learned'] ) ) );
		}
		return $rep;
	}

	/** The Health screen's list: what the last check did and what it left for a person. */
	public static function report_html() {
		$r = get_option( 'songpress_isrc_report' );
		if ( ! is_array( $r ) ) {
			return '';
		}
		$serial = function ( $id ) {
			if ( ! (int) $id ) {
				return __( 'no work (left out of income)', 'songpress' );
			}
			$s = Songpress_Songs::get( (int) $id );
			return $s ? $s->serial . ' ' . $s->title : '#' . (int) $id;
		};
		$o  = '<h3>' . esc_html__( 'ISRC check', 'songpress' ) . '</h3><p class="spe-help">' . esc_html( sprintf( /* translators: 1: time, 2: lines, 3: money, 4: codes */ __( 'Last run %1$s UTC: %2$d sales lines moved to the work holding their ISRC (%3$s), %4$d ISRCs added to versions.', 'songpress' ), $r['at'], (int) $r['moved_lines'], Songpress_Money::money( $r['moved_amount'] ), count( (array) $r['learned'] ) ) ) . '</p>';
		if ( ! empty( $r['several'] ) ) {
			$o .= '<h4>' . esc_html__( 'The same ISRC on more than one work (fix by hand)', 'songpress' ) . '</h4><ul class="spa-list">';
			foreach ( $r['several'] as $code => $ids ) {
				$o .= '<li><b>' . esc_html( $code ) . '</b> ' . esc_html( implode( ', ', array_map( $serial, (array) $ids ) ) ) . '</li>';
			}
			$o .= '</ul>';
		}
		if ( ! empty( $r['unplaced'] ) ) {
			$o .= '<h4>' . esc_html( sprintf( /* translators: %d: count */ __( 'DistroKid ISRCs not in SongPress: %d (enter each on the right version, then press Check ISRCs now)', 'songpress' ), count( $r['unplaced'] ) ) ) . '</h4><ul class="spa-list">';
			foreach ( $r['unplaced'] as $code => $d ) {
				$o .= '<li><b>' . esc_html( $code ) . '</b> ' . esc_html( $d[0] ) . ' &middot; ' . esc_html( Songpress_Money::money( $d[2] ) ) . ' &middot; ' . esc_html__( 'now on', 'songpress' ) . ' ' . esc_html( implode( ', ', array_map( $serial, (array) $d[1] ) ) ) . '</li>';
			}
			$o .= '</ul>';
		}
		return $o;
	}
}
