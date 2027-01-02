<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * A version released under another title than its work: that title goes into the original's Other titles (Adam, 2026-12-28), so
 * searches and royalty statements that use it find the work. Titles are only ever added, never removed or rewritten.
 *
 * The editor saves as you type, so a title is not added at each save but a minute after the last one, or when the original is opened.
 * While the original is open somewhere it waits, because a change from outside would stop that page from saving.
 * A title taken out of Other titles by hand is not put back unless a release title changes again.
 */
class Songpress_OtherTitles {
	const OPTION = 'songpress_other_titles';      // the one-time pass over the versions already in Works
	const WAIT   = 'songpress_other_titles_wait'; // after a backup that failed, the next try is an hour later
	const HOOK   = 'songpress_add_other_titles';
	const OPEN   = 'songpress_ot_open_';          // + the original's id, while its page may be open
	const HANDS_OFF = 1800; // seconds an original is taken to be open after it was shown or saved

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'settle' ) );
	}

	/* ---------- which titles ---------- */

	/** A title as it is compared: capitals and extra spaces make no difference, anything else does. */
	private static function key( $title ) {
		$t = preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $title );
		return mb_strtolower( trim( null === $t ? (string) $title : $t ), 'UTF-8' );
	}

	/** Pure: those of $titles that are neither the work's title nor in its Other titles yet, each once. */
	public static function missing( $title, $other, array $titles ) {
		$have = array( '' => 1, self::key( $title ) => 1 );
		// Titles are read one per line, and ; or | part them too. A whole line counts as well: a title can have one of those in it.
		foreach ( array_merge( preg_split( '/[\r\n]+/', (string) $other ), preg_split( '/[\r\n;|]+/', (string) $other ) ) as $t ) {
			$have[ self::key( $t ) ] = 1;
		}
		$out = array();
		foreach ( $titles as $t ) {
			$k = self::key( $t );
			if ( ! isset( $have[ $k ] ) ) {
				$have[ $k ] = 1;
				$out[]      = trim( (string) $t );
			}
		}
		return $out;
	}

	/** Adds what is missing to an original's Other titles. $titles: serial number of the version => its release title. Returns how many were added. */
	private static function add( $root_id, array $titles, $once = false ) {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		for ( $try = 0; $try < 3; $try++ ) {
			$root = Songpress_Songs::get( (int) $root_id );
			$new  = $root && 0 === (int) $root->version_no ? self::missing( $root->title, $root->alt_titles, $titles ) : array();
			if ( ! $new ) {
				return 0;
			}
			$was  = rtrim( (string) $root->alt_titles );
			$text = ( '' === $was ? '' : $was . "\n" ) . implode( "\n", $new );
			$rev  = (int) $root->revision;
			// Only if nobody saved it since it was read just now; otherwise it is read again.
			Songpress_MoneyFollows::watch( $root );
			if ( 1 === (int) $wpdb->update( $t, array( 'alt_titles' => $text, 'revision' => $rev + 1 ), array( 'id' => (int) $root->id, 'revision' => $rev ) ) ) {
				Songpress_Songs::reset_lists();
				// Versions that hold the original's list hold the new one: that is how they keep getting what is typed on the original
				// (Songpress_Songs::sync_shared()). Their revision stays as it is, since the page the title was typed on is likely still open.
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, alt_titles FROM {$t} WHERE family_id = %d AND version_no > 0", (int) $root->family_id ) ) as $v ) { // phpcs:ignore WordPress.DB
					if ( (string) $v->alt_titles === (string) $root->alt_titles ) {
						$wpdb->update( $t, array( 'alt_titles' => $text ), array( 'id' => (int) $v->id ) );
					}
				}
				Songpress_MoneyFollows::saved( (int) $root->id );
				$from = array();
				foreach ( $new as $x ) {
					$from[] = array( $x, (string) array_search( $x, array_map( 'trim', $titles ), true ) );
				}
				Songpress_History::log( (int) $root->id, 'other_titles_added', array( 'titles' => $from ) + ( $once ? array( 'once' => 1 ) : array() ) );
				return count( $new );
			}
		}
		return 0;
	}

	/* ---------- every save ---------- */

	/** A work was saved: note it when a version's release title, or the work title its versions are compared with, changed. */
	public static function saved( $was, array $data ) {
		$f = 0 === (int) $was->version_no ? 'title' : 'release_title';
		if ( array_key_exists( $f, $data ) && self::key( $was->$f ) !== self::key( $data[ $f ] ) ) {
			self::queue( (int) $was->id );
		}
	}

	/** Look at this work's titles in a minute. Asked again before then, the minute starts over. */
	public static function queue( $song_id, $in = 60 ) {
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			$args = array( (int) $song_id );
			wp_clear_scheduled_hook( self::HOOK, $args );
			wp_schedule_single_event( time() + $in, self::HOOK, $args );
		}
	}

	/** The minute has passed: a version's title, or every version's when the work's own title changed, goes to the original. */
	public static function settle( $song_id ) {
		$song = Songpress_Songs::get( (int) $song_id );
		$fam  = $song ? self::family( (int) $song->family_id ) : null;
		if ( ! $fam ) {
			return;
		}
		if ( get_transient( self::OPEN . $fam['root'] ) || strtotime( $fam['saved'] . ' UTC' ) > time() - self::HANDS_OFF ) {
			if ( self::missing( $fam['title'], $fam['other'], $fam['titles'] ) ) {
				self::queue( (int) $song->id, 300 );
			}
			return;
		}
		self::add( $fam['root'], 0 === (int) $song->version_no ? $fam['titles'] : array_intersect_key( $fam['titles'], array( $song->serial => 1 ) ) );
	}

	/** The original's page is about to be shown: titles still waiting go in first, so the page has them. */
	public static function opened( $song_id ) {
		$song = Songpress_Songs::get( (int) $song_id );
		if ( ! $song || 0 !== (int) $song->version_no || ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}
		$fam = self::family( (int) $song->family_id );
		$add = array();
		foreach ( $fam['ids'] as $serial => $id ) {
			if ( wp_next_scheduled( self::HOOK, array( $id ) ) ) {
				wp_clear_scheduled_hook( self::HOOK, array( $id ) );
				$add += $id === $fam['root'] ? $fam['titles'] : array_intersect_key( $fam['titles'], array( $serial => 1 ) );
			}
		}
		if ( $add ) {
			self::add( $fam['root'], $add );
		}
		set_transient( self::OPEN . $fam['root'], 1, self::HANDS_OFF );
	}

	/** An original with the release titles of its versions, or null when there is no original. */
	private static function family( $family_id ) {
		global $wpdb;
		$t   = Songpress_Install::table( 'songs' );
		$out = array( 'root' => 0, 'ids' => array(), 'titles' => array() );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, version_no, serial, title, alt_titles, release_title, updated_at FROM {$t} WHERE family_id = %d ORDER BY version_no", (int) $family_id ) ) as $r ) { // phpcs:ignore WordPress.DB
			$out['ids'][ $r->serial ] = (int) $r->id;
			if ( 0 === (int) $r->version_no ) {
				$out = array_merge( $out, array( 'root' => (int) $r->id, 'title' => (string) $r->title, 'other' => (string) $r->alt_titles, 'saved' => (string) $r->updated_at ) );
			} elseif ( '' !== trim( (string) $r->release_title ) ) {
				$out['titles'][ $r->serial ] = (string) $r->release_title;
			}
		}
		return $out['root'] ? $out : null;
	}

	/* ---------- once, for the versions already in Works ---------- */

	private static function state() {
		$st = get_option( self::OPTION, array() );
		return is_array( $st ) ? $st : array();
	}

	private static function save( array $st ) {
		update_option( self::OPTION, $st, false );
	}

	public static function done() {
		return ! empty( self::state()['done'] );
	}

	/** Works through $limit originals that lack a title. A backup comes first; without one nothing is changed. Returns true when there are none left. */
	public static function batch( $limit = 200 ) {
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		$todo = array_diff_key( self::todo(), array_flip( $st['tried'] ?? array() ) );
		if ( $todo && empty( $st['backup'] ) ) {
			$file = class_exists( 'Songpress_Backup' ) ? (string) Songpress_Backup::snapshot( 'before release titles were added to Other titles' ) : '';
			if ( '' === $file ) {
				self::save( array( 'no_backup' => current_time( 'mysql', true ) ) );
				set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
				return false;
			}
			$st = array( 'backup' => $file, 'works' => 0, 'titles' => 0, 'tried' => array() );
			self::save( $st );
		}
		foreach ( array_slice( $todo, 0, (int) $limit, true ) as $root => $titles ) {
			$n             = self::add( $root, $titles, true );
			$st['titles'] += $n;
			$st['works']  += $n ? 1 : 0;
			$st['tried'][] = $root;
		}
		if ( count( $todo ) <= (int) $limit ) {
			unset( $st['tried'] );
			$st['done'] = 1;
		}
		self::save( $st );
		return ! empty( $st['done'] );
	}

	/** Originals that lack a release title one of their versions has: original's id => serial number => title. */
	private static function todo() {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$out  = array();
		$rows = (array) $wpdb->get_results( "SELECT r.id, r.title, r.alt_titles, v.serial, v.release_title FROM {$t} v JOIN {$t} r ON r.family_id = v.family_id AND r.version_no = 0 WHERE v.version_no > 0 AND COALESCE(v.release_title,'') <> '' ORDER BY r.id, v.version_no" ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			if ( self::missing( $r->title, $r->alt_titles, array( $r->release_title ) ) ) {
				$out[ (int) $r->id ][ $r->serial ] = (string) $r->release_title;
			}
		}
		return $out;
	}

	/* ---------- what the person sees ---------- */

	/** "Harbor Lights (0001-01), Moonlight (0001-02)" from the history line's detail. */
	public static function line( $titles ) {
		return implode( ', ', array_map( function ( $x ) {
			return $x[0] . ' (' . $x[1] . ')';
		}, (array) $titles ) );
	}

	/** On Health: every work that got a title, and the backup taken first. A title another work has too is marked: a statement line with only that title could be either. */
	public static function report_html() {
		global $wpdb;
		$st   = self::state();
		$head = '<div id="other-titles"><h3>' . esc_html__( 'Release titles added to Other titles', 'songpress' ) . '</h3><p class="spe-help">';
		if ( empty( $st['backup'] ) ) {
			return empty( $st['no_backup'] ) || ! empty( $st['done'] ) ? '' : $head . esc_html__( 'Not done yet: a backup has to come first, and it could not be made. SongPress tries again every hour, and nothing changes until then.', 'songpress' ) . '</p></div>';
		}
		$t     = Songpress_Install::table( 'songs' );
		$h     = Songpress_Install::table( 'history' );
		$whose = array();
		foreach ( (array) $wpdb->get_results( "SELECT serial, title, alt_titles FROM {$t} WHERE version_no = 0 ORDER BY id" ) as $r ) { // phpcs:ignore WordPress.DB
			foreach ( array_merge( array( $r->title ), preg_split( '/[\r\n;|]+/', (string) $r->alt_titles ) ) as $x ) {
				$whose[ self::key( $x ) ][ $r->serial ] = 1;
			}
		}
		$o = '';
		foreach ( (array) $wpdb->get_results( "SELECT s.id, s.serial, s.title, h.detail FROM {$h} h JOIN {$t} s ON s.id = h.song_id WHERE h.action = 'other_titles_added' ORDER BY s.serial" ) as $r ) { // phpcs:ignore WordPress.DB
			$d = json_decode( (string) $r->detail, true );
			if ( empty( $d['once'] ) ) {
				continue; // added since, by a save
			}
			$bits = array();
			foreach ( (array) $d['titles'] as $x ) {
				$also   = array_diff( array_keys( $whose[ self::key( $x[0] ) ] ?? array() ), array( $r->serial ) );
				$bits[] = self::line( array( $x ) ) . ( $also ? ' - ' . sprintf( /* translators: %s: serial numbers */ __( 'also a title of %s', 'songpress' ), implode( ', ', $also ) ) : '' );
			}
			$o .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $r->id ) ) . '"><b>' . esc_html( $r->serial . ' ' . $r->title ) . '</b></a> ' . esc_html( implode( '; ', $bits ) ) . '</li>';
		}
		return $head . esc_html( empty( $st['done'] ) ? __( 'Still working through Works.', 'songpress' ) . ' ' : '' )
			. esc_html( sprintf( /* translators: 1: titles, 2: works, 3: file name */ __( 'Titles added: %1$d, on %2$d works. Backup taken first: %3$s.', 'songpress' ), (int) $st['titles'], (int) $st['works'], (string) $st['backup'] ) ) . '</p>'
			. ( '' !== $o ? '<details><summary>' . esc_html__( 'See each work', 'songpress' ) . '</summary><ul class="spa-list">' . $o . '</ul></details>' : '' ) . '</div>';
	}
}
