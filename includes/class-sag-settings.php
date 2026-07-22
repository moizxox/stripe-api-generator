<?php
/**
 * Admin settings.
 *
 * @package Stripe_API_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin settings storage and admin UI.
 */
class SAG_Settings {

	/**
	 * Option key for all plugin settings.
	 */
	const OPTION_KEY = 'sag_settings';

	/**
	 * Register settings with WordPress.
	 */
	public static function register() {
		register_setting(
			'sag_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Default settings values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'         => 'test',
			'test_secret'  => '',
			'live_secret'  => '',
			'api_key'      => '',
			'success_url'  => '',
			'cancel_url'   => '',
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = '' ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitize settings on save (placeholder — expanded later).
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			return self::get_all();
		}

		$current = self::get_all();
		$output  = $current;

		if ( isset( $input['mode'] ) && in_array( $input['mode'], array( 'test', 'live' ), true ) ) {
			$output['mode'] = $input['mode'];
		}

		return $output;
	}
}
