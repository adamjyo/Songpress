<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Money follows a work (Adam, 2027-01-01: "when i change works information, update the money to reflect what has changed").
 *
 * People and shares are worked out again in the save itself (Songpress_Songs::replace_credits()). This is the rest: a work's title,
 * Other titles, ISRC or society numbers decide which statement lines are its own, so when one of them changes, the lines that name
 * the old or the new one are looked at again. Only those. Nothing else in the catalog is worked out again.
 *
 * The editor saves as you type, so a half-typed title would match the wrong song. A change is noted in the save, and the lines are
 * looked at a minute after the last one, or as soon as a screen that shows money is opened.
 *
 * A line only moves when it is certain where it belongs: one song has that society number, that ISRC or that title. Anything else
 * stays where it is. A line also only moves when the kept lines and the income agree on where it is counted now, so no money is lost
 * or counted twice. Money from the old catalog has no kept lines and is never moved.
 */
class Songpress_MoneyFollows {
	const OPTION = 'songpress_money_follows';       // works changed since the last look: id => their titles and numbers before
	const DOING  = 'songpress_money_follows_doing'; // the ones being looked at, so a look that is cut off is done again
	const HOOK   = 'songpress_money_follows_work';
	const SRCS   = array( 'mlc', 'ascap', 'ccli' ); // songwriter money. DistroKid goes by ISRC (Songpress_Isrc::fix_all())
	const KINDS  = array( 'isrc', 'ascap', 'ccli', 'mlc' );
	const TINY   = 0.0005;

	private static $watch = array();
	private static $many  = null; // the works noted in one big load, kept until it is saved

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'settle' ) );
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	/* ---------- noting a change ---------- */

	/** A work's titles and numbers as they are, before something changes them. */
	private static function shot( $song ) {
		$o = array( 'title' => (string) ( $song->title ?? '' ), 'alt_titles' => (string) ( $song->alt_titles ?? '' ), 'codes' => array() );
		foreach ( Songpress_Songs::identifiers( (int) $song->id ) as $r ) {
			$k = strtolower( (string) $r->kind );
			$v = self::code( $r->value );
			if ( in_array( $k, self::KINDS, true ) && '' !== $v ) {
				$o['codes'][ $k ][] = $v;
			}
		}
		foreach ( $o['codes'] as $k => $v ) {
			sort( $o['codes'][ $k ] );
		}
		ksort( $o['codes'] );
		return $o;
	}

	private static function code( $v ) {
		return Songpress_Money::code( $v );
	}

	/** Call before a work's title or numbers are written, and saved() after. $song: the work as it is now. */
	public static function watch( $song ) {
		if ( $song && ! isset( self::$watch[ (int) $song->id ] ) ) {
			self::$watch[ (int) $song->id ] = self::shot( $song );
		}
	}

	/** The work was written: when a title or a number is another one now, its money is looked at. An import that is not a person's edit is not noted. */
	public static function saved( $id, $always = false ) {
		$was = self::$watch[ (int) $id ] ?? null;
		unset( self::$watch[ (int) $id ] );
		$song = $was && ( $always || null !== self::$many || Songpress_Songs::$auto_users ) ? Songpress_Songs::get( (int) $id ) : null;
		if ( ! $song ) {
			return;
		}
		$now = self::shot( $song );
		if ( $now['codes'] !== $was['codes'] || self::names( $now ) !== self::names( $was ) ) {
			self::note( array( (int) $id => $was ) );
		}
	}

	/** Works that gained a title or a number in one go (a new song, a list loaded on Reconcile). */
	public static function added( array $ids ) {
		if ( $ids ) {
			self::note( array_fill_keys( array_map( 'intval', $ids ), array() ) );
		}
	}

	/** A load of many works starts (true) or is saved (false): they are noted once, at the end. Null: it was not saved, so nothing changed. */
	public static function many( $on ) {
		$all        = self::$many;
		self::$many = $on ? array() : null;
		if ( false === $on && $all ) {
			self::note( $all );
		}
		if ( null === $on ) {
			self::$watch = array();
		}
	}

	private static function note( array $shots ) {
		if ( null !== self::$many ) {
			self::$many += $shots;
			return;
		}
		update_option( self::OPTION, self::queue() + $shots, false ); // what it was before the first change is what counts
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	private static function queue( $name = self::OPTION ) {
		$q = get_option( $name, array() );
		return is_array( $q ) ? $q : array();
	}

	/** The titles of a work as statements are compared with them. */
	private static function names( array $shot ) {
		$o = array();
		foreach ( array_merge( array( $shot['title'] ?? '' ), preg_split( '/[\r\n;|]+/', (string) ( $shot['alt_titles'] ?? '' ) ) ) as $n ) {
			$n = Songpress_Money::norm_title( $n );
			if ( '' !== $n ) {
				$o[ $n ] = $n;
			}
		}
		ksort( $o );
		return $o;
	}

	/* ---------- where a line belongs ---------- */

	/** Who has each title, ISRC and society number: number => array( family => lowest song id ). */
	private static function maps() {
		global $wpdb;
		$m = array( 'fam' => array(), 'title' => array(), 'other' => array(), 'isrcs' => array() );
		foreach ( (array) $wpdb->get_results( 'SELECT id, family_id, title, alt_titles FROM ' . self::t( 'songs' ) . ' ORDER BY id' ) as $s ) { // phpcs:ignore WordPress.DB
			$id              = (int) $s->id;
			$f               = (int) $s->family_id;
			$m['fam'][ $id ] = $f;
			$own             = Songpress_Money::norm_title( $s->title );
			foreach ( self::names( (array) $s ) as $n ) {
				$to                  = $n === $own ? 'title' : 'other';
				$m[ $to ][ $n ][ $f ] = $m[ $to ][ $n ][ $f ] ?? $id;
			}
		}
		foreach ( (array) $wpdb->get_results( 'SELECT i.song_id, i.kind, i.value, s.family_id FROM ' . self::t( 'identifiers' ) . ' i JOIN ' . self::t( 'songs' ) . " s ON s.id = i.song_id WHERE i.kind IN ('" . implode( "','", self::KINDS ) . "') ORDER BY s.version_no, s.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$c = self::code( $r->value );
			$f = (int) $r->family_id;
			if ( '' !== $c ) {
				$m[ $r->kind ][ $c ][ $f ] = $m[ $r->kind ][ $c ][ $f ] ?? (int) $r->song_id;
				if ( 'isrc' === $r->kind ) {
					$m['isrcs'][ $c ][ (int) $r->song_id ] = (int) $r->song_id;
				}
			}
		}
		return $m;
	}

	/** The one song this line belongs to, in the order an upload looks for it, or 0 when that is not certain. */
	private static function place( array $m, $src, $title, $isrc, $code = '' ) {
		$one = function ( $who ) {
			return 1 === count( $who ) ? (int) reset( $who ) : 0;
		};
		$c = self::code( $code );
		$i = self::code( $isrc );
		$n = Songpress_Money::norm_title( $title );
		if ( '' !== $c && in_array( $src, array( 'ascap', 'ccli' ), true ) && 1 === count( $m[ $src ][ $c ] ?? array() ) ) {
			return $one( $m[ $src ][ $c ] );
		}
		if ( '' !== $i && ! empty( $m['isrcs'][ $i ] ) ) {
			if ( 'distrokid' === $src ) {
				return $one( $m['isrcs'][ $i ] );
			}
			$id = $one( $m['isrc'][ $i ] );
			return $id && Songpress_Money::title_fits( Songpress_Songs::get( $id ), $title ) ? $id : 0; // songwriter money for another song's title is not this work's
		}
		if ( '' !== $n && ( isset( $m['title'][ $n ] ) || isset( $m['other'][ $n ] ) ) ) {
			return $one( $m['title'][ $n ] ?? $m['other'][ $n ] ); // a real title wins over another work's other title
		}
		return '' !== $c && 'mlc' === $src ? $one( $m['mlc'][ $c ] ?? array() ) : 0;
	}

	/* ---------- moving the money ---------- */

	/**
	 * Look at the lines of every work that changed since the last time, and move the ones that now belong to another song.
	 * Returns array( lines moved, amount moved ).
	 */
	public static function settle() {
		global $wpdb;
		if ( ! self::queue() && ! self::queue( self::DOING ) ) {
			return array( 0, 0.0 );
		}
		if ( 1 !== (int) $wpdb->get_var( "SELECT GET_LOCK('songpress_money_follows', 0)" ) ) {
			return array( 0, 0.0 ); // another page is at it
		}
		try {
			$todo = self::queue( self::DOING ) + self::queue();
			update_option( self::DOING, $todo, false ); // a save from here on starts a new note
			update_option( self::OPTION, array(), false );
			$wpdb->query( 'BEGIN' );
			try {
				$r = self::move( $todo );
				$wpdb->query( 'COMMIT' );
			} catch ( \Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				error_log( 'SongPress: money was not moved after a change to a work: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- it is tried again next time
				return array( 0, 0.0 );
			}
			update_option( self::DOING, array(), false );
			return $r;
		} finally {
			$wpdb->query( "SELECT RELEASE_LOCK('songpress_money_follows')" );
		}
	}

	private static function move( array $todo ) {
		global $wpdb;
		$m    = self::maps();
		$todo = array_intersect_key( $todo, $m['fam'] ); // a deleted song's money went with it
		if ( ! $todo ) {
			return array( 0, 0.0 );
		}
		$pt    = self::t( 'person_earnings' );
		$fams  = array();
		$names = array();
		$codes = array_fill_keys( self::KINDS, array() );
		$olds  = array();
		foreach ( $todo as $id => $was ) {
			$song = Songpress_Songs::get( (int) $id );
			$now  = self::shot( $song );
			$fams[ $m['fam'][ $id ] ] = 1;
			$names += self::names( $now ) + self::names( $was );
			foreach ( self::KINDS as $k ) {
				$codes[ $k ] += array_fill_keys( array_merge( $now['codes'][ $k ] ?? array(), $was['codes'][ $k ] ?? array() ), 1 );
			}
			if ( $was ) {
				$olds[ (int) $id ] = (object) $was;
				if ( '' !== trim( $was['title'] ) && '' !== trim( $now['title'] ) && $was['title'] !== $now['title'] ) { // the same money, under the song's name as it is now
					$wpdb->query( $wpdb->prepare( "UPDATE {$pt} SET work_title = %s WHERE song_id = %d AND LOWER(work_title) = LOWER(%s)", $now['title'], (int) $id, $was['title'] ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
		$ids  = array_keys( array_intersect_key( array_fill_keys( array_keys( $m['fam'] ), 1 ), array_filter( $m['fam'], function ( $f ) use ( $fams ) { return isset( $fams[ $f ] ); } ) ) );
		$done = array( 'n' => 0, 'amount' => 0.0, 'songs' => array() );

		foreach ( self::concerned( $ids, $names, $codes ) as $cell => $lines ) {
			list( $src, $q ) = explode( '|', $cell );
			self::move_cell( $m, $src, $q, $lines, $olds, $done );
		}

		// DistroKid: a sales line goes to the one recording that has its ISRC.
		$one = array();
		foreach ( array_keys( $codes['isrc'] ) as $c ) {
			if ( 1 === count( $m['isrcs'][ $c ] ?? array() ) ) {
				$one[] = Songpress_Isrc::norm( $c );
				$to    = (int) reset( $m['isrcs'][ $c ] );
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'statement_lines' ) . " SET song_id = %d WHERE src = 'distrokid' AND isrc = %s", $to, $c ) ); // phpcs:ignore WordPress.DB
			}
		}
		if ( $one ) {
			$rep = Songpress_Isrc::fix_all( $one );
			if ( $rep['moved_amount'] ) {
				$done['n']      += (int) $rep['moved_lines'];
				$done['amount'] += (float) $rep['moved_amount'];
			}
		}
		self::found( $m, $fams, $done );

		if ( $done['n'] && class_exists( 'Songpress_Audit' ) ) {
			$who = array();
			foreach ( array_keys( $todo ) as $id ) {
				$who[] = (string) Songpress_Songs::get( (int) $id )->serial;
			}
			Songpress_Audit::log( 'money', 'Moved statement money after a change to a work', mb_substr( implode( ', ', $who ), 0, 180 ), array( 'lines moved' => $done['n'], 'money moved' => round( $done['amount'], 2 ) ) );
		}
		return array( $done['n'], round( $done['amount'], 6 ) );
	}

	/** The kept songwriter lines that are on these works, or that name one of these titles or numbers: "src|quarter" => line id => line. */
	private static function concerned( array $ids, array $names, array $codes ) {
		global $wpdb;
		$t   = self::t( 'statement_lines' );
		$in  = "((src IN ('" . implode( "','", self::SRCS ) . "') OR SUBSTR(src, 1, 5) = 'ccli_') AND src <> 'ccli_works' AND quarter <> 'works')";
		$or  = array( 'song_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' );
		$is  = function ( $col, $keep ) use ( $wpdb, $t, $in, &$or ) { // as it is written in the statements, which is not how it is compared
			$hit = array();
			foreach ( (array) $wpdb->get_col( "SELECT DISTINCT {$col} FROM {$t} WHERE {$in} AND {$col} <> ''" ) as $v ) { // phpcs:ignore WordPress.DB
				if ( $keep( $v ) ) {
					$hit[] = $wpdb->prepare( '%s', $v );
				}
			}
			foreach ( array_chunk( $hit, 200 ) as $c ) {
				$or[] = "{$col} IN (" . implode( ',', $c ) . ')';
			}
		};
		$num = $codes['ascap'] + $codes['ccli'] + $codes['mlc'];
		$is( 'title', function ( $v ) use ( $names ) { return isset( $names[ Songpress_Money::norm_title( $v ) ] ); } );
		if ( $codes['isrc'] ) {
			$is( 'isrc', function ( $v ) use ( $codes ) { return isset( $codes['isrc'][ self::code( $v ) ] ); } );
		}
		if ( $num ) {
			$is( 'code', function ( $v ) use ( $num ) { return isset( $num[ self::code( $v ) ] ); } );
		}
		$out = array();
		foreach ( $or as $w ) {
			foreach ( (array) $wpdb->get_results( "SELECT id, src, quarter, title, isrc, code, song_id, amount FROM {$t} WHERE {$in} AND {$w}" ) as $r ) { // phpcs:ignore WordPress.DB
				$src = 0 === strpos( $r->src, 'ccli' ) ? 'ccli' : $r->src;
				$out[ $src . '|' . $r->quarter ][ (int) $r->id ] = $r;
			}
		}
		return $out;
	}

	/** Every line of one source and quarter that counts as money, by line id. */
	private static function counted( $src, $q ) {
		global $wpdb;
		$out = array();
		if ( 'ccli' === $src ) { // only what has arrived, in dollars
			foreach ( Songpress_Statements::counted( 'ccli', $q ) as $l ) {
				$out[ (int) $l['id'] ] = (object) array( 'id' => (int) $l['id'], 'title' => $l['title'], 'isrc' => $l['isrc'], 'code' => $l['code'], 'song_id' => (int) $l['song_id'], 'amount' => (float) $l['amount'] );
			}
			return $out;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, isrc, code, song_id, amount FROM ' . self::t( 'statement_lines' ) . ' WHERE src = %s AND quarter = %s', $src, $q ) ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ (int) $r->id ] = $r;
		}
		return $out;
	}

	/** Statements were applied again from the kept lines: each line names the song its money went to, as in a load. */
	public static function repoint( $src, array $quarters ) {
		global $wpdb;
		$find = Songpress_Money::finder( $src );
		$to   = array();
		foreach ( array_unique( $quarters ) as $q ) {
			foreach ( self::counted( $src, $q ) as $id => $l ) {
				$song = $find( $l->title, $l->isrc, $l->code )[0];
				if ( $song !== (int) $l->song_id ) {
					$to[ $song ][] = (int) $id;
				}
			}
		}
		self::point( $to );
	}

	/** Song id => the kept lines that are for it now. */
	private static function point( array $to ) {
		global $wpdb;
		foreach ( $to as $song => $ids ) {
			foreach ( array_chunk( $ids, 500 ) as $c ) {
				$wpdb->query( 'UPDATE ' . self::t( 'statement_lines' ) . ' SET song_id = ' . (int) $song . ' WHERE id IN (' . implode( ',', array_map( 'intval', $c ) ) . ')' ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/** One source and quarter: move the lines that belong to another song now. */
	private static function move_cell( array $m, $src, $q, array $lines, array $olds, array &$done ) {
		global $wpdb;
		$want = array();
		foreach ( $lines as $id => $l ) {
			$to = self::place( $m, $src, $l->title, $l->isrc, $l->code );
			if ( $to ) {
				$want[ $id ] = $to;
			}
		}
		if ( ! $want ) {
			return;
		}
		$et   = self::t( 'earnings' );
		$all  = self::counted( $src, $q );
		$have = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT song_id, SUM(amount) AS a FROM {$et} WHERE src = %s AND quarter = %s GROUP BY song_id", $src, $q ) ) as $r ) { // phpcs:ignore WordPress.DB
			$have[ (int) $r->song_id ] = (float) $r->a;
		}
		$left = get_option( 'songpress_unmatched', array() );
		$left = is_array( $left ) ? $left : array();
		$sets = array();
		foreach ( $all as $l ) {
			$sets[ (int) $l->song_id ][] = $l;
		}
		$misc  = array(); // song id => line ids of its lines that are counted as Misc income, or null when the income does not add up to its lines
		$delta = array();
		$point = array();
		$moved = 0;
		foreach ( $want as $id => $to ) {
			$from = (int) $lines[ $id ]->song_id;
			if ( ! isset( $all[ $id ] ) ) { // not money yet: only which song it is for
				if ( $from !== $to && ( $m['fam'][ $from ] ?? 0 ) !== $m['fam'][ $to ] ) {
					$point[ $to ][] = $id;
				}
				continue;
			}
			$l   = $all[ $id ];
			$amt = (float) $l->amount;
			if ( ! $from ) { // no song had it, so it was left out of income: then it is on the list of songs not found
				$k = $src . '|' . Songpress_Money::norm_title( $l->title ) . '|' . $l->isrc;
				$x = $left[ $k ]['q'][ $q ] ?? null;
				if ( null === $x || ( $amt > 0 && (float) $x < $amt - self::TINY ) ) {
					continue;
				}
				$left[ $k ]['q'][ $q ] = (float) $x - $amt;
			} elseif ( ! isset( $m['fam'][ $from ] ) ) {
				continue; // a deleted song's
			} else {
				if ( ! array_key_exists( $from, $misc ) ) {
					$misc[ $from ] = self::in_misc( $src, $from, $sets[ $from ], $have[ $from ] ?? 0.0, $olds[ $from ] ?? null, $m );
				}
				if ( null === $misc[ $from ] ) {
					continue;
				}
				$at = isset( $misc[ $from ][ $id ] ) ? 0 : $from;
				if ( $at ? $m['fam'][ $from ] === $m['fam'][ $to ] : ( $amt > 0 && ( $have[0] ?? 0 ) + ( $delta[0] ?? 0 ) < $amt - self::TINY ) ) {
					continue; // it is there already; or Misc income does not hold it
				}
				$delta[ $at ] = ( $delta[ $at ] ?? 0.0 ) - $amt;
			}
			$delta[ $to ]   = ( $delta[ $to ] ?? 0.0 ) + $amt;
			$point[ $to ][] = $id;
			$done['amount'] += $amt;
			++$moved;
		}
		self::point( $point );
		if ( ! $moved ) {
			return;
		}
		$done['n'] += $moved;
		self::keep_left( $left );
		foreach ( $delta as $id => $d ) {
			self::put( (int) $id, $src, $q, ( $have[ $id ] ?? 0.0 ) + $d );
		}
	}

	/**
	 * Which of a song's kept lines are counted as Misc income: none, or the ones whose title is not the song's (by its titles now or before
	 * the change). The song's income says which. Null when it fits neither: then it is not certain where the lines are counted.
	 */
	private static function in_misc( $src, $song_id, array $lines, $have, $old, array $m ) {
		$tests = array( null, Songpress_Songs::get( $song_id ), $old );
		foreach ( $tests as $i => $song ) {
			if ( $i && ! $song ) {
				continue;
			}
			$sum = 0.0;
			$out = array();
			foreach ( $lines as $l ) {
				$mine = ! $i || Songpress_Money::title_fits( $song, $l->title ) || ( in_array( $src, array( 'ascap', 'ccli' ), true ) && isset( $m[ $src ][ self::code( $l->code ) ][ $m['fam'][ $song_id ] ] ) );
				if ( $mine ) {
					$sum += (float) $l->amount;
				} else {
					$out[ (int) $l->id ] = 1;
				}
			}
			if ( abs( $sum - $have ) < self::TINY ) {
				return $out;
			}
		}
		return null;
	}

	/** A song's income from one source and quarter is this now: save it, and work it out again for the song's writers. Song 0 is Misc income. */
	private static function put( $id, $src, $q, $amount ) {
		global $wpdb;
		$et     = self::t( 'earnings' );
		$pt     = self::t( 'person_earnings' );
		$amount = round( $amount, 6 );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$et} WHERE song_id = %d AND src = %s AND quarter = %s", $id, $src, $q ) ); // phpcs:ignore WordPress.DB
		if ( abs( $amount ) >= 0.00005 ) {
			$wpdb->insert( $et, array( 'song_id' => $id, 'quarter' => $q, 'src' => $src, 'amount' => $amount ) );
		} else {
			$amount = 0.0;
		}
		if ( ! $id ) {
			return;
		}
		$rows = $amount ? Songpress_Uploads::people_rows( $id, $q, $src, $amount ) : array();
		if ( $rows || ! $amount || Songpress_Uploads::has_payees( $id, $src ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$pt} WHERE song_id = %d AND src = %s AND quarter = %s", $id, $src, $q ) ); // phpcs:ignore WordPress.DB
			if ( $rows ) {
				Songpress_Money::batch( $pt, array( 'person', 'person_key', 'work_title', 'song_id', 'quarter', 'src', 'amount' ), $rows, 'INSERT' );
			}
		}
	}

	/** The list of songs not found, without what was counted just now. */
	private static function keep_left( array $left ) {
		foreach ( $left as $k => $x ) {
			foreach ( (array) ( $x['q'] ?? array() ) as $q => $a ) {
				if ( abs( (float) $a ) < 0.00005 ) {
					unset( $left[ $k ]['q'][ $q ] );
				}
			}
			if ( empty( $left[ $k ]['q'] ) ) {
				unset( $left[ $k ] );
			}
		}
		update_option( 'songpress_unmatched', $left, false );
	}

	/** Songs on the list of songs not found that are one of these works now: DistroKid's, and lines from before statements were kept whole. */
	private static function found( array $m, array $fams, array &$done ) {
		global $wpdb;
		$left = get_option( 'songpress_unmatched', array() );
		$any  = false;
		foreach ( is_array( $left ) ? $left : array() as $k => $x ) {
			$src = (string) $x['src'];
			$to  = self::place( $m, $src, $x['title'], $x['isrc'] );
			if ( ! $to || ! isset( $fams[ $m['fam'][ $to ] ] ) ) {
				continue;
			}
			foreach ( $x['q'] as $q => $amt ) {
				if ( 'distrokid' === $src ) {
					$got = Songpress_Isrc::shift( 0, $to, $q, (float) $amt );
				} else {
					$had = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . self::t( 'earnings' ) . ' WHERE song_id = %d AND src = %s AND quarter = %s', $to, $src, $q ) ); // phpcs:ignore WordPress.DB
					self::put( $to, $src, $q, $had + (float) $amt );
					$got = (float) $amt;
				}
				if ( 0.0 === (float) $got ) {
					continue;
				}
				$left[ $k ]['q'][ $q ] = 0;
				$done['amount']       += $got;
				++$done['n'];
				$any = true;
			}
			if ( 'distrokid' === $src ) {
				foreach ( array( 'stats', 'statement_lines' ) as $t ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( $t ) . ' SET song_id = %d WHERE song_id = 0 AND isrc = %s AND LOWER(title) = LOWER(%s)' . ( 'stats' === $t ? '' : " AND src = 'distrokid'" ), $to, $x['isrc'], $x['title'] ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
		if ( $any ) {
			self::keep_left( $left );
		}
	}
}
