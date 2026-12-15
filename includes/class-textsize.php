<?php
/**
 * Text size (Normal, Large, Extra large) and Appearance (Dark, Light, Match my device), picked per person on the Profile page. Kept on the account, so it follows
 * them to every computer, phone and the Mac app. The whole page is scaled, so every screen gets bigger the same way.
 *
 * @package SongPress
 */

defined( 'ABSPATH' ) || exit;

class Songpress_Textsize {

	const META  = 'songpress_text_size';
	const SIZES = array( '' => 1, 'l' => 1.2, 'xl' => 1.45 );
	const THEME = 'songpress_theme';
	const THEMES = array( '', 'light', 'auto' ); // '' is dark, as SongPress has always been

	public static function init() {
		add_action( 'wp_ajax_songpress_text_size', array( __CLASS__, 'ajax' ) );
	}

	/** The signed-in person's size: '', 'l' or 'xl'. */
	public static function current() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$s = (string) get_user_meta( get_current_user_id(), self::META, true );
		return isset( self::SIZES[ $s ] ) ? $s : '';
	}

	public static function theme() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$t = (string) get_user_meta( get_current_user_id(), self::THEME, true );
		return in_array( $t, self::THEMES, true ) ? $t : '';
	}

	/** For the <html> tag of SongPress pages: ' class="sp-ts-l sp-th-light"', or nothing at Normal and Dark. */
	public static function html_attr() {
		$c = array();
		if ( '' !== self::current() ) {
			$c[] = 'sp-ts-' . self::current();
		}
		if ( '' !== self::theme() ) {
			$c[] = 'sp-th-' . self::theme();
		}
		return $c ? ' class="' . esc_attr( implode( ' ', $c ) ) . '"' : '';
	}

	public static function ajax() {
		check_ajax_referer( 'songpress_text_size', 'n' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		if ( isset( $_POST['size'] ) ) {
			$s = sanitize_key( wp_unslash( $_POST['size'] ) );
			update_user_meta( get_current_user_id(), self::META, isset( self::SIZES[ $s ] ) ? $s : '' );
		}
		if ( isset( $_POST['theme'] ) ) {
			$t = sanitize_key( wp_unslash( $_POST['theme'] ) );
			update_user_meta( get_current_user_id(), self::THEME, in_array( $t, self::THEMES, true ) ? $t : '' );
		}
		wp_send_json_success();
	}

	/** The boxes on the Profile page. Tapping a choice changes the page at once and saves it. */
	public static function box() {
		$seg = function ( $key, $title, $help, array $opts, $cur ) {
			$o = '<section class="sp-tsz" data-key="' . esc_attr( $key ) . '"><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $help ) . '</p><div class="sp-tsz-seg" role="radiogroup" aria-label="' . esc_attr( $title ) . '">';
			foreach ( $opts as $k => $label ) {
				$o .= '<button type="button" role="radio" aria-checked="' . ( $k === $cur ? 'true' : 'false' ) . '" class="sp-tsz-' . esc_attr( '' === $k ? 'n' : $k ) . ( $k === $cur ? ' on' : '' ) . '" data-v="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</button>';
			}
			return $o . '</div></section>';
		};
		$o  = '<div class="sp-display" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-n="' . esc_attr( wp_create_nonce( 'songpress_text_size' ) ) . '">';
		$o .= $seg( 'size', __( 'Text size', 'songpress' ), __( 'Applies to every SongPress page, on this computer, your phone and the Mac app.', 'songpress' ), array( '' => __( 'Normal', 'songpress' ), 'l' => __( 'Large', 'songpress' ), 'xl' => __( 'Extra large', 'songpress' ) ), self::current() );
		$o .= $seg( 'theme', __( 'Appearance', 'songpress' ), __( 'Dark or light pages. "Match my device" follows your computer or phone setting.', 'songpress' ), array( '' => __( 'Dark', 'songpress' ), 'light' => __( 'Light', 'songpress' ), 'auto' => __( 'Match my device', 'songpress' ) ), self::theme() );
		$o .= '</div><script>(function(){var b=document.currentScript.previousElementSibling;b.addEventListener("click",function(e){var t=e.target.closest("button[data-v]");if(!t)return;var sec=t.closest("[data-key]"),key=sec.getAttribute("data-key"),v=t.getAttribute("data-v");sec.querySelectorAll("button").forEach(function(x){x.classList.toggle("on",x===t);x.setAttribute("aria-checked",x===t?"true":"false");});var h=document.documentElement;if(key==="size"){h.classList.remove("sp-ts-l","sp-ts-xl");if(v)h.classList.add("sp-ts-"+v);}else{h.classList.remove("sp-th-light","sp-th-auto");if(v)h.classList.add("sp-th-"+v);}var f=new FormData();f.append("action","songpress_text_size");f.append("n",b.getAttribute("data-n"));f.append(key,v);fetch(b.getAttribute("data-ajax"),{method:"POST",body:f,credentials:"same-origin"});});})();</script>';
		return $o;
	}
}
