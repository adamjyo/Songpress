<?php
defined( 'ABSPATH' ) || exit;

/**
 * The songs behind the Money page's warning that people's shares add up to more than the statements brought in: per income
 * stream and song, what people were given, what the statements brought in, the difference and its likely reason.
 * It only reads: nothing here changes a share, a statement or a payment.
 */
class Songpress_ShareGaps {

	/** Songs shown before the rest are folded away, for each income stream. */
	const FIRST = 40;

	/**
	 * Each stream the warning names: src => object of
	 *   income, shares  the two sides, as in the warning
	 *   songs           songs people were given more for than came in, biggest first: ->title, ->serial, ->id (0 when it is no song here),
	 *                   ->shares, ->income, ->over, ->late (the part of ->over in quarters not settled yet), ->why (reasons),
	 *                   ->rows (quarter => array( shares, income )), ->people (name => amount)
	 *   over, less, misc  over: those songs' differences; less: what people were not given on other songs; misc: money on no song.
	 *                   over - less - misc is shares - income
	 *   late            the part of over in quarters not settled yet
	 */
	public static function build() {
		global $wpdb;
		$gaps = Songpress_Money::share_gaps();
		if ( ! $gaps ) {
			return array();
		}
		$t     = function ( $n ) { return Songpress_Install::table( $n ); };
		$songs = array();
		$ser   = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title, alt_titles FROM ' . $t( 'songs' ) ) as $s ) { // phpcs:ignore WordPress.DB
			$songs[ (int) $s->id ]     = $s;
			$ser[ (string) $s->serial ] = (int) $s->id;
		}
		$x = array(); // src => key => what is on it; a key is "s" and a song's id, or "t" and a title no song is joined to
		$at = function ( $src, $key ) use ( &$x ) {
			if ( ! isset( $x[ $src ][ $key ] ) ) {
				$x[ $src ][ $key ] = (object) array( 'rows' => array(), 'people' => array(), 'titles' => array(), 'twice' => 0, 'stored' => array(), 'band' => null, 'moved' => 0.0 );
			}
			return $x[ $src ][ $key ];
		};
		$give = function ( $o, $q, $who, $amt ) {
			$o->rows[ $q ]      = $o->rows[ $q ] ?? array( 0.0, 0.0 );
			$o->rows[ $q ][0]  += $amt;
			$o->people[ $who ] = ( $o->people[ $who ] ?? 0 ) + $amt;
		};
		$pool = array();
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, quarter, src, SUM(amount) AS a FROM ' . $t( 'earnings' ) . ' GROUP BY song_id, quarter, src' ) as $r ) { // phpcs:ignore WordPress.DB
			if ( ! isset( $gaps[ $r->src ] ) ) {
				continue;
			}
			if ( (int) $r->song_id ) {
				$o                        = $at( $r->src, 's' . (int) $r->song_id );
				$o->rows[ $r->quarter ]    = $o->rows[ $r->quarter ] ?? array( 0.0, 0.0 );
				$o->rows[ $r->quarter ][1] += (float) $r->a;
			} else {
				$pool[ $r->src ][ $r->quarter ] = (float) $r->a;
			}
		}
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, work_title, MIN(person) AS person, quarter, src, amount, COUNT(*) AS n FROM ' . $t( 'person_earnings' ) . ' GROUP BY song_id, work_title, person_key, quarter, src, amount' ) as $r ) { // phpcs:ignore WordPress.DB
			if ( ! isset( $gaps[ $r->src ] ) ) {
				continue;
			}
			$sid = (int) $r->song_id;
			$o   = $at( $r->src, $sid ? 's' . $sid : 't' . Songpress_Money::norm_title( $r->work_title ) );
			$amt = (float) $r->amount * (int) $r->n;
			$give( $o, $r->quarter, $r->person, $amt );
			$o->stored[ $r->person ] = ( $o->stored[ $r->person ] ?? 0 ) + $amt;
			$o->titles[ (string) $r->work_title ] = ( $o->titles[ (string) $r->work_title ] ?? 0 ) + $amt;
			$o->twice += (int) $r->n > 1 && abs( (float) $r->amount ) >= 0.005 ? $amt - (float) $r->amount : 0;
		}
		if ( isset( $gaps['distrokid'] ) ) { // what a band's payee gets is worked out as the page opens, not kept as a line
			list( , $lines ) = Songpress_Money::band_lines();
			foreach ( $lines as $l ) {
				if ( '' === Songpress_Money::person_key( $l->payee ) ) {
					continue;
				}
				$o = $at( 'distrokid', 's' . $l->song_id );
				$give( $o, $l->quarter, $l->payee . ' (' . $l->name . ')', $l->gross - $l->performers );
				$o->band = $o->band ?? array( $l->payee, $l->name, 0.0 );
				$o->band[2] += $l->performers;
			}
		}
		// Songwriter money moved off a work as Misc income is still that work's lines' money: counted with them, as far as it is still there.
		foreach ( (array) get_option( 'songpress_misc_report', array() ) as $m ) {
			list( $serial, , , $src, $q, $amt ) = array_pad( (array) $m, 6, '' );
			$key = 's' . ( $ser[ (string) $serial ] ?? (int) ltrim( (string) $serial, '#' ) );
			if ( ( ! isset( $ser[ (string) $serial ] ) && 0 !== strpos( (string) $serial, '#' ) ) || ! isset( $x[ $src ][ $key ]->rows[ $q ], $pool[ $src ][ $q ] ) ) {
				continue;
			}
			$row = &$x[ $src ][ $key ]->rows[ $q ];
			$amt = max( 0.0, min( (float) $amt, $pool[ $src ][ $q ], $row[0] - $row[1] ) );
			$row[1]             += $amt;
			$pool[ $src ][ $q ] -= $amt;
			unset( $row );
			$x[ $src ][ $key ]->moved += $amt;
		}
		$gone = self::deleted_titles();
		list( , $by_title ) = Songpress_Money::lookups();
		$settled = Songpress_Money::band_settled_through();
		$out     = array();
		foreach ( $gaps as $src => $g ) {
			$s = (object) array( 'income' => $g[0], 'shares' => $g[1], 'songs' => array(), 'over' => 0.0, 'less' => 0.0, 'misc' => array_sum( $pool[ $src ] ?? array() ), 'late' => 0.0 );
			foreach ( $x[ $src ] ?? array() as $key => $o ) {
				$o->shares = array_sum( array_column( $o->rows, 0 ) );
				$o->income = array_sum( array_column( $o->rows, 1 ) );
				$o->over   = $o->shares - $o->income;
				if ( $o->over < 0.005 ) {
					$s->less -= $o->over;
					continue;
				}
				$o->id   = 's' === $key[0] ? (int) substr( $key, 1 ) : 0;
				$song    = $songs[ $o->id ] ?? null;
				arsort( $o->titles );
				$o->title  = $song ? (string) $song->title : (string) key( $o->titles );
				$o->serial = $song ? (string) $song->serial : '';
				$o->late   = 0.0;
				foreach ( $o->rows as $q => $r ) {
					$o->late += strcmp( (string) $q, $settled ) > 0 ? $r[0] - $r[1] : 0;
				}
				$o->why = $song ? self::why( $src, $song, $o ) : array( self::why_gone( $o, $gone, $songs[ $by_title[ Songpress_Money::norm_title( $o->title ) ] ?? 0 ] ?? null ) );
				$o->id  = $song ? $o->id : 0;
				ksort( $o->rows );
				arsort( $o->people );
				$s->over   += $o->over;
				$s->late   += $o->late;
				$s->songs[] = $o;
			}
			usort( $s->songs, function ( $a, $b ) { return $b->over <=> $a->over ?: strcmp( $a->title, $b->title ); } );
			$out[ $src ] = $s;
		}
		return $out;
	}

	/** Titles of works deleted here, as far back as Activity goes: normalized title => the day of the newest delete. */
	private static function deleted_titles() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT subject, created_at FROM ' . Songpress_Install::table( 'audit' ) . " WHERE action = 'Deleted a work' ORDER BY id" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ Songpress_Money::norm_title( preg_replace( '/^\d+(?:-\d+)?\s+/', '', (string) $r->subject ) ) ] = substr( (string) $r->created_at, 0, 10 );
		}
		unset( $out[''] );
		return $out;
	}

	/** Why lines that belong to no song here are over. */
	private static function why_gone( $o, array $gone, $twin ) {
		$n = Songpress_Money::norm_title( $o->title );
		if ( $twin ) {
			return sprintf( /* translators: 1: serial number, 2: date or nothing */ __( 'These lines are not joined to %1$s, which has the same title%2$s, so they may be the same money a second time.', 'songpress' ), $twin->serial, isset( $gone[ $n ] ) ? ' ' . sprintf( /* translators: %s: date */ __( '(another work with this title was deleted on %s)', 'songpress' ), $gone[ $n ] ) : '' );
		}
		if ( isset( $gone[ $n ] ) ) {
			return sprintf( /* translators: %s: date */ __( 'This song was deleted on %s. Its statement money went with it, and people\'s shares stayed.', 'songpress' ), $gone[ $n ] );
		}
		return '' === $n ? __( 'Old lines with no song title.', 'songpress' ) : __( 'No song here has this title: a song deleted earlier, or an old catalog line.', 'songpress' );
	}

	/** Why a song's shares are over, the likeliest first. */
	private static function why( $src, $song, $o ) {
		$name = Songpress_Money::SOURCES[ $src ] ?? strtoupper( $src );
		$why  = array();
		$odd  = array();
		$left = -$o->moved; // their money that was moved to Misc income is counted already
		foreach ( $o->titles as $t => $a ) {
			if ( abs( $a ) >= 0.005 && ! Songpress_Money::title_fits( $song, $t ) ) {
				$odd[] = $t;
				$left += $a;
			}
		}
		if ( $odd && $left >= 0.005 ) {
			$why[] = sprintf( /* translators: %s: song titles */ __( 'It holds people\'s lines for another title: %s.', 'songpress' ), implode( ', ', array_slice( $odd, 0, 3 ) ) );
		}
		if ( abs( $o->income ) < 0.005 ) {
			$why[] = sprintf( /* translators: %s: MLC, DistroKid */ __( 'It has no %s statement money, only people\'s shares.', 'songpress' ), $name );
		}
		if ( $o->twice >= 0.005 ) {
			$why[] = sprintf( /* translators: %s: money */ __( 'The same line is there more than once (%s of it).', 'songpress' ), Songpress_Money::money( $o->twice ) );
		}
		$had = array_sum( $o->stored );
		if ( $o->band && $had - $o->band[2] >= 0.005 && abs( $o->income ) >= 0.005 ) {
			$why[] = $o->band[2] < 0.005
				? sprintf( /* translators: 1: person, 2: band, 3: money, 4: names */ __( 'No performer has a share now, so %1$s gets all of it for %2$s, and older performer lines of %3$s are still there (%4$s).', 'songpress' ), $o->band[0], $o->band[1], Songpress_Money::money( $had ), implode( ', ', array_keys( $o->stored ) ) )
				: sprintf( /* translators: 1: money, 2: money */ __( 'Performers were given %1$s, but their shares now come to %2$s, so the band\'s part covers the rest again.', 'songpress' ), Songpress_Money::money( $had ), Songpress_Money::money( $o->band[2] ) );
		}
		if ( ! $why ) {
			$none = array();
			foreach ( $o->rows as $q => $r ) {
				if ( $r[0] >= 0.005 && abs( $r[1] ) < 0.005 ) {
					$none[] = str_replace( '-', ' ', (string) $q );
				}
			}
			$why[] = $none
				? sprintf( /* translators: %s: quarters */ __( 'People have shares for quarters with no statement money on this song: %s.', 'songpress' ), implode( ', ', $none ) )
				: __( 'The shares given come to more than the statements. The credits may have changed after they were worked out.', 'songpress' );
		}
		return $why;
	}

	/* ---------- screen ---------- */

	public static function url() {
		return add_query_arg( array( 'sp_page' => 'share-gaps' ), Songpress_Editor::list_url() );
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$m  = array( 'Songpress_Money', 'money' );
		$o  = '<div class="songpress sp-app sp-editor sp-money spsg"><div class="spe-top"><h2>' . esc_html__( 'Songs behind the difference', 'songpress' ) . '</h2></div>';
		$o .= '<p><a href="' . esc_url( add_query_arg( 'sp_page', 'money', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Back to Money', 'songpress' ) . '</a></p>';
		$all = self::build();
		if ( ! $all ) {
			return $o . '<p class="spe-help">' . esc_html__( 'People\'s shares are within what your statements brought in. There is nothing to list.', 'songpress' ) . '</p></div>';
		}
		$q  = str_replace( '-', ' ', Songpress_Money::band_settled_through() );
		$o .= '<p class="spe-help">' . esc_html__( 'Songs where people\'s shares are more than the statements brought in, the biggest first. This page only shows them: nothing here changes a figure.', 'songpress' ) . '</p>';
		foreach ( $all as $src => $s ) {
			$name = Songpress_Money::SOURCES[ $src ] ?? ( '' === $src ? __( 'Unknown', 'songpress' ) : strtoupper( $src ) );
			$o   .= '<h3>' . esc_html( sprintf( /* translators: 1: income stream, 2: money */ __( '%1$s: %2$s too much', 'songpress' ), $name, $m( $s->shares - $s->income ) ) ) . '</h3>';
			$say  = array( sprintf( /* translators: 1: money, 2: money, 3: number of songs, 4: money */ _n( 'People\'s shares are %1$s and statements %2$s. %3$d song is over, by %4$s.', 'People\'s shares are %1$s and statements %2$s. %3$d songs are over, by %4$s together.', count( $s->songs ), 'songpress' ), $m( $s->shares ), $m( $s->income ), count( $s->songs ), $m( $s->over ) ) );
			if ( $s->less >= 0.005 ) {
				$say[] = sprintf( /* translators: %s: money */ __( 'On other songs %s came in that nobody has a share of, which hides that much of it.', 'songpress' ), $m( $s->less ) );
			}
			if ( abs( $s->misc ) >= 0.005 ) {
				$say[] = sprintf( /* translators: %s: money */ __( 'Another %s came in for titles that are no song here (Misc income).', 'songpress' ), $m( $s->misc ) );
			}
			$say[] = $s->late >= 0.005
				? sprintf( /* translators: 1: money, 2: quarter */ __( '%1$s of what is over is in quarters after %2$s, so it counts in what people are owed.', 'songpress' ), $m( $s->late ), $q )
				: sprintf( /* translators: %s: quarter */ __( 'All of what is over is in quarters up to %s, which are shown as paid in full.', 'songpress' ), $q );
			$o .= '<p class="spe-help">' . esc_html( implode( ' ', $say ) ) . '</p>' . self::table( array_slice( $s->songs, 0, self::FIRST ) );
			$rest = array_slice( $s->songs, self::FIRST );
			if ( $rest ) {
				$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: 1: number of songs, 2: money */ _n( '%1$d more song, %2$s', '%1$d more songs, %2$s together', count( $rest ), 'songpress' ), count( $rest ), $m( array_sum( array_column( $rest, 'over' ) ) ) ) ) . '</summary>' . self::table( $rest ) . '</details>';
			}
		}
		return $o . '</div>';
	}

	private static function table( array $songs ) {
		$m = array( 'Songpress_Money', 'money' );
		$o = '<table class="spe-moneyt spsg-t"><thead><tr><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th class="r">' . esc_html__( 'People\'s shares', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Statements', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Too much', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $songs as $s ) {
			$t  = '' !== $s->title ? $s->title : __( '(no title)', 'songpress' );
			$o .= '<tr><td>' . ( $s->id ? '<a href="' . esc_url( Songpress_Editor::edit_url( $s->id ) ) . '"><b>' . esc_html( $s->serial ) . '</b> ' . esc_html( $t ) . '</a>' : '<b>' . esc_html( $t ) . '</b>' )
				. '<small>' . esc_html( implode( ' ', $s->why ) ) . '</small><details class="spe-moneyd"><summary>' . esc_html__( 'Quarters and people', 'songpress' ) . '</summary><table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Quarter', 'songpress' ) . '</th><th class="r">' . esc_html__( 'People\'s shares', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Statements', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $s->rows as $q => $r ) {
				if ( abs( $r[0] ) >= 0.005 || abs( $r[1] ) >= 0.005 ) {
					$o .= '<tr><td>' . esc_html( str_replace( '-', ' ', (string) $q ) ) . '</td><td class="r">' . esc_html( $m( $r[0] ) ) . '</td><td class="r">' . esc_html( $m( $r[1] ) ) . '</td></tr>';
				}
			}
			$who = array();
			foreach ( $s->people as $n => $a ) {
				if ( abs( $a ) >= 0.005 ) {
					$who[] = $n . ' ' . $m( $a );
				}
			}
			$o .= '</tbody></table><p class="spe-help">' . esc_html( implode( ', ', $who ) ) . '</p></details></td><td class="r">' . esc_html( $m( $s->shares ) ) . '</td><td class="r">' . esc_html( $m( $s->income ) ) . '</td><td class="r"><b>' . esc_html( $m( $s->over ) ) . '</b></td></tr>';
		}
		return $o . '</tbody></table>';
	}
}
