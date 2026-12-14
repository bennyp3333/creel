<?php
/**
 * Loads the browser tests' sample journal into the site bin/check-browser.sh built, then writes
 * what the tests need to know of it, such as its pages' addresses, as JSON to the file it's given.
 * A ticket whose browser tests need more of a journal adds it here, and to what's written.
 *
 * Everything is made up: positions are out at sea, and photos are drawn and the video made by
 * ffmpeg, both with fake GPS.
 *
 * Run it with WP-CLI on a new site with creel active:
 * wp eval-file tests/browser/sample-journal.php <journal.json>
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Gear;
use Creel\Locations;
use Creel\Position;
use Creel\Sessions;
use Creel\Web_Versions;

defined( 'ABSPATH' ) || exit;

if ( empty( $args[0] ) ) {
	WP_CLI::error( 'Give the file to write the journal to.' );
}

require_once __DIR__ . '/../support/Sample_Image.php';
require_once __DIR__ . '/../support/Sample_Video.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

// The tests look at creel's pages on WordPress's default block theme, which a new site has.
if ( WP_DEFAULT_THEME !== get_stylesheet() || ! wp_is_block_theme() ) {
	WP_CLI::error( sprintf( 'The site runs the %1$s theme, not WordPress\'s default block theme, %2$s.', get_stylesheet(), WP_DEFAULT_THEME ) );
}

/**
 * What a data layer call made, or the end of the load if it failed.
 *
 * @param mixed  $made What the call returned.
 * @param string $what What it was making, such as "the full catch".
 * @return mixed What the call made.
 */
function creel_sample_made( mixed $made, string $what ): mixed {
	if ( is_wp_error( $made ) ) {
		WP_CLI::error( "Couldn't make {$what}: " . $made->get_error_message() );
	}
	return $made;
}

/**
 * Adds a file to a catch, as if the angler had uploaded it.
 *
 * @param int    $catch_id The catch.
 * @param string $name     The file's name.
 * @param string $bytes    What it holds.
 * @return int The file's attachment ID.
 */
function creel_sample_file( int $catch_id, string $name, string $bytes ): int {
	$file = wp_tempnam( $name );
	file_put_contents( $file, $bytes );
	$attachment_id = creel_sample_made(
		media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $file,
			),
			$catch_id
		),
		$name
	);
	creel_sample_made( Catches::add_file( $catch_id, $attachment_id ), "{$name} on its catch" );
	return $attachment_id;
}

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

$location_name = 'Sample Breakwater';
$location_id   = creel_sample_made(
	Locations::create( $location_name, array( 'privacy_level' => 'exact' ) ),
	'the location'
);

// Gear: a combo of a rod, a reel and a line with a shop link, a bait with an affiliate link, and
// terminal tackle.
$gear_ids   = array();
$gear_names = array();
foreach ( array(
	'rod'    => array(
		'name' => 'Sample Surf Rod',
		'kind' => 'rod',
	),
	'reel'   => array(
		'name' => 'Sample Spinning Reel',
		'kind' => 'reel',
	),
	'line'   => array(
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
	'combo'  => array(
		'name'      => 'Sample Surf Combo',
		'kind'      => 'combo',
		'rod'       => 'rod',
		'reel'      => 'reel',
		'main_line' => 'line',
	),
	'bait'   => array(
		'name'       => 'Sample Paddle Tail',
		'kind'       => 'bait',
		'type'       => 'Soft plastic',
		'shop_links' => array(
			array(
				'shop'      => 'Amazon',
				'address'   => 'https://www.amazon.com/dp/B0SAMPLE01?tag=creelsample-20',
				'affiliate' => true,
			),
		),
	),
	'tackle' => array(
		'name' => 'Sample Jig Head',
		'kind' => 'tackle',
	),
) as $name => $fields ) {
	foreach ( array( 'rod', 'reel', 'main_line' ) as $part ) {
		if ( isset( $fields[ $part ] ) ) {
			$fields[ $part ] = $gear_ids[ $fields[ $part ] ];
		}
	}
	$gear_ids[ $name ] = creel_sample_made( Gear::create( $fields ), "the {$name}" );
	$gear_names[]      = $fields['name'];
}

// The full catch has every section of a catch page: two photos, one wide and one tall, and a
// video; a position and a location; gear; notes, the second paragraph of which holds a long link;
// and a fishing session with another catch.
$full      = array(
	'species'          => 'Smallmouth Bass',
	'local_date'       => '2026-06-14',
	'local_time'       => '06:32',
	'utc_offset'       => '-05:00',
	'length_cm'        => '43.815',
	'weight_kg'        => '1.5',
	'kept_or_released' => 'released',
	'notes'            => "Sample notes: a made-up catch for the browser tests.\n\nThe tide table: https://tides.example/stations/sample-breakwater/predictions?date=2026-06-14&interval=hilo&units=english&time_zone=lst_ldt",
	'private_note'     => 'Sample private note, never shown to visitors',
);
$caught_at = array( 12.3451789, -45.6781123 );
$full_id   = creel_sample_made(
	Catches::create(
		$full + array(
			'position' => new Position( ...$caught_at ),
			'location' => $location_id,
			'combo'    => $gear_ids['combo'],
			'bait'     => $gear_ids['bait'],
			'tackle'   => array( $gear_ids['tackle'] ),
		)
	),
	'the full catch'
);
$photos    = array(
	'creel-sample-wide.jpg' => Sample_Image::jpeg( 2400, 1600 )->taken( '2026:06:14 06:32:10', '', '-05:00' ),
	'creel-sample-tall.jpg' => Sample_Image::jpeg( 1200, 1600 )->taken( '2026:06:14 06:33:02', '', '-05:00' ),
);
foreach ( $photos as $name => $photo ) {
	creel_sample_file( $full_id, $name, $photo->at( ...$caught_at )->bytes() );
}
$video_id = creel_sample_file( $full_id, 'creel-sample-video.mp4', Sample_Video::clip()->at( '+12.3451789-045.6781123/' )->turned( 90 )->bytes() );
creel_sample_made( Catches::publish( $full_id ), 'the full catch public' );

$other_id = creel_sample_made(
	Catches::create(
		array(
			'species'    => 'Rock Bass',
			'local_date' => '2026-06-14',
			'local_time' => '07:10',
			'utc_offset' => '-05:00',
			'position'   => new Position( 12.3461789, -45.6791123 ),
			'location'   => $location_id,
		)
	),
	'the other catch'
);
creel_sample_made( Catches::publish( $other_id ), 'the other catch public' );

$session_id = creel_sample_made(
	Sessions::create(
		array(
			'local_date' => '2026-06-14',
			'start_time' => '05:45',
			'end_time'   => '09:30',
			'utc_offset' => '-05:00',
			'story'      => 'Sample story of a made-up fishing session.',
			'location'   => $location_id,
		)
	),
	'the fishing session'
);
creel_sample_made( Sessions::add_catches( $session_id, array( $full_id, $other_id ) ), 'the fishing session\'s catches' );
creel_sample_made( Sessions::publish( $session_id ), 'the fishing session public' );

// Visitors see the video once its web version is ready. The background job makes it, run here and
// by the machine's timer every minute, so this waits for whichever run makes it.
$give_up_at = time() + 180;
while ( ! Web_Versions::is_ready( $video_id ) ) {
	if ( time() > $give_up_at ) {
		WP_CLI::error( 'The video\'s web version wasn\'t ready within three minutes.' );
	}
	do_action( Web_Versions::JOB );
	sleep( 1 );
	// The timer's run stored it in another process.
	wp_cache_flush();
}

/**
 * A catch as the tests know it.
 *
 * @param int $catch_id The catch.
 * @return array{url: string, title: string}
 */
function creel_sample_page( int $catch_id ): array {
	return array(
		'url'   => (string) get_permalink( $catch_id ),
		'title' => get_the_title( $catch_id ),
	);
}

file_put_contents(
	$args[0],
	wp_json_encode(
		array(
			'catches' => array(
				'full'  => creel_sample_page( $full_id ) + array(
					'species'  => $full['species'],
					'location' => $location_name,
					'photos'   => count( $photos ),
					'videos'   => 1,
					'gear'     => $gear_names,
					// Its first paragraph.
					'notes'    => strtok( $full['notes'], "\n" ),
				),
				'other' => creel_sample_page( $other_id ),
			),
			'session' => creel_sample_page( $session_id ),
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	)
);
WP_CLI::success( sprintf( 'Loaded the browser tests\' sample journal, on the %s theme.', get_stylesheet() ) );
