<?php
/**
 * Renders the Catch list block: catches as Photo cards or List rows, each linking to its page.
 *
 * Its source says which catches (see Catch_Source): featured ones, a fishing session's, a
 * species', a location's, chosen ones, in the order picked, or all. It also sets how many and in
 * which order: newest, oldest or biggest first, as the Catches page sorts them. One catch in
 * Photo cards is one large card, as the block menu's Catch shows it. Photo cards sit in
 * up to the block's number of columns, and on a session's page each shows the time caught. List
 * rows sit in one card in the card style picked on the block (see Look), which takes the colour,
 * border and padding set on the block; with Photo cards, the block keeps them.
 *
 * Every catch with its filters shown is the Catches page (see Catches_Page and Catch_Filters_Html): visitors filter and
 * sort the catches through the page's address, and how many is how many a page shows before Load
 * more. The filters and Load more are in the card style picked on the block, whichever display.
 *
 * Visitors only ever see published catches, as Public_View gives them. A chosen catch that isn't
 * published, or was deleted, is left out, and a list with nothing left prints nothing. In an
 * editor's preview, a chosen catch that isn't published shows, with a "Not published" chip on its
 * card or a row saying visitors won't see it, and a list with nothing to show says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_from   = Creel\Catch_Source::of( $attributes, $block, 'featured' );
$creel_source = $creel_from->source;
$creel_named  = $creel_from->named;
$creel_count  = max( 0, (int) ( $attributes['count'] ?? 0 ) );
$creel_order  = (string) ( $attributes['order'] ?? 'newest' );

$creel_filtered = 'all' === $creel_source && ! empty( $attributes['showFilters'] );
$creel_found    = $creel_filtered ? Creel\Public_View::filtered_catches( Creel\Catches_Page::filters_of_request(), $creel_count ) : null;
// A journal with no published catch has nothing to filter, and shows what an empty list does.
if ( $creel_found && $creel_found->years ) {
	wp_enqueue_script( Creel\Assets::CATCH_FILTERS );
	?>
	<div <?php echo get_block_wrapper_attributes( Creel\Catch_List_Html::wrapper_attributes( $attributes, 'has-filters' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<?php echo Creel\Catch_Filters_Html::html( $creel_found, $attributes, Creel\Catches_Page::base_address(), Creel\Journal_Pages::address( Creel\Journal_Pages::MAP ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Catch_Filters_Html escapes it. ?>
	</div>
	<?php
	return;
}

$creel_catches = $creel_from->catches( $creel_order, $creel_count );

if ( ! $creel_catches ) {
	if ( Creel\Output_Context::is_editor_preview() ) {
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
			$creel_filtered              => __( 'Every published catch shows here, which visitors filter by species, location, year, month, sun stage and moon phase, sort, and page through with Load more.', 'creel' ),
			'all' === $creel_source      => __( 'Every published catch shows here, newest, oldest or biggest first.', 'creel' ),
			1 === $creel_count           => __( 'The catch you choose shows here. Search for it in this block\'s settings.', 'creel' ),
			default                      => __( 'The catches you choose show here. Search for them in this block\'s settings.', 'creel' ),
		};
		?>
		<?php // With no rows to take them, the block takes its colour, border and padding. ?>
		<div <?php echo get_block_wrapper_attributes( Creel\Look::card_settings( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p><?php echo esc_html( $creel_hint ); ?></p>
		</div>
		<?php
	}
	return;
}

// On a session's page, the date is the page's: its cards show the time each catch was caught.
$creel_on_its_page = 'session' === $creel_source && (int) ( $block->context['postId'] ?? 0 ) === $creel_from->record_id;

?>
<div <?php echo get_block_wrapper_attributes( Creel\Catch_List_Html::wrapper_attributes( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo Creel\Catch_List_Html::html( $creel_catches, $attributes, single: 1 === $creel_count, time_caught: $creel_on_its_page ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Catch_List_Html escapes it. ?>
</div>
