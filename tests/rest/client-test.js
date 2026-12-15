/**
 * Tests for assets/js/ayecode-api.js, the AyeCode.api client.
 *
 * Runs the real file in a bare `window` with a stubbed fetch, so it needs no
 * site and no browser. Node 18 or later (for Response and FormData).
 *
 * Usage:  node tests/rest/client-test.js
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const source = fs.readFileSync( path.join( __dirname, '../../assets/js/ayecode-api.js' ), 'utf8' );

let pass = 0;
let fail = 0;

function same( name, expected, actual ) {
	const a = JSON.stringify( expected );
	const b = JSON.stringify( actual );
	if ( a === b ) {
		pass++;
		console.log( 'PASS  ' + name );
		return;
	}
	fail++;
	console.log( 'FAIL  ' + name + '\n      expected ' + a + ', got ' + b );
}

/**
 * A window with the client loaded. `answers` is a list of functions, one per
 * expected fetch call in order, each given ( url, init ) and returning a
 * Response (or throwing). Every call is recorded in `window.calls`.
 */
function boot( settings, answers, existing ) {
	const calls = [];
	const window = {
		AyeCodeApiSettings: settings,
		calls: calls,
		fetch: function ( url, init ) {
			calls.push( { url: url, init: init || {} } );
			const answer = answers.shift();
			if ( ! answer ) {
				return Promise.reject( new TypeError( 'unexpected fetch: ' + url ) );
			}
			try {
				return Promise.resolve( answer( url, init || {} ) );
			} catch ( e ) {
				return Promise.reject( e );
			}
		}
	};
	if ( existing ) {
		window.AyeCode = existing;
	}
	vm.runInNewContext( source, { window: window, Promise: Promise, JSON: JSON, Object: Object, Array: Array, String: String, Error: Error } );
	return window;
}

function json( body, status ) {
	return function () {
		return new Response( JSON.stringify( body ), { status: status || 200, headers: { 'Content-Type': 'application/json' } } );
	};
}

function text( body, status ) {
	return function () {
		return new Response( body, { status: status || 200 } );
	};
}

// The error as a caller sees it, or a marker when the call resolved.
function caught( promise ) {
	return promise.then( function ( value ) {
		return { resolved: value };
	}, function ( e ) {
		return { code: e.code, message: e.message, status: e.status, data: e.data, transport: e.transport };
	} );
}

const PRETTY = { root: 'http://example.org/wp-json/', nonce: '', nonceEndpoint: 'http://example.org/wp-admin/admin-ajax.php?action=rest-nonce' };
const PLAIN = { root: 'http://example.org/index.php?rest_route=/', nonce: '', nonceEndpoint: PRETTY.nonceEndpoint };
const BAD_NONCE = { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed', data: { status: 403 } };

function withNonce( nonce ) {
	return Object.assign( {}, PRETTY, { nonce: nonce } );
}

( async function () {
	let w, result, call;

	// Surface.
	w = boot( Object.assign( {}, PRETTY ), [] );
	same( 'surface: methods', [ 'delete', 'for', 'get', 'patch', 'post', 'put', 'request' ], Object.keys( w.AyeCode.api ).sort() );
	same( 'surface: a bound client has the same methods', Object.keys( w.AyeCode.api ).sort(), Object.keys( w.AyeCode.api.for( 'geodir/v3' ) ).sort() );

	// Never overwrite.
	const first = { api: { marker: true }, other: 1 };
	w = boot( Object.assign( {}, PRETTY ), [], first );
	same( 'load twice: an existing AyeCode.api is kept', true, true === w.AyeCode.api.marker );
	const mine = { other: 1 };
	w = boot( Object.assign( {}, PRETTY ), [], mine );
	same( 'load: an existing window.AyeCode is extended, not replaced', true, w.AyeCode === mine && 1 === mine.other && 'function' === typeof mine.api.get );

	// URLs.
	w = boot( Object.assign( {}, PRETTY ), [ json( { ok: 1 } ), json( {} ), json( {} ), json( {} ) ] );
	result = await w.AyeCode.api.get( 'wp/v2/types' );
	same( 'get: resolves with the parsed body', { ok: 1 }, result );
	same( 'url: pretty root', 'http://example.org/wp-json/wp/v2/types', w.calls[ 0 ].url );
	same( 'get: method and credentials', [ 'GET', 'same-origin' ], [ w.calls[ 0 ].init.method, w.calls[ 0 ].init.credentials ] );
	same( 'get: no nonce header and no body when logged out', [ false, false ], [ 'X-WP-Nonce' in w.calls[ 0 ].init.headers, 'body' in w.calls[ 0 ].init ] );
	await w.AyeCode.api.get( '/wp/v2/posts', { per_page: 2, search: 'a b&c', skip: null, none: undefined, flag: true } );
	same( 'url: query, leading slash dropped, null and undefined left out', 'http://example.org/wp-json/wp/v2/posts?per_page=2&search=a%20b%26c&flag=true', w.calls[ 1 ].url );
	await w.AyeCode.api.get( 'wp/v2/posts', { include: [ 1, 2 ], meta: { a: 'b' }, rows: [ { k: 1 } ] } );
	same( 'url: arrays and objects in the query', 'http://example.org/wp-json/wp/v2/posts?include%5B%5D=1&include%5B%5D=2&meta%5Ba%5D=b&rows%5B0%5D%5Bk%5D=1', w.calls[ 2 ].url );
	await w.AyeCode.api.get( 'wp/v2/posts?context=view', { per_page: 1 } );
	same( 'url: a path that already has a query', 'http://example.org/wp-json/wp/v2/posts?context=view&per_page=1', w.calls[ 3 ].url );

	w = boot( Object.assign( {}, PLAIN ), [ json( {} ), json( {} ), json( {} ) ] );
	await w.AyeCode.api.get( 'wp/v2/types' );
	same( 'url: plain root', 'http://example.org/index.php?rest_route=/wp/v2/types', w.calls[ 0 ].url );
	await w.AyeCode.api.get( 'wp/v2/posts', { per_page: 2, _fields: 'id' } );
	same( 'url: plain root, query joined with &', 'http://example.org/index.php?rest_route=/wp/v2/posts&per_page=2&_fields=id', w.calls[ 1 ].url );
	await w.AyeCode.api.get( 'wp/v2/posts?context=view', { per_page: 1 } );
	same( 'url: plain root, a path that already has a query', 'http://example.org/index.php?rest_route=/wp/v2/posts&context=view&per_page=1', w.calls[ 2 ].url );

	w = boot( { root: 'http://example.org/wp-json', nonce: '' }, [ json( {} ) ] );
	await w.AyeCode.api.get( 'wp/v2/types' );
	same( 'url: a root with no trailing slash', 'http://example.org/wp-json/wp/v2/types', w.calls[ 0 ].url );

	w = boot( undefined, [ json( {} ) ] );
	await w.AyeCode.api.get( 'wp/v2/types' );
	same( 'url: no settings object falls back to /wp-json/', '/wp-json/wp/v2/types', w.calls[ 0 ].url );

	// for().
	w = boot( Object.assign( {}, PRETTY ), [ json( {} ), json( {} ), json( {} ) ] );
	const geodir = w.AyeCode.api.for( '/geodir/v3/' );
	await geodir.get( 'favorites', { page: 2 } );
	same( 'for: path is relative to the namespace', 'http://example.org/wp-json/geodir/v3/favorites?page=2', w.calls[ 0 ].url );
	await geodir.post( '/favorites', { id: 5 } );
	same( 'for: post', [ 'http://example.org/wp-json/geodir/v3/favorites', 'POST', '{"id":5}' ], [ w.calls[ 1 ].url, w.calls[ 1 ].init.method, w.calls[ 1 ].init.body ] );
	await geodir.for( 'pricing' ).delete( 'packages/3' );
	same( 'for: nests', [ 'http://example.org/wp-json/geodir/v3/pricing/packages/3', 'DELETE' ], [ w.calls[ 2 ].url, w.calls[ 2 ].init.method ] );

	// Bodies.
	w = boot( Object.assign( {}, PRETTY ), [ json( {} ), json( {} ), json( {} ), json( {} ), json( {} ), json( {} ), () => new Response( null, { status: 204 } ) ] );
	await w.AyeCode.api.post( 'a/v1/b', { name: 'x', list: [ 1 ] } );
	call = w.calls[ 0 ].init;
	same( 'body: a plain object is JSON', [ 'POST', 'application/json', '{"name":"x","list":[1]}' ], [ call.method, call.headers[ 'Content-Type' ], call.body ] );
	const form = new FormData();
	form.append( 'log', 'user' );
	await w.AyeCode.api.post( 'a/v1/b', form );
	call = w.calls[ 1 ].init;
	same( 'body: FormData is sent as it is, with no content type', [ true, false ], [ call.body === form, 'Content-Type' in call.headers ] );
	const params = new URLSearchParams( { log: 'user' } );
	await w.AyeCode.api.put( 'a/v1/b', params );
	call = w.calls[ 2 ].init;
	same( 'body: URLSearchParams is sent as it is', [ 'PUT', true, false ], [ call.method, call.body === params, 'Content-Type' in call.headers ] );
	await w.AyeCode.api.patch( 'a/v1/b', [ 1, 2 ] );
	same( 'body: an array is JSON', [ 'PATCH', '[1,2]' ], [ w.calls[ 3 ].init.method, w.calls[ 3 ].init.body ] );
	await w.AyeCode.api.delete( 'a/v1/b' );
	same( 'body: delete with no body', [ 'DELETE', false, false ], [ w.calls[ 4 ].init.method, 'body' in w.calls[ 4 ].init, 'Content-Type' in w.calls[ 4 ].init.headers ] );
	const controller = new AbortController();
	await w.AyeCode.api.request( 'a/v1/b', { method: 'post', query: { x: 1 }, body: 'raw', headers: { 'X-Thing': 'y', 'Content-Type': 'text/plain' }, signal: controller.signal } );
	call = w.calls[ 5 ];
	same( 'request: every option is used', [ 'http://example.org/wp-json/a/v1/b?x=1', 'POST', 'raw', 'y', 'text/plain', true, 'application/json' ], [ call.url, call.init.method, call.init.body, call.init.headers[ 'X-Thing' ], call.init.headers[ 'Content-Type' ], call.init.signal === controller.signal, call.init.headers.Accept ] );
	same( 'response: a 204 resolves with null', null, await w.AyeCode.api.delete( 'a/v1/b/1' ) );

	// Errors.
	w = boot( Object.assign( {}, PRETTY ), [
		json( { code: 'rest_no_route', message: 'No route was found', data: { status: 404 } }, 404 ),
		json( { code: 'userswp_bad_login', message: 'Wrong password' }, 401 ),
		function () {
			throw new TypeError( 'fetch failed' );
		},
		text( '<html>Login interstitial</html>', 200 ),
		text( '<h1>502 Bad Gateway</h1>', 502 ),
		json( { message: 'no code here' }, 500 ),
		text( '', 200 ),
		function () {
			const e = new Error( 'This operation was aborted' );
			e.name = 'AbortError';
			throw e;
		},
		text( '0', 400 )
	] );
	same( 'error: a WP_Error', { code: 'rest_no_route', message: 'No route was found', status: 404, data: { status: 404 }, transport: false }, await caught( w.AyeCode.api.get( 'nope/v1/x' ) ) );
	same( 'error: a WP_Error with no data', { code: 'userswp_bad_login', message: 'Wrong password', status: 401, data: null, transport: false }, await caught( w.AyeCode.api.post( 'userswp/v3/login', {} ) ) );
	same( 'error: no response', { code: 'ayecode_api_network', message: 'The request could not reach the server.', status: 0, data: null, transport: true }, await caught( w.AyeCode.api.get( 'a/v1/b' ) ) );
	same( 'error: a 200 that is not JSON', { code: 'ayecode_api_invalid_response', message: 'The server response was not valid JSON.', status: 200, data: null, transport: true }, await caught( w.AyeCode.api.get( 'a/v1/b' ) ) );
	same( 'error: an error status that is not JSON', { code: 'ayecode_api_invalid_response', message: 'The server response was not valid JSON.', status: 502, data: null, transport: true }, await caught( w.AyeCode.api.get( 'a/v1/b' ) ) );
	same( 'error: an error status with JSON but no code', { code: 'ayecode_api_invalid_response', message: 'The server returned an error without an error code.', status: 500, data: null, transport: true }, await caught( w.AyeCode.api.get( 'a/v1/b' ) ) );
	same( 'error: an empty 200', [ 'ayecode_api_invalid_response', true ], await caught( w.AyeCode.api.get( 'a/v1/b' ) ).then( ( e ) => [ e.code, e.transport ] ) );
	same( 'error: aborted', { code: 'ayecode_api_aborted', message: 'The request was aborted.', status: 0, data: null, transport: true }, await caught( w.AyeCode.api.get( 'a/v1/b' ) ) );
	same( 'error: an admin-ajax style "0" with a 400', [ 'ayecode_api_invalid_response', 400, true ], await caught( w.AyeCode.api.get( 'a/v1/b' ) ).then( ( e ) => [ e.code, e.status, e.transport ] ) );

	w = boot( Object.assign( {}, PRETTY ), [ json( { code: 'x', message: 'm' }, 400 ) ] );
	const error = await w.AyeCode.api.get( 'a/v1/b' ).catch( ( e ) => e );
	same( 'error: is an Error named AyeCodeApiError', [ true, 'AyeCodeApiError' ], [ 'string' === typeof error.stack, error.name ] );
	same( 'error: every field is enumerable', [ 'code', 'data', 'message', 'status', 'transport' ], Object.keys( error ).filter( ( k ) => 'name' !== k ).sort() );

	w = boot( Object.assign( {}, PRETTY ), [] );
	const cyclic = {};
	cyclic.self = cyclic;
	same( 'error: a body that cannot be sent rejects, it does not throw', 'ayecode_api_network', ( await caught( w.AyeCode.api.post( 'a/v1/b', cyclic ) ) ).code );

	// Nonce.
	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( { ok: 1 } ) ] );
	await w.AyeCode.api.request( 'a/v1/b', { headers: { 'X-WP-Nonce': 'callers-own' } } );
	same( 'nonce: sent when the settings have one, and the client owns the header', 'aaaaaaaaaa', w.calls[ 0 ].init.headers[ 'X-WP-Nonce' ] );

	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), text( 'bbbbbbbbbb\n' ), json( { ok: 2 } ), json( { ok: 3 } ) ] );
	result = await w.AyeCode.api.post( 'a/v1/b', { x: 1 } );
	same( 'nonce refresh: resolves with the retry', { ok: 2 }, result );
	same( 'nonce refresh: request, refresh, retry', [ 'http://example.org/wp-json/a/v1/b', PRETTY.nonceEndpoint, 'http://example.org/wp-json/a/v1/b' ], w.calls.map( ( c ) => c.url ) );
	same( 'nonce refresh: the refresh is sent with credentials', 'same-origin', w.calls[ 1 ].init.credentials );
	same( 'nonce refresh: old nonce, then the new one, same body', [ 'aaaaaaaaaa', 'bbbbbbbbbb', '{"x":1}' ], [ w.calls[ 0 ].init.headers[ 'X-WP-Nonce' ], w.calls[ 2 ].init.headers[ 'X-WP-Nonce' ], w.calls[ 2 ].init.body ] );
	await w.AyeCode.api.get( 'a/v1/c' );
	same( 'nonce refresh: later requests use the new nonce', 'bbbbbbbbbb', w.calls[ 3 ].init.headers[ 'X-WP-Nonce' ] );
	same( 'nonce refresh: the settings object is updated', 'bbbbbbbbbb', w.AyeCodeApiSettings.nonce );

	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), text( 'bbbbbbbbbb' ), json( BAD_NONCE, 403 ), json( { anonymous: true } ) ] );
	result = await w.AyeCode.api.get( 'a/v1/b' );
	same( 'nonce refresh: a rejected new nonce gets one last try with none', [ { anonymous: true }, 4, false, '' ], [ result, w.calls.length, 'X-WP-Nonce' in w.calls[ 3 ].init.headers, w.AyeCodeApiSettings.nonce ] );

	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), text( 'bbbbbbbbbb' ), json( BAD_NONCE, 403 ), json( BAD_NONCE, 403 ) ] );
	same( 'nonce refresh: the try with no nonce is never retried', [ 'rest_cookie_invalid_nonce', 403, false, 4 ], await caught( w.AyeCode.api.get( 'a/v1/b' ) ).then( ( e ) => [ e.code, e.status, e.transport, w.calls.length ] ) );

	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), text( 'aaaaaaaaaa' ), json( { anonymous: true } ) ] );
	result = await w.AyeCode.api.get( 'a/v1/b' );
	same( 'nonce refresh: the same nonce back goes straight to a try with none', [ { anonymous: true }, 3, false ], [ result, w.calls.length, 'X-WP-Nonce' in w.calls[ 2 ].init.headers ] );

	for ( const [ label, answer ] of [
		[ 'answers 0', text( '0', 200 ) ],
		[ 'answers 400', text( '0', 400 ) ],
		[ 'answers with a login page', text( '<html>log in</html>', 200 ) ],
		[ 'cannot be reached', function () {
			throw new TypeError( 'fetch failed' );
		} ]
	] ) {
		w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), answer, json( { anonymous: true } ), json( {} ) ] );
		result = await w.AyeCode.api.get( 'a/v1/b' );
		await w.AyeCode.api.get( 'a/v1/c' );
		same( 'session ended, refresh ' + label + ': retried once with no nonce, and stays anonymous', [ { anonymous: true }, false, false, '' ], [ result, 'X-WP-Nonce' in w.calls[ 2 ].init.headers, 'X-WP-Nonce' in w.calls[ 3 ].init.headers, w.AyeCodeApiSettings.nonce ] );
	}

	w = boot( Object.assign( withNonce( 'aaaaaaaaaa' ), { nonceEndpoint: '' } ), [ json( BAD_NONCE, 403 ), json( { anonymous: true } ) ] );
	same( 'no nonce endpoint: retried with no nonce', [ { anonymous: true }, 2 ], [ await w.AyeCode.api.get( 'a/v1/b' ), w.calls.length ] );

	// Two requests fail together: one refresh serves both.
	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( BAD_NONCE, 403 ), json( BAD_NONCE, 403 ), text( 'bbbbbbbbbb' ), json( { n: 1 } ), json( { n: 2 } ) ] );
	result = await Promise.all( [ w.AyeCode.api.get( 'a/v1/one' ), w.AyeCode.api.get( 'a/v1/two' ) ] );
	same( 'concurrent: both resolve', [ { n: 1 }, { n: 2 } ], result );
	same( 'concurrent: one refresh for two failures', 1, w.calls.filter( ( c ) => c.url === PRETTY.nonceEndpoint ).length );

	// A 403 that is not about the nonce is not retried.
	w = boot( withNonce( 'aaaaaaaaaa' ), [ json( { code: 'rest_forbidden', message: 'No', data: { status: 403 } }, 403 ) ] );
	same( 'other 403: no refresh, no retry', [ 'rest_forbidden', 1 ], await caught( w.AyeCode.api.get( 'a/v1/b' ) ).then( ( e ) => [ e.code, w.calls.length ] ) );

	console.log( '\n' + pass + ' passed, ' + fail + ' failed' );
	process.exit( fail > 0 ? 1 : 0 );
}() );
