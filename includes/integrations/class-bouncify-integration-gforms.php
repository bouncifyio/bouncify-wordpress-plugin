<?php
/**
 * Gravity Forms integration.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks `gform_field_validation` for email-type fields.
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Integration_GForms {

	/**
	 * Active when Gravity Forms is loaded and the toggle is on.
	 *
	 * @return bool
	 */
	public function is_active() {
		$options = bouncify_form_guard_options();
		return ! empty( $options['enable_gforms'] ) && class_exists( 'GFCommon' );
	}

	/**
	 * Register the hook.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'gform_field_validation', array( $this, 'validate_email_field' ), 10, 4 );
	}

	/**
	 * Validate email fields during submission.
	 *
	 * @param array|bool $result Validation result array (is_valid + message) or boolean.
	 * @param mixed      $value  Submitted value.
	 * @param array      $form   Form object/array.
	 * @param object     $field  Field object.
	 * @return array|bool
	 */
	public function validate_email_field( $result, $value, $form, $field ) {
		// Only email fields; leave every other field untouched.
		if ( ! is_object( $field ) || isset( $field->type ) && 'email' !== $field->type ) {
			return $result;
		}
		// Respect an already-invalid field; do not stack verification cost.
		if ( is_array( $result ) && isset( $result['is_valid'] ) && ! $result['is_valid'] ) {
			return $result;
		}
		$value = is_array( $value ) ? implode( '', array_map( 'strval', $value ) ) : (string) $value;
		$value = trim( $value );
		if ( '' === $value ) {
			return $result;
		}
		$decision = bouncify_form_guard_check( sanitize_text_field( $value ) );
		if ( ! empty( $decision['blocked'] ) ) {
			return array(
				'is_valid' => false,
				'message'  => esc_html( $decision['message'] ),
			);
		}
		return $result;
	}
}
