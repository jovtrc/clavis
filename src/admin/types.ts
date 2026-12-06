/**
 * The shapes the docs screen reads: the light index and the OpenAPI document of
 * one namespace, as `GET clavis/v1/openapi` serves them.
 */

/**
 * Where a route's code comes from.
 */
export interface Source {
	type: 'core' | 'plugin' | 'mu-plugin' | 'theme';
	slug: string;
	name: string;
}

/**
 * One operation in the light index.
 */
export interface IndexOperation {
	method: string;
	path: string;
	route: string;
	namespace: string;
	operationId: string;
	summary: string | null;
	source: Source | null;
	open: boolean;
	error: string | null;
	fields: string[];
}

/**
 * Something about a route that couldn't be described exactly.
 */
export interface Problem {
	code: string;
	route: string;
	path: string;
	namespace: string;
}

/**
 * The light index the screen loads first.
 */
export interface DocsIndex {
	title: string;
	namespaces: { name: string; operations: number }[];
	operations: IndexOperation[];
	problems: Problem[];
}

/**
 * A reference to a component.
 */
export interface Reference {
	$ref: string;
}

/**
 * A JSON Schema 2020-12 schema, with the keywords the screen shows.
 */
export interface Schema {
	$ref?: string;
	type?: string | string[];
	format?: string;
	title?: string;
	description?: string;
	properties?: Record< string, Schema >;
	additionalProperties?: Schema | boolean;
	required?: string[];
	items?: Schema | boolean;
	prefixItems?: Schema[];
	oneOf?: Schema[];
	anyOf?: Schema[];
	allOf?: Schema[];
	enum?: unknown[];
	const?: unknown;
	default?: unknown;
	minimum?: number;
	maximum?: number;
	exclusiveMinimum?: number;
	exclusiveMaximum?: number;
	minLength?: number;
	maxLength?: number;
	minItems?: number;
	maxItems?: number;
	pattern?: string;
	readOnly?: boolean;
	'x-wp-context'?: string[];
	'x-wp-format'?: string;
	'x-wp-pattern'?: string;
}

/**
 * A parameter.
 */
export interface Parameter {
	name: string;
	in: 'path' | 'query' | 'header' | 'cookie';
	description?: string;
	required?: boolean;
	style?: string;
	explode?: boolean;
	schema?: Schema;
	'x-wp-allow-slash'?: boolean;
	'x-wp-pattern'?: string;
}

/**
 * The schema of a request or response body, by media type.
 */
export type Content = Record< string, { schema?: Schema } >;

/**
 * A request body.
 */
export interface RequestBody {
	description?: string;
	required?: boolean;
	content: Content;
}

/**
 * A response header.
 */
export interface Header {
	description?: string;
	schema?: Schema;
}

/**
 * A response.
 */
export interface Response {
	description: string;
	headers?: Record< string, Header | Reference >;
	content?: Content;
}

/**
 * An operation.
 */
export interface Operation {
	operationId?: string;
	summary?: string;
	description?: string;
	parameters?: ( Parameter | Reference )[];
	requestBody?: RequestBody | Reference;
	responses: Record< string, Response | Reference >;
	security?: Record< string, string[] >[];
	'x-wp-route'?: string;
	'x-wp-namespace'?: string;
	'x-wp-source'?: Source;
	'x-wp-open'?: boolean;
	'x-wp-error'?: string;
}

/**
 * A path item: its shared parameters and its operations, by method.
 */
export type PathItem = { parameters?: ( Parameter | Reference )[] } & Record<
	string,
	Operation | ( Parameter | Reference )[] | undefined
>;

/**
 * An OpenAPI 3.1 document.
 */
export interface OpenApiDocument {
	openapi: string;
	info: { title: string; version: string; description?: string };
	servers?: { url: string }[];
	security?: Record< string, string[] >[];
	paths: Record< string, PathItem >;
	components?: Record< string, Record< string, unknown > >;
}
