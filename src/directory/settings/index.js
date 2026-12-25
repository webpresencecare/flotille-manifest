/**
 * Mounts "Flotille Manifest → Settings (Directory tab)".
 */

import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from './app';

domReady( () => {
	const config = window.flotilleManifest || {};
	const node = document.getElementById(
		config.root || 'flotille-manifest-settings-root'
	);
	if ( node ) {
		createRoot( node ).render( <App /> );
	}
} );
