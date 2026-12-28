<?php
defined( 'ABSPATH' ) || exit;

/**
 * Every version of a work's lyrics: the Lyrics, Chords and lyrics, and ChordPro levels. The words are shared by every
 * version of a work, so they are kept per family. A save by the same person within ten minutes replaces their last
 * copy, so the editor's autosave does not make a copy for every pause. The text the work had before its first kept
 * version is kept too. Up to KEEP copies per level; the oldest go first.
 */
class Songpress_LyricVersions {

	const FIELDS = array( 'lyrics', 'chords_lyrics', 'chordpro' );
	const MERGE  = 600; // seconds: one person's saves this close together are one version
	const KEEP   = 200;

	public static function init() {
		add_action( 'wp_ajax_songpress_lyric_versions', array( __CLASS__, 'ajax' ) );
	}

	private static function t() {
		return Songpress_Install::table( 'lyric_versions' );
	}

	/** Should this save replace the person's last copy instead of adding one? Pure. */
	public static function merges( $last, $user_id, $now ) {
		return $last && (int) $last->user_id === (int) $user_id && (int) $user_id > 0 && $now - strtotime( $last->saved_at . ' UTC' ) < self::MERGE;
	}

	/** Called by Songpress_Songs::update with the work as it was and the fields being saved. */
	public static function record( $was, array $data ) {
		global $wpdb;
		if ( ! $was || empty( $was->family_id ) ) {
			return;
		}
		$fam = (int) $was->family_id;
		$uid = (int) get_current_user_id();
		$now = time();
		foreach ( self::FIELDS as $f ) {
			if ( ! array_key_exists( $f, $data ) || (string) $data[ $f ] === (string) $was->$f ) {
				continue;
			}
			$last = $wpdb->get_row( $wpdb->prepare( 'SELECT id, user_id, saved_at, body FROM ' . self::t() . ' WHERE family_id = %d AND field = %s ORDER BY id DESC LIMIT 1', $fam, $f ) ); // phpcs:ignore WordPress.DB
			if ( $last && (string) $last->body === (string) $data[ $f ] ) {
				continue; // the same save, reaching another version of the work
			}
			if ( ! $last && '' !== trim( (string) $was->$f ) ) { // the words before the first kept version
				$wpdb->insert( self::t(), array( 'family_id' => $fam, 'field' => $f, 'body' => (string) $was->$f, 'user_id' => 0, 'saved_at' => $was->updated_at ? (string) $was->updated_at : gmdate( 'Y-m-d H:i:s', $now - 1 ) ) );
			}
			if ( self::merges( $last, $uid, $now ) ) {
				$wpdb->update( self::t(), array( 'body' => (string) $data[ $f ], 'saved_at' => gmdate( 'Y-m-d H:i:s', $now ) ), array( 'id' => (int) $last->id ) );
			} else {
				$wpdb->insert( self::t(), array( 'family_id' => $fam, 'field' => $f, 'body' => (string) $data[ $f ], 'user_id' => $uid, 'saved_at' => gmdate( 'Y-m-d H:i:s', $now ) ) );
				$old = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE family_id = %d AND field = %s ORDER BY id DESC LIMIT 1 OFFSET %d', $fam, $f, self::KEEP ) ); // phpcs:ignore WordPress.DB
				if ( $old ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t() . ' WHERE family_id = %d AND field = %s AND id <= %d', $fam, $f, $old ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
	}

	/**
	 * Keep the words a version had of its own, just before it takes its original's. They get a copy of their own (never merged into
	 * someone's last save, and no later save merges into it), unless the same words are already kept.
	 */
	public static function keep( $song, array $fields ) {
		global $wpdb;
		if ( ! $song || empty( $song->family_id ) ) {
			return;
		}
		$fam = (int) $song->family_id;
		foreach ( array_intersect( self::FIELDS, $fields ) as $f ) {
			$body = (string) $song->$f;
			if ( '' === trim( $body ) ) {
				continue;
			}
			$kept = $wpdb->get_col( $wpdb->prepare( 'SELECT body FROM ' . self::t() . ' WHERE family_id = %d AND field = %s', $fam, $f ) ); // phpcs:ignore WordPress.DB
			if ( ! in_array( $body, array_map( 'strval', (array) $kept ), true ) ) {
				$wpdb->insert( self::t(), array( 'family_id' => $fam, 'field' => $f, 'body' => $body, 'user_id' => 0, 'saved_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			}
		}
	}

	/** The kept versions of a work's words, newest first. */
	public static function of( $song_id, $limit = 80 ) {
		global $wpdb;
		$s = Songpress_Songs::get( (int) $song_id );
		if ( ! $s ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, field, body, user_id, saved_at FROM ' . self::t() . ' WHERE family_id = %d ORDER BY id DESC LIMIT %d', (int) $s->family_id, (int) $limit ) ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$u     = (int) $r->user_id ? get_userdata( (int) $r->user_id ) : false;
			$out[] = array(
				'id'    => (int) $r->id,
				'field' => (string) $r->field,
				'body'  => (string) $r->body,
				'who'   => $u ? (string) $u->display_name : __( 'Kept automatically', 'songpress' ),
				'when'  => function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( $r->saved_at, 'M j, Y g:i a' ) : (string) $r->saved_at,
			);
		}
		return $out;
	}

	public static function ajax() {
		check_ajax_referer( 'songpress_lyric_versions', 'n' );
		$id = absint( $_POST['song'] ?? 0 );
		if ( ! $id || ! Songpress_Caps::can_edit_song( $id ) ) {
			wp_send_json_error( array( 'msg' => __( 'Not allowed.', 'songpress' ) ), 403 );
		}
		wp_send_json_success( array( 'versions' => self::of( $id ) ) );
	}

	/** The "Earlier versions" button for the editor's Notation section. */
	public static function button( $song_id ) {
		if ( ! $song_id ) {
			return '';
		}
		$cfg = array(
			'ajax' => admin_url( 'admin-ajax.php' ),
			'n'    => wp_create_nonce( 'songpress_lyric_versions' ),
			'song' => (int) $song_id,
			't'    => array(
				'title'   => __( 'Earlier versions of the words', 'songpress' ),
				'none'    => __( 'No earlier versions yet. Each save of the lyrics keeps one from now on.', 'songpress' ),
				'use'     => __( 'Bring this back', 'songpress' ),
				'close'   => __( 'Close', 'songpress' ),
				'diff'    => __( 'Red lines are in this version but not in the words now; green lines are new since.', 'songpress' ),
				'used'    => __( 'Brought back. Save the work to keep it.', 'songpress' ),
				'fields'  => array( 'lyrics' => __( 'Lyrics', 'songpress' ), 'chords_lyrics' => __( 'Chords and lyrics', 'songpress' ), 'chordpro' => 'ChordPro' ),
				'loading' => __( 'Loading…', 'songpress' ),
			),
		);
		return '<button type="button" class="spe-btn spe-lv-open" data-cfg="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . esc_html__( 'Earlier versions', 'songpress' ) . '</button>';
	}
}
