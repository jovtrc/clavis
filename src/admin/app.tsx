/**
 * The docs screen. Routes, operations and Try it come with the spec pipeline.
 */
import { __ } from '@wordpress/i18n';

/**
 * Renders the docs screen.
 */
export default function App() {
	return <h1>{ __( 'API Docs', 'clavis' ) }</h1>;
}
