<?php
/**
 * Settings > Reconcile (Adam, 2026-12-15): reload every statement, then check the whole catalog in one go.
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
		wp_safe_redirect( add_query_arg( 'm_ok', rawurlencode( sprintf( /* translators: 1: codes, 2: groups, 3: fixes */ __( 'Read %1$d MLC works. %2$d works are at The MLC more than once, %3$d codes need their ISWC fixed.', 'songpress' ), $codes, count( $m['merge'] ), count( $m['fix'] ) ) ), $back ) . '#sp-mlc' );
		exit;
	}

	const MLC = 'songpress_mlc_works';

	/** Remember each MLC song code on an MLC statement: title, ISWC, ISRCs and money per quarter (a reload replaces its quarter). */
	public static function keep_mlc( array $lines ) {
		$all = get_option( self::MLC, array() );
		$all = is_array( $all ) ? $all : array();
		$qs  = array();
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

	/** Every ISWC and MLC code SongPress holds, by family: [ iswc => family, mlc code => family, family => [iswc, mlc, serial title] ]. */
	private static function codes() {
		global $wpdb;
		$it  = Songpress_Install::table( 'identifiers' );
		$t   = Songpress_Install::table( 'songs' );
		$out = array( 'iswc' => array(), 'mlc' => array(), 'fam' => array() );
		foreach ( (array) $wpdb->get_results( "SELECT i.kind, i.value, s.family_id, s.serial, s.title, s.version_no FROM {$it} i JOIN {$t} s ON s.id = i.song_id WHERE i.kind IN ('iswc','mlc') AND TRIM(i.value) <> '' ORDER BY s.version_no" ) as $r ) { // phpcs:ignore WordPress.DB
			$v = 'iswc' === $r->kind ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $r->value ) ) : strtoupper( trim( $r->value ) );
			$f = (int) $r->family_id;
			$out[ $r->kind ][ $v ] = $f;
			if ( ! isset( $out['fam'][ $f ] ) ) {
				$out['fam'][ $f ] = array( 'iswc' => '', 'mlc' => '', 'name' => preg_replace( '/-\d+$/', '', (string) $r->serial ) . ' ' . $r->title );
			}
			if ( '' === $out['fam'][ $f ][ $r->kind ] ) {
				$out['fam'][ $f ][ $r->kind ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Duplicate works at The MLC (Adam, 2026-12-15): song codes that share an ISWC, or that are the same SongPress work,
	 * and codes whose ISWC is missing or differs from the one SongPress holds. Returns groups to merge and fixes.
	 */
	public static function mlc_issues() {
		$all = get_option( self::MLC, array() );
		$all = is_array( $all ) ? $all : array();
		if ( ! $all ) {
			return array( 'merge' => array(), 'fix' => array(), 'codes' => 0 );
		}
		$have = self::codes();
		list( $isr, $tit ) = Songpress_Money::lookups();
		$fam_of = function ( $c, $w ) use ( $have, $isr, $tit ) {
			if ( isset( $have['mlc'][ $c ] ) ) {
				return $have['mlc'][ $c ];
			}
			if ( '' !== $w['iswc'] && isset( $have['iswc'][ $w['iswc'] ] ) ) {
				return $have['iswc'][ $w['iswc'] ];
			}
			foreach ( array_keys( (array) $w['isrc'] ) as $i ) {
				if ( isset( $isr[ $i ] ) ) {
					$s = Songpress_Songs::get( (int) $isr[ $i ] );
					if ( $s ) {
						return (int) $s->family_id;
					}
				}
			}
			$id = $tit[ Songpress_Money::norm_title( $w['title'] ) ] ?? 0;
			$s  = $id ? Songpress_Songs::get( (int) $id ) : null;
			return $s ? (int) $s->family_id : 0;
		};
		$groups = array(); // key => codes
		foreach ( $all as $c => $w ) {
			$f = $fam_of( $c, $w );
			$k = $f ? 'f' . $f : ( '' !== $w['iswc'] ? 'i' . $w['iswc'] : 't' . Songpress_Money::norm_title( $w['title'] ) );
			$groups[ $k ][] = $c;
		}
		foreach ( $all as $c => $w ) { // codes that share an ISWC but landed in different groups join up
			if ( '' === $w['iswc'] ) {
				continue;
			}
			$ks = array();
			foreach ( $groups as $k => $cs ) {
				foreach ( $cs as $x ) {
					if ( $all[ $x ]['iswc'] === $w['iswc'] ) {
						$ks[ $k ] = 1;
					}
				}
			}
			if ( count( $ks ) > 1 ) {
				$ks   = array_keys( $ks );
				$main = array_shift( $ks );
				foreach ( $ks as $k ) {
					$groups[ $main ] = array_values( array_unique( array_merge( $groups[ $main ], $groups[ $k ] ) ) );
					unset( $groups[ $k ] );
				}
			}
		}
		$merge = array();
		$fix   = array();
		foreach ( $groups as $k => $cs ) {
			$f    = 'f' === $k[0] ? (int) substr( $k, 1 ) : 0;
			$mine = $f && isset( $have['fam'][ $f ] ) ? $have['fam'][ $f ] : array( 'iswc' => '', 'mlc' => '', 'name' => '' );
			if ( '' === $mine['name'] && $f ) {
				$s            = Songpress_Songs::get( $f );
				$mine['name'] = $s ? preg_replace( '/-\d+$/', '', (string) $s->serial ) . ' ' . $s->title : '';
			}
			$iswc = '' !== $mine['iswc'] ? $mine['iswc'] : '';
			if ( '' === $iswc ) { // the ISWC most of the codes carry
				$n = array_count_values( array_filter( array_map( function ( $c ) use ( $all ) { return $all[ $c ]['iswc']; }, $cs ) ) );
				arsort( $n );
				$iswc = (string) key( $n );
			}
			if ( count( $cs ) > 1 ) {
				usort( $cs, function ( $a, $b ) use ( $all, $mine ) {
					if ( $a === $mine['mlc'] || $b === $mine['mlc'] ) {
						return $a === $mine['mlc'] ? -1 : 1;
					}
					return array_sum( $all[ $b ]['q'] ) <=> array_sum( $all[ $a ]['q'] );
				} );
				$rows = array();
				foreach ( $cs as $c ) {
					$rows[] = array( $c, $all[ $c ]['title'], $all[ $c ]['iswc'], array_keys( (array) $all[ $c ]['isrc'] ), array_sum( $all[ $c ]['q'] ) );
				}
				$merge[] = array( 'work' => $mine['name'], 'iswc' => $iswc, 'keep' => $cs[0], 'codes' => $rows );
				if ( '' !== $mine['iswc'] && $all[ $cs[0] ]['iswc'] !== $mine['iswc'] ) { // the code kept must carry the right ISWC too
					$fix[] = array( 'work' => $mine['name'], 'code' => $cs[0], 'title' => $all[ $cs[0] ]['title'], 'has' => $all[ $cs[0] ]['iswc'], 'want' => $mine['iswc'] );
				}
			} elseif ( '' !== $mine['iswc'] && $all[ $cs[0] ]['iswc'] !== $mine['iswc'] ) {
				$fix[] = array( 'work' => $mine['name'], 'code' => $cs[0], 'title' => $all[ $cs[0] ]['title'], 'has' => $all[ $cs[0] ]['iswc'], 'want' => $mine['iswc'] );
			}
		}
		return array( 'merge' => $merge, 'fix' => $fix, 'codes' => count( $all ) );
	}

	/** The message to The MLC, ready to copy. */
	public static function mlc_message( array $m ) {
		$who = function_exists( 'wp_get_current_user' ) ? (string) wp_get_current_user()->display_name : '';
		$t   = "Hello MLC team,\n\nI found duplicate and mismatched works in my catalog that I cannot change in the Portal editor. Please update them as follows.\n";
		if ( $m['merge'] ) {
			$t .= "\nDUPLICATE WORKS (please merge each group into the first song code listed, and move any claims, shares and matched recordings to it):\n";
			$i  = 0;
			foreach ( $m['merge'] as $g ) {
				++$i;
				$t .= "\n" . $i . '. ' . ( '' !== $g['codes'][0][1] ? $g['codes'][0][1] : $g['work'] ) . ( '' !== $g['iswc'] ? ' (ISWC ' . self::iswc_fmt( $g['iswc'] ) . ')' : '' ) . "\n";
				foreach ( $g['codes'] as $n => $c ) {
					$t .= '   ' . ( 0 === $n ? 'Keep:  ' : 'Merge: ' ) . $c[0] . ' "' . $c[1] . '"' . ( '' !== $c[2] ? ' ISWC ' . self::iswc_fmt( $c[2] ) : ' no ISWC' ) . ( $c[3] ? ' ISRC ' . implode( ', ', array_slice( $c[3], 0, 4 ) ) : '' ) . "\n";
				}
			}
		}
		if ( $m['fix'] ) {
			$t .= "\nWRONG OR MISSING ISWC:\n";
			foreach ( $m['fix'] as $f ) {
				$t .= '- ' . $f['code'] . ' "' . $f['title'] . '": ISWC should be ' . self::iswc_fmt( $f['want'] ) . ( '' !== $f['has'] ? ' (now ' . self::iswc_fmt( $f['has'] ) . ')' : ' (now blank)' ) . "\n";
			}
		}
		return $t . "\nThank you,\n" . ( '' !== $who ? $who : '[your name]' ) . "\n[your MLC member / IPI number]\n";
	}

	private static function iswc_fmt( $c ) {
		return preg_match( '/^T(\d{3})(\d{3})(\d{3})(\d)$/', $c, $m ) ? 'T-' . $m[1] . '.' . $m[2] . '.' . $m[3] . '-' . $m[4] : $c;
	}

	private static function mlc_html() {
		$m = self::mlc_issues();
		$o = '<h3 id="sp-mlc">' . esc_html__( '4. Duplicate works at The MLC', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Load the works list from the MLC Portal (Works, export all). It says what The MLC holds now, so it is checked as well as the song codes on your statements, also works that never paid.', 'songpress' ) . '</p>'
			. '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_mlc_works', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_mlc_works"><input type="file" name="file[]" multiple accept=".csv,.tsv,.txt" required> <button class="spe-save" type="submit">' . esc_html__( 'Load MLC works', 'songpress' ) . '</button></form>';
		if ( ! $m['codes'] ) {
			return $o . '<p class="spe-help">' . esc_html__( 'Load the MLC works list here, or your MLC statements above, and this lists works The MLC holds twice.', 'songpress' ) . '</p>';
		}
		if ( ! $m['merge'] && ! $m['fix'] ) {
			return $o . '<p class="spe-help">' . esc_html( sprintf( /* translators: %d: codes */ __( 'None found among %d MLC song codes on your statements.', 'songpress' ), $m['codes'] ) ) . '</p>';
		}
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: groups, 2: fixes, 3: codes */ __( '%1$d works appear under more than one MLC song code, and %2$d codes have a missing or different ISWC (from %3$d codes on your statements). The code kept is the one saved on the work in SongPress, else the one with the most money.', 'songpress' ), count( $m['merge'] ), count( $m['fix'] ), $m['codes'] ) ) . '</p>';
		if ( $m['merge'] ) {
			$o .= '<table class="spe-moneyt"><thead><tr><th>' . esc_html__( 'Work', 'songpress' ) . '</th><th>' . esc_html__( 'MLC song code', 'songpress' ) . '</th><th>' . esc_html__( 'Title at MLC', 'songpress' ) . '</th><th>ISWC</th><th class="r">' . esc_html__( 'Paid', 'songpress' ) . '</th></tr></thead><tbody>';
			foreach ( $m['merge'] as $g ) {
				foreach ( $g['codes'] as $n => $c ) {
					$o .= '<tr><td>' . ( 0 === $n ? esc_html( $g['work'] ) : '' ) . '</td><td>' . esc_html( $c[0] ) . ' <small>' . ( 0 === $n ? esc_html__( 'keep', 'songpress' ) : esc_html__( 'merge', 'songpress' ) ) . '</small></td><td>' . esc_html( $c[1] ) . '</td><td>' . esc_html( '' !== $c[2] ? self::iswc_fmt( $c[2] ) : '—' ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $c[4] ) ) . '</td></tr>';
				}
			}
			$o .= '</tbody></table>';
		}
		$o .= '<p><b>' . esc_html__( 'Message to send to The MLC', 'songpress' ) . '</b> <button type="button" class="spe-btn" onclick="var t=document.getElementById(\'sp-mlc-msg\');t.select();navigator.clipboard&&navigator.clipboard.writeText(t.value);this.textContent=\'' . esc_js( __( 'Copied', 'songpress' ) ) . '\'">' . esc_html__( 'Copy', 'songpress' ) . '</button></p><textarea id="sp-mlc-msg" rows="16" style="width:100%;font-family:monospace">' . esc_textarea( self::mlc_message( $m ) ) . '</textarea>';
		return $o;
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$me  = esc_attr( add_query_arg( 'sp_page', 'reconcile', Songpress_Editor::list_url() ) );
		$o   = '<div class="songpress sp-app sp-editor sp-money spu" id="sp-rc" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-step="' . esc_attr( wp_create_nonce( 'songpress_rc_step' ) ) . '" data-start="' . esc_attr( wp_create_nonce( 'songpress_rc_start' ) ) . '"><div class="spe-top"><h2>' . esc_html__( 'Reconcile', 'songpress' ) . '</h2></div>';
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

		// Step 1
		$have = self::loaded();
		$o   .= '<h3>' . esc_html__( '1. Load statements', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Pick the source, then choose all of its files at once (hold Shift or Command). Each quarter in the files replaces what that source held for it, so loading everything again is safe. Do one source at a time.', 'songpress' ) . ' ' . esc_html( sprintf( /* translators: %s: size */ __( 'This server takes up to %s in one upload.', 'songpress' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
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
		$o .= '</select></label> <label class="spu-q">' . esc_html__( 'Quarter (only for PDFs or files without dates)', 'songpress' ) . ' <input type="text" name="quarter" placeholder="2026 Q2" size="9"></label> '
			. '<input type="file" name="file[]" multiple accept=".csv,.tsv,.txt,.pdf" required> <button class="spe-save" type="submit">' . esc_html__( 'Load statements', 'songpress' ) . '</button></form>';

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
		$o   .= '<h3>' . esc_html__( 'Left for you', 'songpress' ) . '</h3>' . ( '' !== $left ? $left : '<p class="spe-help">' . esc_html__( 'Nothing: every statement line matched a work.', 'songpress' ) . '</p>' );
		return $o . self::ascap_html() . self::mlc_html() . '<script src="' . esc_url( SONGPRESS_URL . 'assets/reconcile.js?ver=' . SONGPRESS_VERSION ) . '"></script></div>';
	}
}
