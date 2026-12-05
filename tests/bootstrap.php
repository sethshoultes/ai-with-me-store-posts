<?php
/**
 * PHPUnit bootstrap for the wp-env tests container.
 *
 * @package AIWithMeStorePosts
 */

$aiwm_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/wordpress-phpunit';

require_once dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $aiwm_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		// Core requires the MCP Adapter, and this plugin requires core, so they load in that order as active dependencies.
		require WP_PLUGIN_DIR . '/mcp-adapter/mcp-adapter.php';
		require WP_PLUGIN_DIR . '/ai-with-me/ai-with-me.php';
		require dirname( __DIR__ ) . '/ai-with-me-store-posts.php';
	}
);

// Core takes a store provider only from the active plugin whose slug names it, so this one has to read as active.
tests_add_filter(
	'option_active_plugins',
	static fn( $active ) => array_values( array_unique( array_merge( (array) $active, array( 'ai-with-me-store-posts/ai-with-me-store-posts.php' ) ) ) )
);

require $aiwm_tests_dir . '/includes/bootstrap.php';
// Core's store contract, written once and run against every provider.
require WP_PLUGIN_DIR . '/ai-with-me/tests/Integration/StoreContractTest.php';
