<?php
// Duplicates at The MLC: a merge is asked for only when the codes are the same song (0.72.384). Run by tests/versions.php. Made-up works only; uses $song and $mgt of merge-songs.php.
foreach ( array_merge( $mgt, array( 'history', 'audit', 'legacy_rows' ) ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$a  = $song( 301, 'River Lights', array( 'iswc' => 'T-111.000.000-1', 'mlc' => 'RL1AAA' ) );
$b  = $song( 302, 'Paper Moons', array( 'iswc' => 'T-111.000.000-2', 'mlc' => 'PM1AAA' ) );
$c  = $song( 303, 'Cedar Road', array( 'mlc' => 'CR1AAA' ) ); // no ISWC of its own
$d  = $song( 304, 'Quiet Harbor', array( 'iswc' => 'T-111.000.000-4', 'mlc' => 'QH1AAA' ), 'Wren Writer', array( 'alt_titles' => "Harbor Hymn\nStill Water" ) );
put( 'identifiers', array( 'song_id' => $d, 'kind' => 'mlc', 'value' => 'QH2BBB' ) );
put( 'identifiers', array( 'song_id' => $d, 'kind' => 'mlc', 'value' => 'QH3CCC' ) );
$h  = $song( 308, 'Winter Song (Be Still)', array( 'mlc' => 'WS1AAA' ) ); // two codes, two different tails
put( 'identifiers', array( 'song_id' => $h, 'kind' => 'mlc', 'value' => 'WS2BBB' ) );
$e1 = $song( 305, 'Waiting', array( 'iswc' => 'T-111.000.000-5', 'mlc' => 'WT0AAA' ) ); // two songs, one title, one ISWC, one code
$e2 = $song( 306, 'Waiting', array( 'iswc' => 'T-111.000.000-5', 'mlc' => 'WT0AAA' ) );
$f  = $song( 307, 'Open Door', array( 'iswc' => 'T-111.000.000-7', 'mlc' => 'OD1AAA' ) );
$fv = $song( 390, 'Open Door', array( 'isrc' => 'QZMLC2600001' ) );
$fu = $song( 391, 'Open Door', array( 'iswc' => 'T-111.000.000-8', 'mlc' => 'OD9UUU' ) );
$wpdb->update( 'wp_songpress_songs', array( 'family_id' => (int) Songpress_Songs::get( $f )->family_id, 'version_no' => 1, 'serial' => '0307-01', 'release_title' => 'Open Door (Porch Session)' ), array( 'id' => $fv ) );
$wpdb->update( 'wp_songpress_songs', array( 'family_id' => (int) Songpress_Songs::get( $f )->family_id, 'version_no' => 2, 'serial' => '0307-02', 'title' => 'Open Door Reborn', 'own_writers' => 1 ), array( 'id' => $fu ) );
$line = function ( $code, $title, $iswc = '', $isrc = '', $amount = 0 ) { return array( 'code' => $code, 'title' => $title, 'iswc' => $iswc, 'isrc' => $isrc, 'amount' => $amount, 'quarter' => 'works' ); };
$GLOBALS['opts']['songpress_mlc_works'] = array();
Songpress_Reconcile::keep_mlc( array(
	$line( 'RL1AAA', 'RIVER LIGHTS', 'T1110000001', '', 1 ), // the ISWC of River Lights is on two other songs too
	$line( 'PM1AAA', 'PAPER MOONS', 'T1110000001', '', 9 ),
	$line( 'CR1AAA', 'CEDAR ROAD', 'T1110000001', '', 2 ),
	$line( 'XX1AAA', 'NOBODY KNOWS IT', 'T1110000001' ),
	$line( 'QH1AAA', 'QUIET HARBOR' ),
	$line( 'QH2BBB', 'HARBOR HYMNS (LIVE)', 'T1110000004', '', 5 ), // an Other title, spelled a little differently
	$line( 'QH3CCC', 'QUIET HARBOR LIGHTS', 'T1110000004' ), // saved on the song, another title
	$line( 'WS1AAA', 'WINTER SONG (BE STILL)' ),
	$line( 'WS2BBB', 'WINTER SONG (CHRISTMAS)' ),
	$line( 'WT0AAA', 'WAITING', 'T1110000005' ),
	$line( 'WT1BBB', 'WAITING', 'T1110000005' ),
	$line( 'OD1AAA', 'OPEN DOOR', 'T1110000007' ),
	$line( 'OD2BBB', 'OPEN DOOR (PORCH SESSION)', '', 'QZMLC2600001' ),
	$line( 'OD3CCC', 'OPEN DOOR', 'T9990000009' ), // the title alone
	$line( 'OD9UUU', 'OPEN DOOR REBORN', 'T1110000008' ),
) );
$m  = Songpress_Reconcile::mlc_issues();
$mg = array();
foreach ( $m['merge'] as $g ) { $mg[] = implode( ' ', array_column( $g['codes'], 0 ) ); }
sort( $mg );
check( 'mlc: merged only when saved on one song under its titles, or the title and a number match', $mg, array( 'OD1AAA OD2BBB', 'QH1AAA QH2BBB' ) );
check( 'mlc: different songs under one ISWC are apart, each with what its ISWC is', array_map( function ( $g ) { return array( $g['iswc'], array_map( function ( $c ) { return trim( $c['code'] . ' ' . $c['state'] . ' ' . $c['want'] ); }, $g['codes'] ) ); }, $m['apart'] ), array( array( 'T1110000001', array( 'RL1AAA right', 'PM1AAA wrong T1110000002', 'CR1AAA wrong' ) ) ) );
check( 'mlc: a code two songs hold is for a person', array_map( function ( $h ) { return array( $h['code'], $h['works'] ); }, $m['held'] ), array( array( 'WT0AAA', array( '0305 Waiting', '0306 Waiting' ) ) ) );
$ck = array_map( function ( $x ) { return $x['code'] . ' ' . $x['why']; }, $m['check'] );
sort( $ck );
check( 'mlc: what may be the same song is listed to check', $ck, array( 'OD3CCC unsaved', 'QH3CCC title', 'WS2BBB title', 'WT1BBB several', 'XX1AAA iswc' ) );
check( 'mlc: the ISWC to correct is the song\'s own', array_map( function ( $f ) { return $f['code'] . ' ' . $f['want']; }, $m['fix'] ), array( 'QH1AAA T1110000004' ) );
$msg = Songpress_Reconcile::mlc_message( $m );
check( 'mlc: the message says so, and leaves out what is not settled', array(
	false !== strpos( $msg, "please do not merge them; only the ISWC is wrong):\n\nISWC T-111.000.000-1 is on:\n- RL1AAA \"RIVER LIGHTS\": correct, please leave it\n- PM1AAA \"PAPER MOONS\": ISWC should be T-111.000.000-2\n- CR1AAA \"CEDAR ROAD\": this is not its ISWC, please take it off\n" ),
	preg_match( '/Merge: (RL1|PM1|CR1|WT|OD9)/', $msg ),
	preg_match( '/WT0AAA|WT1BBB|OD3CCC|QH3CCC|XX1AAA/', $msg ),
), array( true, 0, 0 ) );
$hm = new ReflectionMethod( 'Songpress_Reconcile', 'mlc_html' );
$hm->setAccessible( true );
$pg = $hm->invoke( null );
check( 'mlc: the page shows each list', array( substr_count( $pg, '<table' ), false !== strpos( $pg, 'Different songs under one ISWC' ), false !== strpos( $pg, '0305 Waiting, 0306 Waiting' ), false !== strpos( $pg, 'Check these yourself' ) ), array( 4, true, true, true ) );
