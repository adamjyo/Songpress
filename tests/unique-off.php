<?php
// Unique turned off on every version, once (0.72.350). Run by tests/versions.php, which has the stand-ins it needs.
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $k, $v ) { $GLOBALS['sp_tr'][ $k ] = $v; return true; } }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }

// Start from works made up here only.
foreach ( array( 'families', 'songs', 'credits', 'history', 'lyric_versions', 'earnings', 'person_earnings' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$uo_fam  = 9000;
$uo_put  = function ( $fam, $ver, $song, $people = array() ) use ( $wpdb ) {
	$wpdb->insert( 'wp_songpress_songs', $song + array( 'family_id' => $fam, 'version_no' => $ver, 'own_writers' => $ver ? 1 : 0, 'serial' => Songpress_Serial::format( $fam, $ver ), 'title' => "Work $fam", 'revision' => 0, 'musical_key' => '', 'tempo' => '', 'time_signature' => '' ) );
	$id = $wpdb->insert_id;
	foreach ( $people as $i => $p ) {
		$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $id, 'role' => $p[0], 'name' => $p[1], 'share' => $p[2] ?? null, 'ipi' => $p[3] ?? '', 'position' => $i ) );
	}
	return $id;
};
$uo_get  = function ( $id ) { return Songpress_Songs::get( $id ); };
$uo_run  = function ( $limit = 50 ) { $n = 0; while ( ! Songpress_UniqueOff::batch( $limit ) && ++$n < 500 ) {} return $n + 1; };
$uo_tick = function () use ( $wpdb ) { return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs WHERE own_writers = 1' ); };
$uo_held = function ( $id ) { $h = Songpress_UniqueOff::held( $id ); return $h ? $h['data'] : null; };
$uo_dump = function () use ( $wpdb ) { $o = array(); foreach ( array( 'songs', 'credits', 'history', 'person_earnings', 'lyric_versions' ) as $x ) { $o[ $x ] = $wpdb->get_results( "SELECT * FROM wp_songpress_{$x} ORDER BY id" ); } return md5( serialize( $o ) ); };
$adam    = array( array( 'writer', 'Adam Page', 50, '111' ), array( 'writer', 'Josh G', 50 ), array( 'publisher', 'Red Beard Pub' ) );
unset( $GLOBALS['opts']['songpress_unique_off'] );

// a rewrite: its own words, chart and key, and the same writers
$r0 = $uo_put( 9001, 0, array( 'musical_key' => 'G', 'tempo' => '96', 'time_signature' => '4/4', 'lyrics' => 'first words', 'chordpro' => '{title: One}' ), $adam );
$r1 = $uo_put( 9001, 1, array( 'musical_key' => 'E', 'tempo' => '96', 'time_signature' => '4/4', 'lyrics' => "second words\nwith a line é", 'chordpro' => '{title: Two}' ), $adam );
// a leased song: other writers and shares, its own publisher, a performer, and money already split
$l0 = $uo_put( 9002, 0, array( 'lyrics' => 'same' ), $adam );
$l1 = $uo_put( 9002, 1, array( 'lyrics' => 'same' ), array( array( 'writer', 'Outside One', 75, '222' ), array( 'writer', 'Outside Two', 25 ), array( 'publisher', 'Lease Pub', 100 ), array( 'performer', 'Their Singer', 40 ) ) );
put( 'earnings', array( 'song_id' => $l1, 'quarter' => '2026-Q1', 'src' => 'ascap', 'amount' => 100 ) );
put( 'earnings', array( 'song_id' => $l1, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 100 ) );
put( 'person_earnings', array( 'person' => 'Outside One', 'person_key' => 'outsideone', 'work_title' => 'Work 9002', 'song_id' => $l1, 'quarter' => '2026-Q1', 'src' => 'ascap', 'amount' => 75 ) );
put( 'person_earnings', array( 'person' => 'Outside Two', 'person_key' => 'outsidetwo', 'work_title' => 'Work 9002', 'song_id' => $l1, 'quarter' => '2026-Q1', 'src' => 'ascap', 'amount' => 25 ) );
put( 'person_earnings', array( 'person' => 'Their Singer', 'person_key' => 'theirsinger', 'work_title' => 'Work 9002', 'song_id' => $l1, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 12.34 ) ); // as the old catalog had it
// words, a key and writers only on versions: the original has none
$b0 = $uo_put( 9003, 0, array( 'tempo' => '80', 'lyrics' => " \n" ) );
$b1 = $uo_put( 9003, 1, array( 'tempo' => '80', 'lyrics' => 'only here', 'musical_key' => 'D' ) );
$b2 = $uo_put( 9003, 2, array( 'tempo' => '80', 'lyrics' => 'other words', 'chordpro' => '{title: B2}' ), $adam );
$b3 = $uo_put( 9003, 3, array( 'tempo' => '80', 'own_writers' => 0 ) ); // follows the original already
// the same as its original
$i0 = $uo_put( 9004, 0, array( 'musical_key' => 'C', 'lyrics' => "a\r\nb" ), $adam );
$i1 = $uo_put( 9004, 1, array( 'musical_key' => 'C', 'lyrics' => "a\nb" ), $adam );
// a version with no original work
$n1 = $uo_put( 9005, 1, array( 'musical_key' => 'A', 'lyrics' => 'no root' ), $adam );
// nothing in this family is Unique
$f0 = $uo_put( 9006, 0, array( 'lyrics' => 'follow' ), $adam );
$f1 = $uo_put( 9006, 1, array( 'lyrics' => 'follow', 'own_writers' => 0 ), $adam );

// a backup that fails: nothing changes, and it waits before the next try
$tmp0 = $GLOBALS['sp_tmp'];
$was  = $uo_dump();
file_put_contents( $tmp0 . '-file', 'x' );
$GLOBALS['sp_tmp'] = $tmp0 . '-file/no';
$nob = @Songpress_UniqueOff::batch( 50 );
check( 'unique off: no backup, no change', array( $nob, $uo_dump() === $was, $uo_tick() > 0, Songpress_UniqueOff::done(), ! empty( $GLOBALS['sp_tr']['songpress_unique_off_wait'] ) || ! empty( $GLOBALS['opts']['songpress_unique_off']['no_backup'] ) ), array( false, true, true, false, true ) );
check( 'unique off: Health says it is waiting for a backup', false !== strpos( Songpress_UniqueOff::report_html(), 'Not done yet' ), true );
unlink( $tmp0 . '-file' );
$GLOBALS['sp_tmp'] = $tmp0;

$uo_run( 2 );
$st = $GLOBALS['opts']['songpress_unique_off'];
check( 'unique off: backed up, finished, counted', array( 0 === strpos( $st['backup'], 'backup-' ), $st['done'], $st['off'], $st['left'], $st['kept'] ), array( true, 1, 5, 1, 0 ) );
check( 'unique off: only the version with no original is still marked, and it is untouched', array( $uo_tick(), $uo_get( $n1 )->musical_key, $uo_get( $n1 )->lyrics, people( $n1, 'writer' ), (int) $uo_get( $n1 )->revision, $uo_held( $n1 ) ), array( 1, 'A', 'no root', array( 'Adam Page:50', 'Josh G:50' ), 0, null ) );

$g = $uo_get( $r1 );
check( 'unique off, a rewrite: it follows its original, and its key is its own', array( $g->musical_key, $g->lyrics, $g->chordpro, people( $r1, 'writer' ) ), array( 'E', 'first words', '{title: One}', array( 'Adam Page:50', 'Josh G:50' ) ) );
check( 'unique off, a rewrite: what it held is kept whole, and only what differed', $uo_held( $r1 ), array( 'lyrics' => "second words\nwith a line é", 'chordpro' => '{title: Two}' ) );
check( 'unique off, a rewrite: the original is not changed', array( $uo_get( $r0 )->musical_key, $uo_get( $r0 )->lyrics, (int) $uo_get( $r0 )->revision ), array( 'G', 'first words', 0 ) );
check( 'unique off, a rewrite: a page left open cannot save over it', (int) $uo_get( $r1 )->revision > 0, true );

check( 'unique off, a leased song: the original\'s writers, shares and publisher; its performer stays', array( people( $l1, 'writer' ), people( $l1, 'publisher' ), people( $l1, 'performer' ) ), array( array( 'Adam Page:50', 'Josh G:50' ), array( 'Red Beard Pub:-' ), array( 'Their Singer:40' ) ) );
check( 'unique off, a leased song: its writers, shares, IPI numbers and publisher are kept', $uo_held( $l1 ), array( 'people' => array( 'writer' => array( array( 'name' => 'Outside One', 'ipi' => '222', 'share' => '75' ), array( 'name' => 'Outside Two', 'ipi' => '', 'share' => '25' ) ), 'publisher' => array( array( 'name' => 'Lease Pub', 'ipi' => '', 'share' => '100' ) ) ) ) );
$pe = array(); foreach ( $wpdb->get_results( "SELECT person, src, amount FROM wp_songpress_person_earnings WHERE song_id = $l1 ORDER BY src, person" ) as $x ) { $pe[] = $x->src . ' ' . $x->person . ' ' . (float) $x->amount; }
check( 'unique off, a leased song: writers\' money is split by the new shares, performers\' money is not touched', $pe, array( 'ascap Adam Page 50', 'ascap Josh G 50', 'distrokid Their Singer 12.34' ) );

$vp = function ( $id ) use ( $uo_get ) { return array_map( function ( $r ) { return $r['name'] . '|' . $r['ipi'] . '|' . $r['share']; }, Songpress_VersionInfo::publishers( $uo_get( $id ) ) ); };
check( 'unique off, a leased song: its own publisher stays on it as a publisher of this version, with no kind guessed', array( $vp( $l1 ), Songpress_VersionInfo::kinds( $uo_get( $l1 ) ), (int) $uo_get( $l1 )->own_writers ), array( array( 'Lease Pub||100' ), array(), 0 ) );
check( 'unique off: a version with the original\'s publishers gets none of its own, and an original never does', array( $vp( $r1 ), $vp( $i1 ), $vp( $b2 ), $vp( $l0 ), $vp( $n1 ) ), array( array(), array(), array(), array(), array() ) );
$g = $uo_get( $b0 );
check( 'unique off, a blank original: it takes what only its versions had, lowest version first', array( $g->lyrics, $g->musical_key, $g->chordpro, people( $b0, 'writer' ), people( $b0, 'publisher' ) ), array( 'only here', '', '{title: B2}', array( 'Adam Page:50', 'Josh G:50' ), array( 'Red Beard Pub:-' ) ) );
$bs = array(); foreach ( array( $b1, $b2, $b3 ) as $x ) { $g = $uo_get( $x ); $bs[] = array( $g->lyrics, $g->musical_key, $g->chordpro, count( people( $x, 'writer' ) ) ); }
check( 'unique off, a blank original: every version follows it and none goes blank', $bs, array( array( 'only here', 'D', '{title: B2}', 2 ), array( 'only here', '', '{title: B2}', 2 ), array( 'only here', '', '{title: B2}', 2 ) ) );
check( 'unique off, a blank original: the version that differed has its words kept', array( $uo_held( $b1 ), $uo_held( $b2 ), $uo_held( $b3 ) ), array( null, array( 'lyrics' => 'other words' ), null ) );

check( 'unique off, the same as its original: only the tick goes, no record needed', array( $uo_held( $i1 ), (int) $uo_get( $i1 )->own_writers, people( $i1, 'writer' ) ), array( null, 0, array( 'Adam Page:50', 'Josh G:50' ) ) );
check( 'unique off: a work with nothing Unique is not touched', array( (int) $uo_get( $f0 )->revision, (int) $uo_get( $f1 )->revision ), array( 0, 0 ) );

// later saves on the original must not take anything away
foreach ( array( $r0, $l0, $b0 ) as $x ) { Songpress_Songs::update( $x, array( 'story' => 'later' ) ); Songpress_Songs::sync_shared( $x ); }
check( 'unique off: a later save of the original leaves its versions\' words, writers and records', array( $uo_get( $b2 )->lyrics, count( people( $b2, 'writer' ) ), $uo_held( $b2 ), $uo_get( $r1 )->lyrics ), array( 'only here', 2, array( 'lyrics' => 'other words' ), 'first words' ) );

// what the person sees
$hl = Songpress_UniqueOff::report_html();
check( 'unique off: Health lists each version that changed and what it held', array( substr_count( $hl, '<li>' ), false !== strpos( $hl, 'Lyrics; ChordPro chart' ), false !== strpos( $hl, 'Writers: Outside One 75%, Outside Two 25%; Publishers: Lease Pub 100%' ), false !== strpos( $hl, $st['backup'] ), false !== strpos( $hl, 'no original work: 1' ) ), array( 3, true, true, true, true ) );
$bx = Songpress_UniqueOff::box( $l1 ) . Songpress_UniqueOff::box( $r1 );
check( 'unique off: the version\'s own screen shows it whole', array( false !== strpos( $bx, 'Outside One 75% · IPI 222' ), false !== strpos( $bx, "second words\nwith a line é" ), Songpress_UniqueOff::box( $i1 ) ), array( true, true, '' ) );
$dl = array_map( array( 'Songpress_History', 'describe' ), array_merge( Songpress_History::for_song( $r1 ), Songpress_History::for_song( $b0 ) ) );
check( 'unique off: the history says so in words', array( in_array( 'Unique turned off on every version. It follows the original work now; before that it held: Lyrics; ChordPro chart', $dl, true ), in_array( 'Had none of its own, so it took these from 9003-01: Lyrics', $dl, true ), in_array( 'held_before', $dl, true ) ), array( true, true, false ) );

// a second run does nothing, even with a version ticked Unique since
Songpress_Songs::set_unique( $r1, true );
$was = $uo_dump();
check( 'unique off: a second run does nothing, and a version ticked Unique later stays', array( Songpress_UniqueOff::batch( 50 ), $uo_dump() === $was, Songpress_Songs::is_unique( $uo_get( $r1 ) ) ), array( true, true, true ) );

// an original that was only just made: its versions are looked at too, marked Unique or not
foreach ( array( 'songs', 'credits', 'history', 'identifiers', 'families', 'earnings', 'person_earnings', 'lyric_versions' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_{$x}" ); }
Songpress_Songs::forget_credits();
$uo_orph = function ( $no, $vs ) use ( $wpdb, $uo_put ) {
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$ids = array();
	foreach ( $vs as $v => $d ) {
		$ids[ $v ] = $uo_put( $fam, $v, $d[0] + array( 'own_writers' => 0, 'serial' => Songpress_Serial::format( $no, $v ), 'share_token' => "uo{$no}x{$v}", 'status' => 'finished' ), $d[1] );
		if ( ! empty( $d[2] ) ) { put( 'identifiers', array( 'song_id' => $ids[ $v ], 'kind' => 'isrc', 'value' => $d[2] ) ); }
	}
	return $ids;
};
$other = array( array( 'writer', 'Outside One', 100, '222' ) );
$q  = $uo_orph( 8101, array( 1 => array( array( 'lyrics' => 'first' ), $adam ), 2 => array( array( 'lyrics' => 'second', 'musical_key' => 'F' ), $other ) ) ); // -01 becomes the original, -02 differs from it
$q2 = $uo_orph( 8102, array( 1 => array( array( 'lyrics' => 'coded' ), $adam, 'USUOF2100001' ) ) );                                                             // copied: the same as its original
$q3 = $uo_orph( 8103, array( 1 => array( array( 'lyrics' => 'first' ), $adam ), 2 => array( array( 'lyrics' => 'second' ), $adam ) ) ); // the original lacks nothing, so nothing moves to it
put( 'earnings', array( 'song_id' => $q[2], 'quarter' => '2026-Q1', 'src' => 'mlc', 'amount' => 10 ) );
unset( $GLOBALS['opts']['songpress_roots_made'], $GLOBALS['opts']['songpress_unique_off'] );
Songpress_Songs::roots_batch( 100 );
$rv = (array) $uo_get( $q2[1] );
$uo_run();
$g  = $uo_get( $q[2] );
$pe = array(); foreach ( $wpdb->get_results( "SELECT person, amount FROM wp_songpress_person_earnings WHERE song_id = {$q[2]} ORDER BY person" ) as $x ) { $pe[] = $x->person . ' ' . (float) $x->amount; }
check( 'unique off, a new original: a version that differed follows it, with a record, and nothing goes blank', array( (int) $uo_get( $q[1] )->version_no, $g->lyrics, $g->musical_key, $uo_get( $q[1] )->musical_key, people( $q[2], 'writer' ), $pe, $uo_held( $q[2] ) ), array( 0, 'first', 'F', '', array( 'Adam Page:50', 'Josh G:50' ), array( 'Adam Page 5', 'Josh G 5' ), array( 'lyrics' => 'second', 'people' => array( 'writer' => array( array( 'name' => 'Outside One', 'ipi' => '222', 'share' => '100' ) ) ) ) ) );
check( 'unique off, a new original that lacks nothing: the same', array( $uo_get( $q3[2] )->lyrics, $uo_held( $q3[2] ) ), array( 'first', array( 'lyrics' => 'second' ) ) );
check( 'unique off, a new original: Health lists it', false !== strpos( Songpress_UniqueOff::report_html(), 'Outside One 100%' ), true );
check( 'unique off, a new original copied from a version: that version is not touched', array( (array) $uo_get( $q2[1] ) === $rv, $uo_held( $q2[1] ) ), array( true, null ) );

// stopped part of the way through a work: the next request finishes it
foreach ( array( 'songs', 'credits', 'history' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_{$x}" ); }
Songpress_Songs::forget_credits();
$s0 = $uo_put( 9010, 0, array( 'lyrics' => 'taken from the first' ), $adam ); // already filled in from the first version
$s1 = $uo_put( 9010, 1, array( 'lyrics' => 'taken from the first', 'own_writers' => 0 ), $adam );
$s2 = $uo_put( 9010, 2, array( 'lyrics' => 'its own', 'own_writers' => 0 ), array( array( 'writer', 'Outside One', 100 ) ) ); // the tick is off, but it has not followed yet
$s3 = $uo_put( 9010, 3, array( 'lyrics' => 'its own too' ), $adam );
$s4 = $uo_put( 9010, 4, array( 'own_writers' => 0 ) );
$GLOBALS['opts']['songpress_unique_off'] = array( 'backup' => 'backup-x', 'after' => 9009, 'off' => 7, 'left' => 0, 'kept' => 0, 'doing' => 9010 );
$uo_run();
$ss = array(); foreach ( array( $s1, $s2, $s3, $s4 ) as $x ) { $ss[] = array( $uo_get( $x )->lyrics, count( people( $x, 'writer' ) ) ); }
check( 'unique off: a work it stopped in the middle of is finished', array( $ss, $uo_held( $s2 )['lyrics'] ?? '', $uo_held( $s3 )['lyrics'] ?? '', $uo_tick() ), array( array_fill( 0, 4, array( 'taken from the first', 2 ) ), 'its own', 'its own too', 0 ) );

// publishers: the same name in other letters is the original's; another share, or one publisher fewer, is its own; what was typed there stays
$p0 = $uo_put( 9015, 0, array(), array( array( 'publisher', 'Red Beard Pub', 50, '900' ), array( 'publisher', 'Second Pub', 50 ) ) );
$p1 = $uo_put( 9015, 1, array(), array( array( 'publisher', 'red beard pub' ), array( 'publisher', 'Second Pub', 50 ) ) );
$p2 = $uo_put( 9015, 2, array(), array( array( 'publisher', 'Red Beard Pub', 25, '900' ), array( 'publisher', 'Second Pub', 75 ) ) );
$p3 = $uo_put( 9015, 3, array(), array( array( 'publisher', 'Second Pub', 50 ) ) );
$p4 = $uo_put( 9015, 4, array( 'version_deal' => 'copub', 'version_pubs' => '[{"name":"Typed Pub","share":"40"}]' ), array( array( 'publisher', 'Lease Pub', 100 ) ) );
$p5 = $uo_put( 9015, 5, array(), array() );
unset( $GLOBALS['opts']['songpress_unique_off'] );
$uo_run();
check( 'unique off, publishers: only a version\'s own ones move to its details', array_map( $vp, array( $p0, $p1, $p2, $p3, $p4, $p5 ) ), array( array(), array(), array( 'Red Beard Pub|900|25', 'Second Pub||75' ), array( 'Second Pub||50' ), array( 'Typed Pub||40' ), array() ) );
check( 'unique off, publishers: every version now has the original\'s, and the record has the rest', array( people( $p2, 'publisher' ), people( $p3, 'publisher' ), people( $p4, 'publisher' ), people( $p5, 'publisher' ), Songpress_VersionInfo::kinds( $uo_get( $p4 ) ), $uo_held( $p4 )['people']['publisher'][0]['name'] ), array_merge( array_fill( 0, 4, array( 'Red Beard Pub:50', 'Second Pub:50' ) ), array( array( 'copub' ), 'Lease Pub' ) ) );

// words too long for one history row are kept in several
$long = str_repeat( "[Am]é words \"and\" chords\n", 12000 );
$k0 = $uo_put( 9020, 0, array( 'lyrics' => 'short' ) );
$k1 = $uo_put( 9020, 1, array( 'lyrics' => $long, 'chordpro' => $long . 'x' ) );
unset( $GLOBALS['opts']['songpress_unique_off'] );
$uo_run();
$kr = $wpdb->get_col( "SELECT detail FROM wp_songpress_history WHERE song_id = $k1 AND action = 'held_before'" );
check( 'unique off: very long words are kept whole, no row over the column\'s size', array( $uo_held( $k1 )['lyrics'] === $long, max( array_map( 'strlen', $kr ) ) < 65535, count( $kr ) > 1, $uo_get( $k0 )->chordpro === $long . 'x' ), array( true, true, true, true ) );

// a record that cannot be saved: that work is left exactly as it was
$h0 = $uo_put( 9030, 0, array( 'lyrics' => 'root' ), $adam );
$h1 = $uo_put( 9030, 1, array( 'lyrics' => 'mine', 'musical_key' => 'B' ), $adam );
$h2 = $uo_put( 9031, 0, array( 'lyrics' => 'root' ), $adam );
$h3 = $uo_put( 9031, 1, array( 'lyrics' => 'root' ), $adam );
$wpdb->pdo->exec( "CREATE TRIGGER sp_cut AFTER INSERT ON wp_songpress_history WHEN NEW.action = 'held_before' BEGIN UPDATE wp_songpress_history SET detail = substr(detail, 1, 40) WHERE id = NEW.id; END" );
unset( $GLOBALS['opts']['songpress_unique_off'] );
$uo_run();
$wpdb->pdo->exec( 'DROP TRIGGER sp_cut' );
check( 'unique off: what cannot be kept is not changed, and the rest goes on', array( $uo_get( $h1 )->lyrics, $uo_get( $h1 )->musical_key, (string) $uo_get( $h0 )->musical_key, Songpress_Songs::is_unique( $uo_get( $h1 ) ), Songpress_Songs::is_unique( $uo_get( $h3 ) ), $GLOBALS['opts']['songpress_unique_off']['kept'], false !== strpos( Songpress_UniqueOff::report_html(), 'could not be saved first: 1' ) ), array( 'mine', 'B', '', true, false, 1, true ) );

// about 3,600 works, a batch at a time
foreach ( array( 'songs', 'credits', 'history', 'lyric_versions' ) as $x ) { $wpdb->query( "DELETE FROM wp_songpress_{$x}" ); }
Songpress_Songs::forget_credits();
$wpdb->pdo->beginTransaction();
for ( $i = 1; $i <= 1800; $i++ ) {
	$uo_put( $i, 0, array( 'lyrics' => $i % 5 ? "words $i" : '' ), array( array( 'writer', 'Adam Page', 100 ) ) );
	$uo_put( $i, 1, array( 'lyrics' => $i % 3 ? "words $i" : "own $i", 'own_writers' => $i % 4 ? 1 : 0 ), array( array( 'writer', 'Adam Page', 100 ) ) );
}
$wpdb->pdo->commit();
$own = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_songs WHERE version_no = 1 AND own_writers = 1 AND lyrics LIKE 'own %' AND family_id % 5 > 0" );
unset( $GLOBALS['opts']['songpress_unique_off'] );
$runs = $uo_run( 50 );
check( 'unique off, 3,600 works: every one done, 50 works at a time', array( $runs, $uo_tick(), $GLOBALS['opts']['songpress_unique_off']['off'] ), array( 28, 0, 1350 ) );
check( 'unique off, 3,600 works: every differing version has its record', (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_history WHERE action = 'held_before'" ), $own );
check( 'unique off, 3,600 works: no version lost its words', (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_songs WHERE version_no = 1 AND own_writers = 0 AND COALESCE(lyrics,'') = '' AND family_id % 4 > 0" ), 0 );

// nothing marked Unique: finished at once, without a backup
unset( $GLOBALS['opts']['songpress_unique_off'] );
$bk = count( glob( $GLOBALS['sp_tmp'] . '/songpress-private/*.gz' ) ?: array() );
check( 'unique off: nothing marked, nothing to do, no backup', array( Songpress_UniqueOff::batch( 50 ), $GLOBALS['opts']['songpress_unique_off'], Songpress_UniqueOff::report_html(), count( glob( $GLOBALS['sp_tmp'] . '/songpress-private/*.gz' ) ?: array() ) === $bk ), array( true, array( 'done' => 1 ), '', true ) );

// through the page load: it waits for the pass that makes missing originals, then finishes and stays finished
$uo_put( 7, 2, array( 'lyrics' => 'late', 'own_writers' => 1 ), $adam );
unset( $GLOBALS['opts']['songpress_unique_off'] );
$GLOBALS['opts']['songpress_unique_marked'] = array( 'done' => 1 );
$GLOBALS['opts']['songpress_roots_made']    = array( 'tried' => time() ); // its backup failed a moment ago
unset( $GLOBALS['sp_trans']['songpress_unique_off_wait'] ); // left by the failed backup above
Songpress_Install::maybe_upgrade();
$w1 = array( isset( $GLOBALS['opts']['songpress_unique_off'] ), $uo_tick() );
$GLOBALS['opts']['songpress_roots_made'] = array( 'done' => '2026-12-28' );
Songpress_Install::maybe_upgrade();
check( 'unique off, page load: nothing until every family that can have an original has one', array( $w1, Songpress_UniqueOff::done(), $uo_tick() ), array( array( false, 1 ), true, 0 ) );

// the order it runs in: after the catch-up of 0.72.320, which can never mark a version again once this has begun
$uo_src = (string) file_get_contents( __DIR__ . '/../includes/class-install.php' );
check( 'unique off: runs after the catch-up, and shuts it off', array( strpos( $uo_src, 'Songpress_UniqueOff::batch' ) > strpos( $uo_src, 'Songpress_Songs::unique_batch' ), false !== strpos( $uo_src, "empty( \$um['done'] ) && ! get_option( Songpress_UniqueOff::OPTION )" ) ), array( true, true ) );
