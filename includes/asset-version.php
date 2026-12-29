<?php
defined( 'ABSPATH' ) || exit;

/**
 * What goes after ?v= or ?ver= in the address of a file in assets/: the plugin's version and the time the file itself
 * last changed. A page opened while an update is still being copied can only keep the old file under the old file's own
 * address, so the next page asks for the new one.
 */
function songpress_asset_ver( $file ) {
	$t = @filemtime( SONGPRESS_DIR . 'assets/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- no such file: the version alone
	return SONGPRESS_VERSION . ( $t ? '-' . $t : '' );
}
