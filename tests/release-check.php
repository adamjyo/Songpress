<?php
// The line on a version that says what it still lacks before release (0.72.353). Run by tests/versions.php, which has the stand-ins it needs.
$rc_put = function ( $ver, $d = array(), $people = null, $codes = array( array( 'isrc', 'QZ-CHK-26-00001' ) ) ) use ( $wpdb ) {
	static $no = 900;
	$no++;
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) );
	$wpdb->insert( 'wp_songpress_songs', $d + array( 'family_id' => (int) $wpdb->insert_id, 'version_no' => $ver, 'serial' => Songpress_Serial::format( $no, $ver ), 'title' => "Check $no", 'artist' => 'The Lanterns', 'genre' => 'Folk', 'release_date' => '2026-03-01', 'art_url' => 'https://site.test/c.jpg', 'audio_url' => 'https://site.test/a.mp3', 'revision' => 0, 'updated_at' => '2020-01-01 00:00:00', 'share_token' => "rc{$no}" ) );
	$id = (int) $wpdb->insert_id;
	foreach ( null === $people ? array( array( 'writer', 'June Calloway', '60' ), array( 'writer', 'Theo Marsh', '40' ) ) : $people as $i => $p ) {
		$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $id, 'role' => $p[0], 'name' => $p[1], 'share' => $p[2], 'position' => $i ) );
	}
	foreach ( $codes as $c ) {
		$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $id, 'kind' => $c[0], 'value' => $c[1] ) );
	}
	Songpress_Songs::forget_credits();
	return Songpress_Songs::get( $id );
};
$rc      = function ( ...$a ) use ( $rc_put ) { return Songpress_ReleaseCheck::missing( $rc_put( ...$a ) ); };
$rc_line = function ( ...$a ) use ( $rc_put ) { return html_entity_decode( strip_tags( Songpress_ReleaseCheck::line( $rc_put( ...$a ) ) ), ENT_QUOTES ); };
$rc_w    = function ( ...$s ) { return array_map( function ( $x ) { return array( 'writer', 'W' . md5( uniqid( '', true ) ), $x ); }, $s ); };

// what counts as missing
check( 'release check: a version with everything lacks nothing', $rc( 1 ), array() );
check( 'release check: an empty version lacks each thing, in a fixed order', array_keys( $rc( 1, array( 'artist' => '', 'genre' => ' ', 'release_date' => '', 'art_url' => '', 'audio_url' => '' ), array(), array() ) ), array( 'isrc', 'cover', 'audio', 'artist', 'genre', 'date', 'splits' ) );
foreach ( array( 'cover' => array( 'art_url' => '' ), 'audio' => array( 'audio_url' => '' ), 'artist' => array( 'artist' => '' ), 'genre' => array( 'genre' => '' ), 'date' => array( 'release_date' => '' ) ) as $k => $d ) {
	check( "release check: only the $k is missing", array_keys( $rc( 1, $d ) ), array( $k ) );
}
check( 'release check: another code is no ISRC, and neither is a blank one', array( array_keys( $rc( 1, array(), null, array( array( 'upc', '777' ) ) ) ), array_keys( $rc( 1, array(), null, array( array( 'isrc', ' ' ) ) ) ) ), array( array( 'isrc' ), array( 'isrc' ) ) );
check( 'release check: a cover and audio from the Media Library count', $rc( 1, array( 'art_url' => '', 'audio_url' => '', 'art_id' => 7, 'audio_id' => 8 ) ), array() );
check( 'release check: performers count as the artist', $rc( 1, array( 'artist' => '' ), array( array( 'writer', 'June Calloway', '100' ), array( 'performer', 'June Calloway', null ) ) ), array() );

// splits
check( 'release check: thirds and the like count as 100%', array( $rc( 1, array(), $rc_w( '33.33', '33.33', '33.33' ) ), $rc( 1, array(), $rc_w( '33.3333', '33.3333', '33.3334' ) ), $rc( 1, array(), $rc_w( '100' ) ) ), array( array(), array(), array() ) );
check( 'release check: a total that is off says what it is', array( $rc( 1, array(), $rc_w( '50', '10.5' ) )['splits'], $rc( 1, array(), $rc_w( '60', '60' ) )['splits'], $rc( 1, array(), $rc_w( '50', null ) )['splits'] ), array( 'splits that add up to 100% (now 60.5%)', 'splits that add up to 100% (now 120%)', 'splits that add up to 100% (now 50%)' ) );
check( 'release check: writers with no shares, and no writers', array( $rc( 1, array(), $rc_w( null, '' ) )['splits'], $rc( 1, array(), array( array( 'publisher', 'Larkspur Lane Music', '100' ) ) )['splits'] ), array( 'writers\' splits', 'writers and their splits' ) );

// covers and co-published versions
$rc_cover = array( 'version_deal' => 'cover' );
check( 'release check: a cover needs its license, not the writers\' splits', array( $rc( 1, $rc_cover, array() ), $rc( 1, $rc_cover + array( 'license_info' => 'HFA 123' ), array() ), $rc( 1, $rc_cover + array( 'license_info' => 'HFA 123' ), $rc_w( '20' ) ) ), array( array( 'license' => 'mechanical license' ), array(), array() ) );
$rc_pubs = function ( ...$s ) { return array( 'version_deal' => 'copub', 'version_pubs' => json_encode( array_map( function ( $x ) { return array( 'name' => 'Pub ' . $x, 'share' => $x ); }, $s ) ) ); };
check( 'release check: a co-published version needs its publishers, and shares that add up once each has one', array( $rc( 1, array( 'version_deal' => 'copub' ) ), $rc( 1, $rc_pubs( '50', '50' ) ), $rc( 1, $rc_pubs( '50', '' ) ), $rc( 1, $rc_pubs( '50', '40' ) ) ), array( array( 'publishers' => 'publishers of this version' ), array(), array(), array( 'publishers' => 'publisher shares that add up to 100% (now 90%)' ) ) );

// the words
check( 'release check: before release', array( $rc_line( 1 ), $rc_line( 1, array( 'art_url' => '', 'genre' => '' ) ) ), array( '✓ Nothing is missing for release', 'Still needed for release: cover art, genre' ) );
check( 'release check: a version that is out is not told to wait', array( $rc_line( 1, array( 'release_date' => '2025-01-01', 'audio_url' => '' ) ), $rc_line( 1, array( 'release_date' => '2025-01-01' ) ), $rc_line( 1, array( 'release_date' => '', 'stage' => 'Released' ) ) ), array( 'Already released. Not in SongPress: audio', '✓ Released, with nothing missing', 'Already released. Not in SongPress: release date' ) );
check( 'release check: a date still ahead is not out yet, whatever the status or the ISRC says', $rc_line( 1, array( 'release_date' => '2026-06-01', 'stage' => 'Released', 'art_url' => '' ) ), 'Still needed for release: cover art' );
check( 'release check: an original, a taken down version and a work not saved yet say nothing', array( $rc_line( 0, array( 'art_url' => '' ) ), Songpress_ReleaseCheck::html( $rc_put( 0 ) ), $rc_line( 1, array( 'art_url' => '', 'stage' => 'Taken Down' ) ), Songpress_ReleaseCheck::html( null ) ), array( '', '', '', '' ) );

// it reads and nothing else, and a save brings the new line without being held back
$rc_dump = function () use ( $wpdb ) { $o = array(); foreach ( array( 'songs', 'credits', 'identifiers', 'history' ) as $t ) { $o[] = $wpdb->get_results( "SELECT * FROM wp_songpress_{$t} ORDER BY id" ); } return md5( serialize( $o ) ); };
$rc_song = $rc_put( 1, array( 'genre' => '', 'art_url' => '' ) );
$rc_was  = $rc_dump();
Songpress_ReleaseCheck::html( $rc_song );
check( 'release check: looking changes no data', $rc_dump(), $rc_was );
$_POST = array( 'song_id' => (int) $rc_song->id, 'revision' => (int) $rc_song->revision, 'title' => $rc_song->title, 'genre' => 'Folk', 'codes' => array( 'isrc0' => array( 'kind' => 'isrc', 'value' => 'QZ-CHK-26-00001' ) ) );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $ans = $a; }
$_POST = array();
check( 'release check: the save goes through with things missing, and its answer has the line as it is now', array( $ans->ok, Songpress_Songs::get( $rc_song->id )->genre, strip_tags( $ans->data['check'] ?? 'none' ) ), array( true, 'Folk', 'Still needed for release: cover art' ) );
