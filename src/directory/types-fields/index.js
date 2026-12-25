/**
 * Mounts the "Flotille Manifest → Types & Fields" schema editor.
 */

import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from './app';
import './style.scss';

domReady( () => {
	const config = window.flotilleManifest || {};
	const node = document.getElementById(
		config.root || 'flotille-manifest-types-fields-root'
	);
	if ( node ) {
		createRoot( node ).render( <App config={ config } /> );
	}
} );
