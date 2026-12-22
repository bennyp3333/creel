<?php
/**
 * Tests for creel's updates from its GitHub releases.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * creel updates like any plugin: WordPress's own update check finds its newest GitHub release,
 * here a made-up list of releases standing in for GitHub's answer.
 */
final class Plugin_Updates_Test extends WP_UnitTestCase {

	/**
	 * What GitHub answers, as WordPress's HTTP API gives it, or an error.
	 *
	 * @var array|WP_Error
	 */
	private array|WP_Error $github_answer = array();

	/**
	 * The addresses creel asked GitHub, in order.
	 *
	 * @var string[]
	 */
	private array $github_requests = array();

	/**
	 * The folder creel is installed in, in the plugins folder.
	 *
	 * @var string
	 */
	private string $creel_folder = 'creel';

	/**
	 * The other plugins installed: their headers by plugin file.
	 *
	 * @var array[]
	 */
	private array $other_plugins = array();

	/**
	 * Answers creel's requests to GitHub, and WordPress.org's update check with no updates.
	 */
	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		add_filter( 'pre_http_request', array( $this, 'answer_request' ), 10, 3 );
	}

	/**
	 * Forgets the plugins the test said are installed, and the git clone and "Check again" it made.
	 */
	public function tear_down(): void {
		wp_cache_delete( 'plugins', 'plugins' );
		unset( $_GET['force-check'] );
		if ( is_dir( WP_PLUGIN_DIR . '/creel-clone/.git' ) ) {
			rmdir( WP_PLUGIN_DIR . '/creel-clone/.git' );
			rmdir( WP_PLUGIN_DIR . '/creel-clone' );
		}

		parent::tear_down();
	}

	public function test_wordpress_offers_the_newest_releases_zip(): void {
		$this->github_lists( $this->release( 'v0.3.0' ), $this->release( 'v0.2.0' ) );

		$update = $this->check_for_updates( '0.2.0' )->response['creel/creel.php'];

		$this->assertSame( '0.3.0', $update->new_version );
		$this->assertSame( 'https://github.com/bennyp3333/creel/releases/download/v0.3.0/creel.zip', $update->package );
	}

	public function test_pre_releases_and_drafts_are_skipped(): void {
		$this->github_lists(
			$this->release( 'v0.5.0', array( 'draft' => true ) ),
			$this->release( 'v0.4.0', array( 'prerelease' => true ) ),
			// A pre-release by its version, though GitHub wasn't told.
			$this->release( 'v0.3.1-rc.1' ),
			$this->release( 'v0.3.0' )
		);

		$this->assertSame( '0.3.0', $this->check_for_updates( '0.2.0' )->response['creel/creel.php']->new_version );
	}

	public function test_a_site_on_the_newest_release_is_offered_nothing_while_a_pre_release_is_out(): void {
		$this->github_lists( $this->release( 'v0.4.0', array( 'prerelease' => true ) ), $this->release( 'v0.3.0' ) );

		$this->assertArrayNotHasKey( 'creel/creel.php', $this->check_for_updates( '0.3.0' )->response );
	}

	public function test_a_release_without_creel_zip_is_skipped(): void {
		$this->github_lists( $this->release( 'v0.4.0', array( 'assets' => array() ) ), $this->release( 'v0.3.0' ) );

		$this->assertSame( '0.3.0', $this->check_for_updates( '0.2.0' )->response['creel/creel.php']->new_version );
	}

	public function test_github_is_asked_twice_a_day_at_most(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );

		$this->check_for_updates( '0.2.0' );
		$this->hours_pass( 11 );
		$this->check_for_updates( '0.2.0' );
		$this->assertCount( 1, $this->github_requests );

		$this->hours_pass( 2 );
		$this->check_for_updates( '0.2.0' );
		$this->assertCount( 2, $this->github_requests );
	}

	public function test_check_again_on_dashboard_updates_asks_github_at_once(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$this->check_for_updates( '0.2.0' );

		$this->github_lists( $this->release( 'v0.3.1' ), $this->release( 'v0.3.0' ) );
		$_GET['force-check'] = '1';
		$this->check_for_updates( '0.2.0', 'load-update-core.php' );

		$this->assertSame( '0.3.1', get_site_transient( 'update_plugins' )->response['creel/creel.php']->new_version );
	}

	public function test_view_details_shows_the_release_notes_and_links_to_them_on_github(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$update = $this->check_for_updates( '0.2.0' )->response['creel/creel.php'];

		// "View version 0.3.0 details" opens plugin-install.php?tab=plugin-information&plugin=<slug>.
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$details = plugins_api( 'plugin_information', array( 'slug' => $update->slug ) );

		$this->assertSame( '0.3.0', $details->version );
		$this->assertStringContainsString( "<p>What's new in v0.3.0.</p>", $details->sections['changelog'] );
		$this->assertStringContainsString( '<a href="https://github.com/bennyp3333/creel/releases/tag/v0.3.0">', $details->sections['changelog'] );
	}

	public function test_automatic_updates_stay_off_until_the_angler_turns_them_on(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$update = $this->check_for_updates( '0.2.0' )->response['creel/creel.php'];

		$this->assertEmpty( $update->autoupdate ?? null );
		$this->assertFalse( apply_filters( 'auto_update_plugin', false, $update ) );
	}

	public function test_another_github_plugins_updates_are_left_alone(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$this->other_plugins['other/other.php'] = array(
			'Name'      => 'Other',
			'Version'   => '1.0.0',
			'UpdateURI' => 'https://github.com/someone/other',
		);
		add_filter(
			'update_plugins_github.com',
			static fn( $update, array $plugin_data ) => 'https://github.com/someone/other' === $plugin_data['UpdateURI'] ? array( 'version' => '2.0.0' ) : $update,
			5,
			2
		);

		$updates = $this->check_for_updates( '0.2.0' )->response;

		$this->assertSame( '2.0.0', $updates['other/other.php']->new_version );
		$this->assertSame( '0.3.0', $updates['creel/creel.php']->new_version );
	}

	public function test_a_git_working_copy_is_offered_no_update(): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$this->creel_folder = 'creel-clone';
		mkdir( WP_PLUGIN_DIR . '/creel-clone/.git', 0777, true );

		$this->assertArrayNotHasKey( 'creel-clone/creel.php', $this->check_for_updates( '0.2.0' )->response );
	}

	/**
	 * A failed check keeps the update offered before.
	 *
	 * @dataProvider failed_checks
	 *
	 * @param array|WP_Error $answer GitHub's answer.
	 */
	public function test_a_failed_check_keeps_the_update_found_before( array|WP_Error $answer ): void {
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$this->check_for_updates( '0.2.0' );

		$this->hours_pass( 13 );
		$this->github_answer = $answer;
		$updates             = $this->check_for_updates( '0.2.0' );

		$this->assertCount( 2, $this->github_requests );
		$this->assertSame( '0.3.0', $updates->response['creel/creel.php']->new_version );
	}

	/**
	 * A failed check asks GitHub again after an hour, rather than 12, here when the angler opens
	 * Plugins: a shared host's address can use up GitHub's 60 requests an hour. Once GitHub answers,
	 * the next check waits 12 hours again.
	 *
	 * @dataProvider failed_checks
	 *
	 * @param array|WP_Error $answer GitHub's answer.
	 */
	public function test_a_failed_check_asks_github_again_after_an_hour( array|WP_Error $answer ): void {
		$this->github_answer = $answer;
		$this->check_for_updates( '0.2.0' );

		$this->minutes_pass( 59 );
		$this->check_for_updates( '0.2.0', 'load-plugins.php' );
		$this->assertCount( 1, $this->github_requests );

		$this->minutes_pass( 2 );
		$this->github_lists( $this->release( 'v0.3.0' ) );
		$updates = $this->check_for_updates( '0.2.0', 'load-plugins.php' );
		$this->assertCount( 2, $this->github_requests );
		$this->assertSame( '0.3.0', $updates->response['creel/creel.php']->new_version );

		$this->hours_pass( 11 );
		$this->check_for_updates( '0.2.0', 'load-plugins.php' );
		$this->assertCount( 2, $this->github_requests );
	}

	/**
	 * Check again asks GitHub at once after a failed check too.
	 *
	 * @dataProvider failed_checks
	 *
	 * @param array|WP_Error $answer GitHub's answer.
	 */
	public function test_check_again_asks_github_at_once_after_a_failed_check( array|WP_Error $answer ): void {
		$this->github_answer = $answer;
		$this->check_for_updates( '0.2.0' );

		$this->github_lists( $this->release( 'v0.3.0' ) );
		$_GET['force-check'] = '1';
		$updates             = $this->check_for_updates( '0.2.0', 'load-update-core.php' );

		$this->assertCount( 2, $this->github_requests );
		$this->assertSame( '0.3.0', $updates->response['creel/creel.php']->new_version );
	}

	public function test_view_details_says_github_couldnt_be_reached_when_it_never_answered(): void {
		$this->github_answer = new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: api.github.com' );

		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$details = plugins_api( 'plugin_information', array( 'slug' => 'creel' ) );

		$this->assertWPError( $details );
		$this->assertStringContainsString( 'GitHub', $details->get_error_message() );
	}

	/**
	 * GitHub's answers to a check that fails.
	 */
	public static function failed_checks(): array {
		return array(
			'no connection'   => array( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: api.github.com' ) ),
			'rate limited'    => array( self::answer( 403, array( 'message' => 'API rate limit exceeded for 192.0.2.1.' ) ) ),
			'a garbled reply' => array( array_merge( self::answer( 200, array() ), array( 'body' => '<html>Unicorn!</html>' ) ) ),
		);
	}

	/**
	 * A failed check offers nothing and shows nothing.
	 *
	 * @dataProvider failed_checks
	 *
	 * @param array|WP_Error $answer GitHub's answer.
	 */
	public function test_a_failed_check_does_nothing_visible( array|WP_Error $answer ): void {
		$this->github_answer = $answer;

		$this->expectOutputString( '' );
		$this->assertArrayNotHasKey( 'creel/creel.php', $this->check_for_updates( '0.2.0' )->response );
	}

	/**
	 * Answers a request instead of the internet: GitHub as the test set it, WordPress.org's update
	 * checks with no updates, and anything else with an error.
	 *
	 * @param false|array|WP_Error $preempt Another filter's answer.
	 * @param array                $args    The request.
	 * @param string               $url     Where it goes.
	 * @return array|WP_Error The answer.
	 */
	public function answer_request( $preempt, array $args, string $url ) {
		if ( str_starts_with( $url, 'https://api.github.com/' ) ) {
			$this->github_requests[] = $url;

			return $this->github_answer;
		}
		if ( str_starts_with( $url, 'https://api.wordpress.org/' ) && str_contains( $url, '/update-check/' ) ) {
			return self::answer(
				200,
				array(
					'plugins'      => array(),
					'themes'       => array(),
					'translations' => array(),
					'no_update'    => array(),
				)
			);
		}

		return new WP_Error( 'http_request_failed', "The test doesn't answer {$url}." );
	}

	/**
	 * Has GitHub list these releases, newest first.
	 *
	 * @param array ...$releases Releases from release().
	 */
	private function github_lists( array ...$releases ): void {
		$this->github_answer = self::answer( 200, $releases );
	}

	/**
	 * A published release as GitHub lists it, with creel.zip attached.
	 *
	 * @param string $tag  Its tag, such as v0.3.0.
	 * @param array  $more What differs, such as 'prerelease' => true.
	 */
	private function release( string $tag, array $more = array() ): array {
		return array_merge(
			array(
				'tag_name'   => $tag,
				'draft'      => false,
				'prerelease' => false,
				'html_url'   => "https://github.com/bennyp3333/creel/releases/tag/{$tag}",
				'body_html'  => "<p>What's new in {$tag}.</p>",
				'assets'     => array(
					array(
						'name'                 => 'creel.zip',
						'browser_download_url' => "https://github.com/bennyp3333/creel/releases/download/{$tag}/creel.zip",
					),
				),
			),
			$more
		);
	}

	/**
	 * A JSON answer.
	 *
	 * @param int   $code Its HTTP status.
	 * @param mixed $body What it holds.
	 */
	private static function answer( int $code, $body ): array {
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => get_status_header_desc( $code ),
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Moves every site transient's expiry back, as if this many hours had passed.
	 *
	 * @param int $hours How many.
	 */
	private function hours_pass( int $hours ): void {
		$this->minutes_pass( $hours * 60 );
	}

	/**
	 * Moves every site transient's expiry back, as if this many minutes had passed.
	 *
	 * @param int $minutes How many.
	 */
	private function minutes_pass( int $minutes ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The test's clock: no API moves time.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - %d WHERE option_name LIKE %s", $minutes * MINUTE_IN_SECONDS, $wpdb->esc_like( '_site_transient_timeout_' ) . '%' ) );
		wp_cache_flush();
	}

	/**
	 * Runs WordPress's own plugin update check, on a site with this release of creel installed (in
	 * plugins/creel/ unless the test says otherwise), at least a minute after the last.
	 *
	 * @param string $installed The installed release, such as 0.2.0.
	 * @param string $when      What runs it: the twice-daily job, or a wp-admin screen's load- action,
	 *                          such as load-update-core.php for Dashboard › Updates.
	 * @return stdClass What WordPress keeps: updates in response, the rest in no_update.
	 */
	private function check_for_updates( string $installed, string $when = 'wp_update_plugins' ): stdClass {
		$creel = array_merge( get_plugin_data( CREEL_FILE, false, false ), array( 'Version' => $installed ) );
		wp_cache_set( 'plugins', array( '' => array( "{$this->creel_folder}/creel.php" => $creel ) + $this->other_plugins ), 'plugins' );
		delete_site_transient( 'update_plugins' );

		do_action( $when );

		return get_site_transient( 'update_plugins' );
	}
}
