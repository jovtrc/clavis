/**
 * The spinner for a part of the screen that's loading, with text for screen
 * readers, which the spinner alone doesn't have.
 */
import { Spinner, VisuallyHidden } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Renders the spinner and its text.
 */
export default function Loading() {
	return (
		<div className="clavis-loading">
			<Spinner />
			<VisuallyHidden>{ __( 'Loading…', 'clavis' ) }</VisuallyHidden>
		</div>
	);
}
