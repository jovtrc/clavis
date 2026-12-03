/**
 * Schemas as tables of fields: an object's fields, a list's items, a map's
 * values, or each of a schema's alternatives.
 */
import { __, sprintf } from '@wordpress/i18n';

import {
	alternatives,
	componentName,
	fieldRows,
	hasFields,
	resolve,
	typeLabel,
} from './schema';
import type { FieldRow } from './schema';
import type { OpenApiDocument, Schema } from './types';

/**
 * A field's name with its flags.
 *
 * @param props     Props.
 * @param props.row Field.
 */
function FieldName( { row }: { row: FieldRow } ) {
	return (
		<>
			<code>{ row.name }</code>
			{ row.required && (
				<span className="clavis-flag">
					{ __( 'required', 'clavis' ) }
				</span>
			) }
			{ row.readOnly && (
				<span className="clavis-flag">
					{ __( 'read-only', 'clavis' ) }
				</span>
			) }
		</>
	);
}

/**
 * A description and the details under it.
 *
 * @param props             Props.
 * @param props.description Description.
 * @param props.details     Details, one per line.
 */
export function Description( {
	description,
	details,
}: {
	description?: string;
	details: string[];
} ) {
	return (
		<>
			{ description && <p>{ description }</p> }
			{ details.map( ( line ) => (
				<p key={ line } className="clavis-detail">
					{ line }
				</p>
			) ) }
		</>
	);
}

/**
 * Rows of fields in a table: name, type and description.
 *
 * @param props         Props.
 * @param props.rows    Fields.
 * @param props.caption What the fields belong to.
 */
export function FieldsTable( {
	rows,
	caption,
}: {
	rows: FieldRow[];
	caption: string;
} ) {
	return (
		<table className="widefat striped clavis-fields">
			<caption className="screen-reader-text">{ caption }</caption>
			<thead>
				<tr>
					<th scope="col">{ __( 'Name', 'clavis' ) }</th>
					<th scope="col">{ __( 'Type', 'clavis' ) }</th>
					<th scope="col">{ __( 'Description', 'clavis' ) }</th>
				</tr>
			</thead>
			<tbody>
				{ rows.map( ( row ) => (
					<tr key={ row.name }>
						<th
							scope="row"
							className="clavis-fields__name"
							style={ {
								paddingInlineStart: `${ 10 + row.depth * 16 }px`,
							} }
						>
							<FieldName row={ row } />
						</th>
						<td>{ row.type }</td>
						<td>
							<Description
								description={ row.description }
								details={ row.details }
							/>
						</td>
					</tr>
				) ) }
			</tbody>
		</table>
	);
}

/**
 * A schema, as far as it can be shown as fields.
 *
 * @param props          Props.
 * @param props.document OpenAPI document.
 * @param props.schema   Schema.
 * @param props.caption  What the schema describes.
 */
export default function SchemaView( {
	document,
	schema,
	caption,
}: {
	document: OpenApiDocument;
	schema: Schema;
	caption: string;
} ) {
	const resolved = resolve( document, schema );
	const name = componentName( schema );
	const items =
		typeof resolved.items === 'object' ? resolved.items : undefined;
	const values =
		typeof resolved.additionalProperties === 'object'
			? resolved.additionalProperties
			: undefined;
	const choices = alternatives( resolved );

	if ( hasFields( document, schema ) && choices.length === 0 ) {
		return (
			<>
				{ name && (
					<p className="clavis-detail">
						{ sprintf(
							/* translators: %s: a schema's name, such as wp.v2.post. */
							__( 'Schema: %s', 'clavis' ),
							name
						) }
					</p>
				) }
				<FieldsTable
					rows={ fieldRows( document, schema ) }
					caption={ caption }
				/>
			</>
		);
	}

	if ( items && hasFields( document, items ) ) {
		return (
			<>
				<p>{ __( 'A list. Each item has:', 'clavis' ) }</p>
				<SchemaView
					document={ document }
					schema={ items }
					caption={ caption }
				/>
			</>
		);
	}

	if ( values && hasFields( document, values ) ) {
		return (
			<>
				<p>
					{ __(
						'An object with a key for each item. Each item has:',
						'clavis'
					) }
				</p>
				<SchemaView
					document={ document }
					schema={ values }
					caption={ caption }
				/>
			</>
		);
	}

	if ( choices.length > 0 ) {
		return (
			<>
				<p>{ __( 'One of these:', 'clavis' ) }</p>
				<ol className="clavis-choices">
					{ choices.map( ( choice, position ) => (
						<li key={ position }>
							<SchemaView
								document={ document }
								schema={ choice }
								caption={ sprintf(
									/* translators: 1: what the schema describes, 2: the alternative's number. */
									__( '%1$s, option %2$d', 'clavis' ),
									caption,
									position + 1
								) }
							/>
						</li>
					) ) }
				</ol>
			</>
		);
	}

	return (
		<p>
			{ sprintf(
				/* translators: %s: a type, such as "string" or "array of integer". */
				__( 'Type: %s', 'clavis' ),
				typeLabel( document, schema )
			) }
		</p>
	);
}
