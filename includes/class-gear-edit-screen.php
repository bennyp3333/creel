<?php
/**
 * Gear_Edit_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A gear item's edit screen: WordPress's classic edit screen, with the name as the title, the
 * photo in WordPress's featured image box (labelled Photo), and creel's Kind, Note and Shop links
 * boxes, with a Retired tick by Publish.
 *
 * WordPress saves the form itself (name, photo and status). creel's fields are declared to the
 * data layer just before. Without JavaScript every field shows, and the form holds one empty shop
 * link to fill in; the screen's script shows only the fields of the kind picked, adds and removes
 * shop links, and ticks "Affiliate link" as an address is typed (src/gear-edit.js).
 */
final class Gear_Edit_Screen {

	/**
	 * The name and action of the nonce that proves the boxes' fields came from this screen.
	 */
	private const NONCE = 'creel_gear_nonce';

	/**
	 * The Kind box's kind field.
	 */
	private const KIND_FIELD = 'creel_gear_kind';

	/**
	 * The Kind box's type fields, by the kind they're for.
	 */
	private const TYPE_FIELDS = array(
		'bait'   => 'creel_bait_type',
		'tackle' => 'creel_tackle_type',
	);

	/**
	 * The Note box's field.
	 */
	private const NOTE_FIELD = 'creel_gear_note';

	/**
	 * The Shop links box's rows: a list of shop, address and affiliate.
	 */
	private const LINKS_FIELD = 'creel_shop_links';

	/**
	 * The Retired tick, by Publish.
	 */
	private const RETIRED_FIELD = 'creel_retired';

	/**
	 * Says what an item's title box is for. Hooked to enter_title_here.
	 *
	 * @param string   $placeholder The title box's placeholder.
	 * @param \WP_Post $post        The post being edited.
	 */
	public static function title_placeholder( string $placeholder, \WP_Post $post ): string {
		return Gear::POST_TYPE === $post->post_type ? __( 'Name, such as 7\' Medium Spinning Rod', 'creel' ) : $placeholder;
	}

	/**
	 * Adds creel's boxes to a gear item's edit screen. Hooked to add_meta_boxes_creel_gear.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box( 'creel-gear-kind', __( 'Kind', 'creel' ), array( self::class, 'render_kind_box' ), Gear::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-gear-note', __( 'Note', 'creel' ), array( self::class, 'render_note_box' ), Gear::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'creel-gear-shop-links', __( 'Shop links', 'creel' ), array( self::class, 'render_shop_links_box' ), Gear::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Prints the Kind box: the kind, a bait's or tackle's type, and a combo's parts.
	 *
	 * @param \WP_Post $post The item.
	 */
	public static function render_kind_box( \WP_Post $post ): void {
		$fields = Gear::get( $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div class="creel-gear-kind-box">
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Kind', 'creel' ); ?></legend>
				<?php foreach ( Gear::kind_labels() as $kind => $label ) : ?>
					<label style="margin-right: 1em; white-space: nowrap;">
						<input type="radio" name="<?php echo esc_attr( self::KIND_FIELD ); ?>" value="<?php echo esc_attr( $kind ); ?>" <?php checked( $fields->kind, $kind ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<?php
			self::render_type_field( 'bait', __( 'Bait type', 'creel' ), $fields );
			self::render_type_field( 'tackle', __( 'Tackle type', 'creel' ), $fields );
			?>

			<div class="creel-gear-for-kind" data-creel-kind="combo">
				<p class="description"><?php esc_html_e( 'A combo is any of a rod, a reel, a main line and a leader, picked from your gear. For combos only.', 'creel' ); ?></p>
				<?php
				foreach ( Gear::part_labels() as $part => $label ) {
					self::render_part_field( $part, $label, $fields );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints a type field: a name, picked from the kind's types or typed to add one.
	 *
	 * @param string      $kind   bait or tackle.
	 * @param string      $label  The field's label.
	 * @param Gear_Fields $fields The item.
	 */
	private static function render_type_field( string $kind, string $label, Gear_Fields $fields ): void {
		$taxonomy = (string) Gear::type_taxonomy( $kind );
		$field    = self::TYPE_FIELDS[ $kind ];
		?>
		<p class="creel-gear-for-kind" data-creel-kind="<?php echo esc_attr( $kind ); ?>">
			<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input type="text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $fields->type && $fields->type->taxonomy === $taxonomy ? $fields->type->name : '' ); ?>" list="<?php echo esc_attr( $field . '-list' ); ?>" autocomplete="off" aria-describedby="<?php echo esc_attr( $field . '-help' ); ?>">
			<datalist id="<?php echo esc_attr( $field . '-list' ); ?>">
				<?php foreach ( Gear::types( $taxonomy ) as $type ) : ?>
					<option value="<?php echo esc_attr( $type->name ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<span class="description" id="<?php echo esc_attr( $field . '-help' ); ?>">
				<?php
				echo esc_html(
					'bait' === $kind
						? __( 'For baits only. Pick a type, or type a new one to add it.', 'creel' )
						: __( 'For terminal tackle only. Pick a type, or type a new one to add it.', 'creel' )
				);
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Prints one of a combo's part fields: a pick list of the current gear of that part's kind.
	 *
	 * @param string      $part   rod, reel, main_line or leader.
	 * @param string      $label  The field's label.
	 * @param Gear_Fields $fields The item.
	 */
	private static function render_part_field( string $part, string $label, Gear_Fields $fields ): void {
		$picked  = $fields->parts()[ $part ];
		$offered = Gear::of_kind( Gear::PARTS[ $part ] );
		// A part retired since it was picked stays picked.
		$offered_ids = array_map( static fn( Gear_Fields $item ): int => $item->id, $offered );
		if ( $picked && ! in_array( $picked, $offered_ids, true ) && Gear::get( $picked ) ) {
			$offered[] = Gear::get( $picked );
		}
		$field = 'creel_' . $part;
		?>
		<p>
			<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>">
				<option value=""><?php esc_html_e( 'None', 'creel' ); ?></option>
				<?php foreach ( $offered as $item ) : ?>
					<option value="<?php echo esc_attr( (string) $item->id ); ?>" <?php selected( $picked, $item->id ); ?>>
						<?php
						/* translators: %s: a gear item's name. */
						echo esc_html( $item->retired ? sprintf( __( '%s (retired)', 'creel' ), $item->name ) : $item->name );
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Prints the Note box: plain text, shown on the Gear page under the item's name.
	 *
	 * @param \WP_Post $post The item.
	 */
	public static function render_note_box( \WP_Post $post ): void {
		?>
		<label class="screen-reader-text" for="creel-gear-note"><?php esc_html_e( 'Note', 'creel' ); ?></label>
		<textarea id="creel-gear-note" name="<?php echo esc_attr( self::NOTE_FIELD ); ?>" rows="3" class="large-text" aria-describedby="creel-gear-note-help"><?php echo esc_textarea( Gear::get( $post->ID )->note ); ?></textarea>
		<p class="description" id="creel-gear-note-help"><?php esc_html_e( 'Shown on the Gear page under the name, as plain text. Add where to buy it as a shop link, not here, so readers see it labelled.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Prints the Shop links box: each link's shop, address and Affiliate link tick, in order, and
	 * an empty one to add a link. Shops linked to before are suggested, and the script ticks
	 * Affiliate link as an address is typed, from what the angler's last link to that shop was.
	 *
	 * @param \WP_Post $post The item.
	 */
	public static function render_shop_links_box( \WP_Post $post ): void {
		$links = Gear::get( $post->ID )->shop_links;
		$shops = Gear::shops();
		?>
		<div class="creel-shop-links-box" data-last-ticked="<?php echo esc_attr( (string) wp_json_encode( $shops ) ); ?>">
			<p class="description" id="creel-shop-links-help"><?php esc_html_e( 'Where this can be bought. Tick "Affiliate link" on a link that earns you a commission: readers see it marked as a paid link. Paste the address as the shop gives it; it\'s linked exactly as pasted.', 'creel' ); ?></p>
			<?php
			foreach ( $links as $index => $link ) {
				self::render_shop_link_row( $index, $link );
			}
			self::render_shop_link_row( count( $links ), null );
			?>
			<p class="hide-if-no-js"><button type="button" class="button creel-shop-link-add"><?php esc_html_e( 'Add a shop link', 'creel' ); ?></button></p>
			<datalist id="creel-shop-names">
				<?php foreach ( $shops as $shop ) : ?>
					<option value="<?php echo esc_attr( $shop['shop'] ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
		</div>
		<?php
	}

	/**
	 * Prints one shop link's fields.
	 *
	 * @param int            $index Its place in the list, from 0.
	 * @param Shop_Link|null $link  The link, or null for an empty one to fill in.
	 */
	private static function render_shop_link_row( int $index, ?Shop_Link $link ): void {
		$name = static fn( string $part ): string => self::LINKS_FIELD . '[' . $index . '][' . $part . ']';
		$id   = static fn( string $part ): string => 'creel-shop-link-' . $index . '-' . $part;
		?>
		<fieldset class="creel-shop-link" style="margin-bottom: 1em;">
			<legend class="screen-reader-text">
				<?php
				/* translators: %d: a shop link's place in the list, such as 2. */
				echo esc_html( sprintf( __( 'Shop link %d', 'creel' ), $index + 1 ) );
				?>
			</legend>
			<label for="<?php echo esc_attr( $id( 'shop' ) ); ?>"><?php esc_html_e( 'Shop', 'creel' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id( 'shop' ) ); ?>" name="<?php echo esc_attr( $name( 'shop' ) ); ?>" value="<?php echo esc_attr( $link ? $link->shop : '' ); ?>" list="creel-shop-names" autocomplete="off" class="creel-shop-link-shop">
			<label for="<?php echo esc_attr( $id( 'address' ) ); ?>"><?php esc_html_e( 'Address', 'creel' ); ?></label>
			<input type="url" id="<?php echo esc_attr( $id( 'address' ) ); ?>" name="<?php echo esc_attr( $name( 'address' ) ); ?>" value="<?php echo esc_attr( $link ? $link->address : '' ); ?>" placeholder="https://" pattern="[Hh][Tt][Tt][Pp][Ss]?://\S+" title="<?php esc_attr_e( 'A full web address, starting with https:// or http://', 'creel' ); ?>" class="regular-text creel-shop-link-address">
			<label style="white-space: nowrap;">
				<input type="checkbox" name="<?php echo esc_attr( $name( 'affiliate' ) ); ?>" value="1" class="creel-shop-link-affiliate" <?php checked( $link && $link->affiliate ); ?>>
				<?php esc_html_e( 'Affiliate link', 'creel' ); ?>
			</label>
			<button type="button" class="button-link button-link-delete creel-shop-link-remove hide-if-no-js"><?php esc_html_e( 'Remove', 'creel' ); ?></button>
		</fieldset>
		<?php
	}

	/**
	 * Prints the Retired tick in the Publish box. Hooked to post_submitbox_misc_actions.
	 *
	 * @param \WP_Post $post The post being edited.
	 */
	public static function render_retired_tick( \WP_Post $post ): void {
		if ( Gear::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<div class="misc-pub-section">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::RETIRED_FIELD ); ?>" value="1" <?php checked( Gear::get( $post->ID )->retired ); ?>>
				<?php esc_html_e( 'Retired', 'creel' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Retired gear leaves the Gear page and the pick lists.', 'creel' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Loads the screen's script, which shows the fields of the kind picked and looks after the shop
	 * links. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as post.php.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && $screen && Gear::POST_TYPE === $screen->post_type ) {
			wp_enqueue_script( Assets::GEAR_EDIT );
		}
	}

	/**
	 * Declares the fields the form sends to the data layer, before WordPress saves the item.
	 * Hooked to load-post.php.
	 */
	public static function declare_form_changes(): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$gear_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		if ( ! isset( $_POST['action'] ) || 'editpost' !== $_POST['action']
			|| Gear::POST_TYPE !== get_post_type( $gear_id )
			|| ! current_user_can( 'edit_post', $gear_id ) ) {
			return;
		}

		$changes = array();
		$kind    = isset( $_POST[ self::KIND_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::KIND_FIELD ] ) ) : '';
		if ( in_array( $kind, Gear::KINDS, true ) ) {
			$changes['kind'] = $kind;
		} else {
			$kind = Gear::get( $gear_id )->kind;
		}

		// Only the fields of the kind picked count: the others show only without JavaScript.
		$type_field = self::TYPE_FIELDS[ $kind ] ?? null;
		if ( $type_field && isset( $_POST[ $type_field ] ) ) {
			$type            = trim( sanitize_text_field( wp_unslash( $_POST[ $type_field ] ) ) );
			$changes['type'] = '' === $type ? null : $type;
		}
		if ( 'combo' === $kind ) {
			foreach ( array_keys( Gear::PARTS ) as $part ) {
				if ( isset( $_POST[ 'creel_' . $part ] ) ) {
					$changes[ $part ] = absint( $_POST[ 'creel_' . $part ] );
				}
			}
		}

		if ( isset( $_POST[ self::NOTE_FIELD ] ) ) {
			$changes['note'] = wp_unslash( $_POST[ self::NOTE_FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, escaped wherever it's shown.
		}

		// The form always holds the Shop links box and the Retired tick: a link left out was
		// removed, and a tick that isn't sent was taken off.
		$changes['shop_links'] = self::links_sent();
		$changes['retired']    = isset( $_POST[ self::RETIRED_FIELD ] );

		// A field the browser sent malformed keeps its stored value.
		$changes = array_filter(
			$changes,
			static fn( mixed $value, string $field ): bool => true === Gear::validate(
				array(
					$field => $value,
					'kind' => $kind,
				),
				$gear_id
			),
			ARRAY_FILTER_USE_BOTH
		);

		Gear::declare_changes( $gear_id, $changes );
	}

	/**
	 * The shop links the form sends, in order: each row with an address that's a web address. A
	 * row whose address was emptied is a link taken away.
	 *
	 * @return array<int, array{shop: string, address: string, affiliate: bool}>
	 */
	private static function links_sent(): array {
		// declare_form_changes() checked the nonce, and each part is sanitized below.
		$rows  = isset( $_POST[ self::LINKS_FIELD ] ) && is_array( $_POST[ self::LINKS_FIELD ] ) ? wp_unslash( $_POST[ self::LINKS_FIELD ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$links = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$link = array(
				'shop'      => sanitize_text_field( (string) ( $row['shop'] ?? '' ) ),
				// Kept exactly as pasted: sanitize_text_field() would drop its %-escapes.
				'address'   => trim( (string) ( $row['address'] ?? '' ) ),
				'affiliate' => ! empty( $row['affiliate'] ),
			);
			if ( '' !== $link['address'] && true === Gear::validate( array( 'shop_links' => array( $link ) ) ) ) {
				$links[] = $link;
			}
		}

		return $links;
	}
}
