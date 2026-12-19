<?php
/**
 * Session_List_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin's All Sessions: each fishing session's cover, location, catches, species and when it
 * was fished, newest first, filters by month and location, and a bulk action that publishes the
 * sessions ticked. Edit always opens the session editor: there's no Quick Edit or Bulk Edit.
 */
final class Session_List_Screen {

	/**
	 * The bulk action that publishes the sessions ticked.
	 */
	public const PUBLISH = 'creel_publish';

	/**
	 * The query arguments that bring the list back after publishing: how many sessions were
	 * published, and the sessions that stayed drafts, as a list of IDs.
	 */
	private const PUBLISHED = array(
		'sessions' => 'creel_published',
		'stayed'   => 'creel_not_published',
	);

	/**
	 * creel's columns in the list, by what they show.
	 */
	private const COLUMNS = array(
		'cover'   => 'creel_cover',
		'catches' => 'creel_catches',
		'species' => 'creel_species',
		'date'    => 'creel_date',
	);

	/**
	 * The counts of the sessions the list shows, by their IDs, once a row asks for them (see
	 * tally_of()).
	 *
	 * @var array<int, array{catches: int, drafts: int, species: array<int, int>}>
	 */
	private static array $tallies = array();

	/**
	 * Takes Quick Edit off All Sessions, so Edit always opens the session editor. Hooked to
	 * quick_edit_enabled_for_post_type.
	 *
	 * @param bool   $enabled   Whether the list offers Quick Edit.
	 * @param string $post_type The list's post type.
	 */
	public static function turn_off_quick_edit( bool $enabled, string $post_type ): bool {
		return Sessions::POST_TYPE === $post_type ? false : $enabled;
	}

	/**
	 * Refuses a Quick Edit save sent for a session anyway: a session changes in its editor. Hooked
	 * to wp_ajax_inline-save at priority 0, before WordPress's own handler.
	 */
	public static function refuse_quick_edit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Refusing changes nothing.
		$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		if ( $post_id && Sessions::POST_TYPE === get_post_type( $post_id ) ) {
			wp_die( esc_html__( 'Fishing sessions have no Quick Edit: open the session with Edit.', 'creel' ), 403 );
		}
	}

	/**
	 * Refuses All Sessions' Bulk Edit form, sent anyway: sessions change in bulk through creel's own
	 * bulk actions. Hooked to load-edit.php, before wp-admin/edit.php saves.
	 */
	public static function refuse_bulk_edit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Refusing changes nothing.
		if ( self::is_session_list() && isset( $_REQUEST['bulk_edit'] ) ) {
			wp_die( esc_html__( 'Fishing sessions have no Bulk Edit: use the list\'s own bulk actions.', 'creel' ), 403 );
		}
	}

	/**
	 * Lays out the list's rows: each session's cover a small square just before its title, which
	 * reads as part of the title cell. At phone width the cover stays beside the title, with Date
	 * under it, and the rest behind WordPress's arrow. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as edit.php.
	 */
	public static function enqueue_styles( string $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix || ! self::is_session_list() ) {
			return;
		}

		$cover = '.column-' . self::COLUMNS['cover'];
		$date  = '.column-' . self::COLUMNS['date'];
		// WordPress hides the cells after the title at phone width and stacks them when a row is
		// opened. The list's ID outranks its rules; a column hidden under Screen Options stays hidden.
		$row = '#the-list tr:not(.inline-edit-row):not(.no-items)';
		wp_add_inline_style(
			'list-tables',
			".wp-list-table {$cover} { width: 40px; }"
			. " .wp-list-table td{$cover} { padding-right: 0; }"
			. " .wp-list-table {$cover} img { display: block; width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }"
			. ' @media screen and (max-width: 782px) {'
			. " {$row} td{$cover}:not(.hidden) { display: table-cell !important; width: 40px !important; padding: 10px 0 8px 10px; }"
			. " {$row} td{$cover}::before { content: none; }"
			. " {$row} td.column-title, {$row} td{$date}:not(.hidden) { display: block; }"
			. ' }'
		);
	}

	/**
	 * Takes the publish notice out of the list's own address once it's read, as
	 * wp-admin/edit.php does with its own, so the browser's address bar, the list's links and the
	 * address its form goes back to after the next bulk action don't keep it. The notice reads it
	 * from $_GET. Hooked to load-edit.php.
	 */
	public static function forget_notices(): void {
		if ( self::is_session_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( array_values( self::PUBLISHED ) );
		}
	}

	/**
	 * Whether wp-admin's screen is All Sessions. Off wp-admin there's no screen.
	 */
	private static function is_session_list(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'edit-' . Sessions::POST_TYPE === $screen->id;
	}

	/**
	 * Puts the list's bulk actions in order: Publish, for those who may, then WordPress's Move to
	 * Trash. There's no Bulk edit, as a session changes in its editor, and no Move to draft: that's
	 * in the editor too. The Trash keeps only WordPress's own. Hooked to
	 * bulk_actions-edit-creel_session.
	 *
	 * @param array<string, string|array<string, string>> $actions The bulk actions, by value.
	 * @return array<string, string|array<string, string>> The actions.
	 */
	public static function add_bulk_actions( array $actions ): array {
		unset( $actions['edit'] );
		if ( 'trash' === self::filter_sent( 'post_status' ) || ! current_user_can( Permissions::EDIT_SESSIONS ) ) {
			return $actions;
		}

		return array( self::PUBLISH => __( 'Publish', 'creel' ) ) + $actions;
	}

	/**
	 * Publishes the sessions ticked that can be, then goes back to the list saying so. A session's
	 * catches stay as they are: its draft catches stay drafts. wp-admin/edit.php has checked the
	 * form's nonce. Hooked to handle_bulk_actions-edit-creel_session.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function publish_ticked( string $back_to, string $action, array $post_ids ): string {
		if ( self::PUBLISH !== $action ) {
			return $back_to;
		}
		if ( ! current_user_can( Permissions::EDIT_SESSIONS ) ) {
			wp_die( esc_html__( 'You can\'t publish fishing sessions.', 'creel' ), 403 );
		}

		$published = 0;
		$stayed    = array();
		foreach ( array_map( 'intval', $post_ids ) as $session_id ) {
			if ( ! Sessions::is_unpublished( $session_id ) || ! current_user_can( 'edit_post', $session_id ) ) {
				continue;
			}
			if ( true === Sessions::publish( $session_id ) ) {
				++$published;
			} else {
				$stayed[] = $session_id;
			}
		}

		return add_query_arg(
			array(
				self::PUBLISHED['sessions'] => $published,
				self::PUBLISHED['stayed']   => implode( ',', $stayed ),
			),
			remove_query_arg( array_values( self::PUBLISHED ), $back_to )
		);
	}

	/**
	 * Says what publishing did, at the top of All Sessions: how many sessions it published, and why
	 * each that stayed a draft couldn't be published, linked to its editor. Hooked to admin_notices.
	 */
	public static function render_published_notice(): void {
		if ( ! self::is_session_list() || '' === self::filter_sent( self::PUBLISHED['sessions'] ) ) {
			return;
		}

		$published = absint( self::filter_sent( self::PUBLISHED['sessions'] ) );
		$stayed    = array();
		foreach ( array_filter( array_map( 'absint', explode( ',', self::filter_sent( self::PUBLISHED['stayed'] ) ) ) ) as $session_id ) {
			if ( Sessions::POST_TYPE === get_post_type( $session_id ) ) {
				$title    = Record_Editor_Screen::session_title( $session_id );
				$link     = current_user_can( 'edit_post', $session_id ) ? get_edit_post_link( $session_id, 'url' ) : '';
				$stayed[] = sprintf(
					/* translators: 1: a fishing session's title, linked to its editor. 2: what it lacks, such as "it needs a date". */
					esc_html__( '%1$s stayed a draft: %2$s.', 'creel' ),
					$link ? sprintf( '<a href="%s">%s</a>', esc_url( $link ), esc_html( $title ) ) : esc_html( $title ),
					esc_html( Sessions::missing_to_publish( $session_id ) ? __( 'it needs a date', 'creel' ) : __( 'it couldn\'t be published', 'creel' ) )
				);
			}
		}

		if ( $published ) {
			wp_admin_notice(
				/* translators: %d: how many fishing sessions, such as 3. */
				esc_html( sprintf( _n( '%d fishing session published.', '%d fishing sessions published.', $published, 'creel' ), $published ) ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( ! $stayed ) {
			wp_admin_notice( esc_html__( 'Nothing to publish: the sessions ticked are published already.', 'creel' ), array( 'type' => 'info' ) );
		}

		if ( $stayed ) {
			wp_admin_notice(
				'<p>' . implode( '</p><p>', $stayed ) . '</p>',
				array(
					'type'           => 'warning',
					'dismissible'    => true,
					'paragraph_wrap' => false,
				)
			);
		}
	}

	/**
	 * Puts the list's columns in order: Cover, Title, Location, Catches, Species, Date and Comments.
	 * No published date: a session's is when it was fished, which Date shows in the session's own
	 * time. Hooked to manage_creel_session_posts_columns.
	 *
	 * @param array<string, string> $columns The columns, by name, their headings as HTML.
	 * @return array<string, string> The columns.
	 */
	public static function change_columns( array $columns ): array {
		$ours = array(
			// Read as part of the title cell, so it has no heading of its own but for screen readers.
			self::COLUMNS['cover']   => '<span class="screen-reader-text">' . esc_html__( 'Cover', 'creel' ) . '</span>',
			self::COLUMNS['catches'] => esc_html__( 'Catches', 'creel' ),
			self::COLUMNS['species'] => esc_html__( 'Species', 'creel' ),
			self::COLUMNS['date']    => esc_html__( 'Date', 'creel' ),
		);
		$columns[ 'taxonomy-' . Locations::TAXONOMY ] = esc_html__( 'Location', 'creel' );
		unset( $columns['date'] );

		$in_order = array();
		foreach ( array( 'cb', self::COLUMNS['cover'], 'title', 'taxonomy-' . Locations::TAXONOMY, self::COLUMNS['catches'], self::COLUMNS['species'], self::COLUMNS['date'] ) as $name ) {
			if ( isset( $ours[ $name ] ) || isset( $columns[ $name ] ) ) {
				$in_order[ $name ] = $ours[ $name ] ?? $columns[ $name ];
			}
		}

		// Comments last, after any column another plugin adds.
		return $in_order + array_diff_key( $columns, array( 'comments' => '' ) ) + array_intersect_key( $columns, array( 'comments' => '' ) );
	}

	/**
	 * Lets Date sort the list, newest first on the first click, and marks the list as sorted by it
	 * when no other order is picked (see filter_and_order()). Hooked to
	 * manage_edit-creel_session_sortable_columns.
	 *
	 * @param array<string, string|array<int, string|bool>> $sortable The sortable columns, as WP_List_Table takes them.
	 * @return array<string, string|array<int, string|bool>> The columns.
	 */
	public static function make_date_sortable( array $sortable ): array {
		unset( $sortable['date'] );
		// A session's post date is its start (see Sessions::derive_post_fields()).
		$sortable[ self::COLUMNS['date'] ] = array( 'date', true, __( 'Date', 'creel' ), __( 'Table ordered by when the session was fished.', 'creel' ), 'desc' );

		return $sortable;
	}

	/**
	 * Prints the list's location filter, after WordPress's month. It lists the journal's
	 * locations, as All Catches' does, and isn't shown while there are none. Hooked to
	 * restrict_manage_posts.
	 *
	 * @param string $post_type The list's post type.
	 */
	public static function render_filters( string $post_type ): void {
		$locations = array();
		foreach ( Sessions::POST_TYPE === $post_type ? Locations::all() : array() as $location ) {
			// By slug, as WordPress's own query var and the Location column's links take it.
			$locations[ $location->slug ] = Locations::plain_name( $location );
		}
		if ( ! $locations ) {
			return;
		}

		$picked = self::filter_sent( Locations::TAXONOMY );
		?>
		<label class="screen-reader-text" for="creel-filter-<?php echo esc_attr( Locations::TAXONOMY ); ?>"><?php esc_html_e( 'Filter by location', 'creel' ); ?></label>
		<select id="creel-filter-<?php echo esc_attr( Locations::TAXONOMY ); ?>" name="<?php echo esc_attr( Locations::TAXONOMY ); ?>">
			<option value=""><?php esc_html_e( 'All locations', 'creel' ); ?></option>
			<?php foreach ( $locations as $slug => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $slug ); ?>" <?php selected( $picked, (string) $slug ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Lists the sessions newest first unless another order is picked, in every view: WordPress's
	 * Drafts view would put the draft edited last first. WordPress filters by month and location
	 * itself. Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function filter_and_order( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::is_session_list() ) {
			return;
		}

		// The rows this query lists are counted afresh.
		self::$tallies = array();
		if ( '' === self::filter_sent( 'orderby' ) ) {
			$query->set(
				'orderby',
				array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				)
			);
		}
	}

	/**
	 * A filter's value as the list's form or address sent it, or ''.
	 *
	 * @param string $field The filter's field.
	 */
	private static function filter_sent( string $field ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtering a list changes nothing.
		return isset( $_GET[ $field ] ) && is_string( $_GET[ $field ] ) ? sanitize_text_field( wp_unslash( $_GET[ $field ] ) ) : '';
	}

	/**
	 * Prints a session's cell in one of creel's columns. Hooked to
	 * manage_creel_session_posts_custom_column.
	 *
	 * @param string $column     The column.
	 * @param int    $session_id The row's session.
	 */
	public static function render_column( string $column, int $session_id ): void {
		if ( ! in_array( $column, self::COLUMNS, true ) || Sessions::POST_TYPE !== get_post_type( $session_id ) ) {
			return;
		}

		$cell = match ( $column ) {
			self::COLUMNS['cover']   => self::cover_cell( $session_id ),
			self::COLUMNS['catches'] => self::catches_cell( $session_id ),
			self::COLUMNS['species'] => self::species_cell( $session_id ),
			default                  => self::date_cell( Sessions::get( $session_id ) ),
		};

		echo $cell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell's HTML is escaped as it's made.
	}

	/**
	 * A session's cover, small, beside its title, as lists and cards show it (see
	 * Public_View::session_cover()), or nothing for a session with none.
	 *
	 * @param int $session_id The session's ID.
	 * @return string The cell's HTML.
	 */
	private static function cover_cell( int $session_id ): string {
		$cover = Public_View::session_cover( $session_id );
		if ( ! $cover ) {
			return '';
		}

		$image = wp_get_attachment_image( $cover, array( 48, 48 ), false, array( 'alt' => '' ) );
		$link  = current_user_can( 'edit_post', $session_id ) && 'trash' !== get_post_status( $session_id ) ? get_edit_post_link( $session_id, 'url' ) : '';

		// It opens the editor as the title beside it does, which screen readers and the keyboard take instead.
		return $link ? sprintf( '<a href="%s" tabindex="-1" aria-hidden="true">%s</a>', esc_url( $link ), $image ) : $image;
	}

	/**
	 * How many catches a session holds, noting its drafts, such as "5, 2 drafts", linked to All
	 * Catches filtered to the session.
	 *
	 * @param int $session_id The session's ID.
	 * @return string The cell's HTML.
	 */
	private static function catches_cell( int $session_id ): string {
		$tally = self::tally_of( $session_id );
		if ( ! $tally['catches'] ) {
			return esc_html( number_format_i18n( 0 ) );
		}

		$count = $tally['drafts']
			? sprintf(
				/* translators: 1: how many catches a fishing session holds, such as 5. 2: how many of them are drafts, such as 2. */
				_n( '%1$s, %2$s draft', '%1$s, %2$s drafts', $tally['drafts'], 'creel' ),
				number_format_i18n( $tally['catches'] ),
				number_format_i18n( $tally['drafts'] )
			)
			: number_format_i18n( $tally['catches'] );
		$link = add_query_arg(
			array(
				'post_type'                       => Catches::POST_TYPE,
				Catch_List_Screen::SESSION_FILTER => $session_id,
			),
			admin_url( 'edit.php' )
		);

		return sprintf( '<a href="%s">%s</a>', esc_url( $link ), esc_html( $count ) );
	}

	/**
	 * What a session's catches were, drafts included: how many of each species, most first, such
	 * as "3 Smallmouth Bass, 2 Yellow Perch".
	 *
	 * @param int $session_id The session's ID.
	 * @return string The cell's HTML.
	 */
	private static function species_cell( int $session_id ): string {
		$caught = array();
		foreach ( self::tally_of( $session_id )['species'] as $species_id => $count ) {
			$species = Species::get( $species_id );
			if ( $species ) {
				$caught[] = array(
					'count' => $count,
					'name'  => $species->name,
				);
			}
		}
		if ( ! $caught ) {
			return self::empty_cell( __( 'No species', 'creel' ) );
		}

		// Most first, then by name.
		usort( $caught, static fn( array $one, array $other ): int => array( $other['count'], $one['name'] ) <=> array( $one['count'], $other['name'] ) );

		return esc_html(
			implode(
				wp_get_list_item_separator(),
				array_map(
					/* translators: 1: how many of a species were caught, such as 3. 2: the species, such as Smallmouth Bass. */
					static fn( array $each ): string => sprintf( __( '%1$s %2$s', 'creel' ), number_format_i18n( $each['count'] ), $each['name'] ),
					$caught
				)
			)
		);
	}

	/**
	 * When a session ran, by the clock where it was fished: its date, and its start and end times
	 * if it has them, such as "June 14, 2026, 5:45 am to 9:30 am".
	 *
	 * @param Session_Fields $fields The session.
	 * @return string The cell's HTML.
	 */
	private static function date_cell( Session_Fields $fields ): string {
		return '' !== $fields->local_date ? esc_html( Record_Editor_Screen::times_label( $fields ) ) : self::empty_cell( __( 'No date', 'creel' ) );
	}

	/**
	 * A session's counts (see Catches::tally_by_session()), counted with every other row the list
	 * shows the first time one is asked for.
	 *
	 * @param int $session_id The session's ID.
	 * @return array{catches: int, drafts: int, species: array<int, int>} Its counts.
	 */
	private static function tally_of( int $session_id ): array {
		global $wp_query;

		if ( ! isset( self::$tallies[ $session_id ] ) ) {
			$listed        = $wp_query instanceof \WP_Query ? array_map( static fn( \WP_Post|int $post ): int => is_int( $post ) ? $post : $post->ID, $wp_query->posts ) : array();
			self::$tallies = Catches::tally_by_session( array( ...$listed, $session_id ) );
		}

		return self::$tallies[ $session_id ];
	}

	/**
	 * An empty cell, as WordPress's own columns draw one: a dash, and what it means for screen readers.
	 *
	 * @param string $meaning What the empty cell means, such as No date.
	 * @return string The cell's HTML.
	 */
	private static function empty_cell( string $meaning ): string {
		return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html( $meaning ) . '</span>';
	}
}
