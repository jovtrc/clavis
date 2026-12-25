/**
 * Downloads of the docs: the OpenAPI document and a Postman collection, for
 * every route or one namespace. Both are built from the signed-in user's
 * document and hold no credentials.
 */
import { downloadBlob } from '@wordpress/blob';
import { Button, Modal, Notice, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { errorMessage, fetchDocument } from '../api';
import type { OpenApiDocument } from '../types';
import { toPostman } from './postman';

/**
 * A file name from the site's name and the namespace.
 *
 * @param title     Site name.
 * @param namespace Namespace, if one.
 * @param suffix    End of the name, with its extension.
 */
function fileName( title: string, namespace: string, suffix: string ): string {
	const slug = ( text: string ) =>
		text
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, '-' )
			.replace( /^-|-$/g, '' );

	return [ slug( title ) || 'api', slug( namespace ), suffix ]
		.filter( Boolean )
		.join( '-' );
}

/**
 * Renders the export dialog.
 *
 * @param props            Props.
 * @param props.namespaces Namespaces in the docs.
 * @param props.initial    Namespace picked at first, or '' for every route.
 * @param props.onClose    Closes the dialog.
 */
export default function ExportModal( {
	namespaces,
	initial,
	onClose,
}: {
	namespaces: string[];
	initial: string;
	onClose: () => void;
} ) {
	const [ namespace, setNamespace ] = useState( initial );
	const [ busy, setBusy ] = useState< string | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	const download = async (
		format: string,
		build: ( document: OpenApiDocument ) => unknown,
		suffix: string
	) => {
		setBusy( format );
		setError( null );

		try {
			const document = await fetchDocument( namespace || undefined );

			downloadBlob(
				fileName( document.info.title, namespace, suffix ),
				JSON.stringify( build( document ), null, 2 ),
				'application/json'
			);
		} catch ( failure ) {
			setError( errorMessage( failure ) );
		} finally {
			setBusy( null );
		}
	};

	return (
		<Modal
			title={ __( 'Export', 'clavis' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			<div className="clavis-settings">
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<SelectControl
					id="clavis-export-routes"
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Routes', 'clavis' ) }
					value={ namespace }
					options={ [
						{ value: '', label: __( 'Every namespace', 'clavis' ) },
						...[ ...namespaces ].sort().map( ( name ) => ( {
							value: name,
							label: name,
						} ) ),
					] }
					onChange={ setNamespace }
				/>
				<p className="description">
					{ __(
						'Exports hold no credentials. In Postman, fill the username and applicationPassword variables with a user and one of their Application Passwords.',
						'clavis'
					) }
				</p>
				<div className="clavis-settings__actions">
					<Button
						variant="secondary"
						isBusy={ busy === 'openapi' }
						disabled={ !! busy }
						accessibleWhenDisabled
						__next40pxDefaultSize
						onClick={ () =>
							download(
								'openapi',
								( document ) => document,
								'openapi.json'
							)
						}
					>
						{ __( 'Download OpenAPI JSON', 'clavis' ) }
					</Button>
					<Button
						variant="primary"
						isBusy={ busy === 'postman' }
						disabled={ !! busy }
						accessibleWhenDisabled
						__next40pxDefaultSize
						onClick={ () =>
							download(
								'postman',
								toPostman,
								'postman_collection.json'
							)
						}
					>
						{ __( 'Download Postman collection', 'clavis' ) }
					</Button>
				</div>
			</div>
		</Modal>
	);
}
