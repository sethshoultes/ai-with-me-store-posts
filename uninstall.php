<?php
/**
 * Runs when the plugin is deleted: every record kept as a post goes, with its meta. A feature that still has this store
 * chosen gets AI With Me's "not available" store until an administrator chooses another.
 *
 * @package AIWithMeStorePosts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off bulk delete of this plugin's own rows.
$wpdb->query( $wpdb->prepare( 'DELETE m FROM %i m JOIN %i p ON p.ID = m.post_id WHERE p.post_type = %s', $wpdb->postmeta, $wpdb->posts, 'aiwm_record' ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_type = %s', $wpdb->posts, 'aiwm_record' ) );
// phpcs:enable
