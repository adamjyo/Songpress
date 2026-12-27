<?php
// Prints the Art studio page, drawn by the real code for a new project on the work 1201-01, for tests/art-apply.js.
define( 'ABSPATH', '/' );
define( 'SONGPRESS_URL', '/wp-content/plugins/songpress/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return (string) $s; }
function sanitize_hex_color( $s ) { return preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $s ) ? $s : null; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function get_option( $k, $d = false ) { return $d; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function add_query_arg( $k, $v, $u = '' ) { return is_array( $k ) ? $v . '?' . http_build_query( $k ) : $u . '?' . $k . '=' . $v; }
function remove_query_arg( $k, $u = '' ) { return $u; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function wp_nonce_field() { return ''; }
function wp_max_upload_size() { return 64000000; }
class Songpress_Caps { static function can( $p ) { return true; } }
class Songpress_Editor { static function list_url() { return '/songs/'; } static function edit_url( $id ) { return '/songs/?edit=' . $id; } }
class Songpress_Install { static function table( $t ) { return 'wp_sp_' . $t; } }
class Songpress_Songs { static function get( $id ) { return (object) array( 'id' => $id, 'serial' => '1201-01', 'title' => 'Paper Lanterns', 'art_prompt' => '' ); } }
$GLOBALS['wpdb'] = new class() { public $prefix = 'wp_'; function prepare( $q ) { return $q; } function get_results() { return array(); } function get_row() { return null; } function get_var() { return null; } };
require __DIR__ . '/../includes/class-art.php';
$_GET = array( 'art' => 'new', 'song' => 7 );
echo Songpress_Art::render();
