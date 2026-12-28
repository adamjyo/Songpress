<?php
// A version that became the original keeps its UPC and DistroKid numbers, and ones a save removed are put back once (0.72.352). Run by tests/versions.php.
$rc_clear = function () use ( $wpdb ) {
	foreach ( array( 'families', 'songs', 'credits', 'history', 'identifiers', 'links', 'earnings', 'stats', 'audit' ) as $x ) {
		$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
	}
	Songpress_Songs::forget_credits();
	unset( $GLOBALS['opts']['songpress_roots_made'], $GLOBALS['opts'][ Songpress_RootCodes::OPTION ] );
	delete_transient( Songpress_RootCodes::WAIT );
};
$rc_codes = function ( $id ) { $o = array(); foreach ( Songpress_Songs::identifiers( $id ) as $c ) { $o[] = $c->kind . ' ' . $c->value; } sort( $o ); return $o; };
$rc_form  = function ( $id ) { return array_map( function ( $c ) { return array( 'kind' => $c->kind, 'value' => $c->value ); }, Songpress_Songs::identifiers( $id ) ); }; // what the page sends back
$rc_save  = function ( $id, $rows = null ) use ( $rc_form ) { return Songpress_Songs::replace_identifiers( $id, null === $rows ? $rc_form( $id ) : $rows, (int) Songpress_Songs::get( $id )->version_no ); };
$rc_hist  = function ( $id ) { return array_map( array( 'Songpress_History', 'describe' ), Songpress_History::for_song( $id ) ); };
$rc_dump  = function () use ( $wpdb ) { $o = array(); foreach ( array( 'songs', 'identifiers', 'history' ) as $x ) { $o[] = $wpdb->get_results( "SELECT * FROM wp_songpress_{$x} ORDER BY id" ); } return md5( serialize( $o ) ); };
// what a save did before 0.72.352: both numbers gone from an original, and the rest of the codes in its history
$rc_old   = function ( $id ) use ( $wpdb, $rc_codes ) {
	$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = $id AND kind IN ('isrc','upc','distrokid')" );
	Songpress_History::log( $id, 'codes', array( 'after' => implode( ', ', $rc_codes( $id ) ) ) );
};

$rc_clear();
$ra = $orphan( 701, array( 1 => array( array(), array( 'iswc' => 'T-1', 'upc' => '777', 'distrokid' => 'DK7' ) ) ) )[1];
$rb = $orphan( 702, array( 1 => array( array(), array( 'isrc' => 'QZRCC2600002', 'upc' => '888', 'distrokid' => 'DK8' ) ) ) )[1];
while ( ! Songpress_Songs::roots_batch( 50 ) ) {}
$rb0 = (int) $root_of( $rb )->id;
check( 'root codes: the version without an ISRC is the original now; the other was copied without the numbers', array( Songpress_Songs::get( $ra )->serial, $rc_codes( $ra ), $rc_codes( $rb0 ) ), array( '0701', array( 'distrokid DK7', 'iswc T-1', 'upc 777' ), array() ) );
$hn = count( $rc_hist( $ra ) );
check( 'root codes: saving it as it is keeps both, gives no "not saved" note and adds nothing to its history', array( $rc_save( $ra ), $rc_codes( $ra ), count( $rc_hist( $ra ) ) - $hn ), array( 0, array( 'distrokid DK7', 'iswc T-1', 'upc 777' ), 0 ) );
check( 'root codes: a page that does not send them cannot remove them, and other codes still save', array( $rc_save( $ra, array( array( 'kind' => 'iswc', 'value' => 'T-2' ) ) ), $rc_codes( $ra ) ), array( 0, array( 'distrokid DK7', 'iswc T-2', 'upc 777' ) ) );
for ( $i = 0; $i < 3; $i++ ) { $rc_save( $ra ); }
check( 'root codes: saving again and again makes no copies', $rc_codes( $ra ), array( 'distrokid DK7', 'iswc T-2', 'upc 777' ) );
check( 'root codes: a new number is still not taken by an original, nor an ISRC', array( $rc_save( $ra, array_merge( $rc_form( $ra ), array( array( 'kind' => 'upc', 'value' => '999' ), array( 'kind' => 'isrc', 'value' => 'QZRCC2600009' ) ) ) ), $rc_codes( $ra ) ), array( 2, array( 'distrokid DK7', 'iswc T-2', 'upc 777' ) ) );
check( 'root codes: a copied original still takes none', array( $rc_save( $rb0, array( array( 'kind' => 'upc', 'value' => '888' ), array( 'kind' => 'distrokid', 'value' => 'DK8' ) ) ), $rc_codes( $rb0 ), $rc_codes( $rb ) ), array( 2, array(), array( 'distrokid DK8', 'isrc QZRCC2600002', 'upc 888' ) ) );
check( 'root codes: a version can still change or empty its own', array( $rc_save( $rb, array( array( 'kind' => 'isrc', 'value' => 'QZRCC2600002' ), array( 'kind' => 'upc', 'value' => '889' ) ) ), $rc_codes( $rb ) ), array( 0, array( 'isrc QZRCC2600002', 'upc 889' ) ) );
$rh = Songpress_Songs::held_release( Songpress_Songs::get( $ra ) );
check( 'root codes: both are listed as release information on the work', array( $rh['UPC'] ?? '', $rh['DISTROKID'] ?? '' ), array( '777', 'DK7' ) );
Songpress_Songs::clear_release( $ra );
check( 'root codes: Remove release info still takes them off', $rc_codes( $ra ), array( 'iswc T-2' ) );

/* ---------- once: what a save removed since the originals were made ---------- */
$rc_clear();
$two = array( 'iswc' => 'T-3', 'upc' => '700', 'distrokid' => 'DK0' );
$r = array();
foreach ( range( 1, 9 ) as $k ) { $r[ $k ] = $orphan( 710 + $k, array( 1 => array( array( 'title' => "Lost <$k>" ), array( 'upc' => "70$k", 'distrokid' => "DK$k" ) + $two ) ) )[1]; }
$cp = $orphan( 730, array( 1 => array( array(), array( 'isrc' => 'QZRCC2600030' ) + $two ) ) )[1];
while ( ! Songpress_Songs::roots_batch( 50 ) ) {}
$cp0 = (int) $root_of( $cp )->id;
$rc_old( $r[1] );                                   // saved: both gone
$rc_old( $r[2] );                                   // saved, then the UPC was typed on a new version of it
$r2v = Songpress_Songs::create_version( $r[2], 1 );
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = $r2v" );
put( 'identifiers', array( 'song_id' => $r2v, 'kind' => 'upc', 'value' => '702' ) );
Songpress_Songs::clear_release( $r[3] );            // Remove release info was pressed
$rc_old( $r[3] );
Songpress_History::log( $r[4], 'codes', array( 'after' => 'iswc T-3 (from ASCAP)' ) ); // not saved, only an ISWC added
$rc_old( $r[5] );
$wpdb->query( "UPDATE wp_songpress_songs SET version_no = 9, serial = '0715-09' WHERE id = " . $r[5] ); // a version again
Songpress_Songs::delete( $r[7] );
$rc_old( $cp0 );
$was  = $rc_dump();
$tmpz = $GLOBALS['sp_tmp'];
$real = Songpress_Backup::dir();
// the backup cannot be saved
$GLOBALS['sp_tmp'] = '/dev/null/none';
$nob = @Songpress_RootCodes::run();
$GLOBALS['sp_tmp'] = $tmpz;
check( 'root codes, once: no backup, no change, and Health says so', array( $nob, $rc_dump() === $was, Songpress_RootCodes::done(), (bool) get_transient( Songpress_RootCodes::WAIT ), false !== strpos( Songpress_RootCodes::report_html(), 'Not done yet' ) ), array( false, true, false, true, true ) );
delete_transient( Songpress_RootCodes::WAIT );
$ran = Songpress_RootCodes::run();
$st  = $GLOBALS['opts'][ Songpress_RootCodes::OPTION ];
check( 'root codes, once: both numbers a save removed are back, the other codes as they were', array( $ran, $rc_codes( $r[1] ) ), array( true, array( 'distrokid DK1', 'iswc T-3', 'upc 701' ) ) );
check( 'root codes, once: one typed on a version since stays there alone', array( $rc_codes( $r[2] ), $rc_codes( $r2v ) ), array( array( 'distrokid DK2', 'iswc T-3' ), array( 'upc 702' ) ) );
check( 'root codes, once: nothing after Remove release info, on a version, or on a copied original', array( $rc_codes( $r[3] ), $rc_codes( $r[5] ), $rc_codes( $cp0 ) ), array( array( 'iswc T-3' ), array( 'iswc T-3' ), array( 'iswc T-3' ) ) );
check( 'root codes, once: one that was not saved, or never lost any, is not touched', array( $rc_codes( $r[4] ), count( $rc_hist( $r[8] ) ) ), array( array( 'distrokid DK4', 'iswc T-3', 'upc 704' ), 1 ) );
check( 'root codes, once: a backup was taken first, without the numbers', array( is_file( $real . '/' . $st['backup'] ), false === strpos( (string) gzdecode( (string) file_get_contents( $real . '/' . $st['backup'] ) ), '"DK1"' ) ), array( true, true ) );
check( 'root codes, once: its history says so', $rc_hist( $r[1] )[0], 'Put back after a save had removed them: UPC 701, DistroKid DK1' );
$h = Songpress_RootCodes::report_html();
check( 'root codes, once: Health lists each work with its numbers and the backup', array( substr_count( $h, '<li>' ), false !== strpos( $h, '0711 Lost &lt;1&gt;' ), false !== strpos( $h, 'UPC 701, DistroKid DK1' ), false !== strpos( $h, $st['backup'] ), strpos( $h, 'root-codes-unsure' ) ), array( 2, true, true, true, false ) );
$was = $rc_dump();
check( 'root codes, once: it never runs again', array( Songpress_RootCodes::run(), $rc_dump() === $was ), array( true, true ) );
$rc_save( $r[1] );
check( 'root codes, once: and the next save keeps them', $rc_codes( $r[1] ), array( 'distrokid DK1', 'iswc T-3', 'upc 701' ) );

// the first backup has been cleared away: the history before it became the original is used, and a work without that is named on Health
$rc_clear();
$ga = $orphan( 741, array( 1 => array( array( 'title' => 'Typed once' ), array( 'iswc' => 'T-4' ) ) ) )[1];
$gb = $orphan( 742, array( 1 => array( array( 'title' => 'Imported' ), array( 'upc' => '742' ) ) ) )[1];
$gc = $orphan( 743, array( 1 => array( array( 'title' => 'Not saved' ), array( 'upc' => '743' ) ) ) )[1];
$rc_save( $ga, array( array( 'kind' => 'iswc', 'value' => 'T-4' ), array( 'kind' => 'upc', 'value' => '741' ), array( 'kind' => 'distrokid', 'value' => 'DK 41' ) ) );
while ( ! Songpress_Songs::roots_batch( 50 ) ) {}
unlink( $real . '/' . $GLOBALS['opts']['songpress_roots_made']['backup'] );
$rc_old( $ga );
$rc_old( $gb );
Songpress_RootCodes::run();
$h = Songpress_RootCodes::report_html();
check( 'root codes, once, no old backup: put back from its history', $rc_codes( $ga ), array( 'distrokid DK 41', 'iswc T-4', 'upc 741' ) );
check( 'root codes, once, no old backup: one that cannot be checked is named, one not saved since is not', array( $rc_codes( $gb ), substr_count( $h, 'Imported' ), substr_count( $h, 'Not saved' ), false !== strpos( $h, 'could not check them' ) ), array( array(), 1, 0, true ) );

// changed between the backup and becoming the original: the later number counts
$rc_clear();
$la = $orphan( 751, array( 1 => array( array(), array( 'upc' => '1' ) ) ) )[1];
$GLOBALS['opts']['songpress_roots_made'] = array( 'backup' => Songpress_Backup::snapshot( 'before missing originals' ), 'tried' => time() );
$rc_save( $la, array( array( 'kind' => 'upc', 'value' => '2' ) ) );
$wpdb->query( "UPDATE wp_songpress_history SET created_at = '" . gmdate( 'Y-m-d H:i:s' ) . "' WHERE action = 'codes' AND song_id = $la" ); // the tests' own clock stands still
while ( ! Songpress_Songs::roots_batch( 50 ) ) {}
$rc_old( $la );
Songpress_RootCodes::run();
check( 'root codes, once: a number changed just before it became the original', $rc_codes( $la ), array( 'upc 2' ) );

// nothing was lost: no backup, nothing on Health; and through the page load it waits for the originals
$rc_clear();
$na = $orphan( 761, array( 1 => array( array(), array( 'upc' => '5' ) ) ) )[1];
while ( ! Songpress_Songs::roots_batch( 50 ) ) {}
$rc_save( $na );
$bk = count( glob( $real . '/*.gz' ) );
check( 'root codes, once: nothing lost, no backup, nothing on Health', array( Songpress_RootCodes::run(), count( glob( $real . '/*.gz' ) ) - $bk, Songpress_RootCodes::report_html() ), array( true, 0, '' ) );
unset( $GLOBALS['opts'][ Songpress_RootCodes::OPTION ] );
$rc_old( $na );
$keep = $GLOBALS['opts']['songpress_roots_made'];
$GLOBALS['opts']['songpress_roots_made'] = array( 'tried' => time() );
Songpress_Install::maybe_upgrade();
$w1 = array( $rc_codes( $na ), Songpress_RootCodes::done() );
$GLOBALS['opts']['songpress_roots_made'] = $keep;
Songpress_Install::maybe_upgrade();
check( 'root codes, page load: waits for the originals, then runs', array( $w1, $rc_codes( $na ), Songpress_RootCodes::done() ), array( array( array(), false ), array( 'upc 5' ), true ) );
