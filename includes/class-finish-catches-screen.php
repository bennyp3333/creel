<?php
/**
 * Finish_Catches_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Catches › Finish catches: every unpublished catch, whether photo import or Add New made it, to
 * fill in and publish, with a count bubble of them on the menu. Its screen is photo import's app
 * (src/photo-import.js), which fills in a catch from the list as it does an upload's.
 */
final class Finish_Catches_Screen {

	/**
	 * The screen's page, as in edit.php?post_type=creel_catch&page=creel-finish.
	 */
	public const PAGE = 'creel-finish';

	/**
	 * Adds Finish catches to the Catches menu, for creel's catch editors, with a count bubble of
	 * the unpublished catches on it and on the Catches menu, which shows while the menu is folded.
	 * Hooked to admin_menu.
	 */
	public static function add_page(): void {
		if ( ! current_user_can( Permissions::EDIT_CATCHES ) ) {
			return;
		}

		$bubble = self::count_bubble( Catches::count_unpublished() );
		add_submenu_page(
			self::parent(),
			__( 'Finish catches', 'creel' ),
			__( 'Finish catches', 'creel' ) . $bubble,
			Permissions::EDIT_CATCHES,
			self::PAGE,
			array( self::class, 'render' )
		);

		global $menu;
		foreach ( (array) $menu as $position => $item ) {
			if ( self::parent() === ( $item[2] ?? '' ) ) {
				$menu[ $position ][0] .= $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress's way to badge a menu, as for Comments.
			}
		}
	}

	/**
	 * Loads the app on the screen. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's hook.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		if ( get_plugin_page_hookname( self::PAGE, self::parent() ) === $hook_suffix ) {
			Photo_Import_Screen::enqueue_app();
		}
	}

	/**
	 * Prints the screen: where the app shows the list, with what the site takes.
	 */
	public static function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Finish catches', 'creel' ); ?></h1>
			<?php Photo_Import_Screen::print_app( 'finish' ); ?>
		</div>
		<?php
	}

	/**
	 * The screen's address, which the last catch's Next on an upload opens.
	 */
	public static function url(): string {
		return add_query_arg( 'page', self::PAGE, admin_url( self::parent() ) );
	}

	/**
	 * A menu's count bubble, as WordPress's own for comments waiting, or none for 0. The screen
	 * keeps it in line with the list once it's read (creel-waiting).
	 *
	 * @param int $count How many catches are unpublished.
	 * @return string The bubble's HTML, with a space before it, or ''.
	 */
	private static function count_bubble( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}

		return sprintf(
			' <span class="awaiting-mod creel-waiting count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( number_format_i18n( $count ) ),
			esc_html(
				sprintf(
					/* translators: %s: how many catches are unpublished, such as 14. */
					_n( '%s unpublished catch', '%s unpublished catches', $count, 'creel' ),
					number_format_i18n( $count )
				)
			)
		);
	}

	/**
	 * The Catches menu.
	 */
	private static function parent(): string {
		return 'edit.php?post_type=' . Catches::POST_TYPE;
	}
}
