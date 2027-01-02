<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/asset-version.php';

/**
 * Front-end screens for logged-in users, meant for phones:
 *   [songpress_catalog]  the list (art on the left, authors under the title) and the song view
 *   [songpress_profile]  your own works only
 * Nothing here shows money. Writers only ever see works they are credited on.
 */
class Songpress_Frontend {

	public static function init() {
		add_shortcode( 'songpress_catalog', array( __CLASS__, 'catalog' ) );
		add_shortcode( 'songpress_profile', array( __CLASS__, 'profile' ) );
		add_action( 'template_redirect', array( __CLASS__, 'shared_page' ) );
		add_action( 'template_redirect', array( __CLASS__, 'app_page' ), 6 );
		add_action( 'wp_login_failed', array( __CLASS__, 'login_failed' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		wp_register_style( 'songpress', SONGPRESS_URL . 'assets/songpress.css', array(), songpress_asset_ver( 'songpress.css' ) );
	}

	/** The page that holds a SongPress screen. The works app is always its own page at /songpress; for the others, the page the app was last opened on wins. */
	public static function main_id( $which ) {
		$fixed = (int) get_option( 'songpress_page_' . $which );
		if ( 'catalog' === $which && $fixed && Songpress_Install::page_ok( $fixed ) ) {
			return $fixed; // the app's own page, at /songpress
		}
		$seen = (int) get_option( 'songpress_app_' . $which );
		if ( $seen && Songpress_Install::page_ok( $seen ) ) {
			return $seen;
		}
		return (int) get_option( 'songpress_page_' . $which );
	}

	private static function app_code( $post ) {
		if ( ! $post || empty( $post->post_content ) ) {
			return '';
		}
		foreach ( array( 'catalog', 'profile' ) as $w ) {
			if ( has_shortcode( $post->post_content, 'songpress_' . $w ) ) {
				return $w;
			}
		}
		return '';
	}

	/** A failed login on the SongPress login screen comes back to it with a message, instead of the WordPress login page. */
	public static function login_failed() {
		if ( empty( $_POST['sp_app'] ) || empty( $_POST['redirect_to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- core handles the login; this only chooses where to send the failure.
			return;
		}
		$to = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $to ) {
			wp_safe_redirect( add_query_arg( 'sp_login', 'failed', remove_query_arg( 'sp_login', $to ) ) );
			exit;
		}
	}

	/** Any page that holds [songpress_catalog] or [songpress_profile] is shown as the SongPress app on its own, without the theme around it. */
	/** The old plugin lived at /desktop and /app. When no page holds those addresses, they still open the app. Returns the address, or ''. */
	public static function legacy_url() {
		$req  = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = trim( substr( $req, strlen( rtrim( $home, '/' ) ) ), '/' );
		return in_array( strtolower( $path ), array( 'songpress', 'desktop', 'app' ), true ) ? home_url( '/' . strtolower( $path ) . '/' ) : '';
	}

	/** Links from the old plugin (?swp_view=people and the like) go to the matching screen here. */
	public static function legacy_screen( $view ) {
		$map = array( 'people' => 'people', 'pay' => 'money', 'accounting' => 'money', 'royalties' => 'money', 'stats' => 'stats', 'sessions' => 'sessions', 'notes' => 'notes', 'journal' => 'notes', 'art' => 'art', 'pitch' => 'pitch', 'agreements' => 'agreements', 'registrations' => 'registrations', 'bands' => 'people' );
		return $map[ strtolower( (string) $view ) ] ?? '';
	}

	public static function app_page() {
		if ( is_admin() || ! empty( $_GET['sp_share'] ) ) {
			return;
		}
		$legacy = '';
		if ( is_singular( 'page' ) ) {
			$post  = get_queried_object();
			$which = self::app_code( $post );
		} elseif ( is_404() && '' !== self::legacy_url() ) {
			$post   = null;
			$which  = 'catalog';
			$legacy = self::legacy_url();
			status_header( 200 );
		} else {
			return;
		}
		if ( '' === $which ) {
			return;
		}
		// One address for every device: /songpress. The old /app and /desktop pages (and any other page holding the
		// works app) send you there with the rest of the address kept; the phone or desktop view is picked by the device.
		$main = 'catalog' === $which ? self::main_id( 'catalog' ) : 0;
		if ( $main && ( ! $post || (int) $post->ID !== $main ) && ! isset( $_GET['join'] ) && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$to = (string) get_permalink( $main );
			if ( '' !== $to ) {
				$qs = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				parse_str( $qs, $keep );
				unset( $keep['page_id'], $keep['pagename'] );
				wp_safe_redirect( $keep ? $to . ( false === strpos( $to, '?' ) ? '?' : '&' ) . http_build_query( $keep, '', '&', PHP_QUERY_RFC3986 ) : $to, 301 );
				exit;
			}
		}
		if ( isset( $_GET['swp_view'] ) && ! isset( $_GET['sp_page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only picks a screen.
			$to = self::legacy_screen( sanitize_key( wp_unslash( $_GET['swp_view'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( '' !== $to ? add_query_arg( 'sp_page', $to, remove_query_arg( 'swp_view' ) ) : remove_query_arg( 'swp_view' ) );
			exit;
		}
		if ( $post && 'catalog' !== $which && (int) get_option( 'songpress_app_' . $which ) !== (int) $post->ID ) {
			update_option( 'songpress_app_' . $which, (int) $post->ID );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-SP-User: ' . get_current_user_id() ); // the offline worker keeps app pages per person
		$css  = esc_url( SONGPRESS_URL . 'assets/songpress.css?ver=' . songpress_asset_ver( 'songpress.css' ) );
		$here = $post ? get_permalink( $post ) : $legacy;
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . Songpress_Textsize::html_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( 'SongPress' ) . '</title><link rel="icon" href="' . esc_url( SONGPRESS_URL . 'assets/icon.svg' ) . '" type="image/svg+xml"><link rel="stylesheet" href="' . $css . '">' . Songpress_Push::head() . '</head><body class="sp-body">' . '<script>(function(){/* Search boxes search as you type: a pause in typing sends the search, no button and no Return. Lists that update in place (Works) have their own script; other search forms reload and put you back in the box where you were. */var t=0,K="sp_refocus";try{var r=JSON.parse(sessionStorage.getItem(K)||"null");sessionStorage.removeItem(K);if(r)document.addEventListener("DOMContentLoaded",function(){var i=document.querySelector("form[method=get] input[name=\""+r.n+"\"]");if(i){i.focus();var l=i.value.length;try{i.setSelectionRange(l,l)}catch(e){}}})}catch(e){}function live(i){var f=i&&i.form;return f&&i.type==="search"&&(f.getAttribute("method")||"").toLowerCase()==="get"&&!f.classList.contains("songpress-search")}document.addEventListener("input",function(e){var i=e.target;if(!live(i))return;clearTimeout(t);t=setTimeout(function(){try{sessionStorage.setItem(K,JSON.stringify({n:i.name}))}catch(x){}i.form.submit()},650)});document.addEventListener("search",function(e){var i=e.target;if(live(i)&&i.value===""){clearTimeout(t);i.form.submit()}},true)})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! is_user_logged_in() && isset( $_GET['join'] ) && '' !== ( $join = Songpress_Sessions::join_screen( sanitize_key( wp_unslash( $_GET['join'] ) ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- the token is checked inside.
			echo $join; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} elseif ( ! is_user_logged_in() ) {
			echo self::login_screen( $here ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} else {
			echo self::shell( $which, $here ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</body></html>';
		exit;
	}

	private static function login_screen( $here ) {
		$failed = isset( $_GET['sp_login'] ) && 'failed' === $_GET['sp_login'];
		// Signing in lands on the works list, unless the visitor came by a link to something specific.
		$dest = $here;
		$args = $_GET; // phpcs:ignore WordPress.Security.NonceVerification
		unset( $args['sp_login'], $args['sp_user'] );
		if ( ! $args && self::main_id( 'catalog' ) ) {
			$dest = get_permalink( self::main_id( 'catalog' ) );
		}
		$o  = '<div class="sp-login"><main>';
		$o .= '<img class="sp-login-logo" src="' . esc_url( SONGPRESS_URL . 'assets/stacked-amber.svg' ) . '" alt="SongPress, a song catalog manager">';
		$o .= '<section class="sp-card"><h1>' . esc_html__( 'Log in', 'songpress' ) . '</h1><p class="sp-sub">' . esc_html__( 'Your songs, releases and earnings in one place.', 'songpress' ) . '</p>';
		if ( $failed ) {
			$o .= '<p class="sp-err" role="alert">' . esc_html__( 'That username or password did not work. Check them and try again.', 'songpress' ) . '</p>';
		}
		if ( isset( $_GET['sp_login'] ) && 'expired' === $_GET['sp_login'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="sp-err" role="alert">' . esc_html__( 'That link has already been used or has lapsed. Ask for a new one.', 'songpress' ) . '</p>';
		}
		$o .= '<form method="post" action="' . esc_url( site_url( 'wp-login.php', 'login_post' ) ) . '">';
		$o .= '<label for="sp-u">' . esc_html__( 'Username', 'songpress' ) . '</label><input id="sp-u" name="log" type="text" value="' . esc_attr( isset( $_GET['sp_user'] ) ? sanitize_user( wp_unslash( $_GET['sp_user'] ) ) : '' ) . '" autocomplete="username" autocapitalize="none" required>';
		$o .= '<label for="sp-p">' . esc_html__( 'Password', 'songpress' ) . '</label><input id="sp-p" name="pwd" type="password" autocomplete="current-password" required>';
		$o .= '<input type="hidden" name="rememberme" value="forever"><input type="hidden" name="sp_app" value="1"><input type="hidden" name="redirect_to" value="' . esc_url( remove_query_arg( 'sp_login', $dest ) ) . '">';
		$o .= '<button type="submit">' . esc_html__( 'Log in', 'songpress' ) . '</button></form>';
		if ( isset( $_GET['sp_login'] ) && 'asked' === $_GET['sp_login'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$o .= '<p class="sp-sub" role="status">' . esc_html__( 'Thanks. The people who run this have been told, and will send you a link to choose a new password.', 'songpress' ) . '</p>';
		}
		$o .= '<details class="sp-forgot"><summary>' . esc_html__( 'Forgot my password', 'songpress' ) . '</summary><form method="post" action="' . esc_url( remove_query_arg( array( 'sp_login', 'sp_forgot' ) ) ) . '"><input type="hidden" name="sp_forgot" value="1"><label for="sp-who">' . esc_html__( 'Your username or email', 'songpress' ) . '</label><input id="sp-who" name="sp_who" type="text" autocomplete="username" autocapitalize="none" value="' . esc_attr( isset( $_GET['sp_user'] ) ? sanitize_user( wp_unslash( $_GET['sp_user'] ) ) : '' ) . '" required><button type="submit">' . esc_html__( 'Tell the admin', 'songpress' ) . '</button></form></details></section>'; // phpcs:ignore WordPress.Security.NonceVerification
		$o .= '<p class="sp-forgot">' . sprintf( /* translators: %s: link to the ChordPro tool */ esc_html__( 'Looking for a chord-sheet program like Songpress (Skeed / Lallulli)? Use the %s, free, no login.', 'songpress' ), '<a href="' . esc_url( Songpress_ChordTool::url() ) . '">' . esc_html__( 'web ChordPro tool', 'songpress' ) . '</a>' ) . '</p>';
		$o .= wp_kses_post( songpress_public_donate_link() ) . '</main></div>';
		return $o;
	}

	/** The keyboard shortcut list: the ? key or the Shortcuts item at the bottom of the side menu. Sessions adds its own keys. */
	private static function shortcuts() {
		$cmd = ( isset( $_SERVER['HTTP_USER_AGENT'] ) && false !== strpos( (string) $_SERVER['HTTP_USER_AGENT'], 'Mac' ) ) ? '&#8984;' : 'Ctrl'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$row = function ( $label, $keys ) {
			return '<li><span>' . esc_html( $label ) . '</span><kbd>' . $keys . '</kbd></li>';
		};
		$all = $row( __( 'Search this list', 'songpress' ), '/' ) . $row( __( 'Search everything', 'songpress' ), $cmd . ' K' ) . $row( __( 'Play or pause music', 'songpress' ), 'Space' ) . $row( __( 'Save a note', 'songpress' ), $cmd . ' S' ) . $row( __( 'Close a box', 'songpress' ), 'Esc' ) . $row( __( 'This list', 'songpress' ), '?' );
		$ses = $row( __( 'Play or stop', 'songpress' ), 'Space' ) . $row( __( 'Record', 'songpress' ), 'R' ) . $row( __( 'Back to start', 'songpress' ), 'Home' ) . $row( __( 'Loop', 'songpress' ), 'L' ) . $row( __( 'Click', 'songpress' ), 'C' ) . $row( __( 'Tap tempo', 'songpress' ), 'T' ) . $row( __( 'Drums', 'songpress' ), 'D' ) . $row( __( 'Split at the playhead', 'songpress' ), 'S' ) . $row( __( 'Use the picked take', 'songpress' ), 'U' ) . $row( __( 'Delete', 'songpress' ), 'Delete' ) . $row( __( 'Cut, copy, paste', 'songpress' ), $cmd . ' X C V' ) . $row( __( 'Duplicate', 'songpress' ), $cmd . ' D' ) . $row( __( 'Add a marker', 'songpress' ), 'M' ) . $row( __( 'Previous or next marker', 'songpress' ), ', .' ) . $row( __( 'Zoom in or out', 'songpress' ), '+ &minus;' ) . $row( __( 'Zoom to fit', 'songpress' ), 'Z' );
		$o   = '<div class="sp-kb" id="sp-kb" hidden role="dialog" aria-modal="true" aria-labelledby="sp-kb-h"><div class="sp-kb-box"><button type="button" class="sp-kb-x" aria-label="' . esc_attr__( 'Close', 'songpress' ) . '">Esc</button><h3 id="sp-kb-h">' . esc_html__( 'Keyboard shortcuts', 'songpress' ) . '</h3>';
		$o  .= '<div class="sp-kb-ses"><h4>' . esc_html__( 'Sessions', 'songpress' ) . '</h4><ul>' . $ses . '</ul></div><h4>' . esc_html__( 'Everywhere', 'songpress' ) . '</h4><ul>' . $all . '</ul></div></div>';
		$o  .= '<script>(function(){var d=document.getElementById("sp-kb");if(!d)return;function open(){d.classList.toggle("sp-kb-in-ses",!!document.querySelector(".spd, .sp-daw, [data-sp-daw]")||/[?&]sp_page=sessions/.test(location.search));d.hidden=false;d.querySelector(".sp-kb-x").focus()}function close(){d.hidden=true}'
			. 'document.addEventListener("keydown",function(e){var t=e.target||{};if(e.key==="Escape"&&!d.hidden){close();return}if(e.key!=="?"||e.metaKey||e.ctrlKey||e.altKey||/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName||"")||t.isContentEditable)return;e.preventDefault();d.hidden?open():close()});'
			. 'document.addEventListener("click",function(e){if(e.target.closest&&e.target.closest(".sp-kbbtn")){e.preventDefault();e.stopImmediatePropagation();open();return}if(!d.hidden&&(e.target===d||e.target.closest(".sp-kb-x")))close()},true)})();</script>';
		return $o;
	}

	private static function nav_item( $href, $label, $icon, $on, $badge = 0, $badge_title = '' ) {
		return '<a href="' . esc_url( $href ) . '"' . ( $on ? ' aria-current="page" class="on"' : '' ) . '>' . $icon . esc_html( $label ) . ( $badge > 0 ? ' <span class="sp-badge" title="' . esc_attr( '' !== $badge_title ? $badge_title : __( 'Follow-ups due', 'songpress' ) ) . '">' . (int) $badge . '</span>' : '' ) . '</a>';
	}

	/** A group in the rail that opens in place: More, and the person's own name. It starts open when the page you are on is inside it ($show). The badge shows on the closed group, so nothing waiting is hidden. */
	private static function nav_group( $class, $head, $items, $badge = 0, $badge_title = '', $show = true ) {
		$open = $show && false !== strpos( $items, 'aria-current="page"' );
		return '<details class="sp-group ' . esc_attr( $class ) . '"' . ( $open ? ' open' : '' ) . '><summary>' . $head . ( $badge > 0 ? '<span class="sp-badge" title="' . esc_attr( $badge_title ) . '">' . (int) $badge . '</span>' : '' ) . '<svg class="sp-caret" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary><div class="sp-items">' . $items . '</div></details>';
	}

	/**
	 * Each rail item remembers where you were in it. Leaving a section files its address (search, open work, open note…);
	 * clicking another section's item goes back to where you left it, and clicking the section you are already in starts it over.
	 */
	private static function nav_memory() {
		return '<script>(function(){var s=document.currentScript,n=s&&s.closest("nav");if(!n)return;var K="spnav:' . (int) get_current_user_id() . ':",on=n.querySelector("a.on");'
			. 'function key(a){var u=new URL(a.href);return(u.searchParams.get("sp_page")||"")+(u.searchParams.get("sp_radio")?"|radio":"")+"|"+u.pathname}'
			. 'function clean(h){var u=new URL(h);["sp_deleted","sp_bulk","sp_bskip","sp_err","sp_saved","m_ok","m_err","nj_go"].forEach(function(k){u.searchParams.delete(k)});return u.toString()}'
			. 'function save(){if(!on)return;try{localStorage.setItem(K+key(on),clean(location.href))}catch(e){}}'
			. 'save();window.addEventListener("pagehide",function(){if(document.contains(n))save()});'
			. 'n.addEventListener("click",function(e){var a=e.target.closest("a[href]");if(!a||a===on||e.button||e.metaKey||e.ctrlKey||e.shiftKey||/action=logout/.test(a.href))return;save();try{var t=localStorage.getItem(K+key(a));if(t&&new URL(t).origin===location.origin){e.preventDefault();if(window.SPGO)window.SPGO(t);else location.href=t}}catch(x){}})}());</script>';
	}

	private static function shell( $which, $here ) {
		$svg = function ( $d ) {
			return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">' . $d . '</svg>';
		};
		$songs   = $svg( '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>' );
		$me      = $svg( '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>' );
		$people  = $svg( '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5M17 11a3 3 0 100-6M21 20c0-2-1.5-3.6-4-4.4"/>' );
		$manage  = $svg( '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/>' );
		$out     = '<a href="' . esc_url( wp_logout_url( $here ) ) . '">' . $svg( '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>' ) . esc_html__( 'Log out', 'songpress' ) . '</a>';
		$cat_url = self::main_id( 'catalog' ) ? get_permalink( self::main_id( 'catalog' ) ) : $here;
		$pro_url = self::main_id( 'profile' ) ? get_permalink( self::main_id( 'profile' ) ) : $here;
		$page    = isset( $_GET['sp_page'] ) ? sanitize_key( wp_unslash( $_GET['sp_page'] ) ) : '';
		$in_app  = '' === $page && ! isset( $_GET['sp_radio'] );
		$cu      = wp_get_current_user();
		$pf      = Songpress_Profiles::find( $cu->display_name, 'person' ); // the picture made on the Profile screen, as on the phone
		$avatar  = $pf ? Songpress_Profiles::photo_url( $pf ) : '';
		$who     = '' !== trim( (string) $cu->display_name ) ? $cu->display_name : __( 'Profile', 'songpress' );
		$face    = $avatar ? '<img class="sp-me" src="' . esc_url( $avatar ) . '" width="30" height="30" alt="">' : ( '' !== trim( (string) $cu->display_name ) ? Songpress_Profiles::chip( $who, 30, 'person' ) : $me );
		$phone = Songpress_Caps::is_phone();
		$mk    = function ( $slug, $label, $icon, $cap, $badge = 0, $badge_title = '' ) use ( $cat_url, $page ) {
			$on = $page === $slug || ( 'money' === $slug && in_array( $page, array( 'share-gaps', 'early-mlc' ), true ) ) || ( 'settings' === $slug && in_array( $page, array( 'backups', 'media', 'health', 'earnings', 'activity', 'uploads', 'tools', 'register' ), true ) ) || ( 'settings' === $slug && Songpress_Screens::is_tool( $page ) ) || ( 'registrations' === $slug && 'agreements' === $page ) || ( 'agreements' === $slug && 'registrations' === $page );
			return Songpress_Caps::can( $cap ) ? self::nav_item( add_query_arg( 'sp_page', $slug, $cat_url ), $label, $icon, $on, $badge, $badge_title ) : '';
		};
		// The rail: what is used every day, one line each. Everything else is one click away under More, and your own things are under your name at the bottom.
		$nav = Songpress_Caps::can_view() ? self::nav_item( $cat_url, __( 'Works', 'songpress' ), $songs, 'catalog' === $which && $in_app ) : '';
		if ( Songpress_Caps::can( 'journal' ) && ! $phone ) {
			$nav .= $mk( 'notes', __( 'Notes', 'songpress' ), $svg( '<path d="M6 3h12a1 1 0 011 1v16a1 1 0 01-1 1H6zM6 3v18M10 8h5M10 12h5"/>' ), 'journal' );
		}
		if ( Songpress_Caps::can_view() ) { // Radio: on the phone a tab, on the desktop a music app of its own
			$nav .= self::nav_item( add_query_arg( 'sp_radio', '1', $cat_url ), __( 'Radio', 'songpress' ), $svg( '<circle cx="12" cy="12" r="2"/><path d="M8 8a5.7 5.7 0 000 8M16 8a5.7 5.7 0 010 8M5 5a10 10 0 000 14M19 5a10 10 0 010 14"/>' ), 'catalog' === $which && isset( $_GET['sp_radio'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( Songpress_Caps::can( 'sessions' ) ) {
			$nav .= self::nav_item( add_query_arg( 'sp_page', 'sessions', $cat_url ), __( 'Sessions', 'songpress' ), $svg( '<path d="M12 3a3 3 0 00-3 3v6a3 3 0 006 0V6a3 3 0 00-3-3zM5 11a7 7 0 0014 0M12 18v3"/>' ), 'sessions' === $page || ( ! Songpress_Caps::can_view() && 'catalog' === $which ) );
		}
		$more = array();
		$due  = 0;
		if ( Songpress_Caps::can( 'money' ) && ! $phone ) {
			$nav .= $mk( 'money', __( 'Money', 'songpress' ), $svg( '<circle cx="12" cy="12" r="9"/><path d="M14.5 9a2.5 2 0 00-2.5-1.5c-1.5 0-2.5.8-2.5 2s1 1.7 2.5 2 2.5.8 2.5 2-1 2-2.5 2A2.5 2 0 019.5 15M12 6v1.5M12 16.5V18"/>' ), 'money' ) . $mk( 'stats', __( 'Stats', 'songpress' ), $svg( '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>' ), 'money' );
		}
		if ( Songpress_Caps::can( 'view_all' ) && ! $phone ) {
			$more[] = $mk( 'calendar', __( 'Calendar', 'songpress' ), $svg( '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M8 14h2M14 14h2M8 18h2"/>' ), 'view_all' );
		}
		if ( Songpress_Caps::can( 'pitch' ) && ! $phone ) {
			$due    = (int) Songpress_Pitch::due_count();
			$more[] = $mk( 'pitch', __( 'Pitch', 'songpress' ), $svg( '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>' ), 'pitch', $due );
		}
		if ( ! $phone ) {
			$more[] = $mk( 'publishing', __( 'Publishing guide', 'songpress' ), $svg( '<path d="M9 6h12M9 12h12M9 18h12M3 6l1.5 1.5L7 5M3 12l1.5 1.5L7 11M3.5 18h3"/>' ), 'registrations' );
		}
		$old = 0;
		if ( Songpress_Caps::can( 'agreements' ) && ! $phone ) { // the badge: signed agreements whose song has other writers or shares now
			$old    = Songpress_SplitCheck::count();
			$more[] = $mk( 'agreements', __( 'Agreements', 'songpress' ), $svg( '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4M9 12h6"/><path d="M9 17c1-2 2-2 2.5 0s1.5 1 3.5-.5"/>' ), 'agreements', $old, __( 'Out of date', 'songpress' ) );
		}
		$lic = $phone ? null : Songpress_Licenses::menu(); // null until a version has a license
		$lct = __( 'Cover licenses that ended or end soon', 'songpress' );
		if ( null !== $lic ) {
			$more[] = self::nav_item( add_query_arg( 'sp_page', 'licenses', $cat_url ), __( 'Cover licenses', 'songpress' ), $svg( '<path d="M6 3h9l4 4v14H6zM15 3v4h4M9 12h7M9 16h4"/>' ), 'licenses' === $page, $lic, $lct );
		}
		if ( Songpress_Transcriber::can_use() ) {
			$wave = $svg( '<path d="M5 3h14M6 3v18M10 3v18M14 3v18M18 3v18M6 9h12M6 15h12M6 21h12"/><circle cx="10" cy="6" r="1.8" fill="currentColor"/><circle cx="14" cy="12" r="1.8" fill="currentColor"/><circle cx="18" cy="12" r="1.8" fill="currentColor"/>' ); // a guitar chord box
			// on the desktop it opens inside the app, under the rail; a phone has no screens, so it goes to the page itself
			$more[] = $phone ? self::nav_item( Songpress_Transcriber::url(), __( 'ChordPRO', 'songpress' ), $wave, false ) : $mk( 'transcriber', __( 'ChordPRO', 'songpress' ), $wave, 'edit_own' );
		}
		if ( Songpress_Caps::can( 'money' ) && ! $phone ) {
			$more[] = $mk( 'app', __( 'App Usage', 'songpress' ), $svg( '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>' ), 'members' );
		}
		$more = array_values( array_filter( $more ) );
		if ( count( $more ) > 1 ) {
			$why = ! $lic ? __( 'Follow-ups due', 'songpress' ) : ( $due ? __( 'Follow-ups due and cover licenses', 'songpress' ) : $lct );
			if ( $old ) {
				$why = $due || $lic ? $why . ', ' . __( 'agreements out of date', 'songpress' ) : __( 'Agreements out of date', 'songpress' );
			}
			$nav .= self::nav_group( 'sp-more', $svg( '<path d="M4 7h16M4 12h16M4 17h10"/>' ) . '<span>' . esc_html__( 'More', 'songpress' ) . '</span>', implode( '', $more ), $due + $old + (int) $lic, $why );
		} else {
			$nav .= implode( '', $more ); // a single page needs no group around it
		}
		// People now lives in Settings: the item is there for anyone who can open either, and carries the password-request badge
		$set_on = in_array( $page, array( 'settings', 'backups', 'media', 'health', 'earnings', 'activity', 'uploads', 'tools', 'register', 'people', 'link', 'artists' ), true ) || Songpress_Screens::is_tool( $page );
		$asks   = Songpress_Caps::can( 'logins' ) ? count( Songpress_Access::asks() ) : 0;
		$has_set = Songpress_Caps::can( 'settings' ) || Songpress_Caps::can( 'members' );
		$alert  = Songpress_Push::item();
		$mine   = self::nav_item( $pro_url, __( 'My page', 'songpress' ), $me, 'profile' === $which )
			. ( '' !== $alert ? '<div class="sp-alert"><span>' . esc_html__( 'Alerts on this device', 'songpress' ) . '</span>' . $alert . '</div>' : '' )
			. '<a href="#shortcuts" class="sp-kbbtn" title="' . esc_attr__( 'Keyboard shortcuts (?)', 'songpress' ) . '">' . $svg( '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 015 .5c0 1.7-2.5 2-2.5 3.5M12 17h.01"/>' ) . esc_html__( 'Shortcuts', 'songpress' ) . '</a>'
			. ( $has_set ? self::nav_item( add_query_arg( 'sp_page', Songpress_Caps::can( 'settings' ) ? 'settings' : 'people', $cat_url ), __( 'Settings', 'songpress' ), $manage, $set_on, $asks, __( 'Asked for a new password', 'songpress' ) ) : '' )
			. $out;
		$bell = '<a href="' . esc_url( add_query_arg( 'sp_page', 'notifications', $cat_url ) ) . '" class="sp-inbox' . ( 'notifications' === $page ? ' on' : '' ) . '"' . ( 'notifications' === $page ? ' aria-current="page"' : '' ) . ' title="' . esc_attr__( 'Notifications', 'songpress' ) . '" aria-label="' . esc_attr__( 'Notifications', 'songpress' ) . '">' . $svg( '<path d="M6 8a6 6 0 0112 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 004 0"/>' ) . ( ( $un = Songpress_Push::unread( get_current_user_id() ) ) > 0 ? '<span class="sp-badge" title="' . esc_attr__( 'Not dealt with yet', 'songpress' ) . '">' . (int) $un . '</span>' : '' ) . '</a>';
		$bot  = '<div class="sp-who">' . self::nav_group( 'sp-mine', $face . '<span>' . esc_html( $who ) . '</span>', $mine, $asks, __( 'Asked for a new password', 'songpress' ), false ) . $bell . '</div>';
		$desk = ! Songpress_Caps::is_phone() && Songpress_Caps::can_view();
		// the desktop player: the engine and the bar load once, outside the page, so moving between pages never stops the music
		$play = $desk ? Songpress_Radio::player_tag() . Songpress_Reactions::boot() : '';
		$body = do_shortcode( 'catalog' === $which ? '[songpress_catalog]' : '[songpress_profile]' );
		return Songpress_Push::install_banner() . $play . self::shortcuts() . '<div class="sp-shell' . ( ! wp_is_mobile() && Songpress_Caps::is_phone() ? ' sp-phone' : '' ) . '"><nav class="sp-side" aria-label="SongPress"><div class="sp-side-logo"><img src="' . esc_url( SONGPRESS_URL . 'assets/icon.svg' ) . '" width="36" height="36" alt=""><span class="sp-side-name"><b>SongPress</b></span></div>' . $nav . '<span class="sp-grow"></span>' . $bot . self::nav_memory() . '</nav><main class="sp-main">' . $body . '</main></div>' . Songpress_Push::script_tag() . Songpress_Push::badge_script() . Songpress_Search::script_tag() . Songpress_Push::offline_tag() . Songpress_BackupCopies::announce() . '<script src="' . esc_url( SONGPRESS_URL . 'assets/shell.js?v=' . SONGPRESS_VERSION ) . '" defer></script>';
	}

	private static function gate() {
		if ( ! is_user_logged_in() ) {
			return '<div class="sp-app"><p class="songpress-note">' . sprintf(
				/* translators: %s: login link */
				esc_html__( 'Please %s to see your songs.', 'songpress' ),
				'<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'log in', 'songpress' ) . '</a>'
			) . '</p></div>';
		}
		if ( ! Songpress_Caps::can_view() ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Your account cannot see the catalog.', 'songpress' ) . '</p></div>';
		}
		return '';
	}

	/** No cover art yet: the first letters of the title on a tile in the genre's color (--sp-g, set on the row). */
	public static function initials_art( $title, $class ) {
		$words = array_values( array_filter( preg_split( '/\s+/u', trim( preg_replace( '/[^\p{L}\p{N}\s]+/u', '', (string) $title ) ) ), 'strlen' ) );
		if ( count( $words ) > 1 && in_array( strtolower( $words[0] ), array( 'the', 'a', 'an' ), true ) ) {
			array_shift( $words );
		}
		$ini = '';
		foreach ( array_slice( $words, 0, 2 ) as $w ) {
			$ini .= function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $w, 0, 1 ) ) : strtoupper( substr( $w, 0, 1 ) );
		}
		return '<span class="' . esc_attr( $class ) . ' songpress-noart songpress-ini" aria-hidden="true">' . ( '' !== $ini ? esc_html( $ini ) : '&#9835;' ) . '</span>';
	}

	private static function art( $s, $class ) {
		$src = Songpress_Media::art_url( $s, 'medium' );
		if ( '' === $src ) {
			return '<span class="' . esc_attr( $class ) . ' songpress-noart" aria-hidden="true">&#9835;</span>';
		}
		return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" alt="" loading="lazy">';
	}

	public static function catalog( $atts = array() ) {
		// Writing sessions open on the desktop and on phones (a phone has no other screens). Someone who can only use sessions lands on them.
		if ( is_user_logged_in() && Songpress_Caps::can( 'sessions' ) && ( ( isset( $_GET['sp_page'] ) && 'sessions' === $_GET['sp_page'] ) || ! Songpress_Caps::can_view() ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only picks a screen.
			wp_enqueue_style( 'songpress' );
			return Songpress_Sessions::render();
		}
		if ( $msg = self::gate() ) {
			return $msg;
		}
		if ( ! isset( $_GET['sp_page'] ) && Songpress_Setup::due() ) { // phpcs:ignore WordPress.Security.NonceVerification -- a brand-new site: three questions first
			wp_enqueue_style( 'songpress' );
			return Songpress_Setup::render();
		}
		$desktop = ! Songpress_Caps::is_phone(); // phones and tablets only view; managing and editing is for the desktop app
		if ( $desktop && isset( $_GET['sp_radio'] ) ) { // Radio on the desktop: sidebar, song table, the player on top
			wp_enqueue_style( 'songpress' );
			return '<div class="songpress sp-app sp-rdd-app">' . Songpress_Radio::render_desktop() . '</div>';
		}
		if ( ! $desktop && isset( $_GET['sp_radio'] ) ) { // Radio on the phone: playlists and the Now Playing page
			wp_enqueue_style( 'songpress' );
			return '<div class="songpress sp-app">' . ( $desktop ? '' : self::userbar( 'catalog' ) ) . Songpress_Radio::render() . self::tabs( 'radio' ) . '</div>';
		}
		if ( ! $desktop && isset( $_GET['sp_notes'] ) && Songpress_Caps::can( 'alerts' ) ) { // Notifications (phone, Administrators)
			wp_enqueue_style( 'songpress' );
			return '<div class="songpress sp-app">' . self::userbar( 'catalog' ) . Songpress_Push::inbox_html() . self::tabs( 'people' ) . '</div>';
		}
		if ( ! $desktop && isset( $_GET['sp_people'] ) && Songpress_Caps::can( 'access' ) ) { // People (phone, Administrators)
			wp_enqueue_style( 'songpress' );
			return '<div class="songpress sp-app">' . self::userbar( 'catalog' ) . Songpress_Access::mobile() . self::tabs( 'people' ) . '</div>';
		}
		if ( $desktop && isset( $_GET['sp_page'] ) ) {
			return Songpress_Screens::render( sanitize_key( wp_unslash( $_GET['sp_page'] ) ) );
		}
		if ( $desktop && isset( $_GET['sp_members'] ) ) {
			return Songpress_Persons::render();
		}
		if ( $desktop && isset( $_GET['sp_edit'] ) ) {
			$e = sanitize_text_field( wp_unslash( $_GET['sp_edit'] ) );
			return Songpress_Editor::render( 'new' === $e ? 0 : absint( $e ) );
		}
		wp_enqueue_style( 'songpress' );
		$uid = get_current_user_id();
		if ( $desktop && isset( $_GET['sp_song'] ) && empty( $_GET['sp_view'] ) && Songpress_Caps::can_edit_song( absint( $_GET['sp_song'] ) ) ) {
			return Songpress_Editor::render( absint( $_GET['sp_song'] ) ); // people who can edit a song open it in the editor
		}
		if ( ! $desktop && isset( $_GET['sp_song'], $_GET['sp_pedit'] ) ) { // Writers and above: lyrics and notes on the phone
			return '<div class="songpress sp-app">' . Songpress_PhoneEdit::render( absint( $_GET['sp_song'] ) ) . '</div>';
		}
		if ( isset( $_GET['sp_song'] ) ) {
			return self::song_view( absint( $_GET['sp_song'] ), $uid ); // nothing under the chart
		}
		$q      = isset( $_GET['sp_q'] ) ? sanitize_text_field( wp_unslash( $_GET['sp_q'] ) ) : '';
		$status = isset( $_GET['sp_status'] ) ? sanitize_key( wp_unslash( $_GET['sp_status'] ) ) : '';
		$status = isset( Songpress_Songs::statuses()[ $status ] ) ? $status : '';
		$filt   = $desktop ? Songpress_Filters::params() : array_intersect_key( Songpress_Filters::params(), array( 'sp_stage' => 1 ) ); // the Filter button: status, genre, writer, band, registered, year
		list( $order, $dir ) = Songpress_Steps::sort(); // the heading last clicked is remembered
		$len    = isset( $_GET['sp_n'] ) ? absint( $_GET['sp_n'] ) : 100;
		$len    = ( $len >= 100 && $len <= 1000 && 0 === $len % 100 ) ? $len : 100;
		$pg     = isset( $_GET['sp_pg'] ) ? max( 1, absint( $_GET['sp_pg'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$res    = Songpress_Songs::query( array( 'search' => $q, 'status' => $status, 'per_page' => $len, 'page' => $pg, 'order' => $order, 'dir' => $dir, 'user_id' => Songpress_Caps::can( 'view_all' ) ? 0 : $uid ) + ( $desktop ? Songpress_Filters::args() : array( 'stage' => $filt['sp_stage'] ?? '' ) ) );
		$out    = '<div class="songpress sp-app">' . ( $desktop ? self::tabs( 'catalog', 'top' ) : self::userbar( 'catalog' ) );
		if ( $desktop && isset( $_GET['sp_deleted'] ) ) {
			$out .= '<p class="songpress-toast" role="status">' . esc_html( sprintf( /* translators: %d: number of songs */ _n( 'Deleted %d song.', 'Deleted %d songs.', absint( $_GET['sp_deleted'] ), 'songpress' ), absint( $_GET['sp_deleted'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( $desktop && isset( $_GET['sp_bulk'] ) ) {
			$out .= '<p class="songpress-toast" role="status">' . esc_html( sprintf( /* translators: 1: songs changed, 2: songs skipped */ __( 'Updated %1$d songs. Skipped %2$d (not allowed, or the field does not apply to an original work).', 'songpress' ), absint( $_GET['sp_bulk'] ), absint( $_GET['sp_bskip'] ?? 0 ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( $desktop && isset( $_GET['sp_err'] ) ) {
			$out .= '<p class="songpress-toast" role="status">' . esc_html( sanitize_text_field( wp_unslash( $_GET['sp_err'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}

		$out   .= '<script>(function(){var t=document.querySelectorAll(".songpress-toast");if(!t.length)return;try{var u=new URL(location.href);["sp_deleted","sp_bulk","sp_bskip","sp_err"].forEach(function(k){u.searchParams.delete(k);});history.replaceState(null,"",u.toString());}catch(e){}t.forEach(function(n){setTimeout(function(){n.classList.add("out");setTimeout(function(){n.remove();},500);},4000);});})();</script>';
		$lenbox = '';
		if ( $desktop ) {
			$ov = '<form method="get" class="songpress-len"><label>' . esc_html__( 'Show', 'songpress' ) . ' <select name="sp_n" onchange="this.form.submit()">';
			for ( $i = 100; $i <= 1000; $i += 100 ) {
				$ov .= '<option value="' . $i . '"' . selected( $len, $i, false ) . '>' . $i . '</option>';
			}
			$all = Songpress_Songs::query( array( 'per_page' => 1, 'user_id' => Songpress_Caps::can( 'view_all' ) ? 0 : $uid ) );
			$ov .= '</select> <span class="songpress-lencount">' . esc_html( sprintf( /* translators: %s: number of works in the system */ __( 'of %s', 'songpress' ), number_format_i18n( (int) $all['total'] ) ) ) . '</span></label>';
			foreach ( array( 'sp_q' => $q, 'sp_status' => $status, 'sp_sort' => $order, 'sp_dir' => $dir ) + $filt as $k => $v ) {
				if ( '' !== $v ) {
					$ov .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
				}
			}
			$ov .= '</form>';
			$lenbox = $ov;
		}
		$exp    = $desktop ? '<a class="songpress-export" target="_blank" rel="noopener" href="' . esc_url( Songpress_Export::url( 'list', array_filter( array( 'sp_q' => $q, 'sp_status' => $status, 'sp_sort' => $order, 'sp_dir' => $dir ) + $filt, 'strlen' ) ) ) . '" title="' . esc_attr__( 'Export this list as a PDF', 'songpress' ) . '">' . esc_html__( 'Export catalog', 'songpress' ) . '</a>' : '';
		$add    = ( $desktop && Songpress_Caps::can( 'create' ) ) ? '<a class="songpress-add" href="' . esc_url( Songpress_Editor::edit_url( 0 ) ) . '" aria-label="' . esc_attr__( 'Add a song', 'songpress' ) . '" title="' . esc_attr__( 'Add a song', 'songpress' ) . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>' . esc_html__( 'Add a song', 'songpress' ) . '</span></a>' : '';
		$pager  = '';
		if ( $desktop ) { // previous and next, under the search bar (always shown, dimmed when there is nowhere to go)
			$pages = max( 1, (int) ceil( (int) $res['total'] / $len ) );
			$pg    = min( $pg, $pages );
			$from  = (int) $res['total'] ? ( $pg - 1 ) * $len + 1 : 0;
			$to    = min( (int) $res['total'], $pg * $len );
			$at    = function ( $n ) { // the same list (search, filters, sort, how many) at page $n; the messages a finished delete or bulk edit left in the address stay behind
				return add_query_arg( array( 'sp_pg' => 1 === $n ? false : $n, 'sp_deleted' => false, 'sp_bulk' => false, 'sp_bskip' => false, 'sp_err' => false ) );
			};
			$prev  = $pg > 1 ? '<a class="songpress-pg" rel="prev" aria-label="' . esc_attr__( 'Previous page', 'songpress' ) . '" href="' . esc_url( $at( $pg - 1 ) ) . '">&lsaquo;</a>' : '<span class="songpress-pg off" aria-hidden="true">&lsaquo;</span>';
			$next  = $pg < $pages ? '<a class="songpress-pg" rel="next" aria-label="' . esc_attr__( 'Next page', 'songpress' ) . '" href="' . esc_url( $at( $pg + 1 ) ) . '">&rsaquo;</a>' : '<span class="songpress-pg off" aria-hidden="true">&rsaquo;</span>';
			/* translators: 1: first row, 2: last row, 3: total search results */
			$range = sprintf( __( '%1$s to %2$s of %3$s', 'songpress' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( (int) $res['total'] ) );
			$pager = '<nav class="songpress-pager" aria-label="' . esc_attr__( 'Pages', 'songpress' ) . '">' . self::page_numbers( $pg, $pages, $at ) . '<span class="songpress-pgstep">' . $prev . '<span class="songpress-pgn">' . esc_html( $range ) . '</span>' . $next . '</span>' . $exp . '</nav>';
		}
		$search = '<form method="get" class="songpress-search">' . ( $desktop && 100 !== $len ? '<input type="hidden" name="sp_n" value="' . (int) $len . '">' : '' );
		foreach ( $filt as $k => $v ) {
			$search .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$search .= '<input type="search" name="sp_q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Songs, people, lyrics, style, numbers', 'songpress' ) . '" aria-label="' . esc_attr__( 'Search songs', 'songpress' ) . '"></form>';
		$bulk    = $desktop && ( Songpress_Caps::can( 'edit_any' ) || Songpress_Caps::can( 'edit_own' ) );
		if ( $desktop ) { // the page name, search and tools on the band; how many, what is filtered and the pages under it. Both stay at the top while the list moves.
			$out .= '<div class="songpress-lockhead"><div class="songpress-searchbar spe-top"><h2>' . esc_html__( 'Works', 'songpress' ) . '</h2>' . $search . Songpress_Filters::ui( $uid, (int) $res['total'], array( 'sp_q' => $q, 'sp_status' => $status, 'sp_sort' => $order, 'sp_dir' => $dir, 'sp_n' => 100 !== $len ? $len : '' ) ) . self::badges_js() . $add . '</div>'
				. '<div class="songpress-listbar">' . $lenbox . Songpress_Filters::chips() . ( $bulk ? '<button type="button" class="songpress-bulktoggle" aria-pressed="false">' . esc_html__( 'Bulk edit', 'songpress' ) . '</button>' : '' ) . $pager . '</div></div>';
		} else {
			$out .= '<div class="songpress-searchbar">' . $search . '</div><script>' . file_get_contents( SONGPRESS_DIR . 'assets/filters.js' ) . '</script>'; // phpcs:ignore WordPress.WP.AlternativeFunctions -- the list follows the search box as you type, on phones too
		}
		if ( $bulk ) {
			$out .= self::bulk_open();
		}
		$inc = $desktop && Songpress_Caps::can( 'money' ); // a thin Income column after Genre, for those who see the money
		if ( $desktop ) { // phones show the list with no column headings
			$regs = Songpress_Caps::can( 'registrations' );
			$out .= '<div class="songpress-colhead' . ( $inc ? ' songpress-inc' : '' ) . '" role="row">' . ( $bulk ? '<input type="checkbox" class="songpress-pickall" aria-label="' . esc_attr__( 'Select all', 'songpress' ) . '">' : '' ) . '<span class="songpress-ch-play"></span><span class="songpress-ch-main">';
			foreach ( array( 'serial' => __( 'No.', 'songpress' ), 'title' => __( 'Title', 'songpress' ), 'genre' => __( 'Genre', 'songpress' ), 'income' => __( 'Income', 'songpress' ), 'writer' => __( 'Writers', 'songpress' ), 'artist' => __( 'Band', 'songpress' ), 'regs' => __( 'Registered', 'songpress' ) ) as $k => $label ) {
				if ( 'income' === $k ) {
					if ( $inc ) {
						$out .= '<span class="songpress-ch-income">' . esc_html( $label ) . '</span>';
					}
					continue;
				}
				if ( 'regs' === $k ) { // not sortable: the registry chips, for those who manage registrations
					$out .= '<span class="songpress-ch-regs">' . esc_html( $regs ? $label : __( 'Status', 'songpress' ) ) . '</span>';
					continue;
				}
				$on   = ( $k === $order );
				$next = ( $on && 'asc' === $dir ) ? 'desc' : 'asc';
				$out .= '<a class="songpress-ch-' . esc_attr( $k ) . ( $on ? ' on' : '' ) . '" href="' . esc_url( add_query_arg( ( $on && 'desc' === $dir ) ? array( 'sp_sort' => '', 'sp_dir' => '', 'sp_pg' => '' ) : array( 'sp_sort' => $k, 'sp_dir' => $next, 'sp_pg' => '' ) ) ) . '"' . ( $on ? ' aria-sort="' . ( 'asc' === $dir ? 'ascending' : 'descending' ) . '"' : '' ) . '>' . esc_html( $label ) . ( $on ? ( 'asc' === $dir ? ' &#9650;' : ' &#9660;' ) : '' ) . '</a>';
			}
			$out .= '</span><span class="songpress-rel"></span></div>'; // the Release buttons need no name over them
		}
		$rx = $desktop ? array() : Songpress_Reactions::bulk( wp_list_pluck( $res['rows'], 'id' ) );
		$isrc = array(); // songs on this page that have an ISRC: the desktop list tags them Released
		if ( $desktop && $res['rows'] ) {
			global $wpdb;
			$ids  = array_map( 'intval', wp_list_pluck( $res['rows'], 'id' ) );
			$ph   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$isrc = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT song_id FROM ' . Songpress_Install::table( 'identifiers' ) . " WHERE kind = 'isrc' AND TRIM(value) <> '' AND song_id IN ({$ph})", $ids ) ) ) ); // phpcs:ignore WordPress.DB
		}
		$out .= '<ul class="songpress-list' . ( $inc ? ' songpress-inc' : '' ) . '" data-sp-list="' . esc_attr( Songpress_Steps::list_key() ) . '">'; // keeps your place: which list this is
		$income = $inc ? Songpress_Money::work_income( wp_list_pluck( $res['rows'], 'id' ) ) : array();
		$est    = $inc ? Songpress_Ccli_Unpaid::of_works( wp_list_pluck( $res['rows'], 'id' ) ) : array(); // listed by CCLI, not paid yet
		Songpress_Songs::prime_credits( wp_list_pluck( $res['rows'], 'id' ) ); // one query for every row's writers
		Songpress_Profiles::prime_photos();
		Songpress_Registrations::prime( $res['rows'] ); // the Registered column reads only this page's works
		foreach ( $res['rows'] as $s ) {
			$link  = esc_url( add_query_arg( 'sp_song', (int) $s->id ) );
			$audio = Songpress_Media::audio_url( $s );
			$src   = Songpress_Media::art_url( $s, 'medium' );
			$art   = '' !== $src ? '<img class="songpress-thumb" src="' . esc_url( $src ) . '" alt="" loading="lazy">' : self::initials_art( Songpress_Songs::list_title( $s ), 'songpress-thumb' );
			if ( '' !== $audio ) {
				$art = '<button type="button" class="songpress-play" data-src="' . esc_url( $audio ) . '" data-by="' . esc_attr( Songpress_Radio::by( $s ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: song title */ __( 'Play %s', 'songpress' ), $s->title ) ) . '">' . $art . '<span class="songpress-playicon" aria-hidden="true"></span></button>';
			} else {
				$art = '<span class="songpress-play songpress-play-off">' . $art . '</span>';
			}
			$faces  = '';
			$lfaces = '';
			$seen   = array();
			foreach ( Songpress_Songs::credits( (int) $s->id ) as $c ) {
				$k = Songpress_Profiles::key( $c->name );
				if ( 'label' === $c->role && '' !== $k && ! isset( $seen[ 'l:' . $k ] ) ) {
					$seen[ 'l:' . $k ] = 1;
					$lfaces           .= '<span class="songpress-icon" title="' . esc_attr( $c->name ) . '">' . Songpress_Profiles::chip( $c->name, 75, 'label' ) . '</span>';
					continue;
				}
				if ( 'writer' !== $c->role || '' === $k || isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = 1;
				$faces     .= '<span class="songpress-icon" title="' . esc_attr( $c->name ) . '">' . Songpress_Profiles::chip( $c->name, 75, 'person' ) . '</span>';
			}
			$band = '' !== trim( (string) $s->artist ) ? '<span class="songpress-bandname" title="' . esc_attr( $s->artist ) . '">' . esc_html( $s->artist ) . '</span>' : '';
			if ( ! $desktop ) { // phones: a card with the cover art on the right; number, release title and artist on the left, genre at the far right
				$rel   = 0 === (int) $s->version_no ? $s->title : $s->release_title; // only an original work shows the work name; a version shows its release title
				if ( 'starter' === strtolower( trim( (string) $s->stage ) ) ) {
					$rel = __( 'Starter', 'songpress' );
				}
				$none  = ( 0 !== (int) $s->version_no && '' === trim( (string) $rel ) );
				if ( $none ) {
					$rel = Songpress_Songs::display_title( $s ); // no release title yet: show the work name (its genre is on the card too)
				}
				$r     = $rx[ (int) $s->id ];
				$out  .= '<li class="songpress-card" style="--sp-g:' . esc_attr( Songpress_Songs::genre_color( $s->genre ) ) . '"' . Songpress_Reactions::attrs( $s, $r ) . '>' . $art . '<a class="songpress-cardlink" href="' . $link . '"><span class="songpress-cardtext"><span class="songpress-serial">' . esc_html( $s->serial ) . '</span><span class="songpress-title' . ( $none ? ' songpress-notitle' : '' ) . '">' . esc_html( $rel ) . '</span><span class="songpress-cardline"><span class="songpress-cardartist">' . esc_html( $s->artist ) . '</span>' . ( '' !== trim( (string) $s->genre ) ? '<span class="songpress-cardstyle">' . esc_html( $s->genre ) . '</span>' : '' ) . '</span></span></a>' . ( $r['fav'] ? '<span class="sp-rx-heart" aria-label="' . esc_attr__( 'Favorite', 'songpress' ) . '">&#9829;</span>' : '<span class="sp-rx-heart" hidden>&#9829;</span>' ) . Songpress_Reactions::tray() . '</li>';
				continue;
			}
			$mark = Songpress_Registrations::status_line( $s );
			if ( isset( $isrc[ (int) $s->id ] ) && 0 !== (int) $s->version_no && ! Songpress_Songs::is_taken_down( $s ) && '' === Songpress_Registrations::release_state( $s ) ) { // an ISRC says it is out, even with no release date typed in
				$mark = array( 'st-released', __( 'Released', 'songpress' ) );
			}
			$out .= '<li class="songpress-row" style="--sp-g:' . esc_attr( Songpress_Songs::genre_color( $s->genre ) ) . '">' . ( $bulk ? '<input type="checkbox" class="songpress-pick" name="ids[]" value="' . (int) $s->id . '" aria-label="' . esc_attr( sprintf( /* translators: %s: song title */ __( 'Select %s', 'songpress' ), $s->title ) ) . '">' : '' ) . $art . '<a class="songpress-rowlink" href="' . $link . '">'
				. '<span class="songpress-serial">' . esc_html( $s->serial ) . '</span>'
				. '<span class="songpress-title">' . esc_html( Songpress_Songs::list_title( $s ) ) . ( $mark ? '<small class="songpress-tag ' . esc_attr( $mark[0] ) . '">' . esc_html( $mark[1] ) . '</small>' : '' ) . '</span>'
				. '<span class="songpress-genre">' . esc_html( $s->genre ) . '</span>'
				. ( $inc ? '<span class="songpress-income' . ( ( $income[ (int) $s->id ] ?? 0 ) > 0 ? '' : ' none' ) . '">' . esc_html( Songpress_Money::money( $income[ (int) $s->id ] ?? 0, 2 ) ) . Songpress_Ccli_Unpaid::tag( $est[ (int) $s->id ] ?? null ) . '</span>' : '' )
				. '<span class="songpress-icons songpress-writers">' . $faces . '</span>'
				. '<span class="songpress-icons">' . $band . '</span>'
				. ( $desktop ? '<span class="songpress-regs' . ( $regs ? ' spr-m' : '' ) . '">' . ( $regs ? Songpress_Registrations::meter( $s ) : Songpress_Registrations::strip( $s, false ) ) . '</span>' : '<span class="songpress-icons songpress-labels">' . $lfaces . '</span>' )
				. '</a>' . Songpress_ReleaseKit::list_button( $s, isset( $isrc[ (int) $s->id ] ) ) . '</li>';
		}
		if ( ! $res['rows'] ) {
			$out .= '<li class="songpress-empty">' . esc_html__( 'No songs found.', 'songpress' ) . '</li>';
		}
		return $out . '</ul>' . ( $bulk ? '</form>' : '' ) . self::keep_place_js() . Songpress_Reactions::boot() . Songpress_Reactions::banner() . wp_kses_post( songpress_public_donate_link() ) . self::tabs( 'catalog' ) . '</div>';
	}

	/**
	 * Coming back from a work (its page or the editor) puts the Works list where it was, with the work you were on briefly
	 * marked. The place is kept for this tab only (sessionStorage) and used once. See assets/keep-place.js.
	 */
	private static function keep_place_js() {
		$f = SONGPRESS_DIR . 'assets/keep-place.js';
		return is_readable( $f ) ? '<script>' . file_get_contents( $f ) . '</script>' : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * The top of every phone screen: the person's picture and name, which open their profile. On the profile itself it is a way back
	 * to the works. The profile shows only when this is tapped.
	 */
	private static function userbar( $on, $share_id = 0, $back = '' ) {
		$c = self::main_id( 'catalog' );
		$p = self::main_id( 'profile' );
		if ( 'profile' === $on && '' === $back ) {
			$back = $c ? get_permalink( $c ) : home_url( '/' );
		}
		$u    = wp_get_current_user();
		$name = '' !== trim( (string) $u->display_name ) ? $u->display_name : __( 'Profile', 'songpress' );
		$pf   = Songpress_Profiles::find( $u->display_name, 'person' );
		$face = $pf ? Songpress_Profiles::photo_url( $pf ) : '';
		$pic = '' !== $face ? '<img class="songpress-userpic" src="' . esc_url( $face ) . '" width="36" height="36" alt="">' : '<span class="songpress-userpic songpress-userpic-ini" aria-hidden="true">' . esc_html( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) ) ) . '</span>';
		$arrow = '' !== $back ? self::swipe_back() : ''; // no back button: a swipe in from the left edge goes back (the bar carries where to)
		return '<nav class="songpress-userbar"' . ( '' !== $back ? ' data-back="' . esc_url( $back ) . '"' : '' ) . ' aria-label="SongPress">' . $arrow . '<span class="songpress-userl"><a class="songpress-userlink" href="' . esc_url( $p ? get_permalink( $p ) : '#' ) . '">' . $pic . '<span class="songpress-username">' . esc_html( $name ) . '</span></a></span>' . self::search_icon() . self::note_bell() . Songpress_Push::item() . ( $share_id ? self::share_icon( $share_id ) : '' ) . '</nav>' . Songpress_Search::script_tag() . Songpress_Push::offline_tag();
	}

	/** A magnifier that opens the search box (see Songpress_Search). */
	private static function search_icon() {
		return '<button type="button" class="sp-notebell sp-searchbtn" data-sp-search title="' . esc_attr__( 'Search', 'songpress' ) . '" aria-label="' . esc_attr__( 'Search', 'songpress' ) . '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg></button>';
	}

	/** Administrators, on a phone: a bell beside the name that opens what users did and asked for, with a count of what is not dealt with yet. */
	private static function note_bell() {
		if ( ! Songpress_Caps::can( 'alerts' ) ) {
			return '';
		}
		$n = Songpress_Push::unread( get_current_user_id() );
		$c = self::main_id( 'catalog' );
		$u = add_query_arg( 'sp_notes', '1', $c ? get_permalink( $c ) : home_url( '/' ) );
		return '<a class="sp-notebell" href="' . esc_url( $u ) . '" title="' . esc_attr__( 'Notifications', 'songpress' ) . '" aria-label="' . esc_attr__( 'Notifications', 'songpress' ) . '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0112 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 004 0"/></svg>' . ( $n > 0 ? '<span class="sp-nb">' . ( $n > 99 ? '99+' : (int) $n ) . '</span>' : '' ) . '</a>';
	}

	/** The swipe-in-from-the-left-edge gesture that replaces the back button on a phone. Bound once; it reads the target from the bar on the current page. */
	private static function swipe_back() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<script>(function(){if(window.__spSwipe)return;window.__spSwipe=1;var s=null;function app(){return document.querySelector(".songpress.sp-app")}function tgt(){var b=document.querySelector(".songpress-userbar[data-back]");return b?b.getAttribute("data-back"):""}'
			. 'document.addEventListener("touchstart",function(e){s=null;if(e.touches.length!==1||!tgt())return;var t=e.touches[0];if(t.clientX<22||t.clientX>44)return;if(e.target.closest&&e.target.closest("input,textarea,select,iframe"))return;s={x:t.clientX,y:t.clientY,m:""}},{passive:true});'
			. 'document.addEventListener("touchmove",function(e){if(!s)return;var t=e.touches[0],dx=t.clientX-s.x,dy=t.clientY-s.y;if(!s.m){if(Math.abs(dy)>14&&Math.abs(dy)>Math.abs(dx)){s=null;return}if(dx>10&&dx>Math.abs(dy)*1.5)s.m="h";else return}var a=app();if(a){a.style.transition="none";a.style.transform="translateX("+Math.max(0,Math.min(dx,140))+"px)";a.style.opacity=String(1-Math.min(dx,200)/500)}s.dx=dx;e.preventDefault()},{passive:false});'
			. 'function reset(){var a=app();if(a){a.style.transition="transform .18s,opacity .18s";a.style.transform="";a.style.opacity="";setTimeout(function(){a.style.transition=""},220)}}'
			. 'document.addEventListener("touchend",function(){if(!s||s.m!=="h"){s=null;return}var go=s.dx>90,u=tgt();s=null;reset();if(go&&u){var a=app(),l=document.createElement("a");l.href=u;a.appendChild(l);l.click();l.remove()}});'
			. 'document.addEventListener("touchcancel",function(){s=null;reset()})})()</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed script.
	}

	/** A share icon for the phone top bar: opens a popup with the song's public link. */
	private static function share_icon( $id ) {
		$s = Songpress_Songs::get( $id );
		if ( ! $s ) {
			return '';
		}
		$link  = add_query_arg( 'sp_share', Songpress_Songs::token_for( (int) $id ), home_url( '/' ) );
		$title = Songpress_Songs::display_title( $s );
		$o     = '<button type="button" class="songpress-sharebtn" id="sp-sh-open" aria-label="' . esc_attr__( 'Share', 'songpress' ) . '"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3M7 8l5-5 5 5M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></svg></button>';
		$o    .= '<dialog class="spe-dialog" id="sp-sh-dlg"><form method="dialog"><h3>' . esc_html( sprintf( /* translators: %s: song title */ __( 'Share %s', 'songpress' ), $title ) ) . '</h3>';
		$o    .= '<input type="text" readonly id="sp-sh-link" value="' . esc_attr( $link ) . '" onfocus="this.select()" data-title="' . esc_attr( $title ) . '">';
		$o    .= '<div class="spe-dlgbar"><button type="button" class="spe-save" id="sp-sh-copy">' . esc_html__( 'Copy link', 'songpress' ) . '</button><a class="spe-btn" target="_blank" rel="noopener" href="' . esc_url( Songpress_Export::url( 'work', array( 'song' => (int) $id ) ) ) . '">' . esc_html__( 'Export PDF', 'songpress' ) . '</a>' . ( '' !== trim( (string) $s->chordpro ) ? '<a class="spe-btn songpress-print" target="_blank" rel="noopener" href="' . esc_url( Songpress_ChordTool::url() . '&sheet=1&song=' . (int) $id ) . '">' . esc_html__( 'Print chord sheet', 'songpress' ) . '</a>' : '' ) . '<button type="button" class="spe-btn" id="sp-sh-send" hidden>' . esc_html__( 'Share with an app', 'songpress' ) . '</button><button class="spe-link" value="close">' . esc_html__( 'Close', 'songpress' ) . '</button></div></form></dialog>';
		$o    .= '<script>(function(){var d=document.getElementById("sp-sh-dlg"),o=document.getElementById("sp-sh-open"),i=document.getElementById("sp-sh-link"),c=document.getElementById("sp-sh-copy"),s=document.getElementById("sp-sh-send");if(!d||!o)return;o.addEventListener("click",function(){if(d.showModal){d.showModal();}else{d.setAttribute("open","");}i.select();});c.addEventListener("click",function(){i.select();var done=function(){c.textContent="Copied";setTimeout(function(){c.textContent="Copy link";},1800);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(i.value).then(done,function(){document.execCommand("copy");done();});}else{document.execCommand("copy");done();}});if(navigator.share){s.hidden=false;s.addEventListener("click",function(){navigator.share({title:i.getAttribute("data-title"),url:i.value}).catch(function(){});});}d.addEventListener("click",function(e){if(e.target===d){d.close();}});})();</script>';
		return $o;
	}

	/**
	 * Which page numbers the Works list shows: the first, the last and the ones round this page. Never more than seven places, so
	 * the row keeps its length from page to page. A gap is array( first, last ) of the pages it stands for.
	 */
	public static function page_slots( $pg, $pages ) {
		if ( $pages <= 7 ) {
			return range( 1, max( 1, $pages ) );
		}
		if ( $pg <= 4 ) {
			return array( 1, 2, 3, 4, 5, array( 6, $pages - 1 ), $pages );
		}
		if ( $pg >= $pages - 3 ) {
			return array_merge( array( 1, array( 2, $pages - 5 ) ), range( $pages - 4, $pages ) );
		}
		return array( 1, array( 2, $pg - 2 ), $pg - 1, $pg, $pg + 1, array( $pg + 2, $pages - 1 ), $pages );
	}

	/**
	 * The page numbers beside the Works list's arrows. The dots are a menu of the pages they stand for, so every page is one pick away.
	 * SPGO is the player bar's way to change page while a song plays (assets/pbar.js). $at gives the address of a page.
	 */
	public static function page_numbers( $pg, $pages, $at ) {
		if ( $pages < 2 ) {
			return '';
		}
		$o = '<span class="songpress-pgs">';
		foreach ( self::page_slots( $pg, $pages ) as $s ) {
			if ( is_array( $s ) ) {
				$o .= '<select class="songpress-pg songpress-pgjump" aria-label="' . esc_attr( sprintf( /* translators: 1: first page, 2: last page */ __( 'Go to a page from %1$s to %2$s', 'songpress' ), number_format_i18n( $s[0] ), number_format_i18n( $s[1] ) ) ) . '" onchange="var u=this.value;this.selectedIndex=0;if(u){window.SPGO?SPGO(u):location.href=u}"><option value="" selected>&hellip;</option>';
				foreach ( range( $s[0], $s[1] ) as $n ) {
					$o .= '<option value="' . esc_url( $at( $n ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</option>';
				}
				$o .= '</select>';
			} elseif ( $s === $pg ) {
				$o .= '<span class="songpress-pg on" aria-current="page">' . esc_html( number_format_i18n( $s ) ) . '</span>';
			} else {
				$o .= '<a class="songpress-pg" aria-label="' . esc_attr( sprintf( /* translators: %s: page number */ __( 'Page %s', 'songpress' ), number_format_i18n( $s ) ) ) . '" href="' . esc_url( $at( $s ) ) . '">' . esc_html( number_format_i18n( $s ) ) . '</a>';
			}
		}
		return $o . '</span>';
	}

	/** Makes the Registered badges explain themselves when tapped. Once per page: the player bar can put a new page in the same window. */
	private static function badges_js() {
		return '<script>(function(){'
			. 'var B=document.querySelector(".songpress-searchbar");if(!B||B.spBadges)return;B.spBadges=1;var p=null,OPEN=' . wp_json_encode( __( 'Open this work', 'songpress' ) ) . ';function shut(){if(p){p.remove();p=null}}'
			. 'function show(i){shut();var a=i.closest("a");p=document.createElement("div");p.className="spr-pop";var t=document.createElement("b");t.textContent=i.textContent.replace(/^✓\s*/,"")+": "+(i.getAttribute("data-what")||"");var d=document.createElement("div");d.textContent=i.getAttribute("title")||"";p.appendChild(t);p.appendChild(d);if(a){var l=document.createElement("a");l.href=a.href;l.textContent=OPEN;var w=document.createElement("p");w.style.margin="8px 0 0";w.appendChild(l);p.appendChild(w)}document.body.appendChild(p);var r=i.getBoundingClientRect();p.style.left=Math.max(8,Math.min(r.left+window.scrollX-120,window.innerWidth-340))+"px";p.style.top=(r.bottom+window.scrollY+8)+"px"}'
			. 'document.addEventListener("click",function(e){var i=e.target.closest&&e.target.closest(".spr-meter i");if(i){e.preventDefault();e.stopPropagation();show(i);return}if(p&&!e.target.closest(".spr-pop"))shut()},true);'
			. 'document.addEventListener("keydown",function(e){if(e.key==="Escape")shut();var i=e.target.closest&&e.target.closest(".spr-meter i");if(i&&(e.key==="Enter"||e.key===" ")){e.preventDefault();show(i)}});})();</script>';
	}

	/** The form around the list and its bar of bulk actions, which shows when something is ticked. */
	private static function bulk_open() {
		$o  = '<form method="post" id="songpress-bulk" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_bulk', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_bulk"><input type="hidden" name="sp_return" value="' . esc_url( Songpress_Editor::list_url() ) . '">';
		$o .= '<div class="songpress-bulkbar" hidden><b class="songpress-bulkcount"></b> ';
		$o .= '<select name="field" class="songpress-bulkfield"><option value="status">' . esc_html__( 'Status', 'songpress' ) . '</option><option value="genre">' . esc_html__( 'Genre', 'songpress' ) . '</option><option value="artist">' . esc_html__( 'Band', 'songpress' ) . '</option><option value="themes">' . esc_html__( 'Themes', 'songpress' ) . '</option></select> ';
		$o .= '<select name="value_status" class="songpress-bulkstatus">';
		foreach ( Songpress_Songs::statuses() as $k => $l ) {
			$o .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		$o .= '</select><input type="text" name="value_text" class="songpress-bulktext" list="songpress-bulkgenres" hidden placeholder="' . esc_attr__( 'New value', 'songpress' ) . '"><datalist id="songpress-bulkgenres">';
		foreach ( Songpress_Songs::genres() as $l ) {
			$o .= '<option value="' . esc_attr( $l ) . '">';
		}
		$o .= '</datalist> <button type="submit" name="do" value="set" class="spe-save">' . esc_html__( 'Apply to selected', 'songpress' ) . '</button>' . ' <button type="button" class="spe-save songpress-bulkexport" data-url="' . esc_url( Songpress_Export::url( 'list' ) ) . '">' . esc_html__( 'Export selected PDF', 'songpress' ) . '</button>';
		$o .= '<script>(function(){var b=document.querySelector(".songpress-bulkexport");if(!b)return;b.addEventListener("click",function(){var ids=[].map.call(document.querySelectorAll(".songpress-pick:checked"),function(c){return c.value});if(!ids.length)return;window.open(b.getAttribute("data-url")+"&ids="+ids.join(","),"_blank")})})()</script>';
		if ( Songpress_Caps::can( 'delete' ) ) {
			$o .= ' <button type="submit" name="do" value="delete" class="spe-btn danger songpress-bulkdel" data-one="' . esc_attr__( 'Click again to delete 1 song', 'songpress' ) . '" data-many="' . esc_attr( /* translators: %d: number of songs */ __( 'Click again to delete %d songs', 'songpress' ) ) . '" data-busy-text="' . esc_attr( Songpress_Editor::deleting_text() ) . '">' . esc_html__( 'Delete selected', 'songpress' ) . '</button>';
			$o .= Songpress_Editor::delete_js();
		}
		$o .= '</div><script>(function(){var f=document.getElementById("songpress-bulk");if(!f)return;var bar=f.querySelector(".songpress-bulkbar"),all=f.querySelector(".songpress-pickall"),fld=f.querySelector(".songpress-bulkfield"),st=f.querySelector(".songpress-bulkstatus"),tx=f.querySelector(".songpress-bulktext"),n=f.querySelector(".songpress-bulkcount");'
			. 'function boxes(){return f.querySelectorAll(".songpress-pick");}'
			. 'function sync(){var c=0;boxes().forEach(function(b){if(b.checked)c++;});bar.hidden=c===0;n.textContent=c+" selected";if(all){all.checked=c>0&&c===boxes().length;}if(del){del.picked(c);}}'
			. 'function mode(){var s=fld.value==="status";st.hidden=!s;st.disabled=!s;tx.hidden=s;tx.disabled=s;tx.setAttribute("list",fld.value==="genre"?"songpress-bulkgenres":"");}'
			. 'f.addEventListener("change",function(e){if(e.target===all){boxes().forEach(function(b){b.checked=all.checked;});}if(e.target===fld){mode();}sync();});'
			. 'f.addEventListener("click",function(e){var b=e.target.closest("[data-confirm]");if(b&&!window.confirm(b.getAttribute("data-confirm"))){e.preventDefault();}});'
			. 'var K="songpress_bulk_on",tg=document.querySelector(".songpress-bulktoggle"),db=f.querySelector(".songpress-bulkdel"),del=db&&window.SPDeleteGuard?SPDeleteGuard.bulk(db):null;if(db&&!del){db.disabled=true;}'
			. 'function rd(k){try{return localStorage.getItem(k)==="1";}catch(x){return false;}}function wr(k,v){try{localStorage.setItem(k,v?"1":"0");}catch(x){}}'
			. 'function on(v){f.classList.toggle("sp-bulk-on",v);tg.setAttribute("aria-pressed",v?"true":"false");if(!v){boxes().forEach(function(b){b.checked=false;});if(all){all.checked=false;}}sync();}'
			. 'tg.addEventListener("click",function(){var v=!f.classList.contains("sp-bulk-on");wr(K,v);on(v);});'
			. 'mode();on(rd(K));})();</script>';
		return $o;
	}

	/** The logo and page title at the top of every phone screen. */
	private static function head( $title ) {
		return '<div class="songpress-head"><img src="' . esc_url( SONGPRESS_URL . 'assets/icon.svg' ) . '" alt="SongPress"><h2>' . esc_html( $title ) . '</h2></div>';
	}

	/** The phone's top bar and bottom tabs around a screen drawn elsewhere (writing sessions). Empty on the desktop. */
	public static function phone_top( $on ) {
		return Songpress_Caps::is_phone() ? self::userbar( $on ) : '';
	}

	public static function phone_tabs( $on ) {
		return Songpress_Caps::is_phone() ? self::tabs( $on ) : '';
	}

	/** Songs / Profile tabs along the bottom, linking to the two pages SongPress made. */
	private static function tabs( $on, $pos = 'bottom' ) {
		$c = self::main_id( 'catalog' );
		$p = self::main_id( 'profile' );
		if ( ! $c || ! $p || ! Songpress_Install::page_ok( $c ) || ! Songpress_Install::page_ok( $p ) ) {
			return '';
		}
		$ic = function ( $d ) {
			return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
		};
		$items = array(
			'catalog' => array( get_permalink( $c ), __( 'Works', 'songpress' ), $ic( '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>' ) ),
			'radio'   => array( add_query_arg( 'sp_radio', '1', get_permalink( $c ) ), __( 'Radio', 'songpress' ), $ic( '<circle cx="12" cy="12" r="2"/><path d="M8 8a5.7 5.7 0 000 8M16 8a5.7 5.7 0 010 8M5 5a10 10 0 000 14M19 5a10 10 0 010 14"/>' ) ),
			'profile' => array( get_permalink( $p ), __( 'Profile', 'songpress' ), $ic( '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>' ) ),
		);
		if ( Songpress_Caps::can( 'sessions' ) ) { // writing sessions: record, write and chat from the phone too
			$items = array_slice( $items, 0, 1, true ) + array( 'sessions' => array( add_query_arg( 'sp_page', 'sessions', get_permalink( $c ) ), __( 'Sessions', 'songpress' ), $ic( '<path d="M12 3a3 3 0 00-3 3v6a3 3 0 006 0V6a3 3 0 00-3-3zM5 11a7 7 0 0014 0M12 18v3"/>' ) ) ) + array_slice( $items, 1, null, true );
		}
		if ( ! Songpress_Caps::can_view() ) { // Contributors who only write in sessions
			unset( $items['catalog'], $items['radio'] );
		}
		if ( Songpress_Caps::is_phone() && Songpress_Caps::can( 'access' ) ) { // Administrators: the People tab, to send setup and password links from the phone
			$items['people'] = array( Songpress_Access::mobile_url(), __( 'People', 'songpress' ), $ic( '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-5.5 6.5-5.5s6.5 1.9 6.5 5.5M16 4.8a3.5 3.5 0 010 6.4M18 14.8c2.2.6 3.5 2.2 3.5 5.2"/>' ) );
		}
		$o = '<nav class="songpress-tabs songpress-tabs-' . $pos . ( Songpress_Caps::is_phone() && 'bottom' === $pos ? ' songpress-tabs-fixed' : '' ) . '" aria-label="SongPress">';
		foreach ( $items as $k => $it ) {
			$o .= '<a class="' . ( $k === $on ? 'on' : '' ) . '"' . ( $k === $on ? ' aria-current="page"' : '' ) . ' href="' . esc_url( $it[0] ) . '">' . $it[2] . '<span>' . esc_html( $it[1] ) . '</span></a>';
		}
		// Help sits last, at the far right; it opens the tour over whatever you were looking at
		$o .= '<button type="button" class="songpress-tabhelp" data-sp-tour>' . $ic( '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 015 .5c0 1.7-2.5 2-2.5 3.5M12 17.2v.1"/>' ) . '<span>' . esc_html__( 'Help', 'songpress' ) . '</span></button>';
		return $o . ( 'bottom' === $pos ? self::nav_memory() : '' ) . '</nav>' . Songpress_Tour::boot();
	}

	/** A "back" link for phone pages that sit one level down: goes where you came from, else to Works. */
	private static function back_link() {
		$c = self::main_id( 'catalog' );
		return '<a class="songpress-back" href="' . esc_url( $c ? get_permalink( $c ) : home_url( '/' ) ) . '" onclick="if(history.length>1&&document.referrer.indexOf(location.origin)===0){history.back();return false}">&lsaquo; ' . esc_html__( 'Back', 'songpress' ) . '</a>';
	}

	private static function song_view( $id, $uid ) {
		Songpress_Profiles::prime_photos(); // the credit faces come from one query
		if ( ! Songpress_Caps::can_see_song( $id ) ) {
			return '<p class="songpress-note">' . esc_html__( 'That song is not available to you.', 'songpress' ) . '</p>';
		}
		$s = Songpress_Songs::get( $id );
		if ( ! $s ) {
			return '<p class="songpress-note">' . esc_html__( 'That song does not exist.', 'songpress' ) . '</p>';
		}
		$edit = ( ! Songpress_Caps::is_phone() && Songpress_Caps::can_edit_song( $id ) ) ? '<a class="songpress-editlink" href="' . esc_url( Songpress_Editor::edit_url( $id ) ) . '">' . esc_html__( 'Edit', 'songpress' ) . '</a>' : '';
		$edit .= Songpress_PhoneEdit::button( $id );
		if ( Songpress_Caps::is_phone() && ! empty( $_GET['sp_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only a message.
			$edit .= '<p class="songpress-note ok songpress-pedit-ok">' . esc_html__( 'Saved.', 'songpress' ) . '</p>';
		}
		$edit .= Songpress_Caps::is_phone() ? '' : '<a class="songpress-editlink songpress-exportlink" target="_blank" rel="noopener" href="' . esc_url( Songpress_Export::url( 'work', array( 'song' => (int) $id ) ) ) . '">' . esc_html__( 'Export PDF', 'songpress' ) . '</a>';
		return '<div class="songpress sp-app">' . ( Songpress_Caps::is_phone() ? self::userbar( 'catalog', $id, remove_query_arg( 'sp_song' ) ) : self::tabs( 'catalog', 'top' ) ) . self::song_body( $s, $uid, $edit . ( Songpress_Caps::is_phone() ? '' : '<a class="songpress-back" href="' . esc_url( remove_query_arg( 'sp_song' ) ) . '">&lsaquo; ' . esc_html__( 'Works', 'songpress' ) . '</a>' ) ) . self::tabs( 'catalog' ) . '</div>';
	}

	/** The ChordPro level as the printable chord sheet (the PDF layout), with print and share icons above it. */
	private static function sheet_panel( $s, $uid ) {
		$tool  = Songpress_ChordTool::url() . '&sheet=1';
		$q     = $uid ? '&song=' . (int) $s->id : '&t=' . rawurlencode( (string) $s->share_token );
		$share = '' !== (string) $s->share_token ? $tool . '&t=' . rawurlencode( (string) $s->share_token ) : '';
		$ico   = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
		$key   = trim( (string) $s->musical_key );
		$o     = '<div class="songpress-sheetbar"><div class="songpress-tr" role="group" aria-label="' . esc_attr__( 'Transpose', 'songpress' ) . '"><button type="button" class="songpress-sheetbtn" data-tr="-1" aria-label="' . esc_attr__( 'Down a half step', 'songpress' ) . '">&minus;</button><span class="songpress-trkey" data-key="' . esc_attr( $key ) . '"><small>' . esc_html__( 'Transpose', 'songpress' ) . '</small><b>' . esc_html( '' !== $key ? $key : '0' ) . '</b></span><button type="button" class="songpress-sheetbtn" data-tr="1" aria-label="' . esc_attr__( 'Up a half step', 'songpress' ) . '">+</button><button type="button" class="songpress-sheetbtn songpress-trfl" data-fl="1" aria-pressed="false" title="' . esc_attr__( 'Spell chords with sharps or flats', 'songpress' ) . '">&sharp;</button><button type="button" class="songpress-sheetbtn songpress-trreset" data-tr="0" hidden aria-label="' . esc_attr__( 'Back to the original key', 'songpress' ) . '">&#8634;</button></div>';
		if ( '' !== $share ) {
			$o .= '<button type="button" class="songpress-sheetbtn songpress-sharebtn" data-share="' . esc_url( $share ) . '" data-title="' . esc_attr( Songpress_Songs::display_title( $s ) ) . '" title="' . esc_attr__( 'Share the chord sheet', 'songpress' ) . '" aria-label="' . esc_attr__( 'Share the chord sheet', 'songpress' ) . '">' . $ico . '<path d="M12 3v12M8 7l4-4 4 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg></button>';
		}
		$o .= '</div><iframe class="songpress-sheetframe" title="' . esc_attr__( 'Chord sheet', 'songpress' ) . '" src="' . esc_url( $tool . $q . '&nobar=1' ) . '" loading="lazy"></iframe>';
		$o .= '<script>(function(){var r=document.currentScript.parentNode,f=r.querySelector("iframe"),sb=r.querySelector("[data-share]"),pr=document.querySelectorAll(".songpress-print"),kb=r.querySelector(".songpress-trkey b"),k0=r.querySelector(".songpress-trkey").getAttribute("data-key"),rs=r.querySelector(".songpress-trreset"),fb=r.querySelector(".songpress-trfl"),n=0,fl=false,own=false,P0=pr.length?pr[0].getAttribute("href"):"",S0=sb?sb.getAttribute("data-share"):"";'
			. 'var SH=["C","C#","D","D#","E","F","F#","G","G#","A","A#","B"],FL=["C","Db","D","Eb","E","F","Gb","G","Ab","A","Bb","B"],IX={C:0,"C#":1,Db:1,D:2,"D#":3,Eb:3,E:4,F:5,"F#":6,Gb:6,G:7,"G#":8,Ab:8,A:9,"A#":10,Bb:10,B:11};'
			. 'function post(){if(f.contentWindow)f.contentWindow.postMessage({spTranspose:n,spFlats:fl},location.origin)}'
			. 'function ui(){var q=n?"&tr="+n+(fl?"&fl=1":""):"";for(var z=0;z<pr.length;z++)pr[z].setAttribute("href",P0+q);if(sb)sb.setAttribute("data-share",S0+q);rs.hidden=!n;var m=/^([A-G][#b]?)(.*)$/.exec(k0||"");kb.textContent=m?((fl?FL:SH)[((IX[m[1]]+n)%12+12)%12]+m[2]):(n?(n>0?"+":"")+n:"0");fb.textContent=fl?"\u266d":"\u266f";fb.setAttribute("aria-pressed",fl?"true":"false")}'
			. 'r.addEventListener("click",function(e){var t=e.target.closest("[data-tr]"),g=e.target.closest(".songpress-trfl");if(t){var v=parseInt(t.getAttribute("data-tr"),10);n=v?((n+v)%12+12)%12:0;if(n>6)n-=12;if(!own)fl=n<0;ui();post()}else if(g){fl=!fl;own=true;ui();post()}});'
			. 'window.addEventListener("message",function(e){if(e.origin!==location.origin||!e.data||e.source!==f.contentWindow)return;if(e.data.spSheetH)f.style.height=e.data.spSheetH+"px";if(e.data.spSheetReady&&(n||fl))post()});'
			. 'if(sb)sb.addEventListener("click",function(){var u=sb.getAttribute("data-share"),t=sb.getAttribute("data-title");if(navigator.share){navigator.share({title:t,url:u}).catch(function(){})}else if(navigator.clipboard){navigator.clipboard.writeText(u).then(function(){sb.title="Link copied"})}else{window.prompt("",u)}});ui()})()</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped parts and a fixed script.
		return $o;
	}

	/** The song itself: cover, audio, title, writers, chart. Shared by the logged-in view and the public share page. */
	private static function song_body( $s, $uid, $top = '' ) {
		$id = (int) $s->id;
		list( $kind, $text ) = Songpress_Songs::best_chart( $s );
		$labels = array( 'chordpro' => 'ChordPro', 'chords_lyrics' => __( 'Chords and lyrics', 'songpress' ), 'lyrics' => __( 'Lyrics', 'songpress' ), 'none' => '' );
		// Header: cover art on the left; beside it the title, the artist and the authors as one row of icons. The player runs the full width underneath.
		$is_root = 0 === (int) $s->version_no;
		$name    = $is_root ? $s->title : $s->release_title; // only an original work shows the work name; a version shows its release title
		$audio = Songpress_Media::audio_url( $s );
		$cover = self::art( $s, 'songpress-cover' );
		$tap   = '' !== $audio && ( Songpress_Caps::is_phone() || $uid ); // in the app the player plays the work (the phone's card, the desktop's bar): the cover is the play button, so there is no separate player
		if ( $tap ) {
			$cover = '<button type="button" class="songpress-play songpress-coverplay" data-src="' . esc_url( $audio ) . '" data-by="' . esc_attr( Songpress_Radio::by( $s ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: song title */ __( 'Play %s', 'songpress' ), Songpress_Songs::display_title( $s ) ) ) . '">' . $cover . '<span class="songpress-playicon" aria-hidden="true"></span></button>';
		}
		$out  = '<article class="songpress-song" data-sp-id="' . $id . '">' . $top . '<header class="songpress-top"><div class="songpress-card2">' . $cover . '<div class="songpress-topl">';
		$out .= '<p class="songpress-sub"><span class="songpress-serial">' . esc_html( $s->serial ) . '</span> ' . esc_html( Songpress_Songs::effective_status( $s ) ) . '</p>';
		if ( '' !== trim( (string) $name ) ) {
			$out .= '<h2>' . esc_html( $name ) . '</h2>';
		} elseif ( '' !== trim( (string) Songpress_Songs::display_title( $s ) ) ) {
			$out .= '<h2 class="songpress-notitle">' . esc_html( Songpress_Songs::display_title( $s ) ) . '</h2>'; // a version with no release title yet: the work name
		}
		$under = '' !== trim( (string) $s->artist ) ? $s->artist : $s->genre; // a band, when there is one, replaces the genre
		if ( '' !== trim( (string) $under ) ) {
			$out .= '<p class="songpress-sub songpress-genre-line">' . esc_html( $under ) . '</p>';
		}
		$out .= '</div>'; // the text column; the card stays open for the credits row
		// Under the card, centred: the band, the writers and the performers, each on its own labelled row.
		$names = function ( $role ) use ( $id ) {
			$seen = array();
			foreach ( Songpress_Songs::credits( $id ) as $c ) {
				$k = Songpress_Profiles::key( $c->name );
				if ( $role === $c->role && '' !== $k && ! isset( $seen[ $k ] ) ) {
					$seen[ $k ] = $c->name;
				}
			}
			return array_values( $seen );
		};
		$wr   = $names( 'writer' );
		$pf   = $names( 'performer' );
		$all  = array();
		foreach ( array_merge( $wr, $pf ) as $n ) {
			$all[ Songpress_Profiles::key( $n ) ] = $n;
		}
		$cg = '';
		if ( $all ) {
			$cg .= '<div class="songpress-avs">';
			foreach ( array_slice( array_values( $all ), 0, 4 ) as $n ) {
				$cg .= '<span title="' . esc_attr( $n ) . '">' . Songpress_Profiles::chip( $n, 34, 'person' ) . '</span>';
			}
			$cg .= '</div><div class="songpress-crl">';
			if ( $wr ) {
				$cg .= '<div><b>' . esc_html__( 'Written', 'songpress' ) . '</b> ' . esc_html( implode( ', ', $wr ) ) . '</div>';
			}
			if ( $pf ) {
				$cg .= '<div><b>' . esc_html__( 'Performed', 'songpress' ) . '</b> ' . esc_html( implode( ', ', $pf ) ) . '</div>';
			}
			$cg .= '</div>';
		}
		// Under the card: the credits, the streaming links (centred), the player, then the favourite / rate / playlist buttons.
		$out .= ( '' === $cg ? '' : '<div class="songpress-credits">' . $cg . '</div>' ) . '</div>'; // closes the card
		$out .= Songpress_Editor::stream_links_html( Songpress_Songs::links( $id ) );
		if ( '' !== $audio && ! $tap ) {
			$out .= '<audio class="songpress-audio" controls preload="none" src="' . esc_url( $audio ) . '"></audio>';
		}
		$out .= Songpress_Reactions::bar( $s, $uid ? '' : (string) $s->share_token );
		$out .= '</header><div class="songpress-main">';
		if ( 'none' !== $kind ) {
			// the lyric process: any level can be shown; a level nobody typed falls back to the highest one, stepped down
			$lv   = Songpress_Songs::lyric_levels( $s );
			$want = isset( $_GET['sp_level'] ) ? sanitize_key( wp_unslash( $_GET['sp_level'] ) ) : $kind; // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! isset( $lv[ $want ] ) || '' === $lv[ $want ][0] ) {
				$want = $kind;
			}
			// every level that has text is a tab; tapping one swaps the chart without leaving the page
			$many = count( array_filter( array_column( $lv, 0 ) ) ) > 1;
			$out .= '<div class="songpress-tabs" role="tablist"' . ( $many ? '' : ' hidden' ) . '>';
			$pan  = '';
			foreach ( $labels as $lk => $ll ) {
				if ( 'none' === $lk || '' === $lv[ $lk ][0] ) {
					continue;
				}
				$on   = $lk === $want;
				$out .= '<button type="button" role="tab" class="songpress-tab' . ( $on ? ' on' : '' ) . '" data-lv="' . esc_attr( $lk ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $ll ) . '</button>';
				$pan .= '<div class="songpress-panel" data-lv="' . esc_attr( $lk ) . '"' . ( $on ? '' : ' hidden' ) . '>' . ( 'chordpro' === $lk ? self::sheet_panel( $s, $uid ) : '<pre class="songpress-chart">' . esc_html( $lv[ $lk ][0] ) . '</pre>' ) . '</div>';
			}
			$out .= '</div>' . $pan . '<script>(function(){var m=document.currentScript.parentNode,t=m.querySelectorAll(".songpress-tab");t.forEach(function(b){b.addEventListener("click",function(){t.forEach(function(x){var o=x===b;x.classList.toggle("on",o);x.setAttribute("aria-selected",o?"true":"false");});m.querySelectorAll(".songpress-panel").forEach(function(p){p.hidden=p.getAttribute("data-lv")!==b.getAttribute("data-lv");});});});})();</script>';
		}
		return $out . '</div></article>';
	}

	/** A song's public share link: /?sp_share=TOKEN. No login. Shows the song only: no splits, no codes, no notes, no money. */
	public static function shared_page() {
		if ( empty( $_GET['sp_share'] ) ) {
			return;
		}
		$s = Songpress_Songs::by_token( sanitize_text_field( wp_unslash( $_GET['sp_share'] ) ) );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! $s ) {
			status_header( 404 );
		}
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . Songpress_Textsize::html_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
		echo '<title>' . esc_html( $s ? $s->title : __( 'Song not found', 'songpress' ) ) . '</title>';
		if ( $s ) {
			echo self::share_meta( $s ); // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped inside.
		}
		// SongPress's own small icon, or a messaging app takes the site's, which is WordPress's logo when the site has none.
		echo '<link rel="icon" type="image/png" sizes="192x192" href="' . esc_url( SONGPRESS_URL . 'assets/icon-192.png' ) . '"><link rel="apple-touch-icon" href="' . esc_url( SONGPRESS_URL . 'assets/icon-180.png' ) . '">';
		echo '<link rel="stylesheet" href="' . esc_url( SONGPRESS_URL . 'assets/songpress.css?ver=' . songpress_asset_ver( 'songpress.css' ) ) . '">';
		echo '<style>body{margin:0;background:#12172B;color:#F4F6FF}.songpress-share{max-width:560px;margin:0 auto;padding:16px}.songpress-share .sp-app{border-radius:0;padding:0 16px 8px}.songpress-sharelogo{display:block;width:44px;height:44px;margin:4px 0 12px}</style></head><body><main class="songpress-share">';
		echo '<img class="songpress-sharelogo" src="' . esc_url( SONGPRESS_URL . 'assets/seal-amber.svg' ) . '" alt="SongPress">';
		if ( $s ) {
			echo '<div class="sp-app">' . self::song_body( $s, 0 ) . '</div>' . Songpress_SharePlays::script( (string) $s->share_token ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} else {
			echo '<p>' . esc_html__( 'This link is no longer active.', 'songpress' ) . '</p>';
		}
		echo '<div class="sp-app" style="padding-top:0">' . wp_kses_post( songpress_public_donate_link() ) . '</div></main></body></html>';
		exit;
	}

	/** What a messaging app shows when the link is pasted: the cover art, or the SongPress logo when there is none, and the song's name (Open Graph and Twitter card tags). */
	private static function share_meta( $s ) {
		$img = Songpress_Media::art_url( $s, 'large' );
		$by   = Songpress_Songs::authors_line( (int) $s->id, 0 );
		$url  = add_query_arg( 'sp_share', $s->share_token, home_url( '/' ) );
		$tags = array(
			'og:type'      => 'music.song',
			'og:site_name' => get_bloginfo( 'name' ),
			'og:title'     => $s->title,
			'og:url'       => $url,
		);
		if ( '' !== $by ) {
			$tags['og:description'] = $by;
		}
		if ( '' !== $img ) {
			$tags['og:image']        = $img;
			$tags['og:image:alt']    = $s->title;
			$tags['twitter:card']    = 'summary_large_image';
		} else {
			$tags['og:image']     = SONGPRESS_URL . 'assets/icon-512.png';
			$tags['og:image:alt'] = 'SongPress';
			$tags['twitter:card'] = 'summary'; // a small square picture suits a logo
		}
		$tags['twitter:title'] = $s->title;
		$out = '';
		foreach ( $tags as $k => $v ) {
			$out .= '<meta ' . ( 0 === strpos( $k, 'twitter:' ) ? 'name' : 'property' ) . '="' . esc_attr( $k ) . '" content="' . esc_attr( 'og:image' === $k || 'og:url' === $k ? esc_url_raw( $v ) : $v ) . '">';
		}
		return $out;
	}

	public static function profile( $atts = array() ) {
		if ( $msg = self::gate() ) {
			return $msg;
		}
		wp_enqueue_style( 'songpress' );
		$u   = wp_get_current_user();
		$rows = Songpress_Songs::credited_rows( $u->ID, $u->display_name ); // the releases: every version, and an original that has none
		$orig = array();
		foreach ( Songpress_Songs::credited_rows( $u->ID, $u->display_name, true ) as $r ) { // works: one per family
			$fk          = (int) $r->family_id ? (int) $r->family_id : -(int) $r->id; // one per work (the NNNN of NNNN-VV), whether or not its original row exists
			$orig[ $fk ] = 1;
		}
		$today = current_time( 'Y-m-d' );
		$rows  = array_values( array_filter( $rows, function ( $s ) use ( $today ) { // the list is releases only: released by status, or dated on/before today
			$d = trim( (string) $s->release_date );
			return 'released' === $s->status || ( '' !== $d && $d <= $today );
		} ) );
		$res   = array( 'rows' => $rows, 'total' => count( $rows ) );
		$rel   = count( $rows );
		$ini = '';
		foreach ( array_slice( preg_split( '/\s+/', trim( $u->display_name ) ), 0, 2 ) as $w ) {
			$ini .= function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $w, 0, 1 ) ) : strtoupper( substr( $w, 0, 1 ) );
		}
		$pf   = Songpress_Profiles::find( $u->display_name, 'person' );
		$face = $pf ? Songpress_Profiles::photo_url( $pf ) : '';
		$out  = '<div class="songpress songpress-profile sp-app">' . ( Songpress_Caps::is_phone() ? self::userbar( 'profile' ) : self::tabs( 'profile', 'top' ) ) . '<div class="songpress-profile-head"><div class="songpress-avatar" aria-hidden="true">' . ( '' !== $face ? '<img src="' . esc_url( $face ) . '" alt="">' : esc_html( $ini ) ) . '</div><div><h2>' . esc_html( $u->display_name ) . '</h2>';
		$out .= '<p class="songpress-sub">' . esc_html( sprintf( /* translators: %d: number of songs */ _n( 'Credited on %d work', 'Credited on %d works', count( $orig ), 'songpress' ), count( $orig ) ) ) . '</p></div></div>';
		if ( ! $orig && Songpress_Caps::can( 'members' ) && ! Songpress_Caps::is_phone() ) { // usually a login that was never joined to its person
			$out .= '<p class="spe-note">' . esc_html__( 'This login is not credited on any works yet. If you are already in SongPress under another login, like adam.page, you can take it over on the People page.', 'songpress' ) . ' <a href="' . esc_url( Songpress_Persons::url() . '#sp-adopt' ) . '">' . esc_html__( 'Open People', 'songpress' ) . '</a></p>';
		}
		$out .= '<ul class="songpress-stats"><li>' . esc_html__( 'Works', 'songpress' ) . '<strong>' . count( $orig ) . '</strong></li><li>' . esc_html__( 'Releases', 'songpress' ) . '<strong>' . (int) $rel . '</strong></li></ul>';
		if ( Songpress_Caps::is_phone() ) {
			$out .= '<p class="songpress-mycat"><a class="songpress-mycatbtn" target="_blank" rel="noopener" href="' . esc_url( Songpress_Export::url( 'list', array( 'mine' => 1 ) ) ) . '">' . esc_html__( 'Export my Catalog', 'songpress' ) . '</a></p>';
		}
		$out .= Songpress_Textsize::box() . Songpress_Profiles::avatar_tool( $u ) . Songpress_Profiles::mine_form( $u ) . ( Songpress_Setup::on_mac_browser() ? Songpress_Setup::mac_box() : '' );
		$out .= Songpress_Money::quarterly_html( $u->display_name ) . Songpress_Money::my_detail_html( $u->display_name );
		// the songs this person wrote or performed, each with what it has made on DistroKid
		$mine = array();
		$role = array();
		foreach ( $res['rows'] as $s ) {
			foreach ( Songpress_Songs::credits( (int) $s->id ) as $c ) {
				if ( in_array( $c->role, array( 'writer', 'performer' ), true ) && ( (int) $c->user_id === (int) $u->ID || Songpress_Profiles::key( $c->name ) === Songpress_Profiles::key( $u->display_name ) ) ) {
					$role[ (int) $s->id ][ $c->role ] = 1;
				}
			}
			if ( ! empty( $role[ (int) $s->id ] ) ) {
				$mine[] = $s;
			}
		}
		if ( $mine ) {
			$dk   = Songpress_Money::my_song_totals( $u->display_name );
			$cat  = self::main_id( 'catalog' );
			$base = $cat ? get_permalink( $cat ) : home_url( '/' );
			$out .= '<h3>' . esc_html__( 'Releases', 'songpress' ) . '</h3>' . ( Songpress_Caps::is_phone() ? '<input type="search" class="songpress-mysearch" placeholder="' . esc_attr__( 'Search your works', 'songpress' ) . '" aria-label="' . esc_attr__( 'Search your works', 'songpress' ) . '" autocomplete="off"><p class="songpress-note songpress-mynone" hidden>' . esc_html__( 'No works match.', 'songpress' ) . '</p>' : '' ) . '<ul class="songpress-mysongs">';
			foreach ( $mine as $s ) {
				$id    = (int) $s->id;
				$r     = array();
				foreach ( array( 'writer' => __( 'Writer', 'songpress' ), 'performer' => __( 'Performer', 'songpress' ) ) as $k => $l ) {
					if ( isset( $role[ $id ][ $k ] ) ) {
						$r[] = $l;
					}
				}
				$title = Songpress_Songs::display_title( $s );
				$amt   = $dk['id'][ $id ] ?? ( $dk['title'][ Songpress_Money::norm_title( $s->title ) ] ?? 0 );
				$out  .= '<li><a href="' . esc_url( add_query_arg( 'sp_song', $id, $base ) ) . '"><span class="songpress-mytitle"><span class="songpress-serial">' . esc_html( $s->serial ) . '</span> ' . esc_html( $title ) . '</span><span class="songpress-myrole">' . esc_html( implode( ' · ', $r ) ) . '</span></a><span class="songpress-mydk">' . ( $amt ? esc_html( Songpress_Money::money( $amt ) ) : '&ndash;' ) . '</span></li>';
			}
			$out .= '</ul>' . ( Songpress_Caps::is_phone() ? '<script>(function(){var i=document.querySelector(".songpress-mysearch"),l=document.querySelector(".songpress-mysongs"),n=document.querySelector(".songpress-mynone");if(!i||!l)return;i.addEventListener("input",function(){var q=i.value.toLowerCase().trim(),c=0;[].forEach.call(l.children,function(li){var m=!q||li.textContent.toLowerCase().indexOf(q)>-1;li.hidden=!m;if(m)c++});n.hidden=c>0})})()</script>' : '' ) . '<p class="songpress-note">' . esc_html__( 'Amounts are what you have earned from each song.', 'songpress' ) . '</p>';
		}
		$out .= ( Songpress_Caps::is_phone() ? Songpress_Reactions::banner() : '' ) . wp_kses_post( songpress_public_donate_link() ) . self::tabs( 'profile' ) . '</div>'; // the player script is on every phone screen, so a tap on a tab never reloads the app
		return $out;
	}
}
