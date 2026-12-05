<?php
/**
 * Plugin Name:       Info Coche Informes – Vehicle history reports from DGT data
 * Description:       Sell Spanish vehicle history reports from DGT data on your site, with your brand: plate form, Stripe payments and PDF delivery by email. Info Coche manages the DGT fee; you only use credits.
 * Version:           3.7.2
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            Info Coche
 * Author URI:        https://infocoche.net
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       infocoche-informes
 * Domain Path:       /languages
 *
 * The plugin is free software; the reports come from an Info Coche account,
 * which each site connects with its own API key.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'INFOCOCHE_INFORMES_VERSION', '3.7.2' );
define( 'INFOCOCHE_INFORMES_FILE', __FILE__ );
define( 'INFOCOCHE_INFORMES_DIR', plugin_dir_path( __FILE__ ) );
define( 'INFOCOCHE_INFORMES_URL', plugin_dir_url( __FILE__ ) );
define( 'INFOCOCHE_INFORMES_BASENAME', plugin_basename( __FILE__ ) );

// API endpoints per environment. Override in wp-config.php if needed.
if ( ! defined( 'INFOCOCHE_INFORMES_API_PRE' ) ) {
	define( 'INFOCOCHE_INFORMES_API_PRE', 'https://pre-api.infocoche.net' );
}
if ( ! defined( 'INFOCOCHE_INFORMES_API_PROD' ) ) {
	define( 'INFOCOCHE_INFORMES_API_PROD', 'https://api.infocoche.net' );
}
// The client's account on the web (connect, recharge, analytics).
if ( ! defined( 'INFOCOCHE_INFORMES_WEB_PRE' ) ) {
	define( 'INFOCOCHE_INFORMES_WEB_PRE', 'https://pre.infocoche.net' );
}
if ( ! defined( 'INFOCOCHE_INFORMES_WEB_PROD' ) ) {
	define( 'INFOCOCHE_INFORMES_WEB_PROD', 'https://infocoche.net' );
}
// Where the plugin checks for updates (Info Coche keeps version control here).
if ( ! defined( 'INFOCOCHE_INFORMES_UPDATE_MANIFEST' ) ) {
	define( 'INFOCOCHE_INFORMES_UPDATE_MANIFEST', 'https://infocoche.net/plugin/infocoche-informes.json' );
}

require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-logger.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-storage.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-api-client.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-settings.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-caps.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-connect.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-queue.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-notify.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-stripe.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-fulfillment.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-shortcode.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-block.php';
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-admin.php';
// Self-hosted updates; the wordpress.org build leaves this file out.
if ( file_exists( INFOCOCHE_INFORMES_DIR . 'includes/class-ic-updater.php' ) ) {
	require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-updater.php';
}
require_once INFOCOCHE_INFORMES_DIR . 'includes/class-ic-plugin.php';

register_activation_hook( __FILE__, array( 'Infocoche_Informes_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Infocoche_Informes_Plugin', 'deactivate' ) );

/**
 * Boot the plugin once WordPress is ready.
 */
function infocoche_informes() {
	static $plugin = null;
	if ( null === $plugin ) {
		$plugin = new Infocoche_Informes_Plugin();
		$plugin->init();
	}
	return $plugin;
}
add_action( 'plugins_loaded', 'infocoche_informes' );
