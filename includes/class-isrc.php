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
 *  - held by several works: nothing is guessed; it is listed on the Health screen, where one press keeps it on one of them.
 * Money moves by quarter (DistroKid earnings), and people's DistroKid shares follow it.
 *
 * One ISRC, one work (Adam, 2026-12-27): the editor, Corrections and bringing a work back from a backup all ask other_holder()
 * before a work gets an ISRC, and leave the number out, naming the work that has it, when another work does.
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

	/* ---------- one ISRC, one work ---------- */

	/**
	 * The work, other than this one, that has an ISRC, or 0. Codes are compared by their letters and digits only. This work's own
	 * original does not count: an original holds no ISRC, so its version may take the number from it (see off_root()).
	 */
	public static function other_holder( $code, $song_id ) {
		$ids = array_diff( self::holders()[ self::norm( $code ) ] ?? array(), array( (int) $song_id ) );
		$me  = $ids ? Songpress_Songs::get( (int) $song_id ) : null;
		foreach ( $ids as $id ) {
			$s = Songpress_Songs::get( $id );
			if ( $s && ! ( $me && 0 === (int) $s->version_no && (int) $s->family_id === (int) $me->family_id ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/** Take an ISRC off a version's own original, because the version has it now. */
	public static function off_root( $code, $song_id ) {
		$me = Songpress_Songs::get( (int) $song_id );
		if ( ! $me || 0 === (int) $me->version_no ) {
			return;
		}
		foreach ( self::holders()[ self::norm( $code ) ] ?? array() as $id ) {
			$s = (int) $id === (int) $me->id ? null : Songpress_Songs::get( $id );
			if ( $s && 0 === (int) $s->version_no && (int) $s->family_id === (int) $me->family_id ) {
				self::take_off( $code, $id, (int) $me->id );
			}
		}
	}

	/** Take an ISRC off one work, with a line in its history saying which work keeps it. */
	private static function take_off( $code, $id, $keeper ) {
		global $wpdb;
		$t = self::t( 'identifiers' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, value FROM {$t} WHERE song_id = %d AND kind = 'isrc'", (int) $id ) ) as $r ) { // phpcs:ignore WordPress.DB
			if ( self::norm( $r->value ) === self::norm( $code ) ) {
				$wpdb->delete( $t, array( 'id' => (int) $r->id ) );
			}
		}
		/* translators: 1: ISRC, 2: work */
		Songpress_History::log( (int) $id, 'codes', array( 'after' => sprintf( __( 'ISRC %1$s taken off, kept on %2$s', 'songpress' ), self::norm( $code ), self::work_name( $keeper ) ) ) );
	}

	/** "0012-01 Title". */
	public static function work_name( $id ) {
		$s = Songpress_Songs::get( (int) $id );
		return $s ? trim( $s->serial . ' ' . $s->title ) : '#' . (int) $id;
	}

	/** "ISRC QZ... is already on 0012-01 Title", for messages in plain words. */
	public static function taken_text( $code, $holder ) {
		/* translators: 1: ISRC, 2: work */
		return sprintf( __( 'ISRC %1$s is already on %2$s', 'songpress' ), $code, self::work_name( $holder ) );
	}

	/** What the editor shows for the numbers a save left out (Songpress_Songs::$isrc_taken): the number, the work that has it and its page. */
	public static function taken_rows() {
		return array_map( function ( $x ) {
			return array( 'code' => $x['code'], 'work' => self::work_name( $x['holder'] ), 'url' => Songpress_Editor::edit_url( $x['holder'] ), 'kept' => $x['kept'] );
		}, Songpress_Songs::$isrc_taken );
	}

	/** The same, short enough for an address: CODE.holder,CODE.holder. */
	public static function taken_arg() {
		return implode( ',', array_map( function ( $x ) {
			return self::norm( $x['code'] ) . '.' . (int) $x['holder'];
		}, Songpress_Songs::$isrc_taken ) );
	}

	/** The message for a full page load, from taken_arg(). */
	public static function taken_html( $arg ) {
		$o = '';
		foreach ( explode( ',', (string) $arg ) as $x ) {
			if ( ! preg_match( '/^([A-Z0-9]{1,64})\.([1-9]\d*)$/', $x, $m ) || ! Songpress_Songs::get( (int) $m[2] ) ) {
				continue;
			}
			$link = '<a href="' . esc_url( Songpress_Editor::edit_url( (int) $m[2] ) ) . '">' . esc_html( self::work_name( (int) $m[2] ) ) . '</a>';
			/* translators: 1: ISRC, 2: link to a work */
			$o .= '<p class="spe-note warn">' . sprintf( esc_html__( 'ISRC %1$s is already on %2$s, so it was not saved here. Everything else was saved.', 'songpress' ), esc_html( $m[1] ), $link ) . '</p>';
		}
		return $o;
	}

	/**
	 * The duplicates with only one right answer: the same ISRC twice on one work (one copy stays), and an original that shares its
	 * own version's ISRC (it stays on the version, and that ISRC's sales go there). A number on two works that could each be
	 * right is never touched here: it waits on the Health screen. A backup comes first, unless one was just taken.
	 * Returns repeats and roots as lists of array( ISRC, taken off, kept on ), and failed when no backup could be saved.
	 */
	public static function tidy( $backed_up = false ) {
		global $wpdb;
		$t     = self::t( 'identifiers' );
		$out   = array( 'repeats' => array(), 'roots' => array(), 'failed' => false );
		$seen  = array();
		$extra = array();
		foreach ( (array) $wpdb->get_results( "SELECT i.id, i.song_id, i.value FROM {$t} i JOIN " . self::t( 'songs' ) . " s ON s.id = i.song_id WHERE i.kind = 'isrc' ORDER BY i.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$c = self::norm( $r->value );
			$k = (int) $r->song_id . '|' . $c;
			if ( '' !== $c && isset( $seen[ $k ] ) ) {
				$extra[] = array( (int) $r->id, (int) $r->song_id, $c );
			}
			$seen[ $k ] = true;
		}
		$roots = array();
		foreach ( self::holders() as $code => $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}
			$works = array_filter( array_map( array( 'Songpress_Songs', 'get' ), $ids ) );
			foreach ( $works as $r ) {
				foreach ( 0 === (int) $r->version_no ? $works : array() as $v ) {
					if ( (int) $v->version_no > 0 && (int) $v->family_id === (int) $r->family_id ) {
						$roots[] = array( (string) $code, (int) $r->id, (int) $v->id );
						break;
					}
				}
			}
		}
		if ( ! $extra && ! $roots ) {
			return $out;
		}
		if ( ! $backed_up && '' === Songpress_Backup::snapshot( 'before sorting out repeated ISRCs' ) ) {
			$out['failed'] = true;
			return $out;
		}
		$serial = function ( $id ) {
			return (string) ( Songpress_Songs::get( $id )->serial ?? '#' . $id );
		};
		foreach ( $extra as $x ) {
			$wpdb->delete( $t, array( 'id' => $x[0] ) );
			/* translators: %s: ISRC */
			Songpress_History::log( $x[1], 'codes', array( 'after' => sprintf( __( 'ISRC %s was here twice, one copy kept', 'songpress' ), $x[2] ) ) );
			$out['repeats'][] = array( $x[2], $serial( $x[1] ), $serial( $x[1] ) );
		}
		foreach ( $roots as $x ) {
			self::take_off( $x[0], $x[1], $x[2] );
			$out['roots'][] = array( $x[0], $serial( $x[1] ), $serial( $x[2] ) );
		}
		$rep = $roots ? self::fix_all( array_column( $roots, 0 ) ) : array( 'moved_lines' => 0, 'moved_amount' => 0.0 );
		Songpress_Audit::log( 'songs', 'Sorted out repeated ISRCs', '', array( 'repeats removed' => count( $extra ), 'taken off originals' => count( $roots ), 'lines moved' => $rep['moved_lines'], 'money moved' => $rep['moved_amount'] ) );
		$log = get_option( 'songpress_isrc_tidied', array() );
		update_option( 'songpress_isrc_tidied', array_slice( array_merge( $out['roots'], $out['repeats'], is_array( $log ) ? $log : array() ), 0, 200 ), false );
		return $out;
	}

	/**
	 * Health list, Keep it here: one work keeps the ISRC, every other work gives it up, and that ISRC's DistroKid sales (with their
	 * money) go to the work that keeps it. A backup is taken first. Returns array( done, message ).
	 */
	public static function keep_here( $code, $song_id ) {
		$code = self::norm( $code );
		$ids  = self::holders()[ $code ] ?? array();
		if ( ! in_array( (int) $song_id, $ids, true ) || count( $ids ) < 2 ) {
			return array( false, __( 'Nothing changed: that ISRC is not on more than one work any more.', 'songpress' ) );
		}
		if ( '' === Songpress_Backup::snapshot( 'before keeping an ISRC on one work' ) ) {
			return array( false, __( 'Could not save a backup first, so nothing was changed. Check that the uploads folder is writable.', 'songpress' ) );
		}
		$off = array();
		foreach ( $ids as $id ) {
			if ( (int) $id !== (int) $song_id ) {
				self::take_off( $code, $id, (int) $song_id );
				$off[] = self::work_name( $id );
			}
		}
		$rep = self::fix_all( array( $code ) );
		Songpress_Audit::log( 'songs', 'Kept an ISRC on one work', self::work_name( $song_id ), array( 'isrc' => $code, 'taken off' => implode( ', ', $off ), 'lines moved' => $rep['moved_lines'], 'money moved' => $rep['moved_amount'] ) );
		/* translators: 1: ISRC, 2: work that keeps it, 3: works that gave it up */
		$msg = sprintf( __( '%1$s is now only on %2$s. Taken off: %3$s.', 'songpress' ), $code, self::work_name( $song_id ), implode( ', ', $off ) );
		if ( $rep['moved_lines'] ) {
			/* translators: 1: number of sales lines, 2: money */
			$msg .= ' ' . sprintf( _n( '%1$d sales line (%2$s) moved with it.', '%1$d sales lines (%2$s) moved with it.', $rep['moved_lines'], 'songpress' ), $rep['moved_lines'], Songpress_Money::money( $rep['moved_amount'] ) );
		}
		return array( true, $msg . ' ' . __( 'A backup was taken first.', 'songpress' ) );
	}

	/** Health list: every ISRC on more than one work as it is right now, with a button to keep it on one of them, and what was sorted out before. */
	public static function several_html() {
		global $wpdb;
		$two = array_filter( self::holders(), function ( $h ) {
			return count( $h ) > 1;
		} );
		$o = '';
		if ( $two ) {
			$sales = array();
			foreach ( (array) $wpdb->get_results( 'SELECT isrc, song_id, COUNT(*) AS n, SUM(earnings) AS a FROM ' . self::t( 'stats' ) . " WHERE isrc <> '' GROUP BY isrc, song_id" ) as $r ) { // phpcs:ignore WordPress.DB
				$k           = self::norm( $r->isrc ) . '|' . (int) $r->song_id;
				$sales[ $k ] = array( ( $sales[ $k ][0] ?? 0 ) + (int) $r->n, ( $sales[ $k ][1] ?? 0 ) + (float) $r->a );
			}
			ksort( $two );
			$can = Songpress_Caps::can( 'settings' );
			/* translators: %d: count */
			$o .= '<h4 id="sp-isrc-two">' . esc_html( sprintf( __( 'The same ISRC on more than one work: %d', 'songpress' ), count( $two ) ) ) . '</h4><p class="spe-help">' . esc_html__( 'An ISRC belongs to one work. Press Keep it here on the work that should have it: the number comes off the others, and its DistroKid sales and their money go to that work. A backup is taken first.', 'songpress' ) . '</p><ul class="spi-two">';
			foreach ( $two as $code => $ids ) {
				$o .= '<li><b>' . esc_html( $code ) . '</b><ul>';
				foreach ( $ids as $id ) {
					$x = $sales[ $code . '|' . $id ] ?? array( 0, 0.0 );
					/* translators: 1: number of sales lines, 2: money */
					$n  = $x[0] ? sprintf( _n( '%1$d sales line, %2$s', '%1$d sales lines, %2$s', $x[0], 'songpress' ), $x[0], Songpress_Money::money( $x[1] ) ) : __( 'no sales lines', 'songpress' );
					$o .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( $id ) ) . '">' . esc_html( self::work_name( $id ) ) . '</a><span>' . esc_html( $n ) . '</span>';
					if ( $can ) {
						$o .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_isrc_keep', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_isrc_keep"><input type="hidden" name="isrc" value="' . esc_attr( $code ) . '"><input type="hidden" name="song_id" value="' . (int) $id . '"><button class="spe-btn" type="submit">' . esc_html__( 'Keep it here', 'songpress' ) . '</button></form>';
					}
					$o .= '</li>';
				}
				$o .= '</ul></li>';
			}
			$o .= '</ul>';
		}
		$log = get_option( 'songpress_isrc_tidied', array() );
		if ( is_array( $log ) && $log ) {
			/* translators: %d: count */
			$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( __( 'Repeated ISRCs sorted out for you: %d', 'songpress' ), count( $log ) ) ) . '</summary><ul class="spa-list">';
			foreach ( $log as $x ) {
				/* translators: 1: serial of the original, 2: serial of its version */
				$o .= '<li><b>' . esc_html( $x[0] ) . '</b> ' . esc_html( $x[1] === $x[2] ? sprintf( /* translators: %s: serial */ __( 'was on %s twice, one copy kept', 'songpress' ), $x[1] ) : sprintf( __( 'taken off the original %1$s, kept on its version %2$s', 'songpress' ), $x[1], $x[2] ) ) . '</li>';
			}
			$o .= '</ul></details>';
		}
		return $o;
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
	 * With a list of ISRCs, only the sales of those move: nothing else changes and the stored report stays.
	 */
	public static function fix_all( array $only = array() ) {
		global $wpdb;
		$st      = self::t( 'stats' );
		$songs   = self::t( 'songs' );
		$holders = self::holders();
		$rep     = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'moved_lines' => 0, 'moved_amount' => 0.0, 'learned' => array(), 'several' => array(), 'unplaced' => array() );
		$lines   = (array) $wpdb->get_results( "SELECT id, isrc, song_id, month, earnings, title FROM {$st} WHERE isrc <> ''" ); // phpcs:ignore WordPress.DB
		$by      = array();
		foreach ( $lines as $l ) {
			$c = self::norm( $l->isrc );
			if ( '' !== $c && ( ! $only || in_array( $c, $only, true ) ) ) {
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
		if ( $only ) {
			return $rep;
		}
		update_option( 'songpress_isrc_report', $rep, false );
		if ( class_exists( 'Songpress_Audit' ) && ( $rep['moved_lines'] || $rep['learned'] ) ) {
			Songpress_Audit::log( 'money', 'ISRC check', '', array( 'lines moved' => $rep['moved_lines'], 'money moved' => $rep['moved_amount'], 'ISRCs added' => count( $rep['learned'] ) ) );
		}
		return $rep;
	}

	/**
	 * Remember statement lines that matched no work (option songpress_unmatched), per source and quarter, so the Health
	 * screen can list the songs on statements that SongPress does not have. A new upload of a quarter replaces that quarter.
	 */
	public static function keep_unmatched( $src, array $quarters, array $miss ) {
		$all = get_option( 'songpress_unmatched', array() );
		$all = is_array( $all ) ? $all : array();
		foreach ( $all as $k => $m ) {
			if ( $m['src'] === $src ) {
				foreach ( $quarters as $q ) {
					unset( $all[ $k ]['q'][ $q ] );
				}
				if ( empty( $all[ $k ]['q'] ) ) {
					unset( $all[ $k ] );
				}
			}
		}
		foreach ( $miss as $k => $m ) {
			$all[ $k ]      = $all[ $k ] ?? array( 'src' => $m['src'], 'title' => $m['title'], 'isrc' => $m['isrc'], 'q' => array() );
			$all[ $k ]['q'] = array_merge( $all[ $k ]['q'], array_map( function ( $v ) {
				return round( (float) $v, 6 );
			}, $m['q'] ) );
		}
		update_option( 'songpress_unmatched', $all, false );
	}

	/**
	 * Songs on statements that SongPress does not have: lines from uploads that matched no work, plus people's lines from
	 * the old catalog file whose song title matched none. Lines whose title or ISRC now matches a work are linked to it
	 * (people's lines) or dropped from the list (statement lines: upload that quarter again to count them).
	 * Returns source => list of array( title, isrc, amount, quarters, now_matches ).
	 */
	public static function unmatched() {
		global $wpdb;
		list( $isr, $tit ) = Songpress_Money::lookups();
		$out = array();
		foreach ( (array) get_option( 'songpress_unmatched', array() ) as $m ) {
			$now  = ( '' !== $m['isrc'] && isset( $isr[ $m['isrc'] ] ) ) ? $isr[ $m['isrc'] ] : ( $tit[ Songpress_Money::norm_title( $m['title'] ) ] ?? 0 );
			$out[ $m['src'] ][] = array( $m['title'], $m['isrc'], array_sum( $m['q'] ), count( $m['q'] ), (int) $now );
		}
		$p = self::t( 'person_earnings' );
		foreach ( (array) $wpdb->get_results( "SELECT src, work_title, SUM(amount) AS a, COUNT(DISTINCT quarter) AS q FROM {$p} WHERE song_id = 0 GROUP BY src, work_title" ) as $r ) { // phpcs:ignore WordPress.DB
			$now = $tit[ Songpress_Money::norm_title( $r->work_title ) ] ?? 0;
			if ( $now ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$p} SET song_id = %d WHERE song_id = 0 AND src = %s AND work_title = %s", (int) $now, $r->src, $r->work_title ) ); // phpcs:ignore WordPress.DB
				continue;
			}
			$found = false;
			foreach ( $out[ $r->src ] ?? array() as $i => $x ) {
				if ( Songpress_Money::norm_title( $x[0] ) === Songpress_Money::norm_title( $r->work_title ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$out[ $r->src ][] = array( (string) $r->work_title, '', (float) $r->a, (int) $r->q, 0 );
			}
		}
		foreach ( $out as $k => $list ) {
			usort( $list, function ( $a, $b ) {
				return $b[2] <=> $a[2];
			} );
			$out[ $k ] = $list;
		}
		return $out;
	}

	/** The Health screen's list: what the last check did and what it left for a person. */
	public static function report_html() {
		$r = get_option( 'songpress_isrc_report' );
		$o = self::several_html() . self::unmatched_html() . self::misc_html();
		if ( ! is_array( $r ) ) {
			return $o;
		}
		$serial = function ( $id ) {
			if ( ! (int) $id ) {
				return __( 'no work (left out of income)', 'songpress' );
			}
			$s = Songpress_Songs::get( (int) $id );
			return $s ? $s->serial . ' ' . $s->title : '#' . (int) $id;
		};
		$o .= '<h3>' . esc_html__( 'ISRC check', 'songpress' ) . '</h3><p class="spe-help">' . esc_html( sprintf( /* translators: 1: time, 2: lines, 3: money, 4: codes */ __( 'Last run %1$s UTC: %2$d sales lines moved to the work holding their ISRC (%3$s), %4$d ISRCs added to versions.', 'songpress' ), $r['at'], (int) $r['moved_lines'], Songpress_Money::money( $r['moved_amount'] ), count( (array) $r['learned'] ) ) ) . '</p>';
		if ( ! empty( $r['unplaced'] ) ) {
			$o .= '<h4>' . esc_html( sprintf( /* translators: %d: count */ __( 'DistroKid ISRCs not in SongPress: %d (enter each on the right version, then press Check ISRCs now)', 'songpress' ), count( $r['unplaced'] ) ) ) . '</h4><ul class="spa-list">';
			foreach ( $r['unplaced'] as $code => $d ) {
				$o .= '<li><b>' . esc_html( $code ) . '</b> ' . esc_html( $d[0] ) . ' &middot; ' . esc_html( Songpress_Money::money( $d[2] ) ) . ' &middot; ' . esc_html__( 'now on', 'songpress' ) . ' ' . esc_html( implode( ', ', array_map( $serial, (array) $d[1] ) ) ) . '</li>';
			}
			$o .= '</ul>';
		}
		return $o;
	}

	/** Health list: songs on MLC, ASCAP, CCLI and DistroKid statements that no work in SongPress matches. */
	public static function unmatched_html() {
		$u = self::unmatched();
		if ( ! $u ) {
			return '';
		}
		$o = '<h3 id="sp-unmatched">' . esc_html__( 'Songs on statements that are not in SongPress', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Their money was left out of income. Add the song (or put this title under Other titles on the right work, or its ISRC on the right version), and the money is counted within about a minute.', 'songpress' ) . '</p>';
		foreach ( $u as $src => $list ) {
			$tot = array_sum( array_column( $list, 2 ) );
			$o  .= '<details class="spe-moneyd"' . ( 'mlc' === $src ? ' open' : '' ) . '><summary><b>' . esc_html( Songpress_Money::SOURCES[ $src ] ?? strtoupper( $src ) ) . '</b> ' . esc_html( sprintf( /* translators: 1: songs, 2: money */ __( '%1$d songs, %2$s', 'songpress' ), count( $list ), Songpress_Money::money( $tot ) ) ) . '</summary><table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Title on statement', 'songpress' ) . '</th><th>ISRC</th><th class="r">' . esc_html__( 'Quarters', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Amount', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $list as $x ) {
				$o .= '<tr><td>' . esc_html( '' !== $x[0] ? $x[0] : __( '(no title)', 'songpress' ) ) . ( $x[4] ? ' <small>' . esc_html__( 'now matches a work: upload again to count it', 'songpress' ) . '</small>' : '' ) . '</td><td>' . esc_html( $x[1] ) . '</td><td class="r">' . (int) $x[3] . '</td><td class="r">' . esc_html( Songpress_Money::money( $x[2] ) ) . '</td></tr>';
			}
			$o .= '</tbody></table></details>';
		}
		return $o;
	}

	/**
	 * Songwriter money (MLC, ASCAP, CCLI) credited to a work whose title is not the song on the statement (Adam, 2026-12-15):
	 * the statement titles are in people's lines (work_title). That share of the work's quarter is taken off the work and
	 * kept as Misc income: an earnings row with no work (song_id 0), so totals stay right. People's lines are left as they
	 * were paid. Each work, quarter and source is done once (option songpress_misc_done). Returns what moved.
	 */
	public static function misc_out() {
		global $wpdb;
		$e    = self::t( 'earnings' );
		$p    = self::t( 'person_earnings' );
		$done = get_option( 'songpress_misc_done', array() );
		$done = is_array( $done ) ? $done : array();
		$rep  = get_option( 'songpress_misc_report', array() );
		$rep  = is_array( $rep ) ? $rep : array();
		$cache = array();
		$groups = array();
		foreach ( (array) $wpdb->get_results( "SELECT song_id, quarter, src, work_title, SUM(amount) AS a FROM {$p} WHERE song_id > 0 AND src IN ('mlc','ascap','ccli') GROUP BY song_id, quarter, src, work_title" ) as $r ) { // phpcs:ignore WordPress.DB
			$groups[ (int) $r->song_id . '|' . $r->quarter . '|' . $r->src ][] = $r;
		}
		$moved = 0.0;
		foreach ( $groups as $k => $rows ) {
			if ( isset( $done[ $k ] ) ) {
				continue;
			}
			list( $sid, $q, $src ) = explode( '|', $k );
			$song = $cache[ $sid ] ?? ( $cache[ $sid ] = Songpress_Songs::get( (int) $sid ) );
			$all  = 0.0;
			$bad  = 0.0;
			$bt   = array();
			foreach ( $rows as $r ) {
				$all += (float) $r->a;
				if ( ! Songpress_Money::title_fits( $song, $r->work_title ) ) {
					$bad  += (float) $r->a;
					$bt[]  = (string) $r->work_title;
				}
			}
			if ( $bad <= 0 || $all <= 0 ) {
				continue;
			}
			$done[ $k ] = 1;
			$have = (float) $wpdb->get_var( $wpdb->prepare( "SELECT amount FROM {$e} WHERE song_id = %d AND quarter = %s AND src = %s", (int) $sid, $q, $src ) ); // phpcs:ignore WordPress.DB
			$amt  = round( $have * min( 1.0, $bad / $all ), 6 );
			if ( $amt <= 0 ) {
				continue;
			}
			if ( $have - $amt < 0.005 ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$e} WHERE song_id = %d AND quarter = %s AND src = %s", (int) $sid, $q, $src ) ); // phpcs:ignore WordPress.DB
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE {$e} SET amount = %f WHERE song_id = %d AND quarter = %s AND src = %s", $have - $amt, (int) $sid, $q, $src ) ); // phpcs:ignore WordPress.DB
			}
			$m = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$e} WHERE song_id = 0 AND quarter = %s AND src = %s", $q, $src ) ); // phpcs:ignore WordPress.DB
			if ( $m ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$e} SET amount = amount + %f WHERE id = %d", $amt, (int) $m ) ); // phpcs:ignore WordPress.DB
			} else {
				$wpdb->insert( $e, array( 'song_id' => 0, 'quarter' => $q, 'src' => $src, 'amount' => $amt ) );
			}
			$moved += $amt;
			$rep[]  = array( $song ? (string) $song->serial : '#' . $sid, $song ? (string) $song->title : '', implode( ' / ', array_unique( $bt ) ), $src, $q, $amt );
		}
		update_option( 'songpress_misc_done', $done, false );
		update_option( 'songpress_misc_report', $rep, false );
		if ( $moved > 0 && class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'money', 'Misc income', '', array( 'moved off works' => round( $moved, 2 ) ) );
		}
		return round( $moved, 2 );
	}

	/** Health list: songwriter money taken off works as Misc income, and the Misc totals by source. */
	public static function misc_html() {
		global $wpdb;
		$rep = get_option( 'songpress_misc_report', array() );
		$tot = (array) $wpdb->get_results( 'SELECT src, SUM(amount) AS a FROM ' . self::t( 'earnings' ) . ' WHERE song_id = 0 GROUP BY src' ); // phpcs:ignore WordPress.DB
		if ( ! $rep && ! $tot ) {
			return '';
		}
		$o = '<h3 id="sp-misc">' . esc_html__( 'Misc income', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Songwriter money on a statement for a song title that is not the work it was credited to. It counts in your totals but belongs to no work.', 'songpress' ) . '</p><ul class="spa-list">';
		foreach ( $tot as $t ) {
			$o .= '<li><b>' . esc_html( Songpress_Money::SOURCES[ $t->src ] ?? strtoupper( (string) $t->src ) ) . '</b> ' . esc_html( Songpress_Money::money( $t->a ) ) . '</li>';
		}
		$o .= '</ul>';
		if ( $rep ) {
			$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: %d: count */ __( 'Taken off works: %d', 'songpress' ), count( $rep ) ) ) . '</summary><table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Work', 'songpress' ) . '</th><th>' . esc_html__( 'Title on statement', 'songpress' ) . '</th><th>' . esc_html__( 'Source', 'songpress' ) . '</th><th>' . esc_html__( 'Quarter', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Amount', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $rep as $x ) {
				$o .= '<tr><td>' . esc_html( $x[0] . ' ' . $x[1] ) . '</td><td>' . esc_html( $x[2] ) . '</td><td>' . esc_html( Songpress_Money::SOURCES[ $x[3] ] ?? $x[3] ) . '</td><td>' . esc_html( $x[4] ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $x[5] ) ) . '</td></tr>';
			}
			$o .= '</tbody></table></details>';
		}
		return $o;
	}
}
