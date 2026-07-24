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
			'mode'                => 'test',
			'test_secret'         => '',
			'live_secret'         => '',
			'api_key'             => '',
			'success_url'         => '',
			'cancel_url'          => '',
			'promo_codes'         => array(),
			'symposium_capacity'  => 220,
			'camp_capacity'       => 120,
			'symposium_sold'      => 0,
			'camp_sold'           => 0,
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

		$all = wp_parse_args( $stored, self::defaults() );
		if ( ! isset( $all['promo_codes'] ) || ! is_array( $all['promo_codes'] ) ) {
			$all['promo_codes'] = array();
		}

		return $all;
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
	 * Normalize a URL for storage (adds https:// when missing).
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		return esc_url_raw( $url );
	}

	/**
	 * Whether a value looks like a valid Stripe secret/restricted key.
	 *
	 * @param string $key Key value.
	 * @param string $mode test|live|any.
	 * @return bool
	 */
	public static function is_valid_stripe_secret( $key, $mode = 'any' ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return true;
		}

		if ( 'test' === $mode ) {
			return (bool) preg_match( '/^(sk|rk)_test_/', $key );
		}

		if ( 'live' === $mode ) {
			return (bool) preg_match( '/^(sk|rk)_live_/', $key );
		}

		return (bool) preg_match( '/^(sk|rk)_(test|live)_/', $key );
	}

	/**
	 * Sanitize promo codes from admin form.
	 *
	 * @param mixed $raw Raw promo rows.
	 * @return array
	 */
	public static function sanitize_promo_codes( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$current_uses = array();
		foreach ( self::get( 'promo_codes', array() ) as $existing ) {
			if ( ! is_array( $existing ) || empty( $existing['code'] ) ) {
				continue;
			}
			$current_uses[ strtoupper( (string) $existing['code'] ) ] = isset( $existing['uses'] ) ? (int) $existing['uses'] : 0;
		}

		$clean = array();
		$seen  = array();

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$code = isset( $row['code'] ) ? strtoupper( sanitize_text_field( wp_unslash( $row['code'] ) ) ) : '';
			$code = preg_replace( '/\s+/', '', $code );
			if ( '' === $code ) {
				continue;
			}

			$type = isset( $row['type'] ) ? sanitize_text_field( wp_unslash( $row['type'] ) ) : 'percent';
			if ( ! in_array( $type, array( 'percent', 'fixed' ), true ) ) {
				$type = 'percent';
			}

			$value = isset( $row['value'] ) ? (float) $row['value'] : 0;
			if ( $value <= 0 ) {
				continue;
			}

			if ( 'percent' === $type ) {
				$value = min( 100, max( 0.01, $value ) );
			} else {
				$value = (int) round( $value * 100 );
				if ( $value < 1 ) {
					continue;
				}
			}

			$max_uses = isset( $row['max_uses'] ) ? (int) $row['max_uses'] : 0;
			if ( $max_uses < 0 ) {
				$max_uses = 0;
			}

			$uses = isset( $current_uses[ $code ] ) ? (int) $current_uses[ $code ] : 0;
			if ( isset( $row['uses'] ) && '' !== $row['uses'] && is_numeric( $row['uses'] ) ) {
				// Allow admin override of used count.
				$uses = max( 0, (int) $row['uses'] );
			}

			$lookup = strtolower( $code );
			if ( isset( $seen[ $lookup ] ) ) {
				continue;
			}
			$seen[ $lookup ] = true;

			$clean[] = array(
				'code'     => $code,
				'type'     => $type,
				'value'    => $value,
				'max_uses' => $max_uses,
				'uses'     => $uses,
			);
		}

		return $clean;
	}

	/**
	 * Increment promo use count after a paid registration.
	 *
	 * @param array  $promos Promo rows.
	 * @param string $code   Promo code.
	 * @return array
	 */
	public static function increment_promo_use( $promos, $code ) {
		if ( ! is_array( $promos ) ) {
			return array();
		}

		$code = strtoupper( preg_replace( '/\s+/', '', (string) $code ) );
		foreach ( $promos as $i => $row ) {
			if ( ! is_array( $row ) || empty( $row['code'] ) ) {
				continue;
			}
			if ( strtoupper( (string) $row['code'] ) !== $code ) {
				continue;
			}
			$promos[ $i ]['uses'] = max( 0, (int) ( isset( $row['uses'] ) ? $row['uses'] : 0 ) ) + 1;
			break;
		}

		return $promos;
	}

	/**
	 * Find a promo code definition (case-insensitive).
	 *
	 * @param string $code Promo code.
	 * @return array|null
	 */
	public static function find_promo_code( $code ) {
		$code = strtoupper( preg_replace( '/\s+/', '', (string) $code ) );
		if ( '' === $code ) {
			return null;
		}

		foreach ( self::get( 'promo_codes', array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['code'] ) ) {
				continue;
			}
			if ( strtoupper( (string) $row['code'] ) === $code ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Apply a promo code to an amount in minor units.
	 *
	 * @param int    $amount Amount in minor units.
	 * @param string $code   Promo code.
	 * @return array|WP_Error { amount, promo_code, discount_type, discount_value, discount_amount }
	 */
	public static function apply_promo_code( $amount, $code ) {
		$amount = (int) $amount;
		$code   = trim( (string) $code );

		if ( '' === $code ) {
			return array(
				'amount'          => $amount,
				'promo_code'      => '',
				'discount_type'   => '',
				'discount_value'  => 0,
				'discount_amount' => 0,
			);
		}

		$promo = self::find_promo_code( $code );
		if ( ! $promo ) {
			return new WP_Error(
				'sag_invalid_promo',
				__( 'Invalid promo code.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$max_uses = isset( $promo['max_uses'] ) ? (int) $promo['max_uses'] : 0;
		$uses     = isset( $promo['uses'] ) ? (int) $promo['uses'] : 0;
		if ( $max_uses > 0 && $uses >= $max_uses ) {
			return new WP_Error(
				'sag_promo_exhausted',
				__( 'This promo code has reached its usage limit.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		$type  = $promo['type'];
		$value = $promo['value'];

		if ( 'percent' === $type ) {
			$discount = (int) floor( $amount * ( (float) $value / 100 ) );
		} else {
			$discount = (int) $value;
		}

		$discount = max( 0, min( $amount, $discount ) );
		$final    = $amount - $discount;

		if ( $final < 1 ) {
			return new WP_Error(
				'sag_promo_zero_amount',
				__( 'This promo code would reduce the total to zero. Stripe requires a positive amount.', 'stripe-api-generator' ),
				array( 'status' => 400 )
			);
		}

		return array(
			'amount'          => $final,
			'promo_code'      => (string) $promo['code'],
			'discount_type'   => $type,
			'discount_value'  => $value,
			'discount_amount' => $discount,
		);
	}

	/**
	 * Sanitize settings on save.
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

		if ( array_key_exists( 'test_secret', $input ) ) {
			$test = trim( sanitize_text_field( wp_unslash( $input['test_secret'] ) ) );
			if ( '' === $test ) {
				// Keep existing key when the field is left blank.
				$output['test_secret'] = $current['test_secret'];
			} elseif ( self::is_valid_stripe_secret( $test, 'test' ) ) {
				$output['test_secret'] = $test;
			} else {
				add_settings_error(
					'sag_settings',
					'sag_bad_test_secret',
					__( 'Test Secret Key was not saved. It must start with sk_test_ or rk_test_.', 'stripe-api-generator' ),
					'error'
				);
			}
		}

		if ( array_key_exists( 'live_secret', $input ) ) {
			$live = trim( sanitize_text_field( wp_unslash( $input['live_secret'] ) ) );
			if ( '' === $live ) {
				// Keep existing key when the field is left blank.
				$output['live_secret'] = $current['live_secret'];
			} elseif ( self::is_valid_stripe_secret( $live, 'live' ) ) {
				$output['live_secret'] = $live;
			} else {
				add_settings_error(
					'sag_settings',
					'sag_bad_live_secret',
					__( 'Live Secret Key was not saved. It must start with sk_live_ or rk_live_.', 'stripe-api-generator' ),
					'error'
				);
			}
		}

		if ( isset( $input['api_key'] ) ) {
			$output['api_key'] = sanitize_text_field( wp_unslash( $input['api_key'] ) );
		}

		if ( isset( $input['success_url'] ) ) {
			$success = self::normalize_url( wp_unslash( $input['success_url'] ) );
			$raw     = trim( (string) wp_unslash( $input['success_url'] ) );
			if ( '' !== $raw && '' === $success ) {
				add_settings_error(
					'sag_settings',
					'sag_bad_success_url',
					__( 'Default Success URL looks invalid and was not saved.', 'stripe-api-generator' ),
					'error'
				);
			} else {
				$output['success_url'] = $success;
			}
		}

		if ( isset( $input['cancel_url'] ) ) {
			$cancel = self::normalize_url( wp_unslash( $input['cancel_url'] ) );
			$raw    = trim( (string) wp_unslash( $input['cancel_url'] ) );
			if ( '' !== $raw && '' === $cancel ) {
				add_settings_error(
					'sag_settings',
					'sag_bad_cancel_url',
					__( 'Default Cancel URL looks invalid and was not saved.', 'stripe-api-generator' ),
					'error'
				);
			} else {
				$output['cancel_url'] = $cancel;
			}
		}

		if ( isset( $input['promo_codes'] ) ) {
			$output['promo_codes'] = self::sanitize_promo_codes( $input['promo_codes'] );
		} else {
			$output['promo_codes'] = array();
		}

		foreach ( array( 'symposium_capacity', 'camp_capacity', 'symposium_sold', 'camp_sold' ) as $cap_key ) {
			if ( isset( $input[ $cap_key ] ) ) {
				$output[ $cap_key ] = max( 0, (int) $input[ $cap_key ] );
			}
		}

		return $output;
	}

	/**
	 * Add Settings submenu page.
	 */
	public static function add_menu() {
		add_options_page(
			__( 'Stripe API Generator', 'stripe-api-generator' ),
			__( 'Stripe API Generator', 'stripe-api-generator' ),
			'manage_options',
			'sag-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Format a stored promo value for the admin input.
	 *
	 * @param array $row Promo row.
	 * @return string
	 */
	private static function promo_value_for_input( $row ) {
		if ( empty( $row['type'] ) || empty( $row['value'] ) ) {
			return '';
		}

		if ( 'fixed' === $row['type'] ) {
			return number_format( ( (int) $row['value'] ) / 100, 2, '.', '' );
		}

		return (string) $row['value'];
	}

	/**
	 * Render admin settings page shell.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get_all();
		$promos   = is_array( $settings['promo_codes'] ) ? $settings['promo_codes'] : array();
		if ( empty( $promos ) ) {
			$promos = array(
				array(
					'code'     => 'MASSUK10',
					'type'     => 'percent',
					'value'    => 10,
					'max_uses' => 10,
					'uses'     => 0,
				),
				array(
					'code'     => 'MASSUK25',
					'type'     => 'percent',
					'value'    => 25,
					'max_uses' => 10,
					'uses'     => 0,
				),
				array(
					'code'     => 'MASSUK40',
					'type'     => 'percent',
					'value'    => 40,
					'max_uses' => 5,
					'uses'     => 0,
				),
			);
		}
		?>
		<div class="wrap sag-settings">
			<h1><?php echo esc_html__( 'Stripe API Generator', 'stripe-api-generator' ); ?></h1>
			<?php settings_errors(); ?>
			<?php
			$mode_label = ( 'live' === $settings['mode'] )
				? __( 'Live', 'stripe-api-generator' )
				: __( 'Test', 'stripe-api-generator' );
			$endpoint   = rest_url( 'sag/v1/checkout' );
			?>
			<div class="notice notice-info inline sag-endpoint-notice">
				<p>
					<strong><?php echo esc_html__( 'Active mode:', 'stripe-api-generator' ); ?></strong>
					<?php echo esc_html( $mode_label ); ?>
					&nbsp;|&nbsp;
					<strong><?php echo esc_html__( 'Endpoint:', 'stripe-api-generator' ); ?></strong>
					<code><?php echo esc_html( $endpoint ); ?></code>
				</p>
			</div>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'sag_settings_group' );
				?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Mode', 'stripe-api-generator' ); ?></th>
							<td>
								<fieldset>
									<label>
										<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[mode]" value="test" <?php checked( $settings['mode'], 'test' ); ?> />
										<?php echo esc_html__( 'Test', 'stripe-api-generator' ); ?>
									</label>
									<br />
									<label>
										<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[mode]" value="live" <?php checked( $settings['mode'], 'live' ); ?> />
										<?php echo esc_html__( 'Live', 'stripe-api-generator' ); ?>
									</label>
									<p class="description"><?php echo esc_html__( 'Use test keys for development and live keys for production.', 'stripe-api-generator' ); ?></p>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_test_secret"><?php echo esc_html__( 'Test Secret Key', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="text" class="regular-text code" id="sag_test_secret" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[test_secret]" value="<?php echo esc_attr( $settings['test_secret'] ); ?>" autocomplete="off" spellcheck="false" />
								<p class="description"><?php echo esc_html__( 'Must start with sk_test_ or rk_test_. Leave blank to keep the current key.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_live_secret"><?php echo esc_html__( 'Live Secret Key', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="text" class="regular-text code" id="sag_live_secret" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[live_secret]" value="<?php echo esc_attr( $settings['live_secret'] ); ?>" autocomplete="off" spellcheck="false" />
								<p class="description"><?php echo esc_html__( 'Must start with sk_live_ or rk_live_. Leave blank to keep the current key.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_api_key"><?php echo esc_html__( 'Plugin API Key', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="text" class="regular-text code" id="sag_api_key" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[api_key]" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off" />
								<button type="button" class="button" id="sag-generate-api-key"><?php echo esc_html__( 'Generate', 'stripe-api-generator' ); ?></button>
								<p class="description"><?php echo esc_html__( 'Send this value as the X-SAG-API-Key header when calling the checkout endpoint.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_success_url"><?php echo esc_html__( 'Default Success URL', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="sag_success_url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[success_url]" value="<?php echo esc_attr( $settings['success_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/?payment=success' ) ); ?>" />
								<p class="description"><?php echo esc_html__( 'Used when the request does not include success_url. Example: https://yoursite.com/?payment=success', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_cancel_url"><?php echo esc_html__( 'Default Cancel URL', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="sag_cancel_url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cancel_url]" value="<?php echo esc_attr( $settings['cancel_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/?payment=cancelled' ) ); ?>" />
								<p class="description"><?php echo esc_html__( 'Used when the request does not include cancel_url. Example: https://yoursite.com/?payment=cancelled', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Seat limits', 'stripe-api-generator' ); ?></th>
							<td>
								<label for="sag_symposium_capacity"><?php echo esc_html__( 'Symposium capacity', 'stripe-api-generator' ); ?></label>
								<input type="number" min="0" class="small-text" id="sag_symposium_capacity" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[symposium_capacity]" value="<?php echo esc_attr( (string) $settings['symposium_capacity'] ); ?>" />
								&nbsp;
								<label for="sag_symposium_sold"><?php echo esc_html__( 'Sold', 'stripe-api-generator' ); ?></label>
								<input type="number" min="0" class="small-text" id="sag_symposium_sold" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[symposium_sold]" value="<?php echo esc_attr( (string) $settings['symposium_sold'] ); ?>" />
								<br /><br />
								<label for="sag_camp_capacity"><?php echo esc_html__( 'Training camp capacity', 'stripe-api-generator' ); ?></label>
								<input type="number" min="0" class="small-text" id="sag_camp_capacity" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[camp_capacity]" value="<?php echo esc_attr( (string) $settings['camp_capacity'] ); ?>" />
								&nbsp;
								<label for="sag_camp_sold"><?php echo esc_html__( 'Sold', 'stripe-api-generator' ); ?></label>
								<input type="number" min="0" class="small-text" id="sag_camp_sold" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[camp_sold]" value="<?php echo esc_attr( (string) $settings['camp_sold'] ); ?>" />
								<p class="description"><?php echo esc_html__( 'Sold counts increase automatically after successful Stripe payment confirmation. You can adjust them manually if needed.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<h2><?php echo esc_html__( 'Promo codes', 'stripe-api-generator' ); ?></h2>
				<p class="description"><?php echo esc_html__( 'Optional codes for selected delegates. Percent = % off. Max uses = 0 means unlimited. Suggested starter codes: MASSUK10 (10% / 10 uses), MASSUK25 (25% / 10 uses), MASSUK40 (40% / 5 uses). These are managed in this plugin — not in Stripe.', 'stripe-api-generator' ); ?></p>
				<table class="widefat striped sag-promo-table" id="sag-promo-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Code', 'stripe-api-generator' ); ?></th>
							<th><?php echo esc_html__( 'Discount type', 'stripe-api-generator' ); ?></th>
							<th><?php echo esc_html__( 'Value', 'stripe-api-generator' ); ?></th>
							<th><?php echo esc_html__( 'Max uses', 'stripe-api-generator' ); ?></th>
							<th><?php echo esc_html__( 'Used', 'stripe-api-generator' ); ?></th>
							<th><?php echo esc_html__( 'Remove', 'stripe-api-generator' ); ?></th>
						</tr>
					</thead>
					<tbody id="sag-promo-rows">
						<?php foreach ( $promos as $index => $row ) : ?>
							<tr class="sag-promo-row">
								<td>
									<input type="text" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[promo_codes][<?php echo esc_attr( (string) $index ); ?>][code]" value="<?php echo esc_attr( isset( $row['code'] ) ? $row['code'] : '' ); ?>" placeholder="MASSUK10" />
								</td>
								<td>
									<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[promo_codes][<?php echo esc_attr( (string) $index ); ?>][type]">
										<option value="percent" <?php selected( isset( $row['type'] ) ? $row['type'] : '', 'percent' ); ?>><?php echo esc_html__( 'Percent (%)', 'stripe-api-generator' ); ?></option>
										<option value="fixed" <?php selected( isset( $row['type'] ) ? $row['type'] : '', 'fixed' ); ?>><?php echo esc_html__( 'Fixed amount', 'stripe-api-generator' ); ?></option>
									</select>
								</td>
								<td>
									<input type="number" step="0.01" min="0" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[promo_codes][<?php echo esc_attr( (string) $index ); ?>][value]" value="<?php echo esc_attr( self::promo_value_for_input( $row ) ); ?>" placeholder="10" />
								</td>
								<td>
									<input type="number" min="0" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[promo_codes][<?php echo esc_attr( (string) $index ); ?>][max_uses]" value="<?php echo esc_attr( isset( $row['max_uses'] ) ? (string) (int) $row['max_uses'] : '0' ); ?>" placeholder="10" />
								</td>
								<td>
									<input type="number" min="0" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[promo_codes][<?php echo esc_attr( (string) $index ); ?>][uses]" value="<?php echo esc_attr( isset( $row['uses'] ) ? (string) (int) $row['uses'] : '0' ); ?>" />
								</td>
								<td>
									<button type="button" class="button sag-remove-promo"><?php echo esc_html__( 'Remove', 'stripe-api-generator' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<button type="button" class="button" id="sag-add-promo"><?php echo esc_html__( 'Add promo code', 'stripe-api-generator' ); ?></button>
				</p>

				<?php submit_button( __( 'Save Settings', 'stripe-api-generator' ) ); ?>
			</form>
		</div>
		<script>
		(function () {
			var btn = document.getElementById('sag-generate-api-key');
			var input = document.getElementById('sag_api_key');
			if (btn && input) {
				btn.addEventListener('click', function () {
					var bytes = new Uint8Array(24);
					window.crypto.getRandomValues(bytes);
					input.value = Array.from(bytes, function (b) {
						return ('0' + b.toString(16)).slice(-2);
					}).join('');
				});
			}

			var rows = document.getElementById('sag-promo-rows');
			var addBtn = document.getElementById('sag-add-promo');
			var optionKey = <?php echo wp_json_encode( self::OPTION_KEY ); ?>;
			var nextIndex = <?php echo (int) count( $promos ); ?>;

			function bindRemove(button) {
				button.addEventListener('click', function () {
					var tr = button.closest('tr');
					if (!tr || !rows) return;
					if (rows.querySelectorAll('tr').length <= 1) {
						tr.querySelectorAll('input').forEach(function (el) { el.value = ''; });
						return;
					}
					tr.remove();
				});
			}

			if (rows) {
				rows.querySelectorAll('.sag-remove-promo').forEach(bindRemove);
			}

			if (addBtn && rows) {
				addBtn.addEventListener('click', function () {
					var i = nextIndex++;
					var tr = document.createElement('tr');
					tr.className = 'sag-promo-row';
					tr.innerHTML =
						'<td><input type="text" class="regular-text" name="' + optionKey + '[promo_codes][' + i + '][code]" value="" placeholder="MASSUK10" /></td>' +
						'<td><select name="' + optionKey + '[promo_codes][' + i + '][type]">' +
							'<option value="percent">Percent (%)</option>' +
							'<option value="fixed">Fixed amount</option>' +
						'</select></td>' +
						'<td><input type="number" step="0.01" min="0" class="small-text" name="' + optionKey + '[promo_codes][' + i + '][value]" value="" placeholder="10" /></td>' +
						'<td><input type="number" min="0" class="small-text" name="' + optionKey + '[promo_codes][' + i + '][max_uses]" value="10" placeholder="10" /></td>' +
						'<td><input type="number" min="0" class="small-text" name="' + optionKey + '[promo_codes][' + i + '][uses]" value="0" /></td>' +
						'<td><button type="button" class="button sag-remove-promo">Remove</button></td>';
					rows.appendChild(tr);
					bindRemove(tr.querySelector('.sag-remove-promo'));
				});
			}
		})();
		</script>
		<?php
	}

	/**
	 * Generate a random plugin API key (server-side helper).
	 *
	 * @return string
	 */
	public static function generate_api_key() {
		try {
			if ( function_exists( 'random_bytes' ) ) {
				return bin2hex( random_bytes( 24 ) );
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Fall through to WordPress helper.
		}

		if ( function_exists( 'wp_generate_password' ) ) {
			return wp_generate_password( 48, false, false );
		}

		return md5( uniqid( (string) mt_rand(), true ) );
	}

	/**
	 * Return the Stripe secret key for the active mode.
	 *
	 * @return string
	 */
	public static function get_active_secret_key() {
		$settings = self::get_all();
		if ( 'live' === $settings['mode'] ) {
			return (string) $settings['live_secret'];
		}

		return (string) $settings['test_secret'];
	}

	/**
	 * Resolve success URL from request override or settings.
	 *
	 * @param string $override Optional per-request URL.
	 * @return string
	 */
	public static function resolve_success_url( $override = '' ) {
		$override = self::normalize_url( $override );
		if ( $override ) {
			return $override;
		}

		$saved = self::normalize_url( (string) self::get( 'success_url' ) );
		return $saved ? $saved : home_url( '/?payment=success' );
	}

	/**
	 * Resolve cancel URL from request override or settings.
	 *
	 * @param string $override Optional per-request URL.
	 * @return string
	 */
	public static function resolve_cancel_url( $override = '' ) {
		$override = self::normalize_url( $override );
		if ( $override ) {
			return $override;
		}

		$saved = self::normalize_url( (string) self::get( 'cancel_url' ) );
		return $saved ? $saved : home_url( '/?payment=cancelled' );
	}
}
