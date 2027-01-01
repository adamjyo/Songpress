<?php
// People's shares against statement income: what a delete does to both sides, bringing a work back, and the read-only list of
// the songs behind the difference (Money, "See the songs behind this"). Made-up names and figures. Run by tests/versions.php.
$sg_tables = array( 'families', 'songs', 'credits', 'history', 'identifiers', 'earnings', 'person_earnings', 'payments', 'stats', 'links', 'registrations', 'statement_lines', 'profiles', 'audit' );
$sg_wipe   = function () use ( $wpdb, $sg_tables ) {
	foreach ( $sg_tables as $x ) {
		$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
	}
	unset( $GLOBALS['opts']['songpress_misc_done'], $GLOBALS['opts']['songpress_misc_report'], $GLOBALS['opts']['songpress_unmatched'] );
	Songpress_Songs::forget_credits();
	Songpress_Profiles::reset_cache();
};
$sg_song = function ( $title, $credits, $artist = '' ) {
	$id = Songpress_Songs::create( array( 'title' => $title, 'status' => 'released', 'artist' => $artist ), 1 );
	Songpress_Songs::replace_credits( $id, array_map( function ( $c ) { return array( 'role' => $c[0], 'name' => $c[1], 'share' => $c[2] ?? '' ); }, $credits ) );
	Songpress_Songs::forget_credits();
	return $id;
};
$sg_load = function ( $src, $lines ) { // a statement upload: title, amount, quarter
	return Songpress_Uploads::apply( $src, array_map( function ( $l ) { return array( 'title' => $l[0], 'isrc' => '', 'amount' => $l[1], 'quarter' => $l[2], 'month' => '', 'store' => '', 'units' => 0 ); }, $lines ) );
};
$sg_line = function ( $person, $title, $song, $q, $src, $amt ) { put( 'person_earnings', array( 'person' => $person, 'person_key' => Songpress_Money::person_key( $person ), 'work_title' => $title, 'song_id' => $song, 'quarter' => $q, 'src' => $src, 'amount' => $amt ) ); };
$sg_sum  = function ( $table, $id = null ) use ( $wpdb ) { return round( (float) $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_$table" . ( null === $id ? '' : ' WHERE song_id = ' . (int) $id ) ), 2 ); };
$sg_who  = function () { $o = array(); foreach ( Songpress_Money::person_grid() as $r ) { $o[ $r->person ] = round( ( $o[ $r->person ] ?? 0 ) + (float) $r->total, 2 ); } ksort( $o ); return $o; };
$sg_all  = function () use ( $sg_sum, $sg_who ) { return array( Songpress_Money::share_gaps(), $sg_sum( 'earnings' ), $sg_who(), Songpress_Money::people_totals() ); };

// two works with songwriter money and a band's DistroKid money, in a settled quarter and a later one
$sg_wipe();
put( 'profiles', array( 'kind' => 'band', 'name' => 'The Lanterns', 'name_key' => Songpress_Profiles::key( 'The Lanterns' ), 'aliases' => 'Lanterns', 'payee' => 'Theo Marsh' ) );
$sg_credits = array( array( 'writer', 'June Calloway', 60 ), array( 'writer', 'Theo Marsh', 40 ), array( 'performer', 'June Calloway', 25 ) );
$sg_a = $sg_song( 'Harbor Road', $sg_credits, 'Lanterns' );
$sg_b = $sg_song( 'Paper Moons', $sg_credits, 'The Lanterns' );
$sg_load( 'mlc', array( array( 'Harbor Road', 40, '2025-Q3' ), array( 'Paper Moons', 60, '2025-Q3' ), array( 'Harbor Road', 10, '2026-Q1' ) ) );
$sg_load( 'distrokid', array( array( 'Harbor Road', 100, '2025-Q3' ), array( 'Paper Moons', 20, '2026-Q1' ), array( 'Harbor Road', 8, '2026-Q1' ) ) );
$sg_before = $sg_all();
check( 'share gaps: loaded statements match people\'s shares', array( $sg_before[0], $sg_before[1] ), array( array(), 238.0 ) );
$sg_file = Songpress_Backup::snapshot( 'share gaps test' );

// marked taken down: it was released, so its income stays, on both sides
Songpress_Songs::update( $sg_a, array( 'stage' => 'Taken Down' ) );
check( 'share gaps: a work taken down keeps its income and everyone\'s shares', array( Songpress_Songs::is_taken_down( Songpress_Songs::get( $sg_a ) ), $sg_all() ), array( true, $sg_before ) );

// the cause: deleting a work took its statement money away and left people's shares. Now both go; the other work is not touched
$sg_other = array( $sg_sum( 'earnings', $sg_b ), $sg_sum( 'person_earnings', $sg_b ) );
Songpress_Songs::delete( $sg_a );
check( 'share gaps: deleting a work takes its money off both sides', array( Songpress_Money::share_gaps(), $sg_sum( 'earnings' ), $sg_sum( 'person_earnings' ), array( $sg_sum( 'earnings', $sg_b ), $sg_sum( 'person_earnings', $sg_b ) ) ), array( array(), 80.0, 65.0, $sg_other ) );
list( $sg_ok ) = Songpress_Backup::restore_work( $sg_file, '0001' );
check( 'share gaps: bringing the work back brings back both sides', array( $sg_ok, $sg_all() ), array( true, $sg_before ) );

// a work an older SongPress deleted: people's lines are still there unlinked, its statement money is not
$sg_old = function ( $id ) use ( $wpdb ) { foreach ( array( 'credits', 'earnings' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_$x WHERE song_id = $id" ); } $wpdb->query( "UPDATE wp_songpress_person_earnings SET song_id = 0 WHERE song_id = $id" ); $wpdb->query( "DELETE FROM wp_songpress_songs WHERE id = $id" ); Songpress_Songs::forget_credits(); };
$sg_old( $sg_a );
check( 'share gaps: that is the difference the Money page warns of', Songpress_Money::share_gaps(), array( 'distrokid' => array( 20.0, 47.0 ), 'mlc' => array( 60.0, 110.0 ) ) );
Songpress_Backup::restore_work( $sg_file, '0001' );
check( 'share gaps: bringing that one back restores both sides and counts nothing twice', $sg_all(), $sg_before );

/* ---------- the read-only list ---------- */
// every way the shares can be over, one song each
$sg_old( $sg_a );                                                                             // deleted by an older SongPress, with a record of it
put( 'audit', array( 'user_id' => 1, 'area' => 'songs', 'action' => 'Deleted a work', 'subject' => '0001 Harbor Road', 'detail' => '', 'created_at' => '2026-11-02 10:00:00' ) );
$sg_line( 'June Calloway', 'Old Pier', 0, '2024-Q1', 'mlc', 9 );                             // an old catalog line for no song here
$sg_c = $sg_song( 'Copper Sky', array( array( 'writer', 'June Calloway', 100 ) ) );
$sg_load( 'mlc', array( array( 'Copper Sky', 30, '2025-Q4' ), array( 'Paper Moons', 5, '2025-Q4' ) ) );
$sg_line( 'June Calloway', 'Copper Sky', $sg_c, '2025-Q4', 'mlc', 30 );                      // the same line again
$sg_line( 'June Calloway', 'Copper Sky', $sg_c, '2026-Q2', 'mlc', 4 );                       // and a later quarter with no statement
$sg_d = $sg_song( 'Slow River Home', array( array( 'writer', 'Theo Marsh', 100 ) ), 'The Lanterns' );
$sg_load( 'distrokid', array( array( 'Slow River Home', 50, '2025-Q2' ) ) );
$sg_line( 'June Calloway', 'Slow River Home', $sg_d, '2025-Q2', 'distrokid', 12.5 );         // an old performer line; nobody is a performer now: it comes off the band's part, so nothing is over
put( 'earnings', array( 'song_id' => $sg_c, 'quarter' => '2025-Q1', 'src' => 'ascap', 'amount' => 3 ) ); // a stream that is not over is not listed
$sg_line( 'Theo Marsh', 'Blue Door', $sg_c, '2025-Q3', 'mlc', 7 );                           // money for another title, moved off the work as Misc income
put( 'earnings', array( 'song_id' => $sg_c, 'quarter' => '2025-Q3', 'src' => 'mlc', 'amount' => 7 ) );
Songpress_Isrc::misc_out();
$sg_dump = function () use ( $wpdb, $sg_tables ) { $o = array(); foreach ( $sg_tables as $t ) { $o[] = $wpdb->get_results( "SELECT * FROM wp_songpress_$t ORDER BY id" ); } return md5( serialize( array( $o, $GLOBALS['opts'] ) ) ); };
$sg_was  = $sg_dump();
$sg_list = Songpress_ShareGaps::build();
$sg_html = Songpress_ShareGaps::render();
check( 'share gaps list: showing it changes nothing', $sg_dump(), $sg_was );
check( 'share gaps list: the streams the warning names, and no others', array_map( function ( $s ) { return array( $s->income, $s->shares ); }, $sg_list ), Songpress_Money::share_gaps() );
check( 'share gaps list: what is listed adds up to the warning', array_map( function ( $s ) { return round( $s->over - $s->less - $s->misc, 2 ); }, $sg_list ), array_map( function ( $g ) { return round( $g[1] - $g[0], 2 ); }, Songpress_Money::share_gaps() ) );
$sg_rows = array();
foreach ( $sg_list as $sg_src => $s ) { foreach ( $s->songs as $x ) { $sg_rows[ $sg_src ][ $x->title ] = array( round( $x->shares, 2 ), round( $x->income, 2 ), round( $x->over, 2 ), round( $x->late, 2 ) ); } }
check( 'share gaps list: each song with its shares, statements, difference and the part not settled yet', $sg_rows, array(
	'mlc'       => array( 'Harbor Road' => array( 50.0, 0.0, 50.0, 10.0 ), 'Copper Sky' => array( 71.0, 37.0, 34.0, 4.0 ), 'Old Pier' => array( 9.0, 0.0, 9.0, 0.0 ) ),
	'distrokid' => array( 'Harbor Road' => array( 27.0, 0.0, 27.0, 2.0 ) ),
) );
$sg_why = function ( $src, $i ) use ( $sg_list ) { return implode( ' ', $sg_list[ $src ]->songs[ $i ]->why ); };
check( 'share gaps list: a likely reason for each', array(
	false !== strpos( $sg_why( 'mlc', 0 ), 'deleted on 2026-11-02' ),
	'The same line is there more than once ($30.00 of it).' === $sg_why( 'mlc', 1 ),
	false !== strpos( $sg_why( 'mlc', 2 ), 'No song here has this title' ),
), array( true, true, true ) );
if ( getenv( 'SP_GAPS_PAGE' ) ) { file_put_contents( getenv( 'SP_GAPS_PAGE' ), str_replace( 'https://site.test/', '/', $sg_html ) ); } // the screen as a file: SP_BODY=<it> php tests/works-pager.php '?sp_page=share-gaps'
$sg_wipe();
check( 'share gaps list: nothing to list when both sides match', Songpress_ShareGaps::build(), array() );

/* ---------- a band's part is what its performers did not get ---------- */
put( 'profiles', array( 'kind' => 'band', 'name' => 'The Lanterns', 'name_key' => Songpress_Profiles::key( 'The Lanterns' ), 'aliases' => '', 'payee' => 'Theo Marsh' ) );
$sg_rule = function ( $def, $less = 1 ) { $GLOBALS['opts'][ Songpress_Money::RULES_OPT ] = array( 'performer_default' => $def, 'band_less_performers' => $less ); };
$sg_p    = $sg_song( 'Copper Lamp', array( array( 'writer', 'June Calloway', 100 ), array( 'performer', 'June Calloway' ), array( 'performer', 'Ivo Lund' ) ), 'The Lanterns' );
$sg_rule( 25 );
$sg_load( 'distrokid', array( array( 'Copper Lamp', 90, '2025-Q3' ), array( 'Copper Lamp', 10, '2026-Q1' ) ) );
$sg_then = array( $sg_who(), Songpress_Money::people_totals() );
check( 'band part: performers get 25% each, the band the rest', $sg_then, array( array( 'Ivo Lund' => 25.0, 'June Calloway' => 25.0, 'Theo Marsh' => 50.0 ), array( 'earned' => 100.0, 'paid' => 90.0, 'owed' => 10.0 ) ) );
$sg_rule( 0 ); // a blank share means nothing from now on; what performers already have stays, and still comes off the band's part
check( 'band part: a blank share set to 0 later moves nobody\'s money and nothing is over', array( array( $sg_who(), Songpress_Money::people_totals() ), Songpress_Money::share_gaps() ), array( $sg_then, array() ) );
$sg_load( 'distrokid', array( array( 'Copper Lamp', 40, '2026-Q2' ) ) );
check( 'band part: a statement loaded after that is all the band\'s', array( $sg_who(), Songpress_Money::share_gaps() ), array( array( 'Ivo Lund' => 25.0, 'June Calloway' => 25.0, 'Theo Marsh' => 90.0 ), array() ) );
$sg_line( 'Ivo Lund', 'Copper Lamp', $sg_p, '2026-Q2', 'distrokid', 46 );  // more than the quarter brought in
check( 'band part: never below nothing, and the rest is still listed', array( $sg_who()['Theo Marsh'], Songpress_Money::share_gaps(), round( Songpress_ShareGaps::build()['distrokid']->songs[0]->over, 2 ) ), array( 50.0, array( 'distrokid' => array( 140.0, 146.0 ) ), 6.0 ) );
check( 'band part: a quarter of refunds goes down the same way', array( Songpress_Money::performers_part( -8, -2 ), Songpress_Money::performers_part( -8, 3 ), Songpress_Money::performers_part( -8, -9 ), Songpress_Money::performers_part( 8, -3 ) ), array( -2.0, 0.0, -8.0, 0.0 ) );
$sg_rule( 0, 0 );
check( 'band part: with the rule off the band has it all, and the list says why it is over', array( $sg_who()['Theo Marsh'], false !== strpos( implode( ' ', Songpress_ShareGaps::build()['distrokid']->songs[0]->why ), 'Theo Marsh all of it for The Lanterns' ) ), array( 140.0, true ) );
unset( $GLOBALS['opts'][ Songpress_Money::RULES_OPT ] );
$sg_wipe();
