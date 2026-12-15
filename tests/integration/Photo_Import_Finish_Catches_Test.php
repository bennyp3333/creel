<?php
/**
 * Tests for Finish catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Finish_Catches_Screen;

/**
 * Finish catches lists every unpublished catch, oldest first, from WordPress's catches route
 * (/wp/v2/catches), where creel's fields say what each catch is missing and give its cover. The
 * Catches menu holds it, with a count bubble of the catches waiting. Every photo is made up.
 */
final class Photo_Import_Finish_Catches_Test extends Journal_Test_Case {

	public function test_the_route_says_what_each_catch_is_missing_to_be_published(): void {
		$this->sign_in_as( 'editor' );
		$ready   = Catches::create(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$no_kind = Catches::create( array( 'local_date' => '2026-06-14' ) );
		$no_date = Catches::create( array( 'species' => 'Rock Bass' ) );
		$bare    = Catches::create( array() );
		$missing = fn( int $catch_id ): array => $this->read_catch( $catch_id )['missing'];

		$this->assertSame( array(), $missing( $ready ) );
		$this->assertSame( array( 'species' ), $missing( $no_kind ) );
		$this->assertSame( array( 'local_date' ), $missing( $no_date ) );
		$this->assertSame( array( 'species', 'local_date' ), $missing( $bare ) );
	}

	public function test_the_route_gives_each_catch_its_cover_at_a_small_size(): void {
		$this->sign_in_as( 'editor' );
		$catch_id = Catches::create( array() );
		$first    = $this->add_file_to( $this->catch_photo( '2026:06:14 06:30:00' ), 'first.jpg', $catch_id );
		$second   = $this->add_file_to( $this->catch_photo( '2026:06:14 06:31:00', 12.4, -45.1, 'B2' ), 'second.jpg', $catch_id );
		$no_files = Catches::create( array() );

		$this->assertStringEndsWith( '/first-150x150.jpg', $this->read_catch( $catch_id )['cover'] );
		Catches::update( $catch_id, array( 'media' => array( $second, $first ) ) );
		$this->assertStringEndsWith( '/second-150x150.jpg', $this->read_catch( $catch_id )['cover'], 'The cover is the first photo.' );
		$this->assertSame( '', $this->read_catch( $no_files )['cover'] );
	}

	public function test_the_route_lists_every_unpublished_catch_oldest_first(): void {
		$this->sign_in_as( 'editor' );
		$later    = Catches::create( $this->caught( '2026-06-14', '09:30', 'Rock Bass' ) );
		$no_date  = Catches::create( array( 'species' => 'Rock Bass' ) );
		$earlier  = Catches::create( $this->caught( '2026-06-13', '18:00' ) );
		$pending  = Catches::create( $this->caught( '2026-06-14', '06:00' ) );
		$same_one = Catches::create( $this->caught( '2026-06-14', '07:00' ) );
		$same_two = Catches::create( $this->caught( '2026-06-14', '07:00' ) );
		wp_update_post(
			array(
				'ID'          => $pending,
				'post_status' => 'pending',
			)
		);
		$this->publish_catch( $this->caught( '2026-06-01', '06:00', 'Smallmouth Bass' ) );
		wp_trash_post( Catches::create( $this->caught( '2026-06-02', '06:00' ) ) );
		self::factory()->post->create(
			array(
				'post_type'   => Catches::POST_TYPE,
				'post_status' => 'auto-draft',
			)
		);

		$listed = $this->unpublished_catches();

		$this->assertSame( array( $earlier, $pending, $same_one, $same_two, $later, $no_date ), array_column( $listed, 'id' ) );
	}

	public function test_read_in_pages_the_list_gives_each_catch_once_even_on_the_same_minute(): void {
		$this->sign_in_as( 'editor' );
		$made = array();
		foreach ( array( '07:00', '06:00', '07:00', '07:00', '06:00', '07:00', '07:00' ) as $time ) {
			$made[ Catches::create( $this->caught( '2026-06-14', $time ) ) ] = $time;
		}
		asort( $made );

		$read = array();
		foreach ( range( 1, count( $made ) ) as $page ) {
			$read[] = $this->unpublished_catches(
				array(
					'per_page' => 1,
					'page'     => $page,
				)
			)[0]['id'];
		}

		$this->assertSame( array_keys( $made ), $read );
	}

	public function test_the_catches_menu_counts_the_catches_waiting_on_finish_catches(): void {
		$this->sign_in_as( 'editor' );
		Catches::create( array() );
		Catches::create( $this->caught( '2026-06-14', '06:00', 'Rock Bass' ) );
		wp_update_post(
			array(
				'ID'          => Catches::create( array() ),
				'post_status' => 'pending',
			)
		);
		$this->publish_catch( $this->caught( '2026-06-01', '06:00', 'Smallmouth Bass' ) );
		wp_trash_post( Catches::create( array() ) );
		self::factory()->post->create(
			array(
				'post_type'   => Catches::POST_TYPE,
				'post_status' => 'auto-draft',
			)
		);

		list( $catches, $items ) = $this->catches_menu();

		$this->assertSame( '3', $this->bubble_in( $items['creel-finish'] ?? '' ), 'Finish catches should count the unpublished catches.' );
		$this->assertSame( '3', $this->bubble_in( $catches ), 'So should the Catches menu, which shows while it\'s folded.' );
		$this->assertStringContainsString( '3 unpublished catches', $items['creel-finish'], 'A screen reader should say what the number is.' );
	}

	public function test_the_bubble_is_gone_when_no_catch_is_waiting(): void {
		$this->sign_in_as( 'editor' );
		$this->publish_catch( $this->caught( '2026-06-01', '06:00', 'Smallmouth Bass' ) );

		list( $catches, $items ) = $this->catches_menu();

		$this->assertSame( 'Finish catches', $items['creel-finish'] ?? null );
		$this->assertSame( get_post_type_object( Catches::POST_TYPE )->labels->menu_name, $catches );
	}

	public function test_others_are_not_offered_finish_catches(): void {
		$this->sign_in_as( 'author' );

		list( , $items ) = $this->catches_menu();

		$this->assertArrayNotHasKey( 'creel-finish', $items );
	}

	public function test_the_screen_holds_finish_catches_with_what_fill_in_offers(): void {
		$this->sign_in_as( 'editor' );

		$screen = new WP_HTML_Tag_Processor( $this->catches_screen( Finish_Catches_Screen::PAGE ) );

		$this->assertTrue( $screen->next_tag( 'h1' ) );
		$screen->next_token();
		$this->assertSame( 'Finish catches', $screen->get_modifiable_text() );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-photo-import' ) ), 'The screen should hold the app.' );
		$this->assertSame( 'finish', $screen->get_attribute( 'data-screen' ) );
		$settings = json_decode( (string) $screen->get_attribute( 'data-settings' ), true );
		$this->assertSame( array( 'draft', 'pending' ), $settings['unpublished'] );
		$this->assertSame( admin_url( 'edit.php?post_type=creel_catch&page=creel-finish' ), $settings['finishUrl'], 'The last catch\'s Next opens Finish catches.' );
		$this->assertArrayHasKey( 'gear', $settings, 'A catch opened from the list is filled in as photo import\'s are.' );
		$this->assertTrue( wp_script_is( Assets::PHOTO_IMPORT, 'enqueued' ), 'The app\'s script should load.' );
		$this->assertTrue( wp_style_is( Assets::PHOTO_IMPORT, 'enqueued' ), 'Its style should load.' );
	}

	/**
	 * The Catches menu as the signed-in user sees it: its name, and its items' names by their page.
	 *
	 * @return array{0: string, 1: array<string, string>} The name, and the items.
	 */
	private function catches_menu(): array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		global $menu, $submenu;
		$parent = 'edit.php?post_type=' . Catches::POST_TYPE;
		// What wp-admin/menu.php puts in the menu for the post type, before admin_menu.
		$menu    = array( 26 => array( get_post_type_object( Catches::POST_TYPE )->labels->menu_name, 'edit_posts', $parent, '', 'menu-top', 'menu-posts-' . Catches::POST_TYPE, 'none' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Built afresh for the user.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Built afresh for the user.
		do_action( 'admin_menu' );

		$items = $submenu[ $parent ] ?? array();

		return array( $menu[26][0], array_combine( array_column( $items, 2 ), array_column( $items, 0 ) ) );
	}

	/**
	 * The number in a menu name's count bubble.
	 *
	 * @param string $name The name, as the menu holds it.
	 * @return string|null The number shown, or null if it has no bubble.
	 */
	private function bubble_in( string $name ): ?string {
		$html = new WP_HTML_Tag_Processor( $name );
		if ( ! $html->next_tag( array( 'class_name' => 'awaiting-mod' ) ) || ! $html->next_tag() || ! $html->next_token() ) {
			return null;
		}

		return $html->get_modifiable_text();
	}

	/**
	 * A catch's when, and its species if given, as Catches::create() takes them.
	 *
	 * @param string $date    The local date.
	 * @param string $time    The local time.
	 * @param string $species The species, or '' for none.
	 * @return array<string, string> The fields.
	 */
	private function caught( string $date, string $time, string $species = '' ): array {
		return array(
			'local_date' => $date,
			'local_time' => $time,
			'utc_offset' => '-05:00',
		) + ( '' === $species ? array() : array( 'species' => $species ) );
	}

	/**
	 * The unpublished catches, as Finish catches asks the catches route for them.
	 *
	 * @param array<string, mixed> $more More parameters, such as a page.
	 * @return array<int, array<string, mixed>> The route's answer.
	 */
	private function unpublished_catches( array $more = array() ): array {
		$response = $this->rest(
			'GET',
			'/wp/v2/catches',
			$more + array(
				'context'  => 'edit',
				'status'   => 'draft,pending',
				'orderby'  => 'date',
				'order'    => 'asc',
				'per_page' => 100,
			)
		);
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}
}
