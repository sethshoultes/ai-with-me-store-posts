<?php
/**
 * Settings > AI note storage: the choice is offered only while a feature holds no records, and says why otherwise.
 *
 * @package AIWithMeStorePosts
 */

use AIWithMe\Store\Record;
use AIWithMe\Store\Stores;
use AIWithMeStorePosts\Plugin;
use AIWithMeStorePosts\Settings;

require_once WP_PLUGIN_DIR . '/ai-with-me/tests/feature-fixtures.php';

class SettingsTest extends WP_UnitTestCase {

	use Aiwm_Feature_Fixtures;

	public function set_up(): void {
		parent::set_up();
		$this->assertTrue( $this->add_feature( self::addon_feature( array( 'store' => array( 'topics' => 'list' ) ) ) ), implode( ' ', $this->new_problems() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		delete_option( Stores::OPTION );
		$this->restore_registry();
		parent::tear_down();
	}

	private static function note(): Record {
		$t = gmdate( 'Y-m-d H:i:s' );
		return new Record( wp_generate_uuid4(), get_current_user_id(), array(), 'a note', $t, $t );
	}

	/** Posts the choice form as the screen would; returns where it redirected. */
	private function choose( string $store ): string {
		$_POST['feature'] = 'notes';
		$_POST['store']   = $store;
		$_REQUEST['_wpnonce'] = wp_create_nonce( Settings::ACTION );
		add_filter( 'wp_redirect', static function ( $to ) {
			throw new RuntimeException( $to );
		} );
		try {
			Settings::handle();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_all_filters( 'wp_redirect' );
			unset( $_POST['feature'], $_POST['store'], $_REQUEST['_wpnonce'] );
		}
		return '';
	}

	private function row(): array {
		return array_values( array_filter( Settings::rows(), static fn( $r ) => 'notes' === $r['id'] ) )[0];
	}

	public function test_the_page_goes_under_core_menu_when_core_has_one_else_settings(): void {
		$this->assertSame( 'ai-with-me', Settings::parent_for( true ) );
		$this->assertSame( admin_url( 'admin.php?page=' . Settings::SLUG ), Settings::url_for( true ) );
		$this->assertSame( 'options-general.php', Settings::parent_for( false ) );
		$this->assertSame( admin_url( 'options-general.php?page=' . Settings::SLUG ), Settings::url_for( false ) );
		// The core this suite loads has no menu of its own, so the page stays under Settings, as before.
		$this->assertFalse( Settings::core_menu() );
	}

	public function test_should_redirect_only_the_old_settings_address_and_only_with_core_menu(): void {
		$this->assertTrue( Settings::should_redirect( true, 'options-general.php', Settings::SLUG ) );
		$this->assertFalse( Settings::should_redirect( false, 'options-general.php', Settings::SLUG ), 'no core menu: Settings is the page' );
		$this->assertFalse( Settings::should_redirect( true, 'options-general.php', 'other-page' ) );
		$this->assertFalse( Settings::should_redirect( true, 'admin.php', Settings::SLUG ), 'the new address never redirects to itself' );
		$this->assertFalse( Settings::should_redirect( true, 'options-general.php', array( Settings::SLUG ) ) );
		$this->assertFalse( Settings::should_redirect( true, 'options-general.php', null ) );
	}

	public function test_an_empty_feature_is_offered_the_other_store_with_the_line_on_other_plugins(): void {
		$this->assertNull( $this->row()['why'] );
		$this->assertSame( Plugin::PROVIDER, $this->row()['other'] );
		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'other plugins that copy or index every post', $html );
		$this->assertStringContainsString( 'Keep notes in private posts', $html );
		$this->assertStringContainsString( esc_html( "Where each feature keeps its notes: as private posts, or in the site's own tables. A feature can switch only while it holds no notes." ), $html, 'what the page is' );
		$this->assertStringContainsString( 'saved', $this->choose( Plugin::PROVIDER ) );
		$this->assertSame( Plugin::PROVIDER, Stores::active( 'notes' ) );
	}

	public function test_a_feature_that_holds_notes_says_why_and_a_forged_choice_is_refused(): void {
		Stores::for( 'notes' )->put( self::note() );
		$this->assertStringContainsString( 'already holds 1 note', $this->row()['why'] );
		ob_start();
		Settings::render();
		$this->assertStringNotContainsString( 'Keep notes in', (string) ob_get_clean() );
		$this->assertStringContainsString( 'refused', $this->choose( Plugin::PROVIDER ) );
		$this->assertSame( Stores::DEFAULT, Stores::active( 'notes' ) );
	}

	public function test_a_store_that_is_not_installed_is_refused_and_only_an_administrator_may_choose(): void {
		$this->assertStringContainsString( 'refused', $this->choose( 'acme/elsewhere' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( WPDieException::class );
		$this->choose( Plugin::PROVIDER );
	}

	public function test_the_page_is_one_card_per_feature_in_the_ai_with_me_look(): void {
		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<div class="wrap aiwm-sp">', $html );
		$this->assertStringContainsString( '<h1>Note storage</h1>', $html );
		$this->assertSame( count( Settings::rows() ), substr_count( $html, '<section class="aiwm-sp-card">' ), 'one card per feature' );
		$this->assertStringContainsString( '<button type="submit" class="aiwm-sp-soft-button">Keep notes in private posts</button>', $html );
		$this->assertStringNotContainsString( 'widefat', $html );
		$this->assertStringNotContainsString( 'aiwm-sp-back', $html, 'no link back to a core menu this core does not have' );
	}

	public function test_the_stylesheet_loads_on_this_page_only(): void {
		Settings::add_page();
		$hook = get_plugin_page_hookname( Settings::SLUG, Settings::parent_for( Settings::core_menu() ) );
		Settings::enqueue( 'index.php' );
		$this->assertFalse( wp_style_is( 'aiwm-store-posts', 'enqueued' ), 'not on another admin page' );
		Settings::enqueue( $hook );
		$this->assertTrue( wp_style_is( 'aiwm-store-posts', 'enqueued' ) );
		$this->assertStringEndsWith( '/assets/admin.css', wp_styles()->registered['aiwm-store-posts']->src );
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/assets/admin.css', 'the file ships with the plugin' );
		wp_dequeue_style( 'aiwm-store-posts' );
	}
}
