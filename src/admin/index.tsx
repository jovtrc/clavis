/**
 * Mounts the docs app on Tools → API Docs.
 */
import { createRoot } from '@wordpress/element';

import App from './app';
import './style.scss';

const root = document.getElementById( 'clavis-admin' );

if ( root ) {
	createRoot( root ).render(
		<App canManageSettings={ root.dataset.canManageSettings === '1' } />
	);
}
