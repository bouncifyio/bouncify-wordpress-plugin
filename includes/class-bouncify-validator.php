<?php
/**
 * Blocking rules and decision logic.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps a client verdict to a block/allow decision using the configured rules.
 *
 * Fail-open verdicts NEVER block — the form submission proceeds (banked CR,
 * non-negotiable guard).
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_Validator {

	/**
	 * Merged plugin options.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param array $options Merged options.
	 */
	public function __construct( $options = array() ) {
		$this->options = $options;
	}

	/**
	 * Decide what to do with a verify result.
	 *
	 * @param array  $result Client payload from Bouncify_API_Client::verify().
	 * @param string $email  Email (only used for the redacted log domain extraction).
	 * @return array {blocked: bool, reason: string, message: string}
	 */
	public function decide( $result, $email = '' ) {
		$message = isset( $this->options['rejection_message'] ) && '' !== trim( (string) $this->options['rejection_message'] )
			? (string) $this->options['rejection_message']
			: 'Please enter a valid, deliverable email address.';

		// Fail-open guard: any non-success state allows the submission.
		if ( ! isset( $result['state'] ) || 'success' !== $result['state'] ) {
			return array(
				'blocked' => false,
				'reason'  => isset( $result['state'] ) ? $result['state'] : 'no_state',
				'message' => '',
			);
		}

		$map = array(
			'invalid'  => 'block_undeliverable',
			'unknown'  => 'block_undeliverable',
		);

		$reason = '';
		if ( isset( $map[ $result['result'] ] ) && ! empty( $this->options[ $map[ $result['result'] ] ] ) ) {
			$reason = 'undeliverable';
		} elseif ( 'catch_all' === $result['result'] && ! empty( $this->options['block_accept_all'] ) ) {
			$reason = 'accept_all';
		} elseif ( ! empty( $result['flags'] ) ) {
			if ( ! empty( $result['flags']['disposable'] ) && ! empty( $this->options['block_disposable'] ) ) {
				$reason = 'disposable';
			} elseif ( ! empty( $result['flags']['accept_all'] ) && ! empty( $this->options['block_accept_all'] ) ) {
				$reason = 'accept_all';
			} elseif ( ! empty( $result['flags']['role'] ) && ! empty( $this->options['block_role'] ) ) {
				$reason = 'role';
			} elseif ( ! empty( $result['flags']['free_email'] ) && ! empty( $this->options['block_free_email'] ) ) {
				$reason = 'free_email';
			}
		}

		if ( '' === $reason ) {
			return array(
				'blocked' => false,
				'reason'  => 'allowed',
				'message' => '',
			);
		}

		bouncify_form_guard_redacted_log( 'blocked-' . $reason, $email, $result['result'] );
		bouncify_form_guard_bump_counter( 'blocked_count' );

		return array(
			'blocked' => true,
			'reason'  => $reason,
			'message' => $message,
		);
	}
}
