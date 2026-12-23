<?php
/**
 * Tests for deactivating, activating again and deleting creel.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Lifecycle;
use Creel\Likes;
use Creel\Locations;
use Creel\Permissions;
use Creel\Position;
use Creel\Settings;
use Creel\Species;
use Creel\Starting_Content;
use Creel\Upgrades;
use Creel\Uploads;
use Creel\Videos;
use Creel\Web_Versions;

/**
 * Switching creel off hides the journal without harming it, and switching it on again brings it
 * all back. Deleting creel keeps the journal unless the angler ticked "Delete all creel data when
 * creel is deleted"; then creel removes its own data and leaves their files, posts and pages alone.
 *
 * Once creel is off, WordPress no longer loads its code. A test can't unload PHP, so it switches
 * creel off as WordPress does (its deactivation hook), then takes out what loading creel adds to
 * a request (its hooks, types and blocks), as the next request without creel would have.
 */
final class Lifecycle_Test extends Journal_Test_Case {

	/**
	 * creel's blocks, kept while it's switched off, to register again when it's switched on.
	 *
	 * @var WP_Block_Type[]
	 */
	private array $blocks = array();

	/**
	 * creel's hooks, kept while it's switched off, to add again when it's switched on: each hook's
	 * name, and the function as WordPress keeps it with its priority.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $hooks = array();

	/**
	 * The site's addresses as this request built them, kept while a test made a new request's.
	 *
	 * @var WP_Rewrite|null
	 */
	private ?WP_Rewrite $rewrite = null;

	/**
	 * Puts back what a test took out of the request with creel switched off, after WordPress's test
	 * case has put back the hooks.
	 */
	public function tear_down(): void {
		parent::tear_down();
		// The roles as stored before the test, which may have taken creel's permissions back.
		wp_cache_flush();
		wp_roles()->for_site();
		if ( $this->rewrite ) {
			$GLOBALS['wp_rewrite'] = $this->rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what was there.
			$this->rewrite         = null;
		}
		$this->load_creel();
	}

	public function test_switched_off_creels_pages_are_not_found_and_its_records_are_kept(): void {
		$location_id = Locations::create( 'Breakwater Light' );
		$catch_id    = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			)
		);
		$session_id  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$addresses   = array(
			'the catch'    => get_permalink( $catch_id ),
			'the session'  => get_permalink( $session_id ),
			'the species'  => get_term_link( Species::named( 'Smallmouth Bass' ) ),
			'the location' => get_term_link( $location_id ),
		);
		foreach ( $addresses as $page => $address ) {
			$this->assertSame( 200, $this->request_page( $address )['status'], "With creel on, {$page} page answers." );
		}

		$this->switch_creel_off();

		foreach ( $addresses as $page => $address ) {
			$this->assertSame( 404, $this->request_page( $address )['status'], "With creel off, {$page} page is not found." );
		}
		$this->assertSame( 'publish', get_post_status( $catch_id ), 'The catch is kept.' );
		$this->assertSame( 'publish', get_post_status( $session_id ), 'The session is kept.' );
	}

	public function test_switched_off_creels_pages_stay_but_its_blocks_print_nothing(): void {
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
		$this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'position'   => new Position( 12.3451357, -45.6781357 ),
			)
		);
		$this->assertIsInt( Gear::create( array( 'name' => 'Made-up Ultralight Rod' ) ) );
		$every_block = implode(
			"\n",
			array_map(
				static fn( string $name ): string => "<!-- wp:{$name} /-->",
				array_filter( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ), static fn( string $name ): bool => str_starts_with( $name, 'creel/' ) )
			)
		);
		$this->assertStringContainsString( 'Made-up Ultralight Rod', $this->page_as_visitor( Starting_Content::gear_page() ), 'With creel on, the Gear page lists the gear.' );

		$this->switch_creel_off();

		foreach ( array(
			'Catches'  => Starting_Content::catches_page(),
			'Sessions' => Starting_Content::sessions_page(),
			'Map'      => Starting_Content::map_page(),
			'Gear'     => Starting_Content::gear_page(),
			'Stats'    => Starting_Content::stats_page(),
		) as $page => $page_id ) {
			$this->assertSame( '', $this->post_content( $this->page_as_visitor( $page_id ) ), "The {$page} page is empty." );
		}
		$this->assertSame( '', $this->post_content( $this->page_holding( $every_block ) ), 'None of creel\'s blocks prints anything.' );
	}

	public function test_switched_off_creels_background_jobs_pause_and_nothing_is_removed(): void {
		$this->activate_fresh_journal();
		$catch_id = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$gear_id  = Gear::create( array( 'name' => 'Made-up Ultralight Rod' ) );
		$this->set_privacy( array( 'cell_size' => '250m' ) );
		// Each of creel's jobs, waiting to run.
		foreach ( array( Upgrades::JOB, Web_Versions::JOB, Uploads::CLEAN_UP, Catches::REMAKE_CELLS ) as $job ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, $job );
		}
		$settings = get_option( Settings::OPTION );

		$this->switch_creel_off();

		$this->assertSame( array(), $this->creels_jobs(), 'No job of creel\'s is left to run.' );
		$this->assertSame( 'publish', get_post_status( $catch_id ) );
		$this->assertSame( 'publish', get_post_status( $gear_id ) );
		foreach ( Starting_Content::made_pages() as $page_id ) {
			$this->assertSame( 'publish', get_post_status( $page_id ) );
		}
		$this->assertSame( $settings, get_option( Settings::OPTION ), 'creel\'s settings are kept.' );
	}

	public function test_switched_on_again_creels_pages_come_back_and_none_it_made_is_made_again(): void {
		$this->activate_fresh_journal();
		$location_id = Locations::create( 'Breakwater Light' );
		$catch_id    = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
				'location'   => $location_id,
			)
		);
		$session_id  = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$addresses   = array(
			'the catch'    => get_permalink( $catch_id ),
			'the session'  => get_permalink( $session_id ),
			'the species'  => get_term_link( Species::named( 'Smallmouth Bass' ) ),
			'the location' => get_term_link( $location_id ),
			'Catches'      => home_url( '/catches/' ),
			'Sessions'     => home_url( '/sessions/' ),
		);
		$this->switch_creel_off();
		// The angler deletes the Map page meanwhile.
		wp_delete_post( Starting_Content::map_page(), true );

		$this->switch_creel_on();

		foreach ( $addresses as $page => $address ) {
			$this->assertSame( 200, $this->request_page( $address )['status'], "Back on, {$page} page answers." );
		}
		$this->assertStringContainsString( 'Smallmouth Bass', $this->page_as_visitor( $catch_id ) );
		foreach ( array( 'Catches', 'Sessions', 'Gear' ) as $title ) {
			$this->assertCount( 1, $this->pages_titled( $title ), "The {$title} page isn't made again." );
		}
		$this->assertCount( 0, $this->pages_titled( 'Map' ), 'The Map page the angler deleted stays deleted.' );
	}

	public function test_switched_on_again_the_jobs_creel_paused_carry_on(): void {
		Test_Upgrade_Step::$log = array();
		$this->sign_in_as( 'administrator' );
		// A new cell size, made for a first batch of catches when it's saved, and the rest in the background.
		$this->set_privacy( array( 'cell_size' => '250m' ) );
		$catch_ids = $this->catches_at_sea( 101 );
		$this->set_privacy( array( 'cell_size' => '1km' ) );
		// An unfinished upload, deleted once it's too old to resume.
		$this->assertSame( 201, $this->start_upload( 'Made-up bytes', 'photo.jpg', array( 'record' => $catch_ids[0] ) )->get_status() );
		// An upgrade, made for a first batch of catches on the first page load, and the rest in the background.
		$this->journal_at_data_version( Upgrades::code_version() );
		$step = new Test_Upgrade_Step();
		$next = Upgrades::code_version() + 1;
		add_filter(
			'creel_upgrade_steps',
			static fn( array $steps ): array => $steps + array( $next => $step )
		);
		$this->start_a_request();
		$this->assertNotSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades(), 'Part of the upgrade waits for the background.' );
		$this->switch_creel_off();

		$this->switch_creel_on();
		$this->run_background_jobs();

		$this->assertSame( array_fill_keys( $catch_ids, 1 ), $step->upgrades(), 'The upgrade has finished.' );
		$this->assertSame( Upgrades::code_version(), Upgrades::data_version() );
		$this->assertSame( $catch_ids, array_values( array_filter( $catch_ids, static fn( int $catch_id ): bool => '1km' === Catches::cell( $catch_id )?->size ) ), 'Every catch\'s cell is made at the new size.' );
		$this->assertNotFalse( wp_next_scheduled( Uploads::CLEAN_UP ), 'The unfinished upload will be deleted.' );
	}

	public function test_switched_on_again_a_video_waiting_for_its_web_version_gets_it(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$video_id = $this->add_file_to( Sample_Video::encoded()->bytes(), 'clip.mp4', Catches::create( array() ) );
		$this->assertSame( Web_Versions::WAITING, Web_Versions::status( $video_id ) );
		$this->switch_creel_off();

		$this->switch_creel_on();
		$this->run_background_jobs();

		$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ) );
	}

	public function test_deleted_without_the_tick_creel_keeps_the_journal_and_removes_only_its_jobs_unfinished_uploads_and_release(): void {
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
		$catch_id   = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		$gear_id    = Gear::create( array( 'name' => 'Made-up Ultralight Rod' ) );
		$this->assertSame( 201, $this->start_upload( 'Made-up bytes', 'photo.jpg', array( 'record' => $catch_id ) )->get_status() );
		$this->assertNotSame( array(), $this->files_waiting(), 'An unfinished upload waits for its next piece.' );
		$settings = get_option( Settings::OPTION );
		$this->switch_creel_off();
		// A job a plugin or WordPress itself left on the schedule meanwhile.
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, Web_Versions::JOB );
		update_option( Lifecycle::RELEASE_OPTION, '0.0.1' );

		$this->delete_creel();

		$this->assertSame( array(), $this->files_waiting(), 'Unfinished uploads are deleted.' );
		$this->assertSame( array(), $this->creels_jobs(), 'No job of creel\'s is left to run.' );
		$this->assertFalse( get_option( Lifecycle::RELEASE_OPTION ), 'The release creel\'s addresses were last built on is forgotten.' );
		foreach ( array( $catch_id, $session_id, $gear_id, ...array_values( Starting_Content::made_pages() ) ) as $post_id ) {
			$this->assertSame( 'publish', get_post_status( $post_id ), 'The journal is kept.' );
		}
		$this->assertSame( $settings, get_option( Settings::OPTION ), 'creel\'s settings are kept.' );
	}

	public function test_deleted_with_the_tick_creel_removes_its_journal_settings_preferences_layouts_and_mentions(): void {
		$this->activate_fresh_journal();
		$owner       = $this->sign_in_as( 'administrator' );
		$location_id = Locations::create( 'Breakwater Light' );
		$rod_id      = Gear::create(
			array(
				'name' => 'Made-up Ultralight Rod',
				'kind' => 'rod',
			)
		);
		Gear::create(
			array(
				'name' => 'Made-up Curly Grub',
				'kind' => 'bait',
				'type' => 'Soft plastic',
			)
		);
		$catch    = array(
			'species'    => 'Smallmouth Bass',
			'local_date' => '2026-06-14',
			'location'   => $location_id,
			'position'   => new Position( 12.3451357, -45.6781357 ),
			'rod'        => $rod_id,
		);
		$catch_id = $this->publish_catch( $catch );
		Catches::create( $catch );
		wp_trash_post( $this->publish_catch( $catch ) );
		$session_id = $this->publish_session( array( 'local_date' => '2026-06-14' ) );
		wp_trash_post( $this->publish_session( array( 'local_date' => '2026-06-15' ) ) );
		$species = array(
			'name'            => 'Glimmerfin Darter',
			'scientific_name' => 'Etheostoma glimmerum',
		);
		Species::note_used( $owner, (int) Species::create( $species ) );
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID' => $catch_id,
				'comment_content' => 'Made-up comment',
			)
		);
		Likes::add( $catch_id );
		// The angler's own screen settings on creel's screens, which WordPress keeps.
		update_user_meta( $owner, 'edit_creel_catch_per_page', 50 );
		update_user_meta( $owner, 'manageedit-creel_catchcolumnshidden', array( 'date' ) );
		update_user_meta( $owner, 'closedpostboxes_creel_session', array( 'creel-story' ) );
		// The angler's own versions of layouts, saved in the Site Editor.
		$layout = $this->rest( 'POST', '/wp/v2/templates/' . get_stylesheet() . '//single-creel_catch', array( 'content' => '<!-- wp:paragraph --><p>My own catch page</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( 200, $layout->get_status() );
		$map_layout = $this->rest( 'POST', '/wp/v2/templates/' . get_stylesheet() . '//creel-map-page', array( 'content' => '<!-- wp:post-content /-->' ) );
		$this->assertSame( 200, $map_layout->get_status() );
		$long_story_layout = $this->rest( 'POST', '/wp/v2/templates/' . get_stylesheet() . '//creel-session-long-story', array( 'content' => '<!-- wp:creel/notes /-->' ) );
		$this->assertSame( 200, $long_story_layout->get_status() );
		// And one of a layout creel no longer has, the Catches page's before it was an ordinary page.
		$retired_layout = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'archive-creel_catch',
				'post_content' => '<!-- wp:post-content /-->',
			)
		);
		// A post that mentions the catch.
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>The <a href="' . esc_url( get_permalink( $catch_id ) ) . '">big one</a>.</p><!-- /wp:paragraph -->' ) );
		$this->settings_screen();
		update_option( Settings::OPTION, array( 'delete_data' => '1' ) );
		foreach ( $this->creels_rows() as $kind => $rows ) {
			$this->assertGreaterThan( 0, $rows, "The journal should hold {$kind}." );
		}
		$pages = array(
			'Catches'  => Starting_Content::catches_page(),
			'Sessions' => Starting_Content::sessions_page(),
			'Map'      => Starting_Content::map_page(),
			'Gear'     => Starting_Content::gear_page(),
			'Stats'    => Starting_Content::stats_page(),
		);
		$this->switch_creel_off();

		$this->delete_creel();

		$this->assertSame( array_fill_keys( array_keys( $this->creels_rows() ), 0 ), $this->creels_rows(), 'Nothing of creel\'s is left.' );
		$this->assertNull( get_comment( $comment_id ), 'The catches\' comments are deleted with them.' );
		$this->assertNull( get_post( $layout->get_data()['wp_id'] ), 'The angler\'s own version of creel\'s layout is deleted.' );
		$this->assertNull( get_post( $map_layout->get_data()['wp_id'] ), 'So is their own Map page layout.' );
		$this->assertNull( get_post( $retired_layout ), 'And their own version of a layout creel no longer has.' );
		foreach ( $pages as $page => $page_id ) {
			$this->assertSame( 'trash', get_post_status( $page_id ), "The {$page} page goes to the Trash." );
		}
		$this->assertFalse( get_role( 'administrator' )->has_cap( Permissions::EDIT_CATCHES ), 'creel\'s permissions are taken back.' );
		$this->assertSame( 'publish', get_post_status( $post_id ), 'The post that mentioned the catch is kept.' );
		$this->assertNull( get_post( $session_id ), 'The sessions are deleted.' );
	}

	public function test_deleted_with_the_tick_creel_leaves_every_photo_as_an_ordinary_file_attached_to_nothing(): void {
		$photos = $this->photos_in_a_journal();
		$this->tick_delete_all_creel_data();
		$this->switch_creel_off();

		$this->delete_creel();

		$this->assert_ordinary_files( $photos );
		$this->assertSame( 'Made-up title', get_the_title( $photos[0] ), 'A photo keeps its title.' );
		$this->assertSame( 'Made-up caption', wp_get_attachment_caption( $photos[0] ), 'A photo keeps its caption.' );
	}

	public function test_deleted_with_the_tick_by_wp_cli_with_creel_still_loaded_the_photos_stay_too(): void {
		$photos = $this->photos_in_a_journal();
		$this->tick_delete_all_creel_data();

		// As `wp plugin uninstall creel --deactivate` does, in a request that loaded creel.
		do_action( 'deactivate_' . plugin_basename( CREEL_FILE ), false );
		$this->delete_creel();

		$this->assert_ordinary_files( $photos );
	}

	public function test_deleted_with_the_tick_creel_leaves_every_video_poster_and_kept_original_as_an_ordinary_file(): void {
		$this->needs_ffmpeg();
		$video_id  = $this->a_catch_video_with_its_original_kept();
		$poster_id = Videos::poster_of( $video_id );
		$kept      = Web_Versions::kept_original( $video_id );
		$this->assertGreaterThan( 0, $poster_id, 'The video has a poster.' );
		$this->assertFileExists( $kept, 'The video\'s original is kept.' );
		$original = (string) file_get_contents( $kept ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->tick_delete_all_creel_data();
		$this->switch_creel_off();

		$this->delete_creel();

		$originals = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'title'       => 'Made-up clip (original)',
			)
		);
		$this->assertCount( 1, $originals, 'The kept original is in the Media Library, named after its video.' );
		$this->assert_ordinary_files( array( $video_id, $poster_id, $originals[0]->ID ) );
		$this->assertSame( 'Made-up caption', wp_get_attachment_caption( $video_id ), 'The video keeps its caption.' );
		$this->assertSame( 'video/mp4', get_post_mime_type( $originals[0]->ID ) );
		$this->assertSame( $original, file_get_contents( get_attached_file( $originals[0]->ID ) ), 'It\'s the original as kept.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
		$this->assertSame( dirname( get_attached_file( $video_id ) ), dirname( get_attached_file( $originals[0]->ID ) ), 'It\'s beside its video.' );
		$this->assertDirectoryDoesNotExist( dirname( $kept ), 'creel\'s private folder for originals is gone.' );
	}

	public function test_deleted_with_the_tick_an_original_the_media_library_refuses_stays_in_creels_folder(): void {
		$this->needs_ffmpeg();
		$video_id = $this->a_catch_video_with_its_original_kept();
		$kept     = Web_Versions::kept_original( $video_id );
		$beside   = dirname( (string) get_attached_file( $video_id ) ) . '/*-original.*';
		$this->tick_delete_all_creel_data();
		$this->switch_creel_off();
		// The Media Library refuses it, as a failing database would.
		add_filter( 'query', static fn( string $query ): string => str_starts_with( $query, "INSERT INTO `{$GLOBALS['wpdb']->posts}`" ) ? '' : $query );

		try {
			$this->delete_creel();

			$this->assertFileExists( $kept, 'The original stays in creel\'s private folder.' );
			$this->assertSame( array(), glob( $beside ), 'No file the Media Library doesn\'t know is left beside the video.' );
		} finally {
			foreach ( (array) glob( dirname( $kept ) . '/{,.}[!.]*', GLOB_BRACE ) as $file ) {
				wp_delete_file( (string) $file );
			}
			if ( is_dir( dirname( $kept ) ) ) {
				rmdir( dirname( $kept ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The test's own leftovers.
			}
		}
	}

	public function test_deleted_with_the_tick_creel_never_touches_posts_pages_their_media_and_comments_categories_or_the_theme(): void {
		$this->activate_fresh_journal();
		$this->sign_in_as( 'administrator' );
		$catch_id    = $this->publish_catch(
			array(
				'species'    => 'Smallmouth Bass',
				'local_date' => '2026-06-14',
			)
		);
		$category_id = self::factory()->category->create( array( 'name' => 'Trip reports' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_title'    => 'A foggy morning',
				'post_content'  => '<!-- wp:creel/catch-list {"source":"chosen","catchIds":[' . $catch_id . ']} /-->',
				'post_category' => array( $category_id ),
			)
		);
		$page_id     = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About me',
			)
		);
		$image       = $this->upload_to_media_library( Sample_Image::jpeg( 300, 200 )->bytes(), 'lake.jpg', $post_id );
		$this->assertSame( 201, $image->get_status() );
		$image_id   = $image->get_data()['id'];
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		$theme      = get_stylesheet();
		// Another plugin's: a file kept with the image, a preference and a transient, named like creel's.
		$crop_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'lake-crop.jpg',
				'post_parent'    => $image_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		update_user_meta( get_current_user_id(), 'tackle_box_creel_size', 'large' );
		set_transient( 'tackle_box_creel_size', 'large', HOUR_IN_SECONDS );
		$before = array(
			'post'    => get_post( $post_id, ARRAY_A ),
			'page'    => get_post( $page_id, ARRAY_A ),
			'image'   => get_post( $image_id, ARRAY_A ),
			'crop'    => get_post( $crop_id, ARRAY_A ),
			'comment' => get_comment( $comment_id, ARRAY_A ),
		);
		$this->tick_delete_all_creel_data();
		$this->switch_creel_off();

		$this->delete_creel();

		$this->assertSame(
			$before,
			array(
				'post'    => get_post( $post_id, ARRAY_A ),
				'page'    => get_post( $page_id, ARRAY_A ),
				'image'   => get_post( $image_id, ARRAY_A ),
				'crop'    => get_post( $crop_id, ARRAY_A ),
				'comment' => get_comment( $comment_id, ARRAY_A ),
			)
		);
		$this->assertSame( array( $category_id ), wp_get_post_categories( $post_id ), 'The post keeps its category.' );
		$this->assertSame( $theme, get_stylesheet(), 'The theme stays.' );
		$this->assertSame( 'large', get_user_meta( get_current_user_id(), 'tackle_box_creel_size', true ), 'Another plugin\'s preference stays.' );
		$this->assertSame( 'large', get_transient( 'tackle_box_creel_size' ), 'Another plugin\'s transient stays.' );
	}

	/**
	 * Adds a video to a catch, titled and captioned, with creel keeping its original and making its
	 * poster and web version.
	 *
	 * @return int The video's attachment ID.
	 */
	private function a_catch_video_with_its_original_kept(): int {
		$this->sign_in_as( 'administrator' );
		update_option( Settings::OPTION, array( 'keep_video_originals' => true ) + (array) get_option( Settings::OPTION, array() ) );
		$video_id = $this->add_file_to( Sample_Video::encoded( rate: 60 )->bytes(), 'clip.mp4', Catches::create( array() ) );
		wp_update_post(
			array(
				'ID'           => $video_id,
				'post_title'   => 'Made-up clip',
				'post_excerpt' => 'Made-up caption',
			)
		);
		$this->run_background_jobs();

		return $video_id;
	}

	/**
	 * Adds photos to a journal: a published catch's, with a title and caption, a trashed catch's
	 * and a fishing session's story's.
	 *
	 * @return int[] Their attachment IDs.
	 */
	private function photos_in_a_journal(): array {
		$this->sign_in_as( 'administrator' );
		$catch    = array(
			'species'    => 'Smallmouth Bass',
			'local_date' => '2026-06-14',
		);
		$catch_id = $this->publish_catch( $catch );
		$photos   = array( $this->add_file_to( $this->catch_photo(), 'catch.jpg', $catch_id ) );
		wp_update_post(
			array(
				'ID'           => $photos[0],
				'post_title'   => 'Made-up title',
				'post_excerpt' => 'Made-up caption',
			)
		);
		$trashed_id = $this->publish_catch( $catch );
		$photos[]   = $this->add_file_to( $this->catch_photo( '2026:06:14 07:10:00', 12.5, -45.5, 'C0FFEE00C0FFEE00C0FFEE00C0FFEE01' ), 'trashed.jpg', $trashed_id );
		wp_trash_post( $trashed_id );
		$photos[] = $this->add_file_to( $this->catch_photo( '2026:06:14 08:20:00', 12.6, -45.4, 'C0FFEE00C0FFEE00C0FFEE00C0FFEE02' ), 'story.jpg', $this->publish_session( array( 'local_date' => '2026-06-14' ) ) );

		return $photos;
	}

	/**
	 * Ticks "Delete all creel data when creel is deleted" on Settings › creel.
	 */
	private function tick_delete_all_creel_data(): void {
		$this->settings_screen();
		update_option( Settings::OPTION, array( 'delete_data' => '1' ) );
		$this->assertTrue( Settings::deletes_data() );
	}

	/**
	 * Checks that files are ordinary ones in the Media Library, as any uploaded without creel:
	 * attached to nothing, public, and with nothing of creel's noted on them.
	 *
	 * @param int[] $file_ids Their attachment IDs.
	 */
	private function assert_ordinary_files( array $file_ids ): void {
		foreach ( $file_ids as $file_id ) {
			$this->assertSame( 'attachment', get_post_type( $file_id ), 'The file is kept.' );
			$this->assertFileExists( (string) get_attached_file( $file_id ) );
			$this->assertSame( 0, wp_get_post_parent_id( $file_id ), 'It\'s attached to nothing.' );
			$this->assertSame( 'publish', get_post_status( $file_id ), 'It\'s as public as any file attached to nothing.' );
			$this->assertSame( array(), preg_grep( '/^_creel_/', array_keys( get_post_meta( $file_id ) ) ), 'creel\'s notes on it are deleted.' );
		}
	}

	/**
	 * How much creel has stored in the site's database, by kind, as named for creel.
	 *
	 * @return array<string, int>
	 */
	private function creels_rows(): array {
		global $wpdb;
		$count = static fn( string $sql ): int => (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- The rows as stored, whatever is registered.

		return array(
			'records'                           => $count( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type LIKE 'creel\\_%'" ),
			'species, locations and gear types' => $count( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE 'creel\\_%'" ),
			'notes on posts and files'          => $count( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_creel\\_%'" ),
			'notes on terms'                    => $count( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_creel\\_%'" ),
			'preferences'                       => $count( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '\\_creel\\_%' OR meta_key LIKE '%creel\\_catch%' OR meta_key LIKE '%creel\\_session%'" ),
			'settings'                          => $count( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'creel\\_%' OR option_name LIKE '\\_%transient\\_creel\\_%' OR option_name LIKE '\\_%transient\\_timeout\\_creel\\_%'" ),
			'layouts'                           => $count( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'wp_template' AND ( post_name LIKE '%creel\\_%' OR post_name LIKE 'creel-%' )" ),
		);
	}

	/**
	 * Deletes creel as the Plugins screen does once it's switched off: WordPress runs its
	 * uninstall.php, without loading creel.
	 */
	private function delete_creel(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( CREEL_FILE ) );
		}
		include CREEL_DIR . '/uninstall.php';
	}

	/**
	 * The files in creel's private folder where unfinished uploads' pieces wait.
	 *
	 * @return string[] Their paths.
	 */
	private function files_waiting(): array {
		return array_values( array_filter( (array) glob( trailingslashit( get_temp_dir() ) . 'creel-uploads/*' ) ) );
	}

	/**
	 * Adds draft catches at made-up positions along a line at sea, 0.001° apart.
	 *
	 * @param int $count How many.
	 * @return int[] Their IDs.
	 */
	private function catches_at_sea( int $count ): array {
		$catch_ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$catch_ids[] = Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => '2026-06-14',
					'position'   => new Position( 12.3 + $i / 1000, -45.6 ),
				)
			);
		}

		return $catch_ids;
	}

	/**
	 * The site's pages with a title, wherever they are, the Trash included.
	 *
	 * @param string $title The title.
	 * @return WP_Post[]
	 */
	private function pages_titled( string $title ): array {
		return get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'title'       => $title,
				'numberposts' => -1,
			)
		);
	}

	/**
	 * The jobs of creel's that WP-Cron has waiting.
	 *
	 * @return string[] Their hooks.
	 */
	private function creels_jobs(): array {
		$jobs = array();
		foreach ( _get_cron_array() as $hooks ) {
			$jobs = array( ...$jobs, ...array_filter( array_keys( $hooks ), static fn( string $hook ): bool => str_starts_with( $hook, 'creel_' ) ) );
		}

		return $jobs;
	}

	/**
	 * What a page shows of its post's content, trimmed: '' for none, when WordPress leaves out the
	 * Post Content block's wrapper too.
	 *
	 * @param string $html The page.
	 */
	private function post_content( string $html ): string {
		$this->assertStringContainsString( '<body', $html, 'The page should be drawn.' );

		return preg_match( '#<div[^>]*class="[^"]*\bwp-block-post-content\b[^"]*"[^>]*>(.*?)</div>#s', $html, $content ) ? trim( $content[1] ) : '';
	}

	/**
	 * Switches creel off as the Plugins screen does, then starts the next request, which WordPress
	 * loads without creel.
	 */
	private function switch_creel_off(): void {
		do_action( 'deactivate_' . plugin_basename( CREEL_FILE ), false );
		$this->unload_creel();
	}

	/**
	 * Switches creel on again as the Plugins screen does, in a request that loads it, then starts
	 * the next request.
	 */
	private function switch_creel_on(): void {
		// The hooks creel.php and Plugin::boot() add.
		foreach ( $this->hooks as list( $hook_name, $callback ) ) {
			add_filter( $hook_name, $callback['function'], $callback['priority'], $callback['accepted_args'] );
		}
		$this->hooks = array();
		$registry    = WP_Block_Type_Registry::get_instance();
		foreach ( $this->blocks as $block ) {
			$registry->register( $block );
		}
		$this->blocks = array();

		do_action( 'activate_' . plugin_basename( CREEL_FILE ), false );
		$this->start_a_request();
	}

	/**
	 * Takes out of this request what loading creel adds to one: its hooks, its types and its blocks.
	 * The addresses start again as a new request's, which WordPress builds from what registers them,
	 * with none left over from this one's builds.
	 */
	private function unload_creel(): void {
		$this->rewrite ??= $GLOBALS['wp_rewrite'];
		$fresh           = new WP_Rewrite();
		// Those WordPress registers itself, for categories, tags and post formats.
		$fresh->extra_permastructs = array_filter(
			$GLOBALS['wp_rewrite']->extra_permastructs,
			static fn( string $name ): bool => ! str_starts_with( $name, 'creel_' ),
			ARRAY_FILTER_USE_KEY
		);
		$GLOBALS['wp_rewrite']     = $fresh; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new request's, as WordPress makes it.

		foreach ( $GLOBALS['wp_filter'] as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $this->is_creels( $callback['function'] ) ) {
						$this->hooks[] = array( $hook_name, $callback + array( 'priority' => $priority ) );
						remove_filter( $hook_name, $callback['function'], $priority );
					}
				}
			}
		}

		$this->unregister_types();

		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( $registry->get_all_registered() as $name => $block ) {
			if ( str_starts_with( $name, 'creel/' ) ) {
				$this->blocks[] = $block;
				$registry->unregister( $name );
			}
		}
	}

	/**
	 * Puts creel's types and blocks back in the request, as a request with creel loaded has them.
	 */
	private function load_creel(): void {
		// Registered afresh, as switching creel on or deleting it may have registered them in a
		// request's addresses other than this one's.
		$this->unregister_types();
		Lifecycle::register_types();

		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( $this->blocks as $block ) {
			if ( ! $registry->is_registered( $block->name ) ) {
				$registry->register( $block );
			}
		}
		$this->blocks = array();
		$this->hooks  = array();
	}

	/**
	 * Takes creel's types out of the request.
	 */
	private function unregister_types(): void {
		foreach ( get_post_types() as $post_type ) {
			if ( str_starts_with( $post_type, 'creel_' ) ) {
				unregister_post_type( $post_type );
			}
		}
		foreach ( get_taxonomies() as $taxonomy ) {
			if ( str_starts_with( $taxonomy, 'creel_' ) ) {
				unregister_taxonomy( $taxonomy );
			}
		}
	}

	/**
	 * Whether a hooked function is creel's.
	 *
	 * @param mixed $callback The function, as WordPress keeps it.
	 */
	private function is_creels( mixed $callback ): bool {
		if ( is_array( $callback ) ) {
			$callback = is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0];
		} elseif ( $callback instanceof Closure ) {
			$function = new ReflectionFunction( $callback );
			$callback = $function->getClosureScopeClass()?->getName() ?? $function->getNamespaceName();
		}

		return is_string( $callback ) && str_starts_with( ltrim( $callback, '\\' ), 'Creel\\' );
	}
}
