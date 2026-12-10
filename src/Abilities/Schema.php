<?php
/**
 * Turns a REST route's arguments into an ability's input schema.
 *
 * @package AyeCode\SuperDuper\Abilities
 */

namespace AyeCode\SuperDuper\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the JSON Schema an agent fills in from what a route already declares.
 *
 * A route describes each argument on its own (`type`, `description`, `required`
 * as a boolean) and mixes in callbacks. An agent client wants one object schema
 * with a `required` list and nothing that is not JSON Schema.
 */
class Schema {

	/**
	 * Matches one named parameter of a route pattern: `(?P<id>[\d]+)`.
	 *
	 * Group 1 is the name, group 2 the pattern its value must match.
	 */
	const URL_PARAM_PATTERN = '/\(\?P<([a-zA-Z_][a-zA-Z0-9_]*)>((?:[^()]++|\([^()]*\))*)\)/';

	/**
	 * The schema keywords passed through to an agent.
	 *
	 * Everything else on a route argument (`sanitize_callback`, `validate_callback`,
	 * `arg_options`, `context`, `readonly`) means something to the REST server only.
	 */
	const KEYWORDS = [
		'type',
		'title',
		'description',
		'default',
		'enum',
		'format',
		'items',
		'properties',
		'additionalProperties',
		'patternProperties',
		'minProperties',
		'maxProperties',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
		'multipleOf',
		'minLength',
		'maxLength',
		'pattern',
		'minItems',
		'maxItems',
		'uniqueItems',
		'anyOf',
		'oneOf',
	];

	/**
	 * What "any value" is in a schema.
	 */
	const ANY_TYPE = [ 'string', 'number', 'boolean', 'array', 'object', 'null' ];

	/**
	 * The input schema for a route and method.
	 *
	 * The parameters in the route's path (`id` in `/places/(?P<id>[\d]+)`) are
	 * part of the input and always required. Input fields the route does not
	 * declare are refused, so a misspelt field is an error and not a silent no-op.
	 *
	 * @param string $route  The route pattern, exactly as registered.
	 * @param string $method The HTTP method.
	 * @return array An object schema. Always non-empty, because core refuses any
	 *               input for an ability that has no input schema.
	 */
	public static function for_route( $route, $method ) {
		$handler    = Bridge::handler( $route, $method );
		$args       = null === $handler ? [] : $handler['args'];
		$properties = [];
		$required   = [];

		foreach ( $args as $name => $arg ) {
			if ( ! is_array( $arg ) ) {
				continue;
			}

			if ( ! empty( $arg['required'] ) && true === $arg['required'] ) {
				$required[] = (string) $name;
			}

			$properties[ $name ] = self::clean( $arg );
		}

		foreach ( self::url_params( $route ) as $name => $pattern ) {
			if ( ! isset( $properties[ $name ] ) ) {
				$properties[ $name ] = [
					'type'        => self::is_digits( $pattern ) ? 'integer' : 'string',
					/* translators: %s: the name of a parameter in a REST route, for example "id" */
					'description' => sprintf( __( 'The %s in the address of the item.', 'ayecode-connect' ), $name ),
				];
			}

			$required[] = (string) $name;
		}

		// Every REST route already accepts `_fields`, but it is never in a route's
		// declared arguments. Offering it lets an agent ask for a few fields of each
		// item instead of the whole item, which is most of a listing's size.
		if ( 'GET' === strtoupper( $method ) && ! isset( $properties['_fields'] ) ) {
			$properties['_fields'] = [
				'type'        => 'array',
				'items'       => [ 'type' => 'string' ],
				'description' => __( 'Only these fields of each item, for example ["id", "title", "city"]. A dot picks part of a field ("title.rendered"). Leave it out to get every field; get one item first to see the field names.', 'ayecode-connect' ),
			];
		}

		$schema = [
			'type'                 => 'object',
			'additionalProperties' => false,
		];

		// An empty `properties` would reach an agent as a JSON list, which is not a schema.
		if ( $properties ) {
			$schema['properties'] = $properties;
		}

		$required = array_values( array_unique( $required ) );

		if ( $required ) {
			$schema['required'] = $required;
		} else {
			// With nothing required an agent may send no input at all, which core
			// reads as null. The default turns that into an empty object.
			$schema['default'] = [];
		}

		return $schema;
	}

	/**
	 * The named parameters of a route pattern.
	 *
	 * @param string $route The route pattern.
	 * @return string[] The pattern each value must match, by parameter name.
	 */
	public static function url_params( $route ) {
		$params = [];

		if ( preg_match_all( self::URL_PARAM_PATTERN, $route, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$params[ $match[1] ] = $match[2];
			}
		}

		return $params;
	}

	/**
	 * Whether a parameter pattern accepts digits only.
	 *
	 * @param string $pattern The pattern of one route parameter.
	 * @return bool
	 */
	private static function is_digits( $pattern ) {
		return in_array( $pattern, [ '[\d]+', '\d+', '[0-9]+' ], true );
	}

	/**
	 * Reduces one route argument, and everything nested in it, to JSON Schema.
	 *
	 * @param array $schema A route argument or a schema nested inside one.
	 * @return array
	 */
	public static function clean( array $schema ) {
		$clean          = [];
		$is_combination = isset( $schema['anyOf'] ) || isset( $schema['oneOf'] );

		foreach ( self::KEYWORDS as $keyword ) {
			if ( array_key_exists( $keyword, $schema ) ) {
				$clean[ $keyword ] = $schema[ $keyword ];
			}
		}

		// `mixed` is not a JSON Schema type, and WordPress raises a notice for a schema
		// with no type at all. "Any value" is spelt out as every type there is.
		if ( ! $is_combination && ( ! isset( $clean['type'] ) || 'mixed' === $clean['type'] ) ) {
			$clean['type'] = self::ANY_TYPE;
		}

		if ( isset( $clean['description'] ) ) {
			$clean['description'] = wp_strip_all_tags( (string) $clean['description'] );
		}

		if ( isset( $clean['items'] ) && is_array( $clean['items'] ) ) {
			$clean['items'] = self::clean( $clean['items'] );
		}

		foreach ( [ 'anyOf', 'oneOf' ] as $keyword ) {
			if ( isset( $clean[ $keyword ] ) && is_array( $clean[ $keyword ] ) ) {
				$clean[ $keyword ] = array_map( [ __CLASS__, 'clean_any' ], array_values( $clean[ $keyword ] ) );
			}
		}

		if ( isset( $clean['additionalProperties'] ) && is_array( $clean['additionalProperties'] ) ) {
			$clean['additionalProperties'] = self::clean( $clean['additionalProperties'] );
		}

		if ( isset( $clean['properties'] ) && is_array( $clean['properties'] ) ) {
			// WordPress still writes `required` as a boolean on the property. Move it
			// to the list on the parent, where JSON Schema has kept it since draft 4.
			$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : [];

			foreach ( $clean['properties'] as $name => $property ) {
				if ( ! is_array( $property ) ) {
					unset( $clean['properties'][ $name ] );
					continue;
				}

				if ( isset( $property['required'] ) && true === $property['required'] ) {
					$required[] = (string) $name;
				}

				$clean['properties'][ $name ] = self::clean( $property );
			}

			if ( ! $clean['properties'] ) {
				unset( $clean['properties'] );
			}

			$required = array_values( array_unique( $required ) );

			if ( $required ) {
				$clean['required'] = $required;
			}
		}

		return $clean;
	}

	/**
	 * Cleans one member of an `anyOf` or `oneOf` list.
	 *
	 * @param mixed $schema The member.
	 * @return array
	 */
	private static function clean_any( $schema ) {
		return is_array( $schema ) ? self::clean( $schema ) : [];
	}
}
