<?php
/**
 * Searching the Stats page. A search narrows the DistroKid statement lines (song, month, store, plays, income)
 * to the works it matches, and the chart, the totals and the table all follow it.
 *
 * Words are AND-ed; OR between groups; a leading - excludes; "quotes" keep a phrase; field:value narrows one field.
 * Fields: title serial artist band writer performer producer label person genre theme release status lyrics isrc (and style, which is on no screen any more)
 *         store, year, month, quarter, from, to; and per-song totals: streams>N  income>N (also >= < <= =).
 */
defined( 'ABSPATH' ) || exit;

class Songpress_Statsearch {

	const TEXT_FIELDS = array( 'title', 'serial', 'artist', 'band', 'writer', 'performer', 'producer', 'label', 'person', 'credit', 'genre', 'style', 'theme', 'release', 'status', 'lyrics', 'isrc', 'store' );
	const DATE_FIELDS = array( 'year', 'month', 'quarter', 'from', 'to' );
	const NUM_FIELDS  = array( 'streams', 'plays', 'income' );
	const MAX_ROWS    = 200;

	/** The search words as groups (OR) of clauses (AND). Pure. */
	public static function parse( $q ) {
		$groups = array( array() );
		if ( ! preg_match_all( '/(-?)(?:([a-z]+)(>=|<=|:|>|<|=))?(?:"([^"]*)"|(\S+))/iu', (string) $q, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		foreach ( $m as $t ) {
			$neg    = '-' === $t[1];
			$field  = strtolower( $t[2] ?? '' );
			$op     = $t[3] ?? '';
			$quoted = isset( $t[4] ) && ( '' !== $t[4] || ! isset( $t[5] ) );
			$val    = $quoted ? $t[4] : ( $t[5] ?? '' );
			if ( '' === $field && ! $quoted && ! $neg && 'OR' === $val ) {
				$groups[] = array();
				continue;
			}
			$num   = in_array( $field, self::NUM_FIELDS, true );
			$known = $num || in_array( $field, array_merge( self::TEXT_FIELDS, self::DATE_FIELDS ), true );
			if ( $known && ( $num || ':' === $op ) ) {
				$groups[ count( $groups ) - 1 ][] = array( 'neg' => $neg, 'field' => $field, 'op' => ( $num && ':' === $op ) ? '=' : $op, 'value' => trim( $val ) );
			} else { // not a field after all ("12:30", "a>b"): the whole token is a plain word
				$groups[ count( $groups ) - 1 ][] = array( 'neg' => $neg, 'field' => '', 'op' => ':', 'value' => trim( '' !== $field ? $field . $op . $val : $val ) );
			}
		}
		$groups = array_values( array_filter( $groups ) );
		return $groups;
	}

	/** Month range for a date clause: array( from, to ) as YYYY-MM strings, or null. Pure. */
	public static function month_range( $field, $value ) {
		$v = trim( (string) $value );
		if ( 'year' === $field && preg_match( '/^\d{4}$/', $v ) ) {
			return array( $v . '-01', $v . '-12' );
		}
		if ( 'quarter' === $field && preg_match( '/^(\d{4})-?Q([1-4])$/i', $v, $m ) ) {
			$a = ( (int) $m[2] - 1 ) * 3 + 1;
			return array( sprintf( '%s-%02d', $m[1], $a ), sprintf( '%s-%02d', $m[1], $a + 2 ) );
		}
		if ( preg_match( '/^(\d{4})-(\d{1,2})$/', $v, $m ) ) {
			$mm = sprintf( '%s-%02d', $m[1], (int) $m[2] );
			return array( $mm, $mm );
		}
		if ( preg_match( '/^\d{4}$/', $v ) ) {
			return 'to' === $field ? array( '0000-00', $v . '-12' ) : array( $v . '-01', '9999-99' );
		}
		return null;
	}

	/** Does a song's total pass a numeric clause (streams>N, income>N)? Pure. */
	public static function passes( $units, $earnings, array $c ) {
		$n   = (float) $c['value'];
		$have = 'income' === $c['field'] ? (float) $earnings : (float) $units;
		switch ( $c['op'] ) {
			case '>':
				$ok = $have > $n;
				break;
			case '>=':
				$ok = $have >= $n;
				break;
			case '<':
				$ok = $have < $n;
				break;
			case '<=':
				$ok = $have <= $n;
				break;
			default:
				$ok = abs( $have - $n ) < 0.005;
		}
		return $c['neg'] ? ! $ok : $ok;
	}

	/** One clause as a SQL condition on stats x / songs s. Pushes its values onto $vals. */
	private static function clause_sql( array $c, array &$vals ) {
		global $wpdb;
		$cr   = Songpress_Install::table( 'credits' );
		$like = '%' . $wpdb->esc_like( $c['value'] ) . '%';
		$f    = $c['field'];
		$sql  = '';
		if ( '' === $f ) {
			$cols = array( 's.title', 's.alt_titles', 's.release_title', 's.serial', 's.artist', 's.genre', 's.style', 's.themes', 'x.title', 'x.isrc' );
			$ps   = array();
			foreach ( $cols as $col ) {
				$ps[]   = "{$col} LIKE %s";
				$vals[] = $like;
			}
			$ps[]   = "s.id IN (SELECT cs.song_id FROM {$cr} cs WHERE cs.name LIKE %s)";
			$vals[] = $like;
			$sql    = '(' . implode( ' OR ', $ps ) . ')';
		} elseif ( 'title' === $f ) {
			$sql    = '(s.title LIKE %s OR s.alt_titles LIKE %s OR x.title LIKE %s)';
			array_push( $vals, $like, $like, $like );
		} elseif ( 'serial' === $f ) {
			$sql    = 's.serial LIKE %s';
			$vals[] = $wpdb->esc_like( $c['value'] ) . '%';
		} elseif ( 'artist' === $f || 'band' === $f ) {
			$sql    = 's.artist LIKE %s';
			$vals[] = $like;
		} elseif ( in_array( $f, array( 'writer', 'performer', 'producer', 'label' ), true ) ) {
			$sql    = "s.id IN (SELECT cs.song_id FROM {$cr} cs WHERE cs.role = %s AND cs.name LIKE %s)";
			array_push( $vals, $f, $like );
		} elseif ( 'person' === $f || 'credit' === $f ) {
			$sql    = "s.id IN (SELECT cs.song_id FROM {$cr} cs WHERE cs.name LIKE %s)";
			$vals[] = $like;
		} elseif ( 'genre' === $f ) {
			$sql    = 's.genre LIKE %s';
			$vals[] = $like;
		} elseif ( 'style' === $f ) {
			$sql    = 's.style LIKE %s';
			$vals[] = $like;
		} elseif ( 'theme' === $f ) {
			$sql    = 's.themes LIKE %s';
			$vals[] = $like;
		} elseif ( 'release' === $f ) {
			$sql    = 's.release_title LIKE %s';
			$vals[] = $like;
		} elseif ( 'status' === $f ) {
			$sql    = 's.status = %s';
			$vals[] = strtolower( $c['value'] );
		} elseif ( 'lyrics' === $f ) {
			$sql    = '(s.lyrics LIKE %s OR s.chords_lyrics LIKE %s)';
			array_push( $vals, $like, $like );
		} elseif ( 'isrc' === $f ) {
			$sql    = 'x.isrc LIKE %s';
			$vals[] = $like;
		} elseif ( 'store' === $f ) {
			$sql    = 'x.store LIKE %s';
			$vals[] = $like;
		} elseif ( in_array( $f, self::DATE_FIELDS, true ) ) {
			$r = self::month_range( $f, $c['value'] );
			if ( ! $r ) {
				return '';
			}
			if ( 'from' === $f ) {
				$sql    = 'x.month >= %s';
				$vals[] = $r[0];
			} elseif ( 'to' === $f ) {
				$sql    = 'x.month <= %s';
				$vals[] = $r[1];
			} else {
				$sql = '(x.month >= %s AND x.month <= %s)';
				array_push( $vals, $r[0], $r[1] );
			}
		}
		if ( '' === $sql ) {
			return '';
		}
		return $c['neg'] ? "NOT COALESCE({$sql}, 0)" : "COALESCE({$sql}, 0)";
	}

	/**
	 * Run a search. Returns:
	 *  songs: per work { key, id, serial, title, units, earnings } most plays first (all of them), total_songs
	 *  chart: rows { month, store, u, e } for the chart, units, earnings, first, last month
	 *  earned: all-source earnings for the matched works (id => amount), by_store: store totals
	 */
	public static function run( $q ) {
		global $wpdb;
		$groups = self::parse( $q );
		$x      = Songpress_Install::table( 'stats' );
		$s      = Songpress_Install::table( 'songs' );
		$vals   = array();
		$ors    = array();
		$nums   = array();
		foreach ( $groups as $g ) {
			$ands = array();
			foreach ( $g as $c ) {
				if ( in_array( $c['field'], self::NUM_FIELDS, true ) ) {
					$nums[] = $c;
					continue;
				}
				$sql = self::clause_sql( $c, $vals );
				if ( '' !== $sql ) {
					$ands[] = $sql;
				}
			}
			if ( $ands ) {
				$ors[] = '(' . implode( ' AND ', $ands ) . ')';
			}
		}
		$where = $ors ? implode( ' OR ', $ors ) : '1=1';
		$from  = "FROM {$x} x LEFT JOIN {$s} s ON s.id = x.song_id WHERE {$where}";
		$sql1  = "SELECT x.song_id, x.isrc, MIN(x.title) AS title, SUM(x.units) AS units, SUM(x.earnings) AS earnings {$from} GROUP BY x.song_id, x.isrc";
		$rows  = $vals ? $wpdb->get_results( $wpdb->prepare( $sql1, $vals ) ) : $wpdb->get_results( $sql1 ); // phpcs:ignore WordPress.DB
		$songs = array();
		$ids   = array();
		foreach ( (array) $rows as $r ) {
			foreach ( $nums as $c ) {
				if ( ! self::passes( $r->units, $r->earnings, $c ) ) {
					continue 2;
				}
			}
			$id  = (int) $r->song_id;
			$key = $id ? 'S' . $id : 'I' . $r->isrc . '|' . $r->title;
			if ( isset( $songs[ $key ] ) ) {
				$songs[ $key ]['units']    += (int) $r->units;
				$songs[ $key ]['earnings'] += (float) $r->earnings;
				continue;
			}
			$songs[ $key ] = array( 'key' => $key, 'id' => $id, 'isrc' => (string) $r->isrc, 'title' => (string) $r->title, 'units' => (int) $r->units, 'earnings' => (float) $r->earnings );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		$serials = array();
		if ( $ids ) {
			foreach ( (array) $wpdb->get_results( "SELECT id, serial, title FROM {$s} WHERE id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ) as $r ) { // phpcs:ignore WordPress.DB
				$serials[ (int) $r->id ] = $r;
			}
		}
		foreach ( $songs as &$sg ) {
			if ( $sg['id'] && isset( $serials[ $sg['id'] ] ) ) {
				$sg['serial'] = $serials[ $sg['id'] ]->serial;
				$sg['title']  = $serials[ $sg['id'] ]->title;
			} else {
				$sg['serial'] = '';
			}
		}
		unset( $sg );
		uasort( $songs, function ( $a, $b ) {
			return $b['units'] <=> $a['units'];
		} );
		// the chart: the same lines by month and store (narrowed to the works that passed a streams / income test)
		$chart_where = $where;
		$cvals       = $vals;
		if ( $nums ) {
			$have = array();
			foreach ( $songs as $sg ) {
				$have[] = $sg['id'] ? 'x.song_id = ' . (int) $sg['id'] : $wpdb->prepare( '(x.song_id = 0 AND x.isrc = %s AND x.title = %s)', $sg['isrc'], $sg['title'] ); // phpcs:ignore WordPress.DB
			}
			$chart_where = '(' . $where . ') AND (' . ( $have ? implode( ' OR ', array_slice( $have, 0, 3000 ) ) : '1=0' ) . ')';
		}
		$sql2  = "SELECT x.month, x.store, SUM(x.units) AS u, SUM(x.earnings) AS e FROM {$x} x LEFT JOIN {$s} s ON s.id = x.song_id WHERE {$chart_where} GROUP BY x.month, x.store ORDER BY x.month";
		$chart = $cvals ? $wpdb->get_results( $wpdb->prepare( $sql2, $cvals ) ) : $wpdb->get_results( $sql2 ); // phpcs:ignore WordPress.DB
		$units = 0;
		$earn  = 0.0;
		$first = '';
		$last  = '';
		$by_store = array();
		foreach ( (array) $chart as $r ) {
			$units += (int) $r->u;
			$earn  += (float) $r->e;
			$first  = '' === $first || $r->month < $first ? $r->month : $first;
			$last   = $r->month > $last ? $r->month : $last;
			$by_store[ '' === $r->store ? 'Unknown' : $r->store ] = ( $by_store[ '' === $r->store ? 'Unknown' : $r->store ] ?? array( 0, 0.0 ) );
			$by_store[ '' === $r->store ? 'Unknown' : $r->store ][0] += (int) $r->u;
			$by_store[ '' === $r->store ? 'Unknown' : $r->store ][1] += (float) $r->e;
		}
		uasort( $by_store, function ( $a, $b ) {
			return $b[1] <=> $a[1];
		} );
		$earned = $ids ? Songpress_Money::work_income( $ids ) : array();
		return array( 'groups' => $groups, 'songs' => $songs, 'total_songs' => count( $songs ), 'chart' => (array) $chart, 'units' => $units, 'earnings' => $earn, 'first' => $first, 'last' => $last, 'by_store' => $by_store, 'earned' => $earned );
	}

	public static function help_html() {
		$rows = array(
			array( 'oh hey hi', __( 'every word must match: title, number, artist, genre, writer…', 'songpress' ) ),
			array( '"a little piece"', __( 'quotes keep a phrase together', 'songpress' ) ),
			array( 'country OR punk', __( 'either one', 'songpress' ) ),
			array( '-acoustic', __( 'leave out anything that matches', 'songpress' ) ),
			array( 'artist:"Oh Hey Hi"  writer:page  genre:folk', __( 'search one field: title serial artist writer performer producer label person genre theme release status lyrics isrc', 'songpress' ) ),
			array( 'year:2025  quarter:2025-Q3  month:2025-08  from:2024-06  to:2025-02', __( 'only those months', 'songpress' ) ),
			array( 'store:spotify  store:apple', __( 'only one store', 'songpress' ) ),
			array( 'streams>10000  income>=50', __( 'works whose total plays or income pass the number', 'songpress' ) ),
		);
		$o = '<table class="spm-table spss-help"><tbody>';
		foreach ( $rows as $r ) {
			$o .= '<tr><td><code>' . esc_html( $r[0] ) . '</code></td><td>' . esc_html( $r[1] ) . '</td></tr>';
		}
		return $o . '</tbody></table>';
	}
}
