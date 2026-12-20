<?php
/**
 * Renders the Stats block: a card counting the journal's published catches, their species, its
 * published fishing sessions (blank ones too) and its days fished, for all time or one year, as
 * four big numbers, each with its icon and label (decided in #101 and #117; see Public_Stats). The
 * catches total links to the Catches page for the year in view. Each part is a card in the card
 * style picked on the block (see Look); Accent fills its header.
 *
 * With the visitor's choice, the block's default, a year drop-down heads the card: All time, then
 * each year with catches, newest first. It's a GET form sent to the page, as the Catches page's
 * filters are, so the year is kept in the address as year=; off a page of its own, it opens the
 * Stats page. The stats script sends it as soon as a year is picked; without JavaScript, a Show
 * button does. A year in the address with no catches shows all time. With a year set, as in a
 * season recap in a post, that year heads the card with no drop-down, and its numbers keep up
 * with the journal. A feed or a REST answer, which can't send a form, gets the year in view as the
 * heading, as does a block off a page of its own when there's no Stats page.
 *
 * In one year's view, a line at the card's foot says how many species were new that year, when
 * any was.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 *
 * @var array<string, mixed> $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

$creel_stats  = Creel\Public_View::stats();
$creel_fixed  = Creel\Blocks::stats_year( $attributes );
$creel_years  = $creel_stats->years();
$creel_picked = (int) ( Creel\Catches_Page::filters_of_request()->years[0] ?? 0 );
$creel_year   = $creel_fixed ? $creel_fixed : ( in_array( $creel_picked, $creel_years, true ) ? $creel_picked : 0 );
$creel_totals = $creel_stats->totals( $creel_year );
$creel_number = static fn( int $count ): string => esc_html( number_format_i18n( $count ) );
// The Catches page's address, which the catches total opens, or '' for none.
$creel_catches_page = Creel\Journal_Pages::address( Creel\Journal_Pages::CATCHES );
// Where the drop-down sends the year: the page it's on, or else the Stats page, as year= would be
// a date archive's year anywhere but a page. With neither, there's no drop-down but in an editor's
// preview, which shows the block as its page will.
$creel_base      = is_singular() ? (string) get_permalink( get_queried_object_id() ) : Creel\Journal_Pages::address( Creel\Journal_Pages::STATS );
$creel_drop_down = ! $creel_fixed && ! Creel\Output_Context::is_feed_or_rest() && ( '' !== $creel_base || Creel\Output_Context::is_editor_preview() );

// Each total's class, icon, label and number, as HTML.
$creel_figures = array(
	array(
		'creel-stats-catches',
		'fish',
		_n( 'catch', 'catches', $creel_totals['catches'], 'creel' ),
		'' === $creel_catches_page
			? $creel_number( $creel_totals['catches'] )
			: '<a href="' . esc_url( ( new Creel\Catch_Filters( years: $creel_year ? array( $creel_year ) : array() ) )->address( $creel_catches_page ) ) . '">' . $creel_number( $creel_totals['catches'] ) . '</a>',
	),
	array( 'creel-stats-species', 'species', _n( 'species', 'species', $creel_totals['species'], 'creel' ), $creel_number( $creel_totals['species'] ) ),
	array( 'creel-stats-sessions', 'dawn', _n( 'fishing session', 'fishing sessions', $creel_totals['sessions'], 'creel' ), $creel_number( $creel_totals['sessions'] ) ),
	array( 'creel-stats-days', 'calendar', _n( 'day fished', 'days fished', $creel_totals['days_fished'], 'creel' ), $creel_number( $creel_totals['days_fished'] ) ),
);

if ( $creel_drop_down ) {
	wp_enqueue_script( Creel\Assets::STATS );
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes. ?>>
	<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-stats-totals' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
		<?php if ( $creel_drop_down ) : ?>
			<div class="creel-card-head creel-stats-year">
				<?php echo Creel\Catch_Filters_Html::form_tag_to( $creel_base, 'creel-stats-year-form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- It escapes the form's attributes and fields. ?>
					<label>
						<?php echo Creel\Icons::svg( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Year', 'creel' ); ?></span>
						<select name="year">
							<option value=""<?php selected( $creel_year, 0 ); ?>><?php esc_html_e( 'All time', 'creel' ); ?></option>
							<?php foreach ( $creel_years as $creel_option ) : ?>
								<option value="<?php echo esc_attr( (string) $creel_option ); ?>"<?php selected( $creel_year, $creel_option ); ?>><?php echo esc_html( (string) $creel_option ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<noscript><button type="submit" class="creel-stats-show"><?php esc_html_e( 'Show', 'creel' ); ?></button></noscript>
				</form>
			</div>
		<?php else : ?>
			<h2 class="creel-card-head creel-stats-year">
				<?php echo Creel\Icons::svg( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?>
				<span><?php echo $creel_year ? esc_html( (string) $creel_year ) : esc_html__( 'All time', 'creel' ); ?></span>
			</h2>
		<?php endif; ?>
		<dl class="creel-stats-figures">
			<?php foreach ( $creel_figures as list( $creel_class, $creel_icon, $creel_label, $creel_value ) ) : ?>
				<div class="<?php echo esc_attr( $creel_class ); ?>">
					<dt><?php echo Creel\Icons::svg( $creel_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><span><?php echo esc_html( $creel_label ); ?></span></dt>
					<dd><?php echo $creel_value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
		<?php if ( $creel_year && $creel_totals['new_species'] ) : ?>
			<p class="creel-stats-new">
				<?php echo Creel\Icons::svg( 'new' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?>
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: how many species were caught for the first time in the year shown. */
							_n( '%s new species', '%s new species', $creel_totals['new_species'], 'creel' ),
							number_format_i18n( $creel_totals['new_species'] )
						)
					);
					?>
				</span>
			</p>
		<?php endif; ?>
	</div>
</div>
