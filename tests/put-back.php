<?php
/* Run by tests/versions.php after unique-off.php (it uses its helpers). 0.72.350 set each version's key, tempo and time signature to the
   original's and kept what they were. Once those are a version's own (Songpress_Fields), Songpress_PutBack puts them back, once. */

$pb_then = array( 'musical_key' => array( 1, 0, 1, 2 ), 'tempo' => array( 1, 0, 1, 2 ), 'time_signature' => array( 1, 0, 1, 2 ) ); // as in 0.72.350
$pb_now  = array( 'musical_key' => array( 1, 1, 1, 2 ), 'tempo' => array( 1, 1, 1, 2 ), 'time_signature' => array( 1, 1, 1, 2 ) );
$pb_wipe = function () use ( $wpdb ) {
	foreach ( array( 'families', 'songs', 'credits', 'history', 'lyric_versions', 'earnings', 'person_earnings' ) as $x ) {
		$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
	}
	Songpress_Songs::forget_credits();
	unset( $GLOBALS['opts']['songpress_unique_off'], $GLOBALS['opts']['songpress_put_back'] );
};
$pb_make = function () use ( $uo_put, $pb_wipe ) { // three works, each with a version in another key
	$pb_wipe();
	$o = array();
	foreach ( array( 1, 2, 3 ) as $i ) {
		$uo_put( 9100 + $i, 0, array( 'musical_key' => 'C', 'tempo' => '90', 'time_signature' => '4/4', 'lyrics' => 'root words' ) );
		$o[] = $uo_put( 9100 + $i, 1, array( 'musical_key' => 'E', 'tempo' => '120', 'time_signature' => '3/4', 'lyrics' => 'own words' ) );
	}
	return $o;
};
$pb_run = function ( $limit = 50 ) { $n = 0; while ( ! Songpress_PutBack::batch( $limit ) && ++$n < 100 ) {} return $n + 1; };
$pb_ktt = function ( $id ) use ( $uo_get ) { $s = $uo_get( $id ); return $s->musical_key . ' ' . $s->tempo . ' ' . $s->time_signature; };

// 0.72.350 finished before this version came
Songpress_Fields::$ticks = $pb_then;
$pb = $pb_make();
$uo_run();
check( 'put back: 0.72.350 did set them to the original\'s', array_map( $pb_ktt, $pb ), array_fill( 0, 3, 'C 90 4/4' ) );
Songpress_Fields::$ticks = $pb_now;
Songpress_Songs::update( $pb[1], array( 'musical_key' => 'A' ) );  // typed after 0.72.350
Songpress_Songs::update( $pb[2], array( 'tempo' => '77' ) );
Songpress_Songs::update( $pb[2], array( 'tempo' => '90' ) );       // typed, and set back to the original's on purpose
$pb_lyr = $uo_get( $pb[0] )->lyrics;
$pb_run( 1 );
check( 'put back: each version has its own again, and what was typed since stays', array_map( $pb_ktt, $pb ), array( 'E 120 3/4', 'A 120 3/4', 'E 90 3/4' ) );
check( 'put back: what still follows the original is left alone', array( $pb_lyr, $uo_get( $pb[0] )->lyrics, $uo_tick() ), array( 'root words', 'root words', 0 ) );
check( 'put back: a backup came first', 0 === strpos( (string) $GLOBALS['opts']['songpress_put_back']['backup'], 'backup-' ), true );
Songpress_Songs::update( $pb[0], array( 'musical_key' => 'F' ) );
$was = $uo_dump();
unset( $GLOBALS['opts']['songpress_put_back'] );
$pb_run();
check( 'put back: run again, it changes nothing', $uo_dump() === $was, true );
check( 'put back: the version\'s history says so', array_values( array_filter( array_map( function ( $h ) { return 'put_back' === $h->action ? Songpress_History::describe( $h ) : ''; }, Songpress_History::for_song( $pb[0] ) ) ) ), array( 'Its own again, as before Unique was turned off: Key: E; Tempo: 120; Time signature: 3/4' ) );
check( 'put back: its screen no longer lists them as replaced, and still lists the words', array( false === strpos( Songpress_UniqueOff::box( $pb[0] ), 'Tempo' ), false !== strpos( Songpress_UniqueOff::box( $pb[0] ), 'own words' ) ), array( true, true ) );
// (the third one's tempo was typed since, so it is still listed)
check( 'put back: nor does Health, which counts what was put back', array( 1 === substr_count( Songpress_UniqueOff::report_html(), 'Tempo: 120' ), false !== strpos( Songpress_UniqueOff::report_html(), 'own again: 3' ) ), array( true, true ) );

// 0.72.350 was part of the way through
Songpress_Fields::$ticks = $pb_then;
$pb = $pb_make();
Songpress_UniqueOff::batch( 1 );
check( 'put back, part way: one version was changed', array_map( $pb_ktt, $pb ), array( 'C 90 4/4', 'E 120 3/4', 'E 120 3/4' ) );
Songpress_Fields::$ticks = $pb_now;
check( 'put back, part way: it waits until that is finished', array( Songpress_PutBack::batch( 50 ), isset( $GLOBALS['opts']['songpress_put_back'] ) ), array( false, false ) );
$uo_run( 1 );
$pb_run();
check( 'put back, part way: all three have their own, none is Unique, the words follow', array( array_map( $pb_ktt, $pb ), $uo_tick(), $uo_get( $pb[2] )->lyrics ), array( array_fill( 0, 3, 'E 120 3/4' ), 0, 'root words' ) );

// 0.72.350 never ran: the pass itself leaves them alone, and there is nothing to put back
$pb = $pb_make();
$uo_run();
$pb_run();
check( 'put back, never ran: nothing was replaced', array( array_map( $pb_ktt, $pb ), $uo_tick(), isset( $uo_held( $pb[0] )['musical_key'] ), $GLOBALS['opts']['songpress_put_back'] ), array( array_fill( 0, 3, 'E 120 3/4' ), 0, false, array( 'after' => $pb[2], 'done' => 1 ) ) );

// a blank original is not filled from a version any more: nothing goes back
$pb_wipe();
$z0 = $uo_put( 9201, 0, array( 'lyrics' => 'x' ) );
$z1 = $uo_put( 9201, 1, array( 'lyrics' => 'x', 'musical_key' => 'B' ) );
$z2 = $uo_put( 9202, 0, array( 'musical_key' => 'D' ) );
$z3 = $uo_put( 9202, 1, array() );
$uo_run();
check( 'put back, never ran: an original takes no key from a version; a blank version takes the original\'s', array( (string) $uo_get( $z0 )->musical_key, $uo_get( $z1 )->musical_key, $uo_get( $z3 )->musical_key ), array( '', 'B', 'D' ) );

// no backup, no change
Songpress_Fields::$ticks = $pb_then;
$pb = $pb_make();
$uo_run();
Songpress_Fields::$ticks = $pb_now;
$was = $uo_dump();
$tmp0 = $GLOBALS['sp_tmp'];
file_put_contents( $tmp0 . '-file', 'x' );
$GLOBALS['sp_tmp'] = $tmp0 . '-file/no';
$r = @Songpress_PutBack::batch( 50 );
unlink( $tmp0 . '-file' );
$GLOBALS['sp_tmp'] = $tmp0;
check( 'put back: no backup, no change', array( $r, $uo_dump() === $was, Songpress_PutBack::done() ), array( false, true, false ) );
$pb_run();
check( 'put back: done once a backup can be made', array( Songpress_PutBack::done(), $pb_ktt( $pb[0] ) ), array( true, 'E 120 3/4' ) );

// the page load runs it, after the pass before it
$uo_src = (string) file_get_contents( __DIR__ . '/../includes/class-install.php' );
check( 'put back: runs after Unique is off everywhere', strpos( $uo_src, 'Songpress_PutBack::batch' ) > strpos( $uo_src, 'Songpress_UniqueOff::batch' ), true );
Songpress_Fields::$ticks = array();
