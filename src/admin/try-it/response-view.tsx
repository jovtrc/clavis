/**
 * A Try it response: status and time, WordPress's error code and message,
 * pagination, and the body as a tree, a table for lists, raw text, and the
 * headers.
 */
import { Notice, SelectControl, TabPanel } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import JsonTree from './json-tree';
import type { Result } from './request';

const COLUMN_LIMIT = 8;

/**
 * Fields that name an item, shown first in the table.
 */
const FIRST = [
	'id',
	'name',
	'title',
	'slug',
	'status',
	'type',
	'date',
	'link',
];

/**
 * A response header's value, by name.
 *
 * @param result Response.
 * @param name   Header name.
 */
function header( result: Result, name: string ): string | undefined {
	return result.headers.find(
		( [ key ] ) => key.toLowerCase() === name.toLowerCase()
	)?.[ 1 ];
}

/**
 * WordPress's error code and message, when the body is a `WP_Error`.
 *
 * @param json Body.
 */
function wpError( json: unknown ): { code: string; message: string } | null {
	if (
		json &&
		typeof json === 'object' &&
		'code' in json &&
		'message' in json
	) {
		const { code, message } = json as Record< string, unknown >;

		if ( typeof code === 'string' && typeof message === 'string' ) {
			return { code, message };
		}
	}

	return null;
}

/**
 * The body's items, when it's a list of objects.
 *
 * @param json Body.
 */
function listOf( json: unknown ): Record< string, unknown >[] | null {
	return Array.isArray( json ) &&
		json.length > 0 &&
		json.every(
			( item ) =>
				item && typeof item === 'object' && ! Array.isArray( item )
		)
		? json
		: null;
}

/**
 * A cell's text: a scalar as it is, `rendered` text, or JSON cut short.
 *
 * @param value Value.
 */
function cell( value: unknown ): string {
	if ( value && typeof value === 'object' && 'rendered' in value ) {
		return String( ( value as { rendered: unknown } ).rendered );
	}

	const text =
		typeof value === 'string' ? value : ( JSON.stringify( value ) ?? '' );

	return text.length > 80 ? `${ text.slice( 0, 79 ) }…` : text;
}

/**
 * Where a field goes among the columns: naming fields first, in their order.
 *
 * @param key Field.
 */
function rank( key: string ): number {
	const place = FIRST.indexOf( key );

	return place === -1 ? FIRST.length : place;
}

/**
 * A list as a table: the first item's simple fields as columns, naming
 * fields first.
 *
 * @param props       Props.
 * @param props.items Items.
 */
function ListTable( { items }: { items: Record< string, unknown >[] } ) {
	const columns = Object.entries( items[ 0 ] )
		.filter(
			( [ , value ] ) =>
				! value ||
				typeof value !== 'object' ||
				'rendered' in ( value as object )
		)
		.map( ( [ key ] ) => key )
		.sort( ( a, b ) => rank( a ) - rank( b ) )
		.slice( 0, COLUMN_LIMIT );

	return (
		<div
			className="clavis-scroll"
			tabIndex={ 0 }
			role="region"
			aria-label={ __( 'Response as a table', 'clavis' ) }
		>
			<table className="widefat striped">
				<thead>
					<tr>
						{ columns.map( ( column ) => (
							<th key={ column } scope="col">
								{ column }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ items.map( ( item, row ) => (
						<tr key={ row }>
							{ columns.map( ( column ) => (
								<td key={ column }>
									{ cell( item[ column ] ) }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * The body as text, formatted when it's JSON.
 *
 * @param props        Props.
 * @param props.result Response.
 */
function Raw( { result }: { result: Result } ) {
	return (
		<pre
			className="clavis-raw"
			tabIndex={ 0 }
			role="region"
			aria-label={ __( 'Response body', 'clavis' ) }
		>
			{ result.json === undefined
				? result.text
				: JSON.stringify( result.json, null, 2 ) }
		</pre>
	);
}

/**
 * The response headers.
 *
 * @param props        Props.
 * @param props.result Response.
 */
function Headers( { result }: { result: Result } ) {
	return (
		<dl className="clavis-facts">
			{ result.headers.map( ( [ name, value ] ) => (
				<div key={ name }>
					<dt>{ name }</dt>
					<dd>{ value }</dd>
				</div>
			) ) }
		</dl>
	);
}

/**
 * Status, time and size in one line.
 *
 * @param props        Props.
 * @param props.result Response.
 */
function Summary( { result }: { result: Result } ) {
	const total = header( result, 'X-WP-Total' );
	const pages = header( result, 'X-WP-TotalPages' );
	const error = wpError( result.json );

	return (
		<>
			<p className="clavis-status">
				<span
					className={ `clavis-status__code clavis-status__code--${ String( result.status )[ 0 ] }xx` }
				>
					{ `${ result.status } ${ result.statusText }`.trim() }
				</span>{ ' ' }
				{ sprintf(
					/* translators: 1: milliseconds, 2: the size in bytes. */
					__( '%1$d ms, %2$d bytes', 'clavis' ),
					result.ms,
					result.text.length
				) }
			</p>
			{ error && result.status >= 400 && (
				<Notice
					status="error"
					isDismissible={ false }
					spokenMessage={ null }
				>
					<code>{ error.code }</code> { error.message }
				</Notice>
			) }
			{ total !== undefined && (
				<p>
					{ sprintf(
						/* translators: 1: a number of items, such as "12 items", 2: a number of pages, such as "2 pages". */
						__( '%1$s in all, on %2$s.', 'clavis' ),
						sprintf(
							/* translators: %s: a number of items. */
							_n(
								'%s item',
								'%s items',
								Number( total ),
								'clavis'
							),
							total
						),
						sprintf(
							/* translators: %s: a number of pages. */
							_n(
								'%s page',
								'%s pages',
								Number( pages ?? 1 ),
								'clavis'
							),
							pages ?? '1'
						)
					) }
				</p>
			) }
		</>
	);
}

/**
 * The body and headers, in tabs.
 *
 * @param props        Props.
 * @param props.result Response.
 */
function Body( { result }: { result: Result } ) {
	const list = listOf( result.json );
	const tabs = [
		...( result.json !== undefined
			? [ { name: 'tree', title: __( 'Tree', 'clavis' ) } ]
			: [] ),
		...( list
			? [ { name: 'table', title: __( 'Table', 'clavis' ) } ]
			: [] ),
		{ name: 'raw', title: __( 'Raw', 'clavis' ) },
		{ name: 'headers', title: __( 'Headers', 'clavis' ) },
	];

	return (
		<TabPanel className="clavis-tabs" tabs={ tabs }>
			{ ( tab ) => (
				<div className="clavis-tabs__panel">
					{ tab.name === 'tree' && (
						<JsonTree value={ result.json } />
					) }
					{ tab.name === 'table' && list && (
						<ListTable items={ list } />
					) }
					{ tab.name === 'raw' && <Raw result={ result } /> }
					{ tab.name === 'headers' && <Headers result={ result } /> }
				</div>
			) }
		</TabPanel>
	);
}

/**
 * Renders the latest response, with the earlier ones a choice away.
 *
 * @param props         Props.
 * @param props.results Responses, newest first.
 */
export default function ResponseView( { results }: { results: Result[] } ) {
	const [ selected, setSelected ] = useState( 0 );
	const result = results[ selected ] ?? results[ 0 ];

	useEffect( () => setSelected( 0 ), [ results ] );

	return (
		<section className="clavis-section" aria-labelledby="clavis-response">
			<h3 id="clavis-response">{ __( 'Response', 'clavis' ) }</h3>
			{ results.length > 1 && (
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Responses on this page', 'clavis' ) }
					value={ String( selected ) }
					options={ results.map( ( item, index ) => ( {
						value: String( index ),
						label: `${ item.time } · ${ item.request.method } ${ item.status } · ${
							item.request.as === 'user'
								? __( 'as you', 'clavis' )
								: __( 'as a visitor', 'clavis' )
						}`,
					} ) ) }
					onChange={ ( value ) => setSelected( Number( value ) ) }
				/>
			) }
			<Summary result={ result } />
			<Body key={ selected } result={ result } />
		</section>
	);
}
