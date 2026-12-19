/**
 * Tests for the Gauge field's options on a location's edit screen: None first, then the gauge
 * picked, then the gauges near the location's catches, nearest first.
 *
 * License: GPL-2.0-or-later
 */
import { describe, expect, it } from 'vitest';
import { gaugeOptions } from './gauge-options';

const river = { id: 'USGS-99990001', name: 'EXAMPLE RIVER NEAR MILLBROOK' };
const creek = { id: 'USGS-99990002', name: 'EXAMPLE CREEK AT STONY FORD' };
const dam = { id: 'USGS-99990003', name: 'EXAMPLE RIVER BELOW THE OLD DAM' };

describe( 'gaugeOptions', () => {
	it( 'lists the gauges found, nearest first, each by its name and ID, after None', () => {
		expect( gaugeOptions( null, [ river, creek ] ) ).toEqual( [
			{ value: '', label: 'None', name: '' },
			{
				value: 'USGS-99990001',
				label: 'EXAMPLE RIVER NEAR MILLBROOK (USGS-99990001)',
				name: 'EXAMPLE RIVER NEAR MILLBROOK',
			},
			{
				value: 'USGS-99990002',
				label: 'EXAMPLE CREEK AT STONY FORD (USGS-99990002)',
				name: 'EXAMPLE CREEK AT STONY FORD',
			},
		] );
	} );

	it( 'keeps the gauge picked where it was found', () => {
		expect(
			gaugeOptions( creek, [ river, creek ] ).map(
				( { value } ) => value
			)
		).toEqual( [ '', 'USGS-99990001', 'USGS-99990002' ] );
	} );

	it( 'keeps the gauge picked after None when it is no longer found, so it stays picked', () => {
		expect(
			gaugeOptions( dam, [ river, creek ] ).map( ( { value } ) => value )
		).toEqual( [ '', 'USGS-99990003', 'USGS-99990001', 'USGS-99990002' ] );
	} );

	it( 'offers None alone, or with the gauge picked, when none is found', () => {
		expect( gaugeOptions( null, [] ) ).toEqual( [
			{ value: '', label: 'None', name: '' },
		] );
		expect(
			gaugeOptions( river, [] ).map( ( { value } ) => value )
		).toEqual( [ '', 'USGS-99990001' ] );
	} );
} );
