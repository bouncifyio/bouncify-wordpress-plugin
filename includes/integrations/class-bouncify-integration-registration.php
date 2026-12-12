<?php
/**
 * WordPress core registration integration.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the `registration_errors` filter (WP core multisite + single site signup).
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Integration_Registration {

	/**
	 * Active when the WP registration toggle is on. Core registration is always present.
	 *
	 * @return bool
	 */
	public function is_active() {
		$options = bouncify_form_guard_options();
		return ! empty( $options['enable_registration'] );
	}

	/**
	 * Register the hook.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'registration_errors', array( $this, 'validate_registration' ), 10, 3 );
	}

	/**
	 * Validate the registration email.
	 *
	 * @param WP_Error $errors    Accumulated registration errors.
	 * @param string   $login     Sanitized username.
	 * @param string   $email     Sanitized email address.
	 * @return WP_Error
	 */
	public function validate_registration( $errors, $login, $email ) {
		if ( is_wp_error( $errors ) && $errors->get_error_messages() ) {
			// Existing errors take precedence; do not stack verification cost.
			return $errors;
		}
		$decision = bouncify_form_guard_check( $email );
		if ( ! empty( $decision['blocked'] ) && is_wp_error( $errors ) ) {
			$errors->add( 'bouncify_blocked', esc_html( $decision['message'] ) );
		}
		return $errors;
	}
}
