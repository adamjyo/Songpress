<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Deleting the plugin keeps the catalog unless the owner switched this on in SongPress > Settings.
if ( '1' !== get_option( 'songpress_delete_on_uninstall' ) ) {
	return;
}
global $wpdb;

// Every SongPress table, whatever version made it: works, sessions, notes, money, agreements, playlists, logs and the rest.
$songpress_like   = $wpdb->esc_like( $wpdb->prefix . 'songpress_' ) . '%';
$songpress_tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $songpress_like ) ); // phpcs:ignore WordPress.DB
foreach ( $songpress_tables as $songpress_table ) {
	if ( preg_match( '/^[A-Za-z0-9_]+$/', $songpress_table ) ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$songpress_table}`" ); // phpcs:ignore WordPress.DB
	}
}

// Settings, remembered checks and timers.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'songpress_' ) . '%', $wpdb->esc_like( '_transient_songpress_' ) . '%', $wpdb->esc_like( '_transient_timeout_songpress_' ) . '%' ) ); // phpcs:ignore WordPress.DB
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_site_transient_songpress_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_songpress_' ) . '%' ) ); // phpcs:ignore WordPress.DB
foreach ( array( 'songpress_check_updates', 'songpress_people_topup', 'songpress_money_follows_work' ) as $songpress_hook ) {
	wp_clear_scheduled_hook( $songpress_hook );
}
wp_unschedule_hook( 'songpress_add_other_titles' ); // one job per work, so all of them at once

// What SongPress wrote on people and on Media Library files. The files themselves stay: they belong to the site.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'songpress_' ) . '%' ) ); // phpcs:ignore WordPress.DB
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_sp_icon','_sp_track_icon')" ); // phpcs:ignore WordPress.DB

remove_role( 'songpress_writer' ); // left over from versions before SongPress had its own classes
foreach ( array( 'administrator', 'editor' ) as $songpress_name ) {
	$songpress_role = get_role( $songpress_name );
	if ( $songpress_role ) {
		$songpress_role->remove_cap( 'songpress_manage' );
		$songpress_role->remove_cap( 'songpress_view' );
	}
}
// Backup files in uploads/songpress-private are left in place on purpose: they are the way back if the delete was a mistake.
