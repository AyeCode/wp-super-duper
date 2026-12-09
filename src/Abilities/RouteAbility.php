<?php
/**
 * An ability whose input schema is read from its REST route when first needed.
 *
 * @package AyeCode\SuperDuper\Abilities
 */

namespace AyeCode\SuperDuper\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ability class the bridge registers.
 *
 * Reading a route's arguments means building the REST server, which fires
 * `rest_api_init` for every plugin. Doing that while abilities are registered
 * would do it on whatever hook first touched the registry, possibly before
 * post types exist. So the schema is resolved the first time something asks
 * for it: a list, a validation or a run.
 */
class RouteAbility extends \WP_Ability {

	/**
	 * Whether the schema has been read from the route.
	 *
	 * @var bool
	 */
	private $resolved = false;

	/**
	 * The input schema, built from the route's arguments.
	 *
	 * @return array
	 */
	public function get_input_schema(): array {
		if ( ! $this->resolved ) {
			$source = $this->get_meta_item( 'ayecode', [] );
			$route  = isset( $source['route'] ) ? (string) $source['route'] : '';
			$method = isset( $source['method'] ) ? (string) $source['method'] : '';

			// A route that is not registered yet is asked for again next time, so a
			// schema read too early is never kept for the rest of the request.
			$this->resolved     = null !== Bridge::handler( $route, $method );
			$this->input_schema = Schema::for_route( $route, $method );
		}

		return $this->input_schema;
	}
}
