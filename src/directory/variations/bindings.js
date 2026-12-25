/**
 * The editor side of the `flotille-manifest/field` block-binding source (the server side is `includes/class-bindings.php`).
 *
 * - `getFieldsList`: the directory fields appear in a block's Attributes panel (Paragraph, Heading, Button, Image…), so a
 *   field can be connected by choosing it from a list instead of writing the binding by hand. On an entry (or a Query
 *   Loop item), its type's fields; in a directory template (single entry, archive, type, tag), every type's fields
 *   (keys shared by several types are listed once).
 * - `getValues`: the editor shows the entry's value (or the field's name where there is no entry yet, e.g. in a template).
 * - Read-only: values are edited in the entry's Directory fields panel.
 */

import { registerBlockBindingsSource } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { __, sprintf } from '@wordpress/i18n';

import { metaKey } from '../shared/api';
import { SCHEMA_STORE } from '../shared/schema-store';

const POST_TYPE = 'flotille_mani_entry';
const TAXONOMY = 'flotille_manifest_type';

/**
 * Whether the block sits in one of the directory's own templates in the site editor (`single-flotille_mani_entry`,
 * `archive-flotille_mani_entry`, `taxonomy-flotille_manifest_type…`, `taxonomy-flotille_manifest_tag…`), where the block
 * context names the template, not an entry.
 *
 * @param {Object} context Block context.
 * @return {boolean} In a directory template.
 */
function inDirectoryTemplate( context ) {
	return (
		'wp_template' === context?.postType &&
		/(^|\/)[a-z-]+-flotille_manifest_/.test(
			String( context?.postId || '' )
		)
	);
}

/**
 * The type slug of the entry in context, or '' (template, Query Loop, no entry).
 *
 * @param {(store: Object|string) => Object} select  Data select.
 * @param {Object}                           context Block context.
 * @return {string} Type slug.
 */
function entryType( select, context ) {
	if ( POST_TYPE !== context?.postType || ! context?.postId ) {
		return '';
	}
	const record = select( coreStore ).getEditedEntityRecord(
		'postType',
		POST_TYPE,
		context.postId
	);
	const termId = Array.isArray( record?.[ TAXONOMY ] )
		? record[ TAXONOMY ][ 0 ]
		: 0;
	if ( ! termId ) {
		return '';
	}
	return (
		select( coreStore ).getEntityRecord( 'taxonomy', TAXONOMY, termId )
			?.slug || ''
	);
}

/**
 * The field list for the bindings UI.
 *
 * @param {Object} schema   Schema.
 * @param {string} typeSlug Entry type, or '' for every type.
 * @return {Array<Object>} `{ label, args, type }` items.
 */
function fieldsList( schema, typeSlug ) {
	const types = typeSlug
		? [ [ typeSlug, schema.types?.[ typeSlug ] ] ]
		: Object.entries( schema.types || {} );
	const byArgs = new Map();
	const add = ( args, label, typeLabel ) => {
		const id = JSON.stringify( args );
		const item = byArgs.get( id );
		if ( item ) {
			item.types.push( typeLabel );
			return;
		}
		byArgs.set( id, { args, label, types: [ typeLabel ] } );
	};

	types.forEach( ( [ slug, type ] ) => {
		( type?.fields || [] ).forEach( ( field ) => {
			if ( 'group' === field.type || 'gallery' === field.type ) {
				return;
			}
			add( { key: field.key }, field.label, type?.label || slug );
			if ( 'address' === field.type ) {
				add(
					{ key: field.key, part: 'city' },
					sprintf(
						/* translators: %s: name of an address field. */
						__( '%s › City', 'flotille-manifest' ),
						field.label
					),
					type?.label || slug
				);
				add(
					{ key: field.key, part: 'country' },
					sprintf(
						/* translators: %s: name of an address field. */
						__( '%s › Country', 'flotille-manifest' ),
						field.label
					),
					type?.label || slug
				);
			}
		} );
	} );

	return [ ...byArgs.values() ].map( ( item ) => ( {
		label: typeSlug
			? item.label
			: `${ item.label } (${ item.types.join( ', ' ) })`,
		args: item.args,
		type: 'string',
	} ) );
}

/**
 * A stored value as text, close to the server's `Format::value()`.
 *
 * @param {unknown}                          raw    Stored value.
 * @param {Object}                           field  Schema field.
 * @param {Object}                           args   Binding args.
 * @param {(store: Object|string) => Object} select Data select.
 * @return {string} Text.
 */
function asText( raw, field, args, select ) {
	if ( raw === undefined || raw === null || raw === '' ) {
		return '';
	}
	if ( 'address' === field.type ) {
		return String(
			( args.part ? raw?.[ args.part ] : raw?.formatted ) || ''
		);
	}
	if ( 'boolean' === field.type ) {
		return raw ? __( 'Yes', 'flotille-manifest' ) : '';
	}
	if ( 'media' === field.type ) {
		return Number( raw ) > 0
			? select( coreStore ).getMedia( Number( raw ) )?.source_url || ''
			: '';
	}
	const label = ( value ) =>
		'select' === field.type
			? ( field.options || [] ).find( ( o ) => o.value === value )
					?.label || value
			: value;
	return Array.isArray( raw )
		? raw.map( ( v ) => label( String( v ) ) ).join( ', ' )
		: String( label( String( raw ) ) );
}

registerBlockBindingsSource( {
	name: 'flotille-manifest/field',
	label: __( 'Directory field', 'flotille-manifest' ),
	usesContext: [ 'postId', 'postType' ],
	getFieldsList( { select, context } ) {
		if (
			context?.postType &&
			POST_TYPE !== context.postType &&
			! inDirectoryTemplate( context )
		) {
			return [];
		}
		const schema = select( SCHEMA_STORE ).getSchema();
		if ( ! schema ) {
			return [];
		}
		return fieldsList( schema, entryType( select, context ) );
	},
	getValues( { select, context, bindings } ) {
		const schema = select( SCHEMA_STORE ).getSchema() || { types: {} };
		const typeSlug = entryType( select, context );
		const meta = typeSlug
			? select( coreStore ).getEditedEntityRecord(
					'postType',
					POST_TYPE,
					context.postId
				)?.meta || {}
			: {};
		const values = {};
		Object.entries( bindings ).forEach( ( [ attribute, { args } ] ) => {
			const key = args?.key || '';
			const field = (
				schema.types?.[ typeSlug ]?.fields ||
				Object.values( schema.types || {} ).flatMap(
					( t ) => t.fields || []
				)
			).find( ( f ) => f.key === key );
			if ( ! typeSlug || ! field ) {
				// No entry here (a template, the inserter): show which field is connected.
				values[ attribute ] = field?.label || key;
				return;
			}
			const text = asText(
				meta[ metaKey( typeSlug, key ) ],
				field,
				args,
				select
			);
			values[ attribute ] =
				'' === text
					? args.emptyText || ''
					: `${ args.prefix || '' }${ text }${ args.suffix || '' }`;
		} );
		return values;
	},
	canUserEditValue() {
		return false;
	},
} );
