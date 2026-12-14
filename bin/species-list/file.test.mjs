/**
 * Tests for the species list's file: what's written, one fish per line so a refresh's changes read
 * fish by fish, and reading it back.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { fromFileText, toFileText } from './file.mjs';

const ABOUT = {
	built: '2026-12-13',
	sources: { itis: '2026-11-23', wikidata: '2026-12-13' },
};

const LIST = [
	{
		id: 'wikidata:Q193498',
		scientific: 'Arapaima gigas',
		fame: 50,
		names: { en: [ 'Arapaima', 'Pirarucu' ] },
	},
	{ id: 'itis:650001', scientific: 'Barbus "obscurus"', fame: 0, names: {} },
];

describe( 'the species list file', () => {
	it( 'writes its header, then one fish per line', () => {
		expect( toFileText( LIST, ABOUT ).split( '\n' ) ).toEqual( [
			'{"format":1,"built":"2026-12-13","sources":{"itis":"2026-11-23","wikidata":"2026-12-13"},"columns":["id","scientific","fame","names"],"fish":[',
			'["wikidata:Q193498","Arapaima gigas",50,{"en":["Arapaima","Pirarucu"]}],',
			'["itis:650001","Barbus \\"obscurus\\"",0,{}]',
			']}',
			'',
		] );
	} );

	it( 'reads back what it wrote', () => {
		expect( fromFileText( toFileText( LIST, ABOUT ) ) ).toEqual( {
			about: ABOUT,
			list: LIST,
		} );
	} );

	it( 'writes a list with no fish', () => {
		expect( fromFileText( toFileText( [], ABOUT ) ).list ).toEqual( [] );
	} );
} );
