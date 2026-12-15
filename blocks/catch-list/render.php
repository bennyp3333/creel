<?php
/**
 * Renders the Catch list block: catches as Photo cards or List rows, each linking to its page.
 *
 * Its source says which catches: featured ones, a fishing session's, a species', a location's,
 * chosen ones, in the order picked, or all. A session, species or location left unset is the one
 * whose page the block is on, as in creel's layouts. It also sets how many and in which order: one
 * catch in Photo cards is one large card, as the block menu's Catch shows it.
 *
 * Every catch with its filters shown is the Catches page (see Catches_Page and Catch_Filters_Html): visitors filter and
 * sort the catches through the page's address, and how many is how many a page shows before Load
 * more.
 *
 * Visitors only ever see published catches, as Public_View gives them. A chosen catch that isn't
 * published, or was deleted, is left out, and a list with nothing left prints nothing. In an
 * editor's preview, a chosen catch that isn't published shows, saying visitors won't see it, and
 * a list with nothing to show says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_source = (string) ( $attributes['source'] ?? 'featured' );
$creel_count  = max( 0, (int) ( $attributes['count'] ?? 0 ) );
$creel_newest = 'oldest' !== ( $attributes['order'] ?? 'newest' );

// The session, species or location whose catches are shown: the one the block names, or else the
// one whose page it's on. The post the block is drawn for is a session only on a session's page.
$creel_named = (int) match ( $creel_source ) {
	'session'  => $attributes['sessionId'] ?? 0,
	'species'  => $attributes['speciesId'] ?? 0,
	'location' => $attributes['locationId'] ?? 0,
	default    => 0,
};
$creel_record_id = $creel_named;
if ( ! $creel_record_id ) {
	$creel_record_id = match ( $creel_source ) {
		'session'  => (int) ( $block->context['postId'] ?? 0 ),
		'species'  => is_tax( Creel\Species::TAXONOMY ) ? get_queried_object_id() : 0,
		'location' => is_tax( Creel\Locations::TAXONOMY ) ? get_queried_object_id() : 0,
		default    => 0,
	};
}

$creel_filtered = 'all' === $creel_source && ! empty( $attributes['showFilters'] );
$creel_found    = $creel_filtered ? Creel\Public_View::filtered_catches( Creel\Catches_Page::filters_of_request(), $creel_count ) : null;
// A journal with no published catch has nothing to filter, and shows what an empty list does.
if ( $creel_found && $creel_found->years ) {
	wp_enqueue_script( Creel\Assets::CATCH_FILTERS );
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => 'has-filters' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<?php echo Creel\Catch_Filters_Html::html( $creel_found, (string) ( $attributes['display'] ?? 'cards' ), (string) ( $attributes['cardShape'] ?? '3:4' ), Creel\Catches_Page::base_address(), Creel\Catches_Page::map_address() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Catch_Filters_Html escapes it. ?>
	</div>
	<?php
	return;
}

$creel_catches = match ( $creel_source ) {
	'featured' => Creel\Public_View::featured_catches( $creel_newest, $creel_count ),
	'session'  => Creel\Public_View::catches_of_session( $creel_record_id, $creel_newest, $creel_count ),
	'species'  => Creel\Public_View::catches_of_species( $creel_record_id, $creel_newest, $creel_count ),
	'location' => Creel\Public_View::catches_at_location( $creel_record_id, $creel_newest, $creel_count ),
	'all'      => Creel\Public_View::all_catches( $creel_newest, $creel_count ),
	'chosen'   => array_slice(
		array_values(
			array_filter(
				array_map(
					static fn( mixed $catch_id ): ?Creel\Public_Catch => Creel\Public_View::listed_catch( (int) $catch_id ) ?? Creel\Public_View::unpublished_catch( (int) $catch_id ),
					(array) ( $attributes['catchIds'] ?? array() )
				)
			)
		),
		0,
		$creel_count > 0 ? $creel_count : null
	),
	default    => array(),
};

if ( ! $creel_catches ) {
	if ( Creel\Blocks::is_editor_preview() ) {
		$creel_hint = match ( true ) {
			// A session, species or location chosen that visitors see no catches of.
			'session' === $creel_source && $creel_named  => __( 'Visitors see no catches here: the fishing session chosen isn\'t published, or none of its catches are.', 'creel' ),
			'species' === $creel_source && $creel_named  => __( 'Visitors see no catches here: no catch of the species chosen is published yet.', 'creel' ),
			'location' === $creel_source && $creel_named => __( 'Visitors see no catches here: the location chosen is Hidden, or none of its published catches show where they were made.', 'creel' ),
			// What goes there, such as in the Site Editor's layouts.
			'featured' === $creel_source => __( 'Your featured catches show here. Feature a catch with the Featured tick on its edit screen, or with Feature in wp-admin\'s list of catches.', 'creel' ),
			'session' === $creel_source  => __( 'The catches of a fishing session show here: the session chosen in this block\'s settings, or on a session\'s page, that session.', 'creel' ),
			'species' === $creel_source  => __( 'The catches of a species show here: the species chosen in this block\'s settings, or on a species\' page, that species.', 'creel' ),
			'location' === $creel_source => __( 'The catches made at a location show here: the location chosen in this block\'s settings, or on a location\'s page, that location. Catches that hide where they were made aren\'t listed.', 'creel' ),
			$creel_filtered              => __( 'Every published catch shows here, which visitors filter by species, location and year, sort, and page through with Load more.', 'creel' ),
			'all' === $creel_source      => __( 'Every published catch shows here, newest or oldest first.', 'creel' ),
			1 === $creel_count           => __( 'The catch you choose shows here. Search for it in this block\'s settings.', 'creel' ),
			default                      => __( 'The catches you choose show here. Search for them in this block\'s settings.', 'creel' ),
		};
		?>
		<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p><?php echo esc_html( $creel_hint ); ?></p>
		</div>
		<?php
	}
	return;
}

$creel_html = 'list' === ( $attributes['display'] ?? 'cards' )
	? Creel\Catch_List_Html::rows( $creel_catches )
	: Creel\Catch_List_Html::cards( $creel_catches, (string) ( $attributes['cardShape'] ?? '3:4' ), 1 === $creel_count );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo $creel_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Catch_List_Html escapes it. ?>
</div>
