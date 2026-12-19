/**
 * What the Affiliate link tick of a shop link starts as, while its address is typed: ticked when
 * the address looks like an Amazon affiliate link, or when the angler's last link to the same shop
 * was ticked. The angler can always change it.
 *
 * License: GPL-2.0-or-later
 */

/**
 * Amazon's short links, which its Associates tools make for affiliate links.
 */
const AMAZON_SHORT_LINKS = [ 'amzn.to', 'amzn.eu', 'amzn.asia' ];

/**
 * A shop's name as names are compared: whatever its case and spacing.
 *
 * @param {string} shop The shop's name.
 * @return {string} The name to compare.
 */
export function shopKey( shop ) {
	return shop.trim().replace( /\s+/g, ' ' ).toLowerCase();
}

/**
 * Whether the angler's last link to each shop was an affiliate link.
 *
 * @param {Array<{shop: string, affiliate: boolean}>} links Shop names with whether each link was
 *                                                          ticked, the last link last.
 * @return {Map<string, boolean>} Whether the last link was ticked, by shopKey().
 */
export function lastTickedByShop( links ) {
	return new Map(
		links.map( ( { shop, affiliate } ) => [ shopKey( shop ), affiliate ] )
	);
}

/**
 * Whether an address looks like an Amazon affiliate link: one carrying an Associates tag, or one of
 * Amazon's short links.
 *
 * @param {string} address The address, as typed so far.
 * @return {boolean} Whether it does.
 */
export function looksLikeAmazonAffiliate( address ) {
	return (
		/[?&]tag=[^&#\s]/i.test( address ) ||
		AMAZON_SHORT_LINKS.includes( siteOf( address ) )
	);
}

/**
 * What a shop link's Affiliate link tick starts as. A saved link keeps the tick it was saved
 * with, unless an Amazon affiliate address is typed over it, so it never loses its label.
 *
 * @param {Object}               link         The link.
 * @param {string}               link.address Its address, as typed so far.
 * @param {string}               link.shop    Its shop's name.
 * @param {boolean}              [link.saved] The tick it was saved with, for a saved link.
 * @param {Map<string, boolean>} lastTicked   Whether the last link to each shop was ticked (lastTickedByShop()).
 * @return {boolean} Whether it starts ticked.
 */
export function affiliateDefault( { address, shop, saved }, lastTicked ) {
	if ( looksLikeAmazonAffiliate( address ) ) {
		return true;
	}

	return undefined === saved
		? true === lastTicked.get( shopKey( shop ) )
		: saved;
}

/**
 * The site an address is on, such as amzn.to, typed with or without its https://.
 *
 * @param {string} address The address.
 * @return {string} The site, in lower case.
 */
function siteOf( address ) {
	const [ , site = '' ] =
		/^\s*(?:[a-z][a-z\d+.-]*:\/\/)?([^/?#\s]*)/i.exec( address ) ?? [];

	return site
		.replace( /^[^@]*@/, '' )
		.replace( /:\d*$/, '' )
		.toLowerCase();
}
