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
$cp = Songpress_ChordPro::render( "{title: My Song}\n{key: G}\n# hidden\n{soc}\n[G]Hello [C]world\n{eoc}\nplain line\n[Am]\n<script>x</script>" );
check( 'chordpro title', false !== strpos( $cp, '<h3 class="sp-cp-title">My Song</h3>' ), true );
check( 'chordpro chord above words', false !== strpos( $cp, '<span class="sp-cp-ch">C</span><span class="sp-cp-ly">world</span>' ), true );
check( 'chordpro chorus wraps', false !== strpos( $cp, '<div class="sp-cp-chorus">' ), true );
check( 'chordpro comment hidden', false === strpos( $cp, 'hidden' ), true );
check( 'chordpro chord with no words', false !== strpos( $cp, '<span class="sp-cp-ch">Am</span><span class="sp-cp-ly">&nbsp;</span>' ), true );
check( 'chordpro escapes html', false === strpos( $cp, '<script' ), true );
$cp = Songpress_ChordPro::render( "{t: <i>My</i> Song}\n #1 in line\n[<b>G</b>]He<b>llo [C]wo</b>rld\n{c: <span color=\"red\">slow</span>}\n{sov: <u>One</u>}\n<sym sharp/>I <3 you & me\n<span color=\"red;x:y\">z</span>\n<b>open\n{sot}\n<b>tab</b>\n{eot}" );
check( 'a line is a note only when # comes first, as in the standard', false !== strpos( $cp, '<span class="sp-cp-ly"> #1 in line</span>' ), true );
check( 'markup in words, across a chord', false !== strpos( $cp, '<span class="sp-cp-ly">He<span style="font-weight:700">llo </span></span></span><span class="sp-cp-seg"><span class="sp-cp-ch">C</span><span class="sp-cp-ly"><span style="font-weight:700">wo</span>rld</span>' ), true );
check( 'markup round a chord', false !== strpos( $cp, '<span class="sp-cp-ch"><span style="font-weight:700">G</span></span>' ), true );
check( 'markup in the title, a comment and a label', array( false !== strpos( $cp, '<h3 class="sp-cp-title"><span style="font-style:italic">My</span> Song</h3>' ), false !== strpos( $cp, '<p class="sp-cp-comment"><span style="color:red">slow</span></p>' ), false !== strpos( $cp, '<p class="sp-cp-label"><span style="text-decoration:underline">One</span></p>' ) ), array( true, true, true ) );
check( 'a lone < is a letter and still escaped', false !== strpos( $cp, 'I &lt;3 you &amp; me' ), true );
check( 'a colour cannot carry other styles', false === strpos( $cp, 'x:y' ), true );
check( 'markup ends with its line', false !== strpos( $cp, '<span style="font-weight:700">open</span></span>' ), true );
check( 'guitar tab is as typed', false !== strpos( $cp, '&lt;b&gt;tab&lt;/b&gt;' ), true );
$mk = "{t: <i>My</i> Song}\n[<b>G</b>]He<b>llo [C]wo</b>rld\n{c: <u>slow</u>}\n{soc: <s>All</s>}\nla";
check( 'chords over words has no markup in it', Songpress_ChordPro::to_chords_lyrics( $mk ), "My Song\nG     C\nHello world\n[slow]\n[All]\nla" );
check( 'nor do plain lyrics', Songpress_ChordPro::to_lyrics( $mk ), "Hello world\n\nla" );
check( 'nor lyrics out of chords over words', Songpress_ChordPro::chords_lyrics_to_lyrics( "G\n<b>Hello</b> world" ), 'Hello world' );
if ( ! function_exists( 'sanitize_textarea_field' ) ) { // as WordPress does it: tags and %xx go
	function sanitize_textarea_field( $s ) { return trim( preg_replace( '/%[a-f0-9]{2}/i', '', strip_tags( preg_replace( '/<(?=[^a-z\/!])/i', '&lt;', (string) $s ) ) ) ); }
}
$mk = "[<b>G</b>]He<span size=\"120%\" color='#ff0000'>llo</span> <sym sharp/><SUP>x</SUP>\n{c: <i>slow</i>}";
check( 'saving a chart keeps its markup', Songpress_Markup::clean( $mk ), $mk );
check( 'and nothing else that looks like html', Songpress_Markup::clean( "a<script>b</script><a href=\"x\">c</a><b onclick=\"x\">d</b>\u{E000}0\u{E001}" ), 'abcd</b>0' );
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

// photo to ChordPro: the pure parts of the photo reader
require_once __DIR__ . '/../includes/class-photochart.php';
check( 'photo sniff jpeg', Songpress_PhotoChart::sniff( "\xFF\xD8\xFF\xE0rest" ), 'image/jpeg' );
check( 'photo sniff png', Songpress_PhotoChart::sniff( "\x89PNG\r\n\x1A\nrest" ), 'image/png' );
check( 'photo sniff webp', Songpress_PhotoChart::sniff( 'RIFF1234WEBPVP8 ' ), 'image/webp' );
check( 'photo sniff refuses a gif', Songpress_PhotoChart::sniff( 'GIF89a...' ), '' );
check( 'photo sniff refuses php named .jpg', Songpress_PhotoChart::sniff( '<?php echo 1;' ), '' );
check( 'photo sniff refuses svg', Songpress_PhotoChart::sniff( '<svg xmlns="http://www.w3.org/2000/svg"/>' ), '' );
check( 'photo sniff refuses nothing', Songpress_PhotoChart::sniff( '' ), '' );
$pb = Songpress_PhotoChart::body( array( array( 'mime' => 'image/jpeg', 'bytes' => 'abc' ) ) );
check( 'photo body model', $pb['model'], 'qwen/qwen3.8-27b' );
check( 'photo body system prompt first', array( $pb['messages'][0]['role'], false !== strpos( $pb['messages'][0]['content'], 'ChordPro' ) ), array( 'system', true ) );
check( 'photo body sends the picture as a data address', $pb['messages'][1]['content'][1], array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:image/jpeg;base64,YWJj' ) ) );
check( 'photo body hides the thinking', $pb['reasoning_format'], 'hidden' );
$four = array_fill( 0, 4, array( 'mime' => 'image/png', 'bytes' => 'x' ) );
$pb4  = Songpress_PhotoChart::body( $four );
check( 'photo body at most three pictures', count( $pb4['messages'][1]['content'] ), 4 );
check( 'photo body says pages in order', false !== strpos( $pb4['messages'][1]['content'][0]['text'], 'pages of one song' ), true );
check( 'photo prompt asks for inline chords', false !== strpos( Songpress_PhotoChart::prompt(), '[G]Amazing [C]grace' ), true );
check( 'photo prompt asks for sections', false !== strpos( Songpress_PhotoChart::prompt(), '{start_of_chorus}' ), true );
check( 'photo content from an answer', Songpress_PhotoChart::content_from( '{"choices":[{"message":{"role":"assistant","content":"{title: X}"}}]}' ), '{title: X}' );
check( 'photo content from an error', Songpress_PhotoChart::content_from( '{"error":{"message":"bad"}}' ), null );
check( 'photo content from junk', Songpress_PhotoChart::content_from( 'nope' ), null );
check( 'photo clean plain', Songpress_PhotoChart::clean( "{title: Harbor}\r\n\r\n[G]Walking   \r\n" ), "{title: Harbor}\n\n[G]Walking" );
check( 'photo clean code fence', Songpress_PhotoChart::clean( "```chordpro\n{title: A}\n[C]la\n```" ), "{title: A}\n[C]la" );
check( 'photo clean thinking', Songpress_PhotoChart::clean( "<think>the chord is G</think>\n{title: A}" ), '{title: A}' );
check( 'photo clean cut-off thinking', Songpress_PhotoChart::clean( "so the chord is G</think>\n[G]la" ), '[G]la' );
check( 'photo clean talk before', Songpress_PhotoChart::clean( "Here is the song in ChordPro:\n{title: A}" ), '{title: A}' );
check( 'photo clean keeps a first lyric line', Songpress_PhotoChart::clean( "Here comes the sun:\n[G]la" ), "Here comes the sun:\n[G]la" );
check( 'photo clean keeps a lyric starting Sure', Songpress_PhotoChart::clean( "Sure, I loved you\n[G]la" ), "Sure, I loved you\n[G]la" );
check( 'photo clean drops a sure', Songpress_PhotoChart::clean( "Sure! Here it is.\n{title: A}" ), '{title: A}' );
check( 'photo clean squeezes blank runs', Songpress_PhotoChart::clean( "a\n\n\n\nb" ), "a\n\nb" );
check( 'photo clean no song', Songpress_PhotoChart::clean( 'NO_SONG' ), '' );
check( 'photo clean no song with dot', Songpress_PhotoChart::clean( " no_song.\n" ), '' );
check( 'photo clean empty', Songpress_PhotoChart::clean( '' ), '' );
check( 'photo files one', Songpress_PhotoChart::files( array( 'tmp_name' => '/t/a', 'size' => 5, 'error' => 0 ) ), array( array( 'tmp_name' => '/t/a', 'size' => 5, 'error' => 0 ) ) );
check( 'photo files several', Songpress_PhotoChart::files( array( 'tmp_name' => array( '/t/a', '/t/b' ), 'size' => array( 5, 6 ), 'error' => array( 0, 1 ) ) ), array( array( 'tmp_name' => '/t/a', 'size' => 5, 'error' => 0 ), array( 'tmp_name' => '/t/b', 'size' => 6, 'error' => 1 ) ) );
check( 'photo files none', Songpress_PhotoChart::files( null ), array() );
check( 'photo text keeps lines and tabs', Songpress_PhotoChart::text_in( "  G\tC\r\nWalking down\r\n " ), "G\tC\nWalking down" );
check( 'photo text drops control characters', Songpress_PhotoChart::text_in( "a\x00b\x07c\x1Bd\x7F" ), 'abcd' );
check( 'photo text keeps accents', Songpress_PhotoChart::text_in( "\u{00E9}t\u{00E9}" ), "\u{00E9}t\u{00E9}" );
check( 'photo text is capped', strlen( Songpress_PhotoChart::text_in( str_repeat( 'a', Songpress_PhotoChart::MAX_TEXT + 50 ) ) ), Songpress_PhotoChart::MAX_TEXT );
check( 'photo text empty', Songpress_PhotoChart::text_in( " \n\t" ), '' );
$pt = Songpress_PhotoChart::body_text( "G  C\nla la" );
check( 'photo document body sends text, no pictures', $pt['messages'][1]['content'], "Write the song in this document in ChordPro. The document's text:\n\nG  C\nla la" );
check( 'photo document body same model and prompt', array( $pt['model'], $pt['messages'][0]['content'] ), array( Songpress_PhotoChart::MODEL, Songpress_PhotoChart::prompt() ) );
check( 'photo prompt explains chords over words in a document', false !== strpos( Songpress_PhotoChart::prompt(), 'plain text of a document' ), true );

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

// ChordPro: one directive to a line; a line of tags as the sheet shows them is read as its tags
check( 'chordpro: a line of tags is split', Songpress_ChordPro::standard( "{time: 4/4} | {tempo: 76} | {key: G}\n[G]la | la" ), "{time: 4/4}\n{tempo: 76}\n{key: G}\n[G]la | la" );
check( 'chordpro: lyrics leave the line of tags out', Songpress_ChordPro::to_lyrics( "{title: X}\n{time: 4/4} | {tempo: 76} | {key: G}\n[G]la" ), 'la' );
$cpj = Songpress_ChordPro::render( "{time: 4/4} | {key: G}\n{meta: composer Adam Page}\n[G]la" );
check( 'chordpro: the tags of a line of tags show, and a meta composer too', array( false !== strpos( $cpj, 'Time 4/4' ), false !== strpos( $cpj, 'Key G' ), false !== strpos( $cpj, 'Adam Page' ), false !== strpos( $cpj, '{' ) ), array( true, true, true, false ) );
// ChordPro: tags, labels, tags for other instruments and guitar tab, as chordpro.org has them (Songpress_ChordPro::read, the same reader as assets/chordpro-tags.js)
$cpt = static function ( $l ) {
	$t = Songpress_ChordPro::tag( $l );
	return $t ? $t['name'] . '=' . $t['value'] : null;
};
check( 'chordpro tag: colon, space, capitals, short code, meta', array_map( $cpt, array( '{title: A b}', '{title A b}', '{ Title : A }', '{soc}', '{sov: Verse 1}', '{meta composer Ann}', '{start_of_part2}', '{cb}', '{cb: x}' ) ), array( 'title=A b', 'title=A b', 'title=A', 'start_of_chorus=', 'start_of_verse=Verse 1', 'composer=Ann', 'start_of_part2=', 'column_break=', 'comment_box=x' ) );
check( 'chordpro tag: a lyric is none, an unknown one has no name', array_map( $cpt, array( '[G]la {x}', '{a} word {b}', '{$x 1}', '{+pdf.x: 1}' ) ), array( null, null, '=', '=' ) );
check( 'chordpro label', array_map( array( 'Songpress_ChordPro', 'label' ), array( 'label="Verse 1"', "label='Verse 1'", 'label=Outro', 'cc="D" label="V 2"', 'cc="D"', 'Verse 1', 'label="A\\nB"', "label=\u{201c}Verse 1\u{201d}" ) ), array( 'Verse 1', 'Verse 1', 'Outro', 'V 2', '', 'Verse 1', "A\nB", 'Verse 1' ) );
$cpx = "{title My Song}\n{start_of_verse label=\"Verse 1\"}\n[G]la\n{eov}\n{comment-ukulele: strum}\n{comment-guitar: mute}\n{sov-ukulele}\n[C]uke\n{eov}\n{foo 1}\n{chorus: label=\"Last\"}\n{sot}\ne|-[0]-3-|\n{c: x}\n{eot}\n[C]lo";
check( 'chordpro: chords over words', Songpress_ChordPro::to_chords_lyrics( $cpx ), "My Song\n[Verse 1]\nG\nla\n[mute]\n[Last]\ne|-[0]-3-|\n{c: x}\nC\nlo" );
check( 'chordpro: lyrics have no tab and no tags', Songpress_ChordPro::to_lyrics( $cpx ), "la\n\nlo" );
$cph = Songpress_ChordPro::render( $cpx );
check( 'chordpro: the web page', array( false !== strpos( $cph, '<h3 class="sp-cp-title">My Song</h3>' ), false !== strpos( $cph, '<p class="sp-cp-label">Verse 1</p>' ), false !== strpos( $cph, '<p class="sp-cp-comment">Last</p>' ), false !== strpos( $cph, "<pre class=\"sp-cp-tab\">e|-[0]-3-|\n{c: x}\n</pre>" ), false !== strpos( $cph, 'uke' ), false !== strpos( $cph, 'foo' ), substr_count( $cph, '<div' ) === substr_count( $cph, '</div>' ) ), array( true, true, true, true, false, false, true ) );

// the rest of the standard, the same as the sheet reads it (0.72.328): joined lines, code for other programs, grids, words over the line, {transpose}
$cp2 = "{title: One}\n{key: G}\n[G]Long \\\n   [C]line\n{start_of_abc}\nX:1\n{end_of_abc}\n{start_of_ly: Tune}\nc4\n{end_of_ly}\n{start_of_textblock: Story}\nOnce [upon] a time\n{end_of_textblock}\n{start_of_grid: 4x4 Intro}\nA | G . D/F# ~Em | C |s d u|\n{end_of_grid}\n[*Slowly]Go [Am]on";
check( 'chordpro: chords over words, with joined lines, a text block, a grid and words over the line; no code', Songpress_ChordPro::to_chords_lyrics( $cp2 ), "One\nG    C\nLong line\n[Story]\nOnce [upon] a time\n[Intro]\nA | G . D/F# ~Em | C |s d u|\nSlowly Am\nGo on" );
check( 'chordpro: lyrics have only what is sung', Songpress_ChordPro::to_lyrics( $cp2 ), "Long line\n\nGo on" );
$cph = Songpress_ChordPro::render( $cp2 . "\n{new_song}\n{t: Two}\n{arranger: Cy Coe}\n{comment: a}\n{soi}" );
check( 'chordpro: the web page has the same', array( false !== strpos( $cph, 'X:1' ), false !== strpos( $cph, 'Tune' ), false !== strpos( $cph, "<pre class=\"sp-cp-tab\">Once [upon] a time\n</pre>" ), false !== strpos( $cph, "<pre class=\"sp-cp-tab\">A | G . D/F# ~Em | C |s d u|\n</pre>" ), false !== strpos( $cph, '<span class="sp-cp-ch">Slowly</span>' ), false !== strpos( $cph, '>Intro<' ), false !== strpos( $cph, 'Cy Coe' ), substr_count( $cph, '<div' ) === substr_count( $cph, '</div>' ) ), array( false, false, true, true, true, true, true, true ) );
$cpt = static function ( $t ) { return Songpress_ChordPro::to_chords_lyrics( $t ); };
check( 'chordpro: transpose up spells with sharps, down with flats', array( $cpt( "{transpose: 1}\n[G]a" ), $cpt( "{transpose: -1}\n[G]a" ), $cpt( "{transpose: 1f}\n[G]a" ), $cpt( "{transpose: -1s}\n[G/B]a" ) ), array( "G#\na", "Gb\na", "Ab\na", "F#/A#\na" ) );
check( 'chordpro: each transpose goes on top of the last, an empty one takes it away', $cpt( "{transpose: 2}\n[G]a\n{transpose: 1}\n[G]b\n{transpose}\n[G]c\n{transpose}\n[G]d" ), "A\na\nA#\nb\nA\nc\nG\nd" );
check( 'chordpro: transpose as the key asks', array( $cpt( "{key: C}\n{transpose: 5k}\n[C]a [F]b" ), $cpt( "{key: C}\n{transpose: 2k}\n[E]a" ) ), array( "F Bb\na b", "F#\na" ) );
check( 'chordpro: transpose moves a grid and leaves words alone', $cpt( "{transpose: 2}\n{sog}\nA | G . C~D | x2\n{eog}\n[Chorus] [*Fast]la" ), "A | A . D~E | x2\nChorus Fast\n la" );
check( 'chordpro: transpose reads the real sharp and flat signs', $cpt( "{transpose: 1}\n[E\u{266d}]a\n[F\u{266f}m]b" ), "E\na\nGm\nb" );
check( 'chordpro: transpose moves the chords in a comment', $cpt( "{transpose: 2}\n{c: play [G], [*soft]}" ), '[play [A], [*soft]]' );
check( 'chordpro: a new song starts untransposed', $cpt( "{transpose: 2}\n[G]a\n{ns}\n[G]b" ), "A\na\n\nG\nb" );

echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
exit( $fail ? 1 : 0 );
