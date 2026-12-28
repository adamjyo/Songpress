<?php
// The screens of the release kit, with made-up works, as files to look at: tests/kit-pages.sh puts the app around them, and the Mac app's
// own test opens them (apps/native/Tests/main.swift). Run by tests/versions.php when SP_KIT_PAGES names a folder, after tests/guide.php.
$kp_all  = array( array( 'June Calloway', 60 ), array( 'Theo Marsh', 40 ), array( 'June Calloway', null, 'performer' ), array( 'Theo Marsh', null, 'producer' ), array( 'Tin Roof Records', null, 'label' ) );
$kp_one  = array( 'artist' => 'The Lanterns', 'genre' => 'Folk', 'release_date' => '2099-02-12', 'lyrics' => 'la', 'art_url' => 'https://site.test/kit-cover.png', 'audio_id' => 77, 'stage' => 'Finished' );
$kp_full = $g_song( 'Rest Awhile', $kp_all, array( array( '', array( 'release_title' => 'Rest Awhile (Acoustic)' ) + $kp_one ), array( 'QZ-KIT-19-00002', array( 'release_date' => '2019-06-07' ) + $kp_one ), array( '', array( 'release_title' => 'Rest Awhile (Live)', 'genre' => 'Americana', 'release_date' => '' ) + $kp_one ) ) );
$kp_less = $g_song( 'Slow River Home', array( array( 'June Calloway', 100 ), array( 'June Calloway', null, 'performer' ) ), array( array( '', array( 'artist' => 'The Lanterns', 'audio_id' => 77, 'stage' => 'Finished' ) ) ) );
$kp_next = $g_song( 'Copper Sky', array( array( 'June Calloway', 100 ) ), array( array( '', $kp_one ) ), array( 'stage' => 'Finished' ) );
Songpress_Guide::set_society( 'June Calloway', 'ASCAP' );
$g_code( $kp_next, 'ascap', '880112233' );
$kp_ver = function ( $s, $no ) use ( $wpdb ) { return (int) $wpdb->get_var( "SELECT id FROM wp_songpress_songs WHERE family_id = {$s->fam} AND version_no = " . (int) $no ); };
$kp_vers = array( $kp_ver( $kp_full, 1 ), $kp_ver( $kp_less, 1 ) );
foreach ( $kp_vers as $kp_v ) { // the versions have credits of their own
	foreach ( $kp_v === $kp_vers[0] ? $kp_all : array( array( 'June Calloway', 100 ), array( 'June Calloway', null, 'performer' ) ) as $i => $c ) {
		$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $kp_v, 'role' => $c[2] ?? 'writer', 'name' => $c[0], 'share' => $c[1], 'ipi' => '', 'position' => $i ) );
	}
}
Songpress_Songs::forget_credits();
$kp_save = function ( $name, $cls, $get ) {
	$_GET = $get;
	file_put_contents( rtrim( getenv( 'SP_KIT_PAGES' ), '/' ) . "/$name.body", str_replace( array( 'https://site.test/', 'https:\\/\\/site.test\\/' ), '/', $cls::render() ) );
	$_GET = array();
};
$kp_save( 'ready', 'Songpress_ReleaseKit', array( 'song' => (string) $kp_vers[0] ) );
$kp_save( 'missing', 'Songpress_ReleaseKit', array( 'song' => (string) $kp_vers[1] ) );
$kp_save( 'choose', 'Songpress_ReleaseKit', array( 'song' => (string) $kp_full->id ) );
$kp_save( 'guide', 'Songpress_Guide', array( 'work' => (string) $kp_next->id ) );
