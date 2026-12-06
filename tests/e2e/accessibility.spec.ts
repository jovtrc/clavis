/**
 * Automated accessibility checks (axe-core, WCAG 2.2 A and AA) on Clavis's own
 * UI: the list, an operation's page and the settings dialog. Serious and
 * critical problems fail the test.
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
