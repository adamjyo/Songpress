<?php
/**
 * Settings > Tools > Corrections (Adam, 2026-12-15): what Reconcile found in the uploads that the works lack, as a list to
 * check, edit and apply. Codes go on the work (an ISRC on the version you pick, other codes on the original); songs
 * that are not in SongPress become a new work, or an Other title of a work you name by its number. Only ticked rows
 * change, a backup is taken first, and every change is written to the work's history.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Corrections {

	const KINDS = array( 'ISRC' => 'isrc', 'ISWC' => 'iswc', 'MLC song code' => 'mlc', 'ASCAP work ID' => 'ascap', 'CCLI number' => 'ccli' );

	public static function init() {
		add_action( 'admin_post_songpress_corrections', array( __CLASS__, 'handle' ) );
	}

	/** The family's works: id => "NNNN-VV Title". */
	private static function family( $fam ) {
		global $wpdb;
		$t    = Songpress_Install::table( 'songs' );
		$it   = Songpress_Install::table( 'identifiers' );
		$out  = array();
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, serial, title, version_no, status, release_date, release_title FROM {$t} WHERE family_id = %d ORDER BY version_no", (int) $fam ) ); // phpcs:ignore WordPress.DB
		$isrc   = array();
		$labels = Songpress_Songs::statuses();
		if ( $rows ) {
			$ids = implode( ',', array_map( function ( $r ) { return (int) $r->id; }, $rows ) );
			foreach ( (array) $wpdb->get_results( "SELECT song_id, value FROM {$it} WHERE kind = 'isrc' AND song_id IN ({$ids}) AND TRIM(value) <> ''" ) as $i ) { // phpcs:ignore WordPress.DB
				$isrc[ (int) $i->song_id ][] = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $i->value ) );
			}
		}
		foreach ( $rows as $r ) {
			$bits = array( isset( $isrc[ (int) $r->id ] ) ? 'ISRC ' . implode( ', ', array_unique( $isrc[ (int) $r->id ] ) ) : __( 'no ISRC', 'songpress' ) );
			if ( '' !== (string) $r->status ) {
				$bits[] = $labels[ $r->status ] ?? ucwords( str_replace( array( '_', '-' ), ' ', (string) $r->status ) );
			}
			if ( '' !== (string) $r->release_date && '0000-00-00' !== substr( (string) $r->release_date, 0, 10 ) ) {
				$bits[] = substr( (string) $r->release_date, 0, 10 );
			}
			if ( '' !== (string) $r->release_title && $r->release_title !== $r->title ) {
				$bits[] = '"' . $r->release_title . '"';
			}
			$out[ (int) $r->id ] = array( $r->serial . ' ' . $r->title, (int) $r->version_no, implode( ' · ', $bits ) );
		}
		return $out;
	}

	/** Add one code to a work, unless it is already there. Returns true when added. */
	public static function add_code( $song_id, $kind, $value ) {
		global $wpdb;
		$it    = Songpress_Install::table( 'identifiers' );
		$value = trim( (string) $value );
		if ( ! $song_id || '' === $value || ! in_array( $kind, self::KINDS, true ) ) {
			return false;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$it} WHERE song_id = %d AND kind = %s AND value = %s", (int) $song_id, $kind, $value ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		if ( 'isrc' === $kind ) { // one ISRC, one work, however it is typed
			if ( in_array( (int) $song_id, Songpress_Isrc::holders()[ Songpress_Isrc::norm( $value ) ] ?? array(), true ) || Songpress_Isrc::other_holder( $value, (int) $song_id ) ) {
				return false;
			}
			Songpress_Isrc::off_root( $value, (int) $song_id );
		}
		if ( ! in_array( $kind, Songpress_Songs::RELEASE_IDENTIFIERS, true ) ) { // one set for an original and its ordinary versions
			$has = array();
			foreach ( Songpress_Songs::identifiers( (int) $song_id ) as $i ) {
				if ( $kind === $i->kind ) {
					$has[] = (string) $i->value;
				}
			}
			Songpress_Songs::set_work_codes( (int) $song_id, array( $kind => array_merge( $has, array( $value ) ) ) );
			Songpress_Songs::sync_shared( (int) $song_id );
			return true;
		}
		Songpress_MoneyFollows::watch( Songpress_Songs::get( (int) $song_id ) );
		$wpdb->insert( $it, array( 'song_id' => (int) $song_id, 'kind' => $kind, 'value' => substr( $value, 0, 64 ) ) );
		Songpress_MoneyFollows::saved( (int) $song_id );
		Songpress_History::log( (int) $song_id, 'codes', array( 'after' => $kind . ' ' . $value . ' (Corrections)' ) );
		return true;
	}

	/** Add a title to a work's Other titles. A version's are its original's, so it goes there. */
	public static function add_title( $song_id, $title ) {
		$s = Songpress_Songs::get( (int) $song_id );
		if ( $s && in_array( 'alt_titles', Songpress_Songs::locked( $s ), true ) ) {
			$s = Songpress_Songs::get( Songpress_Songs::original_id( (int) $s->family_id ) );
		}
		if ( ! $s || '' === trim( $title ) ) {
			return false;
		}
		$have = array_map( array( 'Songpress_Money', 'norm_title' ), array_merge( array( $s->title ), preg_split( '/[\r\n;|]+/', (string) $s->alt_titles ) ) );
		if ( in_array( Songpress_Money::norm_title( $title ), $have, true ) ) {
			return false;
		}
		Songpress_Songs::update( (int) $s->id, array( 'alt_titles' => trim( trim( (string) $s->alt_titles ) . "\n" . trim( $title ) ) ) );
		Songpress_Songs::sync_shared( (int) $s->id );
		return true;
	}

	/** A work's original by its number (0012 or 0012-01 both find 0012's family). */
	private static function by_serial( $serial ) {
		global $wpdb;
		$t      = Songpress_Install::table( 'songs' );
		$serial = trim( (string) $serial );
		if ( '' === $serial ) {
			return null;
		}
		$s = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE serial = %s", $serial ) ); // phpcs:ignore WordPress.DB
		if ( ! $s && preg_match( '/^\d+$/', $serial ) ) {
			$s = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE serial = %s", str_pad( $serial, 4, '0', STR_PAD_LEFT ) ) ); // phpcs:ignore WordPress.DB
		}
		return $s;
	}

	/**
	 * Apply the ticked rows. $codes: [ [song_id, kind, value], ... ]. $songs: [ [title, serial or '', iswc, codes...], ... ].
	 * A song whose ISWC, MLC, ASCAP or CCLI number a work already has is not added again, unless its row says 'new'. Returns counts.
	 */
	public static function apply( array $codes, array $songs ) {
		$r = array( 'codes' => 0, 'titles' => 0, 'works' => 0, 'skipped' => array() );
		foreach ( $codes as $c ) {
			$isrc   = 'isrc' === strtolower( trim( (string) $c[1] ) );
			$mine   = $isrc && in_array( (int) $c[0], Songpress_Isrc::holders()[ Songpress_Isrc::norm( $c[2] ) ] ?? array(), true );
			$holder = $isrc && ! $mine ? Songpress_Isrc::other_holder( $c[2], abs( (int) $c[0] ) ) : 0;
			if ( $holder ) { // one ISRC, one work: say who has it, and make no empty version for it
				$r['skipped'][] = Songpress_Isrc::taken_text( trim( (string) $c[2] ), $holder );
				continue;
			}
			if ( (int) $c[0] < 0 ) { // a new version of that work, for a release code
				$v = Songpress_Songs::create_version( -(int) $c[0], get_current_user_id() );
				if ( ! $v || is_wp_error( $v ) ) {
					continue;
				}
				Songpress_Songs::update( (int) $v, array( 'status' => 'released' ) );
				$c[0] = (int) $v;
			}
			if ( self::add_code( (int) $c[0], (string) $c[1], (string) $c[2] ) ) {
				++$r['codes'];
			}
		}
		$near = $songs ? Songpress_Merge::finder() : null;
		foreach ( $songs as $s ) {
			$title = trim( (string) $s['title'] );
			if ( '' === $title ) {
				continue;
			}
			$its = array();
			foreach ( Songpress_Merge::sorted_codes( array_map( function ( $v ) { return array( (string) $v ); }, array_intersect_key( $s, Songpress_Merge::KINDS ) ) ) as $k => $vals ) { // an MLC number in the ASCAP field goes to MLC
				$its[ $k ] = 'iswc' === $k ? Songpress_Reconcile::iswc_fmt( (string) key( $vals ) ) : reset( $vals );
			}
			if ( '' !== trim( (string) $s['serial'] ) ) {
				$w = self::by_serial( $s['serial'] );
				if ( ! $w ) {
					$r['skipped'][] = $title . ' (' . $s['serial'] . ' ' . __( 'not found', 'songpress' ) . ')';
					continue;
				}
				$root = (int) $w->family_id ? self::root( (int) $w->family_id ) : (int) $w->id;
				$root = $root ? $root : (int) $w->id;
				if ( self::add_title( $root, $title ) ) {
					++$r['titles'];
				}
				$has = array_column( Songpress_Songs::identifiers( $root ), 'value', 'kind' );
				foreach ( $its as $k => $v ) { // and the numbers that work has none of
					if ( '' === trim( (string) ( $has[ $k ] ?? '' ) ) && self::add_code( $root, $k, $v ) ) {
						++$r['codes'];
					}
				}
				continue;
			}
			$hit = empty( $s['new'] ) ? $near( $title, $its ) : null;
			if ( $hit && 'title' !== $hit['by'] ) {
				$r['skipped'][] = sprintf( /* translators: 1: title, 2: such as ISWC, 3: serial and title */ __( '%1$s (same %2$s as %3$s, so no new work was made)', 'songpress' ), $title, Songpress_Merge::KINDS[ $hit['by'] ], $hit['serial'] . ' ' . $hit['title'] );
				continue;
			}
			$id = Songpress_Songs::create( array( 'title' => $title ), get_current_user_id() );
			if ( ! $id || is_wp_error( $id ) ) {
				$r['skipped'][] = $title;
				continue;
			}
			++$r['works'];
			foreach ( $its as $k => $v ) {
				self::add_code( (int) $id, $k, $v );
			}
		}
		if ( class_exists( 'Songpress_Audit' ) ) {
			Songpress_Audit::log( 'songs', 'Corrections applied', '', $r['codes'] || $r['titles'] || $r['works'] ? array( 'codes' => $r['codes'], 'other titles' => $r['titles'], 'new works' => $r['works'] ) : array() );
		}
		return $r;
	}

	private static function root( $fam ) {
		global $wpdb;
		$t = Songpress_Install::table( 'songs' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE family_id = %d AND version_no = 0", (int) $fam ) ); // phpcs:ignore WordPress.DB
	}

	public static function handle() {
		check_admin_referer( 'songpress_corrections' );
		if ( ! Songpress_Caps::can( 'money' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$in    = isset( $_POST['c'] ) && is_array( $_POST['c'] ) ? wp_unslash( $_POST['c'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$sn    = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$codes = array();
		foreach ( $in as $c ) {
			if ( ! empty( $c['on'] ) ) {
				$codes[] = array( (int) ( $c['song'] ?? 0 ), sanitize_key( $c['kind'] ?? '' ), sanitize_text_field( $c['value'] ?? '' ) );
			}
		}
		$songs = array();
		foreach ( $sn as $s ) {
			if ( ! empty( $s['on'] ) ) {
				$songs[] = array( 'title' => sanitize_text_field( $s['title'] ?? '' ), 'serial' => sanitize_text_field( $s['serial'] ?? '' ), 'iswc' => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $s['iswc'] ?? '' ) ) ), 'mlc' => sanitize_text_field( $s['mlc'] ?? '' ), 'ascap' => sanitize_text_field( $s['ascap'] ?? '' ), 'ccli' => sanitize_text_field( $s['ccli'] ?? '' ), 'new' => ! empty( $s['new'] ) );
			}
		}
		$back = add_query_arg( 'sp_page', 'corrections', Songpress_Editor::list_url() );
		if ( ! $codes && ! $songs ) {
			wp_safe_redirect( add_query_arg( 'm_err', rawurlencode( __( 'Tick the rows to apply.', 'songpress' ) ), $back ) );
			exit;
		}
		if ( class_exists( 'Songpress_Backup' ) ) {
			Songpress_Backup::snapshot( 'before corrections' );
		}
		$r = self::apply( $codes, $songs );
		if ( $r['codes'] && class_exists( 'Songpress_Isrc' ) ) {
			Songpress_Isrc::fix_all(); // new ISRCs pull their sales lines over
		}
		$msg = sprintf( /* translators: 1: codes, 2: titles, 3: works */ __( 'Applied: %1$d codes added, %2$d Other titles added, %3$d new works. Press Rebuild from kept statements on Reconcile to count the money they now match.', 'songpress' ), $r['codes'], $r['titles'], $r['works'] );
		if ( $r['skipped'] ) {
			$msg .= ' ' . __( 'Skipped:', 'songpress' ) . ' ' . implode( '; ', $r['skipped'] );
		}
		wp_safe_redirect( add_query_arg( 'm_ok', rawurlencode( $msg ), $back ) );
		exit;
	}

	/** What the uploads say about one code row: the title and artist there, the quarters and how many lines. */
	private static function upload_detail( array $c ) {
		$bits = array( '"' . (string) $c[4] . '"' );
		$who  = '' !== (string) ( $c[11] ?? '' ) ? self::artist( (string) $c[11] ) : '';
		if ( '' !== $who ) {
			/* translators: %s: artist */
			$bits[] = sprintf( __( 'by %s', 'songpress' ), $who );
		}
		if ( '' !== (string) ( $c[8] ?? '' ) ) {
			$bits[] = $c[8] === $c[9] ? $c[8] : $c[8] . '–' . $c[9];
		}
		if ( ! empty( $c[10] ) ) {
			/* translators: %d: statement lines */
			$bits[] = sprintf( _n( '%d line', '%d lines', (int) $c[10], 'songpress' ), (int) $c[10] );
		}
		return implode( '<br>', array_map( 'esc_html', $bits ) );
	}

	/** The artist a statement names for an ISRC (DistroKid's Artist column), from the kept lines. */
	private static function artist( $isrc ) {
		global $wpdb;
		$t   = Songpress_Install::table( 'statement_lines' );
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT row_data FROM {$t} WHERE isrc = %s AND row_data LIKE %s LIMIT 1", $isrc, '%rtist%' ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) json_decode( (string) $raw, true ) as $k => $v ) {
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) && preg_match( '/^(artist|artist name|performer)$/i', trim( (string) $k ) ) ) {
				return trim( (string) $v );
			}
		}
		return '';
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'money' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$o = '<div class="songpress sp-app sp-editor sp-money spu"><div class="spe-top"><h2>' . esc_html__( 'Corrections', 'songpress' ) . '</h2></div>';
		foreach ( array( 'm_ok' => 'notice-success', 'm_err' => 'notice-error' ) as $k => $cls ) {
			if ( ! empty( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$o .= '<div class="notice ' . $cls . '"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		$m = Songpress_Reconcile::missing();
		$o .= '<p class="spe-help">' . esc_html__( 'What your statements and works lists say that your works do not have yet. Check each row, change the value or where it goes if needed, tick it, and press Apply. Only ticked rows change; a backup is taken first.', 'songpress' ) . '</p>';
		if ( ! $m['codes'] && ! $m['songs'] ) {
			return $o . '<p class="spe-help">' . esc_html__( 'Nothing to correct. Load statements and works lists on Reconcile to check again.', 'songpress' ) . '</p></div>';
		}
		$o .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_corrections', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_corrections">';
		$tick = function ( $sel ) {
			return '<input type="checkbox" class="' . esc_attr( ltrim( $sel, '.' ) ) . '-all" title="' . esc_attr__( 'Tick all', 'songpress' ) . '" onclick="document.querySelectorAll(\'' . $sel . '\').forEach(function(x){x.checked=this.checked}.bind(this))">';
		};
		if ( $m['codes'] ) {
			$o .= '<h3>' . esc_html( sprintf( /* translators: %d: rows */ __( 'Codes your works are missing (%d)', 'songpress' ), count( $m['codes'] ) ) ) . '</h3><p class="spe-help">' . esc_html__( 'An ISRC belongs to a release: pick the version it goes on. Other codes go on the work and are shared by its versions. More than one MLC song code for one work means The MLC has it twice: add the one to keep.', 'songpress' ) . '</p><table class="spe-moneyt sp-cx-t"><thead><tr><th>' . $tick( '.sp-cx-c' ) . '</th><th>' . esc_html__( 'Work', 'songpress' ) . '</th><th>' . esc_html__( 'Code', 'songpress' ) . '</th><th>' . esc_html__( 'Value', 'songpress' ) . '</th><th>' . esc_html__( 'Goes on', 'songpress' ) . '</th><th>' . esc_html__( 'Found in', 'songpress' ) . '</th><th>' . esc_html__( 'In the uploads', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Paid', 'songpress' ) . '</th></tr></thead><tbody>';
			$fams = array();
			foreach ( $m['codes'] as $i => $c ) {
				$kind = self::KINDS[ $c[1] ] ?? '';
				if ( '' === $kind ) {
					continue;
				}
				$f    = (int) $c[6];
				$fams[ $f ] = $fams[ $f ] ?? self::family( $f );
				$on   = '';
				$root = 0;
				foreach ( $fams[ $f ] as $id => $v ) {
					if ( 0 === $v[1] ) {
						$root = $id;
					}
				}
				$target = 'isrc' === $kind ? (int) $c[5] : ( $root ? $root : (int) $c[5] );
				if ( 'isrc' === $kind ) { // an original holds no release: versions only, or a new version
					$on = '<select name="c[' . $i . '][song]">';
					foreach ( $fams[ $f ] as $id => $v ) {
						if ( $v[1] > 0 ) {
							$on .= '<option value="' . (int) $id . '"' . selected( $id, $target, false ) . '>' . esc_html( $v[0] . ' · ' . $v[2] ) . '</option>';
						}
					}
					$on .= '<option value="-' . (int) ( $root ? $root : $c[5] ) . '">' . esc_html__( 'A new version (Released)', 'songpress' ) . '</option></select>';
				} else {
					$on = '<input type="hidden" name="c[' . $i . '][song]" value="' . (int) $target . '">' . esc_html( $fams[ $f ][ $target ][0] ?? '' );
				}
				$o .= '<tr><td><input type="checkbox" class="sp-cx-c" name="c[' . $i . '][on]" value="1"><input type="hidden" name="c[' . $i . '][kind]" value="' . esc_attr( $kind ) . '"></td><td>' . esc_html( $c[0] ) . ( Songpress_Money::norm_title( $c[4] ) !== Songpress_Money::norm_title( preg_replace( '/^\S+\s/', '', $c[0] ) ) ? '<br><small>' . esc_html( sprintf( /* translators: %s: title */ __( 'as "%s"', 'songpress' ), $c[4] ) ) . '</small>' : '' ) . '</td><td>' . esc_html( $c[1] ) . '</td><td><input type="text" name="c[' . $i . '][value]" value="' . esc_attr( $c[2] ) . '" size="16"></td><td>' . $on . '</td><td>' . esc_html( implode( ', ', array_keys( $c[3] ) ) ) . '</td><td>' . self::upload_detail( $c ) . '</td><td class="r">' . esc_html( Songpress_Money::money( (float) ( $c[7] ?? 0 ) ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		if ( $m['songs'] ) {
			$o .= '<h3>' . esc_html( sprintf( /* translators: %d: rows */ __( 'Songs that are not in SongPress (%d)', 'songpress' ), count( $m['songs'] ) ) ) . '</h3><p class="spe-help">' . esc_html__( 'Leave "Other title of" empty to add the song as a new work (with its ISWC and codes). Or type the number of the work it really is (like 0013): the title is added to that work\'s Other titles, so its money matches from now on. The closest song SongPress has is shown, by its numbers first, then by its title. Edit the title first if needed.', 'songpress' ) . '</p><table class="spe-moneyt sp-cx-t"><thead><tr><th>' . $tick( '.sp-cx-s' ) . '</th><th>' . esc_html__( 'Title', 'songpress' ) . '</th><th>' . esc_html__( 'Other title of', 'songpress' ) . '</th><th>' . esc_html__( 'Found in', 'songpress' ) . '</th><th>ISWC</th><th>' . esc_html__( 'Codes there', 'songpress' ) . '</th><th class="r">' . esc_html__( 'Paid', 'songpress' ) . '</th></tr></thead><tbody>';
			$near = Songpress_Merge::finder();
			foreach ( $m['songs'] as $i => $s ) {
				$src   = array_keys( $s['src'] );
				$iswc  = (string) ( array_keys( $s['iswc'] )[0] ?? '' );
				$codes = array_keys( $s['code'] );
				$its   = array_map( 'array_keys', $s['codes'] );
				$hid   = '';
				foreach ( $its as $ck => $vals ) { // each number under the society that gave it
					$hid .= '<input type="hidden" name="s[' . $i . '][' . $ck . ']" value="' . esc_attr( $vals[0] ) . '">';
				}
				$hit  = $near( $s['title'], $its + array( 'iswc' => array_keys( $s['iswc'] ) ) );
				$sure = $hit && 'title' !== $hit['by'];
				$tell = '';
				if ( $sure ) {
					$tell = '<small class="sp-cx-near">' . esc_html( sprintf( /* translators: 1: such as ISWC, 2: serial and title */ __( 'Same %1$s as %2$s', 'songpress' ), Songpress_Merge::KINDS[ $hit['by'] ], $hit['serial'] . ' ' . $hit['title'] ) ) . '<br><label><input type="checkbox" name="s[' . $i . '][new]" value="1" onclick="if(this.checked){this.closest(\'td\').querySelector(\'input[type=text]\').value=\'\'}"> ' . esc_html__( 'No, it is a new song', 'songpress' ) . '</label></small>';
				} elseif ( $hit ) {
					$tell = '<small class="sp-cx-near">' . esc_html( sprintf( /* translators: %s: serial and title */ __( 'Close title: %s', 'songpress' ), $hit['serial'] . ' ' . $hit['title'] ) ) . ' <button type="button" class="spe-btn" onclick="var r=this.closest(\'tr\');this.closest(\'td\').querySelector(\'input[type=text]\').value=\'' . esc_attr( $hit['serial'] ) . '\';r.querySelector(\'input[type=checkbox]\').checked=true">' . esc_html__( 'Use it', 'songpress' ) . '</button></small>';
				}
				$o .= '<tr><td><input type="checkbox" class="' . ( $hit && ! $sure ? 'sp-cx-look' : 'sp-cx-s' ) . '" name="s[' . $i . '][on]" value="1">' . $hid . '<input type="hidden" name="s[' . $i . '][iswc]" value="' . esc_attr( $iswc ) . '"></td><td><input type="text" name="s[' . $i . '][title]" value="' . esc_attr( $s['title'] ) . '" size="28"></td><td><input type="text" name="s[' . $i . '][serial]" value="' . esc_attr( $sure ? $hit['serial'] : '' ) . '" placeholder="' . esc_attr__( 'new work', 'songpress' ) . '" size="8">' . $tell . '</td><td>' . esc_html( implode( ', ', $src ) ) . '</td><td>' . esc_html( '' !== $iswc ? Songpress_Reconcile::iswc_fmt( $iswc ) : '' ) . '</td><td>' . esc_html( implode( ', ', array_slice( array_merge( $codes, array_keys( $s['isrc'] ) ), 0, 4 ) ) ) . '</td><td class="r">' . esc_html( Songpress_Money::money( $s['amount'] ) ) . '</td></tr>';
			}
			$o .= '</tbody></table>';
		}
		return $o . '<p><button class="spe-save" type="submit">' . esc_html__( 'Apply the ticked rows', 'songpress' ) . '</button></p></form></div>';
	}
}
