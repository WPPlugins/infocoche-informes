<?php
/**
 * Uninstall: remove options. Request rows + stored PDFs are kept on purpose
 * (billing/audit); delete the wp_infocoche_requests table and the
 * uploads/infocoche-informes-<random> folder by hand if you really want them gone.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'infocoche_informes_settings' );
delete_transient( 'infocoche_informes_update_manifest' );
delete_option( 'infocoche_informes_db_version' );
delete_option( 'infocoche_informes_names_version' );
delete_option( 'infocoche_informes_recent_errors' );
delete_option( 'infocoche_informes_last_webhook' );
delete_transient( 'infocoche_informes_balance' );
delete_transient( 'infocoche_informes_status' );
foreach ( array( 'infocoche_informes_connection', 'infocoche_informes_stripe', 'infocoche_informes_mail_status', 'infocoche_informes_alert_below', 'infocoche_informes_sample_page' ) as $infocoche_informes_opt ) {
	delete_option( $infocoche_informes_opt );
}
// The private folder name (infocoche_informes_private_dir) is kept with the data.
wp_clear_scheduled_hook( 'infocoche_informes_process_queue' );
wp_clear_scheduled_hook( 'infocoche_informes_weekly_summary' );
wp_clear_scheduled_hook( 'infocoche_informes_purge_pdfs' );
