<?php
/**
 * Loads a sample journal into a site running this release of creel, for the "upgrade from the last
 * release" check (bin/check-upgrade.sh), then writes what it made as JSON to the file it's given.
 *
 * The check runs the loader of the release it upgrades from, so the journal is made through that
 * release's own data layer, in that release's shape. A later release's check-journal.php reads the
 * JSON and checks the journal through its own data layer once creel has upgraded it. Whatever a
 * release adds to the journal goes here too, and into what's written.
 *
 * Everything is made up: the positions are out at sea, and the photos are drawn and the video made
 * by ffmpeg, which the loader needs, the catch's with fake GPS. A second clip, its boxes alone, is
 * cleaned with ffmpeg hidden and played as uploaded, as a site without ffmpeg takes one. As in
 * the leak check, each position has a 1 as its fourth decimal, so check-journal.php finds it in a page
 * that rounds it to three decimals as well as one that cuts it there.
 *
 * Run it with WP-CLI on a site with creel active:
 * wp eval-file tests/upgrade/load-sample-journal.php <journal.json>
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Conditions_Queue;
use Creel\First_Published;
use Creel\Gear;
use Creel\Likes;
use Creel\Locations;
use Creel\Position;
use Creel\Record_Files;
use Creel\Sessions;
use Creel\Settings;
use Creel\Species;
use Creel\Starting_Content;
use Creel\Web_Versions;

defined( 'ABSPATH' ) || exit;

if ( empty( $args[0] ) ) {
	WP_CLI::error( 'Give the file to write the journal to.' );
}

require_once __DIR__ . '/../support/Sample_Image.php';
require_once __DIR__ . '/../support/Sample_Video.php';
require_once __DIR__ . '/../support/Fake_Open_Meteo.php';
require_once __DIR__ . '/../support/Fake_Usgs.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

// The journal belongs to the site's angler, its first administrator.
wp_set_current_user(
	(int) current(
		get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
				'number' => 1,
			)
		)
	)
);

// Locations: one the public sees, on a river with a made-up gauge (Fake_Usgs's), and a Hidden one
// whose name no page may show. A gauge's name and ID show only in wp-admin.
$locations      = array(
	'seen'   => array(
		'name'          => 'Sample Breakwater',
		'privacy_level' => 'exact',
		'description'   => 'A made-up location for the upgrade check.',
		'gauge'         => array(
			'id'   => 'USGS-99990001',
			'name' => Fake_Usgs::GAUGES['USGS-99990001'][0],
		),
	),
	'hidden' => array(
		'name'          => 'Sample Hidden Pond',
		'privacy_level' => 'hidden',
		'description'   => 'Sample description of a hidden location',
		'gauge'         => null,
	),
);
$made_locations = array();
foreach ( $locations as $name => $sample ) {
	$location_id = Locations::create(
		$sample['name'],
		array(
			'privacy_level' => $sample['privacy_level'],
			'description'   => $sample['description'],
		)
	);
	$gauged      = is_wp_error( $location_id ) ? $location_id : Locations::update( $location_id, array( 'gauge' => $sample['gauge'] ) );
	if ( is_wp_error( $gauged ) ) {
		WP_CLI::error( "Couldn't make the {$name} location: " . $gauged->get_error_message() );
	}
	$made_locations[ $name ] = array( 'id' => $location_id ) + $sample;
}

// Species: one from the species list, with other names, a description and a photo the angler
// added, and one typed, whose size estimates use a formula picked on its screen (the one from the
// list takes its fish's). The published catch's Smallmouth Bass is the one from the list.
$species_made = static function ( int $species_id ): array {
	$species = Species::get( $species_id );

	return array(
		'id'              => $species->id,
		'name'            => $species->name,
		'scientific_name' => $species->scientific_name,
		'other_names'     => $species->other_names,
		'list_fish'       => $species->list_fish,
		'description'     => $species->description,
		'photo'           => $species->photo,
		'size_estimates'  => $species->size_estimates,
		'size_formula'    => Species::size_formula( $species )?->id,
	);
};
$made_species = array();
foreach ( array(
	'from_list' => array(
		'list_fish'   => 'itis:550562',
		'other_names' => array( 'Smallie', 'Bronzeback' ),
		'description' => "Sample description: a made-up note on the species.\n\nA second paragraph.",
		'photo'       => 'creel-sample-species-photo.jpg',
	),
	'typed'     => array(
		'name'           => 'Sample Tiger Muskie',
		'size_estimates' => 'tiger-muskellunge',
	),
) as $name => $sample ) {
	$species_id = isset( $sample['list_fish'] ) ? Species::create_from_list( $sample['list_fish'] ) : Species::create( array( 'name' => $sample['name'] ) );
	$changes    = array_intersect_key( $sample, array_flip( array( 'other_names', 'description', 'size_estimates' ) ) );
	if ( ! is_wp_error( $species_id ) && isset( $sample['photo'] ) ) {
		$file = wp_tempnam( 'creel-sample.jpg' );
		file_put_contents( $file, Sample_Image::jpeg( 300, 200 )->bytes() );
		$changes['photo'] = media_handle_sideload(
			array(
				'name'     => $sample['photo'],
				'tmp_name' => $file,
			)
		);
		if ( is_wp_error( $changes['photo'] ) ) {
			WP_CLI::error( "Couldn't add the {$name} species' photo: " . $changes['photo']->get_error_message() );
		}
	}
	if ( ! is_wp_error( $species_id ) && $changes ) {
		$updated    = Species::update( $species_id, $changes );
		$species_id = is_wp_error( $updated ) ? $updated : $species_id;
	}
	if ( is_wp_error( $species_id ) ) {
		WP_CLI::error( "Couldn't make the {$name} species: " . $species_id->get_error_message() );
	}
	$made_species[ $name ] = $species_made( $species_id );
}

$catches = array(
	'published'   => array(
		'fields'   => array(
			'species'          => 'Smallmouth Bass',
			'local_date'       => '2026-06-14',
			'local_time'       => '06:32',
			'utc_offset'       => '-05:00',
			'length_cm'        => '43.815',
			'weight_kg'        => '1.5',
			'kept_or_released' => 'released',
			'notes'            => "Sample notes: a made-up catch for the upgrade check.\n\nA second paragraph.",
			'private_note'     => 'Sample private note, never shown to visitors',
			'featured'         => true,
		),
		'at'       => array( 12.3451789, -45.6781123 ),
		'location' => 'seen',
		'publish'  => true,
		'photo'    => array( 12.3451789, -45.6781123 ),
		'video'    => '+12.3451789-045.6781123/',
	),
	'given_title' => array(
		'fields'             => array(
			'species'       => 'Walleye',
			'local_date'    => '2026-07-02',
			'title'         => 'Sample given title',
			'privacy_level' => 'hidden',
			'private_note'  => 'Sample private note of a hidden catch',
		),
		'at'                 => array( -20.5431101, 60.2461013 ),
		'location'           => 'hidden',
		'publish'            => true,
		'played_as_uploaded' => '-20.5431101+060.2461013/',
	),
	// The draft is the angler's pick for the Yellow Perch's personal best, which counts once it's
	// published.
	'draft'       => array(
		'fields'  => array(
			'species'     => 'Yellow Perch',
			'notes'       => 'Sample notes of a draft, which has no date yet.',
			'hand_picked' => true,
		),
		'publish' => false,
	),
);

// Uploaded video originals are kept, so the journal holds a kept original beside each video's web
// version. Each catch's weather is looked up, from Open-Meteo faked with its recorded answer, and
// its water, from the USGS faked, so the published catch, which has a time and position at the
// location with a gauge, has its weather and water.
update_option( Settings::OPTION, array( 'keep_video_originals' => true ) + (array) get_option( Settings::OPTION, array() ) );
$open_meteo = new Fake_Open_Meteo();
$usgs       = new Fake_Usgs();
update_option(
	Settings::OPTION,
	array(
		'look_up_weather' => true,
		'look_up_gauges'  => true,
	) + (array) get_option( Settings::OPTION, array() )
);

$made   = array();
$videos = array();
foreach ( $catches as $name => $sample ) {
	$fields = $sample['fields'];
	if ( isset( $sample['at'] ) ) {
		$fields['position'] = new Position( ...$sample['at'] );
	}
	if ( isset( $sample['location'] ) ) {
		$fields['location'] = $made_locations[ $sample['location'] ]['id'];
	}

	$catch_id = Catches::create( $fields );
	if ( is_wp_error( $catch_id ) ) {
		WP_CLI::error( "Couldn't make the {$name} catch: " . $catch_id->get_error_message() );
	}

	$photos = 0;
	if ( isset( $sample['photo'] ) ) {
		$file = wp_tempnam( 'creel-sample.jpg' );
		file_put_contents( $file, Sample_Image::jpeg( 400, 200 )->taken( '2026:06:14 06:32:10', '47', '-05:00' )->at( ...$sample['photo'] )->bytes() );
		$attachment_id = media_handle_sideload(
			array(
				'name'     => 'creel-sample-photo.jpg',
				'tmp_name' => $file,
			),
			$catch_id
		);
		if ( is_wp_error( $attachment_id ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's photo: " . $attachment_id->get_error_message() );
		}
		$added = Record_Files::add( $catch_id, $attachment_id );
		if ( is_wp_error( $added ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's photo: " . $added->get_error_message() );
		}
		++$photos;
	}

	$video_count = 0;
	if ( isset( $sample['video'] ) ) {
		$file = wp_tempnam( 'creel-sample.mp4' );
		file_put_contents( $file, Sample_Video::clip()->at( $sample['video'] )->turned( 90 )->bytes() );
		$attachment_id = media_handle_sideload(
			array(
				'name'     => 'creel-sample-video.mp4',
				'tmp_name' => $file,
			),
			$catch_id
		);
		if ( is_wp_error( $attachment_id ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's video: " . $attachment_id->get_error_message() );
		}
		$added = Record_Files::add( $catch_id, $attachment_id );
		if ( is_wp_error( $added ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's video: " . $added->get_error_message() );
		}
		$videos[ $attachment_id ] = $name;
		++$video_count;
	}

	$played_as_uploaded = 0;
	if ( isset( $sample['played_as_uploaded'] ) ) {
		// ffmpeg hidden, as on a server without it.
		$system_path = getenv( 'PATH' );
		$none        = get_temp_dir() . 'creel-no-ffmpeg';
		wp_mkdir_p( $none );
		putenv( 'PATH=' . $none ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Where creel looks for ffmpeg.
		$file = wp_tempnam( 'creel-sample.mov' );
		file_put_contents( $file, Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->at( $sample['played_as_uploaded'] )->with_xmp( $sample['played_as_uploaded'] )->bytes() );
		$attachment_id = media_handle_sideload(
			array(
				'name'     => 'creel-sample-clip.mov',
				'tmp_name' => $file,
			),
			$catch_id
		);
		putenv( 'PATH=' . $system_path ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Gives back the path.
		if ( is_wp_error( $attachment_id ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's clip played as uploaded: " . $attachment_id->get_error_message() );
		}
		$added = Record_Files::add( $catch_id, $attachment_id );
		if ( is_wp_error( $added ) ) {
			WP_CLI::error( "Couldn't add the {$name} catch's clip played as uploaded: " . $added->get_error_message() );
		}
		if ( Web_Versions::PLAYED_AS_UPLOADED !== Web_Versions::status( $attachment_id ) ) {
			WP_CLI::error( "The {$name} catch's clip isn't played as uploaded." );
		}
		++$video_count;
		++$played_as_uploaded;
	}

	if ( $sample['publish'] ) {
		$published = Catches::publish( $catch_id );
		if ( is_wp_error( $published ) ) {
			WP_CLI::error( "Couldn't publish the {$name} catch: " . $published->get_error_message() );
		}
	}

	$made[ $name ] = array(
		'id'              => $catch_id,
		'published'       => $sample['publish'],
		'fields'          => $sample['fields'],
		'position'        => $sample['at'] ?? null,
		'location'        => isset( $sample['location'] ) ? $made_locations[ $sample['location'] ]['name'] : null,
		'photos'          => $photos,
		'videos'          => $video_count,
		'as_uploaded'     => $played_as_uploaded,
		'first_published' => First_Published::of( $catch_id )?->format( DATE_ATOM ),
		'conditions'      => Conditions::found( $catch_id ),
	);
}

// The videos' web versions, made by the background job, one a run, as the check's site runs no
// WP-Cron.
$runs = count( $videos );
for ( $run = 0; $run < $runs; ++$run ) {
	do_action( Web_Versions::JOB );
}
foreach ( $videos as $attachment_id => $name ) {
	if ( ! Web_Versions::is_ready( $attachment_id ) || '' === Web_Versions::kept_original( $attachment_id ) ) {
		WP_CLI::error( "The {$name} catch's video has no web version, or no kept original." );
	}
	$made[ $name ]['kept_originals'] = ( $made[ $name ]['kept_originals'] ?? 0 ) + 1;
}

// A species merged into another once the public saw it: the given-title catch moves to a typed
// species, which then has a page, and that species is merged into the catch's Walleye. Walleye
// gets its name as another name, and its page's address leads to Walleye's page.
$walleye_id = Catches::get( $made['given_title']['id'] )->species->term_id;
$merged_id  = Species::create( array( 'name' => 'Sample Yellow Pike' ) );
$merged     = is_wp_error( $merged_id ) ? $merged_id : Catches::update( $made['given_title']['id'], array( 'species' => $merged_id ) );
if ( ! is_wp_error( $merged ) ) {
	$merged_from = get_term_link( $merged_id, Species::TAXONOMY );
	$merged      = Species::merge( $merged_id, $walleye_id );
}
if ( is_wp_error( $merged ) ) {
	WP_CLI::error( "Couldn't merge a species into Walleye: " . $merged->get_error_message() );
}
$made_species['merged_into'] = array( 'merged_from' => $merged_from ) + $species_made( $walleye_id );

// Fishing sessions: one at the location the public sees, holding the published catch, with a
// cover the angler picked, and one at the Hidden location, whose title and page never name it.
$sessions      = array(
	'published'       => array(
		'fields'   => array(
			'local_date'   => '2026-06-14',
			'start_time'   => '05:45',
			'end_time'     => '09:30',
			'utc_offset'   => '-05:00',
			'story'        => 'Sample story of a made-up fishing session.',
			'private_note' => 'Sample private note of a session, never shown to visitors',
		),
		'location' => 'seen',
		'catches'  => array( 'published' ),
		'cover'    => array( 21.6141357, -38.2971357 ),
	),
	'hidden_location' => array(
		'fields'   => array(
			'local_date' => '2026-07-02',
			'start_time' => '22:00',
			'end_time'   => '01:30',
		),
		'location' => 'hidden',
		'catches'  => array( 'given_title' ),
	),
);
$made_sessions = array();
foreach ( $sessions as $name => $sample ) {
	$session_id = Sessions::create( $sample['fields'] + array( 'location' => $made_locations[ $sample['location'] ]['id'] ) );
	$done       = is_wp_error( $session_id ) ? $session_id : Sessions::add_catches( $session_id, array_map( static fn( string $catch_name ): int => $made[ $catch_name ]['id'], $sample['catches'] ) );
	$done       = is_wp_error( $done ) ? $done : Sessions::publish( $session_id );
	if ( is_wp_error( $done ) ) {
		WP_CLI::error( "Couldn't make the {$name} session: " . $done->get_error_message() );
	}

	// A photo uploaded to the session, saying where it was taken, as its cover.
	$cover = 0;
	if ( isset( $sample['cover'] ) ) {
		$file = wp_tempnam( 'creel-sample.jpg' );
		file_put_contents( $file, Sample_Image::jpeg( 400, 200 )->taken( '2026:06:14 07:12:40', '47', '-05:00' )->at( ...$sample['cover'] )->bytes() );
		$cover = media_handle_sideload(
			array(
				'name'     => 'creel-sample-session-cover.jpg',
				'tmp_name' => $file,
			),
			$session_id
		);
		$done  = is_wp_error( $cover ) ? $cover : Sessions::update( $session_id, array( 'cover' => $cover ) );
		if ( is_wp_error( $done ) ) {
			WP_CLI::error( "Couldn't give the {$name} session its cover: " . $done->get_error_message() );
		}
	}

	$made_sessions[ $name ] = array(
		'id'              => $session_id,
		'fields'          => $sample['fields'],
		'location'        => $made_locations[ $sample['location'] ]['name'],
		'catches'         => $sample['catches'],
		'title'           => get_the_title( $session_id ),
		'cover'           => $cover,
		'first_published' => First_Published::of( $session_id )?->format( DATE_ATOM ),
	);
}

// Gear: a combo of a rod, a reel and a line, a bait of a type with an affiliate link, terminal
// tackle, and a retired reel, which the Gear page never shows. Activation made the Gear page.
$gear      = array(
	'rod'     => array(
		'name' => 'Sample Surf Rod',
		'kind' => 'rod',
		'note' => 'Sample note: a made-up rod for the upgrade check.',
	),
	'reel'    => array(
		'name' => 'Sample Spinning Reel',
		'kind' => 'reel',
	),
	'line'    => array(
		'name'       => 'Sample 15 lb Braid',
		'kind'       => 'line',
		'shop_links' => array(
			array(
				'shop'      => 'Sample Tackle',
				'address'   => 'https://tackle.example/sample-braid',
				'affiliate' => false,
			),
		),
	),
	'combo'   => array(
		'name'  => 'Sample Surf Combo',
		'kind'  => 'combo',
		'parts' => array(
			'rod'       => 'rod',
			'reel'      => 'reel',
			'main_line' => 'line',
		),
	),
	'bait'    => array(
		'name'       => 'Sample Paddle Tail',
		'kind'       => 'bait',
		'type'       => 'Soft plastic',
		'shop_links' => array(
			array(
				'shop'      => 'Amazon',
				'address'   => 'https://www.amazon.com/dp/B0SAMPLE01?tag=creelsample-20&th=1',
				'affiliate' => true,
			),
		),
	),
	'tackle'  => array(
		'name' => 'Sample Jig Head',
		'kind' => 'tackle',
	),
	'retired' => array(
		'name'    => 'Sample Worn-Out Reel',
		'kind'    => 'reel',
		'retired' => true,
	),
);
$made_gear = array();
foreach ( $gear as $name => $sample ) {
	$fields = $sample;
	unset( $fields['parts'] );
	foreach ( $sample['parts'] ?? array() as $part => $part_name ) {
		$fields[ $part ] = $made_gear[ $part_name ]['id'];
	}

	$gear_id = Gear::create( $fields );
	if ( is_wp_error( $gear_id ) ) {
		WP_CLI::error( "Couldn't make the {$name} gear: " . $gear_id->get_error_message() );
	}
	$made_gear[ $name ] = array( 'id' => $gear_id ) + $sample;
}

// The published catch was made on the combo, which copies its parts onto the catch, with the bait
// and the tackle. The catch's gear is written by field as the gear's names here.
$caught_on = Catches::update(
	$made['published']['id'],
	array(
		'combo'  => $made_gear['combo']['id'],
		'bait'   => $made_gear['bait']['id'],
		'tackle' => array( $made_gear['tackle']['id'] ),
	)
);
if ( is_wp_error( $caught_on ) ) {
	WP_CLI::error( "Couldn't give the published catch its gear: " . $caught_on->get_error_message() );
}
$made['published']['gear'] = array(
	'combo'  => 'combo',
	'bait'   => 'bait',
	'tackle' => array( 'tackle' ),
) + $gear['combo']['parts'];

if ( ! Starting_Content::gear_page() ) {
	WP_CLI::error( 'Activation made no Gear page.' );
}

// A post that mentions the published catch, through a Catch list that chooses it, and the
// published session, through a Session list that chooses it. Their pages list it.
$sample_posts = array(
	'recap' => array(
		'title'    => 'Sample season recap',
		'catches'  => array( 'published' ),
		'sessions' => array( 'published' ),
	),
);
$made_posts   = array();
foreach ( $sample_posts as $name => $sample ) {
	$catch_list   = array(
		'source'   => 'chosen',
		'catchIds' => array_map( static fn( string $catch_name ): int => $made[ $catch_name ]['id'], $sample['catches'] ),
	);
	$session_list = array(
		'source'     => 'chosen',
		'sessionIds' => array_map( static fn( string $session_name ): int => $made_sessions[ $session_name ]['id'], $sample['sessions'] ),
	);
	$sample_post  = wp_insert_post(
		array(
			'post_title'   => $sample['title'],
			'post_status'  => 'publish',
			'post_content' => '<!-- wp:creel/catch-list ' . wp_json_encode( $catch_list ) . ' /-->'
				. '<!-- wp:creel/session-list ' . wp_json_encode( $session_list ) . ' /-->',
		),
		true
	);
	if ( is_wp_error( $sample_post ) ) {
		WP_CLI::error( "Couldn't make the {$name} post: " . $sample_post->get_error_message() );
	}
	$made_posts[ $name ] = array( 'id' => $sample_post ) + $sample;
}

// Likes on the published catch, session and post, and a visitor's approved comment on the catch
// and the session, which their pages show.
$liked      = array(
	'the published catch'   => array( $made['published']['id'], 2 ),
	'the published session' => array( $made_sessions['published']['id'], 1 ),
	'the recap post'        => array( $made_posts['recap']['id'], 1 ),
);
$made_likes = array();
foreach ( $liked as $what => list( $record_id, $count ) ) {
	for ( $like = 0; $like < $count; $like++ ) {
		Likes::add( $record_id );
	}
	$made_likes[ $what ] = array(
		'id'    => $record_id,
		'count' => $count,
	);
}
$made_comments = array();
foreach ( array(
	'the published catch'   => $made['published']['id'],
	'the published session' => $made_sessions['published']['id'],
) as $what => $record_id ) {
	$text = "A sample visitor comment on {$what}.";
	if ( ! wp_insert_comment(
		array(
			'comment_post_ID'      => $record_id,
			'comment_author'       => 'Sample Visitor',
			'comment_author_email' => 'visitor@example.com',
			'comment_content'      => $text,
			'comment_approved'     => 1,
		)
	) ) {
		WP_CLI::error( "Couldn't comment on {$what}." );
	}
	$made_comments[ $what ] = array(
		'id'   => $record_id,
		'text' => $text,
	);
}

// The published catch's corrections, typed before its lookups, which never replace them: a sky
// over creel's, and a water temperature where its gauge measures none.
$corrected = Catches::update(
	$made['published']['id'],
	array(
		'corrections' => array(
			Conditions::SKY               => 'fog',
			Conditions::WATER_TEMPERATURE => 11.5,
		),
	)
);
if ( is_wp_error( $corrected ) ) {
	WP_CLI::error( 'Couldn\'t correct the published catch\'s conditions: ' . $corrected->get_error_message() );
}

// The catches' weather and water, looked up by the background job, as the check's site runs no
// WP-Cron.
do_action( Conditions_Queue::JOB );
if ( ! $open_meteo->calls || ! $usgs->calls ) {
	WP_CLI::error( 'The published catch\'s weather or water wasn\'t looked up.' );
}
foreach ( $made as $name => $catch ) {
	$made[ $name ]['conditions']  = Conditions::found( $catch['id'] );
	$made[ $name ]['corrections'] = Conditions::corrections( $catch['id'] );
	foreach ( Conditions::LOOKED_UP as $source ) {
		$made[ $name ][ "{$source}_record" ] = Conditions::record( $catch['id'], $source );
	}
}
$open_meteo->stop();
$usgs->stop();

file_put_contents(
	$args[0],
	wp_json_encode(
		array(
			'release'   => get_file_data( CREEL_FILE, array( 'version' => 'Version' ) )['version'],
			'species'   => $made_species,
			'locations' => $made_locations,
			'catches'   => $made,
			'sessions'  => $made_sessions,
			'gear'      => $made_gear,
			'gear_page' => Starting_Content::gear_page(),
			'posts'     => $made_posts,
			'likes'     => $made_likes,
			'comments'  => $made_comments,
		),
		JSON_PRETTY_PRINT
	)
);
WP_CLI::success( sprintf( 'Loaded a sample journal of %d catches of %d species at %d locations, in %d fishing sessions, %d gear items and %d posts.', count( $made ), count( $made_species ), count( $made_locations ), count( $made_sessions ), count( $made_gear ), count( $made_posts ) ) );
