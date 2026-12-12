<?php
/**
 * Uninstall cleanup: removes every bouncify_form_guard option, transient and
 * counter row. No data survives beyond the plugin.
 *
 * @package Bouncify_Form_Guard
 */

// Abort if WordPress is not uninstalling the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

// Settings + counters.
delete_option( 'bouncify_form_guard_options' );
delete_option( 'bouncify_form_guard_counters' );

// Transient cleanup: verdict-cache entries are keyed `bouncify_fg_<hmac>`.
// They carry no PII and expire on their own TTL; remove any leftovers now.
global $wpdb;

$option_pattern = $wpdb->esc_like( '_transient_bouncify_fg_' ) . '%';
$timeout_pattern = $wpdb->esc_like( '_transient_timeout_bouncify_fg_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time uninstall purge of transient rows; no WP API exists for prefix deletion.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$option_pattern,
		$timeout_pattern
	)
);
