/**
 * Tests for what the session editor works out from its fields: the session's title as the bar
 * shows it, whether it can be published, what it sends when saved, and its Cover box.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import {
	automaticCover,
	coverLine,
	coverStrip,
	madeTitle,
	sessionChangesOf,
	sessionFormOf,
	sessionPublishing,
	sessionTitle,
	storyPhotos,
} from './session';

/**
 * A form as the session editor holds it, with fields that differ from an empty session's.
 *
 * @param {Object} [fields] The fields that differ.
 * @return {Object} The form.
 */
const form = ( fields = {} ) => ( {
	title: '',
	date: '',
	from: '',
	to: '',
	offset: '',
	location: '',
	story: '',
	cover: 0,
	privateNote: '',
	allowComments: true,
	...fields,
} );

/**
 * The site, as the session editor's settings give it: its locations and its default level.
 */
const site = {
	locations: [
		{ id: 4, name: 'Mill Pond', hidden: false },
		{ id: 5, name: 'Secret Cove', hidden: true },
	],
	newLocationsHidden: false,
	locale: 'en-US',
};

describe( 'sessionTitle', () => {
	it( 'shows the title the angler gave, over the one made', () => {
		expect(
			sessionTitle(
				form( {
					title: ' Steelhead at the dam ',
					location: 'Mill Pond',
					date: '2026-12-11',
				} ),
				site
			)
		).toBe( 'Steelhead at the dam' );
	} );

	it( 'makes one from the location and date as creel does', () => {
		expect(
			sessionTitle(
				form( { location: 'Mill Pond', date: '2026-12-11' } ),
				site
			)
		).toBe( 'Mill Pond · 11 Dec 2026' );
	} );

	it( 'makes one from whichever of them the session has', () => {
		expect( sessionTitle( form( { location: 'mill pond ' } ), site ) ).toBe(
			'mill pond'
		);
		expect( sessionTitle( form( { date: '2026-09-03' } ), site ) ).toBe(
			'3 Sep 2026'
		);
	} );

	it( 'never names a Hidden location, or a new one when new ones are Hidden', () => {
		expect(
			sessionTitle(
				form( { location: 'Secret Cove', date: '2026-12-11' } ),
				site
			)
		).toBe( '11 Dec 2026' );
		expect(
			sessionTitle(
				form( { location: 'Made-up Bay', date: '2026-12-11' } ),
				{ ...site, newLocationsHidden: true }
			)
		).toBe( '11 Dec 2026' );
		expect(
			sessionTitle(
				form( { location: 'Made-up Bay', date: '2026-12-11' } ),
				site
			)
		).toBe( 'Made-up Bay · 11 Dec 2026' );
	} );

	it( 'calls a session with nothing to make one from a new fishing session', () => {
		expect( sessionTitle( form( { title: '  ' } ), site ) ).toBe(
			'New fishing session'
		);
		expect( madeTitle( form(), site ) ).toBe( '' );
	} );
} );

describe( 'sessionPublishing', () => {
	it( 'waits for a date', () => {
		expect( sessionPublishing( form(), 'auto-draft' ) ).toEqual( {
			published: false,
			button: 'Publish',
			needs: 'Needs a date',
		} );
		expect(
			sessionPublishing( form( { date: '2026-12-11' } ), 'draft' )
		).toEqual( { published: false, button: 'Publish', needs: '' } );
	} );

	it( 'updates a published session, which still needs its date', () => {
		expect(
			sessionPublishing( form( { date: '2026-12-11' } ), 'publish' )
		).toEqual( { published: true, button: 'Update', needs: '' } );
		expect( sessionPublishing( form(), 'publish' ).needs ).toBe(
			'Needs a date'
		);
	} );
} );

describe( 'sessionFormOf and sessionChangesOf', () => {
	/**
	 * A session as the sessions route gives it in the edit context.
	 */
	const answer = {
		id: 7,
		status: 'draft',
		title: { raw: 'Mill Pond · 11 Dec 2026' },
		title_given: false,
		content: { raw: 'Fog until nine.' },
		featured_media: 0,
		comment_status: 'open',
		local_date: '2026-12-11',
		start_time: '06:00',
		end_time: '',
		utc_offset: '-06:00',
		utc_offset_given: false,
		location_name: 'Mill Pond',
		private_note: 'Parked by the gate.',
	};

	it( 'shows a made title and an offset from the time zone as empty fields', () => {
		expect( sessionFormOf( answer ) ).toEqual(
			form( {
				date: '2026-12-11',
				from: '06:00',
				location: 'Mill Pond',
				story: 'Fog until nine.',
				privateNote: 'Parked by the gate.',
			} )
		);
		expect(
			sessionFormOf( {
				...answer,
				title_given: true,
				title: { raw: 'Steelhead' },
				utc_offset_given: true,
				comment_status: 'closed',
			} )
		).toMatchObject( {
			title: 'Steelhead',
			offset: '-06:00',
			allowComments: false,
		} );
	} );

	it( 'sends only what changed, by the route’s names', () => {
		const loaded = sessionFormOf( answer );

		expect( sessionChangesOf( loaded, loaded ) ).toEqual( {} );
		expect(
			sessionChangesOf( loaded, {
				...loaded,
				title: 'Steelhead',
				to: '11:30',
				offset: '-05:00',
				location: 'Breakwater',
				story: 'Fog until ten.',
				cover: 12,
				privateNote: '',
				allowComments: false,
			} )
		).toEqual( {
			title: 'Steelhead',
			end_time: '11:30',
			utc_offset: '-05:00',
			location_name: 'Breakwater',
			content: 'Fog until ten.',
			featured_media: 12,
			private_note: '',
			comment_status: 'closed',
		} );
		expect(
			sessionChangesOf( loaded, { ...loaded, date: '', from: '' } )
		).toEqual( { local_date: '', start_time: '' } );
	} );
} );

describe( 'the Cover box', () => {
	/**
	 * The photos the route says the session can name, small and wider.
	 */
	const photos = [
		{ id: 11, thumb: 'own-150.jpg', url: 'own-768.jpg' },
		{ id: 12, thumb: 'catch-150.jpg', url: 'catch-768.jpg' },
		{ id: 13, thumb: 'gallery-150.jpg', url: 'gallery-768.jpg' },
	];
	const story =
		'Fog until nine.\n\n<img class="alignnone size-medium wp-image-20" src="elsewhere-300.jpg" alt="">\n\n[gallery ids="13, 11"]\n\n<img src="https://example.com/not-ours.jpg">';
	const catches = [
		{
			id: 3,
			cover: { id: 12, thumb: 'catch-150.jpg', url: 'catch-768.jpg' },
		},
		{ id: 4, cover: null },
		{ id: 5, cover: { id: 11, thumb: 'own-150.jpg', url: 'own-768.jpg' } },
	];

	it( 'reads the photos placed in the story, in order, as creel does', () => {
		expect( storyPhotos( story ) ).toEqual( [ 20, 13, 11 ] );
		expect( storyPhotos( '[gallery ids=\'4,5\' columns="2"]' ) ).toEqual( [
			4, 5,
		] );
		expect( storyPhotos( '[gallery]' ) ).toEqual( [] );
	} );

	it( 'is automatic from the story’s first photo, else from what the route says it falls back to', () => {
		expect( automaticCover( { story, photos, fallback: null } ) ).toEqual( {
			id: 20,
			url: 'elsewhere-300.jpg',
			from: 'story',
		} );
		const fallback = {
			id: 12,
			thumb: 'catch-150.jpg',
			url: 'catch-768.jpg',
			from: 'catch',
		};
		expect(
			automaticCover( { story: 'No photos.', photos, fallback } )
		).toEqual( { id: 12, url: 'catch-768.jpg', from: 'catch' } );
		expect(
			automaticCover( { story: '', photos, fallback: null } )
		).toBeNull();
	} );

	it( 'says where the cover comes from', () => {
		expect( coverLine( 11, null ) ).toBe( 'Cover: picked by you' );
		expect( coverLine( 0, { from: 'story' } ) ).toBe(
			'Cover: automatic, the first photo in the story'
		);
		expect( coverLine( 0, { from: 'catch' } ) ).toBe(
			'Cover: automatic, the cover of its first catch visitors see'
		);
		expect( coverLine( 0, { from: 'video' } ) ).toBe(
			'Cover: automatic, the poster of the first video in the story'
		);
		expect( coverLine( 0, null ) ).toBe(
			'No cover yet. It comes from the story or the catches once they have photos, unless you pick one.'
		);
	} );

	it( 'offers the story’s photos, then the catches’ covers, then the photo picked, each once', () => {
		expect(
			coverStrip( { story, catches, photos, picked: 0 } ).map(
				( photo ) => [ photo.id, photo.thumb ]
			)
		).toEqual( [
			[ 20, 'elsewhere-300.jpg' ],
			[ 13, 'gallery-150.jpg' ],
			[ 11, 'own-150.jpg' ],
			[ 12, 'catch-150.jpg' ],
		] );
		const uploaded = { id: 30, thumb: 'upload-150.jpg', url: 'u.jpg' };
		expect(
			coverStrip( {
				story: '',
				catches,
				photos: [ ...photos, uploaded ],
				picked: 30,
			} ).map( ( photo ) => photo.id )
		).toEqual( [ 12, 11, 30 ] );
	} );

	it( 'leaves out a gallery’s photo it has no picture of', () => {
		expect(
			coverStrip( {
				story: '[gallery ids="99,13"]',
				catches: [],
				photos,
				picked: 0,
			} ).map( ( photo ) => photo.id )
		).toEqual( [ 13 ] );
	} );
} );
