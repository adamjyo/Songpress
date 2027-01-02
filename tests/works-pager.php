<?php
// The page numbers beside the arrows on the Works list: which ones show, where each one goes, and that every page can be
// reached. The list is the real one (Songpress_Frontend::catalog()); the works in it are made up and WordPress is a stand-in.
// Run: php tests/works-pager.php
//      php tests/works-pager.php '?sp_pg=5&sp_sort=title' prints that whole page instead, to look at in a browser.
//      With SP_BODY=<file> it prints the app around that file's screen (tests/kit-pages.sh).
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
define( 'SONGPRESS_URL', '/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
$GLOBALS['sp_total'] = 3605;
$GLOBALS['sp_phone'] = false;
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function wp_kses_post( $s ) { return $s; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function admin_url( $p = '' ) { return '/wp-admin/' . $p; }
function home_url( $p = '' ) { return $p; }
function get_permalink( $p = 0 ) { return '/songpress/'; }
function wp_logout_url( $u = '' ) { return '/wp-login.php?action=logout'; }
function wp_create_nonce( $a ) { return 'nonce'; }
function wp_nonce_field( $a, $n = '_wpnonce', $r = true, $e = true ) { return '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce">'; }
function wp_enqueue_style( $h ) {}
function selected( $a, $b, $e = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function sanitize_text_field( $s ) { return trim( $s ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_user_logged_in() { return true; }
function get_current_user_id() { return 7; }
function wp_get_current_user() { return (object) array( 'display_name' => 'Sam Example' ); }
function get_user_meta( $u, $k, $one = false ) { return ''; }
function update_user_meta( $u, $k, $v ) {}
function delete_user_meta( $u, $k ) {}
function get_option( $k, $d = false ) { return $d; }
function wp_is_mobile() { return $GLOBALS['sp_phone']; }
function wp_list_pluck( $l, $f ) { return array_map( function ( $r ) use ( $f ) { return $r->$f; }, $l ); }
function songpress_public_donate_link() { return ''; }
function do_shortcode( $s ) { return getenv( 'SP_BODY' ) ? file_get_contents( getenv( 'SP_BODY' ) ) : Songpress_Frontend::catalog(); }
/** As WordPress does it: false takes a parameter away, the rest of the address stays as it is, values are put in unencoded. */
function add_query_arg( ...$a ) {
	$set = is_array( $a[0] ) ? $a[0] : array( $a[0] => $a[1] );
	$uri = is_array( $a[0] ) ? ( $a[1] ?? $_SERVER['REQUEST_URI'] ) : ( $a[2] ?? $_SERVER['REQUEST_URI'] );
	list( $base, $qs ) = array_pad( explode( '?', $uri, 2 ), 2, '' );
	$q = array();
	parse_str( $qs, $q );
	$q = array_map( function ( $v ) { return is_string( $v ) ? urlencode( $v ) : $v; }, $q );
	foreach ( $set as $k => $v ) {
		$q[ $k ] = $v;
	}
	$out = array();
	foreach ( $q as $k => $v ) {
		if ( false !== $v ) {
			$out[] = $k . '=' . $v;
		}
	}
	return $base . ( $out ? '?' . implode( '&', $out ) : '' );
}
function remove_query_arg( $k, $u = false ) { return add_query_arg( array_fill_keys( (array) $k, false ), false === $u ? $_SERVER['REQUEST_URI'] : $u ); }
class SP_Pager_DB { public $prefix = 'wp_'; public function __call( $f, $a ) { return 'get_var' === $f ? null : ( 'prepare' === $f ? $a[0] : array() ); } }
$GLOBALS['wpdb'] = new SP_Pager_DB();
class SP_Pager_Song extends stdClass { public function __construct( $v ) { foreach ( $v as $k => $x ) { $this->$k = $x; } } public function __get( $k ) { return ''; } } // a field with nothing in it
class Songpress_Caps {
	public static function is_phone() { return $GLOBALS['sp_phone']; }
	public static function __callStatic( $f, $a ) { return true; }
}
class Songpress_Songs {
	const ARCHIVING = false;
	/** Made-up works, numbered down from the newest, as many as the page asks for. */
	public static function query( $a ) {
		$t    = array( 'Paper Lanterns', 'Slow River Home', 'Copper Sky', 'The Long Way Round', 'Kitchen Light', 'Winter Garden', 'Half a Mile', 'Blue Ticket', 'Northbound', 'Little Harbor' );
		$g    = array( 'Folk', 'Worship', 'Americana', 'Country', 'Pop', 'Rock', 'Gospel' );
		$from = ( ( $a['page'] ?? 1 ) - 1 ) * $a['per_page'];
		$rows = array();
		for ( $i = $from; $i < min( $GLOBALS['sp_total'], $from + $a['per_page'] ); $i++ ) {
			$no     = $GLOBALS['sp_total'] - $i;
			$rows[] = new SP_Pager_Song( array( 'id' => $no, 'serial' => sprintf( '%04d', $no ), 'title' => $t[ $no % 10 ], 'genre' => $g[ $no % 7 ], 'version_no' => 0 ) );
		}
		return array( 'rows' => $rows, 'total' => $GLOBALS['sp_total'] );
	}
	public static function list_title( $s ) { return $s->title; }
	public static function display_title( $s ) { return $s->title; }
	public static function genre_color( $g ) { return array( 'Folk' => '#4CC9BE', 'Worship' => '#BCA2FF', 'Americana' => '#FF9CCB', 'Country' => '#9BD975', 'Pop' => '#FFE07A', 'Rock' => '#FFA48F', 'Gospel' => '#F5C46B' )[ $g ]; }
	public static function credits( $id ) { return array( (object) array( 'name' => 'Sam Example', 'role' => 'writer' ) ); }
	public static function __callStatic( $f, $a ) { return array(); }
}
class Songpress_Profiles {
	public static function key( $n ) { return strtolower( $n ); }
	public static function chip( $n, $px = 28 ) { return '<span class="sp-face sp-face-ini" style="width:' . $px . 'px;height:' . $px . 'px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#3A4678;color:#F4F6FF;font-size:' . round( $px * 0.4 ) . 'px;font-weight:600">SE</span>'; }
	public static function __callStatic( $f, $a ) { return ''; }
}
class Songpress_Registrations {
	const SOCIETIES = array();
	public static function status_line( $s ) { return array( 'st-demo', 'Demo' ); }
	public static function meter( $s ) { return '<span class="spr-meter"><i class="' . ( $s->id % 3 ? 'gold' : 'red' ) . '">MLC</i><i class="' . ( $s->id % 3 ? 'green' : 'red' ) . '">ASC</i><i class="red">BMI</i><i class="red">CCL</i><i class="red">ISW</i><i class="red">CR</i><i class="red">PRO</i><i class="red">LNK</i></span><span class="spr-mline">' . ( $s->id % 3 ? 1 : 0 ) . ' of 8</span>'; }
	public static function __callStatic( $f, $a ) { return ''; }
}
class Songpress_Money { public static function money( $n ) { return '$0.00'; } public static function __callStatic( $f, $a ) { return array(); } }
class Songpress_Reactions { public static function bulk( $ids ) { return array_fill_keys( $ids, array( 'fav' => 0 ) ); } public static function __callStatic( $f, $a ) { return ''; } }
class Songpress_Pitch { public static function due_count() { return $GLOBALS['sp_due'] ?? 0; } }
class Songpress_Licenses { public static function menu() { return $GLOBALS['sp_lic'] ?? null; } public static function __callStatic( $f, $a ) { return ''; } }
class Songpress_SplitCheck { public static function count() { return $GLOBALS['sp_old'] ?? 0; } }
class Songpress_Push { public static function unread( $u ) { return 0; } public static function __callStatic( $f, $a ) { return ''; } }
class Songpress_Access { public static function asks() { return array(); } }
if ( getenv( 'SP_SCREENS' ) ) { require SONGPRESS_DIR . 'includes/class-screens.php'; } else { class Songpress_Screens { public static function url( $slug, $a = array() ) { return add_query_arg( array( 'sp_page' => $slug ) + $a, '/songpress/' ); } public static function __callStatic( $f, $a ) { return ''; } } }
spl_autoload_register( function ( $c ) { // anything else the list asks for answers with nothing
	if ( 0 === strpos( $c, 'Songpress_' ) ) { eval( "class $c { public static function __callStatic( \$f, \$a ) { return ''; } }" ); } // phpcs:ignore
} );
require SONGPRESS_DIR . 'includes/class-steps.php';
require SONGPRESS_DIR . 'includes/class-filters.php';
require SONGPRESS_DIR . 'includes/class-release-kit.php';
require SONGPRESS_DIR . 'includes/class-frontend.php';

function sp_open( $qs ) {
	$_SERVER['REQUEST_URI'] = '/songpress/' . $qs;
	$_GET                   = array();
	parse_str( ltrim( $qs, '?' ), $_GET );
}

if ( isset( $argv[1] ) ) {
	sp_open( $argv[1] );
	$GLOBALS['sp_total'] = (int) ( getenv( 'SP_TOTAL' ) ?: 3605 );
	$GLOBALS['sp_phone'] = (bool) getenv( 'SP_PHONE' );
	$m                   = new ReflectionMethod( 'Songpress_Frontend', 'shell' );
	$m->setAccessible( true );
	echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SongPress</title><link rel="stylesheet" href="/assets/songpress.css"></head><body class="sp-body">' . $m->invoke( null, 'catalog', '/songpress/' ) . '</body></html>';
	exit;
}

$fails = 0;
function ok( $what, $pass, $got = null ) {
	global $fails;
	echo ( $pass ? 'ok   ' : 'FAIL ' ) . $what . ( $pass || null === $got ? '' : '  got ' . json_encode( $got ) ) . "\n";
	$fails += $pass ? 0 : 1;
}

/** The pager of the list at an address: its places in order as text, where every page number leads, the arrows, the counter. */
function sp_pager( $qs, $total = 3605, $phone = false ) {
	$GLOBALS['sp_total'] = $total;
	$GLOBALS['sp_phone'] = $phone;
	sp_open( $qs );
	$d = new DOMDocument();
	libxml_use_internal_errors( true );
	$d->loadHTML( '<?xml encoding="utf-8">' . Songpress_Frontend::catalog() );
	$x   = new DOMXPath( $d );
	$out = array( 'nav' => $x->query( '//nav[contains(@class,"songpress-pager")]' )->length, 'show' => array(), 'to' => array(), 'on' => array(), 'arrows' => array(), 'range' => '', 'names' => array() );
	foreach ( $x->query( '//*[@class="songpress-pgs"]/*' ) as $n ) {
		if ( 'select' === $n->nodeName ) {
			$out['show'][] = '…';
			foreach ( $x->query( 'option[@value!=""]', $n ) as $o ) {
				$out['to'][ (int) $o->textContent ] = $o->getAttribute( 'value' );
			}
			continue;
		}
		$out['show'][] = (int) $n->textContent;
		if ( 'a' === $n->nodeName ) {
			$out['to'][ (int) $n->textContent ] = $n->getAttribute( 'href' );
			$out['names'][]                     = $n->getAttribute( 'aria-label' );
		} elseif ( 'page' === $n->getAttribute( 'aria-current' ) ) {
			$out['on'][] = (int) $n->textContent;
		}
	}
	foreach ( $x->query( '//nav[contains(@class,"songpress-pager")]//a[@rel="prev" or @rel="next"]' ) as $a ) {
		$out['arrows'][ $a->getAttribute( 'rel' ) ] = $a->getAttribute( 'href' );
	}
	$r = $x->query( '//*[@class="songpress-pgn"]' );
	if ( $r->length ) {
		$out['range'] = $r->item( 0 )->textContent;
	}
	return $out;
}
function sp_args( $u ) {
	parse_str( (string) parse_url( $u, PHP_URL_QUERY ), $q );
	ksort( $q );
	return $q;
}

$p = sp_pager( '' );
ok( 'page 1 of 37 shows 1 to 5, the dots and 37', array( 1, 2, 3, 4, 5, '…', 37 ) === $p['show'], $p['show'] );
ok( 'and says 1 to 100 of 3,605 as before', '1 to 100 of 3,605' === $p['range'], $p['range'] );
$p = sp_pager( '?sp_pg=20' );
ok( 'a page in the middle shows the first, the last and its neighbors', array( 1, '…', 19, 20, 21, '…', 37 ) === $p['show'], $p['show'] );
$p = sp_pager( '?sp_pg=37' );
ok( 'the last page shows the last five', array( 1, '…', 33, 34, 35, 36, 37 ) === $p['show'], $p['show'] );
ok( 'and counts to the end, with no next arrow', '3,601 to 3,605 of 3,605' === $p['range'] && array( 'prev' ) === array_keys( $p['arrows'] ), array( $p['range'], $p['arrows'] ) );

$bad = array();
foreach ( array( 2, 3, 6, 7, 8, 9, 10, 12, 37 ) as $pages ) {
	for ( $i = 1; $i <= $pages; $i++ ) {
		$p   = sp_pager( '?sp_pg=' . $i, $pages * 100 );
		$all = $p['to'] + array( $i => '' );
		ksort( $all );
		$dup = count( array_filter( $p['show'], 'is_int' ) ) !== count( array_unique( array_filter( $p['show'], 'is_int' ) ) );
		if ( range( 1, $pages ) !== array_keys( $all ) || array( $i ) !== $p['on'] || $dup || count( $p['show'] ) !== min( 7, $pages ) ) {
			$bad[] = "$i of $pages: " . implode( ' ', $p['show'] );
		}
		foreach ( $p['to'] as $n => $u ) {
			if ( ( 1 === $n ? array() : array( 'sp_pg' => (string) $n ) ) !== sp_args( $u ) ) {
				$bad[] = "$i of $pages, number $n goes to $u";
			}
		}
	}
}
ok( 'from every page, every other page is there once and leads to itself, the page you are on is marked, and the row keeps its length', ! $bad, array_slice( $bad, 0, 5 ) );

$list = array( 'sp_dir' => 'desc', 'sp_genre' => 'Rock & Roll', 'sp_n' => '200', 'sp_q' => 'long way + home', 'sp_sort' => 'title' );
$p    = sp_pager( '?' . http_build_query( $list + array( 'sp_pg' => 9 ) ) );
$off  = array();
foreach ( $p['to'] + array( 8 => $p['arrows']['prev'], 10 => $p['arrows']['next'] ) as $n => $u ) {
	$want = $list + ( 1 === $n ? array() : array( 'sp_pg' => (string) $n ) );
	ksort( $want );
	if ( $want !== sp_args( $u ) ) {
		$off[ $n ] = $u;
	}
}
ok( 'search, filters, sort and Show go along to every page', 19 === count( $p['to'] ) + 1 && ! $off, $off );

$p = sp_pager( '?sp_pg=3&sp_bulk=4&sp_bskip=1&sp_deleted=2&sp_err=Oops' );
$q = sp_args( $p['to'][2] ) + sp_args( $p['arrows']['next'] );
ok( 'the message a finished delete or bulk edit left is not shown again on the next page', array( 'sp_pg' ) === array_keys( $q ), $q );

$p = sp_pager( '?sp_pg=99' );
ok( 'an address past the end marks the last page', array( 37 ) === $p['on'], $p['on'] );
ok( 'each number has a name to read aloud', 'Page 1' === $p['names'][0], $p['names'] );
sp_open( '' );
$GLOBALS['sp_total'] = 3605;
$d = new DOMDocument();
$d->loadHTML( '<?xml encoding="utf-8">' . Songpress_Frontend::catalog() );
$rel = array();
foreach ( ( new DOMXPath( $d ) )->query( '//li/a[@class="songpress-rel"]' ) as $a ) { $rel[] = array( $a->getAttribute( 'href' ), $a->getAttribute( 'aria-label' ), $a->textContent ); }
ok( 'each work has a Release button that opens its own kit', 100 === count( $rel ) && array( '/songpress/?sp_page=release&song=3605', 'Release 3605 Winter Garden', 'Release' ) === $rel[0], array( count( $rel ), $rel[0] ?? null ) );
foreach ( array( 0, 1, 100 ) as $n ) {
	$p = sp_pager( '', $n );
	ok( "a list of $n that fits on one page has no numbers, the counter stays", 1 === $p['nav'] && ! $p['show'], $p );
}
$p = sp_pager( '', 101 );
ok( 'a list of 101 shows 1 and 2', array( 1, 2 ) === $p['show'], $p['show'] );
$p = sp_pager( '', 3605, true );
ok( 'phones and tablets have no pager, as before', 0 === $p['nav'], $p );

/** The rail: Cover licenses under More, with how many ended or end soon, and what More's own number is about. */
function sp_rail( $lic, $due = 0, $phone = false ) {
	sp_open( '' );
	$GLOBALS['sp_lic']   = $lic;
	$GLOBALS['sp_due']   = $due;
	$GLOBALS['sp_phone'] = $phone;
	$m                   = new ReflectionMethod( 'Songpress_Frontend', 'shell' );
	$m->setAccessible( true );
	$h = $m->invoke( null, 'catalog', '/songpress/' );
	preg_match( '~<details class="sp-group sp-more".*?</summary>~s', $h, $g );
	preg_match( '~<a href="[^"]*sp_page=licenses[^"]*"[^>]*>.*?</a>~s', $h, $a );
	$b = function ( $x ) { return preg_match( '~<span class="sp-badge" title="([^"]*)">(\d+)<~', (string) $x, $m ) ? array( (int) $m[2], $m[1] ) : 0; };
	return array( $a ? trim( preg_replace( '/\s*\d+$/', '', strip_tags( $a[0] ) ) ) : '', $b( $a[0] ?? '' ), $b( $g[0] ?? '' ) );
}
$soon = 'Cover licenses that ended or end soon';
ok( 'rail: no Cover licenses until a version has one', array( '', 0, 0 ) === sp_rail( null ), sp_rail( null ) );
ok( 'rail: Cover licenses, with no number while none ends soon', array( 'Cover licenses', 0, 0 ) === sp_rail( 0 ), sp_rail( 0 ) );
ok( 'rail: its number shows on it and on More', array( 'Cover licenses', array( 3, $soon ), array( 3, $soon ) ) === sp_rail( 3 ), sp_rail( 3 ) );
ok( 'rail: with pitches to follow up as well, More counts both', array( 'Cover licenses', array( 3, $soon ), array( 5, 'Follow-ups due and cover licenses' ) ) === sp_rail( 3, 2 ), sp_rail( 3, 2 ) );
ok( 'rail: pitches alone are as before', array( 'Cover licenses', 0, array( 2, 'Follow-ups due' ) ) === sp_rail( 0, 2 ), sp_rail( 0, 2 ) );
$GLOBALS['sp_old'] = 4; // signed agreements out of date
ok( 'rail: agreements out of date alone', array( 'Cover licenses', 0, array( 4, 'Agreements out of date' ) ) === sp_rail( 0 ), sp_rail( 0 ) );
ok( 'rail: More counts pitches, cover licenses and agreements together', array( 'Cover licenses', array( 3, $soon ), array( 9, 'Follow-ups due and cover licenses, agreements out of date' ) ) === sp_rail( 3, 2 ), sp_rail( 3, 2 ) );
$GLOBALS['sp_old'] = 0;

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
