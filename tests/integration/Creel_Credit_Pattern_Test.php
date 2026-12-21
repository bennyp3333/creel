<?php
/**
 * Tests for the creel credit pattern.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * The creel credit pattern is a line the angler inserts once into their site's footer, saying
 * their fishing journal is made with creel. creel never adds it by itself.
 */
final class Creel_Credit_Pattern_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
	}

	public function test_the_block_inserters_patterns_tab_offers_it_under_creels_category(): void {
		$pattern = $this->pattern();

		$this->assertSame( 'creel credit', $pattern['title'] );
		$this->assertSame( array( 'creel' ), $pattern['categories'] );
		$this->assertSame( array(), $pattern['block_types'] ?? array(), 'It\'s never offered in place of a whole footer, or as a new page starts.' );
	}

	public function test_it_inserts_one_plain_paragraph_with_creel_linking_to_its_page_on_github(): void {
		$blocks = array_values( array_filter( parse_blocks( $this->pattern()['content'] ), static fn( array $block ): bool => null !== $block['blockName'] ) );

		$this->assertSame( array( 'core/paragraph' ), array_column( $blocks, 'blockName' ) );
		$this->assertSame( array(), $blocks[0]['innerBlocks'] );
		$this->assertSame( '<p>Fishing journal made with <a href="https://github.com/bennyp3333/creel">creel</a></p>', trim( $blocks[0]['innerHTML'] ) );
	}

	/**
	 * The pattern as the block inserter gets it.
	 *
	 * @return array<string, mixed> The pattern.
	 */
	private function pattern(): array {
		$patterns = array_column( $this->rest( 'GET', '/wp/v2/block-patterns/patterns' )->get_data(), null, 'name' );
		$this->assertArrayHasKey( 'creel/creel-credit', $patterns, 'creel should offer the pattern.' );

		return $patterns['creel/creel-credit'];
	}
}
