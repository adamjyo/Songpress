<?php
// Checks that the ChordPro tool shows Photo to ChordPro only to someone logged in who may use it, in the plain tool, the
// work editor's tool (embed) and the Transcriber, and never in the sheet view. Run: php tests/photochart-page.php
define( 'ABSPATH', '/' );
define( 'SONGPRESS_URL', '/wp-content/plugins/songpress/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
$GLOBALS['sp_in'] = false;
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_kses_post( $s ) { return $s; }
function nocache_headers() {}
function get_bloginfo() { return 'Site'; }
function get_option( $k, $d = false ) { return 'songpress_groq_key' === $k ? 'gsk_test' : $d; }
function wp_parse_args( $a, $d ) { return array_merge( $d, $a ); }
function absint( $n ) { return abs( (int) $n ); }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function home_url( $p ) { return 'https://site.test' . $p; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function is_user_logged_in() { return $GLOBALS['sp_in']; }
function songpress_public_donate_link() { return ''; }
class Songpress_Caps { static function can( $p ) { return $GLOBALS['sp_in']; } }
class Songpress_Screens { static function url( $s ) { return '/settings'; } }
class Songpress_Access { static function app_url() { return '/app'; } }
class Songpress_Transcriber {
	const KEY = 'songpress_groq_key';
	static function can_use() { return is_user_logged_in() && Songpress_Caps::can( 'edit_own' ); }
	static function has_key() { return true; }
	static function panel() { return '<section id="ct-tr"></section>'; }
	static function config() { return array(); }
}
require __DIR__ . '/../includes/class-chordtool.php';
require __DIR__ . '/../includes/class-photochart.php';

$fail = 0; $n = 0;
function check( $name, $got, $want ) {
	global $fail, $n; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}
// render() ends with exit, so each page is drawn by a second run of this file: php tests/photochart-page.php IN TR QUERY
if ( isset( $argv[1] ) ) {
	$GLOBALS['sp_in'] = '1' === $argv[1];
	parse_str( $argv[3] ?? '', $_GET );
	@Songpress_ChordTool::render( '1' === $argv[2] ); // phpcs:ignore -- header() in the CLI
}
function page( $in, $tr, $get = array() ) {
	return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . ( $in ? '1' : '0' ) . ' ' . ( $tr ? '1' : '0' ) . ' ' . escapeshellarg( http_build_query( $get ) ) );
}
function has( $h, $s ) { return false !== strpos( $h, $s ); }

$out = page( false, false );
check( 'logged out: no photo button', has( $out, 'id="ct-photo"' ), false );
check( 'logged out: no camera button', has( $out, 'id="ct-camera"' ), false );
check( 'logged out: no photo script', has( $out, 'photochart.js' ), false );
check( 'logged out: no nonce on the page', has( $out, 'nonce-songpress_photo' ), false );
check( 'logged out: says it never leaves the browser', has( $out, 'Works in your browser only.' ), true );

$in = page( true, false );
check( 'logged in: photo button takes several pictures, PDFs, Pages and Word files', has( $in, '<input type="file" id="ct-photo" accept="image/*,.pdf,application/pdf,.pages,.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple hidden>' ), true );
check( 'logged in: camera button opens the back camera', has( $in, '<input type="file" id="ct-camera" accept="image/*" capture="environment" hidden>' ), true );
check( 'logged in: plain words on the button', has( $in, 'Photo or file → ChordPro' ), true );
check( 'logged in: the browser is told where the PDF reader is', has( $in, 'assets\\/vendor\\/pdfjs\\/' ), true );
check( 'logged in: config before the script', strpos( $in, 'window.SP_PHOTO=' ) < strpos( $in, 'photochart.js?v=9.9.9' ), true );
check( 'logged in: after the chord tool script', strpos( $in, 'chordtool.js?v=' ) < strpos( $in, 'photochart.js?v=' ), true );
check( 'logged in: has its own nonce', has( $in, '"nonce":"nonce-songpress_photo"' ), true );
check( 'logged in: never the key', has( $in, 'gsk_test' ), false );
check( 'logged in: a place for messages', has( $in, 'id="ct-photomsg"' ), true );
check( 'logged in: says the photo or document goes to Groq', has( $in, 'sends the photo or document to Groq' ), true );

$em = page( true, false, array( 'embed' => '1' ) );
check( 'work editor tool: photo button', has( $em, 'id="ct-photo"' ), true );

$tr = page( true, true );
check( 'transcriber: photo icon button', has( $tr, 'class="ct-b ct-ib ct-photo"' ), true );
check( 'transcriber: camera icon button', has( $tr, 'class="ct-b ct-ib ct-cam"' ), true );
check( 'transcriber: photo script', has( $tr, 'photochart.js' ), true );

$sv = page( true, false, array( 'sheet' => '1' ) );
check( 'sheet view: no photo buttons', has( $sv, 'id="ct-photo"' ), false );

// the section palette (Verse 1 … New page) sits over the chart box in the tool, the work editor's tool and the Transcriber
foreach ( array( 'tool' => $out, 'work editor tool' => $em, 'transcriber' => $tr ) as $w => $h ) {
	check( "$w: section palette over the chart box", has( $h, '<div class="sp-secpal" data-for="ct-text"' ) && strpos( $h, 'class="sp-secpal"' ) < strpos( $h, '<textarea id="ct-text"' ), true );
	check( "$w: its script once", substr_count( $h, 'window.SPSections = root.SPSections' ) + substr_count( $h, 'root.SPSections = root.SPSections' ), 1 );
}
check( 'palette: the eight sections in order', preg_match_all( '/data-sec="([a-z0-9]+)"/', $out, $m ) ? implode( ',', array_slice( $m[1], 0, 8 ) ) : '', 'verse1,verse2,chorus,bridge,verse3,refrain,column,page' );
check( 'palette: chips can be dragged and reached by keyboard', has( $out, 'role="button" tabindex="0" draggable="true" data-sec="verse1" title="{start_of_verse: Verse 1}"' ), true );
check( 'palette: new column and new page tags', has( $out, 'title="{column_break}">New column' ) && has( $out, 'title="{new_page}">New page' ), true );
check( 'sheet view: no palette', has( $sv, 'class="sp-secpal"' ), false );

echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
exit( $fail ? 1 : 0 );
