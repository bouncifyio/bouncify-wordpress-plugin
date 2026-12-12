<?php
/**
 * WPForms integration.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks `wpforms_process_validate_email`.
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Integration_WPForms {

	/**
	 * Active when WPForms is loaded and the toggle is on.
	 *
	 * @return bool
	 */
	public function is_active() {
		$options = bouncify_form_guard_options();
		return ! empty( $options['enable_wpforms'] ) && defined( 'WPFORMS_VERSION' );
	}

	/**
	 * Register the hook.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wpforms_process_validate_email', array( $this, 'validate_email_field' ), 10, 4 );
	}

	/**
	 * Validate a WPForms email field.
	 *
	 * @param int   $field_id     Field ID.
	 * @param mixed $field_submit Submitted value (string or array).
	 * @param array $field        Field settings.
	 * @param array $form_data    Form data.
	 * @return void
	 */
	public function validate_email_field( $field_id, $field_submit, $field, $form_data ) {
		$value = is_array( $field_submit ) ? implode( ' ', array_map( 'strval', $field_submit ) ) : (string) $field_submit;
		$value = trim( $value );
		if ( '' === $value ) {
			return;
		}
		$decision = bouncify_form_guard_check( sanitize_text_field( $value ) );
		if ( empty( $decision['blocked'] ) ) {
			return;
		}
		// Official WPForms error registration surface.
		if ( function_exists( 'wpforms' ) && isset( wpforms()->process->errors[ $form_data['id'] ] ) ) {
			wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html( $decision['message'] );
		}
	}
}
