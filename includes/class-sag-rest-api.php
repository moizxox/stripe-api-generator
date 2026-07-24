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
	const REST_NAMESPACE = 'sag/v1';

	/**
	 * Register REST routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/checkout',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_checkout' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_availability' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/confirm',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'confirm_payment' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);
	}

	/**
	 * Allow browser calls from external registration pages.
	 */
	public static function register_cors() {
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'allow_api_key_header' ) );
	}

	/**
	 * Permit the plugin API key header in CORS preflight.
	 *
	 * @param string[] $headers Allowed headers.
	 * @return string[]
	 */
	public static function allow_api_key_header( $headers ) {
		$headers[] = 'X-SAG-API-Key';
		return $headers;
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
	 * Ensure success URL includes Stripe session id placeholder.
	 *
	 * @param string $url Success URL.
	 * @return string
	 */
	public static function with_session_id_placeholder( $url ) {
		$url = (string) $url;
		if ( false !== strpos( $url, '{CHECKOUT_SESSION_ID}' ) ) {
			return $url;
		}

		$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
		return $url . $sep . 'session_id={CHECKOUT_SESSION_ID}';
	}

	/**
	 * Availability snapshot.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_availability() {
		return new WP_REST_Response(
			array(
				'availability' => SAG_Registrations::availability(),
			),
			200
		);
	}

	/**
	 * Validate and normalize checkout request params.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error Normalized args or error.
	 */
	public static function validate_request( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$amount = isset( $params['amount'] ) ? (int) $params['amount'] : 0;
		if ( $amount < 1 ) {
			return new WP_Error(
				'sag_invalid_amount',
				__( 'amount must be a positive integer in the smallest currency unit.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$currency = isset( $params['currency'] ) ? strtolower( sanitize_text_field( $params['currency'] ) ) : '';
		if ( ! preg_match( '/^[a-z]{3}$/', $currency ) ) {
			return new WP_Error(
				'sag_invalid_currency',
				__( 'currency must be a 3-letter ISO code (e.g. usd).', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$product_name = isset( $params['product_name'] ) ? sanitize_text_field( $params['product_name'] ) : '';
		if ( '' === $product_name ) {
			return new WP_Error(
				'sag_invalid_product_name',
				__( 'product_name is required.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$quantity = isset( $params['quantity'] ) ? (int) $params['quantity'] : 1;
		if ( $quantity < 1 ) {
			return new WP_Error(
				'sag_invalid_quantity',
				__( 'quantity must be at least 1.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$customer_email = '';
		if ( ! empty( $params['customer_email'] ) ) {
			$customer_email = sanitize_email( $params['customer_email'] );
			if ( ! is_email( $customer_email ) ) {
				return new WP_Error(
					'sag_invalid_email',
					__( 'customer_email must be a valid email address.', 'stripe-api-generator' ),
					array( 'status' => 400 )
				);
			}
		}

		$metadata = array();
		if ( isset( $params['metadata'] ) && is_array( $params['metadata'] ) ) {
			foreach ( $params['metadata'] as $key => $value ) {
				$clean_key = sanitize_key( (string) $key );
				if ( '' === $clean_key ) {
					continue;
				}
				$metadata[ $clean_key ] = sanitize_text_field( (string) $value );
			}
		}

		$registration_type = '';
		if ( ! empty( $metadata['registration_type'] ) ) {
			$registration_type = sanitize_key( $metadata['registration_type'] );
		} elseif ( ! empty( $params['registration_type'] ) ) {
			$registration_type = sanitize_key( (string) $params['registration_type'] );
		}

		if ( '' === $registration_type ) {
			return new WP_Error(
				'sag_missing_registration_type',
				__( 'registration_type is required (symposium or camp).', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$capacity_ok = SAG_Registrations::assert_has_capacity( $registration_type );
		if ( is_wp_error( $capacity_ok ) ) {
			return $capacity_ok;
		}

		$metadata['registration_type'] = $registration_type;

		$success_url = isset( $params['success_url'] ) ? esc_url_raw( $params['success_url'] ) : '';
		$cancel_url  = isset( $params['cancel_url'] ) ? esc_url_raw( $params['cancel_url'] ) : '';

		$promo_code = '';
		if ( ! empty( $params['promo_code'] ) ) {
			$promo_code = sanitize_text_field( (string) $params['promo_code'] );
		}

		$priced = SAG_Settings::apply_promo_code( $amount, $promo_code );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}

		if ( ! empty( $priced['promo_code'] ) ) {
			$metadata['promo_code']      = $priced['promo_code'];
			$metadata['discount_type']   = (string) $priced['discount_type'];
			$metadata['discount_value']  = (string) $priced['discount_value'];
			$metadata['discount_amount'] = (string) $priced['discount_amount'];
			$metadata['original_amount'] = (string) $amount;
		}

		return array(
			'amount'             => (int) $priced['amount'],
			'original_amount'    => $amount,
			'currency'           => $currency,
			'product_name'       => $product_name,
			'quantity'           => $quantity,
			'customer_email'     => $customer_email,
			'metadata'           => $metadata,
			'success_url'        => self::with_session_id_placeholder( SAG_Settings::resolve_success_url( $success_url ) ),
			'cancel_url'         => SAG_Settings::resolve_cancel_url( $cancel_url ),
			'promo_code'         => $priced['promo_code'],
			'discount_amount'    => (int) $priced['discount_amount'],
			'registration_type'  => $registration_type,
		);
	}

	/**
	 * Create a Stripe Checkout Session and return id + url.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_checkout( WP_REST_Request $request ) {
		$args = self::validate_request( $request );
		if ( is_wp_error( $args ) ) {
			return $args;
		}

		$client  = new SAG_Stripe_Client( SAG_Settings::get_active_secret_key() );
		$session = $client->create_checkout_session( $args );

		if ( is_wp_error( $session ) ) {
			return $session;
		}

		if ( empty( $session['id'] ) || empty( $session['url'] ) ) {
			return new WP_Error(
				'sag_incomplete_session',
				__( 'Stripe did not return a complete Checkout Session.', 'stripe-api-generator' ),
				array( 'status' => 502 )
			);
		}

		return new WP_REST_Response(
			array(
				'id'                => $session['id'],
				'url'               => $session['url'],
				'amount'            => $args['amount'],
				'original_amount'   => $args['original_amount'],
				'promo_code'        => $args['promo_code'],
				'discount_amount'   => $args['discount_amount'],
				'registration_type' => $args['registration_type'],
				'availability'      => SAG_Registrations::availability(),
			),
			200
		);
	}

	/**
	 * Confirm a paid Checkout Session and update seat / promo counters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirm_payment( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$session_id = isset( $params['session_id'] ) ? sanitize_text_field( (string) $params['session_id'] ) : '';
		if ( '' === $session_id ) {
			return new WP_Error(
				'sag_missing_session',
				__( 'session_id is required.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$client  = new SAG_Stripe_Client( SAG_Settings::get_active_secret_key() );
		$session = $client->get_checkout_session( $session_id );
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$payment_status = isset( $session['payment_status'] ) ? (string) $session['payment_status'] : '';
		if ( 'paid' !== $payment_status ) {
			return new WP_Error(
				'sag_payment_not_paid',
				__( 'Payment is not completed yet.', 'stripe-api-generator' ),
				array( 'status' => 402 )
			);
		}

		$meta = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
		$type = isset( $meta['registration_type'] ) ? sanitize_key( (string) $meta['registration_type'] ) : '';
		$promo = isset( $meta['promo_code'] ) ? sanitize_text_field( (string) $meta['promo_code'] ) : '';

		$result = SAG_Registrations::confirm_paid_session( $session_id, $type, $promo );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}
}
