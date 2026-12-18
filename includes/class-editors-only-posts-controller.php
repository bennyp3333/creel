<?php
/**
 * Editors_Only_Posts_Controller class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's REST route for one of creel's post types, answering only creel's editors.
 *
 * Visitors get pages, not data: a public route would share what the pages hold back, so creel's
 * records are read through REST only by users who can edit them.
 */
final class Editors_Only_Posts_Controller extends \WP_REST_Posts_Controller {

	/**
	 * Whether its routes answer only creel's editors (see Output_Context).
	 */
	public const EDITORS_ONLY = true;

	/**
	 * Lets only creel's editors list records.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return $this->refuse_non_editors() ?? parent::get_items_permissions_check( $request );
	}

	/**
	 * Lets only creel's editors read a record.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return $this->refuse_non_editors() ?? parent::get_item_permissions_check( $request );
	}

	/**
	 * Refuses users who aren't this type's editors.
	 *
	 * @return \WP_Error|null Why the request is refused, or null for one of creel's editors.
	 */
	private function refuse_non_editors(): ?\WP_Error {
		if ( Permissions::is_editor_of( $this->post_type ) ) {
			return null;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors can see this.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
