<?php
/**
 * Species_Screen class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Catches › Species: WordPress's own screen for a taxonomy's terms, which lists the angler's
 * species. creel puts the species field in place of WordPress's Add form, and on a species' edit
 * screen adds its scientific name, other names, description and photo, and the choice to merge it
 * into another. creel saves the edit screen itself, through Species, so a rename keeps the
 * duplicate rule; WordPress's own Slug and Description fields are hidden (a species keeps the
 * address it was added with, and its description is creel's). A species in use has no Delete link
 * (see Species::refuse_deleting_in_use()), and none has Quick Edit.
 */
final class Species_Screen {

	/**
	 * The scientific name field.
	 */
	private const SCIENTIFIC_NAME_FIELD = 'creel_scientific_name';

	/**
	 * The other names field: one name per line.
	 */
	private const OTHER_NAMES_FIELD = 'creel_other_names';

	/**
	 * The description field: plain text.
	 */
	private const DESCRIPTION_FIELD = 'creel_description';

	/**
	 * The photo field: an image's attachment ID, or 0 for none.
	 */
	private const PHOTO_FIELD = 'creel_photo';

	/**
	 * The Size estimates field: Size_Estimates::AUTOMATIC, Size_Estimates::OFF or a formula's ID.
	 */
	private const SIZE_ESTIMATES_FIELD = 'creel_size_estimates';

	/**
	 * The Merge into field: the term ID of the species to merge into, or '' to keep this one.
	 */
	private const MERGE_FIELD = 'creel_merge_into';

	/**
	 * The list's address argument that names the species the species field just added.
	 */
	private const ADDED_ARG = 'creel_added';

	/**
	 * The upload field that the photo window's uploads carry, marking them as species photos.
	 */
	private const PHOTO_UPLOAD_ARG = 'creel_species_photo';

	/**
	 * The transient, by user, that holds what was merged until the list says so.
	 */
	private const MERGED = 'creel_species_merged_';

	/**
	 * The list's scientific name column.
	 */
	private const SCIENTIFIC_NAME_COLUMN = 'creel_scientific_name';

	/**
	 * Holds back WordPress's own Add form, which adds species by name only, until
	 * render_add_form() drops it. Hooked to creel_species_pre_add_form.
	 */
	public static function hold_back_add_form(): void {
		ob_start();
	}

	/**
	 * Prints Add species in place of WordPress's Add form. Its script makes the field the species
	 * field of the catch editor and Fill in: picking a fish on the species list, or "Add "…" as a
	 * new species", adds it through creel's species route, and the list says so. Without the
	 * script, the form adds a species by the name typed, as WordPress's own does. WordPress closes
	 * the form and its box after this hook. Hooked to creel_species_add_form, the last thing in
	 * WordPress's form.
	 */
	public static function render_add_form(): void {
		ob_end_clean();
		$list = self::list_url();
		$edit = add_query_arg(
			array(
				'taxonomy'  => Species::TAXONOMY,
				'post_type' => Catches::POST_TYPE,
				'tag_ID'    => '',
			),
			admin_url( 'term.php' )
		);
		?>
		<div class="form-wrap creel-add-species">
		<h2><?php esc_html_e( 'Add species', 'creel' ); ?></h2>
		<form id="creel-add-species" method="post" action="edit-tags.php">
			<input type="hidden" name="action" value="add-tag">
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( Species::TAXONOMY ); ?>">
			<input type="hidden" name="post_type" value="<?php echo esc_attr( Catches::POST_TYPE ); ?>">
			<?php wp_nonce_field( 'add-tag', '_wpnonce_add-tag' ); ?>
			<div class="form-field creel-species" data-list="<?php echo esc_url( Species_List::url() ); ?>" data-added="<?php echo esc_url( $list ); ?>" data-added-arg="<?php echo esc_attr( self::ADDED_ARG ); ?>" data-edit="<?php echo esc_url( $edit ); ?>">
				<div class="creel-species-field">
					<label for="creel-species"><?php esc_html_e( 'Species', 'creel' ); ?></label>
					<input type="text" id="creel-species" name="tag-name" value="" autocomplete="off" aria-describedby="creel-species-help">
				</div>
				<p id="creel-species-help"><?php esc_html_e( 'Pick a fish from the species list, or type a new name to add it, such as a hybrid or "Unknown bass". Its description and photo are added on its edit screen.', 'creel' ); ?></p>
			</div>
			<p class="submit hide-if-js"><?php submit_button( __( 'Add species', 'creel' ), 'primary', 'submit', false ); ?></p>
		<?php
	}

	/**
	 * Prints creel's fields on a species' edit screen, below WordPress's Name: scientific name,
	 * other names, description, photo, Size estimates and Merge into. Hooked to
	 * creel_species_edit_form_fields.
	 *
	 * @param \WP_Term $term The species.
	 */
	public static function render_edit_fields( \WP_Term $term ): void {
		$species = Species::get( $term->term_id );
		if ( ! $species ) {
			return;
		}
		$others    = array_filter( Species::all(), static fn( Species_Fields $other ): bool => $other->id !== $species->id );
		$automatic = Species::size_formula( $species, Size_Estimates::AUTOMATIC );
		?>
		<tr class="form-field">
			<th scope="row"><label for="creel-scientific-name"><?php esc_html_e( 'Scientific name', 'creel' ); ?></label></th>
			<td>
				<input type="text" id="creel-scientific-name" name="<?php echo esc_attr( self::SCIENTIFIC_NAME_FIELD ); ?>" value="<?php echo esc_attr( $species->scientific_name ); ?>" autocomplete="off">
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="creel-other-names"><?php esc_html_e( 'Other names', 'creel' ); ?></label></th>
			<td>
				<textarea id="creel-other-names" name="<?php echo esc_attr( self::OTHER_NAMES_FIELD ); ?>" rows="3" aria-describedby="creel-other-names-help"><?php echo esc_textarea( implode( "\n", $species->other_names ) ); ?></textarea>
				<p id="creel-other-names-help" class="description"><?php esc_html_e( 'One name per line. The species field finds the species by them, and its page shows them as "Also called". No two species share a name.', 'creel' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="creel-description"><?php esc_html_e( 'Description', 'creel' ); ?></label></th>
			<td>
				<textarea id="creel-description" name="<?php echo esc_attr( self::DESCRIPTION_FIELD ); ?>" rows="5" aria-describedby="creel-description-help"><?php echo esc_textarea( $species->description ); ?></textarea>
				<p id="creel-description-help" class="description"><?php esc_html_e( 'Shown on the species\' page. A blank line starts a new paragraph, and a web address becomes a link.', 'creel' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Photo', 'creel' ); ?></th>
			<td class="creel-species-photo" data-upload-arg="<?php echo esc_attr( self::PHOTO_UPLOAD_ARG ); ?>">
				<div class="creel-species-photo-preview"><?php echo $species->photo ? wp_get_attachment_image( $species->photo, 'medium' ) : ''; ?></div>
				<input type="hidden" id="creel-photo" name="<?php echo esc_attr( self::PHOTO_FIELD ); ?>" value="<?php echo esc_attr( (string) $species->photo ); ?>">
				<?php // Disabled until species-screen.js handles them. ?>
				<p class="hide-if-no-js">
					<button type="button" class="button creel-set-photo" disabled><?php echo esc_html( $species->photo ? __( 'Replace photo', 'creel' ) : __( 'Set photo', 'creel' ) ); ?></button>
					<button type="button" class="button-link button-link-delete creel-remove-photo" disabled<?php echo $species->photo ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove photo', 'creel' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Shown on the species\' page. Pick a photo from the Media Library or upload one: like every photo, it\'s uploaded without its camera details or where it was taken.', 'creel' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="creel-size-estimates"><?php esc_html_e( 'Size estimates', 'creel' ); ?></label></th>
			<td>
				<select id="creel-size-estimates" name="<?php echo esc_attr( self::SIZE_ESTIMATES_FIELD ); ?>" aria-describedby="creel-size-estimates-help">
					<option value="<?php echo esc_attr( Size_Estimates::AUTOMATIC ); ?>">
						<?php
						/* translators: %s: the standard-weight formula a species takes, such as Rainbow Trout (rivers), or none. */
						echo esc_html( sprintf( __( 'Automatic: %s', 'creel' ), $automatic ? self::formula_label( $automatic ) : _x( 'none', 'no standard-weight formula', 'creel' ) ) );
						?>
					</option>
					<option value="<?php echo esc_attr( Size_Estimates::OFF ); ?>"<?php selected( $species->size_estimates, Size_Estimates::OFF ); ?>><?php esc_html_e( 'Off', 'creel' ); ?></option>
					<?php foreach ( Size_Estimates::shipped()->formulas() as $id => $formula ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>"<?php selected( $species->size_estimates, $id ); ?>><?php echo esc_html( self::formula_label( $formula ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p id="creel-size-estimates-help" class="description"><?php esc_html_e( 'A catch with a length but no weight shows an estimated weight, and one with a weight but no length an estimated length, from a standard-weight formula: the size of a well-fed fish. Automatic takes the formula for the fish this species came from on the species list, or for a fish with its name. Off shows no estimates.', 'creel' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="creel-merge-into"><?php esc_html_e( 'Merge into', 'creel' ); ?></label></th>
			<td>
				<select id="creel-merge-into" name="<?php echo esc_attr( self::MERGE_FIELD ); ?>" aria-describedby="creel-merge-into-help">
					<option value=""><?php esc_html_e( 'Don\'t merge', 'creel' ); ?></option>
					<?php foreach ( $others as $other ) : ?>
						<option value="<?php echo esc_attr( (string) $other->id ); ?>"><?php echo esc_html( $other->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<p id="creel-merge-into-help" class="description"><?php esc_html_e( 'Pressing Update moves this species\' catches, drafts and trashed ones included, to the species picked, and deletes this one. Its name and other names become the picked species\' other names; its scientific name, description and photo aren\'t kept. Its page and its catches\' pages redirect to their new addresses.', 'creel' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Saves a species' edit screen through Species, or merges the species into the one picked in its
	 * Merge into field, and goes on as WordPress does, so WordPress never saves the form itself.
	 * Hooked to load-edit-tags.php, which runs before wp-admin/edit-tags.php handles the form.
	 */
	public static function save_from_form(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is checked below, once it's known to be this form.
		if ( ! isset( $_POST['action'], $_POST['taxonomy'], $_POST['tag_ID'] )
			|| 'editedtag' !== $_POST['action'] || Species::TAXONOMY !== $_POST['taxonomy'] ) {
			return;
		}
		$species_id = absint( $_POST['tag_ID'] );
		$into_id    = isset( $_POST[ self::MERGE_FIELD ] ) ? absint( $_POST[ self::MERGE_FIELD ] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! current_user_can( 'edit_term', $species_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this species.', 'creel' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'update-tag_' . $species_id );
		if ( $into_id && ! current_user_can( get_taxonomy( Species::TAXONOMY )->cap->manage_terms ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to merge species.', 'creel' ), '', array( 'response' => 403 ) );
		}

		// The fields are saved first, even with Merge into: the names it was given go to the kept species.
		$changes = array();
		foreach ( array(
			'name'            => 'name',
			'scientific_name' => self::SCIENTIFIC_NAME_FIELD,
			'description'     => self::DESCRIPTION_FIELD,
		) as $field => $form_field ) {
			if ( isset( $_POST[ $form_field ] ) ) {
				$changes[ $field ] = wp_unslash( $_POST[ $form_field ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, escaped wherever it's shown.
			}
		}
		if ( isset( $_POST[ self::OTHER_NAMES_FIELD ] ) ) {
			$lines                  = explode( "\n", wp_unslash( $_POST[ self::OTHER_NAMES_FIELD ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Plain text, escaped wherever it's shown.
			$changes['other_names'] = array_values( array_filter( array_map( 'trim', $lines ), static fn( string $name ): bool => '' !== $name ) );
		}
		if ( isset( $_POST[ self::PHOTO_FIELD ] ) ) {
			$changes['photo'] = absint( $_POST[ self::PHOTO_FIELD ] );
		}
		if ( isset( $_POST[ self::SIZE_ESTIMATES_FIELD ] ) ) {
			$changes['size_estimates'] = sanitize_text_field( wp_unslash( $_POST[ self::SIZE_ESTIMATES_FIELD ] ) );
		}

		$saved = Species::update( $species_id, $changes );
		if ( is_wp_error( $saved ) ) {
			self::refuse( $saved );
		}

		if ( $into_id ) {
			self::merge( $species_id, $into_id );
		}

		// Back to the edit screen, as WordPress goes back after saving a term.
		wp_safe_redirect( add_query_arg( 'message', 3, wp_get_referer() ? remove_query_arg( array( 'message', 'error' ), wp_get_referer() ) : self::list_url() ) );
		exit;
	}

	/**
	 * A standard-weight formula as the Size estimates field names it: its fish, and its sub-group in
	 * brackets, such as Rainbow Trout (rivers).
	 *
	 * @param Size_Formula $formula The formula.
	 */
	private static function formula_label( Size_Formula $formula ): string {
		$group = match ( $formula->group ) {
			''        => '',
			'lotic'   => _x( 'rivers', 'a standard-weight formula\'s sub-group', 'creel' ),
			'lentic'  => _x( 'lakes', 'a standard-weight formula\'s sub-group', 'creel' ),
			'overall' => _x( 'overall', 'a standard-weight formula\'s sub-group', 'creel' ),
			'male'    => _x( 'male', 'a standard-weight formula\'s sub-group', 'creel' ),
			'female'  => _x( 'female', 'a standard-weight formula\'s sub-group', 'creel' ),
			default   => $formula->group,
		};

		/* translators: 1: a fish, such as Rainbow Trout. 2: the sub-group its formula is for, such as rivers. */
		return '' === $group ? $formula->fish : sprintf( __( '%1$s (%2$s)', 'creel' ), $formula->fish, $group );
	}

	/**
	 * Marks a file uploaded in a species' photo window as a species photo (Species::mark_as_photo()),
	 * so it's private until a species the public sees has it, even if the species is never saved
	 * with it. Hooked to add_attachment.
	 *
	 * @param int $attachment_id The file's attachment ID.
	 */
	public static function mark_photo_upload( int $attachment_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress checked the upload's nonce, and the mark only keeps a file private.
		if ( ! empty( $_POST[ self::PHOTO_UPLOAD_ARG ] ) ) {
			Species::mark_as_photo( $attachment_id );
		}
	}

	/**
	 * Says on the list which species the species field added, or which was merged into which. Hooked to
	 * admin_notices.
	 */
	public static function render_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Species::TAXONOMY !== $screen->id ) {
			return;
		}

		$added = isset( $_GET[ self::ADDED_ARG ] ) ? Species::get( absint( $_GET[ self::ADDED_ARG ] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which species was added.
		if ( $added ) {
			/* translators: %s: the name of the species added. */
			self::notice( sprintf( __( '%s was added.', 'creel' ), $added->name ) );
		}

		$merged = get_transient( self::MERGED . get_current_user_id() );
		if ( is_array( $merged ) ) {
			delete_transient( self::MERGED . get_current_user_id() );
			$into = Species::get( (int) $merged['into'] );
			/* translators: 1: the name of the species merged. 2: the name of the species it was merged into. */
			self::notice( sprintf( __( '%1$s was merged into %2$s.', 'creel' ), $merged['from'], $into ? $into->name : '' ) );
		}
	}

	/**
	 * Puts the scientific name column after the names, in place of WordPress's description, which
	 * species don't use. Hooked to manage_edit-creel_species_columns.
	 *
	 * @param array<string, string> $columns The list's columns, by key.
	 * @return array<string, string> The columns.
	 */
	public static function change_columns( array $columns ): array {
		$changed = array();
		foreach ( $columns as $key => $label ) {
			if ( 'description' === $key ) {
				continue;
			}
			$changed[ $key ] = $label;
			if ( 'name' === $key ) {
				$changed[ self::SCIENTIFIC_NAME_COLUMN ] = __( 'Scientific name', 'creel' );
			}
		}

		return $changed;
	}

	/**
	 * Prints a species' scientific name in the list. Hooked to manage_creel_species_custom_column.
	 *
	 * @param string $content    The column's content so far.
	 * @param string $column     The column's key.
	 * @param int    $species_id The species' term ID.
	 */
	public static function render_column( string $content, string $column, int $species_id ): string {
		if ( self::SCIENTIFIC_NAME_COLUMN !== $column ) {
			return $content;
		}

		$scientific_name = Species::get( $species_id )?->scientific_name ?? '';

		return '' === $scientific_name ? '' : '<i>' . esc_html( $scientific_name ) . '</i>';
	}

	/**
	 * Takes Quick Edit off each species' row, as it would rename a species without the duplicate
	 * rule, and View off a species with no page yet. Hooked to creel_species_row_actions.
	 *
	 * @param array<string, string> $actions The row's actions, by key.
	 * @param \WP_Term              $term    The species.
	 * @return array<string, string> The actions.
	 */
	public static function change_row_actions( array $actions, \WP_Term $term ): array {
		unset( $actions['inline hide-if-no-js'] );
		if ( ! Public_View::species( $term->term_id ) ) {
			unset( $actions['view'] );
		}

		return $actions;
	}

	/**
	 * Says below the list that a species in use is merged or renamed rather than deleted. Hooked to
	 * after-creel_species-table.
	 */
	public static function render_list_help(): void {
		?>
		<p class="description"><?php esc_html_e( 'A species that catches use, drafts and trashed ones included, can\'t be deleted. Merge it into another species on its edit screen, or rename it. A species has a page once a catch of it is published.', 'creel' ); ?></p>
		<?php
	}

	/**
	 * Loads the Species screen's script: Add species on the list, and the photo's Media Library
	 * window on a species' edit screen. Hooked to admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The screen's file, such as edit-tags.php.
	 */
	public static function enqueue_scripts( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( ! $screen || Species::TAXONOMY !== $screen->taxonomy || ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}

		if ( 'term.php' === $hook_suffix ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( Assets::SPECIES_SCREEN );
		wp_enqueue_style( Assets::SPECIES_SCREEN );
	}

	/**
	 * Merges a species into another from its edit screen, and goes back to the list, which says so.
	 *
	 * @param int $species_id The species merged.
	 * @param int $into_id    The species it's merged into.
	 */
	private static function merge( int $species_id, int $into_id ): never {
		$from   = Species::get( $species_id );
		$merged = Species::merge( $species_id, $into_id );
		if ( is_wp_error( $merged ) ) {
			self::refuse( $merged );
		}

		set_transient(
			self::MERGED . get_current_user_id(),
			array(
				'from' => $from ? $from->name : '',
				'into' => $into_id,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::list_url() );
		exit;
	}

	/**
	 * Says why the form couldn't be saved, with a link to the species in the way, if there is one.
	 *
	 * @param \WP_Error $refusal Why.
	 */
	private static function refuse( \WP_Error $refusal ): never {
		$data    = (array) $refusal->get_error_data();
		$message = '<p>' . esc_html( $refusal->get_error_message() ) . '</p>';
		if ( isset( $data['species']['link'] ) ) {
			/* translators: %s: the name of the species in the way. */
			$message .= '<p><a href="' . esc_url( $data['species']['link'] ) . '">' . esc_html( sprintf( __( 'Edit %s', 'creel' ), $data['species']['name'] ) ) . '</a></p>';
		}

		wp_die(
			$message, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it's made, above.
			esc_html__( 'The species couldn\'t be saved', 'creel' ),
			array(
				'response'  => (int) ( $data['status'] ?? 400 ),
				'back_link' => true,
			)
		);
	}

	/**
	 * Prints a success notice that can be dismissed.
	 *
	 * @param string $message The notice, as plain text.
	 */
	private static function notice( string $message ): void {
		wp_admin_notice(
			esc_html( $message ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * The Species screen's list.
	 */
	private static function list_url(): string {
		return add_query_arg(
			array(
				'taxonomy'  => Species::TAXONOMY,
				'post_type' => Catches::POST_TYPE,
			),
			admin_url( 'edit-tags.php' )
		);
	}
}
