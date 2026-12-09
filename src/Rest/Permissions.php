<?php
/**
 * Permission checks shared by AyeCode REST controllers.
 *
 * @package AyeCode\SuperDuper\Rest
 */

namespace AyeCode\SuperDuper\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static permission helpers for use in a route's `permission_callback`.
 *
 * Has no reference to any block class, so it can be lifted into its own package.
 */
class Permissions {

	/**
	 * The Origin check for a route that anonymous visitors may call.
	 *
	 * A request that carries an `Origin` header WordPress does not allow is
	 * refused. A request with no `Origin` header is allowed: browsers always
	 * send one on a cross-site `fetch` POST, so an attacker's page cannot leave
	 * it out, while mobile apps and server-side integrations send none.
	 *
	 * This stops cross-site posts (including login CSRF) and never goes stale
	 * on a cached page, which a logged-out nonce does. It is not bot
	 * protection.
	 *
	 * Usable directly: `'permission_callback' => [ Permissions::class, 'public_request' ]`.
	 *
	 * @param \WP_REST_Request|null $request Optional. The request, as WordPress passes it to a
	 *                                       permission callback. Its `Origin` header is preferred
	 *                                       over the one of the HTTP request when it has one.
	 * @return true|\WP_Error True, or a 403 error with code `ayecode_rest_forbidden_origin`.
	 */
	public static function public_request( $request = null ) {
		$origin = '';

		if ( $request instanceof \WP_REST_Request ) {
			$origin = (string) $request->get_header( 'origin' );
		}

		if ( '' === $origin ) {
			$origin = (string) get_http_origin();
		}

		// No header at all: an app, a server-side integration or a same-origin GET.
		if ( '' === $origin ) {
			return true;
		}

		if ( is_allowed_http_origin( $origin ) || self::is_own_origin( $origin ) ) {
			return true;
		}

		return new \WP_Error(
			'ayecode_rest_forbidden_origin',
			__( 'Sorry, requests from this origin are not allowed.', 'ayecode-connect' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Whether an origin is this site's own, port included.
	 *
	 * Core builds its allowed origins from the host alone, so a site served on
	 * a port other than 80 or 443 (`localhost:8080`, a staging box) has its own
	 * `Origin` header refused by is_allowed_http_origin(). The scheme is not
	 * compared, as in core, which allows both http and https for its own host.
	 *
	 * @param string $origin The `Origin` header.
	 * @return bool
	 */
	private static function is_own_origin( $origin ) {
		$authority = self::authority( $origin );

		if ( '' === $authority ) {
			return false;
		}

		return self::authority( home_url() ) === $authority || self::authority( site_url() ) === $authority;
	}

	/**
	 * The lower-case `host` or `host:port` of a URL, or an empty string when it has no host.
	 *
	 * @param string $url A URL or an `Origin` header value.
	 * @return string
	 */
	private static function authority( $url ) {
		$parts = wp_parse_url( (string) $url );

		if ( empty( $parts['host'] ) ) {
			return '';
		}

		return strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
	}
}
