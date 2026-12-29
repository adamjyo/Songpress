<?php
// Checks that the ChordPro tool shows Photo to ChordPro only to someone logged in who may use it, in the plain tool, the
// work editor's tool (embed) and the Transcriber, and never in the sheet view. Run: php tests/photochart-page.php
define( 'ABSPATH', '/' );
define( 'SONGPRESS_URL', '/wp-content/plugins/songpress/' );
define( 'SONGPRESS_VERSION', '9.9.9' );
define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' );
$GLOBALS['sp_in'] = false;
function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_kses_post( $s ) { return $s; }
function nocache_headers() {}
function get_bloginfo() { return 'Site'; }
function get_option( $k, $d = false ) { return 'songpress_groq_key' === $k ? 'gsk_test' : $d; }
function wp_parse_args( $a, $d ) { return array_merge( $d, $a ); }
function absint( $n ) { return abs( (int) $n ); }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function home_url( $p ) { return 'https://site.test' . $p; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function is_user_logged_in() { return $GLOBALS['sp_in']; }
function songpress_public_donate_link() { return ''; }
class Songpress_Caps { static function can( $p ) { return $GLOBALS['sp_in']; } static function can_see_song( $id ) { return in_array( $id, array( 8, 9, 11 ), true ); } }
class Songpress_Songs {
	static function get( $id ) {
		if ( 9 === $id ) { // a version that follows its original and has no key, tempo or time of its own
			return (object) array( 'id' => 9, 'family_id' => 5, 'version_no' => 1, 'own_writers' => 0, 'chordpro' => '', 'musical_key' => '', 'tempo' => '', 'time_signature' => '', 'title' => 'All My Heart' );
		}
		if ( 11 === $id ) { // a Unique version with its own key and no tempo or time
			return (object) array( 'id' => 11, 'family_id' => 5, 'version_no' => 2, 'own_writers' => 1, 'chordpro' => '', 'musical_key' => 'C', 'tempo' => '', 'time_signature' => '', 'title' => 'All My Heart' );
		}
		if ( 10 === $id ) {
			return (object) array( 'id' => 10, 'family_id' => 5, 'version_no' => 0, 'own_writers' => 0, 'chordpro' => '', 'musical_key' => 'Bb', 'tempo' => '68', 'time_signature' => '4/4', 'title' => 'All My Heart', 'writing_date' => '2011' );
		}
		return (object) array( 'id' => $id, 'family_id' => 0, 'chordpro' => '', 'musical_key' => 'Bb', 'tempo' => '72', 'time_signature' => '6/8', 'title' => 'Harbor <Lights>', 'writing_date' => 'Written 5/14/2008' );
	}
	static function credits( $id ) { // publishers: two on work 8 (one entered twice), one on the original work 10, none on the versions
		$p = function ( $n ) { return (object) array( 'role' => 'publisher', 'name' => $n ); };
		$w = (object) array( 'role' => 'writer', 'name' => 'Adam Page' );
		if ( 8 === $id ) { return array( $w, $p( 'Octobear Studios' ), $p( 'Red Beard Music' ), $p( 'octobear studios' ) ); }
		if ( 10 === $id ) { return array( $w, $p( 'Root Songs' ) ); }
		return array( $w );
	}
	static function is_unique( $s ) { return $s && 0 !== (int) $s->version_no && ! empty( $s->own_writers ); }
	static function display_title( $s ) { return $s->title; }
	static function authors_line( $id, $x ) { return 'Adam Page, Jo Smith'; }
	static function identifiers( $id ) { return array(); }
	static function by_token( $t ) { return null; }
}
function wp_get_attachment_url( $id ) { return ''; }
class Songpress_Install { static function table( $t ) { return 'wp_sp_' . $t; } }
class SP_Test_DB { function prepare( $q, ...$a ) { return vsprintf( str_replace( '%d', '%d', $q ), $a ); } function get_var( $q ) { return false !== strpos( $q, 'family_id = 5' ) ? 10 : null; } }
$GLOBALS['wpdb'] = new SP_Test_DB();
function sanitize_text_field( $s ) { return $s; }
function wp_unslash( $s ) { return $s; }
class Songpress_Editor { static function credit_names() { return array( 'people' => array( 'Adam Page', 'Jo <Smith>' ), 'bands' => array( 'Octobear' ) ); } }
class Songpress_Screens { static function url( $s ) { return '/settings'; } }
class Songpress_Access { static function app_url() { return '/app'; } }
class Songpress_Transcriber {
	const KEY = 'songpress_groq_key';
	static function can_use() { return is_user_logged_in() && Songpress_Caps::can( 'edit_own' ); }
	static function has_key() { return true; }
	static function panel() { return '<section id="ct-tr"></section>'; }
	static function config() { return array(); }
}
require __DIR__ . '/../includes/class-chordtool.php';
require __DIR__ . '/../includes/class-photochart.php';

$fail = 0; $n = 0;
function check( $name, $got, $want ) {
	global $fail, $n; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}
// render() ends with exit, so each page is drawn by a second run of this file: php tests/photochart-page.php IN TR QUERY
if ( isset( $argv[1] ) ) {
	$GLOBALS['sp_in'] = '1' === $argv[1];
	parse_str( $argv[3] ?? '', $_GET );
	@Songpress_ChordTool::render( '1' === $argv[2] ); // phpcs:ignore -- header() in the CLI
}
function page( $in, $tr, $get = array() ) {
	return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . ( $in ? '1' : '0' ) . ' ' . ( $tr ? '1' : '0' ) . ' ' . escapeshellarg( http_build_query( $get ) ) );
}
function has( $h, $s ) { return false !== strpos( $h, $s ); }

$out = page( false, false );
check( 'logged out: no photo button', has( $out, 'id="ct-photo"' ), false );
check( 'logged out: no camera button', has( $out, 'id="ct-camera"' ), false );
check( 'logged out: no photo script', has( $out, 'photochart.js' ), false );
check( 'logged out: no nonce on the page', has( $out, 'nonce-songpress_photo' ), false );
check( 'logged out: says it never leaves the browser', has( $out, 'Works in your browser only.' ), true );

$in = page( true, false );
check( 'logged in: photo button takes several pictures, PDFs, Pages and Word files', has( $in, '<input type="file" id="ct-photo" accept="image/*,.pdf,application/pdf,.pages,.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple hidden>' ), true );
check( 'logged in: camera button opens the back camera', has( $in, '<input type="file" id="ct-camera" accept="image/*" capture="environment" hidden>' ), true );
check( 'logged in: plain words on the button', has( $in, '<span class="ct-cap">Photo or file</span>' ), true );
check( 'logged in: the browser is told where the PDF reader is', has( $in, 'assets\\/vendor\\/pdfjs\\/' ), true );
check( 'logged in: config before the script', strpos( $in, 'window.SP_PHOTO=' ) < strpos( $in, 'photochart.js?v=9.9.9' ), true );
check( 'logged in: after the chord tool script', strpos( $in, 'chordtool.js?v=' ) < strpos( $in, 'photochart.js?v=' ), true );
check( 'logged in: has its own nonce', has( $in, '"nonce":"nonce-songpress_photo"' ), true );
check( 'logged in: never the key', has( $in, 'gsk_test' ), false );
check( 'logged in: a place for messages', has( $in, 'id="ct-photomsg"' ), true );
check( 'logged in: says the photo or document goes to Groq', has( $in, 'sends the photo or document to Groq' ), true );

$em = page( true, false, array( 'embed' => '1' ) );
check( 'work editor tool: photo button', has( $em, 'id="ct-photo"' ), true );
check( 'work editor tool: a drop spot over the chart, for the same reader', strpos( $em, '<label class="ct-drop" id="ct-drop" for="ct-photo">' ) < strpos( $em, '<textarea id="ct-text"' ) && has( $em, 'id="ct-drop"' ), true );
check( 'logged out: no drop spot', has( $out, 'id="ct-drop"' ), false );
check( "the reader's address has the file's own change time", has( $em, 'photochart.js?v=9.9.9-' . filemtime( dirname( __DIR__ ) . '/assets/photochart.js' ) . '"' ), true );

$tr = page( true, true );
check( 'Transcriber: no drop spot', has( $tr, 'id="ct-drop"' ), false );
check( 'transcriber: photo icon button', has( $tr, 'class="ct-b ct-ib ct-photo"' ), true );
check( 'transcriber: camera icon button', has( $tr, 'class="ct-b ct-ib ct-cam"' ), true );
check( 'transcriber: photo script', has( $tr, 'photochart.js' ), true );

$sv = page( true, false, array( 'sheet' => '1' ) );
check( 'sheet view: no photo buttons', has( $sv, 'id="ct-photo"' ), false );

// the section palette (Verse 1 … New page) is the middle column, between the chart box and the preview, in the tool,
// the work editor's tool and the Transcriber; the preview is the printable chord sheet itself
foreach ( array( 'tool' => $out, 'work editor tool' => $em, 'transcriber' => $tr ) as $w => $h ) {
	check( "$w: three columns", has( $h, '<main class="ct-main ct-3col">' ), true );
	check( "$w: section palette in the middle column, after the chart box", has( $h, '<aside class="ct-pal"><div class="sp-secpal" data-for="ct-text"' ) && strpos( $h, '<textarea id="ct-text"' ) < strpos( $h, 'class="ct-pal"' ), true );
	check( "$w: its script once", substr_count( $h, 'window.SPSections = root.SPSections' ) + substr_count( $h, 'root.SPSections = root.SPSections' ), 1 );
	check( "$w: all directives open beside the editor on a wide screen", has( $h, '<details class="sp-secpal-all" data-open-wide="1">' ), true );
}
check( 'tool: the preview is the printable sheet', has( $out, '<iframe id="ct-sheetframe"' ) && has( $out, '&sheet=1&nobar=1' ), true );
check( 'tool: the preview comes after the palette', strpos( $out, 'class="ct-pal"' ) < strpos( $out, 'id="ct-sheetframe"' ), true );
check( 'work editor tool: the sheet shows that work', (bool) preg_match( '/id="ct-sheetframe"[^>]*src="[^"]*&sheet=1&nobar=1&song=7"/', page( true, false, array( 'embed' => '1', 'song' => '7' ) ) ), true );
check( 'tool: one column on a phone', has( $out, '@media(max-width:860px){.ct-main.ct-3col{grid-template-columns:1fr}' ), true );
check( 'tool: smaller text in the chart box', has( $out, '.ct-3col #ct-text{font-size:12.5px' ), true );
check( 'palette: the eight sections in order', preg_match_all( '/data-sec="([a-z0-9]+)"/', $out, $m ) ? implode( ',', array_slice( $m[1], 0, 8 ) ) : '', 'verse1,verse2,chorus,bridge,verse3,refrain,column,page' );
check( 'palette: chips can be dragged and reached by keyboard', has( $out, 'role="button" tabindex="0" draggable="true" data-sec="verse1" title="{sov: Verse 1}"' ), true );
check( 'palette: room for every directive', has( $out, '<summary>All ChordPro directives</summary><div class="sp-secpal-all-list"></div></details>' ), true );
check( 'logged out: no writers list (the tool is public)', has( $out, '<div class="sp-secpal-who"' ) || has( $out, 'Adam Page' ), false );
check( 'logged in: credits picker', has( $in, '<select class="sp-secpal-role"' ) && has( $in, '<option value="composer">Writer {composer}</option>' ) && ! has( $in, '{authors}' ) && has( $in, '<option value="artist">Performer {artist}</option>' ), true );
check( 'logged in: writers from the writers list, escaped', has( $in, '<optgroup label="Writers"><option value="Adam Page">Adam Page</option><option value="Jo &lt;Smith&gt;">Jo &lt;Smith&gt;</option></optgroup>' ), true );
check( 'logged in: bands always write {artist}', has( $in, '<option value="Octobear" data-dir="artist">Octobear</option>' ), true );
check( 'palette: new column and new page short codes', has( $out, 'title="{colb}">New column' ) && has( $out, 'title="{np}">New page' ), true );
// the toolbar over the tool: icons with short captions, in groups, with no section buttons (they are in the middle column)
check( 'toolbar: an icon toolbar', has( $out, '<div class="ct-bar ct-tbar" role="toolbar" aria-label="ChordPro tools">' ), true );
check( 'toolbar: grouped', preg_match_all( '/<div class="ct-grp" role="group" aria-label="([A-Za-z]+)">/', $out, $g ) ? implode( ',', $g[1] ) : '', 'Transpose,Edit,Convert,File,More' );
check( 'toolbar: each button an icon over a caption, words in the tooltip', has( $out, 'data-ct="print" title="Print / Save PDF" aria-label="Print / Save PDF"><svg' ) && has( $out, '<span class="ct-cap">Print / PDF</span></button>' ), true );
check( 'toolbar: flats is a toggle that keeps its checkbox', has( $out, '<label class="ct-tb ct-tog" title="Spell chords with flats"><input type="checkbox" id="ct-flats">' ), true );
foreach ( array( 'tool' => $out, 'work editor tool' => $em, 'transcriber' => $tr ) as $w => $h ) {
	check( "$w: no Verse, Chorus or Bridge buttons in the toolbar", (bool) preg_match( '/data-ct="(verse|chorus|bridge)"/', $h ), false );
}
check( 'tool: no help line or reference under the chart box', has( $out, 'Write chords in square brackets' ) || has( $out, 'ChordPro reference' ), false );
check( 'toolbar: captions fold away on a phone', has( $out, '@media(max-width:640px){' ) && has( $out, '.ct-cap{display:none}' ), true );
check( 'sheet view: no palette', has( $sv, 'class="sp-secpal"' ), false );

// chord diagrams: shown in the middle column, each one a button that opens the diagram editor; the shapes load first
foreach ( array( 'tool' => $out, 'work editor tool' => $em, 'transcriber' => $tr ) as $w => $h ) {
	check( "$w: diagrams in the middle column", strpos( $h, 'class="ct-pal"' ) < strpos( $h, 'id="ct-diagrams"' ) && strpos( $h, 'id="ct-diagrams"' ) < strpos( $h, 'transcriber' === $w ? 'id="tr-sheet"' : 'id="ct-sheetframe"' ), true );
	check( "$w: the diagram editor", has( $h, '<dialog id="ct-dged"' ) && has( $h, 'id="ct-dggrid"' ) && has( $h, 'Save to chart' ), true );
	check( "$w: the ChordPro reader loads before both", false !== strpos( $h, 'chordpro-tags.js?v=' ) && strpos( $h, 'chordpro-tags.js?v=' ) < strpos( $h, 'chord-shapes.js?v=' ), true );
	check( "$w: chord shapes load before the tool", false !== strpos( $h, 'chord-shapes.js?v=' ) && strpos( $h, 'chord-shapes.js?v=' ) < strpos( $h, 'chordtool.js?v=' ), true );
	check( "$w: one diagram list", substr_count( $h, 'id="ct-diagrams"' ), 1 );
}
check( 'sheet view: chord shapes load before the tool', false !== strpos( $sv, 'chord-shapes.js?v=' ) && strpos( $sv, 'chord-shapes.js?v=' ) < strpos( $sv, 'chordtool.js?v=' ), true );
check( 'sheet view: the ChordPro reader loads first', false !== strpos( $sv, 'chordpro-tags.js?v=' ) && strpos( $sv, 'chordpro-tags.js?v=' ) < strpos( $sv, 'chord-shapes.js?v=' ), true );
// the parts of a sheet besides words and chords: grids, pictures, text blocks, songs one after the other (0.72.328)
foreach ( array( 'tool' => $out, 'work editor tool' => $em, 'transcriber' => $tr, 'sheet view' => $sv ) as $w => $h ) {
	$at = array_map( function ( $f ) use ( $h ) { return strpos( $h, $f . '.js?v=9.9.9' ); }, array( 'chordpro-tags', 'chord-shapes', 'chordpro-parts', 'chordtool' ) );
	$so = $at; sort( $so );
	check( "$w: the reader, the shapes, the sheet's parts, then the tool", ! in_array( false, $at, true ) && $so === $at, true );
	check( "$w: none of the old preview's controls", (bool) preg_match( '/id="ct-(size|cols|preview)"/', $h ), false );
}
foreach ( array( 'sh-gr{' => 'a row of a chord grid', 'sh-gr .gb{' => 'a bar line', 'sh-gr .gc{' => 'a grid chord', 'sh-img{' => 'a picture', 'sh-img img{max-width:100%' => 'a picture no wider than its column', 'sh-text{' => 'a text block', 'sh-sub{' => 'the line under the title', 'sh-song h1{' => 'the next song\'s title', 'sh-chd{' => 'chord diagrams in the page', 'cb i.an{' => 'words over the line' ) as $c => $what ) {
	check( "sheet: has a style for $what", has( $sv, '#ct-sheet .' . $c ), true );
}
check( 'palette: brings the ChordPro reader with it, so it works in the work editor too', strpos( $out, 'root.SPTags = api' ) !== false && strpos( $out, 'root.SPTags = api' ) < strpos( $out, 'root.SPSections = root.SPSections' ), true );
check( 'logged in: a person can be credited as arranger', has( $in, '<option value="arranger">Arranger {arranger}</option>' ), true );
check( 'sheet: guitar tab in letters of one width', has( $sv, '#ct-sheet .sh-tab{' ) && has( $sv, 'font-family:Menlo,Consolas,monospace' ), true );
check( 'sheet view: no diagram editor', has( $sv, 'id="ct-dged"' ), false );
check( 'sheet view: its own diagrams', substr_count( $sv, 'id="ct-diagrams"' ), 1 );

check( 'sheet: a blank row between the heading and the first section', has( $sv, '#ct-sheet .sh-head{margin:0 0 26pt}#ct-sheet .sh-head>p:last-child{margin-bottom:0}' ), true );

// a chart that belongs to a work: the work's details go to the sheet, and the work editor's tool can put them in the chart
$wk = page( true, false, array( 'embed' => '1', 'song' => '8' ) );
check( 'work editor tool: From work button', has( $wk, 'data-ct="fromwork"' ) && has( $wk, '<span class="ct-cap">From work</span>' ), true );
check( 'work editor tool: the work\'s details on the page, escaped', has( $wk, '"title":"Harbor \u003CLights\u003E"' ) && ! has( $wk, 'Harbor <Lights>' ), true );
check( 'work editor tool: writers, time, tempo and key', has( $wk, '"by":"Adam Page | Jo Smith","key":"Bb","tempo":"72","time":"6\/8"' ), true );
check( 'work editor tool for a work you cannot see: no From work', has( $em, 'data-ct="fromwork"' ), false );
check( 'plain tool: no From work', has( $in, 'data-ct="fromwork"' ), false );
$ws = page( true, false, array( 'sheet' => '1', 'nobar' => '1', 'song' => '8' ) );
check( 'sheet for a work: its details', has( $ws, '"title":"Harbor \u003CLights\u003E"' ), true );
// a version follows its original's key, tempo and time (0.72.320); a Unique one keeps its own and takes only what it lacks
$vs = page( true, false, array( 'sheet' => '1', 'nobar' => '1', 'song' => '9' ) );
check( 'sheet for a version that follows: the original work\'s key, tempo and time', has( $vs, '"key":"Bb","tempo":"68","time":"4\/4"' ), true );
$us = page( true, false, array( 'sheet' => '1', 'nobar' => '1', 'song' => '11' ) );
check( 'sheet for a Unique version: its own key, the original\'s tempo and time where it has none', has( $us, '"key":"C","tempo":"68","time":"4\/4"' ), true );
// copyright lines from the work (0.72.329): chordpro.org's {copyright: year owner}, the Written on year and each publisher once
check( 'sheet copyright: the writing year and each publisher, once each', has( $ws, '"copyright":["2008 Octobear Studios","2008 Red Beard Music"]' ), true );
check( 'sheet copyright: a version that follows takes the original\'s year and publishers', has( $vs, '"copyright":["2011 Root Songs"]' ), true );
check( 'sheet copyright: a Unique version with no publisher has no copyright line', has( $us, '"copyright":[]' ), true );
check( 'year_of: a full date, a bare year, no year', array( Songpress_ChordTool::year_of( '2008-05-14' ), Songpress_ChordTool::year_of( '1999' ), Songpress_ChordTool::year_of( 'May 2020' ), Songpress_ChordTool::year_of( '' ), Songpress_ChordTool::year_of( '12345' ) ), array( '2008', '1999', '2020', '', '' ) );

// what the photo reader is asked to write: the standard's own tags, each person in the right one
$ask = Songpress_PhotoChart::prompt();
foreach ( array( '{composer: ', '{lyricist: ', '{arranger: ', '{artist: ', '{meta: ccli ', '{meta: iswc ', '{start_of_tab}', '{copyright: ' ) as $c ) {
	check( "photo reader: asked for $c", has( $ask, $c ), true );
}
check( 'photo reader: no tag the standard lacks', has( $ask, '{ccli:' ) || has( $ask, '{iswc:' ), false );

// the ChordPro reference under the song form's box: every kind of tag the sheet follows
$ref = Songpress_ChordTool::reference_html( 'cp' );
foreach ( array( '{arranger: }', '{meta: iswc }', '{transpose: }', '{start_of_grid}', '{sog}', '{image: }', '{define: }', '{chord: }', '{columns: }', '{col: }', '{new_song}', '{ns}', '{no_grid}', '{ng}', '[*]' ) as $c ) {
	check( "reference: $c", has( $ref, 'data-ins="' . $c . '"' ), true );
}
check( 'reference: iswc in {meta: }, as the standard has it', has( $ref, 'data-ins="{iswc: }"' ), false );
check( 'reference: the cursor lands before the brace, in {meta: iswc } too', has( $ref, 'indexOf(" }")' ), true );

echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
exit( $fail ? 1 : 0 );
