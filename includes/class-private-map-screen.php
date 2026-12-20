<?php
/**
 * Private_Map_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Catches › Private map: the angler's own map of every catch with a position, at its exact
 * position, published or not. Its script (src/private-map.js) merges the pins into numbered
 * bubbles, and each pin links to its catch's edit screen.
 *
 * Only those who may see exact positions can open it, and only to them are the positions printed.
 * Nothing of it reaches the site: it's a wp-admin screen, and no public output reads it.
 */
final class Private_Map_Screen {

	/**
	 * The screen's page, as in edit.php?post_type=creel_catch&page=creel-private-map.
	 */
	public const PAGE = 'creel-private-map';

	/**
	 * Adds Private map to the Catches menu, for those who may see exact positions. Hooked to
	 * admin_menu.
	 */
	public static function add_page(): void {
		add_submenu_page(
			self::parent(),
			__( 'Private map', 'creel' ),
			__( 'Private map', 'creel' ),
			Permissions::SEE_EXACT_POSITIONS,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Loads the map's script and style on the screen. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's hook.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		if ( get_plugin_page_hookname( self::PAGE, self::parent() ) === $hook_suffix ) {
			wp_enqueue_script( Assets::PRIVATE_MAP );
			wp_enqueue_style( Assets::PRIVATE_MAP );
		}
	}

	/**
	 * Prints the screen: the map, in the site's look, with every catch's pin, or else how to give a
	 * catch a position. The map's frame is what its full-screen button fills the screen with.
	 */
	public static function render(): void {
		if ( ! current_user_can( Permissions::SEE_EXACT_POSITIONS ) ) {
			return;
		}

		$pins = self::pins();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Private map', 'creel' ); ?></h1>
			<?php if ( ! $pins ) : ?>
				<p><?php esc_html_e( 'No catch has a position yet. Place a catch\'s pin on its Position map, or import photos that say where they were taken.', 'creel' ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Every catch at its exact position, published or not. Only you, and those who may see exact positions, can open this map.', 'creel' ); ?></p>
				<p class="hide-if-js"><?php esc_html_e( 'The private map needs JavaScript.', 'creel' ); ?></p>
				<div class="creel-map-frame hide-if-no-js">
					<div class="creel-map creel-private-map" data-creel-pins="<?php echo esc_attr( (string) wp_json_encode( $pins ) ); ?>" data-creel-look="<?php echo esc_attr( (string) wp_json_encode( Map_Look::private_map( Settings::maps() )->to_script() ) ); ?>"></div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Every catch with a position, as its pin.
	 *
	 * @return array<int, array{latitude: float, longitude: float, title: string, date: string, location: string, cover: string, state: string, link: string}>
	 *         The pins, newest first: where each is, and what its popup says of its catch: its
	 *         title, date, location (even a Hidden one), cover, its state if it isn't published
	 *         (such as Draft), and its edit screen, or '' if the user can't edit it.
	 */
	private static function pins(): array {
		// Read as lists read catches, a few queries for them all, as a journal may hold hundreds.
		$summaries = Catches::summaries( Catches::with_position() );
		$covers    = array();
		foreach ( $summaries as $summary ) {
			$covers[ $summary->id ] = Record_Files::cover( $summary->id );
		}
		_prime_post_caches( array_filter( $covers ), false, true );

		$pins = array();
		foreach ( $summaries as $summary ) {
			$position = Catches::position( $summary->id );
			if ( ! $position ) {
				continue;
			}

			$title  = (string) get_post_field( 'post_title', $summary->id, 'raw' );
			$cover  = $covers[ $summary->id ];
			$status = (string) get_post_status( $summary->id );
			$pins[] = array(
				'latitude'  => $position->latitude,
				'longitude' => $position->longitude,
				'title'     => '' !== $title ? $title : __( '(no title)', 'creel' ),
				'date'      => '' !== $summary->local_date ? Local_Time::date_label( $summary->local_date ) : '',
				'location'  => $summary->location ? Locations::plain_name( $summary->location ) : '',
				'cover'     => $cover ? (string) wp_get_attachment_image_url( $cover, 'thumbnail' ) : '',
				'state'     => 'publish' === $status ? '' : (string) ( get_post_status_object( $status )->label ?? $status ),
				'link'      => (string) get_edit_post_link( $summary->id, 'raw' ),
			);
		}

		return $pins;
	}

	/**
	 * The Catches menu.
	 */
	private static function parent(): string {
		return 'edit.php?post_type=' . Catches::POST_TYPE;
	}
}
