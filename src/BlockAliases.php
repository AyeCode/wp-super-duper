<?php

namespace AyeCode\SuperDuper;

/**
 * WP Super Duper Block Aliases
 *
 * Keeps the names a block was saved under before a rename (its `block-aliases` option)
 * rendering as the current block. The editor side is in super-duper-block-editor.js.
 *
 * @since 3.0.10
 */

use AyeCode\SuperDuper\Ai\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BlockAliases {

	/**
	 * Current name and aliases per base id, filled as blocks render.
	 *
	 * @var array<string, array{name: string, aliases: string[]}>
	 */
	private static array $names = [];

	/**
	 * The valid aliases a block declares, without its current name.
	 *
	 * @param array  $options    The block's options.
	 * @param string $block_name The block's current name.
	 * @return string[]
	 */
	public static function from_options( array $options, string $block_name = '' ): array {
		if ( empty( $options['block-aliases'] ) ) {
			return [];
		}

		$aliases = [];

		foreach ( (array) $options['block-aliases'] as $alias ) {
			if ( ! is_string( $alias ) ) {
				continue;
			}

			$alias = strtolower( trim( $alias ) );

			// The block name pattern WP_Block_Type_Registry::register() accepts.
			if ( $alias === $block_name || ! preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/', $alias ) ) {
				continue;
			}

			$aliases[ $alias ] = $alias;
		}

		return array_values( $aliases );
	}

	/**
	 * Gives a block saved under an alias its current name before it renders.
	 *
	 * Filter: render_block_data. Only blocks with an `sd_shortcode` attribute are looked at.
	 *
	 * @param array $parsed_block The parsed block.
	 * @return array
	 */
	public static function render_block_data( $parsed_block ) {
		if ( empty( $parsed_block['blockName'] ) || empty( $parsed_block['attrs']['sd_shortcode'] ) || ! is_string( $parsed_block['attrs']['sd_shortcode'] ) ) {
			return $parsed_block;
		}

		$base_id = Utils::get_shortcode_slug( $parsed_block['attrs']['sd_shortcode'] );
		if ( '' === $base_id ) {
			return $parsed_block;
		}

		if ( ! isset( self::$names[ $base_id ] ) ) {
			$instance = Registry::get_instance_public( $base_id );
			$options  = null !== $instance && is_array( $instance->options ?? null ) ? $instance->options : [];
			$name     = Catalog::block_name( $options );

			self::$names[ $base_id ] = [
				'name'    => $name,
				'aliases' => '' !== $name ? self::from_options( $options, $name ) : [],
			];
		}

		if ( in_array( $parsed_block['blockName'], self::$names[ $base_id ]['aliases'], true ) ) {
			$parsed_block['blockName'] = self::$names[ $base_id ]['name'];
		}

		return $parsed_block;
	}
}
