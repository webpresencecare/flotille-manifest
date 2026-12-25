/**
 * Copies files the build does not make:
 * - Leaflet's stylesheet, marker images and licence into build/leaflet/ (the map blocks' view modules import Leaflet's
 *   code itself; its stylesheet and images are loaded by URL);
 * - DataViews' stylesheet into build/directory/dataviews.css (the Directory's admin screens and entry editor).
 */
import {
	copyFileSync,
	mkdirSync,
	readFileSync,
	readdirSync,
	writeFileSync,
} from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';

const require = createRequire( import.meta.url );
const dist = dirname( require.resolve( 'leaflet/dist/leaflet.css' ) );
const out = 'build/leaflet';
const text = ( from, to ) =>
	writeFileSync( to, readFileSync( from, 'utf8' ).replace( /\r\n/g, '\n' ) );

mkdirSync( join( out, 'images' ), { recursive: true } );
text( join( dist, 'leaflet.css' ), join( out, 'leaflet.css' ) );
for ( const file of readdirSync( join( dist, 'images' ) ) ) {
	copyFileSync( join( dist, 'images', file ), join( out, 'images', file ) );
}
text( join( dist, '..', 'LICENSE' ), join( out, 'LICENSE' ) );

copyFileSync(
	require.resolve( '@wordpress/dataviews/build-style/style.css' ),
	'build/directory/dataviews.css'
);
