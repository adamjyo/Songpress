<?php
defined( 'ABSPATH' ) || exit;

/**
 * The management screens (People, Artists, Import, Link writers, Settings) shown inside the SongPress app.
 * They reuse the existing screen code and are re-dressed here: forms come back to the app, and links
 * that pointed at WordPress admin point at the app instead.
 */
class Songpress_Screens {

	const MAP = array(
		'people'   => array( 'page_people', 'members' ),
		'artists'  => array( 'page_artists', 'artists' ),
		'link'     => array( 'page_link_writers', 'link' ),
		'settings' => array( 'page_settings', 'settings' ),
	);

	/** The back button every detail page puts first in its top row, before the heading. */
	public static function back( $url, $label ) {
		return '<a class="spe-back spe-ib" href="' . esc_url( $url ) . '" title="' . esc_attr( sprintf( /* translators: %s: the list to go back to */ __( 'Back to %s', 'songpress' ), $label ) ) . '"><svg class="spe-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg><span>' . esc_html( $label ) . '</span></a>';
	}

	/** Tab strips go under the page's heading row, so the heading sits in the same place on every page. */
	private static function under_heading( $tabs, $page ) {
		$at = strpos( $page, 'class="spe-top' );
		if ( false === $at ) {
			return $tabs . $page;
		}
		$end = strpos( $page, '</div>', $at );
		return false === $end ? $tabs . $page : substr( $page, 0, $end + 6 ) . $tabs . substr( $page, $end + 6 );
	}

	public static function url( $slug, $args = array() ) {
		return add_query_arg( array_merge( array( 'sp_page' => $slug ), $args ), Songpress_Editor::list_url() );
	}

	/** Where a form or link that used to go to the admin should go in the app. */
	public static function app_url( $page, $args ) {
		if ( 'songpress' === $page ) {
			return Songpress_Editor::list_url();
		}
		if ( 'songpress-song' === $page ) {
			return Songpress_Editor::edit_url( isset( $args['song'] ) ? (int) $args['song'] : 0 );
		}
		if ( 'songpress-members' === $page ) {
			return Songpress_Persons::url();
		}
		$slug = preg_replace( '/^songpress-/', '', $page );
		unset( $args['page'] );
		return self::url( $slug, $args );
	}

	const SETTINGS_TABS = array( 'settings', 'backups', 'media', 'health', 'earnings', 'activity', 'uploads', 'register', 'import' );

	/**
	 * Settings > Tools: every tool that puts something right in the catalog, in the order they show. Any later fixing tool is
	 * added here (Adam, 2027-01-02: "when we make other tools to fix stuff in the futre, add them there"), with a drawing in
	 * TAB_ICONS: address => label, class whose render() draws it, and the permissions it asks for (all of them).
	 */
	public static function tools() {
		return array(
			'reconcile'   => array( __( 'Reconcile', 'songpress' ), 'Songpress_Reconcile', array( 'money' ) ),
			'corrections' => array( __( 'Corrections', 'songpress' ), 'Songpress_Corrections', array( 'money' ) ),
			'merge-songs' => array( __( 'Merge songs', 'songpress' ), 'Songpress_Merge', array( 'money', 'delete' ) ),
			'fix-numbers' => array( __( 'Fix numbers', 'songpress' ), 'Songpress_NumberFixes', array( 'money' ) ),
		);
	}

	public static function is_tool( $slug ) {
		return isset( self::tools()[ $slug ] );
	}

	/** The tools this person may open. */
	private static function my_tools() {
		return array_filter( self::tools(), function ( $t ) {
			return count( $t[2] ) === count( array_filter( $t[2], array( 'Songpress_Caps', 'can' ) ) );
		} );
	}

	/**
	 * Icons for the Settings tab strip, drawn like the rail's (18px, 24 grid, 2px stroke). Settings and People
	 * use the same drawings as the rail's Settings and People items.
	 */
	const TAB_ICONS = array(
		'settings' => '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/>',
		'people'   => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5M17 11a3 3 0 100-6M21 20c0-2-1.5-3.6-4-4.4"/>',
		'media'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-11 9"/>',
		'health'   => '<path d="M3 12h4l2-5 4 10 2-5h6"/>',
		'uploads'  => '<path d="M7 20V4M3 8l4-4 4 4M17 4v16M13 16l4 4 4-4"/>',
		'corrections' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
		'merge-songs' => '<path d="M5 4v4a6 6 0 006 6h8M5 20v-4M15 10l4 4-4 4"/>',
		'fix-numbers' => '<path d="M10 4L8 20M16 4l-2 16M5 9h14M4 15h14"/>',
		'tools'    => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.8-3.8a6 6 0 01-8 8l-6.9 6.9a2.1 2.1 0 01-3-3l6.9-6.9a6 6 0 018-8z"/>',
		'register' => '<path d="M9 4h6v3H9zM9 5H6v16h12V5h-3"/><path d="M9 14l2 2 4-4"/>',
		'reconcile' => '<path d="M4 12a8 8 0 0114-5.3M20 12a8 8 0 01-14 5.3"/><path d="M18 3v4h-4M6 21v-4h4"/>',
	);

	private static function tab_icon( $key ) {
		return isset( self::TAB_ICONS[ $key ] ) ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . self::TAB_ICONS[ $key ] . '</svg>' : '';
	}

	/** Health holds the checks, Backups and the Activity log: the tab shows for anyone who can open one of them. */
	private static function health_cap() {
		return Songpress_Caps::can( 'settings' ) ? 'settings' : 'activity';
	}

	/** The tab strip shared by Settings, People, Media, Health and Upload / Download (Earnings is a section of Settings, the CSV export lives in Upload / Download). */
	public static function settings_tabs( $active ) {
		$active = 'import' === $active ? 'uploads' : ( in_array( $active, array( 'backups', 'activity' ), true ) ? 'health' : ( 'earnings' === $active ? 'settings' : $active ) );
		$items  = array(
			'settings' => array( __( 'Settings', 'songpress' ), 'settings' ),
			'people'   => array( __( 'People', 'songpress' ), 'members' ),
			'media'    => array( __( 'Media', 'songpress' ), 'settings' ),
			'health'   => array( __( 'Health', 'songpress' ), self::health_cap() ),
			'register' => array( __( 'Register', 'songpress' ), 'registrations' ),
			'uploads'  => array( __( 'Upload / Download', 'songpress' ), 'import' ),
		);
		$mine = self::my_tools();
		if ( $mine ) {
			$items['tools'] = array( __( 'Tools', 'songpress' ), current( $mine )[2][0] );
		}
		$o = '<nav class="sp-tabs sp-tabs-ico" aria-label="' . esc_attr__( 'Settings sections', 'songpress' ) . '">';
		foreach ( $items as $k => $v ) {
			if ( Songpress_Caps::can( $v[1] ) ) {
				$o .= '<a href="' . esc_url( self::url( $k ) ) . '"' . ( $k === $active ? ' class="on" aria-current="page"' : '' ) . '>' . self::tab_icon( $k ) . esc_html( $v[0] ) . '</a>';
			}
		}
		return $o . '</nav>';
	}

	/** The tools on the Tools tab, as a second row under the Settings tabs. */
	private static function tools_tabs( $active ) {
		$o = '<nav class="sp-tabs sp-tabs-ico" aria-label="' . esc_attr__( 'Tools', 'songpress' ) . '">';
		foreach ( self::my_tools() as $k => $t ) {
			$o .= '<a href="' . esc_url( self::url( $k ) ) . '"' . ( $k === $active ? ' class="on" aria-current="page"' : '' ) . '>' . self::tab_icon( $k ) . esc_html( $t[0] ) . '</a>';
		}
		return $o . '</nav>';
	}

	/** The Publishing guide, Registrations, Agreements and Cover licenses are sections of Rights. */
	public static function rights_tabs( $active ) {
		$o = '<nav class="sp-tabs" aria-label="' . esc_attr__( 'Rights', 'songpress' ) . '">';
		foreach ( array( 'publishing' => array( __( 'Publishing guide', 'songpress' ), 'registrations' ), 'registrations' => array( __( 'Registrations', 'songpress' ), 'registrations' ), 'agreements' => array( __( 'Agreements', 'songpress' ), 'agreements' ), 'licenses' => array( __( 'Cover licenses', 'songpress' ), 'registrations' ) ) as $k => $v ) {
			if ( Songpress_Caps::can( $v[1] ) ) {
				$o .= '<a href="' . esc_url( self::url( $k ) ) . '"' . ( $k === $active ? ' class="on" aria-current="page"' : '' ) . '>' . esc_html( $v[0] ) . '</a>';
			}
		}
		return $o . '</nav>';
	}

	/** People, Bands, Labels, Publishers, Artists and Link writers share one rail entry, as sections. */
	public static function people_tabs( $active ) {
		$items = array(
			'person'    => array( __( 'People', 'songpress' ), self::url( 'people', array( 'kind' => 'person' ) ), 'members' ),
			'band'      => array( __( 'Bands', 'songpress' ), self::url( 'people', array( 'kind' => 'band' ) ), 'members' ),
			'label'     => array( __( 'Labels', 'songpress' ), self::url( 'people', array( 'kind' => 'label' ) ), 'members' ),
			'publisher' => array( __( 'Publishers', 'songpress' ), self::url( 'people', array( 'kind' => 'publisher' ) ), 'members' ),
			'link'      => array( __( 'Link writers', 'songpress' ), self::url( 'link' ), 'link' ),
		);
		$o = '<nav class="sp-tabs" aria-label="' . esc_attr__( 'People', 'songpress' ) . '">';
		foreach ( $items as $k => $v ) {
			if ( Songpress_Caps::can( $v[2] ) ) {
				$o .= '<a href="' . esc_url( $v[1] ) . '"' . ( $k === $active ? ' class="on" aria-current="page"' : '' ) . '>' . esc_html( $v[0] ) . '</a>';
			}
		}
		return $o . '</nav>';
	}

	public static function render( $slug ) {
		if ( 'notifications' === $slug ) {
			return Songpress_Push::inbox_html();
		}
		if ( 'transcriber' === $slug ) {
			return Songpress_Transcriber::frame();
		}
		if ( 'artists' === $slug ) { // bands and artists are one list now
			$_GET['kind'] = 'band'; // phpcs:ignore WordPress.Security.NonceVerification
			$slug         = 'people';
		}
		if ( in_array( $slug, array( 'link', 'artists', 'people' ), true ) ) {
			$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'person'; // phpcs:ignore WordPress.Security.NonceVerification
			$act  = 'link' === $slug ? 'link' : ( 'artists' === $slug ? 'artists' : ( in_array( $kind, array( 'band', 'label', 'publisher' ), true ) ? $kind : 'person' ) );
			return self::under_heading( self::settings_tabs( 'people' ) . self::people_tabs( $act ), self::render_one( $slug ) );
		}
		if ( in_array( $slug, array( 'registrations', 'agreements' ), true ) && Songpress_Caps::can( $slug ) ) {
			return self::under_heading( self::rights_tabs( $slug ), self::render_one( $slug ) );
		}
		if ( in_array( $slug, array( 'licenses', 'publishing' ), true ) && Songpress_Caps::can( 'registrations' ) ) {
			return self::under_heading( self::rights_tabs( $slug ), self::render_one( $slug ) );
		}
		if ( in_array( $slug, array( 'health', 'backups', 'activity' ), true ) ) { // Backups and the Activity log are sections of Health; their old addresses open it
			return self::under_heading( self::settings_tabs( 'health' ), self::health_page() );
		}
		if ( in_array( $slug, array( 'settings', 'earnings' ), true ) ) { // Earnings is a section of Settings; its old address opens it
			// Look and reading comes first: text size and light or dark, for the person signed in (the same choices as on their Profile)
			$look = '<section class="sp-app sp-look"><h2>' . esc_html__( 'Look and reading', 'songpress' ) . '</h2>' . Songpress_Textsize::box() . '</section>';
			return '<div class="sp-setpage">' . self::under_heading( self::settings_tabs( 'settings' ), '<div class="spe-top"><h2>' . esc_html__( 'Settings', 'songpress' ) . '</h2></div>' . $look . preg_replace( '~<h1>.*?</h1>~s', '', self::render_one( 'settings' ), 1 ) ) . ( Songpress_Caps::can( 'settings' ) ? Songpress_Push::test_box() . Songpress_Art::settings_box() . '<section id="earnings">' . Songpress_Earnings::render() . '</section>' : '' ) . '</div>';
		}
		if ( 'tools' === $slug ) { // the tab itself opens the first tool this person may open
			$slug = (string) ( key( self::my_tools() ) ?? key( self::tools() ) );
		}
		if ( self::is_tool( $slug ) ) { // each tool keeps its own address, so older links still open it
			return self::under_heading( self::settings_tabs( 'tools' ) . ( self::my_tools() ? self::tools_tabs( $slug ) : '' ), self::render_one( $slug ) );
		}
		if ( in_array( $slug, self::SETTINGS_TABS, true ) ) {
			return self::under_heading( self::settings_tabs( $slug ), self::render_one( $slug ) );
		}
		return self::render_one( $slug );
	}

	/** Health, then Backups, then the Activity log, each with its own heading, on one page. */
	private static function health_page() {
		$parts = array();
		if ( Songpress_Caps::can( 'settings' ) ) {
			$parts[] = Songpress_Health::render();
			$parts[] = '<section id="backups">' . Songpress_Backup::render() . '</section>';
		}
		if ( Songpress_Caps::can( 'activity' ) ) {
			$parts[] = '<section id="activity">' . Songpress_Audit::render() . '</section>';
		}
		return $parts ? implode( '', $parts ) : '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
	}

	private static function render_one( $slug ) {
		if ( 'people' === $slug && ( empty( $_GET['kind'] ) || 'person' === $_GET['kind'] ) && empty( $_GET['profile'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return Songpress_Persons::render();
		}
		if ( 'release' === $slug ) {
			return Songpress_ReleaseKit::render();
		}
		if ( 'uploads' === $slug ) {
			return Songpress_Uploads::render();
		}
		if ( self::is_tool( $slug ) ) {
			return call_user_func( array( self::tools()[ $slug ][1], 'render' ) );
		}
		if ( 'register' === $slug ) {
			return Songpress_Register::render();
		}
		if ( 'share-gaps' === $slug ) {
			return Songpress_ShareGaps::render();
		}
		if ( 'early-mlc' === $slug ) {
			return Songpress_EarlyMlc::render();
		}
		if ( 'registrations' === $slug ) {
			return Songpress_Registrations::render();
		}
		if ( 'agreements' === $slug ) {
			return Songpress_Agreements::render();
		}
		if ( 'sessions' === $slug ) {
			return Songpress_Sessions::render();
		}
		if ( 'art' === $slug ) {
			return Songpress_Art::render();
		}
		if ( 'backups' === $slug ) {
			return Songpress_Backup::render();
		}
		if ( 'media' === $slug ) {
			return Songpress_Library::render();
		}
		if ( 'health' === $slug ) {
			return Songpress_Health::render();
		}
		if ( 'earnings' === $slug ) {
			return Songpress_Earnings::render();
		}
		if ( 'activity' === $slug ) {
			return Songpress_Audit::render();
		}
		if ( 'journal' === $slug || 'notes' === $slug ) {
			return Songpress_Journal::render();
		}
		if ( 'calendar' === $slug ) {
			return Songpress_Calendar::render();
		}
		if ( 'pitch' === $slug ) {
			return Songpress_Pitch::render();
		}
		if ( 'publishing' === $slug ) {
			return Songpress_Guide::render();
		}
		if ( 'licenses' === $slug ) {
			return Songpress_Licenses::render();
		}
		if ( 'app' === $slug ) {
			return Songpress_Caps::can( 'members' ) ? Songpress_Appstats::render() : '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'You do not have access to this screen.', 'songpress' ) . '</p></div>';
		}
		if ( in_array( $slug, array( 'money', 'stats' ), true ) ) {
			return Songpress_Money::render( $slug );
		}
		if ( ! isset( self::MAP[ $slug ] ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'That screen does not exist.', 'songpress' ) . '</p></div>';
		}
		return self::legacy( $slug );
	}

	/** An old admin screen, re-dressed for the app. */
	public static function legacy( $slug ) {
		list( $fn, $cap ) = self::MAP[ $slug ];
		if ( ! Songpress_Caps::can( $cap ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		foreach ( array( 'template.php', 'plugin.php', 'misc.php', 'file.php' ) as $f ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/' . $f ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $f;
			}
		}
		Songpress_Media::$front = true;
		$level = ob_get_level();
		ob_start();
		try {
			Songpress_Admin::$fn();
			$h = ob_get_clean();
		} catch ( Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			return '<div class="sp-app"><p class="spe-note bad">' . esc_html( sprintf( /* translators: %s: error message */ __( 'This screen hit a problem: %s', 'songpress' ), $e->getMessage() ) ) . '</p></div>';
		}
		$base = esc_attr( Songpress_Editor::list_url() );
		$h    = preg_replace( '~(<form\b[^>]*(?:admin-post\.php|songpress_post=1)[^>]*>)~i', '$1<input type="hidden" name="sp_return" value="' . $base . '">', $h );
		// A GET form drops the query string of its address, so a form that goes through the SongPress door carries the door's mark as a field.
		$h    = preg_replace_callback( '~<form\b[^>]*>~i', function ( $m ) {
			return ( preg_match( '~method=["\']?get~i', $m[0] ) && preg_match( '~songpress_post=1|admin-post\.php~i', $m[0] ) && false === strpos( $m[0], 'data-door' ) ) ? $m[0] . '<input type="hidden" name="songpress_post" value="1">' : $m[0];
		}, $h );
		$h    = preg_replace_callback( '~href="([^"]*admin\.php\?page=(songpress[a-z-]*)[^"]*)"~i', function ( $m ) {
			$url = html_entity_decode( $m[1] );
			$q   = array();
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			return 'href="' . esc_url( self::app_url( $m[2], $q ) ) . '"';
		}, $h );
		return '<div class="sp-app sp-wp songpress-wrap">' . $h . '</div>';
	}
}
