<?php
defined( 'ABSPATH' ) || exit;

/**
 * A plain record of who changed what on a song and when. Nothing here is ever edited or deleted by the plugin.
 * Long text (lyrics, charts, notes) is recorded as "changed" with the size, not copied each time.
 */
class Songpress_History {
	const LONG_FIELDS = array( 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'notes', 'alt_titles', 'ai_prompt', 'art_prompt' );

	public static function log( $song_id, $action, array $detail = array() ) {
		global $wpdb;
		$wpdb->insert( Songpress_Install::table( 'history' ), array(
			'song_id'    => (int) $song_id,
			'user_id'    => (int) get_current_user_id(),
			'action'     => substr( $action, 0, 24 ),
			'detail'     => $detail ? wp_json_encode( $detail ) : '',
			'created_at' => current_time( 'mysql', true ),
		) );
		if ( class_exists( 'Songpress_Audit' ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT serial, title FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE id = %d', (int) $song_id ) ); // phpcs:ignore WordPress.DB
			Songpress_Audit::log( 'songs', ucfirst( $action ), $row ? trim( $row->serial . ' ' . $row->title ) : '', array_intersect_key( $detail, array_flip( array( 'from', 'after' ) ) ) );
		}
	}

	/** Compare old and new values of the listed fields. Returns field => array( old, new ) for what changed. */
	public static function diff( $old, array $new, array $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			if ( ! array_key_exists( $f, $new ) ) {
				continue;
			}
			$a = (string) ( $old->$f ?? '' );
			$b = (string) $new[ $f ];
			if ( $a === $b ) {
				continue;
			}
			if ( in_array( $f, Songpress_VersionInfo::FIELDS, true ) ) { // a version's own publishers read as words, whole
				$out[ $f ] = array( Songpress_VersionInfo::text( $f, $a ), Songpress_VersionInfo::text( $f, $b ) );
				continue;
			}
			$out[ $f ] = in_array( $f, self::LONG_FIELDS, true )
				? array( strlen( $a ) . ' characters', strlen( $b ) . ' characters' )
				: array( mb_substr( $a, 0, 120 ), mb_substr( $b, 0, 120 ) );
		}
		return $out;
	}

	public static function for_song( $song_id, $limit = 100 ) {
		global $wpdb;
		$t = Songpress_Install::table( 'history' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE song_id = %d ORDER BY id DESC LIMIT %d", $song_id, $limit ) );
	}

	/** One readable line for a history row. */
	public static function describe( $row ) {
		$d = '' !== (string) $row->detail ? json_decode( $row->detail, true ) : array();
		$d = is_array( $d ) ? $d : array();
		switch ( $row->action ) {
			case 'created':
				return __( 'Created', 'songpress' );
			case 'version':
				return __( 'Created as a version of an earlier song', 'songpress' );
			case 'serial_changed':
				return sprintf( /* translators: 1: old serial, 2: new serial */ __( 'Serial number changed from %1$s to %2$s', 'songpress' ), (string) ( $d['from'] ?? '' ), (string) ( $d['serial'] ?? '' ) );
			case 'song_merged':
				return sprintf( /* translators: 1: serial, 2: title */ __( 'Merged with %1$s %2$s, the same song entered twice', 'songpress' ), (string) ( $d['from'] ?? '' ), (string) ( $d['title'] ?? '' ) ) . ( isset( $d['versions'] ) ? ' (' . $d['versions'] . ')' : '' ) . ( isset( $d['iswc'] ) ? '. ' . sprintf( /* translators: %s: ISWC */ __( 'Its other ISWC was %s', 'songpress' ), $d['iswc'] ) : '' );
			case 'merge_undone':
				return sprintf( /* translators: 1: serial, 2: title */ __( 'The merge with %1$s %2$s was undone', 'songpress' ), (string) ( $d['serial'] ?? '' ), (string) ( $d['title'] ?? '' ) );
			case 'version_to_original':
				return sprintf( /* translators: 1: old serial, 2: new serial */ __( 'Was version %1$s, now the original work %2$s', 'songpress' ), (string) ( $d['from'] ?? '' ), (string) ( $d['serial'] ?? '' ) );
			case 'original_made':
				return sprintf( /* translators: %s: serial number */ __( 'Made as the original work, copied from %s', 'songpress' ), (string) ( $d['from'] ?? '' ) );
			case 'original_copied':
				return sprintf( /* translators: %s: serial number */ __( 'Original work %s made from this version', 'songpress' ), (string) ( $d['serial'] ?? '' ) );
			case 'duplicated':
				return sprintf( /* translators: %s: serial number */ __( 'Duplicated from %s', 'songpress' ), (string) ( $d['from'] ?? '' ) );
			case 'version_made':
				return sprintf( /* translators: %s: serial number */ __( 'New version %s created', 'songpress' ), (string) ( $d['serial'] ?? '' ) );
			case 'scheduled':
				return ! empty( $d['at'] )
					? sprintf( /* translators: 1: date and time it was scheduled, 2: release date */ __( 'Scheduled on %1$s (release date %2$s)', 'songpress' ), (string) $d['at'], '' !== (string) ( $d['date'] ?? '' ) ? (string) $d['date'] : __( 'not set', 'songpress' ) )
					: sprintf( /* translators: %s: date */ __( 'Scheduled for release on %s', 'songpress' ), (string) ( $d['date'] ?? '' ) );
			case 'released':
				return '' !== (string) ( $d['date'] ?? '' ) ? sprintf( /* translators: %s: date */ __( 'Released (release date %s)', 'songpress' ), $d['date'] ) : __( 'Released', 'songpress' );
			case 'synced':
				return sprintf( /* translators: %s: serial number */ __( 'Shared details updated from %s', 'songpress' ), (string) ( $d['from'] ?? '' ) );
			case 'unique_on':
			case 'own_writers_on':
				return ! empty( $d['catch_up'] ) ? __( 'Marked Unique, because its key, words or writers already differed from the original work', 'songpress' ) : ( ! empty( $d['field'] ) ? __( 'Marked Unique, because it was given its own key, words or writers', 'songpress' ) : __( 'Marked Unique', 'songpress' ) );
			case 'unique_off':
			case 'own_writers_off':
				return __( 'Unique unticked: follows the original work again', 'songpress' );
			case 'unique_cleared':
				return sprintf( /* translators: %s: what it held, such as "Key: E; Lyrics" */ __( 'Unique turned off on every version. It follows the original work now; before that it held: %s', 'songpress' ), Songpress_UniqueOff::was_line( $d['was'] ?? array() ) );
			case 'unique_filled':
				return sprintf( /* translators: 1: what was filled in, 2: serial number */ __( 'Had none of its own, so it took these from %2$s: %1$s', 'songpress' ), implode( ', ', array_map( array( 'Songpress_UniqueOff', 'label' ), (array) ( $d['fields'] ?? array() ) ) ), (string) ( $d['from'] ?? '' ) );
			case 'took_original':
				$was = array();
				foreach ( $d as $k => $x ) {
					$was[] = Songpress_UniqueOff::label( $k ) . ': ' . $x;
				}
				return sprintf( /* translators: %s: such as "Writers: Ann 50%, Bo 50%; ISWC: T-123" */ __( 'Takes the original work\'s from here on. Before that it had: %s', 'songpress' ), implode( '; ', $was ) );
			case 'put_back':
				return sprintf( /* translators: %s: such as "Key: E; Tempo: 120" */ __( 'Its own again, as before Unique was turned off: %s', 'songpress' ), Songpress_UniqueOff::was_line( array_map( function ( $x ) { return $x[1] ?? ''; }, array_diff_key( (array) $d, array_flip( self::LONG_FIELDS ) ) ) + array_fill_keys( array_intersect( self::LONG_FIELDS, array_keys( (array) $d ) ), '' ) ) );
			case 'other_titles_added':
				return sprintf( /* translators: %s: titles with serial numbers, such as "Harbor Lights (0001-01)" */ __( 'Added to Other titles from its versions: %s', 'songpress' ), Songpress_OtherTitles::line( $d['titles'] ?? array() ) );
			case 'codes_put_back':
				return sprintf( /* translators: %s: numbers, such as "UPC 198000000001, DistroKid 12345" */ __( 'Put back after a save had removed them: %s', 'songpress' ), Songpress_RootCodes::line( $d['codes'] ?? array() ) );
			case 'suno_off':
				return sprintf( /* translators: %s: what it was listed as, such as "Performer, Writer" */ __( 'Suno taken off, since it is an AI tool and not a person: %s', 'songpress' ), Songpress_NoSuno::line( $d['who'] ?? array() ) );
			case 'held_before':
				return __( 'What it held before Unique was turned off was kept', 'songpress' );
			case 'archived':
				return __( 'Archived', 'songpress' );
			case 'restored':
				return __( 'Restored from the archive', 'songpress' );
			case 'imported':
				return __( 'Imported from the old catalog', 'songpress' );
			case 'edited':
				$parts = array();
				$names = Songpress_VersionInfo::labels();
				foreach ( $d as $field => $pair ) {
					$parts[] = in_array( $field, self::LONG_FIELDS, true )
						? ucfirst( str_replace( '_', ' ', $field ) ) . ' changed'
						: ( $names[ $field ] ?? ucfirst( str_replace( '_', ' ', $field ) ) ) . ': ' . ( '' === $pair[0] ? '(empty)' : $pair[0] ) . ' → ' . ( '' === $pair[1] ? '(empty)' : $pair[1] );
				}
				return implode( '; ', $parts );
			case 'sharing':
			case 'people':
			case 'codes':
			case 'links':
				return ucfirst( $row->action ) . ' changed' . ( isset( $d['after'] ) ? ': ' . $d['after'] : '' );
		}
		return $row->action;
	}
}
