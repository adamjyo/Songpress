<?php
/**
 * Once: Suno is taken off the works that list it (Adam, 2026-12-28: it is an AI tool, not a performer). A backup comes first.
 *
 * Which names count is Songpress_NotPeople's to say, and it also keeps new ones out. Here it is taken off performers, writers, producers,
 * publishers and labels, artists and bands, People, sessions and notes. "Jo & Suno" becomes "Jo". Nobody is put in its place.
 *
 * Where Suno has a share, or taking it off would change who was paid what, nothing is touched: left() finds those works, Health lists them,
 * and only the button there takes it off them. Signed agreements, statements, expenses, payments already made and the audio files' own names
 * are records of what happened and always stay.
 */

defined( 'ABSPATH' ) || exit;

class Songpress_NoSuno {

	const OPTION = 'songpress_no_suno';
	const WAIT   = 'songpress_no_suno_wait';

	public static function init() {
		add_action( 'admin_post_songpress_suno_off', array( __CLASS__, 'handle_off' ) );
	}

	private static function state() {
		$st = get_option( self::OPTION, array() );
		return is_array( $st ) ? $st : array();
	}

	public static function done() {
		return ! empty( self::state()['done'] );
	}

	/** The one-time pass. Without a backup nothing is changed and it is tried again in an hour. Stopped half way, it goes on from there. Returns true when finished. */
	public static function run() {
		$st = self::state();
		if ( ! empty( $st['done'] ) ) {
			return true;
		}
		if ( empty( $st['backup'] ) && self::anywhere() ) {
			$file = (string) Songpress_Backup::snapshot( 'before Suno was taken off' );
			if ( '' === $file ) {
				update_option( self::OPTION, array( 'no_backup' => 1 ), false );
				set_transient( self::WAIT, 1, HOUR_IN_SECONDS );
				return false;
			}
			$st = array( 'backup' => $file );
			update_option( self::OPTION, $st, false );
		}
		if ( ! empty( $st['backup'] ) ) {
			self::take_off( false );
			$st = self::state(); // note() adds to it
		}
		unset( $st['no_backup'] );
		$st['done'] = 1;
		update_option( self::OPTION, $st, false );
		return true;
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	/** Is there anything at all to take off? Decides whether a backup is needed. */
	private static function anywhere() {
		global $wpdb;
		foreach ( array( array( 'credits', 'name' ), array( 'songs', 'artist' ), array( 'songs', 'version_pubs' ), array( 'artists', 'name' ), array( 'artists', 'settings' ), array( 'profiles', 'name' ), array( 'profiles', 'aliases' ), array( 'profiles', 'payee' ), array( 'session_people', 'name' ), array( 'journal', 'authors' ), array( 'person_earnings', 'person' ) ) as $c ) {
			if ( $wpdb->get_var( 'SELECT id FROM ' . self::t( $c[0] ) . " WHERE {$c[1]} LIKE '%suno%' LIMIT 1" ) ) { // phpcs:ignore WordPress.DB
				return true;
			}
		}
		return false;
	}

	/** Has any of these works been paid from these sources? */
	private static function paid( array $ids, array $srcs ) {
		global $wpdb;
		return $ids && (bool) $wpdb->get_var( 'SELECT id FROM ' . self::t( 'earnings' ) . ' WHERE song_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ") AND src IN ('" . implode( "','", $srcs ) . "') AND amount <> 0 LIMIT 1" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Every credit that is Suno or names it beside somebody. Each row gets ->to (the name without it, '' for none) and ->held: true where a
	 * share or money hangs on it. A performer with no share of its own is paid the default share, a writer an equal part when nobody has one.
	 * Writers and publishers are one set for a work and its versions, so they are held or taken off together.
	 */
	private static function credits() {
		global $wpdb;
		$cr   = self::t( 'credits' );
		$sg   = self::t( 'songs' );
		$rows = array();
		foreach ( (array) $wpdb->get_results( "SELECT c.id, c.song_id, c.role, c.name, c.share, s.serial, s.title, s.family_id, s.version_no FROM {$cr} c JOIN {$sg} s ON s.id = c.song_id WHERE c.name LIKE '%suno%' ORDER BY s.serial, c.position" ) as $r ) { // phpcs:ignore WordPress.DB
			$r->to = Songpress_NotPeople::clean( $r->name );
			if ( $r->to !== (string) $r->name ) {
				$rows[] = $r;
			}
		}
		$def  = Songpress_Money::rules()['performer_default'];
		$hold = array();
		foreach ( $rows as $r ) {
			$none    = null === $r->share || '' === $r->share;
			$r->held = ! $none && (float) $r->share > 0;
			if ( $none && 'performer' === $r->role ) {
				$r->held = $def > 0 && self::paid( array( $r->song_id ), array( 'distrokid' ) );
			} elseif ( $none && 'writer' === $r->role ) {
				$ids     = array_merge( array( $r->song_id ), $r->family_id ? (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$sg} WHERE family_id = %d", (int) $r->family_id ) ) : array() ); // phpcs:ignore WordPress.DB
				$r->held = ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$cr} WHERE song_id = %d AND role = 'writer' AND share > 0 LIMIT 1", (int) $r->song_id ) ) // phpcs:ignore WordPress.DB
					&& self::paid( $ids, array( 'ascap', 'mlc', 'ccli' ) );
			}
			if ( $r->held && $r->family_id && in_array( $r->role, Songpress_Fields::shared_roles(), true ) ) {
				$hold[ $r->family_id . '|' . $r->role ] = 1;
			}
		}
		foreach ( $rows as $r ) {
			$r->held = $r->held || isset( $hold[ $r->family_id . '|' . $r->role ] );
		}
		return $rows;
	}

	/** Who a band's money goes to, and which band another spelling belongs to: array( key => payee, key => band name ). */
	private static function bands() {
		global $wpdb;
		$pays = array();
		$name = array();
		foreach ( (array) $wpdb->get_results( 'SELECT name, name_key, aliases, payee FROM ' . self::t( 'profiles' ) . " WHERE kind = 'band'" ) as $b ) { // phpcs:ignore WordPress.DB
			foreach ( array_merge( array( $b->name ), preg_split( '/[,\n]+/', (string) $b->aliases ) ) as $n ) {
				$k = Songpress_Profiles::key( $n );
				if ( '' !== $k ) {
					$pays[ $k ] = Songpress_Money::person_key( (string) $b->payee );
					$name[ $k ] = (string) $b->name;
				}
			}
		}
		return array( $pays, $name );
	}

	/** Every work whose artist is Suno or names it. ->to is what it becomes, ->held is true when somebody is paid for that artist and would no longer be, or would start to be. */
	private static function artists() {
		global $wpdb;
		$out = array();
		$map = null;
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title, artist FROM ' . self::t( 'songs' ) . " WHERE artist LIKE '%suno%' ORDER BY serial" ) as $r ) { // phpcs:ignore WordPress.DB
			$r->to = Songpress_NotPeople::clean( $r->artist );
			if ( $r->to === (string) $r->artist ) {
				continue;
			}
			$map = $map ?? self::bands();
			$was = Songpress_Profiles::key( $r->artist );
			if ( '' === $r->to && ! Songpress_NotPeople::is( $map[1][ $was ] ?? 'Suno' ) ) {
				$r->to = $map[1][ $was ]; // Suno was typed as another name of a band: the band it stands for
			}
			$now     = Songpress_Profiles::key( $r->to );
			$pays    = $map[0][ $was ] ?? '';
			$r->held = ( '' === $r->to ? '' : ( $map[0][ $now ] ?? $pays ) ) !== $pays && self::paid( array( $r->id ), array( 'distrokid' ) ); // with no such band yet, the old one is renamed to it
			$out[]   = $r;
		}
		return $out;
	}

	/** Versions with Suno among their own publishers. */
	private static function version_pubs() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title, version_pubs FROM ' . self::t( 'songs' ) . " WHERE version_pubs LIKE '%suno%' ORDER BY serial" ) as $r ) { // phpcs:ignore WordPress.DB
			$r->to   = Songpress_VersionInfo::without_tools( $r->version_pubs );
			$r->held = false;
			$r->was  = array();
			foreach ( Songpress_VersionInfo::publishers( $r ) as $p ) {
				if ( Songpress_NotPeople::clean( $p['name'] ) !== $p['name'] ) {
					$r->was[] = $p['name'];
					$r->held  = $r->held || (float) $p['share'] > 0;
				}
			}
			if ( Songpress_VersionInfo::publishers( (object) array( 'version_pubs' => $r->to ) ) !== Songpress_VersionInfo::publishers( $r ) ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/** Money kept under Suno's own name: person_key => total. */
	private static function earned() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT person, SUM(amount) AS total FROM ' . self::t( 'person_earnings' ) . " WHERE person LIKE '%suno%' GROUP BY person" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( Songpress_NotPeople::is( $r->person ) ) {
				$out[ (string) $r->person ] = (float) $r->total;
			}
		}
		return $out;
	}

	/** Bands whose money is set to go to Suno. */
	private static function paying() {
		global $wpdb;
		return array_values( array_filter( (array) $wpdb->get_results( 'SELECT id, name, payee FROM ' . self::t( 'profiles' ) . " WHERE payee LIKE '%suno%' ORDER BY name" ), function ( $b ) { // phpcs:ignore WordPress.DB
			return Songpress_NotPeople::clean( $b->payee ) !== (string) $b->payee;
		} ) );
	}

	/** People in sessions. ->held: with a share there. */
	private static function in_sessions() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT p.id, p.session_id, p.name, p.share, s.title, s.session_date FROM ' . self::t( 'session_people' ) . ' p JOIN ' . self::t( 'sessions' ) . " s ON s.id = p.session_id WHERE p.name LIKE '%suno%' ORDER BY s.session_date" ) as $r ) { // phpcs:ignore WordPress.DB
			$r->to   = Songpress_NotPeople::clean( $r->name );
			$r->held = (float) str_replace( array( '%', ',' ), array( '', '.' ), (string) $r->share ) > 0;
			if ( $r->to !== (string) $r->name ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/**
	 * Take it off. $all: also where it holds a share or money (the button on Health); the people of those works are then worked out again.
	 * Works whose artist pays somebody are left even then, because the right band has to be picked there.
	 */
	private static function take_off( $all ) {
		global $wpdb;
		$work = array(); // song id => what to write in its history
		$paid = array(); // song ids whose money has to be worked out again
		foreach ( self::credits() as $r ) {
			if ( $r->held && ! $all ) {
				continue;
			}
			self::credit_off( $r );
			$work[ (int) $r->song_id ]['who'][] = array( $r->role, $r->name, $r->to );
			if ( $r->held ) {
				$paid[ (int) $r->song_id ] = 1;
			}
		}
		foreach ( self::artists() as $r ) {
			if ( ! $r->held ) {
				$wpdb->update( self::t( 'songs' ), array( 'artist' => $r->to ), array( 'id' => (int) $r->id ) );
				$work[ (int) $r->id ]['who'][] = array( 'artist', $r->artist, $r->to );
			}
		}
		foreach ( self::version_pubs() as $r ) {
			if ( ! $r->held || $all ) {
				$wpdb->update( self::t( 'songs' ), array( 'version_pubs' => $r->to ), array( 'id' => (int) $r->id ) );
				foreach ( $r->was as $n ) {
					$work[ (int) $r->id ]['who'][] = array( 'version_publisher', $n, Songpress_NotPeople::clean( $n ) );
				}
			}
		}
		Songpress_Songs::forget_credits();
		Songpress_Songs::reset_lists();
		foreach ( $work as $id => $d ) {
			if ( ! empty( $d['who'] ) ) {
				Songpress_History::log( $id, 'suno_off', $d );
			}
			$s = Songpress_Songs::get( $id );
			if ( $s && 0 !== (int) $s->version_no ) {
				Songpress_Songs::mark_own( $id, array_values( array_unique( array_intersect( array_column( $d['who'] ?? array(), 0 ), Songpress_Fields::ROLES ) ) ) );
			}
			if ( $s && ( (int) $s->audio_id > 0 || '' !== trim( (string) $s->audio_url ) ) ) {
				Songpress_Tags::queue( $id ); // out of the details in its MP3 too
			}
		}
		foreach ( array_keys( $paid ) as $id ) {
			Songpress_Uploads::rebuild_song_people( $id, false );
		}
		if ( $all ) {
			foreach ( array_keys( self::earned() ) as $who ) {
				$wpdb->delete( self::t( 'person_earnings' ), array( 'person' => $who ) );
			}
			foreach ( self::paying() as $b ) {
				$wpdb->update( self::t( 'profiles' ), array( 'payee' => Songpress_NotPeople::clean( $b->payee ) ), array( 'id' => (int) $b->id ) );
			}
		}
		foreach ( self::in_sessions() as $p ) {
			if ( ! $p->held || $all ) {
				$at = array( 'id' => (int) $p->id );
				'' === $p->to ? $wpdb->delete( self::t( 'session_people' ), $at ) : $wpdb->update( self::t( 'session_people' ), array( 'name' => $p->to, 'person_key' => Songpress_People::key_for( $p->to ) ), $at );
				self::note( sprintf( /* translators: %s: session name and date */ __( 'Session: %s', 'songpress' ), trim( $p->title . ' ' . $p->session_date ) ) );
			}
		}
		foreach ( (array) $wpdb->get_results( 'SELECT id, title, log_date, authors FROM ' . self::t( 'journal' ) . " WHERE authors LIKE '%suno%'" ) as $n ) { // phpcs:ignore WordPress.DB
			$to = Songpress_NotPeople::clean( $n->authors );
			if ( $to !== (string) $n->authors ) {
				$wpdb->update( self::t( 'journal' ), array( 'authors' => $to ), array( 'id' => (int) $n->id ) );
				self::note( sprintf( /* translators: %s: note title */ __( 'Authors of the note %s', 'songpress' ), '' !== trim( (string) $n->title ) ? $n->title : $n->log_date ) );
			}
		}
		self::lists_off();
		Songpress_Profiles::reset_cache();
		return $work;
	}

	/** One credit: gone, or left with whoever was named beside Suno. When they are credited already, a share the two lines had is theirs together. */
	private static function credit_off( $r ) {
		global $wpdb;
		$cr   = self::t( 'credits' );
		$same = '' === $r->to ? null : $wpdb->get_row( $wpdb->prepare( "SELECT id, share FROM {$cr} WHERE song_id = %d AND role = %s AND id <> %d AND LOWER(name) = LOWER(%s) LIMIT 1", (int) $r->song_id, $r->role, (int) $r->id, $r->to ) ); // phpcs:ignore WordPress.DB
		if ( '' !== $r->to && ! $same ) {
			$wpdb->update( $cr, array( 'name' => $r->to, 'user_id' => null ), array( 'id' => (int) $r->id ) );
			return;
		}
		if ( $same && (float) $r->share > 0 ) {
			$wpdb->update( $cr, array( 'share' => min( 100, (float) $same->share + (float) $r->share ) ), array( 'id' => (int) $same->id ) );
		}
		$wpdb->delete( $cr, array( 'id' => (int) $r->id ) );
	}

	/** Artists and People: Suno's own entries go, "Jo & Suno" becomes Jo, and its spelling comes off other people's other names. An entry a held work still uses waits for it. */
	private static function lists_off() {
		global $wpdb;
		$at   = self::t( 'artists' );
		$pt   = self::t( 'profiles' );
		$sg   = self::t( 'songs' );
		$used = array(); // the names held works still have
		foreach ( self::credits() as $r ) {
			$used[ ( in_array( $r->role, array( 'publisher', 'label' ), true ) ? $r->role : 'person' ) . '|' . Songpress_Profiles::key( $r->name ) ] = 1;
		}
		foreach ( self::artists() as $r ) {
			$used[ 'band|' . Songpress_Profiles::key( $r->artist ) ] = 1;
		}
		foreach ( (array) $wpdb->get_results( "SELECT id, name, settings FROM {$at} WHERE name LIKE '%suno%' OR settings LIKE '%suno%' ORDER BY id" ) as $a ) { // phpcs:ignore WordPress.DB
			$to = Songpress_NotPeople::clean( $a->name );
			if ( $to === (string) $a->name ) { // who its new songs start with
				$set = json_decode( (string) $a->settings, true );
				$new = is_array( $set ) ? Songpress_Artists::clean_settings( $set ) : array();
				if ( $new && ( $new['writer_name'] !== (string) ( $set['writer_name'] ?? '' ) || $new['publisher_name'] !== (string) ( $set['publisher_name'] ?? '' ) ) ) {
					$wpdb->update( $at, array( 'settings' => wp_json_encode( $new ) ), array( 'id' => (int) $a->id ) );
					self::note( sprintf( /* translators: %s: artist name */ __( 'What new songs start with for %s', 'songpress' ), $a->name ) );
				}
				continue;
			}
			if ( isset( $used[ 'band|' . Songpress_Profiles::key( $a->name ) ] ) ) {
				continue;
			}
			$there = '' === $to ? 0 : (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$at} WHERE LOWER(name) = LOWER(%s) AND id <> %d LIMIT 1", $to, (int) $a->id ) ); // phpcs:ignore WordPress.DB
			if ( '' !== $to && ! $there ) {
				$wpdb->update( $at, array( 'name' => $to ), array( 'id' => (int) $a->id ) );
			} else {
				$std = (int) get_option( 'songpress_default_artist' ) === (int) $a->id;
				if ( ! $there ) { // its songs go to the main artist
					$std   = $std || ! get_option( 'songpress_default_artist' );
					$there = $std ? 0 : Songpress_Artists::default_id();
					foreach ( $there ? array() : (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$at} WHERE id <> %d ORDER BY id", (int) $a->id ) ) as $o ) { // phpcs:ignore WordPress.DB
						if ( ! Songpress_NotPeople::is( $o->name ) ) {
							$there = (int) $o->id;
							break;
						}
					}
					$there = $there ? $there : Songpress_Artists::create_default();
				}
				if ( ! $there ) {
					continue;
				}
				$wpdb->update( $sg, array( 'artist_id' => $there ), array( 'artist_id' => (int) $a->id ) );
				$wpdb->delete( $at, array( 'id' => (int) $a->id ) );
				if ( $std ) {
					update_option( 'songpress_default_artist', $there );
				}
			}
			self::note( sprintf( /* translators: %s: artist name */ __( 'Artist: %s', 'songpress' ), $a->name ) );
		}
		$owes = self::earned();
		foreach ( (array) $wpdb->get_results( "SELECT id, kind, name, aliases FROM {$pt} WHERE name LIKE '%suno%' OR aliases LIKE '%suno%' ORDER BY id" ) as $p ) { // phpcs:ignore WordPress.DB
			$to = Songpress_NotPeople::clean( $p->name );
			if ( $to === (string) $p->name ) {
				$al = Songpress_NotPeople::aliases( $p->aliases );
				if ( $al !== (string) $p->aliases ) {
					$wpdb->update( $pt, array( 'aliases' => $al ), array( 'id' => (int) $p->id ) );
					self::note( sprintf( /* translators: %s: a name */ __( 'Other names of %s', 'songpress' ), $p->name ) );
				}
				continue;
			}
			if ( isset( $used[ $p->kind . '|' . Songpress_Profiles::key( $p->name ) ] ) || ( 'person' === $p->kind && isset( $owes[ $p->name ] ) ) ) {
				continue;
			}
			$at_key = array( 'id' => (int) $p->id );
			if ( '' === $to || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$pt} WHERE kind = %s AND name_key = %s", $p->kind, Songpress_Profiles::key( $to ) ) ) ) { // phpcs:ignore WordPress.DB
				$wpdb->delete( $pt, $at_key );
			} else {
				$wpdb->update( $pt, array( 'name' => $to, 'name_key' => Songpress_Profiles::key( $to ) ), $at_key );
			}
			self::note( sprintf( /* translators: %s: a name */ __( 'People: %s', 'songpress' ), $p->name ) );
		}
	}

	/** Remember a change that is not on a work, for Health. */
	private static function note( $line ) {
		$st          = self::state();
		$st['also'][] = $line;
		$st['also']  = array_values( array_unique( $st['also'] ) );
		update_option( self::OPTION, $st, false );
	}

	/** The button on Health. Returns array( worked, message ). */
	public static function off_all() {
		if ( '' === (string) Songpress_Backup::snapshot( 'before Suno was taken off with its shares' ) ) {
			return array( false, __( 'Nothing was changed: a backup has to come first, and it could not be made.', 'songpress' ) );
		}
		$n = count( self::take_off( true ) );
		Songpress_Audit::log( 'money', 'Took Suno off where it had a share', '', array( 'works' => $n ) );
		return array( true, sprintf( /* translators: %d: number of works */ _n( 'Suno is off %d more work, and its money was worked out again.', 'Suno is off %d more works, and their money was worked out again.', $n, 'songpress' ), $n ) );
	}

	public static function handle_off() {
		check_admin_referer( 'songpress_suno_off' );
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		list( $ok, $msg ) = self::off_all();
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'health', $ok ? 'suno_ok' : 'suno_err' => rawurlencode( $msg ) ), Songpress_Editor::list_url() ) . '#sp-suno' );
		exit;
	}

	private static function role_name( $role ) {
		$n = array(
			'performer' => __( 'Performer', 'songpress' ), 'writer' => __( 'Writer', 'songpress' ), 'producer' => __( 'Producer', 'songpress' ),
			'publisher' => __( 'Publisher', 'songpress' ), 'label' => __( 'Label', 'songpress' ), 'artist' => __( 'Artist', 'songpress' ), 'version_publisher' => __( 'Version publisher', 'songpress' ),
		);
		return $n[ $role ] ?? ucfirst( (string) $role );
	}

	/** "Performer, Writer (now Jo Lane)" from a history line's detail. */
	public static function line( $who ) {
		return implode( ', ', array_map( function ( $w ) {
			$to = (string) ( $w[2] ?? '' );
			return self::role_name( $w[0] ) . ( '' === $to ? '' : ' (' . sprintf( /* translators: %s: a name */ __( 'now %s', 'songpress' ), $to ) . ')' );
		}, (array) $who ) );
	}

	/** On Health: what it was taken off, and the works left alone because of a share or money. */
	public static function report_html() {
		$o = '';
		foreach ( array( 'suno_ok' => 'ok', 'suno_err' => 'bad' ) as $k => $c ) { // what the button just did
			if ( ! empty( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$o .= '<p class="spe-note ' . $c . '">' . esc_html( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		$o .= self::lists_html();
		return '' === $o ? '' : '<div id="sp-suno">' . $o . '</div>';
	}

	private static function lists_html() {
		global $wpdb;
		$st = self::state();
		if ( ! empty( $st['no_backup'] ) ) {
			return '<div id="no-suno"><h3>' . esc_html__( 'Suno taken off', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Not done yet: a backup has to come first, and it could not be made. SongPress tries again every hour, and nothing changes until then.', 'songpress' ) . '</p></div>';
		}
		if ( empty( $st['done'] ) ) {
			return '';
		}
		$link = function ( $r, $text ) {
			return '<li><a href="' . esc_url( Songpress_Editor::edit_url( (int) $r->id ) ) . '"><b>' . esc_html( $r->serial . ' ' . $r->title ) . '</b></a> ' . esc_html( $text ) . '</li>';
		};
		$o  = '';
		$li = '';
		$n  = 0;
		foreach ( (array) $wpdb->get_results( 'SELECT s.id, s.serial, s.title, h.detail FROM ' . self::t( 'history' ) . ' h JOIN ' . self::t( 'songs' ) . " s ON s.id = h.song_id WHERE h.action = 'suno_off' ORDER BY s.serial, h.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$li .= $link( $r, self::line( json_decode( (string) $r->detail, true )['who'] ?? array() ) );
			++$n;
		}
		foreach ( (array) ( $st['also'] ?? array() ) as $x ) {
			$li .= '<li>' . esc_html( $x ) . '</li>';
			++$n;
		}
		if ( $li ) {
			$ul = '<ul class="spa-list">' . $li . '</ul>';
			$o .= '<div id="no-suno"><h3>' . esc_html__( 'Suno taken off', 'songpress' ) . '</h3><p class="spe-help">' . esc_html( sprintf( /* translators: %s: file name */ __( 'Suno is an AI tool, so it no longer stands here as a performer, writer or publisher. Nobody was put in its place. Backup taken first: %s.', 'songpress' ), (string) ( $st['backup'] ?? '' ) ) ) . '</p>'
				. ( $n > 12 ? '<details><summary>' . esc_html( sprintf( /* translators: %d: how many */ __( 'Show all %d changes', 'songpress' ), $n ) ) . '</summary>' . $ul . '</details>' : $ul ) . '</div>';
		}
		return $o . self::left_html( $link );
	}

	/** The works where Suno still is, looked up now, and the button that takes it off them. */
	private static function left_html( $link ) {
		$left = array();
		foreach ( self::credits() as $r ) {
			$left[ (int) $r->song_id ][0]   = (object) array( 'id' => $r->song_id, 'serial' => $r->serial, 'title' => $r->title );
			$left[ (int) $r->song_id ][1][] = self::role_name( $r->role ) . ' ' . ( null === $r->share || '' === $r->share ? __( '(no share typed)', 'songpress' ) : rtrim( rtrim( number_format( (float) $r->share, 2, '.', '' ), '0' ), '.' ) . '%' );
		}
		foreach ( self::version_pubs() as $r ) {
			$left[ (int) $r->id ][0]   = $r;
			$left[ (int) $r->id ][1][] = self::role_name( 'version_publisher' );
		}
		$li = '';
		foreach ( $left as $x ) {
			$li .= $link( $x[0], implode( ', ', $x[1] ) );
		}
		foreach ( self::in_sessions() as $p ) {
			$li .= '<li>' . esc_html( trim( sprintf( /* translators: %s: session name and date */ __( 'Session: %s', 'songpress' ), $p->title . ' ' . $p->session_date ) . ' ' . $p->share ) ) . '</li>';
		}
		foreach ( self::paying() as $b ) {
			$li .= '<li>' . esc_html( sprintf( /* translators: %s: band */ __( 'Paid for the band %s', 'songpress' ), $b->name ) ) . '</li>';
		}
		foreach ( self::earned() as $who => $sum ) {
			$li .= '<li>' . esc_html( sprintf( /* translators: 1: name, 2: amount */ __( 'Money counted for %1$s so far: %2$s', 'songpress' ), $who, Songpress_Money::money( $sum ) ) ) . '</li>';
		}
		$band = '';
		foreach ( self::artists() as $r ) {
			$band .= $link( $r, '' );
		}
		$o = '';
		if ( $li ) {
			$o .= '<div id="no-suno-left"><h3>' . esc_html__( 'Suno still has a share here', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Taking it off changes who gets the money, so these were left for you.', 'songpress' ) . '</p><ul class="spa-list">' . $li . '</ul>'
				. '<details><summary>' . esc_html__( 'Take Suno off all of these', 'songpress' ) . '</summary><p class="spe-help">' . esc_html__( 'A performer\'s share stays with the band. A writer\'s share is divided among the other writers, whose own numbers stay as typed, so check that they add up to 100. Payments you already recorded stay. A backup is taken first.', 'songpress' ) . '</p>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_suno_off', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_suno_off"><button class="spe-btn" type="submit">' . esc_html__( 'Yes, take Suno off', 'songpress' ) . '</button></form></details></div>';
		}
		if ( $band ) {
			$o .= '<div id="no-suno-band"><h3>' . esc_html__( 'Pick the right artist here', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'These works have Suno as their artist, and somebody is paid for that. Open each one and pick the right artist, so the money keeps going to the right person.', 'songpress' ) . '</p><ul class="spa-list">' . $band . '</ul></div>';
		}
		return $o;
	}
}
