/**
 * Reads the document's schemas for display: resolves references, names types,
 * and lists an object's fields, nested ones under dotted names.
 */
import { __, sprintf } from '@wordpress/i18n';

import type { OpenApiDocument, Reference, Schema } from './types';

/**
 * One field of an object, nested fields included.
 */
export interface FieldRow {
	name: string;
	depth: number;
	type: string;
	required: boolean;
	readOnly: boolean;
	description?: string;
	details: string[];
}

const MAX_DEPTH = 4;

/**
 * Whether a value is a reference.
 *
 * @param value Part of the document.
 */
function isReference( value: unknown ): value is Reference {
	return (
		!! value &&
		typeof value === 'object' &&
		typeof ( value as Reference ).$ref === 'string'
	);
}

/**
 * What a local reference points to, following references in turn.
 *
 * @param document OpenAPI document.
 * @param value    A value that may be a reference.
 */
export function resolve< T >(
	document: OpenApiDocument,
	value: T | Reference
): T {
	let current: unknown = value;
	const seen = new Set< string >();

	while ( isReference( current ) && ! seen.has( current.$ref ) ) {
		seen.add( current.$ref );
		current = pointer( document, current.$ref ) ?? {};
	}

	return current as T;
}

/**
 * The value at a local JSON pointer, such as `#/components/schemas/wp.v2.post`.
 *
 * @param document OpenAPI document.
 * @param ref      Local reference.
 */
function pointer( document: OpenApiDocument, ref: string ): unknown {
	if ( ! ref.startsWith( '#/' ) ) {
		return undefined;
	}

	return ref
		.slice( 2 )
		.split( '/' )
		.map( ( part ) => part.replace( /~1/g, '/' ).replace( /~0/g, '~' ) )
		.reduce< unknown >(
			( node, part ) =>
				node && typeof node === 'object'
					? ( node as Record< string, unknown > )[ part ]
					: undefined,
			document
		);
}

/**
 * The name of the component a schema refers to, such as `wp.v2.post`.
 *
 * @param schema Schema.
 */
export function componentName( schema: Schema | boolean | undefined ) {
	return typeof schema === 'object' &&
		schema.$ref?.startsWith( '#/components/schemas/' )
		? schema.$ref.split( '/' ).pop()
		: undefined;
}

/**
 * The schema's alternatives, from `oneOf` or `anyOf`.
 *
 * @param schema Resolved schema.
 */
export function alternatives( schema: Schema ): Schema[] {
	return schema.oneOf ?? schema.anyOf ?? [];
}

/**
 * The schema's own properties and those of the objects it combines, with the
 * names it requires.
 *
 * @param document OpenAPI document.
 * @param schema   Schema.
 */
export function propertiesOf( document: OpenApiDocument, schema: Schema ) {
	const resolved = resolve( document, schema );
	const properties: Record< string, Schema > = { ...resolved.properties };
	const required = new Set( resolved.required ?? [] );

	for ( const part of [
		...( resolved.allOf ?? [] ),
		...alternatives( resolved ),
	] ) {
		const branch = resolve( document, part );

		Object.assign( properties, branch.properties );
		if ( resolved.allOf?.includes( part ) ) {
			branch.required?.forEach( ( name ) => required.add( name ) );
		}
	}

	return { properties, required };
}

/**
 * Whether a schema describes an object with named fields.
 *
 * @param document OpenAPI document.
 * @param schema   Schema.
 */
export function hasFields(
	document: OpenApiDocument,
	schema: Schema
): boolean {
	return (
		Object.keys( propertiesOf( document, schema ).properties ).length > 0
	);
}

/**
 * A schema's type in words, such as "array of integer" or "string (date-time)".
 *
 * @param document OpenAPI document.
 * @param schema   Schema.
 */
export function typeLabel(
	document: OpenApiDocument,
	schema: Schema | boolean | undefined
): string {
	if ( typeof schema !== 'object' ) {
		return __( 'any', 'clavis' );
	}

	const resolved = resolve( document, schema );
	const types = ( [] as string[] ).concat( resolved.type ?? [] );
	const choices = alternatives( resolved );

	if ( types.length === 0 && choices.length > 0 ) {
		return either(
			choices.map( ( choice ) => typeLabel( document, choice ) )
		);
	}

	const name = componentName( schema );

	if ( types.length === 0 ) {
		return name ?? __( 'any', 'clavis' );
	}

	return either(
		types.map( ( type ) => {
			if ( type === 'array' ) {
				return sprintf(
					/* translators: %s: the type of the array's items. */
					__( 'array of %s', 'clavis' ),
					typeLabel( document, resolved.items )
				);
			}

			const format = resolved.format ?? resolved[ 'x-wp-format' ];

			if ( type === 'object' && name ) {
				return name;
			}

			return format && type === 'string'
				? `${ type } (${ format })`
				: type;
		} )
	);
}

/**
 * Types as alternatives: "string or object".
 *
 * @param labels Type names.
 */
function either( labels: string[] ): string {
	return labels.reduce( ( first, second ) =>
		sprintf(
			/* translators: 1: a type, 2: another type. */
			__( '%1$s or %2$s', 'clavis' ),
			first,
			second
		)
	);
}

/**
 * A value as it reads in JSON.
 *
 * @param value Value.
 */
function json( value: unknown ): string {
	return JSON.stringify( value );
}

/**
 * The constraints worth knowing about a schema: allowed values, default,
 * bounds, pattern and the contexts it shows in.
 *
 * @param document OpenAPI document.
 * @param schema   Schema.
 */
export function details(
	document: OpenApiDocument,
	schema: Schema | undefined
): string[] {
	if ( ! schema ) {
		return [];
	}

	const resolved = resolve( document, schema );
	const items =
		typeof resolved.items === 'object'
			? resolve( document, resolved.items )
			: undefined;
	const values = resolved.enum ?? items?.enum;
	const lines: string[] = [];
	const pattern = resolved.pattern ?? resolved[ 'x-wp-pattern' ];
	const contexts = resolved[ 'x-wp-context' ] ?? [];

	if ( values ) {
		lines.push(
			sprintf(
				/* translators: %s: the allowed values, separated by commas. */
				__( 'One of: %s', 'clavis' ),
				values.map( json ).join( ', ' )
			)
		);
	}
	if ( resolved.const !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: the only allowed value. */
				__( 'Always %s', 'clavis' ),
				json( resolved.const )
			)
		);
	}
	if ( resolved.default !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: the default value. */
				__( 'Default: %s', 'clavis' ),
				json( resolved.default )
			)
		);
	}
	if ( resolved.minimum !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: the smallest value allowed. */
				__( 'Minimum: %s', 'clavis' ),
				String( resolved.minimum )
			)
		);
	}
	if ( resolved.exclusiveMinimum !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: a number the value must be greater than. */
				__( 'Greater than %s', 'clavis' ),
				String( resolved.exclusiveMinimum )
			)
		);
	}
	if ( resolved.maximum !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: the largest value allowed. */
				__( 'Maximum: %s', 'clavis' ),
				String( resolved.maximum )
			)
		);
	}
	if ( resolved.exclusiveMaximum !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %s: a number the value must be less than. */
				__( 'Less than %s', 'clavis' ),
				String( resolved.exclusiveMaximum )
			)
		);
	}
	if ( resolved.minLength !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %d: a number of characters. */
				__( 'At least %d characters', 'clavis' ),
				resolved.minLength
			)
		);
	}
	if ( resolved.maxLength !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %d: a number of characters. */
				__( 'At most %d characters', 'clavis' ),
				resolved.maxLength
			)
		);
	}
	if ( resolved.minItems !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %d: a number of items. */
				__( 'At least %d items', 'clavis' ),
				resolved.minItems
			)
		);
	}
	if ( resolved.maxItems !== undefined ) {
		lines.push(
			sprintf(
				/* translators: %d: a number of items. */
				__( 'At most %d items', 'clavis' ),
				resolved.maxItems
			)
		);
	}
	if ( pattern ) {
		lines.push(
			sprintf(
				/* translators: %s: a regular expression. */
				__( 'Pattern: %s', 'clavis' ),
				pattern
			)
		);
	}
	if ( contexts.length > 0 ) {
		lines.push(
			sprintf(
				/* translators: %s: request contexts, such as "view, edit". */
				__( 'Context: %s', 'clavis' ),
				contexts.join( ', ' )
			)
		);
	}

	return lines;
}

/**
 * An object's fields, nested ones under dotted names (`title.raw`) and those of
 * a list's items with `[]` (`tags[]`), a few levels deep.
 *
 * @param document OpenAPI document.
 * @param schema   Object schema.
 */
export function fieldRows(
	document: OpenApiDocument,
	schema: Schema
): FieldRow[] {
	const rows: FieldRow[] = [];

	const walk = (
		current: Schema,
		prefix: string,
		depth: number,
		seen: Set< string >
	) => {
		const { properties, required } = propertiesOf( document, current );

		for ( const [ name, property ] of Object.entries( properties ) ) {
			const resolved = resolve( document, property );
			const items =
				typeof resolved.items === 'object' ? resolved.items : undefined;
			const nested = hasFields( document, property )
				? property
				: items && hasFields( document, items ) && items;
			const ref = ( nested && nested.$ref ) || '';

			rows.push( {
				name: prefix + name,
				depth,
				type: typeLabel( document, property ),
				required: required.has( name ),
				readOnly: !! resolved.readOnly,
				description: resolved.description,
				details: details( document, property ),
			} );

			if ( nested && depth + 1 < MAX_DEPTH && ! seen.has( ref ) ) {
				const suffix = nested === property ? '.' : '[].';

				walk(
					nested,
					prefix + name + suffix,
					depth + 1,
					ref ? new Set( [ ...seen, ref ] ) : seen
				);
			}
		}
	};

	walk( schema, '', 0, new Set( schema.$ref ? [ schema.$ref ] : [] ) );

	return rows;
}
