<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Once (Adam, 2026-12-28): versions made before an original and its ordinary versions had one set of words, writers, publishers and
 * publishing numbers (Songpress_Fields) take what is the original's now. It starts when Songpress_PutBack has finished, and a backup is
 * taken before anything changes; without one nothing is changed.
 * - Words, a copyright date or a number that only versions have goes to the original first (the lowest version number that has it).
 * - Then each version follows its original, and what it had of its own is noted in its history. Blanks that pass down are filled in.
 * - Status, type, cover, audio and performers stay as they are on versions that exist.
 */
class Songpress_TakeOriginal {
	const OPTION = 'songpress_take_original';
	const WAIT   = 'songpress_take_original_wait'; // after a backup that failed, the next try is an hour later

	private static function state() {
		$st = get_option( self::OPTION, array() );
		return is_array( $st ) ? $st : array();
	}

	public static function done() {
		return ! empty( self::state()['done'] );
	}

	/** Works through $limit families of versions. Returns true once all have been looked at. */
	public static function batch( $limit = 50 ) {
		global $wpdb;
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( ! Songpress_PutBack::done() ) {
			return false;
		}
		$t    = Songpress_Install::table( 'songs' );
		$fams = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT family_id FROM {$t} WHERE version_no > 0 AND family_id > %d ORDER BY family_id LIMIT %d", (int) ( $st['after'] ?? 0 ), (int) $limit ) ) ); // phpcs:ignore WordPress.DB
		if ( $fams && empty( $st['backup'] ) ) {
			$file = class_exists( 'Songpress_Backup' ) ? (string) Songpress_Backup::snapshot( 'before versions shared one set with their original' ) : '';
			if ( '' === $file ) {
				set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
				return false;
			}
			$st = array( 'backup' => $file, 'after' => 0, 'took' => array() );
			update_option( self::OPTION, $st, false );
		}
		foreach ( $fams as $fam ) {
			$one = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d LIMIT 1", $fam ) ); // phpcs:ignore WordPress.DB
			if ( ! Songpress_Songs::lock_family( $one ) ) {
				return false; // somebody is saving it: carry on from here on the next request
			}
			$again = (int) ( $st['doing'] ?? 0 ) === $fam; // the last request was cut off in the middle of this one
			if ( ! $again ) {
				$st['doing'] = $fam;
				update_option( self::OPTION, $st, false );
			}
			$st['took']  = array_values( array_unique( array_merge( $st['took'], self::family( $fam, $again ) ) ) );
			$st['after'] = $fam;
			unset( $st['doing'] );
			update_option( self::OPTION, $st, false );
			Songpress_Songs::unlock_family();
		}
		if ( count( $fams ) < (int) $limit ) {
			$st['done'] = 1;
			update_option( self::OPTION, $st, false );
			return true;
		}
		return false;
	}

	/** One work and its versions; $again when it was cut off, and the money of any of them may still be split the old way. Returns the ids of the versions something was replaced on. */
	private static function family( $fam, $again ) {
		global $wpdb;
		$root = Songpress_Songs::original_id( $fam );
		if ( ! $root ) {
			return array();
		}
		$t    = Songpress_Install::table( 'songs' );
		$vers = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no > 0 AND own_writers = 0 ORDER BY version_no", (int) $fam ) ) ); // phpcs:ignore WordPress.DB
		$took = array();
		$auto = Songpress_Songs::$auto_users;
		Songpress_Songs::$auto_users = false; // it would work every source out again; only writers' money can change here
		Songpress_Songs::forget_credits();
		try {
			self::move_up( $root, $vers );
			foreach ( $vers as $id ) {
				$who = self::writers( $id );
				$n   = self::notes( $id );
				Songpress_Songs::sync_shared( $root, $id );
				if ( self::notes( $id ) > ( $again ? 0 : $n ) ) {
					$took[] = $id;
				}
				if ( ( $again || self::writers( $id ) !== $who ) && class_exists( 'Songpress_Uploads' ) ) { // DistroKid money goes by the performers, which stay
					Songpress_Uploads::rebuild_song_people( $id, false, array( 'ascap', 'mlc', 'ccli' ) );
				}
			}
			Songpress_Songs::sync_shared( $root ); // what moved up reaches the Unique versions that had none
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no > 0", (int) $fam ) ) as $id ) { // phpcs:ignore WordPress.DB
				Songpress_Songs::mark_own( (int) $id );
			}
		} finally {
			Songpress_Songs::$auto_users = $auto;
		}
		return $took;
	}

	/** What the original has nothing for comes from the first version that has it: words, the copyright date and publishing numbers. */
	private static function move_up( $root, array $vers ) {
		$song  = Songpress_Songs::get( $root );
		$codes = Songpress_Songs::identifiers( $root );
		$has   = array_fill_keys( array_merge( array_map( function ( $c ) { return $c->kind; }, $codes ), Songpress_Songs::RELEASE_IDENTIFIERS ), 1 );
		$set   = array();
		$more  = array();
		foreach ( $vers as $id ) {
			$v = Songpress_Songs::get( $id );
			foreach ( Songpress_Fields::shared() as $f ) {
				if ( '' === trim( (string) $song->$f ) && ! isset( $set[ $f ] ) && '' !== trim( (string) $v->$f ) ) {
					$set[ $f ] = (string) $v->$f;
				}
			}
			$its = array();
			foreach ( Songpress_Songs::identifiers( $id ) as $c ) {
				if ( ! isset( $has[ $c->kind ] ) && '' !== trim( (string) $c->value ) ) {
					$more[ $c->kind ][] = (string) $c->value;
					$its[ $c->kind ]    = 1;
				}
			}
			$has += $its;
		}
		if ( $set ) {
			Songpress_Songs::update( $root, $set );
		}
		if ( $more ) {
			Songpress_Songs::set_work_codes( $root, $more );
		}
	}

	private static function writers( $id ) {
		$o = array();
		foreach ( Songpress_Songs::credits( $id ) as $c ) {
			if ( 'writer' === $c->role ) {
				$o[] = array( (string) $c->name, null === $c->share || '' === (string) $c->share ? '' : (float) $c->share );
			}
		}
		return $o;
	}

	/** How many times something of its own was noted as replaced on a version. */
	private static function notes( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'history' ) . " WHERE song_id = %d AND action = 'took_original'", (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/** On Health: whether it is finished, the backup it took, and each version something was replaced on. */
	public static function report_html() {
		$st = self::state();
		if ( empty( $st['backup'] ) ) {
			return '';
		}
		global $wpdb;
		$list = '';
		$took = array_map( 'intval', (array) $st['took'] );
		$rows = $took ? (array) $wpdb->get_results( 'SELECT h.*, s.serial, s.title FROM ' . Songpress_Install::table( 'history' ) . ' h JOIN ' . Songpress_Install::table( 'songs' ) . " s ON s.id = h.song_id WHERE h.action = 'took_original' AND h.song_id IN (" . implode( ',', $took ) . ') ORDER BY s.serial, h.id' ) : array(); // phpcs:ignore WordPress.DB
		foreach ( $rows as $h ) {
			$list .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $h->song_id ) ) . '">' . esc_html( $h->serial . ' ' . $h->title ) . '</a><small>' . esc_html( Songpress_History::describe( $h ) ) . '</small></li>';
		}
		return '<div id="take-original"><h3>' . esc_html__( 'Versions sharing one set with their original', 'songpress' ) . '</h3>' . self::report_line()
			. ( $list ? '<details><summary>' . esc_html__( 'What each one had before', 'songpress' ) . '</summary><ul class="spa-list">' . $list . '</ul></details>' : '' ) . '</div>';
	}

	public static function report_line() {
		$st = self::state();
		return '<p class="spe-help">' . esc_html( ( empty( $st['done'] ) ? __( 'Still working through Works.', 'songpress' ) . ' ' : '' )
			. sprintf( /* translators: 1: versions, 2: file name */ __( 'Versions that took something from their original work: %1$d. Backup taken first: %2$s.', 'songpress' ), count( $st['took'] ?? array() ), (string) ( $st['backup'] ?? '' ) ) ) . '</p>';
	}
}
