<?php
/**
 * Plugin bootstrap class.
 *
 * @package Stripe_API_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class — wires admin and REST hooks.
 */
class SAG_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SAG_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return SAG_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function init_hooks() {
		add_action( 'admin_init', array( 'SAG_Settings', 'register' ) );
		add_action( 'admin_menu', array( 'SAG_Settings', 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'rest_api_init', array( 'SAG_REST_API', 'register_routes' ) );
		add_action( 'rest_api_init', array( 'SAG_REST_API', 'register_cors' ) );
	}

	/**
	 * Load admin CSS on the settings page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_sag-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'sag-admin',
			SAG_PLUGIN_URL . 'assets/admin.css',
			array(),
			SAG_VERSION
		);
	}
}
