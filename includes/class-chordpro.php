<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns ChordPro text into HTML with chords above the words. It only reads text: it never touches the database.
 * Each chord and the words after it sit in one small block, so lines wrap cleanly on a phone.
 */
class Songpress_ChordPro {
	private static function h( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * chordpro.org: one directive to a line. A line of tags such as "{time: 4/4} | {tempo: 76} | {key: G}", typed the way
	 * the sheet shows them, is read as those tags, one per line. Pure.
	 */
	public static function standard( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		foreach ( $lines as $i => $line ) {
			if ( preg_match( '/^\s*\{[^{}]*\}(?:[ \t]*\|?[ \t]*\{[^{}]*\})+\s*$/', $line ) && preg_match_all( '/\{[^{}]*\}/', $line, $m ) ) {
				$lines[ $i ] = implode( "\n", $m[0] );
			}
		}
		return implode( "\n", $lines );
	}

	/** Short codes and what they stand for. A bare {cb} is a column break and {cb: text} a comment box: see tag(). */
	const SHORT = array(
		't' => 'title', 'st' => 'subtitle', 'c' => 'comment', 'ci' => 'comment_italic', 'soc' => 'start_of_chorus', 'eoc' => 'end_of_chorus', 'sov' => 'start_of_verse', 'eov' => 'end_of_verse',
		'sob' => 'start_of_bridge', 'eob' => 'end_of_bridge', 'sot' => 'start_of_tab', 'eot' => 'end_of_tab', 'sog' => 'start_of_grid', 'eog' => 'end_of_grid', 'np' => 'new_page', 'npp' => 'new_physical_page',
		'colb' => 'column_break', 'col' => 'columns', 'ns' => 'new_song', 'g' => 'grid', 'ng' => 'no_grid', 'cf' => 'chordfont', 'cs' => 'chordsize', 'tf' => 'textfont', 'ts' => 'textsize',
	);
	const NOTES = array( 'comment', 'comment_italic', 'comment_box', 'highlight' );

	/**
	 * The tag a line holds, as chordpro.org reads it: array( name in full, value, for: false when it is for an instrument other
	 * than guitar ), or null when the line is words. A tag nobody knows has no name. The same as tag() in assets/chordpro-tags.js. Pure.
	 */
	public static function tag( $line ) {
		if ( ! preg_match( '/^\s*\{(.*)\}\s*$/', (string) $line, $m ) ) {
			return null;
		}
		$deep = 0;
		foreach ( str_split( $m[1] ) as $c ) { // {a} word {b} is not a tag
			$deep += '{' === $c ? 1 : ( '}' === $c ? -1 : 0 );
			if ( $deep < 0 ) {
				return null;
			}
		}
		if ( ! preg_match( '/^\s*(\w+)(?:-([\w-]+)(!)?)?\s*(?:(?::|\s)\s*(.*?))?\s*$/', $m[1], $d ) ) {
			return array( 'name' => '', 'value' => '', 'for' => true );
		}
		$name  = strtolower( $d[1] );
		$value = $d[4] ?? '';
		$sel   = strtolower( $d[2] ?? '' );
		if ( 'meta' === $name && preg_match( '/^([A-Za-z_]\w*)[\s:]+(.*)$/', $value, $mm ) ) { // {meta: composer Adam Page}
			$name  = strtolower( $mm[1] );
			$value = $mm[2];
		} elseif ( 'cb' === $name ) {
			$name = '' === $value ? 'column_break' : 'comment_box';
		} else {
			$name = self::SHORT[ $name ] ?? $name;
		}
		return array( 'name' => $name, 'value' => $value, 'for' => '' === $sel || ( 'guitar' === $sel ) !== ( '!' === ( $d[3] ?? '' ) ) );
	}

	/** A section's heading: label="Verse 1" (chordpro.org's way), or the older plain Verse 1; \n in it starts a new line. Pure. */
	public static function label( $value ) {
		$value = str_replace( array( "\u{201c}", "\u{201d}" ), '"', (string) $value );
		$attr  = '([A-Za-z_][\w:-]*)=("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|\S+)';
		if ( preg_match( '/^\s*' . $attr . '(?:\s+' . $attr . ')*\s*$/', $value ) ) {
			preg_match_all( '/' . $attr . '/', $value, $m, PREG_SET_ORDER );
			$value = '';
			foreach ( $m as $a ) {
				if ( 'label' === strtolower( $a[1] ) ) {
					$value = in_array( $a[2][0], array( '"', "'" ), true ) ? preg_replace( '/\\\\(["\'\\\\])/', '$1', substr( $a[2], 1, -1 ) ) : $a[2];
				}
			}
		}
		return str_replace( '\n', "\n", $value );
	}

	/**
	 * A chart, line by line: array( tag, value ) for a tag, array( text ) for words and chords (an empty line too), array( raw, text )
	 * for a line of guitar tab. Notes (# …) and what is for another instrument are left out. The same as read() in assets/chordpro-tags.js. Pure.
	 */
	public static function read( $text ) {
		$out  = array();
		$raw  = '';
		$skip = '';
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( '' !== $raw ) {
				$t = self::tag( $line );
				if ( ! $t || 'end_of_' . $raw !== $t['name'] ) {
					if ( '' === $skip ) {
						$out[] = array( 'raw' => $raw, 'text' => $line );
					}
					continue;
				}
			}
			if ( '' === $raw && preg_match( '/^\s*#/', $line ) ) {
				continue;
			}
			foreach ( explode( "\n", self::standard( $line ) ) as $l ) {
				$t = self::tag( $l );
				if ( ! $t ) {
					if ( '' === $skip ) {
						$out[] = array( 'text' => $l );
					}
					continue;
				}
				if ( 'end_of_' . $raw === $t['name'] ) {
					$raw = '';
				}
				if ( '' !== $skip ) {
					$skip = 'end_of_' . $skip === $t['name'] ? '' : $skip;
					continue;
				}
				$sec = 0 === strpos( $t['name'], 'start_of_' ) ? substr( $t['name'], 9 ) : '';
				if ( 'tab' === $sec ) {
					$raw = $sec;
				}
				if ( ! $t['for'] && 0 !== strpos( $t['name'], 'end_of_' ) ) {
					$skip = $sec;
					continue;
				}
				$out[] = array( 'tag' => $t['name'], 'value' => $t['value'] );
			}
		}
		return $out;
	}

	/** The heading of a section the chart gives none: start_of_pre_chorus is Pre chorus. Pure. */
	private static function section_name( $tag ) {
		return ucfirst( str_replace( '_', ' ', preg_replace( '/^start_of_/', '', $tag ) ) );
	}

	public static function render( $text ) {
		$out     = '';
		$section = false;
		$tab     = false;
		foreach ( self::read( $text ) as $e ) {
			if ( isset( $e['raw'] ) ) {
				$out .= ( $tab ? '' : '<pre class="sp-cp-tab">' ) . self::h( $e['text'] ) . "\n";
				$tab  = true;
				continue;
			}
			if ( $tab ) {
				$out .= '</pre>';
				$tab  = false;
			}
			if ( ! isset( $e['tag'] ) ) {
				$out .= '' === trim( $e['text'] ) ? '<div class="sp-cp-gap"></div>' : self::lyric_line( $e['text'] );
				continue;
			}
			$d   = $e['tag'];
			$arg = $e['value'];
			if ( 'title' === $d ) {
				$out .= '<h3 class="sp-cp-title">' . self::h( $arg ) . '</h3>';
			} elseif ( in_array( $d, array( 'subtitle', 'artist', 'author', 'authors', 'writer', 'writers', 'composer', 'lyricist' ), true ) ) {
				$out .= '<p class="sp-cp-sub">' . self::h( $arg ) . '</p>';
			} elseif ( in_array( $d, array( 'key', 'capo', 'tempo', 'time' ), true ) ) {
				$out .= '<span class="sp-cp-tag">' . self::h( ucfirst( $d ) . ' ' . $arg ) . '</span> ';
			} elseif ( in_array( $d, self::NOTES, true ) ) {
				$out .= '<p class="sp-cp-comment">' . self::h( $arg ) . '</p>';
			} elseif ( 'chorus' === $d ) { // repeat the chorus
				$l    = self::label( $arg );
				$out .= '<p class="sp-cp-comment">' . nl2br( self::h( '' !== trim( $l ) ? $l : 'Chorus' ), false ) . '</p>';
			} elseif ( 0 === strpos( $d, 'start_of_' ) ) {
				$l = self::label( $arg );
				if ( 'start_of_tab' !== $d ) {
					$kind    = in_array( $d, array( 'start_of_chorus', 'start_of_bridge' ), true ) ? substr( $d, 9 ) : 'verse';
					$out    .= ( $section ? '</div>' : '' ) . '<div class="sp-cp-' . $kind . '">';
					$section = true;
					$l       = '' !== $l || in_array( $d, array( 'start_of_chorus', 'start_of_verse', 'start_of_bridge' ), true ) ? $l : self::section_name( $d );
				}
				$out .= '' !== $l ? '<p class="sp-cp-label">' . nl2br( self::h( $l ), false ) . '</p>' : '';
			} elseif ( 0 === strpos( $d, 'end_of_' ) && 'end_of_tab' !== $d ) {
				$out    .= $section ? '</div>' : '';
				$section = false;
			}
		}
		if ( $tab ) {
			$out .= '</pre>';
		}
		if ( $section ) {
			$out .= '</div>';
		}
		return '<div class="sp-cp">' . $out . '</div>';
	}

	private static function lyric_line( $line ) {
		if ( false === strpos( $line, '[' ) ) {
			return '<div class="sp-cp-line"><span class="sp-cp-seg"><span class="sp-cp-ly">' . self::h( $line ) . '</span></span></div>';
		}
		$parts = preg_split( '/\[([^\]]*)\]/', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		// $parts: text, chord, text, chord, text ...
		if ( '' !== $parts[0] ) {
			$html .= '<span class="sp-cp-seg"><span class="sp-cp-ch">&nbsp;</span><span class="sp-cp-ly">' . self::h( $parts[0] ) . '</span></span>';
		}
		for ( $i = 1; $i < count( $parts ); $i += 2 ) {
			$words = $parts[ $i + 1 ] ?? '';
			$html .= '<span class="sp-cp-seg"><span class="sp-cp-ch">' . self::h( $parts[ $i ] ) . '</span><span class="sp-cp-ly">' . ( '' === $words ? '&nbsp;' : self::h( $words ) ) . '</span></span>';
		}
		return '<div class="sp-cp-line">' . $html . '</div>';
	}

	/* ---------- stepping down: ChordPro, then chords and lyrics, then lyrics ---------- */

	/** True for a line of nothing but chords, such as "G   D/F#  Em7". Pure. */
	public static function is_chord_line( $line ) {
		$t = preg_split( '/\s+/', trim( (string) $line ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $t ) {
			return false;
		}
		foreach ( $t as $x ) {
			if ( ! preg_match( '/^[A-G][#b]?(m|maj|min|dim|aug|sus|add|M)?\d*(sus\d|add\d|\+|°|ø)?(\/[A-G][#b]?)?$/', $x ) ) {
				return false;
			}
		}
		return true;
	}

	/** ChordPro to chords over words: each chord sits on the line above, at the column of the word it falls on. Pure. */
	public static function to_chords_lyrics( $text ) {
		$out = array();
		foreach ( self::read( $text ) as $e ) {
			if ( isset( $e['raw'] ) ) {
				$out[] = $e['text'];
				continue;
			}
			if ( isset( $e['tag'] ) ) {
				$k = $e['tag'];
				$l = str_replace( "\n", ' ', self::label( $e['value'] ) );
				if ( 'title' === $k ) {
					$out[] = $e['value'];
				} elseif ( in_array( $k, self::NOTES, true ) ) {
					$out[] = '[' . $e['value'] . ']';
				} elseif ( 'chorus' === $k ) {
					$out[] = '[' . ( '' !== $l ? $l : 'Chorus' ) . ']';
				} elseif ( 0 === strpos( $k, 'start_of_' ) && ( 'start_of_tab' !== $k || '' !== $l ) ) {
					$out[] = '[' . ( '' !== $l ? $l : self::section_name( $k ) ) . ']';
				}
				continue;
			}
			$line  = $e['text'];
			$parts = preg_split( '/\[([^\]]*)\]/', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
			$words = $parts[0];
			$chords = '';
			for ( $i = 1; $i < count( $parts ); $i += 2 ) {
				$chords = str_pad( $chords, strlen( $words ), ' ' ) . $parts[ $i ] . ' ';
				$words .= $parts[ $i + 1 ] ?? '';
			}
			if ( '' !== trim( $chords ) ) {
				$out[] = rtrim( $chords );
			}
			$out[] = $words;
		}
		return trim( implode( "\n", $out ) );
	}

	/** ChordPro to plain lyrics: no chords, no directives; sections become blank-line breaks. Pure. */
	public static function to_lyrics( $text ) {
		$out = array();
		foreach ( self::read( $text ) as $e ) {
			if ( ! isset( $e['tag'] ) && ! isset( $e['raw'] ) ) {
				$out[] = rtrim( preg_replace( '/\[[^\]]*\]/', '', $e['text'] ) );
			} elseif ( isset( $e['tag'] ) && preg_match( '/^(start|end)_of_/', $e['tag'] ) ) {
				$out[] = '';
			}
		}
		return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
	}

	/** Chords over words to plain lyrics: the chord lines and [Section] labels go. Pure. */
	public static function chords_lyrics_to_lyrics( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( self::is_chord_line( $line ) || preg_match( '/^\s*\[[^\]]*\]\s*$/', $line ) ) {
				if ( preg_match( '/^\s*\[/', $line ) ) {
					$out[] = '';
				}
				continue;
			}
			$out[] = rtrim( preg_replace( '/\[[^\]]*\]/', '', $line ) );
		}
		return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
	}
}

