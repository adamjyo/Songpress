<?php
/**
 * The art tool works on the work you came from: whichever project you open, the picture goes on that work, and the work the project
 * was made for keeps its project and its cover. Runs the real page, the real save and the real links on a small in-memory catalog.
 * Run: php tests/art-target.php          As a page for tests/art-target.js: php tests/art-target.php page "art=1&for=8"
 */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
define( 'SONGPRESS_URL', '/wp-content/plugins/songpress/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return str_replace( '&', '&amp;', (string) $s ); }
function esc_url_raw( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return (string) $s; }
function sanitize_key( $s ) { return strtolower( (string) $s ); }
function sanitize_hex_color( $s ) { return preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $s ) ? $s : null; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function get_option( $k, $d = false ) { return $d; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function current_time() { return '2026-01-02 03:04:05'; }
function get_current_user_id() { return 1; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function wp_nonce_field() { return ''; }
function check_ajax_referer() { return true; }
function wp_get_referer() { return $_SERVER['REQUEST_URI']; }
function wp_validate_redirect( $u, $d = '' ) { return '' !== (string) $u ? $u : $d; }
function wp_max_upload_size() { return 64000000; }
function wp_send_json_success( $d ) { throw new Reply( json_encode( $d ) ); }
function wp_send_json_error( $d ) { throw new Reply( json_encode( array( 'error' => $d ) ) ); }
class Reply extends Exception {}
/* the address helpers keep whatever else the address holds, as WordPress's do; with no address they start from the page's own */
function args( $url, $set ) {
	$url = false === $url ? $_SERVER['REQUEST_URI'] : $url;
	$at  = strpos( $url, '?' );
	parse_str( false === $at ? '' : substr( $url, $at + 1 ), $q );
	foreach ( $set as $k => $v ) {
		if ( null === $v || false === $v ) { unset( $q[ $k ] ); } else { $q[ $k ] = $v; }
	}
	return ( false === $at ? $url : substr( $url, 0, $at ) ) . ( $q ? '?' . http_build_query( $q ) : '' );
}
function add_query_arg( $k, $v = false, $u = false ) { return is_array( $k ) ? args( $v, $k ) : args( $u, array( $k => $v ) ); }
function remove_query_arg( $k, $u = false ) { return args( $u, array_fill_keys( (array) $k, null ) ); }
class Songpress_Caps { static function can() { return true; } static function can_edit_song() { return true; } }
class Songpress_Media { static function is_rollup() { return false; } }
class Songpress_Install { static function table( $t ) { return $t; } }
class Songpress_Songs {
	static $all = array( 7 => array( '1201-01', 'Paper Lanterns' ), 8 => array( '1305-08', 'Slow Harbor' ), 9 => array( '1406-02', 'Field of Radios' ) );
	static function get( $id ) { return isset( self::$all[ $id ] ) ? (object) array( 'id' => $id, 'serial' => self::$all[ $id ][0], 'title' => self::$all[ $id ][1], 'art_prompt' => '', 'art_id' => 0 ) : null; }
}
class Db {
	public $prefix = '', $insert_id = 0, $art = array(), $args = array();
	function prepare( $q, ...$a ) { $this->args = $a; return $q; }
	function row( $id ) { return isset( $this->art[ $id ] ) ? (object) ( array( 'id' => $id ) + $this->art[ $id ] ) : null; }
	function get_row() { return $this->row( (int) $this->args[0] ); }
	function get_results() { $o = array(); foreach ( $this->art as $id => $r ) { $r = $this->row( $id ); $s = Songpress_Songs::get( $r->song_id ); $r->serial = $s ? $s->serial : null; $o[] = $r; } return $o; }
	function get_var( $q ) {
		if ( strpos( $q, 'serial' ) ) { foreach ( Songpress_Songs::$all as $id => $s ) { if ( $s[0] === $this->args[0] ) { return $id; } } return null; }
		$hit = null; foreach ( $this->art as $id => $r ) { if ( (int) $r['song_id'] === (int) $this->args[0] ) { $hit = $id; } } return $hit;
	}
	function update( $t, $row, $w ) { $this->art[ $w['id'] ] = $row + $this->art[ $w['id'] ]; }
	function insert( $t, $row ) { $this->insert_id = max( array_keys( $this->art ) ) + 1; $this->art[ $this->insert_id ] = $row + array( 'preview_url' => '' ); }
}
require SONGPRESS_DIR . 'includes/class-serial.php';
require SONGPRESS_DIR . 'includes/class-journal.php';
require SONGPRESS_DIR . 'includes/class-editor.php';
require SONGPRESS_DIR . 'includes/class-art.php';

/* project 1 belongs to Paper Lanterns, 2 to Slow Harbor, 3 to no work */
function catalog() {
	$GLOBALS['wpdb'] = new Db();
	foreach ( array( 1 => array( 7, 'Lantern art' ), 2 => array( 8, 'Harbor art' ), 3 => array( 0, 'Loose art' ) ) as $id => $p ) {
		$GLOBALS['wpdb']->art[ $id ] = array( 'song_id' => $p[0], 'name' => $p[1], 'layers' => json_encode( array( array( 'type' => 'canvas', 'name' => 'Canvas' ), array( 'type' => 'text', 'name' => 'T', 'text' => $p[1] ) ) ), 'preview_url' => '/p' . $id . '.png', 'updated_at' => '' );
	}
}
function visit( $url ) { // open an address the way the browser would
	$_SERVER['REQUEST_URI'] = $url;
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $_GET );
	$_REQUEST = $_GET;
	return Songpress_Art::render();
}
function cfg( $html ) { preg_match( '~id="spa-cfg">(.*?)</script>~s', $html, $m ); return json_decode( $m[1], true ); }
function href( $html, $re ) { return preg_match( $re, $html, $m ) ? html_entity_decode( $m[1] ) : ''; }
function row( $html, $pid ) { return href( $html, '~<li data-id="' . $pid . '".*?<a href="([^"]*)"~' ); }
function on( $html ) { $c = cfg( $html ); return array( $c['id'], $c['serial'], $c['layers'][1]['text'] ?? '' ); }
function save( $html, $serial = null ) { // what the page posts
	$c = cfg( $html );
	$_POST = array( 'id' => $c['id'], 'name' => $c['name'], 'serial' => $serial ?? $c['serial'], 'layers' => json_encode( $c['layers'] ), 'for' => $c['for'] ?? 0 );
	$_REQUEST = $_POST + array( 'action' => 'songpress_art_save' );
	try { Songpress_Art::ajax_save(); } catch ( Reply $r ) { return json_decode( $r->getMessage(), true ); }
}
function owners() { return array_map( function ( $r ) { return (int) $r['song_id']; }, $GLOBALS['wpdb']->art ); }
function tool( $song ) { return Songpress_Editor::art_url( $song ); }

catalog();
if ( 'page' === ( $argv[1] ?? '' ) ) {
	echo visit( '/songs/?sp_page=art&' . $argv[2] );
	return;
}
$n = 0; $bad = 0;
function check( $name, $got, $want ) {
	global $n, $bad;
	$n++;
	if ( $got !== $want ) { $bad++; echo "FAIL $name\n  got  " . json_encode( $got ) . "\n  want " . json_encode( $want ) . "\n"; }
}

/* 1. The address of the art made before must not come along. New art for 1201-01, Back to its editor, on to another work, its art tool. */
$html = visit( '/songs/?sp_page=art&art=new&from=2&to=1201-01' );
check( 'a copy for 1201-01 shows 1201-01', cfg( $html )['serial'], '1201-01' );
$_SERVER['REQUEST_URI'] = str_replace( 'sp_edit=7', 'sp_edit=9', href( $html, '~id="spa-back" href="([^"]*)"~' ) );
check( 'the next work: no leftovers of the last art in its address', $_SERVER['REQUEST_URI'], '/songs/?sp_edit=9' );
check( 'the next work: the art tool opens on it', on( visit( tool( 9 ) ) ), array( 0, '1406-02', '' ) );
$_SERVER['REQUEST_URI'] = '/songs/?art=new&from=2&to=1201-01&sp_edit=9'; // an address the app already remembers
check( 'an address left over from before opens on the right work too', on( visit( tool( 9 ) ) ), array( 0, '1406-02', '' ) );

/* 2. Every project opened from there is for the work you came from. */
$_SERVER['REQUEST_URI'] = '/songs/?sp_edit=8';
$html = visit( tool( 8 ) );
check( 'a work with art opens its own project', on( $html ), array( 2, '1305-08', 'Harbor art' ) );
$html = visit( row( $html, 1 ) );
check( "another work's project: its picture, on this work, as a new project", on( $html ), array( 0, '1305-08', 'Lantern art' ) );
check( 'it is named after this work', cfg( $html )['name'], 'Slow Harbor' );
check( 'it says whose project it is a copy of', cfg( $html )['copy'], array( 'name' => 'Lantern art', 'serial' => '1201-01' ) );
check( 'it has no Delete button, which would delete the other project', strpos( $html, 'songpress_art_delete' ), false );
check( 'Back goes to the work you came from', href( $html, '~id="spa-back" href="([^"]*)"~' ), '/songs/?sp_edit=8' );
$html = visit( row( $html, 3 ) );
check( 'then a project with no work', on( $html ), array( 0, '1305-08', 'Loose art' ) );
$html = visit( row( $html, 2 ) );
check( 'then its own project again: the project itself', array( on( $html ), cfg( $html )['copy'] ), array( array( 2, '1305-08', 'Harbor art' ), null ) );
$html = visit( href( $html, '~<a class="spa-plus" href="([^"]*)"~' ) );
check( 'then + for new art', on( $html ), array( 0, '1305-08', '' ) );
$html = visit( row( $html, 1 ) );
check( 'a reload stays', on( visit( $_SERVER['REQUEST_URI'] ) ), array( 0, '1305-08', 'Lantern art' ) );

/* 3. Saving leaves the other work's project alone. */
$was = $GLOBALS['wpdb']->art[1];
$r   = save( $html );
check( 'saved as a new project of this work', array( $r['id'], $r['song_id'] ), array( 4, 8 ) );
check( "the other work's project is untouched", $GLOBALS['wpdb']->art[1], $was );
check( 'each project is where it was', owners(), array( 1 => 7, 2 => 8, 3 => 0, 4 => 8 ) );
$html = visit( $r['url'] );
check( 'the address after saving opens the new project on this work', on( $html ), array( 4, '1305-08', 'Lantern art' ) );
check( 'and the next project opened is still for it', on( visit( row( $html, 1 ) ) ), array( 0, '1305-08', 'Lantern art' ) );
$r = save( visit( $r['url'] ) );
check( 'saving again updates that project', array( $r['id'], count( owners() ) ), array( 4, 4 ) );
$r = save( visit( $r['url'] ), '1406-02' );
check( 'a serial typed by hand becomes the work you are on', array( $r['song_id'], on( visit( row( visit( $r['url'] ), 1 ) ) ) ), array( 9, array( 0, '1406-02', 'Lantern art' ) ) );

/* 4. The art tool on its own, with no work behind it. */
catalog();
$html = visit( '/songs/?sp_page=art' );
check( 'on its own: no work, no picture', on( $html ), array( 0, '', '' ) );
$html = visit( row( $html, 1 ) );
check( 'on its own: a project opens on its own work', array( on( $html ), cfg( $html )['for'] ), array( array( 1, '1201-01', 'Lantern art' ), 0 ) );
$r = save( $html );
check( 'on its own: saving updates it', array( $r['id'], owners() ), array( 1, array( 1 => 7, 2 => 8, 3 => 0 ) ) );
check( 'a work that is gone counts as no work', on( visit( '/songs/?sp_page=art&art=1&for=99' ) ), array( 1, '1201-01', 'Lantern art' ) );
check( 'a copy for a serial no work has does not fall back to the old work', on( visit( '/songs/?sp_page=art&art=new&from=1&to=9999-01' ) ), array( 0, '', 'Lantern art' ) );
check( 'a copy for a work stays on it when the next project is opened', on( visit( row( visit( '/songs/?sp_page=art&art=new&from=1&to=1406-02' ), 2 ) ) ), array( 0, '1406-02', 'Harbor art' ) );

echo $bad ? "$bad of $n checks failed\n" : "art target: $n checks passed\n";
exit( $bad ? 1 : 0 );
