/**
 * A `core/query` variation so a directory loop is a first-class choice in the
 * inserter — like the WordPress "Posts" query or the GatherPress events query.
 * The loop itself is a normal Query Loop: every card block inside is designed
 * individually.
 */

import { registerBlockVariation } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

const NAME = 'flotille-manifest/query';

registerBlockVariation( 'core/query', {
	name: NAME,
	title: __( 'Directory entries', 'flotille-manifest' ),
	description: __(
		'A query of directory entries. Build each card from blocks, and bind text/image blocks to directory fields.',
		'flotille-manifest'
	),
	icon: 'list-view',
	scope: [ 'inserter' ],
	isActive: [ 'namespace' ],
	attributes: {
		namespace: NAME,
		// Default ON so a paired `flotille-manifest/filters` block works
		// out of the box — this is what makes core actually re-run the
		// query (via its own Interactivity Router "Enhanced pagination")
		// when a filter changes the `flotille_manifest_search`/`flotille_manifest_types`/`flotille_manifest_facets`
		// URL params, instead of silently doing nothing. `queryId` is left
		// unset here on purpose — core's own Query block `edit` assigns a
		// real instance id automatically on insert, the same as any other
		// Query Loop; a variation hardcoding one number would collide the
		// moment more than one is inserted on a page.
		enhancedPagination: true,
		query: {
			perPage: 12,
			pages: 0,
			offset: 0,
			postType: 'flotille_mani_entry',
			order: 'asc',
			orderBy: 'title',
			inherit: false,
		},
	},
	innerBlocks: [
		[
			'core/post-template',
			{ layout: { type: 'grid', columnCount: 3 } },
			[
				[
					// Wraps the card so it responds to a nearby
					// `flotille-manifest/filters` block — without this, a
					// filters block placed next to the query has nothing
					// to actually show/hide.
					'flotille-manifest/entry-card',
					{},
					[
						[
							'core/post-featured-image',
							{ isLink: true, aspectRatio: '4/3' },
						],
						[ 'core/post-title', { isLink: true, level: 3 } ],
						[
							'core/post-terms',
							{ term: 'flotille_manifest_type' },
						],
						[ 'flotille-manifest/fields', { columns: 1 } ],
					],
				],
			],
		],
		[ 'core/query-no-results', {}, [ [ 'core/paragraph' ] ] ],
		[
			'core/query-pagination',
			{},
			[
				[ 'core/query-pagination-previous' ],
				[ 'core/query-pagination-numbers' ],
				[ 'core/query-pagination-next' ],
			],
		],
	],
} );

import '../shared/schema-store';
import './bindings';
import './query-filters';
