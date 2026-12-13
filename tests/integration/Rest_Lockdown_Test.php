<?php
/**
 * Tests for what WordPress's REST API gives of the journal.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Permissions;

/**
 * Visitors get pages, not data: WordPress's REST routes for creel's records answer only creel's
 * editors, and creel's types stay out of the routes and links WordPress offers everyone.
 */
final class Rest_Lockdown_Test extends Journal_Test_Case {

	/**
	 * A record type and a taxonomy added the way later parts of creel add theirs, such as gear.
	 */
	private const LATER_TYPE     = 'creel_test_record';
	private const LATER_TAXONOMY = 'creel_test_label';

	public function tear_down(): void {
		if ( taxonomy_exists( self::LATER_TAXONOMY ) ) {
			unregister_taxonomy( self::LATER_TAXONOMY );
		}
		if ( post_type_exists( self::LATER_TYPE ) ) {
			unregister_post_type( self::LATER_TYPE );
		}
		// The REST server is built again with the routes of the types that remain.
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	public function test_a_record_type_added_later_answers_only_creels_editors(): void {
		$this->add_later_types( Permissions::EDIT_GEAR );

		foreach ( $this->later_types_routes() as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->rest( 'GET', $route )->get_status(), "{$route} for visitors" );

			$this->sign_in_as( 'author' );
			$this->assertSame( 403, $this->rest( 'GET', $route )->get_status(), "{$route} for an author" );

			$this->sign_in_as( 'editor' );
			$this->assertSame( 200, $this->rest( 'GET', $route )->get_status(), "{$route} for an editor" );
		}
	}

	public function test_a_record_type_added_later_without_creels_permissions_answers_no_one(): void {
		// Looked after with WordPress's own permissions, which Authors and Contributors have.
		$this->add_later_types( 'edit_posts' );

		foreach ( $this->later_types_routes() as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->rest( 'GET', $route )->get_status(), "{$route} for visitors" );

			foreach ( array( 'author', 'administrator' ) as $role ) {
				$this->sign_in_as( $role );
				$this->assertSame( 403, $this->rest( 'GET', $route )->get_status(), "{$route} for an {$role}" );
			}
		}
	}

	public function test_the_search_route_finds_catches_only_for_creels_editors(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'notes'      => 'Jigged the breakline at dusk.',
			)
		);
		$post_id  = self::factory()->post->create( array( 'post_content' => 'Notes on jigging a breakline.' ) );
		$searches = array(
			'everything'             => array( 'search' => 'breakline' ),
			'catches, asked by name' => array(
				'search'  => 'breakline',
				'subtype' => 'creel_catch',
			),
		);

		foreach ( $searches as $search => $params ) {
			wp_set_current_user( 0 );
			$this->assertNotContains( $catch_id, $this->found_by_search( $params ), "Searching {$search} as a visitor" );

			$this->sign_in_as( 'author' );
			$this->assertNotContains( $catch_id, $this->found_by_search( $params ), "Searching {$search} as an author" );
		}
		wp_set_current_user( 0 );
		$this->assertSame( array( $post_id ), $this->found_by_search( $searches['everything'] ), 'Posts are still found.' );

		// The editors' link picker finds catches, so a post can link to one.
		$this->sign_in_as( 'editor' );
		$this->assertContains( $catch_id, $this->found_by_search( $searches['everything'] ) );
	}

	public function test_the_search_route_finds_terms_of_creels_taxonomies_only_for_creels_editors(): void {
		$this->add_later_types( Permissions::EDIT_GEAR );
		$label_id = self::factory()->term->create(
			array(
				'taxonomy' => self::LATER_TAXONOMY,
				'name'     => 'Breakline jigs',
			)
		);
		$searches = array(
			'every taxonomy'        => array(
				'search' => 'breakline',
				'type'   => 'term',
			),
			'the taxonomy, by name' => array(
				'search'  => 'breakline',
				'type'    => 'term',
				'subtype' => self::LATER_TAXONOMY,
			),
		);

		foreach ( $searches as $search => $params ) {
			wp_set_current_user( 0 );
			$this->assertSame( array(), $this->found_by_search( $params ), "Searching {$search} as a visitor" );
		}

		$this->sign_in_as( 'editor' );
		$this->assertSame( array( $label_id ), $this->found_by_search( $searches['every taxonomy'] ) );
	}

	public function test_a_catch_pages_head_has_no_link_to_the_catch_data(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$post_id  = self::factory()->post->create();

		$this->assertStringNotContainsString( '/wp/v2/catches', $this->request_page( get_permalink( $catch_id ) )['html'] );
		$this->assertStringContainsString( "/wp/v2/posts/{$post_id}", $this->request_page( get_permalink( $post_id ) )['html'], 'A post\'s page keeps its link.' );
	}

	public function test_a_term_page_of_creels_taxonomies_has_no_link_to_the_term_data(): void {
		$this->add_later_types( Permissions::EDIT_GEAR );
		$label = get_term( self::factory()->term->create( array( 'taxonomy' => self::LATER_TAXONOMY ) ) );
		self::factory()->post->create(
			array(
				'post_type'   => self::LATER_TYPE,
				'post_status' => 'publish',
				'tax_input'   => array( self::LATER_TAXONOMY => array( $label->term_id ) ),
			)
		);
		flush_rewrite_rules( false );

		$page = $this->request_page( get_term_link( $label ) );

		$this->assertSame( 200, $page['status'] );
		$this->assertStringNotContainsString( '/wp/v2/test-labels', $page['html'] );
	}

	/**
	 * Adds a public record type and taxonomy with REST routes, as later parts of creel's data
	 * layer add theirs.
	 *
	 * @param string $permission The permission they're looked after with, such as one of creel's.
	 */
	private function add_later_types( string $permission ): void {
		register_post_type(
			self::LATER_TYPE,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'test-records',
				'capabilities' => array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'create_posts' ), $permission ),
				'map_meta_cap' => true,
			)
		);
		register_taxonomy(
			self::LATER_TAXONOMY,
			self::LATER_TYPE,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'test-labels',
				'capabilities' => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), $permission ),
			)
		);
		// The REST server is built again, with routes for the new types.
		$GLOBALS['wp_rest_server'] = null;
	}

	/**
	 * The REST routes of the later types, for their lists and for one published record and term.
	 *
	 * @return string[]
	 */
	private function later_types_routes(): array {
		$record_id = self::factory()->post->create(
			array(
				'post_type'   => self::LATER_TYPE,
				'post_status' => 'publish',
			)
		);
		$label_id  = self::factory()->term->create( array( 'taxonomy' => self::LATER_TAXONOMY ) );

		return array( '/wp/v2/test-records', "/wp/v2/test-records/{$record_id}", '/wp/v2/test-labels', "/wp/v2/test-labels/{$label_id}" );
	}

	/**
	 * Searches with WordPress's search route, as the signed-in user (or a visitor).
	 *
	 * @param array<string, mixed> $params The search's parameters.
	 * @return int[] The IDs of what it finds.
	 */
	private function found_by_search( array $params ): array {
		return wp_list_pluck( $this->rest( 'GET', '/wp/v2/search', $params )->get_data(), 'id' );
	}
}
