<?php
/**
 * Renders the Map block: where catches were made, as far as their privacy levels allow.
 *
 * Its source says which catches. "catch" is the catch the block sits on, as in the catch layout. On
 * that catch's own page it shows an exact pin while the catch is Exact, and the cell its position
 * falls in while it's Approximate. Elsewhere, such as in a list of catches, it's only ever the cell.
 * Below Approximate, or with no position, it prints nothing.
 *
 * Every other source makes an overview map (see Catch_Source): every catch (the default), featured
 * ones, a fishing session's, a species', a location's or chosen ones. It shades the cells its
 * catches fall in, never their positions, even for one Exact catch, and prints nothing when none
 * of them shows where it was made. On the Map page (see Journal_Pages), a map of
 * every catch has the Catches page's filters over it, kept in the page's address, and shows them
 * even when they leave no catch on it; it prints nothing only when no catch is published. Popups
 * on a map of every catch, a species' or a location's link to the square's catches on the
 * Catches page (see Catch_Source::listing_filters()).
 *
 * Its look (see Map_Look) is the site's (Settings › creel › Maps) with the block's own choices
 * over it: base map, colours, water, shading, size, starting view, zoom and full-screen buttons,
 * and whether a map of every catch shows its filters, puts them behind a Filters button or has none.
 *
 * The page holds the map's data (see Map_Data) and look, and a script draws the map from them. Without
 * JavaScript, a catch's map still says where in words, and an overview map shows its legend open,
 * where a script puts it behind an (i) button (see Map_Html::legend_box()). A feed or a REST
 * answer, such as WordPress's posts route, gets "See the map →" instead, linking to the post it's
 * in.
 * In the editors it's a still picture instead (see Map_Picture), as Leaflet misbehaves in their
 * frame, of cells only; where there's no record yet, as in the Site Editor's layouts, it pictures
 * every catch and says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

// How the map looks: the site's settings, with the block's own choices over them.
$creel_look = Creel\Map_Look::of( Creel\Settings::maps(), $attributes );

if ( 'catch' !== ( $attributes['source'] ?? 'all' ) ) {
	$creel_from = Creel\Catch_Source::of( $attributes, $block, 'all' );

	if ( Creel\Output_Context::is_editor_preview() ) {
		$creel_data = Creel\Map_Data::of( $creel_from->catches( 'newest', 0 ), '' );
		$creel_note = '';
		// In a layout, such as the Site Editor's species layout, there's no session, species or
		// location yet: the picture shows every catch, and says what each page's map shows.
		$creel_layout = match ( $creel_from->record_id ? '' : $creel_from->source ) {
			'session'  => __( 'On a fishing session\'s page, this map shows that session\'s catches.', 'creel' ),
			'species'  => __( 'On a species\' page, this map shows that species\' catches.', 'creel' ),
			'location' => __( 'On a location\'s page, this map shows the catches made there.', 'creel' ),
			default    => '',
		};
		if ( '' !== $creel_layout ) {
			$creel_data = Creel\Map_Data::every_catch();
			$creel_note = $creel_layout . ' ' . __( 'Here it shows every catch.', 'creel' );
		} elseif ( ! $creel_data ) {
			$creel_note = __( 'Visitors see no map here: none of its catches is published and shows where it was made.', 'creel' );
		}
		?>
		<div <?php echo get_block_wrapper_attributes( array( 'class' => 'is-overview' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<?php echo Creel\Map_Picture::html( $creel_data, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Picture escapes it. ?>
			<?php if ( '' !== $creel_note ) : ?>
				<p class="creel-map-note"><?php echo esc_html( $creel_note ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return;
	}

	$creel_found = 'all' === $creel_from->source && Creel\Map_Look::NO_FILTERS !== $creel_look->filters && Creel\Journal_Pages::is_current( Creel\Journal_Pages::MAP ) ? Creel\Public_View::filtered_catches( Creel\Catches_Page::filters_of_request()->for_map(), 0 ) : null;
	// A journal with no published catch has nothing to filter, and shows what an empty map does.
	$creel_has_filters = $creel_found && $creel_found->years;
	// The Catches page's address listing the map's catches, or none when there's no Catches page.
	$creel_catches         = Creel\Journal_Pages::address( Creel\Journal_Pages::CATCHES );
	$creel_listing_filters = '' !== $creel_catches ? $creel_from->listing_filters( $creel_found ? $creel_found->filters : new Creel\Catch_Filters() ) : null;
	$creel_list            = $creel_listing_filters?->address( $creel_catches ) ?? '';
	$creel_data            = Creel\Map_Data::of( $creel_found ? $creel_found->catches : $creel_from->catches( 'newest', 0 ), $creel_list );
	if ( $creel_has_filters && ! $creel_data ) {
		$creel_data = Creel\Map_Data::none( $creel_list );
	}

	if ( ! $creel_data ) {
		return;
	}
	if ( Creel\Output_Context::is_feed_or_rest() ) {
		echo Creel\Map_Html::link( (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it.
		return;
	}

	wp_enqueue_script( Creel\Assets::CATCH_MAP );
	wp_enqueue_style( Creel\Assets::CATCH_MAP );
	if ( $creel_has_filters ) {
		wp_enqueue_script( Creel\Assets::CATCH_FILTERS );
		// "List them" is a chip with creel's fish, drawn in the icon style.
		wp_enqueue_style( Creel\Look::STYLE );
	}
	$creel_classes = 'is-overview';
	if ( null === Creel\Map_Html::height( $attributes ) ) {
		$creel_classes .= ' is-full-screen';
	}
	if ( $creel_has_filters ) {
		$creel_classes .= Creel\Map_Look::FILTERS_BUTTON === $creel_look->filters ? ' has-filters is-filters-hidden' : ' has-filters';
	}
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => $creel_classes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<div class="creel-map-frame">
			<?php if ( $creel_has_filters ) : ?>
				<?php echo Creel\Catch_Filters_Html::map_html( $creel_found, array_sum( array_column( $creel_data['cells'], 'count' ) ), Creel\Catches_Page::base_address(), $creel_list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Catch_Filters_Html escapes it. ?>
			<?php endif; ?>
			<div<?php echo Creel\Map_Html::size( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it. ?> data-creel-map="<?php echo esc_attr( wp_json_encode( $creel_data ) ); ?>" data-creel-look="<?php echo esc_attr( wp_json_encode( $creel_look->to_script() ) ); ?>" role="region" aria-label="<?php esc_attr_e( 'Map of where catches were made', 'creel' ); ?>"></div>
			<?php echo Creel\Map_Html::legend( $creel_data['size'], $creel_look->shading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it. ?>
		</div>
	</div>
	<?php
	return;
}

$creel_catch = Creel\Public_View::catch( (int) ( $block->context['postId'] ?? 0 ) );

if ( Creel\Output_Context::is_editor_preview() ) {
	// With no catch, as in the Site Editor's catch layout, the picture shows every catch, and says
	// what each catch's page shows.
	if ( $creel_catch ) {
		$creel_data = Creel\Map_Data::of( array( $creel_catch ), '' );
		$creel_note = $creel_data ? '' : __( 'Visitors see no map here: this catch doesn\'t show where it was made.', 'creel' );
	} else {
		$creel_data = Creel\Map_Data::every_catch();
		$creel_note = __( 'On a catch\'s page, this map shows where the catch was made: an exact pin while its privacy level is Exact, the cell it falls in while it\'s Approximate, and nothing below that. Here it shows every catch.', 'creel' );
	}
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<?php echo Creel\Map_Picture::html( $creel_data, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Picture escapes it. ?>
		<?php if ( '' !== $creel_note ) : ?>
			<p class="creel-map-note"><?php echo esc_html( $creel_note ); ?></p>
		<?php endif; ?>
	</div>
	<?php
	return;
}

if ( ! $creel_catch ) {
	return;
}

if ( $creel_catch->position ) {
	$creel_map_data = array(
		'pin' => array(
			'latitude'  => $creel_catch->position->latitude,
			'longitude' => $creel_catch->position->longitude,
		),
	);
	$creel_caption  = sprintf(
		/* translators: 1: a latitude, such as 43.0389. 2: a longitude, such as -87.9065. */
		__( 'Caught at %1$s, %2$s', 'creel' ),
		Creel\Position::degrees( $creel_catch->position->latitude ),
		Creel\Position::degrees( $creel_catch->position->longitude )
	);
} elseif ( $creel_catch->cell ) {
	$creel_map_data = array( 'cell' => $creel_catch->cell->bounds() );
	$creel_caption  = sprintf(
		/* translators: %s: a cell size, such as about 1 km. */
		__( 'Caught somewhere in this square, %s across. Catches are never shown at their exact spot.', 'creel' ),
		Creel\Settings::cell_size_label( $creel_catch->cell->size )
	);
} else {
	return;
}
if ( Creel\Output_Context::is_feed_or_rest() ) {
	echo Creel\Map_Html::link( $creel_catch->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it.
	return;
}

wp_enqueue_script( Creel\Assets::CATCH_MAP );
wp_enqueue_style( Creel\Assets::CATCH_MAP );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<div<?php echo Creel\Map_Html::size( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Map_Html escapes it. ?> data-creel-map="<?php echo esc_attr( wp_json_encode( $creel_map_data ) ); ?>" data-creel-look="<?php echo esc_attr( wp_json_encode( $creel_look->to_script() ) ); ?>" role="img" aria-label="<?php echo esc_attr( $creel_caption ); ?>"></div>
	<p class="creel-map-caption"><?php echo esc_html( $creel_caption ); ?></p>
</div>
