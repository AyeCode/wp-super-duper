<?php
/**
 * Tests for the shared REST helpers and the client script registration.
 *
 * Plain CLI harness like tests/background-media/run.php: boots WordPress and reports.
 * The client itself is tested by tests/rest/client-test.js (run with node).
 *
 * Usage:  php tests/rest/run.php
 */

use AyeCode\SuperDuper\Rest\ClientAssets;
use AyeCode\SuperDuper\Rest\Fragment;
use AyeCode\SuperDuper\Rest\Permissions;
use AyeCode\SuperDuper\Rest\Signature;

if ( 'cli' !== PHP_SAPI ) {
	exit( 'This runner is CLI only.' );
}

$wp_load = '';
$dir     = __DIR__;

while ( '/' !== $dir && '' !== $dir ) {
	if ( file_exists( $dir . '/wp-load.php' ) ) {
		$wp_load = $dir . '/wp-load.php';
		break;
	}
	$dir = dirname( $dir );
}

if ( '' === $wp_load ) {
	exit( 'Could not locate wp-load.php above ' . __DIR__ . "\n" );
}

$_SERVER['HTTP_HOST']      = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI']    = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_once $wp_load;

$pass = 0;
$fail = 0;

$same = static function ( string $name, $expected, $actual ) use ( &$pass, &$fail ): void {
	if ( $expected === $actual ) {
		++$pass;
		echo 'PASS  ' . $name . "\n";
		return;
	}

	++$fail;
	echo 'FAIL  ' . $name . "\n      expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
};

$error_of = static function ( $result ): array {
	if ( ! is_wp_error( $result ) ) {
		return array( 'not an error', 0 );
	}
	$data = $result->get_error_data();
	return array( $result->get_error_code(), $data['status'] ?? 0 );
};

// Permissions::public_request()

$home    = untrailingslashit( home_url() );
$foreign = 'https://evil.example';

unset( $_SERVER['HTTP_ORIGIN'] );
$same( 'origin: absent is allowed', true, Permissions::public_request() );

// A GET that asks to be run as a POST: what another site's link or image can send.
$method_before             = $_SERVER['REQUEST_METHOD'] ?? null;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['_method']           = 'POST';
$same( 'origin: absent on a GET run as POST is a 403', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request( new WP_REST_Request( 'POST', '/x/v1/y' ) ) ) );
unset( $_GET['_method'] );
$_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] = 'DELETE';
$same( 'origin: absent on a GET with a method override header is a 403', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request( new WP_REST_Request( 'DELETE', '/x/v1/y' ) ) ) );
unset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] );
$same( 'origin: absent on a POST dispatched inside a GET page is allowed', true, Permissions::public_request( new WP_REST_Request( 'POST', '/x/v1/y' ) ) );
$_SERVER['REQUEST_METHOD'] = 'POST';
$same( 'origin: absent on a real POST (an app) is allowed', true, Permissions::public_request( new WP_REST_Request( 'POST', '/x/v1/y' ) ) );
$_SERVER['REQUEST_METHOD'] = 'GET';
$same( 'origin: absent on a real GET is allowed', true, Permissions::public_request( new WP_REST_Request( 'GET', '/x/v1/y' ) ) );
if ( null === $method_before ) {
	unset( $_SERVER['REQUEST_METHOD'] );
} else {
	$_SERVER['REQUEST_METHOD'] = $method_before;
}

$_SERVER['HTTP_ORIGIN'] = $home;
$same( 'origin: the site itself is allowed', true, Permissions::public_request() );

$_SERVER['HTTP_ORIGIN'] = $foreign;
$same( 'origin: foreign is a 403', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request() ) );

// Core allows a host without its port. A site on a port of its own must still pass.
$with_port = static function ( $url ) {
	return 'http://ported.example:8765';
};
add_filter( 'home_url', $with_port );
$_SERVER['HTTP_ORIGIN'] = 'http://ported.example:8765';
$same( 'origin: the site on its own port is allowed', true, Permissions::public_request() );
$_SERVER['HTTP_ORIGIN'] = 'http://ported.example:9999';
$same( 'origin: the same host on another port is a 403', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request() ) );
remove_filter( 'home_url', $with_port );

$_SERVER['HTTP_ORIGIN'] = 'null';
$same( 'origin: "null" (sandboxed frame) is a 403', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request() ) );

$allow = static function ( $origins ) use ( $foreign ) {
	$origins[] = $foreign;
	return $origins;
};
$_SERVER['HTTP_ORIGIN'] = $foreign;
add_filter( 'allowed_http_origins', $allow );
$same( 'origin: one added with allowed_http_origins is allowed', true, Permissions::public_request() );
remove_filter( 'allowed_http_origins', $allow );

unset( $_SERVER['HTTP_ORIGIN'] );
$request = new WP_REST_Request( 'POST', '/ayecode/v3/test' );
$same( 'origin: a request with no header is allowed', true, Permissions::public_request( $request ) );
$request->set_header( 'origin', $foreign );
$same( 'origin: the header of the request object is read', array( 'ayecode_rest_forbidden_origin', 403 ), $error_of( Permissions::public_request( $request ) ) );
$request->set_header( 'origin', $home );
$same( 'origin: the request object, own origin', true, Permissions::public_request( $request ) );

// As a real permission_callback, through the REST server.
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'ayecode-test/v1',
			'/public',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					return Fragment::response( '<b>ok</b>' );
				},
				'permission_callback' => array( Permissions::class, 'public_request' ),
			)
		);
	}
);
$dispatch = static function ( string $origin ) {
	$request = new WP_REST_Request( 'POST', '/ayecode-test/v1/public' );
	if ( '' !== $origin ) {
		$request->set_header( 'origin', $origin );
	}
	return rest_do_request( $request );
};
$same( 'route: no origin is a 200', 200, $dispatch( '' )->get_status() );
$same( 'route: the body is the fragment envelope', array( 'html' => '<b>ok</b>' ), $dispatch( '' )->get_data() );
$same( 'route: foreign origin is a 403', 403, $dispatch( $foreign )->get_status() );
$same( 'route: foreign origin code', 'ayecode_rest_forbidden_origin', $dispatch( $foreign )->get_data()['code'] ?? '' );

// Fragment

$response = Fragment::response( '<p>Hi</p>' );
$same( 'fragment: a WP_REST_Response', true, $response instanceof WP_REST_Response );
$same( 'fragment: status 200', 200, $response->get_status() );
$same( 'fragment: envelope', array( 'html' => '<p>Hi</p>' ), $response->get_data() );
$same( 'fragment: as JSON', '{"html":"<p>Hi<\/p>"}', wp_json_encode( $response->get_data() ) );

$extra = Fragment::response(
	'<p>Hi</p>',
	array(
		'title' => 'Login',
		'html'  => 'ignored',
	)
)->get_data();
ksort( $extra );
$same(
	'fragment: extra is merged and cannot replace html',
	array(
		'html'  => '<p>Hi</p>',
		'title' => 'Login',
	),
	$extra
);

$level = ob_get_level();
$same(
	'capture: returns what the callback echoes',
	'<i>out</i>',
	Fragment::capture(
		static function () {
			echo '<i>out</i>';
		}
	)
);
$same( 'capture: accepts any callable', 'x', Fragment::capture( 'sd_test_rest_echo' ) );
$same(
	'capture: collects a buffer the callback left open',
	'ab',
	Fragment::capture(
		static function () {
			echo 'a';
			ob_start();
			echo 'b';
		}
	)
);

$thrown = '';
try {
	Fragment::capture(
		static function () {
			echo 'lost';
			throw new RuntimeException( 'boom' );
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
$same( 'capture: an exception reaches the caller', 'boom', $thrown );
$same( 'capture: the buffer level is restored', $level, ob_get_level() );

/**
 * A named callable for the capture test.
 */
function sd_test_rest_echo() {
	echo 'x';
}

// ClientAssets

wp_set_current_user( 0 );
$settings = ClientAssets::settings();
$same( 'settings: keys', array( 'root', 'nonce', 'nonceEndpoint' ), array_keys( $settings ) );
$same( 'settings: root', esc_url_raw( rest_url() ), $settings['root'] );
$same( 'settings: no nonce when logged out', '', $settings['nonce'] );
$same( 'settings: nonce endpoint', admin_url( 'admin-ajax.php?action=rest-nonce' ), $settings['nonceEndpoint'] );

$admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
)[0];
wp_set_current_user( $admin->ID );
$same( 'settings: a wp_rest nonce when logged in', 1, wp_verify_nonce( ClientAssets::settings()['nonce'], 'wp_rest' ) );
wp_set_current_user( 0 );

$same( 'assets: hooked on init at priority 1', 1, has_action( 'init', array( ClientAssets::class, 'register' ) ) );
$same( 'assets: hooked on the front end at priority 1', 1, has_action( 'wp_enqueue_scripts', array( ClientAssets::class, 'register' ) ) );
$same( 'assets: hooked in the admin at priority 1', 1, has_action( 'admin_enqueue_scripts', array( ClientAssets::class, 'register' ) ) );

wp_deregister_script( ClientAssets::HANDLE );
ClientAssets::register();
ClientAssets::register();
$same( 'assets: registered', true, wp_script_is( 'ayecode-api', 'registered' ) );
$same( 'assets: not enqueued', false, wp_script_is( 'ayecode-api', 'enqueued' ) );
$same( 'assets: settings attached once, before', 1, count( array_filter( (array) wp_scripts()->get_data( 'ayecode-api', 'before' ) ) ) );
$same( 'assets: nothing attached after', false, wp_scripts()->get_data( 'ayecode-api', 'after' ) );
$same( 'assets: version', SUPER_DUPER_VER, wp_scripts()->registered['ayecode-api']->ver );

wp_register_script( 'sd-test-dependent', 'http://example.org/x.js', array( 'ayecode-api' ), '1', true );
wp_enqueue_script( 'sd-test-dependent' );
$html     = Fragment::capture(
	static function () {
		wp_scripts()->do_items( array( 'sd-test-dependent' ) );
	}
);
$at_set   = strpos( $html, 'window.AyeCodeApiSettings = {' );
$at_api   = strpos( $html, 'assets/js/ayecode-api.js' );
$at_child = strpos( $html, 'example.org/x.js' );
$same( 'assets: a dependent prints settings, then the client, then itself', true, false !== $at_set && $at_set < $at_api && $at_api < $at_child );
$same( 'assets: the printed nonce is empty when logged out', 1, preg_match( '/"nonce":""/', $html ) );

// Signature

$payload   = '["site","","Hello","12"]';
$signature = Signature::sign( $payload, 'sd_test_one' );
$same( 'signature: 64 hex characters', 1, preg_match( '/^[0-9a-f]{64}$/', $signature ) );
$same( 'signature: the same payload and purpose sign the same', $signature, Signature::sign( $payload, 'sd_test_one' ) );
$same( 'signature: verifies', true, Signature::verify( $payload, $signature, 'sd_test_one' ) );
$same( 'signature: a changed payload is refused', false, Signature::verify( '["5","","Hello","12"]', $signature, 'sd_test_one' ) );
$same( 'signature: another purpose is refused', false, Signature::verify( $payload, $signature, 'sd_test_two' ) );
$same( 'signature: an empty signature is refused', false, Signature::verify( $payload, '', 'sd_test_one' ) );
$same( 'signature: an empty purpose is refused', false, Signature::verify( $payload, Signature::sign( $payload, '' ), '' ) );
$same( 'signature: is the HMAC of purpose|payload', hash_hmac( 'sha256', 'sd_test_one|' . $payload, wp_salt( 'nonce' ) ), $signature );

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";

exit( $fail > 0 ? 1 : 0 );
