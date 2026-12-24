<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-markup.php';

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
	/** What stands in these is kept as typed: tab and text blocks print, code for other programs (ABC, LilyPond, SVG) does not. */
	const RAW  = array( 'tab', 'abc', 'ly', 'svg', 'textblock' );
	const CODE = array( 'start_of_abc', 'start_of_ly', 'start_of_svg' );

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
	 * A chart, line by line: array( tag, value ) for a tag, array( text ) for words and chords (an empty line too), array( grid, text )
	 * for a row of a chord grid, array( raw, text ) for a line kept as typed, with raw the kind (tab, textblock, abc …). A line that
	 * ends in \ goes on in the next one. Notes (# …) and what is for another instrument are left out. Under a {transpose}, words,
	 * grids and comments also have by (the half steps) and flats. The same as read() in assets/chordpro-tags.js and follow() in
	 * assets/chord-shapes.js. Pure.
	 */
	public static function read( $text ) {
		$out  = array();
		$raw  = '';
		$skip = '';
		$grid = false;
		$put  = function ( $text ) use ( &$out, &$skip, &$grid ) {
			if ( '' === $skip ) {
				$out[] = $grid ? array( 'grid' => true, 'text' => $text ) : array( 'text' => $text );
			}
		};
		$ls = preg_split( '/\r\n|\r|\n/', (string) $text );
		for ( $n = 0; $n < count( $ls ); $n++ ) {
			$line = $ls[ $n ];
			if ( '' !== $raw ) {
				$t = self::tag( $line );
				if ( ! $t || 'end_of_' . $raw !== $t['name'] ) {
					if ( '' === $skip ) {
						$out[] = array( 'raw' => $raw, 'text' => $line );
					}
					continue;
				}
			}
			while ( '\\' === substr( $line, -1 ) ) {
				$line = substr( $line, 0, -1 );
				if ( $n + 1 >= count( $ls ) ) {
					break;
				}
				$line .= ltrim( $ls[ ++$n ] );
			}
			if ( '' === $raw && 0 === strpos( $line, '#' ) ) {
				continue;
			}
			foreach ( explode( "\n", self::standard( $line ) ) as $l ) {
				$t = self::tag( $l );
				if ( ! $t ) {
					$put( $l );
					continue;
				}
				if ( 'end_of_' . $raw === $t['name'] ) {
					$raw = '';
				}
				if ( '' !== $skip ) {
					$skip = 'end_of_' . $skip === $t['name'] ? '' : $skip;
					continue;
				}
				$end = 0 === strpos( $t['name'], 'end_of_' );
				$sec = 0 === strpos( $t['name'], 'start_of_' ) ? substr( $t['name'], 9 ) : '';
				if ( in_array( $sec, self::RAW, true ) ) {
					$raw = $sec;
				}
				if ( ! $t['for'] && ! $end ) {
					$skip = $sec;
					continue;
				}
				if ( '' !== $sec || $end ) {
					$grid = 'grid' === $sec;
				}
				$out[] = array( 'tag' => $t['name'], 'value' => $t['value'] );
			}
		}
		return self::follow( $out );
	}

	/* ---------- {transpose} ---------- */

	const STEP = array( 'C' => 0, 'B#' => 0, 'C#' => 1, 'Db' => 1, 'D' => 2, 'D#' => 3, 'Eb' => 3, 'E' => 4, 'Fb' => 4, 'F' => 5, 'E#' => 5, 'F#' => 6, 'Gb' => 6, 'G' => 7, 'G#' => 8, 'Ab' => 8, 'A' => 9, 'A#' => 10, 'Bb' => 10, 'B' => 11, 'Cb' => 11 );

	/** Each {transpose} goes on top of the ones before, an empty one takes the last away; down spells with flats, up with sharps, unless it ends in s, f or k (as the key asks). */
	private static function follow( $es ) {
		$st  = array();
		$key = 'C';
		foreach ( $es as $i => $e ) {
			$k = $e['tag'] ?? '';
			$v = trim( (string) ( $e['value'] ?? '' ) );
			if ( 'new_song' === $k ) {
				$st  = array();
				$key = 'C';
			} elseif ( 'key' === $k && '' !== $v ) {
				$key = $v;
			} elseif ( 'transpose' === $k && '' === $v ) {
				array_pop( $st );
			} elseif ( 'transpose' === $k && preg_match( '/^([-+]?\d+)(?:([s#]|\x{266f})|([fb]|\x{266d})|(k))?$/iu', $v, $m ) ) {
				$now  = $st ? end( $st ) : array( 0, '' );
				$way  = ! empty( $m[4] ) ? 'k' : ( ! empty( $m[3] ) ? 'f' : ( ! empty( $m[2] ) ? 's' : '' ) );
				$add  = (int) $m[1];
				$st[] = array( $now[0] + $add, $way ? $way : ( $now[1] ? $now[1] : ( $add < 0 ? 'f' : ( $add ? 's' : '' ) ) ) );
			}
			$x = $st ? end( $st ) : array( 0, '' );
			if ( $x[0] && ( isset( $e['grid'] ) || ( isset( $e['text'] ) && ! isset( $e['raw'] ) ) || in_array( $k, self::NOTES, true ) ) ) {
				$es[ $i ]['by']    = $x[0];
				$es[ $i ]['flats'] = 'f' === $x[1] || ( 'k' === $x[1] && self::flat_key( $key, $x[0] ) );
			}
		}
		return $es;
	}

	/** True when a key, moved by $by half steps, is one written with flats: F, Bb, Eb, Ab and Db, and their minors. */
	private static function flat_key( $key, $by ) {
		if ( ! preg_match( '/^\s*([A-Ga-g][#b]?)\s*(m(?!aj)|min)?/', $key, $m ) || ! isset( self::STEP[ ucfirst( $m[1] ) ] ) ) {
			return false;
		}
		return in_array( ( ( self::STEP[ ucfirst( $m[1] ) ] + $by + ( empty( $m[2] ) ? 0 : 3 ) ) % 12 + 12 ) % 12, array( 5, 10, 3, 8, 1 ), true );
	}

	/** One chord of an entry of read(), moved by its {transpose}; words stay as they are, and [*words over the line] lose their star. Pure. */
	private static function chord( $c, $e ) {
		if ( '*' === substr( $c, 0, 1 ) ) {
			return substr( $c, 1 );
		}
		if ( false !== strpos( $c, '<' ) ) { // [<b>Am</b>]: the name moves, its markup stays
			$name = Songpress_Markup::strip( $c );
			return $name === $c || '' === $name ? $c : str_replace( $name, self::chord( $name, $e ), $c );
		}
		$was = $c;
		$c   = str_replace( array( "\u{266f}", "\u{266d}" ), array( '#', 'b' ), $c );
		if ( empty( $e['by'] ) || ! preg_match( '/^(\s*\(?)([A-G][#b]?)([^\/]*(?:\/(?![A-G])[^\/]*)*)(?:\/([A-G][#b]?)(\)?\s*))?$/', $c, $m ) || preg_match( '/[^\W\d_]/u', preg_replace( '/maj|min|dim|aug|sus|add|alt|omit|dom|no|ma|mi|b(?=\d)|x(?=\d)|[mMoh]|\x{f8}|\x{394}/iu', '', $m[3] ) ) ) {
			return $was;
		}
		$to = function ( $n ) use ( $e ) {
			$scale = empty( $e['flats'] ) ? array( 'C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B' ) : array( 'C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B' );
			return $scale[ ( ( self::STEP[ $n ] + $e['by'] ) % 12 + 12 ) % 12 ];
		};
		return $m[1] . $to( $m[2] ) . $m[3] . ( isset( $m[4] ) ? '/' . $to( $m[4] ) . $m[5] : '' );
	}

	/** A row of a chord grid with its chords moved by its {transpose}: only what stands between the bars, and not in a row of strumming. Pure. */
	private static function grid_row( $e ) {
		$l = $e['text'];
		$a = strpos( $l, '|' );
		if ( empty( $e['by'] ) || false === $a || preg_match( '/^[^|]*\|[|.:]*s(\s|$)/i', $l ) ) {
			return $l;
		}
		$z = strrpos( $l, '|' );
		return substr( $l, 0, $a ) . preg_replace_callback(
			'/[^\s~|]+/',
			function ( $m ) use ( $e ) {
				return self::chord( $m[0], $e );
			},
			substr( $l, $a, $z - $a )
		) . substr( $l, $z );
	}

	/** The heading of a grid: {start_of_grid: shape="4x4" label="Intro"}, or the older {start_of_grid: 4x4 Intro}. Pure. */
	private static function grid_label( $value ) {
		return self::label( preg_replace( '/^\s*(?:\d+\+)?\d+(?:x\d+)?(?:\+\d+)?(?=[\s:]|$)[\s:]*/i', '', (string) $value ) );
	}

	/** The heading a start_of_ tag puts over its section: its label; with none, a made-up section has its name; null when it puts none. Pure. */
	public static function heading( $tag, $value ) {
		if ( 0 !== strpos( $tag, 'start_of_' ) || in_array( $tag, self::CODE, true ) ) {
			return null;
		}
		if ( 'start_of_grid' === $tag ) {
			return self::grid_label( $value );
		}
		$l = self::label( $value );
		return '' !== $l || in_array( $tag, array( 'start_of_chorus', 'start_of_verse', 'start_of_bridge', 'start_of_tab', 'start_of_textblock' ), true ) ? $l : self::section_name( $tag );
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
			if ( in_array( $e['raw'] ?? '', array( 'abc', 'ly', 'svg' ), true ) ) {
				continue; // code for another program
			}
			if ( isset( $e['raw'] ) || isset( $e['grid'] ) ) {
				$out .= ( $tab ? '' : '<pre class="sp-cp-tab">' ) . self::h( isset( $e['grid'] ) ? self::grid_row( $e ) : $e['text'] ) . "\n";
				$tab  = true;
				continue;
			}
			if ( $tab ) {
				$out .= '</pre>';
				$tab  = false;
			}
			if ( ! isset( $e['tag'] ) ) {
				$out .= '' === trim( $e['text'] ) ? '<div class="sp-cp-gap"></div>' : self::lyric_line( $e );
				continue;
			}
			$d   = $e['tag'];
			$arg = $e['value'];
			$l   = self::heading( $d, $arg );
			if ( 'title' === $d ) {
				$out .= '<h3 class="sp-cp-title">' . Songpress_Markup::html( $arg ) . '</h3>';
			} elseif ( in_array( $d, array( 'subtitle', 'artist', 'author', 'authors', 'writer', 'writers', 'composer', 'lyricist', 'arranger' ), true ) ) {
				$out .= '<p class="sp-cp-sub">' . Songpress_Markup::html( ( 'arranger' === $d ? 'Arr. ' : '' ) . $arg ) . '</p>';
			} elseif ( in_array( $d, array( 'key', 'capo', 'tempo', 'time' ), true ) ) {
				$out .= '<span class="sp-cp-tag">' . Songpress_Markup::html( ucfirst( $d ) . ' ' . $arg ) . '</span> ';
			} elseif ( in_array( $d, self::NOTES, true ) ) {
				$out .= '<p class="sp-cp-comment">' . Songpress_Markup::html( self::note( $e ) ) . '</p>';
			} elseif ( 'chorus' === $d ) { // repeat the chorus
				$c    = self::label( $arg );
				$out .= '<p class="sp-cp-comment">' . nl2br( Songpress_Markup::html( '' !== trim( $c ) ? $c : 'Chorus' ), false ) . '</p>';
			} elseif ( null !== $l ) {
				if ( ! in_array( substr( $d, 9 ), self::RAW, true ) ) {
					$kind    = in_array( $d, array( 'start_of_chorus', 'start_of_bridge' ), true ) ? substr( $d, 9 ) : 'verse';
					$out    .= ( $section ? '</div>' : '' ) . '<div class="sp-cp-' . $kind . '">';
					$section = true;
				}
				$out .= '' !== $l ? '<p class="sp-cp-label">' . nl2br( Songpress_Markup::html( $l ), false ) . '</p>' : '';
			} elseif ( 0 === strpos( $d, 'end_of_' ) && ! in_array( substr( $d, 7 ), self::RAW, true ) ) {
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

	/** A comment, with the chords in it moved by its {transpose}. */
	private static function note( $e ) {
		return preg_replace_callback(
			'/\[([^\]]+)\]/',
			function ( $m ) use ( $e ) {
				return '[' . ( '*' === $m[1][0] ? $m[1] : self::chord( $m[1], $e ) ) . ']';
			},
			$e['value']
		);
	}

	private static function lyric_line( $e ) {
		$line = $e['text'];
		if ( false === strpos( $line, '[' ) ) {
			return '<div class="sp-cp-line"><span class="sp-cp-seg"><span class="sp-cp-ly">' . Songpress_Markup::html( $line ) . '</span></span></div>';
		}
		$parts = preg_split( '/\[([^\]]*)\]/', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		$open  = array(); // markup may open before a chord and close after it
		// $parts: text, chord, text, chord, text ...
		if ( '' !== $parts[0] ) {
			$html .= '<span class="sp-cp-seg"><span class="sp-cp-ch">&nbsp;</span><span class="sp-cp-ly">' . Songpress_Markup::html( $parts[0], $open ) . '</span></span>';
		}
		for ( $i = 1; $i < count( $parts ); $i += 2 ) {
			$words = Songpress_Markup::html( $parts[ $i + 1 ] ?? '', $open );
			$html .= '<span class="sp-cp-seg"><span class="sp-cp-ch">' . Songpress_Markup::html( self::chord( $parts[ $i ], $e ) ) . '</span><span class="sp-cp-ly">' . ( '' === $words ? '&nbsp;' : $words ) . '</span></span>';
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
				if ( in_array( $e['raw'], array( 'tab', 'textblock' ), true ) ) {
					$out[] = $e['text'];
				}
				continue;
			}
			if ( isset( $e['grid'] ) ) {
				$out[] = self::grid_row( $e );
				continue;
			}
			if ( isset( $e['tag'] ) ) {
				$k          = $e['tag'];
				$e['value'] = Songpress_Markup::strip( $e['value'] );
				$l          = str_replace( "\n", ' ', (string) ( 'chorus' === $k ? self::label( $e['value'] ) : self::heading( $k, $e['value'] ) ) );
				if ( 'title' === $k ) {
					$out[] = $e['value'];
				} elseif ( 'new_song' === $k ) {
					$out[] = '';
				} elseif ( in_array( $k, self::NOTES, true ) ) {
					$out[] = '[' . self::note( $e ) . ']';
				} elseif ( 'chorus' === $k ) {
					$out[] = '[' . ( '' !== $l ? $l : 'Chorus' ) . ']';
				} elseif ( '' !== $l || in_array( $k, array( 'start_of_chorus', 'start_of_verse', 'start_of_bridge' ), true ) ) {
					$out[] = '[' . ( '' !== $l ? $l : self::section_name( $k ) ) . ']';
				}
				continue;
			}
			$line  = Songpress_Markup::strip( $e['text'] );
			$parts = preg_split( '/\[([^\]]*)\]/', $line, -1, PREG_SPLIT_DELIM_CAPTURE );
			$words = $parts[0];
			$chords = '';
			for ( $i = 1; $i < count( $parts ); $i += 2 ) {
				$chords = str_pad( $chords, strlen( $words ), ' ' ) . self::chord( $parts[ $i ], $e ) . ' ';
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
			if ( ! isset( $e['tag'] ) && ! isset( $e['raw'] ) && ! isset( $e['grid'] ) ) {
				$out[] = rtrim( Songpress_Markup::strip( preg_replace( '/\[[^\]]*\]/', '', $e['text'] ) ) );
			} elseif ( isset( $e['tag'] ) && preg_match( '/^((start|end)_of_|new_song$)/', $e['tag'] ) ) {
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
			$out[] = rtrim( Songpress_Markup::strip( preg_replace( '/\[[^\]]*\]/', '', $line ) ) );
		}
		return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
	}
}

