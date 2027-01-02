<?php
// Settings > Register: the songs that miss an ASCAP, BMI, ISWC or MLC number, and saving numbers, dates and ticks from there (0.72.392).
// Run by tests/versions.php, after merge-songs.php ($song, $mgt). Made-up works only. With SP_REG_PAGE=<file> the screen is written there.
foreach ( $mgt as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
if ( ! function_exists( 'wp_verify_nonce' ) ) { function wp_verify_nonce( $n, $a ) { return 'n' === $n; } }
$rg  = 'Songpress_Register';
$fam = function ( $id ) use ( $wpdb ) { return (int) $wpdb->get_var( "SELECT family_id FROM wp_songpress_songs WHERE id = $id" ); };
$has = function ( $id, $kind ) use ( $wpdb ) { return implode( ', ', $wpdb->get_col( "SELECT value FROM wp_songpress_identifiers WHERE song_id = $id AND kind = '$kind' ORDER BY id" ) ); };
$mk  = function ( $id ) use ( $wpdb, $fam ) { $o = array(); foreach ( $wpdb->get_results( 'SELECT society, started_on FROM wp_songpress_registrations WHERE in_progress = 1 AND family_id = ' . $fam( $id ) . ' ORDER BY society' ) as $r ) { $o[] = $r->society . ' ' . $r->started_on; } return implode( ', ', $o ); };
$say = function ( $id ) use ( $rg, $fam ) { $w = Songpress_Registrations::works( array( $fam( $id ) ) )[0]; return implode( ' ', $rg::views( $w ) ); };

$full = $song( 301, 'River Lights', array( 'ascap' => '900300301', 'bmi' => '30030101', 'iswc' => 'T-345.246.800-1', 'mlc' => 'RL3BAG' ), 'Wren Writer', array( 'release_date' => '2025-03-01' ) );
$bmi  = $song( 302, 'Quiet Harbor', array( 'ascap' => '900300302', 'iswc' => 'T-123.456.789-4', 'mlc' => 'QH3AAA', 'ccli' => '7123456' ) );
$new  = $song( 303, 'Paper Moons', array() );
$out  = $song( 304, 'Cedar Road', array( 'ascap_date' => '2026-11-03' ) );
$none = $song( 305, '', array() );
// the version is the one that is out; an ordinary version follows its original
$wpdb->insert( 'wp_songpress_songs', array( 'family_id' => $fam( $out ), 'version_no' => 1, 'serial' => '0304-01', 'title' => 'Cedar Road', 'status' => 'released', 'stage' => 'Released', 'share_token' => str_pad( 'rgv', 24, 'z' ), 'owner_id' => 3, 'release_date' => '2025-02-20', 'created_at' => '2026-01-02', 'updated_at' => '2026-01-02' ) );
$outv = (int) $wpdb->insert_id;

check( 'register: a song with all four is off the list, one without BMI stays, CCLI does not matter', array( $say( $full ), $say( $bmi ), $say( $new ), $say( $none ) ), array( '', 'all bmi onlybmi', 'all ascap bmi iswc mlc', 'nameless' ) );
$names = function ( array $get = array() ) use ( $rg ) { $_GET = $get; $h = $rg::render(); $_GET = array(); preg_match_all( '/<b>(\d{4})<\/b>/', $h, $m ); return implode( ' ', $m[1] ); };
check( 'register: released songs first, one line per song, and untitled ones apart', array( $names(), $names( array( 'rv' => 'nameless' ) ), $names( array( 'rv' => 'onlybmi' ) ), $names( array( 'rq' => 'moon' ) ), $names( array( 'rq' => '123456789' ) ) ), array( '0304 0302 0303', '0305', '0302', '0303', '0302' ) );
check( 'register: CCLI is not on the page', false !== stripos( $rg::render(), 'ccli' ), false );

// ticked: registered on that day, the numbers still to come
$r = $rg::save( $fam( $new ), array( 'pro_on' => '1', 'pro_date' => '12/15/2026' ), array( 'pro_date' => '' ) );
check( 'register: one tick and one date stand for ASCAP, BMI and ISWC, The MLC stays as it was', array( isset( $r['error'] ), $mk( $new ), $has( $new, 'ascap_date' ), $has( $new, 'mlc_date' ), $say( $new ) ), array( false, 'ascap 2026-12-15, bmi 2026-12-15, iswc 2026-12-15', '2026-12-15', '', 'all ascap bmi iswc mlc waiting' ) );
$rg::save( $fam( $new ), array( 'mlc_on' => '1' ), array() );
check( 'register: ticked with no date is today', array( $has( $new, 'mlc_date' ), false !== strpos( $mk( $new ), 'mlc ' . substr( current_time( 'Y-m-d' ), 0, 10 ) ) ), array( substr( current_time( 'Y-m-d' ), 0, 10 ), true ) );
$rg::save( $fam( $new ), array( 'pro_on' => '' ), array() );
check( 'register: the tick off takes the marks back and leaves the other one', $mk( $new ), 'mlc ' . substr( current_time( 'Y-m-d' ), 0, 10 ) );

// numbers
$rev = (int) $wpdb->get_var( "SELECT revision FROM wp_songpress_songs WHERE id = $out" );
Songpress_Songs::$auto_users = true;
update_option( Songpress_MoneyFollows::OPTION, array(), false );
$rg::save( $fam( $out ), array( 'ascap' => '900 300 304', 'iswc' => '1112223331' ), array( 'ascap' => '', 'iswc' => '' ) );
check( 'register: numbers go into the work, its version follows, its date stays', array( $has( $out, 'ascap' ), $has( $out, 'iswc' ), $has( $outv, 'ascap' ), $has( $out, 'ascap_date' ), (int) $wpdb->get_var( "SELECT revision FROM wp_songpress_songs WHERE id = $out" ) > $rev ), array( '900300304', 'T-111.222.333-1', '900300304', '2026-11-03', true ) );
check( 'register: and the money is looked at, as after a save in the editor', array_key_exists( $out, (array) get_option( Songpress_MoneyFollows::OPTION ) ), true );
$err = function ( $id, $new, $was, $sure = false ) use ( $rg, $fam ) { $r = $rg::save( $fam( $id ), $new, $was, $sure ); return array( $r['error'] ?? '', implode( ' ', $r['at'] ?? array() ) ); };
check( 'register: what can\'t be a number or a date is not saved, and neither is the rest of that row', array( $err( $out, array( 'bmi' => '12345678', 'mlc' => 'TOOLONG' ), array() )[1], $err( $out, array( 'iswc' => 'T-111.222.333-9' ), array( 'iswc' => 'T-111.222.333-1' ) )[1], $err( $out, array( 'mlc_date' => 'someday' ), array() )[1], $has( $out, 'bmi' ) ), array( 'mlc', 'iswc', 'mlc_date', '' ) );
check( 'register: a number changed somewhere else since is not written over', array( $err( $out, array( 'ascap' => '900300999' ), array( 'ascap' => '' ) )[1], $has( $out, 'ascap' ) ), array( 'ascap', '900300304' ) );
check( 'register: another song\'s number is asked about, and goes in when saved again', array( $err( $out, array( 'mlc' => 'qh3aaa' ), array() )[0], $has( $out, 'mlc' ), $err( $out, array( 'mlc' => 'qh3aaa' ), array(), true )[0], $has( $out, 'mlc' ) ), array( '0302 Quiet Harbor already has this MLC number. Save again if it belongs on this song too.', '', '', 'QH3AAA' ) );
put( 'identifiers', array( 'song_id' => $bmi, 'kind' => 'ascap', 'value' => '900300777' ) );
$rg::save( $fam( $bmi ), array( 'ascap' => '900300303' ), array( 'ascap' => '900300302' ) );
check( 'register: changing the number shown leaves a second one alone', $has( $bmi, 'ascap' ), '900300303, 900300777' );

if ( getenv( 'SP_REG_PAGE' ) ) { // the screen as a file, with more made-up songs
	foreach ( array( array( 306, 'Copper Sky', array( 'ascap' => '900300306', 'iswc' => 'T-200.300.401-3', 'mlc' => 'CS6KLM', 'ascap_date' => '2025-06-12', 'mlc_date' => '2025-06-20' ), '2025-06-27' ), array( 307, 'The Long Way Round', array( 'mlc' => 'LW7PQR', 'mlc_date' => '2025-09-02' ), '2025-09-11' ), array( 308, 'Kitchen Light', array(), '2025-12-04' ), array( 309, 'Winter Garden', array( 'ascap' => '900300309', 'mlc' => 'WG9STU' ), '' ), array( 310, 'Half a Mile', array(), '' ), array( 311, 'Northbound', array( 'bmi' => '30031101' ), '' ) ) as $x ) {
		$id = $song( $x[0], $x[1], $x[2], 'Wren Writer', '' === $x[3] ? array() : array( 'release_date' => $x[3] ) );
		if ( 308 === $x[0] ) { $rg::save( $fam( $id ), array( 'pro_on' => '1', 'pro_date' => '2025-12-10', 'mlc_on' => '1', 'mlc_date' => '2025-12-11' ), array() ); }
	}
	file_put_contents( getenv( 'SP_REG_PAGE' ), str_replace( 'https://site.test/', '/', $rg::render() ) );
}
$rg::save( $fam( $bmi ), array( 'bmi' => '30030201' ), array( 'bmi' => '' ) );
check( 'register: with its last number in, a song is off the list', array( $say( $bmi ), false === strpos( ' ' . $names(), '0302' ) ), array( '', true ) );
$_POST = array( 'family' => (string) $fam( $out ), 'new' => json_encode( array( 'bmi' => '30030401' ) ), 'was' => json_encode( array( 'bmi' => '' ) ), '_wpnonce' => 'n' );
try { $rg::ajax_save(); $ans = null; } catch ( SP_Json_Answer $e ) { $ans = $e; }
check( 'register: the answer to the page says the song is done', array( $ans && $ans->ok, $ans ? $ans->data['in'] : null, $ans && false !== strpos( $ans->data['row'], 'off the list' ) ), array( true, array(), true ) );
$_POST = array();
