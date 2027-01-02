<?php
defined( 'ABSPATH' ) || exit;

/** Reads and writes songs. Every read takes a user so a writer can never list someone else's work. */
class Songpress_Songs {

	const STATUSES = array(
		'idea'     => 'Idea',
		'writing'  => 'Writing',
		'finished' => 'Finished',
		'recorded' => 'Recorded',
		'released' => 'Released',
		'retired'  => 'Retired',
		'starter'         => 'Starter',
		'scrapped'        => 'Scrapped',
		'scratch'         => 'Scratch',
		'studio_demo'     => 'Studio Demo',
		'demo'            => 'Demo', // was Pre Production (Adam, 0.72.271)
		'production'      => 'Production',
		'post_production' => 'Post Production',
		'taken_down'      => 'Taken Down',
		'outside'         => 'Outside',
	);
	/** Genres from the old work editor, always offered beside any the Manager adds. */
	const GENRES = array( 'Folk', 'Country', 'Pop', 'Rock', 'Americana', 'R&B', 'Hip-Hop', 'Gospel', 'Jazz', 'Electronic', 'Soundtrack', 'Other' );

	/** Release information. Only versions have it. The original work (version 0) does not. */
	const RELEASE_FIELDS      = array( 'artist', 'album', 'release_title', 'release_date', 'scheduled_at' );
	/** Numbers each version keeps for itself: never copied to a new version and never synced. */
	const RELEASE_IDENTIFIERS = array( 'isrc', 'distrokid', 'upc' );
	/** The original work takes none of them: they belong to a recording or release, so they are dropped from an original. */
	const ROOT_DROPPED = array( 'isrc', 'distrokid', 'upc' );
	/** But a version that became the original keeps these when it is saved (Adam, 2026-12-28). Only Remove release info takes them off. */
	const ROOT_KEEPS = array( 'distrokid', 'upc' );

	/** The writing stages offered in the editor. Any other stage a work already carries is kept in the list. */
	const STAGES = array( 'Idea', 'Starter', 'Demo', 'Production', 'Post-production', 'Finished', 'Released', 'Taken down' );

	/** Statuses and genres found on works, read once per request. */
	private static $in_use = null;

	/** Forget the cached lists, so the next read sees the works as they are now. */
	public static function reset_lists() {
		self::$in_use = null;
	}

	/** Pure: the built-in options plus whatever works use that is not built in, matched without regard to case. */
	public static function merge_options( array $builtin, array $used ) {
		$seen = array_map( 'strtolower', $builtin );
		foreach ( $used as $v ) {
			$v = trim( (string) $v );
			if ( '' !== $v && ! in_array( strtolower( $v ), $seen, true ) ) {
				$builtin[] = $v;
				$seen[]    = strtolower( $v );
			}
		}
		return $builtin;
	}

	private static function used( $column ) {
		global $wpdb;
		if ( null === self::$in_use ) {
			self::$in_use = array();
		}
		if ( ! isset( self::$in_use[ $column ] ) ) {
			$t   = Songpress_Install::table( 'songs' );
			$col = in_array( $column, array( 'genre', 'stage' ), true ) ? $column : 'status';
			$out = array();
			foreach ( (array) $wpdb->get_results( "SELECT DISTINCT {$col} AS v FROM {$t} WHERE {$col} <> '' ORDER BY {$col}" ) as $r ) { // phpcs:ignore WordPress.DB
				$out[] = (string) $r->v;
			}
			self::$in_use[ $column ] = $out;
		}
		return self::$in_use[ $column ];
	}

	/** The statuses: the built-in ones, plus any a work still carries (an imported value is never lost). */
	public static function statuses() {
		$o = self::STATUSES;
		foreach ( self::used( 'status' ) as $k ) {
			if ( ! isset( $o[ $k ] ) ) {
				$o[ $k ] = ucfirst( str_replace( '_', ' ', $k ) );
			}
		}
		return $o;
	}

	/**
	 * The genre suggestions: the built-in ones, plus every genre typed on a work. There is no list to maintain.
	 * A typed genre appears here once a work has it, and goes again when no work does.
	 */
	public static function genres() {
		return self::merge_options( self::GENRES, self::used( 'genre' ) );
	}

	public static function stages() {
		return self::merge_options( self::STAGES, self::used( 'stage' ) );
	}

	/** The color a genre has on the Works list. The ones used most have a fixed one; any other always gets the same one of these. */
	public static function genre_color( $genre ) {
		$fixed = array(
			'folk'                   => '#4CC9BE',
			'worship'                => '#BCA2FF',
			'christian rock'         => '#FF8674',
			'contemporary christian' => '#7CC4FF',
			'americana'              => '#FF9CCB',
			'country'                => '#9BD975',
			'rock'                   => '#FFA48F',
			'pop'                    => '#FFE07A',
			'gospel'                 => '#F5C46B',
		);
		$k     = strtolower( trim( (string) $genre ) );
		if ( '' === $k ) {
			return '#A3ACCB';
		}
		$all = array_values( $fixed );
		return $fixed[ $k ] ?? $all[ abs( crc32( $k ) ) % count( $all ) ];
	}

	/** The name a work goes by in the Works list: a work whose writing stage is Starter is just called Starter. */
	public static function list_title( $s ) {
		return 'starter' === strtolower( trim( (string) ( $s->stage ?? '' ) ) ) ? __( 'Starter', 'songpress' ) : self::display_title( $s );
	}

	/** The one Status a work shows: its writing stage when it has one, else the older status. */
	public static function effective_status( $s ) {
		$st = trim( (string) ( $s->stage ?? '' ) );
		if ( '' !== $st ) {
			return $st;
		}
		$k = (string) ( $s->status ?? '' );
		return self::statuses()[ $k ] ?? $k;
	}

	/** True when a work's status says it was taken down. Taken down wins over a release date or an ISRC (Adam, 0.72.287). */
	public static function is_taken_down( $s ) {
		$st = preg_replace( '/[\s_-]+/', '', strtolower( trim( (string) ( $s->stage ?? '' ) ) ) );
		return 'takendown' === $st || ( '' === $st && 'taken_down' === (string) ( $s->status ?? '' ) );
	}

	/** Every choice for the Status field: the writing stages, plus the value the work being edited already carries. */
	public static function status_choices( $version_no, array $extra = array() ) {
		$all = self::merge_options( self::stages(), $extra ); // just the stages, plus the value this work already has
		return $all;
	}

	/** Pre-production was renamed Demo. Any old spelling of it, from an import or an old work, counts as Demo. */
	public static function is_old_demo( $label ) {
		return in_array( preg_replace( '/[\s_-]+/', '', strtolower( trim( (string) $label ) ) ), array( 'preproduction', 'preprod' ), true );
	}

	/** The status key a Status choice stands for ('' when it matches none; the old status is then kept). */
	public static function status_key_for( $label ) {
		$l = strtolower( trim( (string) $label ) );
		if ( 'taken down' === $l ) {
			return 'retired';
		}
		if ( self::is_old_demo( $l ) ) {
			return 'demo';
		}
		foreach ( self::statuses() as $k => $name ) {
			if ( $l === strtolower( $k ) || $l === strtolower( $name ) ) {
				return $k;
			}
		}
		return '';
	}

	/** The statuses a song may have. The original work can never be released. */
	public static function statuses_for( $version_no ) {
		$s = self::statuses();
		if ( 0 === (int) $version_no ) {
			unset( $s['released'] );
		}
		return $s;
	}

	/** Columns a form may set. Anything else is ignored. */
	const FIELDS = array(
		'title', 'alt_titles', 'status', 'stage', 'work_type', 'writing_date', 'musical_key', 'tempo', 'time_signature', 'genre',
		'artist', 'album', 'release_title', 'release_date', 'scheduled_at', 'copyright_date', 'production_date', 'format', 'version_deal', 'version_pubs', 'rec_owner', 'license_info', 'license_end', 'style', 'themes', 'ai_prompt', 'art_prompt', 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'notes',
		'audio_url', 'audio_id', 'art_id', 'art_url', 'artist_id',
	);

	private static function table_songs() {
		return Songpress_Install::table( 'songs' );
	}

	/** Every work this person is credited on: linked to their account, or credited by their name. Newest serial first. */
	public static function credited_rows( $user_id, $name, $with_originals = false ) {
		global $wpdb;
		$c   = Songpress_Install::table( 'credits' );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT song_id FROM {$c} WHERE user_id = %d OR LOWER(TRIM(name)) = LOWER(%s)", (int) $user_id, trim( (string) $name ) ) ) );
		if ( $ids ) { // writers are credited on the original work and carry to every release (version) of it, so take the whole family
			$sg  = self::table_songs();
			$ph  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$all = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$sg} WHERE id IN ({$ph}) OR family_id IN (SELECT family_id FROM (SELECT family_id FROM {$sg} WHERE id IN ({$ph}) AND family_id > 0) f)", array_merge( $ids, $ids ) ) ) ); // phpcs:ignore WordPress.DB
			$ids = array_values( array_unique( array_merge( $ids, $all ) ) );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$s = self::get( $id );
			if ( $s && ( ! self::ARCHIVING || empty( $s->archived_at ) ) ) {
				$out[] = $s;
			}
		}
		if ( $with_originals ) {
			return $out;
		}
		$has = array(); // a family with releases is listed by its releases; the original only stands in when there are none
		foreach ( $out as $r ) {
			if ( (int) $r->version_no > 0 ) {
				$has[ (int) $r->family_id ] = 1;
			}
		}
		$out = array_values( array_filter( $out, function ( $r ) use ( $has ) {
			return (int) $r->version_no > 0 || empty( $has[ (int) $r->family_id ] );
		} ) );
		usort( $out, function ( $a, $b ) {
			return strcmp( (string) $b->serial, (string) $a->serial );
		} );
		return $out;
	}

	public static function user_is_credited( $song_id, $user_id ) {
		global $wpdb;
		if ( ! $user_id ) {
			return false;
		}
		$t = Songpress_Install::table( 'credits' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE song_id = %d AND user_id = %d LIMIT 1", $song_id, $user_id ) );
	}

	/**
	 * Every version carries the original work's title. A title a version had of its own (for example "Land Of My Father (R&B)")
	 * moves to its release title when that is empty, so the name is kept. Returns the number of versions changed.
	 */
	public static function unify_titles() {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		$n = 0;
		foreach ( (array) $wpdb->get_results( "SELECT id, family_id, title FROM {$t} WHERE version_no = 0 AND title <> ''" ) as $o ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title, release_title FROM {$t} WHERE family_id = %d AND version_no > 0 AND title <> %s", (int) $o->family_id, $o->title ) ) as $v ) {
				$set = array( 'title' => $o->title );
				if ( '' !== trim( (string) $v->title ) && '' === trim( (string) $v->release_title ) ) {
					$set['release_title'] = $v->title;
				}
				$wpdb->update( $t, $set, array( 'id' => (int) $v->id ) );
				++$n;
			}
		}
		return $n;
	}

	/** A version with no title of its own shows its original work's title. */
	public static function display_title( $s ) {
		if ( '' !== trim( (string) $s->title ) ) {
			return $s->title;
		}
		global $wpdb;
		static $memo = array();
		$fid = (int) $s->family_id;
		if ( ! isset( $memo[ $fid ] ) ) {
			$tbl         = Songpress_Install::table( 'songs' );
			$memo[ $fid ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$tbl} WHERE family_id = %d AND title <> '' ORDER BY version_no ASC LIMIT 1", $fid ) );
		}
		return $memo[ $fid ];
	}

	public static function get( $id ) {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
	}

	/** Credits read ahead for a list of songs (prime_credits), so a list page asks once instead of once per row. */
	private static $credit_cache = array();

	/**
	 * What an original work held before the edits not yet passed on to its versions, so sync_shared() can tell a version
	 * that still followed the original (it gets the change) from one that was changed on its own (it is left alone).
	 * Keyed by song id: 'f' => field => old values, 'c' => old credit lists, 'k' => old publishing numbers (work_codes()).
	 */
	private static $prior = array();

	/** A version being made takes its original's without a note of what it replaced: nobody typed that on it. */
	private static $new_version = false;

	/** Remember a value an original held before this edit. Only originals are tracked: a version passes nothing on. */
	private static function remember( $song, $kind, $key, $value ) {
		if ( ! $song || 0 !== (int) $song->version_no ) {
			return;
		}
		$id = (int) $song->id;
		if ( 'f' === $kind ) {
			self::$prior[ $id ]['f'][ $key ][] = (string) $value;
		} else {
			self::$prior[ $id ][ $kind ][] = $value;
		}
	}

	public static function credits( $song_id ) {
		global $wpdb;
		if ( isset( self::$credit_cache[ (int) $song_id ] ) ) {
			return self::$credit_cache[ (int) $song_id ];
		}
		$t = Songpress_Install::table( 'credits' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE song_id = %d ORDER BY role, position, id", $song_id ) );
	}

	/** Read the credits of many songs in one query, for a list about to show them. Only for pages that draw, never before a save. */
	public static function prime_credits( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return;
		}
		$t = Songpress_Install::table( 'credits' );
		foreach ( $ids as $id ) {
			self::$credit_cache[ $id ] = array();
		}
		foreach ( array_chunk( $ids, 500 ) as $part ) {
			$ph = implode( ',', array_fill( 0, count( $part ), '%d' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE song_id IN ({$ph}) ORDER BY song_id, role, position, id", $part ) ) as $c ) { // phpcs:ignore WordPress.DB
				self::$credit_cache[ (int) $c->song_id ][] = $c;
			}
		}
	}

	/** Forget credits read ahead (after credits change in the same request). */
	public static function forget_credits() {
		self::$credit_cache = array();
	}

	/** Load the cover art and audio files of these songs from the Media Library in one go, instead of one file at a time. */
	public static function prime_media( array $rows ) {
		$ids = array();
		foreach ( $rows as $r ) {
			foreach ( array( 'art_id', 'audio_id' ) as $k ) {
				if ( ! empty( $r->$k ) ) {
					$ids[] = (int) $r->$k;
				}
			}
		}
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( $ids ) ), false, true );
		}
	}

	/** "You, Writer Two" style line for list rows. Writers only; the viewer's own name shows as "You". */
	public static function authors_line( $song_id, $viewer_id = 0 ) {
		$names = array();
		foreach ( self::credits( $song_id ) as $c ) {
			if ( 'writer' !== $c->role || '' === $c->name ) {
				continue;
			}
			$names[] = ( $viewer_id && (int) $c->user_id === (int) $viewer_id ) ? __( 'You', 'songpress' ) : $c->name;
		}
		return implode( ', ', $names );
	}

	/**
	 * What was typed in a search, as a society number or a code: letters and digits only, in capitals, without the society's name in front.
	 * '' when it cannot be one. Every code has a digit in it, so words are never looked up as codes, and under five characters
	 * (a serial number, a year) it would turn up inside codes it has nothing to do with.
	 */
	public static function search_code( $search ) {
		$q = preg_replace( '/^\s*(?:ascap|iswc|bmi|mlc|ccli|isrc|upc)\b[\s:#]*/i', '', (string) $search );
		$q = strtoupper( preg_replace( '/[\s.\-]+/', '', $q ) );
		return preg_match( '/^(?=.*[0-9])[A-Z0-9]{5,}$/', $q ) ? $q : '';
	}

	/**
	 * @param array $args search, status, family_id, page, per_page, user_id (limit to works this user is credited on)
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$s     = Songpress_Install::table( 'songs' );
		$c     = Songpress_Install::table( 'credits' );
		$where = array( '1=1' );
		$vals  = array();
		$arch = $args['archived'] ?? 0;
		if ( self::ARCHIVING && 'any' !== $arch ) {
			$where[] = $arch ? 's.archived_at IS NOT NULL' : 's.archived_at IS NULL';
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[] = "s.id IN (SELECT song_id FROM {$c} WHERE user_id = %d)";
			$vals[]  = (int) $args['user_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[] = 's.status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['stage'] ) ) { // the Status a work shows: its writing stage, or the older status when it has no stage
			$where[] = "(LOWER(TRIM(s.stage)) = %s OR (TRIM(s.stage) = '' AND s.status = %s))";
			$vals[]  = strtolower( trim( (string) $args['stage'] ) );
			$vals[]  = '' !== self::status_key_for( $args['stage'] ) ? self::status_key_for( $args['stage'] ) : '-none-';
		}
		foreach ( array( 'genre' => 's.genre', 'band' => 's.artist' ) as $k => $col ) {
			if ( isset( $args[ $k ] ) && '' !== trim( (string) $args[ $k ] ) ) {
				$where[] = "TRIM({$col}) = %s";
				$vals[]  = trim( (string) $args[ $k ] );
			}
		}
		if ( isset( $args['writer'] ) && '' !== trim( (string) $args['writer'] ) ) {
			$where[] = "s.id IN (SELECT fw.song_id FROM {$c} fw WHERE fw.role = 'writer' AND TRIM(fw.name) = %s)";
			$vals[]  = trim( (string) $args['writer'] );
		}
		if ( ! empty( $args['year'] ) ) {
			$where[] = 'SUBSTR(s.writing_date, 1, 4) = %s';
			$vals[]  = (string) $args['year'];
		}
		if ( ! empty( $args['registered'] ) ) { // 'mlc:no' and the like: the badges on the list
			list( $sql, $more ) = Songpress_Filters::reg_sql( $args['registered'] );
			$where[] = $sql;
			$vals    = array_merge( $vals, $more );
		}
		if ( ! empty( $args['artist_id'] ) ) {
			$where[] = 's.artist_id = %d';
			$vals[]  = (int) $args['artist_id'];
		}
		if ( ! empty( $args['family_id'] ) ) {
			$where[] = 's.family_id = %d';
			$vals[]  = (int) $args['family_id'];
		}
		if ( isset( $args['search'] ) && '' !== trim( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			// title, serial, artist, style, theme, lyrics (every level), and anyone credited as a writer, performer, producer or label
			$cols    = array( 's.title', 's.alt_titles', 's.release_title', 's.serial', 's.artist', 's.style', 's.themes', 's.lyrics', 's.chords_lyrics', 's.chordpro', 's.genre' );
			$parts   = array();
			foreach ( $cols as $col ) {
				$parts[] = "{$col} LIKE %s";
				$vals[]  = $like;
			}
			$parts[] = "s.id IN (SELECT cs.song_id FROM {$c} cs WHERE cs.name LIKE %s)";
			$vals[]  = $like;
			$code    = self::search_code( $args['search'] );
			if ( '' !== $code ) { // ASCAP, ISWC, BMI, MLC, CCLI, copyright, ISRC, UPC: compared without dots, dashes and spaces
				$parts[] = "s.id IN (SELECT ci.song_id FROM " . Songpress_Install::table( 'identifiers' ) . " ci WHERE ci.kind NOT IN ('ascap_date','mlc_date','ccli_date') AND UPPER(REPLACE(REPLACE(REPLACE(ci.value, '.', ''), '-', ''), ' ', '')) LIKE %s)";
				$vals[]  = '%' . $code . '%';
			}
			$where[] = '(' . implode( ' OR ', $parts ) . ')';
		}
		$per    = max( 1, min( 1000, (int) ( $args['per_page'] ?? 25 ) ) );
		$offset = max( 0, ( (int) ( $args['page'] ?? 1 ) - 1 ) * $per );
		$sql    = implode( ' AND ', $where );

		$total_sql = "SELECT COUNT(*) FROM {$s} s WHERE {$sql}";
		$dir   = ( isset( $args['dir'] ) && 'desc' === $args['dir'] ) ? 'DESC' : 'ASC';
		$cols  = array(
			'serial' => 's.serial',
			'title'  => 's.title',
			'genre'  => 's.genre',
			'artist' => 's.artist',
			'status' => 's.status',
			'release' => 's.release_date',
			'label'  => "(SELECT MIN(l.name) FROM {$c} l WHERE l.song_id = s.id AND l.role = 'label')",
			'writer' => "(SELECT MIN(w.name) FROM {$c} w WHERE w.song_id = s.id AND w.role = 'writer')",
		);
		$order = isset( $args['order'], $cols[ $args['order'] ] ) ? $cols[ $args['order'] ] . " {$dir}, s.serial ASC" : 's.family_id DESC, s.version_no DESC';
		if ( isset( $args['order'] ) && 'serial' === $args['order'] ) { // serial numbers sort as numbers (2450 before 2509), then by version
			$order = "CAST(TRIM(s.serial) AS UNSIGNED) {$dir}, s.version_no {$dir}, s.serial {$dir}";
		}
		if ( ! empty( $args['ids_only'] ) ) { // every matching id in list order (the editor's Previous / Next)
			$ids_sql = "SELECT s.id FROM {$s} s WHERE {$sql} ORDER BY {$order}";
			$ids     = $vals ? $wpdb->get_col( $wpdb->prepare( $ids_sql, $vals ) ) : $wpdb->get_col( $ids_sql );
			return array( 'ids' => array_map( 'intval', (array) $ids ), 'rows' => array(), 'total' => count( (array) $ids ) );
		}
		$rows_sql  = "SELECT s.* FROM {$s} s WHERE {$sql} ORDER BY {$order} LIMIT %d OFFSET %d";
		$total     = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $total_sql, $vals ) ) : $wpdb->get_var( $total_sql ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $vals, array( $per, $offset ) ) ) );
		if ( $per > 1 ) {
			self::prime_media( (array) $rows ); // every list shows art or plays audio: one query for all their files
		}
		return array( 'rows' => $rows, 'total' => $total );
	}

	/** Fields the old catalog had that earlier loads dropped. Filled in on an already-imported song only where it is still blank. */
	const BACKFILL = array( 'copyright_date', 'production_date', 'format', 'style', 'themes', 'ai_prompt', 'art_prompt' );

	/** Returns 1 if the song (found by its old id) got something, else 0. Never overwrites anything you typed. */
	public static function fill_blank( $legacy_id, array $incoming ) {
		global $wpdb;
		$t   = Songpress_Install::table( 'songs' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE legacy_id = %d", (int) $legacy_id ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return 0;
		}
		$set = array();
		foreach ( self::BACKFILL as $f ) {
			if ( '' !== trim( (string) ( $incoming[ $f ] ?? '' ) ) && '' === trim( (string) ( $row->$f ?? '' ) ) ) {
				$set[ $f ] = $incoming[ $f ];
			}
		}
		if ( ! $set ) {
			return 0;
		}
		$wpdb->update( $t, $set, array( 'id' => (int) $row->id ) );
		return 1;
	}

	/** Clean a posted array down to the allowed columns. */
	public static function sanitize( array $in ) {
		$out = array();
		$long = array( 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'notes', 'alt_titles', 'ai_prompt', 'art_prompt' );
		foreach ( self::FIELDS as $f ) {
			if ( ! array_key_exists( $f, $in ) || in_array( $f, Songpress_VersionInfo::FIELDS, true ) ) {
				continue;
			}
			$v = wp_unslash( $in[ $f ] );
			if ( in_array( $f, $long, true ) ) {
				$out[ $f ] = 'chordpro' === $f ? Songpress_Markup::clean( $v ) : sanitize_textarea_field( $v ); // a chart keeps ChordPro's own <b>, <i> and the rest
				// sanitize_textarea_field keeps line breaks; chord charts need leading spaces, which it also keeps.
			} elseif ( in_array( $f, array( 'audio_url', 'art_url' ), true ) ) {
				$out[ $f ] = esc_url_raw( $v );
			} elseif ( 'artist_id' === $f ) {
				$out[ $f ] = absint( $v );
			} elseif ( in_array( $f, array( 'art_id', 'audio_id' ), true ) ) {
				$out[ $f ] = absint( $v ) ?: null;
			} elseif ( 'stage' === $f ) {
				$v         = sanitize_text_field( $v );
				$out[ $f ] = self::is_old_demo( $v ) ? 'Demo' : $v;
			} elseif ( 'status' === $f ) {
				$out[ $f ] = ( '' === trim( (string) $v ) || isset( self::statuses()[ $v ] ) ) ? trim( (string) $v ) : 'idea'; // blank clears the status
			} else {
				$out[ $f ] = sanitize_text_field( $v );
			}
		}
		return $out + Songpress_VersionInfo::from_post( $in ); // a version's own publishers, sent as rows
	}

	/** New song: gets the next family number, version 00. @return int|WP_Error song id */
	public static function create( array $data, $owner_id ) {
		if ( empty( $data['artist_id'] ) ) {
			$data['artist_id'] = Songpress_Artists::default_id();
		}
		$id = self::insert( true, 0, $data, $owner_id );
		if ( ! is_wp_error( $id ) ) {
			Songpress_History::log( $id, 'created' );
			if ( self::$auto_users && '' !== trim( (string) ( $data['title'] ?? '' ) ) ) {
				Songpress_MoneyFollows::added( array( (int) $id ) ); // a statement may have this song already
			}
		}
		return $id;
	}

	/**
	 * A version that became a work of its own should look like one: its release name becomes the work's title and the release-only
	 * details (release name, band, album, release date) are cleared, with a line in the private notes so nothing is lost.
	 */
	public static function become_root( $song_id, $use_release_title = true ) {
		global $wpdb;
		$t = self::table_songs();
		$s = self::get( (int) $song_id );
		if ( ! $s || 0 !== (int) $s->version_no ) {
			return false;
		}
		$bits = array();
		foreach ( array( 'release_title' => 'Release title', 'artist' => 'Band', 'album' => 'Album', 'release_date' => 'Release date' ) as $f => $label ) {
			if ( '' !== trim( (string) $s->$f ) ) {
				$bits[] = $label . ': ' . trim( (string) $s->$f );
			}
		}
		if ( ! $bits ) {
			return false;
		}
		$set = array( 'release_title' => '', 'artist' => '', 'album' => '', 'release_date' => '', 'scheduled_at' => '' );
		if ( '' !== trim( (string) $s->release_title ) && ( $use_release_title || '' === trim( (string) $s->title ) ) ) {
			$set['title'] = trim( (string) $s->release_title );
		}
		$set['notes'] = trim( (string) $s->notes . "\nWas a version. " . implode( '; ', $bits ) );
		Songpress_MoneyFollows::watch( $s );
		$wpdb->update( $t, $set, array( 'id' => (int) $s->id ) );
		Songpress_MoneyFollows::saved( (int) $s->id );
		return true;
	}

	/** Did this song have this number before (0012 or a version of it)? Then it goes back to the row it left, with its registrations. */
	private static function had_number( $song_id, $family_no ) {
		global $wpdb;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT detail FROM ' . Songpress_Install::table( 'history' ) . " WHERE song_id = %d AND action = 'serial_changed'", (int) $song_id ) ) as $d ) { // phpcs:ignore WordPress.DB
			$p = Songpress_Serial::parse( json_decode( (string) $d, true )['from'] ?? '' );
			if ( $p && (int) $p['family'] === (int) $family_no ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Changes a serial number: 0012 (a work) or 0012-03 (a version of it). The song moves into the family with that number
	 * (a new family is made if there is none). A work that has versions can only be renumbered to a free number, and its versions follow.
	 * A version given a number of its own (0300) becomes an original work and keeps what it has. Returns the new serial, or a WP_Error.
	 */
	public static function set_serial( $song_id, $serial ) {
		global $wpdb;
		$t    = self::table_songs();
		$f    = Songpress_Install::table( 'families' );
		$song = self::get( (int) $song_id );
		if ( ! $song ) {
			return new WP_Error( 'songpress_missing', __( 'That song does not exist.', 'songpress' ) );
		}
		$p = Songpress_Serial::parse( $serial );
		if ( ! $p || $p['family'] < 1 ) {
			return new WP_Error( 'songpress_serial', __( 'A serial number looks like 0012 or 0012-03.', 'songpress' ) );
		}
		$new = Songpress_Serial::format( $p['family'], $p['version'] );
		if ( $new === $song->serial ) {
			return $new;
		}
		$lock = 'songpress_serial_' . $wpdb->prefix;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'songpress_lock', __( 'Another save is in progress. Try again in a moment.', 'songpress' ) );
		}
		try {
			$fid    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$f} WHERE family_no = %d", $p['family'] ) );
			$others = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE family_id = %d AND id <> %d", (int) $song->family_id, (int) $song->id ) );
			if ( $fid && ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE family_id = %d", $fid ) ) && ! isset( Songpress_Serial::held()[ $p['family'] ] ) && ! self::had_number( (int) $song->id, $p['family'] ) ) {
				$wpdb->delete( $f, array( 'id' => $fid ) ); // the row a deleted song left behind: its old words and registrations are not this song's
				$fid = 0;
			}
			if ( 0 === (int) $song->version_no && $others > 0 ) { // a work with versions: the whole family is renumbered
				if ( $fid || $p['version'] > 0 ) {
					return new WP_Error( 'songpress_serial', __( 'This work has versions. It can only be renumbered to a number nobody uses yet, without a version part. A new version of another work is made on that work\'s own page.', 'songpress' ) );
				}
				$wpdb->update( $f, array( 'family_no' => $p['family'] ), array( 'id' => (int) $song->family_id ) );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, version_no FROM {$t} WHERE family_id = %d", (int) $song->family_id ) ) as $r ) {
					$wpdb->update( $t, array( 'serial' => Songpress_Serial::format( $p['family'], (int) $r->version_no ) ), array( 'id' => (int) $r->id ) );
				}
			} else {
				if ( $fid && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE family_id = %d AND version_no = %d AND id <> %d", $fid, $p['version'], (int) $song->id ) ) > 0 ) {
					return new WP_Error( 'songpress_serial', sprintf( /* translators: %s: serial number */ __( '%s is already taken.', 'songpress' ), $new ) );
				}
				if ( ! $fid ) {
					$wpdb->insert( $f, array( 'family_no' => $p['family'], 'created_at' => current_time( 'mysql', true ) ) );
					$fid = (int) $wpdb->insert_id;
				}
				$set = array( 'family_id' => $fid, 'version_no' => $p['version'], 'serial' => $new );
				if ( 0 === $p['version'] && 'released' === $song->status ) { // a work cannot be marked Released; its releases are versions
					$set['status'] = 'finished';
				}
				$wpdb->update( $t, $set, array( 'id' => (int) $song->id ) );
			}
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		if ( 0 === $p['version'] && (int) $song->version_no > 0 ) {
			self::become_root( (int) $song_id );
		}
		if ( ! ( $p['version'] > 0 && (int) $song->version_no > 0 && $fid === (int) $song->family_id ) ) { // another place in the same work changes nothing but the number
			self::join_family( (int) $song_id ); // a version of another work now: it has that work's words, people and numbers
		}
		Songpress_History::log( (int) $song_id, 'serial_changed', array( 'from' => $song->serial, 'serial' => $new ) );
		if ( ( $p['version'] > 0 || (int) $song->version_no > 0 ) && class_exists( 'Songpress_OtherTitles' ) ) {
			Songpress_OtherTitles::queue( (int) $song_id ); // it may have another original now
		}
		return $new;
	}

	/** A copy of a version, as the next version of the same work: every field, the audio and art, and everyone credited (performers and producers too). Status starts at Writing, and the ISRC, UPC and streaming links are left off. */
	public static function duplicate_version( $from_id, $owner_id ) {
		global $wpdb;
		$from = self::get( (int) $from_id );
		if ( ! $from ) {
			return new WP_Error( 'songpress_missing', __( 'That song does not exist.', 'songpress' ) );
		}
		$data = array();
		foreach ( self::FIELDS as $f ) {
			$data[ $f ] = $from->$f;
		}
		$data['status'] = 'writing';
		$data['license_info'] = ''; // a mechanical license is for one recording
		$data['license_end']  = '';
		// Unique is not copied: a copy of a Unique version has the original work's words, writers, publishers and numbers.
		$orig  = self::is_unique( $from ) ? self::get( self::original_id( (int) $from->family_id ) ) : null;
		$orig  = $orig ? $orig : $from;
		$roles = Songpress_Fields::same_roles( 'version' );
		foreach ( Songpress_Fields::same( 'version' ) as $f ) {
			$data[ $f ] = $orig->$f;
		}
		$new = self::insert( false, (int) $from->family_id, $data, $owner_id );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$cr = Songpress_Install::table( 'credits' );
		$people = array();
		foreach ( self::credits( (int) $from->id ) as $c ) {
			if ( ! in_array( $c->role, $roles, true ) ) {
				$people[] = $c;
			}
		}
		foreach ( self::credits( (int) $orig->id ) as $c ) {
			if ( in_array( $c->role, $roles, true ) ) {
				$people[] = $c;
			}
		}
		foreach ( $people as $c ) {
			if ( ! in_array( $c->role, $roles, true ) && Songpress_NotPeople::is( $c->name ) ) {
				continue; // what is shared stays the same as the original's
			}
			$wpdb->insert( $cr, array( 'song_id' => (int) $new, 'role' => $c->role, 'name' => $c->name, 'ipi' => $c->ipi, 'share' => $c->share, 'user_id' => $c->user_id, 'position' => $c->position ) );
		}
		self::copy_codes( (int) $orig->id, (int) $new );
		self::follow_new( (int) $new );
		self::mark_own( (int) $new ); // such as the key of the version it was copied from
		$made = self::get( $new );
		Songpress_History::log( (int) $new, 'duplicated', array( 'from' => $from->serial ) );
		Songpress_History::log( (int) $from->id, 'version_made', array( 'serial' => $made ? $made->serial : '' ) );
		return $new;
	}

	/** Copy of an existing song as the next version of its family. @return int|WP_Error song id */
	public static function create_version( $from_id, $owner_id ) {
		$from = self::get( $from_id );
		if ( ! $from ) {
			return new WP_Error( 'songpress_missing', __( 'That song does not exist.', 'songpress' ) );
		}
		// A new version starts with what the original work passes down (Songpress_Fields), whichever version the button was pressed on.
		$orig = self::get( self::original_id( (int) $from->family_id ) );
		$orig = $orig ? $orig : $from;
		$data = array();
		foreach ( self::FIELDS as $f ) {
			$data[ $f ] = $orig->$f;
		}
		foreach ( Songpress_Fields::empty_at_start() as $f ) {
			$data[ $f ] = in_array( $f, array( 'audio_id', 'art_id' ), true ) ? 0 : '';
		}
		$data['genre'] = (string) $data['genre'];
		if ( 'released' === self::status_key_for( (string) $data['stage'] ) ) { // the new one is not out yet
			$data['stage'] = '';
		}
		$data['status'] = self::status_key_for( (string) $data['stage'] );
		$data['status'] = '' === $data['status'] ? 'writing' : $data['status'];
		$new = self::insert( false, (int) $from->family_id, $data, $owner_id );
		if ( ! is_wp_error( $new ) ) {
			self::copy_children( (int) $orig->id, (int) $new );
			self::follow_new( (int) $new );
			Songpress_History::log( $new, 'version', array( 'from' => $from->serial ) );
			$made = self::get( $new );
			Songpress_History::log( (int) $from->id, 'version_made', array( 'serial' => $made ? $made->serial : '' ) );
		}
		return $new;
	}

	/** A version just made follows its original work: it is not Unique until the box is ticked on it. */
	private static function follow_new( $id ) {
		self::$new_version = true;
		try {
			self::follow_original( (int) $id );
		} finally {
			self::$new_version = false;
		}
	}

	private static function insert( $new_family, $family_id, array $data, $owner_id ) {
		global $wpdb;
		$songs = Songpress_Install::table( 'songs' );
		self::reset_lists();
		$now   = current_time( 'mysql', true );
		$data  = self::without_tools( $data );
		$result = Songpress_Serial::allocate( $new_family, $family_id, function ( $fid, $fno, $ver, $serial ) use ( $wpdb, $songs, $data, $owner_id, $now ) {
			$row = array_merge( $data, array(
				'family_id'  => $fid,
				'version_no' => $ver,
				'serial'     => $serial,
				'owner_id'   => (int) $owner_id,
				'share_token' => self::new_token(),
				'created_at' => $now,
				'updated_at' => $now,
			) );
			$ok = $wpdb->insert( $songs, $row );
			return $ok ? (int) $wpdb->insert_id : new WP_Error( 'songpress_db', __( 'The song could not be saved.', 'songpress' ) );
		} );
		return $result;
	}

	/** The band and a version's publishers, as they are about to be saved, without a tool's name (Songpress_NotPeople). What the work already has is left as it is. */
	private static function without_tools( array $data, $was = null ) {
		if ( isset( $data['artist'] ) && ( ! $was || trim( (string) $was->artist ) !== trim( (string) $data['artist'] ) ) ) {
			$data['artist'] = Songpress_NotPeople::clean( $data['artist'] );
		}
		if ( ! empty( $data['version_pubs'] ) && ( ! $was || (string) $was->version_pubs !== (string) $data['version_pubs'] ) ) {
			$data['version_pubs'] = Songpress_VersionInfo::without_tools( $data['version_pubs'], $was );
		}
		return $data;
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$data = array_intersect_key( $data, array_flip( self::FIELDS ) );
		$was  = self::get( $id );
		$data = self::without_tools( $data, $was );
		if ( array_key_exists( 'stage', $data ) && ! array_key_exists( 'status', $data ) ) { // the editor has one Status field, kept in the writing stage; the older status follows it
			$st = trim( (string) $data['stage'] );
			if ( '' === $st ) {
				$data['status'] = '';
			} elseif ( '' !== self::status_key_for( $st ) ) {
				$data['status'] = self::status_key_for( $st );
			}
		}
		$held = self::hold( $id );
		if ( self::follows( $was ) ) {
			foreach ( array_intersect( Songpress_Fields::shared(), array_keys( $data ) ) as $f ) {
				if ( self::same_text( $was->$f, $data[ $f ] ) ) {
					unset( $data[ $f ] ); // only line endings or space at the ends
				}
			}
		}
		$data['updated_at'] = current_time( 'mysql', true );
		if ( $was ) {
			foreach ( array_keys( $data ) as $f ) {
				if ( Songpress_Fields::goes_down( $f ) && (string) $was->$f !== (string) $data[ $f ] ) {
					self::remember( $was, 'f', $f, $was->$f );
				}
			}
		}
		if ( $was && class_exists( 'Songpress_LyricVersions' ) ) {
			Songpress_LyricVersions::record( $was, $data ); // every version of the words, kept per family
		}
		if ( $was ) {
			// What cannot be edited here is not changed, whatever a save sends. A version is never made Unique by a save: only the tick
			// does that. Words that were sent are in the lyric history (just above).
			$data = array_diff_key( $data, array_flip( self::locked( $was ) ) );
		}
		$named = array_key_exists( 'title', $data ) || array_key_exists( 'alt_titles', $data );
		if ( $named ) {
			Songpress_MoneyFollows::watch( $was );
		}
		$ok = false !== $wpdb->update( $t, $data, array( 'id' => (int) $id ) );
		self::reset_lists();
		if ( $named ) {
			Songpress_MoneyFollows::saved( (int) $id ); // the titles decide which statement lines are its own
		}
		// Every save bumps the revision. The editor compares it to detect that someone else saved first.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET revision = revision + 1 WHERE id = %d", $id ) );
		if ( $ok && ! empty( $data['version_pubs'] ) && self::$auto_users && class_exists( 'Songpress_Profiles' ) ) {
			Songpress_VersionInfo::remember_publishers( (object) $data );
		}
		if ( $was ) {
			$changes = Songpress_History::diff( $was, $data, self::FIELDS );
			if ( $changes ) {
				Songpress_History::log( $id, 'edited', $changes );
			}
			if ( $ok && class_exists( 'Songpress_OtherTitles' ) ) {
				Songpress_OtherTitles::saved( $was, $data ); // a version's own release title goes into the original's Other titles
			}
			// Release milestones get their own lines in the history.
			$new_date = isset( $data['release_date'] ) ? (string) $data['release_date'] : (string) $was->release_date;
			$new_at = isset( $data['scheduled_at'] ) ? (string) $data['scheduled_at'] : (string) ( $was->scheduled_at ?? '' );
			if ( isset( $data['scheduled_at'] ) && (string) ( $was->scheduled_at ?? '' ) !== $new_at && '' !== $new_at ) { // the Scheduled box was ticked
				Songpress_History::log( $id, 'scheduled', array( 'date' => $new_date, 'at' => $new_at ) );
			} elseif ( isset( $data['release_date'] ) && (string) $was->release_date !== $new_date && '' !== $new_date && $new_date > current_time( 'Y-m-d' ) ) {
				Songpress_History::log( $id, 'scheduled', array( 'date' => $new_date ) );
			}
			if ( isset( $data['status'] ) && 'released' === $data['status'] && 'released' !== $was->status ) {
				Songpress_History::log( $id, 'released', array( 'date' => $new_date ) );
			}
			// The audio file was replaced with another one: the old file leaves the Media Library unless something else still uses it.
			$old_aud = (int) ( $was->audio_id ?? 0 );
			$new_aud = array_key_exists( 'audio_id', $data ) ? (int) $data['audio_id'] : $old_aud;
			$new_url = array_key_exists( 'audio_url', $data ) ? trim( (string) $data['audio_url'] ) : '';
			if ( $ok && $old_aud > 0 && $new_aud !== $old_aud && ( $new_aud > 0 || '' !== $new_url ) ) {
				Songpress_Media::delete_if_unused( $old_aud );
			}
			if ( $ok && $new_aud > 0 && class_exists( 'Songpress_Tags' ) ) {
				Songpress_Tags::queue( (int) $id ); // its details go into the MP3 a minute later
			}
			if ( 0 !== (int) $was->version_no ) {
				self::mark_own( $id, array_keys( $changes ) );
			}
		}
		if ( $held ) {
			self::pass_up( $id );
		}
		return $ok;
	}

	/** Works are never archived in this catalog: every work is active. The archive code stays, switched off, so nothing else changes. */
	const ARCHIVING = false;

	/** Songs are archived, never deleted: serial numbers stay taken and the history stays. Archiving an original archives its versions too. */
	public static function archive( $id ) {
		if ( ! self::ARCHIVING ) {
			return false;
		}
		return self::set_archived( $id, true );
	}

	public static function restore( $id ) {
		return self::set_archived( $id, false );
	}

	private static function set_archived( $id, $archive ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$song = self::get( $id );
		if ( ! $song ) {
			return 0;
		}
		$ids = array( (int) $song->id );
		if ( $archive && 0 === (int) $song->version_no ) {
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND archived_at IS NULL", $song->family_id ) ) );
		}
		$n = 0;
		foreach ( $ids as $one ) {
			$wpdb->query( $archive
				? $wpdb->prepare( "UPDATE {$t} SET archived_at = %s, revision = revision + 1 WHERE id = %d", current_time( 'mysql', true ), $one )
				: $wpdb->prepare( "UPDATE {$t} SET archived_at = NULL, revision = revision + 1 WHERE id = %d", $one ) );
			Songpress_History::log( $one, $archive ? 'archived' : 'restored' );
			++$n;
		}
		return $n;
	}

	/** Every song is shareable: it gets its public link token when it is made, and keeps it. */
	public static function new_token() {
		return wp_generate_password( 24, false, false );
	}

	/** A song's public link token, made on the spot if it somehow has none. */
	public static function token_for( $id ) {
		global $wpdb;
		$t   = Songpress_Install::table( 'songs' );
		$tok = (string) $wpdb->get_var( $wpdb->prepare( "SELECT share_token FROM {$t} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB
		if ( '' === $tok ) {
			$tok = self::new_token();
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET share_token = %s WHERE id = %d", $tok, (int) $id ) ); // phpcs:ignore WordPress.DB
		}
		return $tok;
	}

	/** One-time: give every song that has no link token one. Returns how many were changed. */
	public static function ensure_tokens() {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		$n = 0;
		foreach ( (array) $wpdb->get_col( "SELECT id FROM {$t} WHERE share_token IS NULL OR share_token = ''" ) as $id ) { // phpcs:ignore WordPress.DB
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET share_token = %s WHERE id = %d", self::new_token(), (int) $id ) ); // phpcs:ignore WordPress.DB
			$n++;
		}
		return $n;
	}

	/** A song by its link token, or null. */
	public static function by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9]{24}$/', (string) $token ) ) {
			return null;
		}
		$t = Songpress_Install::table( 'songs' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE share_token = %s", $token ) ) ?: null;
	}

	/** Songs a delete would remove: only the one asked for. Deleting an original work never takes its versions with it. */
	public static function delete_ids( $id ) {
		return self::get( (int) $id ) ? array( (int) $id ) : array();
	}

	/**
	 * Delete one work for good. Its versions stay (an original's versions keep their serial numbers).
	 * Its credits, codes, links, history and ratings go too, and its money on both sides: what the statements brought in and people's shares of
	 * it. A deleted song is one put in by mistake. One that was released and then taken down keeps its income, so it is marked Taken Down, not deleted.
	 * Payments already recorded stay.
	 * @return int how many songs were deleted
	 */
	public static function delete( $id ) {
		global $wpdb;
		$ids = self::delete_ids( $id );
		if ( ! $ids ) {
			return 0;
		}
		$song   = self::get( (int) $id );
		$family = (int) $song->family_id;
		$in     = implode( ',', array_map( 'intval', $ids ) );
		foreach ( array( 'credits', 'identifiers', 'links', 'history', 'ratings', 'favorites', 'playlist_songs', 'earnings', 'person_earnings', 'pitch_kits' ) as $name ) {
			$wpdb->query( 'DELETE FROM ' . Songpress_Install::table( $name ) . " WHERE song_id IN ({$in})" ); // phpcs:ignore WordPress.DB
		}
		foreach ( array( 'stats', 'journal', 'sessions', 'agreements', 'art', 'expenses', 'activity', 'pitches' ) as $name ) {
			$wpdb->query( 'UPDATE ' . Songpress_Install::table( $name ) . " SET song_id = 0 WHERE song_id IN ({$in})" ); // phpcs:ignore WordPress.DB
		}
		$wpdb->query( 'DELETE FROM ' . Songpress_Install::table( 'songs' ) . " WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB
		$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE family_id = %d', $family ) ); // phpcs:ignore WordPress.DB
		// Its registrations go with the last song. The family row stays, so a merge Undo or a backup can put the song back under it;
		// a new song that gets this number gets a row of its own (Songpress_Serial::fresh_family()).
		if ( 0 === $left ) {
			$wpdb->delete( Songpress_Install::table( 'registrations' ), array( 'family_id' => $family ) );
		}
		self::reset_lists();
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Deleted a work', trim( $song->serial . ' ' . $song->title ), array( 'songs' => count( $ids ) ) );
		}
		return count( $ids );
	}

	/** One-time: any work marked archived becomes active again. Returns how many were changed. */
	public static function unarchive_all() {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		return (int) $wpdb->query( "UPDATE {$t} SET archived_at = NULL WHERE archived_at IS NOT NULL" );
	}

	public static function count_archived() {
		if ( ! self::ARCHIVING ) {
			return 0;
		}
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE archived_at IS NOT NULL" );
	}

	/** Short text of who is credited, for comparing before and after a save and for the history. */
	private static function credit_signature( $credits ) {
		$parts = array();
		foreach ( $credits as $c ) {
			$parts[] = $c->role . ' ' . $c->name . ( null !== $c->share && '' !== (string) $c->share ? ' ' . rtrim( rtrim( number_format( (float) $c->share, 4, '.', '' ), '0' ), '.' ) . '%' : '' );
		}
		return mb_substr( implode( ', ', $parts ), 0, 480 );
	}

	/** When on, a writer with no account gets one (Viewer class) as the song is saved. The import turns it off and uses the batch button instead. */
	public static $auto_users = true;

	/** Credits as rows for replace_credits(). */
	private static function credit_rows( $credits ) {
		return array_map( function ( $c ) {
			return array( 'role' => $c->role, 'name' => $c->name, 'ipi' => $c->ipi, 'share' => null === $c->share ? '' : (string) $c->share, 'user_id' => (int) $c->user_id );
		}, array_values( (array) $credits ) );
	}

	/** Only the credits of these roles, or only the others. */
	private static function of_roles( $credits, array $roles, $in = true ) {
		return array_values( array_filter( (array) $credits, function ( $c ) use ( $roles, $in ) {
			return in_array( $c->role, $roles, true ) === $in;
		} ) );
	}

	/**
	 * Save the people on a song. Writers and publishers are one set for an original and its ordinary versions: changed on a version, they
	 * change on the original and the other versions too. A version's save that sends none of them leaves them as they are, unless $clear
	 * names them as shown and emptied.
	 */
	public static function replace_credits( $song_id, array $rows, array $clear = array() ) {
		global $wpdb;
		$old_cr = self::credits( $song_id );
		$rows   = Songpress_NotPeople::rows( $rows, $old_cr );
		if ( self::$auto_users && class_exists( 'Songpress_People' ) && Songpress_People::ready() ) {
			$rows = Songpress_People::link_rows( $rows );
		}
		$t      = Songpress_Install::table( 'credits' );
		$held   = self::hold( $song_id );
		$song   = self::get( (int) $song_id );
		$role   = function ( $r ) {
			return in_array( $r['role'] ?? '', Songpress_Fields::ROLES, true ) ? $r['role'] : 'writer';
		};
		$shared = self::follows( $song ) ? Songpress_Fields::shared_roles() : array();
		$sent   = $clear;
		foreach ( $rows as $r ) {
			if ( '' !== sanitize_text_field( $r['name'] ?? '' ) ) {
				$sent[] = $role( $r );
			}
		}
		$keep = array_merge( self::locked_roles( $song ), array_diff( $shared, $sent ) ); // the original's, or not sent
		if ( $keep ) {
			$rows = array_merge( self::credit_rows( self::of_roles( $old_cr, $keep ) ), array_values( array_filter( $rows, function ( $r ) use ( $keep, $role ) {
				return ! in_array( $role( $r ), $keep, true );
			} ) ) );
		}
		$before = self::credit_signature( $old_cr );
		self::remember( $song, 'c', '', $old_cr );
		unset( self::$credit_cache[ (int) $song_id ] );
		$wpdb->delete( $t, array( 'song_id' => (int) $song_id ) );
		foreach ( array_values( $rows ) as $pos => $r ) {
			$name = sanitize_text_field( $r['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$role = in_array( $r['role'] ?? '', array( 'writer', 'publisher', 'label', 'performer', 'producer' ), true ) ? $r['role'] : 'writer';
			$share = ( isset( $r['share'] ) && '' !== $r['share'] && is_numeric( $r['share'] ) ) ? (float) $r['share'] : null;
			$wpdb->insert( $t, array(
				'song_id'  => (int) $song_id,
				'role'     => $role,
				'name'     => $name,
				'ipi'      => sanitize_text_field( $r['ipi'] ?? '' ),
				'share'    => $share,
				'user_id'  => ! empty( $r['user_id'] ) ? absint( $r['user_id'] ) : null,
				'position' => $pos,
			) );
			if ( self::$auto_users && in_array( $role, array( 'publisher', 'label' ), true ) && class_exists( 'Songpress_Profiles' ) ) { // a company typed on a song joins the Publishers or Labels list, so it is offered next time
				Songpress_Profiles::upsert( $role, $name, array( 'ipi' => $r['ipi'] ?? '' ) );
			}
		}
		$after = self::credit_signature( self::credits( $song_id ) );
		if ( $after !== $before ) {
			Songpress_History::log( $song_id, 'people', array( 'after' => $after ) );
			if ( self::$auto_users && class_exists( 'Songpress_Uploads' ) ) { // a change of people or shares works the money out again at once (an import turns this off)
				$gone = self::unpaid( $old_cr, self::credits( $song_id ) );
				$n    = Songpress_Uploads::rebuild_song_people( (int) $song_id, false, array( 'distrokid', 'mlc', 'ascap', 'ccli' ), $gone ); // its releases follow when the shared credits are copied to them (sync_shared)
				if ( class_exists( 'Songpress_Audit' ) ) {
					Songpress_Audit::log( 'money', 'Worked out earnings again after a credit change', (string) ( self::get( (int) $song_id )->serial ?? $song_id ), array( 'quarter lines redone' => $n ) );
				}
			}
		}
		if ( $song && 0 !== (int) $song->version_no ) {
			self::mark_own( $song_id, self::roles_changed( $old_cr, self::credits( $song_id ), Songpress_Fields::ROLES ) );
		}
		if ( $held ) {
			self::pass_up( $song_id );
		}
	}

	/** The money sources that paid someone here before and have nobody to pay now: every performer (DistroKid) or every writer (the rest) was taken off. */
	private static function unpaid( $before, $after ) {
		$has = function ( $list, $role ) {
			foreach ( (array) $list as $c ) {
				if ( $role === $c->role && '' !== trim( (string) $c->name ) ) {
					return true;
				}
			}
			return false;
		};
		$out = array();
		foreach ( array( 'performer' => array( 'distrokid' ), 'writer' => array( 'mlc', 'ascap', 'ccli' ) ) as $role => $srcs ) {
			if ( $has( $before, $role ) && ! $has( $after, $role ) ) {
				$out = array_merge( $out, $srcs );
			}
		}
		return $out;
	}

	/** Which of these roles have other people, shares, IPI numbers or accounts now. */
	private static function roles_changed( $before, $after, array $roles ) {
		return array_values( array_filter( $roles, function ( $k ) use ( $before, $after ) {
			return self::role_ipis( $before, $k ) !== self::role_ipis( $after, $k );
		} ) );
	}

	/** An ordinary version in the middle of a save: its id, and what it shared before it. */
	private static $held = null;

	/**
	 * A save of an ordinary version starts. Whatever it changes of the set the version shares with its original is passed on once, by
	 * pass_up() at the end, compared with what the version held here. So a save made of several steps never takes the original's value
	 * from one step for something typed in the next. Returns false when there is nothing to hold, or a save that is under way holds it.
	 */
	public static function hold( $id ) {
		$song = self::get( (int) $id );
		if ( ( self::$held && self::$held['id'] === (int) $id ) || ! self::follows( $song ) ) {
			return false;
		}
		self::$held = array( 'id' => (int) $id, 'song' => $song, 'credits' => self::credits( (int) $id ), 'codes' => self::work_codes( (int) $id ) );
		return true;
	}

	/** The save is over: what it changed of the shared set goes to the original, and from there to the other versions. */
	public static function pass_up( $id ) {
		$was = self::$held;
		if ( ! $was || $was['id'] !== (int) $id ) {
			return;
		}
		self::$held = null;
		$song  = self::get( (int) $id );
		$set   = array();
		$codes = array();
		foreach ( Songpress_Fields::shared() as $f ) {
			if ( ! self::same_text( $was['song']->$f, $song->$f ) ) {
				$set[ $f ] = $song->$f;
			}
		}
		$now   = self::credits( (int) $id );
		$roles = self::roles_changed( $was['credits'], $now, Songpress_Fields::shared_roles() );
		$has   = self::work_codes( (int) $id );
		foreach ( self::kinds_changed( $was['codes'], $has ) as $kind ) {
			$codes[ $kind ] = $has[ $kind ] ?? array();
		}
		if ( ! $set && ! $roles && ! $codes ) {
			return;
		}
		$root = self::original_id( (int) $song->family_id );
		self::update( $root, $set ); // also when only people or numbers changed: a page left open on the original is out of date now
		if ( $roles ) {
			self::replace_credits( $root, array_merge( self::credit_rows( self::of_roles( $now, $roles ) ), self::credit_rows( self::of_roles( self::credits( $root ), $roles, false ) ) ) );
		}
		if ( $codes ) {
			self::set_work_codes( $root, $codes );
		}
		self::sync_shared( $root );
	}

	/** A version that has just come to a family takes what the family shares; what it had of its own there is noted in its history. */
	public static function join_family( $id ) {
		self::$held = null;
		$song = self::get( (int) $id );
		$root = $song && 0 !== (int) $song->version_no ? self::original_id( (int) $song->family_id ) : 0;
		if ( $root ) { // a Unique one only takes what it can't have of its own, such as the title, and what it has none of
			self::sync_shared( $root, (int) $song->id );
		}
		self::mark_own( (int) $id );
	}

	/**
	 * Which of the things that follow the original (Songpress_Fields) a version has of its own, kept in own_keys: fields, roles, and
	 * publishing numbers on a Unique version as k_iswc. Something is its own when it is filled in and not what the original has, and is
	 * from then on, even when the original later holds the same for a while. $only: just these were changed, the others stay as marked.
	 */
	public static function mark_own( $id, $only = null ) {
		global $wpdb;
		$song = self::get( (int) $id );
		if ( ! $song || ! isset( $song->own_keys ) || array() === $only ) {
			return;
		}
		$root = 0 !== (int) $song->version_no ? self::get( self::original_id( (int) $song->family_id ) ) : null;
		if ( ! $root && 0 !== (int) $song->version_no ) {
			return;
		}
		$own = array();
		if ( $root ) {
			$level = self::level( $song );
			foreach ( Songpress_Fields::follow( $level ) as $f ) {
				$own[ $f ] = '' !== trim( (string) $song->$f ) && ! self::same_text( $song->$f, $root->$f );
			}
			$mine = self::credits( (int) $song->id );
			$its  = self::credits( (int) $root->id );
			foreach ( Songpress_Fields::follow_roles( $level ) as $r ) {
				$own[ $r ] = '' !== self::role_signature( $mine, array( $r ) ) && self::role_signature( $mine, array( $r ) ) !== self::role_signature( $its, array( $r ) );
			}
			$mine = 'unique' === $level ? self::work_codes( (int) $song->id ) : array();
			$its  = self::work_codes( (int) $root->id );
			foreach ( $mine as $kind => $x ) {
				$own[ 'k_' . $kind ] = $x !== ( $its[ $kind ] ?? array() );
			}
		}
		$keys = array_keys( array_filter( $own ) );
		if ( null !== $only ) {
			$keys = array_merge( array_diff( self::own_keys( $song ), $only ), array_intersect( $keys, $only ) );
		}
		sort( $keys );
		$keys = implode( ',', $keys );
		if ( $keys !== (string) $song->own_keys ) {
			$wpdb->update( self::table_songs(), array( 'own_keys' => $keys ), array( 'id' => (int) $song->id ) );
		}
	}

	private static function own_keys( $song ) {
		return array_filter( explode( ',', (string) ( $song->own_keys ?? '' ) ) );
	}

	/**
	 * One-time catch-up for versions made before the sharing rules (0.43.0). A per-version field that is still identical to the
	 * original's was only a copy, so it is cleared; anything someone typed or changed in the version is kept. Labels are filled in
	 * from the original when the version has none. Status is left alone. Returns the number of versions changed.
	 */
	public static function apply_version_rules() {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$cr   = Songpress_Install::table( 'credits' );
		$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE version_no > 0" );
		$changed = 0;
		foreach ( (array) $rows as $v ) {
			$orig = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE family_id = %d AND version_no = 0", (int) $v->family_id ) );
			if ( ! $orig ) {
				continue;
			}
			$set = array();
			foreach ( Songpress_Fields::empty_at_start() as $f ) {
				if ( '' === (string) $orig->$f || '0' === (string) $orig->$f ) {
					continue;
				}
				if ( (string) $v->$f === (string) $orig->$f ) {
					$set[ $f ] = in_array( $f, array( 'audio_id', 'art_id' ), true ) ? 0 : '';
				}
			}
			if ( $set ) {
				$wpdb->update( $t, $set, array( 'id' => (int) $v->id ) );
			}
			$has = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cr} WHERE song_id = %d AND role = 'label'", (int) $v->id ) );
			if ( ! $has ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$cr} (song_id, role, name, ipi, share, user_id, position) SELECT %d, role, name, ipi, share, user_id, position FROM {$cr} WHERE song_id = %d AND role = 'label'", (int) $v->id, (int) $orig->id ) );
			}
			$changed += $set ? 1 : 0;
		}
		return $changed;
	}

	/** A version ticked Unique: its words, charts, writers, publishers and publishing numbers can be changed without changing the original's. */
	public static function is_unique( $song ) {
		return $song && 0 !== (int) $song->version_no && ! empty( $song->own_writers );
	}

	/**
	 * An ordinary version of an original work: it has the original's writers, publishers, words, charts and publishing numbers, and they
	 * are changed on all of them at once. A version left with no original has nothing to follow, so what is saved on it stays on it.
	 */
	public static function follows( $song ) {
		return $song && 0 !== (int) $song->version_no && ! self::is_unique( $song ) && self::original_id( (int) $song->family_id ) > 0;
	}

	/** 'standard' for an original work, 'version', or 'unique' for a version ticked Unique: the columns of Songpress_Fields. */
	public static function level( $song ) {
		return 0 === (int) $song->version_no ? 'standard' : ( self::is_unique( $song ) ? 'unique' : 'version' );
	}

	/** The fields that cannot be edited on this song. A version with no original work can edit what would be the original's. */
	public static function locked( $song ) {
		$level = $song ? self::level( $song ) : 'standard';
		return Songpress_Fields::closed( 'standard' !== $level && ! self::original_id( (int) $song->family_id ) ? 'standard' : $level );
	}

	/** The people this song has from its original work and cannot change. */
	public static function locked_roles( $song ) {
		$r = $song && 0 !== (int) $song->version_no ? Songpress_Fields::locked_roles( self::level( $song ) ) : array();
		return $r && self::original_id( (int) $song->family_id ) ? $r : array();
	}

	/**
	 * What to show greyed and not take from a save on this song: what a version only has from its original work and, for someone who can't
	 * edit the original, the set the two share as well. 'codes' stands for the publishing numbers and the registration ticks.
	 * Left out, $can_edit_original is asked for the signed-in person.
	 */
	public static function not_mine( $song, $can_edit_original = null ) {
		$root = $song && 0 !== (int) $song->version_no ? self::original_id( (int) $song->family_id ) : 0;
		if ( ! $root ) {
			return array();
		}
		if ( null === $can_edit_original ) {
			$can_edit_original = Songpress_Caps::can_edit_song( $root );
		}
		$out = array_merge( array_diff( self::locked( $song ), Songpress_Fields::closed( 'standard' ) ), self::locked_roles( $song ) );
		if ( ! $can_edit_original && self::follows( $song ) ) {
			$out = array_merge( $out, Songpress_Fields::shared(), Songpress_Fields::shared_roles(), array( 'codes' ) );
		}
		return $out;
	}

	private static $save_lock = '';

	/**
	 * One save at a time in a family: a version's save also changes its original and the other versions, so two at once could undo half of
	 * each other. Take it before reading what the save is compared with, and let it go when done. False when another save is still running.
	 */
	public static function lock_family( $song_id ) {
		global $wpdb;
		$song = self::get( (int) $song_id );
		if ( ! $song ) {
			return true;
		}
		$name = 'songpress_save_' . $wpdb->prefix . (int) $song->family_id;
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) );
		if ( null !== $got && 1 !== (int) $got ) { // null: this database has no locks, and the revision check has to do
			return false;
		}
		self::$save_lock = $name;
		return true;
	}

	public static function unlock_family() {
		global $wpdb;
		if ( '' !== self::$save_lock ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::$save_lock ) );
			self::$save_lock = '';
		}
	}

	/** The original work (version 0) of a family, or 0. */
	public static function original_id( $family_id ) {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no = 0 LIMIT 1", (int) $family_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Give a version what is its original's (Songpress_Fields), where the original has any. */
	private static function follow_original( $id ) {
		$song = self::get( (int) $id );
		if ( self::follows( $song ) ) {
			self::sync_shared( self::original_id( (int) $song->family_id ), (int) $song->id );
		}
	}

	/** Two texts are the same once line endings and the space at either end are set aside. */
	private static function same_text( $a, $b ) {
		return trim( str_replace( "\r\n", "\n", (string) $a ) ) === trim( str_replace( "\r\n", "\n", (string) $b ) );
	}

	/** The older name for set_unique(). */
	public static function set_own_writers( $id, $on ) {
		return self::set_unique( $id, $on );
	}

	/**
	 * Tick or untick Unique on a version. Ticked, nothing changes yet: each thing it shares with the original goes on following until it is
	 * changed on this version, and is its own from then on. Unticked, it takes the original's words, charts, writers, publishers and
	 * publishing numbers again (what it had of its own is kept in its history, words in the lyric history). Where the original has none,
	 * it keeps what it has. This is the only place that makes a version unique.
	 */
	public static function set_unique( $id, $on ) {
		global $wpdb;
		$song = self::get( (int) $id );
		if ( ! $song || 0 === (int) $song->version_no ) {
			return false;
		}
		$t = Songpress_Install::table( 'songs' );
		if ( (bool) $on === self::is_unique( $song ) ) {
			return true;
		}
		$wpdb->update( $t, array( 'own_writers' => $on ? 1 : 0 ), array( 'id' => (int) $song->id ) );
		// The editor page that was open shows the fields greyed or not; a save from it after this is turned away as out of date.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET revision = revision + 1 WHERE id = %d", (int) $song->id ) ); // phpcs:ignore WordPress.DB
		Songpress_History::log( (int) $song->id, $on ? 'unique_on' : 'unique_off' );
		if ( ! $on ) { // it takes the original work's shared details again
			self::follow_original( (int) $song->id );
		}
		self::mark_own( (int) $song->id );
		return true;
	}

	/**
	 * One-time catch-up for the Unique tick (0.72.320), a batch at a time: a version that already matches its original in everything
	 * but blanks takes what is the original's (Songpress_Fields). A version with something different of
	 * its own is left as it is. Nothing is ticked Unique here (it was before 0.72.348): only the tick does that. Returns true once
	 * every version has been looked at.
	 */
	public static function unique_batch( $limit = 100 ) {
		global $wpdb;
		$st = get_option( 'songpress_unique_marked', array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && class_exists( 'Songpress_Backup' ) ) {
			$st['backup'] = (string) Songpress_Backup::snapshot( 'before versions followed their originals' );
			$st['backup'] = '' === $st['backup'] ? '-' : $st['backup'];
			update_option( 'songpress_unique_marked', $st, false );
		}
		$t     = Songpress_Install::table( 'songs' );
		$after = (int) ( $st['after'] ?? 0 );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE version_no > 0 AND id > %d ORDER BY id LIMIT %d", $after, (int) $limit ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $v ) {
			$after = (int) $v->id;
			$root  = self::follows( $v ) ? self::get( self::original_id( (int) $v->family_id ) ) : null;
			if ( $root && ! self::differs( $v, $root ) ) {
				self::sync_shared( (int) $root->id, (int) $v->id );
			}
		}
		$st['after'] = $after;
		if ( count( (array) $rows ) < (int) $limit ) {
			$st['done'] = 1;
		}
		update_option( 'songpress_unique_marked', $st, false );
		return ! empty( $st['done'] );
	}

	/** Families that have versions but no original work (NNNN), by family id. */
	public static function rootless_families( $after = 0, $limit = 100 ) {
		global $wpdb;
		$t = self::table_songs();
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT family_id FROM {$t} WHERE family_id > %d GROUP BY family_id HAVING MIN(version_no) > 0 ORDER BY family_id LIMIT %d", (int) $after, (int) $limit ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Adam (2026-12-27): a family with no original work gets one. The lowest-numbered version without an ISRC becomes the original
	 * itself: same row, so its share link, people, audio, cover, release details, money and history stay on it. When every version
	 * has an ISRC, the lowest-numbered one is copied instead: the copy is the original, with the song on it and nothing of the
	 * release, and the version stays as it is. An ISRC on a version's store lines counts, typed on the version or not.
	 * Returns array( original's id, its serial, the version's serial, 'moved' or 'copied' ), or a WP_Error.
	 */
	public static function make_root( $family_id ) {
		global $wpdb;
		$t    = self::table_songs();
		$fid  = (int) $family_id;
		$no   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT family_no FROM ' . Songpress_Install::table( 'families' ) . ' WHERE id = %d', $fid ) ); // phpcs:ignore WordPress.DB
		$lock = 'songpress_serial_' . $wpdb->prefix;
		if ( $no < 1 ) {
			return new WP_Error( 'songpress_family', __( 'Its serial number has no family record.', 'songpress' ) );
		}
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'songpress_lock', __( 'Another save is in progress. Try again in a moment.', 'songpress' ) );
		}
		$serial = Songpress_Serial::format( $no, 0 );
		try {
			$vers = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE family_id = %d ORDER BY version_no", $fid ) ); // phpcs:ignore WordPress.DB
			if ( ! $vers || 0 === (int) $vers[0]->version_no ) {
				return new WP_Error( 'songpress_has_root', __( 'It already has an original work.', 'songpress' ) );
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE serial = %s", $serial ) ) ) { // phpcs:ignore WordPress.DB
				return new WP_Error( 'songpress_serial', sprintf( /* translators: %s: serial number */ __( '%s is already taken.', 'songpress' ), $serial ) );
			}
			$coded = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT i.song_id FROM ' . Songpress_Install::table( 'identifiers' ) . " i JOIN {$t} s ON s.id = i.song_id WHERE s.family_id = %d AND i.kind = 'isrc' AND TRIM(i.value) <> ''"
				. ' UNION SELECT l.song_id FROM ' . Songpress_Install::table( 'stats' ) . " l JOIN {$t} s ON s.id = l.song_id WHERE s.family_id = %d AND TRIM(l.isrc) <> ''", $fid, $fid ) ) ); // phpcs:ignore WordPress.DB
			$plain = array_values( array_filter( $vers, function ( $v ) use ( $coded ) {
				return ! in_array( (int) $v->id, $coded, true );
			} ) );
			$from  = $plain ? $plain[0] : $vers[0];
			$title = '' !== trim( (string) $from->title ) ? (string) $from->title : (string) $from->release_title;
			// All of one work or none of it: a request that dies halfway must not leave an original without its writers.
			$wpdb->query( 'BEGIN' );
			if ( $plain ) {
				$id = (int) $from->id;
				$ok = false !== $wpdb->update( $t, array(
					'version_no'  => 0,
					'serial'      => $serial,
					'title'       => $title,
					'status'      => 'released' === $from->status ? 'finished' : $from->status, // a work cannot be marked Released; its releases are versions
					'own_writers' => 0,
					'revision'    => (int) $from->revision + 1, // an editor page still open on the version is turned away as out of date
				), array( 'id' => $id ) );
			} else {
				$row   = array();
				$blank = array_merge( Songpress_Fields::empty_at_start(), Songpress_Fields::copied() ); // the status, type, cover and recording are the release's
				foreach ( self::FIELDS as $f ) {
					$row[ $f ] = in_array( $f, $blank, true ) ? ( in_array( $f, array( 'audio_id', 'art_id' ), true ) ? 0 : '' ) : $from->$f;
				}
				$now = current_time( 'mysql', true );
				$ok  = (bool) $wpdb->insert( $t, array_merge( $row, array(
					'family_id'   => $fid,
					'version_no'  => 0,
					'rollup'      => 1, // no release of its own: its income is the total of its versions
					'serial'      => $serial,
					'title'       => $title,
					'status'      => 'finished',
					'owner_id'    => (int) $from->owner_id,
					'share_token' => self::new_token(),
					'created_at'  => $now,
					'updated_at'  => $now,
				) ) );
				$id  = $ok ? (int) $wpdb->insert_id : 0;
				if ( $ok ) {
					self::copy_children( (int) $from->id, $id, array( 'writer', 'publisher', 'label' ) ); // the band stays with the release
				}
			}
			if ( ! $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'songpress_db', __( 'The song could not be saved.', 'songpress' ) );
			}
			if ( $plain ) {
				Songpress_History::log( $id, 'version_to_original', array( 'from' => $from->serial, 'serial' => $serial ) );
			} else {
				Songpress_History::log( $id, 'original_made', array( 'from' => $from->serial ) );
				Songpress_History::log( (int) $from->id, 'original_copied', array( 'serial' => $serial ) );
			}
			$wpdb->query( 'COMMIT' );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		self::reset_lists();
		self::mark_own( $id );
		return array( $id, $serial, (string) $from->serial, $plain ? 'moved' : 'copied' );
	}

	/**
	 * One-time catch-up (0.72.345), a batch at a time: every family of versions with no original work gets one (make_root()).
	 * A backup is taken first; if it cannot be written nothing is changed, Health says so, and it is tried again an hour later.
	 * What was done to which work is kept in the option, for the Health screen. Returns true when it is finished.
	 */
	public static function roots_batch( $limit = 100 ) {
		$st = get_option( 'songpress_roots_made', array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && (int) ( $st['tried'] ?? 0 ) > time() - HOUR_IN_SECONDS ) {
			return false;
		}
		$fams = self::rootless_families( (int) ( $st['last'] ?? 0 ), $limit );
		if ( $fams && empty( $st['backup'] ) ) {
			$st['backup'] = (string) Songpress_Backup::snapshot( 'before missing originals' );
			$st['tried']  = time();
			update_option( 'songpress_roots_made', $st, false );
			if ( '' === $st['backup'] ) {
				Songpress_Health::note( __( 'Versions without an original work were left as they are, because the backup that comes first could not be written. SongPress tries again in an hour.', 'songpress' ), 'roots_batch', 'warning' );
				return false;
			}
		}
		foreach ( $fams as $fam ) {
			$r = self::make_root( $fam );
			if ( is_wp_error( $r ) && 'songpress_lock' === $r->get_error_code() ) {
				return false; // somebody is saving: carry on from here on the next request
			}
			if ( is_wp_error( $r ) ) {
				$st['skipped'][] = array( (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT serial FROM ' . self::table_songs() . ' WHERE family_id = %d ORDER BY version_no LIMIT 1', $fam ) ), $r->get_error_message() ); // phpcs:ignore WordPress.DB
			} else {
				$st['made'][] = $r;
			}
			$st['last'] = $fam;
			update_option( 'songpress_roots_made', $st, false );
		}
		if ( count( $fams ) < $limit ) {
			$st['done'] = gmdate( 'Y-m-d H:i:s' );
			update_option( 'songpress_roots_made', $st, false );
			if ( ! empty( $st['made'] ) ) {
				$n = array_count_values( array_column( $st['made'], 3 ) );
				Songpress_Audit::log( 'songs', 'Gave every version an original work', '', array( 'versions that became the original' => (int) ( $n['moved'] ?? 0 ), 'originals copied from a version' => (int) ( $n['copied'] ?? 0 ), 'skipped' => count( $st['skipped'] ?? array() ), 'backup' => $st['backup'] ) );
			}
		}
		return ! empty( $st['done'] );
	}

	/** The Health screen's list of what roots_batch() did, work by work. Empty when it changed nothing. */
	public static function roots_html() {
		$st   = get_option( 'songpress_roots_made', array() );
		$made = (array) ( $st['made'] ?? array() );
		$skip = (array) ( $st['skipped'] ?? array() );
		if ( ! $made && ! $skip ) {
			return '';
		}
		$n = array_count_values( array_column( $made, 3 ) );
		$o = '<h3>' . esc_html__( 'Original works that were missing', 'songpress' ) . '</h3><p class="spe-help">' . esc_html( sprintf( /* translators: 1: count, 2: count, 3: file name */ __( 'Versions that became the original work: %1$d. Original works copied from a version with an ISRC: %2$d. Backup taken first: %3$s', 'songpress' ), (int) ( $n['moved'] ?? 0 ), (int) ( $n['copied'] ?? 0 ), (string) ( $st['backup'] ?? '' ) ) ) . '</p>';
		if ( $made ) {
			$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: %d: count */ __( 'Works changed: %d', 'songpress' ), count( $made ) ) ) . '</summary><ul class="spa-list">';
			foreach ( $made as $m ) {
				$o .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $m[0] ) ) . '"><b>' . esc_html( $m[1] ) . '</b></a> ' . esc_html( sprintf( 'moved' === $m[3] ? /* translators: %s: serial number */ __( 'was version %s', 'songpress' ) : /* translators: %s: serial number */ __( 'copied from %s', 'songpress' ), $m[2] ) ) . '</li>';
			}
			$o .= '</ul></details>';
		}
		if ( $skip ) {
			$o .= '<h4>' . esc_html__( 'Still without an original work (fix by hand)', 'songpress' ) . '</h4><ul class="spa-list">';
			foreach ( $skip as $s ) {
				$o .= '<li><b>' . esc_html( $s[0] ) . '</b> ' . esc_html( $s[1] ) . '</li>';
			}
			$o .= '</ul>';
		}
		return $o;
	}

	/** Does a version have something of its own where it would have the original's? Blanks do not count. */
	private static function differs( $v, $root ) {
		foreach ( Songpress_Fields::same( 'version' ) as $f ) {
			if ( '' !== trim( (string) $v->$f ) && ! self::same_text( $v->$f, $root->$f ) ) {
				return true;
			}
		}
		$roles = Songpress_Fields::same_roles( 'version' );
		$mine  = self::role_signature( self::credits( (int) $v->id ), $roles );
		return '' !== $mine && $mine !== self::role_signature( self::credits( (int) $root->id ), $roles );
	}

	/** credit_signature() of only these roles. */
	private static function role_signature( $credits, array $roles ) {
		return self::credit_signature( self::of_roles( $credits, $roles ) );
	}

	/** The people of one role with everything typed on them, IPI numbers and accounts too, to tell whether a save changed any. */
	private static function role_ipis( $credits, $role ) {
		$o = array();
		foreach ( self::of_roles( $credits, array( $role ) ) as $c ) {
			$o[] = $c->name . '|' . ( null === $c->share || '' === (string) $c->share ? '' : (float) $c->share ) . '|' . $c->ipi . '|' . (int) $c->user_id;
		}
		return implode( "\n", $o );
	}

	/** "Ann 100%, Bo 5%" for one role, for a version's history. */
	private static function role_text( $credits, $role ) {
		$o = array();
		foreach ( self::of_roles( $credits, array( $role ) ) as $c ) {
			$share = null === $c->share || '' === (string) $c->share ? '' : ' ' . (float) $c->share . '%';
			$o[]   = $c->name . $share . ( '' !== (string) $c->ipi ? ' (IPI ' . $c->ipi . ')' : '' );
		}
		return implode( ', ', $o );
	}

	/** A version that is out, or on its way out: a release date, a Released status or stage, or an ISRC. Only these get covers. */
	public static function is_released( $v ) {
		global $wpdb;
		if ( ! $v || 0 === (int) ( $v->version_no ?? 0 ) ) {
			return false;
		}
		if ( '' !== trim( (string) ( $v->release_date ?? '' ) ) || 'released' === strtolower( (string) ( $v->status ?? '' ) ) || 'released' === strtolower( trim( (string) ( $v->stage ?? '' ) ) ) ) {
			return true;
		}
		$it = Songpress_Install::table( 'identifiers' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$it} WHERE song_id = %d AND kind = 'isrc' AND TRIM(value) <> '' LIMIT 1", (int) $v->id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Covers are no longer borrowed (0.72.283). A released version that had none of its own was showing its original work's
	 * cover (an earlier clean-up blanked the copy it had), so it gets that cover saved on it, once. Unreleased versions get none.
	 */
	public static function give_releases_covers() {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		$n = 0;
		foreach ( (array) $wpdb->get_results( "SELECT v.*, o.art_id AS o_art_id, o.art_url AS o_art_url FROM {$t} v JOIN {$t} o ON o.family_id = v.family_id AND o.version_no = 0 WHERE v.version_no > 0 AND (v.art_id IS NULL OR v.art_id = 0) AND (v.art_url IS NULL OR v.art_url = '') AND ((o.art_id IS NOT NULL AND o.art_id > 0) OR (o.art_url IS NOT NULL AND o.art_url <> ''))" ) as $v ) { // phpcs:ignore WordPress.DB
			if ( self::is_released( $v ) ) {
				$wpdb->update( $t, array( 'art_id' => (int) $v->o_art_id, 'art_url' => (string) $v->o_art_url ), array( 'id' => (int) $v->id ) );
				++$n;
			}
		}
		return $n;
	}

	/** What an original work can still hold from a release (old catalogs put it there): the fields, the cover, the release numbers and links. */
	const HELD_RELEASE_FIELDS = array( 'artist', 'album', 'release_title', 'release_date', 'scheduled_at', 'production_date', 'format', 'version_deal', 'version_pubs', 'rec_owner', 'license_info', 'license_end' );

	/** The release fields $to lacks and $from has. A license's end date only goes with that license, never onto another one. */
	private static function release_gaps( $from, $to ) {
		$set = array();
		foreach ( self::HELD_RELEASE_FIELDS as $f ) {
			if ( '' === trim( (string) $to->$f ) && '' !== trim( (string) $from->$f ) ) {
				$set[ $f ] = (string) $from->$f;
			}
		}
		if ( '' !== trim( (string) $to->license_info ) && trim( (string) $to->license_info ) !== trim( (string) $from->license_info ) ) {
			unset( $set['license_end'] );
		}
		if ( '' !== (string) $to->license_end && '' !== (string) $from->license_end && (string) $to->license_end !== (string) $from->license_end ) {
			unset( $set['license_info'] );
		}
		return $set;
	}

	/**
	 * The release information an original work (NNNN) still holds, as label => value lines, for the editor to list.
	 * Empty for a version, or for an original that holds none.
	 */
	public static function held_release( $song ) {
		if ( ! $song || 0 !== (int) $song->version_no ) {
			return array();
		}
		$labels = array( 'artist' => __( 'Artist', 'songpress' ), 'album' => __( 'Album', 'songpress' ), 'release_title' => __( 'Release title', 'songpress' ), 'release_date' => __( 'Release date', 'songpress' ), 'scheduled_at' => __( 'Scheduled', 'songpress' ), 'production_date' => __( 'Produced on', 'songpress' ), 'format' => __( 'Format', 'songpress' ) ) + Songpress_VersionInfo::labels();
		$out    = array();
		foreach ( self::HELD_RELEASE_FIELDS as $f ) {
			if ( '' !== trim( (string) ( $song->$f ?? '' ) ) ) {
				$out[ $labels[ $f ] ] = Songpress_VersionInfo::text( $f, $song->$f );
			}
		}
		if ( ! empty( $song->art_id ) || '' !== trim( (string) ( $song->art_url ?? '' ) ) ) {
			$out[ __( 'Cover art', 'songpress' ) ] = __( 'yes', 'songpress' );
		}
		foreach ( self::identifiers( (int) $song->id ) as $c ) {
			if ( in_array( strtolower( (string) $c->kind ), self::RELEASE_IDENTIFIERS, true ) && '' !== trim( (string) $c->value ) ) {
				$out[ strtoupper( (string) $c->kind ) . ( isset( $out[ strtoupper( (string) $c->kind ) ] ) ? ' ' . $c->value : '' ) ] = (string) $c->value;
			}
		}
		$n = count( self::links( (int) $song->id ) );
		if ( $n ) {
			$out[ __( 'Links', 'songpress' ) ] = (string) $n;
		}
		global $wpdb;
		$money = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . Songpress_Install::table( 'earnings' ) . ' WHERE song_id = %d AND src = \'distrokid\'', (int) $song->id ) ); // phpcs:ignore WordPress.DB
		if ( null !== $money ) {
			$out[ __( 'Sales earnings', 'songpress' ) ] = '$' . number_format( (float) $money, 2 );
		}
		return $out;
	}

	/**
	 * Move a work's sales money (DistroKid earnings, people's shares of it, store figures) onto another work; with $sales false,
	 * its songwriter royalties (every other source) instead. A quarter and source the other work already has are added together.
	 * Returns a short line for the history.
	 */
	public static function move_money( $from, $to, $sales = true ) {
		global $wpdb;
		$et  = Songpress_Install::table( 'earnings' );
		$sum = 0.0;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, quarter, src, amount FROM {$et} WHERE song_id = %d AND src " . ( $sales ? '=' : '<>' ) . " 'distrokid'", (int) $from ) ) as $r ) { // phpcs:ignore WordPress.DB
			$sum  += (float) $r->amount;
			$there = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$et} WHERE song_id = %d AND quarter = %s AND src = %s", (int) $to, $r->quarter, $r->src ) ); // phpcs:ignore WordPress.DB
			if ( $there ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$et} SET amount = amount + %s WHERE id = %d", (string) $r->amount, $there ) ); // phpcs:ignore WordPress.DB
				$wpdb->delete( $et, array( 'id' => (int) $r->id ) );
			} else {
				$wpdb->update( $et, array( 'song_id' => (int) $to ), array( 'id' => (int) $r->id ) );
			}
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Songpress_Install::table( 'person_earnings' ) . " SET song_id = %d WHERE song_id = %d AND src " . ( $sales ? '=' : '<>' ) . " 'distrokid'", (int) $to, (int) $from ) ); // phpcs:ignore WordPress.DB
		if ( $sales ) { // store figures are DistroKid's
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Songpress_Install::table( 'stats' ) . ' SET song_id = %d WHERE song_id = %d', (int) $to, (int) $from ) ); // phpcs:ignore WordPress.DB
		}
		$row = self::get( (int) $to );
		return ( $row ? $row->serial : '#' . (int) $to ) . ': ' . sprintf( /* translators: %s: amount */ __( 'earnings %s', 'songpress' ), number_format( $sum, 2 ) );
	}

	/** Originals that still hold release information or money of their own (the whole catalog is cleaned in batches). */
	public static function roots_holding_release( $after = 0, $limit = 100 ) {
		global $wpdb;
		$t  = Songpress_Install::table( 'songs' );
		$it = Songpress_Install::table( 'identifiers' );
		$lt = Songpress_Install::table( 'links' );
		$et = Songpress_Install::table( 'earnings' );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT s.id FROM {$t} s WHERE s.version_no = 0 AND s.rollup = 0 AND s.id > %d AND ("
			. "s.artist <> '' OR s.album <> '' OR s.release_title <> '' OR s.release_date <> '' OR s.scheduled_at <> '' OR s.production_date <> '' OR s.format <> '' OR COALESCE(s.art_id, 0) > 0 OR COALESCE(s.art_url, '') <> ''"
			. " OR EXISTS (SELECT 1 FROM {$it} i WHERE i.song_id = s.id AND i.kind IN ('isrc','upc','distrokid') AND TRIM(i.value) <> '')"
			. " OR EXISTS (SELECT 1 FROM {$lt} l WHERE l.song_id = s.id)"
			. " OR EXISTS (SELECT 1 FROM {$et} e WHERE e.song_id = s.id AND e.src = 'distrokid')"
			. ') ORDER BY s.id ASC LIMIT %d', (int) $after, (int) $limit ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Adam (2026-12-15): take release information and money off every original in the catalog. Runs once, in batches across
	 * requests so a big catalog never times out; a backup is taken first. Progress and totals are kept in an option.
	 * Returns true when it is finished.
	 */
	public static function release_out_batch( $limit = 60 ) {
		$st = get_option( 'songpress_roots_out', array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && class_exists( 'Songpress_Backup' ) ) {
			$st['backup'] = (string) Songpress_Backup::snapshot( 'before release info moved off originals' );
			$st['backup'] = '' === $st['backup'] ? '-' : $st['backup'];
			update_option( 'songpress_roots_out', $st, false );
		}
		$ids = self::roots_holding_release( (int) ( $st['last'] ?? 0 ), $limit );
		foreach ( $ids as $id ) {
			$before = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'songs' ) );
			$r      = self::clear_release( $id, 0 );
			$st['last']    = $id;
			$st['cleared'] = (int) ( $st['cleared'] ?? 0 ) + ( is_wp_error( $r ) ? 0 : 1 );
			$st['made']    = (int) ( $st['made'] ?? 0 ) + max( 0, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'songs' ) ) - $before );
			update_option( 'songpress_roots_out', $st, false );
		}
		if ( count( $ids ) < $limit ) {
			$st['done'] = gmdate( 'Y-m-d H:i:s' );
			update_option( 'songpress_roots_out', $st, false );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'songs', 'Moved release info off all original works', '', array( 'originals cleared' => (int) ( $st['cleared'] ?? 0 ), 'new versions' => (int) ( $st['made'] ?? 0 ), 'backup' => $st['backup'] ?? '' ) );
			}
			return true;
		}
		return false;
	}

	/**
	 * Merge one version into another version of the same song: its money (all sources), store figures, codes and links
	 * move over (a code or link the other already has is not doubled), release fields and cover the other lacks are
	 * filled, and this version is deleted. Both keep a history line. Returns the target's id, or a WP_Error.
	 */
	public static function merge_into( $from, $to ) {
		global $wpdb;
		$v  = self::get( (int) $from );
		$tg = self::get( (int) $to );
		if ( ! $v || ! $tg || (int) $v->id === (int) $tg->id || (int) $v->family_id !== (int) $tg->family_id || 0 === (int) $v->version_no || 0 === (int) $tg->version_no ) {
			return new WP_Error( 'songpress_merge', __( 'A version can only be merged into another version of the same song.', 'songpress' ) );
		}
		$t      = Songpress_Install::table( 'songs' );
		$it     = Songpress_Install::table( 'identifiers' );
		$lt     = Songpress_Install::table( 'links' );
		$target = (int) $tg->id;
		$to     = $tg;
		$root   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no = 0", (int) $v->family_id ) ); // phpcs:ignore WordPress.DB
		$to = self::get( $target );
		self::move_money( (int) $v->id, $target, true );
		self::move_money( (int) $v->id, $target, false );
		$have = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, value FROM {$it} WHERE song_id = %d", $target ) ) as $x ) { // phpcs:ignore WordPress.DB
			$have[ $x->kind . '|' . strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $x->value ) ) ] = true;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, kind, value FROM {$it} WHERE song_id = %d", (int) $v->id ) ) as $x ) { // phpcs:ignore WordPress.DB
			if ( ! isset( $have[ $x->kind . '|' . strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $x->value ) ) ] ) ) {
				$wpdb->update( $it, array( 'song_id' => $target ), array( 'id' => (int) $x->id ) );
			}
		}
		$urls = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT url FROM {$lt} WHERE song_id = %d", $target ) ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url FROM {$lt} WHERE song_id = %d", (int) $v->id ) ) as $x ) { // phpcs:ignore WordPress.DB
			if ( ! isset( $urls[ $x->url ] ) ) {
				$wpdb->update( $lt, array( 'song_id' => $target ), array( 'id' => (int) $x->id ) );
			}
		}
		$set = self::release_gaps( $v, $to );
		if ( empty( $to->art_id ) && '' === trim( (string) $to->art_url ) && ( ! empty( $v->art_id ) || '' !== trim( (string) $v->art_url ) ) ) {
			$set['art_id']  = (int) $v->art_id;
			$set['art_url'] = (string) $v->art_url;
		}
		if ( $set ) {
			$wpdb->update( $t, $set, array( 'id' => $target ) );
			if ( isset( $set['release_title'] ) && class_exists( 'Songpress_OtherTitles' ) ) {
				Songpress_OtherTitles::queue( $target );
			}
		}
		Songpress_History::log( $target, 'release_merged', array( 'from' => $v->serial, 'filled' => array_keys( $set ) ) );
		Songpress_History::log( $root ? $root : $target, 'release_version_removed', array( 'serial' => $v->serial, 'merged_into' => $to->serial, 'album' => $v->album, 'release_date' => $v->release_date ) );
		self::delete( (int) $v->id );
		return $target;
	}

	/**
	 * Leftover versions (Adam, 2026-12-15, 0013-02): a version with money but no ISRC, no store lines, no audio and never
	 * edited, in a song where exactly one other version is a release (holds an ISRC or has store lines), is merged into
	 * that release. Returns how many were merged. Backup first.
	 */
	public static function merge_leftovers() {
		global $wpdb;
		$t  = Songpress_Install::table( 'songs' );
		$it = Songpress_Install::table( 'identifiers' );
		$st = Songpress_Install::table( 'stats' );
		$e  = Songpress_Install::table( 'earnings' );
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT s.id FROM {$t} s WHERE s.version_no > 0 AND s.revision = 0 AND (s.audio_id IS NULL OR s.audio_id = 0) AND (s.audio_url IS NULL OR s.audio_url = '') AND EXISTS (SELECT 1 FROM {$e} x WHERE x.song_id = s.id) AND NOT EXISTS (SELECT 1 FROM {$it} i WHERE i.song_id = s.id AND i.kind = 'isrc' AND TRIM(i.value) <> '') AND NOT EXISTS (SELECT 1 FROM {$st} y WHERE y.song_id = s.id)" ) ); // phpcs:ignore WordPress.DB
		if ( ! $ids ) {
			return 0;
		}
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before leftover versions were merged' );
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$v = self::get( $id );
			if ( ! $v ) {
				continue;
			}
			$rel = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT s.id FROM {$t} s WHERE s.family_id = %d AND s.version_no > 0 AND s.id <> %d AND ( EXISTS (SELECT 1 FROM {$it} i WHERE i.song_id = s.id AND i.kind = 'isrc' AND TRIM(i.value) <> '') OR EXISTS (SELECT 1 FROM {$st} y WHERE y.song_id = s.id) )", (int) $v->family_id, $id ) ) ); // phpcs:ignore WordPress.DB
			if ( 1 === count( $rel ) && ! is_wp_error( self::merge_into( $id, $rel[0] ) ) ) {
				++$n;
			}
		}
		if ( $n && class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Merged leftover versions', '', array( 'merged' => $n ) );
		}
		return $n;
	}

	/**
	 * Merge the duplicates 0.72.285 made (Adam, 2026-12-15: "Merge them, catalog-wide"). It made a new version for an
	 * original's ISRC when no work had that ISRC entered, but a version of the song can already be that release: its
	 * DistroKid lines carry the same ISRC (0013-02 and 0013-01). The made version is merged into that one: its money,
	 * store figures, codes and links move over, release fields it lacks are filled, and the made version is deleted.
	 * Runs in batches, backup first.
	 */
	public static function merge_made_dupes_batch( $limit = 100 ) {
		global $wpdb;
		$st = get_option( 'songpress_roots_dupes', array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && class_exists( 'Songpress_Backup' ) ) {
			$st['backup'] = (string) Songpress_Backup::snapshot( 'before duplicate release versions were merged' );
			$st['backup'] = '' === $st['backup'] ? '-' : $st['backup'];
			update_option( 'songpress_roots_dupes', $st, false );
		}
		$t    = Songpress_Install::table( 'songs' );
		$it   = Songpress_Install::table( 'identifiers' );
		$lt   = Songpress_Install::table( 'links' );
		$stt  = Songpress_Install::table( 'stats' );
		$h    = Songpress_Install::table( 'history' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, song_id, detail FROM {$h} WHERE action = 'release_removed' AND id > %d ORDER BY id ASC LIMIT %d", (int) ( $st['last'] ?? 0 ), (int) $limit ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$st['last'] = (int) $r->id;
			$d          = json_decode( (string) $r->detail, true );
			$root       = self::get( (int) $r->song_id );
			if ( ! $root || ! is_array( $d ) ) {
				continue;
			}
			$made = (string) ( $d['made'] ?? '' );
			foreach ( (array) ( $d['moved'] ?? array() ) as $m ) {
				if ( '' === $made && preg_match( '/^(\d{4,}-\d{2,}): new version for the release/', (string) $m, $mm ) ) {
					$made = $mm[1];
				}
			}
			if ( '' === $made ) {
				continue;
			}
			$v = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE serial = %s AND family_id = %d AND version_no > 0", $made, (int) $root->family_id ) ); // phpcs:ignore WordPress.DB
			if ( ! $v || '' !== trim( (string) $v->audio_url ) || ! empty( $v->audio_id ) ) {
				continue; // gone already, or someone has put a recording on it since: leave it
			}
			$codes = array_values( array_filter( array_map( function ( $x ) {
				return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $x ) );
			}, (array) $wpdb->get_col( $wpdb->prepare( "SELECT value FROM {$it} WHERE song_id = %d AND kind = 'isrc'", (int) $v->id ) ) ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $codes ) {
				continue;
			}
			$in     = implode( ',', array_map( function ( $c ) use ( $wpdb ) {
				return $wpdb->prepare( '%s', $c );
			}, $codes ) );
			$target = (int) $wpdb->get_var( $wpdb->prepare( "SELECT s.id FROM {$t} s WHERE s.family_id = %d AND s.version_no > 0 AND s.id <> %d AND ( EXISTS (SELECT 1 FROM {$stt} x WHERE x.song_id = s.id AND UPPER(REPLACE(REPLACE(x.isrc, '-', ''), ' ', '')) IN ({$in})) OR EXISTS (SELECT 1 FROM {$it} i WHERE i.song_id = s.id AND i.kind = 'isrc' AND UPPER(REPLACE(REPLACE(i.value, '-', ''), ' ', '')) IN ({$in})) ) ORDER BY s.version_no ASC LIMIT 1", (int) $root->family_id, (int) $v->id ) ); // phpcs:ignore WordPress.DB
			if ( ! $target ) {
				continue; // no other version is this release: the made version is the only home for it
			}
			self::merge_into( (int) $v->id, $target );
			$st['merged'] = (int) ( $st['merged'] ?? 0 ) + 1;
		}
		if ( count( $rows ) < $limit ) {
			$st['done'] = gmdate( 'Y-m-d H:i:s' );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'songs', 'Merged duplicate release versions', '', array( 'merged' => (int) ( $st['merged'] ?? 0 ) ) );
			}
		}
		update_option( 'songpress_roots_dupes', $st, false );
		return ! empty( $st['done'] );
	}

	/**
	 * Repair for 0.72.285 (Adam, 2026-12-15): it moved songwriter royalties (MLC, ASCAP, BMI, CCLI) off originals as if they were
	 * a release's money, and made a version for money alone. Those royalties go back to the original; a version it made that is
	 * left with no ISRC, no money and no edits is removed (what it held is in the original's history). Runs in batches.
	 */
	public static function repair_publishing_batch( $limit = 100 ) {
		global $wpdb;
		$st = get_option( 'songpress_roots_fix', array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && class_exists( 'Songpress_Backup' ) ) {
			$st['backup'] = (string) Songpress_Backup::snapshot( 'before songwriter royalties went back to originals' );
			$st['backup'] = '' === $st['backup'] ? '-' : $st['backup'];
			update_option( 'songpress_roots_fix', $st, false );
		}
		$h    = Songpress_Install::table( 'history' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, song_id, detail FROM {$h} WHERE action = 'release_removed' AND id > %d ORDER BY id ASC LIMIT %d", (int) ( $st['last'] ?? 0 ), (int) $limit ) ); // phpcs:ignore WordPress.DB
		$t    = Songpress_Install::table( 'songs' );
		foreach ( $rows as $r ) {
			$st['last'] = (int) $r->id;
			$d          = json_decode( (string) $r->detail, true );
			$root       = self::get( (int) $r->song_id );
			if ( ! $root || ! is_array( $d ) ) {
				continue;
			}
			$made    = (string) ( $d['made'] ?? '' );
			$serials = $made ? array( $made ) : array();
			foreach ( (array) ( $d['moved'] ?? array() ) as $m ) {
				if ( preg_match( '/^(\d{4,}-\d{2,}): (.*)$/', (string) $m, $mm ) ) {
					$serials[] = $mm[1];
					if ( '' === $made && false !== strpos( $mm[2], 'new version for the release' ) ) {
						$made = $mm[1];
					}
				}
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no > 0", (int) $root->family_id ) ) as $vid ) { // phpcs:ignore WordPress.DB
				$back = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . Songpress_Install::table( 'earnings' ) . " WHERE song_id = %d AND src <> 'distrokid'", (int) $vid ) ); // phpcs:ignore WordPress.DB
				$v    = self::get( (int) $vid );
				if ( ! $v || ! in_array( (string) $v->serial, $serials, true ) ) {
					continue; // only versions this clean-up touched: royalties a version got any other way stay put
				}
				if ( $back ) {
					self::move_money( (int) $vid, (int) $root->id, false );
					$st['moved'] = (int) ( $st['moved'] ?? 0 ) + 1;
				}
				$isrc  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'identifiers' ) . " WHERE song_id = %d AND kind = 'isrc' AND TRIM(value) <> ''", (int) $vid ) ); // phpcs:ignore WordPress.DB
				$money = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'earnings' ) . ' WHERE song_id = %d', (int) $vid ) ); // phpcs:ignore WordPress.DB
				$stats = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Songpress_Install::table( 'stats' ) . ' WHERE song_id = %d', (int) $vid ) ); // phpcs:ignore WordPress.DB
				if ( (string) $v->serial === $made && ! $isrc && ! $money && ! $stats && 0 === (int) $v->revision && '' === trim( (string) $v->audio_url ) && empty( $v->audio_id ) ) {
					Songpress_History::log( (int) $root->id, 'release_version_removed', array( 'serial' => $v->serial, 'album' => $v->album, 'release_date' => $v->release_date, 'art_id' => (int) $v->art_id ) );
					self::delete( (int) $vid );
					$st['removed'] = (int) ( $st['removed'] ?? 0 ) + 1;
				}
			}
		}
		if ( count( $rows ) < $limit ) {
			$st['done'] = gmdate( 'Y-m-d H:i:s' );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'songs', 'Put songwriter royalties back on originals', '', array( 'versions with royalties put back' => (int) ( $st['moved'] ?? 0 ), 'empty versions removed' => (int) ( $st['removed'] ?? 0 ) ) );
			}
		}
		update_option( 'songpress_roots_fix', $st, false );
		return ! empty( $st['done'] );
	}

	/**
	 * Take the release information off an original work (NNNN), which has no release of its own. From then on the original
	 * shows no cover and its income is the total of its versions (rollup = 1).
	 * Nothing that a version uses is lost: a version with no cover of its own (which was showing the original's) gets that
	 * cover. When the work has just one version, the release fields, numbers and links that version lacks move onto it.
	 * An ISRC (or money) of the original's own that no version has becomes a new version first (see below).
	 * Everything removed is written to the work's history. Money is moved, never deleted.
	 * Returns the list of what was removed, or a WP_Error.
	 */
	public static function clear_release( $id, $user_id = 0 ) {
		global $wpdb;
		$song = self::get( (int) $id );
		if ( ! $song ) {
			return new WP_Error( 'missing', __( 'That song was not found.', 'songpress' ) );
		}
		if ( 0 !== (int) $song->version_no ) {
			return new WP_Error( 'version', __( 'Only an original work (NNNN) can have its release information removed.', 'songpress' ) );
		}
		$t      = Songpress_Install::table( 'songs' );
		$it     = Songpress_Install::table( 'identifiers' );
		$lt     = Songpress_Install::table( 'links' );
		$held   = self::held_release( $song );
		$moved  = array();
		/*
		 * The original's own release (old catalogs kept it there): its ISRC and its money. An ISRC no other work has means a release
		 * that has no version yet, so a new version is made for it and the release information and money move onto it. An ISRC
		 * another work already has is not copied again; it is only taken off the original, and the money goes to the version in
		 * this family that has it. Money with no ISRC to follow also gets a new version, unless a version here has the ISRC.
		 */
		$it0    = Songpress_Install::table( 'identifiers' );
		$isrcs  = array_values( array_unique( array_filter( array_map( 'trim', (array) $wpdb->get_col( $wpdb->prepare( "SELECT value FROM {$it0} WHERE song_id = %d AND kind = 'isrc'", (int) $song->id ) ) ) ) ) ); // phpcs:ignore WordPress.DB
		$unheld = array();
		$holder = 0;
		$all    = $isrcs ? Songpress_Isrc::holders() : array();
		foreach ( $isrcs as $code ) {
			$hs = implode( ',', array_map( 'intval', array_diff( $all[ Songpress_Isrc::norm( $code ) ] ?? array(), array( (int) $song->id ) ) ) );
			$h  = '' === $hs ? null : $wpdb->get_row( $wpdb->prepare( "SELECT id, family_id FROM {$t} WHERE id IN ({$hs}) ORDER BY (family_id = %d) DESC, version_no ASC LIMIT 1", (int) $song->family_id ) ); // phpcs:ignore WordPress.DB
			if ( ! $h ) {
				$unheld[] = $code;
			} elseif ( ! $holder && (int) $h->family_id === (int) $song->family_id ) {
				$holder = (int) $h->id;
			}
		}
		$et   = Songpress_Install::table( 'earnings' );
		// Only sales money (DistroKid) belongs to a release. Songwriter royalties (MLC, ASCAP, BMI, CCLI) are the song's own and stay on the original.
		$earn = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$et} WHERE song_id = %d AND src = 'distrokid'", (int) $song->id ) ); // phpcs:ignore WordPress.DB
		$new      = 0;
		$made_ser = '';
		if ( $unheld || ( $earn && ! $holder ) ) {
			$new = self::create_version( (int) $song->id, $user_id ? (int) $user_id : (int) $song->owner_id );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$new = (int) $new;
			$set = array( 'art_id' => (int) $song->art_id, 'art_url' => (string) $song->art_url, 'stage' => 'Released', 'status' => 'released' );
			foreach ( self::HELD_RELEASE_FIELDS as $f ) {
				$set[ $f ] = (string) $song->$f;
			}
			$wpdb->update( Songpress_Install::table( 'songs' ), $set, array( 'id' => $new ) );
			if ( class_exists( 'Songpress_OtherTitles' ) ) {
				Songpress_OtherTitles::queue( $new );
			}
			$wpdb->query( $wpdb->prepare( "UPDATE {$it0} SET song_id = %d WHERE song_id = %d AND kind IN ('upc','distrokid')", $new, (int) $song->id ) ); // phpcs:ignore WordPress.DB
			foreach ( $unheld as $code ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$it0} SET song_id = %d WHERE song_id = %d AND kind = 'isrc' AND TRIM(value) = %s", $new, (int) $song->id, $code ) ); // phpcs:ignore WordPress.DB
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Songpress_Install::table( 'links' ) . ' SET song_id = %d WHERE song_id = %d', $new, (int) $song->id ) ); // phpcs:ignore WordPress.DB
			$made     = self::get( $new );
			$made_ser = $made ? (string) $made->serial : '';
			$moved[]  = ( $made ? $made->serial : '#' . $new ) . ': ' . __( 'new version for the release (fields, cover, ISRC, links)', 'songpress' );
		}
		$to = $new ? $new : $holder;
		if ( $earn && $to ) {
			$moved[] = self::move_money( (int) $song->id, $to );
		}
		$vers   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE family_id = %d AND version_no > 0 ORDER BY version_no", (int) $song->family_id ) ); // phpcs:ignore WordPress.DB
		$has_art = ! empty( $song->art_id ) || '' !== trim( (string) $song->art_url );
		if ( ! $new && 1 === count( $vers ) ) { // one version: it is the release, so what it lacks moves onto it
			$v   = $vers[0];
			$set = self::release_gaps( $song, $v );
			if ( $set ) {
				$wpdb->update( $t, $set, array( 'id' => (int) $v->id ) );
				if ( isset( $set['release_title'] ) && class_exists( 'Songpress_OtherTitles' ) ) {
					Songpress_OtherTitles::queue( (int) $v->id );
				}
				$moved[] = $v->serial . ': ' . implode( ', ', array_keys( $set ) );
			}
			foreach ( self::RELEASE_IDENTIFIERS as $k ) {
				$theirs = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$it} WHERE song_id = %d AND kind = %s AND TRIM(value) <> ''", (int) $v->id, $k ) ); // phpcs:ignore WordPress.DB
				$mine   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$it} WHERE song_id = %d AND kind = %s AND TRIM(value) <> ''", (int) $song->id, $k ) ); // phpcs:ignore WordPress.DB
				if ( 'isrc' === $k && $isrcs ) {
					continue; // every ISRC still here is another work's: it only comes off the original
				}
				if ( $mine && ! $theirs ) {
					$wpdb->query( $wpdb->prepare( "UPDATE {$it} SET song_id = %d WHERE song_id = %d AND kind = %s", (int) $v->id, (int) $song->id, $k ) ); // phpcs:ignore WordPress.DB
					$moved[] = $v->serial . ': ' . strtoupper( $k );
				}
			}
			if ( ! self::links( (int) $v->id ) && self::links( (int) $song->id ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$lt} SET song_id = %d WHERE song_id = %d", (int) $v->id, (int) $song->id ) ); // phpcs:ignore WordPress.DB
				$moved[] = $v->serial . ': ' . __( 'Links', 'songpress' );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE family_id = %d AND version_no > 0 ORDER BY version_no", (int) $song->family_id ) ) as $v ) { // phpcs:ignore WordPress.DB -- read again: the one version may have just received its release date or ISRC
			// the cover: a released version with none of its own takes it (only releases have covers)
			if ( ! $new && $has_art && empty( $v->art_id ) && '' === trim( (string) $v->art_url ) && self::is_released( $v ) ) { // a new version took the cover with its release
				$wpdb->update( $t, array( 'art_id' => (int) $song->art_id, 'art_url' => (string) $song->art_url ), array( 'id' => (int) $v->id ) );
				$moved[] = $v->serial . ': ' . __( 'Cover art', 'songpress' );
			}
		}
		$clear = array( 'art_id' => 0, 'art_url' => '', 'rollup' => 1 );
		foreach ( self::HELD_RELEASE_FIELDS as $f ) {
			$clear[ $f ] = '';
		}
		$wpdb->update( $t, $clear, array( 'id' => (int) $song->id ) );
		$in = "'" . implode( "','", self::RELEASE_IDENTIFIERS ) . "'";
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$it} WHERE song_id = %d AND kind IN ({$in})", (int) $song->id ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$lt} WHERE song_id = %d", (int) $song->id ) ); // phpcs:ignore WordPress.DB
		if ( class_exists( 'Songpress_History' ) ) {
			Songpress_History::log( (int) $song->id, 'release_removed', array( 'removed' => $held, 'moved' => $moved, 'made' => $made_ser ) );
		}
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Removed release info from an original work', (string) $song->serial, array( 'removed' => $held, 'moved to versions' => $moved ), $user_id ? (int) $user_id : null );
		}
		return array( 'removed' => $held, 'moved' => $moved );
	}

	/** The publishing numbers of a song (ISWC, ASCAP, CCLI...): kind => its values. The release's ISRC, DistroKid number and UPC are left out. */
	private static function work_codes( $sid ) {
		$o = array();
		foreach ( self::identifiers( (int) $sid ) as $i ) {
			if ( ! in_array( $i->kind, self::RELEASE_IDENTIFIERS, true ) && '' !== trim( (string) $i->value ) ) {
				$o[ $i->kind ][] = (string) $i->value;
			}
		}
		foreach ( $o as $k => $v ) {
			sort( $o[ $k ] );
		}
		return $o;
	}

	/** The kinds of number that differ between two work_codes(). */
	private static function kinds_changed( array $before, array $after ) {
		return array_values( array_filter( array_keys( $before + $after ), function ( $k ) use ( $before, $after ) {
			return ( $before[ $k ] ?? array() ) !== ( $after[ $k ] ?? array() );
		} ) );
	}

	/** Set some of a song's publishing numbers, kind => values, and leave every other code on it as it is. */
	public static function set_work_codes( $song_id, array $codes ) {
		global $wpdb;
		$t      = Songpress_Install::table( 'identifiers' );
		$song   = self::get( (int) $song_id );
		$held   = self::hold( $song_id );
		Songpress_MoneyFollows::watch( $song );
		$was    = self::work_codes( (int) $song_id );
		$before = self::pair_signature( self::identifiers( (int) $song_id ), 'value' );
		self::remember( $song, 'k', '', $was );
		foreach ( array_diff_key( $codes, array_flip( self::RELEASE_IDENTIFIERS ) ) as $kind => $values ) {
			$wpdb->delete( $t, array( 'song_id' => (int) $song_id, 'kind' => $kind ) );
			foreach ( $values as $v ) {
				$wpdb->insert( $t, array( 'song_id' => (int) $song_id, 'kind' => $kind, 'value' => substr( (string) $v, 0, 64 ) ) );
			}
		}
		self::codes_saved( $song, $was, $before, $held );
	}

	/** After a song's codes were saved: the history line, what is its own now, and what goes to its original. */
	private static function codes_saved( $song, array $was, $before, $held ) {
		$after = self::pair_signature( self::identifiers( (int) $song->id ), 'value' );
		if ( $after !== $before ) {
			Songpress_History::log( (int) $song->id, 'codes', array( 'after' => $after ) );
		}
		Songpress_MoneyFollows::saved( (int) $song->id ); // the numbers decide which statement lines are its own
		if ( 0 !== (int) $song->version_no ) {
			self::mark_own( (int) $song->id, array_map( function ( $k ) { return 'k_' . $k; }, self::kinds_changed( $was, self::work_codes( (int) $song->id ) ) ) );
		}
		if ( $held ) {
			self::pass_up( (int) $song->id );
		}
	}

	/**
	 * Pass an original work's changes on to its versions, by the rules in Songpress_Fields. Called with a version, nothing happens: what is
	 * changed there of the set it shares went to the original in the save itself.
	 *
	 * An ordinary version always takes the original's for what it only has from it and for what the two share, except that a blank on the
	 * original never wipes what the version has (clearing something on the original still clears it where the version held the same).
	 * Everything else that passes down, and all of it on a Unique version, is taken only where the version still held what the original
	 * held before the change, so anything changed on the version itself is kept. What a version had of its own, and loses here, is noted in
	 * its history (words in the lyric history). Per-version details, links and the ISRC, DistroKid number and UPC are never touched.
	 * Returns the number of versions updated.
	 *
	 * @param int $from_id The original work.
	 * @param int $only_to Only this version, filling its blanks too (used when a version starts following its original).
	 */
	public static function sync_shared( $from_id, $only_to = 0 ) {
		global $wpdb;
		$from = self::get( $from_id );
		if ( ! $from ) {
			return 0;
		}
		$prior = self::$prior[ (int) $from->id ] ?? array();
		if ( ! $only_to ) { // one version catching up leaves this for the original's own sync
			unset( self::$prior[ (int) $from->id ] );
		}
		if ( 0 !== (int) $from->version_no ) {
			return 0;
		}
		$t      = Songpress_Install::table( 'songs' );
		$cr     = Songpress_Install::table( 'credits' );
		$idt    = Songpress_Install::table( 'identifiers' );
		$ids    = $only_to
			? $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND id = %d AND version_no > 0", (int) $from->family_id, (int) $only_to ) ) // phpcs:ignore WordPress.DB
			: $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND id <> %d", (int) $from->family_id, (int) $from->id ) ); // phpcs:ignore WordPress.DB
		$from_cr   = self::credits( (int) $from->id );
		$from_code = self::work_codes( (int) $from->id );
		$n         = 0;
		foreach ( (array) $ids as $to ) {
			$to  = (int) $to;
			$old = self::get( $to );
			if ( ! $old ) {
				continue;
			}
			$level = self::level( $old );
			$keeps = self::own_keys( $old ); // changed on this version: not the original's any more
			$set   = array();
			$own   = array(); // what this version had of its own, not the original's
			foreach ( Songpress_Fields::same( $level ) as $f ) { // always the original's
				if ( (string) $old->$f === (string) $from->$f ) {
					continue;
				}
				$was_its = in_array( (string) $old->$f, $prior['f'][ $f ] ?? array(), true ); // it held what the original held
				if ( ! $was_its && '' !== trim( (string) $old->$f ) ) {
					if ( '' === trim( (string) $from->$f ) ) {
						continue; // the original has none: a blank never wipes what this version has
					}
					if ( ! self::same_text( $old->$f, $from->$f ) ) {
						$own[ $f ] = (string) $old->$f;
					}
				}
				$set[ $f ] = $from->$f;
			}
			foreach ( Songpress_Fields::follow( $level ) as $f ) { // the original's until it is changed on the version
				$mine = (string) $old->$f;
				if ( in_array( $f, $keeps, true ) && '' !== trim( $mine ) ) {
					continue;
				}
				if ( $mine !== (string) $from->$f && ( in_array( $mine, $prior['f'][ $f ] ?? array(), true ) || ( $only_to && '' === trim( $mine ) ) ) ) {
					$set[ $f ] = $from->$f;
				}
			}
			// People, a group at a time.
			$roles = array();
			$split = false; // names or shares changed, not only an IPI number
			$to_cr = self::credits( $to );
			$same  = Songpress_Fields::same_roles( $level );
			foreach ( array_merge( $same, Songpress_Fields::follow_roles( $level ) ) as $role ) {
				$mine = self::role_signature( $to_cr, array( $role ) );
				$its  = self::role_signature( $from_cr, array( $role ) );
				if ( '' !== $mine && in_array( $role, $keeps, true ) && ! in_array( $role, $same, true ) ) {
					continue;
				}
				if ( $mine === $its ) {
					$full = self::role_ipis( $to_cr, $role );
					foreach ( $full === self::role_ipis( $from_cr, $role ) ? array() : ( $prior['c'] ?? array() ) as $was ) {
						if ( $full === self::role_ipis( $was, $role ) ) {
							$roles[] = $role;
							break;
						}
					}
					continue;
				}
				$followed = false;
				foreach ( $prior['c'] ?? array() as $was ) {
					$followed = $followed || $mine === self::role_signature( $was, array( $role ) );
				}
				if ( ! $followed && in_array( $role, $same, true ) && ( '' !== $its || '' === $mine ) ) { // an original with none never wipes what this version has
					$followed = true;
					if ( '' !== $mine ) {
						$own[ $role ] = self::role_text( $to_cr, $role );
					}
				}
				if ( $followed ) {
					$roles[] = $role;
					$split   = true;
				}
			}
			// Publishing numbers, a kind at a time.
			$codes   = array();
			$to_code = self::work_codes( $to );
			foreach ( array_keys( $from_code + $to_code ) as $kind ) {
				$mine = $to_code[ $kind ] ?? array();
				$its  = $from_code[ $kind ] ?? array();
				if ( $mine === $its || ( $mine && 'unique' === $level && in_array( 'k_' . $kind, $keeps, true ) ) ) {
					continue;
				}
				$followed = $only_to && ! $mine;
				foreach ( $prior['k'] ?? array() as $was ) {
					$followed = $followed || $mine === ( $was[ $kind ] ?? array() );
				}
				if ( ! $followed && 'unique' !== $level && $its ) {
					$followed = true;
					if ( $mine ) {
						$own[ $kind ] = implode( ', ', $mine );
					}
				}
				if ( $followed ) {
					$codes[ $kind ] = $its;
				}
			}
			if ( ! $set && ! $roles && ! $codes ) {
				continue;
			}
			if ( $own && ! self::$new_version ) {
				if ( class_exists( 'Songpress_LyricVersions' ) ) {
					Songpress_LyricVersions::keep( $old, array_keys( $own ) ); // the words it had of its own stay in the lyric history
				}
				$words = array_intersect_key( $own, array_flip( class_exists( 'Songpress_LyricVersions' ) ? Songpress_LyricVersions::FIELDS : array() ) );
				Songpress_History::log( $to, 'took_original', array_fill_keys( array_keys( $words ), __( 'kept in the lyric history', 'songpress' ) ) + $own );
				if ( isset( $own['title'] ) && '' === trim( (string) $old->release_title ) && mb_strtolower( trim( $own['title'] ) ) !== mb_strtolower( trim( (string) $from->title ) ) ) {
					$set['release_title'] = trim( $own['title'] ); // the name this version was known by
				}
			}
			Songpress_MoneyFollows::watch( $old );
			if ( $set ) {
				$wpdb->update( $t, $set, array( 'id' => $to ) );
				if ( isset( $set['release_title'] ) && class_exists( 'Songpress_OtherTitles' ) ) {
					Songpress_OtherTitles::queue( $to );
				}
			}
			if ( $roles ) {
				$in = "'" . implode( "','", $roles ) . "'";
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$cr} WHERE song_id = %d AND role IN ({$in})", $to ) ); // phpcs:ignore WordPress.DB
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$cr} (song_id, role, name, ipi, share, user_id, position) SELECT %d, role, name, ipi, share, user_id, position FROM {$cr} WHERE song_id = %d AND role IN ({$in})", $to, (int) $from->id ) ); // phpcs:ignore WordPress.DB
				unset( self::$credit_cache[ $to ] );
			}
			foreach ( $codes as $kind => $values ) {
				$wpdb->delete( $idt, array( 'song_id' => $to, 'kind' => $kind ) );
				foreach ( $values as $v ) {
					$wpdb->insert( $idt, array( 'song_id' => $to, 'kind' => $kind, 'value' => $v ) );
				}
			}
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET revision = revision + 1, updated_at = %s WHERE id = %d", current_time( 'mysql', true ), $to ) ); // phpcs:ignore WordPress.DB
			Songpress_MoneyFollows::saved( $to );
			Songpress_History::log( $to, 'synced', array( 'from' => $from->serial ) );
			if ( $split && self::$auto_users && class_exists( 'Songpress_Uploads' ) ) { // the release now has the new writers and shares: work its money out again
				Songpress_Uploads::rebuild_song_people( $to, false, array( 'distrokid', 'mlc', 'ascap', 'ccli' ), self::unpaid( $to_cr, self::credits( $to ) ) );
			}
			++$n;
		}
		return $n;
	}

	private static function copy_children( $from, $to, $roles = null ) {
		global $wpdb;
		// Each version has its own people. The ones Songpress_Fields passes down start as a copy, splits included.
		$cr = Songpress_Install::table( 'credits' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$cr} (song_id, role, name, ipi, share, user_id, position) SELECT %d, role, name, ipi, share, user_id, position FROM {$cr} WHERE song_id = %d AND role IN ('" . implode( "','", null === $roles ? Songpress_Fields::starting_roles() : $roles ) . "')", $to, $from ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$cr} WHERE song_id = %d AND role NOT IN ('" . implode( "','", Songpress_Fields::shared_roles() ) . "') AND name LIKE %s", $to, '%suno%' ) ) as $c ) { // phpcs:ignore WordPress.DB
			if ( Songpress_NotPeople::is( $c->name ) ) { // a tool left on the original because money hangs on it is not carried on
				$wpdb->delete( $cr, array( 'id' => (int) $c->id ) );
			}
		}
		self::copy_codes( $from, $to );
	}

	/** Publishing numbers (ISWC, CCLI, MLC...) go with the song. The ISRC, DistroKid number, UPC and streaming links do not. */
	private static function copy_codes( $from, $to ) {
		global $wpdb;
		$id = Songpress_Install::table( 'identifiers' );
		$in = implode( ',', array_fill( 0, count( self::RELEASE_IDENTIFIERS ), '%s' ) );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$id} (song_id, kind, value) SELECT %d, kind, value FROM {$id} WHERE song_id = %d AND kind NOT IN ({$in})", array_merge( array( $to, $from ), self::RELEASE_IDENTIFIERS ) ) );
	}

	public static function export_header() {
		return array( 'serial', 'title', 'catalog_owner', 'status', 'archived', 'key', 'tempo', 'genre', 'artist', 'album', 'release_title', 'release_date', 'copyright_date', 'production_date', 'format', 'style', 'themes', 'ai_prompt', 'art_prompt', 'writers', 'publishers', 'labels', 'performers', 'producers', 'codes', 'links', 'audio_url', 'notes', 'version_type', 'version_publishers', 'recording_owner', 'mechanical_license', 'license_end_date' );
	}

	/** One CSV row. People are "Name 50%" joined by "; ". Cells that start with = + - @ get a leading apostrophe so a spreadsheet never runs them as formulas. */
	public static function export_row( $s ) {
		$by = array( 'writer' => array(), 'publisher' => array(), 'label' => array(), 'performer' => array(), 'producer' => array() );
		foreach ( self::credits( (int) $s->id ) as $c ) {
			$share = ( null !== $c->share && '' !== (string) $c->share ) ? ' ' . rtrim( rtrim( number_format( (float) $c->share, 4, '.', '' ), '0' ), '.' ) . '%' : '';
			$by[ $c->role ][] = $c->name . $share;
		}
		$codes = array();
		foreach ( self::identifiers( (int) $s->id ) as $i ) {
			$codes[] = strtoupper( $i->kind ) . ' ' . $i->value;
		}
		$links = array();
		foreach ( self::links( (int) $s->id ) as $l ) {
			$links[] = $l->url;
		}
		$art = ! empty( $s->artist_id ) ? Songpress_Artists::get( (int) $s->artist_id ) : null;
		$row = array( $s->serial, $s->title, $art ? $art->name : '', $s->status, $s->archived_at ? 'yes' : '', $s->musical_key, $s->tempo, $s->genre, $s->artist, $s->album, $s->release_title, $s->release_date, $s->copyright_date, $s->production_date, $s->format, $s->style, $s->themes, $s->ai_prompt, $s->art_prompt,
			implode( '; ', $by['writer'] ), implode( '; ', $by['publisher'] ), implode( '; ', $by['label'] ), implode( '; ', $by['performer'] ), implode( '; ', $by['producer'] ), implode( '; ', $codes ), implode( '; ', $links ), Songpress_Media::audio_url( $s ), $s->notes );
		foreach ( Songpress_VersionInfo::FIELDS as $f ) {
			$row[] = Songpress_VersionInfo::text( $f, $s->$f ?? '' );
		}
		return array_map( function ( $v ) {
			$v = (string) $v;
			return ( '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ) ? "'" . $v : $v;
		}, $row );
	}

	/** What kind of recording or version a work is. */
	/**
	 * A time signature a spreadsheet turned into a date ("3/4" became March 4: 2026-03-04, 4-Mar, 3/4/2026, Mar 4). The month was the top number
	 * and the day the bottom one. Returns the signature ("3/4") when the value is such a date and the result is a sensible one, else null.
	 */
	public static function time_from_date( $v ) {
		$v = trim( (string) $v );
		$mon = array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
		$m = $d = 0;
		if ( preg_match( '~^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$~', $v, $x ) ) {
			$m = (int) $x[2];
			$d = (int) $x[3];
		} elseif ( preg_match( '~^(\d{1,2})/(\d{1,2})/(\d{2,4})$~', $v, $x ) ) {
			$m = (int) $x[1];
			$d = (int) $x[2];
		} elseif ( preg_match( '~^(\d{1,2})[- ]([A-Za-z]{3})[a-z]*\.?(?:[- ,]+\d{2,4})?$~', $v, $x ) && isset( $mon[ strtolower( $x[2] ) ] ) ) {
			$m = $mon[ strtolower( $x[2] ) ];
			$d = (int) $x[1];
		} elseif ( preg_match( '~^([A-Za-z]{3})[a-z]*\.? (\d{1,2})(?:,? \d{2,4})?$~', $v, $x ) && isset( $mon[ strtolower( $x[1] ) ] ) ) {
			$m = $mon[ strtolower( $x[1] ) ];
			$d = (int) $x[2];
		}
		if ( $m < 1 || ! in_array( $d, array( 2, 4, 8 ), true ) ) { // a bottom number is a note value: 2, 4 or 8 (16 is too rare to tell from a date)
			return null;
		}
		return $m . '/' . $d;
	}

	/** The common time signatures: simple, compound and the usual odd meters. */
	const TIME_SIGNATURES = array( '4/4', '3/4', '2/4', '2/2', '6/8', '12/8', '9/8', '3/8', '5/4', '7/4', '5/8', '7/8', '6/4', '3/2' );
	const TYPES = array( 'Raw', 'Studio', 'AI', 'Live', 'Lyrics' );

	const CODE_KINDS = array( 'iswc', 'isrc', 'ccli', 'mlc', 'bmi', 'ascap', 'ascap_date', 'mlc_date', 'ccli_date', 'copyright', 'distrokid', 'upc' );
	const LINK_KINDS = array( 'spotify', 'apple', 'itunes', 'amazon', 'youtube', 'tidal', 'deezer', 'pandora', 'tiktok', 'bandcamp', 'soundcloud', 'distrokid', 'other' );

	public static function identifiers( $song_id ) {
		global $wpdb;
		$t = Songpress_Install::table( 'identifiers' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT kind, value FROM {$t} WHERE song_id = %d ORDER BY id", $song_id ) );
	}

	public static function links( $song_id ) {
		global $wpdb;
		$t = Songpress_Install::table( 'links' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT kind, url FROM {$t} WHERE song_id = %d ORDER BY id", $song_id ) );
	}

	/** The ISRCs the last replace_identifiers() left out because another work has them: code (as typed), holder (a song id), kept (this work's own number that stayed instead, or ''). */
	public static $isrc_taken = array();

	/**
	 * Replace a song's codes. Any number, any kind. The ISRC, DistroKid and UPC are dropped from an original work,
	 * because the original has no release information. Returns the number of codes dropped for that reason.
	 * A DistroKid or UPC the original already holds stays, sent by the page or not (ROOT_KEEPS).
	 *
	 * An ISRC another work has is left out too, and $isrc_taken says which one and who has it. An ISRC this work already had
	 * stays even if another work has it as well: those are settled on the Health screen, not by an unrelated save. When a taken
	 * number was typed over one of this work's own, its own stays.
	 *
	 * The publishing numbers (all but the ISRC, DistroKid and UPC) are one set for an original and its ordinary versions: changed on a
	 * version, they change on the original and the other versions too. A kind a version's save does not send stays; one sent blank is
	 * cleared.
	 */
	public static function replace_identifiers( $song_id, array $rows, $version_no ) {
		global $wpdb;
		$t       = Songpress_Install::table( 'identifiers' );
		$dropped = 0;
		$old     = self::identifiers( $song_id );
		$before  = self::pair_signature( $old, 'value' );
		$song    = self::get( (int) $song_id );
		$held    = self::hold( $song_id );
		$codes   = self::work_codes( (int) $song_id );
		Songpress_MoneyFollows::watch( $song );
		if ( self::follows( $song ) ) {
			$sent = array_map( array( __CLASS__, 'code_kind' ), array_column( $rows, 'kind' ) );
			foreach ( $old as $o ) {
				if ( isset( $codes[ $o->kind ] ) && ! in_array( $o->kind, $sent, true ) ) {
					$rows[] = array( 'kind' => $o->kind, 'value' => $o->value );
				}
			}
		}
		$had     = array();
		$got     = array();
		$stay    = array();
		foreach ( $old as $r ) {
			if ( 0 === (int) $version_no && in_array( strtolower( (string) $r->kind ), self::ROOT_KEEPS, true ) ) {
				$stay[] = array( 'song_id' => $song_id, 'kind' => (string) $r->kind, 'value' => (string) $r->value );
			}
			if ( 'isrc' === $r->kind ) {
				$had[ Songpress_Isrc::norm( $r->value ) ] = (string) $r->value;
			}
		}
		self::$isrc_taken = array();
		self::remember( $song, 'k', '', $codes );
		$wpdb->delete( $t, array( 'song_id' => $song_id ) );
		foreach ( $rows as $r ) {
			$kind  = self::code_kind( $r['kind'] ?? '' );
			$value = trim( sanitize_text_field( $r['value'] ?? '' ) );
			if ( '' === $kind || '' === $value ) {
				continue;
			}
			if ( 0 === (int) $version_no && in_array( $kind, self::ROOT_DROPPED, true ) ) {
				foreach ( $stay as $x ) {
					if ( strtolower( $x['kind'] ) === $kind && trim( $x['value'] ) === $value ) {
						continue 2; // put back below
					}
				}
				++$dropped;
				continue;
			}
			$code = 'isrc' === $kind ? Songpress_Isrc::norm( $value ) : '';
			if ( '' !== $code ) {
				if ( isset( $got[ $code ] ) ) {
					continue; // the same number twice on one work
				}
				$got[ $code ] = true;
				if ( ! isset( $had[ $code ] ) ) {
					$holder = Songpress_Isrc::other_holder( $code, $song_id );
					if ( $holder ) {
						self::$isrc_taken[] = array( 'code' => $value, 'holder' => $holder, 'kept' => '' );
						continue;
					}
					Songpress_Isrc::off_root( $code, $song_id );
				}
			}
			$wpdb->insert( $t, array( 'song_id' => $song_id, 'kind' => $kind, 'value' => substr( $value, 0, 64 ) ) );
		}
		foreach ( $stay as $x ) {
			$wpdb->insert( $t, $x );
		}
		$lost = array();
		foreach ( self::$isrc_taken ? array_diff_key( $had, $got ) : array() as $code => $value ) {
			if ( 12 === strlen( $code ) ) { // a whole ISRC; anything shorter was saved halfway through typing
				$lost[] = $value;
			}
		}
		foreach ( array_slice( $lost, 0, count( self::$isrc_taken ) ) as $i => $value ) {
			$wpdb->insert( $t, array( 'song_id' => $song_id, 'kind' => 'isrc', 'value' => $value ) );
			self::$isrc_taken[ $i ]['kept'] = $value;
		}
		$taken = self::$isrc_taken; // what this save found
		self::codes_saved( $song, $codes, $before, $held );
		self::$isrc_taken = $taken;
		return $dropped;
	}

	/** The way a code's kind is stored. */
	public static function code_kind( $kind ) {
		return substr( strtolower( preg_replace( '/[^a-z0-9_]/i', '', sanitize_text_field( $kind ) ) ), 0, 16 );
	}

	public static function replace_links( $song_id, array $rows ) {
		global $wpdb;
		$t      = Songpress_Install::table( 'links' );
		$before = self::pair_signature( self::links( $song_id ), 'url' );
		$wpdb->delete( $t, array( 'song_id' => $song_id ) );
		foreach ( $rows as $r ) {
			$url = trim( esc_url_raw( $r['url'] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			$kind = strtolower( preg_replace( '/[^a-z0-9_]/i', '', sanitize_text_field( $r['kind'] ?? '' ) ) );
			$wpdb->insert( $t, array( 'song_id' => $song_id, 'kind' => substr( '' === $kind ? 'other' : $kind, 0, 16 ), 'url' => $url ) );
		}
		$after = self::pair_signature( self::links( $song_id ), 'url' );
		if ( $after !== $before ) {
			Songpress_History::log( $song_id, 'links', array( 'after' => $after ) );
		}
	}

	private static function pair_signature( $rows, $field ) {
		$parts = array();
		foreach ( $rows as $r ) {
			$parts[] = $r->kind . ' ' . $r->$field;
		}
		return mb_substr( implode( ', ', $parts ), 0, 480 );
	}

	/** Which chart to show, first match wins: ChordPro, then chords and lyrics, then lyrics only. */
	public static function best_chart( $song ) {
		if ( '' !== trim( (string) $song->chordpro ) ) {
			return array( 'chordpro', $song->chordpro );
		}
		if ( '' !== trim( (string) $song->chords_lyrics ) ) {
			return array( 'chords_lyrics', $song->chords_lyrics );
		}
		if ( '' !== trim( (string) $song->lyrics ) ) {
			return array( 'lyrics', $song->lyrics );
		}
		return array( 'none', '' );
	}

	/**
	 * The lyric process: ChordPro, then chords and lyrics, then lyrics. Each level shows what was typed into it; a blank
	 * level falls back to the highest level that is present, stepped down (chords dropped as it goes).
	 * Returns level => array( text, from ) where from is 'own', the level it was stepped down from, or '' when nothing exists. Pure.
	 */
	public static function lyric_levels( $song ) {
		$cp = trim( (string) ( $song->chordpro ?? '' ) );
		$cl = trim( (string) ( $song->chords_lyrics ?? '' ) );
		$ly = trim( (string) ( $song->lyrics ?? '' ) );
		$out = array(
			'chordpro'      => array( (string) ( $song->chordpro ?? '' ), '' !== $cp ? 'own' : '' ),
			'chords_lyrics' => array( '', '' ),
			'lyrics'        => array( '', '' ),
		);
		if ( '' !== $cl ) {
			$out['chords_lyrics'] = array( (string) $song->chords_lyrics, 'own' );
		} elseif ( '' !== $cp ) {
			$out['chords_lyrics'] = array( Songpress_ChordPro::to_chords_lyrics( $cp ), 'chordpro' );
		}
		if ( '' !== $ly ) {
			$out['lyrics'] = array( (string) $song->lyrics, 'own' );
		} elseif ( '' !== $cl ) {
			$out['lyrics'] = array( Songpress_ChordPro::chords_lyrics_to_lyrics( $cl ), 'chords_lyrics' );
		} elseif ( '' !== $cp ) {
			$out['lyrics'] = array( Songpress_ChordPro::to_lyrics( $cp ), 'chordpro' );
		}
		return $out;
	}
}

