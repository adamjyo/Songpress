<?php
/**
 * CCLI money that has not arrived (Adam, 2026-12-31: show it "as income for the songs, but don't pay it to writers, until
 * it arrives as income"). CCLI lists a region's songs every quarter but pays the region only once its balance is big
 * enough. Until then those lines are an estimate in US dollars: shown on their songs and here, and never saved as
 * earnings, so they are in no total, in nobody's share and in nothing anyone is owed. They become earnings when the
 * person types the dollars that arrived. US dollar lines count at once, unless an Account Activity shows their region's
 * balance carried forward.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Ccli_Unpaid {

	const ACTIVITY = 'songpress_ccli_activity'; // statement code => regions, see Songpress_Ccli_Statement::activity()
	const RATES    = 'songpress_ccli_rates'; // "GBP 2026-06-30" => US dollars for one, the rate's own day, 'ECB' or 'typed'
	const TRIED    = 'songpress_ccli_rates_tried';
	const ARRIVED  = 'songpress_ccli_arrived'; // currency, statement codes, US dollars, when
	const HELD     = 'songpress_ccli_held';

	private static $lines = null;

	public static function init() {
		foreach ( array( 'arrived', 'undo', 'rate', 'old' ) as $a ) {
			add_action( 'admin_post_songpress_ccli_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	private static function opt( $k ) {
		$v = get_option( $k, array() );
		return is_array( $v ) ? $v : array();
	}

	/* ---------- what has arrived ---------- */

	/** Keep an Account Activity's regions and rows (no bank details, see activity()). Whether it was one. */
	public static function keep_activity( $text ) {
		$a = Songpress_Ccli_Statement::activity( $text );
		if ( ! $a ) {
			return false;
		}
		$all               = self::opt( self::ACTIVITY );
		$all[ $a['code'] ] = $a['regions'];
		uksort( $all, function ( $x, $y ) { return strcmp( Songpress_Ccli_Statement::last_day( $x ), Songpress_Ccli_Statement::last_day( $y ) ); } );
		update_option( self::ACTIVITY, $all, false );
		self::$lines = null;
		return true;
	}

	/**
	 * Where each region stands on the newest Account Activity that lists it: region => currency, statement, balance, 'open'
	 * ("26Q2|US" => 1, the lines not paid yet) and 'paid' (day, amount, newest statement in it) for each payment.
	 */
	public static function regions() {
		$out = array();
		foreach ( self::opt( self::ACTIVITY ) as $code => $regions ) {
			foreach ( $regions as $r ) {
				$k = $r['region'];
				$w = $out[ $k ] ?? array( 'open' => array(), 'paid' => array() );
				foreach ( $r['rows'] as $row ) {
					list( $day, $what, $of, $terr, $amount, $balance ) = $row;
					if ( 'in' === $what && abs( $amount ) > 0.004 ) {
						$w['open'][ $of . '|' . $terr ] = 1;
					} elseif ( 'paid' === $what ) {
						$last        = array_key_last( $w['open'] );
						$w['paid'][] = array( $day, abs( $amount ), $last ? strtok( $last, '|' ) : '' );
					}
					if ( $balance < 0.005 ) {
						$w['open'] = array();
					}
					$w['balance'] = $balance;
				}
				$out[ $k ] = array( 'currency' => $r['currency'], 'code' => (string) $code ) + $w;
			}
		}
		return $out;
	}

	/** The US dollar statements that are still in an unpaid balance: "26Q2|US" => 1. */
	private static function held() {
		$o = array();
		foreach ( self::regions() as $r ) {
			if ( 'USD' === $r['currency'] ) {
				$o += $r['open'];
			}
		}
		return $o;
	}

	/** Every kept CCLI line that has not arrived, with 'currency', 'statement' and 'song_id'. $q: one quarter, or '' for all. */
	private static function open_lines() {
		if ( null !== self::$lines ) {
			return self::$lines;
		}
		global $wpdb;
		$t    = Songpress_Install::table( 'statement_lines' );
		$held = self::held();
		$in   = self::arrived_codes();
		$out  = array();
		$like = "src LIKE 'ccli%' AND src <> " . ( $held ? "'ccli_works'" : "'ccli'" );
		foreach ( (array) $wpdb->get_results( "SELECT src, quarter, title, code, store, amount, song_id, row_data FROM {$t} WHERE {$like} ORDER BY src, quarter, store, title" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( 'ccli' !== $r->src && ! preg_match( '/^ccli_[a-z]{3}$/', $r->src ) ) {
				continue; // CCLI's works list
			}
			$raw = (array) json_decode( (string) $r->row_data, true );
			$cur = 'ccli' === $r->src ? 'USD' : strtoupper( substr( $r->src, 5 ) );
			$c   = strtoupper( (string) ( $raw['statement'] ?? '' ) );
			if ( 'USD' === $cur ? isset( $held[ $c . '|' . Songpress_Ccli_Statement::territory( $raw['territory'] ?? '' ) ] ) : ! isset( $in[ $cur ][ $c ] ) ) {
				$out[] = array( 'currency' => $cur, 'statement' => $c, 'quarter' => (string) $r->quarter, 'song_id' => (int) $r->song_id, 'title' => (string) $r->title, 'code' => (string) $r->code, 'store' => (string) $r->store, 'amount' => (float) $r->amount );
			}
		}
		self::$lines = $out;
		return $out;
	}

	/** Statements whose dollars were typed in: currency => code => place in the list. */
	private static function arrived_codes() {
		$o = array();
		foreach ( self::opt( self::ARRIVED ) as $i => $a ) {
			foreach ( $a['codes'] as $c ) {
				$o[ $a['currency'] ][ $c ] = $i;
			}
		}
		return $o;
	}

	/**
	 * A quarter's CCLI lines that count as money, in US dollars: its dollar lines that were paid, and the lines of the other
	 * currencies whose dollars arrived. The dollars of one payment are divided over its lines by what each earned.
	 */
	public static function counted( $q ) {
		$held = self::held();
		$out  = array();
		foreach ( Songpress_Statements::lines( 'ccli', $q ) as $l ) {
			if ( ! isset( $held[ strtoupper( (string) ( $l['raw']['statement'] ?? '' ) ) . '|' . Songpress_Ccli_Statement::territory( $l['raw']['territory'] ?? '' ) ] ) ) {
				$out[] = $l;
			}
		}
		$all = self::opt( self::ARRIVED );
		$sum = array();
		foreach ( self::arrived_codes() as $cur => $codes ) {
			$src = 'ccli_' . strtolower( $cur );
			foreach ( Songpress_Statements::lines( $src, $q ) as $l ) {
				$i = $codes[ strtoupper( (string) ( $l['raw']['statement'] ?? '' ) ) ] ?? null;
				if ( null === $i ) {
					continue;
				}
				$sum[ $i ] = $sum[ $i ] ?? self::total_of( $src, $all[ $i ]['codes'] );
				if ( abs( $sum[ $i ] ) > 0 ) {
					$l['amount'] = $l['amount'] / $sum[ $i ] * (float) $all[ $i ]['usd'];
					$out[]       = $l;
				}
			}
		}
		return $out;
	}

	/** What the kept lines of these statements add up to in their own currency. */
	private static function total_of( $src, array $codes ) {
		$t = 0.0;
		foreach ( self::quarters_of( array( $src ) ) as $q ) {
			foreach ( Songpress_Statements::lines( $src, $q ) as $l ) {
				$t += in_array( strtoupper( (string) ( $l['raw']['statement'] ?? '' ) ), $codes, true ) ? $l['amount'] : 0;
			}
		}
		return $t;
	}

	private static function quarters_of( array $srcs ) {
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $srcs ), '%s' ) );
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT quarter FROM ' . Songpress_Install::table( 'statement_lines' ) . " WHERE src IN ({$in}) ORDER BY quarter", $srcs ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Every quarter with a CCLI statement whose money counts, or might have. */
	public static function quarters() {
		$s = array( 'ccli' );
		foreach ( array_keys( self::arrived_codes() ) as $c ) {
			$s[] = 'ccli_' . strtolower( $c );
		}
		return self::quarters_of( $s );
	}

	/**
	 * Save these quarters' CCLI money again from the kept lines. A quarter whose lines all wait to arrive is emptied. A
	 * quarter with nothing but other currencies is left alone unless $empty, so a total from an older catalog is only
	 * removed by the person. Returns what Songpress_Uploads::apply() does.
	 */
	public static function save( array $quarters, $empty = false ) {
		self::$lines = null;
		$lines       = array();
		$own         = self::quarters_of( array( 'ccli' ) );
		foreach ( array_unique( $quarters ) as $q ) {
			$c = self::counted( $q );
			if ( ! $c && ( $empty || in_array( $q, $own, true ) ) ) {
				self::clear( array( $q ) );
			}
			$lines = array_merge( $lines, $c );
		}
		$r = Songpress_Uploads::apply( 'ccli', $lines );
		Songpress_MoneyFollows::repoint( 'ccli', $quarters );
		update_option( self::HELD, array_keys( self::held() ), false );
		return $r;
	}

	/** Take CCLI's money out of these quarters: songs, shares and the list of songs not found. Kept statement lines stay. */
	private static function clear( array $quarters ) {
		global $wpdb;
		foreach ( $quarters as $q ) {
			foreach ( array( 'earnings', 'person_earnings' ) as $t ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Songpress_Install::table( $t ) . " WHERE src = 'ccli' AND quarter = %s", $q ) ); // phpcs:ignore WordPress.DB
			}
		}
		Songpress_Isrc::keep_unmatched( 'ccli', $quarters, array() );
	}

	/**
	 * After a load, a reconcile or a rebuild ($all): find the songs of the lines in other currencies again, since a work may
	 * have gained its CCLI number, and save the money when an Account Activity changed which dollar statements wait.
	 */
	public static function settle( $all = false ) {
		global $wpdb;
		self::$lines = null;
		$t           = Songpress_Install::table( 'statement_lines' );
		$cod         = Songpress_Money::by_code( 'ccli' );
		$tit         = Songpress_Money::lookups()[1];
		foreach ( (array) $wpdb->get_results( "SELECT id, code, title, song_id FROM {$t} WHERE src LIKE 'ccli%' AND src NOT IN ('ccli','ccli_works')" ) as $r ) { // phpcs:ignore WordPress.DB
			$id = (int) ( $cod[ Songpress_Money::code( $r->code ) ] ?? $tit[ Songpress_Money::norm_title( $r->title ) ] ?? 0 );
			if ( $id !== (int) $r->song_id ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET song_id = %d WHERE id = %d", $id, $r->id ) ); // phpcs:ignore WordPress.DB
			}
		}
		if ( $all || array_keys( self::held() ) !== self::opt( self::HELD ) ) {
			self::save( self::quarters() );
		}
		self::fetch_rates();
	}

	/* ---------- US dollars ---------- */

	/** US dollars for one unit on a statement's last day: array( rate, day, source ), or null when it is not known yet. */
	private static function rate( $cur, $statement ) {
		if ( 'USD' === $cur ) {
			return array( 1.0, '', '' );
		}
		return self::opt( self::RATES )[ $cur . ' ' . Songpress_Ccli_Statement::last_day( $statement ) ] ?? null;
	}

	/** "GBP 2026-06-30" for every rate still needed. */
	private static function missing() {
		$have = self::opt( self::RATES );
		$o    = array();
		foreach ( self::open_lines() as $l ) {
			$d = Songpress_Ccli_Statement::last_day( $l['statement'] );
			$k = $l['currency'] . ' ' . $d;
			if ( 'USD' !== $l['currency'] && '' !== $d && ! isset( $have[ $k ] ) ) {
				$o[ $k ] = 1;
			}
		}
		return array_keys( $o );
	}

	/**
	 * Ask the European Central Bank for its published reference rates, once for each statement's last day (or the last
	 * working day before it), and keep them, so an estimate never moves. Only currency names and days are sent. When it
	 * cannot be reached the person can type the rate; it is asked again at most every six hours.
	 */
	public static function fetch_rates() {
		$want = self::missing();
		if ( ! $want || time() - (int) get_option( self::TRIED, 0 ) < 6 * 3600 ) {
			return;
		}
		update_option( self::TRIED, time(), false );
		$cur = array( 'USD' => 1 );
		$day = array();
		foreach ( $want as $w ) {
			list( $c, $day[] )                     = explode( ' ', $w );
			$cur[ 'EUR' === $c ? 'USD' : $c ] = 1;
		}
		$r = wp_remote_get( 'https://data-api.ecb.europa.eu/service/data/EXR/D.' . implode( '+', array_keys( $cur ) ) . '.EUR.SP00.A?startPeriod=' . gmdate( 'Y-m-d', strtotime( min( $day ) . ' -7 days' ) ) . '&endPeriod=' . max( $day ) . '&detail=dataonly&format=csvdata', array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			self::take_rates( (string) wp_remote_retrieve_body( $r ), $want );
		}
	}

	/** The bank's answer, one row for each currency and working day: how much one euro was worth. */
	public static function take_rates( $csv, array $want ) {
		$rows = preg_split( '/\r\n|\r|\n/', trim( $csv ) );
		$h    = array_flip( str_getcsv( (string) array_shift( $rows ), ',', '"', '' ) );
		if ( ! isset( $h['CURRENCY'], $h['TIME_PERIOD'], $h['OBS_VALUE'] ) ) {
			return;
		}
		$on = array();
		foreach ( $rows as $ln ) {
			$x = str_getcsv( $ln, ',', '"', '' );
			$v = $x[ $h['OBS_VALUE'] ] ?? '';
			if ( is_numeric( $v ) && $v > 0 ) {
				$on[ $x[ $h['TIME_PERIOD'] ] ][ $x[ $h['CURRENCY'] ] ] = (float) $v;
			}
		}
		$all = self::opt( self::RATES );
		foreach ( $want as $w ) {
			list( $c, $d ) = explode( ' ', $w );
			for ( $i = 0; $i < 7; $i++ ) {
				$at  = gmdate( 'Y-m-d', strtotime( "$d -$i days" ) );
				$one = 'EUR' === $c ? 1.0 : ( $on[ $at ][ $c ] ?? 0 );
				if ( $one && isset( $on[ $at ]['USD'] ) ) {
					$all[ $w ] = array( round( $on[ $at ]['USD'] / $one, 8 ), $at, 'ECB' );
					break;
				}
			}
		}
		update_option( self::RATES, $all, false );
	}

	/** One estimate for a list of lines: array( US dollars, currency => amount, amounts with no rate yet ). */
	private static function add_up( array $lines ) {
		$o = array( 0.0, array(), 0 );
		foreach ( $lines as $l ) {
			$r                       = self::rate( $l['currency'], $l['statement'] );
			$o[0]                   += $r ? $l['amount'] * $r[0] : 0;
			$o[1][ $l['currency'] ]  = ( $o[1][ $l['currency'] ] ?? 0 ) + $l['amount'];
			$o[2]                   += $r ? 0 : 1;
		}
		return $o;
	}

	/** "0.40 GBP + 1.20 AUD" */
	public static function own( array $sums ) {
		ksort( $sums );
		$o = array();
		foreach ( $sums as $c => $a ) {
			$o[] = number_format( $a, 2 ) . ' ' . $c;
		}
		return implode( ' + ', $o );
	}

	/** Estimated, not received, for all songs together. */
	public static function total() {
		return self::add_up( self::open_lines() );
	}

	/** The lines of one song that have not arrived, with their 'usd' (null without a rate). */
	public static function of_song( $id ) {
		$o = array();
		foreach ( self::open_lines() as $l ) {
			if ( (int) $id === $l['song_id'] ) {
				$r   = self::rate( $l['currency'], $l['statement'] );
				$o[] = $l + array( 'usd' => $r ? $l['amount'] * $r[0] : null );
			}
		}
		return $o;
	}

	/** Estimates for songs on the Works list, added up as Songpress_Money::work_income() does: an original has its versions' too. */
	public static function of_works( array $ids ) {
		$lines = array_filter( self::open_lines(), function ( $l ) { return $l['song_id'] > 0; } );
		$ids   = array_filter( array_map( 'intval', $ids ) );
		if ( ! $lines || ! $ids ) {
			return array();
		}
		global $wpdb;
		$fam = array();
		$org = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, family_id, version_no FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE id IN (' . implode( ',', array_unique( array_merge( $ids, array_column( $lines, 'song_id' ) ) ) ) . ')' ) as $s ) { // phpcs:ignore WordPress.DB
			$fam[ (int) $s->id ] = (int) $s->family_id;
			$org[ (int) $s->id ] = 0 === (int) $s->version_no && (int) $s->family_id;
		}
		$out = array();
		foreach ( $ids as $id ) {
			$mine = array_filter( $lines, function ( $l ) use ( $id, $fam, $org ) {
				return $l['song_id'] === $id || ( ! empty( $org[ $id ] ) && ( $fam[ $l['song_id'] ] ?? -1 ) === $fam[ $id ] );
			} );
			if ( $mine ) {
				$out[ $id ] = self::add_up( $mine );
			}
		}
		return $out;
	}

	/** The mark beside a song's income, or ''. $e: one value of of_works(). */
	public static function tag( $e ) {
		if ( ! $e ) {
			return '';
		}
		/* translators: %s: amounts in their own currency */
		$say = sprintf( __( 'Estimated, not received yet: %s from CCLI. Nobody is paid from it until it arrives.', 'songpress' ), self::own( $e[1] ) );
		return '<small class="songpress-est" title="' . esc_attr( $say ) . '">+' . esc_html( abs( $e[0] ) > 0 ? Songpress_Money::money( $e[0] ) : self::own( $e[1] ) ) . ' ' . esc_html__( 'est.', 'songpress' ) . '</small>';
	}

	/* ---------- on the pages ---------- */

	/** In a work's Money panel. */
	public static function song_html( $id ) {
		$ls = self::of_song( $id );
		if ( ! $ls ) {
			return '';
		}
		$o = '<h4>' . esc_html__( 'Not received yet (estimated)', 'songpress' ) . '</h4><p class="spe-help">' . esc_html__( 'CCLI has listed this money but not paid it. It is not in the totals above, and nobody is paid from it until it arrives.', 'songpress' ) . '</p><table class="spe-moneyt"><tbody>';
		foreach ( $ls as $l ) {
			$o .= '<tr><td>' . esc_html( $l['quarter'] ) . '</td><td>' . esc_html( $l['store'] ) . '</td><td class="r">' . esc_html( number_format( $l['amount'], 2 ) . ' ' . $l['currency'] ) . '</td><td class="r">' . esc_html( null === $l['usd'] ? __( 'no rate yet', 'songpress' ) : Songpress_Money::money( $l['usd'] ) ) . '</td></tr>';
		}
		$t = self::add_up( $ls );
		return $o . '<tr class="t"><td>' . esc_html__( 'All', 'songpress' ) . '</td><td></td><td class="r">' . esc_html( self::own( $t[1] ) ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $t[0] ) ) . '</td></tr></tbody></table>';
	}

	/** The card on the Money page. */
	public static function card() {
		self::fetch_rates();
		$t = self::total();
		return $t[1] ? '<li title="' . esc_attr( self::own( $t[1] ) ) . '"><a href="' . esc_url( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) . '#sp-ccli-unpaid' ) . '">' . esc_html__( 'CCLI, not received yet (est.)', 'songpress' ) . '</a><strong>' . esc_html( Songpress_Money::money( $t[0] ) ) . '</strong></li>' : '';
	}

	/** Statement codes from the first to the last, oldest first. */
	private static function codes( array $lines ) {
		$c = array_values( array_unique( array_column( $lines, 'statement' ) ) );
		usort( $c, function ( $x, $y ) { return strcmp( Songpress_Ccli_Statement::last_day( $x ), Songpress_Ccli_Statement::last_day( $y ) ); } );
		return $c;
	}

	/** The newest payment CCLI shows for a currency that covers statements still waiting here, and the region's name. */
	private static function payment( $cur, array $codes ) {
		$o = array( 'region' => '', 'balance' => null, 'code' => '', 'paid' => null );
		foreach ( self::regions() as $name => $r ) {
			if ( $r['currency'] !== $cur ) {
				continue;
			}
			$o = array( 'region' => trim( $o['region'] . ', ' . $name, ', ' ), 'balance' => (float) $o['balance'] + $r['balance'], 'code' => $r['code'], 'paid' => $o['paid'] );
			foreach ( $r['paid'] as $p ) {
				if ( '' !== $p[2] && $codes && Songpress_Ccli_Statement::last_day( $p[2] ) >= Songpress_Ccli_Statement::last_day( $codes[0] ) ) {
					$o['paid'] = $o['paid'] ?? $p; // the oldest one first: each payment is typed by itself
				}
			}
		}
		return $o;
	}

	/** Which of the waiting statements the next typed dollars are for: up to the payment CCLI shows, or all of them. */
	private static function next_codes( $cur ) {
		$codes = self::codes( array_filter( self::open_lines(), function ( $l ) use ( $cur ) { return $l['currency'] === $cur; } ) );
		$p     = self::payment( $cur, $codes );
		return $p['paid'] ? array_values( array_filter( $codes, function ( $c ) use ( $p ) { return Songpress_Ccli_Statement::last_day( $c ) <= Songpress_Ccli_Statement::last_day( $p['paid'][2] ); } ) ) : $codes;
	}

	private static function button( $action, array $hidden, $label, $inner = '' ) {
		$o = Songpress_Money::form_open( 'songpress_ccli_' . $action );
		foreach ( $hidden as $k => $v ) {
			$o .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $o . $inner . ' <button class="spe-btn" type="submit">' . esc_html( $label ) . '</button></form>';
	}

	/** Reconcile: every region's money that has not arrived, what came in, and what is left of an older catalog. */
	public static function html() {
		self::fetch_rates();
		$by = array();
		foreach ( self::open_lines() as $l ) {
			$by[ $l['currency'] ][] = $l;
		}
		$got = self::opt( self::ARRIVED );
		$o   = '';
		if ( $by || $got ) {
			$t  = self::total();
			$o .= '<h3 id="sp-ccli-unpaid">' . esc_html__( 'CCLI money not received yet', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'CCLI lists these songs but had not paid these regions on the statements you loaded. The US dollars are estimates. They show on the songs, marked "est.", and are in no total, in nobody\'s share and in nothing anyone is owed. When a region\'s money reaches you, type the dollars you received: they replace the estimate, and only then are shares made.', 'songpress' ) . ' <b>' . esc_html( sprintf( /* translators: %s: money */ __( 'Estimated in all: %s', 'songpress' ), Songpress_Money::money( $t[0] ) ) ) . '</b></p>';
		}
		if ( $by ) {
			ksort( $by );
			$o .= '<div class="spm-scroll"><table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Region', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Listed', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Estimated', 'songpress' ) . '</th><th>' . esc_html__( 'Statements', 'songpress' ) . '</th><th>' . esc_html__( 'What CCLI shows', 'songpress' ) . '</th><th>' . esc_html__( 'Dollars received', 'songpress' ) . '</th></tr></thead><tbody>';
			$detail = array();
			$typed  = array();
			foreach ( $by as $cur => $ls ) {
				$s     = self::add_up( $ls );
				$codes = self::codes( $ls );
				$p     = self::payment( $cur, $codes );
				$next  = self::next_codes( $cur );
				if ( $p['paid'] ) {
					/* translators: 1: money with its currency, 2: day, 3: statement */
					$say = sprintf( __( 'paid %1$s on %2$s, up to statement %3$s', 'songpress' ), number_format( $p['paid'][1], 2 ) . ' ' . $cur, $p['paid'][0], $p['paid'][2] );
				} elseif ( null !== $p['balance'] ) {
					/* translators: 1: money with its currency, 2: statement */
					$say = sprintf( __( 'not paid: balance of %1$s on %2$s', 'songpress' ), number_format( $p['balance'], 2 ) . ' ' . $cur, $p['code'] );
				} else {
					$say = __( 'no Account Activity loaded yet', 'songpress' );
				}
				$in = 'USD' === $cur ? esc_html__( 'counted by itself once CCLI shows the payment', 'songpress' ) : self::button( 'arrived', array( 'currency' => $cur, 'upto' => end( $next ) ), __( 'It arrived', 'songpress' ), '$ <input name="usd" inputmode="decimal" size="7" required aria-label="' . esc_attr( sprintf( /* translators: %s: currency */ __( 'US dollars received for %s', 'songpress' ), $cur ) ) . '">' . ( count( $next ) < count( $codes ) ? ' <small>' . esc_html( sprintf( /* translators: %s: statement */ __( 'for statements up to %s', 'songpress' ), end( $next ) ) ) . '</small>' : '' ) );
				$o .= '<tr><td>' . esc_html( '' !== $p['region'] ? $p['region'] : $cur ) . '</td><td class="r">' . esc_html( self::own( $s[1] ) ) . '</td><td class="r">' . esc_html( $s[2] === count( $ls ) ? __( 'no rate yet', 'songpress' ) : Songpress_Money::money( $s[0] ) ) . '</td><td>' . esc_html( $codes[0] . ( count( $codes ) > 1 ? ' ' . __( 'to', 'songpress' ) . ' ' . end( $codes ) : '' ) ) . '</td><td>' . esc_html( $say ) . '</td><td>' . $in . '</td></tr>';
				foreach ( $codes as $c ) {
					$r = self::rate( $cur, $c );
					$m = array_filter( $ls, function ( $l ) use ( $c ) { return $l['statement'] === $c; } );
					if ( 'USD' !== $cur && ( ! $r || 'typed' === $r[2] ) ) {
						$typed[ $cur ] = 1;
					}
					$detail[] = array( reset( $m )['quarter'], $c, implode( ', ', array_unique( array_column( $m, 'store' ) ) ), number_format( array_sum( array_column( $m, 'amount' ) ), 2 ) . ' ' . $cur, $r ? Songpress_Money::money( self::add_up( $m )[0] ) : __( 'no rate yet', 'songpress' ), ! $r || '' === $r[2] ? '' : ( $r[0] + 0 ) . ( 'ECB' === $r[2] ? ', ' . $r[1] : ', ' . __( 'typed by you', 'songpress' ) ) );
				}
			}
			$o .= '</tbody></table></div><p class="spe-help">' . esc_html__( 'Each estimate uses the European Central Bank\'s published rate on the last day its statement covers, and is kept, so it doesn\'t move.', 'songpress' ) . '</p>';
			if ( $typed ) {
				$o .= '<p class="spe-help">' . esc_html__( 'Where the published rate could not be read, type one: it is used for that currency\'s statements that have none. SongPress never guesses a rate.', 'songpress' ) . '</p>';
				foreach ( array_keys( $typed ) as $cur ) {
					/* translators: %s: currency */
					$o .= self::button( 'rate', array( 'currency' => $cur ), __( 'Use this rate', 'songpress' ), '<label>' . esc_html( sprintf( __( 'US dollars for 1 %s', 'songpress' ), $cur ) ) . ' <input name="rate" inputmode="decimal" size="9" required></label>' );
				}
			}
			$songs = array_map( function ( $l ) {
				$r = self::rate( $l['currency'], $l['statement'] );
				return array( $l['quarter'], $l['title'] . ( $l['song_id'] ? '' : ' (' . __( 'not in SongPress', 'songpress' ) . ')' ), $l['code'], $l['store'], number_format( $l['amount'], 2 ) . ' ' . $l['currency'], $r ? Songpress_Money::money( $l['amount'] * $r[0] ) : __( 'no rate yet', 'songpress' ) );
			}, self::open_lines() );
			$o .= Songpress_Reconcile::lists( array(
				array( __( 'By statement', 'songpress' ), $detail, array( __( 'Quarter', 'songpress' ), __( 'Statement', 'songpress' ), __( 'Programme', 'songpress' ), __( 'Listed', 'songpress' ), __( 'Estimated', 'songpress' ), __( 'Rate', 'songpress' ) ) ),
				array( __( 'By song', 'songpress' ), $songs, array( __( 'Quarter', 'songpress' ), __( 'Title in the statement', 'songpress' ), __( 'CCLI number', 'songpress' ), __( 'Programme', 'songpress' ), __( 'Listed', 'songpress' ), __( 'Estimated', 'songpress' ) ) ),
			) );
		}
		foreach ( $got as $i => $a ) {
			/* translators: 1: US dollars, 2: currency, 3: first statement, 4: last statement, 5: day */
			$o .= self::button( 'undo', array( 'i' => $i, 'at' => $a['at'] ), __( 'Undo', 'songpress' ), esc_html( sprintf( __( 'Received: %1$s for the %2$s statements %3$s to %4$s, typed on %5$s.', 'songpress' ), Songpress_Money::money( $a['usd'] ), $a['currency'], $a['codes'][0], end( $a['codes'] ), substr( $a['at'], 0, 10 ) ) ) );
		}
		return $o . self::old_html();
	}

	/* ---------- money an older catalog left ---------- */

	/** CCLI money in quarters with no CCLI statement behind it: quarter => array( on songs, in people's shares ). Empty when no CCLI statement is loaded. */
	public static function old() {
		global $wpdb;
		$from = array();
		foreach ( self::quarters() as $q ) {
			if ( self::counted( $q ) ) {
				$from[ $q ] = 1;
			}
		}
		$o = array();
		foreach ( $from ? array( 'earnings', 'person_earnings' ) : array() as $i => $t ) {
			foreach ( (array) $wpdb->get_results( 'SELECT quarter, SUM(amount) AS a FROM ' . Songpress_Install::table( $t ) . " WHERE src = 'ccli' GROUP BY quarter ORDER BY quarter" ) as $r ) { // phpcs:ignore WordPress.DB
				if ( ! isset( $from[ (string) $r->quarter ] ) ) {
					$o[ (string) $r->quarter ]       = $o[ (string) $r->quarter ] ?? array( 0.0, 0.0 );
					$o[ (string) $r->quarter ][ $i ] = (float) $r->a;
				}
			}
		}
		ksort( $o );
		return $o;
	}

	private static function old_html() {
		if ( ! self::quarters() ) {
			return '';
		}
		$old = self::old();
		if ( ! $old ) {
			return '<p class="spe-help" id="sp-ccli-old">' . esc_html__( 'No older CCLI money is left: every CCLI dollar in SongPress comes from a statement you loaded.', 'songpress' ) . '</p>';
		}
		$o = '<h3 id="sp-ccli-old">' . esc_html__( 'Older CCLI money with no statement behind it', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'These quarters hold CCLI money from before, and no CCLI statement you loaded pays them. Removing it takes a backup first and touches only CCLI money in these quarters.', 'songpress' ) . '</p><table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Quarter', 'songpress' ) . '</th><th class="r">' . esc_html__( 'On songs', 'songpress' ) . '</th><th class="r">' . esc_html__( 'In people\'s shares', 'songpress' ) . '</th><th>' . esc_html__( 'Replaced by', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $old as $q => $a ) {
			$o .= '<tr><td>' . esc_html( $q ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $a[0] ) ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $a[1] ) ) . '</td><td>' . esc_html__( 'nothing: no statement for it', 'songpress' ) . '</td></tr>';
		}
		return $o . '</tbody></table>' . self::button( 'old', array( 'quarters' => implode( ' ', array_keys( $old ) ) ), __( 'Remove this older CCLI money', 'songpress' ) );
	}

	/* ---------- buttons ---------- */

	private static function guard( $a ) {
		check_admin_referer( 'songpress_ccli_' . $a );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	private static function posted( $k ) {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard()
	}

	private static function back( $msg, $ok = true ) {
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'reconcile', $ok ? 'm_ok' : 'm_err' => rawurlencode( $msg ) ), Songpress_Editor::list_url() ) . '#sp-ccli-unpaid' );
		exit;
	}

	/** A typed amount: "1,234.50", "$31.20". 0 when it is not one. */
	private static function number( $v ) {
		$v = str_replace( array( '$', ',', ' ' ), '', $v );
		return is_numeric( $v ) && $v > 0 ? (float) $v : 0.0;
	}

	/** The dollars of a region reached the person. Returns '' or why not. */
	public static function arrived( $cur, $upto, $usd ) {
		$last  = Songpress_Ccli_Statement::last_day( $upto );
		$lines = array_filter( self::open_lines(), function ( $l ) use ( $cur, $last ) { return 'USD' !== $cur && $l['currency'] === $cur && Songpress_Ccli_Statement::last_day( $l['statement'] ) <= $last; } );
		if ( $usd <= 0 || ! $lines ) {
			return __( 'Type the US dollars you received, like 31.20.', 'songpress' );
		}
		$all   = self::opt( self::ARRIVED );
		$all[] = array( 'currency' => $cur, 'codes' => self::codes( $lines ), 'usd' => $usd, 'at' => gmdate( 'Y-m-d H:i:s' ) );
		update_option( self::ARRIVED, $all, false );
		self::save( array_column( $lines, 'quarter' ) );
		return '';
	}

	/** Take a typed payment back: its lines are estimates again. */
	public static function undo( $i ) {
		$all = self::opt( self::ARRIVED );
		if ( ! isset( $all[ $i ] ) ) {
			return;
		}
		$qs = self::quarters_of( array( 'ccli_' . strtolower( $all[ $i ]['currency'] ) ) );
		unset( $all[ $i ] );
		update_option( self::ARRIVED, $all, false );
		self::save( $qs, true );
	}

	/** A typed rate, for this currency's statements that have no published one. */
	public static function type_rate( $cur, $rate ) {
		$all = self::opt( self::RATES );
		foreach ( self::open_lines() as $l ) {
			$k = $cur . ' ' . Songpress_Ccli_Statement::last_day( $l['statement'] );
			if ( $l['currency'] === $cur && $rate > 0 && ( ! isset( $all[ $k ] ) || 'typed' === $all[ $k ][2] ) ) {
				$all[ $k ] = array( $rate, gmdate( 'Y-m-d' ), 'typed' );
			}
		}
		update_option( self::RATES, $all, false );
	}

	public static function handle_arrived() {
		self::guard( 'arrived' );
		Songpress_Backup::snapshot( 'before CCLI money arrived' );
		$why = self::arrived( strtoupper( self::posted( 'currency' ) ), self::posted( 'upto' ), self::number( self::posted( 'usd' ) ) );
		self::back( '' === $why ? __( 'Saved. The dollars you received are on the songs now, and shares are made from them.', 'songpress' ) : $why, '' === $why );
	}

	public static function handle_undo() {
		self::guard( 'undo' );
		$i = (int) self::posted( 'i' );
		if ( ( self::opt( self::ARRIVED )[ $i ]['at'] ?? '' ) === self::posted( 'at' ) ) { // the list may have changed since the page was opened
			Songpress_Backup::snapshot( 'before undoing CCLI money that arrived' );
			self::undo( $i );
		}
		self::back( __( 'Undone. That money is an estimate again.', 'songpress' ) );
	}

	public static function handle_rate() {
		self::guard( 'rate' );
		$r = self::number( self::posted( 'rate' ) );
		self::type_rate( strtoupper( self::posted( 'currency' ) ), $r );
		self::back( $r ? __( 'Saved the rate.', 'songpress' ) : __( 'Type a rate like 1.27.', 'songpress' ), (bool) $r );
	}

	/** Remove what an older catalog left: only the quarters that were on the page and still have no statement. */
	public static function handle_old() {
		self::guard( 'old' );
		$qs = array_values( array_intersect( array_keys( self::old() ), explode( ' ', self::posted( 'quarters' ) ) ) );
		if ( $qs && '' === Songpress_Backup::snapshot( 'before removing older CCLI money' ) ) {
			self::back( __( 'The backup could not be taken, so nothing was removed.', 'songpress' ), false );
		}
		self::clear( $qs );
		/* translators: %s: quarters */
		self::back( sprintf( __( 'Removed the older CCLI money in %s.', 'songpress' ), implode( ', ', $qs ) ) );
	}
}
