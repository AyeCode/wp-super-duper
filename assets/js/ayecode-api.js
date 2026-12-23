/**
 * AyeCode.api: the shared REST client for AyeCode products.
 *
 * Registered as the `ayecode-api` script handle and never enqueued on its own:
 * a product script lists the handle as a dependency. The settings object
 * `window.AyeCodeApiSettings` ({ root, nonce, nonceEndpoint }) is printed
 * before this file.
 *
 * A resolved call gives the parsed JSON body. A rejected call always gives an
 * Error carrying { code, message, status, data, transport }.
 *
 * Plain browser JavaScript with no dependencies and no build step.
 * See docs/dev/rest-client.md.
 */
( function ( window ) {
	'use strict';

	var AyeCode = window.AyeCode = window.AyeCode || {};

	// Two products, or two copies of the package, can print this file twice. The first one wins.
	if ( AyeCode.api ) {
		return;
	}

	var NETWORK = 'ayecode_api_network';
	var INVALID = 'ayecode_api_invalid_response';
	var ABORTED = 'ayecode_api_aborted';
	var BAD_NONCE = 'rest_cookie_invalid_nonce';

	// One nonce refresh at a time, shared by every request that is waiting on it.
	var refreshing = null;

	// Read on every call, so a nonce refreshed by one request is used by the next.
	function settings() {
		return window.AyeCodeApiSettings = window.AyeCodeApiSettings || {};
	}

	function apiError( code, message, status, data, transport ) {
		var error = new Error( message );
		error.name = 'AyeCodeApiError';
		// Enumerable, so the error survives JSON.stringify() and object spread whole.
		Object.defineProperty( error, 'message', { value: message, enumerable: true, writable: true, configurable: true } );
		error.code = code;
		error.status = status;
		error.data = undefined === data ? null : data;
		error.transport = transport;
		return error;
	}

	function isPlainObject( value ) {
		return '[object Object]' === Object.prototype.toString.call( value );
	}

	// PHP-style query pairs (a[]=1, a[b]=1); null and undefined are left out.
	function addPairs( pairs, key, value ) {
		if ( null === value || undefined === value ) {
			return;
		}
		if ( Array.isArray( value ) ) {
			value.forEach( function ( item, index ) {
				// Nested values need their index, or PHP would give each of their keys a row of its own.
				addPairs( pairs, key + '[' + ( isPlainObject( item ) || Array.isArray( item ) ? index : '' ) + ']', item );
			} );
		} else if ( isPlainObject( value ) ) {
			Object.keys( value ).forEach( function ( name ) {
				addPairs( pairs, key + '[' + name + ']', value[ name ] );
			} );
		} else {
			pairs.push( encodeURIComponent( key ) + '=' + encodeURIComponent( value ) );
		}
	}

	function buildUrl( path, query ) {
		var root = String( settings().root || '/wp-json/' );
		var plain = -1 !== root.indexOf( '?' );
		var pairs = [];
		var url;

		path = String( path || '' ).replace( /^\/+/, '' );
		if ( '/' !== root.charAt( root.length - 1 ) ) {
			root += '/';
		}

		// With plain permalinks the route is itself a query argument, so a second "?" would end it.
		url = root + ( plain ? path.replace( '?', '&' ) : path );

		Object.keys( query || {} ).forEach( function ( key ) {
			addPairs( pairs, key, query[ key ] );
		} );

		if ( pairs.length ) {
			url += ( -1 === url.indexOf( '?' ) ? '?' : '&' ) + pairs.join( '&' );
		}
		return url;
	}

	// Resolves with '' when no nonce is available (session ended, logged-out).
	function refreshNonce() {
		var endpoint = settings().nonceEndpoint;

		if ( refreshing ) {
			return refreshing;
		}

		refreshing = ( endpoint ? window.fetch( endpoint, { credentials: 'same-origin' } ) : Promise.reject() )
			.then( function ( response ) {
				return response.ok ? response.text() : '';
			} )
			.then( function ( text ) {
				text = String( text ).trim();
				// admin-ajax answers "0" for an unknown action. A real nonce is a short hex string.
				return /^[a-f0-9]{6,32}$/i.test( text ) ? text : '';
			} )
			.catch( function () {
				return '';
			} )
			.then( function ( nonce ) {
				settings().nonce = nonce;
				refreshing = null;
				return nonce;
			} );

		return refreshing;
	}

	// On a rejected nonce: refresh once, then retry once without it.
	function retryAfterBadNonce( path, options, sent, stage ) {
		var current = settings().nonce || '';
		// Another request may have refreshed or dropped the nonce while this one was in flight.
		var fresh = 0 !== stage ? Promise.resolve( '' ) : ( current !== sent ? Promise.resolve( current ) : refreshNonce() );

		return fresh.then( function ( nonce ) {
			if ( nonce && nonce !== sent ) {
				return send( path, options, 1 );
			}
			// A cached page can hand a visitor a logged-in user's nonce.
			settings().nonce = '';
			return send( path, options, 2 );
		} );
	}

	// stage: 0 first try, 1 after a refresh, 2 without a nonce.
	function send( path, options, stage ) {
		var nonce = 2 === stage ? '' : settings().nonce || '';
		var headers = { Accept: 'application/json' };
		var body = options.body;
		var init = {
			method: String( options.method || 'GET' ).toUpperCase(),
			credentials: 'same-origin',
			headers: headers
		};

		// Plain objects and arrays go as JSON; other bodies are sent as they are.
		if ( isPlainObject( body ) || Array.isArray( body ) ) {
			headers[ 'Content-Type' ] = 'application/json';
			body = JSON.stringify( body );
		}
		if ( undefined !== body && null !== body && 'GET' !== init.method && 'HEAD' !== init.method ) {
			init.body = body;
		}
		if ( options.signal ) {
			init.signal = options.signal;
		}

		// The client owns the nonce header, whatever its case.
		Object.keys( options.headers || {} ).forEach( function ( name ) {
			if ( 'x-wp-nonce' !== name.toLowerCase() ) {
				headers[ name ] = options.headers[ name ];
			}
		} );

		// Logged-in users only: a logged-out nonce goes stale on a cached page (REST gives 403).
		if ( nonce ) {
			headers[ 'X-WP-Nonce' ] = nonce;
		}

		return window.fetch( buildUrl( path, options.query ), init ).then( function ( response ) {
			return response.text().then( function ( text ) {
				var status = response.status;
				var parsed;

				if ( response.ok && ( 204 === status || 205 === status ) ) {
					return null;
				}

				try {
					parsed = JSON.parse( text );
				} catch ( e ) {
					throw apiError( INVALID, 'The server response was not valid JSON.', status, null, true );
				}

				if ( response.ok ) {
					return parsed;
				}

				if ( ! parsed || 'string' !== typeof parsed.code ) {
					throw apiError( INVALID, 'The server returned an error without an error code.', status, null, true );
				}

				// A request that sent no nonce has nothing to retry without.
				if ( 403 === status && BAD_NONCE === parsed.code && nonce && 2 !== stage ) {
					return retryAfterBadNonce( path, options, nonce, stage );
				}

				throw apiError( parsed.code, String( parsed.message || 'The request failed.' ), status, parsed.data, false );
			} );
		}, function ( reason ) {
			if ( ( reason && 'AbortError' === reason.name ) || ( options.signal && options.signal.aborted ) ) {
				throw apiError( ABORTED, 'The request was aborted.', 0, null, true );
			}
			throw apiError( NETWORK, 'The request could not reach the server.', 0, null, true );
		} );
	}

	// Builds the public methods. `base` is '' for AyeCode.api and 'namespace/' for a bound client.
	function client( base ) {
		function request( path, options ) {
			// Inside a promise, so nothing here can throw synchronously: every failure is a rejection.
			return Promise.resolve().then( function () {
				return send( base + String( path || '' ).replace( /^\/+/, '' ), options || {}, 0 );
			} ).catch( function ( error ) {
				// Anything else (a body JSON cannot encode, say) still leaves in the one shape.
				throw error && 'AyeCodeApiError' === error.name ? error : apiError( NETWORK, 'The request could not be sent.', 0, null, true );
			} );
		}

		function withBody( method ) {
			return function ( path, body ) {
				return request( path, { method: method, body: body } );
			};
		}

		return {
			request: request,
			get: function ( path, query ) {
				return request( path, { method: 'GET', query: query } );
			},
			post: withBody( 'POST' ),
			put: withBody( 'PUT' ),
			patch: withBody( 'PATCH' ),
			'delete': withBody( 'DELETE' ),
			'for': function ( namespace ) {
				return client( base + String( namespace || '' ).replace( /^\/+|\/+$/g, '' ) + '/' );
			}
		};
	}

	var loadedAssets = {};

	function runInline( code ) {
		if ( code ) {
			var script = window.document.createElement( 'script' );

			script.textContent = code;
			window.document.head.appendChild( script ).remove();
		}
	}

	function loadScript( asset ) {
		// WordPress prints a script as #{handle}-js, so one already on the page is found by id.
		if ( ! loadedAssets[ asset.handle ] ) {
			var attrs = asset.attrs || {};
			var id    = attrs.id || asset.handle + '-js';

			loadedAssets[ asset.handle ] = window.document.getElementById( id ) ? Promise.resolve() : new Promise( function ( resolve, reject ) {
				runInline( asset.before );

				if ( ! asset.src ) {
					return resolve();
				}

				var script = window.document.createElement( 'script' );

				// Whatever the script_loader_tag filter added: an SDK's data- attributes, its id.
				Object.keys( attrs ).forEach( function ( name ) {
					script.setAttribute( name, attrs[ name ] );
				} );

				script.id      = id;
				script.async   = false;
				script.src     = asset.src;
				script.onload  = resolve;
				script.onerror = reject;
				window.document.head.appendChild( script );
			} ).then( function () {
				runInline( asset.after );
			} );
		}

		return loadedAssets[ asset.handle ];
	}

	/**
	 * Loads the scripts and styles a fragment route sent with its HTML (PHP:
	 * `Fragment::assets()`), skipping what the page already has. Scripts load one after
	 * another, in the order given, which is dependency order.
	 *
	 * @param {Object} assets `{ scripts: [], styles: [] }`, or nothing.
	 * @return {Promise} Settles when every script has run.
	 */
	AyeCode.load_assets = function ( assets ) {
		assets = assets || {};

		( assets.styles || [] ).forEach( function ( asset ) {
			if ( asset.src && ! window.document.getElementById( asset.handle + '-css' ) ) {
				var link = window.document.createElement( 'link' );

				link.id   = asset.handle + '-css';
				link.rel  = 'stylesheet';
				link.href = asset.src;
				window.document.head.appendChild( link );
			}
		} );

		return ( assets.scripts || [] ).reduce( function ( chain, asset ) {
			return chain.then( function () {
				return loadScript( asset );
			} );
		}, Promise.resolve() );
	};

	AyeCode.api = client( '' );

	// For code that runs before this deferred file: listen for 'ayecode-api-ready'.
	if ( window.document && 'function' === typeof window.CustomEvent ) {
		window.document.dispatchEvent( new window.CustomEvent( 'ayecode-api-ready' ) );
	}
}( window ) );
