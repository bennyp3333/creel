<?php
/**
 * Public_View class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * The only way public code reads catches, fishing sessions, species, locations, gear and the posts
 * that mention them: every block, layout and other public output goes through here, so the privacy
 * rules are applied in one place.
 *
 * It gives a catch's position only to the catch's own page, and only while the catch is Exact, and
 * its videos only there too, once their web versions are ready.
 * Otherwise it gives the cell (Exact elsewhere, or Approximate) or no position (Location name
 * only, Hidden). A Hidden catch doesn't even give its location, nor its session, and a session
 * leaves it out of its catches. A session at a Hidden location gives no location. What it gives never depends on
 * who's reading, so the logged-in owner gets exactly what visitors get, and a page cache can never
 * store more than visitors may see. A species is seen once a catch of it is published. WordPress's
 * own outputs see locations and species through here too (see Public_Terms, Public_Locations and
 * Species_Visibility).
 */
final class Public_View {

	/**
	 * The journal's stats as last worked out (see stats()), or null before then.
	 *
	 * @var Public_Stats|null
	 */
	private static ?Public_Stats $stats = null;

	/**
	 * When the stats were last worked out: the posts' and terms' last changes then.
	 *
	 * @var string
	 */
	private static string $stats_as_of = '';

	/**
	 * What the public may see of a catch.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Public_Catch|null The catch, or null if there's no such catch or the public can't see
	 *                           it. A catch that isn't published is seen only on its own page, which
	 *                           WordPress shows only to those who may preview it.
	 */
	public static function catch( int $catch_id ): ?Public_Catch {
		$own_page = self::is_own_page( $catch_id, Catches::POST_TYPE );
		if ( 'publish' !== get_post_status( $catch_id ) && ! $own_page ) {
			return null;
		}

		return self::public_catch( $catch_id, $own_page );
	}

	/**
	 * What the public may see of a catch in a list: a published catch, as it shows anywhere but its
	 * own page, even on its own page.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Public_Catch|null The catch, or null if there's no such catch or it isn't published.
	 */
	public static function listed_catch( int $catch_id ): ?Public_Catch {
		return 'publish' === get_post_status( $catch_id ) ? self::public_catch( $catch_id, false ) : null;
	}

	/**
	 * The catch a photo or video placed in a fishing session's story belongs to, for the photo
	 * viewer to link to: a published catch that doesn't hide where it was made, which the session
	 * would tell (its list of catches leaves such a catch out too). A video's poster belongs to its
	 * video, so its catch is a level up.
	 *
	 * @param int $file_id The photo's, video's or poster's attachment ID.
	 * @return Public_Catch|null The catch, or null if it belongs to none the public may follow it to.
	 */
	public static function story_file_catch( int $file_id ): ?Public_Catch {
		$catch_id = Record_Files::record_of( $file_id, Catches::POST_TYPE );
		$catch    = $catch_id ? self::listed_catch( $catch_id ) : null;

		return $catch && Privacy_Rules::HIDDEN !== $catch->privacy_level ? $catch : null;
	}

	/**
	 * What the public would see of a catch that isn't published, in a list, for an editor's preview
	 * of a block that names it (Output_Context::is_editor_preview()), so they see which catch it is.
	 * Visitors never get it, and nor do users who may not edit catches.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Public_Catch|null The catch, or null if there's no such catch, it's published, or it
	 *                           isn't asked for in such a preview by one of creel's editors.
	 */
	public static function unpublished_catch( int $catch_id ): ?Public_Catch {
		if ( ! Output_Context::is_editor_preview() || ! Permissions::is_editor_of( Catches::POST_TYPE ) || 'publish' === get_post_status( $catch_id ) ) {
			return null;
		}

		return self::public_catch( $catch_id, false );
	}

	/**
	 * The featured catches the public sees: published ones.
	 *
	 * @param string $order Newest, oldest or biggest first (see Catch_Filters::SORTS).
	 * @param int    $count How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order.
	 */
	public static function featured_catches( string $order, int $count ): array {
		return self::listed( self::in_order( self::published_catch_ids( array( 'meta_query' => Catches::featured_only() ) ), $order ), $count ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The few featured catches.
	}

	/**
	 * Every catch the public sees: the published ones.
	 *
	 * @param string $order Newest, oldest or biggest first (see Catch_Filters::SORTS).
	 * @param int    $count How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order.
	 */
	public static function all_catches( string $order, int $count ): array {
		return self::listed( self::in_order( self::published_catch_ids( array() ), $order ), $count );
	}

	/**
	 * Every catch the public sees through some filters, as the Catches page lists them. A catch
	 * that hides where it was made, or is at a location the public can't see, is listed like any
	 * other, but at no location: no location filter finds it, and the Location filter counts it
	 * nowhere. Nor is it in any map square, as it shows no cell. Its year and month, from its local
	 * date, and its sun stage and moon phase count like any other's. The filters keep only the
	 * values the public sees, so a Hidden location's slug picks nothing, as if it weren't there.
	 *
	 * @param Catch_Filters $filters  The filters, as the page's address holds them.
	 * @param int           $per_page How many catches a page shows, or 0 for all on one.
	 */
	public static function filtered_catches( Catch_Filters $filters, int $per_page ): Filtered_Catches {
		$catches     = array();
		$species     = array();
		$locations   = array();
		$years       = array();
		$months      = array();
		$sun_stages  = array_fill_keys( Sun_Moon::SUN_STAGES, 0 );
		$moon_phases = array_fill_keys( Sun_Moon::MOON_PHASES, 0 );
		foreach ( Catches::summaries( self::published_catch_ids( array() ) ) as $summary ) {
			$level    = Catches::effective_level_of( $summary );
			$location = self::shown_location( $level, $summary->location );
			$year     = (int) substr( $summary->local_date, 0, 4 );
			$month    = (int) substr( $summary->local_date, 5, 2 );

			if ( $summary->species ) {
				$species[ $summary->species->slug ]['name']  = $summary->species->name;
				$species[ $summary->species->slug ]['count'] = ( $species[ $summary->species->slug ]['count'] ?? 0 ) + 1;
			}
			if ( $location ) {
				$locations[ $location->slug ]['name']  = $location->name;
				$locations[ $location->slug ]['count'] = ( $locations[ $location->slug ]['count'] ?? 0 ) + 1;
			}
			if ( $year ) {
				$years[ $year ] = ( $years[ $year ] ?? 0 ) + 1;
			}
			if ( $month ) {
				$months[ $month ] = ( $months[ $month ] ?? 0 ) + 1;
			}
			if ( isset( $sun_stages[ $summary->sun_stage ] ) ) {
				++$sun_stages[ $summary->sun_stage ];
			}
			if ( isset( $moon_phases[ $summary->moon_phase ] ) ) {
				++$moon_phases[ $summary->moon_phase ];
			}

			$catches[] = array(
				'id'                  => $summary->id,
				'species'             => $summary->species ? $summary->species->slug : '',
				'location'            => $location ? $location->slug : '',
				'year'                => $year,
				'month'               => $month,
				'sun_stage'           => $summary->sun_stage,
				'moon_phase'          => $summary->moon_phase,
				'length_cm'           => $summary->length_cm,
				'weight_kg'           => $summary->weight_kg,
				'estimated_weight_kg' => $summary->estimated_weight_kg,
				'cell'                => self::shown_cell( $level, $summary->cell ),
			);
		}
		$by_name = static fn( array $one, array $other ): int => strnatcasecmp( $one['name'], $other['name'] );
		uasort( $species, $by_name );
		uasort( $locations, $by_name );
		krsort( $years );
		ksort( $months );
		$sun_stages  = array_filter( $sun_stages );
		$moon_phases = array_filter( $moon_phases );

		$filters = $filters->among(
			species: array_map( 'strval', array_keys( $species ) ),
			locations: array_map( 'strval', array_keys( $locations ) ),
			years: array_keys( $years ),
			months: array_keys( $months ),
			sun_stages: array_keys( $sun_stages ),
			moon_phases: array_keys( $moon_phases ),
		);
		$listed  = array_column( $filters->apply( $catches ), 'id' );
		$shown   = $per_page > 0 ? array_slice( $listed, 0, $per_page * $filters->pages ) : $listed;

		return new Filtered_Catches(
			filters: $filters,
			catches: self::listed( $shown, 0 ),
			total: count( $listed ),
			next: $listed[ count( $shown ) ] ?? 0,
			species: $species,
			locations: $locations,
			years: $years,
			months: $months,
			sun_stages: $sun_stages,
			moon_phases: $moon_phases,
		);
	}

	/**
	 * The catches the public sees in a fishing session: those it lists (see session()).
	 *
	 * @param int    $session_id The session's ID.
	 * @param string $order      Newest, oldest or biggest first (see Catch_Filters::SORTS).
	 * @param int    $count      How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order, or none if the public can't see the session.
	 */
	public static function catches_of_session( int $session_id, string $order, int $count ): array {
		$session = self::session( $session_id );
		if ( ! $session ) {
			return array();
		}

		return self::listed( self::in_order( array_reverse( $session->catches ), $order ), $count );
	}

	/**
	 * The catches the public sees of a species: its published ones, Hidden ones included, which
	 * show their species but never where they were made.
	 *
	 * @param int    $species_id The species' term ID.
	 * @param string $order      Newest, oldest or biggest first (see Catch_Filters::SORTS).
	 * @param int    $count      How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order, or none if the public can't see the species.
	 */
	public static function catches_of_species( int $species_id, string $order, int $count ): array {
		if ( ! self::species( $species_id ) ) {
			return array();
		}

		return self::listed(
			self::in_order(
				self::published_catch_ids(
					array(
						'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One species' catches.
							array(
								'taxonomy' => Species::TAXONOMY,
								'terms'    => $species_id,
							),
						),
					)
				),
				$order
			),
			$count
		);
	}

	/**
	 * The catches the public sees at a location: its published ones that show they were made there,
	 * so never a Hidden one.
	 *
	 * @param int    $location_id The location's term ID.
	 * @param string $order       Newest, oldest or biggest first (see Catch_Filters::SORTS).
	 * @param int    $count       How many at most, or 0 for all.
	 * @return Public_Catch[] The catches, in order, or none if the public can't see the location.
	 */
	public static function catches_at_location( int $location_id, string $order, int $count ): array {
		if ( ! self::location( $location_id ) ) {
			return array();
		}

		return self::listed(
			self::in_order(
				self::published_catch_ids(
					array(
						'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One location's catches.
							array(
								'taxonomy' => Locations::TAXONOMY,
								'terms'    => $location_id,
							),
						),
					)
				),
				$order
			),
			$count,
			static fn( Public_Catch $shown ): bool => $shown->location && $shown->location->term_id === $location_id
		);
	}

	/**
	 * What the public may see of a catch, which it may see (see catch()).
	 *
	 * @param int  $catch_id The catch's ID.
	 * @param bool $own_page Whether the page being drawn is the catch's own page.
	 * @return Public_Catch|null The catch, or null if there's no such catch.
	 */
	private static function public_catch( int $catch_id, bool $own_page ): ?Public_Catch {
		$fields = Catches::get( $catch_id );
		if ( ! $fields ) {
			return null;
		}

		$level    = Catches::effective_level( $catch_id );
		$cell     = self::shown_cell( $level, Catches::cell( $catch_id ) );
		$position = null;
		if ( Privacy_Rules::EXACT === $level && $own_page ) {
			$position = Catches::position( $catch_id );
		}

		// A video plays only on its catch's own page, once its web version is ready.
		$media   = array_values(
			array_filter(
				$fields->media,
				static fn( int $file_id ): bool => wp_attachment_is_image( $file_id ) || ( $own_page && wp_attachment_is( 'video', $file_id ) && Web_Versions::is_ready( $file_id ) )
			)
		);
		$posters = array();
		foreach ( $media as $file_id ) {
			$poster_id = wp_attachment_is( 'video', $file_id ) ? Videos::poster_of( $file_id ) : 0;
			if ( $poster_id ) {
				$posters[ $file_id ] = $poster_id;
			}
		}

		// The cover is a photo the public sees, or a poster of a video it would see on the catch's page.
		$cover = Record_Files::cover( $catch_id );
		if ( $cover && ! in_array( $cover, $media, true ) ) {
			$video = (int) wp_get_post_parent_id( $cover );
			$cover = in_array( $video, $fields->media, true ) && Videos::poster_of( $video ) === $cover && Web_Versions::is_ready( $video ) ? $cover : 0;
		}

		$estimates = Species::estimated_sizes( $fields->species, $fields->length_cm, $fields->weight_kg );

		return new Public_Catch(
			id: $catch_id,
			species: $fields->species,
			local_date: $fields->local_date,
			local_time: $fields->local_time,
			length_cm: $fields->length_cm,
			weight_kg: $fields->weight_kg,
			estimated_length_cm: $estimates['length_cm'],
			estimated_weight_kg: $estimates['weight_kg'],
			kept_or_released: $fields->kept_or_released,
			title: $fields->title,
			notes: $fields->notes,
			featured: $fields->featured,
			privacy_level: $level,
			cell: $cell,
			position: $position,
			media: $media,
			posters: $posters,
			cover: $cover,
			location: self::shown_location( $level, $fields->location ),
			session: Privacy_Rules::HIDDEN !== $level && $fields->session && 'publish' === get_post_status( $fields->session ) ? $fields->session : 0,
			published: 'publish' === get_post_status( $catch_id ),
		);
	}

	/**
	 * The cell a catch shows, anywhere but its own page while it's Exact: the cell its position falls
	 * in, while it's Exact or Approximate.
	 *
	 * @param string    $level The catch's effective level.
	 * @param Cell|null $cell  The cell saved with it, or null for none.
	 */
	private static function shown_cell( string $level, ?Cell $cell ): ?Cell {
		if ( ! in_array( $level, array( Privacy_Rules::EXACT, Privacy_Rules::APPROXIMATE ), true ) ) {
			return null;
		}

		// While cells are being made again at a new size, a cell saved at a smaller one is shown as
		// the bigger cell holding it, so the new size applies at once.
		return $cell?->at_least( Settings::privacy()->cell_size );
	}

	/**
	 * The location a catch shows: its own, unless the catch is Hidden.
	 *
	 * @param string        $level    The catch's effective level.
	 * @param \WP_Term|null $location Its location, or null for none.
	 */
	private static function shown_location( string $level, ?\WP_Term $location ): ?\WP_Term {
		return Privacy_Rules::HIDDEN !== $level ? $location : null;
	}

	/**
	 * What the public may see of a fishing session.
	 *
	 * @param int $session_id The session's ID.
	 * @return Public_Session|null The session, or null if there's no such session or the public
	 *                             can't see it. A session that isn't published is seen only on its
	 *                             own page, which WordPress shows only to those who may preview it.
	 */
	public static function session( int $session_id ): ?Public_Session {
		if ( 'publish' !== get_post_status( $session_id ) && ! self::is_own_page( $session_id, Sessions::POST_TYPE ) ) {
			return null;
		}

		return self::public_session( $session_id );
	}

	/**
	 * What the public may see of a fishing session in a list: a published session, even on its own
	 * page.
	 *
	 * @param int $session_id The session's ID.
	 * @return Public_Session|null The session, or null if there's no such session or it isn't published.
	 */
	public static function listed_session( int $session_id ): ?Public_Session {
		return 'publish' === get_post_status( $session_id ) ? self::public_session( $session_id ) : null;
	}

	/**
	 * When a catch or fishing session the public sees in a list was first published: the moment it
	 * took its place in the feed (see First_Published).
	 *
	 * @param int $record_id The record's ID.
	 * @return \DateTimeImmutable|null The moment, in UTC, or null if it isn't a published catch or
	 *                                 session.
	 */
	public static function first_published( int $record_id ): ?\DateTimeImmutable {
		return 'publish' === get_post_status( $record_id ) ? First_Published::of( $record_id ) : null;
	}

	/**
	 * What the public would see of a fishing session that isn't published, in a list, for an
	 * editor's preview of a block that names it (Output_Context::is_editor_preview()), so they see
	 * which session it is. Visitors never get it, and nor do users who may not edit sessions.
	 *
	 * @param int $session_id The session's ID.
	 * @return Public_Session|null The session, or null if there's no such session, it's published,
	 *                             or it isn't asked for in such a preview by one of creel's editors.
	 */
	public static function unpublished_session( int $session_id ): ?Public_Session {
		if ( ! Output_Context::is_editor_preview() || ! Permissions::is_editor_of( Sessions::POST_TYPE ) || 'publish' === get_post_status( $session_id ) ) {
			return null;
		}

		return self::public_session( $session_id );
	}

	/**
	 * The latest fishing sessions the public sees: published ones, the newest first.
	 *
	 * @param int $count How many at most, or 0 for all.
	 * @return Public_Session[] The sessions, in order.
	 */
	public static function latest_sessions( int $count ): array {
		$session_ids = get_posts(
			array(
				'post_type'      => Sessions::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $count > 0 ? $count : -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
			)
		);

		return array_values( array_filter( array_map( static fn( $session_id ): ?Public_Session => self::listed_session( (int) $session_id ), $session_ids ) ) );
	}

	/**
	 * The published posts that mention a catch or fishing session the public sees, the newest
	 * first (see Mentions). A catch's include those that mention its session, unless the catch is
	 * Hidden, which keeps its session to itself.
	 *
	 * @param int $record_id The catch's or session's ID.
	 * @return Public_Post[] The posts, or none if the public can't see such a catch or session.
	 */
	public static function posts_mentioning( int $record_id ): array {
		$catch     = self::catch( $record_id );
		$mentioned = array();
		if ( $catch ) {
			$mentioned = array_filter( array( $record_id, $catch->session ) );
		} elseif ( self::session( $record_id ) ) {
			$mentioned = array( $record_id );
		}

		return array_map(
			static fn( int $post_id ): Public_Post => new Public_Post(
				id: $post_id,
				title: get_the_title( $post_id ),
				local_date: (string) get_the_date( 'Y-m-d', $post_id ),
			),
			Mentions::published_posts_mentioning( $mentioned )
		);
	}

	/**
	 * How many times visitors have liked a published catch, fishing session or post (see Likes).
	 * Only those take likes.
	 *
	 * @param int $record_id The record's ID.
	 * @return int|null The count, or null if there's no such record, it isn't published, or it's
	 *                  another kind of post, such as a page or gear.
	 */
	public static function likes( int $record_id ): ?int {
		if ( 'publish' !== get_post_status( $record_id ) || ! in_array( get_post_type( $record_id ), Likes::POST_TYPES, true ) ) {
			return null;
		}

		return Likes::count( $record_id );
	}

	/**
	 * What the public may see of a fishing session, wherever it's allowed to (see session()).
	 *
	 * @param int $session_id The session's ID.
	 * @return Public_Session|null The session, or null if there's no such session.
	 */
	private static function public_session( int $session_id ): ?Public_Session {
		$fields = Sessions::get( $session_id );
		if ( ! $fields ) {
			return null;
		}

		$story   = $fields->story;
		$catches = self::seen_catches( $fields );

		return new Public_Session(
			id: $session_id,
			local_date: $fields->local_date,
			start_time: $fields->start_time,
			end_time: $fields->end_time,
			title: $fields->title,
			title_given: $fields->title_given,
			story: $story,
			location: $fields->location && Privacy_Rules::HIDDEN !== Locations::level_in_effect( $fields->location->term_id ) ? $fields->location : null,
			catches: $catches,
			cover: self::cover_of( $fields, $story, $catches ),
			published: 'publish' === get_post_status( $session_id ),
		);
	}

	/**
	 * A fishing session's cover, wherever it's shown small, such as in lists, cards and link
	 * previews: the photo the angler picked, or else the first photo in its story, or else the
	 * cover of its first catch the public sees that has one, or else the poster of the first video
	 * in its story whose web version is ready. A Hidden or unpublished catch never gives its cover.
	 *
	 * @param int $session_id The session's ID.
	 * @return int The cover's attachment ID, or 0 if it has none or there's no such session.
	 */
	public static function session_cover( int $session_id ): int {
		$fields = Sessions::get( $session_id );
		if ( ! $fields ) {
			return 0;
		}

		// Its catches are read only when neither its picked cover nor its story gives one.
		$cover = self::picked_or_story_cover( $fields, $fields->story );

		return $cover ? $cover : self::cover_past_story( $fields->story, self::seen_catches( $fields ) )['id'];
	}

	/**
	 * Gives WordPress's own outputs, such as embed cards, the Post Featured Image block and link
	 * previews, a session's cover as its featured image (see session_cover()). creel's editors'
	 * REST routes get the photo the angler picked, if any. Hooked to post_thumbnail_id.
	 *
	 * @param int      $thumbnail_id The featured image WordPress found.
	 * @param \WP_Post $post         The post.
	 * @return int The featured image's attachment ID.
	 */
	public static function show_session_cover( int $thumbnail_id, \WP_Post $post ): int {
		return Sessions::POST_TYPE === $post->post_type && ! Output_Context::is_editors_only_rest() ? self::session_cover( $post->ID ) : $thumbnail_id;
	}

	/**
	 * A session's cover (see session_cover()).
	 *
	 * @param Session_Fields $fields  The session's fields.
	 * @param string         $story   Its story, as the public sees it.
	 * @param int[]          $catches Its catches the public sees, in the order caught.
	 * @return int The cover's attachment ID, or 0 if it has none.
	 */
	private static function cover_of( Session_Fields $fields, string $story, array $catches ): int {
		$cover = self::picked_or_story_cover( $fields, $story );

		return $cover ? $cover : self::cover_past_story( $story, $catches )['id'];
	}

	/**
	 * A session's cover before it falls back to its catches and videos (see cover_of()): the photo
	 * the angler picked, or else the first photo in its story.
	 *
	 * @param Session_Fields $fields The session's fields.
	 * @param string         $story  Its story, as the public sees it.
	 * @return int The cover's attachment ID, or 0 if neither gives one.
	 */
	private static function picked_or_story_cover( Session_Fields $fields, string $story ): int {
		if ( $fields->cover && wp_attachment_is_image( $fields->cover ) ) {
			return $fields->cover;
		}
		foreach ( Story_Files::photos( $story ) as $photo_id ) {
			if ( wp_attachment_is_image( $photo_id ) ) {
				return $photo_id;
			}
		}

		return 0;
	}

	/**
	 * What a fishing session's cover falls back to when the angler picked none and its story places
	 * no photo, for the session editor's Cover box, which follows the story as it's written (see
	 * session_cover()).
	 *
	 * @param int $session_id The session's ID.
	 * @return array{id: int, from: string} The cover's attachment ID, and where it's from: catch
	 *                                      (its first catch visitors see's cover) or video (the
	 *                                      poster of the first video in its story); 0 and '' for
	 *                                      none.
	 */
	public static function session_cover_past_story( int $session_id ): array {
		$fields = Sessions::get( $session_id );

		return $fields ? self::cover_past_story( $fields->story, self::seen_catches( $fields ) ) : self::cover_past_story( '', array() );
	}

	/**
	 * A session's cover past its picked cover and its story's photos (see cover_of()).
	 *
	 * @param string $story   Its story, as the public sees it.
	 * @param int[]  $catches Its catches the public sees, in the order caught.
	 * @return array{id: int, from: string} The cover and where it's from (see session_cover_past_story()).
	 */
	private static function cover_past_story( string $story, array $catches ): array {
		foreach ( $catches as $catch_id ) {
			$cover = (int) self::listed_catch( $catch_id )?->cover;
			if ( $cover ) {
				return array(
					'id'   => $cover,
					'from' => 'catch',
				);
			}
		}
		$posters = self::story_posters( $story );
		if ( $posters ) {
			return array(
				'id'   => $posters[0],
				'from' => 'video',
			);
		}

		return array(
			'id'   => 0,
			'from' => '',
		);
	}

	/**
	 * Whether a fishing session's story shows its cover already, where the public reads it: the
	 * photo is placed in it, or it's the poster of a video placed in it (see session_cover()).
	 *
	 * @param Public_Session $session The session, as the public sees it.
	 */
	public static function story_shows_cover( Public_Session $session ): bool {
		return $session->cover && in_array( $session->cover, array( ...Story_Files::photos( $session->story ), ...self::story_posters( $session->story ) ), true );
	}

	/**
	 * The posters of the videos placed in a story whose web versions are ready, which the public
	 * sees in their place.
	 *
	 * @param string $story The story.
	 * @return int[] The posters' attachment IDs, in the order their videos are placed.
	 */
	private static function story_posters( string $story ): array {
		$posters = array();
		foreach ( Story_Files::videos( $story ) as $addresses ) {
			$video_id  = (int) current( array_filter( array_map( array( Videos::class, 'at' ), $addresses ) ) );
			$poster_id = $video_id && Web_Versions::is_ready( $video_id ) ? Videos::poster_of( $video_id ) : 0;
			if ( $poster_id ) {
				$posters[] = $poster_id;
			}
		}

		return $posters;
	}

	/**
	 * A session's catches the public sees: published, and not Hidden.
	 *
	 * @param Session_Fields $fields The session's fields.
	 * @return int[] Their IDs, in the order caught.
	 */
	private static function seen_catches( Session_Fields $fields ): array {
		return array_values(
			array_filter(
				$fields->catches,
				static fn( int $catch_id ): bool => 'publish' === get_post_status( $catch_id ) && Privacy_Rules::HIDDEN !== Catches::effective_level( $catch_id )
			)
		);
	}

	/**
	 * What the public may see of a location: one that shows where catches were made, or that a
	 * published fishing session names, with a page of its own.
	 *
	 * @param int $location_id The location's term ID.
	 * @return \WP_Term|null The location, or null if there's no such location or the public can't
	 *                       see it: it's Hidden (by its own level or the site's default), or none
	 *                       of its published catches shows where it was made and no published
	 *                       session names it.
	 */
	public static function location( int $location_id ): ?\WP_Term {
		$location = get_term( $location_id, Locations::TAXONOMY );

		return $location instanceof \WP_Term && in_array( $location_id, self::shown_location_ids( array( $location_id ) ), true ) ? $location : null;
	}

	/**
	 * The locations the public may see (see location()).
	 *
	 * @param int[]|null $among Only these locations' term IDs, or null for every location.
	 * @return int[] Their term IDs.
	 */
	public static function shown_location_ids( ?array $among = null ): array {
		if ( array() === $among ) {
			return array();
		}

		// A session has no level of its own, so it passes the catches' meta query.
		$record_ids = get_posts(
			array(
				'post_type'      => array( Catches::POST_TYPE, Sessions::POST_TYPE ),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One query for every location shown.
					null === $among
						? array(
							'taxonomy' => Locations::TAXONOMY,
							'operator' => 'EXISTS',
						)
						: array(
							'taxonomy' => Locations::TAXONOMY,
							'terms'    => $among,
						),
				),
				'meta_query'     => Catches::not_hidden_by_own_level(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- As above.
			)
		);
		if ( ! $record_ids ) {
			return array();
		}

		$location_ids = wp_get_object_terms( $record_ids, Locations::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( ! is_array( $location_ids ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_unique( array_map( 'intval', $location_ids ) ),
				static fn( int $location_id ): bool => ( null === $among || in_array( $location_id, $among, true ) )
					&& Privacy_Rules::HIDDEN !== Locations::level_in_effect( $location_id )
			)
		);
	}

	/**
	 * What the public may see of a species: one that a published catch has, with a page of its own.
	 *
	 * @param int $species_id The species' term ID.
	 * @return Public_Species|null The species, or null if there's no such species or no published
	 *                             catch has it yet.
	 */
	public static function species( int $species_id ): ?Public_Species {
		return self::species_among( array( $species_id ) )[ $species_id ] ?? null;
	}

	/**
	 * What the public may see of many species at once (see species()), read in a few queries
	 * however many there are, as the Stats page's table lists them.
	 *
	 * @param int[] $species_ids The species' term IDs.
	 * @return array<int, Public_Species> Those the public may see, in the order given, by term ID.
	 */
	public static function species_among( array $species_ids ): array {
		$shown = self::shown_species_ids( $species_ids );
		_prime_term_caches( $shown );

		$fields_by_id = array();
		foreach ( $species_ids as $species_id ) {
			$fields = in_array( $species_id, $shown, true ) ? Species::get( $species_id ) : null;
			if ( $fields ) {
				$fields_by_id[ $species_id ] = $fields;
			}
		}
		_prime_post_caches( array_filter( array_column( $fields_by_id, 'photo' ) ), false, true );

		return array_map(
			static fn( Species_Fields $fields ): Public_Species => new Public_Species(
				id: $fields->id,
				name: $fields->name,
				scientific_name: $fields->scientific_name,
				other_names: $fields->other_names,
				description: $fields->description,
				photo: $fields->photo && wp_attachment_is_image( $fields->photo ) ? $fields->photo : 0,
				slug: (string) get_term_field( 'slug', $fields->id, Species::TAXONOMY ),
			),
			$fields_by_id
		);
	}

	/**
	 * The species the public may see (see species()).
	 *
	 * @param int[]|null $among Only these species' term IDs, or null for every species.
	 * @return int[] Their term IDs.
	 */
	public static function shown_species_ids( ?array $among = null ): array {
		if ( array() === $among ) {
			return array();
		}

		$catch_ids = get_posts(
			array(
				'post_type'      => Catches::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One query for every species shown.
					null === $among
						? array(
							'taxonomy' => Species::TAXONOMY,
							'operator' => 'EXISTS',
						)
						: array(
							'taxonomy' => Species::TAXONOMY,
							'terms'    => $among,
						),
				),
			)
		);
		if ( ! $catch_ids ) {
			return array();
		}

		$species_ids = wp_get_object_terms( $catch_ids, Species::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( ! is_array( $species_ids ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_unique( array_map( 'intval', $species_ids ) ),
				static fn( int $species_id ): bool => null === $among || in_array( $species_id, $among, true )
			)
		);
	}

	/**
	 * The journal's stats as the public sees them, of its published catches and fishing sessions
	 * only, Hidden catches included, which show their species and date but no location:
	 * - each species' personal best: the published catch the angler picked by hand, or else the
	 *   first of its published catches in the Biggest sort (see Catch_Filters::personal_bests());
	 * - each catch's species, local date, sizes, taken and estimated, and moon phase, as the Moon
	 *   filter matches it, each species' name, and each session's start date with the moon phase at
	 *   that day's midday by the session's clock, which the Stats page counts (see Public_Stats).
	 *
	 * They're worked out for the whole journal at once, in the few queries that read every
	 * published catch and session, and again only once a post or term has changed since, as every
	 * card and row asks.
	 */
	public static function stats(): Public_Stats {
		$as_of = wp_cache_get_last_changed( 'posts' ) . ' ' . wp_cache_get_last_changed( 'terms' );
		if ( null === self::$stats || $as_of !== self::$stats_as_of ) {
			$summaries   = Catches::summaries( self::published_catch_ids( array() ) );
			$session_ids = get_posts(
				array(
					'post_type'      => Sessions::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$names       = array();
			foreach ( $summaries as $summary ) {
				if ( $summary->species ) {
					$names[ $summary->species->term_id ] = Species::plain_name( $summary->species );
				}
			}
			self::$stats       = new Public_Stats(
				personal_bests: Catch_Filters::personal_bests( array_map( static fn( Catch_Summary $summary ): array => $summary->ranked_by(), $summaries ) ),
				catches: array_map(
					static fn( Catch_Summary $summary ): array => array(
						'id'                  => $summary->id,
						'species'             => $summary->species ? $summary->species->term_id : 0,
						'local_date'          => $summary->local_date,
						'length_cm'           => $summary->length_cm,
						'weight_kg'           => $summary->weight_kg,
						'estimated_length_cm' => $summary->estimated_length_cm,
						'estimated_weight_kg' => $summary->estimated_weight_kg,
						'moon_phase'          => $summary->moon_phase,
					),
					$summaries
				),
				sessions: array_values(
					array_map(
						static fn( ?\DateTimeImmutable $midday ): array => array(
							'local_date'   => $midday ? $midday->format( 'Y-m-d' ) : '',
							'midday_phase' => $midday ? Sun_Moon::moon_phase( $midday ) : '',
						),
						Sessions::middays( array_map( 'intval', $session_ids ) )
					)
				),
				species_names: $names,
			);
			self::$stats_as_of = $as_of;
		}

		return self::$stats;
	}

	/**
	 * Whether what's being made is a public output, which shows locations and species only as this
	 * class gives them: not wp-admin, WP-CLI, WP-Cron, XML-RPC or a REST route that answers only
	 * creel's editors, which see every one as it is, so nothing that edits a journal loses one.
	 */
	public static function is_public_output(): bool {
		return ! is_admin()
			&& ! wp_doing_cron()
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			&& ! Output_Context::is_editors_only_rest();
	}

	/**
	 * The gear the public sees, as the Gear page lists it: published gear the angler hasn't retired.
	 * A combo shows the parts the public sees, and its rods, reels and lines aren't listed again on
	 * their own. Its shop links are for creel's gear blocks only, which label them (Gear_Html).
	 *
	 * Combos, baits and terminal tackle have their catch counts, of published catches only, all
	 * counted in one query. Baits and tackle go by them, the most first, then A to Z.
	 */
	public static function gear_list(): Gear_List {
		$current = array();
		foreach ( Gear::current() as $fields ) {
			$current[ $fields->id ] = $fields;
		}
		$counts = Catches::counts_by_gear();

		$in_combos = array();
		$by_kind   = array_fill_keys( Gear::KINDS, array() );
		foreach ( $current as $fields ) {
			$parts = array();
			if ( 'combo' === $fields->kind ) {
				foreach ( $fields->parts() as $part => $part_id ) {
					if ( isset( $current[ $part_id ] ) ) {
						$parts[ $part ]        = self::public_gear( $current[ $part_id ] );
						$in_combos[ $part_id ] = true;
					}
				}
			}
			$by_kind[ $fields->kind ][] = self::public_gear( $fields, $parts, self::catch_count( $fields, $counts ) );
		}

		$not_in_combos = static fn( array $items ): array => array_values( array_filter( $items, static fn( Public_Gear $item ): bool => ! isset( $in_combos[ $item->id ] ) ) );
		// Gear::current() gives them A to Z, which a stable sort keeps among equal counts.
		$most_caught = static function ( array $items ): array {
			usort( $items, static fn( Public_Gear $a, Public_Gear $b ): int => $b->catches <=> $a->catches );

			return $items;
		};

		return new Gear_List(
			combos: $by_kind['combo'],
			baits: $most_caught( $by_kind['bait'] ),
			tackle: $most_caught( $by_kind['tackle'] ),
			rods: $not_in_combos( $by_kind['rod'] ),
			reels: $not_in_combos( $by_kind['reel'] ),
			lines: $not_in_combos( $by_kind['line'] ),
			other: $by_kind['other'],
		);
	}

	/**
	 * The conditions the public sees of a catch, as its weather panel shows them: the sun stage and
	 * moon phase creel found when the catch was saved, and the weather and water it looked up, for
	 * the time it was caught, each as the angler corrected it, if they did, and like any other. A
	 * Hidden catch's water is left off: it would tell which river it was.
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Public_Conditions|null The conditions, or null if the public can't see the catch (see catch()).
	 */
	public static function conditions( int $catch_id ): ?Public_Conditions {
		$catch = self::catch( $catch_id );
		if ( ! $catch ) {
			return null;
		}

		// A Hidden catch shows its sun stage, moon and weather like any other (decided in #100), but
		// not its water.
		$found  = Conditions::shown( $catch_id );
		$number = static fn( string $condition ): ?float => isset( $found[ $condition ] ) ? (float) $found[ $condition ] : null;
		$water  = static fn( string $condition ): ?float => Privacy_Rules::HIDDEN === $catch->privacy_level ? null : $number( $condition );

		return new Public_Conditions(
			local_time: $catch->local_time,
			sun_stage: (string) ( $found[ Conditions::SUN_STAGE ] ?? '' ),
			moon_phase: (string) ( $found[ Conditions::MOON_PHASE ] ?? '' ),
			sky: (string) ( $found[ Conditions::SKY ] ?? '' ),
			air_temperature: $number( Conditions::AIR_TEMPERATURE ),
			wind_speed: $number( Conditions::WIND_SPEED ),
			wind_direction: $number( Conditions::WIND_DIRECTION ),
			pressure: $number( Conditions::PRESSURE ),
			pressure_trend: (string) ( $found[ Conditions::PRESSURE_TREND ] ?? '' ),
			flow: $water( Conditions::FLOW ),
			level: $water( Conditions::LEVEL ),
			water_temperature: $water( Conditions::WATER_TEMPERATURE ),
		);
	}

	/**
	 * The conditions the public sees of a fishing session, as its weather panel shows them, gathered
	 * from those of the catches it lists (see Public_Conditions::gathered()). A Hidden catch isn't one
	 * of them, so its water never shows there.
	 *
	 * @param int $session_id The session's ID.
	 * @return Public_Conditions|null The conditions, or null if the public can't see the session (see
	 *                                session()) or sees none of its catches.
	 */
	public static function session_conditions( int $session_id ): ?Public_Conditions {
		$session = self::session( $session_id );
		if ( ! $session ) {
			return null;
		}

		return Public_Conditions::gathered( array_values( array_filter( array_map( array( self::class, 'conditions' ), $session->catches ) ) ) );
	}

	/**
	 * The gear the public sees a catch was made on, as its Gear used block shows it: published gear
	 * only, retired gear included. A combo shows the parts the catch had, not its parts now, and
	 * with no combo the public sees, the parts show on their own. Its shop links are for creel's
	 * gear blocks only, which label them (Gear_Html).
	 *
	 * @param int $catch_id The catch's ID.
	 * @return Gear_Used|null The gear, or null if the public can't see the catch (see catch()).
	 */
	public static function gear_used( int $catch_id ): ?Gear_Used {
		$gear = self::catch( $catch_id ) ? Catches::get( $catch_id )?->gear : null;
		if ( ! $gear ) {
			return null;
		}

		$parts = array();
		foreach ( $gear->parts() as $part => $gear_id ) {
			$item = self::published_gear( $gear_id );
			if ( $item ) {
				$parts[ $part ] = $item;
			}
		}
		$combo = self::published_gear( $gear->combo, $parts );

		return new Gear_Used(
			combo: $combo,
			parts: $combo ? array() : $parts,
			bait: self::published_gear( $gear->bait ),
			tackle: array_values( array_filter( array_map( static fn( int $gear_id ): ?Public_Gear => self::published_gear( $gear_id ), $gear->tackle ) ) ),
		);
	}

	/**
	 * The gear the public sees in a Gear card: the items the angler picked, in the order picked,
	 * published gear only, retired gear included. A combo shows the parts it had when it was picked,
	 * not its parts now. Its shop links are for creel's gear blocks only, which label them
	 * (Gear_Html). Where they're shown, combos, baits and terminal tackle have their catch counts, of
	 * published catches only, all counted in one query; their parts have none.
	 *
	 * In an editor's preview of the block (Output_Context::is_editor_preview()), gear that isn't
	 * published shows too, marked so, so the angler sees which item it is. Visitors never get it, and
	 * nor do users who may not edit gear.
	 *
	 * @param array<int, mixed> $items       The card's items, as its block saves them: each an array
	 *                                       with the item's id and, for a combo, its parts by part
	 *                                       (rod, reel, main_line, leader) as they were when it was
	 *                                       picked.
	 * @param bool              $with_counts Whether the card shows catch counts, so they're counted.
	 */
	public static function gear_card( array $items, bool $with_counts ): Gear_Card {
		$chosen = array();
		$counts = $with_counts && $items ? Catches::counts_by_gear() : array();
		foreach ( array_filter( $items, 'is_array' ) as $item ) {
			$fields = self::card_gear( (int) ( $item['id'] ?? 0 ) );
			if ( ! $fields ) {
				continue;
			}

			$parts = array();
			foreach ( 'combo' === $fields->kind ? Gear::PARTS : array() as $part => $kind ) {
				$part_id     = (int) ( $item['parts'][ $part ] ?? 0 );
				$part_fields = Gear::is_in_catalog( $part_id, $kind ) ? self::card_gear( $part_id ) : null;
				if ( $part_fields ) {
					$parts[ $part ] = self::public_gear( $part_fields );
				}
			}
			$chosen[] = self::public_gear( $fields, $parts, self::catch_count( $fields, $counts ) );
		}

		return new Gear_Card( $chosen );
	}

	/**
	 * A gear item's catch count, if its kind has one (Public_Gear::COUNTED_KINDS).
	 *
	 * @param Gear_Fields     $fields The item's fields.
	 * @param array<int, int> $counts Every item's count, by ID, as Catches::counts_by_gear() gives them.
	 */
	private static function catch_count( Gear_Fields $fields, array $counts ): int {
		return in_array( $fields->kind, Public_Gear::COUNTED_KINDS, true ) ? ( $counts[ $fields->id ] ?? 0 ) : 0;
	}

	/**
	 * A gear item a Gear card shows: published, retired or not, or, in an editor's preview, any
	 * item.
	 *
	 * @param int $gear_id The item's ID, or 0 for none.
	 * @return Gear_Fields|null Its fields, or null if there's none or the card doesn't show it.
	 */
	private static function card_gear( int $gear_id ): ?Gear_Fields {
		$shown = 'publish' === get_post_status( $gear_id )
			|| ( Output_Context::is_editor_preview() && Permissions::is_editor_of( Gear::POST_TYPE ) );

		return $gear_id && $shown ? Gear::get( $gear_id ) : null;
	}

	/**
	 * What the public may see of a gear item if it's published, retired or not.
	 *
	 * @param int                        $gear_id The item's ID, or 0 for none.
	 * @param array<string, Public_Gear> $parts   A combo's parts the public sees, by part.
	 * @return Public_Gear|null The item, or null if there's none or it isn't published.
	 */
	private static function published_gear( int $gear_id, array $parts = array() ): ?Public_Gear {
		$fields = $gear_id && 'publish' === get_post_status( $gear_id ) ? Gear::get( $gear_id ) : null;

		return $fields ? self::public_gear( $fields, $parts ) : null;
	}

	/**
	 * What the public may see of a published gear item, or of one that isn't published, for an
	 * editor's preview, marked so.
	 *
	 * @param Gear_Fields                $fields  The item's fields.
	 * @param array<string, Public_Gear> $parts   A combo's parts the public sees, by part.
	 * @param int                        $catches Its catch count, where it's shown.
	 */
	private static function public_gear( Gear_Fields $fields, array $parts = array(), int $catches = 0 ): Public_Gear {
		$published = 'publish' === get_post_status( $fields->id );

		return new Public_Gear(
			id: $fields->id,
			name: $fields->name,
			kind: $fields->kind,
			type: $fields->type ? $fields->type->name : '',
			note: $fields->note,
			photo: $fields->photo,
			shop_links: $fields->shop_links,
			parts: $parts,
			published: $published,
			catches: $catches,
		);
	}

	/**
	 * The published catches a query finds, newest first.
	 *
	 * @param array<string, mixed> $query What to find, as WP_Query takes it.
	 * @return int[] Their IDs.
	 */
	private static function published_catch_ids( array $query ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Catches::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
				) + $query
			)
		);
	}

	/**
	 * Catches in a list's order.
	 *
	 * @param int[]  $catch_ids The catches' IDs, newest first.
	 * @param string $order     Newest, oldest or biggest first (see Catch_Filters::SORTS): biggest
	 *                          by their sizes as stored and estimated (see Catch_Filters::biggest_first()).
	 * @return int[] Their IDs, in that order.
	 */
	private static function in_order( array $catch_ids, string $order ): array {
		return match ( $order ) {
			'oldest'  => array_reverse( $catch_ids ),
			'biggest' => array_column(
				Catch_Filters::biggest_first( array_map( static fn( Catch_Summary $summary ): array => $summary->ranked_by(), Catches::summaries( $catch_ids ) ) ),
				'id'
			),
			default   => $catch_ids,
		};
	}

	/**
	 * What the public may see of catches in a list (see listed_catch()).
	 *
	 * @param int[]                               $catch_ids The catches' IDs, in order.
	 * @param int                                 $count     How many at most, or 0 for all.
	 * @param (callable(Public_Catch): bool)|null $shown     Whether the list shows a catch the public
	 *                                                       sees, or null for each one.
	 * @return Public_Catch[] The catches, in order.
	 */
	private static function listed( array $catch_ids, int $count, ?callable $shown = null ): array {
		// A map of every catch reads them all.
		Catches::read_ahead( $count > 0 ? array_slice( $catch_ids, 0, $count ) : $catch_ids );
		$listed = array();
		foreach ( $catch_ids as $catch_id ) {
			$catch = self::listed_catch( $catch_id );
			if ( $catch && ( ! $shown || $shown( $catch ) ) ) {
				$listed[] = $catch;
				if ( count( $listed ) === $count ) {
					break;
				}
			}
		}

		return $listed;
	}

	/**
	 * Whether the page being drawn is a record's own page: the page of that one catch or session,
	 * not a list, an embed card or another page showing it.
	 *
	 * @param int    $record_id The record's ID.
	 * @param string $post_type Its post type.
	 */
	private static function is_own_page( int $record_id, string $post_type ): bool {
		return is_singular( $post_type ) && ! is_embed() && get_queried_object_id() === $record_id;
	}
}
