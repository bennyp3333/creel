<?php
/**
 * Renders the Gear used block: on a catch's page, the gear the catch was made on.
 *
 * It's a card of rows, in the card style picked on the block (see Look), its heading above the
 * card, or inside it in the Accent style. The combo comes first, with the rod, reel, main line and
 * leader the catch had indented under it, folded and closed at first (a <details>, its summary
 * naming them), or those parts on their own with no combo. Then the bait and terminal tackle. Each
 * item is a row of its photo or icon, part, name, note and shop links (Gear_Html::item()), and the
 * disclosure sits at the card's foot when one is an affiliate link. Gear the angler has since
 * retired still shows, but gear that isn't published doesn't. It shows no catch counts.
 *
 * In a feed or a REST answer, such as WordPress's pages route showing a list of catches, it lists
 * the gear without shop links or the disclosure, and links to the catch instead. With no gear it
 * prints nothing, but in an editor's preview, such as the Site Editor's, it shows what goes where.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array<string, mixed> $attributes The block's attributes.
 * @var WP_Block             $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch_id = (int) ( $block->context['postId'] ?? 0 );
$creel_used     = Creel\Catches::POST_TYPE === get_post_type( $creel_catch_id ) ? Creel\Public_View::gear_used( $creel_catch_id ) : null;

if ( ( ! $creel_used || $creel_used->is_empty() ) && Creel\Output_Context::is_editor_preview() ) {
	// Made-up gear that says what goes where, with no shop links.
	$creel_example = static fn( string $name, string $kind, array $parts = array(), string $note = '' ): Creel\Public_Gear => new Creel\Public_Gear(
		id: 0,
		name: $name,
		kind: $kind,
		type: '',
		note: $note,
		photo: 0,
		shop_links: array(),
		parts: $parts,
		published: true,
	);
	$creel_used    = new Creel\Gear_Used(
		$creel_example(
			__( 'The combo the catch was made on', 'creel' ),
			'combo',
			array(
				'rod'       => $creel_example( __( 'Its rod', 'creel' ), 'rod' ),
				'reel'      => $creel_example( __( 'Its reel', 'creel' ), 'reel' ),
				'main_line' => $creel_example( __( 'Its main line', 'creel' ), 'line' ),
				'leader'    => $creel_example( __( 'Its leader', 'creel' ), 'line' ),
			),
			__( 'From the catch\'s gear, each piece with its photo, note and shop links.', 'creel' )
		),
		array(),
		$creel_example( __( 'Its bait', 'creel' ), 'bait' ),
		array( $creel_example( __( 'Its terminal tackle', 'creel' ), 'tackle' ) )
	);
} elseif ( ! $creel_used || $creel_used->is_empty() ) {
	return;
}

// The card's rows, each an item and what it is in the catch's gear, such as Bait.
$creel_rows   = array();
$creel_labels = Creel\Gear::part_labels();
if ( $creel_used->combo ) {
	$creel_rows[] = array( $creel_used->combo, __( 'Combo', 'creel' ) );
}
foreach ( $creel_used->parts as $creel_part => $creel_item ) {
	$creel_rows[] = array( $creel_item, $creel_labels[ $creel_part ] );
}
if ( $creel_used->bait ) {
	$creel_rows[] = array( $creel_used->bait, __( 'Bait', 'creel' ) );
}
foreach ( $creel_used->tackle as $creel_item ) {
	$creel_rows[] = array( $creel_item, __( 'Terminal tackle', 'creel' ) );
}
$creel_with_links = Creel\Blocks::may_show_shop_links();

// Above the card, or its header in the Accent style.
$creel_in_card = Creel\Look::ACCENT === Creel\Look::card_style( $attributes );
$creel_heading = '<h2' . ( $creel_in_card ? ' class="creel-card-head"' : '' ) . '>' . esc_html__( 'Gear used', 'creel' ) . '</h2>';
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above, or by Look and Gear_Html.
	echo $creel_in_card ? '' : $creel_heading;
	?>
	<div <?php echo Creel\Look::card_attributes( $attributes ); ?>>
		<?php echo $creel_in_card ? $creel_heading : ''; ?>
		<ul class="creel-gear-items">
			<?php foreach ( $creel_rows as list( $creel_item, $creel_label ) ) : ?>
				<?php echo Creel\Gear_Html::item( $creel_item, $creel_with_links, $creel_label, fold_parts: true ); ?>
			<?php endforeach; ?>
		</ul>
		<?php if ( $creel_with_links && $creel_used->has_affiliate_link() ) : ?>
			<?php echo Creel\Gear_Html::disclosure(); ?>
		<?php elseif ( ! $creel_with_links && $creel_used->has_shop_link() ) : ?>
			<?php echo Creel\Gear_Html::where_to_buy( (string) get_permalink( $creel_catch_id ), __( 'Where to buy: see the catch →', 'creel' ) ); ?>
		<?php endif; ?>
		<?php // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>
