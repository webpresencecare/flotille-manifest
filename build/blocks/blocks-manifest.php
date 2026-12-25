<?php defined( 'ABSPATH' ) || exit;
// This file is generated. Do not modify it manually.
return array(
	'claim' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/claim',
		'version' => '0.1.0',
		'title' => 'Claim this listing',
		'category' => 'flotille-manifest',
		'description' => 'Lets a signed-in member ask to manage this directory entry. Shown only for claimable types.',
		'keywords' => array(
			'directory',
			'claim',
			'owner',
			'manage'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'attributes' => array(
			'claimLabel' => array(
				'type' => 'string',
				'default' => ''
			),
			'headingText' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php',
		'viewScriptModule' => 'file:./view.js'
	),
	'entry-card' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/entry-card',
		'version' => '0.3.0',
		'title' => 'Directory entry card',
		'category' => 'flotille-manifest',
		'description' => 'Wraps one directory entry inside a Query Loop\'s post template so it responds to a flotille-manifest/filters block — build the card itself from whatever blocks you like inside (title, image, a bound field…).',
		'keywords' => array(
			'directory',
			'query',
			'card',
			'template'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	),
	'fields' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/fields',
		'version' => '0.3.0',
		'title' => 'Directory fields',
		'category' => 'flotille-manifest',
		'description' => 'Shows this directory entry\'s fields as a labelled list.',
		'keywords' => array(
			'directory',
			'fields',
			'meta'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'attributes' => array(
			'include' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'exclude' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'hideEmpty' => array(
				'type' => 'boolean',
				'default' => true
			),
			'columns' => array(
				'type' => 'number',
				'default' => 1
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'color' => array(
				'text' => true,
				'background' => true
			),
			'interactivity' => array(
				'clientNavigation' => true
			)
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	),
	'filters' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/filters',
		'version' => '0.3.0',
		'title' => 'Directory filters',
		'category' => 'flotille-manifest',
		'description' => 'Search, type and field-facet controls for a directory Query Loop — place next to a Query block using the "Directory entries" variation (its post-template items need a flotille-manifest/entry-card wrapper to respond to these filters).',
		'keywords' => array(
			'directory',
			'filter',
			'search',
			'facet'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'group' => array(
				'type' => 'string',
				'default' => ''
			),
			'types' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'enableSearch' => array(
				'type' => 'boolean',
				'default' => true
			),
			'enableTypeFilter' => array(
				'type' => 'boolean',
				'default' => true
			),
			'enableFacets' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	),
	'join' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/join',
		'version' => '0.1.0',
		'title' => 'Join the directory',
		'category' => 'flotille-manifest',
		'description' => 'Lets signed-in people ask to join the directory; members get links to add their entry and to their entries.',
		'keywords' => array(
			'directory',
			'join',
			'member',
			'register'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'headingText' => array(
				'type' => 'string',
				'default' => ''
			),
			'joinLabel' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php',
		'viewScriptModule' => 'file:./view.js'
	),
	'list' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/list',
		'version' => '0.3.0',
		'title' => 'Directory list',
		'category' => 'flotille-manifest',
		'description' => 'A filterable grid of directory entries — search, type chips and field facets.',
		'keywords' => array(
			'directory',
			'list',
			'grid',
			'filter'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'group' => array(
				'type' => 'string',
				'default' => ''
			),
			'types' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'columns' => array(
				'type' => 'number',
				'default' => 3
			),
			'maxEntries' => array(
				'type' => 'number',
				'default' => 100
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showType' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showExcerpt' => array(
				'type' => 'boolean',
				'default' => false
			),
			'descriptionField' => array(
				'type' => 'string',
				'default' => ''
			),
			'orderby' => array(
				'type' => 'string',
				'default' => 'title'
			),
			'order' => array(
				'type' => 'string',
				'default' => 'asc'
			),
			'enableSearch' => array(
				'type' => 'boolean',
				'default' => true
			),
			'enableTypeFilter' => array(
				'type' => 'boolean',
				'default' => true
			),
			'enableFacets' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	),
	'list-map' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/list-map',
		'version' => '0.3.0',
		'title' => 'Directory entries map',
		'category' => 'flotille-manifest',
		'description' => 'One map with a pin for every directory entry in scope (all, one type, or a group).',
		'keywords' => array(
			'directory',
			'map',
			'leaflet',
			'multi-pin'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'group' => array(
				'type' => 'string',
				'default' => ''
			),
			'types' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'height' => array(
				'type' => 'number',
				'default' => 420
			),
			'maxEntries' => array(
				'type' => 'number',
				'default' => 200
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	),
	'map' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/map',
		'version' => '0.3.0',
		'title' => 'Directory map',
		'category' => 'flotille-manifest',
		'description' => 'Shows this directory entry\'s address on a map.',
		'keywords' => array(
			'directory',
			'map',
			'address',
			'location'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'attributes' => array(
			'fieldKey' => array(
				'type' => 'string',
				'default' => ''
			),
			'height' => array(
				'type' => 'number',
				'default' => 320
			),
			'zoom' => array(
				'type' => 'number',
				'default' => 15
			),
			'showLink' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js',
		'render' => 'file:./render.php'
	),
	'my-listings' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/my-listings',
		'version' => '0.3.0',
		'title' => 'My directory listings',
		'category' => 'flotille-manifest',
		'description' => 'For a signed-in member: the directory listings they manage, their sponsor status (ask, pay), their Pixel Wall areas, and any claims still awaiting review.',
		'keywords' => array(
			'directory',
			'listings',
			'account',
			'dashboard',
			'claim'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'headingText' => array(
				'type' => 'string',
				'default' => ''
			),
			'headingLevel' => array(
				'type' => 'number',
				'default' => 2
			),
			'showPendingClaims' => array(
				'type' => 'boolean',
				'default' => true
			),
			'emptyText' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php',
		'viewScriptModule' => 'file:./view.js'
	),
	'pixel-wall' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall',
		'version' => '0.1.0',
		'title' => 'Pixel Wall',
		'category' => 'flotille-manifest',
		'description' => 'The sponsor pixel wall: logos, a drag-to-select grid, and the request form.',
		'keywords' => array(
			'pixel',
			'wall',
			'sponsor',
			'grid',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'allowedBlocks' => array(
			'flotille-manifest/pixel-wall-sponsors'
		),
		'supports' => array(
			'html' => false,
			'multiple' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true
			),
			'interactivity' => true
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'viewScriptModule' => 'file:./view.js'
	),
	'pixel-wall-sponsor-categories' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-categories',
		'version' => '0.1.0',
		'title' => 'Sponsor categories',
		'category' => 'flotille-manifest',
		'description' => 'The sponsor’s categories. In a list grouped by category, the group’s own category is left out.',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsor-template'
		),
		'usesContext' => array(
			'postId',
			'postType',
			'flotille-manifest/wallSponsorGroup'
		),
		'attributes' => array(
			'hideGroupCategory' => array(
				'type' => 'boolean',
				'default' => true
			),
			'separator' => array(
				'type' => 'string',
				'default' => ', '
			)
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		)
	),
	'pixel-wall-sponsor-date' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-date',
		'version' => '0.1.0',
		'title' => 'Sponsor date added',
		'category' => 'flotille-manifest',
		'description' => 'When the sponsor went on the wall (the placement’s publish date).',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsor-template'
		),
		'usesContext' => array(
			'postId',
			'postType',
			'flotille-manifest/wallSponsorGroup'
		),
		'attributes' => array(
			'format' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		)
	),
	'pixel-wall-sponsor-group-title' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-group-title',
		'version' => '0.1.0',
		'title' => 'Sponsor group title',
		'category' => 'flotille-manifest',
		'description' => 'The category name above each group. Shown only when the list is grouped by category.',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsors'
		),
		'usesContext' => array(
			'flotille-manifest/wallSponsorGroup'
		),
		'attributes' => array(
			'level' => array(
				'type' => 'number',
				'default' => 3
			),
			'otherLabel' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		)
	),
	'pixel-wall-sponsor-logo' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-logo',
		'version' => '0.1.0',
		'title' => 'Sponsor logo',
		'category' => 'flotille-manifest',
		'description' => 'The sponsor’s logo, on a white box by default (as on the wall).',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsor-template'
		),
		'usesContext' => array(
			'postId',
			'postType',
			'flotille-manifest/wallSponsorGroup'
		),
		'attributes' => array(
			'width' => array(
				'type' => 'number',
				'default' => 64
			),
			'height' => array(
				'type' => 'number',
				'default' => 48
			),
			'isLink' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'background' => true,
				'text' => false
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'__experimentalBorder' => array(
				'radius' => true,
				'color' => true,
				'width' => true,
				'style' => true
			)
		)
	),
	'pixel-wall-sponsor-name' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-name',
		'version' => '0.1.0',
		'title' => 'Sponsor name',
		'category' => 'flotille-manifest',
		'description' => 'The sponsor’s name (the link name, or the placement title), linked to their website.',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsor-template'
		),
		'usesContext' => array(
			'postId',
			'postType',
			'flotille-manifest/wallSponsorGroup'
		),
		'attributes' => array(
			'level' => array(
				'type' => 'number',
				'default' => 0
			),
			'isLink' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		)
	),
	'pixel-wall-sponsor-price' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-price',
		'version' => '0.1.0',
		'title' => 'Sponsor price paid',
		'category' => 'flotille-manifest',
		'description' => 'The price the sponsor paid (Price paid field of the placement). Nothing is shown when it is empty.',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsor-template'
		),
		'usesContext' => array(
			'postId',
			'postType',
			'flotille-manifest/wallSponsorGroup'
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		)
	),
	'pixel-wall-sponsor-template' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsor-template',
		'version' => '0.1.0',
		'title' => 'Sponsor template',
		'category' => 'flotille-manifest',
		'description' => 'Repeats its blocks for each sponsor: design one card, every sponsor gets it.',
		'keywords' => array(
			'sponsor',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'ancestor' => array(
			'flotille-manifest/pixel-wall-sponsors'
		),
		'usesContext' => array(
			'flotille-manifest/wallSponsorGroup'
		),
		'supports' => array(
			'html' => false,
			'reusable' => false,
			'layout' => array(
				'default' => array(
					'type' => 'grid',
					'minimumColumnWidth' => '14rem'
				),
				'allowInheriting' => false
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'blockGap' => array(
					'__experimentalDefault' => '12px'
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			)
		),
		'style' => 'flotille-manifest-wall-sponsors'
	),
	'pixel-wall-sponsors' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/pixel-wall-sponsors',
		'version' => '0.1.0',
		'title' => 'Pixel Wall Sponsor List',
		'category' => 'flotille-manifest',
		'description' => 'The live sponsors of the pixel wall, in the order you choose, optionally grouped by category. Inside the Pixel Wall block it is the wall’s List view.',
		'keywords' => array(
			'pixel',
			'wall',
			'sponsor',
			'list',
			'pixel wall'
		),
		'textdomain' => 'flotille-manifest',
		'attributes' => array(
			'orderBy' => array(
				'type' => 'array',
				'default' => array(
					array(
						'key' => 'name',
						'dir' => 'asc'
					)
				)
			),
			'groupByCategory' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			)
		),
		'style' => 'file:./style-index.css',
		'editorScript' => 'file:./index.js'
	),
	'related' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/related',
		'version' => '0.3.0',
		'title' => 'Related directory entries',
		'category' => 'flotille-manifest',
		'description' => 'Lists the directory entries linked to this entry through one relationship.',
		'keywords' => array(
			'directory',
			'relationship',
			'related'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'attributes' => array(
			'relationKey' => array(
				'type' => 'string',
				'default' => ''
			),
			'direction' => array(
				'type' => 'string',
				'default' => 'auto',
				'enum' => array(
					'auto',
					'to',
					'from'
				)
			),
			'headingText' => array(
				'type' => 'string',
				'default' => ''
			),
			'headingLevel' => array(
				'type' => 'number',
				'default' => 3
			),
			'showImage' => array(
				'type' => 'boolean',
				'default' => true
			),
			'columns' => array(
				'type' => 'number',
				'default' => 3
			),
			'steps' => array(
				'type' => 'integer',
				'default' => 1,
				'enum' => array(
					1,
					2,
					3
				)
			),
			'maxEntries' => array(
				'type' => 'integer',
				'default' => 50,
				'minimum' => 1
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'interactivity' => array(
				'clientNavigation' => true
			)
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	),
	'repeater' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-manifest/repeater',
		'version' => '0.3.0',
		'title' => 'Directory group field',
		'category' => 'flotille-manifest',
		'description' => 'Shows one of this entry\'s group fields (e.g. a discography) as a table or list of rows.',
		'keywords' => array(
			'directory',
			'group',
			'repeater',
			'table',
			'rows'
		),
		'textdomain' => 'flotille-manifest',
		'usesContext' => array(
			'postId',
			'postType'
		),
		'attributes' => array(
			'field' => array(
				'type' => 'string',
				'default' => ''
			),
			'columns' => array(
				'type' => 'array',
				'default' => array(
					
				)
			),
			'layout' => array(
				'type' => 'string',
				'default' => 'table',
				'enum' => array(
					'table',
					'list'
				)
			),
			'showHeader' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showLabels' => array(
				'type' => 'boolean',
				'default' => true
			),
			'headingText' => array(
				'type' => 'string',
				'default' => ''
			),
			'headingLevel' => array(
				'type' => 'number',
				'default' => 3
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide'
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'color' => array(
				'text' => true,
				'background' => true
			),
			'interactivity' => array(
				'clientNavigation' => true
			)
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	)
);
