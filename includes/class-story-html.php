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
 * content is, with each [gallery] drawn as a catch's photos are, a big photo and strip
 * (Photos_Html::big_photo()), and every photo placed in it opening the photo viewer
 * (src/photo-viewer.js), which swipes through every photo and video in the story in the order they
 * appear.
 *
 * Feeds and other posts keep WordPress's own galleries: only a story being drawn here gets the big
 * photo and strip.
 */
final class Story_Html {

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
	 * and look, which also say where the browser can't play a video, and with a gallery, the look of
	 * a catch's photos (the Photos & videos block's style.css).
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
		$has_gallery  = str_contains( $html, 'creel-media-open' );
		$opens_viewer = $has_gallery || str_contains( $html, 'creel-story-open' );
		if ( ! $opens_viewer && ! str_contains( $html, Photos_Html::CANT_PLAY_ATTRIBUTE ) ) {
			return $html;
		}
		if ( ! Output_Context::is_editor_preview() ) {
			wp_enqueue_script( Assets::PHOTO_VIEWER );
			wp_enqueue_style( Assets::PHOTO_VIEWER );
			if ( $has_gallery ) {
				wp_enqueue_style( Photos_Html::style_handle() );
			}
		}

		return $opens_viewer ? $html . Photos_Html::viewer() : $html;
	}

	/**
	 * Draws a [gallery] in a session's story as a catch's photos are drawn: a big photo, stepping
	 * through the gallery's photos alone by its edges, a swipe or the strip of squares under it,
	 * which fills the row in up to 3 rows (Photos_Html::big_photo()). Each photo opens the photo
	 * viewer, as does the strip's "+N" square. One photo shows whole, as if placed on its own.
	 * Anywhere else, WordPress draws it. Hooked to post_gallery.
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

		$slides = array();
		foreach ( $photos as $index => $photo_id ) {
			$photo = new \WP_HTML_Tag_Processor( wp_get_attachment_image( $photo_id, 'large', false, array( 'loading' => 'lazy' ) ) );
			$photo->next_tag( 'img' );
			$catch    = self::link_to_catch( $photo, $photo_id );
			$shows    = trim( (string) $photo->get_attribute( 'alt' ) );
			$slides[] = array(
				'file'   => $photo_id,
				'poster' => 0,
				'video'  => false,
				'alt'    => match ( true ) {
					'' !== $shows => $shows,
					/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which photo. 3: how many photos. */
					null !== $catch => sprintf( __( '%1$s, photo %2$d of %3$d', 'creel' ), $catch->title, $index + 1, count( $photos ) ),
					/* translators: 1: which photo of a gallery. 2: how many photos it has. */
					default => sprintf( __( 'photo %1$d of %2$d', 'creel' ), $index + 1, count( $photos ) ),
				},
				'image'  => $photo->get_updated_html(),
			);
		}

		return Photos_Html::big_photo( $slides, 0 );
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
	 * A photo placed in the story, or a gallery's only photo, as a button that opens the photo
	 * viewer, named for what it shows: the angler's words for it (its alt text), or else the catch
	 * it's of. The photo carries its link to that catch, and the button takes its alignment.
	 *
	 * @param string $image    The photo's img element.
	 * @param int    $photo_id The photo's attachment ID.
	 * @return string Its HTML.
	 */
	private static function opener( string $image, int $photo_id ): string {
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

		return '<button type="button" class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-haspopup="dialog" aria-label="' . esc_attr( $label ) . '">'
			. $photo->get_updated_html()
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
