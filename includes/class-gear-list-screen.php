<?php
/**
 * Gear_List_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin's Gear list: each item's photo, name (labelled "Retired" while it is), kind and the
 * catches made with it, A to Z, opening on the gear that isn't retired. Filters by kind and by
 * bait or tackle type; a row action and bulk actions that retire gear and un-retire it; and a bulk
 * Move to Trash that leaves gear in use and offers to retire it instead. Edit always opens the gear
 * editor: there's no Quick Edit or Bulk Edit.
 */
final class Gear_List_Screen {

	/**
	 * The admin-post action that retires an item or un-retires it, and its nonce's prefix.
	 */
	public const RETIRE = 'creel_retire_gear';

	/**
	 * The filters' fields: the kind, and the type as its taxonomy and slug, such as
	 * creel_bait_type:soft-plastic.
	 */
	private const KIND_FILTER = 'creel_kind';
	private const TYPE_FILTER = 'creel_type';

	/**
	 * The query argument that picks one of creel's views, and its values: the list opens on the
	 * gear that isn't retired, with the retired gear and all of it beside.
	 */
	private const VIEW    = 'creel_view';
	private const ACTIVE  = 'active';
	private const RETIRED = 'retired';
	private const ALL     = 'all';

	/**
	 * creel's columns in the list, by what they show.
	 */
	private const COLUMNS = array(
		'photo'   => 'creel_photo',
		'kind'    => 'creel_kind',
		'catches' => 'creel_catches',
	);

	/**
	 * The bulk actions that retire the gear ticked, and un-retire it.
	 */
	private const BULK_RETIRE   = 'creel_retire';
	private const BULK_UNRETIRE = 'creel_unretire';

	/**
	 * The query arguments that bring the list back after retiring or un-retiring in bulk, by the
	 * bulk action: how many items changed.
	 */
	private const CHANGED = array(
		self::BULK_RETIRE   => 'creel_retired',
		self::BULK_UNRETIRE => 'creel_unretired',
	);

	/**
	 * The query argument that brings the list back after a bulk Move to Trash left gear in use:
	 * the items' IDs, such as 12,15.
	 */
	private const IN_USE = 'creel_in_use';

	/**
	 * The gear in use this request's bulk Move to Trash left, for the address it goes back to.
	 *
	 * @var int[]
	 */
	private static array $in_use_ticked = array();

	/**
	 * How many catches were made with each item, by its ID, once a row asks (see
	 * catches_made_with()).
	 *
	 * @var array<int, int>|null
	 */
	private static ?array $catch_counts = null;

	/**
	 * Prints the kind and type filters above the list. Hooked to restrict_manage_posts.
	 *
	 * @param string $post_type The post type listed.
	 */
	public static function render_filters( string $post_type ): void {
		if ( Gear::POST_TYPE !== $post_type ) {
			return;
		}

		if ( self::RETIRED === self::view() || self::ALL === self::view() ) {
			// Filtering keeps to the view.
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::VIEW ), esc_attr( self::view() ) );
		}

		$picked_kind = self::filter_sent( self::KIND_FILTER );
		$picked_type = self::filter_sent( self::TYPE_FILTER );
		?>
		<label class="screen-reader-text" for="creel-filter-by-kind"><?php esc_html_e( 'Filter by kind', 'creel' ); ?></label>
		<select id="creel-filter-by-kind" name="<?php echo esc_attr( self::KIND_FILTER ); ?>">
			<option value=""><?php esc_html_e( 'All kinds', 'creel' ); ?></option>
			<?php foreach ( Gear::kind_labels() as $kind => $label ) : ?>
				<option value="<?php echo esc_attr( $kind ); ?>" <?php selected( $picked_kind, $kind ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>

		<label class="screen-reader-text" for="creel-filter-by-type"><?php esc_html_e( 'Filter by type', 'creel' ); ?></label>
		<select id="creel-filter-by-type" name="<?php echo esc_attr( self::TYPE_FILTER ); ?>">
			<option value=""><?php esc_html_e( 'All types', 'creel' ); ?></option>
			<?php
			foreach ( array(
				Gear::BAIT_TYPE   => __( 'Bait types', 'creel' ),
				Gear::TACKLE_TYPE => __( 'Tackle types', 'creel' ),
			) as $taxonomy => $group ) :
				?>
				<optgroup label="<?php echo esc_attr( $group ); ?>">
					<?php foreach ( Gear::types( $taxonomy ) as $type ) : ?>
						<option value="<?php echo esc_attr( $taxonomy . ':' . $type->slug ); ?>" <?php selected( $picked_type, $taxonomy . ':' . $type->slug ); ?>><?php echo esc_html( $type->name ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Lists only the gear of the view, kind and type picked, A to Z by name unless another order is
	 * picked, in every view: WordPress's Drafts view would put the draft edited last first. Hooked
	 * to pre_get_posts.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function filter_and_order( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::is_gear_list() ) {
			return;
		}

		// The rows this query lists are counted afresh.
		self::$catch_counts = null;
		$meta_query         = array();
		$kind               = self::filter_sent( self::KIND_FILTER );
		if ( in_array( $kind, Gear::KINDS, true ) ) {
			$meta_query[] = Gear::of_kind_query( $kind );
		}
		$view = self::view();
		if ( self::ACTIVE === $view || self::RETIRED === $view ) {
			$meta_query[] = Gear::retired_query( self::RETIRED === $view );
		}
		if ( $meta_query ) {
			$query->set( 'meta_query', $meta_query );
		}

		$type = explode( ':', self::filter_sent( self::TYPE_FILTER ), 2 );
		if ( 2 === count( $type ) && in_array( $type[0], array( Gear::BAIT_TYPE, Gear::TACKLE_TYPE ), true ) ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => $type[0],
						'field'    => 'slug',
						'terms'    => $type[1],
					),
				)
			);
		}

		if ( '' === self::filter_sent( 'orderby' ) ) {
			$query->set(
				'orderby',
				array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				)
			);
		}
	}

	/**
	 * Puts creel's views first: Active, which the list opens on, Retired and All, then WordPress's
	 * own by status. A status's view lists its gear, retired or not. Retired shows while there's
	 * none too, so the angler knows where retired gear goes. Hooked to views_edit-creel_gear.
	 *
	 * @param array<string, string> $views The views' links, as HTML, by name.
	 * @return array<string, string> The views.
	 */
	public static function add_views( array $views ): array {
		$active  = Gear::count_in_catalog( false );
		$retired = Gear::count_in_catalog( true );
		$view    = self::view();
		$ours    = array(
			'creel_active'  => array(
				self::ACTIVE,
				$active,
				/* translators: %s: how many gear items aren't retired, such as 12. */
				_n( 'Active <span class="count">(%s)</span>', 'Active <span class="count">(%s)</span>', $active, 'creel' ),
			),
			'creel_retired' => array(
				self::RETIRED,
				$retired,
				/* translators: %s: how many gear items are retired, such as 3. */
				_n( 'Retired <span class="count">(%s)</span>', 'Retired <span class="count">(%s)</span>', $retired, 'creel' ),
			),
			// In WordPress's own All's place.
			'all'           => array(
				self::ALL,
				$active + $retired,
				/* translators: %s: how many gear items there are, retired or not, such as 15. */
				_n( 'All <span class="count">(%s)</span>', 'All <span class="count">(%s)</span>', $active + $retired, 'creel' ),
			),
		);

		$links = array();
		$list  = admin_url( 'edit.php?post_type=' . Gear::POST_TYPE );
		foreach ( $ours as $name => list( $shows, $count, $label ) ) {
			$links[ $name ] = sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( self::ACTIVE === $shows ? $list : add_query_arg( self::VIEW, $shows, $list ) ),
				$shows === $view ? ' class="current" aria-current="page"' : '',
				sprintf( $label, esc_html( number_format_i18n( $count ) ) )
			);
		}

		return $links + $views;
	}

	/**
	 * Which of creel's views the list shows: Active unless another is picked, or '' for one of
	 * WordPress's views by status. The list's form sends post_status=all from creel's views.
	 */
	private static function view(): string {
		$status = self::filter_sent( 'post_status' );
		if ( '' !== $status && 'all' !== $status ) {
			return '';
		}

		$view = self::filter_sent( self::VIEW );

		return in_array( $view, array( self::RETIRED, self::ALL ), true ) ? $view : self::ACTIVE;
	}

	/**
	 * Lets Name sort the list, A to Z on the first click, and marks the list as sorted by it when
	 * no other order is picked (see filter_and_order()). Hooked to
	 * manage_edit-creel_gear_sortable_columns.
	 *
	 * @param array<string, string|array<int, string|bool>> $sortable The sortable columns, as WP_List_Table takes them.
	 * @return array<string, string|array<int, string|bool>> The columns.
	 */
	public static function make_name_sortable( array $sortable ): array {
		unset( $sortable['date'] );
		$sortable['title'] = array( 'title', false, __( 'Name', 'creel' ), __( 'Table ordered by name.', 'creel' ), 'asc' );

		return $sortable;
	}

	/**
	 * Puts the list's columns in order: Photo, Name, Kind and Catches. No date: when an item was
	 * added says nothing about it. Hooked to manage_creel_gear_posts_columns.
	 *
	 * @param array<string, string> $columns The columns, by name, their headings as HTML.
	 * @return array<string, string> The columns.
	 */
	public static function change_columns( array $columns ): array {
		$ours = array(
			// Read as part of the name's cell, so it has no heading of its own but for screen readers.
			self::COLUMNS['photo']   => '<span class="screen-reader-text">' . esc_html__( 'Photo', 'creel' ) . '</span>',
			'title'                  => esc_html__( 'Name', 'creel' ),
			self::COLUMNS['kind']    => esc_html__( 'Kind', 'creel' ),
			self::COLUMNS['catches'] => esc_html__( 'Catches', 'creel' ),
		);
		unset( $columns['date'] );

		$in_order = isset( $columns['cb'] ) ? array( 'cb' => $columns['cb'] ) : array();

		// Then any column another plugin adds.
		return $in_order + $ours + $columns;
	}

	/**
	 * Prints an item's cell in one of creel's columns. Hooked to
	 * manage_creel_gear_posts_custom_column.
	 *
	 * @param string $column  The column.
	 * @param int    $gear_id The row's item.
	 */
	public static function render_column( string $column, int $gear_id ): void {
		$fields = in_array( $column, self::COLUMNS, true ) ? Gear::get( $gear_id ) : null;
		if ( ! $fields ) {
			return;
		}

		$cell = match ( $column ) {
			self::COLUMNS['photo'] => List_Screens::picture_cell( $fields->photo, $gear_id ),
			self::COLUMNS['kind']  => self::kind_cell( $fields ),
			default                => esc_html( number_format_i18n( self::catches_made_with( $gear_id ) ) ),
		};

		echo $cell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell's HTML is escaped as it's made.
	}

	/**
	 * An item's kind, with its type if it has one, such as "Bait · Soft plastic".
	 *
	 * @param Gear_Fields $fields The item.
	 * @return string The cell's HTML.
	 */
	private static function kind_cell( Gear_Fields $fields ): string {
		$kind = Gear::kind_labels()[ $fields->kind ];

		/* translators: 1: a kind of gear, such as Bait. 2: its type, such as Soft plastic. */
		return esc_html( $fields->type ? sprintf( __( '%1$s · %2$s', 'creel' ), $kind, $fields->type->name ) : $kind );
	}

	/**
	 * How many catches were made with an item, drafts included (see Catches::counts_by_gear()),
	 * every item counted at once the first time a row asks.
	 *
	 * @param int $gear_id The item's ID.
	 */
	private static function catches_made_with( int $gear_id ): int {
		self::$catch_counts ??= Catches::counts_by_gear( true );

		return self::$catch_counts[ $gear_id ] ?? 0;
	}

	/**
	 * Lays out the list's rows: each item's photo just before its name, and at phone width Kind
	 * under it (see List_Screens::lay_out_rows()). Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as edit.php.
	 */
	public static function enqueue_styles( string $hook_suffix ): void {
		if ( 'edit.php' === $hook_suffix && self::is_gear_list() ) {
			List_Screens::lay_out_rows( self::COLUMNS['photo'], self::COLUMNS['kind'] );
		}
	}

	/**
	 * Puts the list's bulk actions in order: Retire and Un-retire, for those who may, then
	 * WordPress's Move to Trash. There's no Bulk edit, as an item changes in its editor. The Trash
	 * keeps only WordPress's own. Hooked to bulk_actions-edit-creel_gear.
	 *
	 * @param array<string, string|array<string, string>> $actions The bulk actions, by value.
	 * @return array<string, string|array<string, string>> The actions.
	 */
	public static function add_bulk_actions( array $actions ): array {
		unset( $actions['edit'] );
		if ( 'trash' === self::filter_sent( 'post_status' ) || ! current_user_can( Permissions::EDIT_GEAR ) ) {
			return $actions;
		}

		return array(
			self::BULK_RETIRE   => __( 'Retire', 'creel' ),
			self::BULK_UNRETIRE => __( 'Un-retire', 'creel' ),
		) + $actions;
	}

	/**
	 * Retires the gear ticked, or un-retires it, then goes back to the list saying how many items
	 * changed. Gear in use retires too: that's what retiring is for. wp-admin/edit.php has checked
	 * the form's nonce. Hooked to handle_bulk_actions-edit-creel_gear.
	 *
	 * @param string $back_to  Where the list goes back to.
	 * @param string $action   The bulk action.
	 * @param int[]  $post_ids The posts ticked.
	 * @return string Where the list goes back to.
	 */
	public static function set_retired_in_bulk( string $back_to, string $action, array $post_ids ): string {
		if ( ! isset( self::CHANGED[ $action ] ) ) {
			return $back_to;
		}
		if ( ! current_user_can( Permissions::EDIT_GEAR ) ) {
			wp_die( esc_html__( 'You can\'t change gear.', 'creel' ), 403 );
		}

		$allowed = array_filter( array_map( 'intval', $post_ids ), static fn( int $gear_id ): bool => current_user_can( 'edit_post', $gear_id ) );
		$changed = self::retire( $allowed, self::BULK_RETIRE === $action );

		return add_query_arg( self::CHANGED[ $action ], $changed, remove_query_arg( array_values( self::CHANGED ), $back_to ) );
	}

	/**
	 * Says what retiring or un-retiring in bulk did, at the top of the Gear list: how many items
	 * changed. Hooked to admin_notices.
	 */
	public static function render_set_retired_notice(): void {
		if ( ! self::is_gear_list() ) {
			return;
		}

		foreach ( self::CHANGED as $action => $field ) {
			if ( '' === self::filter_sent( $field ) ) {
				continue;
			}

			$changed = absint( self::filter_sent( $field ) );
			wp_admin_notice(
				esc_html( self::set_retired_message( $action, $changed ) ),
				$changed ? array(
					'type'        => 'success',
					'dismissible' => true,
				) : array( 'type' => 'info' )
			);
		}
	}

	/**
	 * What retiring or un-retiring in bulk did, such as "3 gear items retired."
	 *
	 * @param string $action  The bulk action.
	 * @param int    $changed How many items changed.
	 */
	private static function set_retired_message( string $action, int $changed ): string {
		if ( self::BULK_RETIRE === $action ) {
			return $changed
				/* translators: %s: how many gear items, such as 3. */
				? sprintf( _n( '%s gear item retired.', '%s gear items retired.', $changed, 'creel' ), number_format_i18n( $changed ) )
				: __( 'Nothing to retire: the gear ticked is retired already.', 'creel' );
		}

		return $changed
			/* translators: %s: how many gear items, such as 3. */
			? sprintf( _n( '%s gear item active again.', '%s gear items active again.', $changed, 'creel' ), number_format_i18n( $changed ) )
			: __( 'Nothing to un-retire: the gear ticked isn\'t retired.', 'creel' );
	}

	/**
	 * Adds View and Retire or Un-retire to an item's row actions, after WordPress's Edit and Trash.
	 * View opens the Gear page, as the gear editor's does, for an item it shows: published and not
	 * retired. Gear has no page of its own. Hooked to post_row_actions.
	 *
	 * @param array<string, string> $actions The row's actions, as links.
	 * @param \WP_Post              $post    The row's post.
	 * @return array<string, string> The actions.
	 */
	public static function add_row_actions( array $actions, \WP_Post $post ): array {
		if ( Gear::POST_TYPE !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$retired   = Gear::get( $post->ID )->retired;
		$gear_page = 'publish' === $post->post_status && ! $retired ? Journal_Pages::address( Journal_Pages::GEAR ) : '';
		if ( $gear_page ) {
			$actions['view'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( $gear_page ),
				/* translators: %s: a gear item's name, such as Glow Grub. */
				esc_attr( sprintf( __( 'View “%s” on the Gear page', 'creel' ), get_the_title( $post ) ) ),
				esc_html__( 'View', 'creel' )
			);
		}

		$actions['creel_retired'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::retire_url( array( $post->ID ), ! $retired ) ),
			esc_html( $retired ? __( 'Un-retire', 'creel' ) : __( 'Retire', 'creel' ) )
		);

		return $actions;
	}

	/**
	 * Labels a retired item "Retired" after its name, as WordPress labels drafts. Hooked to display_post_states.
	 *
	 * @param array<string, string> $states The labels.
	 * @param \WP_Post              $post   The post.
	 * @return array<string, string> The labels.
	 */
	public static function add_states( array $states, \WP_Post $post ): array {
		if ( Gear::POST_TYPE === $post->post_type && Gear::get( $post->ID )->retired ) {
			$states['creel_retired'] = __( 'Retired', 'creel' );
		}

		return $states;
	}

	/**
	 * Retires gear items, or un-retires them, then goes back to the list: a row's item, or the
	 * gear in use a bulk Move to Trash left. Hooked to admin_post_creel_retire_gear.
	 */
	public static function set_retired(): void {
		$gear_ids = isset( $_GET['gear'] ) ? self::ids_in_list( sanitize_text_field( wp_unslash( $_GET['gear'] ) ) ) : array();
		check_admin_referer( self::retire_nonce( $gear_ids ) );
		foreach ( $gear_ids as $gear_id ) {
			if ( Gear::POST_TYPE !== get_post_type( $gear_id ) || ! current_user_can( 'edit_post', $gear_id ) ) {
				wp_die( esc_html__( 'You can\'t change this gear.', 'creel' ), 403 );
			}
		}

		self::retire( $gear_ids, isset( $_GET['retired'] ) && '1' === $_GET['retired'] );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Gear::POST_TYPE ) );
		exit;
	}

	/**
	 * Retires gear items, or un-retires them, through the data layer, leaving out any already so.
	 *
	 * @param int[] $gear_ids The items.
	 * @param bool  $retired  Whether to retire them, or bring them back.
	 * @return int How many changed.
	 */
	private static function retire( array $gear_ids, bool $retired ): int {
		$changed = 0;
		foreach ( $gear_ids as $gear_id ) {
			$fields = Gear::get( $gear_id );
			if ( $fields && $retired !== $fields->retired && true === Gear::update( $gear_id, array( 'retired' => $retired ) ) ) {
				++$changed;
			}
		}

		return $changed;
	}

	/**
	 * Takes the gear in use out of a bulk Move to Trash, which Gear::refuse_deleting_in_use()
	 * refuses: wp-admin/edit.php would stop on an error page at the first, the items before it
	 * trashed and those after it not. The rest go to the Trash, and the list comes back saying
	 * which were left (add_in_use_to_address()). Hooked to load-edit.php, which runs before
	 * edit.php checks the form's nonce and trashes the items in $_REQUEST['post'].
	 */
	public static function keep_in_use_out_of_trash(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- edit.php checks the nonce next, before it trashes anything.
		if ( ! self::is_gear_list() || ! empty( $_REQUEST['filter_action'] )
			|| ! isset( $_REQUEST['action'] ) || 'trash' !== $_REQUEST['action'] || empty( $_REQUEST['post'] ) ) {
			return;
		}

		$ticked = array_map( 'intval', (array) $_REQUEST['post'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		self::$in_use_ticked = array_values( array_filter( $ticked, array( Gear::class, 'is_in_use' ) ) );
		$_REQUEST['post']    = array_values( array_diff( $ticked, self::$in_use_ticked ) );
	}

	/**
	 * Puts the gear in use a bulk Move to Trash left (keep_in_use_out_of_trash()) in the address of
	 * the Gear list it goes back to, for render_in_use_notice(), and takes out any an earlier one
	 * left, so another action doesn't say it again. Hooked to wp_redirect.
	 *
	 * @param string $location Where WordPress goes.
	 * @return string Where it goes.
	 */
	public static function add_in_use_to_address( string $location ): string {
		if ( ! self::is_gear_list() ) {
			return $location;
		}

		$in_use              = self::$in_use_ticked;
		self::$in_use_ticked = array();
		$location            = remove_query_arg( self::IN_USE, $location );

		return $in_use ? add_query_arg( self::IN_USE, implode( ',', $in_use ), $location ) : $location;
	}

	/**
	 * Takes the bulk actions' notices out of the list's own address once they're read, as
	 * wp-admin/edit.php does with its counts, so the browser's address bar, the list's links and
	 * the address its form goes back to after the next bulk action don't keep them: the gear in use
	 * a bulk Move to Trash left, and how many items retiring or un-retiring changed. The notices
	 * read them from $_GET. Hooked to load-edit.php.
	 */
	public static function forget_notices(): void {
		if ( self::is_gear_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( array( self::IN_USE, ...array_values( self::CHANGED ) ) );
		}
	}

	/**
	 * Says which gear in use a bulk Move to Trash left, at the top of the Gear list, with a link
	 * that retires it instead. Hooked to admin_notices.
	 */
	public static function render_in_use_notice(): void {
		if ( ! self::is_gear_list() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says what happened.
		$listed  = isset( $_GET[ self::IN_USE ] ) ? self::ids_in_list( sanitize_text_field( wp_unslash( $_GET[ self::IN_USE ] ) ) ) : array();
		$trashed = isset( $_GET['trashed'] ) ? absint( $_GET['trashed'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$in_use = array_filter( $listed, static fn( int $gear_id ): bool => Gear::is_in_use( $gear_id ) && current_user_can( 'edit_post', $gear_id ) );
		$items  = array_values( array_map( array( Gear::class, 'get' ), $in_use ) );
		if ( ! $items ) {
			return;
		}

		$count   = count( $items );
		$names   = wp_sprintf_l( '%l', array_map( static fn( Gear_Fields $item ): string => $item->name, $items ) );
		$message = $trashed
			/* translators: %s: the gear's names, such as Glow Grub and Deep Crank. */
			? sprintf( _n( '%s wasn\'t moved to the Trash: catches use it.', '%s weren\'t moved to the Trash: catches use them.', $count, 'creel' ), $names )
			/* translators: %s: the gear's names, such as Glow Grub and Deep Crank. */
			: sprintf( __( 'Nothing was moved to the Trash: catches use %s.', 'creel' ), $names );
		$html = esc_html( $message );
		if ( array_filter( $items, static fn( Gear_Fields $item ): bool => ! $item->retired ) ) {
			$retire = self::retire_url( array_map( static fn( Gear_Fields $item ): int => $item->id, $items ), true );
			$html  .= ' <a href="' . esc_url( $retire ) . '">' . esc_html( _n( 'Retire it instead', 'Retire them instead', $count, 'creel' ) ) . '</a>';
		}

		wp_admin_notice(
			$html,
			array(
				'type'        => 'warning',
				'dismissible' => true,
			)
		);
	}

	/**
	 * The address that retires gear items, or un-retires them, in one click (set_retired()), with
	 * a nonce for those items.
	 *
	 * @param int[] $gear_ids The items.
	 * @param bool  $retired  Whether to retire them, or bring them back.
	 */
	private static function retire_url( array $gear_ids, bool $retired ): string {
		$url = add_query_arg(
			array(
				'action'  => self::RETIRE,
				'gear'    => implode( ',', $gear_ids ),
				'retired' => $retired ? '1' : '0',
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, self::retire_nonce( $gear_ids ) );
	}

	/**
	 * The nonce's action that lets set_retired() retire or un-retire these gear items, such as
	 * creel_retire_gear_12,15.
	 *
	 * @param int[] $gear_ids The items.
	 */
	private static function retire_nonce( array $gear_ids ): string {
		return self::RETIRE . '_' . implode( ',', $gear_ids );
	}

	/**
	 * Whether wp-admin's screen is the Gear list. Off wp-admin there's no screen.
	 */
	private static function is_gear_list(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'edit-' . Gear::POST_TYPE === $screen->id;
	}

	/**
	 * The IDs in a list such as 12,15, zeros and anything else left out.
	 *
	 * @param string $ids The list.
	 * @return int[] The IDs.
	 */
	private static function ids_in_list( string $ids ): array {
		return array_values( array_filter( array_map( 'absint', explode( ',', $ids ) ) ) );
	}

	/**
	 * A filter's value as the list's form sent it, or ''.
	 *
	 * @param string $filter The filter's field.
	 */
	private static function filter_sent( string $filter ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtering a list changes nothing.
		return isset( $_GET[ $filter ] ) ? sanitize_text_field( wp_unslash( $_GET[ $filter ] ) ) : '';
	}
}
