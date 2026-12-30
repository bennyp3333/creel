/**
 * Tests for the combobox's list: which options match what's typed, how the arrow keys move
 * through them, what Enter picks, and what a field that takes only an option holds once it's left.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { enterPick, leftHolding, matching, stepped } from './options';

describe( 'matching', () => {
	const listed = [
		{ id: 1, name: 'North Pier' },
		{ id: 2, name: 'Lac Édouard' },
		{ id: 3, name: 'The Reef' },
		{ id: 4, name: 'Pier 9' },
	];
	const names = ( found ) => found.map( ( option ) => option.name );

	it( 'lists every option, in order, when nothing is typed', () => {
		expect( matching( listed, '' ) ).toEqual( listed );
		expect( matching( listed, '   ' ) ).toEqual( listed );
	} );

	it( 'lists those whose name holds what is typed, in the order they came', () => {
		expect( names( matching( listed, 'pier' ) ) ).toEqual( [
			'North Pier',
			'Pier 9',
		] );
		expect( names( matching( listed, 'ree' ) ) ).toEqual( [ 'The Reef' ] );
	} );

	it( 'ignores case, accents and spaces around what is typed', () => {
		expect( names( matching( listed, ' EDOUARD ' ) ) ).toEqual( [
			'Lac Édouard',
		] );
		expect( names( matching( listed, 'lac éd' ) ) ).toEqual( [
			'Lac Édouard',
		] );
	} );

	it( 'lists nothing when no name holds it', () => {
		expect( matching( listed, 'Jetty' ) ).toEqual( [] );
	} );

	it( 'finds an option by the words of its label its name leaves out', () => {
		const craws = [
			{ id: 1, name: 'Craw', label: 'Craw - Color: Green Pumpkin' },
			{ id: 2, name: 'Craw', label: 'Craw - Color: Mudbug' },
			{ id: 3, name: 'Mudbug Crank' },
		];
		const ids = ( found ) => found.map( ( option ) => option.id );

		expect( ids( matching( craws, 'mudbug' ) ) ).toEqual( [ 2, 3 ] );
		expect( ids( matching( craws, 'craw - color: m' ) ) ).toEqual( [ 2 ] );
		expect( ids( matching( craws, 'craw' ) ) ).toEqual( [ 1, 2 ] );
	} );
} );

describe( 'stepped', () => {
	it( 'goes down from none to the first, and on', () => {
		expect( stepped( -1, 3, 'ArrowDown' ) ).toBe( 0 );
		expect( stepped( 0, 3, 'ArrowDown' ) ).toBe( 1 );
	} );

	it( 'goes up from none to the last, and on', () => {
		expect( stepped( -1, 3, 'ArrowUp' ) ).toBe( 2 );
		expect( stepped( 2, 3, 'ArrowUp' ) ).toBe( 1 );
	} );

	it( 'rounds from the last to the first, and back', () => {
		expect( stepped( 2, 3, 'ArrowDown' ) ).toBe( 0 );
		expect( stepped( 0, 3, 'ArrowUp' ) ).toBe( 2 );
	} );

	it( 'chooses none with nothing listed', () => {
		expect( stepped( -1, 0, 'ArrowDown' ) ).toBe( -1 );
		expect( stepped( -1, 0, 'ArrowUp' ) ).toBe( -1 );
	} );
} );

describe( 'enterPick', () => {
	it( 'picks the option chosen with the arrow keys', () => {
		expect(
			enterPick( { expanded: true, active: 2, count: 3, pickTop: false } )
		).toBe( 2 );
		expect(
			enterPick( { expanded: true, active: 1, count: 3, pickTop: true } )
		).toBe( 1 );
	} );

	it( 'leaves Enter alone with none chosen', () => {
		expect(
			enterPick( {
				expanded: true,
				active: -1,
				count: 3,
				pickTop: false,
			} )
		).toBe( -1 );
		expect(
			enterPick( {
				expanded: false,
				active: -1,
				count: 3,
				pickTop: false,
			} )
		).toBe( -1 );
	} );

	it( 'picks the top option with none chosen, where the field asks for that', () => {
		expect(
			enterPick( { expanded: true, active: -1, count: 3, pickTop: true } )
		).toBe( 0 );
		expect(
			enterPick( {
				expanded: false,
				active: -1,
				count: 3,
				pickTop: true,
			} )
		).toBe( 0 );
	} );

	it( 'picks nothing from an empty list', () => {
		expect(
			enterPick( {
				expanded: false,
				active: -1,
				count: 0,
				pickTop: true,
			} )
		).toBe( -1 );
	} );

	it( 'never picks a choice left over from a list now shut', () => {
		expect(
			enterPick( {
				expanded: false,
				active: 1,
				count: 3,
				pickTop: false,
			} )
		).toBe( -1 );
	} );
} );

describe( 'leftHolding', () => {
	const listed = [
		{ id: 4, name: 'Sample Surf Combo' },
		{ id: 7, name: 'Sample Ice Combo' },
	];

	it( 'keeps the option held while its name is left as it was', () => {
		expect( leftHolding( 'Sample Surf Combo', 4, listed ) ).toBe( 4 );
	} );

	it( 'takes nothing once the field is emptied', () => {
		expect( leftHolding( '', 4, listed ) ).toBe( 0 );
		expect( leftHolding( '  ', 4, listed ) ).toBe( 0 );
	} );

	it( 'takes the option whose whole name is typed, whatever the case and accents', () => {
		expect( leftHolding( ' sample ice combo ', 4, listed ) ).toBe( 7 );
		expect( leftHolding( 'Sample Ice Cömbo', 0, listed ) ).toBe( 7 );
	} );

	it( 'keeps the option held for a name that is no option, typed or half typed', () => {
		expect( leftHolding( 'Sample Ice', 4, listed ) ).toBe( 4 );
		expect( leftHolding( 'Spinning combo', 0, listed ) ).toBe( 0 );
	} );

	it( 'keeps the option held over another of the same name', () => {
		const twins = [ ...listed, { id: 9, name: 'Sample Surf Combo' } ];

		expect( leftHolding( 'Sample Surf Combo', 9, twins ) ).toBe( 9 );
		expect( leftHolding( 'Sample Surf Combo', 7, twins ) ).toBe( 4 );
	} );

	describe( 'with options told apart by their labels', () => {
		const craws = [
			{ id: 1, name: 'Craw', label: 'Craw - Color: Green Pumpkin' },
			{ id: 2, name: 'Craw', label: 'Craw - Color: Mudbug' },
			{ id: 3, name: 'Craw', label: 'Craw' },
		];

		it( 'keeps the one held for its label or its bare name', () => {
			expect( leftHolding( 'Craw - Color: Mudbug', 2, craws ) ).toBe( 2 );
			expect( leftHolding( 'craw', 2, craws ) ).toBe( 2 );
			expect( leftHolding( 'Craw - Color: Mud', 2, craws ) ).toBe( 2 );
		} );

		it( 'keeps one not among them, whatever is typed, as it may share the name', () => {
			expect( leftHolding( 'Craw', 9, craws ) ).toBe( 9 );
			expect( leftHolding( 'Craw - Color: Mudbug', 9, craws ) ).toBe( 9 );
			expect( leftHolding( '', 9, craws ) ).toBe( 0 );
		} );

		it( 'takes the one whose whole label is typed', () => {
			expect( leftHolding( 'craw - color: mudbug', 1, craws ) ).toBe( 2 );
			expect( leftHolding( 'Craw - Color: Mudbug', 0, craws ) ).toBe( 2 );
		} );

		it( 'takes the one that is its bare name before one with a note', () => {
			expect( leftHolding( 'Craw', 0, craws ) ).toBe( 3 );
		} );

		it( 'takes the first by a bare name they share when none is held', () => {
			expect( leftHolding( 'Craw', 0, craws.slice( 0, 2 ) ) ).toBe( 1 );
		} );
	} );
} );
