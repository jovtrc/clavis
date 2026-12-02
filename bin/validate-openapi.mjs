#!/usr/bin/env node
/**
 * Validates OpenAPI documents Clavis built: against the OpenAPI 3.1 schema, with
 * every Schema Object checked against the OpenAPI dialect of JSON Schema 2020-12;
 * then every reference resolving and operation IDs being unique, which the
 * schema can't check.
 *
 * Usage: node bin/validate-openapi.mjs <document.json>...
 */

/* eslint-disable no-console -- A command-line script: the console is its output. */

import { readFile } from 'node:fs/promises';
import { validate } from '@hyperjump/json-schema/openapi-3-1';
import { BASIC } from '@hyperjump/json-schema/experimental';

const SCHEMA = 'https://spec.openapis.org/oas/3.1/schema-base';

/**
 * Where the document breaks the OpenAPI 3.1 schema.
 *
 * @param {Object} document OpenAPI document.
 * @return {Promise<string[]>} Errors.
 */
async function schemaErrors( document ) {
	const output = await validate( SCHEMA, document, BASIC );

	return output.valid
		? []
		: output.errors.map(
				( error ) =>
					`${ error.instanceLocation }: fails ${ error.absoluteKeywordLocation }`
			);
}

/**
 * References that don't point at a part of the document.
 *
 * @param {Object} document OpenAPI document.
 * @return {string[]} Errors.
 */
function referenceErrors( document ) {
	const errors = [];
	const visit = ( node, at ) => {
		if ( ! node || typeof node !== 'object' ) {
			return;
		}
		if (
			typeof node.$ref === 'string' &&
			! resolves( document, node.$ref )
		) {
			errors.push( `${ at }: $ref ${ node.$ref } points at nothing` );
		}
		Object.entries( node ).forEach( ( [ key, value ] ) =>
			visit(
				value,
				`${ at }/${ key.replaceAll( '~', '~0' ).replaceAll( '/', '~1' ) }`
			)
		);
	};

	visit( document, '#' );

	return errors;
}

/**
 * Whether a local reference points at a part of the document.
 *
 * @param {Object} document  OpenAPI document.
 * @param {string} reference Reference, such as `#/components/schemas/x`.
 * @return {boolean} Whether it resolves.
 */
function resolves( document, reference ) {
	if ( ! reference.startsWith( '#/' ) ) {
		return false;
	}

	return (
		reference
			.slice( 2 )
			.split( '/' )
			.map( ( part ) =>
				part.replaceAll( '~1', '/' ).replaceAll( '~0', '~' )
			)
			.reduce(
				( node, part ) =>
					node && typeof node === 'object' ? node[ part ] : undefined,
				document
			) !== undefined
	);
}

/**
 * Operation IDs used more than once.
 *
 * @param {Object} document OpenAPI document.
 * @return {string[]} Errors.
 */
function operationIdErrors( document ) {
	const seen = new Set();
	const errors = [];

	for ( const item of Object.values( document.paths ?? {} ) ) {
		for ( const [ method, operation ] of Object.entries( item ) ) {
			if ( method === 'parameters' ) {
				continue;
			}
			if ( seen.has( operation.operationId ) ) {
				errors.push(
					`operationId ${ operation.operationId } is used twice`
				);
			}
			seen.add( operation.operationId );
		}
	}

	return errors;
}

let failed = false;

for ( const file of process.argv.slice( 2 ) ) {
	const document = JSON.parse( await readFile( file, 'utf8' ) );
	const errors = [
		...( await schemaErrors( document ) ),
		...referenceErrors( document ),
		...operationIdErrors( document ),
	];
	const operations = Object.values( document.paths ?? {} ).flatMap(
		( item ) =>
			Object.keys( item ).filter( ( key ) => key !== 'parameters' )
	).length;

	if ( errors.length ) {
		failed = true;
		console.error( `✖ ${ file }: ${ errors.length } errors` );
		errors
			.slice( 0, 50 )
			.forEach( ( error ) => console.error( `  ${ error }` ) );
	} else {
		console.log(
			`✔ ${ file }: valid OpenAPI 3.1, ${ operations } operations`
		);
	}
}

process.exitCode = failed ? 1 : 0;
