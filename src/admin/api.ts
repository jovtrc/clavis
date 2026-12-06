/**
 * Requests the docs screen makes, through `apiFetch` with WordPress's own root
 * URL and REST nonce: the index, each namespace's document, and the settings.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import type { DocsIndex, OpenApiDocument } from './types';

const OPENAPI = '/clavis/v1/openapi';

/**
 * What the docs leave out: `clavis_settings`.
 */
export interface Settings {
	hidden_namespaces: string[];
	allowed_paths: string[];
	denied_paths: string[];
}

const documents = new Map< string, Promise< OpenApiDocument > >();

/**
 * The light index of every operation.
 */
export function fetchIndex(): Promise< DocsIndex > {
	return apiFetch( { path: addQueryArgs( OPENAPI, { view: 'index' } ) } );
}

/**
 * One namespace's document, fetched once per page load.
 *
 * @param name Namespace.
 */
export function fetchNamespace( name: string ): Promise< OpenApiDocument > {
	if ( ! documents.has( name ) ) {
		const request = apiFetch< OpenApiDocument >( {
			path: addQueryArgs( OPENAPI, { namespace: name } ),
		} );
		request.catch( () => documents.delete( name ) );
		documents.set( name, request );
	}

	return documents.get( name )!;
}

/**
 * The whole document, or one namespace's.
 *
 * @param name Namespace, or nothing for every route.
 */
export function fetchDocument( name?: string ): Promise< OpenApiDocument > {
	return name ? fetchNamespace( name ) : apiFetch( { path: OPENAPI } );
}

/**
 * Forgets the namespaces' documents, after the settings change them.
 */
export function forgetDocuments(): void {
	documents.clear();
}

/**
 * The saved settings.
 */
export async function fetchSettings(): Promise< Settings > {
	const response = await apiFetch< { clavis_settings: Settings } >( {
		path: addQueryArgs( '/wp/v2/settings', { _fields: 'clavis_settings' } ),
	} );

	return response.clavis_settings;
}

/**
 * Saves the settings.
 *
 * @param settings Settings to save.
 */
export async function saveSettings( settings: Settings ): Promise< Settings > {
	const response = await apiFetch< { clavis_settings: Settings } >( {
		path: '/wp/v2/settings',
		method: 'POST',
		data: { clavis_settings: settings },
	} );

	return response.clavis_settings;
}

/**
 * A failed request's message, as WordPress gave it.
 *
 * @param error What `apiFetch` rejected with.
 */
export function errorMessage( error: unknown ): string {
	if (
		error &&
		typeof error === 'object' &&
		'message' in error &&
		typeof error.message === 'string' &&
		error.message
	) {
		return error.message;
	}

	return __( 'The request failed.', 'clavis' );
}
