<?php
/**
 * Location_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Catches › Locations: WordPress's own screen for a taxonomy's terms, which adds, renames and
 * deletes locations. creel adds each location's privacy level, to the forms and the list, and on a
 * location's edit screen its gauge and the choice to merge it into another. A location with
 * catches has no Delete link (see Locations::refuse_deleting_in_use()).
 */
final class Location_Screen {

	/**
	 * The name and action of the nonce that proves the privacy level came from this screen.
	 */
	private const NONCE = 'creel_location_nonce';

	/**
	 * The privacy level field.
	 */
	private const LEVEL_FIELD = 'creel_location_level';

	/**
	 * The Merge into field: the term ID of the location to merge into, or '' to keep this one.
	 */
	private const MERGE_FIELD = 'creel_merge_into';

	/**
	 * The Gauge field: the gauge's ID, or '' for none; and the name of the gauge picked, which
	 * location-screen.js keeps beside it.
	 */
	private const GAUGE_FIELD      = 'creel_gauge';
	private const GAUGE_NAME_FIELD = 'creel_gauge_name';

	/**
	 * The list's privacy level column.
	 */
	private const LEVEL_COLUMN = 'creel_privacy_level';

	/**
	 * The transient, by user, that holds what was merged until the list says so.
	 */
	private const MERGED = 'creel_merged_';

	/**
	 * Prints the privacy level field in the Add form. Hooked to creel_location_add_form_fields.
	 */
	public static function render_add_fields(): void {
		?>
		<div class="form-field">
			<label for="creel-location-level"><?php esc_html_e( 'Privacy level', 'creel' ); ?></label>
			<?php self::render_level_select( '' ); ?>
			<p id="creel-location-level-help"><?php self::render_level_help(); ?></p>
			<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
		</div>
		<?php
	}

	/**
	 * Prints the privacy level, Gauge and Merge into fields on a location's edit screen. Hooked to
	 * creel_location_edit_form_fields.
	 *
	 * @param \WP_Term $location The location.
	 */
	public static function render_edit_fields( \WP_Term $location ): void {
		$others = array_filter( Locations::all(), static fn( \WP_Term $other ): bool => $other->term_id !== $location->term_id );
		?>
		<tr class="form-field">
			<th scope="row"><label for="creel-location-level"><?php esc_html_e( 'Privacy level', 'creel' ); ?></label></th>
			<td>
				<?php self::render_level_select( Locations::level( $location->term_id ) ); ?>
				<p id="creel-location-level-help" class="description"><?php self::render_level_help(); ?></p>
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
			</td>
		</tr>
		<?php self::render_gauge_field( $location ); ?>
		<tr class="form-field">
			<th scope="row"><label for="creel-merge-into"><?php esc_html_e( 'Merge into', 'creel' ); ?></label></th>
			<td>
				<select id="creel-merge-into" name="<?php echo esc_attr( self::MERGE_FIELD ); ?>" aria-describedby="creel-merge-into-help">
					<option value=""><?php esc_html_e( 'Don\'t merge', 'creel' ); ?></option>
					<?php foreach ( $others as $other ) : ?>
						<option value="<?php echo esc_attr( (string) $other->term_id ); ?>"><?php echo esc_html( Locations::plain_name( $other ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p id="creel-merge-into-help" class="description"><?php esc_html_e( 'Pressing Update moves this location\'s catches and fishing sessions, drafts and trashed ones included, to the location picked, and deletes this one: its name, description and level aren\'t kept. A catch this location kept more private keeps that level as its own. A session names the location picked, unless it\'s Hidden.', 'creel' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Saves the privacy level sent with the Add form or a location's edit screen. Hooked to
	 * created_creel_location and edited_creel_location.
	 *
	 * @param int $location_id The location's term ID.
	 */
	public static function save_level( int $location_id ): void {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::LEVEL_FIELD ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE )
			|| ! current_user_can( 'edit_term', $location_id ) ) {
			return;
		}

		// A level the browser sent malformed keeps the stored one.
		Locations::update( $location_id, array( 'privacy_level' => sanitize_key( wp_unslash( $_POST[ self::LEVEL_FIELD ] ) ) ) );
	}

	/**
	 * Saves the gauge picked on a location's edit screen, or none. Hooked to edited_creel_location.
	 *
	 * @param int $location_id The location's term ID.
	 */
	public static function save_gauge( int $location_id ): void {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::GAUGE_FIELD ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE )
			|| ! current_user_can( 'edit_term', $location_id ) ) {
			return;
		}

		// None is sent as ''. A gauge the browser sent malformed keeps the one picked, even one that
		// sanitizing empties, such as markup.
		$id = sanitize_text_field( wp_unslash( $_POST[ self::GAUGE_FIELD ] ) );
		if ( '' === $_POST[ self::GAUGE_FIELD ] ) {
			Locations::update( $location_id, array( 'gauge' => null ) );
			return;
		}
		$name = sanitize_text_field( wp_unslash( $_POST[ self::GAUGE_NAME_FIELD ] ?? '' ) );
		$was  = Locations::gauge( $location_id );
		// One sent without its name, as without the script, keeps its name, or goes by its ID.
		Locations::update(
			$location_id,
			array(
				'gauge' => array(
					'id'   => $id,
					'name' => '' !== $name ? $name : ( ( $was['id'] ?? null ) === $id ? $was['name'] : $id ),
				),
			)
		);
	}

	/**
	 * Loads the location's edit screen's script, which lists the gauges near its catches in its
	 * Gauge field. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as term.php.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( $screen && Locations::TAXONOMY === $screen->taxonomy && 'term.php' === $hook_suffix ) {
			wp_enqueue_script( Assets::LOCATION_SCREEN );
		}
	}

	/**
	 * Merges a location into the one picked in its edit screen's Merge into field, instead of
	 * saving the form, and goes back to the list. Hooked to load-edit-tags.php, which runs before
	 * wp-admin/edit-tags.php handles the form.
	 */
	public static function merge_from_form(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is checked below, once it's known to be this form.
		if ( ! isset( $_POST['action'], $_POST['taxonomy'], $_POST['tag_ID'], $_POST[ self::MERGE_FIELD ] )
			|| 'editedtag' !== $_POST['action'] || Locations::TAXONOMY !== $_POST['taxonomy'] || '' === $_POST[ self::MERGE_FIELD ] ) {
			return;
		}
		$location_id = absint( $_POST['tag_ID'] );
		$into_id     = absint( $_POST[ self::MERGE_FIELD ] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! current_user_can( get_taxonomy( Locations::TAXONOMY )->cap->manage_terms ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to merge locations.', 'creel' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'update-tag_' . $location_id );

		$from   = get_term( $location_id, Locations::TAXONOMY );
		$merged = Locations::merge( $location_id, $into_id );
		if ( is_wp_error( $merged ) ) {
			wp_die(
				esc_html( $merged->get_error_message() ),
				'',
				array(
					'response'  => (int) ( $merged->get_error_data()['status'] ?? 400 ),
					'back_link' => true,
				)
			);
		}

		set_transient(
			self::MERGED . get_current_user_id(),
			array(
				'from' => $from instanceof \WP_Term ? Locations::plain_name( $from ) : '',
				'into' => $into_id,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect(
			add_query_arg(
				array(
					'taxonomy'  => Locations::TAXONOMY,
					'post_type' => Catches::POST_TYPE,
				),
				admin_url( 'edit-tags.php' )
			)
		);
		exit;
	}

	/**
	 * Says on the list which location was merged into which. Hooked to admin_notices.
	 */
	public static function render_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Locations::TAXONOMY !== $screen->id ) {
			return;
		}

		$merged = get_transient( self::MERGED . get_current_user_id() );
		if ( ! is_array( $merged ) ) {
			return;
		}
		delete_transient( self::MERGED . get_current_user_id() );

		$into = get_term( (int) $merged['into'], Locations::TAXONOMY );
		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: 1: the name of the location merged. 2: the name of the location it was merged into. */
					__( '%1$s was merged into %2$s.', 'creel' ),
					$merged['from'],
					$into instanceof \WP_Term ? Locations::plain_name( $into ) : ''
				)
			),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Adds the privacy level column to the list, before the count of catches. Hooked to
	 * manage_edit-creel_location_columns.
	 *
	 * @param array<string, string> $columns The list's columns, by key.
	 * @return array<string, string> The columns.
	 */
	public static function add_columns( array $columns ): array {
		$added = array();
		foreach ( $columns as $key => $label ) {
			if ( 'posts' === $key ) {
				$added[ self::LEVEL_COLUMN ] = __( 'Privacy level', 'creel' );
			}
			$added[ $key ] = $label;
		}

		return $added + array( self::LEVEL_COLUMN => __( 'Privacy level', 'creel' ) );
	}

	/**
	 * Prints a location's privacy level in the list. Hooked to manage_creel_location_custom_column.
	 *
	 * @param string $content     The column's content so far.
	 * @param string $column      The column's key.
	 * @param int    $location_id The location's term ID.
	 */
	public static function render_column( string $content, string $column, int $location_id ): string {
		if ( self::LEVEL_COLUMN !== $column ) {
			return $content;
		}

		$level = Locations::level( $location_id );

		return esc_html( '' === $level ? self::site_default_label() : Settings::level_labels()[ $level ] );
	}

	/**
	 * Says below the list that a location with catches is merged rather than deleted. Hooked to
	 * after-creel_location-table.
	 */
	public static function render_list_help(): void {
		?>
		<p class="description"><?php esc_html_e( 'A location that has catches or fishing sessions, drafts and trashed ones included, can\'t be deleted. Merge it into another location on its edit screen instead.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Gauge field: None, then the gauge picked, if any, then those near the location's
	 * catches, which location-screen.js adds from the gauges route. While Settings › creel's "Look
	 * up river gauges" isn't ticked, it can't be changed, and it says where to tick it. A gauge's
	 * name and ID show only in wp-admin.
	 *
	 * @param \WP_Term $location The location.
	 */
	private static function render_gauge_field( \WP_Term $location ): void {
		$gauge = Locations::gauge( $location->term_id );
		$on    = Settings::looks_up_gauges();
		?>
		<tr class="form-field">
			<th scope="row"><label for="creel-gauge"><?php esc_html_e( 'Gauge', 'creel' ); ?></label></th>
			<td>
				<select id="creel-gauge" name="<?php echo esc_attr( self::GAUGE_FIELD ); ?>" aria-describedby="creel-gauge-status creel-gauge-help" <?php echo $on ? 'data-location="' . esc_attr( (string) $location->term_id ) . '"' : 'disabled'; ?>>
					<option value=""><?php echo esc_html_x( 'None', 'gauge', 'creel' ); ?></option>
					<?php if ( $gauge ) : ?>
						<option value="<?php echo esc_attr( $gauge['id'] ); ?>" data-name="<?php echo esc_attr( $gauge['name'] ); ?>" selected><?php echo esc_html( self::gauge_label( $gauge ) ); ?></option>
					<?php endif; ?>
				</select>
				<input type="hidden" name="<?php echo esc_attr( self::GAUGE_NAME_FIELD ); ?>" value="<?php echo esc_attr( $gauge['name'] ?? '' ); ?>">
				<p id="creel-gauge-status" class="description" role="status">
					<?php
					if ( ! $on ) {
						echo wp_kses(
							sprintf(
								/* translators: %s: the address of Settings › creel. */
								__( 'Tick "Look up river gauges" in <a href="%s">Settings › creel</a> to pick a gauge.', 'creel' ),
								esc_url( admin_url( 'options-general.php?page=' . Settings_Screen::PAGE ) )
							),
							array( 'a' => array( 'href' => true ) )
						);
					}
					?>
				</p>
				<p id="creel-gauge-help" class="description"><?php esc_html_e( 'The USGS gauge this location\'s catches take their flow, level and water temperature from, picked from those nearest its catches. Pick one on the water you fish here: a gauge on another stream, or by a lake, would give the wrong water. With None, its catches have no water conditions. The gauge\'s name and ID show only in wp-admin.', 'creel' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * A gauge as the Gauge field lists it: its name, then its ID.
	 *
	 * @param array{id: string, name: string} $gauge The gauge.
	 */
	private static function gauge_label( array $gauge ): string {
		/* translators: 1: a gauge's name, such as POTOMAC RIVER NEAR WASH, DC. 2: its ID, such as USGS-01646500. */
		return sprintf( _x( '%1$s (%2$s)', 'gauge', 'creel' ), $gauge['name'], $gauge['id'] );
	}

	/**
	 * Prints the privacy level select.
	 *
	 * @param string $level The level picked, or '' for the site's default.
	 */
	private static function render_level_select( string $level ): void {
		?>
		<select id="creel-location-level" name="<?php echo esc_attr( self::LEVEL_FIELD ); ?>" aria-describedby="creel-location-level-help">
			<option value=""><?php echo esc_html( self::site_default_label() ); ?></option>
			<?php foreach ( Settings::level_labels() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $level, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Prints what the privacy level does.
	 */
	private static function render_level_help(): void {
		esc_html_e( 'How much visitors see of where this location\'s catches were made. It can be looser than the site\'s default, or tighter; a catch\'s own level can only make it more private. A Hidden location\'s name is never shown on the site.', 'creel' );
	}

	/**
	 * The site's default level, as a location that goes by it shows it: "Site default (Approximate)".
	 */
	private static function site_default_label(): string {
		/* translators: %s: a privacy level, such as Approximate. */
		return sprintf( __( 'Site default (%s)', 'creel' ), Settings::level_labels()[ Settings::privacy()->default_level ] );
	}
}
