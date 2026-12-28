<?php
/**
 * First-run setup and the Mac app connection.
 *
 * Setup: the first time a site owner opens SongPress on a site with no works, three short questions (name, band or
 * company, society and IPI) instead of an empty list. Sites that already have works never see it.
 *
 * Mac app: a "Connect the Mac app" button opens songpress://connect?site=..., which the app turns into a saved site.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Setup {

	const DONE = 'songpress_setup';

	public static function init() {
		add_action( 'admin_post_songpress_setup', array( __CLASS__, 'handle' ) );
	}

	/** Show setup instead of the works list? Only to an owner, only until it is finished or skipped, only while there are no works. */
	public static function due() {
		return is_user_logged_in() && current_user_can( 'manage_options' ) && 'done' !== get_option( self::DONE ) && ! Songpress_Install::has_songs();
	}

	/** The societies offered in setup. Other opens a box to type another one. */
	public static function pros() {
		return array( '', 'ASCAP', 'BMI', 'SESAC', 'GMR', 'SOCAN', 'PRS', 'APRA AMCOS', 'IMRO', 'GEMA', 'SACEM', 'Other' );
	}

	public static function render() {
		$u      = wp_get_current_user();
		$artist = Songpress_Artists::get( Songpress_Artists::default_id() );
		$prof   = Songpress_Profiles::find( $u->display_name );
		$pro    = $prof && ! empty( $prof->pro ) ? (string) $prof->pro : '';
		$opts   = '';
		foreach ( self::pros() as $p ) {
			$opts .= '<option value="' . esc_attr( $p ) . '"' . selected( $pro, $p, false ) . '>' . esc_html( '' === $p ? __( 'None or not sure', 'songpress' ) : $p ) . '</option>';
		}
		$f = function ( $name, $label, $value, $extra = '' ) {
			return '<label class="spe-field"><span>' . esc_html( $label ) . '</span><input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $extra . '></label>';
		};
		$o  = '<div class="songpress sp-app sp-setup"><div class="sps-card">';
		$o .= '<h2>' . esc_html__( 'Welcome to SongPress', 'songpress' ) . '</h2>';
		$o .= '<p class="spe-help">' . esc_html__( 'Three quick steps and your catalog is ready. You can change all of this later.', 'songpress' ) . '</p>';
		$o .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_setup', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_setup">';
		$o .= '<h3>' . esc_html__( '1. Your manager account', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'This account runs SongPress: every setting, person and song can be managed from here or from the Mac app. Your name is how it appears on song credits.', 'songpress' ) . '</p>';
		$o .= '<p class="sps-login">' . esc_html__( 'Sign-in name', 'songpress' ) . ' <b>' . esc_html( $u->user_login ) . '</b></p>';
		$o .= '<div class="sps-row">' . $f( 'first', __( 'First name', 'songpress' ), (string) $u->first_name, ' autocomplete="given-name" required' ) . $f( 'last', __( 'Last name', 'songpress' ), (string) $u->last_name, ' autocomplete="family-name"' ) . '</div>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'Email', 'songpress' ) . '</span><input type="email" name="email" value="' . esc_attr( $u->user_email ) . '" autocomplete="email" required></label>';
		$o .= '<label class="spe-field"><span>' . esc_html__( 'New password (leave empty to keep yours)', 'songpress' ) . '</span><input type="password" name="pass" minlength="8" autocomplete="new-password"></label>';
		$o .= '<h3>' . esc_html__( '2. Your band or company', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'The name your works are released or published under. You can add more bands later.', 'songpress' ) . '</p>';
		$o .= $f( 'band', __( 'Band or company name', 'songpress' ), $artist ? (string) $artist->name : '', ' required' );
		$o .= '<h3>' . esc_html__( '3. Your PRO', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'The society that collects your performance royalties, and your IPI number if you have one.', 'songpress' ) . '</p>';
		$o .= '<div class="sps-row"><label class="spe-field"><span>' . esc_html__( 'PRO', 'songpress' ) . '</span><select name="pro">' . $opts . '</select></label>' . $f( 'ipi', __( 'IPI number', 'songpress' ), $prof && ! empty( $prof->ipi ) ? (string) $prof->ipi : '', ' inputmode="numeric"' ) . '</div>' . str_replace( '<label ', '<label id="sps-other" hidden ', $f( 'pro_other', __( 'Name of your society', 'songpress' ), '' ) );
		$o .= '<p class="sps-go"><button type="submit" class="spe-btn on" name="go" value="1">' . esc_html__( 'Finish setup', 'songpress' ) . '</button> <button type="submit" class="spe-btn" name="skip" value="1" formnovalidate>' . esc_html__( 'Skip for now', 'songpress' ) . '</button></p>';
		$o .= '</form></div></div><script>(function(){var s=document.querySelector(".sp-setup select[name=pro]"),b=document.getElementById("sps-other");if(!s||!b)return;function f(){b.hidden=s.value!=="Other"}s.addEventListener("change",function(){f();if(!b.hidden)b.querySelector("input").focus()});addEventListener("pageshow",f)})();</script>';
		return $o;
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), 403 );
		}
		check_admin_referer( 'songpress_setup' );
		update_option( self::DONE, 'done', true );
		$to = self::home_url();
		if ( empty( $_POST['skip'] ) ) {
			$first = isset( $_POST['first'] ) ? sanitize_text_field( wp_unslash( $_POST['first'] ) ) : '';
			$last  = isset( $_POST['last'] ) ? sanitize_text_field( wp_unslash( $_POST['last'] ) ) : '';
			$band  = isset( $_POST['band'] ) ? sanitize_text_field( wp_unslash( $_POST['band'] ) ) : '';
			$pro   = isset( $_POST['pro'] ) ? sanitize_text_field( wp_unslash( $_POST['pro'] ) ) : '';
			$other = isset( $_POST['pro_other'] ) ? sanitize_text_field( wp_unslash( $_POST['pro_other'] ) ) : '';
			$pro   = 'Other' === $pro ? $other : ( in_array( $pro, self::pros(), true ) ? $pro : '' );
			$ipi   = isset( $_POST['ipi'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['ipi'] ) ) ) : '';
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			$pass  = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password is used as typed
			self::account( get_current_user_id(), $email, $pass );
			self::save( get_current_user_id(), $first, $last, $band, $pro, $ipi );
			if ( ! Songpress_Caps::is_phone() ) { // then the publishing questions; a phone has no such screen
				$to = add_query_arg( array( 'sp_page' => 'publishing', 'g' => 'ask' ), $to );
			}
		}
		wp_safe_redirect( $to );
		exit;
	}

	/** The manager account: a new email (if it is free) and a new password (8 or more characters). WordPress signs you back in after a password change. */
	public static function account( $uid, $email, $pass ) {
		$in = array( 'ID' => (int) $uid );
		if ( is_email( $email ) ) {
			$other = email_exists( $email );
			if ( ! $other || (int) $other === (int) $uid ) {
				$in['user_email'] = $email;
			}
		}
		if ( strlen( $pass ) >= 8 ) {
			$in['user_pass'] = $pass;
		}
		if ( count( $in ) > 1 ) {
			wp_update_user( $in );
		}
	}

	/** Saves the answers: the person's name, the first band's name, and the person's profile with PRO and IPI. */
	public static function save( $uid, $first, $last, $band, $pro, $ipi ) {
		$full = trim( $first . ' ' . $last );
		if ( '' !== $full ) {
			wp_update_user( array( 'ID' => (int) $uid, 'first_name' => $first, 'last_name' => $last, 'display_name' => $full ) );
		}
		$u    = get_userdata( (int) $uid );
		$band = Songpress_NotPeople::clean( $band );
		if ( '' !== $band ) {
			$id  = Songpress_Artists::default_id();
			$row = Songpress_Artists::get( $id );
			$set = $row && ! empty( $row->settings ) ? (array) json_decode( (string) $row->settings, true ) : array();
			Songpress_Artists::save( $id, $band, $set );
			Songpress_Profiles::upsert( 'band', $band, array() );
		}
		if ( $u ) {
			Songpress_Profiles::upsert( 'person', $u->display_name, array( 'pro' => $pro, 'ipi' => $ipi, 'email' => $u->user_email ) );
		}
	}

	/* ---------- the Mac app ---------- */

	/** The full address of the SongPress page, /songpress. */
	public static function home_url() {
		$id = Songpress_Frontend::main_id( 'catalog' );
		return $id ? (string) get_permalink( $id ) : home_url( '/songpress/' );
	}

	/** The link that hands this site to the Mac app: songpress://connect?site=<the SongPress page>. */
	public static function mac_link() {
		return 'songpress://connect?site=' . rawurlencode( self::home_url() );
	}

	/** Only on a Mac browser, and not inside the app itself. */
	public static function on_mac_browser() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return false !== strpos( $ua, 'Macintosh' ) && false === strpos( $ua, 'SongPressApp/' );
	}

	/** The Profile page's box: a button for people who have the app, and where to get it for people who don't. */
	public static function mac_box() {
		$o  = '<details class="songpress-myinfo sp-macapp"><summary>' . esc_html__( 'Mac app', 'songpress' ) . '</summary>';
		$o .= '<p class="spe-help">' . esc_html__( 'The SongPress Mac app records every input of your audio interface. Open it once from here and it remembers this site.', 'songpress' ) . '</p>';
		$o .= '<p><a class="songpress-btn" href="' . esc_url( self::mac_link(), array( 'songpress' ) ) . '">' . esc_html__( 'Connect the Mac app', 'songpress' ) . '</a> ';
		$o .= '<a class="songpress-btn" href="https://github.com/adamjyo/Songpress/releases?q=mac-v" target="_blank" rel="noopener">' . esc_html__( 'Get the Mac app', 'songpress' ) . '</a></p>';
		$o .= '<p class="spe-help">' . esc_html( sprintf( /* translators: %s: address */ __( 'Or type this address into the app: %s', 'songpress' ), self::home_url() ) ) . '</p></details>';
		return $o;
	}
}
