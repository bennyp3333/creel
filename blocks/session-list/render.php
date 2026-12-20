<?php
/**
 * Renders the Session list block: fishing sessions as cards, each linking to its page.
 *
 * It shows the latest few sessions, the newest first, or the sessions chosen, in the order
 * picked, however many. The latest sessions with Load more page through them all, as the
 * Sessions page does (see Sessions_Page): how many is how many a page shows before Load more.
 *
 * The cards sit in up to the block's number of columns, in its card shape. Load more is in the
 * card style picked on the block (see Look); the cards are photos, in every style.
 *
 * Visitors only ever see published sessions, as Public_View gives them. A chosen session that
 * isn't published, or was deleted, is left out, and a list with nothing left prints nothing. In an
 * editor's preview, a chosen session that isn't published shows, with a chip saying so, and a
 * list with nothing to show says what goes there.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array    $attributes The block's settings.
 * @var WP_Block $block      The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_chosen   = 'chosen' === ( $attributes['source'] ?? 'latest' );
$creel_count    = max( 0, (int) ( $attributes['count'] ?? 3 ) );
$creel_paged    = ! $creel_chosen && ! empty( $attributes['loadMore'] ) && $creel_count > 0;
$creel_pages    = $creel_paged ? Creel\Sessions_Page::pages_of_request() : 1;
$creel_sessions = $creel_chosen
	? array_values(
		array_filter(
			array_map(
				static fn( $session_id ): ?Creel\Public_Session => Creel\Public_View::listed_session( (int) $session_id ) ?? Creel\Public_View::unpublished_session( (int) $session_id ),
				(array) ( $attributes['sessionIds'] ?? array() )
			)
		)
	)
	// With Load more, one more than it shows, to know whether there are more.
	: Creel\Public_View::latest_sessions( $creel_paged ? $creel_count * $creel_pages + 1 : $creel_count );
$creel_next = $creel_paged && count( $creel_sessions ) > $creel_count * $creel_pages ? array_pop( $creel_sessions )->id : 0;

if ( ! $creel_sessions ) {
	if ( Creel\Output_Context::is_editor_preview() ) {
		?>
		<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
			<p>
				<?php
				echo esc_html(
					$creel_chosen
						? __( 'The fishing sessions you choose show here. Search for them in this block\'s settings.', 'creel' )
						: __( 'Your latest published fishing sessions show here, the newest first.', 'creel' )
				);
				?>
			</p>
		</div>
		<?php
	}
	return;
}

// With JavaScript, Load more swaps the next sessions in, as on the Catches page.
if ( $creel_next ) {
	wp_enqueue_script( Creel\Assets::CATCH_FILTERS );
}
?>
<div <?php echo get_block_wrapper_attributes( $creel_paged ? array( 'class' => 'has-load-more' ) : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<?php echo Creel\Session_List_Html::cards( $creel_sessions, (string) ( $attributes['cardShape'] ?? '3:4' ), (int) ( $attributes['columns'] ?? 4 ), $creel_paged ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Session_List_Html escapes it. ?>
	<?php if ( $creel_next ) : ?>
		<?php echo Creel\Session_List_Html::load_more( Creel\Sessions_Page::more_address( $creel_pages + 1 ), $creel_next ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Session_List_Html escapes it. ?>
	<?php endif; ?>
</div>
