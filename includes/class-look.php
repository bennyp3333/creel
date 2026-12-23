<?php
/**
 * Look class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The public look every one of creel's card blocks shares (decided in #90):
 * - the card styles, as block styles: Tint (the default), Outline and Accent;
 * - the shared stylesheet, blocks/look.css: the cards, chips (see chip()), fact cards' tiles (see
 *   Fact_Tiles), and creel's icons (see Icons), on its blocks and in the site's menus (see
 *   Site_Menu_Icons);
 * - the icon style and icon colour Settings › creel sets, printed once a page as CSS custom
 *   properties, with the theme's accent, base and heading font that the cards take.
 *
 * Every tint, line and hairline is mixed from the text colour, so a card reads on light and dark
 * styles alike.
 */
final class Look {

	/**
	 * The shared stylesheet's handle, which each card block's and gear block's block.json lists in
	 * its style: the gear blocks draw their gear in its rows.
	 */
	public const STYLE = 'creel-look';

	/**
	 * Tint, the default card style: a faint tint of the text colour, with no border.
	 */
	public const TINT = 'tint';

	/**
	 * Outline: see-through, with a hairline in the text colour.
	 */
	public const OUTLINE = 'outline';

	/**
	 * Accent: the card's header filled with the theme's accent colour, its text in the theme's base colour.
	 */
	public const ACCENT = 'accent';

	/**
	 * creel's blocks that offer the card styles: those drawn as cards, and the lists.
	 * - A card block is a .creel-card, or holds one under its heading, or Species details' photo,
	 *   or several, as the Gear list and the Gear card's tiles do (see card_attributes()), with a
	 *   card's header in .creel-card-head.
	 * - The Catch list's List display is one, its rows the card; its Photo cards aren't, nor are
	 *   the Session list's. A list's filters and Load more take the style picked, from the class
	 *   on its wrapper (blocks/look.css, blocks/catch-list/style.css).
	 * - The Fishing session block's card is its link card to the session, a chip under its heading,
	 *   which takes the style picked from the class on the block's wrapper too, as the Like block's
	 *   button does.
	 */
	public const CARD_BLOCKS = array( 'creel/catch-facts', 'creel/session-details', 'creel/fishing-session', 'creel/gear-used', 'creel/gear-list', 'creel/gear-card', 'creel/species-details', 'creel/conditions', 'creel/stats', 'creel/catch-list', 'creel/session-list', 'creel/like' );

	/**
	 * The ribbon colour Same as icons, the default: Colour's blue with Colour icons, the icon
	 * colour otherwise (see Icons::ribbon()).
	 */
	public const RIBBON_SAME_AS_ICONS = 'icons';

	/**
	 * The ribbon colour Theme accent: the theme's accent colour, whatever the icon style.
	 */
	public const RIBBON_THEME_ACCENT = 'accent';

	/**
	 * The ribbon colour Custom: a colour the angler picks, whatever the icon style.
	 */
	public const RIBBON_CUSTOM = 'custom';

	/**
	 * The ribbon colours, in Settings › creel's order.
	 */
	public const RIBBON_COLOURS = array( self::RIBBON_SAME_AS_ICONS, self::RIBBON_THEME_ACCENT, self::RIBBON_CUSTOM );

	/**
	 * The palette colours that are a theme's accent, the first a theme has.
	 */
	private const ACCENTS = array( 'accent-1', 'accent', 'primary' );

	/**
	 * The palette colours that are a theme's base, the background its text sits on: the first a theme has.
	 */
	private const BASES = array( 'base', 'background' );

	/**
	 * Registers the shared stylesheet and the card styles. Hooked to init.
	 */
	public static function register(): void {
		wp_register_style( self::STYLE, plugins_url( 'blocks/look.css', __DIR__ ), array(), Plugin::release() );

		$styles = array(
			self::TINT    => _x( 'Tint', 'card style', 'creel' ),
			self::OUTLINE => _x( 'Outline', 'card style', 'creel' ),
			self::ACCENT  => _x( 'Accent', 'card style', 'creel' ),
		);
		foreach ( self::CARD_BLOCKS as $block ) {
			foreach ( $styles as $name => $label ) {
				register_block_style(
					$block,
					array(
						'name'       => $name,
						'label'      => $label,
						'is_default' => self::TINT === $name,
					)
				);
			}
		}
	}

	/**
	 * The card style picked on a block: the is-style- class WordPress adds to its className.
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 * @return string Look::TINT, Look::OUTLINE or Look::ACCENT.
	 */
	public static function card_style( array $attributes ): string {
		$class_name = is_string( $attributes['className'] ?? null ) ? $attributes['className'] : '';

		return preg_match( '/(?:^|\s)is-style-(' . self::OUTLINE . '|' . self::ACCENT . ')(?:\s|$)/', $class_name, $style ) ? $style[1] : self::TINT;
	}

	/**
	 * The attributes of a card a block holds under its heading, such as Gear used's: the card
	 * style picked on the block, and the background, text colour, border and padding set on it.
	 *
	 * The block leaves those settings off its own wrapper (its block.json's
	 * __experimentalSkipSerialization) so they go on the card, not round the heading too. They're
	 * turned into classes and styles as WordPress turns them for a wrapper.
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 * @param string               $classes    More classes for the card, such as the Gear page's
	 *                                         creel-gear-combo, or ''.
	 * @return string The card's class and style attributes, escaped.
	 */
	public static function card_attributes( array $attributes, string $classes = '' ): string {
		$settings    = self::card_settings( $attributes );
		$all_classes = trim( 'creel-card is-style-' . self::card_style( $attributes ) . ' ' . $classes . ' ' . $settings['class'] );

		return 'class="' . esc_attr( $all_classes ) . '"' . ( '' === $settings['style'] ? '' : ' style="' . esc_attr( $settings['style'] ) . '"' );
	}

	/**
	 * The background, text colour, border and padding set on a card block, which it leaves off its
	 * own wrapper for its card (see card_attributes()), as classes and styles. A block drawn with
	 * no card in some forms, as the Catch list's Photo cards are, gives them back to its wrapper:
	 * get_block_wrapper_attributes() takes them as they are.
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 * @return array{class: string, style: string} The classes and the CSS, '' for none.
	 */
	public static function card_settings( array $attributes ): array {
		$style = is_array( $attributes['style'] ?? null ) ? $attributes['style'] : array();
		// A palette colour picked on the block: its slug, as the style engine takes it.
		$preset = static fn( string $setting ): ?string => is_string( $attributes[ $setting ] ?? null ) ? 'var:preset|color|' . $attributes[ $setting ] : null;

		$border = is_array( $style['border'] ?? null ) ? $style['border'] : array();
		foreach ( array( 'radius', 'width' ) as $length ) {
			// Blocks saved long ago hold a bare number of pixels.
			if ( is_numeric( $border[ $length ] ?? null ) ) {
				$border[ $length ] .= 'px';
			}
		}
		$border['color'] = $preset( 'borderColor' ) ?? ( $border['color'] ?? null );

		$colours            = wp_style_engine_get_styles(
			array(
				'color' => array(
					'text'       => $preset( 'textColor' ) ?? ( $style['color']['text'] ?? null ),
					'background' => $preset( 'backgroundColor' ) ?? ( $style['color']['background'] ?? null ),
				),
			),
			array( 'convert_vars_to_classnames' => true )
		);
		$border_and_padding = wp_style_engine_get_styles(
			array(
				'border'  => $border,
				'spacing' => array( 'padding' => $style['spacing']['padding'] ?? null ),
			)
		);

		return array(
			'class' => trim( ( $colours['classnames'] ?? '' ) . ' ' . ( $border_and_padding['classnames'] ?? '' ) ),
			'style' => trim( ( $colours['css'] ?? '' ) . ( $border_and_padding['css'] ?? '' ) ),
		);
	}

	/**
	 * A chip (decided in #178 and #182): a rounded link, which blocks/look.css draws in the card
	 * style of the nearest of creel's cards or blocks it's in, or Tint in a block with none. Its
	 * icon leads it, hidden from screen readers as its words say where it goes, and its words are
	 * in a box of their own, where they wrap in a narrow place. Shop links are chips built by
	 * Gear_Html, and the Fishing session block's link card one its render.php builds, as they hold
	 * more. The Like button is a button drawn as a chip (blocks/like/render.php).
	 *
	 * @param string $address    Where it goes.
	 * @param string $words      What it says, such as Load more.
	 * @param string $icon       Its icon's name (see Icons), or '' for none.
	 * @param string $class_name Its own class, such as creel-catch-more-link, or '' for none.
	 * @return string Its HTML.
	 */
	public static function chip( string $address, string $words, string $icon = '', string $class_name = '' ): string {
		return '<a class="' . esc_attr( trim( 'creel-chip ' . $class_name ) ) . '" href="' . esc_url( $address ) . '">' . Icons::svg( $icon ) . '<span>' . esc_html( $words ) . '</span></a>';
	}

	/**
	 * Loads the shared stylesheet on a wp-admin screen, with the look's custom properties and the
	 * theme's colours they name, so creel's icons there take the site's icon style and colour.
	 */
	public static function enqueue_in_admin(): void {
		wp_enqueue_style( self::STYLE );
		self::add_custom_properties();
		wp_enqueue_global_styles_css_custom_properties();
	}

	/**
	 * Puts the look's custom properties on the page with the shared stylesheet, wherever a block
	 * loads it: on the site and in the editors. Hooked to enqueue_block_assets.
	 */
	public static function add_custom_properties(): void {
		// Set rather than added to, so they're printed once however often this runs.
		wp_styles()->add_data( self::STYLE, 'after', array( self::custom_properties() ) );
	}

	/**
	 * The look's CSS custom properties, on the page's root:
	 * - the icon style and colour, with the ribbon colour (see icon_properties());
	 * - for a Custom ribbon colour, --creel-ribbon-in-accent, its colour on an Accent header, which
	 *   hangs other ribbons in the page's colour so they don't vanish into it (see blocks/look.css);
	 * - --creel-accent and --creel-on-accent, the theme's accent and base colours, which the Accent
	 *   card style fills its header and colours its text with, each when the theme has it;
	 * - --creel-heading-font and --creel-heading-weight, the theme's headings', which a card's
	 *   header takes, when the theme sets them.
	 */
	public static function custom_properties(): string {
		$palette       = self::palette();
		$ribbon_colour = Settings::ribbon_colour();
		$ribbon        = self::ribbon_colour_in( $ribbon_colour, $palette );
		$properties    = array( self::icon_properties( Settings::icon_style(), self::icon_colour_in( $palette ), $ribbon ) );
		if ( self::RIBBON_CUSTOM === $ribbon_colour ) {
			$properties[] = "--creel-ribbon-in-accent:{$ribbon}";
		}

		foreach ( array(
			'--creel-accent'    => self::ACCENTS,
			'--creel-on-accent' => self::BASES,
		) as $property => $slugs ) {
			$slug = self::first_in_palette( $slugs, $palette );
			if ( null !== $slug ) {
				$properties[] = $property . ':' . self::preset( $slug );
			}
		}

		$heading = wp_get_global_styles( array( 'elements', 'heading', 'typography' ) );
		foreach ( array(
			'fontFamily' => '--creel-heading-font',
			'fontWeight' => '--creel-heading-weight',
		) as $setting => $property ) {
			$value = self::css_value( $heading[ $setting ] ?? null );
			if ( '' !== $value ) {
				$properties[] = $property . ':' . $value;
			}
		}

		return ':root{' . implode( ';', $properties ) . '}';
	}

	/**
	 * An icon style's custom properties, which creel's icons are drawn in (see blocks/look.css):
	 * - --creel-icon-colour: Line's and Two-tone's lines, dots and tint;
	 * - --creel-icon-ink: Colour's lines and dots, or initial for the icon colour's;
	 * - --creel-icon-fill: the fill regions' paint, none for Line, or initial for each icon's own;
	 * - --creel-icon-solid: the paint of a region drawn solid, as a liked heart is: the icon
	 *   colour, or initial for the icon's own with Colour;
	 * - --creel-ribbon: the colour of the ribbon an icon hangs on (see Icons::ribbon()): the
	 *   ribbon colour picked, or by default Colour's blue, or initial for the icon colour.
	 *
	 * @param string $style  An icon style: Icons::LINE, Icons::TWO_TONE or Icons::COLOUR.
	 * @param string $colour The icon colour, as CSS.
	 * @param string $ribbon The ribbon colour, as CSS (see ribbon_colour()), or '' for the icon
	 *                       style's own, as Same as icons.
	 * @return string The declarations, without braces.
	 */
	public static function icon_properties( string $style, string $colour, string $ribbon = '' ): string {
		$ink    = Icons::COLOUR === $style ? Icons::COLOUR_INK : 'initial';
		$solid  = Icons::COLOUR === $style ? 'initial' : 'currentColor';
		$ribbon = '' !== $ribbon ? $ribbon : ( Icons::COLOUR === $style ? Icons::COLOUR_RIBBON : 'initial' );
		$fill   = array(
			Icons::LINE   => 'none',
			Icons::COLOUR => 'initial',
		)[ $style ] ?? 'color-mix(in srgb,currentColor 24%,transparent)';

		return "--creel-icon-colour:{$colour};--creel-icon-ink:{$ink};--creel-icon-fill:{$fill};--creel-icon-solid:{$solid};--creel-ribbon:{$ribbon}";
	}

	/**
	 * The icon colour, as CSS: the palette colour picked in Settings › creel, or the theme's
	 * accent by default, or if the theme no longer has the colour picked. On a theme with no
	 * accent, the text colour.
	 */
	public static function icon_colour(): string {
		return self::icon_colour_in( self::palette() );
	}

	/**
	 * A ribbon colour as CSS, for icon_properties(): the theme's accent for Theme accent (the text
	 * colour on a theme with none, as icons take), the colour picked for Custom, or '' for Same as
	 * icons, which is the icon style's own.
	 *
	 * @param string $ribbon_colour A ribbon colour: RIBBON_SAME_AS_ICONS, RIBBON_THEME_ACCENT or RIBBON_CUSTOM.
	 */
	public static function ribbon_colour( string $ribbon_colour ): string {
		return self::ribbon_colour_in( $ribbon_colour, self::palette() );
	}

	/**
	 * A ribbon colour as CSS, in a palette (see ribbon_colour()).
	 *
	 * @param string                                             $ribbon_colour A ribbon colour.
	 * @param array<string, array{name: string, colour: string}> $palette       The theme's palette (see palette()).
	 */
	private static function ribbon_colour_in( string $ribbon_colour, array $palette ): string {
		if ( self::RIBBON_THEME_ACCENT === $ribbon_colour ) {
			return self::accent_in( $palette );
		}

		return self::RIBBON_CUSTOM === $ribbon_colour ? Settings::custom_ribbon_colour() : '';
	}

	/**
	 * The theme's accent colour: the first of accent-1, accent and primary its palette has.
	 *
	 * @return string|null Its slug, or null for a theme with none of these.
	 */
	public static function accent(): ?string {
		return self::first_in_palette( self::ACCENTS, self::palette() );
	}

	/**
	 * The theme's palette, with the angler's own colours from the Site Editor's Styles after it.
	 *
	 * @return array<string, array{name: string, colour: string}> Each colour's name and value, by slug, in order.
	 */
	public static function palette(): array {
		$origins = wp_get_global_settings( array( 'color', 'palette' ) );
		$palette = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			foreach ( is_array( $origins[ $origin ] ?? null ) ? $origins[ $origin ] : array() as $colour ) {
				$slug = $colour['slug'] ?? null;
				if ( is_string( $slug ) && '' !== $slug && ! isset( $palette[ $slug ] ) ) {
					$palette[ $slug ] = array(
						'name'   => (string) ( $colour['name'] ?? $slug ),
						'colour' => (string) ( $colour['color'] ?? '' ),
					);
				}
			}
		}

		return $palette;
	}

	/**
	 * The icon colour in a palette, as CSS (see icon_colour()).
	 *
	 * @param array<string, array{name: string, colour: string}> $palette The theme's palette (see palette()).
	 */
	private static function icon_colour_in( array $palette ): string {
		$picked = Settings::icon_colour();

		return array_key_exists( $picked, $palette ) ? self::preset( $picked ) : self::accent_in( $palette );
	}

	/**
	 * The theme's accent colour in a palette, as CSS: the text colour on a theme with none.
	 *
	 * @param array<string, array{name: string, colour: string}> $palette The theme's palette (see palette()).
	 */
	private static function accent_in( array $palette ): string {
		$slug = self::first_in_palette( self::ACCENTS, $palette );

		return null === $slug ? 'currentColor' : self::preset( $slug );
	}

	/**
	 * The first of some colours a palette has.
	 *
	 * @param array<int, string>                                 $slugs   The colours' slugs, in order.
	 * @param array<string, array{name: string, colour: string}> $palette The theme's palette (see palette()).
	 * @return string|null Its slug, or null for a palette with none of them.
	 */
	private static function first_in_palette( array $slugs, array $palette ): ?string {
		$first = current( array_intersect( $slugs, array_keys( $palette ) ) );

		return false === $first ? null : $first;
	}

	/**
	 * A palette colour, as the CSS custom property WordPress prints it as on every page, so it
	 * follows the style the site is in.
	 *
	 * @param string $slug The colour's slug.
	 */
	private static function preset( string $slug ): string {
		return 'var(--wp--preset--color--' . _wp_to_kebab_case( $slug ) . ')';
	}

	/**
	 * A theme.json value as CSS, such as var:preset|font-family|besley as
	 * var(--wp--preset--font-family--besley). Anything that could end the declaration is left out.
	 *
	 * @param mixed $value The value from theme.json.
	 * @return string The CSS, or '' for none.
	 */
	private static function css_value( mixed $value ): string {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( str_starts_with( $value, 'var:' ) ) {
			$value = 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')';
		}

		return preg_match( '/[;{}<>\\\\]/', $value ) ? '' : $value;
	}
}
