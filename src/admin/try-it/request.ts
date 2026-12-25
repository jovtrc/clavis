/**
 * Turns Try it's form into a request and sends it from the browser, to this
 * site only: as the signed-in user through `apiFetch` (their cookie and REST
 * nonce), or as a logged-out visitor through a plain `fetch` that sends no
 * cookie and no nonce.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

import { resolve } from '../schema';
import type { OpenApiDocument, Parameter } from '../types';

/**
 * Who the request goes as.
 */
export type Audience = 'user' | 'visitor';

/**
 * What the form holds.
 */
export interface FormValues {
	as: Audience;
	path: Record< string, string >;
	query: Record< string, string >;
	headers: string;
	body: string;
}

/**
 * A request ready to send, as the confirmation shows it.
 */
export interface PreparedRequest {
	method: string;
	url: string;
	headers: Record< string, string >;
	body?: string;
	file?: File;
	as: Audience;
}

/**
 * What came back.
 */
export interface Result {
	request: PreparedRequest;
	time: string;
	status: number;
	statusText: string;
	ms: number;
	headers: [ string, string ][];
	text: string;
	json?: unknown;
}

/**
 * Methods that change data, sent only after confirmation.
 */
export const WRITES = [ 'POST', 'PUT', 'PATCH', 'DELETE' ];

/**
 * A form with nothing filled in.
 *
 * @param as Who the request goes as.
 */
export function emptyValues( as: Audience = 'user' ): FormValues {
	return { as, path: {}, query: {}, headers: '', body: '' };
}

/**
 * The form values a link carries in its `try` query argument, if they read
 * as such. A link fills the form; it never sends anything.
 *
 * @param text The argument's value.
 */
export function valuesFrom( text: unknown ): FormValues | null {
	try {
		const data = JSON.parse( String( text ) );
		const strings = ( value: unknown ) =>
			Object.fromEntries(
				Object.entries(
					value && typeof value === 'object' ? value : {}
				).filter( ( entry ) => typeof entry[ 1 ] === 'string' )
			) as Record< string, string >;

		return {
			as: data.as === 'visitor' ? 'visitor' : 'user',
			path: strings( data.path ),
			query: strings( data.query ),
			headers: typeof data.headers === 'string' ? data.headers : '',
			body: typeof data.body === 'string' ? data.body : '',
		};
	} catch {
		return null;
	}
}

/**
 * The form values worth putting in a link: only those filled in.
 *
 * @param values Form values.
 */
export function linkValues( values: FormValues ): string {
	const filled = ( map: Record< string, string > ) =>
		Object.fromEntries(
			Object.entries( map ).filter( ( entry ) => entry[ 1 ] !== '' )
		);

	return JSON.stringify( {
		as: values.as,
		path: filled( values.path ),
		query: filled( values.query ),
		headers: values.headers || undefined,
		body: values.body || undefined,
	} );
}

/**
 * A request that can't be built from the form.
 */
export class RequestError extends Error {}

/**
 * The path with its parameters filled in. Parameters that may hold a slash
 * keep it.
 *
 * @param path       OpenAPI path.
 * @param parameters Path parameters.
 * @param values     Their values.
 */
function fillPath(
	path: string,
	parameters: Parameter[],
	values: Record< string, string >
): string {
	return path.replace( /\{([^}]+)\}/g, ( template, name: string ) => {
		const value = values[ name ] ?? '';
		const parameter = parameters.find( ( item ) => item.name === name );

		if ( value === '' ) {
			throw new RequestError(
				sprintf(
					/* translators: %s: a path parameter's name. */
					__( 'Fill in %s: it’s part of the path.', 'clavis' ),
					name
				)
			);
		}

		return parameter?.[ 'x-wp-allow-slash' ]
			? value.split( '/' ).map( encodeURIComponent ).join( '/' )
			: encodeURIComponent( value );
	} );
}

/**
 * The query parameters as WordPress reads them: lists separated by commas,
 * objects as `name[key]=value`.
 *
 * @param document   OpenAPI document.
 * @param parameters Query parameters.
 * @param values     Their values.
 */
function queryOf(
	document: OpenApiDocument,
	parameters: Parameter[],
	values: Record< string, string >
): URLSearchParams {
	const query = new URLSearchParams();

	for ( const parameter of parameters ) {
		const value = ( values[ parameter.name ] ?? '' ).trim();

		if ( value === '' ) {
			continue;
		}

		if ( parameter.style === 'deepObject' ) {
			for ( const [ key, item ] of Object.entries(
				objectFrom( value, parameter.name )
			) ) {
				query.append(
					`${ parameter.name }[${ key }]`,
					typeof item === 'string' ? item : JSON.stringify( item )
				);
			}
		} else if (
			resolve( document, parameter.schema ?? {} ).type === 'array'
		) {
			query.append(
				parameter.name,
				value
					.split( ',' )
					.map( ( item ) => item.trim() )
					.join( ',' )
			);
		} else {
			query.append( parameter.name, value );
		}
	}

	return query;
}

/**
 * A JSON object typed in the form.
 *
 * @param text Text.
 * @param name What it fills, for the error.
 */
function objectFrom( text: string, name: string ): Record< string, unknown > {
	try {
		const value = JSON.parse( text );

		if ( value && typeof value === 'object' && ! Array.isArray( value ) ) {
			return value;
		}
	} catch {}

	throw new RequestError(
		sprintf(
			/* translators: %s: a parameter's name. */
			__( '%s needs a JSON object, such as {"key": "value"}.', 'clavis' ),
			name
		)
	);
}

/**
 * Headers typed one per line, as `Name: value`.
 *
 * @param text Text.
 */
function headersFrom( text: string ): Record< string, string > {
	const headers: Record< string, string > = {};

	for ( const line of text.split( '\n' ) ) {
		if ( line.trim() === '' ) {
			continue;
		}

		const match = line.match(
			/^\s*([!#$%&'*+.^_`|~0-9A-Za-z-]+)\s*:\s*(.*)$/
		);

		if ( ! match ) {
			throw new RequestError(
				sprintf(
					/* translators: %s: a line the person typed. */
					__(
						'Write each header as Name: value. This line isn’t one: %s',
						'clavis'
					),
					line.trim()
				)
			);
		}

		headers[ match[ 1 ] ] = match[ 2 ].trim();
	}

	return headers;
}

/**
 * The JSON body, checked.
 *
 * @param text Text.
 */
function bodyFrom( text: string ): string | undefined {
	if ( text.trim() === '' ) {
		return undefined;
	}

	try {
		JSON.parse( text );
	} catch {
		throw new RequestError( __( 'The body isn’t valid JSON.', 'clavis' ) );
	}

	return text;
}

/**
 * The request the form describes, on this site's REST URL.
 *
 * @param options            What to build it from.
 * @param options.document   OpenAPI document of its namespace.
 * @param options.path       OpenAPI path.
 * @param options.method     Method.
 * @param options.parameters The operation's parameters.
 * @param options.values     Form values.
 * @param options.file       A file to upload, for multipart bodies.
 */
export function prepare( {
	document,
	path,
	method,
	parameters,
	values,
	file,
}: {
	document: OpenApiDocument;
	path: string;
	method: string;
	parameters: Parameter[];
	values: FormValues;
	file?: File | null;
} ): PreparedRequest {
	const inPath = parameters.filter( ( item ) => item.in === 'path' );
	const inQuery = parameters.filter( ( item ) => item.in === 'query' );
	const query = queryOf( document, inQuery, values.query );
	const headers = headersFrom( values.headers );
	const body = file ? undefined : bodyFrom( values.body );

	if ( values.as === 'user' && ! query.has( '_locale' ) ) {
		query.append( '_locale', 'user' );
	}

	const base = document.servers?.[ 0 ]?.url ?? '';
	const url = base + fillPath( path, inPath, values.path );
	const search = query.toString();
	const full = search
		? url + ( url.includes( '?' ) ? '&' : '?' ) + search
		: url;

	if (
		new URL( full, window.location.href ).origin !== window.location.origin
	) {
		throw new RequestError(
			__(
				'Try it only sends requests to this site, and its REST API is on another address.',
				'clavis'
			)
		);
	}

	if (
		body &&
		! Object.keys( headers ).some(
			( name ) => name.toLowerCase() === 'content-type'
		)
	) {
		headers[ 'Content-Type' ] = 'application/json';
	}

	return {
		method: method.toUpperCase(),
		url: full,
		headers,
		body,
		file: file ?? undefined,
		as: values.as,
	};
}

/**
 * The body to hand to `fetch`.
 *
 * @param request Request.
 */
function payload( request: PreparedRequest ): BodyInit | undefined {
	if ( ! request.file ) {
		return request.body;
	}

	const form = new FormData();
	form.append( 'file', request.file );

	return form;
}

/**
 * Sends the request, as the signed-in user or as a logged-out visitor.
 *
 * @param request Request.
 */
async function transmit( request: PreparedRequest ): Promise< Response > {
	if ( request.as === 'visitor' ) {
		return window.fetch( request.url, {
			method: request.method,
			headers: request.headers,
			body: payload( request ),
			credentials: 'omit',
			cache: 'no-store',
		} );
	}

	try {
		return await apiFetch< Response, false >( {
			url: request.url,
			method: request.method,
			headers: request.headers,
			body: payload( request ),
			parse: false,
		} );
	} catch ( failure ) {
		if ( failure instanceof Response ) {
			return failure;
		}

		throw failure;
	}
}

/**
 * Sends the request and reads what comes back.
 *
 * @param request Request.
 */
export async function send( request: PreparedRequest ): Promise< Result > {
	const start = window.performance.now();
	let response: Response;

	try {
		response = await transmit( request );
	} catch {
		throw new RequestError(
			__(
				'The request got no response. The site may be unreachable.',
				'clavis'
			)
		);
	}

	const text = await response.text();
	let json: unknown;

	try {
		json = JSON.parse( text );
	} catch {}

	return {
		request,
		time: new Date().toLocaleTimeString(),
		status: response.status,
		statusText: response.statusText,
		ms: Math.round( window.performance.now() - start ),
		headers: [ ...response.headers.entries() ],
		text,
		json,
	};
}

/**
 * The request as text: the request line, the headers and the body.
 *
 * @param request Request.
 */
export function describe( request: PreparedRequest ): string {
	const lines = [ `${ request.method } ${ request.url }` ];

	if ( request.as === 'user' ) {
		lines.push( __( 'Cookie: your WordPress session', 'clavis' ) );
		lines.push( __( 'X-WP-Nonce: your REST nonce', 'clavis' ) );
	}

	for ( const [ name, value ] of Object.entries( request.headers ) ) {
		lines.push( `${ name }: ${ value }` );
	}

	if ( request.file ) {
		lines.push(
			'',
			sprintf(
				/* translators: 1: a file name, 2: its size in bytes. */
				__( 'file: %1$s (%2$d bytes)', 'clavis' ),
				request.file.name,
				request.file.size
			)
		);
	} else if ( request.body ) {
		lines.push( '', request.body );
	}

	return lines.join( '\n' );
}
