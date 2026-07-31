<?php
/**
 * Frontend shortcode: renders the registration form from test.html.
 *
 * Put [muk_registration_form] on any page. Edit the plugin file
 * test.html to change the form — no wp-admin Edit tab.
 *
 * @package Stripe_API_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MUK_Shortcode {

	/**
	 * Register the shortcode.
	 */
	public static function register() {
		add_shortcode( 'muk_registration_form', array( __CLASS__, 'render' ) );
	}

	/**
	 * Output the registration form from test.html.
	 *
	 * @return string
	 */
	public static function render() {
		$file = MUK_PLUGIN_DIR . 'test.html';

		if ( ! file_exists( $file ) ) {
			return '<p>' . esc_html__( 'Registration form file (test.html) was not found in the plugin folder.', 'massuk-configuration' ) . '</p>';
		}

		$html = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $html || '' === trim( (string) $html ) ) {
			return '<p>' . esc_html__( 'Registration form file could not be read.', 'massuk-configuration' ) . '</p>';
		}

		$style = '';
		if ( preg_match( '#<style[^>]*>(.*?)</style>#is', $html, $m ) ) {
			$style = $m[1];
		}

		$body = '';
		if ( preg_match( '#<body[^>]*>(.*)</body>#is', $html, $m ) ) {
			$body = $m[1];
		}

		if ( '' === trim( $body ) ) {
			return '<p>' . esc_html__( 'Registration form markup could not be parsed from test.html.', 'massuk-configuration' ) . '</p>';
		}

		// Inject the plugin API key so test.html never needs hand-editing for that.
		$api_key = (string) MUK_Settings::get( 'api_key' );
		$body    = str_replace( 'REPLACE_WITH_PLUGIN_API_KEY', esc_js( $api_key ), $body );

		// Styles are page-wide (same as pasting the file into an HTML widget).
		// Keep one shortcode instance per page.
		return '<div class="muk-registration-form-wrapper">'
			. ( $style ? '<style>' . $style . '</style>' : '' )
			. $body
			. '</div>';
	}
}
