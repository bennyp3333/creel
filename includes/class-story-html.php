<?php
/**
 * Story_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A fishing session's story as its page shows it, in the Notes block: filtered as any post's
 * content is, with each [gallery] drawn as a square grid (blocks/notes/style.css), and every photo
 * placed in it opening the photo viewer (src/photo-viewer.js), which swipes through every photo and
 * video in the story in the order they appear.
 *
 * Feeds and other posts keep WordPress's own galleries: only a story being drawn here gets grids.
 */
final class Story_Html {

	/**
	 * How many photos a grid shows: past these, its last square says how many more there are.
	 */
	private const GRID_SHOWS = 9;

	/**
	 * The sessions whose story is being drawn, by ID, so a story that holds the Notes block doesn't
	 * draw itself again inside itself.
	 *
	 * @var array<int, true>
	 */
	private static array $being_drawn = array();

	/**
	 * A fishing session's story as a page shows it, filtered as any post's content is (paragraphs,
	 * embeds, shortcodes and blocks), as the Notes block draws it. With a photo to open it, it
	 * brings the photo viewer, closed. With a photo or a video, it loads the photo viewer's script
	 * and look, which also say where the browser can't play a video.
	 *
	 * @param Public_Session $session The session.
	 * @return string The story's HTML, or '' with no story, or inside itself.
	 */
	public static function draw( Public_Session $session ): string {
		if ( '' === trim( $session->story ) || isset( self::$being_drawn[ $session->id ] ) ) {
			return '';
		}

		self::$being_drawn[ $session->id ] = true;
		try {
			$html = (string) apply_filters( 'the_content', $session->story ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		} finally {
			unset( self::$being_drawn[ $session->id ] );
		}

		$html         = self::placed_photos_open_viewer( $html );
		$opens_viewer = str_contains( $html, 'creel-story-open' );
		if ( ! $opens_viewer && ! str_contains( $html, Photos_Html::CANT_PLAY_ATTRIBUTE ) ) {
			return $html;
		}
		if ( ! Output_Context::is_editor_preview() ) {
			wp_enqueue_script( Assets::PHOTO_VIEWER );
			wp_enqueue_style( Assets::PHOTO_VIEWER );
		}

		return $opens_viewer ? $html . Photos_Html::viewer() : $html;
	}

	/**
	 * Draws a [gallery] in a session's story as a square grid: square crops, the first photo twice
	 * the size, or two or four sharing the width evenly, each opening the photo viewer. Past nine,
	 * the last square says how many more there are, and the rest wait hidden for the viewer. One
	 * photo shows whole. Anywhere else, WordPress draws it. Hooked to post_gallery.
	 *
	 * @param string               $output   The gallery's HTML so far: '' for WordPress's own.
	 * @param array<string, mixed> $attr     The shortcode's attributes, its ids as include.
	 * @return string The gallery's HTML, or '' for WordPress's own.
	 */
	public static function gallery( string $output, array $attr ): string {
		if ( '' !== $output || ! self::$being_drawn ) {
			return $output;
		}

		$photos = self::gallery_photos( $attr );
		if ( ! $photos ) {
			return $output;
		}
		// One photo shows whole, as if placed on its own.
		if ( 1 === count( $photos ) ) {
			return '<p>' . self::opener( wp_get_attachment_image( $photos[0], 'large' ), $photos[0] ) . '</p>';
		}

		// Two or four photos share the width evenly, with none twice the size.
		$evenly  = in_array( count( $photos ), array( 2, 4 ), true );
		$squares = '';
		$more    = count( $photos ) - self::GRID_SHOWS;
		foreach ( $photos as $index => $photo_id ) {
			$squares .= '<li' . ( 0 === $index && ! $evenly ? ' class="creel-story-big"' : '' ) . ( $index >= self::GRID_SHOWS ? ' hidden' : '' ) . '>'
				. self::opener( wp_get_attachment_image( $photo_id, 'large', false, array( 'loading' => 'lazy' ) ), $photo_id, self::GRID_SHOWS - 1 === $index ? $more : 0 )
				. '</li>';
		}

		return '<ul class="creel-story-grid' . ( $evenly ? ' creel-story-grid-even' : '' ) . '">' . $squares . '</ul>';
	}

	/**
	 * Plays the videos in a session's story with the browser's own controls, as a catch's play,
	 * rather than WordPress's MediaElement player, so the photo viewer copies each whole, poster
	 * and all. Hooked to wp_video_shortcode_library.
	 *
	 * @param string $library The player WordPress would use: mediaelement.
	 * @return string The player: the browser's own in a story.
	 */
	public static function video_player( string $library ): string {
		return self::$being_drawn ? 'browser' : $library;
	}

	/**
	 * Gives a video in a session's story what the photo-viewer script shows over its poster where
	 * the browser can't play it, and its link to the catch it's of, for the photo viewer to show
	 * under it. Hooked to wp_video_shortcode.
	 *
	 * @param string               $output The video's HTML.
	 * @param array<string, mixed> $atts   The shortcode's attributes.
	 * @return string The video's HTML.
	 */
	public static function prepare_video( string $output, array $atts ): string {
		$video = new \WP_HTML_Tag_Processor( $output );
		if ( ! self::$being_drawn || ! $video->next_tag( 'video' ) ) {
			return $output;
		}

		$video->set_attribute( Photos_Html::CANT_PLAY_ATTRIBUTE, Photos_Html::cant_play() );
		$video_id = Videos::in_shortcode( $atts )[0] ?? 0;
		if ( $video_id ) {
			self::link_to_catch( $video, $video_id );
		}

		return $video->get_updated_html();
	}

	/**
	 * A story's HTML with each photo placed on its own, from the Media Library (its wp-image-N
	 * class), as a button that opens the photo viewer, in place of any link around it to its bare
	 * file. Its caption stays.
	 *
	 * @param string $html The story's HTML.
	 */
	private static function placed_photos_open_viewer( string $html ): string {
		$image = '(<img\b[^>]*?\bwp-image-([0-9]+)\b[^>]*>)';

		return (string) preg_replace_callback(
			// Linked or not: a branch reset group, so the image and its ID are the same groups either way.
			'#(?|<a\b[^>]*>\s*' . $image . '\s*</a>|' . $image . ')#i',
			static fn( array $placed ): string => self::opener( $placed[1], (int) $placed[2] ),
			$html
		);
	}

	/**
	 * The photos a [gallery] shows: those it names, in its order, as Add Media writes it, or else
	 * those uploaded to the story's session. Never another post's, which WordPress shows only to
	 * those who may see that post.
	 *
	 * @param array<string, mixed> $attr The shortcode's attributes, its ids as include.
	 * @return int[] The photos' attachment IDs, in order.
	 */
	private static function gallery_photos( array $attr ): array {
		$named = is_string( $attr['include'] ?? null ) ? $attr['include'] : '';

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'post_mime_type' => 'image',
					'fields'         => 'ids',
					'numberposts'    => -1,
				) + ( '' !== $named
					? array(
						'include' => $named,
						'orderby' => 'post__in',
					)
					: array(
						'post_parent' => array_key_last( self::$being_drawn ),
						'orderby'     => 'menu_order ID',
						'order'       => 'ASC',
					) )
			)
		);
	}

	/**
	 * A photo of the story as a button that opens the photo viewer, named for what it shows: the
	 * angler's words for it (its alt text), or else the catch it's of. The photo carries its link to
	 * that catch, and the button takes its alignment.
	 *
	 * @param string $image    The photo's img element.
	 * @param int    $photo_id The photo's attachment ID.
	 * @param int    $more     How many more photos its grid holds than it shows, for its last
	 *                         square to say, or 0.
	 * @return string Its HTML.
	 */
	private static function opener( string $image, int $photo_id, int $more = 0 ): string {
		$photo = new \WP_HTML_Tag_Processor( $image );
		$photo->next_tag( 'img' );
		$catch = self::link_to_catch( $photo, $photo_id );
		$shows = trim( (string) $photo->get_attribute( 'alt' ) );
		$shows = '' === $shows && $catch ? $catch->title : $shows;
		$label = '' !== $shows
			/* translators: %s: what the photo shows, such as Smallmouth Bass · 17.25 in, photo 2 of 7. */
			? sprintf( __( 'Open %s full screen', 'creel' ), $shows )
			: __( 'Open the photo full screen', 'creel' );
		// Placed to one side or in the middle, the button takes the photo's place.
		$classes = array( 'creel-story-open' );
		foreach ( array( 'alignleft', 'alignright', 'aligncenter', 'alignnone' ) as $alignment ) {
			if ( $photo->has_class( $alignment ) ) {
				$photo->remove_class( $alignment );
				$classes[] = $alignment;
			}
		}
		if ( $more > 0 ) {
			/* translators: 1: such as Open the photo full screen. 2: how many more photos there are than show. */
			$label = sprintf( _n( '%1$s: %2$d more photo', '%1$s: %2$d more photos', $more, 'creel' ), $label, $more );
		}

		return '<button type="button" class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-haspopup="dialog" aria-label="' . esc_attr( $label ) . '">'
			. $photo->get_updated_html()
			. ( $more > 0 ? '<span class="creel-story-more" aria-hidden="true">+' . esc_html( number_format_i18n( $more ) ) . '</span>' : '' )
			. '</button>';
	}

	/**
	 * Gives a photo or video of the story its link to the catch it's of, for the photo viewer to
	 * show under it, such as "Smallmouth Bass · 17.25 in →": only a catch the public may follow it
	 * to (Public_View::story_file_catch()).
	 *
	 * @param \WP_HTML_Tag_Processor $media   The photo's img element or the video's video element,
	 *                                        found.
	 * @param int                    $file_id The photo's or video's attachment ID.
	 * @return Public_Catch|null The catch it links to, or null for none.
	 */
	private static function link_to_catch( \WP_HTML_Tag_Processor $media, int $file_id ): ?Public_Catch {
		$catch = Public_View::story_file_catch( $file_id );
		if ( $catch ) {
			$media->set_attribute( 'data-creel-catch-link', (string) get_permalink( $catch->id ) );
			/* translators: %s: a catch's title, such as Smallmouth Bass · 17.25 in. */
			$media->set_attribute( 'data-creel-catch-text', sprintf( __( '%s →', 'creel' ), $catch->title ) );
		}

		return $catch;
	}
}
