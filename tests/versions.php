<?php
// Checks that versions keep their own people and splits, using a SQLite stand-in for $wpdb.
// Run: php tests/versions.php   (the real plugin runs on MySQL in WordPress; this checks the logic and the SQL shape)
define( 'ABSPATH', '/x/' );
class WP_Error { public $code, $msg; function __construct( $c = '', $m = '' ) { $this->code = $c; $this->msg = $m; } function get_error_message() { return $this->msg; } function get_error_code() { return $this->code; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s ) { return $s; }
function current_time() { return '2026-01-01 00:00:00'; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return preg_replace( '/<\/?[a-z][^>]*>/i', '', (string) $s ); } // as WordPress does it: tags go
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); } }
function esc_url_raw( $s ) { return (string) $s; }
function wp_generate_password( $n ) { return substr( str_repeat( md5( uniqid( '', true ) ), 2 ), 0, $n ); }
function wp_get_attachment_url( $id ) { return 'https://site.test/uploads/audio-' . (int) $id . '.mp3'; }
function wp_get_attachment_metadata( $id ) { return 77 === (int) $id ? array( 'length' => 61.5 ) : array(); }
function wp_attachment_is_image( $id ) { return isset( $GLOBALS['sp_images'][ (int) $id ] ); }
if ( ! function_exists( 'get_post_meta' ) ) { function get_post_meta( $id, $k = '', $one = false ) { return $GLOBALS['sp_meta'][ (int) $id ][ $k ] ?? ''; } }
if ( ! function_exists( 'get_posts' ) ) { function get_posts( $a ) { $o = array(); foreach ( (array) ( $GLOBALS['sp_meta'] ?? array() ) as $id => $m ) { if ( isset( $m[ $a['meta_key'] ] ) ) { $o[] = $id; } } rsort( $o ); return $o; } }
if ( ! function_exists( 'get_the_title' ) ) { function get_the_title( $id ) { return 'Pic ' . (int) $id; } }
function wp_get_attachment_image_url( $id, $size = 'medium' ) { return 'https://site.test/uploads/art-' . (int) $id . '-' . $size . '.jpg'; }
function attachment_url_to_postid( $u ) { return preg_match( '#/uploads/(?:art|audio)-(\d+)\.#', $u, $m ) ? (int) $m[1] : 0; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr__( $s ) { return htmlspecialchars( (string) $s ); }
function number_format_i18n( $n ) { return number_format( $n ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_url( $s ) { return (string) $s; }
function get_current_user_id() { return 7; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $s ) ), '-' ); }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function wp_create_nonce( $a ) { return 'nonce'; }
function get_bloginfo( $k = '' ) { return 'Test Site'; }

if ( ! defined( 'ARRAY_N' ) ) { define( 'ARRAY_N', 'ARRAY_N' ); }
class FakeWpdb {
	public $prefix = 'wp_', $insert_id = 0; public $pdo;
	function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' ); $this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_families (id INTEGER PRIMARY KEY AUTOINCREMENT, family_no INT UNIQUE, created_at TEXT)' );
		$cols = "family_id INT, version_no INT, rollup INT DEFAULT 0, own_writers INT DEFAULT 0, own_keys TEXT DEFAULT '', revision INT DEFAULT 0, serial TEXT UNIQUE, legacy_id INT, title TEXT, alt_titles TEXT, status TEXT, stage TEXT, work_type TEXT, writing_date TEXT, musical_key TEXT, tempo TEXT, time_signature TEXT, genre TEXT, artist TEXT, album TEXT, release_title TEXT, release_date TEXT, scheduled_at TEXT, copyright_date TEXT, production_date TEXT, format TEXT, version_deal TEXT DEFAULT '', version_pubs TEXT, rec_owner TEXT DEFAULT '', license_info TEXT DEFAULT '', license_end TEXT DEFAULT '', style TEXT, themes TEXT, ai_prompt TEXT, art_prompt TEXT, lyrics TEXT, chords_lyrics TEXT, chordpro TEXT, story TEXT, notes TEXT, audio_url TEXT, art_id INT, audio_id INT, art_url TEXT, owner_id INT, artist_id INT DEFAULT 0, archived_at TEXT, share_token TEXT UNIQUE, created_at TEXT, updated_at TEXT";
		$this->pdo->exec( "CREATE TABLE wp_songpress_songs (id INTEGER PRIMARY KEY AUTOINCREMENT, $cols)" );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_credits (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, role TEXT, name TEXT, ipi TEXT, share REAL, user_id INT, position INT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_identifiers (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, kind TEXT, value TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_history (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, user_id INT, action TEXT, detail TEXT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_artists (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE, settings TEXT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT, name TEXT, name_key TEXT, payee TEXT, aliases TEXT, photo_id INT DEFAULT 0, photo_url TEXT, bio TEXT, email TEXT, phone TEXT, website TEXT, ipi TEXT, pro TEXT, birthday TEXT DEFAULT "", address TEXT, updated_at TEXT, UNIQUE(kind,name_key))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_playlists (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, name TEXT, shared INT DEFAULT 0, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_playlist_songs (id INTEGER PRIMARY KEY AUTOINCREMENT, playlist_id INT, song_id INT, position INT DEFAULT 0, UNIQUE(playlist_id,song_id))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_earnings (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, quarter TEXT, src TEXT, amount REAL, UNIQUE(song_id,quarter,src))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_person_earnings (id INTEGER PRIMARY KEY AUTOINCREMENT, person TEXT, person_key TEXT, work_title TEXT, song_id INT, quarter TEXT, src TEXT, amount REAL)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_payments (id INTEGER PRIMARY KEY AUTOINCREMENT, pay_year INT, pay_quarter INT, kind TEXT, party TEXT, party_key TEXT, amount REAL, paid INT, paid_on TEXT, notes TEXT, updated_at TEXT, UNIQUE(pay_year,pay_quarter,kind,party_key))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_streams (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT, service TEXT, streams INT, UNIQUE(day,service))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_stats (id INTEGER PRIMARY KEY AUTOINCREMENT, row_key TEXT UNIQUE, month TEXT, store TEXT, title TEXT, isrc TEXT, song_id INT, units INT, earnings REAL)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_statement_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, src TEXT, quarter TEXT, month TEXT, file_name TEXT, line_no INT, title TEXT, isrc TEXT, iswc TEXT, code TEXT, store TEXT, units INT, amount REAL, song_id INT, row_data TEXT, loaded_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_legacy_rows (id INTEGER PRIMARY KEY AUTOINCREMENT, source_table TEXT, row_key TEXT, row_data TEXT, imported_at TEXT, UNIQUE(source_table,row_key))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, spent_on TEXT, payee TEXT, category TEXT, amount REAL, song_id INT, person TEXT, notes TEXT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_journal (id INTEGER PRIMARY KEY AUTOINCREMENT, log_date TEXT, kind TEXT, title TEXT, notes TEXT, place TEXT, song_id INT DEFAULT 0, pinned INT DEFAULT 0, archived INT DEFAULT 0, song_key TEXT DEFAULT \'\', tempo TEXT DEFAULT \'\', authors TEXT DEFAULT \'\', latitude TEXT DEFAULT \'\', longitude TEXT DEFAULT \'\', source_key TEXT UNIQUE, user_id INT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_ratings (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, voter TEXT, stars INT, created_at TEXT, UNIQUE(song_id,voter))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_usage (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, user_id INT DEFAULT 0, kind TEXT, song_id INT DEFAULT 0, detail TEXT DEFAULT \'\', device TEXT DEFAULT \'\')' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_favorites (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, song_id INT, created_at TEXT, UNIQUE(user_id,song_id))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_art (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT DEFAULT 0, name TEXT, layers TEXT, preview_id INT DEFAULT 0, preview_url TEXT, source_key TEXT UNIQUE, user_id INT, created_at TEXT, updated_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_agreements (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, serial TEXT, kind TEXT, title TEXT, body TEXT, print_token TEXT UNIQUE, source_key TEXT UNIQUE, user_id INT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_signers (id INTEGER PRIMARY KEY AUTOINCREMENT, agreement_id INT, name TEXT, role TEXT, share TEXT, token TEXT UNIQUE, signed_as TEXT, signed_at TEXT, ip TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_activity (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT, kind TEXT, song_id INT DEFAULT 0, serial TEXT, title TEXT, detail TEXT, source_key TEXT DEFAULT \'\', created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_lyric_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, family_id INT, field TEXT, body TEXT, user_id INT DEFAULT 0, saved_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_date TEXT, session_time TEXT, title TEXT, song_id INT DEFAULT 0, location TEXT, notes TEXT, lyrics TEXT, audio_url TEXT, owner_user_id INT DEFAULT 0, source_key TEXT DEFAULT \'\', share_token TEXT DEFAULT \'\', lyrics_rev INT DEFAULT 0, lyrics_who TEXT DEFAULT \'\', tempo INT DEFAULT 120, meter TEXT DEFAULT \'4/4\', musical_key TEXT DEFAULT \'\', drums TEXT DEFAULT \'\', markers TEXT DEFAULT \'\', created_at TEXT, updated_at TEXT, archived_at TEXT DEFAULT NULL)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_session_here (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INT, user_id INT, name TEXT DEFAULT \'\', doing TEXT DEFAULT \'\', seen INT DEFAULT 0, UNIQUE(session_id,user_id))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_session_takes (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INT, user_id INT DEFAULT 0, author TEXT DEFAULT \'\', name TEXT DEFAULT \'\', attachment_id INT DEFAULT 0, url TEXT DEFAULT \'\', duration_ms INT DEFAULT 0, lag_ms INT DEFAULT 0, bpm INT DEFAULT 0, rate INT DEFAULT 0, offset_ms INT DEFAULT 0, trim_in_ms INT DEFAULT 0, trim_out_ms INT DEFAULT 0, fade_in_ms INT DEFAULT 0, fade_out_ms INT DEFAULT 0, loop_ms INT DEFAULT 0, comp_of INT DEFAULT 0, gain INT DEFAULT 100, muted INT DEFAULT 0, is_mix INT DEFAULT 0, track_id INT DEFAULT 0, binned INT DEFAULT 0, rev INT DEFAULT 0, rev_by INT DEFAULT 0, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_session_tracks (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INT, name TEXT DEFAULT \'\', color TEXT DEFAULT \'\', icon TEXT DEFAULT \'\', song_id INT DEFAULT 0, gain INT DEFAULT 100, pan INT DEFAULT 0, muted INT DEFAULT 0, position INT DEFAULT 0, user_id INT DEFAULT 0, rev INT DEFAULT 0, rev_by INT DEFAULT 0, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_session_people (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INT, name TEXT, person_key TEXT, user_id INT DEFAULT 0, ipi TEXT DEFAULT \'\', share TEXT DEFAULT \'\')' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_session_chat (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id INT, author TEXT, user_id INT DEFAULT 0, kind TEXT DEFAULT \'text\', body TEXT, audio_url TEXT, source_key TEXT DEFAULT \'\', created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_note_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT, title TEXT DEFAULT \'\', notes TEXT, user_id INT DEFAULT 0, saved_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT DEFAULT 0, area TEXT, action TEXT, subject TEXT DEFAULT \'\', detail TEXT, created_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_registrations (id INTEGER PRIMARY KEY AUTOINCREMENT, family_id INT, society TEXT, in_progress INT DEFAULT 0, started_on TEXT, reference TEXT, note TEXT, updated_at TEXT, updated_by INT, UNIQUE(family_id,society))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_recording_filings (id INTEGER PRIMARY KEY AUTOINCREMENT, isrc TEXT, society TEXT, state TEXT DEFAULT \'\', started_on TEXT, filed_on TEXT, reference TEXT DEFAULT \'\', note TEXT, updated_at TEXT, updated_by INT DEFAULT 0, UNIQUE(isrc,society))' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_pitches (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, channel TEXT, sent_to TEXT, sent_at TEXT, follow_up TEXT DEFAULT \'\', outcome TEXT DEFAULT \'open\', notes TEXT, user_id INT DEFAULT 0, created_at TEXT, updated_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_pitch_kits (song_id INTEGER PRIMARY KEY, wav_url TEXT, clean_url TEXT, instr_url TEXT, stems_url TEXT, photo_url TEXT, bio TEXT, bio_url TEXT, mood TEXT DEFAULT \'\', contact TEXT DEFAULT \'\', explicit INT DEFAULT 0, updated_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_songpress_links (id INTEGER PRIMARY KEY AUTOINCREMENT, song_id INT, kind TEXT, url TEXT)' );
	}
	function prepare( $sql, ...$a ) {
		if ( 1 === count( $a ) && is_array( $a[0] ) ) { $a = $a[0]; }
		$i = 0; return preg_replace_callback( '/%[dsf]/', function ( $m ) use ( &$i, $a ) { $v = $a[ $i++ ]; return '%d' === $m[0] ? (int) $v : ( '%f' === $m[0] ? sprintf( '%F', (float) $v ) : $this->pdo->quote( (string) $v ) ); }, $sql );
	}
	function esc_like( $s ) { return $s; }
	function get_var( $sql ) { if ( false !== strpos( $sql, 'GET_LOCK' ) ) { return 1; } if ( preg_match( "/^SHOW TABLES LIKE '(\\w+)'/", $sql, $m ) ) { return $this->pdo->query( "SELECT name FROM sqlite_master WHERE type = 'table' AND name = " . $this->pdo->quote( $m[1] ) )->fetchColumn() ?: null; } $r = $this->pdo->query( $sql )->fetchColumn(); return false === $r ? null : $r; }
	function get_row( $sql, $out = 'OBJECT' ) { return $this->pdo->query( $sql )->fetch( 'ARRAY_A' === $out ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ ) ?: null; }
	public $last_error = '';
	function flush() {}
	function get_col( $sql, $x = 0 ) { if ( preg_match( '/^SHOW COLUMNS FROM (\w+)/', $sql, $m ) ) { return array_column( $this->pdo->query( 'PRAGMA table_info(' . $m[1] . ')' )->fetchAll( PDO::FETCH_ASSOC ), 'name' ); } return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	function get_results( $sql, $out = 'OBJECT' ) { return $this->pdo->query( $sql )->fetchAll( 'ARRAY_N' === $out ? PDO::FETCH_NUM : PDO::FETCH_OBJ ); }
	function query( $sql ) { if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) { return 1; } return $this->pdo->exec( $sql ); }
	function insert( $t, $d ) { $k = array_keys( $d ); $st = $this->pdo->prepare( "INSERT INTO $t (" . implode( ',', $k ) . ') VALUES (' . implode( ',', array_fill( 0, count( $k ), '?' ) ) . ')' ); $st->execute( array_values( $d ) ); $this->insert_id = (int) $this->pdo->lastInsertId(); return 1; }
	function update( $t, $d, $w ) { $set = implode( ',', array_map( function ( $k ) { return "$k=?"; }, array_keys( $d ) ) ); $wh = implode( ' AND ', array_map( function ( $k ) { return "$k=?"; }, array_keys( $w ) ) ); $st = $this->pdo->prepare( "UPDATE $t SET $set WHERE $wh" ); $st->execute( array_merge( array_values( $d ), array_values( $w ) ) ); return $st->rowCount(); }
	function delete( $t, $w ) { $wh = implode( ' AND ', array_map( function ( $k ) { return "$k=?"; }, array_keys( $w ) ) ); $st = $this->pdo->prepare( "DELETE FROM $t WHERE $wh" ); $st->execute( array_values( $w ) ); return $st->rowCount(); }
}
$wpdb = new FakeWpdb();
require __DIR__ . '/../includes/class-serial.php';
require_once __DIR__ . '/../includes/class-archive-names.php';
require __DIR__ . '/../includes/class-versioninfo.php';
require __DIR__ . '/../includes/class-install.php';
require __DIR__ . '/../includes/class-history.php';
require __DIR__ . '/../includes/class-audit.php';
if ( ! defined( 'SONGPRESS_VERSION' ) ) { define( 'SONGPRESS_VERSION', '9.9.9' ); }
if ( ! defined( 'SONGPRESS_DB_VERSION' ) ) { define( 'SONGPRESS_DB_VERSION', '18' ); }
if ( ! defined( 'SONGPRESS_DIR' ) ) { define( 'SONGPRESS_DIR', dirname( __DIR__ ) . '/' ); }
$GLOBALS['sp_tmp'] = sys_get_temp_dir() . '/sp-test-' . getmypid();
if ( ! function_exists( 'wp_upload_dir' ) ) { function wp_upload_dir() { return array( 'basedir' => $GLOBALS['sp_tmp'], 'error' => false ); } }
if ( ! function_exists( 'trailingslashit' ) ) { function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; } }
if ( ! function_exists( 'wp_mkdir_p' ) ) { function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); } }
if ( ! function_exists( 'wp_normalize_path' ) ) { function wp_normalize_path( $p ) { return str_replace( '\\', '/', (string) $p ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } }
require_once __DIR__ . '/../includes/class-import.php';
if ( ! function_exists( 'remove_accents' ) ) { function remove_accents( $s ) { return strtr( (string) $s, array( 'é' => 'e', 'è' => 'e', 'á' => 'a', 'ñ' => 'n', 'ç' => 'c', 'ü' => 'u', 'ö' => 'o' ) ); } }
if ( ! class_exists( 'Songpress_Editor', false ) ) { class Songpress_Editor { public static function date_js() { return ''; } public static function list_url() { return 'https://site.test/app/'; } public static function edit_url( $id ) { return 'https://site.test/edit/' . (int) $id; } public static function art_url( $id ) { return 'https://site.test/art/' . (int) $id; } } }
require __DIR__ . '/../includes/class-names.php';
require __DIR__ . '/../includes/class-not-people.php';
require __DIR__ . '/../includes/class-backup.php';
require __DIR__ . '/../includes/class-backup-copies.php';
require __DIR__ . '/../includes/class-health.php';
if ( ! defined( 'SONGPRESS_TESTING' ) ) { define( 'SONGPRESS_TESTING', 1 ); }
require __DIR__ . '/../includes/class-artists.php';
require __DIR__ . '/../includes/class-profiles.php';
require __DIR__ . '/../includes/class-media.php';
require __DIR__ . '/../includes/class-tags.php';
require __DIR__ . '/../includes/class-chordpro.php';
require __DIR__ . '/../includes/class-fields.php';
require __DIR__ . '/../includes/class-songs.php';
require __DIR__ . '/../includes/class-people.php';
require __DIR__ . '/../includes/class-money.php';
require __DIR__ . '/../includes/class-earnings.php';
require __DIR__ . '/../includes/class-access.php';
require __DIR__ . '/../includes/class-push.php';
require __DIR__ . '/../includes/class-legacy.php';
require __DIR__ . '/../includes/class-export.php';
require __DIR__ . '/../includes/class-summary.php';
require __DIR__ . '/../includes/class-pitch.php';
require __DIR__ . '/../includes/class-journal.php';
require __DIR__ . '/../includes/class-art.php';
require __DIR__ . '/../includes/class-agreements.php';
require __DIR__ . '/../includes/class-split-check.php';
require __DIR__ . '/../includes/class-registrations.php';
require __DIR__ . '/../includes/class-not-paid.php';
require __DIR__ . '/../includes/class-share-gaps.php';
require __DIR__ . '/../includes/class-early-mlc.php';
require __DIR__ . '/../includes/class-licenses.php';
require __DIR__ . '/../includes/class-soundexchange.php';
require __DIR__ . '/../includes/class-soundex-catalog.php';
require __DIR__ . '/../includes/class-ccli-statement.php';
require __DIR__ . '/../includes/class-ccli-unpaid.php';
require __DIR__ . '/../includes/class-unread.php';
require __DIR__ . '/../includes/class-uploads.php';
require __DIR__ . '/../includes/class-xlsx.php';
require __DIR__ . '/../includes/class-reg-files.php';
require __DIR__ . '/../includes/class-release-check.php';
require __DIR__ . '/../includes/class-release-kit.php';
require __DIR__ . '/../includes/class-guide-apply.php';
require __DIR__ . '/../includes/class-guide.php';
require __DIR__ . '/../includes/class-unique-off.php';
require __DIR__ . '/../includes/class-put-back.php';
require __DIR__ . '/../includes/class-take-original.php';
require __DIR__ . '/../includes/class-other-titles.php';
require __DIR__ . '/../includes/class-root-codes.php';
require __DIR__ . '/../includes/class-no-suno.php';
require __DIR__ . '/../includes/class-isrc.php';
require __DIR__ . '/../includes/class-reconcile.php';
require __DIR__ . '/../includes/class-statements.php';
require __DIR__ . '/../includes/class-money-follows.php';
require __DIR__ . '/../includes/class-corrections.php';
require __DIR__ . '/../includes/class-merge.php';
require __DIR__ . '/../includes/class-number-fixes.php';
require __DIR__ . '/../includes/class-register.php';
require __DIR__ . '/../includes/class-persons.php';
require __DIR__ . '/../includes/class-sessions.php';
require __DIR__ . '/../includes/class-transcriber.php';
require __DIR__ . '/../includes/class-phoneedit.php';

$fail = 0; $n = 0;
function check( $name, $got, $want ) { global $fail, $n; $n++; if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; } }
function people( $id, $role ) { $o = array(); foreach ( Songpress_Songs::credits( $id ) as $c ) { if ( $c->role === $role ) { $o[] = $c->name . ':' . ( null === $c->share ? '-' : (float) $c->share ); } } return $o; }
function wp_ids( $id ) { $o = array(); foreach ( Songpress_Songs::identifiers( $id ) as $i ) { $o[] = $i->kind; } sort( $o ); return $o; }
function put( $table, $row ) { global $wpdb; $wpdb->insert( $wpdb->prefix . 'songpress_' . $table, $row ); }

// original work 0001 with 3 writers, a performer, and codes
$v0 = Songpress_Songs::create( array( 'title' => 'Harbor Lights', 'status' => 'writing', 'lyrics' => 'la' ), 1 );
check( 'original serial', Songpress_Songs::get( $v0 )->serial, '0001' );
Songpress_Songs::replace_credits( $v0, array(
	array( 'role' => 'writer', 'name' => 'A', 'share' => '50' ), array( 'role' => 'writer', 'name' => 'B', 'share' => '30' ), array( 'role' => 'writer', 'name' => 'C', 'share' => '20' ),
	array( 'role' => 'performer', 'name' => 'Singer One' ), array( 'role' => 'producer', 'name' => 'Producer One', 'share' => '10' ),
) );
put( 'identifiers', array( 'song_id' => $v0, 'kind' => 'iswc', 'value' => 'T-123' ) );
put( 'identifiers', array( 'song_id' => $v0, 'kind' => 'isrc', 'value' => 'USX1' ) );
put( 'links', array( 'song_id' => $v0, 'kind' => 'spotify', 'url' => 'https://x' ) );

// version 01
$v1 = Songpress_Songs::create_version( $v0, 1 );
check( 'v1 serial', Songpress_Songs::get( $v1 )->serial, '0001-01' );
check( 'v1 writers copied', people( $v1, 'writer' ), array( 'A:50', 'B:30', 'C:20' ) );
check( 'v1 starts with a copy of the original\'s performers', people( $v1, 'performer' ), array( 'Singer One:-' ) );
check( 'v1 producers start empty', people( $v1, 'producer' ), array() );
$ids1 = array_map( function ( $r ) { return $r->kind; }, $GLOBALS['wpdb']->get_results( "SELECT kind FROM wp_songpress_identifiers WHERE song_id = $v1" ) );
check( 'v1 keeps iswc, not isrc', $ids1, array( 'iswc' ) );
check( 'v1 no streaming links', count( $GLOBALS['wpdb']->get_results( "SELECT 1 FROM wp_songpress_links WHERE song_id = $v1" ) ), 0 );
check( 'v1 status writing', Songpress_Songs::get( $v1 )->status, 'writing' );

Songpress_Songs::set_unique( $v1, true ); // ticked, so its writers are its own
// change v1: new splits, 11 more writers (14 total), a performer and two producers
$w = array( array( 'role' => 'writer', 'name' => 'A', 'share' => '40' ), array( 'role' => 'writer', 'name' => 'B', 'share' => '30' ), array( 'role' => 'writer', 'name' => 'C', 'share' => '10' ) );
for ( $i = 4; $i <= 14; $i++ ) { $w[] = array( 'role' => 'writer', 'name' => "W$i", 'share' => '1.8182' ); }
Songpress_Songs::replace_credits( $v1, array_merge( $w, array(
	array( 'role' => 'performer', 'name' => 'Singer Two' ), array( 'role' => 'producer', 'name' => 'P2', 'share' => '5' ), array( 'role' => 'producer', 'name' => 'P3', 'share' => '5' ),
) ) );
check( 'v1 now 14 writers', count( people( $v1, 'writer' ) ), 14 );
check( 'v1 performer', people( $v1, 'performer' ), array( 'Singer Two:-' ) );
check( 'ORIGINAL unchanged writers', people( $v0, 'writer' ), array( 'A:50', 'B:30', 'C:20' ) );
check( 'ORIGINAL unchanged performer', people( $v0, 'performer' ), array( 'Singer One:-' ) );
check( 'ORIGINAL unchanged producer', people( $v0, 'producer' ), array( 'Producer One:10' ) );

// version 02 made from v1 is not Unique, so it starts with the original's writers; ticked and changed, it leaves v1 and the original alone
$v2 = Songpress_Songs::create_version( $v1, 1 );
check( 'v2 serial', Songpress_Songs::get( $v2 )->serial, '0001-02' );
check( 'v2 is not unique and has the original\'s writers', array( (int) Songpress_Songs::get( $v2 )->own_writers, people( $v2, 'writer' ) ), array( 0, array( 'A:50', 'B:30', 'C:20' ) ) );
Songpress_Songs::set_unique( $v2, true );
Songpress_Songs::replace_credits( $v2, array( array( 'role' => 'writer', 'name' => 'A', 'share' => '100' ), array( 'role' => 'performer', 'name' => 'Live Band' ) ) );
check( 'v2 changed', people( $v2, 'writer' ), array( 'A:100' ) );
check( 'v1 untouched by v2', count( people( $v1, 'writer' ) ), 14 );
check( 'v1 split untouched', people( $v1, 'writer' )[0], 'A:40' );
check( 'original untouched by v2', people( $v0, 'writer' )[0], 'A:50' );

// a different song gets the next family number
$s2 = Songpress_Songs::create( array( 'title' => 'Second Song' ), 1 );
check( 'second family serial', Songpress_Songs::get( $s2 )->serial, '0002' );
check( 'unique serials', count( $GLOBALS['wpdb']->get_results( 'SELECT DISTINCT serial FROM wp_songpress_songs' ) ), 4 );

// release fields are not carried to a new version
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'album' => 'Album X', 'release_date' => '2026-02-02', 'artist' => 'The Band' ), array( 'id' => $v1 ) );
$v3 = Songpress_Songs::create_version( $v1, 1 );
check( 'v3 no album', Songpress_Songs::get( $v3 )->album, '' );
check( 'v3 no release date', Songpress_Songs::get( $v3 )->release_date, '' );
$g3 = Songpress_Songs::get( $v3 );
$o3 = Songpress_Songs::get( $v1 );
check( 'a new version starts with its own band, art and audio empty (genre, key and tempo follow the work)', array( $g3->artist, $g3->musical_key, $g3->tempo, (string) $g3->genre, (string) $g3->audio_url, (int) $g3->art_id ), array( '', $o3->musical_key, $o3->tempo, '', '', 0 ) );
check( 'a new version keeps the shared title', $g3->title, Songpress_Songs::get( $v1 )->title );
check( 'original cannot be released', isset( Songpress_Songs::statuses_for( 0 )['released'] ), false );
check( 'version can be released', isset( Songpress_Songs::statuses_for( 1 )['released'] ), true );

// edit conflict: every update bumps the revision, so a stale form can be detected
$rev0 = (int) Songpress_Songs::get( $v3 )->revision;
Songpress_Songs::update( $v3, array( 'album' => 'Edited once' ) );
$rev1 = (int) Songpress_Songs::get( $v3 )->revision;
Songpress_Songs::update( $v3, array( 'album' => 'Edited twice' ) );
check( 'revision bumps on update', $rev1, $rev0 + 1 );
check( 'revision bumps again', (int) Songpress_Songs::get( $v3 )->revision, $rev0 + 2 );
check( 'stale form is detected', $rev0 !== (int) Songpress_Songs::get( $v3 )->revision, true );

// codes and links editor
$dr = Songpress_Songs::replace_identifiers( $v0, array( array( 'kind' => 'ISWC', 'value' => 'T-123' ), array( 'kind' => 'isrc', 'value' => 'US123' ), array( 'kind' => '', 'value' => 'x' ) ), 0 );
check( 'original drops isrc', $dr, 1 );
check( 'original keeps iswc', array_map( fn( $r ) => $r->kind . ':' . $r->value, Songpress_Songs::identifiers( $v0 ) ), array( 'iswc:T-123' ) );
check( 'version keeps isrc', Songpress_Songs::replace_identifiers( $v1, array( array( 'kind' => 'isrc', 'value' => 'US123' ) ), 1 ), 0 );
Songpress_Songs::replace_links( $v1, array( array( 'kind' => 'spotify', 'url' => 'https://x.test/a' ), array( 'kind' => '', 'url' => '' ), array( 'kind' => '', 'url' => 'https://x.test/b' ) ) );
check( 'links saved', array_map( fn( $r ) => $r->kind . ' ' . $r->url, Songpress_Songs::links( $v1 ) ), array( 'spotify https://x.test/a', 'other https://x.test/b' ) );
check( 'original links untouched', count( Songpress_Songs::links( $v0 ) ), 1 );

// archive and history
$q = function ( $a ) { return array_map( fn( $r ) => $r->id, Songpress_Songs::query( $a )['rows'] ); };
$before = count( $q( array() ) );
check( 'works are never archived: archive does nothing', array( Songpress_Songs::archive( $v3 ), in_array( $v3, $q( array() ) ) ), array( false, true ) );
$wpdb->query( "UPDATE wp_songpress_songs SET archived_at = '2026-01-01 00:00:00' WHERE id = " . (int) $v1 );
check( 'one-time clean-up makes archived works active again', array( Songpress_Songs::unarchive_all(), in_array( $v1, $q( array() ) ), Songpress_Songs::count_archived() ), array( 1, true, 0 ) );
$nv = Songpress_Songs::create_version( $v0, 1 );
check( 'new version gets next number', Songpress_Songs::get( $nv )->serial, '0001-04' );
$h = array_map( fn( $r ) => $r->action, Songpress_History::for_song( $v3 ) );
check( 'history has created or version', in_array( 'version', $h ), true );
check( 'history has edits', in_array( 'edited', $h ), true );
$e = array_values( array_filter( Songpress_History::for_song( $v3 ), fn( $r ) => 'edited' === $r->action ) )[0];
check( 'edit describes the change', Songpress_History::describe( $e ), 'Album: Edited once → Edited twice' );
Songpress_Songs::set_unique( $v3, true );
Songpress_Songs::update( $v3, array( 'lyrics' => 'secret words' ) );
$e = Songpress_History::for_song( $v3, 1 )[0];
check( 'long text not copied into history', false !== strpos( $e->detail, 'secret' ), false );
check( 'history records the user', (int) $e->user_id, 7 );

// export
Songpress_Songs::update( $v1, array( 'notes' => '=HYPERLINK("x")', 'title' => 'Plain' ) );
$row = Songpress_Songs::export_row( Songpress_Songs::get( $v1 ) );
$hdr = Songpress_Songs::export_header();
check( 'export columns match', count( $row ), count( $hdr ) );
check( 'export serial', $row[0], '0001-01' );
check( 'export writers with splits', false !== strpos( $row[ array_search( 'writers', $hdr ) ], 'A 40%' ), true );
check( 'export neutralizes formulas', $row[ array_search( 'notes', $hdr ) ], "'=HYPERLINK(\"x\")" );
check( 'export has links', false !== strpos( $row[ array_search( 'links', $hdr ) ], 'https://x.test/a' ), true );

// sharing
$wpdb->query( "UPDATE wp_songpress_songs SET share_token = NULL WHERE id = $v1" );
check( 'tokens are filled for songs without one', Songpress_Songs::ensure_tokens() >= 1, true );
$tok = $wpdb->get_var( "SELECT share_token FROM wp_songpress_songs WHERE id = $v1" );
check( 'token finds song', (int) Songpress_Songs::by_token( $tok )->id, $v1 );
check( 'bad token finds nothing', Songpress_Songs::by_token( 'short' ), null );
$wpdb->query( "UPDATE wp_songpress_songs SET share_token = NULL WHERE id = $v1" );
check( 'token_for makes a token when a song has none, and keeps it', array( strlen( Songpress_Songs::token_for( $v1 ) ), Songpress_Songs::token_for( $v1 ) === Songpress_Songs::token_for( $v1 ) ), array( 24, true ) );
check( 'every song has a token', (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_songs WHERE share_token IS NULL OR share_token = ''" ), 0 );
$nv0 = Songpress_Songs::create_version( $v1, 1 );
check( 'a new song or version is shareable at once', strlen( (string) $wpdb->get_var( "SELECT share_token FROM wp_songpress_songs WHERE id = " . (int) $nv0 ) ), 24 );

// media library
check( 'url to library id', Songpress_Media::id_from_url( 'https://site.test/uploads/art-42.jpg' ), 42 );
check( 'resized url finds original', Songpress_Media::id_from_url( 'https://site.test/uploads/art-42-300x300.jpg' ), 42 );
check( 'outside url is not in library', Songpress_Media::id_from_url( 'https://elsewhere.test/a.mp3' ), 0 );
$san = Songpress_Songs::sanitize( array( 'art_id' => '42', 'audio_id' => '0' ) );
check( 'sanitize keeps ids', array( $san['art_id'], $san['audio_id'] ), array( 42, null ) );
$ms = (object) array( 'art_id' => 7, 'art_url' => 'https://old.test/x.jpg', 'audio_id' => null, 'audio_url' => 'https://old.test/x.mp3' );
check( 'library art wins', Songpress_Media::art_url( $ms, 'large' ), 'https://site.test/uploads/art-7-large.jpg' );
check( 'outside audio is the fallback', Songpress_Media::audio_url( $ms ), 'https://old.test/x.mp3' );


// artists
$a2 = Songpress_Artists::save( 0, 'Second Band', array( 'writer_name' => 'Sam Writer', 'accent' => '#112233' ) );
check( 'artist saved', (bool) $a2, true );
$sid = Songpress_Songs::create( array( 'title' => 'Band Two Song', 'artist_id' => $a2 ), 1 );
check( 'song keeps its artist', (int) Songpress_Songs::get( $sid )->artist_id, (int) $a2 );
$q = Songpress_Songs::query( array( 'artist_id' => $a2 ) );
check( 'artist filter', count( $q['rows'] ?? $q ), 1 );
check( 'artist with songs cannot be deleted', Songpress_Artists::delete( $a2 ), false );

Songpress_Profiles::reset_cache();
check( 'chip falls back to initials', false !== strpos( Songpress_Profiles::chip( 'Zed Nobody' ), '>ZN<' ), true );
// a band and a person with the same name stay separate
$p1 = Songpress_Profiles::upsert( 'person', 'Echo', array( 'bio' => 'the person', 'photo_url' => 'https://site.test/uploads/art-71.jpg' ) );
$p2 = Songpress_Profiles::upsert( 'band', 'Echo', array( 'bio' => 'the band', 'photo_url' => 'https://site.test/uploads/art-72.jpg' ) );
check( 'same name makes two profiles', $p1 !== $p2, true );
check( 'person lookup gets the person', Songpress_Profiles::find( 'Echo', 'person' )->bio, 'the person' );
check( 'band lookup gets the band', Songpress_Profiles::find( 'echo', 'band' )->bio, 'the band' );
check( 'publisher lookup does not fall back to either', Songpress_Profiles::find( 'Echo', 'publisher' ), null );
check( 'a person-only name is not found as a band', Songpress_Profiles::find( 'Ann Smith', 'band' ), null );
check( 'band chip uses the band photo', false !== strpos( Songpress_Profiles::chip( 'Echo', 28, 'band' ), 'art-72' ), true );
check( 'person chip uses the person photo', false !== strpos( Songpress_Profiles::chip( 'Echo', 28, 'person' ), 'art-71' ), true );
check( 'roles map to kinds', array( Songpress_Profiles::kind_for_role( 'writer' ), Songpress_Profiles::kind_for_role( 'performer' ), Songpress_Profiles::kind_for_role( 'publisher' ), Songpress_Profiles::kind_for_role( 'artist' ) ), array( 'person', 'person', 'publisher', 'band' ) );
$sa = Songpress_Songs::query( array( 'order' => 'title', 'dir' => 'asc', 'per_page' => 50 ) );
$sd = Songpress_Songs::query( array( 'order' => 'title', 'dir' => 'desc', 'per_page' => 50 ) );
$ta = array_map( function ( $r ) { return $r->title; }, $sa['rows'] );
$td = array_map( function ( $r ) { return $r->title; }, $sd['rows'] );
check( 'sort by title ascending', $ta, array_values( $ta ) === $ta && $ta === (function ( $x ) { sort( $x ); return $x; })( $ta ) ? $ta : 'not sorted' );
check( 'sort descending is the reverse', array_reverse( $ta ), $td );
$sw = Songpress_Songs::query( array( 'order' => 'writer', 'per_page' => 50 ) );
check( 'sort by writer runs', is_array( $sw['rows'] ), true );
$sx = Songpress_Songs::query( array( 'order' => 'bad; DROP', 'per_page' => 50 ) );
check( 'unknown sort column is ignored', $sx['total'], $sa['total'] );

check( 'label role maps to its own kind', Songpress_Profiles::kind_for_role( 'label' ), 'label' );
Songpress_Profiles::upsert( 'label', 'Redbeard Records', array() );
Songpress_Profiles::upsert( 'person', 'Redbeard Records', array() );
$kinds = array_map( function ( $r ) { return $r->kind; }, $GLOBALS['wpdb']->get_results( "SELECT kind FROM wp_songpress_profiles WHERE name = 'Redbeard Records' ORDER BY kind" ) );
check( 'a label and a person with one name stay separate', $kinds, array( 'label', 'person' ) );
Songpress_Songs::replace_credits( $s2, array( array( 'role' => 'writer', 'name' => 'W' ), array( 'role' => 'label', 'name' => 'Redbeard Records' ) ) );
check( 'label credit is saved with the song', people( $s2, 'label' ), array( 'Redbeard Records:-' ) );
$ag = Songpress_Agreements::create( $v0, 'split' );
$sg = Songpress_Agreements::signers( $ag );
check( 'agreement signers are the writers', array_map( function ( $x ) { return $x->name . ':' . $x->share; }, $sg ), array( 'A:50', 'B:30', 'C:20' ) );
check( 'agreement text lists writers and splits', array( strpos( Songpress_Agreements::get( $ag )->body, '- A — writer share 50%' ) !== false, strpos( Songpress_Agreements::get( $ag )->body, 'ISWC: T-123' ) !== false ), array( true, true ) );
$agp = Songpress_Agreements::create( $v0, 'publishing' );
check( 'publishing agreement text has the grant', strpos( Songpress_Agreements::get( $agp )->body, 'Grant. Each writer grants' ) !== false, true );
check( 'signing needs a name and the box', array( Songpress_Agreements::sign( $sg[0]->token, '', true, '1.1.1.1' ) !== '', Songpress_Agreements::sign( $sg[0]->token, 'Aaa', false, '1.1.1.1' ) !== '' ), array( true, true ) );
check( 'signing works', Songpress_Agreements::sign( $sg[0]->token, 'A Writer', true, '1.1.1.1' ), '' );
check( 'a signature is never changed', array( Songpress_Agreements::sign( $sg[0]->token, 'Someone Else', true, '2.2.2.2' ) !== '', Songpress_Agreements::signers( $ag )[0]->signed_as ), array( true, 'A Writer' ) );
check( 'unknown token is refused', Songpress_Agreements::sign( 'nope', 'X', true, '' ) !== '', true );
check( 'list counts signers', array_map( function ( $r ) { return $r->signed . '/' . $r->total; }, array_slice( Songpress_Agreements::all(), 0, 2 ) ), array( '0/' . count( Songpress_Agreements::signers( $agp ) ), '1/3' ) );
check( 'registration state rules', array( Songpress_Registrations::state( true, true ), Songpress_Registrations::state( false, true ), Songpress_Registrations::state( false, false ) ), array( 'green', 'gold', 'red' ) );
check( 'days since', array( Songpress_Registrations::days_since( '2026-01-01', strtotime( '2026-01-31 12:00:00 UTC' ) ), Songpress_Registrations::days_since( '', 0 ) ), array( 30, null ) );
$rw = null;
foreach ( Songpress_Registrations::works() as $w ) { if ( $w->family_id === 1 ) { $rw = $w; } }
check( 'work gathers codes from any version of its family', isset( $rw->codes['isrc'] ) || isset( $rw->codes['iswc'] ), true );
check( 'LNK is per version: only the version with links lights up', array( Songpress_Registrations::has_own_links( $v1 ), Songpress_Registrations::has_own_links( $v3 ), count( Songpress_Songs::links( $v3 ) ) ), array( true, false, 0 ) );
$now = time();
check( 'ISWC is green because the work has the code', Songpress_Registrations::status( $rw, 'iswc', $now )['state'], 'green' );
check( 'BMI is red', Songpress_Registrations::status( $rw, 'bmi', $now )['state'], 'red' );
Songpress_Registrations::mark( $rw->family_id, 'bmi', true, '2026-01-01', 'REF-9', 'sent form' );
Songpress_Registrations::set_progress( $rw->family_id, 'bmi', false );
check( 'editor tick turns a registry off, keeping its note', array( isset( Songpress_Registrations::progress_of( $rw->family_id )['bmi'] ), (string) $wpdb->get_var( "SELECT note FROM wp_songpress_registrations WHERE family_id = " . (int) $rw->family_id . " AND society = 'bmi'" ) ), array( false, 'sent form' ) );
Songpress_Registrations::set_progress( $rw->family_id, 'bmi', true );
check( 'editor tick turns it back on', isset( Songpress_Registrations::progress_of( $rw->family_id )['bmi'] ), true );
Songpress_Registrations::mark( $rw->family_id, 'bmi', true, '2026-01-01', 'REF-9', 'sent form' );
$rw2 = null;
foreach ( Songpress_Registrations::works() as $w ) { if ( $w->family_id === 1 ) { $rw2 = $w; } }
$b = Songpress_Registrations::status( $rw2, 'bmi', $now );
check( 'marking in progress keeps date, reference and note', array( $b['state'], $b['started'], $b['ref'], $b['note'] ), array( 'gold', '2026-01-01', 'REF-9', 'sent form' ) );
Songpress_Registrations::mark( $rw->family_id, 'bmi', false, '', 'REF-9', '' );
$rw3 = null;
foreach ( Songpress_Registrations::works() as $w ) { if ( $w->family_id === 1 ) { $rw3 = $w; } }
check( 'clearing goes back to red, reference kept', array( Songpress_Registrations::status( $rw3, 'bmi', $now )['state'], Songpress_Registrations::status( $rw3, 'bmi', $now )['ref'] ), array( 'red', 'REF-9' ) );
check( 'quarter parsing', array( Songpress_Money::quarter( '2026 Q2' ), Songpress_Money::quarter( '2026-q3' ), Songpress_Money::quarter( 'x' ) ), array( '2026-Q2', '2026-Q3', '' ) );

// DistroKid stats page import
$GLOBALS['wpdb']->insert( 'wp_songpress_streams', array( 'day' => '2026-01-01', 'service' => 'Spotify', 'streams' => 100 ) );
$sh = '<html><body><script type="application/json" id="combinedStatsData">{"dsps":[{"key":"spotify","label":"Spotify"},{"key":"apple","label":"Apple Music"}],"series":{"daily":[{"category":"2026-02-01","spotify":10,"apple":4},{"category":"2026-02-02","spotify":7,"apple":0},{"category":"bad","spotify":1}]}}</script></body></html>';
$pr = Songpress_Money::parse_stats_html( $sh );
check( 'stats page parses to day/service rows', $pr, array( array( '2026-02-01', 'Spotify', 10 ), array( '2026-02-01', 'Apple Music', 4 ), array( '2026-02-02', 'Spotify', 7 ), array( '2026-02-02', 'Apple Music', 0 ) ) );
$sh2 = '<html><body><script type="application/json" id="combinedStatsData">{"dsps":[{"key":"spotify","label":"Spotify"}],"series":{"daily":[{"category":"2026-08-20","spotify":5,"tiktok":19,"youtube":12}]}}</script></body></html>';
check( 'stats page: TikTok and other services missing from dsps still get proper names', Songpress_Money::parse_stats_html( $sh2 ), array( array( '2026-08-20', 'Spotify', 5 ), array( '2026-08-20', 'TikTok', 19 ), array( '2026-08-20', 'YouTube', 12 ) ) );
$tw = function ( $id, $party, $y, $q, $amt ) { return (object) array( 'id' => $id, 'party' => $party, 'party_key' => Songpress_People::key_for( $party ), 'pay_year' => $y, 'pay_quarter' => $q, 'kind' => 'writer', 'amount' => $amt ); };
$twrows = array( $tw( 1, 'Mack Butts', 2025, 3, 16.82 ), $tw( 2, 'Mack Butts', 2025, 4, 6.78 ), $tw( 3, 'Mack Butts', 2026, 1, 0 ), $tw( 4, 'Mack Buts', 2025, 3, 16.82 ), $tw( 5, 'Mack Buts', 2025, 4, 6.78 ) );
$tp = Songpress_Money::twin_plan( $twrows, array( 'mackbutts' => true ) );
check( 'twin payments: Mack Buts is a duplicate of Mack Butts', array( count( $tp ), $tp[0]['remove_name'], $tp[0]['keep_name'], $tp[0]['ids'], $tp[0]['total'] ), array( 1, 'Mack Buts', 'Mack Butts', array( 4, 5 ), 23.6 ) );
check( 'twin payments: a name used in the catalog is never removed', Songpress_Money::twin_plan( $twrows, array( 'mackbutts' => true, 'mackbuts' => true ) ), array() );
$twrows[] = $tw( 6, 'Mack Buts', 2025, 1, 9.99 );
check( 'twin payments: one payment that is not repeated keeps the name', Songpress_Money::twin_plan( $twrows, array( 'mackbutts' => true ) ), array() );
$bq = function ( $k, $q, $t ) { return (object) array( 'person_key' => $k, 'quarter' => $q, 'total' => $t ); };
check( 'everything through 2025-Q4 is settled, later quarters are not', Songpress_Money::settled_of( array( $bq( 'a', '2025-Q3', 10 ), $bq( 'a', '2025-Q3', 2 ), $bq( 'a', '2025-Q4', 5.5 ), $bq( 'a', '2026-Q1', 99 ), $bq( 'b', '2024-Q1', 1 ) ), '2025-Q4' ), array( 'a' => array( '2025-Q3' => 12.0, '2025-Q4' => 5.5 ), 'b' => array( '2024-Q1' => 1.0 ) ) );
check( 'settled earnings count as paid beside later payments', Songpress_Money::with_settled_of( array( 'a' => 40.0 ), array( 'a' => array( '2025-Q4' => 5.5 ), 'c' => array( '2025-Q1' => 2.0 ) ) ), array( 'a' => 45.5, 'c' => 2.0 ) );
check( 'money totals: header and people blocks add up the same way', Songpress_Money::totals_of( array( 'a' => 10.0, 'b' => 5.555 ), array( 'a' => 4.0, 'c' => 1.0 ) ), array( 'earned' => 15.56, 'paid' => 5.0, 'owed' => 10.56 ) );
check( 'money totals: nothing earned or paid is all zero', Songpress_Money::totals_of( array(), array() ), array( 'earned' => 0.0, 'paid' => 0.0, 'owed' => 0.0 ) );
check( 'share check: shares above statement income are flagged by stream', Songpress_Money::share_gaps_of( array( 'distrokid' => 100.0, 'mlc' => 10.0 ), array( 'distrokid' => 100.4, 'mlc' => 25.0, 'ascap' => 3.0 ) ), array( 'mlc' => array( 10.0, 25.0 ), 'ascap' => array( 0.0, 3.0 ) ) );
check( 'share check: shares within the income are fine', Songpress_Money::share_gaps_of( array( 'distrokid' => 100.0 ), array( 'distrokid' => 80.0 ) ), array() );
$bp = function ( $id, $k, $amt, $on, $note, $q = 4 ) { return (object) array( 'id' => $id, 'party_key' => $k, 'pay_year' => 2025, 'pay_quarter' => $q, 'kind' => 'writer', 'amount' => $amt, 'paid_on' => $on, 'notes' => $note ); };
$br = Songpress_Money::band_payout_rows( array( $bp( 1, 'darrendowler', 138.23, '2026-10-01', '', 1 ), $bp( 2, 'darrendowler', 148.57, '', "Redbeard sheet\nBand payment: Darren Dowler (Bands)" ), $bp( 3, 'darrendowler', 2.25, '2026-09-05', '', 3 ), $bp( 4, 'someoneelse', 50, '2026-10-01', '', 1 ) ), array( 'darrendowler|2025-Q4' => 1.29, 'darrendowler|2025-Q1' => 0.0 ) );
check( 'band payouts: the writer part is kept, the band part goes', array_map( function ( $r ) { return array( $r->id, $r->keep ); }, $br ), array( array( 1, 0.0 ), array( 2, 1.29 ) ) );
check( 'page with no stats gives a message', is_string( Songpress_Money::parse_stats_html( '<html></html>' ) ), true );
$ri = Songpress_Money::import_stats_html( $sh );
check( 'stats import counts', array( $ri['days'], $ri['rows'] ), array( 2, 4 ) );
$sh2 = str_replace( '"spotify":10', '"spotify":99', $sh );
Songpress_Money::import_stats_html( $sh2 );
check( 'stats import updates a day, no duplicates', array( (int) $GLOBALS['wpdb']->get_var( "SELECT streams FROM wp_songpress_streams WHERE day='2026-02-01' AND service='Spotify'" ), (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_streams WHERE day='2026-02-01'" ) ), array( 99, 2 ) );
check( 'earlier days kept by a later import', (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_streams WHERE day='2026-01-01'" ) > 0, true );
// Stats page: streams over the last 365, 90, 30 and 7 days
if ( ! function_exists( 'date_i18n' ) ) { function date_i18n( $f, $t ) { return gmdate( $f, $t ); } }
$days_of = function ( $last, $n, $each ) { $o = array(); for ( $i = 0; $i < $n; $i++ ) { $o[ gmdate( 'Y-m-d', strtotime( "$last UTC -$i days" ) ) ] = is_callable( $each ) ? $each( $i ) : $each; } return $o; };
$pd = Songpress_Money::periods_of( $days_of( '2026-12-23', 365, function ( $i ) { return $i < 7 ? 10 : ( $i < 14 ? 20 : ( $i < 90 ? 6 : 4 ) ); } ) );
check( 'stream periods end on the latest day imported', $pd['through'], '2026-12-23' );
check( 'stream periods: totals', array_map( function ( $v ) { return $v['total']; }, $pd['periods'] ), array( 365 => 70 + 140 + 456 + 1100, 90 => 666, 30 => 306, 7 => 70 ) );
check( 'stream periods: change against the days just before; a year alone shows none', array_map( function ( $v ) { return $v['change']; }, $pd['periods'] ), array( 365 => null, 90 => 85, 30 => 70, 7 => -50 ) );
$gap = $days_of( '2026-12-23', 60, 5 );
unset( $gap['2026-12-13'] );
$pg = Songpress_Money::periods_of( $gap )['periods'];
check( 'stream periods: a missing day is counted as missing and hides the change', array( $pg[7]['change'], $pg[30]['have'], $pg[30]['total'], $pg[30]['change'], $pg[90]['have'] ), array( null, 29, 145, null, 59 ) );
check( 'stream periods: no change from a period with no streams, and nothing without days', array( Songpress_Money::periods_of( $days_of( '2026-12-23', 14, function ( $i ) { return $i < 7 ? 3 : 0; } ) )['periods'][7]['change'], Songpress_Money::periods_of( array() ) ), array( null, null ) );
$keep = $GLOBALS['wpdb']->pdo->query( 'SELECT day, service, streams FROM wp_songpress_streams' )->fetchAll( PDO::FETCH_NUM );
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_songpress_streams' );
check( 'stream periods: nothing on the page before the first import', Songpress_Money::periods_html(), '' );
foreach ( $days_of( '2026-12-23', 365, 1 ) as $d => $n ) {
	$GLOBALS['wpdb']->insert( 'wp_songpress_streams', array( 'day' => $d, 'service' => 'Spotify', 'streams' => $d > '2026-12-16' ? 300 : 200 ) );
	$GLOBALS['wpdb']->insert( 'wp_songpress_streams', array( 'day' => $d, 'service' => 'TikTok', 'streams' => 0 ) );
}
$ph = Songpress_Money::periods_html();
check( 'stream periods: four totals in DistroKid order, across services', preg_match_all( '#<li>(Last \d+ days)<strong>([\d,]+)</strong>#', $ph, $pm ) ? array_combine( $pm[1], $pm[2] ) : array(), array( 'Last 365 days' => '73,700', 'Last 90 days' => '18,700', 'Last 30 days' => '6,700', 'Last 7 days' => '2,100' ) );
check( 'stream periods: up 50%, the day counted from, and only services with streams', array( strpos( $ph, '50% vs prior period' ) > 0, strpos( $ph, 'Dec 23, 2026' ) > 0, strpos( $ph, 'Services: Spotify.' ) > 0 ), array( true, true, true ) );
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_songpress_streams' );
foreach ( $keep as $k ) {
	$GLOBALS['wpdb']->insert( 'wp_songpress_streams', array( 'day' => $k[0], 'service' => $k[1], 'streams' => $k[2] ) );
}
$smoney = file_get_contents( __DIR__ . '/../includes/class-money.php' );
check( 'stats page: the three old bar lists are gone', array( strpos( $smoney, 'Plays and sales by month' ), strpos( $smoney, 'Streams per day, latest' ), strpos( $smoney, 'Streams by service' ) ), array( false, false, false ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_stats', array( 'row_key' => 'seed1', 'month' => '2026-07', 'store' => 'Spotify', 'title' => 'Harbor Lights', 'isrc' => 'USX1', 'song_id' => $v0, 'units' => 100, 'earnings' => 0.4 ) );
$cp = Songpress_Money::chart_payload();
check( 'chart payload has statements and days', array( count( $cp['statements'] ) > 0, count( $cp['daily'] ) > 0 ), array( true, true ) );

if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
// Uploads: statement parsing and applying
$tb = Songpress_Uploads::table( "Work Title\tDistribution Date\tDistributed Amount\n\"Harbor Lights\"\t2026-05-14\t$12.50\nHarbor Lights\t2026-06-01\t$2.50\nNo Such Song\t2026-05-01\t$4.00\n" );
$ln = Songpress_Uploads::statement( 'mlc', $tb );
check( 'mlc statement lines read with quarter from date', array( count( $ln ), $ln[0]['quarter'], $ln[0]['amount'] ), array( 3, '2026-Q2', 12.5 ) );
check( 'chosen quarter overrides the file', Songpress_Uploads::statement( 'mlc', $tb, '2025-Q4' )[0]['quarter'], '2025-Q4' );
check( 'quarter_of formats', array( Songpress_Uploads::quarter_of( '23Q1' ), Songpress_Uploads::quarter_of( '2026-11-03' ), Songpress_Uploads::quarter_of( '3/4/2026' ), Songpress_Uploads::quarter_of( 'zzz' ) ), array( '2023-Q1', '2026-Q4', '2026-Q1', '' ) );
check( 'amount parsing', array( Songpress_Uploads::amount( '$1,234.50' ), Songpress_Uploads::amount( '(3.00)' ) ), array( 1234.5, -3.0 ) );
check( 'ccli pdf lines', Songpress_Uploads::pdf_lines( "Song Name Here      12345   \$8.25\nTotal    \$8.25\n" ), array( array( 'title' => 'Song Name Here', 'amount' => 8.25 ) ) );
$ap = Songpress_Uploads::apply( 'mlc', $ln );
check( 'apply saves matched songs and reports the rest', array( $ap['songs'], $ap['unmatched'], $ap['quarters'] ), array( 1, 1, array( '2026-Q2' ) ) );
check( 'matched lines for one song and quarter are summed', (float) $GLOBALS['wpdb']->get_var( "SELECT amount FROM wp_songpress_earnings WHERE quarter='2026-Q2' AND src='mlc'" ), 15.0 );
Songpress_Uploads::apply( 'mlc', $ln );
check( 'applying again replaces, never doubles', (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_earnings WHERE quarter='2026-Q2' AND src='mlc'" ), 1 );
$hl = (int) $GLOBALS['wpdb']->get_var( "SELECT id FROM wp_songpress_songs WHERE title = 'Harbor Lights' ORDER BY id LIMIT 1" );
Songpress_Songs::replace_credits( $hl, array( array( 'role' => 'writer', 'name' => 'Wri Ter', 'share' => '100' ), array( 'role' => 'performer', 'name' => 'Per One' ), array( 'role' => 'performer', 'name' => 'Per Two', 'share' => '10' ), array( 'role' => 'performer', 'name' => 'Per Zero', 'share' => '0' ) ) );
$pr = Songpress_Uploads::people_rows( $hl, '2026-Q2', 'distrokid', 100.0 );
check( 'DistroKid: performer without a share gets 25%, a stored share is used, 0 gets nothing', array_map( function ( $r ) { return $r[0] . ':' . $r[6]; }, $pr ), array( 'Per One:25', 'Per Two:10' ) );
$pr = Songpress_Uploads::people_rows( $hl, '2026-Q2', 'mlc', 100.0 );
check( 'writer split unchanged', array_map( function ( $r ) { return $r[0] . ':' . $r[6]; }, $pr ), array( 'Wri Ter:100' ) );
if ( ! function_exists( 'esc_js' ) ) { function esc_js( $s ) { return addslashes( $s ); } }
$GLOBALS['__um'] = array();
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $u, $k, $s = false ) { return $GLOBALS['__um'][ $k ] ?? ''; }
	function update_user_meta( $u, $k, $v ) { $GLOBALS['__um'][ $k ] = $v; }
	function delete_user_meta( $u, $k ) { unset( $GLOBALS['__um'][ $k ] ); }
}
if ( ! class_exists( 'Songpress_Caps', false ) ) { class Songpress_Caps { public static function can( $c ) { return empty( $GLOBALS["sp_contributor"] ); } public static function can_see_song( $id ) { return true; }
	public static function can_edit_song( $id ) { return ! in_array( (int) $id, $GLOBALS["sp_no_edit"] ?? array(), true ); } } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $a, $url = '', $u3 = null ) { if ( ! is_array( $a ) ) { $a = array( $a => $url ); $url = (string) $u3; } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $a ); } }
require_once __DIR__ . '/../includes/class-filters.php';
require_once __DIR__ . '/../includes/class-steps.php';
require_once __DIR__ . '/../admin/class-admin.php';
check( 'an old admin screen opens in the app', array( Songpress_Admin::app_address( 'songpress', array( 'page' => 'songpress' ), 'https://site.test/catalog/' ), Songpress_Admin::app_address( 'songpress-song', array( 'page' => 'songpress-song', 'song' => '12' ), 'https://site.test/catalog/' ), Songpress_Admin::app_address( 'songpress-settings', array( 'page' => 'songpress-settings', 'saved' => '1' ), 'https://site.test/catalog/' ), Songpress_Admin::app_address( 'songpress-members', array(), 'https://site.test/catalog/' ), Songpress_Admin::app_address( 'songpress', array(), '' ) ), array( 'https://site.test/catalog/', 'https://site.test/catalog/?sp_edit=12', 'https://site.test/catalog/?sp_page=settings&saved=1', 'https://site.test/catalog/?sp_page=people', '' ) );
$sn = new class { function invoke( $x, $id ) { return Songpress_Steps::nav( $id, 'https://site.test/works/' ); } };
$all = Songpress_Songs::query( array( 'ids_only' => 1 ) )['ids'];
check( 'ids-only query lists every work', count( $all ) > 1 && count( $all ) === Songpress_Songs::query( array( 'per_page' => 1000 ) )['total'], true );
$mid = $all[1];
$html = $sn->invoke( null, $mid );
check( 'editor step nav links to neighbours', array( strpos( $html, 'sp_song=' . $all[0] ) !== false, isset( $all[2] ) ? strpos( $html, 'sp_song=' . $all[2] ) !== false : true, strpos( $html, '2 of ' . count( $all ) ) !== false ), array( true, true, true ) );
check( 'first work has no previous', strpos( $sn->invoke( null, $all[0] ), 'off prev' ) !== false, true );
$_GET['sp_q'] = 'Harbor';
$hits = Songpress_Songs::query( array( 'search' => 'Harbor', 'ids_only' => 1 ) )['ids'];
$h2 = $sn->invoke( null, $hits[0] );
check( 'step nav follows the list search', array( strpos( $h2, '1 of ' . count( $hits ) ) !== false, strpos( $h2, 'sp_q=Harbor' ) !== false ), array( true, true ) );
check( 'a song outside the search has no nav', $sn->invoke( null, array_values( array_diff( $all, $hits ) )[0] ), '' );
unset( $_GET['sp_q'] );
// the Works search by a society number or a code, as it is written or without its dots, dashes and spaces
$nr = Songpress_Songs::create( array( 'title' => 'Numbered Song' ), 7 );
$nv = Songpress_Songs::create( array( 'title' => 'Numbered Recording' ), 7 );
foreach ( array( array( $nr, 'ascap', '924703773' ), array( $nr, 'iswc', 'T-324.837.909-7' ), array( $nr, 'bmi', '84959113' ), array( $nr, 'mlc', 'W63E6A' ), array( $nr, 'ccli', '7259445' ), array( $nr, 'copyright', 'PAu 4-123-456' ), array( $nr, 'ascap_date', '2026-12-14' ), array( $nv, 'isrc', 'QZ-K6P-23-18920' ), array( $nv, 'distrokid', '700088304488' ) ) as $row ) {
	$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $row[0], 'kind' => $row[1], 'value' => $row[2] ) );
}
$find = function ( $q ) { return Songpress_Songs::query( array( 'search' => $q, 'ids_only' => 1 ) )['ids']; };
foreach ( array( '924703773', ' 924 703 773 ', 'ASCAP 924703773', 'T-324.837.909-7', 'T3248379097', 't-324837909-7', '324.837.909-7', '84959113', 'w63e6a', '7259445', 'PAU4123456' ) as $q ) {
	check( 'works search finds the song by its number: ' . $q, $find( $q ), array( $nr ) );
}
foreach ( array( 'QZK6P2318920', 'QZ-K6P-23-18920', '700088304488' ) as $q ) {
	check( 'works search finds the recording by its code: ' . $q, $find( $q ), array( $nv ) );
}
check( 'a short number, a date and a word are not looked up in the codes', array( $find( '9247' ), $find( '2026-12-14' ), $find( 'PAu' ), Songpress_Songs::search_code( 'Numbered Song' ), Songpress_Songs::search_code( "100% o'clock" ) ), array( array(), array(), array(), '', '' ) );
check( 'words are searched as before', $find( 'Numbered' ), array( $nv, $nr ) );
$_GET = array( 'sp_sort' => 'title', 'sp_dir' => 'desc' );
check( 'works sort read from the address', Songpress_Steps::sort(), array( 'title', 'desc' ) );
$_GET = array();
check( 'works sort remembered when the address has none', Songpress_Steps::sort(), array( 'title', 'desc' ) );
$_GET = array( 'sp_sort' => '' );
check( 'works sort cleared by the third click', Songpress_Steps::sort(), array( '', 'asc' ) );
$_GET = array();
check( 'and stays cleared', Songpress_Steps::sort(), array( '', 'asc' ) );
// Keeping your place in the Works list: Previous / Next write the remembered sort into the address, and it is still the same list
$_GET = array( 'sp_sort' => 'title', 'sp_dir' => 'desc' );
Songpress_Steps::sort();
$_GET = array();
$lk_list = Songpress_Steps::list_key();
preg_match( '~class="spe-ib spe-step next" href="[^"?]*\?([^"]*)"~', Songpress_Steps::nav( $mid, 'https://site.test/works/' ), $lk_m );
check( 'step nav adds the remembered sort to the address', isset( $lk_m[1] ) && false !== strpos( html_entity_decode( $lk_m[1] ), 'sp_sort=title' ), true );
parse_str( html_entity_decode( $lk_m[1] ?? '' ), $_GET );
check( 'list key: back from a work reached by Next names the same list', Songpress_Steps::list_key(), $lk_list );
$_GET = array( 'sp_sort' => 'title', 'sp_dir' => 'desc', 'sp_song' => '5', 'sp_tab' => 'lyrics', 'sp_saved' => '1' );
check( 'list key: the open work, editor tab and messages do not change the list', Songpress_Steps::list_key(), $lk_list );
$_GET = array( 'sp_q' => 'Harbor' );
check( 'list key: a search is another list', Songpress_Steps::list_key() !== $lk_list, true );
$_GET = array( 'sp_pg' => '2' );
check( 'list key: another page is another list', Songpress_Steps::list_key() !== $lk_list, true );
$_GET = array( 'sp_sort' => 'serial' );
check( 'list key: another sort is another list', Songpress_Steps::list_key() !== $lk_list, true );
$_GET = array( 'sp_sort' => '' );
Songpress_Steps::sort();
$_GET = array();
check( 'download sql names real tables', strpos( Songpress_Uploads::sql( 'earnings' ), 'wp_songpress_earnings' ) !== false, true );
$bad = 0;
foreach ( array_keys( Songpress_Uploads::DOWNLOADS ) as $k ) {
	if ( in_array( $k, array( 'catalog', 'notes_md', 'notes_bear', 'notes_textbundle' ), true ) ) { continue; }
	if ( false === $GLOBALS['wpdb']->get_results( Songpress_Uploads::sql( $k ), ARRAY_A ) ) { ++$bad; }
}
check( 'every download query runs', $bad, 0 );

if ( ! function_exists( 'sanitize_user' ) ) { function sanitize_user( $s ) { return preg_replace( '/[^a-z0-9._@ -]/i', '', $s ); } }
// People: names, logins, report
check( 'split name', array( Songpress_Persons::split_name( 'Adam Page' ), Songpress_Persons::split_name( 'Mary Ann Lee' ) ), array( array( 'Adam', 'Page' ), array( 'Mary Ann', 'Lee' ) ) );
check( 'login is first.last', Songpress_Persons::login_for( 'Adam', 'Page' ), 'adam.page' );
$cw = $GLOBALS['wpdb']->get_var( "SELECT song_id FROM wp_songpress_earnings WHERE src='mlc' LIMIT 1" );
$GLOBALS['wpdb']->query( "INSERT INTO wp_songpress_person_earnings (person,person_key,work_title,song_id,quarter,src,amount) VALUES ('Zed Tester','zedtester','Harbor Lights',$cw,'2026-Q2','mlc',5),('Zed Tester','zedtester','Harbor Lights',$cw,'2026-Q2','distrokid',3),('Zed Tester','zedtester','Harbor Lights',$cw,'2026-Q1','ascap',2)" );
$rp = Songpress_Persons::report( 'zed tester' );
check( 'person report totals by source', array( $rp['total'], $rp['sources']['mlc'], $rp['sources']['distrokid'], $rp['sources']['ascap'], $rp['sources']['ccli'] ), array( 10.0, 5.0, 3.0, 2.0, 0.0 ) );
check( 'person report quarters newest first', array_keys( $rp['quarters'] ), array( '2026-Q2', '2026-Q1' ) );
check( 'earned total for a person', Songpress_Persons::total_for( 'Zed Tester' ), 10.0 );

$pl = Songpress_Persons::tidy_plan( array(
	1 => array( 'login' => 'abby.russ2', 'display' => 'Abby Russ', 'admin' => false ),
	2 => array( 'login' => 'bob.lee', 'display' => 'Bob Lee', 'admin' => false, 'classed' => true ),
	3 => array( 'login' => 'bob.lee2', 'display' => 'Bob Lee', 'admin' => false ),
	4 => array( 'login' => 'cy.wu', 'display' => 'Cy Wu', 'admin' => false, 'classed' => true ),
	7 => array( 'login' => 'di.fox', 'display' => 'D Fox old', 'admin' => false ),
	8 => array( 'login' => 'di.fox2', 'display' => 'Di Fox', 'admin' => false, 'classed' => true ),
	5 => array( 'login' => 'cy.wu2', 'display' => 'Cy Wu Jr', 'admin' => false, 'classed' => true ),
	6 => array( 'login' => 'sam.kim2', 'display' => 'Sam Kim', 'admin' => true ),
) );
check( 'tidy: rename when free, merge same person, leave different person and admins', $pl, array( array( 'rename', 1, 'abby.russ', 0 ), array( 'merge', 3, 'bob.lee', 2 ), array( 'replace', 8, 'di.fox', 7 ) ) );

// Writing sessions
if ( ! function_exists( 'get_users' ) ) { function get_users( $a = array() ) { return $GLOBALS['sp_users'] ?? array(); } }
$st = array( 'fields' => array( 'title' => 'A' ), 'people' => array(), 'tracks' => array( array( 'id' => 1 ) ), 'takes' => array() );
check( 'session state fingerprint is steady', Songpress_Sessions::state_hash( $st ) === Songpress_Sessions::state_hash( $st ) && 16 === strlen( Songpress_Sessions::state_hash( $st ) ), true );
$st2 = $st; $st2['tracks'][0]['id'] = 2;
check( 'session state fingerprint changes with the tracks', Songpress_Sessions::state_hash( $st ) !== Songpress_Sessions::state_hash( $st2 ), true );
check( 'session writes renew the live stamp', array(
	Songpress_Sessions::is_session_write( "UPDATE `wp_songpress_session_takes` SET `gain` = 90 WHERE `id` = 3", 'wp_' ),
	Songpress_Sessions::is_session_write( "INSERT INTO `wp_songpress_session_tracks` (`name`) VALUES ('x')", 'wp_' ),
	Songpress_Sessions::is_session_write( "UPDATE `wp_songpress_sessions` SET `title` = 'a' WHERE `id` = 1", 'wp_' ),
	Songpress_Sessions::is_session_write( "UPDATE `wp_songpress_session_here` SET `seen` = 5 WHERE `id` = 1", 'wp_' ),
	Songpress_Sessions::is_session_write( "INSERT INTO `wp_songpress_session_chat` (`body`) VALUES ('hi')", 'wp_' ),
	Songpress_Sessions::is_session_write( "SELECT * FROM wp_songpress_session_takes", 'wp_' ),
	Songpress_Sessions::is_session_write( "UPDATE wp_songpress_songs SET title = 'session'", 'wp_' ),
), array( true, true, true, false, false, false, false ) );
check( 'people lines parse', Songpress_Sessions::parse_people( "Adam Page | 123 | 50\n\n  Bob\n" ), array( array( 'name' => 'Adam Page', 'ipi' => '123', 'share' => '50' ), array( 'name' => 'Bob', 'ipi' => '', 'share' => '' ) ) );
check( 'lyric chat line reads plainly', array( Songpress_Sessions::chat_text( 'lyric', '{"from":"","to":"i love to sing"}' ), Songpress_Sessions::chat_text( 'lyric', '{"from":"a","to":"b"}' ), Songpress_Sessions::chat_text( 'text', 'hi' ) ), array( 'Lyric: i love to sing', 'Lyric changed: "a" to "b"', 'hi' ) );

// Live sessions
if ( ! function_exists( 'get_userdata' ) ) { function get_userdata( $id ) { return (object) array( 'ID' => $id, 'display_name' => 7 === (int) $id ? 'Adam Page' : 'User ' . $id ); } }
check( 'session text keeps tags and symbols, drops control characters', Songpress_Sessions::clean_text( "a <3 [G]b\r\nc\x07" ), "a <3 [G]b\nc" );
check( 'session runs must cover the text', array( Songpress_Sessions::clean_runs( '[[2,"Adam"],[3,"adam"],[1,"bob"]]', 'hello!' ), Songpress_Sessions::clean_runs( '[[2,"a"]]', 'hello' ), Songpress_Sessions::clean_runs( 'nope', 'x' ) ), array( '[[5,"adam"],[1,"bob"]]', '', '' ) );
check( 'session runs count like the browser', Songpress_Sessions::clean_runs( '[[4,"a"]]', "e\u{301}\u{1F3B5}" ), '[[4,"a"]]' );
check( 'old colored lyrics become plain text with colors', Songpress_Sessions::from_html( 'Hi <span data-who="Adam Page" style="color:#f90">there</span><div>line &amp; <font color="#7eb6ff" data-who="bob">two</font></div><div><br></div>' ),
	array( "Hi there\nline & two", '[[3,""],[5,"adampage"],[8,""],[3,"bob"]]' ) );
check( 'plain lyrics are left alone', Songpress_Sessions::from_html( "[G]la la\nla" ), array( "[G]la la\nla", '' ) );
check( 'here now: recent first, old ones gone', Songpress_Sessions::here_from( array( array( 'name' => 'Bob', 'doing' => '', 'user_id' => 2, 'seen' => 990 ), array( 'name' => 'Adam Page', 'doing' => 'lyrics', 'user_id' => 7, 'seen' => 999 ), array( 'name' => 'Old', 'doing' => '', 'user_id' => 3, 'seen' => 900 ) ), 1000, 7 ),
	array( array( 'name' => 'Adam Page', 'key' => 'adampage', 'doing' => 'lyrics', 'me' => true ), array( 'name' => 'Bob', 'key' => 'bob', 'doing' => '', 'me' => false ) ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_sessions', array( 'session_date' => '2026-12-09', 'title' => 'Live', 'lyrics' => 'one', 'lyrics_rev' => 4, 'owner_user_id' => 7, 'created_at' => 'x', 'updated_at' => 'x' ) );
$lid = (int) $GLOBALS['wpdb']->insert_id;
$ls  = Songpress_Sessions::get( $lid );
check( 'lyrics save on the current revision', Songpress_Sessions::live_op( $ls, 'lyrics', array( 'rev' => 4, 'text' => 'one two', 'who' => '[[3,""],[4,"adampage"]]' ) ), array( 'ok' => true, 'rev' => 5 ) );
check( 'lyrics on an old revision are refused with the newer text', Songpress_Sessions::live_op( $ls, 'lyrics', array( 'rev' => 4, 'text' => 'one three' ) ), array( 'ok' => false, 'conflict' => true, 'rev' => 5, 'lyrics' => 'one two', 'who' => array( array( 3, '' ), array( 4, 'adampage' ) ) ) );
$pl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 4, 'since' => 0, 'doing' => 'lyrics' ) );
check( 'pull sends the newer lyrics and who is here', array( $pl['lyrics'], $pl['rev'], count( $pl['here'] ), $pl['here'][0]['doing'] ), array( 'one two', 5, 1, 'lyrics' ) );
$pl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 5, 'since' => 0 ) );
check( 'pull leaves the lyrics out when the page has them, and keeps one here row', array( isset( $pl['lyrics'] ), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_songpress_session_here' ) ), array( false, 1 ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'chat', array( 'body' => 'hello' ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'chat', array( 'kind' => 'lyric', 'from' => 'one', 'to' => 'one two' ) );
$pl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 5, 'since' => 0 ) );
check( 'chat comes back with its author color key and lyric changes', array_map( function ( $c ) { return array( $c['who'], $c['key'], $c['kind'], $c['body'], $c['from'] ?? '' ); }, $pl['chat'] ), array( array( 'Adam Page', 'adampage', 'text', 'hello', '' ), array( 'Adam Page', 'adampage', 'lyric', '', 'one' ) ) );
$last = end( $pl['chat'] )['id'];
check( 'chat since the last one is empty', count( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 5, 'since' => $last ) )['chat'] ), 0 );
check( 'fields save', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'title', 'value' => 'New name' ) ), Songpress_Sessions::get( $lid )->title ), array( array( 'ok' => true ), 'New name' ) );
check( 'people save with logins kept', array_map( function ( $p ) { return array( $p['name'], $p['uid'], $p['share'] ); }, Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'people', array( 'people' => '[{"name":"Adam Page","uid":7,"share":"50"},{"name":"Bob","share":"x"}]' ) )['people'] ), array( array( 'Adam Page', 7, '50' ), array( 'Bob', 0, '' ) ) );
check( 'joining adds me once', array( Songpress_Sessions::add_me( $lid ), count( Songpress_Sessions::people( $lid ) ) ), array( false, 2 ) );
$GLOBALS['wpdb']->update( 'wp_songpress_sessions', array( 'lyrics' => '<span data-who="Bob">hey</span>', 'lyrics_who' => '' ), array( 'id' => $lid ) );
if ( ! function_exists( 'sanitize_email' ) ) { function sanitize_email( $e ) { return preg_replace( '/[^a-z0-9@._+\-]/i', '', (string) $e ); } }
if ( ! function_exists( 'is_email' ) ) { function is_email( $e ) { return (bool) preg_match( '/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i', (string) $e ); } }
check( 'a new guest needs a name, an email and a long enough password', array_map( function ( $a ) { return '' === Songpress_Sessions::check_new_guest( $a[0], $a[1], $a[2] )[2]; }, array( array( 'Cy  Wu', 'cy@x.io', '12345678' ), array( '  ', 'cy@x.io', '12345678' ), array( 'Cy', 'nope', '12345678' ), array( 'Cy', 'cy@x.io', 'short' ) ) ), array( true, false, false, false ) );
check( 'a new guest name is tidied', Songpress_Sessions::check_new_guest( ' Cy   Wu ', 'cy@x.io', '12345678' )[0], 'Cy Wu' );
check( 'join links are 32 hex characters', array( Songpress_Sessions::by_token( 'nope' ), Songpress_Sessions::by_token( str_repeat( 'g', 32 ) ) ), array( null, null ) );
check( 'a take with no file is refused', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take', array( 'name' => 'x' ) ), array( 'ok' => false, 'error' => 'The take did not arrive. Try again.' ) );
$GLOBALS['sp_deleted'] = array();
if ( ! function_exists( 'wp_delete_attachment' ) ) { function wp_delete_attachment( $id ) { $GLOBALS['sp_deleted'][] = $id; return true; } }
$t1 = Songpress_Sessions::add_take( $lid, 41, 'http://x/a.mp3', '', 12345, 180, 92 );
$t2 = Songpress_Sessions::add_take( $lid, 42, 'http://x/b.mp3', ' Chorus idea ', 99999999, 9999, 0 );
check( 'takes are named, kept to sensible sizes, and told to the chat', array( Songpress_Sessions::take( $t1 )->name, Songpress_Sessions::take( $t2 )->name, (int) Songpress_Sessions::take( $t2 )->duration_ms, (int) Songpress_Sessions::take( $t2 )->lag_ms, (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_session_chat WHERE kind='take' AND audio_url='http://x/b.mp3'" ) ), array( 'Take 1', 'Chorus idea', 1200000, 2000, 1 ) );
$pl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 0, 'since' => 0, 'doing' => 'recording' ) );
check( 'pull sends the takes, and who is recording', array( array_map( function ( $t ) { return array( $t['name'], $t['ms'], $t['lag'], $t['bpm'], $t['key'], $t['mine'] ); }, $pl['takes'] ), $pl['here'][0]['doing'] ), array( array( array( 'Take 1', 12345, 180, 92, 'adampage', true ), array( 'Chorus idea', 1200000, 2000, 0, 'adampage', true ) ), 'recording' ) );
check( 'a take can be renamed, not to nothing', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_name', array( 'take' => $t1, 'name' => 'Verse' ) ), Songpress_Sessions::take( $t1 )->name, Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_name', array( 'take' => $t1, 'name' => ' ' ) )['ok'] ), array( array( 'ok' => true ), 'Verse', false ) );
$dl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => $t2 ) );
check( 'deleting a region puts it in the audio pool: the take and its file are kept', array( $dl['ok'], $dl['take']['bin'], (int) Songpress_Sessions::take( $t2 )->binned, $GLOBALS['sp_deleted'] ), array( true, true, 1, array() ) );
check( 'only audio in the pool can be deleted for good', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $t1 ) )['ok'], false );
check( 'deleting for good from the pool removes its file too', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $t2 ) ), Songpress_Sessions::take( $t2 ), $GLOBALS['sp_deleted'] ), array( array( 'ok' => true ), null, array( 42 ) ) );
check( 'a take from another session is not touched', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => 999 ) )['ok'], false );
$t3 = Songpress_Sessions::add_take( $lid, 43, 'http://x/c.mp3', 'Overdub', 5000, 0, 0, array( 'off' => 2500, 'rate' => 44100, 'gain' => 999 ) );
check( 'an overdub keeps where it starts and its MP3 rate', array_intersect_key( Songpress_Sessions::take_out( Songpress_Sessions::take( $t3 ) ), array( 'off' => 1, 'rate' => 1, 'gain' => 1, 'mute' => 1, 'mix' => 1 ) ), array( 'rate' => 44100, 'off' => 2500, 'gain' => 200, 'mute' => false, 'mix' => false ) );
$ts = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'off' => '-40', 'tin' => '300', 'tout' => '120', 'gain' => '80', 'mute' => '1', 'rate' => '8000' ) )['take'];
check( 'track settings save, kept in range', array( $ts['off'], $ts['tin'], $ts['tout'], $ts['gain'], $ts['mute'], $ts['rate'] ), array( 0, 300, 120, 80, true, 44100 ) );
check( 'settings left out are left alone', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'mute' => '0' ) )['take']['tin'], 300 );
// changes made offline name the rev they were made on; a newer change by someone else refuses them, online ones never
$r0 = (int) Songpress_Sessions::take( $t3 )->rev;
check( 'each change counts up the rev', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'gain' => '90' ) )['take']['rev'], $r0 + 1 );
check( 'an offline change on the current rev goes through', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'gain' => '70', 'offline' => '1', 'base' => (string) ( $r0 + 1 ) ) )['ok'], true );
check( 'my own newer change does not refuse my older offline one', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'gain' => '70', 'offline' => '1', 'base' => (string) $r0 ) )['ok'], true );
$GLOBALS['wpdb']->query( 'UPDATE wp_songpress_session_takes SET rev = rev + 1, rev_by = 999 WHERE id = ' . (int) $t3 ); // someone else changes it
$late = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'gain' => '10', 'offline' => '1', 'base' => (string) $r0 ) );
check( 'an offline change on an old rev is refused with what it is now', array( $late['ok'], $late['conflict'], $late['rev'], $late['take']['gain'], (int) Songpress_Sessions::take( $t3 )->gain ), array( false, true, $r0 + 4, 70, 70 ) );
check( 'online, the newest change wins as before', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'gain' => '60', 'base' => (string) $r0 ) )['take']['gain'], 60 );
$GLOBALS['wpdb']->query( 'UPDATE wp_songpress_session_takes SET rev = rev + 1, rev_by = 999 WHERE id = ' . (int) $t3 );
check( 'an offline delete of a take changed since is refused, and it stays', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => $t3, 'offline' => '1', 'base' => (string) $r0 ) )['ok'], (int) Songpress_Sessions::take( $t3 )->binned ), array( false, 0 ) );
check( 'track fields ignore odd rates and read false as off', Songpress_Sessions::track_fields( array( 'rate' => '12345', 'mute' => 'false' ) ), array( 'muted' => 0 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_sessions', array( 'session_date' => '2026-12-10', 'title' => 'River song', 'lyrics' => "[G]Walked along the [C]river\nCold water", 'notes' => 'try a capo', 'audio_url' => 'http://x/mix.mp3', 'owner_user_id' => 7, 'created_at' => 'x', 'updated_at' => 'x' ) );
$wid = (int) $GLOBALS['wpdb']->insert_id;
Songpress_Sessions::set_people( $wid, array( array( 'name' => 'Adam Page', 'ipi' => '111', 'share' => '60', 'user_id' => 7 ), array( 'name' => 'Bob Lee', 'ipi' => '222', 'share' => '40' ) ) );
$mw = Songpress_Sessions::live_op( Songpress_Sessions::get( $wid ), 'work', array() );
$ws = Songpress_Songs::get( (int) Songpress_Sessions::get( $wid )->song_id );
check( 'a session becomes a new work with its lyrics, chart, audio and date', array( $mw['ok'], $mw['new'], $ws->title, $ws->lyrics, $ws->chordpro, $ws->audio_url, $ws->writing_date, $ws->serial === $mw['serial'] ), array( true, true, 'River song', "Walked along the river\nCold water", "[G]Walked along the [C]river\nCold water", 'http://x/mix.mp3', '2026-12-10', true ) );
check( 'its writers come with IPI and shares', array_map( function ( $c ) { return array( $c->role, $c->name, $c->ipi, (float) $c->share ); }, Songpress_Songs::credits( $ws->id ) ), array( array( 'writer', 'Adam Page', '111', 60.0 ), array( 'writer', 'Bob Lee', '222', 40.0 ) ) );
check( 'the session notes go into the work notes', false !== strpos( (string) $ws->notes, 'try a capo' ), true );
Songpress_Songs::replace_credits( $ws->id, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => '100' ), array( 'role' => 'publisher', 'name' => 'Page Music', 'share' => '100' ) ) );
$GLOBALS['wpdb']->update( 'wp_songpress_sessions', array( 'lyrics' => 'New words' ), array( 'id' => $wid ) );
$mw2 = Songpress_Sessions::live_op( Songpress_Sessions::get( $wid ), 'work', array() );
check( 'again, it updates the same work: new lyrics and writers, the publisher kept', array( $mw2['new'], $mw2['serial'] === $mw['serial'], Songpress_Songs::get( $ws->id )->lyrics, array_map( function ( $c ) { return $c->role . ':' . $c->name; }, Songpress_Songs::credits( $ws->id ) ) ), array( false, true, 'New words', array( 'publisher:Page Music', 'writer:Adam Page', 'writer:Bob Lee' ) ) );
check( 'the chat says it became a work', Songpress_Sessions::chat_text( 'work', '{"serial":"0001","title":"River song","new":true}' ), 'Made it a work: 0001 River song' );
$sp1 = Songpress_Sessions::live_op( Songpress_Sessions::get( $wid ), 'split', array() );
$sp2 = Songpress_Sessions::live_op( Songpress_Sessions::get( $wid ), 'split', array() );
check( 'a split sheet from the session: one link per writer, made once', array( $sp1['ok'], $sp1['new'], count( $sp1['signers'] ) > 0, $sp2['new'], $sp1['signers'][0]['url'] === $sp2['signers'][0]['url'] ), array( true, true, true, false, true ) );
// tracks and regions
$trs = Songpress_Sessions::tracks( $lid );
check( 'takes from before tracks each get a track, once', array( count( $trs ), count( Songpress_Sessions::tracks( $lid ) ), (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_session_takes WHERE session_id=$lid AND track_id=0" ) ), array( 3, 3, 0 ) );
$na = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_add', array( 'name' => 'Bass DI' ) )['track'];
check( 'a new track goes at the bottom in the next color', array( $na['name'], $na['color'], $na['pos'] > $trs[1]->position ), array( 'Bass DI', Songpress_Sessions::COLORS[3], true ) );
$ns = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_set', array( 'track' => $na['id'], 'gain' => '250', 'pan' => '-130', 'mute' => '1', 'color' => 'red', 'name' => 'Bass' ) )['track'];
check( 'track settings save, kept in range', array( $ns['name'], $ns['gain'], $ns['pan'], $ns['mute'], $ns['color'] ), array( 'Bass', 200, -100, true, Songpress_Sessions::COLORS[3] ) );
$mv = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'track' => $na['id'] ) )['take'];
check( 'a region moves to another track of the session, not to one elsewhere', array( $mv['track'], Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $t3, 'track' => 99999 ) )['take']['track'] ), array( $na['id'], $na['id'] ) );
$sp = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_split', array( 'take' => $t3, 'at' => 3500 ) );
check( 'splitting at 3.5 s makes two regions that play on from each other', array_map( function ( $t ) { return array( $t['off'], $t['tin'], $t['tout'], $t['ms'], $t['url'] ); }, $sp['takes'] ), array( array( 0, 300, 1200, 5000, 'http://x/c.mp3' ), array( 3500, 3800, 120, 5000, 'http://x/c.mp3' ) ) );
check( 'a split outside the region is refused', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_split', array( 'take' => $t3, 'at' => 9000 ) )['ok'], false );
$GLOBALS['sp_deleted'] = array();
$cp = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_copy', array( 'take' => $sp['takes'][1]['id'], 'off' => 12000, 'track' => $na['id'] ) );
check( 'a pasted copy is a new region over the same file, at the playhead', array( $cp['ok'], $cp['take']['off'], $cp['take']['tin'], $cp['take']['url'], $cp['take']['id'] !== $sp['takes'][1]['id'] ), array( true, 12000, 3800, 'http://x/c.mp3', true ) );
check( 'pasting onto a track of another session is refused', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_copy', array( 'take' => $t3, 'off' => 0, 'track' => 99999 ) )['ok'], false );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => $cp['take']['id'] ) );
$bk = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_back', array( 'take' => $cp['take']['id'], 'off' => 2000, 'track' => $na['id'] ) )['take'];
check( 'a region comes back from the pool at the playhead', array( $bk['bin'], $bk['off'], $bk['track'] ), array( false, 2000, $na['id'] ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $cp['take']['id'] ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => $cp['take']['id'] ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $cp['take']['id'] ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_del', array( 'take' => $sp['takes'][1]['id'] ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $sp['takes'][1]['id'] ) );
$d1 = $GLOBALS['sp_deleted'];
// track icons
$GLOBALS['sp_images'] = array( 701 => 1, 702 => 1, 703 => 1 );
$GLOBALS['sp_meta']   = array( 702 => array( '_sp_icon' => 1 ), 703 => array( Songpress_Sessions::ICON_META => $lid ) );
$wpdb->insert( 'wp_songpress_profiles', array( 'kind' => 'person', 'name' => 'Icon Person', 'name_key' => 'icon person', 'photo_id' => 702 ) );
$ip = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_songpress_profiles', array( 'kind' => 'band', 'name' => 'Icon Band', 'name_key' => 'icon band', 'photo_url' => 'https://pics.test/band.png' ) );
$ib = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_songpress_profiles', array( 'kind' => 'publisher', 'name' => 'Icon Pub', 'name_key' => 'icon pub', 'photo_id' => 701 ) );
check( 'track icons: built in, a Media Library image, a profile photo; anything else refused', array( Songpress_Sessions::clean_icon( 'g:bass' ), Songpress_Sessions::clean_icon( 'g:banjo' ), Songpress_Sessions::clean_icon( 'a:701' ), Songpress_Sessions::clean_icon( 'a:43' ), Songpress_Sessions::clean_icon( 'p:' . $ip ), Songpress_Sessions::clean_icon( 'p:99999' ), Songpress_Sessions::clean_icon( 'https://x/y.png' ), Songpress_Sessions::clean_icon( ' ' ) ), array( 'g:bass', null, 'a:701', null, 'p:' . $ip, null, null, '' ) );
$ic = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_set', array( 'track' => $na['id'], 'icon' => 'p:' . $ip ) )['track'];
check( 'a profile photo icon saves, with its picture and the picture-maker crop', array( $ic['icon'], $ic['iurl'], $ic['icrop'] ), array( 'p:' . $ip, 'https://site.test/uploads/art-702-thumbnail.jpg', true ) );
check( 'a bad icon is refused and the old one kept', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_set', array( 'track' => $na['id'], 'icon' => 'a:43' ) )['ok'], Songpress_Sessions::track_out( Songpress_Sessions::track( $na['id'] ) )['icon'] ), array( false, 'p:' . $ip ) );
$ic = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_set', array( 'track' => $na['id'], 'icon' => 'g:keys', 'name' => 'Keys' ) )['track'];
check( 'a built-in icon saves with no picture; other settings stay', array( $ic['icon'], $ic['iurl'], $ic['name'], $ic['gain'] ), array( 'g:keys', '', 'Keys', 200 ) );
$wpdb->update( 'wp_songpress_session_tracks', array( 'icon' => 'a:999' ), array( 'id' => $na['id'] ) );
check( 'an icon whose image was deleted falls back to none', Songpress_Sessions::track_out( Songpress_Sessions::track( $na['id'] ) )['icon'], '' );
$ch = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'icons', array() );
check( 'the picker offers uploaded track icons and people and band photos, not publishers', array( array_column( $ch['uploaded'], 'icon' ), array_slice( array_column( $ch['songpress'], 'icon' ), 0, 2 ), array_slice( array_column( $ch['songpress'], 'kind' ), 0, 2 ), in_array( 'Icon Pub', array_column( $ch['songpress'], 'name' ), true ) ), array( array( 'a:703' ), array( 'p:' . $ip, 'p:' . $ib ), array( 'person', 'band' ), false ) );
check( 'an icon upload with no file is refused', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_icon', array( 'track' => $na['id'] ) ), array( 'ok' => false, 'error' => 'The picture did not arrive. Try again.' ) );
// the starter
$mk = function ( $title, $stage, $status, $aid, $url, $arch = null ) use ( $wpdb ) { static $n = 900; $n++; $wpdb->insert( 'wp_songpress_songs', array( 'family_id' => $n, 'version_no' => 0, 'serial' => 'ST' . $n, 'title' => $title, 'stage' => $stage, 'status' => $status, 'audio_id' => $aid, 'audio_url' => $url, 'tempo' => '96', 'time_signature' => '3/4', 'musical_key' => 'G', 'archived_at' => $arch, 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01' ) ); return (int) $wpdb->insert_id; };
$s1 = $mk( 'River demo', 'Starter', 'idea', 77, '' );
$s2 = $mk( 'Old status', '', 'starter', 0, 'https://cdn.test/old.mp3' );
$s3 = $mk( 'Video only', 'starter', 'idea', 0, 'https://youtube.com/watch?v=1' );
$mk( 'Gone', 'Starter', 'idea', 78, '', '2026-01-01' );
$mk( 'Done', 'Finished', 'starter', 79, '' );
$sl = array_column( Songpress_Sessions::starters(), 'url', 'title' );
ksort( $sl );
check( 'starters: works at the Starter stage (or the old starter status), not archived, with their audio', $sl, array( 'Old status' => 'https://cdn.test/old.mp3', 'River demo' => 'https://site.test/uploads/audio-77.mp3', 'River song' => 'http://x/mix.mp3', 'Video only' => '' ) ); // River song: the work made from a session above, at the Starter stage
$tempo0 = Songpress_Sessions::get( $lid )->tempo;
$r1 = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'starter', array( 'song' => $s1 ) );
$stt = array_values( array_filter( $r1['tracks'], function ( $t ) { return $t['song']; } ) );
$stk = array_values( array_filter( $r1['takes'], function ( $t ) use ( $r1 ) { return $t['track'] === $r1['track']; } ) );
check( 'a starter comes in on its own track at the top, named after its audio file, with the work\'s audio and length', array( count( $stt ), $stt[0]['name'], $r1['tracks'][0]['id'] === $r1['track'], count( $stk ), $stk[0]['url'], $stk[0]['ms'] ), array( 1, 'Pic 77', true, 1, 'https://site.test/uploads/audio-77.mp3', 61500 ) );
check( 'a session with takes keeps its own tempo', Songpress_Sessions::get( $lid )->tempo, $tempo0 );
$GLOBALS['sp_deleted'] = array();
$r2 = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'starter', array( 'song' => $s2 ) );
$stt2 = array_values( array_filter( $r2['tracks'], function ( $t ) { return $t['song']; } ) );
$stk2 = array_values( array_filter( $r2['takes'], function ( $t ) use ( $r2 ) { return $t['track'] === $r2['track']; } ) );
check( 'one starter per session: a second replaces the first, on the same track, and the work\'s file is never deleted', array( count( $stt2 ), $r2['track'] === $r1['track'], $stt2[0]['name'], count( $stk2 ), $stk2[0]['url'], $stk2[0]['ms'], $GLOBALS['sp_deleted'] ), array( 1, true, 'old', 1, 'https://cdn.test/old.mp3', 0, array() ) );
$rd  = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_dup', array( 'track' => $r2['track'] ) );
$dt  = array_values( array_filter( $rd['tracks'], function ( $t ) use ( $rd ) { return $t['id'] === $rd['track']; } ) );
$dk  = array_values( array_filter( $rd['takes'], function ( $t ) use ( $rd ) { return $t['track'] === $rd['track']; } ) );
check( 'duplicate track: a copy with the same regions over the same files, not a second starter', array( $dt[0]['name'], $dt[0]['song'], count( $dk ), $dk[0]['url'] ), array( 'old copy', 0, 1, 'https://cdn.test/old.mp3' ) );
$up = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $stk2[0]['id'], 'ms' => '42000' ) )['take']['ms'];
check( 'the page can fill in a starter\'s unknown length, once', array( $up, Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_set', array( 'take' => $stk2[0]['id'], 'ms' => '5' ) )['take']['ms'] ), array( 42000, 42000 ) );
check( 'a starter with no audio, or a work that is not a starter, is refused', array( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'starter', array( 'song' => $s3 ) )['ok'], Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'starter', array( 'song' => $s1 + 4 ) )['ok'] ), array( false, false ) );
check( 'the list marks the session\'s starter', Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'starters', array() )['current'], $s2 );
$wpdb->insert( 'wp_songpress_sessions', array( 'title' => 'Fresh', 'tempo' => 120, 'meter' => '4/4', 'owner_user_id' => 1, 'session_date' => '2026-12-12', 'created_at' => '2026-12-12', 'updated_at' => '2026-12-12' ) );
$fresh = (int) $wpdb->insert_id;
Songpress_Sessions::live_op( Songpress_Sessions::get( $fresh ), 'starter', array( 'song' => $s1 ) );
$fs = Songpress_Sessions::get( $fresh );
check( 'a new session takes the starter\'s tempo, time signature and key', array( (int) $fs->tempo, $fs->meter, $fs->musical_key ), array( 96, '3/4', 'G' ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_del', array( 'track' => $r2['track'] ) );
check( 'deleting the starter track leaves the work\'s audio alone', array( $GLOBALS['sp_deleted'], Songpress_Sessions::starter_track( $lid ) ), array( array(), null ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_del', array( 'track' => $na['id'] ) );
check( 'deleting a track puts its regions in the pool, files kept', array( $d1, $GLOBALS['sp_deleted'], Songpress_Sessions::track( $na['id'] ), (int) Songpress_Sessions::take( $t3 )->binned ), array( array(), array(), null, 1 ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'take_purge', array( 'take' => $t3 ) );
check( 'a shared file stays until its last region is deleted for good', $GLOBALS['sp_deleted'], array( 43 ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'tempo', 'value' => '500' ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'meter', 'value' => '6/8' ) );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'musical_key', 'value' => 'G maj' ) );
$bad = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'meter', 'value' => '7/5' ) )['ok'];
$pf  = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 0, 'since' => 0 ) );
check( 'tempo, time signature and key save for everyone, and come back', array( $pf['fields']['tempo'], $pf['fields']['meter'], $pf['fields']['musical_key'], $bad, count( $pf['tracks'] ) ), array( '300', '6/8', 'G maj', false, 4 ) ); // 4: the starter's copy from the duplicate-track check
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'drums', 'value' => '{"on":true,"vol":900,"k":"1000100010001000x","s":"00001000<b>","h":"1010","z":"1"}' ) );
$dr = json_decode( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 0, 'since' => 0 ) )['fields']['drums'], true );
check( 'the drum loop saves for everyone, tidied', $dr, array( 'on' => 1, 'vol' => 150, 'k' => '1000100010001000', 's' => '00001000', 'x' => '', 'h' => '1010', 'o' => '', 'r' => '', 'c' => '', 't' => '', 'f' => '' ) );
// Quick Swipe Comping: two takes over the same 10 seconds on one track
$ct  = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'track_add', array( 'name' => 'Lead vocal' ) )['track']['id'];
$ca  = Songpress_Sessions::add_take( $lid, 51, 'http://x/v1.mp3', 'Vox 1', 10000, 0, 0, array( 'off' => 0, 'track' => $ct ) );
$cb  = Songpress_Sessions::add_take( $lid, 52, 'http://x/v2.mp3', 'Vox 2', 10000, 0, 0, array( 'off' => 0, 'track' => $ct ) );
$GLOBALS['wpdb']->update( 'wp_songpress_session_takes', array( 'muted' => 1 ), array( 'id' => $ca ) ); // take 2 on top, as after recording
$cr  = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'comp', array( 'take' => $ca, 'a' => 4000, 'b' => 6000 ) );
$pcs = array_values( array_filter( $cr['takes'], function ( $x ) use ( $ct ) { return $x['track'] === $ct && $x['comp'] && ! $x['bin']; } ) );
usort( $pcs, function ( $x, $y ) { return $x['off'] - $y['off']; } );
check( 'a swipe puts that stretch of a take in the comp, between the pieces of the other', array_map( function ( $x ) use ( $ca, $cb ) { return array( $x['comp'] === $ca ? 'v1' : 'v2', $x['off'], $x['off'] + $x['ms'] - $x['tin'] - $x['tout'], $x['mute'] ); }, $pcs ), array( array( 'v2', 0, 4000, false ), array( 'v1', 4000, 6000, false ), array( 'v2', 6000, 10000, false ) ) );
check( 'the takes stay whole and muted', array_values( array_map( function ( $x ) { return array( $x['tin'], $x['tout'], $x['mute'] ); }, array_filter( $cr['takes'], function ( $x ) use ( $ca, $cb ) { return in_array( $x['id'], array( $ca, $cb ), true ); } ) ) ), array( array( 0, 0, true ), array( 0, 0, true ) ) );
check( 'the joins get a short crossfade', array( $pcs[0]['fout'], $pcs[1]['fin'], $pcs[1]['fout'], $pcs[2]['fin'] ), array( 10, 10, 10, 10 ) );
$fl = Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'comp_flatten', array( 'track' => $ct ) );
check( 'flatten keeps the comp as plain regions and sends the takes to the Pool', array( count( array_filter( $fl['takes'], function ( $x ) use ( $ct ) { return $x['track'] === $ct && ! $x['bin'] && ! $x['comp']; } ) ), count( array_filter( $fl['takes'], function ( $x ) use ( $ca, $cb ) { return in_array( $x['id'], array( $ca, $cb ), true ) && $x['bin']; } ) ) ), array( 3, 2 ) );
check( 'a drum loop that is not JSON is dropped', Songpress_Sessions::clean_drums( 'nope' ), '' );
Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'field', array( 'name' => 'markers', 'value' => '[{"t":9000,"n":"  Chorus <b>big</b> "},{"t":-5,"n":"Intro"},{"n":"no time"},{"t":"x"}]' ) );
$mk = json_decode( Songpress_Sessions::live_op( Songpress_Sessions::get( $lid ), 'pull', array( 'rev' => 0, 'since' => 0 ) )['fields']['markers'], true );
check( 'markers save for everyone, tidied and in time order', $mk, array( array( 't' => 0, 'n' => 'Intro' ), array( 't' => 9000, 'n' => 'Chorus big' ) ) );
check( 'a marker keeps its end when it is after its start, and drops it otherwise', json_decode( Songpress_Sessions::clean_markers( '[{"t":1000,"e":9000,"n":"Verse"},{"t":20000,"e":15000,"n":"Chorus"},{"t":30000,"e":"x","n":"Bridge"}]' ), true ), array( array( 't' => 1000, 'n' => 'Verse', 'e' => 9000 ), array( 't' => 20000, 'n' => 'Chorus' ), array( 't' => 30000, 'n' => 'Bridge' ) ) );
check( 'markers that are not JSON are dropped', array( Songpress_Sessions::clean_markers( 'nope' ), Songpress_Sessions::clean_markers( '[]' ) ), array( '', '' ) );
$ai = function ( $t ) { return array_values( Songpress_Media::audio_info( $t ) ); };
check( 'audio name: tagged title', $ai( '0005 The Mystery is Me [2008] Suno | 106bpm | G (Punk)' ), array( '', 106, 'G', 'Punk' ) );
check( 'audio name: saved file name', $ai( '0005-02-The-Mystery-Is-Me-2008-Suno-106bpm-G-Punk.mp3' ), array( '', 106, 'G', 'Punk' ) );
check( 'audio name: underscores, genre without brackets', $ai( '0005-02_The_Mystery_Is_Me_2008_Suno__106bpm__G_Punk.mp3' ), array( '', 106, 'G', 'Punk' ) );
check( 'audio name: two-word performer, minor key, two-word genre', $ai( '0007 Song [2010] The Band | 120 BPM | F# minor (Alt Rock)' ), array( 'The Band', 120, 'F#m', 'Alt Rock' ) );
check( 'audio name: no year, no performer', $ai( 'Night drive 92bpm.mp3' ), array( '', 92, '', '' ) );
check( 'audio name: no tempo, nothing', $ai( 'Golden Hour.mp3' ), array( '', 0, '', '' ) );
$tf = Songpress_Tags::frames( (object) array( 'title' => 'Golden Hour', 'version_no' => 1, 'release_title' => '', 'album' => 'Night Songs', 'genre' => 'Punk', 'tempo' => '106', 'musical_key' => 'G', 'release_date' => '2026-03-01', 'serial' => '0001-01', 'lyrics' => 'La la' ), array( (object) array( 'role' => 'writer', 'name' => 'Cy Ray' ), (object) array( 'role' => 'writer', 'name' => 'Jo Lane' ), (object) array( 'role' => 'performer', 'name' => 'Al Reed' ) ), array( (object) array( 'kind' => 'isrc', 'value' => 'USX9P2600001' ) ), 'The Amber Seals' );
check( 'mp3 tags: the work\'s details', array( $tf['TIT2'], $tf['TPE1'], $tf['TPE2'], $tf['TCOM'], $tf['TBPM'], $tf['TKEY'], $tf['TYER'], $tf['TSRC'], $tf['TXXX:SONGPRESS'] ), array( 'Golden Hour', 'Al Reed', 'The Amber Seals', 'Cy Ray / Jo Lane', '106', 'G', '2026', 'USX9P2600001', '0001-01' ) );
$sound = str_repeat( "\xFF\xFB\x90\x00", 400 );
$old   = Songpress_Tags::build( array( 'TIT2' => 'Old', 'USLT' => 'Old words', 'TXXX:SONGPRESS' => 'x' ) ) . $sound . 'TAG' . str_repeat( ' ', 125 );
check( 'mp3 tags: old tags come off, the sound stays', Songpress_Tags::strip( Songpress_Tags::build( $tf ) . $old ), $sound );
$kept  = Songpress_Tags::old_frames( $old, array( 'TIT2' => 1, 'TXXX:SONGPRESS' => 1 ) );
check( 'mp3 tags: frames the work has nothing for are kept (lyrics), the rest replaced', array( false !== strpos( $kept, 'USLT' ), false !== strpos( $kept, 'TIT2' ), false !== strpos( $kept, 'TXXX' ) ), array( true, false, false ) );
check( 'a tempo is read from a file name', array( Songpress_Sessions::bpm_in_name( 'Night drive 92bpm.mp3' ), Songpress_Sessions::bpm_in_name( 'beat_140_BPM.wav' ), Songpress_Sessions::bpm_in_name( 'BPM 85 - idea.mp3' ), Songpress_Sessions::bpm_in_name( 'Take 2024.mp3' ), Songpress_Sessions::bpm_in_name( '999bpm.mp3' ) ), array( 92, 140, 85, 0, 0 ) );
check( 'a starter file name carries its tempo', array( Songpress_Sessions::starter_file_label( 'https://x.test/a/Night%20Drive.mp3', 92 ), Songpress_Sessions::starter_file_label( 'https://x.test/Long%20Road%2084bpm.wav', 80 ), Songpress_Sessions::starter_file_label( 'https://x.test/idea.mp3', 0 ) ), array( 'Night Drive (92 BPM).mp3', 'Long Road 84bpm.wav', 'idea.mp3' ) );
check( 'a take reads as text in the chat', Songpress_Sessions::chat_text( 'take', 'Verse' ), 'Recorded a take: Verse' );
check( 'an old colored session converts when opened', array( Songpress_Sessions::get( $lid )->lyrics, Songpress_Sessions::get( $lid )->lyrics_who ), array( 'hey', '[[3,"bob"]]' ) );
check( 'a pull writes "here" only when it changed or is getting old', array( Songpress_Sessions::here_due( 100, '', 103, '' ), Songpress_Sessions::here_due( 100, '', 108, '' ), Songpress_Sessions::here_due( 100, '', 101, 'chat' ) ), array( false, true, true ) );
Songpress_Sessions::archive( $lid );
check( 'an archived session keeps everything', array( (bool) Songpress_Sessions::get( $lid )->archived_at, Songpress_Sessions::get( $lid )->lyrics ), array( true, 'hey' ) );
Songpress_Sessions::archive( $lid, null );
check( 'an archived session comes back', Songpress_Sessions::get( $lid )->archived_at, null );
require_once __DIR__ . '/../includes/class-phoneedit.php';
$pe_o = array( 'lyrics' => md5( 'a' ), 'chords_lyrics' => md5( '' ), 'chordpro' => md5( '' ), 'notes' => md5( 'n' ) );
check( 'phone edit saves only what you changed', Songpress_PhoneEdit::plan( $pe_o, array( 'lyrics' => 'b', 'chords_lyrics' => '', 'chordpro' => '', 'notes' => 'n' ), array( 'lyrics' => 'a', 'chords_lyrics' => '', 'chordpro' => '', 'notes' => 'n2' ) ), array( array( 'lyrics' => 'b' ), array() ) );
check( 'phone edit sees a clash when both changed a field', Songpress_PhoneEdit::plan( $pe_o, array( 'lyrics' => 'b', 'notes' => 'n' ), array( 'lyrics' => 'c', 'notes' => 'n' ) ), array( array( 'lyrics' => 'b' ), array( 'lyrics' ) ) );
require_once __DIR__ . '/../includes/class-lyricversions.php';
$lv_id = (int) $wpdb->get_var( 'SELECT id FROM wp_songpress_songs ORDER BY id LIMIT 1' );
$wpdb->update( 'wp_songpress_songs', array( 'lyrics' => 'first words' ), array( 'id' => $lv_id ) );
Songpress_Songs::update( $lv_id, array( 'lyrics' => 'second words' ) );
Songpress_Songs::update( $lv_id, array( 'lyrics' => 'second words, fixed' ) );
check( 'lyric versions: the words before, then one copy per sitting', array_map( function ( $v ) { return $v['body']; }, Songpress_LyricVersions::of( $lv_id ) ), array( 'second words, fixed', 'first words' ) );
check( 'lyric versions: a different person, or later, makes a new copy', array( Songpress_LyricVersions::merges( (object) array( 'user_id' => 2, 'saved_at' => gmdate( 'Y-m-d H:i:s' ) ), 1, time() ), Songpress_LyricVersions::merges( (object) array( 'user_id' => 1, 'saved_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ), 1, time() ), Songpress_LyricVersions::merges( (object) array( 'user_id' => 1, 'saved_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), 1, time() ) ), array( false, false, true ) );
require_once __DIR__ . '/../includes/class-search.php';
check( 'search splits words', Songpress_Search::words( '  river   cold ' ), array( 'river', 'cold' ) );
require_once __DIR__ . '/../includes/class-shareplays.php';
check( 'share plays tell the writers with a login, not the listener', Songpress_SharePlays::recipients( array( (object) array( 'user_id' => 3, 'role' => 'writer' ), (object) array( 'user_id' => 4, 'role' => 'performer' ), (object) array( 'user_id' => 0, 'role' => 'writer' ), (object) array( 'user_id' => 5, 'role' => 'writer' ), (object) array( 'user_id' => 3, 'role' => 'writer' ) ), 5 ), array( 3 ) );
check( 'search shows text around the word', Songpress_Search::snippet( 'Walked along the river with cold water running', array( 'running' ), 20 ), '…ong the river with c…' );

// Notes: serial links, key/tempo/authors
check( 'serials in a note', Songpress_Journal::serials_in( 'worked on ^0378-00 and #0258-01, ^0378 again, #12' ), array( '0378', '0258-01' ) );
check( 'a note naming one song links to it, several or none do not', array( Songpress_Journal::sole_song( 'see ^0378', array( '0378' => 5 ) ), Songpress_Journal::sole_song( '^0378 ^0258-01', array( '0378' => 5, '0258-01' => 6 ) ), Songpress_Journal::sole_song( 'nothing', array( '0378' => 5 ) ) ), array( 5, 0, 0 ) );

// Lyric process: ChordPro, chords and lyrics, lyrics
$cpx = "{title: T}\n{start_of_verse}\n[G]Walking down to the [D]water\n{end_of_verse}\n{start_of_chorus}\n[C]Harbor lights\n{end_of_chorus}";
check( 'chordpro steps down to chords over words', Songpress_ChordPro::to_chords_lyrics( $cpx ), "T\n[Verse]\nG                   D\nWalking down to the water\n[Chorus]\nC\nHarbor lights" );
check( 'chordpro steps down to plain lyrics', Songpress_ChordPro::to_lyrics( $cpx ), "Walking down to the water\n\nHarbor lights" );
check( 'chords over words steps down to lyrics', Songpress_ChordPro::chords_lyrics_to_lyrics( "[Verse]\nG     D\nWalking down\n\nAm\nOh well" ), "Walking down\n\nOh well" );
$lv = Songpress_Songs::lyric_levels( (object) array( 'chordpro' => $cpx, 'chords_lyrics' => '', 'lyrics' => '' ) );
check( 'only ChordPro: lower levels fall back to it', array( $lv['chords_lyrics'][1], $lv['lyrics'][1], $lv['lyrics'][0] ), array( 'chordpro', 'chordpro', "Walking down to the water\n\nHarbor lights" ) );
$lv2 = Songpress_Songs::lyric_levels( (object) array( 'chordpro' => '', 'chords_lyrics' => "G\nHello there", 'lyrics' => '' ) );
check( 'chords and lyrics: lyrics fall back to it, ChordPro stays empty', array( $lv2['lyrics'][0], $lv2['lyrics'][1], $lv2['chordpro'][1] ), array( 'Hello there', 'chords_lyrics', '' ) );
$lv3 = Songpress_Songs::lyric_levels( (object) array( 'chordpro' => $cpx, 'chords_lyrics' => '', 'lyrics' => 'my own words' ) );
check( 'a level that was typed is kept', array( $lv3['lyrics'][0], $lv3['lyrics'][1] ), array( 'my own words', 'own' ) );
check( 'nothing at all', Songpress_Songs::lyric_levels( (object) array( 'chordpro' => '', 'chords_lyrics' => '', 'lyrics' => '' ) )['lyrics'], array( '', '' ) );

// Note files
$bn = Songpress_Journal::parse_note_file( 'wine.bear', "# Wine and Bread\nAdam Page\nG | 90bpm | 8/04/2007\n\nVerse 1\nyou said this wine" );
check( 'bear note parsed', array( $bn['title'], $bn['authors'], $bn['song_key'], $bn['tempo'], $bn['date'], $bn['notes'] ), array( 'Wine and Bread', 'Adam Page', 'G', '90bpm', '2007-08-04', "\nVerse 1\nyou said this wine" ) );
$fm = Songpress_Journal::parse_note_file( 'x.md', "---\ntitle: Idea\ndate: 2026-01-02\nkind: idea\npinned: true\nkey: Am\ntempo: 100\n---\nhello ^0378" );
check( 'front matter note parsed', array( $fm['title'], $fm['date'], $fm['kind'], $fm['pinned'], $fm['song_key'], $fm['notes'] ), array( 'Idea', '2026-01-02', 'idea', 1, 'Am', 'hello ^0378' ) );
$pl = Songpress_Journal::parse_note_file( 'My Thought.txt', "# Heading\nbody here" );
$pl2 = Songpress_Journal::parse_note_file( 'My Thought.txt', "just words" );
check( 'plain notes take the heading or the file name', array( $pl['title'], $pl['notes'], $pl2['title'], $pl2['notes'] ), array( 'Heading', 'body here', 'My Thought', 'just words' ) );
check( 'adding a note once, then again', array( Songpress_Journal::add_note( $bn, 'file:t1' ), Songpress_Journal::add_note( $bn, 'file:t1' ) ), array( true, false ) );
$row = $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_journal WHERE source_key='file:t1'" );
check( 'bear note stored with key, tempo, authors', array( $row->log_date, $row->song_key, $row->tempo, $row->authors ), array( '2007-08-04', 'G', '90bpm', 'Adam Page' ) );
$md = Songpress_Journal::note_to_md( $row );
$back = Songpress_Journal::parse_note_file( 'a.md', $md );
check( 'md export round-trips', array( $back['title'], $back['date'], $back['song_key'], $back['tempo'], $back['authors'] ), array( 'Wine and Bread', '2007-08-04', 'G', '90bpm', 'Adam Page' ) );

$bear = Songpress_Journal::note_to_bear( $row );
$bb = Songpress_Journal::parse_note_file( 'a.bear', $bear );
check( 'bear export round-trips', array( $bb['title'], $bb['authors'], $bb['song_key'], $bb['tempo'], $bb['date'] ), array( 'Wine and Bread', 'Adam Page', 'G', '90bpm', '2007-08-04' ) );
$nb = $row; $nb->authors = ''; $nb->song_key = ''; $nb->tempo = '';
$bb2 = Songpress_Journal::parse_note_file( 'b.bear', Songpress_Journal::note_to_bear( $nb ) );
check( 'bear export without authors still reads back as bear', array( $bb2['title'], $bb2['date'], trim( $bb2['notes'] ) ), array( 'Wine and Bread', '2007-08-04', trim( $row->notes ) ) );

// Notes screen actions
$r1 = Songpress_Journal::ajax_op( array( 'op' => 'save', 'title' => 'Screen note', 'notes' => "hello #idea\nand ^0378", 'log_date' => '2026-05-06', 'song_key' => 'D', 'tempo' => '88', 'authors' => 'Adam Page', 'created_at' => '2026-05-06T10:30', 'kind' => 'note' ) );
check( 'notes screen: save new', array( $r1['ok'], $r1['note']['title'], $r1['note']['key'], $r1['note']['created'], $r1['note']['date'] ), array( true, 'Screen note', 'D', '2026-05-06', '2026-05-06' ) );
$nid = $r1['note']['id'];
$r2 = Songpress_Journal::ajax_op( array( 'op' => 'save', 'entry_id' => $nid, 'title' => 'Screen note 2', 'notes' => 'changed', 'log_date' => '2026-05-07' ) );
check( 'notes screen: save existing', array( $r2['note']['id'], $r2['note']['title'], $r2['note']['date'] ), array( $nid, 'Screen note 2', '2026-05-07' ) );
check( 'notes screen: empty save refused', Songpress_Journal::ajax_op( array( 'op' => 'save' ) )['ok'], false );
check( 'notes screen: pin then archive', array( Songpress_Journal::ajax_op( array( 'op' => 'flag', 'entry_id' => $nid, 'flag' => 'pinned' ) )['note']['pinned'], Songpress_Journal::ajax_op( array( 'op' => 'flag', 'entry_id' => $nid, 'flag' => 'archived' ) )['note']['archived'] ), array( 1, 1 ) );
check( 'notes screen: unknown action', Songpress_Journal::ajax_op( array( 'op' => 'zzz' ) )['ok'], false );
check( 'notes screen: delete', array( Songpress_Journal::ajax_op( array( 'op' => 'delete', 'entry_id' => $nid ) )['deleted'], $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'journal' ) . ' WHERE id = ' . (int) $nid ) ), array( $nid, 0 ) );

// Activity log
check( 'audit: known action', Songpress_Audit::classify( 'songpress_session_save' ), array( 'sessions', 'Saved a session' ) );
check( 'audit: money action by prefix', Songpress_Audit::classify( 'songpress_money_import' ), array( 'money', 'Import' ) );
check( 'audit: payment actions log themselves, not as plain entries', array( Songpress_Audit::classify( 'songpress_money_payment' ), Songpress_Audit::classify( 'songpress_money_payment_update' ), Songpress_Audit::classify( 'songpress_money_expense_add' ) ), array( null, null, null ) );
$wpdb->insert( Songpress_Install::table( 'audit' ), array( 'user_id' => 0, 'area' => 'other', 'action' => 'Old', 'created_at' => '2001-01-01 00:00:00' ) );
$wpdb->insert( Songpress_Install::table( 'usage' ), array( 'created_at' => '2001-01-01 00:00:00', 'kind' => 'play' ) );
$audit_before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'audit' ) );
check( 'logs: forever keeps everything', array( Songpress_Audit::cutoff( 0, time() ), Songpress_Audit::trim( 0 ) ), array( '', 0 ) );
check( 'logs: a year cuts a year back', Songpress_Audit::cutoff( 12, strtotime( '2026-12-13 00:00:00 UTC' ) ), '2025-12-13 00:00:00' );
check( 'logs: trimming removes only old entries', array( Songpress_Audit::trim( 240 ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'audit' ) ) ), array( 2, $audit_before - 1 ) );
// bands: the payee gets the band's DistroKid money less what its performers were given
$bs = Songpress_Songs::create( array( 'title' => 'Band Song', 'artist' => 'Test Band' ), 1 );
Songpress_Songs::replace_credits( $bs, array( array( 'role' => 'performer', 'name' => 'Lead Singer', 'share' => '25' ), array( 'role' => 'performer', 'name' => 'Drummer', 'share' => '' ) ) );
$wpdb->insert( 'wp_songpress_earnings', array( 'song_id' => $bs, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 100 ) );
Songpress_Profiles::upsert( 'band', 'Test Band', array( 'payee' => 'Pat Payee' ) );
// bands and artists are one list: each is created from the other, matched by name
Songpress_Profiles::upsert( 'band', 'Sync Only Band', array() );
Songpress_Artists::save( 0, 'Sync Only Artist', array() );
Songpress_Artists::resync();
$names_a = array_map( function ( $r ) { return $r->name; }, Songpress_Artists::all() );
check( 'a band gets an artist record', in_array( 'Sync Only Band', $names_a, true ), true );
check( 'an artist gets a band page', (bool) Songpress_Profiles::find( 'Sync Only Artist', 'band' ), true );
$before = count( Songpress_Artists::all() );
Songpress_Artists::resync();
check( 'matching again adds nothing', count( Songpress_Artists::all() ), $before );
check( 'before performers are given anything the band has it all', round( Songpress_Money::band_rows()[0]->total ?? -1, 2 ), 100.0 );
Songpress_Uploads::rebuild_song_dk( $bs );
$br = Songpress_Money::band_rows( Songpress_Money::person_key( 'Pat Payee' ) );
check( 'band payee gets earnings less performer shares (25% + default 25%)', array( count( $br ), round( $br[0]->total, 2 ) ), array( 1, 50.0 ) );
$bd = Songpress_Money::band_detail();
check( 'band detail shows earned, performers and what is left', array( round( $bd['test band']['rows']['2026-Q1']['gross'], 2 ), round( $bd['test band']['rows']['2026-Q1']['performers'], 2 ), round( $bd['test band']['rows']['2026-Q1']['net'], 2 ) ), array( 100.0, 50.0, 50.0 ) );
if ( ! function_exists( '_n' ) ) { function _n( $a, $b, $n ) { return 1 === (int) $n ? $a : $b; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field() { return ''; } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return '/wp-admin/' . $p; } }
$bh = new ReflectionMethod( 'Songpress_Money', 'bands_html' ); $bh->setAccessible( true );
check( 'bands section shows the band, its payee box and the quarter', array( false !== strpos( $bh->invoke( null ), 'Pays to' ), false !== strpos( $bh->invoke( null ), '2026-Q1' ), false !== strpos( $bh->invoke( null ), 'Pat Payee' ) ), array( true, true, true ) );
// earnings tool: rules change the numbers, and a saved share redoes the song
$GLOBALS['opts'][ Songpress_Money::RULES_OPT ] = array( 'performer_default' => 10, 'band_less_performers' => 1 );
check( 'rules read back', Songpress_Money::rules(), array( 'performer_default' => 10.0, 'band_less_performers' => true ) );
check( 'a new default leaves money already worked out as it is, for the band too', round( Songpress_Money::band_rows()[0]->total ?? -1, 2 ), 50.0 );
$tr = Songpress_Earnings::trace( 'leadsinger' );
check( 'trace shows statement, credit and total for a DistroKid line', array( count( $tr['lines'] ), round( $tr['lines'][0]['statement'], 2 ), $tr['lines'][0]['total'], (float) $tr['lines'][0]['credit']['share'] ), array( 1, 100.0, 25.0, 25.0 ) );
$wpdb->query( "UPDATE wp_songpress_credits SET share = 40 WHERE song_id = $bs AND name = 'Lead Singer'" );
$redone = Songpress_Uploads::rebuild_song_dk( $bs );
$ls = $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_person_earnings WHERE person_key = 'leadsinger' AND song_id = $bs AND src = 'distrokid'" );
$dr = $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_person_earnings WHERE person_key = 'drummer' AND song_id = $bs AND src = 'distrokid'" );
check( 'a saved share works the song out again (40% and the 10% default)', array( $redone, round( (float) $ls, 2 ), round( (float) $dr, 2 ) ), array( 1, 40.0, 10.0 ) );
check( 'band money follows what the performers were given (100 less 40 and 10)', round( Songpress_Money::band_rows()[0]->total ?? -1, 2 ), 50.0 );
$GLOBALS['opts'][ Songpress_Money::RULES_OPT ] = array( 'performer_default' => 25, 'band_less_performers' => 0 );
check( 'with the band rule off the payee gets it all', round( Songpress_Money::band_detail()['test band']['rows']['2026-Q1']['net'], 2 ), 100.0 );
unset( $GLOBALS['opts'][ Songpress_Money::RULES_OPT ] );
$_GET['who'] = 'Lead Singer';
$er = Songpress_Earnings::render();
check( 'earnings screen shows rules, recalculate and the person trace with a share box', array( false !== strpos( $er, 'Performer share when a song' ), false !== strpos( $er, 'Recalculate DistroKid splits' ), false !== strpos( $er, 'Band Song' ), false !== strpos( $er, 'name="share"' ) ), array( true, true, true, true ) );
unset( $_GET['who'] );
Songpress_Profiles::upsert( 'band', 'Test Band', array( 'payee' => '' ) );
check( 'clearing the payee stops the band money', Songpress_Money::band_rows(), array() );
// links and old accounts
check( 'link packs and unpacks', array( Songpress_Access::unpack( Songpress_Access::pack( 12, 'abcdefghijklmnopqrstuvwxyz012345' ) ), Songpress_Access::unpack( 'nonsense' ), Songpress_Access::unpack( '5.short' ) ), array( array( 12, 'abcdefghijklmnopqrstuvwxyz012345' ), null, null ) );
$rec = array( 'hash' => hash( 'sha256', 'tok' ), 'exp' => 1000 );
check( 'a link works before it lapses, once the token matches', array( Songpress_Access::accepts( $rec, 'tok', 999 ), Songpress_Access::accepts( $rec, 'tok', 1001 ), Songpress_Access::accepts( $rec, 'bad', 999 ), Songpress_Access::accepts( '', 'tok', 999 ) ), array( true, false, false, false ) );
check( 'chosen passwords are checked', array( Songpress_Access::check_password( 'short', 'short' ) !== '', Songpress_Access::check_password( 'longenough1', 'different11' ) !== '', Songpress_Access::check_password( 'longenough1', 'longenough1' ) ), array( true, true, '' ) );
$old = array(
	array( 'username' => 'abby.russ', 'email' => 'a@x.com', 'display_name' => 'Abby Russ', 'pass_hash' => '$2y$10$abc', 'role' => 'contributor', 'person_name' => 'Abby Russ', 'active' => 1 ),
	array( 'username' => 'sam.new', 'email' => '', 'display_name' => 'Sam New', 'pass_hash' => '$2y$10$def', 'role' => 'member', 'person_name' => '', 'active' => 1 ),
	array( 'username' => 'old.gone', 'email' => '', 'display_name' => 'Old Gone', 'pass_hash' => '', 'role' => 'member', 'person_name' => '', 'active' => 0 ),
	array( 'username' => 'has.class', 'email' => '', 'display_name' => 'Has Class', 'pass_hash' => '', 'role' => 'editor', 'person_name' => '', 'active' => 1 ),
);
$pl = Songpress_Access::plan_accounts( $old, array( 'abby.russ' => array( 7, false ), 'has.class' => array( 9, true ) ) );
check( 'old accounts: give a class, create the missing, skip classed, drop inactive', array_map( function ( $p ) { return $p['login'] . ':' . $p['action'] . ':' . $p['class']; }, $pl ), array( 'abby.russ:class:writer', 'sam.new:create:viewer', 'has.class:skip:writer' ) );
// notifications: signing key, token and the notice list
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
$vk = Songpress_Push::keys();
$pubraw = base64_decode( strtr( $vk['pub'], '-_', '+/' ) );
check( 'push key is a 65 byte uncompressed point', array( strlen( $pubraw ), ord( $pubraw[0] ) ), array( 65, 4 ) );
check( 'push key is made once', Songpress_Push::keys()['pub'], $vk['pub'] );
$jw = explode( '.', Songpress_Push::jwt( 'https://web.push.apple.com/abc123' ) );
$claims = json_decode( base64_decode( strtr( $jw[1], '-_', '+/' ) ), true );
$sig = base64_decode( strtr( $jw[2], '-_', '+/' ) );
$toint = function ( $x ) { $x = ltrim( $x, "\x00" ); if ( ord( $x[0] ) & 0x80 ) { $x = "\x00" . $x; } return "\x02" . chr( strlen( $x ) ) . $x; };
$der = "\x30" . chr( strlen( $toint( substr( $sig, 0, 32 ) ) . $toint( substr( $sig, 32 ) ) ) ) . $toint( substr( $sig, 0, 32 ) ) . $toint( substr( $sig, 32 ) );
check( 'push token: three parts, right audience, 64 byte signature that verifies', array( count( $jw ), $claims['aud'], strlen( $sig ), openssl_verify( $jw[0] . '.' . $jw[1], $der, openssl_pkey_get_details( openssl_pkey_get_private( $vk['pem'] ) )['key'], OPENSSL_ALGO_SHA256 ) ), array( 3, 'https://web.push.apple.com', 64, 1 ) );
$nl = array();
for ( $i = 1; $i <= 25; $i++ ) { $nl = Songpress_Push::notice_add( $nl, array( 'id' => "n$i", 'seen' => $i < 24 ? 1 : 0 ) ); }
check( 'notice list keeps the last 20 and hands out the oldest unseen', array( count( $nl ), Songpress_Push::notice_next( $nl )[1]['id'], Songpress_Push::notice_next( array( array( 'seen' => 1 ) ) ) ), array( 20, 'n24', null ) );
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
check( 'password requests: recent ones only, newest first', Songpress_Access::asks_pending( array( 1 => 1000, 2 => 5000000, 3 => 5000100 ), 5000200 ), array( 3 => 5000100, 2 => 5000000 ) );
check( 'alert admin actions log themselves', array( Songpress_Audit::classify( 'songpress_push_alerts' ), Songpress_Audit::classify( 'songpress_push_test' ) ), array( null, null ) );
check( 'audit: unknown songpress action', Songpress_Audit::classify( 'songpress_zip_zap' ), array( 'other', 'Zip zap' ) );
check( 'audit: ajax and foreign actions skipped', array( Songpress_Audit::classify( 'songpress_journal_ajax' ), Songpress_Audit::classify( 'save-post' ) ), array( null, null ) );
check( 'audit: only identifying fields kept', Songpress_Audit::pick( array( 'title' => 'T', 'password' => 'x', 'pass1' => 'y', 'entry_id' => '4', 'empty' => '' ) ), array( 'entry_id' => '4', 'title' => 'T' ) );
check( 'audit: detail read back', Songpress_Audit::describe_detail( '{"entry_id":"4","title":["a","b"]}' ), 'entry_id: 4 · title: a → b' );
$before = Songpress_Audit::rows( '', 0, '', 1 )['total'];
Songpress_Audit::log( 'people', 'Renamed', 'Zed', array( 'login' => 'zed' ), 7 );
$ar = Songpress_Audit::rows( 'people', 7, 'Zed', 1 );
check( 'audit: log then find by area, user and search', array( $ar['total'], $ar['rows'][0]->action, (int) $ar['rows'][0]->user_id ), array( 1, 'Renamed', 7 ) );
check( 'audit: total grew by one', Songpress_Audit::rows( '', 0, '', 1 )['total'], $before + 1 );
$an = Songpress_Audit::rows( 'notes', 0, '', 1 );
check( 'audit: note actions from the Notes screen were recorded', $an['total'] >= 4, true );

// Labels in the export, search and sort
$lb = Songpress_Songs::create( array( 'title' => 'Label Test Song', 'status' => 'writing', 'lyrics' => 'la' ), 1 );
Songpress_Songs::replace_credits( $lb, array( array( 'role' => 'writer', 'name' => 'Lab Writer', 'share' => '100' ), array( 'role' => 'label', 'name' => 'Zebra Sound Co', 'share' => '' ) ) );
$lh = Songpress_Songs::export_header();
$lr = Songpress_Songs::export_row( Songpress_Songs::get( $lb ) );
check( 'export has a labels column after publishers', array( $lh[ array_search( 'labels', $lh ) - 1 ], $lr[ array_search( 'labels', $lh ) ] ), array( 'publishers', 'Zebra Sound Co' ) );
check( 'export columns still match', count( $lr ), count( $lh ) );
$ls = Songpress_Songs::query( array( 'search' => 'Zebra Sou', 'archived' => 'any' ) );
check( 'search finds songs by label', array_map( function ( $r ) { return (int) $r->id; }, $ls['rows'] ), array( $lb ) );
$lo = Songpress_Songs::query( array( 'order' => 'label', 'dir' => 'desc', 'archived' => 'any', 'per_page' => 100 ) );
check( 'sort by label puts the labelled song first when descending', (int) $lo['rows'][0]->id, $lb );

// Old song fields that now have a home
$of = Songpress_Songs::create( array( 'title' => 'Old Fields Song', 'status' => 'writing', 'lyrics' => 'la', 'style' => 'Typed style' ), 1 );
$wpdb->update( 'wp_songpress_songs', array( 'legacy_id' => 9001 ), array( 'id' => $of ) );
check( 'backfill fills blanks only', array( Songpress_Songs::fill_blank( 9001, array( 'style' => 'Folk', 'themes' => 'home', 'production_date' => '2026-04-07', 'format' => '' ) ), Songpress_Songs::get( $of )->style, Songpress_Songs::get( $of )->themes, Songpress_Songs::get( $of )->production_date ), array( 1, 'Typed style', 'home', '2026-04-07' ) );
check( 'backfill twice changes nothing', Songpress_Songs::fill_blank( 9001, array( 'style' => 'Folk', 'themes' => 'home', 'production_date' => '2026-04-07' ) ), 0 );
Songpress_Songs::update( $of, array( 'ai_prompt' => "line one\nline two", 'copyright_date' => '2019-05-05' ) );
check( 'prompt keeps its line breaks', Songpress_Songs::get( $of )->ai_prompt, "line one\nline two" );
$ov = Songpress_Songs::create_version( $of, 1 );
check( 'new version keeps copyright but starts without its own style and production date', array( Songpress_Songs::get( $ov )->style, Songpress_Songs::get( $ov )->copyright_date, Songpress_Songs::get( $ov )->production_date ), array( '', '2019-05-05', '' ) );
$ro = Songpress_Songs::create( array( 'title' => 'Rule Song', 'status' => 'writing', 'style' => 'S', 'tempo' => '120', 'notes' => 'n', 'lyrics' => 'x' ), 1 );
$rv = Songpress_Songs::create_version( $ro, 1 );
Songpress_Songs::set_unique( $rv, true );
Songpress_Songs::update( $rv, array( 'style' => 'S', 'tempo' => '99', 'notes' => 'n' ) );
$rn = Songpress_Songs::apply_version_rules();
$rg = Songpress_Songs::get( $rv );
check( 'catch-up clears untouched copies, keeps edits and shared fields', array( $rn >= 1, $rg->style, $rg->tempo, $rg->notes, $rg->lyrics, Songpress_Songs::get( $ro )->style ), array( true, '', '99', '', 'x', 'S' ) );
check( 'catch-up twice changes nothing', Songpress_Songs::apply_version_rules(), 0 );
$sa = Songpress_Songs::create( array( 'title' => 'Sync Song', 'status' => 'writing', 'lyrics' => 'one', 'themes' => 'a', 'tempo' => '100' ), 1 );
Songpress_Songs::replace_credits( $sa, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 100 ), array( 'role' => 'performer', 'name' => 'Pat' ) ) );
$sb = Songpress_Songs::create_version( $sa, 1 );
Songpress_Songs::replace_credits( $sb, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 100 ), array( 'role' => 'performer', 'name' => 'Vee' ) ) );
Songpress_Songs::set_unique( $sb, true );
Songpress_Songs::update( $sb, array( 'tempo' => '77' ) );
Songpress_Songs::update( $sa, array( 'title' => 'Sync Song II', 'lyrics' => 'two' ) );
Songpress_Songs::replace_credits( $sa, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 60 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 40 ), array( 'role' => 'label', 'name' => 'Lab' ) ) );
$sn = Songpress_Songs::sync_shared( $sa );
$sg = Songpress_Songs::get( $sb );
$sw = array(); $sp = array();
foreach ( Songpress_Songs::credits( $sb ) as $c ) { if ( 'performer' === $c->role ) { $sp[] = $c->name; } else { $sw[] = $c->role . ':' . $c->name; } }
sort( $sw );
check( 'a version ticked Unique keeps the tempo changed on it; its words, writers, title and label follow until they are changed there', array( $sn, (int) $sg->own_writers, $sg->title, $sg->lyrics, $sg->tempo, $sw, $sp ), array( 1, 1, 'Sync Song II', 'two', '77', array( 'label:Lab', 'writer:Ann', 'writer:Bo' ), array( 'Vee' ) ) );
check( 'sync twice changes nothing', Songpress_Songs::sync_shared( $sa ), 0 );
// a change of shares works the money out again at once
$ra = Songpress_Songs::create( array( 'title' => 'Live Split', 'status' => 'released' ), 1 );
Songpress_Songs::replace_credits( $ra, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 50 ) ) );
put( 'earnings', array( 'song_id' => $ra, 'quarter' => '2026-Q1', 'src' => 'ascap', 'amount' => 100 ) );
Songpress_Songs::replace_credits( $ra, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 50 ), array( 'role' => 'label', 'name' => 'Lab' ) ) );
$lv = function ( $n ) use ( $ra ) { return (float) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT amount FROM wp_songpress_person_earnings WHERE song_id = %d AND person = %s AND src = 'ascap'", $ra, $n ) ); };
check( 'saving credits splits the money by the shares at once', array( $lv( 'Ann' ), $lv( 'Bo' ) ), array( 50.0, 50.0 ) );
Songpress_Songs::replace_credits( $ra, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 75 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 25 ) ) );
check( 'changing a writer share updates earnings at once', array( $lv( 'Ann' ), $lv( 'Bo' ) ), array( 75.0, 25.0 ) );
// a change on the original reaches the earnings booked to a release
$rb = Songpress_Songs::create_version( $ra, 1 );
put( 'earnings', array( 'song_id' => $rb, 'quarter' => '2026-Q1', 'src' => 'mlc', 'amount' => 200 ) );
Songpress_Songs::replace_credits( $ra, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 90 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 10 ) ) );
Songpress_Songs::sync_shared( $ra );
$lw = function ( $n ) use ( $rb ) { return (float) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT amount FROM wp_songpress_person_earnings WHERE song_id = %d AND person = %s AND src = 'mlc'", $rb, $n ) ); };
check( 'a change on the original updates earnings booked to its release', array( $lw( 'Ann' ), $lw( 'Bo' ) ), array( 180.0, 20.0 ) );
// a share of 0 removes the person's money at once
$rc = Songpress_Songs::create( array( 'title' => 'Zero Share', 'status' => 'released' ), 1 );
Songpress_Songs::replace_credits( $rc, array( array( 'role' => 'performer', 'name' => 'Zed', 'share' => 25 ) ) );
put( 'earnings', array( 'song_id' => $rc, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 10 ) );
Songpress_Songs::replace_credits( $rc, array( array( 'role' => 'performer', 'name' => 'Zed', 'share' => 30 ) ) );
$zc = function () use ( $rc ) { return (float) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COALESCE(SUM(amount),0) FROM wp_songpress_person_earnings WHERE song_id = %d AND person = 'Zed'", $rc ) ); };
check( 'a performer share changed to 30 gives 3.00', $zc(), 3.0 );
Songpress_Songs::replace_credits( $rc, array( array( 'role' => 'performer', 'name' => 'Zed', 'share' => 0 ) ) );
check( 'a share of 0 removes the earnings at once', $zc(), 0.0 );
$sc = Songpress_Songs::create_version( $sa, 1 );
Songpress_Songs::update( $sb, array( 'story' => 'from version', 'lyrics' => 'version words' ) );
Songpress_Songs::replace_credits( $sb, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Cy', 'share' => 50 ), array( 'role' => 'label', 'name' => 'Lab' ), array( 'role' => 'performer', 'name' => 'Vee' ) ) );
check( 'editing a version passes nothing on', Songpress_Songs::sync_shared( $sb ), 0 );
$wn = function ( $id ) { return implode( ',', array_map( function ( $c ) { return $c->name . ' ' . (float) $c->share; }, array_values( array_filter( Songpress_Songs::credits( $id ), function ( $c ) { return 'writer' === $c->role; } ) ) ) ); };
check( 'a version\'s edits reach neither the original nor the other versions', array( (string) Songpress_Songs::get( $sa )->story, Songpress_Songs::get( $sa )->lyrics, Songpress_Songs::get( $sc )->lyrics, $wn( $sa ), $wn( $sc ) ), array( '', 'two', 'two', 'Ann 60,Bo 40', 'Ann 60,Bo 40' ) );
Songpress_Songs::update( $sa, array( 'lyrics' => 'three', 'themes' => 'b' ) );
Songpress_Songs::replace_credits( $sa, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => 70 ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => 30 ), array( 'role' => 'label', 'name' => 'Lab' ) ) );
Songpress_Songs::sync_shared( $sa );
check( 'a change on the original reaches the versions that still followed it, and a Unique version keeps what was changed on it', array( Songpress_Songs::get( $sb )->lyrics, Songpress_Songs::get( $sb )->themes, $wn( $sb ), Songpress_Songs::get( $sc )->lyrics, Songpress_Songs::get( $sc )->themes, $wn( $sc ) ), array( 'version words', 'b', 'Ann 50,Cy 50', 'three', 'b', 'Ann 70,Bo 30' ) );
$da = Songpress_Songs::create( array( 'title' => 'Code Song', 'status' => 'writing' ), 1 );
$db_ = Songpress_Songs::create_version( $da, 1 );
Songpress_Songs::replace_identifiers( $db_, array( array( 'kind' => 'distrokid', 'value' => 'DK9' ), array( 'kind' => 'isrc', 'value' => 'US9' ) ), 1 );
Songpress_Songs::replace_identifiers( $da, array( array( 'kind' => 'ascap', 'value' => 'A1' ), array( 'kind' => 'distrokid', 'value' => 'ROOTDK' ), array( 'kind' => 'upc', 'value' => 'U1' ) ), 0 );
Songpress_Songs::sync_shared( $da );
$dkv = array(); foreach ( Songpress_Songs::identifiers( $db_ ) as $i ) { $dkv[ $i->kind ] = $i->value; } ksort( $dkv );
check( 'ASCAP is shared; DistroKid, UPC and ISRC stay on the version and are dropped from the original', array( wp_ids( $da ), $dkv ), array( array( 'ascap' ), array( 'ascap' => 'A1', 'distrokid' => 'DK9', 'isrc' => 'US9' ) ) );
$ta = Songpress_Songs::create( array( 'title' => 'Root Name', 'status' => 'writing' ), 1 );
$tb = Songpress_Songs::create_version( $ta, 1 );
$tc = Songpress_Songs::create_version( $ta, 1 );
$wpdb->update( 'wp_songpress_songs', array( 'title' => 'Root Name (Acoustic)' ), array( 'id' => $tb ) ); // as versions were once saved
$wpdb->update( 'wp_songpress_songs', array( 'title' => 'Other', 'release_title' => 'Kept Release' ), array( 'id' => $tc ) );
$tn = Songpress_Songs::unify_titles();
check( 'versions take the original title; their own name moves to the release title when empty', array( $tn >= 2, Songpress_Songs::get( $tb )->title, Songpress_Songs::get( $tb )->release_title, Songpress_Songs::get( $tc )->title, Songpress_Songs::get( $tc )->release_title ), array( true, 'Root Name', 'Root Name (Acoustic)', 'Root Name', 'Kept Release' ) );
check( 'unify twice changes nothing', Songpress_Songs::unify_titles(), 0 );
$oh = Songpress_Songs::export_header(); $or = Songpress_Songs::export_row( Songpress_Songs::get( $of ) );
check( 'export has the extra fields', array( $or[ array_search( 'themes', $oh ) ], $or[ array_search( 'copyright_date', $oh ) ], count( $or ) === count( $oh ) ), array( 'home', '2019-05-05', true ) );

// Statuses and genres come from the built-in options and from what works carry. There is no Lists screen.
check( 'statuses are the built-in list with the old editor options', array_keys( Songpress_Songs::statuses() ), array( 'idea', 'writing', 'finished', 'recorded', 'released', 'retired', 'starter', 'scrapped', 'scratch', 'studio_demo', 'demo', 'production', 'post_production', 'taken_down', 'outside' ) );
check( 'Pre-production is called Demo now, in any old spelling', array( Songpress_Songs::status_key_for( 'Pre-production' ), Songpress_Songs::status_key_for( 'Pre Production' ), Songpress_Songs::sanitize( array( 'stage' => 'pre-production' ) )['stage'], in_array( 'Demo', Songpress_Songs::STAGES, true ) ), array( 'demo', 'demo', 'Demo', true ) );
$cs  = Songpress_Songs::sanitize( array( 'status' => 'writing' ) );
$cs2 = Songpress_Songs::sanitize( array( 'status' => 'nonsense' ) );
check( 'an unknown status falls back to idea on save, a known one stays', array( $cs['status'], $cs2['status'] ), array( 'writing', 'idea' ) );
check( 'merge_options adds new values, ignores case repeats and blanks', Songpress_Songs::merge_options( array( 'Folk', 'Pop' ), array( 'folk', 'Surf Rock', '', 'surf rock', ' Ska ' ) ), array( 'Folk', 'Pop', 'Surf Rock', 'Ska' ) );
check( 'genres start as the old editor list', Songpress_Songs::genres(), Songpress_Songs::GENRES );
$gid = Songpress_Songs::update( $v3, array( 'genre' => 'Surf Rock' ) );
check( 'a genre typed on a work joins the list', in_array( 'Surf Rock', Songpress_Songs::genres(), true ), true );
Songpress_Songs::update( $v3, array( 'genre' => '' ) );
check( 'it leaves the list when no work has it', in_array( 'Surf Rock', Songpress_Songs::genres(), true ), false );

// Registration start dates
$rf = Songpress_Songs::get( $of )->family_id;
$u0 = Songpress_Registrations::undated_count();
Songpress_Registrations::mark( $rf, 'mlc', true, '2026-01-05', '', '' );
$wpdb->insert( 'wp_songpress_registrations', array( 'family_id' => $rf, 'society' => 'ascap', 'in_progress' => 1, 'started_on' => null, 'reference' => '', 'note' => '', 'updated_at' => '2026-01-01 00:00:00', 'updated_by' => 0 ) );
check( 'one more undated in-progress registration counted', Songpress_Registrations::undated_count(), $u0 + 1 );
check( 'bad date changes nothing', array( Songpress_Registrations::date_undated( 'soon' ), Songpress_Registrations::undated_count() ), array( 0, $u0 + 1 ) );
check( 'dating undated fills it', array( Songpress_Registrations::date_undated( '2026-02-02' ), Songpress_Registrations::undated_count() ), array( $u0 + 1, 0 ) );
check( 'a date you entered is kept', $wpdb->get_var( "SELECT started_on FROM wp_songpress_registrations WHERE family_id = $rf AND society = 'mlc'" ), '2026-01-05' );

// Bear TextBundle
$fresh = clone $row; $fresh->authors = 'Adam Page'; $fresh->song_key = 'G'; $fresh->tempo = '90bpm';
$tb = Songpress_Journal::note_to_textbundle( $fresh );
$ti = json_decode( $tb['info'], true );
check( 'textbundle info.json', array( $ti['version'], $ti['type'] ), array( 2, 'net.daringfireball.markdown' ) );
$tbr = Songpress_Journal::parse_note_file( 'x.md', $tb['text'] );
check( 'textbundle text reads back', array( $tbr['title'], $tbr['authors'], $tbr['song_key'], $tbr['date'] ), array( 'Wine and Bread', 'Adam Page', 'G', '2007-08-04' ) );
$un = clone $row; $un->title = ''; $un->kind = 'day';
check( 'untitled note is named after its date', strtok( Songpress_Journal::note_to_textbundle( $un )['text'], "\n" ), '# Day 2007-08-04' );

// Backups and health
check( 'risky actions', array( Songpress_Backup::is_risky( 'songpress_statement' ), Songpress_Backup::is_risky( 'songpress_money_import' ), Songpress_Backup::is_risky( 'songpress_journal_save' ) ), array( true, true, false ) );
check( 'backup names are checked', array( Songpress_Backup::valid_name( 'backup-20261122-010203-before-x.json.gz' ), Songpress_Backup::valid_name( '../etc/passwd' ), Songpress_Backup::valid_name( 'backup-1.json.gz' ) ), array( true, false, false ) );
check( 'prune keeps the newest', Songpress_Backup::to_prune( array( 'backup-20260101-000000.json.gz', 'backup-20260301-000000.json.gz', 'backup-20260201-000000.json.gz' ), 2 ), array( 'backup-20260101-000000.json.gz' ) );
$bn = function ( $day, $i, $slug ) { return sprintf( 'backup-202612%02d-%06d-%s.json.gz', $day, $i, $slug ); };
$burst = array( $bn( 10, 1, 'before-statement' ), $bn( 12, 1, 'manual' ), $bn( 16, 1, 'before-corrections' ) );
for ( $i = 1; $i <= 20; $i++ ) { $burst[] = $bn( 17, $i, 'before-deleting-00' . sprintf( '%02d', $i ) ); }
$gone = Songpress_Backup::prune_plan( $burst );
check( 'prune: twenty deletes in a row keep the backups from before them', array( in_array( $bn( 16, 1, 'before-corrections' ), $gone, true ), in_array( $bn( 12, 1, 'manual' ), $gone, true ), in_array( $bn( 10, 1, 'before-statement' ), $gone, true ), count( $gone ), in_array( $bn( 17, 20, 'before-deleting-0020' ), $gone, true ) ), array( false, false, false, 8, false ) );
check( 'prune: only the last backup of an old day stays when the newest are kept', Songpress_Backup::prune_plan( array( $bn( 1, 1, 'manual' ), $bn( 1, 2, 'manual' ), $bn( 2, 1, 'manual' ) ), 1, 0, 7 ), array( $bn( 1, 1, 'manual' ) ) );
check( 'prune: days older than the window are not kept for their day', Songpress_Backup::prune_plan( array( $bn( 1, 1, 'manual' ), $bn( 20, 1, 'manual' ) ), 1, 0, 7 ), array( $bn( 1, 1, 'manual' ) ) );
check( 'backups before deletes are told apart', array( Songpress_Backup::is_delete_backup( 'backup-20261217-010203-before-deleting-0012-03.json.gz' ), Songpress_Backup::is_delete_backup( 'backup-20261217-010203-before-session-delete.json.gz' ), Songpress_Backup::is_delete_backup( 'backup-20261217-010203-before-statement.json.gz' ) ), array( true, true, false ) );
check( 'a backup before a delete names the work', array( Songpress_Backup::reason_for( 'songpress_delete', (object) array( 'serial' => '0012-03' ) ), Songpress_Backup::reason_for( 'songpress_money_pay_csv' ) ), array( 'before deleting 0012-03', 'before money pay csv' ) );
check( 'health sizes', array( Songpress_Health::bytes( '128M' ), Songpress_Health::bytes( '2G' ), Songpress_Health::bytes( '512k' ), Songpress_Health::bytes( '' ) ), array( 134217728, 2147483648, 524288, 0 ) );
check( 'health only keeps our own fatal errors', array( Songpress_Health::is_ours( array( 'type' => E_ERROR, 'file' => SONGPRESS_DIR . 'includes/x.php' ), SONGPRESS_DIR ), Songpress_Health::is_ours( array( 'type' => E_WARNING, 'file' => SONGPRESS_DIR . 'includes/x.php' ), SONGPRESS_DIR ), Songpress_Health::is_ours( array( 'type' => E_ERROR, 'file' => '/other/plugin.php' ), SONGPRESS_DIR ), Songpress_Health::is_ours( null, SONGPRESS_DIR ) ), array( true, false, false, false ) );
check( 'health: any fatal counts, warnings do not', array( Songpress_Health::is_fatal( array( 'type' => E_ERROR, 'file' => '/x/wp-includes/a.php' ) ), Songpress_Health::is_fatal( array( 'type' => E_WARNING, 'file' => 'a' ) ), Songpress_Health::is_fatal( null ) ), array( true, false, false ) );
check( 'health: knows a SongPress request', array( Songpress_Health::is_ours_request( array(), array( 'action' => 'songpress_upload' ), '/wp-admin/admin-ajax.php' ), Songpress_Health::is_ours_request( array( 'sp_page' => 'notes' ), array(), '/desktop/' ), Songpress_Health::is_ours_request( array( 'action' => 'heartbeat' ), array(), '/wp-admin/admin-ajax.php' ) ), array( true, true, false ) );
$songs_before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' );
$cred_before  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_credits' );
$null_before  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs WHERE share_token IS NULL' );
$bf = Songpress_Backup::snapshot( 'Test snapshot' );
check( 'a snapshot is written and listed', array( '' !== $bf, Songpress_Backup::all()[0]['file'] === $bf, Songpress_Backup::all()[0]['counts']['songs'] ), array( true, true, $songs_before ) );
$wpdb->query( 'DELETE FROM wp_songpress_songs' );
$wpdb->query( 'DELETE FROM wp_songpress_credits' );
$audit_before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_audit' );
$rr = Songpress_Backup::restore( $bf );
check( 'restore puts the songs and credits back', array( $rr[0], (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_credits' ) ), array( true, $songs_before, $cred_before ) );
check( 'restore keeps NULL as NULL', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs WHERE share_token IS NULL' ), $null_before );
check( 'restore saved how things were first, and the log grew', array( count( Songpress_Backup::all() ) >= 2, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_audit' ) > $audit_before ), array( true, true ) );
$bad = Songpress_Backup::dir() . '/backup-20200101-000000-old.json.gz';
file_put_contents( $bad, gzencode( json_encode( array( 'v' => 1, 'db' => '1', 'tables' => array( 'songs' => array( 'cols' => array(), 'rows' => array() ) ) ) ) ) );
check( 'a backup from another database version is refused', array( Songpress_Backup::restore( 'backup-20200101-000000-old.json.gz' )[0], (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ) ), array( false, $songs_before ) );
check( 'a missing backup is refused', Songpress_Backup::restore( 'backup-20200101-000001-none.json.gz' )[0], false );
// A backup reads big tables page by page from the last id seen (not with OFFSET, which made every delete wait about half a minute).
$sp_ids = function ( $file, $t ) {
	$ids = array();
	foreach ( gzfile( Songpress_Backup::dir() . '/' . $file ) as $line ) {
		$j = json_decode( $line, true );
		if ( isset( $j['t'], $j['cols'] ) ) {
			$cols[ $j['t'] ] = $j['cols'];
		} elseif ( isset( $j['t'], $j['rows'] ) && $t === $j['t'] ) {
			foreach ( $j['rows'] as $r ) {
				$ids[] = (int) $r[ array_search( 'id', $cols[ $t ], true ) ];
			}
		}
	}
	return $ids;
};
$gap = (int) $wpdb->get_var( 'SELECT id FROM wp_songpress_songs ORDER BY id LIMIT 1 OFFSET 2' );
$wpdb->query( 'DELETE FROM wp_songpress_credits WHERE song_id = ' . $gap );
$wpdb->query( 'DELETE FROM wp_songpress_songs WHERE id = ' . $gap );
$want_ids = array_map( 'intval', $wpdb->get_col( 'SELECT id FROM wp_songpress_songs ORDER BY id' ) );
$want_cr  = array_map( 'intval', $wpdb->get_col( 'SELECT id FROM wp_songpress_credits ORDER BY id' ) );
Songpress_Backup::$chunk = 2;
$bf2 = Songpress_Backup::snapshot( 'Test small pages' );
Songpress_Backup::$chunk = Songpress_Backup::CHUNK;
check( 'a backup in small pages keeps every row once, across a gap in the ids', array( count( $want_ids ) > 4, $sp_ids( $bf2, 'songs' ) === $want_ids, $sp_ids( $bf2, 'credits' ) === $want_cr ), array( true, true, true ) );
$m2 = current( array_filter( Songpress_Backup::all(), function ( $b ) use ( $bf2 ) { return $b['file'] === $bf2; } ) );
check( 'a backup in small pages counts every row', array( $m2['counts']['songs'], $m2['counts']['credits'] ), array( count( $want_ids ), count( $want_cr ) ) );
$wpdb->query( 'DELETE FROM wp_songpress_songs' );
$wpdb->query( 'DELETE FROM wp_songpress_credits' );
$rr2 = Songpress_Backup::restore( $bf2 );
check( 'a backup in small pages restores whole', array( $rr2[0], array_map( 'intval', $wpdb->get_col( 'SELECT id FROM wp_songpress_songs ORDER BY id' ) ) === $want_ids, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_credits' ) ), array( true, true, count( $want_cr ) ) );
$wpdb->query( 'DELETE FROM wp_songpress_songs' );
$wpdb->query( 'DELETE FROM wp_songpress_credits' );
Songpress_Backup::restore( $bf );
check( 'the catalog is back as it was for the tests after this', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ), $songs_before );

// Name check
check( 'names: normalize drops case, the, accents and punctuation', array( Songpress_Names::normalize( 'The Café-Band!' ), Songpress_Names::normalize( '  A  Song ' ) ), array( 'cafeband', 'song' ) );
check( 'names: same, close, different', array( Songpress_Names::compare( 'The Redbeards', 'redbeards' ), Songpress_Names::compare( 'Redbeards', 'Redbeerds' ), Songpress_Names::compare( 'Redbeards', 'Bluebeards' ), Songpress_Names::compare( 'Echo', 'Ecko' ) ), array( 'same', 'close', '', '' ) );
check( 'names: blank never matches', Songpress_Names::compare( '', '' ), '' );
Songpress_Profiles::upsert( 'band', 'The Zephyr Hounds', array() );
Songpress_Profiles::upsert( 'publisher', 'Zephyr Hounds Music', array() );
$nm = Songpress_Names::matches( 'band', 'zephyr hounds' );
check( 'band check finds the same band, not the publisher', array( count( $nm ), $nm[0]['name'], $nm[0]['level'], $nm[0]['where'] ), array( 1, 'The Zephyr Hounds', 'same', 'band' ) );
$nm2 = Songpress_Names::matches( 'band', 'The Zephyr Houndz' );
check( 'band check finds a near miss', array( count( $nm2 ), $nm2[0]['level'] ), array( 1, 'close' ) );
$ex = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_profiles WHERE name = 'The Zephyr Hounds'" );
check( 'editing a band does not match itself', Songpress_Names::matches( 'band', 'The Zephyr Hounds', $ex ), array() );
$sm = Songpress_Names::matches( 'song', 'harbor lights' );
check( 'song check finds an existing title', array( count( $sm ) >= 1, $sm[0]['level'] ), array( true, 'same' ) );
$fam = (int) $wpdb->get_var( "SELECT family_id FROM wp_songpress_songs WHERE title = 'Harbor Lights' AND version_no = 0 LIMIT 1" );
check( 'editing a song does not match its own family', count( array_filter( Songpress_Names::matches( 'song', 'Harbor Lights', $fam ), function ( $m ) { return 'same' === $m['level'] && false !== strpos( $m['where'], '0001' ); } ) ), 0 );
check( 'too short a name matches nothing', Songpress_Names::matches( 'song', '' ), array() );

check( 'a "no text" prompt has the negation removed so the model is not told about text', array( Songpress_Art::positive( 'a red fox at dawn, no text' ), Songpress_Art::positive( 'moody city, without any lettering, neon' ), Songpress_Art::positive( 'fox with text-free sky' ), Songpress_Art::positive( 'no text' ) ), array( 'a red fox at dawn', 'moody city, neon', 'fox with sky', 'no text' ) );
check( 'release chip: released once the date has come, scheduled before it or when ticked, none otherwise', array( Songpress_Registrations::release_state( (object) array( 'release_date' => '2026-11-01', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'release_date' => '2026-12-05', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'release_date' => '', 'scheduled_at' => '2026-11-20 10:00' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'release_date' => '', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'release_date' => '2026-11-27 00:00:00', 'scheduled_at' => '' ), '2026-11-27' ) ), array( 'released', 'scheduled', 'scheduled', '', 'released' ) );
check( 'taken down wins over a release date', array( Songpress_Registrations::release_state( (object) array( 'version_no' => 1, 'stage' => 'Taken Down', 'release_date' => '2026-11-01', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'version_no' => 1, 'stage' => '', 'status' => 'taken_down', 'release_date' => '2026-11-01', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::stage_color( 'Taken Down' ) ), array( '', '', 'red' ) );
check( 'the original work (version 0) never shows a release state', array( Songpress_Registrations::release_state( (object) array( 'version_no' => 0, 'release_date' => '2026-11-01', 'scheduled_at' => '' ), '2026-11-27' ), Songpress_Registrations::release_state( (object) array( 'version_no' => 2, 'release_date' => '2026-11-01', 'scheduled_at' => '' ), '2026-11-27' ) ), array( '', 'released' ) );
$el = Songpress_Art::norm_lib_item( 'el', array( 'name' => 'Logo', 'layer' => array( 'type' => 'image', 'src' => 'https://x.com/l.png', 'x' => 5, 'flip' => 1 ) ) );
check( 'art element keeps a picture layer with its flip', array( $el['name'], $el['layer']['src'], $el['layer']['flip'] ), array( 'Logo', 'https://x.com/l.png', 1 ) );
check( 'art element refuses an empty picture and a canvas', array( Songpress_Art::norm_lib_item( 'el', array( 'layer' => array( 'type' => 'image', 'src' => '' ) ) ), Songpress_Art::norm_lib_item( 'el', array( 'layer' => array( 'type' => 'canvas' ) ) ), Songpress_Art::norm_lib_item( 'el', 'x' ) ), array( null, null, null ) );
$tp = Songpress_Art::norm_lib_item( 'tpl', array( 'name' => 'Badge', 'layers' => array( array( 'type' => 'canvas' ), array( 'type' => 'shape', 'color' => '#f5a623' ), array( 'type' => 'text', 'text' => 'Hi' ) ) ) );
check( 'art template keeps the layers above the canvas', array( $tp['name'], count( $tp['layers'] ), $tp['layers'][0]['type'] ), array( 'Badge', 2, 'shape' ) );
// saving art says what became of the work's cover: Save project leaves it alone, and an original with no release has no cover to set
$av = (object) array( 'serial' => '9001-01', 'version_no' => 1, 'rollup' => 0 );
$ao = (object) array( 'serial' => '9001', 'version_no' => 0, 'rollup' => 1 );
check( 'art: Save project says that the cover was not changed', Songpress_Art::cover_note( $av, false ), 'Project saved. The cover of 9001-01 was not changed. To put this art on it, press Apply to serial.' );
check( 'art: a cover that was set needs no such note', Songpress_Art::cover_note( $av, true ), '' );
check( 'art: an original with no release says that covers go on its versions', array( Songpress_Art::cover_note( $ao, true ), Songpress_Art::cover_note( $ao, false ) ), array_fill( 0, 2, 'Project saved. 9001 has no release of its own, so it has no cover. Type the serial of one of its versions and press Apply to serial.' ) );
check( 'art: a project with no work says nothing about a cover', Songpress_Art::cover_note( null, false ), '' );
check( 'art template with nothing on it is refused', Songpress_Art::norm_lib_item( 'tpl', array( 'layers' => array( array( 'type' => 'canvas' ) ) ) ), null );
$lg = Songpress_Art::norm_lib_item( 'logo', array( 'name' => 'Red Beard', 'url' => 'https://x.com/rb.png' ) );
check( 'art band logo keeps its name and address, and refuses one with no address', array( $lg['name'], $lg['url'], Songpress_Art::norm_lib_item( 'logo', array( 'name' => 'x', 'url' => 'javascript:alert(1)' ) ) ), array( 'Red Beard', 'https://x.com/rb.png', null ) );

list( $nv, $nerr ) = Songpress_Journal::persist( array( 'title' => 'Versioned', 'notes' => 'first draft', 'log_date' => '2026-01-01', 'lat' => '36.1627', 'lng' => '-86.7816' ) );
$nrow = $wpdb->get_row( 'SELECT * FROM ' . Songpress_Install::table( 'journal' ) . ' WHERE id = ' . (int) $nv );
check( 'note keeps a position', array( Songpress_Journal::shape( $nrow )['lat'], Songpress_Journal::shape( $nrow )['lng'] ), array( '36.1627', '-86.7816' ) );
Songpress_Journal::persist( array( 'entry_id' => $nv, 'title' => 'Versioned', 'notes' => 'second draft', 'lat' => '999', 'lng' => '5' ) );
$vs = Songpress_Journal::ajax_op( array( 'op' => 'versions', 'entry_id' => $nv ) )['versions'];
check( 'first edit keeps the old text', array( count( $vs ), $vs[0]['notes'] ), array( 1, 'first draft' ) );
check( 'a bad position is cleared', Songpress_Journal::shape( $wpdb->get_row( 'SELECT * FROM ' . Songpress_Install::table( 'journal' ) . ' WHERE id = ' . (int) $nv ) )['lat'], '' );
Songpress_Journal::persist( array( 'entry_id' => $nv, 'title' => 'Versioned', 'notes' => 'third draft' ) );
check( 'a quick second edit does not add another copy', count( Songpress_Journal::ajax_op( array( 'op' => 'versions', 'entry_id' => $nv ) )['versions'] ), 1 );
$wpdb->query( 'UPDATE ' . Songpress_Install::table( 'note_versions' ) . " SET saved_at = '2025-12-31 00:00:00'" );
Songpress_Journal::persist( array( 'entry_id' => $nv, 'title' => 'Versioned', 'notes' => 'fourth draft' ) );
check( 'after the gap another copy is kept', count( Songpress_Journal::ajax_op( array( 'op' => 'versions', 'entry_id' => $nv ) )['versions'] ), 2 );
Songpress_Journal::ajax_op( array( 'op' => 'delete', 'entry_id' => $nv ) );
check( 'deleting a note deletes its versions', count( Songpress_Journal::ajax_op( array( 'op' => 'versions', 'entry_id' => $nv ) )['versions'] ), 0 );

$pf = array( 'title' => 'Glass Houses', 'serial' => '0001', 'band' => 'Red Beard', 'writers' => array( array( 'name' => 'Ann', 'share' => '50' ), array( 'name' => 'Bo', 'share' => '50' ) ), 'publishers' => array( array( 'name' => 'Red Beard Music', 'share' => '100', 'ipi' => '' ) ), 'genre' => 'Americana', 'key' => 'G', 'tempo' => '92', 'isrc' => '', 'iswc' => '', 'pro' => 'BMI 123', 'audio' => 'https://x.test/a.mp3', 'art' => '', 'about' => "<p>Written after   the flood.</p>", 'status' => '', 'release' => '', 'wav' => 'https://x.test/a.wav', 'clean' => '', 'instr' => '', 'stems' => '', 'photo' => '', 'bio_url' => '', 'bio' => 'A Nashville band.', 'mood' => 'warm', 'contact' => 'me@x.test', 'explicit' => 0 );
check( 'radio copy names the song, band, story, bio and downloads', array( strpos( Songpress_Pitch::radio_copy( $pf ), '"Glass Houses" by Red Beard' ) !== false, strpos( Songpress_Pitch::radio_copy( $pf ), 'Written after the flood.' ) !== false, strpos( Songpress_Pitch::radio_copy( $pf ), 'Download (WAV): https://x.test/a.wav' ) !== false, strpos( Songpress_Pitch::radio_copy( $pf ), 'A Nashville band.' ) !== false ), array( true, true, true, true ) );
check( 'one-sheet lists writers, publisher and contact', array( strpos( Songpress_Pitch::onesheet( $pf ), 'Ann (50%); Bo (50%)' ) !== false, strpos( Songpress_Pitch::onesheet( $pf ), 'Publisher: Red Beard Music (100%)' ) !== false, strpos( Songpress_Pitch::onesheet( $pf ), 'Contact: me@x.test' ) !== false ), array( true, true, true ) );
$rd = Songpress_Pitch::readiness( $pf );
check( 'readiness flags missing art and ISRC, passes the WAV', array( $rd[0][0], $rd[2][0], $rd[9][0], $rd[7][0] ), array( true, false, false, true ) );
check( 'an explicit song needs a clean version', end( Songpress_Pitch::readiness( array_merge( $pf, array( 'explicit' => 1 ) ) ) )[1], 'Clean version' );
check( 'every missing item explains itself', count( array_filter( $rd, function ( $r ) { return '' === $r[3]; } ) ), 0 );
check( 'channels carry a price badge, free first', array( Songpress_Pitch::channel_groups()[0]['items'][0]['tier'], end( Songpress_Pitch::channel_groups()[0]['items'] )['tier'] ), array( 'free', 'paid' ) );
check( 'draft bio uses the band and genre', strpos( Songpress_Pitch::draft_bio( $pf ), 'Red Beard makes Americana' ) === 0, true );
check( 'channels pick the right words', array( Songpress_Pitch::copy_key( 'submithub', 'playlists' ), Songpress_Pitch::copy_key( 'x', 'radio' ), Songpress_Pitch::copy_key( 'x', 'sync' ), Songpress_Pitch::copy_key( 'x', 'christian' ) ), array( 'email', 'radio', 'onesheet', 'email' ) );
Songpress_Pitch::save_kit( 1, array( 'wav' => 'https://x.test/m.wav', 'bio' => 'Hello band', 'contact' => 'me' ) );
Songpress_Pitch::save_kit( 1, array( 'mood' => 'warm', 'explicit_set' => 1, 'explicit' => 1 ) );
$kk = Songpress_Pitch::kit( 1 );
check( 'kit saves only what was sent', array( $kk['wav'], $kk['bio'], $kk['mood'], $kk['explicit'] ), array( 'https://x.test/m.wav', 'Hello band', 'warm', 1 ) );
check( 'the last bio is offered to the next work', Songpress_Pitch::last_bio(), 'Hello band' );
$wpdb->query( "UPDATE " . Songpress_Install::table( 'songs' ) . " SET artist = 'Red Beard' WHERE id = 1" );
check( 'a band reuses its own bio', array( Songpress_Pitch::band_bio( 'Red Beard' ), Songpress_Pitch::band_bio( 'Nobody' ), Songpress_Pitch::band_bio( '' ) ), array( 'Hello band', '', '' ) );
check( 'outcome falls back to open', Songpress_Pitch::outcome( 'bogus' ), 'open' );
check( 'a pitch needs a work and a destination', array( Songpress_Pitch::add( array( 'song_id' => 0, 'sent_to' => 'WXYZ' ) ), Songpress_Pitch::add( array( 'song_id' => 1 ) ) ), array( 0, 0 ) );
$pid = Songpress_Pitch::add( array( 'song_id' => 1, 'channel' => 'spotify', 'sent_to' => 'WXYZ', 'sent_at' => '2026-01-01', 'follow_up' => '2026-01-10' ) );
check( 'pitch is logged', $pid > 0, true );
check( 'follow-up shows when due', array( count( Songpress_Pitch::rows( 'due', 0, '2026-01-09' ) ), count( Songpress_Pitch::rows( 'due', 0, '2026-01-10' ) ) ), array( 0, 1 ) );
Songpress_Pitch::update( $pid, array( 'outcome' => 'open', 'follow_up' => '2026-01-10', 'sent_to' => 'KEXP', 'channel' => 'nacc', 'notes' => '' ) );
check( 'a pitch can be re-pointed', array( Songpress_Pitch::rows( 'all' )[0]->sent_to, Songpress_Pitch::rows( 'all' )[0]->channel ), array( 'KEXP', 'nacc' ) );
Songpress_Pitch::update( $pid, array( 'outcome' => 'placed', 'follow_up' => '', 'notes' => 'added' ) );
check( 'a placed pitch is no longer due or waiting', array( count( Songpress_Pitch::rows( 'due', 0, '2026-02-01' ) ), count( Songpress_Pitch::rows( 'open' ) ), count( Songpress_Pitch::rows( 'all' ) ) ), array( 0, 0, 1 ) );
Songpress_Pitch::delete( $pid );
check( 'a pitch can be removed', count( Songpress_Pitch::rows( 'all' ) ), 0 );

// History: version made, scheduled, released
$hm = array_map( fn( $r ) => $r->action, Songpress_History::for_song( $v1, 50 ) );
check( 'history notes a new version on the work it came from', in_array( 'version_made', $hm, true ), true );
Songpress_Songs::update( $v3, array( 'release_date' => '2030-05-05' ) );
Songpress_Songs::update( $v3, array( 'status' => 'released' ) );
$hr = Songpress_History::for_song( $v3, 50 );
$ha = array_map( fn( $r ) => $r->action, $hr );
check( 'history notes scheduled and released', array( in_array( 'scheduled', $ha, true ), in_array( 'released', $ha, true ) ), array( true, true ) );
$sch = array_values( array_filter( $hr, fn( $r ) => 'scheduled' === $r->action ) )[0];
check( 'scheduled line reads with the date', Songpress_History::describe( $sch ), 'Scheduled for release on 2030-05-05' );

// search finds a song by writer, artist, title, serial, lyrics, style and theme
$GLOBALS['wpdb']->query( "UPDATE wp_songpress_songs SET style = 'zydeco', themes = 'harvest moon', artist = 'The Lanterns', lyrics = 'quokka river' WHERE id = " . (int) $v0 );
foreach ( array( 'writer' => 'B', 'artist' => 'Lanterns', 'title' => 'Harbor', 'serial' => '0001', 'lyrics' => 'quokka', 'style' => 'zydeco', 'theme' => 'harvest', 'nothing' => 'zzznomatch' ) as $what => $term ) {
	$r = Songpress_Songs::query( array( 'search' => $term, 'archived' => 'any' ) );
	check( 'search by ' . $what, in_array( (int) $v0, array_map( function ( $x ) { return (int) $x->id; }, $r['rows'] ), true ), 'nothing' !== $what );
}

// rows kept from the old catalog stay readable
foreach ( array( array( 'kv', 'x', '{"k":"x","v":"1"}' ), array( 'kv', 'y', '{"k":"y","v":"2"}' ), array( 'odd_one', '1', '{"name":"a","blob_col":"base64:' . base64_encode( "\xff\x00\xfe" ) . '"}' ) ) as $lr ) {
	$GLOBALS['wpdb']->insert( 'wp_songpress_legacy_rows', array( 'source_table' => $lr[0], 'row_key' => $lr[1], 'row_data' => $lr[2], 'imported_at' => '2026-01-01' ) );
}
check( 'stored old rows are counted by table', Songpress_Legacy::stored(), array( 'kv' => 2, 'odd_one' => 1 ) );

// an audio upload keeps the audio and its tags, but not the picture embedded in it
$am = Songpress_Media::drop_embedded_art( array( 'title' => 'Something More', 'artist' => 'x', 'image' => array( 'data' => 'JPEG', 'mime' => 'image/jpeg' ) ) );
check( 'embedded cover picture is dropped', array( isset( $am['image'] ), $am['title'] ), array( false, 'Something More' ) );

// deleting a work: a version goes alone; an original takes its versions along
$dw = Songpress_Songs::create( array( 'title' => 'Doomed Work' ), 1 );
Songpress_Songs::replace_credits( $dw, array( array( 'role' => 'writer', 'name' => 'Gone Writer', 'share' => '100' ) ) );
$dv = Songpress_Songs::create_version( $dw, 1 );
check( 'delete lists a version alone', Songpress_Songs::delete_ids( $dv ), array( (int) $dv ) );
check( 'delete lists an original alone, never its versions', Songpress_Songs::delete_ids( $dw ), array( (int) $dw ) );
check( 'deleting a version removes one song', Songpress_Songs::delete( $dv ), 1 );
check( 'the original is still there', (bool) Songpress_Songs::get( $dw ), true );
check( 'deleting the original removes it and its credits', array( Songpress_Songs::delete( $dw ), Songpress_Songs::get( $dw ), count( Songpress_Songs::credits( $dw ) ) ), array( 1, null, 0 ) );
$dv2 = Songpress_Songs::create_version( Songpress_Songs::create( array( 'title' => 'Keeps Versions' ), 1 ), 1 );
$dr  = (int) Songpress_Songs::get( $dv2 )->family_id;
$dro = (int) $GLOBALS['wpdb']->get_var( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE version_no = 0 AND family_id = ' . $dr );
check( 'deleting an original keeps its versions', array( Songpress_Songs::delete( $dro ), (bool) Songpress_Songs::get( $dv2 ) ), array( 1, true ) );

// a deleted work's number is the next one given out (more in lowest-number.php)
$last  = Songpress_Songs::create( array( 'title' => 'Newest Then Gone' ), 1 );
$gone  = Songpress_Songs::get( $last )->serial;
Songpress_Songs::delete( $last );
$after = Songpress_Songs::get( Songpress_Songs::create( array( 'title' => 'After The Delete' ), 1 ) )->serial;
check( 'a deleted serial is used again', $after, $gone );


// reactions: ratings and favorites
require_once SONGPRESS_DIR . 'includes/class-reactions.php';
if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return true; } }
$wpdb->query( "INSERT INTO wp_songpress_ratings (song_id, voter, stars) VALUES (900,'u:7',4),(900,'u:8',5),(900,'v:abcdefghijklmnop',3),(901,'u:8',2)" );
$wpdb->query( "INSERT INTO wp_songpress_favorites (user_id, song_id) VALUES (7,900)" );
$rx = Songpress_Reactions::bulk( array( 900, 901, 902 ) );
check( 'rating average and count', array( $rx[900]['avg'], $rx[900]['n'] ), array( 4.0, 3 ) );
check( 'my stars and my favorite', array( $rx[900]['mine'], $rx[900]['fav'], $rx[901]['mine'], $rx[901]['fav'] ), array( 4, 1, 0, 0 ) );
check( 'a work with no votes', array( $rx[902]['n'], $rx[902]['avg'] ), array( 0, 0.0 ) );
check( 'visitor id must look right', array( Songpress_Reactions::voter( 'abc' ), Songpress_Reactions::voter( 'x' ) ), array( 'u:7', 'u:7' ) );
check( 'average shows from two votes', array( Songpress_Reactions::avg_text( 4.0, 1 ), Songpress_Reactions::avg_text( 4.0, 0 ) ), array( '1 vote so far', 'No votes yet' ) );
check( 'average text with votes', false !== strpos( Songpress_Reactions::avg_text( 4.0, 3 ), 'from 3 votes' ), true );


// usage log
require_once SONGPRESS_DIR . 'includes/class-usage.php';
if ( ! function_exists( 'wp_is_mobile' ) ) { function wp_is_mobile() { return true; } }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
Songpress_Usage::log( 'play', 900, 'radio', 7 ); Songpress_Usage::log( 'play', 900, 'list', 7 ); Songpress_Usage::log( 'rate', 900, '4', 7 ); Songpress_Usage::log( 'bogus', 900, '', 7 );
$ut = Songpress_Usage::totals();
check( 'usage counts by kind', array( $ut['play'][0] ?? 0, $ut['rate'][0] ?? 0, isset( $ut['bogus'] ) ), array( 2, 1, false ) );
check( 'usage knows the device', $wpdb->get_var( 'SELECT device FROM wp_songpress_usage LIMIT 1' ), 'phone' );
require_once SONGPRESS_DIR . 'includes/class-appstats.php';
$ad = Songpress_Appstats::data( 0 );
$pp = Songpress_Songs::create( array( 'title' => 'Pub List Song' ), 1 );
Songpress_Songs::replace_credits( $pp, array( array( 'role' => 'publisher', 'name' => 'Redbeard and Company LLC', 'ipi' => '123' ), array( 'role' => 'writer', 'name' => 'Some Writer' ) ) );
check( 'a publisher on a song is a publisher profile, not a person', array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_profiles WHERE kind = 'publisher' AND name = 'Redbeard and Company LLC'" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_profiles WHERE kind = 'person' AND name = 'Redbeard and Company LLC'" ) ), array( 1, 0 ) );
check( 'app screen counts per person', array( $ad['people'][7]['kinds']['play'] ?? 0, $ad['people'][7]['kinds']['rate'] ?? 0 ), array( 2, 1 ) );
check( 'app screen has every section', array_keys( array_diff_key( array_flip( array( 'plays', 'play_by', 'rated', 'favs', 'lists', 'shares', 'edits', 'recent' ) ), $ad ) ), array() );

// a numbered placeholder must not be escaped in a single-quoted string ('%1\\$s' makes sprintf throw and the page go blank)
$bad = array();
foreach ( array_merge( glob( SONGPRESS_DIR . 'includes/*.php' ), glob( SONGPRESS_DIR . 'admin/*.php' ) ) as $f ) {
	foreach ( file( $f ) as $i => $l ) {
		if ( false === strpos( $l, '__( "' ) && preg_match( '/\'[^\'"]*%\d\\\\\$[sd]/', $l ) ) {
			$bad[] = basename( $f ) . ':' . ( $i + 1 );
		}
	}
}
check( 'no escaped placeholder in a single-quoted string', $bad, array() );

// serial numbers can be changed
$mr = Songpress_Songs::set_serial( $v3, '0777' );
$gm = Songpress_Songs::get( $v3 );
check( 'set_serial: a version becomes a root', array( $mr, (int) $gm->version_no, $gm->serial ), array( '0777', 0, '0777' ) );
check( 'set_serial: leaves the old family', (int) $gm->family_id !== (int) Songpress_Songs::get( $v1 )->family_id, true );
check( 'set_serial: a taken number is refused', is_wp_error( Songpress_Songs::set_serial( $v3, '0001-01' ) ), true );
check( 'set_serial: junk is refused', is_wp_error( Songpress_Songs::set_serial( $v3, 'abc' ) ), true );
$mr2 = Songpress_Songs::set_serial( $v3, '0001-09' );
$gm2 = Songpress_Songs::get( $v3 );
check( 'set_serial: a work becomes a version of another', array( $mr2, (int) $gm2->version_no, (int) $gm2->family_id === (int) Songpress_Songs::get( $v1 )->family_id ), array( '0001-09', 9, true ) );
check( 'set_serial: a work with versions keeps its family when renumbered', is_wp_error( Songpress_Songs::set_serial( $v0, '0001-08' ) ), true );

// the serial box in Basics saves through its own ajax call (Songpress_Admin::handle_set_serial_ajax), not the autosave
class SP_Json_Answer extends Exception { public $ok; public $data; public function __construct( $ok, $data ) { parent::__construct( 'json' ); $this->ok = $ok; $this->data = $data; } }
if ( ! function_exists( 'check_ajax_referer' ) ) { function check_ajax_referer( $a ) { $GLOBALS['sp_ajax_nonce'] = $a; return true; } }
if ( ! function_exists( 'wp_send_json_success' ) ) { function wp_send_json_success( $d = null ) { throw new SP_Json_Answer( true, $d ); } }
if ( ! function_exists( 'wp_send_json_error' ) ) { function wp_send_json_error( $d = null, $code = null ) { throw new SP_Json_Answer( false, $d ); } }
function sp_serial_ajax( $id, $serial ) {
	$_POST = array( 'song_id' => $id, 'serial' => $serial );
	try { Songpress_Admin::handle_set_serial_ajax(); } catch ( SP_Json_Answer $a ) { return array( $a->ok, $a->data ); }
	return null;
}
$sr = Songpress_Songs::create( array( 'title' => 'Numbered' ), 1 );
$s0 = Songpress_Songs::get( $sr )->serial;
$sa = sp_serial_ajax( $sr, '0878' );
check( 'serial box: a free number is saved', $sa, array( true, array( 'serial' => '0878' ) ) );
check( 'serial box: checks its own nonce', $GLOBALS['sp_ajax_nonce'] ?? '', 'songpress_set_serial' );
check( 'serial box: the work has the new number', Songpress_Songs::get( $sr )->serial, '0878' );
$sb = sp_serial_ajax( $sr, '0001-01' );
check( 'serial box: a taken number is refused with its message and the number it still has', $sb, array( false, array( 'msg' => '0001-01 is already taken.', 'serial' => '0878' ) ) );
$sc = sp_serial_ajax( $sr, 'abc' );
check( 'serial box: junk is refused and nothing moves', array( $sc[0], $sc[1]['serial'], Songpress_Songs::get( $sr )->serial ), array( false, '0878', '0878' ) );
check( 'serial box: back to where it was', sp_serial_ajax( $sr, $s0 ), array( true, array( 'serial' => $s0 ) ) );
$_POST = array();

// duplicate a version
$wpdb_ = $GLOBALS['wpdb'];
$wpdb_->update( 'wp_songpress_songs', array( 'album' => 'Dup Album', 'status' => 'released' ), array( 'id' => $v1 ) );
$d1 = Songpress_Songs::duplicate_version( $v1, 1 );
$gd = Songpress_Songs::get( $d1 );
check( 'duplicate: next version of the same work', array( (int) $gd->family_id === (int) Songpress_Songs::get( $v1 )->family_id, (int) $gd->version_no > 1 ), array( true, true ) );
check( 'duplicate: copies release details, status starts at writing', array( $gd->album, $gd->status ), array( 'Dup Album', 'writing' ) );

// every field can be cleared
Songpress_Songs::update( $v1, array( 'album' => 'Keep', 'status' => 'recorded', 'release_date' => '2026-01-01', 'genre' => 'Rock', 'artist' => 'Band X' ) );
Songpress_Songs::update( $v1, array( 'album' => '', 'status' => '', 'release_date' => '', 'genre' => '', 'artist' => '' ) );
$gc = Songpress_Songs::get( $v1 );
check( 'clear: album, status, release date, genre and performing artist can be emptied', array( $gc->album, $gc->status, $gc->release_date, $gc->genre, $gc->artist ), array( '', '', '', '', '' ) );

// one merged Status: the writing stage wins, and the older status follows it
Songpress_Songs::update( $v1, array( 'stage' => 'Finished' ) );
$gs = Songpress_Songs::get( $v1 );
check( 'status: choosing Finished sets the stage and the status', array( $gs->stage, $gs->status, Songpress_Songs::effective_status( $gs ) ), array( 'Finished', 'finished', 'Finished' ) );
Songpress_Songs::update( $v1, array( 'stage' => 'Taken down!' ) );
$gs = Songpress_Songs::get( $v1 );
check( 'status: a stage with no matching status keeps the old one, and shows the stage', array( $gs->status, Songpress_Songs::effective_status( $gs ) ), array( 'finished', 'Taken down!' ) );
Songpress_Songs::update( $v1, array( 'stage' => '' ) );
check( 'status: clearing it clears both', array( Songpress_Songs::get( $v1 )->stage, Songpress_Songs::get( $v1 )->status ), array( '', '' ) );
check( 'status: the original work can be marked Released', in_array( 'Released', Songpress_Songs::status_choices( 0 ), true ), true );
check( 'status: a version is offered Released', in_array( 'Released', Songpress_Songs::status_choices( 1 ), true ), true );

// Type field
Songpress_Songs::update( $v1, array( 'work_type' => 'Live' ) );
check( 'type saves', Songpress_Songs::get( $v1 )->work_type, 'Live' );
$dv = Songpress_Songs::create_version( $v1, 1 );
check( 'a new version starts with no type', (string) Songpress_Songs::get( $dv )->work_type, '' );
Songpress_Songs::update( $v1, array( 'work_type' => '' ) );
check( 'type can be cleared', Songpress_Songs::get( $v1 )->work_type, '' );

// a version turned into a work looks like a work
$wpdb_->update( 'wp_songpress_songs', array( 'release_title' => 'My Release', 'album' => 'Alb', 'artist' => 'Band' ), array( 'id' => $v3 ) );
$tv = Songpress_Songs::create_version( $v1, 1 );
$wpdb_->update( 'wp_songpress_songs', array( 'release_title' => 'Made Root', 'album' => 'Alb2', 'artist' => 'Band2', 'release_date' => '2026-03-03' ), array( 'id' => $tv ) );
Songpress_Songs::set_serial( $tv, '0888' );
$gr = Songpress_Songs::get( $tv );
check( 'become_root: release name is now the title, release details cleared', array( $gr->title, $gr->release_title, $gr->album, $gr->artist, $gr->release_date ), array( 'Made Root', '', '', '', '' ) );
check( 'become_root: the old details are kept in the notes', strpos( (string) $gr->notes, 'Album: Alb2' ) !== false, true );

// time signatures that became dates
$ts = array( '2026-03-04' => '3/4', '2025-06-08' => '6/8', '4-Apr' => '4/4', '12-Dec' => null, 'Dec 8' => '12/8', '9/8/2026' => '9/8', 'Sep 8, 2026' => '9/8', '4/4' => null, '3-Feb' => null, '2026-07-04' => '7/4', '5-May' => null, 'abc' => null );
foreach ( $ts as $in => $want ) {
	check( 'time_from_date ' . $in, Songpress_Songs::time_from_date( $in ), $want );
}

// export helpers
$ex = (object) array( 'lyrics' => '', 'chords_lyrics' => '', 'chordpro' => "{title: X}\n# note\n{start_of_chorus}\n[G]Hello [D]world\n{end_of_chorus}\n" );
check( 'export: lyrics from ChordPro drop chords and directives', Songpress_Export::lyrics_of( $ex ), 'Hello world' );
$ex2 = (object) array( 'lyrics' => 'Plain words', 'chords_lyrics' => 'G Plain', 'chordpro' => '' );
$ex3 = clone $ex;
$ex3->chordpro = "{title Song}\n{start_of_verse label=\"Verse 1\"}\n[G]Hello\n{eov}\n{start_of_pre_chorus: Lift}\nup\n{end_of_pre_chorus}\n{sot}\ne|-0-|\n{eot}\n{comment-ukulele: x}";
check( 'export: labels in lyrics from ChordPro, no tab', Songpress_Export::lyrics_of( $ex3 ), "[Verse 1]\nHello\n[Lift]\nup" );
$ex4 = clone $ex;
$ex4->chordpro = "{start_of_intro}\n[G] [C]\n{end_of_intro}\n{start_of_pre_chorus}\nup \\\n  we go\n{end_of_pre_chorus}\n{sog: 4x4 Turn}\n| G . . . |\n{eog}\n{start_of_abc: Tune}\nX:1\n{end_of_abc}\n{chorus}\n[*Slow]end";
check( 'export: made-up sections have a heading too; no grids and no code', Songpress_Export::lyrics_of( $ex4 ), "[Intro]\n\n[Pre chorus]\nup we go\n[Chorus]\nend" );
$ex5 = (object) array( 'lyrics' => '', 'chords_lyrics' => '', 'chordpro' => "{sov: <b>Verse</b> 1}\n[G]He<i>llo [C]you</i>\n{eov}" );
check( 'export: lyrics from ChordPro have no markup in them', Songpress_Export::lyrics_of( $ex5 ), "[Verse 1]\nHello you" );
$mkc = "[<b>G</b>]He<span color=\"red\">llo</span>";
check( 'saving a work keeps the markup in its chart, and only there', Songpress_Songs::sanitize( array( 'chordpro' => $mkc, 'lyrics' => '<b>la</b>' ) ), array( 'lyrics' => 'la', 'chordpro' => $mkc ) );
check( 'export: the lyrics level wins', Songpress_Export::lyrics_of( $ex2 ), 'Plain words' );

// export earnings: a work shows its releases' total; a person's own share only
$xroot = Songpress_Songs::create( array( 'title' => 'Earn Test' ), 1 );
$xr1 = Songpress_Songs::create_version( $xroot, 1 );
$xr2 = Songpress_Songs::create_version( $xroot, 1 );
$wpdb_->insert( 'wp_songpress_earnings', array( 'song_id' => $xr1, 'quarter' => '2031Q1', 'src' => 'distrokid', 'amount' => 100 ) );
$wpdb_->insert( 'wp_songpress_earnings', array( 'song_id' => $xr2, 'quarter' => '2031Q1', 'src' => 'distrokid', 'amount' => 25.5 ) );
$wpdb_->insert( 'wp_songpress_earnings', array( 'song_id' => $xr2, 'quarter' => '2031Q1', 'src' => 'band', 'amount' => 999 ) );
$xem = Songpress_Export::earned_map( array( $xr1, $xr2, $xroot ) );
check( 'export earnings: a release shows its own income', array( $xem[ $xr1 ], $xem[ $xr2 ] ), array( 100.0, 25.5 ) );
check( 'export earnings: the work shows all its releases, band payments left out', $xem[ $xroot ], 125.5 );

// daily logs: one note per day with events, the user's own lines below the marker are kept, and the Scheduled stamp is saved
$sv = Songpress_Songs::update( $v1, array( 'scheduled_at' => '2026-11-25 16:41', 'release_date' => '2026-12-01' ) );
check( 'scheduled stamp saved', Songpress_Songs::get( $v1 )->scheduled_at, '2026-11-25 16:41' );
$lb = Songpress_Journal::build_logs();
check( 'daily logs built', $lb['days'] > 0 && $lb['created'] > 0, true );
$dk = $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_journal WHERE source_key LIKE 'daily:%' ORDER BY id DESC LIMIT 1" );
check( 'daily log is a log note with the marker', $dk && 'log' === $dk->kind && false !== strpos( $dk->notes, Songpress_Journal::LOG_MARK ), true );
$GLOBALS['wpdb']->update( 'wp_songpress_journal', array( 'notes' => $dk->notes . "my own line\n" ), array( 'id' => $dk->id ) );
Songpress_Journal::build_logs();
$dk2 = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( 'SELECT * FROM wp_songpress_journal WHERE id = %d', $dk->id ) );
check( 'rebuilding keeps what was written below the line', false !== strpos( $dk2->notes, 'my own line' ), true );
check( 'one note per day', (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_journal WHERE source_key = '" . $dk->source_key . "'" ), 1 );

$rowsx = $GLOBALS['wpdb']->get_results( "SELECT * FROM wp_songpress_journal ORDER BY pinned DESC, log_date DESC, id DESC LIMIT 250" );
$partsx = array();
foreach ( $rowsx as $ex ) {
	$partsx[] = wp_json_encode( Songpress_Journal::shape_slim( $ex ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
}
$dec = json_decode( '[' . implode( ',', $partsx ) . ']', true );
check( 'notes page data is valid JSON with daily logs', is_array( $dec ) && count( $dec ) === count( $rowsx ) && count( $dec ) > 0, true );


// ---- an original work's release information removed: no cover, income = its versions ----
$GLOBALS['wpdb']->query( "DELETE FROM wp_songpress_earnings" );
$ro  = Songpress_Songs::create( array( 'title' => 'You Alone' ), 1 );
$rv1 = Songpress_Songs::create_version( $ro, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'art_id' => 55, 'album' => 'Old Album', 'release_date' => '2020-01-01' ), array( 'id' => $ro ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'art_id' => 0, 'art_url' => '' ), array( 'id' => $rv1 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $ro, 'kind' => 'isrc', 'value' => 'USX000000777' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $ro, 'kind' => 'bmi', 'value' => '123' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_links', array( 'song_id' => $ro, 'kind' => 'spotify', 'url' => 'https://open.spotify.com/x' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $ro, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 0.5 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rv1, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 1.0 ) );
check( 'held release: the original lists what it holds', array_keys( Songpress_Songs::held_release( Songpress_Songs::get( $ro ) ) ), array( 'Album', 'Release date', 'Cover art', 'ISRC', 'Links', 'Sales earnings' ) );
check( 'before: the original shows its whole family', Songpress_Money::work_income( array( $ro ) )[ $ro ], 1.5 );
check( 'covers are not borrowed: a version with none shows none', Songpress_Media::art_url( Songpress_Songs::get( $rv1 ) ), '' );
$rr = Songpress_Songs::clear_release( $ro, 1 );
$ro_row = Songpress_Songs::get( $ro );
$rv_row = Songpress_Songs::get( $rv1 );
$rn     = (int) $GLOBALS['wpdb']->get_var( "SELECT id FROM wp_songpress_songs WHERE family_id = {$ro_row->family_id} ORDER BY version_no DESC LIMIT 1" ); // its own ISRC was used nowhere else: a new version holds that release
$rn_row = Songpress_Songs::get( $rn );
check( 'cleared: marked to add up its versions', (int) $ro_row->rollup, 1 );
check( 'cleared: no cover on the original', Songpress_Media::art_url( $ro_row ), '' );
check( 'cleared: the new release version has the cover, the other none', array( Songpress_Media::art_url( $rn_row ), Songpress_Media::art_url( $rv_row ) ), array( 'https://site.test/uploads/art-55-medium.jpg', '' ) );
check( 'cleared: the release fields are gone from the original', array( $ro_row->album, $ro_row->release_date ), array( '', '' ) );
check( 'cleared: the new version holds the release fields', array( $rn !== $rv1, $rn_row->album, $rn_row->release_date, $rv_row->album ), array( true, 'Old Album', '2020-01-01', '' ) );
check( 'cleared: the ISRC, links and money moved to the new version', array( count( Songpress_Songs::identifiers( $ro ) ), (string) Songpress_Songs::identifiers( $rn )[0]->value, count( Songpress_Songs::links( $rn ) ), Songpress_Money::work_income( array( $rn ) )[ $rn ] ), array( 1, 'USX000000777', 1, 0.5 ) );
check( 'cleared: work-level codes stay', (string) Songpress_Songs::identifiers( $ro )[0]->kind, 'bmi' );
$rv2 = Songpress_Songs::create_version( $rv1, 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rv2, 'quarter' => '2026-Q1', 'src' => 'distrokid', 'amount' => 1.0 ) );
$wi = Songpress_Money::work_income( array( $ro, $rv1, $rv2 ) );
check( 'cleared: the original is the total of its versions ($1 + $0.50 + $1)', array( $wi[ $ro ], $wi[ $rv1 ], $wi[ $rv2 ] ), array( 2.5, 1.0, 1.0 ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'art_id' => 0, 'release_date' => '2020-01-01' ), array( 'id' => $rv1 ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'art_id' => 56 ), array( 'id' => $ro ) );
check( 'release covers: only the released version gets its original cover', array( Songpress_Songs::give_releases_covers(), (int) Songpress_Songs::get( $rv1 )->art_id, (int) Songpress_Songs::get( $rv2 )->art_id ), array( 1, 56, 0 ) );
check( 'clearing a version is refused', is_wp_error( Songpress_Songs::clear_release( $rv1, 1 ) ), true );
check( 'held release: nothing for a version', Songpress_Songs::held_release( $rv_row ), array() );

// ---- a version with its own writers (a cover of an outside song) ----
$wo  = Songpress_Songs::create( array( 'title' => 'Cover Family' ), 1 );
Songpress_Songs::replace_credits( $wo, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 100 ), array( 'role' => 'label', 'name' => 'Red Beard', 'share' => '' ) ) );
$wv1 = Songpress_Songs::create_version( $wo, 1 );
$wv2 = Songpress_Songs::create_version( $wo, 1 );
$names = function ( $id, $role = 'writer' ) { return implode( ',', array_map( function ( $c ) { return $c->name; }, array_values( array_filter( Songpress_Songs::credits( $id ), function ( $c ) use ( $role ) { return $role === $c->role; } ) ) ) ); };
check( 'own writers: versions start with the shared writers', array( $names( $wv1 ), $names( $wv2 ) ), array( 'Adam Page', 'Adam Page' ) );
Songpress_Songs::set_own_writers( $wv2, true );
Songpress_Songs::replace_credits( $wv2, array( array( 'role' => 'writer', 'name' => 'Outside Writer', 'share' => 100 ), array( 'role' => 'label', 'name' => 'Red Beard', 'share' => '' ) ) );
Songpress_Songs::sync_shared( $wv2 );
check( 'own writers: its writers do not reach the others', array( $names( $wo ), $names( $wv1 ), $names( $wv2 ) ), array( 'Adam Page', 'Adam Page', 'Outside Writer' ) );
Songpress_Songs::update( $wo, array( 'lyrics' => 'new words' ) );
Songpress_Songs::replace_credits( $wo, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Josh G', 'share' => 50 ), array( 'role' => 'label', 'name' => 'Red Beard', 'share' => '' ) ) );
Songpress_Songs::sync_shared( $wo );
check( 'unique: the original\'s writers do not reach a version with its own, its words do until they are changed there; a following version gets both', array( $names( $wv1 ), $names( $wv2 ), Songpress_Songs::get( $wv2 )->lyrics, Songpress_Songs::get( $wv1 )->lyrics ), array( 'Adam Page,Josh G', 'Outside Writer', 'new words', 'new words' ) );
check( 'own writers: the label is still shared', $names( $wv2, 'label' ), 'Red Beard' );
$wv3 = Songpress_Songs::duplicate_version( $wv2, 1 );
check( 'own writers: a duplicate is not Unique and has the original\'s writers', array( (int) Songpress_Songs::get( $wv3 )->own_writers, $names( $wv3 ) ), array( 0, 'Adam Page,Josh G' ) );
Songpress_Songs::set_own_writers( $wv2, false );
check( 'own writers off: it takes the original work\'s writers again', $names( $wv2 ), 'Adam Page,Josh G' );
check( 'own writers: never on an original work', Songpress_Songs::set_own_writers( $wo, true ), false );

// ---- Unique versions (0.72.320): key, tempo, time, words, charts, writers and publishers follow the original until ticked ----
$uo = Songpress_Songs::create( array( 'title' => 'Uniq Family', 'musical_key' => 'G', 'tempo' => '96', 'time_signature' => '3/4', 'lyrics' => 'root words', 'chordpro' => '{title: U}' ), 1 );
Songpress_Songs::replace_credits( $uo, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 100 ), array( 'role' => 'publisher', 'name' => 'Red Beard Pub', 'share' => '' ) ) );
$uv1 = Songpress_Songs::create_version( $uo, 1 );
$uv2 = Songpress_Songs::create_version( $uo, 1 );
$ug  = Songpress_Songs::get( $uv1 );
check( 'unique: a new version starts with the original\'s key, tempo, time, words and chart, and is not unique', array( $ug->musical_key, $ug->tempo, $ug->time_signature, $ug->lyrics, $ug->chordpro, Songpress_Songs::is_unique( $ug ) ), array( 'G', '96', '3/4', 'root words', '{title: U}', false ) );
check( 'unique: never on an original work', array( Songpress_Songs::set_unique( $uo, true ), Songpress_Songs::is_unique( Songpress_Songs::get( $uo ) ) ), array( false, false ) );
Songpress_Songs::set_unique( $uv2, true );
Songpress_Songs::update( $uv2, array( 'musical_key' => 'A', 'tempo' => '120', 'lyrics' => 'leased rewrite' ) );
Songpress_Songs::replace_credits( $uv2, array( array( 'role' => 'writer', 'name' => 'Outside Writer', 'share' => 100 ), array( 'role' => 'publisher', 'name' => 'Lease Pub', 'share' => '' ), array( 'role' => 'performer', 'name' => 'Other Artist' ), array( 'role' => 'producer', 'name' => 'Their Producer' ) ) );
Songpress_Songs::update( $uo, array( 'musical_key' => 'Bb', 'tempo' => '100', 'time_signature' => '4/4', 'lyrics' => 'root words 2' ) );
Songpress_Songs::replace_credits( $uo, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Josh G', 'share' => 50 ), array( 'role' => 'publisher', 'name' => 'Red Beard Pub', 'share' => '' ) ) );
Songpress_Songs::sync_shared( $uo );
$ug1 = Songpress_Songs::get( $uv1 );
$ug2 = Songpress_Songs::get( $uv2 );
check( 'unique: a following version takes the original\'s new key, tempo, time, words and writers', array( $ug1->musical_key, $ug1->tempo, $ug1->time_signature, $ug1->lyrics, $names( $uv1 ) ), array( 'Bb', '100', '4/4', 'root words 2', 'Adam Page,Josh G' ) );
check( 'unique: a unique version keeps its own key, tempo, words, writers, publishers, performers and producers', array( $ug2->musical_key, $ug2->tempo, $ug2->lyrics, $names( $uv2 ), $names( $uv2, 'publisher' ), $names( $uv2, 'performer' ), $names( $uv2, 'producer' ) ), array( 'A', '120', 'leased rewrite', 'Outside Writer', 'Lease Pub', 'Other Artist', 'Their Producer' ) );
check( 'unique: nothing on a unique version reaches the original', array( Songpress_Songs::get( $uo )->musical_key, Songpress_Songs::get( $uo )->lyrics, $names( $uo ), $names( $uo, 'performer' ) ), array( 'Bb', 'root words 2', 'Adam Page,Josh G', '' ) );
check( 'unique: the chord sheet heading reads the version\'s own key and writers', array( $ug2->musical_key, Songpress_Songs::authors_line( $uv2 ) !== Songpress_Songs::authors_line( $uv1 ) ), array( 'A', true ) );
Songpress_Songs::update( $uv1, array( 'chordpro' => '{title: changed on the version}' ) );
check( 'unique: a chart sent to a following version does not mark it, and is the original\'s chart too', array( Songpress_Songs::is_unique( Songpress_Songs::get( $uv1 ) ), Songpress_Songs::get( $uv1 )->chordpro, Songpress_Songs::get( $uo )->chordpro ), array( false, '{title: changed on the version}', '{title: changed on the version}' ) );
check( 'unique: the chart it replaced is not lost, it is in the words history', in_array( '{title: U}', array_map( function ( $r ) { return $r['body']; }, Songpress_LyricVersions::of( $uv1 ) ), true ), true );
Songpress_Songs::update( $uv1, array( 'chordpro' => '{title: U}' ) );
Songpress_Songs::set_unique( $uv1, true );
Songpress_Songs::update( $uv1, array( 'chordpro' => '{title: only here}' ) );
check( 'unique: once ticked, its own chart saves on it alone', array( Songpress_Songs::get( $uv1 )->chordpro, Songpress_Songs::get( $uo )->chordpro ), array( '{title: only here}', '{title: U}' ) );
Songpress_Songs::set_unique( $uv1, false );
$ug1 = Songpress_Songs::get( $uv1 );
check( 'unique off: it takes the original\'s key, words, chart and writers again', array( Songpress_Songs::is_unique( $ug1 ), $ug1->musical_key, $ug1->lyrics, $ug1->chordpro, $names( $uv1 ) ), array( false, 'Bb', 'root words 2', '{title: U}', 'Adam Page,Josh G' ) );
Songpress_Songs::update( $uv1, array( 'lyrics' => "root words 2\r\n" ) );
check( 'unique: the same words with other line endings do not make a version unique', Songpress_Songs::is_unique( Songpress_Songs::get( $uv1 ) ), false );
Songpress_Songs::replace_credits( $uv1, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Josh G', 'share' => 50 ), array( 'role' => 'publisher', 'name' => 'Red Beard Pub', 'share' => '' ), array( 'role' => 'performer', 'name' => 'Band A' ) ) );
check( 'unique: adding a performer to a following version keeps it following', Songpress_Songs::is_unique( Songpress_Songs::get( $uv1 ) ), false );
$uv3 = Songpress_Songs::create_version( $uv2, 1 );
$uv4 = Songpress_Songs::duplicate_version( $uv2, 1 );
check( 'unique: a version made from or duplicated from a unique version is not unique, and has the original\'s key, words and writers', array( Songpress_Songs::is_unique( Songpress_Songs::get( $uv3 ) ), Songpress_Songs::get( $uv3 )->musical_key, Songpress_Songs::get( $uv3 )->lyrics, Songpress_Songs::is_unique( Songpress_Songs::get( $uv4 ) ), $names( $uv4 ) ), array( false, 'Bb', 'root words 2', false, 'Adam Page,Josh G' ) );
// the editor's save: a following version's greyed fields and writers are never saved from it
if ( ! function_exists( 'check_admin_referer' ) ) { function check_admin_referer( $a ) { if ( ! empty( $GLOBALS['sp_bad_nonce'] ) ) { throw new Exception( 'nonce' ); } return true; } }
// the editor's save (tests/shared-save.php has the rest)
if ( ! function_exists( 'check_admin_referer' ) ) { function check_admin_referer( $a ) { return true; } }
$ue = Songpress_Songs::create_version( $uo, 1 );
$ur = (int) Songpress_Songs::get( $ue )->revision;
$_POST = array( 'song_id' => $ue, 'revision' => $ur, 'title' => 'Uniq Family', 'stage' => 'Demo', 'musical_key' => 'F#', 'tempo' => '200', 'album' => 'Its Album', 'credits' => array( 'performer' => array( array( 'name' => 'Session Band' ) ) ) );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $usa = $a->ok; }
$uge = Songpress_Songs::get( $ue );
check( 'editor save on a following version: its own fields, key and performers save, and what was not sent stays the original\'s', array( $usa ?? null, $uge->album, $uge->musical_key, $uge->tempo, $uge->lyrics, $names( $ue ), $names( $ue, 'publisher' ), $names( $ue, 'performer' ), Songpress_Songs::is_unique( $uge ) ), array( true, 'Its Album', 'F#', '200', 'root words 2', 'Adam Page,Josh G', 'Red Beard Pub', 'Session Band', false ) );
Songpress_Songs::set_unique( $ue, true );
check( 'ticking Unique turns away a save from the page shown before it', (int) Songpress_Songs::get( $ue )->revision > $ur + 1, true );
$_POST = array( 'song_id' => $ue, 'revision' => (int) Songpress_Songs::get( $ue )->revision, 'title' => 'Uniq Family', 'stage' => 'Demo', 'musical_key' => 'F#', 'lyrics' => 'its own words', 'credits' => array( 'writer' => array( array( 'name' => 'Lease Writer', 'share' => 100 ) ), 'publisher' => array( array( 'name' => 'Lease Pub' ) ) ) );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $usa = $a->ok; }
$uge = Songpress_Songs::get( $ue );
check( 'editor save on a unique version: its key, words, writers and publishers save', array( $uge->musical_key, $uge->lyrics, $names( $ue ), $names( $ue, 'publisher' ), Songpress_Songs::get( $uo )->musical_key, $names( $uo ) ), array( 'F#', 'its own words', 'Lease Writer', 'Lease Pub', 'Bb', 'Adam Page,Josh G' ) );
// a page that showed the writers and publishers says so (credit_roles): nobody listed then means everybody was taken off, on that version only
$_POST = array( 'song_id' => $ue, 'revision' => (int) Songpress_Songs::get( $ue )->revision, 'title' => 'Uniq Family', 'stage' => 'Demo', 'credits' => array( 'writer' => array( 3 => array( 'name' => 'Lease Writer', 'ipi' => '', 'share' => '100' ), 5 => array( 'name' => '', 'ipi' => '', 'share' => '' ) ) ) );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $usa = $a->ok; }
check( 'editor save on a unique version: no publishers sent and not said to be shown keeps them', array( $names( $ue ), $names( $ue, 'publisher' ) ), array( 'Lease Writer', 'Lease Pub' ) );
$_POST['revision']     = (int) Songpress_Songs::get( $ue )->revision;
$_POST['credit_roles'] = array( 'writer', 'performer', 'producer', 'publisher' );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $usa = $a->ok; }
check( 'editor save on a unique version: the last publisher can be taken off, and the original keeps its own', array( $usa, $names( $ue ), $names( $ue, 'publisher' ), $names( $ue, 'performer' ), '' !== $names( $uo, 'publisher' ) ), array( true, 'Lease Writer', '', '', true ) );
$uf = Songpress_Songs::create_version( $uo, 1 );
$_POST = array( 'song_id' => $uf, 'revision' => (int) Songpress_Songs::get( $uf )->revision, 'title' => 'Uniq Family', 'stage' => 'Demo' );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $usa = $a->ok; }
check( 'editor save on a following version: a page that did not show the writers and publishers takes none off', array( $names( $uf ), $names( $uf, 'publisher' ) ), array( $names( $uo ), $names( $uo, 'publisher' ) ) );
$_POST = array();
// the one-time catch-up
$co  = Songpress_Songs::create( array( 'title' => 'Catch Family', 'musical_key' => 'D', 'tempo' => '80', 'lyrics' => 'catch words' ), 1 );
$cv1 = Songpress_Songs::create_version( $co, 1 );
$cv2 = Songpress_Songs::create_version( $co, 1 );
$cv3 = Songpress_Songs::create_version( $co, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'musical_key' => '', 'tempo' => '', 'lyrics' => '' ), array( 'id' => $cv1 ) ); // blank, as versions were
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'musical_key' => 'E', 'tempo' => '' ), array( 'id' => $cv2 ) ); // its own key
$GLOBALS['wpdb']->query( "DELETE FROM wp_songpress_credits WHERE song_id = {$cv3}" );
$GLOBALS['wpdb']->insert( 'wp_songpress_credits', array( 'song_id' => $cv3, 'role' => 'writer', 'name' => 'Someone Else', 'position' => 0 ) );
Songpress_Songs::forget_credits();
$GLOBALS['opts']['songpress_unique_marked'] = array( 'backup' => '-' );
while ( ! Songpress_Songs::unique_batch( 2 ) ) {}
$c1 = Songpress_Songs::get( $cv1 ); $c2 = Songpress_Songs::get( $cv2 ); $c3 = Songpress_Songs::get( $cv3 );
check( 'catch-up: a blank version takes the original\'s key, tempo and words', array( Songpress_Songs::is_unique( $c1 ), $c1->musical_key, $c1->tempo, $c1->lyrics ), array( false, 'D', '80', 'catch words' ) );
check( 'catch-up: versions with their own key or writers are not ticked Unique, and keep them', array( Songpress_Songs::is_unique( $c2 ), $c2->musical_key, Songpress_Songs::is_unique( $c3 ), $names( $cv3 ) ), array( false, 'E', false, 'Someone Else' ) );
check( 'catch-up: runs once', Songpress_Songs::unique_batch( 2 ), true );

// ---- only the tick makes a version Unique (0.72.348) ----
$marks = function () { return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs WHERE own_writers <> 0' ); };
$m0    = $marks();
$bodies = function ( $id ) { return array_map( function ( $r ) { return $r['body']; }, Songpress_LyricVersions::of( $id ) ); };
$to = Songpress_Songs::create( array( 'title' => 'Tick Family', 'musical_key' => 'G', 'tempo' => '90', 'lyrics' => 'root words', 'chordpro' => '{title: T}' ), 1 );
Songpress_Songs::replace_credits( $to, array( array( 'role' => 'writer', 'name' => 'June', 'share' => 100 ) ) );
$tv = Songpress_Songs::create_version( $to, 1 );
Songpress_Songs::update( $tv, array( 'musical_key' => 'A', 'tempo' => '140', 'time_signature' => '6/8', 'lyrics' => 'typed on the version', 'chords_lyrics' => 'c', 'chordpro' => '{title: V}', 'album' => 'Its Album' ) );
Songpress_Songs::replace_credits( $tv, array( array( 'role' => 'writer', 'name' => 'Someone', 'share' => 100 ), array( 'role' => 'publisher', 'name' => 'Pub' ), array( 'role' => 'performer', 'name' => 'Band' ), array( 'role' => 'label', 'name' => 'Lab' ) ) );
$tg = Songpress_Songs::get( $tv );
check( 'only the tick: words, writers and a key changed on a version do not mark it', array( Songpress_Songs::is_unique( $tg ), $tg->musical_key, $tg->tempo, $tg->lyrics, $tg->chordpro, $names( $tv ), $names( $tv, 'publisher' ), $tg->album, $names( $tv, 'performer' ), $names( $tv, 'label' ) ), array( false, 'A', '140', 'typed on the version', '{title: V}', 'Someone', 'Pub', 'Its Album', 'Band', 'Lab' ) );
check( 'only the tick: the words they replaced are in the words history', in_array( 'root words', $bodies( $tv ), true ), true );
$td1 = Songpress_Songs::duplicate_version( $tv, 1 );
$td2 = Songpress_Songs::create_version( $tv, 1 );
check( 'only the tick: copies and new versions are not marked', array( Songpress_Songs::is_unique( Songpress_Songs::get( $td1 ) ), Songpress_Songs::is_unique( Songpress_Songs::get( $td2 ) ) ), array( false, false ) );
// a writing session linked to a following version
$GLOBALS['wpdb']->insert( 'wp_songpress_sessions', array( 'title' => 'Sess', 'song_id' => $tv, 'session_date' => '2026-01-01', 'lyrics' => '[G]session words', 'audio_url' => '', 'notes' => '', 'owner_user_id' => 1 ) );
$ts = (int) $GLOBALS['wpdb']->insert_id;
$GLOBALS['wpdb']->insert( 'wp_songpress_session_people', array( 'session_id' => $ts, 'name' => 'June', 'share' => '' ) );
$tr = Songpress_Sessions::make_work( $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_sessions WHERE id = $ts" ) );
check( 'only the tick: a session on a following version updates it and the original', array( is_array( $tr ), Songpress_Songs::get( $tv )->lyrics, $names( $tv ), Songpress_Songs::get( $to )->lyrics, $names( $to ) ), array( true, 'session words', 'June', 'session words', 'June' ) );
$tr = Songpress_Sessions::make_work( $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_sessions WHERE id = $ts" ) );
check( 'only the tick: a session with the same words and writers still updates it', array( is_array( $tr ), Songpress_Songs::is_unique( Songpress_Songs::get( $tv ) ) ), array( true, false ) );
// the chart writer
$put = function ( $id ) { $_POST = array( 'song' => $id, 'chordpro' => "{title: Heard}\n", 'replace' => 1 ); try { Songpress_Transcriber::ajax_put(); } catch ( SP_Json_Answer $a ) { return $a; } return null; };
$ta = $put( $tv );
check( 'only the tick: a transcribed chart on a following version is the original\'s too', array( $ta->ok, trim( Songpress_Songs::get( $tv )->chordpro ), trim( Songpress_Songs::get( $to )->chordpro ) ), array( true, '{title: Heard}', '{title: Heard}' ) );
// the phone form: a save ends by sending the browser on, so here that is caught instead
if ( ! defined( 'SONGPRESS_URL' ) ) { define( 'SONGPRESS_URL', '/' ); }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
if ( ! function_exists( 'esc_textarea' ) ) { function esc_textarea( $s ) { return htmlspecialchars( (string) $s ); } }
if ( ! function_exists( 'remove_query_arg' ) ) { function remove_query_arg( $k, $u = '' ) { return 'https://site.test/'; } }
if ( ! function_exists( 'get_transient' ) ) { function get_transient( $k ) { return $GLOBALS['sp_trans'][ $k ] ?? false; } }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $k, $v, $t = 0 ) { $GLOBALS['sp_trans'][ $k ] = $v; return true; } }
if ( ! function_exists( 'delete_transient' ) ) { function delete_transient( $k ) { unset( $GLOBALS['sp_trans'][ $k ] ); return true; } }
if ( ! function_exists( 'wp_validate_redirect' ) ) { function wp_validate_redirect( $u, $d = '' ) { return $u; } }
if ( ! function_exists( 'wp_safe_redirect' ) ) { function wp_safe_redirect( $u ) { throw new SP_Went( $u ); } }
$goes = function ( $fn ) { try { call_user_func( $fn ); } catch ( SP_Went $e ) { return $e->getMessage(); } return null; };
$get1 = $_GET;
$_GET = array();
$tp   = Songpress_PhoneEdit::render( $tv );
check( 'only the tick: on the phone a following version\'s words and notes are open', array( substr_count( $tp, '<textarea readonly' ), false !== strpos( $tp, 'name="notes"' ), false !== strpos( $tp, 'name="lyrics"' ) ), array( 0, true, true ) );
check( 'only the tick: on the phone the original\'s words can be changed', substr_count( Songpress_PhoneEdit::render( $to ), '<textarea readonly' ), 0 );
$_POST = array( 'song_id' => $tv, 'sp_return' => 'https://site.test/', 'lyrics' => 'typed on the phone', 'base_lyrics' => md5( 'session words' ), 'notes' => 'phone note', 'base_notes' => md5( (string) Songpress_Songs::get( $tv )->notes ) );
$tu = $goes( array( 'Songpress_PhoneEdit', 'handle' ) );
check( 'only the tick: words and notes sent from the phone to a following version save', array( false !== strpos( (string) $tu, 'sp_saved' ), Songpress_Songs::get( $tv )->lyrics, Songpress_Songs::get( $tv )->notes ), array( true, 'typed on the phone', 'phone note' ) );
$_GET  = $get1;
check( 'only the tick: nothing above marked any version', $marks(), $m0 );
// the tick itself
$tick = function ( $id, $on ) { $_POST = array( 'song_id' => $id ) + ( $on ? array( 'unique' => '1' ) : array() ); try { Songpress_Admin::handle_unique_ajax(); } catch ( SP_Json_Answer $a ) { return $a; } return null; };
$ta   = $tick( $tv, true );
check( 'the tick: marks the version, answers with the new revision, checks its own nonce', array( $ta->ok, $ta->data, Songpress_Songs::is_unique( Songpress_Songs::get( $tv ) ), $GLOBALS['sp_ajax_nonce'] ), array( true, array( 'unique' => true, 'revision' => (int) Songpress_Songs::get( $tv )->revision ), true, 'songpress_unique' ) );
check( 'the tick: only on versions', $tick( $to, true )->ok, false );
check( 'the tick: a ticked version takes a transcribed chart', array( $put( $tv )->ok, trim( Songpress_Songs::get( $tv )->chordpro ) ), array( true, '{title: Heard}' ) );
Songpress_Songs::update( $tv, array( 'lyrics' => 'words of its own' ) );
Songpress_Songs::replace_credits( $tv, array( array( 'role' => 'writer', 'name' => 'Lease Writer', 'share' => 100 ), array( 'role' => 'publisher', 'name' => 'Lease Pub' ) ) );
$ta = $tick( $tv, false );
$tg = Songpress_Songs::get( $tv );
check( 'the tick off: it takes the original\'s words, chart, writers and publishers', array( $ta->ok, $ta->data['unique'], $tg->lyrics, trim( $tg->chordpro ), $names( $tv ), $names( $tv, 'publisher' ) ), array( true, false, 'typed on the phone', '{title: Heard}', 'June', 'Pub' ) );
check( 'the tick off: its own words are in the words history', in_array( 'words of its own', $bodies( $tv ), true ), true );
// a blank original never wipes a version
$bo = Songpress_Songs::create( array( 'title' => 'Blank Family' ), 1 );
$bv = Songpress_Songs::create_version( $bo, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'lyrics' => 'only on the version', 'musical_key' => 'E', 'own_writers' => 1 ), array( 'id' => $bv ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_credits', array( 'song_id' => $bv, 'role' => 'writer', 'name' => 'Only Here', 'position' => 0 ) );
Songpress_Songs::forget_credits();
Songpress_Songs::set_unique( $bv, false );
Songpress_Songs::update( $bo, array( 'title' => 'Blank Family II', 'tempo' => '70' ) );
Songpress_Songs::sync_shared( $bo );
$bg = Songpress_Songs::get( $bv );
check( 'a blank on the original never wipes a version\'s words, key or writers', array( $bg->title, $bg->tempo, $bg->lyrics, $bg->musical_key, $names( $bv ) ), array( 'Blank Family II', '70', 'only on the version', 'E', 'Only Here' ) );
Songpress_Songs::update( $bo, array( 'lyrics' => 'now the original has words' ) );
Songpress_Songs::sync_shared( $bo );
check( 'once the original has words the version takes them, and its own are kept in the history', array( Songpress_Songs::get( $bv )->lyrics, in_array( 'only on the version', $bodies( $bv ), true ) ), array( 'now the original has words', true ) );
Songpress_Songs::update( $bo, array( 'lyrics' => '', 'tempo' => '' ) );
Songpress_Songs::sync_shared( $bo );
check( 'clearing the original clears a version that held the same, and nothing it had of its own', array( (string) Songpress_Songs::get( $bv )->lyrics, (string) Songpress_Songs::get( $bv )->tempo, Songpress_Songs::get( $bv )->musical_key ), array( '', '', 'E' ) );
// a version with no original in its family has nothing to follow
$GLOBALS['wpdb']->query( "DELETE FROM wp_songpress_songs WHERE id = $bo" );
Songpress_Songs::update( $bv, array( 'lyrics' => 'edited with no original' ) );
Songpress_Songs::replace_credits( $bv, array( array( 'role' => 'writer', 'name' => 'New Writer', 'share' => 100 ) ) );
check( 'a version with no original can be edited, and is not marked', array( Songpress_Songs::get( $bv )->lyrics, $names( $bv ), Songpress_Songs::is_unique( Songpress_Songs::get( $bv ) ) ), array( 'edited with no original', 'New Writer', false ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'own_writers' => 0 ), array( 'id' => $tv ) );
$_POST = array();

// ---- the whole catalog: release information and money move off originals ----
$ids_of = function ( $fam ) { return array_map( 'intval', $GLOBALS['wpdb']->get_col( 'SELECT id FROM wp_songpress_songs WHERE family_id = ' . (int) $fam . ' ORDER BY version_no' ) ); };
// A: the original has its own ISRC (unused anywhere), money, an album and a cover; its one version is a different release
$ra  = Songpress_Songs::create( array( 'title' => 'Roaming' ), 1 );
$ra1 = Songpress_Songs::create_version( $ra, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'album' => 'Old Roads', 'release_date' => '2019-05-01', 'art_id' => 81 ), array( 'id' => $ra ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'release_date' => '2024-01-01' ), array( 'id' => $ra1 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $ra, 'kind' => 'isrc', 'value' => 'QZROOT0000A1' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $ra1, 'kind' => 'isrc', 'value' => 'QZVERS0000A1' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $ra, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 30.63 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $ra1, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 0.20 ) );
// B: the original's ISRC is the same as its version's; its money belongs to that version
$rb  = Songpress_Songs::create( array( 'title' => 'Same Code' ), 1 );
$rb1 = Songpress_Songs::create_version( $rb, 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $rb, 'kind' => 'isrc', 'value' => 'QZSAME0000B1' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $rb1, 'kind' => 'isrc', 'value' => 'QZSAME0000B1' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rb, 'quarter' => '2025-Q2', 'src' => 'distrokid', 'amount' => 2.0 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rb1, 'quarter' => '2025-Q2', 'src' => 'distrokid', 'amount' => 1.0 ) );
// C: an original with nothing of a release is left alone
$rc = Songpress_Songs::create( array( 'title' => 'Plain' ), 1 );
$picked = Songpress_Songs::roots_holding_release( 0, 1000 );
check( 'catalog: the originals holding a release are found, a plain one is not', array( in_array( $ra, $picked, true ), in_array( $rb, $picked, true ), in_array( $rc, $picked, true ) ), array( true, true, false ) );
$GLOBALS['opts']['songpress_roots_out'] = array( 'backup' => '-' );
$guard = 0;
while ( ! Songpress_Songs::release_out_batch( 3 ) && $guard++ < 100 ) {}
$fa = $ids_of( Songpress_Songs::get( $ra )->family_id );
$ra2 = end( $fa );
$r2 = Songpress_Songs::get( $ra2 );
check( 'catalog A: a new version holds the old release', array( count( $fa ), $r2->album, $r2->release_date, (int) $r2->art_id, $r2->stage, (string) Songpress_Songs::identifiers( $ra2 )[0]->value ), array( 3, 'Old Roads', '2019-05-01', 81, 'Released', 'QZROOT0000A1' ) );
check( 'catalog A: the other release does not get the old cover', (int) Songpress_Songs::get( $ra1 )->art_id, 0 );
check( 'catalog A: the money moved with it and the original adds up its versions', array( Songpress_Money::work_income( array( $ra ) )[ $ra ], Songpress_Money::work_income( array( $ra2 ) )[ $ra2 ], (int) Songpress_Songs::get( $ra )->rollup, Songpress_Songs::get( $ra )->album, (int) Songpress_Songs::get( $ra )->art_id ), array( 30.83, 30.63, 1, '', 0 ) );
check( 'catalog B: no duplicate version, the ISRC is off the original, the money is on the version', array( count( $ids_of( Songpress_Songs::get( $rb )->family_id ) ), count( Songpress_Songs::identifiers( $rb ) ), round( Songpress_Money::work_income( array( $rb1 ) )[ $rb1 ], 2 ), (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_earnings WHERE song_id = $rb" ) ), array( 2, 0, 3.0, 0 ) );
check( 'catalog C: a plain original is untouched', (int) Songpress_Songs::get( $rc )->rollup, 0 );
// D: an original whose only money is songwriter royalties (MLC by title) keeps it and gets no new version
$rd = Songpress_Songs::create( array( 'title' => 'Royalty Only' ), 1 );
$rd1 = Songpress_Songs::create_version( $rd, 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rd, 'quarter' => '2025-Q1', 'src' => 'mlc', 'amount' => 30.0 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rd1, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 0.2 ) );
check( 'catalog D: royalties alone are not a release', in_array( $rd, Songpress_Songs::roots_holding_release( 0, 1000 ), true ), false );
Songpress_Songs::clear_release( $rd, 1 );
check( 'catalog D: cleared by hand, the royalties stay on the original and no version is made', array( count( $ids_of( Songpress_Songs::get( $rd )->family_id ) ), (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_earnings WHERE song_id = $rd" ) ), array( 2, 1 ) );
check( 'catalog D: the original shows its versions plus its own royalties', round( Songpress_Money::work_income( array( $rd ) )[ $rd ], 2 ), 30.2 );
// E: what 0.72.285 did to such a work: royalties moved onto a version made for them; the repair puts them back and removes it
$re  = Songpress_Songs::create( array( 'title' => 'Fixed Up' ), 1 );
$re1 = Songpress_Songs::create_version( $re, 1 );
$re2 = Songpress_Songs::create_version( $re, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'rollup' => 1 ), array( 'id' => $re ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'stage' => 'Released', 'status' => 'released' ), array( 'id' => $re2 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $re1, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 0.2 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $re2, 'quarter' => '2025-Q1', 'src' => 'mlc', 'amount' => 25.0 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $re2, 'quarter' => '2025-Q2', 'src' => 'ascap', 'amount' => 5.63 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_person_earnings', array( 'song_id' => $re2, 'quarter' => '2025-Q1', 'src' => 'mlc', 'amount' => 25.0 ) );
$s2 = Songpress_Songs::get( $re2 )->serial;
Songpress_History::log( $re, 'release_removed', array( 'removed' => array(), 'moved' => array( $s2 . ': new version for the release (fields, cover, ISRC, links)', $s2 . ': earnings 30.63' ) ) );
$GLOBALS['opts']['songpress_roots_fix'] = array( 'backup' => '-' );
$guard = 0;
while ( ! Songpress_Songs::repair_publishing_batch( 2 ) && $guard++ < 200 ) {}
check( 'repair: the version made for royalties is gone, the other stays', array( Songpress_Songs::get( $re2 ) ? 'kept' : 'gone', Songpress_Songs::get( $re1 ) ? 'kept' : 'gone' ), array( 'gone', 'kept' ) );
check( 'repair: the royalties are back on the original', array( round( (float) $GLOBALS['wpdb']->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings WHERE song_id = $re" ), 2 ), (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_person_earnings WHERE song_id = $re" ) ), array( 30.63, 1 ) );
check( 'repair: the original shows $30.63 + $0.20', round( Songpress_Money::work_income( array( $re ) )[ $re ], 2 ), 30.83 );
check( 'repair: catalog A keeps its sales version', Songpress_Songs::get( $ra2 ) ? 'kept' : 'gone', 'kept' );
check( 'repair: marked done', ! empty( $GLOBALS['opts']['songpress_roots_fix']['done'] ), true );
// F: 0.72.285 made a version for an ISRC that an existing version's sales already carry: they are merged
$rf_  = Songpress_Songs::create( array( 'title' => 'Twice Made' ), 1 );
$rf1  = Songpress_Songs::create_version( $rf_, 1 );
$rf2  = Songpress_Songs::create_version( $rf_, 1 );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'art_id' => 91, 'album' => '' ), array( 'id' => $rf1 ) );
$GLOBALS['wpdb']->update( 'wp_songpress_songs', array( 'album' => 'Acoustic', 'release_date' => '2023-03-01', 'art_id' => 92, 'stage' => 'Released' ), array( 'id' => $rf2 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $rf2, 'kind' => 'isrc', 'value' => 'QZES72350896' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rf2, 'quarter' => '2025-Q1', 'src' => 'distrokid', 'amount' => 25.61 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_earnings', array( 'song_id' => $rf1, 'quarter' => '2026-Q4', 'src' => 'distrokid', 'amount' => 0.20 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_stats', array( 'row_key' => 'f1', 'month' => '2026-09', 'store' => 'Tidal', 'title' => 'Twice Made [Acoustic]', 'isrc' => 'QZES72350896', 'song_id' => $rf1, 'units' => 29, 'earnings' => 0.2 ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_stats', array( 'row_key' => 'f2', 'month' => '2024-01', 'store' => 'Spotify', 'title' => 'Twice Made [Acoustic]', 'isrc' => 'QZES72350896', 'song_id' => $rf2, 'units' => 900, 'earnings' => 3.0 ) );
$f2s = Songpress_Songs::get( $rf2 )->serial;
Songpress_History::log( $rf_, 'release_removed', array( 'removed' => array(), 'moved' => array( $f2s . ': new version for the release (fields, cover, ISRC, links)' ) ) );
$GLOBALS['opts']['songpress_roots_dupes'] = array( 'backup' => '-' );
$guard = 0;
while ( ! Songpress_Songs::merge_made_dupes_batch( 2 ) && $guard++ < 200 ) {}
$f1row = Songpress_Songs::get( $rf1 );
check( 'dupes: the made version is merged into the one whose sales carry its ISRC', array( Songpress_Songs::get( $rf2 ) ? 'kept' : 'gone', round( Songpress_Money::work_income( array( $rf1 ) )[ $rf1 ], 2 ), (string) Songpress_Songs::identifiers( $rf1 )[0]->value, (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_stats WHERE song_id = $rf1" ) ), array( 'gone', 25.81, 'QZES72350896', 2 ) );
check( 'dupes: blanks are filled, its own cover is kept', array( $f1row->album, $f1row->release_date, (int) $f1row->art_id ), array( 'Acoustic', '2023-03-01', 91 ) );
check( 'dupes: catalog A has no sibling with its ISRC and stays', Songpress_Songs::get( $ra2 ) ? 'kept' : 'gone', 'kept' );
// ---- ISRC check ----
$W = $GLOBALS['wpdb'];
$g  = Songpress_Songs::create( array( 'title' => 'Isrc Home' ), 1 );
$g1 = Songpress_Songs::create_version( $g, 1 );
$W->insert( 'wp_songpress_identifiers', array( 'song_id' => $g1, 'kind' => 'isrc', 'value' => 'QZ-HOME-00001' ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $g, 'quarter' => '2024-Q2', 'src' => 'distrokid', 'amount' => 4.0 ) );
$W->insert( 'wp_songpress_stats', array( 'row_key' => 'g1', 'month' => '2024-05', 'store' => 'Spotify', 'title' => 'Isrc Home', 'isrc' => 'QZHOME00001', 'song_id' => $g, 'units' => 100, 'earnings' => 3.0 ) );
$h  = Songpress_Songs::create( array( 'title' => 'Learn Me' ), 1 );
$h1 = Songpress_Songs::create_version( $h, 1 );
$W->insert( 'wp_songpress_stats', array( 'row_key' => 'h1', 'month' => '2024-05', 'store' => 'Spotify', 'title' => 'Learn Me', 'isrc' => 'QZLEARN0001', 'song_id' => $h1, 'units' => 10, 'earnings' => 1.0 ) );
$i  = Songpress_Songs::create( array( 'title' => 'Root Line' ), 1 );
$i1 = Songpress_Songs::create_version( $i, 1 );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $i, 'quarter' => '2024-Q3', 'src' => 'distrokid', 'amount' => 2.0 ) );
$W->insert( 'wp_songpress_stats', array( 'row_key' => 'i1', 'month' => '2024-08', 'store' => 'Apple Music', 'title' => 'Root Line', 'isrc' => 'QZROOTL0001', 'song_id' => $i, 'units' => 10, 'earnings' => 2.0 ) );
$W->insert( 'wp_songpress_stats', array( 'row_key' => 'j1', 'month' => '2024-08', 'store' => 'Tidal', 'title' => 'Nobody Has This', 'isrc' => 'QZNOBODY001', 'song_id' => 0, 'units' => 3, 'earnings' => 0.5 ) );
$k1 = Songpress_Songs::create( array( 'title' => 'Twin A' ), 1 );
$k2 = Songpress_Songs::create( array( 'title' => 'Twin B' ), 1 );
$W->insert( 'wp_songpress_identifiers', array( 'song_id' => $k1, 'kind' => 'isrc', 'value' => 'QZTWIN00001' ) );
$W->insert( 'wp_songpress_identifiers', array( 'song_id' => $k2, 'kind' => 'isrc', 'value' => 'QZTWIN00001' ) );
$rep = Songpress_Isrc::fix_all();
$amt = function ( $id, $q ) use ( $W ) { return round( (float) $W->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = $id AND quarter = '$q' AND src = 'distrokid'" ), 2 ); };
check( 'isrc: a line on the original moves to the version holding its ISRC, with its money', array( (int) $W->get_var( "SELECT song_id FROM wp_songpress_stats WHERE row_key = 'g1'" ), $amt( $g, '2024-Q2' ), $amt( $g1, '2024-Q2' ) ), array( $g1, 1.0, 3.0 ) );
check( 'isrc: a version with no ISRC learns the one on its sales', (string) Songpress_Songs::identifiers( $h1 )[0]->value, 'QZLEARN0001' );
check( 'isrc: an original\'s line goes to its only version without an ISRC', array( (string) Songpress_Songs::identifiers( $i1 )[0]->value, $amt( $i, '2024-Q3' ), $amt( $i1, '2024-Q3' ) ), array( 'QZROOTL0001', 0.0, 2.0 ) );
check( 'isrc: an ISRC no work holds is listed', array( isset( $rep['unplaced']['QZNOBODY001'] ), $rep['unplaced']['QZNOBODY001'][2] ?? 0 ), array( true, 0.5 ) );
check( 'isrc: the same ISRC on two works is listed, not guessed', isset( $rep['several']['QZTWIN00001'] ), true );
check( 'isrc: running it again changes nothing', array( Songpress_Isrc::fix_all()['moved_lines'], count( Songpress_Isrc::fix_all()['learned'] ) ), array( 0, 0 ) );
check( 'isrc: month to quarter', array( Songpress_Isrc::quarter_of_month( '2024-05' ), Songpress_Isrc::quarter_of_month( '2024-12' ) ), array( '2024-Q2', '2024-Q4' ) );
// ---- songs on statements that SongPress does not have ----
$GLOBALS['opts']['songpress_unmatched'] = array();
$ml = array( array( 'title' => 'Stranger Song', 'isrc' => '', 'amount' => 1.25, 'quarter' => '2025-Q1', 'month' => '', 'store' => '', 'units' => 0 ), array( 'title' => 'Stranger Song', 'isrc' => '', 'amount' => 0.75, 'quarter' => '2025-Q2', 'month' => '', 'store' => '', 'units' => 0 ) );
Songpress_Uploads::apply( 'mlc', $ml );
$um = Songpress_Isrc::unmatched();
$row = array_values( array_filter( $um['mlc'] ?? array(), function ( $x ) { return 'Stranger Song' === $x[0]; } ) );
check( 'unmatched: an MLC song SongPress lacks is listed with its money and quarters', array( count( $row ), $row[0][2] ?? 0, $row[0][3] ?? 0 ), array( 1, 2.0, 2 ) );
Songpress_Uploads::apply( 'mlc', array( $ml[0] ) + array() );
$row = array_values( array_filter( Songpress_Isrc::unmatched()['mlc'] ?? array(), function ( $x ) { return 'Stranger Song' === $x[0]; } ) );
check( 'unmatched: uploading a quarter again replaces that quarter only', array( $row[0][2] ?? 0, $row[0][3] ?? 0 ), array( 2.0, 2 ) );
$W->insert( 'wp_songpress_person_earnings', array( 'person' => 'Adam Page', 'person_key' => 'adampage', 'work_title' => 'Old Lost Song', 'song_id' => 0, 'quarter' => '2020-Q1', 'src' => 'mlc', 'amount' => 3.5 ) );
$row = array_values( array_filter( Songpress_Isrc::unmatched()['mlc'] ?? array(), function ( $x ) { return 'Old Lost Song' === $x[0]; } ) );
check( 'unmatched: old catalog lines with no work are listed', $row[0][2] ?? 0, 3.5 );
Songpress_Songs::create( array( 'title' => 'Old Lost Song' ), 1 );
Songpress_Isrc::unmatched();
check( 'unmatched: once the song exists, its old lines are linked to it', (int) $W->get_var( "SELECT COUNT(*) FROM wp_songpress_person_earnings WHERE song_id = 0 AND work_title = 'Old Lost Song'" ), 0 );
// ---- Misc income: songwriter money credited to a work with another song's title ----
$ms = Songpress_Songs::create( array( 'title' => 'Real Song' ), 1 );
Songpress_Songs::replace_credits( $ms, array( array( 'role' => 'writer', 'name' => 'Adam Page', 'share' => 100 ) ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $ms, 'quarter' => '2023-Q1', 'src' => 'mlc', 'amount' => 4.0 ) );
$W->insert( 'wp_songpress_person_earnings', array( 'person' => 'Adam Page', 'person_key' => 'adampage', 'work_title' => 'REAL SONG (LIVE)', 'song_id' => $ms, 'quarter' => '2023-Q1', 'src' => 'mlc', 'amount' => 1.0 ) );
$W->insert( 'wp_songpress_person_earnings', array( 'person' => 'Adam Page', 'person_key' => 'adampage', 'work_title' => 'SOMEBODY ELSES TUNE', 'song_id' => $ms, 'quarter' => '2023-Q1', 'src' => 'mlc', 'amount' => 3.0 ) );
check( 'title fits: tails and Other titles, not another song', array( Songpress_Money::title_fits( Songpress_Songs::get( $ms ), 'REAL SONG (LIVE)' ), Songpress_Money::title_fits( Songpress_Songs::get( $ms ), 'Somebody Elses Tune' ), Songpress_Money::title_fits( Songpress_Songs::get( $ms ), '' ) ), array( true, false, true ) );
$mv = Songpress_Isrc::misc_out();
check( 'misc: the share for another title leaves the work and is Misc income', array( $mv, round( (float) $W->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = $ms AND quarter = '2023-Q1' AND src = 'mlc'" ), 2 ), round( (float) $W->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings WHERE song_id = 0 AND quarter = '2023-Q1' AND src = 'mlc'" ), 2 ) ), array( 3.0, 1.0, 3.0 ) );
check( 'misc: running again moves nothing', Songpress_Isrc::misc_out(), 0.0 );
$W->insert( 'wp_songpress_identifiers', array( 'song_id' => $ms, 'kind' => 'isrc', 'value' => 'QZREAL00001' ) );
$ap2 = Songpress_Uploads::apply( 'ascap', array( array( 'title' => 'Other Writer Song', 'isrc' => 'QZREAL00001', 'amount' => 2.0, 'quarter' => '2023-Q2', 'month' => '', 'store' => '', 'units' => 0 ), array( 'title' => 'Real Song', 'isrc' => 'QZREAL00001', 'amount' => 1.0, 'quarter' => '2023-Q2', 'month' => '', 'store' => '', 'units' => 0 ) ) );
check( 'misc: on upload, a line whose ISRC points to a work with another title goes to Misc', array( $ap2['misc'], round( (float) $W->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = $ms AND quarter = '2023-Q2' AND src = 'ascap'" ), 2 ), round( (float) $W->get_var( "SELECT amount FROM wp_songpress_earnings WHERE song_id = 0 AND quarter = '2023-Q2' AND src = 'ascap'" ), 2 ) ), array( 2.0, 1.0, 2.0 ) );
check( 'upload: people\'s lines keep the title the statement used', (string) $W->get_var( "SELECT work_title FROM wp_songpress_person_earnings WHERE song_id = $ms AND quarter = '2023-Q2' AND src = 'ascap' LIMIT 1" ), 'Real Song' );
$mg  = Songpress_Songs::create( array( 'title' => 'Merge By Hand' ), 1 );
$mg1 = Songpress_Songs::create_version( $mg, 1 );
$mg2 = Songpress_Songs::create_version( $mg, 1 );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $mg1, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 0.25 ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $mg2, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 0.20 ) );
check( 'merge by hand: only into another version of the same song', array( is_wp_error( Songpress_Songs::merge_into( $mg2, $mg ) ), is_wp_error( Songpress_Songs::merge_into( $mg2, $ms ) ) ), array( true, true ) );
check( 'merge by hand: the money is added together and the version is gone', array( Songpress_Songs::merge_into( $mg2, $mg1 ), round( Songpress_Money::work_income( array( $mg1 ) )[ $mg1 ], 2 ), Songpress_Songs::get( $mg2 ) ? 'kept' : 'gone' ), array( $mg1, 0.45, 'gone' ) );
$lo  = Songpress_Songs::create( array( 'title' => 'Leftover Song' ), 1 );
$lo1 = Songpress_Songs::create_version( $lo, 1 );
$lo2 = Songpress_Songs::create_version( $lo, 1 );
$lo3 = Songpress_Songs::create_version( $lo, 1 );
$W->insert( 'wp_songpress_identifiers', array( 'song_id' => $lo1, 'kind' => 'isrc', 'value' => 'QZLEFT00001' ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $lo1, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 0.25 ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $lo2, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 0.20 ) );
$W->update( 'wp_songpress_songs', array( 'revision' => 3 ), array( 'id' => $lo3 ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $lo3, 'quarter' => '2026-Q3', 'src' => 'distrokid', 'amount' => 0.10 ) );
Songpress_Songs::merge_leftovers();
check( 'leftovers: an untouched version with money and no ISRC joins the one release; an edited one stays', array( Songpress_Songs::get( $lo2 ) ? 'kept' : 'gone', Songpress_Songs::get( $lo3 ) ? 'kept' : 'gone', round( Songpress_Money::work_income( array( $lo1 ) )[ $lo1 ], 2 ) ), array( 'gone', 'kept', 0.45 ) );
check( 'catalog: marked done with totals', array( ! empty( $GLOBALS['opts']['songpress_roots_out']['done'] ), $GLOBALS['opts']['songpress_roots_out']['made'] >= 1 ), array( true, true ) );

// ---- stats search ----
require_once __DIR__ . '/../includes/class-statsearch.php';
$sq = Songpress_Statsearch::parse( 'oh hey "a little" -acoustic artist:"Oh Hey Hi" OR genre:folk streams>=1000 12:30 year:2025' );
check( 'stats search: OR splits two groups', count( $sq ), 2 );
check( 'stats search: words, a quoted phrase and a minus', array( $sq[0][0]['value'], $sq[0][2]['value'], $sq[0][3]['neg'] ), array( 'oh', 'a little', true ) );
check( 'stats search: a field keeps its quoted value', array( $sq[0][4]['field'], $sq[0][4]['value'] ), array( 'artist', 'Oh Hey Hi' ) );
check( 'stats search: a number test keeps its operator', array( $sq[1][1]['field'], $sq[1][1]['op'], $sq[1][1]['value'] ), array( 'streams', '>=', '1000' ) );
check( 'stats search: 12:30 is a plain word, not a field', array( $sq[1][2]['field'], $sq[1][2]['value'] ), array( '', '12:30' ) );
check( 'stats search: a quarter is three months', Songpress_Statsearch::month_range( 'quarter', '2025-Q3' ), array( '2025-07', '2025-09' ) );
check( 'stats search: a year is twelve months', Songpress_Statsearch::month_range( 'year', '2025' ), array( '2025-01', '2025-12' ) );
check( 'stats search: streams>1000 passes 1500 and fails 900', array( Songpress_Statsearch::passes( 1500, 0, array( 'field' => 'streams', 'op' => '>', 'value' => '1000', 'neg' => false ) ), Songpress_Statsearch::passes( 900, 0, array( 'field' => 'streams', 'op' => '>', 'value' => '1000', 'neg' => false ) ) ), array( true, false ) );
check( 'stats search: income<5 tests income, not plays', Songpress_Statsearch::passes( 99999, 3.5, array( 'field' => 'income', 'op' => '<', 'value' => '5', 'neg' => false ) ), true );

// Reconcile: MLC song codes and ISWCs from statements, duplicates at The MLC, and the message
$dsA = Songpress_Songs::create( array( 'title' => 'Dupe Hunt Song' ), 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $dsA, 'kind' => 'iswc', 'value' => 'T-123.456.789-0' ) );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $dsA, 'kind' => 'mlc', 'value' => 'DH0002' ) );
$dsB = Songpress_Songs::create( array( 'title' => 'Wrong Code Song' ), 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $dsB, 'kind' => 'iswc', 'value' => 'T5555555555' ) );
$mlcx = "Work Title\tMLC Song Code\tISWC\tISRC\tDistributed Amount\tDistribution Date\n"
	. "Dupe Hunt Song\tDH0001\tT1234567890\t\t5.00\t2026-05-20\n"
	. "DUPE HUNT SONG\tDH0002\t\t\t1.00\t2026-05-20\n"
	. "Lonely Tune\tLT0001\tT0000000019\t\t2.00\t2026-05-20\n"
	. "Lonely Tune (Live)\tLT0002\tT0000000019\t\t0.50\t2026-05-20\n"
	. "Wrong Code Song\tWC0001\tT6666666666\t\t0.25\t2026-05-20\n";
$ml = Songpress_Uploads::statement( 'mlc', Songpress_Uploads::table( $mlcx ) );
check( 'MLC lines keep their song code and ISWC', array( $ml[0]['code'], $ml[0]['iswc'], $ml[1]['iswc'] ), array( 'DH0001', 'T1234567890', '' ) );
$GLOBALS['opts']['songpress_mlc_works'] = array();
Songpress_Reconcile::keep_mlc( $ml );
Songpress_Reconcile::keep_mlc( $ml );
check( 'loading the same quarter twice does not double', array_sum( $GLOBALS['opts']['songpress_mlc_works']['DH0001']['q'] ), 5.0 );
$mi = Songpress_Reconcile::mlc_issues();
$byk = array();
foreach ( $mi['merge'] as $g ) { $byk[ $g['keep'] ] = array_map( function ( $c ) { return $c[0]; }, $g['codes'] ); }
check( 'same work under two codes: keep the code saved on the work', $byk['DH0002'] ?? null, array( 'DH0002', 'DH0001' ) );
check( 'two codes sharing a title and an ISWC: keep the one paid most', $byk['LT0001'] ?? null, array( 'LT0001', 'LT0002' ) );
check( 'codes with a missing or other ISWC than the work are listed to fix, also the code kept', array_map( function ( $f ) { return array( $f['code'], $f['want'], $f['has'] ); }, $mi['fix'] ), array( array( 'DH0002', 'T1234567890', '' ), array( 'WC0001', 'T5555555555', 'T6666666666' ) ) );
$msg = Songpress_Reconcile::mlc_message( $mi );
check( 'message names what to keep, merge and correct', array( strpos( $msg, 'Keep:  DH0002' ) !== false, strpos( $msg, 'Merge: DH0001' ) !== false, strpos( $msg, 'T-555.555.555-5' ) !== false ), array( true, true, true ) );

// Statements are kept whole: every column of every line, replaced per quarter, and the money can be rebuilt from them
$kx = "Work Title\tMLC Song Code\tISWC\tISRC\tDistributed Amount\tDistribution Date\tDSP\tExtra Note\t\n"
	. "Dupe Hunt Song\tDH0001\tT1234567890\t\t4.00\t2026-08-20\tSpotify\tkeep me\tlast\n";
$kl = Songpress_Uploads::statement( 'mlc', Songpress_Uploads::table( $kx ) );
$kl[0]['file'] = 'mlc-q3.tsv';
$kl[0]['line'] = 1;
check( 'kept lines count', Songpress_Statements::keep( 'mlc', $kl ), 1 );
$kr = $GLOBALS['wpdb']->get_row( "SELECT * FROM wp_songpress_statement_lines WHERE src = 'mlc' AND quarter = '2026-Q3'" );
$kd = json_decode( $kr->row_data, true );
check( 'every column is kept, also ones SongPress does not use and cells past the header', array( $kd['dsp'], $kd['extra_note'], $kd['col_9'], $kr->file_name, (int) $kr->song_id === (int) $dsA ), array( 'Spotify', 'keep me', 'last', 'mlc-q3.tsv', true ) );
Songpress_Statements::keep( 'mlc', $kl );
check( 'loading a quarter again replaces its lines', (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_songpress_statement_lines WHERE quarter = '2026-Q3'" ), 1 );
$GLOBALS['wpdb']->query( "DELETE FROM wp_songpress_earnings WHERE quarter = '2026-Q3' AND src = 'mlc'" );
$rb = Songpress_Statements::rebuild();
check( 'rebuild puts the money back from the kept lines', array( $rb['mlc']['quarters'] ?? 0, round( (float) $GLOBALS['wpdb']->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings WHERE quarter = '2026-Q3' AND src = 'mlc'" ), 2 ) ), array( 1, 4.0 ) );

// The MLC works list: what The MLC holds now, also works that never paid
$mw = Songpress_Reconcile::mlc_rows( "Song Code,Primary Title,ISWC,ISRCs,Writers\nLT0003,Lonely Tune,T0000000019,\"QZAAA0000001, QZAAA0000002\",ADAM PAGE\nDH0001,Dupe Hunt Song,T9999999999,,ADAM PAGE\n" );
check( 'MLC works list read, one line per ISRC', array( count( $mw ), $mw[0]['code'], $mw[1]['isrc'], $mw[0]['raw']['writers'] ), array( 3, 'LT0003', 'QZAAA0000002', 'ADAM PAGE' ) );
Songpress_Reconcile::keep_mlc( $mw );
$mi2 = Songpress_Reconcile::mlc_issues();
$byk2 = array();
foreach ( $mi2['merge'] as $g ) { $byk2[ $g['keep'] ] = array_map( function ( $c ) { return $c[0]; }, $g['codes'] ); }
check( 'a listed work that never paid joins its duplicates', isset( $byk2['LT0001'] ) && in_array( 'LT0003', $byk2['LT0001'], true ), true );
check( 'the works list ISWC wins over an older statement', $GLOBALS['opts']['songpress_mlc_works']['DH0001']['iswc'], 'T9999999999' );
Songpress_Reconcile::keep_mlc( $ml );
check( 'a statement loaded later does not overwrite it', $GLOBALS['opts']['songpress_mlc_works']['DH0001']['iswc'], 'T9999999999' );

// CCLI's song list decides CCLI numbers
$ccA = Songpress_Songs::create( array( 'title' => 'Ccli Fix Song' ), 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $ccA, 'kind' => 'ccli', 'value' => '1111' ) );
$ccB = Songpress_Songs::create( array( 'title' => 'Ccli Blank Song' ), 1 );
$cr = Songpress_Reconcile::ccli_rows( "Song Title,CCLI Song #,Authors\nCcli Fix Song,7000001,Adam Page\nCCLI BLANK SONG,7000002,Adam Page\nTwin Ccli,7000003,\nTwin Ccli,7000004,\nNowhere Song,7000005,\n" );
check( 'CCLI list read', array( count( $cr ), $cr[0]['code'], $cr[0]['raw']['authors'] ), array( 5, '7000001', 'Adam Page' ) );
$crep = Songpress_Reconcile::apply_ccli( $cr );
$cc = function ( $id ) { return $GLOBALS['wpdb']->get_col( 'SELECT value FROM wp_songpress_identifiers WHERE kind = \'ccli\' AND song_id = ' . (int) $id ); };
check( 'CCLI number corrected and added', array( $cc( $ccA ), $cc( $ccB ) ), array( array( '7000001' ), array( '7000002' ) ) );
check( 'CCLI duplicates and unknown titles listed', array( count( $crep['unsure'] ), count( $crep['unmatched'] ) ), array( 2, 1 ) );
check( 'second CCLI load changes nothing', array( count( Songpress_Reconcile::apply_ccli( $cr )['changed'] ), count( Songpress_Reconcile::apply_ccli( $cr )['set'] ) ), array( 0, 0 ) );

// ASCAP's works list decides ISWCs
$asA = Songpress_Songs::create( array( 'title' => 'Ascap Fix Song' ), 1 );
$asV = Songpress_Songs::create_version( $asA, 1 );
$GLOBALS['wpdb']->insert( 'wp_songpress_identifiers', array( 'song_id' => $asV, 'kind' => 'iswc', 'value' => 'T-999.999.999-9' ) );
$asB = Songpress_Songs::create( array( 'title' => 'Ascap Blank Song' ), 1 );
$asx = "Work Title,ASCAP Work ID,ISWC Number,Interested Parties\n"
	. "ASCAP FIX SONG,880001,T-111.222.333-4,ADAM PAGE\n"
	. "Ascap Blank Song,880002,T1112223335,ADAM PAGE\n"
	. "Not Here At All,880003,T0000000001,\n"
	. "Twin Title,880004,T0000000002,\nTwin Title,880005,T0000000003,\n";
$ar = Songpress_Reconcile::ascap_rows( $asx );
check( 'ASCAP works list read with every column', array( count( $ar ), $ar[0]['iswc'], $ar[0]['code'], $ar[0]['raw']['interested_parties'] ), array( 5, 'T1112223334', '880001', 'ADAM PAGE' ) );
$arep = Songpress_Reconcile::apply_ascap( $ar );
$isw = function ( $id ) { return $GLOBALS['wpdb']->get_col( 'SELECT value FROM wp_songpress_identifiers WHERE kind = \'iswc\' AND song_id = ' . (int) $id ); };
check( 'a different ISWC is corrected from ASCAP, on the version holding it', array( $isw( $asV ), $arep['changed'][0][1] ), array( array( 'T-111.222.333-4' ), 'T-999.999.999-9' ) );
check( 'a work without an ISWC gets ASCAP\'s', $isw( $asB ), array( 'T-111.222.333-5' ) );
check( 'the ASCAP work ID is filled', $GLOBALS['wpdb']->get_var( "SELECT value FROM wp_songpress_identifiers WHERE kind = 'ascap' AND song_id = " . (int) $asB ), '880002' );
check( 'unknown and doubled titles are listed, not guessed', array( count( $arep['unmatched'] ), count( $arep['unsure'] ) ), array( 1, 2 ) );
check( 'a second load changes nothing', array( count( Songpress_Reconcile::apply_ascap( $ar )['changed'] ), Songpress_Reconcile::apply_ascap( $ar )['same'] ), array( 0, 2 ) );

// A folder: each file told apart by its columns and name
check( 'files told apart', array(
	Songpress_Reconcile::detect( 'DistroKid_1700000000.tsv', "Reporting Date\tSale Month\tStore\tArtist\tTitle\tISRC\tUPC\tQuantity\tTeam Percentage\tSong/Album\tCountry of Sale\tSongwriter Royalties Withheld (USD)\tEarnings (USD)\n" ),
	Songpress_Reconcile::detect( 'royalty detail.tsv', "Work Title\tMLC Song Code\tISWC\tISRC\tDistributed Amount\tDistribution Date\n" ),
	Songpress_Reconcile::detect( 'statement.csv', "Work Title,Dollars,Performance Period\n" ),
	Songpress_Reconcile::detect( 'ccli 2025 Q3.pdf', '' ),
	Songpress_Reconcile::detect( 'my works.csv', "Work Title,ASCAP Work ID,ISWC Number\n" ),
	Songpress_Reconcile::detect( 'catalog.csv', "Song Code,Primary Title,ISWC\n" ),
	Songpress_Reconcile::detect( 'songs.csv', "Song Title,CCLI Song #,Authors\n" ),
	Songpress_Reconcile::detect( 'ccli royalties.csv', "Title,Amount,Quarter\n" ),
	Songpress_Reconcile::detect( 'notes.txt', "hello\n" ),
), array( 'distrokid', 'mlc', 'ascap', 'ccli', 'ascap_works', 'mlc_works', 'ccli_works', 'ccli', '' ) );
check( 'quarter in a file name', array( Songpress_Reconcile::quarter_in_name( 'CCLI 2025 Q3.pdf' ), Songpress_Reconcile::quarter_in_name( 'q1-2024 owner.pdf' ), Songpress_Reconcile::quarter_in_name( 'x.pdf' ) ), array( '2025-Q3', '2024-Q1', '' ) );

// What the uploads have that SongPress does not
Songpress_Statements::keep( 'distrokid', array(
	array( 'title' => 'Never Added Song', 'isrc' => 'QZNEW0000001', 'amount' => 2.5, 'quarter' => '2026-Q1', 'month' => '2026-01', 'store' => 'Spotify', 'units' => 9 ),
	array( 'title' => 'Ascap Blank Song', 'isrc' => 'QZNEW0000002', 'amount' => 1, 'quarter' => '2026-Q1', 'month' => '2026-01', 'store' => 'Spotify', 'units' => 3 ),
) );
$mm = Songpress_Reconcile::missing();
$mt = array_column( $mm['songs'], 'title' );
check( 'a song in the uploads but not in SongPress is listed', in_array( 'Never Added Song', $mt, true ), true );
check( 'a code the uploads give a work that it lacks is listed', in_array( array( 'ISRC', 'QZNEW0000002' ), array_map( function ( $c ) { return array( $c[1], $c[2] ); }, $mm['codes'] ), true ), true );

// Corrections: apply ticked fixes to works
$mm2 = Songpress_Reconcile::missing();
$isrcRow = null;
foreach ( $mm2['codes'] as $c ) { if ( 'ISRC' === $c[1] && 'QZNEW0000002' === $c[2] ) { $isrcRow = $c; } }
check( 'a missing code knows its work', (int) $isrcRow[5], (int) $asB );
check( 'a missing code carries its upload detail', array( $isrcRow[7], $isrcRow[8], $isrcRow[10], $isrcRow[11] ), array( 1.0, '2026-Q1', 1, 'QZNEW0000002' ) );
$cr2 = Songpress_Corrections::apply( array( array( $asB, 'isrc', 'QZNEW0000002' ), array( $asB, 'isrc', 'QZNEW0000002' ), array( $asB, 'bogus', 'x' ) ), array(
	array( 'title' => 'Never Added Song', 'serial' => '', 'iswc' => 'T1231231231', 'mlc' => 'NA0001', 'ascap' => '', 'ccli' => '' ),
	array( 'title' => 'Another Spelling', 'serial' => Songpress_Songs::get( $asB )->serial, 'iswc' => '', 'mlc' => '', 'ascap' => '', 'ccli' => '' ),
	array( 'title' => 'Lost', 'serial' => '9999', 'iswc' => '', 'mlc' => '', 'ascap' => '', 'ccli' => '' ),
) );
check( 'corrections: codes once, unknown kinds refused, new work, other title, bad number skipped', array( $cr2['codes'], $cr2['works'], $cr2['titles'], count( $cr2['skipped'] ) ), array( 1, 1, 1, 1 ) );
check( 'the other title is on the work', strpos( (string) Songpress_Songs::get( $asB )->alt_titles, 'Another Spelling' ) !== false, true );
$nw = $GLOBALS['wpdb']->get_var( "SELECT id FROM wp_songpress_songs WHERE title = 'Never Added Song'" );
check( 'the new work has its ISWC and MLC code', $GLOBALS['wpdb']->get_col( 'SELECT value FROM wp_songpress_identifiers WHERE song_id = ' . (int) $nw . ' ORDER BY kind' ), array( 'T-123.123.123-1', 'NA0001' ) );
$mm3 = Songpress_Reconcile::missing();
check( 'after applying, they are no longer missing', array( in_array( 'Never Added Song', array_column( $mm3['songs'], 'title' ), true ), in_array( 'QZNEW0000002', array_column( $mm3['codes'], 2 ), true ) ), array( false, false ) );

$cr3 = Songpress_Corrections::apply( array( array( -(int) $nw, 'isrc', 'QZNEW0000003' ) ), array() );
$nv  = $GLOBALS['wpdb']->get_row( "SELECT s.id, s.version_no FROM wp_songpress_identifiers i JOIN wp_songpress_songs s ON s.id = i.song_id WHERE i.value = 'QZNEW0000003'" );
check( 'an ISRC for an original goes on a new version', array( $cr3['codes'], (int) $nv->version_no > 0, (int) Songpress_Songs::get( $nv->id )->family_id === (int) Songpress_Songs::get( $nw )->family_id ), array( 1, true, true ) );


// Writing calendar: works from the database, archived ones left out, and the page for a year
require_once __DIR__ . '/../includes/class-calendar.php';
if ( ! class_exists( 'Songpress_Screens', false ) ) { class Songpress_Screens { public static function url( $slug, $args = array() ) { return add_query_arg( array_merge( array( 'sp_page' => $slug ), $args ), 'https://site.test/app/' ); } public static function back( $url, $label ) { return '<a href="' . $url . '">' . $label . '</a>'; } } }
$calA = Songpress_Songs::create( array( 'title' => 'Cal <One>', 'writing_date' => '2031-02-03' ), 1 );
$calB = Songpress_Songs::create( array( 'title' => 'Cal Two', 'writing_date' => 'Feb 3, 2031' ), 1 );
$calC = Songpress_Songs::create( array( 'title' => 'Cal Gone', 'writing_date' => '2031-02-03' ), 1 );
$GLOBALS['wpdb']->query( "UPDATE wp_songpress_songs SET archived_at = '2026-01-01 00:00:00' WHERE id = " . (int) $calC );
$calT = Songpress_Calendar::tally( Songpress_Calendar::rows() );
check( 'calendar counts dated works, not archived ones', array_column( $calT['days']['2031-02-03'], 'id' ), array( (int) $calA, (int) $calB ) );
$calH = Songpress_Calendar::page( $calT, 2031, 2026 );
check( 'calendar shows the day count', false !== strpos( $calH, 'spcal-l2" aria-label="Monday, February 3, 2031: 2 works">2</button>' ), true );
check( 'calendar hover lists works with editor links, escaped', false !== strpos( $calH, 'href="https://site.test/edit/' . (int) $calA . '"><span class="sp-serial">' ) && false !== strpos( $calH, 'Cal &lt;One&gt;' ), true );
check( 'calendar has twelve months', substr_count( $calH, '<section class="spcal-m">' ), 12 );
check( 'calendar has every day of the year', substr_count( $calH, '<div class="spcal-d' ), 365 );
check( 'calendar leap year has 366 days', substr_count( Songpress_Calendar::page( $calT, 2032, 2026 ), '<div class="spcal-d' ), 366 );
check( 'calendar empty days stay blank', substr_count( $calH, '<button type="button" class="spcal-n' ), 1 );
check( 'calendar year menu picks the shown year', false !== strpos( $calH, '<option value="2031" selected>2031 · 2</option>' ), true );
check( 'calendar month total', false !== strpos( $calH, 'February <small>2</small>' ), true );
check( 'calendar balanced divs', substr_count( $calH, '<div' ), substr_count( $calH, '</div>' ) );

$bc = array();
check( 'band names merge across case and spacing', array( Songpress_Money::band_name( 'Adam is Dirt', $bc ), Songpress_Money::band_name( 'Adam Is Dirt', $bc ), Songpress_Money::band_name( "Adam\xC2\xA0is  Dirt ", $bc ) ), array( 'Adam is Dirt', 'Adam is Dirt', 'Adam is Dirt' ) );
$bc2 = array( Songpress_Profiles::key( 'adam is dirt' ) => 'Adam Is Dirt' );
check( 'band names use the band profile spelling', Songpress_Money::band_name( 'adam is dirt', $bc2 ), 'Adam Is Dirt' );
Songpress_Profiles::upsert( 'publisher', 'Progression Music Test', array() );
check( 'publisher profiles are firms', isset( Songpress_Profiles::firm_keys()[ Songpress_Profiles::key( 'Progression Music Test' ) ] ), true );
check( 'person profiles are not firms', isset( Songpress_Profiles::firm_keys()[ Songpress_Profiles::key( 'Echo' ) ] ), false );
if ( ! function_exists( 'selected' ) ) { function selected( $a, $b, $e = true ) { return (string) $a === (string) $b ? ' selected' : ''; } }
if ( ! function_exists( 'esc_textarea' ) ) { function esc_textarea( $s ) { return htmlspecialchars( (string) $s ); } }
global $wpdb;
$mk = Songpress_Money::person_key( 'Money Page Tester' );
foreach ( array( 1, 2, 3 ) as $mq ) {
	$wpdb->insert( 'wp_songpress_person_earnings', array( 'person' => 'Money Page Tester', 'person_key' => $mk, 'work_title' => 'W', 'song_id' => 1, 'quarter' => '2025-Q' . $mq, 'src' => 'distrokid', 'amount' => 5 ) );
	$wpdb->insert( 'wp_songpress_payments', array( 'pay_year' => 2025, 'pay_quarter' => $mq, 'kind' => 'writer', 'party' => 'Money Page Tester', 'party_key' => $mk, 'amount' => 5, 'paid' => 1, 'paid_on' => '2025-12-01', 'notes' => 'n' ) );
}
$mph = new ReflectionMethod( 'Songpress_Money', 'people_html' ); $mph->setAccessible( true );
$mqs = Songpress_Money::quarters();
$mh  = $mph->invoke( null, $mqs, $mqs[0] );
check( 'money page has no form per payment', substr_count( $mh, '<form' ) <= 3, true );
check( 'money page payments open the shared dialog', substr_count( $mh, 'data-pdel=' ) >= 3 && false !== strpos( $mh, 'spm-paybtn' ) && false === strpos( $mh, 'spm-hist' ), true );

// ---- the cover is removed in the editor: it is gone after the save, on an original and on a version ----
$co = Songpress_Songs::create( array( 'title' => 'Cover Off' ), 1 );
$cv = Songpress_Songs::create_version( $co, 1 );
foreach ( array( 'original' => $co, 'version' => $cv ) as $what => $cid ) {
	Songpress_Songs::update( $cid, Songpress_Songs::sanitize( array( 'art_id' => '7' ) ) );
	$had = Songpress_Media::art_url( Songpress_Songs::get( $cid ) );
	Songpress_Songs::update( $cid, Songpress_Songs::sanitize( array( 'art_id' => '0', 'art_url' => '' ) ) ); // what Remove posts
	$row = Songpress_Songs::get( $cid );
	check( "$what: a removed cover is gone after the save", array( '' !== $had, (int) $row->art_id, (string) $row->art_url, Songpress_Media::art_url( $row ), Songpress_Media::is_rollup( $row ) ), array( true, 0, '', '', false ) );
}

// ---- the Filter button on the Works list: each field on its own, together, and only the choices that exist ----
$fa = Songpress_Songs::create( array( 'title' => 'Filter One', 'genre' => 'Sea Shanty', 'artist' => 'The Filterers', 'writing_date' => '1987-03-04', 'stage' => 'Demo', 'chordpro' => '[C]Hey' ), 1 );
$fb = Songpress_Songs::create( array( 'title' => 'Filter Two', 'genre' => 'Sea Shanty', 'artist' => 'Other Band', 'writing_date' => '1988-03-04' ), 1 );
$ff = function ( $a ) use ( $fa, $fb ) { $ids = array_map( fn( $r ) => (int) $r->id, Songpress_Songs::query( $a + array( 'per_page' => 200 ) )['rows'] ); sort( $ids ); return array_values( array_intersect( $ids, array( $fa, $fb ) ) ); };
$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $fa, 'role' => 'writer', 'name' => 'Filter Writer' ) );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $fa, 'kind' => Songpress_Registrations::SOCIETIES['mlc'][1][0], 'value' => 'FW1234' ) );
$wpdb->insert( 'wp_songpress_links', array( 'song_id' => $fb, 'url' => 'https://example.test/x' ) );
check( 'filter: genre', $ff( array( 'genre' => 'Sea Shanty' ) ), array( $fa, $fb ) );
check( 'filter: band', $ff( array( 'band' => 'Other Band' ) ), array( $fb ) );
check( 'filter: writer', $ff( array( 'writer' => 'Filter Writer' ) ), array( $fa ) );
check( 'filter: year written', $ff( array( 'year' => '1988' ) ), array( $fb ) );
check( 'filter: a code counts as registered', array( $ff( array( 'registered' => 'mlc:yes' ) ), $ff( array( 'registered' => 'mlc:no' ) ), $ff( array( 'registered' => 'mlc:part' ) ) ), array( array( $fa ), array( $fb ), array() ) );
check( 'filter: links and ChordPro', array( $ff( array( 'registered' => 'links:yes' ) ), $ff( array( 'registered' => 'links:no' ) ), $ff( array( 'registered' => 'chordpro:yes' ) ), $ff( array( 'registered' => 'chordpro:no' ) ) ), array( array( $fb ), array( $fa ), array( $fa ), array( $fb ) ) );
check( 'filter: fields work together', array( $ff( array( 'genre' => 'Sea Shanty', 'band' => 'The Filterers', 'year' => '1987' ) ), $ff( array( 'genre' => 'Sea Shanty', 'band' => 'The Filterers', 'year' => '1988' ) ) ), array( array( $fa ), array() ) );
check( 'filter: nonsense is no filter', array( Songpress_Filters::reg( 'mlc:maybe' ), Songpress_Filters::reg( 'x:yes' ), Songpress_Filters::reg( 'links:part' ), Songpress_Filters::reg( "mlc:yes' OR 1=1" ) ), array( null, null, null, null ) );
$get0 = $_GET;
$_GET = array( 'sp_genre' => ' Sea Shanty ', 'sp_year' => '19x', 'sp_reg' => 'nope', 'sp_band' => array( 'x' ) );
check( 'filter: the address is read, nonsense left out', Songpress_Filters::params(), array( 'sp_genre' => 'Sea Shanty' ) );
$_GET = $get0;

// ---- co-published versions and covers by an outside artist (0.72.349): what a version holds about its own publishing ----
$vi  = 'Songpress_VersionInfo';
$vo  = Songpress_Songs::create( array( 'title' => 'Lantern Hill', 'lyrics' => 'words', 'musical_key' => 'D' ), 1 );
Songpress_Songs::replace_credits( $vo, array( array( 'role' => 'writer', 'name' => 'June Calloway', 'share' => 50 ), array( 'role' => 'writer', 'name' => 'Theo Marsh', 'share' => 50 ), array( 'role' => 'publisher', 'name' => 'Larkspur Lane Music', 'ipi' => '00777', 'share' => 100 ) ) );
$vv  = Songpress_Songs::create_version( $vo, 1 );
$row = function ( $x = array() ) { return array_merge( array_fill_keys( Songpress_VersionInfo::ROW, '' ), $x ); };
$post = array( 'vi_seen' => '1', 'vi_deal' => array( 'copub' ), 'vi_pubs' => array(
	3 => array( 'name' => ' Larkspur Lane  Music ', 'ipi' => '00777', 'pro' => 'BMI', 'share' => '50', 'admin' => '', 'admin_ipi' => '999', 'writers' => 'June Calloway' ),
	7 => array( 'name' => 'Tin Roof Songs', 'ipi' => '00888', 'pro' => 'ASCAP', 'share' => '33,3%', 'admin' => 'Big Admin', 'admin_ipi' => '00999', 'writers' => 'Theo Marsh' ),
	8 => array( 'name' => '  ', 'ipi' => '1', 'share' => '10' ),
), 'rec_owner' => '', 'license_info' => '' );
check( 'version info: a new version starts with none', array( $vi::kinds( Songpress_Songs::get( $vv ) ), $vi::publishers( Songpress_Songs::get( $vv ) ), $vi::has( Songpress_Songs::get( $vv ) ) ), array( array(), array(), false ) );
$c_before = Songpress_Songs::credits( $vv );
Songpress_Songs::update( $vv, Songpress_Songs::sanitize( $post ) );
$s = Songpress_Songs::get( $vv );
$pubs = array(
	$row( array( 'name' => 'Larkspur Lane Music', 'ipi' => '00777', 'pro' => 'BMI', 'share' => '50', 'writers' => 'June Calloway' ) ),
	$row( array( 'name' => 'Tin Roof Songs', 'ipi' => '00888', 'pro' => 'ASCAP', 'share' => '33.3', 'admin' => 'Big Admin', 'admin_ipi' => '00999', 'writers' => 'Theo Marsh' ) ),
);
check( 'co-published: each publisher is kept with IPI, PRO, share, administrator and writers; no name, no row', array( $vi::kinds( $s ), $vi::publishers( $s ) ), array( array( 'copub' ), $pubs ) );
check( 'co-published: the version is not Unique and still has the original\'s writers and publishers', array( Songpress_Songs::is_unique( $s ), Songpress_Songs::credits( $vv ) == $c_before ), array( false, true ) );
check( 'co-published: the original has none of it', $vi::has( Songpress_Songs::get( $vo ) ), false );
check( 'co-published: history says it in words', Songpress_History::describe( Songpress_History::for_song( $vv, 1 )[0] ), 'Version type: (empty) → Co-published; Version publishers: (empty) → Larkspur Lane Music 50% (IPI 00777, BMI, for June Calloway); Tin Roof Songs 33.3% (IPI 00888, ASCAP, administered by Big Admin IPI 00999, for Theo Marsh)' );
check( 'version info: a form that did not show it changes nothing', array( Songpress_Songs::sanitize( array( 'title' => 'x', 'rec_owner' => 'Sneaky', 'version_pubs' => '[]', 'version_deal' => '' ) ), Songpress_Songs::sanitize( array( 'vi_seen' => '1' ) ) ), array( array( 'title' => 'x' ), array( 'version_deal' => '', 'version_pubs' => '', 'rec_owner' => '', 'license_info' => '', 'license_end' => '' ) ) );
check( 'version info: nonsense is dropped', array( $vi::from_post( array( 'vi_seen' => '1', 'vi_deal' => array( 'nope', 'cover', 'cover' ), 'vi_pubs' => array( 'x', array( 'name' => array( 'a' ) ), array( 'name' => 'A Co', 'share' => 'half' ), array( 'name' => 'B Co', 'share' => '140' ), array( 'name' => 'C Co', 'share' => '-5' ), array( 'name' => 'D Co', 'share' => '0' ) ) ) )['version_deal'], array_column( $vi::publishers( (object) $vi::from_post( array( 'vi_seen' => '1', 'vi_pubs' => array( 'x', array( 'name' => array( 'a' ) ), array( 'name' => 'A Co', 'share' => 'half' ), array( 'name' => 'B Co', 'share' => '140' ), array( 'name' => 'C Co', 'share' => '-5' ), array( 'name' => 'D Co', 'share' => '0' ) ) ) ) ), 'share', 'name' ) ), array( 'cover', array( 'A Co' => '', 'B Co' => '', 'C Co' => '', 'D Co' => '0' ) ) );
check( 'version info: broken stored text reads as none', array( $vi::publishers( (object) array( 'version_pubs' => '{oops' ) ), $vi::publishers( (object) array( 'version_pubs' => '["a"]' ) ), $vi::publishers( null ) ), array( array(), array(), array() ) );
check( 'version info: a publisher typed here joins the Publishers list, and what the list already has stays', array( $wpdb->get_var( "SELECT ipi FROM wp_songpress_profiles WHERE kind = 'publisher' AND name = 'Tin Roof Songs'" ), $wpdb->get_var( "SELECT pro FROM wp_songpress_profiles WHERE kind = 'publisher' AND name = 'Tin Roof Songs'" ) ), array( '00888', 'ASCAP' ) );

// a cover by an outside artist with another publisher
$vc = Songpress_Songs::create_version( $vo, 1 );
Songpress_Songs::update( $vc, array( 'artist' => 'The Outsiders' ) + Songpress_Songs::sanitize( array( 'vi_seen' => '1', 'vi_deal' => array( 'cover' ), 'vi_pubs' => array( array( 'name' => 'Faraway Tunes', 'pro' => 'SESAC' ) ), 'rec_owner' => 'Outpost Records', 'license_info' => 'HFA 12345', 'license_end' => '2027-03-01' ) ) );
$sc = Songpress_Songs::get( $vc );
check( 'outside cover: artist, publisher, recording owner and license, and not Unique', array( $vi::kinds( $sc ), $sc->artist, array_column( $vi::publishers( $sc ), 'share', 'name' ), $sc->rec_owner, $sc->license_info, $sc->license_end, Songpress_Songs::is_unique( $sc ) ), array( array( 'cover' ), 'The Outsiders', array( 'Faraway Tunes' => '' ), 'Outpost Records', 'HFA 12345', '2027-03-01', false ) );

$all = array( 'title' => 'x', 'version_deal' => 'copub', 'version_pubs' => '', 'rec_owner' => '', 'license_info' => '', 'license_end' => '' );
$GLOBALS['sp_contributor'] = true; $as_contributor = $vi::allowed( $all ); $GLOBALS['sp_contributor'] = false;
check( 'version info: a Contributor cannot change it, like the credits; others can', array( $as_contributor, $vi::allowed( $all ), 1 === substr_count( file_get_contents( SONGPRESS_DIR . 'admin/class-admin.php' ), 'Songpress_VersionInfo::allowed( $data )' ) ), array( array( 'title' => 'x' ), $all, true ) );
// what other parts of SongPress do with it
$keep = function ( $id ) { $x = Songpress_Songs::get( $id ); return array( (string) $x->version_deal, (string) $x->version_pubs, (string) $x->rec_owner, (string) $x->license_info, (string) $x->license_end ); };
$k0 = $keep( $vc );
Songpress_Songs::set_unique( $vc, 1 ); $k1 = $keep( $vc ); Songpress_Songs::set_unique( $vc, 0 );
check( 'ticking and unticking Unique keeps the details', array( $k1, $keep( $vc ), Songpress_Songs::is_unique( Songpress_Songs::get( $vc ) ) ), array( $k0, $k0, false ) );
Songpress_Songs::update( $vo, array( 'lyrics' => 'new words' ) ); Songpress_Songs::sync_shared( $vo );
check( 'a change on the original leaves the details alone and still reaches the version', array( $keep( $vc ), Songpress_Songs::get( $vc )->lyrics, $vi::has( Songpress_Songs::get( $vo ) ) ), array( $k0, 'new words', false ) );
$vn = Songpress_Songs::create_version( $vc, 1 );
check( 'a new version made from it starts empty', $keep( $vn ), array( '', '', '', '', '' ) );
$vd = Songpress_Songs::duplicate_version( $vc, 1 );
check( 'a duplicate has the publisher and owner, but not the license: that is for one recording', $keep( $vd ), array( $k0[0], $k0[1], $k0[2], '', '' ) );
$h = Songpress_Songs::export_header(); $r = array_combine( $h, Songpress_Songs::export_row( $sc ) );
check( 'the CSV has them', array( $r['version_type'], $r['version_publishers'], $r['recording_owner'], $r['mechanical_license'], $r['license_end_date'], $r['publishers'] ), array( 'Outside cover', 'Faraway Tunes (SESAC)', 'Outpost Records', 'HFA 12345', '2027-03-01', 'Larkspur Lane Music 100%' ) );
check( 'merged into another version: what that one lacks is filled, what it has stays', array( Songpress_Songs::merge_into( $vd, $vv ), $keep( $vv )[0], array_column( $vi::publishers( Songpress_Songs::get( $vv ) ), 'name' ), $keep( $vv )[2] ), array( $vv, 'copub', array( 'Larkspur Lane Music', 'Tin Roof Songs' ), 'Outpost Records' ) );
// money: the same before and after, for the work and for each person
foreach ( array( 'distrokid' => 100, 'mlc' => 40 ) as $src => $amt ) { put( 'earnings', array( 'song_id' => $vn, 'quarter' => '2021-Q3', 'src' => $src, 'amount' => $amt ) ); }
$money = function () use ( $wpdb, $vn ) { return array( Songpress_Money::work_income( array( $vn ) ), $wpdb->get_results( "SELECT person, src, amount FROM wp_songpress_person_earnings WHERE song_id = {$vn} ORDER BY person, src" ) ); };
Songpress_Uploads::rebuild_song_people( $vn, false ); $m0 = $money();
Songpress_Songs::update( $vn, Songpress_Songs::sanitize( $post ) ); Songpress_Uploads::rebuild_song_people( $vn, false ); Songpress_Songs::sync_shared( $vo );
check( 'income and everybody\'s split are the same with the details on', array( count( $m0[1] ) > 0, $money() == $m0 ), array( true, true ) );
// for the pass that turns Unique off: a version's own publishers are carried over without a kind being guessed
$vu = Songpress_Songs::create_version( $vo, 1 );
$ok = $vi::set_publishers( $vu, array( array( 'name' => 'Own Pub', 'ipi' => '5', 'share' => '100.0000' ) ) );
check( 'set_publishers: keeps a version\'s own publisher, not Unique, no kind guessed, nothing on an original', array( $ok, $vi::kinds( Songpress_Songs::get( $vu ) ), $vi::publishers( Songpress_Songs::get( $vu ) ), Songpress_Songs::is_unique( Songpress_Songs::get( $vu ) ), $vi::set_publishers( $vo, array( array( 'name' => 'Own Pub' ) ) ), $vi::has( Songpress_Songs::get( $vo ) ) ), array( true, array(), array( $row( array( 'name' => 'Own Pub', 'ipi' => '5', 'share' => '100' ) ) ), false, false, false ) );
// backups, and a site that updates
$k0 = $keep( $vc );
$bv = Songpress_Backup::snapshot( 'With version details' );
$wpdb->update( 'wp_songpress_songs', array( 'version_pubs' => '', 'rec_owner' => '' ), array( 'id' => $vc ) );
check( 'a backup brings them back', array( Songpress_Backup::restore( $bv )[0], $keep( $vc ) ), array( true, $k0 ) );
$held = Songpress_Songs::held_release( (object) array( 'id' => 999999, 'version_no' => 0, 'version_deal' => 'copub,cover', 'version_pubs' => json_encode( array( array( 'name' => 'A Co', 'share' => '50' ) ) ), 'rec_owner' => 'R', 'license_info' => 'L', 'license_end' => '2027-03-01' ) );
check( 'an original that was a version lists what it holds, in words', $held, array( 'Version type' => 'Co-published, Outside cover', 'Version publishers' => 'A Co 50%', 'Recording owner' => 'R', 'Mechanical license' => 'L', 'License end date' => '2027-03-01' ) );
$sql = file_get_contents( SONGPRESS_DIR . 'SongPress.SQL' ); $ins = file_get_contents( SONGPRESS_DIR . 'includes/class-install.php' );
check( 'new sites and existing sites both get the columns, and the database version stays', array( array_filter( $vi::FIELDS, fn( $f ) => ! preg_match( "/^\s+{$f} /m", $sql ) ), false !== strpos( $ins, "'songpress_vinfo_col'" ) && false !== strpos( $ins, "'songpress_license_end_col'" ), 1 === preg_match( "/SONGPRESS_DB_VERSION', '39'/", file_get_contents( SONGPRESS_DIR . 'songpress.php' ) ) ), array( array(), true, true ) );

// ---- every version gets an original work (0.72.345): families that have versions and no NNNN ----
$wpdb = new FakeWpdb(); // a catalog of its own, with ids no earlier test used
$wpdb->insert( 'wp_songpress_songs', array( 'id' => 90000, 'serial' => 'x', 'family_id' => 1, 'version_no' => 0 ) );
$wpdb->delete( 'wp_songpress_songs', array( 'id' => 90000 ) );
// A family of versions with no original. $vs: version number => array( fields, codes ). Returns version number => id.
$orphan = function ( $no, array $vs ) use ( $wpdb ) {
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$ids = array();
	foreach ( $vs as $v => $d ) {
		$wpdb->insert( 'wp_songpress_songs', $d[0] + array( 'family_id' => $fam, 'version_no' => $v, 'serial' => Songpress_Serial::format( $no, $v ), 'title' => 'Work ' . $no, 'status' => 'released', 'stage' => 'Released', 'share_token' => str_pad( "t{$no}x{$v}", 24, 'z' ), 'owner_id' => 3, 'artist_id' => 5, 'created_at' => '2020-01-01', 'updated_at' => '2020-01-01' ) );
		$ids[ $v ] = (int) $wpdb->insert_id;
		foreach ( $d[1] ?? array() as $k => $val ) { put( 'identifiers', array( 'song_id' => $ids[ $v ], 'kind' => $k, 'value' => $val ) ); }
		foreach ( array( 'writer' => 'Wren Writer', 'publisher' => 'Pub Co', 'performer' => 'Perry Former' ) as $role => $who ) { put( 'credits', array( 'song_id' => $ids[ $v ], 'role' => $role, 'name' => $who, 'share' => 50, 'position' => 0 ) ); }
	}
	return $ids;
};
$root_of = function ( $id ) use ( $wpdb ) { return $wpdb->get_row( 'SELECT r.* FROM wp_songpress_songs r JOIN wp_songpress_songs s ON s.family_id = r.family_id WHERE r.version_no = 0 AND s.id = ' . (int) $id ); };
$dump    = function () use ( $wpdb ) { $o = array(); foreach ( array( 'songs', 'credits', 'identifiers', 'links', 'history', 'earnings', 'stats', 'families', 'audit' ) as $t ) { $o[ $t ] = $wpdb->get_results( "SELECT * FROM wp_songpress_$t ORDER BY id" ); } return md5( serialize( $o ) ); };
$full    = array( 'release_title' => 'Plain (Live)', 'artist' => 'The Band', 'album' => 'The Album', 'release_date' => '2021-05-05', 'audio_id' => 71, 'audio_url' => 'https://a.test/x.mp3', 'art_id' => 72, 'art_url' => 'https://a.test/x.jpg', 'notes' => 'own note', 'work_type' => 'Studio', 'lyrics' => 'the words', 'musical_key' => 'G', 'tempo' => '90', 'genre' => 'Folk', 'own_writers' => 1 );
$plain   = $orphan( 501, array( 1 => array( $full, array( 'iswc' => 'T-1' ) ) ) );                        // one version, no ISRC
$coded   = $orphan( 502, array( 1 => array( $full, array( 'isrc' => 'USAAA2100001', 'upc' => '123', 'distrokid' => '9', 'iswc' => 'T-2' ) ) ) ); // one version with an ISRC
$mixed   = $orphan( 503, array( 1 => array( array(), array( 'isrc' => 'USAAA2100002' ) ), 2 => array( array( 'title' => 'Mixed two' ), array( 'isrc' => ' ' ) ), 3 => array( array() ) ) );
$allcode = $orphan( 504, array( 2 => array( array( 'title' => 'Two' ), array( 'isrc' => 'USAAA2100004' ) ), 5 => array( array(), array( 'isrc' => 'USAAA2100005' ) ) ) );
$sold    = $orphan( 505, array( 1 => array( array() ), 2 => array( array() ) ) );                          // no ISRC typed, but the store lines on -01 carry one
put( 'stats', array( 'row_key' => 'sold1', 'month' => '2021-05', 'store' => 'Spotify', 'title' => 'Work 505', 'isrc' => 'USAAA2100009', 'song_id' => $sold[1], 'units' => 10, 'earnings' => 1 ) );
$untitled = $orphan( 506, array( 1 => array( array( 'title' => '', 'release_title' => 'Only A Release Name' ) ) ) );
$fine    = Songpress_Songs::create( array( 'title' => 'Already Fine' ), 1 );
Songpress_Songs::create_version( $fine, 1 );
foreach ( array( $plain[1] => 10, $coded[1] => 20 ) as $sid => $amt ) {
	put( 'earnings', array( 'song_id' => $sid, 'quarter' => '2021-Q2', 'src' => 'distrokid', 'amount' => $amt ) );
	put( 'earnings', array( 'song_id' => $sid, 'quarter' => '2021-Q2', 'src' => 'mlc', 'amount' => 1 ) );
	put( 'links', array( 'song_id' => $sid, 'kind' => 'spotify', 'url' => 'https://s.test/' . $sid ) );
	put( 'favorites', array( 'user_id' => 1, 'song_id' => $sid ) );
	put( 'agreements', array( 'song_id' => $sid, 'serial' => Songpress_Songs::get( $sid )->serial, 'print_token' => 'p' . $sid, 'source_key' => 'k' . $sid ) );
}
$rowless = function ( $o, array $not ) { return array_diff_key( (array) $o, array_flip( $not ) ); };
$was_plain = Songpress_Songs::get( $plain[1] );
$was_coded = Songpress_Songs::get( $coded[1] );
$was_other = Songpress_Songs::get( $mixed[1] );

// A backup that fails: nothing changes, it says so on Health, and it is not tried again on every page.
$before = $dump();
$tmp0   = $GLOBALS['sp_tmp'];
$GLOBALS['sp_tmp'] = '/proc/no-such-place';
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
unset( $GLOBALS['opts']['songpress_roots_made'], $GLOBALS['opts']['songpress_errors'] );
$er = error_reporting( 0 ); // the folder cannot be made, which is the point
$r1 = Songpress_Songs::roots_batch( 2 );
error_reporting( $er );
$r2 = Songpress_Songs::roots_batch( 2 );
check( 'missing roots: with no backup nothing is changed and it is not finished', array( $r1, $r2, $dump() === $before ), array( false, false, true ) );
check( 'missing roots: a failed backup is on the Health screen, once', array_map( fn( $e ) => $e['kind'], $GLOBALS['opts']['songpress_errors'] ?? array() ), array( 'warning' ) );
$GLOBALS['sp_tmp'] = $tmp0;
check( 'missing roots: after a failed backup it waits an hour', array( Songpress_Songs::roots_batch( 2 ), $dump() === $before ), array( false, true ) );
$GLOBALS['opts']['songpress_roots_made']['tried'] = time() - 3601;

$turns = 1;
while ( ! Songpress_Songs::roots_batch( 2 ) && $turns < 50 ) { ++$turns; }
$st = $GLOBALS['opts']['songpress_roots_made'];
check( 'missing roots: six families, two at a time, then done', array( $turns, ! empty( $st['done'] ), count( $st['made'] ) ), array( 4, true, 6 ) );
$bk = Songpress_Backup::dir() . '/' . $st['backup'];
check( 'missing roots: the backup was written before the change', array( is_file( $bk ), false !== strpos( (string) gzdecode( (string) file_get_contents( $bk ) ), '"0501-01"' ), false === strpos( (string) gzdecode( (string) file_get_contents( $bk ) ), '"0501"' ) ), array( true, true, true ) );
check( 'missing roots: no family is left without one', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM (SELECT family_id FROM wp_songpress_songs GROUP BY family_id HAVING MIN(version_no) > 0) AS x' ), 0 );

// no ISRC: the version itself is the root now, and keeps everything on it
$p = Songpress_Songs::get( $plain[1] );
check( 'no ISRC: the version is now the root', array( $p->serial, (int) $p->version_no, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs WHERE family_id = ' . (int) $p->family_id ) ), array( '0501', 0, 1 ) );
$moves = array( 'serial', 'version_no', 'status', 'own_writers', 'revision' );
check( 'no ISRC: audio, cover, release details, words and share link stay', $rowless( $p, $moves ), $rowless( $was_plain, $moves ) );
check( 'no ISRC: a root is never Released or Unique, and an open editor is turned away', array( $p->status, (int) $p->own_writers, (int) $p->revision, (int) $p->rollup ), array( 'finished', 0, (int) $was_plain->revision + 1, 0 ) );
check( 'no ISRC: its people, codes, links, favorite and money stay on it', array( count( Songpress_Songs::credits( $plain[1] ) ), wp_ids( $plain[1] ), count( Songpress_Songs::links( $plain[1] ) ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_favorites WHERE song_id = {$plain[1]}" ), Songpress_Money::work_income( array( $plain[1] ) )[ $plain[1] ] ), array( 3, array( 'iswc' ), 1, 1, 11.0 ) );
check( 'no ISRC: a signed agreement keeps the number it was signed with', $wpdb->get_var( "SELECT serial FROM wp_songpress_agreements WHERE song_id = {$plain[1]}" ), '0501-01' );
check( 'no title: the release title becomes the title', Songpress_Songs::get( $untitled[1] )->title, 'Only A Release Name' );

// an ISRC: the version stays exactly as it is, and a copy without release details is the root
$c = $root_of( $coded[1] );
check( 'ISRC: the version is untouched', array( (array) Songpress_Songs::get( $coded[1] ), wp_ids( $coded[1] ), count( Songpress_Songs::links( $coded[1] ) ), count( Songpress_Songs::credits( $coded[1] ) ) ), array( (array) $was_coded, array( 'distrokid', 'isrc', 'iswc', 'upc' ), 1, 3 ) );
check( 'ISRC: the root is a new work with the song on it', array( $c->serial, (int) $c->version_no, $c->title, $c->lyrics, $c->musical_key, $c->tempo, $c->genre, $c->status, (int) $c->artist_id, (int) $c->owner_id ), array( '0502', 0, 'Work 502', 'the words', 'G', '90', 'Folk', 'finished', 5, 3 ) );
check( 'ISRC: the root has none of the version\'s details', array_filter( array_map( fn( $f ) => (string) $c->$f, array_combine( Songpress_Fields::empty_at_start(), Songpress_Fields::empty_at_start() ) ) ), array() );
check( 'ISRC: the root has the writers and publishers and the song\'s own codes, not the release\'s', array( people( $c->id, 'writer' ), people( $c->id, 'publisher' ), people( $c->id, 'performer' ), wp_ids( $c->id ), Songpress_Songs::links( $c->id ) ), array( array( 'Wren Writer:50' ), array( 'Pub Co:50' ), array(), array( 'iswc' ), array() ) );
check( 'ISRC: the root has a share link of its own', array( strlen( $c->share_token ), $c->share_token === $was_coded->share_token ), array( 24, false ) );
$inc = Songpress_Money::work_income( array( $c->id, $coded[1] ) );
check( 'ISRC: no money is copied, the root shows its version\'s total', array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_earnings WHERE song_id = {$c->id}" ), $inc[ $c->id ], $inc[ $coded[1] ], (float) $wpdb->get_var( 'SELECT SUM(amount) FROM wp_songpress_earnings' ) ), array( 0, 21.0, 21.0, 32.0 ) );

// which version, when there are several
check( 'several versions: the lowest one without an ISRC becomes the root', array( Songpress_Songs::get( $mixed[1] )->serial, Songpress_Songs::get( $mixed[2] )->serial, Songpress_Songs::get( $mixed[3] )->serial, (int) $root_of( $mixed[1] )->id === $mixed[2] ), array( '0503-01', '0503', '0503-03', true ) );
check( 'several versions: the others are not touched', (array) Songpress_Songs::get( $mixed[1] ), (array) $was_other );
check( 'every version has an ISRC: the lowest one is copied', array( $root_of( $allcode[2] )->title, count( $ids_of( $root_of( $allcode[2] )->family_id ) ), wp_ids( $root_of( $allcode[2] )->id ) ), array( 'Two', 3, array() ) );
check( 'an ISRC on its store lines counts as one', array( Songpress_Songs::get( $sold[1] )->serial, Songpress_Songs::get( $sold[2] )->serial ), array( '0505-01', '0505' ) );
check( 'every ISRC is still on one work', (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT value FROM wp_songpress_identifiers WHERE kind = 'isrc' AND TRIM(value) <> '' GROUP BY value HAVING COUNT(*) > 1) AS x" ), 0 );

// where it can be seen afterwards
$line = fn( $id ) => array_map( array( 'Songpress_History', 'describe' ), Songpress_History::for_song( $id, 5 ) );
check( 'history says what happened', array( $line( $plain[1] ), $line( $c->id ), $line( $coded[1] ) ), array( array( 'Was version 0501-01, now the original work 0501' ), array( 'Made as the original work, copied from 0502-01' ), array( 'Original work 0502 made from this version' ) ) );
$html = Songpress_Songs::roots_html();
check( 'Health lists every work that changed', array( substr_count( $html, '<li>' ), false !== strpos( $html, '0501-01' ), false !== strpos( $html, '0502-01' ), false !== strpos( $html, $st['backup'] ), false !== strpos( $html, 'sp_edit=' . $c->id ) || false !== strpos( $html, (string) Songpress_Editor::edit_url( $c->id ) ) ), array( 6, true, true, true, true ) );
check( 'one line in the activity log for the whole run', (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_audit WHERE action = 'Gave every version an original work'" ), 1 );

// a second run
$before = $dump();
$files  = count( glob( Songpress_Backup::dir() . '/*' ) );
check( 'missing roots: a second run does nothing', array( Songpress_Songs::roots_batch( 2 ), $dump() === $before ), array( true, true ) );
unset( $GLOBALS['opts']['songpress_roots_made'] );
check( 'missing roots: even started over it finds nothing, and takes no backup for nothing', array( Songpress_Songs::roots_batch( 2 ), $dump() === $before, count( glob( Songpress_Backup::dir() . '/*' ) ) === $files, Songpress_Songs::roots_html() ), array( true, true, true, '' ) );

// one family that cannot be done does not stop the rest, and is listed
$wpdb->insert( 'wp_songpress_songs', array( 'family_id' => 7777, 'version_no' => 1, 'serial' => 'odd-1', 'title' => 'No family row', 'share_token' => 'odd', 'status' => 'writing' ) );
$odd   = (int) $wpdb->insert_id;
$after = $orphan( 520, array( 1 => array( array() ) ) );
$wpdb->insert( 'wp_songpress_songs', array( 'family_id' => 1, 'version_no' => 40, 'serial' => '0521', 'title' => 'Took the number', 'share_token' => 'took', 'status' => 'writing' ) );
$taken = $orphan( 521, array( 1 => array( array() ) ) );
$last  = $orphan( 522, array( 1 => array( array(), array( 'isrc' => 'USAAA2100022' ) ) ) );
unset( $GLOBALS['opts']['songpress_roots_made'] );
$turns = 0;
while ( ! Songpress_Songs::roots_batch( 1 ) && $turns < 20 ) { ++$turns; }
check( 'a family that cannot be done is skipped, the rest are done', array( Songpress_Songs::get( $after[1] )->serial, Songpress_Songs::get( $taken[1] )->serial, $root_of( $last[1] )->serial, Songpress_Songs::get( $odd )->serial, array_column( $GLOBALS['opts']['songpress_roots_made']['skipped'], 0 ) ), array( '0520', '0521-01', '0522', 'odd-1', array( '0521-01', 'odd-1' ) ) );
check( 'skipped ones are listed on Health', array( false !== strpos( Songpress_Songs::roots_html(), '0521-01' ), false !== strpos( Songpress_Songs::roots_html(), 'odd-1' ) ), array( true, true ) );

// somebody is saving: the family is left for the next request, not skipped
class BusyWpdb extends FakeWpdb { public $busy = true; function __construct( $o ) { $this->pdo = $o->pdo; } function get_var( $sql ) { return $this->busy && false !== strpos( $sql, 'GET_LOCK' ) ? 0 : parent::get_var( $sql ); } }
$free = $wpdb;
$wait = $orphan( 530, array( 1 => array( array() ) ) );
unset( $GLOBALS['opts']['songpress_roots_made'] );
$wpdb = new BusyWpdb( $free );
$r1 = Songpress_Songs::roots_batch( 50 );
$s1 = $wpdb->get_var( "SELECT serial FROM wp_songpress_songs WHERE id = {$wait[1]}" );
$wpdb->busy = false;
$r2 = Songpress_Songs::roots_batch( 50 );
$wpdb = $free;
check( 'missing roots: a save in progress only puts it off', array( $r1, $s1, $r2, Songpress_Songs::get( $wait[1] )->serial ), array( false, '0530-01', true, '0530' ) );

// a large catalog, with the page load that starts it
if ( ! function_exists( 'get_transient' ) ) { function get_transient( $k ) { return $GLOBALS['sp_trans'][ $k ] ?? false; } }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $k, $v ) { $GLOBALS['sp_trans'][ $k ] = $v; return true; } }
if ( ! function_exists( 'delete_transient' ) ) { function delete_transient( $k ) { unset( $GLOBALS['sp_trans'][ $k ] ); return true; } }
$wpdb->delete( 'wp_songpress_songs', array( 'id' => $odd ) );
$wpdb->delete( 'wp_songpress_songs', array( 'id' => $taken[1] ) );
$wpdb->query( 'BEGIN' );
$big = array();
for ( $i = 1; $i <= 1200; $i++ ) { $big[ $i ] = $orphan( 2000 + $i, array( 1 => array( array(), 0 === $i % 3 ? array( 'isrc' => sprintf( 'USBBB21%05d', $i ) ) : array() ), 2 => array( array(), array( 'isrc' => sprintf( 'USCCC21%05d', $i ) ) ) ) ); }
$wpdb->query( 'COMMIT' );
$GLOBALS['opts'] = array_merge( $GLOBALS['opts'], array( 'songpress_db_version' => SONGPRESS_DB_VERSION, 'songpress_caught_up' => SONGPRESS_VERSION, 'songpress_artist_fixed' => time(), 'songpress_ownw_col' => '1', 'songpress_rollup_col' => '1', 'songpress_roots_out' => array( 'done' => 1 ), 'songpress_roots_fix' => array( 'done' => 1 ), 'songpress_roots_dupes' => array( 'done' => 1 ), 'songpress_isrc_once' => 1, 'songpress_misc_once' => 1, 'songpress_leftovers_once' => 1, 'songpress_unique_marked' => array( 'done' => 1 ), 'songpress_pages_done' => 1, 'songpress_pages_v2' => '1', 'songpress_main_moved' => '1' ) );
unset( $GLOBALS['opts']['songpress_roots_made'] );
$GLOBALS['sp_trans'] = array( 'songpress_roots_out_lock' => 1 );
Songpress_Install::maybe_upgrade();
check( 'page load: while another pass holds the lock it waits', isset( $GLOBALS['opts']['songpress_roots_made'] ), false );
$GLOBALS['sp_trans'] = array();
$pages = 0;
while ( empty( $GLOBALS['opts']['songpress_roots_made']['done'] ) && $pages < 100 ) { Songpress_Install::maybe_upgrade(); ++$pages; }
$copies = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_songs WHERE version_no = 0 AND rollup = 1 AND serial >= '2001' AND serial <= '3200'" );
$turned = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_songs WHERE version_no = 0 AND rollup = 0 AND serial >= '2001' AND serial <= '3200'" );
check( 'large catalog: 1,200 families over several page loads, each with one root', array( $pages > 5, $copies, $turned, count( $GLOBALS['opts']['songpress_roots_made']['made'] ), $GLOBALS['sp_trans'] ), array( true, 400, 800, 1200, array() ) );

// ---- One ISRC, one work (Adam, 2026-12-27: "only one work should have each unique ISRC# there should be no duplicates") ----
$W    = $GLOBALS['wpdb'];
$one  = function ( $title ) { $r = Songpress_Songs::create( array( 'title' => $title ), 1 ); return array( $r, Songpress_Songs::create_version( $r, 1 ) ); };
$has  = function ( $id, $kind = 'isrc' ) { $o = array(); foreach ( Songpress_Songs::identifiers( $id ) as $c ) { if ( $kind === $c->kind ) { $o[] = $c->value; } } return $o; };
$raw  = function ( $id, $code ) use ( $W ) { $W->insert( 'wp_songpress_identifiers', array( 'song_id' => $id, 'kind' => 'isrc', 'value' => $code ) ); };
$ser  = function ( $id ) { return (string) Songpress_Songs::get( $id )->serial; };
$sale = function ( $key, $id, $code, $money, $month = '2024-05' ) use ( $W ) { $W->insert( 'wp_songpress_stats', array( 'row_key' => $key, 'month' => $month, 'store' => 'Spotify', 'title' => 'x', 'isrc' => $code, 'song_id' => $id, 'units' => 10, 'earnings' => $money ) ); };
$paid = function ( $id, $q = '2024-Q2' ) use ( $W ) { return round( (float) $W->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings WHERE song_id = " . (int) $id . " AND quarter = '$q' AND src = 'distrokid'" ), 2 ); };
$fresh = function () { foreach ( Songpress_Backup::all() as $b ) { array_map( 'unlink', (array) glob( Songpress_Backup::dir() . '/' . $b['file'] . '*' ) ); } };
$dups = function () { return array_filter( Songpress_Isrc::holders(), function ( $h ) { return count( $h ) > 1; } ); };
list( $oa, $oa1 ) = $one( 'One Work <A>' );
list( $ob, $ob1 ) = $one( 'One Work B' );
Songpress_Songs::replace_identifiers( $oa1, array( array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00001' ) ), 1 );
Songpress_Songs::replace_identifiers( $ob1, array( array( 'kind' => 'isrc', 'value' => 'qzone 2600001' ), array( 'kind' => 'upc', 'value' => '123456789012' ) ), 1 );
check( 'one isrc: a number another work has is not saved, however it is typed; the rest is', array( $has( $ob1 ), $has( $ob1, 'upc' ), $has( $oa1 ) ), array( array(), array( '123456789012' ), array( 'QZ-ONE-26-00001' ) ) );
check( 'one isrc: the save says which number and which work has it', Songpress_Songs::$isrc_taken, array( array( 'code' => 'qzone 2600001', 'holder' => $oa1, 'kept' => '' ) ) );
Songpress_Songs::replace_identifiers( $ob1, array( array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00002' ), array( 'kind' => 'isrc', 'value' => 'QZONE2600002' ), array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00003' ) ), 1 );
check( 'one isrc: a free number saves, the same number twice on one work is kept once, a second number stays', array( $has( $ob1 ), Songpress_Songs::$isrc_taken ), array( array( 'QZ-ONE-26-00002', 'QZ-ONE-26-00003' ), array() ) );
Songpress_Songs::replace_identifiers( $ob1, array( array( 'kind' => 'isrc', 'value' => 'QZONE2600001' ), array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00003' ) ), 1 );
check( 'one isrc: typing a taken number over a work\'s own number does not lose its own', array( $has( $ob1 ), Songpress_Songs::$isrc_taken[0]['kept'] ), array( array( 'QZ-ONE-26-00003', 'QZ-ONE-26-00002' ), 'QZ-ONE-26-00002' ) );
Songpress_Songs::replace_identifiers( $ob1, array( array( 'kind' => 'isrc', 'value' => '' ), array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00003' ) ), 1 );
check( 'one isrc: emptying the box still takes a number off', $has( $ob1 ), array( 'QZ-ONE-26-00003' ) );
Songpress_Songs::replace_identifiers( $oa1, array(), 1 );
Songpress_Songs::replace_identifiers( $ob1, array( array( 'kind' => 'isrc', 'value' => 'QZONE2600001' ) ), 1 );
check( 'one isrc: once the first work lets go of it, the number can be typed on another', array( $has( $ob1 ), Songpress_Songs::$isrc_taken ), array( array( 'QZONE2600001' ), array() ) );
// a duplicate from before: an unrelated save must not quietly take the number off
$raw( $oa1, 'QZONE2600001' );
Songpress_Songs::replace_identifiers( $oa1, array( array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00001' ), array( 'kind' => 'upc', 'value' => '1' ) ), 1 );
check( 'one isrc: a duplicate that was already there is left for the list, not dropped by a save', array( count( $has( $oa1 ) ), count( $has( $ob1 ) ), Songpress_Songs::$isrc_taken ), array( 1, 1, array() ) );
// an original holds no ISRC: its own version may take the number from it
list( $oc, $oc1 ) = $one( 'One Work C' );
$raw( $oc, 'QZONE2600010' );
Songpress_Songs::replace_identifiers( $oc1, array( array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00010' ) ), 1 );
check( 'one isrc: a version takes the number its own original still had', array( $has( $oc ), $has( $oc1 ), Songpress_Songs::$isrc_taken ), array( array(), array( 'QZ-ONE-26-00010' ), array() ) );
// a row left behind by a work that is gone holds nothing
$raw( 999999, 'QZONE2600011' );
Songpress_Songs::replace_identifiers( $oa1, array( array( 'kind' => 'isrc', 'value' => 'QZONE2600001' ), array( 'kind' => 'isrc', 'value' => 'QZONE2600011' ) ), 1 );
check( 'one isrc: a number left behind by a deleted work is free', $has( $oa1 ), array( 'QZONE2600001', 'QZONE2600011' ) );

// the editor's own save: everything else saves, and the answer names the work with a link
$_POST = array( 'song_id' => $oc1, 'revision' => (int) Songpress_Songs::get( $oc1 )->revision, 'title' => 'One Work C', 'stage' => 'Demo', 'album' => 'Kept Album', 'codes' => array( 'isrc0' => array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00011' ), 'upc0' => array( 'kind' => 'upc', 'value' => '777' ) ) );
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $ans = $a; }
$tk = $ans->data['taken'][0] ?? array();
check( 'one isrc, editor: the work saves without the taken number and keeps its own', array( $ans->ok, Songpress_Songs::get( $oc1 )->album, $has( $oc1, 'upc' ), $has( $oc1 ) ), array( true, 'Kept Album', array( '777' ), array( 'QZ-ONE-26-00010' ) ) );
check( 'one isrc, editor: the answer names the work that has it, with a link', array( $tk['code'] ?? '', $tk['work'] ?? '', $tk['url'] ?? '', $tk['kept'] ?? '' ), array( 'QZ-ONE-26-00011', $ser( $oa1 ) . ' One Work <A>', 'https://site.test/edit/' . $oa1, 'QZ-ONE-26-00010' ) );
$_POST['revision'] = (int) Songpress_Songs::get( $oc1 )->revision;
$_POST['codes']['isrc0']['value'] = 'QZ-ONE-26-00010';
try { Songpress_Admin::handle_autosave(); } catch ( SP_Json_Answer $a ) { $ans = $a; }
check( 'one isrc, editor: nothing to say once the number is its own', $ans->data['taken'] ?? null, array() );
$_POST = array();
$note = Songpress_Isrc::taken_html( 'QZONE2600011.' . $oa1 . ',<b>.1,QZONE2600011.0' );
check( 'one isrc: the message on a full page load links the work and escapes its name', array( substr_count( $note, '<a ' ), false !== strpos( $note, 'href="https://site.test/edit/' . $oa1 . '"' ), false !== strpos( $note, 'One Work &lt;A&gt;' ), false === strpos( $note, '<b>.1' ) ), array( 1, true, true, true ) );

// Corrections
$nvers = (int) $W->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' );
$crx   = Songpress_Corrections::apply( array( array( $ob1, 'isrc', 'QZ-ONE-26-00011' ), array( -$ob, 'isrc', 'QZONE2600011' ), array( $ob1, 'isrc', 'qz-one-26-00001' ) ), array() );
check( 'one isrc, Corrections: a taken number is skipped, no empty version is made for it, and the work that has it is named', array( $crx['codes'], (int) $W->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ) - $nvers, $has( $ob1 ), $crx['skipped'] ), array( 0, 0, array( 'QZONE2600001' ), array( 'ISRC QZ-ONE-26-00011 is already on ' . $ser( $oa1 ) . ' One Work <A>', 'ISRC QZONE2600011 is already on ' . $ser( $oa1 ) . ' One Work <A>' ) ) );

// taking the release information off an original: the number may be typed another way on another work
list( $od, $od1 ) = $one( 'One Work D' );
list( $oe, $oe1 ) = $one( 'One Work E' );
$raw( $od, 'QZ-ONE-26-00020' );
$raw( $oe1, 'QZONE2600020' );
Songpress_Songs::clear_release( $od, 1 );
check( 'one isrc, original cleared: a number another work has, typed another way, is not carried onto a version', array( $has( $od ), array_column( (array) $W->get_results( "SELECT i.song_id FROM wp_songpress_identifiers i WHERE i.kind = 'isrc' AND REPLACE(i.value,'-','') = 'QZONE2600020'" ), 'song_id' ) ), array( array(), array( $oe1 ) ) );

// bringing one work back from a backup
list( $of, $of1 ) = $one( 'One Work F' );
Songpress_Songs::replace_identifiers( $of1, array( array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00030' ), array( 'kind' => 'isrc', 'value' => 'QZ-ONE-26-00031' ), array( 'kind' => 'upc', 'value' => '888' ) ), 1 );
$ofs = $ser( $of );
$bk  = Songpress_Backup::snapshot( 'one isrc test' );
Songpress_Songs::delete( $of1 );
Songpress_Songs::replace_identifiers( $oe1, array( array( 'kind' => 'isrc', 'value' => 'QZONE2600030' ) ), 1 );
list( $bok, $bmsg ) = Songpress_Backup::restore_work( $bk, $ofs );
check( 'one isrc, brought back from a backup: a number another work has now is left out, the rest comes back', array( $bok, $has( $of1 ), $has( $of1, 'upc' ), $has( $oe1 ) ), array( true, array( 'QZ-ONE-26-00031' ), array( '888' ), array( 'QZONE2600030' ) ) );
check( 'one isrc, brought back from a backup: the message says which work has it', false !== strpos( $bmsg, 'QZ-ONE-26-00030 is already on ' . $ser( $oe1 ) . ' One Work E' ), true );

// the plain cases: the same number twice on one work, and an original that shares its own version's number
list( $og, $og1 ) = $one( 'One Work G' );
$raw( $og1, 'QZ-ONE-26-00040' );
$raw( $og1, 'QZONE2600040' );
$raw( $og, 'QZONE2600040' );
$sale( 'one-g', $og, 'QZONE2600040', 3.0 );
$sale( 'one-gx', $og, 'QZONE2600041', 1.0 );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $og, 'quarter' => '2024-Q2', 'src' => 'distrokid', 'amount' => 4.0 ) );
$sold = (float) $W->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings" );
$fresh(); // only the newest backups are kept, so counting needs an empty folder
$nb   = count( Songpress_Backup::all() );
$td   = Songpress_Isrc::tidy();
check( 'one isrc, plain cases: one copy stays, on the version, with its sales money', array( $has( $og1 ), $has( $og ), $paid( $og ), $paid( $og1 ) ), array( array( 'QZ-ONE-26-00040' ), array(), 1.0, 3.0 ) );
check( 'one isrc, plain cases: a backup first, no money lost, and a list of what changed', array( count( Songpress_Backup::all() ) - $nb, round( (float) $W->get_var( "SELECT SUM(amount) FROM wp_songpress_earnings" ) - $sold, 2 ), in_array( array( 'QZONE2600040', $ser( $og ), $ser( $og1 ) ), $td['roots'], true ), in_array( array( 'QZONE2600040', $ser( $og1 ), $ser( $og1 ) ), $td['repeats'], true ) ), array( 1, 0.0, true, true ) );
check( 'one isrc, plain cases: written in the original\'s history', false !== strpos( (string) $W->get_var( 'SELECT detail FROM wp_songpress_history WHERE song_id = ' . (int) $og . " AND action = 'codes' ORDER BY id DESC LIMIT 1" ), 'QZONE2600040' ), true );
check( 'one isrc, plain cases: only that number\'s sales move', (int) $W->get_var( "SELECT song_id FROM wp_songpress_stats WHERE row_key = 'one-gx'" ), $og );
$nb = count( Songpress_Backup::all() );
$td = Songpress_Isrc::tidy();
check( 'one isrc, plain cases: running it again finds nothing and takes no backup', array( $td['roots'], $td['repeats'], count( Songpress_Backup::all() ) - $nb ), array( array(), array(), 0 ) );
check( 'one isrc: two works that both have a number are never settled by themselves', isset( $dups()['QZONE2600001'] ), true );

// the list: one press keeps the number on the work he picks
$sale( 'one-1', $oa1, 'QZONE2600001', 5.0 );
$sale( 'one-2', $ob1, 'QZ-ONE-26-00001', 2.0 );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $oa1, 'quarter' => '2024-Q2', 'src' => 'distrokid', 'amount' => 5.0 ) );
$W->insert( 'wp_songpress_earnings', array( 'song_id' => $ob1, 'quarter' => '2024-Q2', 'src' => 'distrokid', 'amount' => 9.0 ) );
unset( $GLOBALS['opts']['songpress_isrc_report'] );
$html = Songpress_Isrc::report_html();
$li   = substr( $html, (int) strpos( $html, 'QZONE2600001' ), 3000 );
check( 'one isrc, list: shows each work with a link, its sales and a button, even before any check has run', array( false !== strpos( $li, 'href="https://site.test/edit/' . $oa1 . '"' ), false !== strpos( $li, 'href="https://site.test/edit/' . $ob1 . '"' ), false !== strpos( $li, '$5.00' ), false !== strpos( $li, '$2.00' ), substr_count( substr( $li, 0, (int) strpos( $li, '</li></ul>' ) ), 'Keep it here' ), false === strpos( $html, 'One Work <A>' ) ), array( true, true, true, true, 2, true ) );
$fresh();
$nb = count( Songpress_Backup::all() );
$kh = Songpress_Isrc::keep_here( 'QZ-ONE-26-00001', $oa1 );
check( 'one isrc, Keep it here: only the picked work has the number, and its sales money comes along', array( $has( $oa1 ), $has( $ob1 ), $paid( $oa1 ), $paid( $ob1 ), isset( $dups()['QZONE2600001'] ) ), array( array( 'QZONE2600001', 'QZONE2600011' ), array(), 7.0, 7.0, false ) );
check( 'one isrc, Keep it here: a backup first, and a message saying what moved', array( count( Songpress_Backup::all() ) - $nb, $kh[0], false !== strpos( $kh[1], $ser( $oa1 ) ), false !== strpos( $kh[1], $ser( $ob1 ) ), false !== strpos( $kh[1], '$2.00' ) ), array( 1, true, true, true, true ) );
check( 'one isrc, Keep it here: written in the history of the work that lost it', false !== strpos( (string) $W->get_var( 'SELECT detail FROM wp_songpress_history WHERE song_id = ' . (int) $ob1 . " AND action = 'codes' ORDER BY id DESC LIMIT 1" ), $ser( $oa1 ) ), true );
$nb = count( Songpress_Backup::all() );
check( 'one isrc, Keep it here: a second press, or a work that never had it, changes nothing', array( Songpress_Isrc::keep_here( 'QZONE2600001', $oa1 )[0], Songpress_Isrc::keep_here( 'QZONE2600001', $og1 )[0], Songpress_Isrc::keep_here( '', $oa1 )[0], count( Songpress_Backup::all() ) - $nb, $has( $oa1 ) ), array( false, false, false, 0, array( 'QZONE2600001', 'QZONE2600011' ) ) );

// the button on Health, and nothing is changed when no backup can be saved
class SP_Went extends Exception {}
if ( ! function_exists( 'wp_safe_redirect' ) ) { function wp_safe_redirect( $u ) { throw new SP_Went( $u ); } }
list( $oh, $oh1 ) = $one( 'One Work H' );
list( $oi, $oi1 ) = $one( 'One Work I' );
$raw( $oh1, 'QZONE2600050' );
$raw( $oi1, 'QZ-ONE-26-00050' );
$raw( $oi, 'QZONE2600050' );
$tmp0 = $GLOBALS['sp_tmp'];
$GLOBALS['sp_tmp'] = '/dev/null/none';
$kh = @Songpress_Isrc::keep_here( 'QZONE2600050', $oh1 );
$td = @Songpress_Isrc::tidy();
$GLOBALS['sp_tmp'] = $tmp0;
check( 'one isrc: when no backup can be saved, neither the button nor the one-time pass changes anything', array( $kh[0], $td['failed'], $has( $oh1 ), $has( $oi1 ), $has( $oi ) ), array( false, true, array( 'QZONE2600050' ), array( 'QZ-ONE-26-00050' ), array( 'QZONE2600050' ) ) );
$press = function ( $code, $id ) { $_POST = array( 'isrc' => $code, 'song_id' => (string) $id ); try { Songpress_Health::handle_isrc_keep(); } catch ( SP_Went $e ) { return rawurldecode( rawurldecode( $e->getMessage() ) ); /* the stand-in add_query_arg() encodes once more */ } return ''; };
$went = $press( 'QZONE2600050', $oh1 );
check( 'one isrc, the button: the number stays on the picked work alone', array( $has( $oh1 ), $has( $oi1 ), $has( $oi ) ), array( array( 'QZONE2600050' ), array(), array() ) );
check( 'one isrc, the button: back to the list on Health with a message saying what was done', array( false !== strpos( $went, 'sp_page=health' ), false !== strpos( $went, 'i_ok=QZONE2600050 is now only on ' . $ser( $oh1 ) ), '#sp-isrc' === substr( $went, -8 ) ), array( true, true, true ) );
check( 'one isrc, the button: a second press says nothing changed', false !== strpos( $press( 'QZONE2600050', $oh1 ), 'i_err=Nothing changed' ), true );
$_POST = array();

require __DIR__ . '/unique-off.php'; // Unique turned off on every version, once
require __DIR__ . '/put-back.php'; // and what that replaced in a version's own fields, put back once
require __DIR__ . '/field-levels.php'; // where each field can be edited, and what goes down to versions
require __DIR__ . '/field-ticks.php'; // the same with the ticks as they are, and what an original and its versions share
require __DIR__ . '/shared-save.php'; // and saving from the pages: the editor, phone, sessions, chart writer, serial box, bulk edit
require __DIR__ . '/shared-safe.php'; // and what that must never lose or overwrite
require __DIR__ . '/other-titles.php'; // versions' release titles in their original's Other titles
require __DIR__ . '/release-check.php'; // what a version still lacks before release
require __DIR__ . '/archive-names.php'; // how folders and files are named in the Songwriting Archive
require __DIR__ . '/release-kit.php'; // the release kit for DistroKid
array_map( 'unlink', array_filter( glob( Songpress_Backup::dir() . '/*' ), 'is_file' ) ); // so many were taken above in one second that the next one could be the one cleared away
require __DIR__ . '/root-codes.php'; // a new original keeps its UPC and DistroKid numbers
require __DIR__ . '/no-suno.php'; // a tool is no performer, writer or publisher
require __DIR__ . '/backup-copies.php'; // copies of the backups kept on a Mac
require __DIR__ . '/licenses.php'; // when a cover's license ends, the list and the reminders
require __DIR__ . '/not-paid.php'; // released songs with nothing yet from MLC or ASCAP
require __DIR__ . '/recording-filings.php'; // where each recording stands at SoundExchange
require __DIR__ . '/soundex-catalog.php'; // SoundExchange's catalog file loaded into that list
require __DIR__ . '/split-check.php'; // signed agreements whose song has other writers or shares now
require __DIR__ . '/guide.php'; // the publishing guide: each song's next step, the societies and the walk-throughs
if ( getenv( 'SP_KIT_PAGES' ) ) { require __DIR__ . '/kit-pages.php'; } // the release kit's screens as files, for tests/kit-pages.sh
require __DIR__ . '/reg-files.php'; // the files for The MLC and SoundExchange, and ASCAP's sheets
require __DIR__ . '/statement-readers.php'; // ASCAP's two CSV files and CCLI's payout packages
require __DIR__ . '/share-gaps.php'; // people's shares against statement income: deleting, bringing back, and the list of songs
require __DIR__ . '/early-mlc.php'; // MLC money from before the first statement: listed, taken out, and put back
require __DIR__ . '/merge-songs.php'; // the same song entered twice: found by its numbers, merged, and undone
require __DIR__ . '/number-fixes.php'; // publishing numbers put right from a file, and put back
require __DIR__ . '/register-page.php'; // Settings > Register: songs that miss a number, and saving from there
require __DIR__ . '/lowest-number.php'; // a new song gets the lowest number nobody has
require __DIR__ . '/mlc-works.php'; // duplicates at The MLC: merged only when the same song
require __DIR__ . '/money-follows.php'; // what a changed title or number does to statement money

exec( 'rm -rf ' . escapeshellarg( $GLOBALS['sp_tmp'] ) );
echo $fail ? "\n$fail of $n failed\n" : "All $n checks passed\n";
exit( $fail ? 1 : 0 );
