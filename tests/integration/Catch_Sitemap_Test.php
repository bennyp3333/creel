<?php
/**
 * Tests for catches in the site's sitemaps.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

use Creel\Catches;
use Creel\Position;

/**
 * WordPress's sitemaps tell search engines about every published catch's page, and nothing more:
 * no catch that isn't published, and no position.
 *
 * The position here is made up, out at sea.
 */
final class Catch_Sitemap_Test extends Journal_Test_Case {

	public function test_the_sitemaps_list_only_published_catches(): void {
		$this->set_privacy( array( 'default_level' => 'exact' ) );
		$published = $this->publish_catch(
			array(
				'species'    => 'Walleye',
				'local_date' => wp_date( 'Y-m-d' ),
				'position'   => new Position( 12.3456789, -45.6789123 ),
			)
		);
		Catches::create(
			array(
				'species'    => 'Northern Pike',
				'local_date' => '2026-06-15',
			)
		);
		$trashed = $this->publish_catch(
			array(
				'species'    => 'Yellow Perch',
				'local_date' => '2026-06-16',
			)
		);
		wp_trash_post( $trashed );

		$index = $this->request_sitemap( home_url( '/wp-sitemap.xml' ) );
		$this->assertSame( 1, preg_match( '#<loc>([^<]*creel_catch[^<]*)</loc>#', $index, $catch_sitemap ), 'The index should list the catches\' sitemap.' );
		$sitemap = $this->request_sitemap( $catch_sitemap[1] );

		$this->assertSame( 1, substr_count( $sitemap, '<url>' ) );
		$this->assertStringContainsString( '<loc>' . get_permalink( $published ) . '</loc>', $sitemap );
		$this->assertStringNotContainsString( 'pike', $sitemap );
		$this->assertStringNotContainsString( 'perch', $sitemap );
		$this->assertStringNotContainsString( '12.345', $sitemap );
		$this->assertStringNotContainsString( '45.678', $sitemap );
	}
}
