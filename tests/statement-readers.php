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
check( 'CCLI: other currencies are listed with their currency, and are no missing song', array( substr_count( Songpress_Reconcile::other_html(), 'GBP' ), in_array( 'Refund', array_column( Songpress_Reconcile::missing()['songs'], 'title' ), true ) ), array( 4, false ) );
$sr_was = array( $sr_money( 'ascap' ), $sr_money( 'ccli' ) );
Songpress_Statements::rebuild();
check( 'rebuilding from the kept lines gives the same money, still without the pounds', array( $sr_money( 'ascap' ), $sr_money( 'ccli' ) ), $sr_was );
$sr_mlc = function ( $a ) { return array( array( 'title' => 'Paper Boats', 'isrc' => '', 'amount' => $a, 'quarter' => '2025-Q4', 'month' => '', 'store' => '', 'units' => 0, 'file' => "$a.csv", 'line' => 1 ) ); };
Songpress_Statements::load( 'mlc', $sr_mlc( 1.0 ) );
Songpress_Statements::load( 'mlc', $sr_mlc( 3.0 ) );
check( 'The MLC still replaces its quarter', $sr_money( 'mlc' ), array( "2025-Q4 $sr_a" => 3.0 ) );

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
