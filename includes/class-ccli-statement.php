<?php
/**
 * CCLI's payout packages. A package is a folder of PDFs: one Owner Statement for each programme (Church Copyright
 * License, streaming, SongSelect), territory and currency, plus an Earnings Summary, an Account Activity and a
 * manifest that repeat the totals. Only Owner Statements list songs. This reads one Owner Statement's text (from the
 * page, see assets/statement-pdf.js, or from pdftotext) into statement lines and checks them against the total the
 * statement prints. CCLI also gives each Owner Statement as a ".normalized.csv"; that is read too, and counts as the same
 * statement as its PDF. Pure: no database.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Ccli_Statement {

	const NUM = '-?[\d,]+(?:\.\d+)?';

	/** Whether this text is an Owner Statement. */
	public static function is( $text ) {
		return (bool) preg_match( '/(?:Royalty|Income) Statement - \w+/i', (string) $text ) && (bool) preg_match( '/Credit Value|Song ID/i', (string) $text );
	}

	/** Whether the file name is an Owner Statement's: "Owner Statement P000000.25Q4.CCL.US.USD.English.pdf". */
	public static function named( $name ) {
		return (bool) preg_match( '/^owner[ _-]statement\b.*\.pdf$/i', basename( str_replace( '\\', '/', (string) $name ) ) );
	}

	/**
	 * The other files in a payout package, which repeat totals or list the files: their name, or '' for anything else.
	 * An Account Activity shows part of the owner's bank details, so none of these is read, sent on or kept.
	 */
	public static function not_needed( $path, $text = '' ) {
		$b = strtolower( basename( str_replace( '\\', '/', (string) $path ) ) );
		if ( preg_match( '/^earnings[ _-]summary\b/', $b ) ) {
			return 'Earnings Summary';
		}
		if ( preg_match( '/^account[ _-]activity\b/', $b ) ) {
			return 'Account Activity';
		}
		if ( preg_match( '/(?:^|[^a-z])manifest(?:[^a-z].*)?\.txt$/', $b ) ) { // "Payout Package 1 for P000000.1023_Manifest.txt"
			return 'Manifest';
		}
		if ( '.pdf' === substr( $b, -4 ) && ! self::is( $text ) && preg_match( '/^.*\b(Earnings Summary|Account Activity)\b/mi', substr( (string) $text, 0, 600 ), $m ) ) {
			return ucwords( strtolower( $m[1] ) );
		}
		return '';
	}

	/**
	 * The quarter a statement code stands for. "25Q4" is the calendar quarter. The older six-month codes are the month and
	 * year they begin: 423 (April to September 2023) is kept as 2023-Q1 and 1023 (October 2023 to March 2024) as 2023-Q3,
	 * the quarters the old catalog used for them, so a statement replaces that money instead of adding to it.
	 */
	public static function quarter( $code ) {
		if ( preg_match( '/^(\d\d)Q([1-4])$/i', trim( (string) $code ), $m ) ) {
			return '20' . $m[1] . '-Q' . $m[2];
		}
		if ( preg_match( '/^(4|10)(\d\d)$/', trim( (string) $code ), $m ) ) {
			return '20' . $m[2] . '-Q' . ( '4' === $m[1] ? 1 : 3 );
		}
		return '';
	}

	/**
	 * One Owner Statement. Returns array( 'lines', 'currency', 'total', 'quarter', 'label' ), or why it cannot be used.
	 * The columns between the song and its credits differ by programme, so a song's numbers are read from the right:
	 * total credits, total earnings, share, earnings.
	 */
	public static function read( $text, $chosen = '' ) {
		$text = str_replace( array( "\r\n", "\r", "\f" ), "\n", (string) $text );
		if ( ! preg_match( '/(?:Royalty|Income) Statement - (\w+?)(?:\.\d+)?\s*$/mi', $text, $m ) && ! preg_match( '/(?:Royalty|Income) Statement - (\w+)/i', $text, $m ) ) {
			return __( 'this is not a CCLI Owner Statement', 'songpress' );
		}
		$code    = $m[1];
		$quarter = self::quarter( $code );
		if ( '' === $quarter && preg_match( '/\bto\s+(\d{1,2}-[A-Za-z]{3}-\d{4})/', $text, $m ) ) {
			$quarter = Songpress_Uploads::quarter_of( $m[1] );
		}
		$quarter   = '' !== $quarter ? $quarter : (string) $chosen;
		$programme = '';
		foreach ( explode( "\n", $text ) as $ln ) { // the first line names the programme
			if ( '' !== trim( $ln ) ) {
				$programme = trim( preg_split( '/\s{2,}/', trim( $ln ) )[0] );
				break;
			}
		}
		$territory = preg_match( '/^.*?\bTerritory\s+(\S.*?)\s*$/m', $text, $m ) ? trim( $m[1] ) : '';
		$currency  = '';
		$total     = null;
		if ( preg_match_all( '/ - P\d+[ \t]+(' . self::NUM . ')[ \t]+([A-Z]{3})[ \t]*$/m', $text, $all, PREG_SET_ORDER ) ) { // "Owner LLC - P000000 5.40 USD": the statement's own total
			$last     = end( $all );
			$total    = Songpress_Uploads::amount( $last[1] );
			$currency = $last[2];
		}
		if ( null === $total ) {
			return __( 'the statement\'s own total was not found, so nothing could be checked: not loaded', 'songpress' );
		}
		if ( '' === $quarter ) {
			return __( 'the quarter this statement covers was not found: not loaded', 'songpress' );
		}
		$lines = array();
		$song  = null;
		$table = false;
		$uses  = false;
		$n     = self::NUM;
		foreach ( explode( "\n", $text ) as $ln ) {
			if ( preg_match( '/Song ID\s+Song\b\s*(.*?)\s*Total Credits/i', $ln, $m ) ) { // the heading above each catalog's songs
				$table = true;
				$uses  = '' !== $m[1];
				$song  = null;
				continue;
			}
			if ( ! $table ) {
				continue;
			}
			if ( preg_match( '/^(.*?)(?<!\S)(' . $n . ')\s+(' . $n . ')\s+([\d.]+)\s*%\s+(' . $n . ')\s*$/', $ln, $m ) ) {
				$credits = (int) Songpress_Uploads::amount( $m[2] );
				if ( preg_match( '/^\s*(\d{4,9})\s+(\S.*)$/', $m[1], $s ) ) {
					$song = array( $s[1], self::title( $s[2], $credits, $uses ) );
				}
				$lines[] = array(
					'title' => $song ? $song[1] : '', 'isrc' => '', 'amount' => Songpress_Uploads::amount( $m[5] ), 'quarter' => $quarter, 'month' => '',
					'store' => trim( $programme . ' ' . $territory ), 'units' => $credits, 'iswc' => '', 'code' => $song ? $song[0] : '', 'currency' => $currency,
					'raw'   => array( 'song_id' => $song ? $song[0] : '', 'song' => $song ? $song[1] : '', 'total_credits' => $m[2], 'total_earnings' => $m[3], 'share' => $m[4], 'earnings' => $m[5], 'currency' => $currency, 'programme' => $programme, 'territory' => $territory, 'statement' => $code ),
				);
				$song = null;
			} elseif ( preg_match( '/^\s*(\d{4,9})\s+(\S.*?)\s*$/', $ln, $m ) ) { // the song on a line of its own, its numbers further down
				$song = array( $m[1], $m[2] );
			}
		}
		$sum  = round( array_sum( array_column( $lines, 'amount' ) ), 2 );
		$diff = abs( $sum - $total );
		if ( $diff > 0.005 * ( count( $lines ) + 1 ) + 0.0001 ) { // each line is rounded to the cent, so that much may differ
			/* translators: 1: what the lines add up to, 2: currency, 3: the total on the statement */
			return sprintf( __( 'the song lines add up to %1$s %2$s but the statement\'s total is %3$s %2$s: not loaded', 'songpress' ), number_format( $sum, 2 ), $currency, number_format( $total, 2 ) );
		}
		return array( 'lines' => $lines, 'currency' => $currency, 'total' => $total, 'quarter' => $quarter, 'label' => trim( $programme . ' ' . $territory ) );
	}

	/** The song's title from what stands between its number and its credits: the counts by kind of use come after it. */
	private static function title( $s, $credits, $uses ) {
		$cells = preg_split( '/\s{2,}/', trim( $s ) );
		$t     = array_shift( $cells );
		$left  = $credits;
		foreach ( $cells as $c ) {
			foreach ( preg_split( '/\s+/', $c ) as $v ) {
				$left -= (int) Songpress_Uploads::amount( $v );
			}
		}
		// Counts set so close to the title that they look like part of it: take them off until they add up to the credits.
		while ( $uses && 0 !== $left && preg_match( '/^(.*\S)\s+(-?[\d,]+)$/', $t, $m ) ) {
			$t     = $m[1];
			$left -= (int) Songpress_Uploads::amount( $m[2] );
		}
		return $t;
	}

	/* ---------- the CSV copy of an Owner Statement ---------- */

	/** CCLI's short names, as its file names and its Account Activity write them, and as the PDF prints them. */
	const PROGRAMMES  = array( 'CCL' => 'Church Copyright License', 'CSL' => 'Church Streaming License', 'SONGSELECT' => 'SongSelect' );
	const TERRITORIES = array( 'US' => 'United States', 'CA' => 'Canada', 'UK-IE' => 'UK-Ireland', 'AU' => 'Australia', 'NZ' => 'New Zealand', 'ZA' => 'South Africa', 'SG' => 'Singapore', 'DE-CH' => 'Germany-Switzerland', 'KR' => 'South Korea' );

	/**
	 * What an Owner Statement's file name says: array( statement code, programme, territory, currency ) in CCLI's short
	 * names, or array(). A cleaned name ("CCL_.US_.USD_") reads the same.
	 */
	public static function in_name( $name ) {
		return preg_match( '/(?:^|[^A-Za-z0-9])(\d\dQ[1-4]|(?:4|10)\d\d)_?\.(CCL|CSL|SongSelect)_?\.([A-Z]{2}(?:-[A-Z]{2})*)_?\.([A-Z]{3})(?![A-Za-z0-9])/i', (string) $name, $m ) ? array( strtoupper( $m[1] ), strtoupper( $m[2] ), strtoupper( $m[3] ), strtoupper( $m[4] ) ) : array();
	}

	/** A territory in CCLI's short form, from its short or printed name. */
	public static function territory( $t ) {
		$k = array_search( strtolower( trim( (string) $t ) ), array_map( 'strtolower', self::TERRITORIES ), true );
		return false !== $k ? $k : strtoupper( trim( (string) $t ) );
	}

	/** Which statement these lines are and what each song earned on it: the same for a statement's PDF and its CSV. */
	public static function mark( array $lines, $name ) {
		$r = (array) ( $lines[0]['raw'] ?? array() );
		$f = self::in_name( $name );
		$p = array_search( strtolower( (string) ( $r['programme'] ?? '' ) ), array_map( 'strtolower', self::PROGRAMMES ), true );
		$o = array();
		foreach ( $lines as $l ) {
			$c       = Songpress_Money::code( $l['code'] ?? '' );
			$o[ $c ] = ( $o[ $c ] ?? 0 ) + (int) round( 100 * (float) $l['amount'] );
		}
		$o = array_filter( $o );
		ksort( $o );
		return md5( wp_json_encode( array( strtoupper( (string) ( $r['statement'] ?? '' ) ), $f ? $f[1] : ( $p ? $p : (string) ( $r['programme'] ?? '' ) ), $f ? $f[2] : self::territory( $r['territory'] ?? '' ), strtoupper( (string) ( $r['currency'] ?? '' ) ), $o ) ) );
	}

	/** Whether this text is CCLI's CSV: no headings; a row "A" with the statement, then "C" for each catalog and "S" for each song. */
	public static function is_csv( $text ) {
		$first = explode( "\n", ltrim( preg_replace( '/^\xEF\xBB\xBF/', '', substr( (string) $text, 0, 4000 ) ) ), 2 );
		$a     = str_getcsv( rtrim( $first[0] ), ',', '"', '' );
		return 'A' === $a[0] && isset( $a[7] ) && (bool) preg_match( '/^(\d\dQ[1-4]|(4|10)\d\d)\.\d+$/i', $a[5] ) && (bool) preg_match( '/^"?[CS]"?,/', $first[1] ?? '' );
	}

	/** The CSV's first row holds the owner's home address: the same text without it, so the copy that is kept never has it. */
	public static function without_address( $text ) {
		if ( ! self::is_csv( $text ) ) {
			return (string) $text;
		}
		$parts = explode( "\n", ltrim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text ) ), 2 );
		$a     = str_getcsv( rtrim( $parts[0] ), ',', '"', '' );
		foreach ( $a as $i => $v ) {
			$a[ $i ] = in_array( $i, array( 0, 1, 2, 5, 7 ), true ) ? $v : ''; // the row's letter and number, the owner code, the statement and the payout date
		}
		return implode( ',', $a ) . "\n" . $parts[1];
	}

	/**
	 * One Owner Statement's CSV: what read() returns, or why it cannot be used. The programme, territory and currency are
	 * only in the file name. There is no total to check against, so each line must be its credits times CCLI's credit value.
	 */
	public static function read_csv( $text, $name ) {
		$at = self::in_name( $name );
		if ( ! $at ) {
			return __( 'this is CCLI\'s CSV, but its programme, territory and currency are only in the file name CCLI gave it. Load it under that name, or load its PDF: not loaded', 'songpress' );
		}
		$programme = self::PROGRAMMES[ $at[1] ];
		$territory = self::TERRITORIES[ $at[2] ] ?? $at[2];
		$currency  = $at[3];
		$code      = '';
		$value     = null;
		$lines     = array();
		$big       = 'SONGSELECT' === $at[1] ? 1 : 10000; // the two licenses write money and credit values without a decimal point
		$n         = 0;
		foreach ( preg_split( '/\r\n|\r|\n/', preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text ) ) as $ln ) {
			++$n;
			$r = str_getcsv( $ln, ',', '"', '' );
			if ( 'A' === $r[0] ) {
				$code = (string) preg_replace( '/\.\d+$/', '', $r[5] ?? '' );
			} elseif ( 'C' === $r[0] ) {
				$value = isset( $r[7] ) && is_numeric( $r[7] ) ? (float) $r[7] / $big : null;
			} elseif ( 'S' === $r[0] ) {
				$e = count( $r ) - 4; // total credits, total earnings, share and earnings are the last four, as on the PDF
				if ( null === $value || $e < 7 || count( array_filter( array_slice( $r, $e ), 'is_numeric' ) ) !== 4 ) {
					/* translators: %d: line number */
					return sprintf( __( 'line %d of this CCLI file is not laid out as expected: not loaded', 'songpress' ), $n );
				}
				$pays = (float) $r[ $e ] * $value * (float) $r[ $e + 2 ] / ( 1 === $big ? 100 : 1000000 );
				$got  = (float) $r[ $e + 3 ] / ( 1 === $big ? 1 : 100 );
				if ( abs( $got - $pays ) > ( in_array( $currency, array( 'KRW', 'JPY' ), true ) ? 1 : 0.0101 ) ) {
					/* translators: 1: song title, 2: money with its currency, 3: money with its currency */
					return sprintf( __( '"%1$s" earned %2$s here, but its credits come to %3$s: not loaded', 'songpress' ), $r[5], number_format( $got, 2 ) . ' ' . $currency, number_format( $pays, 2 ) . ' ' . $currency );
				}
				$lines[] = array(
					'title' => trim( $r[5] ), 'isrc' => '', 'amount' => $got, 'quarter' => '', 'month' => '', 'store' => $programme . ' ' . $territory, 'units' => (int) $r[ $e ], 'iswc' => '', 'code' => trim( $r[4] ), 'currency' => $currency,
					'raw'   => array( 'song_id' => $r[4], 'song' => $r[5], 'writers' => $r[6], 'catalog' => $r[3], 'uses' => implode( ' ', array_slice( $r, 7, $e - 7 ) ), 'total_credits' => $r[ $e ], 'total_earnings' => $r[ $e + 1 ], 'share' => $r[ $e + 2 ], 'earnings' => number_format( $got, 2, '.', '' ), 'currency' => $currency, 'programme' => $programme, 'territory' => $territory, 'statement' => $code ),
				);
			}
		}
		$quarter = self::quarter( $code );
		if ( '' === $quarter || $code !== $at[0] ) {
			return __( 'the quarter in this file and in its name are not the same: not loaded', 'songpress' );
		}
		foreach ( $lines as $i => $l ) {
			$lines[ $i ]['quarter'] = $quarter;
		}
		return array( 'lines' => $lines, 'currency' => $currency, 'total' => round( array_sum( array_column( $lines, 'amount' ) ), 2 ), 'quarter' => $quarter, 'label' => $programme . ' ' . $territory );
	}

	/** The last day a statement code covers: 26Q2 is 2026-06-30, 423 is 2023-09-30 and 1023 is 2024-03-31. '' when it is none. */
	public static function last_day( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( preg_match( '/^(\d\d)Q([1-4])$/', $code, $m ) ) {
			return '20' . $m[1] . array( 1 => '-03-31', '-06-30', '-09-30', '-12-31' )[ (int) $m[2] ];
		}
		return preg_match( '/^(4|10)(\d\d)$/', $code, $m ) ? ( '4' === $m[1] ? '20' . $m[2] . '-09-30' : sprintf( '20%02d-03-31', (int) $m[2] + 1 ) ) : '';
	}

	/* ---------- Account Activity: what CCLI has paid, region by region ---------- */

	const ROW = '/^\s*(\d{1,2}-[A-Za-z]{3}-\d{4})\s+(\S.*?)\s+(\(?-?[\d,]+(?:\.\d+)?\)?)\s+(\(?-?[\d,]+(?:\.\d+)?\)?)\s*$/';

	/**
	 * The Account Activity's regions: array( 'code', 'regions' => array( name, currency, rows of date, memo, amount, balance ) ),
	 * or array(). Only those are taken from it: the line on how a region is paid shows bank details and is never read.
	 */
	public static function activity( $text ) {
		if ( ! preg_match( '/Account Activity/i', (string) $text ) ) {
			return array();
		}
		$code = preg_match( '/Report Period\s+(\d\dQ[1-4]|(?:4|10)\d\d)\b/i', $text, $m ) ? strtoupper( $m[1] ) : '';
		$out  = array();
		$i    = -1;
		foreach ( preg_split( '/[\r\n\f]+/', (string) $text ) as $ln ) {
			if ( preg_match( '/CCLI Region:\s*(\S.*?)(?:\s{2,}|$)/', $ln, $m ) ) {
				$out[ ++$i ] = array( 'region' => $m[1], 'currency' => '', 'rows' => array() );
			}
			if ( $i >= 0 && preg_match( '/Currency:\s*([A-Z]{3})\b/', $ln, $m ) ) {
				$out[ $i ]['currency'] = $m[1];
			}
			if ( $i < 0 || ! preg_match( self::ROW, $ln, $m ) ) {
				continue;
			}
			if ( preg_match( '/^(.+?)\s+(?:Income|Royalty)\s+(\d\dQ[1-4]|(?:4|10)\d\d)\s+([A-Z]{2}(?:-[A-Z]{2})*)$/i', $m[2], $w ) ) {
				$memo = array( 'in', strtoupper( $w[2] ), strtoupper( $w[3] ) );
			} else {
				$memo = array( preg_match( '/^Payment\b/i', $m[2] ) ? 'paid' : ( preg_match( '/^Balance Forward/i', $m[2] ) ? 'from' : ( preg_match( '/^Carry Forward/i', $m[2] ) ? 'to' : 'other' ) ), '', '' ); // the words themselves are not kept
			}
			$num = function ( $v ) { return ( '(' === $v[0] ? -1 : 1 ) * (float) str_replace( array( '(', ')', ',' ), '', $v ); };
			$out[ $i ]['rows'][] = array_merge( array( gmdate( 'Y-m-d', strtotime( $m[1] ) ) ), $memo, array( $num( $m[3] ), $num( $m[4] ) ) );
		}
		$out = array_values( array_filter( $out, function ( $r ) { return '' !== $r['currency'] && $r['rows']; } ) );
		return '' === $code || ! $out ? array() : array( 'code' => $code, 'regions' => $out );
	}
}
