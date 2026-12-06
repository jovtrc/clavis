/**
 * Exports: the OpenAPI document and a Postman collection, whole or for one
 * namespace, and Try it requests as cURL. None of them holds the nonce, a
 * cookie or a password.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

import { openDocs } from './utils';

/**
 * Keeps each file the page offers for download, to read it back.
 *
 * @param page Playwright page.
 */
async function keepDownloads( page: Page ) {
	await page.evaluate( () => {
		const files: Blob[] = [];
		const create = window.URL.createObjectURL;

		( window as unknown as { files: Blob[] } ).files = files;
		window.URL.createObjectURL = ( blob: Blob ) => {
			files.push( blob );
			return create( blob );
		};
	} );
}

/**
 * Downloads one export from the Export dialog.
 *
 * @param page      Playwright page.
 * @param button    The button's name.
 * @param namespace Namespace to pick, or nothing for every route.
 */
async function download( page: Page, button: string, namespace?: string ) {
	await page.getByRole( 'button', { name: 'Export', exact: true } ).click();

	const dialog = page.getByRole( 'dialog', { name: 'Export' } );

	await dialog
		.getByRole( 'combobox', { name: 'Routes' } )
		.selectOption( namespace ?? '' );

	const [ file ] = await Promise.all( [
		page.waitForEvent( 'download' ),
		dialog.getByRole( 'button', { name: button } ).click(),
	] );
	const text = await page.evaluate( () =>
		( window as unknown as { files: Blob[] } ).files.at( -1 )!.text()
	);

	await dialog.getByRole( 'button', { name: 'Close' } ).click();

	return { name: file.suggestedFilename(), text, json: JSON.parse( text ) };
}

/**
 * The REST nonce the page holds, to check it never leaves in an export.
 *
 * @param page Playwright page.
 */
function nonceOf( page: Page ): Promise< string > {
	return page.evaluate(
		() =>
			(
				window as unknown as {
					wp: { apiFetch: { nonceMiddleware: { nonce: string } } };
				}
			 ).wp.apiFetch.nonceMiddleware.nonce
	);
}

test.describe( 'Exports', () => {
	test( 'downloads the OpenAPI document, whole or of one namespace', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await keepDownloads( page );

		const one = await download(
			page,
			'Download OpenAPI JSON',
			'oembed/1.0'
		);

		expect( one.name ).toMatch( /-oembed-1-0-openapi\.json$/ );
		expect( one.json.openapi ).toBe( '3.1.0' );
		expect( Object.keys( one.json.paths ).length ).toBeGreaterThan( 0 );
		for ( const path of Object.keys( one.json.paths ) ) {
			expect( path ).toMatch( /^\/oembed\/1\.0/ );
		}

		const whole = await download( page, 'Download OpenAPI JSON' );

		expect( Object.keys( whole.json.paths ) ).toContain( '/wp/v2/posts' );
		expect( whole.text ).not.toContain( await nonceOf( page ) );
	} );

	test( 'downloads a Postman collection with placeholders for credentials', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin );
		await keepDownloads( page );

		const { name, text, json } = await download(
			page,
			'Download Postman collection'
		);
		const variables = Object.fromEntries(
			json.variable.map( ( item: { key: string; value: string } ) => [
				item.key,
				item.value,
			] )
		);
		const folder = json.item.find(
			( item: { name: string } ) => item.name === 'wp/v2'
		);
		const request = folder.item.find(
			( item: { name: string } ) => item.name === 'Retrieve post'
		).request;

		expect( name ).toMatch( /-postman_collection\.json$/ );
		expect( json.info.schema ).toBe(
			'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
		);
		expect( variables ).toMatchObject( {
			baseUrl: expect.stringMatching( /^http:\/\/127\.0\.0\.1:9402\// ),
			username: '',
			applicationPassword: '',
		} );
		expect( json.auth.basic ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( { value: '{{username}}' } ),
				expect.objectContaining( { value: '{{applicationPassword}}' } ),
			] )
		);
		expect( request.method ).toBe( 'GET' );
		expect( request.url.raw ).toBe( '{{baseUrl}}/wp/v2/posts/:id' );
		expect( request.url.variable[ 0 ].key ).toBe( 'id' );
		expect( text ).not.toContain( await nonceOf( page ) );
		expect( text ).not.toContain( 'wordpress_logged_in' );
	} );

	test( 'copies a Try it request as cURL, with placeholders for credentials', async ( {
		admin,
		page,
	} ) => {
		await openDocs( admin, 'DELETE', '/wp/v2/posts/{id}' );
		await page.evaluate( () => {
			window.navigator.clipboard.writeText = async ( text: string ) => {
				( window as unknown as { copied: string } ).copied = text;
			};
		} );
		await page.getByRole( 'tab', { name: 'Try it' } ).click();
		await page
			.getByRole( 'spinbutton', { name: 'id (required)' } )
			.fill( '5' );
		await page
			.getByRole( 'combobox', { name: 'force' } )
			.selectOption( 'true' );
		await page.getByRole( 'button', { name: 'Copy as cURL' } ).click();

		await expect(
			page.getByRole( 'button', { name: 'cURL copied' } )
		).toBeVisible();

		const copied = await page.evaluate(
			() => ( window as unknown as { copied: string } ).copied
		);

		expect( copied ).toMatch( /^curl \\\n {2}-X DELETE \\\n/ );
		expect( copied ).toMatch(
			/'http:\/\/127\.0\.0\.1:9402\/(?:wp-json\/|\?rest_route=\/)wp\/v2\/posts\/5[?&]force=true'/
		);
		expect( copied ).toContain( "-u 'USERNAME:APPLICATION_PASSWORD'" );
		expect( copied ).not.toContain( '_locale' );
		expect( copied ).not.toContain( await nonceOf( page ) );

		await page
			.getByRole( 'radio', { name: 'A logged-out visitor' } )
			.check();
		await page.getByRole( 'button', { name: 'Copy as cURL' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'cURL copied' } )
		).toBeVisible();
		expect(
			await page.evaluate(
				() => ( window as unknown as { copied: string } ).copied
			)
		).not.toContain( '-u ' );
	} );
} );
