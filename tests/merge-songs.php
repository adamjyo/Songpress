<?php
// The same song entered twice: found by its publishing numbers, merged, and taken apart again (0.72.382). Run by tests/versions.php. Made-up works only.
$mgt = array( 'families', 'songs', 'credits', 'identifiers', 'links', 'earnings', 'person_earnings', 'stats', 'ratings', 'favorites', 'playlist_songs', 'registrations', 'journal', 'sessions', 'activity', 'lyric_versions', 'statement_lines' );
foreach ( array_merge( $mgt, array( 'history', 'audit', 'legacy_rows' ) ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$mg   = 'Songpress_Merge';
$song = function ( $no, $title, array $codes, $writer = 'Wren Writer', array $extra = array() ) use ( $wpdb ) {
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2026-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$wpdb->insert( 'wp_songpress_songs', $extra + array( 'family_id' => $fam, 'version_no' => 0, 'serial' => Songpress_Serial::format( $no, 0 ), 'title' => $title, 'status' => 'released', 'stage' => 'Released', 'share_token' => str_pad( "mg{$no}", 24, 'z' ), 'owner_id' => 3, 'artist_id' => 5, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01' ) );
	$id = (int) $wpdb->insert_id;
	foreach ( $codes as $k => $v ) { put( 'identifiers', array( 'song_id' => $id, 'kind' => $k, 'value' => $v ) ); }
	if ( '' !== $writer ) { put( 'credits', array( 'song_id' => $id, 'role' => 'writer', 'name' => $writer, 'share' => 100, 'position' => 0 ) ); }
	return $id;
};
// everything the merge can touch, without row ids, save marks and the songs' revision
$state = function () use ( $wpdb, $mgt ) {
	$o = array();
	foreach ( $mgt as $t ) {
		foreach ( $wpdb->get_results( "SELECT * FROM wp_songpress_{$t}" ) as $r ) {
			$r = (array) $r;
			if ( 'songs' !== $t && 'families' !== $t ) { unset( $r['id'] ); }
			unset( $r['revision'], $r['updated_at'] );
			if ( isset( $r['amount'] ) ) { $r['amount'] = round( (float) $r['amount'], 4 ); }
			$o[] = $t . json_encode( $r );
		}
	}
	sort( $o );
	return $o;
};

$old  = $song( 101, 'River Lights', array( 'iswc' => 'T1112223334', 'mlc' => 'RL4BAG', 'ascap' => '900100200' ), 'Wren Writer', array( 'lyrics' => 'first words' ) );
$new  = $song( 801, 'RIVER LIGHT', array( 'iswc' => 'T-111.222.333-4', 'ascap' => 'RL4BAG' ), '' );
$old2 = $song( 102, 'Quiet Harbor', array( 'iswc' => 'T2223334445', 'mlc' => 'QH1AAA' ) );
$new2 = $song( 802, 'SOMETHING ELSE ENTIRELY', array( 'iswc' => 'T-222.333.444-5' ), '' );
$old3 = $song( 103, 'Paper Moons', array( 'iswc' => 'T3334445556', 'mlc' => 'PM1AAA' ) );
$new3 = $song( 803, 'PAPER MOON', array( 'iswc' => 'T-333.444.555-6', 'mlc' => 'PM9ZZZ' ), '', array( 'lyrics' => 'other words' ) );
$old4 = $song( 104, 'Cedar Road', array( 'mlc' => 'CR1AAA' ) );
$new4 = $song( 804, 'CEDAR ROAD', array( 'mlc' => 'CR1AAA' ), '' );
$none = $song( 805, 'ALL ALONE', array( 'iswc' => 'T-999.888.777-6' ), '' );
list( $ready, $look ) = $mg::pairs();
$say = function ( $list ) { return array_map( function ( $p ) { return $p->from->serial . ' ' . $p->to->serial . ( $p->why ? ' ' . implode( ' ', $p->why ) : '' ); }, $list ); };
check( 'merge: the same title and numbers, however they are written, is ready', $say( $ready ), array( '0801 0101' ) );
check( 'merge: what does not fit is looked at first, with why', $say( $look ), array(
	'0804 0104 Only the MLC number is the same.',
	'0803 0103 The MLC numbers are different. It has words or chords of its own.',
	'0802 0102 The titles are quite different.',
) );
check( 'merge: an MLC number in the ASCAP field is no ASCAP number', $mg::sorted_codes( array( 'mlc' => array( '12345' ), 'ascap' => array( '12345', 'RL4BAG', '900100200' ) ) ), array( 'mlc' => array( 12345 => '12345', 'RL4BAG' => 'RL4BAG' ), 'ascap' => array( 900100200 => '900100200' ) ) );
check( 'merge: titles that are close and not', array( $mg::title_gap( 'Hold The Line', 'HOLD THE LINE (Acoustic)' ), $mg::title_gap( 'Rising Son Away', 'Rising Sun Away' ), $mg::title_gap( 'Home', 'Rome' ), $mg::title_gap( 'River Lights', 'Quiet Harbor' ) ), array( 1, 1, 9, 9 ) );

// A merge with everything on it: a released version, income on both for one quarter, a link each, a note, a registration.
$ver = $song( 0, 'RIVER LIGHTS', array( 'isrc' => 'QZMRG2600001', 'ascap' => 'RL4BAG' ), '', array() );
$fam = (int) $wpdb->get_var( "SELECT family_id FROM wp_songpress_songs WHERE id = $new" );
$tof = (int) $wpdb->get_var( "SELECT family_id FROM wp_songpress_songs WHERE id = $old" );
$wpdb->query( 'DELETE FROM wp_songpress_families WHERE family_no = 0' );
$wpdb->update( 'wp_songpress_songs', array( 'family_id' => $fam, 'version_no' => 1, 'serial' => '0801-01' ), array( 'id' => $ver ) );
$oldv = $song( -1, 'River Lights', array( 'isrc' => 'QZMRG2600002' ), 'Wren Writer' );
$wpdb->query( 'DELETE FROM wp_songpress_families WHERE family_no = -1' );
$wpdb->update( 'wp_songpress_songs', array( 'family_id' => $tof, 'version_no' => 1, 'serial' => '0101-01' ), array( 'id' => $oldv ) );
put( 'credits', array( 'song_id' => $old, 'role' => 'performer', 'name' => 'Perry Former', 'share' => 40, 'position' => 0 ) );
foreach ( array( array( $old, '2026Q1', 'mlc', 10 ), array( $new, '2026Q1', 'mlc', 5 ), array( $new, '2026Q2', 'ascap', 7 ), array( $ver, '2026Q2', 'distrokid', 3 ), array( $old, '2025Q4', 'mlc', 2 ) ) as $e ) {
	put( 'earnings', array( 'song_id' => $e[0], 'quarter' => $e[1], 'src' => $e[2], 'amount' => $e[3] ) );
}
put( 'person_earnings', array( 'person' => 'Wren Writer', 'person_key' => Songpress_Money::person_key( 'Wren Writer' ), 'work_title' => 'River Lights', 'song_id' => $old, 'quarter' => '2026Q1', 'src' => 'mlc', 'amount' => 10 ) );
put( 'person_earnings', array( 'person' => 'Someone Before', 'person_key' => Songpress_Money::person_key( 'Someone Before' ), 'work_title' => 'River Lights', 'song_id' => $old, 'quarter' => '2025Q4', 'src' => 'mlc', 'amount' => 2 ) );
put( 'links', array( 'song_id' => $old, 'kind' => 'other', 'url' => 'https://example.test/a' ) );
put( 'links', array( 'song_id' => $new, 'kind' => 'other', 'url' => 'https://example.test/a' ) );
put( 'links', array( 'song_id' => $new, 'kind' => 'other', 'url' => 'https://example.test/b' ) );
put( 'links', array( 'song_id' => $ver, 'kind' => 'other', 'url' => 'https://example.test/store' ) );
put( 'registrations', array( 'family_id' => $fam, 'society' => 'mlc', 'in_progress' => 1 ) );
Songpress_Songs::join_family( $ver );
Songpress_Songs::join_family( $oldv );
Songpress_Songs::forget_credits();
list( $ready, $look ) = $mg::pairs();
check( 'merge: one with a released version is looked at first', array( $ready, false !== strpos( implode( ' ', $say( $look ) ), 'It has versions, which move too: 0801-01 (ISRC QZMRG2600001).' ) ), array( array(), true ) );
if ( getenv( 'SP_KIT_PAGES' ) ) { // the screen as a file, with a few more pairs ready
	foreach ( array( 'Garden Gate' => '1', 'Northern Train' => '2', 'Little Lantern' => '3' ) as $t => $n ) {
		$song( 110 + (int) $n, $t, array( 'iswc' => 'T777000111' . $n, 'mlc' => 'GG' . $n . 'AAA' ) );
		$song( 810 + (int) $n, strtoupper( $t ), array( 'iswc' => 'T-777.000.111-' . $n, 'ascap' => 'GG' . $n . 'AAA' ), '' );
	}
	file_put_contents( getenv( 'SP_KIT_PAGES' ) . '/merge.body', str_replace( array( 'https://site.test/', 'https:\\/\\/site.test\\/' ), '/', $mg::render() ) );
	$wpdb->query( 'DELETE FROM wp_songpress_songs WHERE serial IN (\'0111\',\'0112\',\'0113\',\'0811\',\'0812\',\'0813\')' );
	$wpdb->query( 'DELETE FROM wp_songpress_families WHERE family_no IN (111,112,113,811,812,813)' );
	$wpdb->query( 'DELETE FROM wp_songpress_identifiers WHERE song_id NOT IN (SELECT id FROM wp_songpress_songs)' );
	$wpdb->query( 'DELETE FROM wp_songpress_credits WHERE song_id NOT IN (SELECT id FROM wp_songpress_songs)' );
	Songpress_Songs::forget_credits();
}
$before = $state();
$perf   = function () use ( $wpdb ) { return json_encode( $wpdb->get_results( "SELECT song_id, name, share FROM wp_songpress_credits WHERE role = 'performer' ORDER BY song_id, name" ) ); };
$shares = $perf();
$r      = $mg::merge( $new, $old );
check( 'merge: it goes through', is_wp_error( $r ) ? $r->get_error_message() : $r['to'], $old );
$o = Songpress_Songs::get( $old );
check( 'merge: the older song keeps its number, title and words, and has the other title', array( $o->serial, $o->title, $o->lyrics, $o->alt_titles ), array( '0101', 'River Lights', 'first words', 'RIVER LIGHT' ) );
check( 'merge: its numbers stay as they were', array_map( function ( $c ) { return $c->kind . ' ' . $c->value; }, Songpress_Songs::identifiers( $old ) ), array( 'iswc T1112223334', 'mlc RL4BAG', 'ascap 900100200' ) );
$v = Songpress_Songs::get( $ver );
check( 'merge: the version moves under the next number with its ISRC, its store link and its income', array( $v->serial, (int) $v->family_id, in_array( 'QZMRG2600001', array_column( Songpress_Songs::identifiers( $ver ), 'value' ), true ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_links WHERE song_id = $ver" ), (float) $wpdb->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = $ver" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_identifiers WHERE value = 'QZMRG2600001'" ) ), array( '0101-02', $tof, true, 1, 3.0, 1 ) );
check( 'merge: income is added together, quarter by quarter', array_map( function ( $e ) { return $e->quarter . ' ' . $e->src . ' ' . (float) $e->amount; }, $wpdb->get_results( "SELECT * FROM wp_songpress_earnings WHERE song_id = $old ORDER BY quarter" ) ), array( '2025Q4 mlc 2', '2026Q1 mlc 15', '2026Q2 ascap 7' ) );
check( 'merge: and its writers get it, with older quarters left alone', array_map( function ( $e ) { return $e->quarter . ' ' . $e->person . ' ' . (float) $e->amount; }, $wpdb->get_results( "SELECT * FROM wp_songpress_person_earnings WHERE song_id = $old ORDER BY quarter" ) ), array( '2025Q4 Someone Before 2', '2026Q1 Wren Writer 15', '2026Q2 Wren Writer 7' ) );
check( 'merge: links once each, the registration moves, nothing of the second entry is left', array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_links WHERE song_id = $old" ), (int) $wpdb->get_var( "SELECT family_id FROM wp_songpress_registrations WHERE society = 'mlc'" ), Songpress_Songs::get( $new ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_earnings WHERE song_id = $new" ) ), array( 2, $tof, null, 0 ) );
check( 'merge: performers keep their shares', array( strlen( $shares ) > 9, $perf() ), array( true, $shares ) );
$key = is_wp_error( $r ) ? '' : $r['record'];
$u   = $mg::undo( $key );
check( 'merge undo: both songs are as they were', array( $u, array_values( array_diff( $before, $state() ) ), array_values( array_diff( $state(), $before ) ) ), array( array( 'left' => array() ), array(), array() ) );
check( 'merge undo: only once', is_wp_error( $mg::undo( $key ) ), true );

// What was changed after a merge is not overwritten by its undo.
$r = $mg::merge( $new, $old );
$wpdb->query( "UPDATE wp_songpress_earnings SET amount = 99 WHERE song_id = $old AND quarter = '2026Q1'" );
Songpress_Songs::update( $old, array( 'alt_titles' => "RIVER LIGHT\nLights On The River" ) );
$u = $mg::undo( $r['record'] );
check( 'merge undo: what changed since stays, and is named', array( in_array( 'income of 2026Q1 from mlc', $u['left'], true ), (float) $wpdb->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = $old AND quarter = '2026Q1'" ), Songpress_Songs::get( $old )->alt_titles, Songpress_Songs::get( $ver )->serial ), array( true, 99.0, 'Lights On The River', '0801-01' ) );

$r = $mg::merge( $new3, $old3 );
check( 'merge: words that differ are kept in the lyric history, and a second MLC number is added', array( Songpress_Songs::get( $old3 )->lyrics, (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_identifiers WHERE song_id = $old3 AND kind = 'mlc'" ) ), array( 'other words', 2 ) );
$back = $state();
put( 'identifiers', array( 'song_id' => $new4, 'kind' => 'isrc', 'value' => 'QZMRG2600009' ) );
check( 'merge: a release number on the original itself stops it', array( is_wp_error( $mg::merge( $new4, $old4 ) ), is_wp_error( $mg::merge( $old4, $old4 ) ), is_wp_error( $mg::merge( 999999, $old4 ) ), (bool) Songpress_Songs::get( $new4 ) ), array( true, true, true, true ) );
check( 'merge: ticked rows count only while they are ready, one pair alone is their own call', array( $mg::picked( array( 'm' => array( "$new2-$old2" ) ) ), $mg::picked( array( 'one' => "$new2-$old2" ) ) ), array( array(), array( $new2 => $old2 ) ) );

// Corrections: the closest song, by number first and then by title.
$near = $mg::finder();
check( 'corrections: the closest song by number, then title', array( $near( 'Nothing Alike', array( 'iswc' => array( 'T-222.333.444-5' ) ) )['serial'], $near( 'QUIET HARBOUR', array() )['by'], $near( 'Brand New Tune', array( 'mlc' => array( 'ZZ1' ) ) ) ), array( '0102', 'title', null ) );
$n  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' );
$cx = Songpress_Corrections::apply( array(), array( array( 'title' => 'CEDAR RD', 'serial' => '', 'mlc' => 'CR1AAA' ) ) );
check( 'corrections: a number a work has is not added again', array( $cx['works'], count( $cx['skipped'] ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ) - $n ), array( 0, 1, 0 ) );
$cx = Songpress_Corrections::apply( array(), array( array( 'title' => 'CEDAR RD', 'serial' => '', 'mlc' => 'CR1AAA', 'new' => true ), array( 'title' => 'Fresh One', 'serial' => '', 'ascap' => 'FR1AAA' ), array( 'title' => 'The Harbor', 'serial' => '102', 'ascap' => '900300400' ) ) );
check( 'corrections: unless it is said to be new, an MLC number never goes in as ASCAP, and a numbered work gets what it lacks', array( $cx['works'], $wpdb->get_var( "SELECT i.kind FROM wp_songpress_identifiers i WHERE i.value = 'FR1AAA'" ), $wpdb->get_var( "SELECT value FROM wp_songpress_identifiers WHERE song_id = $old2 AND kind = 'ascap'" ), Songpress_Songs::get( $old2 )->alt_titles ), array( 2, 'mlc', '900300400', 'The Harbor' ) );
$html = $mg::render();
check( 'merge: the screen lists them with a button each, and Undo', array( false !== strpos( $html, 'Look at these first' ), false !== strpos( $html, 'name="one" value="' . $new2 . '-' . $old2 . '"' ), false !== strpos( $html, 'songpress_merge_undo' ) ), array( true, true, true ) );
