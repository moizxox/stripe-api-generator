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
	}
}
