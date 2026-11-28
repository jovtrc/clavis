/**
 * Mounts the docs app on Tools → API Docs.
 */
import { createRoot } from '@wordpress/element';

import App from './app';

const root = document.getElementById( 'clavis-admin' );

if ( root ) {
	createRoot( root ).render( <App /> );
}
