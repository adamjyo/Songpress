<?php
defined( 'ABSPATH' ) || exit;

/**
 * Names that are a tool, not a person or a company: Suno, the AI song maker. It is never listed as a performer, writer, producer,
 * publisher or label, wherever the name comes from: an audio file's name, a form, a session or a copy of a work.
 *
 * Only Suno itself counts, in the ways it gets written ("Suno AI", "suno.com", "made with Suno v4.5"). A name that only has those letters
 * in it ("Sunoo", "Kim Suno", "Suno Music") is somebody's own and is never touched.
 */
class Songpress_NotPeople {

	/** The whole of a name that is Suno. The same pattern runs here and in the browser, so it keeps to what both know. */
	const PATTERN = '^(?:(?:made|created|generated|written|composed|produced|performed|sung)\s+)?(?:(?:by|with|in|on|using|via)\s+)?(?:ai\s*[(:-]?\s*)?(?:https?:\/\/)?(?:www\.|app\.)?suno(?:[\s._-]*\(?(?:ai|com)\b\)?\/?)?(?:,?\s*inc\b\.?)?(?:\s+(?:app|studio|generator|music\s+generator|ai\s+music(?:\s+generator)?|bot|vocals?|vocalist|pro|premier))?(?:\s*\(?v?\d+(?:\.\d+)?\+?\)?)?\s*\)?$';

	/** What stands between two names written in one box. */
	const BETWEEN = '\s*[,;\/|+&]\s*|\s+-\s+|\s+(?:and|feat\.?|ft\.?|featuring|with|x)\s+';

	/** Pure: is this name the tool itself? */
	public static function is( $name ) {
		$s = preg_replace( '/[™®©"“”]+/u', '', (string) $name );
		$s = trim( (string) preg_replace( '/\s+/u', ' ', (string) $s ), " '.,;" );
		return 1 === preg_match( '/' . self::PATTERN . '/i', $s );
	}

	/**
	 * Pure: a name without the tool. '' when that is all it was, "Jo Lane" for "Jo Lane (Suno)" or "Jo Lane & Suno", and exactly what
	 * was given when the tool is not in it.
	 */
	public static function clean( $name ) {
		$name = (string) $name;
		if ( false === stripos( $name, 'suno' ) ) {
			return $name;
		}
		if ( self::is( $name ) ) {
			return '';
		}
		$cut = false;
		$s   = preg_replace_callback( '/\s*[(\[]([^()\[\]]*)[)\]]/u', function ( $m ) use ( &$cut ) {
			if ( ! self::is( $m[1] ) ) {
				return $m[0];
			}
			$cut = true;
			return '';
		}, $name );
		$s = preg_replace( '/\b(suno(?:\s+ai)?),\s*inc\b\.?/i', '$1', (string) $s ); // its comma is not one between two names
		$p = preg_split( '/(' . self::BETWEEN . ')/iu', trim( (string) $s ), -1, PREG_SPLIT_DELIM_CAPTURE ); // name, between, name, between, name
		for ( $i = 0; $i < count( (array) $p ); $i += 2 ) {
			if ( ! self::is( $p[ $i ] ) || ( isset( $p[ $i + 2 ] ) && preg_match( '/^the\b/i', $p[ $i + 2 ] ) ) ) { // "Suno & the Band" is a band
				continue;
			}
			array_splice( $p, $i ? $i - 1 : 0, 2 );
			$cut = true;
			$i  -= 2;
		}
		return $cut ? trim( implode( '', $p ) ) : $name;
	}

	/**
	 * People about to be saved on a work, without the tool. One that is already there stays as it is: the one-time pass (Songpress_NoSuno)
	 * leaves it only where money or a share hangs on it, and an ordinary save must not decide that.
	 * $rows: arrays with role and name. $there: the work's credits now.
	 */
	public static function rows( array $rows, $there = array() ) {
		$had = array();
		foreach ( (array) $there as $c ) {
			$had[ $c->role . '|' . strtolower( trim( (string) $c->name ) ) ] = 1;
		}
		$out  = array();
		$seen = array();
		foreach ( $rows as $r ) {
			$role = (string) ( $r['role'] ?? '' );
			$name = trim( (string) ( $r['name'] ?? '' ) );
			if ( ! isset( $had[ $role . '|' . strtolower( $name ) ] ) ) {
				$new = self::clean( $name );
				if ( $new !== $name ) {
					if ( '' === $new || isset( $seen[ $role . '|' . strtolower( $new ) ] ) ) {
						continue;
					}
					$r['name'] = $new;
					$name      = $new;
				}
			}
			$seen[ $role . '|' . strtolower( $name ) ] = 1;
			$out[] = $r;
		}
		return $out;
	}

	/** Pure: other spellings of a name (separated by commas or lines) without the tool's, and exactly what was given when it is not among them. */
	public static function aliases( $text ) {
		$all  = preg_split( '/[,|\n]+/', (string) $text );
		$kept = array_filter( $all, function ( $a ) {
			return ! self::is( $a );
		} );
		return count( $kept ) === count( $all ) ? (string) $text : implode( ', ', array_filter( array_map( 'trim', $kept ), 'strlen' ) );
	}

	/** What somebody who types it is told. */
	public static function note() {
		return __( 'Suno is an AI tool, not a person or a company, so it isn\'t listed here.', 'songpress' );
	}

	/** Attributes for a name box, so the page says so while it is typed. */
	public static function attrs() {
		return ' data-sp-notpeople';
	}

	private static $printed = false;

	/** The script, printed once per page: window.SPNotPeople, and the note under a watched box. */
	public static function script() {
		if ( self::$printed ) {
			return '';
		}
		self::$printed = true;
		$cfg  = wp_json_encode( array( 'pattern' => self::PATTERN, 'note' => self::note() ), JSON_HEX_TAG | JSON_HEX_AMP );
		$f    = SONGPRESS_DIR . 'assets/not-people.js';
		return is_readable( $f ) ? '<script>window.SPNotPeopleCfg=' . $cfg . ';' . file_get_contents( $f ) . '</script>' : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- a fixed script from the plugin.
	}
}
