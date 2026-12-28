<?php
// Released songs with nothing yet from MLC or ASCAP (Registrations, Nothing received yet). Run by tests/versions.php, which has the stand-ins it needs.
foreach ( array( 'families', 'songs', 'credits', 'history', 'identifiers', 'earnings', 'person_earnings', 'stats', 'links', 'registrations', 'statement_lines', 'profiles' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
$np_ids = array();
$np_put = function ( $no, $ver, $d ) use ( $wpdb, &$np_ids ) {
	$fam = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_families WHERE family_no = $no" );
	if ( ! $fam ) { $wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) ); $fam = (int) $wpdb->insert_id; }
	$wpdb->insert( 'wp_songpress_songs', $d + array( 'family_id' => $fam, 'version_no' => $ver, 'serial' => Songpress_Serial::format( $no, $ver ), 'title' => "Work $no", 'alt_titles' => '', 'release_title' => '', 'revision' => 0, 'updated_at' => '2020-01-01 00:00:00', 'share_token' => "np{$no}x{$ver}" ) );
	return $np_ids[ "$no-$ver" ] = (int) $wpdb->insert_id;
};
$np_song = function ( $no, $date, $d = array() ) use ( $np_put ) { // an original with one released version
	$np_put( $no, 0, $d );
	return $np_put( $no, 1, array( 'release_date' => $date ) + $d );
};
$np_earn = function ( $id, $q, $src, $a ) use ( $wpdb ) { $wpdb->insert( 'wp_songpress_earnings', array( 'song_id' => $id, 'quarter' => $q, 'src' => $src, 'amount' => $a ) ); };
$np_line = function ( $src, $q, $title, $a, $d = array() ) use ( $wpdb ) { $wpdb->insert( 'wp_songpress_statement_lines', $d + array( 'src' => $src, 'quarter' => $q, 'title' => $title, 'isrc' => '', 'iswc' => '', 'code' => '', 'amount' => $a, 'song_id' => 0, 'row_data' => '{}' ) ); };
$np_by   = function ( $id, $role, $name, $share = null ) use ( $wpdb ) { $wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $id, 'role' => $role, 'name' => $name, 'share' => $share, 'position' => 0 ) ); };
$np_state = function () {
	$o = array();
	Songpress_Songs::forget_credits();
	Songpress_Profiles::reset_cache();
	foreach ( Songpress_NotPaid::songs( Songpress_Registrations::works(), '2026-12-28' ) as $x ) {
		$o[ (int) $x->work->serial ] = $x->date . ' ' . implode( ' ', $x->state['mlc'] ) . '/' . implode( ' ', $x->state['ascap'] );
	}
	return $o;
};
$np_tables = array( 'songs', 'credits', 'identifiers', 'earnings', 'person_earnings', 'registrations', 'statement_lines', 'profiles', 'history' );
$np_dump  = function () use ( $wpdb, $np_tables ) { $o = array(); foreach ( $np_tables as $t ) { $o[] = $wpdb->get_results( "SELECT * FROM wp_songpress_$t ORDER BY id" ); } return md5( serialize( array( $o, $GLOBALS['opts'] ) ) ); };

check( 'not paid: the quarter a first payment is due', array( Songpress_NotPaid::quarter_after( '2026-02-10', 2 ), Songpress_NotPaid::quarter_after( '2025-12-31', 3 ), Songpress_NotPaid::quarter_after( '2024', 1 ), Songpress_NotPaid::quarter_after( '', 2 ), Songpress_NotPaid::quarter_after( 'soon', 2 ) ), array( '2026-Q3', '2026-Q3', '2025-Q1', '', '' ) );

$np_song( 1, '2024-03-01' );
check( 'not paid: with no statements loaded, nothing is called missing', $np_state(), array( 1 => '2024-03-01 unloaded /unloaded ' ) );
$np_line( 'mlc', '2023-Q1', 'Zz', 0.5 );
$np_earn( 0, '2026-Q3', 'mlc', 1 ); // the last MLC quarter loaded holds only a line that is no song here
$np_earn( 0, '2026-Q2', 'ascap', 1 );
$wpdb->insert( 'wp_songpress_statement_lines', array( 'src' => 'mlc', 'quarter' => 'works', 'title' => 'Work 1', 'amount' => 0 ) );
$np_l = Songpress_NotPaid::loaded(); ksort( $np_l );
check( 'not paid: the quarters loaded, works lists not among them', $np_l, array( 'ascap' => array( '2026-Q2', '2026-Q2' ), 'mlc' => array( '2023-Q1', '2026-Q3' ) ) );

$np_earn( $np_song( 2, '2024-03-01' ), '2025-Q1', 'mlc', 2.5 );
$np_earn( $np_song( 3, '2024-03-01' ) - 1, '2025-Q1', 'ascap', 2.5 ); // on the original
$a4 = $np_song( 4, '2024-03-01' );
$np_earn( $a4, '2025-Q1', 'mlc', 1 );
$wpdb->insert( 'wp_songpress_person_earnings', array( 'person' => 'A', 'person_key' => 'a', 'work_title' => 'Work 4', 'song_id' => $a4, 'quarter' => '2025-Q1', 'src' => 'ascap', 'amount' => 1 ) );
$np_earn( $np_song( 5, '2024-03-01' ), '2025-Q1', 'mlc', 0 ); // on a statement, at nothing
$np_earn( $np_ids['5-1'], '2025-Q1', 'distrokid', 9 );
$np_song( 6, '2026-02-10' );  // MLC statement 2026-Q3 is loaded, ASCAP's 2026-Q4 is not
$np_song( 7, '2026-11-01' );
$np_song( 8, '2027-02-01' );  // not out yet
$np_song( 9, '2024-03-01', array( 'stage' => 'Taken down' ) );
$np_put( 10, 0, array( 'release_date' => '2024-03-01' ) ); // an original alone is never out
$np_song( 11, '' );
$np_song( 12, '' ); $wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $np_ids['12-1'], 'kind' => 'isrc', 'value' => 'QZNP00000012' ) ); // out, no date
$np_song( 13, '2026-11-01' ); $np_put( 13, 2, array( 'release_date' => '2024-05-01' ) ); $np_put( 13, 3, array( 'release_date' => '2020-01-01', 'archived_at' => '2025-01-01 00:00:00' ) );
$np_song( 14, '2024-03-01', array( 'archived_at' => '2025-01-01 00:00:00' ) );
check( 'not paid: one line a song, from its first release still up; paid on any version, or by person only, counts', $np_state(), array(
	1  => '2024-03-01 none /none ',
	2  => '2024-03-01 paid /none ',
	3  => '2024-03-01 none /paid ',
	4  => '2024-03-01 paid /paid ',
	5  => '2024-03-01 none /none ',
	6  => '2026-02-10 none /soon 2026-Q4',
	7  => '2026-11-01 soon 2027-Q2/soon 2027-Q3',
	12 => ' none /none ',
	13 => '2024-05-01 none /none ',
) );

// who is with ASCAP
foreach ( array( array( 'person', 'Ann Ascap', 'ASCAP' ), array( 'person', 'Bob Bmi', 'BMI' ), array( 'person', 'Cy Sesac', 'SESAC' ), array( 'publisher', 'Ann Songs', 'ASCAP' ), array( 'person', 'Dee Blank', '' ) ) as $p ) {
	$wpdb->insert( 'wp_songpress_profiles', array( 'kind' => $p[0], 'name' => $p[1], 'name_key' => strtolower( $p[1] ), 'pro' => $p[2] ) );
}
$cr = array(
	21 => array( array( 'writer', 'Bob Bmi', 100 ) ),                                          // BMI only
	22 => array( array( 'writer', 'Bob Bmi', 50 ), array( 'writer', 'Ann Ascap', 50 ) ),
	23 => array( array( 'writer', 'Bob Bmi', 100 ), array( 'writer', 'Ann Ascap', 0 ) ),       // no ASCAP share
	24 => array( array( 'writer', 'Bob Bmi', null ), array( 'writer', 'Dee Blank', null ) ),   // one unknown: could be ASCAP
	25 => array( array( 'writer', 'Bob Bmi', 100 ), array( 'publisher', 'Ann Songs', null ) ),
	26 => array( array( 'writer', 'Public Domain', null ) ),
	27 => array( array( 'performer', 'Bob Bmi', null ) ),                                      // no writers filled in
	28 => array( array( 'writer', 'Bob Bmi', 50 ), array( 'writer', 'Cy Sesac', 50 ) ),
);
$want = array();
foreach ( $cr as $no => $list ) {
	$id = $np_song( $no, '2024-03-01' );
	foreach ( $list as $c ) { $np_by( $id, ...$c ); }
}
check( 'not paid: ASCAP is not missing when nobody with a share could be with it; a blank society rules nothing out', array_slice( $np_state(), 9, null, true ), array(
	21 => '2024-03-01 none /noshare BMI',
	22 => '2024-03-01 none /none ',
	23 => '2024-03-01 none /noshare BMI',
	24 => '2024-03-01 none /none ',
	25 => '2024-03-01 none /none ',
	26 => '2024-03-01 noshare /noshare ',
	27 => '2024-03-01 none /none ',
	28 => '2024-03-01 none /noshare BMI, SESAC',
) );

// money on a statement that is not on the song
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $np_ids['1-0'], 'kind' => 'iswc', 'value' => 'T-000.000.001-0' ) );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $np_ids['3-0'], 'kind' => 'mlc', 'value' => 'np003' ) );
$np_line( 'ascap', '2026-Q1', 'WORK ONE <LIVE>', 1.25, array( 'iswc' => 'T0000000010' ) );
$np_line( 'ascap', '2026-Q2', 'WORK ONE <LIVE>', 1.25, array( 'iswc' => 'T0000000010' ) );
$np_line( 'mlc', '2026-Q2', 'Other Name', 3, array( 'code' => 'NP003' ) );
$np_line( 'mlc', '2026-Q2', 'Not Its Title', 4, array( 'isrc' => 'QZNP00000012' ) );
$np_line( 'mlc', '2026-Q2', 'Work 5', 0 );             // nothing paid: no hint
$np_line( 'mlc', '2026-Q2', 'Work 2', 9 );             // already paid: not asked about
$np_line( 'ascap', '2026-Q2', 'WORK 13 (FEAT. SOMEONE)', 6 ); // no codes, a longer title
$np_song( 30, '2024-03-01', array( 'title' => 'Same' ) ); $np_song( 31, '2024-03-01', array( 'title' => 'Same' ) );
$np_earn( $np_ids['30-0'], '2026-Q1', 'ascap', 7 );
$works = Songpress_Registrations::works();
$fam   = array(); $need = array();
foreach ( $works as $w ) { $fam[ (int) $w->serial ] = (int) $w->family_id; }
foreach ( array( 1, 3, 5, 12, 13, 31 ) as $no ) { $need[ $fam[ $no ] ] = array( 'mlc' => true, 'ascap' => true ); }
check( 'not paid: a statement line that is not on the song, or a song with the same title, is pointed out', array_replace( array( $fam[1] => 0, $fam[3] => 0, $fam[12] => 0 ), Songpress_NotPaid::elsewhere( $works, $need, $np_left ) ), array(
	$fam[1]  => array( 'ascap' => array( 'line', 'WORK ONE <LIVE>', 2.5 ) ),
	$fam[3]  => array( 'mlc' => array( 'line', 'Other Name', 3.0 ) ),
	$fam[12] => array( 'mlc' => array( 'line', 'Not Its Title', 4.0 ) ),
	$fam[13] => array( 'ascap' => array( 'line', 'WORK 13 (FEAT. SOMEONE)', 6.0 ) ),
	$fam[31] => array( 'ascap' => array( 'twin', '0030', 7.0 ) ),
) );
check( 'not paid: the titles that match no song are counted, with their money', $np_left, array( 4, 12.0 ) );
$nr = function ( $t, $near ) { return Songpress_NotPaid::near( Songpress_Money::norm_title( $t ), $t, $near ); };
check( 'not paid: only a nearly equal title is taken for the song, and never one of two', array( $nr( 'PAPER LANTERN', array( 7 => 'paperlanterns' ) ), $nr( 'Homeward Bound', array( 7 => 'home' ) ), $nr( 'Home (Live)', array( 7 => 'home' ) ), $nr( 'River S', array( 7 => 'river', 8 => 'riverso' ) ), $nr( '', array( 7 => 'home' ) ) ), array( 7, 0, 7, 0, 0 ) );

// the screen
$wpdb->insert( 'wp_songpress_registrations', array( 'family_id' => $fam[5], 'society' => 'mlc', 'in_progress' => 1, 'started_on' => '2026-01-05' ) );
$np_get = $_GET;
$_GET = array( 'rf' => 'unpaid' );
if ( ! function_exists( 'checked' ) ) { function checked( $a, $b = true, $e = true ) { return $a === $b ? ' checked' : ''; } }
$was  = $np_dump();
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
$h   = Songpress_NotPaid::render( Songpress_Registrations::works(), strtotime( '2026-12-28' ), '2026-12-28' );
$row = function ( $no ) use ( $h ) { return preg_match( '~<tr><td><b>' . sprintf( '%04d', $no ) . '</b>.*?</tr>~', $h, $m ) ? $m[0] : ''; };
$txt = function ( $no ) use ( $row ) { return html_entity_decode( strip_tags( preg_replace( '~<(td|small|a)\b~', ' <$1', $row( $no ) ) ), ENT_QUOTES ); };
check( 'not paid: drawing the list changes nothing', $np_dump() === $was, true );
check( 'not paid: each song is on the page once, and paid or unreleased ones are not', array( substr_count( $h, '<b>0001</b>' ), substr_count( $h, '<b>0013</b>' ), $row( 4 ), $row( 8 ), $row( 9 ), $row( 26 ) ), array( 1, 1, '', '', '', '' ) );
check( 'not paid: the groups are apart, with their counts', array( preg_match_all( '~<h3>([^<]*)</h3>~', $h, $hm ), $hm[1] ), array( 4, array( 'Nothing from either (9)', 'Nothing from MLC (6)', 'Nothing from ASCAP (1)', 'Too soon to tell (1)' ) ) );
check( 'not paid: every song opens its work', array( substr_count( $h, '>Open song</a>' ), false !== strpos( $row( 1 ), esc_url( Songpress_Editor::edit_url( $np_ids['1-0'] ) ) ) ), array( 17, true ) );
check( 'not paid: the registration is beside it, in words', array( false !== strpos( $txt( 3 ), 'Registered: np003' ), false !== strpos( $txt( 5 ), 'In progress since 2026-01-05 Check with MLC whether it went through.' ), false !== strpos( $txt( 13 ), 'No MLC number here' ), stripos( $h, 'unregistered' ) ), array( true, true, true, false ) );
check( 'not paid: a payment still to come, and a song with no date, say so', array( false !== strpos( $txt( 6 ), 'Look for it on the 2026-Q4 statement.' ), false !== strpos( $txt( 12 ), 'No release date filled in' ), false !== strpos( $txt( 21 ), 'are with BMI' ) ), array( true, true, true ) );
check( 'not paid: the statement title is shown safely', array( false !== strpos( $h, 'WORK ONE &lt;LIVE&gt;' ), strpos( $h, '<LIVE>' ) ), array( true, false ) );
$_GET['np'] = 'ascap';
$h2 = Songpress_Registrations::render();
check( 'not paid: one group on its own', array( substr_count( $h2, '<h3>' ), false !== strpos( $h2, '<b>0002</b>' ), strpos( $h2, '<b>0001</b>' ) ), array( 1, true, false ) );
$_GET = array( 'rf' => 'all' );
$h3 = Songpress_Registrations::render();
check( 'not paid: the other lists are as they were, with the new tab', array( false !== strpos( $h3, 'rf=unpaid' ), false !== strpos( $h3, '<details class="spr-row">' ), strpos( $h3, 'spnp-t' ) ), array( true, true, false ) );
$_GET = $np_get;
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
