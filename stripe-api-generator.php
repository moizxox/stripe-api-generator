<?php
/**
 * Plugin Name:       Stripe API Generator
 * Plugin URI:        https://github.com/example/stripe-api-generator
 * Description:       Creates Stripe Checkout Sessions via a simple REST API. Switch between test and live keys in the admin.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Stripe API Generator
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stripe-api-generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SAG_VERSION', '1.0.0' );
define( 'SAG_PLUGIN_FILE', __FILE__ );
define( 'SAG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SAG_PLUGIN_DIR . 'includes/class-sag-settings.php';
require_once SAG_PLUGIN_DIR . 'includes/class-sag-stripe-client.php';
require_once SAG_PLUGIN_DIR . 'includes/class-sag-rest-api.php';
require_once SAG_PLUGIN_DIR . 'includes/class-sag-plugin.php';

SAG_Plugin::instance();
