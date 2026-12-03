/**
 * What each problem code means, in words: why part of a route couldn't be
 * described exactly.
 */
import { __ } from '@wordpress/i18n';

import type { Problem } from './types';

/**
 * Codes for routes that have no OpenAPI path, and so no operations.
 */
export const PATHLESS = [
	'unnamed_group',
	'alternation',
	'lookaround',
	'inline_flag',
	'unsupported_group',
	'pattern_outside_parameter',
	'repeated_group',
	'unbalanced',
	'too_many_variants',
];

/**
 * A problem's explanation.
 *
 * @param problem Problem.
 */
export function problemMessage( problem: Problem ): string {
	const messages: Record< string, string > = {
		unnamed_group: __(
			'Its regex has an unnamed group, which an OpenAPI path can’t express.',
			'clavis'
		),
		alternation: __(
			'Its regex has alternatives (a|b), which an OpenAPI path can’t express.',
			'clavis'
		),
		lookaround: __(
			'Its regex has a lookahead or lookbehind, which an OpenAPI path can’t express.',
			'clavis'
		),
		inline_flag: __(
			'Its regex has an inline flag, which an OpenAPI path can’t express.',
			'clavis'
		),
		unsupported_group: __(
			'Its regex has a kind of group an OpenAPI path can’t express.',
			'clavis'
		),
		pattern_outside_parameter: __(
			'Its regex matches text outside its parameters, which an OpenAPI path can’t express.',
			'clavis'
		),
		repeated_group: __(
			'Its regex repeats a group, which an OpenAPI path can’t express.',
			'clavis'
		),
		unbalanced: __( 'Its regex has unbalanced parentheses.', 'clavis' ),
		too_many_variants: __(
			'Its regex has too many optional parts to list each path.',
			'clavis'
		),
		unknown_keyword: __(
			'Its schema has a keyword JSON Schema doesn’t define. It was left out.',
			'clavis'
		),
		invalid_keyword: __(
			'Its schema has a keyword with a value of the wrong kind. It was left out.',
			'clavis'
		),
		unknown_type: __(
			'Its schema has a type JSON Schema doesn’t define.',
			'clavis'
		),
		type_alias: __(
			'Its schema names a type in a way JSON Schema doesn’t, such as int. It was translated.',
			'clavis'
		),
		unresolved_ref: __(
			'Its schema refers to a schema outside the route. The reference was kept as x-wp-ref.',
			'clavis'
		),
		schema_failed: __(
			'Its schema callback failed, so its schema couldn’t be read.',
			'clavis'
		),
		unsupported_method: __(
			'It has a method OpenAPI doesn’t have. That method was left out.',
			'clavis'
		),
		path_collision: __(
			'Its path reads the same as another route’s, since OpenAPI ignores parameter names. Both are listed under the first route’s path.',
			'clavis'
		),
		duplicate_operation: __(
			'Another route or endpoint already has this method for the same path. WordPress calls the first one, so this one was left out.',
			'clavis'
		),
	};

	return messages[ problem.code ] ?? problem.code;
}
