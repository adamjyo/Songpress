<?php
/**
 * Photo to ChordPro: read a photo of a chord chart, lead sheet or lyric sheet and write it as ChordPro.
 *
 * A button in the ChordPro tool (and in the Transcriber and the work editor's ChordPro box, which are the same tool). The
 * browser shrinks the photo to a JPEG first (assets/photochart.js) and posts it here. This class sends it to Groq's vision
 * model with the site's own Groq key (the one the Transcriber uses), and hands the ChordPro text back to the browser, which
 * puts it in the editor to be checked. The key never reaches the browser. Nothing is stored: the photo stays in PHP's own
 * upload folder for the length of the request and PHP removes it when the request ends.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_PhotoChart {

	const ENDPOINT   = 'https://api.groq.com/openai/v1/chat/completions';
	const MODEL      = 'qwen/qwen3.8-27b';
	const MAX        = 4000000; // bytes per photo, after the browser has shrunk it (usually well under 1 MB)
	const MAX_PHOTOS = 3;       // the model takes at most three pictures in one request
	const NO_SONG    = 'NO_SONG';
	const MAX_TEXT   = 40000;   // characters of a Word document's text

	public static function init() {
		add_action( 'wp_ajax_songpress_photo_chart', array( __CLASS__, 'ajax' ) );
	}

	/** What the browser needs, or null when this person may not use it (the tool is public; the key is the site's). */
	public static function config() {
		if ( ! Songpress_Transcriber::can_use() ) {
			return null;
		}
		return array(
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'songpress_photo' ),
			'hasKey'   => Songpress_Transcriber::has_key(),
			'settings' => Songpress_Caps::can( 'settings' ) ? Songpress_Screens::url( 'settings' ) : '',
			'max'      => self::MAX,
			'count'    => self::MAX_PHOTOS,
			'pdfjs'    => SONGPRESS_URL . 'assets/vendor/pdfjs/',
		);
	}

	/* ---------- pure parts, tested in tests/run.php ---------- */

	/** What the model is told. */
	public static function prompt() {
		return implode( "\n", array(
			'You read photos of songs: chord charts, lead sheets, and printed or handwritten lyric sheets with chords written above the words. Write the song out in ChordPro and nothing else.',
			'',
			'Chords:',
			'- Put each chord in square brackets right before the syllable it sits above in the photo, inside the lyric line: [G]Amazing [C]grace, how [G]sweet the [D]sound.',
			'- A chord above the middle of a word goes inside the word: Hal[D]lelujah.',
			'- Copy chord names exactly as written: G/B, F#m7, Bb, Csus4, D2, Am(add9). Do not transpose or simplify.',
			'- Chords on a line with no words (an intro or a turnaround) go on their own line, each in brackets: [G] [D] [Em] [C]. Keep bar lines or repeat signs as plain text if they are written.',
			'',
			'Song details, at the top, one tag to a line, only when the page shows them:',
			'- {title: ...}, and {subtitle: ...} for a second line of the title. Never put a person in the subtitle.',
			'- {composer: ...} for each writer, one line per person ("Words and music by", or names with no label under the title), {lyricist: ...} for someone who wrote only the words, {arranger: ...} for an arranger, {artist: ...} for whoever performs or recorded it.',
			'- {key: ...}, {tempo: ...}, {time: ...}, {capo: ...}.',
			'- {copyright: ...} for each copyright line. {meta: ccli ...} for a CCLI song number, {meta: iswc ...} for an ISWC.',
			'',
			'Sections, only when the page labels them or clearly sets them apart:',
			'- Verse: {start_of_verse: Verse 1} ... {end_of_verse}',
			'- Chorus: {start_of_chorus} ... {end_of_chorus} (add a label if it has one: {start_of_chorus: Chorus 2})',
			'- Bridge: {start_of_bridge} ... {end_of_bridge}',
			'- Intro, Pre-Chorus, Interlude, Instrumental, Tag, Outro, Ending: {start_of_intro} ... {end_of_intro}, {start_of_prechorus} ... {end_of_prechorus}, and so on.',
			'- Guitar tab goes between {start_of_tab} and {end_of_tab}, exactly as written.',
			'- Leave a blank line between sections. Unlabeled stanzas are just lines with a blank line between them.',
			'- Notes such as "x2", "Repeat Chorus", "Slowly" or "To Coda" become {comment: ...}.',
			'',
			'Words:',
			'- Copy the words exactly as written, with the same line breaks. Do not correct, complete, add or translate anything.',
			'- If a word cannot be read, write your best guess followed by (?).',
			'- Several photos are pages of one song, in order.',
			'',
			'Sometimes you get the plain text of a document instead of a photo. Then a line made only of chord names sits above the lyric line it belongs to: put each chord before the syllable under it, going by the spaces and tabs that line it up. Everything above still applies.',
			'',
			'Answer with the ChordPro text only: no explanation and no code fences. If there is no song in the photo, answer only ' . self::NO_SONG . '.',
		) );
	}

	/** The request for the service: the prompt and up to three pictures as data: addresses. */
	public static function body( array $images ) {
		$content = array( array( 'type' => 'text', 'text' => 1 < count( $images ) ? 'These photos are the pages of one song, in order. Write it in ChordPro.' : 'Write the song in this photo in ChordPro.' ) );
		foreach ( array_slice( $images, 0, self::MAX_PHOTOS ) as $img ) {
			$content[] = array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $img['mime'] . ';base64,' . base64_encode( $img['bytes'] ) ) );
		}
		return array(
			'model'                 => self::MODEL,
			'messages'              => array(
				array( 'role' => 'system', 'content' => self::prompt() ),
				array( 'role' => 'user', 'content' => $content ),
			),
			'temperature'           => 0.2,
			'max_completion_tokens' => 8000,
			'reasoning_format'      => 'hidden',
		);
	}

	/** A Word document's text as sent from the browser: plain lines, no control characters, at most MAX_TEXT characters. */
	public static function text_in( $raw ) {
		$t = str_replace( array( "\r\n", "\r" ), "\n", (string) $raw );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $t, 'UTF-8' ) ) {
			$t = mb_convert_encoding( $t, 'UTF-8', 'UTF-8' );
		}
		$t = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/u', '', $t );
		$t = trim( (string) $t );
		return function_exists( 'mb_substr' ) ? mb_substr( $t, 0, self::MAX_TEXT ) : substr( $t, 0, self::MAX_TEXT );
	}

	/** The request for a document's text in place of pictures. */
	public static function body_text( $text ) {
		$b = self::body( array() );
		$b['messages'][1]['content'] = "Write the song in this document in ChordPro. The document's text:\n\n" . $text;
		return $b;
	}

	/** The picture type from its first bytes: image/jpeg, image/png or image/webp, else ''. Never trusts the name or the browser. */
	public static function sniff( $bytes ) {
		$b = (string) $bytes;
		if ( "\xFF\xD8\xFF" === substr( $b, 0, 3 ) ) {
			return 'image/jpeg';
		}
		if ( "\x89PNG\r\n\x1A\n" === substr( $b, 0, 8 ) ) {
			return 'image/png';
		}
		if ( 'RIFF' === substr( $b, 0, 4 ) && 'WEBP' === substr( $b, 8, 4 ) ) {
			return 'image/webp';
		}
		return '';
	}

	/** The model's text out of the service's answer, or null. */
	public static function content_from( $json ) {
		$d = is_array( $json ) ? $json : json_decode( (string) $json, true );
		$c = is_array( $d ) && isset( $d['choices'][0]['message']['content'] ) ? $d['choices'][0]['message']['content'] : null;
		return is_string( $c ) ? $c : null;
	}

	/** Tidy the model's answer into ChordPro: no thinking, no code fences, no talk before the song, Unix line ends. '' for no song. */
	public static function clean( $text ) {
		$t = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$t = preg_replace( '#<think>.*?</think>#s', '', $t );
		$t = preg_replace( '#^.*?</think>#s', '', $t ); // a thought whose opening tag was cut off
		if ( preg_match( '/```[a-z]*\n(.*?)\n?```/s', $t, $m ) ) {
			$t = $m[1];
		}
		$t = trim( $t );
		if ( '' === $t || self::NO_SONG === strtoupper( trim( $t, " .\n" ) ) ) {
			return '';
		}
		$lines = explode( "\n", $t );
		// a line of talk before the song ("Here is the song in ChordPro:", "Sure!"), but never a lyric such as "Here comes the sun:"
		while ( count( $lines ) > 1 && preg_match( '/^(?:(?:sure|certainly)[!,.]\s*(?:here\b.*)?|.*\bchord ?pro\b.*:\s*)$/i', trim( $lines[0] ) ) ) {
			array_shift( $lines );
		}
		$t = trim( implode( "\n", array_map( 'rtrim', $lines ) ) );
		$t = preg_replace( "/\n{3,}/", "\n\n", $t );
		return mb_substr( $t, 0, 30000 );
	}

	/** $_FILES['photo'] as a list of single files, for one photo or several (photo[]). */
	public static function files( $f ) {
		if ( ! is_array( $f ) || ! isset( $f['tmp_name'] ) ) {
			return array();
		}
		if ( ! is_array( $f['tmp_name'] ) ) {
			return array( $f );
		}
		$out = array();
		foreach ( array_keys( $f['tmp_name'] ) as $i ) {
			$out[] = array(
				'tmp_name' => $f['tmp_name'][ $i ],
				'size'     => (int) ( $f['size'][ $i ] ?? 0 ),
				'error'    => (int) ( $f['error'][ $i ] ?? 0 ),
			);
		}
		return $out;
	}

	/* ---------- the request ---------- */

	public static function ajax() {
		check_ajax_referer( 'songpress_photo', 'n' );
		if ( ! Songpress_Transcriber::can_use() ) {
			wp_send_json_error( array( 'msg' => __( 'Log in to read a photo.', 'songpress' ) ), 403 );
		}
		$key = (string) get_option( Songpress_Transcriber::KEY, '' );
		if ( '' === $key ) {
			wp_send_json_error( array( 'msg' => __( 'No Groq key is set yet. A manager can add it in SongPress Settings (the same key the Transcriber uses).', 'songpress' ), 'nokey' => true ) );
		}
		$files = self::files( $_FILES['photo'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$doc   = ! $files && isset( $_POST['text'] ) ? self::text_in( wp_unslash( $_POST['text'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( null !== $doc ) {
			if ( '' === $doc ) {
				wp_send_json_error( array( 'msg' => __( 'There was nothing to read in that document.', 'songpress' ) ) );
			}
			$files = array();
		} elseif ( ! $files ) {
			wp_send_json_error( array( 'msg' => __( 'The photo did not arrive. It may be larger than the server allows.', 'songpress' ) ) );
		}
		if ( count( $files ) > self::MAX_PHOTOS ) {
			wp_send_json_error( array( 'msg' => sprintf( /* translators: %d: number */ __( 'Choose at most %d photos at a time.', 'songpress' ), self::MAX_PHOTOS ) ) );
		}
		$images = array();
		foreach ( $files as $f ) {
			if ( ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
				wp_send_json_error( array( 'msg' => __( 'The photo did not arrive. It may be larger than the server allows.', 'songpress' ) ) );
			}
			if ( (int) $f['size'] > self::MAX || filesize( $f['tmp_name'] ) > self::MAX ) {
				wp_send_json_error( array( 'msg' => __( 'That photo is too large. Try a smaller one.', 'songpress' ) ) );
			}
			$bytes = file_get_contents( $f['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$mime  = self::sniff( $bytes );
			if ( '' === $mime || false === @getimagesizefromstring( $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				wp_send_json_error( array( 'msg' => __( 'That file is not a photo SongPress can read. Use a JPEG, PNG or WebP picture.', 'songpress' ) ) );
			}
			$images[] = array( 'mime' => $mime, 'bytes' => $bytes );
		}
		$res = wp_remote_post( self::ENDPOINT, array(
			'timeout' => 150,
			'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( null !== $doc ? self::body_text( $doc ) : self::body( $images ) ),
		) );
		unset( $images, $bytes, $doc );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'msg' => sprintf( /* translators: %s: error */ __( 'Could not reach the photo reader: %s', 'songpress' ), $res->get_error_message() ) ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = wp_remote_retrieve_body( $res );
		if ( 401 === $code || 403 === $code ) {
			wp_send_json_error( array( 'msg' => __( 'Groq refused the key. A manager can paste a new one in SongPress Settings.', 'songpress' ), 'badkey' => true ) );
		}
		if ( 429 === $code ) {
			wp_send_json_error( array( 'msg' => __( 'The free Groq service is at its limit for now. Try again in a few minutes.', 'songpress' ) ) );
		}
		if ( 413 === $code ) {
			wp_send_json_error( array( 'msg' => __( 'That photo is too large for the photo reader. Try a smaller one.', 'songpress' ) ) );
		}
		$text = 200 === $code ? self::content_from( $body ) : null;
		if ( null === $text ) {
			$d   = json_decode( $body, true );
			$why = is_array( $d ) && ! empty( $d['error']['message'] ) ? (string) $d['error']['message'] : 'HTTP ' . $code;
			wp_send_json_error( array( 'msg' => sprintf( /* translators: %s: reason */ __( 'The photo reader could not use that photo: %s', 'songpress' ), $why ) ) );
		}
		$pro = self::clean( $text );
		if ( '' === $pro ) {
			wp_send_json_error( array( 'msg' => __( 'No song was found. For a photo, try a closer, straighter, well-lit photo of the page.', 'songpress' ) ) );
		}
		Songpress_Audit::log( 'tools', $files ? 'Read a song from a photo' : 'Read a song from a document', '', array( 'photos' => count( $files ) ) );
		wp_send_json_success( array( 'chordpro' => $pro ) );
	}
}
