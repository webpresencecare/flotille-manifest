/**
 * Joining the directory on a WordPress multisite: Playwright's baseURL is its main site, logged in as a super admin,
 * and WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the current folder).
 * The tests use its site at the path in SITE (`/manifest`), where the plugin must be active with the Directory on.
 *
 * A person with an account but no role on the site signs in, opens a page with the Join block, asks to join with a
 * note; the request is on Directory, Claims & edits; the administrator approves it; the person now sees "Add your
 * entry" and may open the new entry screen. Everything made here is deleted and the Directory settings are put back.
 */
import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SITE = '/manifest';
const STAMP = Date.now();
const LOGIN = `joiner${ STAMP }`;
const PASSWORD = `Pw-${ STAMP }-join`;
const NOTE = `We build boats ${ STAMP }`;
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
let saved = null;
let userId = 0;
let pageId = 0;
let table = '';

const wp = ( url, ...args ) =>
	execFileSync( 'wp', [ ...args, ...WP_PATH, `--url=${ url }` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
const site = ( ...args ) => wp( `${ root }${ SITE }/`, ...args );
const trySite = ( ...args ) => {
	try {
		return site( ...args );
	} catch {
		return null;
	}
};

test.beforeAll( () => {
	root = test.info().project.use.baseURL;
	expect(
		trySite( 'plugin', 'is-active', 'flotille-manifest' ),
		`Activate Flotille Manifest on the ${ SITE } site first.`
	).not.toBeNull();
	saved = trySite(
		'option',
		'get',
		'flotille_manifest_directory',
		'--format=json'
	);
	const settings = saved ? JSON.parse( saved ) : {};
	site(
		'option',
		'update',
		'flotille_manifest_directory',
		JSON.stringify( {
			...settings,
			claim_enabled: true,
			claim_mode: 'manual',
			notify_claimant: false,
			notify_admins_on_claim: false,
		} ),
		'--format=json'
	);
	// An account of the network, without a role on the test site.
	userId = Number(
		wp(
			`${ root }/`,
			'user',
			'create',
			LOGIN,
			`${ LOGIN }@example.org`,
			`--user_pass=${ PASSWORD }`,
			'--role=subscriber',
			'--porcelain'
		)
	);
	pageId = Number(
		site(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			`--post_title=Join ${ STAMP }`,
			'--post_content=<!-- wp:flotille-manifest/join {"headingText":"Join us"} /-->',
			'--porcelain'
		)
	);
	table = site( 'db', 'prefix' ) + 'flotille_manifest_claims';
} );

test.afterAll( () => {
	if ( pageId ) {
		trySite( 'post', 'delete', String( pageId ), '--force' );
	}
	if ( userId ) {
		trySite(
			'db',
			'query',
			`DELETE FROM ${ table } WHERE user_id = ${ userId }`
		);
		try {
			wp(
				`${ root }/`,
				'user',
				'delete',
				String( userId ),
				'--network',
				'--yes'
			);
		} catch {}
	}
	if ( null === saved ) {
		trySite( 'option', 'delete', 'flotille_manifest_directory' );
	} else {
		site(
			'option',
			'update',
			'flotille_manifest_directory',
			saved,
			'--format=json'
		);
	}
} );

/**
 * A browser of the test person, signed in.
 *
 * @param {Object} browser Playwright browser.
 * @return {Promise<Object>} Context and page.
 */
async function signIn( browser ) {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();
	await page.goto( `${ SITE }/wp-login.php` );
	await page.getByLabel( 'Username or Email Address' ).fill( LOGIN );
	await page.getByLabel( 'Password', { exact: true } ).fill( PASSWORD );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await page.waitForURL( /wp-admin|manifest/ );
	return { context, page };
}

test( 'a visitor is asked to sign in', async ( { browser } ) => {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();
	await page.goto( `${ SITE }/?page_id=${ pageId }` );
	const block = page.locator( '.wp-block-flotille-manifest-join' );
	await expect( block ).toHaveClass( /is-state-anon/ );
	await expect(
		block.getByRole( 'link', { name: /Sign in/ } )
	).toBeVisible();
	await context.close();
} );

test( 'a signed-in person asks to join, the administrator approves', async ( {
	browser,
	page: admin,
} ) => {
	const { context, page } = await signIn( browser );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( `${ SITE }/?page_id=${ pageId }` );
	const block = page.locator( '.wp-block-flotille-manifest-join' );
	await expect( block ).toHaveClass( /is-state-can_join/ );
	await expect( block.getByText( 'Join us' ) ).toBeVisible();
	const axe = await new AxeBuilder( { page } )
		.include( '.wp-block-flotille-manifest-join' )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );

	await block.getByLabel( 'A note for the reviewer (optional)' ).fill( NOTE );
	await block.getByRole( 'button', { name: 'Ask to join' } ).click();
	await expect( block.getByRole( 'status' ) ).toHaveText( /sent for review/ );
	await expect(
		block.getByRole( 'button', { name: 'Ask to join' } )
	).toBeHidden();
	expect( errors ).toEqual( [] );

	await page.reload();
	await expect(
		page.locator( '.wp-block-flotille-manifest-join' )
	).toHaveClass( /is-state-pending/ );

	// The administrator (the default signed-in browser).
	await admin.goto(
		`${ SITE }/wp-admin/edit.php?post_type=flotille_mani_entry&page=flotille-manifest-review`
	);
	await expect(
		admin.getByRole( 'heading', { name: 'Requests to join' } )
	).toBeVisible();
	const row = admin.getByRole( 'row' ).filter( { hasText: NOTE } );
	await expect( row ).toContainText( LOGIN );
	await row.getByRole( 'button', { name: 'Approve' } ).click();
	await expect( admin.locator( '.notice-success' ) ).toContainText(
		'Directory Member'
	);

	await page.reload();
	const member = page.locator( '.wp-block-flotille-manifest-join' );
	await expect( member ).toHaveClass( /is-state-member/ );
	await member.getByRole( 'link', { name: 'Add your entry' } ).click();
	await expect( page ).toHaveURL(
		/post-new\.php\?post_type=flotille_mani_entry/
	);

	// A member's admin: the Flotille Manifest menu with only their own items, nothing else.
	await page.goto(
		`${ SITE }/wp-admin/edit.php?post_type=flotille_mani_entry`
	);
	const menu = page.locator( '#adminmenu li.wp-has-current-submenu' );
	await expect( menu.locator( '.wp-menu-name' ) ).toHaveText(
		'Flotille Manifest'
	);
	expect( await menu.locator( '.wp-submenu li a' ).allInnerTexts() ).toEqual(
		[ 'Directory entries', 'Add entry' ]
	);
	expect(
		await page
			.locator( '#adminmenu > li > a .wp-menu-name' )
			.allInnerTexts()
	).toEqual( [ 'Flotille Manifest' ] );
	await context.close();
} );
