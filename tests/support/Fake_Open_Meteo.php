<?php
/**
 * Fake_Open_Meteo class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * Open-Meteo's Historical Weather API, faked at WordPress's HTTP API (pre_http_request), so tests
 * and sample journals never reach it. It answers every request with a recorded answer: Open-Meteo's
 * for a made-up place out at sea off Oregon on June 21, 2026 (open-meteo/at-sea-2026-06-21.json),
 * for each place asked, its hours moved to each day asked. So hour H of any day, in UTC, has that
 * recording's values for hour H. It keeps each request it answers.
 */
final class Fake_Open_Meteo {

	/**
	 * Each request it was sent: its query, such as latitude => 45.00.
	 *
	 * @var array<int, array<string, string>>
	 */
	public array $calls = array();

	/**
	 * How it answers: with the weather, with no values yet (as for the last few days), or not at
	 * all (as when it's down).
	 *
	 * @var string
	 */
	private string $answers = 'weather';

	/**
	 * The hourly variables it has no values for, such as wind_speed_10m.
	 *
	 * @var string[]
	 */
	private array $missing = array();

	/**
	 * Starts answering Open-Meteo's requests.
	 */
	public function __construct() {
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Stops answering them.
	 */
	public function stop(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
	}

	/**
	 * Answers with the weather from now on.
	 *
	 * @param string ...$missing The hourly variables it has no values for, such as wind_speed_10m.
	 */
	public function answers( string ...$missing ): void {
		$this->answers = 'weather';
		$this->missing = $missing;
	}

	/**
	 * Answers with no values yet from now on, as Open-Meteo does for hours it hasn't got yet.
	 */
	public function has_nothing_yet(): void {
		$this->answers = 'nothing yet';
	}

	/**
	 * Doesn't answer from now on: each request times out.
	 */
	public function is_down(): void {
		$this->answers = 'down';
	}

	/**
	 * Answers a request to Open-Meteo's Historical Weather API. Hooked to pre_http_request.
	 *
	 * @param mixed                $pre  What answers the request so far: false to send it.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  Its address.
	 * @return mixed The answer, or what answered it so far for a request elsewhere.
	 */
	public function answer( mixed $pre, array $args, string $url ): mixed {
		if ( 'archive-api.open-meteo.com' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $pre;
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->calls[] = $query;
		if ( 'down' === $this->answers ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 15001 milliseconds with 0 bytes received' );
		}

		$recorded = json_decode( (string) file_get_contents( __DIR__ . '/open-meteo/at-sea-2026-06-21.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the tests'.
		$hourly   = array_fill_keys( array_keys( $recorded['hourly'] ), array() );
		$last_day = strtotime( $query['end_date'] . ' UTC' );
		for ( $day = strtotime( $query['start_date'] . ' UTC' ); $day <= $last_day; $day += DAY_IN_SECONDS ) {
			foreach ( array_keys( $recorded['hourly']['time'] ) as $hour ) {
				foreach ( array_keys( $hourly ) as $variable ) {
					if ( 'time' === $variable ) {
						$hourly[ $variable ][] = $day + $hour * HOUR_IN_SECONDS;
					} elseif ( 'nothing yet' === $this->answers || in_array( $variable, $this->missing, true ) ) {
						$hourly[ $variable ][] = null;
					} else {
						$hourly[ $variable ][] = $recorded['hourly'][ $variable ][ $hour ];
					}
				}
			}
		}
		$places = array_map(
			static fn( string $latitude, string $longitude ): array => array(
				'latitude'  => (float) $latitude,
				'longitude' => (float) $longitude,
				'hourly'    => $hourly,
			) + $recorded,
			explode( ',', $query['latitude'] ),
			explode( ',', $query['longitude'] )
		);

		return array(
			'headers'  => array( 'content-type' => 'application/json; charset=utf-8' ),
			'body'     => (string) wp_json_encode( 1 === count( $places ) ? $places[0] : $places ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
