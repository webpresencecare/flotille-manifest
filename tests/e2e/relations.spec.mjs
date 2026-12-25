/**
 * Relationships of an entry in the editor, on a WordPress multisite: Playwright's baseURL is its main site, logged in
 * as a super admin, and WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the
 * current folder). The tests use its site at the path in SITE (`/manifest`), where the plugin must be active.
 *
 * A relationship with the same label on both ends is one field, which lists links stored in either direction, moves
 * them and saves the order; one with two labels stays two fields. The Related directory entries block has its Steps
 * and Maximum settings, and the page lists the entries two steps away.
 *
 * A type and its entries are made for the run, beside the site's own types (saving a schema without a type deletes its
 * term); the schema is put back and everything made here is deleted at the end.
 */
import { execFileSync } from 'node:child_process';
import { test, expect } from '@playwright/test';

const SITE = '/manifest';
const SCHEMA = 'flotille_manifest_schema';
const SETTINGS = 'flotille_manifest_settings';
const STAMP = Date.now();
const TYPE = `e2e${ STAMP }`;
const NS = '\\Flotille\\Manifest\\Directory\\';
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
const saved = {};
const ids = {};
let pageId = 0;
let terms = '';

const wp = ( ...args ) =>
	execFileSync( 'wp', [ ...args, ...WP_PATH, `--url=${ root }/` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
const tryWp = ( ...args ) => {
	try {
		return wp( ...args );
	} catch {
		return null;
	}
};
const typeTerms = () =>
	wp(
		'term',
		'list',
		'flotille_manifest_type',
		'--fields=term_id,slug,name',
		'--orderby=term_id',
		'--format=json'
	);
const relation = ( key, fromLabel, toLabel ) => ( {
	key,
	from: TYPE,
	to: TYPE,
	from_label: fromLabel,
	to_label: toLabel,
	cardinality: 'many_to_many',
} );
/**
 * The titles of one entry's "Related" list, in order.
 *
 * @param {number} id Entry ID.
 * @return {string[]} Titles.
 */
const listOf = ( id ) =>
	JSON.parse(
		wp(
			'eval',
			`echo wp_json_encode( array_map( 'get_the_title', array_column( ${ NS }Relations::links( 'e2e_related', ${ id }, 'both' ), 'id' ) ) );`
		)
	);

test.beforeAll( () => {
	root = test.info().project.use.baseURL + SITE;
	for ( const name of [ SCHEMA, SETTINGS ] ) {
		// Strict: an error here stops the test, instead of passing for an option that does not exist.
		saved[ name ] = wp(
			'eval',
			`echo wp_json_encode( get_option( '${ name }', null ) );`
		);
	}
	wp(
		'option',
		'update',
		SETTINGS,
		'{"directory":true,"wall":false,"delete_data":false}',
		'--format=json'
	);
	terms = typeTerms();
	const added = JSON.stringify( {
		types: {
			[ TYPE ]: { label: `Things ${ STAMP }`, fields: [] },
		},
		relations: [
			{
				...relation( 'e2e_related', 'Related', 'Related' ),
				edge_fields: [ { key: 'note', label: 'Note', type: 'text' } ],
			},
			relation( 'e2e_owns', 'Owns', 'Owned by' ),
		],
	} );
	wp(
		'eval',
		`$schema = ${ NS }Schema::get(); $added = json_decode( '${ added }', true );` +
			`foreach ( array( 'types', 'relations' ) as $part ) { $schema[ $part ] = array_merge( $schema[ $part ], $added[ $part ] ); }` +
			`${ NS }Schema::save( $schema );`
	);
	for ( const name of [ 'Hub', 'One', 'Two', 'Three' ] ) {
		ids[ name ] = Number(
			wp(
				'post',
				'create',
				'--post_type=flotille_mani_entry',
				'--post_status=publish',
				`--post_title=${ name } ${ STAMP }`,
				'--porcelain'
			)
		);
	}
	wp(
		'eval',
		`foreach ( array( ${ Object.values( ids ).join( ', ' ) } ) as $id ) { wp_set_object_terms( $id, '${ TYPE }', 'flotille_manifest_type' ); }` +
			`${ NS }Relations::set_targets( 'e2e_related', ${ ids.Hub }, array( ${ ids.One } ) );` +
			`${ NS }Relations::set_targets( 'e2e_related', ${ ids.Two }, array( ${ ids.Hub } ) );`
	);
	pageId = Number(
		wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			`--post_title=Related ${ STAMP }`,
			`--post_content=<!-- wp:query {"query":{"postType":"flotille_mani_entry","perPage":1,"search":"One ${ STAMP }","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:flotille-manifest/related {"relationKey":"e2e_related","steps":2} /--><!-- /wp:post-template --></div><!-- /wp:query -->`,
			'--porcelain'
		)
	);
} );

test.afterAll( () => {
	for ( const id of [ ...Object.values( ids ), pageId ] ) {
		if ( id ) {
			tryWp( 'post', 'delete', String( id ), '--force' );
		}
	}
	for ( const name of [ SCHEMA, SETTINGS ] ) {
		if ( ! saved[ name ] ) {
			continue;
		}
		if ( 'null' === saved[ name ] ) {
			tryWp( 'option', 'delete', name );
		} else {
			wp( 'option', 'update', name, saved[ name ], '--format=json' );
		}
	}
	const term = tryWp(
		'term',
		'get',
		'flotille_manifest_type',
		TYPE,
		'--by=slug',
		'--field=term_id'
	);
	if ( term ) {
		tryWp( 'term', 'delete', 'flotille_manifest_type', term );
	}
	expect( typeTerms(), "The site's types are as before." ).toBe( terms );
} );

/**
 * Open a post in the editor with its settings sidebar and without the welcome guide.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {number}                          id   Post ID.
 */
async function openEditor( page, id ) {
	await page.goto( `${ root }/wp-admin/post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )
	);
	await page.evaluate( () => {
		const { dispatch } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'fullscreenMode',
			false
		);
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
	} );
}

test( 'one field for a relationship with one label, two for two labels', async ( {
	page,
} ) => {
	await openEditor( page, ids.Hub );
	const panel = page.getByRole( 'button', { name: 'Relationships' } );
	await expect( panel ).toBeVisible();
	if ( 'true' !== ( await panel.getAttribute( 'aria-expanded' ) ) ) {
		await panel.click();
	}
	const lists = page.locator( '.flotille-manifest-rel__list' );
	// Related, Owns, Owned by.
	await expect( lists ).toHaveCount( 3 );
	const related = lists.first().locator( '> li' );
	await expect( related ).toHaveCount( 2 );
	await expect( related.nth( 0 ) ).toContainText( `One ${ STAMP }` );
	await expect( related.nth( 1 ) ).toContainText( `Two ${ STAMP }` );

	// The link stored on the other entry moves like the others.
	await related.nth( 1 ).getByRole( 'button', { name: 'Move up' } ).click();
	await expect( related.nth( 0 ) ).toContainText( `Two ${ STAMP }` );
	await expect
		.poll( () => listOf( ids.Hub ) )
		.toEqual( [ `Two ${ STAMP }`, `One ${ STAMP }` ] );

	// Links are added once, and removed whichever entry they were made from.
	await page
		.getByPlaceholder( 'Search entries to link…' )
		.first()
		.fill( `Three ${ STAMP }` );
	await page
		.locator( '.flotille-manifest-rel__results' )
		.getByRole( 'button', { name: `Three ${ STAMP }` } )
		.click();
	await expect( related ).toHaveCount( 3 );
	await expect
		.poll( () => listOf( ids.Hub ) )
		.toEqual( [ `Two ${ STAMP }`, `One ${ STAMP }`, `Three ${ STAMP }` ] );
	const remove = related.nth( 0 ).getByRole( 'button', { name: 'Remove' } );
	await expect( remove ).toBeEnabled();
	await remove.click();
	await expect
		.poll( () => listOf( ids.Hub ) )
		.toEqual( [ `One ${ STAMP }`, `Three ${ STAMP }` ] );
	expect( listOf( ids.Two ) ).toEqual( [] );

	// Text typed just before a removal is saved with it, and no delayed save brings the removed link back.
	await related.nth( 0 ).getByLabel( 'Note' ).fill( 'Typed' );
	await related.nth( 1 ).getByRole( 'button', { name: 'Remove' } ).click();
	await page.waitForTimeout( 1500 );
	expect( listOf( ids.Hub ) ).toEqual( [ `One ${ STAMP }` ] );
	expect(
		wp(
			'eval',
			`echo ${ NS }Relations::edge_meta( 'e2e_related', ${ ids.Hub }, ${ ids.One } )['note'] ?? '';`
		)
	).toBe( 'Typed' );
	// A link made meanwhile from another entry is not removed by a save from this page, which does not show it.
	wp(
		'eval',
		`${ NS }Relations::add( 'e2e_related', ${ ids.Two }, ${ ids.Hub } );`
	);
	await related.nth( 0 ).getByLabel( 'Note' ).fill( 'Typed again' );
	await expect
		.poll( () => listOf( ids.Hub ) )
		.toEqual( [ `One ${ STAMP }`, `Two ${ STAMP }` ] );
	await expect( related ).toHaveCount( 2 );
	// The page test needs its link again.
	wp(
		'eval',
		`${ NS }Relations::set_links( 'e2e_related', ${ ids.Hub }, 'both', array( ${ ids.One }, ${ ids.Three } ) );`
	);
} );

test( 'a list that could not be loaded cannot be edited', async ( {
	page,
} ) => {
	await page.route( /relations(%2F|\/)e2e_related/, ( route ) =>
		route.abort()
	);
	await openEditor( page, ids.Hub );
	const panel = page.getByRole( 'button', { name: 'Relationships' } );
	await expect( panel ).toBeVisible();
	if ( 'true' !== ( await panel.getAttribute( 'aria-expanded' ) ) ) {
		await panel.click();
	}
	await expect(
		page
			.locator( '.components-notice' )
			.getByText( 'The linked entries could not be loaded.' )
	).toBeVisible();
	// The two other relationships' fields only.
	await expect(
		page.getByPlaceholder( 'Search entries to link…' )
	).toHaveCount( 2 );
} );

test( 'the block has its steps and maximum, only where they apply', async ( {
	page,
} ) => {
	await openEditor( page, pageId );
	await page.waitForFunction(
		() =>
			window.wp.data
				.select( 'core/block-editor' )
				.getBlocksByName( 'flotille-manifest/related' ).length > 0
	);
	await page.evaluate( () => {
		const { select, dispatch } = window.wp.data;
		const [ id ] = select( 'core/block-editor' ).getBlocksByName(
			'flotille-manifest/related'
		);
		dispatch( 'core/block-editor' ).selectBlock( id );
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
	} );
	const steps = page.getByLabel( 'Steps', { exact: true } );
	const maximum = page.getByRole( 'spinbutton', {
		name: 'Maximum number of entries',
	} );
	await expect( steps ).toHaveValue( '2' );
	await expect( maximum ).toHaveValue( '50' );
	await page.getByLabel( 'Direction' ).selectOption( 'to' );
	await expect( steps ).toHaveCount( 0 );
	await expect( maximum ).toHaveCount( 0 );
	await page.getByLabel( 'Direction' ).selectOption( 'auto' );
	await steps.selectOption( '1' );
	await expect( maximum ).toHaveCount( 0 );
	await steps.selectOption( '3' );
	await expect( maximum ).toBeVisible();
} );

test( 'the page lists the entries two steps away', async ( { page } ) => {
	await page.goto( `${ root }/?page_id=${ pageId }` );
	const titles = page.locator( '.flotille-manifest-related__title' );
	// One is linked to Hub, Hub to Three.
	await expect( titles ).toHaveText( [
		`Hub ${ STAMP }`,
		`Three ${ STAMP }`,
	] );
} );
