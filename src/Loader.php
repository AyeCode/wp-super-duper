<?php
/**
 * WP Super Duper Loader
 *
 * Instantiated by the package-loader.php negotiation step (Step 3).
 * Registers any global framework-level hooks. Per-widget hooks are
 * registered inside initialize_super_duper() in the Initializer trait.
 *
 * @version 3.0.4-beta
 */

namespace AyeCode\SuperDuper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Loader {

	/**
	 * Boot the framework.
	 *
	 * At this stage all classes are autoloadable and constants are defined.
	 * Loads the global function files that cannot be autoloaded, then ensures
	 * WP_Super_Duper resolves to the winning copy's class.
	 */
	public function __construct() {
		$includes = SUPER_DUPER_INCLUDES_PATH;

		// Core helper functions (build_aui_class, build_aui_styles, etc.). They cannot be autoloaded.
		if ( ! function_exists( 'sd_build_aui_class' ) ) {
			require_once $includes . 'functions.php';
			require_once $includes . 'helpers.php';
		}

		// Deprecated sd_get_* field shims, loaded separately so the core utilities
		// are always available even when a consuming plugin has already loaded these.
		if ( ! function_exists( 'sd_get_margin_input' ) ) {
			require_once $includes . 'functions-deprecated.php';
		}

		// Alias WP_Super_Duper to the winning copy; the guard avoids a duplicate-alias error.
		if ( ! class_exists( 'WP_Super_Duper' ) ) {
			if ( defined( 'SUPER_DUPER_LOAD_WIDGET' ) && SUPER_DUPER_LOAD_WIDGET === true ) {
				class_alias( 'AyeCode\\SuperDuper\\SuperDuperWidget', 'WP_Super_Duper' );
			} else {
				class_alias( 'AyeCode\\SuperDuper\\SuperDuper', 'WP_Super_Duper' );
			}
		}

		// Boot the Registry at widgets_init:99, before the widget factory at 100.
		add_action( 'widgets_init', [ 'AyeCode\\SuperDuper\\Registry', 'boot' ], 99 );

		// A block saved under a name it has since dropped renders under its current one.
		add_filter( 'render_block_data', [ 'AyeCode\\SuperDuper\\BlockAliases', 'render_block_data' ] );

		add_action( 'rest_api_init', [ 'AyeCode\\SuperDuper\\RestApi', 'register_routes' ] );
		add_action( 'rest_api_init', [ 'AyeCode\\SuperDuper\\Ai\\RestApi', 'register_routes' ] );
		add_action( 'rest_api_init', [ 'AyeCode\\SuperDuper\\DynamicData\\RestApi', 'register_routes' ] );

		// The AI button on blocks while AyeCode Connect, which provides it, is not active.
		Ai\ConnectButton::register();

		// The shared REST client (AyeCode.api) is registered, never enqueued; products depend on
		// the handle. Also on `init`: WordPress drops a script printed with an unregistered handle.
		add_action( 'init', [ 'AyeCode\\SuperDuper\\Rest\\ClientAssets', 'register' ], 1 );
		add_action( 'wp_enqueue_scripts', [ 'AyeCode\\SuperDuper\\Rest\\ClientAssets', 'register' ], 1 );
		add_action( 'admin_enqueue_scripts', [ 'AyeCode\\SuperDuper\\Rest\\ClientAssets', 'register' ], 1 );

		// The abilities bridge. Core fires these hooks only when the Abilities API registry is
		// asked for, so a normal request just registers two hooks.
		add_action( 'wp_abilities_api_categories_init', [ 'AyeCode\\SuperDuper\\Abilities\\Bridge', 'register_categories' ] );
		add_action( 'wp_abilities_api_init', [ 'AyeCode\\SuperDuper\\Abilities\\Bridge', 'register_abilities' ] );

		// Super Duper's own routes as abilities. A callable array, so the class loads
		// only when the bridge asks for the maps.
		add_filter( 'ayecode_abilities_map', [ 'AyeCode\\SuperDuper\\Abilities\\Map', 'add_map' ] );

		// Registered here rather than from a block constructor. On the lazy frontend path
		// a constructor does not run until a shortcode renders during the_content, by which
		// point wp_head has already fired and admin-ajax has already dispatched.
		add_action( 'wp_head', [ 'AyeCode\\SuperDuper\\Utils', 'generator' ], 99 );
		add_action( 'admin_head', [ 'AyeCode\\SuperDuper\\Utils', 'generator' ], 99 );

		add_action( 'wp_ajax_super_duper_get_widget_settings', [ 'AyeCode\\SuperDuper\\SuperDuper', 'get_widget_settings' ] );
		add_action( 'wp_ajax_super_duper_get_picker', [ 'AyeCode\\SuperDuper\\SuperDuper', 'get_picker' ] );
	}
}
