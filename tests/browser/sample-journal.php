<?php
/**
 * Loads the browser tests' sample journal into the site bin/check-browser.sh built, then writes
 * what the tests need to know of it, such as its pages' addresses, as JSON to the file it's given.
 * A ticket whose browser tests need more of a journal adds it here, and to what's written.
 *
 * Everything is made up: positions are out at sea, but for the map look's, in a salt lake nobody
 * fishes, and photos are drawn and the video made by ffmpeg, both with fake GPS.
 *
 * Run it with WP-CLI on a new site with creel active:
 * wp eval-file tests/browser/sample-journal.php <journal.json>
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\Gear;
use Creel\Locations;
use Creel\Position;
use Creel\Record_Files;
use Creel\Sessions;
use Creel\Species;
use Creel\Starting_Content;
use Creel\Weather_Source;
use Creel\Web_Versions;

defined( 'ABSPATH' ) || exit;

if ( empty( $args[0] ) ) {
	WP_CLI::error( 'Give the file to write the journal to.' );
}

require_once __DIR__ . '/../support/Sample_Image.php';
require_once __DIR__ . '/../support/Sample_Video.php';
require_once __DIR__ . '/../support/Fake_Usgs.php';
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
 * Adds a file to a catch or fishing session, as if the angler had uploaded it.
 *
 * @param int    $record_id The catch or session.
 * @param string $name      The file's name.
 * @param string $bytes     What it holds.
 * @return int The file's attachment ID.
 */
function creel_sample_file( int $record_id, string $name, string $bytes ): int {
	$file = wp_tempnam( $name );
	file_put_contents( $file, $bytes );
	$attachment_id = creel_sample_made(
		media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $file,
			),
			$record_id
		),
		$name
	);
	$added         = Record_Files::add( $record_id, $attachment_id );
	creel_sample_made( $added, "{$name} on its record" );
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
// terminal tackle with a note of two paragraphs, longer than a Gear card's tile shows.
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
		'note' => "A round head with a strong wire hook, for soft plastics bounced slowly along a sandy bottom in the surf.\n\nThe paint chips after a few rocks, so carry spares.",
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
// The bait has a made-up photo, which the Gear list shows beside its name.
$bait_photo = wp_tempnam( 'creel-sample-paddle-tail.jpg' );
file_put_contents( $bait_photo, Sample_Image::jpeg( 300, 300 )->bytes() );
creel_sample_made(
	Gear::update(
		$gear_ids['bait'],
		array(
			'photo' => creel_sample_made(
				media_handle_sideload(
					array(
						'name'     => 'creel-sample-paddle-tail.jpg',
						'tmp_name' => $bait_photo,
					)
				),
				'the bait\'s photo'
			),
		)
	),
	'the bait\'s photo on it'
);

// The full catch has every section of a catch page: two photos, one wide and one tall, and a
// video; a position and a location; gear; notes, the second paragraph of which holds a long link;
// and a fishing session with another catch. It's its species' personal best, heavier than any
// Smallmouth Bass photo import's tests publish.
$full      = array(
	'species'          => 'Smallmouth Bass',
	'local_date'       => '2026-06-14',
	'local_time'       => '06:32',
	'utc_offset'       => '-05:00',
	'length_cm'        => '43.815',
	'weight_kg'        => '2.5',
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
$photo_ids = array();
foreach ( $photos as $name => $photo ) {
	$photo_ids[ $name ] = creel_sample_file( $full_id, $name, $photo->at( ...$caught_at )->bytes() );
}
$video_id = creel_sample_file( $full_id, 'creel-sample-video.mp4', Sample_Video::clip()->at( '+12.3451789-045.6781123/' )->turned( 90 )->bytes() );
creel_sample_made( Catches::publish( $full_id ), 'the full catch public' );

// Its species has a made-up photo, wider than any page's content, which the species' page shows
// above its figures.
$species_photo = wp_tempnam( 'creel-sample-smallmouth-bass.jpg' );
file_put_contents( $species_photo, Sample_Image::jpeg( 1600, 1000 )->bytes() );
creel_sample_made(
	Species::update(
		(int) Species::named( 'Smallmouth Bass' ),
		array(
			'photo' => creel_sample_made(
				media_handle_sideload(
					array(
						'name'     => 'creel-sample-smallmouth-bass.jpg',
						'tmp_name' => $species_photo,
					)
				),
				'the Smallmouth Bass\' photo'
			),
		)
	),
	'the Smallmouth Bass\' photo on it'
);

// Its weather, kept as a lookup keeps it, from Open-Meteo's recorded answer for the same hour of a
// day out at sea (tests/support/open-meteo/). The site never looks the weather up, so nothing
// reaches Open-Meteo.
$weather_for = Conditions::weather_inputs( $full_id );
$recorded    = Weather_Source::read( (string) file_get_contents( __DIR__ . '/../support/open-meteo/at-sea-2026-06-21.json' ), 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the tests'.
$weather     = $recorded && $weather_for ? Weather_Source::at_hour( $recorded[0], strtotime( '2026-06-21 UTC' ) + $weather_for['hour'] % DAY_IN_SECONDS ) : null;
if ( ! $weather ) {
	WP_CLI::error( 'The full catch\'s weather isn\'t in the recorded answer.' );
}
Conditions::keep( $full_id, Conditions::WEATHER, $weather_for, $weather, time() );

// Its water, from a made-up gauge on its location, kept as a lookup keeps it from the faked USGS's
// readings (tests/support/Fake_Usgs.php) at 11:30 UTC, the nearest to 6:32 am at -05:00. The site
// never looks gauges up, so nothing reaches the USGS.
$gauge = 'USGS-99990001';
creel_sample_made(
	Locations::update(
		$location_id,
		array(
			'gauge' => array(
				'id'   => $gauge,
				'name' => Fake_Usgs::GAUGES[ $gauge ][0],
			),
		)
	),
	'the location\'s gauge'
);
$water_for = Conditions::water_inputs( $full_id );
if ( ! $water_for ) {
	WP_CLI::error( 'The full catch has nothing to look its water up for.' );
}
Conditions::keep( $full_id, Conditions::WATER, $water_for, Fake_Usgs::water_at( $gauge, '2026-06-14 11:30' ), time() );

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

// The fishing session's story places the full catch's wide photo, its cover, on its own, then a
// gallery of the session's own photos, past nine, then plays the full catch's video, as Add Media
// places them.
$story_gallery = array();
for ( $number = 1; $number <= 11; $number++ ) {
	$story_gallery[] = creel_sample_file(
		$session_id,
		"creel-sample-story-{$number}.jpg",
		Sample_Image::jpeg( ...( 0 === $number % 3 ? array( 600, 900 ) : array( 900, 600 ) ) )->with_image_id( sprintf( '%032X', $number ) )->bytes()
	);
}
$story_photo = $photo_ids['creel-sample-wide.jpg'];
creel_sample_made(
	Sessions::update(
		$session_id,
		array(
			'story' => "Sample story of a made-up fishing session.\n\n"
				. get_image_send_to_editor( $story_photo, '', '', 'none', (string) wp_get_attachment_url( $story_photo ), false, 'large', '' )
				. "\n\nThe rest of the morning:\n\n[gallery ids=\"" . implode( ',', $story_gallery ) . "\"]\n\nAnd the release:\n\n"
				. sprintf( '[video mp4="%s"][/video]', wp_get_attachment_url( $video_id ) ),
		)
	),
	'the fishing session\'s story'
);

// Files for photo import to upload, in a folder for each of the tests' devices, two for the Groups
// tests (a day with a fishing session and one without), one for each device's Fill in test and
// Fill in shortcuts test, one for the keyboard test, and one for each device's catch editor test,
// which bin/check-browser.sh copies out to Playwright.
// Each folder's are taken on a day of their own, so no test finds another's already in creel. Photos 1 to 3 are a few minutes apart and make one
// catch, whose position is photo 2's, as photo 1 has none. Photo 4, hours later, makes another. The
// clip makes a third, and the still from it joins it although taken half an hour later.
$import_dir  = dirname( $args[0] ) . '/import-samples';
$import_days = array(
	'PC'                   => '2026-06-20',
	'Galaxy S23'           => '2026-06-21',
	'Groups'               => '2026-06-22',
	'Fill in PC'           => '2026-06-23',
	'Fill in Galaxy S23'   => '2026-06-24',
	'Shortcuts PC'         => '2026-06-25',
	'Shortcuts Galaxy S23' => '2026-06-26',
	'Keyboard'             => '2026-06-27',
	'Editor PC'            => '2026-06-28',
	'Editor Galaxy S23'    => '2026-06-29',
	'Groups new day'       => '2026-06-30',
);
// The shortcuts and keyboard tests' files are taken farther north, each 11 km from the others, as
// Fill in suggests a location from the catches within 2 km.
$import_north   = array(
	'Shortcuts PC'         => 0.1,
	'Shortcuts Galaxy S23' => 0.2,
	'Keyboard'             => 0.3,
);
$import_photos  = array(
	'creel-import-1.jpg'       => array( '06:00:00', null ),
	'creel-import-2.jpg'       => array( '06:03:00', array( 12.3471789, -45.6801123 ) ),
	'creel-import-3.jpg'       => array( '06:07:30', array( 12.3472789, -45.6802123 ) ),
	'creel-import-4.jpg'       => array( '09:30:00', array( 12.3481789, -45.6811123 ) ),
	'creel-import-clip(1).jpg' => array( '11:30:00', array( 12.3491789, -45.6821123 ) ),
);
$import_catches = array(
	array(
		'files'    => array( 'creel-import-1.jpg', 'creel-import-2.jpg', 'creel-import-3.jpg' ),
		'time'     => '06:00',
		'position' => $import_photos['creel-import-2.jpg'][1],
	),
	array(
		'files'    => array( 'creel-import-4.jpg' ),
		'time'     => '09:30',
		'position' => $import_photos['creel-import-4.jpg'][1],
	),
	array(
		'files'    => array( 'creel-import-clip.mp4', 'creel-import-clip(1).jpg' ),
		'time'     => '11:00',
		'position' => array( 12.3501789, -45.6831123 ),
	),
);
foreach ( $import_days as $device => $day ) {
	$folder = "{$import_dir}/{$device}";
	if ( ! wp_mkdir_p( $folder ) ) {
		WP_CLI::error( "Couldn't make {$folder}." );
	}
	$north = $import_north[ $device ] ?? 0;
	foreach ( $import_photos as $name => list( $time, $position ) ) {
		$photo = Sample_Image::jpeg( 400, 300 )->taken( str_replace( '-', ':', $day ) . " {$time}", '', '-05:00' );
		if ( $position ) {
			$photo->at( $position[0] + $north, $position[1] );
		}
		$photo->save_in( $folder, $name );
	}
	// Recorded from 11:00:00 to 11:00:02 at UTC-5, where the catch was made.
	Sample_Video::clip()
		->recorded_until( "{$day}T16:00:02Z" )
		->as_samsung( '-0500' )
		->at( sprintf( '%+.7f%+012.7f/', $import_catches[2]['position'][0] + $north, $import_catches[2]['position'][1] ) )
		->save_in( $folder, 'creel-import-clip.mp4' );
	// Each folder's files were last changed on its day too: a file's name, size and time are what
	// an upload resumes by, so two tests sending the same name and size at once never meet.
	foreach ( glob( "{$folder}/*" ) as $sample_file ) {
		touch( $sample_file, (int) strtotime( "{$day} 12:00:00 UTC" ) );
	}
}

// For each device's tests of a site without ffmpeg, in a folder of their own, taken on a day of
// their own: an iPhone's HEVC clip, its boxes alone with a made-up frame each; and a real H.264
// clip that browsers play, standing upright, whose poster the browser draws.
$without_ffmpeg = array();
foreach ( array(
	'PC'         => '2026-07-01',
	'Galaxy S23' => '2026-07-02',
) as $device => $day ) {
	$folder = "{$import_dir}/Without ffmpeg {$device}";
	if ( ! wp_mkdir_p( $folder ) ) {
		WP_CLI::error( "Couldn't make {$folder}." );
	}
	$without_ffmpeg[ $device ] = array(
		'day'  => $day,
		'hevc' => basename( Sample_Video::skeleton( 'hvc1', 'mp4a', 'qt' )->as_iphone( "{$day}T07:32:10-0500" )->save_in( $folder, 'creel-import-hevc.mov' ) ),
		'clip' => basename( Sample_Video::encoded( '240x320', 10, seconds: 2 )->as_iphone( "{$day}T09:05:00-0500" )->save_in( $folder, 'creel-import-clip.mp4' ) ),
	);
}

// The first Groups test's day already holds a fishing session, which its session switch offers.
$groups_session       = array(
	'title'      => 'Made-up morning session',
	'local_date' => $import_days['Groups'],
	'start_time' => '05:30',
);
$groups_session['id'] = creel_sample_made( Sessions::create( $groups_session ), 'the Groups day\'s fishing session' );

// Finish catches' drafts, for each device's Finish catches test: one with no species yet, one
// ready to publish and one with no date yet, each with a made-up photo for its cover. They're
// caught long before any other catch, so they lead the list, the PC's before the phone's; the one
// with no date is told apart by a species of its own. The two with a date are each in a draft
// fishing session of their own, which publishing them offers to publish too; the phone's ready
// one's session has no date, so it can't be published.
$finish_days    = array(
	'PC'         => '2001-05-01',
	'Galaxy S23' => '2001-05-02',
);
$finish_species = array(
	'PC'         => 'Bluegill',
	'Galaxy S23' => 'Pumpkinseed',
);
$finish_undated = 'Galaxy S23';
foreach ( $finish_days as $device => $day ) {
	$caught = array(
		'local_date' => $day,
		'utc_offset' => '-05:00',
	);
	$drafts = array(
		'no-species' => $caught + array( 'local_time' => '06:00' ),
		'ready'      => $caught + array(
			'local_time' => '07:00',
			'species'    => 'Rock Bass',
		),
		'no-date'    => array( 'species' => $finish_species[ $device ] ),
	);
	foreach ( $drafts as $name => $fields ) {
		$draft_id = creel_sample_made( Catches::create( $fields ), "Finish catches' {$name} draft on {$device}" );
		creel_sample_file( $draft_id, sanitize_title( "creel-finish-{$device}-{$name}" ) . '.jpg', Sample_Image::jpeg( 400, 300 )->bytes() );
		if ( ! isset( $fields['local_date'] ) ) {
			continue;
		}
		if ( 'ready' === $name && $finish_undated === $device ) {
			$undated_id = creel_sample_made( Sessions::create( array() ), "Finish catches' undated fishing session on {$device}" );
			creel_sample_made( Catches::update( $draft_id, array( 'session' => $undated_id ) ), "Finish catches' {$name} draft in its undated session on {$device}" );
		} else {
			creel_sample_made( Sessions::group( array( $draft_id ) ), "Finish catches' {$name} draft's fishing session on {$device}" );
		}
	}
}

// The catch editor's catches, for each device's test: a draft ready to publish, in a draft fishing
// session of its own, which publishing it offers to publish too. Each is caught on its own day,
// after Finish catches' drafts, which lead that list.
$editor_days = array(
	'PC'         => '2026-07-01',
	'Galaxy S23' => '2026-07-02',
);
$editor      = array();
foreach ( $editor_days as $device => $day ) {
	$editor_catch = creel_sample_made(
		Catches::create(
			array(
				'species'    => 'Rock Bass',
				'local_date' => $day,
				'local_time' => '07:00',
				'utc_offset' => '-05:00',
			)
		),
		"the catch editor's draft on {$device}"
	);
	creel_sample_file( $editor_catch, sanitize_title( "creel-editor-{$device}" ) . '.jpg', Sample_Image::jpeg( 400, 300 )->bytes() );
	$editor[ $device ] = array(
		'catch'   => $editor_catch,
		'session' => creel_sample_made( Sessions::group( array( $editor_catch ) ), "the catch editor's draft's fishing session on {$device}" ),
	);
}

// The Conditions box's draft for each device, on a day of its own, with its weather kept as a
// lookup keeps it, from Open-Meteo's recorded answer for the same hour of a day out at sea, as the
// full catch's: partly cloudy at 7 am at -05:00. The site never looks the weather up.
$conditions_days = array(
	'PC'         => '2026-07-08',
	'Galaxy S23' => '2026-07-09',
);
$conditions      = array();
foreach ( $conditions_days as $device => $day ) {
	$conditions_catch = creel_sample_made(
		Catches::create(
			array(
				'species'    => 'Rock Bass',
				'local_date' => $day,
				'local_time' => '07:00',
				'utc_offset' => '-05:00',
				'position'   => new Position( ...$caught_at ),
			)
		),
		"the Conditions box's draft on {$device}"
	);
	$weather_for      = Conditions::weather_inputs( $conditions_catch );
	$weather          = $recorded && $weather_for ? Weather_Source::at_hour( $recorded[0], strtotime( '2026-06-21 UTC' ) + $weather_for['hour'] % DAY_IN_SECONDS ) : null;
	if ( ! $weather ) {
		WP_CLI::error( "The Conditions box's draft's weather on {$device} isn't in the recorded answer." );
	}
	Conditions::keep( $conditions_catch, Conditions::WEATHER, $weather_for, $weather, time() );
	$conditions[ $device ] = $conditions_catch;
}

// The Personal best tick's catches for each device, of a species of its own, with no time or
// position, so no filter or map counts them: a published one, creel's pick while it's the only one
// published, and a heavier draft, which beats it.
$personal_best = array();
foreach ( array(
	'PC'         => 'Chain Pickerel',
	'Galaxy S23' => 'Redfin Pickerel',
) as $device => $species ) {
	$best_published = creel_sample_made(
		Catches::create(
			array(
				'species'    => $species,
				'local_date' => '2026-07-10',
				'weight_kg'  => 1.0,
			)
		),
		"the Personal best tick's published catch on {$device}"
	);
	creel_sample_made( Catches::publish( $best_published ), "the Personal best tick's published catch on {$device}" );
	$personal_best[ $device ] = array(
		'species'   => $species,
		'published' => $best_published,
		'draft'     => creel_sample_made(
			Catches::create(
				array(
					'species'    => $species,
					'local_date' => '2026-07-11',
					'weight_kg'  => 1.5,
				)
			),
			"the Personal best tick's draft on {$device}"
		),
	);
}

// The session editor's draft fishing session for each device, on a day of its own: a photo of its
// own, for the story's Add Media, and a published catch with a photo, whose cover it can take.
$session_editor_days = array(
	'PC'         => '2026-07-03',
	'Galaxy S23' => '2026-07-04',
);
$session_editor      = array();
foreach ( $session_editor_days as $device => $day ) {
	$editor_session = creel_sample_made(
		Sessions::create(
			array(
				'local_date' => $day,
				'start_time' => '06:00',
				'end_time'   => '09:00',
				'utc_offset' => '-05:00',
			)
		),
		"the session editor's draft on {$device}"
	);
	$editor_photo   = creel_sample_file( $editor_session, sanitize_title( "creel-session-editor-{$device}" ) . '.jpg', Sample_Image::jpeg( 400, 300 )->bytes() );
	$session_catch  = creel_sample_made(
		Catches::create(
			array(
				'species'    => 'Rock Bass',
				// Its own title, so no search for another sample's Rock Bass finds it by that name.
				'title'      => 'Sample morning catch',
				'local_date' => $day,
				'local_time' => '07:30',
				'utc_offset' => '-05:00',
				'session'    => $editor_session,
			)
		),
		"the session editor's catch on {$device}"
	);
	$catch_photo    = creel_sample_file( $session_catch, sanitize_title( "creel-session-editor-catch-{$device}" ) . '.jpg', Sample_Image::jpeg( 300, 400 )->bytes() );
	creel_sample_made( Catches::publish( $session_catch ), "the session editor's catch on {$device} public" );
	$session_editor[ $device ] = array(
		'session'    => $editor_session,
		'day'        => $day,
		'photo'      => $editor_photo,
		'catch'      => $session_catch,
		'catchPhoto' => $catch_photo,
	);
}

// The Catches page's catches: 26 published in 2019, a year no other test's are, so its tests filter
// them apart, a page of 24 and two to Load more. The pike are at a Location name only location,
// three walleye at a Hidden one, and the rest at none; some are weighed, one walleye is only
// measured, and three have photos, the second 14, more than the Photos & videos block's strip
// shows in 3 rows on a phone (9) or a computer (12). That walleye, 85 cm, weighs 7.3 kg by its
// formula, more than any weighed fish, so it leads the Biggest sort.
$catches_page_year    = 2019;
$pike_point           = creel_sample_made( Locations::create( 'Sample Pike Point', array( 'privacy_level' => 'location_name' ) ), 'the pike\'s location' );
$secret_cove          = creel_sample_made( Locations::create( 'Sample Secret Cove', array( 'privacy_level' => 'hidden' ) ), 'the Hidden location' );
$catches_page_catches = array();
$many_photos          = 14;
foreach ( range( 0, 25 ) as $number ) {
	$species = array( 'Northern Pike', 'Walleye', 'Yellow Perch' )[ $number % 3 ];
	$fields  = array(
		'species'    => $species,
		'local_date' => gmdate( 'Y-m-d', gmmktime( 0, 0, 0, 5, 1 + $number, $catches_page_year ) ),
		'local_time' => '07:00',
		'utc_offset' => '-05:00',
	);
	if ( 'Northern Pike' === $species ) {
		$fields['location']  = $pike_point;
		$fields['weight_kg'] = 2 + ( $number * 37 % 11 ) / 2;
	} elseif ( 'Walleye' === $species && $number < 9 ) {
		$fields['location']  = $secret_cove;
		$fields['weight_kg'] = 1 + $number / 10;
	} elseif ( 13 === $number ) {
		$fields['length_cm'] = 85;
	}
	$catch_id = creel_sample_made( Catches::create( $fields ), "the Catches page's catch {$number}" );
	if ( $number < 3 ) {
		creel_sample_file( $catch_id, "creel-catches-page-{$number}.jpg", Sample_Image::jpeg( 400, 300 )->bytes() );
	}
	if ( 1 === $number ) {
		$many_photos_id = $catch_id;
		foreach ( range( 2, $many_photos ) as $photo ) {
			creel_sample_file( $catch_id, "creel-many-photos-{$photo}.jpg", Sample_Image::jpeg( 400, 300 )->with_image_id( sprintf( '%032X', 100 + $photo ) )->bytes() );
		}
	}
	creel_sample_made( Catches::publish( $catch_id ), "the Catches page's catch {$number} public" );
	$catches_page_catches[ $catch_id ] = $fields + array( 'title' => get_the_title( $catch_id ) );
}
$weighed = array_filter( $catches_page_catches, static fn( array $fields ): bool => isset( $fields['weight_kg'] ) );
uasort( $weighed, static fn( array $one, array $other ): int => $other['weight_kg'] <=> $one['weight_kg'] );
$measured = array_filter( $catches_page_catches, static fn( array $fields ): bool => isset( $fields['length_cm'] ) );
$unsized  = array_diff_key( $catches_page_catches, $weighed, $measured );

// The Sessions page's sessions: 13 published in 2017, before every other test's, so with the sample
// session they fill its first page of 12 and leave more to Load more.
$sessions_page_sessions = array();
foreach ( range( 1, 13 ) as $number ) {
	$sessions_page_session = creel_sample_made(
		Sessions::create(
			array(
				'local_date' => gmdate( 'Y-m-d', gmmktime( 0, 0, 0, 7, $number, 2017 ) ),
				'utc_offset' => '-05:00',
				'story'      => "Sample story of the Sessions page's made-up session {$number}.",
			)
		),
		"the Sessions page's session {$number}"
	);
	creel_sample_made( Sessions::publish( $sessions_page_session ), "the Sessions page's session {$number} public" );
	$sessions_page_sessions[] = $sessions_page_session;
}

// The map's catches: six Approximate lake trout of 2018, a year no other test's are, caught at one
// spot far out at sea from the rest, so in one square; the newest four have photos. A page maps
// just them, besides the Map page activation made. By that spot's clock (UTC-3), the 1st, 2nd and
// 4th were caught at dawn, the 3rd and 5th by day and the 6th at night, under a waning gibbous moon
// until the 5th, in its last quarter, for the Sun and Moon filters.
$map_page_id = Starting_Content::map_page();
if ( ! $map_page_id || 'publish' !== get_post_status( $map_page_id ) ) {
	WP_CLI::error( 'Activating creel should have made the Map page.' );
}
$map_catches = array();
foreach ( array( '05:30', '05:30', '12:00', '05:30', '12:00', '23:00' ) as $index => $local_time ) {
	$number   = $index + 1;
	$catch_id = creel_sample_made(
		Catches::create(
			array(
				'species'       => 'Lake Trout',
				'local_date'    => sprintf( '2018-07-%02d', $number ),
				'local_time'    => $local_time,
				'utc_offset'    => '-03:00',
				'title'         => "Sample map trout {$number}",
				'privacy_level' => 'approximate',
				'position'      => new Position( 33.3331789, -40.4041123 ),
			)
		),
		"the map's catch {$number}"
	);
	if ( $number > 2 ) {
		creel_sample_file( $catch_id, "creel-map-{$number}.jpg", Sample_Image::jpeg( 400, 300 )->bytes() );
	}
	creel_sample_made( Catches::publish( $catch_id ), "the map's catch {$number} public" );
	$map_catches[ $catch_id ] = creel_sample_page( $catch_id );
}
$one_square_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Map of One Square',
			'post_content' => '<!-- wp:creel/map {"source":"chosen","catchIds":' . wp_json_encode( array_keys( $map_catches ) ) . '} /-->',
		),
		true
	),
	'the page mapping one square'
);

// The map look's catches: ten Approximate rainbow trout of 2017, a year and species no other
// test's are, made up in Gilbert Bay of the Great Salt Lake, a public place nobody fishes, as
// no fish lives in its salt water. A page maps them once for each look the screenshot tests
// check, each at the view whose tiles tests/browser/tiles/ holds: zoom 12, centred where four
// of them meet.
$look_catches = array();
foreach ( array(
	array( 40.92908, -112.29813 ),
	array( 40.92389, -112.28783 ),
	array( 40.92389, -112.28783 ),
	array( 40.91092, -112.27753 ),
	array( 40.91092, -112.27753 ),
	array( 40.91092, -112.27753 ),
	array( 40.89275, -112.26723 ),
	array( 40.94464, -112.27066 ),
	array( 40.87458, -112.30499 ),
	array( 40.86160, -112.24663 ),
) as $number => list( $latitude, $longitude ) ) {
	$catch_id = creel_sample_made(
		Catches::create(
			array(
				'species'       => 'Rainbow Trout',
				'local_date'    => sprintf( '2017-05-%02d', $number + 1 ),
				'title'         => 'Sample look trout ' . ( $number + 1 ),
				'privacy_level' => 'approximate',
				'position'      => new Position( $latitude, $longitude ),
			)
		),
		'the map look\'s catch ' . ( $number + 1 )
	);
	creel_sample_made( Catches::publish( $catch_id ), 'the map look\'s catch ' . ( $number + 1 ) . ' public' );
	$look_catches[] = $catch_id;
}
$looks      = array(
	'openstreetmap-bolder'      => array(
		'baseMap' => 'openstreetmap',
		'water'   => 'bolder',
	),
	'opentopomap-bolder'        => array(
		'baseMap' => 'opentopomap',
		'water'   => 'bolder',
	),
	'usgs-topo-bolder'          => array(
		'baseMap' => 'usgs-topo',
		'water'   => 'bolder',
	),
	'usgs-imagery-outlined'     => array(
		'baseMap' => 'usgs-imagery',
		'water'   => 'outlined',
	),
	'openstreetmap-grey-bolder' => array(
		'baseMap' => 'openstreetmap',
		'colours' => 'grey',
		'water'   => 'bolder',
	),
	'openstreetmap-own-shading' => array(
		'baseMap'         => 'openstreetmap',
		'shading'         => 'custom',
		'shadingColour'   => '#c62828',
		'shadingStrength' => 60,
	),
);
$looks_page = '';
foreach ( $looks as $look ) {
	$looks_page .= '<!-- wp:creel/map ' . wp_json_encode(
		$look + array(
			'source'           => 'chosen',
			'catchIds'         => $look_catches,
			'height'           => 512,
			'startingView'     => 'chosen',
			'chosenView'       => array(
				'latitude'  => 40.91351257612757,
				'longitude' => -112.236328125,
				'zoom'      => 12,
			),
			'zoomButtons'      => false,
			'fullScreenButton' => false,
		)
	) . " /-->\n";
}
$looks_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Map Looks',
			'post_content' => $looks_page,
		),
		true
	),
	'the page of map looks'
);

// A page of two Gear cards of that gear, the combo with its parts, the bait and the tackle, as a
// gear review would hold them: one in the content column, and one wide.
$gear_card_items    = array(
	array(
		'id'    => $gear_ids['combo'],
		'parts' => array(
			'rod'       => $gear_ids['rod'],
			'reel'      => $gear_ids['reel'],
			'main_line' => $gear_ids['line'],
		),
	),
	array( 'id' => $gear_ids['bait'] ),
	array( 'id' => $gear_ids['tackle'] ),
);
$gear_cards_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Gear Cards',
			'post_content' => '<!-- wp:creel/gear-card ' . wp_json_encode( array( 'items' => $gear_card_items ) ) . " /-->\n\n"
				. '<!-- wp:creel/gear-card ' . wp_json_encode(
					array(
						'items' => $gear_card_items,
						'align' => 'wide',
					)
				) . ' /-->',
		),
		true
	),
	'the page of Gear cards'
);

// A page of Catch lists of 13 of the Catches page's catches, so the last row is short: one in the
// content column at each number of columns, then two wide, at 5 and 6, which a PC has room for.
// The last is the measured walleye, the walleye's personal best, whose card carries the ribbon.
$card_columns = array( 2, 3, 4, 5, 6, 5, 6 );
$card_lists   = array();
$card_catches = array( ...array_slice( array_keys( $catches_page_catches ), 0, 12 ), array_keys( $catches_page_catches )[13] );
foreach ( $card_columns as $number => $columns ) {
	$card_lists[] = '<!-- wp:creel/catch-list ' . wp_json_encode(
		array(
			'source'   => 'chosen',
			'catchIds' => $card_catches,
			'columns'  => $columns,
		) + ( $number >= 5 ? array( 'align' => 'wide' ) : array() )
	) . ' /-->';
}
$card_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Catch Cards',
			'post_content' => implode( "\n\n", $card_lists ),
		),
		true
	),
	'the page of catch cards'
);

// A page of Session lists of 13 sessions, so the last row is short, at the numbers of columns of
// the catch cards' page. Four made-up sessions of 2016, a year no other test's are, run from the
// most text a card shows to the least: a long given title, its location under it, and catches of
// three species; a given title at a Hidden location; a long location as the made title; and a
// made title at a Hidden location, only the date. Then the fishing session, and eight of the
// Sessions page's, which have no catches.
$card_places   = array(
	'shown'  => creel_sample_made( Locations::create( 'Kettlewood Reservoir North Arm Boat Launch', array( 'privacy_level' => 'exact' ) ), "the session cards' location" ),
	'hidden' => creel_sample_made( Locations::create( 'Hushwater Pond', array( 'privacy_level' => 'hidden' ) ), "the session cards' Hidden location" ),
);
$card_made     = array(
	array( 'Night bite on the long lake after the cold front came through', 'shown', array( 'Warmouth', 'White Crappie', 'Longear Sunfish' ) ),
	array( 'Opening morning', 'hidden', array() ),
	array( '', 'shown', array() ),
	array( '', 'hidden', array() ),
);
$card_sessions = array();
foreach ( $card_made as $number => list( $card_title, $card_place, $card_species ) ) {
	$card_date       = sprintf( '2016-08-%02d', 10 - $number );
	$card_session_id = creel_sample_made(
		Sessions::create(
			array_filter(
				array(
					'local_date' => $card_date,
					'utc_offset' => '-05:00',
					'title'      => $card_title,
					'location'   => $card_places[ $card_place ],
				)
			)
		),
		"the session cards' session {$number}"
	);
	creel_sample_made( Sessions::publish( $card_session_id ), "the session cards' session {$number} public" );
	foreach ( $card_species as $minute => $species ) {
		$card_catch_id = creel_sample_made(
			Catches::create(
				array(
					'species'    => $species,
					'session'    => $card_session_id,
					'local_date' => $card_date,
					'local_time' => sprintf( '06:%02d', 10 * $minute ),
					'utc_offset' => '-05:00',
				)
			),
			"the session cards' {$species}"
		);
		creel_sample_made( Catches::publish( $card_catch_id ), "the session cards' {$species} public" );
	}
	$card_sessions[] = $card_session_id;
}
array_push( $card_sessions, $session_id, ...array_slice( $sessions_page_sessions, 0, 8 ) );
$session_card_lists = array();
foreach ( $card_columns as $number => $columns ) {
	$session_card_lists[] = '<!-- wp:creel/session-list ' . wp_json_encode(
		array(
			'source'     => 'chosen',
			'sessionIds' => $card_sessions,
			'columns'    => $columns,
		) + ( $number >= 5 ? array( 'align' => 'wide' ) : array() )
	) . ' /-->';
}
$session_card_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Session Cards',
			'post_content' => implode( "\n\n", $session_card_lists ),
		),
		true
	),
	'the page of session cards'
);

// A page of two Catch lists in the List display, in the content column and wide, of the catch
// cards' catches and one more, at the session cards' long location, whose date and location
// can't fit a phone's line.
$long_row_catch_id = creel_sample_made(
	Catches::create(
		array(
			'species'    => 'Longear Sunfish',
			'length_cm'  => 17.78,
			'local_date' => '2016-08-11',
			'utc_offset' => '-05:00',
			'location'   => $card_places['shown'],
		)
	),
	"the catch rows' long-located catch"
);
creel_sample_made( Catches::publish( $long_row_catch_id ), "the catch rows' long-located catch public" );

// A catch at that long location with a date and a time: three facts in one band, so its location
// shares the band at a PC's size, and goes across the card under the other two on a phone.
$long_located_id = creel_sample_made(
	Catches::create(
		array(
			'species'    => 'Warmouth',
			'local_date' => '2016-08-12',
			'local_time' => '19:40',
			'utc_offset' => '-05:00',
			'location'   => $card_places['shown'],
		)
	),
	'the long-located catch'
);
creel_sample_made( Catches::publish( $long_located_id ), 'the long-located catch public' );
$row_catches = array( $long_row_catch_id, ...$card_catches );
$row_lists   = array();
foreach ( array( array(), array( 'align' => 'wide' ) ) as $row_width ) {
	$row_lists[] = '<!-- wp:creel/catch-list ' . wp_json_encode(
		array(
			'source'   => 'chosen',
			'catchIds' => $row_catches,
			'display'  => 'list',
		) + $row_width
	) . ' /-->';
}
$row_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Catch Rows',
			'post_content' => implode( "\n\n", $row_lists ),
		),
		true
	),
	'the page of catch rows'
);

// A season recap of the Catches page's year, its month graph counting catches a day fished.
$a_day_fished_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Catches a Day Fished',
			'post_content' => '<!-- wp:creel/stats ' . wp_json_encode(
				array(
					'year'                => (string) $catches_page_year,
					'catchesByMonthCount' => 'catches-a-day-fished',
				)
			) . ' /-->',
		),
		true
	),
	'the season recap counting catches a day fished'
);

// A Stats block set to Wide with Species off, of the Catches page's year: one column, as one side
// has nothing to show, at the content width.
$without_species_page_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Stats Without Species',
			'post_content' => '<!-- wp:creel/stats ' . wp_json_encode(
				array(
					'year'        => (string) $catches_page_year,
					'showSpecies' => false,
					'align'       => 'wide',
				)
			) . ' /-->',
		),
		true
	),
	'the Stats block set to Wide without species'
);

// The site's menu, as the angler makes it from the theme's Page List (select it, press Edit): a
// Home link, then a link to each of creel's pages, with no icon picked. The theme's menu blocks
// show it, as the newest menu, in the header and its phone menu.
$menu_links = array( '<!-- wp:home-link {"label":"Home"} /-->' );
foreach ( array(
	'Catches'  => Starting_Content::catches_page(),
	'Sessions' => Starting_Content::sessions_page(),
	'Map'      => Starting_Content::map_page(),
	'Gear'     => Starting_Content::gear_page(),
	'Stats'    => Starting_Content::stats_page(),
) as $menu_label => $menu_page_id ) {
	$menu_links[] = '<!-- wp:navigation-link ' . wp_json_encode(
		array(
			'label' => $menu_label,
			'type'  => 'page',
			'id'    => $menu_page_id,
			'url'   => (string) get_permalink( $menu_page_id ),
			'kind'  => 'post-type',
		),
		JSON_UNESCAPED_SLASHES
	) . ' /-->';
}
$menu_content = implode( "\n", $menu_links );
$menu_id      = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'wp_navigation',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Header Menu',
			'post_content' => $menu_content,
		),
		true
	),
	'the site\'s menu'
);
// A page showing that menu in a menu block with a background and text colour of its own, never
// folded into a phone menu.
$menu_on_background_id = creel_sample_made(
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Sample Menu On A Background',
			'post_content' => '<!-- wp:navigation ' . wp_json_encode(
				array(
					'ref'                   => $menu_id,
					'overlayMenu'           => 'never',
					'ariaLabel'             => 'Menu on a background',
					// As the editor saves a menu block's colours picked by hand.
					'customBackgroundColor' => '#14283c',
					'customTextColor'       => '#faf0c8',
				)
			) . ' /-->',
		),
		true
	),
	'the page of the menu on a background'
);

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
			'catches'       => array(
				'full'        => creel_sample_page( $full_id ) + array(
					'species'  => $full['species'],
					'location' => $location_name,
					'photos'   => count( $photos ),
					'videos'   => 1,
					'gear'     => $gear_names,
					// Its first paragraph.
					'notes'    => strtok( $full['notes'], "\n" ),
				),
				'other'       => creel_sample_page( $other_id ),
				// A catch with more photos than the strip shows in 3 rows, on a phone or a computer.
				'manyPhotos'  => creel_sample_page( $many_photos_id ) + array( 'photos' => $many_photos ),
				// A catch with a date, a time and a long location, and that location's page.
				'longLocated' => creel_sample_page( $long_located_id ) + array(
					'location'    => get_term( $card_places['shown'] )->name,
					'locationUrl' => (string) get_term_link( $card_places['shown'], Locations::TAXONOMY ),
				),
			),
			// The fishing session, whose story places the full catch's cover, then a gallery, then
			// the full catch's video.
			'session'       => creel_sample_page( $session_id ) + array(
				'story' => array(
					'gallery' => count( $story_gallery ),
					'photos'  => 1 + count( $story_gallery ),
					'videos'  => 1,
				),
			),
			// The gear's names, by what each is: rod, reel, line, combo, bait and tackle.
			'gear'          => array_combine( array_keys( $gear_ids ), $gear_names ),
			// The Gear page, which shows that gear.
			'gearPage'      => array( 'url' => (string) get_permalink( Starting_Content::gear_page() ) ),
			// A page of two Gear cards of the combo, the bait and the tackle: in the content column,
			// then wide.
			'gearCards'     => array( 'url' => (string) get_permalink( $gear_cards_page_id ) ),
			// A page of Catch lists, and the Columns each is set to, in order: the last two wide.
			'catchCards'    => array(
				'url'     => (string) get_permalink( $card_page_id ),
				'columns' => $card_columns,
			),
			// A page of two Catch lists in the List display, in the content column then wide, and
			// how many rows each has.
			'catchRows'     => array(
				'url'   => (string) get_permalink( $row_page_id ),
				'count' => count( $row_catches ),
			),
			// A page of Session lists, and the Columns each is set to, in order: the last two wide.
			'sessionCards'  => array(
				'url'     => (string) get_permalink( $session_card_page_id ),
				'columns' => $card_columns,
			),
			// The Catches page and its catches of one year: how many, and of the pike; the titles
			// of the biggest three, in order, and how many have a size, with the address of the
			// newest that hasn't, which follows them; the oldest's address; the locations shown and
			// Hidden; the Map page; and how many were caught in each moon phase, by its name in
			// Sun_Moon::MOON_PHASES, as creel worked it out.
			'catchesPage'   => array(
				'url'          => (string) get_permalink( Starting_Content::catches_page() ),
				'year'         => $catches_page_year,
				'count'        => count( $catches_page_catches ),
				'perPage'      => 24,
				'pike'         => count( array_filter( $catches_page_catches, static fn( array $fields ): bool => 'Northern Pike' === $fields['species'] ) ),
				'biggest'      => array( ...array_column( $measured, 'title' ), ...array_slice( array_column( $weighed, 'title' ), 0, 2 ) ),
				'sized'        => count( $weighed ) + count( $measured ),
				'firstUnsized' => (string) get_permalink( (int) array_key_last( $unsized ) ),
				'oldest'       => (string) get_permalink( (int) array_key_first( $catches_page_catches ) ),
				'location'     => 'Sample Pike Point',
				'hidden'       => 'Sample Secret Cove',
				'mapUrl'       => (string) get_permalink( $map_page_id ),
				'moonPhases'   => array_count_values( array_map( static fn( int $catch_id ): string => Conditions::found( $catch_id )[ Conditions::MOON_PHASE ] ?? '', array_keys( $catches_page_catches ) ) ),
			),
			// The Stats page, which counts those catches in the Catches page's year; a season recap
			// of that year counting catches a day fished by month, at the content width; and a Stats
			// block of that year set to Wide with Species off.
			'statsPage'     => array(
				'url'            => (string) get_permalink( Starting_Content::stats_page() ),
				'aDayFished'     => (string) get_permalink( $a_day_fished_page_id ),
				'withoutSpecies' => (string) get_permalink( $without_species_page_id ),
			),
			// The site's menu, with no icon picked: its ID and its items' block markup; and a page
			// showing it on a background of its own.
			'menu'          => array(
				'id'           => $menu_id,
				'content'      => $menu_content,
				'onBackground' => (string) get_permalink( $menu_on_background_id ),
			),
			// The full catch's species' page, whose personal best it is.
			'speciesPage'   => array( 'url' => (string) get_term_link( Species::named( 'Smallmouth Bass' ), Species::TAXONOMY ) ),
			// The Sessions page, and how many sessions it shows before Load more.
			'sessionsPage'  => array(
				'url'     => (string) get_permalink( Starting_Content::sessions_page() ),
				'perPage' => 12,
			),
			// The Map page, and a page mapping the six catches in one square, with their newest four,
			// newest first; their year and species, and the species' page.
			'map'           => array(
				'url'        => (string) get_permalink( $map_page_id ),
				'oneSquare'  => (string) get_permalink( $one_square_id ),
				'year'       => 2018,
				'species'    => 'Lake Trout',
				'speciesUrl' => (string) get_term_link( Species::named( 'Lake Trout' ) ),
				'count'      => count( $map_catches ),
				'newest'     => array_slice( array_reverse( array_values( $map_catches ) ), 0, 4 ),
			),
			// The page mapping the map look's catches, once for each look, in order.
			'looks'         => array(
				'url'  => (string) get_permalink( $looks_page_id ),
				'maps' => array_keys( $looks ),
			),
			// Each device's folder of files for photo import, and the Groups tests', taken on its
			// day: the catches they make, each with its files, its local time and its position; and
			// the fishing session on the first Groups test's day.
			'import'        => array(
				'days'    => $import_days,
				'catches' => $import_catches,
				'session' => $groups_session,
			),
			// Each device's files for the tests of a site without ffmpeg: the day they were taken,
			// and the HEVC clip's name.
			'withoutFfmpeg' => $without_ffmpeg,
			// Each device's catch editor draft, ready to publish, and its draft fishing session.
			'editor'        => $editor,
			// Each device's session editor draft, its photo, and its catch and that catch's photo.
			'sessionEditor' => $session_editor,
			// Each device's draft with its weather, for the Conditions box, by its ID.
			'conditions'    => $conditions,
			// Each device's species for the Personal best tick, its published catch and its draft.
			'personalBest'  => $personal_best,
			// The day each device's Finish catches drafts were caught on, the species of the one
			// with no date, and the device whose ready draft's fishing session has no date.
			'finish'        => array(
				'days'    => $finish_days,
				'species' => $finish_species,
				'undated' => $finish_undated,
			),
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	)
);
WP_CLI::success( sprintf( 'Loaded the browser tests\' sample journal, on the %s theme.', get_stylesheet() ) );
