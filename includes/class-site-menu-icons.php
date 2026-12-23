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
 *
 * Each menu block (WordPress's Navigation block) has an Icons panel of its own, so the header's bar
 * and the phone menu can differ: whether its items' icons show, their size, the gap after them and
 * their place, before the words or above them. Those settings are the block's, saved where it is
 * (a template part, a page), and reach its items through block context. A phone menu of its own
 * (an overlay template part) is drawn inside the header's menu block, so its items' icons can't
 * take theirs from the classes of the menu block round them: each item's icon carries its own.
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
	 * The menu block that holds a menu's items: WordPress's Navigation block.
	 */
	public const MENU_BLOCK = 'core/navigation';

	/**
	 * The settings of each menu block's Icons panel: Show icons, Icon size and Gap (in % of the
	 * text), and Position. Saved in templates and pages, so never renamed or removed.
	 */
	public const SHOW     = 'creelShowIcons';
	public const SIZE     = 'creelIconSize';
	public const GAP      = 'creelIconGap';
	public const POSITION = 'creelIconPosition';

	/**
	 * Each of those settings as a block attribute, with its default.
	 */
	private const MENU_SETTINGS = array(
		self::SHOW     => array(
			'type'    => 'boolean',
			'default' => true,
		),
		self::SIZE     => array(
			'type'    => 'number',
			'minimum' => 75,
			'maximum' => 200,
			'default' => 100,
		),
		self::GAP      => array(
			'type'    => 'number',
			'minimum' => 0,
			'maximum' => 100,
			'default' => 45,
		),
		self::POSITION => array(
			'type'    => 'string',
			'enum'    => array( 'before', 'above' ),
			'default' => 'before',
		),
	);

	/**
	 * The class each menu icon has, beside creel-icon, and the one an icon above its words has too.
	 */
	private const ICON_CLASS  = 'creel-menu-icon';
	private const ABOVE_CLASS = 'creel-menu-icon-above';

	/**
	 * Gives WordPress's menu items their icon setting, and menu blocks their Icons panel's settings,
	 * on the server, so they render and validate. A menu block hands its settings to its items as
	 * block context, under their own names: WordPress gives a menu's items, when they come from a
	 * saved menu, all of its menu block's settings as context. Hooked to register_block_type_args.
	 *
	 * @param array<string, mixed> $args       The block type's settings.
	 * @param string               $block_type The block type's name, such as core/navigation-link.
	 * @return array<string, mixed>
	 */
	public static function add_settings( array $args, string $block_type ): array {
		$args['attributes'] = is_array( $args['attributes'] ?? null ) ? $args['attributes'] : array();

		if ( in_array( $block_type, self::LINK_BLOCKS, true ) ) {
			$args['attributes'][ self::ATTRIBUTE ] = array(
				'type'    => 'string',
				'default' => '',
			);
			$args['uses_context']                  = array_values( array_unique( array_merge( (array) ( $args['uses_context'] ?? array() ), array_keys( self::MENU_SETTINGS ) ) ) );
		} elseif ( self::MENU_BLOCK === $block_type ) {
			$args['attributes']      += self::MENU_SETTINGS;
			$args['provides_context'] = (array) ( $args['provides_context'] ?? array() ) + array_combine( array_keys( self::MENU_SETTINGS ), array_keys( self::MENU_SETTINGS ) );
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
	 * @param string               $html     The item's HTML.
	 * @param array<string, mixed> $block    The item's block, with its settings.
	 * @param \WP_Block|null       $instance The item, with its menu block's settings as context.
	 * @return string
	 */
	public static function add_icon( string $html, array $block, ?\WP_Block $instance = null ): string {
		$menu = self::menu_settings( $instance ? $instance->context : array() );
		$name = $block['attrs'][ self::ATTRIBUTE ] ?? '';
		$icon = $menu[ self::SHOW ] && is_string( $name ) ? Icons::svg( $name ) : '';
		if ( '' === $icon ) {
			return $html;
		}

		$svg = new \WP_HTML_Tag_Processor( $icon );
		$svg->next_tag();
		$svg->add_class( self::ICON_CLASS );
		if ( 'above' === $menu[ self::POSITION ] ) {
			$svg->add_class( self::ABOVE_CLASS );
		}
		// Its size and gap in ems, so both scale with the menu's text (blocks/look.css), after its own
		// colours, which Colour draws it in.
		$colours = $svg->get_attribute( 'style' );
		$svg->set_attribute(
			'style',
			( is_string( $colours ) && '' !== trim( $colours ) ? rtrim( trim( $colours ), ';' ) . ';' : '' )
				. sprintf( '--creel-menu-icon-size:%sem;--creel-menu-icon-gap:%sem', self::ems( $menu[ self::SIZE ] ), self::ems( $menu[ self::GAP ] ) )
		);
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

	/**
	 * A menu block's Icons panel settings, as its items get them in their context: each a valid
	 * value, or its default.
	 *
	 * @param array<string, mixed> $context An item's context.
	 * @return array{creelShowIcons: bool, creelIconSize: float, creelIconGap: float, creelIconPosition: string}
	 */
	private static function menu_settings( array $context ): array {
		$in_range = static function ( string $setting ) use ( $context ): float {
			$schema = self::MENU_SETTINGS[ $setting ];
			$value  = $context[ $setting ] ?? null;

			return is_numeric( $value ) ? max( (float) $schema['minimum'], min( (float) $schema['maximum'], (float) $value ) ) : (float) $schema['default'];
		};

		return array(
			self::SHOW     => false !== ( $context[ self::SHOW ] ?? true ),
			self::SIZE     => $in_range( self::SIZE ),
			self::GAP      => $in_range( self::GAP ),
			self::POSITION => in_array( $context[ self::POSITION ] ?? null, self::MENU_SETTINGS[ self::POSITION ]['enum'], true ) ? $context[ self::POSITION ] : self::MENU_SETTINGS[ self::POSITION ]['default'],
		);
	}

	/**
	 * A share of the text, in ems: 45 (%) is 0.45.
	 *
	 * @param float $percent The share, in %.
	 */
	private static function ems( float $percent ): string {
		return (string) round( $percent / 100, 4 );
	}
}
