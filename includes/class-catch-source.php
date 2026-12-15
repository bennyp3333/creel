<?php
/**
 * Catch_Source class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Which catches a Catch list or a Map block shows, by its source: featured ones, a fishing
 * session's, a species', a location's, chosen ones, in the order picked, or all. A session,
 * species or location left unset is the one whose page the block is on, as in creel's layouts.
 * The catches come from Public_View, so visitors only ever see published ones.
 */
final class Catch_Source {

	/**
	 * Holds a block's source.
	 *
	 * @param string $source    featured, session, species, location, chosen or all.
	 * @param int    $named     The session, species or location the block names, or 0 for none.
	 * @param int    $record_id The session, species or location whose catches are shown: the one
	 *                          named, or else the one whose page the block is on, or 0 for none.
	 * @param int[]  $catch_ids The chosen catches, in the order picked.
	 */
	private function __construct(
		public readonly string $source,
		public readonly int $named,
		public readonly int $record_id,
		public readonly array $catch_ids,
	) {}

	/**
	 * A block's source, from its settings and where it's drawn.
	 *
	 * @param array<string, mixed> $attributes The block's settings.
	 * @param \WP_Block            $block      The block being drawn.
	 * @param string               $fallback   The source when its settings name none: the block's default.
	 */
	public static function of( array $attributes, \WP_Block $block, string $fallback ): self {
		$source = (string) ( $attributes['source'] ?? $fallback );
		$named  = (int) match ( $source ) {
			'session'  => $attributes['sessionId'] ?? 0,
			'species'  => $attributes['speciesId'] ?? 0,
			'location' => $attributes['locationId'] ?? 0,
			default    => 0,
		};

		// The post the block is drawn for is a session only on a session's page.
		$record_id = $named ? $named : match ( $source ) {
			'session'  => (int) ( $block->context['postId'] ?? 0 ),
			'species'  => is_tax( Species::TAXONOMY ) ? get_queried_object_id() : 0,
			'location' => is_tax( Locations::TAXONOMY ) ? get_queried_object_id() : 0,
			default    => 0,
		};

		return new self( $source, $named, $record_id, array_map( 'intval', (array) ( $attributes['catchIds'] ?? array() ) ) );
	}

	/**
	 * The Catches page's filters that list the catches the block shows, as a map's popups' "See all
	 * N in the list" open them: the filters of a map of every catch, or a species' or a location's,
	 * as Public_View sees it.
	 *
	 * @param Catch_Filters $every The filters of a block of every catch.
	 * @return Catch_Filters|null The filters, or null for a session's, featured or chosen catches,
	 *                            which no filter lists, or a record the public can't see.
	 */
	public function listing_filters( Catch_Filters $every ): ?Catch_Filters {
		$species  = 'species' === $this->source ? Public_View::species( $this->record_id ) : null;
		$location = 'location' === $this->source ? Public_View::location( $this->record_id ) : null;

		return match ( true ) {
			'all' === $this->source => $every,
			null !== $species       => new Catch_Filters( species: array( $species->slug ) ),
			null !== $location      => new Catch_Filters( locations: array( $location->slug ) ),
			default                 => null,
		};
	}

	/**
	 * The catches the block shows, as Public_View gives them. In an editor's preview, chosen
	 * catches that aren't published are among them (see Public_View::unpublished_catch()).
	 *
	 * @param bool $newest_first Whether the newest come first, or the oldest. Chosen ones keep the order picked.
	 * @param int  $count        How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order.
	 */
	public function catches( bool $newest_first, int $count ): array {
		return match ( $this->source ) {
			'featured' => Public_View::featured_catches( $newest_first, $count ),
			'session'  => Public_View::catches_of_session( $this->record_id, $newest_first, $count ),
			'species'  => Public_View::catches_of_species( $this->record_id, $newest_first, $count ),
			'location' => Public_View::catches_at_location( $this->record_id, $newest_first, $count ),
			'all'      => Public_View::all_catches( $newest_first, $count ),
			'chosen'   => array_slice(
				array_values(
					array_filter(
						array_map(
							static fn( int $catch_id ): ?Public_Catch => Public_View::listed_catch( $catch_id ) ?? Public_View::unpublished_catch( $catch_id ),
							$this->catch_ids
						)
					)
				),
				0,
				$count > 0 ? $count : null
			),
			default    => array(),
		};
	}
}
