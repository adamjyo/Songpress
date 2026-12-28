<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Once: no version in Works is marked Unique any more (Adam, 2026-12-27). A backup is taken first; without one nothing is changed.
 *
 * A version that is not Unique takes its key, tempo, time signature, words, charts, writers and publishers from its original work, so
 * nothing typed on a version may go missing when its tick comes off:
 * - What the original has nothing for, and a version does, moves to the original first (the lowest version number that has it).
 * - What differs from the original is written, whole, to the version's history before anything changes. That record is not in backups
 *   and is never pruned. The version's own screen shows it, and Health lists every version it happened to.
 * - Publishers of its own, not the original's, move to the version's co-publishing and cover details (Songpress_VersionInfo), which stay
 *   with the version. Publishers already typed there are not changed.
 * A work whose original was only just made (Songpress_Songs::make_root()) goes the same way, marked Unique or not: nobody ever compared its
 * versions with that original, and its next save would write over them without a record.
 * Versions with no original work are left as they are. Once done it never runs again, so a version ticked Unique later stays Unique.
 */
class Songpress_UniqueOff {
	const OPTION = 'songpress_unique_off';
	const WAIT   = 'songpress_unique_off_wait'; // after a backup that failed, the next try is an hour later
	const HELD   = 'held_before';
	const NEW_ROOT = "'version_to_original','original_made'"; // what make_root() writes to an original's history
	const ROLES  = array( 'writer', 'publisher' ); // the people the record holds
	const FIELDS = array( 'musical_key', 'tempo', 'time_signature', 'lyrics', 'chords_lyrics', 'chordpro' ); // the fields it holds, of those that are the original's on a version
	const PART   = 60000; // history keeps 65,535 bytes a row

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

	/** Works through $limit families of versions. Returns true once every version has been looked at. */
	public static function batch( $limit = 50 ) {
		global $wpdb;
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		$t    = Songpress_Install::table( 'songs' );
		$new  = 'SELECT s.family_id FROM ' . Songpress_Install::table( 'history' ) . " h JOIN {$t} s ON s.id = h.song_id WHERE h.action IN (" . self::NEW_ROOT . ')';
		$next = "SELECT DISTINCT family_id FROM {$t} WHERE version_no > 0 AND (own_writers = 1 OR family_id IN ({$new})) AND family_id > %d ORDER BY family_id LIMIT %d";
		if ( empty( $st['backup'] ) ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( $next, 0, 1 ) ) ) { // phpcs:ignore WordPress.DB
				self::save( array( 'done' => 1 ) ); // nothing is marked Unique, and no original is new
				return true;
			}
			$file = class_exists( 'Songpress_Backup' ) ? (string) Songpress_Backup::snapshot( 'before Unique was turned off' ) : '';
			if ( '' === $file ) {
				$st['no_backup'] = current_time( 'mysql', true );
				self::save( $st );
				set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
				return false;
			}
			$st = array( 'backup' => $file, 'at' => current_time( 'mysql', true ), 'after' => 0, 'off' => 0, 'left' => 0, 'kept' => 0 );
			self::save( $st );
		}
		$fams = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $next, (int) $st['after'], (int) $limit ) ) ); // phpcs:ignore WordPress.DB
		$last = count( $fams ) < (int) $limit;
		$half = (int) ( $st['doing'] ?? 0 ); // a family the last request stopped in the middle of
		if ( $half && ! in_array( $half, $fams, true ) ) {
			array_unshift( $fams, $half );
		}
		foreach ( $fams as $fam ) {
			$st['doing'] = $fam;
			self::save( $st );
			foreach ( self::family( $fam, $fam === $half ) as $k => $n ) {
				$st[ $k ] += $n;
			}
			$st['after'] = $fam;
			unset( $st['doing'] );
			self::save( $st );
		}
		if ( $last ) {
			$st['done'] = 1;
			self::save( $st );
		}
		return $last;
	}

	/** One work and its versions. $again: an earlier request stopped part of the way through it. */
	private static function family( $fam, $again ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$cr   = Songpress_Install::table( 'credits' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE family_id = %d ORDER BY version_no", (int) $fam ) ); // phpcs:ignore WordPress.DB
		$root = null;
		$vers = array();
		$on   = 0;
		Songpress_Songs::forget_credits();
		foreach ( $rows as $r ) {
			$r->people = self::people( (int) $r->id );
			if ( 0 === (int) $r->version_no ) {
				$root = $r;
				continue;
			}
			$vers[] = $r;
			$on    += empty( $r->own_writers ) ? 0 : 1;
		}
		if ( ! $root ) {
			return array( 'left' => $on );
		}

		$new = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Songpress_Install::table( 'history' ) . ' WHERE song_id = %d AND action IN (' . self::NEW_ROOT . ') LIMIT 1', (int) $root->id ) ); // phpcs:ignore WordPress.DB

		// What the original has nothing for comes from the first version that has it.
		$fill  = array();
		$roles = array();
		$from  = array();
		foreach ( $vers as $v ) {
			foreach ( array_intersect( self::FIELDS, Songpress_Fields::same( 'version' ) ) as $f ) {
				if ( '' === trim( (string) $root->$f ) && ! isset( $fill[ $f ] ) && '' !== trim( (string) $v->$f ) ) {
					$fill[ $f ]           = (string) $v->$f;
					$from[ $v->serial ][] = $f;
				}
			}
			foreach ( array_intersect( self::ROLES, Songpress_Fields::same_roles( 'version' ) ) as $role ) {
				if ( ! $root->people[ $role ] && ! isset( $roles[ $role ] ) && $v->people[ $role ] ) {
					$roles[ $role ]       = $v;
					$from[ $v->serial ][] = $role;
				}
			}
		}
		$after = clone $root;
		foreach ( $fill as $f => $text ) {
			$after->$f = $text;
		}
		foreach ( $roles as $role => $v ) {
			$after->people[ $role ] = $v->people[ $role ];
		}

		// Keep what will be replaced, for every version, before anything changes.
		$turn = array();
		foreach ( $vers as $v ) {
			if ( empty( $v->own_writers ) && ! $from && ! $again && ! $new ) {
				continue; // it follows the original already, and the original is not changing
			}
			$v->held = self::differs( $v, $after );
			if ( $v->held && ! self::hold( $v ) ) {
				return array( 'kept' => $on ); // it could not be kept, so this work stays as it is
			}
			if ( ! self::keep_publishers( $v, $after ) ) {
				return array( 'kept' => $on );
			}
			$turn[] = $v;
		}

		if ( $fill ) {
			if ( class_exists( 'Songpress_LyricVersions' ) ) {
				Songpress_LyricVersions::record( $root, $fill );
			}
			$wpdb->update( $t, $fill, array( 'id' => (int) $root->id ) );
		}
		foreach ( $roles as $role => $v ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$cr} WHERE song_id = %d AND role = %s", (int) $root->id, $role ) ); // phpcs:ignore WordPress.DB -- rows with no name on them
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$cr} (song_id, role, name, ipi, share, user_id, position) SELECT %d, role, name, ipi, share, user_id, position FROM {$cr} WHERE song_id = %d AND role = %s", (int) $root->id, (int) $v->id, $role ) ); // phpcs:ignore WordPress.DB
		}
		if ( $from ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET revision = revision + 1, updated_at = %s WHERE id = %d", current_time( 'mysql', true ), (int) $root->id ) ); // phpcs:ignore WordPress.DB
			Songpress_Songs::forget_credits();
			foreach ( $from as $serial => $fields ) {
				Songpress_History::log( (int) $root->id, 'unique_filled', array( 'from' => (string) $serial, 'fields' => $fields ) );
			}
			if ( isset( $roles['writer'] ) ) {
				self::split_again( (int) $root->id );
			}
		}

		$off  = 0;
		$auto = Songpress_Songs::$auto_users;
		Songpress_Songs::$auto_users = false; // it would work every source out again; only writers' money can change here
		try {
			foreach ( $turn as $v ) {
				if ( ! empty( $v->own_writers ) ) {
					Songpress_Songs::set_unique( (int) $v->id, false );
					++$off;
				} else {
					Songpress_Songs::sync_shared( (int) $root->id, (int) $v->id );
				}
				if ( isset( $v->held['people'] ) || ( $again && $v->people['writer'] ) ) {
					Songpress_Songs::forget_credits();
					self::split_again( (int) $v->id );
				}
				if ( $v->held ) {
					self::note( $v );
				}
			}
		} finally {
			Songpress_Songs::$auto_users = $auto;
		}
		return array( 'off' => $off );
	}

	/**
	 * A version's own publishers, about to be replaced by the original's, stay on it as the publishers of this version. Its own means
	 * other names than the original's, or another share. False when they could not be saved.
	 */
	private static function keep_publishers( $v, $root ) {
		$its  = array();
		$mine = array();
		foreach ( $root->people['publisher'] as $r ) {
			$its[ mb_strtolower( trim( $r['name'] ) ) ] = $r['share'];
		}
		$own = false;
		foreach ( $v->people['publisher'] as $r ) {
			$k          = mb_strtolower( trim( $r['name'] ) );
			$mine[ $k ] = 1;
			$own        = $own || ! isset( $its[ $k ] ) || ( '' !== $r['share'] && $r['share'] !== $its[ $k ] );
		}
		if ( ! $mine || ( ! $own && count( $mine ) === count( $its ) ) || Songpress_VersionInfo::publishers( $v ) ) {
			return true;
		}
		return Songpress_VersionInfo::set_publishers( (int) $v->id, $v->people['publisher'] );
	}

	/** ASCAP, MLC and CCLI money goes by the writers and their shares, so it is split again when those change. DistroKid's is not touched. */
	private static function split_again( $id ) {
		if ( class_exists( 'Songpress_Uploads' ) ) {
			Songpress_Uploads::rebuild_song_people( $id, false, array( 'ascap', 'mlc', 'ccli' ) );
		}
	}

	/** Writers and publishers by role, everything typed on them. */
	private static function people( $id ) {
		$out = array_fill_keys( self::ROLES, array() );
		foreach ( Songpress_Songs::credits( $id ) as $c ) {
			if ( isset( $out[ $c->role ] ) && '' !== trim( (string) $c->name ) ) {
				$out[ $c->role ][] = array( 'name' => (string) $c->name, 'ipi' => (string) $c->ipi, 'share' => null === $c->share || '' === $c->share ? '' : (string) (float) $c->share );
			}
		}
		return $out;
	}

	private static function plain( $s ) {
		return trim( str_replace( "\r\n", "\n", (string) $s ) );
	}

	/** What the version holds that its original will not: field => text, and people => role => rows. */
	private static function differs( $v, $root ) {
		$out = array();
		foreach ( array_intersect( self::FIELDS, Songpress_Fields::same( 'version' ) ) as $f ) {
			if ( '' !== self::plain( $v->$f ) && self::plain( $v->$f ) !== self::plain( $root->$f ) ) {
				$out[ $f ] = (string) $v->$f;
			}
		}
		foreach ( array_intersect( self::ROLES, Songpress_Fields::same_roles( 'version' ) ) as $role ) {
			if ( $v->people[ $role ] && $v->people[ $role ] !== $root->people[ $role ] ) {
				$out['people'][ $role ] = $v->people[ $role ];
			}
		}
		return $out;
	}

	/* ---------- the record of what a version held ---------- */

	/** Writes it to the version's history, in as many rows as it needs, and reads it back. False when it is not all there. */
	private static function hold( $v ) {
		global $wpdb;
		$want = $v->held;
		$last = self::held( (int) $v->id );
		if ( $last && $last['data'] === $want ) {
			return true; // kept by the request that stopped
		}
		$parts = array( array() );
		$size  = 0;
		foreach ( $want as $k => $x ) {
			$text = 'people' === $k ? (string) wp_json_encode( $x ) : $x;
			for ( $i = 0, $n = mb_strlen( $text, 'UTF-8' ); $i < $n; $i += 4000 ) {
				$piece = mb_substr( $text, $i, 4000, 'UTF-8' );
				$len   = strlen( (string) wp_json_encode( array( $k, $piece ) ) ) + 1;
				if ( $size && $size + $len > self::PART - 200 ) {
					$parts[] = array();
					$size    = 0;
				}
				$parts[ count( $parts ) - 1 ][] = array( $k, $piece );
				$size                          += $len;
			}
		}
		$set = uniqid();
		foreach ( $parts as $i => $p ) {
			$wpdb->insert( Songpress_Install::table( 'history' ), array(
				'song_id'    => (int) $v->id,
				'user_id'    => 0,
				'action'     => self::HELD,
				'detail'     => (string) wp_json_encode( array( 'set' => $set, 'part' => $i + 1, 'of' => count( $parts ), 'd' => $p ) ),
				'created_at' => current_time( 'mysql', true ),
			) );
		}
		$back = self::held( (int) $v->id );
		return $back && $back['data'] === $want;
	}

	/** The newest whole record for a version: array( id, at, data ), or null. */
	public static function held( $song_id ) {
		$all = self::records( $song_id );
		return $all ? end( $all ) : null;
	}

	/** Every whole record for a version, oldest first. The id is that of its last history row. */
	public static function records( $song_id ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'history' );
		$sets = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, detail, created_at FROM {$t} WHERE song_id = %d AND action = %s ORDER BY id", (int) $song_id, self::HELD ) ) as $r ) { // phpcs:ignore WordPress.DB
			$d = json_decode( (string) $r->detail, true );
			if ( is_array( $d ) && isset( $d['set'], $d['part'], $d['of'], $d['d'] ) ) {
				$sets[ $d['set'] ]['of']                    = (int) $d['of'];
				$sets[ $d['set'] ]['id']                    = (int) $r->id;
				$sets[ $d['set'] ]['at']                    = (string) $r->created_at;
				$sets[ $d['set'] ]['parts'][ (int) $d['part'] ] = (array) $d['d'];
			}
		}
		$out = array();
		foreach ( $sets as $s ) {
			if ( count( $s['parts'] ) !== $s['of'] ) {
				continue;
			}
			$data = array();
			foreach ( $s['parts'] as $pieces ) {
				foreach ( $pieces as $p ) {
					$data[ $p[0] ] = ( $data[ $p[0] ] ?? '' ) . $p[1];
				}
			}
			if ( isset( $data['people'] ) ) {
				$data['people'] = (array) json_decode( $data['people'], true );
			}
			$out[] = array( 'id' => $s['id'], 'at' => $s['at'], 'data' => $data );
		}
		return $out;
	}

	/** The short line for the version's history and the list in Health. */
	private static function note( $v ) {
		global $wpdb;
		$t = Songpress_Install::table( 'history' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE song_id = %d AND action = 'unique_cleared' LIMIT 1", (int) $v->id ) ) ) { // phpcs:ignore WordPress.DB
			return;
		}
		$was = array();
		foreach ( $v->held as $k => $x ) {
			if ( 'people' === $k ) {
				foreach ( $x as $role => $rows ) {
					$was[ $role ] = mb_substr( self::names( $rows ), 0, 300 );
				}
			} else {
				$was[ $k ] = in_array( $k, Songpress_History::LONG_FIELDS, true ) ? '' : $x;
			}
		}
		Songpress_History::log( (int) $v->id, 'unique_cleared', array( 'was' => $was ) );
	}

	private static function names( $rows ) {
		return implode( ', ', array_map( function ( $r ) {
			return $r['name'] . ( '' !== (string) $r['share'] ? ' ' . $r['share'] . '%' : '' );
		}, (array) $rows ) );
	}

	/** A field or role the way the work's screen names it. */
	public static function label( $k ) {
		$l = array(
			'musical_key'    => __( 'Key', 'songpress' ),
			'tempo'          => __( 'Tempo', 'songpress' ),
			'time_signature' => __( 'Time signature', 'songpress' ),
			'lyrics'         => __( 'Lyrics', 'songpress' ),
			'chords_lyrics'  => __( 'Chords and lyrics', 'songpress' ),
			'chordpro'       => __( 'ChordPro chart', 'songpress' ),
			'writer'         => __( 'Writers', 'songpress' ),
			'publisher'      => __( 'Publishers', 'songpress' ),
			'title'          => __( 'Title', 'songpress' ),
			'alt_titles'     => __( 'Other titles', 'songpress' ),
			'writing_date'   => __( 'Written on', 'songpress' ),
			'copyright_date' => __( 'Copyright date', 'songpress' ),
			'ascap_date'     => __( 'ASCAP date', 'songpress' ),
			'mlc_date'       => __( 'MLC date', 'songpress' ),
			'ccli_date'      => __( 'CCLI date', 'songpress' ),
			'copyright'      => __( 'Copyright number', 'songpress' ),
		);
		return $l[ $k ] ?? ( in_array( $k, Songpress_Songs::CODE_KINDS, true ) ? strtoupper( $k ) : (string) $k );
	}

	/** "Key: E; Lyrics; Writers: Ann 50%, Bo 50%" from the short line's detail. */
	public static function was_line( $was ) {
		$out = array();
		foreach ( (array) $was as $k => $x ) {
			$out[] = self::label( $k ) . ( '' !== (string) $x ? ': ' . $x : '' );
		}
		return implode( '; ', $out );
	}

	/* ---------- what the person sees ---------- */

	/** On the version's own screen: everything it held before, whole. */
	public static function box( $song_id ) {
		$h = self::held( $song_id );
		$data = $h ? array_diff_key( $h['data'], Songpress_PutBack::fields( $song_id ) ) : array(); // what went back on it is its own again
		if ( ! $data ) {
			return '';
		}
		$o = '<details class="spe-histbox" id="unique-before"><summary>' . esc_html__( 'What this version held before Unique was turned off', 'songpress' ) . '</summary>';
		foreach ( $data as $k => $x ) {
			if ( 'people' !== $k ) {
				$o .= '<h4>' . esc_html( self::label( $k ) ) . '</h4>' . ( in_array( $k, Songpress_History::LONG_FIELDS, true ) ? '<pre class="spu-text">' . esc_html( $x ) . '</pre>' : '<p>' . esc_html( $x ) . '</p>' );
				continue;
			}
			foreach ( $x as $role => $rows ) {
				$o .= '<h4>' . esc_html( self::label( $role ) ) . '</h4><ul class="spa-list">';
				foreach ( $rows as $r ) {
					$o .= '<li>' . esc_html( $r['name'] . ( '' !== (string) $r['share'] ? ' ' . $r['share'] . '%' : '' ) . ( '' !== (string) $r['ipi'] ? ' · IPI ' . $r['ipi'] : '' ) ) . '</li>';
				}
				$o .= '</ul>';
			}
		}
		return $o . '</details>';
	}

	/** On Health: whether it is finished, the backup it took, and every version that changed. */
	public static function report_html() {
		global $wpdb;
		$st = self::state();
		if ( empty( $st['backup'] ) ) {
			return empty( $st['no_backup'] ) || ! empty( $st['done'] ) ? '' : '<div id="unique-off"><h3>' . esc_html__( 'Unique turned off', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Not done yet: a backup has to come first, and it could not be made. SongPress tries again every hour.', 'songpress' ) . '</p></div>';
		}
		$h    = Songpress_Install::table( 'history' );
		$t    = Songpress_Install::table( 'songs' );
		$rows = (array) $wpdb->get_results( "SELECT s.id, s.serial, s.title, h.detail FROM {$h} h JOIN {$t} s ON s.id = h.song_id WHERE h.action = 'unique_cleared' ORDER BY s.serial" ); // phpcs:ignore WordPress.DB
		$list = '';
		$n    = 0;
		foreach ( $rows as $r ) {
			$d   = json_decode( (string) $r->detail, true );
			$was = array_diff_key( (array) ( $d['was'] ?? array() ), Songpress_PutBack::fields( (int) $r->id ) );
			if ( $was ) {
				++$n;
				$list .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $r->id ) ) . '#unique-before">' . esc_html( $r->serial . ' ' . $r->title ) . '</a><small>' . esc_html( self::was_line( $was ) ) . '</small></li>';
			}
		}
		$o    = '<div id="unique-off"><h3>' . esc_html__( 'Unique turned off', 'songpress' ) . '</h3><p class="spe-help">'
			. esc_html( empty( $st['done'] ) ? __( 'Still working through Works.', 'songpress' ) . ' ' : '' )
			. esc_html( sprintf( /* translators: 1: versions, 2: versions, 3: file name */ __( 'Versions that were marked Unique and no longer are: %1$d. Versions that held something other than their original work and now follow it: %2$d. Backup taken first: %3$s.', 'songpress' ), (int) $st['off'], $n, (string) $st['backup'] ) ) . '</p>';
		if ( ! empty( $st['left'] ) ) {
			$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: %d: versions */ __( 'Left as they were because they have no original work: %d.', 'songpress' ), (int) $st['left'] ) ) . '</p>';
		}
		if ( ! empty( $st['kept'] ) ) {
			$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: %d: versions */ __( 'Still Unique because what they held could not be saved first: %d.', 'songpress' ), (int) $st['kept'] ) ) . '</p>';
		}
		$o .= Songpress_PutBack::report_line();
		if ( $list ) {
			$o .= '<details><summary>' . esc_html__( 'What each one held before', 'songpress' ) . '</summary><ul class="spa-list">' . $list . '</ul></details>';
		}
		return $o . '</div>';
	}
}
