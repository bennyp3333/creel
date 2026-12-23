<?php
/**
 * Photos_Html class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * A catch's photos and videos as the Photos & videos block prints them: the cover and strip, and
 * the photo viewer they open (blocks/photos-and-videos/style.css and src/photo-viewer.js). Each
 * gallery in a fishing session's story takes the same big photo and strip (Story_Html).
 *
 * The cover shows big and whole, in a frame of its own shape held between 4:5 and 16:9. The frame
 * holds every photo and video in a sideways track, the others hidden until the photo-viewer script
 * lets them slide in, stepped through by the big photo's edges, a swipe, or the strip of squares
 * below it. The strip fills the row, in up to 3 rows: past them, its last square shown says how
 * many more there are, and opens the photo viewer. Without the script, the cover shows in the frame
 * and the photos and videos' posters in the strip.
 *
 * Every video shows its poster with the browser's controls and plays in place with its sound:
 * nothing plays by itself, and nothing of it downloads until play is pressed. Where the browser
 * can't play it, the script shows its poster with "This browser can't play this video." instead.
 */
final class Photos_Html {

	/**
	 * The tallest shape a frame takes, as width over height: 4:5.
	 */
	private const TALLEST = 4 / 5;

	/**
	 * The widest shape a frame takes, as width over height: 16:9.
	 */
	private const WIDEST = 16 / 9;

	/**
	 * The attribute a video holds cant_play()'s words in, for the photo-viewer script.
	 */
	public const CANT_PLAY_ATTRIBUTE = 'data-creel-cant-play';

	/**
	 * The most squares the strip shows, in 3 rows: 3 across where the block is narrower than about
	 * 480 px (a phone), 4 across elsewhere. Past them, the last square shown says how many more
	 * there are. Both are printed, and the block's style.css shows the one that applies.
	 */
	private const STRIP_MOST_SQUARES = array( 9, 12 );

	/**
	 * A catch's photos and videos: the big photo, showing the catch's cover, the strip under it
	 * when it has more than one, and the photo viewer when it has a photo to open it, or a "+N"
	 * square.
	 *
	 * @param Public_Catch $item The catch, with at least one photo or video.
	 * @return string Their HTML.
	 */
	public static function cover_and_strip( Public_Catch $item ): string {
		$cover  = self::cover_index( $item );
		$slides = array();
		foreach ( array_values( $item->media ) as $index => $file ) {
			$is_video = wp_attachment_is( 'video', $file );
			$alt      = self::alt( $item, $file, $index, $is_video );
			$slides[] = array(
				'file'   => $file,
				'poster' => $is_video ? (int) ( $item->posters[ $file ] ?? 0 ) : 0,
				'video'  => $is_video,
				'alt'    => $alt,
				'image'  => $is_video ? '' : wp_get_attachment_image( $file, 'large', false, array( 'alt' => $alt ) + ( $cover === $index ? array() : array( 'loading' => 'lazy' ) ) ),
			);
		}
		$has_photo = in_array( false, array_column( $slides, 'video' ), true );

		return self::big_photo( $slides, $cover )
			. ( $has_photo || count( $slides ) > min( self::STRIP_MOST_SQUARES ) ? self::viewer() : '' );
	}

	/**
	 * A big photo, holding photos and videos in a sideways track that its edges, a swipe or the
	 * strip of squares under it step through, and that strip when there's more than one: a catch's
	 * (cover_and_strip()), or a gallery's in a fishing session's story (Story_Html). Its middle and
	 * the strip's "+N" squares open the photo viewer, which whoever prints it brings.
	 *
	 * @param array<int, array{file: int, poster: int, video: bool, alt: string, image: string}> $slides Each photo or video,
	 *                                                                                                   in order: its
	 *                                                                                                   attachment ID, a
	 *                                                                                                   video's poster's (or
	 *                                                                                                   0), whether it's a
	 *                                                                                                   video, what it shows,
	 *                                                                                                   and a photo's img for
	 *                                                                                                   the frame ('' for a
	 *                                                                                                   video).
	 * @param int                                                                                $shown  Which shows first,
	 *                                                                                                   from 0, such as a
	 *                                                                                                   catch's cover: the
	 *                                                                                                   frame takes its
	 *                                                                                                   shape.
	 * @return string Its HTML: a .creel-media, for the Photos & videos block's style.css.
	 */
	public static function big_photo( array $slides, int $shown ): string {
		$count    = count( $slides );
		$is_video = array_column( $slides, 'video' );
		$frame    = '';
		$strip    = '';
		foreach ( $slides as $index => $slide ) {
			$frame .= self::frame_item( $slide, $shown === $index );
			$place  = $index + 1;
			$strip .= '<li>'
				. ( in_array( $place, self::STRIP_MOST_SQUARES, true ) && $count > $place
					? self::more_square( $slide['video'] ? $slide['poster'] : $slide['file'], $slide['alt'], array_slice( $is_video, $place ), $shown >= $index )
					: '' )
				. self::square( $slide, $shown === $index )
				. '</li>';
		}
		if ( $count > 1 ) {
			$frame = self::edge( 'previous' ) . $frame . self::edge( 'next' );
		}

		return '<div class="creel-media">'
			. '<div class="creel-media-frame" style="--creel-frame-shape:' . esc_attr( self::frame_shape( $slides[ $shown ]['file'], $slides[ $shown ]['poster'] ) ) . '">'
			. '<div class="creel-media-track">' . $frame . '</div>'
			// Which shows, of how many, such as "2 / 7": figures only, as the script writes it.
			. ( $count > 1 ? '<span class="creel-media-count">' . ( $shown + 1 ) . ' / ' . $count . '</span>' : '' )
			. '</div>'
			. ( $count > 1 ? '<ul class="creel-media-strip">' . $strip . '</ul>' : '' )
			. '</div>';
	}

	/**
	 * One of the big photo's edges: a button over its left or right quarter that steps back or on,
	 * with a big ‹ or › that shows on a computer. It sits in the track, held in place as it scrolls,
	 * so a trackpad's sideways scroll over it still slides the photos. It waits hidden for the
	 * photo-viewer script.
	 *
	 * @param string $way Which: previous or next.
	 * @return string Its HTML.
	 */
	private static function edge( string $way ): string {
		list( $name, $arrow ) = 'previous' === $way
			? array( __( 'Previous photo', 'creel' ), 'M15 5l-7 7 7 7' )
			: array( __( 'Next photo', 'creel' ), 'M9 5l7 7-7 7' );

		return '<button type="button" class="creel-media-edge creel-media-' . $way . '" aria-label="' . esc_attr( $name ) . '" hidden>'
			. '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $arrow . '"/></svg>'
			. '</button>';
	}

	/**
	 * The handle of the look big_photo() takes: the Photos & videos block's style.css, which a page
	 * printing it outside that block loads.
	 *
	 * @return string The style's handle.
	 */
	public static function style_handle(): string {
		return generate_block_asset_handle( 'creel/photos-and-videos', 'style' );
	}

	/**
	 * The photo viewer, closed: the full screen that the photo-viewer script fills with the photos
	 * and videos around it, one at a time, and opens. Its words come from here, as the script has
	 * none of its own.
	 *
	 * @return string Its HTML: a dialog.
	 */
	public static function viewer(): string {
		return '<dialog class="creel-viewer" aria-label="' . esc_attr__( 'Photos and videos', 'creel' ) . '">'
			. '<div class="creel-viewer-track"></div>'
			. '<div class="creel-viewer-top"><span class="creel-viewer-count" aria-live="polite"></span>'
			. '<button type="button" class="creel-viewer-close" aria-label="' . esc_attr__( 'Close', 'creel' ) . '" autofocus>&times;</button></div>'
			. '<button type="button" class="creel-viewer-previous" aria-label="' . esc_attr__( 'Previous', 'creel' ) . '">&lsaquo;</button>'
			. '<button type="button" class="creel-viewer-next" aria-label="' . esc_attr__( 'Next', 'creel' ) . '">&rsaquo;</button>'
			. '</dialog>';
	}

	/**
	 * What the photo-viewer script shows over a video's poster where the browser can't play it,
	 * wherever creel plays videos. A video holds it as this attribute.
	 *
	 * @return string The words.
	 */
	public static function cant_play(): string {
		return __( 'This browser can’t play this video.', 'creel' );
	}

	/**
	 * Where a catch's cover is in its order: its first photo, or, with none, the video whose poster
	 * is its cover. The strip keeps the angler's order, so a video may come before it.
	 *
	 * @param Public_Catch $item The catch.
	 * @return int The cover's place, from 0.
	 */
	private static function cover_index( Public_Catch $item ): int {
		$video = array_search( $item->cover, $item->posters, true );
		$index = array_search( false === $video ? $item->cover : $video, array_values( $item->media ), true );

		return false === $index ? 0 : (int) $index;
	}

	/**
	 * What a photo or video shows: the angler's own description of the photo, or else what it's a
	 * photo or video of.
	 *
	 * @param Public_Catch $item     The catch.
	 * @param int          $file     The photo's or video's attachment ID.
	 * @param int          $index    Where it is in the catch's order, from 0.
	 * @param bool         $is_video Whether it's a video.
	 * @return string The description.
	 */
	private static function alt( Public_Catch $item, int $file, int $index, bool $is_video ): string {
		$count = count( $item->media );
		$alt   = $is_video ? '' : (string) get_post_meta( $file, '_wp_attachment_image_alt', true );
		if ( '' !== $alt ) {
			return $alt;
		}

		return match ( true ) {
			1 === $count => $item->title,
			/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which video. 3: how many photos and videos. */
			$is_video    => sprintf( __( '%1$s, video %2$d of %3$d', 'creel' ), $item->title, $index + 1, $count ),
			/* translators: 1: a catch's title, such as Smallmouth Bass · 17.25 in. 2: which photo. 3: how many photos. */
			default      => sprintf( __( '%1$s, photo %2$d of %3$d', 'creel' ), $item->title, $index + 1, $count ),
		};
	}

	/**
	 * A photo or video as the frame holds it: a photo is a button that opens the photo viewer, and
	 * a video plays where it sits.
	 *
	 * @param array{file: int, poster: int, video: bool, alt: string, image: string} $slide The photo or video, as
	 *                                                                                     big_photo() takes it.
	 * @param bool                                                                   $shown Whether it shows now:
	 *                                                                                     the cover. The others
	 *                                                                                     wait hidden.
	 * @return string Its HTML.
	 */
	private static function frame_item( array $slide, bool $shown ): string {
		if ( $slide['video'] ) {
			$inside = '<video src="' . esc_url( (string) wp_get_attachment_url( $slide['file'] ) ) . '"'
				. ( $slide['poster'] ? ' poster="' . esc_url( (string) wp_get_attachment_image_url( $slide['poster'], 'large' ) ) . '"' : '' )
				. ' preload="none" controls playsinline aria-label="' . esc_attr( $slide['alt'] ) . '" ' . self::CANT_PLAY_ATTRIBUTE . '="' . esc_attr( self::cant_play() ) . '"></video>';
		} else {
			$inside = '<button type="button" class="creel-media-open" aria-haspopup="dialog" aria-label="'
				/* translators: %s: what the photo shows, such as Smallmouth Bass · 17.25 in, photo 2 of 7. */
				. esc_attr( sprintf( __( 'Open %s full screen', 'creel' ), $slide['alt'] ) ) . '">'
				. $slide['image']
				. '</button>';
		}

		return '<div class="creel-media-item"' . ( $shown ? '' : ' hidden' ) . '>' . $inside . '</div>';
	}

	/**
	 * A photo or video as a square of the strip: a button that swaps it into the frame, showing
	 * the photo, or the video's poster with a ▶ badge.
	 *
	 * @param array{file: int, poster: int, video: bool, alt: string, image: string} $slide   The photo or video, as
	 *                                                                                       big_photo() takes it.
	 * @param bool                                                                   $current Whether it's the one the
	 *                                                                                       frame shows.
	 * @return string Its HTML.
	 */
	private static function square( array $slide, bool $current ): string {
		return '<button type="button" class="creel-media-pick" aria-current="' . ( $current ? 'true' : 'false' ) . '" aria-label="'
			/* translators: %s: what the photo or video shows, such as Smallmouth Bass · 17.25 in, photo 2 of 7. */
			. esc_attr( sprintf( __( 'Show %s', 'creel' ), $slide['alt'] ) ) . '">'
			. self::square_picture( $slide['video'] ? $slide['poster'] : $slide['file'] )
			. ( $slide['video'] ? '<span class="creel-media-play" aria-hidden="true"><svg viewBox="0 0 10 10" focusable="false"><path d="M2 1l7 4-7 4z"/></svg></span>' : '' )
			. '</button>';
	}

	/**
	 * A square of the strip that may be the last it shows, past 3 rows, as that last square: its
	 * photo, or video's poster, dimmed under "+N" for the photos and videos after it. It opens the
	 * photo viewer at its own. It waits before the square for the block's style.css to show it in
	 * its place, where 3 rows don't hold every square.
	 *
	 * @param int    $picture  The photo's, or the video's poster's, attachment ID, or 0.
	 * @param string $alt      What the photo or video shows.
	 * @param bool[] $after    Whether each photo or video after it is a video, in order.
	 * @param bool   $current  Whether the frame shows it or one after it.
	 * @return string Its HTML.
	 */
	private static function more_square( int $picture, string $alt, array $after, bool $current ): string {
		$more   = count( $after );
		$videos = count( array_filter( $after ) );
		/* translators: %s: what the photo or video shows, such as Smallmouth Bass · 17.25 in, photo 9 of 14. */
		$label = sprintf( __( 'Open %s full screen', 'creel' ), $alt );
		$label = match ( $videos ) {
			/* translators: 1: such as Open the photo full screen. 2: how many more photos there are than show. */
			0       => sprintf( _n( '%1$s: %2$d more photo', '%1$s: %2$d more photos', $more, 'creel' ), $label, $more ),
			/* translators: 1: such as Open the photo full screen. 2: how many more videos there are than show. */
			$more   => sprintf( _n( '%1$s: %2$d more video', '%1$s: %2$d more videos', $more, 'creel' ), $label, $more ),
			/* translators: 1: such as Open the photo full screen. 2: how many more photos and videos there are than show, at least two. */
			default => sprintf( _n( '%1$s: %2$d more photo or video', '%1$s: %2$d more photos and videos', $more, 'creel' ), $label, $more ),
		};

		return '<button type="button" class="creel-media-more" aria-haspopup="dialog" aria-current="' . ( $current ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $label ) . '">'
			. self::square_picture( $picture )
			. '<span class="creel-media-more-count" aria-hidden="true">+' . esc_html( number_format_i18n( $more ) ) . '</span>'
			. '</button>';
	}

	/**
	 * What a square of the strip shows: a photo, or a video's poster, cropped to the square.
	 *
	 * @param int $picture The photo's, or the video's poster's, attachment ID, or 0 for none.
	 * @return string Its HTML: an img, or '' for none.
	 */
	private static function square_picture( int $picture ): string {
		return $picture ? wp_get_attachment_image(
			$picture,
			'medium',
			false,
			array(
				'alt'     => '',
				'loading' => 'lazy',
			)
		) : '';
	}

	/**
	 * The frame's shape: its cover's, held between 4:5 and 16:9.
	 *
	 * @param int $file   The cover's attachment ID.
	 * @param int $poster Its poster's, if it's a video.
	 * @return string The shape as width over height, such as 1.5000.
	 */
	private static function frame_shape( int $file, int $poster ): string {
		$picture = wp_get_attachment_image_src( $poster ? $poster : $file, 'large' );
		$size    = $picture ? array( (int) $picture[1], (int) $picture[2] ) : array( 0, 0 );
		if ( ! $size[0] || ! $size[1] ) {
			// A video with no poster: its own size, if WordPress read it.
			$read = wp_get_attachment_metadata( $file );
			$size = array( (int) ( $read['width'] ?? 0 ), (int) ( $read['height'] ?? 0 ) );
		}
		$shape = $size[0] && $size[1] ? $size[0] / $size[1] : self::WIDEST;

		return sprintf( '%.4F', min( self::WIDEST, max( self::TALLEST, $shape ) ) );
	}
}
