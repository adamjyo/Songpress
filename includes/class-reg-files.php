<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registration files: finished songs in the form each organization takes, for the person to upload themselves. A part of the Upload /
 * Download page; the Publishing guide links here. Nothing here signs in anywhere or sends anything.
 *
 * The MLC and SoundExchange each take only their own Excel form, and may change it. So SongPress keeps no copy: the person downloads the
 * blank form there and gives it to SongPress once, which finds the columns by their headings and fills in only the ones it knows (COLS). A
 * column that must be filled and that it doesn't know is shown by name, never guessed. ASCAP takes no such file from a writer, so its songs
 * get a sheet to copy from, in the order of its Register a Work form (its help pages, December 2026).
 *
 * One line per song (its original and all versions) for The MLC and ASCAP, one per ISRC for SoundExchange. Which songs are due comes from the
 * guide's steps, so the two can't disagree.
 */
class Songpress_RegFiles {
	const OPT  = 'songpress_regfiles';
	const FORM = 'songpress_regform_'; // the blank form itself, by organization
	const ROWS = 300;                  // lines The MLC takes in one file

	/** The headings SongPress knows: what it writes there => how the heading reads, once capitals, signs and brackets are gone. The first match wins, and each is used once. */
	const COLS = array(
		'mlc'     => array(
			'title'     => '/^primary title$/',
			'member'    => '/^members? song id$/',
			'iswc'      => '/^iswc$/',
			'aka'       => '/^aka title$/',
			'aka_type'  => '/^aka title type code$/',
			'last'      => '/^writer last name$/',
			'first'     => '/^writer first name$/',
			'ipi'       => '/^writer ipi( number)?$/',
			'role'      => '/^writer role code$/',
			'pub'       => '/^publisher name$/',
			'pub_ipi'   => '/^publisher ipi( number)?$/',
			'share'     => '/^collection share$/',
			'rec_title' => '/^recording title$/',
			'rec_by'    => '/^recording artist( name)?$/',
			'rec_isrc'  => '/^(recording )?isrc$/',
			'rec_label' => '/^(recording |record )?label( name)?$/',
		),
		'soundex' => array(
			'rel_by'  => '/^(release|album) artist( name)?$/',
			'by'      => '/^((main|featured|recording) )?artist( name)?$/',
			'title'   => '/^(recording|song|track) title$/',
			'isrc'    => '/^isrc( code)?$/',
			'basis'   => '/basis of your claim|^basis$/',
			'pct'     => '/^percent(age)? claimed$/',
			'begin'   => '/rights begin/',
			'end'     => '/rights end/',
			'album'   => '/^(album|release)( title| name)?$/',
			'upc'     => '/\bupc\b/',
			'label'   => '/^((release|record|album) )?label( name)?$/',
		),
	);
	const MUST = array( 'mlc' => array( 'title', 'last', 'role', 'pub_ipi', 'share' ), 'soundex' => array( 'by', 'title', 'isrc' ) ); // without these it is some other file

	public static function init() {
		foreach ( array( 'blank', 'setup', 'save', 'mark' ) as $a ) {
			add_action( 'admin_post_songpress_regfile_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function places() {
		return array( 'mlc' => 'The MLC', 'soundex' => 'SoundExchange', 'ascap' => 'ASCAP' );
	}

	public static function url( $org, $args = array() ) {
		return Songpress_Screens::url( 'uploads', array( 'reg' => $org ) + $args );
	}

	public static function allowed() {
		return Songpress_Caps::can( 'import' ) && Songpress_Caps::can( 'registrations' );
	}

	/** What the person has told it: pubs (their publishers, by key), solo, basis, pct, label, blank (each form's columns) and last (each last file's songs). */
	private static function kept() {
		return array_merge( array( 'pubs' => null, 'solo' => 0, 'basis' => '', 'pct' => '100', 'label' => '', 'blank' => array(), 'last' => array() ), (array) get_option( self::OPT, array() ) );
	}

	private static function keep( array $set ) {
		update_option( self::OPT, array_merge( self::kept(), $set ), false );
	}

	/* ---------- the blank form ---------- */

	/** Pure: "RECORDING TITLE †" is "recording title". */
	public static function plain( $heading ) {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( (string) preg_replace( '/\([^)]*\)/', ' ', (string) $heading ) ) ) );
	}

	/** Pure: which heading of a row is what. array( col => field ). */
	public static function match( $org, array $cells ) {
		$out  = array();
		$used = array();
		ksort( $cells );
		foreach ( $cells as $col => $text ) {
			$p = self::plain( $text );
			foreach ( self::COLS[ $org ] as $field => $like ) {
				if ( ! isset( $used[ $field ] ) && preg_match( $like, $p ) ) {
					$out[ $col ]    = $field;
					$used[ $field ] = true;
					break;
				}
				if ( 'by' === $field && ! isset( $used['rel_by'] ) && preg_match( $like, $p ) ) { // a second plain Artist is the album's
					$out[ $col ]    = 'rel_by';
					$used['rel_by'] = true;
					break;
				}
			}
		}
		return $out;
	}

	/** Reads a chosen file: what is where in it, or a sentence on why it is not the form. */
	public static function read( $org, $bytes ) {
		$name = self::places()[ $org ];
		$x    = Songpress_Xlsx::open( $bytes );
		if ( ! $x ) {
			return sprintf( /* translators: %s: an organization */ __( 'This isn\'t an Excel file (.xlsx) SongPress can read. Choose the form just as %s gave it to you.', 'songpress' ), $name );
		}
		$best = null;
		foreach ( $x->sheets() as $sheet => $path ) {
			$top = $x->top( $path );
			foreach ( $top as $no => $cells ) {
				$m = self::match( $org, $cells );
				if ( ! array_diff( self::MUST[ $org ], $m ) && ( ! $best || count( $m ) > count( $best['cols'] ) ) ) {
					$best = array( 'sheet' => $sheet, 'path' => $path, 'row' => $no, 'cols' => $m, 'heads' => $cells, 'top' => $top );
				}
			}
		}
		if ( ! $best ) {
			return sprintf( /* translators: %s: an organization */ __( 'SongPress can\'t find %s\'s headings in this file, so it isn\'t the form, or the form has changed. Nothing was kept.', 'songpress' ), $name );
		}
		$first = $best['row'] + 1;
		while ( array_intersect_key( $best['top'][ $first ] ?? array(), $best['cols'] ) ) { // an example line stays where it is
			++$first;
		}
		$need = array();
		$odd  = array();
		foreach ( $best['heads'] as $col => $h ) {
			if ( false !== strpos( $h, '*' ) ) {
				if ( isset( $best['cols'][ $col ] ) ) {
					$need[] = $best['cols'][ $col ];
				} else {
					$odd[ $col ] = trim( str_replace( '*', '', (string) preg_replace( '/\s+/', ' ', $h ) ) );
				}
			}
		}
		return array( 'path' => $best['path'], 'first' => $first, 'skipped' => $first - $best['row'] - 1, 'cols' => $best['cols'], 'need' => $need, 'odd' => $odd, 'same' => array() );
	}

	/* ---------- the songs ---------- */

	/** Letters and digits of an IPI, or '' when it can't be one. */
	private static function ipi( $v ) {
		$v = (string) preg_replace( '/\D/', '', (string) $v );
		return strlen( $v ) >= 9 && strlen( $v ) <= 11 ? $v : '';
	}

	private static function credit_ipi( $c, $kind ) {
		$own = self::ipi( $c->ipi ?? '' );
		$p   = '' === $own ? Songpress_Profiles::find( $c->name, $kind ) : null;
		return $p ? self::ipi( $p->ipi ) : $own;
	}

	/** Pure: first and last name as a form wants them. "Jr." goes with the last name, and a single name is a last name. */
	public static function name( $name ) {
		$end = '';
		if ( preg_match( '/^(.+?),?\s+((?:jr|sr)\.?|i{2,3}|iv)$/iu', trim( (string) $name ), $m ) ) {
			list( , $name, $end ) = $m;
		}
		$n = Songpress_Persons::split_name( $name );
		return '' === $n[1] ? array( '', trim( $n[0] . ' ' . $end ) ) : array( $n[0], trim( $n[1] . ' ' . $end ) );
	}

	private static function number( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	}

	/** One thing that is missing: a key it is grouped by, the words, and where to put it right ('' = the song itself). */
	private static function gap( &$out, $key, $words, $url = '' ) {
		$out[ $key ] = array( $words, $url );
	}

	/** The publishers on a song, tidied, each with ->ipi and ->mine. */
	private static function publishers( $w, $kept ) {
		$out = array();
		foreach ( Songpress_Songs::credits( (int) $w->id ) as $c ) {
			$n = 'publisher' === $c->role ? trim( Songpress_NotPeople::clean( $c->name ) ) : '';
			if ( '' !== $n ) {
				$c       = clone $c;
				$c->name = $n;
				$c->ipi  = self::credit_ipi( $c, 'publisher' );
				$c->mine = in_array( Songpress_Profiles::key( $n ), (array) $kept['pubs'], true );
				$out[]   = $c;
			}
		}
		if ( 1 === count( $out ) && '' === (string) $out[0]->share && $kept['solo'] ) {
			$out[0]->share = 100;
		}
		return $out;
	}

	private static function publisher_url( $name ) {
		$p = Songpress_Profiles::find( $name, 'publisher' );
		return Songpress_Persons::url( array( 'kind' => 'publisher' ) + ( $p ? array( 'profile' => (int) $p->id ) : array() ) );
	}

	/** The versions that are out, with an ISRC no other song has, oldest first. $all: also another artist's cover of the song. */
	private static function recordings( $w, $dup, $all ) {
		$out = array();
		foreach ( $w->out as $v ) {
			if ( Songpress_Guide::is_released( $v ) && ( $all || Songpress_Guide::is_own( $v ) ) ) {
				$v->good = '';
				foreach ( $v->isrc as $code ) {
					$v->good = '' === $v->good && self::isrc_ok( $code ) && ! isset( $dup[ $code ] ) ? $code : $v->good;
				}
				$v->by   = trim( Songpress_NotPeople::clean( (string) $v->artist ) );
				$v->name = trim( '' !== trim( (string) $v->release_title ) ? $v->release_title : $v->title );
				$out[]   = $v;
			}
		}
		usort( $out, function ( $a, $b ) {
			return array( '' === $a->good, (string) $a->release_date, (int) $a->version_no ) <=> array( '' === $b->good, (string) $b->release_date, (int) $b->version_no );
		} );
		return $out;
	}

	/** Pure. */
	public static function isrc_ok( $code ) {
		return (bool) preg_match( '/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/', (string) $code );
	}

	/** A song's lines for The MLC, and what keeps it out. Every writer has a line; your publisher, its share and one recording go beside them. */
	private static function mlc_song( $w, $x ) {
		$gaps = array();
		$note = array();
		$rows = array();
		if ( ! $w->writers ) {
			self::gap( $gaps, 'writers', __( 'No songwriter on it', 'songpress' ) );
		}
		foreach ( $w->writers as $c ) {
			list( $first, $last ) = self::name( $c->name );
			$ipi                  = self::credit_ipi( $c, 'person' );
			if ( '' === $ipi ) {
				$note[ $c->name ] = true;
			}
			$rows[] = array( 'last' => $last, 'first' => $first, 'ipi' => $ipi, 'role' => 'CA' );
		}
		$pubs = self::publishers( $w, $x['kept'] );
		$mine = array_values( array_filter( $pubs, function ( $p ) {
			return $p->mine;
		} ) );
		if ( ! $mine ) {
			self::gap( $gaps, 'pub', $pubs ? __( 'None of your publishers is on it', 'songpress' ) : __( 'No publisher on it', 'songpress' ) );
		} elseif ( count( $mine ) > count( $rows ) && $rows ) {
			self::gap( $gaps, 'many', __( 'More of your publishers than writers: register it by hand', 'songpress' ) );
		}
		if ( array_sum( array_map( function ( $p ) {
			return (float) $p->share;
		}, $pubs ) ) > 100.05 ) {
			self::gap( $gaps, 'over', __( 'Its publishers\' shares add up to more than 100%', 'songpress' ) );
		}
		$get = 0.0;
		foreach ( $mine as $i => $p ) {
			if ( '' === $p->ipi ) {
				/* translators: %s: a publisher */
				self::gap( $gaps, 'pipi ' . $p->name, sprintf( __( '%s has no IPI number', 'songpress' ), $p->name ), self::publisher_url( $p->name ) );
			}
			if ( (float) $p->share <= 0 ) {
				self::gap( $gaps, 'pshare', __( 'Your publisher has no share on it', 'songpress' ) );
			}
			$get += (float) $p->share;
			if ( isset( $rows[ $i ] ) ) {
				$rows[ $i ] += array( 'pub' => $p->name, 'pub_ipi' => $p->ipi, 'share' => array( 'pct' => (float) $p->share ) );
			}
		}
		$rec = null;
		foreach ( self::recordings( $w, $x['dup'], true ) as $v ) {
			$rec = ! $rec && '' !== $v->by && '' !== $v->name ? $v : $rec;
		}
		if ( $rows ) {
			$song    = Songpress_Songs::get( (int) $w->id );
			$aka     = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $song->alt_titles ?? '' ) ) ), function ( $t ) use ( $w ) {
				return '' !== $t && 0 !== strcasecmp( $t, trim( $w->title ) );
			} ) );
			$rows[0] += array( 'title' => trim( $w->title ), 'member' => $w->serial, 'iswc' => $w->codes['iswc'] ?? '' ) + ( $aka ? array( 'aka' => $aka[0], 'aka_type' => 'AT' ) : array() )
				+ ( $rec ? array( 'rec_title' => $rec->name, 'rec_by' => $rec->by, 'rec_isrc' => $rec->good, 'rec_label' => $x['label'][ (int) $rec->id ] ?? '' ) : array() );
		}
		/* translators: %s: a percentage */
		$sub = array_filter( array( implode( ', ', array_column( array_map( 'get_object_vars', $w->writers ), 'name' ) ), $get > 0 ? sprintf( __( 'you collect %s%%', 'songpress' ), self::number( $get ) ) : '', $rec ? $rec->by : '' ), 'strlen' );
		return array( 'id' => (int) $w->family_id, 'song' => (int) $w->id, 'serial' => $w->serial, 'title' => trim( $w->title ), 'sub' => implode( ' · ', $sub ), 'rows' => $rows, 'gaps' => $gaps, 'note' => array_keys( $note ) );
	}

	/** One recording's line for SoundExchange, and what keeps it out. */
	private static function soundex_one( $w, $v, $x ) {
		$gaps = array();
		$k    = $x['kept'];
		if ( ! $v->isrc ) {
			self::gap( $gaps, 'isrc', __( 'No ISRC', 'songpress' ) );
		} elseif ( '' === $v->good ) {
			self::gap( $gaps, 'bad', __( 'Its ISRC isn\'t written right, or is on another song too', 'songpress' ) );
		}
		if ( '' === $v->by ) {
			self::gap( $gaps, 'by', __( 'No artist', 'songpress' ) );
		}
		$day   = strtotime( substr( (string) $v->release_date, 0, 10 ) . ' 00:00:00 UTC' );
		$album = trim( (string) ( $x['album'][ (int) $v->id ] ?? '' ) );
		$label = $x['label'][ (int) $v->id ] ?? '';
		$row   = array(
			'by'     => $v->by,
			'title'  => $v->name,
			'isrc'   => $v->good,
			'basis'  => array( 'owner' => 'Copyright Owner', 'designee' => 'Collections Designee' )[ $k['basis'] ] ?? '',
			'pct'    => array( 'pct' => (float) $k['pct'] ),
			'begin'  => $day ? gmdate( 'm/d/Y', $day ) : '',
			'end'    => 'Perpetuity',
			'rel_by' => $v->by,
			'album'  => '' !== $album ? $album : $v->name,
			'upc'    => $x['upc'][ (int) $v->id ] ?? '',
			'label'  => '' !== $label ? $label : $k['label'],
		);
		return array( 'id' => '' !== $v->good ? $v->good : 'v' . (int) $v->id, 'song' => (int) $v->id, 'serial' => $v->serial, 'title' => $v->name, 'sub' => implode( ' · ', array_filter( array( $v->by, $v->good ), 'strlen' ) ), 'rows' => array( $row ), 'gaps' => $gaps, 'note' => array() );
	}

	/** Which lines of a song a heading belongs to. Pure. */
	private static function part( $heading ) {
		return preg_match( '/publisher|administrator|collection/', $heading ) ? 'pub' : ( preg_match( '/recording|isrc|artist|label|release/', $heading ) ? 'rec' : ( false !== strpos( $heading, 'writer' ) ? 'last' : 'title' ) );
	}

	/** Everything due at one organization: list of songs (recordings for SoundExchange), each with its lines and what is missing. */
	public static function due( $org ) {
		global $wpdb;
		$kept = self::kept();
		$ctx  = Songpress_Guide::around();
		$x    = array( 'kept' => $kept, 'dup' => array(), 'label' => array(), 'album' => array(), 'upc' => array() );
		$all  = Songpress_Guide::songs();
		$seen = array();
		$ids  = array();
		foreach ( $all as $w ) {
			foreach ( $w->vers as $id => $v ) {
				$ids[] = (int) $id;
				foreach ( $v->isrc as $code ) {
					$seen[ $code ][ (int) $w->family_id ] = true;
				}
			}
		}
		$x['dup'] = array_filter( $seen, function ( $f ) {
			return count( $f ) > 1;
		} );
		Songpress_Songs::prime_credits( $ids );
		foreach ( (array) $wpdb->get_results( 'SELECT id, album FROM ' . Songpress_Install::table( 'songs' ) . " WHERE album <> ''" ) as $r ) { // phpcs:ignore WordPress.DB
			$x['album'][ (int) $r->id ] = $r->album;
		}
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, value FROM ' . Songpress_Install::table( 'identifiers' ) . " WHERE kind = 'upc' ORDER BY id DESC" ) as $r ) { // phpcs:ignore WordPress.DB
			$x['upc'][ (int) $r->song_id ] = (string) preg_replace( '/\D/', '', $r->value );
		}
		foreach ( $ids as $id ) {
			foreach ( Songpress_Songs::credits( $id ) as $c ) {
				if ( 'label' === $c->role && ! isset( $x['label'][ $id ] ) && '' !== trim( Songpress_NotPeople::clean( $c->name ) ) ) {
					$x['label'][ $id ] = trim( Songpress_NotPeople::clean( $c->name ) );
				}
			}
		}
		$out = array();
		foreach ( $all as $w ) {
			if ( ! $w->ready ) {
				continue;
			}
			if ( 'soundex' === $org ) {
				foreach ( 'none' === $ctx['a']['recordings'] ? array() : self::recordings( $w, $x['dup'], false ) as $v ) {
					$at = array_map( function ( $c ) use ( $ctx ) {
						return $ctx['sx'][ $c ] ?? 'none';
					}, $v->isrc );
					if ( ! $at || in_array( 'none', $at, true ) ) {
						$out[] = self::soundex_one( $w, $v, $x );
					}
				}
				continue;
			}
			$steps = Songpress_Guide::steps( $w, $ctx );
			if ( 'mlc' === $org && 'todo' === ( $steps['mlc'][0] ?? '' ) ) {
				$out[] = self::mlc_song( $w, $x );
			} elseif ( 'ascap' === $org && 'yes' !== $ctx['a']['collects'] && 'todo' === ( $steps['pro'][0] ?? '' ) && 'ascap' === Songpress_Guide::target( $w, $ctx )[0] ) {
				$out[] = self::ascap_song( $w, $x );
			}
		}
		Songpress_Songs::forget_credits();
		$blank = $kept['blank'][ $org ] ?? null;
		foreach ( $blank ? $out : array() as $i => $s ) { // what this very form says can't stay empty
			foreach ( $blank['need'] as $f ) {
				$part = self::part( array( 'pub' => 'publisher', 'pub_ipi' => 'publisher', 'share' => 'publisher', 'last' => 'writer', 'first' => 'writer', 'ipi' => 'writer', 'role' => 'writer' )[ $f ] ?? ( 'mlc' === $org && 0 === strpos( $f, 'rec' ) ? 'recording' : '' ) );
				foreach ( $s['rows'] as $r ) {
					$on = 'soundex' === $org || isset( $r[ array( 'pub' => 'pub', 'rec' => 'rec_title', 'last' => 'last', 'title' => 'title' )[ $part ] ] );
					if ( $on && ! is_array( $r[ $f ] ?? '' ) && '' === (string) ( $r[ $f ] ?? '' ) && 'basis' !== $f && ! isset( $out[ $i ]['gaps'][ $f ] ) && ! isset( $out[ $i ]['gaps']['bad'] ) && ! array_filter( array_keys( $s['gaps'] ), function ( $g ) use ( $f ) {
						return 'pub_ipi' === $f && 0 === strpos( $g, 'pipi ' );
					} ) ) {
						$col = array_search( $f, $blank['cols'], true );
						/* translators: %s: a heading in the form, such as "UPC" */
						$out[ $i ]['gaps'][ $f ] = array( sprintf( __( 'No %s, and the form asks for it', 'songpress' ), self::words( $f, $col ) ), '' );
					}
				}
			}
		}
		return $out;
	}

	private static function words( $f, $col ) {
		return array(
			'ipi'       => __( 'writer\'s IPI number', 'songpress' ),
			'first'     => __( 'writer\'s first name', 'songpress' ),
			'by'        => __( 'artist', 'songpress' ),
			'rel_by'    => __( 'artist', 'songpress' ),
			'isrc'      => 'ISRC',
			'rec_isrc'  => 'ISRC',
			'iswc'      => 'ISWC',
			'upc'       => 'UPC',
			'label'     => __( 'label', 'songpress' ),
			'rec_label' => __( 'label', 'songpress' ),
			'begin'     => __( 'release date', 'songpress' ),
			'aka'       => __( 'other title', 'songpress' ),
			/* translators: %s: a spreadsheet column, such as "K" */
		)[ $f ] ?? sprintf( __( 'answer for column %s', 'songpress' ), Songpress_Xlsx::letters( (int) $col ) );
	}

	/** One song for ASCAP: its answers in the order of Register a Work. The form counts writers as one half and publishers as the other. */
	private static function ascap_song( $w, $x ) {
		$gaps = array();
		$sum  = 0.0;
		if ( ! $w->writers ) {
			self::gap( $gaps, 'writers', __( 'No songwriter on it', 'songpress' ) );
		}
		$who = array();
		foreach ( $w->writers as $c ) {
			$ipi  = self::credit_ipi( $c, 'person' );
			$sum += (float) $c->share;
			$soc  = Songpress_Guide::society_of( $c->name );
			if ( '' === $ipi ) {
				/* translators: %s: a writer */
				self::gap( $gaps, 'wipi ' . $c->name, sprintf( __( '%s has no IPI number', 'songpress' ), $c->name ), Songpress_Guide::url( array( 'g' => 'writers' ) ) );
			}
			$who[] = array( $c->name, $ipi, (float) $c->share, '' === $soc || '-' === $soc[0] ? '' : Songpress_Guide::society_name( $soc, $c->name ) );
		}
		if ( $w->writers && abs( $sum - 100 ) > Songpress_ReleaseCheck::SLACK + 0.00001 ) {
			self::gap( $gaps, 'shares', __( 'The writers\' shares don\'t add up to 100%', 'songpress' ) );
		}
		$pub = array();
		foreach ( self::publishers( $w, $x['kept'] ) as $p ) {
			if ( '' === $p->ipi ) {
				/* translators: %s: a publisher */
				self::gap( $gaps, 'pipi ' . $p->name, sprintf( __( '%s has no IPI number', 'songpress' ), $p->name ), self::publisher_url( $p->name ) );
			}
			$pub[] = array( $p->name, $p->ipi, '' === (string) $p->share ? null : (float) $p->share );
		}
		$rec = array();
		foreach ( self::recordings( $w, $x['dup'], true ) as $v ) {
			$rec[] = array( $v->by, $v->name, substr( (string) $v->release_date, 0, 10 ), $v->good );
		}
		$song = Songpress_Songs::get( (int) $w->id );
		$aka  = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $song->alt_titles ?? '' ) ) ), 'strlen' ) );
		return array( 'id' => (int) $w->family_id, 'song' => (int) $w->id, 'serial' => $w->serial, 'title' => trim( $w->title ), 'sub' => implode( ', ', array_column( $who, 0 ) ), 'aka' => $aka, 'genre' => trim( (string) ( $song->genre ?? '' ) ), 'who' => $who, 'pub' => $pub, 'rec' => $rec, 'rows' => array(), 'gaps' => $gaps, 'note' => array() );
	}

	/** Pure: songs into as many files as it takes: at most $max lines in each, a song never split, and a title once in each. */
	public static function split( array $songs, $max ) {
		$files = array();
		foreach ( $songs as $s ) {
			$n   = count( $s['rows'] );
			$key = mb_strtolower( trim( $s['title'] ) );
			for ( $i = 0; ; $i++ ) {
				$f = $files[ $i ] ?? array( 'n' => 0, 'titles' => array(), 'songs' => array() );
				if ( ! isset( $files[ $i ] ) || ( ! $max || ( $f['n'] + $n <= $max && ! isset( $f['titles'][ $key ] ) ) ) ) {
					$f['n']             += $n;
					$f['titles'][ $key ] = true;
					$f['songs'][]        = $s;
					$files[ $i ]         = $f;
					break;
				}
			}
		}
		return array_column( $files, 'songs' );
	}

	/** One filled form, as bytes, or ''. */
	public static function make( $org, array $songs, $blank, $bytes ) {
		$x    = Songpress_Xlsx::open( $bytes );
		$rows = array();
		foreach ( $songs as $s ) {
			foreach ( $s['rows'] as $r ) {
				$line = array();
				foreach ( $blank['cols'] as $col => $f ) {
					if ( isset( $r[ $f ] ) ) {
						$line[ $col ] = $r[ $f ];
					}
				}
				foreach ( $blank['odd'] as $col => $h ) { // what the person said goes in every line
					$on = 'soundex' === $org || isset( $r[ array( 'pub' => 'pub', 'rec' => 'rec_title', 'last' => 'last', 'title' => 'title' )[ self::part( self::plain( $h ) ) ] ] );
					if ( $on && '' !== (string) ( $blank['same'][ $col ] ?? '' ) ) {
						$line[ $col ] = $blank['same'][ $col ];
					}
				}
				$rows[] = $line;
			}
		}
		return $x && $rows ? $x->fill( $blank['path'], $blank['first'], $rows ) : '';
	}

	/* ---------- handlers ---------- */

	private static function posted( $what ) {
		check_admin_referer( 'songpress_regfile_' . $what );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$in  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- cleaned where it is used.
		$org = self::word( $in, 'org' );
		if ( ! isset( self::places()[ $org ] ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 400 );
		}
		return array( $in, $org );
	}

	private static function word( $in, $k ) {
		return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? trim( sanitize_text_field( (string) $in[ $k ] ) ) : '';
	}

	private static function go( $in, $org, $msg, $ok = true, $more = array() ) {
		$ret = wp_validate_redirect( esc_url_raw( self::word( $in, 'sp_return' ) ), Songpress_Editor::list_url() );
		$ret = remove_query_arg( array( 'reg', 'song', 'r_ok', 'r_bad' ), $ret );
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'uploads', 'reg' => $org, $ok ? 'r_ok' : 'r_bad' => rawurlencode( $msg ) ) + $more, $ret ) );
		exit;
	}

	/** The blank form, chosen by the person. */
	public static function handle_blank() {
		list( $in, $org ) = self::posted( 'blank' );
		$tmp = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
		if ( ! isset( self::COLS[ $org ] ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			self::go( $in, $org, __( 'No file was received.', 'songpress' ), false );
		}
		$say = self::take( $org, filesize( $tmp ) > Songpress_Xlsx::MAX ? '' : (string) file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::go( $in, $org, '' === $say ? __( 'SongPress has the form now, and uses it from here on.', 'songpress' ) : $say, '' === $say );
	}

	/** Keeps a blank form. '' when it is one, otherwise why not. */
	public static function take( $org, $bytes ) {
		$got = self::read( $org, $bytes );
		if ( is_string( $got ) ) {
			return $got;
		}
		$got['day'] = substr( (string) current_time( 'Y-m-d' ), 0, 10 );
		update_option( self::FORM . $org, base64_encode( $bytes ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- a binary file in a text column
		self::keep( array( 'blank' => array( $org => $got ) + self::kept()['blank'] ) );
		return '';
	}

	public static function handle_setup() {
		list( $in, $org ) = self::posted( 'setup' );
		$set = array();
		if ( 'mlc' === $org ) {
			$set['pubs'] = array_values( array_filter( array_map( array( 'Songpress_Profiles', 'key' ), array_filter( (array) ( $in['pubs'] ?? array() ), 'is_string' ) ), 'strlen' ) );
			$set['solo'] = empty( $in['solo'] ) ? 0 : 1;
		} elseif ( 'soundex' === $org ) {
			$b            = self::word( $in, 'basis' );
			$n            = str_replace( array( '%', ',' ), array( '', '.' ), self::word( $in, 'pct' ) );
			$set['basis'] = in_array( $b, array( 'owner', 'designee' ), true ) ? $b : '';
			$set['pct']   = is_numeric( $n ) && $n > 0 && $n <= 100 ? self::number( $n ) : '100';
			$set['label'] = self::word( $in, 'label' );
		}
		$kept = self::kept();
		if ( isset( $kept['blank'][ $org ] ) && isset( $in['same'] ) && is_array( $in['same'] ) ) {
			foreach ( $kept['blank'][ $org ]['odd'] as $col => $h ) {
				$kept['blank'][ $org ]['same'][ $col ] = self::word( $in['same'], $col );
			}
			$set['blank'] = $kept['blank'];
		}
		self::keep( $set );
		self::go( $in, $org, __( 'Saved.', 'songpress' ) );
	}

	/** Why no file can be made yet, or ''. */
	private static function not_yet( $org, $kept ) {
		if ( empty( $kept['blank'][ $org ] ) ) {
			return __( 'Add the blank form first.', 'songpress' );
		}
		return 'mlc' === $org && ! $kept['pubs'] ? __( 'Tick your publishers first.', 'songpress' ) : ( 'soundex' === $org && '' === $kept['basis'] ? __( 'Say how you claim the recordings first.', 'songpress' ) : '' );
	}

	/** The file itself, or several in a zip. Which songs went in is kept, so they can be marked once they are uploaded. */
	public static function handle_save() {
		list( $in, $org ) = self::posted( 'save' );
		$out  = array_flip( explode( ',', self::word( $in, 'out' ) ) );
		$list = array_values( array_filter( self::due( $org ), function ( $s ) use ( $out, $org ) {
			return ( 'ascap' === $org || ! $s['gaps'] ) && ! isset( $out[ (string) $s['id'] ] );
		} ) );
		$day  = substr( (string) current_time( 'Y-m-d' ), 0, 10 );
		if ( 'ascap' === $org ) {
			self::send( 'SongPress ASCAP ' . $day . '.csv', 'text/csv; charset=utf-8', self::csv( $list ) );
		}
		$kept = self::kept();
		$no   = self::not_yet( $org, $kept );
		if ( '' !== $no || ! $list ) {
			self::go( $in, $org, '' !== $no ? $no : __( 'No song is ticked, so there is no file to make.', 'songpress' ), false );
		}
		$bytes = (string) base64_decode( (string) get_option( self::FORM . $org, '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$files = array();
		foreach ( self::split( $list, 'mlc' === $org ? self::ROWS : 0 ) as $songs ) {
			$files[] = self::make( $org, $songs, $kept['blank'][ $org ], $bytes );
		}
		if ( in_array( '', $files, true ) ) {
			self::go( $in, $org, __( 'The form couldn\'t be filled in. Add the blank form again, then try once more.', 'songpress' ), false );
		}
		self::keep( array( 'last' => array( $org => array( 'day' => $day, 'ids' => array_column( $list, 'id' ) ) ) + $kept['last'] ) );
		$name = 'SongPress ' . array( 'mlc' => 'MLC', 'soundex' => 'SoundExchange' )[ $org ] . ' ' . $day;
		if ( 1 === count( $files ) ) {
			self::send( $name . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $files[0] );
		}
		$tmp = tempnam( sys_get_temp_dir(), 'spx' );
		$z   = new ZipArchive();
		$z->open( $tmp, ZipArchive::OVERWRITE );
		foreach ( $files as $i => $f ) {
			$z->addFromString( $name . ', ' . ( $i + 1 ) . ' of ' . count( $files ) . '.xlsx', $f );
		}
		$z->close();
		$all = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::send( $name . '.zip', 'application/zip', $all );
	}

	private static function send( $name, $type, $bytes ) {
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput -- a file, not a page
		exit;
	}

	/** The ASCAP songs as a table, to work from or to send to whoever registers them. */
	private static function csv( array $list ) {
		$f = fopen( 'php://temp', 'w+' );
		fwrite( $f, "\xEF\xBB\xBF" );
		$put = function ( $row ) use ( $f ) {
			fputcsv( $f, array_map( function ( $v ) { // a cell that starts like a formula is kept a text
				return preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v;
			}, $row ), ',', '"', '' );
		};
		$put( array( 'Serial', 'Work title', 'Alternate titles', 'Writers (IPI, society, share of the writers\' half)', 'Publishers (IPI, share of the publishers\' half)', 'Recordings (artist, title, date, ISRC)', 'Missing' ) );
		$j = function ( $rows ) {
			return implode( '; ', array_map( function ( $r ) {
				return implode( ', ', array_filter( $r, 'strlen' ) );
			}, $rows ) );
		};
		foreach ( $list as $s ) {
			$put( array( $s['serial'], $s['title'], implode( '; ', $s['aka'] ), $j( array_map( function ( $r ) {
				return array( $r[0], '' !== $r[1] ? 'IPI ' . $r[1] : '', $r[3], self::number( $r[2] ) . '%' );
			}, $s['who'] ) ), $j( array_map( function ( $r ) {
				return array( $r[0], '' !== $r[1] ? 'IPI ' . $r[1] : '', null === $r[2] ? '' : self::number( $r[2] ) . '%' );
			}, $s['pub'] ) ), $j( $s['rec'] ), implode( '; ', array_column( $s['gaps'], 0 ) ) ) );
		}
		rewind( $f );
		$o = (string) stream_get_contents( $f );
		fclose( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $o;
	}

	/** "I've uploaded it": the songs of the last file (or one ASCAP song) become In progress, the same mark Registrations has. Registered waits for their number. */
	public static function handle_mark() {
		list( $in, $org ) = self::posted( 'mark' );
		if ( 'ascap' === $org ) {
			$fam  = absint( $in['fam'] ?? 0 );
			$list = array_column( self::due( 'ascap' ), 'id' );
			$at   = array_search( $fam, $list, true );
			if ( false === $at ) {
				self::go( $in, $org, __( 'Nothing was changed.', 'songpress' ), false );
			}
			Songpress_Registrations::set_progress( $fam, 'ascap', true );
			$next = $list[ $at + 1 ] ?? ( $at ? $list[0] : 0 );
			self::go( $in, $org, __( 'Marked In progress.', 'songpress' ) . ( $next ? ' ' . __( 'Here is the next song.', 'songpress' ) : '' ), true, $next ? array( 'song' => $next ) : array() );
		}
		$kept = self::kept();
		$ids  = $kept['last'][ $org ]['ids'] ?? array();
		unset( $kept['last'][ $org ] );
		self::keep( array( 'last' => $kept['last'] ) );
		if ( 'drop' === self::word( $in, 'do' ) || ! $ids ) {
			self::go( $in, $org, __( 'Nothing was marked.', 'songpress' ) );
		}
		if ( 'soundex' === $org ) {
			Songpress_SoundExchange::set_many( $ids, 'progress', substr( (string) current_time( 'Y-m-d' ), 0, 10 ) );
		} else {
			foreach ( $ids as $fam ) {
				Songpress_Registrations::set_progress( (int) $fam, 'mlc', true );
			}
		}
		/* translators: %s: how many */
		self::go( $in, $org, sprintf( _n( '%s marked In progress.', '%s marked In progress.', count( $ids ), 'songpress' ), number_format_i18n( count( $ids ) ) ) );
	}

	/* ---------- the page ---------- */

	/** The part on the Upload / Download page that leads here. */
	public static function box() {
		if ( ! self::allowed() ) {
			return '';
		}
		$o = '<h3>' . esc_html__( 'Registration files', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Your finished songs, ready to register so they get paid. SongPress fills in the forms. You upload them on each site yourself.', 'songpress' ) . '</p><p>';
		foreach ( self::places() as $k => $l ) {
			$o .= '<a class="spe-btn" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $l ) . '</a> ';
		}
		return $o . '</p>';
	}

	private static function form( $what, $org, $class = '', $more = '' ) {
		return '<form method="post"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . $more . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_regfile_' . $what, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_regfile_' . esc_attr( $what ) . '"><input type="hidden" name="org" value="' . esc_attr( $org ) . '"><input type="hidden" name="sp_return" value="' . esc_attr( self::url( $org ) ) . '">';
	}

	private static function get( $k ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show
	}

	public static function render( $org ) {
		$org  = isset( self::places()[ $org ] ) ? $org : 'mlc';
		$song = 'ascap' === $org ? absint( self::get( 'song' ) ) : 0;
		$o    = '<div class="songpress sp-app sp-editor sp-guide spf"><div class="spe-top">' . ( $song ? Songpress_Screens::back( self::url( 'ascap' ), __( 'Songs for ASCAP', 'songpress' ) ) : Songpress_Screens::back( Songpress_Screens::url( 'uploads' ), __( 'Upload / Download', 'songpress' ) ) ) . '<h2>' . esc_html__( 'Registration files', 'songpress' ) . '</h2></div>';
		foreach ( array( 'r_ok' => 'ok', 'r_bad' => 'bad' ) as $k => $c ) {
			$o .= '' !== self::get( $k ) ? '<p class="spe-note ' . $c . '"' . ( 'bad' === $c ? ' role="alert"' : '' ) . '>' . esc_html( self::get( $k ) ) . '</p>' : '';
		}
		$o .= '<p class="spr-tabs">';
		foreach ( self::places() as $k => $l ) {
			$o .= '<a class="spe-btn' . ( $k === $org ? ' on' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $l ) . '</a> ';
		}
		$o   .= '</p>';
		$list = self::due( $org );
		$o   .= $song ? self::sheet( $song, $list ) : ( 'ascap' === $org ? self::ascap( $list ) : self::file_page( $org, $list ) );
		return $o . '</div>' . Songpress_Guide::js();
	}

	private static function head( $no, $words ) {
		return '<h3><span class="spf-no">' . (int) $no . '</span> ' . esc_html( $words ) . '</h3>';
	}

	/** The MLC and SoundExchange: the blank form, a few details, the songs, and where it goes. */
	private static function file_page( $org, array $list ) {
		$kept  = self::kept();
		$blank = $kept['blank'][ $org ] ?? null;
		$mlc   = 'mlc' === $org;
		$o     = '<p class="spg-lead spf-lead">' . esc_html( $mlc ? __( 'The MLC pays for US streams of the song. One file registers many songs at once.', 'songpress' ) : __( 'SoundExchange pays for the recording when internet and satellite radio play it. One file adds many recordings at once.', 'songpress' ) ) . '</p>';
		if ( $mlc ) {
			$o .= '<p class="spg-yours">' . esc_html__( 'The MLC takes a file only from a publisher with an IPI number, and your own publishing name counts. Without one, register each song in its Individual Registration Tool.', 'songpress' ) . ' <a href="' . esc_url( Songpress_Guide::url( array( 'step' => 'mlc' ) ) ) . '">' . esc_html__( 'Songs with their details to copy', 'songpress' ) . '</a></p>';
		}
		// 1. the blank form
		$pick = self::form( 'blank', $org, 'spf-pick', ' enctype="multipart/form-data"' ) . '<input type="file" name="file" accept=".xlsx" aria-label="' . esc_attr__( 'The blank form', 'songpress' ) . '" required> <button type="submit" class="' . ( $blank ? 'spe-btn' : 'spe-save' ) . '">' . esc_html__( 'Use this form', 'songpress' ) . '</button></form>';
		$how  = $mlc ? __( 'Sign in at The MLC, open Works Registration, then Bulk Registration Tool, and press Download Template. Then choose that file here.', 'songpress' ) : __( 'Sign in at SoundExchange Direct, open My Catalog, then Submit Recordings, and download the ISRC Ingest Form at the top. Then choose that file here.', 'songpress' );
		$o   .= self::head( 1, __( 'The blank form', 'songpress' ) );
		if ( $blank ) {
			/* translators: %s: a date */
			$o .= '<p>&#10003; ' . esc_html( sprintf( __( 'Added %s. SongPress knows its columns.', 'songpress' ), $blank['day'] ) ) . '</p>';
			if ( $blank['skipped'] ) {
				$o .= '<p class="spe-help">' . esc_html__( 'The form came with a filled line under its headings. It stays there, so check it before you upload.', 'songpress' ) . '</p>';
			}
			$o .= '<details class="spe-moneyd"><summary>' . esc_html__( 'Use a newer one', 'songpress' ) . '</summary><p class="spe-help">' . esc_html( $how ) . '</p>' . $pick . '</details>';
		} else {
			$o .= '<p>' . esc_html( $how ) . ' ' . esc_html__( 'You do this once.', 'songpress' ) . '</p>' . $pick;
		}
		// 2. what only the person can say
		$o .= self::head( 2, $mlc ? __( 'Your publishers', 'songpress' ) : __( 'Your claim', 'songpress' ) ) . self::form( 'setup', $org, 'spf-setup' );
		$o .= $mlc ? self::ask_publishers( $kept ) : self::ask_claim( $kept );
		foreach ( $blank ? $blank['odd'] : array() as $col => $h ) {
			/* translators: 1: a heading in the form, 2: its column letter */
			$o .= '<label class="spe-field"><span>' . esc_html( sprintf( __( '%1$s (column %2$s)', 'songpress' ), $h, Songpress_Xlsx::letters( $col ) ) ) . '</span><input type="text" name="same[' . (int) $col . ']" value="' . esc_attr( $blank['same'][ $col ] ?? '' ) . '"></label>';
		}
		if ( $blank && $blank['odd'] ) {
			$o .= '<p class="spe-help">' . esc_html__( 'The form wants these filled in and SongPress doesn\'t know them. What you write goes on every song. Leave a box empty to fill it in yourself in the saved file.', 'songpress' ) . '</p>';
		}
		$o .= '<button type="submit" class="' . ( '' === self::not_yet( $org, $kept ) ? 'spe-btn' : 'spe-save' ) . '">' . esc_html__( 'Save', 'songpress' ) . '</button></form>';
		// 3. the songs
		$ready = array_values( array_filter( $list, function ( $s ) {
			return ! $s['gaps'];
		} ) );
		$no    = self::not_yet( $org, $kept );
		$wait  = $mlc && ! $kept['pubs']; // until the publishers are ticked, every song would only say that
		$o    .= self::head( 3, $mlc ? __( 'Songs', 'songpress' ) : __( 'Recordings', 'songpress' ) );
		if ( ! $list ) {
			$o .= '<p>' . esc_html( $mlc ? __( 'No released song is waiting for The MLC.', 'songpress' ) : ( 'none' === Songpress_Guide::answers()['recordings'] ? __( 'You said the recordings aren\'t yours, so there is nothing to add here.', 'songpress' ) : __( 'No recording is waiting for SoundExchange.', 'songpress' ) ) ) . '</p>';
		} elseif ( $wait ) {
			$o .= '<p>' . esc_html( $no ) . '</p>';
		} else {
			/* translators: %s: how many */
			$o .= '<p><b>' . esc_html( sprintf( _n( '%s is ready.', '%s are ready.', count( $ready ), 'songpress' ), number_format_i18n( count( $ready ) ) ) ) . '</b> ' . esc_html( count( $list ) > count( $ready ) ? sprintf( /* translators: %s: how many */ _n( '%s is missing something and stays out until it is added.', '%s are missing something and stay out until it is added.', count( $list ) - count( $ready ), 'songpress' ), number_format_i18n( count( $list ) - count( $ready ) ) ) : '' ) . '</p>';
			$o .= self::gaps_html( $list ) . ( $ready ? self::ready_html( $org, $ready, $no ) : '' );
		}
		// 4. where it goes
		$last = $kept['last'][ $org ] ?? null;
		$o   .= self::head( 4, $mlc ? __( 'Upload it at The MLC', 'songpress' ) : __( 'Upload it at SoundExchange', 'songpress' ) ) . '<p>' . esc_html( $mlc ? __( 'In the Bulk Registration Tool, upload the file and look through its File Review. It points out anything to correct before you submit.', 'songpress' ) : __( 'In My Catalog, Submit Recordings, upload the file. Read each line before you submit, because it is your claim.', 'songpress' ) ) . '</p>';
		$o   .= '<div class="spg-links spf-last" id="spf-last"' . ( $last ? '' : ' hidden' ) . '><span>' . esc_html( $last ? sprintf( /* translators: 1: a date, 2: how many */ __( 'Your last file is from %1$s, with %2$s in it.', 'songpress' ), $last['day'], number_format_i18n( count( $last['ids'] ) ) ) : __( 'Once the file is uploaded:', 'songpress' ) ) . '</span>';
		foreach ( array( 'sent' => __( 'I\'ve uploaded it', 'songpress' ), 'drop' => __( 'I didn\'t use it', 'songpress' ) ) as $do => $l ) {
			$o .= self::form( 'mark', $org, 'spg-inline' ) . '<input type="hidden" name="do" value="' . $do . '"><button type="submit" class="' . ( 'sent' === $do ? 'spe-save' : 'spe-btn' ) . '">' . esc_html( $l ) . '</button></form>';
		}
		return $o . '</div><p class="spe-help">' . esc_html( $mlc ? __( 'Once you have saved a file, you can mark its songs as uploaded here. They become In progress in Registrations, and Registered when you add the number you get back.', 'songpress' ) : __( 'Once you have saved a file, you can mark its recordings as uploaded here. They become In progress, and Registered when you load your catalog file from SoundExchange in the SoundExchange list in Registrations.', 'songpress' ) ) . '</p>';
	}

	/** Every publisher on a song, to tick the person's own. */
	private static function ask_publishers( $kept ) {
		global $wpdb;
		$all = array();
		foreach ( (array) $wpdb->get_results( 'SELECT c.name, MAX(c.ipi) AS ipi, COUNT(DISTINCT s.family_id) AS n FROM ' . Songpress_Install::table( 'credits' ) . ' c JOIN ' . Songpress_Install::table( 'songs' ) . " s ON s.id = c.song_id WHERE c.role = 'publisher' AND s.archived_at IS NULL AND s.version_no = 0 AND c.name <> '' GROUP BY c.name ORDER BY n DESC, c.name" ) as $r ) { // phpcs:ignore WordPress.DB
			$r->name = trim( Songpress_NotPeople::clean( $r->name ) );
			if ( '' !== $r->name ) {
				$all[ Songpress_Profiles::key( $r->name ) ] = $all[ Songpress_Profiles::key( $r->name ) ] ?? $r;
			}
		}
		if ( ! $all ) {
			return '<p>' . esc_html__( 'No song has a publisher yet. Add yours to your songs first.', 'songpress' ) . ' <a href="' . esc_url( Songpress_Guide::url( array( 'g' => 'join', 'a' => 'publisher' ) ) ) . '">' . esc_html__( 'About your own publishing name', 'songpress' ) . '</a></p>';
		}
		$on = null === $kept['pubs'] && 1 === count( $all ) ? array_map( 'strval', array_keys( $all ) ) : (array) $kept['pubs'];
		$o  = '<p>' . esc_html__( 'Tick the ones you collect for. The MLC wants only your own shares, so the others stay out of the file.', 'songpress' ) . '</p><ul class="spg-list">';
		foreach ( $all as $k => $r ) {
			$ipi = self::credit_ipi( $r, 'publisher' );
			$o  .= '<li><label class="spg-main spf-tick"><input type="checkbox" name="pubs[]" value="' . esc_attr( $r->name ) . '"' . ( in_array( (string) $k, $on, true ) ? ' checked' : '' ) . '><span><b>' . esc_html( $r->name ) . '</b><small>' . esc_html( sprintf( /* translators: %s: number of songs */ _n( '%s song', '%s songs', (int) $r->n, 'songpress' ), number_format_i18n( (int) $r->n ) ) . ( '' !== $ipi ? ' · IPI ' . $ipi : '' ) ) . '</small></span></label>' . ( '' === $ipi ? '<a class="spe-btn" href="' . esc_url( self::publisher_url( $r->name ) ) . '">' . esc_html__( 'Add its IPI', 'songpress' ) . '</a>' : '' ) . '</li>';
		}
		return $o . '</ul><p><label class="spf-tick"><input type="checkbox" name="solo" value="1"' . ( $kept['solo'] ? ' checked' : '' ) . '><span>' . esc_html__( 'When a song has one publisher and no share written down, count it as 100%', 'songpress' ) . '</span></label></p>';
	}

	private static function ask_claim( $kept ) {
		$o = '<p>' . esc_html__( 'This is what you state to SoundExchange, so SongPress never fills it in for you.', 'songpress' ) . '</p>';
		foreach ( array( 'owner' => __( 'I own these recordings', 'songpress' ), 'designee' => __( 'I collect for the owner, who asked me to', 'songpress' ) ) as $k => $l ) {
			$o .= '<p><label class="spf-tick"><input type="radio" name="basis" value="' . $k . '"' . ( $k === $kept['basis'] ? ' checked' : '' ) . '><span>' . esc_html( $l ) . '</span></label></p>';
		}
		return $o . '<div class="spf-two"><label class="spe-field"><span>' . esc_html__( 'Your part of each recording, %', 'songpress' ) . '</span><input type="text" name="pct" inputmode="decimal" size="6" value="' . esc_attr( $kept['pct'] ) . '"></label><label class="spe-field"><span>' . esc_html__( 'Label, when a song has none', 'songpress' ) . '</span><input type="text" name="label" value="' . esc_attr( $kept['label'] ) . '"></label></div>';
	}

	/** What is missing, the most common first: one line each, with where to put it right and the songs behind it. */
	private static function gaps_html( array $list ) {
		$by = array();
		foreach ( $list as $s ) {
			foreach ( $s['gaps'] as $k => $g ) {
				$by[ $k ]          = $by[ $k ] ?? array( $g[0], $g[1], array() );
				$by[ $k ][2][]     = $s;
			}
		}
		if ( ! $by ) {
			return '';
		}
		uasort( $by, function ( $a, $b ) {
			return count( $b[2] ) <=> count( $a[2] );
		} );
		$o = '<h4>' . esc_html__( 'What is missing', 'songpress' ) . '</h4><ul class="spg-list spf-gaps">';
		foreach ( $by as $g ) {
			$o .= '<li><details class="spg-main"><summary><b>' . esc_html( $g[0] ) . '</b> <small>' . esc_html( sprintf( /* translators: %s: number of songs */ _n( '%s song', '%s songs', count( $g[2] ), 'songpress' ), number_format_i18n( count( $g[2] ) ) ) ) . '</small></summary><p>';
			foreach ( array_slice( $g[2], 0, 200 ) as $s ) {
				$o .= '<a href="' . esc_url( Songpress_Editor::edit_url( $s['song'] ) ) . '">' . esc_html( $s['serial'] . ' ' . $s['title'] ) . '</a> ';
			}
			$o .= '</p></details>' . ( '' !== $g[1] ? '<a class="spe-btn" href="' . esc_url( $g[1] ) . '">' . esc_html__( 'Add it', 'songpress' ) . '</a>' : ( 1 === count( $g[2] ) ? '<a class="spe-btn" href="' . esc_url( Songpress_Editor::edit_url( $g[2][0]['song'] ) ) . '">' . esc_html__( 'Open the song', 'songpress' ) . '</a>' : '' ) ) . '</li>';
		}
		return $o . '</ul>';
	}

	private static function ready_html( $org, array $ready, $no ) {
		$n    = count( $ready );
		$many = 'mlc' === $org ? count( self::split( $ready, self::ROWS ) ) : 1;
		$bare = array();
		foreach ( $ready as $s ) {
			foreach ( $s['note'] as $w ) {
				$bare[ $w ] = true;
			}
		}
		$o = '';
		if ( $bare ) {
			/* translators: %s: names */
			$o .= '<p class="spe-help">' . esc_html( sprintf( __( 'No IPI number yet for %s. The MLC takes the songs without it, though it helps to match them.', 'songpress' ), implode( ', ', array_slice( array_keys( $bare ), 0, 8 ) ) . ( count( $bare ) > 8 ? '…' : '' ) ) ) . ' <a href="' . esc_url( Songpress_Guide::url( array( 'g' => 'writers' ) ) ) . '">' . esc_html__( 'Add them', 'songpress' ) . '</a></p>';
		}
		$o .= self::form( 'save', $org, 'spf-save' ) . '<input type="hidden" name="out" value=""><details class="spe-moneyd"' . ( $n <= 12 ? ' open' : '' ) . '><summary>' . esc_html__( 'What goes in the file', 'songpress' ) . '</summary><ul class="spg-list spf-ready">';
		foreach ( $ready as $s ) {
			$o .= '<li><label class="spg-main spf-tick"><input type="checkbox" data-id="' . esc_attr( $s['id'] ) . '" checked><span><b>' . esc_html( $s['serial'] . ' ' . $s['title'] ) . '</b>' . ( '' !== $s['sub'] ? '<small>' . esc_html( $s['sub'] ) . '</small>' : '' ) . '</span></label></li>';
		}
		$o .= '</ul></details>';
		if ( 'mlc' === $org ) {
			$o .= '<p class="spe-help">' . esc_html__( 'Every writer goes in as writer of both words and music (code CA). Change it in the saved file for anyone who wrote only one.', 'songpress' ) . '</p>';
		} else {
			$o .= '<p class="spe-help">' . esc_html__( 'Your rights start on the release date and have no end. Change it in the saved file if yours differ.', 'songpress' ) . '</p>';
		}
		if ( '' !== $no ) {
			return $o . '<p><button type="submit" class="spe-save" disabled>' . esc_html__( 'Save the file', 'songpress' ) . '</button> ' . esc_html( $no ) . '</p></form>';
		}
		return $o . '<p><button type="submit" class="spe-save">' . esc_html__( 'Save the file', 'songpress' ) . '</button>' . ( $many > 1 ? ' <span class="spe-help">' . esc_html( sprintf( /* translators: %s: number of files */ __( 'It is %s files in a zip, because The MLC takes 300 lines in one file and each title once.', 'songpress' ), number_format_i18n( $many ) ) ) . '</span>' : '' ) . '</p></form>'
			. '<script>(function(){var f=document.querySelector(".spf-save");if(!f)return;f.addEventListener("submit",function(){f.out.value=Array.prototype.filter.call(f.querySelectorAll("[data-id]"),function(b){return !b.checked}).map(function(b){return b.getAttribute("data-id")}).join(",");var l=document.getElementById("spf-last");if(l&&f.querySelector("[data-id]:checked"))l.hidden=false})})();</script>';
	}

	/* ---------- ASCAP ---------- */

	private static function ascap( array $list ) {
		$o = '<p class="spg-lead spf-lead">' . esc_html__( 'ASCAP has no file upload for a writer that we could find. Songs go in one at a time, so each one here is laid out in the order of its form.', 'songpress' ) . '</p>'
			. '<p>' . esc_html__( 'Sign in to Member Access, open My Catalog, then Register a Work, and copy down the sheet. If a co-writer already registered the song at ASCAP, it doesn\'t need it again.', 'songpress' ) . '</p>';
		if ( ! $list ) {
			return $o . '<p><b>' . esc_html( 'yes' === Songpress_Guide::answers()['collects'] ? __( 'Your publisher registers your songs, so there is nothing to do here.', 'songpress' ) : __( 'No song is waiting for ASCAP.', 'songpress' ) ) . '</b></p>';
		}
		$o .= self::gaps_html( $list ) . '<h4>' . esc_html( sprintf( /* translators: %s: number of songs */ _n( '%s song to register', '%s songs to register', count( $list ), 'songpress' ), number_format_i18n( count( $list ) ) ) ) . '</h4><ul class="spg-list">';
		foreach ( $list as $s ) {
			$o .= '<li><a class="spg-go" href="' . esc_url( self::url( 'ascap', array( 'song' => $s['id'] ) ) ) . '"><span class="spg-main"><b>' . esc_html( $s['serial'] . ' ' . $s['title'] ) . '</b><small>' . esc_html( $s['sub'] ) . '</small></span>' . ( $s['gaps'] ? '<span class="spr-chip gold">' . esc_html__( 'Missing something', 'songpress' ) . '</span>' : '<span class="spr-chip green">' . esc_html__( 'Ready', 'songpress' ) . '</span>' ) . '</a></li>';
		}
		return $o . '</ul>' . self::form( 'save', 'ascap' ) . '<p class="spe-help">' . esc_html__( 'All of them as one table, to work from or to send to someone who registers for you. ASCAP doesn\'t take it as an upload.', 'songpress' ) . '</p><button type="submit" class="spe-btn">' . esc_html__( 'Save the list as CSV', 'songpress' ) . '</button></form>';
	}

	private static function line( $label, $value, $note = '', $copy = true ) {
		return '<li><span class="spg-main"><small>' . esc_html( $label ) . '</small><b>' . esc_html( $value ) . '</b>' . ( '' !== $note ? '<small>' . esc_html( $note ) . '</small>' : '' ) . '</span>' . ( $copy ? '<button type="button" class="spe-btn spg-copy" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'songpress' ) . '</button>' : '' ) . '</li>';
	}

	/** One song in the order of Register a Work. */
	private static function sheet( $fam, array $list ) {
		$s = array_column( $list, null, 'id' )[ $fam ] ?? null;
		if ( ! $s ) {
			return '<p>' . esc_html__( 'That song isn\'t waiting for ASCAP.', 'songpress' ) . '</p>';
		}
		$o = '<h3>' . esc_html( $s['serial'] . ' ' . $s['title'] ) . '</h3>';
		if ( $s['gaps'] ) {
			$o .= '<ul class="spg-list spf-gaps">';
			foreach ( $s['gaps'] as $g ) {
				$o .= '<li><span class="spg-main"><b>' . esc_html( $g[0] ) . '</b></span><a class="spe-btn" href="' . esc_url( '' !== $g[1] ? $g[1] : Songpress_Editor::edit_url( $s['song'] ) ) . '">' . esc_html__( 'Add it', 'songpress' ) . '</a></li>';
			}
			$o .= '</ul>';
		}
		$o .= '<h4>' . esc_html__( 'The work', 'songpress' ) . '</h4><ul class="spg-list spg-copylist">' . self::line( __( 'Work title', 'songpress' ), $s['title'] );
		foreach ( $s['aka'] as $t ) {
			$o .= self::line( __( 'Alternate title', 'songpress' ), $t );
		}
		$o .= ( '' !== $s['genre'] ? self::line( __( 'Genre', 'songpress' ), $s['genre'], __( 'Pick the closest one in their list.', 'songpress' ), false ) : '' ) . '</ul>';
		$o .= '<h4>' . esc_html__( 'Writers', 'songpress' ) . '</h4><p class="spe-help">' . esc_html__( 'On the form all writers together make 50%, and the publishers the other 50%.', 'songpress' ) . '</p><ul class="spg-list spg-copylist">';
		foreach ( $s['who'] as $r ) {
			$o .= self::person( $r[0], $r[1], $r[2], $r[3] );
		}
		$o .= '</ul><h4>' . esc_html__( 'Publishers', 'songpress' ) . '</h4>' . ( $s['pub'] ? '' : '<p>' . esc_html__( 'SongPress has none for this song.', 'songpress' ) . '</p>' ) . '<ul class="spg-list spg-copylist">';
		foreach ( $s['pub'] as $r ) {
			$o .= self::person( $r[0], $r[1], $r[2], '' );
		}
		$o .= '</ul>';
		if ( $s['rec'] ) {
			$o .= '<h4>' . esc_html__( 'Recordings', 'songpress' ) . '</h4><ul class="spg-list spg-copylist">';
			foreach ( $s['rec'] as $r ) {
				$o .= ( '' !== $r[0] ? self::line( __( 'Artist', 'songpress' ), $r[0], implode( ' · ', array_filter( array( $r[1], $r[2] ), 'strlen' ) ) ) : '' ) . ( '' !== $r[3] ? self::line( 'ISRC', $r[3], $r[1] ) : '' );
			}
			$o .= '</ul>';
		}
		return $o . '<p class="spg-yours">' . esc_html__( 'Check the totals and submit it yourself. Then mark it here.', 'songpress' ) . '</p>' . self::form( 'mark', 'ascap' ) . '<input type="hidden" name="fam" value="' . (int) $s['id'] . '"><button type="submit" class="spe-save">' . esc_html__( 'I\'ve sent it', 'songpress' ) . '</button></form>';
	}

	private static function person( $name, $ipi, $share, $soc ) {
		/* translators: 1: a percentage, 2: half of it */
		$pct = null === $share || $share <= 0 ? __( 'No share yet', 'songpress' ) : sprintf( __( 'Share %1$s%%, which is %2$s%% on the form', 'songpress' ), self::number( $share ), self::number( $share / 2 ) );
		return self::line( implode( ' · ', array_filter( array( $soc, $pct ), 'strlen' ) ), $name ) . ( '' !== $ipi ? self::line( 'IPI', $ipi ) : '' );
	}
}
