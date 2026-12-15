<?php
defined( 'ABSPATH' ) || exit;

/** SongPress's private folder (backups, upload work files). The old catalog file import was removed in 0.72.294. */
class Songpress_Import {

	/** A folder inside uploads that the web server will not serve. */
	public static function private_dir() {
		$u = wp_upload_dir();
		if ( ! empty( $u['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( $u['basedir'] ) . 'songpress-private';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

}
