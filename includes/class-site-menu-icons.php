<?php
/**
 * Site_Menu_Icons class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Menu icons (decided in #183): one of creel's icons in front of an item of the site's menu, which
 * the angler picks for that item in the Site Editor (src/menu-icons.js). An item has none until one
 * is picked. Not wp-admin's menu icons, which are Menu_Icons.
 *
 * The pick is a setting of WordPress's own link blocks, saved in the menu itself (its wp_navigation
 * post), so every menu block showing that menu shows it. It's registered on the server too, so the
 * link renders with its icon, in the icon style blocks/look.css draws it in.
 */
final class Site_Menu_Icons {

	/**
	 * The setting on each link block that names its icon (see Icons), or '' for none. Saved in
	 * menus, so never renamed or removed.
	 */
	public const ATTRIBUTE = 'creelIcon';

	/**
	 * WordPress's menu items that can have an icon: Page Link and Custom Link, submenus, and Home Link.
	 */
	public const LINK_BLOCKS = array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' );

	/**
	 * The class each menu icon has, beside creel-icon.
	 */
	private const ICON_CLASS = 'creel-menu-icon';

	/**
	 * Gives WordPress's menu items their icon setting, on the server. Hooked to register_block_type_args.
	 *
	 * @param array<string, mixed> $args       The block type's settings.
	 * @param string               $block_type The block type's name, such as core/navigation-link.
	 * @return array<string, mixed>
	 */
	public static function add_setting( array $args, string $block_type ): array {
		if ( in_array( $block_type, self::LINK_BLOCKS, true ) ) {
			$args['attributes']                    = is_array( $args['attributes'] ?? null ) ? $args['attributes'] : array();
			$args['attributes'][ self::ATTRIBUTE ] = array(
				'type'    => 'string',
				'default' => '',
			);
		}

		return $args;
	}

	/**
	 * Loads the Icon panel wherever menus are edited: the block editors and the Site Editor. It's
	 * given every icon creel draws, in its groups, and creel's look to draw them in. Hooked to
	 * enqueue_block_editor_assets.
	 */
	public static function enqueue_editor_assets(): void {
		wp_enqueue_script( Assets::MENU_ICONS );
		wp_add_inline_script( Assets::MENU_ICONS, 'window.creelMenuIcons = ' . wp_json_encode( array( 'groups' => Icons::groups() ) ) . ';', 'before' );
		wp_enqueue_style( Assets::MENU_ICONS );
		Look::enqueue_in_admin();
	}

	/**
	 * Puts a menu item's icon before its words, hidden from screen readers since the words name the
	 * link, and loads creel's look for it. Hooked to render_block of each of LINK_BLOCKS.
	 *
	 * @param string               $html  The item's HTML.
	 * @param array<string, mixed> $block The item's block, with its settings.
	 * @return string
	 */
	public static function add_icon( string $html, array $block ): string {
		$name = $block['attrs'][ self::ATTRIBUTE ] ?? '';
		$icon = is_string( $name ) ? Icons::svg( $name ) : '';
		if ( '' === $icon ) {
			return $html;
		}

		$svg = new \WP_HTML_Tag_Processor( $icon );
		$svg->next_tag();
		$svg->add_class( self::ICON_CLASS );
		$icon = $svg->get_updated_html();

		// The item's own link, or a submenu's button, ahead of any items under it.
		$added = 0;
		$html  = (string) preg_replace_callback(
			'#<(?:a|button)\b[^>]*\bclass="[^"]*\bwp-block-navigation-item__content\b[^"]*"[^>]*>#',
			static fn( array $tag ): string => $tag[0] . $icon,
			$html,
			1,
			$added
		);
		if ( $added ) {
			wp_enqueue_style( Look::STYLE );
		}

		return $html;
	}
}
