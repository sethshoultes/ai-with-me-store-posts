<?php
/**
 * Plugin Name:       AI With Me Store Posts
 * Plugin URI:        https://ai-with-me.com
 * Description:       Lets AI With Me keep its records as private posts instead of in its own tables. An add-on for AI With Me.
 * Version:           0.1.2
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Requires Plugins:  ai-with-me
 * Author:            Seth Shoultes
 * Author URI:        https://sethshoultes.com
 * License:           GPL-2.0-or-later
 * Text Domain:       ai-with-me-store-posts
 * Update URI:        https://ai-with-me.com/
 *
 * @package AIWithMeStorePosts
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'AI With Me Store Posts needs PHP 8.1 or newer and has not loaded.', 'ai-with-me-store-posts' ) . '</p></div>';
			}
		}
	);
	return;
}

require_once __DIR__ . '/src/Plugin.php';

register_activation_hook( __FILE__, array( \AIWithMeStorePosts\Plugin::class, 'activate' ) );
\AIWithMeStorePosts\Plugin::boot();
