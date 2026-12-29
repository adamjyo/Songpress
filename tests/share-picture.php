<?php
/**
 * What people see when a song's link is shared: its cover, or the SongPress logo when it has none, and never the site's own icon
 * (WordPress's logo on a site without one). Runs the real tags and the real public page on made-up songs. Run: php tests/share-picture.php
 */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_VERSION', 'test' );
define( 'SONGPRESS_URL', 'https://site.test/wp-content/plugins/songpress/' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return esc_attr( $s ); }
function esc_url_raw( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return (string) $s; }
function wp_unslash( $s ) { return $s; }
function wp_kses_post( $s ) { return $s; }
function nocache_headers() {}
function status_header( $n ) {}
function get_bloginfo( $k = '' ) { return 'language' === $k ? 'en-US' : 'Test Site'; }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function wp_get_attachment_image_url( $id, $size ) { return "https://site.test/uploads/cover-$id-$size.jpg"; }
function wp_get_attachment_url( $id ) { return ''; }
function songpress_public_donate_link() { return ''; }
class Songpress_Textsize { public static function html_attr() { return ''; } }
class Songpress_Songs {
	public static function by_token( $t ) { return null; }
	public static function authors_line( $id, $viewer ) { return 'Ann Page, Bo Reed'; }
}
require __DIR__ . '/../includes/class-media.php';
require __DIR__ . '/../includes/class-frontend.php';

$n = $fail = 0;
function check( $what, $got, $want ) {
	global $n, $fail;
	++$n;
	if ( $got !== $want ) { ++$fail; echo "FAIL $what\n  got:  " . json_encode( $got ) . "\n  want: " . json_encode( $want ) . "\n"; }
}
$tags = function ( $html ) { // name => content of every meta tag, and rel => href of every link
	$d = new DOMDocument();
	@$d->loadHTML( '<?xml encoding="utf-8">' . $html );
	$o = array();
	foreach ( $d->getElementsByTagName( 'meta' ) as $m ) { $o[ $m->getAttribute( 'property' ) . $m->getAttribute( 'name' ) ] = $m->getAttribute( 'content' ); }
	foreach ( $d->getElementsByTagName( 'link' ) as $m ) { $o[ $m->getAttribute( 'rel' ) ] = $m->getAttribute( 'href' ); }
	return $o;
};
$meta = new ReflectionMethod( 'Songpress_Frontend', 'share_meta' );
$meta->setAccessible( true );
$pic = function ( $song ) use ( $meta, $tags ) {
	$t = $tags( $meta->invoke( null, (object) ( $song + array( 'id' => 7, 'title' => 'Harbor "Lights"', 'share_token' => 'tok', 'art_id' => 0, 'art_url' => '', 'parent_id' => 3 ) ) ) );
	return array( $t['og:image'] ?? '', $t['og:image:alt'] ?? '', $t['twitter:card'] ?? '' );
};
$logo = array( SONGPRESS_URL . 'assets/icon-512.png', 'SongPress', 'summary' );

check( 'a song with a cover shares its cover, large', $pic( array( 'art_id' => 5 ) ), array( 'https://site.test/uploads/cover-5-large.jpg', 'Harbor "Lights"', 'summary_large_image' ) );
check( 'a cover kept as a link is shared too', $pic( array( 'art_url' => 'https://pics.test/a.jpg' ) )[0], 'https://pics.test/a.jpg' );
check( 'a song with no cover shares the SongPress logo', $pic( array() ), $logo );
check( 'so does an original whose release information was removed: only releases have covers', $pic( array( 'art_id' => 5, 'rollup' => 1, 'version_no' => 0 ) ), $logo );
check( 'the logo is a square PNG that is in the plugin', array_slice( getimagesize( __DIR__ . '/../assets/icon-512.png' ), 0, 3 ), array( 512, 512, IMAGETYPE_PNG ) );

// the page itself, last because it ends the run
ob_start();
register_shutdown_function( function () use ( $tags ) {
	global $n, $fail;
	$t = $tags( ob_get_clean() );
	check( 'the shared page has SongPress\'s own small icons', array( $t['icon'] ?? '', $t['apple-touch-icon'] ?? '' ), array( SONGPRESS_URL . 'assets/icon-192.png', SONGPRESS_URL . 'assets/icon-180.png' ) );
	echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
	exit( $fail ? 1 : 0 );
} );
$_GET['sp_share'] = 'gone';
Songpress_Frontend::shared_page();
