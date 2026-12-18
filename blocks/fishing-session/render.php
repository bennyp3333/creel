<?php
/**
 * Renders the Fishing session block: on a catch's page, a link to the catch's fishing session and
 * the session's other catches.
 *
 * Only a published session is linked, and only catches the public may see that don't hide where
 * they were made are listed, so a Hidden catch and its session are kept apart. The other catches
 * are a Catch list of Photo cards, in the order they were caught, as a session's own page lists
 * its catches.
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

if ( ! $creel_catch && Creel\Output_Context::is_editor_preview() ) {
	?>
	<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
		<h2><?php esc_html_e( 'Fishing session', 'creel' ); ?></h2>
		<p><?php esc_html_e( 'A link to the catch\'s fishing session, and the session\'s other catches.', 'creel' ); ?></p>
	</div>
	<?php
	return;
}

$creel_session = $creel_catch && $creel_catch->session ? Creel\Public_View::session( $creel_catch->session ) : null;
if ( ! $creel_session ) {
	return;
}

$creel_others = array_values( array_diff( $creel_session->catches, array( $creel_catch_id ) ) );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<h2><?php esc_html_e( 'Fishing session', 'creel' ); ?></h2>
	<p><a href="<?php echo esc_url( (string) get_permalink( $creel_session->id ) ); ?>"><?php echo esc_html( $creel_session->title ); ?></a></p>
	<?php
	$creel_list = $creel_others ? render_block(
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
	?>
	<?php if ( '' !== trim( $creel_list ) ) : ?>
		<h3><?php esc_html_e( 'Other catches in this session', 'creel' ); ?></h3>
		<?php echo $creel_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The Catch list block escapes it. ?>
	<?php endif; ?>
</div>
