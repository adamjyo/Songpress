<?php
// Settings > Tools (0.72.394): the four fixing tools are on one tab, their old addresses still open them with Tools marked, and
// each person sees only the tools they may open. The screens are the real Songpress_Screens; the tools' pages are stand-ins.
// Run: php tests/tools-tab.php
//      php tests/tools-tab.php <tool> <file with its screen> prints that screen under the real tabs, for SP_BODY of tests/works-pager.php.
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function add_query_arg( $set, $url ) { return $url . '?' . http_build_query( $set ); }
class Songpress_Caps { public static $has = array(); public static function can( $c ) { return in_array( $c, self::$has, true ); } }
class Songpress_Editor { public static function list_url() { return '/songpress/'; } }
foreach ( array( 'Reconcile' => 'Reconcile', 'Corrections' => 'Corrections', 'Merge' => 'Merge songs', 'NumberFixes' => 'Fix numbers', 'Register' => 'Register' ) as $c => $h ) {
	eval( "class Songpress_$c { public static function render() { return \$GLOBALS['sp_screen'] ?? '<div><div class=\"spe-top\"><h2>$h</h2></div><p>page</p></div>'; } }" ); // phpcs:ignore
}
require dirname( __DIR__ ) . '/includes/class-screens.php';

const EVERYTHING = array( 'settings', 'members', 'registrations', 'import', 'money', 'delete', 'activity' );
if ( isset( $argv[2] ) ) {
	Songpress_Caps::$has  = EVERYTHING;
	$GLOBALS['sp_screen'] = file_get_contents( $argv[2] );
	echo Songpress_Screens::render( $argv[1] );
	exit;
}

$n = 0; $fail = 0;
function check( $name, $got, $want ) {
	global $n, $fail; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . json_encode( $got ) . "\n  want: " . json_encode( $want ) . "\n"; }
}
/** A screen as: its heading, the Settings tabs and the tools, the open one in [brackets]. */
function seen( $slug, $has ) {
	Songpress_Caps::$has = $has;
	$h   = Songpress_Screens::render( $slug );
	$row = function ( $label ) use ( $h ) {
		if ( ! preg_match( '~<nav [^>]*aria-label="' . $label . '">(.*?)</nav>~s', $h, $m ) ) { return ''; }
		preg_match_all( '~<a href="[^"]*"( class="on" aria-current="page")?>(.*?)</a>~s', $m[1], $a, PREG_SET_ORDER );
		return implode( ', ', array_map( function ( $x ) { return $x[1] ? '[' . strip_tags( $x[2] ) . ']' : strip_tags( $x[2] ); }, $a ) );
	};
	return array( preg_match( '~<h2>(.*?)</h2>~', $h, $m ) ? $m[1] : '', $row( 'Settings sections' ), $row( 'Tools' ) );
}

$tabs = 'Settings, People, Media, Health, Register, Upload / Download, [Tools]';
foreach ( array(
	'reconcile'   => array( 'Reconcile', '[Reconcile], Corrections, Merge songs, Fix numbers' ),
	'corrections' => array( 'Corrections', 'Reconcile, [Corrections], Merge songs, Fix numbers' ),
	'merge-songs' => array( 'Merge songs', 'Reconcile, Corrections, [Merge songs], Fix numbers' ),
	'fix-numbers' => array( 'Fix numbers', 'Reconcile, Corrections, Merge songs, [Fix numbers]' ),
	'tools'       => array( 'Reconcile', '[Reconcile], Corrections, Merge songs, Fix numbers' ),
) as $slug => $want ) {
	check( "sp_page=$slug", seen( $slug, EVERYTHING ), array( $want[0], $tabs, $want[1] ) );
}
Songpress_Caps::$has = EVERYTHING;
preg_match_all( '~href="([^"]*)"~', Songpress_Screens::render( 'tools' ), $m );
check( 'the tab and the tools lead to these addresses', array_slice( $m[1], -5 ), array_map( function ( $s ) { return '/songpress/?sp_page=' . $s; }, array( 'tools', 'reconcile', 'corrections', 'merge-songs', 'fix-numbers' ) ) );
check( 'another Settings page marks itself and has no row of tools', seen( 'register', EVERYTHING ), array( 'Register', 'Settings, People, Media, Health, [Register], Upload / Download, Tools', '' ) );
check( 'Merge songs asks for delete too, as its page does', seen( 'tools', array( 'settings', 'money' ) ), array( 'Reconcile', 'Settings, Media, Health, [Tools]', '[Reconcile], Corrections, Fix numbers' ) );
check( 'no tool to open, no Tools tab', array( seen( 'register', array( 'registrations' ) ), seen( 'reconcile', array( 'registrations' ) )[2] ), array( array( 'Register', '[Register]', '' ), '' ) );

// The rail, drawn by the real app around a page: Settings is marked on every tool.
foreach ( array( 'tools' => true, 'merge-songs' => true, 'reconcile' => true, 'corrections' => true, 'fix-numbers' => true, 'register' => true, 'money' => false ) as $slug => $on ) {
	$h = shell_exec( 'SP_SCREENS=1 SP_BODY=/dev/null ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/works-pager.php' ) . ' ' . escapeshellarg( '?sp_page=' . $slug ) );
	check( "the menu marks Settings on $slug", 1 === preg_match( '~<a href="[^"]*sp_page=settings" aria-current="page" class="on">~', (string) $h ), $on );
}

echo $fail ? "$fail of $n failed\n" : "tools-tab: $n passed\n";
exit( $fail ? 1 : 0 );
