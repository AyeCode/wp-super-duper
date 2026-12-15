<?php
/**
 * WP Super Duper Utilities Trait
 *
 * This trait contains a collection of general-purpose helper and utility methods
 * used by the WP_Super_Duper class.
 *
 * @version 1.2.25
 */

namespace AyeCode\SuperDuper\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Utilities {

	/**
	 * Output the version in the header as a meta tag.
	 *
	 * @deprecated Registered by Loader as Utils::generator(); kept for callers.
	 */
	public function generator() {
		\AyeCode\SuperDuper\Utils::generator();
	}

	/**
	 * Set the 'name' key for each argument from its array key.
	 *
	 * @param array $options The options array containing arguments.
	 * @param bool  $arguments_only True if the passed array is just the arguments.
	 * @return array The modified options array.
	 */
	private function add_name_from_key( $options, $arguments_only = false ) {
		if ( ! $arguments_only && ! empty( $options['arguments'] ) ) {
			$wrapped = empty( $options['no_wrap'] );
			if ( $wrapped ) {
				$options['arguments'] = $this->offer_title_tags( $options['arguments'] );
			}

			foreach ( $options['arguments'] as $key => $val ) {
				$options['arguments'][ $key ]['name'] = $key;
				if ( ! empty( $val['dynamic_data'] ) && ! ( $wrapped && 'title' === $key ) ) {
					$this->dynamic_fields[ $key ] = 'number' === ( $val['type'] ?? '' ) ? 'number' : true;
				}
			}
		} elseif ( $arguments_only && is_array( $options ) && ! empty( $options ) ) {
			$wrapped = empty( $this->options['no_wrap'] );
			if ( $wrapped ) {
				$options = $this->offer_title_tags( $options );
			}

			foreach ( $options as $key => $val ) {
				$options[ $key ]['name'] = $key;
				if ( ! empty( $val['dynamic_data'] ) && ! ( $wrapped && 'title' === $key ) ) {
					$this->dynamic_fields[ $key ] = 'number' === ( $val['type'] ?? '' ) ? 'number' : true;
				}
			}
		}
		return $options;
	}

	/**
	 * Offer the dynamic data picker on the block title field.
	 *
	 * output_title() resolves tags in the title of every block that prints its
	 * wrapper, so the field that holds it offers them. Only tags that give text or a
	 * number are listed, as the title prints their value as text. The title is left
	 * out of render_dynamic_fields(): output_title() is the one place it is resolved.
	 * A block with no wrapper prints no title, so its fields are left as they are.
	 * A block sets 'dynamic_data' => false on its title to opt out.
	 *
	 * @param array $arguments The block arguments.
	 * @return array The arguments, with the title field flagged.
	 */
	private function offer_title_tags( array $arguments ): array {
		if ( ! isset( $arguments['title'] ) || ! is_array( $arguments['title'] ) || isset( $arguments['title']['dynamic_data'] ) ) {
			return $arguments;
		}

		if ( 'text' === ( $arguments['title']['type'] ?? '' ) ) {
			$arguments['title']['dynamic_data'] = [ 'text', 'number' ];
		}

		return $arguments;
	}

	/**
	 * Give the quotes inside a dynamic data tag back to it.
	 *
	 * A block setting reaches the block with its quotes written as entities, so
	 * {post_meta:price @fallback:'On request'} arrived as @fallback:&#039;On request&#039;
	 * and was printed as it stood. Only the text between a tag's braces is touched, and
	 * what a tag prints is escaped by the tag itself.
	 *
	 * @param mixed $value A setting's value.
	 * @return mixed
	 */
	private static function unescape_tag_quotes( $value ) {
		if ( ! is_string( $value ) || false === strpos( $value, '{' ) || false === strpos( $value, '&' ) ) {
			return $value;
		}

		return (string) preg_replace_callback(
			'/\{[^{}]*\}/',
			static fn( array $tag ): string => str_replace( [ '&#039;', '&#39;', '&apos;', '&quot;' ], [ "'", "'", "'", '"' ], $tag[0] ),
			$value
		);
	}

	/**
	 * Replace any dynamic data variables in fields marked as dynamic.
	 *
	 * @param array $args The instance arguments.
	 * @return array The arguments with dynamic data replaced.
	 */
	public function render_dynamic_fields( $args ) {
		if ( empty( $this->dynamic_fields ) ) {
			return $args;
		}

		$is_preview = \AyeCode\SuperDuper\Utils::is_preview();

		foreach ( $this->dynamic_fields as $key => $val ) {
			if ( ! isset( $args[ $key ] ) ) {
				continue;
			}

			if ( 'number' === $val ) {
				// A number field holds a number or a tag that gives one. The tag is resolved
				// in a preview too, as the block can do nothing with the tag itself, and a
				// value that does not come out numeric falls back to the field's default.
				if ( is_string( $args[ $key ] ) && false !== strpos( $args[ $key ], '{' ) ) {
					$number       = trim( \AyeCode\SuperDuper\Utils::replace_variables( $args[ $key ] ) );
					$args[ $key ] = is_numeric( $number ) ? $number : ( $this->argument_defaults[ $key ] ?? '' );
				}
			} elseif ( ! $is_preview ) {
				$args[ $key ] = \AyeCode\SuperDuper\Utils::replace_variables( self::unescape_tag_quotes( $args[ $key ] ) );
			}
		}

		return $args;
	}

	/**
	 * Tracks whether set_arguments() has been called and merged into $this->arguments.
	 */
	private bool $_arguments_initialized = false;

	/**
	 * Get the arguments for the instance, applying filters.
	 *
	 * @return array The filtered arguments.
	 */
	public function get_arguments() {
		if ( ! $this->_arguments_initialized ) {
			$this->_arguments_initialized = true;
			if ( method_exists( $this, 'set_arguments' ) ) {
				$builder_args    = $this->set_arguments();
				$this->arguments = array_merge( $this->arguments, is_array( $builder_args ) ? $builder_args : [] );
			}
			$this->arguments = $this->resolve_argument_options( $this->arguments );
		}

		$this->arguments = apply_filters( 'wp_super_duper_arguments', $this->arguments, $this->options, $this->instance );
		$this->arguments = $this->add_name_from_key( $this->arguments, true );

		if ( ! empty( $this->arguments['title']['value'] ) ) {
			$this->arguments['title']['value'] = wp_kses_post( $this->arguments['title']['value'] );
		}

		return $this->arguments;
	}

	/**
	 * Resolve option lists given as callables.
	 *
	 * A field's `options` may be an array or a callable returning one. The lists
	 * feed the settings form (editor, widget form, shortcode inserter, page
	 * builders, REST config, AI schema), which all read the arguments after this,
	 * so a callable is invoked here, once, and only when a form can be shown. On a
	 * visitor's page the arguments are compiled only for the defaults, so the
	 * callable is never run and the field gets an empty list. Everything
	 * downstream always sees an array.
	 *
	 * Accepted: a closure (or any invokable object) or the name of a function that
	 * exists. An array is always an option list, never a callable, so a method is
	 * given as `fn() => $this->method()`. A plain string that is not a defined
	 * function is left alone.
	 *
	 * @param array $arguments The compiled arguments.
	 * @return array The arguments with every options list an array.
	 */
	protected function resolve_argument_options( array $arguments ) {
		$editor = ! $this->is_front_end_render();

		foreach ( $arguments as $key => $argument ) {
			if ( ! is_array( $argument ) || ! isset( $argument['options'] ) || is_array( $argument['options'] ) ) {
				continue;
			}

			$options = $argument['options'];

			if ( is_string( $options ) ) {
				if ( ! function_exists( $options ) ) {
					continue;
				}
			} elseif ( ! is_object( $options ) || ! is_callable( $options ) ) {
				continue;
			}

			$arguments[ $key ]['options'] = $editor ? (array) call_user_func( $options ) : [];
		}

		return $arguments;
	}

	/**
	 * Placeholder for setting arguments in the child class.
	 *
	 * @return array An empty array by default.
	 */
	public function set_arguments() {
		return $this->arguments;
	}

	/**
	 * Get the URL path to the current folder.
	 *
	 * @return string The calculated URL.
	 */
	public function get_url() {
		if ( ! $this->url ) {
			$content_dir = wp_normalize_path( untrailingslashit( WP_CONTENT_DIR ) );
			$content_url = untrailingslashit( content_url() );

			$file_dir  = str_replace( '/includes/traits', '', wp_normalize_path( __DIR__ ) );
			$this->url = trailingslashit( str_replace( $content_dir, $content_url, $file_dir ) );
		}
		return $this->url;
	}

	/**
	 * Get an instance hash that will be unique to the type and settings.
	 *
	 * @return string A crc32b hash of the instance settings.
	 */
	public function get_instance_hash() {
		$instance_string = $this->base_id . serialize( $this->instance );
		return hash( 'crc32b', $instance_string );
	}

	/**
	 * Generate and enqueue inline styles scoped to the unique instance class.
	 *
	 * Uses wp_add_inline_style() instead of raw <style> tags. If the standard
	 * block-editor handle is not registered (frontend/widget context), falls back
	 * to a lightweight registered no-src handle.
	 *
	 * Returns an empty string; callers that previously appended the return value
	 * to widget HTML output will see no change in behaviour.
	 *
	 * @param array $rules An array of CSS rules (selector suffix → declarations).
	 * @return string Always empty: styles are enqueued, not returned.
	 */
	public function get_instance_style( $rules = [] ) {
		if ( empty( $rules ) ) {
			return '';
		}

		$rules         = array_unique( $rules );
		$instance_hash = $this->get_instance_hash();
		$css           = '';

		foreach ( $rules as $rule ) {
			$css .= ".sdel-{$instance_hash} {$rule}";
		}

		// Prefer the block-editor handle when in an editor context.
		$handle = wp_style_is( 'super-duper-universal-block-editor', 'registered' )
			? 'super-duper-universal-block-editor'
			: 'sd-instance-styles';

		// Register a no-src handle for frontend contexts where the block-editor
		// stylesheet isn't present (widgets, classic editor, page builders).
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, [], false, false );
		}

		wp_add_inline_style( $handle, $css );

		// A registered handle prints nothing until it is enqueued. Block themes
		// render blocks before the head, classic themes print it in the footer.
		if ( ! wp_style_is( $handle, 'enqueued' ) ) {
			wp_enqueue_style( $handle );
		}

		return '';
	}

	/**
	 * Convert an array of attributes to a string for use in HTML or JS.
	 *
	 * @param array $custom_attributes The attributes to convert.
	 * @param bool  $html              True to format for HTML, false for JS object.
	 * @return string The formatted attributes string.
	 */
	public function array_to_attributes( $custom_attributes, $html = false ) {
		$attributes = '';
		if ( ! empty( $custom_attributes ) ) {
			foreach ( $custom_attributes as $key => $val ) {
				if ( is_array( $val ) ) {
					$attributes .= $key . ': {' . $this->array_to_attributes( $val, $html ) . '},';
				} else {
					$attributes .= $html ? ' ' . esc_attr( $key ) . "='" . esc_attr( $val ) . "' " : "'$key': '$val',";
				}
			}
		}
		return $attributes;
	}

	/**
	 * Replace block attributes placeholders with the proper JS naming.
	 *
	 * @param string $string The string with placeholders.
	 * @param bool   $no_wrap True to avoid wrapping in quotes.
	 * @return string The processed string.
	 */
	public function block_props_replace( $string, $no_wrap = false ) {
		if ( $no_wrap ) {
			$string = str_replace( [ '[%', '%]', '%:checked]' ], [ 'props.attributes.', '', '' ], $string );
		} else {
			$string = str_replace( [ '![%', '[%', '%]', '%:checked]' ], [ "'+!props.attributes.", "'+props.attributes.", "+'", "+'" ], $string );
		}
		return $string;
	}

	/**
	 * Checks if the current call is an AJAX call to get the block content.
	 *
	 * @return bool True if it's a block content AJAX call.
	 */
	public function is_block_content_call() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects which request this is; the handler checks the nonce.
		return wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'super_duper_output_shortcode' == $_REQUEST['action'];
	}

	/**
	 * Handle media_buttons hook to prevent conflicts.
	 */
	public function wp_media_buttons() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects the UpSolution builder request; nothing is changed.
		if ( defined( 'US_CORE_DIR' ) && ! empty( $_REQUEST['action'] ) && 'us_ajax_hb_get_ebuilder_html' == $_REQUEST['action'] ) {
			\AyeCode\SuperDuper\State::$insert_button_done = true;
		}
	}

	/**
	 * Generates block transformation rules for the Gutenberg editor.
	 *
	 * @param string $block_name The name of the block.
	 * @param array  $config     The transformation configuration.
	 * @return string The generated JS for the transforms property.
	 */
	public function generate_block_transforms( $block_name, array $config ) {
		$js = "transforms: {\n";
		foreach ( [ 'from', 'to' ] as $direction ) {
			if ( empty( $config[ $direction ] ) ) {
				continue;
			}
			$entry       = $config[ $direction ];
			$blocks      = $entry['blocks'];
			$arg_map     = $entry['args'];
			$destructure = '{ ' . implode( ', ', array_keys( $arg_map ) ) . ' }';

			$js .= "    $direction: [\n";
			$js .= "        {\n";
			$js .= "            type: 'block',\n";
			$js .= "            blocks: [ '" . implode( "', '", $blocks ) . "' ],\n";
			$js .= "            transform: ( $destructure ) => {\n";
			$js .= "                return wp.blocks.createBlock( '{$block_name}', {\n";
			foreach ( $arg_map as $src => $tgt ) {
				$js .= '                    ' . ( ( $src === $tgt ) ? $src : "$tgt: $src" ) . ",\n";
			}
			$js .= "                } );\n";
			$js .= "            },\n";
			$js .= "        },\n";
			$js .= "    ],\n";
		}
		$js .= "},\n";
		return $js;
	}

	/**
	 * Whether this is a plain front end render, where only output() will run.
	 *
	 * The editor, the REST block renderer, AJAX and the page builder previews may
	 * ask for the full argument definitions or the editor options after a render,
	 * so they keep them. A visitor's page only ever calls output().
	 *
	 * @return bool
	 */
	protected function is_front_end_render() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_is_json_request() ) {
			return false;
		}

		// WP-CLI is tooling (the block audit reads the example attributes), not a visitor.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}

		return ! \AyeCode\SuperDuper\Utils::is_preview();
	}
}
