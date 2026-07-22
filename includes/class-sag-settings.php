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

		if ( isset( $input['test_secret'] ) ) {
			$test = sanitize_text_field( wp_unslash( $input['test_secret'] ) );
			if ( '' === $test || 0 === strpos( $test, 'sk_test_' ) ) {
				$output['test_secret'] = $test;
			}
		}

		if ( isset( $input['live_secret'] ) ) {
			$live = sanitize_text_field( wp_unslash( $input['live_secret'] ) );
			if ( '' === $live || 0 === strpos( $live, 'sk_live_' ) ) {
				$output['live_secret'] = $live;
			}
		}

		if ( isset( $input['api_key'] ) ) {
			$output['api_key'] = sanitize_text_field( wp_unslash( $input['api_key'] ) );
		}

		if ( isset( $input['success_url'] ) ) {
			$output['success_url'] = esc_url_raw( wp_unslash( $input['success_url'] ) );
		}

		if ( isset( $input['cancel_url'] ) ) {
			$output['cancel_url'] = esc_url_raw( wp_unslash( $input['cancel_url'] ) );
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
	 * Render admin settings page shell.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get_all();
		?>
		<div class="wrap sag-settings">
			<h1><?php echo esc_html__( 'Stripe API Generator', 'stripe-api-generator' ); ?></h1>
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
								<input type="password" class="regular-text" id="sag_test_secret" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[test_secret]" value="<?php echo esc_attr( $settings['test_secret'] ); ?>" autocomplete="off" />
								<p class="description"><?php echo esc_html__( 'Stripe secret key starting with sk_test_.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_live_secret"><?php echo esc_html__( 'Live Secret Key', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="password" class="regular-text" id="sag_live_secret" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[live_secret]" value="<?php echo esc_attr( $settings['live_secret'] ); ?>" autocomplete="off" />
								<p class="description"><?php echo esc_html__( 'Stripe secret key starting with sk_live_.', 'stripe-api-generator' ); ?></p>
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
								<input type="url" class="regular-text" id="sag_success_url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[success_url]" value="<?php echo esc_attr( $settings['success_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/?sag=success' ) ); ?>" />
								<p class="description"><?php echo esc_html__( 'Used when the request does not include success_url.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sag_cancel_url"><?php echo esc_html__( 'Default Cancel URL', 'stripe-api-generator' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="sag_cancel_url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cancel_url]" value="<?php echo esc_attr( $settings['cancel_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/?sag=cancel' ) ); ?>" />
								<p class="description"><?php echo esc_html__( 'Used when the request does not include cancel_url.', 'stripe-api-generator' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save Settings', 'stripe-api-generator' ) ); ?>
			</form>
		</div>
		<script>
		(function () {
			var btn = document.getElementById('sag-generate-api-key');
			var input = document.getElementById('sag_api_key');
			if (!btn || !input) return;
			btn.addEventListener('click', function () {
				var bytes = new Uint8Array(24);
				window.crypto.getRandomValues(bytes);
				input.value = Array.from(bytes, function (b) {
					return ('0' + b.toString(16)).slice(-2);
				}).join('');
			});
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
		return bin2hex( random_bytes( 24 ) );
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
		$override = esc_url_raw( $override );
		if ( $override ) {
			return $override;
		}

		$saved = esc_url_raw( (string) self::get( 'success_url' ) );
		return $saved ? $saved : home_url( '/?sag=success' );
	}

	/**
	 * Resolve cancel URL from request override or settings.
	 *
	 * @param string $override Optional per-request URL.
	 * @return string
	 */
	public static function resolve_cancel_url( $override = '' ) {
		$override = esc_url_raw( $override );
		if ( $override ) {
			return $override;
		}

		$saved = esc_url_raw( (string) self::get( 'cancel_url' ) );
		return $saved ? $saved : home_url( '/?sag=cancel' );
	}
}
