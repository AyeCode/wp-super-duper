<?php

namespace AyeCode\SuperDuper\Ai;

/**
 * The AI button on blocks, on a site where AyeCode Connect is not active.
 *
 * The button itself is AyeCode Connect's. Until Connect is active the same button opens a pop-up that activates it, or
 * installs it from WordPress.org first. "Don't show this again" turns the button off for the site, in an option
 * Connect's own setting uses too (OPTION); it can be turned back on under Settings > AyeCode UI, or in Connect.
 *
 * A plugin that provides the real button returns true from the `ayecode_ai_button_provided` filter.
 */
class ConnectButton {

	/**
	 * Whether the AI button is shown: '1' (default) or '0'. Shared with AyeCode Connect.
	 */
	const OPTION = 'ayecode_ai_button';

	/**
	 * Connect's main file.
	 */
	const PLUGIN = 'ayecode-connect/ayecode-connect.php';

	/**
	 * The first Connect version with the AI button. Lower than any 3.0.0 pre-release.
	 */
	const MIN_VERSION = '3.0.0-alpha';

	/**
	 * The option the AyeCode UI settings screen saves to, and that screen's slug.
	 */
	const UI_SETTINGS = 'ayecode-ui-settings';

	const HANDLE = 'super-duper-ai-button';

	/**
	 * Register the hooks. Called by the Loader on plugins_loaded.
	 */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', [ static::class, 'enqueue' ] );
		add_action( 'rest_api_init', [ static::class, 'register_routes' ] );

		if ( is_admin() ) {
			add_filter( 'ayecode_settings_framework_sections_' . self::UI_SETTINGS, [ static::class, 'add_setting' ] );
			add_filter( 'option_' . self::UI_SETTINGS, [ static::class, 'read_setting' ] );
			add_action( 'ayecode_settings_framework_saved', [ static::class, 'save_setting' ], 10, 2 );
		}
	}

	/**
	 * Whether Connect, or another plugin, has the real button.
	 */
	protected static function is_provided(): bool {
		/**
		 * Filters whether the AI button on blocks is provided, so Super Duper does not show its own.
		 *
		 * @param bool $provided Whether a plugin provides it.
		 */
		return (bool) apply_filters( 'ayecode_ai_button_provided', false );
	}

	/**
	 * Whether the button is switched on for the site.
	 */
	protected static function is_on(): bool {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * What the current user can do about it.
	 *
	 * @return string 'activate', 'install', or '' to show nothing.
	 */
	protected static function offer(): string {
		if ( ! self::is_on() || self::is_provided() || ! current_user_can( 'manage_options' ) || ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) ) {
			return '';
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		// Active without providing the button: an older Connect. Updating it is the Plugins screen's business.
		if ( is_plugin_active( self::PLUGIN ) ) {
			return '';
		}

		if ( file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN ) ) {
			return current_user_can( 'activate_plugin', self::PLUGIN ) && self::is_new_enough( self::installed_version() ) ? 'activate' : '';
		}

		return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ) ? 'install' : '';
	}

	/**
	 * The version of the installed, inactive Connect.
	 */
	protected static function installed_version(): string {
		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . self::PLUGIN, false, false );

		return (string) $data['Version'];
	}

	/**
	 * Whether a version of Connect has the AI button.
	 *
	 * @param string $version The version.
	 */
	protected static function is_new_enough( string $version ): bool {
		return version_compare( $version, self::MIN_VERSION, '>=' );
	}

	/**
	 * Load the button in the block editor.
	 */
	public static function enqueue(): void {
		$offer = self::offer();

		if ( '' === $offer || ! defined( 'SUPER_DUPER_PLUGIN_URL' ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			SUPER_DUPER_PLUGIN_URL . 'assets/js/ai-button.js',
			[ 'wp-api-fetch', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks' ],
			SUPER_DUPER_VER,
			true
		);

		wp_localize_script(
			self::HANDLE,
			'sdAiButton',
			[
				'path' => '/' . RestApi::NAMESPACE . '/' . RestApi::BASE . '/button',
				'i18n' => [
					'label'   => __( 'Edit with AI', 'ayecode-connect' ),
					'title'   => __( 'Edit this block with AI', 'ayecode-connect' ),
					'text'    => 'activate' === $offer
						? __( 'Describe a change and the block is edited for you. This uses our free plugin AyeCode Connect, which is already on this site and only needs activating.', 'ayecode-connect' )
						: __( 'Describe a change and the block is edited for you. This uses our free plugin AyeCode Connect, which will be installed from WordPress.org and activated.', 'ayecode-connect' ),
					'enable'  => 'activate' === $offer ? __( 'Activate', 'ayecode-connect' ) : __( 'Install and activate', 'ayecode-connect' ),
					'hide'    => __( 'Don\'t show this again', 'ayecode-connect' ),
					'working' => __( 'One moment...', 'ayecode-connect' ),
					'done'    => __( 'AyeCode Connect is active. Save your work, then reload this page to use the AI button.', 'ayecode-connect' ),
					'reload'  => __( 'Reload', 'ayecode-connect' ),
					'failed'  => __( 'That did not work. Try it from the Plugins screen.', 'ayecode-connect' ),
				],
			]
		);
	}

	/**
	 * Register the route behind the pop-up's two buttons.
	 */
	public static function register_routes(): void {
		register_rest_route(
			RestApi::NAMESPACE,
			'/' . RestApi::BASE . '/button',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ static::class, 'handle' ],
				'permission_callback' => [ static::class, 'permission_check' ],
				'args'                => [
					'do' => [
						'required'    => true,
						'type'        => 'string',
						'enum'        => [ 'enable', 'hide' ],
						'description' => __( 'enable: install AyeCode Connect if needed and activate it. hide: turn the AI button off for the site.', 'ayecode-connect' ),
					],
				],
			]
		);
	}

	/**
	 * Only administrators; installing and activating are checked again when they happen.
	 */
	public static function permission_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Switch Connect on, or the button off.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		if ( 'hide' === $request['do'] ) {
			update_option( self::OPTION, '0', true );

			return [ 'done' => true ];
		}

		$offer = self::offer();

		if ( '' === $offer ) {
			return new \WP_Error( 'sd_ai_button_unavailable', __( 'AyeCode Connect cannot be activated here. Check the Plugins screen.', 'ayecode-connect' ), [ 'status' => 409 ] );
		}

		if ( 'install' === $offer ) {
			$installed = self::install();

			if ( is_wp_error( $installed ) ) {
				return $installed;
			}
		}

		$active = activate_plugin( self::PLUGIN );

		return is_wp_error( $active ) ? $active : [ 'done' => true ];
	}

	/**
	 * Install Connect from WordPress.org, when the version there has the AI button.
	 *
	 * @return true|\WP_Error
	 */
	protected static function install() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$info = plugins_api(
			'plugin_information',
			[
				'slug'   => dirname( self::PLUGIN ),
				'fields' => [ 'sections' => false ],
			]
		);

		if ( is_wp_error( $info ) ) {
			return $info;
		}

		if ( ! self::is_new_enough( (string) $info->version ) ) {
			return new \WP_Error( 'sd_ai_button_too_old', __( 'The version of AyeCode Connect on WordPress.org does not have this yet. Please check back soon.', 'ayecode-connect' ), [ 'status' => 409 ] );
		}

		$skin   = new \WP_Ajax_Upgrader_Skin();
		$result = ( new \Plugin_Upgrader( $skin ) )->install( $info->download_link );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $skin->get_errors()->has_errors() ) {
			return new \WP_Error( 'sd_ai_button_install', $skin->get_error_messages(), [ 'status' => 500 ] );
		}

		// Null when the file system wants credentials.
		return $result ? true : new \WP_Error( 'sd_ai_button_install', __( 'WordPress could not write to the plugins folder. Install AyeCode Connect from the Plugins screen.', 'ayecode-connect' ), [ 'status' => 500 ] );
	}

	/**
	 * The switch on the AyeCode UI settings screen. With Connect active the switch is on Connect's own AI screen.
	 *
	 * @param array $sections The screen's sections.
	 * @return array
	 */
	public static function add_setting( $sections ) {
		if ( ! is_array( $sections ) || self::is_provided() ) {
			return $sections;
		}

		$sections[] = [
			'id'     => 'ai',
			'name'   => __( 'AI', 'ayecode-connect' ),
			'icon'   => 'fa-solid fa-wand-magic-sparkles',
			'fields' => [
				[
					'id'          => self::OPTION,
					'type'        => 'toggle',
					'label'       => __( 'AI button on blocks', 'ayecode-connect' ),
					'description' => __( 'Show an AI button in the toolbar of our blocks in the block editor. It uses our free plugin AyeCode Connect, and offers to activate it.', 'ayecode-connect' ),
					'default'     => 1,
				],
			],
		];

		return $sections;
	}

	/**
	 * Show the switch as it is, whichever screen set it last.
	 *
	 * @param mixed $settings The AyeCode UI settings.
	 * @return mixed
	 */
	public static function read_setting( $settings ) {
		if ( is_array( $settings ) ) {
			$settings[ self::OPTION ] = self::is_on() ? 1 : 0;
		}

		return $settings;
	}

	/**
	 * Keep the switch in its own option when the AyeCode UI settings are saved.
	 *
	 * @param mixed  $settings    The saved settings.
	 * @param string $option_name The option they were saved to.
	 */
	public static function save_setting( $settings, $option_name ): void {
		if ( self::UI_SETTINGS === $option_name && is_array( $settings ) && isset( $settings[ self::OPTION ] ) && ! self::is_provided() ) {
			update_option( self::OPTION, empty( $settings[ self::OPTION ] ) ? '0' : '1', true );
		}
	}
}
