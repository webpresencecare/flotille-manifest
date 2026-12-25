/**
 * Flotille Manifest's settings screen and the Directory's admin screens, on a WordPress multisite: Playwright's baseURL
 * is its main site, logged in as a super admin, and WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or
 * where WP-CLI finds it from the current folder). The tests use its site at the path in SITE (`/manifest`), where the
 * plugin must be active.
 *
 * General tab: the parts switched on and off (menus and tabs follow), saved and kept, accessibility (axe, WCAG 2.2 AA).
 * Pixel Wall tab: a DataForm saved through the REST route. Directory tab: the Directory's settings, opened from the
 * Directory tab. One Flotille Manifest menu holds both parts and the settings, in order, the right item highlighted on
 * each screen. Types & Fields opens. Visitors get nothing from the settings routes. The site's settings are put
 * back at the end.
 */
import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SITE = '/manifest';
const SCREEN = `${ SITE }/wp-admin/admin.php?page=flotille-manifest`;
const OPTIONS = [ 'flotille_manifest_settings', 'flotille_manifest_wall' ];
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
const saved = {};

const wp = ( ...args ) =>
	execFileSync( 'wp', [ ...args, ...WP_PATH, `--url=${ root }${ SITE }/` ], {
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

test.beforeAll( () => {
	root = test.info().project.use.baseURL;
	expect(
		tryWp( 'plugin', 'is-active', 'flotille-manifest' ),
		`Activate Flotille Manifest on the ${ SITE } site first.`
	).not.toBeNull();
	for ( const name of OPTIONS ) {
		saved[ name ] = tryWp( 'option', 'get', name, '--format=json' );
	}
	wp(
		'option',
		'update',
		'flotille_manifest_settings',
		'{"directory":true,"wall":false,"delete_data":false}',
		'--format=json'
	);
} );

test.afterAll( () => {
	for ( const name of OPTIONS ) {
		if ( null === saved[ name ] ) {
			tryWp( 'option', 'delete', name );
		} else {
			wp( 'option', 'update', name, saved[ name ], '--format=json' );
		}
	}
} );

async function expectNoAxeViolations( page ) {
	const axe = await new AxeBuilder( { page } )
		.include( '#wpbody-content' )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );
}

test( 'general tab: switching the Pixel Wall on brings its menu and tab', async ( {
	page,
} ) => {
	await page.goto( SCREEN );
	await expect(
		page.getByRole( 'heading', { level: 1, name: 'Flotille Manifest' } )
	).toBeVisible();
	await expect( page.getByRole( 'tab', { name: 'General' } ) ).toBeVisible();
	await expect(
		page.getByRole( 'tab', { name: 'Directory' } )
	).toBeVisible();
	await expect( page.getByRole( 'tab', { name: 'Pixel Wall' } ) ).toHaveCount(
		0
	);
	await expect(
		page.locator( '#adminmenu' ).getByRole( 'link', { name: 'Pixel Wall' } )
	).toHaveCount( 0 );
	await expectNoAxeViolations( page );

	const wall = page.getByRole( 'checkbox', { name: 'Pixel Wall' } );
	const save = page.getByRole( 'button', { name: 'Save changes' } );
	await expect( save ).toBeDisabled();
	await wall.check();
	await save.click();
	await expect(
		page.locator( '.components-notice' ).getByText( 'Settings saved.' )
	).toBeVisible();

	// The screen reloads itself: the parts' menus and tabs changed.
	await expect( page.getByRole( 'tab', { name: 'Pixel Wall' } ) ).toBeVisible(
		{
			timeout: 15000,
		}
	);
	await expect(
		page.locator( '#adminmenu' ).getByRole( 'link', { name: 'Pixel Wall' } )
	).toBeVisible();
	await expect(
		page.getByRole( 'checkbox', { name: 'Pixel Wall' } )
	).toBeChecked();
	expect(
		JSON.parse(
			wp( 'option', 'get', 'flotille_manifest_settings', '--format=json' )
		).wall
	).toBe( true );
} );

test( 'pixel wall tab: settings saved through DataForm', async ( { page } ) => {
	await page.goto( `${ SCREEN }&tab=wall` );
	const height = page.getByLabel( 'Canvas height (px)' );
	await expect( height ).toBeVisible();
	await height.fill( '640' );
	await page.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect(
		page.locator( '.components-notice' ).getByText( 'Settings saved.' )
	).toBeVisible();
	expect(
		JSON.parse(
			wp( 'option', 'get', 'flotille_manifest_wall', '--format=json' )
		).canvas_h
	).toBe( 640 );
	await page.reload();
	await expect( page.getByLabel( 'Canvas height (px)' ) ).toHaveValue(
		'640'
	);
	await expectNoAxeViolations( page );
} );

test( 'one Flotille Manifest menu: both parts and the settings', async ( {
	page,
} ) => {
	const current = page.locator( '#adminmenu li.wp-has-current-submenu' );
	const items = async () =>
		( await current.locator( '.wp-submenu li a' ).allInnerTexts() ).map(
			// Without the counts of Claims & edits and Submissions.
			( text ) => text.replace( /\s*\d+\s*$/, '' ).trim()
		);

	await page.goto(
		`${ SITE }/wp-admin/edit.php?post_type=flotille_mani_entry`
	);
	await expect( current.locator( '.wp-menu-name' ) ).toHaveText(
		'Flotille Manifest'
	);
	// Both parts are on (the first test switched the Pixel Wall on).
	expect( await items() ).toEqual( [
		'Directory entries',
		'Add entry',
		'Featured entries',
		'Types & Fields',
		'Claims & edits',
		'Submissions',
		'Tags',
		'Pixel Wall',
		'Wall placements',
		'Wall requests',
		'Wall categories',
		'Settings',
	] );
	const tops = await page
		.locator( '#adminmenu > li > a .wp-menu-name' )
		.allInnerTexts();
	expect( tops ).not.toContain( 'Directory' );
	expect( tops ).not.toContain( 'Pixel Wall' );

	// Every screen keeps the menu open on its own item.
	for ( const [ address, item ] of [
		[ 'edit.php?post_type=flotille_mani_entry', 'Directory entries' ],
		[
			'edit.php?post_type=flotille_mani_entry&page=flotille-manifest-types-fields',
			'Types & Fields',
		],
		[
			'edit.php?post_type=flotille_mani_entry&page=flotille-manifest-review',
			'Claims & edits',
		],
		[
			'edit-tags.php?taxonomy=flotille_manifest_tag&post_type=flotille_mani_entry',
			'Tags',
		],
		[ 'admin.php?page=flotille-manifest-wall', 'Pixel Wall' ],
		[ 'edit.php?post_type=flotille_mani_spot', 'Wall placements' ],
		[ 'edit.php?post_type=flotille_mani_req', 'Wall requests' ],
		[
			'edit-tags.php?taxonomy=flotille_manifest_wall_cat&post_type=flotille_mani_spot',
			'Wall categories',
		],
		[ 'admin.php?page=flotille-manifest', 'Settings' ],
	] ) {
		await page.goto( `${ SITE }/wp-admin/${ address }` );
		await expect( current.locator( '.wp-menu-name' ), address ).toHaveText(
			'Flotille Manifest'
		);
		await expect(
			current.locator( '.wp-submenu li.current a' ),
			address
		).toHaveText( new RegExp( `^${ item }` ) );
	}

	// A part's tab opens from the address the parts' screens and emails use.
	await page.goto( `${ SCREEN }&tab=directory` );
	await expect(
		page.getByRole( 'tab', { name: 'Directory' } )
	).toHaveAttribute( 'aria-selected', 'true' );
	await expect(
		page.getByText( 'Geocoding', { exact: true } )
	).toBeVisible();

	await page.goto(
		`${ SITE }/wp-admin/edit.php?post_type=flotille_mani_entry&page=flotille-manifest-types-fields`
	);
	await expect(
		page.getByRole( 'heading', { level: 1, name: 'Types & Fields' } )
	).toBeVisible();
} );

test( 'visitors get nothing from the settings routes', async ( {
	browser,
} ) => {
	const context = await browser.newContext( { storageState: undefined } );
	for ( const route of [
		'settings',
		'wall-settings',
		'directory-settings',
	] ) {
		const response = await context.request.get(
			`${ root }${ SITE }/wp-json/flotille-manifest/v1/${ route }`
		);
		expect( response.status(), route ).toBe( 401 );
	}
	await context.close();
} );
