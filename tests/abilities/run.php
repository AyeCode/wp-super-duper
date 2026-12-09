<?php
/**
 * Tests for the abilities bridge.
 *
 * Plain CLI harness like tests/rest/run.php: boots WordPress, registers a few
 * routes and a map of its own, and reports. It creates no users and no content,
 * and needs no other AyeCode plugin.
 *
 * Usage:  php tests/abilities/run.php
 */

use AyeCode\SuperDuper\Abilities\Bridge;
use AyeCode\SuperDuper\Abilities\RouteAbility;
use AyeCode\SuperDuper\Abilities\Schema;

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

$code_of = static function ( $result ): string {
	return is_wp_error( $result ) ? (string) $result->get_error_code() : 'not an error';
};

if ( ! function_exists( 'wp_register_ability' ) ) {
	exit( "The Abilities API is not available (WordPress 6.9 or later is needed).\n" );
}

// ---------------------------------------------------------------------------
// Nothing runs until the registry is asked for
// ---------------------------------------------------------------------------

$same( 'boot: the registry was not built by loading WordPress', 0, did_action( 'wp_abilities_api_init' ) );
$same( 'boot: the bridge class is not loaded', false, class_exists( Bridge::class, false ) );
$same( 'boot: the bridge is hooked', 10, has_action( 'wp_abilities_api_init', [ Bridge::class, 'register_abilities' ] ) );

if ( did_action( 'wp_abilities_api_init' ) ) {
	exit( "Another plugin built the abilities registry while WordPress loaded, so the test map cannot be added.\n" );
}

// ---------------------------------------------------------------------------
// Test routes and map
// ---------------------------------------------------------------------------

$seen = [];

add_action(
	'rest_api_init',
	static function () use ( &$seen ) {
		$log = static function ( $request ) use ( &$seen ) {
			$seen = [
				'method'      => $request->get_method(),
				'route'       => $request->get_route(),
				'query'       => $request->get_query_params(),
				'body'        => $request->get_body_params(),
				'id'          => $request['id'],
				'dispatching' => Bridge::is_dispatching(),
			];

			return rest_ensure_response( [ 'ok' => true ] );
		};

		register_rest_route(
			'sd-bridge-test/v1',
			'/things',
			[
				[
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => static function ( $request ) use ( $log ) {
						$log( $request );
						$response = rest_ensure_response( [ [ 'id' => 1 ], [ 'id' => 2 ] ] );
						$response->header( 'X-WP-Total', '7' );
						$response->header( 'X-WP-TotalPages', '4' );
						return $response;
					},
					'args'                => [
						'search'   => [
							'type'              => 'string',
							'description'       => 'Text to <b>look for</b>.',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'per_page' => [
							'type'        => 'integer',
							'description' => 'How many.',
							'default'     => 10,
							'minimum'     => 1,
						],
					],
				],
				[
					'methods'             => 'POST',
					'permission_callback' => static function () {
						return current_user_can( 'read' );
					},
					'callback'            => $log,
					'args'                => [
						'name'  => [
							'type'              => 'string',
							'description'       => 'The name.',
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
						],
						'place' => [
							'type'        => 'object',
							'description' => 'Where it is.',
							'properties'  => [
								'city' => [
									'type'     => 'string',
									'required' => true,
									'context'  => [ 'view' ],
								],
								'zip'  => [ 'type' => 'string' ],
							],
						],
						'value' => [
							'type'        => 'mixed',
							'description' => 'Anything.',
						],
					],
				],
			]
		);

		register_rest_route(
			'sd-bridge-test/v1',
			'/things/(?P<id>[\d]+)',
			[
				[
					'methods'             => 'GET',
					'permission_callback' => static function ( $request ) {
						if ( 404 === (int) $request['id'] ) {
							return new WP_Error( 'sd_test_missing', 'No such thing.', [ 'status' => 404 ] );
						}
						if ( 403 === (int) $request['id'] ) {
							return new WP_Error( 'sd_test_forbidden', 'Not yours.', [ 'status' => 403 ] );
						}
						return true;
					},
					'callback'            => $log,
				],
				[
					'methods'             => 'DELETE',
					'permission_callback' => static function () {
						return current_user_can( 'sd_test_capability_nobody_has' );
					},
					'callback'            => $log,
				],
			]
		);

		register_rest_route(
			'sd-bridge-test/v1',
			'/status',
			[
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => $log,
			]
		);

		register_rest_route(
			'sd-bridge-test/v1',
			'/render/thing',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => $log,
			]
		);
	}
);

add_filter(
	'ayecode_abilities_map',
	static function ( $maps ) {
		$ns = '/sd-bridge-test/v1';

		$maps[] = [
			'category'  => [
				'slug'        => 'sd-bridge-test',
				'label'       => 'Bridge Test',
				'description' => 'Abilities used by the bridge tests.',
			],
			'abilities' => [
				'sd-bridge-test/things-list'   => [
					'route'       => $ns . '/things',
					'method'      => 'GET',
					'effect'      => 'read',
					'description' => 'List things.',
				],
				'sd-bridge-test/things-create' => [
					'route'       => $ns . '/things',
					'method'      => 'post',
					'effect'      => 'write',
					'label'       => 'Make A Thing',
					'description' => 'Create a thing.',
				],
				'sd-bridge-test/things-get'    => [
					'route'       => $ns . '/things/(?P<id>[\d]+)',
					'method'      => 'GET',
					'effect'      => 'read',
					'description' => 'Get a thing.',
				],
				'sd-bridge-test/things-delete' => [
					'route'       => $ns . '/things/(?P<id>[\d]+)',
					'method'      => 'DELETE',
					'effect'      => 'delete',
					'description' => 'Delete a thing.',
				],
				'sd-bridge-test/status'        => [
					'route'       => $ns . '/status',
					'method'      => 'GET',
					'effect'      => 'read',
					'anonymous'   => true,
					'description' => 'The status.',
				],
				'sd-bridge-test/missing-route' => [
					'route'       => $ns . '/not-registered',
					'method'      => 'GET',
					'effect'      => 'read',
					'description' => 'A route nobody registered.',
				],
				// Each of these must be refused.
				'sd-bridge-test/render'        => [
					'route'       => $ns . '/render/thing',
					'method'      => 'POST',
					'effect'      => 'write',
					'description' => 'A fragment route.',
				],
				'sd-bridge-test/no-description' => [
					'route'  => $ns . '/status',
					'method' => 'GET',
					'effect' => 'read',
				],
				'sd-bridge-test/bad-effect'    => [
					'route'       => $ns . '/status',
					'method'      => 'GET',
					'effect'      => 'destroy',
					'description' => 'An unknown effect.',
				],
				'sd-bridge-test/read-by-post'  => [
					'route'       => $ns . '/things',
					'method'      => 'POST',
					'effect'      => 'read',
					'description' => 'A read that is not a GET.',
				],
			],
		];

		return $maps;
	}
);

// The refused entries raise a developer notice each. Count them, do not print them.
$notices = 0;

add_action(
	'doing_it_wrong_run',
	static function ( $function_name ) use ( &$notices ) {
		if ( false !== strpos( (string) $function_name, 'Bridge::register_ability' ) ) {
			++$notices;
		}
	}
);
add_filter( 'doing_it_wrong_trigger_error', '__return_false' );

// ---------------------------------------------------------------------------
// Registration
// ---------------------------------------------------------------------------

$list = wp_get_ability( 'sd-bridge-test/things-list' );

$same( 'register: the registry is built on first use', 1, did_action( 'wp_abilities_api_init' ) );
$same( 'register: an entry becomes a RouteAbility', true, $list instanceof RouteAbility );
$same( 'register: the REST server was not built to register', 0, did_action( 'rest_api_init' ) );
$same( 'register: the category exists', true, wp_has_ability_category( 'sd-bridge-test' ) );
$same( 'register: a route under /render/ is refused', false, wp_has_ability( 'sd-bridge-test/render' ) );
$same( 'register: an entry with no description is refused', false, wp_has_ability( 'sd-bridge-test/no-description' ) );
$same( 'register: an unknown effect is refused', false, wp_has_ability( 'sd-bridge-test/bad-effect' ) );
$same( 'register: a read that is not a GET is refused', false, wp_has_ability( 'sd-bridge-test/read-by-post' ) );
$same( 'register: each refusal raised a notice', 4, $notices );
$same( 'register: label defaults to the name', 'Things List', $list->get_label() );
$same( 'register: a given label is kept', 'Make A Thing', wp_get_ability( 'sd-bridge-test/things-create' )->get_label() );

$meta = $list->get_meta();
$same( 'meta: not offered on the core REST run endpoint', false, $meta['show_in_rest'] );
$same( 'meta: offered to MCP clients', true, $meta['mcp']['public'] );
$same( 'meta: the route is recorded', '/sd-bridge-test/v1/things', $meta['ayecode']['route'] );
$same( 'meta: the method is upper case', 'POST', wp_get_ability( 'sd-bridge-test/things-create' )->get_meta()['ayecode']['method'] );
$same(
	'meta: read annotations',
	[
		'readonly'    => true,
		'destructive' => false,
		'idempotent'  => true,
	],
	$meta['annotations']
);
$same(
	'meta: write annotations',
	[
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => false,
	],
	wp_get_ability( 'sd-bridge-test/things-create' )->get_meta()['annotations']
);
$same(
	'meta: delete annotations',
	[
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
	],
	wp_get_ability( 'sd-bridge-test/things-delete' )->get_meta()['annotations']
);

// ---------------------------------------------------------------------------
// Schema
// ---------------------------------------------------------------------------

$schema = $list->get_input_schema();

$same( 'schema: read from the route on first use', 1, did_action( 'rest_api_init' ) );
$same( 'schema: is an object', 'object', $schema['type'] );
$same( 'schema: refuses undeclared fields', false, $schema['additionalProperties'] );
$same( 'schema: callbacks are dropped', false, isset( $schema['properties']['search']['sanitize_callback'] ) );
$same( 'schema: markup is stripped from a description', 'Text to look for.', $schema['properties']['search']['description'] );
$same( 'schema: other keywords are kept', 1, $schema['properties']['per_page']['minimum'] );
$same( 'schema: no input is an empty object when nothing is required', [], $schema['default'] );

$create = wp_get_ability( 'sd-bridge-test/things-create' )->get_input_schema();

$same( 'schema: required arguments are listed', [ 'name' ], $create['required'] );
$same( 'schema: no default when something is required', false, array_key_exists( 'default', $create ) );
$same( 'schema: nested required moves to the parent list', [ 'city' ], $create['properties']['place']['required'] );
$same( 'schema: nested boolean required is gone', false, isset( $create['properties']['place']['properties']['city']['required'] ) );
$same( 'schema: nested non-schema keys are gone', false, isset( $create['properties']['place']['properties']['city']['context'] ) );
$same( 'schema: mixed becomes every type', Schema::ANY_TYPE, $create['properties']['value']['type'] );

$get = wp_get_ability( 'sd-bridge-test/things-get' )->get_input_schema();

$same( 'schema: a path parameter is an input field', 'integer', $get['properties']['id']['type'] );
$same( 'schema: a path parameter is required', [ 'id' ], $get['required'] );
$same( 'schema: a route with no arguments still has a schema', 'object', wp_get_ability( 'sd-bridge-test/status' )->get_input_schema()['type'] );
$same( 'schema: path parameters are found', [ 'group' => '[\w-]+', 'id' => '[\d]+' ], Schema::url_params( '/x/v1/a/(?P<group>[\w-]+)/(?P<id>[\d]+)' ) );

// ---------------------------------------------------------------------------
// Permission
// ---------------------------------------------------------------------------

wp_set_current_user( 0 );

$same( 'permission: an anonymous caller is refused', false, $list->check_permissions( [] ) );
$same( 'permission: an anonymous run is refused', 'ability_invalid_permissions', $code_of( $list->execute( [] ) ) );
$same( 'permission: an entry marked anonymous is allowed', true, wp_get_ability( 'sd-bridge-test/status' )->check_permissions( [] ) );

$admins = get_users(
	[
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ids',
	]
);

if ( ! $admins ) {
	exit( "No administrator on this site to run the remaining tests as.\n" );
}

wp_set_current_user( (int) $admins[0] );

$same( 'permission: a logged-in user passes a route that allows them', true, $list->check_permissions( [] ) );
$same( 'permission: the route\'s own refusal is a no', false, wp_get_ability( 'sd-bridge-test/things-delete' )->check_permissions( [ 'id' => 5 ] ) );
$same( 'permission: a 403 from the route is a no', false, wp_get_ability( 'sd-bridge-test/things-get' )->check_permissions( [ 'id' => 403 ] ) );
$same( 'permission: a 404 from the route is not a refusal', true, wp_get_ability( 'sd-bridge-test/things-get' )->check_permissions( [ 'id' => 404 ] ) );
$same( 'permission: running it reports the 404', 'sd_test_missing', $code_of( wp_get_ability( 'sd-bridge-test/things-get' )->execute( [ 'id' => 404 ] ) ) );
$same( 'permission: an unregistered route is a no', false, wp_get_ability( 'sd-bridge-test/missing-route' )->check_permissions( [] ) );

// ---------------------------------------------------------------------------
// Running
// ---------------------------------------------------------------------------

$same( 'run: not dispatching before', false, Bridge::is_dispatching() );

$result = $list->execute(
	[
		'search'   => 'cafe',
		'per_page' => 2,
	]
);

$same( 'run: a GET sends its input as query parameters', [ 'search' => 'cafe', 'per_page' => 2 ], $seen['query'] );
$same( 'run: the route knows it was dispatched by the bridge', true, $seen['dispatching'] );
$same( 'run: not dispatching after', false, Bridge::is_dispatching() );
$same( 'run: a collection is wrapped with its totals', [ 'items', 'total', 'total_pages' ], array_keys( $result ) );
$same( 'run: total from the header', 7, $result['total'] );
$same( 'run: pages from the header', 4, $result['total_pages'] );
$same( 'run: items are the route data', 2, count( $result['items'] ) );

$result = wp_get_ability( 'sd-bridge-test/things-create' )->execute(
	[
		'name'  => 'Thing',
		'place' => [ 'city' => 'Dublin' ],
	]
);

$same( 'run: a POST sends its input as body parameters', [ 'name' => 'Thing', 'place' => [ 'city' => 'Dublin' ] ], $seen['body'] );
$same( 'run: a plain response is returned as it is', [ 'ok' => true ], $result );

wp_get_ability( 'sd-bridge-test/things-get' )->execute( [ 'id' => 12 ] );

$same( 'run: a path parameter fills the route', '/sd-bridge-test/v1/things/12', $seen['route'] );
$same( 'run: the route reads the path parameter', '12', (string) $seen['id'] );
$same( 'run: a path parameter is not sent twice', [], $seen['query'] );

$same( 'run: a missing required field is refused before the route', 'ability_invalid_input', $code_of( wp_get_ability( 'sd-bridge-test/things-create' )->execute( [] ) ) );
$same( 'run: an undeclared field is refused', 'ability_invalid_input', $code_of( $list->execute( [ 'nope' => 1 ] ) ) );
$same( 'run: a wrong type is refused', 'ability_invalid_input', $code_of( $list->execute( [ 'per_page' => 'many' ] ) ) );
$same( 'run: a path value that is not what the route matches is refused', 'ability_invalid_input', $code_of( wp_get_ability( 'sd-bridge-test/things-get' )->execute( [ 'id' => '12/autosave' ] ) ) );
$same( 'run: the bridge itself refuses a path value the pattern does not match', 'ayecode_ability_invalid_route_param', $code_of( Bridge::execute( [ 'route' => '/sd-bridge-test/v1/things/(?P<id>[\d]+)', 'method' => 'GET' ], [ 'id' => '12/autosave' ] ) ) );
$same( 'run: the bridge itself refuses a missing path value', 'ayecode_ability_invalid_route_param', $code_of( Bridge::execute( [ 'route' => '/sd-bridge-test/v1/things/(?P<id>[\d]+)', 'method' => 'GET' ], [] ) ) );
$same( 'run: an unregistered route reports no route', 'rest_no_route', $code_of( Bridge::execute( [ 'route' => '/sd-bridge-test/v1/not-registered', 'method' => 'GET' ], [] ) ) );
$same( 'run: the route still refuses what the early check let through', 'rest_forbidden', $code_of( Bridge::execute( [ 'route' => '/sd-bridge-test/v1/things/(?P<id>[\d]+)', 'method' => 'DELETE' ], [ 'id' => 5 ] ) ) );

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";

exit( $fail ? 1 : 0 );
