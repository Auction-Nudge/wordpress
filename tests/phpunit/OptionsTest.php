<?php
/**
 * Security and type-safety regressions for settings and parameter helpers.
 */

namespace AuctionNudge\Tests;

use WP_UnitTestCase;

class OptionsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'an_options' );
	}

	public function tear_down() {
		delete_option( 'an_options' );
		parent::tear_down();
	}

	public function test_options_validate_handles_array_shaped_input() {
		$output = auction_nudge_options_validate(
			[
				'an_ebay_user' => [ '<script>alert(1)</script>' ],
				'an_ebay_site' => '3',
				'nested'       => [ 'value' ],
			]
		);

		$this->assertIsArray( $output );
		$this->assertSame( '3', $output['an_ebay_site'] );
		$this->assertArrayHasKey( 'an_ebay_user', $output );
		$this->assertIsString( $output['an_ebay_user'] );
		$this->assertStringNotContainsString( '<script>', $output['an_ebay_user'] );
	}

	public function test_options_validate_rejects_non_array_input() {
		$this->assertSame( [], auction_nudge_options_validate( 'not-an-array' ) );
	}

	public function test_update_settings_handles_array_shaped_values() {
		auction_nudge_update_settings(
			[
				'an_ebay_user' => [ '<script>bad</script>' ],
			]
		);

		$value = auction_nudge_get_settings( 'an_ebay_user' );

		$this->assertIsString( $value );
		$this->assertStringNotContainsString( '<script>', $value );
	}

	public function test_get_settings_handles_array_shaped_stored_value() {
		update_option( 'an_options', [ 'an_ebay_user' => [ 'nested' ] ] );

		$value = auction_nudge_get_settings( 'an_ebay_user', 'fallback' );

		$this->assertIsString( $value );
		$this->assertStringNotContainsString( '<', $value );
	}

	public function test_request_parameters_from_assoc_array_handles_array_values() {
		$parameters = auction_nudge_request_parameters_from_assoc_array(
			[
				'item_SellerID' => [ 'bad<script>' ],
				'item_theme'    => [ 'grid' ],
			]
		);

		$this->assertStringNotContainsString( '<script>', $parameters['item_SellerID'] );
		$this->assertStringContainsString( 'bad', $parameters['item_SellerID'] );
		$this->assertSame( 'grid', $parameters['item_theme'] );
	}

	public function test_request_parameters_from_assoc_array_rejects_non_array_input() {
		$this->assertSame( [], auction_nudge_request_parameters_from_assoc_array( 'not-an-array' ) );
	}

	public function test_request_parameters_to_request_string_ignores_non_scalar_values() {
		$request_string = auction_nudge_request_parameters_to_request_string(
			[
				'item_theme' => 'grid',
				'item_keyword' => [ 'nested' ],
			]
		);

		$this->assertSame( 'theme/grid', $request_string );
	}

	public function test_update_settings_sanitises_scalar_values() {
		auction_nudge_update_settings( [ 'an_ebay_user' => '<b>bad</b>' ] );

		$value = auction_nudge_get_settings( 'an_ebay_user' );

		$this->assertStringNotContainsString( '<b>', $value );
		$this->assertStringContainsString( 'bad', $value );
	}
}
