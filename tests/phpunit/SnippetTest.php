<?php
/**
 * Security regressions for snippet output.
 */

namespace AuctionNudge\Tests;

use WP_UnitTestCase;

class SnippetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'an_options' );
	}

	public function test_build_snippet_drops_invalid_item_target() {
		$html = auction_nudge_build_snippet(
			[ 'item_target' => 'x"><svg onload=alert(1)>' ],
			false
		);

		$this->assertStringNotContainsString( '<svg', $html );
		$this->assertStringNotContainsString( '"><svg', $html );
		$this->assertStringContainsString( 'id="auction-nudge-items"', $html );

		$previous = libxml_use_internal_errors( true );
		$document = new \DOMDocument();
		$document->loadHTML( $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$scripts = $document->getElementsByTagName( 'script' );
		$this->assertSame( 1, $scripts->length );

		// The script URL must remain inside its attribute.
		$src = $scripts->item( 0 )->getAttribute( 'src' );
		$this->assertStringNotContainsString( '"', $src );
		$this->assertStringNotContainsString( '<', $src );
		$this->assertStringNotContainsString( '>', $src );
	}

	public function test_build_snippet_accepts_a_valid_target_hash() {
		$html = auction_nudge_build_snippet( [ 'item_target' => 'abc123def' ], false );

		$this->assertStringContainsString( 'id="auction-nudge-abc123def"', $html );
	}

	public function test_build_snippet_output_contains_no_injected_element() {
		$html = auction_nudge_build_snippet(
			[ 'item_target' => 'x"><svg onload=alert(1)>' ],
			false
		);

		$previous = libxml_use_internal_errors( true );
		$document = new \DOMDocument();
		$document->loadHTML( $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$this->assertSame( 0, $document->getElementsByTagName( 'svg' )->length );
		$this->assertSame( 0, $document->getElementsByTagName( 'iframe' )->length );

		$event_attributes = [];
		foreach ( $document->getElementsByTagName( '*' ) as $element ) {
			foreach ( $element->attributes as $attribute ) {
				if ( str_starts_with( $attribute->name, 'on' ) ) {
					$event_attributes[] = $attribute->name;
				}
			}
		}

		$this->assertSame( [], $event_attributes );
	}
}
