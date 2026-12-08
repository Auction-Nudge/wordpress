<?php
/**
 * Security and type-safety regressions for request-string parsing.
 */

namespace AuctionNudge\Tests;

use WP_UnitTestCase;

class RequestParametersTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'an_options' );
	}

	private function collect_php_errors( callable $callback ) {
		$errors = [];
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$errors ) {
				$errors[] = $errstr;
				return true;
			}
		);

		try {
			$callback();
		} finally {
			restore_error_handler();
		}

		return $errors;
	}

	public function test_request_string_rejects_item_target() {
		$parameters = auction_nudge_request_parameters_from_request_string(
			'item_target/x"><svg onload=alert(1)>'
		);

		$this->assertArrayNotHasKey( 'item_target', $parameters );
		$this->assertSame( [], $parameters );
	}

	public function test_request_string_accepts_known_parameter_keys() {
		$parameters = auction_nudge_request_parameters_from_request_string(
			'SellerID/test_user/theme/grid/MaxEntries/12'
		);

		$this->assertSame( 'test_user', $parameters['SellerID'] );
		$this->assertSame( 'grid', $parameters['theme'] );
		$this->assertSame( '12', $parameters['MaxEntries'] );
	}

	public function test_request_string_drops_unknown_parameter_keys() {
		$parameters = auction_nudge_request_parameters_from_request_string(
			'evil/1/theme/grid'
		);

		$this->assertArrayNotHasKey( 'evil', $parameters );
		$this->assertSame( 'grid', $parameters['theme'] );
	}

	public function test_request_string_ignores_unpaired_tokens_without_warnings() {
		$parameters = null;

		$errors = $this->collect_php_errors(
			static function () use ( &$parameters ) {
				$parameters = auction_nudge_request_parameters_from_request_string(
					'theme/grid/SellerID'
				);
			}
		);

		$this->assertSame( [], $errors );
		$this->assertSame( 'grid', $parameters['theme'] );
		$this->assertArrayNotHasKey( 'SellerID', $parameters );
	}

	public function test_request_string_handles_empty_and_non_string_input() {
		$this->assertSame( [], auction_nudge_request_parameters_from_request_string( '' ) );
		$this->assertSame( [], auction_nudge_request_parameters_from_request_string( null ) );
		$this->assertSame( [], auction_nudge_request_parameters_from_request_string( [ 'theme/grid' ] ) );
	}

	public function test_request_string_sanitises_parameter_values() {
		$parameters = auction_nudge_request_parameters_from_request_string(
			'SellerID/foo<svg onload=alert(1)>'
		);

		$this->assertArrayHasKey( 'SellerID', $parameters );
		$this->assertStringNotContainsString( '<svg', $parameters['SellerID'] );
		$this->assertStringNotContainsString( 'onload', $parameters['SellerID'] );
	}
}
