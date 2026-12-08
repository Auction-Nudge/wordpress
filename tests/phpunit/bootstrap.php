<?php
/**
 * PHPUnit bootstrap for the Auction Nudge WordPress plugin.
 *
 * The wp-env tests-cli container provides the WordPress test suite at
 * /wordpress-phpunit (WP_TESTS_DIR). The plugin's own Composer dependencies
 * provide PHPUnit and the Yoast PHPUnit Polyfills required by the suite.
 */

$plugin_dir = dirname( __DIR__, 2 );
$tests_dir  = getenv( 'WP_TESTS_DIR' );

if ( ! $tests_dir ) {
	$tests_dir = '/wordpress-phpunit';
}

$polyfills_dir = $plugin_dir . '/vendor/yoast/phpunit-polyfills';
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) && is_dir( $polyfills_dir ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $polyfills_dir );
}

require_once $tests_dir . '/includes/functions.php';

/*
 * The plugin entry point uses paths relative to the current working
 * directory, so make sure the tests run from the plugin root regardless of
 * where PHPUnit was invoked from.
 */
chdir( $plugin_dir );

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $plugin_dir ) {
		require $plugin_dir . '/auctionnudge.php';

		/*
		 * The plugin's config file assigns $auction_nudge_plugin_config in the scope
		 * where it is included. WordPress normally includes plugins at global
		 * scope; because the test suite includes the plugin from this closure,
		 * publish the config array globally for the plugin helpers.
		 */
		if ( isset( $auction_nudge_plugin_config ) ) {
			$GLOBALS['auction_nudge_plugin_config'] = $auction_nudge_plugin_config;
		}
	}
);

require $tests_dir . '/includes/bootstrap.php';
