<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Where each field of a work can be edited, in one table (Adam, 2026-12-28): on the original work (standard), on a version, and on a
 * version ticked Unique. Everything else asks this class, so a changed tick in the table is a changed rule everywhere.
 *
 * Values go from the original to its versions, never back, with one exception, SHARED:
 * - SHARED: the original and its ordinary versions have one set. Changed on any of them, it changes on all of them.
 * - Ticked for the original but not for the level the version is at: the version always has the original's value (except that a blank on
 *   the original never wipes what a version holds).
 * - Ticked for the original and for a version: a new version starts with the original's value. Where the last column says FOLLOW it goes on
 *   following until it is changed on the version; where it says COPY it is the version's from then on.
 * - Not ticked for the original: it belongs to the version and starts empty.
 * - A Unique version follows each FOLLOW and SHARED item until that item is changed on it, and nothing on it goes back to the others. A
 *   field ticked for a version and not for a Unique one (the story) can't be edited while Unique is ticked.
 * - Ticked nowhere (the style): on no screen, and what is stored stays.
 *
 * What is no field of the songs table goes by the same rules in Songpress_Songs: the publishing numbers (every code but a release's ISRC,
 * DistroKid number and UPC) are SHARED, the release's codes and the links belong to the version, and a version is given its
 * serial number, which a Manager can change. The registration marks are kept once per family, for every version, Unique ones too.
 */
class Songpress_Fields {
	/** What passes to a version of a field ticked for both: nothing, a copy when the version is made, a copy that follows until changed, or one set for all. */
	const NOTHING = 0;
	const COPY    = 1;
	const FOLLOW  = 2;
	const SHARED  = 3;

	const ROLES = array( 'writer', 'publisher', 'label', 'performer', 'producer' );

	/** field or role => array( standard, version, unique, what passes down ). */
	const TABLE = array(
		// Basics
		'title'           => array( 1, 0, 0, self::FOLLOW ),
		'release_title'   => array( 0, 1, 1, self::NOTHING ),
		'alt_titles'      => array( 1, 0, 0, self::FOLLOW ),
		'stage'           => array( 1, 1, 1, self::COPY ),
		'work_type'       => array( 1, 1, 1, self::COPY ),
		'genre'           => array( 1, 1, 1, self::FOLLOW ),
		'musical_key'     => array( 1, 1, 1, self::FOLLOW ),
		'tempo'           => array( 1, 1, 1, self::FOLLOW ),
		'time_signature'  => array( 1, 1, 1, self::FOLLOW ),
		'writing_date'    => array( 1, 0, 0, self::FOLLOW ),
		// Art and audio
		'art_id'          => array( 1, 1, 1, self::COPY ),
		'art_url'         => array( 1, 1, 1, self::COPY ),
		'audio_id'        => array( 1, 1, 1, self::COPY ),
		'audio_url'       => array( 1, 1, 1, self::COPY ),
		// People
		'writer'          => array( 1, 1, 1, self::SHARED ),
		'publisher'       => array( 1, 1, 1, self::SHARED ),
		'label'           => array( 1, 1, 1, self::FOLLOW ),
		'performer'       => array( 1, 1, 1, self::COPY ),
		'producer'        => array( 0, 1, 1, self::NOTHING ),
		// Publishing
		'copyright_date'  => array( 1, 1, 1, self::SHARED ),
		// Release
		'release_date'    => array( 0, 1, 1, self::NOTHING ),
		'scheduled_at'    => array( 0, 1, 1, self::NOTHING ),
		'album'           => array( 0, 1, 1, self::NOTHING ),
		'artist'          => array( 0, 1, 1, self::NOTHING ),
		'format'          => array( 0, 1, 1, self::NOTHING ),
		'production_date' => array( 0, 1, 1, self::NOTHING ),
		'version_deal'    => array( 0, 1, 1, self::NOTHING ),
		'version_pubs'    => array( 0, 1, 1, self::NOTHING ),
		'rec_owner'       => array( 0, 1, 1, self::NOTHING ),
		'license_info'    => array( 0, 1, 1, self::NOTHING ),
		'license_end'     => array( 0, 1, 1, self::NOTHING ),
		// Notation
		'lyrics'          => array( 1, 1, 1, self::SHARED ),
		'chords_lyrics'   => array( 1, 1, 1, self::SHARED ),
		'chordpro'        => array( 1, 1, 1, self::SHARED ),
		// Story and notes
		'story'           => array( 1, 1, 0, self::FOLLOW ),
		'themes'          => array( 1, 1, 1, self::FOLLOW ),
		'style'           => array( 0, 0, 0, self::NOTHING ),
		'ai_prompt'       => array( 0, 1, 1, self::NOTHING ),
		'art_prompt'      => array( 0, 1, 1, self::NOTHING ),
		'notes'           => array( 0, 1, 1, self::NOTHING ),
	);

	/** Rows that stand in for the table's own (the tests try other ticks). */
	public static $ticks = array();

	private static function table() {
		return array_replace( self::TABLE, self::$ticks );
	}

	/** Can this be edited at a level: 'standard', 'version' or 'unique'? */
	public static function can( $key, $level ) {
		$row = self::table()[ $key ] ?? array( 1, 1, 1 );
		return ! empty( $row[ array( 'standard' => 0, 'version' => 1, 'unique' => 2 )[ $level ] ] );
	}

	private static function pick( $roles, $test ) {
		$out = array();
		foreach ( self::table() as $k => $row ) {
			if ( in_array( $k, self::ROLES, true ) === $roles && $test( $row, $k ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/** Fields a version at this level ('version' or 'unique') has from the original and cannot change. */
	public static function locked( $level ) {
		return self::pick( false, self::is_locked( $level ) );
	}

	/** The same, for people. */
	public static function locked_roles( $level ) {
		return self::pick( true, self::is_locked( $level ) );
	}

	private static function is_locked( $level ) {
		return function ( $row, $k ) use ( $level ) {
			return $row[0] && ! self::can( $k, $level ) && ! self::from_version( $k, $level );
		};
	}

	/** On a Unique version: a field it has as the version it is, and cannot change. */
	private static function from_version( $key, $level ) {
		return 'unique' === $level && ! self::can( $key, 'unique' ) && self::can( $key, 'version' );
	}

	/** Fields the original and its ordinary versions have one set of. */
	public static function shared() {
		return self::pick( false, self::is_shared() );
	}

	/** The same, for people. */
	public static function shared_roles() {
		return self::pick( true, self::is_shared() );
	}

	private static function is_shared() {
		return function ( $row ) {
			return $row[0] && $row[1] && self::SHARED === $row[3];
		};
	}

	/** Fields that are always the original's on a version at this level, changed there (shared) or not (locked). */
	public static function same( $level ) {
		return self::pick( false, self::is_same( $level ) );
	}

	/** The same, for people. */
	public static function same_roles( $level ) {
		return self::pick( true, self::is_same( $level ) );
	}

	private static function is_same( $level ) {
		$locked = self::is_locked( $level );
		$shared = self::is_shared();
		return function ( $row, $k ) use ( $level, $locked, $shared ) {
			return $locked( $row, $k ) || ( 'version' === $level && $shared( $row ) );
		};
	}

	/** Fields that cannot be edited at a level: the original's, a Unique version's story, and what is ticked nowhere. */
	public static function closed( $level ) {
		return self::pick( false, function ( $row, $k ) use ( $level ) {
			return ! self::can( $k, $level ) && ( 'standard' !== $level || ! ( $row[1] || $row[2] ) ); // a version's own details are kept off an original elsewhere (clear_release)
		} );
	}

	/** Fields that follow the original until they are changed on the version. */
	public static function follow( $level = 'version' ) {
		return self::pick( false, self::is_follow( $level ) );
	}

	/** The same, for people. */
	public static function follow_roles( $level = 'version' ) {
		return self::pick( true, self::is_follow( $level ) );
	}

	private static function is_follow( $level ) {
		$same = self::is_same( $level );
		return function ( $row, $k ) use ( $same ) {
			return $row[0] && in_array( $row[3], array( self::FOLLOW, self::SHARED ), true ) && ! $same( $row, $k );
		};
	}

	/** People a new version starts with. */
	public static function starting_roles() {
		return self::pick( true, function ( $row ) { return $row[0] && self::NOTHING !== $row[3]; } );
	}

	/** Fields a new version starts without: they belong to the version, or do not pass down. */
	public static function empty_at_start() {
		return self::pick( false, function ( $row ) { return ! $row[0] || self::NOTHING === $row[3]; } );
	}

	/** Fields a new version starts with a copy of, that then have nothing to do with the original's. */
	public static function copied() {
		return self::pick( false, function ( $row ) { return $row[0] && self::COPY === $row[3]; } );
	}

	/** What a version can have of its own only when Unique is ticked: people and fields, and the publishing numbers ('codes'). */
	public static function freed() {
		return array_merge( array_diff( self::same_roles( 'version' ), self::same_roles( 'unique' ) ), array_diff( self::same( 'version' ), self::same( 'unique' ) ), array( 'codes' ) );
	}

	/** "key, tempo, words and writers": fields and people the way a sentence names them. */
	public static function names( array $keys ) {
		$l = array(
			'title'          => __( 'title', 'songpress' ),
			'release_title'  => __( 'release title', 'songpress' ),
			'alt_titles'     => __( 'other titles', 'songpress' ),
			'stage'          => __( 'status', 'songpress' ),
			'work_type'      => __( 'type', 'songpress' ),
			'genre'          => __( 'genre', 'songpress' ),
			'musical_key'    => __( 'key', 'songpress' ),
			'tempo'          => __( 'tempo', 'songpress' ),
			'time_signature' => __( 'time signature', 'songpress' ),
			'writing_date'   => __( 'written-on date', 'songpress' ),
			'copyright_date' => __( 'copyright date', 'songpress' ),
			'art_id'         => __( 'cover art', 'songpress' ),
			'art_url'        => __( 'cover art', 'songpress' ),
			'audio_id'       => __( 'audio', 'songpress' ),
			'audio_url'      => __( 'audio', 'songpress' ),
			'writer'         => __( 'writers', 'songpress' ),
			'publisher'      => __( 'publishers', 'songpress' ),
			'label'          => __( 'label', 'songpress' ),
			'performer'      => __( 'performers', 'songpress' ),
			'producer'       => __( 'producers', 'songpress' ),
			'lyrics'         => __( 'words', 'songpress' ),
			'chords_lyrics'  => __( 'charts', 'songpress' ),
			'chordpro'       => __( 'charts', 'songpress' ),
			'story'          => __( 'story', 'songpress' ),
			'themes'         => __( 'themes', 'songpress' ),
			'ai_prompt'      => __( 'AI prompt', 'songpress' ),
			'art_prompt'     => __( 'art prompt', 'songpress' ),
			'notes'          => __( 'private notes', 'songpress' ),
			'codes'          => __( 'publishing numbers', 'songpress' ),
		);
		$out = array();
		foreach ( $keys as $k ) {
			$out[] = $l[ $k ] ?? str_replace( '_', ' ', $k );
		}
		$out  = array_values( array_unique( $out ) );
		$last = array_pop( $out );
		return $out ? sprintf( /* translators: 1: names with commas between them, 2: the last one */ __( '%1$s and %2$s', 'songpress' ), implode( ', ', $out ), $last ) : (string) $last;
	}

	/** Does a change of this on an original work reach its versions? */
	public static function goes_down( $field ) {
		return in_array( $field, array_merge( self::same( 'version' ), self::same( 'unique' ), self::follow( 'version' ), self::follow( 'unique' ) ), true );
	}
}
