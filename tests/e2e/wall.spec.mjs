/**
 * The Pixel Wall on a WordPress multisite: Playwright's baseURL is its main site, logged in as a super admin, and
 * WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the current folder). The
 * tests use its site at the path in SITE (`/manifest`), where the plugin must be active; both parts are switched on for
 * the run.
 *
 * Visitors see the logos (a published placement as a logo link, a pending one as a reserved area) and a line to sign
 * in, never the selection. A member with a published directory entry chooses an area by mouse, keyboard or touch, sees
 * its size and price, and sends the request: the area is reserved at once. An area over a logo is refused. An
 * administrator approves the request and marks it paid (no FluentCart): the entry's logo goes live. The List view and
 * its remembered choice; without JavaScript the logos are there; accessibility (axe, WCAG 2.2 AA).
 *
 * A member account, their entry (with a featured image) and a page are made for the run. Every option is put back and
 * everything made here (carrying STAMP) is deleted at the end.
 */
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SITE = '/manifest';
const SETTINGS = 'flotille_manifest_settings';
const WALL = 'flotille_manifest_wall';
const STAMP = Date.now();
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
let pageUrl = '';
let memberId = 0;
let entryId = 0;
const MEMBER = `wallmember${ Date.now() }`;
const PASSWORD = `Wall-${ Date.now() }-pass!`;
const saved = {};
const made = [];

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
const setWall = ( values ) =>
	wp( 'option', 'update', WALL, JSON.stringify( values ), '--format=json' );

const WALL_VALUES = {
	canvas_w: 1000,
	canvas_h: 600,
	snap: 10,
	buffer: 10,
	min_w: 20,
	min_h: 20,
	price_per_pixel: 2,
	logo_field: 'featured',
	link_field: 'entry',
	join_page: 0,
	expiry_mode: 'free',
	reserved_label: '',
	scheduled_label: '',
	rel: 'nofollow sponsored noopener',
	grid_color: '#e6e6e6',
	reserved_color: '#f0c674',
};

function placement( title, status, rect ) {
	const id = wp(
		'post',
		'create',
		'--post_type=flotille_mani_spot',
		`--post_status=${ status }`,
		`--post_title=${ title }`,
		`--meta_input=${ JSON.stringify( {
			_flotille_manifest_wall_x: rect.x,
			_flotille_manifest_wall_y: rect.y,
			_flotille_manifest_wall_w: rect.w,
			_flotille_manifest_wall_h: rect.h,
			_flotille_manifest_wall_url: 'https://example.org/',
		} ) }`,
		'--porcelain'
	);
	made.push( Number( id ) );
	return id;
}

/**
 * A point of the wall (wall pixels) on the screen.
 *
 * @param {import('@playwright/test').Locator} canvas The wall.
 * @param {number}                             x      Wall x.
 * @param {number}                             y      Wall y.
 * @return {Promise<{x: number, y: number}>} Screen point.
 */
async function at( canvas, x, y ) {
	const box = await canvas.boundingBox();
	const scale = box.width / WALL_VALUES.canvas_w;
	return { x: box.x + x * scale, y: box.y + y * scale };
}

test.beforeAll( () => {
	root = test.info().project.use.baseURL + SITE;
	for ( const name of [ SETTINGS, WALL ] ) {
		saved[ name ] = tryWp( 'option', 'get', name, '--format=json' );
	}
	wp(
		'option',
		'update',
		SETTINGS,
		JSON.stringify( { directory: true, wall: true, delete_data: false } ),
		'--format=json'
	);
	setWall( WALL_VALUES );
	memberId = Number(
		wp(
			'user',
			'create',
			MEMBER,
			`${ MEMBER }@example.org`,
			'--role=subscriber',
			`--user_pass=${ PASSWORD }`,
			'--porcelain'
		)
	);
	entryId = Number(
		wp(
			'post',
			'create',
			'--post_type=flotille_mani_entry',
			'--post_status=publish',
			`--post_title=Member entry ${ STAMP }`,
			`--post_author=${ memberId }`,
			'--porcelain'
		)
	);
	made.push( entryId );
	// A small logo made here (a one-pixel PNG), imported, then its temporary file removed.
	const folder = mkdtempSync( join( tmpdir(), 'flotille-manifest-logo-' ) );
	const file = join( folder, 'logo.png' );
	writeFileSync(
		file,
		Buffer.from(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==',
			'base64'
		)
	);
	const logo = wp(
		'media',
		'import',
		file,
		`--post_id=${ entryId }`,
		`--title=Logo ${ STAMP }`,
		'--featured_image',
		'--porcelain'
	);
	rmSync( folder, { recursive: true, force: true } );
	made.push( Number( logo ) );
	placement( `Sponsor ${ STAMP }`, 'publish', {
		x: 100,
		y: 100,
		w: 100,
		h: 50,
	} );
	placement( `Held ${ STAMP }`, 'pending', {
		x: 400,
		y: 300,
		w: 100,
		h: 100,
	} );
	const list =
		'<!-- wp:flotille-manifest/pixel-wall-sponsors --><!-- wp:flotille-manifest/pixel-wall-sponsor-template --><!-- wp:flotille-manifest/pixel-wall-sponsor-name /--><!-- /wp:flotille-manifest/pixel-wall-sponsor-template --><!-- /wp:flotille-manifest/pixel-wall-sponsors -->';
	const pageId = wp(
		'post',
		'create',
		'--post_type=page',
		'--post_status=publish',
		`--post_title=Wall ${ STAMP }`,
		`--post_content=<!-- wp:flotille-manifest/pixel-wall -->${ list }<!-- /wp:flotille-manifest/pixel-wall -->`,
		'--porcelain'
	);
	made.push( Number( pageId ) );
	pageUrl = wp( 'post', 'url', pageId );
} );

test.afterAll( () => {
	const found = wp(
		'post',
		'list',
		'--post_type=flotille_mani_spot,flotille_mani_req,flotille_mani_entry,page,attachment',
		'--post_status=any',
		`--s=${ STAMP }`,
		'--field=ID'
	);
	const ids = found.split( /\s+/ ).filter( Boolean ).map( Number );
	for ( const id of new Set( [ ...made, ...ids ] ) ) {
		tryWp( 'post', 'delete', String( id ), '--force' );
	}
	for ( const name of [ SETTINGS, WALL ] ) {
		if ( null === saved[ name ] ) {
			tryWp( 'option', 'delete', name );
		} else {
			wp( 'option', 'update', name, saved[ name ], '--format=json' );
		}
	}
	if ( memberId ) {
		tryWp( 'user', 'delete', String( memberId ), '--network', '--yes' );
	}
} );

/**
 * The member's browser, signed in.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {Object}                             options More context options.
 * @return {Promise<import('@playwright/test').BrowserContext>} Context.
 */
async function asMember( browser, options = {} ) {
	const context = await visit( browser, options );
	const page = await context.newPage();
	await page.goto( `${ root }/wp-login.php` );
	await page.locator( '#user_login' ).fill( MEMBER );
	await page.locator( '#user_pass' ).fill( PASSWORD );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin|manifest\/?$/ );
	await page.close();
	return context;
}

/**
 * A visitor's browser: not signed in, nothing remembered.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {Object}                             options More context options.
 * @return {Promise<import('@playwright/test').BrowserContext>} Context.
 */
const scriptErrors = [];
const visit = async ( browser, options = {} ) => {
	const context = await browser.newContext( {
		ignoreHTTPSErrors: true,
		// Not the project's saved administrator sign-in.
		storageState: { cookies: [], origins: [] },
		...options,
	} );
	context.on( 'weberror', ( error ) =>
		scriptErrors.push( String( error.error() ) )
	);
	context.on( 'console', ( message ) => {
		if ( 'error' === message.type() ) {
			scriptErrors.push( message.text() );
		}
	} );
	return context;
};

test.afterEach( () => {
	expect( scriptErrors.splice( 0 ) ).toEqual( [] );
} );

test( 'a published placement is a logo link, a pending one a reserved area', async ( {
	browser,
} ) => {
	const visitor = await visit( browser );
	const page = await visitor.newPage();
	await page.goto( pageUrl );
	const tile = page.locator( '.flotille-manifest-wall__tile' );
	await expect( tile ).toHaveCount( 1 );
	await expect( tile ).toHaveAttribute( 'aria-label', `Sponsor ${ STAMP }` );
	await expect( tile ).toHaveAttribute( 'href', 'https://example.org/' );
	await expect( tile ).toHaveAttribute(
		'rel',
		'nofollow sponsored noopener'
	);
	await expect(
		page.locator( '.flotille-manifest-wall__reserved' )
	).toHaveText( 'Reserved' );
	// Visitors never get the selection: a line to sign in instead.
	await expect(
		page.locator( '.flotille-manifest-wall__invite a' )
	).toHaveAttribute( 'href', /wp-login\.php/ );
	await expect( page.locator( '.flotille-manifest-wall__hint' ) ).toHaveCount(
		0
	);
	await expect(
		page.locator( '.flotille-manifest-wall__canvas' )
	).not.toHaveAttribute( 'tabindex', '0' );
	await visitor.close();
} );

test( 'a member drags an area, sees its size and price, and sends the request', async ( {
	browser,
} ) => {
	const member = await asMember( browser );
	const page = await member.newPage();
	await page.goto( pageUrl );
	const canvas = page.locator( '.flotille-manifest-wall__canvas' );
	await expect(
		page.locator( '.flotille-manifest-wall__toolbar' )
	).toBeHidden();

	const from = await at( canvas, 600, 100 );
	const to = await at( canvas, 700, 160 );
	await page.mouse.move( from.x, from.y );
	await page.mouse.down();
	await page.mouse.move( ( from.x + to.x ) / 2, ( from.y + to.y ) / 2 );
	await page.mouse.move( to.x, to.y );
	await page.mouse.up();

	const hint = page.locator( '.flotille-manifest-wall__hint' );
	await expect( hint ).toContainText( ' px' );
	await expect( hint ).toContainText( /Estimated price: \d+/ );
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toBeVisible();
	const send = page.getByRole( 'button', { name: 'Send my request' } );
	await expect( send ).toBeEnabled();

	await send.click();
	await expect( hint ).toContainText( 'Your request was sent' );
	await expect(
		page.locator( '.flotille-manifest-wall__reserved.is-new' )
	).toHaveCount( 1 );
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toBeHidden();

	const requests = wp(
		'post',
		'list',
		'--post_type=flotille_mani_req',
		`--s=${ STAMP }`,
		'--field=ID'
	)
		.split( /\s+/ )
		.filter( Boolean );
	expect( requests ).toHaveLength( 1 );
	made.push( Number( requests[ 0 ] ) );

	// Everyone sees the area reserved now.
	const visitor = await visit( browser );
	const other = await visitor.newPage();
	await other.goto( pageUrl );
	await expect(
		other.locator( '.flotille-manifest-wall__reserved' )
	).toHaveCount( 2 );
	await visitor.close();
	await member.close();
} );

test( "the administrator approves and marks it paid: the entry's logo goes live", async ( {
	page,
	browser,
} ) => {
	const requestId = wp(
		'post',
		'list',
		'--post_type=flotille_mani_req',
		`--s=${ STAMP }`,
		'--field=ID'
	).split( /\s+/ )[ 0 ];
	await page.goto(
		`${ root }/wp-admin/post.php?post=${ requestId }&action=edit`
	);
	await expect(
		page.locator( '#flotille-manifest-wall-request-details' )
	).toContainText( `Member entry ${ STAMP }` );
	await page.getByRole( 'link', { name: 'Approve', exact: true } ).click();
	await expect( page.locator( '.notice-success' ) ).toContainText(
		'Approved'
	);
	await expect(
		page.locator( '#flotille-manifest-wall-request-details' )
	).toContainText( 'Approved, waiting for payment' );
	await page.getByRole( 'link', { name: 'Mark as paid' } ).click();
	await expect( page.locator( '.notice-success' ) ).toContainText(
		'Marked as paid'
	);

	const visitor = await visit( browser );
	const wall = await visitor.newPage();
	await wall.goto( pageUrl );
	const tile = wall.locator(
		`.flotille-manifest-wall__tile[aria-label="Member entry ${ STAMP }"]`
	);
	await expect( tile ).toHaveCount( 1 );
	await expect( tile.locator( 'img' ) ).toHaveAttribute(
		'src',
		/\/logo(-\d+)?\.png$/
	);
	await visitor.close();
} );

test( 'an area over a logo is refused', async ( { browser } ) => {
	const visitor = await asMember( browser );
	const page = await visitor.newPage();
	await page.goto( pageUrl );
	const canvas = page.locator( '.flotille-manifest-wall__canvas' );
	// From an empty point, over the logo at 100,100 (the drag starts beside it).
	const from = await at( canvas, 60, 60 );
	const to = await at( canvas, 160, 130 );
	await page.mouse.move( from.x, from.y );
	await page.mouse.down();
	await page.mouse.move( to.x, to.y, { steps: 4 } );
	await page.mouse.up();
	await expect(
		page.locator( '.flotille-manifest-wall__hint' )
	).toContainText( 'overlaps a taken spot' );
	await expect(
		page.getByRole( 'button', { name: 'Send my request' } )
	).toBeDisabled();
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toHaveClass( /is-invalid/ );
	await visitor.close();
} );

test( 'the keyboard places, moves and resizes a box, and announces it', async ( {
	browser,
} ) => {
	const visitor = await asMember( browser );
	const page = await visitor.newPage();
	await page.goto( pageUrl );
	const canvas = page.locator( '.flotille-manifest-wall__canvas' );
	await canvas.focus();
	await page.keyboard.press( 'Enter' );
	const live = page.locator( '.flotille-manifest-wall__live' );
	// The first free spot of an 80 x 80 box (grid 10): the top left corner.
	await expect( live ).toContainText( '80 × 80 px  ·  0, 0' );
	await page.keyboard.press( 'ArrowDown' );
	await expect( live ).toContainText( '80 × 80 px  ·  0, 10' );
	await page.keyboard.press( 'Shift+ArrowRight' );
	await expect( live ).toContainText( '90 × 80 px  ·  0, 10' );
	await expect(
		page.locator( '.flotille-manifest-wall__hint' )
	).toContainText( '90 × 80 px' );
	await page.keyboard.press( 'Escape' );
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toBeHidden();
	await visitor.close();
} );

test( 'the List view, remembered after a reload', async ( { browser } ) => {
	const visitor = await visit( browser );
	const page = await visitor.newPage();
	await page.goto( pageUrl );
	const tabs = page.locator( '.flotille-manifest-wall__viewtabs' );
	await expect( tabs ).toBeVisible();
	const list = page.getByRole( 'button', { name: 'List', exact: true } );
	await expect( list ).toHaveAttribute( 'aria-pressed', 'false' );
	await list.click();
	await expect( list ).toHaveAttribute( 'aria-pressed', 'true' );
	await expect(
		page.locator( '.flotille-manifest-wall__list' )
	).toBeVisible();
	await expect(
		page.locator( '.flotille-manifest-wall__list' )
	).toContainText( `Sponsor ${ STAMP }` );
	await expect(
		page.locator( '.flotille-manifest-wall__scroll' )
	).toBeHidden();
	await expect( page.locator( '.flotille-manifest-wall__bar' ) ).toBeHidden();

	await page.reload();
	await expect(
		page.getByRole( 'button', { name: 'List', exact: true } )
	).toHaveAttribute( 'aria-pressed', 'true' );
	await expect(
		page.locator( '.flotille-manifest-wall__list' )
	).toBeVisible();

	await page.getByRole( 'button', { name: 'Whole wall' } ).click();
	await expect(
		page.locator( '.flotille-manifest-wall__scroll' )
	).toBeVisible();
	await expect(
		page.locator( '.flotille-manifest-wall__list' )
	).toBeHidden();
	await visitor.close();
} );

test( 'on a phone: a tap places a box, a tap on a logo shows its card', async ( {
	browser,
} ) => {
	const phone = await asMember( browser, {
		viewport: { width: 390, height: 800 },
		hasTouch: true,
		isMobile: true,
	} );
	const page = await phone.newPage();
	await page.goto( pageUrl );
	// Narrower than the wall: "Actual size" is offered.
	await expect(
		page.getByRole( 'button', { name: 'Actual size' } )
	).toBeVisible();
	const canvas = page.locator( '.flotille-manifest-wall__canvas' );

	const empty = await at( canvas, 700, 400 );
	await page.touchscreen.tap( empty.x, empty.y );
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toBeVisible();
	await expect(
		page.locator( '.flotille-manifest-wall__hint' )
	).toContainText( '80 × 80 px' );
	await page.getByRole( 'button', { name: 'Cancel' } ).tap();
	await expect(
		page.locator( '.flotille-manifest-wall__marquee' )
	).toBeHidden();

	const logo = await at( canvas, 150, 125 );
	await page.touchscreen.tap( logo.x, logo.y );
	const card = page.locator( '.flotille-manifest-wall__card' );
	await expect( card ).toBeVisible();
	await expect( card ).toContainText( `Sponsor ${ STAMP }` );
	await expect(
		card.getByRole( 'link', { name: 'Visit website' } )
	).toHaveAttribute( 'href', 'https://example.org/' );
	// The tap showed the card instead of leaving the page.
	expect( page.url() ).toBe( pageUrl );
	await card.getByRole( 'button', { name: 'Close' } ).tap();
	await expect( card ).toBeHidden();
	await phone.close();
} );

test( 'accessibility of the wall page (axe, WCAG 2.2 AA), with a chosen area', async ( {
	browser,
} ) => {
	const visitor = await asMember( browser );
	const page = await visitor.newPage();
	await page.goto( pageUrl );
	await page.locator( '.flotille-manifest-wall__canvas' ).focus();
	await page.keyboard.press( 'Enter' );
	await expect(
		page.locator( '.flotille-manifest-wall__toolbar' )
	).toBeVisible();
	const results = await new AxeBuilder( { page } )
		.include( '.flotille-manifest-wall' )
		.withTags( WCAG )
		.analyze();
	expect( results.violations ).toEqual( [] );
	await visitor.close();
} );

test( 'without JavaScript the logos are there', async ( { browser } ) => {
	const noScript = await visit( browser, { javaScriptEnabled: false } );
	const plain = await noScript.newPage();
	await plain.goto( pageUrl );
	await expect(
		plain.locator( '.flotille-manifest-wall__tile' ).first()
	).toBeVisible();
	await expect(
		plain.locator( '.flotille-manifest-wall__viewtabs' )
	).toBeHidden();
	await expect(
		plain.locator( '.flotille-manifest-wall__toolbar' )
	).toHaveCount( 0 );
	await expect(
		plain.locator( '.flotille-manifest-wall__card' )
	).toBeHidden();
	await noScript.close();
} );
