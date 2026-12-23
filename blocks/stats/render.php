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
 * Under it, a card of its own holds a graph of catches by month, headed "Catches by month" (see
 * Stats_Html::months_graph()): the year's twelve months, or in All time each calendar month summed
 * over every year, a stub for each month with none caught. It's left out in a feed or a REST
 * answer.
 *
 * Then a card holds the species table (decided in #117, #120 and #121; see
 * Public_Stats::species_table()): each species caught in the year in view, the most caught first,
 * then A to Z. Its photo, or the fish icon, and its name link to its page, with "New" under the
 * name in a year's view when it was first caught that year. Its count links to the Catches page
 * for that species and year, beside a bar as long as its share of the most caught. Its Best is
 * the fish's size as its card shows it, linking to its catch: "Not measured" for a hand-picked
 * fish never measured, a dash for none. In all time, where every Best is a personal best, the
 * trophy heads the column; in a year's view, it follows a Best that's also the all-time personal
 * best. Neither shows in a feed or a REST answer, where creel's flags don't (see Catch_List_Html).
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
// The Catches page's address, or '' for none; and its address for the year in view, and for a
// species when one is given, which the catches total and each species' count open.
$creel_catches_page = Creel\Journal_Pages::address( Creel\Journal_Pages::CATCHES );
$creel_catches_for  = static fn( array $species = array() ): string => ( new Creel\Catch_Filters( species: $species, years: $creel_year ? array( $creel_year ) : array() ) )->address( $creel_catches_page );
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
			: '<a href="' . esc_url( $creel_catches_for() ) . '">' . $creel_number( $creel_totals['catches'] ) . '</a>',
	),
	array( 'creel-stats-species', 'species', _n( 'species', 'species', $creel_totals['species'], 'creel' ), $creel_number( $creel_totals['species'] ) ),
	array( 'creel-stats-sessions', 'dawn', _n( 'fishing session', 'fishing sessions', $creel_totals['sessions'], 'creel' ), $creel_number( $creel_totals['sessions'] ) ),
	array( 'creel-stats-days', 'calendar', _n( 'day fished', 'days fished', $creel_totals['days_fished'], 'creel' ), $creel_number( $creel_totals['days_fished'] ) ),
);

// The graph of catches by month, but in a feed or a REST answer.
$creel_graph = ! Creel\Output_Context::is_feed_or_rest();

// The species table's rows, each with the species as the public sees it, and the most caught,
// which each count's bar is a share of. The personal best's trophy, which a feed or a REST
// answer never gets.
$creel_rows   = $creel_stats->species_table( $creel_year );
$creel_seen   = Creel\Public_View::species_among( array_column( $creel_rows, 'species' ) );
$creel_rows   = array_values( array_filter( $creel_rows, static fn( array $row ): bool => isset( $creel_seen[ $row['species'] ] ) ) );
$creel_most   = max( array( 1, ...array_column( $creel_rows, 'caught' ) ) );
$creel_trophy = Creel\Output_Context::is_feed_or_rest() ? '' : Creel\Icons::svg( 'trophy', __( 'Personal best', 'creel' ) );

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
	<?php if ( $creel_graph ) : ?>
		<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-stats-months' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
			<h2 class="creel-card-head creel-stats-months-head">
				<?php echo Creel\Icons::svg( 'bar-graph' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?>
				<span><?php esc_html_e( 'Catches by month', 'creel' ); ?></span>
				<?php if ( ! $creel_year ) : ?>
					<span class="creel-stats-months-note"><span aria-hidden="true">·</span> <?php esc_html_e( 'all years together', 'creel' ); ?></span>
				<?php endif; ?>
			</h2>
			<?php echo Creel\Stats_Html::months_graph( $creel_stats->months( $creel_year, wp_date( 'Y-m-d' ) ), $creel_year, $creel_years ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Stats_Html escapes it. ?>
		</div>
	<?php endif; ?>
	<?php if ( $creel_rows ) : ?>
		<div <?php echo Creel\Look::card_attributes( $attributes, 'creel-stats-species-table' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Look escapes them. ?>>
			<table class="creel-stats-table">
				<thead>
					<tr class="creel-card-head">
						<th scope="col"><?php esc_html_e( 'Species', 'creel' ); ?></th>
						<th scope="col" class="creel-stats-caught"><?php esc_html_e( 'Caught', 'creel' ); ?></th>
						<th scope="col" class="creel-stats-best"><?php echo $creel_year ? '' : $creel_trophy; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?><?php esc_html_e( 'Best', 'creel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $creel_rows as $creel_row ) :
						$creel_species = $creel_seen[ $creel_row['species'] ];
						$creel_page    = get_term_link( $creel_species->id, Creel\Species::TAXONOMY );
						$creel_name    = is_string( $creel_page )
							? '<a class="creel-stats-name" href="' . esc_url( $creel_page ) . '">' . esc_html( $creel_species->name ) . '</a>'
							: '<span class="creel-stats-name">' . esc_html( $creel_species->name ) . '</span>';
						// WordPress's thumbnail size is cropped square; the look crops a site's own the same way.
						$creel_picture = $creel_species->photo
							? wp_get_attachment_image(
								$creel_species->photo,
								'thumbnail',
								false,
								array(
									'alt'     => '',
									'loading' => 'lazy',
								)
							)
							: Creel\Icons::svg( 'fish' );
						$creel_count   = '' === $creel_catches_page
							? '<span class="creel-stats-count">' . $creel_number( $creel_row['caught'] ) . '</span>'
							: '<a class="creel-stats-count" href="' . esc_url( $creel_catches_for( array( $creel_species->slug ) ) ) . '">' . $creel_number( $creel_row['caught'] ) . '</a>';
						?>
						<tr>
							<td>
								<span class="creel-stats-species-line">
									<span class="creel-stats-picture"><?php echo $creel_picture; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's image, or creel's own drawing. ?></span>
									<span class="creel-stats-species-text">
										<?php echo $creel_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
										<?php if ( $creel_row['new'] ) : ?>
											<span class="creel-stats-new-mark"><?php esc_html_e( 'New', 'creel' ); ?></span>
										<?php endif; ?>
									</span>
								</span>
							</td>
							<td class="creel-stats-caught">
								<span class="creel-stats-count-line">
									<?php echo $creel_count; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
									<span class="creel-stats-bar" aria-hidden="true"><span style="<?php echo esc_attr( 'width:' . round( 100 * $creel_row['caught'] / $creel_most, 1 ) . '%' ); ?>"></span></span>
								</span>
							</td>
							<td class="creel-stats-best">
								<?php echo Creel\Stats_Html::best( $creel_row['best'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Stats_Html escapes it. ?>
								<?php echo $creel_year && $creel_row['personal_best'] ? $creel_trophy : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Creel's own drawing. ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
