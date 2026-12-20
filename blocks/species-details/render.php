<?php
/**
 * Renders the Species details block: the photo of the species whose page it's on, then a card of
 * its figures, then its scientific name, other names ("Also called: …") and description. The
 * photo, the names and the description each show only if the species has them.
 *
 * The figures (decided in #117 and #120) are of all time, counting published catches only (see
 * Public_Stats::species_figures()), each with its icon beside a small label over the value:
 * Caught, how many of the species were caught, linking to the Catches page for it; and Personal
 * best, the fish's size as its card shows it, linking to its catch (see Stats_Html::best()). The
 * card is in the card style picked on the block (see Look); in Accent, with no header to fill,
 * each label takes the accent colour.
 *
 * In an editor's preview with no species, such as the Site Editor's, it shows what goes where
 * instead. Anywhere else without a species, it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array<string, mixed> $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$creel_term    = get_queried_object();
$creel_species = $creel_term instanceof WP_Term && Creel\Species::TAXONOMY === $creel_term->taxonomy ? Creel\Public_View::species( $creel_term->term_id ) : null;

// The figures' card takes only the card style picked on the block: the colours, spacing and type
// set on the block stay on its wrapper, round the photo and the words too.
$creel_card = 'class="' . esc_attr( 'creel-card is-style-' . Creel\Look::card_style( $attributes ) ) . '"';

/**
 * Prints the figures' card, in a box as wide as the block that its narrow look is measured
 * against, as the card is only as wide as its figures.
 *
 * @param string $caught The Caught figure, as HTML.
 * @param string $best   The Personal best, as HTML.
 */
$creel_print_figures = static function ( string $caught, string $best ) use ( $creel_card ): void {
	?>
	<div class="creel-species-figures">
		<dl <?php echo $creel_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it's made. ?>>
			<div class="creel-species-caught">
				<dt><?php echo Creel\Icons::svg( 'fish' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span><?php esc_html_e( 'Caught', 'creel' ); ?></span></dt>
				<dd><?php echo $caught; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it's made. ?></dd>
			</div>
			<div class="creel-species-best">
				<dt><?php echo Creel\Icons::svg( 'trophy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span><?php esc_html_e( 'Personal best', 'creel' ); ?></span></dt>
				<dd><?php echo $best; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it's made. ?></dd>
			</div>
		</dl>
	</div>
	<?php
};

if ( ! $creel_species && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<p><?php esc_html_e( 'The species\' photo', 'creel' ); ?></p>
		<?php $creel_print_figures( esc_html__( 'How many', 'creel' ), esc_html__( 'Its best fish', 'creel' ) ); ?>
		<p><i><?php esc_html_e( 'Its scientific name', 'creel' ); ?></i></p>
		<p><?php esc_html_e( 'Also called: its other names', 'creel' ); ?></p>
		<p><?php esc_html_e( 'Its description, as the angler wrote it.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_species ) {
	return;
}

$creel_figures      = Creel\Public_View::stats()->species_figures( $creel_species->id );
$creel_count        = esc_html( number_format_i18n( $creel_figures['caught'] ) );
$creel_catches_page = Creel\Journal_Pages::address( Creel\Journal_Pages::CATCHES );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php if ( $creel_species->photo ) : ?>
		<figure class="creel-species-photo">
			<?php echo wp_get_attachment_image( $creel_species->photo, 'large', false, array( 'alt' => $creel_species->name ) ); ?>
		</figure>
	<?php endif; ?>
	<?php
	$creel_print_figures(
		'' === $creel_catches_page
			? $creel_count
			: '<a class="creel-species-count" href="' . esc_url( ( new Creel\Catch_Filters( species: array( $creel_species->slug ) ) )->address( $creel_catches_page ) ) . '">' . $creel_count . '</a>',
		Creel\Stats_Html::best( $creel_figures['personal_best'] )
	);
	?>
	<?php if ( '' !== $creel_species->scientific_name ) : ?>
		<p class="creel-species-scientific-name"><i><?php echo esc_html( $creel_species->scientific_name ); ?></i></p>
	<?php endif; ?>
	<?php if ( $creel_species->other_names ) : ?>
		<p class="creel-species-other-names">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: a species' other names, such as Bronzeback, Brown Bass. */
					__( 'Also called: %s', 'creel' ),
					implode( wp_get_list_item_separator(), $creel_species->other_names )
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php if ( '' !== trim( $creel_species->description ) ) : ?>
		<div class="creel-species-description">
			<?php echo Creel\Plain_Text::to_html( $creel_species->description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- to_html() escapes the text before adding paragraphs and links. ?>
		</div>
	<?php endif; ?>
</div>
