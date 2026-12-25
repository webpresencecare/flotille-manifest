/**
 * Pure client-side visibility predicate for the directory list, shared by
 * view.js and unit tests.
 *
 * @param {Object}   item           `{ title, type, facets: { key: string[] } }`.
 * @param {Object}   filters        Current filter state.
 * @param {string}   filters.query  Free-text query.
 * @param {string[]} filters.types  Selected type slugs (empty = any).
 * @param {Object}   filters.facets `{ key: string[] }` of selected values (lowercased).
 * @return {boolean} Whether the item passes every active filter.
 */
export function isVisible( item, filters ) {
	const { query = '', types = [], facets = {} } = filters || {};

	if ( types.length && ! types.includes( item.type ) ) {
		return false;
	}

	const needle = String( query ).trim().toLowerCase();
	if (
		needle &&
		! String( item.title || '' )
			.toLowerCase()
			.includes( needle )
	) {
		return false;
	}

	for ( const key of Object.keys( facets ) ) {
		const wanted = facets[ key ] || [];
		if ( ! wanted.length ) {
			continue;
		}
		const have = ( item.facets && item.facets[ key ] ) || [];
		if ( ! wanted.some( ( value ) => have.includes( value ) ) ) {
			return false;
		}
	}

	return true;
}
