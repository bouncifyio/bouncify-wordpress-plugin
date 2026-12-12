<?php
/**
 * WooCommerce checkout + account registration integration.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks `woocommerce_after_checkout_validation` and `woocommerce_registration_errors`.
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Integration_WooCommerce {

	/**
	 * Active when WooCommerce is loaded and the toggle is on.
	 *
	 * @return bool
	 */
	public function is_active() {
		$options = bouncify_form_guard_options();
		return ! empty( $options['enable_woocommerce'] ) && class_exists( 'WooCommerce' );
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout' ), 10, 2 );
		add_filter( 'woocommerce_registration_errors', array( $this, 'validate_registration' ), 10, 3 );
	}

	/**
	 * Checkout validation (billing email).
	 *
	 * @param array    $data   Checkout posted data.
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public function validate_checkout( $data, $errors ) {
		if ( ! is_wp_error( $errors ) || $errors->get_error_messages() ) {
			return;
		}
		$email = isset( $data['billing_email'] ) ? sanitize_text_field( wp_unslash( $data['billing_email'] ) ) : '';
		if ( '' === $email ) {
			return;
		}
		$decision = bouncify_form_guard_check( $email );
		if ( ! empty( $decision['blocked'] ) ) {
			$errors->add( 'bouncify_blocked', esc_html( $decision['message'] ) );
		}
	}

	/**
	 * My-account registration validation.
	 *
	 * @param WP_Error $validation_error Error object.
	 * @param string   $login            Username.
	 * @param string   $email            Email.
	 * @return WP_Error
	 */
	public function validate_registration( $validation_error, $login, $email ) {
		if ( ! is_wp_error( $validation_error ) || $validation_error->get_error_messages() ) {
			return $validation_error;
		}
		$decision = bouncify_form_guard_check( $email );
		if ( ! empty( $decision['blocked'] ) ) {
			$validation_error->add( 'bouncify_blocked', esc_html( $decision['message'] ) );
		}
		return $validation_error;
	}
}
