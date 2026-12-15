<?php
defined( 'ABSPATH' ) || exit;

/**
 * Updates SongPress from GitHub, so it appears under Dashboard > Updates like any other plugin.
 * Two channels. "Every change" reads the Version line of songpress.php on the main branch: a higher number there is an
 * update, installed from that branch's zip. "Stable" (what new sites start on) only takes GitHub releases tagged vX.Y.Z,
 * installed from the zip the Release workflow attaches.
 * Only the request itself goes out (no site data is sent). Turn it off in Settings. Copies of SongPress that come
 * from WordPress.org must not use this: define SONGPRESS_NO_GITHUB_UPDATES as true in that build.
 */
class Songpress_Updater {
	const DEFAULT_REPO = 'adamjyo/Songpress';
	const CACHE        = 'songpress_github_release'; // the old ten-minute memory; deleted if it is still around
	const BRANCH       = 'main';
	const CRON         = 'songpress_check_updates';
	const LAST         = 'songpress_update_last';
	const CHANNEL      = 'songpress_channel'; // 'main': every change on the main branch; 'stable': only GitHub releases tagged vX.Y.Z

	public static function init() {
		if ( defined( 'SONGPRESS_NO_GITHUB_UPDATES' ) && SONGPRESS_NO_GITHUB_UPDATES ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'forget' ) );
		add_action( 'load-plugins.php', array( __CLASS__, 'refresh_if_stale' ) );
		add_action( 'load-update-core.php', array( __CLASS__, 'refresh_if_stale' ) );
		add_action( self::CRON, array( __CLASS__, 'background_check' ) );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
		if ( self::enabled() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/** Install SongPress updates by themselves (on by default; switch it off in Settings). */
	public static function auto_enabled() {
		return '0' !== get_option( 'songpress_auto_update', '1' );
	}

	/** WordPress asks this for every plugin that has an update. */
	public static function auto_update( $update, $item ) {
		if ( is_object( $item ) && isset( $item->plugin ) && plugin_basename( SONGPRESS_FILE ) === $item->plugin && self::enabled() ) {
			return self::auto_enabled();
		}
		return $update;
	}

	/**
	 * Every hour: look at GitHub afresh (one small request). Only when main has a newer version does it tell WordPress and
	 * install it if automatic updates are on; otherwise WordPress's own twice-a-day check of every plugin is left alone.
	 */
	public static function background_check() {
		if ( ! self::enabled() ) {
			return;
		}
		$rel = self::latest( true );
		if ( ! $rel || ! self::is_newer( $rel['version'], SONGPRESS_VERSION ) ) {
			return;
		}
		delete_site_transient( 'update_plugins' );
		if ( ! function_exists( 'wp_update_plugins' ) ) {
			require_once ABSPATH . 'wp-includes/update.php';
		}
		wp_update_plugins();
		if ( self::auto_enabled() && function_exists( 'wp_maybe_auto_update' ) ) {
			wp_maybe_auto_update();
		}
	}

	public static function enabled() {
		return '0' !== get_option( 'songpress_github_updates', '1' );
	}

	/** New sites start on stable releases; sites that were already running SongPress keep getting every change. */
	public static function channel() {
		return 'stable' === get_option( self::CHANNEL, 'main' ) ? 'stable' : 'main';
	}

	/** From GitHub's list of releases: the newest plugin release (tag vX.Y.Z, not a draft or a pre-release, with its zip). Mac app releases (mac-v...) are skipped. Pure. */
	public static function pick_release( $list ) {
		$best = null;
		foreach ( (array) $list as $r ) {
			$r   = (array) $r;
			$tag = isset( $r['tag_name'] ) ? (string) $r['tag_name'] : '';
			if ( ! preg_match( '/^v(\d+\.\d+\.\d+)$/', $tag, $m ) || ! empty( $r['draft'] ) || ! empty( $r['prerelease'] ) ) {
				continue;
			}
			$zip = '';
			foreach ( (array) ( $r['assets'] ?? array() ) as $a ) {
				$a = (array) $a;
				if ( isset( $a['name'], $a['browser_download_url'] ) && 'songpress-' . $m[1] . '.zip' === $a['name'] ) {
					$zip = (string) $a['browser_download_url'];
				}
			}
			if ( '' === $zip || ( $best && ! self::is_newer( $m[1], $best['version'] ) ) ) {
				continue;
			}
			$best = array(
				'version' => $m[1],
				'package' => $zip,
				'url'     => isset( $r['html_url'] ) ? (string) $r['html_url'] : '',
				'notes'   => isset( $r['body'] ) ? (string) $r['body'] : '',
				'date'    => isset( $r['published_at'] ) ? (string) $r['published_at'] : '',
			);
		}
		return $best;
	}

	/** The newest stable release on GitHub. */
	private static function from_releases( $headers ) {
		$res = wp_remote_get( 'https://api.github.com/repos/' . self::repo() . '/releases?per_page=30', array( 'timeout' => 8, 'headers' => $headers ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		return self::pick_release( json_decode( wp_remote_retrieve_body( $res ), true ) );
	}

	public static function repo() {
		$r = (string) get_option( 'songpress_github_repo', self::DEFAULT_REPO );
		return self::valid_repo( $r ) ? $r : self::DEFAULT_REPO;
	}

	public static function valid_repo( $r ) {
		return (bool) preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', (string) $r );
	}

	/** Is the version (like 0.2.0, or a tag like v0.2.0) newer than the installed version? Pure. */
	public static function is_newer( $tag, $current ) {
		return version_compare( ltrim( (string) $tag, "vV" ), ltrim( (string) $current, "vV" ), '>' );
	}


	/** The Version line from a plugin file's header. Pure. */
	public static function parse_version( $php ) {
		return preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9A-Za-z.\-+]*)/mi', (string) $php, $m ) ? $m[1] : '';
	}


	/** The version in songpress.php on the main branch, so a push with a higher version number is an update. */
	private static function from_branch( $headers ) {
		$repo = self::repo();
		// GitHub's API answers within a minute of a push; raw.githubusercontent.com can serve a copy up to five minutes old.
		$api  = $headers;
		$api['Accept'] = 'application/vnd.github.raw+json';
		$res  = wp_remote_get( 'https://api.github.com/repos/' . $repo . '/contents/songpress.php?ref=' . self::BRANCH . '&nocache=' . time(), array( 'timeout' => 8, 'headers' => $api ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$res = wp_remote_get( 'https://raw.githubusercontent.com/' . $repo . '/' . self::BRANCH . '/songpress.php?nocache=' . time(), array( 'timeout' => 8, 'headers' => $headers ) );
		}
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$v = self::parse_version( wp_remote_retrieve_body( $res ) );
		if ( '' === $v ) {
			return null;
		}
		return array(
			'version' => $v,
			'package' => 'https://github.com/' . $repo . '/archive/refs/heads/' . self::BRANCH . '.zip',
			'url'     => 'https://github.com/' . $repo . '/commits/' . self::BRANCH,
			'notes'   => '',
			'date'    => '',
		);
	}

	/** The version on the main branch, asked of GitHub afresh each time (never remembered between requests). */
	public static function latest( $force = false ) {
		static $memo = false; // only for the rest of this one request, so a page that asks twice does not call GitHub twice
		if ( ! $force && false !== $memo ) {
			return $memo ?: null;
		}
		$memo = 'stable' === self::channel() ? self::from_releases( self::headers() ) : self::from_branch( self::headers() );
		return $memo ?: null;
	}

	private static function headers() {
		$headers = array( 'Cache-Control' => 'no-cache', 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'SongPress/' . SONGPRESS_VERSION );
		if ( defined( 'SONGPRESS_GITHUB_TOKEN' ) && SONGPRESS_GITHUB_TOKEN ) { // for a private repository
			$headers['Authorization'] = 'Bearer ' . SONGPRESS_GITHUB_TOKEN;
		}
		return $headers;
	}

	/** What changed: the readme.txt entries newer than the installed version, as plain text. Pure. */
	public static function notes_since( $readme, $current ) {
		$out = array();
		if ( preg_match_all( '/^= ([0-9][0-9A-Za-z.\-+]*) =\s*\n(.*?)(?=^= [0-9]|^== |\z)/ms', (string) $readme, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $e ) {
				if ( self::is_newer( $e[1], $current ) ) {
					$out[] = $e[1] . "\n" . trim( $e[2] );
				}
				if ( count( $out ) >= 30 ) {
					break;
				}
			}
		}
		return implode( "\n\n", $out );
	}

	/** The changes waiting on GitHub, read from readme.txt on the main branch. Only asked when the details popup opens. */
	private static function notes() {
		$res = wp_remote_get( 'https://raw.githubusercontent.com/' . self::repo() . '/' . self::BRANCH . '/readme.txt?nocache=' . time(), array( 'timeout' => 8, 'headers' => self::headers() ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return '';
		}
		return self::notes_since( wp_remote_retrieve_body( $res ), SONGPRESS_VERSION );
	}

	public static function inject( $transient ) {
		if ( ! is_object( $transient ) || ! self::enabled() ) {
			return $transient;
		}
		$rel = self::latest();
		if ( $rel && '' !== $rel['package'] && self::is_newer( $rel['version'], SONGPRESS_VERSION ) ) {
			$transient->response[ plugin_basename( SONGPRESS_FILE ) ] = (object) array(
				'slug'        => 'songpress',
				'plugin'      => plugin_basename( SONGPRESS_FILE ),
				'new_version' => $rel['version'],
				'url'         => $rel['url'],
				'package'     => $rel['package'],
			);
		}
		return $transient;
	}

	/** The "View details" popup on the Plugins screen. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'songpress' !== $args->slug || ! self::enabled() ) {
			return $result;
		}
		$rel = self::latest();
		if ( ! $rel ) {
			return $result;
		}
		return (object) array(
			'name'          => 'SongPress',
			'slug'          => 'songpress',
			'version'       => $rel['version'],
			'author'        => 'Adam Page',
			'homepage'      => $rel['url'],
			'download_link' => $rel['package'],
			'last_updated'  => $rel['date'],
			'sections'      => array( 'changelog' => wp_kses_post( wpautop( esc_html( 'stable' === self::channel() && '' !== $rel['notes'] ? $rel['notes'] : self::notes() ) ) ) ),
		);
	}

	/** GitHub snapshot zips unpack into a folder like adamjyo-Songpress-1a2b3c. Rename it so WordPress replaces the right plugin. */
	public static function fix_folder( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['plugin'] ) || plugin_basename( SONGPRESS_FILE ) !== $hook_extra['plugin'] ) {
			return $source;
		}
		$want = trailingslashit( $remote_source ) . 'songpress/';
		if ( trailingslashit( $source ) === $want ) {
			return $source;
		}
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $want ), true ) ) {
			return $want;
		}
		return $source;
	}

	/** Opening Plugins or Updates always looks at GitHub afresh: nothing is remembered between visits. */
	public static function refresh_if_stale() {
		if ( ! self::enabled() ) {
			return;
		}
		delete_site_transient( 'update_plugins' );
	}

	public static function forget() {
		delete_transient( self::CACHE );
	}
}
