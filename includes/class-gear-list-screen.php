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
 * wp-admin's list of gear, the Gear screen: filters by kind and by bait or tackle type, a Kind
 * column, a "Retired" label after a retired item's name, a row action that retires an item, or
 * un-retires it, in one click, and a bulk Move to Trash that leaves gear in use and offers to
 * retire it instead.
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
	 * The list's Kind column.
	 */
	private const KIND_COLUMN = 'creel_kind';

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
	 * Prints the kind and type filters above the list. Hooked to restrict_manage_posts.
	 *
	 * @param string $post_type The post type listed.
	 */
	public static function render_filters( string $post_type ): void {
		if ( Gear::POST_TYPE !== $post_type ) {
			return;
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
	 * Lists only the gear of the kind and type picked. Hooked to pre_get_posts.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function apply_filters( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::is_gear_list() ) {
			return;
		}

		$kind = self::filter_sent( self::KIND_FILTER );
		if ( in_array( $kind, Gear::KINDS, true ) ) {
			$query->set( 'meta_query', array( Gear::of_kind_query( $kind ) ) );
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
	}

	/**
	 * Adds the Kind column after the name. Hooked to manage_creel_gear_posts_columns.
	 *
	 * @param array<string, string> $columns The list's columns.
	 * @return array<string, string> The columns.
	 */
	public static function add_kind_column( array $columns ): array {
		$added = array();
		foreach ( $columns as $column => $label ) {
			$added[ $column ] = $label;
			if ( 'title' === $column ) {
				$added[ self::KIND_COLUMN ] = __( 'Kind', 'creel' );
			}
		}

		return $added;
	}

	/**
	 * Prints an item's kind, with its type if it has one, such as "Bait: Soft plastic". Hooked to
	 * manage_creel_gear_posts_custom_column.
	 *
	 * @param string $column  The column.
	 * @param int    $gear_id The row's item.
	 */
	public static function render_kind_column( string $column, int $gear_id ): void {
		$fields = self::KIND_COLUMN === $column ? Gear::get( $gear_id ) : null;
		if ( ! $fields ) {
			return;
		}

		$kind = Gear::kind_labels()[ $fields->kind ];
		/* translators: 1: a kind of gear, such as Bait. 2: its type, such as Soft plastic. */
		echo esc_html( $fields->type ? sprintf( __( '%1$s: %2$s', 'creel' ), $kind, $fields->type->name ) : $kind );
	}

	/**
	 * Adds Retire or Un-retire to an item's row actions. Hooked to post_row_actions.
	 *
	 * @param array<string, string> $actions The row's actions, as links.
	 * @param \WP_Post              $post    The row's post.
	 * @return array<string, string> The actions.
	 */
	public static function add_row_actions( array $actions, \WP_Post $post ): array {
		if ( Gear::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$retired = Gear::get( $post->ID )->retired;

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

		$retired = isset( $_GET['retired'] ) && '1' === $_GET['retired'];
		foreach ( $gear_ids as $gear_id ) {
			Gear::update( $gear_id, array( 'retired' => $retired ) );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Gear::POST_TYPE ) );
		exit;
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
	 * Takes the gear in use a bulk Move to Trash left out of the list's own address, as
	 * wp-admin/edit.php does with its counts, so the browser's address bar and the list's links
	 * don't keep it. render_in_use_notice() reads it from $_GET. Hooked to load-edit.php.
	 */
	public static function forget_in_use(): void {
		if ( self::is_gear_list() ) {
			$_SERVER['REQUEST_URI'] = remove_query_arg( self::IN_USE );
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
