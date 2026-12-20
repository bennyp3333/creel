<?php
/**
 * Record_Editor_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * creel's editors for a catch, a fishing session and a gear item, in place of WordPress's edit
 * screen on Add New and Edit, each under a bar holding the record's title and its Save draft,
 * Publish and ⋯ actions: for a catch, photo import's Fill in screen; for a session, its title and
 * story in a wide column, with When, Where, Cover, Catches and More boxes beside them; for a gear
 * item, one column of its kind, photo, name and note, type or parts, and shop links, with Retire
 * in the bar. It's a React app (src/record-editor.js) that reads and saves the record through its
 * REST route, and adds files through creel's uploader or WordPress's media window; this prints
 * where it goes and what it needs to know.
 *
 * WordPress's own addresses stay (post-new.php and post.php), so every Edit link keeps working, but
 * none of its boxes show: no Publish box, featured image, Discussion or slug, and no post locking
 * or autosave, as creel has one angler. A session's story is still written in WordPress's classic
 * editor, with its Add Media window (see Story_Media_Window), and a gear item's photo is picked in
 * WordPress's media window.
 */
final class Record_Editor_Screen {

	/**
	 * The argument a fishing session's Add a catch link opens Add New with
	 * (post-new.php?creel_session=): the session's ID. The new catch starts in it.
	 */
	public const SESSION_FIELD = 'creel_session';

	/**
	 * The editors, by the post type they edit.
	 */
	private const EDITORS = array(
		Catches::POST_TYPE  => 'catch',
		Sessions::POST_TYPE => 'session',
		Gear::POST_TYPE     => 'gear',
	);

	/**
	 * Keeps catches, sessions and gear off the block editor, wherever WordPress asks before it asks
	 * whether the editor is replaced. Hooked to use_block_editor_for_post_type.
	 *
	 * @param bool   $use_block_editor Whether WordPress would use the block editor.
	 * @param string $post_type        The post type being edited.
	 */
	public static function use_block_editor( bool $use_block_editor, string $post_type ): bool {
		return isset( self::EDITORS[ $post_type ] ) ? false : $use_block_editor;
	}

	/**
	 * Draws creel's editor in place of WordPress's edit screen for a catch, a fishing session or a
	 * gear item, on Add New and Edit. WordPress has drawn nothing yet, and draws the page's foot after. Hooked to
	 * replace_editor.
	 *
	 * @param bool     $replace Whether another plugin replaces the editor.
	 * @param \WP_Post $post    The post being edited.
	 * @return bool Whether the editor is replaced.
	 */
	public static function replace_editor( bool $replace, \WP_Post $post ): bool {
		if ( $replace || ! isset( self::EDITORS[ $post->post_type ] ) ) {
			return $replace;
		}

		// WordPress asks first while it works out the screen, before the page starts (WP_Screen
		// wants to know whether it's the block editor): the answer, then, and nothing drawn.
		if ( ! did_action( 'current_screen' ) ) {
			return true;
		}

		wp_enqueue_script( Assets::RECORD_EDITOR );
		wp_enqueue_style( Assets::RECORD_EDITOR );
		if ( Catches::POST_TYPE === $post->post_type ) {
			// The Personal best tick's trophy, in the site's icon style and colour.
			Look::enqueue_in_admin();
		} elseif ( Sessions::POST_TYPE === $post->post_type ) {
			// The story's classic editor, and its Add Media window, whose uploads join the session.
			wp_enqueue_editor();
			wp_enqueue_media( array( 'post' => $post ) );
		} elseif ( Gear::POST_TYPE === $post->post_type ) {
			// The photo's media window, whose uploads join the item.
			wp_enqueue_media( array( 'post' => $post ) );
		}

		require_once ABSPATH . 'wp-admin/admin-header.php';
		self::print_editor( $post );

		return true;
	}

	/**
	 * Prints where the editor goes, with what it needs to know of the record and the site.
	 *
	 * @param \WP_Post $post The catch, fishing session or gear item.
	 */
	public static function print_editor( \WP_Post $post ): void {
		$record   = self::EDITORS[ $post->post_type ];
		$settings = match ( $record ) {
			'session' => self::session_settings( $post ),
			'gear'    => self::gear_settings( $post ),
			default   => self::catch_settings( $post ),
		};
		$needs_js = array(
			'catch'   => __( 'The catch editor needs JavaScript.', 'creel' ),
			'session' => __( 'The session editor needs JavaScript.', 'creel' ),
			'gear'    => __( 'The gear editor needs JavaScript.', 'creel' ),
		);
		?>
		<div class="wrap creel-editor-wrap">
			<?php // wp-admin puts its notices here, above the editor, not after the first heading. ?>
			<hr class="wp-header-end">
			<div class="creel-record-editor" data-record="<?php echo esc_attr( $record ); ?>" data-settings="<?php echo esc_attr( (string) wp_json_encode( $settings ) ); ?>">
				<h1><?php echo esc_html( self::heading( $post ) ); ?></h1>
				<p class="hide-if-js"><?php echo esc_html( $needs_js[ $record ] ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * What the catch editor needs to know: what Fill in does (see Photo_Import_Screen::settings()),
	 * and the catch, the heading over its title, where All Catches and Add New are, and the fishing
	 * session a new catch was opened from, which it starts in.
	 *
	 * @param \WP_Post $post The catch.
	 * @return array<string, mixed> The settings: catch (its ID), isNew (whether it's the catch Add
	 *                              New made, not yet saved), heading, editHeading (the heading
	 *                              once it's saved), listUrl, addNewUrl, and session: the
	 *                              session's id, title, whether it's a draft, and its date, or
	 *                              null.
	 */
	private static function catch_settings( \WP_Post $post ): array {
		$session_id = self::session_asked_for( $post );
		$session    = $session_id ? Sessions::get( $session_id ) : null;

		return Photo_Import_Screen::settings() + array(
			'catch'       => $post->ID,
			'isNew'       => 'auto-draft' === $post->post_status,
			'heading'     => self::heading( $post ),
			'editHeading' => get_post_type_object( Catches::POST_TYPE )->labels->edit_item,
			'listUrl'     => admin_url( 'edit.php?post_type=' . Catches::POST_TYPE ),
			'addNewUrl'   => admin_url( 'post-new.php?post_type=' . Catches::POST_TYPE ),
			'session'     => $session ? array(
				'id'    => $session_id,
				'title' => self::session_title( $session_id ),
				'draft' => Sessions::is_unpublished( $session_id ),
				'date'  => $session->local_date,
			) : null,
		);
	}

	/**
	 * What the session editor needs to know: the session, the heading over its title, where All
	 * Sessions, Add Fishing Session and Add a catch are, and what its fields offer. It reads the
	 * session itself through the sessions route.
	 *
	 * @param \WP_Post $post The session.
	 * @return array<string, mixed> The settings: session (its ID), heading, editHeading (the
	 *                              heading once it's saved), listUrl, addNewUrl, addCatchUrl (Add
	 *                              New Catch in this session, or null for someone who can't add
	 *                              catches), editUrl, uploadsUrl (for an uploaded cover), offsets
	 *                              (the UTC offsets When offers), and the locations, each with
	 *                              whether it's Hidden, and whether a new one would be, for the
	 *                              title made from them.
	 */
	private static function session_settings( \WP_Post $post ): array {
		return array(
			'session'            => $post->ID,
			'heading'            => self::heading( $post ),
			'editHeading'        => get_post_type_object( Sessions::POST_TYPE )->labels->edit_item,
			'listUrl'            => admin_url( 'edit.php?post_type=' . Sessions::POST_TYPE ),
			'addNewUrl'          => admin_url( 'post-new.php?post_type=' . Sessions::POST_TYPE ),
			'addCatchUrl'        => current_user_can( get_post_type_object( Catches::POST_TYPE )->cap->create_posts )
				? add_query_arg(
					array(
						'post_type'         => Catches::POST_TYPE,
						self::SESSION_FIELD => $post->ID,
					),
					admin_url( 'post-new.php' )
				)
				: null,
			'editUrl'            => admin_url( 'post.php' ),
			'uploadsUrl'         => rest_url( Upload_Routes::REST_NAMESPACE . '/uploads' ),
			'offsets'            => Local_Time::offsets(),
			'locations'          => Photo_Import_Screen::locations(),
			'newLocationsHidden' => Photo_Import_Screen::new_locations_hidden(),
		);
	}

	/**
	 * What the gear editor needs to know: the item, the heading over its name, where All Gear, Add
	 * Gear Item and the Gear page are, and what its fields offer. It reads the item itself through
	 * the gear route.
	 *
	 * @param \WP_Post $post The gear item.
	 * @return array<string, mixed> The settings: gear (its ID), heading, editHeading (the heading
	 *                              once it's saved), listUrl, addNewUrl, editUrl, gearPageUrl ('' with
	 *                              no Gear page), kinds (each kind, its label and its icon as SVG, in
	 *                              order), types (the bait and tackle types' names, A to Z), parts (a
	 *                              combo's parts, each with its label and the gear it's picked from)
	 *                              and shops (the shops linked to before, with whether the last link
	 *                              to each was an affiliate link).
	 */
	private static function gear_settings( \WP_Post $post ): array {
		$kinds = array();
		foreach ( Gear::kind_labels() as $kind => $label ) {
			$kinds[] = array(
				'kind'  => $kind,
				'label' => $label,
				'icon'  => Icons::svg( $kind ),
			);
		}
		$types = array();
		foreach ( Gear::KINDS as $kind ) {
			$taxonomy = Gear::type_taxonomy( $kind );
			if ( $taxonomy ) {
				$types[ $kind ] = array_map( static fn( \WP_Term $type ): string => $type->name, Gear::types( $taxonomy ) );
			}
		}

		return array(
			'gear'        => $post->ID,
			'heading'     => self::heading( $post ),
			'editHeading' => get_post_type_object( Gear::POST_TYPE )->labels->edit_item,
			'listUrl'     => admin_url( 'edit.php?post_type=' . Gear::POST_TYPE ),
			'addNewUrl'   => admin_url( 'post-new.php?post_type=' . Gear::POST_TYPE ),
			'editUrl'     => admin_url( 'post.php' ),
			'gearPageUrl' => Journal_Pages::address( Journal_Pages::GEAR ),
			'kinds'       => $kinds,
			'types'       => $types,
			'parts'       => self::part_choices( $post ),
			'shops'       => Gear::shops(),
		);
	}

	/**
	 * A combo's parts as the gear editor offers them: each part's label, and the gear of its kind,
	 * retired gear left out but for a part picked before it was retired, which stays picked.
	 *
	 * @param \WP_Post $post The gear item.
	 * @return array<int, array{part: string, label: string, options: array<int, array{id: int, name: string}>}>
	 */
	private static function part_choices( \WP_Post $post ): array {
		$picked  = Gear::get( $post->ID )?->parts() ?? array();
		$choices = array();
		foreach ( Gear::part_labels() as $part => $label ) {
			$offered = Gear::of_kind( Gear::PARTS[ $part ] );
			$options = array_map(
				static fn( Gear_Fields $item ): array => array(
					'id'   => $item->id,
					'name' => $item->name,
				),
				$offered
			);
			$kept    = (int) ( $picked[ $part ] ?? 0 );
			$item    = $kept ? Gear::get( $kept ) : null;
			if ( $item && ! in_array( $kept, array_column( $options, 'id' ), true ) ) {
				$options[] = array(
					'id'   => $kept,
					/* translators: %s: a gear item's name. */
					'name' => $item->retired ? sprintf( __( '%s (retired)', 'creel' ), $item->name ) : $item->name,
				);
			}
			$choices[] = array(
				'part'    => $part,
				'label'   => $label,
				'options' => $options,
			);
		}

		return $choices;
	}

	/**
	 * A fishing session's title as wp-admin writes it, or "(no title)".
	 *
	 * @param int $session_id The session's ID.
	 */
	public static function session_title( int $session_id ): string {
		$title = (string) Sessions::get( $session_id )?->title;

		return '' !== $title ? $title : __( '(no title)', 'creel' );
	}

	/**
	 * Warns over the catch editor when the catch was made outside its fishing session's times. It's
	 * saved as it is. Hooked to admin_notices.
	 */
	public static function render_session_warning(): void {
		$screen = get_current_screen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to show a notice.
		$catch_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $screen || 'post' !== $screen->base || Catches::POST_TYPE !== $screen->post_type || ! Sessions::is_outside_times( $catch_id ) ) {
			return;
		}

		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: %s: when the catch's fishing session ran, such as "December 11, 2026, 6:00 am to 11:30 am". */
					__( 'This catch\'s time is outside its fishing session\'s times (%s). It\'s saved as it is: check the time, or the session\'s times.', 'creel' ),
					self::times_label( Sessions::get( Catches::get( $catch_id )->session ) )
				)
			),
			array( 'type' => 'warning' )
		);
	}

	/**
	 * When a session ran, as the warning and All Sessions write it: "December 11, 2026, 6:00 am to
	 * 11:30 am", with "the next day" for an end after midnight, in the site's date and time formats.
	 *
	 * @param Session_Fields $fields The session's fields: one with a date.
	 */
	public static function times_label( Session_Fields $fields ): string {
		$date  = '' !== $fields->local_date ? Local_Time::date_label( $fields->local_date ) : '';
		$times = Local_Time::span_label( $fields->start_time, $fields->end_time );

		/* translators: 1: a fishing session's date, such as December 11, 2026. 2: its times, such as 6:00 am to 11:30 am. */
		return '' !== $times ? sprintf( __( '%1$s, %2$s', 'creel' ), $date, $times ) : $date;
	}

	/**
	 * The fishing session a new catch was opened from, by the session's Add a catch link.
	 *
	 * @param \WP_Post $post The catch being edited.
	 * @return int The session's ID, or 0 for none or a catch that isn't new.
	 */
	private static function session_asked_for( \WP_Post $post ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts the editor in a session, which saving it checks.
		$session_id = isset( $_GET[ self::SESSION_FIELD ] ) ? absint( $_GET[ self::SESSION_FIELD ] ) : 0;

		return 'auto-draft' === $post->post_status && true === Catches::validate( array( 'session' => $session_id ) ) && current_user_can( 'edit_post', $session_id ) ? $session_id : 0;
	}

	/**
	 * The heading over the record's title: Add New Catch, Add Fishing Session or Add Gear Item for
	 * the one Add New made, else Edit Catch, Edit Fishing Session or Edit Gear Item.
	 *
	 * @param \WP_Post $post The catch, session or gear item.
	 */
	private static function heading( \WP_Post $post ): string {
		$labels = get_post_type_object( $post->post_type )->labels;

		return 'auto-draft' === $post->post_status ? $labels->add_new_item : $labels->edit_item;
	}
}
