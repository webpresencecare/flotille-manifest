/**
 * Maps on a WordPress multisite: Playwright's baseURL is its main site, logged in as a super admin, and WP-CLI reaches
 * it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the current folder). The tests use its
 * site at the path in SITE (`/manifest`), where the plugin must be active.
 *
 * With "Maps: Load after a click" (the default), a visitor's browser asks nothing of the map service (tiles or the
 * OpenStreetMap frame) before the click on "Show the map"; then the map appears, with the keyboard too, and "Remember
 * for this site" shows it at once on the next visit. The entries map keeps its list until then. With "Load at once" the
 * tiles load with the page. Without JavaScript the button is not offered. Accessibility checked with axe.
 *
 * Tiles are answered by the test itself (a tiny picture): nothing leaves the test site. A type, an entry and two pages
 * are made for the run; the schema and the settings are put back and everything made here is deleted at the end.
 */
import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SITE = '/manifest';
const SCHEMA = 'flotille_manifest_schema';
const DIRECTORY = 'flotille_manifest_directory';
const SETTINGS = 'flotille_manifest_settings';
const STAMP = Date.now();
const TYPE = `e2emap${ STAMP }`;
const NS = '\\Flotille\\Manifest\\Directory\\';
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const MAP_HOSTS = /cartocdn\.com|openstreetmap\.org/;
// A 1×1 transparent PNG, for every tile.
const TILE = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
const saved = {};
let entry = 0;
const pages = {};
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
const settings = ( changes ) =>
	wp(
		'eval',
		`${ NS }Settings::save( array_merge( ${ NS }Settings::get(), json_decode( '${ JSON.stringify(
			changes
		) }', true ) ) );`
	);

test.beforeAll( () => {
	root = test.info().project.use.baseURL + SITE;
	for ( const name of [ SCHEMA, DIRECTORY, SETTINGS ] ) {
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
		label: `Places ${ STAMP }`,
		fields: [ { key: 'where', label: 'Where', type: 'address' } ],
	} );
	wp(
		'eval',
		`$schema = ${ NS }Schema::get(); $schema['types']['${ TYPE }'] = json_decode( '${ added }', true ); ${ NS }Schema::save( $schema );`
	);
	entry = Number(
		wp(
			'post',
			'create',
			'--post_type=flotille_mani_entry',
			'--post_status=publish',
			`--post_title=Lake ${ STAMP }`,
			'--porcelain'
		)
	);
	wp(
		'eval',
		`wp_set_object_terms( ${ entry }, '${ TYPE }', 'flotille_manifest_type' );` +
			`update_post_meta( ${ entry }, ${ NS }Schema::meta_key( '${ TYPE }', 'where' ), array( 'formatted' => 'Quai du Mont-Blanc, Geneva', 'country' => 'CH', 'lat' => '46.21', 'lng' => '6.15' ) );`
	);
	pages.entry = Number(
		wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			`--post_title=Map ${ STAMP }`,
			`--post_content=<!-- wp:query {"query":{"postType":"flotille_mani_entry","perPage":1,"search":"Lake ${ STAMP }","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:flotille-manifest/map /--><!-- /wp:post-template --></div><!-- /wp:query -->`,
			'--porcelain'
		)
	);
	pages.list = Number(
		wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			`--post_title=Entries map ${ STAMP }`,
			`--post_content=<!-- wp:flotille-manifest/list-map {"types":["${ TYPE }"]} /-->`,
			'--porcelain'
		)
	);
	// A key makes the maps interactive (tiles from CARTO, answered by the test).
	settings( { carto_api_key: 'e2e-key', map_loading: 'click' } );
} );

test.afterAll( () => {
	for ( const id of [ entry, ...Object.values( pages ) ] ) {
		if ( id ) {
			tryWp( 'post', 'delete', String( id ), '--force' );
		}
	}
	for ( const name of [ SCHEMA, DIRECTORY, SETTINGS ] ) {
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

const scriptErrors = [];

/**
 * A visitor's page (not signed in, nothing remembered), with the map service's requests answered here and counted.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {Object}                             options More context options.
 * @return {Promise<{page: import('@playwright/test').Page, requests: string[], context: import('@playwright/test').BrowserContext}>} Page and the map service's requests.
 */
async function visitor( browser, options = {} ) {
	const context = await browser.newContext( {
		ignoreHTTPSErrors: true,
		storageState: { cookies: [], origins: [] },
		...options,
	} );
	const requests = [];
	await context.route( MAP_HOSTS, ( route ) => {
		requests.push( route.request().url() );
		return route.fulfill( {
			status: 200,
			contentType: 'image/png',
			body: TILE,
		} );
	} );
	context.on( 'weberror', ( error ) =>
		scriptErrors.push( String( error.error() ) )
	);
	const page = await context.newPage();
	page.on( 'console', ( message ) => {
		if ( 'error' === message.type() ) {
			scriptErrors.push( message.text() );
		}
	} );
	return { page, requests, context };
}

test.afterEach( () => {
	expect( scriptErrors.splice( 0 ) ).toEqual( [] );
} );

async function expectNoAxeViolations( page, selector ) {
	const axe = await new AxeBuilder( { page } )
		.include( selector )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );
}

test( 'nothing comes from the map service before the click', async ( {
	browser,
} ) => {
	const { page, requests, context } = await visitor( browser );
	await page.goto( `${ root }/?page_id=${ pages.entry }` );
	const box = page.locator( '.flotille-manifest-map-consent' );
	await expect( box ).toContainText(
		'Showing the map loads its pictures from CARTO.'
	);
	const show = page.getByRole( 'button', { name: 'Show the map' } );
	await expect( show ).toBeVisible();
	await expectNoAxeViolations( page, '.flotille-manifest-map' );
	await page.waitForLoadState( 'networkidle' );
	expect( requests ).toEqual( [] );
	await expect( page.locator( 'iframe' ) ).toHaveCount( 0 );

	// The keyboard shows it: the focus goes to the map.
	await show.focus();
	await page.keyboard.press( 'Enter' );
	const map = page.locator( '.flotille-manifest-map__leaflet' );
	await expect( map ).toBeVisible();
	await expect( map.locator( '.leaflet-tile' ).first() ).toBeAttached();
	await expect( map ).toBeFocused();
	await expect( box ).toBeHidden();
	expect( requests.length ).toBeGreaterThan( 0 );
	expect( requests.every( ( url ) => url.includes( 'cartocdn.com' ) ) ).toBe(
		true
	);
	await expectNoAxeViolations( page, '.flotille-manifest-map' );
	await context.close();
} );

test( '"Remember for this site" shows the maps at once on the next visit', async ( {
	browser,
} ) => {
	const { page, requests, context } = await visitor( browser );
	await page.goto( `${ root }/?page_id=${ pages.entry }` );
	await page
		.getByRole( 'checkbox', { name: 'Remember for this site' } )
		.check();
	await page.getByRole( 'button', { name: 'Show the map' } ).click();
	await expect(
		page.locator( '.flotille-manifest-map__leaflet' )
	).toBeVisible();
	expect(
		await page.evaluate( () => Object.keys( window.localStorage ) )
	).toEqual( [ expect.stringMatching( /^flotille-manifest-maps:/ ) ] );
	expect( ( await context.cookies() ).length ).toBe( 0 );

	requests.splice( 0 );
	await page.reload();
	await expect(
		page.locator( '.flotille-manifest-map__leaflet' )
	).toBeVisible();
	await expect(
		page.locator( '.flotille-manifest-map-consent' )
	).toBeHidden();
	expect( requests.length ).toBeGreaterThan( 0 );
	await context.close();
} );

test( 'the entries map keeps its list until the map is shown', async ( {
	browser,
} ) => {
	const { page, requests, context } = await visitor( browser );
	await page.goto( `${ root }/?page_id=${ pages.list }` );
	const list = page.locator( '.flotille-manifest-list-map__fallback' );
	await expect(
		list.getByRole( 'link', { name: `Lake ${ STAMP }` } )
	).toBeVisible();
	await expectNoAxeViolations( page, '.flotille-manifest-list-map' );
	await page.waitForLoadState( 'networkidle' );
	expect( requests ).toEqual( [] );

	await page.getByRole( 'button', { name: 'Show the map' } ).click();
	await expect(
		page.locator( '.flotille-manifest-list-map__leaflet' )
	).toBeVisible();
	await expect( list ).toHaveCount( 0 );
	expect( requests.length ).toBeGreaterThan( 0 );
	await context.close();
} );

test( 'without JavaScript no button is offered', async ( { browser } ) => {
	const { page, requests, context } = await visitor( browser, {
		javaScriptEnabled: false,
	} );
	await page.goto( `${ root }/?page_id=${ pages.entry }` );
	await expect(
		page.locator( '.flotille-manifest-map-consent' )
	).toBeVisible();
	await expect(
		page.getByRole( 'button', { name: 'Show the map' } )
	).toBeHidden();
	await expect(
		page.getByRole( 'link', { name: 'View larger map' } )
	).toBeVisible();
	expect( requests ).toEqual( [] );
	await context.close();
} );

test( '"Load at once" loads the map with the page', async ( { browser } ) => {
	settings( { map_loading: 'load' } );
	const { page, requests, context } = await visitor( browser );
	await page.goto( `${ root }/?page_id=${ pages.entry }` );
	await expect(
		page.locator( '.flotille-manifest-map__leaflet' )
	).toBeVisible();
	await expect(
		page.locator( '.flotille-manifest-map-consent' )
	).toHaveCount( 0 );
	expect( requests.length ).toBeGreaterThan( 0 );
	await expectNoAxeViolations( page, '.flotille-manifest-map' );
	settings( { map_loading: 'click' } );
	await context.close();
} );
