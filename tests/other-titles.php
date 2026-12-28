<?php
// A version's own release title goes into its original's Other titles (0.72.351). Run by tests/versions.php, which has the stand-ins it needs.
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $h, $a = array() ) { return $GLOBALS['sp_cron'][ $h ][ json_encode( $a ) ] ?? false; }
	function wp_schedule_single_event( $t, $h, $a = array() ) { $GLOBALS['sp_cron'][ $h ][ json_encode( $a ) ] = $t; return true; }
	function wp_clear_scheduled_hook( $h, $a = array() ) { unset( $GLOBALS['sp_cron'][ $h ][ json_encode( $a ) ] ); return 1; }
}
foreach ( array( 'families', 'songs', 'credits', 'history', 'identifiers', 'lyric_versions', 'earnings', 'person_earnings', 'stats', 'links' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$ot_put = function ( $no, $ver, $d ) use ( $wpdb ) {
	$fam = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_families WHERE family_no = $no" );
	if ( ! $fam ) { $wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) ); $fam = (int) $wpdb->insert_id; }
	$wpdb->insert( 'wp_songpress_songs', $d + array( 'family_id' => $fam, 'version_no' => $ver, 'serial' => Songpress_Serial::format( $no, $ver ), 'title' => "Work $no", 'alt_titles' => '', 'release_title' => '', 'revision' => 0, 'updated_at' => '2020-01-01 00:00:00', 'share_token' => "ot{$no}x{$ver}" ) );
	return (int) $wpdb->insert_id;
};
$ot_alt   = function ( $id ) { return (string) Songpress_Songs::get( $id )->alt_titles; };
$ot_count = function () { return count( $GLOBALS['sp_cron'][ Songpress_OtherTitles::HOOK ] ?? array() ); };
$ot_run   = function () { // the minute passes: every job that is due runs once
	$jobs = $GLOBALS['sp_cron'][ Songpress_OtherTitles::HOOK ] ?? array();
	$GLOBALS['sp_cron'][ Songpress_OtherTitles::HOOK ] = array();
	foreach ( array_keys( $jobs ) as $a ) { Songpress_OtherTitles::settle( ...json_decode( $a, true ) ); }
};
$ot_dump  = function () use ( $wpdb ) { return md5( serialize( array( $wpdb->get_results( 'SELECT * FROM wp_songpress_songs ORDER BY id' ), $wpdb->get_results( 'SELECT * FROM wp_songpress_history ORDER BY id' ) ) ) ); };
$GLOBALS['sp_cron'] = array();

// which titles are missing
$m = array( 'Songpress_OtherTitles', 'missing' );
check( 'other titles: a title that differs is missing, one that is there is not', array( $m( 'Home', '', array( 'Home Again' ) ), $m( 'Home', "Homeward\nHome Again", array( 'Home Again' ) ), $m( 'Home', '', array( 'Home' ) ) ), array( array( 'Home Again' ), array(), array() ) );
check( 'other titles: capitals and extra spaces are no difference', array( $m( 'The Long Road', ' old ROAD ', array( ' the  long ROAD', "Old\u{00A0}Road", 'New Road', 'new  road ' ) ), $m( 'Été', '', array( 'ÉTÉ' ) ) ), array( array( 'New Road' ), array() ) );
check( 'other titles: anything else is a difference', $m( 'Home', '', array( 'Home (Live)', 'Home!', 'Дом', '' , '  ' ) ), array( 'Home (Live)', 'Home!', 'Дом' ) );
check( 'other titles: titles kept on one line with ; or | count as there, and so does a title with one in it', array( $m( 'A', 'B; C | D', array( 'c', 'd', 'E' ) ), $m( 'A', 'Stop | Go', array( 'stop | go' ) ) ), array( array( 'E' ), array() ) );

// typing a release title: the page saves as you type, and only the finished title goes in
$r = $ot_put( 1, 0, array( 'title' => 'Harbor', 'alt_titles' => "Harbour\r\nBy the Harbor  \n" ) );
$v = $ot_put( 1, 1, array( 'title' => 'Harbor' ) );
$w = $ot_put( 1, 2, array( 'title' => 'Harbor' ) );
foreach ( array( 'Har', 'Harbor Li', 'Harbor Lights' ) as $x ) { Songpress_Songs::update( $v, array( 'release_title' => $x ) ); }
check( 'other titles: nothing is added while it is being typed', array( $ot_alt( $r ), $ot_count() ), array( "Harbour\r\nBy the Harbor  \n", 1 ) );
$ot_run();
check( 'other titles: the finished title is added on a line of its own, below what was typed there', $ot_alt( $r ), "Harbour\r\nBy the Harbor\nHarbor Lights" );
check( 'other titles: a page of the original left open cannot save over it; the version is not touched by it', array( (int) Songpress_Songs::get( $r )->revision, (int) Songpress_Songs::get( $v )->revision, $ot_alt( $v ) ), array( 1, 3, '' ) );
$hs = array_map( array( 'Songpress_History', 'describe' ), Songpress_History::for_song( $r ) );
check( 'other titles: the original\'s history says what was added and from where', $hs, array( 'Added to Other titles from its versions: Harbor Lights (0001-01)' ) );
Songpress_Songs::update( $w, array( 'release_title' => 'harbor  LIGHTS' ) );
$ot_run();
check( 'other titles: the same title on another version is not added twice', $ot_alt( $r ), "Harbour\r\nBy the Harbor\nHarbor Lights" );

// taken out by hand, it stays out until a release title changes; an old title is never removed
Songpress_Songs::update( $r, array( 'alt_titles' => 'Harbour' ) );
Songpress_Songs::update( $v, array( 'release_title' => 'Harbor Lights', 'album' => 'Shoreline' ) );
$ot_run();
check( 'other titles: a title taken out by hand is not put back by a save that does not change it', array( $ot_alt( $r ), $ot_count() ), array( 'Harbour', 0 ) );
$wpdb->query( "UPDATE wp_songpress_songs SET updated_at = '2020-01-01 00:00:00'" );
Songpress_Songs::update( $v, array( 'release_title' => 'Lights' ) ); $ot_run();
Songpress_Songs::update( $v, array( 'release_title' => 'Night Lights' ) ); $ot_run();
Songpress_Songs::update( $v, array( 'release_title' => '' ) ); $ot_run();
check( 'other titles: a changed release title adds the new one and keeps the old one; an emptied one changes nothing', $ot_alt( $r ), "Harbour\nLights\nNight Lights" );

// the original's page: up to date when it opens, and not changed under someone's hands
Songpress_Songs::update( $v, array( 'release_title' => 'Moonlight' ) );
Songpress_OtherTitles::opened( $r );
check( 'other titles: opening the original shows a title typed a moment ago', array( $ot_alt( $r ), $ot_count() ), array( "Harbour\nLights\nNight Lights\nMoonlight", 0 ) );
Songpress_Songs::update( $v, array( 'release_title' => 'Moonlight Mile' ) );
$ot_run();
check( 'other titles: while the original is open the title waits, and is not lost', array( $ot_alt( $r ), $ot_count() ), array( "Harbour\nLights\nNight Lights\nMoonlight", 1 ) );
delete_transient( 'songpress_ot_open_' . $r );
$ot_run();
check( 'other titles: then it goes in', $ot_alt( $r ), "Harbour\nLights\nNight Lights\nMoonlight\nMoonlight Mile" );
$wpdb->update( 'wp_songpress_songs', array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $r ) );
Songpress_Songs::update( $v, array( 'release_title' => 'Tide' ) );
$ot_run();
check( 'other titles: an original saved in the last half hour counts as open too', array( false === strpos( $ot_alt( $r ), 'Tide' ), $ot_count() ), array( true, 1 ) );
Songpress_OtherTitles::opened( $v );
check( 'other titles: opening a version does nothing', array( false === strpos( $ot_alt( $r ), 'Tide' ), $ot_count() ), array( true, 1 ) );
$GLOBALS['sp_cron'] = array();

// versions that hold the original's Other titles keep up with it, so what is typed on the original later still reaches them
$r9 = $ot_put( 9, 0, array( 'title' => 'Marble', 'alt_titles' => 'Marbles' ) );
$v9 = $ot_put( 9, 1, array( 'title' => 'Marble', 'alt_titles' => 'Marbles' ) );
$w9 = $ot_put( 9, 2, array( 'title' => 'Marble', 'alt_titles' => 'Its own' ) );
Songpress_Songs::update( $v9, array( 'release_title' => 'Marble Hall' ) );
$ot_run();
check( 'other titles: a version that shows the original\'s Other titles shows the added one, its own list stays, and its open page can still save', array( $ot_alt( $v9 ), $ot_alt( $w9 ), (int) Songpress_Songs::get( $v9 )->revision ), array( "Marbles\nMarble Hall", 'Its own', 1 ) );
Songpress_Songs::update( $r9, array( 'alt_titles' => "Marbles\nMarble Hall\nTyped later" ) );
Songpress_Songs::sync_shared( $r9 );
check( 'other titles: what is typed on the original afterwards still reaches that version', $ot_alt( $v9 ), "Marbles\nMarble Hall\nTyped later" );

// the work's title changes: a version still released under the old one now differs
$r2 = $ot_put( 2, 0, array( 'title' => 'Ember' ) );
$v2 = $ot_put( 2, 1, array( 'title' => 'Ember', 'release_title' => 'Ember' ) );
Songpress_Songs::update( $r2, array( 'title' => 'Cinder' ) );
Songpress_OtherTitles::opened( $r2 );
check( 'other titles: a new work title leaves the old one, still on a release, in Other titles', $ot_alt( $r2 ), 'Ember' );

// ways in other than the release title box
$r3 = $ot_put( 3, 0, array( 'title' => 'Willow' ) );
$v3 = $ot_put( 3, 1, array( 'title' => 'Willow' ) );
$w3 = $ot_put( 3, 2, array( 'title' => 'Willow', 'release_title' => 'Willow Bend' ) );
Songpress_Songs::merge_into( $w3, $v3 );
$ot_run();
check( 'other titles: merged versions', $ot_alt( $r3 ), 'Willow Bend' );
$r4 = $ot_put( 4, 0, array( 'title' => 'Compass', 'release_title' => 'Compass Rose', 'album' => 'North' ) );
$v4 = $ot_put( 4, 1, array( 'title' => 'Compass' ) );
Songpress_Songs::clear_release( $r4 );
$ot_run();
check( 'other titles: release information moved off the original', array( $ot_alt( $r4 ), Songpress_Songs::get( $v4 )->release_title ), array( 'Compass Rose', 'Compass Rose' ) );
$r5 = $ot_put( 5, 0, array( 'title' => 'Lantern' ) );
$v5 = $ot_put( 6, 1, array( 'title' => 'Lantern', 'release_title' => 'Paper Lantern' ) );
Songpress_Songs::set_serial( $v5, '0005-01' );
$ot_run();
check( 'other titles: a version moved to another work', $ot_alt( $r5 ), 'Paper Lantern' );
$v7 = $ot_put( 7, 1, array( 'release_title' => 'No Original' ) );
Songpress_Songs::update( $v7, array( 'release_title' => 'Still None' ) );
$ot_run();
check( 'other titles: a version with no original is left alone', array( $ot_alt( $v7 ), $ot_count() ), array( '', 0 ) );

// two saves at once: what someone else wrote in between is kept
$r8 = $ot_put( 8, 0, array( 'title' => 'Orchard' ) );
$v8 = $ot_put( 8, 1, array( 'title' => 'Orchard', 'release_title' => 'Orchard Row' ) );
class Ot_Wpdb extends FakeWpdb { // someone saves the original between the read and the write
	public $from, $id, $n = 0;
	function __construct( $w, $id ) { $this->pdo = $w->pdo; $this->from = $w; $this->id = $id; }
	function update( $t, $d, $w ) { if ( isset( $d['alt_titles'] ) && ! $this->n++ ) { $this->pdo->exec( "UPDATE wp_songpress_songs SET alt_titles = 'Typed now', revision = revision + 1 WHERE id = {$this->id}" ); } return parent::update( $t, $d, $w ); }
}
$ot_real = $wpdb;
$wpdb = $GLOBALS['wpdb'] = new Ot_Wpdb( $ot_real, $r8 );
Songpress_OtherTitles::settle( $v8 );
$wpdb = $GLOBALS['wpdb'] = $ot_real;
check( 'other titles: something typed in the same moment is kept', $ot_alt( $r8 ), "Typed now\nOrchard Row" );

/* ---------- once, for the versions already in Works ---------- */
foreach ( array( 'families', 'songs', 'history' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_{$x}" ); }
unset( $GLOBALS['opts'][ Songpress_OtherTitles::OPTION ] );
$p0 = $ot_put( 11, 0, array( 'title' => 'River', 'alt_titles' => 'The River' ) );
$p1 = $ot_put( 11, 1, array( 'title' => 'River', 'release_title' => 'river' ) );
$p2 = $ot_put( 11, 2, array( 'title' => 'River', 'release_title' => 'River Song' ) );
$p3 = $ot_put( 11, 3, array( 'title' => 'River', 'release_title' => 'the  river' ) );
$q0 = $ot_put( 12, 0, array( 'title' => 'Meadow' ) );
$q1 = $ot_put( 12, 1, array( 'title' => 'Meadow', 'release_title' => 'Meadow' ) );
$s0 = $ot_put( 13, 0, array( 'title' => 'Sparrow' ) );
$s1 = $ot_put( 13, 1, array( 'title' => 'Sparrow', 'release_title' => 'River <Song>' ) );
$s2 = $ot_put( 13, 2, array( 'title' => 'Sparrow', 'release_title' => 'Meadow' ) );
$o1 = $ot_put( 14, 1, array( 'title' => 'Alone', 'release_title' => 'Alone Again' ) );
$was = $ot_dump();
$ot_tmp = $GLOBALS['sp_tmp'];
file_put_contents( $ot_tmp . '-file', 'x' );
$GLOBALS['sp_tmp'] = $ot_tmp . '-file/no';
$nob = @Songpress_OtherTitles::batch();
check( 'other titles, once: no backup, no change, and Health says so', array( $nob, $ot_dump() === $was, Songpress_OtherTitles::done(), (bool) get_transient( Songpress_OtherTitles::WAIT ), false !== strpos( Songpress_OtherTitles::report_html(), 'Not done yet' ) ), array( false, true, false, true, true ) );
unlink( $ot_tmp . '-file' );
$GLOBALS['sp_tmp'] = $ot_tmp;
delete_transient( Songpress_OtherTitles::WAIT );
$ot_n = 0;
while ( ! Songpress_OtherTitles::batch( 1 ) && ++$ot_n < 20 ) {} // a work at a time, over several page loads
$st = $GLOBALS['opts'][ Songpress_OtherTitles::OPTION ];
check( 'other titles, once: backed up, finished, counted', array( 0 === strpos( $st['backup'], 'backup-' ), $st['done'], $st['works'], $st['titles'] ), array( true, 1, 2, 3 ) );
check( 'other titles, once: only titles that differ are added, to the original', array( $ot_alt( $p0 ), $ot_alt( $q0 ), $ot_alt( $s0 ), $ot_alt( $p2 ), $ot_alt( $o1 ) ), array( "The River\nRiver Song", '', "River <Song>\nMeadow", '', '' ) );
check( 'other titles, once: a work with nothing to add is not touched', array( (int) Songpress_Songs::get( $q0 )->revision, (int) Songpress_Songs::get( $p1 )->revision, Songpress_History::for_song( $q0 ) ), array( 0, 0, array() ) );
$hl = Songpress_OtherTitles::report_html();
check( 'other titles, once: Health lists each work with what was added, the backup, and a title another work has too', array( substr_count( $hl, '<li>' ), false !== strpos( $hl, 'River Song' ), false !== strpos( $hl, 'River &lt;Song&gt;' ), false !== strpos( $hl, $st['backup'] ), substr_count( $hl, 'also a title of 0012' ), substr_count( $hl, 'also a title of' ) ), array( 2, true, true, true, 1, 1 ) );
$was = $ot_dump();
Songpress_Songs::update( $p0, array( 'alt_titles' => 'The River' ) );
check( 'other titles, once: it never runs again, so a title taken out stays out', array( Songpress_OtherTitles::batch(), $ot_alt( $p0 ) ), array( true, 'The River' ) );
unset( $GLOBALS['opts'][ Songpress_OtherTitles::OPTION ] );
$wpdb->query( 'DELETE FROM wp_songpress_songs' );
$bk = count( glob( $GLOBALS['sp_tmp'] . '/songpress-private/*.gz' ) ?: array() );
check( 'other titles, once: nothing to add, no backup, nothing on Health', array( Songpress_OtherTitles::batch(), Songpress_OtherTitles::done(), Songpress_OtherTitles::report_html(), count( glob( $GLOBALS['sp_tmp'] . '/songpress-private/*.gz' ) ?: array() ) === $bk ), array( true, true, '', true ) );

// through the page load: after the passes that make originals and move release titles
$l0 = $ot_put( 21, 0, array( 'title' => 'Late' ) );
$l1 = $ot_put( 21, 1, array( 'title' => 'Late', 'release_title' => 'Later' ) );
unset( $GLOBALS['opts'][ Songpress_OtherTitles::OPTION ] );
$keep = $GLOBALS['opts']['songpress_roots_made'];
$GLOBALS['opts']['songpress_roots_made'] = array( 'tried' => time() );
Songpress_Install::maybe_upgrade();
$w1 = $ot_alt( $l0 );
$GLOBALS['opts']['songpress_roots_made'] = $keep;
Songpress_Install::maybe_upgrade();
check( 'other titles, page load: waits for the originals, then runs', array( $w1, $ot_alt( $l0 ), Songpress_OtherTitles::done() ), array( '', 'Later', true ) );

// what reads Other titles
$k0 = $ot_put( 22, 0, array( 'title' => 'Copper', 'alt_titles' => "Later\nCopper Sky" ) );
list( , $tit ) = Songpress_Money::lookups();
check( 'other titles: a statement line with only a release title finds the work; a real title still wins', array( $tit['coppersky'], $tit['late'], Songpress_Money::title_fits( Songpress_Songs::get( $l0 ), 'LATER' ) ), array( $k0, $l0, true ) );
