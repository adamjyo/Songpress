<?php
// A new song gets the lowest number no song has, and nothing of a deleted song comes with it (0.72.388). Run by tests/versions.php. Made-up works only.
foreach ( array( 'families', 'songs', 'credits', 'identifiers', 'links', 'earnings', 'person_earnings', 'registrations', 'history', 'lyric_versions', 'legacy_rows', 'agreements', 'signers' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
$ln     = function ( $title, array $more = array() ) { return Songpress_Songs::create( array( 'title' => $title ) + $more, 1 ); };
$ln_no  = function ( $id ) { $s = Songpress_Songs::get( $id ); return $s ? $s->serial . ' ' . $s->title : ''; };
$ln_fam = function ( $id ) { return (int) Songpress_Songs::get( $id )->family_id; };
list( $a, $b, $c, $d ) = array( $ln( 'A' ), $ln( 'B' ), $ln( 'C' ), $ln( 'D' ) );
check( 'lowest number: with no gaps, the next one', array( $ln_no( $a ), $ln_no( $d ), Songpress_Serial::next_family() ), array( '0001 A', '0004 D', 5 ) );

// 0002 is deleted with its registrations and a paper on it; its old words stay behind in the database
$bf = $ln_fam( $b );
Songpress_Registrations::mark( $bf, 'mlc', true, '2026-01-01', 'OLD', '' );
$wpdb->insert( 'wp_songpress_lyric_versions', array( 'family_id' => $bf, 'field' => 'lyrics', 'body' => 'old words', 'saved_at' => '2026-01-01' ) );
$wpdb->insert( 'wp_songpress_agreements', array( 'song_id' => $b, 'serial' => '0002', 'kind' => 'split', 'title' => 'B', 'body' => '', 'print_token' => 'ln', 'source_key' => 'ln', 'created_at' => '2026-01-01' ) );
$file  = Songpress_Backup::snapshot( 'before deleting 1 songs' );
check( 'lowest number: a bulk delete names its backup as one before a delete', Songpress_Backup::is_delete_backup( $file ), true );
$token = Songpress_Songs::get( $b )->share_token;
Songpress_Songs::delete( $b );
check( 'lowest number: the gap is next, though newer songs have higher numbers', Songpress_Serial::next_family(), 2 );
$e = $ln( 'E' );
check( 'lowest number: the new song gets it, and the next one goes on at the end', array( $ln_no( $e ), $ln_no( $ln( 'F' ) ) ), array( '0002 E', '0005 F' ) );
$es = Songpress_Songs::get( $e );
check( 'lowest number: nothing of the deleted song is on it', array(
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_registrations WHERE family_id = {$es->family_id}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_lyric_versions WHERE family_id = {$es->family_id}" ),
	Songpress_Agreements::of_song( Songpress_Agreements::all(), $es ), count( Songpress_Agreements::all() ), $es->share_token === $token,
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_history WHERE song_id = $e AND action <> 'created'" ),
), array( 0, 0, array(), 1, false, 0 ) );

// the deleted song comes back from the backup after its number was given away
list( $ok, $msg ) = Songpress_Backup::restore_work( $file, '0002' );
check( 'lowest number: a song brought back gets the lowest free number, and the new song stays as it is', array( $ok, $ln_no( $b ), $ln_no( $e ) ), array( true, '0006 B', '0002 E' ) );
check( 'lowest number: it says so', false !== strpos( $msg, 'Another song has 0002 now, so it is 0006.' ), true );
check( 'lowest number: its own registration and old words are back on it', array( (int) $ln_fam( $b ) === $bf, $wpdb->get_var( "SELECT reference FROM wp_songpress_registrations WHERE family_id = $bf" ), $wpdb->get_var( "SELECT body FROM wp_songpress_lyric_versions WHERE family_id = $bf" ) ), array( true, 'OLD', 'old words' ) );
Songpress_Songs::delete( $c );
list( $ok ) = Songpress_Backup::restore_work( $file, '0003' );
check( 'lowest number: a number nobody took is its own again', array( $ok, $ln_no( $c ) ), array( true, '0003 C' ) );

// a version's place that was taken since
$v1   = Songpress_Songs::create_version( $d, 1 );
$file = Songpress_Backup::snapshot( 'before deleting 1 songs' );
Songpress_Songs::delete( $v1 );
$v2 = Songpress_Songs::create_version( $d, 1 );
list( $ok ) = Songpress_Backup::restore_work( $file, '0004' );
check( 'lowest number: a version brought back does not push out the one that has its place', array( $ok, Songpress_Songs::get( $v2 )->serial, Songpress_Songs::get( $v1 )->serial ), array( true, '0004-01', '0004-02' ) );

// what counts as holding a number
Songpress_Songs::delete( $d );
check( 'lowest number: versions without their original hold it', Songpress_Serial::next_family(), 7 );
$wpdb->update( 'wp_songpress_songs', array( 'archived_at' => '2026-01-01 00:00:00' ), array( 'id' => $a ) );
check( 'lowest number: so does an archived song', Songpress_Serial::next_family(), 7 );
$wpdb->update( 'wp_songpress_songs', array( 'archived_at' => null ), array( 'id' => $a ) );
$m = Songpress_Merge::merge( $c, $a );
check( 'lowest number: so does a song that was merged, while the merge can be undone', array( is_wp_error( $m ), Songpress_Songs::get( $c ), Songpress_Serial::next_family() ), array( false, null, 7 ) );
$m2 = Songpress_Merge::merge( $a, $e );
check( 'lowest number: merged on, both are held', array( is_wp_error( $m2 ), array_keys( Songpress_Serial::held() ) ), array( false, array( 1, 3 ) ) );
$keys = array_keys( Songpress_Merge::records() );
Songpress_Merge::undo( $keys[0] );
$u = Songpress_Merge::undo( $keys[1] );
check( 'lowest number: and Undo brings them back under their own', array( is_wp_error( $u ), $ln_no( $a ), $ln_no( $c ), Songpress_Serial::held() ), array( false, '0001 A', '0003 C', array() ) );

// a number typed by hand
Songpress_Registrations::mark( $ln_fam( $c ), 'mlc', true, '2026-01-01', 'MINE', '' );
Songpress_Songs::set_serial( $c, '0050' );
check( 'typed number: the one it left is free', Songpress_Serial::next_family(), 3 );
Songpress_Songs::set_serial( $c, '0003' );
check( 'typed number: back to its old one, its registration is there', $wpdb->get_var( 'SELECT reference FROM wp_songpress_registrations WHERE family_id = ' . $ln_fam( $c ) ), 'MINE' );
$wpdb->insert( 'wp_songpress_families', array( 'family_no' => 60, 'created_at' => '2020-01-01' ) );
$wpdb->insert( 'wp_songpress_lyric_versions', array( 'family_id' => (int) $wpdb->insert_id, 'field' => 'lyrics', 'body' => 'of a song long gone', 'saved_at' => '2020-01-01' ) );
Songpress_Songs::set_serial( $c, '0060' );
check( 'typed number: a deleted song\'s number brings none of its old words', array( $ln_no( $c ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_lyric_versions WHERE family_id = ' . $ln_fam( $c ) ) ), array( '0060 C', 0 ) );
Songpress_Songs::create_version( $b, 1 );
check( 'typed number: a song with versions can take a deleted song\'s number', array( Songpress_Songs::set_serial( $b, '0050' ), $ln_no( $b ) ), array( '0050', '0050 B' ) );
check( 'corrections: a new work gets the lowest number too', array( Songpress_Corrections::apply( array(), array( array( 'title' => 'From A File', 'serial' => '' ) ) )['works'], $wpdb->get_var( "SELECT serial FROM wp_songpress_songs WHERE title = 'From A File'" ) ), array( 1, '0003' ) );
