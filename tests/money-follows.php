<?php
// Money follows a work: what a changed title, Other title, ISRC or society number, or taking everyone off, does to statement money.
// Made-up names and figures. Run by tests/versions.php, after tests/share-gaps.php (its helpers are used here).
$mf_load = function ( $src, $lines ) { // a statement as it is uploaded: title, amount, quarter, ISRC, code. Kept whole and counted
	$l = array_map( function ( $x ) { return array( 'title' => $x[0], 'isrc' => $x[3] ?? '', 'code' => $x[4] ?? '', 'amount' => $x[1], 'quarter' => $x[2], 'month' => str_replace( array( 'Q1', 'Q2', 'Q3', 'Q4' ), array( '01', '04', '07', '10' ), $x[2] ), 'store' => 'Made-up', 'units' => 1 ); }, $lines );
	Songpress_Statements::keep( $src, $l );
	return Songpress_Uploads::apply( $src, $l );
};
$mf_wipe = function () use ( $sg_wipe ) {
	$sg_wipe();
	Songpress_MoneyFollows::many( null );
	unset( $GLOBALS['opts'][ Songpress_MoneyFollows::OPTION ], $GLOBALS['opts'][ Songpress_MoneyFollows::DOING ] );
};
$mf_of   = function ( ...$ids ) use ( $sg_sum ) { return array_map( function ( $id ) use ( $sg_sum ) { return array( $sg_sum( 'earnings', $id ), $sg_sum( 'person_earnings', $id ) ); }, $ids ); };
$mf_left = function () { $n = 0.0; foreach ( (array) get_option( 'songpress_unmatched', array() ) as $x ) { $n += array_sum( $x['q'] ); } return round( $n, 2 ); };
$mf_done = function () { Songpress_MoneyFollows::settle(); Songpress_Songs::forget_credits(); };
$mf_w    = array( array( 'writer', 'June Calloway', 60 ), array( 'writer', 'Theo Marsh', 40 ), array( 'performer', 'June Calloway', 25 ) );
$mf_rows = function ( $credits ) { return array_map( function ( $c ) { return array( 'role' => $c[0], 'name' => $c[1], 'share' => $c[2] ?? '' ); }, $credits ); };

/* taking everyone off */
$mf_wipe();
$mf_a = $sg_song( 'Harbor Road', $mf_w );
$mf_b = $sg_song( 'Old Mill', array() );
$mf_load( 'mlc', array( array( 'Harbor Road', 40, '2025-Q3' ), array( 'Old Mill', 9, '2025-Q3' ) ) );
$mf_load( 'distrokid', array( array( 'Harbor Road', 100, '2025-Q3' ) ) );
$sg_line( 'June Calloway', 'Old Mill', $mf_b, '2025-Q3', 'mlc', 9 ); // the old catalog paid someone on a song that has no credits here
check( 'money follows: to start with', $mf_of( $mf_a, $mf_b ), array( array( 140.0, 65.0 ), array( 9.0, 9.0 ) ) );
Songpress_Songs::replace_credits( $mf_a, $mf_rows( array( $mf_w[0], $mf_w[1] ) ) );
check( 'money follows: taking every performer off leaves only the writers\' lines', $mf_of( $mf_a ), array( array( 140.0, 40.0 ) ) );
Songpress_Songs::replace_credits( $mf_a, array() );
check( 'money follows: with nobody on it, nobody is owed, and the song keeps its income', $mf_of( $mf_a ), array( array( 140.0, 0.0 ) ) );
Songpress_Songs::replace_credits( $mf_a, $mf_rows( $mf_w ) );
Songpress_Songs::replace_credits( $mf_b, $mf_rows( array( array( 'publisher', 'Made-up Music' ) ) ) );
check( 'money follows: put back on, they are owed the same again; a song that never had writers keeps the old catalog\'s lines', $mf_of( $mf_a, $mf_b ), array( array( 140.0, 65.0 ), array( 9.0, 9.0 ) ) );

/* titles */
$mf_wipe();
$mf_a = $sg_song( 'Harbor Road', $mf_w );
$mf_load( 'mlc', array( array( 'Harbor Road', 40, '2025-Q3' ), array( 'Paper Moons', 10, '2025-Q3' ), array( 'Paper Moons', 5, '2025-Q4' ), array( 'Tin Roof', 7, '2025-Q4' ) ) );
check( 'money follows: lines of songs that are not here are left out', array( $mf_of( $mf_a ), $mf_left() ), array( array( array( 40.0, 40.0 ) ), 22.0 ) );
$mf_b = $sg_song( 'Paper Mo', $mf_w );
Songpress_Songs::update( $mf_b, array( 'title' => 'Paper Moons' ) );
check( 'money follows: nothing moves while someone is still typing', array( $mf_of( $mf_b ), $mf_left() ), array( array( array( 0.0, 0.0 ) ), 22.0 ) );
$mf_done();
check( 'money follows: the finished title brings its lines in, each quarter, and its writers\' shares', array( $mf_of( $mf_a, $mf_b ), $mf_left() ), array( array( array( 40.0, 40.0 ), array( 15.0, 15.0 ) ), 7.0 ) );
$mf_done();
Songpress_Songs::update( $mf_b, array( 'notes' => 'a note' ) );
check( 'money follows: looked at once, and a save that changes no title or number is not looked at', array( $mf_of( $mf_b ), get_option( Songpress_MoneyFollows::OPTION, array() ) ), array( array( array( 15.0, 15.0 ) ), array() ) );
Songpress_Songs::update( $mf_b, array( 'title' => 'Paper Lanterns' ) );
$mf_done();
check( 'money follows: a song given a new name keeps its money, under that name', array( $mf_of( $mf_b ), $wpdb->get_col( "SELECT DISTINCT work_title FROM wp_songpress_person_earnings WHERE song_id = $mf_b" ) ), array( array( array( 15.0, 15.0 ) ), array( 'Paper Lanterns' ) ) );
Songpress_Songs::update( $mf_a, array( 'alt_titles' => 'Tin Roof' ) );
$mf_done();
check( 'money follows: an Other title brings its lines in', array( $mf_of( $mf_a ), $mf_left() ), array( array( array( 47.0, 47.0 ) ), 0.0 ) );
$mf_c = $sg_song( 'Paper Moons', $mf_w ); // the lines say Paper Moons: now that is another song's title
$mf_done();
check( 'money follows: lines move to the one song with their title', array( $mf_of( $mf_b, $mf_c ), $sg_sum( 'earnings' ) ), array( array( array( 0.0, 0.0 ), array( 15.0, 15.0 ) ), 62.0 ) );
$mf_d = $sg_song( 'Paper Moons', $mf_w );
$mf_done();
check( 'money follows: with two songs of that title it is not certain, so nothing moves', $mf_of( $mf_c, $mf_d ), array( array( 15.0, 15.0 ), array( 0.0, 0.0 ) ) );
$wpdb->query( "UPDATE wp_songpress_earnings SET amount = 99 WHERE song_id = $mf_a AND quarter = '2025-Q4'" ); // the income and the kept lines do not say the same
Songpress_Songs::update( $mf_a, array( 'alt_titles' => '' ) );
$mf_e = $sg_song( 'Tin Roof', $mf_w );
$mf_done();
check( 'money follows: where the kept lines and the income differ, nothing moves', $mf_of( $mf_a, $mf_e ), array( array( 139.0, 47.0 ), array( 0.0, 0.0 ) ) );

/* society numbers, Misc income and a deleted song */
$mf_wipe();
$mf_a = $sg_song( 'Harbor Road', $mf_w );
$mf_b = $sg_song( 'Paper Moons', $mf_w );
Songpress_Songs::set_work_codes( $mf_a, array( 'ascap' => array( '880001' ) ) );
$mf_load( 'ascap', array( array( 'HARBOR RD', 30, '2025-Q3', '', '880001' ), array( 'PAPR MOONS', 12, '2025-Q3', '', '880002' ), array( 'Harbor Road', 4, '2025-Q3' ) ) );
check( 'money follows: an ASCAP work ID decides at a load', array( $mf_of( $mf_a, $mf_b ), $mf_left() ), array( array( array( 34.0, 34.0 ), array( 0.0, 0.0 ) ), 12.0 ) );
Songpress_Songs::set_work_codes( $mf_b, array( 'ascap' => array( '880002' ) ) );
$mf_done();
check( 'money follows: a number typed later brings its lines in', array( $mf_of( $mf_b ), $mf_left() ), array( array( array( 12.0, 12.0 ) ), 0.0 ) );
Songpress_Songs::replace_identifiers( $mf_a, array( array( 'kind' => 'ascap', 'value' => '880009' ) ), 0 );
Songpress_Songs::replace_identifiers( $mf_b, array( array( 'kind' => 'ascap', 'value' => '880001' ), array( 'kind' => 'ascap', 'value' => '880002' ) ), 0 );
$mf_done();
check( 'money follows: a number moved to another song takes its lines along, and the total stays', array( $mf_of( $mf_a, $mf_b ), $sg_sum( 'earnings' ) ), array( array( array( 4.0, 4.0 ), array( 42.0, 42.0 ) ), 46.0 ) );
check( 'money follows: loading the statement again says the same', array( $mf_load( 'ascap', array( array( 'HARBOR RD', 30, '2025-Q3', '', '880001' ), array( 'PAPR MOONS', 12, '2025-Q3', '', '880002' ), array( 'Harbor Road', 4, '2025-Q3' ) ) )['unmatched'], $mf_of( $mf_a, $mf_b ) ), array( 0, array( array( 4.0, 4.0 ), array( 42.0, 42.0 ) ) ) );
Songpress_Songs::delete( $mf_b );
$mf_c = $sg_song( 'Papr Moons', $mf_w );
$mf_done();
check( 'money follows: a deleted song\'s money does not come back on another', $mf_of( $mf_c ), array( array( 0.0, 0.0 ) ) );
$mf_load( 'mlc', array( array( 'Gravel And Gold', 8, '2025-Q3', '', 'MC00A1' ), array( 'Gravl n Gold', 3, '2025-Q3', '', 'MC00A1' ) ) );
Songpress_Songs::set_work_codes( $mf_a, array( 'mlc' => array( 'MC00A1' ) ) );
$mf_done();
check( 'money follows: an MLC song code decides when no title or ISRC does', array( $mf_of( $mf_a ), $mf_left() ), array( array( array( 15.0, 15.0 ) ), 0.0 ) );
$mf_load( 'mlc', array( array( 'Some Other Song', 6, '2025-Q4', 'QZMF02500001' ) ) );
$mf_v = Songpress_Songs::create_version( $mf_a, 1 );
Songpress_Songs::replace_identifiers( $mf_v, array( array( 'kind' => 'isrc', 'value' => 'QZMF02500001' ) ), 1 );
$mf_done();
check( 'money follows: songwriter money for another song\'s title is not taken by an ISRC', array( $mf_of( $mf_v ), $mf_left() ), array( array( array( 0.0, 0.0 ) ), 6.0 ) );
$mf_load( 'mlc', array( array( 'Some Other Song', 6, '2025-Q4', 'QZMF02500001' ) ) );
check( 'money follows: a load puts that in Misc income', array( $sg_sum( 'earnings', 0 ), $mf_left() ), array( 6.0, 0.0 ) );
Songpress_Songs::update( $mf_a, array( 'alt_titles' => 'Some Other Song' ) );
Songpress_Songs::sync_shared( $mf_a );
$mf_done();
check( 'money follows: once that is one of its titles, the money comes off Misc income onto the song', array( $sg_sum( 'earnings', 0 ), $mf_of( $mf_v ) ), array( 0.0, array( array( 6.0, 6.0 ) ) ) );

/* DistroKid: the ISRC */
$mf_wipe();
$mf_a = $sg_song( 'Harbor Road', $mf_w );
$mf_v = Songpress_Songs::create_version( $mf_a, 1 );
$mf_u = Songpress_Songs::create_version( $mf_a, 1 );
foreach ( array( $mf_v, $mf_u ) as $x ) {
	Songpress_Songs::replace_credits( $x, $mf_rows( $mf_w ) );
}
Songpress_Songs::replace_identifiers( $mf_v, array( array( 'kind' => 'isrc', 'value' => 'QZMF02500002' ) ), 1 );
$mf_load( 'distrokid', array( array( 'Harbor Road', 80, '2025-Q3', 'QZMF02500002' ), array( 'Harbour Rd Live', 20, '2025-Q3', 'QZMF02500003' ) ) );
check( 'money follows: a release\'s own sales', array( $mf_of( $mf_v, $mf_u ), $mf_left() ), array( array( array( 80.0, 20.0 ), array( 0.0, 0.0 ) ), 20.0 ) );
Songpress_Songs::replace_identifiers( $mf_u, array( array( 'kind' => 'isrc', 'value' => 'QZMF02500003' ) ), 1 );
$mf_done();
check( 'money follows: an ISRC typed later brings its sales in', array( $mf_of( $mf_v, $mf_u ), $mf_left() ), array( array( array( 80.0, 20.0 ), array( 20.0, 5.0 ) ), 0.0 ) );
Songpress_Songs::replace_identifiers( $mf_v, array(), 1 );
Songpress_Songs::replace_identifiers( $mf_u, array( array( 'kind' => 'isrc', 'value' => 'QZMF02500003' ), array( 'kind' => 'isrc', 'value' => 'QZMF02500002' ) ), 1 );
$mf_done();
check( 'money follows: an ISRC moved to another release takes its sales along', $mf_of( $mf_v, $mf_u ), array( array( 0.0, 0.0 ), array( 100.0, 25.0 ) ) );

/* loads of numbers, merges and what is never touched */
$mf_wipe();
$mf_a = $sg_song( 'Harbor Road', $mf_w );
$mf_b = $sg_song( 'Harbor Rd', array( array( 'writer', 'Theo Marsh', 100 ) ) );
$mf_v = Songpress_Songs::create_version( $mf_b, 1 );
$mf_load( 'mlc', array( array( 'Harbor Road', 40, '2025-Q3' ), array( 'Harbor Rd', 10, '2025-Q3' ) ) );
$wpdb->query( "INSERT INTO wp_songpress_earnings (song_id, quarter, src, amount) VALUES ($mf_v, '2025-Q2', 'mlc', 10)" );
Songpress_Uploads::rebuild_song_people( $mf_v, false );
put( 'payments', array( 'pay_year' => 2025, 'pay_quarter' => 3, 'kind' => 'writer', 'party' => 'June Calloway', 'party_key' => 'junecalloway', 'amount' => 24, 'paid' => 1 ) );
$mf_pay  = wp_json_encode( $wpdb->get_results( 'SELECT * FROM wp_songpress_payments' ) );
$mf_june = function () use ( $wpdb, &$mf_v ) { return round( (float) $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_person_earnings WHERE song_id = $mf_v AND person = 'June Calloway'" ), 2 ); };
$mf_r    = Songpress_Merge::merge( $mf_b, $mf_a );
$mf_done();
check( 'money follows: a version that joined another song pays that song\'s writers', array( is_wp_error( $mf_r ), $mf_june(), $mf_of( $mf_a, $mf_v ) ), array( false, 6.0, array( array( 50.0, 50.0 ), array( 10.0, 10.0 ) ) ) );
$mf_z = Songpress_Merge::undo( $mf_r['record'] );
$mf_done();
check( 'money follows: and its own again after Undo', array( $mf_z, $mf_june(), $mf_of( $mf_a, $mf_b, $mf_v ) ), array( array( 'left' => array() ), 0.0, array( array( 40.0, 40.0 ), array( 10.0, 10.0 ), array( 10.0, 10.0 ) ) ) );
check( 'money follows: recorded payments and everyone\'s shares are as they were', array( wp_json_encode( $wpdb->get_results( 'SELECT * FROM wp_songpress_payments' ) ), array_map( function ( $c ) { return array( $c->role, $c->name, '' === (string) $c->share ? '' : (float) $c->share ); }, Songpress_Songs::credits( $mf_a ) ) ), array( $mf_pay, array( array( 'performer', 'June Calloway', 25.0 ), array( 'writer', 'June Calloway', 60.0 ), array( 'writer', 'Theo Marsh', 40.0 ) ) ) );
$mf_load( 'ascap', array( array( 'HRBR', 5, '2025-Q3', '', '880005' ) ) );
Songpress_Songs::$auto_users = false;
Songpress_MoneyFollows::many( true );
Songpress_Songs::set_work_codes( $mf_a, array( 'ascap' => array( '880005' ) ) );
Songpress_MoneyFollows::many( false );
Songpress_Songs::$auto_users = true;
$mf_done();
check( 'money follows: a load of numbers counts too', array( $sg_sum( 'earnings', $mf_a ), $mf_left() ), array( 45.0, 0.0 ) );
$mf_log = $wpdb->get_col( "SELECT action FROM wp_songpress_audit WHERE area = 'money' ORDER BY id DESC" );
check( 'money follows: the log says so', $mf_log[0], 'Moved statement money after a change to a work' );
$mf_wipe();
