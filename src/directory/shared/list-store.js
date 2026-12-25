/**
 * Shared Interactivity API store for the `flotille-manifest/list` filtering
 * namespace — imported (for its side effect of calling `store()`) by
 * `flotille-manifest/list`'s own `view.js`, and by the standalone
 * `flotille-manifest/filters` and `flotille-manifest/entry-card` blocks, so a
 * design built from the three separate blocks filters exactly like the
 * monolithic `list` block does.
 *
 * `query`/`types`/`facets` live in Interactivity **state** (global to this
 * namespace), not per-element **context** — `list`'s controls and grid sit
 * inside one shared DOM subtree so context would work for it alone, but
 * `filters` and `entry-card` are separate top-level interactive regions
 * (siblings on the page, not nested), and context only flows down a DOM
 * tree. State is the Interactivity API's mechanism for exactly this: one
 * live value every region using the namespace can read and write,
 * regardless of where it sits in the page.
 *
 * Each entry card still carries its own `{ item: {title,type,facets} }` in
 * *context* (inherently per-node data), and a facet's wrapper carries
 * `{ facetKey }` the same way — a type chip carries `{ chipType }`.
 *
 * A facet is a closed toggle button that opens a popover of checkboxes
 * (not a `<select>`: several values can be checked at once, and a
 * hierarchical parent like "Plugin" is its own checkable item rather
 * than a non-interactive `<optgroup>` label). Each
 * checkbox carries its own `{ facetValue }` in *context* (extending the
 * `{ facetKey }` its `.flotille-manifest-list__facet` ancestor already sets),
 * read via `getContext()` in `facetChecked` — same pattern as
 * `chipActive`/`itemHidden`. `toggleFacet` (the click action) still reads
 * `event.target.dataset.facet`/`.value` directly off the real DOM event,
 * which is fine — that's a one-off synchronous read, not a value the
 * reactivity system recomputes later.
 *
 * Why context and not `getElement().ref`: `getElement()` is only reliable while a directive is
 * being processed *for that specific element*; when `state.facets`
 * changes, the reactivity system recomputes `facetChecked` for every
 * OTHER checkbox bound to it too, and in that batched recompute the
 * "current element" isn't the element being bound, so `getElement().ref`
 * comes back `null` — "can't access property 'dataset', e is null" in
 * the console the moment a checkbox was first clicked. `getContext()`
 * doesn't have this problem (it's a tree lookup, not "the element this
 * directive run is currently processing"), which is exactly why
 * `chipActive`/`itemHidden` — reactively recomputed the same way, for
 * many elements, whenever `state` changes — already used it successfully.
 *
 * `openFacet` (which single facet's popover is open, if any) lives in the
 * same shared state as `query`/`types`/`facets` — the same reasoning
 * applies: `filters` and `entry-card` are siblings, not nested, so state,
 * not context, is what a global "close on outside click" listener needs
 * to coordinate against.
 *
 * **Requery on filter change.** The instant `itemHidden`/
 * `isVisible()` filtering above only ever sees whatever entries this page
 * request already rendered (capped by `list`/`list-map`'s own `maxEntries`,
 * or by the paired `core/query` block's own "Items per Page") — real
 * matches beyond that cap were invisible no matter what you typed. Every
 * action below that changes `query`/`types`/`facets` now ALSO schedules a
 * debounced real requery: it updates the URL (`flotille_manifest_search`, `flotille_manifest_types[]`,
 * `flotille_manifest_facets[key][]` — read server-side by
 * `Post_Types::filters_from_request()`/`matching_entry_ids()` and
 * `Blocks::filter_query_loop_vars()`) and calls the Interactivity Router's
 * own `navigate()` — the SAME mechanism core's `core/query` block already
 * uses for its "Enhanced pagination" — which re-fetches that URL and morphs
 * in just the matching `data-wp-router-region` element(s), leaving
 * everything else on the page (including this store's own live JS state)
 * untouched. The existing instant optimistic filtering above is left
 * completely alone — it's still the fast first paint for whatever's already
 * in the DOM; the requery is what makes the RESULT correct once the network
 * round-trip lands.
 *
 * Deliberately the SIMPLE skip rule, not a per-region one: only skip
 * scheduling a requery when there is truly nothing to filter by (empty
 * query, no types, no facet values) — NOT "only if this particular list
 * needs it" (each `list`/`list-map` render does compute and expose its own
 * `requeryNeeded` context flag — total-in-scope vs. its own `maxEntries` —
 * but a shared action fired from a checkbox/input has no single reliable
 * "which region's cap applies" concept once `filters`+`entry-card` are
 * separate sibling regions with no such cap of their own; wiring that
 * through `getContext()` per call-site was judged not worth the fragility
 * for now). The practical cost is one extra, cheap, debounced fetch on a
 * small directory that never needed it — never an incorrect result.
 *
 * A "clear everything" transition is the one case that must NOT be skipped
 * even though the resulting filter state is empty — it has to navigate to
 * strip any filter params a previous, real requery already pushed into the
 * URL, otherwise the page would stay stuck on stale filtered results.
 */

import { store, getContext } from '@wordpress/interactivity';
import { isVisible } from '../../blocks/list/filter';

const REQUERY_DEBOUNCE_MS = 400;
let requeryTimer = null;

/**
 * Parse `flotille_manifest_search`/`flotille_manifest_types[]`/`flotille_manifest_facets[key][]` from the current URL
 * — used once, at module load, so a bookmarked/shared filtered link (or a
 * plain page reload) shows the right thing in the search box/chips/facets,
 * not just in the server-filtered results. Browser back/forward across a
 * router navigation is handled by the Interactivity Router's own session-
 * history state restore, not by re-parsing the URL again here.
 *
 * @return {{query: string, types: string[], facets: Object}} The filters found in the URL.
 */
function readFiltersFromLocation() {
	const params = new URLSearchParams( window.location.search );
	const facets = {};
	for ( const key of params.keys() ) {
		const match = key.match( /^flotille_manifest_facets\[([^\]]+)\]\[\]$/ );
		if ( match ) {
			facets[ match[ 1 ] ] = params.getAll( key );
		}
	}
	return {
		query: params.get( 'flotille_manifest_search' ) || '',
		types: params.getAll( 'flotille_manifest_types[]' ),
		facets,
	};
}

/**
 * The current filter state, serialized back into the same URL param shape
 * `readFiltersFromLocation()` parses — empty values are omitted entirely so
 * an unfiltered requery leaves a clean, plain URL.
 *
 * Always resets pagination to page 1: a filter change makes the underlying
 * result set different, so staying on whatever page the visitor happened to
 * be on would silently show page N of the NEW query instead of restarting
 * it — confusing at best, an out-of-range empty page at worst (e.g. narrow
 * a facet while on page 3 of the wider result set, land on a page 3 that no
 * longer exists). Three pagination shapes need clearing, since which one is
 * live depends on the query the visitor is paging through:
 * - the `/page/N/` path segment (pretty-permalink pagination for an
 *   `inherit:true` query — the archive/taxonomy templates, per
 *   `Post_Types::register_type_url_rules()`'s own `/page/([0-9]+)/` rewrite);
 * - the plain `paged` query var (the non-pretty-permalink fallback for the
 *   same inherited-query case);
 * - `query-<queryId>-page` / bare `query-page` — core's OWN param shape for
 *   a non-inherited `core/query` block's pagination (`$page_key` in
 *   `wp-includes/blocks/query-pagination-numbers.php`), which is what the
 *   composable `filters`/`entry-card`/`core/query` stack actually uses on a
 *   regular page (the "Directory entries" variation is never `inherit`).
 *   Missing this one was a real gap: a facet/type change on such a page
 *   left the stale `query-0-page=3` param in the requery URL untouched.
 *
 * @return {string} The page address with the current filters, back on page 1.
 */
function buildFilteredUrl() {
	const url = new URL( window.location.href );
	const params = url.searchParams;

	[ ...params.keys() ].forEach( ( key ) => {
		if (
			'flotille_manifest_search' === key ||
			key.startsWith( 'flotille_manifest_types' ) ||
			key.startsWith( 'flotille_manifest_facets' ) ||
			'paged' === key ||
			/^query(-.+)?-page$/.test( key )
		) {
			params.delete( key );
		}
	} );
	url.pathname = url.pathname.replace( /\/page\/\d+\/?$/, '/' );

	if ( state.query ) {
		params.set( 'flotille_manifest_search', state.query );
	}
	state.types.forEach( ( type ) =>
		params.append( 'flotille_manifest_types[]', type )
	);
	Object.keys( state.facets ).forEach( ( key ) => {
		( state.facets[ key ] || [] ).forEach( ( value ) => {
			params.append( `flotille_manifest_facets[${ key }][]`, value );
		} );
	} );

	return url.toString();
}

function hasActiveFilters() {
	return (
		'' !== state.query ||
		state.types.length > 0 ||
		Object.values( state.facets ).some( ( values ) => values.length > 0 )
	);
}

/**
 * Dynamically imported — mirrors core's own `core/query` `view.js`, which
 * loads the router module on demand rather than a static dependency, so a
 * page with no active navigation never pays for it.
 *
 * @param {string} url Target URL (same page, new filter query params).
 */
function navigateNow( url ) {
	import( '@wordpress/interactivity-router' ).then( ( { actions } ) => {
		actions.navigate( url );
	} );
}

function scheduleRequery() {
	if ( requeryTimer ) {
		clearTimeout( requeryTimer );
		requeryTimer = null;
	}

	if ( ! hasActiveFilters() ) {
		// Clearing filters must still navigate (immediately, no debounce) to
		// strip any filter params already pushed into the URL by an earlier
		// requery — otherwise the page stays stuck on stale filtered results.
		navigateNow( buildFilteredUrl() );
		return;
	}

	requeryTimer = setTimeout( () => {
		requeryTimer = null;
		navigateNow( buildFilteredUrl() );
	}, REQUERY_DEBOUNCE_MS );
}

export const { state } = store( 'flotille-manifest/list', {
	state: {
		query: '',
		types: [],
		facets: {},
		openFacet: '',
	},
	actions: {
		setQuery: ( event ) => {
			state.query = event.target.value;
			scheduleRequery();
		},
		toggleType: () => {
			const ctx = getContext();
			const index = state.types.indexOf( ctx.chipType );
			if ( index === -1 ) {
				state.types.push( ctx.chipType );
			} else {
				state.types.splice( index, 1 );
			}
			scheduleRequery();
		},
		toggleFacet: ( event ) => {
			const facet = event.target.dataset.facet;
			const value = event.target.value;
			if ( ! state.facets[ facet ] ) {
				state.facets[ facet ] = [];
			}
			const index = state.facets[ facet ].indexOf( value );
			if ( index === -1 ) {
				state.facets[ facet ].push( value );
			} else {
				state.facets[ facet ].splice( index, 1 );
			}
			scheduleRequery();
		},
		toggleFacetPanel: () => {
			const ctx = getContext();
			state.openFacet =
				state.openFacet === ctx.facetKey ? '' : ctx.facetKey;
		},
		closeFacetPanels: ( event ) => {
			// Document-level click (see the `on-document--click` directive
			// on each facet-rendering block's own root) — a click inside
			// any facet's own wrapper (its toggle button, or the open
			// panel's checkboxes) manages its own open/closed state
			// already; this only handles "clicked elsewhere on the page".
			if (
				state.openFacet &&
				! event.target.closest( '.flotille-manifest-list__facet' )
			) {
				state.openFacet = '';
			}
		},
		closeFacetPanelsOnEscape: ( event ) => {
			if ( 'Escape' === event.key && state.openFacet ) {
				state.openFacet = '';
			}
		},
		clearAll: () => {
			state.query = '';
			state.types.splice( 0, state.types.length );
			state.openFacet = '';
			Object.keys( state.facets ).forEach( ( key ) => {
				state.facets[ key ].splice( 0, state.facets[ key ].length );
			} );
			scheduleRequery();
		},
	},
	callbacks: {
		itemHidden: () => {
			const ctx = getContext();
			return ! isVisible( ctx.item, {
				query: state.query,
				types: state.types,
				facets: state.facets,
			} );
		},
		chipActive: () => {
			const ctx = getContext();
			return state.types.includes( ctx.chipType );
		},
		facetChecked: () => {
			const ctx = getContext();
			return ( state.facets[ ctx.facetKey ] || [] ).includes(
				ctx.facetValue
			);
		},
		facetPanelOpen: () => {
			const ctx = getContext();
			return state.openFacet === ctx.facetKey;
		},
		facetCount: () => {
			const ctx = getContext();
			return String( ( state.facets[ ctx.facetKey ] || [] ).length );
		},
		facetCountVisible: () => {
			const ctx = getContext();
			return !! ( state.facets[ ctx.facetKey ] || [] ).length;
		},
		queryValue: () => state.query,
	},
} );

// Runs once, at module load — a fresh page load (bookmarked/shared filtered
// link, or a plain reload) should show the URL's own filter state in the
// controls, not just apply it server-side. Router-driven back/forward
// restores state via its own session-history snapshot, not this.
( function initFromLocation() {
	const initial = readFiltersFromLocation();
	state.query = initial.query;
	state.types.push( ...initial.types );
	Object.keys( initial.facets ).forEach( ( key ) => {
		state.facets[ key ] = initial.facets[ key ];
	} );
} )();
