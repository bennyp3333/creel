<?php
/**
 * Upgrade_Notices class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What wp-admin and Site Health tell creel's editors about upgrading the journal's data: a notice
 * on every wp-admin screen while an upgrade goes on (kept counting up through WordPress's
 * Heartbeat), when one has failed (with Try again), and when a newer creel has upgraded the data.
 */
final class Upgrade_Notices {

	/**
	 * The Try again action (admin-post.php) and its nonce.
	 */
	public const TRY_AGAIN = 'creel_try_upgrade_again';

	/**
	 * What an open screen's Heartbeat sends to ask how the upgrade is going, and creel's answer is under.
	 */
	public const HEARTBEAT_KEY = 'creel_upgrade';

	/**
	 * creel's test on Tools › Site Health.
	 */
	public const SITE_HEALTH_TEST = 'creel_journal_data';

	/**
	 * The notice's ID, which the upgrade notice's script finds it by.
	 */
	private const NOTICE_ID = 'creel-upgrade-notice';

	/**
	 * Prints the notice for the signed-in user, if there's anything to say. Hooked to admin_notices.
	 */
	public static function render(): void {
		if ( Permissions::is_editor() ) {
			echo self::notice( Upgrades::status() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by wp_get_admin_notice(), which runs it through wp_kses_post().
		}
	}

	/**
	 * Loads the script that keeps the notice counting up, while an upgrade goes on. Hooked to
	 * admin_enqueue_scripts.
	 */
	public static function enqueue_script(): void {
		if ( Permissions::is_editor() && Upgrade_Status::UNDERWAY === Upgrades::status()->state ) {
			wp_enqueue_script( Assets::UPGRADE_NOTICE );
		}
	}

	/**
	 * Answers an open screen's Heartbeat that asks how the upgrade is going. Hooked to heartbeat_received.
	 *
	 * @param array<string, mixed> $response The Heartbeat's answer so far.
	 * @param array<string, mixed> $data     What the screen sent.
	 * @return array<string, mixed> The answer, with creel's: the notice to show in place of the one
	 *                              the screen has, and whether the upgrade is still underway.
	 */
	public static function heartbeat( array $response, array $data ): array {
		if ( empty( $data[ self::HEARTBEAT_KEY ] ) || ! Permissions::is_editor() ) {
			return $response;
		}

		// A screen asks only while it shows an upgrade going on, so no notice means it has finished.
		$status                          = Upgrades::status();
		$notice                          = self::notice( $status );
		$response[ self::HEARTBEAT_KEY ] = array(
			'underway' => Upgrade_Status::UNDERWAY === $status->state,
			'notice'   => '' !== $notice ? $notice : self::wrap( '<p>' . esc_html__( 'creel has finished updating your journal.', 'creel' ) . '</p>', 'success' ),
		);

		return $response;
	}

	/**
	 * Carries a failed upgrade on, then goes back to the screen. Hooked to admin_post_creel_try_upgrade_again.
	 */
	public static function try_again(): void {
		check_admin_referer( self::TRY_AGAIN );
		if ( ! Permissions::is_editor() ) {
			wp_die( esc_html__( 'You can\'t update this journal.', 'creel' ), 403 );
		}

		Upgrades::try_again();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Adds creel's test to Tools › Site Health. Hooked to site_status_tests.
	 *
	 * @param array<string, mixed> $tests Site Health's tests.
	 * @return array<string, mixed>
	 */
	public static function add_site_health_test( array $tests ): array {
		$tests['direct'][ self::SITE_HEALTH_TEST ] = array(
			'label' => __( 'creel journal data', 'creel' ),
			'test'  => array( self::class, 'site_health' ),
		);

		return $tests;
	}

	/**
	 * creel's Site Health test: where the journal's data stands.
	 *
	 * @return array<string, mixed> The result, as Site Health takes it.
	 */
	public static function site_health(): array {
		$status = Upgrades::status();
		$result = array(
			'test'    => self::SITE_HEALTH_TEST,
			'badge'   => array(
				'label' => 'creel',
				'color' => 'blue',
			),
			'actions' => '',
		);

		switch ( $status->state ) {
			case Upgrade_Status::UNDERWAY:
				$result['status']      = 'recommended';
				$result['label']       = __( 'creel is updating your journal', 'creel' );
				$result['description'] = '<p>' . self::underway_message( $status ) . '</p>';
				break;
			case Upgrade_Status::FAILED:
				$result['status']         = 'critical';
				$result['badge']['color'] = 'red';
				$result['label']          = __( 'creel couldn\'t finish updating your journal', 'creel' );
				$result['description']    = '<p>' . self::failed_message( $status ) . '</p>';
				$result['actions']        = '<p>' . self::try_again_link() . '</p>';
				break;
			case Upgrade_Status::NEWER:
				$result['status']         = 'critical';
				$result['badge']['color'] = 'red';
				$result['label']          = __( 'Your journal\'s data was updated by a newer creel', 'creel' );
				$result['description']    = '<p>' . self::newer_message( $status ) . '</p>';
				break;
			default:
				$result['status']      = 'good';
				$result['label']       = __( 'Your journal\'s data is up to date', 'creel' );
				$result['description'] = '<p>' . esc_html__( 'Whenever creel is updated, it brings your journal\'s stored data up to date by itself. There\'s nothing left to do.', 'creel' ) . '</p>';
		}

		return $result;
	}

	/**
	 * The notice for where the journal's data stands.
	 *
	 * @param Upgrade_Status $status Where it stands.
	 * @return string The notice's HTML, or '' when there's nothing to say.
	 */
	private static function notice( Upgrade_Status $status ): string {
		return match ( $status->state ) {
			Upgrade_Status::UNDERWAY => self::wrap( '<p>' . self::underway_message( $status ) . '</p>', 'info' ),
			Upgrade_Status::FAILED   => self::wrap( '<p>' . self::failed_message( $status ) . '</p><p>' . self::try_again_link() . '</p>', 'error' ),
			Upgrade_Status::NEWER    => self::wrap( '<p>' . self::newer_message( $status ) . '</p>', 'warning' ),
			default                  => '',
		};
	}

	/**
	 * Says how far the upgrade has got.
	 *
	 * @param Upgrade_Status $status An upgrade underway.
	 * @return string Escaped text.
	 */
	private static function underway_message( Upgrade_Status $status ): string {
		$message = '' === $status->progress
			? __( 'creel is updating your journal.', 'creel' )
			/* translators: %s: how far it has got, such as 120 of 312 catches. */
			: sprintf( __( 'creel is updating your journal: %s.', 'creel' ), $status->progress );

		return esc_html( $message . ' ' . __( 'Your site keeps working meanwhile.', 'creel' ) );
	}

	/**
	 * Says where and why the upgrade stopped.
	 *
	 * @param Upgrade_Status $status A failed upgrade.
	 * @return string Escaped text.
	 */
	private static function failed_message( Upgrade_Status $status ): string {
		$error = rtrim( $status->error, " \n\r\t." );
		if ( '' !== $status->failed_at ) {
			$message = '' === $error
				/* translators: %s: the record the upgrade stopped at, such as the catch "Walleye" (ID 42). */
				? sprintf( __( 'creel couldn\'t finish updating your journal. It stopped at %s.', 'creel' ), $status->failed_at )
				/* translators: 1: the record the upgrade stopped at, such as the catch "Walleye" (ID 42). 2: why. */
				: sprintf( __( 'creel couldn\'t finish updating your journal. It stopped at %1$s: %2$s.', 'creel' ), $status->failed_at, $error );
		} else {
			$message = '' === $error
				? __( 'creel couldn\'t finish updating your journal.', 'creel' )
				/* translators: %s: why. */
				: sprintf( __( 'creel couldn\'t finish updating your journal: %s.', 'creel' ), $error );
		}

		return esc_html( $message . ' ' . __( 'Your site keeps working meanwhile, and the rest of the update waits. Once the problem is put right, try again.', 'creel' ) );
	}

	/**
	 * Warns that a newer creel has upgraded the journal's data.
	 *
	 * @param Upgrade_Status $status The data's status, newer than this creel expects.
	 * @return string Escaped text.
	 */
	private static function newer_message( Upgrade_Status $status ): string {
		if ( '' === $status->newer_release ) {
			return esc_html(
				sprintf(
					/* translators: %s: this creel's release number, such as 0.5.2. */
					__( 'This journal\'s data was updated by a newer creel. This version (%s) may show some things wrongly, and changes you make now may be lost when you update again. Install the newest creel, or restore a backup from before the update.', 'creel' ),
					Plugin::release()
				)
			);
		}

		return esc_html(
			sprintf(
				/* translators: 1: the newer creel's release number, such as 0.6.0. 2: this creel's, such as 0.5.2. */
				__( 'This journal\'s data was updated by a newer creel (%1$s). This version (%2$s) may show some things wrongly, and changes you make now may be lost when you update again. Install %1$s or later, or restore a backup from before the update.', 'creel' ),
				$status->newer_release,
				Plugin::release()
			)
		);
	}

	/**
	 * The Try again button: a link to admin-post.php with its nonce.
	 */
	private static function try_again_link(): string {
		return sprintf(
			'<a class="button" href="%s">%s</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::TRY_AGAIN ), self::TRY_AGAIN ) ),
			esc_html__( 'Try again', 'creel' )
		);
	}

	/**
	 * Wraps a message in wp-admin's notice markup, with the ID the notice's script finds it by.
	 *
	 * @param string $message The message's HTML, in paragraphs.
	 * @param string $type    The notice's type, such as info or error.
	 */
	private static function wrap( string $message, string $type ): string {
		return wp_get_admin_notice(
			$message,
			array(
				'id'             => self::NOTICE_ID,
				'type'           => $type,
				'paragraph_wrap' => false,
			)
		);
	}
}
