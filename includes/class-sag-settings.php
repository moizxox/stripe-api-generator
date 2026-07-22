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
						<!-- More fields added in subsequent commits -->
					</tbody>
				</table>
				<?php submit_button( __( 'Save Settings', 'stripe-api-generator' ) ); ?>
			</form>
		</div>
		<?php
	}
}
