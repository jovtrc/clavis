/**
 * The docs screen: the light index loads first; the list shows every
 * operation, and each operation opens on its own URL with its namespace's
 * document. People who may manage options also get the settings.
 */
import { Button, Notice, Spinner } from '@wordpress/components';
import type { View } from '@wordpress/dataviews/wp';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { errorMessage, fetchIndex, forgetDocuments } from './api';
import { urlOf, useOperationLocation } from './location';
import MissingRoutes from './missing-routes';
import OperationView from './operation-view';
import RoutesList, { DEFAULT_VIEW } from './routes-list';
import ExportModal from './export/export-modal';
import SettingsModal from './settings-modal';
import type { DocsIndex } from './types';

/**
 * The index, loaded on mount, with a way to load it again.
 */
function useIndex() {
	const [ index, setIndex ] = useState< DocsIndex | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ isLoading, setIsLoading ] = useState( true );

	const load = useCallback( () => {
		setIsLoading( true );
		setError( null );
		fetchIndex()
			.then( setIndex, ( failure ) =>
				setError( errorMessage( failure ) )
			)
			.finally( () => setIsLoading( false ) );
	}, [] );

	useEffect( load, [ load ] );

	return { index, error, isLoading, load };
}

/**
 * How many operations and namespaces the docs have.
 *
 * @param props       Props.
 * @param props.index The light index.
 */
function Counts( { index }: { index: DocsIndex } ) {
	const operations = sprintf(
		/* translators: %d: a number of operations. */
		_n(
			'%d operation',
			'%d operations',
			index.operations.length,
			'clavis'
		),
		index.operations.length
	);
	const namespaces = sprintf(
		/* translators: %d: a number of namespaces. */
		_n(
			'%d namespace',
			'%d namespaces',
			index.namespaces.length,
			'clavis'
		),
		index.namespaces.length
	);

	return (
		<p className="clavis-counts">
			{ sprintf(
				/* translators: 1: the site's name, 2: a number of operations, 3: a number of namespaces. */
				__( '%1$s: %2$s in %3$s.', 'clavis' ),
				index.title,
				operations,
				namespaces
			) }
		</p>
	);
}

/**
 * Renders the docs screen.
 *
 * @param props                   Props.
 * @param props.canManageSettings Whether the user may change the settings.
 */
export default function App( {
	canManageSettings,
}: {
	canManageSettings: boolean;
} ) {
	const { index, error, isLoading, load } = useIndex();
	const [ operation, go ] = useOperationLocation();
	const [ view, setView ] = useState< View >( DEFAULT_VIEW );
	const [ isEditing, setIsEditing ] = useState( false );
	const [ isExporting, setIsExporting ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const initial = useRef( operation );
	const previous = useRef( operation );
	const list = useRef< HTMLDivElement >( null );

	useLayoutEffect( () => {
		const left = previous.current;

		previous.current = operation;
		if ( operation || ! left || ! list.current ) {
			return;
		}

		const href = urlOf( left );

		[ ...list.current.querySelectorAll( 'a' ) ]
			.find( ( anchor ) => anchor.getAttribute( 'href' ) === href )
			?.focus();
	}, [ operation ] );

	const onSaved = () => {
		setIsEditing( false );
		setSaved( true );
		forgetDocuments();
		load();
	};

	return (
		<>
			<div className="clavis-header">
				<h1 className="wp-heading-inline">
					{ __( 'API Docs', 'clavis' ) }
				</h1>
				<Button
					variant="secondary"
					size="compact"
					onClick={ () => setIsExporting( true ) }
				>
					{ __( 'Export', 'clavis' ) }
				</Button>
				{ canManageSettings && (
					<Button
						variant="secondary"
						size="compact"
						onClick={ () => setIsEditing( true ) }
					>
						{ __( 'Settings', 'clavis' ) }
					</Button>
				) }
			</div>
			<hr className="wp-header-end" />
			{ saved && (
				<Notice status="success" onRemove={ () => setSaved( false ) }>
					{ __( 'Settings saved.', 'clavis' ) }
				</Notice>
			) }
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{ label: __( 'Try again', 'clavis' ), onClick: load },
					] }
				>
					{ error }
				</Notice>
			) }
			{ operation && ! index && ! error && (
				<Spinner className="clavis-spinner" />
			) }
			{ operation && index && (
				<OperationView
					index={ index }
					operationKey={ operation }
					focusOnOpen={ operation !== initial.current }
					onBack={ () => go( null ) }
				/>
			) }
			{ ! operation && ! error && (
				<div ref={ list } className="clavis-list-page">
					{ index && <Counts index={ index } /> }
					<RoutesList
						index={ index }
						isLoading={ isLoading }
						view={ view }
						onChangeView={ setView }
						onOpen={ go }
					/>
					{ index && <MissingRoutes index={ index } /> }
				</div>
			) }
			{ isExporting && (
				<ExportModal
					namespaces={ ( index?.namespaces ?? [] ).map(
						( { name } ) => name
					) }
					initial={
						index?.operations.find(
							( item ) =>
								item.path === operation?.path &&
								item.method === operation?.method
						)?.namespace ?? ''
					}
					onClose={ () => setIsExporting( false ) }
				/>
			) }
			{ isEditing && (
				<SettingsModal
					namespaces={ ( index?.namespaces ?? [] ).map(
						( { name } ) => name
					) }
					onClose={ () => setIsEditing( false ) }
					onSaved={ onSaved }
				/>
			) }
		</>
	);
}
