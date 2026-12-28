<?php
/**
 * A work's details written into its MP3 file (ID3v2.3 tags), so the file in the Media Library, and every copy anyone
 * downloads, carries them: title, performer, band, album, writers, publishers, genre, tempo, key, year, ISRC, ISWC,
 * UPC, the SongPress number, the lyrics and the cover art.
 *
 * It runs in the background a minute after a save (the editor saves as you type), and only rewrites the file when
 * what would go in it changed. Only the tag at the start of the file is replaced; the sound itself is never touched.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Tags {

	const HOOK = 'songpress_tag_audio';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'write_song' ) );
	}

	/** Tag the work's MP3 a minute from now (once, however many saves happen meanwhile). */
	public static function queue( $song_id ) {
		$args = array( (int) $song_id );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK, $args );
		}
	}

	/** The text frames for a work: ID3 frame id => text. Empty ones are left out. */
	public static function frames( $s, array $credits, array $codes, $band = '' ) {
		$who = array( 'writer' => array(), 'publisher' => array(), 'performer' => array(), 'label' => array() );
		foreach ( $credits as $c ) {
			$c = (object) $c;
			if ( isset( $who[ $c->role ] ) && '' !== trim( (string) $c->name ) && ! in_array( trim( $c->name ), $who[ $c->role ], true ) ) {
				$who[ $c->role ][] = trim( (string) $c->name );
			}
		}
		$code = array();
		foreach ( $codes as $c ) {
			$c = (object) $c;
			if ( '' !== trim( (string) $c->value ) && ! isset( $code[ $c->kind ] ) ) {
				$code[ $c->kind ] = trim( (string) $c->value );
			}
		}
		$band  = '' !== trim( (string) $band ) ? trim( (string) $band ) : trim( (string) ( $s->artist ?? '' ) );
		$title = (int) ( $s->version_no ?? 0 ) > 0 && '' !== trim( (string) ( $s->release_title ?? '' ) ) ? $s->release_title : ( $s->title ?? '' );
		$year  = '';
		foreach ( array( 'release_date', 'production_date', 'copyright_date', 'writing_date' ) as $f ) {
			if ( '' === $year && preg_match( '/^(\d{4})/', (string) ( $s->$f ?? '' ), $m ) ) {
				$year = $m[1];
			}
		}
		$tempo = (int) round( (float) ( $s->tempo ?? 0 ) );
		$f = array(
			'TIT2' => $title,
			'TPE1' => $who['performer'] ? implode( ' / ', $who['performer'] ) : $band,
			'TPE2' => $band,
			'TALB' => $s->album ?? '',
			'TCOM' => implode( ' / ', $who['writer'] ),
			'TEXT' => implode( ' / ', $who['writer'] ), // lyricists: the writers
			'TPUB' => implode( ' / ', $who['publisher'] ? $who['publisher'] : $who['label'] ),
			'TCON' => $s->genre ?? '',
			'TBPM' => $tempo > 0 ? (string) $tempo : '',
			'TKEY' => mb_substr( trim( (string) ( $s->musical_key ?? '' ) ), 0, 3 ),
			'TYER' => $year,
			'TSRC' => $code['isrc'] ?? '',
			'TXXX:ISWC'    => $code['iswc'] ?? '',
			'TXXX:BARCODE' => $code['upc'] ?? '',
			'TXXX:SONGPRESS' => (string) ( $s->serial ?? '' ),
			'USLT' => (string) ( $s->lyrics ?? '' ),
		);
		return array_filter( array_map( function ( $v ) {
			return trim( (string) $v );
		}, $f ), 'strlen' );
	}

	/* ---------- writing ID3v2.3 ---------- */

	private static function u16( $s ) {
		return "\xFF\xFE" . mb_convert_encoding( (string) $s, 'UTF-16LE', 'UTF-8' );
	}

	private static function frame( $id, $body ) {
		return $id . pack( 'N', strlen( $body ) ) . "\x00\x00" . $body;
	}

	/**
	 * The frames already in a file that SongPress does not write (a link, a comment, lyrics or a cover the work has
	 * none of), turned into ID3v2.3 frames so they are kept. Compressed or encrypted frames, and text in UTF-8 (which
	 * v2.3 cannot hold), are left out. $have: the frame ids being written (TXXX as "TXXX:description").
	 */
	public static function old_frames( $data, array $have ) {
		if ( strlen( $data ) < 10 || 'ID3' !== substr( $data, 0, 3 ) ) {
			return '';
		}
		$ver  = ord( $data[3] );
		$b    = substr( $data, 6, 4 );
		$size = ( ( ord( $b[0] ) & 0x7F ) << 21 ) | ( ( ord( $b[1] ) & 0x7F ) << 14 ) | ( ( ord( $b[2] ) & 0x7F ) << 7 ) | ( ord( $b[3] ) & 0x7F );
		if ( ! in_array( $ver, array( 3, 4 ), true ) || ( ord( $data[5] ) & 0xC0 ) ) {
			return ''; // v2.2, or unsynchronised / with an extended header: not read
		}
		$skip = array_flip( array_keys( $have ) );
		if ( isset( $skip['TYER'] ) ) {
			$skip += array( 'TDRC' => 1, 'TDAT' => 1, 'TIME' => 1, 'TRDA' => 1 );
		}
		$out = '';
		$p   = 10;
		$end = min( strlen( $data ), 10 + $size );
		while ( $p + 10 <= $end ) {
			$id = substr( $data, $p, 4 );
			if ( ! preg_match( '/^[A-Z0-9]{4}$/', $id ) ) {
				break; // padding
			}
			$sb = substr( $data, $p + 4, 4 );
			$n  = 4 === $ver ? ( ( ( ord( $sb[0] ) & 0x7F ) << 21 ) | ( ( ord( $sb[1] ) & 0x7F ) << 14 ) | ( ( ord( $sb[2] ) & 0x7F ) << 7 ) | ( ord( $sb[3] ) & 0x7F ) ) : unpack( 'N', $sb )[1];
			$fl = ord( $data[ $p + 9 ] );
			$body = substr( $data, $p + 10, $n );
			$p   += 10 + $n;
			if ( $n <= 0 || $fl || in_array( $id, array( 'TDRL', 'TDOR', 'TDEN', 'TDTG', 'TSOP', 'TSOA', 'TSOT', 'TIPL', 'TMCL', 'TMOO', 'TPRO', 'TSST', 'ASPI', 'EQU2', 'RVA2', 'SEEK', 'SIGN' ), true ) ) {
				continue; // v2.4-only frames, or frames with flags
			}
			$key = $id;
			if ( 'TXXX' === $id ) {
				$key = 'TXXX:' . self::txxx_name( $body );
			}
			if ( isset( $skip[ $key ] ) || ( 'APIC' === $id && isset( $skip['APIC'] ) ) ) {
				continue;
			}
			if ( 'TDRC' === $id ) { // a v2.4 date: keep its year
				if ( ! preg_match( '/(\d{4})/', self::text_of( $body ), $m ) ) {
					continue;
				}
				$id   = 'TYER';
				$body = "\x00" . $m[1];
			}
			if ( in_array( $id, array( 'TPE1', 'TPE2', 'TPE3', 'TPE4', 'TCOM', 'TEXT', 'TPUB', 'TOPE', 'TOLY' ), true ) ) {
				$who = trim( self::text_of( $body ), "\x00 " );
				$now = Songpress_NotPeople::clean( $who );
				if ( '' === $now ) {
					continue; // a tool (Suno) is nobody: not kept from the file either
				}
				if ( $now !== $who ) {
					$body = "\x01" . self::u16( $now );
				}
			}
			if ( ( 'T' === $id[0] || in_array( $id, array( 'COMM', 'USLT' ), true ) ) && ord( $body[0] ) > 1 ) {
				continue; // UTF-8 text: v2.3 cannot hold it
			}
			$out .= self::frame( $id, $body );
		}
		return $out;
	}

	private static function text_of( $body ) {
		$e = ord( $body[0] );
		$t = substr( $body, 1 );
		return 1 === $e ? (string) mb_convert_encoding( $t, 'UTF-8', 'UTF-16' ) : ( 2 === $e ? (string) mb_convert_encoding( $t, 'UTF-8', 'UTF-16BE' ) : (string) $t );
	}

	private static function txxx_name( $body ) {
		$e = ord( $body[0] );
		$t = substr( $body, 1 );
		if ( 1 === $e || 2 === $e ) {
			for ( $i = 0; $i + 1 < strlen( $t ); $i += 2 ) {
				if ( "\x00\x00" === substr( $t, $i, 2 ) ) {
					return trim( (string) mb_convert_encoding( substr( $t, 0, $i ), 'UTF-8', 1 === $e ? 'UTF-16' : 'UTF-16BE' ) );
				}
			}
			return '';
		}
		return trim( (string) strtok( $t, "\x00" ) );
	}

	/** The whole tag: header, frames, the cover (jpeg or png bytes), any kept frames and some padding. */
	public static function build( array $frames, $art = '', $art_mime = 'image/jpeg', $keep = '' ) {
		$out = '';
		foreach ( $frames as $id => $text ) {
			if ( 0 === strpos( $id, 'TXXX:' ) ) {
				$out .= self::frame( 'TXXX', "\x01" . self::u16( substr( $id, 5 ) ) . "\x00\x00" . self::u16( $text ) );
			} elseif ( 'USLT' === $id ) {
				$out .= self::frame( 'USLT', "\x01eng" . self::u16( '' ) . "\x00\x00" . self::u16( str_replace( "\r\n", "\n", $text ) ) );
			} else {
				$out .= self::frame( $id, "\x01" . self::u16( $text ) );
			}
		}
		if ( '' !== (string) $art ) {
			$out .= self::frame( 'APIC', "\x00" . $art_mime . "\x00\x03" . "\x00" . $art ); // front cover, no description
		}
		$out .= $keep . str_repeat( "\x00", 1024 ); // padding
		$n    = strlen( $out );
		$size = chr( ( $n >> 21 ) & 0x7F ) . chr( ( $n >> 14 ) & 0x7F ) . chr( ( $n >> 7 ) & 0x7F ) . chr( $n & 0x7F ); // syncsafe
		return 'ID3' . "\x03\x00\x00" . $size . $out;
	}

	/** The file's bytes with any ID3v2 tags at the start and the ID3v1 tag at the end taken off. */
	public static function strip( $data ) {
		while ( strlen( $data ) > 10 && 'ID3' === substr( $data, 0, 3 ) ) {
			$b    = substr( $data, 6, 4 );
			$size = ( ( ord( $b[0] ) & 0x7F ) << 21 ) | ( ( ord( $b[1] ) & 0x7F ) << 14 ) | ( ( ord( $b[2] ) & 0x7F ) << 7 ) | ( ord( $b[3] ) & 0x7F );
			$size += 10 + ( ( ord( $data[5] ) & 0x10 ) ? 10 : 0 ); // a footer
			if ( $size >= strlen( $data ) ) {
				break;
			}
			$data = substr( $data, $size );
		}
		if ( strlen( $data ) > 128 && 'TAG' === substr( $data, -128, 3 ) ) {
			$data = substr( $data, 0, -128 );
		}
		return $data;
	}

	/** Write the tag into an MP3 on disk, through a temporary copy. True when written. */
	public static function write_file( $path, $frames, $cover = null ) {
		$data = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( false === $data || strlen( $data ) < 1024 ) {
			return false;
		}
		$have = $frames + ( $cover ? array( 'APIC' => 1 ) : array() );
		$tag  = self::build( $frames, $cover ? $cover[0] : '', $cover ? $cover[1] : 'image/jpeg', self::old_frames( $data, $have ) );
		$sound = self::strip( $data );
		if ( strlen( $sound ) < 512 ) {
			return false;
		}
		$tmp = $path . '.sptag';
		if ( false === @file_put_contents( $tmp, $tag . $sound ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return false;
		}
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return false;
		}
		return true;
	}

	/** The cover as bytes for the tag: a picture in this site's uploads, made no bigger than 1200 pixels. array( bytes, mime ) or null. */
	private static function cover( $s ) {
		$url = class_exists( 'Songpress_Media' ) ? Songpress_Media::art_url( $s, 'full' ) : '';
		if ( '' === $url || ! function_exists( 'wp_upload_dir' ) ) {
			return null;
		}
		$up   = wp_upload_dir();
		$base = preg_replace( '~^https?:~', '', (string) $up['baseurl'] );
		$u    = preg_replace( '~^https?:~', '', strtok( $url, '?' ) );
		if ( 0 !== strpos( $u, $base ) ) {
			return null; // a picture somewhere else on the web: not fetched
		}
		$path = $up['basedir'] . rawurldecode( substr( $u, strlen( $base ) ) );
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$type = function_exists( 'wp_check_filetype' ) ? (string) wp_check_filetype( $path )['type'] : '';
		if ( in_array( $type, array( 'image/jpeg', 'image/png' ), true ) && filesize( $path ) <= 600 * 1024 ) {
			return array( file_get_contents( $path ), $type ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			return null;
		}
		$ed = wp_get_image_editor( $path );
		if ( is_wp_error( $ed ) ) {
			return null;
		}
		$ed->resize( 1200, 1200, false );
		$ed->set_quality( 86 );
		$tmp = wp_tempnam( 'sp-cover' ) . '.jpg';
		$out = $ed->save( $tmp, 'image/jpeg' );
		if ( is_wp_error( $out ) || empty( $out['path'] ) ) {
			return null;
		}
		$bytes = file_get_contents( $out['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		@unlink( $out['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		return array( $bytes, 'image/jpeg' );
	}

	/** A work's frames and cover. */
	public static function data_for( $s ) {
		$band = trim( (string) ( $s->artist ?? '' ) ); // the version's "Performing artist or band"
		if ( '' === $band && (int) ( $s->artist_id ?? 0 ) && class_exists( 'Songpress_Artists' ) ) {
			$a    = Songpress_Artists::get( (int) $s->artist_id );
			$band = $a ? (string) $a->name : '';
		}
		return array( self::frames( $s, (array) Songpress_Songs::credits( (int) $s->id ), (array) Songpress_Songs::identifiers( (int) $s->id ), $band ), self::cover( $s ) );
	}

	/**
	 * Ajax: the tag for a release WAV. The WAV never comes here: the page adds this tag (an "id3 " chunk, read by
	 * Apple Music, Finder, DAWs and most players) and a LIST INFO chunk to the file in the browser and saves the copy.
	 */
	public static function ajax_wav() {
		check_ajax_referer( 'songpress_upload', 'nonce' );
		$id = absint( $_POST['id'] ?? 0 );
		$s  = $id ? Songpress_Songs::get( $id ) : null;
		if ( ! $s || ! Songpress_Caps::can_edit_song( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'songpress' ) ), 403 );
		}
		list( $f, $cover ) = self::data_for( $s );
		self::write_song( $id ); // the version's own MP3 gets the same details now, for Download .mp3
		$mp3 = (int) $s->audio_id && preg_match( '/\.mp3$/i', (string) get_attached_file( (int) $s->audio_id ) ) ? (string) wp_get_attachment_url( (int) $s->audio_id ) : '';
		wp_send_json_success( array(
			'mp3'     => $mp3,
			'mp3name' => '' !== $mp3 ? rawurldecode( wp_basename( (string) wp_parse_url( $mp3, PHP_URL_PATH ) ) ) : '',
			'tag'  => base64_encode( self::build( $f, $cover ? $cover[0] : '', $cover ? $cover[1] : 'image/jpeg' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			'info' => array_filter( array(
				'INAM' => $f['TIT2'] ?? '', 'IART' => $f['TPE1'] ?? '', 'IPRD' => $f['TALB'] ?? '', 'IGNR' => $f['TCON'] ?? '',
				'ICRD' => $f['TYER'] ?? '', 'ICMT' => isset( $f['TSRC'] ) ? 'ISRC ' . $f['TSRC'] : '', 'ISFT' => 'SongPress',
			), 'strlen' ),
		) );
	}

	/** Write the work's details into its MP3 in the Media Library, when they changed since the last time. */
	public static function write_song( $song_id ) {
		$s = Songpress_Songs::get( (int) $song_id );
		if ( ! $s || ! (int) $s->audio_id || ! function_exists( 'get_attached_file' ) ) {
			return false;
		}
		$att  = (int) $s->audio_id;
		$path = (string) get_attached_file( $att );
		if ( '' === $path || ! preg_match( '/\.mp3$/i', $path ) || ! is_writable( $path ) ) {
			return false;
		}
		list( $frames, $cover ) = self::data_for( $s );
		$hash   = md5( wp_json_encode( $frames ) . ( $cover ? md5( $cover[0] ) : '' ) . (int) $s->id );
		if ( get_post_meta( $att, '_sp_tag_hash', true ) === $hash && @filemtime( $path ) === (int) get_post_meta( $att, '_sp_tag_time', true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false; // the file already says all this
		}
		if ( ! self::write_file( $path, $frames, $cover ) ) {
			return false;
		}
		clearstatcache( true, $path );
		update_post_meta( $att, '_sp_tag_hash', $hash );
		update_post_meta( $att, '_sp_tag_time', (int) filemtime( $path ) );
		return true;
	}
}
