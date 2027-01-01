<?php
/**
 * The earnings summary for one person: its figures are the Money and People screens' own, the quarters add up to the year and the years to
 * all time, and only someone who may open the Money screen can open it. Runs the real screens and the real page on a small in-memory catalog.
 * Run: php tests/summary.php          To see a page: php tests/summary.php page "who=marenholt&period=2026"
 */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', '/' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
class Stop extends Exception {}
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return str_replace( '&', '&amp;', (string) $s ); }
function esc_js( $s ) { return addslashes( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function get_bloginfo() { return 'Harbor House Music'; }
function add_query_arg( $a, $u ) { return $u . ( strpos( $u, '?' ) ? '&' : '?' ) . http_build_query( $a ); }
function wp_nonce_field() { return ''; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function wp_get_raw_referer() { return $GLOBALS['from'] ?? false; }
function wp_validate_redirect( $u, $else ) { return '' === $u || 0 === strpos( $u, 'https://site.test/' ) ? $u : $else; }
function wp_verify_nonce( $n, $a ) { return 'nonce-' . $a === $n; }
function wp_date( $f ) { return gmdate( $f, strtotime( '2026-12-28' ) ); }
function is_user_logged_in() { return '' !== $GLOBALS['class']; }
function nocache_headers() {}
ob_start(); // the page sends a header
function wp_die( $m = '' ) { throw new Stop( $m ); }
class Songpress_Caps { // the real permissions of each class
	static function can( $p ) { return in_array( $p, self::perms()[ $GLOBALS['class'] ] ?? array(), true ); }
	static function can_view() { return self::can( 'view_own' ); }
	static function perms() {
		static $p = null;
		if ( null === $p ) {
			preg_match( '/const PERMS = (array\(.*?\n\t\));/s', file_get_contents( SONGPRESS_DIR . 'includes/class-caps.php' ), $m );
			$p = eval( 'return ' . $m[1] . ';' );
		}
		return $p;
	}
}
class Songpress_Install { static function table( $t ) { return $t; } }
class Songpress_Access { static function app_url() { return 'https://site.test/app/'; } }
class Songpress_Editor { static function list_url() { return 'https://site.test/app/'; } }
class Songpress_Songs { static function credits() { return array(); } }
class Songpress_Profiles {
	static function key( $n ) { return strtolower( trim( (string) $n ) ); }
	static function chip() { return ''; }
	static function avatar_tool() { return ''; }
}
class Songpress_Screens { static function back() { return ''; } }
class Db {
	public $pdo;
	function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec( 'CREATE TABLE person_earnings (person TEXT, person_key TEXT, work_title TEXT, song_id INT, quarter TEXT, src TEXT, amount REAL)' );
		$this->pdo->exec( 'CREATE TABLE payments (id INTEGER PRIMARY KEY, pay_year INT, pay_quarter INT, kind TEXT, party TEXT, party_key TEXT, amount REAL, paid INT, paid_on TEXT, notes TEXT)' );
		$this->pdo->exec( 'CREATE TABLE earnings (song_id INT, quarter TEXT, src TEXT, amount REAL)' );
		$this->pdo->exec( 'CREATE TABLE songs (id INT, artist TEXT)' );
		$this->pdo->exec( 'CREATE TABLE statement_lines (src TEXT, quarter TEXT)' ); // none: no MLC statement, so no old MLC money either
		$this->pdo->exec( 'CREATE TABLE legacy_rows (id INTEGER PRIMARY KEY, source_table TEXT, row_key TEXT, row_data TEXT)' );
		$this->pdo->exec( 'CREATE TABLE profiles (kind TEXT, name TEXT, name_key TEXT, aliases TEXT, payee TEXT)' );
	}
	function prepare( $q, ...$a ) { $i = 0; return preg_replace_callback( '/%[dsf]/', function ( $m ) use ( &$i, $a ) { $v = $a[ $i++ ]; return '%d' === $m[0] ? (int) $v : $this->pdo->quote( (string) $v ); }, $q ); }
	function get_results( $q ) { return $this->pdo->query( $q )->fetchAll( PDO::FETCH_OBJ ); }
	function get_var( $q ) { return $this->pdo->query( $q )->fetchColumn(); }
	function get_col( $q ) { return $this->pdo->query( $q )->fetchAll( PDO::FETCH_COLUMN ); }
	function add( $t, array $r ) { $this->pdo->prepare( "INSERT INTO $t (" . implode( ',', array_keys( $r ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $r ), '?' ) ) . ')' )->execute( array_values( $r ) ); }
}
foreach ( array( 'people', 'money', 'share-gaps', 'early-mlc', 'persons', 'export', 'summary' ) as $c ) {
	require SONGPRESS_DIR . 'includes/class-' . $c . '.php';
}

/* Made-up people. Everything through 2025 Q4 is counted as paid in full, as on the Money screen. */
$GLOBALS['opts']  = array( 'songpress_band_settled' => '2025-Q4' );
$GLOBALS['class'] = 'manager';
$wpdb = new Db();
$earn = array(
	array( 'Maren Holt', '2024-Q3', 'mlc', 41.333333 ), array( 'Maren Holt', '2024-Q4', 'ascap', 118.204 ), array( 'Maren Holt', '2025-Q2', 'distrokid', 63.121212 ),
	array( 'Maren Holt', '2025-Q4', 'ccli', 77.505 ), array( 'Maren Holt', '2026-Q1', 'distrokid', 58.333333 ), array( 'Maren Holt', '2026-Q1', 'mlc', 24.004 ),
	array( 'Maren Holt', '2026-Q2', 'distrokid', 71.333333 ), array( 'Maren Holt', '2026-Q2', 'ascap', 132.413 ), array( 'Maren Holt', '2026-Q3', 'distrokid', 66.333333 ),
	array( 'Maren Holt', '2026-Q3', 'ccli', 39.5 ), array( 'Theo Brandt', '2026-Q2', 'mlc', 20 ), array( 'Theo Brandt', '2026-Q3', 'soundexchange', 12.345 ),
	array( 'Una Reyes', '2025-Q3', 'mlc', 15.5 ),
);
foreach ( $earn as $i => $e ) {
	$wpdb->add( 'person_earnings', array( 'person' => $e[0], 'person_key' => Songpress_People::key_for( $e[0] ), 'work_title' => 'Song ' . $i, 'song_id' => $i, 'quarter' => $e[1], 'src' => $e[2], 'amount' => $e[3] ) );
}
$wpdb->add( 'profiles', array( 'kind' => 'band', 'name' => 'The Lantern Rows', 'name_key' => 'the lantern rows', 'aliases' => '', 'payee' => 'Maren Holt' ) );
$wpdb->add( 'songs', array( 'id' => 90, 'artist' => 'The Lantern Rows' ) );
$wpdb->add( 'earnings', array( 'song_id' => 90, 'quarter' => '2026-Q2', 'src' => 'distrokid', 'amount' => 48.123456 ) );
$wpdb->add( 'earnings', array( 'song_id' => 90, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 30.006 ) );
$pay = array(
	array( 'Maren Holt', 2025, 4, 500, '2026-01-12', '2026-01-12: 500.00', 1 ), // before the settled line: whatever was entered, those quarters count as paid in full
	array( 'Maren Holt', 2026, 1, 82.34, '2026-10-02', "2026-05-01: 50.00 first part\n2026-10-02: 32.34 sent in the fall, private note", 1 ),
	array( 'Maren Holt', 2026, 2, 200, '2026-08-15', 'typed by hand', 1 ),
	array( 'Maren Holt', 2026, 3, 60, null, 'planned', 0 ), // planned, not paid
	array( 'Theo Brandt', 2026, 2, 25, '2026-09-01', '2026-09-01: 25.00', 1 ), // more than the quarter earned
	array( 'Theo Brandt', 2026, 3, 9, '2026-09-02', 'Correction', 1 ),
);
foreach ( $pay as $i => $p ) {
	$wpdb->add( 'payments', array( 'id' => $i + 1, 'pay_year' => $p[1], 'pay_quarter' => $p[2], 'kind' => 'writer', 'party' => $p[0], 'party_key' => Songpress_People::key_for( $p[0] ), 'amount' => $p[3], 'paid' => $p[6], 'paid_on' => $p[4], 'notes' => $p[5] ) );
}

function page( $q ) {
	parse_str( $q, $_GET );
	$_GET += array( '_wpnonce' => 'nonce-songpress_export', 'sp_export' => 'summary' );
	return Songpress_Summary::page();
}
if ( 'page' === ( $argv[1] ?? '' ) ) {
	echo page( $argv[2] ?? '' );
	exit;
}
if ( 'money' === ( $argv[1] ?? '' ) ) { // the people part of the Money screen, for a picture
	$_GET = array();
	echo money_screen();
	exit;
}

$n   = 0;
$bad = 0;
function check( $name, $got, $want ) {
	++$GLOBALS['n'];
	if ( $got !== $want ) {
		++$GLOBALS['bad'];
		echo "FAIL $name\n  got  " . json_encode( $got ) . "\n  want " . json_encode( $want ) . "\n";
	}
}
function money_screen() {
	$m = new ReflectionMethod( 'Songpress_Money', 'people_html' );
	$m->setAccessible( true );
	return $m->invoke( null, array( '2026-Q3', '2026-Q2', '2026-Q1', '2025-Q4', '2025-Q3', '2025-Q2', '2025-Q1', '2024-Q4', '2024-Q3' ), '' );
}
/* the Money screen's own table for a person: row label => column => what it says */
function money_table( $name ) {
	$d = new DOMDocument();
	@$d->loadHTML( '<?xml encoding="utf-8"?>' . money_screen() );
	$x = new DOMXPath( $d );
	$b = $x->query( '//section[@data-name="' . strtolower( $name ) . '"]' )->item( 0 );
	$h = array();
	foreach ( $x->query( './/thead//th', $b ) as $c ) { $h[] = trim( $c->textContent ); }
	$out = array( 'owed' => $x->query( './/div[@class="spm-owe"]/b', $b )->item( 0 )->textContent );
	foreach ( $x->query( './/tbody/tr', $b ) as $tr ) {
		$cells = array();
		foreach ( $x->query( './td', $tr ) as $i => $c ) { $cells[ $h[ $i + 1 ] ] = preg_match( '/\$[\d,]+\.\d\d/', $c->textContent, $m ) ? $m[0] : '$0.00'; }
		$out[ preg_replace( '/\+$/', '', trim( $x->query( './th', $tr )->item( 0 )->textContent ) ) ] = $cells;
	}
	return $out;
}
/* what the printed page says: the three figures on top, and each table as rows of text */
function read_page( $html ) {
	$d = new DOMDocument();
	@$d->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	$x   = new DOMXPath( $d );
	$out = array( 'text' => trim( preg_replace( '/\s+/', ' ', $x->query( '//div[@class="sheet"]' )->item( 0 )->textContent ) ), 'figs' => array(), 'tables' => array() );
	foreach ( $x->query( '//div[@class="figs"]/div' ) as $f ) { $out['figs'][ $x->query( './span', $f )->item( 0 )->textContent ] = $x->query( './b', $f )->item( 0 )->textContent; }
	foreach ( $x->query( '//table' ) as $t ) {
		$rows = array();
		foreach ( $x->query( './/tbody/tr', $t ) as $tr ) { $r = array(); foreach ( $x->query( './td', $tr ) as $c ) { $r[] = trim( $c->textContent ); } $rows[] = $r; }
		$out['tables'][ $x->query( './preceding-sibling::div[@class="lab"][1]', $t )->item( 0 )->textContent ] = $rows;
	}
	return $out;
}
$usd = function ( $v ) { return '$' . number_format( $v, 2 ); };

/* 1. every quarter, year and all time against the Money screen, for everyone */
foreach ( array( 'Maren Holt', 'Theo Brandt', 'Una Reyes' ) as $name ) {
	$key  = Songpress_People::key_for( $name );
	$m    = money_table( $name );
	$rows = Songpress_Money::my_rows( $key );
	$paid = Songpress_Money::paid_cells()[ $key ] ?? array();
	$all  = Songpress_Summary::of( $rows, $paid, 'all' );
	$p    = read_page( page( "who=$key&period=all" ) );
	check( "$name, all time: earned and paid as on Money", array( $p['figs']['Earned'], $p['figs']['Paid'] ), array( $m['Total']['All time'], $m['Paid']['All time'] ) );
	check( "$name, all time: owed as on Money", $p['figs']['Still owed'], in_array( $m['owed'], array( '$-0.01', '$-0.02', '$-0.00' ), true ) ? '$0.00' : $m['owed'] );
	check( "$name, all time: earned as on People", $p['figs']['Earned'], $usd( Songpress_Persons::total_for( $name ) ) );
	$rep  = Songpress_Persons::report( $name );
	$sums = array( 'earned' => 0.0, 'paid' => 0.0 );
	foreach ( array( '2024', '2025', '2026' ) as $y ) {
		$year = Songpress_Summary::of( $rows, $paid, $y );
		$qs   = array( 'earned' => 0.0, 'paid' => 0.0 );
		foreach ( array( 'Q1', 'Q2', 'Q3', 'Q4' ) as $q ) {
			$one = Songpress_Summary::of( $rows, $paid, "$y-$q" );
			$pq  = read_page( page( "who=$key&period=$y-$q" ) );
			if ( 'Theo Brandt' === $name && '2026-Q3' === "$y-$q" ) { $m['Paid'][ "$y-$q" ] = '$0.00'; } // Money shows the old "Correction" line there but counts it as nothing
			check( "$name, $y $q: earned and paid as on Money", array( $pq['figs']['Earned'], $pq['figs']['Paid'] ), array( $m['Total'][ "$y-$q" ] ?? '$0.00', $m['Paid'][ "$y-$q" ] ?? '$0.00' ) );
			check( "$name, $y $q: earned as on People", $pq['figs']['Earned'], $usd( array_sum( $rep['quarters'][ "$y-$q" ] ?? array() ) ) );
			if ( $one['left'] >= 0 ) { check( "$name, $y $q: owed as on Money", $pq['figs']['Still owed'], $m['Left'][ "$y-$q" ] ?? '$0.00' ); }
			$qs['earned'] += $one['earned'];
			$qs['paid']   += $one['paid'];
			check( "$name, $y $q: sources add up to the quarter", abs( array_sum( $one['src'] ) - $one['earned'] ) < 1e-9, true );
		}
		check( "$name, $y: the quarters add up to the year", array( abs( $qs['earned'] - $year['earned'] ) < 1e-9, abs( $qs['paid'] - $year['paid'] ) < 1e-9 ), array( true, true ) );
		check( "$name, $y: sources add up to the year", abs( array_sum( $year['src'] ) - $year['earned'] ) < 1e-9, true );
		$sums['earned'] += $year['earned'];
		$sums['paid']   += $year['paid'];
	}
	check( "$name: the years add up to all time", array( abs( $sums['earned'] - $all['earned'] ) < 1e-9, abs( $sums['paid'] - $all['paid'] ) < 1e-9 ), array( true, true ) );
	check( "$name: every period knows the whole balance", Songpress_Summary::of( $rows, $paid, '2026-Q1' )['all_left'], $all['left'] );
}
check( 'the made-up figures are not all zero', money_table( 'Maren Holt' )['Total']['2026-Q2'], '$251.87' );

check( 'fractions of a cent left by paid quarters are not money owed, a real cent is', array( Songpress_Summary::left( 170.6328, 170.64, 3 ), Songpress_Summary::left( 10.01, 10.0, 1 ), Songpress_Summary::left( 0.02, 0.0, 0 ), Songpress_Summary::left( 20.0, 25.0, 1 ) ), array( 0.0, 0.01, 0.02, -5.0 ) );

/* 2. what the page says */
$y = read_page( page( 'who=marenholt&period=2026' ) );
check( 'the page names the person and the period', array( strpos( $y['text'], 'Maren Holt' ) !== false, strpos( $y['text'], 'January to December 2026' ) !== false ), array( true, true ) );
check( 'a year lists its quarters', array_column( $y['tables']['Quarter by quarter'], 0 ), array( '2026 Q1', '2026 Q2', '2026 Q3', 'Total' ) );
check( 'all time lists its years', array_column( read_page( page( 'who=marenholt&period=all' ) )['tables']['Year by year'], 0 ), array( '2024', '2025', '2026', 'Total' ) );
check( 'a quarter has no list of quarters', array_keys( read_page( page( 'who=marenholt&period=2026-Q3' ) )['tables'] ), array( 'Where it came from' ) );
check( 'payments: each one with its own date, under the quarter it was for', $y['tables']['Payments'], array( array( 'May 1, 2026', '2026 Q1', '$50.00' ), array( 'Oct 2, 2026', '2026 Q1', '$32.34' ), array( 'Aug 15, 2026', '2026 Q2', '$200.00' ), array( 'Total', '$282.34' ) ) );
check( 'a payment sent in the fall for the first quarter is in the first quarter, not the fall', array( read_page( page( 'who=marenholt&period=2026-Q1' ) )['figs']['Paid'], read_page( page( 'who=marenholt&period=2026-Q4' ) )['figs']['Paid'] ), array( '$82.34', '$0.00' ) );
check( 'the page says how a payment is counted', strpos( $y['text'], 'A payment counts in the quarter it was paid for, even when it was sent later.' ) !== false, true );
check( 'a planned payment is not shown as paid', strpos( $y['text'], '$60.00' ), false );
check( 'the notes on a payment stay out', strpos( $y['text'], 'private note' ), false );
$old = read_page( page( 'who=marenholt&period=2025' ) );
check( 'settled quarters are one line, paid in full, not the amounts once typed', array( $old['tables']['Payments'][0], $old['figs']['Still owed'], strpos( $old['text'], '$500.00' ) ), array( array( 'Paid in full', 'Through 2025 Q4', $old['figs']['Paid'] ), '$0.00', false ) );
$th = read_page( page( 'who=theobrandt&period=2026' ) );
check( 'a money source this page has never heard of is still shown and counted', array( $th['tables']['Where it came from'][1], $th['figs']['Earned'] ), array( array( 'SOUNDEXCHANGE', '$12.35' ), '$32.35' ) );
check( 'a quarter paid more than it earned shows it, so the lines add up', array_column( $th['tables']['Quarter by quarter'], 3 ), array( '−$5.00', '$12.35', '$7.35' ) );
check( 'an old "Correction" line is left out, as on Money', count( $th['tables']['Payments'] ), 2 );
check( 'paid ahead reads as that', read_page( page( 'who=theobrandt&period=2026-Q2' ) )['figs'], array( 'Earned' => '$20.00', 'Paid' => '$25.00', 'Paid ahead' => '$5.00' ) );
check( 'a period with nothing says so', strpos( read_page( page( 'who=unareyes&period=2026-Q1' ) )['text'], 'Nothing was earned or paid for this period.' ) !== false, true );
/* printed lines that miss the printed total by a cent say why; lines that add up say nothing */
$cents = function ( array $rows, $col ) { $t = array_pop( $rows ); $c = function ( $s ) { return (int) round( 100 * (float) str_replace( array( '$', ',', '−' ), array( '', '', '-' ), $s ) ); }; return array_sum( array_map( $c, array_column( $rows, $col ) ) ) === $c( $t[ $col ] ); };
foreach ( array( 'marenholt', 'theobrandt', 'unareyes' ) as $w ) {
	foreach ( array( 'all', '2024', '2025', '2026', '2026-Q1', '2026-Q2', '2026-Q3' ) as $per ) {
		$p  = read_page( page( "who=$w&period=$per" ) );
		$ok = true;
		foreach ( $p['tables'] as $t => $rows ) {
			foreach ( 'Payments' === $t ? array() : range( 1, count( $rows[0] ) - 1 ) as $c ) { $ok = $ok && $cents( $rows, $c ); }
		}
		check( "$w $per: a rounding note only when it is needed", strpos( $p['text'], 'rounded to the cent' ) !== false, ! $ok );
	}
}
check( 'not a tax form and no ID numbers', preg_match( '/\b(tax|1099|SSN|EIN|TIN|IPI)\b/i', page( 'who=marenholt&period=all' ) ), 0 );

/* 3. the selector */
$h = page( 'who=marenholt&period=2026-Q2' );
preg_match_all( '/<option value="([^"]*)"( selected)?>/', $h, $m );
check( 'the selector has all time, every year and every quarter', array_values( array_diff( $m[1], array( 'marenholt', 'theobrandt', 'unareyes' ) ) ), array( 'all', '2026', '2025', '2024', '2026-Q3', '2026-Q2', '2026-Q1', '2025-Q4', '2025-Q3', '2025-Q2', '2025-Q1', '2024-Q4', '2024-Q3' ) );
check( 'and stands on what is shown', array_values( array_intersect_key( $m[1], array_filter( $m[2] ) ) ), array( 'marenholt', '2026-Q2' ) );
check( 'with no period it opens on the newest year', strpos( page( 'who=marenholt' ), '<option value="2026" selected>' ) !== false, true );
check( 'a period that makes no sense opens the newest year', strpos( page( 'who=unareyes&period=junk' ), '<option value="2025" selected>' ) !== false, true );
check( 'a person not known asks for one', strpos( page( 'who=nobody' ), 'Choose a person above.' ) !== false, true );
check( 'prints the way the Mac app understands, and the selector is not printed', array( substr_count( $h, 'onclick="window.print()"' ), strpos( $h, '@media print{body{background:#fff}.bar{display:none}' ) !== false, strpos( $h, 'class="pick"' ) > strpos( $h, '<div class="bar">' ) && strpos( $h, 'class="pick"' ) < strpos( $h, '<div class="sheet">' ) ), array( 1, true, true ) );
check( 'Money links each person to their summary', substr_count( money_screen(), 'sp_export=summary' ), 3 );

/* Close, on every page made by the export shell: back to the page it was opened from */
$close = function ( $from, $html = null ) {
	$GLOBALS['from'] = $from;
	$html = null === $html ? Songpress_Export::shell( '', 'landscape', 'Works list' ) : page( $html );
	$GLOBALS['from'] = false;
	return preg_match( '/<div class="bar">.*<a class="sp-close" id="sp-close" href="([^"]*)">Close<\/a>.*<\/div><div class="sheet">/s', $html, $m ) ? $m[1] : 'no Close';
};
check( 'Close goes back to the works list as it was', $close( 'https://site.test/app/?sp_q=rest&sp_pg=3' ), 'https://site.test/app/?sp_q=rest&amp;sp_pg=3' );
foreach ( array( 'no page before it' => false, 'another site' => 'https://else.test/app/', 'the bare address' => 'https://site.test/', 'another export' => 'https://site.test/?sp_export=work&song=8' ) as $w => $from ) {
	check( "Close after $w goes to the works list", $close( $from ), 'https://site.test/app/' );
}
check( 'Close on a summary whose period was changed goes to Money', $close( 'https://site.test/?sp_export=summary&who=marenholt', 'who=marenholt&period=2026' ), 'https://site.test/app/?sp_page=money' );

/* 4. who may open it */
$open = function ( $class, $nonce = 'nonce-songpress_export' ) {
	$GLOBALS['class'] = $class;
	$_GET = array( 'sp_export' => 'summary', 'who' => 'marenholt', 'period' => '2026', '_wpnonce' => $nonce );
	ob_start();
	try { Songpress_Export::page(); $r = 'opened'; } catch ( Stop $e ) { $r = $e->getMessage(); }
	$text = ob_get_clean();
	$GLOBALS['class'] = 'manager';
	return array( $r, strpos( $text, 'Maren' ) );
};
foreach ( array( 'writer', 'contributor', 'viewer', '' ) as $c ) {
	check( ( $c ?: 'signed out' ) . ' cannot open it, and sees no figures', $open( $c ), array( 'Not allowed.', false ) );
}
check( 'nor can a Manager through an address that has gone stale', $open( 'manager', 'old' ), array( 'Not allowed.', false ) );
foreach ( array_keys( Songpress_Caps::perms() ) as $c ) {
	$GLOBALS['class'] = $c;
	check( "$c: the summary opens exactly when Money does", Songpress_Summary::allowed(), Songpress_Caps::can( 'money' ) );
}
check( 'Managers and Administrators may', array_keys( array_filter( Songpress_Caps::perms(), function ( $p ) { return in_array( 'money', $p, true ); } ) ), array( 'administrator', 'manager' ) );

echo $bad ? "$bad of $n failed\n" : "earnings summary: $n checks passed\n";
exit( $bad ? 1 : 0 );
