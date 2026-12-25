/**
 * Every operation in a DataViews table: searched by path, summary and field
 * names, filtered by namespace, method and source, and paged. Each links to
 * its own page.
 */
import { speak } from '@wordpress/a11y';
import { useDebounce } from '@wordpress/compose';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews/wp';
import type { Field, View } from '@wordpress/dataviews/wp';
import { useCallback, useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { MouseEvent } from 'react';

import MethodBadge from './method-badge';
import { urlOf } from './location';
import type { OperationKey } from './location';
import type { DocsIndex, IndexOperation, Source } from './types';

/**
 * The view the list starts with.
 */
export const DEFAULT_VIEW: View = {
	type: 'table',
	perPage: 50,
	page: 1,
	search: '',
	filters: [],
	titleField: 'operation',
	descriptionField: 'summary',
	fields: [ 'namespace', 'source' ],
	layout: {},
};

const METHOD_ORDER = [
	'GET',
	'POST',
	'PUT',
	'PATCH',
	'DELETE',
	'HEAD',
	'OPTIONS',
	'TRACE',
];

/**
 * The name of where an operation comes from.
 *
 * @param source Source, if known.
 */
export function sourceName( source: Source | null ): string {
	return source?.name ?? __( 'Unknown', 'clavis' );
}

/**
 * An operation's key in the URL.
 *
 * @param item Operation.
 */
function keyOf( item: IndexOperation ): OperationKey {
	return { path: item.path, method: item.method };
}

/**
 * Options for a filter, from the values the operations have.
 *
 * @param values Values, repeated or not.
 */
function options( values: string[] ) {
	return [ ...new Set( values ) ].map( ( value ) => ( {
		value,
		label: value,
	} ) );
}

/**
 * The table's fields.
 *
 * @param index The light index.
 */
function useFields( index: DocsIndex | null ): Field< IndexOperation >[] {
	return useMemo( () => {
		const operations = index?.operations ?? [];
		const methods = operations.map( ( item ) => item.method.toUpperCase() );

		return [
			{
				id: 'operation',
				label: __( 'Operation', 'clavis' ),
				getValue: ( { item } ) =>
					`${ item.method.toUpperCase() } ${ item.path }`,
				render: ( { item } ) => (
					<span className="clavis-operation">
						<MethodBadge method={ item.method } />{ ' ' }
						<code>{ item.path }</code>
					</span>
				),
				enableHiding: false,
				enableGlobalSearch: true,
				filterBy: false,
			},
			{
				id: 'summary',
				label: __( 'Summary', 'clavis' ),
				getValue: ( { item } ) => item.summary ?? '',
				enableGlobalSearch: true,
				enableSorting: false,
				filterBy: false,
			},
			{
				id: 'method',
				label: __( 'Method', 'clavis' ),
				getValue: ( { item } ) => item.method.toUpperCase(),
				elements: options(
					METHOD_ORDER.filter( ( method ) =>
						methods.includes( method )
					)
				),
				filterBy: { operators: [ 'isAny' ] },
				enableSorting: false,
			},
			{
				id: 'namespace',
				label: __( 'Namespace', 'clavis' ),
				elements: options(
					( index?.namespaces ?? [] ).map( ( { name } ) => name )
				).sort( ( a, b ) => a.label.localeCompare( b.label ) ),
				filterBy: { operators: [ 'isAny' ] },
			},
			{
				id: 'source',
				label: __( 'Source', 'clavis' ),
				getValue: ( { item } ) => sourceName( item.source ),
				elements: options(
					operations.map( ( item ) => sourceName( item.source ) )
				).sort( ( a, b ) => a.label.localeCompare( b.label ) ),
				filterBy: { operators: [ 'isAny' ] },
			},
			{
				id: 'names',
				label: __( 'Parameters and fields', 'clavis' ),
				getValue: ( { item } ) => item.fields,
				render: ( { item } ) => item.fields.join( ', ' ),
				enableGlobalSearch: true,
				enableSorting: false,
				filterBy: false,
			},
		];
	}, [ index ] );
}

/**
 * What screen readers are told after a search or a filter.
 *
 * @param count How many operations match.
 */
function foundMessage( count: number ): string {
	return sprintf(
		/* translators: %d: a number of operations. */
		_n( '%d operation found.', '%d operations found.', count, 'clavis' ),
		count
	);
}

/**
 * Renders the list of operations.
 *
 * @param props              Props.
 * @param props.index        The light index, or null while it loads.
 * @param props.isLoading    Whether the index is loading.
 * @param props.view         The list's view: search, filters, page.
 * @param props.onChangeView Called with the changed view.
 * @param props.onOpen       Opens an operation.
 */
export default function RoutesList( {
	index,
	isLoading,
	view,
	onChangeView,
	onOpen,
}: {
	index: DocsIndex | null;
	isLoading: boolean;
	view: View;
	onChangeView: ( view: View ) => void;
	onOpen: ( key: OperationKey ) => void;
} ) {
	const fields = useFields( index );
	const announce = useDebounce( speak, 500 );
	const show = useCallback(
		( shown: View ) =>
			filterSortAndPaginate( index?.operations ?? [], shown, fields ),
		[ index, fields ]
	);
	const { data, paginationInfo } = useMemo(
		() => show( view ),
		[ show, view ]
	);

	const changeView = ( next: View ) => {
		onChangeView( next );

		if (
			index &&
			( next.search !== view.search || next.filters !== view.filters )
		) {
			announce( foundMessage( show( next ).paginationInfo.totalItems ) );
		}
	};

	return (
		<DataViews< IndexOperation >
			data={ data }
			fields={ fields }
			view={ view }
			onChangeView={ changeView }
			paginationInfo={ paginationInfo }
			isLoading={ isLoading }
			getItemId={ ( item ) => `${ item.method } ${ item.path }` }
			defaultLayouts={ { table: {} } }
			searchLabel={ __( 'Search routes', 'clavis' ) }
			config={ { perPageSizes: [ 25, 50, 100, 200 ] } }
			renderItemLink={ ( { item, children, ...props } ) => (
				<a
					{ ...props }
					href={ urlOf( keyOf( item ) ) }
					onClick={ ( event: MouseEvent ) => {
						if (
							! event.metaKey &&
							! event.ctrlKey &&
							! event.shiftKey &&
							event.button === 0
						) {
							event.preventDefault();
							onOpen( keyOf( item ) );
						}
					} }
				>
					{ children }
				</a>
			) }
		/>
	);
}
