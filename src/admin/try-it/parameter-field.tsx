/**
 * A form field for one parameter, picked by its schema: a choice for booleans
 * and allowed values, a JSON box for objects, text for the rest.
 */
import {
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { resolve } from '../schema';
import type { OpenApiDocument, Parameter } from '../types';

/**
 * The field's label: the name, and whether it's required.
 *
 * @param parameter Parameter.
 */
function labelOf( parameter: Parameter ): string {
	return parameter.required
		? sprintf(
				/* translators: %s: a parameter's name. */
				__( '%s (required)', 'clavis' ),
				parameter.name
			)
		: parameter.name;
}

/**
 * Renders the field.
 *
 * @param props           Props.
 * @param props.document  OpenAPI document.
 * @param props.parameter Parameter.
 * @param props.value     Its value.
 * @param props.onChange  Called with the new value.
 */
export default function ParameterField( {
	document,
	parameter,
	value,
	onChange,
}: {
	document: OpenApiDocument;
	parameter: Parameter;
	value: string;
	onChange: ( value: string ) => void;
} ) {
	const schema = resolve( document, parameter.schema ?? {} );
	const items =
		typeof schema.items === 'object'
			? resolve( document, schema.items )
			: undefined;
	const label = labelOf( parameter );
	const description = parameter.description ?? schema.description;
	const choices = schema.type === 'boolean' ? [ true, false ] : schema.enum;
	const common = {
		__nextHasNoMarginBottom: true,
		label,
		value,
		onChange,
	};

	if ( choices && schema.type !== 'array' ) {
		return (
			<SelectControl
				{ ...common }
				__next40pxDefaultSize
				help={ description }
				options={ [
					{ value: '', label: __( '(not sent)', 'clavis' ) },
					...choices.map( ( choice ) => ( {
						value: String( choice ),
						label: String( choice ),
					} ) ),
				] }
			/>
		);
	}

	if ( parameter.style === 'deepObject' || schema.type === 'object' ) {
		return (
			<TextareaControl
				{ ...common }
				rows={ 2 }
				help={ [ description, __( 'A JSON object.', 'clavis' ) ]
					.filter( Boolean )
					.join( ' ' ) }
			/>
		);
	}

	const listHelp =
		schema.type === 'array'
			? [
					__( 'Separate values with commas.', 'clavis' ),
					items?.enum &&
						sprintf(
							/* translators: %s: the allowed values, separated by commas. */
							__( 'Allowed: %s', 'clavis' ),
							items.enum.join( ', ' )
						),
				]
					.filter( Boolean )
					.join( ' ' )
			: '';

	return (
		<TextControl
			{ ...common }
			__next40pxDefaultSize
			type={
				[ 'integer', 'number' ].includes( String( schema.type ) )
					? 'number'
					: 'text'
			}
			placeholder={
				schema.default === undefined
					? undefined
					: String( schema.default )
			}
			help={ [ description, listHelp ].filter( Boolean ).join( ' ' ) }
		/>
	);
}
