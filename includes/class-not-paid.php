<?php
defined( 'ABSPATH' ) || exit;

/**
 * Released songs with nothing yet from The MLC or ASCAP: the "Nothing received yet" list on Registrations.
 * One line per song (its original and all its versions together), because songwriter money belongs to the song and there
 * is one registration per song. It only reads: nothing here changes a song, a statement or a registration.
 */
class Songpress_NotPaid {

	/** The societies the list covers, and how many quarters after a song's release quarter its first money should be on a statement: The MLC pays about 3 months after the plays (a quarter more is allowed for statements loaded by month), ASCAP about 7. */
	const WAIT = array( 'mlc' => 2, 'ascap' => 3 );

	/** Names in a writer credit that stand for nobody to pay. */
	const NOBODY = array( 'traditional', 'trad', 'publicdomain' );

	/** The quarter $n quarters after the one a date falls in: ( "2026-02-10", 2 ) is "2026-Q3". A year alone counts as its last quarter. '' for anything that is not a date. Pure. */
	public static function quarter_after( $date, $n ) {
		if ( ! preg_match( '/^(\d{4})(?:-(\d{1,2}))?(?!\d)/', trim( (string) $date ), $m ) ) {
			return '';
		}
		$i = (int) $m[1] * 4 + ( empty( $m[2] ) ? 3 : (int) ceil( min( 12, max( 1, (int) $m[2] ) ) / 3 ) - 1 ) + $n;
		return sprintf( '%d-Q%d', intdiv( $i, 4 ), $i % 4 + 1 );
	}

	/** The first and last quarter loaded for each society: src => array( first, last ). A society with no statements has no entry. */
	public static function loaded() {
		global $wpdb;
		$out = array();
		foreach ( array( 'earnings', 'statement_lines' ) as $t ) {
			foreach ( (array) $wpdb->get_results( 'SELECT src, MIN(quarter) AS lo, MAX(quarter) AS hi FROM ' . Songpress_Install::table( $t ) . " WHERE src IN ('mlc','ascap') AND quarter LIKE '%-Q%' GROUP BY src" ) as $r ) { // phpcs:ignore WordPress.DB
				$was            = $out[ $r->src ] ?? array( $r->lo, $r->hi );
				$out[ $r->src ] = array( min( $was[0], $r->lo ), max( $was[1], $r->hi ) );
			}
		}
		return $out;
	}

	/**
	 * Every released song, with where it stands at each society. $works: Songpress_Registrations::works().
	 * Returns objects: ->work, ->date (its first release, '' when none is typed in), ->state (src => array( state, detail )):
	 *   paid      money has come from this society, on any version
	 *   none      nothing yet, though statements late enough to have it are loaded
	 *   soon      too soon to tell; detail is the quarter whose statement should have it first
	 *   noshare   nobody credited is with this society; detail says who they are with
	 *   unloaded  no statement from this society is loaded, so nothing can be said
	 */
	public static function songs( array $works, $today = '' ) {
		global $wpdb;
		$loaded = self::loaded();
		$isrc   = array_flip( array_map( 'intval', (array) $wpdb->get_col( 'SELECT song_id FROM ' . Songpress_Install::table( 'identifiers' ) . " WHERE kind = 'isrc' AND TRIM(value) <> ''" ) ) ); // phpcs:ignore WordPress.DB
		$rel    = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, family_id, version_no, status, stage, release_date, scheduled_at FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE archived_at IS NULL' ) as $s ) { // phpcs:ignore WordPress.DB
			$date = self::release_of( $s, isset( $isrc[ (int) $s->id ] ), $today );
			if ( null !== $date ) {
				$f         = (int) $s->family_id;
				$rel[ $f ] = '' === $date ? ( $rel[ $f ] ?? '' ) : ( '' === ( $rel[ $f ] ?? '' ) ? $date : min( $rel[ $f ], $date ) );
			}
		}
		$paid = array();
		foreach ( array( 'earnings', 'person_earnings' ) as $t ) { // an older import can hold a song's money by person only
			foreach ( (array) $wpdb->get_results( 'SELECT DISTINCT song_id, src FROM ' . Songpress_Install::table( $t ) . " WHERE src IN ('mlc','ascap') AND amount > 0 AND song_id > 0" ) as $r ) { // phpcs:ignore WordPress.DB
				$paid[ (int) $r->song_id ][ $r->src ] = true;
			}
		}
		$out = array();
		$ids = array();
		foreach ( $works as $w ) {
			if ( isset( $rel[ (int) $w->family_id ] ) ) {
				$ids = array_merge( $ids, array_keys( $w->ids ) );
			}
		}
		Songpress_Songs::prime_credits( $ids );
		foreach ( $works as $w ) {
			if ( ! isset( $rel[ (int) $w->family_id ] ) ) {
				continue;
			}
			$x     = (object) array( 'work' => $w, 'date' => $rel[ (int) $w->family_id ], 'state' => array() );
			$money = array();
			foreach ( array_keys( $w->ids ) as $id ) {
				$money += $paid[ $id ] ?? array();
			}
			foreach ( self::WAIT as $src => $wait ) {
				$first = self::quarter_after( $x->date, $wait );
				if ( isset( $money[ $src ] ) ) {
					$x->state[ $src ] = array( 'paid', '' );
				} elseif ( ! isset( $loaded[ $src ] ) ) {
					$x->state[ $src ] = array( 'unloaded', '' );
				} elseif ( null !== ( $why = self::nobody_at( $src, array_keys( $w->ids ) ) ) ) {
					$x->state[ $src ] = array( 'noshare', $why );
				} elseif ( '' !== $first && $first > $loaded[ $src ][1] ) {
					$x->state[ $src ] = array( 'soon', $first );
				} else {
					$x->state[ $src ] = array( 'none', '' );
				}
			}
			$out[] = $x;
		}
		return $out;
	}

	/** When this version came out: its date, '' when it is out but has no date typed in, null when it is not out (the original work never is) or was taken down. */
	private static function release_of( $s, $has_isrc, $today ) {
		$st = Songpress_Registrations::release_state( $s, $today );
		if ( 'released' === $st ) {
			return substr( trim( (string) $s->release_date ), 0, 10 );
		}
		if ( '' !== $st || 0 === (int) $s->version_no || Songpress_Songs::is_taken_down( $s ) ) {
			return null;
		}
		return $has_isrc || 'released' === strtolower( (string) Songpress_Songs::effective_status( $s ) ) ? '' : null; // the Works list calls these Released too
	}

	/**
	 * Why this society has nobody to pay for a song, or null when it may have. A writer or publisher counts unless their share
	 * is typed in as 0. ASCAP is ruled out only when each of them has another society filled in under People: one left blank could be ASCAP.
	 */
	private static function nobody_at( $src, array $ids ) {
		$others = array();
		$any    = false;
		foreach ( $ids as $id ) {
			foreach ( Songpress_Songs::credits( $id ) as $c ) {
				if ( ! in_array( $c->role, array( 'writer', 'publisher' ), true ) || '' === trim( (string) $c->name ) ) {
					continue;
				}
				$any = true;
				if ( ( null !== $c->share && '' !== $c->share && (float) $c->share <= 0 ) || in_array( Songpress_Money::norm_title( $c->name ), self::NOBODY, true ) ) {
					continue;
				}
				if ( 'ascap' !== $src ) {
					return null;
				}
				$pro = self::society_of( $c );
				if ( '' === $pro || false !== stripos( $pro, 'ascap' ) ) {
					return null;
				}
				$others[ $pro ] = true;
			}
		}
		return $any ? implode( ', ', array_keys( $others ) ) : null; // no writers or publishers filled in: nothing rules it out
	}

	private static function society_of( $c ) {
		$p = Songpress_Profiles::find( $c->name, Songpress_Profiles::kind_for_role( $c->role ) );
		return $p ? trim( (string) $p->pro ) : '';
	}

	/** True when a song still to be paid by ASCAP has a writer or publisher known to be with ASCAP. */
	private static function known_ascap( $w ) {
		foreach ( array_keys( $w->ids ) as $id ) {
			foreach ( Songpress_Songs::credits( $id ) as $c ) {
				if ( in_array( $c->role, array( 'writer', 'publisher' ), true ) && false !== stripos( self::society_of( $c ), 'ascap' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Money already on a loaded statement that may be these songs' own but is not counted for them, so an unmatched line is not
	 * taken for a missing payment. $need: family id => array( src => true ). Returns family id => src => array( kind, title or serial, amount ):
	 *   line  a statement line with this song's title or one of its codes, which is not on the song
	 *   twin  another song has the same title, and this society's money for that title is on that one
	 * $left is filled with how many titles on the statements match no song at all, and their money.
	 */
	public static function elsewhere( array $works, array $need, &$left = null ) {
		global $wpdb;
		$left = array( 0, 0.0 );
		if ( ! $need ) {
			return array();
		}
		$near = array(); // the listed songs' titles, for a line spelled almost the same
		$fam_of = array();
		$code   = array();
		$serial = array();
		foreach ( $works as $w ) {
			$f            = (int) $w->family_id;
			$serial[ $f ] = $w->serial;
			if ( isset( $need[ $f ] ) ) {
				$near[ $f ] = Songpress_Money::norm_title( $w->title );
			}
			foreach ( array_keys( $w->ids ) as $id ) {
				$fam_of[ $id ] = $f;
			}
			foreach ( array( 'iswc', 'mlc' ) as $k ) {
				if ( isset( $need[ $f ] ) && '' !== self::plain( $w->codes[ $k ] ?? '' ) ) {
					$code[ $k ][ self::plain( $w->codes[ $k ] ) ] = $f;
				}
			}
		}
		list( $isr, $tit ) = Songpress_Money::lookups();
		$out  = array();
		$lost = array();
		foreach ( (array) $wpdb->get_results( 'SELECT src, title, isrc, iswc, code, SUM(amount) AS a FROM ' . Songpress_Install::table( 'statement_lines' ) . " WHERE src IN ('mlc','ascap') AND quarter LIKE '%-Q%' GROUP BY src, title, isrc, iswc, code HAVING SUM(amount) > 0" ) as $r ) { // phpcs:ignore WordPress.DB
			$i = self::plain( $r->isrc );
			$f = $code['iswc'][ self::plain( $r->iswc ) ] ?? ( 'mlc' === $r->src ? ( $code['mlc'][ self::plain( $r->code ) ] ?? 0 ) : 0 );
			$t = Songpress_Money::norm_title( $r->title );
			$g = ( '' !== $i ? ( $isr[ $i ] ?? 0 ) : 0 ) ?: ( $tit[ $t ] ?? 0 ); // the song the line goes to when statements are loaded
			if ( ! $g ) {
				$lost[ '' !== $t ? $t : $i ] = true;
				$left[1]                    += (float) $r->a;
			}
			$f = $f ? $f : ( $g ? ( $fam_of[ $g ] ?? 0 ) : self::near( $t, (string) $r->title, $near ) );
			if ( isset( $need[ $f ][ $r->src ] ) ) {
				$was                     = $out[ $f ][ $r->src ] ?? array( 'line', '' !== trim( (string) $r->title ) ? (string) $r->title : (string) $r->isrc, 0.0 );
				$was[2]                 += (float) $r->a;
				$out[ $f ][ $r->src ]    = $was;
			}
		}
		$left[0] = count( $lost );
		$paid    = array();
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, src, SUM(amount) AS a FROM ' . Songpress_Install::table( 'earnings' ) . " WHERE src IN ('mlc','ascap') AND song_id > 0 GROUP BY song_id, src HAVING SUM(amount) > 0" ) as $r ) { // phpcs:ignore WordPress.DB
			$f                   = $fam_of[ (int) $r->song_id ] ?? 0;
			$paid[ $f ][ $r->src ] = ( $paid[ $f ][ $r->src ] ?? 0 ) + (float) $r->a;
		}
		foreach ( $works as $w ) {
			$f = (int) $w->family_id;
			$g = $fam_of[ $tit[ Songpress_Money::norm_title( $w->title ) ] ?? 0 ] ?? 0; // the song a statement line with only this title goes to
			foreach ( $g && $g !== $f ? array_keys( $need[ $f ] ?? array() ) : array() as $src ) {
				if ( ! isset( $out[ $f ][ $src ] ) && isset( $paid[ $g ][ $src ] ) ) {
					$out[ $f ][ $src ] = array( 'twin', $serial[ $g ], $paid[ $g ][ $src ] );
				}
			}
		}
		return $out;
	}

	/** The listed song a statement title is almost the same as: equal once a "(feat. ...)" is dropped, or up to three letters longer or shorter. 0 when none is, or more than one. Pure. */
	public static function near( $norm, $title, array $near ) {
		$base = Songpress_Money::norm_title( preg_replace( '/\s*[\(\[].*$/', '', $title ) );
		$hit  = array();
		foreach ( $near as $f => $n ) {
			$short = min( strlen( $n ), strlen( $norm ) );
			if ( '' !== $n && ( $base === $n || ( $short >= 5 && abs( strlen( $n ) - strlen( $norm ) ) <= 3 && 0 === strncmp( $n, $norm, $short ) ) ) ) {
				$hit[] = $f;
			}
		}
		return 1 === count( $hit ) ? $hit[0] : 0;
	}

	private static function plain( $v ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $v ) );
	}

	/* ---------- screen ---------- */

	/** The list under its tab on Registrations. $works: Songpress_Registrations::works(). */
	public static function render( array $works, $now, $today = '' ) {
		$loaded = self::loaded();
		$groups = array( 'both' => array(), 'mlc' => array(), 'ascap' => array(), 'soon' => array() );
		$out    = array();
		$need   = array();
		foreach ( self::songs( $works, $today ) as $x ) {
			$none = array();
			$soon = false;
			foreach ( $x->state as $src => $s ) {
				if ( 'none' === $s[0] ) {
					$none[]                                       = $src;
					$need[ (int) $x->work->family_id ][ $src ] = true;
				} elseif ( 'soon' === $s[0] ) {
					$soon = true;
				} elseif ( 'noshare' === $s[0] ) {
					$out[ $src ][] = array( $x->work, $s[1] );
				}
			}
			if ( $none || $soon ) {
				$groups[ 2 === count( $none ) ? 'both' : ( $none ? $none[0] : 'soon' ) ][] = $x;
			}
		}
		foreach ( $groups as &$g ) { // the longest out first; songs with no date after them
			usort( $g, function ( $a, $b ) {
				return strcmp( '' === $a->date ? '9' : $a->date, '' === $b->date ? '9' : $b->date ) ?: strcmp( $a->work->serial, $b->work->serial );
			} );
		}
		unset( $g );
		$hint  = self::elsewhere( $works, $need, $left );
		$names = array( 'mlc' => 'MLC', 'ascap' => 'ASCAP' );
		$o     = '<p class="spe-help">' . esc_html__( 'Released songs with no money yet from MLC or ASCAP on the statements you have loaded. Each song is listed once, with all its versions counted together. Nothing received does not mean not registered: a song with few plays can earn nothing, and ASCAP pays on only some plays. Songs taken down are left out.', 'songpress' ) . '</p>';
		$say = array();
		foreach ( $names as $src => $l ) {
			$say[] = isset( $loaded[ $src ] )
				? esc_html( sprintf( /* translators: 1: MLC or ASCAP, 2: first quarter, 3: last quarter */ __( '%1$s statements loaded: %2$s to %3$s.', 'songpress' ), $l, $loaded[ $src ][0], $loaded[ $src ][1] ) )
				: esc_html( sprintf( /* translators: %s: MLC or ASCAP */ __( 'No %s statements are loaded yet, so this list can\'t say anything about that money.', 'songpress' ), $l ) ) . ' <a href="' . esc_url( add_query_arg( 'sp_page', 'uploads', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Open Uploads', 'songpress' ) . '</a>';
		}
		$o    .= '<p class="spe-help">' . implode( ' ', $say ) . '</p>';
		if ( $left[0] ) {
			$o .= '<p class="spe-help spnp-note">' . esc_html( sprintf( /* translators: 1: number of titles, 2: amount */ _n( '%1$d title on those statements matches no song in SongPress (%2$s), so some of this money may already be there.', '%1$d titles on those statements match no song in SongPress (%2$s), so some of this money may already be there.', $left[0], 'songpress' ), $left[0], Songpress_Money::money( $left[1] ) ) ) . ' <a href="' . esc_url( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Open Reconcile', 'songpress' ) . '</a></p>';
		}
		$heads = array(
			'both'  => __( 'Nothing from either', 'songpress' ),
			'mlc'   => __( 'Nothing from MLC', 'songpress' ),
			'ascap' => __( 'Nothing from ASCAP', 'songpress' ),
			'soon'  => __( 'Too soon to tell', 'songpress' ),
		);
		$pick = isset( $_GET['np'] ) ? sanitize_key( wp_unslash( $_GET['np'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$pick = isset( $heads[ $pick ] ) ? $pick : '';
		$url  = add_query_arg( array( 'sp_page' => 'registrations', 'rf' => 'unpaid' ), Songpress_Editor::list_url() );
		$o   .= '<p class="spr-tabs"><a class="spe-btn' . ( '' === $pick ? ' on' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Everything', 'songpress' ) . '</a> ';
		foreach ( $heads as $k => $l ) {
			$o .= '<a class="spe-btn' . ( $k === $pick ? ' on' : '' ) . '" href="' . esc_url( add_query_arg( 'np', $k, $url ) ) . '">' . esc_html( $l . ' (' . count( $groups[ $k ] ) . ')' ) . '</a> ';
		}
		$o .= '</p>';
		foreach ( $heads as $k => $l ) {
			if ( '' !== $pick && $k !== $pick ) {
				continue;
			}
			$o .= '<h3>' . esc_html( $l . ' (' . count( $groups[ $k ] ) . ')' ) . '</h3>';
			if ( ! $groups[ $k ] ) {
				$o .= '<p class="spe-help">' . esc_html__( 'No songs here.', 'songpress' ) . '</p>';
				continue;
			}
			$o .= '<table class="spe-moneyt spnp-t"><thead><tr><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th>MLC</th><th>ASCAP</th><th></th></tr></thead><tbody>';
			foreach ( $groups[ $k ] as $x ) {
				$w  = $x->work;
				$o .= '<tr><td><b>' . esc_html( $w->serial ) . '</b> ' . esc_html( $w->title ) . '<small>' . esc_html( '' !== $x->date ? sprintf( /* translators: %s: date */ __( 'First released %s', 'songpress' ), $x->date ) : __( 'No release date filled in, so check when it came out first.', 'songpress' ) ) . '</small></td>';
				foreach ( $names as $src => $n ) {
					$o .= '<td>' . self::cell( $w, $src, $n, $x->state[ $src ], $hint[ (int) $w->family_id ][ $src ] ?? null, $now ) . '</td>';
				}
				$o .= '<td class="spnp-go"><a class="spe-btn" href="' . esc_url( Songpress_Editor::edit_url( (int) $w->id ) ) . '">' . esc_html__( 'Open song', 'songpress' ) . '</a></td></tr>';
			}
			$o .= '</tbody></table>';
		}
		foreach ( $out as $src => $list ) {
			$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: 1: number of songs, 2: MLC or ASCAP */ _n( '%1$d released song not counted as missing from %2$s', '%1$d released songs not counted as missing from %2$s', count( $list ), 'songpress' ), count( $list ), $names[ $src ] ) ) . '</summary><p class="spe-help">' . esc_html( sprintf( /* translators: %s: MLC or ASCAP */ __( 'None of their writers or publishers has a share that %s would pay, going by the shares on the song and the society filled in under People.', 'songpress' ), $names[ $src ] ) ) . '</p><ul>';
			foreach ( $list as $r ) {
				$o .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $r[0]->id ) ) . '">' . esc_html( $r[0]->serial . ' ' . $r[0]->title ) . '</a>' . ( '' !== $r[1] ? ' (' . esc_html( $r[1] ) . ')' : '' ) . '</li>';
			}
			$o .= '</ul></details>';
		}
		return $o;
	}

	/** One society's cell: what has come, then where the registration stands and what to do next. */
	private static function cell( $w, $src, $name, array $state, $hint, $now ) {
		if ( 'paid' === $state[0] ) {
			return '<span class="spr-chip green">' . esc_html__( 'Money received', 'songpress' ) . '</span>';
		}
		if ( 'unloaded' === $state[0] ) {
			return '<small>' . esc_html__( 'No statements loaded', 'songpress' ) . '</small>';
		}
		if ( 'noshare' === $state[0] ) {
			return '<small>' . esc_html( '' !== $state[1] ? sprintf( /* translators: %s: society names */ __( 'Not expected: its writers and publishers are with %s', 'songpress' ), $state[1] ) : __( 'Not expected: nobody has a share', 'songpress' ) ) . '</small>';
		}
		$st = Songpress_Registrations::status( $w, $src, $now );
		if ( 'green' === $st['state'] ) {
			$reg  = sprintf( /* translators: %s: registry code */ __( 'Registered: %s', 'songpress' ), $st['code'] );
			$next = sprintf( /* translators: %s: MLC or ASCAP */ __( 'Look it up in your %s account to check your share.', 'songpress' ), $name );
		} elseif ( 'gold' === $st['state'] ) {
			$reg  = '' !== $st['started'] ? sprintf( /* translators: %s: date */ __( 'In progress since %s', 'songpress' ), $st['started'] ) : __( 'In progress', 'songpress' );
			$next = sprintf( /* translators: %s: MLC or ASCAP */ __( 'Check with %s whether it went through.', 'songpress' ), $name );
		} else {
			$reg  = sprintf( /* translators: %s: MLC or ASCAP */ __( 'No %s number here', 'songpress' ), $name );
			$next = sprintf( /* translators: %s: MLC or ASCAP */ __( 'Look it up at %s, and register it if it isn\'t there.', 'songpress' ), $name );
		}
		$chip = '<span class="spr-chip ' . esc_attr( $st['state'] ) . '">' . esc_html( $reg ) . '</span>';
		if ( 'soon' === $state[0] ) {
			return '<b>' . esc_html__( 'Too soon', 'songpress' ) . '</b> ' . $chip . '<small>' . esc_html( sprintf( /* translators: %s: quarter */ __( 'Look for it on the %s statement.', 'songpress' ), $state[1] ) ) . '</small>';
		}
		$link = '';
		if ( $hint && 'line' === $hint[0] ) {
			$next = sprintf( /* translators: 1: amount, 2: MLC or ASCAP, 3: title on the statement */ __( '%1$s from %2$s for “%3$s” is on a statement but not counted for this song. If it is this song, make sure that title is in its Other titles, then rebuild from kept statements.', 'songpress' ), Songpress_Money::money( $hint[2] ), $name, $hint[1] );
			$link = ' <a href="' . esc_url( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Open Reconcile', 'songpress' ) . '</a>';
		} elseif ( $hint ) {
			$next = sprintf( /* translators: 1: work number, 2: MLC or ASCAP */ __( '%1$s has the same title and has %2$s money, which may be this song\'s. Check that one first.', 'songpress' ), $hint[1], $name );
		} elseif ( 'ascap' === $src && ! self::known_ascap( $w ) ) {
			$next = __( 'None of its writers or publishers has ASCAP filled in under People, so check that first.', 'songpress' );
		}
		return '<b>' . esc_html__( 'Nothing yet', 'songpress' ) . '</b> ' . $chip . '<small>' . esc_html( $next ) . $link . '</small>';
	}
}
