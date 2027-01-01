<?php
/**
 * Money > Old MLC money: the first catalog brought MLC money with it, dated before the first statement The MLC paid.
 * The statements pay for those plays too, so the same money is there twice. This screen lists it by song and takes it out on one press,
 * after a backup, with an undo. Nothing is taken out by itself.
 *
 * Both sides go together: people's lines and the songs' own MLC income of those quarters, or a later change to a song's writers would
 * work people's lines out again from the income. Only quarters before the first kept MLC statement, and only quarters that count as paid
 * in full, so earned and paid go down alike and what people are owed stays.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_EarlyMlc {

	const SOURCE = 'early_mlc'; // source_table of the undo records in legacy_rows
	const FIRST  = 40;          // songs shown before the rest are folded away
	const COLS   = array(
		'person_earnings' => array( 'person', 'person_key', 'work_title', 'song_id', 'quarter', 'src', 'amount' ),
		'earnings'        => array( 'song_id', 'quarter', 'src', 'amount' ),
	);

	public static function init() {
		add_action( 'admin_post_songpress_early_mlc_out', array( __CLASS__, 'handle_out' ) );
		add_action( 'admin_post_songpress_early_mlc_undo', array( __CLASS__, 'handle_undo' ) );
	}

	private static function t( $name ) {
		return Songpress_Install::table( $name );
	}

	/** The quarter of the first MLC statement kept here, or '' when none is: then nothing can be called early. */
	public static function first_statement() {
		global $wpdb;
		return (string) $wpdb->get_var( 'SELECT MIN(quarter) FROM ' . self::t( 'statement_lines' ) . " WHERE src = 'mlc' AND quarter <> ''" ); // phpcs:ignore WordPress.DB
	}

	/** Is this quarter's MLC money from before the first statement, and paid in full? */
	private static function early( $quarter, $first, $settled ) {
		return '' !== (string) $quarter && '' !== $first && strcmp( (string) $quarter, $first ) < 0 && strcmp( (string) $quarter, $settled ) <= 0;
	}

	/** The early lines themselves: table => rows with their id. */
	public static function rows() {
		global $wpdb;
		$first = self::first_statement();
		$out   = array();
		foreach ( self::COLS as $t => $cols ) {
			$out[ $t ] = '' === $first ? array() : array_map( 'get_object_vars', (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, ' . implode( ', ', $cols ) . ' FROM ' . self::t( $t ) . " WHERE src = 'mlc' AND quarter <> '' AND quarter < %s AND quarter <= %s ORDER BY id", $first, Songpress_Money::band_settled_through() ) ) ); // phpcs:ignore WordPress.DB
		}
		return $out;
	}

	private static function sum( array $rows ) {
		return (float) array_sum( array_map( 'floatval', array_column( $rows, 'amount' ) ) );
	}

	/** What the lines are, in a few letters: the press takes out what was shown, or nothing. */
	public static function key( array $rows ) {
		return md5( (string) wp_json_encode( array_map( function ( $l ) { return array_map( function ( $r ) { return implode( '|', $r ); }, $l ); }, $rows ) ) );
	}

	/**
	 * People's totals as they are and as they would be: array( before, after, by ), the first two as Songpress_Money::totals_of() gives them
	 * and by = person key => array( owed before, owed after ).
	 */
	public static function effect() {
		$first   = self::first_statement();
		$settled = Songpress_Money::band_settled_through();
		$grid    = Songpress_Money::person_grid();
		$left    = array_values( array_filter( $grid, function ( $r ) use ( $first, $settled ) { return 'mlc' !== $r->src || ! self::early( $r->quarter, $first, $settled ); } ) );
		$paid    = Songpress_Money::paid_by_person();
		$out     = array();
		$by      = array();
		foreach ( array( $grid, $left ) as $i => $rows ) {
			$earned = array();
			foreach ( $rows as $r ) {
				$earned[ $r->person_key ] = ( $earned[ $r->person_key ] ?? 0 ) + (float) $r->total;
			}
			if ( $i ) { // the settled quarters are paid for what was earned in them, so they are counted again; payments stay
				foreach ( Songpress_Money::settled_of( $grid, $settled ) as $k => $qs ) {
					$paid[ $k ] = ( $paid[ $k ] ?? 0 ) - array_sum( $qs );
				}
				$paid = Songpress_Money::with_settled_of( $paid, Songpress_Money::settled_of( $left, $settled ) );
			}
			$out[] = Songpress_Money::totals_of( $earned, $paid );
			foreach ( $earned + $paid as $k => $x ) {
				$by[ $k ][ $i ] = round( (float) ( $earned[ $k ] ?? 0 ) - (float) ( $paid[ $k ] ?? 0 ), 2 );
			}
		}
		$out[] = array_map( function ( $v ) { return array( $v[0] ?? 0.0, $v[1] ?? 0.0 ); }, $by );
		return $out;
	}

	/** The lines by song, most of people's money first: ->id, ->serial, ->title, ->shares, ->income, ->rows (quarter => array( shares, income )), ->people. */
	public static function songs( array $rows ) {
		global $wpdb;
		$names = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, serial, title FROM ' . self::t( 'songs' ) ) as $s ) { // phpcs:ignore WordPress.DB
			$names[ (int) $s->id ] = $s;
		}
		$out = array();
		foreach ( array( 'person_earnings', 'earnings' ) as $i => $t ) {
			foreach ( $rows[ $t ] as $r ) {
				$s = $names[ (int) $r['song_id'] ] ?? null;
				$k = $s ? 's' . $s->id : 't' . Songpress_Money::norm_title( $r['work_title'] ?? '' );
				if ( ! isset( $out[ $k ] ) ) {
					$out[ $k ] = (object) array( 'id' => $s ? (int) $s->id : 0, 'serial' => $s ? (string) $s->serial : '', 'title' => $s ? (string) $s->title : (string) ( $r['work_title'] ?? '' ), 'shares' => 0.0, 'income' => 0.0, 'rows' => array(), 'people' => array() );
				}
				$o   = $out[ $k ];
				$amt = (float) $r['amount'];
				$o->rows[ $r['quarter'] ]        = $o->rows[ $r['quarter'] ] ?? array( 0.0, 0.0 );
				$o->rows[ $r['quarter'] ][ $i ] += $amt;
				if ( $i ) {
					$o->income += $amt;
				} else {
					$o->shares                 += $amt;
					$o->people[ $r['person'] ] = ( $o->people[ $r['person'] ] ?? 0 ) + $amt;
				}
			}
		}
		foreach ( $out as $o ) {
			ksort( $o->rows );
			arsort( $o->people );
		}
		usort( $out, function ( $a, $b ) { return max( $b->shares, $b->income ) <=> max( $a->shares, $a->income ) ?: strcmp( $a->title, $b->title ); } );
		return $out;
	}

	/** Take out the lines that were shown, all or none. $key: what key() said of them. Returns array( shares, income, record ) or a WP_Error. */
	public static function take_out( $key ) {
		global $wpdb;
		$wpdb->query( 'BEGIN' );
		try {
			$rows = self::rows();
			if ( ! $rows['person_earnings'] && ! $rows['earnings'] ) {
				throw new \RuntimeException( __( 'there is no MLC money from before your first statement.', 'songpress' ) );
			}
			if ( self::key( $rows ) !== (string) $key ) {
				throw new \RuntimeException( __( 'the list has changed since you opened it. Look at it once more.', 'songpress' ) );
			}
			$rec = array( 'at' => time(), 'first' => self::first_statement(), 'rows' => array() );
			foreach ( $rows as $t => $list ) {
				foreach ( $list as $r ) {
					$rec['rows'][ $t ][] = array_values( array_slice( $r, 1 ) ); // without the id, in the order of COLS
				}
				foreach ( array_chunk( array_map( 'intval', array_column( $list, 'id' ) ), 500 ) as $ids ) {
					if ( count( $ids ) !== (int) $wpdb->query( 'DELETE FROM ' . self::t( $t ) . ' WHERE id IN (' . implode( ',', $ids ) . ')' ) ) { // phpcs:ignore WordPress.DB
						throw new \RuntimeException( __( 'a line could not be taken out.', 'songpress' ) );
					}
				}
			}
			$id = md5( wp_json_encode( $rec ) . uniqid( '', true ) );
			if ( false === $wpdb->insert( self::t( 'legacy_rows' ), array( 'source_table' => self::SOURCE, 'row_key' => $id, 'row_data' => wp_json_encode( $rec ), 'imported_at' => current_time( 'mysql', true ) ) ) ) {
				throw new \RuntimeException( __( 'the undo record could not be kept.', 'songpress' ) );
			}
			$sum = array( 'shares' => self::sum( $rows['person_earnings'] ), 'income' => self::sum( $rows['earnings'] ) );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'money', 'Took out MLC money from before the first statement', str_replace( '-', ' ', $rec['first'] ), array( 'shares' => Songpress_Money::money( $sum['shares'] ), 'income' => Songpress_Money::money( $sum['income'] ) ) );
			}
			$wpdb->query( 'COMMIT' );
			return $sum + array( 'record' => $id );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'songpress', __( 'Nothing was taken out:', 'songpress' ) . ' ' . $e->getMessage() );
		}
	}

	/** What was taken out, newest first: key => record. */
	public static function records() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT row_key, row_data FROM ' . self::t( 'legacy_rows' ) . ' WHERE source_table = %s ORDER BY id DESC', self::SOURCE ) ) as $r ) { // phpcs:ignore WordPress.DB
			$d = json_decode( (string) $r->row_data, true );
			if ( is_array( $d ) && isset( $d['rows'] ) ) {
				$out[ $r->row_key ] = $d;
			}
		}
		return $out;
	}

	/**
	 * Put the lines back. A quarter that holds MLC money or a statement again since is left as it is, or the money would be there twice.
	 * For a song that is gone people keep their lines, joined to no song, as SongPress does when a song is deleted. Returns array( left: quarters ).
	 */
	public static function undo( $key ) {
		global $wpdb;
		$r = self::records()[ $key ] ?? null;
		if ( ! $r || ! empty( $r['undone'] ) ) {
			return new WP_Error( 'songpress', __( 'That was undone already.', 'songpress' ) );
		}
		$wpdb->query( 'BEGIN' );
		try {
			$busy = array();
			foreach ( array( 'person_earnings', 'earnings', 'statement_lines' ) as $t ) {
				$busy += array_fill_keys( array_map( 'strval', (array) $wpdb->get_col( 'SELECT DISTINCT quarter FROM ' . self::t( $t ) . " WHERE src = 'mlc'" ) ), 1 ); // phpcs:ignore WordPress.DB
			}
			$here = array_fill_keys( array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . self::t( 'songs' ) ) ), 1 ); // phpcs:ignore WordPress.DB
			$left = array();
			foreach ( $r['rows'] as $t => $list ) {
				foreach ( $list as $v ) {
					$row = array_combine( self::COLS[ $t ], $v );
					if ( isset( $busy[ $row['quarter'] ] ) ) {
						$left[ $row['quarter'] ] = 1;
						continue;
					}
					if ( (int) $row['song_id'] && ! isset( $here[ (int) $row['song_id'] ] ) ) {
						if ( 'earnings' === $t ) {
							continue;
						}
						$row['song_id'] = 0;
					}
					if ( false === $wpdb->insert( self::t( $t ), $row ) ) {
						throw new \RuntimeException( __( 'a line could not be put back.', 'songpress' ) );
					}
				}
			}
			$r['undone'] = time();
			if ( false === $wpdb->update( self::t( 'legacy_rows' ), array( 'row_data' => wp_json_encode( $r ) ), array( 'source_table' => self::SOURCE, 'row_key' => $key ) ) ) {
				throw new \RuntimeException( __( 'the undo record could not be kept.', 'songpress' ) );
			}
			$left = array_keys( $left );
			sort( $left );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'money', 'Put back MLC money from before the first statement', str_replace( '-', ' ', (string) $r['first'] ), array( 'left' => implode( ', ', $left ) ) );
			}
			$wpdb->query( 'COMMIT' );
			return array( 'left' => $left );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'songpress', __( 'Nothing was put back:', 'songpress' ) . ' ' . $e->getMessage() );
		}
	}

	/* ---------- the screen ---------- */

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => 'early-mlc' ), $args ), Songpress_Editor::list_url() );
	}

	/** A line with the way here, for Money and the songs behind the difference: '' when there is nothing to take out or to put back. */
	public static function link() {
		$rows = self::rows();
		if ( $rows['person_earnings'] || $rows['earnings'] ) {
			return '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: money */ __( 'People have %s of MLC money from before your first MLC statement, from the old catalog.', 'songpress' ), Songpress_Money::money( self::sum( $rows['person_earnings'] ) ) ) ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'See it and take it out', 'songpress' ) . '</a></p>';
		}
		foreach ( self::records() as $r ) {
			if ( empty( $r['undone'] ) ) {
				return '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: date */ __( 'MLC money from before your first statement was taken out on %s.', 'songpress' ), date_i18n( 'M j, Y', (int) $r['at'] ) ) ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'See or undo', 'songpress' ) . '</a></p>';
			}
		}
		return '';
	}

	private static function allowed( $action ) {
		check_admin_referer( $action );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
	}

	private static function back( $ok, $err = '' ) {
		wp_safe_redirect( self::url( array_map( 'rawurlencode', array_filter( array( 'm_ok' => $ok, 'm_err' => $err ), 'strlen' ) ) ) );
		exit;
	}

	/** A backup, then the lines go. Without a backup nothing is taken out. Returns what take_out() does. */
	public static function out( $key ) {
		if ( '' === (string) Songpress_Backup::snapshot( 'before old MLC money was taken out' ) ) {
			return new WP_Error( 'songpress', __( 'The backup could not be made, so nothing was taken out. Check Settings > Health > Backups.', 'songpress' ) );
		}
		return self::take_out( $key );
	}

	public static function handle_out() {
		self::allowed( 'songpress_early_mlc_out' );
		$r = self::out( sanitize_key( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( is_wp_error( $r ) ) {
			self::back( '', $r->get_error_message() );
		}
		self::back( sprintf( /* translators: %s: money */ __( 'Took out %s of people\'s MLC money from before your first statement. Undo is at the bottom of this page.', 'songpress' ), Songpress_Money::money( $r['shares'] ) ) );
	}

	public static function handle_undo() {
		self::allowed( 'songpress_early_mlc_undo' );
		$r = self::undo( sanitize_key( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( is_wp_error( $r ) ) {
			self::back( '', $r->get_error_message() );
		}
		self::back( __( 'The old MLC money is back.', 'songpress' ) . ( $r['left'] ? ' ' . sprintf( /* translators: %s: quarters */ __( 'These quarters have other MLC money now, so they were left as they are: %s.', 'songpress' ), str_replace( '-', ' ', implode( ', ', $r['left'] ) ) ) : '' ) );
	}

	private static function form( $action, $key, $class, $button, $ask ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="key" value="' . esc_attr( $key ) . '"><button class="' . esc_attr( $class ) . '" type="submit" onclick="return confirm(' . esc_attr( wp_json_encode( $ask ) ) . ')">' . esc_html( $button ) . '</button></form>';
	}

	/** The figures before and after. */
	private static function figures( array $rows ) {
		global $wpdb;
		$m = array( 'Songpress_Money', 'money' );
		list( $was, $is, $by ) = self::effect();
		$all = array();
		foreach ( array_keys( self::COLS ) as $t ) {
			$all[ $t ] = (float) $wpdb->get_var( 'SELECT SUM(amount) FROM ' . self::t( $t ) . " WHERE src = 'mlc'" ); // phpcs:ignore WordPress.DB
		}
		$o = '<table class="spe-moneyt"><thead><tr><th></th><th class="r">' . esc_html__( 'Now', 'songpress' ) . '</th><th class="r">' . esc_html__( 'After', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( array(
			array( __( 'MLC: people\'s shares', 'songpress' ), $all['person_earnings'], $all['person_earnings'] - self::sum( $rows['person_earnings'] ) ),
			array( __( 'MLC: income on songs', 'songpress' ), $all['earnings'], $all['earnings'] - self::sum( $rows['earnings'] ) ),
			array( __( 'Earned by people, all income', 'songpress' ), $was['earned'], $is['earned'] ),
			array( __( 'Paid to people', 'songpress' ), $was['paid'], $is['paid'] ),
			array( __( 'Owed to people', 'songpress' ), $was['owed'], $is['owed'] ),
		) as $r ) {
			$o .= '<tr><td>' . esc_html( $r[0] ) . '</td><td class="r">' . esc_html( $m( $r[1] ) ) . '</td><td class="r"><b>' . esc_html( $m( $r[2] ) ) . '</b></td></tr>';
		}
		$off = max( array_merge( array( 0.0 ), array_map( function ( $v ) { return abs( $v[0] - $v[1] ); }, $by ) ) );
		return $o . '</tbody></table><p class="spe-help">' . esc_html( $off < 0.005 ? __( 'Nobody is owed more or less.', 'songpress' ) : sprintf( /* translators: %s: money */ __( 'What a person is owed moves by %s at most, from rounding each quarter to the cent.', 'songpress' ), $m( $off ) ) ) . '</p>';
	}

	private static function table( array $songs ) {
		$m = array( 'Songpress_Money', 'money' );
		$o = '<table class="spe-moneyt spsg-t"><thead><tr><th>' . esc_html__( 'Song', 'songpress' ) . '</th><th class="r">' . esc_html__( 'People\'s shares', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Income on the song', 'songpress' ) . '</th></tr></thead><tbody>';
		foreach ( $songs as $s ) {
			$t    = '' !== $s->title ? $s->title : __( '(no title)', 'songpress' );
			$qs   = array_map( function ( $q ) { return str_replace( '-', ' ', $q ); }, array_keys( $s->rows ) );
			$who  = array();
			foreach ( $s->people as $n => $a ) {
				$who[] = $n . ' ' . $m( $a );
			}
			$o .= '<tr><td>' . ( $s->id ? '<a href="' . esc_url( Songpress_Editor::edit_url( $s->id ) ) . '"><b>' . esc_html( $s->serial ) . '</b> ' . esc_html( $t ) . '</a>' : '<b>' . esc_html( $t ) . '</b>' )
				. '<small>' . esc_html( implode( ', ', $qs ) . ( $who ? ': ' . implode( ', ', $who ) : '' ) ) . '</small></td><td class="r">' . esc_html( $m( $s->shares ) ) . '</td><td class="r">' . esc_html( $m( $s->income ) ) . '</td></tr>';
		}
		return $o . '</tbody></table>';
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$m = array( 'Songpress_Money', 'money' );
		$o = '<div class="songpress sp-app sp-editor sp-money spsg"><div class="spe-top"><h2>' . esc_html__( 'Old MLC money', 'songpress' ) . '</h2></div>'
			. '<p><a href="' . esc_url( add_query_arg( 'sp_page', 'money', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Back to Money', 'songpress' ) . '</a></p>';
		foreach ( array( 'm_ok' => 'notice-success', 'm_err' => 'notice-error' ) as $k => $cls ) {
			$v  = sanitize_text_field( wp_unslash( $_GET[ $k ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '' !== $v ? '<div class="notice ' . $cls . '"><p>' . esc_html( $v ) . '</p></div>' : '';
		}
		$first = self::first_statement();
		$rows  = self::rows();
		if ( $rows['person_earnings'] || $rows['earnings'] ) {
			$songs = self::songs( $rows );
			$o    .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: quarter, 2: money, 3: number of songs */ _n( 'Your first MLC statement is in %1$s. The old catalog had MLC money from before that: %2$s in people\'s shares, on %3$d song. Your statements most likely pay for the same plays, so it is counted twice.', 'Your first MLC statement is in %1$s. The old catalog had MLC money from before that: %2$s in people\'s shares, on %3$d songs. Your statements most likely pay for the same plays, so it is counted twice.', count( $songs ), 'songpress' ), str_replace( '-', ' ', $first ), $m( self::sum( $rows['person_earnings'] ) ), count( $songs ) ) ) . ' <b>' . esc_html__( 'Nothing has changed yet.', 'songpress' ) . '</b></p>'
				. self::figures( $rows )
				. '<h3>' . esc_html__( 'The songs', 'songpress' ) . '</h3>' . self::table( array_slice( $songs, 0, self::FIRST ) );
			$rest = array_slice( $songs, self::FIRST );
			if ( $rest ) {
				$o .= '<details class="spe-moneyd"><summary>' . esc_html( sprintf( /* translators: 1: number of songs, 2: money */ _n( '%1$d more song, %2$s', '%1$d more songs, %2$s together', count( $rest ), 'songpress' ), count( $rest ), $m( array_sum( array_column( $rest, 'shares' ) ) ) ) ) . '</summary>' . self::table( $rest ) . '</details>';
			}
			$o .= '<p class="spe-help">' . esc_html__( 'A backup is made first, and you can undo it here. Statements, performer shares, other income and later quarters stay as they are.', 'songpress' ) . '</p>'
				. self::form( 'songpress_early_mlc_out', self::key( $rows ), 'spe-save', __( 'Take it out', 'songpress' ), __( 'Take out the MLC money on this list? A backup is made first, and you can undo it.', 'songpress' ) );
		} else {
			$o .= '<p class="spe-help">' . esc_html( '' === $first ? __( 'No MLC statement is loaded, so there is nothing to compare with.', 'songpress' ) : sprintf( /* translators: %s: quarter */ __( 'There is no MLC money from before your first MLC statement, in %s.', 'songpress' ), str_replace( '-', ' ', $first ) ) ) . '</p>';
		}
		$done = self::records();
		if ( $done ) {
			$o .= '<h3>' . esc_html__( 'Taken out', 'songpress' ) . '</h3><table class="spe-moneyt"><tbody>';
			foreach ( $done as $key => $r ) {
				$at = array_search( 'amount', self::COLS['person_earnings'], true );
				$o .= '<tr><td>' . esc_html( date_i18n( 'M j, Y', (int) $r['at'] ) ) . '</td><td class="r">' . esc_html( $m( array_sum( array_map( 'floatval', array_column( $r['rows']['person_earnings'] ?? array(), $at ) ) ) ) ) . '</td><td class="r">' . ( empty( $r['undone'] ) ? self::form( 'songpress_early_mlc_undo', $key, 'spe-btn', __( 'Undo', 'songpress' ), __( 'Put the old MLC money back?', 'songpress' ) ) : esc_html__( 'Undone', 'songpress' ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		return $o . '</div>';
	}
}
