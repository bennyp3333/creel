<?php
/**
 * Journal_Test_Case: the base of creel's tests at the journal seam.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gauge_Source;
use Creel\Gear;
use Creel\Locations;
use Creel\Record_Editor_Screen;
use Creel\Sessions;
use Creel\Starting_Content;
use Creel\Weather_Source;

/**
 * Builds a journal through creel's data layer, then looks at it the way people and programs do:
 * pages a visitor requests, REST requests and wp-admin's screens.
 */
abstract class Journal_Test_Case extends WP_UnitTestCase {

	/**
	 * The made-up species lists the test wrote, to delete afterwards.
	 *
	 * @var string[]
	 */
	private array $species_lists = array();

	/**
	 * The PATH before the test hid ffmpeg, or false if it didn't.
	 *
	 * @var string|false
	 */
	private string|false $path = false;

	/**
	 * The old site a test moved its journal from (move_to_fresh_site()): a folder holding its
	 * uploads, or '' before a move. It stays online for the importer to fetch files from.
	 *
	 * @var string
	 */
	private string $old_site = '';

	/**
	 * What the old site sends for the addresses in its export file that aren't its uploads, such as
	 * kept originals': the bytes and the headers, by address.
	 *
	 * @var array<string, array{body: string, headers: array<string, string>}>
	 */
	private array $old_site_answers = array();

	/**
	 * The theme.json filter a test gave the theme (theme_json()), while it has one.
	 *
	 * @var callable|null
	 */
	private $theme_json = null;

	/**
	 * Open-Meteo, faked while a test uses it (fake_open_meteo()).
	 *
	 * @var Fake_Open_Meteo|null
	 */
	private ?Fake_Open_Meteo $open_meteo = null;

	/**
	 * The USGS Water Data API, faked while a test uses it (fake_usgs()).
	 *
	 * @var Fake_Usgs|null
	 */
	private ?Fake_Usgs $usgs = null;

	/**
	 * When the test first asked for a date some days ago (days_ago()), or null before.
	 *
	 * @var int|null
	 */
	private ?int $days_from = null;

	/**
	 * Starts each test as a request starts on a site.
	 */
	public function set_up(): void {
		parent::set_up();

		// WordPress's test case gives each test a new $wp, without the query vars that registering
		// creel's types gave the site's, so a catch's address couldn't be read back from a link
		// (as the embed route does) until a page is requested. A real request always has them.
		_cleanup_query_vars();

		// No test reaches Open-Meteo or the USGS: one that looks the weather or water up fakes them
		// (fake_open_meteo(), fake_usgs()).
		add_filter( 'pre_http_request', array( $this, 'refuse_open_meteo' ), 99, 3 );
		add_filter( 'pre_http_request', array( $this, 'refuse_usgs' ), 99, 3 );
	}

	/**
	 * Removes the files the test uploaded, so the next starts with an empty uploads folder, and the
	 * made-up species lists it wrote.
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		if ( '' !== $this->old_site ) {
			$this->delete_folder( $this->old_site );
			$this->old_site = '';
		}
		array_map( 'unlink', $this->species_lists );
		$this->with_ffmpeg_again();
		if ( $this->open_meteo ) {
			$this->open_meteo->stop();
			$this->open_meteo = null;
		}
		if ( $this->usgs ) {
			$this->usgs->stop();
			$this->usgs = null;
		}
		if ( $this->theme_json ) {
			remove_filter( 'wp_theme_json_data_theme', $this->theme_json );
			wp_clean_theme_json_cache();
			$this->theme_json = null;
		}
		parent::tear_down();
	}

	/**
	 * Skips a test that needs ffmpeg where there's none, unless the run must have it (CI's Debian
	 * runs set CREEL_TESTS_NEED_FFMPEG).
	 */
	protected function needs_ffmpeg(): void {
		if ( Creel\Ffmpeg::available() ) {
			return;
		}
		if ( getenv( 'CREEL_TESTS_NEED_FFMPEG' ) ) {
			$this->fail( 'This run needs ffmpeg with libx264 on the path.' );
		}
		$this->markTestSkipped( 'ffmpeg with libx264 isn\'t on the path.' );
	}

	/**
	 * Makes the server one without ffmpeg, until the test ends: nothing on its path.
	 */
	protected function without_ffmpeg(): void {
		if ( false === $this->path ) {
			$this->path = getenv( 'PATH' );
		}
		$empty = get_temp_dir() . 'creel-no-ffmpeg';
		wp_mkdir_p( $empty );
		putenv( 'PATH=' . $empty ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Where creel looks for ffmpeg.
	}

	/**
	 * Gives the server back the ffmpeg without_ffmpeg() hid, if it has one.
	 */
	protected function with_ffmpeg_again(): void {
		if ( false !== $this->path ) {
			putenv( 'PATH=' . $this->path ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Gives back the path a test hid ffmpeg from.
			$this->path = false;
		}
	}

	/**
	 * Why an upload or another request was refused, for a failure's message.
	 *
	 * @param WP_REST_Response $response The answer.
	 * @return string The reason, or '' if it wasn't refused.
	 */
	protected function refusal( WP_REST_Response $response ): string {
		return $response->is_error() ? (string) $response->as_error()->get_error_message() : '';
	}

	/**
	 * What the catch editor is told of a catch and the site, as its screen prints it for the
	 * signed-in user (see Record_Editor_Screen::catch_settings()).
	 *
	 * @param int $catch_id The catch.
	 * @return array<string, mixed> The settings.
	 */
	protected function catch_editor_settings( int $catch_id ): array {
		return $this->record_editor_settings( $catch_id, 'catch' );
	}

	/**
	 * What the session editor is told of a fishing session and the site, as its screen prints it
	 * for the signed-in user (see Record_Editor_Screen::session_settings()).
	 *
	 * @param int $session_id The session.
	 * @return array<string, mixed> The settings.
	 */
	protected function session_editor_settings( int $session_id ): array {
		return $this->record_editor_settings( $session_id, 'session' );
	}

	/**
	 * What the gear editor is told of a gear item and the site, as its screen prints it for the
	 * signed-in user (see Record_Editor_Screen::gear_settings()).
	 *
	 * @param int $gear_id The gear item.
	 * @return array<string, mixed> The settings.
	 */
	protected function gear_editor_settings( int $gear_id ): array {
		return $this->record_editor_settings( $gear_id, 'gear' );
	}

	/**
	 * What one of creel's editors is told of its record and the site, as its screen prints it.
	 *
	 * @param int    $post_id The record.
	 * @param string $record  The editor the screen should hold: catch, session or gear.
	 * @return array<string, mixed> The settings.
	 */
	private function record_editor_settings( int $post_id, string $record ): array {
		ob_start();
		Record_Editor_Screen::print_editor( get_post( $post_id ) );
		$screen = new WP_HTML_Tag_Processor( (string) ob_get_clean() );
		$this->assertTrue( $screen->next_tag( array( 'class_name' => 'creel-record-editor' ) ), 'The screen should hold the editor.' );
		$this->assertSame( $record, $screen->get_attribute( 'data-record' ) );

		return json_decode( (string) $screen->get_attribute( 'data-settings' ), true );
	}

	/**
	 * Has creel read a made-up species list, in the shipped list's layout, from now on, so tests
	 * don't depend on the fish of the list as it ships.
	 *
	 * @param array ...$fish The list's fish: ID, scientific name, fame score and names by language.
	 */
	protected function use_species_list( array ...$fish ): void {
		$file = wp_tempnam( 'species-list.json' );
		file_put_contents(
			$file,
			'{"format":1,"built":"2026-12-13","sources":{},"columns":["id","scientific","fame","names"],"fish":[' . "\n"
			. implode( ",\n", array_map( 'wp_json_encode', $fish ) ) . "\n]}\n"
		);
		$this->species_lists[] = $file;

		remove_all_filters( 'creel_species_list_file' );
		add_filter( 'creel_species_list_file', static fn(): string => $file );
	}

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
	 * A block's preview, as the signed-in user gets it in the block editor or the Site Editor.
	 *
	 * @param string               $name       The block's name, such as creel/map.
	 * @param array<string, mixed> $attributes The block's settings.
	 * @param int                  $post_id    The post being edited, if any.
	 * @return string The preview's HTML.
	 */
	protected function preview_block( string $name, array $attributes = array(), int $post_id = 0 ): string {
		$params = array(
			'context'    => 'edit',
			'attributes' => $attributes,
		);
		if ( $post_id ) {
			$params['post_id'] = $post_id;
		}
		$preview = $this->rest( 'GET', '/wp/v2/block-renderer/' . $name, $params );
		$this->assertSame( 200, $preview->get_status(), $this->refusal( $preview ) );

		return $preview->get_data()['rendered'];
	}

	/**
	 * A catch's, fishing session's or post's page as a visitor gets it, whoever is signed in.
	 *
	 * @param int $post_id The record.
	 * @return string The page's HTML.
	 */
	protected function page_as_visitor( int $post_id ): string {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $post_id ) );
		wp_set_current_user( $user );
		$this->assertSame( 200, $page['status'] );

		return $page['html'];
	}

	/**
	 * Requests a published page holding blocks, as a visitor.
	 *
	 * @param string $blocks The page's block markup.
	 * @return string The page's HTML.
	 */
	protected function page_holding( string $blocks ): string {
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $blocks,
			)
		);
		wp_set_current_user( 0 );
		$page = $this->request_page( get_permalink( $page_id ) );
		$this->assertSame( 200, $page['status'] );

		return $page['html'];
	}

	/**
	 * A catch as the catches route gives it in the edit context, to the signed-in user.
	 *
	 * @param int $catch_id The catch.
	 * @return array<string, mixed> The route's answer.
	 */
	protected function read_catch( int $catch_id ): array {
		$response = $this->rest( 'GET', '/wp/v2/catches/' . $catch_id, array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}

	/**
	 * Opens one of creel's screens under the Catches menu as the signed-in user, as wp-admin
	 * does: the menu is built, then the screen's scripts are loaded and it's printed.
	 *
	 * @param string $page The screen's page, such as creel-import.
	 * @return string The screen's HTML.
	 */
	protected function catches_screen( string $page ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$parent = 'edit.php?post_type=' . Catches::POST_TYPE;
		$before = array(
			'pagenow'     => $GLOBALS['pagenow'] ?? null,
			'plugin_page' => $GLOBALS['plugin_page'] ?? null,
			'typenow'     => $GLOBALS['typenow'] ?? null,
		);
		// What wp-admin/admin.php sets for a plugin's screen under a post type's menu.
		$GLOBALS['pagenow']     = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		$GLOBALS['plugin_page'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		$GLOBALS['typenow']     = Catches::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.

		try {
			do_action( 'admin_menu' );
			$page_hook = get_plugin_page_hook( $page, $parent );
			$this->assertNotNull( $page_hook, "Catches › {$page} should exist." );
			set_current_screen( $page_hook );
			do_action( 'admin_enqueue_scripts', $page_hook );
			ob_start();
			do_action( $page_hook );

			return (string) ob_get_clean();
		} finally {
			foreach ( $before as $name => $value ) {
				$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what was there.
			}
		}
	}

	/**
	 * Uploads a file through creel's uploads routes as the signed-in user, as creel's uploader
	 * does: it starts the upload, then sends the file in pieces.
	 *
	 * @param string               $bytes  The file.
	 * @param string               $name   Its name.
	 * @param array<string, mixed> $target What it joins: array( 'record' => a catch's ID ) or
	 *                                     array( 'new_catch' => true ).
	 * @param int                  $piece  How many bytes to send at a time, or 0 for all at once.
	 * @return WP_REST_Response The answer to the last request: the start's, if it was refused, or
	 *                          else the last piece's.
	 */
	protected function upload_file( string $bytes, string $name, array $target, int $piece = 0 ): WP_REST_Response {
		$started = $this->start_upload( $bytes, $name, $target );
		if ( $started->is_error() ) {
			return $started;
		}

		$upload = $started->get_data()['upload'];
		$length = strlen( $bytes );
		$piece  = $piece > 0 ? $piece : max( 1, $length );
		for ( $offset = 0; $offset < $length; $offset += $piece ) {
			$sent = $this->send_piece( $upload, $offset, substr( $bytes, $offset, $piece ) );
			if ( $sent->is_error() ) {
				return $sent;
			}
		}

		return $sent;
	}

	/**
	 * Starts an upload through creel's uploads routes as the signed-in user.
	 *
	 * @param string               $bytes  The file, whose size is given.
	 * @param string               $name   Its name.
	 * @param array<string, mixed> $target What it joins, as upload_file() takes it.
	 * @param array<string, mixed> $more   More of what the uploader sends, such as modified.
	 */
	protected function start_upload( string $bytes, string $name, array $target, array $more = array() ): WP_REST_Response {
		return $this->rest(
			'POST',
			'/creel/v1/uploads',
			array(
				'name' => $name,
				'size' => strlen( $bytes ),
				'type' => wp_check_filetype( $name )['type'] ? wp_check_filetype( $name )['type'] : 'application/octet-stream',
			) + $more + $target
		);
	}

	/**
	 * Sends one piece of an upload through creel's uploads routes as the signed-in user.
	 *
	 * @param string $upload The upload's ID.
	 * @param int    $offset Where the piece starts in the file.
	 * @param string $bytes  The piece.
	 */
	protected function send_piece( string $upload, int $offset, string $bytes ): WP_REST_Response {
		$request = new WP_REST_Request( 'PUT', '/creel/v1/uploads/' . $upload );
		$request->set_query_params( array( 'offset' => $offset ) );
		$request->set_header( 'Content-Type', 'application/octet-stream' );
		$request->set_body( $bytes );

		return rest_do_request( $request );
	}

	/**
	 * Adds a file to a catch or fishing session through creel's uploader, which must take it.
	 *
	 * @param string $bytes     The file.
	 * @param string $name      Its name.
	 * @param int    $record_id The catch's or session's ID.
	 * @return int The file's attachment ID.
	 */
	protected function add_file_to( string $bytes, string $name, int $record_id ): int {
		$response = $this->upload_file( $bytes, $name, array( 'record' => $record_id ) );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data()['added']['attachment'];
	}

	/**
	 * Uploads a file to the Media Library through WordPress's media route as the signed-in user,
	 * as the block editor and other programs do.
	 *
	 * @param string $bytes   The file.
	 * @param string $name    Its name.
	 * @param int    $post_id The post it's uploaded to, as the block editor uploads, or 0 for none.
	 */
	protected function upload_to_media_library( string $bytes, string $name, int $post_id = 0 ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		if ( $post_id ) {
			$request->set_param( 'post', $post_id );
		}
		$request->set_header( 'Content-Type', wp_check_filetype( $name )['type'] ? wp_check_filetype( $name )['type'] : 'application/octet-stream' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="' . $name . '"' );
		$request->set_body( $bytes );

		return rest_do_request( $request );
	}

	/**
	 * The files the Add Media window lists on a record's edit screen as the signed-in user opens it:
	 * its first page, newest first, as wp-admin's media script asks admin-ajax.php for it.
	 *
	 * @param int                  $post_id The record being edited.
	 * @param array<string, mixed> $query   More of the window's query, such as post_mime_type for its Images filter.
	 * @return array<int, array<string, mixed>> The files, in the order the window gets them.
	 */
	protected function media_window( int $post_id, array $query = array() ): array {
		$answer = $this->admin_ajax(
			'wp_ajax_query_attachments',
			array(
				'action'  => 'query-attachments',
				'post_id' => (string) $post_id,
				'query'   => $query + array(
					'orderby'        => 'date',
					'order'          => 'DESC',
					'posts_per_page' => '80',
					'paged'          => '1',
				),
			)
		);
		$this->assertTrue( $answer['success'], 'The window should get its files.' );

		return $answer['data'];
	}

	/**
	 * Places a file in a session's story from its Add Media window, as WordPress's window sends it
	 * to the classic editor: a photo at its large size, linked to its file, or a video as WordPress's
	 * script writes its [video] shortcode.
	 *
	 * @param int $session_id    The session's ID.
	 * @param int $attachment_id The file's attachment ID.
	 * @return string What the window puts in the story.
	 */
	protected function placed_in_story( int $session_id, int $attachment_id ): string {
		$address = (string) wp_get_attachment_url( $attachment_id );
		$size    = wp_get_attachment_metadata( $attachment_id );
		$poster  = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $attachment_id ), 'full' );
		$answer  = $this->admin_ajax(
			'wp_ajax_send_attachment_to_editor',
			array(
				'nonce'      => wp_create_nonce( 'media-send-to-editor' ),
				'post_id'    => (string) $session_id,
				'attachment' => array(
					'id'         => (string) $attachment_id,
					'align'      => 'none',
					'image-size' => 'large',
					'url'        => $address,
				),
				'html'       => sprintf( '[video poster="%s" width="%d" height="%d" mp4="%s"][/video]', $poster ? $poster[0] : '', $size['width'] ?? 0, $size['height'] ?? 0, $address ),
			)
		);
		$this->assertTrue( $answer['success'], 'The window should place the file.' );

		return $answer['data'];
	}

	/**
	 * Sends a request to an admin-ajax.php action as the signed-in user, as wp-admin's scripts do.
	 *
	 * @param string               $handler WordPress's handler for the action, such as wp_ajax_query_attachments.
	 * @param array<string, mixed> $request What the script sends.
	 * @return array<string, mixed> The JSON answer, decoded.
	 */
	protected function admin_ajax( string $handler, array $request ): array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

		$_POST    = wp_slash( $request );
		$_REQUEST = $_POST;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
		// Some actions send headers, which the test run has already sent.
		$previous = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Lets an action send headers, as it would in a real request.
			static function ( int $level, string $message, string $file = '', int $line = 0 ) use ( &$previous ): bool {
				return str_starts_with( $message, 'Cannot modify header information' ) || ( $previous && $previous( $level, $message, $file, $line ) );
			}
		);
		ob_start();
		try {
			$handler();
			$this->fail( 'The action should end the request.' );
		} catch ( WPDieException $end ) {
			$answer = json_decode( (string) ob_get_contents(), true );
		} finally {
			ob_end_clean();
			restore_error_handler();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );
			$_POST    = array();
			$_REQUEST = array();
		}
		$this->assertIsArray( $answer, 'The action should answer with JSON.' );

		return $answer;
	}

	/**
	 * Every file in the uploads folder.
	 *
	 * @return string[] The files' paths.
	 */
	protected function files_in_uploads(): array {
		$basedir = wp_upload_dir()['basedir'];
		if ( ! is_dir( $basedir ) ) {
			return array();
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $basedir, FilesystemIterator::SKIP_DOTS ) );

		return array_values( array_map( static fn( SplFileInfo $file ): string => $file->getPathname(), iterator_to_array( $files ) ) );
	}

	/**
	 * Every file WordPress stores for an attachment: the file shown, the original it was made
	 * from (when WordPress made a scaled or turned copy), and each smaller size.
	 *
	 * @param int $attachment_id The attachment.
	 * @return string[] The files' paths.
	 */
	protected function stored_files( int $attachment_id ): array {
		$file     = get_attached_file( $attachment_id );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$files    = array( $file );
		if ( ! empty( $metadata['original_image'] ) ) {
			$files[] = dirname( $file ) . '/' . $metadata['original_image'];
		}
		foreach ( $metadata['sizes'] ?? array() as $size ) {
			$files[] = dirname( $file ) . '/' . $size['file'];
		}
		foreach ( $files as $stored ) {
			$this->assertFileExists( $stored );
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Checks that a stored file holds none of a sample's metadata: no EXIF besides its rotation,
	 * and none of the made-up camera, image ID, XMP, caption, comment or trailer.
	 *
	 * @param string $file The file's path.
	 */
	protected function assert_no_metadata( string $file ): void {
		$name = basename( $file );
		$exif = @exif_read_data( $file, null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
		if ( is_array( $exif ) ) {
			$this->assertArrayNotHasKey( 'GPS', $exif, "{$name} should hold no position." );
			$this->assertArrayNotHasKey( 'EXIF', $exif, "{$name} should hold no time or camera details." );
			$this->assertSame( array(), array_diff( array_keys( $exif['IFD0'] ?? array() ), array( 'Orientation' ) ), "{$name} should hold no EXIF besides its rotation." );
		}

		$bytes = (string) file_get_contents( $file );
		foreach ( array( 'Made-up', 'C0FFEE00' ) as $left_out ) {
			$this->assertStringNotContainsString( $left_out, $bytes, "{$name} should hold none of the sample's metadata." );
		}
	}

	/**
	 * Runs one of creel's Site Health tests, as Tools › Site Health does.
	 *
	 * @param string $test The test's ID.
	 * @return array<string, mixed> Its result: status, label, description and actions.
	 */
	protected function site_health( string $test ): array {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		$found = WP_Site_Health::get_tests()['direct'][ $test ] ?? null;
		$this->assertIsArray( $found, "creel should add the {$test} Site Health test." );

		return call_user_func( $found['test'] );
	}

	/**
	 * A photo as the owner's phone takes it: when, where and which image, with a camera and a
	 * comment. The position is made up, out at sea.
	 *
	 * @param string $taken     When it was taken, as EXIF writes it.
	 * @param float  $latitude  Where, or 0.0 with $longitude for a photo with no position.
	 * @param float  $longitude Where.
	 * @param string $image_id  The camera's ID for it.
	 */
	protected function catch_photo( string $taken = '2026:06:14 06:32:10', float $latitude = 12.3456, float $longitude = -45.6789, string $image_id = 'C0FFEE00C0FFEE00C0FFEE00C0FFEE00' ): string {
		$photo = Sample_Image::jpeg( 400, 200 )
			->taken( $taken, '47', '-05:00' )
			->with_image_id( $image_id )
			->by_camera( 'Made-up Camera Co' )
			->with_comment( 'Made-up comment' );
		if ( 0.0 !== $latitude || 0.0 !== $longitude ) {
			$photo = $photo->at( $latitude, $longitude );
		}

		return $photo->bytes();
	}

	/**
	 * A still the owner's phone grabbed from a clip: its time has no sub-seconds, so every still
	 * of a clip says the same whole second.
	 *
	 * @param int    $width    Its width, which sets one still's contents apart from another's.
	 * @param string $image_id The camera's ID for it, or '' for none.
	 */
	protected function still( int $width, string $image_id = '' ): string {
		$still = Sample_Image::jpeg( $width, 200 )->taken( '2026:06:14 07:32:10', '', '-04:00' );

		return ( '' !== $image_id ? $still->with_image_id( $image_id ) : $still )->bytes();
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
	 * Adds a fishing session through creel's data layer and publishes it.
	 *
	 * @param array<string, mixed> $fields The session's fields, as Sessions::create() takes them.
	 * @return int The session's ID.
	 */
	protected function publish_session( array $fields ): int {
		$session_id = Sessions::create( $fields );
		$this->assertIsInt( $session_id, 'The session should be created.' );
		$this->assertTrue( Sessions::publish( $session_id ), 'The session should be published.' );

		return $session_id;
	}

	/**
	 * Saves a catch as the catch editor does, through the catches route as the signed-in user,
	 * and checks it was saved.
	 *
	 * @param int                  $catch_id The catch's ID.
	 * @param array<string, mixed> $changes  The fields changed, as the route takes them, such as
	 *                                       local_date, species (term IDs) or status.
	 * @return array<string, mixed> The route's answer.
	 */
	protected function save_catch( int $catch_id, array $changes ): array {
		$response = $this->rest( 'POST', "/wp/v2/catches/{$catch_id}", $changes );
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data();
	}

	/**
	 * A record's comment status, as its editor reads it for the Allow comments tick, through its
	 * route as the signed-in user: open or closed.
	 *
	 * @param int $record_id The catch or fishing session.
	 */
	protected function comment_status_of( int $record_id ): string {
		$response = $this->rest(
			'GET',
			Catches::POST_TYPE === get_post_type( $record_id ) ? "/wp/v2/catches/{$record_id}" : "/wp/v2/sessions/{$record_id}",
			array( 'context' => 'edit' )
		);
		$this->assertSame( 200, $response->get_status(), $this->refusal( $response ) );

		return $response->get_data()['comment_status'];
	}

	/**
	 * Fills in a record's edit screen as the signed-in user and presses a button, as a browser
	 * submits the form, then follows WordPress back to the edit screen.
	 *
	 * The form is the edit screen's own: its meta boxes are drawn, and every field they hold is
	 * sent with its value, as typed over by the user.
	 *
	 * @param int                    $post_id The record's ID.
	 * @param array<string, ?string> $typed   What the user types or picks, by field name. Null unticks a box.
	 * @param string                 $button  The button pressed: publish (Publish) or save (Save Draft).
	 * @return string The notices on the edit screen WordPress returns to.
	 */
	protected function submit_edit_form( int $post_id, array $typed, string $button = 'publish' ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';

		$post_type = get_post_type( $post_id );
		$form      = array_merge(
			$this->form_fields( $this->edit_screen_boxes( $post_id ) ),
			// The fields the edit screen holds outside its meta boxes.
			array(
				'action'               => 'editpost',
				'post_ID'              => (string) $post_id,
				'post_type'            => $post_type,
				'original_post_status' => (string) get_post_status( $post_id ),
				'post_title'           => get_post( $post_id )->post_title,
			),
			$typed,
			array( $button => 'Pressed' )
		);
		// A box the user unticks isn't sent at all.
		$form  = array_filter( $form, static fn( ?string $value ): bool => null !== $value );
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
			redirect_post( $post_id );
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
		set_current_screen( $post_type );
		ob_start();
		do_action( 'admin_notices' );

		return (string) ob_get_clean();
	}

	/**
	 * Changes a post with its list's Quick Edit as the signed-in user and presses Update, as
	 * wp-admin's script sends it to admin-ajax.php.
	 *
	 * @param int                   $post_id The post's ID, such as a fishing session's.
	 * @param array<string, string> $typed   What the user types over, by field name, such as post_title.
	 * @return string Why WordPress refused, or '' once it saved the post.
	 */
	protected function quick_edit( int $post_id, array $typed ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

		$post     = get_post( $post_id );
		$_POST    = wp_slash(
			array_merge(
				array(
					'action'        => 'inline-save',
					'_inline_edit'  => wp_create_nonce( 'inlineeditnonce' ),
					'post_ID'       => (string) $post_id,
					'post_type'     => $post->post_type,
					'screen'        => 'edit-' . $post->post_type,
					'post_view'     => 'list',
					// The Quick Edit fields, filled in as the list shows the post.
					'post_title'    => $post->post_title,
					'post_name'     => $post->post_name,
					'post_password' => '',
					'_status'       => $post->post_status,
					'aa'            => mysql2date( 'Y', $post->post_date ),
					'mm'            => mysql2date( 'm', $post->post_date ),
					'jj'            => mysql2date( 'd', $post->post_date ),
					'hh'            => mysql2date( 'H', $post->post_date ),
					'mn'            => mysql2date( 'i', $post->post_date ),
					'ss'            => mysql2date( 's', $post->post_date ),
				),
				$typed
			)
		);
		$_REQUEST = $_POST;

		// What wp-admin/admin-ajax.php does with the request. WordPress's handler ends with wp_die().
		add_action( 'wp_ajax_inline-save', 'wp_ajax_inline_save', 1 );
		ob_start();
		try {
			do_action( 'wp_ajax_inline-save' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			$this->fail( 'Quick Edit should end the request.' );
		} catch ( WPDieException $end ) {
			return $end->getMessage();
		} finally {
			ob_end_clean();
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Sets Settings › creel › Privacy, as its screen saves them, keeping the other settings.
	 *
	 * @param array<string, mixed> $privacy The privacy settings to change, such as default_level or cell_size.
	 */
	protected function set_privacy( array $privacy ): void {
		update_option( 'creel_settings', $privacy + (array) get_option( 'creel_settings', array() ) );
	}

	/**
	 * The data a page's first creel map is drawn from: a pin or a cell.
	 *
	 * @param string $html The page.
	 * @return array<string, mixed>|null The data, or null if the page has no map data.
	 */
	protected function map_data( string $html ): ?array {
		$page = new WP_HTML_Tag_Processor( $html );
		while ( $page->next_tag() ) {
			$data = $page->get_attribute( 'data-creel-map' );
			if ( is_string( $data ) ) {
				return json_decode( $data, true );
			}
		}

		return null;
	}

	/**
	 * What a page's first map legend says, as text: the words its (i) button opens.
	 *
	 * @param string $html The page.
	 * @return string|null The words, or null if the page has no legend.
	 */
	protected function map_legend( string $html ): ?string {
		if ( ! preg_match( '#<p class="creel-map-legend-text"[^>]*>(.*?)</p>#s', $html, $legend ) ) {
			return null;
		}

		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $legend[1] ) ) );
	}

	/**
	 * Checks that the next map legend shows only its (i) button at first, a button that says what
	 * it opens, then moves past the words it opens.
	 *
	 * @param WP_HTML_Tag_Processor $html  The page, before the legend.
	 * @param string                $which Which legend, for the failure's message.
	 * @return string The id of the words the button opens.
	 */
	protected function assertLegendBehindClosedButton( WP_HTML_Tag_Processor $html, string $which ): string {
		$this->assertTrue( $html->next_tag( array( 'class_name' => 'creel-map-legend-button' ) ), "{$which}'s (i) button." );
		$this->assertSame( 'BUTTON', $html->get_tag() );
		$this->assertSame( 'button', $html->get_attribute( 'type' ) );
		$this->assertSame( 'Map legend', $html->get_attribute( 'aria-label' ), "{$which}'s button says what it opens." );
		$this->assertSame( 'false', $html->get_attribute( 'aria-expanded' ), "{$which} is closed at first." );
		$opens = (string) $html->get_attribute( 'aria-controls' );

		$this->assertTrue( $html->next_tag( array( 'class_name' => 'creel-map-legend-text' ) ), "{$which}'s words." );
		$this->assertNotSame( '', $opens );
		$this->assertSame( $opens, $html->get_attribute( 'id' ), "{$which}'s button opens its words." );
		$this->assertTrue( $html->get_attribute( 'hidden' ), "Only {$which}'s button shows at first." );

		return $opens;
	}

	/**
	 * Prints wp-admin's notices for the signed-in user, as WordPress does at the top of each screen.
	 */
	protected function admin_notices(): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'dashboard' );
		ob_start();
		do_action( 'admin_notices' );

		return trim( (string) ob_get_clean() );
	}

	/**
	 * The catch list as wp-admin/edit.php draws it for the signed-in user.
	 *
	 * @param array<string, string> $query What the list's address asks for besides the post type,
	 *                                     such as a view, a filter or an order.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	protected function catch_list( array $query = array() ): string {
		return $this->post_list( Catches::POST_TYPE, $query );
	}

	/**
	 * All Sessions as wp-admin/edit.php draws it for the signed-in user.
	 *
	 * @param array<string, string> $query What the list's address asks for besides the post type,
	 *                                     such as a view, a filter or an order.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	protected function session_list( array $query = array() ): string {
		return $this->post_list( Sessions::POST_TYPE, $query );
	}

	/**
	 * The Gear list as wp-admin/edit.php draws it for the signed-in user.
	 *
	 * @param array<string, string> $query What the list's address asks for besides the post type,
	 *                                     such as a view, a filter or an order.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	protected function gear_list_screen( array $query = array() ): string {
		return $this->post_list( Gear::POST_TYPE, $query );
	}

	/**
	 * The Media Library's list as wp-admin/upload.php?mode=list draws it for the signed-in user.
	 *
	 * @param array<string, string> $query What the list's address asks for besides the mode, such
	 *                                     as a filter.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	protected function media_library_list( array $query = array() ): string {
		return $this->admin_list( 'upload', 'upload', 'WP_Media_List_Table', array( 'mode' => 'list' ) + $query );
	}

	/**
	 * A post type's list as wp-admin/edit.php draws it for the signed-in user.
	 *
	 * @param string                $post_type The post type.
	 * @param array<string, string> $query     What the list's address asks for besides the post type.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	private function post_list( string $post_type, array $query ): string {
		return $this->admin_list( 'edit', 'edit-' . $post_type, 'WP_Posts_List_Table', array( 'post_type' => $post_type ) + $query );
	}

	/**
	 * A wp-admin list as its screen draws it for the signed-in user, once wp-admin/admin.php has
	 * fired the screen's load- action.
	 *
	 * @param string                $page        The screen's file in wp-admin, without .php, such as edit.
	 * @param string                $screen_id   The screen's ID, such as edit-creel_catch.
	 * @param string                $table_class WordPress's list table class for it.
	 * @param array<string, string> $query       What the list's address asks for.
	 * @return string The list's HTML, with its views, filters and bulk actions.
	 */
	private function admin_list( string $page, string $screen_id, string $table_class, array $query ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( $screen_id );
		// The request the screen answers, whatever an earlier test left.
		$server                 = $_SERVER;
		$_GET                   = $query;
		$_REQUEST               = $_GET;
		$_SERVER['REQUEST_URI'] = "/wp-admin/{$page}.php?" . http_build_query( $_GET );
		$_SERVER['PHP_SELF']    = "/wp-admin/{$page}.php";
		try {
			do_action( "load-{$page}.php" ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			$table = _get_list_table( $table_class, array( 'screen' => get_current_screen() ) );
			$table->prepare_items();
			ob_start();
			// As wp-admin prints them: the views above the table.
			$table->views();
			$table->display();

			return (string) ob_get_clean();
		} finally {
			$_SERVER  = $server; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Put back as it was.
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Runs one of a list's bulk actions on some records as the signed-in user, as
	 * wp-admin/edit.php does: the catch list's, or another post type's.
	 *
	 * @param string $action    The action picked.
	 * @param int[]  $post_ids  The records ticked.
	 * @param string $post_type The list's post type.
	 * @return string Where WordPress goes back to afterwards.
	 */
	protected function bulk_action( string $action, array $post_ids, string $post_type = Catches::POST_TYPE ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . $post_type );

		return apply_filters( 'handle_bulk_actions-edit-' . $post_type, admin_url( 'edit.php?post_type=' . $post_type ), $action, $post_ids ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
	}

	/**
	 * The notices at the top of the list WordPress goes back to, such as the catch list.
	 *
	 * @param string $url The list's address, with its post_type.
	 */
	protected function list_notices( string $url ): string {
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $_GET );
		set_current_screen( 'edit-' . $_GET['post_type'] );
		ob_start();
		do_action( 'admin_notices' );
		$_GET = array();

		return (string) ob_get_clean();
	}

	/**
	 * Follows a link to an admin-post.php action as the signed-in user, as wp-admin/admin-post.php does.
	 *
	 * @param string $link The link.
	 * @return string Where WordPress goes back to afterwards.
	 */
	protected function follow_admin_link( string $link ): string {
		wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $_GET );
		$_REQUEST = $_GET;
		$this->in_wp_admin();
		add_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX, 2 );
		try {
			do_action( 'admin_post_' . $_GET['action'] );
			$this->fail( 'The action should go back to wp-admin.' );
		} catch ( Redirect_Exception $redirect ) {
			return $redirect->location;
		} finally {
			remove_filter( 'wp_redirect', array( Redirect_Exception::class, 'raise' ), PHP_INT_MAX );
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Does what every wp-admin request does before its screen or action (admin_init), such as
	 * registering Settings › creel's sanitizing of creel's settings, as wp-admin/admin.php,
	 * admin-post.php and admin-ajax.php do. The Plugins screen activates a plugin after it.
	 */
	protected function in_wp_admin(): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'dashboard' );
		// A test can't send HTTP headers, and these two do on every wp-admin request.
		remove_action( 'admin_init', 'wp_admin_headers' );
		remove_action( 'admin_init', 'send_frame_options_header' );
		// Nor ask WordPress.org for updates, which would show WordPress's own notices too.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
		do_action( 'admin_init' );
	}

	/**
	 * Opens Settings › creel as the signed-in user, as wp-admin/options-general.php?page=creel does.
	 *
	 * @return string The screen's HTML.
	 */
	protected function settings_screen(): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$before = array(
			'pagenow'     => $GLOBALS['pagenow'] ?? null,
			'plugin_page' => $GLOBALS['plugin_page'] ?? null,
		);
		// What wp-admin/admin.php sets for a plugin's screen.
		$GLOBALS['pagenow']     = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		$GLOBALS['plugin_page'] = 'creel'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wp-admin sets it.
		set_current_screen( 'settings_page_creel' );
		// A test can't send HTTP headers, and these two do on every wp-admin screen.
		remove_action( 'admin_init', 'wp_admin_headers' );
		remove_action( 'admin_init', 'send_frame_options_header' );
		// A request starts with no sections or fields: an earlier test's, such as one with ffmpeg,
		// mustn't show.
		$GLOBALS['wp_settings_sections'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As a new request has it.
		$GLOBALS['wp_settings_fields']   = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As a new request has it.

		try {
			do_action( 'admin_menu' );
			do_action( 'admin_init' );

			$page_hook = get_plugin_page_hook( 'creel', 'options-general.php' );
			$this->assertNotNull( $page_hook, 'Settings › creel should exist.' );
			ob_start();
			do_action( $page_hook );

			return (string) ob_get_clean();
		} finally {
			foreach ( $before as $name => $value ) {
				$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what was there.
			}
		}
	}

	/**
	 * Activates creel as on a site that has never had it, so it makes what a fresh journal starts
	 * with, such as the Catches, Sessions, Map and Gear pages.
	 */
	protected function activate_fresh_journal(): void {
		// What an earlier activation made, such as the test suite's own, wasn't there on a fresh site.
		foreach ( Starting_Content::made_pages() as $page_id ) {
			if ( $page_id ) {
				wp_delete_post( $page_id, true );
			}
		}
		delete_option( Starting_Content::OPTION );
		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
	}

	/**
	 * Starts a request as every page load, REST call and WP-CLI command does once WordPress has
	 * loaded (wp_loaded), which is when creel looks at its data version and starts any upgrade the
	 * journal is missing.
	 */
	protected function start_a_request(): void {
		do_action( 'wp_loaded' );
	}

	/**
	 * Leaves the journal at an older data version, as an older creel left it. A test of an upgrade
	 * step starts here: it writes the data in the old shape, then starts a request (start_a_request()) and
	 * runs the background jobs (run_background_jobs()) as the first page loads after an update do.
	 *
	 * @param int $version The data version the journal's data is in.
	 */
	protected function journal_at_data_version( int $version ): void {
		update_option( 'creel_data_version', array( 'version' => $version ) + (array) get_option( 'creel_data_version', array() ) );
	}

	/**
	 * Fakes Open-Meteo for the rest of the test (see Fake_Open_Meteo), so creel never reaches it.
	 *
	 * @return Fake_Open_Meteo The fake, which keeps each request it's sent.
	 */
	protected function fake_open_meteo(): Fake_Open_Meteo {
		$this->open_meteo ??= new Fake_Open_Meteo();

		return $this->open_meteo;
	}

	/**
	 * Fails a test whose request would reach Open-Meteo, unfaked. Hooked to pre_http_request, after
	 * the fake.
	 *
	 * @param mixed                $pre  What answers the request so far: false to send it.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  Its address.
	 * @return mixed What answers it.
	 */
	public function refuse_open_meteo( mixed $pre, array $args, string $url ): mixed {
		if ( false === $pre && Weather_Source::HOST === wp_parse_url( $url, PHP_URL_HOST ) ) {
			$this->fail( 'A test reached Open-Meteo: fake it with fake_open_meteo().' );
		}

		return $pre;
	}

	/**
	 * Ticks Settings › creel's "Look up the weather", with Open-Meteo faked (fake_open_meteo()), so
	 * catches get their weather when the background jobs run (run_background_jobs()).
	 *
	 * @return Fake_Open_Meteo The fake, which keeps each request it's sent.
	 */
	protected function look_up_weather(): Fake_Open_Meteo {
		$open_meteo = $this->fake_open_meteo();
		update_option( 'creel_settings', array( 'look_up_weather' => true ) + (array) get_option( 'creel_settings', array() ) );

		return $open_meteo;
	}

	/**
	 * Fakes the USGS Water Data API for the rest of the test (see Fake_Usgs), so creel never
	 * reaches it.
	 *
	 * @return Fake_Usgs The fake, which keeps each request it's sent.
	 */
	protected function fake_usgs(): Fake_Usgs {
		$this->usgs ??= new Fake_Usgs();

		return $this->usgs;
	}

	/**
	 * Fails a test whose request would reach the USGS, unfaked. Hooked to pre_http_request, after
	 * the fake.
	 *
	 * @param mixed                $pre  What answers the request so far: false to send it.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  Its address.
	 * @return mixed What answers it.
	 */
	public function refuse_usgs( mixed $pre, array $args, string $url ): mixed {
		if ( false === $pre && Gauge_Source::HOST === wp_parse_url( $url, PHP_URL_HOST ) ) {
			$this->fail( 'A test reached the USGS: fake it with fake_usgs().' );
		}

		return $pre;
	}

	/**
	 * Ticks Settings › creel's "Look up river gauges", with the USGS faked (fake_usgs()), so
	 * catches at a location with a gauge get their water when the background jobs run
	 * (run_background_jobs()).
	 *
	 * @param string $key The api.data.gov key to set, or '' for none.
	 * @return Fake_Usgs The fake, which keeps each request it's sent.
	 */
	protected function look_up_gauges( string $key = '' ): Fake_Usgs {
		$usgs = $this->fake_usgs();
		update_option(
			'creel_settings',
			array(
				'look_up_gauges'   => true,
				'api_data_gov_key' => $key,
			) + (array) get_option( 'creel_settings', array() )
		);

		return $usgs;
	}

	/**
	 * A location with one of Fake_Usgs's gauges.
	 *
	 * @param string $name  Its name.
	 * @param string $gauge The gauge's ID, one of Fake_Usgs::GAUGES.
	 * @return int Its term ID.
	 */
	protected function location_with_gauge( string $name, string $gauge ): int {
		$location_id = Locations::create( $name );
		$this->assertIsInt( $location_id );
		$this->assertTrue(
			Locations::update(
				$location_id,
				array(
					'gauge' => array(
						'id'   => $gauge,
						'name' => Fake_Usgs::GAUGES[ $gauge ][0],
					),
				)
			)
		);

		return $location_id;
	}

	/**
	 * Runs creel's background jobs that are due, as WP-Cron does on a later page load, until none
	 * is left: a job may schedule the next.
	 */
	protected function run_background_jobs(): void {
		for ( $round = 0; $round < 100; $round++ ) {
			$due = array();
			foreach ( _get_cron_array() as $timestamp => $hooks ) {
				foreach ( $hooks as $hook => $events ) {
					if ( $timestamp <= time() && str_starts_with( $hook, 'creel_' ) ) {
						foreach ( $events as $event ) {
							$due[] = array( $timestamp, $hook, $event['args'] );
						}
					}
				}
			}
			if ( ! $due ) {
				return;
			}

			foreach ( $due as list( $timestamp, $hook, $args ) ) {
				// As wp-cron.php does: a single job is taken off the schedule before it runs.
				wp_unschedule_event( $timestamp, $hook, $args );
				do_action_ref_array( $hook, $args );
			}
		}

		$this->fail( 'creel\'s background jobs should finish.' );
	}

	/**
	 * Draws the meta boxes of a record's edit screen, as wp-admin/post.php does.
	 *
	 * @param int $post_id The record's ID.
	 * @return string The boxes' HTML.
	 */
	protected function edit_screen_boxes( int $post_id ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		$post = get_post( $post_id );
		set_current_screen( $post->post_type );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The edit screen sets it too.

		register_and_do_post_meta_boxes( $post );
		ob_start();
		foreach ( array( 'normal', 'advanced', 'side' ) as $context ) {
			do_meta_boxes( $post->post_type, $context, $post );
		}

		return (string) ob_get_clean();
	}

	/**
	 * The fields a form sends, with their current values: inputs, ticked boxes, picked options and text areas.
	 *
	 * @param string $html The form's HTML.
	 * @return array<string, string> Values by field name.
	 */
	protected function form_fields( string $html ): array {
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
	 * One of creel's sections on a page, such as its Catch facts.
	 *
	 * @param string $block The section block's name without creel/, such as catch-facts.
	 * @param string $html  The page.
	 * @return string The section's HTML.
	 */
	protected function section( string $block, string $html ): string {
		// The section's div, up to the </div> that closes it, past any divs inside it.
		$found = preg_match( '#<div[^>]*class="[^"]*wp-block-creel-' . preg_quote( $block, '#' ) . '\b[^>]*>(?<inside>(?:[^<]++|<(?!/?div\b)|<div\b[^>]*>(?&inside)</div>)*+)</div>#s', $html, $section );
		$this->assertSame( 1, $found, "The page should have a {$block} section." );

		return $section[0];
	}

	/**
	 * An element's classes.
	 *
	 * @param DOMElement $element The element.
	 * @return array<int, string>
	 */
	protected function classes( DOMElement $element ): array {
		return preg_split( '/\s+/', trim( $element->getAttribute( 'class' ) ) );
	}

	/**
	 * The elements an XPath query finds from an element.
	 *
	 * @param DOMElement $element The element the query starts from.
	 * @param string     $query   The query.
	 * @return array<int, DOMElement>
	 */
	protected function find( DOMElement $element, string $query ): array {
		return iterator_to_array( ( new DOMXPath( $element->ownerDocument ) )->query( $query, $element ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * An XPath test for an element having a class.
	 *
	 * @param string $class_name The class.
	 */
	protected function has_class( string $class_name ): string {
		return "contains(concat(' ', normalize-space(@class), ' '), ' {$class_name} ')";
	}

	/**
	 * An element's text, its spaces collapsed: as screen readers hear it, or as it shows.
	 *
	 * @param DOMElement $element            The element.
	 * @param bool       $for_screen_readers Whether to keep text only screen readers get.
	 */
	protected function text_of( DOMElement $element, bool $for_screen_readers = true ): string {
		$copy = $element->cloneNode( true );
		if ( ! $for_screen_readers ) {
			foreach ( $this->find( $copy, './/*[' . $this->has_class( 'screen-reader-text' ) . ']' ) as $hidden ) {
				$hidden->parentNode->removeChild( $hidden ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			}
		}

		return trim( preg_replace( '/\s+/', ' ', $copy->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * The creel blocks in one of creel's Site Editor layouts, in order, by name without creel/, as
	 * the signed-in user gets the layout.
	 *
	 * @param string $slug The layout's slug, such as single-creel_catch.
	 * @return string[]
	 */
	protected function layout_blocks( string $slug ): array {
		$layout = current( wp_list_filter( $this->rest( 'GET', '/wp/v2/templates' )->get_data(), array( 'slug' => $slug ) ) );
		$this->assertNotFalse( $layout, "The Site Editor should list the {$slug} layout." );
		$names = static function ( array $blocks ) use ( &$names ): array {
			$found = array();
			foreach ( $blocks as $block ) {
				if ( str_starts_with( (string) $block['blockName'], 'creel/' ) ) {
					$found[] = substr( $block['blockName'], strlen( 'creel/' ) );
				}
				array_push( $found, ...$names( $block['innerBlocks'] ) );
			}

			return $found;
		};

		return $names( parse_blocks( $layout['content']['raw'] ) );
	}

	/**
	 * The Conditions block, the weather panel, on a page.
	 *
	 * @param string $html The page.
	 * @return DOMElement The block.
	 */
	protected function conditions_panel( string $html ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'conditions', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$panel = ( new DOMXPath( $document ) )->query( '//body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $panel );

		return $panel;
	}

	/**
	 * The weather panel's lines of small tiles, each tile its icon's name, its label and its value.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array<int, array<int, array{string, string, string}>>
	 */
	protected function panel_lines( DOMElement $panel ): array {
		return array_map(
			fn( DOMElement $line ): array => array_map(
				function ( DOMElement $tile ): array {
					$icon = $this->find( $tile, './dt/*[local-name()="svg"]' );
					$this->assertCount( 1, $icon, 'A tile should have its icon in its term.' );
					$this->assertSame( 'true', $icon[0]->getAttribute( 'aria-hidden' ), 'The label says what the icon shows.' );

					return array(
						$this->icon_name( $icon[0] ),
						$this->text_of( $this->find( $tile, './dt' )[0] ),
						$this->text_of( $this->find( $tile, './dd' )[0] ),
					);
				},
				$this->find( $line, './div' )
			),
			$this->find( $panel, './/dl' )
		);
	}

	/**
	 * The weather panel's big tile: its icon's name, the air temperature, the sky's name, the texts
	 * on its line (the wind and the pressure), and how the wind's arrow is turned; null for each it
	 * lacks.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array{icon: ?string, temperature: ?string, sky: ?string, line: string[], arrow: ?string}|null
	 *         The tile, or null if the panel has none.
	 */
	protected function weather_tile( DOMElement $panel ): ?array {
		$tile = $this->find( $panel, './*[' . $this->has_class( 'creel-conditions-weather' ) . ']' );
		if ( ! $tile ) {
			return null;
		}
		$this->assertCount( 1, $tile );
		$icon  = $this->find( $tile[0], './*[local-name()="svg"]' );
		$text  = function ( string $class_name ) use ( $tile ): ?string {
			$part = $this->find( $tile[0], './/*[' . $this->has_class( $class_name ) . ']' );

			return $part ? $this->text_of( $part[0] ) : null;
		};
		$arrow = $this->find( $tile[0], './/*[' . $this->has_class( 'creel-conditions-arrow' ) . ']' );
		if ( $icon ) {
			$this->assertSame( 'true', $icon[0]->getAttribute( 'aria-hidden' ), 'The sky\'s name says what the icon shows.' );
		}

		return array(
			'icon'        => $icon ? $this->icon_name( $icon[0] ) : null,
			'temperature' => $text( 'creel-conditions-temperature' ),
			'sky'         => $text( 'creel-conditions-sky' ),
			'line'        => array_map( fn( DOMElement $part ): string => $this->text_of( $part ), $this->find( $tile[0], './/*[' . $this->has_class( 'creel-conditions-wind-and-pressure' ) . ']/span' ) ),
			'arrow'       => $arrow ? (string) preg_replace( '/^.*transform:\s*(rotate\([^)]*\)).*$/', '$1', $arrow[0]->getAttribute( 'style' ) ) : null,
		);
	}

	/**
	 * The credits under the weather panel: each one's text and where it links.
	 *
	 * @param DOMElement $panel The Conditions block.
	 * @return array<string, string>
	 */
	protected function panel_credits( DOMElement $panel ): array {
		$credits = array();
		foreach ( $this->find( $panel, './*[' . $this->has_class( 'creel-conditions-credits' ) . ']//a' ) as $link ) {
			$credits[ $this->text_of( $link ) ] = $link->getAttribute( 'href' );
		}

		return $credits;
	}

	/**
	 * The name of the creel icon an svg draws, such as dawn, from its creel-icon-dawn class.
	 *
	 * @param DOMElement $icon The svg.
	 */
	private function icon_name( DOMElement $icon ): string {
		return (string) preg_replace( '/^.*\bcreel-icon-(\S+).*$/', '$1', $icon->getAttribute( 'class' ) );
	}

	/**
	 * The name of the photo or video an element is or shows, without its extension or size: its
	 * photo's, its video's (a story's names its file in its source), or its video's poster's.
	 *
	 * @param DOMElement $element The element, such as a frame item, a square or an img.
	 * @return string The name, such as cover-photo, or '' if it shows none.
	 */
	protected function file_shown( DOMElement $element ): string {
		$shown = $this->find( $element, 'descendant-or-self::video | descendant-or-self::img' )[0] ?? null;
		if ( ! $shown ) {
			return '';
		}
		$file = $shown->getAttribute( 'src' ) ? $shown->getAttribute( 'src' ) : ( $this->find( $shown, './source' )[0] ?? null )?->getAttribute( 'src' );

		return preg_replace( '/(-\d+x\d+)?(-scaled)?\.\w+$/', '', basename( (string) wp_parse_url( (string) $file, PHP_URL_PATH ) ) );
	}

	/**
	 * Saves the angler's own catch layout, as the Site Editor does: a page of these blocks.
	 *
	 * @param string $blocks The layout's block markup.
	 */
	protected function customise_catch_layout( string $blocks ): void {
		$this->customise_layout( 'single-creel_catch', $blocks );
	}

	/**
	 * Saves the angler's own copy of one of creel's layouts, as the Site Editor does: a page of
	 * these blocks.
	 *
	 * @param string $slug   The layout's slug, such as single-creel_session.
	 * @param string $blocks The layout's block markup.
	 */
	protected function customise_layout( string $slug, string $blocks ): void {
		$user = get_current_user_id();
		$this->sign_in_as( 'administrator' );
		$saved = $this->rest( 'POST', '/wp/v2/templates/' . get_stylesheet() . '//' . $slug, array( 'content' => $blocks ) );
		$this->assertSame( 200, $saved->get_status(), $this->refusal( $saved ) );
		wp_set_current_user( $user );
	}

	/**
	 * Gives the theme these settings and styles in its theme.json, over any a test gave it before.
	 *
	 * @param array<string, mixed> $theme_json The theme.json's settings and styles.
	 */
	protected function theme_json( array $theme_json ): void {
		if ( $this->theme_json ) {
			remove_filter( 'wp_theme_json_data_theme', $this->theme_json );
		}
		$this->theme_json = static fn( WP_Theme_JSON_Data $theme ): WP_Theme_JSON_Data => $theme->update_with( array( 'version' => 3 ) + $theme_json );
		add_filter( 'wp_theme_json_data_theme', $this->theme_json );
		wp_clean_theme_json_cache();
	}

	/**
	 * A theme palette of these colours, by slug, each named after its slug, such as Accent-1 name.
	 *
	 * @param string ...$slugs The colours' slugs.
	 * @return array<string, mixed> The theme.json settings giving the theme the palette.
	 */
	protected function palette_of( string ...$slugs ): array {
		$palette = array_map(
			static fn( string $slug ): array => array(
				'slug'  => $slug,
				'name'  => ucfirst( $slug ) . ' name',
				'color' => '#' . substr( md5( $slug ), 0, 6 ),
			),
			$slugs
		);

		return array( 'settings' => array( 'color' => array( 'palette' => $palette ) ) );
	}

	/**
	 * The CSS custom properties of creel's public look a page prints (see Look), checking it prints
	 * them once.
	 *
	 * @param string $html The page.
	 * @return array<string, string> Each property's value, by name, such as --creel-icon-fill.
	 */
	protected function look_properties( string $html ): array {
		$this->assertSame( 1, preg_match_all( '#<style[^>]*\bid=[\'"]creel-look-inline-css[\'"][^>]*>(.*?)</style>#s', $html, $styles ), 'The page should print creel\'s look once.' );
		$this->assertSame( 1, preg_match( '#:root\s*\{([^}]*)\}#', $styles[1][0], $root ), 'The look should be custom properties of the page.' );
		$properties = array();
		foreach ( array_filter( array_map( 'trim', explode( ';', $root[1] ) ) ) as $declaration ) {
			list( $name, $value ) = array_map( 'trim', explode( ':', $declaration, 2 ) );
			$properties[ $name ]  = $value;
		}

		return $properties;
	}

	/**
	 * Requests one of the site's feeds, as a feed reader does: RSS 2.0, Atom, RSS 0.92 or RDF, of
	 * posts or of comments.
	 *
	 * @param string $url The feed's full address.
	 * @return string The feed's XML.
	 */
	protected function request_feed( string $url ): string {
		// The loop's post, which load_template() gives a template, as RDF reads it.
		global $post;

		$this->go_to( $url );
		$this->assertTrue( is_feed(), "{$url} should be a feed." );

		// The template do_feed() loads for the feed's format. Only RSS 2.0 and Atom have comment feeds.
		$format    = get_query_var( 'feed' );
		$format    = 'feed' === $format ? get_default_feed() : $format;
		$templates = array(
			'rss2' => 'feed-rss2',
			'atom' => 'feed-atom',
			'rss'  => 'feed-rss',
			'rdf'  => 'feed-rdf',
		);
		$this->assertArrayHasKey( $format, $templates, "{$url} should be a feed WordPress makes." );
		$template = $templates[ $format ] . ( is_comment_feed() && in_array( $format, array( 'rss2', 'atom' ), true ) ? '-comments' : '' );

		ob_start();
		// As WordPress's own feed tests do: the feed sends HTTP headers, which a test can't.
		@require ABSPATH . WPINC . "/{$template}.php"; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Headers only.

		return (string) ob_get_clean();
	}

	/**
	 * The items of the main feed, in RSS 2.0, as a feed reader reads them.
	 *
	 * @return array<int, array{title: string, link: string, date: string, description: string, content: string}>
	 *         The items, in order: each one's title, address, date, description (its summary, as
	 *         text) and content as HTML ('' under Settings › Reading's Excerpt).
	 */
	protected function main_feed_items(): array {
		$feed  = simplexml_load_string( $this->request_feed( home_url( '/feed/' ) ) );
		$items = array();
		foreach ( $feed->channel->item as $item ) {
			$items[] = array(
				'title'       => html_entity_decode( (string) $item->title, ENT_QUOTES | ENT_HTML5 ),
				'link'        => (string) $item->link,
				'date'        => (string) $item->pubDate, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- RSS 2.0's element.
				'description' => html_entity_decode( (string) $item->description, ENT_QUOTES | ENT_HTML5 ),
				'content'     => (string) $item->children( 'http://purl.org/rss/1.0/modules/content/' )->encoded,
			);
		}

		return $items;
	}

	/**
	 * The date so many days ago, where the site is, such as a record fished recently, which isn't
	 * back-filled. Counted from when the test first asked, so a test running past midnight gets the
	 * same date each time.
	 *
	 * @param int $days How many days ago.
	 * @return string The date, as YYYY-MM-DD.
	 */
	protected function days_ago( int $days ): string {
		$this->days_from ??= time();

		return wp_date( 'Y-m-d', strtotime( "-{$days} days", $this->days_from ) );
	}

	/**
	 * Waits until the clock has moved on to its next second, so what's done next is stamped later,
	 * to the second, than what was done before.
	 */
	protected function wait_for_the_next_second(): void {
		$second = time();
		while ( time() === $second ) {
			usleep( 10000 );
		}
	}

	/**
	 * Requests one of the site's sitemaps, as a search engine does.
	 *
	 * @param string $url The sitemap's full address, such as the index's (/wp-sitemap.xml).
	 * @return string The sitemap's XML, or '' if WordPress has nothing there.
	 */
	protected function request_sitemap( string $url ): string {
		// WordPress's test case drops the sitemaps after each test. Loading them again gives the
		// site their query vars back.
		$sitemaps = wp_sitemaps_get_server();
		$this->go_to( $url );

		// What WP_Sitemaps::render_sitemaps() does on a sitemap's address, without the headers and exit.
		$sitemap = (string) get_query_var( 'sitemap' );
		$this->assertNotSame( '', $sitemap, "{$url} should be a sitemap." );
		if ( 'index' === $sitemap ) {
			return (string) $sitemaps->renderer->get_sitemap_index_xml( $sitemaps->index->get_sitemap_list() );
		}
		$provider = $sitemaps->registry->get_provider( $sitemap );
		if ( ! $provider ) {
			return '';
		}
		$addresses = $provider->get_url_list( max( 1, (int) get_query_var( 'paged' ) ), (string) get_query_var( 'sitemap-subtype' ) );

		return $addresses ? (string) $sitemaps->renderer->get_sitemap_xml( $addresses ) : '';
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

		// Each request prints creel's look afresh, and only where it's needed, as a visitor's does,
		// though the test suite keeps what an earlier request loaded and printed (other styles stay
		// printed, as tests match their classes).
		wp_styles()->done = array_values( array_diff( wp_styles()->done, array( Creel\Look::STYLE ) ) );
		wp_dequeue_style( Creel\Look::STYLE );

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

	/**
	 * The file Tools › Export gives the signed-in user for "All content", or for one type of content.
	 *
	 * @param string $content What to export: all, or a post type.
	 * @return string The export file.
	 */
	protected function export_journal( string $content = 'all' ): string {
		require_once ABSPATH . 'wp-admin/includes/export.php';

		// export_wp() sends a download's headers, which can't be sent once the test runner has
		// printed: only that warning is let go.
		$previous = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- See above.
			static function ( int $level, string $message, string $file = '', int $line = 0 ) use ( &$previous ): bool {
				if ( str_starts_with( $message, 'Cannot modify header information' ) ) {
					return true;
				}

				return $previous ? (bool) $previous( $level, $message, $file, $line ) : false;
			},
			E_WARNING
		);
		ob_start();
		try {
			export_wp( array( 'content' => $content ) );
		} finally {
			$file = (string) ob_get_clean();
			restore_error_handler();
			// It walks the posts as a loop does.
			wp_reset_postdata();
			$GLOBALS['wp_query']->in_the_loop = false;
		}

		return $file;
	}

	/**
	 * Moves to a fresh site, as an angler sets one up to import their journal into: WordPress with
	 * creel just activated, and none of this site's content, files or creel's settings. The old site
	 * stays online, as the importer fetches its files from it (import_journal()).
	 *
	 * @param string $file The old site's export file, whose addresses outside its uploads, such as
	 *                     kept originals', are asked for now: the old site's records are gone after.
	 */
	protected function move_to_fresh_site( string $file ): void {
		global $wpdb;

		preg_match_all( '#<wp:attachment_url><!\[CDATA\[(.*?)\]\]></wp:attachment_url>#', $file, $addresses );
		$uploads = wp_upload_dir();
		foreach ( $addresses[1] as $address ) {
			if ( ! str_starts_with( $address, $uploads['baseurl'] . '/' ) ) {
				$this->old_site_answers[ $address ] = array(
					'body'    => $this->download_as_visitor( $address ),
					'headers' => array(
						'content-type'        => 'video/mp4',
						'content-disposition' => 'attachment; filename="clip-original.mp4"',
					),
				);
			}
		}

		$this->old_site = get_temp_dir() . 'creel-old-site-' . wp_generate_password( 8, false );
		$this->copy_folder( $uploads['basedir'], $this->old_site );
		$this->remove_added_uploads();

		$default_category = (int) get_option( 'default_category' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A fresh site's tables, in the test's transaction.
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->term_relationships, $wpdb->termmeta ) as $table ) {
			$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress's own table names.
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_id <> %d", $default_category ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->terms} WHERE term_id <> %d", $default_category ) );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'creel\_%'" );
		// phpcs:enable
		wp_cache_flush();

		$this->activate_fresh_journal();
	}

	/**
	 * Imports an export file as Tools › Import and `wp import` do, with the WordPress Importer. The
	 * fresh site's own IDs are taken, as on a site that has had other content, so every record gets
	 * a new ID.
	 *
	 * @param string          $file       The export file.
	 * @param bool            $with_files Whether file attachments are downloaded from the old site, as
	 *                                    Tools › Import's tick and `wp import` without --skip=attachment do.
	 * @param array<int, int> $ids_here   The IDs some records get here, by their IDs on the old site:
	 *                                    free IDs that other records had there.
	 * @return string What the importer says.
	 */
	protected function import_journal( string $file, bool $with_files = true, array $ids_here = array() ): string {
		$path = wp_tempnam( 'journal.xml' );
		file_put_contents( $path, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file for the importer.

		$importer                    = new WP_Import();
		$importer->fetch_attachments = $with_files;
		$fetch                       = array( $this, 'fetch_from_old_site' );
		$new_ids                     = static function ( array $postdata, array $post ) use ( $ids_here ): array {
			unset( $postdata['import_id'] );
			if ( isset( $ids_here[ (int) $post['post_id'] ] ) ) {
				$postdata['import_id'] = $ids_here[ (int) $post['post_id'] ];
			}

			return $postdata;
		};
		add_filter( 'pre_http_request', $fetch, 10, 3 );
		add_filter( 'wp_import_post_data_processed', $new_ids, 10, 2 );
		ob_start();
		try {
			$importer->import( $path );
		} finally {
			$said = (string) ob_get_clean();
			remove_filter( 'pre_http_request', $fetch );
			remove_filter( 'wp_import_post_data_processed', $new_ids );
			wp_delete_file( $path );
		}

		return $said;
	}

	/**
	 * Answers the importer's download of a file from the old site, as WP-CLI's `wp import
	 * --source-dir` does from a folder. Hooked to pre_http_request while a test imports.
	 *
	 * @param mixed                $pre  What the request returns so far.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  The address asked for.
	 * @return mixed The old site's answer: the file written where the importer streams it to.
	 */
	public function fetch_from_old_site( mixed $pre, array $args, string $url ): mixed {
		$answer  = $this->old_site_answers[ $url ] ?? null;
		$baseurl = wp_upload_dir()['baseurl'] . '/';
		if ( null === $answer && str_starts_with( $url, $baseurl ) && is_file( $this->old_site . '/' . substr( $url, strlen( $baseurl ) ) ) ) {
			$answer = array(
				'body'    => (string) file_get_contents( $this->old_site . '/' . substr( $url, strlen( $baseurl ) ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				'headers' => array(),
			);
		}
		if ( null === $answer ) {
			return new WP_Error( 'http_request_failed', 'The old site has no such file.' );
		}

		file_put_contents( $args['filename'], $answer['body'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Where the importer streams the download to.

		return array(
			'headers'  => $answer['headers'] + array( 'content-length' => (string) strlen( $answer['body'] ) ),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => $args['filename'],
		);
	}

	/**
	 * Asks for an admin-post.php address as a visitor who isn't signed in, as a program downloading
	 * a file does.
	 *
	 * @param string $address The address.
	 * @return string What it sends.
	 * @throws WPDieException When it's refused.
	 */
	protected function download_as_visitor( string $address ): string {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $_GET );
		$_REQUEST = $_GET;
		ob_start();
		try {
			do_action( 'admin_post_nopriv_' . ( $_GET['action'] ?? '' ) );
		} finally {
			$sent     = (string) ob_get_clean();
			$_GET     = array();
			$_REQUEST = array();
			wp_set_current_user( $user );
		}

		return $sent;
	}

	/**
	 * Copies a folder and everything in it.
	 *
	 * @param string $from The folder.
	 * @param string $to   Where to copy it.
	 */
	private function copy_folder( string $from, string $to ): void {
		wp_mkdir_p( $to );
		if ( ! is_dir( $from ) ) {
			return;
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $files as $file ) {
			$copy = $to . '/' . substr( $file->getPathname(), strlen( $from ) + 1 );
			if ( $file->isDir() ) {
				wp_mkdir_p( $copy );
			} else {
				copy( $file->getPathname(), $copy );
			}
		}
	}

	/**
	 * Deletes a folder the test made, and everything in it.
	 *
	 * @param string $folder The folder.
	 */
	private function delete_folder( string $folder ): void {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The test's own folder.
			$file->isDir() ? rmdir( $file->getPathname() ) : wp_delete_file( $file->getPathname() );
		}
		rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The test's own folder, emptied above.
	}
}
