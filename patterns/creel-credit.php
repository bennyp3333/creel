<?php
/**
 * The creel credit pattern's block (see Patterns): one line for the angler's site footer, "Fishing
 * journal made with creel", with creel linking to creel's page on GitHub. The angler inserts it and
 * edits it as their own; creel never adds it by itself, and never edits the theme's footer.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

$creel_credit = sprintf(
	/* translators: %s: "creel", linked to creel's page on GitHub. */
	__( 'Fishing journal made with %s', 'creel' ),
	'<a href="https://github.com/bennyp3333/creel">creel</a>'
);
?>
<!-- wp:paragraph -->
<p><?php echo wp_kses( $creel_credit, array( 'a' => array( 'href' => true ) ) ); ?></p>
<!-- /wp:paragraph -->
