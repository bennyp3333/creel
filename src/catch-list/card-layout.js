/**
 * How a Catch list's or Session list's cards are laid out, set in its sidebar: their shape, and
 * up to how many columns.
 *
 * License: GPL-2.0-or-later
 */
import { __ } from '@wordpress/i18n';
import { RangeControl, SelectControl } from '@wordpress/components';

/**
 * The Card shape setting.
 *
 * @param {Object}                  props          Its settings.
 * @param {string}                  props.value    The shape set, such as 3:4.
 * @param {(shape: string) => void} props.onChange Sets another.
 * @return {Element} The setting.
 */
export function CardShape( { value, onChange } ) {
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Card shape', 'creel' ) }
			help={ __(
				'Each cover is cropped from the centre to fit.',
				'creel'
			) }
			value={ value }
			options={ [
				{ value: '3:4', label: __( 'Portrait, 3:4', 'creel' ) },
				{ value: '1:1', label: __( 'Square, 1:1', 'creel' ) },
				{ value: '9:16', label: __( 'Tall, 9:16', 'creel' ) },
				{ value: '4:3', label: __( 'Landscape, 4:3', 'creel' ) },
			] }
			onChange={ onChange }
		/>
	);
}

/**
 * The Columns setting: from 2 to 6, 4 when cleared.
 *
 * @param {Object}                    props          Its settings.
 * @param {number}                    props.value    The columns set.
 * @param {(columns: number) => void} props.onChange Sets another number.
 * @return {Element} The setting.
 */
export function Columns( { value, onChange } ) {
	return (
		<RangeControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Columns', 'creel' ) }
			help={ __(
				'Where there’s no room for them, the cards step down to fewer, two at the least.',
				'creel'
			) }
			value={ value }
			min={ 2 }
			max={ 6 }
			onChange={ ( picked ) => onChange( picked || 4 ) }
		/>
	);
}
