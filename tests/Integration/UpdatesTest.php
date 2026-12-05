<?php
/**
 * Updates come through AI With Me's signed checker, registered for this plugin's own slug and manifest.
 *
 * @package AIWithMeStorePosts
 */

use AIWithMe\Updates\Checker;

class UpdatesTest extends WP_UnitTestCase {

	public function test_the_plugin_is_registered_with_ai_with_mes_update_checker(): void {
		$p = new ReflectionProperty( Checker::class, 'checkers' );
		$p->setAccessible( true );
		$this->assertArrayHasKey( 'ai-with-me-store-posts', $p->getValue() );
		$this->assertFalse( Checker::register_for( WP_PLUGIN_DIR . '/ai-with-me-store-posts/ai-with-me-store-posts.php', 'ai-with-me-store-posts', 'https://ai-with-me.com/updates/ai-with-me-store-posts.json' ), 'once' );
	}
}
