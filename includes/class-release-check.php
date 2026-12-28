<?php
defined( 'ABSPATH' ) || exit;

/**
 * One line on each version that says what it still lacks before it goes out, under the Release heading in the works editor.
 *
 * It only reads: nothing here saves, blocks a save or changes a work. An original work has no release, so it gets no line, and
 * neither does a version that was taken down. A version that is already out is not told to wait: the same gaps are then only
 * what SongPress has no record of. An outside cover needs its mechanical license, not writers' splits that are settled elsewhere.
 * Registry numbers (MLC, ASCAP, CCLI, ISWC) are not here: the badges beside Publishing show those.
 */
class Songpress_ReleaseCheck {
	/** Shares this close to 100 count as 100, as in the editor's own total (33.33 three times). */
	const SLACK = 0.05;

	/** What this version lacks, in the order it is said: key => words. Nothing for an original work. */
	public static function missing( $song ) {
		if ( ! $song || 0 === (int) ( $song->version_no ?? 0 ) ) {
			return array();
		}
		$id    = (int) $song->id;
		$kinds = Songpress_VersionInfo::kinds( $song );
		$roles = array();
		foreach ( Songpress_Songs::credits( $id ) as $c ) {
			if ( '' !== trim( (string) $c->name ) ) {
				$roles[ $c->role ][] = $c;
			}
		}
		$isrc = false;
		foreach ( Songpress_Songs::identifiers( $id ) as $c ) {
			$isrc = $isrc || ( 'isrc' === strtolower( (string) $c->kind ) && '' !== trim( (string) $c->value ) );
		}
		$out = array();
		if ( ! $isrc ) {
			$out['isrc'] = __( 'ISRC', 'songpress' );
		}
		if ( '' === Songpress_Media::art_url( $song ) ) {
			$out['cover'] = __( 'cover art', 'songpress' );
		}
		if ( '' === Songpress_Media::audio_url( $song ) ) {
			$out['audio'] = __( 'audio', 'songpress' );
		}
		if ( '' === trim( (string) ( $song->artist ?? '' ) ) && empty( $roles['performer'] ) ) { // a band, or the people who perform it
			$out['artist'] = __( 'performing artist', 'songpress' );
		}
		if ( '' === trim( (string) ( $song->genre ?? '' ) ) ) {
			$out['genre'] = __( 'genre', 'songpress' );
		}
		if ( '' === trim( (string) ( $song->release_date ?? '' ) ) ) {
			$out['date'] = __( 'release date', 'songpress' );
		}
		if ( in_array( 'cover', $kinds, true ) ) {
			if ( '' === trim( (string) ( $song->license_info ?? '' ) ) ) {
				$out['license'] = __( 'mechanical license', 'songpress' );
			}
		} else {
			$splits = self::splits( $roles['writer'] ?? array() );
			if ( '' !== $splits ) {
				$out['splits'] = $splits;
			}
		}
		if ( in_array( 'copub', $kinds, true ) ) {
			$pubs = self::publishers( Songpress_VersionInfo::publishers( $song ) );
			if ( '' !== $pubs ) {
				$out['publishers'] = $pubs;
			}
		}
		return $out;
	}

	/** What is wrong with the writers' shares, or '' when they add up to 100%. */
	private static function splits( array $writers ) {
		if ( ! $writers ) {
			return __( 'writers and their splits', 'songpress' );
		}
		$sum = self::sum( $writers );
		if ( null === $sum ) {
			return __( 'writers\' splits', 'songpress' );
		}
		return self::whole( $sum ) ? '' : sprintf( /* translators: %s: a number */ __( 'splits that add up to 100%% (now %s%%)', 'songpress' ), self::number( $sum ) );
	}

	/** The same for the publishers of a co-published version. A blank share there means none is agreed yet, so no total is judged until each has one. */
	private static function publishers( array $rows ) {
		if ( ! $rows ) {
			return __( 'publishers of this version', 'songpress' );
		}
		foreach ( $rows as $r ) {
			if ( '' === $r['share'] ) {
				return '';
			}
		}
		$sum = self::sum( $rows );
		return self::whole( $sum ) ? '' : sprintf( /* translators: %s: a number */ __( 'publisher shares that add up to 100%% (now %s%%)', 'songpress' ), self::number( $sum ) );
	}

	/** All shares together, or null when nobody has one. */
	private static function sum( array $rows ) {
		$sum = null;
		foreach ( $rows as $r ) {
			$v = trim( (string) ( ( (array) $r )['share'] ?? '' ) );
			if ( '' !== $v ) {
				$sum = (float) $sum + (float) $v;
			}
		}
		return $sum;
	}

	private static function whole( $sum ) {
		return abs( $sum - 100 ) <= self::SLACK + 0.00001;
	}

	private static function number( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	}

	/** True when this version is out: its release date has come, or its status says Released. An ISRC alone, or a date still ahead, is not out yet. */
	private static function is_out( $song ) {
		return 'released' === Songpress_Registrations::release_state( $song ) || ( '' === trim( (string) ( $song->release_date ?? '' ) ) && 'released' === strtolower( trim( (string) Songpress_Songs::effective_status( $song ) ) ) );
	}

	/** The line's words as HTML, or '' where there is none to show. The autosave sends it again after every save. */
	public static function line( $song ) {
		if ( ! $song || 0 === (int) ( $song->version_no ?? 0 ) || Songpress_Songs::is_taken_down( $song ) ) {
			return '';
		}
		$list = self::missing( $song );
		$out  = self::is_out( $song );
		if ( ! $list ) {
			return '<span class="ok">&#10003; ' . esc_html( $out ? __( 'Released, with nothing missing', 'songpress' ) : __( 'Nothing is missing for release', 'songpress' ) ) . '</span>';
		}
		return '<b>' . esc_html( $out ? __( 'Already released. Not in SongPress:', 'songpress' ) : __( 'Still needed for release:', 'songpress' ) ) . '</b> ' . esc_html( implode( ', ', $list ) );
	}

	/** The line in the Release section. It stays there when empty, so a save can fill it. */
	public static function html( $song ) {
		return $song && 0 !== (int) ( $song->version_no ?? 0 ) ? '<p class="spe-relcheck" id="spe-relcheck">' . self::line( $song ) . '</p>' : '';
	}
}
