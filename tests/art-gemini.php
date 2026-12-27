<?php
// The Art studio's Google pictures: what is asked of Google, and what is done with its answer. A stand-in
// plays Google, so no key and no network. Run: php tests/art-gemini.php
error_reporting( E_ALL );
$tmp_root = sys_get_temp_dir() . '/songpress-art-' . getmypid();
foreach ( array( 'file', 'image', 'media' ) as $f ) {
	@mkdir( $tmp_root . '/wp-admin/includes', 0777, true );
	file_put_contents( $tmp_root . '/wp-admin/includes/' . $f . '.php', '<?php' );
}
register_shutdown_function( function () use ( $tmp_root ) {
	array_map( 'unlink', glob( $tmp_root . '/wp-admin/includes/*.php' ) );
	rmdir( $tmp_root . '/wp-admin/includes' );
	rmdir( $tmp_root . '/wp-admin' );
	rmdir( $tmp_root );
} );
define( 'ABSPATH', $tmp_root . '/' );
define( 'SONGPRESS_VERSION', 'test' );

class Songpress_Caps { public static function can( $c ) { return true; } }
class WP_Error { public $m; public function __construct( $c = '', $m = '' ) { $this->m = $m; } public function get_error_message() { return $this->m; } }
class Answered extends Exception { public $ok; public $data; public $status; public function __construct( $ok, $data, $status ) { parent::__construct(); $this->ok = $ok; $this->data = $data; $this->status = $status; } }

$options = array(); $asked = array(); $answers = array(); $kept = array(); $filters = array();
function get_option( $k, $d = false ) { global $options; return $options[ $k ] ?? $d; }
function apply_filters( $h, $v ) { global $filters; return $filters[ $h ] ?? $v; }
function __( $s, $d = '' ) { return $s; }
function check_ajax_referer( ...$a ) { return true; }
function wp_unslash( $v ) { return $v; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_post( $url, $args ) { global $asked, $answers; $asked[] = array( 'url' => $url, 'args' => $args ); return array_shift( $answers ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_send_json_error( $d, $s = 200 ) { throw new Answered( false, $d, $s ); }
function wp_send_json_success( $d ) { throw new Answered( true, $d, 200 ); }
function wp_tempnam( $n ) { return tempnam( sys_get_temp_dir(), 'spart' ); }
function media_handle_sideload( $f, $p ) { global $kept; $kept[] = array( 'name' => $f['name'], 'bytes' => file_get_contents( $f['tmp_name'] ) ); unlink( $f['tmp_name'] ); return count( $kept ); }
function update_post_meta( ...$a ) { return true; }
function wp_get_attachment_url( $id ) { return 'https://example.test/' . $id; }
require __DIR__ . '/../includes/class-art.php';

$fail = 0; $n = 0;
function check( $name, $got, $want ) {
	global $fail, $n; $n++;
	if ( $got !== $want ) { $fail++; echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}
function google( $parts, $code = 200 ) { return array( 'code' => $code, 'body' => json_encode( array( 'candidates' => array( array( 'content' => array( 'parts' => $parts ), 'finishReason' => 'STOP' ) ) ) ) ); }
function refuses( $code, $message ) { return array( 'code' => $code, 'body' => json_encode( array( 'error' => array( 'code' => $code, 'message' => $message ) ) ) ); }
function picture( $bin, $mime = 'image/png', $more = array() ) { return $more + array( 'inlineData' => array( 'mimeType' => $mime, 'data' => base64_encode( $bin ) ) ); }
/** One press of Generate with Google chosen. */
function press( $google, $key = 'test-key' ) {
	global $options, $asked, $answers, $kept;
	$options = array( 'songpress_gemini_key' => $key ); $asked = array(); $answers = $google; $kept = array();
	$_POST = array( 'provider' => 'gemini', 'prompt' => 'a red barn at dusk' );
	try { Songpress_Art::ajax_generate(); } catch ( Answered $a ) { return $a; }
	return null;
}

$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' );
$jpg  = base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' );
$png2 = $png . 'draft'; // still a picture, told apart by its bytes

// What Google is asked for.
$a = press( array( google( array( picture( $png ) ) ), google( array( picture( $png ) ) ), google( array( picture( $png ) ) ) ) );
check( 'three pictures per press', array( $a->ok, count( $asked ), count( $a->data['images'] ) ), array( true, 3, 3 ) );
check( 'the newer model is asked, by its full name', $asked[0]['url'], 'https://generativelanguage.googleapis.com/v1beta/models/gemini-nano-banana-3:generateContent' );
$b = json_decode( $asked[0]['args']['body'], true );
check( 'a square picture of the 1K size, no words back, and as little thinking as it allows', $b['generationConfig'], array( 'responseModalities' => array( 'IMAGE' ), 'imageConfig' => array( 'aspectRatio' => '1:1', 'imageSize' => '1K' ), 'thinkingConfig' => array( 'thinkingLevel' => 'MINIMAL' ) ) );
check( 'one press waits two minutes at most, all three pictures together', array( $asked[0]['args']['timeout'], $asked[2]['args']['timeout'] <= 120 ), array( 120, true ) );
check( 'the description goes as he wrote it', $b['contents'], array( array( 'parts' => array( array( 'text' => 'a red barn at dusk' ) ) ) ) );
check( 'the key goes in the header, never in the address', array( $asked[0]['args']['headers']['x-goog-api-key'], strpos( $asked[0]['url'], 'test-key' ) ), array( 'test-key', false ) );
check( 'the model can still be changed by a filter', ( function () use ( $png ) {
	global $filters, $asked;
	$filters = array( 'songpress_art_gemini_model' => 'gemini-3.1-flash-lite-image' );
	press( array( google( array( picture( $png ) ) ), google( array( picture( $png ) ) ), google( array( picture( $png ) ) ) ) );
	$filters = array();
	return substr( $asked[0]['url'], strpos( $asked[0]['url'], 'models/' ) );
} )(), 'models/gemini-3.1-flash-lite-image:generateContent' );

// What is done with its answer.
$think = array( array( 'text' => 'Planning the barn', 'thought' => true ), picture( $png2, 'image/png', array( 'thought' => true ) ), picture( $png, 'image/png', array( 'thoughtSignature' => 'abc' ) ) );
$a = press( array( google( $think ), google( $think ), google( $think ) ) );
check( 'the drafts it makes while thinking are not kept, the finished picture is', array_map( function ( $k ) { return $k['bytes']; }, $kept ), array( $png, $png, $png ) );
$a = press( array( google( array( array( 'text' => 'Here is your barn' ), picture( $jpg, 'image/jpeg' ) ) ), google( array( picture( $jpg, 'image/jpeg' ) ) ), google( array( picture( $jpg, 'image/jpeg' ) ) ) ) );
check( 'words before the picture do no harm, and a JPEG is kept as one', array( count( $kept ), substr( $kept[0]['name'], -4 ) ), array( 3, '.jpg' ) );
$a = press( array( google( array( picture( $png ) ) ), google( array( array( 'text' => 'I cannot draw that' ) ) ), google( array( picture( $png ) ) ) ) );
check( 'one answer without a picture leaves the other two', array( $a->ok, count( $kept ) ), array( true, 2 ) );
$a = press( array( google( array() ), google( array() ), google( array() ) ) );
check( 'no picture at all says so', array( $a->ok, $a->data['message'], $a->status ), array( false, 'No picture came back (Google answered 200). Try again.', 502 ) );
$a = press( array( google( array( picture( $png ) ) ), refuses( 429, 'Too many requests.' ) ) );
check( 'pictures made before a refusal are kept, and it stops asking', array( $a->ok, count( $kept ), count( $asked ) ), array( true, 1, 2 ) );
$a = press( array( refuses( 429, 'You exceeded your current quota.' ) ) );
check( "a refusal shows Google's own words", array( $a->ok, $a->data['message'], $a->status, count( $asked ) ), array( false, 'You exceeded your current quota.', 429, 1 ) );
$a = press( array( refuses( 400, 'API key not valid.' ) ) );
check( 'a wrong key is named as one', $a->data['message'], 'Google did not accept the key. API key not valid.' );
$a = press( array( new WP_Error( 'http', 'Timed out' ) ) );
check( 'no connection says why', array( $a->ok, $a->data['message'], $a->status ), array( false, 'Timed out', 502 ) );
$a = press( array(), '' );
check( 'without a key nothing is sent', array( $a->ok, $a->data['need_key'], count( $asked ) ), array( false, true, 0 ) );

$filters = array( 'songpress_art_gemini_seconds' => 15 ); // the time is nearly up once the first picture is in
$a = press( array( google( array( picture( $png ) ) ), google( array( picture( $png ) ) ), google( array( picture( $png ) ) ) ) );
$filters = array();
check( 'when Google is slow, the pictures already made are kept and no more are paid for', array( $a->ok, count( $kept ), count( $asked ) ), array( true, 1, 1 ) );

check( 'the price shown is the new one', Songpress_Art::PROVIDERS['gemini'], 'Google Nano Banana 3, Gemini image (about 3.7 cents a picture)' );

echo $fail ? "$fail of $n FAILED\n" : "All $n passed\n";
exit( $fail ? 1 : 0 );
