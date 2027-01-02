<?php
defined( 'ABSPATH' ) || exit;

class Songpress_Install {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'songpress_' . $name;
	}

	public static function activate() {
		// A brand-new site gets stable releases only; a site that already ran SongPress keeps what it had.
		add_option( 'songpress_channel', false === get_option( 'songpress_db_version' ) ? 'stable' : 'main', '', true );
		self::create_tables();
		Songpress_Caps::migrate_old_roles();
			Songpress_Caps::migrate_class_names();
		add_option( 'songpress_delete_on_uninstall', '0' );
		add_option( 'songpress_public_donate', '0' );
		// Writer accounts start once the catalog is ready: right away on a clean install, or after the first import when songs already exist.
		add_option( 'songpress_accounts_ready', self::has_songs() ? '0' : '1' );
		add_option( 'songpress_donate_prompt', 'pending' ); // asked once, on the first visit to a SongPress screen
		update_option( 'songpress_db_version', SONGPRESS_DB_VERSION );
		if ( '43' !== get_option( 'songpress_version_rules' ) ) {
			Songpress_Songs::apply_version_rules();
			update_option( 'songpress_version_rules', '43' );
		}
		self::ensure_artist();
		self::create_pages();
	}

	/** Keeps the old one-site band payout data only where its people exist. Goes away in a later version. */
	private static function move_band_keep() {
		global $wpdb;
		$keep = array(
	'abbyshubert|2025-Q4'   => 7.71,
	'darrendowler|2025-Q4'  => 1.29,
	'derrisonpalea|2025-Q4' => 0.13,
	'zachhord|2025-Q4'      => 0.47,
	'marvinbyasiv|2025-Q4'  => 8.22,
	'randymccoy|2025-Q4'    => 0.00,
	'reaganbarnett|2025-Q4' => 24.03,
	'nikkibraby|2025-Q4'    => 2.79,
	'darrendowler|2025-Q1'  => 0.00,
	'derrisonpalea|2025-Q1' => 0.00,
	'randymccoy|2025-Q1'    => 0.00,
	'reaganbarnett|2025-Q1' => 6.74,
	'zachhord|2025-Q1'      => 0.22,
	'johnmann|2025-Q1'      => 0.00,
	'davereynolds|2025-Q1'  => 1.63,
		);
		$keys = array_unique( array_map( function ( $k ) {
			return strtok( $k, '|' );
		}, array_keys( $keep ) ) );
		$t    = self::table( 'payments' );
		if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
			return;
		}
		$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE party_key IN ({$in}) LIMIT 1", $keys ) ) ) { // phpcs:ignore WordPress.DB
			add_option( 'songpress_band_keep', $keep, '', false );
		}
	}

	/** There is always at least one artist, and every song has one. Existing songs go to the first artist. */
	public static function ensure_artist() {
		global $wpdb;
		$id = Songpress_Artists::default_id();
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table( 'songs' ) . ' SET artist_id = %d WHERE artist_id = 0', $id ) );
	}

	public static function has_songs() {
		global $wpdb;
		return (bool) $wpdb->get_var( 'SELECT 1 FROM ' . self::table( 'songs' ) . ' LIMIT 1' );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( Songpress_Updater::CRON );
		// Data, roles and settings are kept. Removal only happens in uninstall.php, and only if the owner asked for it.
	}

	public static function maybe_upgrade() {
		if ( get_option( 'songpress_db_version' ) !== SONGPRESS_DB_VERSION ) {
			self::create_tables();
			Songpress_Caps::migrate_old_roles();
			Songpress_Caps::migrate_class_names();
			update_option( 'songpress_db_version', SONGPRESS_DB_VERSION );
		}
		// Everything below is a one-time catch-up. Once this version has run them all, the rest of its requests skip straight past.
		if ( SONGPRESS_VERSION !== get_option( 'songpress_caught_up' ) ) {
			self::catch_up();
			self::ensure_artist();
			update_option( 'songpress_artist_fixed', time(), true );
			update_option( 'songpress_caught_up', SONGPRESS_VERSION, true );
		} elseif ( (int) get_option( 'songpress_artist_fixed', 0 ) < time() - HOUR_IN_SECONDS ) {
			// Works that somehow have no band get the default one. Used to run on every request; once an hour is plenty.
			update_option( 'songpress_artist_fixed', time(), true );
			self::ensure_artist();
		}
		// Release information and money still kept on original works move to versions (once, a batch per request until done).
		$ro = get_option( 'songpress_roots_out' );
		if ( empty( $ro['done'] ) && get_option( 'songpress_rollup_col' ) && get_option( 'songpress_ownw_col' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 120 ); // one request at a time
			Songpress_Songs::release_out_batch( 100 );
			delete_transient( 'songpress_roots_out_lock' );
			$ro = get_option( 'songpress_roots_out' );
		}
		// 0.72.285 moved songwriter royalties off originals too: they go back, and versions made only for them are removed.
		$rf = get_option( 'songpress_roots_fix' );
		if ( ! empty( $ro['done'] ) && empty( $rf['done'] ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 120 );
			Songpress_Songs::repair_publishing_batch( 100 );
			delete_transient( 'songpress_roots_out_lock' );
			$rf = get_option( 'songpress_roots_fix' );
		}
		// Versions 0.72.285 made for a release another version already is (same ISRC on its sales) are merged into it.
		if ( ! empty( $rf['done'] ) && empty( get_option( 'songpress_roots_dupes' )['done'] ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 120 );
			Songpress_Songs::merge_made_dupes_batch( 100 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after that: every DistroKid line goes to the work holding its ISRC (Adam, 2026-12-15).
		if ( ! empty( get_option( 'songpress_roots_dupes' )['done'] ) && ! get_option( 'songpress_isrc_once' ) && class_exists( 'Songpress_Isrc' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			update_option( 'songpress_isrc_once', 1, false );
			if ( class_exists( 'Songpress_Backup' ) ) {
				Songpress_Backup::snapshot( 'before ISRC check' );
			}
			Songpress_Isrc::fix_all();
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once: songwriter money credited to a work with another song's title becomes Misc income (Adam, 2026-12-15).
		if ( get_option( 'songpress_isrc_once' ) && ! get_option( 'songpress_misc_once' ) && class_exists( 'Songpress_Isrc' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			update_option( 'songpress_misc_once', 1, false );
			if ( class_exists( 'Songpress_Backup' ) ) {
				Songpress_Backup::snapshot( 'before Misc income' );
			}
			Songpress_Isrc::misc_out();
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once: leftover versions (money, no ISRC, no store lines, never edited) join their song's one release (Adam, 2026-12-15).
		if ( get_option( 'songpress_misc_once' ) && ! get_option( 'songpress_leftovers_once' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			update_option( 'songpress_leftovers_once', 1, false );
			Songpress_Songs::merge_leftovers();
			delete_transient( 'songpress_roots_out_lock' );
		}
		// 0.72.345: versions with no original work get one (Adam, 2026-12-27). After the passes above, which move ISRCs and merge versions, and before anything that reads an original.
		if ( get_option( 'songpress_leftovers_once' ) && empty( get_option( 'songpress_roots_made' )['done'] ) && get_option( 'songpress_ownw_col' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_Songs::roots_batch( 100 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after the originals above: an ISRC twice on one work, or on an original as well as its own version, stays in one place (Adam, 2026-12-27). Any other repeat waits on Health.
		if ( ! empty( get_option( 'songpress_roots_made' )['done'] ) && ! get_option( 'songpress_isrc_tidy_once' ) && ! get_transient( 'songpress_roots_out_lock' ) && ! get_transient( 'songpress_isrc_tidy_wait' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			update_option( 'songpress_isrc_tidy_once', 1, false );
			if ( Songpress_Isrc::tidy()['failed'] ) { // no backup could be saved, so nothing was changed: try again tomorrow
				delete_option( 'songpress_isrc_tidy_once' );
				set_transient( 'songpress_isrc_tidy_wait', 1, DAY_IN_SECONDS );
			}
			delete_transient( 'songpress_roots_out_lock' );
		}
		// 0.72.320: versions that match their original but for blanks take its key, words and writers. Nothing is ticked Unique (0.72.348).
		$um = get_option( 'songpress_unique_marked' );
		if ( empty( $um['done'] ) && ! get_option( Songpress_UniqueOff::OPTION ) && get_option( 'songpress_ownw_col' ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 120 );
			Songpress_Songs::unique_batch( 100 );
			delete_transient( 'songpress_roots_out_lock' );
			$um = get_option( 'songpress_unique_marked' );
		}
		// Once, after that and after every family has its original work: no version is Unique any more (Adam, 2026-12-27). From here on the catch-up above can never mark one again.
		if ( ! empty( $um['done'] ) && ! empty( get_option( 'songpress_roots_made' )['done'] ) && ! Songpress_UniqueOff::done() && ! get_transient( Songpress_UniqueOff::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_UniqueOff::batch( 50 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after that: what it replaced in the fields that are now a version's own goes back on the version.
		if ( Songpress_UniqueOff::done() && ! Songpress_PutBack::done() && ! get_transient( Songpress_PutBack::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_PutBack::batch( 50 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after that: versions made earlier take what is one set with their original now (words, writers, publishers, publishing numbers).
		if ( Songpress_PutBack::done() && ! Songpress_TakeOriginal::done() && ! get_transient( Songpress_TakeOriginal::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_TakeOriginal::batch( 50 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after everything above that makes originals or moves release titles: versions' release titles go into their original's Other titles (Adam, 2026-12-28). Later ones go in as they are saved.
		if ( Songpress_UniqueOff::done() && ! empty( get_option( 'songpress_roots_made' )['done'] ) && ! Songpress_OtherTitles::done() && ! get_transient( Songpress_OtherTitles::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_OtherTitles::batch( 200 );
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Once, after the originals above: UPC and DistroKid numbers that a save took off a version that had become the original are put back (Adam, 2026-12-28).
		if ( ! empty( get_option( 'songpress_roots_made' )['done'] ) && ! Songpress_RootCodes::done() && ! get_transient( Songpress_RootCodes::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_RootCodes::run();
			delete_transient( 'songpress_roots_out_lock' );
		}
		// Suno is a tool, not a person: taken off every work, once, after the versions are settled.
		if ( ! empty( get_option( 'songpress_roots_made' )['done'] ) && Songpress_RootCodes::done() && ! Songpress_NoSuno::done() && ! get_transient( Songpress_NoSuno::WAIT ) && ! get_transient( 'songpress_roots_out_lock' ) ) {
			set_transient( 'songpress_roots_out_lock', 1, 300 );
			Songpress_NoSuno::run();
			delete_transient( 'songpress_roots_out_lock' );
		}
		if ( ! get_option( 'songpress_pages_done' ) || '1' !== get_option( 'songpress_pages_v2' ) ) {
			self::create_pages();
			update_option( 'songpress_pages_v2', '1' );
		}
		self::move_main_page();
	}

	/** The one-time fixes and column additions, each remembered by its own option. Run after every update, and only then. */
	private static function catch_up() {
		global $wpdb;
		// One site's old band payout fix-up data used to ship inside the plugin. It now lives only on that site, as an option.
		// Sites that already have works are set up; the welcome questions are only for brand-new sites.
		if ( 'done' !== get_option( 'songpress_setup' ) && self::has_songs() ) {
			update_option( 'songpress_setup', 'done', true );
		}
		if ( '1' !== get_option( 'songpress_demo_stage' ) ) { // Pre-production is now called Demo, on every work
			$t = self::table( 'songs' );
			$wpdb->query( "UPDATE {$t} SET stage = 'Demo' WHERE LOWER(REPLACE(REPLACE(REPLACE(TRIM(stage), '-', ''), ' ', ''), '_', '')) IN ('preproduction', 'preprod')" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "UPDATE {$t} SET status = 'demo' WHERE status = 'pre_production'" ); // phpcs:ignore WordPress.DB
			Songpress_Songs::reset_lists();
			update_option( 'songpress_demo_stage', '1', true );
		}
		if ( '1' !== get_option( 'songpress_band_keep_moved' ) ) {
			self::move_band_keep();
			update_option( 'songpress_band_keep_moved', '1', true );
		}
		// One-time catch-ups for songs that already exist. They run on update, not only on activation.
		if ( '43' !== get_option( 'songpress_version_rules' ) ) {
			Songpress_Songs::apply_version_rules();
			update_option( 'songpress_version_rules', '43' );
		}
		// The Type field (Raw, Studio, AI, Live): add its column to existing sites, once. The database version stays the same so older backups can still be restored.
		if ( '1' !== get_option( 'songpress_type_col' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'work_type'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN work_type varchar(16) NOT NULL DEFAULT '' AFTER stage" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_type_col', '1' );
		}
		// A version's own publishing, for a co-published version or an outside artist's cover (Songpress_VersionInfo): add its columns to existing sites, once.
		if ( '1' !== get_option( 'songpress_vinfo_col' ) ) {
			$tb    = self::table( 'songs' );
			$after = 'format';
			foreach ( array( 'version_deal' => "varchar(16) NOT NULL DEFAULT ''", 'version_pubs' => 'longtext NULL', 'rec_owner' => "varchar(191) NOT NULL DEFAULT ''", 'license_info' => "varchar(191) NOT NULL DEFAULT ''" ) as $col => $type ) {
				if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE '{$col}'" ) ) { // phpcs:ignore WordPress.DB
					$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN {$col} {$type} AFTER {$after}" ); // phpcs:ignore WordPress.DB
				}
				$after = $col;
			}
			update_option( 'songpress_vinfo_col', '1' );
		}
		// The day a version's mechanical license ends (Songpress_Licenses): add its column to existing sites, once.
		if ( '1' !== get_option( 'songpress_license_end_col' ) ) {
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'license_end'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN license_end varchar(10) NOT NULL DEFAULT '' AFTER license_info" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_license_end_col', '1' );
		}
		// Where each recording stands at SoundExchange (Songpress_SoundExchange): add its table to existing sites, once.
		if ( '1' !== get_option( 'songpress_recfile_tbl' ) ) {
			$tb = self::table( 'recording_filings' );
			if ( ! $wpdb->get_var( "SHOW TABLES LIKE '{$tb}'" ) ) { // phpcs:ignore WordPress.DB
				foreach ( self::statements( (string) file_get_contents( self::sql_file() ), $wpdb->prefix, $wpdb->get_charset_collate() ) as $st ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					if ( 0 === strpos( $st, "CREATE TABLE {$tb} " ) ) {
						$wpdb->query( $st ); // phpcs:ignore WordPress.DB
					}
				}
			}
			if ( $wpdb->get_var( "SHOW TABLES LIKE '{$tb}'" ) ) { // phpcs:ignore WordPress.DB -- tried again next time if the server refused.
				update_option( 'songpress_recfile_tbl', '1' );
			}
		}
		// A playlist's public link: add its column to existing sites, once.
		if ( '1' !== get_option( 'songpress_plsh_col' ) ) {
			global $wpdb;
			$tb = self::table( 'playlists' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'share_token'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN share_token varchar(32) NOT NULL DEFAULT '' AFTER shared" ); // phpcs:ignore WordPress.DB
			}
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'src_token'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN src_token varchar(32) NOT NULL DEFAULT '' AFTER share_token" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_plsh_col', '1' );
		}
		// An original work whose release information was removed adds up its versions' income: add its column to existing sites, once.
		if ( '1' !== get_option( 'songpress_rollup_col' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'rollup'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN rollup tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER version_no" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_rollup_col', '1' );
		}
		// Covers are no longer borrowed: released versions that were showing their original's cover get it saved on them, once.
		if ( '1' !== get_option( 'songpress_release_covers' ) ) {
			Songpress_Songs::give_releases_covers();
			update_option( 'songpress_release_covers', '1' );
		}
		// A version with writers of its own (a cover of an outside song): add its column to existing sites, once.
		if ( '1' !== get_option( 'songpress_ownw_col' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'own_writers'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN own_writers tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER rollup" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_ownw_col', '1' );
		}
		// Which details that follow its original a version was given of its own (Songpress_Songs::mark_own()): add the column, once.
		if ( '1' !== get_option( 'songpress_ownk_col' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'own_keys'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN own_keys varchar(500) NOT NULL DEFAULT '' AFTER own_writers" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_ownk_col', '1' );
		}
		// The Scheduled box beside the release date: add its column to existing sites, once.
		if ( '1' !== get_option( 'songpress_sched_col' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$tb} LIKE 'scheduled_at'" ) ) { // phpcs:ignore WordPress.DB
				$wpdb->query( "ALTER TABLE {$tb} ADD COLUMN scheduled_at varchar(19) NOT NULL DEFAULT '' AFTER release_date" ); // phpcs:ignore WordPress.DB
			}
			update_option( 'songpress_sched_col', '1' );
		}
		// Versions that were already turned into works of their own (serial changed to a plain number): make them look like works, once.
		if ( '1' !== get_option( 'songpress_roots_fixed3' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			$hs = self::table( 'history' );
			foreach ( (array) $wpdb->get_col( "SELECT DISTINCT h.song_id FROM {$hs} h JOIN {$tb} s ON s.id = h.song_id WHERE h.action IN ('serial_changed','made_root') AND s.version_no = 0" ) as $sid ) { // phpcs:ignore WordPress.DB
				Songpress_Songs::become_root( (int) $sid );
			}
			update_option( 'songpress_roots_fixed3', '1' );
		}
		// Publishers and labels already credited on songs get their own People entries (as publishers and labels, never as people), once.
		if ( '1' !== get_option( 'songpress_pubs_filled' ) ) {
			global $wpdb;
			$cr = self::table( 'credits' );
			foreach ( (array) $wpdb->get_results( "SELECT role, name, MAX(ipi) AS ipi FROM {$cr} WHERE role IN ('publisher','label') AND name <> '' GROUP BY role, name" ) as $r ) { // phpcs:ignore WordPress.DB
				Songpress_Profiles::upsert( $r->role, $r->name, array( 'ipi' => $r->ipi ) );
			}
			update_option( 'songpress_pubs_filled', '1' );
		}
		// Work ID and ASCAP were the same number: Work ID is folded into ASCAP, once (a copy already there is dropped).
		if ( '1' !== get_option( 'songpress_workid_merged' ) ) {
			global $wpdb;
			$ti = self::table( 'identifiers' );
			$wpdb->query( "DELETE w FROM {$ti} w JOIN {$ti} a ON a.song_id = w.song_id AND a.kind = 'ascap' AND a.value = w.value WHERE w.kind = 'work_id'" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "UPDATE {$ti} SET kind = 'ascap' WHERE kind = 'work_id'" ); // phpcs:ignore WordPress.DB
			update_option( 'songpress_workid_merged', '1' );
		}
		// Time signatures a spreadsheet turned into dates (3/4 became March 4) are put back, once.
		if ( '1' !== get_option( 'songpress_timesig_fixed' ) ) {
			global $wpdb;
			$tb = self::table( 'songs' );
			$fixed = 0;
			$left  = array();
			foreach ( (array) $wpdb->get_results( "SELECT id, time_signature FROM {$tb} WHERE time_signature <> ''" ) as $r ) { // phpcs:ignore WordPress.DB
				$to = Songpress_Songs::time_from_date( $r->time_signature );
				if ( null !== $to && $to !== $r->time_signature ) {
					$wpdb->update( $tb, array( 'time_signature' => $to ), array( 'id' => (int) $r->id ) );
					++$fixed;
				} elseif ( ! in_array( $r->time_signature, Songpress_Songs::TIME_SIGNATURES, true ) ) {
					$left[ $r->time_signature ] = 1;
				}
			}
			update_option( 'songpress_timesig_fixed', '1' );
			if ( class_exists( 'Songpress_Audit' ) ) {
				Songpress_Audit::log( 'catalog', 'Fixed time signatures', $fixed . ' put back from dates', array( 'after' => implode( ', ', array_slice( array_keys( $left ), 0, 30 ) ) ) );
			}
		}
		// Record label credits were removed on request: delete every label credit, once.
		if ( '1' !== get_option( 'songpress_labels_removed' ) ) {
			global $wpdb;
			$cr = self::table( 'credits' );
			$n  = (int) $wpdb->query( "DELETE FROM {$cr} WHERE role = 'label'" ); // phpcs:ignore WordPress.DB
			update_option( 'songpress_labels_removed', '1' );
			if ( class_exists( 'Songpress_Audit' ) && method_exists( 'Songpress_Audit', 'log' ) ) {
				Songpress_Audit::log( 'catalog', 'Removed label credits', $n . ' deleted' );
			}
		}
		// Old payment lines from the stored catalog come across as paid, once, with no new upload.
		if ( '1' !== get_option( 'songpress_paid_fix' ) ) {
			Songpress_Legacy::payments_from_stored();
			update_option( 'songpress_paid_fix', '1' );
		}
		// DistroKid was crediting the whole statement among performers; redo those quarters with performer shares, once.
		if ( '1' !== get_option( 'songpress_dk_shares' ) ) {
			Songpress_Uploads::rebuild_dk_people();
			update_option( 'songpress_dk_shares', '1' );
		}
		// Nikki Sanders and Nikki Braby are the same person; the name kept is Braby. Once.
		if ( '1' !== get_option( 'songpress_merge_nikki' ) && class_exists( 'Songpress_Persons' ) ) {
			Songpress_Persons::merge_into( 'Nikki Sanders', 'Nikki Braby' );
			update_option( 'songpress_merge_nikki', '1' );
		}
		// The Lists screen is gone: statuses and genres now come from the built-in options and from what works carry.
		delete_option( 'songpress_statuses' );
		delete_option( 'songpress_genres' );
		if ( '49' !== get_option( 'songpress_tokens' ) ) {
			Songpress_Songs::ensure_tokens();
			update_option( 'songpress_tokens', '49' );
		}
		if ( '48' !== get_option( 'songpress_unarchive' ) ) {
			Songpress_Songs::unarchive_all();
			update_option( 'songpress_unarchive', '48' );
		}
		if ( '47' !== get_option( 'songpress_titles' ) ) {
			Songpress_Songs::unify_titles();
			update_option( 'songpress_titles', '47' );
		}
		// SongPress lives at one fixed address, /songpress, on every site (the Mac app looks there too). Once.
		if ( '1' !== get_option( 'songpress_home_songpress' ) ) {
			self::home_at_songpress();
			update_option( 'songpress_home_songpress', '1', true );
		}
		// Read on every request: stored with autoload so it never costs a query of its own.
		foreach ( array( 'songpress_github_updates' => '1', 'songpress_tr_page_tried' => '0', 'songpress_live_stamp' => '0', 'songpress_app_profile' => '0', 'songpress_pw_asks' => array(), 'songpress_setup' => '', 'songpress_channel' => 'main' ) as $k => $v ) {
			if ( false === get_option( $k ) ) {
				add_option( $k, $v, '', true );
			}
		}
		// The push key is read on every app page too.
		if ( function_exists( 'wp_set_option_autoload' ) && false !== get_option( 'songpress_vapid' ) ) {
			wp_set_option_autoload( 'songpress_vapid', true );
		}
	}

	/**
	 * The front-end pages, one line each in Settings > Front-end pages. Only created when missing, never overwritten, and only
	 * by someone who may publish pages. The old /app and /desktop addresses need no page here: Songpress_Frontend::app_page()
	 * sends them to /songpress, with or without a page there.
	 */
	public static function pages() {
		return array(
			'songpress_page_catalog' => array( 'title' => __( 'SongPress', 'songpress' ), 'slug' => 'songpress', 'code' => '[songpress_catalog]' ),
			'songpress_page_profile' => array( 'title' => __( 'My songs', 'songpress' ), 'slug' => 'my-songs', 'code' => '[songpress_profile]' ),
			'songpress_page_transcriber' => array( 'title' => __( 'Transcriber', 'songpress' ), 'slug' => 'transcriber', 'code' => '[songpress_transcriber]' ),
		);
	}

	/** The main page used to be made at /catalog. Move it to /desktop once, unless that address is taken or the owner already renamed it. */
	public static function move_main_page() {
		$id = (int) get_option( 'songpress_page_catalog' );
		if ( '1' === get_option( 'songpress_main_moved' ) || ! current_user_can( 'edit_pages' ) || ! self::page_ok( $id ) ) {
			return;
		}
		update_option( 'songpress_main_moved', '1' );
		$p = get_post( $id );
		if ( $p && 'catalog' === $p->post_name && ! get_page_by_path( 'desktop' ) ) {
			wp_update_post( array( 'ID' => $id, 'post_name' => 'desktop', 'post_title' => 'SongPress' === $p->post_title || 'Catalog' === $p->post_title ? __( 'SongPress', 'songpress' ) : $p->post_title ) );
		}
	}

	/**
	 * Give the main SongPress page the address /songpress. A page already there that holds the app becomes the main page;
	 * a page there that is something else is left alone (the old address keeps working). The page the app was last
	 * opened on no longer decides where links go.
	 */
	public static function home_at_songpress() {
		$id  = (int) get_option( 'songpress_page_catalog' );
		$at  = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'songpress' ) : null;
		if ( $at && 'trash' !== $at->post_status ) {
			if ( (int) $at->ID !== $id && has_shortcode( (string) $at->post_content, 'songpress_catalog' ) ) {
				update_option( 'songpress_page_catalog', (int) $at->ID );
			}
		} elseif ( self::page_ok( $id ) ) {
			wp_update_post( array( 'ID' => $id, 'post_name' => 'songpress' ) );
		}
		delete_option( 'songpress_app_catalog' );
	}

	public static function page_ok( $id ) {
		$p = $id ? get_post( (int) $id ) : null;
		return $p && 'page' === $p->post_type && 'trash' !== $p->post_status;
	}

	/** @return int number of pages created */
	public static function create_pages() {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return 0;
		}
		$made = 0;
		foreach ( self::pages() as $opt => $def ) {
			if ( self::page_ok( get_option( $opt ) ) ) {
				continue;
			}
			// A page already at this address is taken over, so the links people already have keep working.
			$old = get_page_by_path( $def['slug'] );
			if ( $old && 'trash' !== $old->post_status ) {
				if ( false === strpos( (string) $old->post_content, '[songpress_' ) ) {
					wp_update_post( array( 'ID' => $old->ID, 'post_status' => 'publish', 'post_content' => '<!-- wp:shortcode -->' . $def['code'] . '<!-- /wp:shortcode -->' ) );
				}
				update_option( $opt, (int) $old->ID );
				++$made;
				continue;
			}
			$id = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $def['title'],
				'post_name'    => $def['slug'],
				'post_content' => '<!-- wp:shortcode -->' . $def['code'] . '<!-- /wp:shortcode -->',
			), true );
			if ( ! is_wp_error( $id ) && $id ) {
				update_option( $opt, (int) $id );
				++$made;
			}
		}
		update_option( 'songpress_pages_done', '1' );
		return $made;
	}

	public static function table_names() {
		return array( 'families', 'songs', 'credits', 'identifiers', 'links', 'history', 'artists', 'profiles', 'earnings', 'person_earnings', 'payments', 'streams', 'stats', 'statement_lines', 'legacy_rows', 'expenses', 'journal', 'ratings', 'favorites', 'usage', 'playlists', 'playlist_songs', 'art', 'agreements', 'signers', 'registrations', 'recording_filings', 'sessions', 'session_people', 'session_chat', 'session_here', 'session_takes', 'session_tracks', 'activity', 'audit', 'note_versions', 'pitches', 'pitch_kits', 'lyric_versions' );
	}

	/** Where the schema lives. Edit SongPress.SQL, not this file, to change the database. */
	public static function sql_file() {
		return SONGPRESS_DIR . 'SongPress.SQL';
	}

	/** Split SongPress.SQL into statements, with the placeholders filled in. */
	public static function statements( $sql, $prefix, $charset ) {
		$sql = preg_replace( '/^\s*--.*$/m', '', $sql );
		$sql = str_replace( array( '{prefix}', '{charset}' ), array( $prefix, $charset ), $sql );
		$out = array();
		foreach ( preg_split( '/;\s*(?:\n|$)/', $sql ) as $stmt ) {
			$stmt = trim( $stmt );
			if ( '' !== $stmt ) {
				$out[] = $stmt . ';';
			}
		}
		return $out;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sql = file_get_contents( self::sql_file() );
		if ( false === $sql ) {
			return;
		}
		foreach ( self::statements( $sql, $wpdb->prefix, $wpdb->get_charset_collate() ) as $stmt ) {
			dbDelta( $stmt );
		}
	}
}
