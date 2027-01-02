<?php
/**
 * Settings > Tools > Merge songs (Adam, 2027-01-01): the same song entered twice, found by its publishing numbers (ISWC, MLC song code, ASCAP
 * work ID, CCLI number), and merged into one. The song that stays keeps its number, its title and its people; the other title goes to its
 * Other titles, and its income, releases, links, notes and sessions move over. Nothing merges by itself, a backup is taken before each
 * press, and every merge can be undone.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Merge {

	const SOURCE = 'merge'; // source_table of the undo records in legacy_rows
	const KINDS  = array( 'iswc' => 'ISWC', 'mlc' => 'MLC', 'ascap' => 'ASCAP', 'ccli' => 'CCLI' );

	/** Filled on the song that stays where it has none. Everything a release holds is its version's, and moves with it. */
	const FILL = array( 'work_type', 'writing_date', 'musical_key', 'tempo', 'time_signature', 'genre', 'copyright_date', 'style', 'themes', 'ai_prompt', 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'notes', 'audio_url', 'audio_id' );

	/** Rows that only name a song: table => column. They point to the song that stays, and back again on undo. */
	const POINT = array( 'statement_lines' => 'song_id', 'stats' => 'song_id', 'journal' => 'song_id', 'sessions' => 'song_id', 'session_tracks' => 'song_id', 'agreements' => 'song_id', 'art' => 'song_id', 'expenses' => 'song_id', 'activity' => 'song_id', 'pitches' => 'song_id', 'usage' => 'song_id', 'lyric_versions' => 'family_id' );

	/** Rows that belong to a song or a family, compared and put back a group at a time: table => what makes a group. */
	const GROUPS = array(
		'credits'         => array( 'song_id', 'role' ),
		'identifiers'     => array( 'song_id', 'kind' ),
		'links'           => array( 'song_id', 'url' ),
		'ratings'         => array( 'song_id', 'voter' ),
		'favorites'       => array( 'song_id', 'user_id' ),
		'playlist_songs'  => array( 'song_id', 'playlist_id' ),
		'pitch_kits'      => array( 'song_id' ),
		'registrations'   => array( 'family_id', 'society' ),
		'earnings'        => array( 'quarter', 'src' ), // both songs in one group, so a quarter is never counted on both
		'person_earnings' => array( 'quarter', 'src' ),
	);

	public static function init() {
		add_action( 'admin_post_songpress_merge_songs', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_songpress_merge_undo', array( __CLASS__, 'handle_undo' ) );
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	/* ---------- publishing numbers ---------- */

	/** A number as it is compared: letters and digits only, so T-123.456.789-0 and T1234567890 are one. */
	public static function norm( $value ) {
		return strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ) );
	}

	/**
	 * Pure: numbers by kind, as they are compared => as they are written. An ASCAP work ID is digits only, so a number with letters in
	 * that field, or the same one the MLC field has, is an MLC song code in the wrong place: it counts as MLC and never as ASCAP.
	 */
	public static function sorted_codes( array $raw ) {
		$out = array();
		foreach ( array_keys( self::KINDS ) as $k ) {
			foreach ( (array) ( $raw[ $k ] ?? array() ) as $v ) {
				$n = self::norm( $v );
				if ( '' === $n ) {
					continue;
				}
				$kind = 'ascap' === $k && ( ! ctype_digit( $n ) || isset( $out['mlc'][ $n ] ) ) ? 'mlc' : $k;
				$out[ $kind ][ $n ] = $out[ $kind ][ $n ] ?? trim( (string) $v );
			}
		}
		return $out;
	}

	/** The numbers on works: song id => sorted_codes(). $ids empty: every original. */
	private static function all_codes( array $ids = array() ) {
		global $wpdb;
		$where = $ids ? 's.id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' : 's.version_no = 0';
		$raw   = array();
		foreach ( (array) $wpdb->get_results( 'SELECT i.song_id, i.kind, i.value FROM ' . self::t( 'identifiers' ) . ' i JOIN ' . self::t( 'songs' ) . " s ON s.id = i.song_id WHERE {$where} AND i.kind IN ('iswc','mlc','ascap','ccli') AND TRIM(i.value) <> '' ORDER BY i.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$raw[ (int) $r->song_id ][ $r->kind ][] = (string) $r->value;
		}
		return array_map( array( __CLASS__, 'sorted_codes' ), $raw );
	}

	/* ---------- titles ---------- */

	/** Pure: how far two titles are apart as letters and digits. 0 the same, 1 one begins with the other or a letter or two differ, 9 not alike. */
	public static function title_gap( $a, $b ) {
		return self::norm_gap( Songpress_Money::norm_title( $a ), Songpress_Money::norm_title( $b ) );
	}

	/** The same for titles that are letters and digits already. */
	private static function norm_gap( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return 9;
		}
		if ( $a === $b ) {
			return 0;
		}
		$short = min( strlen( $a ), strlen( $b ) );
		if ( $short >= 8 && ( 0 === strpos( $a, $b ) || 0 === strpos( $b, $a ) ) ) {
			return 1;
		}
		return $short >= 5 && abs( strlen( $a ) - strlen( $b ) ) <= 3 && strlen( $a ) < 200 && strlen( $b ) < 200 && levenshtein( $a, $b ) <= max( 1, intdiv( $short, 6 ) ) ? 1 : 9;
	}

	/** Pure: a work's title and its Other titles. */
	private static function titles( $song ) {
		return array_values( array_filter( array_map( 'trim', array_merge( array( (string) $song->title ), preg_split( '/[\r\n;|]+/', (string) $song->alt_titles ) ) ), 'strlen' ) );
	}

	private static function gap( $a, $b ) {
		$best = 9;
		foreach ( self::titles( $a ) as $x ) {
			foreach ( self::titles( $b ) as $y ) {
				$best = min( $best, self::title_gap( $x, $y ) );
			}
		}
		return $best;
	}

	/* ---------- the closest existing song, for Corrections ---------- */

	/**
	 * Finds the work a song from a statement or works list most likely is: by its publishing numbers first, then by its title.
	 * Returns a function ( title, codes by kind ) => null or array( id, serial, title, by: the kind or 'title' ).
	 */
	public static function finder() {
		global $wpdb;
		$songs = array();
		$names = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title, alt_titles FROM ' . self::t( 'songs' ) . ' WHERE version_no = 0 ORDER BY id' ) as $s ) { // phpcs:ignore WordPress.DB
			$songs[ (int) $s->id ] = $s;
			$names[ (int) $s->id ] = array_map( array( 'Songpress_Money', 'norm_title' ), self::titles( $s ) ); // once, not for every title asked about
		}
		$own = array();
		foreach ( self::all_codes() as $id => $kinds ) {
			foreach ( $kinds as $k => $vals ) {
				foreach ( array_keys( $vals ) as $v ) {
					$own[ $k ][ $v ] = $own[ $k ][ $v ] ?? $id; // the song that had it first
				}
			}
		}
		return function ( $title, array $codes ) use ( $songs, $names, $own ) {
			$hit = function ( $id, $by ) use ( $songs ) {
				return array( 'id' => (int) $id, 'serial' => (string) $songs[ $id ]->serial, 'title' => (string) $songs[ $id ]->title, 'by' => $by );
			};
			foreach ( self::sorted_codes( $codes ) as $k => $vals ) {
				foreach ( array_keys( $vals ) as $v ) {
					if ( isset( $own[ $k ][ $v ], $songs[ $own[ $k ][ $v ] ] ) ) {
						return $hit( $own[ $k ][ $v ], $k );
					}
				}
			}
			$t    = Songpress_Money::norm_title( $title );
			$best = 9;
			$who  = 0;
			foreach ( $names as $id => $list ) {
				foreach ( $list as $n ) {
					$g = self::norm_gap( $t, $n );
					if ( $g < $best ) {
						$best = $g;
						$who  = $id;
					}
				}
				if ( 0 === $best ) {
					break;
				}
			}
			return $who ? $hit( $who, 'title' ) : null;
		};
	}

	/* ---------- which songs look like one ---------- */

	/** What the screen shows and the rules ask about these originals: id => object. */
	private static function facts( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in    = implode( ',', $ids );
		$t     = self::t( 'songs' );
		$out   = array();
		$codes = self::all_codes( $ids );
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$t} WHERE version_no = 0 AND id IN ({$in})" ) as $s ) { // phpcs:ignore WordPress.DB
			$s->codes    = $codes[ (int) $s->id ] ?? array();
			$s->writers  = array();
			$s->versions = array();
			$s->income   = 0.0;
			$s->holds    = false; // release numbers on the original itself
			$out[ (int) $s->id ] = $s;
		}
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, name FROM ' . self::t( 'credits' ) . " WHERE role = 'writer' AND song_id IN ({$in}) ORDER BY position, id" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ (int) $r->song_id ]->writers[] = (string) $r->name;
		}
		foreach ( (array) $wpdb->get_results( "SELECT r.id AS root, v.id, v.serial, v.version_no, (SELECT GROUP_CONCAT(i.value) FROM " . self::t( 'identifiers' ) . " i WHERE i.song_id = v.id AND i.kind = 'isrc' AND TRIM(i.value) <> '') AS isrc, (SELECT COUNT(*) FROM " . self::t( 'identifiers' ) . " i WHERE i.song_id = v.id AND i.kind IN ('isrc','upc','distrokid') AND TRIM(i.value) <> '') AS rel, (SELECT SUM(e.amount) FROM " . self::t( 'earnings' ) . " e WHERE e.song_id = v.id) AS amt FROM {$t} r JOIN {$t} v ON v.family_id = r.family_id WHERE r.version_no = 0 AND r.id IN ({$in}) ORDER BY v.version_no" ) as $r ) { // phpcs:ignore WordPress.DB
			$s          = $out[ (int) $r->root ];
			$s->income += (float) $r->amt;
			if ( 0 === (int) $r->version_no ) {
				$s->holds = (int) $r->rel > 0;
			} else {
				$s->versions[] = (string) $r->serial . ( '' !== (string) $r->isrc ? ' (ISRC ' . $r->isrc . ')' : '' );
			}
		}
		return $out;
	}

	private static function names( array $list ) {
		$n = array_map( array( 'Songpress_Money', 'person_key' ), $list );
		sort( $n );
		return array_values( array_unique( $n ) );
	}

	/** Pure: why a pair needs a look, in words for the card. Nothing to say means it can go with the others. */
	private static function reasons( $from, $to, array $same, $sharing ) {
		$why = array();
		if ( 9 === self::gap( $from, $to ) ) {
			$why[] = __( 'The titles are quite different.', 'songpress' );
		}
		foreach ( self::KINDS as $k => $label ) {
			$a = $from->codes[ $k ] ?? array();
			$b = $to->codes[ $k ] ?? array();
			if ( $a && $b && ! array_intersect_key( $a, $b ) ) {
				$why[] = sprintf( /* translators: %s: such as MLC */ __( 'The %s numbers are different.', 'songpress' ), $label );
			}
		}
		if ( array( 'mlc' ) === $same ) {
			$why[] = __( 'Only the MLC number is the same.', 'songpress' );
		} elseif ( ! $same ) {
			$why[] = __( 'They share no number.', 'songpress' );
		}
		if ( $sharing > 2 ) {
			$why[] = sprintf( /* translators: %d: songs */ __( '%d songs share this number.', 'songpress' ), $sharing );
		}
		if ( $from->versions ) {
			$why[] = sprintf( /* translators: %s: serial numbers */ __( 'It has versions, which move too: %s.', 'songpress' ), implode( ', ', $from->versions ) );
		}
		if ( $from->writers && self::names( $from->writers ) !== self::names( $to->writers ) ) {
			$why[] = __( 'The writers are not the same.', 'songpress' );
		}
		if ( ! $to->writers ) {
			$why[] = __( 'The song that stays has no writers yet.', 'songpress' );
		}
		foreach ( array( 'lyrics', 'chords_lyrics', 'chordpro' ) as $f ) {
			if ( '' !== trim( (string) $from->$f ) ) {
				$why[] = __( 'It has words or chords of its own.', 'songpress' );
				break;
			}
		}
		if ( (int) $from->audio_id || '' !== trim( (string) $from->audio_url ) ) {
			$why[] = __( 'It has a recording of its own.', 'songpress' );
		}
		return $why;
	}

	/** One pair as the screen shows it. */
	private static function pair( $from, $to, $sharing = 2 ) {
		$same = array();
		foreach ( array_keys( self::KINDS ) as $k ) {
			if ( array_intersect_key( $from->codes[ $k ] ?? array(), $to->codes[ $k ] ?? array() ) ) {
				$same[] = $k;
			}
		}
		return (object) array( 'from' => $from, 'to' => $to, 'same' => $same, 'why' => self::reasons( $from, $to, $same, $sharing ) );
	}

	/** Works that share a publishing number with an older one: array( ready pairs, pairs to look at first ), newest first. */
	public static function pairs() {
		global $wpdb;
		$order = array(); // id => place by serial number, oldest first
		foreach ( (array) $wpdb->get_col( 'SELECT s.id FROM ' . self::t( 'songs' ) . ' s JOIN ' . self::t( 'families' ) . ' f ON f.id = s.family_id WHERE s.version_no = 0 ORDER BY f.family_no' ) as $i => $id ) { // phpcs:ignore WordPress.DB
			$order[ (int) $id ] = $i;
		}
		$held = array();
		$all  = self::all_codes();
		foreach ( $all as $id => $kinds ) {
			foreach ( $kinds as $k => $vals ) {
				foreach ( array_keys( $vals ) as $v ) {
					$held[ $k . '|' . $v ][ $id ] = $order[ $id ] ?? 0;
				}
			}
		}
		$found = array();
		foreach ( $all as $id => $kinds ) {
			$with = array( $id => $order[ $id ] ?? 0 );
			foreach ( $kinds as $k => $vals ) {
				foreach ( array_keys( $vals ) as $v ) {
					$with += $held[ $k . '|' . $v ];
				}
			}
			asort( $with );
			$first = (int) key( $with );
			if ( $first !== (int) $id ) {
				$found[] = array( (int) $id, $first, count( $with ) );
			}
		}
		usort( $found, function ( $a, $b ) use ( $order ) { return ( $order[ $b[0] ] ?? 0 ) <=> ( $order[ $a[0] ] ?? 0 ); } );
		$f   = self::facts( array_merge( array_column( $found, 0 ), array_column( $found, 1 ) ) );
		$out = array( array(), array() );
		foreach ( $found as $x ) {
			if ( isset( $f[ $x[0] ], $f[ $x[1] ] ) ) {
				$p = self::pair( $f[ $x[0] ], $f[ $x[1] ], $x[2] );
				$out[ $p->why ? 1 : 0 ][] = $p;
			}
		}
		return $out;
	}

	/* ---------- merging ---------- */

	/** Everything a merge can change on these two families, to compare before with after. */
	private static function capture( $from_root, $to_root, array $ids, array $fams ) {
		global $wpdb;
		$all   = implode( ',', array_map( 'intval', $ids ) );
		$roots = (int) $from_root . ',' . (int) $to_root;
		$out   = array( 'songs' => array(), 'groups' => array() );
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::t( 'songs' ) . " WHERE id IN ({$all})" ) as $r ) { // phpcs:ignore WordPress.DB
			$out['songs'][ (int) $r->id ] = (array) $r;
		}
		foreach ( self::GROUPS as $table => $by ) {
			$where = 'registrations' === $table ? 'family_id IN (' . implode( ',', array_map( 'intval', $fams ) ) . ')' : 'song_id IN (' . ( in_array( $table, array( 'credits', 'identifiers' ), true ) ? $all : $roots ) . ')';
			foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::t( $table ) . " WHERE {$where}" ) as $r ) { // phpcs:ignore WordPress.DB
				$r   = (array) $r;
				$key = $table;
				foreach ( $by as $c ) {
					$key .= '|' . $r[ $c ];
				}
				$out['groups'][ $key ][] = $r;
			}
		}
		return $out;
	}

	/** Pure: a group's rows as text, whatever their ids and order, so the same content reads the same. */
	private static function sign( array $rows ) {
		$o = array();
		foreach ( $rows as $r ) {
			unset( $r['id'] );
			foreach ( array( 'amount', 'share' ) as $f ) {
				if ( isset( $r[ $f ] ) ) {
					$r[ $f ] = number_format( (float) $r[ $f ], 4, '.', '' );
				}
			}
			$o[] = wp_json_encode( array_map( function ( $v ) { return null === $v ? '' : (string) $v; }, $r ) );
		}
		sort( $o );
		return implode( "\n", $o );
	}

	private static function bad( $text ) {
		return new WP_Error( 'songpress_merge', $text );
	}

	/**
	 * Merge the work $from into the work $to, both given as their originals. $to keeps its number, title, writers, publishers and everyone's
	 * shares. Returns array( to, record: the undo record's key ), or a WP_Error when nothing was changed.
	 */
	public static function merge( $from, $to ) {
		global $wpdb;
		$f = self::facts( array( $from, $to ) );
		$a = $f[ (int) $from ] ?? null;
		$b = $f[ (int) $to ] ?? null;
		if ( ! $a || ! $b || $a === $b ) {
			return self::bad( __( 'Pick two different songs. One of these is not in SongPress any more.', 'songpress' ) );
		}
		if ( $a->holds ) {
			return self::bad( sprintf( /* translators: %s: serial and title */ __( '%s has a release number on the original work itself. Move that release to a version first (Settings > Health), then merge.', 'songpress' ), $a->serial . ' ' . $a->title ) );
		}
		$auto = Songpress_Songs::$auto_users;
		Songpress_Songs::$auto_users = false; // no new logins, and no shares worked out again on the way
		$wpdb->query( 'BEGIN' );
		try {
			$key = self::do_merge( $a, $b );
			$wpdb->query( 'COMMIT' );
			$rec = self::records()[ $key ];
			self::money_again( $rec, array( (int) $b->id ) );
			return array( 'to' => (int) $b->id, 'record' => $key );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return self::bad( sprintf( /* translators: 1: serial, 2: reason */ __( '%1$s was not merged, and nothing was changed: %2$s', 'songpress' ), $a->serial, $e->getMessage() ) );
		} finally {
			Songpress_Songs::$auto_users = $auto;
			Songpress_Songs::reset_lists();
			Songpress_Songs::forget_credits();
		}
	}

	/** Versions that joined another song, or went back, have that song's writers now: work their songwriter money out again, and look at the statement lines of these works. */
	private static function money_again( array $rec, array $works ) {
		Songpress_Songs::forget_credits();
		foreach ( array_keys( (array) ( $rec['versions'] ?? array() ) ) as $v ) {
			if ( isset( $rec['groups'][ 'credits|' . $v . '|writer' ] ) ) {
				Songpress_Uploads::rebuild_song_people( (int) $v, false, Songpress_MoneyFollows::SRCS );
			}
		}
		Songpress_MoneyFollows::added( $works );
	}

	private static function do_merge( $a, $b ) {
		global $wpdb;
		$st    = self::t( 'songs' );
		$from  = (int) $a->id;
		$to    = (int) $b->id;
		$ffam  = (int) $a->family_id;
		$tfam  = (int) $b->family_id;
		$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$st} WHERE family_id IN ({$ffam},{$tfam})" ) ); // phpcs:ignore WordPress.DB
		$was   = self::capture( $from, $to, $ids, array( $ffam, $tfam ) );
		$hist  = array_map( function ( $r ) { return (array) $r; }, (array) $wpdb->get_results( 'SELECT * FROM ' . self::t( 'history' ) . " WHERE song_id = {$from} ORDER BY id" ) ); // phpcs:ignore WordPress.DB
		$moved = array();
		$note  = array( 'from' => $a->serial, 'title' => $a->title );

		// The title goes to Other titles; the song that stays keeps its own.
		foreach ( self::titles( $a ) as $t ) {
			Songpress_Corrections::add_title( $to, $t );
		}

		// Publishing numbers it lacks. A work has one ISWC, so a second one is only noted.
		$set = array();
		foreach ( $a->codes as $k => $vals ) {
			$mine = $b->codes[ $k ] ?? array();
			$more = array_diff_key( $vals, $mine );
			if ( $more && ( ! $mine || 'iswc' !== $k ) ) {
				$set[ $k ] = array_values( $mine + $more );
			} elseif ( $more ) {
				$note['iswc'] = implode( ', ', $more );
			}
		}
		if ( $set ) {
			Songpress_Songs::set_work_codes( $to, $set );
			Songpress_Songs::sync_shared( $to );
		}

		// What the song that stays has none of. Words it has stay, and the other words go to its lyric history.
		$fill = array();
		$keep = array();
		foreach ( self::FILL as $c ) {
			$mine = trim( (string) $b->$c );
			$its  = trim( (string) $a->$c );
			if ( '' === $its || '0' === $its || $mine === $its ) {
				continue;
			}
			if ( '' === $mine || '0' === $mine ) {
				$fill[ $c ] = $a->$c;
			} elseif ( in_array( $c, array( 'story', 'notes' ), true ) ) {
				$fill[ $c ] = rtrim( (string) $b->$c ) . "\n\n" . $a->serial . ' ' . $a->title . ":\n" . $its;
			} else {
				$keep[] = $c;
			}
		}
		if ( $keep && class_exists( 'Songpress_LyricVersions' ) ) {
			$words            = clone $a;
			$words->family_id = $tfam;
			Songpress_LyricVersions::keep( $words, $keep );
		}
		if ( $fill ) {
			Songpress_Songs::update( $to, $fill );
			Songpress_Songs::sync_shared( $to );
		}
		foreach ( array( 'writer', 'publisher' ) as $role ) { // the people on the song that stays are not changed; only a role nobody has is filled
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'credits' ) . ' WHERE song_id = %d AND role = %s', $to, $role ) ); // phpcs:ignore WordPress.DB
			if ( ! $n ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'credits' ) . ' SET song_id = %d WHERE song_id = %d AND role = %s', $to, $from, $role ) ); // phpcs:ignore WordPress.DB
			}
		}
		Songpress_Songs::forget_credits();

		// Income, then everything that names the song.
		$paid = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT quarter, src FROM ' . self::t( 'earnings' ) . " WHERE song_id = %d AND src IN ('mlc','ascap','ccli')", $from ) ); // phpcs:ignore WordPress.DB
		foreach ( self::POINT as $table => $col ) {
			$old = 'family_id' === $col ? $ffam : $from;
			$got = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . self::t( $table ) . " WHERE {$col} = {$old}" ) ); // phpcs:ignore WordPress.DB
			if ( $got ) {
				$moved[ $table ] = $got;
				$wpdb->update( self::t( $table ), array( $col => 'family_id' === $col ? $tfam : $to ), array( $col => $old ) );
			}
		}
		Songpress_Songs::move_money( $from, $to, true );
		Songpress_Songs::move_money( $from, $to, false );
		$pt = self::t( 'person_earnings' );
		foreach ( $paid as $q ) { // only the quarters that moved, for the writers of the song that stays; performers' money is left alone
			$amt  = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT amount FROM ' . self::t( 'earnings' ) . ' WHERE song_id = %d AND quarter = %s AND src = %s', $to, $q->quarter, $q->src ) ); // phpcs:ignore WordPress.DB
			$rows = Songpress_Uploads::people_rows( $to, $q->quarter, $q->src, $amt );
			if ( $rows ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$pt} WHERE song_id = %d AND quarter = %s AND src = %s", $to, $q->quarter, $q->src ) ); // phpcs:ignore WordPress.DB
				Songpress_Money::batch( $pt, array( 'person', 'person_key', 'work_title', 'song_id', 'quarter', 'src', 'amount' ), $rows, 'INSERT' );
			}
		}
		foreach ( array( 'links' => 'url', 'ratings' => 'voter', 'favorites' => 'user_id', 'playlist_songs' => 'playlist_id' ) as $table => $by ) {
			$t    = self::t( $table );
			$have = array_map( 'strval', (array) $wpdb->get_col( "SELECT {$by} FROM {$t} WHERE song_id = {$to}" ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_results( "SELECT id, {$by} AS k FROM {$t} WHERE song_id = {$from}" ) as $r ) { // phpcs:ignore WordPress.DB
				if ( ! in_array( (string) $r->k, $have, true ) ) {
					$wpdb->update( $t, array( 'song_id' => $to ), array( 'id' => (int) $r->id ) );
				}
			}
		}
		if ( ! $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'pitch_kits' ) . " WHERE song_id = {$to}" ) ) { // phpcs:ignore WordPress.DB
			$wpdb->update( self::t( 'pitch_kits' ), array( 'song_id' => $to ), array( 'song_id' => $from ) );
		}
		$rt   = self::t( 'registrations' );
		$have = (array) $wpdb->get_col( "SELECT society FROM {$rt} WHERE family_id = {$tfam}" ); // phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( "SELECT id, society FROM {$rt} WHERE family_id = {$ffam}" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( ! in_array( $r->society, $have, true ) ) {
				$wpdb->update( $rt, array( 'family_id' => $tfam ), array( 'id' => (int) $r->id ) );
			}
		}

		// Its versions: the same works under the next free numbers, so their ISRC, links, income and store figures stay on them.
		$vers = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, serial, version_no FROM {$st} WHERE family_id = {$ffam} AND version_no > 0 ORDER BY version_no" ) as $v ) { // phpcs:ignore WordPress.DB
			foreach ( (array) $wpdb->get_results( 'SELECT id, value FROM ' . self::t( 'identifiers' ) . " WHERE kind = 'ascap' AND song_id = " . (int) $v->id ) as $c ) { // phpcs:ignore WordPress.DB
				if ( ! ctype_digit( self::norm( $c->value ) ) || isset( $a->codes['mlc'][ self::norm( $c->value ) ] ) ) {
					$wpdb->delete( self::t( 'identifiers' ), array( 'id' => (int) $c->id ) );
				}
			}
			$new = Songpress_Serial::allocate( false, $tfam, function ( $fam, $no, $ver, $serial ) use ( $wpdb, $st, $v ) {
				return false === $wpdb->update( $st, array( 'family_id' => $fam, 'version_no' => $ver, 'serial' => $serial ), array( 'id' => (int) $v->id ) ) ? '' : $serial;
			} );
			if ( is_wp_error( $new ) || '' === $new ) {
				throw new \RuntimeException( is_wp_error( $new ) ? $new->get_error_message() : __( 'a version could not be moved.', 'songpress' ) );
			}
			Songpress_History::log( (int) $v->id, 'serial_changed', array( 'from' => $v->serial, 'serial' => $new ) );
			Songpress_Songs::join_family( (int) $v->id );
			$vers[ (int) $v->id ] = array( $v->serial, $new );
		}
		if ( $vers ) {
			$note['versions'] = implode( ', ', array_map( function ( $x ) { return $x[0] . ' → ' . $x[1]; }, $vers ) );
		}
		Songpress_History::log( $to, 'song_merged', $note );
		if ( ! Songpress_Songs::delete( $from ) ) {
			throw new \RuntimeException( __( 'the second entry could not be taken out.', 'songpress' ) );
		}

		// What changed, for Undo.
		$now = self::capture( $from, $to, $ids, array( $ffam, $tfam ) );
		$rec = array(
			'from' => array( 'id' => $from, 'family' => $ffam, 'serial' => $a->serial, 'title' => $a->title ),
			'to'   => array( 'id' => $to, 'family' => $tfam, 'serial' => $b->serial, 'title' => $b->title ),
			'at'   => time(), 'by' => get_current_user_id(), 'row' => $was['songs'][ $from ], 'history' => $hist, 'versions' => $vers, 'moved' => $moved, 'fields' => array(), 'groups' => array(),
		);
		foreach ( $was['songs'] as $id => $row ) {
			foreach ( $id === $from ? array() : $row as $c => $v ) {
				if ( ! in_array( $c, array( 'revision', 'updated_at' ), true ) && (string) $v !== (string) ( $now['songs'][ $id ][ $c ] ?? '' ) ) {
					$rec['fields'][ $id ][ $c ] = array( $v, $now['songs'][ $id ][ $c ] ?? null );
				}
			}
		}
		foreach ( array_keys( $was['groups'] + $now['groups'] ) as $k ) {
			$x = $was['groups'][ $k ] ?? array();
			$y = $now['groups'][ $k ] ?? array();
			if ( self::sign( $x ) !== self::sign( $y ) ) {
				$rec['groups'][ $k ] = array( $x, self::sign( $y ) );
			}
		}
		$key = md5( uniqid( 'merge' . $from, true ) );
		$json = (string) wp_json_encode( $rec );
		if ( '' === $json || false === $wpdb->insert( self::t( 'legacy_rows' ), array( 'source_table' => self::SOURCE, 'row_key' => $key, 'row_data' => $json, 'imported_at' => current_time( 'mysql', true ) ) ) ) {
			throw new \RuntimeException( __( 'the record for Undo could not be saved.', 'songpress' ) );
		}
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Merged two songs', $a->serial . ' ' . $a->title, array( 'into' => $b->serial . ' ' . $b->title ) );
		}
		return $key;
	}

	/* ---------- undo ---------- */

	/** The merges done, newest first: key => record, each with its row id as 'n'. */
	public static function records() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, row_key, row_data FROM ' . self::t( 'legacy_rows' ) . ' WHERE source_table = %s ORDER BY id DESC', self::SOURCE ) ) as $r ) { // phpcs:ignore WordPress.DB
			$d = json_decode( (string) $r->row_data, true );
			if ( is_array( $d ) && isset( $d['from'], $d['to'] ) ) {
				$out[ $r->row_key ] = array( 'n' => (int) $r->id ) + $d;
			}
		}
		return $out;
	}

	/**
	 * Take a merge apart again: the second entry comes back under its number with what it had, and the song that stayed goes back to what it
	 * was. What someone changed since is never overwritten; it is left and named. Returns array( left: list of words ) or a WP_Error.
	 */
	public static function undo( $key ) {
		global $wpdb;
		$all = self::records();
		$r   = $all[ $key ] ?? null;
		if ( ! $r || ! empty( $r['undone'] ) ) {
			return self::bad( __( 'That merge was undone already.', 'songpress' ) );
		}
		foreach ( array_reverse( $all ) as $x ) { // later merges that touched the same song come off first
			if ( $x['n'] > $r['n'] && empty( $x['undone'] ) && ( (int) $x['to']['id'] === (int) $r['to']['id'] || (int) $x['from']['id'] === (int) $r['to']['id'] ) ) {
				$next = $x;
			}
		}
		if ( isset( $next ) ) {
			return self::bad( sprintf( /* translators: 1: serial, 2: serial */ __( 'Undo the later merge of %1$s into %2$s first.', 'songpress' ), $next['from']['serial'], $next['to']['serial'] ) );
		}
		$to = Songpress_Songs::get( (int) $r['to']['id'] );
		if ( ! $to || 0 !== (int) $to->version_no || (int) $to->family_id !== (int) $r['to']['family'] ) {
			return self::bad( sprintf( /* translators: %s: serial */ __( '%s is not in SongPress any more, so this merge cannot be undone. The backup taken before it still has both songs.', 'songpress' ), $r['to']['serial'] ) );
		}
		if ( Songpress_Songs::get( (int) $r['from']['id'] ) || (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'songs' ) . ' WHERE serial = %s OR family_id = %d', $r['from']['serial'], (int) $r['from']['family'] ) ) ) { // phpcs:ignore WordPress.DB
			return self::bad( sprintf( /* translators: %s: serial */ __( 'The number %s is in use again, so this merge cannot be undone.', 'songpress' ), $r['from']['serial'] ) );
		}
		$auto = Songpress_Songs::$auto_users;
		Songpress_Songs::$auto_users = false;
		$wpdb->query( 'BEGIN' );
		try {
			$left = self::do_undo( $r );
			$r['undone'] = time();
			unset( $r['n'] );
			$wpdb->update( self::t( 'legacy_rows' ), array( 'row_data' => wp_json_encode( $r ) ), array( 'source_table' => self::SOURCE, 'row_key' => $key ) );
			$wpdb->query( 'COMMIT' );
			self::money_again( $r, array( (int) $r['to']['id'], (int) $r['from']['id'] ) );
			return array( 'left' => $left );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return self::bad( __( 'The merge was not undone, and nothing was changed:', 'songpress' ) . ' ' . $e->getMessage() );
		} finally {
			Songpress_Songs::$auto_users = $auto;
			Songpress_Songs::reset_lists();
			Songpress_Songs::forget_credits();
		}
	}

	private static function do_undo( array $r ) {
		global $wpdb;
		$st   = self::t( 'songs' );
		$from = (int) $r['from']['id'];
		$to   = (int) $r['to']['id'];
		$left = array();
		if ( false === $wpdb->insert( $st, $r['row'] ) || ! Songpress_Songs::get( $from ) ) {
			throw new \RuntimeException( __( 'the second entry could not be put back.', 'songpress' ) );
		}
		foreach ( $r['fields'] as $id => $cols ) {
			$cur = Songpress_Songs::get( (int) $id );
			if ( ! $cur ) {
				continue; // deleted since
			}
			$set = array();
			if ( isset( $cols['family_id'] ) && (int) $cur->family_id !== (int) $r['to']['family'] ) {
				$left[] = $cur->serial; // moved to another song since
				continue;
			}
			foreach ( $cols as $c => $v ) {
				if ( in_array( $c, array( 'family_id', 'version_no', 'serial' ), true ) || (string) $cur->$c === (string) $v[1] ) {
					$set[ $c ] = $v[0];
				} elseif ( 'alt_titles' === $c ) { // others were added since: only the merge's own lines go
					$gone      = array_diff( array_map( 'trim', explode( "\n", (string) $v[1] ) ), array_map( 'trim', explode( "\n", (string) $v[0] ) ) );
					$set[ $c ] = implode( "\n", array_diff( array_map( 'trim', explode( "\n", (string) $cur->$c ) ), $gone ) );
				} else {
					$left[] = $cur->serial . ' ' . str_replace( '_', ' ', $c );
				}
			}
			if ( false === $wpdb->update( $st, $set + array( 'revision' => 1 + (int) $cur->revision, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) ) ) {
				throw new \RuntimeException( (string) $cur->serial );
			}
		}
		$ids = array_map( 'intval', array_merge( array( $from, $to ), array_keys( $r['versions'] ), (array) $wpdb->get_col( 'SELECT id FROM ' . $st . ' WHERE family_id = ' . (int) $r['to']['family'] ) ) ); // phpcs:ignore WordPress.DB
		$now = self::capture( $from, $to, array_unique( $ids ), array( (int) $r['from']['family'], (int) $r['to']['family'] ) );
		foreach ( $r['groups'] as $k => $g ) {
			$cur   = $now['groups'][ $k ] ?? array();
			$parts = explode( '|', $k );
			$table = $parts[0];
			if ( self::sign( $cur ) !== $g[1] ) {
				$left[] = in_array( $table, array( 'earnings', 'person_earnings' ), true ) ? sprintf( /* translators: 1: quarter, 2: source */ __( 'income of %1$s from %2$s', 'songpress' ), $parts[1], $parts[2] ) : str_replace( '_', ' ', $table );
				continue;
			}
			$by = 'pitch_kits' === $table ? 'song_id' : 'id';
			foreach ( $cur as $row ) {
				$wpdb->delete( self::t( $table ), array( $by => (int) $row[ $by ] ) );
			}
			foreach ( $g[0] as $row ) {
				unset( $row['id'] );
				$wpdb->insert( self::t( $table ), $row );
			}
		}
		foreach ( $r['moved'] as $table => $list ) {
			$col = self::POINT[ $table ] ?? '';
			if ( '' === $col ) {
				continue;
			}
			list( $old, $new ) = 'family_id' === $col ? array( (int) $r['from']['family'], (int) $r['to']['family'] ) : array( $from, $to );
			foreach ( array_chunk( array_map( 'intval', $list ), 500 ) as $c ) {
				$wpdb->query( 'UPDATE ' . self::t( $table ) . " SET {$col} = {$old} WHERE {$col} = {$new} AND id IN (" . implode( ',', $c ) . ')' ); // phpcs:ignore WordPress.DB
			}
		}
		foreach ( $r['history'] as $row ) {
			unset( $row['id'] );
			$wpdb->insert( self::t( 'history' ), $row );
		}
		Songpress_History::log( $to, 'merge_undone', array( 'serial' => $r['from']['serial'], 'title' => $r['from']['title'] ) );
		Songpress_History::log( $from, 'merge_undone', array( 'serial' => $r['to']['serial'], 'title' => $r['to']['title'] ) );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Undid a merge', $r['from']['serial'] . ' ' . $r['from']['title'], array( 'from' => $r['to']['serial'] . ' ' . $r['to']['title'] ) );
		}
		return array_values( array_unique( $left ) );
	}

	/* ---------- the screen ---------- */

	private static function back( $ok, $err ) {
		$url = add_query_arg( 'sp_page', 'merge-songs', Songpress_Editor::list_url() );
		foreach ( array( 'm_ok' => $ok, 'm_err' => $err ) as $k => $v ) {
			if ( '' !== $v ) {
				$url = add_query_arg( $k, rawurlencode( $v ), $url );
			}
		}
		wp_safe_redirect( $url );
		exit;
	}

	private static function allowed( $action ) {
		check_admin_referer( $action );
		if ( ! Songpress_Caps::can( 'money' ) || ! Songpress_Caps::can( 'delete' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	/** The pairs to merge from what was ticked: array( from => to ). Ticked rows count only while they are still ready; one pair on its own is the person's own call. */
	public static function picked( array $post ) {
		$one = explode( '-', (string) ( $post['one'] ?? '' ) );
		if ( 2 === count( $one ) && (int) $one[0] && (int) $one[1] ) {
			return array( (int) $one[0] => (int) $one[1] );
		}
		$on  = array_flip( array_map( 'strval', (array) ( $post['m'] ?? array() ) ) );
		$out = array();
		foreach ( $on ? self::pairs()[0] : array() as $p ) {
			if ( isset( $on[ $p->from->id . '-' . $p->to->id ] ) ) {
				$out[ (int) $p->from->id ] = (int) $p->to->id;
			}
		}
		return $out;
	}

	public static function handle() {
		self::allowed( 'songpress_merge_songs' );
		$todo = self::picked( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security
		if ( ! $todo ) {
			self::back( '', __( 'Tick the songs to merge.', 'songpress' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		if ( '' === (string) Songpress_Backup::snapshot( 'before songs were merged' ) ) {
			self::back( '', __( 'The backup could not be made, so nothing was merged. Check Settings > Health > Backups.', 'songpress' ) );
		}
		$ok  = array();
		$err = array();
		foreach ( $todo as $from => $to ) {
			$a = Songpress_Songs::get( $from );
			$b = Songpress_Songs::get( $to );
			$r = self::merge( $from, $to );
			if ( is_wp_error( $r ) ) {
				$err[] = $r->get_error_message();
			} else {
				$ok[] = $a->serial . ' → ' . $b->serial;
			}
		}
		self::back( $ok ? sprintf( /* translators: 1: number, 2: list */ _n( 'Merged %1$d song: %2$s. Undo is at the bottom of this page.', 'Merged %1$d songs: %2$s. Undo is at the bottom of this page.', count( $ok ), 'songpress' ), count( $ok ), implode( ', ', $ok ) ) : '', implode( ' ', $err ) );
	}

	public static function handle_undo() {
		self::allowed( 'songpress_merge_undo' );
		$r = self::undo( sanitize_key( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( is_wp_error( $r ) ) {
			self::back( '', $r->get_error_message() );
		}
		self::back( __( 'The merge is undone. Both songs are back.', 'songpress' ) . ( $r['left'] ? ' ' . sprintf( /* translators: %s: list */ __( 'Changed since the merge, so left as it is now: %s.', 'songpress' ), implode( ', ', $r['left'] ) ) : '' ), '' );
	}

	private static function form( $action ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	}

	private static function ask( $text ) {
		return ' onclick="return confirm(' . esc_attr( wp_json_encode( $text ) ) . ')"';
	}

	private static function link( $song ) {
		return '<a href="' . esc_url( Songpress_Editor::edit_url( (int) $song->id ) ) . '">' . esc_html( $song->serial . ' ' . $song->title ) . '</a>';
	}

	private static function codes_text( $song ) {
		$o = array();
		foreach ( $song->codes as $k => $vals ) {
			$o[] = self::KINDS[ $k ] . ' ' . implode( ', ', 'iswc' === $k ? array_map( array( 'Songpress_Reconcile', 'iswc_fmt' ), array_map( 'strval', array_keys( $vals ) ) ) : $vals );
		}
		return implode( ' · ', $o );
	}

	/** One song on a card. */
	private static function side( $song, $head ) {
		$rows = array(
			__( 'Other titles', 'songpress' ) => implode( ', ', array_slice( self::titles( $song ), 1 ) ),
			__( 'Writers', 'songpress' )      => $song->writers ? implode( ', ', $song->writers ) : __( 'none', 'songpress' ),
			__( 'Numbers', 'songpress' )      => '' !== self::codes_text( $song ) ? self::codes_text( $song ) : __( 'none', 'songpress' ),
			__( 'Versions', 'songpress' )     => $song->versions ? implode( ', ', $song->versions ) : __( 'none', 'songpress' ),
			__( 'Income', 'songpress' )       => Songpress_Money::money( $song->income ),
		);
		$o = '<div class="sp-mg-s"><small>' . esc_html( $head ) . '</small><b>' . self::link( $song ) . '</b><dl>';
		foreach ( $rows as $k => $v ) {
			$o .= '' === $v ? '' : '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
		}
		return $o . '</dl></div>';
	}

	private static function card( $p ) {
		$text = sprintf( /* translators: 1: song that goes, 2: song that stays */ __( 'Merge %1$s into %2$s', 'songpress' ), $p->from->serial, $p->to->serial );
		$same = array_map( function ( $k ) { return self::KINDS[ $k ]; }, $p->same );
		return '<div class="sp-mg-c"><p class="sp-mg-w">' . ( $same ? esc_html( sprintf( /* translators: %s: such as ISWC and MLC */ __( 'Same %s.', 'songpress' ), implode( ', ', $same ) ) ) . ' ' : '' ) . '<b>' . esc_html( implode( ' ', $p->why ) ) . '</b></p><div class="sp-mg-2">' . self::side( $p->from, __( 'Goes away', 'songpress' ) ) . self::side( $p->to, __( 'Stays', 'songpress' ) ) . '</div>'
			. '<button class="spe-btn" type="submit" name="one" value="' . (int) $p->from->id . '-' . (int) $p->to->id . '"' . self::ask( $text . '? ' . __( 'A backup is taken first, and you can undo it.', 'songpress' ) ) . '>' . esc_html( $text ) . '</button></div>';
	}

	/** Two songs named by their numbers, as a card. */
	private static function by_number( $a, $b ) {
		$ids = array();
		foreach ( array( $a, $b ) as $n ) {
			$s = Songpress_Serial::parse( $n );
			$w = $s ? $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . self::t( 'songs' ) . ' WHERE serial = %s', Songpress_Serial::format( $s['family'], 0 ) ) ) : 0; // phpcs:ignore WordPress.DB
			if ( ! $w ) {
				return '<div class="notice notice-error"><p>' . esc_html( sprintf( /* translators: %s: number */ __( 'There is no song %s.', 'songpress' ), $n ) ) . '</p></div>';
			}
			$ids[] = (int) $w;
		}
		$f = self::facts( $ids );
		return 2 === count( $f ) ? self::form( 'songpress_merge_songs' ) . self::card( self::pair( $f[ $ids[0] ], $f[ $ids[1] ] ) ) . '</form>' : '<div class="notice notice-error"><p>' . esc_html__( 'Those are the same song.', 'songpress' ) . '</p></div>';
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) || ! Songpress_Caps::can( 'delete' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$get = function ( $k ) {
			return sanitize_text_field( wp_unslash( $_GET[ $k ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		};
		$o = '<div class="songpress sp-app sp-editor sp-money spu sp-mg"><div class="spe-top"><h2>' . esc_html__( 'Merge songs', 'songpress' ) . '</h2></div>';
		foreach ( array( 'm_ok' => 'notice-success', 'm_err' => 'notice-error' ) as $k => $cls ) {
			$o .= '' !== $get( $k ) ? '<div class="notice ' . $cls . '"><p>' . esc_html( $get( $k ) ) . '</p></div>' : '';
		}
		list( $ready, $look ) = self::pairs();
		$o .= '<p class="spe-help">' . esc_html__( 'Songs that share a publishing number with an older song. The older song stays, with its number, title, writers and shares. A title spelled another way goes to its Other titles, and income, versions, links and notes move over. A backup is taken first, and every merge can be undone below.', 'songpress' ) . '</p>';

		$o .= '<h3>' . esc_html( sprintf( /* translators: %d: pairs */ __( 'Ready to merge (%d)', 'songpress' ), count( $ready ) ) ) . '</h3>';
		if ( $ready ) {
			$o .= self::form( 'songpress_merge_songs' ) . '<table class="spe-moneyt sp-cx-t"><thead><tr><th><input type="checkbox" title="' . esc_attr__( 'Tick all', 'songpress' ) . '" onclick="document.querySelectorAll(\'.sp-mg-t\').forEach(function(x){x.checked=this.checked}.bind(this))"></th><th>' . esc_html__( 'Goes away', 'songpress' ) . '</th><th>' . esc_html__( 'Merges into', 'songpress' ) . '</th><th>' . esc_html__( 'Same numbers', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Income that moves', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $ready as $p ) {
				$same = array();
				foreach ( $p->same as $k ) {
					$v      = (string) key( array_intersect_key( $p->to->codes[ $k ], $p->from->codes[ $k ] ) );
					$same[] = self::KINDS[ $k ] . ' ' . ( 'iswc' === $k ? Songpress_Reconcile::iswc_fmt( $v ) : $v );
				}
				$o .= '<tr><td><input type="checkbox" class="sp-mg-t" name="m[]" value="' . (int) $p->from->id . '-' . (int) $p->to->id . '"></td><td>' . self::link( $p->from ) . '</td><td>' . self::link( $p->to ) . '</td><td>' . esc_html( implode( ' · ', $same ) ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $p->from->income ) ) . '</td></tr>';
			}
			$o .= '</tbody></table><p><button class="spe-save" type="submit"' . self::ask( __( 'Merge the ticked songs? A backup is taken first, and each merge can be undone.', 'songpress' ) ) . '>' . esc_html__( 'Merge the ticked songs', 'songpress' ) . '</button></p></form>';
		} else {
			$o .= '<p class="spe-help">' . esc_html__( 'None.', 'songpress' ) . '</p>';
		}

		$o .= '<h3>' . esc_html( sprintf( /* translators: %d: pairs */ __( 'Look at these first (%d)', 'songpress' ), count( $look ) ) ) . '</h3><p class="spe-help">' . esc_html__( 'These share a number, but something does not fit, so they are never merged together with others. Open both songs, and merge a pair only if it is one song.', 'songpress' ) . '</p>';
		if ( $look ) {
			$o .= self::form( 'songpress_merge_songs' ) . implode( '', array_map( array( __CLASS__, 'card' ), $look ) ) . '</form>';
		}

		$o .= '<h3>' . esc_html__( 'Merge two songs by number', 'songpress' ) . '</h3><form method="get" action="' . esc_url( Songpress_Editor::list_url() ) . '"><input type="hidden" name="sp_page" value="merge-songs"><p class="sp-mg-n"><label>' . esc_html__( 'Goes away', 'songpress' ) . ' <input type="text" name="mg_from" size="8" value="' . esc_attr( $get( 'mg_from' ) ) . '"></label> <label>' . esc_html__( 'Stays', 'songpress' ) . ' <input type="text" name="mg_to" size="8" value="' . esc_attr( $get( 'mg_to' ) ) . '"></label> <button class="spe-btn" type="submit">' . esc_html__( 'Show both', 'songpress' ) . '</button></p></form>';
		if ( '' !== $get( 'mg_from' ) && '' !== $get( 'mg_to' ) ) {
			$o .= self::by_number( $get( 'mg_from' ), $get( 'mg_to' ) );
		}

		$done = self::records();
		if ( $done ) {
			$o .= '<h3>' . esc_html__( 'Merged', 'songpress' ) . '</h3><table class="spe-moneyt"><tbody>';
			foreach ( $done as $key => $r ) {
				$o .= '<tr><td>' . esc_html( $r['from']['serial'] . ' ' . $r['from']['title'] . ' → ' . $r['to']['serial'] . ' ' . $r['to']['title'] ) . '</td><td>' . esc_html( date_i18n( 'M j, Y', (int) $r['at'] ) ) . '</td><td class="r">' . ( empty( $r['undone'] ) ? self::form( 'songpress_merge_undo' ) . '<input type="hidden" name="key" value="' . esc_attr( $key ) . '"><button class="spe-btn" type="submit"' . self::ask( sprintf( /* translators: 1: serial, 2: serial */ __( 'Undo this merge? %1$s comes back, and %2$s goes back to how it was.', 'songpress' ), $r['from']['serial'], $r['to']['serial'] ) ) . '>' . esc_html__( 'Undo', 'songpress' ) . '</button></form>' : esc_html__( 'Undone', 'songpress' ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		return $o . '</div>';
	}
}
