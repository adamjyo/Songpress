<?php
// SoundExchange's catalog file loaded into the SoundExchange list. Run by tests/versions.php, after recording-filings.php. Made-up rows only.
foreach ( array( 'families', 'songs', 'identifiers', 'registrations', 'recording_filings', 'history', 'earnings', 'person_earnings' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
$cat  = 'Songpress_SoundexCatalog';
$chd  = "\xEF\xBB\xBF" . 'Artist,Track Title,ISRC,SXID,Effective %,Hold,Registrant,Payee ID#,Association Type' . "\r\n";
$cln  = function ( $isrc, $sxid, $title = 'A Song', $hold = 'No', $type = 'Rights Owner' ) { return "\"The Testers\",\"$title\",$isrc,$sxid,100.0,$hold,Made Up Records,5550001234,$type\r\n"; };
$c0   = $sx_put( 1, 0, array() );
$c1   = $sx_put( 1, 1, 'QZ-SXB-26-00001' );
$c2   = $sx_put( 1, 2, 'QZSXB2600002' );
$c3   = $sx_put( 2, 1, 'QZSXB2600003' );
$c4   = $sx_put( 2, 2, 'QZSXB2600004' );
$c5   = $sx_put( 3, 1, 'QZSXB2600005' );
$c6   = $sx_put( 3, 2, 'QZSXB2600006', array( 'archived_at' => '2026-03-03 00:00:00' ) );
$c7   = $sx_put( 4, 1, 'QZSXB2600007' );
$cw   = $wpdb->get_results( 'SELECT * FROM wp_songpress_songs' );
$sx::set( 'QZSXB2600002', 'progress', array( 'started' => $old, 'note' => 'sent by mail' ) );
$sx::set( 'QZSXB2600003', 'filed', array( 'filed' => '2026-05-04', 'ref' => 'MINE-1', 'note' => 'mine' ) );
$sx::set( 'QZSXB2600004', 'filed', array( 'filed' => '2026-05-05' ) );
$sx::set( 'QZSXB2600007', 'none', array( 'ref' => 'KEEP-7', 'note' => 'ask first' ) );
$text = $chd . $cln( 'QZSXB2600001', 'SX1AAA', 'Tide, Part ""One""' ) . $cln( 'qz-sxb-26-00002', 'SX2AAA' ) . $cln( 'QZSXB2600003', 'SX3AAA' ) . $cln( 'QZSXB2600004', 'SX4AAA' ) . $cln( 'QZSXB2600006', 'SX6AAA' ) . $cln( 'QZSXB2600007', 'SX7AAA' ) . $cln( 'QZSXB2600099', 'SX9AAA', '<b>Lost</b> Song', 'Yes' )
	. $cln( 'QZSXB2600001', 'SXAGAIN' ) . $cln( 'QZSXB', 'SX0' ) . $cln( 'QZSXB2600005', 'SX5AAA', 'A Song', 'No', 'Featured Artist' );

$got = $cat::read( $text );
check( 'soundexchange file: read by its headings, an ISRC in any form, a repeat once, titles with commas and quotes whole', array( array_keys( $got['rows'] ), $got['rows']['QZSXB2600001'], $got['lines'] ), array( array( 'QZSXB2600001', 'QZSXB2600002', 'QZSXB2600003', 'QZSXB2600004', 'QZSXB2600006', 'QZSXB2600007', 'QZSXB2600099' ), array( 'SX1AAA', 'Tide, Part "One"', 'The Testers', 0 ), 10 ) );
check( 'soundexchange file: a line that is not a rights owner\'s, and one with no whole ISRC, are left out and counted', array( $got['other'], $got['bad'], isset( $got['rows']['QZSXB2600005'] ) ), array( 1, 1, false ) );
check( 'soundexchange file: the payee number and the registrant are not kept', array( strpos( serialize( $got ), '5550001234' ), strpos( serialize( $got ), 'Made Up Records' ) ), array( false, false ) );
check( 'soundexchange file: another file, a spreadsheet or an empty one is turned away in words', array( is_string( $cat::read( "Song Title,Amount\nA,1\n" ) ), false !== strpos( $cat::read( "PK\x03\x04zip" ), 'CSV' ), is_string( $cat::read( '' ) ), is_string( $cat::read( $chd ) ) ), array( true, true, true, true ) );
check( 'soundexchange file: saved in the old Windows letters it is still read', $cat::read( "ISRC,SXID,Track Title\nQZSXB2600001,SX1,Caf\xE9\n" )['rows']['QZSXB2600001'][1], 'Café' );

$cmp = $cat::compare( $got['rows'] );
check( 'soundexchange file: what it would do, each recording in one place', $cmp, array( 'mark' => array( 'QZSXB2600001', 'QZSXB2600007' ), 'number' => array( 'QZSXB2600004' ), 'progress' => array( 'QZSXB2600002' ), 'same' => array( 'QZSXB2600003' ), 'archived' => array( 'QZSXB2600006' ), 'missing' => array( 'QZSXB2600099' ), 'rest' => 1 ) );
$had = $wpdb->get_results( 'SELECT * FROM wp_songpress_recording_filings ORDER BY isrc' );
set_transient( 'songpress_sxcat_' . get_current_user_id(), $got );
$_GET = array( 'sxfile' => '1' );
$h    = $sx::render();
check( 'soundexchange file, shown first: the counts, the ISRC on no work with its title, and the one on hold', array( false !== strpos( $h, '7 recordings in this file' ), false !== strpos( $h, '<b>2</b> on your works, not filed here yet' ), false !== strpos( $h, 'On no work in SongPress' ), false !== strpos( $h, 'QZSXB2600099' ), false !== strpos( $h, 'On hold at SoundExchange' ) ), array( true, true, true, true, true ) );
check( 'soundexchange file, shown first: it says whose side it is, and a title cannot carry markup', array( false !== strpos( $h, 'The featured artist registers separately' ), strpos( $h, '<b>Lost' ) ), array( true, false ) );
check( 'soundexchange file, shown first: nothing is written yet', $wpdb->get_results( 'SELECT * FROM wp_songpress_recording_filings ORDER BY isrc' ) == $had, true );
$_GET = array();

$cat_go = function ( $h, $post ) use ( $cat ) {
	$_POST = $post;
	try { $cat::$h(); } catch ( SP_Went $e ) { $_POST = array(); return rawurldecode( rawurldecode( $e->getMessage() ) ); }
	return '';
};
$went = $cat_go( 'handle_apply', array( 'sx' => 'none' ) );
$s    = $sx::status( 'QZSXB2600001' );
check( 'soundexchange file, Update: a match is Registered with its SXID, and no made-up day', array( $s['state'], $s['ref'], $s['filed'], $s['started'] ), array( 'filed', 'SX1AAA', '', '' ) );
$s = $sx::status( 'QZSXB2600003' );
check( 'soundexchange file, Update: a reference, day and note of your own stay', array( $s['state'], $s['ref'], $s['filed'], $s['note'] ), array( 'filed', 'MINE-1', '2026-05-04', 'mine' ) );
$s = $sx::status( 'QZSXB2600004' );
check( 'soundexchange file, Update: registered with no reference gets the SXID and keeps its day', array( $s['ref'], $s['filed'] ), array( 'SX4AAA', '2026-05-05' ) );
$s = $sx::status( 'QZSXB2600007' );
check( 'soundexchange file, Update: a reference and note written before it was filed stay', array( $s['state'], $s['ref'], $s['note'] ), array( 'filed', 'KEEP-7', 'ask first' ) );
$s = $sx::status( 'QZSXB2600002' );
check( 'soundexchange file, Update: In progress stays In progress unless asked', array( $s['state'], $s['started'], $s['ref'], $s['note'] ), array( 'progress', $old, '', 'sent by mail' ) );
check( 'soundexchange file, Update: a recording not in the file, on an archived work or on no work is not written', array( $sx::status( 'QZSXB2600005' )['state'], $sx::status( 'QZSXB2600006' )['state'], $sx::status( 'QZSXB2600099' )['state'], $sx_n() ), array( 'none', 'none', 'none', 5 ) );
check( 'soundexchange file, Update: it says what it did, on the Registered list', array( false !== strpos( $went, '2 recordings marked: Registered. 1 more got its SXID.' ), false !== strpos( $went, 'sx=filed' ), strpos( $went, 'sxfile' ) ), array( true, true, false ) );
$n0 = $wpdb->get_results( 'SELECT * FROM wp_songpress_recording_filings ORDER BY isrc' );
check( 'soundexchange file, Update: pressed again, the file is gone and nothing changes', array( false !== strpos( $cat_go( 'handle_apply', array() ), 'no longer held' ), $wpdb->get_results( 'SELECT * FROM wp_songpress_recording_filings ORDER BY isrc' ) == $n0 ), array( true, true ) );
check( 'soundexchange file: loaded a second time there is nothing left but the one in progress', array( $cat::compare( $got['rows'] )['mark'], $cat::compare( $got['rows'] )['number'], $cat::compare( $got['rows'] )['progress'] ), array( array(), array(), array( 'QZSXB2600002' ) ) );
set_transient( 'songpress_sxcat_' . get_current_user_id(), $got );
$cat_go( 'handle_apply', array( 'progress' => '1' ) );
$s = $sx::status( 'QZSXB2600002' );
check( 'soundexchange file, Update: with the box ticked In progress becomes Registered, keeping its start day and note', array( $s['state'], $s['started'], $s['ref'], $s['note'] ), array( 'filed', $old, 'SX2AAA', 'sent by mail' ) );
check( 'soundexchange file, choosing: no file sent says so', false !== strpos( $cat_go( 'handle_file', array() ), 'No file was received' ), true );
check( 'soundexchange file: no work, registration or money was changed', array( $wpdb->get_results( 'SELECT * FROM wp_songpress_songs' ) == $cw, (int) $wpdb->get_var( 'SELECT (SELECT COUNT(*) FROM wp_songpress_registrations) + (SELECT COUNT(*) FROM wp_songpress_history) + (SELECT COUNT(*) FROM wp_songpress_earnings) + (SELECT COUNT(*) FROM wp_songpress_person_earnings)' ) ), array( true, 0 ) );
