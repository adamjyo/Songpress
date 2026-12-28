<?php
defined( 'ABSPATH' ) || exit;

/**
 * Copies of the backups kept off this server. The SongPress app for Mac fetches them by itself: each page tells the app
 * where to ask and gives it a nonce, the app asks for the list (which makes a fresh backup when the newest is about a day
 * old), downloads what it does not have, and says which ones it holds. This file is the site's half of that: the list, the
 * record of the last copy, the line that shows it, and the way back (a copy from the Mac put in the list again).
 *
 * Backups hold people's details and earnings, so both requests here need the same permission as the Download button, and
 * the files themselves are still only sent by Songpress_Backup::handle_download().
 */
class Songpress_BackupCopies {

	const APP    = '0.9.0';               // the first version of the Mac app that copies backups
	const FRESH  = 72000;                 // make a new backup when the newest is older than this (20 hours): one a day
	const LATE   = 259200;                // say so when the newest copy is older than this (3 days)
	const OPTION = 'songpress_backup_copies';
	const REASON = 'daily, for your Mac'; // also what the backup is called in the list
	const NONCE  = 'songpress_backup_mac';

	public static function init() {
		add_action( 'admin_post_songpress_backup_mac', array( __CLASS__, 'handle_mac' ) );
		add_action( 'admin_post_songpress_backup_add', array( __CLASS__, 'handle_add' ) );
	}

	/* ---------- the Mac app ---------- */

	/** The app version this page is open in, or '' in a browser. */
	public static function app_version( $ua = null ) {
		$ua = null === $ua ? ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '' ) : (string) $ua; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only read for a version number.
		return preg_match( '#\bSongPressApp/(\d+(?:\.\d+)*)#', $ua, $m ) ? $m[1] : '';
	}

	/** Is this page open in an app that copies backups by itself? */
	public static function app_copies( $ua = null ) {
		$v = self::app_version( $ua );
		return '' !== $v && version_compare( $v, self::APP, '>=' );
	}

	/** Tells the app where to ask, on every page a Manager opens in it. Nothing is printed in a browser or for anyone else. */
	public static function announce() {
		if ( ! self::app_copies() || ! Songpress_Caps::can( 'settings' ) ) {
			return '';
		}
		$say = array( 'op' => 'site', 'url' => admin_url( 'admin-post.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'newest' => Songpress_Backup::newest() );
		return '<script>window.SongPressNative&&SongPressNative.call&&SongPressNative.call("backups",' . wp_json_encode( $say, JSON_HEX_TAG | JSON_HEX_AMP ) . ').catch(function(){});</script>';
	}

	/** What the app asks for. $post is the request, already checked. */
	public static function answer( array $post, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( 'have' === ( $post['op'] ?? '' ) ) {
			$have = json_decode( (string) ( $post['have'] ?? '' ), true );
			$ok   = self::record( (string) ( $post['id'] ?? '' ), (string) ( $post['mac'] ?? '' ), is_array( $have ) ? $have : array(), $now );
			list( $kind, $line ) = self::line( $now );
			return array( 'ok' => $ok, 'kind' => $kind, 'line' => $line );
		}
		$failed = false;
		$newest = Songpress_Backup::newest();
		if ( '' === $newest || $now - Songpress_Backup::taken( $newest ) > self::FRESH ) {
			// two Macs (or two windows) asking at once make one backup, and one that cannot be made is not tried again every time
			if ( $now - (int) get_option( 'songpress_backup_mac_try', 0 ) > Songpress_Backup::THROTTLE ) {
				update_option( 'songpress_backup_mac_try', $now, false );
				$failed = '' === Songpress_Backup::snapshot( self::REASON );
			}
		}
		$files = array();
		foreach ( Songpress_Backup::all() as $b ) {
			$sum = Songpress_Backup::checksum( $b['file'] );
			if ( '' === $sum ) {
				continue;
			}
			$files[] = array( 'name' => $b['file'], 'size' => $b['size'], 'sha256' => $sum );
		}
		return array(
			'ok'       => true,
			'nonce'    => wp_create_nonce( self::NONCE ),
			'get'      => admin_url( 'admin-post.php' ),
			'getnonce' => wp_create_nonce( 'songpress_backup_download' ),
			'files'    => $files,
			'failed'   => $failed,
		);
	}

	/**
	 * A Mac says which backups it holds. Only a Mac that holds the newest one counts as an up-to-date copy, so the date on
	 * the screen is never kinder than the truth.
	 */
	public static function record( $id, $mac, array $have, $now ) {
		$id = substr( preg_replace( '/[^A-Za-z0-9-]/', '', $id ), 0, 40 );
		if ( '' === $id ) {
			return false;
		}
		$have   = array_values( array_unique( array_filter( array_map( 'strval', array_filter( $have, 'is_scalar' ) ), array( 'Songpress_Backup', 'valid_name' ) ) ) );
		$here   = array_map( function ( $b ) { return $b['file']; }, Songpress_Backup::all() );
		$newest = $here ? $here[0] : '';
		$all    = self::copies();
		$was    = $all[ $id ] ?? array( 'at' => 0 );
		if ( ! $have && ! $was['at'] ) {
			return true; // nothing there yet: nothing to remember
		}
		$name = trim( substr( sanitize_text_field( $mac ), 0, 80 ) );
		$all[ $id ] = array(
			'name'  => '' !== $name ? $name : __( 'your Mac', 'songpress' ),
			'at'    => '' !== $newest && in_array( $newest, $have, true ) ? (int) $now : (int) $was['at'],
			'files' => array_values( array_intersect( $here, $have ) ),
			'count' => count( $have ),
		);
		uasort( $all, function ( $a, $b ) { return $b['at'] <=> $a['at']; } );
		update_option( self::OPTION, array_slice( $all, 0, 8, true ), false );
		return true;
	}

	/** Every Mac that has copies, the most recent first: id => array( name, at, files, count ). */
	public static function copies() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/** Names of the backups on this server that some Mac holds too. */
	public static function held() {
		$out = array();
		foreach ( self::copies() as $c ) {
			$out = array_merge( $out, (array) $c['files'] );
		}
		return array_flip( $out );
	}

	public static function handle_mac() {
		check_admin_referer( self::NONCE );
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		nocache_headers();
		wp_send_json( self::answer( array_map( 'strval', array_filter( wp_unslash( $_POST ), 'is_scalar' ) ) ) );
	}

	/* ---------- a copy put back in the list ---------- */

	/**
	 * Put a backup file from the Mac in the list again, so it can be restored like any other. Restores nothing itself.
	 * The whole file is read first: it must be a SongPress backup, from its first line to its last.
	 * @return array [ bool ok, string message ]
	 */
	public static function add( $path, $name, $now = null ) {
		$name = preg_replace( '/ ?\(\d+\)(?=\.json\.gz$)|(?<=[a-z0-9]) \d+(?=\.json\.gz$)/', '', basename( (string) $name ) ); // "… (1)" and "… 2": a second download or a copy made in the Finder
		$dir  = Songpress_Backup::dir();
		if ( '' === $dir ) {
			return array( false, __( 'The backups folder on this server cannot be written to.', 'songpress' ) );
		}
		if ( ! Songpress_Backup::valid_name( $name ) ) {
			return array( false, __( 'That is not a SongPress backup. Their names start with "backup-" and end with ".json.gz".', 'songpress' ) );
		}
		$to = $dir . '/' . $name;
		if ( is_file( $to ) ) {
			return hash_file( 'sha256', $to ) === hash_file( 'sha256', $path )
				? array( true, __( 'That backup is already in the list.', 'songpress' ) )
				: array( false, __( 'A different backup with that name is already in the list, so nothing was changed.', 'songpress' ) );
		}
		$meta = Songpress_Backup::read_through( $path );
		if ( ! $meta ) {
			return array( false, __( 'That file is damaged or is not a SongPress backup, so nothing was changed.', 'songpress' ) );
		}
		if ( ! @copy( $path, $to . '.part' ) || ! @rename( $to . '.part', $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@unlink( $to . '.part' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return array( false, __( 'The backups folder on this server cannot be written to.', 'songpress' ) );
		}
		$meta['added'] = null === $now ? time() : (int) $now; // kept for a week, however old it is
		file_put_contents( $to . '.meta', wp_json_encode( $meta ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		Songpress_Audit::log( 'other', 'Put a backup copy back in the list', $name );
		$msg = __( 'The backup is in the list below. Nothing has been restored yet.', 'songpress' );
		if ( (string) $meta['db'] !== (string) SONGPRESS_DB_VERSION ) {
			$msg .= ' ' . sprintf( /* translators: 1: backup database version, 2: this site's */ __( 'It was made on database version %1$s and this site is on %2$s, so it cannot be put back as it is.', 'songpress' ), (string) $meta['db'], (string) SONGPRESS_DB_VERSION );
		}
		return array( true, $msg );
	}

	public static function handle_add() {
		check_admin_referer( 'songpress_backup_add' );
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		$f = isset( $_FILES['backup'] ) && is_array( $_FILES['backup'] ) ? $_FILES['backup'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the name is checked against a fixed pattern in add().
		if ( ! $f || ! empty( $f['error'] ) || ! is_uploaded_file( (string) $f['tmp_name'] ) ) {
			$big = in_array( (int) ( $f['error'] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			Songpress_Backup::back( array( 'b_err' => rawurlencode( $big ? __( 'That file is larger than this server accepts.', 'songpress' ) : __( 'Choose a backup file first.', 'songpress' ) ) ) );
		}
		list( $ok, $msg ) = self::add( (string) $f['tmp_name'], (string) $f['name'] );
		Songpress_Backup::back( array( $ok ? 'b_ok' : 'b_err' => rawurlencode( $msg ) ) );
	}

	/* ---------- screen ---------- */

	/** A date and time as the rest of the screen writes them. */
	private static function when( $t ) {
		return get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) $t ), 'Y-m-d H:i' );
	}

	/** The line that says when backups last left this server: array( ok|warn, sentence ). */
	public static function line( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$all  = array_values( self::copies() );
		$last = $all && $all[0]['at'] ? $all[0] : null;
		if ( ! $last ) {
			return array( 'warn', __( 'No backup has been copied off this server yet. If the server is lost, the backups go with it.', 'songpress' ) );
		}
		if ( $now - $last['at'] > self::LATE ) {
			return array( 'warn', sprintf( /* translators: 1: a Mac's name, 2: date and time */ __( 'Last copied to %1$s: %2$s. That is more than 3 days ago. Open SongPress on that Mac and it copies the new ones by itself.', 'songpress' ), $last['name'], self::when( $last['at'] ) ) );
		}
		return array( 'ok', sprintf( /* translators: 1: a Mac's name, 2: date and time, 3: how many */ _n( 'Last copied to %1$s: %2$s. %3$d backup is kept there.', 'Last copied to %1$s: %2$s. %3$d backups are kept there.', (int) $last['count'], 'songpress' ), $last['name'], self::when( $last['at'] ), (int) $last['count'] ) );
	}

	/** The top of the Backups section: the line, what to do if anything, and what a copy holds. */
	public static function render_top() {
		list( $kind, $text ) = self::line();
		$o = '<h3>' . esc_html__( 'Copies on your Mac', 'songpress' ) . '</h3><p class="spe-note ' . $kind . '" id="sp-bk-line">' . esc_html( $text ) . '</p>';
		if ( self::app_copies() ) {
			$o .= '<p class="spe-help">' . esc_html__( 'While SongPress is open on your Mac it copies every backup by itself, and a new one is made at least once a day. They go in the SongPress Backups folder in your home folder. Nothing is removed there when this server removes an old one: the newest 30, the last of each day for 60 days and the last of each month are kept.', 'songpress' ) . '</p>'
				. '<p class="spa-helpers"><button type="button" class="spe-btn" id="sp-bk-now">' . esc_html__( 'Copy to this Mac now', 'songpress' ) . '</button><button type="button" class="spe-btn" id="sp-bk-show">' . esc_html__( 'Show in Finder', 'songpress' ) . '</button><span class="spe-help" id="sp-bk-say" role="status"></span></p>'
				. '<script>' . self::script() . '</script>' . self::announce();
		} elseif ( '' !== self::app_version() ) {
			$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: 1: version needed, 2: version open now */ __( 'The Mac app copies backups by itself from version %1$s, and this is %2$s. Choose SongPress > Check for Updates… at the top of the screen.', 'songpress' ), self::APP, self::app_version() ) ) . '</p>';
		} else {
			$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: version */ __( 'The SongPress app for Mac copies backups to your Mac by itself, from version %s.', 'songpress' ), self::APP ) ) . '</p>';
		}
		return $o . '<details class="sp-bk-what"><summary>' . esc_html__( 'What a backup holds, and what it does not', 'songpress' ) . '</summary><p class="spe-help"><b>' . esc_html__( 'In it:', 'songpress' ) . '</b> ' . esc_html__( 'works and versions with their words, charts, people, shares and numbers, money and payments, agreements, registrations, sessions, notes, playlists and art projects.', 'songpress' ) . '</p><p class="spe-help"><b>' . esc_html__( 'Not in it:', 'songpress' ) . '</b> ' . esc_html__( 'audio, pictures and other files in the Media Library; the statement files you loaded and their line-by-line detail; the activity log and song history; SongPress settings, logins and WordPress itself.', 'songpress' ) . '</p><p class="spe-help">' . esc_html__( 'A backup holds people\'s details and earnings, so keep the copies to yourself. It can only be put back while the site is on the same database version it was made on.', 'songpress' ) . '</p></details>';
	}

	/** The way back, for a copy this server no longer has. */
	public static function render_add() {
		return '<form method="post" enctype="multipart/form-data" class="spe-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h3>' . esc_html__( 'Use a copy from your Mac', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'Puts a backup from your Mac in the list below, where you can restore it or bring back one work from it. Nothing changes until you do.', 'songpress' ) . '</p>' . wp_nonce_field( 'songpress_backup_add', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_backup_add"><label class="spe-field"><span>' . esc_html__( 'Backup file', 'songpress' ) . '</span><input type="file" name="backup" accept=".gz,application/gzip" required></label><button class="spe-save" type="submit">' . esc_html__( 'Put it in the list', 'songpress' ) . '</button></form>';
	}

	/** The two buttons. The app does the work and answers in words. */
	private static function script() {
		$t = array( 'busy' => __( 'Copying…', 'songpress' ), 'fail' => __( 'The app did not answer. Quit SongPress and open it again.', 'songpress' ) );
		return '(function(){var T=' . wp_json_encode( $t, JSON_HEX_TAG | JSON_HEX_AMP ) . ',N=window.SongPressNative,now=document.getElementById("sp-bk-now"),show=document.getElementById("sp-bk-show"),say=document.getElementById("sp-bk-say"),line=document.getElementById("sp-bk-line");if(!N||!N.call||!now)return;'
			. 'function ask(op,b){b.disabled=true;return N.call("backups",{op:op}).then(function(r){b.disabled=false;return r||{}},function(m){b.disabled=false;say.textContent=String(m&&m.message||m||T.fail);return null})}'
			. 'now.addEventListener("click",function(){say.textContent=T.busy;ask("now",now).then(function(r){if(!r)return;say.textContent=r.text||"";if(r.line){line.textContent=r.line;line.className="spe-note "+(r.kind||"ok")}})});'
			. 'show.addEventListener("click",function(){say.textContent="";ask("show",show)});})();';
	}
}
