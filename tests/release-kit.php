<?php
// The release kit for DistroKid: what it says is missing, the answers and their order, titles in DistroKid's three boxes, who may open it,
// and the Release button in the Works list. Run by tests/versions.php, after tests/release-check.php ($rc_put makes a version there).
$rk      = 'Songpress_ReleaseKit';
$rk_all  = array( array( 'writer', 'June Calloway', '60' ), array( 'writer', 'Theo Marsh', '40' ), array( 'performer', 'June Calloway', null ), array( 'performer', 'Suno', null ), array( 'producer', 'Theo Marsh', null ), array( 'label', 'Tin Roof Records', null ) );
$rk_song = function ( $d = array(), $people = null, $codes = array() ) use ( $rc_put, $rk_all ) { return $rc_put( 1, $d + array( 'release_date' => '', 'lyrics' => 'la' ), null === $people ? $rk_all : $people, $codes ); };
$rk_by   = function ( $s ) use ( $rk ) { $o = array(); foreach ( $rk::answers( $s ) as $r ) { $o[ $r['q'] ] = empty( $r['yours'] ) ? implode( ' + ', $r['a'] ) : '?'; } return $o; };

// titles
foreach ( array(
	'Rest Awhile'                                  => array( 'Rest Awhile', '', '' ),
	'Rest Awhile [2026]'                           => array( 'Rest Awhile', '', '' ),
	'Rest Awhile (Acoustic)'                       => array( 'Rest Awhile', '', 'Acoustic' ),
	'Rest Awhile (feat. Jo Lane) [Live] [2026]'    => array( 'Rest Awhile', 'Jo Lane', 'Live' ),
	'Rest Awhile - Acoustic Version'               => array( 'Rest Awhile', '', 'Acoustic Version' ),
	'Rest Awhile ft. Jo Lane'                      => array( 'Rest Awhile', 'Jo Lane', '' ),
	'Rest Awhile (In the Garden)'                  => array( 'Rest Awhile (In the Garden)', '', '' ),
	'Self - Made'                                  => array( 'Self - Made', '', '' ),
	'Live and Learn'                               => array( 'Live and Learn', '', '' ),
	'1999'                                         => array( '1999', '', '' ),
	'Left &amp; Right (Radio Edit)'                => array( 'Left & Right', '', 'Radio Edit' ),
	'(Live)'                                       => array( '(Live)', '', '' ),
) as $in => $want ) {
	check( "release kit: the title \"$in\"", array_values( $rk::split_title( $in ) ), $want );
}

// the answers, in DistroKid's order
$rk_full = $rk_song( array( 'release_title' => 'Rest Awhile (Acoustic)', 'album' => 'First Light' ), null, array( array( 'isrc', 'QZ-KIT-26-00001' ), array( 'upc', '012345678905' ) ) );
check( 'release kit: every answer, in the order of the form', $rk_by( $rk_full ), array(
	'Stores and services' => '?', 'Number of songs' => '1 song (a single)', 'Previously released?' => 'No', 'Artist or band name' => 'The Lanterns',
	'Already on Spotify, Apple Music, YouTube Music, Instagram or Facebook?' => '?', 'Record label' => 'Tin Roof Records', 'Album cover' => Songpress_ArchiveNames::file( $rk_full, 'kit_cover' ), 'Language' => '?', 'Primary genre' => 'Folk',
	'Song title' => 'Rest Awhile', 'Version' => 'Acoustic', 'Audio file' => Songpress_ArchiveNames::file( $rk_full, 'wav' ), 'Songwriter' => 'Original song', 'Songwriters\' real names' => 'June Calloway + Theo Marsh',
	'Explicit lyrics?' => '?', 'Instrumental?' => '?', 'Preview clip start time' => '?', 'ISRC' => 'QZ-KIT-26-00001', 'UPC' => '012345678905', 'Apple Music: performers' => 'June Calloway', 'Apple Music: producers' => 'Theo Marsh',
	'Was AI used?' => '?', 'Extras' => '?', 'The checkboxes at the end' => '?',
) );
$rk_bare = $rk_by( $rk_song( array( 'artist' => '', 'genre' => '', 'art_url' => '' ), array() ) );
check( 'release kit: a question with no answer is left out, not shown blank', array( in_array( '', $rk_bare, true ), array_intersect( array( 'Artist or band name', 'Primary genre', 'Album cover', 'Record label', 'ISRC', 'UPC', 'Featured artist', 'Release date', 'Songwriters\' real names' ), array_keys( $rk_bare ) ) ), array( false, array() ) );
$rk_when = $rk_by( $rk_song( array( 'release_date' => '2099-01-15' ) ) );
check( 'release kit: a date ahead is the release date, one gone by the original one', array( $rk_when['Previously released?'], $rk_when['Release date'], $rk_by( $rk_song( array( 'release_date' => '2020-02-03' ) ) )['Original release date'] ), array( 'No', 'January 15, 2099', 'February 3, 2020' ) );
$rk_ai = function ( $d ) use ( $rk, $rk_song ) { foreach ( $rk::answers( $rk_song( $d ) ) as $r ) { if ( 'Was AI used?' === $r['q'] ) { return false !== strpos( $r['note'], 'made with AI' ); } } };
check( 'release kit: AI is never answered, only pointed at', array( $rk_ai( array() ), $rk_ai( array( 'work_type' => 'AI' ) ), $rk_ai( array( 'ai_prompt' => 'slow folk' ) ), $rk_ai( array( 'audio_url' => 'https://site.test/2546-01%20Rest%20Suno%20130bpm.mp3' ) ), $rk_ai( array( 'audio_url' => 'https://site.test/Sunoco.mp3' ) ) ), array( false, true, true, true, false ) );

// what is missing
check( 'release kit: nothing is missing', $rk::missing( $rk_full ), array() );
check( 'release kit: each thing DistroKid needs', array_keys( $rk::missing( $rk_song( array( 'artist' => '', 'genre' => ' ', 'art_url' => '' ), array() ) ) ), array( 'artist', 'cover', 'genre', 'writers', 'performer', 'producer' ) );
check( 'release kit: Suno is no performer', array_keys( $rk::missing( $rk_song( array(), array( array( 'writer', 'June Calloway', '100' ), array( 'performer', 'Suno', null ), array( 'producer', 'Theo Marsh', null ) ) ) ) ), array( 'performer' ) );
check( 'release kit: an address in the title', array_keys( $rk::missing( $rk_song( array( 'release_title' => 'Visit mysite.com' ) ) ) ), array( 'title' ) );
$rk_cov = $rk_song( array( 'version_deal' => 'cover' ) );
check( 'release kit: an outside cover needs its license, and whose song it is stays a question', array( array_keys( $rk::missing( $rk_cov ) ), $rk_by( $rk_cov )['Songwriter: original or cover?'] ), array( array( 'license' ), '?' ) );

// the page
$rk_open = function ( $id ) use ( $rk ) { $_GET = array( 'song' => (string) $id ); $h = $rk::render(); $_GET = array(); return $h; };
$rk_html = $rk_open( $rk_full->id );
preg_match( '~<script type="application/json" id="kit-cfg">(.*?)</script>~s', $rk_html, $m );
$rk_cfg = json_decode( $m[1] ?? '', true );
check( 'release kit: the page has the numbers and names its script needs', array( $rk_cfg['number'], $rk_cfg['version'], $rk_cfg['base'], $rk_cfg['names']['wav'], $rk_cfg['full'] ), array( Songpress_ArchiveNames::number( $rk_full ), 1, Songpress_ArchiveNames::base( $rk_full ), Songpress_ArchiveNames::base( $rk_full ) . '.wav', 3000 ) );
check( 'release kit: the text file has the answers and leaves the person\'s own open', array( false !== strpos( $rk_cfg['text'], "Song title: Rest Awhile\n" ), false !== strpos( $rk_cfg['text'], 'Explicit lyrics?: yours to answer' ) ), array( true, true ) );
check( 'release kit: DistroKid is a plain link and nothing more', array( preg_match_all( '~distrokid\.com~i', $rk_html ), substr_count( $rk_html, '<a href="https://distrokid.com/" target="_blank" rel="noopener">' ), preg_match( '~<(iframe|form)~i', $rk_html ) ), array( 1, 1, 0 ) );
$rk_js = file_get_contents( SONGPRESS_DIR . 'assets/release-kit.js' ) . file_get_contents( SONGPRESS_DIR . 'assets/wav-tag.js' );
check( 'release kit: and its scripts never name that site\'s address', preg_match( '~distrokid\.com~i', $rk_js ), 0 );
check( 'release kit: ordinary words get no Copy button when they are picked, not typed', array( substr_count( $rk_html, 'data-copy="Folk"' ), substr_count( $rk_html, 'data-copy="Rest Awhile"' ) ), array( 0, 1 ) );
$rk_was = $rc_dump();
$rk_open( $rk_full->id );
check( 'release kit: opening it changes no data', $rc_dump(), $rk_was );

// a song leads to its version, or asks which
$rk_root = Songpress_Songs::get( $rc_put( 0 )->id );
check( 'release kit: a song with no version says so', false !== strpos( $rk_open( $rk_root->id ), 'has none yet' ), true );
$rk_add = function ( $no ) use ( $wpdb, $rk_root ) { $wpdb->insert( 'wp_songpress_songs', array( 'family_id' => (int) $rk_root->family_id, 'version_no' => $no, 'serial' => $rk_root->serial . '-0' . $no, 'title' => $rk_root->title, 'artist' => 'Artist ' . $no, 'created_at' => '2020-01-01' ) ); return (int) $wpdb->insert_id; };
$rk_one = $rk_add( 1 );
check( 'release kit: with one version it opens that one', false !== strpos( $rk_open( $rk_root->id ), '"id":' . $rk_one . ',' ), true );
$rk_two  = $rk_add( 2 );
$rk_pick = $rk_open( $rk_root->id );
check( 'release kit: with two it asks which, and each leads to its own kit', array( substr_count( $rk_pick, 'kit-pick' ), strpos( $rk_pick, 'Artist 1' ) < strpos( $rk_pick, 'Artist 2' ), false !== strpos( $rk_pick, esc_url( $rk::url( $rk_one ) ) ), false !== strpos( $rk_pick, esc_url( $rk::url( $rk_two ) ) ), strpos( $rk_pick, 'kit-cfg' ) ), array( 2, true, true, true, false ) );
check( 'release kit: a song that is not there', false !== strpos( $rk_open( 999999 ), 'not here' ), true );

// the button in the Works list
$rk_btn = function ( $s, $isrc = false ) use ( $rk ) { return false !== strpos( $rk::list_button( $s, $isrc ), 'href' ); };
check( 'release kit: the list has a button for a song and for a version not out yet', array( $rk_btn( $rk_root ), $rk_btn( $rk_full ), $rk_btn( $rk_song( array( 'release_date' => '2099-01-01' ) ), true ) ), array( true, true, true ) );
check( 'release kit: and none once it is out, taken down, or shown as Released for its ISRC', array( $rk_btn( $rk_song( array( 'release_date' => '2020-01-01' ) ) ), $rk_btn( $rk_song( array( 'stage' => 'Taken Down' ) ) ), $rk_btn( $rk_full, true ) ), array( false, false, false ) );
