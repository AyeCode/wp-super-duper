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
	 * The body is `{ "html": "..." }` plus whatever `$extra` adds, such as a
	 * modal title or a redirect URL. `html` always holds `$html`: an `html`
	 * key in `$extra` is ignored.
	 *
	 * The HTML is sent as given. Escaping is the job of the template that made it.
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
}
