/**
 * Try it: requests sent from the browser as the signed-in user or as a
 * logged-out visitor, writes only after a confirmation that shows the exact
 * request, and links that fill the form without sending it.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

import { openDocs } from './utils';

const TITLE = 'Sent from Try it';

/**
 * Opens an operation on its Try it tab.
 *
 * @param admin  Admin helpers.
 * @param page   Playwright page.
 * @param method Method, in capitals.
 * @param path   OpenAPI path.
 */
async function openTryIt(
	admin: Parameters< typeof openDocs >[ 0 ],
	page: Page,
	method: string,
	path: string
) {
	await openDocs( admin, method, path );
	await page.getByRole( 'tab', { name: 'Try it' } ).click();
}

/**
 * The response's status line.
 *
 * @param page Playwright page.
 */
function status( page: Page ) {
	return page.locator( '.clavis-status' );
}

test.describe( 'Try it', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'sends a read as you, with its pagination and a table', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			path: '/wp/v2/posts',
			method: 'POST',
			data: { title: TITLE, status: 'publish' },
		} );
		await openTryIt( admin, page, 'GET', '/wp/v2/posts' );
		await page.getByRole( 'spinbutton', { name: 'per_page' } ).fill( '1' );
		await page.getByRole( 'button', { name: 'Send GET' } ).click();

		await expect( status( page ) ).toContainText( '200' );
		await expect(
			page.getByText( '1 item in all, on 1 page.' )
		).toBeVisible();

		await page.getByRole( 'tab', { name: 'Table' } ).click();
		await expect(
			page.getByRole( 'cell', { name: TITLE, exact: true } )
		).toBeVisible();
	} );

	test( 'sends a read as a logged-out visitor, without the cookie or nonce', async ( {
		admin,
		page,
	} ) => {
		await openTryIt( admin, page, 'GET', '/wp/v2/settings' );
		await page
			.getByRole( 'radio', { name: 'A logged-out visitor' } )
			.check();
		await page.getByRole( 'button', { name: 'Send GET' } ).click();

		await expect( status( page ) ).toContainText( '401' );
		await expect(
			page
				.locator( '#clavis-admin' )
				.getByText( 'rest_forbidden', { exact: true } )
		).toBeVisible();
	} );

	test( 'asks before every write, showing the exact request', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const posts = () =>
			requestUtils.rest< unknown[] >( {
				path: '/wp/v2/posts',
				params: { status: 'draft', search: TITLE },
			} );
		const body = JSON.stringify( { title: TITLE, status: 'draft' } );

		await openTryIt( admin, page, 'POST', '/wp/v2/posts' );
		await page.getByRole( 'textbox', { name: 'Body' } ).fill( body );
		await page.getByRole( 'button', { name: 'Send POST' } ).click();

		const dialog = page.getByRole( 'dialog', {
			name: 'Send this request?',
		} );

		await expect( dialog ).toContainText(
			/POST http:\/\/127\.0\.0\.1:9402\/(?:wp-json\/|\?rest_route=\/)wp\/v2\/posts[?&]_locale=user/
		);
		await expect( dialog ).toContainText( body );

		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( dialog ).toBeHidden();
		expect( await posts() ).toHaveLength( 0 );

		await page.getByRole( 'button', { name: 'Send POST' } ).click();
		await dialog.getByRole( 'button', { name: 'Send POST' } ).click();

		await expect( status( page ) ).toContainText( '201' );
		expect( await posts() ).toHaveLength( 1 );
	} );

	test( 'fills the form from a link, and never sends it', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const body = JSON.stringify( { title: TITLE, status: 'publish' } );
		const sent: string[] = [];

		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'wp/v2/posts' ) ) {
				sent.push( `${ request.method() } ${ request.url() }` );
			}
		} );

		await admin.visitAdminPage(
			'tools.php',
			new URLSearchParams( {
				page: 'clavis',
				route: '/wp/v2/posts',
				method: 'post',
				try: JSON.stringify( { body } ),
			} ).toString()
		);

		await expect(
			page.getByRole( 'tab', { name: 'Try it' } )
		).toHaveAttribute( 'aria-selected', 'true' );
		await expect(
			page.getByRole( 'textbox', { name: 'Body' } )
		).toHaveValue( body );
		await expect(
			page.getByRole( 'dialog', { name: 'Send this request?' } )
		).toBeHidden();
		expect( sent ).toEqual( [] );
		expect(
			await requestUtils.rest< unknown[] >( {
				path: '/wp/v2/posts',
				params: { search: TITLE },
			} )
		).toHaveLength( 0 );
	} );

	test( 'keeps the slashes of path parameters that may hold them', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const [ theme ] = await requestUtils.rest< { stylesheet: string }[] >( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );
		const id = `${ theme.stylesheet }//index`;

		await openTryIt( admin, page, 'GET', '/wp/v2/templates/{id}' );
		await page.getByRole( 'textbox', { name: 'id (required)' } ).fill( id );

		const request = page.waitForRequest( ( sent ) =>
			sent
				.url()
				.includes( `/wp/v2/templates/${ theme.stylesheet }//index` )
		);

		await page.getByRole( 'button', { name: 'Send GET' } ).click();
		await request;

		await expect( status( page ) ).toContainText( '200' );
	} );
} );
