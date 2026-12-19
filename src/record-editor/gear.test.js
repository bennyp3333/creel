/**
 * Tests for what the gear editor works out from its fields: the item's title as the bar shows it,
 * whether it can be published, what it sends when saved, the Affiliate link tick as a shop link is
 * typed, and why Move to Trash is greyed out.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	gearChangesOf,
	gearFormOf,
	gearPublishing,
	gearTitle,
	linkTyped,
	trashRefusal,
} from './gear';

/**
 * A gear item as the gear route gives it in the edit context, with fields that differ from a new
 * item's.
 *
 * @param {Object} [fields] The fields that differ.
 * @return {Object} The item.
 */
const answer = ( fields = {} ) => ( {
	id: 7,
	status: 'auto-draft',
	title: { raw: '' },
	kind: 'other',
	type: '',
	parts: { rod: 0, reel: 0, main_line: 0, leader: 0 },
	note: '',
	retired: false,
	shop_links: [],
	photo: null,
	catches_using: 0,
	...fields,
} );

/**
 * A shop link as the form holds it.
 *
 * @param {string}  shop      Its shop.
 * @param {string}  address   Its address.
 * @param {boolean} affiliate Whether it's ticked.
 * @param {Object}  [more]    More of its fields, such as saved.
 * @return {Object} The link.
 */
const link = ( shop, address, affiliate, more = {} ) => ( {
	shop,
	address,
	affiliate,
	...more,
} );

describe( 'gearFormOf', () => {
	it( "puts a bait's type under its kind, and each saved link keeps its tick", () => {
		expect(
			gearFormOf(
				answer( {
					status: 'publish',
					title: { raw: 'Glow Grub' },
					kind: 'bait',
					type: 'Soft plastic',
					note: 'Glows.',
					photo: { id: 12, url: 'https://example.org/grub.jpg' },
					shop_links: [
						link( 'Amazon', 'https://amzn.to/3Fake', true ),
					],
				} )
			)
		).toEqual( {
			name: 'Glow Grub',
			kind: 'bait',
			types: { bait: 'Soft plastic', tackle: '' },
			parts: { rod: 0, reel: 0, main_line: 0, leader: 0 },
			note: 'Glows.',
			photo: { id: 12, url: 'https://example.org/grub.jpg' },
			links: [
				link( 'Amazon', 'https://amzn.to/3Fake', true, {
					saved: true,
				} ),
			],
		} );
	} );
} );

describe( 'gearFormOf for Add New', () => {
	it( "gives the item Add New made no name, not WordPress's Auto Draft", () => {
		expect(
			gearFormOf( answer( { title: { raw: 'Auto Draft' } } ) ).name
		).toBe( '' );
		expect(
			gearFormOf(
				answer( { status: 'draft', title: { raw: 'Auto Draft' } } )
			).name
		).toBe( 'Auto Draft' );
	} );
} );

describe( 'gearChangesOf', () => {
	it( 'sends nothing for a form as it was read', () => {
		const loaded = gearFormOf(
			answer( { kind: 'bait', type: 'Soft plastic' } )
		);

		expect( gearChangesOf( loaded, loaded ) ).toEqual( {} );
	} );

	it( 'sends the name as the title, and the note, kind and photo changed', () => {
		const loaded = gearFormOf( answer() );

		expect(
			gearChangesOf( loaded, {
				...loaded,
				name: 'Glow Grub',
				note: 'Glows.',
				kind: 'reel',
				photo: { id: 12, url: 'https://example.org/grub.jpg' },
			} )
		).toEqual( {
			title: 'Glow Grub',
			note: 'Glows.',
			kind: 'reel',
			featured_media: 12,
		} );
		expect(
			gearChangesOf(
				gearFormOf( answer( { photo: { id: 12, url: '' } } ) ),
				{ ...loaded, photo: null }
			)
		).toEqual( { featured_media: 0 } );
	} );

	it( 'sends the type of the kind picked, only for a bait or tackle', () => {
		const loaded = gearFormOf(
			answer( { kind: 'bait', type: 'Soft plastic' } )
		);
		const typed = {
			...loaded,
			types: { bait: 'Glow plastic', tackle: 'Jig head' },
		};

		expect( gearChangesOf( loaded, typed ) ).toEqual( {
			type: 'Glow plastic',
		} );
		expect( gearChangesOf( loaded, { ...typed, kind: 'tackle' } ) ).toEqual(
			{ kind: 'tackle', type: 'Jig head' }
		);
		expect( gearChangesOf( loaded, { ...typed, kind: 'rod' } ) ).toEqual( {
			kind: 'rod',
		} );
	} );

	it( "sends a combo's parts, only for a combo", () => {
		const loaded = gearFormOf( answer() );
		const parts = { rod: 3, reel: 4, main_line: 5, leader: 0 };

		expect(
			gearChangesOf( loaded, { ...loaded, kind: 'combo', parts } )
		).toEqual( { kind: 'combo', parts } );
		expect( gearChangesOf( loaded, { ...loaded, parts } ) ).toEqual( {} );

		const combo = gearFormOf( answer( { kind: 'combo', parts } ) );
		expect(
			gearChangesOf( combo, {
				...combo,
				parts: { ...parts, leader: 6 },
			} )
		).toEqual( { parts: { ...parts, leader: 6 } } );
	} );

	it( 'sends the shop links filled in, in order, once any changes', () => {
		const loaded = gearFormOf(
			answer( {
				shop_links: [ link( 'Amazon', 'https://amzn.to/3Fake', true ) ],
			} )
		);

		expect(
			gearChangesOf( loaded, {
				...loaded,
				links: [ ...loaded.links, link( '', '', false ) ],
			} )
		).toEqual( {} );
		expect(
			gearChangesOf( loaded, {
				...loaded,
				links: [
					link(
						'Tackle Shack',
						'https://tackleshack.example/grub',
						false,
						{
							decided: true,
						}
					),
					link( '', '', false ),
					...loaded.links,
				],
			} )
		).toEqual( {
			shop_links: [
				link(
					'Tackle Shack',
					'https://tackleshack.example/grub',
					false
				),
				link( 'Amazon', 'https://amzn.to/3Fake', true ),
			],
		} );
		expect( gearChangesOf( loaded, { ...loaded, links: [] } ) ).toEqual( {
			shop_links: [],
		} );
		// A link with only a shop goes too, so the site can say it needs an address.
		expect(
			gearChangesOf( loaded, {
				...loaded,
				links: [ link( 'Tackle Shack', '', false ) ],
			} )
		).toEqual( { shop_links: [ link( 'Tackle Shack', '', false ) ] } );
	} );
} );

describe( 'gearTitle and gearPublishing', () => {
	const form = gearFormOf( answer() );

	it( 'shows the name, or New gear item for none', () => {
		expect( gearTitle( { ...form, name: '  Glow Grub ' } ) ).toBe(
			'Glow Grub'
		);
		expect( gearTitle( { ...form, name: '  ' } ) ).toBe( 'New gear item' );
	} );

	it( 'needs a name to publish, then Update once published', () => {
		expect( gearPublishing( form, 'auto-draft' ) ).toEqual( {
			published: false,
			button: 'Publish',
			needs: 'Needs a name',
		} );
		expect(
			gearPublishing( { ...form, name: 'Glow Grub' }, 'draft' )
		).toEqual( { published: false, button: 'Publish', needs: '' } );
		expect(
			gearPublishing( { ...form, name: 'Glow Grub' }, 'publish' )
		).toEqual( { published: true, button: 'Update', needs: '' } );
	} );
} );

describe( 'linkTyped', () => {
	const shopsSaved = [
		{ shop: 'Amazon', affiliate: true },
		{ shop: 'Bass Pro Shops', affiliate: false },
	];

	it( 'ticks a new link as its shop is typed, from the last link to that shop', () => {
		const typed = linkTyped(
			[ link( '', '', false ) ],
			0,
			{ shop: 'amazon' },
			shopsSaved
		);

		expect( typed ).toEqual( [ link( 'amazon', '', true ) ] );
		expect(
			linkTyped( typed, 0, { shop: 'Bass Pro Shops' }, shopsSaved )
		).toEqual( [ link( 'Bass Pro Shops', '', false ) ] );
	} );

	it( 'counts the other links on the screen as later than the saved ones', () => {
		expect(
			linkTyped(
				[
					link( 'Amazon', 'https://www.amazon.com/dp/B0FAKE', false ),
					link( '', '', false ),
				],
				1,
				{ shop: 'Amazon' },
				shopsSaved
			)[ 1 ].affiliate
		).toBe( false );
	} );

	it( 'ticks an Amazon affiliate address whatever the shop', () => {
		expect(
			linkTyped(
				[ link( 'Bass Pro Shops', '', false ) ],
				0,
				{ address: 'https://amzn.to/3Fake' },
				shopsSaved
			)[ 0 ].affiliate
		).toBe( true );
	} );

	it( "leaves a saved link's tick as it was saved", () => {
		expect(
			linkTyped(
				[
					link( 'Bass Pro Shops', 'https://basspro.example/a', true, {
						saved: true,
					} ),
				],
				0,
				{ address: 'https://basspro.example/b' },
				shopsSaved
			)[ 0 ].affiliate
		).toBe( true );
	} );

	it( "stops following what's typed once the angler ticks or unticks it", () => {
		const unticked = linkTyped(
			[ link( 'Amazon', '', true ) ],
			0,
			{ affiliate: false },
			shopsSaved
		);

		expect( unticked ).toEqual( [
			link( 'Amazon', '', false, { decided: true } ),
		] );
		expect(
			linkTyped(
				unticked,
				0,
				{ address: 'https://www.amazon.com/dp/B0FAKE' },
				shopsSaved
			)[ 0 ].affiliate
		).toBe( false );
	} );
} );

describe( 'trashRefusal', () => {
	it( "says why an item catches use can't go to the Trash", () => {
		expect( trashRefusal( 0 ) ).toBe( '' );
		expect( trashRefusal( 1 ) ).toBe(
			'Used for 1 catch: retire it instead'
		);
		expect( trashRefusal( 14 ) ).toBe(
			'Used for 14 catches: retire it instead'
		);
	} );
} );
