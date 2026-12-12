<?php
/**
 * WP Admin settings page (Settings → Bouncify Form Guard).
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings registration, rendering and the Test API Key AJAX endpoint.
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Admin {

	/**
	 * Option group / slug constants.
	 */
	const OPTION_KEY = 'bouncify_form_guard_options';

	/**
	 * Wire admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_ajax_bouncify_test_key', array( __CLASS__, 'ajax_test_key' ) );
	}

	/**
	 * Register the settings sub-page under Settings.
	 *
	 * @return void
	 */
	public static function add_settings_page() {
		add_options_page(
			'Bouncify Form Guard',
			'Bouncify Form Guard',
			'manage_options',
			self::OPTION_KEY,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Settings API registration with the sanitize callback.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::OPTION_KEY,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
				'default'           => bouncify_form_guard_defaults(),
			)
		);
	}

	/**
	 * Sanitize all inputs: trim key, clamp timeout 1-5 and TTL 300-86400,
	 * booleans coerced, message through sanitize_text_field.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_options( $input ) {
		$defaults = bouncify_form_guard_defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$clean                    = array();
		$clean['api_key']         = isset( $input['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $input['api_key'] ) ) : '';
		$clean['timeout']         = isset( $input['timeout'] ) ? (int) $input['timeout'] : 3;
		$clean['timeout']         = max( 1, min( 5, $clean['timeout'] ) );
		$clean['cache_enabled']   = empty( $input['cache_enabled'] ) ? 0 : 1;
		$clean['cache_ttl']       = isset( $input['cache_ttl'] ) ? (int) $input['cache_ttl'] : 900;
		$clean['cache_ttl']       = max( 300, min( DAY_IN_SECONDS, $clean['cache_ttl'] ) );
		$clean['debug_log']       = empty( $input['debug_log'] ) ? 0 : 1;
		$clean['rejection_message'] = isset( $input['rejection_message'] ) ? sanitize_text_field( wp_unslash( (string) $input['rejection_message'] ) ) : $defaults['rejection_message'];
		if ( '' === $clean['rejection_message'] ) {
			$clean['rejection_message'] = $defaults['rejection_message'];
		}

		foreach ( array( 'block_undeliverable', 'block_disposable', 'block_accept_all', 'block_role', 'block_free_email', 'enable_registration', 'enable_woocommerce', 'enable_cf7', 'enable_wpforms', 'enable_gforms' ) as $toggle ) {
			$clean[ $toggle ] = empty( $input[ $toggle ] ) ? 0 : 1;
		}

		return $clean;
	}

	/**
	 * Mask the stored API key for display: prefix + last 4 characters.
	 *
	 * @param string $key Stored key.
	 * @return string
	 */
	public static function mask_key( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return '';
		}
		$prefix = substr( $key, 0, 4 );
		$suffix = substr( $key, -4 );
		if ( strlen( $key ) <= 8 ) {
			return str_repeat( '•', strlen( $key ) );
		}
		return $prefix . '…' . $suffix;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options = bouncify_form_guard_options();
		$counters = get_option( 'bouncify_form_guard_counters', array() );
		if ( ! is_array( $counters ) ) {
			$counters = array();
		}
		$checked   = isset( $counters['checked_count'] ) ? (int) $counters['checked_count'] : 0;
		$blocked   = isset( $counters['blocked_count'] ) ? (int) $counters['blocked_count'] : 0;
		$fail_open = isset( $counters['fail_open_count'] ) ? (int) $counters['fail_open_count'] : 0;
		$cta_url   = 'https://app.bouncify.io/register?utm_source=wordpress_plugin&utm_medium=plg&utm_campaign=wp_org';
		?>
		<div class="wrap">
			<h1><?php echo esc_html( 'Bouncify Email Verification & Form Guard' ); ?></h1>

			<div style="background:#e7f5ef;border:1px solid #00a32a;border-left-width:4px;padding:12px 16px;margin:16px 0;border-radius:4px;">
				<strong><?php echo esc_html( 'New to Bouncify?' ); ?></strong>
				<?php echo esc_html( ' Get 100 free verification credits — no card required.' ); ?>
				<a href="<?php echo esc_url( $cta_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="margin-left:8px;"><?php echo esc_html( 'Get 100 Free Credits (No Card Required)' ); ?></a>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_KEY ); ?>

				<h2><?php echo esc_html( 'API' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bouncify-api-key"><?php echo esc_html( 'API Key' ); ?></label></th>
						<td>
							<input type="password" id="bouncify-api-key" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[api_key]" value="<?php echo esc_attr( $options['api_key'] ); ?>" autocomplete="new-password" class="regular-text" />
							<?php if ( ! empty( $options['api_key'] ) ) : ?>
								<p class="description"><?php echo esc_html( sprintf( 'Saved key: %s', self::mask_key( $options['api_key'] ) ) ); ?></p>
							<?php endif; ?>
							<p class="description">
								<?php echo esc_html( 'Find your API key in the Bouncify dashboard under API settings.' ); ?>
								<button type="button" class="button" id="bouncify-test-key"><?php echo esc_html( 'Test API Key' ); ?></button>
								<span id="bouncify-test-key-result" style="margin-left:8px;"></span>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncify-timeout"><?php echo esc_html( 'Timeout (seconds)' ); ?></label></th>
						<td>
							<select id="bouncify-timeout" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[timeout]">
								<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
									<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (int) $options['timeout'], $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
								<?php endfor; ?>
							</select>
							<p class="description"><?php echo esc_html( 'Requests slower than this fail open: the form is accepted and no credit is spent. Default 3 seconds.' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( 'Debug log' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[debug_log]" value="1" <?php checked( ! empty( $options['debug_log'] ) ); ?> /> <?php echo esc_html( 'Log redacted verification failures (domain and status only — email addresses are never logged).' ); ?></label>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html( 'Cache' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( 'Verification cache' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cache_enabled]" value="1" <?php checked( ! empty( $options['cache_enabled'] ) ); ?> /> <?php echo esc_html( 'Cache verdicts to avoid duplicate credit spend on retries.' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncify-cache-ttl"><?php echo esc_html( 'Cache TTL (minutes)' ); ?></label></th>
						<td>
							<input type="number" id="bouncify-cache-ttl" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cache_ttl]" value="<?php echo esc_attr( (string) round( (int) $options['cache_ttl'] / 60 ) ); ?>" min="5" max="1440" step="1" class="small-text" />
							<p class="description"><?php echo esc_html( '5–1440 minutes. Default 15. Cached entries are keyed by a salted hash — email addresses are never stored in the cache key.' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html( 'Blocking rules' ); ?></h2>
				<p class="description"><?php echo esc_html( 'When the verification service is unavailable or out of credits, submissions always fail open (accepted).' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( 'Block' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[block_undeliverable]" value="1" <?php checked( ! empty( $options['block_undeliverable'] ) ); ?> /> <?php echo esc_html( 'Undeliverable / invalid (default on)' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[block_disposable]" value="1" <?php checked( ! empty( $options['block_disposable'] ) ); ?> /> <?php echo esc_html( 'Disposable addresses (default on)' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[block_accept_all]" value="1" <?php checked( ! empty( $options['block_accept_all'] ) ); ?> /> <?php echo esc_html( 'Accept-all (catch-all) domains (default off)' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[block_role]" value="1" <?php checked( ! empty( $options['block_role'] ) ); ?> /> <?php echo esc_html( 'Role-based addresses (info@, support@…) (default off)' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[block_free_email]" value="1" <?php checked( ! empty( $options['block_free_email'] ) ); ?> /> <?php echo esc_html( 'Free email providers (gmail.com, yahoo.com…) (default off, for B2B-only forms)' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bouncify-rejection-message"><?php echo esc_html( 'Rejection message' ); ?></label></th>
						<td>
							<input type="text" id="bouncify-rejection-message" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rejection_message]" value="<?php echo esc_attr( $options['rejection_message'] ); ?>" class="regular-text" />
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html( 'Integrations' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( 'Enable on' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_registration]" value="1" <?php checked( ! empty( $options['enable_registration'] ) ); ?> /> <?php echo esc_html( 'WordPress registration' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_woocommerce]" value="1" <?php checked( ! empty( $options['enable_woocommerce'] ) ); ?> /> <?php echo esc_html( 'WooCommerce checkout & account registration' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_cf7]" value="1" <?php checked( ! empty( $options['enable_cf7'] ) ); ?> /> <?php echo esc_html( 'Contact Form 7' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_wpforms]" value="1" <?php checked( ! empty( $options['enable_wpforms'] ) ); ?> /> <?php echo esc_html( 'WPForms' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enable_gforms]" value="1" <?php checked( ! empty( $options['enable_gforms'] ) ); ?> /> <?php echo esc_html( 'Gravity Forms' ); ?></label>
								<p class="description"><?php echo esc_html( 'Integrations only activate when the target plugin is installed and active.' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html( 'Statistics' ); ?></h2>
				<p>
					<strong><?php echo esc_html( (string) $checked ); ?></strong> <?php echo esc_html( 'addresses checked' ); ?> ·
					<strong><?php echo esc_html( (string) $blocked ); ?></strong> <?php echo esc_html( 'blocked' ); ?> ·
					<strong><?php echo esc_html( (string) $fail_open ); ?></strong> <?php echo esc_html( 'fail-open passes' ); ?>
				</p>
				<p class="description"><?php echo esc_html( 'Aggregate counts only — no email addresses or personal data are stored.' ); ?></p>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * AJAX: live API-key test. Nonce + capability enforced; response is a
	 * masked status summary only (never the raw response body).
	 *
	 * @return void
	 */
	public static function ajax_test_key() {
		check_ajax_referer( 'bouncify_test_key', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
		}

		$key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		if ( '' === $key ) {
			$options = bouncify_form_guard_options();
			$key     = isset( $options['api_key'] ) ? $options['api_key'] : '';
		}
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => 'No API key saved or provided.' ) );
		}

		$client               = new Bouncify_API_Client( array_merge( bouncify_form_guard_options(), array( 'api_key' => $key, 'cache_enabled' => 0 ) ) );
		$probe_address        = 'form-guard-probe@bouncify-test.invalid';
		$result               = $client->verify( $probe_address );

		// Normalise the probe outcome into a masked, PII-free summary.
		if ( 'fail_open' === $result['state'] ) {
			$message = 'Service unreachable — forms will fail open. Verify your key in the Bouncify dashboard.';
		} elseif ( 'local_invalid' === $result['state'] ) {
			$message = 'Probe rejected locally — service did not run.';
		} else {
			$message = 'API key accepted — verification ran (probe result: ' . $result['result'] . ').';
		}

		wp_send_json_success(
			array(
				'message'   => $message,
				'masked'    => self::mask_key( $key ),
			)
		);
	}
}
