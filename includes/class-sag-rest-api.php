<?php
/**
 * REST API.
 *
 * @package Stripe_API_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles Stripe Checkout REST routes.
 */
class SAG_REST_API {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'sag/v1';

	/**
	 * Register REST routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/checkout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_checkout' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);
	}

	/**
	 * Require a matching X-SAG-API-Key header.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function check_permission( WP_REST_Request $request ) {
		$expected = (string) SAG_Settings::get( 'api_key' );

		if ( '' === $expected ) {
			return new WP_Error(
				'sag_api_key_not_configured',
				__( 'Plugin API key is not configured.', 'stripe-api-generator' ),
				array( 'status' => 503 )
			);
		}

		$provided = $request->get_header( 'x-sag-api-key' );
		if ( null === $provided || '' === $provided ) {
			$provided = $request->get_header( 'X-SAG-API-Key' );
		}

		if ( ! is_string( $provided ) || ! hash_equals( $expected, $provided ) ) {
			return new WP_Error(
				'sag_unauthorized',
				__( 'Invalid or missing API key.', 'stripe-api-generator' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}

	/**
	 * Placeholder checkout handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_checkout( WP_REST_Request $request ) {
		return new WP_Error(
			'sag_not_implemented',
			__( 'Checkout endpoint not ready.', 'stripe-api-generator' ),
			array( 'status' => 501 )
		);
	}
}
