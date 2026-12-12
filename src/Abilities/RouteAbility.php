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
 * Reading a route's arguments builds the REST server, so the schema is resolved on first
 * use (a list, validation or run), not while abilities register.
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

			// A route not registered yet is asked for again, so an early read is not kept.
			$this->resolved     = null !== Bridge::handler( $route, $method );
			$this->input_schema = Schema::for_route( $route, $method );
		}

		return $this->input_schema;
	}
}
