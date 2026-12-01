<?php
/**
 * The App screen: who does what in the app. Plays, ratings, favorites, playlists, shares and edits, by person and by song.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Appstats {

	const PERIODS = array( 7, 30, 90, 0 );

	private static function t( $n ) {
		return Songpress_Install::table( $n );
	}

	private static function who( $uid ) {
		$uid = (int) $uid;
		if ( ! $uid ) {
			return __( 'Visitor', 'songpress' );
		}
		$n = (string) get_the_author_meta( 'display_name', $uid );
		return '' !== $n ? $n : sprintf( /* translators: %d: user id */ __( 'Person %d', 'songpress' ), $uid );
	}

	private static function voter_name( $v ) {
		return 0 === strpos( (string) $v, 'u:' ) ? self::who( (int) substr( $v, 2 ) ) : __( 'Visitor', 'songpress' );
	}

	private static function song( $id, $serial, $title ) {
		$label = trim( $serial . '  ' . $title );
		return $id && '' !== $label ? '<a href="' . esc_url( Songpress_Editor::edit_url( (int) $id ) ) . '">' . esc_html( $label ) . '</a>' : esc_html( '' !== $label ? $label : '—' );
	}

	private static function table( $head, $rows, $numcols = array() ) {
		if ( ! $rows ) {
			return '<p class="songpress-note">' . esc_html__( 'Nothing yet.', 'songpress' ) . '</p>';
		}
		$o = '<div class="spm-scroll"><table class="spm-table"><thead><tr>';
		foreach ( $head as $i => $h ) {
			$o .= '<th' . ( in_array( $i, $numcols, true ) ? ' class="n"' : '' ) . '>' . esc_html( $h ) . '</th>';
		}
		$o .= '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$o .= '<tr>';
			foreach ( $r as $i => $c ) {
				$o .= '<td' . ( in_array( $i, $numcols, true ) ? ' class="n"' : '' ) . '>' . $c . '</td>';
			}
			$o .= '</tr>';
		}
		return $o . '</tbody></table></div>';
	}

	private static function since( $days, $col = 'created_at' ) {
		global $wpdb;
		return $days ? $wpdb->prepare( " AND {$col} >= %s", gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $days * DAY_IN_SECONDS ) ) : ''; // phpcs:ignore WordPress.DB
	}

	/** Everything the page shows, as plain data (also used by the tests). */
	public static function data( $days ) {
		global $wpdb;
		$u  = self::t( 'usage' );
		$s  = self::t( 'songs' );
		$h  = self::t( 'history' );
		$r  = self::t( 'ratings' );
		$f  = self::t( 'favorites' );
		$p  = self::t( 'playlists' );
		$ps = self::t( 'playlist_songs' );
		$wu = self::since( $days );
		$d  = array();

		// per person: usage by kind
		$people = array();
		foreach ( (array) $wpdb->get_results( "SELECT user_id, kind, COUNT(*) AS n, MAX(created_at) AS last FROM {$u} WHERE 1=1 {$wu} GROUP BY user_id, kind" ) as $x ) { // phpcs:ignore WordPress.DB
			$k = (int) $x->user_id;
			$people[ $k ]['kinds'][ $x->kind ] = (int) $x->n;
			$people[ $k ]['last']              = max( (string) ( $people[ $k ]['last'] ?? '' ), (string) $x->last );
		}
		foreach ( (array) $wpdb->get_results( "SELECT user_id, COUNT(*) AS n, MAX(created_at) AS last FROM {$h} WHERE user_id > 0 " . self::since( $days ) . ' GROUP BY user_id' ) as $x ) { // phpcs:ignore WordPress.DB
			$k                         = (int) $x->user_id;
			$people[ $k ]['edits']     = (int) $x->n;
			$people[ $k ]['last']      = max( (string) ( $people[ $k ]['last'] ?? '' ), (string) $x->last );
		}
		$d['people'] = $people;

		$d['plays'] = (array) $wpdb->get_results( "SELECT u.song_id, s.serial, s.title, COUNT(*) AS n, COUNT(DISTINCT u.user_id) AS who, MAX(u.created_at) AS last FROM {$u} u JOIN {$s} s ON s.id = u.song_id WHERE u.kind = 'play' " . self::since( $days, 'u.created_at' ) . ' GROUP BY u.song_id, s.serial, s.title ORDER BY n DESC, last DESC LIMIT 30' ); // phpcs:ignore WordPress.DB
		$d['play_by'] = (array) $wpdb->get_results( "SELECT u.user_id, u.song_id, s.serial, s.title, COUNT(*) AS n FROM {$u} u JOIN {$s} s ON s.id = u.song_id WHERE u.kind = 'play' " . self::since( $days, 'u.created_at' ) . ' GROUP BY u.user_id, u.song_id, s.serial, s.title ORDER BY n DESC LIMIT 40' ); // phpcs:ignore WordPress.DB
		$d['from']  = (array) $wpdb->get_results( "SELECT detail, COUNT(*) AS n FROM {$u} u WHERE kind = 'play' {$wu} GROUP BY detail ORDER BY n DESC" ); // phpcs:ignore WordPress.DB
		$d['rated'] = (array) $wpdb->get_results( "SELECT r.voter, r.stars, r.created_at, r.song_id, s.serial, s.title FROM {$r} r JOIN {$s} s ON s.id = r.song_id WHERE 1=1 " . self::since( $days, 'r.created_at' ) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT 40' ); // phpcs:ignore WordPress.DB
		$d['top']   = Songpress_Journal::top_rated( 10 );
		$d['favs']  = (array) $wpdb->get_results( "SELECT f.song_id, s.serial, s.title, COUNT(*) AS n FROM {$f} f JOIN {$s} s ON s.id = f.song_id GROUP BY f.song_id, s.serial, s.title ORDER BY n DESC, s.title ASC LIMIT 15" ); // phpcs:ignore WordPress.DB
		$d['lists'] = (array) $wpdb->get_results( "SELECT p.id, p.user_id, p.name, p.shared, p.created_at, (SELECT COUNT(*) FROM {$ps} x WHERE x.playlist_id = p.id) AS n FROM {$p} p ORDER BY p.shared DESC, n DESC, p.id DESC LIMIT 60" ); // phpcs:ignore WordPress.DB
		$d['shares'] = (array) $wpdb->get_results( "SELECT u.song_id, s.serial, s.title, COUNT(*) AS n, COUNT(DISTINCT u.user_id) AS who, MAX(u.created_at) AS last FROM {$u} u JOIN {$s} s ON s.id = u.song_id WHERE u.kind = 'share' " . self::since( $days, 'u.created_at' ) . ' GROUP BY u.song_id, s.serial, s.title ORDER BY n DESC, last DESC LIMIT 20' ); // phpcs:ignore WordPress.DB
		$d['edits'] = (array) $wpdb->get_results( "SELECT h.song_id, h.user_id, h.action, h.detail, h.created_at, s.serial, s.title FROM {$h} h LEFT JOIN {$s} s ON s.id = h.song_id WHERE 1=1 " . self::since( $days, 'h.created_at' ) . ' ORDER BY h.id DESC LIMIT 40' ); // phpcs:ignore WordPress.DB
		$d['recent'] = (array) $wpdb->get_results( "SELECT u.*, s.title, s.serial FROM {$u} u LEFT JOIN {$s} s ON s.id = u.song_id WHERE 1=1 " . self::since( $days, 'u.created_at' ) . ' ORDER BY u.id DESC LIMIT 40' ); // phpcs:ignore WordPress.DB
		return $d;
	}

	public static function render() {
		$days = isset( $_GET['sp_days'] ) ? absint( $_GET['sp_days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
		$days = in_array( $days, self::PERIODS, true ) ? $days : 30;
		$d    = self::data( $days );
		$lab  = Songpress_Usage::labels();
		$o    = '<div class="sp-app spm"><div class="spe-top"><h2>' . esc_html__( 'App', 'songpress' ) . '</h2><span class="spe-help">' . esc_html__( 'Who does what: plays, ratings, favorites, playlists, shares and edits.', 'songpress' ) . '</span><nav class="spm-periods" aria-label="' . esc_attr__( 'Period', 'songpress' ) . '">';
		foreach ( self::PERIODS as $p ) {
			$name = $p ? sprintf( /* translators: %d: days */ _n( '%d day', '%d days', $p, 'songpress' ), $p ) : __( 'All time', 'songpress' );
			$o   .= '<a class="spe-pill' . ( $p === $days ? ' is-on' : '' ) . '" href="' . esc_url( Songpress_Screens::url( 'app', array( 'sp_days' => $p ) ) ) . '">' . esc_html( $name ) . '</a> ';
		}
		$o .= '</nav></div>';

		// who does what
		$cols = array( 'play', 'rate', 'fav', 'playlist_add', 'playlist_new', 'share' );
		$head = array( __( 'Person', 'songpress' ) );
		foreach ( $cols as $c ) {
			$head[] = $lab[ $c ];
		}
		$head[] = __( 'Edits', 'songpress' );
		$head[] = __( 'Last active', 'songpress' );
		$rows   = array();
		$ppl    = $d['people'];
		uasort( $ppl, function ( $a, $b ) {
			return strcmp( (string) ( $b['last'] ?? '' ), (string) ( $a['last'] ?? '' ) );
		} );
		foreach ( $ppl as $uid => $x ) {
			$row = array( esc_html( self::who( $uid ) ) );
			foreach ( $cols as $c ) {
				$row[] = (int) ( $x['kinds'][ $c ] ?? 0 );
			}
			$row[] = (int) ( $x['edits'] ?? 0 );
			$row[] = esc_html( (string) ( $x['last'] ?? '' ) );
			$rows[] = $row;
		}
		$o .= '<h3>' . esc_html__( 'Who does what', 'songpress' ) . '</h3>' . self::table( $head, $rows, range( 1, count( $cols ) + 1 ) );

		// plays
		$o .= '<h3>' . esc_html__( 'Songs played', 'songpress' ) . '</h3>';
		$bits = array();
		$src  = array( 'list' => __( 'Works list', 'songpress' ), 'work' => __( 'Work page', 'songpress' ), 'radio' => __( 'Radio', 'songpress' ), 'share' => __( 'Public link', 'songpress' ) );
		foreach ( $d['from'] as $r ) {
			$bits[] = esc_html( ( $src[ $r->detail ] ?? ( '' !== $r->detail ? $r->detail : __( 'Unknown', 'songpress' ) ) ) . ': ' . (int) $r->n );
		}
		if ( $bits ) {
			$o .= '<p class="spe-help">' . esc_html__( 'Plays started from', 'songpress' ) . ' &mdash; ' . implode( ' &middot; ', $bits ) . '</p>';
		}
		$rows = array();
		foreach ( $d['plays'] as $r ) {
			$rows[] = array( self::song( $r->song_id, $r->serial, $r->title ), (int) $r->n, (int) $r->who, esc_html( $r->last ) );
		}
		$o   .= self::table( array( __( 'Song', 'songpress' ), __( 'Plays', 'songpress' ), __( 'People', 'songpress' ), __( 'Last played', 'songpress' ) ), $rows, array( 1, 2 ) );
		$rows = array();
		foreach ( $d['play_by'] as $r ) {
			$rows[] = array( esc_html( self::who( $r->user_id ) ), self::song( $r->song_id, $r->serial, $r->title ), (int) $r->n );
		}
		$o .= '<h3>' . esc_html__( 'Who played what', 'songpress' ) . '</h3>' . self::table( array( __( 'Person', 'songpress' ), __( 'Song', 'songpress' ), __( 'Plays', 'songpress' ) ), $rows, array( 2 ) );

		// ratings and favorites
		$rows = array();
		foreach ( $d['rated'] as $r ) {
			$rows[] = array( esc_html( $r->created_at ), esc_html( self::voter_name( $r->voter ) ), self::song( $r->song_id, $r->serial, $r->title ), esc_html( str_repeat( '★', (int) $r->stars ) . str_repeat( '☆', max( 0, 5 - (int) $r->stars ) ) ) );
		}
		$o .= '<h3>' . esc_html__( 'Ratings', 'songpress' ) . '</h3>' . self::table( array( __( 'When', 'songpress' ), __( 'Who', 'songpress' ), __( 'Song', 'songpress' ), __( 'Stars', 'songpress' ) ), $rows );
		if ( $d['top'] ) {
			$items = array();
			foreach ( $d['top'] as $r ) {
				$items[] = array( $r->serial . '  ' . $r->title, (float) $r->avg_stars, number_format( (float) $r->avg_stars, 1 ) . ' ★ · ' . (int) $r->votes );
			}
			$o .= '<h3>' . esc_html__( 'Top rated songs', 'songpress' ) . '</h3>' . Songpress_Money::bars( $items );
		}
		$rows = array();
		foreach ( $d['favs'] as $r ) {
			$rows[] = array( self::song( $r->song_id, $r->serial, $r->title ), (int) $r->n );
		}
		$o .= '<h3>' . esc_html__( 'Most favorited', 'songpress' ) . '</h3>' . self::table( array( __( 'Song', 'songpress' ), __( 'People', 'songpress' ) ), $rows, array( 1 ) );

		// playlists
		$rows = array();
		foreach ( $d['lists'] as $r ) {
			$rows[] = array( esc_html( $r->name ), esc_html( self::who( $r->user_id ) ), (int) $r->n, esc_html( (int) $r->shared ? __( 'Shared with everyone', 'songpress' ) : __( 'Private', 'songpress' ) ), esc_html( (string) $r->created_at ) );
		}
		$o .= '<h3>' . esc_html__( 'Playlists', 'songpress' ) . '</h3>' . self::table( array( __( 'Playlist', 'songpress' ), __( 'Made by', 'songpress' ), __( 'Songs', 'songpress' ), __( 'Sharing', 'songpress' ), __( 'Made', 'songpress' ) ), $rows, array( 2 ) );

		// shares
		$rows = array();
		foreach ( $d['shares'] as $r ) {
			$rows[] = array( self::song( $r->song_id, $r->serial, $r->title ), (int) $r->n, (int) $r->who, esc_html( $r->last ) );
		}
		$o .= '<h3>' . esc_html__( 'Songs shared', 'songpress' ) . '</h3>' . self::table( array( __( 'Song', 'songpress' ), __( 'Shares', 'songpress' ), __( 'People', 'songpress' ), __( 'Last shared', 'songpress' ) ), $rows, array( 1, 2 ) );

		// edits
		$rows = array();
		foreach ( $d['edits'] as $r ) {
			$rows[] = array( esc_html( $r->created_at ), esc_html( self::who( $r->user_id ) ), self::song( $r->song_id, (string) $r->serial, (string) $r->title ), esc_html( str_replace( '_', ' ', $r->action ) . ( '' !== trim( (string) $r->detail ) ? ': ' . mb_substr( (string) $r->detail, 0, 80 ) : '' ) ) );
		}
		$o .= '<h3>' . esc_html__( 'Edits', 'songpress' ) . '</h3>' . self::table( array( __( 'When', 'songpress' ), __( 'Who', 'songpress' ), __( 'Song', 'songpress' ), __( 'What', 'songpress' ) ), $rows );

		// latest
		$rows = array();
		foreach ( $d['recent'] as $r ) {
			$rows[] = array( esc_html( $r->created_at ), esc_html( self::who( $r->user_id ) ), esc_html( ( $lab[ $r->kind ] ?? $r->kind ) . ( '' !== $r->detail ? ' (' . $r->detail . ')' : '' ) ), self::song( $r->song_id, (string) $r->serial, (string) $r->title ), esc_html( $r->device ) );
		}
		$o .= '<h3>' . esc_html__( 'Latest activity', 'songpress' ) . '</h3>' . self::table( array( __( 'When', 'songpress' ), __( 'Who', 'songpress' ), __( 'What', 'songpress' ), __( 'Song', 'songpress' ), __( 'Device', 'songpress' ) ), $rows );
		return $o . '</div>';
	}
}
