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
 * column, a "Retired" label after a retired item's name, and a row action that retires an item,
 * or un-retires it, in one click.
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
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_admin() || ! $query->is_main_query() || ! $screen || 'edit-' . Gear::POST_TYPE !== $screen->id ) {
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
		$url     = add_query_arg(
			array(
				'action'  => self::RETIRE,
				'gear'    => $post->ID,
				'retired' => $retired ? '0' : '1',
			),
			admin_url( 'admin-post.php' )
		);

		$actions['creel_retired'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( wp_nonce_url( $url, self::RETIRE . '_' . $post->ID ) ),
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
	 * Retires an item, or un-retires it, then goes back to the list. Hooked to admin_post_creel_retire_gear.
	 */
	public static function set_retired(): void {
		$gear_id = isset( $_GET['gear'] ) ? absint( $_GET['gear'] ) : 0;
		check_admin_referer( self::RETIRE . '_' . $gear_id );
		if ( Gear::POST_TYPE !== get_post_type( $gear_id ) || ! current_user_can( 'edit_post', $gear_id ) ) {
			wp_die( esc_html__( 'You can\'t change this gear.', 'creel' ), 403 );
		}

		Gear::update( $gear_id, array( 'retired' => isset( $_GET['retired'] ) && '1' === $_GET['retired'] ) );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Gear::POST_TYPE ) );
		exit;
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
