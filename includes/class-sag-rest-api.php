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
	 * Placeholder permission callback — replaced with API key auth next.
	 *
	 * @return bool|WP_Error
	 */
	public static function check_permission() {
		return false;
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
