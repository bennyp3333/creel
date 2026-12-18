<?php
/**
 * Renders the Species details block: the photo, scientific name, other names ("Also called: …")
 * and description of the species whose page it's on. Each shows only if the species has it.
 *
 * In an editor's preview with no species, such as the Site Editor's, it shows what goes where
 * instead. Anywhere else without a species, or with nothing to show, it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

$creel_term    = get_queried_object();
$creel_species = $creel_term instanceof WP_Term && Creel\Species::TAXONOMY === $creel_term->taxonomy ? Creel\Public_View::species( $creel_term->term_id ) : null;

if ( ! $creel_species && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<p><?php esc_html_e( 'The species\' photo', 'creel' ); ?></p>
		<p><i><?php esc_html_e( 'Its scientific name', 'creel' ); ?></i></p>
		<p><?php esc_html_e( 'Also called: its other names', 'creel' ); ?></p>
		<p><?php esc_html_e( 'Its description, as the angler wrote it.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

if ( ! $creel_species || ( ! $creel_species->photo && '' === $creel_species->scientific_name && ! $creel_species->other_names && '' === trim( $creel_species->description ) ) ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php if ( $creel_species->photo ) : ?>
		<figure class="creel-species-photo">
			<?php echo wp_get_attachment_image( $creel_species->photo, 'large', false, array( 'alt' => $creel_species->name ) ); ?>
		</figure>
	<?php endif; ?>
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
