<?php
/**
 * Settings > Register (Adam, 2027-01-01): every song that still misses an ASCAP, BMI, ISWC or MLC number, with the boxes to fill them in.
 * ASCAP, BMI and ISWC share one registration date and one tick, The MLC has its own. Ticked means: registered on that date, the number may
 * still come. A song leaves the list when all four numbers are in the work.
 *
 * Nothing is kept twice. The numbers and the two dates are the work's own publishing numbers (the editor's "ASCAP date" and "MLC date"), so
 * the editor, Money and Health see them, and a tick is the "Registration in progress" mark that Registrations and the guide use.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Register {

	const PER_PAGE = 50;
	const NUMBERS  = array( 'ascap' => 'ASCAP', 'bmi' => 'BMI', 'iswc' => 'ISWC', 'mlc' => 'MLC' );
	/** The two registrations: where the date is kept, and the societies its tick stands for. */
	const GROUPS   = array(
		'pro' => array( 'ascap_date', array( 'ascap', 'bmi', 'iswc' ) ),
		'mlc' => array( 'mlc_date', array( 'mlc' ) ),
	);

	public static function init() {
		add_action( 'wp_ajax_songpress_register_save', array( __CLASS__, 'ajax_save' ) );
	}

	private static function today() {
		return substr( (string) current_time( 'Y-m-d' ), 0, 10 );
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array( 'sp_page' => 'register' ) + $args, Songpress_Editor::list_url() );
	}

	/* ---------- what a song has ---------- */

	/** Pure, for a work of Songpress_Registrations::works(): the four numbers, and for each registration its date, its tick, and whether a number already proves it. */
	public static function values( $w ) {
		$o = array();
		foreach ( self::NUMBERS as $k => $l ) {
			$v       = (string) ( $w->codes[ $k ] ?? '' );
			$o[ $k ] = 'iswc' === $k && '' !== $v ? Songpress_Reconcile::iswc_fmt( Songpress_Merge::norm( $v ) ) : $v;
		}
		foreach ( self::GROUPS as $g => $d ) {
			$day = Songpress_Calendar::day( (string) ( $w->codes[ $d[0] ] ?? '' ) );
			$on  = false;
			foreach ( $d[1] as $k ) {
				$m = $w->marks[ $k ] ?? null;
				if ( $m && (int) $m->in_progress ) {
					$on  = true;
					$day = '' !== $day ? $day : substr( (string) $m->started_on, 0, 10 );
				}
			}
			$o[ $g . '_date' ]  = $day;
			$o[ $g . '_known' ] = '' !== $o[ 'mlc' === $g ? 'mlc' : 'ascap' ] || ( 'pro' === $g && '' !== $o['bmi'] );
			$o[ $g . '_on' ]    = $on || $o[ $g . '_known' ];
		}
		return $o;
	}

	/** Pure: the kinds of number a song still misses. */
	public static function missing( $w ) {
		return array_values( array_filter( array_keys( self::NUMBERS ), function ( $k ) use ( $w ) {
			return '' === trim( (string) ( $w->codes[ $k ] ?? '' ) );
		} ) );
	}

	/** Pure: entered without a title, so there is nothing to register yet. */
	public static function nameless( $w ) {
		return in_array( strtolower( trim( (string) $w->title, " \t\n\r\0\x0B()" ) ), array( '', 'untitled', 'starter' ), true );
	}

	/** Pure: which of the views (the buttons above the list) a song is in. None when all four numbers are in. */
	public static function views( $w ) {
		$no = self::missing( $w );
		if ( ! $no ) {
			return array();
		}
		if ( self::nameless( $w ) ) {
			return array( 'nameless' );
		}
		$o = array( 'all' );
		foreach ( $no as $k ) {
			$o[] = $k;
		}
		if ( array( 'bmi' ) === $no ) {
			$o[] = 'onlybmi';
		}
		foreach ( $no as $k ) {
			if ( ! empty( $w->marks[ $k ]->in_progress ) ) {
				$o[] = 'waiting';
				break;
			}
		}
		return $o;
	}

	private static function view_names() {
		return array(
			'all'      => __( 'All', 'songpress' ),
			'ascap'    => __( 'No ASCAP', 'songpress' ),
			'bmi'      => __( 'No BMI', 'songpress' ),
			'iswc'     => __( 'No ISWC', 'songpress' ),
			'mlc'      => __( 'No MLC', 'songpress' ),
			'onlybmi'  => __( 'Only BMI missing', 'songpress' ),
			'waiting'  => __( 'Registered, number to come', 'songpress' ),
			'nameless' => __( 'No title', 'songpress' ),
		);
	}

	/** Pure: released songs first, then by song number. */
	public static function sorted( array $works, $today ) {
		$rank = function ( $w ) use ( $today ) {
			return '' !== (string) $w->release && substr( (string) $w->release, 0, 10 ) <= $today ? 0 : 1;
		};
		usort( $works, function ( $a, $b ) use ( $rank ) {
			$r = $rank( $a ) - $rank( $b );
			return $r ? $r : strnatcmp( (string) $a->serial, (string) $b->serial );
		} );
		return $works;
	}

	/** Pure: does a song answer a search? Words in the title, the song number, or one of the numbers it has. */
	private static function found( $w, $q ) {
		if ( '' === $q || false !== mb_stripos( $w->title, $q ) || 0 === strpos( (string) $w->serial, $q ) ) {
			return true;
		}
		$n = Songpress_Merge::norm( $q );
		foreach ( strlen( $n ) >= 5 ? array_keys( self::NUMBERS ) : array() as $k ) {
			if ( false !== strpos( Songpress_Merge::norm( $w->codes[ $k ] ?? '' ), $n ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- saving ---------- */

	/** Pure: a typed number as it is kept, or null when it can't be one. */
	public static function tidy( $kind, $value ) {
		$n = Songpress_Merge::norm( $value );
		if ( '' === $n ) {
			return '';
		}
		if ( 'iswc' === $kind && preg_match( '/^\d{10}$/', $n ) ) {
			$n = 'T' . $n;
		}
		if ( ! Songpress_NumberFixes::fits( $kind, $n ) ) {
			return null;
		}
		return 'iswc' === $kind ? Songpress_Reconcile::iswc_fmt( $n ) : $n;
	}

	private static function wrong( $kind ) {
		if ( 'iswc' === $kind ) {
			return __( 'That is not an ISWC. It is a T and ten digits, like T-123.456.789-4, and the last digit has to fit the others.', 'songpress' );
		}
		return 'mlc' === $kind ? __( 'An MLC song code is six letters and digits.', 'songpress' ) : sprintf( /* translators: %s: ASCAP or BMI */ __( 'The %s number is only digits, 4 to 12 of them.', 'songpress' ), self::NUMBERS[ $kind ] );
	}

	/** Another song that has this number: "0725 Shooting Star", or ''. */
	private static function holder( $family_id, $kind, $value ) {
		global $wpdb;
		$n = Songpress_Merge::norm( $value );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT s.id, s.family_id, s.serial, i.value FROM ' . Songpress_Install::table( 'identifiers' ) . ' i JOIN ' . Songpress_Install::table( 'songs' ) . ' s ON s.id = i.song_id WHERE i.kind = %s AND s.family_id <> %d ORDER BY s.version_no, s.id', $kind, (int) $family_id ) ) as $r ) { // phpcs:ignore WordPress.DB
			if ( $n === Songpress_Merge::norm( $r->value ) ) {
				$s = Songpress_Songs::get( (int) $r->id );
				return trim( $r->serial . ' ' . ( $s ? Songpress_Songs::display_title( $s ) : '' ) );
			}
		}
		return '';
	}

	private static function work( $family_id ) {
		return Songpress_Registrations::works( array( (int) $family_id ) )[0] ?? null;
	}

	/**
	 * Save what was changed in one song's row. $new: the boxes that changed; $was: what they showed before, so a change made somewhere
	 * else in the meantime is never written over. Returns array( w: the song as it is now or null, and, when nothing was saved, error, the
	 * boxes it is about, ask: true when saving again goes ahead ).
	 */
	public static function save( $family_id, array $new, array $was, $sure = false ) {
		$w = self::work( $family_id );
		if ( ! $w ) {
			return array( 'w' => null, 'error' => __( 'This song is no longer in SongPress.', 'songpress' ), 'at' => array() );
		}
		$has   = self::values( $w );
		$codes = array();
		$dates = array();
		$ticks = array();
		foreach ( self::NUMBERS as $k => $l ) {
			if ( ! array_key_exists( $k, $new ) ) {
				continue;
			}
			$v = self::tidy( $k, $new[ $k ] );
			if ( null === $v ) {
				return array( 'w' => $w, 'error' => self::wrong( $k ), 'at' => array( $k ) );
			}
			if ( Songpress_Merge::norm( $v ) === Songpress_Merge::norm( $has[ $k ] ) ) {
				continue; // it is like that already
			}
			if ( Songpress_Merge::norm( $was[ $k ] ?? '' ) !== Songpress_Merge::norm( $has[ $k ] ) ) {
				return array( 'w' => $w, 'error' => __( 'This song was changed somewhere else. Load the page again to see it as it is now.', 'songpress' ), 'at' => array( $k ) );
			}
			$codes[ $k ] = $v;
		}
		foreach ( self::GROUPS as $g => $d ) {
			if ( array_key_exists( $g . '_date', $new ) ) {
				$typed = trim( (string) $new[ $g . '_date' ] );
				$day   = Songpress_Calendar::day( $typed );
				if ( '' !== $typed && '' === $day ) {
					return array( 'w' => $w, 'error' => __( 'That date can\'t be read. Type it like 2027-01-31.', 'songpress' ), 'at' => array( $g . '_date' ) );
				}
				$dates[ $g ] = $day;
			}
			if ( array_key_exists( $g . '_on', $new ) ) {
				$ticks[ $g ] = (bool) $new[ $g . '_on' ];
			}
		}
		$song = Songpress_Songs::original_id( (int) $w->family_id );
		$song = $song ? $song : (int) $w->id; // a song whose versions have no original
		$set  = array();
		$mine = array();
		foreach ( Songpress_Songs::identifiers( $song ) as $r ) {
			if ( '' !== trim( (string) $r->value ) ) {
				$mine[ $r->kind ][] = trim( (string) $r->value );
			}
		}
		foreach ( $codes as $k => $v ) {
			$old = Songpress_Merge::norm( $has[ $k ] );
			$out = array();
			$hit = false;
			foreach ( $mine[ $k ] ?? array() as $x ) { // only the number shown is changed: a second one of that kind stays
				if ( '' !== $old && ! $hit && Songpress_Merge::norm( $x ) === $old ) {
					$hit = true;
					$x   = $v;
				}
				if ( '' !== $x ) {
					$out[ Songpress_Merge::norm( $x ) ] = $x;
				}
			}
			if ( '' !== $v && ! $hit ) {
				$out = array( Songpress_Merge::norm( $v ) => $v ) + $out;
			}
			if ( '' === $v && ! $hit ) {
				return array( 'w' => $w, 'error' => __( 'This number is on a version of the song. Open the version to take it off.', 'songpress' ), 'at' => array( $k ) );
			}
			$other = '' !== $v && ! $sure ? self::holder( (int) $w->family_id, $k, $v ) : '';
			if ( '' !== $other ) {
				return array( 'w' => $w, 'error' => sprintf( /* translators: 1: ASCAP, BMI, ISWC or MLC, 2: another song's number and title */ __( '%2$s already has this %1$s number. Save again if it belongs on this song too.', 'songpress' ), self::NUMBERS[ $k ], $other ), 'at' => array( $k ), 'ask' => true );
			}
			$set[ $k ] = array_values( $out );
		}
		foreach ( self::GROUPS as $g => $d ) {
			if ( ! empty( $ticks[ $g ] ) && '' === ( $dates[ $g ] ?? $has[ $g . '_date' ] ) ) {
				$dates[ $g ] = self::today(); // ticked without a day: registered today
			}
			$kept = Songpress_Calendar::day( $mine[ $d[0] ][0] ?? '' );
			$day  = $dates[ $g ] ?? ( ! empty( $ticks[ $g ] ) ? $has[ $g . '_date' ] : $kept ); // a ticked song keeps its day in the work too
			if ( $day !== $kept ) {
				$set[ $d[0] ] = '' === $day ? array() : array( $day );
			}
		}
		if ( $set ) {
			global $wpdb;
			Songpress_Songs::set_work_codes( $song, $set ); // the save path the editor's numbers take: history, versions, and the money a minute later
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Songpress_Install::table( 'songs' ) . ' SET revision = revision + 1, updated_at = %s WHERE id = %d', current_time( 'mysql', true ), $song ) ); // phpcs:ignore WordPress.DB -- an editor open on this song sees that it was saved elsewhere
			Songpress_Songs::sync_shared( $song );
			$w = self::work( $family_id );
		}
		$after = self::values( $w );
		foreach ( self::GROUPS as $g => $d ) {
			foreach ( $d[1] as $k ) {
				$m    = $w->marks[ $k ] ?? null;
				$is   = $m && (int) $m->in_progress;
				$want = isset( $ticks[ $g ] ) ? $ticks[ $g ] && ( $is || '' === $after[ $k ] ) : $is;
				$day  = $after[ $g . '_date' ];
				if ( $want !== (bool) $is || ( $want && '' !== $day && $day !== substr( (string) $m->started_on, 0, 10 ) && ( isset( $dates[ $g ] ) || isset( $ticks[ $g ] ) ) ) ) {
					Songpress_Registrations::mark( (int) $w->family_id, $k, $want, $day, $m->reference ?? '', $m->note ?? '' );
				}
			}
		}
		return array( 'w' => self::work( $family_id ) );
	}

	public static function ajax_save() {
		if ( ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'songpress_register_save' ) ) {
			wp_send_json_error( array( 'msg' => __( 'This page was open for too long. Load it again, then save.', 'songpress' ) ), 403 );
		}
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'msg' => __( 'Not allowed.', 'songpress' ) ), 403 );
		}
		$r = self::save( absint( $_POST['family'] ?? 0 ), self::posted( 'new' ), self::posted( 'was' ), ! empty( $_POST['sure'] ) );
		if ( isset( $r['error'] ) ) {
			wp_send_json_error( array( 'msg' => $r['error'], 'at' => $r['at'], 'ask' => ! empty( $r['ask'] ) ) );
		}
		check_admin_referer( 'songpress_register_save' ); // the activity log takes its line from this
		$views = $r['w'] ? self::views( $r['w'] ) : array();
		wp_send_json_success( array( 'in' => $views, 'row' => $views ? self::row( $r['w'] ) : self::gone( $r['w'] ) ) );
	}

	private static function posted( $name ) {
		$in = json_decode( (string) wp_unslash( $_POST[ $name ] ?? '' ), true ); // phpcs:ignore WordPress.Security -- each value is checked in save()
		return array_filter( is_array( $in ) ? $in : array(), 'is_scalar' );
	}

	private static function allowed() {
		return Songpress_Caps::can( 'registrations' ) && Songpress_Caps::can( 'edit_any' );
	}

	/* ---------- the page ---------- */

	private static function box( $name, $value, $label, $extra = '' ) {
		return '<input type="text" data-k="' . esc_attr( $name ) . '" data-was="' . esc_attr( $value ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '" autocomplete="off" autocapitalize="characters" spellcheck="false"' . $extra . '>';
	}

	private static function day_box( $g, array $v ) {
		$who = 'mlc' === $g ? 'MLC' : 'ASCAP / BMI / ISWC';
		$on  = $v[ $g . '_on' ];
		return '<span class="sprg-reg"><input type="checkbox" data-k="' . esc_attr( $g ) . '_on" data-was="' . ( $on ? 1 : 0 ) . '"' . ( $on ? ' checked' : '' ) . ( $v[ $g . '_known' ] ? ' disabled title="' . esc_attr__( 'Registered: the number is in', 'songpress' ) . '"' : '' )
			. ' aria-label="' . esc_attr( sprintf( /* translators: %s: society */ __( 'Registered with %s', 'songpress' ), $who ) ) . '">'
			. '<input type="date" data-k="' . esc_attr( $g ) . '_date" data-was="' . esc_attr( $v[ $g . '_date' ] ) . '" value="' . esc_attr( $v[ $g . '_date' ] ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: society */ __( 'Date registered with %s', 'songpress' ), $who ) ) . '"></span>';
	}

	private static function name( $w ) {
		$t = trim( (string) $w->title );
		return '<a href="' . esc_url( Songpress_Editor::edit_url( (int) $w->id ) ) . '"><b>' . esc_html( $w->serial ) . '</b> ' . esc_html( '' !== $t ? $t : __( '(no title)', 'songpress' ) ) . '</a>';
	}

	/** One song: its four numbers and the two registrations. */
	public static function row( $w ) {
		$v   = self::values( $w );
		$rel = substr( (string) $w->release, 0, 10 );
		$o   = '<div class="sprg-row" data-fam="' . (int) $w->family_id . '" data-in="' . esc_attr( implode( ' ', self::views( $w ) ) ) . '"><div class="sprg-name">' . self::name( $w );
		if ( '' !== $rel ) {
			$o .= '<small>' . esc_html( sprintf( $rel <= self::today() ? /* translators: %s: date */ __( 'Released %s', 'songpress' ) : /* translators: %s: date */ __( 'Comes out %s', 'songpress' ), date_i18n( 'M j, Y', strtotime( $rel . ' 12:00:00 UTC' ) ) ) ) . '</small>';
		}
		$o .= '</div>';
		foreach ( array( 'ascap', 'bmi', 'iswc' ) as $k ) {
			$o .= '<label class="sprg-' . $k . ( '' === $v[ $k ] ? ' no' : '' ) . '"><span>' . self::NUMBERS[ $k ] . '</span>' . self::box( $k, $v[ $k ], self::NUMBERS[ $k ], in_array( $k, array( 'ascap', 'bmi' ), true ) ? ' inputmode="numeric"' : '' ) . '</label>';
		}
		$o .= '<div class="sprg-d"><span>' . esc_html__( 'Registered on', 'songpress' ) . '</span>' . self::day_box( 'pro', $v ) . '</div>'
			. '<label class="sprg-mlc' . ( '' === $v['mlc'] ? ' no' : '' ) . '"><span>MLC</span>' . self::box( 'mlc', $v['mlc'], 'MLC' ) . '</label>'
			. '<div class="sprg-d"><span>' . esc_html__( 'MLC registered on', 'songpress' ) . '</span>' . self::day_box( 'mlc', $v ) . '</div>'
			. '<button type="button" class="spe-save sprg-save" disabled>' . esc_html__( 'Save', 'songpress' ) . '</button><p class="sprg-say" role="status"></p></div>';
		return $o;
	}

	/** What takes a row's place when all four numbers are in. */
	private static function gone( $w ) {
		return '<div class="sprg-row gone" data-in=""><div class="sprg-name">' . ( $w ? self::name( $w ) : '' ) . '</div><p class="sprg-say ok" role="status">' . esc_html__( 'All four numbers are in, so this song is off the list.', 'songpress' ) . '</p></div>';
	}

	public static function render() {
		if ( ! self::allowed() ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$view  = sanitize_key( $_GET['rv'] ?? 'all' ); // phpcs:ignore WordPress.Security.NonceVerification
		$names = self::view_names();
		$view  = isset( $names[ $view ] ) ? $view : 'all';
		$q     = trim( sanitize_text_field( wp_unslash( $_GET['rq'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$n     = array_fill_keys( array_keys( $names ), 0 );
		$list  = array();
		foreach ( Songpress_Registrations::works() as $w ) {
			$in = self::views( $w );
			foreach ( $in as $k ) {
				$n[ $k ]++;
			}
			if ( in_array( $view, $in, true ) && self::found( $w, $q ) ) {
				$list[] = $w;
			}
		}
		$list  = self::sorted( $list, self::today() );
		$pages = max( 1, (int) ceil( count( $list ) / self::PER_PAGE ) );
		$pg    = min( $pages, max( 1, absint( $_GET['rp'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$keep  = array( 'rv' => $view ) + ( '' !== $q ? array( 'rq' => rawurlencode( $q ) ) : array() );

		$o = '<div class="songpress sp-app sp-editor sprg" id="sprg" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'songpress_register_save' ) ) . '" data-today="' . esc_attr( self::today() ) . '"'
			. ' data-saved="' . esc_attr__( 'Saved.', 'songpress' ) . '" data-lost="' . esc_attr__( 'Not saved. Check the connection and press Save again.', 'songpress' ) . '">'
			. '<div class="spe-top"><h2>' . esc_html__( 'Register', 'songpress' ) . '</h2></div>'
			. '<p class="spe-help">' . esc_html__( 'Songs that still miss an ASCAP, BMI, ISWC or MLC number, released songs first. Tick the box when a song is registered and set the date, and type the numbers as they come. A green tick means a number is already in. A song leaves the list when all four are.', 'songpress' ) . '</p>'
			. '<p class="spr-tabs">';
		foreach ( $names as $k => $l ) {
			$o .= '<a class="spe-btn' . ( $k === $view ? ' on" aria-current="true' : '' ) . '" href="' . esc_url( self::url( array( 'rv' => $k ) ) ) . '">' . esc_html( $l ) . ' <i data-n="' . esc_attr( $k ) . '">' . (int) $n[ $k ] . '</i></a> ';
		}
		$o .= '</p><form method="get" action="' . esc_url( Songpress_Editor::list_url() ) . '" class="sprg-find">';
		$qs = (string) wp_parse_url( Songpress_Editor::list_url(), PHP_URL_QUERY );
		parse_str( $qs, $own );
		foreach ( array( 'sp_page' => 'register', 'rv' => $view ) + $own as $k => $v ) { // a site without pretty addresses keeps its page id
			$o .= is_scalar( $v ) ? '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">' : '';
		}
		$o .= '<input type="search" name="rq" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Title or number', 'songpress' ) . '" aria-label="' . esc_attr__( 'Find a song on this list', 'songpress' ) . '"> <button class="spe-btn" type="submit">' . esc_html__( 'Find', 'songpress' ) . '</button>'
			. ( '' !== $q ? ' <a class="spe-btn" href="' . esc_url( self::url( array( 'rv' => $view ) ) ) . '">' . esc_html__( 'Show all', 'songpress' ) . '</a>' : '' ) . '</form>';
		if ( ! $list ) {
			return $o . '<p class="spe-help">' . esc_html( '' !== $q ? __( 'No song on this list fits that.', 'songpress' ) : __( 'Nothing here.', 'songpress' ) ) . '</p></div>';
		}
		$nav = '';
		if ( $pages > 1 ) {
			$nav = '<nav class="sprg-pages" aria-label="' . esc_attr__( 'Pages', 'songpress' ) . '">'
				. ( $pg > 1 ? '<a class="spe-btn" href="' . esc_url( self::url( $keep + array( 'rp' => $pg - 1 ) ) ) . '">' . esc_html__( 'Previous', 'songpress' ) . '</a>' : '' )
				. '<span>' . esc_html( sprintf( /* translators: 1: page, 2: pages */ __( 'Page %1$d of %2$d', 'songpress' ), $pg, $pages ) ) . '</span>'
				. ( $pg < $pages ? '<a class="spe-btn" href="' . esc_url( self::url( $keep + array( 'rp' => $pg + 1 ) ) ) . '">' . esc_html__( 'Next', 'songpress' ) . '</a>' : '' ) . '</nav>';
		}
		$o .= '<div class="sprg-list"><div class="sprg-head" aria-hidden="true"><span>' . esc_html__( 'Song', 'songpress' ) . '</span><span>ASCAP</span><span>BMI</span><span>ISWC</span><span>' . esc_html__( 'Registered on', 'songpress' ) . '</span><span>MLC</span><span>' . esc_html__( 'MLC registered on', 'songpress' ) . '</span><span></span></div>';
		foreach ( array_slice( $list, ( $pg - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $w ) {
			$o .= self::row( $w );
		}
		$js = SONGPRESS_DIR . 'assets/register.js';
		return $o . '</div>' . $nav . '</div>' . Songpress_Editor::date_js() . ( is_readable( $js ) ? '<script>' . file_get_contents( $js ) . '</script>' : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
