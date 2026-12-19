/**
 * What a card block's preview needs of the settings that go on its card: the card style picked,
 * and the background, text colour, border and padding set on it, which Look::card_attributes()
 * puts on the card in PHP. Its block.json leaves them off its wrapper, in the editor as on the
 * site, so the server, which draws the preview, is given them. Its margin, type and link colour
 * stay on the editor's wrapper.
 *
 * License: GPL-2.0-or-later
 */

/**
 * The settings of a card block that go on its card.
 *
 * @param {Object} attributes The block's settings.
 * @return {Object} Those of them the card takes, to draw the preview with.
 */
export function cardSettings( attributes ) {
	const {
		className,
		backgroundColor,
		textColor,
		borderColor,
		style = {},
	} = attributes;

	return {
		// The card style, of the classes WordPress keeps in className.
		className: className?.match( /(?:^|\s)(is-style-\S+)/ )?.[ 1 ],
		backgroundColor,
		textColor,
		borderColor,
		style: {
			color: style.color,
			border: style.border,
			spacing: { padding: style.spacing?.padding },
		},
	};
}
