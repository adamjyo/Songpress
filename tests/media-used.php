<?php
/**
 * Settings > Media: a picture the art tool uses (in a project, a saved element, a band logo or a template) is in use. It says so, is left
 * out of "Not used anywhere", and cannot be deleted there. Runs the real screen and the real delete on a small in-memory site.
 * Run: php tests/media-used.php
 */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return (string) $s; }
function sanitize_key( $s ) { return strtolower( (string) $s ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function add_query_arg() { return '/songs/'; }
function remove_query_arg() { return '/songs/'; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_nonce_field() { return ''; }
function check_admin_referer() { return true; }
function current_user_can() { return true; }
function selected( $a, $b ) { return $a === $b ? ' selected' : ''; }
function size_format( $n ) { return $n . ' B'; }
function get_date_from_gmt() { return '2026-12-01'; }
function wp_normalize_path( $p ) { return $p; }
function wp_basename( $p ) { return basename( $p ); }
function wp_parse_url( $u, $part ) { return parse_url( $u, $part ); }
function wp_upload_dir() { return array( 'basedir' => '/nowhere', 'baseurl' => 'https://site.test/wp-content/uploads' ); }
function get_theme_mod() { return 0; }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function get_posts() { return array_values( $GLOBALS['files'] ); }
function get_post( $id ) { return $GLOBALS['files'][ $id ] ?? null; }
function get_post_meta( $id ) { return $GLOBALS['files'][ $id ]->file; }
function wp_get_attachment_url( $id ) { return 'https://site.test/wp-content/uploads/' . $GLOBALS['files'][ $id ]->file; }
function wp_get_attachment_image_url( $id ) { return wp_get_attachment_url( $id ); }
function wp_delete_attachment( $id ) { $GLOBALS['deleted'][] = $id; return true; }
function wp_safe_redirect() { throw new Gone(); }
class Gone extends Exception {}
class Songpress_Caps { static function can() { return true; } }
class Songpress_Audit { static function log() {} }
class Songpress_Editor { static function list_url() { return '/songs/'; } }
class Songpress_Install { static function table( $t ) { return $t; } }
class Db {
	public $posts = 'posts', $queries = 0, $pdo;
	function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ ) );
		$this->pdo->sqliteCreateFunction( 'CONCAT_WS', function ( $by, ...$a ) { return implode( $by, $a ); } );
		$this->pdo->exec( 'CREATE TABLE songs (id INTEGER PRIMARY KEY, art_id INT, audio_id INT); CREATE TABLE profiles (id INTEGER PRIMARY KEY, photo_id INT); CREATE TABLE posts (post_type TEXT, post_status TEXT, post_content TEXT, post_excerpt TEXT); CREATE TABLE art (id INTEGER PRIMARY KEY, name TEXT, layers TEXT, preview_id INT DEFAULT 0, preview_url TEXT)' );
	}
	function prepare( $q, ...$a ) { return vsprintf( $q, $a ); }
	function get_results( $q ) { $this->queries++; return $this->pdo->query( $q )->fetchAll(); }
	function get_col( $q ) { $this->queries++; return $this->pdo->query( $q )->fetchAll( PDO::FETCH_COLUMN ); }
	function project( $layers, $preview = '' ) { $this->pdo->prepare( 'INSERT INTO art (name, layers, preview_url) VALUES (?, ?, ?)' )->execute( array( 'P', is_string( $layers ) ? $layers : json_encode( $layers ), $preview ) ); }
}
require SONGPRESS_DIR . 'includes/class-library.php';
require SONGPRESS_DIR . 'includes/class-art.php';

function up( $file, $site = 'https://site.test' ) { return $site . '/wp-content/uploads/' . $file; }
function pic( $src ) { return array( 'type' => 'image', 'name' => 'Pic', 'src' => $src ); }
$files = array();
foreach ( array(
	1  => '2026/12/lanterns.jpg',      // in a project, as it is
	2  => '2026/12/nothing.jpg',       // used by nothing
	3  => '2026/12/hidden.png',        // in a project, on a layer switched off
	4  => '2026/12/big-scaled.jpg',    // WordPress keeps a smaller copy of a big photo; the project has the full-size one
	5  => '2026/12/small.png',         // in a project, as one of WordPress's smaller sizes
	6  => '2026/12/finished.png',      // the finished picture of a project
	7  => '2026/12/star.png',          // a saved element
	8  => '2026/12/band.svg',          // a band logo
	9  => '2026/12/frame.png',         // in a template
	10 => '2025/03/lanterns.jpg',      // another file with the name of one in a project
	11 => '2026/11/my photo é.jpg',    // spaces and accents, written %20 and so on in the project
	12 => '2026/11/moved.jpg',         // in a project saved when the site was somewhere else
	13 => '2026/11/turned-e1766900000123.jpg', // turned around in WordPress after it went into a project
	14 => '2026/11/late.jpg',          // in the last of very many projects
	15 => '2026/11/cover.jpg',         // the cover of a work, and in a project too
	16 => '2026/11/old-studio.jpg',    // in a project brought in from the old studio, which kept more under "meta"
	17 => '2026/11/typed.jpg',         // only typed as words on a project
) as $id => $file ) {
	$files[ $id ] = (object) array( 'ID' => $id, 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_date_gmt' => '', 'file' => $file );
}
$deleted = array();
$wpdb    = new Db();
$wpdb->pdo->exec( 'INSERT INTO songs (art_id, audio_id) VALUES (15, 0)' );
$wpdb->project( array( array( 'type' => 'canvas' ), pic( up( '2026/12/lanterns.jpg' ) ), pic( up( '2026/12/hidden.png' ) ) + array( 'visible' => 0 ), pic( up( '2026/12/big.jpg' ) ), pic( up( '2026/12/small-300x300.png' ) ) ), up( '2026/12/finished.png' ) );
$wpdb->project( array( pic( up( '2026/11/my%20photo%20%C3%A9.jpg', 'http://site.test' ) ), pic( 'https://old.test/blog/files/2026/11/moved.jpg' ), pic( up( '2026/11/turned.jpg' ) ), pic( up( '2026/11/cover.jpg' ) ) ) );
$wpdb->project( array( pic( up( '2026/11/old-studio.jpg' ) ) + array( 'meta' => array( 'x' => 5 ) ), array( 'type' => 'text', 'text' => 'typed.jpg' ) ) );
$wpdb->project( 'not a list of layers' );
$wpdb->project( '' );
for ( $i = 0; $i < 1200; $i++ ) {
	$wpdb->project( array( pic( up( '2024/01/p' . $i . '.jpg' ) ) ) );
}
$wpdb->project( array( pic( up( '2026/11/late.jpg' ) ) ) );
$options = array( 'songpress_art_lib' => array(
	'el'   => array( array( 'id' => 'a', 'name' => 'Star', 'layer' => pic( up( '2026/12/star.png' ) ) ), array( 'id' => 'b', 'name' => 'Words', 'layer' => array( 'type' => 'text', 'text' => 'hi' ) ) ),
	'logo' => array( array( 'id' => 'c', 'name' => 'Band', 'url' => up( '2026/12/band.svg' ) ) ),
	'tpl'  => array( array( 'id' => 'd', 'name' => 'Frame', 'layers' => array( pic( up( '2026/12/frame.png' ) ) ) ) ),
) );

$n = 0; $bad = 0;
function check( $name, $got, $want ) {
	global $n, $bad;
	$n++;
	if ( $got !== $want ) { $bad++; echo "FAIL $name\n  got  " . json_encode( $got ) . "\n  want " . json_encode( $want ) . "\n"; }
}
function why( $id ) { return Songpress_Library::used_reason( $id, $GLOBALS['files'][ $id ]->file ); }
function listed( $use ) { $_GET = array( 'muse' => $use ); preg_match_all( '~name="ids\[\]" value="(\d+)"~', Songpress_Library::render(), $m ); return array_map( 'intval', $m[1] ); }

check( 'a picture on a project says so', why( 1 ), 'Used in an art project' );
check( 'a picture nothing uses is still free', why( 2 ), '' );
check( 'a layer switched off counts', why( 3 ), 'Used in an art project' );
check( "a big photo WordPress made a smaller copy of", why( 4 ), 'Used in an art project' );
check( "one of WordPress's smaller sizes", why( 5 ), 'Used in an art project' );
check( 'the finished picture of a project', why( 6 ), 'Used in an art project' );
check( 'a saved element', why( 7 ), 'Saved as an element in the art tool' );
check( 'a band logo', why( 8 ), 'Band logo in the art tool' );
check( 'a picture in a template', why( 9 ), 'Used in an art template' );
check( 'the same name in another folder is another picture', why( 10 ), '' );
check( 'spaces and accents', why( 11 ), 'Used in an art project' );
check( 'a project from before the site moved', why( 12 ), 'Used in an art project' );
check( 'a picture turned around in WordPress later', why( 13 ), 'Used in an art project' );
check( 'every project is looked at, however many there are', why( 14 ), 'Used in an art project' );
check( 'a cover still says it is a cover', why( 15 ), 'Cover of a work' );
check( 'a project from the old studio', why( 16 ), 'Used in an art project' );
check( 'words on a project are not a picture', why( 17 ), '' );
check( '"Not used anywhere" has only what nothing uses', listed( 'unused' ), array( 2, 10, 17 ) );
check( '"In use" has the rest', listed( 'used' ), array( 1, 3, 4, 5, 6, 7, 8, 9, 11, 12, 13, 14, 15, 16 ) );
$_GET = array();
$html = Songpress_Library::render();
check( 'the picture is locked, with its reason', 1 === preg_match( '~<li class="spl-item locked"><label class="spl-pick"><input type="checkbox" name="ids\[\]" value="1" disabled.*?<em class="spl-lock">Used in an art project</em></li>~', $html ), true );
$_POST = array( 'ids' => array_keys( $files ) );
try { Songpress_Library::handle_delete(); } catch ( Gone $e ) {} // phpcs:ignore
check( 'asked to delete everything, only what nothing uses goes', $deleted, array( 2, 10, 17 ) );
check( 'the art is read once, a few hundred projects at a time', $wpdb->queries < 15, true );

echo $bad ? "$bad of $n failed\n" : "media-used: all $n passed\n";
exit( $bad ? 1 : 0 );
