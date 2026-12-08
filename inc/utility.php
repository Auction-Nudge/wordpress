<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ========================================================
 * ==================== UTILITY ===========================
 * ========================================================
 */

/**
 * Coerce a value to a scalar string, safely handling arrays
 */
function an_coerce_scalar($value, $default = '') {
	if (is_array($value)) {
		$value = reset($value);
	}

	if (! is_scalar($value)) {
		return $default;
	}

	return (string) $value;
}

/**
 * Remove the prefix from a parameter name
 */
function an_unprefix($key) {
	$search = ['item_'];
	$replace = [''];

	return str_replace($search, $replace, $key);
}

/**
 * Get a config item
 */
function an_get_config($key) {
	global $an_plugin_config;

	if (is_array($an_plugin_config) && array_key_exists($key, $an_plugin_config)) {
		return $an_plugin_config[$key];
	} else {
		return false;
	}
}

/**
 * Encode the keywork so it is URL safe
 */
function an_keyword_encode($keyword_string) {
	if (strpos($keyword_string, ':') === false) {
		//Pre-encode tweaks
		$keyword_string = str_replace(
			[', ', '( ', ' )', '()'],
			[',', '(', ')', ''],
			$keyword_string
		);

		//Replace allowed characters
		$keyword_string = str_replace(
			an_get_config('keyword_chars_decoded'),
			an_get_config('keyword_chars_encoded'),
			$keyword_string
		);
	}

	return $keyword_string;
}

/**
 * Encode eBay username
 */
function an_username_encode($username) {
	return str_replace(an_get_config('username_bad'), an_get_config('username_good'), $username);
}

/**
 * Build a HTML input
 */
function an_create_input($field, $set_value) {
	$out = '';

	if (! array_key_exists('default', $field)) {
		$field['default'] = null;
	}

	$field_name = isset($field['name']) ? an_coerce_scalar($field['name']) : '';
	$field_id = isset($field['id']) ? an_coerce_scalar($field['id']) : '';
	$field_default = an_coerce_scalar($field['default']);

	switch ($field['type']) {
	case 'radio':
	case 'select':
		$out .= '		<select data-default="' . esc_attr($field_default) . '" name="' . esc_attr($field_name) . '" id="' . esc_attr($field_id) . '">' . "\n";
		foreach ($field['options'] as $value => $description) {
			//Always use strings
			$value = (string) $value;

			$out .= '			<option value="' . esc_attr($value) . '"';
			//Has this value already been set
			if ($set_value === $value) {
				$out .= ' selected="selected"';
				//Do we have a default?
			} elseif ($set_value === false && $field_default === $value) {
				$out .= ' selected="selected"';
			}
			$out .= '>' . esc_html($description) . '</option>' . "\n";
		}
		$out .= '		</select>' . "\n";

		break;

	case 'text':
	default:
		$out .= '		<input data-default="' . esc_attr($field_default) . '" type="text" name="' . esc_attr($field_name) . '" id="' . esc_attr($field_id) . '"';
		//Do we have a value for this post?
		$set_value_string = an_coerce_scalar($set_value);
		if ($set_value_string !== '') {
			$out .= ' value="' . esc_attr($set_value_string) . '"';
			//Use default
		} else {
			$out .= ' value="' . esc_attr($field_default) . '"';
		}
		$out .= ' />' . "\n";

		break;
	}

	return $out;
}

function an_debug($thing, $die = true) {
	if (! defined('WP_DEBUG') || ! WP_DEBUG) {
		return;
	}

	echo '<pre>';
	echo esc_html(print_r($thing, true));
	echo '</pre>';
	if ($die) {
		die;
	}
}

function an_get_post_meta($post_id) {

	$post_meta = get_post_meta($post_id);

	//We don't have the data we need...
	if (! array_key_exists('item_siteid', $post_meta)) {
		//Woocommerce enabled and this is a shop page...
		if (function_exists('is_woocommerce') && is_woocommerce() && function_exists('is_shop') && is_shop()) {
			$post_meta = get_post_meta(woocommerce_get_page_id('shop'));
		}
	}

	return $post_meta;
}

function an_get_settings($key = false, $default_value = null) {
	$settings = get_option('an_options');

	//By key?
	if (is_string($key)) {
		if (is_array($settings) && isset($settings[$key])) {
			$value = an_coerce_scalar($settings[$key], null);

			if ($value === null) {
				return $default_value;
			}

			return trim($value);
		} else {
			return $default_value;
		}
	}

	//Not yet set
	if (! is_array($settings)) {
		$settings = [];
	}

	return $settings;
}

function an_update_settings($values = []) {
	//Get options
	$settings = an_get_settings();

	if (! is_array($settings)) {
		$settings = [];
	}

	//Update
	foreach ((array) $values as $key => $value) {
		$settings[$key] = sanitize_text_field(an_coerce_scalar($value));
	}

	//Save
	update_option('an_options', $settings);
}

function an_build_shortcode($tool_data = [], $wrap = true) {
	if ($wrap) {
		$out = '<div class="an-shortcode-container" id="an-shortcode-item">' . "\n";
	} else {
		$out = '';
	}

	//Parse
	$tool_data = an_request_parameters_from_assoc_array($tool_data);

	//Output
	$out .= '[' . an_get_config('shortcode');

	foreach ($tool_data as $key => $value) {
		$out .= ' ' . esc_attr(strtolower($key)) . '="' . esc_attr($value) . '"';
	}

	$out .= ']';

	if ($wrap) {
		$out .= '</div>';
	}

	return $out;
}

function an_allowable_tags() {
	return [
		'p' => [
			'class' => [],
		],
		'b' => [],
		'div' => [
			'id' => [],
			'class' => [],
			'title' => [],
		],
		'fieldset' => [
			'class' => [],
		],
		'legend' => [
			'title' => [],
		],
		'textarea' => [
			'class' => [],
			'name' => [],
			'data-id' => [],
			'rows' => [],
			'cols' => [],
			'id' => [],
		],
		'a' => [
			'data-title' => [],
			'href' => [],
			'class' => [],
			'target' => [],
		],
		'label' => [
			'for' => [],
			'class' => [],
		],
		'input' => [
			'type' => [],
			'name' => [],
			'data-id' => [],
			'value' => [],
			'class' => [],
			'id' => [],
			'data-default' => [],
		],
		'select' => [
			'id' => [],
			'multiple' => [],
			'class' => [],
			'name' => [],
			'data-id' => [],
			'data-multi-value' => [],
			'data-default' => [],
		],
		'option' => [
			'value' => [],
			'selected' => [],
		],
		'button' => [
			'type' => [],
			'class' => [],
			'data-id' => [],
		],
		'span' => [
			'class' => [],
		],
		'small' => [
			'class' => [],
		],
	];
}

function an_target_hash($attrs = []) {
	return substr(md5(json_encode($attrs)), 0, 9);
}

function an_iframe_wrap($html = '', $title = '') {
	return '<!DOCTYPE html>
		<html>
		<head>
			<meta charset="utf-8">
			<title>' . esc_html($title) . '</title>
			<style>
				body {
					margin: 0;
					padding: 5px;
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
					background: #fff;
				}
				body > iframe {
					width: 100%;
					height: 100%;
					border: none;
				}
			</style>
		</head>
		<body>' . $html . '</body>
		</html>';
}