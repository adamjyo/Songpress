<?php
// When a cover's license ends: the date on the version, the list under More, and the notices before it ends. Loaded by tests/versions.php.
if ( ! function_exists( 'human_time_diff' ) ) { function human_time_diff( $a ) { return '1 min'; } }
if ( ! function_exists( 'wp_create_nonce' ) ) { function wp_create_nonce( $a ) { return 'x'; } }
$L    = 'Songpress_Licenses';
$wpdb = new FakeWpdb(); // a catalog of its own
$lv   = function ( $title, $info = '', $end = '', $x = array() ) {
	$o = Songpress_Songs::create( array( 'title' => $title ), 1 );
	$v = Songpress_Songs::create_version( $o, 1 );
	Songpress_Songs::update( $v, array( 'artist' => 'The Outsiders' ) + Songpress_Songs::sanitize( array( 'vi_seen' => '1', 'vi_deal' => array( 'cover' ), 'license_info' => $info, 'license_end' => $end ) ) + $x );
	return $v;
};
$end_of = function ( $id ) { return (string) Songpress_Songs::get( $id )->license_end; };
$ser    = function ( $id ) { return Songpress_Songs::get( $id )->serial; };

// ---- the date itself ----
$got = array();
foreach ( array( '2027-03-01', '3/1/2027', 'Mar 1, 2027', '2027', 'soon', '2027-02-30', array( 'x' ) ) as $d ) { $got[] = Songpress_VersionInfo::from_post( array( 'vi_seen' => '1', 'license_end' => $d ) )['license_end']; }
check( 'license end: a whole day is kept as YYYY-MM-DD, anything else is no date', $got, array( '2027-03-01', '2027-03-01', '2027-03-01', '', '', '', '' ) );
$a = $lv( 'Paper Boats', 'HFA 1' );
check( 'license end: a license can have none, and its note is kept', array( Songpress_Songs::get( $a )->license_info, $end_of( $a ) ), array( 'HFA 1', '' ) );
Songpress_Songs::update( $a, array( 'license_end' => '2027-03-01' ) );
check( 'license end: history says it in words', Songpress_History::describe( Songpress_History::for_song( $a, 1 )[0] ), 'License end date: (empty) → 2027-03-01' );

// ---- merging versions: a date only ever goes with its own license ----
$pair = function ( $from, $to ) use ( $lv, $end_of ) {
	$t = $lv( 'Merge ' . md5( serialize( array( $from, $to ) ) ), $to[0], $to[1] );
	$f = Songpress_Songs::create_version( $t, 1 );
	Songpress_Songs::update( $f, array( 'license_info' => $from[0], 'license_end' => $from[1] ) );
	Songpress_Songs::merge_into( $f, $t );
	return array( Songpress_Songs::get( $t )->license_info, $end_of( $t ) );
};
check( 'license end: a merge brings the license and its date together', $pair( array( 'HFA 5', '2027-05-01' ), array( '', '' ) ), array( 'HFA 5', '2027-05-01' ) );
check( 'license end: a merge never puts one license\'s date on another license', $pair( array( 'HFA 5', '2027-05-01' ), array( 'HFA 6', '' ) ), array( 'HFA 6', '' ) );
check( 'license end: the same license gets its date', $pair( array( 'HFA 7', '2027-05-01' ), array( 'HFA 7', '' ) ), array( 'HFA 7', '2027-05-01' ) );

// ---- how long is left ----
check( 'license: days left, across a month and a leap day', array( $L::days_left( '2027-03-01', '2027-02-27' ), $L::days_left( '2028-03-01', '2028-02-28' ), $L::days_left( '2027-03-01', '2027-03-01' ), $L::days_left( '2027-03-01', '2027-03-04' ), $L::days_left( '', '2027-03-04' ) ), array( 2, 2, 0, -3, null ) );
check( 'license: in words', array_map( array( $L, 'left_words' ), array( 45, 1, 0, -1, -400 ) ), array( 'Ends in 45 days', 'Ends tomorrow', 'Ends today', 'Ended yesterday', 'Ended 400 days ago' ) );
check( 'license: ended, soon (60 days), later, none', array( $L::state( '2027-02-28', '2027-03-01' ), $L::state( '2027-03-01', '2027-03-01' ), $L::state( '2027-04-30', '2027-03-01' ), $L::state( '2027-05-01', '2027-03-01' ), $L::state( '', '2027-03-01' ) ), array( 'ended', 'soon', 'soon', 'later', 'none' ) );

// ---- the list ----
$wpdb = new FakeWpdb();
$today = '2027-01-10';
$later = $lv( 'Harbor Song', 'HFA 10', '2028-01-01' );
$soon2 = $lv( 'Lantern <Hill>', 'HFA 11', '2027-02-20' );
$ended = $lv( 'Old Mill Road', '', '2026-12-31' );
$soon1 = $lv( 'Paper Boats', 'HFA 12', '2027-01-15' );
$none  = $lv( 'Quiet Water', 'By letter, no end' );
$plain = $lv( 'Nothing Here' );
$gone  = $lv( 'Put Away', 'HFA 13', '2027-01-12' );
$wpdb->update( 'wp_songpress_songs', array( 'archived_at' => '2026-01-01' ), array( 'id' => $gone ) );
$root  = Songpress_Songs::create( array( 'title' => 'An Original' ), 1 );
$wpdb->update( 'wp_songpress_songs', array( 'license_info' => 'left over', 'license_end' => '2027-01-12' ), array( 'id' => $root ) );
$ids = function ( $g ) { return array_map( function ( $r ) { return (int) $r->id; }, $g ); };
check( 'license list: by when they end; versions only, nothing put away, nothing without a license', array_map( $ids, $L::groups( $today ) ), array( 'ended' => array( $ended ), 'soon' => array( $soon1, $soon2 ), 'later' => array( $later ), 'none' => array( $none ) ) );
check( 'license list: the number on the menu is the ended ones and the ones that end soon', $L::due_count( $today ), 3 );
$html = $L::render( $today );
$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', $html ) ) ) ) );
check( 'license list: the page names each version, its license and its date', array( false !== strpos( $text, $ser( $soon1 ) . ' Paper Boats' ), false !== strpos( $text, 'HFA 12' ), false !== strpos( $text, 'Jan 15, 2027' ), false !== strpos( $text, 'Ends in 5 days' ), false !== strpos( $text, 'Ended 10 days ago' ), false !== strpos( $text, 'By letter, no end' ), strpos( $text, 'Put Away' ), strpos( $html, '<Hill>' ) ), array( true, true, true, true, true, true, false, false ) );
$GLOBALS['sp_contributor'] = true;
check( 'license list: not for a Contributor', array( strpos( $L::render( $today ), 'Paper Boats' ), $L::menu( $today ) ), array( false, null ) );
$GLOBALS['sp_contributor'] = false;
check( 'license list: on the menu with its number', $L::menu( $today ), 3 );

// ---- the notices ----
$GLOBALS['sp_users'] = array( 7 );
$GLOBALS['__um']     = array();
$GLOBALS['opts']['songpress_license_told'] = array();
$notes = function () { $o = array_map( function ( $n ) { return array( $n['title'], $n['body'] ); }, (array) ( $GLOBALS['__um']['songpress_notices'] ?? array() ) ); $GLOBALS['__um']['songpress_notices'] = array(); return $o; };
$wpdb = new FakeWpdb();
$n1 = $lv( 'Paper Boats', 'HFA 12', '2027-03-11' );
$lv( 'Quiet Water', 'By letter, no end' );
$L::check( '2027-01-09' );
check( 'notice: none while it is more than 60 days away, and never for a license with no end date', $notes(), array() );
$L::check( '2027-01-10' );
check( 'notice: 60 days before', $notes(), array( array( 'Cover license ends soon', $ser( $n1 ) . ' Paper Boats: the license (HFA 12) ends Mar 11, 2027. That is in 60 days.' ) ) );
$L::check( '2027-01-10' ); $L::check( '2027-01-11' ); $L::check( '2027-02-24' );
check( 'notice: only once', $notes(), array() );
$L::check( '2027-02-26' ); // nobody opened SongPress the day before
check( 'notice: again 14 days before, also when that very day was missed', $notes(), array( array( 'Cover license ends soon', $ser( $n1 ) . ' Paper Boats: the license (HFA 12) ends Mar 11, 2027. That is in 13 days.' ) ) );
$L::check( '2027-03-11' );
check( 'notice: nothing new on the last day', $notes(), array() );
$L::check( '2027-03-12' );
check( 'notice: when it has ended', $notes(), array( array( 'Cover license ended', $ser( $n1 ) . ' Paper Boats: the license (HFA 12) ended Mar 11, 2027.' ) ) );
$L::check( '2027-03-13' ); $L::check( '2028-03-13' );
check( 'notice: and then no more', $notes(), array() );
Songpress_Songs::update( $n1, array( 'license_end' => '2029-01-01' ) );
$L::check( '2028-11-20' );
check( 'notice: a renewed license starts over', $notes(), array( array( 'Cover license ends soon', $ser( $n1 ) . ' Paper Boats: the license (HFA 12) ends Jan 1, 2029. That is in 42 days.' ) ) );
Songpress_Songs::update( $n1, array( 'license_end' => '' ) );
$L::check( '2029-02-01' );
check( 'notice: a date taken off stops them', array( $notes(), get_option( 'songpress_license_told' ) ), array( array(), array() ) );
// several on one day make one notice
$wpdb = new FakeWpdb();
$GLOBALS['opts']['songpress_license_told'] = array();
$m = array( $lv( 'One', '', '2027-02-01' ), $lv( 'Two', 'X', '2027-01-05' ), $lv( 'Three', '', '2027-02-05' ), $lv( 'Four', '', '2027-02-06' ) );
$L::check( '2027-01-10' );
check( 'notice: several on one day make one', $notes(), array( array( '4 cover licenses need a look', $ser( $m[1] ) . ' Two ended Jan 5, 2027; ' . $ser( $m[0] ) . ' One ends Feb 1, 2027; ' . $ser( $m[2] ) . ' Three ends Feb 5, 2027; and 1 more.' ) ) );
// looked at once a day
$wpdb = new FakeWpdb();
$d1 = $lv( 'Daily', '', '2027-02-01' );
$GLOBALS['opts']['songpress_license_told'] = array(); unset( $GLOBALS['opts']['songpress_license_day'] );
$L::daily( '2027-01-10' ); $first = count( $notes() );
Songpress_Songs::update( $d1, array( 'license_end' => '2027-02-02' ) );
$L::daily( '2027-01-10' ); $same = count( $notes() );
$L::daily( '2027-01-11' );
check( 'notice: looked at once a day', array( $first, $same, count( $notes() ) ), array( 1, 0, 1 ) );
// in the Notifications list, with a way to the page
$GLOBALS['opts']['songpress_license_told'] = array();
$L::check( '2027-01-10' );
$in = Songpress_Push::inbox_html();
check( 'notice: Notifications shows it with a link to the list, and other notices stay as they were', array( 1 === preg_match( '~<a href="[^"]*sp_page=licenses[^"]*">Cover licenses</a>~', $in ), Songpress_Push::unread( 7 ) ), array( true, 1 ) );
$notes(); Songpress_Push::notify( 7, 'Password help', 'x', 'https://site.test/app/?sp_page=people' );
check( 'notice: no link on the other kinds', strpos( Songpress_Push::inbox_html(), '<a ' ), false );
$notes(); $GLOBALS['sp_users'] = array();
