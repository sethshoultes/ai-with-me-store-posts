<?php
/**
 * AI With Me's records as one private post each, in a post type nothing public can reach (Plugin::register_type). An
 * administrator may choose it instead of core's tables; other plugins that copy or index every post may see what it holds.
 *
 * A record lives in its post's own columns, written by one direct UPDATE after the insert so no content filter can
 * change it and the last writer wins whole: post_title is the put's rev, post_content the body, post_excerpt the id,
 * owner, created time and fields as JSON. post_name is md5( scope|id ), post_mime_type md5( scope ), post_date_gmt the
 * updated time and post_author 0, so reassigning a deleted user's posts never moves a record.
 *
 * Meta is only for filters: `_aiwm_o` (the owner) and `_aiwm_f_<name>` (one row per field value), each value stored as
 * `<rev>:<value>`. A filter counts only values carrying the post's current rev, so rows left by a failed or a racing put
 * never match: a failure leaves a record matching fewer filters, never more.
 *
 * Matching is core's tables provider's: field values as exact bytes; text ignoring case but not accents.
 *
 * @package AIWithMeStorePosts
 */

namespace AIWithMeStorePosts;

use AIWithMe\Store\Provider;
use AIWithMe\Store\Record;
use AIWithMe\Store\StoreFault;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class PostTypeStore implements Provider {

	/** Records an export reads per query. */
	private static int $page = 500;

	/** @param array<string,string> $fields Declared fields, name => type. */
	public function __construct( private readonly string $scope, private readonly array $fields, private readonly bool $read_only ) {}

	private static function error(): WP_Error {
		return new WP_Error( 'aiwm_store_fault', __( 'The site\'s database did not answer.', 'ai-with-me-store-posts' ) );
	}

	/** @return object[]|WP_Error Rows, read through query() so a false is a fault, never an empty answer. */
	private static function read( string $sql ): array|WP_Error {
		global $wpdb;
		$n = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- every caller passes prepare() output.
		return '' !== $wpdb->last_error || false === $n || ! is_array( $wpdb->last_result ) ? self::error() : $wpdb->last_result;
	}

	private static function run( string $sql ): int|WP_Error {
		global $wpdb;
		$n = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- every caller passes prepare() output.
		return '' !== $wpdb->last_error || false === $n ? self::error() : (int) $n;
	}

	private static function cell( mixed $v ): string {
		return is_bool( $v ) ? ( $v ? '1' : '0' ) : (string) $v;
	}

	/** The post id of record $id in this scope, 0 for none, or a fault. */
	private function post_id( string $id ): int|WP_Error {
		global $wpdb;
		$rows = self::read( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_mime_type = %s AND post_name = %s ORDER BY ID', $wpdb->posts, Plugin::TYPE, md5( $this->scope ), md5( $this->scope . '|' . $id ) ) );
		return is_wp_error( $rows ) ? $rows : (int) ( $rows[0]->ID ?? 0 );
	}

	/**
	 * A new post for record $id. Two first puts racing can each insert one, so after the insert the lowest ID is the
	 * record's post and a put that inserted a later one deletes its own; a forgotten record then cannot come back.
	 */
	private function insert( string $id ): int|WP_Error {
		$mine = wp_insert_post(
			array(
				'post_type'      => Plugin::TYPE,
				'post_status'    => 'private',
				'post_author'    => 0,
				'post_name'      => md5( $this->scope . '|' . $id ),
				'post_mime_type' => md5( $this->scope ),
			),
			true,
			false
		);
		if ( is_wp_error( $mine ) || 0 === $mine ) {
			return is_wp_error( $mine ) ? $mine : self::error();
		}
		$first = $this->post_id( $id );
		if ( ! is_wp_error( $first ) && $first !== $mine && ! wp_delete_post( $mine, true ) instanceof \WP_Post ) {
			return self::error();
		}
		return $first;
	}

	public function put( Record $r ): bool|WP_Error {
		global $wpdb;
		$post = $this->post_id( $r->id );
		// An existing post is never passed back through wp_update_post(), which would re-save its old body through
		// content filters and fire save_post with it.
		$post = 0 === $post ? $this->insert( $r->id ) : $post;
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$rev  = bin2hex( random_bytes( 16 ) );
		$json = (string) wp_json_encode(
			array(
				'id'      => $r->id,
				'owner'   => $r->owner,
				'created' => $r->created,
				'fields'  => (object) $r->fields,
			)
		);
		// Past every filter, in one row: the rev, the body, the record's data and its time land together or not at all.
		$done = self::run( $wpdb->prepare( 'UPDATE %i SET post_title = %s, post_content = %s, post_excerpt = %s, post_date = %s, post_date_gmt = %s WHERE ID = %d', $wpdb->posts, $rev, $r->body, $json, $r->updated, $r->updated, $post ) );
		clean_post_cache( $post );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$rows = array( $wpdb->prepare( '(%d, %s, %s)', $post, '_aiwm_o', $rev . ':' . $r->owner ) );
		foreach ( $r->fields as $name => $value ) {
			foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
				$rows[] = $wpdb->prepare( '(%d, %s, %s)', $post, '_aiwm_f_' . $name, $rev . ':' . self::cell( $one ) );
			}
		}
		// Rows not under the post's current rev no longer match; they go so the table does not grow. Comparing with the
		// current rev, not this put's, means a put that lost a race never deletes the winner's rows.
		$done = self::run( $wpdb->prepare( "DELETE m FROM %i m JOIN %i p ON p.ID = m.post_id WHERE m.post_id = %d AND m.meta_key LIKE %s AND CAST(m.meta_value AS BINARY) NOT LIKE CAST(CONCAT(p.post_title, ':%%') AS BINARY)", $wpdb->postmeta, $wpdb->posts, $post, $wpdb->esc_like( '_aiwm_' ) . '%' ) );
		if ( ! is_wp_error( $done ) ) {
			$done = self::run( $wpdb->prepare( 'INSERT INTO %i (post_id, meta_key, meta_value) VALUES ', $wpdb->postmeta ) . implode( ', ', $rows ) );
		}
		wp_cache_delete( $post, 'post_meta' );
		return is_wp_error( $done ) ? $done : true;
	}

	private static function record( object $row ): Record {
		$d = json_decode( (string) $row->post_excerpt, true );
		return new Record( (string) $d['id'], (int) $d['owner'], is_array( $d['fields'] ) ? $d['fields'] : array(), (string) $row->post_content, (string) $d['created'], (string) $row->post_date_gmt );
	}

	/**
	 * SELECT and FROM for this scope's records. Only a post whose current put wrote its owner row is a record, so one
	 * whose filter rows did not all land matches nothing, a `not` filter included, until a put repairs it.
	 */
	private function select( string $cols = 'p.ID, p.post_content, p.post_excerpt, p.post_date_gmt' ): string {
		global $wpdb;
		$current = $wpdb->prepare( "EXISTS (SELECT 1 FROM %i o WHERE o.post_id = p.ID AND o.meta_key = %s AND CAST(o.meta_value AS BINARY) LIKE CAST(CONCAT(p.post_title, ':%%') AS BINARY))", $wpdb->postmeta, '_aiwm_o' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $cols is one of this class's own literals; $current is prepare() output.
		return "SELECT {$cols} " . $wpdb->prepare( 'FROM %i p WHERE p.post_type = %s AND p.post_mime_type = %s AND p.post_excerpt <> %s AND ', $wpdb->posts, Plugin::TYPE, md5( $this->scope ), '' ) . $current . ' AND ';
	}

	/** A meta test on post p, as SQL: key $key holds one of $values under the post's current rev. */
	private static function has( string $key, array $values ): string {
		global $wpdb;
		$in = implode( ', ', array_map( static fn( $v ) => $wpdb->prepare( "CAST(CONCAT(p.post_title, ':', %s) AS BINARY)", self::cell( $v ) ), $values ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is built from prepare() above.
		return $wpdb->prepare( 'EXISTS (SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s', $wpdb->postmeta, $key ) . " AND CAST(m.meta_value AS BINARY) IN ({$in}))";
	}

	/** @param array<string,mixed> $where A filter Checked has validated. */
	private function sql( array $where ): string {
		global $wpdb;
		$parts = array();
		foreach ( $where as $key => $value ) {
			if ( 'owner' === $key ) {
				$parts[] = self::has( '_aiwm_o', array( $value ) );
			} elseif ( 'text' === $key ) {
				foreach ( preg_split( '/\s+/', trim( $value ) ) as $word ) {
					$parts[] = $wpdb->prepare( 'CAST(LOWER(p.post_content) AS BINARY) LIKE CAST(%s AS BINARY)', '%' . $wpdb->esc_like( mb_strtolower( $word ) ) . '%' );
				}
			} elseif ( 'not' === $key ) {
				foreach ( $value as $k => $v ) {
					$parts[] = 'NOT ' . self::has( 'owner' === $k ? '_aiwm_o' : '_aiwm_f_' . $k, array( $v ) );
				}
			} elseif ( 'or' === $key ) {
				$parts[] = '(' . implode( ' OR ', array_map( fn( $w ) => '(' . $this->sql( $w ) . ')', $value ) ) . ')';
			} else {
				$parts[] = self::has( '_aiwm_f_' . $key, is_array( $value ) ? $value['any'] : array( $value ) );
			}
		}
		return array() === $parts ? '1=1' : implode( ' AND ', $parts );
	}

	public function get( string $id ): Record|null|WP_Error {
		global $wpdb;
		$rows = self::read( $this->select() . $wpdb->prepare( 'p.post_name = %s', md5( $this->scope . '|' . $id ) ) );
		return is_wp_error( $rows ) ? $rows : ( array() === $rows ? null : self::record( $rows[0] ) );
	}

	public function query( array $where, int $limit ): array|WP_Error {
		global $wpdb;
		$rows = self::read( $this->select() . $this->sql( $where ) . $wpdb->prepare( ' ORDER BY p.post_date_gmt DESC, p.post_name LIMIT %d', $limit ) );
		return is_wp_error( $rows ) ? $rows : array_map( array( self::class, 'record' ), $rows );
	}

	public function delete( string $id ): bool|WP_Error {
		$post = $this->post_id( $id );
		if ( is_wp_error( $post ) || 0 === $post ) {
			return is_wp_error( $post ) ? $post : false;
		}
		return wp_delete_post( $post, true ) instanceof \WP_Post ? true : self::error();
	}

	public function count( array $where ): int|WP_Error {
		$rows = self::read( $this->select( 'COUNT(*) AS n' ) . $this->sql( $where ) );
		return is_wp_error( $rows ) ? $rows : (int) ( $rows[0]->n ?? 0 );
	}

	/** In pages, in the order the records were stored; throws StoreFault if the database stops part-way. */
	public function export(): iterable|WP_Error {
		global $wpdb;
		$after = 0;
		do {
			$rows = self::read( $this->select() . $wpdb->prepare( 'p.ID > %d ORDER BY p.ID LIMIT %d', $after, self::$page ) );
			if ( is_wp_error( $rows ) ) {
				throw new StoreFault( 'The site\'s database stopped answering during an export.' );
			}
			foreach ( $rows as $row ) {
				yield self::record( $row );
				$after = (int) $row->ID;
			}
		} while ( count( $rows ) === self::$page );
	}

	public function import( iterable $records ): array|WP_Error {
		$out = array(
			'added'   => 0,
			'skipped' => 0,
			'refused' => 0,
		);
		foreach ( $records as $r ) {
			$had = $this->post_id( $r->id );
			$ok  = is_wp_error( $had ) ? $had : ( 0 === $had ? $this->put( $r ) : null );
			if ( is_wp_error( $ok ) ) {
				$ok->add_data( $out );
				return $ok;
			}
			null === $ok ? ++$out['skipped'] : ++$out['added'];
		}
		return $out;
	}

	public function read_only(): bool {
		return $this->read_only;
	}

	/** @param object[] $rows Rows with an ID: those posts are deleted permanently. */
	private static function delete_posts( array $rows ): int|WP_Error {
		foreach ( $rows as $row ) {
			if ( ! wp_delete_post( (int) $row->ID, true ) instanceof \WP_Post ) {
				return self::error();
			}
		}
		return count( $rows );
	}

	public static function purge_scope( string $scope ): int|WP_Error {
		global $wpdb;
		$rows = self::read( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_mime_type = %s', $wpdb->posts, Plugin::TYPE, md5( $scope ) ) );
		return is_wp_error( $rows ) ? $rows : self::delete_posts( $rows );
	}

	/**
	 * Deletes the records whose owner $owned accepts. Reads the owner from each post's own record data, not from filter
	 * meta, so a record whose meta a failed or racing put left incomplete is still found. A scan, in pages: it runs only
	 * when a user is deleted or the plugin is activated.
	 *
	 * @param callable(int):bool $owned
	 */
	private static function purge_where( callable $owned ): int|WP_Error {
		global $wpdb;
		$hit   = array();
		$after = 0;
		do {
			$rows = self::read( $wpdb->prepare( 'SELECT ID, post_excerpt FROM %i WHERE post_type = %s AND ID > %d ORDER BY ID LIMIT %d', $wpdb->posts, Plugin::TYPE, $after, self::$page ) );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				$after = (int) $row->ID;
				$owner = json_decode( (string) $row->post_excerpt, true )['owner'] ?? null;
				if ( is_int( $owner ) && $owned( $owner ) ) {
					$hit[] = $row;
				}
			}
		} while ( count( $rows ) === self::$page );
		return self::delete_posts( $hit );
	}

	public static function purge_owner( int $owner ): int|WP_Error {
		return self::purge_where( static fn( int $o ) => $o === $owner );
	}

	/** Records whose owner is no longer a user: deleted while this plugin was off, so no purge_owner ran. */
	public static function purge_orphans(): int|WP_Error {
		return self::purge_where( static fn( int $o ) => false === get_userdata( $o ) );
	}
}
