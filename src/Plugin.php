<?php
/**
 * Registers the post type and offers it to AI With Me as a store provider, or says why it cannot.
 *
 * @package AIWithMeStorePosts
 */

namespace AIWithMeStorePosts;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** The provider's name in AI With Me, `<plugin slug>/<name>`. */
	public const PROVIDER = 'ai-with-me-store-posts/post_type';

	public const TYPE = 'aiwm_record';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_type' ) );
		add_action( 'aiwm_register_store_providers', array( self::class, 'register' ) );
		add_action( 'plugins_loaded', array( self::class, 'check' ) );
		add_action( 'plugins_loaded', array( self::class, 'updates' ) );
	}

	/** On plugins_loaded: updates from ai-with-me.com, through AI With Me's signed check, which the wordpress.org build of it lacks. */
	public static function updates(): void {
		if ( method_exists( '\AIWithMe\Updates\Checker', 'register_for' ) ) {
			\AIWithMe\Updates\Checker::register_for( dirname( __DIR__ ) . '/ai-with-me-store-posts.php', 'ai-with-me-store-posts', 'https://ai-with-me.com/updates/ai-with-me-store-posts.json' );
		}
	}

	/** True when the loaded AI With Me takes store providers (0.2.0 and later). */
	public static function core_ready(): bool {
		return method_exists( '\AIWithMe\Store\Stores', 'add_provider' );
	}

	/** On aiwm_register_store_providers. PostTypeStore implements core's interface, so it loads only once core has. */
	public static function register(): void {
		require_once __DIR__ . '/PostTypeStore.php';
		require_once __DIR__ . '/Settings.php';
		\AIWithMe\Store\Stores::add_provider( self::PROVIDER, PostTypeStore::class );
		Settings::register();
	}

	/** On plugins_loaded: an administrator is told when the AI With Me that is loaded is too old to take this store. */
	public static function check(): void {
		if ( self::core_ready() ) {
			return;
		}
		add_action(
			'admin_notices',
			static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'AI With Me Store Posts needs AI With Me 0.2.0 or newer, and has not added its store. Install or update AI With Me.', 'ai-with-me-store-posts' ) );
				}
			}
		);
	}

	/**
	 * On activation. Multisite is refused, network-wide or per site, as AI With Me refuses it. While this plugin was
	 * off, nothing removed a deleted user's records from its posts, so they go now.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide || is_multisite() ) {
			deactivate_plugins( plugin_basename( dirname( __DIR__ ) . '/ai-with-me-store-posts.php' ), true, $network_wide );
			wp_die( esc_html__( 'AI With Me Store Posts does not support multisite yet, and has not been activated.', 'ai-with-me-store-posts' ) );
		}
		if ( self::core_ready() ) {
			require_once __DIR__ . '/PostTypeStore.php';
			PostTypeStore::purge_orphans();
		}
	}

	/**
	 * On init, whatever store a feature uses, so records stay private after a switch. Nothing public reaches the type,
	 * and no role holds its capabilities, so wp-admin cannot open, edit or delete a record either.
	 */
	public static function register_type(): void {
		register_post_type(
			self::TYPE,
			array(
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'delete_with_user'    => false,
				'capability_type'     => self::TYPE,
				'map_meta_cap'        => true,
				'supports'            => array(),
			)
		);
	}
}
