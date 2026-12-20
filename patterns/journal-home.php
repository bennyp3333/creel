<?php
/**
 * The Journal home pattern's blocks (see Patterns): a landscape photo the angler picks, behind the
 * site title, then the featured catches as photo cards, the latest four fishing sessions, and
 * links to the Catches, Sessions, Map and Stats pages. WordPress reads it when an editor asks for
 * creel's patterns, so the links are the pages' addresses then (see Journal_Pages); a page that's
 * gone has no link.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

$creel_links = array_filter(
	array(
		__( 'Catches', 'creel' )  => Creel\Journal_Pages::address( Creel\Journal_Pages::CATCHES ),
		__( 'Sessions', 'creel' ) => Creel\Journal_Pages::address( Creel\Journal_Pages::SESSIONS ),
		__( 'Map', 'creel' )      => Creel\Journal_Pages::address( Creel\Journal_Pages::MAP ),
		__( 'Stats', 'creel' )    => Creel\Journal_Pages::address( Creel\Journal_Pages::STATS ),
	)
);
?>
<!-- wp:cover {"dimRatio":40,"align":"full","style":{"dimensions":{"aspectRatio":"16/9"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-cover alignfull"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-40 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:site-title {"level":1,"textAlign":"center"} /--></div></div>
<!-- /wp:cover -->

<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Featured catches', 'creel' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:creel/catch-list {"source":"featured","count":8,"display":"cards","columns":4,"align":"wide"} /-->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Latest fishing sessions', 'creel' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:creel/session-list {"source":"latest","count":4,"columns":4,"align":"wide"} /-->

<!-- wp:buttons -->
<div class="wp-block-buttons">
<?php
foreach ( $creel_links as $creel_words => $creel_address ) :
	?>
	<!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $creel_address ); ?>"><?php echo esc_html( $creel_words ); ?></a></div>
<!-- /wp:button --><?php endforeach; ?></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
