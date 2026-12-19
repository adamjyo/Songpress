<?php
// Prints the editor's inline scripts (autosave, the editor's own script, the one-page sections script) and the
// Previous / Next guard script as JSON, for tests/step-guard.js and tests/editor-sections.js.
// Run by those tests: php tests/editor-scripts.php
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
function wp_json_encode( $v ) { return json_encode( $v ); }
function __( $s ) { return $s; }
function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'nonce'; }
require SONGPRESS_DIR . 'includes/class-editor.php';
require SONGPRESS_DIR . 'includes/class-steps.php';
$m = new ReflectionMethod( 'Songpress_Editor', 'autosave_script' );
$m->setAccessible( true );
$e = new ReflectionMethod( 'Songpress_Editor', 'script' );
$e->setAccessible( true );
$x = new ReflectionMethod( 'Songpress_Editor', 'sections_script' );
$x->setAccessible( true );
echo json_encode( array( 'autosave' => $m->invoke( null ), 'editor' => $e->invoke( null ), 'sections' => $x->invoke( null ), 'guard' => method_exists( 'Songpress_Steps', 'guard_js' ) ? Songpress_Steps::guard_js() : '' ) );
