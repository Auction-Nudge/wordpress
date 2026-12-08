<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ========================================================
 * ================== PARAMETERS ==========================
 * ========================================================
 */

/**
 * Update some defaults if we have a user setting
 */
function auction_nudge_update_parameter_defaults() {
	global $auction_nudge_plugin_config;

	//Get options
	$an_settings = auction_nudge_get_settings();

	//If we have options
	if ($an_settings !== false) {
		//Check for default eBay Username
		if (array_key_exists('an_ebay_user', $an_settings) && ! empty($an_settings['an_ebay_user'])) {
			$auction_nudge_plugin_config['item_parameters']['item_SellerID']['default'] = auction_nudge_coerce_scalar($an_settings['an_ebay_user']);
		}

		//Check for default eBay site
		if (array_key_exists('an_ebay_site', $an_settings) && ! empty($an_settings['an_ebay_site'])) {
			$auction_nudge_plugin_config['item_parameters']['item_siteid']['default'] = auction_nudge_coerce_scalar($an_settings['an_ebay_site']);
		}
	}
}

/**
 * Build request parameters array from post meta
 */
function auction_nudge_request_parameters_from_assoc_array($assoc_array, $do_output_processing = true, $is_prefixed = true, $extra_allow = []) {
	$request_parameters = [];

	if (! is_array($assoc_array)) {
		return $request_parameters;
	}

	//Allow some extra parameters
	if (is_array($extra_allow)) {
		foreach ($extra_allow as $allow_key) {
			if (array_key_exists($allow_key, $assoc_array)) {
				// Only copy scalar values, sanitised for output
				$request_parameters[$allow_key] = sanitize_text_field(auction_nudge_coerce_scalar($assoc_array[$allow_key]));
			}
		}
	}

	//Iterate over each parameter for the tool
	foreach (auction_nudge_get_config('item_parameters') as $param_defition) {
		//Param name (is the name prefixed?)
		if ($is_prefixed) {
			$param_name = $param_defition['name'];
		} else {
			$param_name = str_replace('item_', '', $param_defition['name']);
		}

		//If we have a value for this parameter
		if (array_key_exists($param_name, $assoc_array)) {
			//Sanitize the value (handles array-shaped input safely)
			$param_value = sanitize_text_field(auction_nudge_coerce_scalar($assoc_array[$param_name]));

			//Are we processing it before output?
			if ($do_output_processing && array_key_exists('output_processing', $param_defition)) {
				foreach ($param_defition['output_processing'] as $process) {
					$param_value = auction_nudge_perform_parameter_processing($param_value, $process);
				}
			}

			//Set it
			$request_parameters[$param_name] = $param_value;
		}
	}

	return $request_parameters;
}

/**
 * Build request string from parameters
 */
function auction_nudge_request_parameters_to_request_string($request_parameters) {
	$request_string = '';

	if (! is_array($request_parameters)) {
		return $request_string;
	}

	foreach ($request_parameters as $p_key => $p_value) {
		//Only scalar values are valid
		if (! is_scalar($p_value)) {
			continue;
		}

		//If we have a value
		if ($p_value !== '') {
			//Un-prefix keys
			$p_key = auction_nudge_unprefix($p_key);

			//Add data
			$request_string .= $p_key . '/' . $p_value . '/';
		}
	}

	return trim($request_string, '/');
}

/**
 * Get parameters from request string
 */
function auction_nudge_request_parameters_from_request_string($request_string) {
	$request_parameters = [];

	//Only accept a scalar request string
	if (! is_string($request_string)) {
		return $request_parameters;
	}

	$request_string = trim($request_string, '/');

	if ($request_string === '') {
		return $request_parameters;
	}

	$request_explode = explode('/', $request_string);

	//Build an allow-list of the known, unprefixed parameter keys
	$allowed_keys = [];
	foreach ((array) auction_nudge_get_config('item_parameters') as $param_defition) {
		if (isset($param_defition['name'])) {
			$allowed_keys[] = auction_nudge_unprefix($param_defition['name']);
		}
	}

	//Pair the tokens up, ignoring any trailing unpaired token
	foreach (array_chunk($request_explode, 2) as $pair) {
		if (count($pair) !== 2) {
			continue;
		}

		$key = $pair[0];
		$value = $pair[1];

		//Reject anything that is not a known parameter key
		if (! in_array($key, $allowed_keys, true)) {
			continue;
		}

		//Sanitise scalar values, handling array-shaped input safely
		$request_parameters[$key] = sanitize_text_field(auction_nudge_coerce_scalar($value));
	}

	return $request_parameters;
}

/**
 * Build array of default shortcode parameters
 */
function auction_nudge_request_parameters_defaults($process_output = false) {
	$parameters_defaults = [];
	$an_settings = auction_nudge_get_settings();

	//Config

	//Iterate over each parameter for the tool
	foreach (auction_nudge_get_config('item_parameters') as $param_defition) {
		$param_name = $param_defition['name'];

		//Is there a default?
		$param_value = '';

		if (isset($param_defition['default'])) {
			$param_value = $param_defition['default'];

			//Process output?
			if ($process_output && isset($param_defition['output_processing']) && is_array($param_defition['output_processing'])) {
				foreach ($param_defition['output_processing'] as $process) {
					$param_value = auction_nudge_perform_parameter_processing($param_value, $process);
				}
			}

			$parameters_defaults[$param_name] = $param_value;
		}

		switch ($param_name) {
		case 'sellerid':

			if (array_key_exists('an_ebay_user', $an_settings) && ! empty($an_settings['an_ebay_user'])) {
				$parameters_defaults['sellerid'] = auction_nudge_coerce_scalar($an_settings['an_ebay_user']);
			}

			break;

		case 'siteid':

			if (array_key_exists('an_ebay_site', $an_settings) && ! empty($an_settings['an_ebay_site'])) {
				$parameters_defaults['siteid'] = auction_nudge_coerce_scalar($an_settings['an_ebay_site']);
			}

			break;
		}
	}

	return $parameters_defaults;
}

function auction_nudge_shortcode_parameters_to_request_parameters($shortcode_parameters = []) {
	$request_parameters = [];

	if (! is_array($shortcode_parameters)) {
		return $request_parameters;
	}

	foreach (auction_nudge_get_config('item_parameters') as $param_key => $param_defition) {
		$param_name = $param_defition['name'];

		$shortcode_name = auction_nudge_unprefix(strtolower($param_name));

		//Does a lowercase equivalent exist?
		if (array_key_exists($shortcode_name, $shortcode_parameters)) {
			$request_parameters[$param_name] = auction_nudge_coerce_scalar($shortcode_parameters[$shortcode_name]);
		}
	}

	return $request_parameters;
}

function auction_nudge_perform_parameter_processing($value = '', $process = '') {
	$value = auction_nudge_coerce_scalar($value);

	switch ($process) {
	case 'username_encode':
		$value = auction_nudge_username_encode($value);

		break;

	case 'keyword_encode':
		$value = auction_nudge_keyword_encode($value);

		break;

	case 'replace_percent':
		$value = str_replace("%", "%25", $value);

		break;
	}

	return $value;
}

function auction_nudge_perform_parameter_processing_by_key($key, $value) {
	$value = auction_nudge_coerce_scalar($value);

	$item_parameters = auction_nudge_get_config('item_parameters');

	if (! is_array($item_parameters) || ! array_key_exists($key, $item_parameters)) {
		return $value;
	}

	$param_defition = $item_parameters[$key];

	if (isset($param_defition['output_processing'])) {
		foreach ($param_defition['output_processing'] as $process) {
			$value = auction_nudge_perform_parameter_processing($value, $process);
		}
	}

	return $value;
}

function auction_nudge_get_block_parameters() {
	auction_nudge_update_parameter_defaults();

	// Numeric block attributes must match the JS block attribute types
	$numeric_keys = [
		'item_MaxEntries',
		'item_img_size',
		'item_grid_cols',
		'item_carousel_scroll',
		'item_carousel_width',
		'item_carousel_auto',
	];

	$parameters = [];

	foreach (auction_nudge_get_config('item_parameters') as $param_key => $param_defition) {
		// Register known numeric attributes as numbers with integer defaults
		if (in_array($param_key, $numeric_keys, true)) {
			$numeric_default = isset($param_defition['default']) ? (int) $param_defition['default'] : 0;

			$parameters[$param_key] = [
				'type' => 'number',
				'default' => $numeric_default,
			];

			continue;
		}

		$parameters[$param_key] = [
			'type' => 'string',
			'default' => '',
		];

		// Set default if we have one
		if (isset($param_defition['default'])) {
			$parameters[$param_key]['default'] = $param_defition['default'];
		}
	}

	return $parameters;
}
