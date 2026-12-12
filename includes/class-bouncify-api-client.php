<?php
/**
 * Bouncify verification API client with strict fail-open timeout guard.
 *
 * @package Bouncify_Form_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calls GET https://api.bouncify.io/v1/verify with a <=3s (configurable 1-5s) timeout.
 *
 * Non-negotiable contract: on WP_Error (timeout/DNS/...), HTTP >= 500, HTTP 429,
 * HTTP 401/402, malformed body, success === false, or an unrecognised result the
 * client FAILS OPEN (returns state 'fail_open') so the form submission proceeds.
 *
 * @package Bouncify_Form_Guard
 */
class Bouncify_API_Client {

	/**
	 * Merged plugin options.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param array $options Merged options (see bouncify_form_guard_defaults()).
	 */
	public function __construct( $options = array() ) {
		$this->options = $options;
	}

	/**
	 * Clamp the configured timeout into the 1-5s guard band (default 3s).
	 *
	 * @return int
	 */
	public function get_timeout() {
		$timeout = isset( $this->options['timeout'] ) ? (int) $this->options['timeout'] : 3;
		if ( $timeout < 1 ) {
			$timeout = 1;
		}
		if ( $timeout > 5 ) {
			$timeout = 5;
		}
		return $timeout;
	}

	/**
	 * Whether the optional verdict cache is enabled.
	 *
	 * @return bool
	 */
	private function cache_enabled() {
		return ! empty( $this->options['cache_enabled'] );
	}

	/**
	 * Cache TTL in seconds, clamped 300s-24h. Default 15 minutes.
	 *
	 * @return int
	 */
	private function cache_ttl() {
		$ttl = isset( $this->options['cache_ttl'] ) ? (int) $this->options['cache_ttl'] : 900;
		if ( $ttl < 300 ) {
			$ttl = 300;
		}
		if ( $ttl > DAY_IN_SECONDS ) {
			$ttl = DAY_IN_SECONDS;
		}
		return $ttl;
	}

	/**
	 * PII-safe cache key: HMAC-SHA256 of the lowercased email under wp_salt('auth').
	 * The raw email (or any reversible form of it) never appears in the transient name.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public function cache_key( $email ) {
		return 'bouncify_fg_' . hash_hmac( 'sha256', strtolower( (string) $email ), wp_salt( 'auth' ) );
	}

	/**
	 * Verify an email address.
	 *
	 * @param string $email Email address.
	 * @return array {
	 *     @type string $state  'success' | 'fail_open' | 'local_invalid'.
	 *     @type string $result Bouncify result (valid|invalid|catch_all|unknown|...) or fail reason code.
	 *     @type array  $flags  disposable|accept_all|role|free_email booleans.
	 *     @type bool   $cached Whether this verdict came from the transient cache.
	 * }
	 */
	public function verify( $email ) {
		$email = trim( (string) $email );

		// Local syntax pre-flight: never spend an API credit on malformed input.
		if ( '' === $email || ! $this->looks_like_email( $email ) ) {
			bouncify_form_guard_redacted_log( 'local-syntax-invalid', $email, 'local' );
			return $this->payload( 'local_invalid', 'invalid', array(), false );
		}

		// Optional verdict cache (PII-safe HMAC key, non-PII payload).
		$key = $this->cache_key( $email );
		if ( $this->cache_enabled() ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) && isset( $cached['state'], $cached['result'] ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		bouncify_form_guard_bump_counter( 'checked_count' );

		$response = wp_remote_get(
			'https://api.bouncify.io/v1/verify',
			array(
				'timeout'     => $this->get_timeout(),
				'redirection' => 1,
				'body'        => array(
					'apikey' => isset( $this->options['api_key'] ) ? (string) $this->options['api_key'] : '',
					'email'  => $email,
				),
			)
		);

		// --- Strict fail-open ladder -------------------------------------------
		// 1. Transport failure: timeout, DNS, TLS, any WP_Error.
		if ( is_wp_error( $response ) ) {
			bouncify_form_guard_redacted_log( 'transport-error', $email, 'wp_error' );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'transport_error', array(), false );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		// 2/3/4. Server errors, rate limit, auth/credits — all fail open.
		if ( $code >= 500 ) {
			bouncify_form_guard_redacted_log( 'server-error', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'http_' . $code, array(), false );
		}
		if ( 429 === $code ) {
			bouncify_form_guard_redacted_log( 'rate-limited', $email, '429' );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'rate_limited', array(), false );
		}
		if ( 401 === $code || 402 === $code ) {
			bouncify_form_guard_redacted_log( 'auth-or-credits', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'http_' . $code, array(), false );
		}
		if ( $code < 200 || $code >= 300 ) {
			// Unexpected non-2xx (e.g. 3xx exhausted, 4xx other): fail open, do not guess.
			bouncify_form_guard_redacted_log( 'unexpected-status', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'http_' . $code, array(), false );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		// 5. Malformed body.
		if ( ! is_array( $data ) ) {
			bouncify_form_guard_redacted_log( 'malformed-body', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'malformed_body', array(), false );
		}

		// 6. API-level failure: out of credits, invalid key payload, etc.
		if ( ! isset( $data['status'] ) || true !== $data['status'] && 'success' !== $data['status'] ) {
			bouncify_form_guard_redacted_log( 'api-success-false', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'api_error', array(), false );
		}

		// 7. Unrecognised result — fail open rather than guess.
		$result = isset( $data['result'] ) ? (string) $data['result'] : '';
		if ( '' === $result ) {
			bouncify_form_guard_redacted_log( 'missing-result', $email, (string) $code );
			bouncify_form_guard_bump_counter( 'fail_open_count' );
			return $this->payload( 'fail_open', 'missing_result', array(), false );
		}

		// --- Success path -------------------------------------------------------
		$flags = array(
			'disposable' => ! empty( $data['disposable'] ),
			'accept_all' => ! empty( $data['accept_all'] ),
			'role'       => ! empty( $data['role'] ),
			'free_email' => ! empty( $data['free_email'] ),
		);

		$payload = $this->payload( 'success', strtolower( $result ), $flags, false );
		if ( $this->cache_enabled() ) {
			set_transient( $key, $payload, $this->cache_ttl() );
		}
		return $payload;
	}

	/**
	 * Normalised payload shape.
	 *
	 * @param string $state  success|fail_open|local_invalid.
	 * @param string $result Result or reason code.
	 * @param array  $flags  Status flags.
	 * @param bool   $cached Cached?
	 * @return array
	 */
	private function payload( $state, $result, $flags, $cached ) {
		return array(
			'state'  => $state,
			'result' => $result,
			'flags'  => array(
				'disposable' => ! empty( $flags['disposable'] ),
				'accept_all' => ! empty( $flags['accept_all'] ),
				'role'       => ! empty( $flags['role'] ),
				'free_email' => ! empty( $flags['free_email'] ),
			),
			'cached' => (bool) $cached,
		);
	}

	/**
	 * Conservative syntax pre-flight (mirrors the HTML5 email grammar).
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	private function looks_like_email( $email ) {
		if ( strlen( $email ) > 254 || substr_count( $email, '@' ) !== 1 ) {
			return false;
		}
		return (bool) preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email );
	}
}
