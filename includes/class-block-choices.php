<?php
/**
 * Block_Choices class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The records creel's blocks choose by ID, as saved in a post's content: a Catch list's or Map's
 * chosen catches, session, species or location, a Session list's chosen sessions, and a Gear
 * card's items and the parts swapped into them.
 */
final class Block_Choices {

	/**
	 * A creel block that chooses records, with its settings, as WordPress saves it: a comment
	 * delimiter, matched as WordPress's block parser matches one.
	 */
	private const BLOCK = '#<!--\s+wp:creel/(?<name>catch-list|map|session-list|gear-card)\s+(?<attrs>\{(?:(?:[^}]+|\}+(?=\})|(?!\}\s+/?-->).)*+)?\})\s+(?<void>/)?-->#s';

	/**
	 * Some content with the records its blocks chose on the old site chosen by their IDs here. A
	 * record that didn't come across is no longer chosen. Everything else is left as it was.
	 *
	 * @param string       $content The content, as the import wrote it.
	 * @param Imported_Ids $ids     Where the import put the old site's records.
	 * @return string The content.
	 */
	public static function after_import( string $content, Imported_Ids $ids ): string {
		return (string) preg_replace_callback(
			self::BLOCK,
			static function ( array $block ) use ( $ids ): string {
				$settings = json_decode( $block['attrs'], true );
				if ( ! is_array( $settings ) ) {
					return $block[0];
				}
				$moved = self::settings_here( $block['name'], $settings, $ids );
				if ( $moved === $settings ) {
					return $block[0];
				}

				return '<!-- wp:creel/' . $block['name'] . ' ' . serialize_block_attributes( $moved ) . ' ' . $block['void'] . '-->';
			},
			$content
		);
	}

	/**
	 * A block's settings with its chosen records' IDs here.
	 *
	 * @param string               $name     The block's name, without creel/.
	 * @param array<string, mixed> $settings Its settings.
	 * @param Imported_Ids         $ids      Where the import put the old site's records.
	 * @return array<string, mixed>
	 */
	private static function settings_here( string $name, array $settings, Imported_Ids $ids ): array {
		foreach ( array( 'catchIds', 'sessionIds' ) as $list ) {
			if ( isset( $settings[ $list ] ) && is_array( $settings[ $list ] ) ) {
				$settings[ $list ] = $ids->posts( array_map( 'intval', $settings[ $list ] ) );
			}
		}
		if ( isset( $settings['sessionId'] ) ) {
			$settings['sessionId'] = $ids->post( (int) $settings['sessionId'] );
		}
		foreach ( array( 'speciesId', 'locationId' ) as $term ) {
			if ( isset( $settings[ $term ] ) ) {
				$settings[ $term ] = $ids->term( (int) $settings[ $term ] );
			}
		}
		if ( 'gear-card' === $name && isset( $settings['items'] ) && is_array( $settings['items'] ) ) {
			$settings['items'] = self::moved_gear( $settings['items'], $ids );
		}

		return $settings;
	}

	/**
	 * A Gear card's items with their IDs here, and those of the parts swapped into them. An item
	 * that didn't come across is left out, and a part that didn't is no longer swapped in.
	 *
	 * @param array<int, mixed> $items The card's items, as saved.
	 * @param Imported_Ids      $ids   Where the import put the old site's records.
	 * @return array<int, mixed>
	 */
	private static function moved_gear( array $items, Imported_Ids $ids ): array {
		$moved = array();
		foreach ( $items as $item ) {
			$item_id = is_array( $item ) ? $ids->post( (int) ( $item['id'] ?? 0 ) ) : 0;
			if ( ! $item_id ) {
				continue;
			}
			$item['id'] = $item_id;
			if ( isset( $item['parts'] ) && is_array( $item['parts'] ) ) {
				$item['parts'] = array_filter( array_map( static fn( mixed $part_id ): int => $ids->post( (int) $part_id ), $item['parts'] ) );
				if ( ! $item['parts'] ) {
					unset( $item['parts'] );
				}
			}
			$moved[] = $item;
		}

		return $moved;
	}
}
