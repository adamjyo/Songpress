<?php
defined( 'ABSPATH' ) || defined( 'SONGPRESS_TESTING' ) || exit;

/**
 * Where each field of a work can be edited, in one table (Adam, 2026-12-28): on the original work (standard), on a version, and on a
 * version ticked Unique. Everything else asks this class, so a changed tick in the table is a changed rule everywhere.
 *
 * Values go from the original to its versions, never back and never from one version to another:
 * - Ticked for the original but not for the level the version is at: the version always has the original's value (except that a blank on
 *   the original never wipes what a version holds).
 * - Ticked for the original and for a version: the version starts with the original's value and follows it until it is changed there.
 * - Not ticked for the original: it belongs to the version and starts empty.
 * - A Unique version starts with what the version had, and takes nothing more for the fields ticked in its column.
 */
class Songpress_Fields {
	/** What passes to a version of a field ticked for both: nothing, a copy when the version is made, or a copy that follows until changed. */
	const NOTHING = 0;
	const COPY    = 1;
	const FOLLOW  = 2;

	const ROLES = array( 'writer', 'publisher', 'label', 'performer', 'producer' );

	/** On no version's screen, so nobody can make them a Unique version's own: they go on following. */
	const NOT_SHOWN = array( 'title', 'label' );

	/** field or role => array( standard, version, unique, what passes down ). */
	const TABLE = array(
		// Basics
		'title'           => array( 1, 1, 1, self::FOLLOW ),
		'release_title'   => array( 0, 1, 1, self::NOTHING ),
		'alt_titles'      => array( 1, 1, 1, self::FOLLOW ),
		'stage'           => array( 1, 1, 1, self::NOTHING ),
		'work_type'       => array( 1, 1, 1, self::NOTHING ),
		'genre'           => array( 1, 1, 1, self::COPY ),
		'musical_key'     => array( 1, 0, 1, self::FOLLOW ),
		'tempo'           => array( 1, 0, 1, self::FOLLOW ),
		'time_signature'  => array( 1, 0, 1, self::FOLLOW ),
		'writing_date'    => array( 1, 1, 1, self::FOLLOW ),
		// Art and audio
		'art_id'          => array( 1, 1, 1, self::NOTHING ),
		'art_url'         => array( 1, 1, 1, self::NOTHING ),
		'audio_id'        => array( 1, 1, 1, self::NOTHING ),
		'audio_url'       => array( 1, 1, 1, self::NOTHING ),
		// People
		'writer'          => array( 1, 0, 1, self::FOLLOW ),
		'publisher'       => array( 1, 0, 1, self::FOLLOW ),
		'label'           => array( 1, 1, 1, self::FOLLOW ),
		'performer'       => array( 1, 1, 1, self::NOTHING ),
		'producer'        => array( 0, 1, 1, self::NOTHING ),
		// Publishing
		'copyright_date'  => array( 1, 1, 1, self::FOLLOW ),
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
		// Notation
		'lyrics'          => array( 1, 0, 1, self::FOLLOW ),
		'chords_lyrics'   => array( 1, 0, 1, self::FOLLOW ),
		'chordpro'        => array( 1, 0, 1, self::FOLLOW ),
		// Story and notes
		'story'           => array( 1, 1, 1, self::FOLLOW ),
		'themes'          => array( 1, 1, 1, self::FOLLOW ),
		'style'           => array( 0, 1, 1, self::NOTHING ),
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

	/** Fields that are always the original's on a version at this level ('version' or 'unique'). */
	public static function locked( $level ) {
		return self::pick( false, self::is_locked( $level ) );
	}

	/** People that are always the original's on a version at this level. */
	public static function locked_roles( $level ) {
		return self::pick( true, self::is_locked( $level ) );
	}

	private static function is_locked( $level ) {
		return function ( $row, $k ) use ( $level ) {
			return $row[0] && ! self::can( $k, $level );
		};
	}

	/** Fields that follow the original until they are changed on the version. On a Unique version, only what no version's screen shows. */
	public static function follow( $level = 'version' ) {
		return self::pick( false, self::is_follow( $level ) );
	}

	/** The same, for people. */
	public static function follow_roles( $level = 'version' ) {
		return self::pick( true, self::is_follow( $level ) );
	}

	private static function is_follow( $level ) {
		return function ( $row, $k ) use ( $level ) {
			return $row[0] && self::FOLLOW === $row[3] && self::can( $k, $level ) && ( 'unique' !== $level || in_array( $k, self::NOT_SHOWN, true ) );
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

	/** What ticking Unique makes a version's own: the fields and people that are the original's on a version and not on a Unique one. */
	public static function freed() {
		return array_merge( array_diff( self::locked( 'version' ), self::locked( 'unique' ) ), array_diff( self::locked_roles( 'version' ), self::locked_roles( 'unique' ) ) );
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
			'writing_date'   => __( 'writing date', 'songpress' ),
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
		return in_array( $field, array_merge( self::follow(), self::locked( 'version' ), self::locked( 'unique' ) ), true );
	}
}
