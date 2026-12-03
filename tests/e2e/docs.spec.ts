/**
 * The docs screen: the list of operations with search and filters, each
 * operation on its own URL, and the settings that leave routes out.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import {
	filterBy,
	openDocs,
	operationHeading,
	operationLink,
	saveSettings,
} from './utils';

test.describe( 'API Docs', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await saveSettings( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await saveSettings( requestUtils );
	} );

	test( 'lists every operation, and searches paths, summaries and field names', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );

		await expect(
			page.getByText( /: \d+ operations in \d+ namespaces\.$/ )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();

		const search = page.getByRole( 'searchbox', { name: 'Search routes' } );

		await search.fill( 'Retrieve embed' );
		await expect(
			operationLink( page, 'GET', '/oembed/1.0/embed' )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeHidden();

		await search.fill( 'excerpt_length' );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts/{id}' )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/oembed/1.0/embed' )
		).toBeHidden();
	} );

	test( 'filters by namespace and by method', async ( { admin, page } ) => {
		await openDocs( admin );
		await filterBy( page, 'Namespace', 'oembed/1.0' );

		await expect(
			operationLink( page, 'GET', '/oembed/1.0/embed' )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeHidden();

		await openDocs( admin );
		await filterBy( page, 'Method', 'DELETE' );

		await expect(
			operationLink( page, 'DELETE', '/wp/v2/posts/{id}' )
		).toBeVisible();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeHidden();
	} );

	test( 'opens each operation on its own URL, with back and forward', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await operationLink( page, 'GET', '/wp/v2/posts/{id}' ).click();

		await expect( page ).toHaveURL(
			/[?&]route=%2Fwp%2Fv2%2Fposts%2F%7Bid%7D&method=get$/
		);
		await expect( page ).toHaveTitle( /^GET \/wp\/v2\/posts\/\{id\} ‹ / );
		await expect(
			operationHeading( page, 'GET', '/wp/v2/posts/{id}' )
		).toBeFocused();
		await expect(
			page.getByRole( 'rowheader', { name: 'excerpt_length' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: '200 Success' } )
		).toHaveAttribute( 'aria-expanded', 'true' );

		await page.goBack();
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts/{id}' )
		).toBeFocused();

		await page.goForward();
		await expect(
			operationHeading( page, 'GET', '/wp/v2/posts/{id}' )
		).toBeVisible();

		await page.getByRole( 'link', { name: 'All routes' } ).click();
		await expect( page ).toHaveURL( /\?page=clavis$/ );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts/{id}' )
		).toBeFocused();
	} );

	test( 'works with the keyboard', async ( { admin, page, browserName } ) => {
		// Safari moves to links with Tab only when Option is held.
		const previous =
			browserName === 'webkit' ? 'Alt+Shift+Tab' : 'Shift+Tab';

		await openDocs( admin );
		await operationLink( page, 'GET', '/wp/v2/posts' ).focus();
		await page.keyboard.press( 'Enter' );

		await expect(
			operationHeading( page, 'GET', '/wp/v2/posts' )
		).toBeFocused();

		await page.keyboard.press( previous );
		await expect(
			page.getByRole( 'link', { name: 'All routes' } )
		).toBeFocused();
		await page.keyboard.press( 'Enter' );

		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeFocused();
	} );

	test( 'shows the request body and responses of an operation a link opens', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'POST', '/wp/v2/posts' );

		await expect(
			operationHeading( page, 'POST', '/wp/v2/posts' )
		).toBeVisible();
		await expect(
			operationHeading( page, 'POST', '/wp/v2/posts' )
		).not.toBeFocused();
		await expect(
			page.getByRole( 'heading', { name: 'Request body' } )
		).toBeVisible();
		await expect(
			page
				.getByRole( 'table', { name: 'Request body' } )
				.getByRole( 'rowheader', { name: 'title', exact: true } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: '201 Created' } )
		).toHaveAttribute( 'aria-expanded', 'true' );
		await expect(
			page.getByRole( 'button', { name: '401 Not signed in' } )
		).toHaveAttribute( 'aria-expanded', 'false' );
	} );

	test( 'says what couldn’t be described exactly', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await page
			.getByRole( 'button', { name: /^1 route isn’t listed/ } )
			.click();

		await expect(
			page.getByRole( 'row', {
				name: /\/clavis-e2e\/v1\/\(\?:first\|second\)/,
			} )
		).toContainText( 'alternatives (a|b)' );

		await openDocs( admin, 'GET', '/clavis-e2e/v1/aliased' );

		await expect(
			page
				.locator( '#clavis-admin' )
				.getByText(
					'Its schema names a type in a way JSON Schema doesn’t'
				)
		).toBeVisible();
		await expect(
			page
				.locator( '#clavis-admin' )
				.getByText( 'Anyone can call this route' )
		).toBeVisible();
	} );

	test( 'says when a link opens an operation the docs don’t have', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'GET', '/clavis-e2e/v1/nothing' );

		await expect(
			page
				.locator( '#clavis-admin' )
				.getByText( 'This operation isn’t in the docs.', {
					exact: false,
				} )
		).toBeVisible();
	} );

	test( 'the settings leave namespaces and paths out', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await page.getByRole( 'button', { name: 'Settings' } ).click();

		const dialog = page.getByRole( 'dialog', { name: 'Settings' } );

		await dialog.getByRole( 'checkbox', { name: 'oembed/1.0' } ).uncheck();
		await dialog
			.getByRole( 'textbox', { name: 'Leave out paths like' } )
			.fill( 'wp/v2/users*' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();

		await expect(
			page.locator( '#clavis-admin' ).getByText( 'Settings saved.' )
		).toBeVisible();
		await expect( dialog ).toBeHidden();

		const search = page.getByRole( 'searchbox', { name: 'Search routes' } );

		await search.fill( '/oembed/' );
		await expect(
			operationLink( page, 'GET', '/oembed/1.0/embed' )
		).toBeHidden();
		await search.fill( '/wp/v2/users' );
		await expect(
			operationLink( page, 'GET', '/wp/v2/users' )
		).toBeHidden();
		await search.fill( '/wp/v2/posts' );
		await expect(
			operationLink( page, 'GET', '/wp/v2/posts' )
		).toBeVisible();

		await page.getByRole( 'button', { name: 'Settings' } ).click();
		await expect(
			dialog.getByRole( 'checkbox', { name: 'oembed/1.0' } )
		).not.toBeChecked();
		await expect(
			dialog.getByRole( 'textbox', { name: 'Leave out paths like' } )
		).toHaveValue( 'wp/v2/users*' );
	} );
} );
