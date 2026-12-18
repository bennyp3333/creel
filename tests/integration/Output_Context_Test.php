<?php
/**
 * Tests for what creel knows of who will see the output it's making.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Output_Context;

/**
 * Every public output asks who will see what it's making: a visitor on a page, a reader of a feed
 * or a REST answer, or an editor in a preview, and of a REST answer, whether it's for creel's
 * editors only. Each route says which it is.
 */
final class Output_Context_Test extends Journal_Test_Case {

	/**
	 * A block of creel's, and one of another plugin's, each drawing what Output_Context says.
	 */
	private const CREEL_BLOCK = 'creel/output-context-test';
	private const OTHER_BLOCK = 'creel-test/output-context';

	public function tear_down(): void {
		// The REST server is built again without the test's routes.
		$GLOBALS['wp_rest_server'] = null;
		foreach ( array( self::CREEL_BLOCK, self::OTHER_BLOCK ) as $block ) {
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $block ) ) {
				unregister_block_type( $block );
			}
		}

		parent::tear_down();
	}

	public function test_a_route_whose_class_says_it_answers_only_creels_editors_is_editors_only_rest(): void {
		$this->add_route(
			'/editors',
			new class() {
				public const EDITORS_ONLY = true;

				/**
				 * What the route sees of who it's answering.
				 */
				public function answer(): array {
					return Output_Context_Test::what_output_context_says();
				}
			}
		);

		$this->assertSame( array( 'feed or REST', 'editors-only REST' ), $this->rest( 'GET', '/creel-test/v1/editors' )->get_data() );
	}

	public function test_a_route_whose_class_says_it_answers_everyone_or_says_nothing_is_rest_for_everyone(): void {
		$this->add_route(
			'/everyone',
			new class() {
				public const EDITORS_ONLY = false;

				/**
				 * What the route sees of who it's answering.
				 */
				public function answer(): array {
					return Output_Context_Test::what_output_context_says();
				}
			}
		);
		$this->add_route(
			'/unsaid',
			new class() {
				/**
				 * What the route sees of who it's answering.
				 */
				public function answer(): array {
					return Output_Context_Test::what_output_context_says();
				}
			}
		);

		$this->assertSame( array( 'feed or REST' ), $this->rest( 'GET', '/creel-test/v1/everyone' )->get_data() );
		$this->assertSame( array( 'feed or REST' ), $this->rest( 'GET', '/creel-test/v1/unsaid' )->get_data() );
	}

	public function test_wordpresss_routes_for_creels_records_and_terms_are_editors_only_rest_and_its_routes_for_posts_are_rest_for_everyone(): void {
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		self::factory()->post->create( array( 'post_category' => array( self::factory()->category->create() ) ) );
		$seen = array();
		foreach ( array( 'creel_catch', 'creel_species', 'post', 'category' ) as $type ) {
			add_filter(
				"rest_prepare_{$type}",
				static function ( WP_REST_Response $response ) use ( &$seen, $type ): WP_REST_Response {
					$seen[ $type ] = self::what_output_context_says();

					return $response;
				}
			);
		}

		$this->sign_in_as( 'editor' );
		foreach ( array( 'catches', 'species', 'posts', 'categories' ) as $route ) {
			$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/{$route}" )->get_status(), $route );
		}

		$this->assertSame(
			array(
				'creel_catch'   => array( 'feed or REST', 'editors-only REST' ),
				'creel_species' => array( 'feed or REST', 'editors-only REST' ),
				'post'          => array( 'feed or REST' ),
				'category'      => array( 'feed or REST' ),
			),
			$seen
		);
	}

	public function test_a_preview_of_one_of_creels_blocks_is_an_editor_preview_and_not_rest_and_one_of_another_block_is_rest(): void {
		foreach ( array( self::CREEL_BLOCK, self::OTHER_BLOCK ) as $block ) {
			register_block_type( $block, array( 'render_callback' => static fn(): string => implode( ', ', self::what_output_context_says() ) ) );
		}
		$this->sign_in_as( 'editor' );

		$this->assertSame( 'editor preview', $this->preview_block( self::CREEL_BLOCK ) );
		$this->assertSame( 'feed or REST', $this->preview_block( self::OTHER_BLOCK ) );
	}

	public function test_a_feed_is_a_feed_and_a_page_is_none_of_them(): void {
		$this->go_to( get_feed_link() );
		$this->assertTrue( is_feed() );
		$this->assertSame( array( 'feed or REST' ), self::what_output_context_says() );

		$this->go_to( home_url( '/' ) );
		$this->assertSame( array(), self::what_output_context_says() );
	}

	public function test_a_request_asked_inside_another_is_what_its_own_route_says_and_the_other_is_itself_again_after(): void {
		$this->add_route(
			'/everyone',
			new class() {
				/**
				 * What the route sees of who it's answering.
				 */
				public function answer(): array {
					return Output_Context_Test::what_output_context_says();
				}
			}
		);
		$embedding = new class() {
			public const EDITORS_ONLY = true;

			/**
			 * What the route sees of who it's answering, before and after asking another route, as
			 * a response that embeds another does.
			 */
			public function answer(): array {
				$before = Output_Context_Test::what_output_context_says();
				$inside = rest_do_request( new WP_REST_Request( 'GET', '/creel-test/v1/everyone' ) )->get_data();

				return array( $before, $inside, Output_Context_Test::what_output_context_says() );
			}
		};
		$this->add_route( '/editors', $embedding );
		register_block_type(
			self::CREEL_BLOCK,
			array( 'render_callback' => static fn(): string => wp_json_encode( $embedding->answer() ) )
		);
		$this->sign_in_as( 'editor' );

		$this->assertSame(
			array(
				array( 'feed or REST', 'editors-only REST' ),
				array( 'feed or REST' ),
				array( 'feed or REST', 'editors-only REST' ),
			),
			$this->rest( 'GET', '/creel-test/v1/editors' )->get_data()
		);
		$this->assertSame(
			array(
				array( 'editor preview' ),
				array( 'feed or REST' ),
				array( 'editor preview' ),
			),
			json_decode( $this->preview_block( self::CREEL_BLOCK ), true )
		);
		$this->assertSame( array(), self::what_output_context_says(), 'Once answered, a request leaves nothing behind.' );
	}

	public function test_each_of_creels_routes_says_whether_it_answers_only_creels_editors_and_only_the_likes_routes_answer_everyone(): void {
		$says = array();
		foreach ( rest_get_server()->get_routes( 'creel/v1' ) as $route => $handlers ) {
			foreach ( $handlers as $handler ) {
				$class            = new ReflectionClass( $handler['callback'][0] );
				$says[ $route ][] = $class->hasConstant( 'EDITORS_ONLY' ) ? $class->getConstant( 'EDITORS_ONLY' ) : 'nothing';
			}
		}
		unset( $says['/creel/v1'] );

		$this->assertNotEmpty( $says );
		foreach ( $says as $route => $editors_only ) {
			$likes = str_starts_with( $route, '/creel/v1/likes' );
			$this->assertSame( array_fill( 0, count( $editors_only ), ! $likes ), $editors_only, "{$route} should say it answers " . ( $likes ? 'everyone.' : 'only creel\'s editors.' ) );
		}
	}

	/**
	 * What Output_Context says the output being made is, as the names of what it answers yes to.
	 *
	 * @return string[]
	 */
	public static function what_output_context_says(): array {
		return array_keys(
			array_filter(
				array(
					'editor preview'    => Output_Context::is_editor_preview(),
					'feed or REST'      => Output_Context::is_feed_or_rest(),
					'editors-only REST' => Output_Context::is_editors_only_rest(),
				)
			)
		);
	}

	/**
	 * Adds a REST route that anyone may ask, answered by a handler's answer().
	 *
	 * @param string $path    The route, in creel-test/v1.
	 * @param object $handler The route's handler.
	 */
	private function add_route( string $path, object $handler ): void {
		add_action(
			'rest_api_init',
			static function () use ( $path, $handler ): void {
				register_rest_route(
					'creel-test/v1',
					$path,
					array(
						'methods'             => 'GET',
						'callback'            => array( $handler, 'answer' ),
						'permission_callback' => '__return_true',
					)
				);
			}
		);
		$GLOBALS['wp_rest_server'] = null;
	}
}
