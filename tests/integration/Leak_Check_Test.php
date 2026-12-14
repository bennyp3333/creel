<?php
/**
 * The leak check: no public output holds what the angler keeps to themselves.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Locations;
use Creel\Position;
use Creel\Sessions;
use Creel\Species;

/**
 * Seeds a journal holding every kind of private data creel keeps, then requests every public
 * output, logged out and then signed in as the owner, and checks that none holds an exact
 * position (except the one Exact catch's own page), a private note, anything unpublished or a
 * location the public doesn't see, and that a catch's photos show only where the catch does. No
 * stored file may say where it was taken.
 *
 * Later parts of creel extend it in two places: seed_journal() for a new kind of private data
 * (media, gear, sessions…), and public_outputs() for a new public output (the Map and Catches
 * pages, species pages…). Every REST route is crawled by itself.
 *
 * The positions here are made up, out at sea.
 */
final class Leak_Check_Test extends Journal_Test_Case {

	/**
	 * What no public output may hold, by what it is: a pattern matching it as any output would
	 * write it, whatever its case.
	 *
	 * @var array<string, string>
	 */
	private array $secrets = array();

	/**
	 * The secrets an output may hold, by the output's name: the Exact catch's own page its position,
	 * and a feed asked for at an unpublished catch's address that address.
	 *
	 * @var array<string, string[]>
	 */
	private array $may_hold = array();

	/**
	 * The published catches, by name.
	 *
	 * @var array<string, int>
	 */
	private array $published = array();

	/**
	 * The catches that aren't published, by name.
	 *
	 * @var array<string, int>
	 */
	private array $unpublished = array();

	/**
	 * Each seeded catch's photo, by the catch's name.
	 *
	 * @var array<string, int>
	 */
	private array $photos = array();

	/**
	 * The seeded locations, by name.
	 *
	 * @var array<string, int>
	 */
	private array $locations = array();

	/**
	 * The published fishing sessions, by name.
	 *
	 * @var array<string, int>
	 */
	private array $published_sessions = array();

	/**
	 * The fishing sessions that aren't published, by name.
	 *
	 * @var array<string, int>
	 */
	private array $unpublished_sessions = array();

	/**
	 * Each seeded session's photo, by the session's name.
	 *
	 * @var array<string, int>
	 */
	private array $session_photos = array();

	/**
	 * The page listing fishing sessions that the owner built.
	 *
	 * @var int
	 */
	private int $session_list_page;

	/**
	 * A species no catch has, as the species picker adds them.
	 *
	 * @var int
	 */
	private int $unused_species;

	/**
	 * The page listing catches that the owner built.
	 *
	 * @var int
	 */
	private int $list_page;

	/**
	 * The angler, who owns the journal.
	 *
	 * @var int
	 */
	private int $owner;

	public function test_no_public_output_holds_private_data(): void {
		$this->seed_journal();
		$this->assertNoStoredFileSaysWhereItWasTaken();
		$outputs = $this->public_outputs();
		foreach ( $this->may_hold as $output => $secrets ) {
			$this->assertArrayHasKey( $output, $outputs, 'Only an output can hold a secret.' );
			foreach ( $secrets as $secret ) {
				$this->assertArrayHasKey( $secret, $this->secrets, "{$output} may hold only a secret." );
			}
		}

		wp_set_current_user( 0 );
		$public = array();
		foreach ( $outputs as $name => $output ) {
			$response = $this->request( $output );
			$this->assertNothingPrivateIn( $response['body'], $name, 'logged out' );
			foreach ( $output['shows'] ?? array() as $expected ) {
				$this->assertStringContainsString( $expected, $response['body'], "{$name} should show {$expected}: the check has to reach the journal." );
			}
			if ( 200 === $response['status'] && empty( $output['preview'] ) ) {
				$public[] = $name;
			}
		}

		// Signed in, the owner gets the same public outputs. What visitors can't get, such as an
		// editor route, isn't a public output, and nor is the preview an editor gets at the address
		// of a catch that isn't published.
		wp_set_current_user( $this->owner );
		foreach ( $public as $name ) {
			$this->assertNothingPrivateIn( $this->request( $outputs[ $name ] )['body'], $name, 'signed in as the owner' );
		}
	}

	/**
	 * Seeds a journal holding every kind of private data creel keeps, and notes what no public
	 * output may hold. Later parts of creel add their private data here.
	 */
	private function seed_journal(): void {
		$this->owner = $this->sign_in_as( 'administrator' );
		// Sites made before WordPress 6.4 still give each file a page of its own.
		update_option( 'wp_attachment_pages_enabled', 1 );
		$this->set_privacy(
			array(
				'default_level'     => 'exact',
				'exact_period_days' => 30,
				'fade_to'           => 'approximate',
			)
		);

		// Locations: one the public sees, and the ones it doesn't. A Hidden location's name and
		// description are kept off the site, and so is a location whose catches are all unpublished
		// or hide where they were made.
		$this->seed_location( 'Breakwater Light' );
		$this->seed_location( 'Hushwater Pond', 'hidden', 'Past the beaver dam, by the old culvert.' );
		$this->secrets['a Hidden location\'s name']        = $this->pattern_for( 'hushwater' );
		$this->secrets['a Hidden location\'s description'] = $this->pattern_for( 'beaver dam' );
		foreach ( array(
			'Driftwood Cove'  => 'the Draft catch\'s location',
			'Tidewrack Flats' => 'the Trashed catch\'s location',
			'Gullwing Shoal'  => 'the Hidden catch\'s location',
		) as $name => $secret ) {
			$this->seed_location( $name );
			$this->secrets[ $secret ] = $this->pattern_for( strtok( $name, ' ' ) );
		}

		// A species no catch has, as the species picker adds them. Until a published catch has
		// it, none of its names shows.
		$this->unused_species = Species::create(
			array(
				'name'            => 'Glimmerfin Darter',
				'scientific_name' => 'Etheostoma glimmerum',
				'other_names'     => array( 'Lanternback' ),
			)
		);

		$this->secrets['an unused species\' name']            = $this->pattern_for( 'glimmerfin' );
		$this->secrets['an unused species\' scientific name'] = $this->pattern_for( 'etheostoma' );
		$this->secrets['an unused species\' other name']      = $this->pattern_for( 'lanternback' );

		// A catch at each privacy level. The site's default is Exact, so the others set their own.
		$this->seed_catch(
			'Exact',
			array(
				'position' => new Position( 12.3451357, -45.6781357 ),
				'location' => $this->locations['Breakwater Light'],
			)
		);
		$this->seed_catch(
			'Approximate',
			array(
				'privacy_level' => 'approximate',
				'position'      => new Position( 13.5791357, -46.8021357 ),
			)
		);
		$this->seed_catch(
			'Location name only',
			array(
				'privacy_level' => 'location_name',
				'position'      => new Position( 14.2461357, -47.1351357 ),
			)
		);
		$this->seed_catch(
			'Hidden',
			array(
				'privacy_level' => 'hidden',
				'position'      => new Position( 15.9751357, -48.6421357 ),
				'location'      => $this->locations['Gullwing Shoal'],
			)
		);
		// Published at a Hidden location, so it's Hidden too.
		$this->seed_catch(
			'At a Hidden location',
			array(
				'position' => new Position( 19.4831357, -41.2591357 ),
				'location' => $this->locations['Hushwater Pond'],
			)
		);
		// Past its exact period, so it has faded to Approximate.
		$this->seed_catch(
			'Faded',
			array(
				'local_date' => wp_date( 'Y-m-d', strtotime( '-31 days' ) ),
				'position'   => new Position( 16.1591357, -44.7531357 ),
			)
		);

		// Catches that aren't published: nothing of them is public.
		$this->seed_catch(
			'Draft',
			array(
				'species'  => 'Sturgeon',
				'title'    => 'Not ready to share',
				'position' => new Position( 17.3691357, -43.1471357 ),
				'location' => $this->locations['Driftwood Cove'],
			),
			'draft'
		);
		$this->seed_catch(
			'Trashed',
			array(
				'species'  => 'Muskellunge',
				'title'    => 'Deleted by mistake',
				'position' => new Position( 18.7411357, -42.9631357 ),
				'location' => $this->locations['Tidewrack Flats'],
			),
			'trash'
		);

		// Fishing sessions: one with catches at the location the public sees (the Hidden catch among
		// them, which it leaves out), one at a Hidden location, and ones that aren't published, at
		// locations the public doesn't see.
		$this->seed_session(
			'Published',
			array( 'location' => $this->locations['Breakwater Light'] ),
			array( $this->published['Exact'], $this->published['Hidden'] ),
			new Position( 21.6141357, -38.2971357 )
		);
		$this->seed_session(
			'At a Hidden location',
			array( 'location' => $this->locations['Hushwater Pond'] ),
			array( $this->published['At a Hidden location'] ),
			new Position( 22.8521357, -37.5381357 )
		);
		$this->seed_session(
			'Draft',
			array(
				'title'    => 'Unshared session',
				'location' => $this->locations['Driftwood Cove'],
			),
			array(),
			new Position( 23.4071357, -36.9141357 ),
			'draft'
		);
		$this->seed_session(
			'Trashed',
			array(
				'title'    => 'Session deleted by mistake',
				'location' => $this->locations['Tidewrack Flats'],
			),
			array(),
			new Position( 24.1931357, -35.6721357 ),
			'trash'
		);

		// The only list of catches so far: a page the owner builds with a query loop and creel's blocks.
		$this->list_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my catches',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--><!-- wp:creel/catch-facts /--><!-- wp:creel/photos-and-videos /--><!-- wp:creel/notes /--><!-- wp:creel/fishing-session /--><!-- wp:creel/map {"source":"catch"} /--><!-- wp:creel/map /--><!-- wp:post-terms {"term":"creel_location"} /--><!-- /wp:post-template --></div><!-- /wp:query -->'
					// And the locations, as WordPress's blocks list a taxonomy's terms.
					. '<!-- wp:tag-cloud {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location","displayAsDropdown":true} /-->'
					. '<!-- wp:terms-query {"termQuery":{"perPage":10,"taxonomy":"creel_location","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- wp:term-description /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->',
			)
		);

		// And of sessions.
		$this->session_list_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my sessions',
				'post_content' => '<!-- wp:query {"queryId":2,"query":{"postType":"creel_session","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--><!-- wp:creel/session-details /--><!-- wp:creel/notes /--><!-- wp:creel/fishing-session /--><!-- wp:post-terms {"term":"creel_location"} /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		$this->assertNoCellLooksLikeAPosition();
		wp_set_current_user( 0 );
	}

	/**
	 * Every public output of the journal, by name: what visitors, feed readers, search engines and
	 * other sites can request. Later parts of creel add their outputs here. REST routes need no
	 * entry: every route WordPress serves is requested, with every seeded record.
	 *
	 * Each output is one of page, feed, sitemaps (an index, crawled) or rest (a route, with
	 * params), and what it shows when the check reaches the journal. One marked preview is the
	 * address of something unpublished, where editors get a preview and visitors get nothing. One
	 * marked guessed is a route whose parts were filled in with values it may not take.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function public_outputs(): array {
		$titles         = array_map( 'get_the_title', array_values( $this->published ) );
		$addresses      = array_map( 'get_permalink', array( ...array_values( $this->published ), ...array_values( $this->published_sessions ) ) );
		$every_catch    = $this->seeded_catches();
		$session_titles = array_map( 'get_the_title', array_values( $this->published_sessions ) );

		$outputs = array(
			'the home page'                => array( 'page' => home_url( '/' ) ),
			'search results'               => array(
				'page'  => home_url( '/?s=breakline' ),
				'shows' => $titles,
			),
			'the page listing catches'     => array(
				'page'  => get_permalink( $this->list_page ),
				'shows' => $titles,
			),
			'the catches, by address'      => array(
				'page'  => home_url( '/?post_type=' . Catches::POST_TYPE ),
				'shows' => $titles,
			),
			'the page listing sessions'    => array(
				'page'  => get_permalink( $this->session_list_page ),
				'shows' => $session_titles,
			),
			'the sessions, by address'     => array(
				'page'  => home_url( '/?post_type=' . Sessions::POST_TYPE ),
				'shows' => $session_titles,
			),
			'the owner\'s author page'     => array( 'page' => get_author_posts_url( $this->owner ) ),
			'the owner\'s author feed'     => array( 'feed' => get_author_feed_link( $this->owner ) ),
			'the main feed'                => array( 'feed' => home_url( '/feed/' ) ),
			'the main feed in Atom'        => array( 'feed' => home_url( '/feed/atom/' ) ),
			'the comments feed'            => array( 'feed' => home_url( '/comments/feed/' ) ),
			'the search feed'              => array(
				'feed'  => home_url( '/?s=breakline&feed=rss2' ),
				'shows' => $titles,
			),
			'the sitemaps'                 => array(
				'sitemaps' => home_url( '/wp-sitemap.xml' ),
				'shows'    => $addresses,
			),
			'the search route'             => array(
				'rest'   => '/wp/v2/search',
				'params' => array( 'search' => 'breakline' ),
			),
			'the search route for catches' => array(
				'rest'   => '/wp/v2/search',
				'params' => array( 'subtype' => Catches::POST_TYPE ),
			),
			'the search route for terms'   => array(
				'rest'   => '/wp/v2/search',
				'params' => array( 'type' => 'term' ),
			),
		);
		foreach ( array( 'rss2', 'atom', 'rss', 'rdf' ) as $format ) {
			$outputs[ "the catches' feed ({$format})" ]  = array(
				'feed'  => home_url( '/?post_type=' . Catches::POST_TYPE . '&feed=' . $format ),
				'shows' => $titles,
			);
			$outputs[ "the sessions' feed ({$format})" ] = array(
				'feed'  => home_url( '/?post_type=' . Sessions::POST_TYPE . '&feed=' . $format ),
				'shows' => $session_titles,
			);
		}

		foreach ( $this->published_sessions + $this->unpublished_sessions as $name => $session_id ) {
			$published = isset( $this->published_sessions[ $name ] );
			$session   = array(
				'shows'   => $published ? array( get_the_title( $session_id ) ) : array(),
				'preview' => ! $published,
			);

			$outputs[ "the {$name} session's page" ]          = array( 'page' => get_permalink( $session_id ) ) + $session;
			$outputs[ "the {$name} session's embed card" ]    = array( 'page' => get_post_embed_url( $session_id ) ) + $session;
			$outputs[ "the {$name} session's embed route" ]   = array(
				'rest'   => '/oembed/1.0/embed',
				'params' => array( 'url' => get_permalink( $session_id ) ),
			) + $session;
			$outputs[ "the {$name} session's comments feed" ] = array( 'feed' => add_query_arg( 'feed', 'rss2', get_permalink( $session_id ) ) ) + $session;
			$outputs[ "the {$name} session's photo's page" ]  = array( 'page' => get_attachment_link( $this->session_photos[ $name ] ) );
			if ( ! $published ) {
				// Asked for at its address, a feed links back to what was asked for.
				$this->may_hold[ "the {$name} session's comments feed" ] = array( "the {$name} session's address" );
				continue;
			}

			// A published session's photo shows on its own page, and its embed card's cover.
			$outputs[ "the {$name} session's photo's page" ]['shows'] = array( sanitize_title( $name ) . '-session-photo' );
			foreach ( array( 'photo\'s page', 'embed card', 'embed route' ) as $output ) {
				$this->may_hold[ "the {$name} session's {$output}" ][] = "the {$name} session's photo";
			}
		}
		// The Published session shows its story and its location, and a catch of it links back to it.
		array_push( $outputs['the Published session\'s page']['shows'], 'Breakwater Light', 'story of the Published session' );
		$outputs['the Exact catch\'s page']['shows'][] = get_the_title( $this->published_sessions['Published'] );

		foreach ( $every_catch as $name => $catch_id ) {
			$published = isset( $this->published[ $name ] );
			$catch     = array(
				'shows'   => $published ? array( get_the_title( $catch_id ) ) : array(),
				'preview' => ! $published,
			);

			$outputs[ "the {$name} catch's page" ]          = array( 'page' => get_permalink( $catch_id ) ) + $catch;
			$outputs[ "the {$name} catch's embed card" ]    = array( 'page' => get_post_embed_url( $catch_id ) ) + $catch;
			$outputs[ "the {$name} catch's embed route" ]   = array(
				'rest'   => '/oembed/1.0/embed',
				'params' => array( 'url' => get_permalink( $catch_id ) ),
			) + $catch;
			$outputs[ "the {$name} catch's comments feed" ] = array( 'feed' => add_query_arg( 'feed', 'rss2', get_permalink( $catch_id ) ) ) + $catch;
			$outputs[ "the {$name} catch's photo's page" ]  = array( 'page' => get_attachment_link( $this->photos[ $name ] ) );
			if ( ! $published ) {
				// Asked for at its address, a feed links back to what was asked for.
				$this->may_hold[ "the {$name} catch's comments feed" ] = array( "the {$name} catch's address" );
				continue;
			}

			// A published catch's photos show where the catch does: its page, its embed card's cover
			// and the list. Nowhere else lists them, such as WordPress's media route.
			$outputs[ "the {$name} catch's page" ]['shows'][] = sanitize_title( $name ) . '-catch-photo';
			foreach ( array( 'page', 'embed card', 'embed route', 'photo\'s page' ) as $output ) {
				$this->may_hold[ "the {$name} catch's {$output}" ][] = "the {$name} catch's photo";
			}
			// WordPress's pages route draws the list as well.
			foreach ( array( 'the page listing catches', 'GET /wp/v2/pages', "GET /wp/v2/pages/{$this->list_page}" ) as $output ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
		}
		// The check finds what pages hold: the Exact catch's page shows its position.
		$outputs['the Exact catch\'s page']['shows'][] = $this->degrees_as_written( Catches::position( $this->published['Exact'] )->latitude );

		// The location the public sees is shown where its catch is, and listed; the others are not
		// found at any address.
		$outputs['the Exact catch\'s page']['shows'][]  = 'Breakwater Light';
		$outputs['the page listing catches']['shows'][] = 'Breakwater Light';
		$outputs['the sitemaps']['shows'][]             = get_term_link( $this->locations['Breakwater Light'] );
		foreach ( $this->locations as $name => $location_id ) {
			$seen = 'Breakwater Light' === $name;
			$slug = get_term( $location_id )->slug;
			// A feed the public doesn't see is a "not found" page.
			$feed = $seen ? 'feed' : 'page';

			$outputs[ "the {$name} location's page" ]                  = array(
				'page'  => get_term_link( $location_id ),
				'shows' => $seen ? array( $name ) : array(),
			);
			$outputs[ "the {$name} location's feed" ]                  = array(
				$feed   => get_term_feed_link( $location_id, Locations::TAXONOMY ),
				'shows' => $seen ? array( get_the_title( $this->published['Exact'] ) ) : array(),
			);
			$outputs[ "the {$name} location's page, by address" ]      = array( 'page' => home_url( '/?' . Locations::TAXONOMY . '=' . $slug ) );
			$outputs[ "the {$name} location's feed, by address" ]      = array( $feed => home_url( '/?' . Locations::TAXONOMY . '=' . $slug . '&feed=rss2' ) );
			$outputs[ "the {$name} location's page, by its taxonomy" ] = array( 'page' => home_url( '/?taxonomy=' . Locations::TAXONOMY . '&term=' . $slug ) );
		}

		foreach ( $this->rest_routes_filled_in() as $route ) {
			foreach ( array(
				''              => array(),
				'?context=edit' => array( 'context' => 'edit' ),
			) as $query => $params ) {
				$outputs[ "GET {$route}{$query}" ] = array(
					'rest'    => $route,
					'params'  => $params,
					'guessed' => true,
				);
			}
		}
		$this->assertArrayHasKey( 'GET /wp/v2/catches/' . $this->published['Exact'], $outputs, 'The REST crawl should fill in routes with the seeded records.' );
		$this->assertArrayHasKey( 'GET /wp/v2/sessions/' . $this->published_sessions['Published'], $outputs, 'The REST crawl should fill in routes with the seeded sessions.' );

		return $outputs;
	}

	/**
	 * Adds a catch to the journal, with a private note, and notes its secrets.
	 *
	 * @param string               $name   What the catch is, such as Exact.
	 * @param array<string, mixed> $fields Its fields, as Catches::create() takes them.
	 * @param string               $status publish, draft or trash.
	 */
	private function seed_catch( string $name, array $fields, string $status = 'publish' ): void {
		$fields  += array(
			'species'      => 'Walleye',
			'local_date'   => wp_date( 'Y-m-d' ),
			'title'        => "{$name} walleye",
			'notes'        => "Public notes on the {$name} catch: worked the breakline at first light.",
			'private_note' => 'Parked behind the old mill.',
		);
		$catch_id = Catches::create( $fields );
		$this->assertIsInt( $catch_id );
		// A photo through creel's uploader, saying where it was taken: where the catch was made.
		$photo_name = sanitize_title( $name ) . '-catch-photo';
		$uploaded   = $this->upload_file(
			Sample_Image::jpeg( 400, 200 )->taken( '2025:06:14 06:32:10', '47', '-05:00' )->at( $fields['position']->latitude, $fields['position']->longitude )->bytes(),
			$photo_name . '.jpg',
			array( 'record' => $catch_id )
		);
		$this->assertSame( 200, $uploaded->get_status(), "The {$name} catch's photo should upload." );
		$this->photos[ $name ]                        = $uploaded->get_data()['added']['attachment'];
		$this->secrets[ "the {$name} catch's photo" ] = $this->pattern_for( $photo_name );
		if ( 'draft' !== $status ) {
			$this->assertTrue( Catches::publish( $catch_id ) );
		}
		if ( 'trash' === $status ) {
			wp_trash_post( $catch_id );
		}

		$this->secrets['a private note']                  = $this->pattern_for( 'behind the old mill' );
		$this->secrets[ "the {$name} catch's latitude" ]  = $this->pattern_for( $this->degrees_as_written( $fields['position']->latitude ) );
		$this->secrets[ "the {$name} catch's longitude" ] = $this->pattern_for( $this->degrees_as_written( $fields['position']->longitude ) );
		if ( 'publish' === $status ) {
			$this->published[ $name ] = $catch_id;
		} else {
			$this->unpublished[ $name ]                     = $catch_id;
			$this->secrets[ "the {$name} catch's title" ]   = $this->pattern_for( $fields['title'] );
			$this->secrets[ "the {$name} catch's notes" ]   = $this->pattern_for( "notes on the {$name} catch" );
			$this->secrets[ "the {$name} catch's species" ] = $this->pattern_for( $fields['species'] );
			// Its address, such as ?p=12 or ?post_type=creel_catch&p=12, and its REST route.
			$this->secrets[ "the {$name} catch's address" ] = "@[?&]p={$catch_id}(?!\\d)@";
			$this->secrets[ "the {$name} catch's route" ]   = "@/catches/{$catch_id}(?!\\d)@";
		}
		if ( 'Exact' === $name ) {
			$this->may_hold['the Exact catch\'s page'] = array( 'the Exact catch\'s latitude', 'the Exact catch\'s longitude' );
		}
	}

	/**
	 * Adds a fishing session to the journal, dated today, with a private note and a photo, and notes
	 * its secrets.
	 *
	 * @param string               $name     What the session is, such as Published.
	 * @param array<string, mixed> $fields   Its fields, as Sessions::create() takes them.
	 * @param int[]                $catches  The catches it holds.
	 * @param Position             $photo_at Where its photo says it was taken.
	 * @param string               $status   publish, draft or trash.
	 */
	private function seed_session( string $name, array $fields, array $catches, Position $photo_at, string $status = 'publish' ): void {
		$fields    += array(
			'local_date'   => wp_date( 'Y-m-d' ),
			'start_time'   => '06:00',
			'end_time'     => '11:30',
			'story'        => "The story of the {$name} session: worked the breakline as the fog lifted.",
			'private_note' => 'Left the spare reel in the truck.',
		);
		$session_id = Sessions::create( $fields );
		$this->assertIsInt( $session_id );
		if ( $catches ) {
			$this->assertTrue( Sessions::add_catches( $session_id, $catches ) );
		}
		// A photo through creel's uploader, saying where it was taken.
		$photo_name = sanitize_title( $name ) . '-session-photo';
		$uploaded   = $this->upload_file(
			Sample_Image::jpeg( 400, 200 )->taken( '2025:06:15 07:12:40', '47', '-05:00' )->at( $photo_at->latitude, $photo_at->longitude )->bytes(),
			$photo_name . '.jpg',
			array( 'record' => $session_id )
		);
		$this->assertSame( 200, $uploaded->get_status(), "The {$name} session's photo should upload." );
		$this->session_photos[ $name ]                              = $uploaded->get_data()['added']['attachment'];
		$this->secrets[ "the {$name} session's photo" ]             = $this->pattern_for( $photo_name );
		$this->secrets[ "the {$name} session's photo's latitude" ]  = $this->pattern_for( $this->degrees_as_written( $photo_at->latitude ) );
		$this->secrets[ "the {$name} session's photo's longitude" ] = $this->pattern_for( $this->degrees_as_written( $photo_at->longitude ) );
		if ( 'draft' !== $status ) {
			$this->assertTrue( Sessions::publish( $session_id ) );
		}
		if ( 'trash' === $status ) {
			wp_trash_post( $session_id );
		}

		$this->secrets['a session\'s private note'] = $this->pattern_for( 'spare reel' );
		if ( 'publish' === $status ) {
			$this->published_sessions[ $name ] = $session_id;
			return;
		}
		$this->unpublished_sessions[ $name ]            = $session_id;
		$this->secrets[ "the {$name} session's title" ] = $this->pattern_for( $fields['title'] );
		$this->secrets[ "the {$name} session's story" ] = $this->pattern_for( "story of the {$name} session" );
		// Its address, such as ?p=12 or ?post_type=creel_session&p=12, and its REST route.
		$this->secrets[ "the {$name} session's address" ] = "@[?&]p={$session_id}(?!\\d)@";
		$this->secrets[ "the {$name} session's route" ]   = "@/sessions/{$session_id}(?!\\d)@";
	}

	/**
	 * Adds a location to the journal.
	 *
	 * @param string $name        Its name.
	 * @param string $level       Its own privacy level, or '' to go by the site's default.
	 * @param string $description Its description.
	 */
	private function seed_location( string $name, string $level = '', string $description = '' ): void {
		$location_id = Locations::create(
			$name,
			array(
				'privacy_level' => $level,
				'description'   => $description,
			)
		);
		$this->assertIsInt( $location_id );
		$this->locations[ $name ] = $location_id;
	}

	/**
	 * Every seeded catch, published or not, by name.
	 *
	 * @return array<string, int>
	 */
	private function seeded_catches(): array {
		return $this->published + $this->unpublished;
	}

	/**
	 * A pattern matching some text, whatever its case.
	 *
	 * @param string $text The text.
	 */
	private function pattern_for( string $text ): string {
		return '@' . preg_quote( $text, '@' ) . '@i';
	}

	/**
	 * How a position's latitude or longitude starts wherever it's written: its whole degrees and
	 * three decimals (about 100 m), without its sign. The made-up positions have a 1 as their fourth
	 * decimal, so a position rounded to three decimals or more is found too. An output that writes
	 * positions some other way, such as in degrees and minutes, adds that form to the secrets.
	 *
	 * @param float $degrees The latitude or longitude.
	 */
	private function degrees_as_written( float $degrees ): string {
		return sprintf( '%.3f', floor( abs( $degrees ) * 1000 ) / 1000 );
	}

	/**
	 * Asserts that no cell the pages may show starts with a position's digits, so a cell is never
	 * taken for a leaked position.
	 */
	private function assertNoCellLooksLikeAPosition(): void {
		foreach ( $this->seeded_catches() as $name => $catch_id ) {
			$cell = (string) wp_json_encode( Catches::cell( $catch_id )?->bounds() );
			foreach ( $this->secrets as $secret => $pattern ) {
				$this->assertSame( 0, preg_match( $pattern, $cell ), "The {$name} catch's cell holds the digits of {$secret}: pick another made-up position." );
			}
		}
	}

	/**
	 * Asserts that no file in the uploads folder says where it was taken: creel strips every
	 * stored copy of every photo, so a file someone finds by its address leaks nothing either.
	 */
	private function assertNoStoredFileSaysWhereItWasTaken(): void {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( wp_upload_dir()['basedir'], FilesystemIterator::SKIP_DOTS ) );
		$found = 0;
		foreach ( $files as $file ) {
			$exif = @exif_read_data( $file->getPathname(), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
			$this->assertArrayNotHasKey( 'GPS', (array) $exif, $file->getFilename() . ' says where it was taken.' );
			++$found;
		}
		$this->assertGreaterThanOrEqual( count( $this->photos ), $found, 'The check has to reach the stored files.' );
	}

	/**
	 * Every GET route WordPress's REST API serves, with its parts filled in wherever the route takes
	 * them: each seeded record, the owner, and creel's types, blocks and layouts.
	 *
	 * @return string[] The routes to request.
	 */
	private function rest_routes_filled_in(): array {
		$sessions = array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) );
		$values   = array_map( 'strval', array( ...array_values( $this->published ), ...array_values( $this->unpublished ), ...$sessions, ...array_values( $this->photos ), ...array_values( $this->session_photos ), $this->list_page, $this->session_list_page, $this->owner ) );
		foreach ( $sessions as $session_id ) {
			$values[] = get_post_field( 'post_name', $session_id );
		}
		foreach ( $this->seeded_catches() as $catch_id ) {
			$values[] = get_post_field( 'post_name', $catch_id );
			foreach ( wp_get_object_terms( $catch_id, Catches::SPECIES ) as $species ) {
				$values[] = (string) $species->term_id;
				$values[] = $species->slug;
			}
		}
		foreach ( array( ...array_values( $this->locations ), $this->unused_species ) as $term_id ) {
			$values[] = (string) $term_id;
			$values[] = get_term( $term_id )->slug;
		}
		foreach ( array( ...get_post_types(), ...get_taxonomies() ) as $type ) {
			if ( str_starts_with( $type, 'creel_' ) ) {
				$values[] = $type;
			}
		}
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $block ) {
			if ( str_starts_with( $block, 'creel/' ) ) {
				$values[] = $block;
			}
		}
		foreach ( array_keys( WP_Block_Templates_Registry::get_instance()->get_all_registered() ) as $template ) {
			if ( str_starts_with( $template, 'creel//' ) ) {
				$values[] = $template;
				$values[] = get_stylesheet() . '//' . substr( $template, strlen( 'creel//' ) );
			}
		}
		$values = array_values( array_unique( array_filter( $values ) ) );

		// A route's parts are named groups, such as (?P<id>[\d]+), which may hold groups of their own.
		$part   = '/\(\?P<\w+>((?:\\\\.|[^()\\\\]|\((?1)\))*)\)/';
		$routes = array();
		foreach ( rest_get_server()->get_routes() as $route => $handlers ) {
			if ( ! array_filter( $handlers, static fn( array $handler ): bool => ! empty( $handler['methods']['GET'] ) ) ) {
				continue;
			}

			preg_match_all( $part, $route, $parts );
			$values_per_part = array();
			foreach ( $parts[1] as $pattern ) {
				$values_per_part[] = array_values( array_filter( $values, static fn( string $value ): bool => 1 === preg_match( '@^(?:' . $pattern . ')$@', $value ) ) );
			}
			if ( in_array( array(), $values_per_part, true ) ) {
				continue;
			}

			// Each value a part takes is tried at least once, with the other parts taking theirs in turn.
			$rounds = $values_per_part ? max( array_map( 'count', $values_per_part ) ) : 1;
			for ( $round = 0; $round < $rounds; $round++ ) {
				$index  = 0;
				$filled = preg_replace_callback(
					$part,
					static function () use ( &$index, $values_per_part, $round ): string {
						$choices = $values_per_part[ $index++ ];

						return $choices[ $round % count( $choices ) ];
					},
					$route
				);
				if ( 1 === preg_match( '@^' . $route . '$@i', $filled ) ) {
					$routes[] = $filled;
				}
			}
		}

		return array_values( array_unique( $routes ) );
	}

	/**
	 * Requests one public output, as the signed-in user (or a visitor).
	 *
	 * @param array<string, mixed> $output The output, as public_outputs() gives it.
	 * @return array{status: int, body: string} The HTTP status, and what was sent.
	 */
	private function request( array $output ): array {
		if ( isset( $output['page'] ) ) {
			$page = $this->request_page( $output['page'] );

			return array(
				'status' => $page['status'],
				'body'   => $page['html'],
			);
		}
		if ( isset( $output['feed'] ) ) {
			$body = $this->request_feed( $output['feed'] );

			return array(
				'status' => is_404() ? 404 : 200,
				'body'   => $body,
			);
		}
		if ( isset( $output['sitemaps'] ) ) {
			$body = $this->request_sitemap( $output['sitemaps'] );
			preg_match_all( '#<loc>([^<]+)</loc>#', $body, $sitemaps );
			foreach ( $sitemaps[1] as $sitemap ) {
				$body .= $this->request_sitemap( html_entity_decode( $sitemap ) );
			}

			return array(
				'status' => 200,
				'body'   => $body,
			);
		}

		// A route's parts filled with values it doesn't take can make WordPress warn developers, such
		// as about an ability that doesn't exist. The warning is about the guess, not the journal.
		if ( ! empty( $output['guessed'] ) ) {
			remove_action( 'doing_it_wrong_run', array( $this, 'doing_it_wrong_run' ) );
		}
		try {
			$response = $this->rest( 'GET', $output['rest'], $output['params'] ?? array() );
			// With what it links to embedded, as a program asking with _embed gets it, and its text
			// as read (· rather than \u00b7).
			$body = (string) wp_json_encode( rest_get_server()->response_to_data( $response, true ), JSON_UNESCAPED_UNICODE );
		} finally {
			add_action( 'doing_it_wrong_run', array( $this, 'doing_it_wrong_run' ), 10, 3 );
		}

		return array(
			'status' => $response->get_status(),
			'body'   => $body,
		);
	}

	/**
	 * Asserts that an output holds nothing private, except what that output may hold.
	 *
	 * @param string $body   What the output sent.
	 * @param string $output The output's name.
	 * @param string $who    Who requested it.
	 */
	private function assertNothingPrivateIn( string $body, string $output, string $who ): void {
		// As read, whether it's written for HTML (&amp;) or JSON (\/).
		$body = html_entity_decode( str_replace( '\\/', '/', $body ), ENT_QUOTES | ENT_HTML5 );
		foreach ( $this->secrets as $secret => $pattern ) {
			if ( in_array( $secret, $this->may_hold[ $output ] ?? array(), true ) ) {
				continue;
			}
			$this->assertSame( 0, preg_match( $pattern, $body ), "{$output}, {$who}, holds {$secret}." );
		}
	}
}
