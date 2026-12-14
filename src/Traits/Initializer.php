<?php

namespace AyeCode\SuperDuper\Traits;

/**
 * WP Super Duper Initializer Trait
 *
 * This trait handles the complex construction and initialization logic for the
 * WP_Super_Duper class. It is used by both shell classes to ensure consistent
 * setup and hook registration.
 *
 * @version 1.2.25
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Initializer {

	/**
	 * The main initialization method for the framework.
	 *
	 * This replaces the original __construct method and is called by the shell classes.
	 *
	 * @param array $options The configuration options for the instance.
	 * @param bool  $is_widget_context True if the class is being used as a widget.
	 */
	public function initialize_super_duper( $options, $is_widget_context ) {
		// Block and shortcode are the default. Widget is opt-in: it is the only output type
		// that forces WordPress to instantiate the class on every page load, so a class has
		// to ask for it. Keep this in sync with the tuple passed to ayecode_sd_register().
		if ( empty( $options['output_types'] ) ) {
			$options['output_types'] = [ 'block', 'shortcode' ];
		}

		$this->base_id = $options['base_id'];

		// FIX: Set the id_base property to prevent undefined property errors.
		$this->id_base = $options['base_id'];

		// Manually set the 'id' property for backwards compatibility.
		$this->id = $options['base_id'];

		// Filter the options before processing.
		$options       = apply_filters( 'wp_super_duper_options', $options );
		$options       = apply_filters( "wp_super_duper_options_{$this->base_id}", $options );
		$options       = $this->add_name_from_key( $options );
		$this->options = $options;

		$this->arguments = isset( $options['arguments'] ) ? $options['arguments'] : [];

		// Nested blocks cannot function as widgets.
		if ( ! empty( $this->options['nested-block'] ) ) {
			if ( empty( $this->options['output_types'] ) ) {
				$this->options['output_types'] = [ 'shortcode', 'block' ];
			} elseif ( ( $key = array_search( 'widget', $this->options['output_types'] ) ) !== false ) {
				unset( $this->options['output_types'][ $key ] );
			}
		}

		// Call the parent WP_Widget constructor ONLY when in a widget context.
		if ( $is_widget_context && ( empty( $this->options['output_types'] ) || in_array( 'widget', $this->options['output_types'] ) ) ) {
			parent::__construct( $options['base_id'], $options['name'], $options['widget_ops'] );
		}

		if ( isset( $options['class_name'] ) ) {
			$this->class_name = $options['class_name'];
			$this->register_shortcode();

			if ( function_exists( 'fusion_builder_map' ) ) {
				add_action( 'init', [ $this, 'register_fusion_element' ] );
			}
			if ( class_exists( '\Bricks\Elements', false ) ) {
				add_action( 'init', [ $this, 'load_bricks_element_class' ] );
			}

			//          global $oooonce;
			//          if ( !empty($this->options['base_id']) && (
			//              $this->options['base_id'] === 'bs_text'
			//              || $this->options['base_id'] === 'super_card'
			//              || $this->options['base_id'] === 'bs_search'
			//              || $this->options['base_id'] === 'bs_container'
			//              )
			//          ) {
			//              // @todo testing
			////                echo '@@@'.$this->options['base_id'];exit;
			////                add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_block_assets' ] );
			//              add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_assets' ] );
			//          }elseif ( empty( $this->options['output_types'] ) || in_array( 'block', $this->options['output_types'] ) ) {
			//              if(! $oooonce) add_action( 'admin_enqueue_scripts', array( $this, 'register_block' ) );
			//              $oooonce = true;
			//          }

			// The editor only loads in wp-admin, so the hook can only fire there. On a
			// visitor's page it would be one dead hook entry per rendered block type.
			if ( is_admin() ) {
				add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_assets' ] );
			}
		}

		// Add the shared admin scripts and styles only once per request.
		if ( ! \AyeCode\SuperDuper\State::$widget_scripts_done ) {
			\AyeCode\SuperDuper\State::$widget_scripts_done = true;

			// The widget form script and style are printed on the widgets screen and in
			// the Customizer, both wp-admin. On a visitor's page the handles exist but never
			// print, so the strings would sit in $wp_scripts and $wp_styles for nothing.
			if ( is_admin() ) {
				// Same script on both handles: build the buffer once, not twice.
				$widget_js = $this->widget_js();
				wp_add_inline_script( 'admin-widgets', $widget_js );
				wp_add_inline_script( 'customize-controls', $widget_js );
				wp_add_inline_style( 'widgets', $this->widget_css() );
			}

			add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'elementor_editor_styles' ] );

			// Shortcode inserter button hooks.
			add_action( 'media_buttons', [ $this, 'wp_media_buttons' ], 1 );
			add_action( 'media_buttons', [ __CLASS__, 'shortcode_insert_button' ] );

			if ( function_exists( 'generate_sections_sections_metabox' ) ) {
				add_action( 'generate_sections_metabox', [ __CLASS__, 'shortcode_insert_button_script' ] );
			}
			if ( function_exists( 'et_builder_is_tb_admin_screen' ) && et_builder_is_tb_admin_screen() ) {
				add_thickbox();
				add_action( 'admin_footer', [ __CLASS__, 'shortcode_insert_button_script' ] );
			}

			if ( \AyeCode\SuperDuper\Utils::is_preview() ) {
				add_action( 'wp_footer', [ __CLASS__, 'shortcode_insert_button_script' ] );
				add_action( 'elementor/editor/after_enqueue_scripts', [ __CLASS__, 'shortcode_insert_button_script' ] );
			}

			add_action( 'wp_print_footer_scripts', [ __CLASS__, 'maybe_cornerstone_builder' ] );

			// The AJAX handlers and the generator meta tag are registered by Loader at
			// plugins_loaded. They must not depend on a block having been instantiated.
		}

		do_action( 'wp_super_duper_widget_init', $options, $this );

		// On a visitor's page only output() will run, and it reads a handful of these
		// keys. The rest (edit and save components, output template, tabs, icon,
		// keywords, supports, transforms, example, AI hints) is for the editor, the
		// widget form, the REST API and the page builders, which never run in this
		// request. A fresh array, not unset(): unset leaves the hash capacity allocated.
		if ( $this->is_front_end_render() ) {
			$this->options = array_intersect_key( $this->options, self::$front_end_option_keys );
		}
	}

	/**
	 * The option keys the front-end output path reads, as array keys.
	 *
	 * Checked against the framework and every GeoDirectory and BlockStrap block:
	 * nothing in an output() reads $this->options at all.
	 *
	 * @var array<string, true>
	 */
	private static $front_end_option_keys = [
		'base_id'      => true,
		'name'         => true,
		'class_name'   => true,
		'textdomain'   => true,
		'output_types' => true,
		'widget_ops'   => true,
		'no_wrap'      => true,
		'nested-block' => true,
		'arguments'    => true,
	];
}
