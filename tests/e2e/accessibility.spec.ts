/**
 * Accessibility of Clavis's own UI: axe-core (WCAG 2.2 A and AA) on every
 * screen, where serious and critical problems fail the test, and what axe can't
 * see: where focus goes, the headings' order and what screen readers are told.
 */
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

import { openDocs, operationLink, saveSettings } from './utils';

/**
 * Checks the given parts of the screen and fails on serious or critical problems.
 *
 * @param page    Playwright page.
 * @param include Selectors of the parts to check.
 */
async function expectAccessible( page: Page, include: string[] ) {
	let builder = new AxeBuilder( { page } ).withTags( [
		'wcag2a',
		'wcag2aa',
		'wcag21a',
		'wcag21aa',
		'wcag22aa',
	] );

	for ( const selector of include ) {
		builder = builder.include( selector );
	}

	const { violations } = await builder.analyze();

	expect(
		violations
			.filter( ( { impact } ) =>
				[ 'serious', 'critical' ].includes( impact ?? '' )
			)
			.map(
				( { id, help, nodes } ) =>
					`${ id }: ${ help } → ${ nodes
						.map( ( node ) => node.html.slice( 0, 200 ) )
						.join( ', ' ) }`
			)
	).toEqual( [] );
}

/**
 * What screen readers were last told politely.
 *
 * @param page Playwright page.
 */
function announcement( page: Page ) {
	return page.locator( '#a11y-speak-polite' );
}

/**
 * The screen's heading, where focus goes when what had it is gone.
 *
 * @param page Playwright page.
 */
function screenHeading( page: Page ) {
	return page.getByRole( 'heading', { level: 1, name: 'API Docs' } );
}

test.describe( 'Accessibility', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await saveSettings( requestUtils );
	} );

	test( 'the list of operations', async ( { admin, page } ) => {
		await openDocs( admin );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();

		await expectAccessible( page, [ '#clavis-admin' ] );
	} );

	test( 'an operation with a body and responses', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'POST', '/wp/v2/posts' );
		await expect(
			page.getByRole( 'heading', { name: 'Request body' } )
		).toBeVisible();

		await expectAccessible( page, [ '#clavis-admin' ] );
	} );

	test( 'an operation with problems', async ( { admin, page } ) => {
		await openDocs( admin, 'GET', '/clavis-e2e/v1/aliased' );
		await expect(
			page
				.locator( '#clavis-admin' )
				.getByText(
					'Some of this route couldn’t be described exactly:'
				)
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Responses' } )
		).toBeVisible();

		await expectAccessible( page, [ '#clavis-admin' ] );
	} );

	test( 'the settings dialog', async ( { admin, page } ) => {
		await openDocs( admin );
		await page.getByRole( 'button', { name: 'Settings' } ).click();
		await expect(
			page.getByRole( 'checkbox', { name: 'wp/v2' } )
		).toBeVisible();

		await expectAccessible( page, [ '.components-modal__frame' ] );
	} );

	test( 'the export dialog', async ( { admin, page } ) => {
		await openDocs( admin );
		await page
			.getByRole( 'button', { name: 'Export', exact: true } )
			.click();
		await expect(
			page.getByRole( 'dialog', { name: 'Export' } )
		).toBeVisible();

		await expectAccessible( page, [ '.components-modal__frame' ] );
	} );

	test( 'Try it with a response', async ( { admin, page } ) => {
		await openDocs( admin, 'GET', '/wp/v2/types' );
		await page.getByRole( 'tab', { name: 'Try it' } ).click();
		await page.getByRole( 'button', { name: 'Send GET' } ).click();
		await expect( page.locator( '.clavis-status' ) ).toContainText( '200' );

		await expectAccessible( page, [ '#clavis-admin' ] );

		await page.getByRole( 'tab', { name: 'Raw' } ).click();
		await expectAccessible( page, [ '#clavis-admin' ] );
	} );

	test( 'the confirmation before a write', async ( { admin, page } ) => {
		await openDocs( admin, 'POST', '/wp/v2/posts' );
		await page.getByRole( 'tab', { name: 'Try it' } ).click();
		await page.getByRole( 'button', { name: 'Send POST' } ).click();
		await expect(
			page.getByRole( 'dialog', { name: 'Send this request?' } )
		).toBeVisible();

		await expectAccessible( page, [ '.components-modal__frame' ] );
	} );
} );

test.describe( 'Focus, headings and announcements', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await saveSettings( requestUtils );
	} );

	test( 'the export dialog’s field has a name over the list', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Export', exact: true } )
			.click();

		await expect(
			page
				.getByRole( 'dialog', { name: 'Export' } )
				.getByRole( 'combobox', { name: 'Routes' } )
		).toBeVisible();
	} );

	test( 'focus goes to the heading when the operation isn’t on the list’s page', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'GET', '/wp/v2/users' );
		await page.getByRole( 'link', { name: 'All routes' } ).click();

		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/wp/v2/users' )
		).toBeHidden();
		await expect( screenHeading( page ) ).toBeFocused();
	} );

	test( 'focus goes to the heading when a notice goes away', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await page.getByRole( 'button', { name: 'Settings' } ).click();
		await page
			.getByRole( 'dialog', { name: 'Settings' } )
			.getByRole( 'button', { name: 'Save' } )
			.click();
		await page
			.locator( '#clavis-admin .components-notice' )
			.getByRole( 'button', { name: 'Close' } )
			.click();

		await expect( screenHeading( page ) ).toBeFocused();
	} );

	test( 'focus goes to the heading when the docs load again after an error', async ( {
		admin,
		page,
	} ) => {
		const isIndex = ( url: URL ) =>
			decodeURIComponent( url.href ).includes( 'view=index' );

		await page.route( isIndex, ( route ) =>
			route.fulfill( {
				status: 500,
				json: { code: 'broken', message: 'Something broke.' },
			} )
		);
		await openDocs( admin );

		const retry = page.getByRole( 'button', { name: 'Try again' } );

		await expect( retry ).toBeVisible();
		await page.unroute( isIndex );
		await retry.click();

		await expect( screenHeading( page ) ).toBeFocused();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();
	} );

	test( 'headings go down one level at a time', async ( { admin, page } ) => {
		await openDocs( admin, 'GET', '/wp/v2/posts' );
		await expect(
			page.getByRole( 'heading', { level: 3, name: 'Responses' } )
		).toBeVisible();

		const levels = await page
			.locator( '#clavis-admin :is(h1, h2, h3, h4, h5, h6)' )
			.evaluateAll( ( headings ) =>
				headings.map( ( { tagName } ) => Number( tagName[ 1 ] ) )
			);

		expect( levels[ 0 ] ).toBe( 1 );
		levels.slice( 1 ).forEach( ( level, index ) => {
			expect( level ).toBeLessThanOrEqual( levels[ index ] + 1 );
		} );
		await expect(
			page.getByRole( 'heading', { level: 4, name: '200 Success' } )
		).toBeVisible();
	} );

	test( 'an operation’s problems aren’t read out when it opens', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'GET', '/clavis-e2e/v1/aliased' );
		await expect(
			page.getByRole( 'heading', { name: 'Responses' } )
		).toBeVisible();

		await expect( announcement( page ) ).toBeEmpty();
	} );

	test( 'searching the list says how many operations match', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();

		const search = page.getByRole( 'searchbox', { name: 'Search routes' } );

		await search.fill( 'Retrieve embed' );
		await expect( announcement( page ) ).toHaveText( '1 operation found.' );
		await search.fill( 'nothing has this name' );
		await expect( announcement( page ) ).toHaveText(
			'0 operations found.'
		);
	} );

	test( 'Try it says what was copied and how many values match', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'GET', '/wp/v2/types' );
		await page.evaluate( () => {
			window.navigator.clipboard.writeText = async () => {};
		} );
		await page.getByRole( 'tab', { name: 'Try it' } ).click();

		await page.getByRole( 'button', { name: /^Copy a link/ } ).click();
		await expect( announcement( page ) ).toHaveText( 'Link copied' );
		await page.getByRole( 'button', { name: 'Copy as cURL' } ).click();
		await expect( announcement( page ) ).toHaveText( 'cURL copied' );

		await page.getByRole( 'button', { name: 'Send GET' } ).click();
		await expect( announcement( page ) ).toHaveText( 'Response: 200 OK' );

		const matches = page.locator( '.clavis-json [role="status"]' );

		await expect( matches ).toBeAttached();
		await page
			.getByRole( 'searchbox', { name: 'Search the response' } )
			.fill( 'wp_navigation' );
		await expect( matches ).toHaveText( /^\d+ matches$/ );
	} );

	test( 'the confirmation is described by who the request goes as', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'POST', '/wp/v2/posts' );
		await page.getByRole( 'tab', { name: 'Try it' } ).click();
		await page.getByRole( 'button', { name: 'Send POST' } ).click();

		const dialog = page.getByRole( 'dialog', {
			name: 'Send this request?',
		} );

		await expect( dialog ).toHaveAccessibleDescription( /^It goes as you/ );
		await expect(
			dialog.getByRole( 'region', { name: 'The request' } )
		).toBeVisible();
	} );
} );
