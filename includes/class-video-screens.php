<?php
/**
 * Video_Screens class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * What wp-admin shows and does of videos' web versions (see Web_Versions): where a video's stands
 * on its edit screen, with Download original where it has one kept, and Remake web versions and
 * Delete kept originals in Settings › creel › Videos.
 */
final class Video_Screens {

	/**
	 * The Download original action (admin-post.php), and its nonce's start: the video's ID follows.
	 */
	public const DOWNLOAD_ORIGINAL = 'creel_download_original';

	/**
	 * The Remake web versions and Delete kept originals actions (admin-post.php) and their nonces.
	 */
	public const REMAKE           = 'creel_remake_web_versions';
	public const DELETE_ORIGINALS = 'creel_delete_kept_originals';

	/**
	 * What a screen's Heartbeat sends about its videos, and what creel's answer comes under: the
	 * videos it shows that aren't ready (ask), and those to try again (try_again).
	 */
	public const HEARTBEAT_KEY = 'creel_web_versions';

	/**
	 * What Settings › creel is told an action did, in its address, and how many it did it to.
	 */
	private const DONE  = 'creel_videos';
	private const COUNT = 'creel_videos_count';

	/**
	 * Answers an open screen's Heartbeat that asks how its videos' web versions stand, and tries
	 * again those the angler asked to: for each video the user may edit, its status, and once it's
	 * ready, the address to play it from (made new, so the browser doesn't play the upload it
	 * already has). Hooked to heartbeat_received.
	 *
	 * @param array<string, mixed> $response What the Heartbeat answers so far.
	 * @param array<string, mixed> $data     What the screen sent.
	 * @return array<string, mixed>
	 */
	public static function heartbeat( array $response, array $data ): array {
		$sent = $data[ self::HEARTBEAT_KEY ] ?? null;
		if ( ! is_array( $sent ) ) {
			return $response;
		}

		$videos = static fn( string $key ): array => array_filter(
			array_unique( array_map( 'absint', (array) ( $sent[ $key ] ?? array() ) ) ),
			static fn( int $video_id ): bool => wp_attachment_is( 'video', $video_id ) && current_user_can( 'edit_post', $video_id )
		);
		array_map( array( Web_Versions::class, 'try_again' ), $videos( 'try_again' ) );

		$answer = array();
		foreach ( $videos( 'ask' ) as $video_id ) {
			$status = Web_Versions::status( $video_id );
			if ( '' === $status ) {
				continue;
			}
			$answer[ $video_id ] = array( 'state' => $status );
			if ( Web_Versions::READY === $status ) {
				$answer[ $video_id ]['url'] = add_query_arg( 'v', (string) filemtime( (string) get_attached_file( $video_id ) ), (string) wp_get_attachment_url( $video_id ) );
			}
		}
		if ( in_array( array( 'state' => Web_Versions::WAITING ), $answer, true ) ) {
			Web_Versions::resume();
		}
		$response[ self::HEARTBEAT_KEY ] = $answer;

		return $response;
	}

	/**
	 * Prints how many originals are kept and the space they take, with Remake web versions and
	 * Delete kept originals, in Settings › creel › Videos › Originals, and Remake web versions
	 * wherever clips play as uploaded too. Without ffmpeg, which remaking needs, Delete kept
	 * originals alone, in Settings › creel › Videos › Kept originals.
	 */
	public static function render_originals(): void {
		$originals = Web_Versions::originals();
		$ffmpeg    = Ffmpeg::available();
		$played    = $ffmpeg && array() !== Web_Versions::videos_played_as_uploaded();
		$remakes   = $ffmpeg && ( $originals['count'] || $played );
		if ( ! $originals['count'] && ! $remakes ) {
			return;
		}
		?>
		<?php if ( $originals['count'] ) : ?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: how many originals are kept. 2: the space they take, such as 1.2 GB. */
						_n( '%1$s original kept, taking %2$s.', '%1$s originals kept, taking %2$s.', $originals['count'], 'creel' ),
						number_format_i18n( $originals['count'] ),
						size_format( $originals['bytes'], 1 )
					)
				);
				?>
			</p>
		<?php endif; ?>
		<p>
			<?php if ( $remakes ) : ?>
				<a class="button creel-remake-web-versions" href="<?php echo esc_url( self::action_url( self::REMAKE ) ); ?>"><?php esc_html_e( 'Remake web versions', 'creel' ); ?></a>
			<?php endif; ?>
			<?php if ( $originals['count'] ) : ?>
				<a class="button button-link-delete creel-delete-kept-originals" href="<?php echo esc_url( self::action_url( self::DELETE_ORIGINALS ) ); ?>" onclick="return window.confirm( <?php echo esc_attr( (string) wp_json_encode( __( 'Delete every kept original for good? Each video keeps its web version.', 'creel' ) ) ); ?> );"><?php esc_html_e( 'Delete kept originals', 'creel' ); ?></a>
			<?php endif; ?>
		</p>
		<?php if ( $remakes ) : ?>
			<p class="description"><?php echo esc_html( self::remake_help( (bool) $originals['count'], $played ) ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * What Remake web versions does, by what there is to make.
	 *
	 * @param bool $kept_originals Whether originals are kept.
	 * @param bool $played         Whether clips play as uploaded.
	 */
	private static function remake_help( bool $kept_originals, bool $played ): string {
		return match ( true ) {
			$kept_originals && $played => __( 'Remake web versions makes each clip with a kept original again, and a web version of each clip played as uploaded, at the quality saved above, in the background. Keep uploaded video originals applies to clips played as uploaded too: each is kept as its original. Save any change above first.', 'creel' ),
			$played                    => __( 'Remake web versions makes a web version of each clip played as uploaded, at the quality saved above, in the background. Keep uploaded video originals applies to them too: each is kept as its original. Save any change above first.', 'creel' ),
			default                    => __( 'Remake web versions makes each clip with a kept original again, at the quality saved above, in the background. Save a new quality first.', 'creel' ),
		};
	}

	/**
	 * Prints what an action on Settings › creel did, on coming back to it.
	 */
	public static function render_settings_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says what was done.
		$done  = sanitize_key( wp_unslash( $_GET[ self::DONE ] ?? '' ) );
		$count = absint( $_GET[ self::COUNT ] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$message = match ( $done ) {
			/* translators: %s: how many web versions. */
			'remade'  => sprintf( _n( 'Making %s web version, in the background.', 'Making %s web versions, in the background.', $count, 'creel' ), number_format_i18n( $count ) ),
			/* translators: %s: how many originals. */
			'deleted' => sprintf( _n( 'Deleted %s original.', 'Deleted %s originals.', $count, 'creel' ), number_format_i18n( $count ) ),
			default   => '',
		};
		if ( '' !== $message ) {
			wp_admin_notice(
				esc_html( $message ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
	}

	/**
	 * Has every video with a kept original made again, and every clip played as uploaded made a
	 * web version, then goes back to Settings › creel. Hooked to
	 * admin_post_creel_remake_web_versions.
	 */
	public static function remake(): void {
		self::check_settings_action( self::REMAKE );

		self::back_to_settings( 'remade', Web_Versions::remake() );
	}

	/**
	 * Deletes every kept original, then goes back to Settings › creel. Hooked to
	 * admin_post_creel_delete_kept_originals.
	 */
	public static function delete_originals(): void {
		self::check_settings_action( self::DELETE_ORIGINALS );

		self::back_to_settings( 'deleted', Web_Versions::delete_originals() );
	}

	/**
	 * Prints where a video's web version stands in its edit screen's Save box, and Download original
	 * if it has its original kept. Hooked to attachment_submitbox_misc_actions.
	 *
	 * @param \WP_Post $post The attachment being edited.
	 */
	public static function render_video_status( \WP_Post $post ): void {
		$status = Web_Versions::status( $post->ID );
		if ( '' === $status ) {
			return;
		}
		?>
		<div class="misc-pub-section creel-web-version">
			<?php echo esc_html( self::status_label( $status ) ); ?>
			<?php if ( '' !== Web_Versions::kept_original( $post->ID ) ) : ?>
				<br><a class="creel-download-original" href="<?php echo esc_url( self::download_url( $post->ID ) ); ?>"><?php esc_html_e( 'Download original', 'creel' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sends a video's kept original to an editor of the video. Hooked to
	 * admin_post_creel_download_original.
	 */
	public static function download_original(): void {
		$video_id = absint( $_GET['video'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked next, with the video's ID in the nonce.
		check_admin_referer( self::DOWNLOAD_ORIGINAL . '-' . $video_id );
		if ( ! current_user_can( 'edit_post', $video_id ) ) {
			wp_die( esc_html__( 'You can\'t download this video.', 'creel' ), 403 );
		}
		if ( '' === Web_Versions::kept_original( $video_id ) ) {
			wp_die( esc_html__( 'This video has no original kept.', 'creel' ), 404 );
		}

		self::send_original( $video_id );
	}

	/**
	 * Sends a video's kept original, as a download named after the video's file.
	 *
	 * @param int $video_id The video's attachment ID. It has an original kept.
	 */
	public static function send_original( int $video_id ): void {
		$kept = Web_Versions::kept_original( $video_id );
		$name = pathinfo( (string) get_attached_file( $video_id ), PATHINFO_FILENAME ) . '-original.mp4';
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: video/mp4' );
			header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', '\\' ), '', $name ) . '"' );
			header( 'Content-Length: ' . (string) filesize( $kept ) );
			header( 'X-Content-Type-Options: nosniff' );
		}
		// admin-post.php ends once its action has run, so nothing follows the file.
		readfile( $kept ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- A big file, sent as it's read.
	}

	/**
	 * A web version's status as the angler reads it.
	 *
	 * @param string $status Web_Versions::WAITING, READY, FAILED or PLAYED_AS_UPLOADED.
	 */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			Web_Versions::READY              => __( 'Web version: ready', 'creel' ),
			Web_Versions::FAILED             => __( 'Couldn’t make web version', 'creel' ),
			Web_Versions::PLAYED_AS_UPLOADED => __( 'Played as uploaded', 'creel' ),
			default                          => __( 'Making web version…', 'creel' ),
		};
	}

	/**
	 * Stops a Settings › creel action unless it's an administrator's, from the screen.
	 *
	 * @param string $action The action, which is its nonce's too.
	 */
	private static function check_settings_action( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t change creel\'s settings.', 'creel' ), 403 );
		}
	}

	/**
	 * Goes back to Settings › creel, saying what was done.
	 *
	 * @param string $done  What was done: remade or deleted.
	 * @param int    $count How many it was done to.
	 */
	private static function back_to_settings( string $done, int $count ): never {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'creel',
					self::DONE  => $done,
					self::COUNT => $count,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * A Settings › creel action's address, with its nonce.
	 *
	 * @param string $action The action.
	 */
	private static function action_url( string $action ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
	}

	/**
	 * The Download original link's address.
	 *
	 * @param int $video_id The video's attachment ID.
	 */
	private static function download_url( int $video_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD_ORIGINAL . '&video=' . $video_id ), self::DOWNLOAD_ORIGINAL . '-' . $video_id );
	}
}
