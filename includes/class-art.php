<?php
defined( 'ABSPATH' ) || exit;

/**
 * The Art studio, inside the SongPress app: layered cover art. A project is a list of layers (a canvas colour,
 * pictures, text, shapes) placed in percent of a square canvas. The picture is drawn in the browser; saving
 * keeps the layers, and "Make cover" renders the square, adds it to the Media Library and sets it as the song's art.
 * Managers only, on the desktop app.
 */
class Songpress_Art {

	const MAX_LAYERS = 80;
	const TYPES      = array( 'canvas', 'image', 'text', 'shape' );

	public static function init() {
		add_action( 'wp_ajax_songpress_art_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'admin_post_songpress_art_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'wp_ajax_songpress_art_generate', array( __CLASS__, 'ajax_generate' ) );
		add_action( 'wp_ajax_songpress_art_prov', array( __CLASS__, 'ajax_prov' ) );
		add_action( 'wp_ajax_songpress_art_key', array( __CLASS__, 'ajax_key' ) );
		add_action( 'wp_ajax_songpress_art_horde', array( __CLASS__, 'ajax_horde' ) );
		add_action( 'wp_ajax_songpress_art_claim', array( __CLASS__, 'ajax_claim' ) );
		add_action( 'wp_ajax_songpress_art_lib', array( __CLASS__, 'ajax_lib' ) );
		add_action( 'wp_ajax_songpress_art_lookup', array( __CLASS__, 'ajax_lookup' ) );
		add_action( 'wp_ajax_songpress_art_history', array( __CLASS__, 'ajax_history' ) );
		add_action( 'wp_ajax_songpress_art_rename', array( __CLASS__, 'ajax_rename' ) );
	}

	private static function t() {
		return Songpress_Install::table( 'art' );
	}

	/* ---------- layers (pure) ---------- */

	private static function num( $v, $min, $max, $d = 0 ) {
		return is_numeric( $v ) ? (float) max( $min, min( $max, round( (float) $v, 4 ) ) ) : (float) $d;
	}

	private static function color( $c, $d = '#000000' ) {
		$c = trim( (string) $c );
		return preg_match( '/^#[0-9a-fA-F]{3,8}$/', $c ) ? $c : $d;
	}

	/** One layer, from either the old studio's shape (settings under "meta") or ours. Always returns the flat, checked shape. */
	public static function norm_layer( $l ) {
		if ( ! is_array( $l ) ) {
			return null;
		}
		$type = in_array( $l['type'] ?? '', self::TYPES, true ) ? $l['type'] : '';
		if ( '' === $type ) {
			return null;
		}
		$m    = ( isset( $l['meta'] ) && is_array( $l['meta'] ) ) ? $l['meta'] : array();
		$get  = function ( $k, $d = '' ) use ( $l, $m ) {
			return $l[ $k ] ?? ( $m[ $k ] ?? $d );
		};
		$crop = ( isset( $l['crop'] ) && is_array( $l['crop'] ) ) ? $l['crop'] : array();
		$src  = esc_url_raw( (string) ( $l['src'] ?? '' ) );
		return array(
			'type'    => $type,
			'name'    => mb_substr( sanitize_text_field( (string) ( $l['name'] ?? ucfirst( $type ) ) ), 0, 80 ),
			'src'     => $src,
			'x'       => self::num( $get( 'x', 0 ), -400, 500, 0 ),
			'y'       => self::num( $get( 'y', 0 ), -400, 500, 0 ),
			'w'       => self::num( $get( 'w', 100 ), 0, 800, 100 ),
			'h'       => self::num( $get( 'h', 100 ), 0, 800, 100 ),
			'crop'    => array( 'x' => self::num( $crop['x'] ?? 0, 0, 1, 0 ), 'y' => self::num( $crop['y'] ?? 0, 0, 1, 0 ), 'w' => self::num( $crop['w'] ?? 1, 0.001, 1, 1 ), 'h' => self::num( $crop['h'] ?? 1, 0.001, 1, 1 ) ),
			'visible' => isset( $l['visible'] ) ? ( empty( $l['visible'] ) ? 0 : 1 ) : 1,
			'opacity' => self::num( $get( 'opacity', 1 ), 0, 1, 1 ),
			'rotate'  => self::num( $get( 'rotate', 0 ), -360, 360, 0 ),
			'text'    => mb_substr( sanitize_textarea_field( (string) $get( 'text', '' ) ), 0, 500 ),
			'font'    => mb_substr( sanitize_text_field( (string) $get( 'font', '' ) ), 0, 64 ),
			'size'    => self::num( $get( 'size', 32 ), 4, 400, 32 ),
			'color'   => self::color( $get( 'color', '#000000' ), 'canvas' === $type ? '#000000' : '#ffffff' ),
			'bold'    => empty( $get( 'bold', 0 ) ) ? 0 : 1,
			'italic'  => empty( $get( 'italic', 0 ) ) ? 0 : 1,
			'caps'    => empty( $get( 'caps', 0 ) ) ? 0 : 1,
			'align'   => in_array( $get( 'align', 'center' ), array( 'left', 'center', 'right' ), true ) ? $get( 'align', 'center' ) : 'center',
			'valign'  => in_array( $get( 'valign', 'middle' ), array( 'top', 'middle', 'bottom' ), true ) ? $get( 'valign', 'middle' ) : 'middle',
			'shadow'  => self::num( $get( 'shadow', 0 ), 0, 1, 0 ),
			'shape'   => 'ellipse' === $get( 'shape', '' ) ? 'ellipse' : 'rect',
			'flow'    => in_array( $get( 'flow', '' ), array( 'stack', 'turn' ), true ) ? $get( 'flow', '' ) : '',
			'flip'    => empty( $get( 'flip', 0 ) ) ? 0 : 1,
		);
	}

	public static function norm_layers( $list ) {
		$out    = array();
		$canvas = array();
		foreach ( is_array( $list ) ? $list : array() as $l ) {
			$n = self::norm_layer( $l );
			if ( ! $n || ( 'image' === $n['type'] && '' === $n['src'] ) ) {
				continue;
			}
			// the old studio saved its canvas colour as the last row; it is the bottom of the stack
			if ( 'canvas' === $n['type'] ) {
				$canvas = array( $n );
			} else {
				$out[] = $n;
			}
		}
		return array_slice( array_merge( $canvas, $out ), 0, self::MAX_LAYERS );
	}

	/* ---------- import ---------- */

	/** The band logos made for the studio (uploaded here, separate from the pictures on People). Name and address of each. */
	public static function logos() {
		$out = array();
		foreach ( self::lib_get()['logo'] as $it ) {
			if ( ! empty( $it['url'] ) ) {
				$out[] = array( 'name' => (string) ( $it['name'] ?? 'Logo' ), 'url' => (string) $it['url'] );
			}
		}
		return $out;
	}

	/* ---------- data ---------- */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function all() {
		global $wpdb;
		$t = self::t();
		$s = Songpress_Install::table( 'songs' );
		return $wpdb->get_results( "SELECT a.id, a.name, a.song_id, a.preview_url, a.updated_at, s.serial FROM {$t} a LEFT JOIN {$s} s ON s.id = a.song_id ORDER BY a.updated_at DESC, a.id DESC LIMIT 500" ); // phpcs:ignore WordPress.DB
	}

	/** Every picture the studio needs, as a map address => what uses it: all projects (their layers and finished picture), and the saved elements, band logos and templates. The Media screen keeps these from being deleted. */
	public static function pictures() {
		global $wpdb;
		$out  = array();
		$add  = function ( $layers, $why ) use ( &$out ) {
			foreach ( is_array( $layers ) ? $layers : array() as $l ) {
				if ( is_array( $l ) && ! empty( $l['src'] ) && is_string( $l['src'] ) ) {
					$out += array( $l['src'] => $why );
				}
			}
		};
		$why  = __( 'Used in an art project', 'songpress' );
		$last = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, layers, preview_url FROM ' . self::t() . ' WHERE id > %d ORDER BY id LIMIT 300', $last ) ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $r ) {
				$last = (int) $r->id;
				$add( json_decode( (string) $r->layers, true ), $why );
				$add( array( array( 'src' => (string) $r->preview_url ) ), $why );
			}
		} while ( 300 === count( $rows ) );
		$lib = self::lib_get();
		$add( array_column( $lib['el'], 'layer' ), __( 'Saved as an element in the art tool', 'songpress' ) );
		$add( array_map( function ( $url ) {
			return array( 'src' => $url );
		}, array_column( $lib['logo'], 'url' ) ), __( 'Band logo in the art tool', 'songpress' ) );
		foreach ( array_column( $lib['tpl'], 'layers' ) as $layers ) {
			$add( $layers, __( 'Used in an art template', 'songpress' ) );
		}
		return $out;
	}

	/** The studio's address for a project (or 'new'), on the work the art is for: every link on the page carries that work, so opening another project never changes it. */
	public static function url( $art, $for = 0 ) {
		return add_query_arg( array( 'sp_page' => 'art', 'art' => $art, 'for' => $for ? (int) $for : false ), remove_query_arg( 'song', Songpress_Editor::list_url() ) );
	}

	private static function song_id( $serial ) {
		global $wpdb;
		$ser = Songpress_Journal::serial_in( sanitize_text_field( (string) $serial ) );
		return '' === $ser ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $ser ) ); // phpcs:ignore WordPress.DB
	}

	/* ---------- handlers ---------- */

	public static function ajax_save() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can use the Art studio.', 'songpress' ) ), 403 );
		}
		global $wpdb;
		$id     = absint( $_POST['id'] ?? 0 );
		$name   = mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 191 );
		$layers = self::norm_layers( json_decode( wp_unslash( $_POST['layers'] ?? '[]' ), true ) );
		$sid    = self::song_id( wp_unslash( $_POST['serial'] ?? '' ) );
		$row    = array( 'song_id' => $sid, 'name' => '' === $name ? __( 'Untitled art', 'songpress' ) : $name, 'layers' => wp_json_encode( $layers ), 'updated_at' => current_time( 'mysql' ) );
		$cover  = false;
		$song   = $sid ? Songpress_Songs::get( $sid ) : null;
		if ( isset( $_FILES['file']['error'] ) && UPLOAD_ERR_OK !== (int) $_FILES['file']['error'] && UPLOAD_ERR_NO_FILE !== (int) $_FILES['file']['error'] ) { // the host refused the picture (usually: bigger than its upload limit). Say so, instead of saving without the cover.
			/* translators: %s: the largest upload this server accepts, such as 8 MB */
			wp_send_json_error( array( 'message' => sprintf( __( 'This server would not accept the picture (it allows uploads up to %s). Nothing was changed.', 'songpress' ), size_format( wp_max_upload_size() ) ) ), 413 );
		}
		if ( ! empty( $_FILES['file']['tmp_name'] ) ) {
			if ( ! Songpress_Caps::can( 'upload' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to upload files.', 'songpress' ) ), 403 );
			}
			$check = wp_check_filetype_and_ext( $_FILES['file']['tmp_name'], $_FILES['file']['name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( 0 !== strpos( (string) $check['type'], 'image/' ) ) {
				wp_send_json_error( array( 'message' => __( 'The picture could not be read.', 'songpress' ) ), 415 );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$att = media_handle_upload( 'file', 0 );
			if ( is_wp_error( $att ) ) {
				wp_send_json_error( array( 'message' => $att->get_error_message() ), 400 );
			}
			$row['preview_id']  = (int) $att;
			$row['preview_url'] = (string) wp_get_attachment_url( $att );
			if ( $sid && ! empty( $_POST['set_cover'] ) && ! Songpress_Media::is_rollup( $song ) ) { // an original with no release never shows a cover: cover_note() says so
				if ( ! Songpress_Caps::can_edit_song( $sid ) ) {
					wp_send_json_error( array( 'message' => __( 'You are not allowed to change the cover of that work.', 'songpress' ) ), 403 );
				}
				Songpress_Songs::update( $sid, array( 'art_id' => (int) $att ) );
				$cover = true;
			}
		}
		if ( $id && self::get( $id ) ) {
			$wpdb->update( self::t(), $row, array( 'id' => $id ) );
		} else {
			$wpdb->insert( self::t(), array_merge( $row, array( 'user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql' ) ) ) );
			$id = (int) $wpdb->insert_id;
		}
		self::save_thumb( $id, wp_unslash( $_POST['thumb'] ?? '' ) );
		$for = absint( $_POST['for'] ?? 0 );
		$for = $for && $sid ? $sid : $for; // a serial typed by hand is the work the studio is on from here
		wp_send_json_success( array( 'id' => $id, 'song_id' => $sid, 'preview_url' => $row['preview_url'] ?? '', 'cover' => $cover, 'note' => self::cover_note( $song, $cover ), 'serial' => $song ? $song->serial : '', 'for' => $for, 'url' => self::url( $id, $for ) ) );
	}

	/** Pure: what to say after a save that did not set the work's cover. Empty when it did, or when the project has no work. */
	public static function cover_note( $song, $set ) {
		if ( ! $song ) {
			return '';
		}
		if ( Songpress_Media::is_rollup( $song ) ) {
			/* translators: %s: a work's serial number, such as 2008 */
			return sprintf( __( 'Project saved. %s has no release of its own, so it has no cover. Type the serial of one of its versions and press Apply to serial.', 'songpress' ), $song->serial );
		}
		/* translators: %s: a work's serial number, such as 2008-02 */
		return $set ? '' : sprintf( __( 'Project saved. The cover of %s was not changed. To put this art on it, press Apply to serial.', 'songpress' ), $song->serial );
	}

	/* ---------- saved elements and templates, project thumbnails, serial lookup ---------- */

	const LIB_MAX = 200;

	/** Pure: keep a saved element or template to what the studio can draw. An element is one layer; a template is a list of layers. */
	public static function norm_lib_item( $kind, $item ) {
		if ( ! is_array( $item ) ) {
			return null;
		}
		$name = mb_substr( sanitize_text_field( (string) ( $item['name'] ?? '' ) ), 0, 80 );
		$id   = preg_match( '/^[a-z0-9]{6,20}$/', (string) ( $item['id'] ?? '' ) ) ? (string) $item['id'] : '';
		$key  = preg_match( '/^[a-z]+:[0-9]{1,10}$/', (string) ( $item['key'] ?? '' ) ) ? (string) $item['key'] : '';
		if ( 'logo' === $kind ) {
			$u = esc_url_raw( (string) ( $item['url'] ?? '' ) );
			return ! preg_match( '#^https?://#i', $u ) ? null : array( 'id' => $id, 'key' => $key, 'name' => '' === $name ? 'Logo' : $name, 'url' => $u );
		}
		if ( 'tpl' === $kind ) {
			$ls = array_values( array_filter( self::norm_layers( $item['layers'] ?? array() ), function ( $l ) {
				return 'canvas' !== $l['type'];
			} ) );
			return $ls ? array( 'id' => $id, 'name' => '' === $name ? 'Template' : $name, 'layers' => $ls ) : null;
		}
		$l = self::norm_layer( $item['layer'] ?? array() );
		if ( ! $l || 'canvas' === $l['type'] || ( 'image' === $l['type'] && '' === $l['src'] ) ) {
			return null;
		}
		return array( 'id' => $id, 'key' => $key, 'name' => '' === $name ? ( '' !== $l['name'] ? $l['name'] : 'Element' ) : $name, 'layer' => $l );
	}

	private static function lib_get() {
		$o = get_option( 'songpress_art_lib', array() );
		$o = is_array( $o ) ? $o : array();
		return array( 'el' => array_values( (array) ( $o['el'] ?? array() ) ), 'tpl' => array_values( (array) ( $o['tpl'] ?? array() ) ), 'logo' => array_values( (array) ( $o['logo'] ?? array() ) ) );
	}

	/** One handler for the two libraries: op list, save, rename, delete; kind el (a layer to reuse) or tpl (an overlay layout to reuse). */
	public static function ajax_lib() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can use the Art studio.', 'songpress' ) ), 403 );
		}
		$kind = in_array( $_POST['kind'] ?? '', array( 'tpl', 'logo' ), true ) ? $_POST['kind'] : 'el';
		$op   = sanitize_key( $_POST['op'] ?? 'list' );
		$lib  = self::lib_get();
		$id   = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $_POST['item'] ?? '' ) ) );
		if ( 'save' === $op ) {
			$raw  = json_decode( wp_unslash( $_POST['data'] ?? '' ), true );
			$item = self::norm_lib_item( $kind, $raw );
			if ( ! $item ) {
				wp_send_json_error( array( 'message' => __( 'Nothing to save. Pick a picture, text or shape layer first.', 'songpress' ) ), 400 );
			}
			$item['id'] = strtolower( wp_generate_password( 10, false ) );
			array_unshift( $lib[ $kind ], $item );
			$lib[ $kind ] = array_slice( $lib[ $kind ], 0, self::LIB_MAX );
		} elseif ( 'rename' === $op || 'delete' === $op ) {
			$name = mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 80 );
			$out  = array();
			foreach ( $lib[ $kind ] as $it ) {
				if ( ( $it['id'] ?? '' ) === $id ) {
					if ( 'delete' === $op ) {
						continue;
					}
					if ( '' !== $name ) {
						$it['name'] = $name;
					}
				}
				$out[] = $it;
			}
			$lib[ $kind ] = $out;
		}
		if ( 'list' !== $op ) {
			update_option( 'songpress_art_lib', $lib, false );
		}
		wp_send_json_success( array( 'el' => $lib['el'], 'tpl' => $lib['tpl'], 'logo' => $lib['logo'] ) );
	}

	/** Rename a project from the list on the left. */
	public static function ajax_rename() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can use the Art studio.', 'songpress' ) ), 403 );
		}
		global $wpdb;
		$id   = absint( $_POST['id'] ?? 0 );
		$name = mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 191 );
		if ( ! $id || '' === $name || ! self::get( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not rename that.', 'songpress' ) ), 400 );
		}
		$wpdb->update( self::t(), array( 'name' => $name ), array( 'id' => $id ) );
		wp_send_json_success( array( 'name' => $name ) );
	}

	/** What the studio needs to know about a serial: its serial written in full, its title and its band. */
	public static function ajax_lookup() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can use the Art studio.', 'songpress' ) ), 403 );
		}
		global $wpdb;
		$ser = Songpress_Journal::serial_in( sanitize_text_field( wp_unslash( $_POST['serial'] ?? '' ) ) );
		$row = '' === $ser ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT serial, title, artist FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE serial = %s', $ser ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'No work has that serial.', 'songpress' ) ), 404 );
		}
		wp_send_json_success( array( 'serial' => $row->serial, 'title' => $row->title, 'band' => (string) $row->artist ) );
	}

	/** A small picture of each project, kept for the list on the left. */
	private static function thumbs() {
		$t = get_option( 'songpress_art_thumbs', array() );
		return is_array( $t ) ? $t : array();
	}

	public static function thumb_for( $id ) {
		$t = self::thumbs();
		return isset( $t[ (int) $id ] ) ? (string) $t[ (int) $id ] : '';
	}

	private static function save_thumb( $id, $data ) {
		if ( ! is_string( $data ) || ! preg_match( '#^data:image/jpeg;base64,[A-Za-z0-9+/=]+$#', $data ) || strlen( $data ) > 40000 ) {
			return;
		}
		$t          = self::thumbs();
		$t[ (int) $id ] = $data;
		update_option( 'songpress_art_thumbs', $t, false );
	}

	/* ---------- AI pictures (free services that put no brand on the picture) ---------- */

	const TOGETHER = 'https://api.together.ai/v1/images/generations';
	const OPENAI   = 'https://api.openai.com/v1/images/generations';
	const GEMINI   = 'https://generativelanguage.googleapis.com/v1beta/models/';
	const HORDE    = 'https://aihorde.net/api/v2/generate/';
	const HORDEKEY = '0000000000'; // The AI Horde's public "anonymous" key.

	/** The picture services, as shown in Settings. */
	const PROVIDERS = array(
		'togetherdev' => 'Together AI, FLUX.2 dev (about 1.5 cents a picture)',
		'together'    => 'Together AI, Juggernaut Lightning Flux (about 0.2 cents a picture)',
		'openai'      => 'OpenAI GPT Image (about 1 cent a picture)',
		'gemini'      => 'Google Nano Banana 3, Gemini image (about 3.7 cents a picture)',
		'horde'       => 'AI Horde (free, no key, can queue)',
	);

	public static function provider() {
		$p = (string) get_option( 'songpress_art_provider', 'togetherdev' );
		return isset( self::PROVIDERS[ $p ] ) ? $p : 'togetherdev';
	}

	public static function ajax_prov() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can do this.', 'songpress' ) ), 403 );
		}
		$p = sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) );
		if ( ! isset( self::PROVIDERS[ $p ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown service.', 'songpress' ) ), 400 );
		}
		update_option( 'songpress_art_provider', $p, false );
		wp_send_json_success( array( 'provider' => $p ) );
	}

	/** The Settings section: which service makes the pictures, and the keys for the ones that need one. */
	public static function settings_box() {
		if ( ! Songpress_Caps::can( 'art' ) ) {
			return '';
		}
		$cur = self::provider();
		$o   = '<section class="sp-app spa-set" id="spa-set"><h3>' . esc_html__( 'Cover art pictures', 'songpress' ) . '</h3><p class="spe-help">' . esc_html__( 'The Art studio sends your picture description to the service chosen here. Keys are kept on this site and never shown again.', 'songpress' ) . '</p>';
		$o  .= '<label class="spe-field"><span>' . esc_html__( 'Picture service', 'songpress' ) . '</span><select id="spa-sprov">';
		foreach ( self::PROVIDERS as $k => $label ) {
			$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$o .= '</select></label>';
		$fams = array(
			'together' => array( __( 'Together AI key', 'songpress' ), __( 'The third-party sharing switch must be on in your Together organization settings.', 'songpress' ) ),
			'openai'   => array( __( 'OpenAI key', 'songpress' ), '' ),
			'gemini'   => array( __( 'Google Gemini key', 'songpress' ), __( 'For Nano Banana. Make one in Google AI Studio, and turn on billing there to make pictures.', 'songpress' ) ),
		);
		foreach ( $fams as $f => $info ) {
			$o .= '<div class="spa-sfam" data-fam="' . esc_attr( $f ) . '"><label class="spe-field"><span>' . esc_html( $info[0] ) . '</span><input type="password" autocomplete="off" placeholder="' . esc_attr__( 'Paste key', 'songpress' ) . '"></label><button type="button" class="spe-btn" data-act="save">' . esc_html__( 'Save key', 'songpress' ) . '</button><button type="button" class="spe-btn danger" data-act="clear">' . esc_html__( 'Remove key', 'songpress' ) . '</button>' . ( '' !== $info[1] ? '<p class="spe-help spa-sdesc">' . esc_html( $info[1] ) . '</p>' : '' ) . '<p class="spe-help spa-shint">' . esc_html( self::key_hint( $f ) ) . '</p></div>';
		}
		$o .= '<p class="spe-help" id="spa-smsg" role="status"></p></section>';
		$js = "(function(){var box=document.getElementById('spa-set');if(!box)return;var N=" . wp_json_encode( wp_create_nonce( 'songpress_art' ) ) . ",A=" . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ",m=document.getElementById('spa-smsg');"
			. "function post(a,d){var f=new FormData();f.append('action',a);f.append('nonce',N);for(var k in d)f.append(k,d[k]);return fetch(A,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()})}"
			. "function famOf(v){return v==='openai'?'openai':(v==='gemini'?'gemini':(/^together/.test(v)?'together':''))}function showFam(){var f=famOf(document.getElementById('spa-sprov').value);box.querySelectorAll('.spa-sfam').forEach(function(w){w.hidden=w.getAttribute('data-fam')!==f})}showFam();document.getElementById('spa-sprov').onchange=function(){showFam();post('songpress_art_prov',{provider:this.value}).then(function(j){m.textContent=j.success?'Saved.':((j.data&&j.data.message)||'Could not save')})};"
			. "box.querySelectorAll('.spa-sfam').forEach(function(w){var fam=w.getAttribute('data-fam'),inp=w.querySelector('input'),h=w.querySelector('.spa-shint');w.addEventListener('click',function(e){var b=e.target.closest('button');if(!b)return;var clear=b.getAttribute('data-act')==='clear',v=inp.value.trim();if(!clear&&!v){m.textContent='Paste the key first.';return}"
			. "post('songpress_art_key',{key:clear?'':v,fam:fam}).then(function(j){if(j.success){inp.value='';h.textContent=j.data.hint||'';m.textContent=clear?'Key removed.':'Key saved.'}else m.textContent=(j.data&&j.data.message)||'Could not save the key'})})});})();";
		return $o . '<script>' . $js . '</script>';
	}

	private static function tk_key( $fam = 'openai' ) {
		return trim( (string) get_option( self::key_option( $fam ), '' ) );
	}

	/** The option that holds a service's key. */
	private static function key_option( $fam ) {
		return 'together' === $fam ? 'songpress_together_key' : ( 'gemini' === $fam ? 'songpress_gemini_key' : 'songpress_openai_key' );
	}

	public static function ajax_key() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can do this.', 'songpress' ) ), 403 );
		}
		$fam = sanitize_key( wp_unslash( $_POST['fam'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$fam = in_array( $fam, array( 'together', 'gemini' ), true ) ? $fam : 'openai';
		$opt = self::key_option( $fam );
		$raw = trim( (string) wp_unslash( $_POST['key'] ?? '' ) ); // phpcs:ignore
		$k   = preg_replace( '/[^A-Za-z0-9_\-.]/', '', $raw );
		if ( $k !== $raw ) {
			wp_send_json_error( array( 'message' => __( 'That key has spaces or odd characters in it. Copy it again from the service, with nothing before or after it.', 'songpress' ) ), 400 );
		}
		if ( '' === $k ) {
			delete_option( $opt );
		} else {
			update_option( $opt, $k, false );
		}
		wp_send_json_success( array( 'has' => '' !== $k, 'hint' => self::key_hint( $fam ) ) );
	}

	/** Enough of the saved key to compare with the one on OpenAI's site, never the whole thing. */
	private static function key_hint( $fam = 'openai' ) {
		$k = self::tk_key( $fam );
		return '' === $k ? '' : sprintf( /* translators: 1: first characters, 2: last characters, 3: length */ __( 'Saved key: %1$s…%2$s (%3$d characters)', 'songpress' ), substr( $k, 0, 4 ), substr( $k, -4 ), strlen( $k ) );
	}

	/** Picture models draw what a prompt names, even after "no": a prompt that says "no text" gets text. So take those phrases out, and say what is wanted instead. */
	public static function positive( $prompt ) {
		$re   = '/\b(?:with\s*out|without|no|zero|avoid|exclude|minus|never\s+(?:any|use))\s+(?:any\s+|visible\s+|written\s+)?(?:text|texts|words?|letters?|lettering|typography|type|captions?|titles?|writing|watermarks?|logos?|signatures?|labels?|numbers?)\b[,.;]?|\b(?:text|word|letter)[- ]?free\b[,.;]?|\btextless\b[,.;]?/i';
		$out  = trim( preg_replace( '/\s{2,}/', ' ', preg_replace( $re, '', (string) $prompt ) ), " ,.;\t\n" );
		return '' === $out ? trim( (string) $prompt ) : $out;
	}

	private static function prompt_in() {
		$prompt = self::positive( mb_substr( sanitize_textarea_field( wp_unslash( $_POST['prompt'] ?? '' ) ), 0, 500 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === trim( $prompt ) ) {
			wp_send_json_error( array( 'message' => __( 'Describe the picture first.', 'songpress' ) ), 400 );
		}
		if ( ! empty( $_POST['cover'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$prompt .= ', square album cover artwork, a purely pictorial scene, clean artwork filling the whole square';
		}
		return $prompt;
	}

	/** Put downloaded picture files into the Media Library and answer with their addresses. */
	private static function keep_files( $tmps ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$urls = array();
		$err  = '';
		foreach ( (array) $tmps as $i => $tmp ) {
			$info = @getimagesize( $tmp ); // phpcs:ignore
			if ( ! $info || 0 !== strpos( (string) $info['mime'], 'image/' ) ) {
				@unlink( $tmp ); // phpcs:ignore
				continue;
			}
			$ext = 'image/png' === $info['mime'] ? 'png' : ( 'image/webp' === $info['mime'] ? 'webp' : 'jpg' );
			$att = media_handle_sideload( array( 'name' => 'songpress-ai-' . gmdate( 'Ymd-His' ) . '-' . ( (int) $i + 1 ) . '.' . $ext, 'tmp_name' => $tmp ), 0 );
			if ( is_wp_error( $att ) ) {
				$err = $att->get_error_message();
				@unlink( $tmp ); // phpcs:ignore
				continue;
			}
			$ask = sanitize_textarea_field( wp_unslash( $_POST['prompt'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( '' !== $ask ) {
				update_post_meta( $att, '_songpress_ai_prompt', mb_substr( $ask, 0, 500 ) );
			}
			$urls[] = (string) wp_get_attachment_url( $att );
		}
		if ( ! $urls ) {
			wp_send_json_error( array( 'message' => '' !== $err ? $err : __( 'No picture came back. Try again.', 'songpress' ) ), 502 );
		}
		wp_send_json_success( array( 'images' => $urls ) );
	}

	/** Pictures made here before, newest first, 24 at a time. They live in the Media Library as songpress-ai-*. */
	public static function ajax_history() {
		self::guard();
		$page = max( 1, (int) ( $_POST['page'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$q    = new WP_Query( array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => 24,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
			'meta_query'     => array( array( 'key' => '_wp_attached_file', 'value' => 'songpress-ai-', 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		$out = array();
		foreach ( $q->posts as $a ) {
			$full  = (string) wp_get_attachment_url( $a->ID );
			$thumb = wp_get_attachment_image_url( $a->ID, 'medium' );
			$out[] = array( 'u' => $full, 't' => $thumb ? (string) $thumb : $full, 'p' => (string) get_post_meta( $a->ID, '_songpress_ai_prompt', true ), 'd' => mysql2date( get_option( 'date_format' ), $a->post_date ) );
		}
		wp_send_json_success( array( 'items' => $out, 'more' => $page < (int) $q->max_num_pages ) );
	}

	private static function guard() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) || ! Songpress_Caps::can( 'upload' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only Managers can use the Art studio.', 'songpress' ) ), 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 150 ); // phpcs:ignore
		}
	}

	private static function together_run( $prompt, $dev ) {
		$key = self::tk_key( 'together' );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Add your Together AI key first.', 'songpress' ), 'need_key' => true ), 400 );
		}
		$model = $dev ? 'black-forest-labs/FLUX.2-dev' : 'Rundiffusion/Juggernaut-Lightning-Flux';
		$ask   = function ( $n ) use ( $key, $model, $prompt, $dev ) {
			$body = array( 'model' => $model, 'prompt' => $prompt, 'width' => 1024, 'height' => 1024, 'n' => $n, 'response_format' => 'url' );
			if ( $dev ) {
				$body['steps'] = 20;
			}
			return wp_remote_post( self::TOGETHER, array( 'timeout' => 120, 'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		};
		$r = $ask( 3 );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 502 );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( $code >= 300 && ! in_array( $code, array( 401, 402, 403, 429 ), true ) ) {
			// Some models take only one picture per request: ask three times instead.
			$all = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$r1 = $ask( 1 );
				$j1 = is_wp_error( $r1 ) ? null : json_decode( wp_remote_retrieve_body( $r1 ), true );
				if ( is_array( $j1 ) && ! empty( $j1['data'] ) && is_array( $j1['data'] ) ) {
					$all = array_merge( $all, $j1['data'] );
					$code = 200;
				} elseif ( ! $all ) {
					$j    = $j1;
					$code = is_wp_error( $r1 ) ? 502 : (int) wp_remote_retrieve_response_code( $r1 );
					break;
				}
			}
			if ( $all ) {
				$j = array( 'data' => $all );
			}
		}
		if ( 401 === $code || 403 === $code ) {
			$tm = is_array( $j ) ? (string) ( $j['error']['message'] ?? $j['error'] ?? '' ) : '';
			wp_send_json_error( array( 'message' => ( 401 === $code ? __( 'Together AI did not accept the key.', 'songpress' ) . ' ' : '' ) . ( '' !== $tm ? $tm : sprintf( /* translators: %d: HTTP status */ __( 'Together AI refused the request (%d).', 'songpress' ), $code ) ) ), 403 );
		}
		if ( 402 === $code || 429 === $code ) {
			wp_send_json_error( array( 'message' => 402 === $code ? __( 'Your Together AI credit is used up. Add a few dollars on their site.', 'songpress' ) : __( 'Together AI says too many requests. Wait a moment and press again.', 'songpress' ) ), 429 );
		}
		if ( $code >= 300 || empty( $j['data'] ) || ! is_array( $j['data'] ) ) {
			$m = is_array( $j ) ? (string) ( $j['error']['message'] ?? $j['error'] ?? '' ) : '';
			wp_send_json_error( array( 'message' => '' !== $m ? $m : sprintf( /* translators: %d: HTTP status */ __( 'No picture came back (Together AI answered %d). Try again.', 'songpress' ), $code ) ), 502 );
		}
		$tmps = array();
		foreach ( $j['data'] as $d ) {
			if ( ! empty( $d['url'] ) && 0 === strpos( (string) $d['url'], 'https://' ) ) {
				$t = download_url( (string) $d['url'], 60 );
				if ( ! is_wp_error( $t ) ) {
					$tmps[] = $t;
				}
			} elseif ( ! empty( $d['b64_json'] ) ) {
				$bin = base64_decode( (string) $d['b64_json'], true ); // phpcs:ignore
				$t   = wp_tempnam( 'songpress-ai.png' );
				if ( false !== $bin && $t && false !== file_put_contents( $t, $bin ) ) { // phpcs:ignore
					$tmps[] = $t;
				}
			}
		}
		self::keep_files( $tmps );
	}

	/**
	 * Google Nano Banana 3 (Gemini image): three square pictures, one request each, with the site's own key.
	 * Thinking cannot be switched off and is billed, so it is asked for at its lowest level. The three requests share
	 * one time limit, so a slow answer never costs the pictures that are already made.
	 */
	private static function gemini_run( $prompt ) {
		$key = self::tk_key( 'gemini' );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Add your Google Gemini key first.', 'songpress' ), 'need_key' => true ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$model = apply_filters( 'songpress_art_gemini_model', 'gemini-nano-banana-3' );
		$body  = wp_json_encode( array( 'contents' => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ), 'generationConfig' => array( 'responseModalities' => array( 'IMAGE' ), 'imageConfig' => array( 'aspectRatio' => '1:1', 'imageSize' => '1K' ), 'thinkingConfig' => array( 'thinkingLevel' => 'MINIMAL' ) ) ) );
		$end   = time() + (int) apply_filters( 'songpress_art_gemini_seconds', 120 );
		$tmps  = array();
		$msg   = '';
		$code  = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$left = $end - time();
			if ( $i && $left < 20 ) {
				break; // too little time for another one
			}
			$r = wp_remote_post( apply_filters( 'songpress_art_gemini_base', self::GEMINI ) . rawurlencode( $model ) . ':generateContent', array( 'timeout' => $left, 'headers' => array( 'x-goog-api-key' => $key, 'Content-Type' => 'application/json' ), 'body' => $body ) );
			if ( is_wp_error( $r ) ) {
				$msg = $r->get_error_message();
				$code = 502;
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $r );
			$j    = json_decode( wp_remote_retrieve_body( $r ), true );
			if ( $code >= 400 ) {
				$msg = is_array( $j ) ? (string) ( $j['error']['message'] ?? '' ) : '';
				break;
			}
			$found = false;
			foreach ( (array) ( $j['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
				if ( ! empty( $part['thought'] ) ) {
					continue; // a draft made while thinking, not the finished picture
				}
				$b64 = $part['inlineData']['data'] ?? ( $part['inline_data']['data'] ?? '' );
				if ( '' !== $b64 ) {
					$bin = base64_decode( (string) $b64, true ); // phpcs:ignore
					$t   = wp_tempnam( 'songpress-ai.png' );
					if ( false !== $bin && $t && false !== file_put_contents( $t, $bin ) ) { // phpcs:ignore
						$tmps[] = $t;
						$found  = true;
					}
					break;
				}
			}
			if ( ! $found ) {
				$msg = $msg ? $msg : (string) ( $j['promptFeedback']['blockReason'] ?? '' );
			}
		}
		if ( ! $tmps ) {
			wp_send_json_error( array( 'message' => ( in_array( $code, array( 400, 401, 403 ), true ) && false !== stripos( $msg, 'key' ) ? __( 'Google did not accept the key.', 'songpress' ) . ' ' : '' ) . ( '' !== $msg ? $msg : sprintf( /* translators: %d: HTTP status */ __( 'No picture came back (Google answered %d). Try again.', 'songpress' ), $code ) ) ), $code >= 400 ? $code : 502 );
		}
		self::keep_files( $tmps );
	}

	/** Three versions per press from OpenAI GPT Image, Together AI or Google Nano Banana, each with the site's own key. */
	public static function ajax_generate() {
		self::guard();
		$prompt = self::prompt_in();
		$prov   = sanitize_key( wp_unslash( $_POST['provider'] ?? 'openai' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 === strpos( $prov, 'together' ) ) {
			self::together_run( $prompt, 'togetherdev' === $prov );
		}
		if ( 'gemini' === $prov ) {
			self::gemini_run( $prompt );
		}
		$key    = self::tk_key( 'openai' );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Add your OpenAI key first.', 'songpress' ), 'need_key' => true ), 400 );
		}
		$model = apply_filters( 'songpress_art_openai_model', 'gpt-image-2.5-flare' );
		$ask   = function ( $n ) use ( $key, $model, $prompt ) {
			return wp_remote_post( self::OPENAI, array( 'timeout' => 150, 'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'model' => $model, 'prompt' => $prompt, 'size' => '1024x1024', 'quality' => 'low', 'n' => $n ) ) ) );
		};
		$r = $ask( 3 );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 502 );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( $code >= 400 && $code < 500 && ! in_array( $code, array( 401, 403, 429 ), true ) ) {
			// Maybe this model takes one picture per request: ask three times instead.
			$all = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$r1 = $ask( 1 );
				$j1 = is_wp_error( $r1 ) ? null : json_decode( wp_remote_retrieve_body( $r1 ), true );
				if ( is_array( $j1 ) && ! empty( $j1['data'] ) && is_array( $j1['data'] ) ) {
					$all  = array_merge( $all, $j1['data'] );
					$code = 200;
				} elseif ( ! $all ) {
					$j    = $j1 ? $j1 : $j;
					$code = is_wp_error( $r1 ) ? 502 : (int) wp_remote_retrieve_response_code( $r1 );
					break;
				}
			}
			if ( $all ) {
				$j = array( 'data' => $all );
			}
		}
		if ( $code >= 300 || empty( $j['data'] ) || ! is_array( $j['data'] ) ) {
			$m = is_array( $j ) ? (string) ( $j['error']['message'] ?? $j['error'] ?? '' ) : '';
			wp_send_json_error( array( 'message' => ( 401 === $code ? __( 'OpenAI did not accept the key.', 'songpress' ) . ' ' : '' ) . ( '' !== $m ? $m : sprintf( /* translators: %d: HTTP status */ __( 'No picture came back (OpenAI answered %d). Try again.', 'songpress' ), $code ) ) ), $code >= 400 ? $code : 502 );
		}
		$tmps = array();
		foreach ( $j['data'] as $d ) {
			if ( ! empty( $d['b64_json'] ) ) {
				$bin = base64_decode( (string) $d['b64_json'], true ); // phpcs:ignore
				$t   = wp_tempnam( 'songpress-ai.png' );
				if ( false !== $bin && $t && false !== file_put_contents( $t, $bin ) ) { // phpcs:ignore
					$tmps[] = $t;
				}
			} elseif ( ! empty( $d['url'] ) && 0 === strpos( (string) $d['url'], 'https://' ) ) {
				$t = download_url( (string) $d['url'], 60 );
				if ( ! is_wp_error( $t ) ) {
					$tmps[] = $t;
				}
			}
		}
		self::keep_files( $tmps );
	}

	/** AI Horde (no key, volunteer GPUs): start a job, then check until it is ready. */
	public static function ajax_horde() {
		self::guard();
		$hdr = array( 'apikey' => self::HORDEKEY, 'Client-Agent' => 'songpress:' . SONGPRESS_VERSION . ':wordpress', 'Content-Type' => 'application/json' );
		$job = sanitize_text_field( wp_unslash( $_POST['job'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $job ) {
			$r = wp_remote_post( self::HORDE . 'async', array( 'timeout' => 30, 'headers' => $hdr, 'body' => wp_json_encode( array( 'prompt' => self::prompt_in() . ( ! empty( $_POST['cover'] ) ? ' ### text, letters, words, writing, typography, watermark, signature, logo, caption' : '' ), // phpcs:ignore WordPress.Security.NonceVerification
 'params' => array( 'width' => 512, 'height' => 512, 'steps' => 25, 'n' => 3, 'sampler_name' => 'k_euler_a', 'cfg_scale' => 7 ), 'nsfw' => false, 'r2' => true, 'shared' => false ) ) ) );
			$j = is_wp_error( $r ) ? array() : json_decode( wp_remote_retrieve_body( $r ), true );
			if ( empty( $j['id'] ) ) {
				$m = is_array( $j ) && ! empty( $j['message'] ) ? (string) $j['message'] : ( is_wp_error( $r ) ? $r->get_error_message() : __( 'The AI Horde did not accept the request.', 'songpress' ) );
				wp_send_json_error( array( 'message' => $m ), 502 );
			}
			wp_send_json_success( array( 'job' => preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $j['id'] ) ) );
		}
		$job = preg_replace( '/[^A-Za-z0-9\-]/', '', $job );
		$r   = wp_remote_get( self::HORDE . 'status/' . $job, array( 'timeout' => 30, 'headers' => $hdr ) );
		$j   = is_wp_error( $r ) ? array() : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not reach the AI Horde.', 'songpress' ) ), 502 );
		}
		if ( ! empty( $j['faulted'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The AI Horde could not make that picture. Try again.', 'songpress' ) ), 502 );
		}
		if ( ! empty( $j['done'] ) && ! empty( $j['generations'] ) && is_array( $j['generations'] ) ) {
			$tmps = array();
			foreach ( $j['generations'] as $g ) {
				$u = (string) ( $g['img'] ?? '' );
				if ( 0 !== strpos( $u, 'https://' ) ) {
					continue;
				}
				$t = download_url( $u, 60 );
				if ( ! is_wp_error( $t ) ) {
					$tmps[] = $t;
				}
			}
			self::keep_files( $tmps );
		}
		wp_send_json_success( array( 'wait' => (int) ( $j['wait_time'] ?? 0 ), 'queue' => (int) ( $j['queue_position'] ?? 0 ) ) );
	}

	/** Bring a chosen picture into the Media Library and return its address. */
	public static function ajax_claim() {
		check_ajax_referer( 'songpress_art', 'nonce' );
		if ( ! Songpress_Caps::can( 'art' ) || ! Songpress_Caps::can( 'upload' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'songpress' ) ), 403 );
		}
		$src = (string) wp_unslash( $_POST['src'] ?? '' );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$tmp = '';
		if ( preg_match( '#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $src, $m ) ) {
			$bin = base64_decode( $m[1], true ); // phpcs:ignore
			$tmp = wp_tempnam( 'songpress.png' );
			if ( false === $bin || ! $tmp || false === file_put_contents( $tmp, $bin ) ) { // phpcs:ignore
				wp_send_json_error( array( 'message' => __( 'The picture could not be read.', 'songpress' ) ), 400 );
			}
		} else {
			$allowed = (array) get_transient( 'songpress_xai_' . get_current_user_id() );
			if ( 0 !== strpos( $src, 'https://' ) || ! in_array( md5( $src ), $allowed, true ) ) {
				wp_send_json_error( array( 'message' => __( 'That picture is no longer available. Generate again.', 'songpress' ) ), 400 );
			}
			$tmp = download_url( $src, 60 );
			if ( is_wp_error( $tmp ) ) {
				wp_send_json_error( array( 'message' => $tmp->get_error_message() ), 502 );
			}
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore
		if ( ! $info || 0 !== strpos( (string) $info['mime'], 'image/' ) ) {
			@unlink( $tmp ); // phpcs:ignore
			wp_send_json_error( array( 'message' => __( 'The picture could not be read.', 'songpress' ) ), 415 );
		}
		$ext = 'image/jpeg' === $info['mime'] ? 'jpg' : ( 'image/webp' === $info['mime'] ? 'webp' : 'png' );
		$att = media_handle_sideload( array( 'name' => 'songpress-ai-' . gmdate( 'Ymd-His' ) . '.' . $ext, 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $att ) ) {
			@unlink( $tmp ); // phpcs:ignore
			wp_send_json_error( array( 'message' => $att->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'url' => (string) wp_get_attachment_url( $att ), 'id' => (int) $att ) );
	}

	public static function handle_delete() {
		check_admin_referer( 'songpress_art_delete' );
		if ( ! Songpress_Caps::can( 'art' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		global $wpdb;
		$wpdb->delete( self::t(), array( 'id' => absint( $_POST['art_id'] ?? 0 ) ) );
		$ret = isset( $_POST['sp_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['sp_return'] ) ), '' ) : '';
		wp_safe_redirect( add_query_arg( array( 'sp_page' => 'art', 'a_ok' => rawurlencode( __( 'Project removed.', 'songpress' ) ) ), '' !== $ret ? $ret : Songpress_Editor::list_url() ) );
		exit;
	}

	/* ---------- screens ---------- */

	public static function render() {
		if ( ! Songpress_Caps::can( 'art' ) ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'Only Managers can open this screen.', 'songpress' ) . '</p></div>';
		}
		if ( ! isset( $_GET['art'] ) || 'new' === $_GET['art'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return self::render_editor( 0 );
		}
		return self::render_editor( absint( $_GET['art'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function render_editor( $id ) {
		$p = $id ? self::get( $id ) : null;
		if ( $id && ! $p ) {
			return '<div class="sp-app"><p class="songpress-note">' . esc_html__( 'That art project does not exist.', 'songpress' ) . '</p></div>';
		}
		$serial = '';
		$for    = absint( $_GET['for'] ?? ( $_GET['song'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification -- the work the art is for
		$for    = $for && Songpress_Songs::get( $for ) ? $for : 0;
		$from   = ( ! $p && isset( $_GET['from'] ) ) ? self::get( absint( $_GET['from'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $from && ! empty( $_GET['to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$for = self::song_id( wp_unslash( $_GET['to'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- the new art belongs to the work it is being added to
			$sid = $for;
		} else {
			$sid = $for ? $for : (int) ( $p->song_id ?? ( $from->song_id ?? 0 ) );
		}
		if ( $p && $for && (int) $p->song_id !== $for ) { // a project made for another work: this one gets a copy, so that work keeps its project
			$from = $p;
			$p    = null;
		}
		$copy  = $from && $for && (int) $from->song_id !== $for ? $from : null;
		$whose = $copy ? Songpress_Songs::get( (int) $copy->song_id ) : null;
		if ( $sid && ( $s = Songpress_Songs::get( $sid ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			$serial = $s->serial;
		}
		$src    = $p ? $p : $from;
		$layers = $src ? self::norm_layers( json_decode( (string) $src->layers, true ) ) : array(
			array_merge( self::norm_layer( array( 'type' => 'canvas', 'name' => 'Canvas', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100 ) ), array( 'color' => '#14161a' ) ),
		);
		$cfg  = array(
			'id'     => (int) ( $p ? $p->id : 0 ),
			'name'   => $p ? $p->name : ( $from ? ( ( isset( $s ) && $s && (int) $sid !== (int) $from->song_id && '' !== (string) $s->title ) ? $s->title : sprintf( /* translators: %s: art project name */ __( '%s (new)', 'songpress' ), $from->name ) ) : ( $s->title ?? '' ) ),
			'serial' => $serial,
			'for'    => $for, // the work you came from: 0 when the studio was opened on its own
			'copy'   => $copy ? array( 'name' => $copy->name, 'serial' => $whose ? $whose->serial : '' ) : null,
			'layers' => $layers,
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'songpress_art' ),
			'max'    => (int) wp_max_upload_size(),
			'upload' => wp_create_nonce( 'songpress_upload' ),
			'list'   => add_query_arg( array( 'sp_page' => 'art' ), Songpress_Editor::list_url() ),
			'ai'     => true,
			'prov'   => self::provider(),
			'provs'  => self::PROVIDERS,
			'keys'   => array(
				'openai'   => array( 'has' => '' !== self::tk_key( 'openai' ), 'hint' => self::key_hint( 'openai' ) ),
				'together' => array( 'has' => '' !== self::tk_key( 'together' ), 'hint' => self::key_hint( 'together' ) ),
				'gemini'   => array( 'has' => '' !== self::tk_key( 'gemini' ), 'hint' => self::key_hint( 'gemini' ) ),
			),
			'prompt' => (string) ( $s->art_prompt ?? '' ),
			'logos'  => self::logos(),
		);
		$tr = function ( $t ) {
			return esc_html__( $t, 'songpress' ); // phpcs:ignore WordPress.WP.I18n
		};
		$tool = function ( $k, $label, $svg ) {
			return '<button type="button" data-tool="' . $k . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '"><svg viewBox="0 0 16 16" aria-hidden="true">' . $svg . '</svg></button>';
		};
		$st = 'fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"';
		$o  = '<div class="songpress sp-app sp-editor sp-art"><div class="spa-app" id="spa-app">';
		// left: projects, elements, templates
		$o .= '<aside class="spa-projects"><div class="spa-head"><h3>' . $tr( 'Projects' ) . '</h3><a class="spa-plus" href="' . esc_url( self::url( 'new', $for ) ) . '" title="' . esc_attr__( 'New art', 'songpress' ) . '">+</a></div><ul class="spa-plist" id="spa-plist">';
		foreach ( self::all() as $r ) {
			$th = '' !== (string) $r->preview_url ? (string) $r->preview_url : self::thumb_for( $r->id );
			$o .= '<li data-id="' . (int) $r->id . '" data-song="' . (int) $r->song_id . '" data-serial="' . esc_attr( (string) $r->serial ) . '" data-edit="' . ( (int) $r->song_id ? esc_url( Songpress_Editor::edit_url( (int) $r->song_id ) ) : '' ) . '"' . ( $p && (int) $p->id === (int) $r->id ? ' class="on"' : '' ) . '><a href="' . esc_url( self::url( (int) $r->id, $for ) ) . '"><span class="spa-pt">' . ( '' !== $th ? '<img src="' . esc_url( $th ) . '" alt="" loading="lazy">' : '' ) . '</span><span class="spa-pn">' . esc_html( $r->name ) . ( '' !== (string) $r->serial ? '<small>' . esc_html( $r->serial ) . '</small>' : '' ) . '</span></a></li>';
		}
		$o .= '</ul>';
		$o .= '<div class="spa-head"><h3>' . $tr( 'Elements' ) . '</h3><button type="button" class="spa-plus" id="spa-elsave" title="' . esc_attr__( 'Save the selected layer to reuse on other art', 'songpress' ) . '">+</button></div><div class="spa-els" id="spa-els"></div>';
		$o .= '<div class="spa-head"><h3>' . $tr( 'Band logos' ) . '</h3><label class="spa-plus" title="' . esc_attr__( 'Upload band logos for the art (several at once; you can also drop them on this list)', 'songpress' ) . '">+<input type="file" id="spa-logofile" accept="image/*" multiple hidden></label></div><div class="spa-els spa-logos" id="spa-logos"></div>';
		$o .= '<div class="spa-head"><h3>' . $tr( 'Templates' ) . '</h3><button type="button" class="spa-plus" id="spa-tplsave" title="' . esc_attr__( 'Save the layers on top of the canvas as a template', 'songpress' ) . '">+</button></div><ul class="spa-tpls" id="spa-tpls"></ul></aside>';
		// middle
		$o .= '<div class="spa-mid"><div class="spa-bar"><a class="spe-btn spa-back" id="spa-back" href="' . esc_url( $sid ? Songpress_Editor::edit_url( $sid ) : Songpress_Editor::list_url() ) . '">&larr; ' . $tr( 'Back' ) . '</a><label class="spe-field"><span>' . $tr( 'Name' ) . '</span><input id="spa-name"></label></div>';
		$o .= '<div class="spa-opts" id="spa-opts"><b id="spa-opt-title">' . $tr( 'Move' ) . '</b><span class="spa-hint" id="spa-hint">' . $tr( 'Drag a layer on the square to move it. The corner handle scales it.' ) . '</span><span class="spa-ink" id="spa-ink"><label class="spa-tl">' . $tr( 'Size' ) . '<input type="range" id="spa-bsize" min="1" max="200" value="24"></label><label class="spa-tl">' . $tr( 'Flow' ) . '<input type="range" id="spa-bflow" min="5" max="100" value="100"></label><input type="color" id="spa-bcolor" value="#ffffff" title="' . esc_attr__( 'Colour', 'songpress' ) . '"><input type="color" id="spa-bcolor2" value="#000000" title="' . esc_attr__( 'Second colour (gradient)', 'songpress' ) . '"><label class="spa-tl"><input type="checkbox" id="spa-outline"> ' . $tr( 'Outline only' ) . '</label></span></div>';
		$o .= '<div class="spa-stage"><div class="spa-tools" id="spa-tools">'
			. $tool( 'move', 'Move', '<path d="M8 1.5v13M1.5 8h13M8 1.5L6 3.5M8 1.5l2 2M8 14.5l-2-2M8 14.5l2-2M1.5 8l2-2M1.5 8l2 2M14.5 8l-2-2M14.5 8l-2 2" ' . $st . '/>' )
			. $tool( 'brush', 'Draw', '<path d="M2 14l4-1 8-8-3-3-8 8z" ' . $st . '/>' )
			. $tool( 'eraser', 'Eraser', '<path d="M3 11l5-7 5 4-4 6H6z" ' . $st . '/>' )
			. $tool( 'heal', 'Remove text (heal)', '<path d="M3 13L13 3l1 1L4 14zM9 2v2M8 3h2M12 9v2M11 10h2M3 6v2M2 7h2" ' . $st . '/>' )
			. $tool( 'bucket', 'Fill', '<path d="M3 8l5-5 5 5-5 5zM13 11c1 1.5 1 2.5 0 3" ' . $st . '/>' )
			. $tool( 'gradient', 'Gradient', '<rect x="2.5" y="2.5" width="11" height="11" ' . $st . '/><path d="M2.5 8h11M2.5 5.5h11M2.5 10.5h11" ' . $st . ' opacity=".5"/>' )
			. $tool( 'rect', 'Rectangle', '<rect x="2.5" y="4.5" width="11" height="7" ' . $st . '/>' )
			. $tool( 'ellipse', 'Ellipse', '<ellipse cx="8" cy="8" rx="5.5" ry="4" ' . $st . '/>' )
			. $tool( 'marquee', 'Select', '<rect x="2.5" y="2.5" width="11" height="11" stroke-dasharray="2 2" ' . $st . '/>' )
			. $tool( 'eyedrop', 'Pick colour', '<path d="M10.2 1.8l4 4-1.2 1.2-1-1-5.6 5.6-2.2.4.4-2.2 5.6-5.6-1-1z" ' . $st . '/>' )
			. '<button type="button" id="spa-addtext" title="' . esc_attr__( 'Add text', 'songpress' ) . '" aria-label="' . esc_attr__( 'Add text', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 3h10M8 3v10" ' . $st . '/></svg></button>'
			. '<label class="spa-upl" title="' . esc_attr__( 'Upload a picture', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 12V4M5 7l3-3 3 3M3 13h10" ' . $st . '/></svg><input type="file" id="spa-file" accept="image/*" multiple hidden></label>'
			. '<button type="button" id="spa-aibtn" title="' . esc_attr__( 'Make a picture with AI', 'songpress' ) . '" aria-label="' . esc_attr__( 'Make a picture with AI', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1.5l1 3.2 3.2 1L9 6.8 8 10 7 6.8 3.8 5.7 7 4.7zM12.5 9.5l.6 1.6 1.6.6-1.6.6-.6 1.6-.6-1.6-1.6-.6 1.6-.6z" ' . $st . '/></svg></button>'
			. '<button type="button" id="spa-grid" title="' . esc_attr__( 'Grid', 'songpress' ) . '" aria-label="' . esc_attr__( 'Grid', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 2.5h11v11h-11zM2.5 6.5h11M2.5 10.5h11M6.5 2.5v11M10.5 2.5v11" ' . $st . '/></svg></button>'
			. '<button type="button" id="spa-undo" title="' . esc_attr__( 'Undo', 'songpress' ) . '" aria-label="' . esc_attr__( 'Undo', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M6 4L2.5 7.5 6 11M3 7.5h6.5a3.5 3.5 0 010 7H8" ' . $st . '/></svg></button>'
			. '<button type="button" id="spa-redo" title="' . esc_attr__( 'Redo', 'songpress' ) . '" aria-label="' . esc_attr__( 'Redo', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M10 4l3.5 3.5L10 11M13 7.5H6.5a3.5 3.5 0 000 7H8" ' . $st . '/></svg></button>'
			. '<button type="button" id="spa-flip" title="' . esc_attr__( 'Flip the selected layer', 'songpress' ) . '" aria-label="' . esc_attr__( 'Flip', 'songpress' ) . '"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2v12M5 5L2 8l3 3M11 5l3 3-3 3" ' . $st . '/></svg></button>'
			. '</div><div class="spa-wrap"><div class="spa-square" id="spa-square"><canvas id="spa-canvas" width="1000" height="1000"></canvas><div class="spa-gridov" id="spa-gridov" hidden></div><div class="spa-safeov" id="spa-safeov" hidden></div><div id="spa-sel" hidden><i id="spa-handle"></i></div></div></div></div>';
		$o .= '<p class="spe-help" id="spa-msg"></p>';
		$o .= '<div class="spa-helpers"><button type="button" class="spe-btn" id="spa-addtitle" title="' . esc_attr__( 'Add the work title and band as text layers', 'songpress' ) . '">' . $tr( 'Add title and band' ) . '</button><button type="button" class="spe-btn" id="spa-safe" aria-pressed="false" title="' . esc_attr__( 'Show where platforms crop or round the cover', 'songpress' ) . '">' . $tr( 'Safe area' ) . '</button><button type="button" class="spe-btn" id="spa-small" aria-pressed="false" title="' . esc_attr__( 'See the cover at streaming thumbnail sizes', 'songpress' ) . '">' . $tr( 'Small sizes' ) . '</button><button type="button" class="spe-btn" id="spa-keys" title="' . esc_attr__( 'Keyboard shortcuts', 'songpress' ) . '">?</button><span class="spa-smallprev" id="spa-smallprev" hidden><canvas id="spa-sp64" width="64" height="64"></canvas><canvas id="spa-sp120" width="120" height="120"></canvas><span>64 and 120 px</span></span><span class="spa-keyhelp" id="spa-keyhelp" hidden>' . $tr( 'Undo Ctrl/Cmd+Z. Redo Ctrl/Cmd+Shift+Z. Delete removes the selected layer. Arrow keys nudge it (Shift for more).' ) . '</span></div>';
		$o .= '<div class="spa-apply"><label class="spe-field"><span>' . $tr( 'Serial' ) . '</span><input id="spa-serial" inputmode="numeric" maxlength="12" placeholder="2008-02"></label><label class="spe-field"><span>' . $tr( 'Type' ) . '</span><select id="spa-type"><option value="image/png">PNG</option><option value="image/jpeg">JPEG</option><option value="image/webp">WebP</option></select></label><button type="button" class="spe-save" id="spa-cover">' . $tr( 'Apply to serial' ) . '</button><button type="button" class="spe-btn" id="spa-down">' . $tr( 'Download' ) . '</button><button type="button" class="spe-btn" id="spa-save">' . $tr( 'Save project' ) . '</button>';
		if ( $p ) {
			$o .= '<form method="post" class="spa-del" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'songpress_art_delete', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="songpress_art_delete"><input type="hidden" name="art_id" value="' . (int) $p->id . '"><input type="hidden" name="sp_return" value="' . esc_attr( Songpress_Editor::list_url() ) . '"><button class="spe-btn danger" type="submit">' . $tr( 'Delete project' ) . '</button></form>';
		}
		$o .= '</div></div>';
		// right: layers and the layer's own settings
		$o .= '<aside class="spa-right"><div class="spa-head"><h3>' . $tr( 'Layers' ) . '</h3><span><button type="button" class="spa-plus" id="spa-ladd" title="' . esc_attr__( 'New layer', 'songpress' ) . '">+</button></span></div><div class="spa-addmenu" id="spa-addmenu" hidden><button type="button" class="spe-btn" data-add="text">' . $tr( 'Text' ) . '</button><button type="button" class="spe-btn" data-add="rect">' . $tr( 'Box' ) . '</button><button type="button" class="spe-btn" data-add="ellipse">' . $tr( 'Circle' ) . '</button><button type="button" class="spe-btn" id="spa-newdraw">' . $tr( 'Drawing' ) . '</button></div><ul id="spa-layers" class="spa-layers"></ul><div id="spa-props" class="spa-props"></div></aside>';
		$o .= '</div>';
		// generate window
		$o .= '<div class="spa-ai" id="spa-ai" hidden><div class="spa-head"><h3>' . $tr( 'Generate' ) . ' <small class="spa-ver">v' . esc_html( SONGPRESS_VERSION ) . '</small></h3><button type="button" class="spa-plus" id="spa-aiclose" aria-label="' . esc_attr__( 'Close', 'songpress' ) . '">×</button></div><p class="spe-help">' . $tr( 'Your description is sent to the service you pick below. Press a picture to see it larger; drag one onto the square to put it on the top layer. Every picture is kept in your Media Library.' ) . '</p><p class="spe-help"><b id="spa-provname"></b> &middot; <a href="' . esc_url( add_query_arg( 'sp_page', 'settings', Songpress_Editor::list_url() ) ) . '">' . esc_html__( 'Change service or key in Settings', 'songpress' ) . '</a></p><label class="spe-field"><span>' . esc_html__( 'Describe the picture', 'songpress' ) . '</span><textarea id="spa-prompt" rows="3"></textarea></label><label class="spe-check"><input type="checkbox" id="spa-aicover" checked> ' . esc_html__( 'Album cover (square, no lettering)', 'songpress' ) . '</label> <button type="button" class="spe-save" id="spa-aigo">' . esc_html__( 'Make three', 'songpress' ) . '</button><p class="spe-help" id="spa-aimsg"></p><div class="spa-aigrid" id="spa-aigrid"></div><div class="spa-head spa-aih"><h3>' . $tr( 'Earlier pictures' ) . '</h3><button type="button" class="spe-btn" id="spa-aihbtn">' . esc_html__( 'Show', 'songpress' ) . '</button></div><div class="spa-aigrid" id="spa-aihgrid" hidden></div><button type="button" class="spe-btn" id="spa-aihmore" hidden>' . esc_html__( 'Show more', 'songpress' ) . '</button><p class="spe-help" id="spa-aihmsg"></p></div><div class="spa-prev" id="spa-prev" hidden><div class="spa-prevbox"><img id="spa-previmg" alt=""><div class="spa-prevbtns"><button type="button" class="spe-save" id="spa-prevtop">' . esc_html__( 'Add to top layer', 'songpress' ) . '</button><button type="button" class="spe-btn" id="spa-prevback">' . esc_html__( 'Use as background', 'songpress' ) . '</button><button type="button" class="spe-btn" id="spa-prevx">' . esc_html__( 'Close', 'songpress' ) . '</button></div></div></div>';
		$o .= '<script type="application/json" id="spa-cfg">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script><script src="' . esc_url( SONGPRESS_URL . 'assets/art.js?v=' . SONGPRESS_VERSION ) . '"></script></div>';
		return $o;
	}

}
