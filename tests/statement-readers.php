<?php
// ASCAP's two CSV files and CCLI's payout packages: what each file is taken for, the lines read, how the files for one
// quarter add up, and money in other currencies. Made-up names, numbers and figures. Run by tests/versions.php.
$sr_tables = array( 'families', 'songs', 'credits', 'history', 'identifiers', 'earnings', 'person_earnings', 'stats', 'statement_lines' );
foreach ( $sr_tables as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
unset( $GLOBALS['opts']['songpress_misc_done'], $GLOBALS['opts']['songpress_unmatched'] );
Songpress_Songs::forget_credits();
$sr_song = function ( $title, $kind = '', $code = '' ) {
	$id = Songpress_Songs::create( array( 'title' => $title, 'status' => 'released' ), 1 );
	Songpress_Songs::replace_credits( $id, array( array( 'role' => 'writer', 'name' => 'June Calloway', 'share' => 100 ) ) );
	if ( '' !== $kind ) {
		put( 'identifiers', array( 'song_id' => $id, 'kind' => $kind, 'value' => $code ) );
	}
	Songpress_Songs::forget_credits();
	return $id;
};
$sr_csv = function ( array $head, array $rows ) { // every value in quotes, padded as ASCAP pads them
	$o = '"' . implode( '","', $head ) . "\"\n";
	foreach ( $rows as $r ) {
		$o .= '"' . implode( '","', array_map( function ( $h ) use ( $r ) { return $r[ $h ] ?? ' '; }, $head ) ) . "\"\n";
	}
	return $o;
};
$sr_dom_head = array( 'DistributionYear', 'Distribution Quarter', 'Statement Recipient ID', 'Statement Recipient Name', 'Music User', 'Performance Start Date', 'Work ID', 'Work Title', 'Number of Plays', 'Dollars', 'Premium Credits', 'Premium Dollars', 'Original Distribution Date', 'Territory', 'Licensor' );
$sr_int_head = array( 'File Type', 'Statement Recipient Name', 'Statement Recipient ID', 'Distribution Date', 'Country Name', 'Licensor', 'Licensor Code', 'Performance Start Date', 'Work Title', 'Work ID', 'Revenue Class Code', '$ Amount', 'Territory' );
$sr_dom      = function ( $who, $rows, $y = 2025, $q = 4 ) use ( $sr_csv, $sr_dom_head ) {
	return $sr_csv( $sr_dom_head, array_map( function ( $r ) use ( $who, $y, $q ) { return array( 'DistributionYear' => $y, 'Distribution Quarter' => $q, 'Statement Recipient ID' => $who, 'Music User' => 'A STREAMING SERVICE', 'Work ID' => $r[0], 'Work Title' => $r[1], 'Number of Plays' => '7', 'Dollars' => sprintf( ' %023.5f', $r[2] ), 'Premium Dollars' => sprintf( ' %023.5f', $r[3] ?? 0 ), 'Licensor' => 'S10' ); }, $rows ) );
};
$sr_int = function ( $who, $rows, $date = '11-17-2025' ) use ( $sr_csv, $sr_int_head ) {
	return $sr_csv( $sr_int_head, array_map( function ( $r ) use ( $who, $date ) { return array( 'File Type' => 'F', 'Statement Recipient ID' => $who, 'Distribution Date' => $date, 'Country Name' => 'FRANCE', 'Licensor' => 'SACEM', 'Work Title' => $r[1], 'Work ID' => $r[0], '$ Amount' => sprintf( ' %017.5f', $r[2] ) ); }, $rows ) );
};
// the rates are never asked for here: $GLOBALS['sr_url'] keeps the address that would be read
if ( ! function_exists( 'wp_remote_get' ) ) { function wp_remote_get( $u ) { $GLOBALS['sr_url'] = $u; return array( 'code' => 503 ); } }
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) { function wp_remote_retrieve_response_code( $r ) { return $r['code']; } }
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) { function wp_remote_retrieve_body( $r ) { return ''; } }
// a CCLI Owner Statement's words. $songs: number, title, use counts, credits, earnings
$sr_pdf = function ( $code, $cur, $songs, $total = null, $uses = array(), $prog = 'Church Copyright License', $terr = 'United States', $split = false ) {
	$sum = number_format( null === $total ? array_sum( array_column( $songs, 4 ) ) : $total, 2 );
	$o   = "$prog\nRoyalty Statement - $code.01   Example Songs LLC\n17205 A Street\nPayout Date   01-Feb-2026\nReport Period   $code.01: 01-Oct-2025 to 31-Dec-2025\nTerritory   $terr\nTotal Song Credits   5,108,156\nCredit Value   1.08001927 $cur\nPage 1 of 2\nEXAMPLE SONGS - CAT111111\nSong ID   Song   " . implode( '   ', $uses ) . "   Total Credits   *Total Earnings   Share   Earnings\n";
	foreach ( $songs as $s ) {
		$nums = implode( '   ', array_merge( $s[2], array( number_format( $s[3] ), number_format( $s[4], 2 ), '100.0 %', number_format( $s[4], 2 ) ) ) );
		$o   .= $split ? "{$s[0]} {$s[1]}\nCalloway, June\\Marsh,\nTheo\n" . preg_replace( '/   /', ' ', $nums ) . "\n" : "{$s[0]}   {$s[1]}   $nums\n   Calloway, June\n";
	}
	return $o . "EXAMPLE SONGS - CAT111111   $sum $cur\n*Total Earnings = Total Credits x Credit Value ($cur)   Page 2 of 2\nSummary\nCatalog ID   Catalog   Earnings\nCAT111111   EXAMPLE SONGS   $sum\nExample Songs LLC - P000000   $sum $cur\n";
};
$sr_file = function ( $src, $name, $text ) { // as the uploads read it: lines, or why not
	$p = tempnam( sys_get_temp_dir(), 'sr' );
	file_put_contents( $p, $text );
	$got = Songpress_Uploads::statement_file( $src, $name, $p, Songpress_Reconcile::quarter_in_name( $name ), preg_match( '/\.pdf$/', $name ) ? $text : '' );
	unlink( $p );
	return $got;
};
$sr_load = function ( $src, array $files ) use ( $sr_file ) { // one load: name => text
	$seen = array(); $all = array(); $said = array();
	foreach ( $files as $f ) {
		$got = $sr_file( $src, $f[0], $f[1] );
		$got = is_array( $got ) && $got ? Songpress_Statements::from_file( $src, $got, $f[0], $seen ) : $got;
		if ( is_array( $got ) ) { $all = array_merge( $all, $got ); } else { $said[] = $got; }
	}
	return Songpress_Statements::load( $src, json_decode( json_encode( $all ), true ) ) + array( 'said' => $said ); // the job keeps the lines as JSON between steps
};
$sr_money = function ( $src ) use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_results( "SELECT song_id, quarter, amount FROM wp_songpress_earnings WHERE src = '$src' ORDER BY quarter, song_id" ) as $r ) { $o[ $r->quarter . ' ' . $r->song_id ] = round( (float) $r->amount, 2 ); } return $o; };
$sr_kept  = function ( $src ) use ( $wpdb ) { return (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_statement_lines WHERE src = '$src'" ); };

$sr_a = $sr_song( 'Paper Boats', 'ascap', '900000001' );
$sr_b = $sr_song( 'Quiet Harbor', 'ccli', '7000002' );
$sr_c = $sr_song( 'Northern Road' );

// what each file is
$sr_d1 = $sr_dom( '1', array( array( '900000001', 'PAPER BOATS LIVE AT THE PIER', 1.25 ), array( '900000009', 'NORTHERN ROAD', 0.5, 0.75 ), array( '', '', 0.1 ) ) );
$sr_i1 = $sr_int( '1', array( array( '', 'NORTHERN ROAD', 0.03 ), array( '900000001', 'PAPER BOATS', 0.2 ) ) );
$sr_p1 = $sr_pdf( '25Q4', 'USD', array( array( '7000002', 'Quiet Harbor', array(), 2, 2.16 ), array( '7000003', 'Northern Road', array(), 1, 1.08 ) ) );
check( 'statements: ASCAP domestic, international and an Owner Statement are told by what is in them', array( Songpress_Reconcile::detect( '32754071.csv', $sr_d1 ), Songpress_Reconcile::detect( '40525714.csv', $sr_i1 ), Songpress_Reconcile::detect( 'a/Owner Statement P000000.25Q4.CCL.US.USD.English.pdf', '' ), Songpress_Reconcile::detect( 'renamed.pdf', $sr_p1 ), Songpress_Reconcile::detect( 'lease.pdf', 'A lease' ) ), array( 'ascap', 'ascap', 'ccli', 'ccli', '' ) );
check( 'statements: the package files that list no songs are known', array_map( function ( $f ) { return Songpress_Ccli_Statement::not_needed( ...$f ); }, array( array( 'x/Earnings Summary P0.25Q4.pdf' ), array( 'Account Activity P0.pdf' ), array( 'Manifest.txt' ), array( 'scan.pdf', "Account Activity\nBank" ), array( 'Owner Statement P0.pdf', $sr_p1 ), array( 'notes.txt' ) ) ), array( 'Earnings Summary', 'Account Activity', 'Manifest', 'Account Activity', '', '' ) );
check( 'statements: quarter codes, the six-month ones as the old catalog files them', array_map( array( 'Songpress_Ccli_Statement', 'quarter' ), array( '25Q4', '24q2', '423', '1023', '723' ) ), array( '2025-Q4', '2024-Q2', '2023-Q1', '2023-Q3', '' ) );

// the lines
$sr_x = $sr_file( 'ascap', '2019q1 mine.csv', $sr_d1 );
check( 'ASCAP domestic: quarter from its own columns, padded dollars, work ID, plays; a line with no title is kept', array_map( function ( $l ) { return array( $l['title'], $l['code'], $l['quarter'], round( $l['amount'], 2 ), $l['units'], $l['store'] ); }, $sr_x ), array( array( 'PAPER BOATS LIVE AT THE PIER', '900000001', '2025-Q4', 1.25, 7, 'A STREAMING SERVICE' ), array( 'NORTHERN ROAD', '900000009', '2025-Q4', 0.5, 7, 'A STREAMING SERVICE' ), array( 'No title on the statement', '', '2025-Q4', 0.1, 7, 'A STREAMING SERVICE' ) ) );
check( 'ASCAP domestic: premium dollars are said, not counted', false !== strpos( Songpress_Uploads::$note, '0.75' ), true );
check( 'ASCAP international: MM-DD-YYYY', array_map( function ( $l ) { return array( $l['quarter'], $l['month'], round( $l['amount'], 2 ), $l['store'] ); }, $sr_file( 'ascap', 'x.csv', $sr_i1 ) ), array( array( '2025-Q4', '2025-11', 0.03, 'SACEM' ), array( '2025-Q4', '2025-11', 0.2, 'SACEM' ) ) );
$sr_line = function ( $r ) { return is_string( $r ) ? $r : array_map( function ( $l ) { return array( $l['code'], $l['title'], $l['units'], $l['amount'] ); }, $r['lines'] ); };
$sr_ss   = array( array( '7000002', 'Quiet Harbor', array( 2, 6, 0, 0 ), 8, 1.72 ), array( '7000003', 'Psalm 23', array( 0, 1, 0, 0 ), 1, 0.21 ), array( '7000004', 'Refund', array( 0, -1, 0, 0 ), -1, -0.21 ) );
$sr_want = array( array( '7000002', 'Quiet Harbor', 8, 1.72 ), array( '7000003', 'Psalm 23', 1, 0.21 ), array( '7000004', 'Refund', -1, -0.21 ) );
$sr_u    = array( 'Lyric', 'Chord', 'Lead', 'Hymn' );
check( 'CCLI: columns by kind of use, numbers beside the title or on a line further down', array( $sr_line( Songpress_Ccli_Statement::read( $sr_pdf( '25Q4', 'GBP', $sr_ss, null, $sr_u, 'SongSelect', 'UK-Ireland' ) ) ), $sr_line( Songpress_Ccli_Statement::read( $sr_pdf( '25Q4', 'GBP', $sr_ss, null, $sr_u, 'SongSelect', 'UK-Ireland', true ) ) ) ), array( $sr_want, $sr_want ) );
check( 'CCLI: whole-number currency', $sr_line( Songpress_Ccli_Statement::read( str_replace( '.00', '', $sr_pdf( '25Q4', 'KRW', array( array( '7000002', 'Quiet Harbor', array(), 2, 1250 ) ) ) ) ) ), array( array( '7000002', 'Quiet Harbor', 2, 1250.0 ) ) );
$sr_bad = $sr_file( 'ccli', 'Owner Statement P0.pdf', $sr_pdf( '25Q4', 'USD', array( array( '7000002', 'Quiet Harbor', array(), 2, 2.16 ) ), 9.99 ) );
check( 'CCLI: lines that do not add up to the statement\'s total are not loaded, and both sums are shown', array( is_string( $sr_bad ), false !== strpos( $sr_bad, '2.16' ), false !== strpos( $sr_bad, '9.99' ) ), array( true, true, true ) );
check( 'CCLI: no total line, nothing loaded', is_string( Songpress_Ccli_Statement::read( preg_replace( '/^.* - P000000.*$/m', '', $sr_p1 ) ) ), true );

// ASCAP: the files of one quarter add up, a copy counts once, and a second load joins the first
$sr_r = $sr_load( 'ascap', array( array( '32754071.csv', $sr_d1 ), array( '2025q4 June.csv', $sr_d1 ), array( '40525714.csv', $sr_i1 ) ) );
check( 'ASCAP: domestic and international add up, the same file under two names counts once, work ID before title', array( $sr_money( 'ascap' ), $sr_r['lines'], $sr_r['said'], $sr_r['unmatched'] ), array( array( "2025-Q4 $sr_a" => 1.45, "2025-Q4 $sr_c" => 0.53 ), 5, array( 'the same statement as 32754071.csv, counted once' ), 1 ) );
Songpress_Isrc::misc_out();
check( 'ASCAP: a song matched by its work ID keeps its money though the title differs', $sr_money( 'ascap' ), array( "2025-Q4 $sr_a" => 1.45, "2025-Q4 $sr_c" => 0.53 ) );
$sr_r = $sr_load( 'ascap', array( array( '40525714.csv', $sr_dom( '2', array( array( '900000001', 'PAPER BOATS', 1.25 ) ) ) ) ) );
check( 'ASCAP: a publisher file loaded later is added, even under a name already used', array( $sr_money( 'ascap' ), $sr_r['lines'], $sr_r['joined'] ), array( array( "2025-Q4 $sr_a" => 2.7, "2025-Q4 $sr_c" => 0.53 ), 1, array( '32754071.csv', '40525714.csv' ) ) );
$sr_load( 'ascap', array( array( 'again.csv', $sr_i1 ), array( '32754071.csv', $sr_dom( '1', array( array( '900000001', 'PAPER BOATS', 1.0 ) ) ) ) ) );
check( 'ASCAP: a statement loaded again counts once, and a corrected file replaces its old one', array( $sr_money( 'ascap' ), $sr_kept( 'ascap' ) ), array( array( "2025-Q4 $sr_a" => 2.45, "2025-Q4 $sr_c" => 0.03 ), 4 ) );

// CCLI: several files for a quarter, other currencies apart
$sr_gbp = $sr_pdf( '25Q4', 'GBP', $sr_ss, null, $sr_u, 'SongSelect', 'UK-Ireland' );
$sr_r   = $sr_load( 'ccli', array( array( 'Owner Statement P0.25Q4.CCL.US.USD.English.pdf', $sr_p1 ), array( 'Owner Statement P0.25Q4.SongSelect.UK-IE.GBP.English.pdf', $sr_gbp ) ) );
check( 'CCLI: dollars counted, pounds kept apart', array( $sr_money( 'ccli' ), $sr_r['lines'], array_map( function ( $a ) { return round( $a, 2 ); }, $sr_r['other'] ), $sr_kept( 'ccli_gbp' ) ), array( array( "2025-Q4 $sr_b" => 2.16, "2025-Q4 $sr_c" => 1.08 ), 2, array( 'GBP' => 1.72 ), 3 ) );
$sr_load( 'ccli', array( array( 'Owner Statement P0.25Q4.SongSelect.US.USD.English.pdf', $sr_pdf( '25Q4', 'USD', array( array( '7000002', 'Renamed at CCLI', array( 1, 0, 0, 0 ), 1, 0.4 ) ), null, $sr_u, 'SongSelect' ) ) ) );
$sr_load( 'ccli', array( array( 'copy.pdf', $sr_gbp ) ) );
check( 'CCLI: a second programme joins, the song number decides, a copy of the pounds file counts once', array( $sr_money( 'ccli' ), $sr_kept( 'ccli_gbp' ) ), array( array( "2025-Q4 $sr_b" => 2.56, "2025-Q4 $sr_c" => 1.08 ), 3 ) );
check( 'CCLI: other currencies are listed with their currency, and are no missing song', array( substr_count( Songpress_Reconcile::other_html(), 'GBP' ), substr_count( Songpress_Ccli_Unpaid::html(), 'Quiet Harbor' ) > 0, in_array( 'Refund', array_column( Songpress_Reconcile::missing()['songs'], 'title' ), true ) ), array( 0, true, false ) );
$sr_was = array( $sr_money( 'ascap' ), $sr_money( 'ccli' ) );
Songpress_Statements::rebuild();
check( 'rebuilding from the kept lines gives the same money, still without the pounds', array( $sr_money( 'ascap' ), $sr_money( 'ccli' ) ), $sr_was );
// CCLI's CSV copies, and money that has not arrived (Adam, 2026-12-31)
$sr_ccsv = function ( $code, $prog, array $songs, $value = 2 ) { // no headings: A has the owner's address, C the credit value, S a song. The licenses write no decimal points.
	$k = 'SongSelect' === $prog ? 1 : 10000;
	$o = "\xEF\xBB\xBF\"A\",1,CAT111111,\"Example Songs LLC\",\"17205 A Street\",$code.01,\"Sampletown\",020126,\"x\"\r\n\"C\",1,CAT111111,\"a\",\"b\",\"c\",\"d\",\"" . $value * $k . "\"\r\n";
	foreach ( $songs as $n => $s ) {
		$e  = $s[2] * $value;
		$o .= '"S",' . ( $n + 1 ) . ",CAT111111,\"EXAMPLE SONGS\",{$s[0]},\"{$s[1]}\",\"Calloway, June\",1,0,0,0,{$s[2]}," . ( 1 === $k ? "$e,100,$e" : $e * $k . ',1000000,' . $e * 100 ) . "\r\n";
	}
	return $o;
};
$sr_cn = function ( $c, $p, $t, $cur ) { return "Payout Package 1 for P0.$c/Owner Statement P0.$c.$p.$t.$cur.normalized.csv"; };
$sr_v  = $sr_ccsv( '25Q2', 'CCL', array( array( '7000002', 'Quiet Harbor', 3 ), array( '7000003', 'Nowhere Song', 1 ) ) );
check( 'CCLI CSV: told by its rows also in a folder named SongSelect, never a works list; the manifest\'s real name is known', array( Songpress_Reconcile::detect( 'CCLI/SongSelect/' . $sr_cn( '25Q2', 'CCL', 'US', 'USD' ), $sr_v ), Songpress_Ccli_Statement::not_needed( 'x/Payout Package 1 for P0.25Q2_Manifest.txt' ) ), array( 'ccli', 'Manifest' ) );
$sr_x = $sr_file( 'ccli', basename( $sr_cn( '25Q2', 'CCL', 'US', 'USD' ) ), $sr_v );
$sr_y = $sr_file( 'ccli', 'Owner-Statement-P0.25Q2.SongSelect_.UK-IE_.GBP_.normalized.csv', $sr_ccsv( '25Q2', 'SongSelect', array( array( '7000002', 'Quiet Harbor', 2 ) ), 0.25 ) );
check( 'CCLI CSV: money with and without decimal points, the currency from a cleaned name', array_map( function ( $l ) { return array( $l['code'], $l['quarter'], round( $l['amount'], 2 ), $l['currency'] ); }, array_merge( $sr_x, $sr_y ) ), array( array( '7000002', '2025-Q2', 6.0, 'USD' ), array( '7000003', '2025-Q2', 2.0, 'USD' ), array( '7000002', '2025-Q2', 0.5, 'GBP' ) ) );
check( 'CCLI CSV: without CCLI\'s file name, or with earnings that are not its credits, nothing is loaded', array( is_string( $sr_file( 'ccli', 'export.csv', $sr_v ) ), is_string( $sr_file( 'ccli', basename( $sr_cn( '25Q2', 'CCL', 'US', 'USD' ) ), str_replace( ',600', ',900', $sr_v ) ) ) ), array( true, true ) );
check( 'CCLI CSV: the copy that is kept has no address and reads the same', array( false === strpos( Songpress_Ccli_Statement::without_address( $sr_v ), 'Street' ), $sr_file( 'ccli', basename( $sr_cn( '25Q2', 'CCL', 'US', 'USD' ) ), Songpress_Ccli_Statement::without_address( $sr_v ) ) ), array( true, $sr_x ) );
$sr_p = $sr_pdf( '25Q2', 'USD', array( array( '7000002', 'Quiet Harbor', array(), 3, 6 ), array( '7000003', 'Nowhere Song', array(), 1, 2 ) ) );
$sr_r = $sr_load( 'ccli', array( array( 'Owner Statement P0.25Q2.CCL.US.USD.English.pdf', $sr_p ), array( basename( $sr_cn( '25Q2', 'CCL', 'US', 'USD' ) ), $sr_v ) ) );
$sr_load( 'ccli', array( array( basename( $sr_cn( '25Q2', 'CCL', 'US', 'USD' ) ), $sr_v ) ) );
check( 'CCLI: a statement\'s PDF and CSV count once, together or one after the other', array( $sr_r['lines'], $sr_money( 'ccli' )["2025-Q2 $sr_b"] ), array( 2, 6.0 ) );

$sr_g = $sr_cn( '25Q2', 'SongSelect', 'UK-IE', 'GBP' );
$sr_gq = function () use ( $sr_money, $sr_b ) { return $sr_money( 'ccli' )[ "2025-Q2 $sr_b" ] ?? 0; };
$sr_sh = function () use ( $wpdb, $sr_b ) { return round( (float) $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_person_earnings WHERE src = 'ccli' AND quarter = '2025-Q2' AND song_id = $sr_b" ), 2 ); };
$sr_s0 = $sr_sh();
$sr_load( 'ccli', array( array( basename( $sr_g ), $sr_ccsv( '25Q2', 'SongSelect', array( array( '7000002', 'Quiet Harbor', 8 ) ), 0.25 ) ) ) );
$sr_o = function () use ( $sr_b ) { return array_map( function ( $l ) { return array( $l['quarter'], $l['amount'], $l['currency'], null === $l['usd'] ? null : round( $l['usd'], 2 ) ); }, array_values( array_filter( Songpress_Ccli_Unpaid::of_song( $sr_b ), function ( $l ) { return '2025-Q2' === $l['quarter']; } ) ) ); };
check( 'rates: only currencies and days are in the address that is read', $GLOBALS['sr_url'] ?? '', 'https://data-api.ecb.europa.eu/service/data/EXR/D.USD+GBP.EUR.SP00.A?startPeriod=2025-12-24&endPeriod=2025-12-31&detail=dataonly&format=csvdata' );
check( 'not received: with no rate only the pounds show, and no money or share is made', array( $sr_o(), $sr_gq(), $sr_sh() ), array( array( array( '2025-Q2', 2.0, 'GBP', null ) ), 6.0, $sr_s0 ) );
Songpress_Ccli_Unpaid::take_rates( "KEY,CURRENCY,TIME_PERIOD,OBS_VALUE\nx,USD,2025-06-27,1.2\nx,GBP,2025-06-27,0.8\nx,USD,2025-07-01,9\nx,GBP,2025-07-01,1\n", array( 'GBP 2025-06-30', 'AUD 2025-06-30' ) );
check( 'not received: the published rate of the last working day on or before the statement\'s last day, and none where there is none', array( $sr_o()[0][3], array_keys( get_option( 'songpress_ccli_rates' ) ) ), array( 3.0, array( 'GBP 2025-06-30' ) ) );
check( 'not received: shown on the work and the Works list, still in no total', array( false !== strpos( Songpress_Ccli_Unpaid::song_html( $sr_b ), '3.00' ), false !== strpos( Songpress_Ccli_Unpaid::tag( Songpress_Ccli_Unpaid::of_works( array( $sr_b ) )[ $sr_b ] ), 'est.' ), $sr_gq(), $sr_sh() ), array( true, true, 6.0, $sr_s0 ) );
$sr_act = function ( $code, $rows, $cur = 'GBP', $region = 'UK and Ireland' ) { return "Account Activity\nReport Period $code: 01-Apr-2025 to 30-Jun-2025\nCCLI Region: $region\nCurrency: $cur\nPayment Delivery: Example Bank 99887766\nDate   Memo   Amount   Balance\n$rows\n"; };
Songpress_Ccli_Unpaid::keep_activity( $sr_act( '25Q2', "01-Aug-2025   Balance Forward   0.00   0.00\n01-Aug-2025   SongSelect Income 25Q2 UK-IE   2.00   2.00\n01-Aug-2025   Carry Forward   0.00   2.00" ) );
check( 'Account Activity: an unpaid balance is shown, and nothing of the bank line is stored', array( false !== strpos( Songpress_Ccli_Unpaid::html(), 'balance of 2.00 GBP on 25Q2' ), strpos( json_encode( get_option( 'songpress_ccli_activity' ) ), '9988' ) ), array( true, false ) );
Songpress_Ccli_Unpaid::keep_activity( $sr_act( '25Q3', "01-Nov-2025   Balance Forward   0.00   2.00\n05-Nov-2025   Payment by Bank Transfer   (2.00)   0.00" ) );
Songpress_Ccli_Unpaid::settle();
check( 'Account Activity: a payment CCLI shows makes no money until the dollars are typed', array( false !== strpos( Songpress_Ccli_Unpaid::html(), 'paid 2.00 GBP on 2025-11-05' ), $sr_gq() ), array( true, 6.0 ) );
Songpress_Ccli_Unpaid::arrived( 'GBP', '25Q2', 2.5 );
check( 'arrived: the typed dollars replace the estimate and shares are made', array( $sr_o(), $sr_gq(), $sr_sh() > $sr_s0 || 0.0 === $sr_s0, count( array_filter( array_column( (array) get_option( 'songpress_ccli_arrived' ), 'usd' ) ) ) ), array( array(), 8.5, true, 1 ) );
Songpress_Statements::rebuild();
check( 'arrived: a rebuild gives the same', $sr_gq(), 8.5 );
Songpress_Ccli_Unpaid::undo( 0 );
check( 'undo: an estimate again', array( $sr_o()[0][3], $sr_gq(), $sr_sh() ), array( 3.0, 6.0, $sr_s0 ) );
Songpress_Ccli_Unpaid::keep_activity( $sr_act( '25Q2', "01-Aug-2025   Church Copyright License Royalty 25Q2 US   8.00   8.00\n01-Aug-2025   Carry Forward   0.00   8.00", 'USD', 'North America' ) );
Songpress_Ccli_Unpaid::settle();
$sr_h = array( $sr_gq(), $sr_sh(), count( $sr_o() ) );
Songpress_Ccli_Unpaid::keep_activity( $sr_act( '25Q3', "01-Nov-2025   Balance Forward   0.00   8.00\n05-Nov-2025   Payment by Bank Transfer   (8.00)   0.00", 'USD', 'North America' ) );
Songpress_Ccli_Unpaid::settle();
check( 'US dollars carried forward wait too, and count by themselves once paid', array( $sr_h, $sr_gq(), $sr_sh() ), array( array( 0, 0.0, 2 ), 6.0, $sr_s0 ) );
$wpdb->query( "INSERT INTO wp_songpress_earnings (song_id, quarter, src, amount) VALUES ($sr_b, '2023-Q2', 'ccli', 4), ($sr_b, '2023-Q2', 'ascap', 5)" );
check( 'older CCLI money: only a quarter with no statement behind it is offered for removal', array( Songpress_Ccli_Unpaid::old(), false !== strpos( Songpress_Ccli_Unpaid::html(), 'Remove this older CCLI money' ) ), array( array( '2023-Q2' => array( 4.0, 0.0 ) ), true ) );
$wpdb->query( "DELETE FROM wp_songpress_earnings WHERE quarter = '2023-Q2'" );
foreach ( array( 'activity', 'rates', 'arrived', 'held' ) as $sr_i ) { unset( $GLOBALS['opts'][ 'songpress_ccli_' . $sr_i ] ); }

$sr_mlc = function ( $a ) { return array( array( 'title' => 'Paper Boats', 'isrc' => '', 'amount' => $a, 'quarter' => '2025-Q4', 'month' => '', 'store' => '', 'units' => 0, 'file' => "$a.csv", 'line' => 1 ) ); };
Songpress_Statements::load( 'mlc', $sr_mlc( 1.0 ) );
Songpress_Statements::load( 'mlc', $sr_mlc( 3.0 ) );
check( 'The MLC still replaces its quarter', $sr_money( 'mlc' ), array( "2025-Q4 $sr_a" => 3.0 ) );

// The MLC's files: the detail of old, and since late 2026 a summary by work that has no distribution date and no ISRC
$sr_tsv = function ( array $rows ) { $o = implode( "\t", array_keys( $rows[0] ) ) . "\n"; foreach ( $rows as $r ) { $o .= implode( "\t", $r ) . "\n"; } return $o; };
$sr_sum = function ( array $rows, $payee = 'EXAMPLE SONGS', $no = 'P000AA' ) use ( $sr_tsv ) { // title, month played, money
	return $sr_tsv( array_map( function ( $r ) use ( $payee, $no ) { return array( 'Payee Name' => $payee, 'Payee MLC Number' => $no, 'Usage Period Start Date' => $r[1] . '-01', 'Usage Period End Date' => gmdate( 'Y-m-t', strtotime( $r[1] . '-01' ) ), 'DSP Name' => 'A Service', 'MLC Song Code' => $r[3] ?? 'PB0001', 'ISWC' => 'T0000000011', 'Work Primary Title' => $r[0], 'Processing Type' => $r[2] < 0 ? 'ADJUSTMENT' : 'REGULAR', 'Number of Usages' => '1200', 'Royalty Amount' => $r[2], 'Late Fee Amount' => '0', 'Interest Amount' => '0', 'Distributed Amount' => $r[2] ); }, $rows ) );
};
$sr_det = function ( $paid, array $rows, $payee = 'Example Songs', $no = 'P000AA' ) use ( $sr_tsv ) { // title, money
	return $sr_tsv( array_map( function ( $r ) use ( $paid, $payee, $no ) { return array( 'Distribution Date' => $paid, 'Payee MLC Number' => $no, 'Payee Name' => $payee, 'Usage Period End Date' => '2025-01-31', 'DSP Name' => 'A Service', 'MLC Song Code' => 'PB0001', 'Work Primary Title' => $r[0], 'ISRC' => 'QZAAA2500001', 'Number of Usages' => '600', 'Distributed Amount' => $r[1] ); }, $rows ) );
};
$sr_reset = function () use ( $wpdb ) { foreach ( array( 'earnings', 'person_earnings', 'statement_lines' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_$x WHERE src = 'mlc'" ); } $GLOBALS['opts']['songpress_mlc_works'] = array(); };
$sr_total = function () use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_results( "SELECT month, SUM(amount) AS a, COUNT(*) AS n FROM wp_songpress_statement_lines WHERE src = 'mlc' GROUP BY month ORDER BY month" ) as $r ) { $o[ $r->month ] = array( round( (float) $r->a, 2 ), (int) $r->n ); } return $o; };
$sr_m5 = $sr_sum( array( array( 'Paper Boats', '2025-02', 2.0 ), array( 'Paper Boats', '2024-11', -0.25 ), array( 'Northern Road', '2025-02', 1.0, 'NR0001' ) ) );
$sr_x  = $sr_file( 'mlc', 'MLC 2024 Q1.tsv', $sr_m5 );
check( 'MLC by work: told by its columns', Songpress_Reconcile::detect( 'export.tsv', $sr_m5 ), 'mlc' );
check( 'MLC by work: every line is paid three months after the newest month played, whatever the file is called', array_map( function ( $l ) { return array( $l['title'], $l['quarter'], $l['month'], $l['amount'], $l['store'], $l['units'], $l['code'], $l['iswc'] ); }, $sr_x ), array( array( 'Paper Boats', '2025-Q2', '2025-05', 2.0, 'A Service', 1200, 'PB0001', 'T0000000011' ), array( 'Paper Boats', '2025-Q2', '2025-05', -0.25, 'A Service', 1200, 'PB0001', 'T0000000011' ), array( 'Northern Road', '2025-Q2', '2025-05', 1.0, 'A Service', 1200, 'NR0001', 'T0000000011' ) ) );
check( 'MLC by work: the month and total are said', Songpress_Uploads::$said, 'paid May 2025, $2.75' );
check( 'MLC by work: November is paid in February', $sr_file( 'mlc', 'x.tsv', $sr_sum( array( array( 'Paper Boats', '2022-11', 1.0 ) ) ) )[0]['month'], '2023-02' );
check( 'MLC by work: money with no title is kept', $sr_file( 'mlc', 'x.tsv', $sr_sum( array( array( '', '2025-02', 1.0 ) ) ) )[0]['title'], 'No title on the statement' );

$sr_reset();
$sr_load( 'mlc', array( array( 'a.tsv', $sr_m5 ) ) );
$sr_m6 = $sr_sum( array( array( 'Paper Boats', '2025-03', 4.0 ), array( 'Paper Boats', '2025-02', 0.5 ) ) );
$sr_r  = $sr_load( 'mlc', array( array( 'b.tsv', $sr_m6 ) ) );
check( 'MLC: another month joins its quarter, and its lines for an older month leave that month\'s statement alone', array( $sr_money( 'mlc' ), $sr_total(), $sr_r['lines'], $sr_r['joined'] ), array( array( "2025-Q2 $sr_a" => 6.25, "2025-Q2 $sr_c" => 1.0 ), array( '2025-05' => array( 2.75, 3 ), '2025-06' => array( 4.5, 2 ) ), 2, array( 'a.tsv' ) ) );
check( 'MLC: the song codes hold the whole quarter', round( array_sum( $GLOBALS['opts']['songpress_mlc_works']['PB0001']['q'] ), 2 ), 6.25 );
$sr_was = array( $sr_money( 'mlc' ), $sr_total() );
$sr_r   = $sr_load( 'mlc', array( array( 'a.tsv', $sr_m5 ), array( 'copy.tsv', $sr_m5 ), array( 'b.tsv', $sr_m6 ) ) );
check( 'MLC: the same files again, one of them twice, change nothing', array( $sr_money( 'mlc' ), $sr_total(), $sr_r['said'], $sr_r['notes'] ), array_merge( $sr_was, array( array( 'the same statement as a.tsv, counted once' ), array() ) ) );
$sr_load( 'mlc', array( array( 'c.tsv', $sr_sum( array( array( 'Paper Boats', '2025-02', 9.0 ) ), 'SOMEONE ELSE', 'P000BB' ) ) ) );
check( 'MLC: another payee\'s statement for the same month is added', $sr_money( 'mlc' )[ "2025-Q2 $sr_a" ], 15.25 );

$sr_d5 = $sr_det( '2025-05-13', array( array( 'Paper Boats', 1.5 ), array( 'Paper Boats', 0.25 ), array( 'Northern Road', 1.0 ) ) );
foreach ( array( 'detail first' => array( $sr_d5, $sr_m5 ), 'summary first' => array( $sr_m5, $sr_d5 ) ) as $sr_i => $sr_f ) {
	$sr_reset();
	$sr_load( 'mlc', array( array( '1.tsv', $sr_f[0] ) ) );
	$sr_load( 'mlc', array( array( '2.tsv', $sr_f[1] ) ) );
	check( "MLC: the old and the new file of a month count once and the detail with its ISRCs stays, $sr_i", array( $sr_total(), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_statement_lines WHERE src = 'mlc' AND isrc <> ''" ) ), array( array( '2025-05' => array( 2.75, 3 ) ), 3 ) );
	$sr_reset();
	$sr_load( 'mlc', array( array( 'x.tsv', $sr_f[0] ), array( 'x.tsv', $sr_f[1] ) ) );
	check( "MLC: the same, in one load and under one name, $sr_i", array( $sr_total(), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_statement_lines WHERE src = 'mlc' AND isrc <> ''" ) ), array( array( '2025-05' => array( 2.75, 3 ) ), 3 ) );
}
$sr_r = $sr_load( 'mlc', array( array( 'fixed.tsv', $sr_sum( array( array( 'Paper Boats', '2025-02', 2.0 ) ) ) ) ) );
check( 'MLC: a month that says something else now takes the place of the old one, and a quarter that fell is said', array( $sr_total(), $sr_r['notes'], Songpress_Statements::load_note( array(), array(), $sr_r['notes'] ) ), array( array( '2025-05' => array( 2.0, 1 ) ), array( 'MLC 2025-Q2 was $2.75 before and is $2.00 now.' ), ' MLC 2025-Q2 was $2.75 before and is $2.00 now.' ) );
$sr_r = $sr_load( 'mlc', array( array( 'x.tsv', $sr_m5 ), array( 'y.tsv', $sr_sum( array( array( 'Paper Boats', '2025-02', 8.0 ) ) ) ) ) );
check( 'MLC: two files of one load that disagree about a month: one counts, the other is named with its money', array( $sr_total(), $sr_r['notes'] ), array( array( '2025-05' => array( 8.0, 1 ) ), array( 'Two MLC files say something else for 2025-05: y.tsv ($8.00) is used and x.tsv ($2.75) is left out.' ) ) );

$sr_short = "Work Title\tDistribution Date\tDistributed Amount\nPaper Boats\t2025-05-13\t2.75\n"; // a file somebody trimmed: it names no payee
foreach ( array( 'then' => array( array( array( 's.tsv', $sr_short ) ), array( array( 'a.tsv', $sr_m5 ) ) ), 'together' => array( array( array( 's.tsv', $sr_short ), array( 'a.tsv', $sr_m5 ) ) ) ) as $sr_i => $sr_f ) {
	$sr_reset();
	foreach ( $sr_f as $sr_g ) { $sr_load( 'mlc', $sr_g ); }
	check( "MLC: a file that names no payee is the same month's statement, $sr_i", $sr_total()['2025-05'][0], 2.75 );
}

$sr_reset();
Songpress_Statements::load( 'mlc', $sr_mlc( 3.0 ) ); // no month: what the old catalog and plainer files gave
$wpdb->query( "INSERT INTO wp_songpress_earnings (song_id, quarter, src, amount) VALUES ($sr_a, '2025-Q3', 'mlc', 7)" ); // and money with no kept lines
$sr_r = $sr_load( 'mlc', array( array( 'n.tsv', $sr_sum( array( array( 'Paper Boats', '2025-08', 3.5 ) ) ) ), array( 'o.tsv', $sr_sum( array( array( 'Paper Boats', '2025-05', 2.0 ) ) ) ) ) );
check( 'MLC: a quarter loaded without months is replaced, never added to', array( $sr_money( 'mlc' ), $sr_r['notes'] ), array( array( "2025-Q3 $sr_a" => 2.0, "2025-Q4 $sr_a" => 3.5 ), array( 'MLC 2025-Q3 was $7.00 before and is $2.00 now.' ) ) );

$sr_reset();
$sr_p = tempnam( sys_get_temp_dir(), 'sr' );
file_put_contents( $sr_p, $sr_d5 );
Songpress_Statements::load( 'mlc', Songpress_Uploads::statement_file( 'mlc', 'd.tsv', $sr_p, '2025-Q1' ) ); // the old file, with a quarter chosen by hand
unlink( $sr_p );
$sr_load( 'mlc', array( array( 'a.tsv', $sr_m5 ) ) );
check( 'MLC: a month that was loaded under another quarter moves, and is not there twice', array( $sr_money( 'mlc' ), array_keys( array_filter( $GLOBALS['opts']['songpress_mlc_works']['PB0001']['q'] ) ) ), array( array( "2025-Q2 $sr_a" => 1.75, "2025-Q2 $sr_c" => 1.0 ), array( '2025-Q2' ) ) );
$sr_was = $sr_money( 'mlc' );
Songpress_Statements::rebuild();
check( 'MLC: a rebuild gives the same', $sr_money( 'mlc' ), $sr_was );
$sr_reset();

// files that were not read: a warning until they are, and the copies kept on the server
if ( ! function_exists( 'sanitize_file_name' ) ) { function sanitize_file_name( $s ) { return trim( preg_replace( '/[^A-Za-z0-9_.-]+/', '-', (string) $s ), '.-_' ); } }
$sr_list = function () { return array_column( Songpress_Unread::all(), 0 ); };
unset( $GLOBALS['opts']['songpress_unread'] );
$GLOBALS['opts']['songpress_rc_folder_report'] = array( 'at' => '2025-12-16', 'files' => array( array( 'S/ASCAP/1.csv', 'ASCAP statement', 'no statement lines found' ), array( 'S/CCLI/scan 1.pdf', '', 'could not tell what this is: skipped' ), array( 'S/CCLI/Account Activity P0.pdf', '', 'could not tell what this is: skipped' ), array( 'S/MLC/m.csv', 'MLC statement', '4 lines, 2025-Q3' ) ) );
check( 'unread: a list from before the warning counts, without the files that are not needed', $sr_list(), array( 'S/ASCAP/1.csv', 'S/CCLI/scan 1.pdf' ) );
Songpress_Unread::note( array( array( 'scan-1.pdf', 'CCLI statement', '2 lines' ), array( 'S/A/2.csv', '', 'why', 1 ), array( 'S/B/2.csv', '', 'why', 1 ), array( 'S/B/2.csv', '', 'why', 1 ) ) );
check( 'unread: a file read later leaves the list, one that fails again is listed once', $sr_list(), array( 'S/ASCAP/1.csv', 'S/A/2.csv', 'S/B/2.csv' ) );
Songpress_Unread::note( array( array( '2.csv', 'ASCAP statement', '2 lines' ) ) );
check( 'unread: a name that fits two listed files clears neither', count( $sr_list() ), 3 );
$sr_tmp = tempnam( sys_get_temp_dir(), 'sr' );
$sr_put = function ( $kind, $name, $text ) use ( $sr_tmp ) { file_put_contents( $sr_tmp, $text ); return Songpress_Statements::keep_file( $kind, $name, $sr_tmp ); };
foreach ( array( array( 'ascap', 'k.csv', 'a' ), array( 'ascap', 'k.csv', 'a' ), array( 'ascap', 'k.csv', 'b' ), array( 'unknown', 'other.csv', 'b' ), array( 'unknown', 'x.pdf', 'c' ), array( 'mlc', 'm.csv', 'd' ) ) as $sr_f ) { $sr_put( ...$sr_f ); }
$sr_k = array_map( function ( $f ) { return array( $f['kind'], $f['name'], $f['older'], file_get_contents( $f['path'] ) ); }, array_values( Songpress_Statements::kept_files() ) );
check( 'kept files: the newest copy of a name is used, the same content is listed once, MLC is left alone', $sr_k, array( array( 'ascap', 'k.csv', false, 'b' ), array( 'ascap', 'k.csv', true, 'a' ), array( 'unknown', 'x.pdf', false, 'c' ) ) );
$sr_l = $sr_file( 'ascap', 'x.csv', $sr_i1 );
check( 'kept files: a statement that is loaded already is known by what it says', array( Songpress_Statements::is_loaded( 'ascap', $sr_l ), Songpress_Statements::is_loaded( 'ascap', $sr_file( 'ascap', 'x.csv', $sr_int( '3', array( array( '900000001', 'PAPER BOATS', 0.7 ) ) ) ) ) ), array( true, false ) );
unlink( $sr_tmp );
