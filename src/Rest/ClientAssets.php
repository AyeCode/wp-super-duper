<?php
/**
 * Registers the shared REST client script.
 *
 * @package AyeCode\SuperDuper\Rest
 */

namespace AyeCode\SuperDuper\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers `assets/js/ayecode-api.js` (the `AyeCode.api` client) and its
 * settings object. It registers only: a product script lists the handle as a
 * dependency, so the client loads on the pages that use it and nowhere else.
 *
 * Has no reference to any block class, so it can be lifted into its own package.
 */
class ClientAssets {

	/**
	 * The script handle products list as a dependency.
	 */
	const HANDLE = 'ayecode-api';

	/**
	 * Register the script. Hooked to wp_enqueue_scripts and admin_enqueue_scripts, priority 1.
	 *
	 * Does nothing when the handle is already registered, so a second copy of
	 * the package or a second run of the hook cannot print the settings twice.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( wp_script_is( self::HANDLE, 'registered' ) || ! defined( 'SUPER_DUPER_PLUGIN_URL' ) ) {
			return;
		}

		$registered = wp_register_script(
			self::HANDLE,
			SUPER_DUPER_PLUGIN_URL . 'assets/js/ayecode-api.js',
			[],
			defined( 'SUPER_DUPER_VER' ) ? SUPER_DUPER_VER : false,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);

		if ( ! $registered ) {
			return;
		}

		// Position "before" keeps the script deferrable and puts the settings ahead of the client.
		wp_add_inline_script(
			self::HANDLE,
			'window.AyeCodeApiSettings = ' . wp_json_encode( self::settings() ) . ';',
			'before'
		);
	}

	/**
	 * The settings the client reads from `window.AyeCodeApiSettings`.
	 *
	 * The nonce is only created for a logged-in user. A logged-out nonce is the
	 * same for every visitor, protects nothing, and goes stale on a cached
	 * page, at which point REST answers every request with a 403.
	 *
	 * @return array{root: string, nonce: string, nonceEndpoint: string}
	 */
	public static function settings(): array {
		return [
			'root'          => esc_url_raw( rest_url() ),
			'nonce'         => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'nonceEndpoint' => admin_url( 'admin-ajax.php?action=rest-nonce' ),
		];
	}
}
