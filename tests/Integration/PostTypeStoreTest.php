<?php
/**
 * Core's store contract against the private post type, plus what only a post can get wrong: public routes, wp-admin,
 * user deletion, content filters, activation and uninstall.
 *
 * @package AIWithMeStorePosts
 */

use AIWithMe\Store\Record;
use AIWithMe\Store\Stores;
use AIWithMeStorePosts\Plugin;
use AIWithMeStorePosts\PostTypeStore;

class PostTypeStoreTest extends StoreContractTest {

	protected function provider(): string {
		return PostTypeStore::class;
	}

	protected function break_storage(): void {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$wpdb->posts = 'aiwm_no_such_table';
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->suppress_errors( false );
		$wpdb->posts = $wpdb->prefix . 'posts';
		parent::tear_down();
	}

	/** The record's post, read directly: nobody holds the type's capabilities, so get_posts() would hide it. */
	private function post_of( string $id ): WP_Post {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_name = %s', $wpdb->posts, Plugin::TYPE, md5( 'acme/acme.php|notes|' . $id ) ) ); // phpcs:ignore WordPress.DB
		$this->assertCount( 1, $ids );
		return get_post( (int) $ids[0] );
	}

	public function test_post_type_notes_reach_no_public_route(): void {
		$r = $this->record( 1, array( 'topics' => array( 'marigold' ) ), 'zanzibarquill secret' );
		$this->store()->put( $r );
		$post = $this->post_of( $r->id );

		$this->assertNotContains( Plugin::TYPE, array_keys( get_post_types( array( 'public' => true ) ) ) );
		$types = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/types' ) )->get_data();
		$this->assertArrayNotHasKey( Plugin::TYPE, $types );
		$search = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$search->set_param( 'search', 'zanzibarquill' );
		$this->assertSame( array(), rest_do_request( $search )->get_data() );

		$this->go_to( home_url( '/?s=zanzibarquill' ) );
		$this->assertSame( 0, $GLOBALS['wp_query']->found_posts );
		$this->go_to( home_url( '/?post_type=' . Plugin::TYPE . '&p=' . $post->ID ) );
		$this->assertFalse( $GLOBALS['wp_query']->is_singular, 'no single view' );
		$this->assertNotContains( $post->ID, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->go_to( get_feed_link() );
		$this->assertNotContains( $post->ID, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertArrayNotHasKey( Plugin::TYPE, wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_object_subtypes() );

		require_once ABSPATH . 'wp-admin/includes/export.php';
		ob_start();
		// As core's own export tests do: export_wp() sends download headers, which a test process cannot.
		@export_wp( array( 'content' => 'all' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertStringNotContainsString( 'zanzibarquill', (string) ob_get_clean() );
	}

	public function test_editors_and_admins_cannot_edit_a_record_in_wp_admin(): void {
		$r = $this->record();
		$this->store()->put( $r );
		$post = $this->post_of( $r->id );
		foreach ( array( 'editor', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertFalse( current_user_can( 'edit_post', $post->ID ), $role );
			$this->assertFalse( current_user_can( 'read_post', $post->ID ), $role );
			$this->assertFalse( current_user_can( 'delete_post', $post->ID ), $role );
		}
	}

	public function test_reassigning_a_deleted_users_posts_moves_no_note(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$a = self::factory()->user->create();
		$b = self::factory()->user->create();
		$r = $this->record( $a );
		$this->store()->put( $r );
		$this->assertSame( 0, (int) $this->post_of( $r->id )->post_author );
		wp_delete_user( $a, $b );
		$this->assertNull( $this->store()->get( $r->id ) );
		$this->assertSame( 0, $this->store()->count( array( 'owner' => $b ) ) );
	}

	public function test_body_survives_content_filters_as_a_contributor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		add_filter( 'content_save_pre', static fn( $c ) => 'FILTERED ' . $c );
		$body = '<script>alert(1)</script> <a href="x" target="_blank">l</a> C:\\dir a < b';
		$r    = $this->record( 1, array(), $body );
		$this->assertTrue( $this->store()->put( $r ) );
		$this->assertSame( $body, $this->store()->get( $r->id )->body );
		$this->assertSame( $body, get_post( $this->post_of( $r->id )->ID )->post_content );
	}

	public function test_no_revision_is_written_and_delete_is_permanent(): void {
		$r = $this->record();
		$this->store()->put( $r );
		$this->store()->put( $this->record( 1 ) );
		$post = $this->post_of( $r->id )->ID;
		$this->store()->put( new Record( $r->id, 1, array(), 'changed', $r->created, $r->updated ) );
		$this->assertSame( array(), wp_get_post_revisions( $post ) );
		$this->assertTrue( $this->store()->delete( $r->id ) );
		$this->assertNull( get_post( $post ), 'not in the trash: gone' );
		$this->assertSame( array(), get_post_meta( $post ) );
	}

	public function test_field_rows_left_by_a_racing_put_never_match(): void {
		global $wpdb;
		$r = $this->record( 1, array( 'shared' => false ) );
		$this->store()->put( $r );
		// What a put that lost a race leaves: a value under a rev the post does not carry.
		add_post_meta( $this->post_of( $r->id )->ID, '_aiwm_f_shared', str_repeat( 'f', 32 ) . ':1' );
		$this->assertSame( array(), $this->store()->query( array( 'shared' => true ), 10 ) );
		$this->assertCount( 1, $this->store()->query( array( 'shared' => false ), 10 ) );
	}

	public function test_a_put_that_loses_a_race_never_deletes_the_winners_rows(): void {
		$r = $this->record( 1, array( 'shared' => false ) );
		$this->store()->put( $r );
		$winner = new Record( $r->id, 1, array( 'shared' => true ), 'winner', $r->created, $r->updated );
		$loser  = new Record( $r->id, 1, array( 'shared' => false ), 'loser', $r->created, $r->updated );
		// The loser's row update lands first; the winner's whole put runs just before the loser's cleanup DELETE.
		$race = function ( $sql ) use ( &$race, $winner ) {
			if ( str_starts_with( $sql, 'DELETE m FROM' ) ) {
				remove_filter( 'query', $race );
				$this->store()->put( $winner );
			}
			return $sql;
		};
		add_filter( 'query', $race );
		$this->store()->put( $loser );
		$this->assertSame( 'winner', $this->store()->get( $r->id )->body );
		$this->assertCount( 1, $this->store()->query( array( 'shared' => true ), 10 ), "the winner's rows survived the loser's cleanup" );
		$this->assertSame( array(), $this->store()->query( array( 'shared' => false ), 10 ) );
	}

	public function test_a_record_missing_its_owner_row_is_still_purged_and_matches_nothing(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$a = self::factory()->user->create();
		$r = $this->record( $a, array( 'shared' => false ) );
		$this->store()->put( $r );
		delete_post_meta( $this->post_of( $r->id )->ID, '_aiwm_o' );
		$this->assertSame( array(), $this->store()->query( array( 'not' => array( 'shared' => true ) ), 10 ) );
		$this->assertSame( 0, $this->store()->count( array() ) );
		wp_delete_user( $a );
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, Plugin::TYPE ) ) ); // phpcs:ignore WordPress.DB
	}

	public function test_a_post_of_another_scope_is_never_this_scopes_record(): void {
		global $wpdb;
		$r    = $this->record();
		$this->store()->put( $r );
		$post = $this->post_of( $r->id )->ID;
		// A post with this record's name but another scope's hash, as a colliding name would give.
		$wpdb->update( $wpdb->posts, array( 'post_mime_type' => md5( 'other/other.php|notes' ) ), array( 'ID' => $post ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $post );
		$this->assertFalse( $this->store()->delete( $r->id ) );
		$this->assertNotNull( get_post( $post ) );
	}

	public function test_a_re_put_never_re_saves_the_old_body_through_filters(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$old = $this->record( 1, array(), '<script>alert(1)</script> first' );
		$this->store()->put( $old );
		$saves = did_action( 'save_post' );
		// The direct UPDATE of the new body fails: whatever the post held before must be byte for byte what was put.
		$fail = static fn( $sql ) => str_starts_with( $sql, 'UPDATE `' . $wpdb->posts . '` SET post_title' ) ? 'SELECT * FROM aiwm_no_such_table' : $sql;
		add_filter( 'query', $fail );
		$wpdb->suppress_errors( true );
		$this->assertWPError( $this->store()->put( new Record( $old->id, 1, array(), '<script>alert(2)</script> second', $old->created, $old->updated ) ) );
		remove_filter( 'query', $fail );
		$this->assertSame( $saves, did_action( 'save_post' ), 'no save_post on an update' );
		$this->assertSame( $old->body, get_post( $this->post_of( $old->id )->ID )->post_content );
	}

	public function test_two_racing_first_puts_leave_one_post(): void {
		global $wpdb;
		$r = $this->record();
		// The other put's whole insert lands just before this put's own INSERT runs.
		$race = function ( $sql ) use ( &$race, $r, $wpdb ) {
			if ( str_starts_with( $sql, 'INSERT INTO `' . $wpdb->posts . '`' ) ) {
				remove_filter( 'query', $race );
				$this->store()->put( new Record( $r->id, 1, array(), 'the other', $r->created, $r->updated ) );
			}
			return $sql;
		};
		add_filter( 'query', $race );
		$this->assertTrue( $this->store()->put( $r ) );
		$this->post_of( $r->id ); // asserts exactly one post
		$this->assertTrue( $this->store()->delete( $r->id ) );
		$this->assertNull( $this->store()->get( $r->id ), 'a forgotten record does not come back' );
	}

	public function test_network_activation_is_refused(): void {
		$this->expectException( WPDieException::class );
		Plugin::activate( true );
	}

	public function test_registered_as_a_provider(): void {
		$this->assertWPError( Stores::purge( 'a/a.php|notes', 'nowhere' ) );
		$this->assertSame( 0, Stores::purge( 'a/a.php|notes', Plugin::PROVIDER ) );
	}

	public function test_activation_removes_records_of_users_deleted_while_it_was_off(): void {
		global $wpdb;
		$gone = self::factory()->user->create();
		$kept = self::factory()->user->create();
		$r    = $this->record( $gone );
		$this->store()->put( $r );
		$this->store()->put( $this->record( $kept ) );
		// Deleted with no provider listening, as when this plugin is off.
		$wpdb->delete( $wpdb->users, array( 'ID' => $gone ) ); // phpcs:ignore WordPress.DB
		clean_user_cache( $gone );
		Plugin::activate();
		$this->assertNull( $this->store()->get( $r->id ) );
		$this->assertSame( 1, $this->store()->count( array() ) );
	}

	public function test_uninstall_deletes_every_record_and_its_meta(): void {
		global $wpdb;
		$r = $this->record( 1, array( 'shared' => true ) );
		$this->store()->put( $r );
		$this->store( 'other/other.php|notes' )->put( $this->record() );
		$post = $this->post_of( $r->id )->ID;
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'ai-with-me-store-posts/ai-with-me-store-posts.php' );
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, Plugin::TYPE ) ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_id = %d', $wpdb->postmeta, $post ) ) ); // phpcs:ignore WordPress.DB
	}
}
