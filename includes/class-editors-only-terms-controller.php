<?php
/**
 * Editors_Only_Terms_Controller class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's REST route for one of creel's taxonomies, answering only creel's editors.
 *
 * Visitors get pages, not data: a public route would list terms the pages hold back, such as a
 * species with no published catch yet.
 */
final class Editors_Only_Terms_Controller extends \WP_REST_Terms_Controller {

	/**
	 * Lets only creel's editors list terms.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return bool|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return $this->refuse_non_editors() ?? parent::get_items_permissions_check( $request );
	}

	/**
	 * Lets only creel's editors read a term.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return bool|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return $this->refuse_non_editors() ?? parent::get_item_permissions_check( $request );
	}

	/**
	 * Refuses users who can't put this taxonomy's terms on records.
	 *
	 * @return \WP_Error|null Why the request is refused, or null for one of creel's editors.
	 */
	private function refuse_non_editors(): ?\WP_Error {
		if ( current_user_can( get_taxonomy( $this->taxonomy )->cap->assign_terms ) ) {
			return null;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Only the journal\'s editors can see this.', 'creel' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
