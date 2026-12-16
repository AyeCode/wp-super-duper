<?php
/**
 * Signatures for values a page hands back to a REST route.
 *
 * @package AyeCode\SuperDuper\Rest
 */

namespace AyeCode\SuperDuper\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs a value the server prints into a page, and checks it when the page sends it back.
 *
 * A block often has to tell a route what it was set up to do: which layout to render,
 * who a contact form emails. That travels through the browser, so a visitor could change
 * it. The block prints a signature made with a secret only the server has, and the route
 * refuses a value that no longer matches its signature.
 *
 * A nonce is not used because it expires and differs per user, which breaks on a cached
 * page, and because it says nothing about whether the value was altered.
 *
 * A signature never expires and is not tied to a visitor: it proves the server wrote the
 * value, not who is sending it or how often. It is not bot protection.
 *
 * Has no reference to any block class, so it can be lifted into its own package.
 */
class Signature {

	/**
	 * Sign a payload.
	 *
	 * @param string $payload The exact string that will be printed into the page.
	 * @param string $purpose What the payload is for, such as `blockstrap_contact`. A signature
	 *                        made for one purpose is refused for another, so name it after the
	 *                        one route that reads it.
	 * @return string A 64 character hex string.
	 */
	public static function sign( string $payload, string $purpose ): string {
		return hash_hmac( 'sha256', $purpose . '|' . $payload, wp_salt( 'nonce' ) );
	}

	/**
	 * Check a payload against its signature.
	 *
	 * Pass the payload exactly as it arrived, before decoding or sanitizing it: the
	 * signature covers the string, and a changed byte fails the check.
	 *
	 * @param string $payload   The payload as received.
	 * @param string $signature The signature received with it.
	 * @param string $purpose   What the payload is for, as given when it was signed.
	 * @return bool
	 */
	public static function verify( string $payload, string $signature, string $purpose ): bool {
		return '' !== $signature && '' !== $purpose && hash_equals( self::sign( $payload, $purpose ), $signature );
	}
}
