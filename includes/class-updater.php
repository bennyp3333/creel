<?php
/**
 * Updater class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Updates creel from its GitHub releases, like any plugin. creel.php's Update URI is on github.com,
 * so WordPress's update check asks the update_plugins_github.com filter instead of WordPress.org.
 */
final class Updater {

	/**
	 * creel's repository on GitHub.
	 */
	private const REPO = 'bennyp3333/creel';

	/**
	 * creel's Update URI, as creel.php's header gives it.
	 */
	public const UPDATE_URI = 'https://github.com/' . self::REPO;

	/**
	 * GitHub's list of creel's releases, newest first.
	 */
	private const RELEASES = 'https://api.github.com/repos/' . self::REPO . '/releases?per_page=20';

	/**
	 * The site option holding GitHub's last answer: the newest release, or null if there was none.
	 * A failed check keeps it, so an update already offered stays offered.
	 */
	private const NEWEST = 'creel_newest_release';

	/**
	 * The site transient that says GitHub was asked lately, so it isn't asked again until it expires.
	 */
	private const CHECKED = 'creel_release_checked';

	/**
	 * How long an answer from GitHub is kept: it's asked twice a day.
	 */
	private const ASK_AGAIN_AFTER_ANSWER = 12 * HOUR_IN_SECONDS;

	/**
	 * How long a check GitHub didn't answer, or refused, is kept. A shared host's address can use up
	 * GitHub's 60 requests an hour, and an update shouldn't then stay hidden for half a day.
	 */
	private const ASK_AGAIN_AFTER_FAILURE = HOUR_IN_SECONDS;

	/**
	 * The slug "View details" asks plugins_api() about.
	 */
	private const SLUG = 'creel';

	/**
	 * Offers creel's newest release to WordPress's update check. Hooked to update_plugins_github.com.
	 *
	 * A git working copy, such as a developer's, is offered nothing: updating would replace it, and
	 * where its folder is a link, delete it.
	 *
	 * @param array|false $update      Another filter's offer, for this or another github.com plugin.
	 * @param array       $plugin_data The plugin's header.
	 * @param string      $plugin_file The plugin's file, such as creel/creel.php.
	 * @return array|false The offer: its version, its creel.zip and its release notes.
	 */
	public static function offer( $update, array $plugin_data, string $plugin_file ) {
		$working_copy = file_exists( WP_PLUGIN_DIR . '/' . dirname( $plugin_file ) . '/.git' );
		if ( self::UPDATE_URI !== ( $plugin_data['UpdateURI'] ?? '' ) || $working_copy ) {
			return $update;
		}

		$release = self::newest_release();
		if ( null === $release ) {
			return $update;
		}

		return array(
			'slug'    => self::SLUG,
			'version' => $release['version'],
			'url'     => $release['notes'],
			'package' => $release['zip'],
		);
	}

	/**
	 * Answers "View details" with the newest release's notes and a link to them on GitHub, which
	 * WordPress's details window can't show itself. Hooked to plugins_api.
	 *
	 * @param false|object|array $result Another filter's answer.
	 * @param string             $action What's asked, such as plugin_information.
	 * @param object             $args   The question: its slug.
	 * @return false|object|array The answer.
	 */
	public static function describe( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = self::newest_release();
		if ( null === $release ) {
			// Rather than ask WordPress.org about another plugin called creel.
			return new \WP_Error( 'creel_release_unknown', __( "creel couldn't reach GitHub for its release notes. Try again later.", 'creel' ) );
		}

		/* translators: %s: a release number, such as 0.3.0. */
		$link = sprintf( __( 'Read creel %s’s release notes on GitHub', 'creel' ), $release['version'] );

		return (object) array(
			'name'     => 'creel',
			'slug'     => self::SLUG,
			'version'  => $release['version'],
			'homepage' => self::UPDATE_URI,
			'external' => true,
			'sections' => array(
				'changelog' => sprintf( '<p><a href="%s">%s</a></p>', esc_url( $release['notes'] ), esc_html( $link ) ) . $release['notes_html'],
			),
		);
	}

	/**
	 * Makes Dashboard › Updates' "Check again" ask GitHub at once. Hooked to load-update-core.php,
	 * before WordPress's own check.
	 */
	public static function check_again(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only forgets a cached answer.
		if ( isset( $_GET['force-check'] ) ) {
			delete_site_transient( self::CHECKED );
		}
	}

	/**
	 * The newest release, as GitHub last gave it, asking again once the last check has expired.
	 *
	 * @return array{version: string, zip: string, notes: string, notes_html: string}|null Null if
	 *         GitHub has never named one.
	 */
	private static function newest_release(): ?array {
		if ( false === get_site_transient( self::CHECKED ) ) {
			$answer = self::ask_github();
			if ( false !== $answer ) {
				update_site_option( self::NEWEST, $answer );
			}
			set_site_transient( self::CHECKED, time(), false === $answer ? self::ASK_AGAIN_AFTER_FAILURE : self::ASK_AGAIN_AFTER_ANSWER );
		}

		$newest = get_site_option( self::NEWEST );
		return is_array( $newest ) ? $newest : null;
	}

	/**
	 * Asks GitHub for the newest release: not a draft or pre-release (one GitHub marks, or tagged with
	 * more than vX.Y.Z), and with creel.zip attached.
	 *
	 * @return array|false|null As newest_release(): null if GitHub named none, false if it didn't answer.
	 */
	private static function ask_github(): array|false|null {
		$response = wp_remote_get(
			self::RELEASES,
			array(
				// GitHub needs a user agent. WordPress's own names the site.
				'user-agent' => 'creel',
				// Release notes as HTML, in body_html.
				'headers'    => array( 'Accept' => 'application/vnd.github.html+json' ),
			)
		);
		$releases = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $releases ) ) {
			return false;
		}

		$newest = null;
		foreach ( $releases as $release ) {
			$tagged  = preg_match( '/^v(\d+\.\d+\.\d+)$/', (string) ( $release['tag_name'] ?? '' ), $version );
			$zip     = wp_list_filter( (array) ( $release['assets'] ?? array() ), array( 'name' => 'creel.zip' ) );
			$unready = ! $tagged || ! $zip || ! empty( $release['draft'] ) || ! empty( $release['prerelease'] );
			if ( $unready || ( $newest && version_compare( $version[1], $newest['version'], '<=' ) ) ) {
				continue;
			}
			$newest = array(
				'version'    => $version[1],
				'zip'        => (string) reset( $zip )['browser_download_url'],
				'notes'      => (string) ( $release['html_url'] ?? self::UPDATE_URI . '/releases' ),
				'notes_html' => (string) ( $release['body_html'] ?? '' ),
			);
		}

		return $newest;
	}
}
