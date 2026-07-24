<?php
/**
 * Plugin Name:       Stripe API Generator
 * Plugin URI:        https://github.com/moizxox/stripe-api-generator
 * Description:       Creates Stripe Checkout Sessions via a simple REST API. Switch between test and live keys in the admin.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Mian Moiz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stripe-api-generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SAG_VERSION', '1.0.2' );
define( 'SAG_PLUGIN_FILE', __FILE__ );
define( 'SAG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load plugin classes.
 */
function sag_load_files() {
	require_once SAG_PLUGIN_DIR . 'includes/class-sag-settings.php';
	require_once SAG_PLUGIN_DIR . 'includes/class-sag-registrations.php';
	require_once SAG_PLUGIN_DIR . 'includes/class-sag-stripe-client.php';
	require_once SAG_PLUGIN_DIR . 'includes/class-sag-rest-api.php';
	require_once SAG_PLUGIN_DIR . 'includes/class-sag-plugin.php';
}

/**
 * Seed defaults on activation (generate API key if missing).
 */
function sag_activate() {
	sag_load_files();

	try {
		$settings = SAG_Settings::get_all();
		if ( empty( $settings['api_key'] ) ) {
			$settings['api_key'] = SAG_Settings::generate_api_key();
			update_option( SAG_Settings::OPTION_KEY, $settings );
		}
	} catch ( Exception $e ) {
		$settings            = SAG_Settings::defaults();
		$existing            = get_option( SAG_Settings::OPTION_KEY, array() );
		if ( is_array( $existing ) ) {
			$settings = wp_parse_args( $existing, $settings );
		}
		$settings['api_key'] = wp_generate_password( 48, false, false );
		update_option( SAG_Settings::OPTION_KEY, $settings );
	}
}
register_activation_hook( __FILE__, 'sag_activate' );

/**
 * Boot plugin after all plugins are loaded.
 */
function sag_init() {
	sag_load_files();
	SAG_Plugin::instance();
}
add_action( 'plugins_loaded', 'sag_init' );
