<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function an_init() {
	if (! is_admin()) {
		// Set defaults
		an_update_parameter_defaults();

		add_shortcode(an_get_config('shortcode'), 'an_shortcode');
	}
}
add_action('init', 'an_init');

/**
 * ========================================================
 * =================== FRONT END ==========================
 * ========================================================
 */

/**
 * Shortcode
 */
function an_shortcode($shortcode_attrs, $shortcode_content, $shortcode_name) {
	global $post;

	// 1 - Defaults from Config / Settings
	$request_parameters = an_request_parameters_defaults(true);

	// 2 - Meta Box (if not disabled)
	if (! an_get_settings('an_meta_disable', true)) {
		$meta_parameters = an_get_post_meta($post->ID);
		$meta_parameters = an_request_parameters_from_assoc_array($meta_parameters);
		$request_parameters = array_merge($request_parameters, $meta_parameters);
	}

	// 3 - Shortcode attribtues
	$request_parameters = array_merge($request_parameters, an_shortcode_parameters_to_request_parameters($shortcode_attrs, true));

	//Create target from Shortcode attributes
	$request_parameters['item_target'] = an_target_hash($shortcode_attrs);

	$out = an_build_snippet($request_parameters);

	return $out;
}

/**
 * Build the snippet
 */
function an_build_snippet($request_parameters = [], $enqueue = true, $inner_html = '&nbsp;') {
	//Build unique hash for this request
	$request_hash = an_target_hash($request_parameters);

	//Request string
	$request_string = an_request_parameters_to_request_string($request_parameters);

	//Get request config
	$request_config = an_get_config('item_request');

	//Process request parameters
	$request_parameters = an_request_parameters_from_assoc_array($request_parameters, true, true, ['item_target']);

	//Build request URL
	$request_url = 'https:' . $request_config['endpoint'] . '/' . $request_string;

	//Build snippet
	$html = '';

	//Enqueue
	if ($enqueue) {
		wp_enqueue_script($request_hash, $request_url, [], an_get_config('plugin_version'), true);
	} else {
		$html .= '<script src="' . esc_url($request_url) . '"></script>';
	}

	//Only accept a valid target hash (9 lowercase hex characters)
	$target_id = 'auction-nudge-items';
	if (isset($request_parameters['item_target'])
		&& is_string($request_parameters['item_target'])
		&& preg_match('/^[a-f0-9]{9}$/', $request_parameters['item_target'])) {
		$target_id = 'auction-nudge-' . $request_parameters['item_target'];
	}

	$html .= '<div id="' . esc_attr($target_id) . '">' . $inner_html . '</div>';

	return $html;
}

/**
 * Output version #
 */
function an_output_version() {
	//Only expose the version comment when debugging
	if (! defined('WP_DEBUG') || ! WP_DEBUG) {
		return;
	}

	echo '<!-- AN v' . esc_html(an_get_config('plugin_version')) . ' -->' . "\n";
}
add_action('wp_head', 'an_output_version');

/**
 * =================== BLOCK PREVIEW =====================
 */

/**
 * Register the triggers with WP
 */
function an_trigger_add($vars) {
	$vars[] = 'an_action';
	$vars[] = 'an_request';
	$vars[] = 'an_nonce';

	return $vars;
}
add_filter('query_vars', 'an_trigger_add');

/**
 * Check for the triggers
 */
function an_trigger_check() {
	switch (get_query_var('an_action')) {
	case 'block_preview':
		//Block Preview - only for authenticated editors with a valid nonce
		if (! current_user_can('edit_posts')) {
			wp_die(esc_html__('Sorry, you are not allowed to access this page.'), '', ['response' => 403]);
		}

		$an_nonce = get_query_var('an_nonce');

		if (! is_string($an_nonce) || ! wp_verify_nonce($an_nonce, 'an_block_preview')) {
			wp_die(esc_html__('Invalid or missing security token.'), '', ['response' => 403]);
		}

		//Get request parameters
		$request_parameters = an_request_parameters_from_request_string(get_query_var('an_request'));

		echo an_iframe_wrap(an_build_snippet($request_parameters, false), 'Block Preview');

		die;

	default:
		//WP loads normally
		break;
	}
}
add_action('template_redirect', 'an_trigger_check');
