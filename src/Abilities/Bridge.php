<?php
/**
 * Registers WordPress abilities from REST routes.
 *
 * @package AyeCode\SuperDuper\Abilities
 */

namespace AyeCode\SuperDuper\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The abilities bridge: one REST route, declared once in a product's map, becomes
 * one ability that AI agents (through the MCP adapter) and WP-CLI (`wp ability run`)
 * can run.
 *
 * A product adds its map on the `ayecode_abilities_map` filter. Nothing here runs
 * until the Abilities API builds its registry, which core does on first use, so a
 * normal page load pays for two `add_action()` calls and no more.
 *
 * The route stays the authority. An ability's input schema is the route's `args`,
 * its permission is the route's `permission_callback`, and running it dispatches
 * the route with rest_do_request(), which validates and checks permission again.
 *
 * Has no reference to any block class, so it can be lifted into its own package.
 */
class Bridge {

	/**
	 * The effects a map entry may declare.
	 */
	const EFFECTS = [ 'read', 'write', 'delete' ];

	/**
	 * How many bridge dispatches are in flight.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * The maps of every product, read once per request.
	 *
	 * @var array|null
	 */
	private static $maps = null;

	/**
	 * Whether the current REST request was dispatched by the bridge.
	 *
	 * True only while an ability is running its route. A browser cannot set it:
	 * it is not read from the request. Use it to tell an agent's or the CLI's
	 * internal dispatch from the browser's own HTTP request, for example to skip
	 * a captcha that only a browser can answer.
	 *
	 * It says nothing about who is asking. Check the user as well.
	 *
	 * @return bool
	 */
	public static function is_dispatching() {
		return self::$depth > 0;
	}

	/**
	 * Every product's map.
	 *
	 * @return array[] A list of maps, each with a `category` and its `abilities`.
	 */
	public static function maps() {
		if ( null === self::$maps ) {
			/**
			 * Filters the ability maps.
			 *
			 * A product appends one map: an array with a `category` (`slug`, `label`,
			 * `description`) and `abilities`, keyed by ability name. See
			 * docs/dev/abilities.md for the entry format.
			 *
			 * Runs only when the Abilities API builds its registry.
			 *
			 * @param array[] $maps The maps added so far.
			 */
			$maps = apply_filters( 'ayecode_abilities_map', [] );

			self::$maps = is_array( $maps ) ? array_values( array_filter( $maps, 'is_array' ) ) : [];
		}

		return self::$maps;
	}

	/**
	 * Registers each map's category. Hooked to `wp_abilities_api_categories_init`.
	 *
	 * @return void
	 */
	public static function register_categories() {
		foreach ( self::maps() as $map ) {
			$category = isset( $map['category'] ) && is_array( $map['category'] ) ? $map['category'] : [];

			if ( empty( $category['slug'] ) || empty( $category['label'] ) || wp_has_ability_category( $category['slug'] ) ) {
				continue;
			}

			wp_register_ability_category(
				$category['slug'],
				[
					'label'       => $category['label'],
					'description' => isset( $category['description'] ) ? $category['description'] : $category['label'],
				]
			);
		}
	}

	/**
	 * Registers one ability per map entry. Hooked to `wp_abilities_api_init`.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		foreach ( self::maps() as $map ) {
			if ( empty( $map['category']['slug'] ) || empty( $map['abilities'] ) || ! is_array( $map['abilities'] ) ) {
				continue;
			}

			foreach ( $map['abilities'] as $name => $entry ) {
				self::register_ability( (string) $name, $entry, $map['category']['slug'] );
			}
		}
	}

	/**
	 * Registers one ability.
	 *
	 * @param string $name     The ability name, `product/ability`.
	 * @param mixed  $entry    The map entry.
	 * @param string $category The category slug.
	 * @return void
	 */
	private static function register_ability( $name, $entry, $category ) {
		$problem = self::entry_problem( $entry );

		if ( '' !== $problem ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Ability "%1$s" was not registered: %2$s', $name, $problem ) ), '3.0.10' );
			return;
		}

		$entry['method'] = strtoupper( $entry['method'] );
		$effect          = $entry['effect'];

		wp_register_ability(
			$name,
			[
				'label'               => ! empty( $entry['label'] ) ? $entry['label'] : self::label_from_name( $name ),
				'description'         => $entry['description'],
				'category'            => $category,
				'ability_class'       => RouteAbility::class,
				'execute_callback'    => static function ( $input = null ) use ( $entry ) {
					return Bridge::execute( $entry, $input );
				},
				'permission_callback' => static function ( $input = null ) use ( $entry ) {
					return Bridge::can_run( $entry, $input );
				},
				'meta'                => [
					'annotations'  => [
						'readonly'    => 'read' === $effect,
						'destructive' => 'delete' === $effect,
						'idempotent'  => isset( $entry['idempotent'] ) ? (bool) $entry['idempotent'] : 'write' !== $effect,
					],
					// The route is already the HTTP door. Core's own run endpoint has no login
					// check, so an ability is offered to MCP clients and the CLI only.
					'show_in_rest' => false,
					'mcp'          => [ 'public' => true ],
					'ayecode'      => [
						'route'     => $entry['route'],
						'method'    => $entry['method'],
						'effect'    => $effect,
						'anonymous' => ! empty( $entry['anonymous'] ),
					],
				],
			]
		);
	}

	/**
	 * What is wrong with a map entry, or an empty string when it can be registered.
	 *
	 * @param mixed $entry The map entry.
	 * @return string
	 */
	private static function entry_problem( $entry ) {
		if ( ! is_array( $entry ) ) {
			return 'the entry is not an array.';
		}

		foreach ( [ 'route', 'method', 'description', 'effect' ] as $key ) {
			if ( empty( $entry[ $key ] ) || ! is_string( $entry[ $key ] ) ) {
				return sprintf( 'the entry has no "%s".', $key );
			}
		}

		if ( ! in_array( $entry['effect'], self::EFFECTS, true ) ) {
			return 'the "effect" must be read, write or delete.';
		}

		if ( 'read' === $entry['effect'] && 'GET' !== strtoupper( $entry['method'] ) ) {
			return 'a read ability must use the GET method.';
		}

		// A fragment route returns HTML for a browser to insert, which is no use to an agent.
		if ( false !== strpos( $entry['route'], '/render/' ) ) {
			return 'routes under /render/ return HTML and are never abilities.';
		}

		return '';
	}

	/**
	 * A label for an ability that gives none: `geodirectory/places-create` is "Places Create".
	 *
	 * @param string $name The ability name.
	 * @return string
	 */
	private static function label_from_name( $name ) {
		$parts = explode( '/', $name );

		return ucwords( str_replace( '-', ' ', (string) end( $parts ) ) );
	}

	/**
	 * Whether the current user may run an ability with this input.
	 *
	 * Asks the route's own `permission_callback`, the way the REST server would,
	 * without running the route. The answer is a plain boolean because core turns
	 * a WP_Error from a permission callback into a developer notice.
	 *
	 * This is the early answer (`wp ability can-run`, an agent's tool list). The
	 * route checks again when the ability runs, so a yes here grants nothing.
	 *
	 * @param array $entry The map entry.
	 * @param mixed $input The ability input.
	 * @return bool
	 */
	public static function can_run( array $entry, $input = null ) {
		if ( empty( $entry['anonymous'] ) && ! is_user_logged_in() ) {
			return false;
		}

		$handler = self::handler( $entry['route'], $entry['method'] );

		if ( null === $handler ) {
			return false;
		}

		$url_params = [];
		$request    = self::request( $entry, $input, $url_params );

		if ( is_wp_error( $request ) ) {
			// The input cannot address the route. Running it reports why.
			return true;
		}

		if ( empty( $handler['permission_callback'] ) || ! is_callable( $handler['permission_callback'] ) ) {
			return true;
		}

		$defaults = [];

		foreach ( $handler['args'] as $key => $arg ) {
			if ( is_array( $arg ) && array_key_exists( 'default', $arg ) ) {
				$defaults[ $key ] = $arg['default'];
			}
		}

		$request->set_url_params( $url_params );
		$request->set_attributes( $handler );
		$request->set_default_params( $defaults );

		if ( is_wp_error( $request->has_valid_params() ) || is_wp_error( $request->sanitize_params() ) ) {
			// Invalid for the route, which says so with a proper error when it runs.
			return true;
		}

		$allowed = call_user_func( $handler['permission_callback'], $request );

		if ( is_wp_error( $allowed ) ) {
			// Only a refusal is a "no". Anything else (a 404 for an item that does not
			// exist, say) is the route's own error, and running it reports that.
			$data   = $allowed->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 403;

			return ! in_array( $status, [ 401, 403 ], true );
		}

		return true === $allowed;
	}

	/**
	 * Runs an ability: dispatches its route and returns the data.
	 *
	 * A collection that reports its size in the `X-WP-Total` header comes back as
	 * `items`, `total` and `total_pages`, because an agent never sees the headers.
	 *
	 * @param array $entry The map entry.
	 * @param mixed $input The ability input.
	 * @return mixed|\WP_Error The response data, or the route's error.
	 */
	public static function execute( array $entry, $input = null ) {
		$url_params = [];
		$request    = self::request( $entry, $input, $url_params );

		if ( is_wp_error( $request ) ) {
			return $request;
		}

		++self::$depth;

		try {
			$response = rest_do_request( $request );
		} finally {
			--self::$depth;
		}

		if ( $response->is_error() ) {
			return $response->as_error();
		}

		// An HTTP request gets `_fields` applied when it is served; an internal
		// dispatch does not, so it is applied here the same way.
		if ( null !== $request->get_param( '_fields' ) ) {
			$response = rest_filter_response_fields( $response, rest_get_server(), $request );
		}

		$data    = rest_get_server()->response_to_data( $response, false );
		$headers = $response->get_headers();

		if ( isset( $headers['X-WP-Total'] ) ) {
			return [
				'items'       => $data,
				'total'       => (int) $headers['X-WP-Total'],
				'total_pages' => isset( $headers['X-WP-TotalPages'] ) ? (int) $headers['X-WP-TotalPages'] : 1,
			];
		}

		return $data;
	}

	/**
	 * The registered handler for a route and method.
	 *
	 * @param string $route  The route pattern, exactly as registered: `/geodir/v3/places/(?P<id>[\d]+)`.
	 * @param string $method The HTTP method.
	 * @return array|null The handler (`args`, `permission_callback`, `callback`), or null when there is none.
	 */
	public static function handler( $route, $method ) {
		$method = strtoupper( $method );

		/**
		 * Fires before the bridge reads a route's handler.
		 *
		 * A product that adds a route's arguments only when they are needed (on
		 * the `rest_endpoints` filter) is told here that they are about to be read.
		 *
		 * @param string $route  The route pattern, exactly as registered.
		 * @param string $method The HTTP method, upper case.
		 */
		do_action( 'ayecode_abilities_route', $route, $method );

		$routes = rest_get_server()->get_routes();

		if ( empty( $routes[ $route ] ) ) {
			return null;
		}

		foreach ( $routes[ $route ] as $handler ) {
			if ( ! empty( $handler['methods'][ $method ] ) ) {
				$handler['args'] = isset( $handler['args'] ) && is_array( $handler['args'] ) ? $handler['args'] : [];

				return $handler;
			}
		}

		return null;
	}

	/**
	 * Builds the REST request an ability's input stands for.
	 *
	 * The input fields named in the route pattern fill the path. The rest are
	 * query parameters for a GET and body parameters for anything else.
	 *
	 * @param array $entry      The map entry.
	 * @param mixed $input      The ability input.
	 * @param array $url_params Set to the values taken for the path, by name.
	 * @return \WP_REST_Request|\WP_Error
	 */
	private static function request( array $entry, $input, &$url_params ) {
		$input      = is_array( $input ) ? $input : [];
		$url_params = [];
		$problem    = '';

		$path = preg_replace_callback(
			Schema::URL_PARAM_PATTERN,
			static function ( $found ) use ( &$input, &$url_params, &$problem ) {
				$name = $found[1];

				if ( ! isset( $input[ $name ] ) || ! is_scalar( $input[ $name ] ) ) {
					$problem = $name;
					return '';
				}

				$value = is_bool( $input[ $name ] ) ? (string) (int) $input[ $name ] : (string) $input[ $name ];

				// The value must be what the route itself would match, or it could
				// address a different route (`12/autosave` for an ID).
				if ( 1 !== preg_match( "\x01^(?:" . $found[2] . ")$\x01", $value ) ) {
					$problem = $name;
					return '';
				}

				$url_params[ $name ] = $value;
				unset( $input[ $name ] );

				return $value;
			},
			$entry['route']
		);

		if ( '' !== $problem ) {
			return new \WP_Error(
				'ayecode_ability_invalid_route_param',
				/* translators: %s: the name of an input field */
				sprintf( __( 'Missing or invalid value for "%s".', 'ayecode-connect' ), $problem ),
				[ 'status' => 400 ]
			);
		}

		$method  = strtoupper( $entry['method'] );
		$request = new \WP_REST_Request( $method, $path );

		if ( 'GET' === $method ) {
			$request->set_query_params( $input );
		} else {
			$request->set_body_params( $input );
		}

		return $request;
	}
}
