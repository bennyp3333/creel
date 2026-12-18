<?php
/**
 * Tests for the hand-off in a post type's three-step save.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Declared_Changes;
use Creel\Journal_Import;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * A screen or route declares the fields it's about to change. As WordPress works out the post's
 * fields, the type's data layer takes up the changes declared for that post; once WordPress has
 * saved the post, they're handed over for the data layer to write, once.
 *
 * Each test runs in a process of its own: the changes are kept for the request, and an import
 * stays underway to its end.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Declared_Changes_Test extends TestCase {

	public function test_the_changes_declared_for_a_post_are_taken_up_as_it_saves_and_handed_over_once(): void {
		Declared_Changes::declare( 'creel_catch', 7, array( 'length' => '18' ) );

		$this->assertSame( array( 'length' => '18' ), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array( 'ID' => 7 ) ) );
		$this->assertSame( array( 'length' => '18' ), Declared_Changes::hand_over( 'creel_catch' ) );
		$this->assertNull( Declared_Changes::hand_over( 'creel_catch' ), 'A save is written once.' );

		$this->assertSame( array(), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array( 'ID' => 7 ) ), 'The next save declared nothing.' );
		$this->assertSame( array(), Declared_Changes::hand_over( 'creel_catch' ) );
	}

	public function test_each_post_gets_the_changes_declared_for_it(): void {
		Declared_Changes::declare( 'creel_catch', 7, array( 'length' => '18' ) );
		Declared_Changes::declare( 'creel_catch', 8, array( 'length' => '21' ) );
		Declared_Changes::declare( 'creel_catch', 0, array( 'length' => '9' ) );

		$this->assertSame( array( 'length' => '21' ), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array( 'ID' => 8 ) ) );
		$this->assertSame( array( 'length' => '21' ), Declared_Changes::hand_over( 'creel_catch' ) );
		$this->assertSame( array( 'length' => '9' ), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array() ), 'A new post has no ID yet.' );
		$this->assertSame( array( 'length' => '9' ), Declared_Changes::hand_over( 'creel_catch' ) );
		$this->assertSame( array( 'length' => '18' ), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array( 'ID' => 7 ) ) );
		$this->assertSame( array( 'length' => '18' ), Declared_Changes::hand_over( 'creel_catch' ) );
	}

	public function test_each_post_type_gets_its_own_changes_and_leaves_other_types_saves_alone(): void {
		Declared_Changes::declare( 'creel_catch', 0, array( 'length' => '18' ) );
		Declared_Changes::declare( 'creel_session', 0, array( 'local_date' => '2026-12-18' ) );

		// Every data layer's filter runs for every post WordPress saves.
		$this->assertNull( Declared_Changes::take( 'creel_catch', self::post( 'creel_session' ), array() ) );
		$this->assertSame( array( 'local_date' => '2026-12-18' ), Declared_Changes::take( 'creel_session', self::post( 'creel_session' ), array() ) );
		$this->assertNull( Declared_Changes::take( 'creel_session', self::post( 'creel_catch' ), array() ) );
		$this->assertSame( array( 'length' => '18' ), Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array() ) );

		$this->assertSame( array( 'local_date' => '2026-12-18' ), Declared_Changes::hand_over( 'creel_session' ) );
		$this->assertSame( array( 'length' => '18' ), Declared_Changes::hand_over( 'creel_catch' ) );
	}

	public function test_a_post_going_to_the_trash_or_an_auto_draft_is_left_to_wordpress(): void {
		Declared_Changes::declare( 'creel_gear', 7, array( 'name' => 'Ugly Stik' ) );

		$this->assertNull( Declared_Changes::take( 'creel_gear', self::post( 'creel_gear', 'trash' ), array( 'ID' => 7 ) ) );
		$this->assertNull( Declared_Changes::take( 'creel_gear', self::post( 'creel_gear', 'auto-draft' ), array( 'ID' => 7 ) ) );
		$this->assertNull( Declared_Changes::hand_over( 'creel_gear' ), 'Nothing is written.' );

		$this->assertSame( array( 'name' => 'Ugly Stik' ), Declared_Changes::take( 'creel_gear', self::post( 'creel_gear', 'publish' ), array( 'ID' => 7 ) ), 'The changes are kept for the save they were declared for.' );
		$this->assertSame( array( 'name' => 'Ugly Stik' ), Declared_Changes::hand_over( 'creel_gear' ) );
	}

	public function test_a_change_wordpress_was_given_rather_than_declared_is_written_with_the_rest(): void {
		Declared_Changes::declare( 'creel_catch', 7, array( 'length' => '18' ) );
		Declared_Changes::take( 'creel_catch', self::post( 'creel_catch' ), array( 'ID' => 7 ) );

		$all = array(
			'length'  => '18',
			'species' => 'Walleye',
		);
		$this->assertSame( $all, Declared_Changes::add( 'creel_catch', array( 'species' => 'Walleye' ) ) );
		$this->assertSame( $all, Declared_Changes::hand_over( 'creel_catch' ), 'It\'s written with the changes declared.' );
	}

	/**
	 * A record an import writes arrives as it was exported, its post fields already worked out.
	 */
	public function test_every_type_leaves_its_posts_to_wordpress_while_a_journal_is_imported(): void {
		Journal_Import::start();

		foreach ( array( 'creel_catch', 'creel_session', 'creel_gear' ) as $post_type ) {
			Declared_Changes::declare( $post_type, 0, array( 'title' => 'Declared as the import ran' ) );

			$this->assertNull( Declared_Changes::take( $post_type, self::post( $post_type, 'publish' ), array() ), $post_type );
			$this->assertNull( Declared_Changes::hand_over( $post_type ), "Nothing is written to the imported $post_type." );
		}
	}

	/**
	 * The post fields WordPress is about to save, as wp_insert_post_data passes them.
	 *
	 * @param string $post_type   The post's type.
	 * @param string $post_status The status WordPress is saving.
	 * @return array<string, mixed> The post fields.
	 */
	private static function post( string $post_type, string $post_status = 'draft' ): array {
		return array(
			'post_type'   => $post_type,
			'post_status' => $post_status,
			'post_title'  => 'A title',
		);
	}
}
