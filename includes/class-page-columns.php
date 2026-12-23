<?php
/**
 * Page_Columns class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A page layout's two columns (decided in #184): WordPress's own Columns block with creel's class,
 * in creel's catch and session layouts, so the angler can drag blocks between them, change the
 * split or the gap, or take them out in the Site Editor.
 *
 * On a computer the two sit side by side, the shorter staying in view as the page scrolls (its
 * script, Assets::PAGE_COLUMNS, sets how far from the window's top it holds). Below 1024 px they
 * fold into one column, in the order the page's blocks have always had rather than the left column
 * then the right. So each block carries its place in that one column, written as the page is drawn:
 * creel's blocks their place in today's order, any other block the place after the block above it
 * in its column. A page with a column that has nothing to show is marked to stay in one column.
 * The style (src/page-columns.css) does the rest.
 */
final class Page_Columns {

	/**
	 * The class that makes a Columns block creel's page columns. In saved layouts, so never renamed.
	 */
	public const CLASS_NAME = 'creel-page-columns';

	/**
	 * The class marking page columns that stay one column, as one of them has nothing to show; and
	 * a Stats block's, with a side that has nothing to show.
	 */
	public const ONE_COLUMN = 'creel-one-column';

	/**
	 * Each kind of page's blocks in today's order, the order they take in one column.
	 */
	private const ORDER = array(
		Catches::POST_TYPE  => array(
			'core/post-title',
			'creel/catch-facts',
			'creel/notes',
			'creel/photos-and-videos',
			'creel/conditions',
			'creel/map',
			'creel/gear-used',
			'creel/fishing-session',
		),
		Sessions::POST_TYPE => array(
			'core/post-title',
			'creel/session-details',
			'creel/notes',
			'creel/map',
			'creel/catch-list',
			'creel/conditions',
		),
	);

	/**
	 * How far apart the places of creel's blocks are, leaving room for blocks the angler adds.
	 */
	private const STEP = 100;

	/**
	 * The attribute that numbers page columns' drawing. Added as the page is drawn, never saved.
	 */
	private const DRAWING = 'creelPageColumnsDrawing';

	/**
	 * The attribute that gives a block in page columns their drawing, its column and its place in
	 * one column. Added as the page is drawn, never saved.
	 */
	private const PLACE = 'creelOneColumnPlace';

	/**
	 * The page columns drawn so far: for each drawing, whether each of its columns drew anything.
	 *
	 * @var array<int, array<int, bool>>
	 */
	private static array $drawn = array();

	/**
	 * The number of page columns drawn so far.
	 *
	 * @var int
	 */
	private static int $drawings = 0;

	/**
	 * Numbers page columns about to be drawn, and gives each block in them its column and its place
	 * in one column. Hooked to render_block_data.
	 *
	 * @param array<string, mixed> $parsed_block The block about to be drawn.
	 * @return array<string, mixed>
	 */
	public static function place_blocks( array $parsed_block ): array {
		if ( 'core/columns' !== ( $parsed_block['blockName'] ?? null )
			|| ! in_array( self::CLASS_NAME, preg_split( '/\s+/', (string) ( $parsed_block['attrs']['className'] ?? '' ) ), true )
		) {
			return $parsed_block;
		}

		$drawing                                = ++self::$drawings;
		$parsed_block['attrs'][ self::DRAWING ] = $drawing;
		self::$drawn[ $drawing ]                = array();
		$order                                  = self::ORDER[ (string) get_post_type() ] ?? array();
		$last                                   = 0;
		foreach ( $parsed_block['innerBlocks'] as $column => $column_block ) {
			self::$drawn[ $drawing ][ $column ] = false;
			$places                             = self::places( array_column( $column_block['innerBlocks'], 'blockName' ), $order, $last );
			foreach ( $places as $index => $place ) {
				$parsed_block['innerBlocks'][ $column ]['innerBlocks'][ $index ]['attrs'][ self::PLACE ] = array(
					'drawing' => $drawing,
					'column'  => $column,
					'place'   => $place,
				);
			}
			$last = max( array( $last, ...$places ) );
		}

		return $parsed_block;
	}

	/**
	 * The places in one column of a column's blocks. creel's take their place in today's order. Any
	 * other comes just after the block above it, or, at the column's top, just before the block
	 * below it; in a column with none of creel's, the blocks come after the column before.
	 *
	 * @param array<int, string|null> $names The column's blocks' names.
	 * @param string[]                $order The page's blocks in today's order.
	 * @param int                     $after The last place in the columns before, or 0.
	 * @return int[]
	 */
	private static function places( array $names, array $order, int $after ): array {
		$places = array();
		foreach ( $names as $index => $name ) {
			$rank             = array_search( $name, $order, true );
			$places[ $index ] = false !== $rank ? ( $rank + 1 ) * self::STEP : null;
		}

		$known = array_filter( $places, 'is_int' );
		if ( ! $known ) {
			return array_map( fn( int $index ): int => $after + $index + 1, array_keys( $names ) );
		}
		$first = array_key_first( $known );
		foreach ( $places as $index => $place ) {
			if ( null === $place ) {
				$places[ $index ] = $index < $first ? $known[ $first ] - ( $first - $index ) : $places[ $index - 1 ] + 1;
			}
		}

		return $places;
	}

	/**
	 * Writes a block's place in one column on it, and notes that its column drew something. Hooked
	 * to render_block.
	 *
	 * @param string               $content The block's HTML.
	 * @param array<string, mixed> $block   The block.
	 */
	public static function mark_place( string $content, array $block ): string {
		$place = $block['attrs'][ self::PLACE ] ?? null;
		if ( ! is_array( $place ) || '' === trim( $content ) ) {
			return $content;
		}

		self::$drawn[ $place['drawing'] ][ $place['column'] ] = true;

		$html = new \WP_HTML_Tag_Processor( $content );
		if ( ! $html->next_tag() ) {
			return $content;
		}
		$html->set_attribute( 'style', '--creel-place:' . $place['place'] . ';' . (string) $html->get_attribute( 'style' ) );

		return $html->get_updated_html();
	}

	/**
	 * Marks page columns one column when a column drew nothing, and brings their style, and in two
	 * columns their script. Hooked to render_block_core/columns.
	 *
	 * @param string               $content The Columns block's HTML.
	 * @param array<string, mixed> $block   The block.
	 */
	public static function mark_one_column( string $content, array $block ): string {
		$drawing = $block['attrs'][ self::DRAWING ] ?? null;
		if ( ! is_int( $drawing ) || ! isset( self::$drawn[ $drawing ] ) ) {
			return $content;
		}

		$one_column = in_array( false, self::$drawn[ $drawing ], true );
		unset( self::$drawn[ $drawing ] );

		wp_enqueue_style( Assets::PAGE_COLUMNS );
		if ( ! $one_column ) {
			wp_enqueue_script( Assets::PAGE_COLUMNS );
			return $content;
		}

		$html = new \WP_HTML_Tag_Processor( $content );
		if ( $html->next_tag() ) {
			$html->add_class( self::ONE_COLUMN );
		}

		return $html->get_updated_html();
	}
}
