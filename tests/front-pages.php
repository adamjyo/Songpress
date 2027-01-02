<?php
/**
 * Settings > Front-end pages has one SongPress line, and the old /app and /desktop addresses still go to /songpress,
 * with or without an old page there. Runs the real page list and the real redirect. Run: php tests/front-pages.php
 */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/x/' );
class Sent extends Exception {}
$opts = array(); $posts = array(); $at = null;
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { global $opts; return $opts[ $k ] ?? $d; }
function update_option( $k, $v ) { global $opts; $opts[ $k ] = $v; }
function get_post( $id ) { global $posts; return $posts[ $id ] ?? null; }
function get_page_by_path( $slug ) { global $posts; foreach ( $posts as $p ) { if ( $slug === $p->post_name ) { return $p; } } return null; }
function wp_insert_post( $a ) { global $posts; $id = count( $posts ) + 1; $posts[ $id ] = (object) ( array( 'ID' => $id ) + $a ); return $id; }
function wp_update_post( $a ) { global $posts; foreach ( $a as $k => $v ) { $posts[ $a['ID'] ]->$k = $v; } }
function is_wp_error() { return false; }
function current_user_can() { return true; }
function is_admin() { return false; }
function is_singular() { global $at; return (bool) $at; }
function is_404() { global $at; return ! $at; }
function get_queried_object() { global $at; return $at; }
function has_shortcode( $text, $code ) { return false !== strpos( $text, '[' . $code . ']' ); }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function get_permalink( $p ) { return 'https://site.test/' . get_post( is_object( $p ) ? $p->ID : $p )->post_name . '/'; }
function wp_parse_url( $u, $c ) { return parse_url( $u, $c ); }
function wp_unslash( $s ) { return $s; }
function status_header() {}
function wp_safe_redirect( $to, $code = 302 ) { throw new Sent( "$code $to" ); }
require __DIR__ . '/../includes/class-install.php';
require __DIR__ . '/../includes/class-frontend.php';

$n = 0; $fail = 0;
function check( $name, $got, $want ) {
	global $n, $fail; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}
/** Open an address as a visitor; returns where it sends them. */
function open_at( $uri ) {
	global $at;
	$at = get_page_by_path( trim( parse_url( $uri, PHP_URL_PATH ), '/' ) );
	$_SERVER['REQUEST_URI'] = $uri; $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['QUERY_STRING'] = (string) parse_url( $uri, PHP_URL_QUERY );
	parse_str( $_SERVER['QUERY_STRING'], $_GET );
	try { Songpress_Frontend::app_page(); } catch ( Sent $e ) { return $e->getMessage(); }
	return 'nothing';
}

// Settings draws one line for each of these, and "Create any missing pages" makes these.
check( 'one SongPress line', array_column( Songpress_Install::pages(), 'slug' ), array( 'songpress', 'my-songs', 'transcriber' ) );
Songpress_Install::create_pages();
check( 'missing pages: no page is made at /app', array_column( $posts, 'post_name' ), array( 'songpress', 'my-songs', 'transcriber' ) );

foreach ( array( 'no old page', 'an old page there' ) as $case ) {
	if ( 'an old page there' === $case ) { // made by an earlier version, its setting still stored
		foreach ( array( 'app', 'desktop' ) as $slug ) { $opts[ 'songpress_page_' . $slug ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_content' => '[songpress_catalog]' ) ); }
		$before = serialize( $posts );
		check( 'the old pages are not touched', array( Songpress_Install::create_pages(), serialize( $posts ) ), array( 0, $before ) );
	}
	check( "/app, $case", open_at( '/app/' ), '301 https://site.test/songpress/' );
	check( "/desktop, $case", open_at( '/desktop/' ), '301 https://site.test/songpress/' );
	check( "a Home Screen icon keeps its screen, $case", open_at( '/app/?sp_page=people' ), '301 https://site.test/songpress/?sp_page=people' );
}

echo $fail ? "$fail of $n failed\n" : "front-pages: $n passed\n";
exit( $fail ? 1 : 0 );
