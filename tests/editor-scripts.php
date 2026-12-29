<?php
// Prints the editor's inline scripts (autosave, the editor's own script, the one-page sections script) and the
// Previous / Next guard script as JSON, for tests/step-guard.js and tests/editor-sections.js, and the cover art boxes for
// tests/editor-cover.js, and the audio boxes for tests/editor-player.js and tests/editor-download.js.
// Run by those tests: php tests/editor-scripts.php
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
function wp_json_encode( $v ) { return json_encode( $v ); }
function __( $s ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'nonce'; }
function esc_html( $s ) { return esc_attr( $s ); }
function esc_html__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return esc_attr( $s ); }
function wp_get_attachment_image_url( $id ) { return 'https://site.test/art-' . (int) $id . '.jpg'; }
function wp_get_original_image_url( $id ) { return 'https://site.test/up/art-' . (int) $id . '-original.png'; }
function wp_basename( $p ) { return basename( $p ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
class Songpress_Caps { public static function can( $c ) { return false; } }
require SONGPRESS_DIR . 'includes/class-serial.php';
require SONGPRESS_DIR . 'includes/class-songs.php';
require SONGPRESS_DIR . 'includes/class-archive-names.php';
require SONGPRESS_DIR . 'includes/class-media.php';
require SONGPRESS_DIR . 'includes/class-editor.php';
require SONGPRESS_DIR . 'includes/class-filters.php';
require SONGPRESS_DIR . 'includes/class-steps.php';
$m = new ReflectionMethod( 'Songpress_Editor', 'autosave_script' );
$m->setAccessible( true );
$e = new ReflectionMethod( 'Songpress_Editor', 'script' );
$e->setAccessible( true );
$x = new ReflectionMethod( 'Songpress_Editor', 'sections_script' );
$x->setAccessible( true );
$c = new ReflectionMethod( 'Songpress_Editor', 'cover_box' );
$c->setAccessible( true );
$covers = array();
foreach ( array(
	'no_release'    => array( 'version_no' => 0, 'rollup' => 1, 'art_id' => 0 ), // an original work whose versions carry the releases
	'original'      => array( 'version_no' => 0, 'rollup' => 0, 'art_id' => 0 ),
	'version'       => array( 'version_no' => 1, 'rollup' => 0, 'art_id' => 0 ),
	'original_removed' => array( 'version_no' => 0, 'rollup' => 0, 'art_id' => null ), // the cover was removed and saved
	'version_removed'  => array( 'version_no' => 1, 'rollup' => 0, 'art_id' => null ),
	'version_cover' => array( 'version_no' => 1, 'rollup' => 0, 'art_id' => 7 ),
) as $k => $row ) {
	$covers[ $k ] = $c->invoke( null, (object) ( $row + array( 'id' => 5, 'art_url' => '', 'serial' => '2546-01', 'title' => 'Rest Awhile' ) ) );
}
$covers['new_work'] = $c->invoke( null, null );
$a = new ReflectionMethod( 'Songpress_Editor', 'media_box' );
$a->setAccessible( true );
$audio = array(
	'none' => $a->invoke( null, 'audio', 'Audio', 'audio/*', 0, '' ),
	'song' => $a->invoke( null, 'audio', 'Audio', 'audio/*', 0, 'https://site.test/up/song.mp3' ),
);
echo json_encode( array( 'covers' => $covers, 'audio' => $audio, 'autosave' => $m->invoke( null ), 'editor' => $e->invoke( null ), 'sections' => $x->invoke( null ), 'guard' => method_exists( 'Songpress_Steps', 'guard_js' ) ? Songpress_Steps::guard_js() : '' ) );
