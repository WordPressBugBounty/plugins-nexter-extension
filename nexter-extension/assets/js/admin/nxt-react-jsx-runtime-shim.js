/*
 * Fallback for the "react-jsx-runtime" script handle.
 *
 * WordPress core only registers this handle from 6.6. The dashboard, Content SEO, Content Fields
 * and Code Snippets bundles import it, so without it WordPress never prints them and the screen
 * stays blank. This file is registered only when core has not already done so.
 */
( function ( window ) {
	'use strict';

	var React = window.React;
	if ( ! React || window.ReactJSXRuntime ) {
		return;
	}

	function jsx( type, props, key ) {
		var config = {};
		var children;
		var name;

		for ( name in props ) {
			if ( Object.prototype.hasOwnProperty.call( props, name ) && 'children' !== name ) {
				config[ name ] = props[ name ];
			}
		}
		if ( undefined !== key ) {
			config.key = key;
		}
		children = props ? props.children : undefined;

		if ( Array.isArray( children ) ) {
			return React.createElement.apply( null, [ type, config ].concat( children ) );
		}
		return undefined === children ? React.createElement( type, config ) : React.createElement( type, config, children );
	}

	window.ReactJSXRuntime = {
		Fragment: React.Fragment,
		jsx: jsx,
		jsxs: function ( type, props, key ) {
			var config = {};
			var name;
			for ( name in props ) {
				if ( Object.prototype.hasOwnProperty.call( props, name ) && 'children' !== name ) {
					config[ name ] = props[ name ];
				}
			}
			if ( undefined !== key ) {
				config.key = key;
			}
			// Static children: pass as separate arguments so React does not warn about missing keys.
			return React.createElement.apply( null, [ type, config ].concat( props.children ) );
		},
		jsxDEV: jsx,
	};
}( window ) );
