<?php
defined( 'ABSPATH' ) || exit;

/**
 * One search box for the whole app: press / or Ctrl+K (Cmd+K on a Mac), or the Search item on the rail. It finds works,
 * notes, sessions and people, each only for someone who could open them anyway.
 */
class Songpress_Search {

	const PER = 8; // results of each kind

	public static function init() {
		add_action( 'wp_ajax_songpress_search', array( __CLASS__, 'ajax' ) );
	}

	/** Every word must appear somewhere (in any of the columns). Pure. */
	public static function words( $q ) {
		$w = preg_split( '/\s+/', trim( (string) $q ) );
		return array_slice( array_values( array_filter( (array) $w, 'strlen' ) ), 0, 6 );
	}

	private static function where( array $cols, array $words, array &$vals ) {
		global $wpdb;
		$and = array();
		foreach ( $words as $w ) {
			$or = array();
			foreach ( $cols as $c ) {
				$or[]   = "{$c} LIKE %s";
				$vals[] = '%' . $wpdb->esc_like( $w ) . '%';
			}
			$and[] = '( ' . implode( ' OR ', $or ) . ' )';
		}
		return implode( ' AND ', $and );
	}

	/** Short text around the first word found, for the result line. Pure. */
	public static function snippet( $text, array $words, $len = 90 ) {
		$t = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( '' === $t ) {
			return '';
		}
		$at = false;
		foreach ( $words as $w ) {
			$p = stripos( $t, $w );
			if ( false !== $p && ( false === $at || $p < $at ) ) {
				$at = $p;
			}
		}
		$from = false === $at ? 0 : max( 0, $at - 30 );
		$s    = mb_substr( $t, $from, $len );
		return ( $from > 0 ? '…' : '' ) . $s . ( mb_strlen( $t ) > $from + $len ? '…' : '' );
	}

	public static function find( $q ) {
		global $wpdb;
		$words = self::words( $q );
		$out   = array();
		if ( ! $words || ! Songpress_Caps::can_view() && ! Songpress_Caps::can( 'sessions' ) ) {
			return $out;
		}
		$base = Songpress_Frontend::main_id( 'catalog' ) ? (string) get_permalink( Songpress_Frontend::main_id( 'catalog' ) ) : home_url( '/' );
		// Works: title, serial, artist, alternative titles, lyrics.
		if ( Songpress_Caps::can_view() ) {
			$st   = Songpress_Install::table( 'songs' );
			$vals = array();
			$w    = self::where( array( 'title', 'serial', 'artist', 'release_title', 'alt_titles', 'lyrics', 'chordpro' ), $words, $vals );
			$own  = Songpress_Caps::can( 'view_all' ) ? '' : ' AND id IN (SELECT song_id FROM ' . Songpress_Install::table( 'credits' ) . ' WHERE user_id = ' . (int) get_current_user_id() . ')';
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, serial, title, release_title, version_no, artist, lyrics FROM {$st} WHERE archived_at IS NULL AND {$w}{$own} ORDER BY version_no, family_id DESC LIMIT " . self::PER, $vals ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$name  = (int) $r->version_no && '' !== trim( (string) $r->release_title ) ? $r->release_title : $r->title;
				$out[] = array( 'kind' => 'work', 'title' => (string) $name, 'sub' => trim( $r->serial . ' ' . $r->artist . ' ' . self::snippet( $r->lyrics, $words, 60 ) ), 'url' => add_query_arg( 'sp_song', (int) $r->id, $base ) );
			}
		}
		// Notes.
		if ( Songpress_Caps::can( 'journal' ) ) {
			$jt   = Songpress_Install::table( 'journal' );
			$vals = array();
			$w    = self::where( array( 'title', 'notes', 'place' ), $words, $vals );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, log_date, title, notes FROM {$jt} WHERE archived = 0 AND {$w} ORDER BY log_date DESC LIMIT " . self::PER, $vals ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$out[] = array( 'kind' => 'note', 'title' => '' !== trim( (string) $r->title ) ? (string) $r->title : (string) $r->log_date, 'sub' => trim( $r->log_date . ' ' . self::snippet( $r->notes, $words, 70 ) ), 'url' => add_query_arg( array( 'sp_page' => 'notes', 'note' => (int) $r->id ), $base ) );
			}
		}
		// Sessions: only those you can open.
		if ( Songpress_Caps::can( 'sessions' ) ) {
			$sst  = Songpress_Install::table( 'sessions' );
			$vals = array();
			$w    = self::where( array( 'title', 'notes', 'lyrics', 'location' ), $words, $vals );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, session_date, title, lyrics FROM {$sst} WHERE archived_at IS NULL AND {$w} ORDER BY session_date DESC LIMIT 40", $vals ) ); // phpcs:ignore WordPress.DB
			$n    = 0;
			foreach ( (array) $rows as $r ) {
				if ( $n >= self::PER || ! Songpress_Sessions::can_see( (int) $r->id ) ) {
					continue;
				}
				++$n;
				$out[] = array( 'kind' => 'session', 'title' => '' !== trim( (string) $r->title ) ? (string) $r->title : __( '(untitled)', 'songpress' ), 'sub' => trim( $r->session_date . ' ' . self::snippet( $r->lyrics, $words, 60 ) ), 'url' => add_query_arg( array( 'sp_page' => 'sessions', 'session' => (int) $r->id ), $base ) );
			}
		}
		// People.
		if ( Songpress_Caps::can( 'members' ) ) {
			$pt   = Songpress_Install::table( 'profiles' );
			$vals = array();
			$w    = self::where( array( 'name', 'aliases' ), $words, $vals );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, kind FROM {$pt} WHERE {$w} ORDER BY name LIMIT " . self::PER, $vals ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$args  = 'person' === $r->kind ? array( 'sp_page' => 'people', 'person' => (string) $r->name ) : array( 'sp_page' => 'people', 'kind' => (string) $r->kind );
				$out[] = array( 'kind' => 'person', 'title' => (string) $r->name, 'sub' => ucfirst( (string) $r->kind ), 'url' => add_query_arg( $args, $base ) );
			}
		}
		return $out;
	}

	public static function ajax() {
		check_ajax_referer( 'songpress_search', 'n' );
		$q = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
		wp_send_json_success( array( 'q' => $q, 'results' => self::find( $q ) ) );
	}

	/** The search overlay's script, for the app shell. */
	public static function script_tag() {
		static $done = false;
		if ( $done || ! is_user_logged_in() ) {
			return '';
		}
		$done = true;
		$cfg = array(
			'ajax' => admin_url( 'admin-ajax.php' ),
			'n'    => wp_create_nonce( 'songpress_search' ),
			't'    => array(
				'ph'      => __( 'Search works, notes, sessions and people', 'songpress' ),
				'none'    => __( 'Nothing found.', 'songpress' ),
				'kinds'   => array( 'work' => __( 'Work', 'songpress' ), 'note' => __( 'Note', 'songpress' ), 'session' => __( 'Session', 'songpress' ), 'person' => __( 'Person', 'songpress' ) ),
				'hint'    => __( 'Enter opens, arrows move, Esc closes', 'songpress' ),
			),
		);
		return '<script>window.SP_SEARCH=' . wp_json_encode( $cfg ) . ';</script><script src="' . esc_url( SONGPRESS_URL . 'assets/search.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
	}
}
