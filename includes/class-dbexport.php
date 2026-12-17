<?php
defined( 'ABSPATH' ) || exit;

/**
 * Download the database: every SongPress table as one .sql file, the kind phpMyAdmin, Adminer or the mysql
 * command line can load. Each table comes with its CREATE TABLE and its rows as INSERT statements. Written as it
 * is read, a slice of rows at a time, so a big catalog cannot run the server out of memory. Managers only.
 */
class Songpress_DbExport {

	/** Rows read and written at a time. */
	const CHUNK = 400;

	public static function init() {
		add_action( 'admin_post_songpress_db_export', array( __CLASS__, 'handle' ) );
	}

	/** The link the Download button goes to. */
	public static function url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=songpress_db_export' ), 'songpress_db_export' );
	}

	/** One value written for SQL: NULL, or a quoted string with the characters MySQL needs escaped. */
	public static function value( $v ) {
		if ( null === $v ) {
			return 'NULL';
		}
		return "'" . strtr( (string) $v, array( '\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", '"' => '\\"', "\x1a" => '\\Z' ) ) . "'";
	}

	/** One INSERT for a slice of rows. */
	public static function insert( $table, array $cols, array $rows ) {
		$q    = function ( $c ) {
			return '`' . str_replace( '`', '``', $c ) . '`';
		};
		$vals = array();
		foreach ( $rows as $r ) {
			$vals[] = '(' . implode( ',', array_map( array( __CLASS__, 'value' ), array_values( (array) $r ) ) ) . ')';
		}
		return 'INSERT INTO ' . $q( $table ) . ' (' . implode( ',', array_map( $q, $cols ) ) . ") VALUES\n" . implode( ",\n", $vals ) . ";\n";
	}

	public static function handle() {
		check_admin_referer( 'songpress_db_export' );
		if ( ! Songpress_Caps::can( 'settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'songpress' ), '', 403 );
		}
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		Songpress_Audit::log( 'other', 'Downloaded the database', '' );
		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="songpress-database-' . gmdate( 'Y-m-d' ) . '.sql"' );
		echo '-- SongPress database, plugin ' . SONGPRESS_VERSION . ', database version ' . SONGPRESS_DB_VERSION . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '-- Site: ' . esc_url_raw( home_url() ) . "\n-- Made: " . gmdate( 'Y-m-d H:i:s' ) . " UTC\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		echo "-- Every SongPress table with its rows. Loading this file replaces those tables.\n\n";
		echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
		foreach ( Songpress_Install::table_names() as $t ) {
			$tn     = Songpress_Install::table( $t );
			$create = $wpdb->get_row( "SHOW CREATE TABLE `{$tn}`", ARRAY_N ); // phpcs:ignore WordPress.DB
			if ( ! $create || empty( $create[1] ) ) {
				continue; // a table this site does not have
			}
			echo "-- Table {$tn}\nDROP TABLE IF EXISTS `{$tn}`;\n" . $create[1] . ";\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			$cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$tn}`", 0 ); // phpcs:ignore WordPress.DB
			$order  = in_array( 'id', $cols, true ) ? 'id' : $cols[0];
			$offset = 0;
			while ( true ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$tn}` ORDER BY `{$order}` LIMIT %d OFFSET %d", self::CHUNK, $offset ), ARRAY_N ); // phpcs:ignore WordPress.DB
				if ( ! $rows ) {
					break;
				}
				echo self::insert( $tn, $cols, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput
				$offset += self::CHUNK;
				$done    = count( $rows ) < self::CHUNK;
				unset( $rows );
				$wpdb->flush();
				flush();
				if ( $done ) {
					break;
				}
			}
			echo "\n";
		}
		echo "SET FOREIGN_KEY_CHECKS = 1;\n";
		exit;
	}
}
