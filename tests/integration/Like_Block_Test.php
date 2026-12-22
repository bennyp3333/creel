<?php
/**
 * Tests for the Like section.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;

/**
 * The Like section is one rounded button holding the heart and the count (decided in #178), at the
 * bottom of the catch and session layouts, just before WordPress's comments, and the angler can
 * place it in their theme's post layout too. The page holds no count: its script loads the counts
 * after the page (from the likes route), so a page cache never freezes them, and shows the button
 * once it has them. The button is a chip in the Like block's card style.
 */
final class Like_Block_Test extends Journal_Test_Case {

	use Chip_Reading;

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
	}

	public function test_a_catchs_page_has_a_like_button_just_before_its_comments_which_its_script_shows(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		wp_dequeue_script( Assets::LIKE );

		$page = $this->page_as_visitor( $catch_id );

		$section = $this->section( 'like', $page );
		$this->assertMatchesRegularExpression( '#^<div[^>]* hidden[ >]#', $section, 'The button should wait for its count.' );
		$this->assertStringContainsString( 'data-record-id="' . $catch_id . '"', $section );
		$this->assertStringContainsString( 'data-likes-route="' . rest_url( 'creel/v1/likes' ) . '"', $section );
		$this->assertSame( 'false', $this->like_button( $section )['pressed'] );
		$this->assertMatchesRegularExpression( '#wp-block-creel-like\b.*?</div>\s*<div[^>]*class="[^"]*wp-block-comments\b#s', $page, 'The Like section should come just before the comments.' );
		$this->assertTrue( wp_script_is( Assets::LIKE, 'enqueued' ), 'The page should load the script that shows the count.' );
	}

	public function test_the_button_holds_the_heart_and_the_count_and_screen_readers_hear_like(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$button = $this->like_button( $this->section( 'like', $this->page_as_visitor( $catch_id ) ) );

		$this->assertSame( 'heart', $button['icon'], 'The heart is creel\'s icon.' );
		$this->assertSame( 'Like', $button['reads'], 'Screen readers hear Like, then the count the script fills in.' );
		$this->assertSame( '', $button['shows'], 'The word Like is for screen readers only.' );
		$this->assertSame( 'false', $button['pressed'] );
		$this->assertFalse( $button['liked'], 'Not liked until the script finds this browser liked it.' );
	}

	public function test_the_page_holds_the_words_for_too_many_likes_and_an_empty_place_beside_the_button_to_say_them(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$section = $this->section( 'like', $this->page_as_visitor( $catch_id ) );

		$this->assertStringContainsString( 'data-too-many-likes="Too many likes from here. Try again in a minute."', $section, 'The script should have the words even when something before the site refuses with none.' );
		$this->assertMatchesRegularExpression( '#</button>\s*<span class="creel-like-refusal" role="status"></span>\s*</div>$#', $section, 'Screen readers should hear a refusal said beside the button, nothing until then.' );
	}

	public function test_a_sessions_page_has_a_like_button_just_before_its_comments(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );

		$page = $this->page_as_visitor( $session_id );

		$this->assertStringContainsString( 'data-record-id="' . $session_id . '"', $this->section( 'like', $page ) );
		$this->assertMatchesRegularExpression( '#wp-block-creel-like\b.*?</div>\s*<div[^>]*class="[^"]*wp-block-comments\b#s', $page );
	}

	public function test_placed_in_a_post_it_likes_the_post(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Spring recap.</p><!-- /wp:paragraph --><!-- wp:creel/like /-->' ) );

		$this->assertStringContainsString( 'data-record-id="' . $post_id . '"', $this->section( 'like', $this->page_as_visitor( $post_id ) ) );
	}

	public function test_it_prints_nothing_for_what_takes_no_likes_nor_in_feeds(): void {
		$like = '<!-- wp:creel/like /-->';
		$this->assertStringNotContainsString( 'wp-block-creel-like', $this->page_holding( $like ), 'A page takes no likes.' );

		$draft = Catches::create(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);
		$this->assertStringNotContainsString( 'wp-block-creel-like', $this->request_page( get_permalink( $draft ) )['html'], 'The owner\'s preview of a draft takes none.' );

		self::factory()->post->create(
			array(
				'post_title'   => 'Liked recap',
				'post_content' => '<!-- wp:paragraph --><p>Spring recap.</p><!-- /wp:paragraph -->' . $like,
			)
		);
		$feed = $this->request_feed( home_url( '/feed/' ) );
		$this->assertStringContainsString( 'Spring recap.', $feed, 'The check has to reach the post.' );
		$this->assertStringNotContainsString( 'creel-like', $feed, 'A feed reader runs no script.' );
	}

	public function test_the_like_block_offers_tint_outline_and_accent_with_tint_the_default(): void {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'creel/like' );

		$this->assertSame(
			array(
				'tint'    => 'Tint',
				'outline' => 'Outline',
				'accent'  => 'Accent',
			),
			array_column( $styles, 'label', 'name' )
		);
		$this->assertSame( array( 'tint' ), array_keys( wp_list_filter( array_column( $styles, null, 'name' ), array( 'is_default' => true ) ) ), 'Tint should be the default.' );
	}

	public function test_the_button_takes_the_card_style_picked_on_the_block(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->customise_catch_layout( '<!-- wp:creel/like /-->' );
		$this->assertSame( '', $this->like_button( $this->section( 'like', $this->page_as_visitor( $catch_id ) ) )['within'], 'Tint, the default, needs no class.' );

		foreach ( array( 'tint', 'outline', 'accent' ) as $style ) {
			$this->customise_catch_layout( '<!-- wp:creel/like {"className":"is-style-' . $style . '"} /-->' );

			$this->assertSame( $style, $this->like_button( $this->section( 'like', $this->page_as_visitor( $catch_id ) ) )['within'], "In the {$style} style." );
		}
	}

	public function test_the_like_block_alone_loads_the_cards_look(): void {
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
			)
		);

		$this->customise_catch_layout( '<!-- wp:creel/like /-->' );

		$this->assertMatchesRegularExpression( '#id=[\'"]creel-look-(?:inline-)?css[\'"]#', $this->page_as_visitor( $catch_id ) );
	}

	public function test_an_editors_preview_shows_the_button_in_its_card_style(): void {
		$preview = $this->preview_block( 'creel/like', array( 'className' => 'is-style-accent' ) );

		$button = $this->like_button( $preview );
		$this->assertSame( 'heart', $button['icon'] );
		$this->assertSame( 'Like 0', $button['reads'] );
		$this->assertSame( 'accent', $button['within'] );
		$this->assertStringNotContainsString( ' hidden>', $preview );
	}

	/**
	 * The Like section's button, as it's drawn: one chip (see Chip_Reading::read_chip()), a button
	 * that says whether it's pressed, holding creel's heart, then its words: Like, for screen
	 * readers only, and the count, with no ♥ character.
	 *
	 * @param string $html The section, or a page holding it.
	 * @return array{icon: string, reads: string, shows: string, pressed: string, liked: bool, within: string}
	 *         Its icon's name, what screen readers hear, what it shows, its aria-pressed, whether
	 *         it's drawn liked, and the card style of the nearest box with one, or '' for none.
	 */
	private function like_button( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$buttons = ( new DOMXPath( $document ) )->query( '//*[' . $this->has_class( 'wp-block-creel-like' ) . ']//button' );
		$this->assertSame( 1, $buttons->length, 'The section should hold one button.' );
		$button = $buttons->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $button );
		$this->assertSame( 'button', $button->getAttribute( 'type' ) );
		$chip = $this->read_chip( $button );

		$parts = $this->find( $button, './*' );
		$this->assertCount( 3, $parts, 'The button should hold the heart, Like and the count.' );
		list( , $label, $count ) = $parts;
		$this->assertContains( 'screen-reader-text', $this->classes( $label ), 'Like is for screen readers only.' );
		$this->assertContains( 'creel-like-count', $this->classes( $count ) );
		$this->assertStringNotContainsString( '♥', $chip['reads'], 'The heart is an icon, not a character.' );

		return array(
			'icon'    => $chip['icon'],
			'reads'   => $chip['reads'],
			'shows'   => $chip['shows'],
			'pressed' => $button->getAttribute( 'aria-pressed' ),
			'liked'   => in_array( 'is-liked', $this->classes( $button ), true ),
			'within'  => $chip['within'],
		);
	}
}
