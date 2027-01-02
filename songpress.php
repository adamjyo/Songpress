<?php
/**
 * Plugin Name:       SongPress
 * Plugin URI:        https://github.com/adamjyo/Songpress
 * GitHub Plugin URI: adamjyo/Songpress
 * Description:       A song catalog manager. Keep every song and every version under one serial number, share your catalog, and see your own works.
 * Version:           0.72.392
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Adam Page
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       songpress
 *
 * SongPress works with WordPress. It is not made or endorsed by WordPress or by the author of the
 * unrelated "Songpress" chord-typesetting program.
 */

defined( 'ABSPATH' ) || exit;

define( 'SONGPRESS_VERSION', '0.72.392' );
define( 'SONGPRESS_DB_VERSION', '39' );
define( 'SONGPRESS_FILE', __FILE__ );
define( 'SONGPRESS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SONGPRESS_URL', plugin_dir_url( __FILE__ ) );
define( 'SONGPRESS_COFFEE_URL', 'https://www.buymeacoffee.com/adamjyoo' );

require_once SONGPRESS_DIR . 'includes/class-serial.php';
require_once SONGPRESS_DIR . 'includes/class-install.php';
require_once SONGPRESS_DIR . 'includes/class-history.php';
require_once SONGPRESS_DIR . 'includes/class-lyricversions.php';
require_once SONGPRESS_DIR . 'includes/class-audit.php';
require_once SONGPRESS_DIR . 'includes/class-names.php';
require_once SONGPRESS_DIR . 'includes/class-not-people.php';
require_once SONGPRESS_DIR . 'includes/class-backup.php';
require_once SONGPRESS_DIR . 'includes/class-backup-copies.php';
require_once SONGPRESS_DIR . 'includes/class-dbexport.php';
require_once SONGPRESS_DIR . 'includes/class-library.php';
require_once SONGPRESS_DIR . 'includes/class-health.php';
require_once SONGPRESS_DIR . 'includes/class-chordpro.php';
require_once SONGPRESS_DIR . 'includes/class-media.php';
require_once SONGPRESS_DIR . 'includes/class-tags.php';
Songpress_Tags::init(); // the background job that writes a work's details into its MP3
require_once SONGPRESS_DIR . 'includes/class-updater.php';
require_once SONGPRESS_DIR . 'includes/class-caps.php';
require_once SONGPRESS_DIR . 'includes/class-artists.php';
require_once SONGPRESS_DIR . 'includes/class-profiles.php';
require_once SONGPRESS_DIR . 'includes/class-versioninfo.php';
require_once SONGPRESS_DIR . 'includes/class-fields.php';
require_once SONGPRESS_DIR . 'includes/class-songs.php';
require_once SONGPRESS_DIR . 'includes/class-people.php';
require_once SONGPRESS_DIR . 'includes/class-import.php';
require_once SONGPRESS_DIR . 'includes/class-filters.php';
require_once SONGPRESS_DIR . 'includes/class-steps.php';
require_once SONGPRESS_DIR . 'includes/class-editor.php';
require_once SONGPRESS_DIR . 'includes/class-members.php';
require_once SONGPRESS_DIR . 'includes/class-money.php';
require_once SONGPRESS_DIR . 'includes/class-statsearch.php';
require_once SONGPRESS_DIR . 'includes/class-earnings.php';
require_once SONGPRESS_DIR . 'includes/class-access.php';
require_once SONGPRESS_DIR . 'includes/class-push.php';
require_once SONGPRESS_DIR . 'includes/class-legacy.php';
require_once SONGPRESS_DIR . 'includes/class-pitch.php';
require_once SONGPRESS_DIR . 'includes/class-journal.php';
require_once SONGPRESS_DIR . 'includes/class-calendar.php';
require_once SONGPRESS_DIR . 'includes/class-art.php';
require_once SONGPRESS_DIR . 'includes/class-agreements.php';
require_once SONGPRESS_DIR . 'includes/class-split-check.php';
require_once SONGPRESS_DIR . 'includes/class-registrations.php';
require_once SONGPRESS_DIR . 'includes/class-not-paid.php';
require_once SONGPRESS_DIR . 'includes/class-share-gaps.php';
require_once SONGPRESS_DIR . 'includes/class-early-mlc.php';
require_once SONGPRESS_DIR . 'includes/class-licenses.php';
require_once SONGPRESS_DIR . 'includes/class-soundexchange.php';
require_once SONGPRESS_DIR . 'includes/class-soundex-catalog.php';
require_once SONGPRESS_DIR . 'includes/class-ccli-statement.php';
require_once SONGPRESS_DIR . 'includes/class-ccli-unpaid.php';
require_once SONGPRESS_DIR . 'includes/class-unread.php';
require_once SONGPRESS_DIR . 'includes/class-uploads.php';
require_once SONGPRESS_DIR . 'includes/class-xlsx.php';
require_once SONGPRESS_DIR . 'includes/class-reg-files.php';
require_once SONGPRESS_DIR . 'includes/class-release-check.php';
require_once SONGPRESS_DIR . 'includes/class-archive-names.php'; // how folders and files are named in the Songwriting Archive
require_once SONGPRESS_DIR . 'includes/class-release-kit.php';
require_once SONGPRESS_DIR . 'includes/class-guide-apply.php';
require_once SONGPRESS_DIR . 'includes/class-guide.php';
require_once SONGPRESS_DIR . 'includes/class-unique-off.php';
require_once SONGPRESS_DIR . 'includes/class-put-back.php';
require_once SONGPRESS_DIR . 'includes/class-take-original.php';
require_once SONGPRESS_DIR . 'includes/class-root-codes.php';
require_once SONGPRESS_DIR . 'includes/class-no-suno.php';
require_once SONGPRESS_DIR . 'includes/class-other-titles.php';
Songpress_OtherTitles::init(); // the background job that adds versions' release titles to their original's Other titles
require_once SONGPRESS_DIR . 'includes/class-isrc.php';
require_once SONGPRESS_DIR . 'includes/class-reconcile.php';
require_once SONGPRESS_DIR . 'includes/class-statements.php';
require_once SONGPRESS_DIR . 'includes/class-money-follows.php';
Songpress_MoneyFollows::init();
require_once SONGPRESS_DIR . 'includes/class-reconcile-job.php';
require_once SONGPRESS_DIR . 'includes/class-corrections.php';
require_once SONGPRESS_DIR . 'includes/class-merge.php';
require_once SONGPRESS_DIR . 'includes/class-number-fixes.php';
require_once SONGPRESS_DIR . 'includes/class-register.php';
require_once SONGPRESS_DIR . 'includes/class-persons.php';
require_once SONGPRESS_DIR . 'includes/class-sessions.php';
require_once SONGPRESS_DIR . 'includes/class-phoneedit.php';
require_once SONGPRESS_DIR . 'includes/class-search.php';
require_once SONGPRESS_DIR . 'includes/class-shareplays.php';
require_once SONGPRESS_DIR . 'includes/class-chordtool.php';
require_once SONGPRESS_DIR . 'includes/class-export.php';
require_once SONGPRESS_DIR . 'includes/class-summary.php';
require_once SONGPRESS_DIR . 'includes/class-transcriber.php';
require_once SONGPRESS_DIR . 'includes/class-photochart.php';
require_once SONGPRESS_DIR . 'includes/class-radio.php';
require_once SONGPRESS_DIR . 'includes/class-reactions.php';
require_once SONGPRESS_DIR . 'includes/class-usage.php';
require_once SONGPRESS_DIR . 'includes/class-appstats.php';
require_once SONGPRESS_DIR . 'includes/class-tour.php';
require_once SONGPRESS_DIR . 'includes/class-setup.php';
require_once SONGPRESS_DIR . 'includes/class-textsize.php';
require_once SONGPRESS_DIR . 'includes/class-screens.php';
require_once SONGPRESS_DIR . 'includes/class-post.php';
require_once SONGPRESS_DIR . 'includes/class-frontend.php';
require_once SONGPRESS_DIR . 'admin/class-admin.php';

register_activation_hook( __FILE__, array( 'Songpress_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Songpress_Install', 'deactivate' ) );

// Database upgrades and page creation need WordPress fully started (rewrite rules, translations), so they wait for init.
add_action( 'init', array( 'Songpress_Install', 'maybe_upgrade' ), 1 );

add_action( 'plugins_loaded', function () {
	add_filter( 'user_has_cap', array( 'Songpress_Caps', 'filter_user_caps' ), 10, 4 );
	Songpress_Post::init();
	Songpress_Frontend::init();
	Songpress_Setup::init();
	Songpress_Textsize::init();
		Songpress_Members::init();
		Songpress_Money::init();
		Songpress_Earnings::init();
		Songpress_Access::init();
		Songpress_Push::init();
		Songpress_Pitch::init();
		Songpress_Journal::init();
		Songpress_Art::init();
		Songpress_Agreements::init();
		Songpress_Registrations::init();
		Songpress_Licenses::init();
		Songpress_SoundExchange::init();
		Songpress_SoundexCatalog::init();
		Songpress_Guide::init();
		Songpress_Uploads::init();
		Songpress_RegFiles::init();
		Songpress_DbExport::init();
		Songpress_Reconcile::init();
		Songpress_Reconcile_Job::init();
		Songpress_Unread::init();
		Songpress_Ccli_Unpaid::init();
		Songpress_Corrections::init();
		Songpress_Merge::init();
		Songpress_NumberFixes::init();
		Songpress_Register::init();
		Songpress_EarlyMlc::init();
		Songpress_Persons::init();
		Songpress_Profiles::init_mine();
		Songpress_Sessions::init();
		Songpress_PhoneEdit::init();
		Songpress_LyricVersions::init();
		Songpress_Search::init();
		Songpress_SharePlays::init();
		Songpress_ChordTool::init();
		Songpress_Export::init();
		Songpress_Transcriber::init();
		Songpress_PhotoChart::init();
		Songpress_Radio::init();
		Songpress_Reactions::init();
		Songpress_Usage::init();
		Songpress_Audit::init();
		Songpress_Names::init();
		Songpress_Backup::init();
		Songpress_BackupCopies::init();
		Songpress_Library::init();
		Songpress_Health::init();
		Songpress_NoSuno::init();
		Songpress_People::init();
	Songpress_Updater::init();
	if ( is_admin() || isset( $_REQUEST['songpress_post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only decides whether the admin handlers are registered; each handler checks its own nonce.
		Songpress_Admin::init();
	}
} );

/** Donate link for SongPress's own admin screens. */
function songpress_donate_link() {
	return '<p class="songpress-donate"><a href="' . esc_url( SONGPRESS_COFFEE_URL ) . '" target="_blank" rel="noopener noreferrer">'
		. esc_html__( 'Donate: buy me a cup of coffee', 'songpress' ) . '</a></p>';
}

/** Donate link for public pages. Empty unless the site owner turned it on in SongPress > Settings. */
function songpress_public_donate_link() {
	return '1' === get_option( 'songpress_public_donate', '0' ) ? songpress_donate_link() : '';
}
