/**
 * One operation's page: what it does, where it comes from, how to sign in, its
 * parameters, request body and responses, and what couldn't be described.
 */
import { Button, Notice, Panel, TabPanel } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { arrowLeft, chevronDown, chevronUp } from '@wordpress/icons';
import { getQueryArg } from '@wordpress/url';
import type { MouseEvent, ReactNode } from 'react';

import { errorMessage, fetchNamespace } from './api';
import Loading from './loading';
import MethodBadge from './method-badge';
import { urlOf } from './location';
import type { OperationKey } from './location';
import { problemMessage } from './problems';
import { sourceName } from './routes-list';
import { details, resolve, typeLabel } from './schema';
import SchemaView, { Description } from './schema-view';
import { valuesFrom } from './try-it/request';
import TryIt from './try-it/try-it';
import type {
	DocsIndex,
	Header,
	IndexOperation,
	OpenApiDocument,
	Operation,
	Parameter,
	RequestBody,
	Response,
	Source,
} from './types';

/**
 * A titled part of the page.
 *
 * @param props          Props.
 * @param props.id       Heading ID.
 * @param props.title    Heading.
 * @param props.children Content.
 */
function Section( {
	id,
	title,
	children,
}: {
	id: string;
	title: string;
	children: ReactNode;
} ) {
	return (
		<section className="clavis-section" aria-labelledby={ id }>
			<h3 id={ id }>{ title }</h3>
			{ children }
		</section>
	);
}

/**
 * Where an operation's code comes from, in words.
 *
 * @param source Source, if known.
 */
function sourceLabel( source: Source | null ): string {
	switch ( source?.type ) {
		case 'plugin':
			return sprintf(
				/* translators: %s: a plugin's name. */
				__( 'Plugin: %s', 'clavis' ),
				source.name
			);
		case 'mu-plugin':
			return sprintf(
				/* translators: %s: a must-use plugin's name. */
				__( 'Must-use plugin: %s', 'clavis' ),
				source.name
			);
		case 'theme':
			return sprintf(
				/* translators: %s: a theme's name. */
				__( 'Theme: %s', 'clavis' ),
				source.name
			);
		default:
			return sourceName( source );
	}
}

/**
 * The operation's facts: namespace, source, route regex and operation ID.
 *
 * @param props       Props.
 * @param props.entry Operation in the index.
 */
function Facts( { entry }: { entry: IndexOperation } ) {
	const facts: [ string, ReactNode ][] = [
		[ __( 'Namespace', 'clavis' ), entry.namespace ],
		[ __( 'Source', 'clavis' ), sourceLabel( entry.source ) ],
		[ __( 'Route', 'clavis' ), <code key="route">{ entry.route }</code> ],
		[
			__( 'Operation ID', 'clavis' ),
			<code key="id">{ entry.operationId }</code>,
		],
	];

	return (
		<dl className="clavis-facts">
			{ facts.map( ( [ term, value ] ) => (
				<div key={ term }>
					<dt>{ term }</dt>
					<dd>{ value }</dd>
				</div>
			) ) }
		</dl>
	);
}

/**
 * What couldn't be described exactly about the operation's route.
 *
 * @param props       Props.
 * @param props.index The light index.
 * @param props.entry Operation in the index.
 */
function Problems( {
	index,
	entry,
}: {
	index: DocsIndex;
	entry: IndexOperation;
} ) {
	const problems = index.problems.filter(
		( problem ) => problem.route === entry.route
	);

	if ( problems.length === 0 ) {
		return null;
	}

	return (
		<Notice
			status="warning"
			isDismissible={ false }
			spokenMessage={ null }
			className="clavis-problems"
		>
			<p>
				{ __(
					'Some of this route couldn’t be described exactly:',
					'clavis'
				) }
			</p>
			<ul>
				{ problems.map( ( problem, position ) => (
					<li key={ position }>
						{ problemMessage( problem ) }
						{ problem.path && (
							<>
								{ ' ' }
								<code>{ problem.path }</code>
							</>
						) }
					</li>
				) ) }
			</ul>
		</Notice>
	);
}

/**
 * How to sign in for the operation.
 *
 * @param props           Props.
 * @param props.document  OpenAPI document.
 * @param props.operation Operation.
 */
function Authorization( {
	document,
	operation,
}: {
	document: OpenApiDocument;
	operation: Operation;
} ) {
	if ( operation[ 'x-wp-open' ] ) {
		return (
			<p>
				{ __(
					'None. Anyone can call this route, signed in or not.',
					'clavis'
				) }
			</p>
		);
	}

	const labels: Record< string, string > = {
		cookieNonce: __(
			'Cookie and nonce: the signed-in user’s cookie, with a REST nonce in the X-WP-Nonce header.',
			'clavis'
		),
		applicationPassword: __(
			'Application Password: HTTP Basic, with a username and one of their Application Passwords.',
			'clavis'
		),
	};
	const schemes = ( operation.security ?? document.security ?? [] ).flatMap(
		Object.keys
	);

	return (
		<>
			<p>
				{ __(
					'A signed-in user who may do what the route does, with one of:',
					'clavis'
				) }
			</p>
			<ul className="clavis-list">
				{ [ ...new Set( schemes ) ].map( ( scheme ) => (
					<li key={ scheme }>{ labels[ scheme ] ?? scheme }</li>
				) ) }
			</ul>
		</>
	);
}

/**
 * Notes on how a parameter is sent.
 *
 * @param parameter Parameter.
 */
function parameterNotes( parameter: Parameter ): string[] {
	const notes: string[] = [];

	if ( parameter[ 'x-wp-allow-slash' ] ) {
		notes.push(
			__( 'May contain slashes, which are sent as they are.', 'clavis' )
		);
	}
	if ( parameter.style === 'form' && parameter.explode === false ) {
		notes.push(
			__( 'Several values are sent separated by commas.', 'clavis' )
		);
	}
	if ( parameter.style === 'deepObject' ) {
		notes.push( __( 'Sent as name[key]=value.', 'clavis' ) );
	}

	return notes;
}

/**
 * The operation's path and query parameters.
 *
 * @param props            Props.
 * @param props.document   OpenAPI document.
 * @param props.parameters Parameters.
 */
function Parameters( {
	document,
	parameters,
}: {
	document: OpenApiDocument;
	parameters: Parameter[];
} ) {
	if ( parameters.length === 0 ) {
		return <p>{ __( 'None.', 'clavis' ) }</p>;
	}

	const places: Record< string, string > = {
		path: __( 'path', 'clavis' ),
		query: __( 'query', 'clavis' ),
		header: __( 'header', 'clavis' ),
		cookie: __( 'cookie', 'clavis' ),
	};

	return (
		<table className="widefat striped clavis-fields">
			<caption className="screen-reader-text">
				{ __( 'Parameters', 'clavis' ) }
			</caption>
			<thead>
				<tr>
					<th scope="col">{ __( 'Name', 'clavis' ) }</th>
					<th scope="col">{ __( 'In', 'clavis' ) }</th>
					<th scope="col">{ __( 'Type', 'clavis' ) }</th>
					<th scope="col">{ __( 'Description', 'clavis' ) }</th>
				</tr>
			</thead>
			<tbody>
				{ parameters.map( ( parameter ) => (
					<tr key={ `${ parameter.in } ${ parameter.name }` }>
						<th scope="row" className="clavis-fields__name">
							<code>{ parameter.name }</code>
							{ parameter.required && (
								<span className="clavis-flag">
									{ __( 'required', 'clavis' ) }
								</span>
							) }
						</th>
						<td>{ places[ parameter.in ] ?? parameter.in }</td>
						<td>{ typeLabel( document, parameter.schema ) }</td>
						<td>
							<Description
								description={
									parameter.description ??
									parameter.schema?.description
								}
								details={ [
									...details( document, parameter.schema ),
									...parameterNotes( parameter ),
								] }
							/>
						</td>
					</tr>
				) ) }
			</tbody>
		</table>
	);
}

/**
 * Each media type of a body with its schema.
 *
 * @param props          Props.
 * @param props.document OpenAPI document.
 * @param props.content  Schemas by media type.
 * @param props.caption  What the body is.
 * @param props.empty    What to say when there's none.
 */
function Body( {
	document,
	content,
	caption,
	empty,
}: {
	document: OpenApiDocument;
	content: Response[ 'content' ];
	caption: string;
	empty: string;
} ) {
	const entries = Object.entries( content ?? {} );

	if ( entries.length === 0 ) {
		return <p>{ empty }</p>;
	}

	return (
		<>
			{ entries.map( ( [ type, media ] ) => (
				<div key={ type } className="clavis-body">
					<p className="clavis-detail">
						{ sprintf(
							/* translators: %s: a media type, such as application/json. */
							__( 'Content type: %s', 'clavis' ),
							type
						) }
					</p>
					{ media.schema ? (
						<SchemaView
							document={ document }
							schema={ media.schema }
							caption={ caption }
						/>
					) : (
						<p>{ empty }</p>
					) }
				</div>
			) ) }
		</>
	);
}

/**
 * A response that opens and closes under its heading. Core's `PanelBody` always
 * has a level 2 heading, which would come after the section's level 3.
 *
 * @param props             Props.
 * @param props.title       Status code and description.
 * @param props.initialOpen Whether it starts open.
 * @param props.children    Content.
 */
function ResponsePanel( {
	title,
	initialOpen,
	children,
}: {
	title: string;
	initialOpen: boolean;
	children: ReactNode;
} ) {
	const [ isOpen, setIsOpen ] = useState( initialOpen );

	return (
		<div className="clavis-response">
			<h4 className="clavis-response__title">
				<Button
					__next40pxDefaultSize
					aria-expanded={ isOpen }
					icon={ isOpen ? chevronUp : chevronDown }
					iconPosition="right"
					onClick={ () => setIsOpen( ! isOpen ) }
				>
					{ title }
				</Button>
			</h4>
			{ isOpen && (
				<div className="clavis-response__content">{ children }</div>
			) }
		</div>
	);
}

/**
 * Each response, the successful ones open.
 *
 * @param props           Props.
 * @param props.document  OpenAPI document.
 * @param props.operation Operation.
 */
function Responses( {
	document,
	operation,
}: {
	document: OpenApiDocument;
	operation: Operation;
} ) {
	return (
		<Panel className="clavis-responses">
			{ Object.entries( operation.responses ).map(
				( [ status, value ] ) => {
					const response = resolve< Response >( document, value );
					const headers = Object.entries( response.headers ?? {} );
					const caption = sprintf(
						/* translators: %s: an HTTP status code. */
						__( 'Response %s', 'clavis' ),
						status
					);

					return (
						<ResponsePanel
							key={ status }
							title={ `${ status } ${ response.description }` }
							initialOpen={ status.startsWith( '2' ) }
						>
							<Body
								document={ document }
								content={ response.content }
								caption={ caption }
								empty={ __(
									'The response isn’t described: the route has no schema.',
									'clavis'
								) }
							/>
							{ headers.length > 0 && (
								<>
									<h5>{ __( 'Headers', 'clavis' ) }</h5>
									<ul className="clavis-list">
										{ headers.map( ( [ name, header ] ) => (
											<li key={ name }>
												<code>{ name }</code>{ ' ' }
												{
													resolve< Header >(
														document,
														header
													).description
												}
											</li>
										) ) }
									</ul>
								</>
							) }
						</ResponsePanel>
					);
				}
			) }
		</Panel>
	);
}

/**
 * The parameters of the path and the operation, resolved, path ones first.
 *
 * @param document  OpenAPI document.
 * @param path      OpenAPI path.
 * @param operation Operation.
 */
function parametersOf(
	document: OpenApiDocument,
	path: string,
	operation: Operation
): Parameter[] {
	return [
		...( document.paths[ path ]?.parameters ?? [] ),
		...( operation.parameters ?? [] ),
	].map( ( parameter ) => resolve< Parameter >( document, parameter ) );
}

/**
 * The operation's details, once its namespace's document is loaded.
 *
 * @param props          Props.
 * @param props.document OpenAPI document of its namespace.
 * @param props.entry    Operation in the index.
 */
function Details( {
	document,
	entry,
}: {
	document: OpenApiDocument;
	entry: IndexOperation;
} ) {
	const operation = document.paths[ entry.path ]?.[ entry.method ] as
		Operation | undefined;

	if ( ! operation || Array.isArray( operation ) ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ __(
					'This operation is no longer in the docs. Reload the page to see the current routes.',
					'clavis'
				) }
			</Notice>
		);
	}

	const body =
		operation.requestBody &&
		resolve< RequestBody >( document, operation.requestBody );
	const parameters = parametersOf( document, entry.path, operation );
	const linked = valuesFrom( getQueryArg( window.location.href, 'try' ) );

	return (
		<TabPanel
			key={ `${ entry.method } ${ entry.path }` }
			className="clavis-tabs"
			initialTabName={ linked ? 'try' : 'docs' }
			tabs={ [
				{ name: 'docs', title: __( 'Docs', 'clavis' ) },
				{ name: 'try', title: __( 'Try it', 'clavis' ) },
			] }
		>
			{ ( tab ) =>
				tab.name === 'try' ? (
					<div className="clavis-tabs__panel">
						<TryIt
							document={ document }
							operationKey={ {
								path: entry.path,
								method: entry.method,
							} }
							parameters={ parameters }
							body={ body?.content }
							initialValues={ linked }
						/>
					</div>
				) : (
					<div className="clavis-tabs__panel">
						<Section
							id="clavis-authorization"
							title={ __( 'Authorization', 'clavis' ) }
						>
							<Authorization
								document={ document }
								operation={ operation }
							/>
						</Section>
						<Section
							id="clavis-parameters"
							title={ __( 'Parameters', 'clavis' ) }
						>
							<Parameters
								document={ document }
								parameters={ parameters }
							/>
						</Section>
						{ body && (
							<Section
								id="clavis-request-body"
								title={ __( 'Request body', 'clavis' ) }
							>
								{ body.required && (
									<p>{ __( 'Required.', 'clavis' ) }</p>
								) }
								<Body
									document={ document }
									content={ body.content }
									caption={ __( 'Request body', 'clavis' ) }
									empty={ __( 'Not described.', 'clavis' ) }
								/>
							</Section>
						) }
						<Section
							id="clavis-responses"
							title={ __( 'Responses', 'clavis' ) }
						>
							<Responses
								document={ document }
								operation={ operation }
							/>
						</Section>
					</div>
				)
			}
		</TabPanel>
	);
}

/**
 * Loads the operation's namespace and shows its details.
 *
 * @param props       Props.
 * @param props.entry Operation in the index.
 */
function NamespaceDetails( { entry }: { entry: IndexOperation } ) {
	const [ state, setState ] = useState< {
		document?: OpenApiDocument;
		error?: string;
	} >( {} );

	useEffect( () => {
		let active = true;

		setState( {} );
		fetchNamespace( entry.namespace ).then(
			( document ) => active && setState( { document } ),
			( error ) => active && setState( { error: errorMessage( error ) } )
		);

		return () => {
			active = false;
		};
	}, [ entry.namespace ] );

	if ( state.error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ state.error }
			</Notice>
		);
	}

	if ( ! state.document ) {
		return <Loading />;
	}

	return <Details document={ state.document } entry={ entry } />;
}

/**
 * A link back to the list.
 *
 * @param props        Props.
 * @param props.onBack Goes back to the list.
 */
function BackLink( { onBack }: { onBack: () => void } ) {
	return (
		<Button
			variant="tertiary"
			icon={ arrowLeft }
			href={ urlOf( null ) }
			onClick={ ( event: MouseEvent ) => {
				event.preventDefault();
				onBack();
			} }
			className="clavis-back"
		>
			{ __( 'All routes', 'clavis' ) }
		</Button>
	);
}

/**
 * Renders the operation's page.
 *
 * @param props              Props.
 * @param props.index        The light index.
 * @param props.operationKey The operation.
 * @param props.focusOnOpen  Whether to move focus to its heading.
 * @param props.onBack       Goes back to the list.
 */
export default function OperationView( {
	index,
	operationKey,
	focusOnOpen,
	onBack,
}: {
	index: DocsIndex;
	operationKey: OperationKey;
	focusOnOpen: boolean;
	onBack: () => void;
} ) {
	const heading = useRef< HTMLHeadingElement >( null );
	const entry = index.operations.find(
		( item ) =>
			item.path === operationKey.path &&
			item.method === operationKey.method
	);
	const label = `${ operationKey.method.toUpperCase() } ${ operationKey.path }`;

	useEffect( () => {
		const title = window.document.title;

		window.document.title = `${ label } ‹ ${ title }`;
		if ( focusOnOpen ) {
			heading.current?.focus();
		}

		return () => {
			window.document.title = title;
		};
	}, [ label, focusOnOpen ] );

	if ( ! entry ) {
		return (
			<div className="clavis-operation-page">
				<BackLink onBack={ onBack } />
				<h2 ref={ heading } tabIndex={ -1 }>
					{ label }
				</h2>
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'This operation isn’t in the docs. Its route may be gone, or hidden by the settings.',
						'clavis'
					) }
				</Notice>
			</div>
		);
	}

	return (
		<div className="clavis-operation-page">
			<BackLink onBack={ onBack } />
			<h2
				ref={ heading }
				tabIndex={ -1 }
				className="clavis-operation-title"
			>
				<MethodBadge method={ entry.method } />{ ' ' }
				<code>{ entry.path }</code>
			</h2>
			{ entry.summary && (
				<p className="clavis-summary">{ entry.summary }</p>
			) }
			<Facts entry={ entry } />
			<Problems index={ index } entry={ entry } />
			<NamespaceDetails entry={ entry } />
		</div>
	);
}
