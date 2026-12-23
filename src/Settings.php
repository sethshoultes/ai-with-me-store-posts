<?php
/**
 * Settings > AI note storage: for each feature that keeps records, which store it uses and, while it holds none, the
 * choice of the other. Moving records between stores is not offered, so a feature that holds records keeps its store.
 * In AI With Me's look: a grey ground, one white card per feature; the style is assets/admin.css.
 *
 * @package AIWithMeStorePosts
 */

namespace AIWithMeStorePosts;

use AIWithMe\Features;
use AIWithMe\Store\Stores;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const SLUG = 'ai-with-me-store-posts';

	public const ACTION = 'aiwm_store_posts_choose';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_page_access_denied', array( self::class, 'redirect_old' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/** AI With Me's own admin menu, when the installed core has one. */
	private const CORE_MENU = 'ai-with-me';

	/** Whether core has its own admin menu to put this page under. */
	public static function core_menu(): bool {
		return class_exists( '\\AIWithMe\\Admin\\Menu' );
	}

	/** The parent the page goes under: core's AI With Me menu, else Settings, as before core had one. */
	public static function parent_for( bool $core_menu ): string {
		return $core_menu ? self::CORE_MENU : 'options-general.php';
	}

	/** The page's address under that parent. */
	public static function url_for( bool $core_menu ): string {
		return admin_url( ( $core_menu ? 'admin.php' : 'options-general.php' ) . '?page=' . self::SLUG );
	}

	/** The page's hook suffix, once registered: the stylesheet loads on this page only. */
	private static string $hook = '';

	public static function add_page(): void {
		$core_menu  = self::core_menu();
		self::$hook = (string) add_submenu_page(
			self::parent_for( $core_menu ),
			__( 'AI note storage', 'ai-with-me-store-posts' ),
			$core_menu ? __( 'Note storage', 'ai-with-me-store-posts' ) : __( 'AI note storage', 'ai-with-me-store-posts' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * On admin_enqueue_scripts: the page's own stylesheet, on this page only.
	 *
	 * @param string $hook The current admin page's hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}
		$main = dirname( __DIR__ ) . '/ai-with-me-store-posts.php';
		$file = dirname( __DIR__ ) . '/assets/admin.css';
		wp_enqueue_style( 'aiwm-store-posts', plugins_url( 'assets/admin.css', $main ), array(), (string) ( file_exists( $file ) ? filemtime( $file ) : '1' ) );
	}

	/** On admin_page_access_denied: a saved Settings link to this page goes to its place under AI With Me. */
	public static function redirect_old(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with a fixed slug, nothing is done with it.
		if ( self::should_redirect( self::core_menu(), (string) $pagenow, $_GET['page'] ?? null ) ) {
			wp_safe_redirect( self::url_for( true ) );
			exit;
		}
	}

	/** Whether a request for $page on $pagenow is this page's old Settings address, with core's menu now its home. */
	public static function should_redirect( bool $core_menu, string $pagenow, mixed $page ): bool {
		return $core_menu && 'options-general.php' === $pagenow && self::SLUG === $page;
	}

	private static function name( string $store ): string {
		return Plugin::PROVIDER === $store ? __( 'private posts', 'ai-with-me-store-posts' ) : __( "the site's own tables", 'ai-with-me-store-posts' );
	}

	/**
	 * Each feature with a store: its id, label, active store, and why the other store cannot be chosen (null when it can).
	 *
	 * @return list<array{id: string, label: string, active: string, other: string, why: ?string}>
	 */
	public static function rows(): array {
		$rows = array();
		foreach ( Features::all() as $f ) {
			if ( null === Features::store_fields( $f['id'] ) ) {
				continue;
			}
			$active = Stores::active( $f['id'] );
			$held   = Stores::for( $f['id'] )->count( array() );
			$why    = null;
			if ( is_wp_error( $held ) ) {
				/* translators: %s: why the store did not answer. */
				$why = sprintf( __( 'Its store could not be read, so it cannot be changed now: %s', 'ai-with-me-store-posts' ), $held->get_error_message() );
			} elseif ( $held > 0 ) {
				/* translators: %d: how many records the feature holds. */
				$why = sprintf( _n( 'It already holds %d note, and moving notes between stores is not offered yet.', 'It already holds %d notes, and moving notes between stores is not offered yet.', $held, 'ai-with-me-store-posts' ), $held );
			}
			$rows[] = array(
				'id'     => $f['id'],
				'label'  => $f['label'],
				'active' => $active,
				'other'  => Plugin::PROVIDER === $active ? Stores::DEFAULT : Plugin::PROVIDER,
				'why'    => $why,
			);
		}
		return $rows;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap aiwm-sp"><header class="aiwm-sp-head">';
		if ( self::core_menu() ) {
			echo '<a class="aiwm-sp-back" href="' . esc_url( admin_url( 'admin.php?page=' . self::CORE_MENU . '#more' ) ) . '">' . esc_html__( 'AI With Me', 'ai-with-me-store-posts' ) . '</a>';
		}
		echo '<h1>' . esc_html__( 'Note storage', 'ai-with-me-store-posts' ) . '</h1>';
		// What the page is, not a choice it may not offer: a feature that holds notes can't move.
		echo '<p>' . esc_html__( "Where each feature keeps its notes: as private posts, or in the site's own tables. A feature can switch only while it holds no notes.", 'ai-with-me-store-posts' ) . '</p></header><hr class="wp-header-end">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which notice to show.
		$done = isset( $_GET['aiwm_choice'] ) ? sanitize_key( wp_unslash( $_GET['aiwm_choice'] ) ) : '';
		if ( 'saved' === $done ) {
			echo '<div class="aiwm-sp-note" role="status"><p>' . esc_html__( 'The store was changed.', 'ai-with-me-store-posts' ) . '</p></div>';
		} elseif ( 'refused' === $done ) {
			echo '<div class="aiwm-sp-note aiwm-sp-warn" role="alert"><p>' . esc_html__( 'The store was not changed: the feature holds notes now, or its store could not be read.', 'ai-with-me-store-posts' ) . '</p></div>';
		}
		$rows = self::rows();
		if ( array() === $rows ) {
			echo '<section class="aiwm-sp-card"><p class="aiwm-sp-muted">' . esc_html__( 'No feature that keeps notes is installed.', 'ai-with-me-store-posts' ) . '</p></section></div>';
			return;
		}
		foreach ( $rows as $r ) {
			echo '<section class="aiwm-sp-card"><h2>' . esc_html( $r['label'] ) . '</h2>';
			/* translators: %s: where the feature's notes are kept. */
			echo '<p>' . esc_html( sprintf( __( 'Notes are kept in %s.', 'ai-with-me-store-posts' ), self::name( $r['active'] ) ) ) . '</p>';
			if ( null !== $r['why'] ) {
				echo '<p class="aiwm-sp-muted">' . esc_html( $r['why'] ) . '</p>';
			} else {
				if ( Plugin::PROVIDER === $r['other'] ) {
					echo '<p class="aiwm-sp-muted">' . esc_html__( 'Notes kept as private posts stay off the public site, but other plugins that copy or index every post (backup, search, sync) may see them.', 'ai-with-me-store-posts' ) . '</p>';
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::ACTION );
				printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="feature" value="%s"><input type="hidden" name="store" value="%s">', esc_attr( self::ACTION ), esc_attr( $r['id'] ), esc_attr( $r['other'] ) );
				/* translators: %s: the store to change to. */
				echo '<button type="submit" class="aiwm-sp-soft-button">' . esc_html( sprintf( __( 'Keep notes in %s', 'ai-with-me-store-posts' ), self::name( $r['other'] ) ) ) . '</button>';
				echo '</form>';
			}
			echo '</section>';
		}
		echo '</div>';
	}

	/** On admin_post: chooses the store. */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only an administrator can choose where notes are kept.', 'ai-with-me-store-posts' ), 403 );
		}
		$feature = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
		$store   = isset( $_POST['store'] ) ? sanitize_text_field( wp_unslash( $_POST['store'] ) ) : '';
		$result  = Stores::choose( $feature, $store ); // Core refuses a store that is not installed, or a feature with notes.
		wp_safe_redirect( add_query_arg( 'aiwm_choice', true === $result ? 'saved' : 'refused', self::url_for( self::core_menu() ) ) );
		exit;
	}
}
