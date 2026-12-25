/**
 * Try it: a form built from the operation's parameters and body, sent from the
 * browser as the signed-in user or as a logged-out visitor. Writes are sent
 * only after a confirmation that shows the exact request.
 */
import { speak } from '@wordpress/a11y';
import {
	BaseControl,
	Button,
	Modal,
	Notice,
	RadioControl,
	TextareaControl,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { toCurl } from '../export/curl';
import { urlOf } from '../location';
import type { OperationKey } from '../location';
import type { Content, OpenApiDocument, Parameter } from '../types';
import { remember, remembered } from './history';
import ParameterField from './parameter-field';
import {
	describe,
	emptyValues,
	linkValues,
	prepare,
	send,
	WRITES,
} from './request';
import type { FormValues, PreparedRequest } from './request';
import ResponseView from './response-view';

/**
 * The confirmation a write needs, showing the request as it will be sent.
 *
 * @param props           Props.
 * @param props.request   Request.
 * @param props.onCancel  Closes it without sending.
 * @param props.onConfirm Sends the request.
 */
function Confirmation( {
	request,
	onCancel,
	onConfirm,
}: {
	request: PreparedRequest;
	onCancel: () => void;
	onConfirm: () => void;
} ) {
	return (
		<Modal
			title={ __( 'Send this request?', 'clavis' ) }
			onRequestClose={ onCancel }
			aria={ { describedby: 'clavis-confirmation' } }
			size="medium"
		>
			<p id="clavis-confirmation">
				{ request.as === 'user'
					? __(
							'It goes as you, and can change or delete data on this site.',
							'clavis'
						)
					: __(
							'It goes as a logged-out visitor, and can change or delete data on this site.',
							'clavis'
						) }
			</p>
			<pre
				className="clavis-raw"
				tabIndex={ 0 }
				role="region"
				aria-label={ __( 'The request', 'clavis' ) }
			>
				{ describe( request ) }
			</pre>
			<div className="clavis-settings__actions">
				<Button
					variant="tertiary"
					onClick={ onCancel }
					__next40pxDefaultSize
				>
					{ __( 'Cancel', 'clavis' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ onConfirm }
					__next40pxDefaultSize
				>
					{ sprintf(
						/* translators: %s: an HTTP method, such as DELETE. */
						__( 'Send %s', 'clavis' ),
						request.method
					) }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * The body field: JSON text, or a file for uploads.
 *
 * @param props          Props.
 * @param props.content  Schemas by media type.
 * @param props.value    JSON text.
 * @param props.onChange Called with new JSON text.
 * @param props.onFile   Called with the chosen file.
 */
function BodyField( {
	content,
	value,
	onChange,
	onFile,
}: {
	content: Content;
	value: string;
	onChange: ( value: string ) => void;
	onFile: ( file: File | null ) => void;
} ) {
	if ( content[ 'multipart/form-data' ] ) {
		return (
			<BaseControl
				__nextHasNoMarginBottom
				id="clavis-try-file"
				label={ __( 'File', 'clavis' ) }
				help={ __(
					'Sent as multipart/form-data, in the file field.',
					'clavis'
				) }
			>
				<input
					id="clavis-try-file"
					type="file"
					onChange={ ( event ) =>
						onFile( event.target.files?.[ 0 ] ?? null )
					}
				/>
			</BaseControl>
		);
	}

	return (
		<TextareaControl
			__nextHasNoMarginBottom
			className="clavis-code-field"
			label={ __( 'Body', 'clavis' ) }
			help={ __(
				'JSON, such as {"title": "Hello"}. Leave it empty to send no body.',
				'clavis'
			) }
			value={ value }
			onChange={ onChange }
			rows={ 6 }
		/>
	);
}

/**
 * A group of parameter fields.
 *
 * @param props            Props.
 * @param props.legend     Group name.
 * @param props.document   OpenAPI document.
 * @param props.parameters Parameters.
 * @param props.values     Their values.
 * @param props.onChange   Called with the new values.
 */
function ParameterGroup( {
	legend,
	document,
	parameters,
	values,
	onChange,
}: {
	legend: string;
	document: OpenApiDocument;
	parameters: Parameter[];
	values: Record< string, string >;
	onChange: ( values: Record< string, string > ) => void;
} ) {
	if ( parameters.length === 0 ) {
		return null;
	}

	return (
		<fieldset className="clavis-try__group">
			<BaseControl.VisualLabel as="legend">
				{ legend }
			</BaseControl.VisualLabel>
			<div className="clavis-try__fields">
				{ parameters.map( ( parameter ) => (
					<ParameterField
						key={ parameter.name }
						document={ document }
						parameter={ parameter }
						value={ values[ parameter.name ] ?? '' }
						onChange={ ( value ) =>
							onChange( { ...values, [ parameter.name ]: value } )
						}
					/>
				) ) }
			</div>
		</fieldset>
	);
}

/**
 * Renders Try it for one operation.
 *
 * @param props               Props.
 * @param props.document      OpenAPI document of its namespace.
 * @param props.operationKey  The operation.
 * @param props.parameters    Its parameters.
 * @param props.body          Its request body's media types, if it takes one.
 * @param props.initialValues Values a link filled in.
 */
export default function TryIt( {
	document,
	operationKey,
	parameters,
	body,
	initialValues,
}: {
	document: OpenApiDocument;
	operationKey: OperationKey;
	parameters: Parameter[];
	body?: Content;
	initialValues: FormValues | null;
} ) {
	const key = `${ operationKey.method } ${ operationKey.path }`;
	const method = operationKey.method.toUpperCase();
	const [ values, setValues ] = useState( initialValues ?? emptyValues() );
	const [ file, setFile ] = useState< File | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ pending, setPending ] = useState< PreparedRequest | null >( null );
	const [ isSending, setIsSending ] = useState( false );
	const [ results, setResults ] = useState( () => remembered( key ) );
	const [ copied, setCopied ] = useState( false );
	const link = `${ urlOf( operationKey ) }&try=${ encodeURIComponent( linkValues( values ) ) }`;
	const copyRef = useCopyToClipboard( link, () => {
		setCopied( true );
		speak( __( 'Link copied', 'clavis' ) );
	} );
	const [ copiedCurl, setCopiedCurl ] = useState( false );
	const curlText = useRef( '' );
	const curl = () => {
		setError( null );

		try {
			curlText.current = toCurl(
				prepare( {
					document,
					path: operationKey.path,
					method,
					parameters,
					values: { ...values, as: 'visitor' },
					file,
				} ),
				values.as === 'user'
			);
		} catch ( failure ) {
			curlText.current = '';
			setError(
				failure instanceof Error ? failure.message : String( failure )
			);
		}

		return curlText.current;
	};
	const curlRef = useCopyToClipboard( curl, () => {
		setCopiedCurl( curlText.current !== '' );
		if ( curlText.current !== '' ) {
			speak( __( 'cURL copied', 'clavis' ) );
		}
	} );
	const update = ( changes: Partial< FormValues > ) => {
		setCopied( false );
		setCopiedCurl( false );
		setValues( { ...values, ...changes } );
	};

	const run = async ( request: PreparedRequest ) => {
		setPending( null );
		setIsSending( true );

		try {
			const result = await send( request );

			setResults( remember( key, result ) );
			speak(
				sprintf(
					/* translators: 1: an HTTP status code, 2: its text. */
					__( 'Response: %1$d %2$s', 'clavis' ),
					result.status,
					result.statusText
				)
			);
		} catch ( failure ) {
			setError(
				failure instanceof Error ? failure.message : String( failure )
			);
		} finally {
			setIsSending( false );
		}
	};

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		setError( null );

		try {
			const request = prepare( {
				document,
				path: operationKey.path,
				method,
				parameters,
				values,
				file,
			} );

			if ( WRITES.includes( request.method ) ) {
				setPending( request );
			} else {
				run( request );
			}
		} catch ( failure ) {
			setError(
				failure instanceof Error ? failure.message : String( failure )
			);
		}
	};

	return (
		<div className="clavis-try">
			<form onSubmit={ submit } className="clavis-try__form">
				<RadioControl
					label={ __( 'Send as', 'clavis' ) }
					selected={ values.as }
					options={ [
						{
							value: 'user',
							label: __( 'You, signed in', 'clavis' ),
						},
						{
							value: 'visitor',
							label: __( 'A logged-out visitor', 'clavis' ),
						},
					] }
					onChange={ ( as ) =>
						update( { as: as === 'visitor' ? 'visitor' : 'user' } )
					}
				/>
				<ParameterGroup
					legend={ __( 'Path parameters', 'clavis' ) }
					document={ document }
					parameters={ parameters.filter(
						( item ) => item.in === 'path'
					) }
					values={ values.path }
					onChange={ ( path ) => update( { path } ) }
				/>
				<ParameterGroup
					legend={ __( 'Query parameters', 'clavis' ) }
					document={ document }
					parameters={ parameters.filter(
						( item ) => item.in === 'query'
					) }
					values={ values.query }
					onChange={ ( query ) => update( { query } ) }
				/>
				{ body && (
					<BodyField
						content={ body }
						value={ values.body }
						onChange={ ( text ) => update( { body: text } ) }
						onFile={ setFile }
					/>
				) }
				<TextareaControl
					__nextHasNoMarginBottom
					className="clavis-code-field"
					label={ __( 'Headers', 'clavis' ) }
					help={ __(
						'One per line, such as Accept-Language: pt-BR.',
						'clavis'
					) }
					value={ values.headers }
					onChange={ ( headers ) => update( { headers } ) }
					rows={ 2 }
				/>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<div className="clavis-try__actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ isSending }
						disabled={ isSending }
						accessibleWhenDisabled
						__next40pxDefaultSize
					>
						{ sprintf(
							/* translators: %s: an HTTP method, such as GET. */
							__( 'Send %s', 'clavis' ),
							method
						) }
					</Button>
					<Button
						variant="tertiary"
						ref={ copyRef }
						__next40pxDefaultSize
					>
						{ copied
							? __( 'Link copied', 'clavis' )
							: __( 'Copy a link with these values', 'clavis' ) }
					</Button>
					<Button
						variant="tertiary"
						ref={ curlRef }
						__next40pxDefaultSize
					>
						{ copiedCurl
							? __( 'cURL copied', 'clavis' )
							: __( 'Copy as cURL', 'clavis' ) }
					</Button>
				</div>
				<p className="description">
					{ WRITES.includes( method )
						? __(
								'You’ll see the exact request and confirm it before it’s sent. The cURL command signs in with placeholders for a username and an Application Password.',
								'clavis'
							)
						: __(
								'The cURL command signs in with placeholders for a username and an Application Password.',
								'clavis'
							) }
				</p>
			</form>
			{ pending && (
				<Confirmation
					request={ pending }
					onCancel={ () => setPending( null ) }
					onConfirm={ () => run( pending ) }
				/>
			) }
			{ results.length > 0 && <ResponseView results={ results } /> }
		</div>
	);
}
