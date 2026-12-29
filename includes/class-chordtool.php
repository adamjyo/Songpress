<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/asset-version.php';

/**
 * The ChordPro tool: a standalone page anyone can open (no login), at /?sp_chordpro=1. It edits and shows ChordPro
 * charts, transposes, converts chords-over-lyrics, draws guitar chord diagrams and saves files. It never reads or writes
 * the database: everything stays in the visitor's browser. It also stands in for the desktop Songpress chord-sheet
 * program (Skeed / Lallulli), recreated here as a web page.
 */
class Songpress_ChordTool {

	/** The app's own two faces, for this page that stands outside the main stylesheet. */
	private static function fonts() {
		$out = '';
		foreach ( array( 'Bebas Neue' => array( 'bebas-neue-latin-400-normal', '400' ), 'Archivo' => array( 'archivo-latin-wght-normal', '100 900' ) ) as $name => $f ) {
			$out .= '@font-face{font-family:"' . $name . '";font-style:normal;font-display:swap;font-weight:' . $f[1] . ';src:url(' . esc_url( SONGPRESS_URL . 'assets/fonts/' . $f[0] . '.woff2' ) . ') format("woff2")}';
		}
		return $out;
	}

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 1 );
	}

	/** A reference of the ChordPro directives ("shortcodes") for the bottom of a ChordPro box. Click one to put it in the box at the cursor. No page shows it since 0.72.332, when it left the works editor. */
	public static function reference_html( $target ) {
		$groups = array(
			__( 'About the song', 'songpress' ) => array(
				array( '{title: }', '{t: }', __( 'Song title', 'songpress' ) ),
				array( '{subtitle: }', '{st: }', __( 'Writers or a second line under the title', 'songpress' ) ),
				array( '{artist: }', '', __( 'Performing artist', 'songpress' ) ),
				array( '{composer: }', '', __( 'Who wrote it, one line per person: the names show under the title ({authors: } in older charts still works)', 'songpress' ) ),
				array( '{lyricist: }', '', __( 'Lyricist (shows on the sheet)', 'songpress' ) ),
				array( '{arranger: }', '', __( 'Arranger (shows after the writers as Arr.)', 'songpress' ) ),
				array( '{key: }', '', __( 'Key, for example B or F#m. A second one further down shows a key change', 'songpress' ) ),
				array( '{tempo: }', '', __( 'Beats per minute', 'songpress' ) ),
				array( '{time: }', '', __( 'Time signature, for example 4/4', 'songpress' ) ),
				array( '{capo: }', '', __( 'Capo fret (shows beside the key)', 'songpress' ) ),
				array( '{transpose: }', '', __( 'Show the chords from here on so many half steps up (2) or down (-2)', 'songpress' ) ),
				array( '{copyright: }', '', __( 'Year and owner, one tag per owner (From work writes one per publisher); the sheet prints it at the foot with ©', 'songpress' ) ),
				array( '{meta: ccli }', '', __( 'CCLI song number, printed under the copyright lines (the standard has no CCLI tag, so it goes in {meta}; From work writes the work\'s number, a plain {ccli: } still works)', 'songpress' ) ),
				array( '{meta: iswc }', '', __( 'ISWC (the standard has no ISWC tag, so it goes in {meta}; used when there is no CCLI number)', 'songpress' ) ),
			),
			__( 'Sections', 'songpress' ) => array(
				array( '{start_of_verse}', '{sov}', __( 'Begin a verse. Add a label: {start_of_verse: Verse 1}', 'songpress' ) ),
				array( '{end_of_verse}', '{eov}', __( 'End the verse', 'songpress' ) ),
				array( '{start_of_chorus}', '{soc}', __( 'Begin a chorus', 'songpress' ) ),
				array( '{end_of_chorus}', '{eoc}', __( 'End the chorus', 'songpress' ) ),
				array( '{start_of_bridge}', '{sob}', __( 'Begin a bridge', 'songpress' ) ),
				array( '{end_of_bridge}', '{eob}', __( 'End the bridge', 'songpress' ) ),
				array( '{start_of_intro}', '', __( 'Also: instrumental, outro, tag, prechorus (end with {end_of_intro} and so on)', 'songpress' ) ),
				array( '{start_of_tab}', '{sot}', __( 'Tab or monospaced block (end with {end_of_tab} or {eot})', 'songpress' ) ),
				array( '{start_of_grid}', '{sog}', __( 'Chords in bars, for example | G . . . | C . D . | (end with {end_of_grid} or {eog})', 'songpress' ) ),
			),
			__( 'Layout', 'songpress' ) => array(
				array( '{column_break}', '{colb}', __( 'Start the next column (a second one starts a new page)', 'songpress' ) ),
				array( '{new_page}', '{np}', __( 'Start a new page', 'songpress' ) ),
				array( '{columns: }', '{col: }', __( 'How many columns from here on', 'songpress' ) ),
				array( '{new_song}', '{ns}', __( 'Start another song on the same sheet', 'songpress' ) ),
				array( '{no_grid}', '{ng}', __( 'Leave out the chord diagrams', 'songpress' ) ),
				array( '{image: }', '', __( 'A picture from the web: {image: src=https://… width=200}', 'songpress' ) ),
			),
			__( 'Notes and chords', 'songpress' ) => array(
				array( '{comment: }', '{c: }', __( 'A note on the sheet', 'songpress' ) ),
				array( '{comment_italic: }', '{ci: }', __( 'A note in italics', 'songpress' ) ),
				array( '[G]', '', __( 'A chord, typed right before the word it lands on: [G]Amazing [C]grace', 'songpress' ) ),
				array( '[G/B]', '', __( 'A slash chord with a different bass note', 'songpress' ) ),
				array( '[*]', '', __( 'Words over the line, in place of a chord: [*Slowly]', 'songpress' ) ),
				array( '{define: }', '', __( 'Your own shape for a chord: {define: G base-fret 1 frets 3 2 0 0 3 3}', 'songpress' ) ),
				array( '{chord: }', '', __( 'Show the diagram of one chord here', 'songpress' ) ),
				array( '# a note', '', __( 'A line starting with # is ignored (your own reminder)', 'songpress' ) ),
			),
		);
		$o = '<details class="sp-cpref"><summary>' . esc_html__( 'ChordPro reference', 'songpress' ) . '</summary><p class="sp-cpref-hint">' . esc_html__( 'Tap one to put it in the box at the cursor.', 'songpress' ) . '</p>';
		foreach ( $groups as $name => $rows ) {
			$o .= '<h4>' . esc_html( $name ) . '</h4><dl>';
			foreach ( $rows as $r ) {
				$o .= '<dt><button type="button" class="sp-cpref-ins" data-ins="' . esc_attr( $r[0] ) . '">' . esc_html( $r[0] ) . '</button>' . ( '' !== $r[1] ? ' <button type="button" class="sp-cpref-ins sp-cpref-short" data-ins="' . esc_attr( $r[1] ) . '">' . esc_html( $r[1] ) . '</button>' : '' ) . '</dt><dd>' . esc_html( $r[2] ) . '</dd>';
			}
			$o .= '</dl>';
		}
		return $o . '</details><script>(function(){var t=document.getElementById(' . wp_json_encode( $target ) . '),r=document.currentScript.previousElementSibling;if(!t||!r)return;r.addEventListener("click",function(e){var b=e.target.closest("[data-ins]");if(!b)return;var v=b.getAttribute("data-ins"),a=t.selectionStart||0,z=t.selectionEnd||0,pre=t.value.slice(0,a),line=a>0&&pre.charAt(pre.length-1)!=="\n"&&/^[{#]/.test(v);var ins=(line?"\n":"")+v+(/^[{]/.test(v)&&v.indexOf(" }")<0?"\n":"");t.value=pre+ins+t.value.slice(z);var c=pre.length+ins.length-(v.indexOf(" }")>-1||v==="[*]"?1:0);t.focus();t.setSelectionRange(c,c);t.dispatchEvent(new Event("input",{bubbles:true}))})})()</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped parts and a fixed script.
	}

	/**
	 * The section palette over a ChordPro box: Verse 1, Verse 2, Chorus, Bridge, Verse 3, Refrain, New column, New page.
	 * Drag one into the box, or tap it to put it in at the cursor (selected lines are wrapped). Under them, "All ChordPro
	 * directives" holds every directive on chordpro.org's directives page. All are written with ChordPro's short codes
	 * where there is one; see assets/section-palette.js.
	 */
	public static function sections_html( $target, $open = false ) {
		static $script = false;
		$items = array(
			array( 'verse1', __( 'Verse 1', 'songpress' ), '{sov: Verse 1}' ),
			array( 'verse2', __( 'Verse 2', 'songpress' ), '{sov: Verse 2}' ),
			array( 'chorus', __( 'Chorus', 'songpress' ), '{soc: Chorus}' ),
			array( 'bridge', __( 'Bridge', 'songpress' ), '{sob: Bridge}' ),
			array( 'verse3', __( 'Verse 3', 'songpress' ), '{sov: Verse 3}' ),
			array( 'refrain', __( 'Refrain', 'songpress' ), '{sov: Refrain}' ),
			array( 'column', __( 'New column', 'songpress' ), '{colb}' ),
			array( 'page', __( 'New page', 'songpress' ), '{np}' ),
		);
		$o = '<div class="sp-secpal" data-for="' . esc_attr( $target ) . '" role="group" aria-label="' . esc_attr__( 'Song sections', 'songpress' ) . '"><span class="sp-secpal-h">' . esc_html__( 'Sections', 'songpress' ) . '</span>';
		foreach ( $items as $i ) {
			$o .= '<span class="sp-secpal-chip' . ( in_array( $i[0], array( 'column', 'page' ), true ) ? ' sp-secpal-brk' : '' ) . '" role="button" tabindex="0" draggable="true" data-sec="' . esc_attr( $i[0] ) . '" title="' . esc_attr( $i[2] ) . '">' . esc_html( $i[1] ) . '</span>';
		}
		$o .= '<span class="sp-secpal-hint">' . esc_html__( 'Drag one into the chart, or tap to add it at the cursor. Select lines first to wrap them. Written with ChordPro short codes.', 'songpress' ) . '</span>'
			. self::credits_html()
			. '<details class="sp-secpal-all"' . ( $open ? ' data-open-wide="1"' : '' ) . '><summary>' . esc_html__( 'All ChordPro directives', 'songpress' ) . '</summary><div class="sp-secpal-all-list"></div></details></div>';
		if ( ! $script ) {
			$f = SONGPRESS_DIR . 'assets/section-palette.js';
			$t = SONGPRESS_DIR . 'assets/chordpro-tags.js'; // what reads the chart's tags, for the palette
			if ( is_readable( $f ) && is_readable( $t ) ) {
				$script = true;
				$o     .= '<style>.sp-secpal{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 8px}.sp-secpal-h{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;opacity:.75;margin-right:2px}.sp-secpal-chip{display:inline-block;padding:5px 11px;border:1px solid #f5a52499;border-radius:0;font-size:13px;line-height:1.3;cursor:grab;user-select:none;-webkit-user-select:none;touch-action:manipulation}.sp-secpal-chip:hover,.sp-secpal-chip:focus-visible{border-color:#f5a524;color:#f5a524;outline:none}.sp-secpal-chip:active{cursor:grabbing}.sp-secpal-brk{border-style:dashed}.sp-secpal-hint{flex-basis:100%;font-size:12px;opacity:.65}.sp-secpal-over{outline:2px dashed #f5a524;outline-offset:2px}.sp-secpal-all{flex-basis:100%;font-size:13px}.sp-secpal-all summary{cursor:pointer;font-weight:600}.sp-secpal-all h5{margin:10px 0 4px;font-size:11px;text-transform:uppercase;letter-spacing:.06em;opacity:.7}.sp-secpal-row{display:flex;flex-wrap:wrap;gap:5px}.sp-secpal-code{font:12px ui-monospace,Menlo,Consolas,monospace;padding:3px 8px;border-radius:0}.sp-secpal-who{flex-basis:100%;display:flex;flex-wrap:wrap;align-items:center;gap:6px}.sp-secpal-who select{font:inherit;font-size:13px;max-width:100%;padding:4px 6px;border-radius:0}</style>'
					. '<script>' . file_get_contents( $t ) . '</script><script>' . file_get_contents( $f ) . '</script>'; // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return $o . '<script>(function(){var p=document.currentScript.previousElementSibling;while(p&&!(p.classList&&p.classList.contains("sp-secpal")))p=p.previousElementSibling;function go(){var t=document.getElementById(' . wp_json_encode( $target ) . ');if(window.SPSections&&p&&t)window.SPSections.attach(p,t)}if(document.getElementById(' . wp_json_encode( $target ) . '))go();else document.addEventListener("DOMContentLoaded",go)})()</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped parts and fixed scripts.
	}

	/**
	 * Who wrote it and who performs it, picked from SongPress's writers and performers lists. Writer writes {composer: }
	 * (one line per person, shown under the title), Lyricist {lyricist: }, Arranger {arranger: }; a band or artist from the
	 * performers list writes {artist: }. Only for someone signed in who can edit works: the tool itself is public.
	 */
	public static function credits_html() {
		if ( ! is_user_logged_in() || ! ( Songpress_Caps::can( 'edit_any' ) || Songpress_Caps::can( 'edit_own' ) ) || ! class_exists( 'Songpress_Editor' ) ) {
			return '';
		}
		$n = Songpress_Editor::credit_names();
		if ( ! $n['people'] && ! $n['bands'] ) {
			return '';
		}
		$o = '<div class="sp-secpal-who"><span class="sp-secpal-h">' . esc_html__( 'Credits', 'songpress' ) . '</span><select class="sp-secpal-role" aria-label="' . esc_attr__( 'Credit a writer as', 'songpress' ) . '">'
			. '<option value="composer">' . esc_html__( 'Writer {composer}', 'songpress' ) . '</option><option value="lyricist">' . esc_html__( 'Lyricist {lyricist}', 'songpress' ) . '</option><option value="arranger">' . esc_html__( 'Arranger {arranger}', 'songpress' ) . '</option><option value="artist">' . esc_html__( 'Performer {artist}', 'songpress' ) . '</option></select>'
			. '<select class="sp-secpal-name" aria-label="' . esc_attr__( 'Add a writer or performer', 'songpress' ) . '"><option value="">' . esc_html__( 'Add a name…', 'songpress' ) . '</option>';
		if ( $n['people'] ) {
			$o .= '<optgroup label="' . esc_attr__( 'Writers', 'songpress' ) . '">';
			foreach ( $n['people'] as $p ) {
				$o .= '<option value="' . esc_attr( $p ) . '">' . esc_html( $p ) . '</option>';
			}
			$o .= '</optgroup>';
		}
		if ( $n['bands'] ) {
			$o .= '<optgroup label="' . esc_attr__( 'Performers (always {artist})', 'songpress' ) . '">';
			foreach ( $n['bands'] as $b ) {
				$o .= '<option value="' . esc_attr( $b ) . '" data-dir="artist">' . esc_html( $b ) . '</option>';
			}
			$o .= '</optgroup>';
		}
		return $o . '</select></div>';
	}

	/** Sheet settings (Settings > Chord sheet) and, when opened from a work, that work's numbers. Nothing private: the page is public. */
	public static function sheet_config() {
		$o   = wp_parse_args( (array) get_option( 'songpress_sheet', array() ), array( 'publisher' => '', 'logo_id' => 0 ) );
		$cfg = array(
			'publisher' => (string) $o['publisher'],
			'logo'      => $o['logo_id'] ? (string) wp_get_attachment_url( (int) $o['logo_id'] ) : '',
			'ccli'      => '',
			'iswc'      => '',
		);
		$id  = isset( $_GET['song'] ) ? absint( $_GET['song'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$tok = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$ids = array();
		$s   = null;
		if ( '' !== $tok && ! $id ) {
			// a shared link: the chart and header only, never the codes
			$s = Songpress_Songs::by_token( $tok );
		} elseif ( $id && is_user_logged_in() && Songpress_Caps::can_see_song( $id ) ) {
			$s   = Songpress_Songs::get( $id );
			$ids = array( $id );
			if ( $s && (int) $s->family_id ) {
				global $wpdb;
				$root = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE family_id = %d AND version_no = 0 LIMIT 1', (int) $s->family_id ) );
				if ( $root && $root !== $id ) {
					$ids[] = $root; // codes entered on the original work apply to every version
				}
			}
		}
		if ( $s ) {
			$cfg['chart'] = (string) $s->chordpro;
			$cfg['title'] = (string) Songpress_Songs::display_title( $s );
			$cfg['by']    = str_replace( ', ', ' | ', (string) Songpress_Songs::authors_line( (int) $s->id, 0 ) );
			$cfg['key']   = (string) $s->musical_key;
			$cfg['tempo'] = (string) $s->tempo;
			$cfg['time']  = (string) $s->time_signature;
			// A version's own key, tempo and time signature head its sheet; where it has none, the original work's do.
			if ( (int) $s->family_id && (int) ( $s->version_no ?? 0 ) > 0 ) {
				global $wpdb;
				$rid  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE family_id = %d AND version_no = 0 LIMIT 1', (int) $s->family_id ) );
				$orig = ( $rid && $rid !== (int) $s->id ) ? Songpress_Songs::get( $rid ) : null;
				if ( $orig ) {
					foreach ( array( 'key' => 'musical_key', 'tempo' => 'tempo', 'time' => 'time_signature' ) as $k => $f ) {
						$v = trim( (string) $orig->$f );
						if ( '' !== $v && '0' !== $v && in_array( trim( $cfg[ $k ] ), array( '', '0' ), true ) ) {
							$cfg[ $k ] = $v;
						}
					}
				}
			}
		}
		if ( $s ) {
			$cfg['copyright'] = self::copyright_lines( $s );
		}
		if ( $ids ) {
			foreach ( $ids as $sid ) {
				foreach ( (array) Songpress_Songs::identifiers( $sid ) as $r ) {
					$k = strtolower( (string) $r->kind );
					if ( ( 'ccli' === $k || 'iswc' === $k ) && '' === $cfg[ $k ] && '' !== trim( (string) $r->value ) ) {
						$cfg[ $k ] = trim( (string) $r->value );
					}
				}
			}
		}
		return $cfg;
	}

	/**
	 * The work's copyright lines, as chordpro.org's {copyright: year owner}: the year the work was written (Written on, a full
	 * date gives its year) and each publisher on the work, one line per publisher, in the order they were entered. A version
	 * that follows its original work (not ticked Unique) and has no publishers or writing date of its own takes the original's.
	 * With no writing date a line is the publisher alone; with no publisher there is no line.
	 */
	public static function copyright_lines( $s ) {
		$pubs = function ( $id ) {
			$o = array();
			foreach ( (array) Songpress_Songs::credits( (int) $id ) as $c ) {
				$n = trim( (string) $c->name );
				if ( 'publisher' === $c->role && '' !== $n && ! in_array( strtolower( $n ), array_map( 'strtolower', $o ), true ) ) {
					$o[] = $n;
				}
			}
			return $o;
		};
		$year = self::year_of( $s->writing_date ?? '' );
		$who  = $pubs( $s->id );
		if ( (int) ( $s->family_id ?? 0 ) && (int) ( $s->version_no ?? 0 ) > 0 && ! Songpress_Songs::is_unique( $s ) && ( '' === $year || ! $who ) ) {
			global $wpdb;
			$rid  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Songpress_Install::table( 'songs' ) . ' WHERE family_id = %d AND version_no = 0 LIMIT 1', (int) $s->family_id ) );
			$orig = ( $rid && $rid !== (int) $s->id ) ? Songpress_Songs::get( $rid ) : null;
			if ( $orig ) {
				if ( '' === $year ) {
					$year = self::year_of( $orig->writing_date ?? '' );
				}
				if ( ! $who ) {
					$who = $pubs( $orig->id );
				}
			}
		}
		return array_map(
			function ( $p ) use ( $year ) {
				return trim( $year . ' ' . $p );
			},
			$who
		);
	}

	/** The year in a date as typed: 2008, 2008-05-14, 5/14/2008 or May 2008 all give 2008; no year gives ''. */
	public static function year_of( $d ) {
		return preg_match( '/(?<!\d)(1[89]\d\d|2\d\d\d)(?!\d)/', (string) $d, $m ) ? $m[1] : '';
	}

	public static function url() {
		return add_query_arg( 'sp_chordpro', '1', home_url( '/' ) );
	}

	public static function page() {
		if ( ! isset( $_GET['sp_chordpro'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		self::render( false );
	}

	/** The tool's page. With $tr it is the Transcriber: the same tool with an audio panel above the editor. */
	public static function render( $tr ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$css   = self::css();
		$embed = isset( $_GET['embed'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$frame = $tr && isset( $_GET['frame'] ); // phpcs:ignore WordPress.Security.NonceVerification -- inside the app, under the rail: no header of its own
		$sheetview = isset( $_GET['sheet'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$b   = function ( $act, $label, $cls = '' ) {
			return '<button type="button" class="ct-b ' . $cls . '" data-ct="' . esc_attr( $act ) . '">' . esc_html( $label ) . '</button>';
		};
		$ico = array(
			'down'     => 'M12 5v14M6 13l6 6 6-6',
			'up'       => 'M12 19V5M6 11l6-6 6 6',
			'chord'    => 'M9 4H5v16h4M15 4h4v16h-4',
			'verse'    => 'M4 6h16M4 12h16M4 18h10',
			'chorus'   => 'M4 5v14M9 6h11M9 12h11M9 18h8',
			'bridge'   => 'M3 17c3-9 15-9 18 0M3 17v3M21 17v3',
			'convert'  => 'M4 8h14l-4-4M20 16H6l4 4',
			'plain'    => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 100 6 3 3 0 000-6z',
			'open'     => 'M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z',
			'save'     => 'M12 3v12M7 10l5 5 5-5M5 21h14',
			'print'    => 'M7 8V3h10v5M7 17H5a2 2 0 01-2-2v-5a2 2 0 012-2h14a2 2 0 012 2v5a2 2 0 01-2 2h-2M7 14h10v7H7z',
			'copy'     => 'M9 9h11v11H9zM5 15V5a1 1 0 011-1h10',
			'sample'   => 'M12 3l2.5 6 6.5.5-5 4.3 1.6 6.4L12 17l-5.6 3.2L8 13.8 3 9.5 9.5 9z',
			'clear'    => 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
			'work'     => 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h7',
			'photo'    => 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 8.5a1 1 0 100 2 1 1 0 000-2z',
			'camera'   => 'M4 8h3l2-3h6l2 3h3v11H4zM12 10a3.5 3.5 0 100 7 3.5 3.5 0 000-7z',
		);
		$svg = function ( $k ) use ( $ico ) {
			return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $ico[ $k ] . '"/></svg>';
		};
		$wcfg  = $sheetview ? array() : self::sheet_config();
		$work  = $embed && ! empty( $wcfg['title'] ) && isset( $_GET['song'] ); // phpcs:ignore WordPress.Security.NonceVerification -- the work editor's tool, for a work this user can see
		$ph    = $sheetview ? null : Songpress_PhotoChart::config(); // Photo to ChordPro: only for someone logged in who may use the site's Groq key
		$photo = '';
		$drop  = ''; // the drop spot over the chart: the same reader as the Photo or file button, for files dragged in (assets/photochart.js)
		if ( $ph && ! $tr ) {
			$drop = '<label class="ct-drop" id="ct-drop" for="ct-photo">' . $svg( 'photo' ) . '<span><b>' . esc_html__( 'Drop pictures or a Pages file here', 'songpress' ) . '</b><small>' . esc_html__( 'Up to 3 pages, read into the chart. PDF and Word files work too. Or click to choose.', 'songpress' ) . '</small></span></label>';
		}
		if ( $ph ) {
			$pl    = __( 'Photo to ChordPro: read a chord chart or lyric sheet from up to 3 photos, a PDF, a Pages file or a Word (.docx) file', 'songpress' );
			$cl    = __( 'Take a photo of a chord chart or lyric sheet', 'songpress' );
			$photo = ( $tr ? '<span class="ct-sep"></span>' : '' ) . '<label class="' . ( $tr ? 'ct-b ct-ib' : 'ct-tb' ) . ' ct-photo" title="' . esc_attr( $pl ) . '" aria-label="' . esc_attr( $pl ) . '">' . $svg( 'photo' ) . ( $tr ? '' : '<span class="ct-cap">' . esc_html__( 'Photo or file', 'songpress' ) . '</span>' ) . '<input type="file" id="ct-photo" accept="image/*,.pdf,application/pdf,.pages,.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple hidden></label>'
				. '<label class="' . ( $tr ? 'ct-b ct-ib' : 'ct-tb' ) . ' ct-cam" title="' . esc_attr( $cl ) . '" aria-label="' . esc_attr( $cl ) . '">' . $svg( 'camera' ) . ( $tr ? '' : '<span class="ct-cap">' . esc_html__( 'Camera', 'songpress' ) . '</span>' ) . '<input type="file" id="ct-camera" accept="image/*" capture="environment" hidden></label>';
		}
		$ib = function ( $act, $label, $k, $badge = '' ) use ( $svg ) { // an icon button: the words live in the tooltip and the screen-reader label
			return '<button type="button" class="ct-b ct-ib" data-ct="' . esc_attr( $act ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">' . $svg( $k ) . ( '' !== $badge ? '<small>' . esc_html( $badge ) . '</small>' : '' ) . '</button>';
		};
		$tb = function ( $act, $label, $k, $cap, $cls = '' ) use ( $svg ) { // a toolbar button: an icon over a short caption, the full words in the tooltip
			return '<button type="button" class="ct-tb' . $cls . '" data-ct="' . esc_attr( $act ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">' . $svg( $k ) . '<span class="ct-cap">' . esc_html( $cap ) . '</span></button>';
		};
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><style>' . self::fonts() . '</style><title>' . esc_html( $tr ? __( 'Transcriber', 'songpress' ) : __( 'ChordPro tool', 'songpress' ) ) . ' · ' . esc_html( get_bloginfo( 'name' ) ) . '</title><style id="ct-printcss">' . $css . '</style></head><body' . ( $embed ? ' class="ct-embed" data-embed="1"' : '' ) . ( $sheetview ? ' class="ct-sheetview" data-sheetview="1"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $sheetview ) {
			echo ( isset( $_GET['nobar'] ) ? '' : '<div class="ct-sv-bar"><button type="button" class="ct-b ct-go" id="ct-sheet-print">' . esc_html__( 'Print / Save PDF', 'songpress' ) . '</button></div>' ) . '<div id="ct-sheetbox"><div id="ct-sheet"></div></div>';
		}
		if ( ! $frame ) echo '<header class="ct-top"><img src="' . esc_url( SONGPRESS_URL . 'assets/seal-amber.svg' ) . '" alt="" width="34" height="34"><h1>' . esc_html( $tr ? __( 'Transcriber', 'songpress' ) : __( 'ChordPro tool', 'songpress' ) ) . '</h1><span class="ct-note">' . esc_html( $tr ? __( 'Listens to a recording and writes the ChordPro. The chords are found in your browser; only the vocal is sent for word timing.', 'songpress' ) : ( $ph ? __( 'Works in your browser. Nothing is saved on the server and it never touches the catalog. Photo to ChordPro sends the photo or document to Groq to be read.', 'songpress' ) : __( 'Works in your browser only. Nothing is saved on the server and it never touches the catalog.', 'songpress' ) ) ) . '</span>' . ( $tr && ! $embed && ! $frame ? '<a class="ct-b" style="margin-left:auto;text-decoration:none" href="' . esc_url( Songpress_Access::app_url() ) . '">&lsaquo; ' . esc_html__( 'Back to SongPress', 'songpress' ) . '</a>' : '' ) . '</header>';
		if ( $embed ) {
			echo '<div class="ct-bar ct-usebar"><button type="button" class="ct-b ct-go" data-ct="usesong">' . esc_html__( 'Use in song', 'songpress' ) . '</button><button type="button" class="ct-b" data-ct="cancelsong">' . esc_html__( 'Cancel', 'songpress' ) . '</button><button type="button" class="ct-b" data-ct="direct">' . esc_html__( 'Type in the song form instead', 'songpress' ) . '</button><span class="ct-note">' . esc_html__( 'Your ChordPro text goes into the song when you press Use in song.', 'songpress' ) . '</span></div>';
		}
		if ( $tr ) { // the Transcriber: a heading, then an icon toolbar on the same row
			ob_start(); // the toolbar goes under the steps, above the chart editor
			echo '<div class="ct-bar ct-tools">';
			echo $ib( 'down', __( 'Transpose down', 'songpress' ), 'down' ) . $ib( 'up', __( 'Transpose up', 'songpress' ), 'up' ) . '<label title="' . esc_attr__( 'Use flats', 'songpress' ) . '"><input type="checkbox" id="ct-flats"> ♭</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="ct-sep"></span>' . $ib( 'chord', __( 'Chord: wrap the selection in [ ]', 'songpress' ), 'chord' ); // the sections are in the middle column // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="ct-sep"></span>' . $ib( 'convert', __( 'Chords over words → ChordPro', 'songpress' ), 'convert' ) . $ib( 'plain', __( 'Show as chords over words', 'songpress' ), 'plain' ) . $photo; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="ct-sep"></span><label class="ct-b ct-ib" title="' . esc_attr__( 'Open file', 'songpress' ) . '" aria-label="' . esc_attr__( 'Open file', 'songpress' ) . '">' . $svg( 'open' ) . '<input type="file" id="ct-open" accept=".pro,.cho,.chordpro,.crd,.txt" hidden></label>' . $ib( 'save', __( 'Save .pro', 'songpress' ), 'save', '.pro' ) . $ib( 'savetxt', __( 'Save .txt', 'songpress' ), 'save', '.txt' ) . $ib( 'savehtml', __( 'Save .html', 'songpress' ), 'save', '.html' ) . $ib( 'print', __( 'Print / Save PDF', 'songpress' ), 'print' ) . $ib( 'copy', __( 'Copy', 'songpress' ), 'copy' ) . $ib( 'sample', __( 'Example', 'songpress' ), 'sample' ) . $ib( 'clear', __( 'Clear', 'songpress' ), 'clear' ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			$grp = function ( $label, $html ) {
				return '<div class="ct-grp" role="group" aria-label="' . esc_attr( $label ) . '">' . $html . '</div>';
			};
			echo '<div class="ct-bar ct-tbar" role="toolbar" aria-label="' . esc_attr__( 'ChordPro tools', 'songpress' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo $grp( __( 'Transpose', 'songpress' ), $tb( 'down', __( 'Transpose down a half step', 'songpress' ), 'down', __( 'Down', 'songpress' ) ) . $tb( 'up', __( 'Transpose up a half step', 'songpress' ), 'up', __( 'Up', 'songpress' ) ) . '<label class="ct-tb ct-tog" title="' . esc_attr__( 'Spell chords with flats', 'songpress' ) . '"><input type="checkbox" id="ct-flats"><span class="ct-ic" aria-hidden="true">&flat;</span><span class="ct-cap">' . esc_html__( 'Flats', 'songpress' ) . '</span></label>' ) // phpcs:ignore WordPress.Security.EscapeOutput
				. $grp( __( 'Edit', 'songpress' ), $tb( 'chord', __( 'Chord: wrap the selection in [ ]', 'songpress' ), 'chord', __( 'Chord', 'songpress' ) ) . ( $work ? $tb( 'fromwork', __( "Put the work's title, writers, time signature and tempo at the top of the chart", 'songpress' ), 'work', __( 'From work', 'songpress' ) ) : '' ) )
				. $grp( __( 'Convert', 'songpress' ), $tb( 'convert', __( 'Chords over words → ChordPro', 'songpress' ), 'convert', __( 'To ChordPro', 'songpress' ) ) . $tb( 'plain', __( 'Show as chords over words', 'songpress' ), 'plain', __( 'Chords over words', 'songpress' ) ) . $photo )
				. $grp( __( 'File', 'songpress' ), '<label class="ct-tb" title="' . esc_attr__( 'Open a .pro, .cho or .txt file', 'songpress' ) . '" aria-label="' . esc_attr__( 'Open file', 'songpress' ) . '">' . $svg( 'open' ) . '<span class="ct-cap">' . esc_html__( 'Open', 'songpress' ) . '</span><input type="file" id="ct-open" accept=".pro,.cho,.chordpro,.crd,.txt" hidden></label>' . $tb( 'save', __( 'Save .pro', 'songpress' ), 'save', '.pro' ) . $tb( 'savetxt', __( 'Save .txt', 'songpress' ), 'save', '.txt' ) . $tb( 'savehtml', __( 'Save .html', 'songpress' ), 'save', '.html' ) . $tb( 'print', __( 'Print / Save PDF', 'songpress' ), 'print', __( 'Print / PDF', 'songpress' ) ) . $tb( 'copy', __( 'Copy', 'songpress' ), 'copy', __( 'Copy', 'songpress' ) ) )
				. $grp( __( 'More', 'songpress' ), $tb( 'sample', __( 'Load an example chart', 'songpress' ), 'sample', __( 'Example', 'songpress' ) ) . $tb( 'clear', __( 'Clear the chart', 'songpress' ), 'clear', __( 'Clear', 'songpress' ), ' ct-danger' ) );
		}
		$hid = $sheetview ? '' : ' hidden'; // the preview is the printable sheet, which has its own size, columns and diagrams
		echo '</div><div class="ct-bar ct-sub"><label' . $hid . '><input type="checkbox" id="ct-showdiag" checked> ' . esc_html__( 'Guitar chord diagrams', 'songpress' ) . '</label>' . ( $ph ? '<span class="ct-note" id="ct-photomsg" aria-live="polite"></span>' : '' ) . '</div>';
		$tools = $tr ? ob_get_clean() : '';
		if ( $tr ) {
			echo Songpress_Transcriber::panel(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo $tools; // phpcs:ignore WordPress.Security.EscapeOutput -- built above from escaped parts.
		}
		echo '<main class="ct-main' . ( $sheetview ? '' : ' ct-3col' ) . '"><section class="ct-edit">' . $drop . '<textarea id="ct-text" spellcheck="false" aria-label="' . esc_attr__( 'ChordPro text', 'songpress' ) . '"></textarea></section>';
		if ( ! $sheetview ) { // the middle column: the section chips and every ChordPro directive, in short codes
			echo '<aside class="ct-pal">' . self::sections_html( 'ct-text', true ) . '<section class="ct-dgpanel" aria-label="' . esc_attr__( 'Chord diagrams', 'songpress' ) . '"><span class="sp-secpal-h">' . esc_html__( 'Chord diagrams', 'songpress' ) . '</span><span class="ct-dghint">' . esc_html__( 'Tap a chord to change its diagram. The change is saved in the chart as {define}, so the sheet and the PDF use it.', 'songpress' ) . '</span><div id="ct-diagrams" class="ct-diag"></div></section></aside>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		}
		if ( $tr ) { // the Transcriber shows the printable sheet itself, the same one the work editor and Print / Save PDF use
			echo '<section class="ct-view"><iframe id="tr-sheet" title="' . esc_attr__( 'Chord sheet', 'songpress' ) . '" src="' . esc_url( self::url() . '&sheet=1' ) . '" style="width:100%;height:900px;border:0;border-radius:10px;background:#1A2140"></iframe></section></main>';
		} elseif ( $sheetview ) { // hidden under the sheet view
			echo '<section class="ct-view"><div id="ct-diagrams" class="ct-diag"></div></section></main>';
		} else { // the preview is the printable sheet itself, as Print / Save PDF makes it
			$song = isset( $_GET['song'] ) ? absint( $_GET['song'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- the sheet checks access itself
			echo '<section class="ct-view"><iframe id="ct-sheetframe" title="' . esc_attr__( 'Chord sheet preview', 'songpress' ) . '" src="' . esc_url( self::url() . '&sheet=1&nobar=1' . ( $song ? '&song=' . $song : '' ) ) . '"></iframe></section></main>';
		}
		if ( ! $sheetview ) { // the chord diagram editor
			echo '<dialog id="ct-dged" class="ct-dged" aria-labelledby="ct-dgname"><form method="dialog"><h3 id="ct-dgname"></h3><div id="ct-dggrid"></div>'
				. '<label class="ct-dgbase">' . esc_html__( 'Starting fret', 'songpress' ) . ' <button type="button" class="ct-b" data-dgbase="-1" aria-label="' . esc_attr__( 'Lower', 'songpress' ) . '">&minus;</button><output id="ct-dgbase">1</output><button type="button" class="ct-b" data-dgbase="1" aria-label="' . esc_attr__( 'Higher', 'songpress' ) . '">+</button></label>'
				. '<p class="ct-dgnote">' . esc_html__( 'Tap a fret to put a finger there, and tap it again to lift it. Tap above the nut to switch a string between open (o) and not played (x).', 'songpress' ) . '</p><p class="ct-dgtones" id="ct-dgtones" aria-live="polite"></p>'
				. '<div class="ct-dgbtns"><button class="ct-b ct-go" value="save">' . esc_html__( 'Save to chart', 'songpress' ) . '</button><button class="ct-b" value="reset" id="ct-dgreset">' . esc_html__( 'Back to the standard shape', 'songpress' ) . '</button><button class="ct-b" value="cancel">' . esc_html__( 'Cancel', 'songpress' ) . '</button></div></form></dialog>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div id="ct-plainbox" class="ct-modal" hidden><div><textarea id="ct-plain" readonly rows="18"></textarea><p>' . $b( 'closeplain', 'Close' ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<footer class="ct-foot">' . wp_kses_post( songpress_public_donate_link() ) . '</footer>';
		echo '<script>window.SP_SHEET=' . wp_json_encode( self::sheet_config(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON.
		// sheet-edit lets the sheet be typed in, and sheet-link, on the page around it, keeps the chart in step.
		foreach ( array( 'chordpro-tags', 'chordpro-markup', 'chord-shapes', 'chordpro-parts', $sheetview ? 'sheet-edit' : 'sheet-link', 'chordtool' ) as $js ) {
			echo '<script src="' . esc_url( SONGPRESS_URL . 'assets/' . $js . '.js?v=' . songpress_asset_ver( $js . '.js' ) ) . '"></script>';
		}
		if ( $ph ) {
			echo '<script>window.SP_PHOTO=' . wp_json_encode( $ph ) . ';</script><script src="' . esc_url( SONGPRESS_URL . 'assets/photochart.js?v=' . songpress_asset_ver( 'photochart.js' ) ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON and own URL.
		}
		if ( $tr ) {
			echo '<script>window.SP_TR=' . wp_json_encode( Songpress_Transcriber::config() ) . ';</script><script src="' . esc_url( SONGPRESS_URL . 'assets/transcriber-core.js?v=' . SONGPRESS_VERSION ) . '"></script><script src="' . esc_url( SONGPRESS_URL . 'assets/transcriber.js?v=' . SONGPRESS_VERSION ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON and own URLs.
		}
		echo '</body></html>';
		exit;
	}

	private static function css() {
		return ':root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#12172B;color:#F4F6FF;font:15px/1.5 Archivo,system-ui,-apple-system,Segoe UI,sans-serif}'
			. '.ct-top{display:flex;align-items:center;gap:12px;padding:12px 18px;border-bottom:1px solid #2A3254;flex-wrap:wrap}.ct-top h1{margin:0;font:400 34px/1 "Bebas Neue",Archivo,sans-serif;letter-spacing:.02em;text-transform:uppercase}.ct-note{color:#B4BCD8;font-size:13px}'
			. '.ct-bar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;padding:8px 18px}.ct-bar label{font-size:13px;color:#D5DBEF}.ct-sep{width:1px;height:22px;background:#2A3254;margin:0 4px}'
			. '.ct-hb{padding:10px 18px;border-bottom:1px solid #2A3254;gap:14px}.ct-hnote{font-size:13px}.ct-tools{margin:10px 18px 0;padding:5px 8px;gap:2px;background:#1A2140;border:1px solid #2A3254;border-radius:0;box-shadow:0 1px 0 rgba(255,255,255,.03) inset}.ct-tools .ct-sep{height:22px;margin:0 8px;background:#2A3254}.ct-tools .ct-b.ct-ib{background:transparent;border:0;border-radius:0;color:#D5DBEF;min-width:34px;height:34px}.ct-tools .ct-b.ct-ib:hover{background:#39436E;color:#f5a524}.ct-tools .ct-b.ct-ib:active{background:#46527F}.ct-tools label.ct-ib{cursor:pointer}.ct-tools label:not(.ct-b){padding:0 8px;color:#D5DBEF;font-size:15px;height:34px;border-radius:0;cursor:pointer}.ct-tools label:not(.ct-b):hover{background:#39436E;color:#f5a524}.ct-tools+.ct-sub{margin:0 18px 10px;padding:6px 12px;background:#17131d;border:1px solid #2A3254;border-top:0;border-radius:0 0 10px 10px;gap:16px}.ct-h{margin:0 4px 0 0;font-size:20px;font-weight:600}.ct-b.ct-ib{display:inline-flex;align-items:center;justify-content:center;gap:3px;min-width:36px;height:36px;padding:0 9px}.ct-ib small{font-size:10px;font-weight:600;color:#B4BCD8}.ct-ib:hover small{color:inherit}.ct-hb label{display:inline-flex;align-items:center;gap:4px;font-size:16px}'
			. '.ct-b{background:#232B4D;color:#F4F6FF;border:1px solid #56618F;border-radius:0;padding:.42em 12px .32em;font:400 17px/1.15 "Bebas Neue",Archivo,sans-serif;letter-spacing:.04em;text-transform:uppercase;cursor:pointer}.ct-b:hover{border-color:#f5a524;color:#f5a524}.ct-busy{opacity:.5;pointer-events:none}.ct-bad{color:#ff8f80}@media (hover:hover) and (pointer:fine){.ct-cam{display:none!important}}'
			. '.ct-drop{display:none;align-items:center;gap:12px;margin:0 0 10px;padding:12px 14px;border:2px dashed #56618F;background:#1A2140;color:#D5DBEF;cursor:pointer}.ct-drop svg{flex:none;width:26px;height:26px;color:#f5a524}.ct-drop b,.ct-drop small{display:block}.ct-drop b{font-size:14px;line-height:1.3}.ct-drop small{margin-top:2px;font-size:12px;line-height:1.35;color:#B4BCD8}.ct-drop:hover,.ct-drop.over{border-color:#f5a524}.ct-drop.over{background:#33344A;color:#f5a524}@media (hover:hover) and (pointer:fine){.ct-drop{display:flex}}' // only where files can be dragged: a phone keeps its two buttons
			. '.ct-main{display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:8px 18px 24px}@media(max-width:860px){.ct-main{grid-template-columns:1fr}}'
			. '.ct-dgpanel{display:flex;flex-direction:column;gap:5px;margin-top:10px;padding:8px;background:#1A2140;border:1px solid #2A3254;border-radius:0}.ct-dghint{font-size:11.5px;opacity:.65}.ct-dgpanel .ct-diag{margin-top:2px;gap:6px}.ct-dg{margin:0;padding:3px;background:#222A49;border:1px solid #2A3254;border-radius:0;cursor:pointer;color:inherit;font:inherit}.ct-dg:hover,.ct-dg:focus-visible{border-color:#f5a524;outline:none}.ct-dg.ct-dgown{border-color:#f5a524}.ct-dg svg{display:block}.ct-dged{background:#1A2140;color:#F4F6FF;border:1px solid #2A3254;border-radius:0;padding:16px 18px;max-width:340px}.ct-dged::backdrop{background:rgba(0,0,0,.55)}.ct-dged h3{margin:0 0 6px;font-size:18px}#ct-dggrid svg{display:block;margin:0 auto;touch-action:manipulation}#ct-dggrid .hit{fill:transparent;cursor:pointer}#ct-dggrid .hit:hover{fill:#f5a52422}.ct-dgbase{display:flex;align-items:center;justify-content:center;gap:8px;margin:8px 0;font-size:13px}.ct-dgbase output{min-width:2ch;text-align:center;font-weight:700}.ct-dgnote{font-size:12px;opacity:.7;margin:6px 0}.ct-dgtones{font-size:12px;margin:4px 0 10px;color:#f5a524}.ct-dgbtns{display:flex;flex-wrap:wrap;gap:6px}'
			. '.ct-tbar{margin:10px 18px 0;padding:5px 6px;gap:0;background:#1A2140;border:1px solid #2A3254;border-radius:0;align-items:stretch}.ct-grp{display:flex;gap:2px;align-items:stretch;padding:0 6px;border-left:1px solid #2A3254}.ct-grp:first-child{border-left:0;padding-left:0}.ct-tb{position:relative;display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;min-width:52px;padding:6px 7px 5px;background:transparent;border:0;border-radius:0;color:#D5DBEF;font:inherit;line-height:1;cursor:pointer;-webkit-user-select:none;user-select:none}.ct-tb:hover{background:#39436E;color:#f5a524}.ct-tb:active{background:#46527F}.ct-tb:focus-visible,.ct-tog:has(input:focus-visible){outline:2px solid #f5a524;outline-offset:1px}.ct-tb svg{width:20px;height:20px}.ct-cap{font-size:10.5px;font-weight:600;white-space:nowrap}.ct-ic{font-size:19px;line-height:20px;height:20px}.ct-bar label.ct-tb{font-size:inherit;color:#D5DBEF}.ct-bar label.ct-tb:hover{color:#f5a524}.ct-tog input{position:absolute;opacity:0;width:1px;height:1px;pointer-events:none}.ct-tog:has(input:checked){background:#33344A;color:#f5a524}.ct-tb.ct-danger:hover{background:#3a1f22;color:#ff8a7a}.ct-tbar+.ct-sub{margin:0 18px 10px;padding:5px 12px;background:#17131d;border:1px solid #2A3254;border-top:0;border-radius:0 0 12px 12px;min-height:8px}@media(max-width:640px){.ct-tbar{margin:8px 8px 0}.ct-tbar+.ct-sub{margin:0 8px 8px}.ct-tb{min-width:38px;padding:7px 6px}.ct-cap{display:none}.ct-grp{padding:0 3px}}'
			. '.ct-main.ct-3col{grid-template-columns:minmax(0,1fr) 190px minmax(0,1.15fr);gap:12px}.ct-3col #ct-text{font-size:12.5px;line-height:1.45}.ct-3col .ct-help,.ct-3col .sp-cpref{font-size:12px}.ct-pal{min-width:0}.ct-pal .sp-secpal-who select{width:100%}.ct-pal .sp-secpal{position:sticky;top:8px;max-height:calc(100vh - 16px);overflow:auto;flex-direction:column;align-items:stretch;flex-wrap:nowrap;gap:5px;padding:8px;background:#1A2140;border:1px solid #2A3254;border-radius:0}.ct-pal .sp-secpal-chip{text-align:center;font-size:12.5px;padding:4px 8px}.ct-pal .sp-secpal-hint{flex-basis:auto;font-size:11.5px}.ct-pal .sp-secpal-row{gap:4px}.ct-pal .sp-secpal-code{text-align:left;font-size:11px;padding:2px 6px;word-break:break-all}#ct-sheetframe{display:block;width:100%;height:900px;border:0;border-radius:0;background:#39436E}'
			. '@media(min-width:861px){.ct-3col #ct-text{position:sticky;top:8px;max-height:calc(100vh - 16px)}}' // the code stays in view while the sheet scrolls
			. '@media(max-width:860px){.ct-main.ct-3col{grid-template-columns:1fr}.ct-pal .sp-secpal{position:static;max-height:none;flex-direction:row;flex-wrap:wrap;align-items:center}.ct-pal .sp-secpal-hint,.ct-pal .sp-secpal-all{flex-basis:100%}}'
			. '#ct-text{width:100%;min-height:62vh;background:#222A49;color:#F4F6FF;border:1px solid #2A3254;border-radius:0;padding:12px;font:14px/1.5 ui-monospace,Menlo,Consolas,monospace;resize:vertical}.ct-help{color:#B4BCD8;font-size:12.5px}'
			. '.cl{display:flex;flex-wrap:wrap;margin:0;align-items:flex-end}.cb{display:inline-flex;flex-direction:column;white-space:pre}'
			. '.ct-diag{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}.ct-diag figure{margin:0;background:#222A49;border:1px solid #2A3254;border-radius:0;padding:4px}.db{stroke:#f5a524;stroke-width:6;stroke-linecap:round}.ds{stroke:#6a6275;stroke-width:1}.ds.nut{stroke:#ece7f0;stroke-width:2}.dd{fill:#f5a524}.do{fill:none;stroke:#ece7f0}.dx{fill:#B4BCD8;font-size:9px}.dn{fill:#F4F6FF;font-size:11px;font-weight:700}'
			. '.ct-modal{position:fixed;inset:0;background:rgba(0,0,0,.7);display:flex;align-items:center;justify-content:center;padding:18px}.ct-modal[hidden]{display:none}.ct-modal>div{background:#1A2140;border:1px solid #2A3254;border-radius:0;padding:14px;width:min(720px,100%)}.ct-modal textarea{width:100%;background:#222A49;color:#F4F6FF;border:1px solid #2A3254;border-radius:0;font:14px ui-monospace,Menlo,monospace;padding:10px}'
			. '.ct-go{background:#f5a524;color:#14182B;border-color:#f5a524}.ct-go:hover{background:#ffb83d;color:#14182B}.ct-embed .ct-top,.ct-embed .ct-foot{display:none}.ct-embed #ct-text{min-height:56vh}'
			. '.ct-trgrid{display:grid;grid-template-columns:1fr 1fr;gap:14px 22px}.ct-trgrid .ct-full{grid-column:1/-1}.ct-step{min-width:0}.ct-step textarea{width:100%}@media(max-width:900px){.ct-trgrid{grid-template-columns:1fr}}'
			. '#tr-wq{background:#222A49;color:#F4F6FF;border:1px solid #2A3254;border-radius:0;padding:8px 10px;font:14px/1.3 Archivo,system-ui,sans-serif}.ct-tr{margin:8px 18px;padding:12px 14px;border:1px solid #2A3254;border-radius:0;background:#1A2140}.ct-tr h2{margin:0 0 6px;font:400 24px/1.1 "Bebas Neue",Archivo,sans-serif;letter-spacing:.04em;text-transform:uppercase;color:#f5a524}.ct-tr .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:8px 0}.ct-tr input[type=text],.ct-tr input[type=password],.ct-tr textarea{background:#222A49;color:#F4F6FF;border:1px solid #2A3254;border-radius:0;padding:7px 9px;font:inherit;font-size:14px}.ct-tr textarea{width:100%;min-height:110px}.ct-tr small,.ct-tr .msg{color:#B4BCD8;font-size:12.5px}.ct-tr .msg.err{color:#ff8f8f}.ct-tr .msg.ok{color:#8fe3a0}.ct-tr progress{width:200px}.ct-tr audio{width:100%;max-width:560px}.ct-tr a{color:#f5a524}.ct-chips{display:flex;flex-wrap:wrap;gap:5px;margin:6px 0}.ct-chip{background:#232B4D;border:1px solid #2A3254;border-radius:0;padding:2px 9px;font-size:12.5px;cursor:pointer;color:#F4F6FF}.ct-chip:hover{border-color:#f5a524}.ct-chip.on{border-color:#f5a524;color:#f5a524}.ct-lines{max-height:200px;overflow:auto;font-size:13px;margin:6px 0}.ct-lines div{padding:2px 6px;border-radius:0;cursor:pointer}.ct-lines div.cur{background:#2A3254}.ct-lines b{color:#f5a524;margin-right:8px;font-weight:600;font-variant-numeric:tabular-nums}.ct-tr details{margin-top:8px}.ct-tr summary{cursor:pointer;font-weight:600;font-size:13px}'
			. '.ct-wl{list-style:none;margin:2px 0 8px;padding:4px;max-height:260px;overflow:auto;border:1px solid #2A3254;border-radius:0;background:#222A49}.ct-wl button{display:flex;gap:10px;width:100%;text-align:left;background:none;border:0;color:#F4F6FF;font:inherit;padding:7px 8px;border-radius:0;cursor:pointer}.ct-wl button:hover{background:#232B4D}.ct-wl b{min-width:5.5em;color:#f5a524;font-variant-numeric:tabular-nums}.ct-wl .none{padding:7px 8px;color:#B4BCD8}.ct-foot{text-align:center;padding:12px;font-size:13px}.ct-foot a{color:#f5a524}'
			. '#ct-sheet .sh-gr{display:flex;margin:0 0 2pt;font-size:9.5pt;line-height:1.35;color:#000;white-space:pre}#ct-sheet .sh-gr .gb{flex:none;width:8pt;text-align:center}#ct-sheet .sh-gr .gb sup{margin-left:1pt;font-size:6.5pt}#ct-sheet .sh-gr .gc{flex:none;font-weight:700}#ct-sheet .sh-gr .gs{flex:none}#ct-sheet .sh-gr .gm{flex:none;overflow:hidden;font-size:8.5pt}#ct-sheet .sh-gr .gm:only-child{white-space:pre-wrap;flex:1}'
			. '#ct-sheet .sh-img{margin:2pt 0 6pt}#ct-sheet .sh-img img{max-width:100%;vertical-align:top}#ct-sheet .sh-text{margin:0 0 4pt;font-size:9.5pt;white-space:pre-wrap;color:#000}#ct-sheet .sh-sub{margin:0 0 2pt;font-size:8.5pt;color:#333}#ct-sheet .cb i.an{font-weight:400;font-style:italic}'
			. '#ct-sheet .sh-song h1{margin:0 0 3pt;font-size:19pt;font-weight:700;color:#000}#ct-sheet .sh-song .sh-mt{margin-bottom:12pt}#ct-sheet .sh-chd{display:flex;flex-wrap:wrap;gap:6px 4px;margin:4pt 0}#ct-sheet .sh-chd figure{margin:0;width:60px}#ct-sheet .sh-chd svg{display:block}@media screen{body.ct-narrow #ct-sheet .sh-gr{flex-wrap:wrap}}'
			. '#ct-sheet .sh-tab{margin:0 0 4pt;font-family:Menlo,Consolas,monospace;line-height:1.3;white-space:pre;color:#000}'
			. '.sp-cpref{margin:10px 0;font-size:13px}.sp-cpref summary{cursor:pointer;font-weight:600}.sp-cpref h4{margin:12px 0 4px;font-size:12px;text-transform:uppercase;letter-spacing:.06em;opacity:.7}.sp-cpref dl{margin:0}.sp-cpref dt{margin-top:6px}.sp-cpref dd{margin:2px 0 0;opacity:.8}.sp-cpref-hint{margin:6px 0;opacity:.7}.sp-cpref-ins{font:12px ui-monospace,Menlo,monospace;padding:3px 7px;border-radius:0;border:1px solid #f5a52466;background:transparent;color:inherit;cursor:pointer}.sp-cpref-short{opacity:.8}#ct-sheet{display:none}#ct-sheet .sh-head{position:relative;padding-right:150pt}#ct-sheet .sh-logo{position:absolute;right:0;top:0;max-width:140pt;max-height:44pt;object-fit:contain}#ct-sheet .sh-head h1{font-size:19pt;margin:0 0 3pt;font-weight:700;color:#000}#ct-sheet .sh-by{margin:0 0 2pt;font-size:8.5pt;color:#333}#ct-sheet .sh-credit{margin:0 0 2pt;font-size:8.5pt;color:#333}#ct-sheet .sh-credit b{margin-right:5pt;font-size:7.5pt;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#000}#ct-sheet .sh-cols.sh-has-rail{grid-template-columns:1fr 1fr 62px;column-gap:22pt}#ct-sheet .sh-cols.sh-rail2w{grid-template-columns:1fr 1fr 128px}#ct-sheet .sh-rail{display:flex;flex-wrap:wrap;gap:6px 4px;align-content:flex-start}#ct-sheet .sh-rail figure{margin:0;width:60px}#ct-sheet .sh-rail svg{display:block}#ct-sheet .ds{stroke:#555;stroke-width:.8}#ct-sheet .ds.nut{stroke:#000;stroke-width:2.2}#ct-sheet .dd{fill:#000}#ct-sheet .db{stroke:#000;stroke-width:6;stroke-linecap:round}#ct-sheet .do{fill:none;stroke:#000;stroke-width:1}#ct-sheet .dx{fill:#000;font:8px Arial}#ct-sheet .dn{fill:#000;font:700 10px Arial}#ct-sheet .sh-head{margin:0 0 26pt}#ct-sheet .sh-head>p:last-child{margin-bottom:0}#ct-sheet .sh-mt{margin:0;font-size:8.5pt;font-weight:700;color:#000}#ct-sheet .sh-cols{display:grid;grid-template-columns:1fr 1fr;column-gap:36pt;align-items:start}#ct-sheet .sh-col{min-width:0}#ct-sheet .sh-sec.sh-break{break-after:column}#ct-sheet .sh-sec{display:block;break-inside:avoid;margin:0 0 16pt}#ct-sheet .sh-sec h4{margin:0 0 4pt;font-size:8.5pt;font-weight:700;letter-spacing:0;color:#000}#ct-sheet .cl{display:flex;flex-wrap:wrap;align-items:flex-end;margin:0}#ct-sheet .cb{display:inline-flex;flex-direction:column;white-space:pre}#ct-sheet .cb i{font-style:normal;font-weight:700;color:#000;font-size:9.5pt;min-height:1.2em}#ct-sheet .cb i{padding-right:.55em}#ct-sheet .cb b{font-weight:400;font-size:9.5pt;color:#000}#ct-sheet .gap{height:5pt}#ct-sheet .sh-note{margin:2pt 0;font-size:8.5pt;font-style:italic}#ct-sheet .sh-note.sh-box{display:inline-block;font-style:normal;border:1px solid #000;padding:1pt 5pt}#ct-sheet .sh-foot{text-align:center;font-size:7.5pt;font-weight:700;color:#000}#ct-sheet .sh-page{position:relative;height:9.9in;box-sizing:border-box}#ct-sheet .sh-page.sh-tall{height:auto;min-height:9.9in}#ct-sheet .sh-page>.sh-foot{position:absolute;left:0;right:0;bottom:0;margin:0}#ct-sheet .sh-page+.sh-page{margin-top:1.1in}#ct-sheet .sh-page+.sh-page::before{content:"";position:absolute;left:-58px;right:-58px;top:calc(-.5in - 6px);height:12px;background:#1A2140}@media print{#ct-sheet .sh-page+.sh-page{margin-top:0;break-before:page;page-break-before:always}#ct-sheet .sh-page+.sh-page::before{display:none}}.ct-sheetview>*:not(.ct-sv-bar):not(#ct-sheetbox):not(script){display:none!important}.ct-sheetview{background:#1A2140}.ct-sv-bar{display:flex;gap:10px;align-items:center;padding:8px 10px;flex-wrap:wrap}#ct-sheetbox{position:relative;margin:0 8px 12px;overflow:hidden}.ct-sheetview #ct-sheet{display:block;position:absolute;left:0;top:0;width:816px;min-height:1056px;box-sizing:border-box;padding:48px 58px 57.6px;background:#fff;color:#000;font:11pt/1.25 Arial,Helvetica,sans-serif;transform-origin:0 0;box-shadow:0 2px 12px rgba(0,0,0,.5)}@media screen{body.ct-narrow #ct-sheet{position:relative!important;width:auto!important;min-height:0!important;padding:18px 16px 56px!important}body.ct-narrow #ct-sheet .sh-cols{column-count:1}body.ct-narrow #ct-sheet .sh-head{padding-right:0}body.ct-narrow #ct-sheet .sh-logo{position:static;display:block;margin:0 0 8px;max-height:40px}body.ct-narrow #ct-sheet .sh-page{height:auto;min-height:0;padding-bottom:0!important}body.ct-narrow #ct-sheet .sh-page>.sh-foot{position:static}body.ct-narrow #ct-sheet .sh-page+.sh-page{margin-top:40px}body.ct-narrow #ct-sheet .sh-page+.sh-page::before{left:-16px;right:-16px;top:-26px}body.ct-narrow #ct-sheet .sh-foot{margin-top:18px}}@media print{body.ct-printing.ct-sheetview>#ct-sheetbox{display:block!important}.ct-sheetview{background:#fff}.ct-sv-bar{display:none!important}.ct-sheetview #ct-sheetbox{margin:0;height:auto!important;overflow:visible}.ct-sheetview #ct-sheet{position:static;width:auto;min-height:0;padding:0;box-shadow:none;transform:none!important}}@media print{@page{size:letter;margin:.5in .6in}body.ct-printing>*:not(#ct-sheet){display:none!important}body.ct-printing{background:#fff;color:#000;font:11pt/1.25 Arial,Helvetica,sans-serif}body.ct-printing #ct-sheet{display:block;color:#000;font-family:Arial,Helvetica,sans-serif;padding:0}}@media print{body{background:#fff;color:#000}.ct-top,.ct-bar,.ct-edit,.ct-foot,.ct-modal{display:none!important}.ct-main{display:block;padding:0}.ct-diag figure{background:#fff;border-color:#999}.ds{stroke:#444}.dd{fill:#000}.dn,.dx{fill:#000}.do{stroke:#000}}';
	}
}
