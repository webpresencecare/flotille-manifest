/**
 * The Pixel Wall tab: its DataForm fields, built from the REST response (the entry fields the logo and link can come
 * from, the pages for the join link, default labels, widest canvas, the store currency).
 */
import { __, sprintf } from '@wordpress/i18n';

const HEX = /^#[0-9a-f]{6}$/i;

/**
 * A whole number field.
 *
 * @param {string} id          Key.
 * @param {string} label       Label.
 * @param {number} min         Smallest value.
 * @param {number} max         Largest value.
 * @param {string} description Help text.
 * @return {Object} Field.
 */
function integer( id, label, min, max, description = '' ) {
	return {
		id,
		type: 'integer',
		label,
		description,
		isValid: {
			custom: ( item ) =>
				item[ id ] < min || item[ id ] > max
					? sprintf(
							/* translators: 1: smallest value, 2: largest value. */
							__( 'From %1$d to %2$d.', 'flotille-manifest' ),
							min,
							max
						)
					: null,
		},
	};
}

/**
 * A colour, as a six-digit hex code.
 *
 * @param {string} id    Key.
 * @param {string} label Label.
 * @return {Object} Field.
 */
function colour( id, label ) {
	return {
		id,
		type: 'text',
		label,
		description: __(
			'A six-digit hex code, for example #e6e6e6.',
			'flotille-manifest'
		),
		isValid: {
			custom: ( item ) =>
				HEX.test( item[ id ] )
					? null
					: __( 'Enter a six-digit hex code.', 'flotille-manifest' ),
		},
	};
}

/**
 * Every field of the tab.
 *
 * @param {Object} response The wall-settings route's answer.
 * @return {Array} Fields.
 */
export function wallFields( response ) {
	const {
		logo = [],
		link = [],
		pages = [],
		labels = {},
		maxWidth = 1000,
		currency = '',
		cart = false,
	} = response;
	const labelHelp = __(
		'Empty: the default text, which follows the site language.',
		'flotille-manifest'
	);
	return [
		integer(
			'canvas_w',
			__( 'Canvas width (px)', 'flotille-manifest' ),
			100,
			maxWidth,
			sprintf(
				/* translators: %d: widest canvas, in pixels. */
				__(
					'Up to %d px, so that one pixel of the wall stays one pixel on a computer screen. Need more room? Make the wall taller instead.',
					'flotille-manifest'
				),
				maxWidth
			)
		),
		integer(
			'canvas_h',
			__( 'Canvas height (px)', 'flotille-manifest' ),
			100,
			5000
		),
		integer( 'snap', __( 'Grid step (px)', 'flotille-manifest' ), 1, 100 ),
		integer(
			'buffer',
			__( 'Spacing around each placement (px)', 'flotille-manifest' ),
			0,
			500
		),
		integer(
			'min_w',
			__( 'Smallest width (px)', 'flotille-manifest' ),
			1,
			maxWidth
		),
		integer(
			'min_h',
			__( 'Smallest height (px)', 'flotille-manifest' ),
			1,
			5000
		),
		{
			id: 'price_per_pixel',
			type: 'number',
			label: currency
				? sprintf(
						/* translators: %s: store currency sign. */
						__( 'Price per pixel (%s)', 'flotille-manifest' ),
						currency
					)
				: __( 'Price per pixel', 'flotille-manifest' ),
			description: cart
				? __(
						'In the store currency (FluentCart). 0: free. An entry that is already a paid sponsor pays this minus the sponsor price (Directory tab); a paid area also makes the entry a sponsor for the period.',
						'flotille-manifest'
					)
				: __(
						'0: free. Without FluentCart, payments are arranged with the member and marked paid on the request.',
						'flotille-manifest'
					),
			isValid: {
				custom: ( item ) =>
					item.price_per_pixel < 0
						? __(
								'The price cannot be negative.',
								'flotille-manifest'
							)
						: null,
			},
		},
		{
			id: 'expiry_mode',
			type: 'text',
			label: __(
				'When a placement passes its end date',
				'flotille-manifest'
			),
			elements: [
				{
					value: 'free',
					label: __( 'Free the area', 'flotille-manifest' ),
				},
				{
					value: 'reserve',
					label: __( 'Keep the area reserved', 'flotille-manifest' ),
				},
			],
		},
		{
			id: 'reserved_label',
			type: 'text',
			label: __( 'Label on reserved areas', 'flotille-manifest' ),
			placeholder: labels.reserved_label,
			description: labelHelp,
		},
		{
			id: 'scheduled_label',
			type: 'text',
			label: __( 'Label on areas not started yet', 'flotille-manifest' ),
			placeholder: labels.scheduled_label,
			description: labelHelp,
		},
		{
			id: 'rel',
			type: 'text',
			label: __( 'rel attribute of sponsor links', 'flotille-manifest' ),
		},
		colour( 'grid_color', __( 'Grid line colour', 'flotille-manifest' ) ),
		colour(
			'reserved_color',
			__( 'Reserved area colour', 'flotille-manifest' )
		),
		{
			id: 'logo_field',
			type: 'text',
			label: __( 'Logo', 'flotille-manifest' ),
			description: __(
				'Taken from the sponsor’s directory entry: its featured image, or one of its picture fields.',
				'flotille-manifest'
			),
			elements: logo,
		},
		{
			id: 'link_field',
			type: 'text',
			label: __( 'Logo links to', 'flotille-manifest' ),
			elements: link,
		},
		{
			id: 'join_page',
			type: 'integer',
			label: __( 'Page to join the directory', 'flotille-manifest' ),
			description: __(
				'Shown to visitors who cannot choose an area yet: the page with the Join the directory block. None: the sign-in page.',
				'flotille-manifest'
			),
			elements: [
				{ value: 0, label: __( 'None', 'flotille-manifest' ) },
				...pages,
			],
		},
	];
}

export const wallForm = {
	layout: { type: 'regular' },
	fields: [
		'canvas_w',
		'canvas_h',
		'snap',
		'buffer',
		'min_w',
		'min_h',
		'price_per_pixel',
		'expiry_mode',
		'reserved_label',
		'scheduled_label',
		'rel',
		'grid_color',
		'reserved_color',
		'logo_field',
		'link_field',
		'join_page',
	],
};
