<?php
/**
 * Regressions for the block attribute schema.
 */

namespace AuctionNudge\Tests;

use WP_UnitTestCase;

class BlockParametersTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'an_options' );
	}

	/*
	 * Desired block schema: numeric attributes must declare the WordPress
	 * "number" attribute type and expose integer defaults. This test is
	 * intentionally red until auction_nudge_get_block_parameters() is updated.
	 */
	public function test_numeric_block_parameters_use_number_type_and_integer_defaults() {
		$parameters = auction_nudge_get_block_parameters();

		$numeric_parameters = [
			'item_MaxEntries'      => 6,
			'item_img_size'        => 140,
			'item_grid_cols'       => 2,
			'item_carousel_scroll' => 2,
			'item_carousel_width'  => 240,
			'item_carousel_auto'   => 0,
		];

		foreach ( $numeric_parameters as $key => $default ) {
			$this->assertArrayHasKey( $key, $parameters );
			$this->assertSame( 'number', $parameters[ $key ]['type'], $key . ' should use a numeric attribute type' );
			$this->assertIsInt( $parameters[ $key ]['default'], $key . ' should have an integer default' );
			$this->assertSame( $default, $parameters[ $key ]['default'] );
		}
	}

	public function test_string_block_parameters_keep_string_type() {
		$parameters = auction_nudge_get_block_parameters();

		foreach ( [ 'item_SellerID', 'item_siteid', 'item_theme', 'item_grid_width' ] as $key ) {
			$this->assertArrayHasKey( $key, $parameters );
			$this->assertSame( 'string', $parameters[ $key ]['type'] );
		}
	}

	public function test_block_parameters_include_type_and_default_for_every_parameter() {
		foreach ( auction_nudge_get_block_parameters() as $key => $definition ) {
			$this->assertArrayHasKey( 'type', $definition, $key );
			$this->assertArrayHasKey( 'default', $definition, $key );
			$this->assertContains( $definition['type'], [ 'string', 'number' ], $key );
		}
	}
}
