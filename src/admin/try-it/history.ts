/**
 * Try it's responses, kept in memory for the page load only: nothing is
 * stored in the browser or on the site.
 */
import type { Result } from './request';

const LIMIT = 10;

const responses = new Map< string, Result[] >();

/**
 * An operation's responses, newest first.
 *
 * @param key The operation, as `METHOD path`.
 */
export function remembered( key: string ): Result[] {
	return responses.get( key ) ?? [];
}

/**
 * Keeps a response, and drops the oldest past ten.
 *
 * @param key    The operation, as `METHOD path`.
 * @param result The response.
 */
export function remember( key: string, result: Result ): Result[] {
	const list = [ result, ...remembered( key ) ].slice( 0, LIMIT );

	responses.set( key, list );

	return list;
}
