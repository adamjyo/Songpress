<?php
defined( 'ABSPATH' ) || exit;

/**
 * The catalog file SoundExchange gives a rights owner (a CSV, one line per recording: ISRC, SXID, hold and more), loaded into the
 * SoundExchange list. Two steps: the file is read and what it would do is shown, then one press does it. Matched by ISRC only.
 *
 * What someone wrote on a line wins: a recording marked In progress stays so unless they tick that box, and a reference number, a note
 * or a day already there is never replaced. A recording that is not in the file is left as it is. Works and money are never touched.
 * Between the two steps only the ISRC, SXID, title, artist and hold are kept, for an hour. The payee number is not kept at all.
 */
class Songpress_SoundexCatalog {

	const HOLD  = HOUR_IN_SECONDS;
	const BYTES = 5242880;

	public static function init() {
		add_action( 'admin_post_songpress_soundex_file', array( __CLASS__, 'handle_file' ) );
		add_action( 'admin_post_songpress_soundex_apply', array( __CLASS__, 'handle_apply' ) );
	}

	private static function key() {
		return 'songpress_sxcat_' . get_current_user_id();
	}

	/**
	 * The file's text as array( rows: ISRC => array( sxid, title, artist, hold ), lines, other, bad ), or a sentence saying what is
	 * wrong with it. other: lines that are not for a rights owner. bad: lines with no whole ISRC. A repeated ISRC counts once.
	 */
	public static function read( $text ) {
		$text = (string) $text;
		if ( "PK" === substr( $text, 0, 2 ) ) {
			return __( 'This is a spreadsheet file. Save it as a CSV first, then choose that.', 'songpress' );
		}
		if ( ! preg_match( '//u', $text ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}
		$table = Songpress_Uploads::table( $text );
		if ( ! $table || ! isset( $table[0]['isrc'], $table[0]['sxid'] ) ) {
			return __( 'This is not SoundExchange\'s catalog file: it has no lines with an ISRC and an SXID column. Nothing was changed.', 'songpress' );
		}
		$out = array( 'rows' => array(), 'lines' => count( $table ), 'other' => 0, 'bad' => 0 );
		foreach ( $table as $r ) {
			$code = Songpress_Isrc::norm( $r['isrc'] );
			$type = strtolower( trim( $r['association_type'] ?? '' ) );
			if ( '' !== $type && false === strpos( $type, 'owner' ) ) {
				++$out['other'];
			} elseif ( ! preg_match( '/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/', $code ) ) {
				++$out['bad'];
			} elseif ( ! isset( $out['rows'][ $code ] ) ) {
				$out['rows'][ $code ] = array( sanitize_text_field( $r['sxid'] ), sanitize_text_field( $r['track_title'] ?? '' ), sanitize_text_field( $r['artist'] ?? '' ), (int) in_array( strtolower( trim( $r['hold'] ?? '' ) ), array( 'yes', 'y', 'true', '1' ), true ) );
			}
		}
		return $out;
	}

	/**
	 * What loading these rows would do. Each is a list of ISRCs: mark (not filed yet), number (registered, no reference yet),
	 * progress (marked In progress here), same (registered, nothing to add), archived (only on an archived work), missing (on no work).
	 * rest: how many recordings on works are not in the file.
	 */
	public static function compare( array $rows ) {
		global $wpdb;
		$out = array_fill_keys( array( 'mark', 'number', 'progress', 'same', 'archived', 'missing' ), array() ) + array( 'rest' => 0 );
		$on  = array();
		foreach ( Songpress_SoundExchange::recordings() as $r ) {
			if ( ! $r['id'] ) {
				continue; // marked here, but on no work now
			}
			$on[ $r['isrc'] ] = true;
			if ( ! isset( $rows[ $r['isrc'] ] ) ) {
				++$out['rest'];
			} elseif ( 'filed' !== $r['state'] ) {
				$out[ 'progress' === $r['state'] ? 'progress' : 'mark' ][] = $r['isrc'];
			} else {
				$out[ '' === $r['ref'] && '' !== $rows[ $r['isrc'] ][0] ? 'number' : 'same' ][] = $r['isrc'];
			}
		}
		$old = array();
		foreach ( (array) $wpdb->get_col( 'SELECT i.value FROM ' . Songpress_Install::table( 'identifiers' ) . ' i JOIN ' . Songpress_Install::table( 'songs' ) . " s ON s.id = i.song_id WHERE i.kind = 'isrc' AND s.archived_at IS NOT NULL" ) as $v ) { // phpcs:ignore WordPress.DB
			$old[ Songpress_Isrc::norm( $v ) ] = true;
		}
		foreach ( array_map( 'strval', array_keys( $rows ) ) as $code ) {
			if ( ! isset( $on[ $code ] ) ) {
				$out[ isset( $old[ $code ] ) ? 'archived' : 'missing' ][] = $code;
			}
		}
		return $out;
	}

	/** Mark them. $progress: the ones marked In progress here too. Returns array( marked registered, only given their number ). */
	public static function apply( array $rows, $progress = false ) {
		$c = self::compare( $rows );
		$n = array( 0, 0 );
		foreach ( array( array_merge( $c['mark'], $progress ? $c['progress'] : array() ), $c['number'] ) as $k => $codes ) {
			foreach ( $codes as $code ) {
				$with = '' === trim( Songpress_SoundExchange::status( $code )['ref'] ) ? array( 'ref' => $rows[ $code ][0] ) : array();
				if ( Songpress_SoundExchange::set( $code, 'filed', $with ) ) {
					++$n[ $k ];
				}
			}
		}
		return $n;
	}

	/* ---------- handlers ---------- */

	public static function handle_file() {
		$in  = Songpress_SoundExchange::posted( 'songpress_soundex_file' );
		$tmp = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			Songpress_SoundExchange::back( $in, __( 'No file was received.', 'songpress' ) );
		}
		if ( filesize( $tmp ) > self::BYTES ) {
			Songpress_SoundExchange::back( $in, __( 'This file is too big to be SoundExchange\'s catalog file. Nothing was changed.', 'songpress' ) );
		}
		$got = self::read( file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( is_string( $got ) ) {
			Songpress_SoundExchange::back( $in, $got );
		}
		set_transient( self::key(), $got, self::HOLD );
		Songpress_SoundExchange::back( $in, '', array( 'sxfile' => 1 ) );
	}

	public static function handle_apply() {
		$in  = Songpress_SoundExchange::posted( 'songpress_soundex_apply' );
		$got = get_transient( self::key() );
		if ( ! is_array( $got ) || empty( $got['rows'] ) ) {
			Songpress_SoundExchange::back( $in, __( 'That file is no longer held here. Choose it again. Nothing was changed.', 'songpress' ) );
		}
		$n = self::apply( $got['rows'], ! empty( $in['progress'] ) );
		delete_transient( self::key() );
		$msg = sprintf( /* translators: %d: how many */ _n( '%d recording marked: Registered.', '%d recordings marked: Registered.', $n[0], 'songpress' ), $n[0] );
		if ( $n[1] ) {
			$msg .= ' ' . sprintf( /* translators: %d: how many */ _n( '%d more got its SXID.', '%d more got their SXID.', $n[1], 'songpress' ), $n[1] );
		}
		Songpress_SoundExchange::back( array( 'sx' => 'filed' ) + $in, $msg );
	}

	/* ---------- screens ---------- */

	/** The box that takes the file, on the SoundExchange list. */
	public static function form( $sx ) {
		return '<details class="spe-moneyd spx-load"><summary>' . esc_html__( 'Load your SoundExchange catalog file', 'songpress' ) . '</summary><p class="spe-help">' . esc_html__( 'The CSV of your recordings that SoundExchange gives you as the rights owner. You see what it would mark before anything changes.', 'songpress' ) . '</p>'
			. str_replace( '<form ', '<form enctype="multipart/form-data" ', Songpress_SoundExchange::form_head( 'songpress_soundex_file', $sx ) ) . '<input type="file" name="file" accept=".csv,.tsv,.txt" aria-label="' . esc_attr__( 'SoundExchange catalog file', 'songpress' ) . '" required> <button class="spe-save" type="submit">' . esc_html__( 'Check the file', 'songpress' ) . '</button></form></details>';
	}

	private static function rows_table( $codes, $rows ) {
		$o = '<table class="spe-moneyt"><thead><tr><th>ISRC</th><th>' . esc_html__( 'Title at SoundExchange', 'songpress' ) . '</th><th>' . esc_html__( 'Artist', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $codes as $c ) {
			$o .= '<tr><td><code>' . esc_html( $c ) . '</code></td><td>' . esc_html( $rows[ $c ][1] ) . '</td><td>' . esc_html( $rows[ $c ][2] ) . '</td></tr>';
		}
		return $o . '</tbody></table>';
	}

	/** What the chosen file would do, with the button that does it. '' when no file is held. */
	public static function preview( $sx ) {
		$got = get_transient( self::key() );
		if ( ! is_array( $got ) || ! isset( $got['rows'] ) ) {
			return '';
		}
		$rows = $got['rows'];
		$c    = self::compare( $rows );
		$n    = array_map( function ( $v ) {
			return is_array( $v ) ? count( $v ) : (int) $v;
		}, $c );
		$held = array_keys( array_filter( $rows, function ( $r ) {
			return ! empty( $r[3] );
		} ) );
		$line = function ( $k, $label ) use ( $n ) {
			return $n[ $k ] ? '<li><b>' . (int) $n[ $k ] . '</b> ' . esc_html( $label ) . '</li>' : '';
		};
		$o  = '<h3>' . esc_html( sprintf( /* translators: %d: how many */ _n( '%d recording in this file', '%d recordings in this file', count( $rows ), 'songpress' ), count( $rows ) ) ) . '</h3><p class="spe-help">' . esc_html__( 'Nothing has changed yet.', 'songpress' ) . '</p><ul class="spa-list spx-sum">';
		$o .= $line( 'mark', __( 'on your works, not filed here yet: to be marked Registered, with the SXID as the reference number', 'songpress' ) );
		$o .= $line( 'number', __( 'already Registered here with no reference number: to get the SXID', 'songpress' ) );
		$o .= $line( 'progress', __( 'marked In progress here: left as they are unless you tick the box below', 'songpress' ) );
		$o .= $line( 'same', __( 'already Registered here: nothing to change', 'songpress' ) );
		$o .= $line( 'archived', __( 'only on an archived work: left out', 'songpress' ) );
		$o .= $line( 'missing', __( 'on no work in SongPress: listed below', 'songpress' ) );
		$o .= $line( 'rest', __( 'on your works but not in this file: left as they are', 'songpress' ) );
		$o .= '</ul>';
		if ( $got['other'] || $got['bad'] ) {
			$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: lines not for a rights owner, 2: lines with no whole ISRC */ __( 'Lines left out: %1$d that are not for a rights owner, %2$d with no whole ISRC.', 'songpress' ), $got['other'], $got['bad'] ) ) . '</p>';
		}
		$o .= '<p class="spe-help">' . esc_html__( 'This file is about the rights owner\'s side only. The featured artist registers separately at SoundExchange.', 'songpress' ) . '</p>';
		if ( $n['mark'] + $n['number'] + $n['progress'] ) {
			$o .= Songpress_SoundExchange::form_head( 'songpress_soundex_apply', $sx );
			if ( $n['progress'] ) {
				$o .= '<p><label><input type="checkbox" name="progress" value="1"> ' . esc_html( sprintf( /* translators: %d: how many */ __( 'Mark the %d In progress as Registered too', 'songpress' ), $n['progress'] ) ) . '</label></p>';
			}
			$o .= '<p><button class="spe-save" type="submit">' . esc_html__( 'Update the list', 'songpress' ) . '</button> <a class="spe-btn" href="' . esc_url( Songpress_SoundExchange::url( array( 'sx' => $sx ) ) ) . '">' . esc_html__( 'Cancel', 'songpress' ) . '</a></p></form>';
		} else {
			$o .= '<p><b>' . esc_html__( 'There is nothing to update.', 'songpress' ) . '</b> <a class="spe-btn" href="' . esc_url( Songpress_SoundExchange::url( array( 'sx' => $sx ) ) ) . '">' . esc_html__( 'Back to the list', 'songpress' ) . '</a></p>';
		}
		if ( $c['missing'] ) {
			$o .= '<details class="spe-moneyd"><summary><b>' . esc_html__( 'On no work in SongPress', 'songpress' ) . '</b> ' . (int) $n['missing'] . '</summary><p class="spe-help">' . esc_html__( 'The ISRC may be missing from a version here, or typed differently. Once a version has it, load the file again.', 'songpress' ) . '</p>' . self::rows_table( $c['missing'], $rows ) . '</details>';
		}
		if ( $held ) {
			$o .= '<details class="spe-moneyd"><summary><b>' . esc_html__( 'On hold at SoundExchange', 'songpress' ) . '</b> ' . count( $held ) . '</summary>' . self::rows_table( array_map( 'strval', $held ), $rows ) . '</details>';
		}
		return $o;
	}
}
