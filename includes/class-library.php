<?php
/**
 * Media tab (Settings > Media): browse the WordPress Media Library and delete many files at once.
 * Anything SongPress or the site still uses is locked, so a bulk delete cannot break a work, a profile or a page.
 *
 * What counts as "in use":
 *  - the cover or audio of a work, a profile photo, the sheet logo, the site logo and icon, a featured image (by attachment id);
 *  - a file name that appears anywhere in SongPress's own text (art projects, notes, pitches, agreements and so on) or in a page or post.
 * Deleting is permanent: WordPress removes the file and every size of it.
 */
defined( 'ABSPATH' ) || exit;

class Songpress_Library {

	const PER = 100;
	const MAX = 1000; // files deleted in one go
	const PER_CHOICES = array( 100, 200, 300, 500, 1000 );

	public static function init() {
		add_action( 'admin_post_songpress_media_delete', array( __CLASS__, 'handle_delete' ) );
	}

	/** Pure: the name a file is looked up by. "cover-300x300.jpg" and "cover-scaled.jpg" both become "cover.jpg". */
	public static function norm( $name ) {
		$name = strtolower( rawurldecode( (string) $name ) );
		$name = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/', '', $name );
		return preg_replace( '/-scaled(?=\.[a-z0-9]+$)/', '', $name );
	}

	/** Pure: every file name found in a block of text, normalised, as a set. */
	public static function names_in( $text, array $into = array() ) {
		if ( preg_match_all( '/[A-Za-z0-9_%\-.()]+\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?|mp3|wav|m4a|aac|flac|ogg|oga|mp4|mov|m4v|webm|pdf|docx?|xlsx?|pptx?|txt|zip|csv)\b/i', (string) $text, $m ) ) {
			foreach ( $m[0] as $n ) {
				$into[ self::norm( $n ) ] = 1;
			}
		}
		return $into;
	}

	/** Names found in SongPress's own tables, as a set. Skips the big record tables, which hold numbers, not files. */
	private static function songpress_names() {
		global $wpdb;
		static $set = null;
		if ( null !== $set ) {
			return $set;
		}
		$set = array();
		$skip = array( 'history', 'audit', 'activity', 'stats', 'streams', 'legacy_rows', 'usage', 'earnings', 'person_earnings', 'payments', 'expenses' );
		foreach ( Songpress_Install::table_names() as $name ) {
			if ( in_array( $name, $skip, true ) ) {
				continue;
			}
			$tbl  = Songpress_Install::table( $name );
			$cols = $wpdb->get_col( $wpdb->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND DATA_TYPE IN ( \'varchar\', \'text\', \'mediumtext\', \'longtext\' )', $tbl ) );
			if ( ! $cols ) {
				continue;
			}
			$list = '`' . implode( '`, `', array_map( function ( $c ) { return str_replace( '`', '', $c ); }, $cols ) ) . '`';
			$last = 0;
			do {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$list} FROM {$tbl} LIMIT %d, 500", $last ), ARRAY_N ); // phpcs:ignore WordPress.DB
				foreach ( (array) $rows as $r ) {
					$set = self::names_in( implode( ' ', array_filter( $r, 'is_string' ) ), $set );
				}
				$last += 500;
			} while ( $rows && 500 === count( $rows ) );
		}
		return $set;
	}

	/** Names found in the content of pages, posts and the like, as a set. */
	private static function site_names() {
		global $wpdb;
		static $set = null;
		if ( null !== $set ) {
			return $set;
		}
		$set  = array();
		$last = 0;
		do {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT_WS( ' ', post_content, post_excerpt ) FROM {$wpdb->posts} WHERE post_type <> 'attachment' AND post_status NOT IN ( 'auto-draft', 'trash' ) AND post_content <> '' LIMIT %d, 500", $last ) ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$set = self::names_in( $r, $set );
			}
			$last += 500;
		} while ( $rows && 500 === count( $rows ) );
		return $set;
	}

	/** Attachment ids used directly: a map id => reason. */
	private static function used_ids() {
		global $wpdb;
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array();
		$add = function ( $ids, $why ) use ( &$map ) {
			foreach ( (array) $ids as $i ) {
				if ( (int) $i > 0 && ! isset( $map[ (int) $i ] ) ) {
					$map[ (int) $i ] = $why;
				}
			}
		};
		$songs = Songpress_Install::table( 'songs' );
		$add( $wpdb->get_col( "SELECT DISTINCT art_id FROM {$songs} WHERE art_id > 0" ), __( 'Cover of a work', 'songpress' ) ); // phpcs:ignore WordPress.DB
		$add( $wpdb->get_col( "SELECT DISTINCT audio_id FROM {$songs} WHERE audio_id > 0" ), __( 'Audio of a work', 'songpress' ) ); // phpcs:ignore WordPress.DB
		$prof = Songpress_Install::table( 'profiles' );
		$add( $wpdb->get_col( "SELECT DISTINCT photo_id FROM {$prof} WHERE photo_id > 0" ), __( 'Profile photo', 'songpress' ) ); // phpcs:ignore WordPress.DB
		$sheet = (array) get_option( 'songpress_sheet', array() );
		$add( array( $sheet['logo_id'] ?? 0 ), __( 'Sheet logo', 'songpress' ) );
		$add( array( get_option( 'site_icon' ), get_theme_mod( 'custom_logo' ) ), __( 'Site logo or icon', 'songpress' ) );
		$add( $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id'" ), __( 'Featured image', 'songpress' ) ); // phpcs:ignore WordPress.DB
		return $map;
	}

	/** Why a file is locked ('' when nothing uses it). */
	public static function used_reason( $id, $file ) {
		$ids = self::used_ids();
		if ( isset( $ids[ (int) $id ] ) ) {
			return $ids[ (int) $id ];
		}
		$n = self::norm( wp_basename( (string) $file ) );
		if ( '' !== $n && isset( self::songpress_names()[ $n ] ) ) {
			return __( 'Used in SongPress', 'songpress' );
		}
		if ( '' !== $n && isset( self::site_names()[ $n ] ) ) {
			return __( 'Used in a page or post', 'songpress' );
		}
		return '';
	}

	/* ---------- listing ---------- */

	private static function args() {
		// phpcs:disable WordPress.Security.NonceVerification
		$type = isset( $_GET['mtype'] ) ? sanitize_key( wp_unslash( $_GET['mtype'] ) ) : 'all';
		$use  = isset( $_GET['muse'] ) ? sanitize_key( wp_unslash( $_GET['muse'] ) ) : 'all';
		$ord  = isset( $_GET['mord'] ) ? sanitize_key( wp_unslash( $_GET['mord'] ) ) : 'new';
		$q    = isset( $_GET['mq'] ) ? sanitize_text_field( wp_unslash( $_GET['mq'] ) ) : '';
		$per  = isset( $_GET['mper'] ) ? absint( $_GET['mper'] ) : self::PER;
		$pg   = isset( $_GET['mpg'] ) ? max( 1, absint( $_GET['mpg'] ) ) : 1;
		// phpcs:enable
		return array(
			'type' => in_array( $type, array( 'all', 'image', 'audio', 'other' ), true ) ? $type : 'all',
			'use'  => in_array( $use, array( 'all', 'unused', 'used' ), true ) ? $use : 'all',
			'ord'  => in_array( $ord, array( 'new', 'old', 'name' ), true ) ? $ord : 'new',
			'q'    => $q,
			'per'  => in_array( $per, self::PER_CHOICES, true ) ? $per : self::PER,
			'pg'   => $pg,
		);
	}

	/** Every attachment that matches the filters, as post objects. */
	private static function find( array $a ) {
		$q = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'orderby'        => 'name' === $a['ord'] ? 'title' : 'date',
			'order'          => 'old' === $a['ord'] || 'name' === $a['ord'] ? 'ASC' : 'DESC',
			'no_found_rows'  => true,
		);
		if ( 'image' === $a['type'] ) {
			$q['post_mime_type'] = 'image';
		} elseif ( 'audio' === $a['type'] ) {
			$q['post_mime_type'] = 'audio';
		}
		if ( '' !== $a['q'] ) {
			$q['meta_query'] = array( array( 'key' => '_wp_attached_file', 'value' => $a['q'], 'compare' => 'LIKE' ) );
		}
		$posts = get_posts( $q );
		if ( 'other' === $a['type'] ) {
			$posts = array_values( array_filter( $posts, function ( $p ) {
				return 0 !== strpos( (string) $p->post_mime_type, 'image/' ) && 0 !== strpos( (string) $p->post_mime_type, 'audio/' );
			} ) );
		}
		return $posts;
	}

	private static function url( array $extra = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => 'media' ), $extra ), Songpress_Editor::list_url() );
	}

	public static function render() {
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		$a     = self::args();
		$posts = self::find( $a );
		$rows  = array();
		foreach ( $posts as $p ) {
			$file = (string) get_post_meta( $p->ID, '_wp_attached_file', true );
			$why  = ( 'all' === $a['use'] ) ? null : self::used_reason( $p->ID, $file );
			if ( 'unused' === $a['use'] && '' !== $why ) {
				continue;
			}
			if ( 'used' === $a['use'] && '' === $why ) {
				continue;
			}
			$rows[] = array( $p, $file, $why );
		}
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / $a['per'] ) );
		$pg    = min( $a['pg'], $pages );
		$slice = array_slice( $rows, ( $pg - 1 ) * $a['per'], $a['per'] );

		$o = '<div class="songpress sp-app sp-editor spl" id="spl">';
		if ( ! empty( $_GET['m_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note ok">' . esc_html( sanitize_text_field( wp_unslash( $_GET['m_ok'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! empty( $_GET['m_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="spe-note bad" role="alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['m_err'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$o .= '<p class="spe-help">' . esc_html__( 'Browse the WordPress media folder and delete many files at once. Files that a work, a profile, a page or the site logo still uses are locked. Deleting is permanent, and removes every size of the file.', 'songpress' ) . '</p>';

		$o .= '<form method="get" class="spl-filters" action="' . esc_url( Songpress_Editor::list_url() ) . '"><input type="hidden" name="sp_page" value="media">';
		foreach ( array( 'page_id', 'p' ) as $keep ) { // plain permalinks keep the page in the query string
			if ( isset( $_GET[ $keep ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$o .= '<input type="hidden" name="' . esc_attr( $keep ) . '" value="' . esc_attr( absint( $_GET[ $keep ] ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Type', 'songpress' ) . '</span><select name="mtype">' . self::opts( array( 'all' => __( 'All files', 'songpress' ), 'image' => __( 'Images', 'songpress' ), 'audio' => __( 'Audio', 'songpress' ), 'other' => __( 'Other', 'songpress' ) ), $a['type'] ) . '</select></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Use', 'songpress' ) . '</span><select name="muse">' . self::opts( array( 'all' => __( 'All', 'songpress' ), 'unused' => __( 'Not used anywhere', 'songpress' ), 'used' => __( 'In use (locked)', 'songpress' ) ), $a['use'] ) . '</select></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Order', 'songpress' ) . '</span><select name="mord">' . self::opts( array( 'new' => __( 'Newest first', 'songpress' ), 'old' => __( 'Oldest first', 'songpress' ), 'name' => __( 'Name', 'songpress' ) ), $a['ord'] ) . '</select></label>';
		$per = array();
		foreach ( self::PER_CHOICES as $n ) {
			$per[ $n ] = sprintf( /* translators: %d: files per page */ __( '%d per page', 'songpress' ), $n );
		}
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Show', 'songpress' ) . '</span><select name="mper">' . self::opts( $per, $a['per'] ) . '</select></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'File name contains', 'songpress' ) . '</span><input type="text" name="mq" value="' . esc_attr( $a['q'] ) . '"></label>';
		$o .= '<button class="spe-btn" type="submit">' . esc_html__( 'Show', 'songpress' ) . '</button></form>';

		$o .= '<p class="spl-count">' . esc_html( sprintf( /* translators: 1: files, 2: page, 3: pages */ _n( '%1$d file', '%1$d files', $total, 'songpress' ), $total ) . ( $pages > 1 ? sprintf( ' · ' . __( 'page %1$d of %2$d', 'songpress' ), $pg, $pages ) : '' ) ) . '</p>';
		if ( ! $slice ) {
			return $o . '<p class="spe-help">' . esc_html__( 'Nothing matches.', 'songpress' ) . '</p></div>';
		}

		$o .= '<form method="post" id="spl-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_media_delete', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="songpress_media_delete"><input type="hidden" name="back" value="' . esc_attr( self::url( array( 'mtype' => $a['type'], 'muse' => $a['use'], 'mord' => $a['ord'], 'mq' => $a['q'], 'mper' => $a['per'], 'mpg' => $pg ) ) ) . '">';
		$o .= '<div class="spl-bar"><label><input type="checkbox" id="spl-all"> ' . esc_html__( 'Select all on this page', 'songpress' ) . '</label>'
			. '<span class="spl-sel" id="spl-sel" aria-live="polite"></span>'
			. '<button type="submit" class="spe-btn danger" id="spl-del" disabled>' . esc_html__( 'Delete selected', 'songpress' ) . '</button></div>';
		$o .= '<ul class="spl-grid">';
		foreach ( $slice as $r ) {
			list( $p, $file ) = $r;
			$why   = null === $r[2] ? self::used_reason( $p->ID, $file ) : $r[2];
			$url   = (string) wp_get_attachment_url( $p->ID );
			$name  = wp_basename( $file ? $file : $url );
			$mime  = (string) $p->post_mime_type;
			$thumb = 0 === strpos( $mime, 'image/' ) ? (string) wp_get_attachment_image_url( $p->ID, 'thumbnail' ) : '';
			$abs   = $file ? wp_normalize_path( wp_upload_dir()['basedir'] . '/' . $file ) : '';
			$size  = ( $abs && is_file( $abs ) ) ? size_format( (int) filesize( $abs ) ) : __( 'file missing', 'songpress' );
			$o    .= '<li class="spl-item' . ( '' !== $why ? ' locked' : '' ) . '"><label class="spl-pick">';
			$o    .= '<input type="checkbox" name="ids[]" value="' . (int) $p->ID . '"' . ( '' !== $why ? ' disabled' : '' ) . ' aria-label="' . esc_attr( $name ) . '">';
			$o    .= '<span class="spl-thumb">' . ( $thumb ? '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy">' : '<b>' . esc_html( strtoupper( pathinfo( $name, PATHINFO_EXTENSION ) ) ) . '</b>' ) . '</span></label>';
			$o    .= '<a class="spl-name" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr( $name ) . '">' . esc_html( $name ) . '</a>';
			$o    .= '<small>' . esc_html( $size . ' · ' . get_date_from_gmt( $p->post_date_gmt, 'Y-m-d' ) ) . '</small>';
			if ( '' !== $why ) {
				$o .= '<em class="spl-lock">' . esc_html( $why ) . '</em>';
			}
			$o    .= '</li>';
		}
		$o .= '</ul></form>';

		if ( $pages > 1 ) {
			$o .= '<nav class="spl-pages" aria-label="' . esc_attr__( 'Pages', 'songpress' ) . '">';
			$base = array( 'mtype' => $a['type'], 'muse' => $a['use'], 'mord' => $a['ord'], 'mq' => $a['q'], 'mper' => $a['per'] );
			if ( $pg > 1 ) {
				$o .= '<a class="spe-btn" href="' . esc_url( self::url( $base + array( 'mpg' => $pg - 1 ) ) ) . '">' . esc_html__( 'Previous', 'songpress' ) . '</a>';
			}
			if ( $pg < $pages ) {
				$o .= '<a class="spe-btn" href="' . esc_url( self::url( $base + array( 'mpg' => $pg + 1 ) ) ) . '">' . esc_html__( 'Next', 'songpress' ) . '</a>';
			}
			$o .= '</nav>';
		}
		$o .= '<script>(function(){var f=document.getElementById("spl-form");if(!f)return;var all=document.getElementById("spl-all"),del=document.getElementById("spl-del"),sel=document.getElementById("spl-sel"),armed=0,t;'
			. 'function boxes(){return f.querySelectorAll("input[name=\\"ids[]\\"]:not(:disabled)")}'
			. 'function upd(){var n=0;boxes().forEach(function(b){if(b.checked)n++});sel.textContent=n?n+" selected":"";del.disabled=!n;if(armed){armed=0;del.classList.remove("armed");del.textContent=' . wp_json_encode( __( 'Delete selected', 'songpress' ) ) . '}}'
			. 'all.addEventListener("change",function(){boxes().forEach(function(b){b.checked=all.checked});upd()});'
			. 'f.addEventListener("change",function(e){if(e.target.name==="ids[]")upd()});'
			. 'f.addEventListener("submit",function(e){if(armed)return;e.preventDefault();var n=0;boxes().forEach(function(b){if(b.checked)n++});if(!n)return;armed=1;del.classList.add("armed");del.textContent=' . wp_json_encode( __( 'Click again to permanently delete', 'songpress' ) ) . '+" "+n;clearTimeout(t);t=setTimeout(function(){armed=0;del.classList.remove("armed");del.textContent=' . wp_json_encode( __( 'Delete selected', 'songpress' ) ) . '},6000)});'
			. 'upd()})();</script>';
		return $o . '</div>';
	}

	private static function opts( array $list, $cur ) {
		$o = '';
		foreach ( $list as $k => $v ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $v ) . '</option>';
		}
		return $o;
	}

	/* ---------- delete ---------- */

	public static function handle_delete() {
		check_admin_referer( 'songpress_media_delete' );
		if ( ! Songpress_Caps::can( 'settings' ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		$ids  = isset( $_POST['ids'] ) ? array_slice( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ), 0, self::MAX ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$done = 0;
		$kept = 0;
		$bad  = 0;
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( ! $p || 'attachment' !== $p->post_type ) {
				continue;
			}
			if ( '' !== self::used_reason( $id, (string) get_post_meta( $id, '_wp_attached_file', true ) ) ) {
				$kept++;
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				$done++;
			} else {
				$bad++;
			}
		}
		if ( $done ) {
			Songpress_Audit::log( 'other', 'Deleted files from the media folder', sprintf( '%d deleted', $done ), array( 'kept_in_use' => $kept, 'failed' => $bad ) );
		}
		$msg = sprintf( /* translators: %d: files */ _n( 'Deleted %d file.', 'Deleted %d files.', $done, 'songpress' ), $done );
		if ( $kept ) {
			$msg .= ' ' . sprintf( /* translators: %d: files */ _n( '%d is in use, so it was kept.', '%d are in use, so they were kept.', $kept, 'songpress' ), $kept );
		}
		if ( $bad ) {
			$msg .= ' ' . sprintf( /* translators: %d: files */ __( '%d could not be deleted.', 'songpress' ), $bad );
		}
		wp_safe_redirect( add_query_arg( array( 'm_ok' => rawurlencode( $msg ) ), remove_query_arg( array( 'm_ok', 'm_err' ), $back ) ) );
		exit;
	}
}
