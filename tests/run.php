<?php
// Standalone tests for the pure classes. Run: php tests/run.php
define( 'SONGPRESS_TESTING', true );
require __DIR__ . '/../includes/class-serial.php';

$fail = 0; $n = 0;
function check( $name, $got, $want ) {
	global $fail, $n; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}

// serial
check( 'parse basic', Songpress_Serial::parse( '0012-03' ), array( 'family' => 12, 'version' => 3 ) );
check( 'parse short', Songpress_Serial::parse( '12-3' ), array( 'family' => 12, 'version' => 3 ) );
check( 'parse spaces', Songpress_Serial::parse( ' 0012 - 03 ' ), array( 'family' => 12, 'version' => 3 ) );
check( 'parse junk', Songpress_Serial::parse( 'ABC-01' ), null );
check( 'parse empty', Songpress_Serial::parse( '' ), null );
check( 'lowest free: none used', Songpress_Serial::lowest_free( array( 0 ) ), 1 );
check( 'lowest free: gap filled', Songpress_Serial::lowest_free( array( 0, 1, 3, 4 ) ), 2 );
check( 'lowest free: end', Songpress_Serial::lowest_free( array( 0, 1, 2 ) ), 3 );
check( 'parse 3 parts', Songpress_Serial::parse( '1-2-3' ), null );
check( 'format original', Songpress_Serial::format( 7, 0 ), '0007' );
check( 'format version', Songpress_Serial::format( 7, 1 ), '0007-01' );
check( 'format big', Songpress_Serial::format( 2514, 12 ), '2514-12' );
check( 'normalize 7-0', Songpress_Serial::normalize( '7-0' ), '0007' );
check( 'normalize 0012-00', Songpress_Serial::normalize( '0012-00' ), '0012' );
check( 'normalize bare', Songpress_Serial::normalize( '12' ), '0012' );
check( 'normalize version', Songpress_Serial::normalize( '12-3' ), '0012-03' );
check( 'parse bare original', Songpress_Serial::parse( '0012' ), array( 'family' => 12, 'version' => 0 ) );
check( 'parse -00 is original', Songpress_Serial::parse( '0012-00' ), array( 'family' => 12, 'version' => 0 ) );

// SongPress.SQL parsing
define( 'ABSPATH', '/x/' );
require __DIR__ . '/../includes/class-install.php';
$st = Songpress_Install::statements( file_get_contents( __DIR__ . '/../SongPress.SQL' ), 'wp_', 'DEFAULT CHARSET=utf8mb4' );
check( 'sql statements', count( $st ), 38 );
check( 'sql prefix', strpos( $st[2], 'CREATE TABLE wp_songpress_credits' ) === 0, true );
check( 'sql no placeholder', strpos( implode( '', $st ), '{' ), false );

// ChordPro rendering
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/x/' ); }
require_once __DIR__ . '/../includes/class-chordpro.php';
$cp = Songpress_ChordPro::render( "{title: My Song}\n{key: G}\n# hidden\n{soc}\n[G]Hello [C]world\n{eoc}\nplain line\n[Am]\n<b>x</b>" );
check( 'chordpro title', false !== strpos( $cp, '<h3 class="sp-cp-title">My Song</h3>' ), true );
check( 'chordpro chord above words', false !== strpos( $cp, '<span class="sp-cp-ch">C</span><span class="sp-cp-ly">world</span>' ), true );
check( 'chordpro chorus wraps', false !== strpos( $cp, '<div class="sp-cp-chorus">' ), true );
check( 'chordpro comment hidden', false === strpos( $cp, 'hidden' ), true );
check( 'chordpro chord with no words', false !== strpos( $cp, '<span class="sp-cp-ch">Am</span><span class="sp-cp-ly">&nbsp;</span>' ), true );
check( 'chordpro escapes html', false === strpos( $cp, '<b>' ), true );
check( 'chordpro balanced divs', substr_count( $cp, '<div' ), substr_count( $cp, '</div>' ) );

require_once __DIR__ . '/../includes/class-media.php';
check( 'image is cover art', Songpress_Media::field_for_mime( 'image/jpeg' ), 'art' );
check( 'audio is audio', Songpress_Media::field_for_mime( 'audio/mpeg' ), 'audio' );
check( 'svg refused', Songpress_Media::field_for_mime( 'image/svg+xml' ), '' );
check( 'pdf refused', Songpress_Media::field_for_mime( 'application/pdf' ), '' );
check( 'video refused', Songpress_Media::field_for_mime( 'video/mp4' ), '' );

// member classes: Manager, Writer, Viewer
require_once __DIR__ . '/../includes/class-caps.php';
$P = function ( $c, $p ) { return in_array( $p, Songpress_Caps::perms_for( $c ), true ); };
check( 'exactly five classes', array_keys( Songpress_Caps::CLASSES ), array( 'administrator', 'manager', 'writer', 'contributor', 'viewer' ) );
check( 'writers and contributors use sessions, viewers do not; only writers and up can start one', array( $P( 'writer', 'sessions' ), $P( 'contributor', 'sessions' ), $P( 'viewer', 'sessions' ), $P( 'contributor', 'create' ) ), array( true, true, false, false ) );
check( 'every class has permissions defined', array_diff( array_keys( Songpress_Caps::CLASSES ), array_keys( Songpress_Caps::PERMS ) ), array() );
check( 'manager has every permission anyone has', array_diff( array_merge( Songpress_Caps::perms_for( 'writer' ), Songpress_Caps::perms_for( 'viewer' ) ), Songpress_Caps::perms_for( 'manager' ) ), array() );
check( 'only manager runs members, import, settings, export, archive', array_filter( array( 'writer', 'contributor', 'viewer' ), fn( $c ) => $P( $c, 'members' ) || $P( $c, 'import' ) || $P( $c, 'settings' ) || $P( $c, 'export' ) || $P( $c, 'archive' ) ), array() );
check( 'administrator has everything a manager has, plus alerts and access', array( array_diff( Songpress_Caps::perms_for( 'manager' ), Songpress_Caps::perms_for( 'administrator' ) ), $P( 'administrator', 'alerts' ), $P( 'administrator', 'access' ) ), array( array(), true, true ) );
check( 'nobody below administrator gets alerts or links', array_filter( array( 'manager', 'writer', 'contributor', 'viewer' ), fn( $c ) => $P( $c, 'alerts' ) || $P( $c, 'access' ) ), array() );
check( 'managers make links on desktop but have no phone People tab', array( $P( 'manager', 'logins' ), $P( 'manager', 'access' ), $P( 'writer', 'logins' ) ), array( true, false, false ) );
check( 'only Viewers get the phone app alone: everyone else with a class has a desktop', array_map( fn( $c ) => $P( $c, 'desktop' ), array( 'administrator', 'manager', 'writer', 'contributor', 'viewer', '' ) ), array( true, true, true, true, false, false ) );
check( 'contributor edits only own works, cannot create, upload or share', array( $P( 'contributor', 'edit_own' ), $P( 'contributor', 'edit_any' ), $P( 'contributor', 'create' ), $P( 'contributor', 'upload' ), $P( 'contributor', 'share_own' ) ), array( true, false, false, false, false ) );
check( 'writer creates works and has album art, but no money, stats, people, settings, delete', array( $P( 'writer', 'create' ), $P( 'writer', 'art' ), $P( 'writer', 'money' ), $P( 'writer', 'activity' ), $P( 'writer', 'artists' ), $P( 'writer', 'settings' ), $P( 'writer', 'delete' ) ), array( true, true, false, false, false, false, false ) );
check( 'writer sees all', $P( 'writer', 'view_all' ), true );
check( 'writer edits and shares only own', array( $P( 'writer', 'edit_own' ), $P( 'writer', 'edit_any' ), $P( 'writer', 'share_own' ), $P( 'writer', 'share_any' ) ), array( true, false, true, false ) );
check( 'writer can upload', $P( 'writer', 'upload' ), true );
check( 'viewer sees all, changes nothing', array( $P( 'viewer', 'view_all' ), $P( 'viewer', 'edit_own' ), $P( 'viewer', 'edit_any' ), $P( 'viewer', 'share_own' ), $P( 'viewer', 'upload' ) ), array( true, false, false, false, false ) );
check( 'manager edits and shares any', array( $P( 'manager', 'edit_any' ), $P( 'manager', 'share_any' ) ), array( true, true ) );
check( 'unknown class has nothing', Songpress_Caps::perms_for( 'bogus' ), array() );
check( 'old class names are gone', array( isset( Songpress_Caps::CLASSES['owner'] ), isset( Songpress_Caps::CLASSES['editor'] ) ), array( false, false ) );

// GitHub updater (pure parts)
if ( ! defined( 'SONGPRESS_VERSION' ) ) { define( 'SONGPRESS_VERSION', '0.1.0' ); }
require_once __DIR__ . '/../includes/class-updater.php';
check( 'newer tag', Songpress_Updater::is_newer( 'v0.2.0', '0.1.0' ), true );
check( 'same version is not newer', Songpress_Updater::is_newer( 'v0.1.0', '0.1.0' ), false );
check( 'older is not newer', Songpress_Updater::is_newer( '0.1.0', '0.1.1' ), false );
$rz = function ( $tag, $zip, $extra = array() ) {
	return array_merge( array( 'tag_name' => $tag, 'html_url' => 'u/' . $tag, 'body' => 'notes ' . $tag, 'assets' => $zip ? array( array( 'name' => $zip, 'browser_download_url' => 'dl/' . $zip ) ) : array() ), $extra );
};
$pk = Songpress_Updater::pick_release( array( $rz( 'mac-v0.5.0', 'SongPress-mac-0.5.0.zip' ), $rz( 'v0.72.271', 'songpress-0.72.271.zip', array( 'prerelease' => true ) ), $rz( 'v0.72.272', '' ), $rz( 'v0.72.270', 'songpress-0.72.270.zip' ), $rz( 'v0.72.250', 'songpress-0.72.250.zip' ) ) );
check( 'stable picks the newest plugin release with its zip', array( $pk['version'], $pk['package'] ), array( '0.72.270', 'dl/songpress-0.72.270.zip' ) );
check( 'stable with no plugin release', Songpress_Updater::pick_release( array( $rz( 'mac-v0.5.0', 'x.zip' ) ) ), null );
check( 'header version parsed', Songpress_Updater::parse_version( "<?php\n/**\n * Plugin Name: X\n * Version:           0.1.5\n */" ), '0.1.5' );
check( 'no version line', Songpress_Updater::parse_version( '<?php echo 1;' ), '' );
check( 'changes since the installed version', Songpress_Updater::notes_since( "== Description ==\nx\n\n= 0.3.0 =\n* C\n\n= 0.2.0 =\n* B\n\n= 0.1.0 =\n* A\n\n== Changelog ==\n= 0.0.9 =\n* old\n", '0.1.0' ), "0.3.0\n* C\n\n0.2.0\n* B" );
check( 'double digit compares as a number', Songpress_Updater::is_newer( '0.10.0', '0.9.0' ), true );
check( 'repo name valid', array( Songpress_Updater::valid_repo( 'adamjyo/Songpress' ), Songpress_Updater::valid_repo( 'a/b/c' ), Songpress_Updater::valid_repo( 'x; rm' ) ), array( true, false, false ) );

// writer accounts: usernames
require_once __DIR__ . '/../includes/class-people.php';
check( 'first.last', Songpress_People::username_for( 'John Lennon' ), 'john.lennon' );
check( 'middle name dropped', Songpress_People::username_for( 'Paul James McCartney' ), 'paul.mccartney' );
check( 'suffix dropped', Songpress_People::username_for( 'Martin Luther King Jr.' ), 'martin.king' );
check( 'last, first order', Songpress_People::username_for( 'Lennon, John' ), 'john.lennon' );
check( 'one name', Songpress_People::username_for( 'Cher' ), 'cher' );
check( 'apostrophe and hyphen', Songpress_People::username_for( "Mary-Jane O'Neil" ), 'maryjane.oneil' );
check( 'accents', Songpress_People::username_for( 'José Álvarez' ), 'jose.alvarez' );
check( 'case and spacing', Songpress_People::username_for( '  ADAM   yoo ' ), 'adam.yoo' );
check( 'nothing usable', Songpress_People::username_for( '???' ), '' );
check( 'same person, same key', Songpress_People::key_for( 'Adam  Yoo' ) === Songpress_People::key_for( 'adam yoo' ), true );
check( 'different people, different key', Songpress_People::key_for( 'Adam Yoo' ) === Songpress_People::key_for( 'Adam Young' ), false );

// transcriber: the pure parts of the timing service call
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
require_once __DIR__ . '/../includes/class-transcriber.php';
$body = Songpress_Transcriber::multipart( 'BND', array( array( 'model', 'whisper-large-v3' ), array( 'timestamp_granularities[]', 'word' ) ), 'r.wav', 'RIFFdata' );
check( 'multipart has the model field', false !== strpos( $body, "name=\"model\"\r\n\r\nwhisper-large-v3\r\n" ), true );
check( 'multipart has the word granularity', false !== strpos( $body, 'name="timestamp_granularities[]"' ), true );
check( 'multipart carries the file and closes', false !== strpos( $body, "filename=\"r.wav\"\r\nContent-Type: audio/wav\r\n\r\nRIFFdata\r\n--BND--\r\n" ), true );
check( 'words from a good answer', Songpress_Transcriber::words_from( '{"text":"a b","words":[{"word":"a","start":0.5,"end":0.9},{"word":"b","start":1,"end":1.4}]}' ), array( array( 'word' => 'a', 'start' => 0.5, 'end' => 0.9 ), array( 'word' => 'b', 'start' => 1.0, 'end' => 1.4 ) ) );
check( 'words from an answer with none', Songpress_Transcriber::words_from( '{"text":"x"}' ), null );
check( 'words from junk', Songpress_Transcriber::words_from( 'not json' ), null );

// database download: values are written so MySQL reads them back exactly
require_once __DIR__ . '/../includes/class-dbexport.php';
check( 'db value null', Songpress_DbExport::value( null ), 'NULL' );
check( 'db value number', Songpress_DbExport::value( 12 ), "'12'" );
check( 'db value quotes and slashes', Songpress_DbExport::value( "It's a \\ \"x\"" ), "'It\\'s a \\\\ \\\"x\\\"'" );
check( 'db value line breaks', Songpress_DbExport::value( "a\nb\r" ), "'a\\nb\\r'" );
check( 'db value percent kept', Songpress_DbExport::value( '50%' ), "'50%'" );
check( 'db insert', Songpress_DbExport::insert( 'wp_songpress_songs', array( 'id', 'title' ), array( array( 1, 'A' ), array( 2, null ) ) ), "INSERT INTO `wp_songpress_songs` (`id`,`title`) VALUES\n('1','A'),\n('2',NULL);\n" );


// Writing calendar: reading a written date, and counting works per day
require_once __DIR__ . '/../includes/class-calendar.php';
check( 'cal day iso', Songpress_Calendar::day( '2026-03-08' ), '2026-03-08' );
check( 'cal day slashes y/m/d', Songpress_Calendar::day( '2026/3/8' ), '2026-03-08' );
check( 'cal day us m/d/y', Songpress_Calendar::day( '3/8/2026' ), '2026-03-08' );
check( 'cal day short year', Songpress_Calendar::day( '3/8/26' ), '2026-03-08' );
check( 'cal day month name', Songpress_Calendar::day( 'March 8, 2026' ), '2026-03-08' );
check( 'cal day name after day', Songpress_Calendar::day( '8th Mar 2026' ), '2026-03-08' );
check( 'cal day compact', Songpress_Calendar::day( '20260308' ), '2026-03-08' );
check( 'cal day with time', Songpress_Calendar::day( '2026-03-08 14:22:00' ), '2026-03-08' );
check( 'cal year alone is not a day', Songpress_Calendar::day( '2019' ), '' );
check( 'cal month alone is not a day', Songpress_Calendar::day( '2019-05' ), '' );
check( 'cal impossible day', Songpress_Calendar::day( '2026-02-30' ), '' );
check( 'cal leap day', Songpress_Calendar::day( '2024-02-29' ), '2024-02-29' );
check( 'cal empty', Songpress_Calendar::day( '  ' ), '' );
check( 'cal junk', Songpress_Calendar::day( 'sometime in spring' ), '' );
check( 'cal levels', array_map( array( 'Songpress_Calendar', 'level' ), array( 0, 1, 2, 3, 4, 6, 7, 20 ) ), array( 0, 1, 2, 2, 3, 3, 4, 4 ) );
$ct = Songpress_Calendar::tally( array(
	array( 'id' => 1, 'family_id' => 1, 'version_no' => 0, 'serial' => '0001', 'title' => 'Harbor', 'release_title' => '', 'writing_date' => '2026-03-08' ),
	array( 'id' => 2, 'family_id' => 1, 'version_no' => 1, 'serial' => '0001-01', 'title' => 'Harbor', 'release_title' => 'Harbor (Live)', 'writing_date' => '2026-03-08' ),
	array( 'id' => 3, 'family_id' => 2, 'version_no' => 0, 'serial' => '0002', 'title' => 'Second', 'release_title' => '', 'writing_date' => '3/8/2026' ),
	array( 'id' => 4, 'family_id' => 3, 'version_no' => 0, 'serial' => '0003', 'title' => '', 'release_title' => '', 'writing_date' => '' ),
	array( 'id' => 5, 'family_id' => 3, 'version_no' => 2, 'serial' => '0003-02', 'title' => '', 'release_title' => 'Found Later', 'writing_date' => '2025-12-31' ),
	array( 'id' => 6, 'family_id' => 4, 'version_no' => 0, 'serial' => '0004', 'title' => 'Undated', 'release_title' => '', 'writing_date' => '2020' ),
	array( 'id' => 7, 'family_id' => 5, 'version_no' => 1, 'serial' => '0005-01', 'title' => 'No Original', 'release_title' => '', 'writing_date' => '2026-01-07' ),
) );
check( 'cal a work counts once, not once per version', count( $ct['days']['2026-03-08'] ), 2 );
check( 'cal works on a day are by serial', array_column( $ct['days']['2026-03-08'], 'serial' ), array( '0001', '0002' ) );
check( 'cal links to the original', $ct['days']['2026-03-08'][0]['id'], 1 );
check( 'cal original undated takes a version date, links original', array( $ct['days']['2025-12-31'][0]['id'], $ct['days']['2025-12-31'][0]['title'] ), array( 4, 'Found Later' ) );
check( 'cal no original links the version', $ct['days']['2026-01-07'][0]['id'], 7 );
check( 'cal years newest first', $ct['years'], array( 2026 => 3, 2025 => 1 ) );
check( 'cal undated and works', array( $ct['undated'], $ct['works'] ), array( 1, 5 ) );
check( 'cal days in order', array_keys( $ct['days'] ), array( '2025-12-31', '2026-01-07', '2026-03-08' ) );
check( 'cal summary', Songpress_Calendar::summary( $ct['days'], 2026 ), array( 'works' => 3, 'days' => 2, 'best' => '2026-03-08', 'most' => 2 ) );
check( 'cal summary empty year', Songpress_Calendar::summary( $ct['days'], 2019 ), array( 'works' => 0, 'days' => 0, 'best' => '', 'most' => 0 ) );
check( 'cal year menu', Songpress_Calendar::year_choices( $ct['years'], 2026, 2030 ), array( 2030, 2026, 2025 ) );
check( 'cal year menu no repeats', Songpress_Calendar::year_choices( $ct['years'], 2026, 2026 ), array( 2026, 2025 ) );

echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
exit( $fail ? 1 : 0 );
