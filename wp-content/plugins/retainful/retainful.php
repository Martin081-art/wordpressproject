<?php
/**
 * Plugin name: Email Marketing for WordPress and WooCommerce - Retainful
 * Plugin URI: https://www.retainful.com
 * Description: Email marketing, newsletters for WordPress and WooCommerce. Send newsletters and campaigns, recover  abandoned carts, signup forms, and more
 * Author: Retainful
 * Version: 1.0.5
 * Slug: retainful
 * Text Domain: retainful
 * Domain Path: /i18n/languages/
 * Requires at least: 6.5
 * License: GPLv2 or later
 * Requires PHP: 7.4
 */

use RTFL\App\Helpers\Plugins;
use RTFL\App\Route;
use RTFL\App\Setup;
use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) or exit;

// declare WooCommerce feature compatibility
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( FeaturesUtil::class ) ) {
		FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

defined( 'RTFL_PLUGIN_NAME' ) or define( 'RTFL_PLUGIN_NAME', 'Retainful' );
defined( 'RTFL_VERSION' ) or define( 'RTFL_VERSION', "1.0.5" );
defined( 'RTFL_PLUGIN_SLUG' ) or define( 'RTFL_PLUGIN_SLUG', "retainful" );
defined( 'RTFL_PLUGIN_PATH' ) or define( 'RTFL_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
defined( 'RTFL_PLUGIN_URL' ) or define( 'RTFL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'RTFL_PLUGIN_FILE' ) or define( 'RTFL_PLUGIN_FILE', __FILE__ );
defined( 'RTFL_PLUGIN_PREFIX' ) or define( 'RTFL_PLUGIN_PREFIX', 'rtfl_' );
defined( 'RTFL_REQUIRED_PHP_VERSION' ) or define( 'RTFL_REQUIRED_PHP_VERSION', '7.4.0' );
defined( 'RTFL_REQUIRED_WP_VERSION' ) or define( 'RTFL_REQUIRED_WP_VERSION', '6.5.0' );
defined( 'RTFL_WC_REQUIRED_VERSION' ) or define( 'RTFL_WC_REQUIRED_VERSION', '7.1.0' );


//autoloader
if ( ! file_exists( RTFL_PLUGIN_PATH . '/vendor/autoload.php' ) ) {
	return;
}
require RTFL_PLUGIN_PATH . '/vendor/autoload.php'; // Autoload the vendor

if ( ! class_exists( '\RTFL\App\Setup' ) ) {
	return;
}
// Setup init, it will check plugin activation and other stuff
if ( class_exists( '\RTFL\App\Setup' ) ) {
	Setup::init();
}

// Initialize the plugin on the 'init' hook to ensure translations are loaded properly
add_action( 'plugins_loaded', function () {
	if ( Plugins::checkDependencies() ) {
		Route::init();
	}
} );