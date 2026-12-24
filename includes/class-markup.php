<?php
/**
 * ChordPro's text markup in PHP: <b>, <i>, <u>, <s>, <sub>, <sup>, <big>, <small>, <tt> and <span …> in words, comments, headings
 * and chords, as chordpro.org has them. The same reading and drawing as assets/chordpro-markup.js. Never puts out a chart's own HTML:
 * what is drawn is a span with a style made here.
 */
defined( 'ABSPATH' ) || exit;

class Songpress_Markup {

	const TAG    = '/<\s*(\/?)\s*([-\w]+)((?:\s[^>]*|\/)?)>/'; // "I <3 you" is not one
	const STEP   = array( 'xx-small' => 0.41, 'x-small' => 0.51, 'small' => 0.8, 'smaller' => 0.8, 'medium' => 1, 'large' => 1.25, 'larger' => 1.25, 'x-large' => 1.56, 'xx-large' => 1.95 );
	const FAMILY = array( 'sans' => 'Arial,Helvetica,sans-serif', 'sans-serif' => 'Arial,Helvetica,sans-serif', 'serif' => "Times,'Times New Roman',serif", 'monospace' => 'Menlo,Consolas,monospace', 'mono' => 'Menlo,Consolas,monospace' );
	const PLAIN  = array(
		'b'      => 'font-weight:700',
		'strong' => 'font-weight:700',
		'i'      => 'font-style:italic',
		'emp'    => 'font-style:italic',
		'u'      => 'text-decoration:underline',
		's'      => 'text-decoration:line-through',
		'sub'    => 'font-size:.8em;position:relative;top:.3em',
		'sup'    => 'font-size:.8em;position:relative;top:-.3em',
		'big'    => 'font-size:1.25em',
		'small'  => 'font-size:.8em',
		'tt'     => 'font-family:Menlo,Consolas,monospace',
	);

	/** The words with the markup taken off. Pure. */
	public static function strip( $s ) {
		return preg_replace( self::TAG, '', (string) $s );
	}

	/** The words as HTML. $open holds the tags still open, and goes from one piece of a line to the next. Pure. */
	public static function html( $s, &$open = array() ) {
		$out  = '';
		$last = 0;
		$s    = (string) $s;
		preg_match_all( self::TAG, $s, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $all as $m ) {
			$out .= self::piece( substr( $s, $last, $m[0][1] - $last ), $open );
			$last = $m[0][1] + strlen( $m[0][0] );
			$name = strtolower( $m[2][0] );
			if ( preg_match( '/\/\s*$/', $m[3][0] ) ) {
				continue; // <sym …/>, <img …/>, <strut/>
			}
			if ( '' === $m[1][0] ) {
				$open[] = array( $name, self::css( $name, $m[3][0] ) );
			} elseif ( $open && end( $open )[0] === $name ) {
				array_pop( $open );
			}
		}
		return $out . self::piece( substr( $s, $last ), $open );
	}

	private static function piece( $s, $open ) {
		if ( '' === $s ) {
			return '';
		}
		$css = array_filter( array_column( $open, 1 ) );
		return implode( '', array_map( function ( $c ) { return '<span style="' . $c . '">'; }, $css ) ) . htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ) . str_repeat( '</span>', count( $css ) );
	}

	/** The style of a tag: only what is listed here, so an attribute can never carry anything else. Pure. */
	private static function css( $name, $attrs ) {
		if ( 'span' !== $name ) {
			return self::PLAIN[ $name ] ?? '';
		}
		$out = array();
		preg_match_all( '/([-\w]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|(\S+))/', $attrs, $all, PREG_SET_ORDER );
		foreach ( $all as $a ) {
			$k = strtolower( $a[1] );
			$v = trim( end( $a ) );
			$l = strtolower( $v );
			$c = preg_match( '/^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{3,20})$/i', $v );
			if ( preg_match( '/^(foreground|fgcolor|colou?r)$/', $k ) ) {
				$out[] = $c ? 'color:' . $v : '';
			} elseif ( 'background' === $k || 'bgcolor' === $k ) {
				$out[] = $c ? 'background:' . $v : '';
			} elseif ( 'size' === $k || 'font_size' === $k ) {
				$out[] = isset( self::STEP[ $l ] ) ? 'font-size:' . self::STEP[ $l ] . 'em' : ( preg_match( '/^(\d+(?:\.\d+)?)(pt|%)?$/', $v, $x ) ? 'font-size:' . $x[1] . ( $x[2] ?? 'pt' ) : '' );
			} elseif ( in_array( $k, array( 'face', 'font_face', 'font_family' ), true ) ) {
				$out[] = isset( self::FAMILY[ $l ] ) ? 'font-family:' . self::FAMILY[ $l ] : '';
			} elseif ( 'weight' === $k || 'font_weight' === $k ) {
				$out[] = in_array( $l, array( 'bold', 'normal' ), true ) ? 'font-weight:' . ( 'bold' === $l ? 700 : 400 ) : '';
			} elseif ( 'style' === $k || 'font_style' === $k ) {
				$out[] = in_array( $l, array( 'italic', 'oblique', 'normal' ), true ) ? 'font-style:' . $l : '';
			} elseif ( 'underline' === $k ) {
				$out[] = in_array( $l, array( 'single', 'double' ), true ) ? 'text-decoration:underline' . ( 'double' === $l ? ' double' : '' ) : '';
			} elseif ( 'overline' === $k ) {
				$out[] = in_array( $l, array( 'single', 'double' ), true ) ? 'text-decoration:overline' : '';
			} elseif ( 'strikethrough' === $k ) {
				$out[] = in_array( $l, array( 'true', '1' ), true ) ? 'text-decoration:line-through' : '';
			} elseif ( 'rise' === $k ) {
				$out[] = preg_match( '/^(-?\d+(?:\.\d+)?)%$/', $v, $x ) ? 'position:relative;top:' . ( -$x[1] / 100 ) . 'em' : '';
			}
		}
		return implode( ';', array_filter( $out ) );
	}

	/** A chart on its way into the catalog: cleaned as every other box is, except that ChordPro's own markup stays. */
	public static function clean( $s ) {
		$kept = array();
		$s    = preg_replace( '/[\x{E000}\x{E001}]/u', '', (string) $s ) ?? '';
		$s    = preg_replace_callback(
			'/<\/?(?:b|strong|i|emp|u|s|sub|sup|big|small|tt|span)\s*>|<(?:span|sym|img|strut)(?:\s[^<>{}\[\]]*|\/)>/i',
			function ( $m ) use ( &$kept ) {
				$kept[] = $m[0];
				return "\u{E000}" . ( count( $kept ) - 1 ) . "\u{E001}";
			},
			$s
		);
		return preg_replace_callback(
			'/\x{E000}(\d+)\x{E001}/u',
			function ( $m ) use ( $kept ) {
				return $kept[ (int) $m[1] ] ?? '';
			},
			sanitize_textarea_field( $s )
		);
	}
}
