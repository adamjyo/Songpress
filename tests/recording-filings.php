<?php
// Where each recording stands at SoundExchange, by ISRC. Run by tests/versions.php, which has the stand-ins it needs.
if ( ! function_exists( 'selected' ) ) { function selected( $a, $b, $e = true ) { return (string) $a === (string) $b ? ' selected' : ''; } }
foreach ( array( 'families', 'songs', 'identifiers', 'registrations', 'recording_filings', 'history', 'credits', 'earnings', 'person_earnings' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
$sx = 'Songpress_SoundExchange';
$sx_put = function ( $no, $ver, $isrc, $d = array() ) use ( $wpdb ) {
	$fam = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_families WHERE family_no = $no" );
	if ( ! $fam ) { $wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) ); $fam = (int) $wpdb->insert_id; }
	$wpdb->insert( 'wp_songpress_songs', $d + array( 'family_id' => $fam, 'version_no' => $ver, 'serial' => Songpress_Serial::format( $no, $ver ), 'title' => "Work $no", 'release_title' => '', 'artist' => 'The Testers', 'revision' => 0, 'updated_at' => '2020-01-01 00:00:00' ) );
	$id = (int) $wpdb->insert_id;
	foreach ( (array) $isrc as $c ) { $wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $id, 'kind' => 'isrc', 'value' => $c ) ); }
	return $id;
};
$sx_n   = function () use ( $wpdb ) { return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_recording_filings' ); };
$sx_all = function () use ( $sx ) { return array_map( function ( $r ) { return $r['serial'] . ' ' . $r['isrc'] . ' ' . $r['state']; }, $sx::recordings() ); };
$today  = substr( current_time( 'Y-m-d' ), 0, 10 );
$old    = gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) - 40 * 86400 );

$r1 = $sx_put( 1, 0, array() );
$v1 = $sx_put( 1, 1, 'QZ-SXA-26-00001', array( 'release_date' => '2020-01-02', 'release_title' => 'Work One (Live)' ) );
$v2 = $sx_put( 1, 2, array( 'qzsxa2600002', 'QZSXA2600003' ), array( 'release_date' => '2020-02-02' ) );
$v3 = $sx_put( 2, 1, array(), array( 'release_date' => '2020-03-02' ) ); // released, no ISRC
$v4 = $sx_put( 2, 2, 'QZSXA2600004', array( 'archived_at' => '2026-03-03 00:00:00' ) ); // archived
$v5 = $sx_put( 3, 1, 'QZ SXA 26 00001' ); // the same ISRC again
$sx_before = $wpdb->get_results( 'SELECT * FROM wp_songpress_songs' );

check( 'soundexchange: one line per ISRC, not per song; a repeated ISRC once, archived versions left out', $sx_all(), array( '0001-01 QZSXA2600001 none', '0001-02 QZSXA2600002 none', '0001-02 QZSXA2600003 none' ) );
check( 'soundexchange: a line shows the release title when there is one', array( $sx::recordings()[0]['title'], $sx::recordings()[1]['title'], $sx::recordings()[0]['id'] ), array( 'Work One (Live)', 'Work 1', $v1 ) );
check( 'soundexchange: a released version with no ISRC is named, an original is not', $sx::no_isrc(), array( array( $v3, '0002-01', 'Work 2' ) ) );
check( 'soundexchange: nothing is written until something is marked', $sx_n(), 0 );

$sx::set( 'qz-sxa-26-00001', 'progress' );
check( 'soundexchange: started with no day is started today', array( $sx::status( 'QZSXA2600001' )['state'], $sx::status( 'QZ-SXA-26-00001' )['started'], $sx::status( 'QZSXA2600001' )['days'] ), array( 'progress', $today, 0 ) );
$sx::set( 'QZSXA2600001', 'progress', array( 'started' => $old, 'ref' => ' SX-77 ', 'note' => 'asked again' ) );
$s = $sx::status( 'QZSXA2600001' );
check( 'soundexchange: the day, reference and note are kept, and the days counted', array( $s['started'], $s['days'], $s['ref'], $s['note'], $sx::color( $s['state'] ), $sx::words( $s ) ), array( $old, 40, 'SX-77', 'asked again', 'gold', 'In progress 40d' ) );
$sx::set( 'QZSXA2600001', 'filed', array( 'filed' => '2026-12-01' ) );
$s = $sx::status( 'QZSXA2600001' );
check( 'soundexchange: registered keeps when it was started, the reference and the note', array( $s['state'], $s['started'], $s['filed'], $s['ref'], $s['note'], $s['days'], $sx::color( 'filed' ), $sx::words( $s ) ), array( 'filed', $old, '2026-12-01', 'SX-77', 'asked again', null, 'green', 'Registered 2026-12-01' ) );
$sx::set( 'QZSXA2600002', 'filed' );
check( 'soundexchange: registered with no day known stays without one', array( $sx::status( 'QZSXA2600002' )['filed'], $sx::words( $sx::status( 'QZSXA2600002' ) ) ), array( '', 'Registered' ) );
check( 'soundexchange: a day that is no day is not kept', array( $sx::set( 'QZSXA2600002', 'filed', array( 'filed' => '2026-02-31' ) ), $sx::status( 'QZSXA2600002' )['filed'] ), array( true, '' ) );
check( 'soundexchange: no ISRC, or a state that does not exist, changes nothing', array( $sx::set( ' - ', 'filed' ), $sx::set( 'QZSXA2600003', 'paid' ), $sx_n() ), array( false, false, 2 ) );
check( 'soundexchange: the counts are by recording', $sx::counts(), array( 'none' => 1, 'progress' => 0, 'filed' => 2 ) );
check( 'soundexchange: each version of a song has its own status; the song\'s own registrations are not touched', array( $sx::status( 'QZSXA2600003' )['state'], (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_registrations' ) ), array( 'none', 0 ) );
$sx::set( 'QZSXA2600002', 'none' );
$sx::set( 'QZSXA2600001', 'none' );
$s = $sx::status( 'QZSXA2600001' );
check( 'soundexchange: back to not filed clears the days; the line goes when nothing else is written on it', array( $sx_n(), $s['state'], $s['started'], $s['filed'], $s['ref'] ), array( 1, 'none', '', '', 'SX-77' ) );

// several at once
check( 'soundexchange: several at once, however typed; an ISRC no work has is left out', array( $sx::set_many( array( 'QZ-SXA-26-00001', 'QZSXA2600001', 'QZSXA2600002', 'QZNOPE2600009' ), 'filed', '2026-11-05' ), $sx::status( 'QZSXA2600001' )['filed'], $sx::status( 'QZSXA2600001' )['ref'], $sx::status( 'QZSXA2600002' )['filed'], $sx_n() ), array( 2, '2026-11-05', 'SX-77', '2026-11-05', 2 ) );
$sx::set_many( array( 'QZSXA2600001', 'QZSXA2600003' ), 'filed' );
check( 'soundexchange: marking again with no day keeps the day already there', array( $sx::status( 'QZSXA2600001' )['filed'], $sx::status( 'QZSXA2600003' )['filed'] ), array( '2026-11-05', '' ) );
$sx::set_many( array( 'QZSXA2600003' ), 'progress', $old );
check( 'soundexchange: in progress takes the day as the day it was started', array( $sx::status( 'QZSXA2600003' )['started'], $sx::status( 'QZSXA2600003' )['filed'] ), array( $old, '' ) );

// the status follows the ISRC
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = $v2 AND value = 'qzsxa2600002'" );
$last = $sx::recordings();
$last = end( $last );
check( 'soundexchange: a filing whose ISRC no work has is still listed, on its own, and not counted', array( $last['isrc'], $last['id'], $sx::counts()['filed'] ), array( 'QZSXA2600002', 0, 1 ) );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $v3, 'kind' => 'isrc', 'value' => 'QZ-SXA-26-00002' ) );
check( 'soundexchange: moved to another version, the ISRC brings its status with it', array( $sx_all()[2], $sx::no_isrc() ), array( '0002-01 QZSXA2600002 filed', array() ) );
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = $v3" );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $v2, 'kind' => 'isrc', 'value' => 'qzsxa2600002' ) );

// the buttons
$sx_go = function ( $h, $post ) use ( $sx ) {
	$_POST = $post;
	try { $sx::$h(); } catch ( SP_Went $e ) { $_POST = array(); return rawurldecode( rawurldecode( $e->getMessage() ) ); }
	return '';
};
$went = $sx_go( 'handle_save', array( 'isrc' => 'QZSXA2600003', 'state' => 'filed', 'started' => $old, 'filed' => '', 'ref' => 'R1', 'note' => '', 'sx' => 'progress' ) );
$s    = $sx::status( 'QZSXA2600003' );
check( 'soundexchange, Save: registered without a date does not take the day it was started as the day it was registered', array( $s['state'], $s['started'], $s['filed'], $s['ref'] ), array( 'filed', $old, '', 'R1' ) );
check( 'soundexchange, Save: back to the same list, saying what was saved', array( false !== strpos( $went, 'rf=soundex' ), false !== strpos( $went, 'sx=progress' ), false !== strpos( $went, 'QZSXA2600003 saved: Registered.' ) ), array( true, true, true ) );
$sx_go( 'handle_save', array( 'isrc' => 'QZSXA2600001', 'state' => 'filed', 'started' => '', 'filed' => '', 'ref' => '', 'note' => '' ) );
$s = $sx::status( 'QZSXA2600001' );
check( 'soundexchange, Save: what is emptied on the form is emptied', array( $s['state'], $s['started'], $s['filed'], $s['ref'], $s['note'] ), array( 'filed', '', '', '', '' ) );
$n0 = $sx_n();
$w1 = $sx_go( 'handle_save', array( 'isrc' => 'QZNOPE2600009', 'state' => 'filed' ) );
$w2 = $sx_go( 'handle_bulk', array( 'state' => 'filed' ) );
$w3 = $sx_go( 'handle_bulk', array( 'codes' => array( 'QZSXA2600001' ), 'state' => 'x' ) );
check( 'soundexchange: an ISRC no work has, nothing ticked, or no such state: nothing changes and it says so', array( $sx_n(), false !== strpos( $w1, 'Nothing was changed' ), false !== strpos( $w2, 'tick the recordings first' ), false !== strpos( $w3, 'Nothing was changed' ) ), array( $n0, true, true, true ) );
$w = $sx_go( 'handle_bulk', array( 'codes' => array( 'QZSXA2600001', 'QZSXA2600002' ), 'state' => 'progress', 'date' => $old ) );
check( 'soundexchange, Mark: the ticked ones are marked and counted', array( false !== strpos( $w, '2 recordings marked: In progress.' ), $sx::counts() ), array( true, array( 'none' => 0, 'progress' => 2, 'filed' => 1 ) ) );

// the screens
$_GET = array( 'sx' => 'progress' );
$h    = $sx::render();
check( 'soundexchange, the list: only the ones in progress, each with a tick box', array( substr_count( $h, 'name="codes[]"' ), false !== strpos( $h, 'QZSXA2600001' ), false !== strpos( $h, 'QZSXA2600003' ) ), array( 2, true, false ) );
$_GET = array( 'isrc' => 'qz-sxa-26-00003' );
$h    = $sx::render();
check( 'soundexchange, the list: one ISRC opens its own line', array( false !== strpos( $h, 'value="QZSXA2600003"' ), false !== strpos( $h, 'QZSXA2600001' ), false !== strpos( $h, '<details class="spr-row" open>' ) ), array( true, false, true ) );
$_GET = array();
$h    = $sx::editor_field( Songpress_Songs::identifiers( $v2 ) );
check( 'soundexchange, beside the ISRC on a version: one badge for each of its ISRCs', array( substr_count( $h, 'class="spr-chip' ), false !== strpos( $h, 'QZSXA2600002 In progress 40d' ), false !== strpos( $h, 'QZSXA2600003 Registered' ) ), array( 2, true, true ) );
check( 'soundexchange, beside the ISRC: with no ISRC yet it says so', false !== strpos( $sx::editor_field( array() ), 'Needs an ISRC first' ), true );

// what must not change
check( 'soundexchange: no work was changed by any of this', array( $wpdb->get_results( 'SELECT * FROM wp_songpress_songs' ) == $sx_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_history' ) ), array( true, 0 ) );
check( 'soundexchange: no money was written', array( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_earnings' ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_person_earnings' ) ), array( 0, 0 ) );
check( 'soundexchange: its table is backed up and can be downloaded', array( in_array( 'recording_filings', Songpress_Install::table_names(), true ), false !== strpos( Songpress_Uploads::sql( 'soundexchange' ), 'wp_songpress_recording_filings' ) ), array( true, true ) );
