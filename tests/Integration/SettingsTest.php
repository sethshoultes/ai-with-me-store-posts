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

	public function test_an_empty_feature_is_offered_the_other_store_with_the_line_on_other_plugins(): void {
		$this->assertNull( $this->row()['why'] );
		$this->assertSame( Plugin::PROVIDER, $this->row()['other'] );
		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'other plugins that copy or index every post', $html );
		$this->assertStringContainsString( 'Keep notes in private posts', $html );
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
}
