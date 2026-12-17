<?php
/**
 * The abilities map: which of Super Duper's own REST routes an AI agent or
 * `wp ability run` can use.
 *
 * @package AyeCode\SuperDuper\Abilities
 */

namespace AyeCode\SuperDuper\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Super Duper's entries for its own abilities bridge.
 *
 * Each entry names a route this package already registers. The bridge turns it
 * into one ability: the input schema is the route's arguments, the permission is
 * the route's permission callback, and running it dispatches the route.
 *
 * This file is the audit. A route that is absent was left out on purpose:
 *
 * - `/render/dynamic-data-preview` and `/render/ai-blocks` return HTML for a browser.
 * - `/dynamic-data` and `/dynamic-data/options/{source}` feed the editor's
 *   dynamic data picker: its tag list and the choices of one dropdown.
 * - `/background-video/poster` is an editor helper that copies a video's preview
 *   image into the media library when a block's background video is set.
 * - `/ai/button` answers the block editor's AI button pop-up: it installs and
 *   activates AyeCode Connect, or hides the button, at an administrator's click.
 *
 * Every ability requires a logged-in user. `anonymous` is supported by the
 * bridge and used by no entry here.
 *
 * Read only when the Abilities API builds its registry.
 */
final class Map {

	/**
	 * The REST namespace the routes live under.
	 */
	private const NS = '/ayecode/v3';

	/**
	 * Adds Super Duper's map. Hooked to `ayecode_abilities_map`.
	 *
	 * @param array $maps The maps of other products.
	 * @return array
	 */
	public static function add_map( $maps ): array {
		$maps   = is_array( $maps ) ? $maps : [];
		$maps[] = [
			'category'  => [
				'slug'        => 'super-duper',
				'label'       => __( 'Super Duper', 'ayecode-connect' ),
				'description' => __( 'The blocks registered with Super Duper: what they are, the settings they take, and converting HTML into them.', 'ayecode-connect' ),
			],
			/**
			 * Filters Super Duper's abilities.
			 *
			 * Remove an entry a site should not offer. A product adds its own map on
			 * `ayecode_abilities_map`, not its entries here. See docs/dev/abilities.md.
			 *
			 * @param array $abilities Map entries, by ability name.
			 */
			'abilities' => (array) apply_filters( 'ayecode_sd_abilities', self::abilities() ),
		];

		return $maps;
	}

	/**
	 * The entries, by ability name.
	 *
	 * @return array[]
	 */
	private static function abilities(): array {
		return [
			'super-duper/blocks-list'   => [
				'route'       => self::NS . '/blocks',
				'method'      => 'GET',
				'effect'      => 'read',
				'label'       => __( 'List blocks', 'ayecode-connect' ),
				'description' => __( 'List every block registered with Super Duper, with its slug, name, description and the text domain of the plugin it belongs to. Send textdomain to list one plugin\'s blocks. Use this to find the slug of a block.', 'ayecode-connect' ),
			],
			'super-duper/blocks-get'    => [
				'route'       => self::NS . '/blocks/(?P<slug>[a-z0-9_-]+)',
				'method'      => 'GET',
				'effect'      => 'read',
				'label'       => __( 'Get block', 'ayecode-connect' ),
				'description' => __( 'Get one block by its slug, with its icon, category, output types, settings tabs and every setting as the developer defined it. For the settings in the form used to build block content, use ai-schemas instead.', 'ayecode-connect' ),
			],
			'super-duper/ai-catalog'    => [
				'route'       => self::NS . '/ai/catalog',
				'method'      => 'GET',
				'effect'      => 'read',
				'label'       => __( 'Block catalog', 'ayecode-connect' ),
				'description' => __( 'Get the catalog for building a page from blocks: every block with its real block name, what it is for, what it can contain and its content settings. Style settings are left out; get them with ai-schemas. Send context (page, site, archive or single) to list only the blocks that fit.', 'ayecode-connect' ),
			],
			'super-duper/ai-schemas'    => [
				'route'       => self::NS . '/ai/schemas',
				'method'      => 'GET',
				'effect'      => 'read',
				'label'       => __( 'Block schemas', 'ayecode-connect' ),
				'description' => __( 'Get the full settings of chosen blocks, content and style, with the allowed values of each. Send blocks as a comma-separated list of block slugs from the catalog. Use this before changing the settings of a block.', 'ayecode-connect' ),
			],
			'super-duper/ai-vocabulary' => [
				'route'       => self::NS . '/ai/vocabulary',
				'method'      => 'GET',
				'effect'      => 'read',
				'label'       => __( 'HTML vocabulary', 'ayecode-connect' ),
				'description' => __( 'Get the rules for writing Bootstrap 5.3 HTML that ai-convert can turn into blocks: which elements and classes map to a block, and the custom elements for blocks that plain HTML cannot express. Read this before writing HTML to convert.', 'ayecode-connect' ),
			],
			// A POST, so it cannot be a `read`, but it saves nothing: the block tree is
			// returned to the caller, who decides what to do with it.
			'super-duper/ai-convert'    => [
				'route'       => self::NS . '/ai/convert',
				'method'      => 'POST',
				'effect'      => 'write',
				'idempotent'  => true,
				'label'       => __( 'Convert HTML to blocks', 'ayecode-connect' ),
				'description' => __( 'Convert a Bootstrap 5.3 HTML fragment into a tree of blocks. Send the fragment as html. Returns the blocks and a report of anything that could not be converted. Nothing is saved: the result is only returned.', 'ayecode-connect' ),
			],
		];
	}
}
