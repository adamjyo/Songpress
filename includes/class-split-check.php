<?php
defined( 'ABSPATH' ) || exit;

/**
 * Does each agreement still say what the song says? The writers and shares on the paper (and the publishers, on a
 * publishing agreement) are compared with the song's own credits each time a page asks. Nothing is stored and nothing is
 * changed: an agreement stays word for word as it was signed, and the mark goes by itself when the song matches again.
 */
class Songpress_SplitCheck {
	/** Agreement id => object( id, song_id, serial, title, kind, created_at, total, signed, state, reasons, newer ), read once per page. */
	private static $rows = null;

	/** Old name key => new names, from the renames in the activity log: a person renamed in People is still that person. */
	private static $renamed = null;

	public static function forget() {
		self::$rows    = null;
		self::$renamed = null;
	}

	/** The answer for one agreement, or null when there is no such agreement. */
	public static function of( $id ) {
		$all = self::rows();
		return $all[ (int) $id ] ?? null;
	}

	/** The signed agreements that no longer match their song, newest first. */
	public static function out() {
		return array_values( array_filter( self::rows(), function ( $r ) {
			return 'out' === $r->state;
		} ) );
	}

	/** Every agreement with its state, newest first: see rows(). */
	public static function all() {
		return self::rows();
	}

	public static function count() {
		return count( self::out() );
	}

	/**
	 * Every agreement with its state:
	 * same: it matches the song. out: somebody signed it and the song is different now. unsigned: different, but nobody has signed.
	 * replaced: a newer one of the same kind for the same song is signed by everyone. unknown: there is nothing to compare.
	 */
	private static function rows() {
		if ( null !== self::$rows ) {
			return self::$rows;
		}
		global $wpdb;
		self::$rows = array();
		$list       = (array) $wpdb->get_results( 'SELECT id, song_id, serial, title, kind, body, created_at FROM ' . Songpress_Install::table( 'agreements' ) . ' ORDER BY id DESC' ); // phpcs:ignore WordPress.DB
		if ( ! $list ) {
			return self::$rows;
		}
		$signers = array();
		foreach ( (array) $wpdb->get_results( 'SELECT agreement_id, name, role, share, signed_at FROM ' . Songpress_Install::table( 'signers' ) . ' ORDER BY id' ) as $s ) { // phpcs:ignore WordPress.DB
			$signers[ (int) $s->agreement_id ][] = $s;
		}
		$ids = array_values( array_unique( array_filter( array_map( function ( $a ) {
			return (int) $a->song_id;
		}, $list ) ) ) );
		$here = array();
		foreach ( array_chunk( $ids, 500 ) as $part ) {
			$ph = implode( ',', array_fill( 0, count( $part ), '%d' ) );
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . " WHERE id IN ({$ph})", $part ) ) as $i ) { // phpcs:ignore WordPress.DB
				$here[ (int) $i ] = true;
			}
		}
		Songpress_Songs::prime_credits( array_keys( $here ) );
		$newest = array(); // song and kind => the newest one seen so far; newest signed by everyone
		$full   = array();
		foreach ( $list as $a ) {
			$who       = $signers[ (int) $a->id ] ?? array();
			$a->total  = count( $who );
			$a->signed = count( array_filter( $who, function ( $s ) {
				return null !== $s->signed_at;
			} ) );
			$key        = (int) $a->song_id . '|' . $a->kind;
			$linked     = isset( $here[ (int) $a->song_id ] );
			$a->newer   = $linked ? (int) ( $full[ $key ] ?? ( $newest[ $key ] ?? 0 ) ) : 0;
			$a->reasons = array();
			if ( ! $linked ) {
				$a->state = 'unknown';
			} elseif ( isset( $full[ $key ] ) ) {
				$a->state = 'replaced';
			} else {
				$why        = self::reasons( $a->kind, (string) $a->body, $who, Songpress_Songs::credits( (int) $a->song_id ) );
				$a->reasons = (array) $why;
				$a->state   = null === $why ? 'unknown' : ( ! $why ? 'same' : ( $a->signed ? 'out' : 'unsigned' ) );
			}
			if ( $linked ) {
				$newest[ $key ] = $newest[ $key ] ?? (int) $a->id;
				if ( $a->total && $a->signed === $a->total ) {
					$full[ $key ] = $full[ $key ] ?? (int) $a->id;
				}
			}
			unset( $a->body );
			self::$rows[ (int) $a->id ] = $a;
		}
		Songpress_Songs::forget_credits(); // the menu asks before the page is drawn: what the page reads or saves after this must not meet these copies
		return self::$rows;
	}

	/** What is different now, one plain sentence each; none when it all matches; null when the paper can't be read. */
	private static function reasons( $kind, $body, array $signers, array $credits ) {
		$now = array( 'writer' => array(), 'publisher' => array() );
		foreach ( $credits as $c ) {
			if ( isset( $now[ $c->role ] ) && '' !== trim( (string) $c->name ) ) {
				$now[ $c->role ][] = array( 'name' => trim( (string) $c->name ), 'ipi' => (string) $c->ipi, 'share' => self::share( $c->share ) );
			}
		}
		$record = preg_match( '/^Publisher of record:\s*(.+?)(?:\s*\(IPI [^)]*\))?\s*$/mu', $body, $m ) ? $m[1] : '';
		$firm   = preg_match( '/^Company:\s*(.+?)\s*$/mu', $body, $m ) ? $m[1] : '';

		// the writers: the paper's own lines first, else the people who were asked to sign
		$then  = array();
		$paper = true;
		foreach ( preg_split( '/\R/u', $body ) as $line ) {
			if ( preg_match( '/^- (.+?)(?: IPI (\S.*?))? \x{2014} writer share (.*)$/u', $line, $m ) ) {
				$then[] = array( 'name' => trim( $m[1] ), 'ipi' => $m[2], 'share' => self::share( $m[3] ) );
			}
		}
		if ( ! $then ) {
			$paper = false;
			$firms = array_merge( '' !== $record ? array( $record ) : array(), array_column( $now['publisher'], 'name' ) );
			foreach ( $signers as $s ) {
				if ( 'writer' !== $s->role ) {
					continue;
				}
				foreach ( 'publishing' === $kind ? $firms : array() as $f ) { // the old software kept a publisher who signs as a writer
					if ( self::same( $s->name, $f, 'publisher' ) ) {
						continue 2;
					}
				}
				$then[] = array( 'name' => trim( (string) $s->name ), 'ipi' => '', 'share' => self::share( $s->share ) );
			}
		}
		$out = null;
		if ( $then || false !== strpos( $body, 'Writers and composition ownership' ) ) {
			$out = $then && ! $now['writer'] ? array( __( 'The song has no writers now.', 'songpress' ) ) : self::diff( $then, $now['writer'], 'writer', $paper );
		}
		if ( 'publishing' !== $kind ) {
			return $out;
		}

		// the publishers who sign; with none, the publisher named at the top, where your own company stands in when the song had none
		$then = array();
		foreach ( $signers as $s ) {
			if ( 'publisher' === $s->role ) {
				$then[] = array( 'name' => trim( (string) $s->name ), 'ipi' => '', 'share' => self::share( $s->share ) );
			}
		}
		if ( ! $then && '' === $record ) {
			return $out;
		}
		if ( ! $then ) {
			$there = false;
			foreach ( $now['publisher'] as $k => $p ) {
				if ( self::same( $record, $p['name'], 'publisher' ) ) {
					$there = true;
				}
			}
			if ( $there ) {
				return (array) $out; // the paper names only one publisher, and it is still there
			}
			if ( $record !== $firm ) {
				$then[] = array( 'name' => $record, 'ipi' => '', 'share' => null );
			}
		}
		return array_merge( (array) $out, self::diff( $then, $now['publisher'], 'publisher', false ) );
	}

	/** A share as a number; null when there is none; false when there is something but it is not a number. */
	private static function share( $text ) {
		$t = str_replace( array( '%', ' ', "\u{00A0}" ), '', (string) $text );
		if ( '' === $t || 'n/a' === strtolower( $t ) ) {
			return null;
		}
		if ( preg_match( '#^(\d+)/(\d+)$#', $t, $m ) && (int) $m[2] ) {
			return 100 * $m[1] / $m[2];
		}
		$t = str_replace( ',', '.', $t );
		return is_numeric( $t ) ? (float) $t : false;
	}

	/** 33.33, 33.3, 33.34 and 33.3333 are one share typed four ways; 50 and 50.25 are not. */
	private static function same_share( $a, $b ) {
		$places = function ( $n ) {
			return strlen( rtrim( substr( strrchr( number_format( $n, 4, '.', '' ), '.' ), 1 ), '0' ) );
		};
		$d = min( $places( $a ), $places( $b ) );
		return abs( $a - $b ) < 0.0101 || ( $d > 0 && round( $a, $d ) === round( $b, $d ) );
	}

	/** Every way a name is known: how it is spelled, without regard to capitals, spaces and accents, and the person or publisher it belongs to. */
	private static function keys( $name, $role ) {
		$n    = Songpress_Names::normalize( $name );
		$keys = array( '' !== $n ? 'n:' . $n : 'k:' . Songpress_Profiles::key( $name ) );
		$p    = Songpress_Profiles::find( $name, 'publisher' === $role ? 'publisher' : 'person' );
		if ( $p ) {
			$keys[] = 'p:' . (int) $p->id;
		}
		return $keys;
	}

	/** Is the name on the paper the one on the song now? Names it was changed to since count too. */
	private static function same( $then, $now, $role ) {
		$keys = self::keys( $then, $role );
		if ( 'writer' === $role ) {
			$seen = array();
			$todo = array( $then );
			while ( $todo ) {
				$k = Songpress_Profiles::key( array_pop( $todo ) );
				if ( isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = true;
				foreach ( self::renamed()[ $k ] ?? array() as $new ) {
					$keys   = array_merge( $keys, self::keys( $new, $role ) );
					$todo[] = $new;
				}
			}
		}
		return (bool) array_intersect( $keys, self::keys( $now, $role ) );
	}

	private static function renamed() {
		if ( null === self::$renamed ) {
			global $wpdb;
			self::$renamed = array();
			foreach ( (array) $wpdb->get_col( 'SELECT subject FROM ' . Songpress_Install::table( 'audit' ) . " WHERE area = 'people' AND action = 'A name changed on credits'" ) as $s ) { // phpcs:ignore WordPress.DB
				$p = explode( ' to ', (string) $s );
				if ( 2 === count( $p ) ) {
					self::$renamed[ Songpress_Profiles::key( $p[0] ) ][] = $p[1];
				}
			}
		}
		return self::$renamed;
	}

	/** One person on two lines is one person, with the shares added together. */
	private static function gather( array $people, $role ) {
		$out = array();
		foreach ( $people as $p ) {
			$k = self::keys( $p['name'], $role )[0];
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $p;
				continue;
			}
			$a                  = $out[ $k ]['share'];
			$b                  = $p['share'];
			$out[ $k ]['share'] = false === $a || false === $b ? false : ( null === $a ? $b : ( null === $b ? $a : $a + $b ) );
		}
		return array_values( $out );
	}

	/** $blanks: whether a share missing on one side is a difference. It is not when the paper itself never showed the shares. */
	private static function diff( array $then, array $now, $role, $blanks ) {
		$then = self::gather( $then, $role );
		$now  = self::gather( $now, $role );
		$pair = array();
		$free = $now;
		$ipi  = function ( $p ) {
			return ltrim( preg_replace( '/\D+/', '', $p['ipi'] ), '0' );
		};
		foreach ( array( true, false ) as $by_name ) { // names first, then the IPI, which stays with a person whatever the name
			foreach ( $then as $i => $t ) {
				if ( isset( $pair[ $i ] ) ) {
					continue;
				}
				foreach ( $free as $j => $n ) {
					if ( $by_name ? self::same( $t['name'], $n['name'], $role ) : ( '' !== $ipi( $t ) && $ipi( $t ) === $ipi( $n ) ) ) {
						$pair[ $i ] = $j;
						unset( $free[ $j ] );
						break;
					}
				}
			}
		}
		$pub = 'publisher' === $role;
		$out = array();
		foreach ( $then as $i => $t ) {
			$was = $t['share'];
			if ( ! isset( $pair[ $i ] ) ) {
				$out[] = $pub ? sprintf( /* translators: %s: publisher */ __( '%s is no longer a publisher.', 'songpress' ), $t['name'] )
					: ( is_float( $was ) || is_int( $was ) ? sprintf( /* translators: 1: person 2: share */ __( '%1$s is no longer a writer. They had %2$s when it was signed.', 'songpress' ), $t['name'], self::show( $was ) )
					: sprintf( /* translators: %s: person */ __( '%s is no longer a writer.', 'songpress' ), $t['name'] ) );
				continue;
			}
			$is = $now[ $pair[ $i ] ]['share'];
			if ( false === $was || false === $is ) {
				continue;
			}
			if ( null !== $was && null !== $is ) {
				if ( ! self::same_share( $was, $is ) ) {
					$out[] = sprintf( $pub ? /* translators: 1: publisher 2: old share 3: new share */ __( 'The publisher share of %1$s went from %2$s to %3$s.', 'songpress' ) : /* translators: 1: person 2: old share 3: new share */ __( '%1$s\'s share went from %2$s to %3$s.', 'songpress' ), $t['name'], self::show( $was ), self::show( $is ) );
				}
			} elseif ( $blanks && null === $was && null !== $is ) {
				$out[] = sprintf( /* translators: 1: person 2: share */ __( '%1$s had no share when it was signed and has %2$s now.', 'songpress' ), $t['name'], self::show( $is ) );
			} elseif ( $blanks && null !== $was ) {
				$out[] = sprintf( /* translators: 1: person 2: share */ __( '%1$s had %2$s when it was signed and has no share now.', 'songpress' ), $t['name'], self::show( $was ) );
			}
		}
		foreach ( $free as $n ) {
			$with  = is_float( $n['share'] ) ? sprintf( /* translators: %s: share */ __( 'with %s', 'songpress' ), self::show( $n['share'] ) ) : __( 'with no share', 'songpress' );
			$out[] = sprintf( $pub ? /* translators: 1: publisher 2: "with 50%" or "with no share" */ __( '%1$s was added as a publisher, %2$s.', 'songpress' ) : /* translators: 1: person 2: "with 50%" or "with no share" */ __( '%1$s was added as a writer, %2$s.', 'songpress' ), $n['name'], $with );
		}
		return $out;
	}

	private static function show( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' ) . '%';
	}
}
