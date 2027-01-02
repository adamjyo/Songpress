<?php
/**
 * Statement files that were sent to SongPress and could not be read. They used to be one row in a long list, so nobody
 * saw that their money was missing. The list is shown at the top of Reconcile, Money and Upload / Download until each
 * file is read or the person dismisses it.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Unread {

	const OPT = 'songpress_unread';

	public static function init() {
		add_action( 'admin_post_songpress_unread_dismiss', array( __CLASS__, 'handle_dismiss' ) );
	}

	/** The files still unread: rows of file, why, when (UTC). */
	public static function all() {
		$l = get_option( self::OPT );
		if ( is_array( $l ) ) {
			return get_option( self::CCLI ) ? $l : self::ccli( $l );
		}
		$l  = array(); // the first time: what the last folder load could not read, before there was a warning
		$fr = get_option( 'songpress_rc_folder_report' );
		foreach ( is_array( $fr ) ? (array) ( $fr['files'] ?? array() ) : array() as $f ) {
			$none = isset( $f[2] ) && 0 === strpos( (string) $f[2], __( 'no statement lines found', 'songpress' ) );
			if ( isset( $f[0], $f[1], $f[2] ) && ( '' === $f[1] || $none || ! empty( $f[3] ) ) && '' === Songpress_Ccli_Statement::not_needed( $f[0] ) ) {
				$l[] = array( (string) $f[0], (string) $f[2], (string) ( $fr['at'] ?? '' ) );
			}
		}
		return self::ccli( $l );
	}

	const CCLI = 'songpress_unread_ccli';

	/**
	 * Once: a list from before SongPress knew CCLI's CSV files and the manifests' real names. They leave the list, except a
	 * CSV whose statement is not loaded from its PDF either: that one can be read now, and its row says so.
	 */
	private static function ccli( array $l ) {
		global $wpdb;
		$have = array();
		foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT file_name FROM ' . Songpress_Install::table( 'statement_lines' ) . " WHERE src LIKE 'ccli%'" ) as $f ) { // phpcs:ignore WordPress.DB
			$have[] = implode( ' ', Songpress_Ccli_Statement::in_name( $f ) );
		}
		$out = array();
		foreach ( $l as $r ) {
			$n = preg_match( '/\.csv$/i', $r[0] ) ? implode( ' ', Songpress_Ccli_Statement::in_name( $r[0] ) ) : '';
			if ( '' !== Songpress_Ccli_Statement::not_needed( $r[0] ) || ( '' !== $n && in_array( $n, $have, true ) ) ) {
				continue;
			}
			$r[1]  = '' !== $n ? __( 'SongPress can read this file now: load it again, or press Read the kept files in Settings > Tools > Reconcile', 'songpress' ) : $r[1];
			$out[] = $r;
		}
		foreach ( Songpress_Statements::kept_files() as $f ) { // copies of these CSVs hold the owner's home address, which nothing needs
			$t = preg_match( '/\.(csv|txt)$/i', $f['path'] ) ? (string) file_get_contents( $f['path'] ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( Songpress_Ccli_Statement::is_csv( $t ) ) {
				file_put_contents( $f['path'], Songpress_Ccli_Statement::without_address( $t ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		update_option( self::OPT, $out, false );
		update_option( self::CCLI, 1, false );
		return $out;
	}

	/** A file's place, written one way: kept copies and browsers clean names differently. */
	private static function key( $file ) {
		return '/' . implode( '/', array_map( function ( $p ) { return strtolower( sanitize_file_name( $p ) ); }, explode( '/', str_replace( '\\', '/', (string) $file ) ) ) );
	}

	/**
	 * What came of some files. $rows: file, taken as, result, and 1 when it could not be read. A file that was read leaves
	 * the list, also when it came from another folder; when that could be more than one listed file, they all stay.
	 */
	public static function note( array $rows ) {
		$list = self::all();
		$was  = $list;
		foreach ( $rows as $r ) {
			$k   = self::key( $r[0] );
			$hit = array();
			foreach ( $list as $i => $l ) {
				$lk = self::key( $l[0] );
				if ( $lk === $k ) {
					$hit = array( $i );
					break;
				}
				if ( substr( $lk, -strlen( $k ) ) === $k || substr( $k, -strlen( $lk ) ) === $lk ) {
					$hit[] = $i;
				}
			}
			if ( 1 === count( $hit ) ) {
				unset( $list[ $hit[0] ] );
			}
			if ( ! empty( $r[3] ) ) {
				$list[] = array( (string) $r[0], (string) $r[2], gmdate( 'Y-m-d H:i:s' ) );
			}
		}
		$list = array_values( $list );
		if ( $list !== $was ) {
			update_option( self::OPT, $list, false );
		}
	}

	/**
	 * One file of a single load that gave no lines: adds its row, keeps a copy for a later version unless it is a file
	 * SongPress knows and doesn't need, and returns the sentence for the result.
	 */
	public static function skipped( array &$rows, $src, $name, $path, $got ) {
		$why = is_string( $got ) ? $got : ( Songpress_Uploads::$fine ? __( 'no songs were paid on this statement', 'songpress' ) : __( 'no statement lines found', 'songpress' ) );
		if ( ! Songpress_Uploads::$fine ) {
			Songpress_Statements::keep_file( in_array( $src, Songpress_Statements::ADD, true ) ? $src : Songpress_Statements::UNKNOWN, $name, $path );
		}
		$rows[] = array( $name, $src, $why, Songpress_Uploads::$fine ? 0 : 1 );
		return $name . ': ' . $why;
	}

	public static function handle_dismiss() {
		check_admin_referer( 'songpress_unread_dismiss' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		update_option( self::OPT, array(), false );
		$page = isset( $_POST['sp_back'] ) ? sanitize_key( wp_unslash( $_POST['sp_back'] ) ) : '';
		$ret  = isset( $_POST['sp_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sp_return'] ) ), '' ) : '';
		wp_safe_redirect( add_query_arg( 'sp_page', in_array( $page, array( 'money', 'uploads' ), true ) ? $page : 'reconcile', '' !== $ret ? $ret : Songpress_Editor::list_url() ) );
		exit;
	}

	/** The warning, or ''. $page: the screen it stands on. */
	public static function html( $page ) {
		$l = Songpress_Caps::can( 'money' ) ? self::all() : array();
		if ( ! $l ) {
			return '';
		}
		$n    = count( $l );
		$item = function ( $f ) { return '<li><b>' . esc_html( basename( str_replace( '\\', '/', $f[0] ) ) ) . '</b>: ' . esc_html( $f[1] ) . '</li>'; };
		$l    = array_reverse( $l ); // newest first
		$o    = '<div class="spe-note bad sp-unread" role="alert"><p><strong>' . esc_html( sprintf( /* translators: %d: files */ _n( '%d statement file was not read.', '%d statement files were not read.', $n, 'songpress' ), $n ) ) . '</strong> '
			. esc_html__( 'Money on a file that was not read is missing from your totals.', 'songpress' ) . '</p><ul>' . implode( '', array_map( $item, array_slice( $l, 0, 5 ) ) ) . '</ul>';
		if ( $n > 5 ) {
			$o .= '<details><summary>' . esc_html( sprintf( /* translators: %d: files */ _n( '%d more', '%d more', $n - 5, 'songpress' ), $n - 5 ) ) . '</summary><ul>' . implode( '', array_map( $item, array_slice( $l, 5 ) ) ) . '</ul></details>';
		}
		$o .= Songpress_Money::form_open( 'songpress_unread_dismiss' ) . '<input type="hidden" name="sp_back" value="' . esc_attr( $page ) . '"><p>'
			. ( 'reconcile' === $page ? '' : '<a class="spe-btn" href="' . esc_url( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Open Reconcile', 'songpress' ) . '</a> ' )
			. '<button class="spe-btn" type="submit">' . esc_html__( 'Dismiss this warning', 'songpress' ) . '</button></p></form>';
		return $o . '</div>';
	}
}
