<?php
/* Run by tests/versions.php. Saving from the pages: the editor, the phone form, a writing session, the chart writer, the serial box and
   the bulk edit, on a version whose words, people and publishing numbers are one set with its original's. */

$_POST = array();
$_GET  = array();
$ss_id   = 'songpress_songs';
$ss_mk   = function () {
	$r = Songpress_Songs::create( array( 'title' => 'Shared Song', 'musical_key' => 'C', 'tempo' => '90', 'lyrics' => 'first words', 'story' => 'its story' ), 1 );
	Songpress_Songs::replace_credits( $r, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => '100' ), array( 'role' => 'publisher', 'name' => 'Ann Pub' ) ) );
	Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'ascap', 'value' => '11' ), array( 'kind' => 'iswc', 'value' => 'T-1' ) ), 0 );
	Songpress_Songs::sync_shared( $r );
	return array( $r, Songpress_Songs::create_version( $r, 1 ), Songpress_Songs::create_version( $r, 1 ) );
};
$ss_send = function ( $id, $post ) { // the editor's save
	$_POST = $post + array( 'song_id' => $id, 'revision' => (int) ( Songpress_Songs::get( $id )->revision ?? 0 ), 'stage' => 'Demo' );
	$got = null;
	try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $got = $a; }
	$_POST = array();
	return $got;
};
$ss_f    = function ( $id, $f ) { return (string) Songpress_Songs::get( $id )->$f; };
$ss_go   = function ( $fn ) { try { call_user_func( $fn ); } catch ( SP_Went $e ) { return rawurldecode( $e->getMessage() ); } return ''; };

// ---- the editor ----
list( $r, $v, $w ) = $ss_mk();
$a = $ss_send( $v, array( 'title' => 'Typed Title', 'alt_titles' => 'Typed', 'writing_date' => '1999-01-01', 'musical_key' => 'G', 'lyrics' => 'better words', 'copyright_date' => '2024', 'credits' => array( 'writer' => array( array( 'name' => 'Ann', 'share' => '50' ), array( 'name' => 'Bo', 'share' => '50' ) ), 'publisher' => array( array( 'name' => 'Ann Pub' ) ) ), 'credit_roles' => array( 'writer', 'publisher', 'performer', 'producer' ), 'codes' => array( array( 'kind' => 'ascap', 'value' => '22' ), array( 'kind' => 'iswc', 'value' => '' ), array( 'kind' => 'isrc', 'value' => 'QZSHR2600001' ) ) ) );
check( 'shared, editor: a save on an ordinary version is taken, without its title', array( $a->ok, $ss_f( $v, 'title' ), $ss_f( $v, 'alt_titles' ), $ss_f( $v, 'writing_date' ), $ss_f( $r, 'title' ) ), array( true, 'Shared Song', '', '', 'Shared Song' ) );
check( 'shared, editor: its words, copyright date, writers and numbers change on the original and the other version too', array_map( function ( $x ) use ( $ss_f, $ft_who, $ft_code ) { return array( $ss_f( $x, 'lyrics' ), $ss_f( $x, 'copyright_date' ), $ft_who( $x ), str_replace( ' isrc:QZSHR2600001', '', $ft_code( $x ) ) ); }, array( $r, $v, $w ) ), array_fill( 0, 3, array( 'better words', '2024', 'Ann:50 Bo:50 Ann Pub:-', 'ascap:22' ) ) );
check( 'shared, editor: its key and ISRC are its own', array( $ss_f( $v, 'musical_key' ), $ss_f( $r, 'musical_key' ), $ss_f( $w, 'musical_key' ), $ft_code( $v ) ), array( 'G', 'C', 'C', 'ascap:22 isrc:QZSHR2600001' ) );
check( 'shared, editor: the answer carries the revision the page can save with next', $a->data['revision'], (int) Songpress_Songs::get( $v )->revision );
$ss_send( $w, array( 'lyrics' => 'better words', 'credits' => array( 'writer' => array( array( 'name' => 'Ann', 'share' => '50' ), array( 'name' => 'Bo', 'share' => '50' ) ) ), 'credit_roles' => array( 'writer', 'publisher', 'performer', 'producer' ) ) );
check( 'shared, editor: the last publisher taken off on a version is taken off on all of them', array( people( $r, 'publisher' ), people( $v, 'publisher' ), people( $w, 'publisher' ) ), array( array(), array(), array() ) );
$_POST = array( 'song_id' => $r, 'revision' => 1, 'stage' => 'Demo', 'title' => '' );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $x ) { $a = $x; }
$a = $ss_send( $r, array( 'title' => '' ) );
check( 'shared, editor: an original still needs its title', array( $a->ok, $a->data['msg'] ), array( false, 'A title is required.' ) );

// a Unique version: its own from the first change, item by item
list( $r, $v, $w ) = $ss_mk();
Songpress_Songs::set_unique( $v, true );
$ss_send( $v, array( 'lyrics' => 'first words', 'story' => 'typed', 'credits' => array( 'writer' => array( array( 'name' => 'Ann', 'share' => '50' ), array( 'name' => 'Cy', 'share' => '50' ) ), 'publisher' => array( array( 'name' => 'Ann Pub' ) ) ), 'codes' => array( array( 'kind' => 'ascap', 'value' => '11' ), array( 'kind' => 'iswc', 'value' => 'T-1' ) ) ) );
check( 'shared, editor: a Unique version\'s writers stay on it, and its story is not taken', array( $ft_who( $v ), $ft_who( $r ), $ft_who( $w ), $ss_f( $v, 'story' ) ), array( 'Ann:50 Cy:50 Ann Pub:-', 'Ann:100 Ann Pub:-', 'Ann:100 Ann Pub:-', 'its story' ) );
$ss_send( $r, array( 'title' => 'Shared Song', 'lyrics' => 'second words', 'credits' => array( 'writer' => array( array( 'name' => 'Ann', 'share' => '100' ) ), 'publisher' => array( array( 'name' => 'New Pub' ) ) ), 'codes' => array( array( 'kind' => 'ascap', 'value' => '33' ), array( 'kind' => 'iswc', 'value' => 'T-1' ) ) ) );
check( 'shared, editor: what was not changed on a Unique version goes on following', array( $ss_f( $v, 'lyrics' ), $ft_who( $v ), $ft_code( $v ) ), array( 'second words', 'Ann:50 Cy:50 New Pub:-', 'ascap:33 iswc:T-1' ) );

// somebody who can open the version and not its original
list( $r, $v, $w ) = $ss_mk();
$GLOBALS['sp_no_edit'] = array( $r );
$GLOBALS['sp_regs']    = 0;
$a = $ss_send( $v, array( 'musical_key' => 'A', 'notes' => 'my note', 'lyrics' => 'not theirs', 'credits' => array( 'writer' => array( array( 'name' => 'Sly', 'share' => '100' ) ), 'performer' => array( array( 'name' => 'Band' ) ) ), 'credit_roles' => array( 'writer', 'publisher', 'performer', 'producer' ), 'codes' => array( array( 'kind' => 'ascap', 'value' => '99' ), array( 'kind' => 'isrc', 'value' => 'QZSHR2600002' ) ), 'reg_seen' => array( 'ascap' => 1 ), 'reg_prog' => array( 'ascap' => 1 ) ) );
check( 'shared, permission: the version\'s own details save', array( $a->ok, $ss_f( $v, 'musical_key' ), $ss_f( $v, 'notes' ), people( $v, 'performer' ), $ft_code( $v ) ), array( true, 'A', 'my note', array( 'Band:-' ), 'ascap:11 isrc:QZSHR2600002 iswc:T-1' ) );
check( 'shared, permission: what it shares with the original does not change anywhere', array( $ss_f( $r, 'lyrics' ), $ss_f( $v, 'lyrics' ), $ft_who( $r ), $ft_who( $v ), $ft_code( $r ), Songpress_Registrations::progress_of( (int) Songpress_Songs::get( $r )->family_id )['ascap'] ?? 0 ), array( 'first words', 'first words', 'Ann:100 Ann Pub:-', 'Ann:100 Ann Pub:-', 'ascap:11 iswc:T-1', 0 ) );
$_POST = array( 'song' => $v, 'chordpro' => "{title: Heard}\n", 'replace' => 1 );
try { Songpress_Transcriber::ajax_put(); } catch ( SP_Json_Answer $x ) { $a = $x; }
check( 'shared, permission: a transcribed chart is turned away', array( $a->ok, $ss_f( $r, 'chordpro' ) ), array( false, '' ) );
$_POST = array();
$ph    = Songpress_PhoneEdit::render( $v );
check( 'shared, permission: on the phone the words are read-only and the notes are open', array( substr_count( $ph, '<textarea readonly' ), false !== strpos( $ph, 'name="notes"' ) ), array( 3, true ) );
$_POST = array( 'song_id' => $v, 'sp_return' => 'https://site.test/', 'lyrics' => 'from the phone', 'base_lyrics' => md5( 'first words' ) );
$go    = $ss_go( array( 'Songpress_PhoneEdit', 'handle' ) );
$_GET  = array( 'sp_err' => 'original' );
check( 'shared, permission: words sent from an open phone page are handed back', array( false !== strpos( $go, 'sp_err=original' ), $ss_f( $r, 'lyrics' ), false !== strpos( Songpress_PhoneEdit::render( $v ), 'from the phone' ) ), array( true, 'first words', true ) );
$_GET  = array();
$GLOBALS['wpdb']->insert( 'wp_songpress_sessions', array( 'title' => 'S', 'song_id' => $v, 'session_date' => '2026-01-01', 'lyrics' => 'session words', 'audio_url' => '', 'notes' => '', 'owner_user_id' => 1 ) );
$ss_s = (int) $GLOBALS['wpdb']->insert_id;
$ss_row = function () use ( &$ss_s ) { return $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_sessions WHERE id = $ss_s" ); };
check( 'shared, permission: a writing session says why nothing changed', array( is_string( Songpress_Sessions::make_work( $ss_row() ) ), $ss_f( $r, 'lyrics' ) ), array( true, 'first words' ) );
$GLOBALS['sp_no_edit'] = array();

// ---- the phone form, a writing session and the chart writer, for somebody who can edit both ----
check( 'shared, phone: every box is open on an ordinary version', substr_count( Songpress_PhoneEdit::render( $v ), '<textarea readonly' ), 0 );
$_POST = array( 'song_id' => $v, 'sp_return' => 'https://site.test/', 'lyrics' => 'from the phone', 'base_lyrics' => md5( 'first words' ) );
$go    = $ss_go( array( 'Songpress_PhoneEdit', 'handle' ) );
check( 'shared, phone: words saved on a version are on the original and the others', array( false !== strpos( $go, 'sp_saved' ), $ss_f( $r, 'lyrics' ), $ss_f( $v, 'lyrics' ), $ss_f( $w, 'lyrics' ) ), array( true, 'from the phone', 'from the phone', 'from the phone' ) );
$_POST = array();
Songpress_Sessions::make_work( $ss_row() );
check( 'shared, session: its words go to the original and the others too', array( $ss_f( $r, 'lyrics' ), $ss_f( $w, 'lyrics' ) ), array( 'session words', 'session words' ) );
$_POST = array( 'song' => $v, 'chordpro' => "{title: Heard}\n", 'replace' => 1 );
try { Songpress_Transcriber::ajax_put(); } catch ( SP_Json_Answer $x ) { $a = $x; }
$_POST = array();
check( 'shared, chart writer: so does its chart', array( $a->ok, trim( $ss_f( $r, 'chordpro' ) ), trim( $ss_f( $w, 'chordpro' ) ) ), array( true, '{title: Heard}', '{title: Heard}' ) );

// ---- two saves at once ----
list( $r, $v, $w ) = $ss_mk();
$ss_db = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = $wpdb = new BusyWpdb( $ss_db );
$a = $ss_send( $v, array( 'lyrics' => 'too soon', 'musical_key' => 'B' ) );
$_POST = array( 'song_id' => $v, 'sp_return' => 'https://site.test/', 'lyrics' => 'too soon', 'base_lyrics' => md5( 'first words' ) );
$go = $ss_go( array( 'Songpress_PhoneEdit', 'handle' ) );
$_POST = array();
$GLOBALS['wpdb'] = $wpdb = $ss_db;
check( 'shared, two saves at once: while one of the family is being saved, another waits and then says so', array( $a->ok, ! empty( $a->data['wait'] ) && false !== strpos( $a->data['msg'], 'another save' ), $ss_f( $v, 'lyrics' ), $ss_f( $v, 'musical_key' ), false !== strpos( $go, 'sp_err=clash' ) ), array( false, true, 'first words', 'C', true ) );
$old = (int) Songpress_Songs::get( $w )->revision;
$ss_send( $v, array( 'lyrics' => 'newer words' ) );
$a = $ss_send( $w, array( 'revision' => $old, 'lyrics' => 'older page' ) );
check( 'shared, two saves at once: a page opened on another version before the change is turned away', array( $a->ok, $ss_f( $r, 'lyrics' ), $ss_f( $w, 'lyrics' ) ), array( false, 'newer words', 'newer words' ) );

// ---- the serial box ----
$_POST = array( 'song_id' => $v, 'serial' => '7777' );
try { Songpress_Admin::handle_set_serial_ajax(); } catch ( SP_Json_Answer $x ) { $a = $x; }
check( 'serial box: a version\'s number can be typed, and a plain one makes it an original work', array( $a->ok, $a->data['serial'], $ss_f( $v, 'serial' ), (int) $ss_f( $v, 'version_no' ), $ss_f( $v, 'lyrics' ) ), array( true, '7777', '7777', 0, $ss_f( $r, 'lyrics' ) ) );
$_POST['serial'] = $ss_f( $r, 'serial' ) . '-01';
try { Songpress_Admin::handle_set_serial_ajax(); } catch ( SP_Json_Answer $x ) { $a = $x; }
check( 'serial box: and back again', array( $a->ok, $ss_f( $v, 'serial' ), (int) $ss_f( $v, 'family_id' ) ), array( true, $ss_f( $r, 'serial' ) . '-01', (int) $ss_f( $r, 'family_id' ) ) );
$_POST = array();

// ---- the bulk edit ----
$ss_aj = new ReflectionProperty( 'Songpress_Admin', 'ajax' );
$ss_aj->setAccessible( true );
$ss_aj->setValue( null, false );
$ss_bulk = function ( $field, $text, $ids ) use ( $ss_go ) { $_POST = array( 'ids' => $ids, 'field' => $field, 'value_text' => $text, 'sp_return' => 'https://site.test/' ); $o = $ss_go( array( 'Songpress_Admin', 'handle_bulk' ) ); $_POST = array(); return $o; };
$go = $ss_bulk( 'artist', 'The Band', array( $r, $v ) );
check( 'bulk: the performing artist is set on versions and skipped on an original', array( $ss_f( $r, 'artist' ), $ss_f( $v, 'artist' ), false !== strpos( $go, 'sp_bulk=1' ), false !== strpos( $go, 'sp_bskip=1' ) ), array( '', 'The Band', true, true ) );
$ss_bulk( 'style', 'Folk', array( $r, $v ) );
check( 'bulk: the style is on no level any more', array( $ss_f( $r, 'style' ), $ss_f( $v, 'style' ), Songpress_Admin::bulk_value( 'style', '', 'Folk' ) ), array( '', '', '' ) );
$ss_bulk( 'genre', 'Folk', array( $w ) );
$ss_bulk( 'genre', 'Rock', array( $r ) );
check( 'bulk: genre on an original reaches the versions that still follow it', array( $ss_f( $r, 'genre' ), $ss_f( $v, 'genre' ), $ss_f( $w, 'genre' ) ), array( 'Rock', 'Rock', 'Folk' ) );

// ---- Delete selected ----
$ss_ids = array();
for ( $i = 0; $i < 33; $i++ ) { $ss_ids[] = Songpress_Songs::create( array( 'title' => "Put in twice $i" ), 1 ); }
$ss_left = function () use ( $ss_ids ) { return count( array_filter( array_map( array( 'Songpress_Songs', 'get' ), $ss_ids ) ) ); };
$ss_baks = function () { return count( glob( Songpress_Backup::dir() . '/backup-*-before-deleting-33-songs.json.gz' ) ); };
$ss_del  = function ( $ids ) use ( $ss_go ) { $_POST = array( 'ids' => $ids, 'do' => 'delete', 'sp_return' => 'https://site.test/' ); $o = $ss_go( array( 'Songpress_Admin', 'handle_bulk' ) ); $_POST = array(); return $o; };
$go = $ss_del( array_merge( $ss_ids, array( 99999999 ) ) );
check( 'bulk delete: all 33 go, after one backup', array( $ss_left(), $ss_baks(), false !== strpos( $go, 'sp_deleted=33' ) ), array( 0, 1, true ) );

// ---- the chord sheet's heading ----
list( $r, $v, $w ) = $ss_mk();
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
}
require_once __DIR__ . '/../includes/class-chordtool.php';
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'musical_key' => 'C', 'tempo' => '100', 'time_signature' => '4/4' ), array( 'id' => $r ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'musical_key' => 'E', 'tempo' => '0', 'time_signature' => '' ), array( 'id' => $v ) );
$_GET = array( 'song' => $v );
$a    = Songpress_ChordTool::sheet_config();
$_GET = array();
check( 'chord sheet: a version\'s own key heads it, and the original\'s tempo and time signature where it has none', array( $a['key'], $a['tempo'], $a['time'] ), array( 'E', '100', '4/4' ) );

// ---- the style is on no screen ----
$ss_src = function ( $f ) { return file_get_contents( __DIR__ . '/../includes/' . $f ); };
check( 'style: not offered in the bulk edit or in the search help', array( strpos( $ss_src( 'class-frontend.php' ), '<option value="style">' ), strpos( $ss_src( 'class-statsearch.php' ), 'genre style' ), strpos( $ss_src( 'class-statsearch.php' ), 'genre, style, writer' ) ), array( false, false, false ) );
