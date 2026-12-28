<?php
defined( 'ABSPATH' ) || exit;

/**
 * Quick edits on the phone: the lyrics (all three levels: lyrics, chords and lyrics, ChordPro) and the notes of one work,
 * on a full-screen form with Save and Cancel. Only Writers and above (anyone who can create works), and only on works
 * they can edit: a Writer on the works they are credited on, a Manager on any. Everything else stays on the desktop.
 * Lyrics saved on an original work reach the versions that still have its words, as the desktop editor does. A version that is
 * not ticked Unique shows its original's words, so there they can be read but not changed; its notes are its own.
 */
class Songpress_PhoneEdit {

	const FIELDS = array( 'lyrics', 'chords_lyrics', 'chordpro', 'notes' );

	public static function init() {
		add_action( 'admin_post_songpress_phone_edit', array( __CLASS__, 'handle' ) );
	}

	/** May the signed-in person edit this work on the phone? */
	public static function allowed( $id ) {
		return Songpress_Caps::can( 'create' ) && Songpress_Caps::can_edit_song( (int) $id );
	}

	/** The Edit button on a work, on the phone. */
	public static function button( $id ) {
		if ( ! Songpress_Caps::is_phone() || ! self::allowed( $id ) ) {
			return '';
		}
		return '<a class="songpress-editlink songpress-pedit-btn" href="' . esc_url( add_query_arg( 'sp_pedit', 1, remove_query_arg( array( 'sp_saved', 'sp_err' ) ) ) ) . '">' . esc_html__( 'Edit lyrics and notes', 'songpress' ) . '</a>';
	}

	/**
	 * What to save, and what clashes. $opened holds the md5 of each field as the form showed it; a field you changed
	 * (yours differs from what you opened) is saved, unless someone else changed it too since (the work differs from
	 * what you opened), which is a clash. Fields you left alone keep whatever is in the work now. Pure.
	 */
	public static function plan( array $opened, array $mine, array $now ) {
		$save  = array();
		$clash = array();
		foreach ( self::FIELDS as $f ) {
			if ( ! array_key_exists( $f, $mine ) ) {
				continue;
			}
			$o  = (string) ( $opened[ $f ] ?? '' );
			$mv = (string) $mine[ $f ];
			$nv = (string) ( $now[ $f ] ?? '' );
			if ( md5( $mv ) === $o || $mv === $nv ) {
				continue; // not changed here, or already the same
			}
			if ( md5( $nv ) !== $o ) {
				$clash[] = $f;
			}
			$save[ $f ] = $mv;
		}
		return array( $save, $clash );
	}

	private static function stash_key( $id ) {
		return 'songpress_pedit_' . get_current_user_id() . '_' . (int) $id;
	}

	public static function render( $id ) {
		$s = Songpress_Songs::get( (int) $id );
		if ( ! $s || ! self::allowed( $id ) ) {
			return '<p class="songpress-note">' . esc_html__( 'You cannot edit that work.', 'songpress' ) . '</p>';
		}
		$back  = remove_query_arg( array( 'sp_pedit', 'sp_err', 'sp_saved' ) );
		$vals  = array();
		foreach ( self::FIELDS as $f ) {
			$vals[ $f ] = (string) $s->$f;
		}
		$mine  = get_transient( self::stash_key( $id ) ); // what you typed, kept when someone else saved first
		$clash = is_array( $mine ) && isset( $_GET['sp_err'] ); // phpcs:ignore WordPress.Security.NonceVerification -- only a message.
		$locked  = Songpress_Songs::not_mine( $s );
		$typed   = $locked ? get_transient( self::stash_key( $id ) . '_w' ) : false; // words typed where this person can't change them: shown so they can be copied
		$typed   = is_array( $typed ) && isset( $_GET['sp_err'] ) ? $typed : array(); // phpcs:ignore WordPress.Security.NonceVerification -- only a message.
		$o     = '<div class="songpress-pedit"><div class="songpress-pedit-top"><a class="songpress-pedit-cancel" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'songpress' ) . '</a><h2>' . esc_html( Songpress_Songs::display_title( $s ) ) . '</h2></div>';
		if ( $typed ) {
			$o .= '<p class="songpress-note bad">' . esc_html__( 'The words were not saved, because this version shares them with its original work, which you cannot change. What you typed is below, so you can copy it.', 'songpress' ) . '</p>';
			$clash = false;
		}
		if ( $clash ) {
			$o .= '<p class="songpress-note bad">' . esc_html__( 'Someone else saved this work while you were editing. Your text is below and theirs is now in the work. Save again to keep yours.', 'songpress' ) . '</p>';
		}
		$o .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_phone_edit', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="songpress_phone_edit"><input type="hidden" name="song_id" value="' . (int) $s->id . '"><input type="hidden" name="sp_return" value="' . esc_attr( $back ) . '">';
		list( $kind ) = Songpress_Songs::best_chart( $s );
		$labels = array(
			'lyrics'        => array( __( 'Lyrics', 'songpress' ), '' ),
			'chords_lyrics' => array( __( 'Chords and lyrics', 'songpress' ), __( 'Chords on the line above the words.', 'songpress' ) ),
			'chordpro'      => array( 'ChordPro', __( 'Chords in brackets where they fall, like [G]Walked along the [C]river.', 'songpress' ) ),
			'notes'         => array( __( 'Notes', 'songpress' ), '' ),
		);
		foreach ( $labels as $f => $l ) {
			$show = $clash ? (string) ( $mine[ $f ] ?? '' ) : $vals[ $f ];
			$read = in_array( $f, $locked, true );
			if ( $read && isset( $typed[ $f ] ) ) {
				$show = (string) $typed[ $f ];
			}
			if ( $read ) {
				$l[1] = __( 'Shared with the original work, which you cannot change.', 'songpress' );
			}
			$open = 'notes' === $f || $f === $kind || ( 'none' === $kind && 'lyrics' === $f ) || '' !== trim( $show );
			$o   .= '<details class="songpress-pedit-f"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $l[0] ) . '</summary>' . ( '' !== $l[1] ? '<p class="songpress-pedit-help">' . esc_html( $l[1] ) . '</p>' : '' )
				. '<input type="hidden" name="base_' . esc_attr( $f ) . '" value="' . esc_attr( md5( $vals[ $f ] ) ) . '">'
				. '<textarea ' . ( $read ? 'readonly' : 'name="' . esc_attr( $f ) . '"' ) . ' rows="' . ( 'notes' === $f ? 6 : 14 ) . '" spellcheck="' . ( 'chordpro' === $f || 'chords_lyrics' === $f ? 'false' : 'true' ) . '" autocapitalize="sentences">' . esc_textarea( $show ) . '</textarea></details>';
		}
		$o .= '<div class="songpress-pedit-bar"><a class="songpress-btn2" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'songpress' ) . '</a> <button class="songpress-btn" type="submit">' . esc_html__( 'Save', 'songpress' ) . '</button></div></form></div>' . '<script src="' . esc_url( SONGPRESS_URL . 'assets/writing-tools.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
		return $o;
	}

	public static function handle() {
		check_admin_referer( 'songpress_phone_edit' );
		$id = absint( $_POST['song_id'] ?? 0 );
		if ( ! $id || ! self::allowed( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$free = Songpress_Songs::lock_family( $id ); // a version's words are its original's too, so one save at a time in the family
		$s    = Songpress_Songs::get( $id );
		$ret  = isset( $_POST['sp_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sp_return'] ) ), '' ) : '';
		$ret  = '' !== $ret ? $ret : Songpress_Editor::list_url();
		$posted = array();
		$opened = array();
		$now    = array();
		foreach ( self::FIELDS as $f ) {
			if ( isset( $_POST[ $f ] ) ) {
				$posted[ $f ] = str_replace( "\r\n", "\n", (string) $_POST[ $f ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned just below, as the desktop editor cleans it.
			}
			$opened[ $f ] = sanitize_key( wp_unslash( $_POST[ 'base_' . $f ] ?? '' ) );
			$now[ $f ]    = (string) $s->$f;
		}
		$mine = Songpress_Songs::sanitize( $posted );
		$own  = array();
		$words = array_flip( Songpress_Songs::not_mine( $s ) );
		if ( $words ) { // its words are the original's too, and not this person's to change: anything typed on them is handed back, not saved and not lost
			list( $own ) = self::plan( $opened, array_intersect_key( $mine, $words ), $now );
			$mine = array_diff_key( $mine, $words );
		}
		list( $set, $clash ) = self::plan( $opened, $mine, $now );
		$stash = self::stash_key( $id );
		if ( ! $free || ( $clash && false === get_transient( $stash ) ) ) { // the second Save after a clash keeps yours
			Songpress_Songs::unlock_family();
			set_transient( $stash, array_merge( $now, $mine ), HOUR_IN_SECONDS );
			wp_safe_redirect( add_query_arg( array( 'sp_pedit' => 1, 'sp_err' => 'clash' ), $ret ) );
			exit;
		}
		delete_transient( $stash );
		if ( $set ) {
			Songpress_Songs::update( $id, $set );
			if ( array_filter( array_keys( $set ), array( 'Songpress_Fields', 'goes_down' ) ) ) {
				Songpress_Songs::sync_shared( $id );
			}
		}
		if ( $own ) {
			Songpress_Songs::unlock_family();
			set_transient( $stash . '_w', $own, HOUR_IN_SECONDS );
			wp_safe_redirect( add_query_arg( array( 'sp_pedit' => 1, 'sp_err' => 'original' ), $ret ) );
			exit;
		}
		delete_transient( $stash . '_w' );
		Songpress_Songs::unlock_family();
		wp_safe_redirect( add_query_arg( 'sp_saved', 1, $ret ) );
		exit;
	}
}
