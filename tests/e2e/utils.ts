/**
 * Helpers shared by the e2e tests: the docs screen, its links, and the
 * settings through the REST API.
 */
import type { Page } from '@playwright/test';
import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Settings that leave nothing out.
 */
export const NO_SETTINGS = {
	hidden_namespaces: [],
	allowed_paths: [],
	denied_paths: [],
};

/**
 * Saves the settings through `wp/v2/settings`.
 *
 * @param requestUtils REST helpers.
 * @param settings     Settings to save.
 */
export async function saveSettings(
	requestUtils: RequestUtils,
	settings: Partial< typeof NO_SETTINGS > = {}
) {
	await requestUtils.rest( {
		path: '/wp/v2/settings',
		method: 'POST',
		data: { clavis_settings: { ...NO_SETTINGS, ...settings } },
	} );
}

/**
 * Opens Tools → API Docs, on the list or on one operation.
 *
 * @param admin  Admin helpers.
 * @param method Operation's method, in capitals.
 * @param path   Operation's OpenAPI path.
 */
export async function openDocs( admin: Admin, method?: string, path?: string ) {
	const query = new URLSearchParams( { page: 'clavis' } );

	if ( method && path ) {
		query.set( 'route', path );
		query.set( 'method', method.toLowerCase() );
	}

	await admin.visitAdminPage( 'tools.php', query.toString() );
}

/**
 * An operation's link in the list.
 *
 * @param page   Playwright page.
 * @param method Method, in capitals.
 * @param path   OpenAPI path.
 */
export function operationLink( page: Page, method: string, path: string ) {
	return page.getByRole( 'link', {
		name: `${ method } ${ path }`,
		exact: true,
	} );
}

/**
 * An operation's page heading.
 *
 * @param page   Playwright page.
 * @param method Method, in capitals.
 * @param path   OpenAPI path.
 */
export function operationHeading( page: Page, method: string, path: string ) {
	return page.getByRole( 'heading', {
		level: 2,
		name: `${ method } ${ path }`,
		exact: true,
	} );
}

/**
 * Narrows the list with one of a filter's options.
 *
 * @param page   Playwright page.
 * @param field  Filter, such as "Namespace".
 * @param option Option to pick.
 */
export async function filterBy( page: Page, field: string, option: string ) {
	await page.getByRole( 'button', { name: 'Add filter' } ).click();
	await page.getByRole( 'menuitem', { name: field } ).click();
	await page.getByRole( 'option', { name: option, exact: true } ).click();
	await page.keyboard.press( 'Escape' );
}
