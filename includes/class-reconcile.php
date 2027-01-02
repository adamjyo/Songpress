<?php
/**
 * Settings > Tools > Reconcile (Adam, 2026-12-15): reload every statement, then check the whole catalog in one go.
 * Step 1 loads statements (several files at once, through the same loader as Upload / Download). Step 2 runs every
 * money check on the whole database: DistroKid lines to the work holding their ISRC, ISRCs learned by versions,
 * songwriter money for another song's title to Misc income, leftover versions merged into their release, then the
 * ISRC check again. A backup is taken first. The page then lists what is left for a person.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Reconcile {

	const LAST = 'songpress_reconcile_last';

	public static function init() {
		add_action( 'admin_post_songpress_reconcile', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_songpress_rebuild', array( __CLASS__, 'handle_rebuild' ) );
		add_action( 'admin_post_songpress_ascap_works', array( __CLASS__, 'handle_ascap_works' ) );
		add_action( 'admin_post_songpress_mlc_works', array( __CLASS__, 'handle_mlc_works' ) );
		add_action( 'admin_post_songpress_ccli_works', array( __CLASS__, 'handle_ccli_works' ) );
	}

	/** Run every check. Returns what each one did. */
	public static function run() {
		$r = array( 'at' => gmdate( 'Y-m-d H:i:s' ) );
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before reconcile' );
		}
		$a              = Songpress_Isrc::fix_all();
		$r['moved']     = (int) ( $a['moved_lines'] ?? 0 );
		$r['moved_amt'] = (float) ( $a['moved_amount'] ?? 0 );
		$r['learned']   = count( (array) ( $a['learned'] ?? array() ) );
		$r['misc']      = (float) Songpress_Isrc::misc_out();
		$r['merged']    = (int) Songpress_Songs::merge_leftovers();
		if ( $r['merged'] > 0 ) { // merged versions can change who holds an ISRC
			$b              = Songpress_Isrc::fix_all();
			$r['moved']    += (int) ( $b['moved_lines'] ?? 0 );
			$r['moved_amt'] += (float) ( $b['moved_amount'] ?? 0 );
			$r['learned']  += count( (array) ( $b['learned'] ?? array() ) );
		}
		update_option( self::LAST, $r, false );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'money', 'Reconcile', '', array( 'lines moved' => $r['moved'], 'ISRCs added' => $r['learned'], 'to Misc' => round( $r['misc'], 2 ), 'versions merged' => $r['merged'] ) );
		}
		return $r;
	}

	public static function handle() {
		check_admin_referer( 'songpress_reconcile' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_raise_memory_limit( 'admin' );
		self::run();
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'reconcile', 'rc_done' => 1 ), Songpress_Editor::list_url() ) . '#sp-rc-result' );
		exit;
	}

	/** Rebuild the money from every stored statement line, then reconcile. Backup first. */
	public static function handle_rebuild() {
		check_admin_referer( 'songpress_rebuild' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_raise_memory_limit( 'admin' );
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before rebuilding money from stored statements' );
		}
		$r = Songpress_Statements::rebuild();
		update_option( 'songpress_rebuild_last', array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'by' => $r ), false );
		self::run();
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'reconcile', 'rc_done' => 1 ), Songpress_Editor::list_url() ) . '#sp-rc-result' );
		exit;
	}

	/** What each source holds now: quarters, first and last, total. */
	private static function loaded() {
		global $wpdb;
		$e   = Songpress_Install::table( 'earnings' );
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT src, COUNT(DISTINCT quarter) AS n, MIN(quarter) AS lo, MAX(quarter) AS hi, SUM(amount) AS a FROM {$e} GROUP BY src" ) as $x ) { // phpcs:ignore WordPress.DB
			$out[ $x->src ] = $x;
		}
		return $out;
	}

	const ASCAP_REPORT = 'songpress_ascap_iswc';

	/** Columns of an ASCAP works list (Member Access > Works, exported as CSV). */
	const WORK_COLS = array(
		'title' => array( 'work_title', 'title', 'song_title', 'work_name', 'primary_title' ),
		'iswc'  => array( 'iswc', 'iswc_number', 'iswc_code', 'iswc_no' ),
		'id'    => array( 'ascap_work_id', 'work_id', 'ascap_id', 'work_number', 'ascap_work_number' ),
	);

	private static function pick( array $r, array $names ) {
		foreach ( $names as $n ) {
			if ( isset( $r[ $n ] ) && '' !== trim( (string) $r[ $n ] ) ) {
				return trim( (string) $r[ $n ] );
			}
		}
		return '';
	}

	/** An ASCAP works list as lines: title, ISWC, ASCAP work ID, and every column. */
	public static function ascap_rows( $text ) {
		$out = array();
		foreach ( Songpress_Uploads::table( $text ) as $i => $r ) {
			$title = self::pick( $r, self::WORK_COLS['title'] );
			if ( '' === $title ) {
				continue;
			}
			$out[] = array( 'title' => $title, 'iswc' => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', self::pick( $r, self::WORK_COLS['iswc'] ) ) ), 'code' => self::pick( $r, self::WORK_COLS['id'] ), 'isrc' => '', 'amount' => 0, 'quarter' => 'works', 'month' => '', 'store' => '', 'units' => 0, 'raw' => $r, 'line' => $i + 1 );
		}
		return $out;
	}

	/**
	 * ASCAP's works list decides each work's ISWC (Adam, 2026-12-15). A work is found by its ASCAP work ID, else by
	 * title or Other title. Its ISWC is set where it has none and replaced where it differs (on every version that holds
	 * one); a missing ASCAP work ID is filled too. Titles that match no work, or ASCAP works that share a title but not
	 * an ISWC, are listed for a person. Returns and stores the report.
	 */
	public static function apply_ascap( array $rows ) {
		global $wpdb;
		$it  = Songpress_Install::table( 'identifiers' );
		$t   = Songpress_Install::table( 'songs' );
		$gain = array(); // works that gained a number
		$rep = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'works' => count( $rows ), 'set' => array(), 'changed' => array(), 'same' => 0, 'no_iswc' => 0, 'unmatched' => array(), 'unsure' => array() );
		$byid = array();
		foreach ( (array) $wpdb->get_results( "SELECT i.value, s.family_id FROM {$it} i JOIN {$t} s ON s.id = i.song_id WHERE i.kind = 'ascap' AND TRIM(i.value) <> ''" ) as $r ) { // phpcs:ignore WordPress.DB
			$byid[ trim( $r->value ) ] = (int) $r->family_id;
		}
		list( , $tit ) = Songpress_Money::lookups();
		$isw_by_title = array();
		foreach ( $rows as $r ) {
			if ( '' !== $r['iswc'] ) {
				$isw_by_title[ Songpress_Money::norm_title( $r['title'] ) ][ $r['iswc'] ] = 1;
			}
		}
		$done = array();
		foreach ( $rows as $r ) {
			$nt = Songpress_Money::norm_title( $r['title'] );
			$f  = ( '' !== $r['code'] && isset( $byid[ $r['code'] ] ) ) ? $byid[ $r['code'] ] : 0;
			if ( ! $f ) {
				if ( count( $isw_by_title[ $nt ] ?? array() ) > 1 ) { // ASCAP has two works with this title: a person must say which is ours
					$rep['unsure'][] = array( $r['title'], self::iswc_fmt( $r['iswc'] ), $r['code'] );
					continue;
				}
				$sid = (int) ( $tit[ $nt ] ?? 0 );
				$s   = $sid ? Songpress_Songs::get( $sid ) : null;
				$f   = $s ? (int) $s->family_id : 0;
			}
			if ( ! $f ) {
				$rep['unmatched'][] = array( $r['title'], self::iswc_fmt( $r['iswc'] ), $r['code'] );
				continue;
			}
			if ( isset( $done[ $f ] ) ) {
				continue;
			}
			$done[ $f ] = 1;
			$ids        = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d ORDER BY version_no", $f ) ) ); // phpcs:ignore WordPress.DB
			$root       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no = 0", $f ) ); // phpcs:ignore WordPress.DB
			$root       = $root ? $root : ( $ids[0] ?? 0 );
			$name       = ( $s0 = Songpress_Songs::get( $root ) ) ? preg_replace( '/-\d+$/', '', (string) $s0->serial ) . ' ' . $s0->title : $r['title'];
			$in         = implode( ',', $ids ? $ids : array( 0 ) );
			if ( '' !== $r['code'] && ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$it} WHERE kind = 'ascap' AND song_id IN ({$in})" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->insert( $it, array( 'song_id' => $root, 'kind' => 'ascap', 'value' => substr( $r['code'], 0, 64 ) ) );
				$gain[] = $root;
			}
			if ( '' === $r['iswc'] ) {
				++$rep['no_iswc'];
				continue;
			}
			$have = (array) $wpdb->get_results( "SELECT id, song_id, value FROM {$it} WHERE kind = 'iswc' AND song_id IN ({$in})" ); // phpcs:ignore WordPress.DB
			if ( ! $have ) {
				$wpdb->insert( $it, array( 'song_id' => $root, 'kind' => 'iswc', 'value' => self::iswc_fmt( $r['iswc'] ) ) );
				Songpress_History::log( $root, 'codes', array( 'after' => 'iswc ' . self::iswc_fmt( $r['iswc'] ) . ' (from ASCAP)' ) );
				$rep['set'][] = array( $name, self::iswc_fmt( $r['iswc'] ) );
				continue;
			}
			$old = array();
			foreach ( $have as $h ) {
				if ( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $h->value ) ) !== $r['iswc'] ) {
					$old[] = $h->value;
					$wpdb->update( $it, array( 'value' => self::iswc_fmt( $r['iswc'] ) ), array( 'id' => (int) $h->id ) );
					Songpress_History::log( (int) $h->song_id, 'codes', array( 'after' => 'iswc ' . self::iswc_fmt( $r['iswc'] ) . ' (from ASCAP, was ' . $h->value . ')' ) );
				}
			}
			if ( $old ) {
				$rep['changed'][] = array( $name, implode( ', ', array_unique( $old ) ), self::iswc_fmt( $r['iswc'] ) );
			} else {
				++$rep['same'];
			}
		}
		Songpress_MoneyFollows::added( $gain );
		update_option( self::ASCAP_REPORT, $rep, false );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'ISWCs from ASCAP', '', array( 'set' => count( $rep['set'] ), 'corrected' => count( $rep['changed'] ), 'not found' => count( $rep['unmatched'] ) ) );
		}
		return $rep;
	}

	public static function handle_ascap_works() {
		check_admin_referer( 'songpress_ascap_works' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$fin  = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps = isset( $fin['tmp_name'] ) ? (array) $fin['tmp_name'] : array();
		$nms  = isset( $fin['name'] ) ? (array) $fin['name'] : array();
		$rows = array();
		foreach ( $tmps as $i => $tmp ) {
			if ( '' === (string) $tmp || ! is_uploaded_file( $tmp ) ) {
				continue;
			}
			$name = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			Songpress_Statements::keep_file( 'ascap_works', $name, $tmp );
			foreach ( self::ascap_rows( (string) file_get_contents( $tmp ) ) as $r ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$r['file'] = $name;
				$rows[]    = $r;
			}
		}
		$back = add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() );
		if ( ! $rows ) {
			wp_safe_redirect( add_query_arg( 'm_err', rawurlencode( __( 'No works were found. The file needs a work title column, and an ISWC column.', 'songpress' ) ), $back ) . '#sp-ascap' );
			exit;
		}
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before ISWCs from ASCAP' );
		}
		Songpress_Statements::keep( 'ascap_works', $rows );
		$r = self::apply_ascap( $rows );
		wp_safe_redirect( add_query_arg( 'm_ok', rawurlencode( sprintf( /* translators: 1: works, 2: set, 3: corrected, 4: not found */ __( 'Read %1$d ASCAP works: %2$d ISWCs added, %3$d corrected, %4$d works not found in SongPress.', 'songpress' ), $r['works'], count( $r['set'] ), count( $r['changed'] ), count( $r['unmatched'] ) ) ), $back ) . '#sp-ascap' );
		exit;
	}

	private static function ascap_html() {
		$o  = '<h3 id="sp-ascap">' . esc_html__( '3. ISWCs from your ASCAP works list', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'In ASCAP Member Access, open Works and export the list (CSV). ASCAP\'s ISWC is taken as the right one: works without an ISWC get it, works with a different one are corrected (on every version), and the ASCAP work ID is filled where missing. A backup is taken first. The MLC list below then compares against these ISWCs.', 'songpress' ) . '</p>';
		$o .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_ascap_works', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_ascap_works"><input type="file" name="file[]" multiple accept=".csv,.tsv,.txt" required> <button class="spe-save" type="submit">' . esc_html__( 'Load ASCAP works', 'songpress' ) . '</button></form>';
		$r = get_option( self::ASCAP_REPORT );
		if ( ! is_array( $r ) ) {
			return $o;
		}
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: time, 2: works, 3: set, 4: corrected, 5: same, 6: without ISWC */ __( 'Last load %1$s UTC: %2$d ASCAP works. %3$d ISWCs added, %4$d corrected, %5$d already right, %6$d have no ISWC at ASCAP yet.', 'songpress' ), $r['at'], $r['works'], count( $r['set'] ), count( $r['changed'] ), $r['same'], $r['no_iswc'] ) ) . '</p>';
		$list = function ( $head, $rows, $cols ) {
			if ( ! $rows ) {
				return '';
			}
			$h = '<details class="spe-moneyd"><summary><b>' . esc_html( $head ) . '</b> ' . count( $rows ) . '</summary><table class="spe-moneyt"><thead><tr>';
			foreach ( $cols as $c ) {
				$h .= '<th>' . esc_html( $c ) . '</th>';
			}
			$h .= '</tr></thead><tbody>';
			foreach ( $rows as $x ) {
				$h .= '<tr><td>' . implode( '</td><td>', array_map( 'esc_html', array_map( 'strval', $x ) ) ) . '</td></tr>';
			}
			return $h . '</tbody></table></details>';
		};
		$o .= $list( __( 'Corrected', 'songpress' ), $r['changed'], array( __( 'Work', 'songpress' ), __( 'Was', 'songpress' ), __( 'Now (ASCAP)', 'songpress' ) ) );
		$o .= $list( __( 'Added', 'songpress' ), $r['set'], array( __( 'Work', 'songpress' ), 'ISWC' ) );
		$o .= $list( __( 'ASCAP works not found in SongPress (add the title under Other titles, or the ASCAP work ID on the work, then load again)', 'songpress' ), $r['unmatched'], array( __( 'ASCAP title', 'songpress' ), 'ISWC', __( 'ASCAP work ID', 'songpress' ) ) );
		$o .= $list( __( 'ASCAP has more than one work with this title (put the right ASCAP work ID on your work, then load again)', 'songpress' ), $r['unsure'], array( __( 'ASCAP title', 'songpress' ), 'ISWC', __( 'ASCAP work ID', 'songpress' ) ) );
		return $o;
	}

	/** Columns of The MLC's works (catalog) export. */
	const MLC_COLS = array(
		'title' => array( 'primary_title', 'song_title', 'work_title', 'title', 'song_name', 'work_name' ),
		'code'  => array( 'mlc_song_code', 'song_code', 'mlc_code', 'mlc_work_code', 'work_code', 'song_id' ),
		'iswc'  => array( 'iswc', 'iswc_number', 'iswc_code' ),
		'isrc'  => array( 'isrc', 'isrcs', 'recording_isrc' ),
	);

	/** The MLC works list as lines (no money): song code, title, ISWC, ISRCs, every column. */
	public static function mlc_rows( $text ) {
		$out = array();
		foreach ( Songpress_Uploads::table( $text ) as $i => $r ) {
			$code = strtoupper( self::pick( $r, self::MLC_COLS['code'] ) );
			if ( '' === $code ) {
				continue;
			}
			$isrcs = array_filter( array_map( function ( $x ) { return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $x ) ); }, preg_split( '/[,;|\s]+/', self::pick( $r, self::MLC_COLS['isrc'] ) ) ) );
			$base  = array( 'title' => self::pick( $r, self::MLC_COLS['title'] ), 'iswc' => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', self::pick( $r, self::MLC_COLS['iswc'] ) ) ), 'code' => $code, 'amount' => 0, 'quarter' => 'works', 'month' => '', 'store' => '', 'units' => 0, 'raw' => $r, 'line' => $i + 1 );
			foreach ( $isrcs ? array_values( $isrcs ) : array( '' ) as $n => $isrc ) {
				$out[] = $base + array( 'isrc' => $isrc );
				$base['raw'] = array( 'same_row_as_line' => $i + 1 ); // the row is kept once, with its first ISRC
			}
		}
		return $out;
	}

	public static function handle_mlc_works() {
		check_admin_referer( 'songpress_mlc_works' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$fin  = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps = isset( $fin['tmp_name'] ) ? (array) $fin['tmp_name'] : array();
		$nms  = isset( $fin['name'] ) ? (array) $fin['name'] : array();
		$rows = array();
		foreach ( $tmps as $i => $tmp ) {
			if ( '' === (string) $tmp || ! is_uploaded_file( $tmp ) ) {
				continue;
			}
			$name = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			Songpress_Statements::keep_file( 'mlc_works', $name, $tmp );
			foreach ( self::mlc_rows( (string) file_get_contents( $tmp ) ) as $r ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$r['file'] = $name;
				$rows[]    = $r;
			}
		}
		$back = add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() );
		if ( ! $rows ) {
			wp_safe_redirect( add_query_arg( 'm_err', rawurlencode( __( 'No works were found. The file needs an MLC song code column.', 'songpress' ) ), $back ) . '#sp-mlc' );
			exit;
		}
		Songpress_Statements::keep( 'mlc_works', $rows );
		self::keep_mlc( $rows );
		$codes = count( array_unique( array_column( $rows, 'code' ) ) );
		$m     = self::mlc_issues();
		wp_safe_redirect( add_query_arg( 'm_ok', rawurlencode( sprintf( /* translators: 1: codes, 2: groups, 3: fixes */ __( 'Read %1$d MLC works. %2$d songs are at The MLC more than once, %3$d codes need their ISWC fixed.', 'songpress' ), $codes, count( $m['merge'] ), self::mlc_fixes( $m ) ) ), $back ) . '#sp-mlc' );
		exit;
	}

	const CCLI_REPORT = 'songpress_ccli_works';

	const CCLI_COLS = array(
		'title' => array( 'song_title', 'title', 'song', 'song_name', 'work_title' ),
		'id'    => array( 'ccli_song_number', 'song_number', 'ccli_song', 'ccli_number', 'ccli', 'song_no', 'song_id', 'ccli_song_id' ),
	);

	/** A CCLI works (song) list as lines: title, CCLI song number, every column. */
	public static function ccli_rows( $text ) {
		$out = array();
		foreach ( Songpress_Uploads::table( $text ) as $i => $r ) {
			$title = self::pick( $r, self::CCLI_COLS['title'] );
			$id    = preg_replace( '/\D/', '', self::pick( $r, self::CCLI_COLS['id'] ) );
			if ( '' === $title || '' === $id ) {
				continue;
			}
			$out[] = array( 'title' => $title, 'code' => $id, 'iswc' => '', 'isrc' => '', 'amount' => 0, 'quarter' => 'works', 'month' => '', 'store' => '', 'units' => 0, 'raw' => $r, 'line' => $i + 1 );
		}
		return $out;
	}

	/**
	 * CCLI's song list decides each work's CCLI song number (Adam, 2026-12-15). A work is found by its CCLI number, else
	 * by title or Other title. A missing number is set, a different one corrected (on every version that holds one).
	 * Titles CCLI lists under more than one number, and titles not in SongPress, are listed. Returns and stores the report.
	 */
	public static function apply_ccli( array $rows ) {
		global $wpdb;
		$it  = Songpress_Install::table( 'identifiers' );
		$t   = Songpress_Install::table( 'songs' );
		$gain = array(); // works that gained a number
		$rep = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'works' => count( $rows ), 'set' => array(), 'changed' => array(), 'same' => 0, 'unmatched' => array(), 'unsure' => array() );
		$byid = array();
		foreach ( (array) $wpdb->get_results( "SELECT i.value, s.family_id FROM {$it} i JOIN {$t} s ON s.id = i.song_id WHERE i.kind = 'ccli' AND TRIM(i.value) <> ''" ) as $r ) { // phpcs:ignore WordPress.DB
			$byid[ preg_replace( '/\D/', '', $r->value ) ] = (int) $r->family_id;
		}
		list( , $tit ) = Songpress_Money::lookups();
		$ids_by_title = array();
		foreach ( $rows as $r ) {
			$ids_by_title[ Songpress_Money::norm_title( $r['title'] ) ][ $r['code'] ] = 1;
		}
		$done = array();
		foreach ( $rows as $r ) {
			if ( isset( $byid[ $r['code'] ] ) ) {
				if ( ! isset( $done[ $byid[ $r['code'] ] ] ) ) {
					$done[ $byid[ $r['code'] ] ] = 1;
					++$rep['same'];
				}
				continue;
			}
			$nt = Songpress_Money::norm_title( $r['title'] );
			if ( count( $ids_by_title[ $nt ] ) > 1 ) {
				$rep['unsure'][] = array( $r['title'], $r['code'] );
				continue;
			}
			$sid = (int) ( $tit[ $nt ] ?? 0 );
			$s   = $sid ? Songpress_Songs::get( $sid ) : null;
			$f   = $s ? (int) $s->family_id : 0;
			if ( ! $f ) {
				$rep['unmatched'][] = array( $r['title'], $r['code'] );
				continue;
			}
			if ( isset( $done[ $f ] ) ) {
				continue;
			}
			$done[ $f ] = 1;
			$ids        = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d ORDER BY version_no", $f ) ) ); // phpcs:ignore WordPress.DB
			$root       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no = 0", $f ) ); // phpcs:ignore WordPress.DB
			$root       = $root ? $root : ( $ids[0] ?? 0 );
			$s0         = Songpress_Songs::get( $root );
			$name       = $s0 ? preg_replace( '/-\d+$/', '', (string) $s0->serial ) . ' ' . $s0->title : $r['title'];
			$in         = implode( ',', $ids ? $ids : array( 0 ) );
			$have       = (array) $wpdb->get_results( "SELECT id, song_id, value FROM {$it} WHERE kind = 'ccli' AND song_id IN ({$in})" ); // phpcs:ignore WordPress.DB
			if ( ! $have ) {
				$wpdb->insert( $it, array( 'song_id' => $root, 'kind' => 'ccli', 'value' => $r['code'] ) );
				$gain[] = $root;
				Songpress_History::log( $root, 'codes', array( 'after' => 'ccli ' . $r['code'] . ' (from CCLI)' ) );
				$rep['set'][] = array( $name, $r['code'] );
				continue;
			}
			$old = array();
			foreach ( $have as $h ) {
				$old[]  = $h->value;
				$gain[] = (int) $h->song_id;
				$wpdb->update( $it, array( 'value' => $r['code'] ), array( 'id' => (int) $h->id ) );
				Songpress_History::log( (int) $h->song_id, 'codes', array( 'after' => 'ccli ' . $r['code'] . ' (from CCLI, was ' . $h->value . ')' ) );
			}
			$rep['changed'][] = array( $name, implode( ', ', array_unique( $old ) ), $r['code'] );
		}
		Songpress_MoneyFollows::added( $gain );
		update_option( self::CCLI_REPORT, $rep, false );
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'CCLI numbers from CCLI', '', array( 'set' => count( $rep['set'] ), 'corrected' => count( $rep['changed'] ), 'not found' => count( $rep['unmatched'] ) ) );
		}
		return $rep;
	}

	public static function handle_ccli_works() {
		check_admin_referer( 'songpress_ccli_works' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$fin  = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$tmps = isset( $fin['tmp_name'] ) ? (array) $fin['tmp_name'] : array();
		$nms  = isset( $fin['name'] ) ? (array) $fin['name'] : array();
		$rows = array();
		foreach ( $tmps as $i => $tmp ) {
			if ( '' === (string) $tmp || ! is_uploaded_file( $tmp ) ) {
				continue;
			}
			$name = sanitize_file_name( wp_unslash( (string) ( $nms[ $i ] ?? '' ) ) );
			Songpress_Statements::keep_file( 'ccli_works', $name, $tmp );
			foreach ( self::ccli_rows( (string) file_get_contents( $tmp ) ) as $r ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$r['file'] = $name;
				$rows[]    = $r;
			}
		}
		$back = add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() );
		if ( ! $rows ) {
			wp_safe_redirect( add_query_arg( 'm_err', rawurlencode( __( 'No songs were found. The file needs a song title column and a CCLI song number column.', 'songpress' ) ), $back ) . '#sp-ccli' );
			exit;
		}
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before CCLI numbers from CCLI' );
		}
		Songpress_Statements::keep( 'ccli_works', $rows );
		$r = self::apply_ccli( $rows );
		wp_safe_redirect( add_query_arg( 'm_ok', rawurlencode( sprintf( /* translators: 1: songs, 2: set, 3: corrected, 4: not found */ __( 'Read %1$d CCLI songs: %2$d CCLI numbers added, %3$d corrected, %4$d songs not found in SongPress.', 'songpress' ), $r['works'], count( $r['set'] ), count( $r['changed'] ), count( $r['unmatched'] ) ) ), $back ) . '#sp-ccli' );
		exit;
	}

	/** A report's lists as folded tables. */
	public static function lists( array $groups ) {
		$o = '';
		foreach ( $groups as $g ) {
			list( $head, $rows, $cols ) = $g;
			if ( ! $rows ) {
				continue;
			}
			$o .= '<details class="spe-moneyd"><summary><b>' . esc_html( $head ) . '</b> ' . count( $rows ) . '</summary><table class="spe-moneyt"><thead><tr>';
			foreach ( $cols as $c ) {
				$o .= '<th>' . esc_html( $c ) . '</th>';
			}
			$o .= '</tr></thead><tbody>';
			foreach ( $rows as $x ) {
				$o .= '<tr><td>' . implode( '</td><td>', array_map( 'esc_html', array_map( 'strval', $x ) ) ) . '</td></tr>';
			}
			$o .= '</tbody></table></details>';
		}
		return $o;
	}

	private static function ccli_html() {
		$o  = '<h3 id="sp-ccli">' . esc_html__( '5. CCLI song numbers from your CCLI works list', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Export your song list from CCLI (CSV). CCLI\'s song number is taken as the right one: works without one get it, works with a different one are corrected (on every version). A backup is taken first.', 'songpress' ) . '</p>';
		$o .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_ccli_works', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_ccli_works"><input type="file" name="file[]" multiple accept=".csv,.tsv,.txt" required> <button class="spe-save" type="submit">' . esc_html__( 'Load CCLI works', 'songpress' ) . '</button></form>';
		$r = get_option( self::CCLI_REPORT );
		if ( ! is_array( $r ) ) {
			return $o;
		}
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: time, 2: songs, 3: set, 4: corrected, 5: same */ __( 'Last load %1$s UTC: %2$d CCLI songs. %3$d numbers added, %4$d corrected, %5$d already right.', 'songpress' ), $r['at'], $r['works'], count( $r['set'] ), count( $r['changed'] ), $r['same'] ) ) . '</p>';
		return $o . self::lists( array(
			array( __( 'Corrected', 'songpress' ), $r['changed'], array( __( 'Work', 'songpress' ), __( 'Was', 'songpress' ), __( 'Now (CCLI)', 'songpress' ) ) ),
			array( __( 'Added', 'songpress' ), $r['set'], array( __( 'Work', 'songpress' ), __( 'CCLI number', 'songpress' ) ) ),
			array( __( 'CCLI songs not found in SongPress (add the title under Other titles, or the CCLI number on the work, then load again)', 'songpress' ), $r['unmatched'], array( __( 'CCLI title', 'songpress' ), __( 'CCLI number', 'songpress' ) ) ),
			array( __( 'CCLI lists this title under more than one song number (likely duplicates at CCLI; put the right number on your work)', 'songpress' ), $r['unsure'], array( __( 'CCLI title', 'songpress' ), __( 'CCLI number', 'songpress' ) ) ),
		) );
	}

	/** Kinds of file a folder can hold, with their names. */
	public static function kinds() {
		return array(
			'distrokid'   => __( 'DistroKid sales', 'songpress' ),
			'mlc'         => __( 'MLC statement', 'songpress' ),
			'ascap'       => __( 'ASCAP statement', 'songpress' ),
			'ccli'        => __( 'CCLI statement', 'songpress' ),
			'ascap_works' => __( 'ASCAP works list', 'songpress' ),
			'mlc_works'   => __( 'MLC works list', 'songpress' ),
			'ccli_works'  => __( 'CCLI works list', 'songpress' ),
		);
	}

	/** A quarter written in a file name: "2025 Q3", "Q3-2025", "2025q3". */
	public static function quarter_in_name( $name ) {
		if ( preg_match( '/(20\d\d)\s*[-_ .]?\s*q([1-4])/i', $name, $m ) ) {
			return $m[1] . '-Q' . $m[2];
		}
		if ( preg_match( '/q([1-4])\s*[-_ .]?\s*(20\d\d)/i', $name, $m ) ) {
			return $m[2] . '-Q' . $m[1];
		}
		return '';
	}

	/**
	 * What a file is, from its columns and its name (Adam, 2026-12-15: pick a whole folder and let SongPress decide).
	 * Returns a kind from kinds(), or '' when it cannot tell.
	 */
	public static function detect( $name, $text ) {
		$n    = strtolower( (string) $name );
		$hint = '';
		foreach ( array( 'distrokid' => 'distrokid', 'mlc' => 'mlc', 'ascap' => 'ascap', 'ccli' => 'ccli' ) as $w => $k ) {
			if ( false !== strpos( $n, $w ) ) {
				$hint = $k;
				break;
			}
		}
		if ( '' === $hint && preg_match( '/(^|[^a-z])dk([^a-z]|$)/', $n ) ) {
			$hint = 'distrokid';
		}
		$works = (bool) preg_match( '/work|catalog|song.?list|repertoire|songs/', $n );
		if ( preg_match( '/\.pdf$/', $n ) ) {
			return 'ccli' === $hint || Songpress_Ccli_Statement::named( $name ) || Songpress_Ccli_Statement::is( $text ) ? 'ccli' : '';
		}
		if ( Songpress_Ccli_Statement::is_csv( $text ) ) { // its name says "SongSelect", which would look like a song list
			return 'ccli';
		}
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$first = (string) strtok( str_replace( "\r", "\n", $text ), "\n" );
		$delim = substr_count( $first, "\t" ) > substr_count( $first, ',' ) ? "\t" : ',';
		$h     = array_flip( array_filter( array_map( array( 'Songpress_Uploads', 'head' ), str_getcsv( $first, $delim, '"', '' ) ) ) );
		$has   = function ( array $cols ) use ( $h ) {
			foreach ( $cols as $c ) {
				if ( isset( $h[ $c ] ) ) {
					return true;
				}
			}
			return false;
		};
		if ( $has( array( 'earnings_usd' ) ) || ( $has( array( 'sale_month' ) ) && $has( array( 'store' ) ) ) ) {
			return 'distrokid';
		}
		$money = $has( array( 'distributed_amount', 'publisher_royalty_amount', 'royalty_amount', 'dollars', 'total_dollars', 'amount', 'royalties', 'royalty', 'earnings', 'net_amount', 'gross_amount' ) );
		if ( $has( array( 'distributed_amount', 'publisher_royalty_amount' ) ) || ( $money && $has( array( 'mlc_song_code' ) ) ) ) {
			return 'mlc';
		}
		if ( $has( array( 'dollars', 'total_dollars' ) ) || ( $has( array( 'amount' ) ) && $has( array( 'distribution_date' ) ) && $has( array( 'licensor', 'revenue_class_code' ) ) ) ) { // ASCAP's domestic file, then its international one
			return 'ascap';
		}
		if ( ! $money ) {
			if ( $has( array( 'ccli_song_number', 'ccli_number', 'ccli_song', 'ccli_song_id' ) ) || ( 'ccli' === $hint && $has( array( 'song_number', 'ccli', 'song_no' ) ) ) ) {
				return 'ccli_works';
			}
			if ( $has( array( 'ascap_work_id', 'ascap_work_number', 'ascap_id' ) ) || ( 'ascap' === $hint && $has( array( 'iswc', 'iswc_number', 'work_id' ) ) ) ) {
				return 'ascap_works';
			}
			if ( $has( array( 'mlc_song_code', 'song_code', 'mlc_code', 'mlc_work_code' ) ) || ( 'mlc' === $hint && $has( array( 'iswc', 'work_code' ) ) ) ) {
				return 'mlc_works';
			}
			return ( '' !== $hint && 'distrokid' !== $hint && $works ) ? $hint . '_works' : '';
		}
		return $hint;
	}

	/**
	 * What the kept uploads hold that SongPress does not (Adam, 2026-12-15): songs on statements and works lists that
	 * match no work, and codes (ISRC, ISWC, MLC song code, ASCAP work ID, CCLI number) the uploads give for a work that
	 * the work does not have. Nothing is changed; this is the list to act on.
	 */
	public static function missing() {
		global $wpdb;
		$sl  = Songpress_Install::table( 'statement_lines' );
		$it  = Songpress_Install::table( 'identifiers' );
		$t   = Songpress_Install::table( 'songs' );
		$fam = array();
		foreach ( (array) $wpdb->get_results( "SELECT i.kind, i.value, s.family_id FROM {$it} i JOIN {$t} s ON s.id = i.song_id WHERE TRIM(i.value) <> ''" ) as $r ) { // phpcs:ignore WordPress.DB
			$v = in_array( $r->kind, array( 'iswc', 'isrc' ), true ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $r->value ) ) : strtoupper( trim( $r->value ) );
			$fam[ (int) $r->family_id ][ $r->kind ][ $v ] = 1;
		}
		list( $isr, $tit ) = Songpress_Money::lookups();
		$songs   = array();
		$famof   = function ( $id ) use ( &$songs ) {
			if ( ! isset( $songs[ $id ] ) ) {
				$s            = Songpress_Songs::get( (int) $id );
				$songs[ $id ] = $s ? array( (int) $s->family_id, preg_replace( '/-\d+$/', '', (string) $s->serial ) . ' ' . $s->title ) : array( 0, '' );
			}
			return $songs[ $id ];
		};
		$label = array( 'distrokid' => 'DistroKid', 'mlc' => 'MLC', 'ascap' => 'ASCAP', 'ccli' => 'CCLI', 'ascap_works' => 'ASCAP works', 'mlc_works' => 'MLC works', 'ccli_works' => 'CCLI works' );
		$new   = array();
		$codes = array();
		$cod   = array( 'ascap' => Songpress_Money::by_code( 'ascap' ), 'ccli' => Songpress_Money::by_code( 'ccli' ) );
		$rows  = (array) $wpdb->get_results( "SELECT src, title, isrc, iswc, code, SUM(amount) AS a, COUNT(*) AS n, MIN(quarter) AS lo, MAX(quarter) AS hi FROM {$sl} GROUP BY src, title, isrc, iswc, code" ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$isrc = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->isrc ) );
			if ( preg_match( Songpress_Statements::OTHER, $r->src ) ) { // another currency: listed on its own, never added to dollars
				continue;
			}
			$id = (int) ( $cod[ $r->src ][ Songpress_Money::code( $r->code ) ] ?? 0 );
			$id = $id ? $id : ( ( '' !== $isrc && isset( $isr[ $isrc ] ) ) ? (int) $isr[ $isrc ] : (int) ( $tit[ Songpress_Money::norm_title( $r->title ) ] ?? 0 ) );
			if ( ! $id ) {
				$k = Songpress_Money::norm_title( $r->title );
				if ( '' === $k ) {
					continue;
				}
				if ( ! isset( $new[ $k ] ) ) {
					$new[ $k ] = array( 'title' => (string) $r->title, 'src' => array(), 'isrc' => array(), 'iswc' => array(), 'code' => array(), 'codes' => array(), 'amount' => 0.0, 'lo' => '', 'hi' => '' );
				}
				$new[ $k ]['src'][ $label[ $r->src ] ?? $r->src ] = 1;
				foreach ( array( 'isrc' => $isrc, 'iswc' => strtoupper( (string) $r->iswc ), 'code' => (string) $r->code ) as $f => $v ) {
					if ( '' !== $v ) {
						$new[ $k ][ $f ][ $v ] = 1;
					}
				}
				$ck = array( 'mlc' => 'mlc', 'mlc_works' => 'mlc', 'ascap_works' => 'ascap', 'ccli_works' => 'ccli' )[ $r->src ] ?? ''; // whose number it is, so an MLC number never goes in as an ASCAP one
				if ( '' !== $ck && '' !== trim( (string) $r->code ) ) {
					$new[ $k ]['codes'][ $ck ][ strtoupper( trim( (string) $r->code ) ) ] = 1;
				}
				$new[ $k ]['amount'] += (float) $r->a;
				if ( 'works' !== $r->lo ) {
					$new[ $k ]['lo'] = '' === $new[ $k ]['lo'] || $r->lo < $new[ $k ]['lo'] ? $r->lo : $new[ $k ]['lo'];
					$new[ $k ]['hi'] = $r->hi > $new[ $k ]['hi'] ? $r->hi : $new[ $k ]['hi'];
				}
				continue;
			}
			list( $f, $name ) = $famof( $id );
			if ( ! $f ) {
				continue;
			}
			$have = $fam[ $f ] ?? array();
			$want = array();
			if ( '' !== $isrc && empty( $have['isrc'][ $isrc ] ) ) {
				$want[] = array( 'ISRC', $isrc );
			}
			$iswc = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->iswc ) );
			if ( '' !== $iswc && empty( $have['iswc'] ) ) {
				$want[] = array( 'ISWC', self::iswc_fmt( $iswc ) );
			}
			$ck = array( 'mlc' => 'mlc', 'mlc_works' => 'mlc', 'ascap_works' => 'ascap', 'ccli_works' => 'ccli' )[ $r->src ] ?? '';
			if ( '' !== $ck && '' !== (string) $r->code && empty( $have[ $ck ] ) ) {
				$want[] = array( array( 'mlc' => 'MLC song code', 'ascap' => 'ASCAP work ID', 'ccli' => 'CCLI number' )[ $ck ], strtoupper( trim( (string) $r->code ) ) );
			}
			foreach ( $want as $w ) {
				$key = $f . '|' . $w[0] . '|' . $w[1];
				if ( ! isset( $codes[ $key ] ) ) {
					$codes[ $key ] = array( $name, $w[0], $w[1], array(), (string) $r->title, $id, $f, 0.0, '', '', 0, $isrc );
				}
				$codes[ $key ][3][ $label[ $r->src ] ?? $r->src ] = 1;
				$codes[ $key ][7]  += (float) $r->a; // money, quarters and lines behind this row
				$codes[ $key ][10] += (int) $r->n;
				if ( 'works' !== $r->lo ) {
					$codes[ $key ][8] = '' === $codes[ $key ][8] || $r->lo < $codes[ $key ][8] ? (string) $r->lo : $codes[ $key ][8];
					$codes[ $key ][9] = $r->hi > $codes[ $key ][9] ? (string) $r->hi : $codes[ $key ][9];
				}
				if ( '' === $codes[ $key ][11] && '' !== $isrc ) {
					$codes[ $key ][11] = $isrc;
				}
			}
		}
		uasort( $new, function ( $a, $b ) { return $b['amount'] <=> $a['amount']; } );
		usort( $codes, function ( $a, $b ) { return strcmp( $a[0] . $a[1], $b[0] . $b[1] ); } );
		return array( 'songs' => array_values( $new ), 'codes' => array_values( $codes ) );
	}

	private static function missing_html() {
		$m = self::missing();
		$o = '<h3 id="sp-missing">' . esc_html__( 'In your uploads but not in SongPress', 'songpress' ) . '</h3>';
		if ( ! $m['songs'] && ! $m['codes'] ) {
			return $o . '<p class="spe-help">' . esc_html__( 'Nothing: every song and code in your kept uploads is in SongPress.', 'songpress' ) . '</p>';
		}
		$o .= '<p><a class="spe-btn" href="' . esc_url( add_query_arg( 'sp_page', 'corrections', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Fix these in Corrections', 'songpress' ) . '</a></p>';
		$o .= '<p class="spe-help">' . esc_html__( 'From every statement and works list you have loaded. Nothing here is added for you: add the songs, or put the codes on the works, then press Rebuild from kept statements.', 'songpress' ) . '</p>';
		$songs = array();
		foreach ( $m['songs'] as $s ) {
			$songs[] = array( $s['title'], implode( ', ', array_keys( $s['src'] ) ), implode( ', ', array_map( array( __CLASS__, 'iswc_fmt' ), array_keys( $s['iswc'] ) ) ), implode( ', ', array_slice( array_keys( $s['isrc'] ), 0, 3 ) ) . ( count( $s['isrc'] ) > 3 ? ' …' : '' ), implode( ', ', array_slice( array_keys( $s['code'] ), 0, 3 ) ), '' !== $s['lo'] ? ( $s['lo'] === $s['hi'] ? $s['lo'] : $s['lo'] . '–' . $s['hi'] ) : '', Songpress_Money::money( $s['amount'] ) );
		}
		$codes = array();
		foreach ( $m['codes'] as $c ) {
			$codes[] = array( $c[0], $c[1], $c[2], implode( ', ', array_keys( $c[3] ) ), $c[4] );
		}
		return $o . str_replace( '<details class="spe-moneyd">', '<details class="spe-moneyd" open>', self::lists( array(
			array( __( 'Songs that are not in SongPress', 'songpress' ), $songs, array( __( 'Title in the upload', 'songpress' ), __( 'Found in', 'songpress' ), 'ISWC', 'ISRC', __( 'Code there', 'songpress' ), __( 'Quarters', 'songpress' ), __( 'Paid', 'songpress' ) ) ),
			array( __( 'Codes your works are missing', 'songpress' ), $codes, array( __( 'Work', 'songpress' ), __( 'Code', 'songpress' ), __( 'Value', 'songpress' ), __( 'Found in', 'songpress' ), __( 'Title in the upload', 'songpress' ) ) ),
		) ) );
	}

	const MLC = 'songpress_mlc_works';

	/** Remember each MLC song code on an MLC statement: title, ISWC, ISRCs and money per quarter (a reload replaces its quarter, so give it all of a quarter's lines; $also: quarters with none left). */
	public static function keep_mlc( array $lines, array $also = array() ) {
		$all = get_option( self::MLC, array() );
		$all = is_array( $all ) ? $all : array();
		$qs  = array_fill_keys( $also, 1 );
		foreach ( $lines as $l ) {
			if ( '' !== ( $l['code'] ?? '' ) ) {
				$qs[ $l['quarter'] ] = 1;
			}
		}
		foreach ( $all as $c => $w ) { // a reload of a quarter replaces it
			foreach ( array_keys( $qs ) as $q ) {
				unset( $all[ $c ]['q'][ $q ] );
			}
			if ( isset( $qs['works'] ) && ! empty( $w['listed'] ) ) { // a new works list replaces the last one: a code gone from it is no longer The MLC's
				unset( $all[ $c ]['listed'] );
				if ( ! array_filter( $all[ $c ]['q'] ) ) {
					unset( $all[ $c ] );
				}
			}
		}
		foreach ( $lines as $l ) {
			$c = (string) ( $l['code'] ?? '' );
			if ( '' === $c ) {
				continue;
			}
			if ( ! isset( $all[ $c ] ) ) {
				$all[ $c ] = array( 'title' => '', 'iswc' => '', 'isrc' => array(), 'q' => array() );
			}
			$listed = 'works' === $l['quarter'];
			if ( $listed ) {
				$all[ $c ]['listed'] = 1;
			}
			$keep_own = ! $listed && ! empty( $all[ $c ]['listed'] ); // the MLC works list says what The MLC holds now; statements do not overwrite it
			if ( '' !== $l['title'] && ( ! $keep_own || '' === $all[ $c ]['title'] ) ) {
				$all[ $c ]['title'] = (string) $l['title'];
			}
			if ( '' !== ( $l['iswc'] ?? '' ) && ( ! $keep_own || '' === $all[ $c ]['iswc'] ) ) {
				$all[ $c ]['iswc'] = (string) $l['iswc'];
			}
			if ( '' !== $l['isrc'] ) {
				$all[ $c ]['isrc'][ $l['isrc'] ] = 1;
			}
			$all[ $c ]['q'][ $l['quarter'] ] = ( $all[ $c ]['q'][ $l['quarter'] ] ?? 0 ) + (float) $l['amount'];
		}
		update_option( self::MLC, $all, false );
	}

	/** The numbers as letters and digits only, the way they are compared. */
	private static function plain( $v ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $v ) );
	}

	/** A title and, when it ends in "(feat. ...)" or "[Acoustic]", the title without that. */
	private static function spellings( $title ) {
		$full = Songpress_Money::norm_title( $title );
		$base = Songpress_Money::norm_title( preg_replace( '/\s*[\(\[].*$/', '', (string) $title ) );
		return array( $full, '' !== $base ? $base : $full );
	}

	/** The same title, letting one of the two add a tail in brackets. A longer title that starts the same is another title. */
	private static function same_title( $a, $b ) {
		list( $a, $ab ) = self::spellings( $a );
		list( $b, $bb ) = self::spellings( $b );
		return '' !== $a && '' !== $b && ( $a === $b || $ab === $b || $a === $bb );
	}

	/** One of these titles, spelled a little differently. Only asked about a code that is saved on the song. */
	private static function near( $title, array $titles ) {
		list( $a, $ab ) = self::spellings( $title );
		foreach ( $titles as $t ) {
			list( $b, $bb ) = self::spellings( $t );
			foreach ( array( array( $a, $b ), array( $ab, $b ), array( $a, $bb ) ) as $p ) { // two different tails in brackets are two titles
				if ( abs( strlen( $p[0] ) - strlen( $p[1] ) ) <= 3 && Songpress_Merge::title_gap( $p[0], $p[1] ) <= 1 ) { // not a longer title that starts the same
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Every work and what proves a registration is that work's: its MLC codes, ISWCs, ISRCs and titles (release titles and Other titles too).
	 * A song and its versions are one work; a Unique version with an MLC code or ISWC of its own is another.
	 * [ works => [ key => [ name, titles, mlc, iswc ] ], mlc|iswc|isrc|title|base => [ value => [ key => 1 ] ] ] (base: the title without a tail in brackets)
	 */
	private static function works() {
		global $wpdb;
		$it    = Songpress_Install::table( 'identifiers' );
		$t     = Songpress_Install::table( 'songs' );
		$songs = (array) $wpdb->get_results( "SELECT id, family_id, version_no, own_writers, serial, title, alt_titles, release_title FROM {$t} ORDER BY version_no, id" ); // phpcs:ignore WordPress.DB
		$nums  = array();
		foreach ( (array) $wpdb->get_results( "SELECT song_id, kind, value FROM {$it} WHERE kind IN ('iswc','mlc','isrc') ORDER BY id" ) as $r ) { // phpcs:ignore WordPress.DB
			if ( '' !== self::plain( $r->value ) ) {
				$nums[ (int) $r->song_id ][ $r->kind ][ self::plain( $r->value ) ] = 1;
			}
		}
		$fam = array(); // the numbers a song shares with its ordinary versions
		foreach ( $songs as $s ) {
			if ( ! Songpress_Songs::is_unique( $s ) ) {
				foreach ( $nums[ (int) $s->id ] ?? array() as $kind => $vs ) {
					$fam[ (int) $s->family_id ][ $kind ] = ( $fam[ (int) $s->family_id ][ $kind ] ?? array() ) + $vs;
				}
			}
		}
		$out = array( 'works' => array(), 'mlc' => array(), 'iswc' => array(), 'isrc' => array(), 'title' => array(), 'base' => array() );
		foreach ( $songs as $s ) {
			$f    = (int) $s->family_id;
			$mine = $nums[ (int) $s->id ] ?? array();
			$k    = 'f' . $f;
			if ( Songpress_Songs::is_unique( $s ) ) {
				foreach ( array( 'mlc', 'iswc' ) as $kind ) {
					$mine[ $kind ] = array_diff_key( $mine[ $kind ] ?? array(), $fam[ $f ][ $kind ] ?? array() );
				}
				$k = $mine['mlc'] || $mine['iswc'] ? 'u' . (int) $s->id : $k;
			}
			if ( ! isset( $out['works'][ $k ] ) ) {
				$out['works'][ $k ] = array( 'name' => ( 'f' === $k[0] ? preg_replace( '/-\d+$/', '', (string) $s->serial ) : (string) $s->serial ) . ' ' . $s->title, 'titles' => array(), 'mlc' => array(), 'iswc' => array() );
			}
			foreach ( array_merge( array( $s->title, $s->release_title ), preg_split( '/[\r\n;|]+/', (string) $s->alt_titles ) ) as $a ) {
				list( $full, $base ) = self::spellings( $a );
				if ( '' !== $full ) {
					$out['works'][ $k ]['titles'][ $full ] = (string) $a;
					$out['title'][ $full ][ $k ] = 1;
					$out['base'][ $base ][ $k ]  = 1;
				}
			}
			foreach ( $mine as $kind => $vs ) {
				foreach ( array_keys( $vs ) as $v ) {
					$out[ $kind ][ $v ][ $k ] = 1;
					if ( 'isrc' !== $kind ) {
						$out['works'][ $k ][ $kind ][ $v ] = 1;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Duplicate works at The MLC (Adam, 2026-12-15), and codes whose ISWC is missing or is not the song's. A merge is asked for only when
	 * the codes are the same song (Adam, 2027-01-01): codes saved on one SongPress work, or an unsaved code with that work's title and its ISWC
	 * or ISRC. A shared ISWC alone proves nothing, because The MLC puts one song's ISWC on another.
	 * merge: groups, the code to keep first. fix: ISWCs to correct. apart: different songs under one ISWC.
	 * held: one code saved on several songs. check: codes that may be a duplicate, for a person to decide.
	 */
	public static function mlc_issues() {
		$all = get_option( self::MLC, array() );
		$all = is_array( $all ) ? $all : array();
		$out = array( 'merge' => array(), 'fix' => array(), 'apart' => array(), 'held' => array(), 'check' => array(), 'codes' => count( $all ) );
		if ( ! $all ) {
			return $out;
		}
		$have  = self::works();
		$works = $have['works'];
		$paid  = function ( $c ) use ( $all ) { return array_sum( (array) $all[ $c ]['q'] ); };
		$named = function ( $title ) use ( $have ) { // the works with this title, as same_title() compares them
			list( $t, $base ) = self::spellings( $title );
			return '' === $t ? array() : array_keys( ( $have['title'][ $t ] ?? array() ) + ( $have['title'][ $base ] ?? array() ) + ( $have['base'][ $t ] ?? array() ) );
		};
		$sure  = array(); // code => the work it is
		$maybe = array(); // code => [ work, why it is not sure ]
		$none  = array(); // codes of no SongPress work
		foreach ( $all as $c => $w ) {
			$c  = (string) $c;
			$by = array_keys( $have['mlc'][ self::plain( $c ) ] ?? array() );
			if ( count( $by ) > 1 ) {
				$out['held'][] = array( 'code' => $c, 'title' => $w['title'], 'works' => array_map( function ( $k ) use ( $works ) { return $works[ $k ]['name']; }, $by ) );
				continue;
			}
			$same = $named( $w['title'] );
			if ( $by ) {
				if ( '' === $w['title'] || in_array( $by[0], $same, true ) || self::near( $w['title'], $works[ $by[0] ]['titles'] ) ) {
					$sure[ $c ] = $by[0];
				} else {
					$maybe[ $c ] = array( $by[0], 'title' );
				}
				continue;
			}
			$isrc = array();
			foreach ( array_keys( (array) $w['isrc'] ) as $i ) {
				$isrc += $have['isrc'][ self::plain( $i ) ] ?? array();
			}
			$isrc = array_keys( $isrc );
			$iswc = '' !== $w['iswc'] ? array_keys( $have['iswc'][ self::plain( $w['iswc'] ) ] ?? array() ) : array();
			if ( 1 === count( $isrc ) && in_array( $isrc[0], $same, true ) ) {
				$sure[ $c ] = $isrc[0];
			} elseif ( 1 === count( $same ) && $same === $iswc && ! $isrc ) {
				$sure[ $c ] = $same[0];
			} elseif ( 1 === count( $same ) ) {
				$maybe[ $c ] = array( $same[0], 'unsaved' );
			} elseif ( $same ) {
				$out['check'][] = array( 'code' => $c, 'title' => $w['title'], 'iswc' => $w['iswc'], 'work' => implode( ', ', array_map( function ( $k ) use ( $works ) { return $works[ $k ]['name']; }, $same ) ), 'why' => 'several' );
			} else {
				$none[] = $c;
			}
		}
		$linked = function ( $a, $b ) use ( $all ) { // the same title, and an ISWC or ISRC in common
			return self::same_title( $all[ $a ]['title'], $all[ $b ]['title'] )
				&& ( ( '' !== $all[ $a ]['iswc'] && $all[ $a ]['iswc'] === $all[ $b ]['iswc'] ) || array_intersect_key( (array) $all[ $a ]['isrc'], (array) $all[ $b ]['isrc'] ) );
		};
		foreach ( $maybe as $c => $m ) {
			$c = (string) $c;
			foreach ( 'unsaved' === $m[1] ? array_keys( $sure, $m[0], true ) : array() as $x ) {
				if ( $linked( $c, $x ) ) {
					$sure[ $c ] = $m[0];
					unset( $maybe[ $c ] );
					break;
				}
			}
		}
		// The ISWC a code of this work should have: the work's own, and only one no other work holds too. '' when it is right or not known.
		$need = function ( $c, $k ) use ( $all, $works, $have ) {
			$mine = array_keys( $works[ $k ]['iswc'] ?? array() );
			if ( in_array( self::plain( $all[ $c ]['iswc'] ), array_map( 'strval', $mine ), true ) ) {
				return '';
			}
			foreach ( $mine as $v ) {
				if ( 1 === count( $have['iswc'][ $v ] ) ) {
					return (string) $v;
				}
			}
			return '';
		};
		$groups = array();
		foreach ( $sure as $c => $k ) {
			$groups[ $k ][] = (string) $c;
		}
		foreach ( $maybe as $c => $m ) { // the only code of a song with the same title is that song's; beside another code it may be a second song
			$only = ! in_array( $m[0], $sure, true ) && 1 === count( array_filter( $maybe, function ( $x ) use ( $m ) { return $x[0] === $m[0]; } ) );
			if ( $only && 'unsaved' === $m[1] ) {
				$groups[ $m[0] ] = array( (string) $c );
			} elseif ( ! $only || '' !== $need( (string) $c, $m[0] ) ) { // a song's only code, with nothing to correct, is left alone
				$out['check'][] = array( 'code' => (string) $c, 'title' => $all[ $c ]['title'], 'iswc' => $all[ $c ]['iswc'], 'work' => $works[ $m[0] ]['name'], 'why' => $m[1] );
			}
		}
		foreach ( $none as $i => $c ) {
			foreach ( array_slice( $none, 0, $i ) as $x ) {
				if ( $linked( $c, $x ) ) {
					foreach ( $groups as $k => $cs ) {
						if ( in_array( $x, $cs, true ) ) {
							$groups[ $k ][] = $c;
							continue 3;
						}
					}
				}
			}
			$groups[ 'c' . $c ] = array( $c );
		}
		$in = array(); // code => its group
		foreach ( $groups as $k => $cs ) {
			$in += array_fill_keys( $cs, $k );
		}
		$want = function ( $c ) use ( $in, $need ) { return $need( $c, $in[ $c ] ); };
		$left = array(); // codes a merge takes away need no ISWC
		foreach ( $groups as $k => $cs ) {
			if ( count( $cs ) < 2 ) {
				continue;
			}
			$saved = array_map( 'strval', array_keys( $works[ $k ]['mlc'] ?? array() ) );
			$first = $saved[0] ?? '';
			usort( $cs, function ( $a, $b ) use ( $first, $paid ) {
				return array( self::plain( $b ) === $first ? 1 : 0, $paid( $b ) ) <=> array( self::plain( $a ) === $first ? 1 : 0, $paid( $a ) );
			} );
			$left += array_fill_keys( array_slice( $cs, 1 ), 1 );
			$iswc  = $want( $cs[0] );
			$rows  = array();
			foreach ( $cs as $c ) {
				$rows[] = array( $c, $all[ $c ]['title'], $all[ $c ]['iswc'], array_keys( (array) $all[ $c ]['isrc'] ), $paid( $c ) );
				$iswc   = '' !== $iswc ? $iswc : $all[ $c ]['iswc'];
			}
			$out['merge'][] = array( 'work' => $works[ $k ]['name'] ?? '', 'iswc' => $iswc, 'keep' => $cs[0], 'codes' => $rows );
		}
		$under = array(); // ISWC at The MLC => its codes that are known songs
		foreach ( $in as $c => $k ) {
			if ( isset( $works[ $k ] ) && '' !== $all[ $c ]['iswc'] && ! isset( $left[ $c ] ) ) {
				$under[ $all[ $c ]['iswc'] ][] = (string) $c;
			}
		}
		foreach ( $none as $c ) { // not in SongPress, under the ISWC of another title
			foreach ( '' === $all[ $c ]['iswc'] ? array() : array_keys( $in ) as $x ) {
				if ( $in[ $x ] !== $in[ $c ] && $all[ $x ]['iswc'] === $all[ $c ]['iswc'] ) {
					$out['check'][] = array( 'code' => $c, 'title' => $all[ $c ]['title'], 'iswc' => $all[ $c ]['iswc'], 'work' => $works[ $in[ $x ] ]['name'] ?? $x . ' ' . $all[ $x ]['title'], 'why' => 'iswc' );
					break;
				}
			}
		}
		$told = array();
		foreach ( $under as $v => $cs ) {
			if ( count( $cs ) < 2 ) {
				continue;
			}
			$hold = array_keys( $have['iswc'][ self::plain( $v ) ] ?? array() );
			$rows = array();
			foreach ( $cs as $c ) {
				$own    = in_array( $in[ $c ], $hold, true );
				$rows[] = array( 'code' => $c, 'title' => $all[ $c ]['title'], 'work' => $works[ $in[ $c ] ]['name'], 'want' => $want( $c ), 'state' => $own ? ( 1 === count( $hold ) ? 'right' : 'shared' ) : ( '' !== $want( $c ) || 1 === count( $hold ) ? 'wrong' : 'unknown' ) );
			}
			$out['apart'][] = array( 'iswc' => (string) $v, 'codes' => $rows );
			$told          += array_fill_keys( $cs, 1 );
		}
		foreach ( $in as $c => $k ) {
			$c = (string) $c;
			if ( isset( $works[ $k ] ) && ! isset( $left[ $c ] ) && ! isset( $told[ $c ] ) && '' !== $want( $c ) ) {
				$out['fix'][] = array( 'work' => $works[ $k ]['name'], 'code' => $c, 'title' => $all[ $c ]['title'], 'has' => $all[ $c ]['iswc'], 'want' => $want( $c ) );
			}
		}
		return $out;
	}

	/** The message to The MLC, ready to copy. What only a person can decide (held, check) is not in it. */
	public static function mlc_message( array $m ) {
		$who = function_exists( 'wp_get_current_user' ) ? (string) wp_get_current_user()->display_name : '';
		$t   = "Hello MLC team,\n\nI found works in my catalog that I cannot correct in the Portal editor. Please update them as follows.\n";
		if ( $m['merge'] ) {
			$t .= "\nDUPLICATE WORKS (the same song under more than one song code; please merge each group into the first song code listed, and move any claims, shares and matched recordings to it):\n";
			$i  = 0;
			foreach ( $m['merge'] as $g ) {
				++$i;
				$t .= "\n" . $i . '. ' . ( '' !== $g['codes'][0][1] ? $g['codes'][0][1] : $g['work'] ) . ( '' !== $g['iswc'] ? ' (ISWC ' . self::iswc_fmt( $g['iswc'] ) . ')' : '' ) . "\n";
				foreach ( $g['codes'] as $n => $c ) {
					$t .= '   ' . ( 0 === $n ? 'Keep:  ' : 'Merge: ' ) . $c[0] . ' "' . $c[1] . '"' . ( '' !== $c[2] ? ' ISWC ' . self::iswc_fmt( $c[2] ) : ' no ISWC' ) . ( $c[3] ? ' ISRC ' . implode( ', ', array_slice( $c[3], 0, 4 ) ) : '' ) . "\n";
				}
			}
		}
		$apart = '';
		foreach ( $m['apart'] as $g ) {
			if ( ! in_array( 'wrong', array_column( $g['codes'], 'state' ), true ) ) {
				continue; // nothing to ask for
			}
			$apart .= "\nISWC " . self::iswc_fmt( $g['iswc'] ) . " is on:\n";
			foreach ( $g['codes'] as $c ) {
				if ( 'right' === $c['state'] ) {
					$say = 'correct, please leave it';
				} elseif ( '' !== $c['want'] ) {
					$say = 'ISWC should be ' . self::iswc_fmt( $c['want'] );
				} elseif ( 'wrong' === $c['state'] ) {
					$say = 'this is not its ISWC, please take it off';
				} else {
					continue;
				}
				$apart .= '- ' . $c['code'] . ' "' . $c['title'] . '": ' . $say . "\n";
			}
		}
		if ( '' !== $apart ) {
			$t .= "\nDIFFERENT SONGS UNDER ONE ISWC (each is a separate song, please do not merge them; only the ISWC is wrong):\n" . $apart;
		}
		if ( $m['fix'] ) {
			$t .= "\nWRONG OR MISSING ISWC:\n";
			foreach ( $m['fix'] as $f ) {
				$t .= '- ' . $f['code'] . ' "' . $f['title'] . '": ISWC should be ' . self::iswc_fmt( $f['want'] ) . ( '' !== $f['has'] ? ' (now ' . self::iswc_fmt( $f['has'] ) . ')' : ' (now blank)' ) . "\n";
			}
		}
		return $t . "\nThank you,\n" . ( '' !== $who ? $who : '[your name]' ) . "\n[your MLC member / IPI number]\n";
	}

	/** How many codes the message gives an ISWC for. */
	private static function mlc_fixes( array $m ) {
		$n = count( $m['fix'] );
		foreach ( $m['apart'] as $g ) {
			$n += count( array_filter( array_column( $g['codes'], 'want' ), 'strlen' ) );
		}
		return $n;
	}

	public static function iswc_fmt( $c ) {
		return preg_match( '/^T(\d{3})(\d{3})(\d{3})(\d)$/', $c, $m ) ? 'T-' . $m[1] . '.' . $m[2] . '.' . $m[3] . '-' . $m[4] : $c;
	}

	private static function mlc_html() {
		$m = self::mlc_issues();
		$o = '<h3 id="sp-mlc">' . esc_html__( '4. Duplicate works at The MLC', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Load the works list from the MLC Portal (Works, export all). It says what The MLC holds now, so it is checked as well as the song codes on your statements, also works that never paid.', 'songpress' ) . '</p>'
			. '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_mlc_works', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_mlc_works"><input type="file" name="file[]" multiple accept=".csv,.tsv,.txt" required> <button class="spe-save" type="submit">' . esc_html__( 'Load MLC works', 'songpress' ) . '</button></form>';
		if ( ! $m['codes'] ) {
			return $o . '<p class="spe-help">' . esc_html__( 'Load the MLC works list here, or your MLC statements above, and this lists works The MLC holds twice.', 'songpress' ) . '</p>';
		}
		if ( ! $m['merge'] && ! $m['fix'] && ! $m['apart'] && ! $m['held'] && ! $m['check'] ) {
			return $o . '<p class="spe-help">' . esc_html( sprintf( /* translators: %d: codes */ __( 'None found among %d MLC song codes on your statements.', 'songpress' ), $m['codes'] ) ) . '</p>';
		}
		$table = function ( $heads, $rows ) { // rows of plain text
			$h = '';
			foreach ( $rows as $r ) {
				$h .= '<tr><td>' . implode( '</td><td>', array_map( 'esc_html', $r ) ) . '</td></tr>';
			}
			return '<table class="spe-moneyt"><thead><tr><th>' . implode( '</th><th>', array_map( 'esc_html', $heads ) ) . '</th></tr></thead><tbody>' . $h . '</tbody></table>';
		};
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: groups, 2: fixes, 3: codes */ __( '%1$d songs are at The MLC under more than one song code, and %2$d codes have a missing or different ISWC (from %3$d codes). Codes count as the same song when they are saved on one song here, or when the title and the ISWC or ISRC both match it. The code kept is the first one saved on the song, else the one with the most money.', 'songpress' ), count( $m['merge'] ), self::mlc_fixes( $m ), $m['codes'] ) ) . '</p>';
		if ( $m['merge'] ) {
			$o .= '<table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Work', 'songpress' ) . '</th><th>' . esc_html__( 'MLC song code', 'songpress' ) . '</th><th>' . esc_html__( 'Title at MLC', 'songpress' ) . '</th><th>ISWC</th><th class="r">' . esc_html__( 'Paid', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $m['merge'] as $g ) {
				foreach ( $g['codes'] as $n => $c ) {
					$o .= '<tr><td>' . ( 0 === $n ? esc_html( $g['work'] ) : '' ) . '</td><td>' . esc_html( $c[0] ) . ' <small>' . ( 0 === $n ? esc_html__( 'keep', 'songpress' ) : esc_html__( 'merge', 'songpress' ) ) . '</small></td><td>' . esc_html( $c[1] ) . '</td><td>' . esc_html( '' !== $c[2] ? self::iswc_fmt( $c[2] ) : '—' ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $c[4] ) ) . '</td></tr>';
				}
			}
			$o .= '</tbody></table>';
		}
		if ( $m['apart'] ) {
			$say  = array( 'right' => __( 'This song\'s ISWC', 'songpress' ), 'wrong' => __( 'Not this song\'s, and SongPress has no other for it', 'songpress' ), 'shared' => __( 'Saved on more than one of your songs', 'songpress' ), 'unknown' => __( 'Not known: the song has no ISWC in SongPress', 'songpress' ) );
			$rows = array();
			foreach ( $m['apart'] as $g ) {
				foreach ( $g['codes'] as $n => $c ) {
					$rows[] = array( 0 === $n ? self::iswc_fmt( $g['iswc'] ) : '', $c['work'], $c['code'], $c['title'], '' !== $c['want'] ? sprintf( /* translators: %s: ISWC */ __( 'Should be %s', 'songpress' ), self::iswc_fmt( $c['want'] ) ) : $say[ $c['state'] ] );
				}
			}
			$o .= '<p><b>' . esc_html__( 'Different songs under one ISWC', 'songpress' ) . '</b></p><p class="spe-help">' . esc_html__( 'The MLC has one ISWC on songs that are separate here. They are never merged: the message asks The MLC to keep them apart and correct the ISWC where SongPress knows it.', 'songpress' ) . '</p>'
				. $table( array( __( 'ISWC at MLC', 'songpress' ), __( 'Work', 'songpress' ), __( 'MLC song code', 'songpress' ), __( 'Title at MLC', 'songpress' ), 'ISWC' ), $rows );
		}
		if ( $m['held'] ) {
			$o .= '<p><b>' . esc_html__( 'One MLC song code on different songs', 'songpress' ) . '</b></p><p class="spe-help">' . esc_html__( 'Each song needs its own registration at The MLC. These are not in the message: take the code off the song it does not belong to, and register that song.', 'songpress' ) . '</p>'
				. $table( array( __( 'MLC song code', 'songpress' ), __( 'Title at MLC', 'songpress' ), __( 'Saved on', 'songpress' ) ), array_map( function ( $h ) { return array( $h['code'], $h['title'], implode( ', ', $h['works'] ) ); }, $m['held'] ) );
		}
		if ( $m['check'] ) {
			$why = array( 'title' => __( 'Saved on this song, but the title is another', 'songpress' ), 'unsaved' => __( 'The same title, but the code is not saved on the song', 'songpress' ), 'several' => __( 'More than one of your songs has this title', 'songpress' ), 'iswc' => __( 'The same ISWC, but the title is another and the code is on none of your songs', 'songpress' ) );
			$o  .= '<p><b>' . esc_html__( 'Check these yourself', 'songpress' ) . '</b></p><p class="spe-help">' . esc_html__( 'These may be a song\'s second code or another song, so they are not in the message. If it is the same song, save the code on it, and add the title at The MLC under Other titles if it differs. Then it joins the merges above.', 'songpress' ) . '</p>'
				. $table( array( __( 'MLC song code', 'songpress' ), __( 'Title at MLC', 'songpress' ), 'ISWC', __( 'Work', 'songpress' ), __( 'Why', 'songpress' ) ), array_map( function ( $c ) use ( $why ) {
					return array( $c['code'], $c['title'], '' !== $c['iswc'] ? self::iswc_fmt( $c['iswc'] ) : '—', $c['work'], $why[ $c['why'] ] );
				}, $m['check'] ) );
		}
		$o .= '<p><b>' . esc_html__( 'Message to send to The MLC', 'songpress' ) . '</b> <button type="button" class="spe-btn" onclick="var t=document.getElementById(\'sp-mlc-msg\');t.select();navigator.clipboard&&navigator.clipboard.writeText(t.value);this.textContent=\'' . esc_js( __( 'Copied', 'songpress' ) ) . '\'">' . esc_html__( 'Copy', 'songpress' ) . '</button></p><textarea id="sp-mlc-msg" rows="16" style="width:100%;font-family:monospace">' . esc_textarea( self::mlc_message( $m ) ) . '</textarea>';
		return $o;
	}

	/** Money paid in other currencies: kept with its currency, never added to dollars. */
	public static function other_html() {
		$ls = Songpress_Statements::other_lines();
		if ( ! $ls ) {
			return '';
		}
		$sum = array();
		foreach ( $ls as $i => $l ) {
			$sum[ $l[0] ]  = ( $sum[ $l[0] ] ?? 0 ) + $l[5];
			$ls[ $i ][5] = number_format( $l[5], 2 ) . ' ' . $l[0];
			array_shift( $ls[ $i ] );
		}
		ksort( $sum );
		$t = array();
		foreach ( $sum as $c => $a ) {
			$t[] = number_format( $a, 2 ) . ' ' . $c;
		}
		return '<h3 id="sp-other-money">' . esc_html__( 'Paid in other currencies, not counted', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'SongPress counts US dollars. These lines are kept with their own currency and are in no total, on no song and in nobody\'s share.', 'songpress' ) . ' <b>' . esc_html( implode( ' · ', $t ) ) . '</b></p>'
			. self::lists( array( array( __( 'Lines in other currencies', 'songpress' ), $ls, array( __( 'Quarter', 'songpress' ), __( 'Title in the statement', 'songpress' ), __( 'CCLI number', 'songpress' ), __( 'Programme', 'songpress' ), __( 'Paid', 'songpress' ) ) ) ) );
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$me  = esc_attr( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) );
		$o   = '<div class="songpress sp-app sp-editor sp-money spu" id="sp-rc" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-step="' . esc_attr( wp_create_nonce( 'songpress_rc_step' ) ) . '" data-start="' . esc_attr( wp_create_nonce( 'songpress_rc_start' ) ) . '"><div class="spe-top"><h2>' . esc_html__( 'Reconcile', 'songpress' ) . '</h2></div>' . Songpress_Unread::html( 'reconcile' );
		$job = get_option( Songpress_Reconcile_Job::OPT );
		if ( is_array( $job ) && ! empty( $job['steps'] ) && (int) $job['i'] < count( $job['steps'] ) ) {
			$o .= '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: 1: step, 2: steps, 3: what */ __( 'A run stopped at step %1$d of %2$d: %3$s.', 'songpress' ), (int) $job['i'] + 1, count( $job['steps'] ), $job['steps'][ (int) $job['i'] ]['label'] ) ) . ' <button type="button" class="spe-btn" id="sp-rc-continue" data-done="' . (int) $job['i'] . '" data-total="' . count( $job['steps'] ) . '" data-label="' . esc_attr( $job['steps'][ (int) $job['i'] ]['label'] ) . '">' . esc_html__( 'Continue', 'songpress' ) . '</button></p></div>';
		}
		$o  .= '<p class="spe-help">' . esc_html__( 'Two steps: load your statements again, then check the whole catalog. You can run either step as often as you like.', 'songpress' ) . '</p>';
		foreach ( array( 'm_ok' => 'notice-success', 'm_err' => 'notice-error' ) as $k => $cls ) {
			if ( ! empty( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$o .= '<div class="notice ' . $cls . '"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}

		// Whole folder
		$o .= '<h3>' . esc_html__( 'Load a whole folder', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Choose the folder with all your statements and works lists (folders inside it too). SongPress tells each file apart by its columns and name: DistroKid, MLC, ASCAP and CCLI statements, and the ASCAP, MLC and CCLI works lists. ASCAP\'s domestic and international files and CCLI\'s payout packages load as they come: the files for one quarter add up, and a copy of a statement, or its PDF and CSV together, counts once. Files it cannot tell are listed and kept on the server, so a later version can read them without another upload. Then it fixes codes from the works lists, saves the money and reconciles, with a progress bar. A quarter in a file name (like 2025 Q3) is used for files without dates.', 'songpress' ) . '</p>';
		$o .= '<form id="sp-rc-folder" data-max="' . (int) wp_max_upload_size() . '" data-files="' . max( 1, min( 20, (int) ini_get( 'max_file_uploads' ) - 1 ) ) . '"><input type="file" webkitdirectory directory multiple required> <button class="spe-save" type="submit">' . esc_html__( 'Load the folder', 'songpress' ) . '</button></form>';
		$on = array_filter( Songpress_Statements::kept_files(), function ( $f ) { return ! $f['older']; } );
		if ( $on ) {
			$ls = array();
			foreach ( $on as $at => $f ) {
				$ls[] = array( $at, $f['name'] );
			}
			$o .= '<h3>' . esc_html__( 'Read the files already on the server', 'songpress' ) . '</h3><p class="spe-help">' . esc_html( sprintf( /* translators: %d: files */ _n( 'SongPress kept %d file from your earlier uploads that is from ASCAP or CCLI, or that it could not tell. It can read it again without another upload.', 'SongPress kept %d files from your earlier uploads that are from ASCAP or CCLI, or that it could not tell. It can read them again without another upload.', count( $on ), 'songpress' ), count( $on ) ) ) . ' ' . esc_html__( 'You see what it found first; nothing is saved until you press Save. The MLC and DistroKid files are left as they are.', 'songpress' ) . '</p>'
				. '<form id="sp-rc-kept" data-list="' . esc_attr( wp_json_encode( $ls ) ) . '"><button class="spe-save" type="submit">' . esc_html__( 'Read the kept files', 'songpress' ) . '</button></form>';
		}
		$fr = get_option( 'songpress_rc_folder_report' );
		if ( is_array( $fr ) && ! empty( $fr['files'] ) ) {
			$rows = array();
			usort( $fr['files'], function ( $a, $b ) { return ( empty( $b[3] ) ? 0 : 1 ) <=> ( empty( $a[3] ) ? 0 : 1 ); } ); // what could not be used first
			foreach ( $fr['files'] as $f ) {
				$rows[] = array( $f[0], '' !== $f[1] ? $f[1] : __( 'Unknown', 'songpress' ), $f[2] );
			}
			/* translators: 1: time, 2: files */
			$o .= self::lists( array( array( sprintf( __( 'Last folder (%1$s UTC): %2$d files', 'songpress' ), $fr['at'], count( $rows ) ), $rows, array( __( 'File', 'songpress' ), __( 'Taken as', 'songpress' ), __( 'Result', 'songpress' ) ) ) ) );
		}

		// Step 1
		$have = self::loaded();
		$o   .= '<h3>' . esc_html__( '1. Load statements', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Pick the source, then choose all of its files at once (hold Shift or Command). Each quarter in the files replaces what that source held for it, so loading everything again is safe. Do one source at a time.', 'songpress' ) . ' ' . esc_html__( 'ASCAP and CCLI send several files for a quarter: those add up, also when you load them one at a time, and loading one again replaces only that file. The first file loaded for a quarter replaces a total carried over from an older catalog, so load all of that quarter\'s files. Their lines are matched by ASCAP work ID or CCLI song number, then by title.', 'songpress' ) . ' ' . esc_html( sprintf( /* translators: %s: size */ __( 'This server takes up to %s in one upload.', 'songpress' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
		$o   .= '<table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Source', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Quarters loaded', 'songpress' ) . '</th><th>' . esc_html__( 'From', 'songpress' ) . '</th><th>' . esc_html__( 'To', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Total', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Statement lines kept', 'songpress' ) . '</th></tr></thead><tbody>';
		$kept = Songpress_Statements::summary();
		foreach ( Songpress_Uploads::STATEMENTS as $k => $s ) {
			$x  = $have[ $k ] ?? null;
			$y  = $kept[ $k ] ?? null;
			$o .= '<tr><td>' . esc_html( $s[0] ) . '</td><td class="r">' . ( $x ? (int) $x->n : 0 ) . '</td><td>' . esc_html( $x ? $x->lo : '' ) . '</td><td>' . esc_html( $x ? $x->hi : '' ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $x ? (float) $x->a : 0 ) ) . '</td><td class="r">' . ( $y ? esc_html( number_format_i18n( (int) $y->n ) . ' (' . (int) $y->qn . ' ' . _n( 'quarter', 'quarters', (int) $y->qn, 'songpress' ) . ')' ) : '0' ) . '</td></tr>';
		}
		$o .= '</tbody></table><p class="spe-help">' . esc_html__( 'Every line of every statement you load is kept whole, with all its columns, and the files are kept in SongPress\'s private folder. Once your statements are loaded here, you will not need to load them again: "Rebuild from kept statements" below redoes the money from them.', 'songpress' ) . '</p>';
		$o .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sp-rc-load" id="sp-rc-load">' . wp_nonce_field( 'songpress_statement', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="songpress_statement"><input type="hidden" name="sp_return" value="' . $me . '"><input type="hidden" name="sp_back" value="reconcile">'
			. '<label>' . esc_html__( 'Source', 'songpress' ) . ' <select name="src" required><option value="">' . esc_html__( 'Choose…', 'songpress' ) . '</option>';
		foreach ( Songpress_Uploads::STATEMENTS as $k => $s ) {
			$o .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $s[0] ) . '</option>';
		}
		$o .= '</select></label> <label class="spu-q">' . esc_html__( 'Quarter (only for files without dates)', 'songpress' ) . ' <input type="text" name="quarter" placeholder="2026 Q2" size="9"></label> '
			. '<input type="file" name="file[]" multiple accept=".csv,.tsv,.txt,.pdf" required> <button class="spe-save" type="submit">' . esc_html__( 'Load statements', 'songpress' ) . '</button></form>';

		$o .= self::other_html() . Songpress_Ccli_Unpaid::html();

		// Step 2
		$last = get_option( self::LAST );
		$o   .= '<h3 id="sp-rc-result">' . esc_html__( '2. Reconcile the whole catalog', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Takes a backup, then: moves every DistroKid line to the work that holds its ISRC, gives versions the ISRCs their sales carry, moves songwriter money paid for another song\'s title to Misc income, and merges leftover versions into their song\'s release. Nothing is deleted that a person typed.', 'songpress' ) . '</p>';
		$o   .= '<form method="post" id="sp-rc-go" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_reconcile', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_reconcile"><button class="spe-save" type="submit">' . esc_html__( 'Reconcile everything', 'songpress' ) . '</button></form>';
		if ( $kept ) {
			$o .= '<p class="spe-help">' . esc_html__( 'Or redo the money from the kept statement lines first (as if every statement were loaded again), then reconcile. Use this after fixing titles, ISRCs or Other titles on works.', 'songpress' ) . '</p><form method="post" id="sp-rc-rebuild" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_rebuild', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_rebuild"><button class="spe-btn" type="submit">' . esc_html__( 'Rebuild from kept statements', 'songpress' ) . '</button></form>';
		}
		if ( is_array( $last ) ) {
			$o .= '<div class="notice notice-' . ( isset( $_GET['rc_done'] ) ? 'success' : 'info' ) . '"><p>' . esc_html( sprintf( /* translators: 1: time, 2: lines, 3: money, 4: codes, 5: misc money, 6: versions */ __( 'Last reconcile %1$s UTC: %2$d sales lines moved to their ISRC\'s work (%3$s), %4$d ISRCs added to versions, %5$s moved to Misc income, %6$d leftover versions merged.', 'songpress' ), $last['at'], (int) $last['moved'], Songpress_Money::money( (float) $last['moved_amt'] ), (int) $last['learned'], Songpress_Money::money( (float) $last['misc'] ), (int) $last['merged'] ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}

		// What is left for a person
		$left = Songpress_Isrc::report_html();
		$o   .= self::missing_html();
		$o   .= '<h3>' . esc_html__( 'Left for you', 'songpress' ) . '</h3>' . ( '' !== $left ? $left : '<p class="spe-help">' . esc_html__( 'Nothing: every statement line matched a work.', 'songpress' ) . '</p>' );
		return $o . self::ascap_html() . self::mlc_html() . self::ccli_html() . Songpress_Uploads::pdf_script() . '<script src="' . esc_url( SONGPRESS_URL . 'assets/reconcile.js?ver=' . SONGPRESS_VERSION ) . '"></script></div>';
	}
}
