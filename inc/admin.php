<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ========================================================
 * ====================== ADMIN  ==========================
 * ========================================================
 */

/**
 * Setup admin
 */
function auction_nudge_admin_init() {
	// Set defaults
	auction_nudge_update_parameter_defaults();

	//Permissions
	if (current_user_can('manage_options')) {
		// Default parameters
		add_action('admin_head-post.php', 'auction_nudge_update_parameter_defaults');
		add_action('admin_head-post-new.php', 'auction_nudge_update_parameter_defaults');

		//Add CSS
		wp_register_style('an_admin_css', plugins_url('assets/css/admin.css', dirname(__FILE__)), [], auction_nudge_get_config('plugin_version'));
		wp_enqueue_style('an_admin_css');

		//Add JS
		wp_register_script('an_admin_js', plugins_url('assets/js/admin.js', dirname(__FILE__)), ['jquery'], auction_nudge_get_config('plugin_version'), true);
		wp_enqueue_script('an_admin_js');
	}
}
add_action('admin_init', 'auction_nudge_admin_init');

/**
 * Validate our options
 */
function auction_nudge_options_validate($input) {
	$output = [];

	// Reject array-shaped input that is not an options array
	if (! is_array($input)) {
		return $output;
	}

	foreach ($input as $o_key => $o_value) {
		// Only accept known, scalar option values
		$o_key = sanitize_key($o_key);
		$o_value = auction_nudge_coerce_scalar($o_value, null);

		if ($o_value === null) {
			continue;
		}

		$output[$o_key] = sanitize_text_field(wp_unslash($o_value));
	}

	return $output;
}

/**
 * Get plugin options
 */
function auction_nudge_get_option($option_key) {
	$an_settings = auction_nudge_get_settings();

	if (is_array($an_settings) && array_key_exists($option_key, $an_settings)) {
		return $an_settings[$option_key];
	} else {
		return false;
	}
}

/**
 * Helpful upgrade notification
 */
function auction_nudge_show_upgrade_notification($current_plugin_metadata, $new_plugin_metadata) {
	//Check Upgrade Notice
	if (isset($new_plugin_metadata->upgrade_notice) && strlen(trim($new_plugin_metadata->upgrade_notice)) > 0) {
		echo '<br /><br /><strong style="color:#f56e28">Important Update!</strong><br />' . esc_html($new_plugin_metadata->upgrade_notice);
	}
}
add_action('in_plugin_update_message-auction-nudge/auctionnudge.php', 'auction_nudge_show_upgrade_notification', 10, 2);

/**
 * Modify plugin action links
 */
function auction_nudge_add_action_links($links) {
	$links_before = [];
	$links_after = [
		'<a href="' . admin_url('options-general.php?page=an_options_page') . '">Settings</a>',
		'<a href="' . admin_url('options-general.php?page=an_options_page&tab=embed') . '">Shortcode Generator</a>',
	];

	return array_merge($links_before, $links, $links_after);
}
add_filter('plugin_action_links_auction-nudge/auctionnudge.php', 'auction_nudge_add_action_links');

/**
 * Create the custom field form
 */
function auction_nudge_create_shortcode_form($tools_meta = [], $show_shortcode = false) {
	global $post;

	//Do we have?
	if (isset($post->ID)) {
		//Get meta for tools
		$tools_meta = auction_nudge_get_post_meta($post->ID);
	}

	$out = '<div id="an-shortcode-form-container">' . "\n";

	$out .= '<div id="listings-tab" class="an-custom-field-tab">' . "\n";

	//Get stored post meta values
	$tool_parameters = auction_nudge_request_parameters_from_assoc_array($tools_meta, false);
	$out .= auction_nudge_create_tool_custom_fields($tool_parameters);

	//Output Shortcode
	if ($show_shortcode) {
		$out .= auction_nudge_build_shortcode();
	}

	$out .= '</div>' . "\n";

	$out .= '</div> <!-- END #an-shortcode-form-container -->' . "\n";

	return wp_kses($out, auction_nudge_allowable_tags());
}

/**
 * Create fields for tool
 */
function auction_nudge_create_tool_custom_fields($tool_params, $field_name_format = '%s') {
	$out = '';

	$current_group = false;
	$tool_has_groups = false;

	//Iterate over each field
	$count = 0;
	foreach (auction_nudge_get_config('item_parameters') as $field) {
		//Does this tool have groups?
		if ($tool_has_groups = (auction_nudge_get_config('item_parameter_groups') !== false)) {
			$parameter_groups = auction_nudge_get_config('item_parameter_groups');
			$group = $parameter_groups[$field['group']];

			//Output group?
			if ($current_group != $group) {
				//Close previous fieldset?
				if ($current_group !== false) {
					$out .= '	</div>' . "\n";
					$out .= '</fieldset>' . "\n";
				}
				$out .= '	<fieldset class="an-parameter-group an-parameter-group-' . esc_attr($field['group']) . '">' . "\n";
				$out .= '		<legend title="Click to expand">' . esc_html($group['name']) . '</legend>' . "\n";
				$out .= '		<div class="an-parameter-group-content">' . "\n";
				$out .= '			<p>' . esc_html($group['description']) . '</p>' . "\n";
				$current_group = $group;
			}

		}

		//Get saved custom field value
		if (array_key_exists($field['name'], $tool_params)) {
			//Handle scalar/array-shaped input safely
			$set_value = auction_nudge_coerce_scalar($tool_params[$field['name']], false);
		} else {
			$set_value = false;
		}

		//Update field names
		$field['name'] = sprintf($field_name_format, $field['name']);

		//Do we have a default?
		if (array_key_exists('default', $field)) {
			//No default
		} else {
			$field['default'] = false;
		}

		//Get the input
		$add_class = ($count % 2) ? 'alt' : '';
		$out .= auction_nudge_create_custom_field_input($field, $set_value, $add_class);

		$count++;
	}

	if ($tool_has_groups) {
		$out .= '		</div>' . "\n";
		$out .= '	</fieldset>' . "\n";
	}

	return $out;
}

/**
 * Create the custom fields inputs
 */
function auction_nudge_create_custom_field_input($field, $set_value = false, $add_class = '') {
	$out = '';

	//ID
	$field['id'] = auction_nudge_unprefix(auction_nudge_coerce_scalar($field['id']));
	$field_name = auction_nudge_coerce_scalar($field['name']);
	$field_title = auction_nudge_coerce_scalar($field['title']);

	//Container
	$out .= '<div class="control-group ' . esc_attr($add_class) . '" id="' . esc_attr($field['id']) . '-container">' . "\n";

	//Label
	$out .= '	<label class="control-label" for="' . esc_attr($field_name) . '">' . esc_html($field_title) . '</label>' . "\n";
	$out .= '	<div class="controls">' . "\n";

	//Default type
	if (! array_key_exists('type', $field)) {
		$field['type'] = 'text';
	}

	//Create input
	$out .= auction_nudge_create_input($field, $set_value);

	//Tip
	if (! empty($field['tip'])) {
		$out .= ' <a class="an-tooltip" data-title="' . esc_attr(auction_nudge_coerce_scalar($field['tip'])) . '';
		if (array_key_exists('tip_link', $field)) {
			$out .= ' Click for more details." href="' . esc_url($field['tip_link']) . '" target="_blank"';
		} else {
			$out .= '" href="#"';
		}
		$out .= '>?</a>';
	}

	$out .= '	</div>' . "\n";
	$out .= '</div>' . "\n";

	return $out;
}

/**
 * ================== SETTINGS PAGE =======================
 */

/**
 * Create settings page
 */
function auction_nudge_admin_page() {
	//Permissions
	if (current_user_can('manage_options')) {
		add_options_page(auction_nudge_get_config('plugin_name') . ' Settings', auction_nudge_get_config('plugin_name'), 'manage_options', 'an_options_page', 'auction_nudge_options_page');
	}
}
add_action('admin_menu', 'auction_nudge_admin_page');

/**
 * Display the settings page
 */
function auction_nudge_options_page() {
	//Explicit capability guard
	if (! current_user_can('manage_options')) {
		wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'auction-nudge'), '', ['response' => 403]);
	}

	$an_settings = auction_nudge_get_settings();

	echo '<div id="an-options-container">' . "\n";

	echo '	<h1>' . esc_html(auction_nudge_get_config('plugin_name')) . '</h1>' . "\n";

	//Determine default tab
	$default_tab = 'general';
	if (isset($an_settings['an_ebay_user']) && ! empty($an_settings['an_ebay_user'])) {
		$default_tab = 'embed';
	}

	//Tabs - only allow known tabs
	$tab_allow_list = ['general', 'embed'];
	$active_tab = $default_tab;

	if (isset($_GET['tab'])) {
		$requested_tab = sanitize_key(wp_unslash($_GET['tab']));

		if (in_array($requested_tab, $tab_allow_list, true)) {
			$active_tab = $requested_tab;
		}
	}

	auction_nudge_admin_tabs($active_tab);

	echo '	<div id="an-settings-tabs">' . "\n";

	//Settings Tab
	if ($active_tab === 'general') {
		//Open form
		echo '		<form class="an-tab-left an-tab-content" action="' . esc_url(admin_url('options.php')) . '" method="post">' . "\n";
		settings_fields('an_options');

		$style = '';
		echo '		<div id="an-settings-general"' . esc_attr($style) . '>' . "\n";
		do_settings_sections('an_general');
		echo '		</div>';

		//Submit
		echo '		<input class="button button-primary" name="Submit" type="submit" value="Save Settings" />' . "\n";
		echo '	</form>' . "\n";

		echo '	<div class="an-tab-right an-tab-content" id="an-about">' . "\n";
		echo '		<img width="120" height="120" alt="Portrait of the plugin author" src="' . esc_url(plugins_url('assets/images/author.jpg', dirname(__FILE__))) . '" />' . "\n";
		echo '		<p class="an-lead"><b>Hi, I\'m Joe.</b>Please <a target="_blank" href="https://wordpress.org/support/plugin/auction-nudge/#new-post">reach out</a> if you have any issues.</p>' . "\n";

		echo '<p style="margin-top: 30px">';
		//Prompt to set default
		if (! auction_nudge_get_settings('an_ebay_user')) {
			//Don't link if already on the defaults tab
			if ($active_tab !== 'general') {
				echo '<a href="' . esc_url(admin_url('options-general.php?page=an_options_page&tab=general')) . '">Set a default eBay Username</a>,' . "\n";
			} else {
				echo 'Set a default eBay Username,' . "\n";
			}
			echo 'then display Your eBay Listings using the Block (type <code>/ebay</code> to get started), or with this Shortcode:' . "\n";
			//Username set
		} else {
			echo 'Display Your eBay Listings using the Block (type <code>/ebay</code> to get started), or with this Shortcode:' . "\n";
		}
		echo '</p>';

		echo wp_kses(auction_nudge_build_shortcode(), auction_nudge_allowable_tags());

		echo '		<p>Use the <a href="' . esc_url(admin_url('options-general.php?page=an_options_page&tab=embed')) . '">Shortcode Generator</a> to customise your content.</p>' . "\n";

		echo '		<hr />' . "\n";

		echo '		<p>Most common issues are solved by reading the <a target="_blank" href="https://www.auctionnudge.com/wordpress-plugin/usage">Help</a> section.</p>' . "\n";
		echo '		<p>Please <a target="_blank" href="https://wordpress.org/support/plugin/auction-nudge/#new-post">report bugs and errors</a>, I will do my best to help.</p>' . "\n";

		echo '		<p><b>Cheers!</b></p>' . "\n";
		echo '		<footer>v' . esc_html(auction_nudge_get_config('plugin_version')) . ' | Since 2008</footer>' . "\n";
		echo '	</div>' . "\n";

		//All others - Embed Tab
	} else {
		$post_data = [];
		$request_method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';

		//Only process submitted data on POST, and only with a valid nonce
		if ($request_method === 'POST') {
			check_admin_referer('an_embed_preview', 'an_embed_nonce');
			$post_data = wp_unslash($_POST);
		}

		$tab_url = 'options-general.php?page=an_options_page&tab=embed';

		// Override defaults
		// TODO: improve
		$override_defaults = [];
		$override_defaults['item_user_profile'] = '1';
		$override_defaults['item_add_details'] = '1';

		$load_error_text = 'Your items could not be displayed, possibly due to adblocking software. <a href="https://www.auctionnudge.com/wordpress-plugin/help#help">Help</a>.';

		// Start Embed content

		// Notice content
		$notice_content = auction_nudge_admin_notice('An <a target="_blank" href="https://www.auctionnudge.com/disclosure">Advertising Disclosure</a> is displayed above the items, in accordance with eBay requirements.<br /><br /><b>Users found hiding the disclosure will be blocked</b>.', 'info');

		// Intro Text
		$intro_text = '<p class="lead">The <b>Your eBay Listings</b> Block is available anywhere Blocks are supported. Type <code>/ebay</code> to get started.</p>' . "\n";
		$intro_text .= '<p>Or add Shortcodes anywhere they are supported.</p>' . "\n";

		//Preview submitted?
		$request_params = auction_nudge_request_parameters_from_assoc_array($post_data);
		if (sizeof($request_params)) {
			// Set default eBay ID if not already set
			if (isset($request_params['item_SellerID']) && (! isset($an_settings['an_ebay_user']) || empty($an_settings['an_ebay_user']))) {
				auction_nudge_update_settings(['an_ebay_user' => $request_params['item_SellerID']]);
			}

			// Set default eBay Site if not already set
			if (isset($request_params['item_siteid']) && (! isset($an_settings['an_ebay_site']) || $an_settings['an_ebay_site'] == '')) {
				auction_nudge_update_settings(['an_ebay_site' => $request_params['item_siteid']]);
			}

			echo '		<div id="an-shortcode-preview" class="an-tab-left an-tab-content">' . "\n";

			echo wp_kses_post( $intro_text );

			// Shortcode
			echo wp_kses(auction_nudge_build_shortcode($request_params), auction_nudge_allowable_tags());

			// Snippet
			$snippet_html = auction_nudge_build_snippet($request_params, true, auction_nudge_admin_notice($load_error_text, 'warning'));
			echo wp_kses($snippet_html, auction_nudge_allowable_tags());

			echo '		</div>' . "\n";

			//Can we do the default preview?
		} elseif (isset($an_settings['an_ebay_user']) && ! empty($an_settings['an_ebay_user'])) {
			echo '		<div id="an-shortcode-preview" class="an-tab-left an-tab-content">' . "\n";

			echo wp_kses_post( $intro_text );

			// Default parameters
			$request_params = auction_nudge_request_parameters_defaults(true);

			// Merge with any overrides
			$request_params = array_merge($request_params, $override_defaults);

			// Shortcode
			echo wp_kses(auction_nudge_build_shortcode($request_params), auction_nudge_allowable_tags());

			// Snippet
			$snippet_html = auction_nudge_build_snippet($request_params, true, auction_nudge_admin_notice($load_error_text, 'warning'));
			echo wp_kses($snippet_html, auction_nudge_allowable_tags());

			echo '		</div>' . "\n";
			//Nothing to Preview - Welcome screen
		} else {
			echo '		<div id="an-welcome" class="an-tab-left an-tab-content">' . "\n";
			echo '			<p class="an-lead">Your eBay Username is required.</p>' . "\n";
			echo '		</div>' . "\n";

			$notice_content = '';

		}

		//Start Preview Form
		echo '		<form id="an-shortcode-form" class="an-tab-right an-tab-content" action="' . esc_url(admin_url($tab_url)) . '" method="post">' . "\n";
		wp_nonce_field('an_embed_preview', 'an_embed_nonce');
		echo '			<h2>Shortcode Generator</h2>' . "\n";

		// If empty - i.e. not yet submitted
		if (! sizeof($post_data)) {
			// Merge with any overrides
			$post_data = array_merge($post_data, $override_defaults);
		}

		//Display form, propogated with any user submitted values
		echo wp_kses( auction_nudge_create_shortcode_form( $post_data ), auction_nudge_allowable_tags() );
		echo '		<input class="button button-primary" name="preview_tools" type="submit" value="Preview" />' . "\n";

		// Display notice
		echo wp_kses_post( $notice_content );

		echo '	</form>' . "\n";
	}

	echo '		<div class="clear"></div>' . "\n";

	echo '	</div>' . "\n";
	echo '</div>' . "\n";
}

/**
 * Settings page tabs
 */
function auction_nudge_admin_tabs($current = 'general') {
	echo '<h2 class="nav-tab-wrapper">';

	$tabs = [
		'embed' => 'Embed',
		'general' => 'Settings',
	];

	foreach ($tabs as $slug => $name) {
		if ($slug === $current) {
			echo '<a class="nav-tab nav-tab-active nav-tab-' . esc_attr($slug) . '" href="?page=an_options_page&tab=' . esc_attr($slug) . '">' . esc_html($name) . '</a>';
		} else {
			echo '<a class="nav-tab nav-tab-' . esc_attr($slug) . '" href="?page=an_options_page&tab=' . esc_attr($slug) . '">' . esc_html($name) . '</a>';
		}
	}

	//Add Help
	echo '<a class="nav-tab nav-tab-help" href="https://www.auctionnudge.com/wordpress-plugin/usage" target="_blank">Help <span class="wp-menu-image dashicons-before dashicons-external"></span></a>';

	echo '</h2>';
}

/**
 * Define settings
 */
function auction_nudge_admin_settings() {
	//Permissions
	if (current_user_can('manage_options')) {
		$an_settings = auction_nudge_get_settings();

		register_setting('an_options', 'an_options', 'auction_nudge_options_validate');

		//General...

		//eBay ID
		add_settings_section('an_ebay_defaults', 'Defaults', 'auction_nudge_ebay_defaults_text', 'an_general');
		add_settings_field('an_ebay_user', 'eBay Username', 'auction_nudge_ebay_user_setting', 'an_general', 'an_ebay_defaults');
		add_settings_field('an_ebay_site', 'eBay Site', 'auction_nudge_ebay_site_setting', 'an_general', 'an_ebay_defaults');
	}
}
add_action('admin_init', 'auction_nudge_admin_settings');

/**
 * eBay defaults
 */
function auction_nudge_ebay_defaults_text() {
	echo '<p class="an-lead">Save time when generating <a href="' . esc_url(admin_url('options-general.php?page=an_options_page&tab=embed')) . '">Shortcodes</a>!</p>' . "\n";
}

/**
 * Output eBay ID option
 */
function auction_nudge_ebay_user_setting() {
	$an_settings = auction_nudge_get_settings();

	//Option set?
	if (is_array($an_settings) && array_key_exists('an_ebay_user', $an_settings)) {
		$ebay_user_setting = auction_nudge_coerce_scalar($an_settings['an_ebay_user']);
	} else {
		$ebay_user_setting = '';
	}

	echo '<input type="text" id="an_ebay_user" class="regular-text" name="an_options[an_ebay_user]" value="' . esc_attr($ebay_user_setting) . '" />' . "\n";
	echo '<a class="an-tooltip" data-title="This is your eBay ID &ndash; the username you are known by on eBay and appears on your listings. This is not your store name." href="#">?</a>' . "\n";
}

/**
 * Output eBay site option
 */
function auction_nudge_ebay_site_setting() {
	$an_settings = auction_nudge_get_settings();

	//Option set?
	if (is_array($an_settings) && array_key_exists('an_ebay_site', $an_settings)) {
		$ebay_site_setting = auction_nudge_coerce_scalar($an_settings['an_ebay_site'], '0');
	} else {
		$ebay_site_setting = '0';
	}

	// Use config version to ensure we are always up to date
	$item_parameters = auction_nudge_get_config('item_parameters');
	$siteids = $item_parameters['item_siteid']['options'];

	echo '<select name="an_options[an_ebay_site]" id="an_ebay_site">' . "\n";
	foreach ($siteids as $siteid => $description) {
		$selected = ($ebay_site_setting == $siteid) ? ' selected="selected"' : '';
		echo '	<option value="' . esc_attr($siteid) . '"' . esc_attr($selected) . '>' . esc_html($description) . '</option>' . "\n";
	}
	echo '</select>' . "\n";
	echo '<a class="an-tooltip" data-title="This is where your items are usually listed. The site you choose will determine where you link to and what currency is displayed." href="#">?</a>' . "\n";
}

function auction_nudge_admin_notice($text = '', $type = 'info', $tag = 'div') {
	if (! $text) {
		return '';
	}

	//Only allow a safe, whitelisted wrapper tag
	$allowed_tags = ['div', 'p', 'span'];
	if (! in_array($tag, $allowed_tags, true)) {
		$tag = 'div';
	}

	$out = '<' . $tag . ' class="an-notice notice notice-alt inline';

	if (in_array($type, ['info', 'success', 'warning', 'error'], true)) {
		$out .= ' notice-' . $type . '';
	}

	$out .= '"><p>' . wp_kses_post($text) . '</p></' . $tag . '>';

	return $out;
}
