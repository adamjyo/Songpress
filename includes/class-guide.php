<?php
defined( 'ABSPATH' ) || exit;

/**
 * The publishing guide: a few questions, a society for each writer, a walk-through for each place to join, and what each song needs next.
 * A song's step is worked out from the catalog each time (writers, shares, numbers, what is marked in Registrations), so it can't
 * disagree with it. The guide keeps only the answers, in one option. It never changes a song, and it never sends anything anywhere.
 * Copyright registration is never one of the steps: it is optional, and has a page of its own (Songpress_GuideApply).
 */
class Songpress_Guide {
	const OPT     = 'songpress_guide';
	const ASK     = array( 'me', 'country', 'society', 'collects', 'pubname', 'recordings', 'covers', 'ai' );
	const NONE    = '-none';    // a writer who is with no society
	const UNKNOWN = '-unknown'; // a writer whose society the person does not know
	const PER     = 40;

	private static $answers = null;

	public static function init() {
		foreach ( array( 'answer', 'writers', 'joined', 'sent', 'theirs' ) as $a ) {
			add_action( 'admin_post_songpress_guide_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function url( $args = array() ) {
		return Songpress_Screens::url( 'publishing', $args );
	}

	private static function today() {
		return substr( (string) current_time( 'Y-m-d' ), 0, 10 );
	}

	/* ---------- what the person has answered ---------- */

	/** me (a writer's name, or "-" for someone who manages other writers' songs), country, collects, pubname, recordings, covers, ai; joined: place => started|done|covered; soc: writer key => NONE|UNKNOWN; theirs: family ids of songs somebody else wrote. */
	public static function answers() {
		if ( null === self::$answers ) {
			self::$answers = array_merge( array( 'me' => '', 'country' => '', 'society' => '', 'collects' => '', 'pubname' => '', 'recordings' => '', 'covers' => '', 'ai' => '', 'joined' => array(), 'wrote' => '', 'soc' => array(), 'theirs' => array() ), (array) get_option( self::OPT, array() ) );
		}
		return self::$answers;
	}

	public static function save( array $set ) {
		$a = array_merge( self::answers(), $set );
		update_option( self::OPT, $a, false );
		self::$answers = $a;
	}

	public static function forget() {
		self::$answers = null;
	}

	/** One key for a person, whichever of their names is used. */
	private static function person_key( $name ) {
		$p = Songpress_Profiles::find( $name );
		return $p ? (string) $p->name_key : Songpress_Profiles::key( $name );
	}

	/** Where a writer stands: a society's key, 'other', NONE, UNKNOWN, or '' when nobody has said. */
	public static function society_of( $name ) {
		$p = Songpress_Profiles::find( $name );
		$k = $p ? Songpress_GuideApply::key_of( $p->pro ) : '';
		return '' !== $k ? $k : (string) ( self::answers()['soc'][ self::person_key( $name ) ] ?? '' );
	}

	/** The society's name as people read it. */
	public static function society_name( $key, $name = '' ) {
		if ( 'other' === $key ) {
			$p = Songpress_Profiles::find( $name );
			return $p ? trim( (string) $p->pro ) : __( 'their society', 'songpress' );
		}
		return Songpress_GuideApply::SOCIETIES[ $key ]['name'] ?? '';
	}

	/** Write a writer's society down, or take it off. The rest of the person is untouched. */
	public static function set_society( $name, $value ) {
		global $wpdb;
		$key  = self::person_key( $name );
		$soc  = self::answers()['soc'];
		$pro  = in_array( $value, array( '', self::NONE, self::UNKNOWN ), true ) ? '' : mb_substr( sanitize_text_field( $value ), 0, 64 );
		$had  = Songpress_Profiles::find( $name );
		unset( $soc[ $key ] );
		if ( '' === $pro && '' !== $value ) {
			$soc[ $key ] = $value;
		}
		if ( $had ) {
			if ( (string) $had->pro !== $pro ) {
				$wpdb->update( Songpress_Install::table( 'profiles' ), array( 'pro' => $pro, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $had->id ) );
				Songpress_Profiles::reset_cache();
			}
		} elseif ( '' !== $pro ) {
			Songpress_Profiles::upsert( 'person', $name, array( 'pro' => $pro ) );
		}
		self::save( array( 'soc' => $soc ) );
	}

	private static function set_ipi( $name, $ipi ) {
		$ipi = preg_replace( '/\D/', '', (string) $ipi );
		if ( strlen( $ipi ) >= 9 && strlen( $ipi ) <= 11 ) {
			$p = Songpress_Profiles::find( $name );
			Songpress_Profiles::upsert( 'person', $p ? $p->name : $name, array( 'ipi' => $ipi ) ); // a pen name is not a new person
		}
	}

	/** The writer who is using this, or '' while nobody has said, or for somebody who manages other writers. */
	public static function me() {
		$a = self::answers()['me'];
		return '-' === $a ? '' : (string) $a;
	}

	/** Has the question been answered? The society is kept on the person, so that one counts as answered when it is there. */
	public static function answered( $q ) {
		$a = self::answers();
		if ( 'society' === $q ) {
			return '-' === $a['me'] || ( '' !== self::me() && '' !== self::society_of( self::me() ) );
		}
		return '' !== $a[ $q ];
	}

	/** The first question still open, or ''. */
	public static function open_question() {
		foreach ( self::ASK as $q ) {
			if ( ! self::answered( $q ) ) {
				return $q;
			}
		}
		return '';
	}

	/* ---------- the catalog ---------- */

	/** Every song as the guide needs it (or only these families): Songpress_Registrations::works() with its versions, ISRCs and writers. */
	public static function songs( $families = null ) {
		global $wpdb;
		$list = Songpress_Registrations::works( $families );
		if ( ! $list ) {
			return array();
		}
		$by = array();
		foreach ( $list as $w ) {
			$w->vers             = array();
			$by[ $w->family_id ] = $w;
		}
		$s   = Songpress_Install::table( 'songs' );
		$i   = Songpress_Install::table( 'identifiers' );
		$fw  = null === $families ? '' : ' AND s.family_id IN (' . implode( ',', array_map( 'intval', array_keys( $by ) ) ) . ')';
		$ids = array();
		foreach ( (array) $wpdb->get_results( "SELECT s.id, s.family_id, s.version_no, s.serial, s.title, s.release_title, s.artist, s.release_date, s.scheduled_at, s.stage, s.status, s.version_deal, s.license_info FROM {$s} s WHERE s.archived_at IS NULL{$fw} ORDER BY s.family_id, s.version_no" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( isset( $by[ (int) $r->family_id ] ) ) {
				$r->isrc                                          = array();
				$by[ (int) $r->family_id ]->vers[ (int) $r->id ] = $r;
				$ids[]                                            = (int) $r->id;
			}
		}
		foreach ( (array) $wpdb->get_results( "SELECT i.song_id, i.value, s.family_id FROM {$i} i JOIN {$s} s ON s.id = i.song_id WHERE i.kind = 'isrc' AND s.archived_at IS NULL{$fw} ORDER BY i.id" ) as $r ) { // phpcs:ignore WordPress.DB
			$code = Songpress_Isrc::norm( $r->value );
			if ( '' !== $code && isset( $by[ (int) $r->family_id ]->vers[ (int) $r->song_id ] ) ) {
				$by[ (int) $r->family_id ]->vers[ (int) $r->song_id ]->isrc[] = $code;
			}
		}
		Songpress_Songs::prime_credits( $ids );
		$firms = Songpress_Profiles::firm_keys();
		foreach ( $list as $w ) {
			$w->writers = array();
			foreach ( array_keys( $w->vers ) as $id ) { // the original's, or the first version's that has any
				foreach ( Songpress_Songs::credits( $id ) as $c ) {
					if ( 'writer' !== $c->role ) {
						continue;
					}
					$who = trim( Songpress_NotPeople::clean( $c->name ) ); // "Jo & Suno" is Jo
					if ( '' !== $who && ! isset( $firms[ Songpress_Profiles::key( $who ) ] ) ) {
						$c            = clone $c;
						$c->name      = $who;
						$w->writers[] = $c;
					}
				}
				if ( $w->writers ) {
					break;
				}
			}
			$w->out = array();
			foreach ( $w->vers as $id => $v ) {
				if ( self::is_out( $v ) ) {
					$w->out[ $id ] = $v;
				}
			}
			$real     = array_filter( $w->vers, function ( $v ) {
				return (int) $v->version_no && 'scrapped' !== strtolower( trim( (string) Songpress_Songs::effective_status( $v ) ) );
			} );
			$gone     = array_filter( $real, function ( $v ) {
				return Songpress_Songs::is_taken_down( $v ) || 'retired' === strtolower( trim( (string) Songpress_Songs::effective_status( $v ) ) );
			} );
			$w->ready = $w->out || ( self::finished( $w ) && ( ! $real || count( $gone ) < count( $real ) ) ); // every recording of it taken down: left out
		}
		Songpress_Songs::forget_credits(); // read for drawing only
		return $list;
	}

	/** Out, or with a day set for it. */
	private static function is_out( $v ) {
		$st = strtolower( trim( (string) Songpress_Songs::effective_status( $v ) ) );
		if ( 0 === (int) $v->version_no || Songpress_Songs::is_taken_down( $v ) || in_array( $st, array( 'retired', 'scrapped', 'outside' ), true ) ) {
			return false;
		}
		return '' !== Songpress_Registrations::release_state( $v ) || 'released' === $st;
	}

	/** Really out today, not only planned. */
	public static function is_released( $v ) {
		$st = Songpress_Registrations::release_state( $v );
		return 'released' === $st || ( '' === $st && self::is_out( $v ) );
	}

	/** Written and done, though not out: only then is it time to register it. Anything still being written, put aside or taken down is left out. */
	private static function finished( $w ) {
		foreach ( $w->vers as $v ) {
			if ( in_array( strtolower( trim( (string) Songpress_Songs::effective_status( $v ) ) ), array( 'finished', 'recorded', 'released' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/** What steps() needs to know besides the song. $w: only this song, or null for all of them. */
	public static function around( $w = null ) {
		global $wpdb;
		$sx = array();
		if ( ! $w ) {
			foreach ( Songpress_SoundExchange::recordings() as $r ) {
				$sx[ $r['isrc'] ] = $r['state'];
			}
		} else {
			foreach ( self::codes( $w->vers ) as $code ) {
				$sx[ $code ] = Songpress_SoundExchange::status( $code )['state'];
			}
		}
		$splits = array(); // song id => signed|out|open
		$papers = ! $w || $wpdb->get_var( 'SELECT 1 FROM ' . Songpress_Install::table( 'agreements' ) . " WHERE kind = 'split' AND song_id IN (" . implode( ',', array_map( 'intval', array_keys( $w->vers ) ) ) . ') LIMIT 1' ); // phpcs:ignore WordPress.DB -- after every autosave: most songs have none, and then nothing has to be compared
		foreach ( $papers ? Songpress_SplitCheck::all() : array() as $r ) {
			if ( 'split' !== $r->kind || 'replaced' === $r->state ) {
				continue;
			}
			$now = 'out' === $r->state ? 'out' : ( $r->total && $r->signed === $r->total ? 'signed' : 'open' );
			if ( 'signed' === $now || ! isset( $splits[ (int) $r->song_id ] ) ) {
				$splits[ (int) $r->song_id ] = $now;
			}
		}
		return array( 'a' => self::answers(), 'me' => Songpress_Profiles::key( self::me() ), 'sx' => $sx, 'splits' => $splits, 'now' => strtotime( self::today() . ' 00:00:00 UTC' ) );
	}

	/** The society a song goes to first: your own when you wrote on it, otherwise the first writer's who has one. '' when no writer has one yet. */
	public static function target( $w, $ctx ) {
		$first = '';
		foreach ( $w->writers as $c ) {
			$k = self::society_of( $c->name );
			if ( '' === $k || '-' === $k[0] ) {
				continue;
			}
			if ( '' !== $ctx['me'] && self::is_me( $c->name, $ctx['me'] ) ) {
				return array( $k, $c->name );
			}
			$first = $first ? $first : array( $k, $c->name );
		}
		return $first ? $first : array( '', '' );
	}

	/** The same person under any name kept for them. */
	private static function is_me( $name, $me ) {
		return self::person_key( $name ) === self::person_key( $me );
	}

	/** The key a registration at this society is kept under. ASCAP and BMI have their own column in Registrations; the others a mark only the guide uses. */
	public static function mark_key( $soc ) {
		return in_array( $soc, array( 'ascap', 'bmi' ), true ) ? $soc : 'pro_' . $soc;
	}

	/** done, wait or todo, and since how many days it waits. */
	public static function filed( $w, $soc, $now ) {
		if ( isset( Songpress_Registrations::SOCIETIES[ $soc ] ) ) {
			$s = Songpress_Registrations::status( $w, $soc, $now );
			return array( array( 'green' => 'done', 'gold' => 'wait', 'red' => 'todo' )[ $s['state'] ], $s['days'] );
		}
		$m = $w->marks[ self::mark_key( $soc ) ] ?? null;
		if ( isset( $w->codes['iswc'] ) || ( $m && ! (int) $m->in_progress && '' !== (string) $m->note ) ) {
			return array( 'done', null );
		}
		return $m && (int) $m->in_progress ? array( 'wait', Songpress_Registrations::days_since( (string) $m->started_on, $now ) ) : array( 'todo', null );
	}

	/** Does The MLC pay directly? Not when a company collects, or when the society covers US streams ($covers). */
	private static function needs_mlc( $a, $covers ) {
		return 'yes' !== $a['collects'] && 'covered' !== ( $a['joined']['mlc'] ?? '' ) && ! $covers;
	}

	/**
	 * Every step of one song, in order: key => array( state, words ). state: done, todo, wait (sent, no answer yet), later (its time has not
	 * come), opt (good to have) or skip (not needed). The first todo is what is next.
	 */
	public static function steps( $w, $ctx ) {
		$a   = $ctx['a'];
		$o   = array();
		$n   = count( $w->writers );
		$rel = array_filter( $w->out, array( __CLASS__, 'is_released' ) );
		$own = self::own( $w );
		$theirs = in_array( (int) $w->family_id, array_map( 'intval', $a['theirs'] ), true );
		if ( $theirs ) {
			$lic          = array_filter( $w->vers, function ( $v ) {
				return '' !== trim( (string) $v->license_info );
			} );
			$o['license'] = array( $lic ? 'done' : 'todo', $lic ? __( 'Its license is written down', 'songpress' ) : __( 'Get the license to release it', 'songpress' ) );
		} else {
			$o['writers'] = $n ? array( 'done', sprintf( /* translators: %s: number of writers */ _n( '%s writer', '%s writers', $n, 'songpress' ), number_format_i18n( $n ) ) ) : array( 'todo', __( 'Add who wrote it', 'songpress' ) );
			$sum          = 0.0;
			$has          = false;
			foreach ( $w->writers as $c ) {
				$has  = $has || ( null !== $c->share && '' !== (string) $c->share );
				$sum += (float) $c->share;
			}
			$full        = $has && abs( $sum - 100 ) <= Songpress_ReleaseCheck::SLACK + 0.00001;
			$o['shares'] = ! $n ? array( 'later', __( 'Give each writer a share', 'songpress' ) ) : ( $full ? array( 'done', __( 'Shares add up to 100%', 'songpress' ) ) : array( 'todo', $has ? sprintf( /* translators: %s: a number */ __( 'Make the shares add up to 100%% (now %s%%)', 'songpress' ), rtrim( rtrim( number_format( $sum, 2, '.', '' ), '0' ), '.' ) ) : __( 'Give each writer a share', 'songpress' ) ) );

			list( $soc, $whose ) = self::target( $w, $ctx );
			$mine                = false;
			$covers              = $n > 0; // does a society in this song collect from US streams itself? Yours when you wrote on it, otherwise all of them
			$mech                = null;
			$ask                 = array();
			foreach ( $w->writers as $c ) {
				$me   = '' !== $ctx['me'] && self::is_me( $c->name, $ctx['me'] );
				$mine = $mine || $me;
				$k    = self::society_of( $c->name );
				$in   = 'in' === ( Songpress_GuideApply::SOCIETIES[ $k ]['mech'] ?? '' );
				$mech   = $me ? $in : $mech;
				$covers = $covers && $in;
				if ( '' === $k || ( $me && '-' === $k[0] ) ) {
					$ask[ $c->name ] = $me;
				}
			}
			$any = 'done' === self::filed( $w, 'ascap', $ctx['now'] )[0] || 'done' === self::filed( $w, 'bmi', $ctx['now'] )[0];
			list( $st, $days ) = '' === $soc ? array( $any ? 'done' : 'later', null ) : self::filed( $w, $soc, $ctx['now'] );
			$name              = '' === $soc ? '' : self::society_name( $soc, $whose );

			if ( $n > 1 ) {
				$sp = '';
				foreach ( array_keys( $w->vers ) as $id ) {
					$sp = 'signed' === $sp ? $sp : ( $ctx['splits'][ $id ] ?? $sp );
				}
				$say         = array( 'signed' => __( 'Split sheet signed by everyone', 'songpress' ), 'out' => __( 'The signed split sheet is out of date', 'songpress' ), 'open' => __( 'Get the split sheet signed by everyone', 'songpress' ), '' => __( 'Get a split sheet signed', 'songpress' ) )[ $sp ];
				$o['split'] = array( 'signed' === $sp ? 'done' : ( ! $full ? 'later' : ( $rel || in_array( $st, array( 'done', 'wait' ), true ) ? 'opt' : 'todo' ) ), $say );
			}
			if ( $n ) {
				$blocked      = '' === $soc || ( $mine && ! empty( array_filter( $ask ) ) ); // nobody to register with, or you are not with a society yet
				$o['society'] = $ask ? array( $blocked && 'done' !== $st ? 'todo' : 'opt', array_filter( $ask ) ? __( 'Choose your own society', 'songpress' ) : sprintf( /* translators: %s: names */ __( 'Choose a society for %s', 'songpress' ), implode( ', ', array_keys( $ask ) ) ) ) : ( '' === $soc && 'done' !== $st ? array( 'later', __( 'No writer is with a society yet', 'songpress' ) ) : array( 'done', __( 'Every writer\'s society is chosen', 'songpress' ) ) );
			}
			if ( '' === $soc ) {
				$o['pro'] = array( $st, 'done' === $st ? __( 'Registered', 'songpress' ) : __( 'Register it with the society', 'songpress' ) );
			} elseif ( 'done' === $st ) {
				$o['pro'] = array( 'done', sprintf( /* translators: %s: a society */ __( 'Registered with %s', 'songpress' ), $name ) );
			} elseif ( 'wait' === $st ) {
				$o['pro'] = array( 'wait', self::waiting( $name, $days ) );
			} else {
				$o['pro'] = array( 'todo', 'yes' === $a['collects'] ? __( 'Ask your publisher to register it', 'songpress' ) : sprintf( /* translators: %s: a society */ __( 'Register it with %s', 'songpress' ), $name ) );
			}
		}
		$o['release'] = self::release_step( $w, $rel );
		$no_isrc      = array_filter( $own, function ( $v ) {
			return ! $v->isrc;
		} );
		$o['isrc'] = ! $w->out ? array( 'later', __( 'Give the recording an ISRC', 'songpress' ) ) : ( ! $own ? array( 'skip', __( 'The recording is another artist\'s, so its ISRC is theirs', 'songpress' ) ) : ( $no_isrc ? array( 'todo', __( 'Add the recording\'s ISRC', 'songpress' ) ) : array( 'done', __( 'Every recording has its ISRC', 'songpress' ) ) ) );

		if ( ! $theirs ) {
			list( $st, $days ) = self::filed( $w, 'mlc', $ctx['now'] );
			if ( 'done' === $st ) {
				$o['mlc'] = array( 'done', __( 'Registered with The MLC', 'songpress' ) );
			} elseif ( 'wait' === $st ) {
				$o['mlc'] = array( 'wait', self::waiting( 'The MLC', $days ) );
			} elseif ( ! self::needs_mlc( $a, null === $mech ? $covers : $mech ) ) {
				$o['mlc'] = array( 'skip', 'yes' === $a['collects'] ? __( 'The MLC: your publisher does this', 'songpress' ) : ( true === $mech || 'covered' === ( $a['joined']['mlc'] ?? '' ) ? __( 'The MLC: your society covers this', 'songpress' ) : __( 'The MLC: the writers\' societies cover this', 'songpress' ) ) );
			} else {
				$o['mlc'] = array( $rel ? 'todo' : 'later', __( 'Register it with The MLC', 'songpress' ) );
			}
		}
		$sx = array();
		foreach ( $own as $v ) {
			foreach ( self::is_released( $v ) ? $v->isrc : array() as $code ) {
				$sx[ $ctx['sx'][ $code ] ?? 'none' ] = true;
			}
		}
		if ( $sx && ! isset( $sx['none'] ) ) {
			$o['soundex'] = isset( $sx['progress'] ) ? array( 'wait', self::waiting( 'SoundExchange', null ) ) : array( 'done', __( 'Registered with SoundExchange', 'songpress' ) );
		} elseif ( 'none' === $a['recordings'] || ( $w->out && ! $own ) ) {
			$o['soundex'] = array( 'skip', __( 'SoundExchange: the recording isn\'t yours', 'songpress' ) );
		} else {
			$o['soundex'] = array( $sx ? 'todo' : 'later', __( 'Add the recording at SoundExchange', 'songpress' ) );
		}
		return $o;
	}

	/** Out, planned, or time to release it with the release kit (class-release-kit.php). */
	private static function release_step( $w, $rel ) {
		if ( $rel ) {
			return array( 'done', __( 'Released', 'songpress' ) );
		}
		$coded = array_filter( $w->vers, function ( $v ) { // an ISRC comes from a distributor, so it was sent in
			return (int) $v->version_no && $v->isrc && ! Songpress_Songs::is_taken_down( $v );
		} );
		if ( $coded ) {
			return $w->out ? array( 'done', __( 'Its release is planned', 'songpress' ) ) : array( 'todo', __( 'Add its release date', 'songpress' ) );
		}
		return array( 'todo', __( 'Release it', 'songpress' ) );
	}

	/** Where the release step leads: the version that only lacks its date, else the kit, which asks which version when there are more. */
	private static function release_url( $w ) {
		$plan = array_keys( self::own( $w ) );
		foreach ( $w->vers as $id => $v ) {
			if ( ! $w->out && (int) $v->version_no && $v->isrc ) {
				return Songpress_Editor::edit_url( (int) $id );
			}
		}
		return Songpress_ReleaseKit::url( 1 === count( $plan ) ? $plan[0] : (int) $w->id );
	}

	/** The recordings that are yours: an outside artist's cover of your song has its own ISRC and SoundExchange account. */
	private static function own( $w ) {
		return array_filter( $w->out, array( __CLASS__, 'is_own' ) );
	}

	public static function is_own( $v ) {
		return ! in_array( 'cover', Songpress_VersionInfo::kinds( $v ), true );
	}

	private static function waiting( $name, $days ) {
		return $days ? sprintf( /* translators: 1: a society, 2: number of days */ _n( 'Sent to %1$s, %2$s day ago', 'Sent to %1$s, %2$s days ago', $days, 'songpress' ), $name, number_format_i18n( $days ) ) : sprintf( /* translators: %s: a society */ __( 'Sent to %s', 'songpress' ), $name );
	}

	/** What is next: a step's key, 'wait' when what is left is with a society, 'later' when its time has not come, or 'done'. Pure. */
	public static function next( array $steps ) {
		$has = array();
		foreach ( $steps as $k => $s ) {
			if ( 'todo' === $s[0] ) {
				return $k;
			}
			$has[ $s[0] ] = true;
		}
		return isset( $has['wait'] ) ? 'wait' : ( isset( $has['later'] ) ? 'later' : 'done' );
	}

	/** Why nothing can be done on a song today, though it isn't finished with. */
	private static function until( $steps ) {
		return 'later' === ( $steps['society'][0] ?? '' ) ? $steps['society'][1] : __( 'The rest waits for the release', 'songpress' );
	}

	/** The one line in a song's Publishing section, or '' while it is still being written. Sent again after every autosave. */
	public static function line( $song ) {
		if ( ! $song || ! Songpress_Caps::can( 'registrations' ) ) {
			return '';
		}
		$w = self::songs( array( (int) $song->family_id ) )[0] ?? null;
		if ( ! $w || ! $w->ready ) {
			return '';
		}
		$steps = self::steps( $w, self::around( $w ) );
		$k     = self::next( $steps );
		$words = 'done' === $k ? __( 'Nothing left to do for publishing', 'songpress' ) : ( 'wait' === $k ? implode( '. ', self::said( $steps, 'wait' ) ) : ( 'later' === $k ? self::until( $steps ) : $steps[ $k ][1] ) );
		$lead  = 'wait' === $k ? __( 'Waiting:', 'songpress' ) : ( 'later' === $k ? __( 'Nothing to do now.', 'songpress' ) : __( 'Next:', 'songpress' ) );
		return ( 'done' === $k ? '<span class="ok">&#10003; ' . esc_html( $words ) . '</span>' : '<b>' . esc_html( $lead ) . '</b> ' . esc_html( $words ) ) . ' <a href="' . esc_url( self::url( array( 'work' => (int) $w->id ) ) ) . '">' . esc_html__( 'All steps', 'songpress' ) . '</a>';
	}

	public static function html( $song ) {
		return $song && Songpress_Caps::can( 'registrations' ) ? '<p class="spe-relcheck" id="spe-nextstep">' . self::line( $song ) . '</p>' : '';
	}

	private static function codes( $vers ) {
		$o = array();
		foreach ( $vers as $v ) {
			$o = array_merge( $o, $v->isrc );
		}
		return $o;
	}

	private static function said( $steps, $state ) {
		$o = array();
		foreach ( $steps as $s ) {
			if ( $state === $s[0] ) {
				$o[] = $s[1];
			}
		}
		return $o;
	}

	/** Every writer in the catalog with how many songs, most first: key => array( name, songs ). */
	public static function writers( $songs ) {
		$o = array();
		foreach ( $songs as $w ) {
			foreach ( $w->writers as $c ) {
				$p = Songpress_Profiles::find( $c->name );
				$k = self::person_key( $c->name );
				$o[ $k ] = array( $p ? $p->name : trim( $c->name ), ( $o[ $k ][1] ?? 0 ) + 1 );
			}
		}
		uasort( $o, function ( $a, $b ) {
			return $b[1] <=> $a[1] ? $b[1] <=> $a[1] : strcasecmp( $a[0], $b[0] );
		} );
		return $o;
	}

	/* ---------- the places to join ---------- */

	/**
	 * The places this person deals with, in order: key => array( state, words ). state: done, started, todo, opt or skip.
	 * What the catalog already shows counts: a song with an MLC number means The MLC is joined.
	 */
	public static function places( $songs ) {
		$a    = self::answers();
		$me   = self::me();
		$soc  = '' === $me ? '' : self::society_of( $me );
		$o    = array();
		$mark = function ( $k, $done, $else ) use ( $a ) {
			$m = $a['joined'][ $k ] ?? '';
			return $done || 'done' === $m ? 'done' : ( 'started' === $m ? 'started' : ( 'covered' === $m ? 'skip' : $else ) );
		};
		if ( '' !== $soc && '-' !== $soc[0] ) {
			$k       = isset( Songpress_GuideApply::SOCIETIES[ $soc ] ) ? $soc : 'abroad';
			$o[ $k ] = array( 'done', sprintf( /* translators: %s: a society */ __( 'You are with %s', 'songpress' ), self::society_name( $soc, $me ) ) );
		} elseif ( '-' !== $a['me'] ) {
			$can = Songpress_GuideApply::for_country( '' === $a['country'] ? 'us' : $a['country'] );
			foreach ( $can ? $can : array( 'abroad' ) as $k ) {
				$o[ $k ] = array( $mark( $k, false, 'todo' ), 1 < count( $can ) ? __( 'Join one of these two, not both', 'songpress' ) : __( 'Join this one first', 'songpress' ) );
			}
		}
		$mlc = false;
		foreach ( $songs as $w ) {
			$mlc = $mlc || isset( $w->codes['mlc'] );
		}
		if ( ! in_array( $soc, array( 'gema', 'sacem' ), true ) ) {
			$pub            = 'yes' === $a['pubname'] || ( 'no' !== $a['pubname'] && self::has_publisher() );
			$o['publisher'] = array( $mark( 'publisher', $pub, 'yes' === $a['collects'] ? 'skip' : 'opt' ), $pub ? __( 'You have one', 'songpress' ) : __( 'Collects the publisher\'s half', 'songpress' ) );
		}
		$need         = self::needs_mlc( $a, 'in' === ( Songpress_GuideApply::SOCIETIES[ $soc ]['mech'] ?? '' ) );
		$o['mlc']     = array( $mark( 'mlc', $mlc, $need ? 'todo' : 'skip' ), $mlc ? __( 'Songs of yours have MLC numbers', 'songpress' ) : ( 'yes' === $a['collects'] ? __( 'Your publisher does this', 'songpress' ) : ( $need ? __( 'Collects from US streams for the song', 'songpress' ) : __( 'Your society covers this', 'songpress' ) ) ) );
		$c            = Songpress_SoundExchange::counts();
		$sx           = ! empty( $c['filed'] ) || ! empty( $c['progress'] );
		$o['soundex'] = array( $mark( 'soundex', $sx, 'none' === $a['recordings'] ? 'skip' : 'todo' ), $sx ? __( 'Recordings of yours are there', 'songpress' ) : ( 'none' === $a['recordings'] ? __( 'The recordings aren\'t yours', 'songpress' ) : __( 'Collects for the recording', 'songpress' ) ) );
		return $o;
	}

	private static function has_publisher() {
		global $wpdb;
		return (bool) $wpdb->get_var( 'SELECT 1 FROM ' . Songpress_Install::table( 'profiles' ) . " WHERE kind = 'publisher' LIMIT 1" ); // phpcs:ignore WordPress.DB
	}

	/* ---------- handlers ---------- */

	private static function posted( $what ) {
		check_admin_referer( 'songpress_guide_' . $what );
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- each handler cleans what it reads
	}

	private static function word( $in, $k ) {
		return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? trim( sanitize_text_field( (string) $in[ $k ] ) ) : '';
	}

	private static function go( $in, $args, $msg = '' ) {
		$ret = wp_validate_redirect( esc_url_raw( self::word( $in, 'sp_return' ) ), Songpress_Editor::list_url() );
		$ret = remove_query_arg( array( 'g', 'q', 'a', 'step', 'work', 'pg', 'g_ok' ), $ret );
		wp_safe_redirect( add_query_arg( array_merge( array( 'sp_page' => 'publishing' ), $args, '' !== $msg ? array( 'g_ok' => rawurlencode( $msg ) ) : array() ), $ret ) );
		exit;
	}

	/** One question's answer. Anything that is not one of its choices is ignored. */
	public static function handle_answer() {
		$in = self::posted( 'answer' );
		$q  = self::word( $in, 'q' );
		$v  = self::word( $in, 'v' );
		if ( ! in_array( $q, self::ASK, true ) ) {
			self::go( $in, array( 'g' => 'ask' ) );
		}
		if ( 'me' === $q ) {
			$v = Songpress_NotPeople::clean( '+' === $v ? self::word( $in, 'other' ) : $v ); // an AI tool is nobody's name
			if ( '' !== $v ) {
				self::save( array( 'me' => mb_substr( $v, 0, 190 ) ) );
			}
		} elseif ( 'society' === $q ) {
			$me = self::me();
			$v  = '+' === $v ? self::word( $in, 'other' ) : $v; // an empty box never takes a saved society off
			if ( '' !== $me && '' !== $v ) {
				self::set_society( $me, $v );
				self::set_ipi( $me, self::word( $in, 'ipi' ) );
			}
		} elseif ( isset( self::choices( $q )[ $v ] ) ) {
			self::save( array( $q => $v ) );
		}
		if ( ! self::answered( $q ) ) { // nothing was chosen: the same question again
			self::go( $in, array( 'g' => 'ask', 'q' => $q ) );
		}
		$next = ! empty( $in['one'] ) ? '' : self::open_question();
		self::go( $in, '' !== $next ? array( 'g' => 'ask', 'q' => $next ) : ( ! empty( $in['one'] ) ? array( 'g' => 'ask' ) : array( 'g' => 'join' ) ), ! empty( $in['one'] ) || '' !== $next ? '' : __( 'Your answers are saved.', 'songpress' ) );
	}

	/** The Writers list: only the ones that were changed are written. */
	public static function handle_writers() {
		$in = self::posted( 'writers' );
		$n  = 0;
		foreach ( (array) ( $in['w'] ?? array() ) as $r ) {
			$name = is_array( $r ) ? self::word( $r, 'n' ) : '';
			$v    = is_array( $r ) ? self::word( $r, 's' ) : '';
			$v    = '+' === $v ? self::word( $r, 'o' ) : $v;
			if ( '' === $name ) {
				continue;
			}
			$did = false;
			if ( isset( $r['s'] ) && $v !== self::word( $r, 'was' ) && ! ( '' === $v && '+' === self::word( $r, 's' ) ) ) {
				self::set_society( $name, $v );
				$did = true;
			}
			if ( '' !== self::word( $r, 'i' ) ) {
				self::set_ipi( $name, self::word( $r, 'i' ) );
				$did = true;
			}
			$n += $did ? 1 : 0;
		}
		self::go( $in, array( 'g' => 'writers', 'pg' => max( 1, absint( $in['pg'] ?? 1 ) ) ), $n ? sprintf( /* translators: %s: number of writers */ _n( 'Saved %s writer.', 'Saved %s writers.', $n, 'songpress' ), number_format_i18n( $n ) ) : __( 'Nothing was changed.', 'songpress' ) );
	}

	/** The society you are with, when it is another one than $k. */
	private static function other_society( $k ) {
		$has = '' === self::me() ? '' : self::society_of( self::me() );
		return '' === $has || '-' === $has[0] || $k === $has || ! isset( Songpress_GuideApply::SOCIETIES[ $k ] ) ? '' : self::society_name( $has, self::me() );
	}

	/** How far you are with one place. Joining a society also writes it on you as a writer. */
	public static function handle_joined() {
		$in = self::posted( 'joined' );
		$k  = self::word( $in, 'a' );
		$st = self::word( $in, 'state' );
		if ( Songpress_GuideApply::get( $k ) && in_array( $st, array( '', 'started', 'done', 'covered' ), true ) ) {
			$j   = self::answers()['joined'];
			$was = $j[ $k ] ?? '';
			unset( $j[ $k ] );
			if ( '' !== $st ) {
				$j[ $k ] = $st;
			}
			$me = self::me();
			$is = isset( Songpress_GuideApply::SOCIETIES[ $k ] );
			if ( 'done' === $st && $is && '' !== self::other_society( $k ) ) { // a society that is already on you is changed under Your answers, never from here
				self::go( $in, array( 'g' => 'join', 'a' => $k ) );
			}
			self::save( array( 'joined' => $j ) );
			if ( 'done' === $st && $is && '' !== $me && self::society_of( $me ) !== $k ) {
				self::set_society( $me, Songpress_GuideApply::SOCIETIES[ $k ]['name'] );
				self::save( array( 'wrote' => $k . '|' . self::person_key( $me ) ) );
			} elseif ( '' === $st && 'done' === $was && '' !== $me && self::society_of( $me ) === $k && self::answers()['wrote'] === $k . '|' . self::person_key( $me ) ) { // Undo takes off only what that press wrote
				self::set_society( $me, self::NONE );
			}
			if ( 'done' === $st && $is && '' !== $me ) {
				self::set_ipi( $me, self::word( $in, 'ipi' ) );
			}
			if ( 'publisher' === $k && ( 'done' === $st || 'done' === $was ) ) {
				self::save( array( 'pubname' => 'done' === $st ? 'yes' : 'no' ) );
			}
		}
		self::go( $in, array( 'g' => 'join' ), __( 'Saved.', 'songpress' ) );
	}

	/** "I've registered it": the same In progress that Registrations has, with today as its start. Or taken back. The number itself goes in the song's Publishing section. */
	public static function handle_sent() {
		$in  = self::posted( 'sent' );
		$fam = absint( $in['family_id'] ?? 0 );
		$soc = self::word( $in, 'soc' );
		$do  = self::word( $in, 'do' );
		$msg = '';
		if ( $fam && in_array( $do, array( 'sent', 'back', 'done' ), true ) && self::songs( array( $fam ) ) ) {
			if ( isset( Songpress_Registrations::SOCIETIES[ $soc ] ) ) {
				if ( 'done' !== $do ) {
					Songpress_Registrations::set_progress( $fam, $soc, 'sent' === $do );
				}
			} elseif ( 'other' === $soc || isset( Songpress_GuideApply::SOCIETIES[ $soc ] ) ) {
				self::mark( $fam, self::mark_key( $soc ), $do );
			}
			$msg = 'back' === $do ? __( 'Taken back.', 'songpress' ) : __( 'Marked.', 'songpress' );
		}
		$work = absint( $in['work'] ?? 0 );
		self::go( $in, $work ? array( 'work' => $work ) : array_filter( array( 'step' => sanitize_key( $in['step'] ?? '' ), 'pg' => absint( $in['pg'] ?? 0 ) ) ), $msg );
	}

	/** A society that has no column in Registrations: one row in the same table, under a key only the guide reads. */
	private static function mark( $fam, $key, $do ) {
		global $wpdb;
		$t   = Songpress_Install::table( 'registrations' );
		$row = array( 'in_progress' => 'sent' === $do ? 1 : 0, 'started_on' => 'sent' === $do ? self::today() : null, 'note' => 'done' === $do ? 'registered' : '', 'updated_at' => current_time( 'mysql' ), 'updated_by' => get_current_user_id() );
		$id  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND society = %s", $fam, $key ) ); // phpcs:ignore WordPress.DB
		if ( $id ) {
			$wpdb->update( $t, $row, array( 'id' => (int) $id ) );
		} elseif ( 'back' !== $do ) {
			$wpdb->insert( $t, $row + array( 'family_id' => $fam, 'society' => $key, 'reference' => '' ) );
		}
	}

	/** Somebody else wrote this song: it then has only the steps for a recording. */
	public static function handle_theirs() {
		$in   = self::posted( 'theirs' );
		$fam  = absint( $in['family_id'] ?? 0 );
		$list = array_values( array_diff( array_map( 'intval', self::answers()['theirs'] ), array( $fam ) ) );
		if ( $fam && ! empty( $in['on'] ) ) {
			$list[] = $fam;
		}
		self::save( array( 'theirs' => $list ) );
		self::go( $in, array( 'work' => absint( $in['work'] ?? 0 ) ), __( 'Saved.', 'songpress' ) );
	}

	/* ---------- the questions ---------- */

	/** What a question can be answered with: value => array( words, a line under it ). */
	public static function choices( $q ) {
		$say = array(
			'collects'   => array(
				'no'     => array( __( 'No, nobody', 'songpress' ), '' ),
				'yes'    => array( __( 'Yes', 'songpress' ), __( 'A publisher, or a service such as Songtrust, CD Baby Pro or TuneCore Publishing', 'songpress' ) ),
				'unsure' => array( __( 'I\'m not sure', 'songpress' ), __( 'Look for a publishing or administration contract. A plain distributor like DistroKid doesn\'t do this.', 'songpress' ) ),
			),
			'pubname'    => array(
				'yes' => array( __( 'Yes', 'songpress' ), '' ),
				'no'  => array( __( 'Not yet', 'songpress' ), '' ),
				'na'  => array( __( 'I don\'t want one', 'songpress' ), '' ),
			),
			'recordings' => array(
				'both'    => array( __( 'I own them and perform on them', 'songpress' ), __( 'You paid for your own recordings and play or sing on them', 'songpress' ) ),
				'own'     => array( __( 'I own them, others perform', 'songpress' ), '' ),
				'perform' => array( __( 'I perform, a label owns them', 'songpress' ), '' ),
				'none'    => array( __( 'Neither, I only write', 'songpress' ), '' ),
			),
			'covers'     => array(
				'no'  => array( __( 'No, only our own songs', 'songpress' ), '' ),
				'yes' => array( __( 'Yes, sometimes', 'songpress' ), '' ),
			),
			'ai'         => array(
				'no'  => array( __( 'No', 'songpress' ), '' ),
				'yes' => array( __( 'Yes', 'songpress' ), __( 'For example Suno for a recording, or a tool that helps with words or music', 'songpress' ) ),
			),
		);
		if ( 'country' === $q ) {
			return array_map( function ( $c ) {
				return array( $c, '' );
			}, Songpress_GuideApply::countries() );
		}
		return $say[ $q ] ?? array();
	}

	/** A question's words and the line under them. */
	private static function question( $q ) {
		return array(
			'me'         => array( __( 'Which writer are you?', 'songpress' ), __( 'So the guide knows which steps are yours.', 'songpress' ) ),
			'country'    => array( __( 'Where do you live?', 'songpress' ), __( 'You usually join the society in your own country.', 'songpress' ) ),
			'society'    => array( __( 'Which society are you with?', 'songpress' ), __( 'The one that pays you when a song is played or performed.', 'songpress' ) ),
			'collects'   => array( __( 'Does a company already collect for your songs?', 'songpress' ), __( 'If one does, it registers your songs for you, and you shouldn\'t do it twice.', 'songpress' ) ),
			'pubname'    => array( __( 'Do you have your own publishing name?', 'songpress' ), __( 'A name that a society has approved for you as a publisher.', 'songpress' ) ),
			'recordings' => array( __( 'Who do your recordings belong to?', 'songpress' ), __( 'Recordings earn money of their own, apart from the song.', 'songpress' ) ),
			'covers'     => array( __( 'Do you release songs other people wrote?', 'songpress' ), __( 'Those need a license, and only the recording\'s steps.', 'songpress' ) ),
			'ai'         => array( __( 'Do you use AI in making your songs?', 'songpress' ), __( 'Societies take songs that a person wrote with some help from AI, but not songs made entirely by AI.', 'songpress' ) ),
		)[ $q ];
	}

	/** An answer as the summary shows it, or ''. */
	private static function answer_words( $q ) {
		$a = self::answers();
		if ( 'me' === $q ) {
			return '-' === $a['me'] ? __( 'I manage songs for other writers', 'songpress' ) : $a['me'];
		}
		if ( 'society' === $q ) {
			$k = '-' === $a['me'] || '' === self::me() ? '' : self::society_of( self::me() );
			return '-' === $a['me'] ? __( 'Set for each writer, on Writers', 'songpress' ) : ( self::NONE === $k ? __( 'Not with one yet', 'songpress' ) : ( self::UNKNOWN === $k ? __( 'Not sure', 'songpress' ) : ( '' === $k ? '' : self::society_name( $k, self::me() ) ) ) );
		}
		return self::choices( $q )[ $a[ $q ] ][0] ?? '';
	}

	/* ---------- the screen ---------- */

	private static function form( $what, $hidden, $class = '', $return = null ) {
		$o = '<form method="post"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_guide_' . $what, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_guide_' . esc_attr( $what ) . '"><input type="hidden" name="sp_return" value="' . esc_attr( $return ?? self::url() ) . '">';
		foreach ( $hidden as $k => $v ) {
			$o .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $o;
	}

	private static function chip( $state ) {
		$say = array(
			'done'    => array( 'green', __( 'Done', 'songpress' ) ),
			'todo'    => array( 'gold', __( 'To do', 'songpress' ) ),
			'next'    => array( 'spg-next', __( 'Next', 'songpress' ) ),
			'started' => array( 'gold', __( 'Started', 'songpress' ) ),
			'wait'    => array( 'gold', __( 'Waiting', 'songpress' ) ),
			'later'   => array( 'spg-off', __( 'Later', 'songpress' ) ),
			'opt'     => array( 'spg-off', __( 'Good to have', 'songpress' ) ),
			'skip'    => array( 'spg-off', __( 'Not needed', 'songpress' ) ),
			'free'    => array( 'spg-off', __( 'Optional', 'songpress' ) ),
		)[ $state ];
		return '<span class="spr-chip ' . $say[0] . '">' . esc_html( $say[1] ) . '</span>';
	}

	private static function get( $k ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'registrations' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$g    = self::get( 'g' );
		$work = absint( self::get( 'work' ) );
		$tabs = array( '' => __( 'Next steps', 'songpress' ), 'writers' => __( 'Writers', 'songpress' ), 'join' => __( 'Joining', 'songpress' ), 'copyright' => __( 'Copyright', 'songpress' ), 'ask' => __( 'Your answers', 'songpress' ) );
		$g    = isset( $tabs[ $g ] ) ? $g : '';
		$o    = '<div class="songpress sp-app sp-editor sp-guide"><div class="spe-top">' . ( $work ? Songpress_Screens::back( self::url(), __( 'Next steps', 'songpress' ) ) : ( '' !== self::get( 'a' ) ? Songpress_Screens::back( self::url( array( 'g' => 'join' ) ), __( 'Joining', 'songpress' ) ) : '' ) ) . '<h2>' . esc_html__( 'Publishing guide', 'songpress' ) . '</h2></div>';
		if ( '' !== self::get( 'g_ok' ) ) {
			$o .= '<p class="spe-note ok">' . esc_html( self::get( 'g_ok' ) ) . '</p>';
		}
		$q   = self::open_question();
		$ask = in_array( self::get( 'q' ), self::ASK, true ) ? self::get( 'q' ) : ( '' === self::answers()['me'] ? 'me' : '' );
		if ( 'ask' === $g && '' !== $ask ) {
			return $o . self::render_question( 'society' === $ask && '' === self::me() ? 'me' : $ask ) . '</div>' . self::js();
		}
		$o .= '<p class="spr-tabs">';
		foreach ( $tabs as $k => $l ) {
			$o .= '<a class="spe-btn' . ( $k === $g ? ' on' : '' ) . '" href="' . esc_url( self::url( '' === $k ? array() : array( 'g' => $k ) ) ) . '">' . esc_html( $l ) . '</a> ';
		}
		$o .= '</p>';
		if ( '' !== $q && in_array( $g, array( '', 'join' ), true ) && ! $work && '' === self::get( 'a' ) ) {
			$left = count( array_filter( self::ASK, function ( $x ) {
				return ! self::answered( $x );
			} ) );
			$o   .= '<div class="spg-card spg-start"><p><b>' . esc_html__( 'A few questions first', 'songpress' ) . '</b> ' . esc_html( sprintf( /* translators: %s: number of questions */ _n( '%s short question makes these steps fit you.', '%s short questions make these steps fit you.', $left, 'songpress' ), number_format_i18n( $left ) ) ) . '</p><a class="spe-btn on" href="' . esc_url( self::url( array( 'g' => 'ask', 'q' => $q ) ) ) . '">' . esc_html__( 'Answer them', 'songpress' ) . '</a></div>';
		}
		if ( $work ) {
			$o .= self::render_song( $work );
		} elseif ( 'writers' === $g ) {
			$o .= self::render_writers();
		} elseif ( 'join' === $g ) {
			$o .= Songpress_GuideApply::get( self::get( 'a' ) ) ? self::render_place( self::get( 'a' ) ) : self::render_places();
		} elseif ( 'copyright' === $g ) {
			$o .= '<h3>' . esc_html__( 'Copyright, in plain words', 'songpress' ) . '</h3>' . Songpress_GuideApply::copyright_html( self::today(), 'yes' === self::answers()['ai'] );
		} elseif ( 'ask' === $g ) {
			$o .= self::render_answers();
		} else {
			$o .= self::render_next();
		}
		return $o . '</div>' . self::js();
	}

	private static function render_answers() {
		$o = '<h3>' . esc_html__( 'Your answers', 'songpress' ) . '</h3><ul class="spg-list">';
		foreach ( self::ASK as $q ) {
			if ( self::answered( $q ) ) {
				$o .= '<li><span class="spg-main"><small>' . esc_html( self::question( $q )[0] ) . '</small><b>' . esc_html( self::answer_words( $q ) ) . '</b></span><a class="spe-btn" href="' . esc_url( 'society' === $q && '-' === self::answers()['me'] ? self::url( array( 'g' => 'writers' ) ) : self::url( array( 'g' => 'ask', 'q' => $q, 'one' => 1 ) ) ) . '">' . esc_html__( 'Change', 'songpress' ) . '</a></li>';
			}
		}
		return $o . '</ul>' . ( '' !== self::open_question() ? '<p><a class="spe-btn on" href="' . esc_url( self::url( array( 'g' => 'ask', 'q' => self::open_question() ) ) ) . '">' . esc_html__( 'Answer the rest', 'songpress' ) . '</a></p>' : '' );
	}

	private static function pick( $name, $value, $on, $label, $sub = '' ) {
		return '<label class="sps-pick"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $on, true, false ) . ' required><span>' . esc_html( $label ) . ( '' !== $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</span></label>';
	}

	private static function render_question( $q ) {
		$a   = self::answers();
		$n   = array_search( $q, self::ASK, true ) + 1;
		$one = '' !== self::get( 'one' );
		list( $ask, $sub ) = self::question( $q );
		$o  = self::form( 'answer', array( 'q' => $q ) + ( $one ? array( 'one' => 1 ) : array() ), 'sps-card spg-ask' );
		$o .= '<p class="spg-count">' . esc_html( sprintf( /* translators: 1: this question, 2: all of them */ __( 'Question %1$s of %2$s', 'songpress' ), $n, count( self::ASK ) ) ) . '</p><h3>' . esc_html( $ask ) . '</h3><p class="spe-help">' . esc_html( $sub ) . '</p>';
		if ( 'me' === $q ) {
			$u    = wp_get_current_user();
			$list = array_slice( self::writers( self::songs() ), 0, 200 );
			$mine = '' !== $a['me'] ? $a['me'] : ( $u && ! empty( $u->display_name ) ? (string) $u->display_name : '' );
			$key  = Songpress_Profiles::key( $mine );
			$p    = Songpress_Profiles::find( $mine );
			$on   = isset( $list[ $key ] ) ? $key : ( $p && isset( $list[ $p->name_key ] ) ? $p->name_key : '' );
			$o   .= '<label class="spe-field"><span>' . esc_html__( 'Your name on songs', 'songpress' ) . '</span><select name="v" required data-other="1">';
			if ( '' === $on && '' !== $mine && '-' !== $mine ) {
				$o .= '<option value="' . esc_attr( $mine ) . '" selected>' . esc_html( $mine ) . '</option>';
			}
			foreach ( $list as $k => $w ) {
				$o .= '<option value="' . esc_attr( $w[0] ) . '"' . selected( (string) $k, $on, false ) . '>' . esc_html( $w[0] ) . '</option>';
			}
			$o .= '<option value="-"' . selected( $a['me'], '-', false ) . '>' . esc_html__( 'I manage songs for other writers', 'songpress' ) . '</option><option value="+">' . esc_html__( 'Another name', 'songpress' ) . '</option></select></label>' . self::other( __( 'Your name as a writer', 'songpress' ), 'other', '' );
		} elseif ( 'society' === $q ) {
			$me = self::me();
			$o .= '<label class="spe-field"><span>' . esc_html( $me ) . '</span>' . self::society_select( 'v', $me, true ) . '</label>' . self::other( __( 'Its name', 'songpress' ), 'other', '' ) . self::ipi_box( $me, 'ipi' );
		} elseif ( 'country' === $q ) {
			$o .= '<label class="spe-field"><span>' . esc_html__( 'Country', 'songpress' ) . '</span><select name="v" required>';
			foreach ( Songpress_GuideApply::countries() as $k => $l ) {
				$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $a['country'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$o .= '</select></label>';
		} else {
			foreach ( self::choices( $q ) as $k => $l ) {
				$o .= self::pick( 'v', $k, $a[ $q ] === $k, $l[0], $l[1] );
			}
		}
		$back = $n > 1 && ! $one ? '<a class="spe-btn" href="' . esc_url( self::url( array( 'g' => 'ask', 'q' => self::ASK[ $n - 2 ] ) ) ) . '">' . esc_html__( 'Back', 'songpress' ) . '</a>' : '';
		return $o . '<p class="sps-go"><button type="submit" class="spe-btn on">' . esc_html( $one ? __( 'Save', 'songpress' ) : __( 'Next', 'songpress' ) ) . '</button>' . $back . '<a class="spe-btn" href="' . esc_url( self::url( $one ? array( 'g' => 'ask' ) : array() ) ) . '">' . esc_html( $one ? __( 'Cancel', 'songpress' ) : __( 'Finish later', 'songpress' ) ) . '</a></p></form>';
	}

	/** Every society, the ones where this person lives first, then what else can be true. What a person has now is always in it. */
	private static function society_select( $name, $writer, $me = false ) {
		$p    = Songpress_Profiles::find( $writer );
		$now  = $p ? trim( (string) $p->pro ) : '';
		$key  = self::society_of( $writer );
		$home = Songpress_GuideApply::for_country( self::answers()['country'] );
		$all  = array_values( array_unique( array_merge( $home, array_keys( Songpress_GuideApply::SOCIETIES ) ) ) );
		$val  = '' === $key || '-' === $key[0] ? $key : $now;
		$o    = '<select name="' . esc_attr( $name ) . '" data-other="1"' . ( $me ? ' required' : '' ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: a writer */ __( 'Society of %s', 'songpress' ), $writer ) ) . '">';
		$opts = array( '' => $me ? __( 'Choose', 'songpress' ) : __( 'Not chosen yet', 'songpress' ) );
		foreach ( $all as $k ) {
			$n          = Songpress_GuideApply::SOCIETIES[ $k ]['name'];
			$opts[ $k === $key ? $now : $n ] = $k === $key ? $now : $n; // "ASCAP (writer)" stays as it was written
		}
		if ( 'other' === $key ) {
			$opts[ $now ] = $now;
		}
		$opts += array( '+' => __( 'Another society', 'songpress' ), self::NONE => $me ? __( 'I\'m not with one yet', 'songpress' ) : __( 'Not with a society', 'songpress' ), self::UNKNOWN => __( 'I don\'t know', 'songpress' ) );
		foreach ( $opts as $v => $l ) {
			$o .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $v, $val, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $o . '</select>';
	}

	/** A box that is only there once "another" is chosen, so no empty one shows. */
	private static function other( $label, $name, $value ) {
		return '<label class="spe-field spg-other" hidden><span>' . esc_html( $label ) . '</span><input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="190"></label>';
	}

	/** The IPI number when there is one; otherwise a line that opens a box for it. */
	private static function ipi_box( $writer, $name ) {
		$p = Songpress_Profiles::find( $writer );
		if ( $p && '' !== trim( (string) $p->ipi ) ) {
			return '<span class="spg-ipi">IPI ' . esc_html( $p->ipi ) . '</span>';
		}
		return '<details class="spg-ipi"><summary>' . esc_html__( 'Add IPI number', 'songpress' ) . '</summary><input type="text" name="' . esc_attr( $name ) . '" inputmode="numeric" pattern="[0-9 .]{9,14}" aria-label="' . esc_attr( sprintf( /* translators: %s: a writer */ __( 'IPI number of %s', 'songpress' ), $writer ) ) . '" title="' . esc_attr__( 'Nine to eleven digits', 'songpress' ) . '"></details>';
	}

	private static function pager( $n, $pg, $args ) {
		$last = (int) ceil( $n / self::PER );
		if ( $last < 2 ) {
			return '';
		}
		$to = function ( $p, $l ) use ( $args ) {
			return '<a class="spe-btn" href="' . esc_url( self::url( $args + array( 'pg' => $p ) ) ) . '">' . esc_html( $l ) . '</a> ';
		};
		return '<p class="spg-pager">' . ( $pg > 1 ? $to( $pg - 1, __( 'Previous', 'songpress' ) ) : '' ) . '<span>' . esc_html( sprintf( /* translators: 1: this page, 2: number of pages */ __( 'Page %1$s of %2$s', 'songpress' ), $pg, $last ) ) . '</span> ' . ( $pg < $last ? $to( $pg + 1, __( 'Next page', 'songpress' ) ) : '' ) . '</p>';
	}

	private static function page( $n ) {
		return min( max( 1, absint( self::get( 'pg' ) ) ), max( 1, (int) ceil( $n / self::PER ) ) );
	}

	private static function render_writers() {
		$all  = self::writers( self::songs() );
		$left = 0;
		foreach ( $all as $k => $w ) {
			$all[ $k ][2] = '' === self::society_of( $w[0] );
			$left        += $all[ $k ][2] ? 1 : 0;
		}
		uasort( $all, function ( $a, $b ) { // the ones without a society first
			return $b[2] <=> $a[2] ? $b[2] <=> $a[2] : ( $b[1] <=> $a[1] ? $b[1] <=> $a[1] : strcasecmp( $a[0], $b[0] ) );
		} );
		$pg = self::page( count( $all ) );
		$o  = '<h3>' . esc_html__( 'Which society is each writer with?', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Each writer is paid by their own society, so writers of one song can be with different ones.', 'songpress' ) . ( $left ? ' <b>' . esc_html( sprintf( /* translators: %s: number of writers */ _n( '%s writer has none chosen yet.', '%s writers have none chosen yet.', $left, 'songpress' ), number_format_i18n( $left ) ) ) . '</b>' : '' ) . '</p>';
		if ( ! $all ) {
			return $o . '<p class="spe-help">' . esc_html__( 'No song has a writer yet. Add writers to a song and they appear here.', 'songpress' ) . '</p>';
		}
		$o .= self::form( 'writers', array( 'pg' => $pg ) ) . '<ul class="spg-list spg-writers">';
		$i  = 0;
		foreach ( array_slice( $all, ( $pg - 1 ) * self::PER, self::PER, true ) as $w ) {
			$p   = Songpress_Profiles::find( $w[0] );
			$k   = self::society_of( $w[0] );
			$was = '' === $k || '-' === $k[0] ? $k : trim( (string) $p->pro );
			$n   = 'w[' . $i++ . ']';
			$o  .= '<li><span class="spg-main"><b>' . esc_html( $w[0] ) . '</b><small>' . esc_html( sprintf( /* translators: %s: number of songs */ _n( '%s song', '%s songs', $w[1], 'songpress' ), number_format_i18n( $w[1] ) ) ) . '</small></span><input type="hidden" name="' . esc_attr( $n ) . '[n]" value="' . esc_attr( $w[0] ) . '"><input type="hidden" name="' . esc_attr( $n ) . '[was]" value="' . esc_attr( $was ) . '"><span class="spg-pick">' . self::society_select( $n . '[s]', $w[0] ) . self::other( __( 'Its name', 'songpress' ), $n . '[o]', '' ) . '</span>' . self::ipi_box( $w[0], $n . '[i]' ) . '</li>';
		}
		return $o . '</ul><p><button type="submit" class="spe-btn on">' . esc_html__( 'Save societies', 'songpress' ) . '</button></p></form>' . self::pager( count( $all ), $pg, array( 'g' => 'writers' ) );
	}

	private static function render_places() {
		$o = '<h3>' . esc_html__( 'Where to join', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Each one collects a different kind of money. The free ones that get you paid come first.', 'songpress' ) . '</p>' . self::yours() . '<ul class="spg-list">';
		$row = function ( $url, $name, $words, $state ) {
			return '<li><a class="spg-go" href="' . esc_url( $url ) . '"><span class="spg-main"><b>' . esc_html( $name ) . '</b><small>' . esc_html( $words ) . '</small></span>' . self::chip( $state ) . '</a></li>';
		};
		foreach ( self::places( self::songs() ) as $k => $s ) {
			$o .= $row( self::url( array( 'g' => 'join', 'a' => $k ) ), Songpress_GuideApply::get( $k )['name'], $s[1], $s[0] );
		}
		return $o . $row( self::url( array( 'g' => 'copyright' ) ), __( 'US Copyright Office', 'songpress' ), __( 'Your songs are copyrighted already, for free. Paid registration is for the few that need it.', 'songpress' ), 'free' ) . '</ul>';
	}

	/** Said on every screen that leads to an application. */
	private static function yours() {
		return '<p class="spg-yours">' . esc_html__( 'SongPress gets you ready. Joining, signing, ID checks, tax and bank details, and paying are yours to do, on their own site.', 'songpress' ) . '</p>';
	}

	private static function copy_row( $label, $value ) {
		return '' === trim( (string) $value ) ? '' : '<li><span class="spg-main"><small>' . esc_html( $label ) . '</small><b>' . esc_html( $value ) . '</b></span><button type="button" class="spe-btn spg-copy" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'songpress' ) . '</button></li>';
	}

	private static function render_place( $k ) {
		$t     = Songpress_GuideApply::get( $k );
		$songs = self::songs();
		$state = self::places( $songs )[ $k ][0] ?? ( self::answers()['joined'][ $k ] ?? '' );
		$o     = '<h3>' . esc_html( $t['name'] ) . ( '' !== $state && 'covered' !== $state ? ' ' . self::chip( $state ) : '' ) . '</h3><div class="spg-text"><p class="spg-lead">' . esc_html( $t['what'] ) . '</p>';
		foreach ( array( 'who' => __( 'Who it is for', 'songpress' ), 'cost' => __( 'What it costs', 'songpress' ) ) as $f => $l ) {
			$o .= '' !== $t[ $f ] ? '<h4>' . esc_html( $l ) . '</h4><p>' . esc_html( $t[ $f ] ) . '</p>' : '';
		}
		$list = function ( $tag, $rows ) {
			return '<' . $tag . '><li>' . implode( '</li><li>', array_map( 'esc_html', $rows ) ) . '</li></' . $tag . '>';
		};
		$then = '' !== $t['then'] ? '<h4>' . esc_html__( 'Once you are in', 'songpress' ) . '</h4><p>' . esc_html( $t['then'] ) . '</p>' : '';
		if ( 'done' !== $state && $t['steps'] ) {
			$o .= '<h4>' . esc_html__( 'Have ready', 'songpress' ) . '</h4>' . $list( 'ul', $t['ready'] );
			$own = self::details( $songs );
			$o  .= '' !== $own ? '<h4>' . esc_html__( 'What SongPress has for the form', 'songpress' ) . '</h4><ul class="spg-list spg-copylist">' . $own . '</ul>' : '';
			$o  .= '<h4>' . esc_html__( 'Your steps', 'songpress' ) . '</h4>' . $list( 'ol', $t['steps'] ) . self::yours();
		}
		$o .= $then . ( $t['watch'] ? '<h4>' . esc_html__( 'Good to know', 'songpress' ) . '</h4>' . $list( 'ul', $t['watch'] ) : '' );
		if ( $t['links'] ) {
			$o .= '<p class="spg-links">';
			foreach ( $t['links'] as $l => $u ) {
				$o .= Songpress_GuideApply::link( $l, $u, 'done' !== $state && array_key_first( $t['links'] ) === $l );
			}
			$o .= '</p>' . Songpress_GuideApply::fine();
		}
		$btn = function ( $st, $l, $extra = '' ) use ( $k ) {
			return self::form( 'joined', array( 'a' => $k, 'state' => $st ), 'spg-inline' ) . $extra . '<button type="submit" class="spe-btn">' . esc_html( $l ) . '</button></form>';
		};
		$had = '' !== ( self::answers()['joined'][ $k ] ?? '' );
		$has = self::other_society( $k );
		if ( '' !== $has ) {
			return $o . '<p>' . esc_html( sprintf( /* translators: %s: a society */ __( 'You are with %s. A writer is with one society at a time, so you change it under Your answers.', 'songpress' ), $has ) ) . '</p><p class="spg-links"><a class="spe-btn" href="' . esc_url( self::url( array( 'g' => 'ask', 'q' => 'society', 'one' => 1 ) ) ) . '">' . esc_html__( 'Change my society', 'songpress' ) . '</a></p></div>';
		}
		$o  .= '<div class="spg-links">';
		if ( ! in_array( $state, array( 'done', 'started' ), true ) && $t['steps'] ) {
			$o .= $btn( 'started', __( 'I\'ve started', 'songpress' ) );
		}
		if ( 'done' !== $state && ( 'abroad' !== $k ) ) {
			$o .= $btn( 'done', 'publisher' === $k ? __( 'I have one now', 'songpress' ) : __( 'I\'m a member now', 'songpress' ) );
		} elseif ( 'done' !== $state ) {
			$o .= '<a class="spe-btn" href="' . esc_url( self::url( array( 'g' => 'ask', 'q' => 'society', 'one' => 1 ) ) ) . '">' . esc_html__( 'I\'m a member now', 'songpress' ) . '</a> ';
		}
		if ( 'mlc' === $k && in_array( $state, array( 'todo', 'started' ), true ) && 'us' !== self::answers()['country'] && '' !== self::answers()['country'] ) {
			$o .= $btn( 'covered', __( 'My society covers this', 'songpress' ) );
		}
		if ( $had ) {
			$o .= $btn( '', __( 'Undo', 'songpress' ) );
		}
		return $o . '</div></div>';
	}

	/** What the forms ask for that is already here. Only what there is. */
	private static function details( $songs ) {
		$me = self::me();
		$p  = '' === $me ? null : Songpress_Profiles::find( $me );
		$o  = self::copy_row( __( 'Name', 'songpress' ), $me );
		foreach ( $p ? array( 'ipi' => 'IPI', 'email' => __( 'Email', 'songpress' ), 'phone' => __( 'Phone', 'songpress' ), 'address' => __( 'Address', 'songpress' ), 'website' => __( 'Website', 'songpress' ) ) : array() as $f => $l ) {
			$o .= self::copy_row( $l, preg_replace( '/\s*\n\s*/', ', ', trim( (string) $p->$f ) ) );
		}
		$one = null;
		foreach ( $songs as $w ) {
			$mine = '' !== $me && array_filter( $w->writers, function ( $c ) use ( $me ) {
				return self::is_me( $c->name, Songpress_Profiles::key( $me ) );
			} );
			if ( $mine && array_filter( $w->out, array( __CLASS__, 'is_released' ) ) && ( ! $one || $w->release > $one->release ) ) {
				$one = $w;
			}
		}
		return $o . ( $one ? self::copy_row( __( 'A song that is out', 'songpress' ), $one->title ) : '' );
	}

	/** Which step each song is at: step => songs, the released ones first, newest first. The registration step is one group for each society. */
	public static function groups( $songs, $ctx ) {
		$o = array();
		foreach ( $songs as $w ) {
			if ( ! $w->ready ) {
				continue;
			}
			$w->steps = self::steps( $w, $ctx );
			$k        = self::next( $w->steps );
			$w->soc   = 'pro' === $k ? self::target( $w, $ctx )[0] : '';
			$o[ 'pro' === $k ? 'pro_' . $w->soc : $k ][] = $w;
		}
		$rank = array( 'writers', 'shares', 'society', 'split', 'pro', 'release', 'isrc', 'mlc', 'soundex', 'license', 'wait', 'later', 'done' );
		uksort( $o, function ( $a, $b ) use ( $rank ) {
			$i = function ( $k ) use ( $rank ) {
				return array_search( strtok( $k, '_' ), $rank, true );
			};
			return $i( $a ) <=> $i( $b ) ? $i( $a ) <=> $i( $b ) : strcmp( $a, $b );
		} );
		foreach ( $o as $k => $list ) {
			usort( $list, function ( $a, $b ) {
				return $b->release <=> $a->release ? $b->release <=> $a->release : strnatcmp( $a->serial, $b->serial );
			} );
			$o[ $k ] = $list;
		}
		return $o;
	}

	private static function group_name( $k ) {
		if ( 0 === strpos( $k, 'pro_' ) ) {
			return 'yes' === self::answers()['collects'] ? __( 'Ask your publisher to register', 'songpress' ) : sprintf( /* translators: %s: a society */ __( 'Register with %s', 'songpress' ), 'pro_other' === $k ? __( 'the writer\'s society', 'songpress' ) : self::society_name( substr( $k, 4 ) ) );
		}
		return array(
			'writers' => __( 'Add the writers', 'songpress' ),
			'shares'  => __( 'Fix the shares', 'songpress' ),
			'society' => __( 'Choose a society', 'songpress' ),
			'split'   => __( 'Get the split sheet signed', 'songpress' ),
			'release' => __( 'Release it', 'songpress' ),
			'isrc'    => __( 'Add the ISRC', 'songpress' ),
			'mlc'     => __( 'Register with The MLC', 'songpress' ),
			'soundex' => __( 'Add at SoundExchange', 'songpress' ),
			'license' => __( 'Get a license', 'songpress' ),
			'wait'    => __( 'Waiting for an answer', 'songpress' ),
			'later'   => __( 'Nothing to do now', 'songpress' ),
			'done'    => __( 'Nothing left to do', 'songpress' ),
		)[ $k ];
	}

	private static function render_next() {
		$songs  = self::songs();
		$groups = self::groups( $songs, self::around() );
		$ready  = array_sum( array_map( 'count', $groups ) );
		$rest   = count( $songs ) - $ready;
		$o      = '<h3>' . esc_html__( 'What each song needs next', 'songpress' ) . '</h3>';
		$say    = $rest ? ' ' . sprintf( /* translators: %s: number of songs */ _n( '%s song isn\'t finished yet and is left out.', '%s songs aren\'t finished yet and are left out.', $rest, 'songpress' ), number_format_i18n( $rest ) ) : '';
		if ( ! $ready ) {
			return $o . '<p class="spe-help">' . esc_html( __( 'A song appears here once it is Finished or released.', 'songpress' ) . $say ) . '</p>';
		}
		$o   .= '<p class="spe-help">' . esc_html( __( 'Each song is listed once, under its first open step.', 'songpress' ) . $say ) . '</p><ul class="spg-steps">';
		$step = sanitize_key( self::get( 'step' ) );
		$step = isset( $groups[ $step ] ) ? $step : (string) array_key_first( $groups );
		foreach ( $groups as $k => $list ) {
			$o .= '<li><a href="' . esc_url( self::url( array( 'step' => $k ) ) ) . '"' . ( $k === $step ? ' class="on" aria-current="true"' : '' ) . '><b>' . esc_html( number_format_i18n( count( $list ) ) ) . '</b> ' . esc_html( self::group_name( $k ) ) . '</a></li>';
		}
		$list = $groups[ $step ];
		$pg   = self::page( count( $list ) );
		$o   .= '</ul><h4>' . esc_html( self::group_name( $step ) ) . '</h4>' . self::step_help( $step ) . '<ul class="spg-list">';
		$soc  = 'mlc' === $step ? 'mlc' : ( 0 === strpos( $step, 'pro_' ) ? substr( $step, 4 ) : '' );
		foreach ( array_slice( $list, ( $pg - 1 ) * self::PER, self::PER ) as $w ) {
			$then = array();
			foreach ( $w->steps as $k => $s ) {
				if ( 'todo' === $s[0] && self::next( $w->steps ) !== $k ) {
					$then[] = $s[1];
				}
			}
			$sub = 'wait' === $step ? implode( '. ', self::said( $w->steps, 'wait' ) ) : ( 'later' === $step ? self::until( $w->steps ) : ( $then ? sprintf( /* translators: %s: a step, such as "Register it with The MLC" */ __( 'After that: %s', 'songpress' ), $then[0] ) : '' ) );
			$o  .= '<li><a class="spg-go" href="' . esc_url( self::url( array( 'work' => (int) $w->id ) ) ) . '"><span class="spg-main"><b>' . esc_html( $w->serial . ' ' . $w->title ) . '</b>' . ( '' !== $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</span></a>' . ( '' !== $soc ? self::sent_button( $w, $soc, 'sent', array( 'step' => $step, 'pg' => $pg ) ) : '' ) . '</li>';
		}
		return $o . '</ul>' . self::pager( count( $list ), $pg, array( 'step' => $step ) );
	}

	/** One sentence over a group on how to do that step, with a link where it leads somewhere. */
	private static function step_help( $k ) {
		$soc  = 0 === strpos( $k, 'pro_' ) ? substr( $k, 4 ) : '';
		$soc  = '' === $soc || Songpress_GuideApply::get( $soc ) ? $soc : 'abroad';
		$t    = 'mlc' === $k || 'soundex' === $k ? Songpress_GuideApply::get( $k ) : ( '' !== $soc && 'yes' !== self::answers()['collects'] ? Songpress_GuideApply::get( $soc ) : null );
		$say  = $t ? $t['then'] : ( array(
			'writers' => __( 'Open the song and add everyone who wrote words or music.', 'songpress' ),
			'shares'  => __( 'Open the song and give each writer a share. Together they have to be 100%.', 'songpress' ),
			'society' => __( 'Nobody on these songs is with a society yet, so there is nowhere to register them.', 'songpress' ),
			'split'   => __( 'Every writer signs the shares before the song goes out, so nobody disagrees later.', 'songpress' ),
			'release' => __( 'Open a song for its release kit. It gathers the files and every answer DistroKid asks for.', 'songpress' ),
			'isrc'    => __( 'Your distributor gives each recording an ISRC. Copy it to the version.', 'songpress' ),
			'license' => __( 'Somebody else wrote these. Ask your distributor which license each one needs.', 'songpress' ),
			'wait'    => __( 'When the number comes, add it to the song under Publishing.', 'songpress' ),
			'later'   => __( 'What is left waits for the release, or for a writer to join a society.', 'songpress' ),
			'done'    => '',
		)[ $k ] ?? __( 'Send your publisher the song\'s details. Open a song to copy them.', 'songpress' ) );
		$o = '' !== $say ? '<p class="spe-help">' . esc_html( $say ) . '</p>' : '';
		if ( 'society' === $k ) {
			$o .= '<p><a class="spe-btn on" href="' . esc_url( self::url( array( 'g' => 'writers' ) ) ) . '">' . esc_html__( 'Choose societies', 'songpress' ) . '</a> <a class="spe-btn" href="' . esc_url( self::url( array( 'g' => 'join' ) ) ) . '">' . esc_html__( 'How to join one', 'songpress' ) . '</a></p>';
		} elseif ( $t ) {
			$a  = 'mlc' === $k || 'soundex' === $k ? $k : $soc;
			$o .= '<p>' . ( in_array( $a, array( 'mlc', 'soundex', 'ascap' ), true ) && Songpress_RegFiles::allowed() ? '<a class="spe-btn on" href="' . esc_url( Songpress_RegFiles::url( $a ) ) . '">' . esc_html( 'ascap' === $a ? __( 'Song sheets for ASCAP\'s form', 'songpress' ) : __( 'Make the file for all of them', 'songpress' ) ) . '</a> ' : '' ) . '<a class="spe-btn" href="' . esc_url( self::url( array( 'g' => 'join', 'a' => $a ) ) ) . '">' . esc_html( sprintf( /* translators: %s: a society */ __( 'About %s', 'songpress' ), $t['name'] ) ) . '</a></p>';
		}
		return $o;
	}

	private static function sent_button( $w, $soc, $do, $back ) {
		$say = array( 'sent' => __( 'I\'ve sent it', 'songpress' ), 'back' => __( 'Not sent after all', 'songpress' ), 'done' => __( 'It is registered', 'songpress' ), 'undo' => __( 'Not registered after all', 'songpress' ) )[ $do ];
		return self::form( 'sent', array( 'family_id' => (int) $w->family_id, 'soc' => $soc, 'do' => 'undo' === $do ? 'back' : $do ) + $back, 'spg-inline' ) . '<button type="submit" class="spe-btn">' . esc_html( $say ) . '</button></form>';
	}

	/** One song: every step with where it stands, the button for the next one, and its details to copy into a form. */
	private static function render_song( $id ) {
		$song = Songpress_Songs::get( $id );
		$w    = $song ? ( self::songs( array( (int) $song->family_id ) )[0] ?? null ) : null;
		if ( ! $w ) {
			return '<p class="spe-help">' . esc_html__( 'That song isn\'t here.', 'songpress' ) . '</p>';
		}
		$ctx   = self::around( $w );
		$steps = self::steps( $w, $ctx );
		$next  = self::next( $steps );
		$soc   = self::target( $w, $ctx )[0];
		$edit  = Songpress_Editor::edit_url( (int) $w->id );
		$o     = '<h3>' . esc_html( $w->serial . ' ' . $w->title ) . '</h3>';
		if ( ! $w->ready ) {
			$o .= '<p class="spe-help">' . esc_html__( 'This song isn\'t finished yet. These steps wait until it is.', 'songpress' ) . '</p>';
		}
		$first = null; // the version that still needs an ISRC, or the first one that is out
		foreach ( self::own( $w ) ? self::own( $w ) : $w->out as $v ) {
			$first = ! $first || ( $first->isrc && ! $v->isrc ) ? $v : $first;
		}
		$link = function ( $u, $l, $on = false ) {
			return '<a class="spe-btn' . ( $on ? ' on' : '' ) . '" href="' . esc_url( $u ) . '">' . esc_html( $l ) . '</a> ';
		};
		$o .= '<ol class="spg-list spg-do">';
		foreach ( $steps as $k => $s ) {
			$is  = $k === $next && $w->ready;
			$btn = '';
			if ( in_array( $s[0], array( 'todo', 'opt', 'wait' ), true ) && $w->ready ) {
				if ( 'writers' === $k || 'shares' === $k ) {
					$btn = $link( $edit, __( 'Open the song', 'songpress' ), $is );
				} elseif ( 'split' === $k ) {
					$btn = Songpress_Caps::can( 'agreements' ) ? $link( Songpress_Screens::url( 'agreements', array( 'song' => (int) $w->id ) ), __( 'Open Agreements', 'songpress' ), $is ) : '';
				} elseif ( 'society' === $k ) {
					$btn = $link( self::url( array( 'g' => 'writers' ) ), __( 'Choose', 'songpress' ), $is );
				} elseif ( 'release' === $k ) {
					$to  = self::release_url( $w );
					$btn = $link( $to, false !== strpos( $to, 'sp_page=release' ) ? __( 'Open the release kit', 'songpress' ) : __( 'Open the version', 'songpress' ), $is );
				} elseif ( 'isrc' === $k || 'license' === $k ) {
					$btn = $link( $first ? Songpress_Editor::edit_url( (int) $first->id ) : $edit, __( 'Open the version', 'songpress' ), $is );
				} elseif ( 'soundex' === $k ) {
					$code = '';
					foreach ( self::codes( array_filter( self::own( $w ), array( __CLASS__, 'is_released' ) ) ) as $c ) {
						$code = '' === $code && 'filed' !== ( $ctx['sx'][ $c ] ?? 'none' ) ? $c : $code;
					}
					$btn = $link( Songpress_SoundExchange::url( '' !== $code ? array( 'isrc' => $code ) : array() ), __( 'Open its line', 'songpress' ), $is );
				} else {
					$key  = 'mlc' === $k ? 'mlc' : $soc;
					$back = array( 'work' => (int) $w->id );
					if ( 'todo' === $s[0] ) {
						$how = Songpress_GuideApply::get( $key ) ? $key : 'abroad';
						$btn = ( 'pro' === $k && 'ascap' === $key && 'yes' !== $ctx['a']['collects'] && Songpress_RegFiles::allowed() ? $link( Songpress_RegFiles::url( 'ascap', array( 'song' => (int) $w->family_id ) ), __( 'Its sheet', 'songpress' ), $is ) : '' ) . ( ! ( 'pro' === $k && 'yes' === $ctx['a']['collects'] ) ? $link( self::url( array( 'g' => 'join', 'a' => $how ) ), __( 'How', 'songpress' ), $is ) : '' ) . self::sent_button( $w, $key, 'sent', $back );
					} else {
						$btn = ( isset( Songpress_Registrations::SOCIETIES[ $key ] ) ? $link( $edit, __( 'Add its number', 'songpress' ), 'wait' === $next ) : self::sent_button( $w, $key, 'done', $back ) ) . self::sent_button( $w, $key, 'back', $back );
					}
				}
			}
			if ( 'pro' === $k && 'done' === $s[0] && isset( $w->marks[ self::mark_key( $soc ) ] ) && ! isset( Songpress_Registrations::SOCIETIES[ $soc ] ) && ! isset( $w->codes['iswc'] ) ) {
				$btn = self::sent_button( $w, $soc, 'undo', array( 'work' => (int) $w->id ) ); // only the guide shows this mark, so it is taken back here
			}
			$o .= '<li class="spg-' . esc_attr( $is ? 'next' : $s[0] ) . '"><span class="spg-main"><b>' . esc_html( $s[1] ) . '</b></span>' . ( '' !== $btn ? '<span class="spg-btns">' . $btn . '</span>' : '' ) . self::chip( $is ? 'next' : $s[0] ) . '</li>';
		}
		$o .= '</ol>';
		$cr = trim( (string) ( $w->codes['copyright'] ?? '' ) );
		$o .= '<p class="spe-help">' . esc_html( '' !== $cr ? sprintf( /* translators: %s: a registration number */ __( 'Copyright: registered, number %s.', 'songpress' ), $cr ) : __( 'Copyright: this song is protected already, for free. Registering it is optional.', 'songpress' ) ) . ' <a href="' . esc_url( self::url( array( 'g' => 'copyright' ) ) ) . '">' . esc_html__( 'How that works', 'songpress' ) . '</a></p>';
		$o .= '<h4>' . esc_html__( 'Its details, to copy into a form', 'songpress' ) . '</h4><ul class="spg-list spg-copylist">' . self::song_details( $w ) . '</ul>';
		$on = in_array( (int) $w->family_id, array_map( 'intval', $ctx['a']['theirs'] ), true );
		$lic = array_filter( $w->vers, function ( $v ) {
			return '' !== trim( (string) $v->license_info );
		} );
		if ( $on || $lic || 'no' !== $ctx['a']['covers'] ) {
			$o .= self::form( 'theirs', array( 'family_id' => (int) $w->family_id, 'work' => (int) $w->id ) + ( $on ? array() : array( 'on' => 1 ) ), 'spg-inline' ) . '<button type="submit" class="spe-btn">' . esc_html( $on ? __( 'We wrote this song', 'songpress' ) : __( 'Somebody else wrote this song', 'songpress' ) ) . '</button></form>';
		}
		return $o;
	}

	private static function song_details( $w ) {
		$pct  = function ( $n ) {
			return null === $n || '' === (string) $n ? '' : rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' ) . '%';
		};
		$song = Songpress_Songs::get( (int) $w->id );
		$o    = self::copy_row( __( 'Title', 'songpress' ), $w->title ) . self::copy_row( __( 'Other titles', 'songpress' ), preg_replace( '/\s*\n\s*/', ', ', trim( (string) ( $song->alt_titles ?? '' ) ) ) );
		foreach ( $w->writers as $c ) {
			$p   = Songpress_Profiles::find( $c->name );
			$k   = self::society_of( $c->name );
			$ipi = '' !== trim( (string) $c->ipi ) ? trim( (string) $c->ipi ) : ( $p ? trim( (string) $p->ipi ) : '' );
			$o  .= self::copy_row( __( 'Writer', 'songpress' ), implode( ', ', array_filter( array( trim( $c->name ), $pct( $c->share ), '' === $k || '-' === $k[0] ? '' : self::society_name( $k, $c->name ), '' !== $ipi ? 'IPI ' . $ipi : '' ), 'strlen' ) ) );
		}
		foreach ( Songpress_Songs::credits( (int) $w->id ) as $c ) {
			if ( 'publisher' === $c->role && '' !== trim( (string) $c->name ) ) {
				$p   = Songpress_Profiles::find( $c->name, 'publisher' );
				$ipi = '' !== trim( (string) $c->ipi ) ? trim( (string) $c->ipi ) : ( $p ? trim( (string) $p->ipi ) : '' );
				$o  .= self::copy_row( __( 'Publisher', 'songpress' ), implode( ', ', array_filter( array( trim( $c->name ), $pct( $c->share ), '' !== $ipi ? 'IPI ' . $ipi : '' ), 'strlen' ) ) );
			}
		}
		foreach ( array( 'iswc' => 'ISWC', 'ascap' => 'ASCAP', 'bmi' => 'BMI', 'mlc' => 'MLC' ) as $k => $l ) {
			$o .= self::copy_row( $l, $w->codes[ $k ] ?? '' );
		}
		foreach ( $w->out as $v ) {
			$o .= self::copy_row( __( 'Recording', 'songpress' ), implode( ', ', array_filter( array( trim( '' !== trim( (string) $v->release_title ) ? $v->release_title : $v->title ), trim( (string) $v->artist ), $v->isrc ? 'ISRC ' . $v->isrc[0] : '', substr( trim( (string) $v->release_date ), 0, 10 ) ), 'strlen' ) ) );
		}
		return $o;
	}

	/** Copy buttons, and the box for a society that is not in the list. */
	public static function js() {
		return '<script>(function(){var R=document.querySelector(".sp-guide");if(!R)return;'
			. 'function other(s,go){var b=(s.closest(".spg-pick")||s.closest("form")).querySelector(".spg-other");if(!b)return;var on=s.value==="+",i=b.querySelector("input");b.hidden=!on;i.required=on;if(on&&go)i.focus()}'
			. 'R.addEventListener("change",function(e){if(e.target.matches("select[data-other]"))other(e.target,1)});'
			. 'addEventListener("pageshow",function(){R.querySelectorAll("select[data-other]").forEach(function(s){other(s)})});' // a choice the browser brings back after Back
			. 'R.addEventListener("click",function(e){var b=e.target.closest(".spg-copy");if(!b)return;var t=b.getAttribute("data-copy"),w=b.dataset.was||(b.dataset.was=b.textContent);function ok(){b.textContent=' . wp_json_encode( __( 'Copied', 'songpress' ) ) . ';setTimeout(function(){b.textContent=w},1500)}'
			. 'function old(){var x=document.createElement("textarea");x.value=t;document.body.appendChild(x);x.select();try{document.execCommand("copy");ok()}catch(_){}x.remove()}'
			. 'if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(ok,old)}else{old()}})})();</script>';
	}
}
