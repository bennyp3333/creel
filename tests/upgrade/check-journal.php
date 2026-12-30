<?php
/**
 * Checks a sample journal after creel has been updated and has upgraded it, for the "upgrade from
 * the last release" check (bin/check-upgrade.sh): the data, read back through this release's data
 * layer, is what the last release's load-sample-journal.php made, and the pages show it without
 * anything private.
 *
 * What the loader wrote is in its own release's words. When a release changes how a field is
 * given, this reads the old words too, for as long as a release that used them may be upgraded from.
 *
 * Run it with WP-CLI once the upgrade has finished: wp eval-file tests/upgrade/check-journal.php <journal.json>
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Conditions;
use Creel\First_Published;
use Creel\Gear;
use Creel\Likes;
use Creel\Locations;
use Creel\Mentions;
use Creel\Public_View;
use Creel\Sessions;
use Creel\Shop_Link;
use Creel\Species;
use Creel\Upgrade_Status;
use Creel\Upgrades;
use Creel\Video_File;
use Creel\Videos;
use Creel\Web_Versions;

defined( 'ABSPATH' ) || exit;

$journal  = json_decode( (string) file_get_contents( $args[0] ?? '' ), true );
$problems = array();
if ( ! is_array( $journal ) || empty( $journal['catches'] ) ) {
	WP_CLI::error( 'Give the file load-sample-journal.php wrote.' );
}

/**
 * Whether two values are the same. Numbers are compared as numbers, inside arrays too: the
 * journal's have been through JSON, which writes 345.0 as 345, so a float may come back an int.
 *
 * @param mixed $expected The value expected.
 * @param mixed $found    The value found.
 */
$same = static function ( mixed $expected, mixed $found ) use ( &$same ): bool {
	if ( is_array( $expected ) && is_array( $found ) ) {
		return array_keys( $expected ) === array_keys( $found )
			&& ! in_array( false, array_map( $same, array_values( $expected ), array_values( $found ) ), true );
	}
	if ( is_float( $expected ) || is_float( $found ) ) {
		return ( is_int( $expected ) || is_float( $expected ) ) && ( is_int( $found ) || is_float( $found ) )
			&& abs( $expected - $found ) < 0.0001;
	}

	return $expected === $found;
};

/**
 * Notes a problem if two values differ.
 *
 * @param string   $what     What's compared.
 * @param mixed    $expected The value expected.
 * @param mixed    $found    The value found.
 * @param string[] $problems The problems so far.
 */
$expect = static function ( string $what, mixed $expected, mixed $found, array &$problems ) use ( $same ): void {
	if ( ! $same( $expected, $found ) ) {
		$problems[] = sprintf( '%s: expected %s, found %s', $what, wp_json_encode( $expected ), wp_json_encode( $found ) );
	}
};

// The upgrade finished.
$expect( 'The data version', Upgrades::code_version(), Upgrades::data_version(), $problems );
$expect( 'Where the data stands', Upgrade_Status::CURRENT, Upgrades::status()->state, $problems );

// What no page may show, and by address, what only the page there may: an Exact catch's position.
$private         = array();
$only_there      = array();
$location_levels = array_column( $journal['locations'] ?? array(), 'privacy_level', 'name' );

// Species with their names, list fish, descriptions, photos and size-estimate formulas (the one
// picked, and the one each takes), which loaders of releases before them didn't make, and the
// address of one merged into another.
foreach ( $journal['species'] ?? array() as $name => $made ) {
	$species = Species::get( (int) $made['id'] );
	if ( ! $species ) {
		$problems[] = "The {$name} species ({$made['id']}) is gone.";
		continue;
	}

	foreach ( array( 'name', 'scientific_name', 'other_names', 'list_fish', 'description', 'photo', 'size_estimates' ) as $field ) {
		if ( array_key_exists( $field, $made ) ) {
			$expect( "The {$name} species' {$field}", $made[ $field ], $species->{$field}, $problems );
		}
	}
	if ( array_key_exists( 'size_formula', $made ) ) {
		$expect( "The {$name} species' size formula", $made['size_formula'], Species::size_formula( $species )?->id, $problems );
	}
	if ( $species->photo && ! wp_attachment_is_image( $species->photo ) ) {
		$problems[] = "The {$name} species' photo ({$species->photo}) isn't an image in the Media Library.";
	}

	if ( isset( $made['merged_from'] ) ) {
		$response = wp_remote_get(
			$made['merged_from'],
			array(
				'timeout'     => 30,
				'redirection' => 0,
			)
		);
		$expect( "{$made['merged_from']}'s answer", 301, wp_remote_retrieve_response_code( $response ), $problems );
		$expect( "Where {$made['merged_from']} leads", get_term_link( $species->id, Species::TAXONOMY ), wp_remote_retrieve_header( $response, 'location' ), $problems );
	}
}

// Locations, which loaders of releases before them didn't make. A Hidden location's name is private.
foreach ( $journal['locations'] ?? array() as $name => $made ) {
	$location = get_term( (int) $made['id'], Locations::TAXONOMY );
	if ( ! $location instanceof WP_Term ) {
		$problems[] = "The {$name} location ({$made['id']}) is gone.";
		continue;
	}

	$expect( "The {$name} location's name", $made['name'], Locations::plain_name( $location ), $problems );
	$expect( "The {$name} location's description", $made['description'], $location->description, $problems );
	$expect( "The {$name} location's privacy level", $made['privacy_level'], Locations::level( $location->term_id ), $problems );
	if ( 'hidden' === $made['privacy_level'] ) {
		$private[] = $made['name'];
	}
	// Its gauge, which loaders of releases before them didn't pick. A gauge's name and ID are private.
	if ( array_key_exists( 'gauge', $made ) ) {
		$expect( "The {$name} location's gauge", $made['gauge'], Locations::gauge( $location->term_id ), $problems );
		if ( $made['gauge'] ) {
			array_push( $private, $made['gauge']['id'], $made['gauge']['name'] );
		}
	}
}

foreach ( $journal['catches'] as $name => $made ) {
	$catch_id = (int) $made['id'];
	$given    = $made['fields'];
	$catch    = Catches::get( $catch_id );
	if ( ! $catch ) {
		$problems[] = "The {$name} catch ({$catch_id}) is gone.";
		continue;
	}

	$expect( "The {$name} catch's status", $made['published'] ? 'publish' : 'draft', get_post_status( $catch_id ), $problems );
	$expect( "The {$name} catch's species", $given['species'], $catch->species?->name, $problems );
	$expect( "The {$name} catch's date", $given['local_date'] ?? '', $catch->local_date, $problems );
	if ( isset( $given['local_time'] ) ) {
		$expect( "The {$name} catch's time", $given['local_time'], $catch->local_time, $problems );
	}
	if ( isset( $given['utc_offset'] ) ) {
		$expect( "The {$name} catch's UTC offset", $given['utc_offset'], $catch->utc_offset, $problems );
	}
	$expect( "The {$name} catch's length", isset( $given['length_cm'] ) ? (float) $given['length_cm'] : null, $catch->length_cm, $problems );
	$expect( "The {$name} catch's weight", isset( $given['weight_kg'] ) ? (float) $given['weight_kg'] : null, $catch->weight_kg, $problems );
	$expect( "Whether the {$name} catch was kept or released", $given['kept_or_released'] ?? '', $catch->kept_or_released, $problems );
	$expect( "The {$name} catch's notes", $given['notes'] ?? '', $catch->notes, $problems );
	$expect( "The {$name} catch's private note", $given['private_note'] ?? '', Catches::private_note( $catch_id ), $problems );
	$expect( "Whether the {$name} catch is featured", $given['featured'] ?? false, $catch->featured, $problems );
	// Its hand pick for its species' personal best, which loaders of releases before it didn't tick.
	$expect( "Whether the {$name} catch is the angler's pick for its species' personal best", $given['hand_picked'] ?? false, $catch->hand_picked, $problems );
	$expect( "The {$name} catch's own privacy level", $given['privacy_level'] ?? '', $catch->privacy_level, $problems );
	if ( isset( $given['title'] ) ) {
		$expect( "The {$name} catch's title", $given['title'], $catch->title, $problems );
	}
	// Videos, which loaders of releases before them didn't add.
	$expect( "The {$name} catch's photos and videos", $made['photos'] + ( $made['videos'] ?? 0 ), count( $catch->media ), $problems );
	// When it was first published, which loaders of releases before it didn't note: none for a draft.
	if ( array_key_exists( 'first_published', $made ) ) {
		$expect( "When the {$name} catch was first published", $made['first_published'], First_Published::of( $catch_id )?->format( DATE_ATOM ), $problems );
	}
	// Its sun stage, moon phase, weather and water, which loaders of releases before them didn't
	// note, and what its weather and water were looked up from, and when.
	if ( array_key_exists( 'conditions', $made ) ) {
		$expect( "The {$name} catch's conditions", $made['conditions'], Conditions::found( $catch_id ), $problems );
	}
	// Its corrections, which loaders of releases before them didn't type.
	if ( array_key_exists( 'corrections', $made ) ) {
		$expect( "The {$name} catch's corrections", $made['corrections'], Conditions::corrections( $catch_id ), $problems );
	}
	foreach ( Conditions::LOOKED_UP as $source ) {
		if ( array_key_exists( "{$source}_record", $made ) ) {
			$expect( "The {$name} catch's {$source} record", $made[ "{$source}_record" ], Conditions::record( $catch_id, $source ), $problems );
		}
	}
	if ( array_key_exists( 'location', $made ) ) {
		$expect( "The {$name} catch's location", $made['location'], $catch->location ? Locations::plain_name( $catch->location ) : null, $problems );
	}

	// Gear, which loaders of releases before it didn't give catches: by field, the gear's names in
	// the journal.
	if ( isset( $made['gear'] ) ) {
		foreach ( array_keys( Catches::GEAR_FIELDS ) as $field ) {
			$gear_given = $made['gear'][ $field ] ?? null;
			$expect(
				"The {$name} catch's {$field}",
				'tackle' === $field
					? array_map( static fn( string $gear_name ): int => (int) $journal['gear'][ $gear_name ]['id'], (array) $gear_given )
					: ( $gear_given ? (int) $journal['gear'][ $gear_given ]['id'] : 0 ),
				$catch->gear->{$field},
				$problems
			);
		}
	}

	$position = Catches::position( $catch_id );
	if ( ! $position || ! $made['position'] ) {
		$expect( "Whether the {$name} catch has a position", (bool) $made['position'], (bool) $position, $problems );
	} else {
		$expect( "The {$name} catch's latitude", (float) $made['position'][0], $position->latitude, $problems );
		$expect( "The {$name} catch's longitude", (float) $made['position'][1], $position->longitude, $problems );
	}

	// What no page may show: private notes, and positions as whole degrees with three decimals. The
	// page of an Exact catch is the one place its own position may be. The sample journal's site has
	// no exact period, so a catch there is Exact when its location is set to Exact and the catch to
	// nothing more private.
	if ( '' !== ( $given['private_note'] ?? '' ) ) {
		$private[] = $given['private_note'];
	}
	$is_exact = 'exact' === ( $location_levels[ $made['location'] ?? '' ] ?? '' ) && in_array( $given['privacy_level'] ?? '', array( '', 'exact' ), true );
	foreach ( (array) $made['position'] as $degrees ) {
		$written = sprintf( '%.7F', abs( (float) $degrees ) );
		$secret  = substr( $written, 0, strpos( $written, '.' ) + 4 );
		if ( $is_exact ) {
			$only_there[ get_permalink( $catch_id ) ][] = $secret;
		} else {
			$private[] = $secret;
		}
	}

	// The stored photos hold no GPS, and the stored videos no position. Each video has its poster.
	$as_uploaded = 0;
	foreach ( $catch->media as $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		$exif = $file && function_exists( 'exif_read_data' ) ? @exif_read_data( $file, 'GPS' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file without the section warns.
		if ( $exif ) {
			$problems[] = "The {$name} catch's stored photo {$file} holds GPS.";
		}
		if ( ! wp_attachment_is( 'video', $attachment_id ) ) {
			continue;
		}
		$video = $file ? Video_File::from_file( $file ) : null;
		if ( ! $video || $video->holds_position() ) {
			$problems[] = "The {$name} catch's stored video {$file} can't be read, or says where it was made.";
		}
		if ( ! Videos::poster_of( $attachment_id ) ) {
			$problems[] = "The {$name} catch's video {$attachment_id} has no poster.";
		}
		// A clip played as uploaded, cleaned without ffmpeg, which loaders of releases before it
		// didn't add: it stays so, with no web version or original.
		if ( Web_Versions::PLAYED_AS_UPLOADED === Web_Versions::status( $attachment_id ) ) {
			++$as_uploaded;
			continue;
		}

		// Its web version and kept original, which loaders of releases before them didn't make. The
		// original says nowhere, and no page names it.
		if ( ! isset( $made['kept_originals'] ) ) {
			continue;
		}
		if ( ! Web_Versions::is_ready( $attachment_id ) ) {
			$problems[] = "The {$name} catch's video {$attachment_id} has no web version.";
		}
		$original = Web_Versions::kept_original( $attachment_id );
		$kept     = '' !== $original ? Video_File::from_file( $original ) : null;
		if ( ! $kept || $kept->holds_position() ) {
			$problems[] = "The {$name} catch's video {$attachment_id} has no kept original, or it says where it was made.";
		} else {
			$private[] = wp_basename( $original );
		}
	}
	$expect( "The {$name} catch's clips played as uploaded", $made['as_uploaded'] ?? 0, $as_uploaded, $problems );
}

// Fishing sessions, which loaders of releases before them didn't make. All are published.
foreach ( $journal['sessions'] ?? array() as $name => $made ) {
	$session_id = (int) $made['id'];
	$given      = $made['fields'];
	$session    = Sessions::get( $session_id );
	if ( ! $session ) {
		$problems[] = "The {$name} session ({$session_id}) is gone.";
		continue;
	}

	$expect( "The {$name} session's status", 'publish', get_post_status( $session_id ), $problems );
	$expect( "The {$name} session's title", $made['title'], $session->title, $problems );
	foreach ( array( 'local_date', 'start_time', 'end_time', 'story' ) as $field ) {
		$expect( "The {$name} session's {$field}", $given[ $field ] ?? '', $session->{$field}, $problems );
	}
	if ( isset( $given['utc_offset'] ) ) {
		$expect( "The {$name} session's UTC offset", $given['utc_offset'], $session->utc_offset, $problems );
	}
	$expect( "The {$name} session's private note", $given['private_note'] ?? '', Sessions::private_note( $session_id ), $problems );
	$expect( "The {$name} session's location", $made['location'], $session->location ? Locations::plain_name( $session->location ) : null, $problems );
	// Covers, which loaders of releases before them didn't pick.
	if ( isset( $made['cover'] ) ) {
		$expect( "The {$name} session's cover", (int) $made['cover'], $session->cover, $problems );
	}
	// When it was first published, which loaders of releases before it didn't note.
	if ( array_key_exists( 'first_published', $made ) ) {
		$expect( "When the {$name} session was first published", $made['first_published'], First_Published::of( $session_id )?->format( DATE_ATOM ), $problems );
	}
	$expect(
		"The {$name} session's catches",
		array_map( static fn( string $catch_name ): int => (int) $journal['catches'][ $catch_name ]['id'], $made['catches'] ),
		$session->catches,
		$problems
	);
	if ( '' !== ( $given['private_note'] ?? '' ) ) {
		$private[] = $given['private_note'];
	}
}

// Gear, which loaders of releases before it didn't make. A retired item's name is private: the
// Gear page shows only current gear.
$current_gear = array();
foreach ( $journal['gear'] ?? array() as $name => $made ) {
	$gear = Gear::get( (int) $made['id'] );
	if ( ! $gear ) {
		$problems[] = "The {$name} gear ({$made['id']}) is gone.";
		continue;
	}

	$expect( "The {$name} gear's name", $made['name'], $gear->name, $problems );
	$expect( "The {$name} gear's kind", $made['kind'], $gear->kind, $problems );
	$expect( "The {$name} gear's type", $made['type'] ?? null, $gear->type?->name, $problems );
	$expect( "The {$name} gear's note", $made['note'] ?? '', $gear->note, $problems );
	$expect( "Whether the {$name} gear is retired", $made['retired'] ?? false, $gear->retired, $problems );
	$expect(
		"The {$name} gear's shop links",
		$made['shop_links'] ?? array(),
		array_map(
			static fn( Shop_Link $link ): array => array(
				'shop'      => $link->shop,
				'address'   => $link->address,
				'affiliate' => $link->affiliate,
			),
			$gear->shop_links
		),
		$problems
	);
	foreach ( array_keys( Gear::PARTS ) as $part ) {
		$part_name = $made['parts'][ $part ] ?? null;
		$expect( "The {$name} gear's {$part}", $part_name ? (int) $journal['gear'][ $part_name ]['id'] : 0, $gear->{$part}, $problems );
	}

	if ( $made['retired'] ?? false ) {
		$private[] = $made['name'];
	} else {
		$current_gear[] = $made['name'];
	}
}

// Posts, which loaders of releases before them didn't make, and the catches and sessions they
// mention, whose pages list them.
$listed_on = array();
foreach ( $journal['posts'] ?? array() as $name => $made ) {
	$mentioned = array(
		...array_map( static fn( string $catch_name ): int => (int) $journal['catches'][ $catch_name ]['id'], $made['catches'] ),
		...array_map( static fn( string $session_name ): int => (int) $journal['sessions'][ $session_name ]['id'], $made['sessions'] ),
	);
	sort( $mentioned );
	$expect( "What the {$name} post mentions", $mentioned, Mentions::of_post( (int) $made['id'] ), $problems );
	foreach ( $mentioned as $record_id ) {
		$listed_on[ $record_id ][] = $made['title'];
	}
}

// Likes and comments, which loaders of releases before them didn't make. A comment shows on its
// catch's or session's page.
foreach ( $journal['likes'] ?? array() as $what => $made ) {
	$expect( "The likes of {$what}", $made['count'], Likes::count( (int) $made['id'] ), $problems );
}
foreach ( $journal['comments'] ?? array() as $made ) {
	$listed_on[ (int) $made['id'] ][] = $made['text'];
}

// The pages: the home page, each published catch's page with its species and the gear it was made
// on, each session's page with its title, each species page with its name and description, the
// Gear page with the current gear, and the posts that mention a catch or session on its page.
$page_shows = array( home_url( '/' ) => array() );
foreach ( $journal['catches'] as $made ) {
	if ( ! $made['published'] ) {
		continue;
	}
	$shows = array( $made['fields']['species'] );
	foreach ( $made['gear'] ?? array() as $gear_given ) {
		foreach ( (array) $gear_given as $gear_name ) {
			$shows[] = $journal['gear'][ $gear_name ]['name'];
		}
	}
	// Its videos, once their web versions are made, or played as uploaded.
	if ( isset( $made['kept_originals'] ) || ! empty( $made['as_uploaded'] ) ) {
		foreach ( Catches::get( (int) $made['id'] )?->media ?? array() as $attachment_id ) {
			if ( wp_attachment_is( 'video', $attachment_id ) ) {
				$shows[] = wp_basename( (string) wp_get_attachment_url( $attachment_id ) );
			}
		}
	}
	$page_shows[ get_permalink( (int) $made['id'] ) ] = $shows;
}
foreach ( $journal['sessions'] ?? array() as $made ) {
	$page_shows[ get_permalink( (int) $made['id'] ) ] = array( $made['title'] );
}
foreach ( $journal['species'] ?? array() as $made ) {
	if ( isset( $made['description'] ) && Public_View::species( (int) $made['id'] ) ) {
		$page_shows[ get_term_link( (int) $made['id'], Species::TAXONOMY ) ] = array_filter( array( $made['name'], strtok( $made['description'], "\n" ) ) );
	}
}
if ( isset( $journal['gear_page'] ) ) {
	$page_shows[ get_permalink( (int) $journal['gear_page'] ) ] = $current_gear;
}
foreach ( $listed_on as $record_id => $titles ) {
	$page_shows[ get_permalink( $record_id ) ] = array( ...$page_shows[ get_permalink( $record_id ) ] ?? array(), ...$titles );
}
foreach ( $page_shows as $url => $shows ) {
	$response = wp_remote_get( $url, array( 'timeout' => 30 ) );
	$answered = wp_remote_retrieve_response_code( $response );
	$html     = html_entity_decode( wp_remote_retrieve_body( $response ), ENT_QUOTES );
	if ( 200 !== $answered ) {
		$problems[] = "{$url} answered {$answered}.";
		continue;
	}
	foreach ( $shows as $shown ) {
		if ( ! str_contains( $html, $shown ) ) {
			$problems[] = "{$url} doesn't show {$shown}.";
		}
	}
	if ( str_contains( $html, 'critical error' ) ) {
		$problems[] = "{$url} shows a critical error.";
	}
	foreach ( array_merge( $private, ...array_values( array_diff_key( $only_there, array( $url => true ) ) ) ) as $secret ) {
		if ( str_contains( $html, $secret ) ) {
			$problems[] = "{$url} shows {$secret}.";
		}
	}
}

if ( $problems ) {
	WP_CLI::error( "The journal made by creel {$journal['release']} isn't right after the update:\n- " . implode( "\n- ", $problems ) );
}
WP_CLI::success( sprintf( 'The journal made by creel %s upgraded to data version %d, and its pages work.', $journal['release'], Upgrades::data_version() ) );
