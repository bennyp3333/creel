<?php
/**
 * Page_Columns_Reading: reading a page layout's two columns.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * What a page columns test reads on a catch's or fishing session's page (see Page_Columns): the
 * blocks in each of the two columns and under them, and the order their places give them in one
 * column; and a post linking to the page, for its Posts. For tests on Journal_Test_Case.
 */
trait Page_Columns_Reading {

	/**
	 * The page's two columns, as creel's layouts draw them: the Columns block's classes, the blocks
	 * in each column, the blocks under them in the page's main part, and each block's place in one
	 * column (each named as its wp-block- class is, without creel-).
	 *
	 * @param string $html The page.
	 * @return array{classes: string[], left: string[], right: string[], under: string[], places: array<int, array{string, int|null}>}
	 */
	protected function columns_of( string $html ): array {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$main    = $document->getElementsByTagName( 'main' )->item( 0 );
		$columns = $this->find( $main, './/*[' . $this->has_class( 'creel-page-columns' ) . ']' );
		$this->assertCount( 1, $columns, 'The page should have creel\'s two columns.' );
		$sides = $this->find( $columns[0], './*[' . $this->has_class( 'wp-block-column' ) . ']' );
		$this->assertCount( 2, $sides, 'The columns should be two.' );

		$names  = fn( array $blocks ): array => array_map( array( $this, 'block_name' ), $blocks );
		$under  = $this->find( $columns[0], 'following-sibling::*' );
		$places = array();
		foreach ( array( ...$this->find( $sides[0], './*' ), ...$this->find( $sides[1], './*' ) ) as $block ) {
			$places[] = array( $this->block_name( $block ), preg_match( '/--creel-place:\s*(\d+)/', $block->getAttribute( 'style' ), $place ) ? (int) $place[1] : null );
		}

		return array(
			'classes' => $this->classes( $columns[0] ),
			'left'    => $names( $this->find( $sides[0], './*' ) ),
			'right'   => $names( $this->find( $sides[1], './*' ) ),
			'under'   => $names( $under ),
			'places'  => $places,
		);
	}

	/**
	 * Publishes a post linking to a record, so the record's page lists it under Posts.
	 *
	 * @param int $record_id The record.
	 */
	protected function post_linking_to( int $record_id ): void {
		$post = $this->rest(
			'POST',
			'/wp/v2/posts',
			array(
				'title'   => 'Walleye season',
				'content' => '<!-- wp:paragraph --><p>The <a href="' . esc_url( get_permalink( $record_id ) ) . '">first morning</a>.</p><!-- /wp:paragraph -->',
				'status'  => 'publish',
			)
		);
		$this->assertSame( 201, $post->get_status(), $this->refusal( $post ) );
	}

	/**
	 * The blocks of the columns in the order their places give them in one column: as a flexbox
	 * orders its items, by place, then as they come.
	 *
	 * @param array<int, array{string, int|null}> $places Each block's name and place, in the order the columns hold them.
	 * @return string[]
	 */
	protected function in_one_column( array $places ): array {
		foreach ( $places as list( $name, $place ) ) {
			$this->assertNotNull( $place, "{$name} should have its place in one column." );
		}
		usort( $places, fn( array $one, array $other ): int => $one[1] <=> $other[1] );

		return array_column( $places, 0 );
	}

	/**
	 * A layout's two columns in the Site Editor, as creel brings them: its main part's Columns
	 * block.
	 *
	 * @param string $slug The layout's slug, such as single-creel_catch.
	 * @return array<string, mixed> The Columns block, parsed.
	 */
	protected function columns_in_site_editor( string $slug ): array {
		$user = get_current_user_id();
		$this->sign_in_as( 'administrator' );
		$layout = current( wp_list_filter( $this->rest( 'GET', '/wp/v2/templates' )->get_data(), array( 'slug' => $slug ) ) );
		wp_set_current_user( $user );
		$this->assertNotFalse( $layout, "The Site Editor should list the {$slug} layout." );

		$main    = current( wp_list_filter( parse_blocks( $layout['content']['raw'] ), array( 'blockName' => 'core/group' ) ) );
		$columns = current( wp_list_filter( $main['innerBlocks'], array( 'blockName' => 'core/columns' ) ) );
		$this->assertNotFalse( $columns, 'The layout\'s main part should hold a Columns block.' );

		return $columns;
	}

	/**
	 * Checks a layout's columns are WordPress's Columns block with creel's class, across the wide
	 * width in even halves 48 px apart.
	 *
	 * @param array<string, mixed> $columns The Columns block, parsed.
	 */
	protected function assert_creels_columns( array $columns ): void {
		$this->assertSame( 'creel-page-columns', $columns['attrs']['className'] );
		$this->assertSame( 'wide', $columns['attrs']['align'] );
		$this->assertSame( array( 'left' => '48px' ), $columns['attrs']['style']['spacing']['blockGap'] );
		$this->assertSame( array( 'core/column', 'core/column' ), array_column( $columns['innerBlocks'], 'blockName' ) );
		// Neither has a width of its own, so they share the width evenly.
		$this->assertSame( array( array(), array() ), array_column( $columns['innerBlocks'], 'attrs' ) );
	}

	/**
	 * A block's name, as its wp-block- class says it, without creel-: catch-facts, post-title.
	 *
	 * @param DOMElement $block The block's element.
	 */
	private function block_name( DOMElement $block ): string {
		foreach ( $this->classes( $block ) as $class_name ) {
			if ( str_starts_with( $class_name, 'wp-block-' ) ) {
				return preg_replace( '/^wp-block-(creel-)?/', '', $class_name );
			}
		}

		return $block->tagName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}
}
