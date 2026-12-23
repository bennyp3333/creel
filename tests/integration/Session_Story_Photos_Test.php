<?php
/**
 * Tests for the photos and videos in a fishing session's story, as visitors see them: galleries
 * as a catch's photos are drawn, a big photo and strip, and the photo viewer every photo opens.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Assets;
use Creel\Catches;
use Creel\Photos_Html;
use Creel\Sessions;
use Creel\Videos;

/**
 * A [gallery] in a session's story is drawn as a catch's photos are: a big photo, holding the
 * gallery's photos with its edges to step by, and the strip of squares under it, filling the row in
 * up to 3 rows, past which the last square shown says how many more there are. A gallery of one
 * photo shows whole. Every photo in the story, placed on its own or in a gallery, opens the photo
 * viewer, which swipes through every photo and video in the story in the order they appear. Under
 * a photo or video of a published catch, the viewer links to that catch; a catch the public can't
 * see gets no link.
 *
 * The photos here are made up (see Sample_Image), and the clips too (see Sample_Video).
 */
final class Session_Story_Photos_Test extends Journal_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'editor' );
	}

	public function test_a_gallery_in_the_story_is_drawn_as_a_big_photo_with_its_edges_and_strip(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photos     = $this->photos_of( $session_id, 5 );
		$this->tell_story( $session_id, "Fog until nine.\n\n" . $this->gallery( $photos ) . "\n\nHome by noon." );
		wp_set_current_user( 0 );
		wp_dequeue_script( Assets::PHOTO_VIEWER );
		wp_dequeue_style( Assets::PHOTO_VIEWER );
		wp_dequeue_style( Photos_Html::style_handle() );

		$story = $this->story( $session_id );

		$galleries = $this->galleries( $story );
		$this->assertCount( 1, $galleries, 'The gallery is drawn as a big photo and strip.' );
		$this->assertMatchesRegularExpression( '/Fog until nine\..*creel-media-frame.*Home by noon\./s', $this->html_of( $story ), 'It sits where it was placed.' );

		$items = $this->frame_items( $galleries[0] );
		$names = array( 'story-photo-1', 'story-photo-2', 'story-photo-3', 'story-photo-4', 'story-photo-5' );
		$this->assertSame( $names, array_map( fn( DOMElement $item ): string => $this->file_shown( $item ), $items ), 'The big photo holds the gallery\'s photos, in its order.' );
		$this->assertSame( array( false, true, true, true, true ), array_map( static fn( DOMElement $item ): bool => $item->hasAttribute( 'hidden' ), $items ), 'The first shows; the others wait for the page\'s script.' );
		foreach ( $items as $item ) {
			$opener = $this->find( $item, './button[' . $this->has_class( 'creel-media-open' ) . ']' );
			$this->assertCount( 1, $opener, 'Each photo opens the photo viewer.' );
			$this->assertSame( 'dialog', $opener[0]->getAttribute( 'aria-haspopup' ) );
		}
		$this->assertSame( 'Open photo 2 of 5 full screen', $this->find( $items[1], './button' )[0]->getAttribute( 'aria-label' ), 'Each says what it opens: with no description or catch, which photo it is.' );
		$this->assertSame( '1 / 5', $this->text_of( $this->find( $galleries[0], './/*[' . $this->has_class( 'creel-media-count' ) . ']' )[0] ) );
		$this->assertSame( array( 'Previous photo', 'Next photo' ), array_map( static fn( DOMElement $edge ): string => $edge->getAttribute( 'aria-label' ), $this->edges( $galleries[0] ) ), 'Its edges step back and on.' );

		$squares = $this->squares( $galleries[0] );
		$this->assertSame( $names, array_map( fn( DOMElement $square ): string => $this->file_shown( $square ), $squares ), 'The strip holds a square for each.' );
		$this->assertSame( array( 'true', 'false', 'false', 'false', 'false' ), array_map( static fn( DOMElement $square ): string => $square->getAttribute( 'aria-current' ), $squares ), 'The first is the current one.' );
		$this->assertSame( 'Show photo 3 of 5', $squares[2]->getAttribute( 'aria-label' ) );
		$this->assertSame( array(), $this->more_squares( $galleries[0] ), 'All five fit in 3 rows.' );

		$viewer = $this->find( $story, './/dialog[' . $this->has_class( 'creel-viewer' ) . ']' );
		$this->assertCount( 1, $viewer, 'The story brings one photo viewer, closed until a photo opens it.' );
		$this->assertFalse( $viewer[0]->hasAttribute( 'open' ) );
		$this->assertTrue( wp_script_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'The page loads the photo viewer\'s script.' );
		$this->assertTrue( wp_style_is( Assets::PHOTO_VIEWER, 'enqueued' ), 'And its look.' );
		$this->assertTrue( wp_style_is( Photos_Html::style_handle(), 'enqueued' ), 'And the look of a catch\'s photos.' );
	}

	public function test_each_gallery_in_the_story_holds_its_own_photos_only(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$photos     = $this->photos_of( $session_id, 5 );
		$this->tell_story( $session_id, $this->gallery( array_slice( $photos, 0, 2 ) ) . "\n\nLater:\n\n" . $this->gallery( array_slice( $photos, 2 ) ) );
		wp_set_current_user( 0 );

		$galleries = $this->galleries( $this->story( $session_id ) );

		$this->assertSame(
			array(
				array( 'story-photo-1', 'story-photo-2' ),
				array( 'story-photo-3', 'story-photo-4', 'story-photo-5' ),
			),
			array_map( fn( DOMElement $gallery ): array => array_map( fn( DOMElement $item ): string => $this->file_shown( $item ), $this->frame_items( $gallery ) ), $galleries ),
			'Each big photo steps through its own gallery\'s photos.'
		);
		$this->assertSame( array( 2, 3 ), array_map( fn( DOMElement $gallery ): int => count( $this->squares( $gallery ) ), $galleries ), 'And each strip too.' );
		$this->assertSame( array( '1 / 2', '1 / 3' ), array_map( fn( DOMElement $gallery ): string => $this->text_of( $this->find( $gallery, './/*[' . $this->has_class( 'creel-media-count' ) . ']' )[0] ), $galleries ) );
	}

	public function test_a_gallery_of_one_photo_shows_it_whole_as_if_placed_on_its_own(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->tell_story( $session_id, "Fog until nine.\n\n" . $this->gallery( $this->photos_of( $session_id, 1 ) ) );
		wp_set_current_user( 0 );

		$story = $this->story( $session_id );

		$this->assertSame( array(), $this->galleries( $story ), 'One photo makes no big photo and strip.' );
		$openers = $this->find( $story, './p/button[' . $this->has_class( 'creel-story-open' ) . ']' );
		$this->assertSame( array( 'story-photo-1' ), array_map( fn( DOMElement $opener ): string => $this->file_shown( $opener ), $openers ), 'It opens the photo viewer, in a paragraph of its own.' );
	}

	public function test_a_gallery_shows_the_photos_it_names_or_else_the_sessions_own_never_another_posts(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$own        = $this->photos_of( $session_id, 3 );
		$draft      = $this->catch_in( $session_id, array(), false );
		$this->add_file_to( $this->catch_photo( image_id: 'B1' ), 'draft-catch.jpg', $draft );
		$this->tell_story( $session_id, "[gallery]\n\n[gallery id=\"{$draft}\"]\n\n" . $this->gallery( array( $own[2], $own[0] ) ) );
		wp_set_current_user( 0 );

		$galleries = $this->galleries( $this->story( $session_id ) );

		$shown = array_map( fn( DOMElement $gallery ): array => array_map( fn( DOMElement $item ): string => $this->file_shown( $item ), $this->frame_items( $gallery ) ), $galleries );
		$this->assertSame(
			array(
				array( 'story-photo-1', 'story-photo-2', 'story-photo-3' ),
				array( 'story-photo-1', 'story-photo-2', 'story-photo-3' ),
				array( 'story-photo-3', 'story-photo-1' ),
			),
			$shown,
			'A gallery naming no photos shows the session\'s own, never another post\'s; one naming photos shows them in its order.'
		);
	}

	public function test_past_three_rows_the_last_square_shown_says_how_many_more_at_each_cut_off(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$this->tell_story( $session_id, $this->gallery( $this->photos_of( $session_id, 14 ) ) );
		wp_set_current_user( 0 );

		$gallery = $this->galleries( $this->story( $session_id ) )[0];

		$this->assertCount( 14, $this->frame_items( $gallery ), 'The big photo holds every photo.' );
		$this->assertCount( 14, $this->squares( $gallery ), 'The strip prints every photo\'s square: its style shows those that fit.' );
		$mores = $this->more_squares( $gallery );
		$this->assertSame(
			array(
				9  => '+5',
				12 => '+2',
			),
			array_combine(
				array_map( fn( DOMElement $more ): int => 1 + count( $this->find( $more, './parent::li/preceding-sibling::li' ) ), $mores ),
				array_map( fn( DOMElement $more ): string => $this->text_of( $more ), $mores )
			),
			'Both cut-offs are printed: the 9th square, the last of a phone\'s 3 rows, and the 12th, the last of a computer\'s.'
		);
		$this->assertSame( 'story-photo-9', $this->file_shown( $mores[0] ), 'Each shows its own photo, dimmed.' );
		$this->assertSame( 'dialog', $mores[0]->getAttribute( 'aria-haspopup' ), 'It opens the photo viewer.' );
		$this->assertSame( 'Open photo 9 of 14 full screen: 5 more photos', $mores[0]->getAttribute( 'aria-label' ) );
	}

	public function test_only_a_sessions_story_draws_its_galleries_as_a_big_photo_and_strip(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$gallery    = $this->gallery( $this->photos_of( $session_id, 3 ) );
		$this->tell_story( $session_id, "Fog until nine.\n\n{$gallery}" );

		$page = $this->page_holding( "<!-- wp:paragraph --><p>A post's own gallery:</p><!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->{$gallery}<!-- /wp:shortcode -->" );
		$feed = html_entity_decode( $this->request_feed( home_url( '/feed/' ) ), ENT_QUOTES | ENT_HTML5 );

		$this->assertMatchesRegularExpression( '/class=[\'"]gallery\b/', $page, 'A post shows WordPress\'s own gallery.' );
		$this->assertStringContainsString( 'story-photo-1', $feed, 'The session\'s feed item shows the gallery as WordPress does in feeds.' );
		foreach ( array( $page, $feed ) as $html ) {
			$this->assertStringNotContainsString( 'creel-media', $html );
			$this->assertStringNotContainsString( 'creel-story-open', $html );
		}
	}

	public function test_a_photo_placed_on_its_own_opens_the_photo_viewer_instead_of_its_bare_file(): void {
		$session_id                         = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		list( $linked, $named, $captioned ) = $this->photos_of( $session_id, 3 );
		$this->tell_story(
			$session_id,
			"Fog until nine.\n\n" . $this->placed_in_story( $session_id, $linked )
				. "\n\nThen it lifted.\n\n" . sprintf( '<img class="aligncenter size-full wp-image-%d" src="%s" alt="Fog lifting off the water" width="120" height="90" />', $named, wp_get_attachment_url( $named ) )
				. "\n\n" . sprintf( '[caption id="attachment_%1$d" align="alignnone" width="120"]<img class="size-full wp-image-%1$d" src="%2$s" alt="" width="120" height="90" /> Home by noon.[/caption]', $captioned, wp_get_attachment_url( $captioned ) )
		);
		wp_set_current_user( 0 );

		$story = $this->story( $session_id );

		$openers = $this->find( $story, './/button[' . $this->has_class( 'creel-story-open' ) . ']' );
		$this->assertSame( array( 'story-photo-1', 'story-photo-2', 'story-photo-3' ), array_map( fn( DOMElement $opener ): string => $this->file_shown( $opener ), $openers ), 'Each photo opens the photo viewer.' );
		$this->assertSame( array(), $this->find( $story, './/a[@href]' ), 'No photo links to its bare file any more.' );
		$this->assertSame( 'Open Fog lifting off the water full screen', $openers[1]->getAttribute( 'aria-label' ), 'Each says what it opens.' );
		$this->assertContains( 'aligncenter', $this->classes( $openers[1] ), 'A photo placed in the middle stays there.' );
		$this->assertMatchesRegularExpression( '/Fog until nine\..*story-photo-1.*Then it lifted\..*story-photo-2.*story-photo-3.*Home by noon\./s', $this->html_of( $story ), 'Each stays where it was placed, with its caption.' );
		$this->assertCount( 1, $this->find( $story, './/dialog[' . $this->has_class( 'creel-viewer' ) . ']' ) );
	}

	public function test_under_a_photo_of_a_published_catch_the_viewer_links_to_it_and_to_no_catch_the_public_cant_see(): void {
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$published  = $this->catch_in( $session_id, array( 'length_cm' => '43.815' ) );
		$draft      = $this->catch_in( $session_id, array(), false );
		$hidden     = $this->catch_in( $session_id, array( 'privacy_level' => 'hidden' ) );
		$photos     = array(
			'published' => $this->add_file_to( $this->catch_photo( image_id: 'A1' ), 'published-catch.jpg', $published ),
			'draft'     => $this->add_file_to( $this->catch_photo( image_id: 'B1' ), 'draft-catch.jpg', $draft ),
			'hidden'    => $this->add_file_to( $this->catch_photo( image_id: 'C1' ), 'hidden-catch.jpg', $hidden ),
			'own'       => $this->photos_of( $session_id, 1 )[0],
		);
		$this->tell_story( $session_id, $this->placed_in_story( $session_id, $photos['published'] ) . "\n\nThe rest:\n\n" . $this->gallery( array( $photos['draft'], $photos['hidden'], $photos['own'], $photos['published'] ) ) );
		wp_set_current_user( 0 );

		$linked = $this->catch_links( $this->story( $session_id ) );

		$link = array( (string) get_permalink( $published ), 'Walleye · 17.25 in →' );
		$this->assertSame(
			array(
				array( 'published-catch', $link ),
				array( 'draft-catch', null ),
				array( 'hidden-catch', null ),
				array( 'story-photo-1', null ),
				array( 'published-catch', $link ),
			),
			$linked,
			'A photo of a published catch links to it, placed on its own or in a gallery. A draft never links, nor does a catch that hides where it was made, which its session would tell, nor the session\'s own photo.'
		);
	}

	public function test_a_video_plays_with_the_browsers_controls_and_links_to_its_catch_as_its_poster_does_a_level_down(): void {
		$this->needs_ffmpeg();
		$this->sign_in_as( 'administrator' );
		$session_id = $this->publish_session( array( 'local_date' => '2026-12-11' ) );
		$catch_id   = $this->catch_in( $session_id, array( 'length_cm' => '43.815' ) );
		$video_id   = $this->add_file_to( Sample_Video::encoded( '160x90', 60 )->bytes(), 'release.mp4', $catch_id );
		$this->run_background_jobs();
		$poster_id = Videos::poster_of( $video_id );
		$this->tell_story(
			$session_id,
			"Let her go.\n\n" . $this->placed_in_story( $session_id, $video_id )
				. "\n\nThe frame I kept:\n\n" . sprintf( '<img class="size-full wp-image-%d" src="%s" alt="" />', $poster_id, wp_get_attachment_url( $poster_id ) )
		);
		wp_set_current_user( 0 );
		wp_dequeue_script( 'wp-mediaelement' );

		$story  = $this->story( $session_id );
		$linked = $this->catch_links( $story );

		$this->assertTrue( $this->find( $story, './/video' )[0]->hasAttribute( 'controls' ) );
		$this->assertFalse( wp_script_is( 'wp-mediaelement', 'enqueued' ), 'The video plays with the browser\'s controls, as a catch\'s do, so the viewer copies it whole.' );
		$link = array( (string) get_permalink( $catch_id ), 'Walleye · 17.25 in →' );
		$this->assertCount( 2, $linked );
		$this->assertSame( array( 'release', $link ), $linked[0], 'The video links to its catch.' );
		$this->assertStringStartsWith( 'release', $linked[1][0] );
		$this->assertSame( $link, $linked[1][1], 'Its poster, placed as a photo, links to the video\'s catch.' );
	}

	/**
	 * A catch caught in a fishing session on its date, a walleye unless the fields say otherwise.
	 *
	 * @param int                  $session_id The session.
	 * @param array<string, mixed> $fields     Its fields, as Catches::create() takes them.
	 * @param bool                 $published  Whether it's published, or a draft.
	 * @return int The catch's ID.
	 */
	private function catch_in( int $session_id, array $fields = array(), bool $published = true ): int {
		$catch_id = Catches::create(
			$fields + array(
				'species'    => 'Walleye',
				'local_date' => '2026-12-11',
			)
		);
		$this->assertIsInt( $catch_id );
		$this->assertTrue( Sessions::add_catches( $session_id, array( $catch_id ) ) );
		if ( $published ) {
			$this->assertTrue( Catches::publish( $catch_id ) );
		}

		return $catch_id;
	}

	/**
	 * The catch each photo and video in a story links to in the photo viewer, in the story's order.
	 *
	 * @param DOMElement $story The story.
	 * @return array<int, array{0: string, 1: array{0: string, 1: string}|null}> Each photo's or
	 *         video's name (see file_shown()), and its link's address and words, or null for none.
	 */
	private function catch_links( DOMElement $story ): array {
		$links = array();
		foreach ( $this->find( $story, './/button[' . $this->has_class( 'creel-story-open' ) . ']/img | .//*[' . $this->has_class( 'creel-media-item' ) . ']//img | .//video' ) as $shown ) {
			$links[] = array(
				$this->file_shown( $shown ),
				$shown->hasAttribute( 'data-creel-catch-link' ) ? array( $shown->getAttribute( 'data-creel-catch-link' ), $shown->getAttribute( 'data-creel-catch-text' ) ) : null,
			);
		}

		return $links;
	}

	/**
	 * Adds photos to a fishing session through creel's uploader, as the signed-in user, named
	 * story-photo-1.jpg and on, each a photo of its own.
	 *
	 * @param int $session_id The session.
	 * @param int $count      How many.
	 * @return int[] Their attachment IDs, in order.
	 */
	private function photos_of( int $session_id, int $count ): array {
		$photos = array();
		for ( $number = 1; $number <= $count; $number++ ) {
			$photos[] = $this->add_file_to( Sample_Image::jpeg( 120, 90 )->with_image_id( sprintf( '%032X', $number ) )->bytes(), "story-photo-{$number}.jpg", $session_id );
		}

		return $photos;
	}

	/**
	 * A [gallery] of photos, as the classic editor's Add Media writes it.
	 *
	 * @param int[] $photos The photos' attachment IDs, in order.
	 */
	private function gallery( array $photos ): string {
		return '[gallery ids="' . implode( ',', $photos ) . '"]';
	}

	/**
	 * Saves a fishing session's story.
	 *
	 * @param int    $session_id The session.
	 * @param string $story      The story.
	 */
	private function tell_story( int $session_id, string $story ): void {
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );
	}

	/**
	 * The story on a fishing session's page, as the signed-in user gets it: its Notes section.
	 *
	 * @param int $session_id The session.
	 * @return DOMElement The section.
	 */
	private function story( int $session_id ): DOMElement {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->section( 'notes', $this->request_page( get_permalink( $session_id ) )['html'] ), LIBXML_NOERROR | LIBXML_NOWARNING );

		return $this->find( $document->documentElement, '//div[' . $this->has_class( 'wp-block-creel-notes' ) . ']' )[0]; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}

	/**
	 * The story's galleries drawn as a big photo and strip, in order.
	 *
	 * @param DOMElement $story The story.
	 * @return array<int, DOMElement>
	 */
	private function galleries( DOMElement $story ): array {
		return $this->find( $story, './/div[' . $this->has_class( 'creel-media' ) . ']' );
	}

	/**
	 * A gallery's photos, as its big photo holds them, in order.
	 *
	 * @param DOMElement $gallery The gallery.
	 * @return array<int, DOMElement>
	 */
	private function frame_items( DOMElement $gallery ): array {
		return $this->find( $gallery, './/*[' . $this->has_class( 'creel-media-frame' ) . ']//*[' . $this->has_class( 'creel-media-item' ) . ']' );
	}

	/**
	 * A gallery's big photo's edges, the ‹ then the ›.
	 *
	 * @param DOMElement $gallery The gallery.
	 * @return array<int, DOMElement>
	 */
	private function edges( DOMElement $gallery ): array {
		return $this->find( $gallery, './/*[' . $this->has_class( 'creel-media-frame' ) . ']//button[' . $this->has_class( 'creel-media-edge' ) . ']' );
	}

	/**
	 * A gallery's strip's squares, in order.
	 *
	 * @param DOMElement $gallery The gallery.
	 * @return array<int, DOMElement>
	 */
	private function squares( DOMElement $gallery ): array {
		return $this->find( $gallery, './/ul[' . $this->has_class( 'creel-media-strip' ) . ']/li/button[' . $this->has_class( 'creel-media-pick' ) . ']' );
	}

	/**
	 * A gallery's strip's "+N" squares, in order.
	 *
	 * @param DOMElement $gallery The gallery.
	 * @return array<int, DOMElement>
	 */
	private function more_squares( DOMElement $gallery ): array {
		return $this->find( $gallery, './/ul[' . $this->has_class( 'creel-media-strip' ) . ']/li/button[' . $this->has_class( 'creel-media-more' ) . ']' );
	}

	/**
	 * An element as HTML, to check where things sit in it.
	 *
	 * @param DOMElement $element The element.
	 */
	private function html_of( DOMElement $element ): string {
		return (string) $element->ownerDocument->saveHTML( $element ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
	}
}
