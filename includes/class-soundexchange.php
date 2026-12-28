<?php
defined( 'ABSPATH' ) || exit;

/**
 * SoundExchange: where each recording stands there. SoundExchange pays for recordings, not songs, so a filing belongs to one ISRC
 * and not to a work: it is kept under the ISRC itself and follows that number when it moves to another version. The other
 * registries keep one status for the whole work (Songpress_Registrations). Nothing here changes a work or any money.
 */
class Songpress_SoundExchange {

	const SOCIETY  = 'soundexch';
	const PER_PAGE = 200;

	public static function init() {
		add_action( 'admin_post_songpress_soundex_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_songpress_soundex_bulk', array( __CLASS__, 'handle_bulk' ) );
	}

	private static function t() {
		return Songpress_Install::table( 'recording_filings' );
	}

	/** The three things a recording can be. The keys are what the table holds ('none' is no state at all). */
	public static function states() {
		return array( 'none' => __( 'Not filed', 'songpress' ), 'progress' => __( 'In progress', 'songpress' ), 'filed' => __( 'Registered', 'songpress' ) );
	}

	public static function color( $state ) {
		return array( 'filed' => 'green', 'progress' => 'gold' )[ $state ] ?? 'red';
	}

	private static function today() {
		return substr( (string) current_time( 'Y-m-d' ), 0, 10 );
	}

	/** A real calendar day as YYYY-MM-DD, or ''. */
	private static function day( $v ) {
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( (string) $v ), $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[0] : '';
	}

	/** What is written down: ISRC => row. With codes given, only those. */
	private static function rows( $codes = null ) {
		global $wpdb;
		$where = '';
		if ( null !== $codes ) {
			$codes = array_values( array_unique( array_filter( array_map( array( 'Songpress_Isrc', 'norm' ), (array) $codes ) ) ) );
			if ( ! $codes ) {
				return array();
			}
			$where = $wpdb->prepare( ' AND isrc IN (' . implode( ',', array_fill( 0, count( $codes ), '%s' ) ) . ')', $codes ); // phpcs:ignore WordPress.DB
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::t() . $wpdb->prepare( ' WHERE society = %s', self::SOCIETY ) . $where ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ (string) $r->isrc ] = $r;
		}
		return $out;
	}

	/** A row (or none) as the screens use it. days: how long it has been in progress. */
	private static function shape( $code, $r ) {
		$state = $r && isset( self::states()[ (string) $r->state ] ) ? (string) $r->state : 'none';
		return array(
			'isrc'    => (string) $code,
			'state'   => $state,
			'started' => $r ? self::day( $r->started_on ) : '',
			'filed'   => $r ? self::day( $r->filed_on ) : '',
			'ref'     => $r ? (string) $r->reference : '',
			'note'    => $r ? (string) $r->note : '',
			'days'    => $r && 'progress' === $state ? Songpress_Registrations::days_since( self::day( $r->started_on ), strtotime( self::today() . ' 00:00:00 UTC' ) ) : null,
		);
	}

	/** Where one ISRC stands, however it is written. */
	public static function status( $isrc ) {
		$code = Songpress_Isrc::norm( $isrc );
		return self::shape( $code, self::rows( array( $code ) )[ $code ] ?? null );
	}

	/**
	 * Every recording: one per ISRC a work holds, in serial order, then filings whose ISRC no work holds any more (id 0).
	 * Each is shape() with id, serial, title, artist and release. An ISRC on two works is one recording, shown once, on the first
	 * version that has it (Health lists the repeats).
	 */
	public static function recordings() {
		global $wpdb;
		$s    = Songpress_Install::table( 'songs' );
		$i    = Songpress_Install::table( 'identifiers' );
		$rows = self::rows();
		$out  = array();
		foreach ( (array) $wpdb->get_results( "SELECT i.value, s.id, s.version_no, s.serial, s.title, s.release_title, s.artist, s.release_date FROM {$i} i JOIN {$s} s ON s.id = i.song_id WHERE i.kind = 'isrc' AND s.archived_at IS NULL ORDER BY ( s.version_no = 0 ), s.serial, i.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$code = Songpress_Isrc::norm( $r->value );
			if ( '' === $code || isset( $out[ $code ] ) ) {
				continue;
			}
			$out[ $code ] = self::shape( $code, $rows[ $code ] ?? null ) + array(
				'id'      => (int) $r->id,
				'serial'  => (string) $r->serial,
				'title'   => '' !== trim( (string) $r->release_title ) ? trim( (string) $r->release_title ) : (string) $r->title,
				'artist'  => trim( (string) $r->artist ),
				'release' => substr( trim( (string) $r->release_date ), 0, 10 ),
			);
		}
		uasort( $out, function ( $a, $b ) {
			return strnatcmp( $a['serial'], $b['serial'] );
		} );
		foreach ( $rows as $code => $r ) {
			if ( ! isset( $out[ $code ] ) ) {
				$out[ $code ] = self::shape( $code, $r ) + array( 'id' => 0, 'serial' => '', 'title' => '', 'artist' => '', 'release' => '' );
			}
		}
		return array_values( $out );
	}

	/** Released versions with no ISRC: nothing can be filed for them until they have one. array( id, serial, title ). */
	public static function no_isrc() {
		global $wpdb;
		$s   = Songpress_Install::table( 'songs' );
		$i   = Songpress_Install::table( 'identifiers' );
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT s.* FROM {$s} s WHERE s.version_no > 0 AND s.archived_at IS NULL AND s.release_date IS NOT NULL AND s.release_date <> '' AND NOT EXISTS (SELECT 1 FROM {$i} i WHERE i.song_id = s.id AND i.kind = 'isrc' AND TRIM(i.value) <> '') ORDER BY s.serial" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( 'released' === Songpress_Registrations::release_state( $r, self::today() ) ) {
				$out[] = array( (int) $r->id, (string) $r->serial, '' !== trim( (string) $r->release_title ) ? trim( (string) $r->release_title ) : (string) $r->title );
			}
		}
		return $out;
	}

	/** How many of the recordings on works stand at each state. */
	public static function counts( $list = null ) {
		$n = array_fill_keys( array_keys( self::states() ), 0 );
		foreach ( null === $list ? self::recordings() : $list as $r ) {
			if ( $r['id'] ) {
				$n[ $r['state'] ]++;
			}
		}
		return $n;
	}

	/**
	 * Write down where one ISRC stands. $with holds only what is being changed: started and filed (days), ref, note.
	 * What it leaves out stays as it was. A filing in progress with no start day gets today; a registration may have no day,
	 * since it may not be known. Back to not filed drops both days, and with nothing else written the row goes away.
	 * False when there is no ISRC or no such state.
	 */
	public static function set( $isrc, $state, array $with = array() ) {
		global $wpdb;
		$code = Songpress_Isrc::norm( $isrc );
		if ( '' === $code || strlen( $code ) > 24 || ! isset( self::states()[ $state ] ) ) {
			return false;
		}
		$old = self::rows( array( $code ) )[ $code ] ?? null;
		$now = $with + self::shape( $code, $old );
		$on  = 'none' === $state ? '' : self::day( $now['started'] );
		$row = array(
			'state'      => 'none' === $state ? '' : $state,
			'started_on' => '' !== $on ? $on : ( 'progress' === $state ? self::today() : null ),
			'filed_on'   => 'filed' === $state && '' !== self::day( $now['filed'] ) ? self::day( $now['filed'] ) : null,
			'reference'  => mb_substr( trim( (string) $now['ref'] ), 0, 191 ),
			'note'       => trim( (string) $now['note'] ),
			'updated_at' => current_time( 'mysql' ),
			'updated_by' => get_current_user_id(),
		);
		if ( '' === $row['state'] . $row['reference'] . $row['note'] ) {
			if ( $old ) {
				$wpdb->delete( self::t(), array( 'id' => (int) $old->id ) );
			}
			return true;
		}
		if ( $old ) {
			return false !== $wpdb->update( self::t(), $row, array( 'id' => (int) $old->id ) );
		}
		return false !== $wpdb->insert( self::t(), $row + array( 'isrc' => $code, 'society' => self::SOCIETY ) );
	}

	/**
	 * The same state for several ISRCs at once, keeping each one's reference and note. $date is the day they were started or
	 * registered; with none, a day already kept stays. Codes neither on a work nor filed are left out. Returns how many were set.
	 */
	public static function set_many( array $codes, $state, $date = '' ) {
		$known = array_column( self::recordings(), null, 'isrc' );
		$with  = '' !== self::day( $date ) ? array( 'progress' === $state ? 'started' : 'filed' => self::day( $date ) ) : array();
		$n     = 0;
		foreach ( array_unique( array_map( array( 'Songpress_Isrc', 'norm' ), $codes ) ) as $code ) {
			if ( isset( $known[ $code ] ) && self::set( $code, $state, $with ) ) {
				++$n;
			}
		}
		return $n;
	}

	/* ---------- handlers ---------- */

	/** Back to the list with a message, and anything more for its address. */
	public static function back( $in, $msg, array $more = array() ) {
		$ret  = isset( $in['sp_return'] ) && is_string( $in['sp_return'] ) ? wp_validate_redirect( esc_url_raw( $in['sp_return'] ), '' ) : '';
		$args = array( 'sp_page' => 'registrations', 'rf' => 'soundex', 'sx' => self::tab( $in['sx'] ?? '' ) ) + ( '' !== $msg ? array( 'r_ok' => rawurlencode( $msg ) ) : array() ) + $more;
		if ( ! empty( $in['one'] ) && is_string( $in['one'] ) ) {
			$args['isrc'] = Songpress_Isrc::norm( $in['one'] );
		}
		wp_safe_redirect( add_query_arg( $args, self::bare( '' !== $ret ? $ret : Songpress_Editor::list_url() ) ) );
		exit;
	}

	/** What was sent, once the nonce and the right to change registrations are checked. */
	public static function posted( $nonce ) {
		check_admin_referer( $nonce );
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- cleaned by the handlers.
	}

	private static function word( $in, $k ) {
		return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? sanitize_text_field( (string) $in[ $k ] ) : '';
	}

	public static function handle_save() {
		$in    = self::posted( 'songpress_soundex_save' );
		$code  = Songpress_Isrc::norm( self::word( $in, 'isrc' ) );
		$state = sanitize_key( self::word( $in, 'state' ) );
		$ok    = in_array( $code, array_column( self::recordings(), 'isrc' ), true ) && self::set( $code, $state, array( 'started' => self::word( $in, 'started' ), 'filed' => self::word( $in, 'filed' ), 'ref' => self::word( $in, 'ref' ), 'note' => self::word( $in, 'note' ) ) );
		self::back( $in, $ok ? sprintf( /* translators: 1: ISRC, 2: Not filed, In progress or Registered */ __( '%1$s saved: %2$s.', 'songpress' ), $code, self::states()[ $state ] ) : __( 'Nothing was changed.', 'songpress' ) );
	}

	public static function handle_bulk() {
		$in    = self::posted( 'songpress_soundex_bulk' );
		$codes = isset( $in['codes'] ) && is_array( $in['codes'] ) ? array_map( 'sanitize_text_field', array_filter( $in['codes'], 'is_string' ) ) : array();
		$state = sanitize_key( self::word( $in, 'state' ) );
		if ( ! $codes || ! isset( self::states()[ $state ] ) ) {
			self::back( $in, __( 'Nothing was changed: tick the recordings first, then choose what to mark them.', 'songpress' ) );
		}
		$n = self::set_many( $codes, $state, self::word( $in, 'date' ) );
		self::back( $in, sprintf( /* translators: 1: how many, 2: Not filed, In progress or Registered */ _n( '%1$d recording marked: %2$s.', '%1$d recordings marked: %2$s.', $n, 'songpress' ), $n, self::states()[ $state ] ) );
	}

	/* ---------- screens ---------- */

	private static function tab( $v ) {
		$v = is_scalar( $v ) ? sanitize_key( (string) $v ) : '';
		return isset( self::states()[ $v ] ) || 'all' === $v ? $v : 'none';
	}

	/** The app's address without anything this list put on it. */
	private static function base() {
		return self::bare( Songpress_Editor::list_url() );
	}

	/** An address without this list's own choices, so one ISRC or a finished message does not stick to the next link. */
	public static function bare( $url ) {
		return remove_query_arg( array( 'sx', 'isrc', 'pg', 'r_ok', 'work', 'sxfile' ), $url );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => 'registrations', 'rf' => 'soundex' ), $args ), self::base() );
	}

	/** Not filed, In progress 12d, Registered 2026-01-05. */
	public static function words( $r ) {
		$o = self::states()[ $r['state'] ];
		if ( 'progress' === $r['state'] && null !== $r['days'] ) {
			$o .= ' ' . (int) $r['days'] . 'd';
		}
		return 'filed' === $r['state'] && '' !== $r['filed'] ? $o . ' ' . $r['filed'] : $o;
	}

	/** Beside a version's ISRC in the editor: where that recording stands, linked to its line on Registrations. */
	public static function editor_field( $identifiers ) {
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			return '';
		}
		$codes = array();
		foreach ( $identifiers as $c ) {
			if ( 'isrc' === strtolower( (string) $c->kind ) && '' !== Songpress_Isrc::norm( $c->value ) ) {
				$codes[] = Songpress_Isrc::norm( $c->value );
			}
		}
		$codes = array_values( array_unique( $codes ) );
		$o     = '';
		foreach ( $codes as $code ) {
			$r  = self::status( $code );
			$o .= '<a class="spr-chip ' . esc_attr( self::color( $r['state'] ) ) . '" href="' . esc_url( self::url( array( 'isrc' => $code ) ) ) . '">' . ( count( $codes ) > 1 ? esc_html( $code ) . ' ' : '' ) . esc_html( self::words( $r ) ) . '</a>';
		}
		return '<div class="spe-field spx-field"><span>SoundExchange</span><p>' . ( '' !== $o ? $o : '<small class="spe-help">' . esc_html__( 'Needs an ISRC first', 'songpress' ) . '</small>' ) . '</p></div>';
	}

	public static function form_head( $action, $sx, $id = '' ) {
		return '<form method="post"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="sx" value="' . esc_attr( $sx ) . '"><input type="hidden" name="sp_return" value="' . esc_attr( self::base() ) . '">';
	}

	private static function state_select( $on ) {
		$o = '<select name="state" aria-label="' . esc_attr__( 'Status at SoundExchange', 'songpress' ) . '">';
		foreach ( self::states() as $k => $l ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $on, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $o . '</select>';
	}

	private static function row( $r, $sx, $one ) {
		$o  = '<div class="spx-row">' . ( $one ? '' : '<input type="checkbox" form="spx-bulk" name="codes[]" value="' . esc_attr( $r['isrc'] ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: ISRC */ __( 'Tick %s', 'songpress' ), $r['isrc'] ) ) . '">' );
		$o .= '<details class="spr-row"' . ( $one ? ' open' : '' ) . '><summary><span class="spr-name">' . ( $r['id'] ? '<b>' . esc_html( $r['serial'] ) . '</b> ' . esc_html( $r['title'] ) . ( '' !== $r['artist'] ? ' <small>' . esc_html( $r['artist'] ) . '</small>' : '' ) : esc_html__( 'No work has this ISRC now', 'songpress' ) ) . '</span><span class="spr-chips"><code>' . esc_html( $r['isrc'] ) . '</code><span class="spr-chip ' . esc_attr( self::color( $r['state'] ) ) . '">' . esc_html( self::words( $r ) ) . '</span></span></summary>';
		$o .= self::form_head( 'songpress_soundex_save', $sx ) . '<input type="hidden" name="isrc" value="' . esc_attr( $r['isrc'] ) . '">' . ( $one ? '<input type="hidden" name="one" value="' . esc_attr( $r['isrc'] ) . '">' : '' );
		$o .= '<div class="spr-edit spx-edit">' . self::state_select( $r['state'] ) . ' <label>' . esc_html__( 'Started', 'songpress' ) . ' <input type="date" name="started" value="' . esc_attr( $r['started'] ) . '"></label> <label>' . esc_html__( 'Registered', 'songpress' ) . ' <input type="date" name="filed" value="' . esc_attr( $r['filed'] ) . '"></label> <input name="ref" value="' . esc_attr( $r['ref'] ) . '" placeholder="' . esc_attr__( 'Reference number', 'songpress' ) . '" aria-label="' . esc_attr__( 'Reference number', 'songpress' ) . '"> <input name="note" value="' . esc_attr( $r['note'] ) . '" placeholder="' . esc_attr__( 'Note', 'songpress' ) . '" aria-label="' . esc_attr__( 'Note', 'songpress' ) . '"></div>';
		return $o . '<button class="spe-save" type="submit">' . esc_html__( 'Save', 'songpress' ) . '</button>' . ( $r['id'] ? ' <a class="spe-btn" href="' . esc_url( Songpress_Editor::edit_url( $r['id'] ) ) . '">' . esc_html__( 'Open song', 'songpress' ) . '</a>' : '' ) . '</form></details></div>';
	}

	/** The SoundExchange tab of Registrations, under its heading and tabs. */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification -- only picks what is shown.
		$sx   = self::tab( wp_unslash( $_GET['sx'] ?? '' ) );
		$one  = isset( $_GET['isrc'] ) && is_string( $_GET['isrc'] ) ? Songpress_Isrc::norm( sanitize_text_field( wp_unslash( $_GET['isrc'] ) ) ) : '';
		$page = max( 1, isset( $_GET['pg'] ) ? absint( $_GET['pg'] ) : 1 );
		$file = empty( $_GET['sxfile'] ) ? '' : Songpress_SoundexCatalog::preview( $sx ); // a catalog file was just chosen: what it would do
		// phpcs:enable
		if ( '' !== $file ) {
			return $file;
		}
		$all   = self::recordings();
		$n     = self::counts( $all );
		$o     = '<p class="spe-help">' . esc_html__( 'SoundExchange pays for recordings, so each ISRC has its own line here, whichever version of the song it is. Marking one never changes the song. If the ISRC moves to another version, its status goes with it.', 'songpress' ) . '</p>';
		$o    .= '<p class="spr-tabs spx-tabs">';
		foreach ( self::states() + array( 'all' => __( 'All recordings', 'songpress' ) ) as $k => $l ) {
			$o .= '<a class="spe-btn' . ( $k === $sx && '' === $one ? ' on' : '' ) . '" href="' . esc_url( self::url( array( 'sx' => $k ) ) ) . '">' . esc_html( $l ) . ' ' . (int) ( 'all' === $k ? array_sum( $n ) : $n[ $k ] ) . '</a> ';
		}
		$o .= '</p>';
		if ( '' !== $one ) {
			$hit = array_values( array_filter( $all, function ( $r ) use ( $one ) {
				return $one === $r['isrc'];
			} ) );
			return $o . Songpress_Editor::date_js() . ( $hit ? self::row( $hit[0], $sx, true ) : '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: ISRC */ __( 'No work has the ISRC %s.', 'songpress' ), $one ) ) . '</p>' );
		}
		$o   .= Songpress_SoundexCatalog::form( $sx );
		$gone = array();
		$rows = array();
		foreach ( $all as $r ) {
			if ( ! $r['id'] ) {
				$gone[] = $r;
			} elseif ( 'all' === $sx || $sx === $r['state'] ) {
				$rows[] = $r;
			}
		}
		if ( 'progress' === $sx ) { // the one waiting longest first
			usort( $rows, function ( $a, $b ) {
				return (int) $b['days'] <=> (int) $a['days'];
			} );
		}
		$pages = max( 1, (int) ceil( count( $rows ) / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		$shown = array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		if ( $shown ) {
			$o .= self::form_head( 'songpress_soundex_bulk', $sx, 'spx-bulk' ) . '<div class="spr-edit spx-edit"><label><input type="checkbox" onclick="var c=this.checked;document.querySelectorAll(\'input[form=spx-bulk][name=&quot;codes[]&quot;]\').forEach(function(b){b.checked=c})"> ' . esc_html__( 'Tick all on this page', 'songpress' ) . '</label> ' . self::state_select( 'filed' === $sx ? 'progress' : 'filed' ) . ' <label>' . esc_html__( 'on', 'songpress' ) . ' <input type="date" name="date"></label> <button class="spe-btn" type="submit">' . esc_html__( 'Mark the ticked ones', 'songpress' ) . '</button></div></form>';
			foreach ( $shown as $r ) {
				$o .= self::row( $r, $sx, false );
			}
		} else {
			$o .= '<p class="spe-help">' . esc_html__( 'Nothing here.', 'songpress' ) . '</p>';
		}
		if ( $pages > 1 ) {
			$o .= '<p class="spr-tabs">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				$o .= '<a class="spe-btn' . ( $p === $page ? ' on' : '' ) . '" href="' . esc_url( self::url( array( 'sx' => $sx, 'pg' => $p ) ) ) . '">' . (int) $p . '</a> ';
			}
			$o .= '</p>';
		}
		if ( $gone && 1 === $page ) {
			$o .= '<h3>' . esc_html__( 'Marked here, but no work has the ISRC now', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'The number was changed or taken off its version, or the work was deleted. Put it back on the right version and it joins the list again, or set it to Not filed to take it away.', 'songpress' ) . '</p>';
			foreach ( $gone as $r ) {
				$o .= self::row( $r, $sx, false );
			}
		}
		$need = in_array( $sx, array( 'none', 'all' ), true ) && 1 === $page ? self::no_isrc() : array();
		if ( $need ) {
			$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: %d: count */ _n( '%d released version has no ISRC, so it cannot be filed yet', '%d released versions have no ISRC, so they cannot be filed yet', count( $need ), 'songpress' ), count( $need ) ) ) . '</summary><ul class="spa-list">';
			foreach ( $need as $v ) {
				$o .= '<li><a href="' . esc_url( Songpress_Editor::edit_url( $v[0] ) ) . '"><b>' . esc_html( $v[1] ) . '</b> ' . esc_html( $v[2] ) . '</a></li>';
			}
			$o .= '</ul></details>';
		}
		return $o . Songpress_Editor::date_js();
	}
}
