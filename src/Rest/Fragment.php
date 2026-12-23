<?php
/**
 * The response envelope for REST endpoints that return HTML.
 *
 * @package AyeCode\SuperDuper\Rest
 */

namespace AyeCode\SuperDuper\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static helpers for fragment endpoints: routes under `/render/` that return
 * rendered HTML to the product's own JavaScript.
 *
 * Has no reference to any block class, so it can be lifted into its own package.
 */
class Fragment {

	/**
	 * Wrap HTML in the fragment envelope.
	 *
	 * The body is `{ "html": "..." }` plus `$extra`; an `html` key in `$extra` is ignored.
	 * The HTML is sent as given, so escaping is the template's job.
	 *
	 * @param string $html  The rendered HTML.
	 * @param array  $extra Optional. Further keys for the body.
	 * @return \WP_REST_Response
	 */
	public static function response( $html, $extra = [] ) {
		$body         = is_array( $extra ) ? $extra : [];
		$body['html'] = (string) $html;

		return new \WP_REST_Response( $body );
	}

	/**
	 * Run a callback that echoes and return what it printed.
	 *
	 * For templates and legacy render functions that print instead of
	 * returning. The buffer is closed if the callback throws, and the exception
	 * carries on to the caller.
	 *
	 * @param callable $callback The callback to run. It is called with no arguments.
	 * @return string The output.
	 * @throws \Throwable Whatever the callback throws.
	 */
	public static function capture( $callback ) {
		$level = ob_get_level();
		ob_start();

		try {
			call_user_func( $callback );
		} catch ( \Throwable $e ) {
			// Also closes any buffer the callback opened and left open.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			throw $e;
		}

		$output = '';
		while ( ob_get_level() > $level ) {
			$output = ob_get_clean() . $output;
		}

		return $output;
	}

	/**
	 * The scripts and styles enqueued so far, for a fragment that needs more than the
	 * page it lands in has loaded.
	 *
	 * A REST request prints no page, so whatever the rendered markup enqueued would be
	 * lost. Pass the result as the `assets` key of the envelope and have the script that
	 * asked for the fragment hand it to `AyeCode.load_assets()` before it inserts the HTML:
	 *
	 *     return Fragment::response( $html, [ 'assets' => Fragment::assets() ] );
	 *
	 * Dependencies are included, in load order. The client skips whatever the page already has.
	 *
	 * @return array{scripts: array<int, array<string, string>>, styles: array<int, array<string, string>>}
	 */
	public static function assets() {
		$assets = [
			'scripts' => [],
			'styles'  => [],
		];

		$registries = [
			'scripts' => wp_scripts(),
			'styles'  => wp_styles(),
		];

		foreach ( $registries as $type => $registry ) {
			$registry->all_deps( $registry->queue );

			foreach ( $registry->to_do as $handle ) {
				if ( empty( $registry->registered[ $handle ] ) ) {
					continue;
				}

				$item = $registry->registered[ $handle ];
				$src  = (string) $item->src;

				if ( $src ) {
					// Core registers its own files relative to the site.
					if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
						$src = $registry->base_url . $src;
					}

					if ( null !== $item->ver ) {
						$src = add_query_arg( 'ver', $item->ver ? $item->ver : $registry->default_version, $src );
					}

					$src = (string) apply_filters( 'scripts' === $type ? 'script_loader_src' : 'style_loader_src', $src, $handle );
				}

				$asset = [
					'handle' => $handle,
					'src'    => $src,
				];

				if ( 'scripts' === $type ) {
					// Localised data prints before the script, with anything added "before" it.
					$asset['before'] = trim( $registry->get_data( $handle, 'data' ) . "\n" . $registry->get_inline_script_data( $handle, 'before' ) );
					$asset['after']  = (string) $registry->get_inline_script_data( $handle, 'after' );
					$asset['attrs']  = $src ? self::script_attributes( $handle, $src ) : [];
				}

				if ( $src || ! empty( $asset['before'] ) || ! empty( $asset['after'] ) ) {
					$assets[ $type ][] = $asset;
				}
			}

			$registry->to_do = [];
		}

		return $assets;
	}

	/**
	 * The attributes code on the `script_loader_tag` filter gives a script's tag, other
	 * than its source: some SDKs are configured through `data-` attributes or need an id.
	 *
	 * @param string $handle The script's handle.
	 * @param string $src    Its URL.
	 * @return array<string, string>
	 */
	private static function script_attributes( $handle, $src ) {
		$attrs = [];
		$tag   = (string) apply_filters( 'script_loader_tag', sprintf( "<script src='%s' id='%s-js'></script>\n", esc_url( $src ), esc_attr( $handle ) ), $handle, $src ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Never printed: built to read what the filter adds to it.

		$processor = new \WP_HTML_Tag_Processor( $tag );

		if ( $processor->next_tag( 'script' ) ) {
			foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
				if ( 'src' !== $name ) {
					$value          = $processor->get_attribute( $name );
					$attrs[ $name ] = is_string( $value ) ? $value : '';
				}
			}
		}

		return $attrs;
	}
}
