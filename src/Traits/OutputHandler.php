<?php
/**
 * WP Super Duper Output Handler Trait
 *
 * This trait contains all methods responsible for generating the final HTML
 * output for both widgets and shortcodes. It handles argument processing,
 * title rendering, and wrapping the content.
 *
 * @version 1.2.25
 */

namespace AyeCode\SuperDuper\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait OutputHandler {

	/**
	 * Blocks whose enqueue_scripts() has already run, keyed by base_id.
	 *
	 * Static rather than per-instance: the Registry caches one instance per base_id, but
	 * in widget mode WordPress's widget factory builds its own separate object, so a page
	 * carrying both the block and the widget of one class would otherwise attach the same
	 * inline script twice.
	 *
	 * @var array<string, bool>
	 */
	protected static $sd_scripts_done = [];

	/**
	 * Register the parent shortcode and its AJAX handler for block previews.
	 */
	public function register_shortcode() {
		add_shortcode( $this->base_id, [ $this, 'shortcode_output' ] );

		// The block preview request is answered by Registry::handle_ajax_shortcode() at
		// priority 1, which resolves the one class it needs; this per-instance handler
		// is kept for AJAX requests only, where it can at least fire.
		if ( wp_doing_ajax() ) {
			add_action( 'wp_ajax_super_duper_output_shortcode', [ $this, 'render_shortcode' ] );
		}
	}

	/**
	 * Render the shortcode via AJAX for Gutenberg block previews.
	 */
	public function render_shortcode() {
		check_ajax_referer( 'super_duper_output_shortcode', '_ajax_nonce', true );
		if ( ! current_user_can( 'edit_posts' ) ) { // More appropriate capability check
			wp_die();
		}

		global $post;
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		// The preview renders this post's data, so the user must be allowed to read it.
		if ( $post_id && current_user_can( 'read_post', $post_id ) ) {
			$post_obj = get_post( $post_id );
			if ( ! empty( $post_obj ) && empty( $post ) ) {
				$post = $post_obj;
			}
		}

		if ( isset( $_POST['shortcode'] ) && $_POST['shortcode'] ) {
			$is_preview       = \AyeCode\SuperDuper\Utils::is_preview();
			$shortcode_name   = sanitize_title_with_dashes( wp_unslash( $_POST['shortcode'] ) );
			$attributes_array = isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) ? wp_unslash( $_POST['attributes'] ) : [];
			$attributes       = '';

			if ( ! empty( $attributes_array ) ) {
				foreach ( $attributes_array as $key => $value ) {
					if ( is_array( $value ) ) {
						$value = implode( ',', $value );
					}
					// An empty string is kept: it is a setting emptied on purpose (a select put on
					// None), and the front end renders it that way. Dropping it made the preview
					// fall back to the setting's default, so None showed as the default colour.
					if ( ! empty( $value ) || '0' === $value || '' === $value ) { // Allow '0' as a value
						$value       = $is_preview ? \AyeCode\SuperDuper\Utils::encode_shortcodes( $value ) : $value;
						$attributes .= ' ' . esc_attr( sanitize_key( $key ) ) . "='" . esc_attr( $value ) . "'";
					}
				}
			}

			$shortcode = '[' . esc_attr( $shortcode_name ) . $attributes . ']';
			$content   = do_shortcode( $shortcode );

			if ( ! empty( $content ) && $is_preview ) {
				$content = \AyeCode\SuperDuper\Utils::decode_shortcodes( $content );
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shortcode's rendered HTML for the editor preview.
			echo $content;
		}
		wp_die();
	}

	/**
	 * The main output function for the shortcode.
	 *
	 * @param array  $args    The shortcode attributes.
	 * @param string $content The enclosed content, if any.
	 * @return string The rendered HTML.
	 */
	public function shortcode_output( $args = [], $content = '' ) {
		// Registry caches a single instance per base_id, and a block may render another
		// block of the same type inside its own output(). argument_values() writes
		// $this->instance, which get_instance_hash() and get_instance_style() read back,
		// so without this save/restore a nested render would leave the outer render
		// reading the inner one's state and emitting the wrong sdel- hash.
		$previous_instance   = $this->instance;
		$previous_actions    = $this->title_actions;
		$this->title_actions = '';

		try {
			return $this->render_shortcode_output( $args, $content );
		} finally {
			$this->instance      = $previous_instance;
			$this->title_actions = $previous_actions;
		}
	}

	/**
	 * The body of shortcode_output(). Split out so the public method can guarantee
	 * $this->instance is restored on every exit path, including the early return.
	 *
	 * @param array  $args    The shortcode attributes.
	 * @param string $content The enclosed content, if any.
	 * @return string The rendered HTML.
	 */
	private function render_shortcode_output( $args = [], $content = '' ) {
		$_instance = $args;
		$args      = $this->argument_values( $args );
		$args      = \AyeCode\SuperDuper\Utils::string_to_bool( $args );

		if ( ! empty( $content ) ) {
			$args['html'] = $content;
		}

		if ( ! \AyeCode\SuperDuper\Utils::is_preview() ) {
			$args = apply_filters( 'wp_super_duper_widget_display_callback', $args, $this, $_instance );
			if ( ! is_array( $args ) ) {
				return $args;
			}
		}

		$class  = isset( $this->options['widget_ops']['classname'] ) ? esc_attr( $this->options['widget_ops']['classname'] ) : '';
		$class .= ' sdel-' . $this->get_instance_hash();
		$class  = apply_filters( 'wp_super_duper_div_classname', $class, $args, $this );
		$class  = apply_filters( 'wp_super_duper_div_classname_' . $this->base_id, $class, $args, $this );

		$attrs = apply_filters( 'wp_super_duper_div_attrs', '', $args, $this );
		$attrs = apply_filters( 'wp_super_duper_div_attrs_' . $this->base_id, '', $args, $this );

		$shortcode_args = [];
		$output         = '';
		$no_wrap        = isset( $this->options['no_wrap'] ) && $this->options['no_wrap'] ? true : ( isset( $args['no_wrap'] ) && $args['no_wrap'] );
		$main_content   = $this->output( $args, $shortcode_args, $content );

		if ( $main_content ) {
			$this->maybe_enqueue_scripts();
		}

		if ( $main_content && ! $no_wrap ) {
			$output .= '<div class="' . esc_attr( $class ) . '" ' . $attrs . '>';
			if ( ! empty( $args['title'] ) || $this->get_title_actions( $args ) ) {
				$output .= $this->output_title( [], $args );
			}
			$output .= $main_content;
			$output .= '</div>';
		} elseif ( $main_content && $no_wrap ) {
			$output .= $main_content;
		}

		if ( \AyeCode\SuperDuper\Utils::is_preview() && empty( $output ) ) {
			$output = $this->preview_placeholder_text( '{{' . $this->base_id . '}}' );
		}

		return apply_filters( 'wp_super_duper_widget_output', $output, $args, $shortcode_args, $this );
	}

	/**
	 * Outputs the content of the widget.
	 *
	 * @param array $args     Display arguments including 'before_title', 'after_title', 'before_widget', and 'after_widget'.
	 * @param array $instance The settings for the particular instance of the widget.
	 */
	public function widget( $args, $instance ) {
		$args                = is_array( $args ) ? $args : [];
		$argument_values     = $this->argument_values( $instance );
		$argument_values     = \AyeCode\SuperDuper\Utils::string_to_bool( $argument_values );
		$this->title_actions = '';
		$output              = $this->output( $argument_values, $args );

		if ( $output ) {
			$this->maybe_enqueue_scripts();
		}
		$no_wrap = isset( $argument_values['no_wrap'] ) && $argument_values['no_wrap'];

		ob_start();
		if ( $output && ! $no_wrap ) {
			$class_original = $this->options['widget_ops']['classname'];
			$class          = $this->options['widget_ops']['classname'] . ' sdel-' . $this->get_instance_hash();

			$before_widget = ! empty( $args['before_widget'] ) ? str_replace( $class_original, $class, $args['before_widget'] ) : '';
			$before_widget = apply_filters( 'wp_super_duper_before_widget', $before_widget, $args, $instance, $this );
			$before_widget = apply_filters( 'wp_super_duper_before_widget_' . $this->base_id, $before_widget, $args, $instance, $this );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sidebar markup from the theme's register_sidebar().
			echo $before_widget;

			if ( $this->is_elementor_widget_output() ) {
				$class = apply_filters( 'wp_super_duper_div_classname', $class, $args, $this );
				$attrs = apply_filters( 'wp_super_duper_div_attrs', '', $args, $this );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is an attribute string from the wp_super_duper_div_attrs filter.
				echo "<span class='" . esc_attr( $class ) . "' " . $attrs . '>';
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output_title() returns it through wp_kses_post().
			echo $this->output_title( $args, $instance );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The block's rendered HTML, escaped where it is built.
			echo $output;

			if ( $this->is_elementor_widget_output() ) {
				echo '</span>';
			}

			$after_widget = ! empty( $args['after_widget'] ) ? $args['after_widget'] : '';
			$after_widget = apply_filters( 'wp_super_duper_after_widget', $after_widget, $args, $instance, $this );
			$after_widget = apply_filters( 'wp_super_duper_after_widget_' . $this->base_id, $after_widget, $args, $instance, $this );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sidebar markup from the theme's register_sidebar().
			echo $after_widget;

		} elseif ( \AyeCode\SuperDuper\Utils::is_preview() && empty( $output ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup around an esc_html() name.
			echo $this->preview_placeholder_text( '{{' . $this->base_id . '}}' );
		} elseif ( $output && $no_wrap ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The block's rendered HTML, escaped where it is built.
			echo $output;
		}
		$final_output = ob_get_clean();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The widget's finished HTML, each part escaped where it is built.
		echo apply_filters( 'wp_super_duper_widget_output', $final_output, $instance, $args, $this );
	}

	/**
	 * Placeholder for the main output logic, to be implemented by the child class.
	 *
	 * @param array  $args        The processed instance/shortcode settings.
	 * @param array  $widget_args The original widget display arguments.
	 * @param string $content     The enclosed shortcode content.
	 * @return string The main content HTML.
	 */
	public function output( $args = [], $widget_args = [], $content = '' ) {
		// This method should be overridden by the child class.
		return '';
	}

	/**
	 * Enqueue the frontend assets this block needs. Override in the child class.
	 *
	 * The framework calls this only when the block has actually rendered output, so
	 * anything enqueued here loads on those pages alone. Handles are registered by the
	 * plugin; a block only enqueues them and attaches its inline script.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		// This method should be overridden by the child class.
	}

	/**
	 * Call enqueue_scripts() once per block, at a point where the handles exist.
	 *
	 * A block theme renders the template before wp_head, so wp_enqueue_scripts has not
	 * fired yet and the handles we depend on are not registered. A classic theme renders
	 * during the_content or dynamic_sidebar, long after it fired and too late to hook.
	 * Both cases fail silently, so the framework picks the right one rather than leaving
	 * it to each block.
	 *
	 * @return void
	 */
	protected function maybe_enqueue_scripts() {
		// An AJAX render (the block editor preview, or a page builder's) never reaches
		// wp_footer, so nothing enqueued here would print. Page builder previews that render
		// a full page are not skipped: the block has to look right in the editor too.
		if ( isset( self::$sd_scripts_done[ $this->base_id ] ) || wp_doing_ajax() ) {
			return;
		}

		self::$sd_scripts_done[ $this->base_id ] = true;

		/**
		 * Fires the first time a block, shortcode or widget prints output on a page.
		 *
		 * AyeCode UI listens here to load its CSS and JS in auto mode, since a shortcode
		 * or widget gives it no block name to detect.
		 *
		 * @param string $base_id The block base ID.
		 * @param object $block   The block instance.
		 */
		do_action( 'wp_super_duper_rendered', $this->base_id, $this );

		if ( did_action( 'wp_enqueue_scripts' ) ) {
			$this->enqueue_scripts();
		} else {
			// Priority 20: core plugins register their handles from a wp_enqueue_scripts:10
			// callback added on init:10, so 10 wins or loses on hook order alone.
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ], 20 );
		}
	}

	/**
	 * Output the widget/shortcode title.
	 *
	 * @param array $args     The widget display arguments.
	 * @param array $instance The instance settings.
	 * @return string The rendered title HTML.
	 */
	public function output_title( $args, $instance = [] ) {
		$output  = '';
		$actions = $this->get_title_actions( $instance );

		// The title sits beside the element that takes the block's classes, so it gets the
		// block's entrance animation too, or it would stand still while the block plays in.
		// With actions the row takes it; without, the heading does.
		$reveal = '';
		if ( ! empty( $instance['entrance_animation'] ) && is_scalar( $instance['entrance_animation'] ) ) {
			$reveal = 'aui-reveal aui-reveal-' . sanitize_html_class( (string) $instance['entrance_animation'] );

			if ( ! empty( $instance['entrance_delay'] ) && is_scalar( $instance['entrance_delay'] ) ) {
				$reveal .= ' aui-reveal-delay-' . absint( $instance['entrance_delay'] );
			}
		}
		$title = isset( $instance['title'] ) && is_scalar( $instance['title'] ) ? (string) $instance['title'] : '';

		// The title is text the author typed for visitors to read, so it takes dynamic
		// data tags. They are resolved here, on the setting itself and before any
		// filter adds to it. The editor preview keeps the tag as typed.
		if ( '' !== $title && false !== strpos( $title, '{' ) && ! \AyeCode\SuperDuper\Utils::is_preview() ) {
			$title = \AyeCode\SuperDuper\Utils::replace_variables( $title );
		}

		if ( '' !== $title ) {
			/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
			$title = (string) apply_filters( 'widget_title', $title, $instance, $this->id_base );

			// A block attribute or shortcode attribute is not cleaned on save the way a
			// classic widget title is, so the title is cleaned where it is printed.
			$title = wp_kses_post( $title );
		}

		if ( '' !== $title ) {
			$before_title = isset( $args['before_title'] ) ? (string) $args['before_title'] : '';
			$after_title  = isset( $args['after_title'] ) ? (string) $args['after_title'] : '';

			if ( empty( $instance['widget_title_tag'] ) && '' !== $before_title ) {
				// A sidebar with no tag chosen: the theme supplies the heading.
				$output = $before_title . $title . $after_title;
			} else {
				// A block or a shortcode has no theme wrapper, and a title is a heading,
				// so with no tag chosen it is an h2. The style settings apply either way.
				$allowed_tags = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'div', 'p' ];
				$title_tag    = ! empty( $instance['widget_title_tag'] ) && in_array( $instance['widget_title_tag'], $allowed_tags, true ) ? $instance['widget_title_tag'] : 'h2';

				$title_classes = [];

				if ( ! empty( $instance['widget_title_size_class'] ) ) {
					$title_classes[] = sanitize_html_class( $instance['widget_title_size_class'] );
				}

				if ( ! empty( $instance['widget_title_align_class'] ) ) {
					$title_classes[] = sanitize_html_class( $instance['widget_title_align_class'] );
				}

				if ( ! empty( $instance['widget_title_color_class'] ) ) {
					$title_classes[] = 'text-' . sanitize_html_class( $instance['widget_title_color_class'] );
				}

				// A weight choice can hold two classes, such as "fw-bold fst-italic".
				if ( ! empty( $instance['widget_title_weight_class'] ) && is_scalar( $instance['widget_title_weight_class'] ) ) {
					foreach ( preg_split( '/\s+/', trim( (string) $instance['widget_title_weight_class'] ) ) as $weight_class ) {
						$title_classes[] = sanitize_html_class( $weight_class );
					}
				}

				if ( ! empty( $instance['widget_title_border_class'] ) ) {
					$title_classes[] = sanitize_html_class( $instance['widget_title_border_class'] );
				}

				if ( ! empty( $instance['widget_title_border_color_class'] ) ) {
					$title_classes[] = 'border-' . sanitize_html_class( $instance['widget_title_border_color_class'] );
				}

				// Margins and paddings, with the Bootstrap 5 start and end names. The
				// settings offer a number, "auto", or n1 to n5 for a negative margin.
				$spacing = [
					'mt' => 'mt',
					'mr' => 'me',
					'mb' => 'mb',
					'ml' => 'ms',
					'pt' => 'pt',
					'pr' => 'pe',
					'pb' => 'pb',
					'pl' => 'ps',
				];

				foreach ( $spacing as $key => $prefix ) {
					$value = isset( $instance[ 'widget_title_' . $key . '_class' ] ) && is_scalar( $instance[ 'widget_title_' . $key . '_class' ] ) ? (string) $instance[ 'widget_title_' . $key . '_class' ] : '';

					if ( $actions && 'mb' === $key ) {
						// The row carries the bottom margin, so the heading and the actions stay on one line.
						$title_classes[] = 'mb-0';
					} elseif ( preg_match( '/^(?:\d{1,2}|n[1-5]|auto)$/', $value ) && ( 'm' === $key[0] || ctype_digit( $value ) ) ) {
						$title_classes[] = $prefix . '-' . $value;
					}
				}

				if ( $reveal && ! $actions ) {
					$title_classes[] = $reveal;
				}

				$title_classes = array_filter( $title_classes );
				$class_attr    = $title_classes ? ' class="' . esc_attr( implode( ' ', $title_classes ) ) . '"' : '';

				$output = '<' . $title_tag . $class_attr . '>' . $title . '</' . $title_tag . '>';
			}
		}

		if ( $actions ) {
			$mb_value = isset( $instance['widget_title_mb_class'] ) && is_scalar( $instance['widget_title_mb_class'] ) ? (string) $instance['widget_title_mb_class'] : '';
			$mb       = preg_match( '/^(?:\d{1,2}|n[1-5]|auto)$/', $mb_value ) ? 'mb-' . $mb_value : 'mb-3';
			$output   = '<div class="sd-title-row d-flex align-items-center justify-content-between gap-4 ' . esc_attr( $mb . ( $reveal ? ' ' . $reveal : '' ) ) . '">' . ( $output ? $output : '<div></div>' ) . '<div class="sd-title-actions d-flex align-items-center gap-3 text-nowrap">' . $actions . '</div></div>';
		}

		return $output;
	}

	/**
	 * Put content on the end side of the title row: a view all link, pagination, carousel arrows.
	 *
	 * Call it from output(). The row prints even when the block has no title, with the actions on the end.
	 * Several calls append, in the order they were made.
	 *
	 * @param string $html Escaped HTML.
	 * @return void
	 */
	public function set_title_actions( $html ) {
		$this->title_actions .= (string) $html;
	}

	/**
	 * The title row actions for this render, with the filter applied.
	 *
	 * @param array $instance The instance settings.
	 * @return string
	 */
	public function get_title_actions( $instance = [] ) {
		/**
		 * Filters the content on the end side of a block's title row.
		 *
		 * @param string $html     Escaped HTML, empty when the block set nothing.
		 * @param array  $instance The instance settings.
		 * @param object $widget   The block instance.
		 */
		return (string) apply_filters( 'wp_super_duper_title_actions', $this->title_actions, $instance, $this );
	}

	/**
	 * The default value of every argument, keyed by argument name.
	 *
	 * Filled on the first render and used for every render after it, so a
	 * front end request never has to hold the full argument definitions.
	 *
	 * @var array|null
	 */
	private $argument_defaults = null;

	/**
	 * Get the argument values for an instance, applying defaults.
	 *
	 * Rendering needs one thing from the argument definitions: the default of
	 * each argument. The definitions themselves (titles, descriptions, option
	 * lists, editor wiring) are what the block editor needs, and on a front end
	 * request nothing asks for them after this point. Keeping them for the rest
	 * of the request cost 50 to 100 KB per rendered block type, a few MB on a
	 * page built from blocks, so the full set is released once the defaults have
	 * been read. Anything that asks for it later gets it rebuilt by
	 * get_arguments().
	 *
	 * @param array $instance The instance settings.
	 * @return array The processed argument values.
	 */
	public function argument_values( $instance ) {
		$argument_values = [];
		$this->instance  = $instance;

		if ( null === $this->argument_defaults ) {
			$arguments = ! empty( $this->arguments ) ? $this->arguments : $this->get_arguments();

			$this->argument_defaults = [];
			foreach ( $arguments as $key => $args ) {
				$this->argument_defaults[ $key ] = isset( $args['default'] ) ? $args['default'] : '';
			}

			if ( $this->is_front_end_render() ) {
				// Back to the constructor state, so a later get_arguments() rebuilds the full set.
				$this->arguments              = isset( $this->options['arguments'] ) ? $this->options['arguments'] : [];
				$this->_arguments_initialized = false;
			}
		}

		foreach ( $this->argument_defaults as $key => $default ) {
			$argument_values[ $key ] = isset( $instance[ $key ] ) ? $instance[ $key ] : $default;
		}

		return $argument_values;
	}

	/**
	 * Get the placeholder text to show if output is empty in a builder preview.
	 *
	 * @param string $name The name of the element.
	 * @return string The placeholder HTML.
	 */
	public function preview_placeholder_text( $name = '' ) {
		/* translators: %s: the block's placeholder name. */
		$text = sprintf( esc_html__( 'Placeholder for: %s', 'ayecode-connect' ), esc_html( $name ) );

		return "<div style='background:#0185ba33;padding: 10px;border: 4px #ccc dashed;'>" . $text . '</div>';
	}

	/**
	 * Tests if the current output is inside an Elementor widget container.
	 *
	 * @return bool
	 */
	public function is_elementor_widget_output() {
		return defined( 'ELEMENTOR_VERSION' ) && isset( $this->number ) && 'REPLACE_TO_ID' == $this->number;
	}
}
