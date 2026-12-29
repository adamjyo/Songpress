<?php
defined( 'ABSPATH' ) || exit;

/**
 * The release kit: everything DistroKid asks for about one version, on one page. What is still missing comes first, then the cover
 * (3000 x 3000) and the WAV, saved into the version's folder in the Songwriting Archive on the Mac, then every answer in the
 * order of DistroKid's form, each with a Copy button.
 *
 * DistroKid's terms allow no robots, scripts or connections to other software, so nothing here opens, fills or signs in to its site:
 * the person does that, with these answers beside them. What only they can answer (stores, language, explicit lyrics, AI,
 * the checkboxes) is listed in its place and never answered for them.
 *
 * It only reads. assets/release-kit.js does the files, with the Mac app (apps/native, SongArchive.swift).
 */
class Songpress_ReleaseKit {
	const FULL = 3000; // the cover DistroKid asks for, in pixels each way
	/** Words in brackets, or after a dash, at the end of a title that say which version it is. DistroKid has a box of its own for them. */
	const VERSION_WORDS = '/\b(live|acoustic|unplugged|remix(?:ed)?|mix|radio edit|edit|instrumental|karaoke|a ?cappella|acapella|demo|remaster(?:ed)?|extended|stripped|orchestral|piano|sped up|slowed|reprise|version|vip|bonus|mono|stereo|re-?recorded)\b/iu';

	public static function url( $id ) {
		return Songpress_Screens::url( 'release', array( 'song' => (int) $id ) );
	}

	/** True when a version is out, or was taken down, so there is nothing to release. $has_isrc: the Works list counts an ISRC as out, too. */
	public static function is_over( $song, $has_isrc = false ) {
		return 0 !== (int) $song->version_no && ( Songpress_Songs::is_taken_down( $song ) || Songpress_ReleaseCheck::is_out( $song ) || ( $has_isrc && '' === Songpress_Registrations::release_state( $song ) ) );
	}

	/** The versions of a song that a release can be made of, the lowest number first. */
	private static function versions( $song ) {
		$rows = array_values( array_filter( Songpress_Songs::query( array( 'family_id' => (int) $song->family_id, 'per_page' => 100 ) )['rows'], function ( $v ) {
			return (int) $v->version_no > 0;
		} ) );
		usort( $rows, function ( $a, $b ) {
			return (int) $a->version_no <=> (int) $b->version_no;
		} );
		return $rows;
	}

	/* ---------- the page ---------- */

	public static function render() {
		$id   = absint( $_GET['song'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- opens a page, changes nothing
		$song = $id ? Songpress_Songs::get( $id ) : null;
		if ( ! $song || ! Songpress_Caps::can_edit_song( $id ) ) {
			return self::page( __( 'Release', 'songpress' ), '', '<p class="songpress-note">' . esc_html__( 'That song is not here, or you are not allowed to release it.', 'songpress' ) . '</p>' );
		}
		if ( 0 !== (int) $song->version_no ) {
			return self::kit( $song );
		}
		$all = self::versions( $song );
		return 1 === count( $all ) ? self::kit( Songpress_Songs::get( (int) $all[0]->id ) ) : self::choose( $song, $all );
	}

	private static function page( $title, $serial, $body ) {
		return '<div class="songpress sp-app sp-editor sp-lic sp-kit"><div class="spe-top">' . Songpress_Screens::back( Songpress_Editor::list_url(), __( 'Works', 'songpress' ) ) . '<h2>' . esc_html( $title ) . ( '' !== $serial ? ' <span class="songpress-serial">' . esc_html( $serial ) . '</span>' : '' ) . '</h2></div>' . $body . '</div>';
	}

	/** The button on an original work leads here when it has more than one version, or none. */
	private static function choose( $song, array $all ) {
		/* translators: %s: a song title */
		$title = sprintf( __( 'Release %s', 'songpress' ), Songpress_Songs::display_title( $song ) );
		if ( ! $all ) {
			$b = '<p class="songpress-note">' . esc_html__( 'Only a version of a song can be released, and this song has none yet.', 'songpress' ) . '</p>';
			if ( Songpress_Caps::can( 'create' ) ) {
				$b .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_new_version', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_new_version"><input type="hidden" name="song_id" value="' . (int) $song->id . '"><input type="hidden" name="sp_return" value="' . esc_url( Songpress_Editor::list_url() ) . '"><button type="submit" class="spe-save">' . esc_html__( 'Make a version', 'songpress' ) . '</button></form>';
			}
			return self::page( $title, $song->serial, $b );
		}
		$b = '<p class="songpress-note">' . esc_html__( 'Which version do you want to release?', 'songpress' ) . '</p><div class="slc-group">';
		foreach ( $all as $v ) {
			$name = self::title_of( $v );
			$more = array_filter( array( self::artist( $v ), (string) $v->genre, self::day( $v->release_date ) ), 'strlen' );
			$b   .= '<a class="slc-row kit-pick" href="' . esc_url( self::url( $v->id ) ) . '"><span class="slc-who"><span class="songpress-serial">' . esc_html( $v->serial ) . '</span> <b>' . esc_html( $name ) . '</b>' . ( $more ? '<small>' . esc_html( implode( ' · ', $more ) ) . '</small>' : '' ) . '</span><span class="slc-when">' . esc_html( self::is_over( $v ) ? ( Songpress_Songs::is_taken_down( $v ) ? __( 'Taken down', 'songpress' ) : __( 'Released', 'songpress' ) ) : '' ) . '</span></a>';
		}
		return self::page( $title, $song->serial, $b . '</div>' );
	}

	private static function kit( $song ) {
		$rows  = self::answers( $song );
		$need  = self::missing( $song );
		$other = array_diff_key( Songpress_ReleaseCheck::missing( $song ), $need, array_flip( array( 'cover', 'artist', 'genre', 'license', 'audio' ) ) );
		$edit  = esc_url( Songpress_Editor::edit_url( $song->id ) );
		$b     = '';
		if ( self::is_over( $song ) ) {
			$b .= '<p class="songpress-note">' . esc_html( Songpress_Songs::is_taken_down( $song ) ? __( 'This version was taken down.', 'songpress' ) : __( 'SongPress has this version as released already.', 'songpress' ) ) . '</p>';
		}
		// 1. what is missing
		$b .= '<section class="kit-part" id="kit-check"><h3>' . esc_html__( 'Before you start', 'songpress' ) . '</h3><ul class="kit-need">';
		foreach ( $need as $k => $words ) {
			$b .= '<li data-need="' . esc_attr( $k ) . '">' . esc_html( $words ) . ' <a href="' . ( 'cover' === $k ? esc_url( Songpress_Editor::art_url( $song->id ) ) : $edit ) . '">' . esc_html( 'cover' === $k ? __( 'Make it in the art tool', 'songpress' ) : __( 'Add it', 'songpress' ) ) . '</a></li>';
		}
		$b .= '</ul><p class="kit-ok" id="kit-ok" hidden>&#10003; ' . esc_html__( 'DistroKid has everything it needs from SongPress.', 'songpress' ) . '</p>';
		if ( $other ) {
			$b .= '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: a list, such as "ISRC, release date" */ __( 'DistroKid can do without these, but SongPress does not have them yet: %s.', 'songpress' ), implode( ', ', $other ) ) ) . ( isset( $other['isrc'] ) ? ' ' . esc_html__( 'DistroKid gives you an ISRC. Put it in the Release section afterwards.', 'songpress' ) : '' ) . '</p>';
		}
		$b .= '</section>';
		// 2. the files (assets/release-kit.js fills this in)
		$b .= '<section class="kit-part" id="kit-files"><h3>' . esc_html__( 'Files', 'songpress' ) . '</h3>'
			. '<div class="kit-line" id="kit-archive"></div>'
			. '<div class="kit-line kit-cover" id="kit-cover"></div>'
			. '<div class="kit-line" id="kit-wav"></div>'
			. '<div class="kit-do"><button type="button" class="spe-save" id="kit-save" hidden>' . esc_html__( 'Save the kit', 'songpress' ) . '</button><button type="button" class="spe-btn" id="kit-show" hidden>' . esc_html__( 'Show in Finder', 'songpress' ) . '</button><span class="spe-help" id="kit-msg" role="status"></span></div></section>';
		// 3. the answers
		$b .= '<section class="kit-part" id="kit-answers"><h3>' . esc_html__( 'Answers, in the order of DistroKid\'s form', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Sign in to DistroKid, start an upload, and go down this list.', 'songpress' ) . ' <a href="https://distrokid.com/" target="_blank" rel="noopener">' . esc_html__( 'Open DistroKid', 'songpress' ) . '</a></p><div class="slc-group">';
		foreach ( $rows as $r ) {
			$b .= self::row( $r );
		}
		$b  .= '</div></section>';
		$cfg = array(
			'id'      => (int) $song->id,
			'number'  => Songpress_ArchiveNames::number( $song ),
			'version' => (int) $song->version_no,
			'folder'  => Songpress_ArchiveNames::song_folder( $song ),
			'base'    => Songpress_ArchiveNames::base( $song ),
			'names'   => array( 'wav' => Songpress_ArchiveNames::file( $song, 'wav' ), 'cover' => Songpress_ArchiveNames::file( $song, 'kit_cover' ), 'answers' => Songpress_ArchiveNames::file( $song, 'answers' ) ),
			'cover'   => self::cover_url( $song ),
			'art'     => Songpress_Editor::art_url( $song->id ),
			'full'    => self::FULL,
			'mp3'     => Songpress_Media::audio_url( $song ),
			'length'  => self::length( $song ),
			'text'    => self::text( $song, $rows ),
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'songpress_upload' ),
		);
		$b .= '<script type="application/json" id="kit-cfg">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
		foreach ( array( 'wav-tag', 'release-kit' ) as $f ) {
			$b .= '<script src="' . esc_url( SONGPRESS_URL . 'assets/' . $f . '.js?v=' . SONGPRESS_VERSION ) . '"></script>';
		}
		/* translators: %s: a song title */
		return self::page( sprintf( __( 'Release %s', 'songpress' ), self::title_of( $song ) ), $song->serial, $b );
	}

	/** One line of the list: DistroKid's question, then the answer with Copy, or a note that it is yours to answer. */
	private static function row( array $r ) {
		$o = '<div class="slc-row kit-row' . ( empty( $r['yours'] ) ? '' : ' yours' ) . '"' . ( isset( $r['key'] ) ? ' data-key="' . esc_attr( $r['key'] ) . '"' : '' ) . '><span class="kit-q">' . esc_html( $r['q'] ) . '</span><span class="kit-a">';
		foreach ( (array) ( $r['a'] ?? array() ) as $v ) {
			$o .= '<span class="kit-v"><b>' . esc_html( $v ) . '</b>' . ( empty( $r['pick'] ) ? '<button type="button" class="spe-btn kit-copy" data-copy="' . esc_attr( $v ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: the answer, 2: the question */ __( 'Copy %1$s for %2$s', 'songpress' ), $v, $r['q'] ) ) . '">' . esc_html__( 'Copy', 'songpress' ) . '</button>' : '' ) . '</span>';
		}
		return $o . ( empty( $r['yours'] ) ? '' : '<em>' . esc_html__( 'Yours to answer', 'songpress' ) . '</em>' ) . ( empty( $r['note'] ) ? '' : '<small>' . esc_html( $r['note'] ) . '</small>' ) . '</span></div>';
	}

	/** The same list as plain text, for the file saved with the kit. */
	private static function text( $song, array $rows ) {
		$o = array( Songpress_ArchiveNames::base( $song ), '' );
		foreach ( $rows as $r ) {
			$o[] = $r['q'] . ': ' . ( empty( $r['yours'] ) ? implode( ', ', (array) $r['a'] ) : __( 'yours to answer', 'songpress' ) ) . ( empty( $r['note'] ) ? '' : ' (' . rtrim( $r['note'], '.' ) . ')' );
		}
		return implode( "\n", $o ) . "\n";
	}

	/* ---------- what DistroKid asks ---------- */

	/** What DistroKid can't do without and SongPress does not have: key => what to do about it. The files are checked on the page itself. */
	public static function missing( $song ) {
		$out   = array();
		$roles = self::roles( $song );
		$t     = self::split_title( self::title_of( $song ) );
		if ( '' === $t['title'] || 'starter' === strtolower( $t['title'] ) ) {
			$out['title'] = __( 'The song has no title yet.', 'songpress' );
		} elseif ( preg_match( '~https?://|www\.|\.com\b|@~i', $t['title'] ) ) {
			$out['title'] = __( 'The title has an address in it. DistroKid turns those down.', 'songpress' );
		}
		if ( '' === self::artist( $song ) ) {
			$out['artist'] = __( 'There is no artist or band name.', 'songpress' );
		}
		if ( '' === Songpress_Media::art_url( $song ) ) {
			$out['cover'] = __( 'There is no cover art.', 'songpress' );
		}
		if ( '' === trim( (string) ( $song->genre ?? '' ) ) ) {
			$out['genre'] = __( 'There is no genre.', 'songpress' );
		}
		if ( in_array( 'cover', Songpress_VersionInfo::kinds( $song ), true ) ) {
			if ( '' === trim( (string) ( $song->license_info ?? '' ) ) ) {
				$out['license'] = __( 'This is an outside cover, and it has no mechanical license yet.', 'songpress' );
			}
		} elseif ( empty( $roles['writer'] ) ) {
			$out['writers'] = __( 'There is no songwriter. DistroKid asks for every writer\'s real name.', 'songpress' );
		}
		if ( empty( $roles['performer'] ) ) {
			$out['performer'] = __( 'There is no performer. Apple Music asks for at least one.', 'songpress' );
		}
		if ( empty( $roles['producer'] ) ) {
			$out['producer'] = __( 'There is no producer. Apple Music asks for at least one.', 'songpress' );
		}
		return $out;
	}

	/** Every answer, in the order of DistroKid's upload form (read in its help pages, December 2026). A question with no answer here is left out. */
	public static function answers( $song ) {
		$roles = self::roles( $song );
		$t     = self::split_title( self::title_of( $song ) );
		$state = Songpress_Registrations::release_state( $song );
		$date  = self::day( $song->release_date ?? '' );
		$album = trim( (string) ( $song->album ?? '' ) );
		$codes = array( 'isrc' => array(), 'upc' => array() );
		foreach ( Songpress_Songs::identifiers( (int) $song->id ) as $c ) {
			$k = strtolower( (string) $c->kind );
			if ( isset( $codes[ $k ] ) && '' !== trim( (string) $c->value ) ) {
				$codes[ $k ][] = trim( (string) $c->value );
			}
		}
		$plus = __( 'Only with Musician Plus or Ultimate.', 'songpress' );
		$out  = array();
		$a    = function ( $q, $v, $more = array() ) use ( &$out ) { // an answer SongPress has: nothing is shown for one it lacks
			$v = array_values( array_filter( (array) $v, 'strlen' ) );
			if ( $v ) {
				$out[] = array( 'q' => $q, 'a' => $v ) + $more;
			}
		};
		$y = function ( $q, $note, $key = '' ) use ( &$out ) { // one only the person can answer
			$out[] = array( 'q' => $q, 'yours' => 1, 'note' => $note ) + ( '' !== $key ? array( 'key' => $key ) : array() );
		};
		$pick = array( 'pick' => 1 ); // chosen on the form, not typed: nothing to copy

		$y( __( 'Stores and services', 'songpress' ), __( 'Pick where it goes.', 'songpress' ) );
		$a( __( 'Number of songs', 'songpress' ), __( '1 song (a single)', 'songpress' ), $pick + ( '' !== $album && 0 !== strcasecmp( $album, $t['title'] ) ? array( 'note' => sprintf( /* translators: %s: an album title */ __( 'SongPress has it on the album %s. An album is one upload with all its songs.', 'songpress' ), $album ) ) : array() ) );
		$a( __( 'Previously released?', 'songpress' ), 'released' === $state ? __( 'Yes', 'songpress' ) : __( 'No', 'songpress' ), $pick );
		if ( 'released' === $state ) {
			$a( __( 'Original release date', 'songpress' ), $date, $pick );
		}
		$artist = self::artist( $song );
		$a( __( 'Artist or band name', 'songpress' ), $artist );
		$y( __( 'Already on Spotify, Apple Music, YouTube Music, Instagram or Facebook?', 'songpress' ), __( 'Pick your own artist page in each, so the song does not land on somebody else\'s.', 'songpress' ) );
		if ( 'released' !== $state ) {
			$a( __( 'Release date', 'songpress' ), $date, $pick + array( 'note' => __( 'A date you pick yourself needs Musician Plus or Ultimate.', 'songpress' ) ) );
		}
		$a( __( 'Record label', 'songpress' ), array_slice( $roles['label'] ?? array(), 0, 1 ), array( 'note' => $plus ) );
		$a( __( 'Album cover', 'songpress' ), '' !== Songpress_Media::art_url( $song ) ? Songpress_ArchiveNames::file( $song, 'kit_cover' ) : '', $pick + array( 'key' => 'cover', 'note' => __( 'Drag it in from the folder.', 'songpress' ) ) );
		$y( __( 'Language', 'songpress' ), __( 'The language of the title and the lyrics.', 'songpress' ) );
		$a( __( 'Primary genre', 'songpress' ), trim( (string) ( $song->genre ?? '' ) ), $pick + array( 'note' => __( 'Pick the closest one in their list.', 'songpress' ) ) );

		$a( __( 'Song title', 'songpress' ), $t['title'] );
		$a( __( 'Featured artist', 'songpress' ), $t['featured'] );
		$a( __( 'Version', 'songpress' ), $t['version'], array( 'note' => __( 'Choose to add version information to the title.', 'songpress' ) ) );
		$a( __( 'Audio file', 'songpress' ), Songpress_ArchiveNames::file( $song, 'wav' ), $pick + array( 'key' => 'wav', 'note' => __( 'Drag it in from the folder.', 'songpress' ) ) );
		if ( in_array( 'cover', Songpress_VersionInfo::kinds( $song ), true ) ) { // whose song it is to the account that uploads it, only that person knows
			$y( __( 'Songwriter: original or cover?', 'songpress' ), __( 'SongPress has this version as an outside cover. For a cover, DistroKid also asks who recorded it first.', 'songpress' ) );
			$a( __( 'Cover license', 'songpress' ), trim( (string) ( $song->license_info ?? '' ) ) );
		} else {
			$a( __( 'Songwriter', 'songpress' ), __( 'Original song', 'songpress' ), $pick );
		}
		$a( __( 'Songwriters\' real names', 'songpress' ), $roles['writer'] ?? array() );
		$y( __( 'Explicit lyrics?', 'songpress' ), __( 'If not, it also asks whether this is a radio edit of an explicit song.', 'songpress' ) );
		$y( __( 'Instrumental?', 'songpress' ), '' !== trim( (string) ( $song->lyrics ?? '' ) ) ? __( 'SongPress has lyrics for it.', 'songpress' ) : __( 'SongPress has no lyrics for it.', 'songpress' ) );
		$y( __( 'Preview clip start time', 'songpress' ), __( 'You can leave it to the stores.', 'songpress' ), 'preview' );
		$a( __( 'ISRC', 'songpress' ), array_slice( $codes['isrc'], 0, 1 ), array( 'note' => $plus . ' ' . __( 'Otherwise DistroKid gives it a new one.', 'songpress' ) ) );
		$a( __( 'UPC', 'songpress' ), array_slice( $codes['upc'], 0, 1 ), array( 'note' => $plus . ' ' . __( 'Otherwise DistroKid gives it a new one.', 'songpress' ) ) );
		$a( __( 'Apple Music: performers', 'songpress' ), $roles['performer'] ?? array(), array( 'note' => __( 'Add what each one plays or sings.', 'songpress' ) ) );
		$a( __( 'Apple Music: producers', 'songpress' ), $roles['producer'] ?? array() );
		$y( __( 'Was AI used?', 'songpress' ), self::ai( $song ) ? __( 'SongPress has this version marked as made with AI. DistroKid asks which parts: the lyrics, the music, all of the audio or part of it.', 'songpress' ) : __( 'DistroKid asks which parts, if any: the lyrics, the music, all of the audio or part of it.', 'songpress' ) );
		$y( __( 'Extras', 'songpress' ), __( 'These cost more. You can skip them.', 'songpress' ) );
		$y( __( 'The checkboxes at the end', 'songpress' ), __( 'Read each one and tick it yourself.', 'songpress' ) );
		return $out;
	}

	/* ---------- where the answers come from ---------- */

	/** The name the release goes by: its release title, else the song's title. */
	private static function title_of( $song ) {
		$r = trim( (string) ( $song->release_title ?? '' ) );
		return '' !== $r ? $r : trim( (string) Songpress_Songs::display_title( $song ) );
	}

	/**
	 * Pure: a title as DistroKid wants it, in its three boxes. "Rest Awhile (feat. Jo Lane) [Live] [2026]" is the title "Rest Awhile", the
	 * featured artist "Jo Lane" and the version "Live". Other brackets are part of the title. A year at the end is dropped, since a date in a title is turned down.
	 *
	 * @return array{title:string,featured:string,version:string}
	 */
	public static function split_title( $title ) {
		$t    = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) );
		$out  = array( 'title' => $t, 'featured' => '', 'version' => '' );
		$feat = '(?:feat(?:uring|\.)?|ft\.?)\s+';
		while ( preg_match( '/^(.+?)\s*[(\[]([^()\[\]]+)[)\]]$/u', $t, $m ) ) {
			$in = trim( $m[2] );
			if ( preg_match( '/^' . $feat . '(.+)$/iu', $in, $f ) && '' === $out['featured'] ) {
				$out['featured'] = $f[1];
			} elseif ( preg_match( self::VERSION_WORDS, $in ) && '' === $out['version'] ) {
				$out['version'] = $in;
			} elseif ( ! preg_match( '/^(1[89]|20|21)\d\d$/', $in ) ) {
				break;
			}
			$t = $m[1];
		}
		if ( '' === $out['version'] && preg_match( '/^(.+?)\s+[-–—]\s+([^-–—]+)$/u', $t, $m ) && preg_match( self::VERSION_WORDS, $m[2] ) ) {
			$t              = $m[1];
			$out['version'] = $m[2];
		}
		if ( '' === $out['featured'] && preg_match( '/^(.+?)\s+' . $feat . '(.+)$/iu', $t, $m ) ) {
			$t               = $m[1];
			$out['featured'] = $m[2];
		}
		$out['title'] = $t;
		return $out;
	}

	/** Names by role, each once, in the order they are credited. A tool such as Suno is nobody's name. */
	private static function roles( $song ) {
		$out = array();
		foreach ( Songpress_Songs::credits( (int) $song->id ) as $c ) {
			$n = trim( (string) $c->name );
			if ( '' !== $n && ! self::is_tool( $n ) && ! in_array( $n, $out[ $c->role ] ?? array(), true ) ) {
				$out[ $c->role ][] = $n;
			}
		}
		return $out;
	}

	private static function is_tool( $name ) {
		return class_exists( 'Songpress_NotPeople' ) ? Songpress_NotPeople::is( $name ) : (bool) preg_match( '/^suno(\s*ai|\.com)?$/i', trim( (string) $name ) );
	}

	/** The performing artist or band, or '' when there is none: the writers are not it, unlike in the player. */
	private static function artist( $song ) {
		$n = trim( (string) ( $song->artist ?? '' ) );
		if ( '' === $n && (int) ( $song->artist_id ?? 0 ) ) {
			$b = Songpress_Artists::get( (int) $song->artist_id );
			$n = $b ? trim( (string) $b->name ) : '';
		}
		if ( '' === $n ) {
			$r = self::roles( $song );
			$n = (string) ( $r['band'][0] ?? $r['artist'][0] ?? '' );
		}
		return self::is_tool( $n ) ? '' : $n;
	}

	/** Does SongPress have it as made with AI? Only a hint beside the question: the answer is the person's. */
	private static function ai( $song ) {
		$file = (int) ( $song->audio_id ?? 0 ) ? (string) wp_get_attachment_url( (int) $song->audio_id ) : (string) ( $song->audio_url ?? '' );
		return 'ai' === strtolower( trim( (string) ( $song->work_type ?? '' ) ) ) || '' !== trim( (string) ( $song->ai_prompt ?? '' ) ) || (bool) preg_match( '/(?<![a-z])suno(?![a-z])/i', rawurldecode( basename( $file ) ) );
	}

	/** 2027-01-15 as January 15, 2027. Anything else is shown as it was typed. */
	private static function day( $d ) {
		$d = trim( (string) $d );
		return preg_match( '/^(\d{4})-(\d\d)-(\d\d)/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? gmdate( 'F j, Y', gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ) ) : $d;
	}

	/** The cover as it was uploaded: WordPress keeps a smaller copy of a large picture and shows that one. */
	private static function cover_url( $song ) {
		if ( ! Songpress_Media::is_rollup( $song ) && (int) ( $song->art_id ?? 0 ) && function_exists( 'wp_get_original_image_url' ) ) {
			$u = (string) wp_get_original_image_url( (int) $song->art_id );
			if ( '' !== $u ) {
				return $u;
			}
		}
		return Songpress_Media::art_url( $song, 'full' );
	}

	/** Seconds of the version's own audio in SongPress, or 0 when it is not known. The WAV that is as long is the right one. */
	private static function length( $song ) {
		$m = (int) ( $song->audio_id ?? 0 ) ? wp_get_attachment_metadata( (int) $song->audio_id ) : array();
		return (float) ( is_array( $m ) ? ( $m['length'] ?? 0 ) : 0 );
	}

	/* ---------- ways in ---------- */

	/** The Release button at the end of a row in the Works list. Empty, but still there, where the version is out already. */
	public static function list_button( $song, $has_isrc ) {
		if ( ! Songpress_Caps::can_edit_song( (int) $song->id ) || self::is_over( $song, $has_isrc ) ) {
			return '<span class="songpress-rel"></span>';
		}
		return '<a class="songpress-rel" href="' . esc_url( self::url( $song->id ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: serial number, 2: song title */ __( 'Release %1$s %2$s', 'songpress' ), $song->serial, Songpress_Songs::display_title( $song ) ) ) . '">' . esc_html__( 'Release', 'songpress' ) . '</a>';
	}

	/** The link under the release check in the editor. */
	public static function editor_link( $song ) {
		return $song && 0 !== (int) $song->version_no ? '<p class="spe-kit"><a class="spe-btn" href="' . esc_url( self::url( $song->id ) ) . '">' . esc_html__( 'Release kit for DistroKid', 'songpress' ) . '</a></p>' : '';
	}
}
