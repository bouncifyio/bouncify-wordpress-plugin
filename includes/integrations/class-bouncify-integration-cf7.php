<?php
/**
 * Contact Form 7 integration.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks `wpcf7_validate_email` and `wpcf7_validate_email*` (required-mail field).
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Integration_CF7 {

	/**
	 * Active when CF7 is loaded and the toggle is on.
	 *
	 * @return bool
	 */
	public function is_active() {
		$options = bouncify_form_guard_options();
		return ! empty( $options['enable_cf7'] ) && defined( 'WPCF7_VERSION' );
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wpcf7_validate_email', array( $this, 'validate_email_field' ), 10, 2 );
		add_filter( 'wpcf7_validate_email*', array( $this, 'validate_email_field' ), 10, 2 );
	}

	/**
	 * Validate a CF7 email field.
	 *
	 * @param WPCF7_Validation $result Validation result collector.
	 * @param WPCF7_FormTag    $tag    Form tag instance.
	 * @return WPCF7_Validation
	 */
	public function validate_email_field( $result, $tag ) {
		if ( ! is_object( $result ) || ! is_object( $tag ) || empty( $tag->name ) ) {
			return $result;
		}
		// Existing invalidation takes precedence; skip duplicate verification cost.
		if ( method_exists( $result, 'count_invalid' ) && $result->count_invalid() > 0 ) {
			return $result;
		}
		$value = isset( $_POST[ $tag->name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $tag->name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- form front-end submission, nonce handled by CF7.
		if ( '' === $value ) {
			return $result;
		}
		$decision = bouncify_form_guard_check( $value );
		if ( ! empty( $decision['blocked'] ) && method_exists( $result, 'invalidate' ) ) {
			$result->invalidate( $tag, esc_html( $decision['message'] ) );
		}
		return $result;
	}
}
