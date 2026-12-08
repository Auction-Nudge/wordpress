<?php
/**
 * Plugin Name: Your eBay Listings Block
 * Description: A WordPress Block to display your active eBay items anywhere on the page.
 * Version: 1.0
 * Author: Joe Hawes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function auction_nudge_block_init() {
	// Automatically load dependencies and version
	$asset_file = include plugin_dir_path(__FILE__) . 'build/index.asset.php';

	wp_register_script(
		'your-ebay-listings-block',
		plugins_url('build/index.js', __FILE__),
		$asset_file['dependencies'],
		$asset_file['version'],
		true
	);

	// Defaults
	$defaults = [
		'an_ebay_site' => '0',
		'an_ebay_user' => '',
	];

	// Get Settings
	$an_settings = auction_nudge_get_settings();

	if (! is_array($an_settings)) {
		$an_settings = [];
	}

	$an_settings = array_merge($defaults, $an_settings);

	// Site
	if (isset($an_settings['an_ebay_site'])) {
		$defaults['an_ebay_site'] = auction_nudge_coerce_scalar($an_settings['an_ebay_site']);
	}

	// Username
	if (isset($an_settings['an_ebay_user'])) {
		$defaults['an_ebay_user'] = auction_nudge_coerce_scalar($an_settings['an_ebay_user']);
	}

	// Localize script
	wp_localize_script('your-ebay-listings-block', 'an_block_js', $defaults);

	// Use unprefixed parameters
	$item_parameters = [];
	foreach (auction_nudge_get_block_parameters() as $key => $value) {
		$item_parameters[auction_nudge_unprefix($key)] = $value;
	}

	register_block_type('your-ebay-listings/block', [
		'editor_script' => 'your-ebay-listings-block',
		'editor_style' => 'your-ebay-listings-editor-style',
		'render_callback' => 'auction_nudge_block_render',
		'attributes' => $item_parameters,
		'example' => [
			'attributes' => [
				'SellerID' => $defaults['an_ebay_user'] ? $defaults['an_ebay_user'] : 'soundswholesale',
				'siteid' => $defaults['an_ebay_site'] ? $defaults['an_ebay_site'] : '3',
			],
		],

	]);
}
add_action('init', 'auction_nudge_block_init');

function auction_nudge_block_render($attributes) {
	if (! is_array($attributes)) {
		$attributes = [];
	}

	$request_parameters = [];

	foreach (auction_nudge_get_block_parameters() as $prefixed_key => $value) {
		$unprefixed_key = auction_nudge_unprefix($prefixed_key);

		// If set and scalar
		if (array_key_exists($unprefixed_key, $attributes) && is_scalar($attributes[$unprefixed_key])) {
			$attribute_value = (string) $attributes[$unprefixed_key];
			// Use default
		} elseif (array_key_exists('default', $value)) {
			$attribute_value = (string) $value['default'];
		} else {
			$attribute_value = '';
		}

		// Process
		$request_parameters[$unprefixed_key] = auction_nudge_perform_parameter_processing_by_key($prefixed_key, $attribute_value);
	}

	// Clamp numeric values to safe ranges
	$numeric_bounds = [
		'MaxEntries' => [1, 100],
		'img_size' => [1, 1000],
		'grid_cols' => [1, 12],
		'carousel_scroll' => [1, 50],
		'carousel_width' => [1, 2000],
		'carousel_auto' => [0, 3600],
	];

	foreach ($numeric_bounds as $numeric_key => $bounds) {
		if (array_key_exists($numeric_key, $request_parameters)) {
			$numeric_value = intval($request_parameters[$numeric_key]);
			$numeric_value = max($bounds[0], min($bounds[1], $numeric_value));
			$request_parameters[$numeric_key] = (string) $numeric_value;
		}
	}

	// Backend (preview)
	if (wp_is_serving_rest_request()) {
		// Height based on number of items
		if ($request_parameters['theme'] !== 'carousel') {
			$iframe_height = ($request_parameters['MaxEntries'] / 2) * 250 + 200;
		} else {
			$iframe_height = 400;
		}

		$iframe_url = add_query_arg(
			[
				'an_action' => 'block_preview',
				'an_request' => auction_nudge_request_parameters_to_request_string($request_parameters),
				'an_nonce' => wp_create_nonce('an_block_preview'),
			],
			home_url('/')
		);

		$html = '<iframe src="' . esc_url($iframe_url) . '" width="' . esc_attr('100%') . '" height="' . esc_attr($iframe_height . 'px') . '" frameborder="0"></iframe>';
		// Frontend
	} else {
		// Build hash
		$request_parameters['item_target'] = auction_nudge_target_hash($request_parameters);

		$html = auction_nudge_build_snippet($request_parameters);
	}

	return $html;
}
