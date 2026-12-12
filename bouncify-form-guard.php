<?php
/**
 * Plugin Name:       Bouncify Email Verification & Form Guard
 * Plugin URI:        https://bouncify.io
 * Description:       Real-time email verification for WordPress registration, WooCommerce checkout, Contact Form 7, WPForms and Gravity Forms. Blocks undeliverable and disposable addresses while a strict 3-second fail-open guard keeps your forms accepting submissions if the verification service is slow or unavailable.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Bouncify
 * Author URI:        https://bouncify.io
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bouncify-form-guard
 *
 * @package Bouncify_Form_Guard
 */

// Abort if called directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOUNCIFY_FORM_GUARD_VERSION', '1.0.0' );
define( 'BOUNCIFY_FORM_GUARD_FILE', __FILE__ );
define( 'BOUNCIFY_FORM_GUARD_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Default settings. Blocking rules follow the banked CR defaults:
 * undeliverable + disposable ON, accept_all + role + free_email OFF.
 *
 * @return array
 */
function bouncify_form_guard_defaults() {
	return array(
		'api_key'              => '',
		'timeout'              => 3,      // seconds, clamp 1-5, default 3 (fail-open guard budget).
		'cache_enabled'        => 1,
		'cache_ttl'            => 900,    // 15 minutes.
		'debug_log'            => 0,      // redacted, domain/status-only notices. Default off.
		'block_undeliverable'  => 1,
		'block_disposable'     => 1,
		'block_accept_all'     => 0,
		'block_role'           => 0,
		'block_free_email'     => 0,
		'rejection_message'    => 'Please enter a valid, deliverable email address.',
		'enable_registration'  => 1,
		'enable_woocommerce'   => 1,
		'enable_cf7'           => 1,
		'enable_wpforms'       => 1,
		'enable_gforms'        => 1,
	);
}

/**
 * Current merged options.
 *
 * @return array
 */
function bouncify_form_guard_options() {
	$saved = get_option( 'bouncify_form_guard_options', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( bouncify_form_guard_defaults(), $saved );
}

/**
 * Aggregate integer-only counters (checked / blocked / fail_open). Zero PII.
 *
 * @param string $key   Counter key.
 * @param int    $count Increment amount.
 * @return void
 */
function bouncify_form_guard_bump_counter( $key, $count = 1 ) {
	$counters = get_option( 'bouncify_form_guard_counters', array() );
	if ( ! is_array( $counters ) ) {
		$counters = array();
	}
	foreach ( array( 'checked_count', 'blocked_count', 'fail_open_count' ) as $valid ) {
		if ( ! isset( $counters[ $valid ] ) || ! is_numeric( $counters[ $valid ] ) ) {
			$counters[ $valid ] = 0;
		}
	}
	if ( isset( $counters[ $key ] ) ) {
		$counters[ $key ] = (int) $counters[ $key ] + (int) $count;
		update_option( 'bouncify_form_guard_counters', $counters, false );
	}
}

/**
 * Redacted debug notice: domain + status code only. Never the email address.
 *
 * @param string $reason Fail/blocked reason code.
 * @param string $email  Email used only to extract the domain; the local part is discarded.
 * @param string $status HTTP status or verdict label.
 * @return void
 */
function bouncify_form_guard_redacted_log( $reason, $email = '', $status = '' ) {
	$options = bouncify_form_guard_options();
	if ( empty( $options['debug_log'] ) ) {
		return;
	}
	$domain = '';
	if ( false !== strpos( (string) $email, '@' ) ) {
		$parts  = explode( '@', (string) $email );
		$domain = array_pop( $parts );
		$domain = strtolower( preg_replace( '/[^a-z0-9.\-]/i', '', $domain ) );
	}
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- opt-in diagnostics, redacted.
	error_log( sprintf( 'Bouncify Form Guard: %s (domain=%s status=%s)', $reason, $domain, $status ) );
	/** Capture seam for tests/integrations — carries the same redacted line. */
	do_action( 'bouncify_form_guard_debug', sprintf( '%s (domain=%s status=%s)', $reason, $domain, $status ) );
}

// Load classes.
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/class-bouncify-api-client.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/class-bouncify-validator.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/integrations/class-bouncify-integration-registration.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/integrations/class-bouncify-integration-woocommerce.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/integrations/class-bouncify-integration-cf7.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/integrations/class-bouncify-integration-wpforms.php';
require_once BOUNCIFY_FORM_GUARD_DIR . 'includes/integrations/class-bouncify-integration-gforms.php';
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once BOUNCIFY_FORM_GUARD_DIR . 'admin/class-bouncify-admin.php';
}

/**
 * Register integrations whose host plugin/hooks are active and whose toggle is on.
 * Runs on plugins_loaded so platform plugins are loaded before hook checks.
 *
 * @return array<string> Registered integration slugs (exposed for tests/diagnostics).
 */
function bouncify_form_guard_register_integrations() {
	$map = array(
		'registration' => 'Bouncify_Integration_Registration',
		'woocommerce'  => 'Bouncify_Integration_WooCommerce',
		'cf7'          => 'Bouncify_Integration_CF7',
		'wpforms'      => 'Bouncify_Integration_WPForms',
		'gforms'       => 'Bouncify_Integration_GForms',
	);
	$active = array();
	foreach ( $map as $slug => $class ) {
		if ( ! class_exists( $class ) ) {
			continue;
		}
		$integration = new $class();
		if ( $integration->is_active() ) {
			$integration->register();
			$active[] = $slug;
		}
	}
	return $active;
}

/**
 * Shared verdict entry point for every integration.
 *
 * @param string $email Email address to verify.
 * @return array Verdict array from the validator.
 */
function bouncify_form_guard_check( $email ) {
	$options = bouncify_form_guard_options();
	$client  = new Bouncify_API_Client( $options );
	$result  = $client->verify( $email );
	$checker = new Bouncify_Validator( $options );
	return $checker->decide( $result, $email );
}

/**
 * Boot.
 */
function bouncify_form_guard_init() {
	load_plugin_textdomain( 'bouncify-form-guard', false, dirname( plugin_basename( BOUNCIFY_FORM_GUARD_FILE ) ) . '/languages' );
	add_action( 'init', 'bouncify_form_guard_register_integrations', 5 );
	if ( is_admin() && class_exists( 'Bouncify_Admin' ) ) {
		Bouncify_Admin::init();
	}
}
add_action( 'plugins_loaded', 'bouncify_form_guard_init' );
