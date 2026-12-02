<?php

namespace AyeCode\SuperDuper\Fields;

use AyeCode\SuperDuper\Helpers\ColorOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static factory methods for style-related field definitions
 * (border, shadow, background, display, opacity, hover, z-index, overflow, scrollbars).
 *
 * Single-field methods take only $overwrite = [].
 * Group methods take $prefix = '' and $overwrite = [].
 *
 * @version 3.0.4-beta
 */
final class StyleFields {

	// -------------------------------------------------------------------------
	// Border — single-field methods
	// -------------------------------------------------------------------------

	/**
	 * Border color select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_show( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Border color', 'ayecode-connect' ),
			'options'  => [ '' => __( 'Default', 'ayecode-connect' ), '0' => __( 'None', 'ayecode-connect' ) ] + ColorOptions::aui( [ 'core', 'subtle' ] ),
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_border';
		}

		return $input;
	}

	/**
	 * Border show/sides select field (full, top, bottom, etc.).
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_style( array $overwrite = [] ): array {
		$defaults = [
			'type'            => 'select',
			'title'           => __( 'Border show', 'ayecode-connect' ),
			'options'         => [
				'border'          => __( 'Full (set color to show)', 'ayecode-connect' ),
				'border-top'      => __( 'Top', 'ayecode-connect' ),
				'border-bottom'   => __( 'Bottom', 'ayecode-connect' ),
				'border-left'     => __( 'Left', 'ayecode-connect' ),
				'border-right'    => __( 'Right', 'ayecode-connect' ),
				'border-top-0'    => __( '-Top', 'ayecode-connect' ),
				'border-bottom-0' => __( '-Bottom', 'ayecode-connect' ),
				'border-left-0'   => __( '-Left', 'ayecode-connect' ),
				'border-right-0'  => __( '-Right', 'ayecode-connect' ),
			],
			'default'         => '',
			'desc_tip'        => true,
			'group'           => 'wrapper-styles',
			'element_require' => '([%border%]&&[%border%]!="0")',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'], $clean['element_require'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_type';
		}

		return $input;
	}

	/**
	 * Border width select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_width( array $overwrite = [] ): array {
		$defaults = [
			'type'            => 'select',
			'title'           => __( 'Border width', 'ayecode-connect' ),
			'options'         => [
				''         => __( 'Default', 'ayecode-connect' ),
				'border-2' => '2',
				'border-3' => '3',
				'border-4' => '4',
				'border-5' => '5',
			],
			'default'         => '',
			'desc_tip'        => true,
			'group'           => 'wrapper-styles',
			'element_require' => '([%border%]&&[%border%]!="0")',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'], $clean['element_require'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_width';
		}

		return $input;
	}

	/**
	 * Border opacity select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_opacity( array $overwrite = [] ): array {
		$defaults = [
			'type'            => 'select',
			'title'           => __( 'Border opacity', 'ayecode-connect' ),
			'options'         => [
				''                  => __( 'Default', 'ayecode-connect' ),
				'border-opacity-75' => '75%',
				'border-opacity-50' => '50%',
				'border-opacity-25' => '25%',
				'border-opacity-10' => '10%',
			],
			'default'         => '',
			'desc_tip'        => true,
			'group'           => 'wrapper-styles',
			'element_require' => '([%border%]&&[%border%]!="0")',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'], $clean['element_require'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_opacity';
		}

		return $input;
	}

	/**
	 * Border radius type select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_radius( array $overwrite = [] ): array {
		$defaults = [
			'type'            => 'select',
			'title'           => __( 'Border radius type', 'ayecode-connect' ),
			'options'         => [
				''               => __( 'Default', 'ayecode-connect' ),
				'rounded'        => 'rounded',
				'rounded-top'    => 'rounded-top',
				'rounded-right'  => 'rounded-right',
				'rounded-bottom' => 'rounded-bottom',
				'rounded-left'   => 'rounded-left',
			],
			'default'         => '',
			'desc_tip'        => true,
			'group'           => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'], $clean['element_require'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_rounded';
		}

		return $input;
	}

	/**
	 * Border radius size select field.
	 *
	 * Pass 'device_type' => 'Tablet' or 'Desktop' in $overwrite for the responsive
	 * variants (keys rounded_size_md / rounded_size_lg, output as rounded-md-* / rounded-lg-*).
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function border_radius_size( array $overwrite = [] ): array {
		$device_size = '';
		if ( ! empty( $overwrite['device_type'] ) ) {
			if ( 'Tablet' === $overwrite['device_type'] ) {
				$device_size = '_md';
			} elseif ( 'Desktop' === $overwrite['device_type'] ) {
				$device_size = '_lg';
			}
		}

		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Border radius size', 'ayecode-connect' ),
			'options'  => [
				''       => __( 'Default', 'ayecode-connect' ),
				'0'      => '0',
				'1'      => '1',
				'2'      => '2',
				'3'      => '3',
				'4'      => '4',
				'5'      => '5',
				'6'      => '6',
				'7'      => '7',
				'circle' => 'circle',
				'pill'   => 'pill',
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'], $clean['element_require'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_border_input_rounded_size' . $device_size;
		}

		return $input;
	}

	// -------------------------------------------------------------------------
	// Single-field methods
	// -------------------------------------------------------------------------

	/**
	 * Shadow select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function shadow( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Shadow', 'ayecode-connect' ),
			'options'  => [
				''          => __( 'None', 'ayecode-connect' ),
				'shadow-sm' => __( 'Small', 'ayecode-connect' ),
				'shadow'    => __( 'Regular', 'ayecode-connect' ),
				'shadow-lg' => __( 'Large', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_shadow_input';
		}

		return $input;
	}

	/**
	 * Display select field.
	 *
	 * Pass 'device_type' => 'Tablet' or 'Desktop' in $overwrite for responsive variants.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function display( array $overwrite = [] ): array {
		$device_size = '';
		if ( ! empty( $overwrite['device_type'] ) ) {
			if ( 'Tablet' === $overwrite['device_type'] ) {
				$device_size = '-md';
			} elseif ( 'Desktop' === $overwrite['device_type'] ) {
				$device_size = '-lg';
			}
		}

		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Display', 'ayecode-connect' ),
			'options'  => [
				''                                   => __( 'Default', 'ayecode-connect' ),
				'd' . $device_size . '-none'         => 'none',
				'd' . $device_size . '-inline'       => 'inline',
				'd' . $device_size . '-inline-block' => 'inline-block',
				'd' . $device_size . '-block'        => 'block',
				'd' . $device_size . '-table'        => 'table',
				'd' . $device_size . '-table-cell'   => 'table-cell',
				'd' . $device_size . '-table-row'    => 'table-row',
				'd' . $device_size . '-flex'         => 'flex',
				'd' . $device_size . '-inline-flex'  => 'inline-flex',
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_display_input' . $device_size;
		}

		return $input;
	}

	/**
	 * Single background color select field (no gradient/image support).
	 *
	 * For a full background group with color, gradient, and image, use background_group().
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function background( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Background color', 'ayecode-connect' ),
			'options'  => ColorOptions::aui( [ 'none', 'transparent', 'core', 'subtle' ] ),
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_background_input';
		}

		return $input;
	}

	/**
	 * Opacity select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function opacity( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Opacity', 'ayecode-connect' ),
			'options'  => [
				''            => __( 'Default', 'ayecode-connect' ),
				'opacity-10'  => '10%',
				'opacity-15'  => '15%',
				'opacity-25'  => '25%',
				'opacity-35'  => '35%',
				'opacity-40'  => '40%',
				'opacity-50'  => '50%',
				'opacity-60'  => '60%',
				'opacity-65'  => '65%',
				'opacity-70'  => '70%',
				'opacity-75'  => '75%',
				'opacity-80'  => '80%',
				'opacity-90'  => '90%',
				'opacity-100' => '100%',
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_opacity_input';
		}

		return $input;
	}

	/**
	 * Hover animations multi-select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function hover_animation( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'multiple' => true,
			'title'    => __( 'Hover animations', 'ayecode-connect' ),
			'options'  => [
				''                 => __( 'none', 'ayecode-connect' ),
				'hover-zoom'       => __( 'Zoom', 'ayecode-connect' ),
				'hover-shadow'     => __( 'Shadow', 'ayecode-connect' ),
				'hover-move-up'    => __( 'Move up', 'ayecode-connect' ),
				'hover-move-down'  => __( 'Move down', 'ayecode-connect' ),
				'hover-move-left'  => __( 'Move left', 'ayecode-connect' ),
				'hover-move-right' => __( 'Move right', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'animations',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_hover_animations_input';
		}

		return $input;
	}

	/**
	 * Hover icon animation select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function hover_icon_animation( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'multiple' => false,
			'title'    => __( 'Icon Hover Animations', 'ayecode-connect' ),
			'options'  => [
				''                    => __( 'none', 'ayecode-connect' ),
				'animate-shake'       => __( 'Shake', 'ayecode-connect' ),
				'animate-pulse'       => __( 'Pulse', 'ayecode-connect' ),
				'animate-rotate'      => __( 'Rotate', 'ayecode-connect' ),
				'animate-scale'       => __( 'Scale', 'ayecode-connect' ),
				'animate-slide-end'   => __( 'Slide end', 'ayecode-connect' ),
				'animate-slide-start' => __( 'Slide start', 'ayecode-connect' ),
				'animate-slide-up'    => __( 'Slide up', 'ayecode-connect' ),
				'animate-slide-down'  => __( 'Slide down', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'animations',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_hover_icon_animation_input';
		}

		return $input;
	}

	/**
	 * Entrance animation select field: the block plays in once when it first scrolls
	 * into view (AyeCode UI's aui-reveal classes).
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function entrance_animation( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Entrance animation', 'ayecode-connect' ),
			'options'  => [
				''           => __( 'None', 'ayecode-connect' ),
				'fade'       => __( 'Fade in', 'ayecode-connect' ),
				'fade-up'    => __( 'Fade up', 'ayecode-connect' ),
				'fade-down'  => __( 'Fade down', 'ayecode-connect' ),
				'fade-start' => __( 'Fade in from start', 'ayecode-connect' ),
				'fade-end'   => __( 'Fade in from end', 'ayecode-connect' ),
				'zoom-in'    => __( 'Zoom in', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc'     => __( 'Plays once as the block scrolls into view. Best kept off the first screen, as it delays the page looking loaded.', 'ayecode-connect' ),
			'desc_tip' => true,
			'group'    => 'animations',
		];

		return wp_parse_args( $overwrite, $defaults );
	}

	/**
	 * Entrance animation delay select field, to stagger blocks that come into view together.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function entrance_delay( array $overwrite = [] ): array {
		$defaults = [
			'type'            => 'select',
			'title'           => __( 'Entrance delay', 'ayecode-connect' ),
			'options'         => [
				''     => __( 'None', 'ayecode-connect' ),
				'100'  => '0.1s',
				'200'  => '0.2s',
				'300'  => '0.3s',
				'500'  => '0.5s',
				'750'  => '0.75s',
				'1000' => '1s',
			],
			'default'         => '',
			'desc_tip'        => true,
			'group'           => 'animations',
			'element_require' => '[%entrance_animation%]!=""',
		];

		return wp_parse_args( $overwrite, $defaults );
	}

	/**
	 * Image hover effect select field.
	 *
	 * One value holds the whole effect, so a saved block never needs migrating when a
	 * combination is added. sd_get_image_hover_effect() turns it into the parts to output.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function image_hover_effect( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Hover effect', 'ayecode-connect' ),
			'desc'     => __( 'What happens when the image is hovered.', 'ayecode-connect' ),
			'ai-desc'  => 'The icon, and on a gallery the darken, only show when the image is linked or opens a lightbox. Zoom works on any image.',
			'options'  => [
				''                 => __( 'Darken + Icon', 'ayecode-connect' ),
				'darken'           => __( 'Darken', 'ayecode-connect' ),
				'zoom'             => __( 'Zoom', 'ayecode-connect' ),
				'zoom-darken'      => __( 'Zoom + Darken', 'ayecode-connect' ),
				'zoom-darken-icon' => __( 'Zoom + Darken + Icon', 'ayecode-connect' ),
				'none'             => __( 'None', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'animations',
		];

		return wp_parse_args( $overwrite, $defaults );
	}

	/**
	 * Z-index select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function zindex( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Z-index', 'ayecode-connect' ),
			// Bootstrap's z-index utilities (z-n1 to z-3), the stacking steps inside a section.
			'options'  => [
				''     => __( 'Default', 'ayecode-connect' ),
				'z-n1' => '-1',
				'z-0'  => '0',
				'z-1'  => '1',
				'z-2'  => '2',
				'z-3'  => '3',
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_zindex_input';
		}

		return $input;
	}

	/**
	 * Overflow select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function overflow( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Overflow', 'ayecode-connect' ),
			'options'  => [
				''                 => __( 'Default', 'ayecode-connect' ),
				'overflow-auto'    => __( 'Auto', 'ayecode-connect' ),
				'overflow-hidden'  => __( 'Hidden', 'ayecode-connect' ),
				'overflow-visible' => __( 'Visible', 'ayecode-connect' ),
				'overflow-scroll'  => __( 'Scroll', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_overflow_input';
		}

		return $input;
	}

	/**
	 * Scrollbars style select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function scrollbars( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Scrollbars', 'ayecode-connect' ),
			'options'  => [
				''               => __( 'Default', 'ayecode-connect' ),
				'scrollbars-ios' => __( 'IOS Style', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'wrapper-styles',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_scrollbars_input';
		}

		return $input;
	}

	/**
	 * Bootstrap color mode select field.
	 *
	 * Bootstrap 5.3 scopes its color variables to the nearest data-bs-theme
	 * attribute, so setting it on a wrapper pins that element and everything
	 * inside it to one mode regardless of the mode set on the html element.
	 * The empty value inherits. There is deliberately no auto option: auto is
	 * resolved to light or dark by script on the html element, and an element
	 * that follows the page is exactly what inherit already does.
	 *
	 * The value is an attribute, not a class, so sd_build_aui_class() does not
	 * output it. A block opts in by passing it through its blockProps, e.g.
	 * 'if_data-bs-theme' => '["light","dark"].includes(props.attributes.color_mode) ? props.attributes.color_mode : undefined'
	 *
	 * @param array $overwrite Field config overrides.
	 * @return array
	 */
	public static function color_mode( array $overwrite = [] ): array {
		$defaults = [
			'type'     => 'select',
			'title'    => __( 'Color mode', 'ayecode-connect' ),
			'desc'     => __( 'Force this element and its contents to always display in light or dark mode.', 'ayecode-connect' ),
			'ai-desc'  => 'Pins this block and its contents to one mode (data-bs-theme). It paints no background and plain text keeps the outer colour, so also set bg (e.g. body) and text_color body.',
			'options'  => [
				''      => __( 'Inherit', 'ayecode-connect' ),
				'light' => __( 'Light', 'ayecode-connect' ),
				'dark'  => __( 'Dark', 'ayecode-connect' ),
			],
			'default'  => '',
			'desc_tip' => true,
			'group'    => 'background',
		];

		$input = wp_parse_args( $overwrite, $defaults );

		$clean = $overwrite;
		unset( $clean['device_type'] );
		if ( empty( $clean ) ) {
			$input['block_component'] = 'sd_get_color_mode_input';
		}

		return $input;
	}

	// -------------------------------------------------------------------------
	// Group methods
	// -------------------------------------------------------------------------

	/**
	 * Return the border and border radius field definitions keyed by argument name.
	 *
	 * The border style fields only show once a border is set; when $prefix is set their
	 * element_require conditions reference the prefixed border key. The radius fields
	 * always show, as a rounded background or image needs no border.
	 *
	 * The unprefixed group also gets Tablet and Desktop radius sizes (rounded_size_md,
	 * rounded_size_lg), which the shared class builder outputs. A prefixed group is
	 * mapped by its block, so it only gets the base size.
	 *
	 * @param string $prefix   Optional prefix for all field keys (e.g. 'card_' → 'card_border', …).
	 * @param array  $overwrite Per-field overwrite config applied to every field.
	 * @return array<string, array>
	 */
	public static function border_group( string $prefix = '', array $overwrite = [] ): array {
		$border_key = $prefix . 'border';
		$er         = '([%' . $border_key . '%]&&[%' . $border_key . '%]!="0")';

		// Dependent fields need to reference the (possibly prefixed) border key.
		$dep_overwrite = array_merge( $overwrite, [ 'element_require' => $er ] );

		$fields = [
			$prefix . 'border'         => self::border_show( $overwrite ),
			$prefix . 'border_type'    => self::border_style( $dep_overwrite ),
			$prefix . 'border_width'   => self::border_width( $dep_overwrite ),
			$prefix . 'border_opacity' => self::border_opacity( $dep_overwrite ),
			$prefix . 'rounded'        => self::border_radius( $overwrite ),
		];

		if ( '' === $prefix ) {
			$fields['rounded_size']    = self::border_radius_size( array_merge( $overwrite, [ 'device_type' => 'Mobile' ] ) );
			$fields['rounded_size_md'] = self::border_radius_size( array_merge( $overwrite, [ 'device_type' => 'Tablet' ] ) );
			$fields['rounded_size_lg'] = self::border_radius_size( array_merge( $overwrite, [ 'device_type' => 'Desktop' ] ) );
		} else {
			$fields[ $prefix . 'rounded_size' ] = self::border_radius_size( $overwrite );
		}

		return $fields;
	}

	/**
	 * Return all background field definitions (color, custom color, gradient, and image).
	 *
	 * @param string $prefix               Key prefix / base key (default 'bg' → keys: bg, bg_color, bg_gradient, …).
	 * @param array  $overwrite             Global overwrite applied to every sub-field.
	 * @param array  $field_overwrites      Per-field overwrite map merged on top of $overwrite.
	 *                                      Valid keys: 'color', 'gradient', 'on_text', 'image', 'opacity', 'blur'.
	 *                                      'opacity' and 'blur' are on by default only for the 'bg' prefix
	 *                                      without button colors; pass [] to add them to another prefix.
	 *                                      Pass false as a key value to omit that sub-field entirely.
	 *                                      Example: [ 'color' => [ 'default' => '#ff0000' ], 'image' => false ]
	 * @param bool   $include_button_colors Whether to include button-specific colors in the palette.
	 * @return array<string, array>
	 */
	public static function background_group( string $prefix = 'bg', array $overwrite = [], array $field_overwrites = [], bool $include_button_colors = false ): array {
		// Resolve per-sub-field overwrite: merge $overwrite (global) with the per-field delta,
		// or false if the caller explicitly passed false to omit that sub-field.
		$ow_color    = array_key_exists( 'color', $field_overwrites )
			? ( false === $field_overwrites['color']    ? false : array_merge( $overwrite, (array) $field_overwrites['color'] ) )
			: $overwrite;
		$ow_gradient = array_key_exists( 'gradient', $field_overwrites )
			? ( false === $field_overwrites['gradient'] ? false : array_merge( $overwrite, (array) $field_overwrites['gradient'] ) )
			: $overwrite;
		// on_text defaults to following gradient — disabling gradient also disables on_text unless explicitly set.
		$ow_on_text  = array_key_exists( 'on_text', $field_overwrites )
			? ( false === $field_overwrites['on_text']  ? false : array_merge( $overwrite, (array) $field_overwrites['on_text'] ) )
			: $ow_gradient;
		$ow_image    = array_key_exists( 'image', $field_overwrites )
			? ( false === $field_overwrites['image']    ? false : array_merge( $overwrite, (array) $field_overwrites['image'] ) )
			: $overwrite;
		// Opacity and blur are output by the shared class builder, which only reads the
		// unprefixed bg keys, so other prefixes (and button colors) opt in explicitly.
		$extras_default = ( 'bg' === $prefix && ! $include_button_colors ) ? $overwrite : false;
		$ow_opacity     = array_key_exists( 'opacity', $field_overwrites )
			? ( false === $field_overwrites['opacity'] ? false : array_merge( $overwrite, (array) $field_overwrites['opacity'] ) )
			: $extras_default;
		$ow_blur        = array_key_exists( 'blur', $field_overwrites )
			? ( false === $field_overwrites['blur']    ? false : array_merge( $overwrite, (array) $field_overwrites['blur'] ) )
			: $extras_default;

		$color_types = $include_button_colors
			? [ 'none', 'transparent', 'core', 'outline', 'outline_btn_text' ]
			: [ 'none', 'transparent', 'core', 'subtle' ];

		$options = ColorOptions::aui( $color_types );

		if ( false !== $ow_color ) {
			$options['custom-color'] = __( 'Custom Color', 'ayecode-connect' );
		}

		if ( false !== $ow_gradient ) {
			$options['custom-gradient'] = __( 'Custom Gradient', 'ayecode-connect' );
		}

		$main_defaults = [
			'type'             => 'select',
			'title'            => __( 'Background Color', 'ayecode-connect' ),
			'options'          => $options,
			'default'          => '',
			'desc_tip'         => true,
			'group'            => 'wrapper-styles',
			'clears_on_change' => [
				'custom-color'    => [ $prefix . '_gradient' ],
				'custom-gradient' => [ $prefix . '_color' ],
				'default_case'    => [ $prefix . '_color', $prefix . '_gradient' ],
			],
		];

		$fields = [];

		if ( false !== $overwrite ) {
			$fields[ $prefix ] = wp_parse_args( $overwrite, $main_defaults );
		}

		if ( false !== $ow_opacity ) {
			$fields[ $prefix . '_opacity' ] = wp_parse_args(
				$ow_opacity,
				[
					'type'            => 'select',
					'title'           => __( 'Background opacity', 'ayecode-connect' ),
					'options'         => [
						''              => __( 'Default (100%)', 'ayecode-connect' ),
						'bg-opacity-90' => '90%',
						'bg-opacity-80' => '80%',
						'bg-opacity-75' => '75%',
						'bg-opacity-70' => '70%',
						'bg-opacity-60' => '60%',
						'bg-opacity-50' => '50%',
						'bg-opacity-40' => '40%',
						'bg-opacity-30' => '30%',
						'bg-opacity-25' => '25%',
						'bg-opacity-20' => '20%',
						'bg-opacity-10' => '10%',
					],
					'default'         => '',
					'desc_tip'        => true,
					'desc'            => __( 'Makes the background color see-through. Unlike a custom color, it follows light and dark mode.', 'ayecode-connect' ),
					'ai-desc'         => 'Only on a named ' . $prefix . ' colour (e.g. body, dark), not transparent or custom. Unlike an rgba custom colour it follows light and dark mode.',
					'group'           => 'wrapper-styles',
					'element_require' => '[%' . $prefix . '%]!="" && [%' . $prefix . '%]!="transparent" && [%' . $prefix . '%]!="custom-color" && [%' . $prefix . '%]!="custom-gradient"',
				]
			);
		}

		if ( false !== $ow_blur ) {
			$fields[ $prefix . '_blur' ] = wp_parse_args(
				$ow_blur,
				[
					'type'            => 'select',
					'title'           => __( 'Backdrop blur', 'ayecode-connect' ),
					'options'         => [
						''                 => __( 'None', 'ayecode-connect' ),
						'backdrop-blur-sm' => __( 'Small', 'ayecode-connect' ),
						'backdrop-blur-md' => __( 'Medium', 'ayecode-connect' ),
						'backdrop-blur-lg' => __( 'Large', 'ayecode-connect' ),
					],
					'default'         => '',
					'desc_tip'        => true,
					'desc'            => __( 'Blurs what shows through a see-through background, such as page content scrolling under a sticky navbar.', 'ayecode-connect' ),
					'ai-desc'         => 'Needs a see-through background (' . $prefix . '_opacity or transparent); a solid ' . $prefix . ' hides it.',
					'group'           => 'wrapper-styles',
					'element_require' => '[%' . $prefix . '%]!=""',
				]
			);
		}

		if ( false !== $ow_color ) {
			$fields[ $prefix . '_color' ] = wp_parse_args(
				$ow_color,
				[
					'type'            => 'color',
					'title'           => __( 'Custom color', 'ayecode-connect' ),
					'placeholder'     => '',
					'desc_tip'        => true,
					'group'           => 'wrapper-styles',
					'element_require' => '[%' . $prefix . '%]=="custom-color"',
				]
			);
		}

		if ( false !== $ow_gradient ) {
			$fields[ $prefix . '_gradient' ] = wp_parse_args(
				$ow_gradient,
				[
					'type'            => 'gradient',
					'title'           => __( 'Custom gradient', 'ayecode-connect' ),
					'placeholder'     => '',
					'default'         => '',
					'desc_tip'        => true,
					'group'           => 'wrapper-styles',
					'element_require' => '[%' . $prefix . '%]=="custom-gradient"',
				]
			);

			if ( false !== $ow_on_text ) {
				$fields[ $prefix . '_on_text' ] = [
					'type'            => 'checkbox',
					'title'           => __( 'Background on text', 'ayecode-connect' ),
					'default'         => '',
					'value'           => '1',
					'desc_tip'        => false,
					'desc'            => __( 'This will show the background on the text. To apply to child elements like p or h, give them the class .position-static', 'ayecode-connect' ),
					'ai-desc'         => 'Gradient text: clips ' . $prefix . '_gradient to the letters. Needs ' . $prefix . ' custom-gradient. Not with a background image or video, which make the gradient an overlay and leave the text see-through. Positioned child text needs position-static.',
					'group'           => ! empty( $ow_on_text['group'] ) ? $ow_on_text['group'] : 'wrapper-styles',
					'element_require' => '[%' . $prefix . '%]=="custom-gradient"',
				];
			}
		}

		if ( false !== $ow_image ) {
			$img_group = ! empty( $ow_image['group'] ) ? $ow_image['group'] : 'wrapper-styles';
			$not_image = '( [%' . $prefix . '%]=="" || [%' . $prefix . '%]=="custom-color" || [%' . $prefix . '%]=="custom-gradient" || [%' . $prefix . '%]=="transparent" )';

			$fields[ $prefix . '_image_fixed' ] = [
				'type'            => 'checkbox',
				'title'           => __( 'Fixed background', 'ayecode-connect' ),
				'default'         => '',
				'desc_tip'        => true,
				'group'           => $img_group,
				'element_require' => $not_image,
			];

			$fields[ $prefix . '_image_use_featured' ] = [
				'type'            => 'checkbox',
				'title'           => __( 'Use featured image', 'ayecode-connect' ),
				'default'         => '',
				'desc_tip'        => true,
				'group'           => $img_group,
				'element_require' => $not_image,
			];

			$fields[ $prefix . '_image' ] = wp_parse_args(
				$ow_image,
				[
					'type'        => 'image',
					'title'       => __( 'Custom image', 'ayecode-connect' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
					'focalpoint'  => true,
					'group'       => 'wrapper-styles',
				]
			);

			$fields[ $prefix . '_image_id' ] = wp_parse_args(
				$ow_image,
				[
					'type'        => 'hidden',
					'hidden_type' => 'number',
					'title'       => '',
					'placeholder' => '',
					'default'     => '',
					'group'       => 'wrapper-styles',
				]
			);

			$fields[ $prefix . '_image_xy' ] = wp_parse_args(
				$ow_image,
				[
					'type'        => 'image_xy',
					'title'       => '',
					'placeholder' => '',
					'default'     => '',
					'group'       => 'wrapper-styles',
				]
			);
		}

		// Tag the sub-fields for the editor's component dedupe. build_block_component()
		// emits a named component the first time it is seen and every later block reuses
		// it, so two blocks sharing a name must produce byte-identical config. That is
		// only guaranteed when the caller took every default, so bail out on any
		// overwrite; $prefix and $include_button_colors still vary, so both go in the name.
		$can_dedupe = is_array( $overwrite ) && empty( $field_overwrites );

		if ( $can_dedupe ) {
			$clean = $overwrite;
			unset( $clean['device_type'] );
			$can_dedupe = empty( $clean );
		}

		if ( $can_dedupe ) {
			$component = 'sd_get_background_inputs_' . $prefix . ( $include_button_colors ? '_btn' : '' );

			foreach ( $fields as $field_key => $field ) {
				$fields[ $field_key ]['block_component'] = $component . '_' . $field_key;
			}
		}

		return $fields;
	}
}
