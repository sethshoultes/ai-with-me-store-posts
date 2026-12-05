<?php
/**
 * Settings > AI note storage: for each feature that keeps records, which store it uses and, while it holds none, the
 * choice of the other. Moving records between stores is not offered, so a feature that holds records keeps its store.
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
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	public static function add_page(): void {
		add_options_page( __( 'AI note storage', 'ai-with-me-store-posts' ), __( 'AI note storage', 'ai-with-me-store-posts' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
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
		echo '<div class="wrap"><h1>' . esc_html__( 'AI note storage', 'ai-with-me-store-posts' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which notice to show.
		$done = isset( $_GET['aiwm_choice'] ) ? sanitize_key( wp_unslash( $_GET['aiwm_choice'] ) ) : '';
		if ( 'saved' === $done ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'The store was changed.', 'ai-with-me-store-posts' ) . '</p></div>';
		} elseif ( 'refused' === $done ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The store was not changed: the feature holds notes now, or its store could not be read.', 'ai-with-me-store-posts' ) . '</p></div>';
		}
		$rows = self::rows();
		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No feature that keeps notes is installed.', 'ai-with-me-store-posts' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><th scope="row">' . esc_html( $r['label'] ) . '</th><td>';
			/* translators: %s: where the feature's notes are kept. */
			echo '<p>' . esc_html( sprintf( __( 'Notes are kept in %s.', 'ai-with-me-store-posts' ), self::name( $r['active'] ) ) ) . '</p>';
			if ( null !== $r['why'] ) {
				echo '<p>' . esc_html( $r['why'] ) . '</p>';
			} else {
				if ( Plugin::PROVIDER === $r['other'] ) {
					echo '<p>' . esc_html__( 'Notes kept as private posts stay off the public site, but other plugins that copy or index every post (backup, search, sync) may see them.', 'ai-with-me-store-posts' ) . '</p>';
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::ACTION );
				printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="feature" value="%s"><input type="hidden" name="store" value="%s">', esc_attr( self::ACTION ), esc_attr( $r['id'] ), esc_attr( $r['other'] ) );
				/* translators: %s: the store to change to. */
				submit_button( sprintf( __( 'Keep notes in %s', 'ai-with-me-store-posts' ), self::name( $r['other'] ) ), 'secondary', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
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
		wp_safe_redirect( add_query_arg( 'aiwm_choice', true === $result ? 'saved' : 'refused', admin_url( 'options-general.php?page=' . self::SLUG ) ) );
		exit;
	}
}
