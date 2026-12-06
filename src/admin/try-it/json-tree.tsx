/**
 * A JSON value as a tree of disclosure widgets, with search: matching values
 * show as a flat list of their paths.
 */
import { SearchControl } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

const MATCH_LIMIT = 200;

/**
 * A leaf of the tree: a value that isn't an object or a list.
 */
interface Leaf {
	path: string;
	value: unknown;
}

/**
 * Whether a value has children.
 *
 * @param value Value.
 */
function isBranch( value: unknown ): value is object {
	return !! value && typeof value === 'object';
}

/**
 * A value's children, as name and value.
 *
 * @param value Object or list.
 */
function children( value: object ): [ string, unknown ][] {
	return Array.isArray( value )
		? value.map( ( item, index ) => [ String( index ), item ] )
		: Object.entries( value );
}

/**
 * Every leaf, with its path (`0.title.rendered`).
 *
 * @param value  Value.
 * @param prefix Path so far.
 */
function leaves( value: unknown, prefix = '' ): Leaf[] {
	if ( ! isBranch( value ) ) {
		return [ { path: prefix, value } ];
	}

	return children( value ).flatMap( ( [ name, item ] ) =>
		leaves( item, prefix ? `${ prefix }.${ name }` : name )
	);
}

/**
 * A leaf's value, as JSON.
 *
 * @param props       Props.
 * @param props.value Value.
 */
function Scalar( { value }: { value: unknown } ) {
	const type = value === null ? 'null' : typeof value;

	return (
		<span className={ `clavis-json__value clavis-json__value--${ type }` }>
			{ JSON.stringify( value ) }
		</span>
	);
}

/**
 * One node and, once opened, its children.
 *
 * @param props       Props.
 * @param props.name  Its key or index.
 * @param props.value Its value.
 * @param props.open  Whether it starts open.
 */
function Node( {
	name,
	value,
	open: startOpen = false,
}: {
	name: string;
	value: unknown;
	open?: boolean;
} ) {
	const [ open, setOpen ] = useState( startOpen );

	if ( ! isBranch( value ) ) {
		return (
			<>
				<span className="clavis-json__key">{ name }:</span>{ ' ' }
				<Scalar value={ value } />
			</>
		);
	}

	const entries = children( value );

	return (
		<details
			open={ open }
			onToggle={ ( event ) => setOpen( event.currentTarget.open ) }
		>
			<summary>
				<span className="clavis-json__key">{ name }</span>{ ' ' }
				<span className="clavis-json__count">
					{ Array.isArray( value )
						? sprintf(
								/* translators: %d: a number of items. */
								_n(
									'%d item',
									'%d items',
									entries.length,
									'clavis'
								),
								entries.length
							)
						: sprintf(
								/* translators: %d: a number of fields. */
								_n(
									'%d field',
									'%d fields',
									entries.length,
									'clavis'
								),
								entries.length
							) }
				</span>
			</summary>
			{ open && (
				<ul>
					{ entries.map( ( [ key, item ] ) => (
						<li key={ key }>
							<Node name={ key } value={ item } />
						</li>
					) ) }
				</ul>
			) }
		</details>
	);
}

/**
 * Renders the tree and its search.
 *
 * @param props       Props.
 * @param props.value JSON value.
 */
export default function JsonTree( { value }: { value: unknown } ) {
	const [ search, setSearch ] = useState( '' );
	const term = search.trim().toLowerCase();
	const matches = useMemo(
		() =>
			term
				? leaves( value ).filter(
						( leaf ) =>
							leaf.path.toLowerCase().includes( term ) ||
							JSON.stringify( leaf.value )
								.toLowerCase()
								.includes( term )
					)
				: [],
		[ value, term ]
	);

	return (
		<div className="clavis-json">
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search the response', 'clavis' ) }
				value={ search }
				onChange={ setSearch }
			/>
			{ term ? (
				<>
					<p className="clavis-detail" role="status">
						{ sprintf(
							/* translators: %d: a number of values. */
							_n(
								'%d match',
								'%d matches',
								matches.length,
								'clavis'
							),
							matches.length
						) }
					</p>
					<ul className="clavis-json__matches">
						{ matches.slice( 0, MATCH_LIMIT ).map( ( leaf ) => (
							<li key={ leaf.path }>
								<span className="clavis-json__key">
									{ leaf.path || '—' }:
								</span>{ ' ' }
								<Scalar value={ leaf.value } />
							</li>
						) ) }
					</ul>
				</>
			) : (
				<div className="clavis-json__tree">
					<Node
						name={ __( 'Response', 'clavis' ) }
						value={ value }
						open
					/>
				</div>
			) }
		</div>
	);
}
