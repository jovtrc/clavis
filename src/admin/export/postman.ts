/**
 * A Postman Collection v2.1, built in the browser from the OpenAPI document:
 * a folder per namespace and a request per operation, signed with HTTP Basic
 * from the `username` and `applicationPassword` variables, which start empty.
 * It holds no credentials.
 */
import { __ } from '@wordpress/i18n';

import { resolve } from '../schema';
import type {
	OpenApiDocument,
	Operation,
	Parameter,
	RequestBody,
	Schema,
} from '../types';

const SCHEMA =
	'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

const METHODS = [
	'get',
	'post',
	'put',
	'patch',
	'delete',
	'head',
	'options',
	'trace',
];

/**
 * A Postman variable or query parameter.
 */
interface KeyValue {
	key: string;
	value: string;
	description?: string;
	disabled?: boolean;
}

/**
 * Where requests go: on sites with plain permalinks the REST URL ends in
 * `?rest_route=`, so the route moves into that query parameter.
 *
 * @param server The document's server URL.
 */
function baseOf( server: string ): { url: string; plain: boolean } {
	const match = server.match( /^([^?]*)\?rest_route=$/ );

	return match
		? { url: match[ 1 ], plain: true }
		: { url: server, plain: false };
}

/**
 * An example value for a required body field, by its type.
 *
 * @param schema Field schema.
 */
function example( schema: Schema ): unknown {
	const type = ( [] as string[] ).concat( schema.type ?? [] )[ 0 ];
	const examples: Record< string, unknown > = {
		string: '',
		integer: 0,
		number: 0,
		boolean: false,
		array: [],
		object: {},
	};

	return schema.enum?.[ 0 ] ?? examples[ type ] ?? null;
}

/**
 * A JSON body with the required fields, as a starting point.
 *
 * @param document OpenAPI document.
 * @param schema   Body schema.
 */
function starterBody( document: OpenApiDocument, schema: Schema = {} ): string {
	const resolved = resolve( document, schema );
	const body: Record< string, unknown > = {};

	for ( const name of resolved.required ?? [] ) {
		body[ name ] = example(
			resolve( document, resolved.properties?.[ name ] ?? {} )
		);
	}

	return JSON.stringify( body, null, 2 );
}

/**
 * The request body in Postman's terms.
 *
 * @param document  OpenAPI document.
 * @param operation Operation.
 */
function bodyOf( document: OpenApiDocument, operation: Operation ) {
	if ( ! operation.requestBody ) {
		return undefined;
	}

	const { content } = resolve< RequestBody >(
		document,
		operation.requestBody
	);

	if ( content[ 'multipart/form-data' ] ) {
		return {
			mode: 'formdata',
			formdata: [ { key: 'file', type: 'file', src: [] } ],
		};
	}

	return {
		mode: 'raw',
		raw: starterBody( document, content[ 'application/json' ]?.schema ),
		options: { raw: { language: 'json' } },
	};
}

/**
 * The request's URL, with path variables (`:id`), or route variables
 * (`{{id}}`) on sites with plain permalinks.
 *
 * @param path       OpenAPI path.
 * @param parameters The operation's parameters.
 * @param plain      Whether the site has plain permalinks.
 */
function urlOf( path: string, parameters: Parameter[], plain: boolean ) {
	const query: KeyValue[] = parameters
		.filter( ( parameter ) => parameter.in === 'query' )
		.map( ( parameter ) => ( {
			key: parameter.name,
			value: '',
			description: parameter.description,
			disabled: ! parameter.required,
		} ) );

	if ( plain ) {
		const route = path.replace( /\{([^}]+)\}/g, '{{$1}}' );
		const all = [ { key: 'rest_route', value: route }, ...query ];

		return {
			raw: `{{baseUrl}}?rest_route=${ route }`,
			host: [ '{{baseUrl}}' ],
			query: all,
		};
	}

	const postmanPath = path.replace( /\{([^}]+)\}/g, ':$1' );
	const variables: KeyValue[] = parameters
		.filter( ( parameter ) => parameter.in === 'path' )
		.map( ( parameter ) => ( {
			key: parameter.name,
			value: '',
			description: parameter.description,
		} ) );

	return {
		raw: `{{baseUrl}}${ postmanPath }`,
		host: [ '{{baseUrl}}' ],
		path: postmanPath.split( '/' ).filter( Boolean ),
		query,
		variable: variables,
	};
}

/**
 * One request of the collection.
 *
 * @param document OpenAPI document.
 * @param path     OpenAPI path.
 * @param method   Method.
 * @param plain    Whether the site has plain permalinks.
 */
function requestOf(
	document: OpenApiDocument,
	path: string,
	method: string,
	plain: boolean
) {
	const item = document.paths[ path ];
	const operation = item[ method ] as Operation;
	const parameters = [
		...( item.parameters ?? [] ),
		...( operation.parameters ?? [] ),
	].map( ( parameter ) => resolve< Parameter >( document, parameter ) );
	const body = bodyOf( document, operation );

	return {
		name: operation.summary ?? `${ method.toUpperCase() } ${ path }`,
		request: {
			method: method.toUpperCase(),
			header:
				body?.mode === 'raw'
					? [ { key: 'Content-Type', value: 'application/json' } ]
					: [],
			url: urlOf( path, parameters, plain ),
			...( body ? { body } : {} ),
			...( operation[ 'x-wp-open' ] ? { auth: { type: 'noauth' } } : {} ),
			description: [
				operation.description,
				operation[ 'x-wp-route' ] &&
					`Route: ${ operation[ 'x-wp-route' ] }`,
			]
				.filter( Boolean )
				.join( '\n\n' ),
		},
	};
}

/**
 * The collection of a document.
 *
 * @param document OpenAPI document, whole or of one namespace.
 */
export function toPostman( document: OpenApiDocument ) {
	const { url, plain } = baseOf( document.servers?.[ 0 ]?.url ?? '' );
	const folders = new Map< string, ReturnType< typeof requestOf >[] >();
	const routeVariables = new Set< string >();

	for ( const [ path, item ] of Object.entries( document.paths ) ) {
		for ( const method of METHODS.filter( ( name ) => item[ name ] ) ) {
			const namespace =
				( item[ method ] as Operation )[ 'x-wp-namespace' ] || '/';

			folders.set( namespace, [
				...( folders.get( namespace ) ?? [] ),
				requestOf( document, path, method, plain ),
			] );
			if ( plain ) {
				path.match( /\{[^}]+\}/g )?.forEach( ( name ) =>
					routeVariables.add( name.slice( 1, -1 ) )
				);
			}
		}
	}

	return {
		info: {
			name: document.info.title,
			description: document.info.description,
			schema: SCHEMA,
		},
		auth: {
			type: 'basic',
			basic: [
				{ key: 'username', value: '{{username}}', type: 'string' },
				{
					key: 'password',
					value: '{{applicationPassword}}',
					type: 'string',
				},
			],
		},
		variable: [
			{ key: 'baseUrl', value: url },
			{
				key: 'username',
				value: '',
				description: __( 'A user of the site.', 'clavis' ),
			},
			{
				key: 'applicationPassword',
				value: '',
				description: __(
					'One of that user’s Application Passwords, from their profile.',
					'clavis'
				),
			},
			...[ ...routeVariables ].map( ( key ) => ( { key, value: '' } ) ),
		],
		item: [ ...folders ].map( ( [ name, items ] ) => ( {
			name,
			item: items,
		} ) ),
	};
}
