/**
 * The open operation lives in the URL (`tools.php?page=clavis&route=…&method=…`),
 * so each operation has its own address and back and forward work.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { addQueryArgs, getQueryArg, removeQueryArgs } from '@wordpress/url';

/**
 * An operation, by its OpenAPI path and lowercase method.
 */
export interface OperationKey {
	path: string;
	method: string;
}

/**
 * The operation the URL opens, if any.
 *
 * @param url Page URL.
 */
export function operationIn( url: string ): OperationKey | null {
	const path = getQueryArg( url, 'route' );
	const method = getQueryArg( url, 'method' );

	if ( typeof path !== 'string' || typeof method !== 'string' ) {
		return null;
	}

	return { path, method: method.toLowerCase() };
}

/**
 * The URL of an operation, or of the list when there's none.
 *
 * @param key Operation.
 */
export function urlOf( key: OperationKey | null ): string {
	const list = removeQueryArgs(
		window.location.href,
		'route',
		'method',
		'try'
	);

	return key
		? addQueryArgs( list, { route: key.path, method: key.method } )
		: list;
}

/**
 * The open operation, and a way to open another or go back to the list.
 */
export function useOperationLocation(): [
	OperationKey | null,
	( key: OperationKey | null ) => void,
] {
	const [ current, setCurrent ] = useState( () =>
		operationIn( window.location.href )
	);

	useEffect( () => {
		const onPopState = () =>
			setCurrent( operationIn( window.location.href ) );

		window.addEventListener( 'popstate', onPopState );

		return () => window.removeEventListener( 'popstate', onPopState );
	}, [] );

	const go = useCallback( ( key: OperationKey | null ) => {
		window.history.pushState( null, '', urlOf( key ) );
		setCurrent( key );
	}, [] );

	return [ current, go ];
}
