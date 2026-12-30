<?php
/**
 * CCLI's payout packages. A package is a folder of PDFs: one Owner Statement for each programme (Church Copyright
 * License, streaming, SongSelect), territory and currency, plus an Earnings Summary, an Account Activity and a
 * manifest that repeat the totals. Only Owner Statements list songs. This reads one Owner Statement's text (from the
 * page, see assets/statement-pdf.js, or from pdftotext) into statement lines and checks them against the total the
 * statement prints. Pure: no database.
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
		if ( preg_match( '/^manifest\b.*\.txt$/', $b ) ) {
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
}
