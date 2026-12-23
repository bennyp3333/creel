<?php
/**
 * The leak check: no public output holds what the angler keeps to themselves.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catch_Fields;
use Creel\Catches;
use Creel\Conditions;
use Creel\Ffmpeg;
use Creel\Gear;
use Creel\Journal_Export;
use Creel\Local_Time;
use Creel\Locations;
use Creel\Long_Story;
use Creel\Position;
use Creel\Private_Map_Screen;
use Creel\Session_Fields;
use Creel\Sessions;
use Creel\Species;
use Creel\Starting_Content;
use Creel\Sun_Moon;
use Creel\Video_File;
use Creel\Videos;
use Creel\Weather_Source;
use Creel\Web_Versions;

/**
 * Seeds a journal holding every kind of private data creel keeps, then requests every public
 * output, logged out and then signed in as the owner, and checks that none holds an exact
 * position (except the one Exact catch's own page), a private note, anything unpublished or a
 * location or species the public doesn't see, a river gauge or a Hidden catch's water, and that a catch's photos show only where the catch does. Its
 * videos, once their web versions are made or as uploaded where a clip was cleaned without ffmpeg,
 * show only on its own page, and their kept originals nowhere. Gear shows only on the Gear page, and only what's current: its shop links nowhere else.
 * No stored file may say where it was taken, and nothing of the private map leaves wp-admin.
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
	 * Each seeded catch's video, by the catch's name, where creel has ffmpeg to strip it, and the
	 * Lone catch's, cleaned without ffmpeg and played as uploaded, everywhere.
	 *
	 * @var array<string, int>
	 */
	private array $videos = array();

	/**
	 * What the Published session's story places, by the secret's name: whatever output shows the
	 * story may show them with it, as the angler put them there.
	 *
	 * @var string[]
	 */
	private array $placed_in_story = array();

	/**
	 * Where each seeded video says it was made, in each form it's written in: its latitude as its
	 * ISO 6709 text writes it, and for the clip cleaned without ffmpeg, the binary forms of
	 * telemetry too (see Sample_Video::position_forms()).
	 *
	 * @var string[]
	 */
	private array $video_positions = array();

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
	 * A page the owner built of Catch lists, one for each source and every record.
	 *
	 * @var int
	 */
	private int $catch_lists_page;

	/**
	 * A page the owner built of Session lists: the latest sessions, with and without Load more, and
	 * every session chosen.
	 *
	 * @var int
	 */
	private int $session_lists_page;

	/**
	 * The Catches page, as activation made it.
	 *
	 * @var int
	 */
	private int $catches_page;

	/**
	 * The Sessions page, as activation made it.
	 *
	 * @var int
	 */
	private int $sessions_page;

	/**
	 * The Map page, as activation made it.
	 *
	 * @var int
	 */
	private int $map_page;

	/**
	 * A page the owner built of Maps, one for each source and every record.
	 *
	 * @var int
	 */
	private int $maps_page;

	/**
	 * A species no catch has, as the species field adds them.
	 *
	 * @var int
	 */
	private int $unused_species;

	/**
	 * The species seeded with all a species holds, by name: the published catches' species, and a
	 * species only unpublished catches have.
	 *
	 * @var array<string, int>
	 */
	private array $species = array();

	/**
	 * Those species' photos, and the photos they had before them, by what they are.
	 *
	 * @var array<string, int>
	 */
	private array $species_photos = array();

	/**
	 * The page listing catches that the owner built.
	 *
	 * @var int
	 */
	private int $list_page;

	/**
	 * The seeded gear, by what it is, such as Retired.
	 *
	 * @var array<string, int>
	 */
	private array $gear = array();

	/**
	 * Each seeded gear photo, by its item's name.
	 *
	 * @var array<string, int>
	 */
	private array $gear_photos = array();

	/**
	 * The Gear page, as activation made it.
	 *
	 * @var int
	 */
	private int $gear_page;

	/**
	 * The Stats page, as activation made it.
	 *
	 * @var int
	 */
	private int $stats_page;

	/**
	 * A page holding a Stats block whose graphs count catches a day fished.
	 *
	 * @var int
	 */
	private int $a_day_fished_page;

	/**
	 * A page holding Gear cards, as a post about gear would.
	 *
	 * @var int
	 */
	private int $gear_cards_page;

	/**
	 * The angler, who owns the journal.
	 *
	 * @var int
	 */
	private int $owner;

	/**
	 * The title of the published post that mentions every published catch and session.
	 *
	 * @var string
	 */
	private string $published_post_title;

	/**
	 * A published post holding every creel block, each set to every record it can name.
	 *
	 * @var int
	 */
	private int $every_block_post;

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
			if ( isset( $output['refused'] ) ) {
				$this->assertSame( $output['refused'], $response['status'], "{$name} should be refused." );
			}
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

		$this->assertThePrivateMapHoldsWhatTheCheckLooksFor();
	}

	/**
	 * Asserts that the private map, as the owner opens it in wp-admin, holds what the check looks
	 * for on every public output: itself, and the exact position of every catch that isn't in the
	 * Trash. The check has to reach what the private map holds.
	 */
	private function assertThePrivateMapHoldsWhatTheCheckLooksFor(): void {
		wp_set_current_user( $this->owner );
		$map    = html_entity_decode( $this->catches_screen( Private_Map_Screen::PAGE ), ENT_QUOTES | ENT_HTML5 );
		$on_map = array( 'the private map' );
		foreach ( $this->seeded_catches() as $name => $catch_id ) {
			if ( 'trash' !== get_post_status( $catch_id ) ) {
				array_push( $on_map, "the {$name} catch's latitude", "the {$name} catch's longitude" );
			}
		}

		foreach ( $on_map as $secret ) {
			$this->assertSame( 1, preg_match( $this->secrets[ $secret ], $map ), "The private map should hold {$secret}: the check has to reach it." );
		}
	}

	/**
	 * Seeds a journal holding every kind of private data creel keeps, and notes what no public
	 * output may hold. Later parts of creel add their private data here.
	 */
	private function seed_journal(): void {
		$this->owner = $this->sign_in_as( 'administrator' );
		// The Catches, Sessions, Map, Gear and Stats pages, made as a fresh journal's activation makes them.
		$this->activate_fresh_journal();
		$this->catches_page = Starting_Content::catches_page();
		$this->assertGreaterThan( 0, $this->catches_page, 'Activation should make the Catches page.' );
		$this->sessions_page = Starting_Content::sessions_page();
		$this->assertGreaterThan( 0, $this->sessions_page, 'Activation should make the Sessions page.' );
		$this->gear_page = Starting_Content::gear_page();
		$this->assertGreaterThan( 0, $this->gear_page, 'Activation should make the Gear page.' );
		$this->map_page = Starting_Content::map_page();
		$this->assertGreaterThan( 0, $this->map_page, 'Activation should make the Map page.' );
		$this->stats_page = Starting_Content::stats_page();
		$this->assertGreaterThan( 0, $this->stats_page, 'Activation should make the Stats page.' );
		// Sites made before WordPress 6.4 still give each file a page of its own.
		update_option( 'wp_attachment_pages_enabled', 1 );
		$this->set_privacy(
			array(
				'default_level'     => 'exact',
				'exact_period_days' => 30,
				'fade_to'           => 'approximate',
			)
		);
		// The videos' originals are kept too, besides their web versions.
		update_option( 'creel_settings', array( 'keep_video_originals' => true ) + (array) get_option( 'creel_settings', array() ) );
		// Each catch's weather is looked up, from Open-Meteo faked, in the background jobs that make
		// the web versions: it's sent the catch's position rounded, which no output shows.
		$this->look_up_weather();
		// And its water, from the USGS faked, at a location with a gauge, sent the api.data.gov key.
		$this->look_up_gauges( 'LeakcheckApiDataGovKey0123456789abcdefgh' );
		$this->secrets['the api.data.gov key'] = $this->pattern_for( 'LeakcheckApiDataGovKey' );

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
		// Gauges: the one the public sees, the Exact catch's, and a Hidden catch's and a Hidden
		// location's. No gauge's name or ID shows anywhere, nor a Hidden catch's water: the tiles,
		// and so the credit, show only where the Exact catch's panel or its session's does, and never
		// two catches'.
		foreach ( array(
			'Breakwater Light' => 'USGS-99990001',
			'Gullwing Shoal'   => 'USGS-99990002',
			'Hushwater Pond'   => 'USGS-99990002',
		) as $name => $gauge ) {
			$this->assertTrue(
				Locations::update(
					$this->locations[ $name ],
					array(
						'gauge' => array(
							'id'   => $gauge,
							'name' => Fake_Usgs::GAUGES[ $gauge ][0],
						),
					)
				)
			);
		}
		$this->secrets['a gauge\'s ID']          = '@9999000[12]@';
		$this->secrets['the gauge\'s name']      = $this->pattern_for( 'millbrook' );
		$this->secrets['a Hidden gauge\'s name'] = $this->pattern_for( 'stony ford' );
		$this->secrets['a catch\'s water']       = '@creel-icon-(?:flow|level|water-temperature)\b|Water data: U\.S\. Geological Survey@i';
		$this->secrets['two catches\' water']    = '@creel-icon-flow\b.*creel-icon-flow\b@is';

		// A species no catch has, as the species field adds them. Until a published catch has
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

		// The published catches' species, with everything a species holds, which its page shows,
		// and a species only the Draft catch has: none of it shows, its photo included, until a
		// catch of it is published.
		$this->seed_species( 'Walleye', 'Sander vitreus', 'Marble Eye', 'Feeds along the breakline at dusk.', new Position( 25.3141357, -34.5121357 ) );
		$this->seed_species( 'Moonscale Sculpin', 'Cottus lunaris', 'Silverjaw', 'Found under the ledge past the north inlet.', new Position( 26.7181357, -33.2851357 ) );
		$this->secrets['an unpublished-only species\' scientific name'] = $this->pattern_for( 'cottus lunaris' );
		$this->secrets['an unpublished-only species\' other name']      = $this->pattern_for( 'silverjaw' );
		$this->secrets['an unpublished-only species\' description']     = $this->pattern_for( 'north inlet' );
		$this->secrets['an unpublished-only species\' photos']          = $this->pattern_for( 'moonscale-sculpin-species' );

		// A catch at each privacy level. The site's default is Exact, so the others set their own.
		// The Exact catch, the only walleye weighed, is the walleye's personal best.
		$this->seed_catch(
			'Exact',
			array(
				'position'  => new Position( 12.3451357, -45.6781357 ),
				'location'  => $this->locations['Breakwater Light'],
				'weight_kg' => 2.1,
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
				'featured'      => true,
				'privacy_level' => 'hidden',
				'position'      => new Position( 15.9751357, -48.6421357 ),
				'location'      => $this->locations['Gullwing Shoal'],
			)
		);
		// Published at a Hidden location, so it's Hidden too.
		$this->seed_catch(
			'At a Hidden location',
			array(
				'featured' => true,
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
		// A lone catch, in no session, which goes out in the main feed on its own, at a Hidden location:
		// its item shows no place. The Faded catch is in no session either, but it's back-filled. The
		// Draft catch is in none, and never goes out.
		$this->seed_catch(
			'Lone',
			array(
				'position' => new Position( 31.5281357, -28.4371357 ),
				'location' => $this->locations['Hushwater Pond'],
			)
		);

		// Catches that aren't published: nothing of them is public.
		$this->seed_catch(
			'Draft',
			array(
				'featured' => true,
				'species'  => 'Moonscale Sculpin',
				'title'    => 'Not ready to share',
				'position' => new Position( 17.3691357, -43.1471357 ),
				'location' => $this->locations['Driftwood Cove'],
			),
			'draft'
		);
		$this->seed_catch(
			'Trashed',
			array(
				'featured' => true,
				'species'  => 'Muskellunge',
				'title'    => 'Deleted by mistake',
				'position' => new Position( 18.7411357, -42.9631357 ),
				'location' => $this->locations['Tidewrack Flats'],
			),
			'trash'
		);
		// Catches given WordPress's Password protected or Private, which creel keeps a draft with no
		// password: nothing of them is public either.
		$this->seed_catch(
			'Password protected',
			array(
				'featured' => true,
				'species'  => 'Moonscale Sculpin',
				'title'    => 'Under lock and key',
				'position' => new Position( 27.5371357, -32.4191357 ),
				'location' => $this->locations['Driftwood Cove'],
			),
			'password'
		);
		$this->seed_catch(
			'Private',
			array(
				'featured' => true,
				'species'  => 'Moonscale Sculpin',
				'title'    => 'Kept to myself',
				'position' => new Position( 28.6831357, -31.8261357 ),
				'location' => $this->locations['Driftwood Cove'],
			),
			'private'
		);
		// Walleye bigger than the Exact catch, in a draft and in the Trash: neither takes its flag,
		// whose loss would tell of a fish the public can't see.
		foreach ( array(
			'draft' => 'Bigger in a draft',
			'trash' => 'Bigger in the Trash',
		) as $status => $title ) {
			$catch_id = Catches::create(
				array(
					'species'    => 'Walleye',
					'local_date' => wp_date( 'Y-m-d' ),
					'weight_kg'  => 6.0,
					'title'      => $title,
				)
			);
			$this->assertIsInt( $catch_id );
			if ( 'trash' === $status ) {
				$this->assertTrue( Catches::publish( $catch_id ) );
				wp_trash_post( $catch_id );
			}
			$this->secrets[ "a bigger walleye's title, {$status}" ]   = $this->pattern_for( $title );
			$this->secrets[ "a bigger walleye's address, {$status}" ] = "@[?&]p={$catch_id}(?!\\d)@";
		}
		// A walleye the angler picked by hand as its personal best, in a draft: the pick counts once
		// it's published, so until then the Exact catch keeps the flag.
		$catch_id = Catches::create(
			array(
				'species'     => 'Walleye',
				'local_date'  => wp_date( 'Y-m-d' ),
				'title'       => 'Picked in a draft',
				'hand_picked' => true,
			)
		);
		$this->assertIsInt( $catch_id );
		$this->assertTrue( Catches::get( $catch_id )->hand_picked, 'The draft should be the angler\'s pick: the check has to reach it.' );
		$this->secrets['a hand-picked walleye\'s title, draft']   = $this->pattern_for( 'Picked in a draft' );
		$this->secrets['a hand-picked walleye\'s address, draft'] = "@[?&]p={$catch_id}(?!\\d)@";

		// Fishing sessions: one with catches at the location the public sees (the Hidden catch among
		// them, which it leaves out), one at a Hidden location, and ones that aren't published, at
		// locations the public doesn't see.
		$this->seed_session(
			'Published',
			array( 'location' => $this->locations['Breakwater Light'] ),
			array( $this->published['Exact'], $this->published['Hidden'] ),
			new Position( 21.6141357, -38.2971357 )
		);
		// Its story places the Exact catch's photo, which the photo viewer links to the catch, then
		// the Draft catch's, which it never links to, and plays the Exact catch's video, which stays
		// the catch's.
		$session_id = $this->published_sessions['Published'];
		$story      = Sessions::get( $session_id )->story
			. "\n\n" . $this->placed_in_story( $session_id, $this->photos['Exact'] )
			. "\n\n" . $this->placed_in_story( $session_id, $this->photos['Draft'] );
		array_push( $this->placed_in_story, 'the Exact catch\'s photo', 'the Draft catch\'s photo' );
		if ( isset( $this->videos['Exact'] ) ) {
			$story                  .= "\n\n" . $this->placed_in_story( $session_id, $this->videos['Exact'] );
			$this->placed_in_story[] = 'the Exact catch\'s video';
		}
		$this->assertTrue( Sessions::update( $session_id, array( 'story' => $story ) ) );
		// A draft catch in it, which nothing public counts, as its Session details' Catches.
		$this->seed_catch(
			'Draft in a session',
			array(
				'species'  => 'Moonscale Sculpin',
				'title'    => 'Drafted off the breakwater',
				'position' => new Position( 21.9351357, -38.0181357 ),
				'location' => $this->locations['Driftwood Cove'],
				'session'  => $session_id,
			),
			'draft'
		);
		$this->seed_session(
			'At a Hidden location',
			array( 'location' => $this->locations['Hushwater Pond'] ),
			array( $this->published['At a Hidden location'] ),
			new Position( 22.8521357, -37.5381357 )
		);
		// A session with a long story, by its words alone, whose page takes the long-story layout (the
		// Published session's does too, by the photos placed in its story).
		$this->seed_session(
			'With a long story',
			array(
				'location' => $this->locations['Breakwater Light'],
				'story'    => str_repeat( "The story of the With a long story session: worked the breakline as the fog lifted, then drifted the flats until noon.\n\n", 6 ),
			),
			array(),
			new Position( 25.3141357, -34.8261357 )
		);
		$this->assertTrue( Long_Story::is_long( Sessions::get( $this->published_sessions['With a long story'] )->story ), 'The check has to reach a session with a long story.' );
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
		// A draft session on a day with nothing published, which is no day fished.
		$this->seed_session(
			'Draft on a day of its own',
			array(
				'title'      => 'Unshared outing',
				'local_date' => wp_date( 'Y-m-d', strtotime( '-60 days' ) ),
				'location'   => $this->locations['Driftwood Cove'],
			),
			array(),
			new Position( 27.6401357, -32.4851357 ),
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
		// And sessions given a password or Private, kept drafts as those catches are, each holding a
		// published catch, whose page never names it.
		$this->seed_session(
			'Password protected',
			array(
				'title'    => 'Locked away session',
				'location' => $this->locations['Driftwood Cove'],
			),
			array( $this->published['Approximate'] ),
			new Position( 29.2741357, -30.5971357 ),
			'password'
		);
		$this->seed_session(
			'Private',
			array(
				'title'    => 'Session kept to myself',
				'location' => $this->locations['Driftwood Cove'],
			),
			array( $this->published['Location name only'] ),
			new Position( 30.8151357, -29.3631357 ),
			'private'
		);

		// The only list of catches so far: a page the owner builds with a query loop and creel's blocks.
		$this->list_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my catches',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"postType":"creel_catch","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--><!-- wp:creel/catch-facts /--><!-- wp:creel/photos-and-videos /--><!-- wp:creel/notes /--><!-- wp:creel/fishing-session /--><!-- wp:creel/gear-used /--><!-- wp:creel/conditions /--><!-- wp:creel/map {"source":"catch"} /--><!-- wp:creel/map /--><!-- wp:post-terms {"term":"creel_location"} /--><!-- /wp:post-template --></div><!-- /wp:query -->'
					// And the locations, as WordPress's blocks list a taxonomy's terms.
					. '<!-- wp:tag-cloud {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_location","displayAsDropdown":true} /-->'
					. '<!-- wp:terms-query {"termQuery":{"perPage":10,"taxonomy":"creel_location","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- wp:term-description /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->'
					// And the species.
					. '<!-- wp:tag-cloud {"taxonomy":"creel_species"} /-->'
					. '<!-- wp:categories {"taxonomy":"creel_species"} /-->'
					. '<!-- wp:terms-query {"termQuery":{"perPage":10,"taxonomy":"creel_species","order":"asc","orderBy":"name","include":[],"hideEmpty":false,"showNested":false,"inherit":false}} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->',
			)
		);

		// And of sessions.
		$this->session_list_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'All my sessions',
				'post_content' => '<!-- wp:query {"queryId":2,"query":{"postType":"creel_session","perPage":20,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-featured-image /--><!-- wp:post-excerpt /--><!-- wp:creel/session-details /--><!-- wp:creel/notes /--><!-- wp:creel/fishing-session /--><!-- wp:post-terms {"term":"creel_location"} /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);

		// And Catch lists: the featured catches (the Hidden ones and the unpublished ones among them),
		// each session's, species' and location's, and every catch chosen, as cards and as rows, and
		// each location's and every catch biggest first.
		$catch_lists = array(
			array( 'source' => 'featured' ),
			array(
				'source'  => 'featured',
				'display' => 'list',
			),
			array(
				'source'   => 'chosen',
				'catchIds' => array_values( $this->seeded_catches() ),
			),
			array(
				'source'   => 'chosen',
				'catchIds' => array_values( $this->seeded_catches() ),
				'display'  => 'list',
			),
			// The Catch block: one catch, at a Hidden location.
			array(
				'source'   => 'chosen',
				'catchIds' => array( $this->published['At a Hidden location'] ),
				'count'    => 1,
			),
		);
		foreach ( array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) ) as $session_id ) {
			$catch_lists[] = array(
				'source'    => 'session',
				'sessionId' => $session_id,
				'display'   => 'list',
			);
		}
		foreach ( array( ...array_values( $this->species ), Species::named( 'Muskellunge' ), $this->unused_species ) as $species_id ) {
			$catch_lists[] = array(
				'source'    => 'species',
				'speciesId' => $species_id,
			);
		}
		foreach ( $this->locations as $location_id ) {
			$catch_lists[] = array(
				'source'     => 'location',
				'locationId' => $location_id,
				'display'    => 'list',
			);
			$catch_lists[] = array(
				'source'     => 'location',
				'locationId' => $location_id,
				'order'      => 'biggest',
			);
		}
		// Every catch, biggest first, by sizes weighed, measured and estimated.
		$catch_lists[] = array(
			'source'  => 'all',
			'order'   => 'biggest',
			'display' => 'list',
		);

		$this->catch_lists_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Catch lists',
				'post_content' => implode( '', array_map( static fn( array $catch_list ): string => '<!-- wp:creel/catch-list ' . wp_json_encode( $catch_list ) . ' /-->', $catch_lists ) ),
			)
		);

		// And Session lists: the latest sessions, every one and a page at a time with Load more, and
		// every session chosen (the one at a Hidden location and the unpublished ones among them).
		$this->session_lists_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Session lists',
				'post_content' => '<!-- wp:creel/session-list {"count":0} /-->'
					. '<!-- wp:creel/session-list {"count":1,"loadMore":true} /-->'
					. '<!-- wp:creel/session-list ' . wp_json_encode(
						array(
							'source'     => 'chosen',
							'sessionIds' => array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) ),
						)
					) . ' /-->',
			)
		);

		// And Maps: every catch, the featured ones, each session's, species' and location's, and every
		// catch chosen, in each look. A map holds no position, however few catches it shows.
		$maps = array(
			array( 'source' => 'all' ),
			array(
				'source'  => 'all',
				'baseMap' => 'usgs-topo',
				'colours' => 'grey',
				'water'   => 'bolder',
				'filters' => 'button',
			),
			array(
				'source'        => 'all',
				'baseMap'       => 'usgs-imagery',
				'water'         => 'outlined',
				'shading'       => 'custom',
				'shadingColour' => '#c62828',
				'filters'       => 'none',
				'fillScreen'    => true,
			),
			array( 'source' => 'featured' ),
			array(
				'source'   => 'chosen',
				'catchIds' => array_values( $this->seeded_catches() ),
			),
		);
		foreach ( array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) ) as $session_id ) {
			$maps[] = array(
				'source'    => 'session',
				'sessionId' => $session_id,
			);
		}
		foreach ( array( ...array_values( $this->species ), Species::named( 'Muskellunge' ), $this->unused_species ) as $species_id ) {
			$maps[] = array(
				'source'    => 'species',
				'speciesId' => $species_id,
			);
		}
		foreach ( $this->locations as $location_id ) {
			$maps[] = array(
				'source'     => 'location',
				'locationId' => $location_id,
			);
		}
		$this->maps_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Mapcheck: every source',
				'post_content' => implode( '', array_map( static fn( array $map ): string => '<!-- wp:creel/map ' . wp_json_encode( $map ) . ' /-->', $maps ) ),
			)
		);
		// The Stats page, its graphs counting catches a day fished.
		$this->a_day_fished_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Statscheck: catches a day fished',
				'post_content' => '<!-- wp:creel/stats {"catchesByMonthCount":"catches-a-day-fished","catchesByMoonPhaseCount":"catches-a-day-fished"} /-->',
			)
		);

		$this->seed_gear();
		$this->seed_posts();
		$this->seed_comments();
		$this->make_web_versions();
		foreach ( array( 'Hidden', 'At a Hidden location', 'Exact' ) as $name ) {
			$this->assertArrayHasKey( Conditions::FLOW, Conditions::found( $this->published[ $name ] ), "The {$name} catch should have its water: the check has to reach it." );
		}
		// Corrections: the Hidden catches' water typed over creel's, and where their gauge measures
		// none, which shows no more than creel's own (a catch's water, above).
		foreach ( array( 'Hidden', 'At a Hidden location' ) as $name ) {
			$this->assertTrue(
				Catches::update(
					$this->published[ $name ],
					array(
						'corrections' => array(
							Conditions::FLOW              => 12.5,
							Conditions::WATER_TEMPERATURE => 3.5,
						),
					)
				)
			);
			$this->assertArrayHasKey( Conditions::WATER_TEMPERATURE, Conditions::shown( $this->published[ $name ] ) );
		}

		// The private map, in wp-admin, holds every catch at its exact position: nothing of it, its
		// script and style included, reaches a public output.
		$this->secrets['the private map'] = $this->pattern_for( Private_Map_Screen::PAGE );

		$this->assertNoCellLooksLikeAPosition();
		wp_set_current_user( 0 );
	}

	/**
	 * Seeds posts that mention the catches and sessions, which their pages list in their Posts
	 * sections: a published one, through links to the published ones' pages, so it shows no photo
	 * of its own, and a draft and a trashed one, whose titles show nowhere, through Catch lists,
	 * Maps and Session lists that choose every catch and session or are set to each session.
	 *
	 * Then a published post holding every creel block: those, a Gear card of every gear item, and
	 * the rest with their default settings, for feeds and WordPress's posts route to draw.
	 */
	private function seed_posts(): void {
		$this->published_post_title = 'Leakcheck season recap';
		self::factory()->post->create(
			array(
				'post_title'   => $this->published_post_title,
				'post_content' => implode(
					'',
					array_map(
						static fn( int $record_id ): string => '<!-- wp:paragraph --><p>See <a href="' . esc_url( get_permalink( $record_id ) ) . '">this one</a>.</p><!-- /wp:paragraph -->',
						array( ...array_values( $this->published ), ...array_values( $this->published_sessions ) )
					)
				),
			)
		);

		$every_session = array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) );
		$blocks        = array(
			'<!-- wp:creel/session-list ' . wp_json_encode(
				array(
					'source'     => 'chosen',
					'sessionIds' => $every_session,
				)
			) . ' /-->',
		);
		foreach ( array( 'catch-list', 'map' ) as $name ) {
			$blocks[] = '<!-- wp:creel/' . $name . ' ' . wp_json_encode(
				array(
					'source'   => 'chosen',
					'catchIds' => array_values( $this->seeded_catches() ),
				)
			) . ' /-->';
		}
		foreach ( $every_session as $session_id ) {
			$blocks[] = '<!-- wp:creel/catch-list ' . wp_json_encode(
				array(
					'source'    => 'session',
					'sessionId' => $session_id,
				)
			) . ' /-->';
		}
		// Stats for this year, as in a season recap.
		$blocks[] = '<!-- wp:creel/stats ' . wp_json_encode( array( 'year' => wp_date( 'Y' ) ) ) . ' /-->';
		// A Gear card of every item, the combo with its parts, and every other creel block as it's
		// inserted, a block added to creel later included.
		$blocks[] = '<!-- wp:creel/gear-card ' . wp_json_encode(
			array(
				'items' => array_map(
					fn( int $gear_id ): array => array( 'id' => $gear_id ) + ( $this->gear['Combo'] === $gear_id ? array( 'parts' => Gear::get( $gear_id )->parts() ) : array() ),
					array_values( $this->gear )
				),
			)
		) . ' /-->';
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( str_starts_with( $name, 'creel/' ) && ! str_contains( implode( '', $blocks ), "<!-- wp:{$name} " ) ) {
				$blocks[] = "<!-- wp:{$name} /-->";
			}
		}
		$this->every_block_post = self::factory()->post->create(
			array(
				'post_title'   => 'Leakcheck every block',
				'post_content' => implode( '', $blocks ),
			)
		);
		foreach ( array(
			'draft' => 'Unsent recap',
			'trash' => 'Binned recap',
		) as $status => $title ) {
			$post_id = self::factory()->post->create(
				array(
					'post_title'   => $title,
					'post_content' => implode( '', $blocks ),
					'post_status'  => 'draft' === $status ? 'draft' : 'publish',
				)
			);
			if ( 'trash' === $status ) {
				wp_trash_post( $post_id );
			}
			$this->secrets[ "a {$status} post's title" ] = $this->pattern_for( $title );
		}
	}

	/**
	 * Adds a visitor's approved comment to each seeded catch and fishing session, and one still
	 * waiting for approval to the Exact catch. A published record's comment shows on its page and
	 * in its comments feed. One waiting, one on a record that isn't published, and the email and
	 * address of who wrote each are secrets.
	 */
	private function seed_comments(): void {
		$records = array();
		foreach ( array(
			'catch'   => array( $this->published, $this->unpublished ),
			'session' => array( $this->published_sessions, $this->unpublished_sessions ),
		) as $kind => list( $published, $unpublished ) ) {
			foreach ( $published + $unpublished as $name => $record_id ) {
				$records[ "the {$name} {$kind}" ] = array( $record_id, isset( $published[ $name ] ) );
			}
		}

		$comment_on = static function ( int $record_id, string $text, int $approved ): void {
			$comment_id = wp_insert_comment(
				array(
					'comment_post_ID'      => $record_id,
					'comment_author'       => 'Leakcheck Visitor',
					'comment_author_email' => 'leakcheck-visitor@example.com',
					'comment_author_IP'    => '198.51.100.23',
					'comment_content'      => $text,
					'comment_approved'     => $approved,
				)
			);
			if ( ! $comment_id ) {
				throw new RuntimeException( "Couldn't comment: {$text}" );
			}
		};
		foreach ( $records as $what => list( $record_id, $published ) ) {
			$comment_on( $record_id, "Leakcheck comment on {$what}", 1 );
			if ( ! $published ) {
				$this->secrets[ "a comment on {$what}" ] = $this->pattern_for( "Leakcheck comment on {$what}" );
			}
		}
		$comment_on( $this->published['Exact'], 'Leakcheck comment awaiting approval', 0 );
		$this->secrets['a comment awaiting approval'] = $this->pattern_for( 'Leakcheck comment awaiting approval' );
		$this->secrets['a commenter\'s email']        = $this->pattern_for( 'leakcheck-visitor@example.com' );
		$this->secrets['a commenter\'s address']      = $this->pattern_for( '198.51.100.23' );
	}

	/**
	 * Makes the seeded videos' web versions, as WP-Cron's job does, keeping their originals, whose
	 * names are secrets: an original is never shown. The clip cleaned without ffmpeg has neither.
	 */
	private function make_web_versions(): void {
		$this->run_background_jobs();
		foreach ( $this->videos as $name => $video_id ) {
			if ( 'Lone' === $name ) {
				$this->assertSame( Web_Versions::PLAYED_AS_UPLOADED, Web_Versions::status( $video_id ), 'The Lone catch\'s video should play as uploaded.' );
				$this->assertSame( '', Web_Versions::kept_original( $video_id ) );
				continue;
			}
			$this->assertSame( Web_Versions::READY, Web_Versions::status( $video_id ), "The {$name} catch's video should have its web version." );
			$kept = Web_Versions::kept_original( $video_id );
			$this->assertNotSame( '', $kept, "The {$name} catch's video should keep its original." );
			$this->secrets[ "the {$name} catch's kept original" ] = $this->pattern_for( basename( $kept, '.mp4' ) );
		}
	}

	/**
	 * Adds gear to the journal: a combo with a current rod and parts the public doesn't see, a reel
	 * of its own, a typed bait and terminal tackle, each with shop links, two of them affiliate
	 * links; and gear that's retired or not published. The Exact catch was made on the combo, the
	 * bait and the tackle. Retired gear shows only where a catch made on it does, and gear that isn't
	 * published shows nowhere. Notes its secrets.
	 */
	private function seed_gear(): void {
		$this->gear['Retired'] = $this->seed_gear_item(
			'Rustbucket Reel',
			array(
				'kind'       => 'reel',
				'shop_links' => array( $this->shop_link( 'https://tackle.example/old-reel-9931' ) ),
			)
		);
		$this->gear['Draft']   = $this->seed_gear_item(
			'Phantomweave Braid',
			array(
				'kind'       => 'line',
				'shop_links' => array( $this->shop_link( 'https://tackle.example/draft-line-4417' ) ),
			),
			new Position( 25.3781357, -34.8261357 )
		);
		$this->gear['Rod']     = $this->seed_gear_item(
			'Seaspray Rod',
			array(
				'kind'       => 'rod',
				'shop_links' => array( $this->shop_link( 'https://tackle.example/seaspray-rod' ) ),
			),
			new Position( 26.5191357, -33.4071357 )
		);
		$this->gear['Combo']   = $this->seed_gear_item(
			'Seaspray Combo',
			array(
				'kind'       => 'combo',
				'rod'        => $this->gear['Rod'],
				'reel'       => $this->gear['Retired'],
				'main_line'  => $this->gear['Draft'],
				'shop_links' => array( $this->shop_link( 'https://www.amazon.com/dp/B0LEAK0001?tag=creelleak-20', true ) ),
			)
		);
		$this->gear['Reel']    = $this->seed_gear_item(
			'Gullcry Reel',
			array(
				'kind' => 'reel',
				'note' => 'Smooth drag, salt-rated.',
			)
		);
		$this->gear['Bait']    = $this->seed_gear_item(
			'Glow Grub',
			array(
				'kind'       => 'bait',
				'type'       => 'Soft plastic',
				'shop_links' => array( $this->shop_link( 'https://tackle.example/glow-grub' ) ),
			)
		);

		$this->gear['Tackle'] = $this->seed_gear_item(
			'Brinehook Jig Head',
			array(
				'kind'       => 'tackle',
				'shop_links' => array( $this->shop_link( 'https://amzn.to/3LeakJig', true ) ),
			)
		);
		// The Exact catch, made on the combo, has a copy of its parts, the retired and draft ones too.
		// So do the catches that aren't published, which no catch count counts: the combo, the bait
		// and the tackle each have one published catch, so a count of more holds a draft.
		foreach ( array( $this->published['Exact'], $this->unpublished['Draft'], $this->unpublished['Password protected'], $this->unpublished['Private'] ) as $catch_id ) {
			$this->assertTrue(
				Catches::update(
					$catch_id,
					array(
						'combo'  => $this->gear['Combo'],
						'bait'   => $this->gear['Bait'],
						'tackle' => array( $this->gear['Tackle'] ),
					)
				)
			);
		}
		$this->secrets['a draft in a catch count'] = '@creel-gear-catches[^>]*>(?:(?!</p>).)*?(?<![\d,.])(?:[2-9]|[1-9][\d,.]+) catch@s';

		// And a Gear card of every item, the combo with its parts as they are now.
		$card_items            = array_map(
			fn( int $gear_id ): array => $this->gear['Combo'] === $gear_id
				? array(
					'id'    => $gear_id,
					'parts' => Gear::get( $gear_id )->parts(),
				)
				: array( 'id' => $gear_id ),
			array_values( $this->gear )
		);
		$this->gear_cards_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'My favourite gear',
				'post_content' => '<!-- wp:creel/gear-card ' . wp_json_encode( array( 'items' => $card_items ) ) . ' /-->',
			)
		);

		// Retired after the combo and the cards picked it, and a draft after they did: neither shows
		// in the combo.
		$this->assertTrue( Gear::update( $this->gear['Retired'], array( 'retired' => true ) ) );
		wp_update_post(
			array(
				'ID'          => $this->gear['Draft'],
				'post_status' => 'draft',
			)
		);
		foreach ( array(
			'Retired' => array( 'rustbucket', 'old-reel-9931' ),
			'Draft'   => array( 'phantomweave', 'draft-line-4417' ),
		) as $name => list( $item_name, $address ) ) {
			$this->secrets[ "the {$name} gear's name" ]      = $this->pattern_for( $item_name );
			$this->secrets[ "the {$name} gear's shop link" ] = $this->pattern_for( $address );
			$this->secrets[ "the {$name} gear's address" ]   = "@[?&]p={$this->gear[ $name ]}(?!\\d)@";
			$this->secrets[ "the {$name} gear's route" ]     = "@/gear/{$this->gear[ $name ]}(?!\\d)@";
		}

		// Current gear's shop links show only in gear blocks on pages, beside their labels and
		// disclosure: the Gear page, the Gear used of the Exact catch, on its page and in the list, and
		// the Gear cards.
		foreach ( array(
			'the Seaspray Rod\'s shop link'       => 'tackle.example/seaspray-rod',
			'the Seaspray Combo\'s shop link'     => 'tag=creelleak-20',
			'the Glow Grub\'s shop link'          => 'tackle.example/glow-grub',
			'the Brinehook Jig Head\'s shop link' => 'amzn.to/3LeakJig',
		) as $secret => $address ) {
			$this->secrets[ $secret ] = $this->pattern_for( $address );
			foreach ( array( 'the Gear page', 'the Exact catch\'s page', 'the page listing catches', 'the Gear cards' ) as $output ) {
				$this->may_hold[ $output ][] = $secret;
			}
		}
		// The Exact catch was made on the retired reel, so its Gear used shows the reel with its links,
		// and a Gear card picked it before it was retired. Feeds and the pages route draw the list's Gear
		// used and the cards too, without the links.
		foreach ( array( 'the Exact catch\'s page', 'the page listing catches', 'the Gear cards' ) as $output ) {
			array_push( $this->may_hold[ $output ], 'the Retired gear\'s name', 'the Retired gear\'s shop link' );
		}
		foreach ( array( 'GET /wp/v2/pages', "GET /wp/v2/pages/{$this->list_page}", 'the search feed for Gear used', "GET /wp/v2/pages/{$this->gear_cards_page}", 'the search feed for Gear cards' ) as $output ) {
			$this->may_hold[ $output ][] = 'the Retired gear\'s name';
		}
	}

	/**
	 * Adds a gear item to the journal, with a made-up photo saying where it was taken if it's given a
	 * place, and notes the photo's position as a secret.
	 *
	 * @param string               $name     Its name.
	 * @param array<string, mixed> $fields   Its fields, as Gear::create() takes them.
	 * @param Position|null        $photo_at Where its photo says it was taken, or null for no photo.
	 * @return int The item's ID.
	 */
	private function seed_gear_item( string $name, array $fields, ?Position $photo_at = null ): int {
		$gear_id = Gear::create( array( 'name' => $name ) + $fields );
		$this->assertIsInt( $gear_id, "The {$name} should be added." );
		if ( ! $photo_at ) {
			return $gear_id;
		}

		// Through WordPress's media route, as the edit screen's Photo box uploads it.
		$photo_name = sanitize_title( $name ) . '-photo';
		$request    = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="' . $photo_name . '.jpg"' );
		$request->set_param( 'post', $gear_id );
		$request->set_body( Sample_Image::jpeg( 400, 300 )->taken( '2025:06:15 07:12:40' )->at( $photo_at->latitude, $photo_at->longitude )->bytes() );
		$uploaded = rest_do_request( $request );
		$this->assertSame( 201, $uploaded->get_status(), "The {$name}'s photo should upload." );
		$this->gear_photos[ $name ] = $uploaded->get_data()['id'];
		$this->assertTrue( Gear::update( $gear_id, array( 'photo' => $this->gear_photos[ $name ] ) ) );

		$this->secrets[ "the {$name}'s photo's latitude" ]  = $this->pattern_for( $this->degrees_as_written( $photo_at->latitude ) );
		$this->secrets[ "the {$name}'s photo's longitude" ] = $this->pattern_for( $this->degrees_as_written( $photo_at->longitude ) );

		return $gear_id;
	}

	/**
	 * A shop link, as Gear::create() takes it.
	 *
	 * @param string $address   Its address.
	 * @param bool   $affiliate Whether it's an affiliate link.
	 * @return array<string, mixed>
	 */
	private function shop_link( string $address, bool $affiliate = false ): array {
		return array(
			'shop'      => $affiliate ? 'Amazon' : 'Tackle Example',
			'address'   => $address,
			'affiliate' => $affiliate,
		);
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
			'the main feed'                => array(
				'feed'  => home_url( '/feed/' ),
				'shows' => $session_titles,
			),
			'the main feed in Atom'        => array( 'feed' => home_url( '/feed/atom/' ) ),
			'the main feed in RSS 0.92'    => array( 'feed' => home_url( '/feed/rss/' ) ),
			'the main feed in RDF'         => array( 'feed' => home_url( '/feed/rdf/' ) ),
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
		// The story's photo of the Exact catch links to it in the photo viewer, and the Draft catch's
		// links nowhere.
		array_push( $outputs['the Published session\'s page']['shows'], 'Breakwater Light', 'story of the Published session', 'Exact walleye →' );
		$outputs['the Exact catch\'s page']['shows'][] = get_the_title( $this->published_sessions['Published'] );
		// The session with a long story shows it, on the long-story layout.
		$outputs['the With a long story session\'s page']['shows'][] = 'drifted the flats until noon';
		// Session details counts only the catches the public sees: 1 here, the Exact catch, and None
		// in the session at a Hidden location. Any other count holds the draft in this session, or a
		// Hidden catch.
		$outputs['the Published session\'s page']['shows'][]   = '<span>Catches</span>';
		$this->secrets['a draft in Session details\' Catches'] = '@wp-block-creel-session-details(?:(?!</dl>).)*?<span>Catches</span></dt>\s*+<dd>(?:<[a-z][^>]*+>)*+(?!(?:1|None)<)@s';
		// So does the Exact catch's link card to it, at the end of its line: any other count holds
		// the draft, or the Hidden catch.
		$outputs['the Exact catch\'s page']['shows'][]    = 'creel-session-link-line';
		$this->secrets['a draft on a link card\'s count'] = '@<span class="creel-session-link-line">[^<]*+(?<![ >]1 catch)</span>@';
		// Its cover is the first photo in its story, the Exact catch's: it shows in lists of sessions
		// and link previews. The Hidden catch, and the catch of the session at a Hidden location,
		// never give their covers.
		foreach ( array( 'the page listing sessions', 'the Published session\'s embed card', 'the Published session\'s embed route' ) as $output ) {
			$outputs[ $output ]['shows'][] = sanitize_title( 'Exact' ) . '-catch-photo';
			$this->may_hold[ $output ][]   = 'the Exact catch\'s photo';
		}
		$this->may_hold[ "GET /wp/v2/pages/{$this->session_list_page}" ][] = 'the Exact catch\'s photo';
		// Its story plays the Exact catch's video on its page and the list (and wherever else the story
		// shows: see assertNothingPrivateIn()).
		if ( isset( $this->videos['Exact'] ) ) {
			foreach ( array( 'the Published session\'s page', 'the page listing sessions' ) as $output ) {
				$outputs[ $output ]['shows'][] = sanitize_title( 'Exact' ) . '-catch-video.mp4';
			}
		}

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
			if ( isset( $this->videos[ $name ] ) ) {
				$outputs[ "the {$name} catch's video's page" ]          = array( 'page' => get_attachment_link( $this->videos[ $name ] ) );
				$outputs[ "the {$name} catch's video's poster's page" ] = array( 'page' => get_attachment_link( Videos::poster_of( $this->videos[ $name ] ) ) );
				// An export file's address for the video's kept original works only with its key.
				$original = add_query_arg(
					array(
						'action'  => Journal_Export::ORIGINAL,
						'video'   => $this->videos[ $name ],
						'expires' => time() + DAY_IN_SECONDS,
					),
					admin_url( 'admin-post.php' )
				);
				$outputs[ "the {$name} catch's video's original, with no key" ]      = array(
					'admin_post' => $original,
					'refused'    => 403,
				);
				$outputs[ "the {$name} catch's video's original, with a wrong key" ] = array(
					'admin_post' => add_query_arg( 'key', str_repeat( '0', 64 ), $original ),
					'refused'    => 403,
				);
			}
			if ( ! $published ) {
				// Asked for at its address, a feed links back to what was asked for.
				$this->may_hold[ "the {$name} catch's comments feed" ] = array( "the {$name} catch's address" );
				continue;
			}

			// A published catch's photos show where the catch does: its page, its embed card's cover
			// and the list. Nowhere else lists them, such as WordPress's media route.
			$outputs[ "the {$name} catch's page" ]['shows'][] = sanitize_title( $name ) . '-catch-photo';
			// Its weather shows there, a Hidden catch's too, and the Exact catch's water.
			$outputs[ "the {$name} catch's page" ]['shows'][] = 'Weather data by Open-Meteo.com';
			if ( 'Exact' === $name ) {
				foreach ( array( "the {$name} catch's page", 'the page listing catches' ) as $output ) {
					$outputs[ $output ]['shows'][] = 'Water data: U.S. Geological Survey';
					$this->may_hold[ $output ][]   = 'a catch\'s water';
				}
			}
			// Its video plays only on its page, and has a page of its own.
			if ( isset( $this->videos[ $name ] ) ) {
				$outputs[ "the {$name} catch's page" ]['shows'][] = sanitize_title( $name ) . '-catch-video.mp4';
				$this->may_hold[ "the {$name} catch's page" ][]   = "the {$name} catch's video";
			}
			foreach ( array( 'page', 'embed card', 'embed route', 'photo\'s page' ) as $output ) {
				$this->may_hold[ "the {$name} catch's {$output}" ][] = "the {$name} catch's photo";
			}
			// WordPress's pages route draws the list as well, and so does the search feed for one of its blocks.
			foreach ( array( 'the page listing catches', 'GET /wp/v2/pages', "GET /wp/v2/pages/{$this->list_page}", 'the search feed for Gear used' ) as $output ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
		}
		// The check finds what pages hold: the Exact catch's page shows its position.
		$outputs['the Exact catch\'s page']['shows'][] = $this->degrees_as_written( Catches::position( $this->published['Exact'] )->latitude );

		// A catch's weather panel holds no position at any privacy level, even on the Exact catch's
		// page, which may: the sun stage was worked out from it when the catch was saved. Only the
		// Exact catch's holds its water.
		foreach ( $this->published as $name => $catch_id ) {
			$outputs[ "the {$name} catch's weather panel" ] = array(
				'page'  => get_permalink( $catch_id ),
				'part'  => 'conditions',
				'shows' => array( 'Sun stage', 'Moon' ),
			);
		}
		$outputs['the Exact catch\'s weather panel']['shows'][] = 'Water data: U.S. Geological Survey';
		$this->may_hold['the Exact catch\'s weather panel']     = array( 'a catch\'s water' );
		// A session's gathers the catches it lists: the Published session's holds the Exact catch's
		// water, never the Hidden catch's beside it. The session at a Hidden location, whose only catch
		// is Hidden, holds none.
		$outputs['the Published session\'s weather panel']        = array(
			'page'  => get_permalink( $this->published_sessions['Published'] ),
			'part'  => 'conditions',
			'shows' => array( 'creel-conditions-when">from', 'Sun stage', 'Moon', 'Weather data by Open-Meteo.com', 'Water data: U.S. Geological Survey' ),
		);
		$this->may_hold['the Published session\'s weather panel'] = array( 'a catch\'s water' );
		$this->may_hold['the Published session\'s page'][]        = 'a catch\'s water';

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

		// The species the public sees has a page showing all it holds, and its personal best's link,
		// the Exact catch's (never the draft's hand pick), and is listed; the others are not found at
		// any address, nor are their photos.
		$outputs['the page listing catches']['shows'][] = '/species/walleye/';
		$outputs['the sitemaps']['shows'][]             = get_term_link( $this->species['Walleye'] );
		$species                                        = array(
			'Walleye'           => $this->species['Walleye'],
			'Moonscale Sculpin' => $this->species['Moonscale Sculpin'],
			'Muskellunge'       => Species::named( 'Muskellunge' ),
			'Glimmerfin Darter' => $this->unused_species,
		);
		foreach ( $species as $name => $species_id ) {
			$seen = 'Walleye' === $name;
			$slug = get_term( $species_id )->slug;
			$feed = $seen ? 'feed' : 'page';

			$outputs[ "the {$name} species' page" ]                  = array(
				'page'  => get_term_link( $species_id ),
				'shows' => $seen ? array( $name, 'Sander vitreus', 'Also called: Marble Eye', 'Feeds along the breakline at dusk.', 'walleye-species-photo', 'creel-best-fish' ) : array(),
			);
			$outputs[ "the {$name} species' feed" ]                  = array(
				$feed   => get_term_feed_link( $species_id, Species::TAXONOMY ),
				'shows' => $seen ? array( get_the_title( $this->published['Exact'] ) ) : array(),
			);
			$outputs[ "the {$name} species' page, by address" ]      = array( 'page' => home_url( '/?' . Species::TAXONOMY . '=' . $slug ) );
			$outputs[ "the {$name} species' feed, by address" ]      = array( $feed => home_url( '/?' . Species::TAXONOMY . '=' . $slug . '&feed=rss2' ) );
			$outputs[ "the {$name} species' page, by its taxonomy" ] = array( 'page' => home_url( '/?taxonomy=' . Species::TAXONOMY . '&term=' . $slug ) );
		}
		foreach ( $this->species_photos as $photo => $photo_id ) {
			$outputs[ "{$photo}'s page" ] = array(
				'page'  => get_attachment_link( $photo_id ),
				'shows' => "the Walleye species' photo" === $photo ? array( 'walleye-species-photo' ) : array(),
			);
		}

		// Catch lists show published catches, each with its cover: the page of them, wherever
		// WordPress draws that page, and the session, species and location pages, which list theirs.
		$outputs['the page of Catch lists']         = array(
			'page'  => get_permalink( $this->catch_lists_page ),
			'shows' => array( ...$titles, 'Breakwater Light', 'creel-catch-rows', 'creel-catch-cards is-shape-3-4 is-single' ),
		);
		$outputs['the search for Catch lists']      = array( 'page' => home_url( '/?s=catch-list' ) );
		$outputs['the search feed for Catch lists'] = array(
			'feed'  => home_url( '/?s=catch-list&feed=rss2' ),
			'shows' => $titles,
		);
		foreach ( array( 'the page of Catch lists', 'the search for Catch lists', 'the search feed for Catch lists', 'GET /wp/v2/pages', "GET /wp/v2/pages/{$this->catch_lists_page}", 'the Walleye species\' page', 'the Walleye species\' page, by address', 'the Walleye species\' page, by its taxonomy' ) as $output ) {
			foreach ( array_keys( $this->published ) as $name ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
		}
		$outputs['the Published session\'s page']['shows'][] = sanitize_title( 'Exact' ) . '-catch-photo';
		$outputs['the Walleye species\' page']['shows'][]    = sanitize_title( 'Faded' ) . '-catch-photo';
		foreach ( array( 'the Published session\'s page', 'the Breakwater Light location\'s page', 'the Breakwater Light location\'s page, by address', 'the Breakwater Light location\'s page, by its taxonomy' ) as $output ) {
			$this->may_hold[ $output ][] = 'the Exact catch\'s photo';
		}

		// Maps print the cells of the catches that show where they were made, with each cell's newest
		// catches' covers, titles and locations, but never a position: the Map page, the page of
		// Maps, and the session, species and location pages. Feeds and the pages route link to them.
		$mapped                  = array_map( 'get_the_title', array( $this->published['Exact'], $this->published['Approximate'], $this->published['Faded'] ) );
		$outputs['the Map page'] = array(
			'page'  => get_permalink( $this->map_page ),
			'shows' => array( 'data-creel-map', ...$mapped, 'Breakwater Light', 'Each square is about 1 km.', 'Filter the map' ),
		);
		// Its filters, kept in its address, offer only the species, locations, years, months, sun
		// stages and moon phases the public sees: a filter for one it doesn't picks nothing.
		$outputs['the Map page, filtered']                     = array(
			'page'  => get_permalink( $this->map_page ) . '?species=walleye&location=breakwater-light&year=' . wp_date( 'Y' ),
			'shows' => array( 'data-creel-map', get_the_title( $this->published['Exact'] ) ),
		);
		$outputs['the Map page, filtered by unseen locations'] = array( 'page' => get_permalink( $this->map_page ) . '?location=hushwater-pond&location=gullwing-shoal&location=driftwood-cove&location=tidewrack-flats' );
		$outputs['the Map page, filtered by unseen species']   = array( 'page' => get_permalink( $this->map_page ) . '?species=moonscale-sculpin&species=muskellunge&species=glimmerfin-darter' );
		$outputs['the Map page, by sun stage and moon phase']  = array(
			'page'  => get_permalink( $this->map_page ) . '?' . $this->every_sun_stage_and_moon_phase(),
			'shows' => array( 'data-creel-map', get_the_title( $this->published['Exact'] ), 'creel-catch-filter-sun', 'creel-catch-filter-moon' ),
		);
		$outputs['the Map page, by month']                     = array(
			'page'  => get_permalink( $this->map_page ) . '?' . $this->every_month(),
			'shows' => array( 'data-creel-map', get_the_title( $this->published['Exact'] ), 'creel-catch-filter-month' ),
		);
		$outputs['the page of Maps']                           = array(
			'page'  => get_permalink( $this->maps_page ),
			'shows' => array( 'data-creel-map', ...$mapped, 'Breakwater Light' ),
		);
		$outputs['the search for Maps']                        = array(
			'page'  => home_url( '/?s=mapcheck' ),
			'shows' => array( 'Mapcheck' ),
		);
		$outputs['the search feed for Maps']                   = array(
			'feed'  => home_url( '/?s=mapcheck&feed=rss2' ),
			'shows' => array( 'Mapcheck', 'See the map' ),
		);
		foreach ( array( 'the Published session\'s page', 'the Walleye species\' page', 'the Breakwater Light location\'s page' ) as $output ) {
			$outputs[ $output ]['shows'][] = 'data-creel-map';
		}
		foreach ( array( 'the Map page', 'the Map page, filtered', 'the Map page, filtered by unseen locations', 'the Map page, filtered by unseen species', 'the Map page, by sun stage and moon phase', 'the Map page, by month', 'the page of Maps', 'the search for Maps', 'the search feed for Maps', "GET /wp/v2/pages/{$this->map_page}", "GET /wp/v2/pages/{$this->maps_page}" ) as $output ) {
			foreach ( array_keys( $this->published ) as $name ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
		}

		// The Catches page lists every published catch with its cover, through any filters, sorts and
		// pages, and offers only the species, locations, years, months, sun stages and moon phases the
		// public sees: a filter for one it doesn't picks nothing.
		$catches_page                = get_permalink( $this->catches_page );
		$outputs['the Catches page'] = array(
			'page'  => $catches_page,
			'shows' => array( ...$titles, 'Breakwater Light', 'creel-catch-filters' ),
		);
		$outputs['the Catches page, filtered, sorted and paged'] = array(
			'page'  => $catches_page . '?species=walleye&location=breakwater-light&year=' . wp_date( 'Y' ) . '&sort=biggest&pages=2',
			'shows' => array( get_the_title( $this->published['Exact'] ) ),
		);
		// The Exact catch is flagged as the walleye's personal best, as no bigger one that isn't
		// published counts, nor a hand pick on a draft.
		$outputs['the Catches page, biggest first']                = array(
			'page'  => $catches_page . '?sort=biggest',
			'shows' => array( 'aria-label="Personal best"' ),
		);
		$outputs['the Exact catch\'s page']['shows'][]             = 'Personal best';
		$outputs['the Catches page, filtered by unseen locations'] = array( 'page' => $catches_page . '?location=hushwater-pond&location=gullwing-shoal&location=driftwood-cove&location=tidewrack-flats' );
		$outputs['the Catches page, filtered by unseen species']   = array( 'page' => $catches_page . '?species=moonscale-sculpin&species=muskellunge&species=glimmerfin-darter' );
		// Its Sun and Moon filters list a Hidden catch like any other, at no location.
		$outputs['the Catches page, by sun stage and moon phase'] = array(
			'page'  => $catches_page . '?' . $this->every_sun_stage_and_moon_phase(),
			'shows' => array( get_the_title( $this->published['Hidden'] ), 'creel-catch-filter-sun', 'creel-catch-filter-moon' ),
		);
		// Their counts are of the published catches with each sun stage and moon phase: one that
		// isn't published shares their day and time, so a count of more holds a draft.
		foreach ( array(
			'sun'  => array( Conditions::SUN_STAGE, Sun_Moon::SUN_STAGES ),
			'moon' => array( Conditions::MOON_PHASE, Sun_Moon::MOON_PHASES ),
		) as $filter => list( $condition, $values ) ) {
			$counts = array_count_values( array_filter( array_map( static fn( int $catch_id ): string => Conditions::found( $catch_id )[ $condition ] ?? '', $this->published ) ) );
			$this->assertNotEmpty( $counts, "The published catches should have a {$condition}: the check has to reach it." );
			foreach ( $values as $value ) {
				$other_count = isset( $counts[ $value ] ) ? '[^>]*><span class="creel-catch-filter-name">[^<]*</span> <span class="creel-catch-filter-count">(?!' . $counts[ $value ] . '<)' : '';

				$this->secrets[ "a draft in the {$filter} filter's count of {$value}" ] = '@name="' . $filter . '" value="' . $value . '"' . $other_count . '@';
			}
		}
		// Its Month filter lists a Hidden catch like any other. Its counts are of the published
		// catches from each month of every year: the drafts are from today, as most published catches
		// are, so a count of more holds a draft, and a month only a draft is from is never offered.
		$outputs['the Catches page, by month'] = array(
			'page'  => $catches_page . '?' . $this->every_month(),
			'shows' => array( get_the_title( $this->published['Hidden'] ), 'creel-catch-filter-month' ),
		);
		$month_counts                          = array_count_values( array_map( static fn( int $catch_id ): int => (int) substr( Catches::get( $catch_id )->local_date, 5, 2 ), $this->published ) );
		foreach ( range( 1, 12 ) as $month ) {
			$other_count = isset( $month_counts[ $month ] ) ? '[^>]*><span class="creel-catch-filter-name">[^<]*</span> <span class="creel-catch-filter-count">(?!' . $month_counts[ $month ] . '<)' : '';

			$this->secrets[ "a draft in the month filter's count of {$month}" ] = '@name="month" value="' . $month . '"' . $other_count . '@';
		}
		// A map's popup lists its square's catches there: those that show their cell in it, never
		// one that hides where it was made, even in the square holding its position.
		$outputs['the Catches page, in one map square'] = array(
			'page'  => $catches_page . '?square=' . Catches::cell( $this->published['Exact'] )->id(),
			'shows' => array( get_the_title( $this->published['Exact'] ), 'In one map square' ),
		);
		foreach ( array( 'Location name only', 'Hidden' ) as $name ) {
			$outputs[ "the Catches page, in the {$name} catch's square" ] = array( 'page' => $catches_page . '?square=' . Catches::cell( $this->published[ $name ] )->id() );
		}
		foreach ( array( 'the catches, by address', "GET /wp/v2/pages/{$this->catches_page}", 'the Catches page', 'the Catches page, filtered, sorted and paged', 'the Catches page, biggest first', 'the Catches page, filtered by unseen locations', 'the Catches page, filtered by unseen species', 'the Catches page, by sun stage and moon phase', 'the Catches page, by month', 'the Catches page, in one map square', 'the Catches page, in the Location name only catch\'s square', 'the Catches page, in the Hidden catch\'s square' ) as $output ) {
			foreach ( array_keys( $this->published ) as $name ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
		}

		// Session lists show published sessions, each linking to its page with its cover, its date and
		// its catches' species, but no location while it's Hidden: the page of them, wherever
		// WordPress draws that page, and the Sessions page, through its pages. The Published session's
		// cover is the Exact catch's photo.
		$session_addresses                            = array_map( 'get_permalink', array_values( $this->published_sessions ) );
		$session_cards                                = array( ...$session_addresses, 'Breakwater Light', '1 catch · Walleye', 'No catches', 'creel-session-cards' );
		$outputs['the page of Session lists']         = array(
			'page'  => get_permalink( $this->session_lists_page ),
			'shows' => array( ...$session_cards, 'Load more' ),
		);
		$outputs['the search for Session lists']      = array( 'page' => home_url( '/?s=session-list' ) );
		$outputs['the search feed for Session lists'] = array(
			'feed'  => home_url( '/?s=session-list&feed=rss2' ),
			'shows' => $session_addresses,
		);
		$sessions_page                                = get_permalink( $this->sessions_page );
		$outputs['the Sessions page']                 = array(
			'page'  => $sessions_page,
			'shows' => $session_cards,
		);
		$outputs['the Sessions page, paged']          = array(
			'page'  => $sessions_page . '?pages=2',
			'shows' => $session_cards,
		);
		foreach ( array( 'the page of Session lists', 'the search for Session lists', 'the search feed for Session lists', 'GET /wp/v2/pages', "GET /wp/v2/pages/{$this->session_lists_page}", "GET /wp/v2/pages/{$this->sessions_page}", 'the Sessions page', 'the Sessions page, paged', 'the sessions, by address' ) as $output ) {
			$this->may_hold[ $output ][] = 'the Exact catch\'s photo';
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
		// The Gear page shows current gear and its shop links. Feeds and the pages route draw its list
		// without the links, so a search for its block finds the list without them.
		$current_gear                                 = array( 'Seaspray Combo', 'Seaspray Rod', 'Gullcry Reel', 'Glow Grub', 'Brinehook Jig Head' );
		$outputs['the Gear page']                     = array(
			'page'  => get_permalink( $this->gear_page ),
			'shows' => array( ...$current_gear, 'Smooth drag, salt-rated.', '(paid link)', 'tackle.example/glow-grub', 'tag=creelleak-20', '1 catch<' ),
		);
		$outputs['the Gear page\'s embed card']       = array( 'page' => get_post_embed_url( $this->gear_page ) );
		$outputs['the Gear page\'s embed route']      = array(
			'rest'   => '/oembed/1.0/embed',
			'params' => array( 'url' => get_permalink( $this->gear_page ) ),
		);
		$outputs['the search for the Gear list']      = array( 'page' => home_url( '/?s=gear-list' ) );
		$outputs['the search feed for the Gear list'] = array(
			'feed'  => home_url( '/?s=gear-list&feed=rss2' ),
			'shows' => $current_gear,
		);
		// A catch's Gear used shows the gear it was made on, links and all, and the list draws it too.
		$gear_used = array( 'Seaspray Combo', 'Seaspray Rod', 'Rustbucket Reel', 'Glow Grub', 'Brinehook Jig Head' );
		array_push( $outputs['the Exact catch\'s page']['shows'], ...$gear_used, ...array( 'amzn.to/3LeakJig', 'old-reel-9931', 'creel-gear-disclosure' ) );
		array_push( $outputs['the page listing catches']['shows'], ...$gear_used, ...array( 'amzn.to/3LeakJig', 'old-reel-9931' ) );
		$outputs['the search for Gear used']      = array( 'page' => home_url( '/?s=gear-used' ) );
		$outputs['the search feed for Gear used'] = array(
			'feed'  => home_url( '/?s=gear-used&feed=rss2' ),
			'shows' => array( ...$gear_used, 'Where to buy: see the catch' ),
		);
		// A Gear card shows the gear picked, retired since or not, links and all, and its combo the parts
		// it had then: the retired reel, but not the line that's a draft now. Its combo, bait and tackle
		// show their catch counts.
		$outputs['the Gear cards']                 = array(
			'page'  => get_permalink( $this->gear_cards_page ),
			'shows' => array( 'Seaspray Combo', 'Seaspray Rod', 'Rustbucket Reel', 'Gullcry Reel', 'Glow Grub', 'Brinehook Jig Head', 'old-reel-9931', 'tag=creelleak-20', '(paid link)', 'creel-gear-disclosure', '1 catch<' ),
		);
		$outputs['the search for Gear cards']      = array( 'page' => home_url( '/?s=gear-card' ) );
		$outputs['the search feed for Gear cards'] = array(
			'feed'  => home_url( '/?s=gear-card&feed=rss2' ),
			'shows' => array( 'Seaspray Combo', 'Rustbucket Reel', 'Glow Grub' ),
		);
		foreach ( $this->gear as $name => $gear_id ) {
			$outputs[ "the {$name} gear's address" ]              = array( 'page' => home_url( '/?p=' . $gear_id ) );
			$outputs[ "the {$name} gear's address, by its type" ] = array( 'page' => home_url( '/?post_type=' . Gear::POST_TYPE . '&p=' . $gear_id ) );
			$outputs[ "the {$name} gear's address, by its name" ] = array( 'page' => home_url( '/?' . Gear::POST_TYPE . '=' . get_post_field( 'post_name', $gear_id ) ) );
		}
		foreach ( $this->gear_photos as $name => $photo_id ) {
			$outputs[ "the {$name}'s photo's page" ] = array( 'page' => get_attachment_link( $photo_id ) );
		}

		// The main feed holds each published session, with its story and the catches the public sees
		// in it, the lone catch, with its notes but no place, and the post holding every creel block.
		// Feeds and the posts route draw that post's gear without shop links, sending readers to the
		// post (or the Gear page) for them, and its maps as links to see them there. Searched for by
		// its blocks, the post is in the search feeds. RSS 0.92 carries only excerpts, which leave
		// blocks out.
		$every_block       = array( 'Leakcheck every block', 'Where to buy: see the post', 'Where to buy: see the page', 'See the map', 'Seaspray Combo', 'creel-catch-cards', 'creel-session-cards' );
		$published_session = array( get_the_title( $this->published_sessions['Published'] ), 'story of the Published session', get_the_title( $this->published['Exact'] ), 'See the session' );
		$lone_catch        = array( get_the_title( $this->published['Lone'] ), 'notes on the Lone catch', 'See the catch' );
		foreach ( array( 'the main feed', 'the main feed in Atom', 'the main feed in RDF' ) as $output ) {
			$outputs[ $output ]['shows'] = array( ...$every_block, ...$published_session, ...$lone_catch );
		}
		$outputs['the main feed in RSS 0.92']['shows'] = array( 'Leakcheck every block', ...$session_titles, get_the_title( $this->published['Lone'] ) );
		foreach ( array( 'GET /wp/v2/posts', "GET /wp/v2/posts/{$this->every_block_post}" ) as $output ) {
			$outputs[ $output ]['shows'] = $every_block;
		}
		foreach ( array( 'the main feed', 'the main feed in Atom', 'the main feed in RDF', 'the owner\'s author feed', 'GET /wp/v2/posts', "GET /wp/v2/posts/{$this->every_block_post}", 'the search feed for Catch lists', 'the search feed for Session lists', 'the search feed for the Gear list', 'the search feed for Gear used', 'the search feed for Gear cards' ) as $output ) {
			$this->assertArrayHasKey( $output, $outputs );
			foreach ( array_keys( $this->published ) as $name ) {
				$this->may_hold[ $output ][] = "the {$name} catch's photo";
			}
			$this->may_hold[ $output ][] = 'the Retired gear\'s name';
		}

		// The page of each published catch and session lists the published post that mentions it.
		foreach ( array_keys( $this->published ) as $name ) {
			$outputs[ "the {$name} catch's page" ]['shows'][] = $this->published_post_title;
		}
		foreach ( array_keys( $this->published_sessions ) as $name ) {
			$outputs[ "the {$name} session's page" ]['shows'][] = $this->published_post_title;
		}

		// A published catch's or session's page, and its comments feed, show its visitor's comment.
		foreach ( array(
			'catch'   => $this->published,
			'session' => $this->published_sessions,
		) as $kind => $records ) {
			foreach ( array_keys( $records ) as $name ) {
				foreach ( array( 'page', 'comments feed' ) as $output ) {
					$outputs[ "the {$name} {$kind}'s {$output}" ]['shows'][] = "Leakcheck comment on the {$name} {$kind}";
				}
			}
		}

		// The Stats page counts the published catches and sessions, a Hidden catch like any other,
		// with no location. Its totals, for all time and this year, are theirs alone: any other
		// figure counts a catch or session that isn't published, in a page or a feed (or in JSON).
		// So are its graphs' months and moon phases and its species table's counts, and each Best
		// links to a published catch: a draft's address, as the hand-picked walleye's, is a secret.
		$this_year                                = (int) wp_date( 'Y' );
		$outputs['the Stats page']                = array(
			'page'  => get_permalink( $this->stats_page ),
			'shows' => array( 'creel-stats-totals', '<select name="year">', 'creel-stats-months', 'creel-stats-moon-phases', 'creel-stats-table' ),
		);
		$outputs['the Stats page, for this year'] = array(
			'page'  => get_permalink( $this->stats_page ) . '?year=' . $this_year,
			'shows' => array( 'creel-stats-totals', "value=\"{$this_year}\" selected", 'creel-stats-months', 'creel-stats-moon-phases', 'creel-stats-table' ),
		);
		// And counting catches a day fished by month and by moon phase, each one's catches over its
		// days fished.
		$outputs['the Stats page, a day fished']                = array(
			'page'  => get_permalink( $this->a_day_fished_page ),
			'shows' => array( 'creel-stats-totals', 'all years together, a day fished', 'creel-stats-moon-phases-note', 'catches a day fished</strong>' ),
		);
		$outputs['the Stats page, a day fished, for this year'] = array(
			'page'  => get_permalink( $this->a_day_fished_page ) . '?year=' . $this_year,
			'shows' => array( 'creel-stats-totals', "value=\"{$this_year}\" selected", 'creel-stats-moon-phases-note', 'catches a day fished</strong>' ),
		);

		$catches        = array_map( array( Catches::class, 'get' ), $this->published );
		$fished         = array_map( array( Sessions::class, 'get' ), $this->published_sessions );
		$figures        = array();
		$species_counts = array();
		foreach ( array( 0, $this_year ) as $year ) {
			$in_year = static fn( Catch_Fields|Session_Fields $fields ): bool => 0 === $year || (int) substr( $fields->local_date, 0, 4 ) === $year;
			$caught  = array_filter( $catches, $in_year );
			$held    = array_filter( $fished, $in_year );

			$figures['catches'][]  = count( $caught );
			$figures['species'][]  = count( array_unique( array_map( static fn( Catch_Fields $fields ): int => $fields->species->term_id, $caught ) ) );
			$figures['sessions'][] = count( $held );
			$figures['days'][]     = count( array_unique( array( ...array_column( $caught, 'local_date' ), ...array_column( $held, 'local_date' ) ) ) );
			foreach ( array_count_values( array_map( static fn( Catch_Fields $fields ): string => $fields->species->name, $caught ) ) as $name => $count ) {
				$species_counts[ $name ][] = $count;
			}
		}
		// A species' row in the table: its name, then its count.
		foreach ( $species_counts as $name => $counts ) {
			$this->secrets[ "a draft in the Stats page's count of {$name}" ] = '@creel-stats-name\\\\?"[^>]*>' . preg_quote( (string) $name, '@' ) . '<(?:(?!creel-stats-count\\\\?").)*+creel-stats-count\\\\?"[^>]*>(?!(?:' . implode( '|', array_unique( $counts ) ) . ')<)@s';
		}
		$this->assertSame( array( count( $this->published ), count( $this->published_sessions ) ), array( $figures['catches'][0], $figures['sessions'][0] ), 'The check has to reach every published catch and session.' );
		$gap = '(?:\s|\\\\[nt])*';
		foreach ( $figures as $figure => $counts ) {
			$this->secrets[ "a draft in the Stats page's {$figure}" ] = '@creel-stats-' . $figure . '\\\\?">' . $gap . '<dt>(?:(?!</dt>).)*+</dt>' . $gap . '<dd>(?:<a [^>]*>)?+(?!(?:' . implode( '|', array_unique( $counts ) ) . ')<)@s';
		}
		// So are its graph's months, for all time and this year: each month's count, before its name,
		// or counting catches a day fished, its catches over its days fished, then after its name its
		// catches and days fished, or a stub's days fished. The draft session, on a day with nothing
		// published, is no day fished.
		$draft_day = Sessions::get( $this->unpublished_sessions['Draft on a day of its own'] )->local_date;
		$this->assertNotContains( $draft_day, array( ...array_column( $catches, 'local_date' ), ...array_column( $fished, 'local_date' ) ), 'The draft session should be on a day with nothing published: the check has to reach it.' );
		$plural = static fn( int $count, string $one, string $more ): string => 1 === $count ? "1 {$one}" : "{$count} {$more}";
		foreach ( range( 1, 12 ) as $month ) {
			$name   = gmdate( 'F', gmmktime( 0, 0, 0, $month, 1 ) );
			$words  = array();
			$behind = array();
			foreach ( array( 0, $this_year ) as $year ) {
				$in_month = static fn( Catch_Fields|Session_Fields $fields ): bool => ( 0 === $year || (int) substr( $fields->local_date, 0, 4 ) === $year ) && (int) substr( $fields->local_date, 5, 2 ) === $month;
				$caught   = count( array_filter( $catches, $in_month ) );
				$days     = count( array_unique( array( ...array_column( array_filter( $catches, $in_month ), 'local_date' ), ...array_column( array_filter( $fished, $in_month ), 'local_date' ) ) ) );
				$words[]  = 0 === $caught ? 'No catches' : $plural( $caught, 'catch', 'catches' );
				if ( $caught ) {
					$words[]  = number_format_i18n( $caught / $days, 1 ) . ' catches a day fished';
					$behind[] = $plural( $caught, 'catch', 'catches' ) . ' in ' . $plural( $days, 'day', 'days' );
				} elseif ( $days ) {
					$behind[] = $plural( $days, 'day fished', 'days fished' );
				}
			}
			$words  = array_map( static fn( string $word ): string => preg_quote( $word, '@' ), array_unique( $words ) );
			$behind = array_map( static fn( string $word ): string => preg_quote( $word, '@' ), array_unique( $behind ) );

			$this->secrets[ "a draft in the Stats page's catches in {$name}" ]                 = '@<strong>(?!(?:' . implode( '|', $words ) . ')</strong>)[^<]*+</strong> <span>' . $name . '[ ,]@';
			$this->secrets[ "a draft in the Stats page's catches and days fished in {$name}" ] = '@</strong> <span>' . $name . '[^<]*? · (?!(?:' . implode( '|', $behind ) . ')</span>)@';
		}
		// And its moon phases, for all time and this year: each phase's count, before its name, or
		// counting catches a day fished, its catches over its days fished, then after its name its
		// catches and days fished, or a stub's days fished. The Draft catch shares a published
		// catch's day and phase, so a count of more holds it. A day fished counts in each phase its
		// published catches were caught in, or with none in the phase at its session's midday, as the
		// draft session's would.
		$phase_of = static fn( int $catch_id ): string => Conditions::found( $catch_id )[ Conditions::MOON_PHASE ] ?? '';
		$this->assertContains( $phase_of( $this->unpublished['Draft'] ), array_map( $phase_of, $this->published ), 'The Draft catch should share a published catch\'s moon phase: the check has to reach it.' );
		$this->assertContains( Catches::get( $this->unpublished['Draft'] )->local_date, array_column( $catches, 'local_date' ), 'And its day.' );
		$midday_of = static fn( Session_Fields $fields ): string => Sun_Moon::moon_phase( Local_Time::moment( $fields->local_date, '12:00', $fields->utc_offset_given ? $fields->utc_offset : '', $fields->time_zone ) );
		foreach ( Conditions::moon_phases() as $phase => $name ) {
			$words  = array();
			$behind = array();
			foreach ( array( 0, $this_year ) as $year ) {
				$in_year = static fn( string $date ): bool => 0 === $year || (int) substr( $date, 0, 4 ) === $year;
				$at_days = array();
				foreach ( $this->published as $seeded => $catch_id ) {
					if ( $in_year( $catches[ $seeded ]->local_date ) ) {
						$at_days[ $catches[ $seeded ]->local_date ][ $phase_of( $catch_id ) ] = true;
					}
				}
				foreach ( $fished as $fields ) {
					if ( $in_year( $fields->local_date ) && ! isset( $at_days[ $fields->local_date ] ) ) {
						$at_days[ $fields->local_date ] = array( $midday_of( $fields ) => true );
					}
				}
				$caught = count( array_filter( $this->published, static fn( int $catch_id ): bool => $in_year( Catches::get( $catch_id )->local_date ) && $phase_of( $catch_id ) === $phase ) );
				$days   = count( array_filter( $at_days, static fn( array $phases ): bool => isset( $phases[ $phase ] ) ) );

				$words[] = 0 === $caught ? 'No catches' : $plural( $caught, 'catch', 'catches' );
				if ( $caught ) {
					$words[]  = number_format_i18n( $caught / $days, 1 ) . ' catches a day fished';
					$behind[] = $plural( $caught, 'catch', 'catches' ) . ' in ' . $plural( $days, 'day', 'days' );
				} elseif ( $days ) {
					$behind[] = $plural( $days, 'day fished', 'days fished' );
				}
			}
			$words  = array_map( static fn( string $word ): string => preg_quote( $word, '@' ), array_unique( $words ) );
			$behind = array_map( static fn( string $word ): string => preg_quote( $word, '@' ), array_unique( $behind ) );

			$this->secrets[ "a draft in the Stats page's catches at {$name}" ]                 = '@<strong>(?!(?:' . implode( '|', $words ) . ')</strong>)[^<]*+</strong> <span>' . $name . '[ ,<]@';
			$this->secrets[ "a draft in the Stats page's catches and days fished at {$name}" ] = '@</strong> <span>' . $name . '[^<]*? · (?!(?:' . implode( '|', $behind ) . ')</span>)@';
		}
		// A species' page counts its published catches of all time: the walleye's, the only species
		// seen, as Caught. Any other count holds a draft, as the hand-picked walleye.
		$walleyes = count( wp_list_filter( array_column( $catches, 'species' ), array( 'name' => 'Walleye' ) ) );
		$this->secrets['a draft in a species page\'s Caught'] = '@creel-species-caught\\\\?">' . $gap . '<dt>(?:(?!</dt>).)*+</dt>' . $gap . '<dd>(?:<a [^>]*>)?+(?!' . $walleyes . '<)@s';

		// The Like sections' counts, asked for every seeded record: only the published catches,
		// sessions and posts take likes, and the route leaves the others out.
		$published_records                    = array( ...array_values( $this->published ), ...array_values( $this->published_sessions ), $this->every_block_post );
		$outputs['the likes of every record'] = array(
			'rest'   => '/creel/v1/likes',
			'params' => array( 'ids' => implode( ',', array( ...$published_records, ...array_values( $this->unpublished ), ...array_values( $this->unpublished_sessions ), ...array_values( $this->gear ), $this->catches_page, $this->sessions_page, $this->gear_page, $this->map_page, $this->stats_page ) ) ),
			'shows'  => array_map( static fn( int $record_id ): string => "\"{$record_id}\":0", $published_records ),
		);

		$this->assertArrayHasKey( 'GET /wp/v2/catches/' . $this->published['Exact'], $outputs, 'The REST crawl should fill in routes with the seeded records.' );
		$this->assertArrayHasKey( 'GET /wp/v2/sessions/' . $this->published_sessions['Published'], $outputs, 'The REST crawl should fill in routes with the seeded sessions.' );

		return $outputs;
	}

	/**
	 * Adds a catch to the journal, with a private note, and notes its secrets.
	 *
	 * @param string               $name   What the catch is, such as Exact.
	 * @param array<string, mixed> $fields Its fields, as Catches::create() takes them.
	 * @param string               $status publish, draft, trash, password or private (published,
	 *                                     then given a password or Private: see ask_for_a_lock()).
	 */
	private function seed_catch( string $name, array $fields, string $status = 'publish' ): void {
		// With a time, so a sun stage is worked out from its position.
		$fields  += array(
			'species'      => 'Walleye',
			'local_date'   => wp_date( 'Y-m-d' ),
			'local_time'   => '06:32',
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
		// A clip too, saying where it was taken, wherever creel has ffmpeg to strip it. The Lone
		// catch's is cleaned without ffmpeg on any server, saying where in every place the cleaner
		// covers (its tracks beyond the picture and sound, free space, and among its frames where no
		// track points too), and played as uploaded: visitors can download it as it's stored. Its
		// poster's name starts with the clip's.
		$cleaned = 'Lone' === $name;
		if ( $cleaned || Ffmpeg::available() || getenv( 'CREEL_TESTS_NEED_FFMPEG' ) ) {
			$video_name              = sanitize_title( $name ) . '-catch-video';
			$position                = sprintf( '%+08.4f%+09.4f/', $fields['position']->latitude, $fields['position']->longitude );
			$this->video_positions[] = substr( $position, 0, 8 );
			if ( $cleaned ) {
				$this->without_ffmpeg();
				array_push( $this->video_positions, ...array_values( Sample_Video::position_forms( $position ) ) );
				$clip = Sample_Video::skeleton( 'avc1', 'mp4a' )
					->at( $position )
					->at_3gpp( $fields['position']->latitude, $fields['position']->longitude )
					->as_iphone( '2025-06-14T06:32:10-0500', $position )
					->with_xmp( $position )
					->with_uuid( $position )
					->with_track( 'soun', 'apac', Sample_Video::frame( 'apac' ) )
					->with_apple_metadata_track( $position )
					->with_gopro_telemetry( $position )
					->with_dji_track( $position )
					->with_free_space( $position )
					->with_dashcam_gps( $position )
					->bytes();
			} elseif ( 'Hidden' === $name ) {
				// An AVCHD camcorder's, which writes where it was into the picture itself too.
				$clip = Sample_Video::camcorder_clip( $position )->at( $position )->bytes();
			} else {
				$clip = Sample_Video::clip()->at( $position )->turned( 90 )->bytes();
			}
			$uploaded = $this->upload_file( $clip, $video_name . '.mp4', array( 'record' => $catch_id ) );
			$this->with_ffmpeg_again();
			$this->assertSame( 200, $uploaded->get_status(), "The {$name} catch's video should upload: " . $this->refusal( $uploaded ) );
			$this->videos[ $name ]                        = $uploaded->get_data()['added']['attachment'];
			$this->secrets[ "the {$name} catch's video" ] = $this->pattern_for( $video_name );
		}
		if ( 'draft' !== $status ) {
			$this->assertTrue( Catches::publish( $catch_id ) );
		}
		if ( 'trash' === $status ) {
			wp_trash_post( $catch_id );
		}
		if ( in_array( $status, array( 'password', 'private' ), true ) ) {
			$this->ask_for_a_lock( $catch_id, $status );
		}

		$this->secrets['a private note']                  = $this->pattern_for( 'behind the old mill' );
		$this->secrets[ "the {$name} catch's latitude" ]  = $this->pattern_for( $this->degrees_as_written( $fields['position']->latitude ) );
		$this->secrets[ "the {$name} catch's longitude" ] = $this->pattern_for( $this->degrees_as_written( $fields['position']->longitude ) );
		// Its position as its weather is looked up: rounded to 2 decimals (about 1 km).
		list( $latitude, $longitude )                             = Weather_Source::place( $fields['position'] );
		$this->secrets[ "the {$name} catch's rounded latitude" ]  = $this->rounded_pattern_for( $latitude );
		$this->secrets[ "the {$name} catch's rounded longitude" ] = $this->rounded_pattern_for( $longitude );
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
			$this->may_hold['the Exact catch\'s page'] = array( 'the Exact catch\'s latitude', 'the Exact catch\'s longitude', 'the Exact catch\'s rounded latitude', 'the Exact catch\'s rounded longitude' );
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
	 * @param string               $status   publish, draft, trash, password or private (published,
	 *                                       then given a password or Private: see ask_for_a_lock()).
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
		if ( in_array( $status, array( 'password', 'private' ), true ) ) {
			$this->ask_for_a_lock( $session_id, $status );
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
	 * Adds a species to the journal with all a species holds: a scientific name, another name, a
	 * description, and a photo uploaded to the Media Library that says where it was taken.
	 *
	 * @param string   $name            Its name.
	 * @param string   $scientific_name Its scientific name.
	 * @param string   $other_name      Its other name.
	 * @param string   $description     Its description.
	 * @param Position $photo_at        Where its photo says it was taken.
	 */
	private function seed_species( string $name, string $scientific_name, string $other_name, string $description, Position $photo_at ): void {
		// It has had another photo before this one.
		foreach ( array( 'earlier photo', 'photo' ) as $photo ) {
			$uploaded = $this->upload_to_media_library(
				Sample_Image::jpeg( 400, 200 )->taken( '2025:06:16 08:02:40', '47', '-05:00' )->at( $photo_at->latitude, $photo_at->longitude )->bytes(),
				sanitize_title( "{$name} species {$photo}" ) . '.jpg'
			);
			$this->assertSame( 201, $uploaded->get_status(), "The {$name} species' {$photo} should upload." );
			$this->species_photos[ "the {$name} species' {$photo}" ] = $uploaded->get_data()['id'];
		}
		$species_id = Species::create(
			array(
				'name'            => $name,
				'scientific_name' => $scientific_name,
				'other_names'     => array( $other_name ),
				'description'     => $description,
				'photo'           => $this->species_photos[ "the {$name} species' earlier photo" ],
			)
		);
		$this->assertIsInt( $species_id );
		$this->assertTrue( Species::update( $species_id, array( 'photo' => $this->species_photos[ "the {$name} species' photo" ] ) ) );
		$this->species[ $name ] = $species_id;

		$this->secrets[ "the {$name} species' photo's latitude" ]  = $this->pattern_for( $this->degrees_as_written( $photo_at->latitude ) );
		$this->secrets[ "the {$name} species' photo's longitude" ] = $this->pattern_for( $this->degrees_as_written( $photo_at->longitude ) );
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
	 * Saves a published catch or session asking for WordPress's Password protected or Private, as
	 * its Visibility, Quick Edit or WP-CLI asks for them. creel keeps it a draft with no password
	 * instead (Record_Visibility), so nothing of it is public.
	 *
	 * @param int    $record_id The record's ID.
	 * @param string $lock      password or private.
	 */
	private function ask_for_a_lock( int $record_id, string $lock ): void {
		$asked = 'password' === $lock ? array( 'post_password' => 'trout' ) : array( 'post_status' => 'private' );
		$this->assertSame( $record_id, wp_update_post( array( 'ID' => $record_id ) + $asked ), "The record should save, asked for {$lock}." );
	}

	/**
	 * The query of an address picking every sun stage and moon phase, as the filters' form sends it.
	 */
	private function every_sun_stage_and_moon_phase(): string {
		return implode( '&', array( ...array_map( static fn( string $stage ): string => 'sun=' . $stage, Sun_Moon::SUN_STAGES ), ...array_map( static fn( string $phase ): string => 'moon=' . $phase, Sun_Moon::MOON_PHASES ) ) );
	}

	/**
	 * The query of an address picking every month, as the filters' form sends it.
	 */
	private function every_month(): string {
		return implode( '&', array_map( static fn( int $month ): string => 'month=' . $month, range( 1, 12 ) ) );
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
	 * A pattern matching a latitude or longitude rounded to 2 decimals, without its sign, as a number
	 * of its own: never the start of one with more decimals, such as a cell's edge.
	 *
	 * @param string $degrees The latitude or longitude, rounded, such as -125.00.
	 */
	private function rounded_pattern_for( string $degrees ): string {
		return '@(?<![\d.])' . preg_quote( ltrim( $degrees, '-' ), '@' ) . '(?!\d)@';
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
	 * stored copy of every photo, and every video, so a file someone finds by its address leaks
	 * nothing either. A clip played as uploaded is downloaded as it's stored.
	 */
	private function assertNoStoredFileSaysWhereItWasTaken(): void {
		$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( wp_upload_dir()['basedir'], FilesystemIterator::SKIP_DOTS ) );
		$found  = 0;
		$videos = 0;
		foreach ( $files as $file ) {
			$exif = @exif_read_data( $file->getPathname(), null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It warns about files without EXIF.
			$this->assertArrayNotHasKey( 'GPS', (array) $exif, $file->getFilename() . ' says where it was taken.' );
			++$found;
			if ( 'mp4' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$video = Video_File::from_file( $file->getPathname() );
			$this->assertNotNull( $video, $file->getFilename() . ' should be a video creel reads.' );
			$this->assertFalse( $video->holds_position(), $file->getFilename() . ' says where it was made.' );
			$bytes = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored file.
			foreach ( $this->video_positions as $position ) {
				$this->assertStringNotContainsString( $position, $bytes, $file->getFilename() . ' says where it was made.' );
			}
			$this->assertStringNotContainsString( 'GPSLatitude', $bytes, $file->getFilename() . ' says where it was made, in XMP.' );
			++$videos;
		}
		$this->assertGreaterThanOrEqual( count( $this->videos ), $videos, 'The check has to reach every stored clip, and the kept originals.' );
		$this->assertGreaterThanOrEqual( count( $this->photos ) + count( $this->videos ), $found, 'The check has to reach the stored files.' );
	}

	/**
	 * Every GET route WordPress's REST API serves, with its parts filled in wherever the route takes
	 * them: each seeded record, the owner, and creel's types, blocks and layouts.
	 *
	 * @return string[] The routes to request.
	 */
	private function rest_routes_filled_in(): array {
		$sessions = array( ...array_values( $this->published_sessions ), ...array_values( $this->unpublished_sessions ) );
		$values   = array_map( 'strval', array( ...array_values( $this->published ), ...array_values( $this->unpublished ), ...$sessions, ...array_values( $this->photos ), ...array_values( $this->videos ), ...array_map( array( Videos::class, 'poster_of' ), array_values( $this->videos ) ), ...array_values( $this->session_photos ), ...array_values( $this->gear ), ...array_values( $this->gear_photos ), ...array_values( $this->species_photos ), $this->list_page, $this->session_list_page, $this->catch_lists_page, $this->session_lists_page, $this->catches_page, $this->sessions_page, $this->gear_page, $this->gear_cards_page, $this->map_page, $this->maps_page, $this->stats_page, $this->a_day_fished_page, $this->every_block_post, $this->owner ) );
		foreach ( array( ...$sessions, ...array_values( $this->gear ) ) as $post_id ) {
			$values[] = get_post_field( 'post_name', $post_id );
		}
		foreach ( wp_get_object_terms( array_values( $this->gear ), array( Gear::BAIT_TYPE, Gear::TACKLE_TYPE ) ) as $type ) {
			$values[] = (string) $type->term_id;
			$values[] = $type->slug;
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
	 * @param array<string, mixed> $output The output, as public_outputs() gives it. A page's part
	 *                                     is one block of it, by its name without creel/.
	 * @return array{status: int, body: string} The HTTP status, and what was sent.
	 */
	private function request( array $output ): array {
		if ( isset( $output['page'] ) ) {
			$page = $this->request_page( $output['page'] );

			return array(
				'status' => $page['status'],
				'body'   => isset( $output['part'] ) ? $this->section( $output['part'], $page['html'] ) : $page['html'],
			);
		}
		if ( isset( $output['feed'] ) ) {
			$body = $this->request_feed( $output['feed'] );

			return array(
				'status' => is_404() ? 404 : 200,
				'body'   => $body,
			);
		}
		if ( isset( $output['admin_post'] ) ) {
			return $this->request_admin_post( $output['admin_post'] );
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
	 * Follows a link to an admin-post.php action, as wp-admin/admin-post.php runs it for the signed-in
	 * user (or a visitor).
	 *
	 * @param string $link The link.
	 * @return array{status: int, body: string} The HTTP status, and what was sent.
	 */
	private function request_admin_post( string $link ): array {
		wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $_GET );
		$_REQUEST = $_GET;
		$status   = 200;
		$refusal  = '';
		ob_start();
		try {
			do_action( ( is_user_logged_in() ? 'admin_post_' : 'admin_post_nopriv_' ) . $_GET['action'] );
		} catch ( WPDieException $refused ) {
			$status  = (int) $refused->getCode();
			$refusal = $refused->getMessage();
		} finally {
			$sent     = (string) ob_get_clean();
			$_GET     = array();
			$_REQUEST = array();
		}

		return array(
			'status' => $status,
			'body'   => $sent . $refusal,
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
		$body     = html_entity_decode( str_replace( '\\/', '/', $body ), ENT_QUOTES | ENT_HTML5 );
		$may_hold = $this->may_hold[ $output ] ?? array();
		// What the Published session's story places shows wherever the story does.
		if ( str_contains( $body, 'story of the Published session' ) ) {
			$may_hold = array( ...$may_hold, ...$this->placed_in_story );
		}
		foreach ( $this->secrets as $secret => $pattern ) {
			if ( in_array( $secret, $may_hold, true ) ) {
				continue;
			}
			$this->assertSame( 0, preg_match( $pattern, $body ), "{$output}, {$who}, holds {$secret}." );
		}
	}
}
