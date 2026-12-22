<?php
/**
 * Renders the Fishing session block: on a catch's page, a link card to the catch's fishing session
 * and the session's other catches.
 *
 * The link card (decided in #178) is one link in the chip look (see Look::chip()), in the card
 * style picked on the block: creel's calendar, the session's title over a line with its times and
 * catches, and a › at its end. The date leads that line only when the angler gave the session its
 * title, as a made title already holds it. The times are written as Session details writes them,
 * and the catches are counted as a Session list card counts them (Session_List_Html).
 *
 * Only a published session is linked, and only catches the public may see that don't hide where
 * they were made are listed or counted, so a Hidden catch and its session are kept apart. The other
 * catches are a Catch list of Photo cards, in the order they were caught, as a session's own page
 * lists its catches.
 * In an editor's preview with no catch, such as the Site Editor's, it shows what goes there
 * instead. Anywhere else with no session to show it prints nothing.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var WP_Block $block The block being rendered.
 */

defined( 'ABSPATH' ) || exit;

$creel_catch_id = (int) ( $block->context['postId'] ?? 0 );
$creel_catch    = Creel\Catches::POST_TYPE === get_post_type( $creel_catch_id ) ? Creel\Public_View::catch( $creel_catch_id ) : null;

$creel_session = $creel_catch && $creel_catch->session ? Creel\Public_View::session( $creel_catch->session ) : null;

if ( ! $creel_catch && Creel\Output_Context::is_editor_preview() ) {
	// A link card going nowhere, so a card style picked shows, and what goes where.
	$creel_address = '';
	$creel_title   = __( 'The catch\'s fishing session', 'creel' );
	$creel_line    = __( 'Its times and catches', 'creel' );
	$creel_list    = '<p>' . esc_html__( 'The session\'s other catches, as Photo cards.', 'creel' ) . '</p>';
} elseif ( $creel_session ) {
	$creel_address = (string) get_permalink( $creel_session->id );
	$creel_title   = $creel_session->title;
	// The card's line: the date when the title was given, the times if known, then the catches.
	$creel_parts = array_filter(
		array(
			$creel_session->title_given && '' !== $creel_session->local_date ? Creel\Local_Time::weekday_date_label( $creel_session->local_date ) : '',
			Creel\Local_Time::span_label( $creel_session->start_time, $creel_session->end_time ),
		)
	);
	$creel_line  = Creel\Session_List_Html::catch_count( $creel_session );
	foreach ( array_reverse( $creel_parts ) as $creel_part ) {
		/* translators: 1: what leads a fishing session's line on a catch's link to it, such as 6:00 am to 11:30 am. 2: what follows, such as 5 catches. */
		$creel_line = sprintf( __( '%1$s · %2$s', 'creel' ), $creel_part, $creel_line );
	}

	$creel_others = array_values( array_diff( $creel_session->catches, array( $creel_catch_id ) ) );
	$creel_list   = $creel_others ? render_block(
		array(
			'blockName'    => 'creel/catch-list',
			'attrs'        => array(
				'source'   => 'chosen',
				'catchIds' => $creel_others,
			),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	) : '';
} else {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php esc_html_e( 'Fishing session', 'creel' ); ?></h2>
	<a class="creel-chip creel-session-link"<?php echo '' !== $creel_address ? ' href="' . esc_url( $creel_address ) . '"' : ''; ?>>
		<?php echo Creel\Icons::svg( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- creel's own drawing. ?>
		<span class="creel-session-link-words">
			<span class="creel-session-link-title"><?php echo esc_html( $creel_title ); ?></span>
			<span class="creel-session-link-line"><?php echo esc_html( $creel_line ); ?></span>
		</span>
		<span class="creel-session-link-arrow" aria-hidden="true">›</span>
	</a>
	<?php if ( '' !== trim( $creel_list ) ) : ?>
		<h3><?php esc_html_e( 'Other catches in this session', 'creel' ); ?></h3>
		<?php echo $creel_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The Catch list block escapes it, or it's escaped above. ?>
	<?php endif; ?>
</div>
