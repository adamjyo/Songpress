<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Someone played your song": when a work's public share link (the one pitches and messages carry) is opened and its
 * audio played, the play is counted, and the writers on it who have a login get a notification, at most one an hour
 * for each work. One visitor counts once every six hours. The count shows in the work's Share popup.
 */
class Songpress_SharePlays {

	const QUIET = 3600;  // seconds between notifications about the same work, for each person
	const ONCE  = 21600; // one visitor's plays of one work count once in this many seconds

	public static function init() {
		add_action( 'wp_ajax_songpress_share_play', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_songpress_share_play', array( __CLASS__, 'ajax' ) );
	}

	/** Who hears about a play: writers on the work with a login, but not the person playing it. Pure. */
	public static function recipients( array $credits, $me ) {
		$out = array();
		foreach ( $credits as $c ) {
			$u = (int) ( is_object( $c ) ? $c->user_id : ( $c['user_id'] ?? 0 ) );
			$r = (string) ( is_object( $c ) ? $c->role : ( $c['role'] ?? '' ) );
			if ( $u && 'writer' === $r && $u !== (int) $me ) {
				$out[ $u ] = $u;
			}
		}
		return array_values( $out );
	}

	public static function count( $song_id, $since = '' ) {
		global $wpdb;
		$t = Songpress_Install::table( 'usage' );
		if ( '' !== $since ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE kind = 'shareplay' AND song_id = %d AND created_at >= %s", (int) $song_id, $since ) ); // phpcs:ignore WordPress.DB
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE kind = 'shareplay' AND song_id = %d", (int) $song_id ) ); // phpcs:ignore WordPress.DB
	}

	public static function ajax() {
		$tok = sanitize_text_field( wp_unslash( $_POST['t'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a public page: the share token is the permission, and a play only counts.
		$s   = '' !== $tok ? Songpress_Songs::by_token( $tok ) : null;
		if ( ! $s ) {
			wp_send_json_error( null, 404 );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$vis = sanitize_key( wp_unslash( $_POST['v'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$key = 'songpress_sp_' . md5( $ip . '|' . $vis . '|' . $s->id );
		if ( get_transient( $key ) ) {
			wp_send_json_success( array( 'counted' => false ) );
		}
		set_transient( $key, 1, self::ONCE );
		$me = get_current_user_id();
		Songpress_Usage::log( 'shareplay', (int) $s->id, 'share link', $me );
		$title = Songpress_Songs::display_title( $s );
		$today = self::count( (int) $s->id, gmdate( 'Y-m-d 00:00:00', current_time( 'timestamp' ) ) );
		foreach ( self::recipients( (array) Songpress_Songs::credits( (int) $s->id ), $me ) as $uid ) {
			$q = 'songpress_spn_' . $uid . '_' . (int) $s->id;
			if ( get_transient( $q ) ) {
				continue;
			}
			set_transient( $q, 1, self::QUIET );
			Songpress_Push::notify(
				$uid,
				/* translators: %s: work title */ sprintf( __( 'Someone played "%s"', 'songpress' ), $title ),
				/* translators: %d: plays today */ sprintf( _n( 'From your share link. %d play today.', 'From your share link. %d plays today.', $today, 'songpress' ), $today ),
				add_query_arg( 'sp_song', (int) $s->id, Songpress_Access::app_url() )
			);
		}
		wp_send_json_success( array( 'counted' => true ) );
	}

	/** The share page's listener: the first play of any audio on the page is reported once. */
	public static function script( $token ) {
		$cfg = array( 'ajax' => admin_url( 'admin-ajax.php' ), 't' => (string) $token );
		return '<script>(function(){var C=' . wp_json_encode( $cfg ) . ',sent=false,v="";try{v=localStorage.getItem("sp_vis")||"";if(!v){v=Math.random().toString(36).slice(2,14);localStorage.setItem("sp_vis",v)}}catch(e){}'
			. 'document.addEventListener("play",function(){if(sent)return;sent=true;var f=new FormData();f.append("action","songpress_share_play");f.append("t",C.t);f.append("v",v);fetch(C.ajax,{method:"POST",body:f,credentials:"same-origin"}).catch(function(){})},true);})();</script>';
	}

	/** The line in a work's Share popup. */
	public static function line( $song_id ) {
		$n = self::count( (int) $song_id );
		$w = self::count( (int) $song_id, gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 7 * DAY_IN_SECONDS ) );
		return '<p class="spe-help spe-shareplays">' . esc_html( sprintf( /* translators: 1: plays in all, 2: plays this week */ __( 'Played from this link: %1$d times in all, %2$d in the last 7 days. The writers on it get a notification when it is played.', 'songpress' ), $n, $w ) ) . '</p>';
	}
}
