<?php
/**
 * Tests for the Catches and Map pages' links to each other, as chips.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Position;
use Creel\Starting_Content;

/**
 * "See these on the map" on the Catches page and "List them" in the Map page's filters are chips
 * (decided in #182), each at the end of the line with its count, wrapping under it when there's no
 * room. The Catches page's holds creel's pin and takes the card style picked on its Catch list
 * (blocks/look.css draws each style); the Map page's holds creel's fish and is always Tint, as the
 * Map block has no card style. Neither has an arrow, and neither has an ×, so "See these on the
 * map" stays apart from the active filters' chips above it.
 *
 * The position is made up, out at sea.
 */
final class Catch_Filters_Chips_Test extends Journal_Test_Case {

	use Chip_Reading;

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
		$this->set_privacy( array( 'default_level' => 'approximate' ) );
		$this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => '2026-06-14',
				'position'   => new Position( 45.0012345, -125.0012345 ),
			)
		);
	}

	public function test_see_these_on_the_map_is_a_chip_with_the_pin_at_the_end_of_the_count_line(): void {
		$this->assertSame(
			array(
				'count' => '1 catch',
				'chip'  => array(
					'icon'   => 'pin',
					'shows'  => 'See these on the map',
					'reads'  => 'See these on the map',
					'href'   => get_permalink( Starting_Content::map_page() ) . '?species=walleye',
					'within' => 'tint',
				),
			),
			$this->count_line( $this->catches_page( 'is-style-tint', 'species=walleye&sort=oldest' ) )
		);
	}

	public function test_see_these_on_the_map_takes_the_card_style_picked_on_the_catch_list(): void {
		foreach ( array( 'outline', 'accent', 'tint' ) as $style ) {
			$this->assertSame( $style, $this->count_line( $this->catches_page( "is-style-{$style}" ) )['chip']['within'], "In the {$style} style." );
		}
	}

	public function test_list_them_is_a_chip_with_the_fish_at_the_end_of_the_maps_count_line_always_in_tint(): void {
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( Starting_Content::map_page() ) . '?species=walleye' );
		$this->assertSame( 200, $page['status'] );

		$this->assertSame(
			array(
				'count' => '1 catch on the map',
				'chip'  => array(
					'icon'   => 'fish',
					'shows'  => 'List them',
					'reads'  => 'List them',
					'href'   => get_permalink( Starting_Content::catches_page() ) . '?species=walleye',
					// The Map block has no card style: no class picks one, so the chip is drawn in Tint.
					'within' => '',
				),
			),
			$this->count_line( $page['html'] )
		);
		$this->assertMatchesRegularExpression( '#id=[\'"]creel-look-(?:inline-)?css[\'"]#', $page['html'], 'The page loads creel\'s look, so the fish is drawn in the icon style.' );
	}

	/**
	 * The Catches page as a visitor gets it, its Catch list in a card style.
	 *
	 * @param string $class_name The Catch list's className, such as is-style-outline.
	 * @param string $query      What follows the ? in its address, if anything.
	 * @return string The page's HTML.
	 */
	private function catches_page( string $class_name, string $query = '' ): string {
		$catches_page = Starting_Content::catches_page();
		wp_update_post(
			array(
				'ID'           => $catches_page,
				'post_content' => '<!-- wp:creel/catch-list ' . wp_json_encode(
					array(
						'source'      => 'all',
						'showFilters' => true,
						'className'   => $class_name,
					)
				) . ' /-->',
			)
		);

		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $catches_page ) . ( '' !== $query ? '?' . $query : '' ) );
		$this->assertSame( 200, $page['status'] );

		return $page['html'];
	}

	/**
	 * The line with a filtered list's count: the count, then its chip at the end (see
	 * Chip_Reading::read_chip()), with no ×.
	 *
	 * @param string $html The page.
	 * @return array{count: string, chip: array{icon: string, shows: string, reads: string, href: string, within: string}}
	 */
	private function count_line( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$lines = ( new DOMXPath( $document ) )->query( '//p[' . $this->has_class( 'creel-catch-total' ) . ']' );
		$this->assertSame( 1, $lines->length, 'The page should have one count line.' );
		$line = $lines->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $line );

		$parts = $this->find( $line, './*' );
		$this->assertCount( 2, $parts, 'The line should hold the count, then the chip.' );
		list( $count, $chip ) = $parts;
		$this->assertContains( 'creel-catch-total-count', $this->classes( $count ) );
		$this->assertNotContains( 'creel-catch-chip', $this->classes( $chip ), 'It isn\'t one of the active filters\' chips.' );
		$this->assertStringNotContainsString( '×', $this->text_of( $chip ), 'It has no ×.' );

		return array(
			'count' => $this->text_of( $count ),
			'chip'  => $this->read_chip( $chip ),
		);
	}
}
