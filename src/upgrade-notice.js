/**
 * Keeps creel's "updating your journal" notice counting up on an open wp-admin screen. Each of
 * WordPress's Heartbeat ticks asks creel how the upgrade is going, and the notice is replaced with
 * the one creel sends back, until the upgrade has finished or stopped.
 *
 * License: GPL-2.0-or-later
 */

/**
 * What the Heartbeat sends to ask, and what creel's answer comes under (Upgrade_Notices::HEARTBEAT_KEY).
 */
const KEY = 'creel_upgrade';

/**
 * The notice's ID.
 */
const NOTICE_ID = 'creel-upgrade-notice';

let asking = true;

// Every 15 seconds, rather than Heartbeat's usual minute, while the notice counts up.
const usualInterval = window.wp.heartbeat.interval();
window.wp.heartbeat.interval( 15 );

// Heartbeat's events are jQuery's, and Heartbeat (this script's dependency) loads WordPress's jQuery.
window
	.jQuery( document )
	.on( 'heartbeat-send', ( event, data ) => {
		if ( asking ) {
			data[ KEY ] = true;
		}
	} )
	.on( 'heartbeat-tick', ( event, data ) => {
		const answer = data[ KEY ];
		const notice = document.getElementById( NOTICE_ID );
		if ( ! answer || ! notice ) {
			return;
		}

		// creel's own notice, built and escaped by WordPress on the server.
		notice.outerHTML = answer.notice;
		asking = answer.underway;
		if ( ! asking ) {
			window.wp.heartbeat.interval( usualInterval );
		}
	} );
