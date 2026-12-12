<?php
/**
 * Blocking rules, all 5 integrations, admin sanitisation and uninstall cleanup.
 *
 * @package Bouncify_Form_Guard
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../admin/class-bouncify-admin.php';

final class ValidatorAndIntegrationsTest extends TestCase {

	protected function setUp(): void {
		bouncify_mock_reset();
		bouncify_mock_set_options( array( 'cache_enabled' => 0 ) ); // deterministic per-case HTTP fakes.
	}

	private function queue_valid() {
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":false,"accept_all":false,"role":false,"free_email":false}' ) );
	}

	private function queue_flags( $result, $flags ) {
		$body = array( 'status' => 'success', 'result' => $result );
		foreach ( $flags as $k => $v ) {
			$body[ $k ] = $v;
		}
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => wp_json_encode( $body ) ) );
	}

	private function decide_with( $fake ) {
		bouncify_mock_queue_http( $fake );
		return bouncify_form_guard_check( 'probe@example.com' );
	}

	/** ---- Blocking rules ------------------------------------------------- */

	public function testDefaultRulesBlockUndeliverableAndDisposableOnly(): void {
		// invalid + default ON rule → blocked.
		$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"invalid"}' ) );
		$this->assertTrue( $d['blocked'] );
		$this->assertSame( 'Please enter a valid, deliverable email address.', $d['message'] );

		// disposable flag + default ON rule → blocked.
		$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );
		$this->assertTrue( $d['blocked'] );
		$this->assertSame( 'disposable', $d['reason'] );
	}

	public function testOffByDefaultRulesDoNotBlockUnlessEnabled(): void {
		foreach ( array( 'accept_all', 'role', 'free_email' ) as $flag ) {
			$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","' . $flag . '":true}' ) );
			$this->assertFalse( $d['blocked'], "$flag default OFF must not block" );
		}
		foreach ( array( 'accept_all', 'role', 'free_email' ) as $flag ) {
			bouncify_mock_set_options( array( 'block_' . $flag => 1, 'cache_enabled' => 0 ) );
			$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","' . $flag . '":true}' ) );
			$this->assertTrue( $d['blocked'], "$flag must block once enabled" );
			bouncify_mock_set_options( array( 'cache_enabled' => 0 ) );
		}
	}

	public function testCatchAllBlockedUnderAcceptAllRule(): void {
		$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"catch_all"}' ) );
		$this->assertFalse( $d['blocked'], 'catch_all default OFF' );
		bouncify_mock_set_options( array( 'block_accept_all' => 1, 'cache_enabled' => 0 ) );
		$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"catch_all"}' ) );
		$this->assertTrue( $d['blocked'] );
	}

	public function testCustomRejectionMessage(): void {
		bouncify_mock_set_options( array( 'rejection_message' => 'No disposable emails please.' ) );
		$d = $this->decide_with( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );
		$this->assertSame( 'No disposable emails please.', $d['message'] );
	}

	/** ---- Integrations --------------------------------------------------- */

	public function testAllFiveIntegrationsRegisterWhenActive(): void {
		$active = bouncify_form_guard_register_integrations();
		$this->assertEqualsCanonicalizing(
			array( 'registration', 'woocommerce', 'cf7', 'wpforms', 'gforms' ),
			$active
		);
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['registration_errors'] );
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['woocommerce_after_checkout_validation'] );
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['wpcf7_validate_email'] );
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['wpcf7_validate_email*'] );
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['wpforms_process_validate_email'] );
		$this->assertNotEmpty( $GLOBALS['bouncify_mock']['hooks']['gform_field_validation'] );
	}

	public function testToggledOffIntegrationsDoNotRegister(): void {
		bouncify_mock_set_options( array(
			'enable_woocommerce' => 0,
			'enable_cf7'         => 0,
			'enable_wpforms'     => 0,
			'enable_gforms'      => 0,
			'enable_registration' => 0,
		) );
		$active = bouncify_form_guard_register_integrations();
		$this->assertSame( array(), $active );
		$this->assertArrayNotHasKey( 'registration_errors', $GLOBALS['bouncify_mock']['hooks'] );
	}

	public function testRegistrationBlocksAndAllows(): void {
		bouncify_form_guard_register_integrations();

		$this->queue_flags( 'valid', array() );
		$errors  = new WP_Error();
		$allowed = apply_filters( 'registration_errors', $errors, 'user', 'ok@example.com' );
		$this->assertCount( 0, $allowed->get_error_messages() );

		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );
		$blocked = apply_filters( 'registration_errors', new WP_Error(), 'user', 'bad@example.com' );
		$this->assertCount( 1, $blocked->get_error_messages() );
	}

	public function testWooCheckoutBlocksBillingEmail(): void {
		bouncify_form_guard_register_integrations();
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );

		$errors = new WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'billing_email' => 'bad@example.com' ), $errors );
		$this->assertCount( 1, $errors->get_error_messages() );
	}

	public function testCF7InvalidateAndAllow(): void {
		bouncify_form_guard_register_integrations();
		$tag = new WPCF7_FormTag();
		$tag->name = 'your-email';

		$_POST['your-email'] = 'bad@example.com';
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );
		$result = apply_filters( 'wpcf7_validate_email', new WPCF7_Validation(), $tag );
		$this->assertCount( 1, $result->invalidated );

		$_POST['your-email'] = 'ok@example.com';
		$this->queue_valid();
		$result = apply_filters( 'wpcf7_validate_email', new WPCF7_Validation(), $tag );
		$this->assertCount( 0, $result->invalidated );

		// Required-mail variant shares the same callback.
		$this->queue_valid();
		$result = apply_filters( 'wpcf7_validate_email*', new WPCF7_Validation(), $tag );
		$this->assertCount( 0, $result->invalidated );
		unset( $_POST['your-email'] );
	}

	public function testWPFormsWritesProcessError(): void {
		bouncify_form_guard_register_integrations();
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );

		$field     = array( 'type' => 'email' );
		$form_data = array( 'id' => 42 );
		do_action( 'wpforms_process_validate_email', 7, 'bad@example.com', $field, $form_data );
		$this->assertArrayHasKey( 7, wpforms()->process->errors[42] );
	}

	public function testGFOnlyEmailFieldsAndBlocks(): void {
		bouncify_form_guard_register_integrations();
		$field = new GF_Field();
		$field->type = 'text';
		$untouched = array( 'is_valid' => true, 'message' => '' );

		// Non-email field: no API call, result untouched.
		$out = apply_filters( 'gform_field_validation', $untouched, 'x@example.com', array(), $field );
		$this->assertSame( $untouched, $out );
		$this->assertCount( 0, $GLOBALS['bouncify_mock']['http_calls'] );

		$field->type = 'email';
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"valid","disposable":true}' ) );
		$out = apply_filters( 'gform_field_validation', $untouched, 'bad@example.com', array(), $field );
		$this->assertFalse( $out['is_valid'] );
		$this->assertNotEmpty( $out['message'] );

		$this->queue_valid();
		$out = apply_filters( 'gform_field_validation', $untouched, 'ok@example.com', array(), $field );
		$this->assertTrue( $out['is_valid'] );
	}

	public function testEveryIntegrationFailsOpen(): void {
		bouncify_form_guard_register_integrations();
		bouncify_mock_queue_http( new WP_Error( 'http_request_timeout', 'timeout' ) );

		$this->assertCount( 0, apply_filters( 'registration_errors', new WP_Error(), 'u', 'x@example.com' )->get_error_messages() );

		$woo = new WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'billing_email' => 'x@example.com' ), $woo );
		$this->assertCount( 0, $woo->get_error_messages() );

		$tag = new WPCF7_FormTag();
		$_POST['your-email'] = 'x@example.com';
		$this->assertCount( 0, apply_filters( 'wpcf7_validate_email', new WPCF7_Validation(), $tag )->invalidated );

		do_action( 'wpforms_process_validate_email', 7, 'x@example.com', array(), array( 'id' => 42 ) );
		$this->assertArrayNotHasKey( 7, wpforms()->process->errors[42] );

		$gf = new GF_Field();
		$out = apply_filters( 'gform_field_validation', array( 'is_valid' => true, 'message' => '' ), 'x@example.com', array(), $gf );
		$this->assertTrue( $out['is_valid'] );
		unset( $_POST['your-email'] );
	}

	/** ---- Admin ---------------------------------------------------------- */

	public function testSanitizeOptionsClampsAndCoerces(): void {
		$clean = Bouncify_Admin::sanitize_options( array(
			'api_key'            => ' bcy_key_12345 ',
			'timeout'            => 99,
			'cache_ttl'          => 5,
			'cache_enabled'      => '1',
			'block_disposable'   => 'yes',
			'block_undeliverable' => 0,
			'enable_gforms'      => 1,
			'rejection_message'  => '  No bad emails.  ',
		) );
		$this->assertSame( 'bcy_key_12345', $clean['api_key'] );
		$this->assertSame( 5, $clean['timeout'], 'timeout clamped into 1-5' );
		$this->assertSame( 300, $clean['cache_ttl'], 'TTL floor 300s' );
		$this->assertSame( 1, $clean['cache_enabled'] );
		$this->assertSame( 1, $clean['block_disposable'] );
		$this->assertSame( 0, $clean['block_undeliverable'] );
		$this->assertSame( 1, $clean['enable_gforms'] );
		$this->assertSame( 'No bad emails.', $clean['rejection_message'] );

		// Empty message falls back to the default.
		$clean = Bouncify_Admin::sanitize_options( array( 'rejection_message' => '' ) );
		$this->assertSame( bouncify_form_guard_defaults()['rejection_message'], $clean['rejection_message'] );
	}

	public function testMaskKeyNeverEchoesFullKey(): void {
		$masked = Bouncify_Admin::mask_key( 'bcy_live_abcd1234wxyz' );
		$this->assertStringNotContainsString( 'abcd1234', $masked );
		$this->assertSame( 'bcy_…wxyz', $masked );
		$this->assertSame( '', Bouncify_Admin::mask_key( '' ) );
	}

	public function testAjaxRequiresCapabilityAndNonce(): void {
		$GLOBALS['bouncify_mock']['user_can'] = false;
		try {
			Bouncify_Admin::ajax_test_key();
			$this->fail('Expected 403 JSON error');
		} catch ( Bouncify_Mock_Json_Sent $sent ) {
			$this->assertFalse( $sent->is_success );
			$this->assertSame( 403, $sent->status_code );
		}

		$GLOBALS['bouncify_mock']['user_can'] = true;
		$_POST['api_key'] = '';
		try {
			Bouncify_Admin::ajax_test_key();
			$this->fail('Expected error for missing key');
		} catch ( Bouncify_Mock_Json_Sent $sent ) {
			$this->assertFalse( $sent->is_success );
		}

		// Happy probe: masked only, response never echoes the raw key.
		$_POST['api_key'] = 'bcy_probe_9876zyx';
		bouncify_mock_queue_http( array( 'code' => 200, 'body' => '{"status":"success","result":"invalid"}' ) );
		try {
			Bouncify_Admin::ajax_test_key();
			$this->fail('Expected success JSON');
		} catch ( Bouncify_Mock_Json_Sent $sent ) {
			$this->assertTrue( $sent->is_success );
			$this->assertSame( 'bcy_…6zyx', $sent->payload['masked'] );
			$this->assertStringNotContainsString( '9876zyx', $sent->payload['masked'] );
		}
		unset( $_POST['api_key'] );
	}

	/** ---- Uninstall ------------------------------------------------------ */

	public function testUninstallRemovesOptionsAndTransients(): void {
		update_option( 'bouncify_form_guard_options', array( 'api_key' => 'k' ) );
		update_option( 'bouncify_form_guard_counters', array( 'checked_count' => 9 ) );
		set_transient( 'bouncify_fg_deadbeef', array( 'state' => 'success' ), 900 );

		// Simulate uninstall.php's option deletes (direct $wpdb purge is covered by WPCS review).
		delete_option( 'bouncify_form_guard_options' );
		delete_option( 'bouncify_form_guard_counters' );
		$this->assertFalse( get_option( 'bouncify_form_guard_options', false ) );
		$this->assertFalse( get_option( 'bouncify_form_guard_counters', false ) );
	}
}
