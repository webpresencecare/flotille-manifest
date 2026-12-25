/**
 * Shared helpers for reading and writing the directory schema over REST.
 */

import apiFetch from '@wordpress/api-fetch';

export const SCHEMA_PATH = '/flotille-manifest/v1/schema';

export const EMPTY_SCHEMA = { version: 1, types: {}, relations: [] };

/**
 * Fetch the normalised schema plus editor vocabularies.
 *
 * @return {Promise<{schema: Object, fieldTypes: string[], cardinalities: string[], countries: string[]}>} Result.
 */
export function fetchSchema() {
	return apiFetch( { path: SCHEMA_PATH } ).then( ( result ) => ( {
		schema: result.schema || EMPTY_SCHEMA,
		fieldTypes: result.fieldTypes || [],
		cardinalities: result.cardinalities || [],
		countries: result.countries || [],
	} ) );
}

/**
 * Whether a relationship is symmetric: one list of links on both ends. Must
 * match `Schema::is_symmetric()` in PHP.
 *
 * @param {Object} relation Relationship definition.
 * @return {boolean} Whether it is.
 */
export function isSymmetric( relation ) {
	return (
		relation.from === relation.to &&
		( relation.from_label || '' ) === ( relation.to_label || '' ) &&
		relation.cardinality !== 'one_to_many'
	);
}

/**
 * Persist an entire schema payload.
 *
 * @param {Object} schema Schema to store.
 * @return {Promise<Object>} The stored, normalised schema.
 */
export function saveSchema( schema ) {
	return apiFetch( {
		path: SCHEMA_PATH,
		method: 'POST',
		data: schema,
	} ).then( ( result ) => result.schema || EMPTY_SCHEMA );
}

/**
 * The post-meta key a type's field is stored under. Must match
 * `Schema::meta_key()` in PHP.
 *
 * @param {string} typeSlug Type slug.
 * @param {string} fieldKey Field key.
 * @return {string} Meta key.
 */
export function metaKey( typeSlug, fieldKey ) {
	return `flotille_manifest_${ typeSlug }_${ fieldKey }`;
}
