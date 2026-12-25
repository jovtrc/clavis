/**
 * What the docs leave out: namespaces to hide, and paths to allow or deny by
 * pattern. Saved through `wp/v2/settings`, so only people who may manage
 * options see it.
 */
import {
	BaseControl,
	Button,
	CheckboxControl,
	Modal,
	Notice,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { errorMessage, fetchSettings, saveSettings } from './api';
import type { Settings } from './api';
import Loading from './loading';

/**
 * A list as text, one item per line.
 *
 * @param items Items.
 */
function lines( items: string[] ): string {
	return items.join( '\n' );
}

/**
 * Text as a list: one item per line, empty lines left out.
 *
 * @param text Text.
 */
function list( text: string ): string[] {
	return text
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean );
}

/**
 * The form, once the settings are loaded.
 *
 * @param props            Props.
 * @param props.settings   Saved settings.
 * @param props.namespaces Namespaces in the docs.
 * @param props.onClose    Closes the dialog.
 * @param props.onSaved    Called after saving.
 */
function SettingsForm( {
	settings,
	namespaces,
	onClose,
	onSaved,
}: {
	settings: Settings;
	namespaces: string[];
	onClose: () => void;
	onSaved: () => void;
} ) {
	const [ hidden, setHidden ] = useState( settings.hidden_namespaces );
	const [ allowed, setAllowed ] = useState( lines( settings.allowed_paths ) );
	const [ denied, setDenied ] = useState( lines( settings.denied_paths ) );
	const [ error, setError ] = useState< string | null >( null );
	const [ isSaving, setIsSaving ] = useState( false );
	const all = [
		...new Set( [ ...namespaces, ...settings.hidden_namespaces ] ),
	].sort();

	const save = async ( event: FormEvent ) => {
		event.preventDefault();
		setIsSaving( true );
		setError( null );

		try {
			await saveSettings( {
				hidden_namespaces: hidden,
				allowed_paths: list( allowed ),
				denied_paths: list( denied ),
			} );
			onSaved();
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setIsSaving( false );
		}
	};

	return (
		<form onSubmit={ save } className="clavis-settings">
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<fieldset>
				<BaseControl.VisualLabel as="legend">
					{ __( 'Namespaces', 'clavis' ) }
				</BaseControl.VisualLabel>
				<p className="description">
					{ __(
						'Unchecked namespaces are left out of the docs.',
						'clavis'
					) }
				</p>
				<div className="clavis-settings__namespaces">
					{ all.map( ( name ) => (
						<CheckboxControl
							key={ name }
							__nextHasNoMarginBottom
							label={ name }
							checked={ ! hidden.includes( name ) }
							onChange={ ( shown ) =>
								setHidden(
									shown
										? hidden.filter(
												( item ) => item !== name
											)
										: [ ...hidden, name ]
								)
							}
						/>
					) ) }
				</div>
			</fieldset>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Only paths like', 'clavis' ) }
				help={ __(
					'One pattern per line, such as wp/v2/*, where * matches any text. When there are any, only paths that match one are kept.',
					'clavis'
				) }
				value={ allowed }
				onChange={ setAllowed }
				rows={ 3 }
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Leave out paths like', 'clavis' ) }
				help={ __(
					'One pattern per line, such as wp/v2/users*. Paths that match one are left out, even if they match the patterns above.',
					'clavis'
				) }
				value={ denied }
				onChange={ setDenied }
				rows={ 3 }
			/>
			<p className="description">
				{ __(
					'Routes hidden from the REST index are never shown.',
					'clavis'
				) }
			</p>
			<div className="clavis-settings__actions">
				<Button
					variant="tertiary"
					onClick={ onClose }
					__next40pxDefaultSize
				>
					{ __( 'Cancel', 'clavis' ) }
				</Button>
				<Button
					variant="primary"
					type="submit"
					isBusy={ isSaving }
					accessibleWhenDisabled
					disabled={ isSaving }
					__next40pxDefaultSize
				>
					{ __( 'Save', 'clavis' ) }
				</Button>
			</div>
		</form>
	);
}

/**
 * Renders the settings dialog.
 *
 * @param props            Props.
 * @param props.namespaces Namespaces in the docs.
 * @param props.onClose    Closes the dialog.
 * @param props.onSaved    Called after saving.
 */
export default function SettingsModal( {
	namespaces,
	onClose,
	onSaved,
}: {
	namespaces: string[];
	onClose: () => void;
	onSaved: () => void;
} ) {
	const [ settings, setSettings ] = useState< Settings | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	useEffect( () => {
		fetchSettings().then( setSettings, ( failure ) =>
			setError( errorMessage( failure ) )
		);
	}, [] );

	return (
		<Modal
			title={ __( 'Settings', 'clavis' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! settings && ! error && <Loading /> }
			{ settings && (
				<SettingsForm
					settings={ settings }
					namespaces={ namespaces }
					onClose={ onClose }
					onSaved={ onSaved }
				/>
			) }
		</Modal>
	);
}
