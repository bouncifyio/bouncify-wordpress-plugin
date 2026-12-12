<?php
/**
 * WordPress function mocks for PHPUnit. Loads BEFORE any plugin file so the
 * plugin runs unmodified against a faithful WP surface in-memory.
 *
 * @package Bouncify_Form_Guard
 */

// phpcs:ignore WordPress.NamingConventions -- test harness.

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['bouncify_mock'] = array(
	'options'          => array(),   // name => value.
	'autoloaded'       => array(),   // name => true (update_option autoload flag bookkeeping).
	'transients'       => array(),   // key => [value, expiry].
	'hooks'            => array(),   // tag => [ [callback, priority, args], ... ].
	'did_actions'      => array(),   // tag => count.
	'http_responses'   => array(),   // queue of fakes consumed by wp_remote_get().
	'http_calls'       => array(),   // log of wp_remote_get() invocations.
	'error_log'        => array(),   // captured error_log lines.
	'user_can'         => true,
	'nonces_valid'     => true,
	'salt'             => 'unit-test-salt-0f4a',
);

/**
 * Reset all mock state between tests.
 *
 * @return void
 */
function bouncify_mock_reset() {
	$GLOBALS['bouncify_mock']['options']        = array();
	$GLOBALS['bouncify_mock']['transients']     = array();
	$GLOBALS['bouncify_mock']['hooks']          = array();
	$GLOBALS['bouncify_mock']['did_actions']    = array();
	$GLOBALS['bouncify_mock']['http_responses'] = array();
	$GLOBALS['bouncify_mock']['http_calls']     = array();
	$GLOBALS['bouncify_mock']['error_log']      = array();
	$GLOBALS['bouncify_mock']['user_can']       = true;
	$GLOBALS['bouncify_mock']['nonces_valid']   = true;
	$GLOBALS['bouncify_mock_wpforms']           = null;
	unset( $_POST );
}

/**
 * Queue a fake HTTP response (WP_Error or [code, body] array shape).
 *
 * @param mixed $fake WP_Error or array with 'code' and 'body' keys.
 * @return void
 */
function bouncify_mock_queue_http( $fake ) {
	$GLOBALS['bouncify_mock']['http_responses'][] = $fake;
}

function get_option( $name, $default = false ) {
	if ( isset( $GLOBALS['bouncify_mock']['options'][ $name ] ) ) {
		return $GLOBALS['bouncify_mock']['options'][ $name ];
	}
	if ( 'bouncify_form_guard_options' === $name ) {
		return $default;
	}
	return $default;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['bouncify_mock']['options'][ $name ] = $value;
	return true;
}

function add_option( $name, $value, $deprecated = '', $autoload = null ) {
	if ( ! isset( $GLOBALS['bouncify_mock']['options'][ $name ] ) ) {
		$GLOBALS['bouncify_mock']['options'][ $name ] = $value;
	}
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['bouncify_mock']['options'][ $name ] );
	return true;
}

function get_transient( $key ) {
	if ( ! isset( $GLOBALS['bouncify_mock']['transients'][ $key ] ) ) {
		return false;
	}
	$entry = $GLOBALS['bouncify_mock']['transients'][ $key ];
	if ( $entry['expiry'] > 0 && $entry['expiry'] < time() ) {
		unset( $GLOBALS['bouncify_mock']['transients'][ $key ] );
		return false;
	}
	return $entry['value'];
}

function set_transient( $key, $value, $expiry = 0 ) {
	$GLOBALS['bouncify_mock']['transients'][ $key ] = array(
		'value'  => $value,
		'expiry' => ( $expiry > 0 ) ? time() + $expiry : 0,
	);
	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['bouncify_mock']['transients'][ $key ] );
	return true;
}

function wp_salt( $scheme = 'auth' ) {
	return $GLOBALS['bouncify_mock']['salt'];
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['bouncify_mock']['http_calls'][] = array( 'url' => $url, 'args' => $args );
	if ( empty( $GLOBALS['bouncify_mock']['http_responses'] ) ) {
		// Default: timeout fail-open path.
		return new WP_Error( 'http_request_timeout', 'cURL error 28: Operation timed out' );
	}
	$fake = array_shift( $GLOBALS['bouncify_mock']['http_responses'] );
	if ( $fake instanceof WP_Error ) {
		return $fake;
	}
	$code = isset( $fake['code'] ) ? $fake['code'] : 200;
	$body = isset( $fake['body'] ) ? $fake['body'] : '';
	return array(
		'response' => array( 'code' => $code, 'message' => 'OK' ),
		'body'     => $body,
	);
}

function wp_remote_retrieve_response_code( $response ) {
	return ( is_array( $response ) && isset( $response['response']['code'] ) ) ? (int) $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return ( is_array( $response ) && isset( $response['body'] ) ) ? $response['body'] : '';
}

function wp_remote_retrieve_response_message( $response ) {
	return ( is_array( $response ) && isset( $response['response']['message'] ) ) ? $response['response']['message'] : '';
}

function sanitize_text_field( $str ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', (string) $str ) );
}

function wp_unslash( $value ) {
	return $value;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

function esc_url( $url ) {
	return (string) $url;
}

function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- mock.
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['bouncify_mock']['hooks'][ $tag ][] = array(
		'callback' => $callback,
		'priority' => $priority,
		'args'     => $accepted_args,
	);
	return true;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_filter( $tag, $callback, $priority, $accepted_args );
}

function apply_filters( $tag, $value, ...$rest ) {
	if ( empty( $GLOBALS['bouncify_mock']['hooks'][ $tag ] ) ) {
		return $value;
	}
	$args = array_merge( array( $value ), $rest );
	foreach ( $GLOBALS['bouncify_mock']['hooks'][ $tag ] as $hook ) {
		$args[0] = call_user_func_array( $hook['callback'], array_slice( $args, 0, $hook['args'] ) );
	}
	return $args[0];
}

function do_action( $tag, ...$args ) {
	if ( isset( $GLOBALS['bouncify_mock']['did_actions'][ $tag ] ) ) {
		$GLOBALS['bouncify_mock']['did_actions'][ $tag ]++;
	} else {
		$GLOBALS['bouncify_mock']['did_actions'][ $tag ] = 1;
	}
	if ( empty( $GLOBALS['bouncify_mock']['hooks'][ $tag ] ) ) {
		return;
	}
	foreach ( $GLOBALS['bouncify_mock']['hooks'][ $tag ] as $hook ) {
		call_user_func_array( $hook['callback'], array_slice( $args, 0, $hook['args'] ) );
	}
}

function did_action( $tag ) {
	return isset( $GLOBALS['bouncify_mock']['did_actions'][ $tag ] ) ? $GLOBALS['bouncify_mock']['did_actions'][ $tag ] : 0;
}

function register_setting( $group, $name, $args = array() ) {
	// Recorded as a hook for the admin test to inspect.
	$GLOBALS['bouncify_mock']['hooks'][ '__register_setting' ][] = array( 'callback' => array( $group, $name, $args ), 'priority' => 0, 'args' => 1 );
	return true;
}

function load_plugin_textdomain( $domain, $deprecated = false, $path = false ) {
	return true;
}

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function is_admin() {
	return false;
}

function current_user_can( $cap ) {
	return $GLOBALS['bouncify_mock']['user_can'];
}

function check_ajax_referer( $action, $query_arg = false, $die = true ) {
	return $GLOBALS['bouncify_mock']['nonces_valid'];
}

/**
 * JSON-send mocks: throw a captured exception so tests can assert payloads.
 */
class Bouncify_Mock_Json_Sent extends Exception {
	public $is_success;
	public $payload;
	public $status_code;
	public function __construct( $is_success, $payload, $status_code = 200 ) {
		$this->is_success   = $is_success;
		$this->payload      = $payload;
		$this->status_code  = $status_code;
		parent::__construct( 'wp_send_json' );
	}
}

function wp_send_json_success( $data = null, $status_code = 200 ) {
	throw new Bouncify_Mock_Json_Sent( true, $data, $status_code );
}

function wp_send_json_error( $data = null, $status_code = 200 ) {
	throw new Bouncify_Mock_Json_Sent( false, $data, $status_code );
}

/**
 * Minimal WP_Error double.
 */
class WP_Error {
	public $code    = '';
	public $message = '';
	public $errors  = array();

	public function __construct( $code = '', $message = '', $data = array() ) {
		if ( '' !== $code ) {
			$this->errors[ $code ][] = $message;
			$this->code              = $code;
			$this->message           = $message;
		}
	}

	public function add( $code, $message, $data = array() ) {
		$this->errors[ $code ][] = $message;
		return true;
	}

	public function get_error_messages( $code = '' ) {
		if ( '' !== $code ) {
			return isset( $this->errors[ $code ] ) ? $this->errors[ $code ] : array();
		}
		$all = array();
		foreach ( $this->errors as $messages ) {
			$all = array_merge( $all, $messages );
		}
		return $all;
	}

	public function get_error_code() {
		foreach ( $this->errors as $code => $messages ) {
			return $code;
		}
		return '';
	}
}

class WPCF7_Validation {
	public $invalidated = array();

	public function invalidate( $tag, $message ) {
		$this->invalidated[] = array( 'name' => $tag->name, 'message' => $message );
	}

	public function count_invalid() {
		return count( $this->invalidated );
	}
}

class WPCF7_FormTag {
	public $name = 'your-email';
}

class WooCommerce {
}

class GFCommon {
}

class GF_Field {
	public $type = 'email';
}

/**
 * WPForms mock accessor. errors[id] is seeded by the test as needed.
 */
class Bouncify_Mock_WPForms_Process {
	public $errors = array( 42 => array() );
}

class Bouncify_Mock_WPForms {
	public $process;
	public function __construct() {
		$this->process = new Bouncify_Mock_WPForms_Process();
	}
}

function wpforms() {
	if ( ! isset( $GLOBALS['bouncify_mock_wpforms'] ) || ! $GLOBALS['bouncify_mock_wpforms'] instanceof Bouncify_Mock_WPForms ) {
		$GLOBALS['bouncify_mock_wpforms'] = new Bouncify_Mock_WPForms();
	}
	return $GLOBALS['bouncify_mock_wpforms'];
}

if ( ! defined( 'WPFORMS_VERSION' ) ) {
	define( 'WPFORMS_VERSION', '1.8' );
}
if ( ! defined( 'WPCF7_VERSION' ) ) {
	define( 'WPCF7_VERSION', '5.9' );
}

// Helper to reset plugin options to defaults for a test run.
function bouncify_mock_set_options( $overrides = array() ) {
	require_once ABSPATH . '../bouncify-form-guard.php';
	$GLOBALS['bouncify_mock']['options']['bouncify_form_guard_options'] = array_merge( bouncify_form_guard_defaults(), $overrides );
}
