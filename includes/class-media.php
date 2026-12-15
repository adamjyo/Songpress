<?php
defined( 'ABSPATH' ) || exit;

/**
 * All cover art and audio live in the WordPress Media Library. A song stores the attachment id (art_id, audio_id),
 * so renaming or moving the file in the library never breaks it. The old URL columns are kept only as a fallback,
 * for links that could not be matched to a library item.
 */
class Songpress_Media {
	/** Library item id for a URL, or 0 when the URL is not in this site's Media Library. */
	public static function id_from_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return 0;
		}
		$id = (int) attachment_url_to_postid( $url );
		if ( ! $id ) {
			// A resized copy such as photo-300x300.jpg is not found directly: try the original name.
			$full = preg_replace( '/-\d+x\d+(\.[A-Za-z0-9]+)$/', '$1', $url );
			$id   = $full !== $url ? (int) attachment_url_to_postid( $full ) : 0;
		}
		return $id;
	}

	public static function art_url( $s, $size = 'medium' ) {
		if ( self::is_rollup( $s ) ) {
			return ''; // an original work whose release information was removed has no release, so no cover: the faded logo shows
		}
		$u = self::own_art( $s, $size );
		if ( '' === $u && ! empty( $s->id ) ) {
			$u = self::fallback_art( $s, $size );
		}
		return $u;
	}

	/** The cover set on this very work: its Media Library picture, or the link it carries. */
	private static function own_art( $s, $size ) {
		if ( ! empty( $s->art_id ) ) {
			$u = (string) wp_get_attachment_image_url( (int) $s->art_id, $size );
			if ( '' === $u ) {
				$u = (string) wp_get_attachment_url( (int) $s->art_id ); // a picture with no smaller sizes made
			}
			if ( '' !== $u ) {
				return $u;
			}
		}
		return (string) ( $s->art_url ?? '' );
	}

	/** An original work (NNNN) whose release information was removed: no cover, and its income is the total of its versions. */
	public static function is_rollup( $s ) {
		return $s && ! empty( $s->rollup ) && 0 === (int) ( $s->version_no ?? 0 );
	}

	/** Drop what was read ahead for this request (after covers move between works). */
	public static function forget() {
		self::$fam_art = null;
		self::$studio  = null;
	}

	/** Per request: the newest Art studio picture made for each work, and a cover from each family. */
	private static $fam_art = null;
	private static $studio  = null;

	/**
	 * A work with no cover of its own still shows one that is in SongPress for it: a picture made for it in the Art studio,
	 * or else the cover of the original work or another version of the same song. Nothing is saved; set a cover to change it.
	 */
	private static function fallback_art( $s, $size ) {
		return self::borrowed_art( $s, $size )['url'];
	}

	/**
	 * The cover a work shows when it has none of its own, and where it comes from: 'studio' (an Art studio picture made for it)
	 * or the serial of the work it borrows from. url is '' when there is none. For the editor, which says so beside the picture.
	 */
	public static function borrowed_art( $s, $size = 'medium' ) {
		global $wpdb;
		$none = array( 'url' => '', 'from' => '' );
		if ( ! $s || empty( $s->id ) || self::is_rollup( $s ) ) {
			return $none;
		}
		if ( null === self::$studio ) {
			self::$studio  = array();
			self::$fam_art = array();
			$at = Songpress_Install::table( 'art' );
			if ( $at === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $at ) ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT song_id, preview_id, preview_url FROM {$at} WHERE song_id > 0 AND (preview_id > 0 OR preview_url <> '') ORDER BY updated_at ASC, id ASC" ) as $r ) { // phpcs:ignore WordPress.DB
					self::$studio[ (int) $r->song_id ] = $r; // newest last, so it wins
				}
			}
			foreach ( (array) $wpdb->get_results( 'SELECT id, family_id, version_no, serial, art_id, art_url FROM ' . Songpress_Install::table( 'songs' ) . " WHERE (art_id > 0 OR art_url <> '') ORDER BY version_no ASC, id ASC" ) as $r ) { // phpcs:ignore WordPress.DB
				if ( (int) $r->family_id && ! isset( self::$fam_art[ (int) $r->family_id ] ) ) {
					self::$fam_art[ (int) $r->family_id ] = $r; // the original first, then the oldest version
				}
			}
		}
		$p = self::$studio[ (int) $s->id ] ?? null;
		if ( $p ) {
			$u = $p->preview_id ? (string) wp_get_attachment_image_url( (int) $p->preview_id, $size ) : '';
			if ( '' !== ( '' !== $u ? $u : (string) $p->preview_url ) ) {
				return array( 'url' => '' !== $u ? $u : (string) $p->preview_url, 'from' => 'studio' );
			}
		}
		$fam = (int) ( $s->family_id ?? 0 );
		if ( $fam && isset( self::$fam_art[ $fam ] ) && (int) self::$fam_art[ $fam ]->id !== (int) $s->id ) {
			$from = self::$fam_art[ $fam ];
			$u    = self::own_art( $from, $size );
			if ( '' !== $u ) {
				return array( 'url' => $u, 'from' => (string) $from->serial );
			}
		}
		return $none;
	}

	public static function audio_url( $s ) {
		if ( ! empty( $s->audio_id ) ) {
			$u = (string) wp_get_attachment_url( (int) $s->audio_id );
			if ( '' !== $u ) {
				return $u;
			}
		}
		return (string) $s->audio_url;
	}

	/**
	 * Delete an audio file from the Media Library when nothing uses it any more: no work (any version, by id or by link),
	 * no session take or chat, no profile, logo or page. Only audio files are ever deleted here. True when it was deleted.
	 */
	public static function delete_if_unused( $att_id ) {
		global $wpdb;
		$att_id = (int) $att_id;
		$post   = $att_id > 0 && function_exists( 'get_post' ) ? get_post( $att_id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || 0 !== strpos( (string) $post->post_mime_type, 'audio/' ) ) {
			return false;
		}
		$url   = (string) wp_get_attachment_url( $att_id );
		$songs = Songpress_Install::table( 'songs' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$songs} WHERE audio_id = %d OR art_id = %d OR ( %s <> '' AND audio_url = %s )", $att_id, $att_id, $url, $url ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		$takes = Songpress_Install::table( 'session_takes' );
		$chat  = Songpress_Install::table( 'session_chat' );
		foreach ( array( array( $takes, "attachment_id = %d OR ( %s <> '' AND url = %s )", array( $att_id, $url, $url ) ), array( $chat, "%s <> '' AND audio_url = %s", array( $url, $url ) ) ) as $q ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $q[0] ) ) === $q[0] && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$q[0]} WHERE {$q[1]}", $q[2] ) ) ) { // phpcs:ignore WordPress.DB
				return false;
			}
		}
		$prof  = Songpress_Install::table( 'profiles' );
		$sheet = (array) get_option( 'songpress_sheet', array() );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$prof} WHERE photo_id = %d", $att_id ) ) // phpcs:ignore WordPress.DB
			|| in_array( $att_id, array( (int) ( $sheet['logo_id'] ?? 0 ), (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) ), true )
			|| ( class_exists( 'Songpress_Library' ) && Songpress_Library::named_in_pages( (string) get_attached_file( $att_id ) ) ) ) {
			return false;
		}
		return (bool) wp_delete_attachment( $att_id, true );
	}

	/** Which field a file belongs in, from its type: images are cover art, audio is the audio file. Anything else is refused. */
	public static function field_for_mime( $mime ) {
		$mime = strtolower( (string) $mime );
		if ( 0 === strpos( $mime, 'image/' ) && 'image/svg+xml' !== $mime ) {
			return 'art';
		}
		if ( 0 === strpos( $mime, 'audio/' ) ) {
			return 'audio';
		}
		return '';
	}

	/** WordPress would save the picture embedded in an audio file as a second Media Library item. Leave it out: only the audio and its name are kept. Pure. */
	public static function drop_embedded_art( $metadata ) {
		if ( is_array( $metadata ) ) {
			unset( $metadata['image'] );
		}
		return $metadata;
	}

	/** Like media_handle_upload( $field, 0 ), but an audio file's embedded cover picture is not turned into its own attachment. */
	public static function upload_without_cover( $field ) {
		add_filter( 'wp_read_audio_metadata', array( __CLASS__, 'drop_embedded_art' ), 99 );
		$id = media_handle_upload( $field, 0 );
		remove_filter( 'wp_read_audio_metadata', array( __CLASS__, 'drop_embedded_art' ), 99 );
		return $id;
	}

	/** Ajax: a dropped file is saved into the Media Library like any upload, and its id comes back for the form. */
	public static function ajax_upload() {
		check_ajax_referer( 'songpress_upload', 'nonce' );
		Songpress_Uploads::watch( 'file upload' ); // a fatal is written down and shown on the Upload / Download page
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_raise_memory_limit( 'image' );
		if ( ! Songpress_Caps::can( 'upload' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to upload files.', 'songpress' ) ), 403 );
		}
		if ( empty( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file arrived.', 'songpress' ) ), 400 );
		}
		$check = wp_check_filetype_and_ext( $_FILES['file']['tmp_name'], $_FILES['file']['name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$field = self::field_for_mime( $check['type'] ?: '' );
		if ( '' === $field && 'application/pdf' === ( $check['type'] ?: '' ) && ! empty( $_POST['allow_pdf'] ) ) { // Notes may link a PDF (a scan or a chart); the song screens still take only art and audio
			$field = 'pdf';
		}
		if ( '' === $field ) {
			wp_send_json_error( array( 'message' => __( 'Only images (cover art), audio files and PDFs can be added here.', 'songpress' ) ), 415 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$id = self::upload_without_cover( 'file' );
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
		}
		wp_send_json_success( array(
			'field' => $field,
			'id'    => (int) $id,
			'thumb' => 'art' === $field ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '',
			'url'   => (string) wp_get_attachment_url( $id ),
			'name'  => wp_basename( (string) wp_get_attachment_url( $id ) ),
			'info'  => 'audio' === $field ? self::audio_info_for( (int) $id ) : null,
		) );
	}

	/** The picker row for the song editor: a button that opens the Media Library, a preview and a clear button. */
	/** True while a management screen is drawn inside the front-end app: pickers upload instead of opening the Media Library window. */
	public static $front = false;

	public static function picker( $field, $label, $type, $id, $url ) {
		$src = $id ? ( 'image' === $type ? (string) wp_get_attachment_image_url( (int) $id, 'thumbnail' ) : (string) wp_get_attachment_url( (int) $id ) ) : '';
		$h   = '<div class="sp-media" data-type="' . esc_attr( $type ) . '" data-field="' . esc_attr( $field ) . '">';
		$h  .= '<input type="hidden" name="' . esc_attr( $field ) . '_id" value="' . (int) $id . '"><input type="hidden" class="sp-media-clearflag" name="' . esc_attr( $field ) . '_clear" value="0">';
		$h  .= '<div class="sp-media-preview">' . ( $id && 'image' === $type && '' !== $src ? '<img src="' . esc_url( $src ) . '" alt="" style="max-width:120px;height:auto;display:block;margin-bottom:6px">' : ( $id && '' !== $src ? esc_html( wp_basename( $src ) ) : '' ) ) . '</div>';
		$pick = self::$front
			? '<label class="button spe-btn">' . esc_html__( 'Upload', 'songpress' ) . '<input type="file" accept="' . ( 'image' === $type ? 'image/*' : 'audio/*' ) . '" hidden></label>'
			: '<button type="button" class="button sp-media-pick">' . esc_html( $label ) . '</button>';
		$h  .= $pick . ' <button type="button" class="button-link sp-media-clear"' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'songpress' ) . '</button>';
		if ( ! $id && '' !== (string) $url ) {
			$h .= '<p class="sp-help">' . esc_html__( 'Linked from outside the Media Library:', 'songpress' ) . ' ' . esc_html( $url ) . '</p>';
		}
		return $h . '</div>';
	}

	public static function picker_script() {
		if ( self::$front ) {
			$cfg = wp_json_encode( array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'songpress_upload' ) ) );
			echo '<script>(function(){var CFG=' . $cfg . ';' // phpcs:ignore WordPress.Security.EscapeOutput -- json from wp_json_encode.
				. 'document.addEventListener("change",function(e){var i=e.target;if(i.type!=="file"){return;}var b=i.closest(".sp-media");if(!b||!i.files[0]){return;}var fd=new FormData();fd.append("action","songpress_upload");fd.append("nonce",CFG.nonce);fd.append("file",i.files[0]);fetch(CFG.url,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success){b.querySelector("input[type=hidden]").value=j.data.id;b.querySelector(".sp-media-clearflag").value="0";var p=b.querySelector(".sp-media-preview");p.innerHTML="";if(j.data.thumb){var im=document.createElement("img");im.src=j.data.thumb;im.alt="";p.appendChild(im);}else{p.textContent=j.data.name||"Uploaded";}var c=b.querySelector(".sp-media-clear");if(c){c.hidden=false;}}else{alert((j&&j.data&&j.data.message)||"That file could not be added.");}});i.value="";});'
				. 'document.addEventListener("click",function(e){var c=e.target.closest(".sp-media-clear");if(!c){return;}var b=c.closest(".sp-media");b.querySelector("input[type=hidden]").value="0";b.querySelector(".sp-media-clearflag").value="1";b.querySelector(".sp-media-preview").innerHTML="";c.hidden=true;});})();</script>';
			return;
		}
		$cfg = wp_json_encode( array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'songpress_upload' ) ) );
		echo '<style>.sp-dropping{outline:3px dashed #f5a524;outline-offset:4px}.sp-drop-msg{margin:6px 0;color:#646970}</style>';
		echo '<script>(function(){var CFG=' . $cfg . ';' // phpcs:ignore WordPress.Security.EscapeOutput -- json from wp_json_encode.
			. 'function box(f){return document.querySelector(".sp-media[data-field="+f+"]");}'
			. 'function show(b,d){b.querySelector("input[type=hidden]").value=d.id;b.querySelector(".sp-media-clearflag").value="0";var p=b.querySelector(".sp-media-preview");p.innerHTML="";if(d.thumb){var im=document.createElement("img");im.src=d.thumb;im.alt="";im.style.cssText="max-width:120px;height:auto;display:block;margin-bottom:6px";p.appendChild(im);}else{p.textContent=d.name;}b.querySelector(".sp-media-clear").hidden=false;}'
			. 'function msg(t){var m=document.getElementById("sp-drop-msg");if(m){m.textContent=t;}}'
			. 'function send(file){var fd=new FormData();fd.append("action","songpress_upload");fd.append("nonce",CFG.nonce);fd.append("file",file);msg("Uploading "+file.name+"...");return fetch(CFG.url,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(!j.success){msg(file.name+": "+(j.data&&j.data.message?j.data.message:"upload failed"));return;}var b=box(j.data.field)||(j.data.field==="art"?document.querySelector(".sp-media[data-type=image]"):null);if(b){show(b,j.data);msg(file.name+" saved to the Media Library. Remember to Save the song.");}}).catch(function(){msg(file.name+": upload failed");});}'
			. 'var form=document.querySelector(".songpress-wrap form");'
			. 'if(form){var n=0;form.addEventListener("dragenter",function(e){if(e.dataTransfer&&e.dataTransfer.types&&[].indexOf.call(e.dataTransfer.types,"Files")>-1){n++;form.classList.add("sp-dropping");}});form.addEventListener("dragleave",function(){n=Math.max(0,n-1);if(!n){form.classList.remove("sp-dropping");}});form.addEventListener("dragover",function(e){if(e.dataTransfer&&e.dataTransfer.types&&[].indexOf.call(e.dataTransfer.types,"Files")>-1){e.preventDefault();}});form.addEventListener("drop",function(e){if(!e.dataTransfer||!e.dataTransfer.files.length){return;}e.preventDefault();n=0;form.classList.remove("sp-dropping");var d=form.querySelector("details.sp-media-section");if(d){d.open=true;}var q=Promise.resolve();[].forEach.call(e.dataTransfer.files,function(f){q=q.then(function(){return send(f);});});});}'
			. 'document.addEventListener("click",function(e){var bx=e.target.closest(".sp-media");if(!bx){return;}var id=bx.querySelector("input[type=hidden]"),prev=bx.querySelector(".sp-media-preview"),clr=bx.querySelector(".sp-media-clear");if(e.target.closest(".sp-media-clear")){id.value="";bx.querySelector(".sp-media-clearflag").value="1";prev.innerHTML="";clr.hidden=true;return;}if(e.target.closest(".sp-media-pick")){if(!window.wp||!wp.media){return;}var t=bx.getAttribute("data-type");var fr=wp.media({title:t==="image"?"Choose cover art":"Choose audio",library:{type:t==="image"?"image":"audio"},multiple:false});fr.on("select",function(){var a=fr.state().get("selection").first().toJSON();show(bx,{id:a.id,thumb:t==="image"?(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url):"",name:a.filename||a.title});});fr.open();}});})();</script>';
	}

	/* ---------- what an audio file's name says about the song ---------- */

	/**
	 * Performer, tempo, key and genre written in an audio file's name or title, the way Adam names his files:
	 * "0005-02 The Mystery Is Me [2008] Suno | 106bpm | G (Punk)" gives Suno, 106, G and Punk. The performer is
	 * what stands between the year and the tempo (none when there is no year), the key comes right after
	 * the tempo, and everything after the key is the genre, with any brackets taken off. Missing parts are ''.
	 */
	public static function audio_info( $text ) {
		$out = array( 'performer' => '', 'tempo' => 0, 'key' => '', 'genre' => '' );
		$s   = trim( preg_replace( '/\.(mp3|wav|m4a|aac|ogg|oga|opus|flac|webm|aif|aiff)$/i', '', (string) $text ) );
		$s   = str_replace( '_', ' ', $s );
		if ( false === strpos( $s, ' ' ) ) { // a saved file name: "0005-02-The-Mystery-Is-Me-2008-Suno-106bpm-G-Punk"
			$s = str_replace( '-', ' ', $s );
		}
		$tok = array_values( array_filter( preg_split( '/[\s|]+/u', $s ), 'strlen' ) );
		$bare = function ( $t ) {
			return trim( (string) $t, " \t()[]{}|,;:-" );
		};
		$at = -1;
		$n  = count( $tok );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( preg_match( '/^(\d{2,3}(?:\.\d+)?)\s*bpm$/i', $bare( $tok[ $i ] ), $m ) ) {
				$at = $i;
				$len = 1;
				break;
			}
			if ( $i + 1 < $n && preg_match( '/^\d{2,3}(?:\.\d+)?$/', $bare( $tok[ $i ] ), $m ) && 'bpm' === strtolower( $bare( $tok[ $i + 1 ] ) ) ) {
				$m[1] = $m[0];
				$at   = $i;
				$len  = 2;
				break;
			}
		}
		if ( $at < 0 ) {
			return $out;
		}
		$b = (int) round( (float) $m[1] );
		$out['tempo'] = $b >= 30 && $b <= 300 ? $b : 0;
		// the performer: after the year, or the one word just before the tempo
		$year = -1;
		for ( $i = 1; $i < $at; $i++ ) {
			if ( preg_match( '/^(19|20)\d\d$/', $bare( $tok[ $i ] ) ) ) {
				$year = $i;
			}
		}
		$who  = $year >= 0 ? trim( implode( ' ', array_map( $bare, array_slice( $tok, $year + 1, $at - $year - 1 ) ) ) ) : ''; // with no year there is no telling where the title ends
		$out['performer'] = ( '' !== $who && ! preg_match( '/^[\d\s.-]+$/', $who ) ) ? sanitize_text_field( $who ) : '';
		// the key, right after the tempo
		$j = $at + $len;
		if ( $j < $n && preg_match( '/^([A-Ga-g])(#|b|♯|♭|sharp|flat)?(m|min|minor|maj|major)?$/u', $bare( $tok[ $j ] ), $k ) ) {
			$acc  = isset( $k[2] ) ? $k[2] : '';
			$acc  = in_array( $acc, array( '#', '♯', 'sharp' ), true ) ? '#' : ( in_array( $acc, array( 'b', '♭', 'flat' ), true ) ? 'b' : '' );
			$mode = isset( $k[3] ) ? strtolower( $k[3] ) : '';
			++$j;
			if ( '' === $mode && $j < $n && in_array( strtolower( $bare( $tok[ $j ] ) ), array( 'minor', 'min', 'major', 'maj' ), true ) ) {
				$mode = strtolower( $bare( $tok[ $j ] ) );
				++$j;
			}
			$out['key'] = strtoupper( $k[1] ) . $acc . ( in_array( $mode, array( 'm', 'min', 'minor' ), true ) ? 'm' : '' );
		}
		$genre = trim( preg_replace( '/\s+/', ' ', str_replace( array( '(', ')', '[', ']', '{', '}' ), ' ', implode( ' ', array_slice( $tok, $j ) ) ) ) );
		$out['genre'] = sanitize_text_field( trim( $genre, " |,;:-" ) );
		return $out;
	}

	/** audio_info for a Media Library file: its title (the file's own tag, or the name it was uploaded with) first, then the saved file name. */
	public static function audio_info_for( $att_id, $url = '' ) {
		$tries = array();
		if ( (int) $att_id && function_exists( 'get_the_title' ) ) {
			$tries[] = (string) get_the_title( (int) $att_id );
			if ( function_exists( 'wp_get_attachment_url' ) && '' === (string) $url ) {
				$url = (string) wp_get_attachment_url( (int) $att_id );
			}
		}
		if ( '' !== (string) $url ) {
			$path    = (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( (string) $url, PHP_URL_PATH ) : parse_url( (string) $url, PHP_URL_PATH ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$tries[] = rawurldecode( basename( $path ) );
		}
		foreach ( $tries as $t ) {
			$i = self::audio_info( html_entity_decode( $t, ENT_QUOTES ) );
			if ( $i['tempo'] ) {
				return $i;
			}
		}
		return array( 'performer' => '', 'tempo' => 0, 'key' => '', 'genre' => '' );
	}

	/** Ajax: what a chosen Media Library audio file's name says, so the song editor can fill its fields. */
	public static function ajax_audio_info() {
		check_ajax_referer( 'songpress_upload', 'nonce' );
		if ( ! Songpress_Caps::can_view() ) {
			wp_send_json_error( array(), 403 );
		}
		wp_send_json_success( self::audio_info_for( absint( $_POST['id'] ?? 0 ) ) );
	}
}
