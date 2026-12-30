<?php
// Prints the whole works editor page as JSON, for an original work, a version that follows it and a version of its own,
// for tests/editor-notation.js. The editor and the ChordPro tool are the real ones; everything they ask is a stand-in.
// Run by that test: php tests/editor-page.php
// With "people" (tests/editor-people.js) the works have made-up writers, performers, producers and publishers, and a People list to pick from.
$GLOBALS['sp_deal'] = 'deal' === ( $argv[1] ?? '' ); // "deal" (tests/editor-deal.js): the same, and the version is co-published, the version of its own an outside cover
$GLOBALS['sp_people'] = $GLOBALS['sp_deal'] || 'people' === ( $argv[1] ?? '' );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
define( 'SONGPRESS_URL', '/wp-content/plugins/songpress/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_textarea( $s ) { return esc_html( $s ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function admin_url( $p = '' ) { return '/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function wp_create_nonce( $a ) { return 'nonce'; }
function wp_nonce_field( $a, $n = '_wpnonce', $r = true, $e = true ) { return '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce">'; }
function add_query_arg( ...$a ) { return 'https://site.test/app/'; }
function remove_query_arg( $k, $u = '' ) { return 'https://site.test/app/'; }
function selected( $a, $b, $e = true ) { return $a === $b ? ' selected' : ''; }
function checked( $a, $b = true, $e = true ) { return $a === $b ? ' checked' : ''; }
function sanitize_key( $s ) { return $s; }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_user_logged_in() { return true; }
function get_current_user_id() { return 7; }
function get_option( $k, $d = false ) { return $d; }
function get_users( $a = array() ) { return array(); }
function wp_get_attachment_url( $id ) { return ''; }
function wp_get_attachment_image_url( $id ) { return ''; }
class SP_Page_DB { public function __call( $f, $a ) { return 'get_var' === $f ? null : ( 'prepare' === $f ? $a[0] : array() ); } }
class SP_People_DB extends SP_Page_DB { // the People list
	public function prepare( $q, ...$a ) { foreach ( $a as $v ) { $q = preg_replace( '/%s/', "'" . $v . "'", $q, 1 ); } return $q; }
	public function get_results( $q ) {
		$out = array();
		foreach ( array( array( 'person', 'June Calloway', '00111222333', '' ), array( 'person', 'Rosa "Ro" Finch', '00444555666', '' ), array( 'person', 'Theo Marsh', '', 'https://site.test/theo.jpg' ), array( 'publisher', 'Larkspur Lane Music', '00777888999', '' ), array( 'publisher', 'Tin Roof Songs', '', '' ) ) as $r ) {
			if ( false === strpos( $q, 'WHERE' ) || false !== strpos( $q, "WHERE kind = '" . $r[0] . "'" ) ) {
				$out[] = (object) array( 'kind' => $r[0], 'name' => $r[1], 'name_key' => strtolower( $r[1] ), 'ipi' => $r[2], 'pro' => 'Tin Roof Songs' === $r[1] ? 'ASCAP' : '', 'photo_id' => 0, 'photo_url' => $r[3], 'payee' => '', 'aliases' => '' );
			}
		}
		return $out;
	}
}
$GLOBALS['sp_no_original'] = 'no-original' === ( $argv[3] ?? '' );
$GLOBALS['wpdb'] = $GLOBALS['sp_people'] ? new SP_People_DB() : new SP_Page_DB();
function current_user_can( $c ) { return false; }
class SP_Page_Song extends stdClass { public function __construct( $v ) { foreach ( $v as $k => $x ) { $this->$k = $x; } } public function __get( $k ) { return ''; } } // a field with nothing in it
class Songpress_Caps {
	public static function __callStatic( $f, $a ) { return 'can' !== $f || in_array( $a[0], 'writer' === ( $GLOBALS['argv'][3] ?? '' ) ? array( 'create', 'edit_own' ) : array( 'create', 'edit_any', 'edit_own' ), true ); }
}
class Songpress_Songs {
	const ARCHIVING = false, TYPES = array( 'Song' ), TIME_SIGNATURES = array( '4/4' ), LINK_KINDS = array( 'spotify' => 'Spotify' );
	public static function get( $id ) {
		$deal = array(
			5 => array( 'version_deal' => 'copub', 'version_pubs' => '[{"name":"Larkspur Lane Music","ipi":"00777888999","pro":"BMI","share":"50","writers":"June Calloway"},{"name":"Tin \"Roof\" & Sons","share":"50","admin":"Big & Co","admin_ipi":"00321"}]' ),
			6 => array( 'version_deal' => 'cover', 'artist' => 'The Outsiders', 'version_pubs' => '[{"name":"Faraway Tunes","pro":"SESAC"}]', 'rec_owner' => 'Outpost "Records"', 'license_info' => '', 'license_end' => '' ),
			7 => array( 'license_info' => 'HFA 777' ),
			8 => array( 'version_deal' => 'cover', 'license_info' => 'HFA 888', 'license_end' => '2027-03-01' ),
		);
		return new SP_Page_Song( ( $GLOBALS['sp_deal'] ? $deal[ $id ] ?? array() : array() ) + array( 'id' => $id, 'family_id' => 4, 'artist_id' => 1, 'version_no' => 4 === $id ? 0 : $id - 4, 'own_writers' => 6 === $id ? 1 : 0, 'serial' => '0004', 'title' => 'With Love', 'revision' => 3, 'archived_at' => null,
			'lyrics' => "Walked along the river", 'chords_lyrics' => "G\nWalked along", 'chordpro' => "{title: With Love}\n[G]Walked along the [C]river" ) );
	}
	public static function credits( $id ) {
		if ( ! $GLOBALS['sp_people'] ) { return array(); }
		$c = function ( $role, $name, $ipi = '', $share = null, $user = null ) { return (object) array( 'role' => $role, 'name' => $name, 'ipi' => $ipi, 'share' => $share, 'user_id' => $user ); };
		$w = array( $c( 'writer', 'June Calloway', '00111222333', '50.0000', 31 ), $c( 'writer', 'Theo Marsh', '', '50.0000', 32 ), $c( 'publisher', 'Larkspur Lane Music', '00777888999', '100.0000' ) );
		return 4 === $id ? array_merge( $w, array( $c( 'performer', 'Old Band <Live>', '', '12.5000' ) ) ) : ( 5 === $id ? array_merge( $w, array( $c( 'performer', 'June Calloway', '00111222333' ), $c( 'producer', 'Theo Marsh' ) ) ) : $w );
	}
	public static function display_title( $s ) { return $s->title; }
	public static function is_unique( $s ) { return ! empty( $s->own_writers ); }
	public static function not_mine( $s ) { // as in class-songs.php; "no-original" is somebody who can't edit the original work
		if ( ! $s || 0 === (int) $s->version_no ) { return array(); }
		$level = self::is_unique( $s ) ? 'unique' : 'version';
		$out   = array_merge( array_diff( Songpress_Fields::closed( $level ), Songpress_Fields::closed( 'standard' ) ), Songpress_Fields::locked_roles( $level ) );
		return $GLOBALS['sp_no_original'] && 'version' === $level ? array_merge( $out, Songpress_Fields::shared(), Songpress_Fields::shared_roles(), array( 'codes' ) ) : $out;
	}
	public static function follows( $s ) { return 0 !== (int) $s->version_no && empty( $s->own_writers ); }
	public static function merge_options( $a, $b ) { return array_filter( array_merge( $a, $b ) ); }
	public static function query( $a ) { return array( 'rows' => array(), 'total' => 0 ); }
	public static function effective_status( $s ) { return 'Demo'; }
	public static function __callStatic( $f, $a ) { return 'token_for' === $f ? '' : array(); }
}
class Songpress_Artists { public static function default_id() { return 1; } public static function __callStatic( $f, $a ) { return 'setting' === $f ? '' : array(); } }
class Songpress_Money { const SOURCES = array(); public static function __callStatic( $f, $a ) { return 'rules' === $f ? array( 'performer_default' => 25 ) : array(); } }
class Songpress_Registrations { const SOCIETIES = array(); public static function __callStatic( $f, $a ) { return 'stage_color' === $f ? '' : array(); } }
class Songpress_Guide { public static function html( $s ) { return $s ? '<p class="spe-relcheck" id="spe-nextstep"><b>Next:</b> Fix the shares</p>' : ''; } } // the real words are checked in tests/guide.php
class Songpress_History { public static function __callStatic( $f, $a ) { return array(); } }
class Songpress_Media { public static function is_rollup( $s ) { return false; } public static function __callStatic( $f, $a ) { return ''; } }
spl_autoload_register( function ( $c ) { // anything else the page asks for answers with nothing
	if ( 0 === strpos( $c, 'Songpress_' ) ) { eval( "class $c { public static function __callStatic( \$f, \$a ) { return ''; } }" ); } // phpcs:ignore
} );
if ( $GLOBALS['sp_people'] ) { require SONGPRESS_DIR . 'includes/class-profiles.php'; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
require SONGPRESS_DIR . 'includes/class-fields.php';
if ( 'fields' === ( $argv[1] ?? '' ) ) { Songpress_Fields::$ticks = (array) json_decode( $argv[2] ?? '{}', true ); } // "fields" (tests/editor-fields.js): other ticks in the table of fields
function current_time( $f ) { return '2027-03-04'; }
require SONGPRESS_DIR . 'includes/class-not-people.php';
require SONGPRESS_DIR . 'includes/class-versioninfo.php';
require SONGPRESS_DIR . 'includes/class-licenses.php';
require SONGPRESS_DIR . 'includes/class-release-check.php';
require SONGPRESS_DIR . 'includes/class-lyricversions.php';
require SONGPRESS_DIR . 'includes/class-chordtool.php';
require SONGPRESS_DIR . 'includes/class-editor.php';
$out = array();
foreach ( array( 'original' => 4, 'version' => 5, 'version of its own' => 6, 'new work' => 0 ) + ( $GLOBALS['sp_deal'] ? array( 'licensed cover' => 7, 'ending license' => 8 ) : array() ) as $k => $id ) {
	Closure::bind( function () { self::$printed = false; }, null, 'Songpress_NotPeople' )(); // each is a page of its own
	$out[ $k ] = Songpress_Editor::render( $id );
}
echo json_encode( $out );
