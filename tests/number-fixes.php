<?php
// Publishing numbers put right from a file: read, checked, loaded and undone (0.72.383). Run by tests/versions.php. Made-up works only; uses $song and $mgt of merge-songs.php.
foreach ( array_merge( $mgt, array( 'history', 'audit', 'legacy_rows' ) ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$nf    = 'Songpress_NumberFixes';
$codes = function ( $id ) { $o = array(); foreach ( Songpress_Songs::identifiers( $id ) as $c ) { $o[] = $c->kind . ' ' . $c->value; } sort( $o ); return implode( ', ', $o ); };
$a  = $song( 201, 'River Lights', array( 'iswc' => 'T-345.246.800-1', 'ascap' => '900100201', 'mlc' => 'RL4BAG' ) );
$b  = $song( 202, "Quiet Harbor's Song", array( 'ascap' => '900100202' ) );
$c  = $song( 203, 'Paper Moons', array( 'ascap' => '900100203', 'mlc' => 'PM1AAA' ) );
$d  = $song( 204, 'Cedar Road', array( 'ascap' => '900100204' ) );
$av = $song( 290, 'River Lights', array( 'isrc' => 'QZMRG2600077', 'iswc' => 'T-345.246.800-1', 'ascap' => '900100201', 'mlc' => 'RL4BAG' ) );
$wpdb->update( 'wp_songpress_songs', array( 'family_id' => (int) Songpress_Songs::get( $a )->family_id, 'version_no' => 1, 'serial' => '0201-01' ), array( 'id' => $av ) );
$csv = "\xEF\xBB\xBFsong_number,title,field,old_value,new_value,change,versions_that_follow,evidence,how_sure\n"
	. "0201,River Lights,ASCAP,900100201,900100299,replace,1,\"Same ISWC, same title\",proven\n"
	. "0201,RIVER LIGHTS!,ISWC,T3452468001,,remove,1,why,proven\n"
	. "0202,Quiet Harbors Song,MLC,,QH1AAA,fill,0,why,proven\n"
	. "0203,Paper Moons,MLC,PM1AAA,PM2BBB,add beside the one there,0,why,proven\n"
	. "0203,Paper Moons,MLC,PM1AAA; PM2BBB,PM3CCC,add beside the one there,0,why,proven\n"
	. "0203,Paper Moons,ASCAP,900100203,900100204,replace,0,why,proven\n"
	. "0204,Cedar Road,ASCAP,900999999,900100205,replace,0,why,proven\n"
	. "0204,Cedar Road,ASCAP,900999999,900100204,replace,0,why,proven\n"
	. "0204,Another Song,MLC,,CR1AAA,fill,0,why,proven\n"
	. "0999,Nobody,MLC,,CR1AAA,fill,0,why,proven\n"
	. "0204,Cedar Road,ISWC,,T3452468002,fill,0,why,proven\n";
$rows = $nf::read( $csv );
$was  = array( $codes( $a ), $codes( $av ), $codes( $b ), $codes( $c ), $codes( $d ) );
check( 'numbers: each line is checked against its song', array_column( $nf::plan( $rows )[0], 'state' ), array( 'ready', 'ready', 'ready', 'ready', 'ready', 'shared', 'changed', 'done', 'changed', 'missing', 'bad' ) );
check( 'numbers: a number that moves from one song to another is on one song only', array_column( $nf::plan( $nf::read( "song_number,title,field,old_value,new_value,change\n204,,ASCAP,900100204,,remove\n203,,ASCAP,900100203,900100204,replace\n" ) )[0], 'state' ), array( 'ready', 'ready' ) );
if ( getenv( 'SP_NUM_PAGE' ) ) { // the screen as a file, from a list of one's own or the one above
	set_transient( $nf::KEEP . get_current_user_id(), array( 'file' => 'proven-fixes.csv', 'key' => 'k', 'rows' => $rows ) );
	file_put_contents( getenv( 'SP_NUM_PAGE' ), str_replace( array( 'https://site.test/', 'https:\\/\\/site.test\\/' ), '/', $nf::render() ) );
}
list( $take, $ok ) = $nf::picked( $rows, array( '5s', '0', '1', '2', '3', '4', '6', '77', 'x' ) );
check( 'numbers: what is ticked, in the order of the file', array( array_keys( $take ), $ok ), array( array( 0, 1, 2, 3, 4, 5, 6 ), array( 5 ) ) );
$r = $nf::load( array_slice( $rows, 0, 7 ), array(), 'fixes.csv' );
check( 'numbers: what fits goes in, and the version follows with its own ISRC kept', array( is_wp_error( $r ) ? $r->get_error_message() : array( $r['lines'], $r['songs'], $r['left'] ), $codes( $a ), $codes( $av ), $codes( $b ), $codes( $c ), $codes( $d ) ), array( array( 5, 3, array( '0203 ASCAP', '0204 ASCAP' ) ), 'ascap 900100299, mlc RL4BAG', 'ascap 900100299, isrc QZMRG2600077, mlc RL4BAG', 'ascap 900100202, mlc QH1AAA', 'ascap 900100203, mlc PM1AAA, mlc PM2BBB, mlc PM3CCC', 'ascap 900100204' ) );
check( 'numbers: the same list again changes nothing', is_wp_error( $nf::load( array_slice( $rows, 0, 5 ) ) ), true );
Songpress_Songs::set_work_codes( $b, array( 'mlc' => array( 'QH7ZZZ' ) ) );
$u = $nf::undo( $r['record'] );
check( 'numbers undo: all as it was, but what changed since stays and is named', array( $u, array( $codes( $a ), $codes( $av ), $codes( $b ), $codes( $c ), $codes( $d ) ) ), array( array( 'left' => array( '0202 MLC' ) ), array( $was[0], $was[1], 'ascap 900100202, mlc QH7ZZZ', $was[3], $was[4] ) ) );
check( 'numbers undo: only once', is_wp_error( $nf::undo( $r['record'] ) ), true );
$r = $nf::load( $take, $ok );
check( 'numbers: a number two songs share goes in only when it was ticked', $codes( $c ), 'ascap 900100204, mlc PM1AAA, mlc PM2BBB, mlc PM3CCC' );
