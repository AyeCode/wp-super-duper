<?php

namespace AyeCode\SuperDuper;

/**
 * WP Super Duper Utility Class
 *
 * Standalone, stateless static methods used throughout the framework.
 * Supersedes the global helper functions defined in includes/helpers.php
 * and includes/functions.php.
 */
class Utils {

	/**
	 * Checks if the current request is for any page builder's preview mode.
	 *
	 * @return bool True if a builder preview is detected, false otherwise.
	 */
	/**
	 * Output the package version as a meta tag in the head.
	 *
	 * Static so Loader can register it at plugins_loaded, independent of whether
	 * any block is ever instantiated: on the lazy path a block constructor runs
	 * during the_content, long after wp_head has fired.
	 */
	public static function generator(): void {
		$file        = str_replace( [ '/', '\\' ], '/', realpath( __FILE__ ) );
		$plugins_dir = str_replace( [ '/', '\\' ], '/', realpath( WP_PLUGIN_DIR ) );

		// Find source plugin/theme of SD
		$source = [];
		if ( strpos( $file, $plugins_dir ) !== false ) {
			$source = explode( '/', plugin_basename( $file ) );
		} elseif ( function_exists( 'get_theme_root' ) ) {
			$themes_dir = str_replace( [ '/', '\\' ], '/', realpath( get_theme_root() ) );

			if ( strpos( $file, $themes_dir ) !== false ) {
				$source = explode( '/', ltrim( str_replace( $themes_dir, '', $file ), '/' ) );
			}
		}

		echo '<meta name="generator" content="WP Super Duper v' . esc_attr( SUPER_DUPER_VER ) . '"' . ( ! empty( $source[0] ) ? ' data-sd-source="' . esc_attr( $source[0] ) . '"' : '' ) . ' />';
	}

	/**
	 * Detect whether we are inside a page-builder preview/editor context.
	 *
	 * @return bool
	 */
	public static function is_preview(): bool {
		// These request flags only tell which page builder is asking, so a block can show its
		// preview. Nothing is changed on the strength of them, and each builder verifies its own request.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		// Check for Elementor
		if ( isset( $_REQUEST['elementor-preview'] ) || ( is_admin() && isset( $_REQUEST['action'] ) && 'elementor' == $_REQUEST['action'] ) || ( isset( $_REQUEST['action'] ) && 'elementor_ajax' == $_REQUEST['action'] ) ) {
			return true;
		}
		// Check for Divi
		if ( isset( $_REQUEST['et_fb'] ) || isset( $_REQUEST['et_pb_preview'] ) ) {
			return true;
		}
		// Check for Beaver Builder
		if ( isset( $_REQUEST['fl_builder'] ) ) {
			return true;
		}
		// Check for SiteOrigin
		if ( ! empty( $_REQUEST['siteorigin_panels_live_editor'] ) ) {
			return true;
		}
		// Check for Cornerstone
		if ( ! empty( $_REQUEST['cornerstone_preview'] ) || basename( $_SERVER['REQUEST_URI'] ) == 'cornerstone-endpoint' ) {
			return true;
		}
		// Check for Fusion Builder (Avada)
		if ( ! empty( $_REQUEST['fb-edit'] ) || ! empty( $_REQUEST['fusion_load_nonce'] ) ) {
			return true;
		}
		// Check for Oxygen
		if ( ! empty( $_REQUEST['ct_builder'] ) || ( ! empty( $_REQUEST['action'] ) && ( substr( $_REQUEST['action'], 0, 11 ) === 'oxy_render_' || substr( $_REQUEST['action'], 0, 10 ) === 'ct_render_' ) ) ) {
			return true;
		}
		// Check for Kallyas Zion
		if ( function_exists( 'znhg_kallyas_theme_config' ) && ! empty( $_REQUEST['zn_pb_edit'] ) ) {
			return true;
		}
		// Check for Bricks Builder
		if ( function_exists( 'bricks_is_builder' ) && ( bricks_is_builder() || bricks_is_builder_call() ) ) {
			return true;
		}
		// Check for Gutenberg AJAX render
		if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'super_duper_output_shortcode' == $_REQUEST['action'] ) {
			return true;
		}
		// Check for the dynamic data picker's REST preview
		if ( State::$dynamic_data_preview ) {
			return true;
		}

		return false;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Converts boolean-like strings in an array to actual booleans.
	 *
	 * @param array $options The array to process.
	 * @return array The processed array.
	 */
	public static function string_to_bool( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}
		foreach ( $options as $key => $val ) {
			if ( 'false' === $val ) {
				$options[ $key ] = false;
			} elseif ( 'true' === $val ) {
				$options[ $key ] = true;
			}
		}
		return $options;
	}

	/**
	 * Encodes special characters and shortcode tags for safe transport.
	 *
	 * @param string $content The content to encode.
	 * @return string The encoded content.
	 */
	public static function encode_shortcodes( string $content ): string {
		$trans   = [
			'&#91;'     => '&#091;',
			'&#93;'     => '&#093;',
			'&amp;#91;' => '&#091;',
			'&amp;#93;' => '&#093;',
			'&lt;'      => '&0lt;',
			'&gt;'      => '&0gt;',
			'&amp;lt;'  => '&0lt;',
			'&amp;gt;'  => '&0gt;',
		];
		$content = strtr( $content, $trans );

		$trans = [
			'[' => '&#91;',
			']' => '&#93;',
			'<' => '&lt;',
			'>' => '&gt;',
			'"' => '&quot;',
			"'" => '&#39;',
		];
		return strtr( $content, $trans );
	}

	/**
	 * Decodes special characters and shortcode tags back to their original form.
	 *
	 * @param string $content The content to decode.
	 * @return string The decoded content.
	 */
	public static function decode_shortcodes( string $content ): string {
		$trans   = [
			'&#91;'     => '[',
			'&#93;'     => ']',
			'&amp;#91;' => '[',
			'&amp;#93;' => ']',
			'&lt;'      => '<',
			'&gt;'      => '>',
			'&amp;lt;'  => '<',
			'&amp;gt;'  => '>',
			'&quot;'    => '"',
			'&apos;'    => "'",
		];
		$content = strtr( $content, $trans );

		$trans = [
			'&#091;'     => '&#91;',
			'&#093;'     => '&#093;',
			'&amp;#091;' => '&#91;',
			'&amp;#093;' => '&#093;',
			'&0lt;'      => '&lt;',
			'&0gt;'      => '&gt;',
			'&amp;0lt;'  => '&lt;',
			'&amp;0gt;'  => '&gt;',
		];
		return strtr( $content, $trans );
	}

	/**
	 * Return the list of wp-admin page filenames where widget registration should be skipped.
	 *
	 * @return array
	 */
	public static function pagenow_exclude() {
		return apply_filters(
			'sd_pagenow_exclude',
			[
				'upload.php',
				'edit-comments.php',
				'edit-tags.php',
				'index.php',
				'media-new.php',
				'options-discussion.php',
				'options-writing.php',
				'edit.php',
				'themes.php',
				'users.php',
			]
		);
	}

	/**
	 * Return widget class names that should be excluded from registration.
	 *
	 * @return array
	 */
	public static function widget_exclude() {
		return apply_filters( 'sd_widget_exclude', [] );
	}

	/**
	 * Parse a "key|value,key2|value2" attributes string into an associative array.
	 *
	 * Borrowed from Elementor; strips unsafe attributes (on*, href).
	 *
	 * @param string $attributes_string The raw attributes string.
	 * @param string $delimiter         Pair delimiter (default ',').
	 * @return array
	 */
	public static function parse_custom_attributes( $attributes_string, $delimiter = ',' ) {
		$attributes = explode( $delimiter, $attributes_string );
		$result     = [];

		foreach ( $attributes as $attribute ) {
			$attr_key_value = explode( '|', $attribute );

			$attr_key = mb_strtolower( $attr_key_value[0] );

			// Remove any not-allowed characters.
			preg_match( '/[-_a-z0-9]+/', $attr_key, $attr_key_matches );

			if ( empty( $attr_key_matches[0] ) ) {
				continue;
			}

			$attr_key = $attr_key_matches[0];

			// Avoid Javascript events and unescaped href.
			if ( 'href' === $attr_key || 'on' === substr( $attr_key, 0, 2 ) ) {
				continue;
			}

			// Whoever can write a post fills this field in. These load an address or markup
			// on some element, or are run as code by a script library that reads attributes
			// (Alpine x-*, htmx hx-*, Vue v-*).
			if ( in_array( $attr_key, [ 'src', 'srcdoc', 'action', 'formaction', 'data', 'ping' ], true ) || preg_match( '/^(?:x|hx|v)-/', $attr_key ) ) {
				continue;
			}

			$attr_value = isset( $attr_key_value[1] ) ? trim( $attr_key_value[1] ) : '';

			// Inline CSS gets the filter WordPress applies to a style attribute in post content.
			if ( 'style' === $attr_key ) {
				$attr_value = safecss_filter_attr( $attr_value );

				if ( '' === $attr_value ) {
					continue;
				}
			}

			$result[ $attr_key ] = $attr_value;
		}

		return $result;
	}

	/**
	 * Build an escaped HTML attributes string from a settings array.
	 *
	 * Handles 'custom', 'new_window' and 'nofollow' keys.
	 *
	 * @param array $args Settings array (typically from shortcode/widget output).
	 * @return string Space-separated, escaped HTML attribute pairs ready to embed.
	 */
	public static function build_attributes_string_escaped( $args ) {
		$attributes     = [];
		$string_escaped = '';

		if ( ! empty( $args['custom'] ) ) {
			$attributes = self::parse_custom_attributes( $args['custom'] );
		}

		// new window
		if ( ! empty( $args['new_window'] ) ) {
			$attributes['target'] = '_blank';
		}

		// nofollow
		if ( ! empty( $args['nofollow'] ) ) {
			$attributes['rel'] = isset( $attributes['rel'] ) ? $attributes['rel'] . ' nofollow' : 'nofollow';
		}

		if ( ! empty( $attributes ) ) {
			foreach ( $attributes as $key => $val ) {
				$string_escaped .= esc_attr( $key ) . '="' . esc_attr( $val ) . '" ';
			}
		}

		return $string_escaped;
	}

	/**
	 * Build a Bootstrap utility class string from a settings array.
	 *
	 * Converts individual field values (margins, padding, colours, display, flex,
	 * border, background, etc.) into a single space-separated CSS class string.
	 * This needs to be kept in sync with the JS version in src/Assets/BlockEditorAssets.php
	 *
	 * @param array $args Settings array from a widget/shortcode instance.
	 * @return string
	 */
	public static function build_aui_class( $args ) {

		$classes = [];

		$p_ml = 'ms-';
		$p_mr = 'me-';
		$p_pl = 'ps-';
		$p_pr = 'pe-';

		// margins.
		if ( isset( $args['mt'] ) && '' !== $args['mt'] ) {
			$classes[] = 'mt-' . sanitize_html_class( $args['mt'] );
			$mt        = $args['mt'];
		} else {
			$mt = null;
		}
		if ( isset( $args['mr'] ) && '' !== $args['mr'] ) {
			$classes[] = $p_mr . sanitize_html_class( $args['mr'] );
			$mr        = $args['mr'];
		} else {
			$mr = null;
		}
		if ( isset( $args['mb'] ) && '' !== $args['mb'] ) {
			$classes[] = 'mb-' . sanitize_html_class( $args['mb'] );
			$mb        = $args['mb'];
		} else {
			$mb = null;
		}
		if ( isset( $args['ml'] ) && '' !== $args['ml'] ) {
			$classes[] = $p_ml . sanitize_html_class( $args['ml'] );
			$ml        = $args['ml'];
		} else {
			$ml = null;
		}

		// margins tablet.
		if ( isset( $args['mt_md'] ) && '' !== $args['mt_md'] ) {
			$classes[] = 'mt-md-' . sanitize_html_class( $args['mt_md'] );
			$mt_md     = $args['mt_md'];
		} else {
			$mt_md = null;
		}
		if ( isset( $args['mr_md'] ) && '' !== $args['mr_md'] ) {
			$classes[] = $p_mr . 'md-' . sanitize_html_class( $args['mr_md'] );
			$mr_md     = $args['mr_md'];
		} else {
			$mr_md = null;
		}
		if ( isset( $args['mb_md'] ) && '' !== $args['mb_md'] ) {
			$classes[] = 'mb-md-' . sanitize_html_class( $args['mb_md'] );
			$mb_md     = $args['mb_md'];
		} else {
			$mb_md = null;
		}
		if ( isset( $args['ml_md'] ) && '' !== $args['ml_md'] ) {
			$classes[] = $p_ml . 'md-' . sanitize_html_class( $args['ml_md'] );
			$ml_md     = $args['ml_md'];
		} else {
			$ml_md = null;
		}

		// margins desktop.
		if ( isset( $args['mt_lg'] ) && '' !== $args['mt_lg'] ) {
			if ( null == $mt && null == $mt_md ) {
				$classes[] = 'mt-' . sanitize_html_class( $args['mt_lg'] );
			} else {
				$classes[] = 'mt-lg-' . sanitize_html_class( $args['mt_lg'] );
			}
		}
		if ( isset( $args['mr_lg'] ) && '' !== $args['mr_lg'] ) {
			if ( null == $mr && null == $mr_md ) {
				$classes[] = $p_mr . sanitize_html_class( $args['mr_lg'] );
			} else {
				$classes[] = $p_mr . 'lg-' . sanitize_html_class( $args['mr_lg'] );
			}
		}
		if ( isset( $args['mb_lg'] ) && '' !== $args['mb_lg'] ) {
			if ( null == $mb && null == $mb_md ) {
				$classes[] = 'mb-' . sanitize_html_class( $args['mb_lg'] );
			} else {
				$classes[] = 'mb-lg-' . sanitize_html_class( $args['mb_lg'] );
			}
		}
		if ( isset( $args['ml_lg'] ) && '' !== $args['ml_lg'] ) {
			if ( null == $ml && null == $ml_md ) {
				$classes[] = $p_ml . sanitize_html_class( $args['ml_lg'] );
			} else {
				$classes[] = $p_ml . 'lg-' . sanitize_html_class( $args['ml_lg'] );
			}
		}

		// padding.
		if ( isset( $args['pt'] ) && '' !== $args['pt'] ) {
			$classes[] = 'pt-' . sanitize_html_class( $args['pt'] );
			$pt        = $args['pt'];
		} else {
			$pt = null;
		}
		if ( isset( $args['pr'] ) && '' !== $args['pr'] ) {
			$classes[] = $p_pr . sanitize_html_class( $args['pr'] );
			$pr        = $args['pr'];
		} else {
			$pr = null;
		}
		if ( isset( $args['pb'] ) && '' !== $args['pb'] ) {
			$classes[] = 'pb-' . sanitize_html_class( $args['pb'] );
			$pb        = $args['pb'];
		} else {
			$pb = null;
		}
		if ( isset( $args['pl'] ) && '' !== $args['pl'] ) {
			$classes[] = $p_pl . sanitize_html_class( $args['pl'] );
			$pl        = $args['pl'];
		} else {
			$pl = null;
		}

		// padding tablet.
		if ( isset( $args['pt_md'] ) && '' !== $args['pt_md'] ) {
			$classes[] = 'pt-md-' . sanitize_html_class( $args['pt_md'] );
			$pt_md     = $args['pt_md'];
		} else {
			$pt_md = null;
		}
		if ( isset( $args['pr_md'] ) && '' !== $args['pr_md'] ) {
			$classes[] = $p_pr . 'md-' . sanitize_html_class( $args['pr_md'] );
			$pr_md     = $args['pr_md'];
		} else {
			$pr_md = null;
		}
		if ( isset( $args['pb_md'] ) && '' !== $args['pb_md'] ) {
			$classes[] = 'pb-md-' . sanitize_html_class( $args['pb_md'] );
			$pb_md     = $args['pb_md'];
		} else {
			$pb_md = null;
		}
		if ( isset( $args['pl_md'] ) && '' !== $args['pl_md'] ) {
			$classes[] = $p_pl . 'md-' . sanitize_html_class( $args['pl_md'] );
			$pl_md     = $args['pl_md'];
		} else {
			$pl_md = null;
		}

		// padding desktop.
		if ( isset( $args['pt_lg'] ) && '' !== $args['pt_lg'] ) {
			if ( null == $pt && null == $pt_md ) {
				$classes[] = 'pt-' . sanitize_html_class( $args['pt_lg'] );
			} else {
				$classes[] = 'pt-lg-' . sanitize_html_class( $args['pt_lg'] );
			}
		}
		if ( isset( $args['pr_lg'] ) && '' !== $args['pr_lg'] ) {
			if ( null == $pr && null == $pr_md ) {
				$classes[] = $p_pr . sanitize_html_class( $args['pr_lg'] );
			} else {
				$classes[] = $p_pr . 'lg-' . sanitize_html_class( $args['pr_lg'] );
			}
		}
		if ( isset( $args['pb_lg'] ) && '' !== $args['pb_lg'] ) {
			if ( null == $pb && null == $pb_md ) {
				$classes[] = 'pb-' . sanitize_html_class( $args['pb_lg'] );
			} else {
				$classes[] = 'pb-lg-' . sanitize_html_class( $args['pb_lg'] );
			}
		}
		if ( isset( $args['pl_lg'] ) && '' !== $args['pl_lg'] ) {
			if ( null == $pl && null == $pl_md ) {
				$classes[] = $p_pl . sanitize_html_class( $args['pl_lg'] );
			} else {
				$classes[] = $p_pl . 'lg-' . sanitize_html_class( $args['pl_lg'] );
			}
		}

		// row cols, mobile, tablet, desktop
		if ( ! empty( $args['row_cols'] ) && '' !== $args['row_cols'] ) {
			$classes[] = sanitize_html_class( 'row-cols-' . $args['row_cols'] );
			$row_cols  = $args['row_cols'];
		} else {
			$row_cols = null;
		}
		if ( ! empty( $args['row_cols_md'] ) && '' !== $args['row_cols_md'] ) {
			$classes[]   = sanitize_html_class( 'row-cols-md-' . $args['row_cols_md'] );
			$row_cols_md = $args['row_cols_md'];
		} else {
			$row_cols_md = null;
		}
		if ( ! empty( $args['row_cols_lg'] ) && '' !== $args['row_cols_lg'] ) {
			if ( null == $row_cols && null == $row_cols_md ) {
				$classes[] = sanitize_html_class( 'row-cols-' . $args['row_cols_lg'] );
			} else {
				$classes[] = sanitize_html_class( 'row-cols-lg-' . $args['row_cols_lg'] );
			}
		}

		// columns, mobile, tablet, desktop
		if ( ! empty( $args['col'] ) && '' !== $args['col'] ) {
			$classes[] = sanitize_html_class( 'col-' . $args['col'] );
			$col       = $args['col'];
		} else {
			$col = null;
		}
		if ( ! empty( $args['col_md'] ) && '' !== $args['col_md'] ) {
			$classes[] = sanitize_html_class( 'col-md-' . $args['col_md'] );
			$col_md    = $args['col_md'];
		} else {
			$col_md = null;
		}
		if ( ! empty( $args['col_lg'] ) && '' !== $args['col_lg'] ) {
			if ( null == $col && null == $col_md ) {
				$classes[] = sanitize_html_class( 'col-' . $args['col_lg'] );
			} else {
				$classes[] = sanitize_html_class( 'col-lg-' . $args['col_lg'] );
			}
		}

		// border
		if ( isset( $args['border'] ) && ( 'none' == $args['border'] || '0' === $args['border'] || 0 === $args['border'] ) ) {
			$classes[] = 'border-0';
		} elseif ( ! empty( $args['border'] ) ) {
			$border_class = 'border';
			if ( ! empty( $args['border_type'] ) && strpos( $args['border_type'], '-0' ) === false ) {
				$border_class = '';
			}
			$classes[] = $border_class . ' border-' . sanitize_html_class( $args['border'] );
		}

		// border radius type
		if ( ! empty( $args['rounded'] ) ) {
			$classes[] = sanitize_html_class( $args['rounded'] );
		}

		// border radius size BS4
		if ( isset( $args['rounded_size'] ) && in_array( $args['rounded_size'], [ 'sm', 'lg' ] ) ) {
			$classes[] = 'rounded-' . sanitize_html_class( $args['rounded_size'] );
			// if we set a size then we need to remove "rounded" if set
			if ( ( $key = array_search( 'rounded', $classes ) ) !== false ) {
				unset( $classes[ $key ] );
			}
		} else {
			// border radius size, mobile, tablet, desktop
			if ( isset( $args['rounded_size'] ) && '' !== $args['rounded_size'] ) {
				$classes[]    = sanitize_html_class( 'rounded-' . $args['rounded_size'] );
				$rounded_size = $args['rounded_size'];
			} else {
				$rounded_size = null;
			}
			if ( isset( $args['rounded_size_md'] ) && '' !== $args['rounded_size_md'] ) {
				$classes[]       = sanitize_html_class( 'rounded-md-' . $args['rounded_size_md'] );
				$rounded_size_md = $args['rounded_size_md'];
			} else {
				$rounded_size_md = null;
			}
			if ( isset( $args['rounded_size_lg'] ) && '' !== $args['rounded_size_lg'] ) {
				if ( null == $rounded_size && null == $rounded_size_md ) {
					$classes[] = sanitize_html_class( 'rounded-' . $args['rounded_size_lg'] );
				} else {
					$classes[] = sanitize_html_class( 'rounded-lg-' . $args['rounded_size_lg'] );
				}
			}
		}

		// aspect ratio (Bootstrap .ratio responsive embed wrapper)
		if ( ! empty( $args['ratio'] ) ) {
			$classes[] = 'ratio';
			$classes[] = 'ratio-' . sanitize_html_class( $args['ratio'] );
		}

		// background
		if ( ! empty( $args['bg'] ) ) {
			$classes[] = 'bg-' . sanitize_html_class( $args['bg'] );
		}

		// background image fixed bg_image_fixed this helps fix a iOS bug
		if ( ! empty( $args['bg_image_fixed'] ) ) {
			$classes[] = 'bg-image-fixed';
		}

		// text_color
		if ( ! empty( $args['text_color'] ) ) {
			$classes[] = 'text-' . sanitize_html_class( $args['text_color'] );
		}

		// text_align
		if ( ! empty( $args['text_justify'] ) ) {
			$classes[] = 'text-justify';
		} else {
			if ( ! empty( $args['text_align'] ) ) {
				$classes[]  = sanitize_html_class( $args['text_align'] );
				$text_align = $args['text_align'];
			} else {
				$text_align = null;
			}
			if ( ! empty( $args['text_align_md'] ) && '' !== $args['text_align_md'] ) {
				$classes[]     = sanitize_html_class( $args['text_align_md'] );
				$text_align_md = $args['text_align_md'];
			} else {
				$text_align_md = null;
			}
			if ( ! empty( $args['text_align_lg'] ) && '' !== $args['text_align_lg'] ) {
				if ( null == $text_align && null == $text_align_md ) {
					$classes[] = sanitize_html_class( str_replace( '-lg', '', $args['text_align_lg'] ) );
				} else {
					$classes[] = sanitize_html_class( $args['text_align_lg'] );
				}
			}
		}

		// display
		if ( ! empty( $args['display'] ) ) {
			$classes[] = sanitize_html_class( $args['display'] );
			$display   = $args['display'];
		} else {
			$display = null;
		}
		if ( ! empty( $args['display_md'] ) && '' !== $args['display_md'] ) {
			$classes[]  = sanitize_html_class( $args['display_md'] );
			$display_md = $args['display_md'];
		} else {
			$display_md = null;
		}
		if ( ! empty( $args['display_lg'] ) && '' !== $args['display_lg'] ) {
			if ( null == $display && null == $display_md ) {
				$classes[] = sanitize_html_class( str_replace( '-lg', '', $args['display_lg'] ) );
			} else {
				$classes[] = sanitize_html_class( $args['display_lg'] );
			}
		}

		// bgtus - background transparent until scroll
		if ( ! empty( $args['bgtus'] ) ) {
			$classes[] = sanitize_html_class( 'bg-transparent-until-scroll' );
		}

		// cscos - change color scheme on scroll
		if ( ! empty( $args['bgtus'] ) && ! empty( $args['cscos'] ) ) {
			$classes[] = sanitize_html_class( 'color-scheme-flip-on-scroll' );
		}

		// hover animations
		if ( ! empty( $args['hover_animations'] ) ) {
			$classes[] = self::sanitize_html_classes( str_replace( ',', ' ', $args['hover_animations'] ) );
		}

		if ( ! empty( $args['hover_icon_animation'] ) ) {
			$classes[] = sanitize_html_class( $args['hover_icon_animation'] );
		}

		// Entrance animation, played by the AyeCode UI script.
		if ( ! empty( $args['entrance_animation'] ) ) {
			$classes[] = 'aui-reveal aui-reveal-' . sanitize_html_class( $args['entrance_animation'] );
			if ( ! empty( $args['entrance_delay'] ) ) {
				$classes[] = 'aui-reveal-delay-' . absint( $args['entrance_delay'] );
			}
		}

		// absolute_position
		if ( ! empty( $args['absolute_position'] ) ) {
			if ( 'top-left' === $args['absolute_position'] ) {
				$classes[] = 'start-0 top-0';
			} elseif ( 'top-center' === $args['absolute_position'] ) {
				$classes[] = 'start-50 top-0 translate-middle';
			} elseif ( 'top-right' === $args['absolute_position'] ) {
				$classes[] = 'end-0 top-0';
			} elseif ( 'center-left' === $args['absolute_position'] ) {
				$classes[] = 'start-0 top-50';
			} elseif ( 'center' === $args['absolute_position'] ) {
				$classes[] = 'start-50 top-50 translate-middle';
			} elseif ( 'center-right' === $args['absolute_position'] ) {
				$classes[] = 'end-0 top-50';
			} elseif ( 'bottom-left' === $args['absolute_position'] ) {
				$classes[] = 'start-0 bottom-0';
			} elseif ( 'bottom-center' === $args['absolute_position'] ) {
				$classes[] = 'start-50 bottom-0 translate-middle';
			} elseif ( 'bottom-right' === $args['absolute_position'] ) {
				$classes[] = 'end-0 bottom-0';
			}
		}

		// build classes from build keys
		$build_keys = self::get_class_build_keys();
		if ( ! empty( $build_keys ) ) {
			foreach ( $build_keys as $key ) {
				if ( substr( $key, -4 ) == '-MTD' ) {
					$k = str_replace( '-MTD', '', $key );

					// Mobile, Tablet, Desktop
					if ( ! empty( $args[ $k ] ) && '' !== $args[ $k ] ) {
						$classes[] = sanitize_html_class( $args[ $k ] );
						$v         = $args[ $k ];
					} else {
						$v = null;
					}
					if ( ! empty( $args[ $k . '_md' ] ) && '' !== $args[ $k . '_md' ] ) {
						$classes[] = sanitize_html_class( $args[ $k . '_md' ] );
						$v_md      = $args[ $k . '_md' ];
					} else {
						$v_md = null;
					}
					if ( ! empty( $args[ $k . '_lg' ] ) && '' !== $args[ $k . '_lg' ] ) {
						if ( null == $v && null == $v_md ) {
							$classes[] = sanitize_html_class( str_replace( '-lg', '', $args[ $k . '_lg' ] ) );
						} else {
							$classes[] = sanitize_html_class( $args[ $k . '_lg' ] );
						}
					}
				} else {
					if ( 'font_size' == $key && ! empty( $args[ $key ] ) && 'custom' == $args[ $key ] ) {
						continue;
					}
					if ( ! empty( $args[ $key ] ) ) {
						$classes[] = self::sanitize_html_classes( $args[ $key ] );
					}
				}
			}
		}

		if ( ! empty( $classes ) ) {
			$classes = array_unique( array_filter( array_map( 'trim', $classes ) ) );
		}

		return implode( ' ', $classes );
	}

	/**
	 * Replace dynamic data tags in a string, for example {post_title} or
	 * {current_date:Y @fallback:'n/a'}. See DynamicData\Grammar for the syntax.
	 *
	 * @param string $text The text containing tags.
	 * @return string The text with tags replaced by their escaped values.
	 */
	public static function replace_variables( string $text ): string {
		return DynamicData\Renderer::render( $text );
	}

	// -------------------------------------------------------------------------
	// Style helpers
	// -------------------------------------------------------------------------

	/**
	 * Build an inline CSS style string from a widget/shortcode arguments array.
	 *
	 * This needs to be kept in sync with the JS version in src/Assets/BlockEditorAssets.php
	 *
	 * Free-text values (custom colors, gradient, background image URL, line height,
	 * max height) are validated as CSS values before they are used. Block attributes
	 * survive kses, so a contributor can store anything in them; without this a value
	 * such as "red;position:fixed;..." would add its own declarations to the attribute.
	 * Attribute escaping alone does not stop that, since ";" and ":" are legal there.
	 *
	 * The return value is escaped for use inside a double-quoted attribute. Callers
	 * that want the whole attribute should use build_aui_style_attr() instead.
	 *
	 * @param array $args Widget arguments.
	 * @return string Inline style attribute value (e.g. "background-color:#fff;font-size:1.2rem;").
	 */
	public static function build_aui_styles( $args ) {
		$styles = [];

		if ( ! empty( $args['bg'] ) && '' !== $args['bg'] ) {
			if ( 'custom-color' == $args['bg'] ) {
				$bg_color = isset( $args['bg_color'] ) ? self::sanitize_css_color( $args['bg_color'] ) : '';
				if ( '' !== $bg_color ) {
					$styles['background-color'] = $bg_color;
				}
			} elseif ( 'custom-gradient' == $args['bg'] ) {
				$bg_gradient = isset( $args['bg_gradient'] ) ? self::sanitize_css_gradient( $args['bg_gradient'] ) : '';
				if ( '' !== $bg_gradient ) {
					$styles['background-image'] = $bg_gradient;
				}

				if ( '' !== $bg_gradient && ! empty( $args['bg_on_text'] ) && $args['bg_on_text'] ) {
					$styles['background-clip']         = 'text';
					$styles['-webkit-background-clip'] = 'text';
					$styles['text-fill-color']         = 'transparent';
					$styles['-webkit-text-fill-color'] = 'transparent';
				}
			}
		}

		$bg_image = ! empty( $args['bg_image'] ) ? self::sanitize_css_url( $args['bg_image'] ) : '';

		if ( '' !== $bg_image ) {
			$hasImage = true;
			if ( ! empty( $styles['background-color'] ) && 'custom-color' == $args['bg'] ) {
				$styles['background-image']      = 'url(' . $bg_image . ')';
				$styles['background-blend-mode'] = 'overlay';
			} elseif ( ! empty( $styles['background-image'] ) && 'custom-gradient' == $args['bg'] ) {
				$styles['background-image'] .= ',url(' . $bg_image . ')';
			} elseif ( ! empty( $args['bg'] ) && '' != $args['bg'] && 'transparent' != $args['bg'] ) {
				$hasImage = false;
			} else {
				$styles['background-image'] = 'url(' . $bg_image . ')';
			}

			if ( $hasImage ) {
				$styles['background-size'] = 'cover';

				if ( ! empty( $args['bg_image_fixed'] ) && $args['bg_image_fixed'] ) {
					$styles['background-attachment'] = 'fixed';
				}
			}

			if ( $hasImage && ! empty( $args['bg_image_xy'] ) && ! empty( $args['bg_image_xy']['x'] ) ) {
				$bg_y                          = isset( $args['bg_image_xy']['y'] ) ? $args['bg_image_xy']['y'] : 0;
				$styles['background-position'] = ( (float) $args['bg_image_xy']['x'] * 100 ) . '% ' . ( (float) $bg_y * 100 ) . '%';
			}
		}

		$styles = array_merge( $styles, self::sticky_offset_styles( $args ) );

		// A custom size or color stays saved after its select moves off "custom", so it only
		// applies while the select says so. Callers that pass the custom value alone still get it.
		$custom_font_size  = ! isset( $args['font_size'] ) || 'custom' === $args['font_size'];
		$custom_text_color = ! isset( $args['text_color'] ) || 'custom' === $args['text_color'];

		if ( $custom_font_size && ! empty( $args['font_size_custom'] ) ) {
			$styles['font-size'] = (float) $args['font_size_custom'] . 'rem';
		}

		if ( $custom_text_color && ! empty( $args['text_color_custom'] ) ) {
			$color = self::sanitize_css_color( $args['text_color_custom'] );
			if ( '' !== $color ) {
				$styles['color'] = $color;
			}
		}

		if ( ! empty( $args['font_line_height'] ) && '' !== $args['font_line_height'] ) {
			$line_height = self::sanitize_css_length( $args['font_line_height'] );
			if ( '' !== $line_height ) {
				$styles['line-height'] = $line_height;
			}
		}

		if ( ! empty( $args['max_height'] ) && '' !== $args['max_height'] ) {
			$max_height = self::sanitize_css_length( $args['max_height'] );
			if ( '' !== $max_height ) {
				$styles['max-height'] = $max_height;
			}
		}

		$style_string = '';
		if ( ! empty( $styles ) ) {
			foreach ( $styles as $key => $val ) {
				$style_string .= esc_attr( $key ) . ':' . esc_attr( $val ) . ';';
			}
		}

		return $style_string;
	}

	/**
	 * The sticky offset declarations for build_aui_styles().
	 *
	 * The mobile value is a plain `top` or `bottom`, exactly as it was before the offsets
	 * took a value per screen, so content saved with one value is unchanged. An inline
	 * style cannot hold a media query, so the tablet and desktop values are printed as
	 * custom properties and a rule in the AyeCode UI stylesheet applies them from 768px
	 * and 992px. The top offset also repeats its mobile value as a custom property once
	 * a larger screen has one: that rule adds the admin toolbar height to it.
	 *
	 * Keep in sync with sd_sticky_offset_styles() in src/Assets/BlockEditorAssets.php.
	 *
	 * @param array $args Settings array from a widget/shortcode instance.
	 * @return array<string, string> CSS property => value.
	 */
	private static function sticky_offset_styles( array $args ): array {
		$styles = [];

		foreach ( [ 'top', 'bottom' ] as $side ) {
			$key    = 'sticky_offset_' . $side;
			$base   = ! empty( $args[ $key ] ) ? absint( $args[ $key ] ) . 'px' : '';
			$larger = [];

			foreach ( [ 'md', 'lg' ] as $size ) {
				$value = $args[ $key . '_' . $size ] ?? '';

				// 0 is a value here: it takes a larger screen back to no offset.
				if ( is_numeric( $value ) ) {
					$larger[ '--aui-sticky-' . $side . '-' . $size ] = absint( $value ) . 'px';
				}
			}

			if ( '' !== $base ) {
				$styles[ $side ] = $base;

				if ( 'top' === $side && $larger ) {
					$styles['--aui-sticky-top'] = $base;
				}
			}

			$styles = array_merge( $styles, $larger );
		}

		return $styles;
	}

	/**
	 * Build a finished, escaped class attribute from a widget/shortcode arguments array.
	 *
	 * Wraps build_aui_class() so a block never has to stitch the attribute together or
	 * pick an escaper. Extra classes the block wants on the same element go in first.
	 * Every token is run through sanitize_html_class().
	 *
	 * Follows the build_attributes_string_escaped() convention: no leading space, a
	 * trailing space when there is output, so it drops straight into an opening tag:
	 *
	 *     '<div ' . Utils::build_aui_class_attr( $args, 'card' ) . '>'
	 *
	 * @param array  $args          Settings array from a widget/shortcode instance.
	 * @param string $extra_classes Optional. Space-separated classes to add before the built ones.
	 * @return string `class="..." ` or an empty string when there are no classes.
	 */
	public static function build_aui_class_attr( $args, $extra_classes = '' ) {
		$classes = trim( (string) $extra_classes . ' ' . self::build_aui_class( (array) $args ) );
		$classes = preg_split( '/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY );
		$classes = $classes ? trim( self::sanitize_html_classes( $classes ) ) : '';

		return '' !== $classes ? 'class="' . $classes . '" ' : '';
	}

	/**
	 * Build a finished, escaped style attribute from a widget/shortcode arguments array.
	 *
	 * Wraps build_aui_styles(). The value is validated per property there and escaped
	 * here for the attribute, so callers must not pass the result through any other
	 * sanitizer. In particular the class sanitizer strips ":" and ";" and turns the
	 * CSS into nonsense.
	 *
	 * Same spacing convention as build_aui_class_attr().
	 *
	 * @param array $args Settings array from a widget/shortcode instance.
	 * @return string `style="..." ` or an empty string when there are no styles.
	 */
	public static function build_aui_style_attr( $args ) {
		$styles = self::build_aui_styles( (array) $args );

		return '' !== $styles ? 'style="' . esc_attr( $styles ) . '" ' : '';
	}

	/**
	 * Build the class and style attributes for a block's wrapper element in one call.
	 *
	 * This is the usual case: the wrapper takes every class the settings produce plus
	 * whatever the block adds, and every inline style. Either attribute is left out
	 * when it would be empty, so an unstyled block does not print `style=""`.
	 *
	 *     '<figure ' . Utils::build_aui_wrapper_attrs( $args, 'overflow-hidden' ) . '>'
	 *
	 * @param array  $args          Settings array from a widget/shortcode instance.
	 * @param string $extra_classes Optional. Space-separated classes to add before the built ones.
	 * @return string The attributes with a trailing space, or an empty string.
	 */
	public static function build_aui_wrapper_attrs( $args, $extra_classes = '' ) {
		return self::build_aui_class_attr( $args, $extra_classes ) . self::build_aui_style_attr( $args );
	}

	// -------------------------------------------------------------------------
	// CSS value sanitizers
	// -------------------------------------------------------------------------

	/**
	 * Reject anything that could smuggle a declaration or a resource into a CSS value.
	 *
	 * The per-type sanitizers below are anchored patterns, so this is belt and braces,
	 * but it keeps each of those patterns simple: none of them has to reason about
	 * url(), expression() or a stray ";" on its own.
	 *
	 * @param string $value Raw value.
	 * @return bool
	 */
	private static function is_unsafe_css_value( $value ) {
		return (bool) preg_match( '/[;{}<>\\\\]|url\s*\(|expression|javascript|@import|behavior|-moz-binding/i', $value );
	}

	/**
	 * Validate a CSS color value.
	 *
	 * Accepts hex (#rgb to #rrggbbaa), a keyword (named colors, transparent,
	 * currentColor, inherit), a color function such as rgb(), rgba(), hsl(), hsla(),
	 * hwb(), lab(), lch(), oklab(), oklch() or color() with simple arguments, and a
	 * var(--name) reference with an optional hex, keyword or color-function fallback.
	 *
	 * @param string $value Raw value.
	 * @return string The trimmed value, or an empty string when it is not a color.
	 */
	public static function sanitize_css_color( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value || self::is_unsafe_css_value( $value ) ) {
			return '';
		}

		$simple   = '(?:#[0-9a-f]{3,8}|[a-z]+|(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch|color)\(\s*[0-9a-z%.,\s\/+-]*\))';
		$patterns = [
			'/^' . $simple . '$/i',
			'/^var\(\s*--[a-z0-9_-]+\s*(?:,\s*' . $simple . '\s*)?\)$/i',
		];

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Validate a CSS length-like value, as used for line-height and max-height.
	 *
	 * Accepts a number with an optional unit (unitless is legal for line-height),
	 * the keywords auto, none, normal, inherit, initial, unset, fit-content,
	 * max-content and min-content, a calc(), min(), max() or clamp() expression made
	 * of numbers, units and operators, and a var(--name) reference with an optional
	 * numeric fallback.
	 *
	 * @param string $value Raw value.
	 * @return string The trimmed value, or an empty string when it is not a length.
	 */
	public static function sanitize_css_length( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value || self::is_unsafe_css_value( $value ) ) {
			return '';
		}

		$number   = '-?(?:\d+|\d*\.\d+)(?:px|em|rem|%|vh|vw|vmin|vmax|svh|dvh|lvh|svw|dvw|lvw|ch|ex|pt|pc|cm|mm|in|fr)?';
		$patterns = [
			'/^' . $number . '$/i',
			'/^(?:auto|none|normal|inherit|initial|unset|fit-content|max-content|min-content)$/i',
			'/^(?:calc|min|max|clamp)\((?:[0-9a-z%.,\s\/*+-]|\((?:[0-9a-z%.,\s\/*+-])*\))*\)$/i',
			'/^var\(\s*--[a-z0-9_-]+\s*(?:,\s*' . $number . '\s*)?\)$/i',
		];

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Validate a CSS gradient value for background-image.
	 *
	 * Accepts one or more comma-separated linear-gradient(), radial-gradient() or
	 * conic-gradient() functions (including the repeating- forms) whose arguments may
	 * contain one level of nested function such as rgba(), or a var(--name) reference
	 * to a preset gradient.
	 *
	 * @param string $value Raw value.
	 * @return string The trimmed value, or an empty string when it is not a gradient.
	 */
	public static function sanitize_css_gradient( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value || self::is_unsafe_css_value( $value ) ) {
			return '';
		}

		$gradient = '(?:repeating-)?(?:linear|radial|conic)-gradient\((?:[^()]|\([^()]*\))*\)';

		if ( preg_match( '/^' . $gradient . '(?:\s*,\s*' . $gradient . ')*$/i', $value ) ) {
			return $value;
		}

		if ( preg_match( '/^var\(\s*--[a-z0-9_-]+\s*\)$/i', $value ) ) {
			return $value;
		}

		return '';
	}

	/**
	 * Validate a URL for use inside an unquoted CSS url().
	 *
	 * esc_url_raw() handles the protocol and character set. On top of that the
	 * characters that would close or confuse an unquoted url() token are
	 * percent-encoded, so ")" in a value cannot end the function early. The raw
	 * variant is used so ampersands stay as "&"; the attribute escape applied by the
	 * caller takes care of them.
	 *
	 * @param string $url Raw URL.
	 * @return string A URL safe to place inside url(), or an empty string.
	 */
	public static function sanitize_css_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );

		if ( '' === $url ) {
			return '';
		}

		return str_replace(
			[ '(', ')', ';', '"', "'", ' ', '\\' ],
			[ '%28', '%29', '%3B', '%22', '%27', '%20', '%5C' ],
			$url
		);
	}

	/**
	 * Reduce a value to the characters a simple CSS selector can contain.
	 *
	 * Used for the style id the hover rules are scoped to. Blocks may pass a class
	 * followed by a selector tail (` .btn`, ` ~ .icon`), so this keeps letters, digits,
	 * `_`, `-`, `.`, `#`, `:`, `~`, `+`, `>` and single spaces, and drops everything
	 * else. Without braces, semicolons, brackets, quotes, commas or slashes, the value
	 * can only change which elements the rule matches, never add a rule or close the
	 * <style> element.
	 *
	 * @param string $value Stored style id, optionally with a selector tail.
	 * @return string The cleaned selector, or an empty string when nothing is left.
	 */
	public static function sanitize_css_selector( $value ) {
		$value = preg_replace( '/[^A-Za-z0-9_\-.#:~+>\s]/', '', (string) $value );
		$value = preg_replace( '/\s+/', ' ', $value );

		return trim( $value );
	}

	/**
	 * Build the hover CSS rules for a block from its hover settings.
	 *
	 * Rules are scoped to the block's `styleid` class, so without a style id (a typed
	 * shortcode, a widget) there is nothing to scope to and nothing is printed. To aim the
	 * rules at an element inside the block, pass its selector as `$inner` (` .btn`,
	 * ` ~ .icon`); appending it to the id still works but leaves the rules unscoped when
	 * the id is empty, which is why the parameter exists.
	 *
	 * The result is printed inside a <style> element, so every stored value is validated
	 * before it is written: the id and inner selector go through sanitize_css_selector(),
	 * and the id must then start with a class name, because a stored `{` or `}` would
	 * otherwise close the selector and start a rule of its own; colors go through
	 * sanitize_css_color() and the gradient through sanitize_css_gradient().
	 *
	 * @param array  $args       Widget arguments.
	 * @param bool   $is_preview Whether rendering inside the block editor preview.
	 * @param string $inner      Optional selector for an element inside the block.
	 * @return string A <style> element with the rules, or an empty string when there are none.
	 */
	public static function build_hover_styles( $args, $is_preview = false, $inner = '' ) {
		$rules = '';

		$selector = ! empty( $args['styleid'] ) ? self::sanitize_css_selector( $args['styleid'] ) : '';
		$inner    = '' !== $inner ? self::sanitize_css_selector( $inner ) : '';

		// The first token has to be the block's own class; a bare tail would print a rule
		// that no browser can parse, or with a leading combinator one that is not scoped.
		if ( '' !== $selector && preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*(\s|$|\.|:)/', $selector ) ) {
			$styleid = $is_preview ? 'html .editor-styles-wrapper .' . $selector : 'html .' . $selector;

			if ( '' !== $inner ) {
				$styleid .= ' ' . $inner;
			}

			if ( ! empty( $args['text_color_hover'] ) ) {
				$key   = 'custom' === $args['text_color_hover'] && ! empty( $args['text_color_hover_custom'] ) ? 'text_color_hover_custom' : 'text_color_hover';
				$color = self::sanitize_css_color( self::get_color_from_var( $args[ $key ] ) );
				if ( '' !== $color ) {
					$rules .= $styleid . ':hover {color: ' . $color . ' !important;} ';
				}
			}

			if ( ! empty( $args['bg_hover'] ) ) {
				if ( 'custom-gradient' === $args['bg_hover'] ) {
					$color = isset( $args['bg_hover_gradient'] ) ? self::sanitize_css_gradient( $args['bg_hover_gradient'] ) : '';
					if ( '' !== $color ) {
						$rules .= $styleid . ':hover {background-image: ' . $color . ' !important;} ';
						$rules .= $styleid . '.btn:hover {border-color: transparent !important;} ';
					}
				} else {
					$key   = 'custom-color' === $args['bg_hover'] ? 'bg_hover_color' : 'bg_hover';
					$color = isset( $args[ $key ] ) ? self::sanitize_css_color( self::get_color_from_var( $args[ $key ] ) ) : '';
					if ( '' !== $color ) {
						$rules .= $styleid . ':hover {background: ' . $color . ' !important;} ';
						$rules .= $styleid . '.btn:hover {border-color: ' . $color . ' !important;} ';
					}
				}
			}
		}

		if ( ! $rules ) {
			return '';
		}

		return '<style>' . $rules . '</style>';
	}

	/**
	 * Convert a colour value to a CSS variable reference where applicable.
	 *
	 * @param string $var Colour slug or hex value.
	 * @return string CSS variable string or original hex value.
	 */
	public static function get_color_from_var( $var ) {
		if ( strpos( $var, '#' ) === false ) {
			$var = defined( 'BLOCKSTRAP_BLOCKS_VERSION' )
				? 'var(--wp--preset--color--' . esc_attr( $var ) . ')'
				: 'var(--' . esc_attr( $var ) . ')';
		}

		return $var;
	}

	/**
	 * Sanitize one or more space-separated HTML class names.
	 *
	 * @param string|array $classes Space-separated class string or array of class names.
	 * @param string       $sep     Separator used when $classes is a string (default ' ').
	 * @return string Sanitized, space-separated class string.
	 */
	public static function sanitize_html_classes( $classes, $sep = ' ' ) {
		$return = '';

		if ( ! is_array( $classes ) ) {
			$classes = explode( $sep, $classes );
		}

		if ( ! empty( $classes ) ) {
			foreach ( $classes as $class ) {
				$return .= sanitize_html_class( $class ) . ' ';
			}
		}

		return $return;
	}

	/**
	 * Return the list of argument keys used when building the Bootstrap utility class string.
	 *
	 * Keys suffixed with "-MTD" are treated as responsive (mobile/tablet/desktop) variants.
	 *
	 * @return array
	 */
	public static function get_class_build_keys() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$keys = [
			'container',
			'position',
			'flex_direction-MTD',
			'gap-MTD',
			'shadow',
			'rounded',
			'nav_style',
			'horizontal_alignment',
			'nav_fill',
			'width',
			'font_weight',
			'font_size',
			'font_case',
			'css_class',
			'flex_align_items-MTD',
			'flex_justify_content-MTD',
			'flex_align_self-MTD',
			'flex_order-MTD',
			'styleid',
			'border_opacity',
			'border_width',
			'border_type',
			'opacity',
			'bg_opacity',
			'bg_blur',
			'zindex',
			'flex_wrap-MTD',
			'h100',
			'overflow',
			'scrollbars',
			'float-MTD',
			'height-MTD',
			'width-MTD',
		];

		$cached = apply_filters( 'sd_class_build_keys', $keys );

		return $cached;
	}

	// -------------------------------------------------------------------------
	// Visibility / roles helpers
	// -------------------------------------------------------------------------

	/**
	 * Return an array of WordPress user role slugs => labels.
	 *
	 * @param array $exclude Role slugs to exclude from the result.
	 * @return array
	 */
	public static function user_roles_options( $exclude = [] ) {
		$user_roles = [];

		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . '/wp-admin/includes/user.php';
		}

		$roles = get_editable_roles();

		foreach ( $roles as $role => $data ) {
			if ( ! ( ! empty( $exclude ) && in_array( $role, $exclude ) ) ) {
				$user_roles[ esc_attr( $role ) ] = translate_user_role( $data['name'] );
			}
		}

		$user_roles['logged_out'] = __( 'Guest (logged out)', 'ayecode-connect' );

		return apply_filters( 'sd_user_roles_options', $user_roles );
	}

	/**
	 * Return the visibility condition rule type options.
	 *
	 * @return array
	 */
	public static function visibility_rules_options() {
		$options = [
			'logged_in'     => __( 'Logged In', 'ayecode-connect' ),
			'logged_out'    => __( 'Logged Out', 'ayecode-connect' ),
			'post_author'   => __( 'Post Author', 'ayecode-connect' ),
			'user_roles'    => __( 'Specific User Roles', 'ayecode-connect' ),
			'plugin_active' => __( 'Plugin Active', 'ayecode-connect' ),
		];

		if ( defined( 'GEODIRECTORY_VERSION' ) ) {
			$options['gd_field'] = __( 'GD Field', 'ayecode-connect' );
		}

		return apply_filters( 'sd_visibility_rules_options', $options );
	}

	/**
	 * Return GeoDirectory custom field options for visibility conditions.
	 *
	 * @return array
	 */
	public static function visibility_gd_field_options() {
		$fields = geodir_post_custom_fields( '', 'all', 'all', 'none' );

		$keys = [];
		if ( ! empty( $fields ) ) {
			foreach ( $fields as $field ) {
				if ( apply_filters( 'geodir_badge_field_skip_key', false, $field ) ) {
					continue;
				}

				// Labels leave here as plain text: the editor prints them as text nodes, so
				// tags are stripped and nothing is entity-encoded, which would show twice.
				$keys[ $field['htmlvar_name'] ] = $field['htmlvar_name'] . ' ( ' . wp_strip_all_tags( (string) $field['admin_title'] ) . ' )';

				if ( 'address' == $field['htmlvar_name'] && ( $address_fields = geodir_post_meta_address_fields( '' ) ) ) {
					foreach ( $address_fields as $_field => $args ) {
						if ( 'map_directions' != $_field && 'street' != $_field ) {
							$keys[ $_field ] = $_field . ' ( ' . wp_strip_all_tags( (string) $args['frontend_title'] ) . ' )';
						}
					}
				}
			}
		}

		$standard_fields = self::visibility_gd_standard_field_options();

		if ( ! empty( $standard_fields ) ) {
			foreach ( $standard_fields as $key => $option ) {
				$keys[ $key ] = $option;
			}
		}

		$options = apply_filters( 'geodir_badge_field_keys', $keys );

		return apply_filters( 'sd_visibility_gd_field_options', $options );
	}

	/**
	 * Return GeoDirectory standard post field options for visibility conditions.
	 *
	 * @param string $post_type Optional post type slug.
	 * @return array
	 */
	public static function visibility_gd_standard_field_options( $post_type = '' ) {
		$fields  = self::visibility_gd_standard_fields( $post_type );
		$options = [];

		foreach ( $fields as $key => $field ) {
			if ( ! empty( $field['frontend_title'] ) ) {
				$options[ $key ] = $key . ' ( ' . $field['frontend_title'] . ' )';
			}
		}

		return apply_filters( 'sd_visibility_gd_standard_field_options', $options, $fields );
	}

	/**
	 * Return GeoDirectory standard post meta fields (excluding events and post_link).
	 *
	 * @param string $post_type Optional post type slug.
	 * @return array
	 */
	public static function visibility_gd_standard_fields( $post_type = '' ) {
		$standard_fields = geodir_post_meta_standard_fields( $post_type );
		$fields          = [];

		foreach ( $standard_fields as $key => $field ) {
			if ( 'post_link' != $key && strpos( $key, 'event' ) === false && ! empty( $field['frontend_title'] ) ) {
				$fields[ $key ] = $field;
			}
		}

		return apply_filters( 'sd_visibility_gd_standard_fields', $fields );
	}

	/**
	 * Return the comparison condition options for visibility field rules.
	 *
	 * @return array
	 */
	public static function visibility_field_condition_options() {
		$options = [
			'is_empty'        => __( 'is empty', 'ayecode-connect' ),
			'is_not_empty'    => __( 'is not empty', 'ayecode-connect' ),
			'is_equal'        => __( 'is equal', 'ayecode-connect' ),
			'is_not_equal'    => __( 'is not equal', 'ayecode-connect' ),
			'is_greater_than' => __( 'is greater than', 'ayecode-connect' ),
			'is_less_than'    => __( 'is less than', 'ayecode-connect' ),
			'is_contains'     => __( 'is contains', 'ayecode-connect' ),
			'is_not_contains' => __( 'is not contains', 'ayecode-connect' ),
		];

		return apply_filters( 'sd_visibility_field_condition_options', $options );
	}

	/**
	 * Return visibility output action options.
	 *
	 * @return array
	 */
	public static function visibility_output_options() {
		$options = [
			''              => __( 'Show Block', 'ayecode-connect' ),
			'hide'          => __( 'Hide Block', 'ayecode-connect' ),
			'message'       => __( 'Show Custom Message', 'ayecode-connect' ),
			'page'          => __( 'Show Page Content', 'ayecode-connect' ),
			'template_part' => __( 'Show Template Part', 'ayecode-connect' ),
		];

		return apply_filters( 'sd_visibility_output_options', $options );
	}

	// -------------------------------------------------------------------------
	// Template / page helpers
	// -------------------------------------------------------------------------

	/** @var array|null In-process cache for template_page_options(). */
	private static $tmpl_page_options = null;

	/** @var array|null In-process cache for template_part_options(). */
	private static $tmpl_part_options = null;

	/** @var array In-process cache for get_template_part_by_slug(). */
	private static $tmpl_part_by_slug = [];

	/**
	 * Return an array of published page options for use in a select field.
	 *
	 * @param array $args {
	 *   @type bool   $nocache       Skip cache and re-query. Default false.
	 *   @type bool   $with_slug     Append slug to label. Default false.
	 *   @type string $default_label Label for the empty option. Default 'Select Page…'.
	 * }
	 * @return array
	 */
	public static function template_page_options( $args = [] ) {
		global $wpdb;

		$defaults = [
			'nocache'       => false,
			'with_slug'     => false,
			'default_label' => __( 'Select Page...', 'ayecode-connect' ),
		];

		$args = wp_parse_args( $args, $defaults );

		if ( null !== self::$tmpl_page_options && empty( $args['nocache'] ) ) {
			return self::$tmpl_page_options;
		}

		$exclude_pages = [];
		if ( $page_on_front = get_option( 'page_on_front' ) ) {
			$exclude_pages[] = $page_on_front;
		}
		if ( $page_for_posts = get_option( 'page_for_posts' ) ) {
			$exclude_pages[] = $page_for_posts;
		}

		$exclude_pages_placeholders = '';
		if ( ! empty( $exclude_pages ) ) {
			$exclude_pages_placeholders = implode( ',', array_fill( 0, count( $exclude_pages ), '%d' ) );
		}

		$sql = "SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'";

		if ( ! empty( $exclude_pages ) ) {
			$sql .= " AND ID NOT IN ($exclude_pages_placeholders)";
		}

		$sql .= ' ORDER BY post_title ASC';

		$values = $exclude_pages;
		$limit  = (int) apply_filters( 'sd_template_page_options_limit', 500, $args );
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d';
			$values[] = $limit;
		}

		// $sql is built above from literals and %d placeholders only. prepare() refuses a
		// query with no placeholder, so it is skipped when there is nothing to bind.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
		$pages = $values
			? $wpdb->get_results( $wpdb->prepare( $sql, ...$values ) )
			: $wpdb->get_results( $sql );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		$options = ! empty( $args['default_label'] ) ? [ '' => $args['default_label'] ] : [];

		if ( ! empty( $pages ) ) {
			foreach ( $pages as $page ) {
				$title                = ! empty( $args['with_slug'] )
					? $page->post_title . ' (' . $page->post_name . ')'
					: $page->post_title . ' (#' . $page->ID . ')';
				$options[ $page->ID ] = $title;
			}
		}

		self::$tmpl_page_options = $options;

		return apply_filters( 'sd_template_page_options', $options, $args );
	}

	/**
	 * Return an array of published block template-part options for use in a select field.
	 *
	 * @param array $args Reserved for future use / filter context.
	 * @return array
	 */
	public static function template_part_options( $args = [] ) {
		if ( null !== self::$tmpl_part_options ) {
			return self::$tmpl_part_options;
		}

		$options = [ '' => __( 'Select Template Part...', 'ayecode-connect' ) ];

		$parts = get_block_templates( [], 'wp_template_part' );

		if ( ! empty( $parts ) ) {
			foreach ( $parts as $part ) {
				$options[ $part->slug ] = $part->title . ' (#' . $part->slug . ')';
			}
		}

		self::$tmpl_part_options = $options;

		return apply_filters( 'sd_template_part_options', $options, $args );
	}

	/**
	 * Return the block template-part object for a given slug.
	 *
	 * @param string $slug Template-part slug.
	 * @return object|array Template part object, or empty array if not found.
	 */
	public static function get_template_part_by_slug( $slug ) {
		if ( isset( self::$tmpl_part_by_slug[ $slug ] ) ) {
			return self::$tmpl_part_by_slug[ $slug ];
		}

		$template_query = get_block_templates( [ 'slug__in' => [ $slug ] ], 'wp_template_part' );
		$query_post     = ! empty( $template_query ) ? $template_query[0] : [];
		$template_part  = ! empty( $query_post ) && 'publish' == $query_post->status ? $query_post : [];

		self::$tmpl_part_by_slug[ $slug ] = $template_part;

		return apply_filters( 'sd_get_template_part_by_slug', $template_part, $slug );
	}

	/**
	 * Return the rendered content of a page by ID.
	 *
	 * @param int $page_id Post ID of the page.
	 * @return string Rendered HTML content.
	 */
	public static function get_page_content( $page_id ) {
		static $rendering = [];

		$page_id = (int) $page_id;
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		$content = '';

		// The ID comes from a block setting, so anyone who can write a post chooses it:
		// only a published page with no password is shown, never a draft or a private post.
		// A page that shows itself, directly or through another, is rendered once.
		if ( $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && empty( $rendering[ $page_id ] ) ) {
			$content = $page->post_content;
		}

		$rendering[ $page_id ] = true;

		try {
			return self::render_page_content( $content, $page_id );
		} finally {
			unset( $rendering[ $page_id ] );
		}
	}

	/**
	 * The body of get_page_content(), split out so the re-entry guard is always released.
	 *
	 * @param string $content The page's raw content, or '' when it may not be shown.
	 * @param int    $page_id The page ID.
	 * @return string Rendered HTML content.
	 */
	private static function render_page_content( string $content, int $page_id ): string {
		$bypass_content = apply_filters( 'sd_bypass_page_content', '', $content, $page_id );
		if ( $bypass_content ) {
			return $bypass_content;
		}

		$content = do_shortcode( $content );

		if ( function_exists( 'do_blocks' ) ) {
			$content = do_blocks( $content );
		}

		return apply_filters( 'sd_get_page_content', $content, $page_id );
	}

	/**
	 * Return the rendered content of a block template-part by slug.
	 *
	 * @param string $template_part Template-part slug.
	 * @return string Rendered HTML content.
	 */
	public static function get_template_part_content( $template_part ) {
		$template_part_post = $template_part ? self::get_template_part_by_slug( $template_part ) : [];
		$content            = ! empty( $template_part_post ) ? $template_part_post->content : '';

		$bypass_content = apply_filters( 'sd_bypass_template_part_content', '', $content, $template_part );
		if ( $bypass_content ) {
			return $bypass_content;
		}

		$content = do_shortcode( $content );

		if ( function_exists( 'do_blocks' ) ) {
			$content = do_blocks( $content );
		}

		return apply_filters( 'sd_get_template_part_content', $content, $template_part );
	}

	// -------------------------------------------------------------------------
	// Block visibility / rule evaluation
	// -------------------------------------------------------------------------

	/**
	 * Filter callback on `render_block`: applies block visibility conditions.
	 *
	 * @param string   $block_content The rendered block content.
	 * @param array    $block         The parsed block array.
	 * @param mixed    $instance      WP_Block instance.
	 * @return string
	 */
	public static function render_block( $block_content, $block, $instance = '' ) {
		if ( empty( $block['attrs']['visibility_conditions'] ) ) {
			return $block_content;
		}

		$attributes  = json_decode( $block['attrs']['visibility_conditions'], true );
		$rules       = ! empty( $attributes ) ? self::block_parse_rules( $attributes ) : [];
		$valid_rules = self::visibility_rules_options();

		if ( ! empty( $rules ) ) {
			foreach ( $rules as $key => $rule ) {
				if ( ! isset( $valid_rules[ $rule['type'] ] ) ) {
					unset( $rules[ $key ] );
				}
			}
		}

		if ( empty( $rules ) ) {
			return $block_content;
		}

		$check_rules    = null;
		$_block_content = $block_content;

		if ( ! empty( $rules ) && ( ! empty( $attributes['output'] ) || ! empty( $attributes['outputN'] ) ) ) {
			$check_rules = self::block_check_rules( $rules );

			if ( $check_rules ) {
				$output_condition = ! empty( $attributes['output'] ) ? $attributes['output'] : [];
			} else {
				$output_condition = ! empty( $attributes['outputN'] ) ? $attributes['outputN'] : [];
			}

			if ( ! empty( $output_condition ) && ! empty( $output_condition['type'] ) ) {
				$valid_type = false;
				$content    = '';

				switch ( $output_condition['type'] ) {
					case 'hide':
						$valid_type = true;
						$content    = '';
						break;
					case 'message':
						$valid_type = true;
						if ( isset( $output_condition['message'] ) ) {
							// The message is written by whoever wrote the post, and it sits in JSON inside
							// the block's JSON, where the filter WordPress runs on save cannot see its tags.
							$content = wp_kses_post( stripslashes( (string) $output_condition['message'] ) );
							if ( ! empty( $output_condition['message_type'] ) ) {
								$content = aui()->alert(
									[
										'type'    => $output_condition['message_type'],
										'content' => $content,
									]
								);
							}
						}
						break;
					case 'page':
						$valid_type = true;
						$page_id    = ! empty( $output_condition['page'] ) ? absint( $output_condition['page'] ) : 0;
						$content    = self::get_page_content( $page_id );
						break;
					case 'template_part':
						$valid_type    = true;
						$template_part = ! empty( $output_condition['template_part'] ) ? $output_condition['template_part'] : '';
						$content       = self::get_template_part_content( $template_part );
						break;
					default:
						break;
				}

				if ( $valid_type ) {
					$block_content = '<div class="' . esc_attr( wp_get_block_default_classname( $instance->name ) ) . ' sd-block-has-rule' . ( 'hide' == $output_condition['type'] ? ' sd-block-hide-rule' : '' ) . '">' . $content . '</div>';
				}
			}
		}

		return apply_filters( 'sd_render_block_visibility_content', $block_content, $_block_content, $attributes, $block, $instance, $check_rules );
	}

	/**
	 * Parse a visibility_conditions attribute array into a flat list of rule arrays.
	 *
	 * @param array $attrs Decoded visibility_conditions JSON.
	 * @return array
	 */
	public static function block_parse_rules( $attrs ) {
		$rules = [];

		if ( ! empty( $attrs ) && is_array( $attrs ) ) {
			$attrs_keys = array_keys( $attrs );

			for ( $i = 1; $i <= count( $attrs_keys ); $i++ ) {
				if ( ! empty( $attrs[ 'rule' . $i ] ) && is_array( $attrs[ 'rule' . $i ] ) ) {
					$rules[] = $attrs[ 'rule' . $i ];
				}
			}
		}

		return apply_filters( 'sd_block_parse_rules', $rules, $attrs );
	}

	/**
	 * Evaluate all visibility rules and return the combined boolean result.
	 *
	 * @param array $rules List of rule arrays from block_parse_rules().
	 * @return bool True if all rules pass (block should be shown/acted on).
	 */
	public static function block_check_rules( $rules ) {
		if ( ! ( is_array( $rules ) && ! empty( $rules ) ) ) {
			return true;
		}

		$match = true;
		foreach ( $rules as $rule ) {
			$match = apply_filters( 'sd_block_check_rule', true, $rule );

			if ( ! $match ) {
				break;
			}
		}

		return apply_filters( 'sd_block_check_rules', $match, $rules );
	}

	/**
	 * Filter callback on `sd_block_check_rule`: evaluates a single rule.
	 *
	 * @param bool  $match Current match state.
	 * @param array $rule  Single rule array with 'type' key.
	 * @return bool
	 */
	public static function block_check_rule( $match, $rule ) {
		global $post;

		if ( $match && ! empty( $rule['type'] ) ) {
			switch ( $rule['type'] ) {
				case 'logged_in':
					$match = (bool) is_user_logged_in();
					break;
				case 'logged_out':
					$match = ! is_user_logged_in();
					break;
				case 'post_author':
					if ( ! empty( $post ) && 'page' != $post->post_type && ! empty( $post->post_author ) && is_user_logged_in() ) {
						$match = get_current_user_id() === (int) $post->post_author;
					} else {
						$match = false;
					}
					break;
				case 'user_roles':
					$match = false;

					if ( ! empty( $rule['user_roles'] ) ) {
						$user_roles = is_scalar( $rule['user_roles'] ) ? explode( ',', $rule['user_roles'] ) : $rule['user_roles'];

						if ( is_array( $user_roles ) ) {
							$user_roles = array_filter( array_map( 'trim', $user_roles ) );
						}

						if ( ! empty( $user_roles ) && is_array( $user_roles ) ) {
							if ( is_user_logged_in() && ( $current_user = wp_get_current_user() ) ) {
								$current_user_roles = $current_user->roles;

								foreach ( $user_roles as $role ) {
									if ( in_array( $role, $current_user_roles ) ) {
										$match = true;
									}
								}
							} elseif ( in_array( 'logged_out', $user_roles ) ) {
									$match = true;
							}
						}
					}
					break;
				case 'plugin_active':
					$match = self::block_check_rule_plugin_active( $rule );
					break;
				case 'gd_field':
					$match = self::block_check_rule_gd_field( $rule );
					break;
				default:
					$match = apply_filters( 'sd_block_check_custom_rule', $match, $rule );
					break;
			}
		}

		return $match;
	}

	/**
	 * Evaluate a plugin active visibility rule.
	 *
	 * The rule names either a plugin file as listed by get_plugins(), or a constant the
	 * code in question defines. A constant is only tested for existence, never read, so
	 * the rule cannot be used to probe values such as credentials.
	 *
	 * @param array $rule Rule array with 'condition' and either 'plugin' or 'constant'.
	 * @return bool
	 */
	public static function block_check_rule_plugin_active( $rule ) {
		$active = false;

		if ( ! empty( $rule['constant'] ) ) {
			$constant = preg_replace( '/[^A-Za-z0-9_\\\\]/', '', (string) $rule['constant'] );
			$active   = '' !== $constant && defined( $constant );
		} elseif ( ! empty( $rule['plugin'] ) ) {
			$active = self::is_plugin_active( (string) $rule['plugin'] );
		}

		if ( ! empty( $rule['condition'] ) && 'is_not_active' === $rule['condition'] ) {
			return ! $active;
		}

		return $active;
	}

	/**
	 * Check whether a plugin file is active without loading the admin plugin API.
	 *
	 * Must-use plugins are passed as mu-plugins/file.php and are active whenever the file
	 * exists, since WordPress always loads them.
	 *
	 * @param string $plugin Plugin file relative to the plugins directory.
	 * @return bool
	 */
	public static function is_plugin_active( $plugin ) {
		$plugin = ltrim( str_replace( '\\', '/', $plugin ), '/' );

		if ( 0 === strpos( $plugin, 'mu-plugins/' ) ) {
			return file_exists( WPMU_PLUGIN_DIR . '/' . basename( substr( $plugin, 11 ) ) );
		}

		if ( in_array( $plugin, (array) get_option( 'active_plugins', [] ), true ) ) {
			return true;
		}

		if ( is_multisite() ) {
			$sitewide = (array) get_site_option( 'active_sitewide_plugins', [] );

			return isset( $sitewide[ $plugin ] );
		}

		return false;
	}

	/**
	 * AyeCode plugins the block editor can name when one of their blocks is missing.
	 *
	 * When a plugin is not active, WordPress shows its blocks as core/missing with the
	 * original block name in originalName. The editor matches that name against this map,
	 * first on the exact block names listed under 'blocks', then on the block namespace,
	 * so it can say which plugin the block needs. Blocks are named textdomain/class-name,
	 * and some add-ons register under a namespace that another plugin owns (the v2 events
	 * calendar lived under geodirectory), which is what the exact list is for. It also
	 * supplies titles for blocks whose class name does not read well on its own; any other
	 * block gets its title from the class name with the plugin's 'prefixes' stripped.
	 *
	 * Keyed by plugin file. Each entry has:
	 * - 'name'       The plugin as the placeholder names it.
	 * - 'slug'       The wordpress.org slug, or '' when the plugin is not hosted there.
	 * - 'url'        The product page, used when there is no wordpress.org slug.
	 * - 'namespaces' Block namespaces the plugin registers under.
	 * - 'prefixes'   Class name prefixes to strip when building a block title.
	 * - 'blocks'     Exact block names mapped to a title.
	 *
	 * @return array<string, array{name: string, slug: string, url: string, namespaces: string[], prefixes: string[], blocks: array<string, string>}>
	 */
	public static function missing_block_plugins() {
		$plugins = [];

		$plugins['geodirectory/geodirectory.php'] = [
			'name'       => 'GeoDirectory',
			'slug'       => 'geodirectory',
			'url'        => 'https://wpgeodirectory.com/',
			'namespaces' => [ 'geodirectory' ],
			'prefixes'   => [ 'geodir-widget-' ],
			'blocks'     => [
				'geodirectory/geodir-widget-az-search' => 'A-Z Search',
				'geodirectory/geodir-widget-cpt-meta'  => 'CPT Meta',
			],
		];

		$plugins['geodir_location_manager/geodir_location_manager.php'] = [
			'name'       => 'Location Manager',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/location-manager/',
			'namespaces' => [ 'geodirlocation' ],
			'prefixes'   => [ 'geodir-location-widget-' ],
			'blocks'     => [
				'geodirlocation/geodir-location-widget-description' => 'Location Description',
				'geodirlocation/geodir-location-widget-near-me'     => 'Near Me Button',
			],
		];

		$plugins['geodir_payment_manager/geodir_payment_manager.php'] = [
			'name'       => 'Pricing Manager',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/pricing-manager/',
			'namespaces' => [ 'geodir-pricing' ],
			'prefixes'   => [],
			'blocks'     => [
				'geodir-pricing/pricingblock'     => 'Pricing',
				'geodir-pricing/expiredtextblock' => 'Single Expired Text',
				'geodir-pricing/userbundleblock'  => 'Bundle Posts',
			],
		];

		$plugins['geodir_custom_posts/geodir_custom_posts.php'] = [
			'name'       => 'Custom Post Types',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/custom-post-types/',
			'namespaces' => [ 'geodir-custom-posts' ],
			'prefixes'   => [],
			'blocks'     => [
				'geodir-custom-posts/cptlistings' => 'CPT Listings',
				'geodir-custom-posts/linkedposts' => 'Linked Posts',
			],
		];

		$plugins['geodir_claim_listing/geodir_claim_listing.php'] = [
			'name'       => 'Claim Listings',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/claim-listings/',
			'namespaces' => [ 'geodir-claim' ],
			'prefixes'   => [],
			'blocks'     => [
				'geodir-claim/claimbutton' => 'Post Claim',
			],
		];

		$plugins['geodir_list_manager/geodir_list_manager.php'] = [
			'name'       => 'List Manager',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/list-manager/',
			'namespaces' => [ 'gd-lists' ],
			'prefixes'   => [],
			'blocks'     => [
				'gd-lists/listloop'        => 'List Loop',
				'gd-lists/listloopactions' => 'List Loop Actions',
				'gd-lists/listsave'        => 'List Save',
				'gd-lists/listdescription' => 'List Description',
			],
		];

		$plugins['geodir_advance_search_filters/geodir-advanced-search.php'] = [
			'name'       => 'Advanced Search Filters',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/advanced-search-add-on/',
			'namespaces' => [ 'geodiradvancesearch' ],
			'prefixes'   => [ 'geodir-adv-search-widget-' ],
			'blocks'     => [],
		];

		$plugins['events-for-geodirectory/events-for-geodirectory.php'] = [
			'name'       => 'Events for GeoDirectory',
			'slug'       => 'events-for-geodirectory',
			'url'        => 'https://wpgeodirectory.com/downloads/events/',
			'namespaces' => [ 'geodirevents' ],
			'prefixes'   => [ 'geodir-event-widget-' ],
			'blocks'     => [
				'geodirevents/calendarblock'           => 'Events Calendar',
				'geodirevents/countdownblock'          => 'Event Countdown',
				'geodirevents/schedulesblock'          => 'Event Schedules',
				'geodirevents/ayiblock'                => 'Are You Interested?',
				'geodirevents/geodir-event-widget-ayi' => 'Are You Interested?',
				'geodirectory/geodir-event-widget-calendar' => 'Events Calendar',
			],
		];

		$plugins['geodir-embed/geodir-embed.php'] = [
			'name'       => 'GeoDirectory Embed',
			'slug'       => '',
			'url'        => 'https://wpgeodirectory.com/downloads/embeddable-ratings-badge/',
			'namespaces' => [ 'geodir-embed' ],
			'prefixes'   => [],
			'blocks'     => [
				'geodir-embed/embedblock' => 'Embed',
			],
		];

		$plugins['blockstrap-page-builder-blocks/blockstrap-page-builder-blocks.php'] = [
			'name'       => 'BlockStrap Blocks',
			'slug'       => 'blockstrap-page-builder-blocks',
			'url'        => 'https://ayecode.io/',
			'namespaces' => [ 'blockstrap', 'blockstrap-page-builder-blocks' ],
			'prefixes'   => [ 'blockstrap-widget-' ],
			'blocks'     => [],
		];

		/**
		 * Filter the plugins the editor names when one of their blocks is missing.
		 *
		 * @param array $plugins Plugin entries keyed by plugin file. See Utils::missing_block_plugins().
		 */
		return apply_filters( 'sd_missing_block_plugins', $plugins );
	}

	/**
	 * Evaluate a GeoDirectory field visibility rule.
	 *
	 * @param array $rule Rule array containing 'field', 'condition', 'search'.
	 * @return bool
	 */
	public static function block_check_rule_gd_field( $rule ) {
		global $gd_post;

		$match_found = false;

		if ( defined( 'GEODIRECTORY_VERSION' ) && ! empty( $gd_post->ID ) && ! empty( $rule['field'] ) && ! empty( $rule['condition'] ) ) {
			$args                     = [];
			$args['block_visibility'] = true;
			$args['key']              = $rule['field'];
			$args['condition']        = $rule['condition'];
			$args['search']           = isset( $rule['search'] ) ? $rule['search'] : '';

			// Accept the short condition names too, so a rule written as contains or not_contains
			// evaluates the same as the stored is_contains and is_not_contains forms.
			if ( 'contains' === $args['condition'] || 'not_contains' === $args['condition'] ) {
				$args['condition'] = 'is_' . $args['condition'];
			}

			if ( 'street' == $args['key'] ) {
				$args['key'] = 'address';
			}

			$match_field = $_match_field = $args['key'];

			if ( 'address' == $match_field ) {
				$match_field = 'street';
			} elseif ( 'post_images' == $match_field ) {
				$match_field = 'featured_image';
			}

			$find_post      = $gd_post;
			$find_post_keys = ! empty( $find_post ) ? array_keys( (array) $find_post ) : [];

			if ( ! empty( $find_post->ID ) && ! in_array( 'post_category', $find_post_keys ) ) {
				$find_post      = geodir_get_post_info( (int) $find_post->ID );
				$find_post_keys = ! empty( $find_post ) ? array_keys( (array) $find_post ) : [];
			}

			if ( '' === $match_field || ( ! empty( $find_post_keys ) && ( in_array( $match_field, $find_post_keys ) || in_array( $_match_field, $find_post_keys ) ) ) ) {
				$address_fields  = [ 'street2', 'neighbourhood', 'city', 'region', 'country', 'zip', 'latitude', 'longitude' ];
				$field           = [];
				$empty_field     = false;
				$standard_fields = self::visibility_gd_standard_fields();

				if ( $match_field && ! in_array( $match_field, array_keys( $standard_fields ) ) && ! in_array( $match_field, $address_fields ) ) {
					$package_id = geodir_get_post_package_id( $find_post->ID, $find_post->post_type );
					$fields     = geodir_post_custom_fields( $package_id, 'all', $find_post->post_type, 'none' );

					foreach ( $fields as $field_info ) {
						if ( $match_field == $field_info['htmlvar_name'] || $_match_field == $field_info['htmlvar_name'] ) {
							$field = $field_info;
							break;
						}
					}

					// Featured is a column on every listing table, so it is read with or without its custom field.
					if ( empty( $field ) && 'featured' !== $match_field ) {
						$empty_field = true;
					}
				}

				if ( in_array( $match_field, $address_fields ) && ( $address_fields = geodir_post_meta_address_fields( '' ) ) ) {
					if ( ! empty( $address_fields[ $match_field ] ) ) {
						$field = $address_fields[ $match_field ];
					}
				} elseif ( in_array( $match_field, array_keys( $standard_fields ) ) ) {
					if ( ! empty( $standard_fields[ $match_field ] ) ) {
						$field = $standard_fields[ $match_field ];
					}
				}

				$search      = self::gd_field_rule_search( $args['search'], $find_post->post_type, $rule, $field, $find_post );
				$is_date     = ( ! empty( $field['type'] ) && 'datepicker' == $field['type'] ) || in_array( $match_field, [ 'post_date', 'post_modified' ] );
				$is_date     = apply_filters( 'geodir_post_badge_is_date', $is_date, $match_field, $field, $args, $find_post );
				$match_value = isset( $find_post->{$match_field} ) && empty( $empty_field ) ? esc_attr( trim( $find_post->{$match_field} ) ) : '';
				$match_found = '' === $match_field ? true : false;

				if ( ! $match_found ) {
					if ( ( 'post_date' == $match_field || 'post_modified' == $match_field ) && ( empty( $args['condition'] ) || 'is_greater_than' == $args['condition'] || 'is_less_than' == $args['condition'] ) ) {
						if ( strpos( $search, '+' ) === false && strpos( $search, '-' ) === false ) {
							$search = '+' . $search;
						}
						$the_time   = 'post_modified' == $match_field ? get_the_modified_date( 'Y-m-d', $find_post ) : get_the_time( 'Y-m-d', $find_post );
						$until_time = strtotime( $the_time . ' ' . $search . ' days' );
						$now_time   = strtotime( date_i18n( 'Y-m-d', current_time( 'timestamp' ) ) );
						if ( ( empty( $args['condition'] ) || 'is_less_than' == $args['condition'] ) && $until_time > $now_time ) {
							$match_found = true;
						} elseif ( 'is_greater_than' == $args['condition'] && $until_time < $now_time ) {
							$match_found = true;
						}
					} else {
						switch ( $args['condition'] ) {
							case 'is_equal':
								$match_found = (bool) ( '' != $search && $match_value == $search );
								break;
							case 'is_not_equal':
								$match_found = (bool) ( '' != $search && $match_value != $search );
								break;
							case 'is_greater_than':
								$match_found = (bool) ( '' != $search && is_numeric( $search ) && is_numeric( $match_value ) && $match_value > $search );
								break;
							case 'is_less_than':
								$match_found = (bool) ( '' != $search && is_numeric( $search ) && is_numeric( $match_value ) && $match_value < $search );
								break;
							case 'is_empty':
								$match_found = (bool) ( '' === $match_value || false === $match_value || '0' === $match_value || is_null( $match_value ) );
								break;
							case 'is_not_empty':
								$match_found = (bool) ( '' !== $match_value && false !== $match_value && '0' !== $match_value && ! is_null( $match_value ) );
								break;
							case 'is_contains':
								$match_found = (bool) ( '' != $search && stripos( $match_value, $search ) !== false );
								break;
							case 'is_not_contains':
								$match_found = (bool) ( '' != $search && stripos( $match_value, $search ) === false );
								break;
						}
					}
				}

				$match_found = apply_filters( 'geodir_post_badge_check_match_found', $match_found, $args, $find_post );
			} else {
				$field  = [];
				$search = self::gd_field_rule_search( $args['search'], $find_post->post_type, $rule, $field, $find_post );

				$match_value = '';
				$match_found = '' === $match_field ? true : false;

				if ( ! $match_found ) {
					switch ( $args['condition'] ) {
						case 'is_equal':
							$match_found = (bool) ( '' != $search && $match_value == $search );
							break;
						case 'is_not_equal':
							$match_found = (bool) ( '' != $search && $match_value != $search );
							break;
						case 'is_greater_than':
							$match_found = false;
							break;
						case 'is_less_than':
							$match_found = false;
							break;
						case 'is_empty':
							$match_found = true;
							break;
						case 'is_not_empty':
							$match_found = false;
							break;
						case 'is_contains':
							$match_found = false;
							break;
						case 'is_not_contains':
							$match_found = false;
							break;
					}
				}

				$match_found = apply_filters( 'geodir_post_badge_check_match_found_empty', $match_found, $args, $find_post );
			}
		}

		return $match_found;
	}

	/**
	 * Resolve dynamic search tokens in a GD field visibility rule.
	 *
	 * @param string $search    Raw search value (may contain tokens like 'date_today').
	 * @param string $post_type Post type slug.
	 * @param array  $rule      Full rule array.
	 * @param array  $field     Field definition array.
	 * @param mixed  $gd_post   GeoDirectory post object.
	 * @return string Resolved search value.
	 */
	public static function gd_field_rule_search( $search, $post_type, $rule, $field = [], $gd_post = [] ) {
		global $post;

		if ( ! $search ) {
			return $search;
		}

		$orig_search = $search;
		$_search     = strtolower( $search );

		if ( ! empty( $rule['field'] ) && 'post_author' == $rule['field'] ) {
			if ( 'current_user' == $search ) {
				$search = is_user_logged_in() ? (int) get_current_user_id() : - 1;
			} elseif ( 'current_author' == $search ) {
				$search = ( ! empty( $post ) && 'page' != $post->post_type && isset( $post->post_author ) ) ? absint( $post->post_author ) : - 1;
			}
		} elseif ( 'date_today' == $_search ) {
			$search = date( 'Y-m-d' );
		} elseif ( 'date_tomorrow' == $_search ) {
			$search = date( 'Y-m-d', strtotime( '+1 day' ) );
		} elseif ( 'date_yesterday' == $_search ) {
			$search = date( 'Y-m-d', strtotime( '-1 day' ) );
		} elseif ( 'time_his' == $_search ) {
			$search = date( 'H:i:s' );
		} elseif ( 'time_hi' == $_search ) {
			$search = date( 'H:i' );
		} elseif ( 'datetime_now' == $_search ) {
			$search = date( 'Y-m-d H:i:s' );
		} elseif ( strpos( $_search, 'datetime_after_' ) === 0 ) {
			$_searches = explode( 'datetime_after_', $_search, 2 );
			$search    = ! empty( $_searches[1] ) ? date( 'Y-m-d H:i:s', strtotime( '+ ' . str_replace( '_', ' ', $_searches[1] ) ) ) : date( 'Y-m-d H:i:s' );
		} elseif ( strpos( $_search, 'datetime_before_' ) === 0 ) {
			$_searches = explode( 'datetime_before_', $_search, 2 );
			$search    = ! empty( $_searches[1] ) ? date( 'Y-m-d H:i:s', strtotime( '- ' . str_replace( '_', ' ', $_searches[1] ) ) ) : date( 'Y-m-d H:i:s' );
		} elseif ( strpos( $_search, 'date_after_' ) === 0 ) {
			$_searches = explode( 'date_after_', $_search, 2 );
			$search    = ! empty( $_searches[1] ) ? date( 'Y-m-d', strtotime( '+ ' . str_replace( '_', ' ', $_searches[1] ) ) ) : date( 'Y-m-d' );
		} elseif ( strpos( $_search, 'date_before_' ) === 0 ) {
			$_searches = explode( 'date_before_', $_search, 2 );
			$search    = ! empty( $_searches[1] ) ? date( 'Y-m-d', strtotime( '- ' . str_replace( '_', ' ', $_searches[1] ) ) ) : date( 'Y-m-d' );
		}

		return apply_filters( 'sd_gd_field_rule_search', $search, $post_type, $rule, $orig_search );
	}

	// -------------------------------------------------------------------------
	// Field helpers
	// -------------------------------------------------------------------------

	/**
	 * Build an element_require conditional expression for shape-divider fields.
	 *
	 * Returns a parenthesised OR expression over every shape whose supported-feature
	 * list contains $key. Moved from ShapeFields::element_require_string().
	 *
	 * @param array  $args Array of shape => supported-keys pairs.
	 * @param string $key  The feature key to check (e.g. 'flip', 'invert').
	 * @param string $type The field-prefix used in the expression (e.g. 'sd').
	 * @return string
	 */
	public static function element_require( array $args, string $key, string $type ): string {
		$requires = [];

		foreach ( $args as $shape => $supported ) {
			if ( in_array( $key, $supported, true ) ) {
				$requires[] = '[%' . $type . '%]=="' . $shape . '"';
			}
		}

		return $requires ? '(' . implode( ' || ', $requires ) . ')' : '';
	}

	// -------------------------------------------------------------------------
	// Shortcode helpers
	// -------------------------------------------------------------------------

	/**
	 * Extract the shortcode tag slug from a shortcode string or bare tag name.
	 *
	 * @param string $str Shortcode string (e.g. "[bs_alert text='Hi']") or bare tag.
	 * @return string The tag slug.
	 */
	public static function get_shortcode_slug( $str ) {
		if ( isset( $str[0] ) && '[' === $str[0] ) {
			$str = substr( $str, 1 );
		}

		return strtok( $str, ' ' );
	}

	/**
	 * Reads the attributes out of a full "[tag a='1' b='2']" string.
	 *
	 * @param string $str A shortcode string, or a bare tag name.
	 * @return array Attribute key/value pairs; empty when there are none.
	 */
	public static function get_shortcode_atts( $str ) {
		if ( ! is_string( $str ) || ! isset( $str[0] ) || '[' !== $str[0] ) {
			return [];
		}

		$inner = trim( $str, '[]' );
		$inner = trim( substr( $inner, strlen( strtok( $inner, ' ' ) ) ) );

		if ( '' === $inner ) {
			return [];
		}

		$atts = shortcode_parse_atts( $inner );

		return is_array( $atts ) ? $atts : [];
	}

	/**
	 * How many block handlers render_shortcode_tag() is inside of.
	 *
	 * @var int
	 */
	private static $block_render_depth = 0;

	/**
	 * Render a block through its shortcode handler without writing it as shortcode text.
	 *
	 * A block used to be written out as "[tag a='1']" and handed to do_shortcode(). That
	 * scanned whatever the block wrapped, so a shortcode in a comment or a title inside a
	 * container ran, and a "]" in any setting ended the tag early. The handler is called
	 * with the settings instead, and nothing is parsed.
	 *
	 * The values are escaped and unslashed exactly as the shortcode text was, so a block
	 * receives what it always has, by this route and by a typed shortcode alike.
	 *
	 * @param string $name    The stored tag: a bare tag, or a full "[tag a='1']" string.
	 * @param array  $args    The block attributes.
	 * @param string $content The rendered inner blocks of a nested block.
	 * @return string The block's output; empty when the tag is not registered.
	 */
	public static function render_shortcode_tag( $name, $args = [], $content = '' ): string {
		global $shortcode_tags;

		$tag = (string) self::get_shortcode_slug( (string) $name );

		if ( '' === $tag || ! isset( $shortcode_tags[ $tag ] ) || ! is_callable( $shortcode_tags[ $tag ] ) ) {
			return '';
		}

		$stored = self::get_shortcode_atts( $name );
		$args   = (array) $args;

		unset( $args['content'], $args['sd_shortcode'], $args['sd_shortcode_close'], $args['metadata'] );

		$attr = [];

		foreach ( array_merge( $stored, $args ) as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ',', $value );
			}
			if ( ! empty( $value ) ) {
				$value = wp_unslash( $value );
			}

			// What esc_attr() wrote into the shortcode text and shortcode_parse_atts() read back.
			$value = stripcslashes( (string) preg_replace( "/[\x{00a0}\x{200b}]+/u", ' ', esc_attr( $value ) ) );

			$attr[ strtolower( sanitize_title_with_dashes( $key ) ) ] = $value;
		}

		// The two filters do_shortcode() runs around a handler, so code hooked to them still sees blocks.
		$m      = [ '', '', $tag, '', '', $content, '' ];
		$output = apply_filters( 'pre_do_shortcode_tag', false, $tag, $attr, $m );

		if ( false === $output ) {
			++self::$block_render_depth;

			try {
				$output = call_user_func( $shortcode_tags[ $tag ], $attr, $content, $tag );
			} finally {
				--self::$block_render_depth;
			}

			$output = apply_filters( 'do_shortcode_tag', $output, $tag, $attr, $m );
		}

		return (string) $output;
	}

	/**
	 * Whether the handler now running was called for a block, by render_shortcode_tag().
	 *
	 * The content a block's handler receives is its rendered inner blocks. A typed
	 * shortcode's content is the text between its tags, with any shortcode in it still
	 * to run. A block that prints its content later (a modal in the footer) asks here
	 * which of the two it was given.
	 *
	 * @return bool
	 */
	public static function is_block_render(): bool {
		return self::$block_render_depth > 0;
	}

	/**
	 * Make text someone else wrote inert before a block prints it.
	 *
	 * WordPress scans a post's content for shortcodes after its blocks have rendered, so a
	 * title, a comment, a name or a field value that holds "[tag]" would run there. The
	 * brackets are written as entities, which look the same and are never read as a tag,
	 * and block comment delimiters are removed so the text cannot be parsed as a block.
	 *
	 * Call it last, on the escaped value: decoding entities afterwards undoes it.
	 *
	 * @param mixed $text The escaped text.
	 * @return mixed The text, unchanged when it is not a string.
	 */
	public static function neutralize_shortcodes( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return $text;
		}

		if ( false !== strpos( $text, '<!--' ) ) {
			$text = (string) preg_replace( '/<!--\s*\/?wp:.*?-->/s', '', $text );
		}

		if ( false !== strpos( $text, '[' ) || false !== strpos( $text, ']' ) ) {
			$text = str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], $text );
		}

		return $text;
	}

	/**
	 * Make a block's finished markup inert to the shortcode parser.
	 *
	 * The markup of a block with no inner blocks is its own settings and whatever data it
	 * looked up: a title, a name, a field value. None of it is meant to run, and a block
	 * placed in a post's content is scanned by WordPress afterwards. Unlike
	 * neutralize_shortcodes() this is given whole markup, where a bracket can be part of a
	 * JSON list in an attribute, so only a bracket that opens a registered shortcode is
	 * written as an entity, and a script or a style is left exactly as it is.
	 *
	 * @param string $html A block's rendered markup.
	 * @return string
	 */
	public static function neutralize_block_output( string $html ): string {
		global $shortcode_tags;

		if ( '' === $html || false === strpos( $html, '[' ) || empty( $shortcode_tags ) ) {
			return $html;
		}

		static $pattern = '', $count = -1;

		// The list only grows during a request, so its size tells when to rebuild.
		if ( count( $shortcode_tags ) !== $count ) {
			$count   = count( $shortcode_tags );
			$pattern = '/\[(?=[\[\/]*(?:' . implode( '|', array_map( 'preg_quote', array_keys( $shortcode_tags ) ) ) . ')(?![\w-]))/';
		}

		if ( false === stripos( $html, '<script' ) && false === stripos( $html, '<style' ) ) {
			return (string) preg_replace( $pattern, '&#91;', $html );
		}

		$parts = preg_split( '#(<(script|style)\b[^>]*>.*?</\2\s*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $parts ) ) {
			return $html;
		}

		$out = '';

		// Each split gives: markup, a whole script or style, its tag name.
		for ( $i = 0, $n = count( $parts ); $i < $n; $i += 3 ) {
			$out .= (string) preg_replace( $pattern, '&#91;', $parts[ $i ] );
			$out .= $parts[ $i + 1 ] ?? '';
		}

		return $out;
	}

	/**
	 * Build a shortcode string from a tag name, attributes array, and optional content.
	 *
	 * @param string $name    Shortcode tag name (or full "[tag …]" string, slug is extracted).
	 * @param array  $args    Attribute key/value pairs.
	 * @param string $content Content to wrap between opening and closing tags.
	 * @return string The compiled shortcode string, or '' if $name is empty.
	 */
	public static function build_shortcode( $name, $args = [], $content = '' ) {
		if ( ! $name ) {
			return '';
		}

		// A full "[tag a='1']" string carries attributes of its own. A block saved before
		// those attributes moved onto the block itself has them here and nowhere else, so
		// they stand as the defaults and anything in $args wins over them. Without this the
		// slug is taken and the rest of the stored string is thrown away, and every such
		// block silently loses its settings.
		$stored = self::get_shortcode_atts( $name );

		$name       = self::get_shortcode_slug( $name );
		$attributes = '';

		unset( $args['content'], $args['sd_shortcode'], $args['sd_shortcode_close'], $args['metadata'] );

		$args = array_merge( $stored, (array) $args );

		if ( ! empty( $args ) ) {
			foreach ( $args as $key => $value ) {
				if ( is_array( $value ) ) {
					$value = implode( ',', $value );
				}
				if ( ! empty( $value ) ) {
					$value = wp_unslash( $value );
				}
				$attributes .= ' ' . esc_attr( sanitize_title_with_dashes( $key ) ) . "='" . esc_attr( $value ) . "' ";
			}
		}

		$shortcode = $attributes
			? '[' . esc_attr( $name ) . ' ' . $attributes . ']'
			: '[' . esc_attr( $name ) . ']';

		if ( ! empty( $content ) ) {
			$shortcode .= $content;
			$shortcode .= '[/' . esc_attr( $name ) . ']';
		}

		return $shortcode;
	}
}
