<?php
/**
 * Journal_Test_Case: the base of creel's tests at the journal seam.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;

/**
 * Builds a journal through creel's data layer, then looks at it the way people and programs do:
 * pages a visitor requests, REST requests and wp-admin's screens.
 */
abstract class Journal_Test_Case extends WP_UnitTestCase {

	/**
	 * Signs in as a new user with the given role.
	 *
	 * @param string $role A role, such as editor.
	 * @return int The user's ID.
	 */
	protected function sign_in_as( string $role ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Sends a REST request as the signed-in user, as wp-admin's scripts and other programs do.
	 *
	 * @param string               $method The HTTP method, such as GET or POST.
	 * @param string               $route  The route, such as /wp/v2/catches.
	 * @param array<string, mixed> $params The request's parameters.
	 */
	protected function rest( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * Adds a catch through creel's data layer and publishes it.
	 *
	 * @param array<string, mixed> $fields The catch's fields, as Catches::create() takes them.
	 * @return int The catch's ID.
	 */
	protected function publish_catch( array $fields ): int {
		$catch_id = Catches::create( $fields );
		$this->assertIsInt( $catch_id, 'The catch should be created.' );
		$this->assertTrue( Catches::publish( $catch_id ), 'The catch should be published.' );

		return $catch_id;
	}

	/**
	 * Fills in a catch's edit screen as the signed-in user and presses a button, as a browser
	 * submits the form, then follows WordPress back to the edit screen.
	 *
	 * The form is the edit screen's own: its meta boxes are drawn, and every field they hold is
	 * sent with its value, as typed over by the user.
	 *
	 * @param int                   $catch_id The catch's ID.
	 * @param array<string, string> $typed    What the user types or picks, by field name, such as
	 *                                        creel_local_date or tax_input[creel_species].
	 * @param string                $button   The button pressed: publish (Publish) or save (Save Draft).
	 * @return string The notices on the edit screen WordPress returns to.
	 */
	protected function submit_catch_form( int $catch_id, array $typed, string $button = 'publish' ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';

		$form = array_merge(
			$this->form_fields( $this->catch_edit_screen_boxes( $catch_id ) ),
			// The fields the edit screen holds outside its meta boxes.
			array(
				'action'               => 'editpost',
				'post_ID'              => (string) $catch_id,
				'post_type'            => Catches::POST_TYPE,
				'original_post_status' => (string) get_post_status( $catch_id ),
			),
			$typed,
			array( $button => 'Pressed' )
		);
		$query = implode(
			'&',
			array_map(
				static fn( string $name, string $value ): string => rawurlencode( $name ) . '=' . rawurlencode( $value ),
				array_keys( $form ),
				$form
			)
		);
		parse_str( $query, $post_data );
		$_POST    = wp_slash( $post_data );
		$_REQUEST = $_POST;

		// What wp-admin/post.php does when the form is sent.
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'load-post.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			edit_post();
			redirect_post( $catch_id );
			$this->fail( 'Saving the form should redirect back to the edit screen.' );
		} catch ( Redirect_Exception $redirect ) {
			$back_to = $redirect->location;
		} finally {
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			$_POST    = array();
			$_REQUEST = array();
		}

		// The edit screen, loaded again.
		wp_parse_str( (string) wp_parse_url( $back_to, PHP_URL_QUERY ), $_GET );
		set_current_screen( Catches::POST_TYPE );
		ob_start();
		do_action( 'admin_notices' );

		return (string) ob_get_clean();
	}

	/**
	 * Draws the meta boxes of a catch's edit screen, as wp-admin/post.php does.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return string The boxes' HTML.
	 */
	private function catch_edit_screen_boxes( int $catch_id ): string {
		set_current_screen( Catches::POST_TYPE );
		$post            = get_post( $catch_id );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The edit screen sets it too.

		register_and_do_post_meta_boxes( $post );
		ob_start();
		foreach ( array( 'normal', 'advanced', 'side' ) as $context ) {
			do_meta_boxes( Catches::POST_TYPE, $context, $post );
		}

		return (string) ob_get_clean();
	}

	/**
	 * The fields a form sends, with their current values: inputs, ticked boxes, picked options and text areas.
	 *
	 * @param string $html The form's HTML.
	 * @return array<string, string> Values by field name.
	 */
	private function form_fields( string $html ): array {
		$fields = array();
		$form   = new WP_HTML_Tag_Processor( $html );
		$select = null;

		while ( $form->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag  = $form->get_tag();
			$name = $form->get_attribute( 'name' );

			if ( 'SELECT' === $tag ) {
				$select = $form->is_tag_closer() ? null : $name;
				continue;
			}
			if ( $form->is_tag_closer() ) {
				continue;
			}
			if ( 'OPTION' === $tag && is_string( $select ) ) {
				// A select sends its picked option, or else its first.
				if ( ! isset( $fields[ $select ] ) || null !== $form->get_attribute( 'selected' ) ) {
					$fields[ $select ] = (string) $form->get_attribute( 'value' );
				}
				continue;
			}
			if ( ! is_string( $name ) || null !== $form->get_attribute( 'disabled' ) ) {
				continue;
			}

			$type = strtolower( (string) $form->get_attribute( 'type' ) );
			if ( 'TEXTAREA' === $tag ) {
				$fields[ $name ] = $form->get_modifiable_text();
			} elseif ( 'INPUT' === $tag && in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
				if ( null !== $form->get_attribute( 'checked' ) ) {
					$fields[ $name ] = (string) ( $form->get_attribute( 'value' ) ?? 'on' );
				}
			} elseif ( 'INPUT' === $tag && ! in_array( $type, array( 'submit', 'button', 'image', 'reset', 'file' ), true ) ) {
				$fields[ $name ] = (string) $form->get_attribute( 'value' );
			}
		}

		return $fields;
	}

	/**
	 * Requests a page of the site the way a browser does, and returns what WordPress sends back:
	 * the HTTP status, the address it redirects to (if it does) and the page's HTML.
	 *
	 * @param string $url The page's full address.
	 * @return array{status: int, location: string, html: string}
	 */
	protected function request_page( string $url ): array {
		$this->go_to( $url );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		// A site's index.php turns themes on for page requests. The test suite doesn't.
		add_filter( 'wp_using_themes', '__return_true' );

		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );

		$buffer_level = ob_get_level();
		ob_start();
		try {
			require ABSPATH . WPINC . '/template-loader.php';

			return array(
				'status'   => is_404() ? 404 : 200,
				'location' => '',
				'html'     => (string) ob_get_clean(),
			);
		} catch ( Redirect_Exception $redirect ) {
			return array(
				'status'   => $redirect->status,
				'location' => $redirect->location,
				'html'     => '',
			);
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			remove_filter( 'wp_using_themes', '__return_true' );
		}
	}
}
