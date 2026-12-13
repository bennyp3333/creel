<?php
/**
 * Redirect_Exception: a redirect caught during a test's page request.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * WordPress ends the request after a redirect, which would end the test run too.
 * Journal_Test_Case throws this instead, so a test can check where the page sent the browser.
 */
final class Redirect_Exception extends Exception {

	/**
	 * The address the browser was sent to.
	 *
	 * @var string
	 */
	public readonly string $location;

	/**
	 * The HTTP status of the redirect, such as 301.
	 *
	 * @var int
	 */
	public readonly int $status;

	/**
	 * Records a redirect.
	 *
	 * @param string $location The address the browser was sent to.
	 * @param int    $status   The HTTP status of the redirect.
	 */
	public function __construct( string $location, int $status ) {
		parent::__construct( "Redirected ({$status}) to {$location}" );
		$this->location = $location;
		$this->status   = $status;
	}

	/**
	 * Throws the redirect WordPress is about to send. Hooked to wp_redirect by Journal_Test_Case.
	 *
	 * @param string $location The address the browser would be sent to.
	 * @param int    $status   The HTTP status of the redirect.
	 * @throws Redirect_Exception Always.
	 */
	public static function raise( string $location, int $status ): never {
		throw new self( $location, $status );
	}
}
