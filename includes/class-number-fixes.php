<?php
/**
 * Settings > Tools > Fix numbers (Adam, 2027-01-01): a list of publishing numbers to put right, loaded as a file. Each line names a song, a kind
 * of number, what the song has now and what it should have. Every line is checked against the song as it is at that moment and shown before
 * anything changes; a line that no longer fits is never loaded. A backup is taken first, versions follow their original, and a load can be
 * undone.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_NumberFixes {

	const SOURCE = 'numbers'; // source_table of the undo records in legacy_rows
	const KEEP   = 'songpress_numfix_'; // the list one person is looking at
	const KINDS  = array( 'iswc' => 'ISWC', 'ascap' => 'ASCAP', 'mlc' => 'MLC', 'ccli' => 'CCLI', 'bmi' => 'BMI' );
	const MAX    = 5000;

	public static function init() {
		add_action( 'admin_post_songpress_numfix_read', array( __CLASS__, 'handle_read' ) );
		add_action( 'admin_post_songpress_numfix_load', array( __CLASS__, 'handle_load' ) );
		add_action( 'admin_post_songpress_numfix_close', array( __CLASS__, 'handle_close' ) );
		add_action( 'admin_post_songpress_numfix_undo', array( __CLASS__, 'handle_undo' ) );
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	private static function norm( $v ) {
		return Songpress_Merge::norm( $v );
	}

	private static function norms( array $vals ) {
		return array_map( array( __CLASS__, 'norm' ), array_values( $vals ) );
	}

	/** Pure: can this be a number of that kind? An ISWC's last digit checks the nine before it. */
	public static function fits( $kind, $value ) {
		$n = self::norm( $value );
		if ( 'iswc' === $kind ) {
			if ( ! preg_match( '/^T(\d{9})(\d)$/', $n, $m ) ) {
				return false;
			}
			$sum = 1;
			foreach ( str_split( $m[1] ) as $i => $d ) {
				$sum += ( $i + 1 ) * (int) $d;
			}
			return ( 10 - $sum % 10 ) % 10 === (int) $m[2];
		}
		return (bool) preg_match( 'mlc' === $kind ? '/^[A-Z0-9]{6}$/' : '/^\d{4,12}$/', $n );
	}

	/** Pure: the file's lines. Each is array( song, title, kind, old: list, new, change: replace | fill | remove | add, why ). */
	public static function read( $text ) {
		$out = array();
		foreach ( Songpress_Uploads::table( $text ) as $r ) {
			$song = trim( (string) ( $r['song_number'] ?? '' ) );
			$kind = strtolower( trim( (string) ( $r['field'] ?? '' ) ) );
			$do   = strtolower( trim( (string) ( $r['change'] ?? '' ) ) );
			$do   = 0 === strpos( $do, 'add' ) ? 'add' : $do;
			if ( '' === $song && '' === $kind ) {
				continue;
			}
			$out[] = array(
				'song'   => $song,
				'title'  => trim( (string) ( $r['title'] ?? '' ) ),
				'kind'   => $kind,
				'old'    => array_values( array_filter( array_map( 'trim', preg_split( '/[;,]/', (string) ( $r['old_value'] ?? '' ) ) ), 'strlen' ) ),
				'new'    => trim( (string) ( $r['new_value'] ?? '' ) ),
				'change' => $do,
				'why'    => mb_substr( trim( (string) ( $r['evidence'] ?? '' ) ), 0, 400 ),
			);
		}
		return $out;
	}

	/**
	 * Pure: what one line does to the numbers a song has: array( state, the numbers after ). ready: it changes them. done: they are like
	 * that already. changed: the song does not have what the line says it has, so the line is left out.
	 */
	public static function step( array $row, array $has ) {
		$n    = self::norms( $has );
		$old  = self::norms( $row['old'] );
		$new  = self::norm( $row['new'] );
		$is   = '' !== $new && in_array( $new, $n, true );
		$gone = ! array_intersect( $old, $n );
		$all  = ! array_diff( $old, $n );
		switch ( $row['change'] ) {
			case 'replace':
			case 'remove':
				if ( $gone ) {
					return array( 'remove' === $row['change'] || $is ? 'done' : 'changed', $has );
				}
				if ( ! $all ) {
					return array( 'changed', $has );
				}
				$out = array();
				foreach ( array_values( $has ) as $i => $v ) {
					if ( ! in_array( $n[ $i ], $old, true ) ) {
						$out[] = $v;
					} elseif ( 'replace' === $row['change'] && ! $is ) {
						$out[] = $row['new']; // in the place of the one that goes
						$is    = true;
					}
				}
				return array( 'ready', $out );
			case 'fill':
				return $is ? array( 'done', $has ) : ( $has ? array( 'changed', $has ) : array( 'ready', array( $row['new'] ) ) );
			case 'add':
				return $is ? array( 'done', $has ) : ( $has && $all ? array( 'ready', array_merge( array_values( $has ), array( $row['new'] ) ) ) : array( 'changed', $has ) );
		}
		return array( 'changed', $has );
	}

	/** Each original by its serial: id, title, its other titles, how many versions, and its numbers by kind. */
	private static function originals() {
		global $wpdb;
		$out = array();
		$st  = self::t( 'songs' );
		$n   = array();
		foreach ( (array) $wpdb->get_results( "SELECT family_id, COUNT(*) AS n FROM {$st} WHERE version_no > 0 GROUP BY family_id" ) as $r ) { // phpcs:ignore WordPress.DB
			$n[ (int) $r->family_id ] = (int) $r->n;
		}
		$at = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, family_id, serial, title, alt_titles FROM {$st} WHERE version_no = 0" ) as $s ) { // phpcs:ignore WordPress.DB
			$out[ $s->serial ]    = array( 'id' => (int) $s->id, 'family' => (int) $s->family_id, 'serial' => $s->serial, 'title' => (string) $s->title, 'titles' => array_merge( array( (string) $s->title ), explode( "\n", (string) $s->alt_titles ) ), 'versions' => $n[ (int) $s->family_id ] ?? 0, 'codes' => array() );
			$at[ (int) $s->id ] = $s->serial;
		}
		foreach ( (array) $wpdb->get_results( 'SELECT song_id, kind, value FROM ' . self::t( 'identifiers' ) . " WHERE kind IN ('" . implode( "','", array_keys( self::KINDS ) ) . "') ORDER BY id" ) as $i ) { // phpcs:ignore WordPress.DB
			if ( isset( $at[ (int) $i->song_id ] ) && '' !== trim( (string) $i->value ) ) {
				$out[ $at[ (int) $i->song_id ] ]['codes'][ $i->kind ][] = trim( (string) $i->value );
			}
		}
		return $out;
	}

	/**
	 * The lines against the songs as they are now. Each line gets: state (ready, shared, done, changed, missing, bad), say (why it is not
	 * simply ready), s (the song), from and to (all its numbers of that kind before and after). shared: another song would have the number
	 * too. Lines for one song follow on from each other. Returns array( lines, the numbers after: serial => kind => values, the songs ).
	 */
	public static function plan( array $rows ) {
		$all = self::originals();
		$sim = array();
		foreach ( $rows as $i => $r ) {
			$rows[ $i ] += array( 'state' => 'bad', 'say' => '', 's' => null, 'from' => array(), 'to' => array() );
			$p = Songpress_Serial::parse( $r['song'] );
			$s = $p ? ( $all[ Songpress_Serial::format( $p['family'], 0 ) ] ?? null ) : null;
			if ( ! isset( self::KINDS[ $r['kind'] ] ) || ! in_array( $r['change'], array( 'replace', 'fill', 'remove', 'add' ), true ) || ( in_array( $r['change'], array( 'replace', 'remove' ), true ) && ! $r['old'] ) ) {
				$rows[ $i ]['say'] = __( 'This line cannot be read.', 'songpress' );
				continue;
			}
			if ( 'remove' !== $r['change'] && ! self::fits( $r['kind'], $r['new'] ) ) {
				$rows[ $i ]['say'] = sprintf( /* translators: 1: number, 2: such as ISWC */ __( '%1$s is not a right %2$s number.', 'songpress' ), '' === $r['new'] ? '""' : $r['new'], self::KINDS[ $r['kind'] ] );
				continue;
			}
			if ( ! $s ) {
				$rows[ $i ]['state'] = 'missing';
				$rows[ $i ]['say']   = __( 'There is no song with this number.', 'songpress' );
				continue;
			}
			$rows[ $i ]['s'] = $s;
			$has             = $sim[ $s['serial'] ][ $r['kind'] ] ?? ( $s['codes'][ $r['kind'] ] ?? array() );
			if ( '' !== $r['title'] && ! in_array( self::word( $r['title'] ), array_map( array( __CLASS__, 'word' ), $s['titles'] ), true ) ) {
				$rows[ $i ]['state'] = 'changed';
				$rows[ $i ]['say']   = sprintf( /* translators: %s: title */ __( 'This song is %s now, so the line is not for it.', 'songpress' ), $s['title'] );
				continue;
			}
			list( $state, $to ) = self::step( $r, $has );
			$rows[ $i ]['state'] = $state;
			$rows[ $i ]['from']  = $has;
			$rows[ $i ]['to']    = $to;
			if ( 'ready' === $state ) {
				$sim[ $s['serial'] ][ $r['kind'] ] = $to;
			} elseif ( 'changed' === $state ) {
				$rows[ $i ]['say'] = $has ? sprintf( /* translators: 1: such as ISWC, 2: numbers */ __( 'Its %1$s is %2$s now, not what the line says.', 'songpress' ), self::KINDS[ $r['kind'] ], self::text( $r['kind'], $has ) ) : sprintf( /* translators: %s: such as ISWC */ __( 'It has no %s now.', 'songpress' ), self::KINDS[ $r['kind'] ] );
			}
		}
		$who = array(); // who has each number once all lines are in
		foreach ( $all as $no => $s ) {
			foreach ( array_keys( $s['codes'] + ( $sim[ $no ] ?? array() ) ) as $k ) {
				foreach ( self::norms( $sim[ $no ][ $k ] ?? $s['codes'][ $k ] ) as $n ) {
					$who[ $k ][ $n ][ $no ] = $no . ' ' . $s['title'];
				}
			}
		}
		foreach ( $rows as $i => $r ) {
			$others = 'ready' === $r['state'] && 'remove' !== $r['change'] ? array_diff_key( $who[ $r['kind'] ][ self::norm( $r['new'] ) ] ?? array(), array( $r['s']['serial'] => 1 ) ) : array();
			if ( $others ) {
				$rows[ $i ]['state'] = 'shared';
				$rows[ $i ]['say']   = sprintf( /* translators: %s: songs */ __( 'Also on %s.', 'songpress' ), implode( ', ', $others ) );
			}
		}
		return array( $rows, $sim, $all );
	}

	/** A title as it is compared: letters and digits of any language. */
	private static function word( $v ) {
		return mb_strtolower( (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', (string) $v ) );
	}

	/** A song's numbers of some kinds, as they are stored: kind => values. */
	private static function codes_of( $id, array $kinds ) {
		$out = array_fill_keys( $kinds, array() );
		foreach ( Songpress_Songs::identifiers( (int) $id ) as $i ) {
			if ( isset( $out[ $i->kind ] ) ) {
				$out[ $i->kind ][] = (string) $i->value;
			}
		}
		return $out;
	}

	private static function bump( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'songs' ) . ' SET revision = revision + 1, updated_at = %s WHERE id = %d', current_time( 'mysql', true ), (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/** Put these lines in, all or none. Lines that are not ready are left out; $ok are the ones the person saw as shared and ticked. */
	public static function load( array $rows, array $ok = array(), $file = '' ) {
		global $wpdb;
		$out = array();
		do { // again without the ones left out, until every line that is left fits
			list( $plan, $sim, $all ) = self::plan( $rows );
			$before = count( $rows );
			foreach ( $plan as $i => $r ) {
				if ( 'ready' !== $r['state'] && ! ( 'shared' === $r['state'] && in_array( $i, $ok, true ) ) ) {
					unset( $rows[ $i ] );
					if ( 'done' !== $r['state'] ) {
						$out[] = trim( $r['song'] . ' ' . ( self::KINDS[ $r['kind'] ] ?? '' ) );
					}
				}
			}
		} while ( $rows && count( $rows ) < $before );
		if ( ! $rows ) {
			return new WP_Error( 'songpress', __( 'None of those lines is ready, so nothing was changed.', 'songpress' ) );
		}
		$rec  = array( 'at' => time(), 'file' => (string) $file, 'lines' => count( $rows ), 'songs' => array() );
		$auto = Songpress_Songs::$auto_users;
		Songpress_Songs::$auto_users = false;
		Songpress_MoneyFollows::many( true );
		$wpdb->query( 'BEGIN' );
		try {
			foreach ( $sim as $no => $codes ) {
				$s      = $all[ $no ];
				$kinds  = array_keys( $codes );
				$ids    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'songs' ) . ' WHERE family_id = %d ORDER BY version_no', $s['family'] ) ) ); // phpcs:ignore WordPress.DB
				$before = array();
				foreach ( $ids as $id ) {
					$before[ $id ] = self::codes_of( $id, $kinds );
				}
				Songpress_Songs::set_work_codes( $s['id'], $codes );
				self::bump( $s['id'] );
				Songpress_Songs::sync_shared( $s['id'] );
				if ( array_map( array( __CLASS__, 'norms' ), self::codes_of( $s['id'], $kinds ) ) !== array_map( array( __CLASS__, 'norms' ), $codes ) ) {
					throw new \RuntimeException( $no . ' ' . $s['title'] );
				}
				foreach ( $ids as $id ) {
					$after = self::codes_of( $id, $kinds );
					if ( $after !== $before[ $id ] ) {
						$rec['songs'][ $id ] = array( $before[ $id ], $after );
					}
				}
			}
			$key = md5( wp_json_encode( $rec ) . uniqid( '', true ) );
			if ( false === $wpdb->insert( self::t( 'legacy_rows' ), array( 'source_table' => self::SOURCE, 'row_key' => $key, 'row_data' => wp_json_encode( $rec ), 'imported_at' => current_time( 'mysql', true ) ) ) ) {
				throw new \RuntimeException( __( 'the undo record could not be kept.', 'songpress' ) );
			}
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'songs', 'Fixed publishing numbers from a file', (string) $file, array( 'lines' => count( $rows ), 'songs' => implode( ', ', array_keys( $sim ) ) ) );
			}
			$wpdb->query( 'COMMIT' );
			Songpress_MoneyFollows::many( false );
			return array( 'lines' => count( $rows ), 'songs' => count( $sim ), 'left' => $out, 'record' => $key );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			Songpress_MoneyFollows::many( null );
			return new WP_Error( 'songpress', __( 'The numbers were not loaded, and nothing was changed:', 'songpress' ) . ' ' . $e->getMessage() );
		} finally {
			Songpress_Songs::$auto_users = $auto;
			Songpress_Songs::reset_lists();
		}
	}

	/** The loads done, newest first: key => record. */
	public static function records() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT row_key, row_data FROM ' . self::t( 'legacy_rows' ) . ' WHERE source_table = %s ORDER BY id DESC', self::SOURCE ) ) as $r ) { // phpcs:ignore WordPress.DB
			$d = json_decode( (string) $r->row_data, true );
			if ( is_array( $d ) && isset( $d['songs'] ) ) {
				$out[ $r->row_key ] = $d;
			}
		}
		return $out;
	}

	/** Put back what a load changed. A number someone changed since is left as it is, and named. */
	public static function undo( $key ) {
		global $wpdb;
		$r = self::records()[ $key ] ?? null;
		if ( ! $r || ! empty( $r['undone'] ) ) {
			return new WP_Error( 'songpress', __( 'That load was undone already.', 'songpress' ) );
		}
		$it   = self::t( 'identifiers' );
		$left = array();
		Songpress_MoneyFollows::many( true );
		$wpdb->query( 'BEGIN' );
		try {
			foreach ( $r['songs'] as $id => $c ) {
				$song = Songpress_Songs::get( (int) $id );
				if ( ! $song ) {
					continue; // deleted since
				}
				Songpress_MoneyFollows::watch( $song );
				$now = self::codes_of( $id, array_keys( $c[1] ) );
				$put = array();
				foreach ( $c[1] as $kind => $after ) {
					if ( $after === $c[0][ $kind ] ) {
						continue;
					}
					if ( $now[ $kind ] !== $after ) {
						$left[] = $song->serial . ' ' . self::KINDS[ $kind ];
						continue;
					}
					$wpdb->delete( $it, array( 'song_id' => (int) $id, 'kind' => $kind ) );
					foreach ( $c[0][ $kind ] as $v ) {
						if ( false === $wpdb->insert( $it, array( 'song_id' => (int) $id, 'kind' => $kind, 'value' => $v ) ) ) {
							throw new \RuntimeException( (string) $song->serial );
						}
					}
					$put[] = self::KINDS[ $kind ] . ' ' . ( $c[0][ $kind ] ? self::text( $kind, $c[0][ $kind ] ) : __( 'none', 'songpress' ) );
				}
				Songpress_MoneyFollows::saved( (int) $id );
				if ( $put ) {
					self::bump( $id );
					Songpress_History::log( (int) $id, 'codes', array( 'after' => implode( ', ', $put ) ) );
				}
			}
			$r['undone'] = time();
			$wpdb->update( self::t( 'legacy_rows' ), array( 'row_data' => wp_json_encode( $r ) ), array( 'source_table' => self::SOURCE, 'row_key' => $key ) );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'songs', 'Undid a load of publishing numbers', (string) $r['file'], array( 'left' => implode( ', ', $left ) ) );
			}
			$wpdb->query( 'COMMIT' );
			Songpress_MoneyFollows::many( false );
			return array( 'left' => $left );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			Songpress_MoneyFollows::many( null );
			return new WP_Error( 'songpress', __( 'The load was not undone, and nothing was changed:', 'songpress' ) . ' ' . $e->getMessage() );
		} finally {
			Songpress_Songs::reset_lists();
		}
	}

	/* ---------- the screen ---------- */

	private static function back( $ok, $err = '' ) {
		$url = add_query_arg( 'sp_page', 'fix-numbers', Songpress_Editor::list_url() );
		foreach ( array( 'm_ok' => $ok, 'm_err' => $err ) as $k => $v ) {
			if ( '' !== $v ) {
				$url = add_query_arg( $k, rawurlencode( $v ), $url );
			}
		}
		wp_safe_redirect( $url );
		exit;
	}

	private static function allowed( $action ) {
		check_admin_referer( $action );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	public static function handle_read() {
		self::allowed( 'songpress_numfix_read' );
		$tmp  = isset( $_FILES['file']['tmp_name'] ) ? (string) $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$rows = '' !== $tmp && is_uploaded_file( $tmp ) ? self::read( (string) file_get_contents( $tmp ) ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $rows || count( $rows ) > self::MAX ) {
			self::back( '', __( 'No changes were found. The file needs the columns song_number, field, old_value, new_value and change.', 'songpress' ) );
		}
		set_transient( self::KEEP . get_current_user_id(), array( 'file' => sanitize_file_name( wp_unslash( (string) ( $_FILES['file']['name'] ?? '' ) ) ), 'key' => md5( wp_json_encode( $rows ) ), 'rows' => $rows ), DAY_IN_SECONDS ); // phpcs:ignore WordPress.Security
		self::back( '' );
	}

	public static function handle_close() {
		self::allowed( 'songpress_numfix_close' );
		delete_transient( self::KEEP . get_current_user_id() );
		self::back( '' );
	}

	/** The ticked lines of a list: array( the lines, which of them were ticked as shared ). */
	public static function picked( array $rows, array $ticks ) {
		$take = array();
		$ok   = array();
		foreach ( $ticks as $x ) {
			if ( preg_match( '/^(\d+)(s?)$/', (string) $x, $m ) && isset( $rows[ (int) $m[1] ] ) ) {
				$take[ (int) $m[1] ] = $rows[ (int) $m[1] ];
				if ( '' !== $m[2] ) {
					$ok[] = (int) $m[1];
				}
			}
		}
		ksort( $take ); // as they stand in the file: lines for one song follow on from each other
		return array( $take, $ok );
	}

	public static function handle_load() {
		self::allowed( 'songpress_numfix_load' );
		$list = get_transient( self::KEEP . get_current_user_id() );
		if ( ! is_array( $list ) || ( $list['key'] ?? '' ) !== sanitize_key( wp_unslash( $_POST['key'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security
			self::back( '', __( 'Choose the file again, and look at the changes once more.', 'songpress' ) );
		}
		// The ticks come as one line of text: PHP takes only so many fields from a form.
		list( $take, $ok ) = self::picked( $list['rows'], explode( ',', (string) wp_unslash( $_POST['m'] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( ! $take ) {
			self::back( '', __( 'Tick the changes to make.', 'songpress' ) );
		}
		if ( '' === (string) Songpress_Backup::snapshot( 'before numbers were fixed' ) ) {
			self::back( '', __( 'The backup could not be made, so nothing was changed. Check Settings > Health > Backups.', 'songpress' ) );
		}
		$r = self::load( $take, $ok, $list['file'] );
		if ( is_wp_error( $r ) ) {
			self::back( '', $r->get_error_message() );
		}
		self::back( sprintf( /* translators: 1: changes, 2: songs */ __( 'Made %1$d changes on %2$d songs. Undo is at the bottom of this page.', 'songpress' ), $r['lines'], $r['songs'] ), $r['left'] ? sprintf( /* translators: %s: list */ __( 'Left out, because the song changed in the meantime: %s.', 'songpress' ), implode( ', ', array_slice( $r['left'], 0, 40 ) ) ) : '' );
	}

	public static function handle_undo() {
		self::allowed( 'songpress_numfix_undo' );
		$r = self::undo( sanitize_key( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( is_wp_error( $r ) ) {
			self::back( '', $r->get_error_message() );
		}
		self::back( __( 'The load is undone. The numbers are as they were.', 'songpress' ) . ( $r['left'] ? ' ' . sprintf( /* translators: %s: list */ __( 'Changed since, so left as they are now: %s.', 'songpress' ), implode( ', ', array_slice( $r['left'], 0, 40 ) ) ) : '' ) );
	}

	/** Numbers as people read them. */
	private static function text( $kind, array $vals ) {
		return implode( ', ', array_map( function ( $v ) use ( $kind ) { return 'iswc' === $kind ? Songpress_Reconcile::iswc_fmt( self::norm( $v ) ) : $v; }, $vals ) );
	}

	private static function form( $action, $extra = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '>' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	}

	private static function ask( $text ) {
		return ' onclick="return confirm(' . esc_attr( wp_json_encode( $text ) ) . ')"';
	}

	/** One line of the list. $tick: array( value, ticked ), or nothing for a line that is only shown. */
	private static function line( array $r, $tick = null ) {
		$s    = $r['s'];
		$name = $s ? '<a href="' . esc_url( Songpress_Editor::edit_url( $s['id'] ) ) . '">' . esc_html( $s['serial'] . ' ' . $s['title'] ) . '</a>' . ( $s['versions'] ? ' <small>' . esc_html( sprintf( /* translators: %d: versions */ _n( 'and %d version', 'and %d versions', $s['versions'], 'songpress' ), $s['versions'] ) ) . '</small>' : '' ) : esc_html( $r['song'] . ' ' . $r['title'] );
		$none = '<span class="sp-nf-0">' . esc_html__( 'none', 'songpress' ) . '</span>';
		$say  = ( '' !== $r['say'] ? '<b>' . esc_html( $r['say'] ) . '</b> ' : '' ) . esc_html( $r['why'] );
		if ( ! $tick ) {
			return '<tr><td>' . $name . '</td><td>' . esc_html( self::KINDS[ $r['kind'] ] ?? $r['kind'] ) . '</td><td>' . ( '' !== $r['new'] ? esc_html( self::text( $r['kind'], array( $r['new'] ) ) ) : $none ) . '</td><td class="sp-nf-y">' . $say . '</td></tr>';
		}
		return '<tr><td><input type="checkbox" class="sp-nf-t" value="' . esc_attr( $tick[0] ) . '"' . ( $tick[1] ? ' checked' : '' ) . '></td><td>' . $name . '</td><td>' . esc_html( self::KINDS[ $r['kind'] ] ) . '</td><td class="sp-nf-n">' . ( $r['from'] ? esc_html( self::text( $r['kind'], $r['from'] ) ) : $none ) . '</td><td class="sp-nf-n sp-nf-b">' . ( $r['to'] ? esc_html( self::text( $r['kind'], $r['to'] ) ) : $none ) . '</td><td class="sp-nf-y">' . $say . '</td></tr>';
	}

	private static function preview( array $list ) {
		$by = array_fill_keys( array( 'ready', 'shared', 'left', 'done' ), array() );
		foreach ( self::plan( $list['rows'] )[0] as $i => $r ) {
			$by[ isset( $by[ $r['state'] ] ) ? $r['state'] : 'left' ][ $i ] = $r;
		}
		$songs = count( array_unique( array_map( function ( $r ) { return $r['s']['serial']; }, $by['ready'] ) ) );
		$o     = '<h3>' . esc_html( $list['file'] ) . '</h3><p class="sp-nf-sum">' . esc_html( sprintf( /* translators: 1: changes, 2: songs */ __( '%1$d changes on %2$d songs are ready.', 'songpress' ), count( $by['ready'] ), $songs ) . ( $by['shared'] ? ' ' . sprintf( /* translators: %d: changes */ __( '%d need a look first.', 'songpress' ), count( $by['shared'] ) ) : '' ) . ( $by['left'] ? ' ' . sprintf( /* translators: %d: lines */ __( '%d no longer fit, so they are left out.', 'songpress' ), count( $by['left'] ) ) : '' ) . ( $by['done'] ? ' ' . sprintf( /* translators: %d: lines */ __( '%d are in SongPress already.', 'songpress' ), count( $by['done'] ) ) : '' ) ) . ' <b>' . esc_html__( 'Nothing has changed yet.', 'songpress' ) . '</b></p>';
		$head  = '<table class="spe-moneyt sp-cx-t sp-nf"><thead><tr><th>%s</th><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th>' . esc_html__( 'Number', 'songpress' ) . '</th><th>' . esc_html__( 'Now', 'songpress' ) . '</th><th>' . esc_html__( 'Becomes', 'songpress' ) . '</th><th>' . esc_html__( 'Why', 'songpress' ) . '</th></tr></thead><tbody>';
		if ( $by['ready'] || $by['shared'] ) {
			$o .= self::form( 'songpress_numfix_load', ' onsubmit="this.m.value=Array.prototype.map.call(this.querySelectorAll(\'.sp-nf-t:checked\'),function(x){return x.value}).join(\',\')"' ) . '<input type="hidden" name="key" value="' . esc_attr( $list['key'] ) . '"><input type="hidden" name="m" value="">';
			if ( $by['ready'] ) {
				$o .= sprintf( $head, '<input type="checkbox" checked title="' . esc_attr__( 'Tick all', 'songpress' ) . '" onclick="this.closest(\'table\').querySelectorAll(\'.sp-nf-t\').forEach(function(x){x.checked=this.checked}.bind(this))">' );
				foreach ( $by['ready'] as $i => $r ) {
					$o .= self::line( $r, array( (string) $i, true ) );
				}
				$o .= '</tbody></table>';
			}
			if ( $by['shared'] ) {
				$o .= '<h4>' . esc_html( sprintf( /* translators: %d: changes */ __( 'Look at these first (%d)', 'songpress' ), count( $by['shared'] ) ) ) . '</h4><p class="spe-help">' . esc_html__( 'Another song would have the same number. Tick one only if that is right.', 'songpress' ) . '</p>' . sprintf( $head, '' );
				foreach ( $by['shared'] as $i => $r ) {
					$o .= self::line( $r, array( $i . 's', false ) );
				}
				$o .= '</tbody></table>';
			}
			$o .= '<p><button class="spe-save" type="submit"' . self::ask( __( 'Make the ticked changes? A backup is taken first, and you can undo it.', 'songpress' ) ) . '>' . esc_html__( 'Make the ticked changes', 'songpress' ) . '</button></p></form>';
		}
		foreach ( array( 'left' => __( 'Left out (%d)', 'songpress' ), 'done' => __( 'In SongPress already (%d)', 'songpress' ) ) as $k => $title ) {
			if ( $by[ $k ] ) {
				$o .= '<details class="sp-nf-d"' . ( 'left' === $k ? ' open' : '' ) . '><summary>' . esc_html( sprintf( $title, count( $by[ $k ] ) ) ) . '</summary><table class="spe-moneyt sp-cx-t sp-nf"><tbody>' . implode( '', array_map( array( __CLASS__, 'line' ), $by[ $k ] ) ) . '</tbody></table></details>';
			}
		}
		return $o . self::form( 'songpress_numfix_close' ) . '<p><button class="spe-btn" type="submit">' . esc_html__( 'Close this list', 'songpress' ) . '</button></p></form>';
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$o = '<div class="songpress sp-app sp-editor sp-money spu"><div class="spe-top"><h2>' . esc_html__( 'Fix numbers', 'songpress' ) . '</h2></div>';
		foreach ( array( 'm_ok' => 'notice-success', 'm_err' => 'notice-error' ) as $k => $cls ) {
			$v  = sanitize_text_field( wp_unslash( $_GET[ $k ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '' !== $v ? '<div class="notice ' . $cls . '"><p>' . esc_html( $v ) . '</p></div>' : '';
		}
		$o .= '<p class="spe-help">' . esc_html__( 'Load a list of ISWC, ASCAP, MLC and CCLI numbers to put right. You see every change before it is made, a backup is taken first, and you can undo it. Versions follow their original.', 'songpress' ) . '</p>'
			. '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_numfix_read', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_numfix_read"><input type="file" name="file" accept=".csv,.tsv,.txt" required> <button class="spe-save" type="submit">' . esc_html__( 'Show the changes', 'songpress' ) . '</button></form>';
		$list = get_transient( self::KEEP . get_current_user_id() );
		if ( is_array( $list ) && ! empty( $list['rows'] ) ) {
			$o .= self::preview( $list );
		}
		$done = self::records();
		if ( $done ) {
			$o .= '<h3>' . esc_html__( 'Loaded', 'songpress' ) . '</h3><table class="spe-moneyt"><tbody>';
			foreach ( $done as $key => $r ) {
				$o .= '<tr><td>' . esc_html( $r['file'] ) . '</td><td>' . esc_html( date_i18n( 'M j, Y', (int) $r['at'] ) ) . '</td><td>' . esc_html( sprintf( /* translators: %d: changes */ _n( '%d change', '%d changes', (int) $r['lines'], 'songpress' ), (int) $r['lines'] ) ) . '</td><td class="r">' . ( empty( $r['undone'] ) ? self::form( 'songpress_numfix_undo' ) . '<input type="hidden" name="key" value="' . esc_attr( $key ) . '"><button class="spe-btn" type="submit"' . self::ask( __( 'Undo this load? The numbers go back to what they were. What you changed since stays.', 'songpress' ) ) . '>' . esc_html__( 'Undo', 'songpress' ) . '</button></form>' : esc_html__( 'Undone', 'songpress' ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		return $o . '</div>';
	}
}
