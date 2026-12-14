<?php

namespace AyeCode\SuperDuper\Builder;

use AyeCode\SuperDuper\Fields\CommonFields;
use AyeCode\SuperDuper\Fields\LayoutFields;
use AyeCode\SuperDuper\Fields\SpacingFields;
use AyeCode\SuperDuper\Fields\StyleFields;
use AyeCode\SuperDuper\Fields\TypographyFields;

/**
 * BlockArguments: Fluent builder for Super Duper widget arguments.
 *
 * Provides a chainable API as the modern alternative to passing an
 * 'arguments' array in the WP_Super_Duper constructor options.
 *
 * Usage:
 *
 *   public function set_arguments(): array {
 *       return ( new BlockArguments() )
 *           ->add_field( 'title', [ 'type' => 'text', 'title' => __( 'Title', 'ayecode-connect' ) ] )
 *           ->add_margins()
 *           ->add_padding()
 *           ->add_border_group()
 *           ->add_shadow()
 *           ->add_visibility_conditions()
 *           ->get();
 *   }
 *
 * @version 3.0.4-beta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BlockArguments {

	/**
	 * Accumulated field definitions keyed by argument name.
	 *
	 * @var array<string, array>
	 */
	private array $fields = [];

	/** @var string Last group seen via add_field(), inherited by tab marker fields. */
	private string $current_group = '';

	/** @var int Counter for generating unique tab close marker names. */
	private int $tab_counter = 0;

	// -------------------------------------------------------------------------
	// Core API
	// -------------------------------------------------------------------------

	/**
	 * Add an arbitrary field definition.
	 *
	 * @param string $name   The argument name (array key).
	 * @param array  $config The field configuration array.
	 * @return static
	 */
	public function add_field( string $name, array $config ): self {
		$this->fields[ $name ] = $config;
		if ( ! empty( $config['group'] ) ) {
			$this->current_group = $config['group'];
		}
		return $this;
	}

	/**
	 * Merge an array of field definitions.
	 *
	 * Useful when calling existing sd_get_*() helper functions that return
	 * a single field config, or a group that returns multiple.
	 *
	 * @param array<string, array> $fields Key → config pairs.
	 * @return static
	 */
	public function add_fields( array $fields ): self {
		$this->fields = array_merge( $this->fields, $fields );
		return $this;
	}

	/**
	 * Return the compiled arguments array.
	 *
	 * @return array<string, array>
	 */
	public function get(): array {
		return $this->fields;
	}

	// -------------------------------------------------------------------------
	// Field-level tab helpers
	// -------------------------------------------------------------------------

	/**
	 * Open a tab container and its first tab pane within the current group.
	 *
	 * Call this before adding the first field that belongs to the first tab.
	 * The group is inherited automatically from the last add_field() call.
	 *
	 * @param string $key   Unique tab key (used as the tab identifier in JS).
	 * @param string $title Visible tab label.
	 * @param string $class Additional CSS classes for the tab button.
	 * @return static
	 */
	public function open_tabs( string $key, string $title, string $class = '' ): self {
		$marker                  = '__tab_open_' . $key;
		$this->fields[ $marker ] = [
			'type'  => '_tab_marker',
			'name'  => $marker,
			'group' => $this->current_group,
			'tab'   => [
				'tabs_open' => 1,
				'open'      => 1,
				'key'       => $key,
				'title'     => $title,
				'class'     => $class,
			],
		];
		return $this;
	}

	/**
	 * Open a subsequent tab pane within the already-open tab container.
	 *
	 * @param string $key   Unique tab key.
	 * @param string $title Visible tab label.
	 * @param string $class Additional CSS classes for the tab button.
	 * @return static
	 */
	public function open_tab( string $key, string $title, string $class = '' ): self {
		$marker                  = '__tab_' . $key;
		$this->fields[ $marker ] = [
			'type'  => '_tab_marker',
			'name'  => $marker,
			'group' => $this->current_group,
			'tab'   => [
				'open'  => 1,
				'key'   => $key,
				'title' => $title,
				'class' => $class,
			],
		];
		return $this;
	}

	/**
	 * Close the current tab pane.
	 *
	 * @return static
	 */
	public function close_tab(): self {
		$marker                  = '__tab_close_' . ( ++$this->tab_counter );
		$this->fields[ $marker ] = [
			'type'  => '_tab_marker',
			'name'  => $marker,
			'group' => $this->current_group,
			'tab'   => [ 'close' => 1 ],
		];
		return $this;
	}

	/**
	 * Close the current tab pane and the entire tab container.
	 *
	 * @return static
	 */
	public function close_tabs(): self {
		$marker                  = '__tabs_close_' . ( ++$this->tab_counter );
		$this->fields[ $marker ] = [
			'type'  => '_tab_marker',
			'name'  => $marker,
			'group' => $this->current_group,
			'tab'   => [
				'close'      => 1,
				'tabs_close' => 1,
			],
		];
		return $this;
	}

	// -------------------------------------------------------------------------
	// Design control groups
	// -------------------------------------------------------------------------

	/**
	 * Add margin fields (mt, mr, mb, ml).
	 *
	 * @param string $prefix           Optional prefix applied to all field keys (e.g. 'link_' → link_mt, link_mr, …).
	 * @param array  $overwrite        Per-field overwrite config merged into every margin input.
	 * @param bool   $include_negatives Whether to include negative margin options.
	 * @return static
	 */
	public function add_margins( string $prefix = '', array $overwrite = [], bool $include_negatives = true ): self {
		$fields = SpacingFields::margin_group( $overwrite, $include_negatives );
		if ( $prefix !== '' ) {
			$fields = array_combine(
				array_map( fn( $k ) => $prefix . $k, array_keys( $fields ) ),
				array_values( $fields )
			);
		}
		return $this->add_fields( $fields );
	}

	/**
	 * Add responsive margin fields (mobile, tablet, desktop breakpoints).
	 *
	 * Adds mt/mr/mb/ml for each breakpoint:
	 *   - base (mobile): mt, mr, mb, ml
	 *   - tablet (_md):  mt_md, mr_md, mb_md, ml_md
	 *   - desktop (_lg): mt_lg, mr_lg, mb_lg, ml_lg
	 *
	 * @param string $prefix           Optional prefix applied to all field keys (e.g. 'link_' → link_mt, link_mt_md, …).
	 * @param array  $overwrite        Global overwrite applied to every margin field.
	 * @param bool   $include_negatives Whether to include negative margin options.
	 * @param array  $per_field        Per-field overwrite map keyed by unprefixed field key (e.g. 'mb_lg', 'mt').
	 *                                 Merged on top of $overwrite for that specific field.
	 *                                 Example: [ 'mb_lg' => [ 'default' => '3' ] ]
	 * @return static
	 */
	public function add_responsive_margins( string $prefix = '', array $overwrite = [], bool $include_negatives = true, array $per_field = [ 'mb_lg' => [ 'default' => '3' ] ] ): self {
		$side_map = [
			'mt' => 'top',
			'mr' => 'right',
			'mb' => 'bottom',
			'ml' => 'left',
		];

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key ] = SpacingFields::margin( $side, array_merge( $overwrite, [ 'device_type' => 'Mobile' ], $per_field[ $key ] ?? [] ), $include_negatives );
		}

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key . '_md' ] = SpacingFields::margin( $side, array_merge( $overwrite, [ 'device_type' => 'Tablet' ], $per_field[ $key . '_md' ] ?? [] ), $include_negatives );
		}

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key . '_lg' ] = SpacingFields::margin( $side, array_merge( $overwrite, [ 'device_type' => 'Desktop' ], $per_field[ $key . '_lg' ] ?? [] ), $include_negatives );
		}

		return $this;
	}

	/**
	 * Add padding fields (pt, pr, pb, pl).
	 *
	 * @param string $prefix   Optional prefix applied to all field keys (e.g. 'link_' → link_pt, link_pr, …).
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_padding( string $prefix = '', array $overwrite = [] ): self {
		$fields = SpacingFields::padding_group( $overwrite );
		if ( $prefix !== '' ) {
			$fields = array_combine(
				array_map( fn( $k ) => $prefix . $k, array_keys( $fields ) ),
				array_values( $fields )
			);
		}
		return $this->add_fields( $fields );
	}

	/**
	 * Add responsive padding fields (mobile, tablet, desktop breakpoints).
	 *
	 * @param string $prefix   Optional prefix applied to all field keys (e.g. 'link_' → link_pt, link_pt_md, …).
	 * @param array  $overwrite Global overwrite applied to every padding field.
	 * @param array  $per_field Per-field overwrite map keyed by unprefixed field key (e.g. 'pb_lg', 'pt').
	 *                          Merged on top of $overwrite for that specific field.
	 * @return static
	 */
	public function add_responsive_paddings( string $prefix = '', array $overwrite = [], array $per_field = [] ): self {
		$side_map = [
			'pt' => 'top',
			'pr' => 'right',
			'pb' => 'bottom',
			'pl' => 'left',
		];

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key ] = SpacingFields::padding( $side, array_merge( $overwrite, [ 'device_type' => 'Mobile' ], $per_field[ $key ] ?? [] ) );
		}

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key . '_md' ] = SpacingFields::padding( $side, array_merge( $overwrite, [ 'device_type' => 'Tablet' ], $per_field[ $key . '_md' ] ?? [] ) );
		}

		foreach ( $side_map as $key => $side ) {
			$this->fields[ $prefix . $key . '_lg' ] = SpacingFields::padding( $side, array_merge( $overwrite, [ 'device_type' => 'Desktop' ], $per_field[ $key . '_lg' ] ?? [] ) );
		}

		return $this;
	}

	/**
	 * Add border fields (border, border_type, border_width, border_opacity, rounded, rounded_size).
	 *
	 * @param string $prefix   Optional prefix to apply to field keys (e.g. 'card_').
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_border_group( string $prefix = '', array $overwrite = [] ): self {
		return $this->add_fields( StyleFields::border_group( $prefix, $overwrite ) );
	}

	/**
	 * Add shadow field.
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_shadow_group( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'shadow' ] = StyleFields::shadow( $overwrite );
		return $this;
	}

	/**
	 * Add background fields (bg color, gradient, image).
	 *
	 * @param string $prefix          Optional prefix for all field keys (e.g. 'card_' → card_bg, card_bg_color, …).
	 * @param array  $overwrite        Global overwrite applied to every background field.
	 * @param bool   $include_image   Whether to include the image picker fields. Default true.
	 * @param array  $field_overwrites Per-field overwrite map merged on top of $overwrite.
	 *                                 Valid keys: 'color', 'gradient', 'image'.
	 *                                 Pass false as a key value to omit that sub-field.
	 *                                 Example: [ 'color' => [ 'default' => '#ff0000' ] ]
	 * @return static
	 */
	public function add_background_group( string $prefix = '', array $overwrite = [], bool $include_image = true, array $field_overwrites = [] ): self {
		if ( ! $include_image ) {
			$field_overwrites['image'] = false;
		}
		return $this->add_fields( StyleFields::background_group( $prefix . 'bg', $overwrite, $field_overwrites ) );
	}

	/**
	 * Add display field for mobile only (d-none, d-flex, d-grid, etc.).
	 *
	 * Use add_responsive_display_group() to add mobile + tablet + desktop variants.
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_display_group( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'display' ] = StyleFields::display( array_merge( $overwrite, [ 'device_type' => 'Mobile' ] ) );
		return $this;
	}

	/**
	 * Add responsive display fields (mobile, tablet, desktop breakpoints).
	 *
	 * Adds {prefix}display / {prefix}display_md / {prefix}display_lg.
	 *
	 * @param string $prefix   Optional prefix for all field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_responsive_display_group( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'display' ]    = StyleFields::display( array_merge( $overwrite, [ 'device_type' => 'Mobile' ] ) );
		$this->fields[ $prefix . 'display_md' ] = StyleFields::display( array_merge( $overwrite, [ 'device_type' => 'Tablet' ] ) );
		$this->fields[ $prefix . 'display_lg' ] = StyleFields::display( array_merge( $overwrite, [ 'device_type' => 'Desktop' ] ) );
		return $this;
	}

	/**
	 * Add typography fields: font size, font weight, font case, italic, line height, text justify, text alignment, text color.
	 *
	 * @param string $prefix          Optional prefix for all field keys (e.g. 'heading_' → heading_font_size, …).
	 * @param array  $overwrite        Global overwrite applied to every field in the group.
	 * @param array  $field_overwrites Per-field overwrite map merged on top of $overwrite for individual sub-fields.
	 *                                 Valid keys: 'color', 'font_size', 'font_weight', 'font_case', 'font_italic',
	 *                                 'line_height', 'text_justify', 'text_align'.
	 *                                 Pass false as a value to omit that sub-field entirely.
	 *                                 Example: [ 'font_size' => false, 'color' => [ 'default' => 'primary' ] ]
	 * @return static
	 */
	public function add_typography_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self {
		$fo = $field_overwrites;

		if ( ( $fo['color'] ?? null ) !== false ) {
			$this->add_fields(
				TypographyFields::text_color_group(
					$prefix . 'text_color',
					array_merge( $overwrite, is_array( $fo['color'] ?? null ) ? $fo['color'] : [] )
				)
			);
		}

		if ( ( $fo['font_size'] ?? null ) !== false ) {
			$this->add_fields(
				TypographyFields::font_size_group(
					$prefix . 'font_size',
					array_merge( $overwrite, is_array( $fo['font_size'] ?? null ) ? $fo['font_size'] : [] )
				)
			);
		}

		if ( ( $fo['font_weight'] ?? null ) !== false ) {
			$this->add_field(
				$prefix . 'font_weight',
				TypographyFields::font_weight( array_merge( $overwrite, is_array( $fo['font_weight'] ?? null ) ? $fo['font_weight'] : [] ) )
			);
		}

		if ( ( $fo['font_case'] ?? null ) !== false ) {
			$this->add_field(
				$prefix . 'font_case',
				TypographyFields::font_case( array_merge( $overwrite, is_array( $fo['font_case'] ?? null ) ? $fo['font_case'] : [] ) )
			);
		}

		//      if ( ( $fo['font_italic'] ?? null ) !== false ) {
		//          $this->add_field( $prefix . 'font_italic',
		//              TypographyFields::font_italic( array_merge( $overwrite, is_array( $fo['font_italic'] ?? null ) ? $fo['font_italic'] : [] ) ) );
		//      }

		if ( ( $fo['line_height'] ?? null ) !== false ) {
			$this->add_field(
				$prefix . 'font_line_height',
				TypographyFields::line_height( array_merge( $overwrite, is_array( $fo['line_height'] ?? null ) ? $fo['line_height'] : [] ) )
			);
		}

		$has_justify = ( $fo['text_justify'] ?? null ) !== false;
		$has_align   = ( $fo['text_align'] ?? null ) !== false;

		if ( $has_justify ) {
			$this->add_field(
				$prefix . 'text_justify',
				TypographyFields::text_justify( array_merge( $overwrite, is_array( $fo['text_justify'] ?? null ) ? $fo['text_justify'] : [] ) )
			);
		}

		if ( $has_align ) {
			$this->add_fields(
				TypographyFields::text_align_group(
					$prefix . 'text_align',
					array_merge(
						$overwrite,
						is_array( $fo['text_align'] ?? null ) ? $fo['text_align'] : [],
						$has_justify ? [ 'element_require' => '[%' . $prefix . 'text_justify%]==""' ] : [] // only wire when text_justify is present
					)
				)
			);
		}

		return $this;
	}

	/**
	 * Add the position class field (static, relative, absolute, fixed, sticky).
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_position( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'position' ] = LayoutFields::position( $overwrite );
		return $this;
	}

	/**
	 * Add layout/container fields (container width and position class).
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_layout_group( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'container' ] = LayoutFields::container( $overwrite );
		$this->fields[ $prefix . 'position' ]  = LayoutFields::position( $overwrite );
		return $this;
	}

	/**
	 * Add text color group fields.
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_colors_group( string $prefix = '', array $overwrite = [] ): self {
		return $this->add_fields( TypographyFields::text_color_group( $prefix . 'text_color', $overwrite ) );
	}

	/**
	 * Add sticky-offset fields (top and bottom offsets, shown when position is sticky),
	 * each with a mobile, tablet (_md) and desktop (_lg) value.
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_sticky_offset_group( string $prefix = '', array $overwrite = [] ): self {
		$devices = [
			''    => 'Mobile',
			'_md' => 'Tablet',
			'_lg' => 'Desktop',
		];

		foreach ( $devices as $suffix => $device ) {
			$device_overwrite = array_merge( $overwrite, [ 'device_type' => $device ] );

			$this->fields[ $prefix . 'sticky_offset_top' . $suffix ]    = LayoutFields::sticky_offset( 'top', $device_overwrite );
			$this->fields[ $prefix . 'sticky_offset_bottom' . $suffix ] = LayoutFields::sticky_offset( 'bottom', $device_overwrite );
		}

		return $this;
	}

	/**
	 * Add the collapse fields (collapsed until toggled, or read more), in the Collapse group.
	 * The block applies the collapse to its own output.
	 *
	 * @param string $prefix          Optional prefix for field keys.
	 * @param array  $overwrite       Overwrite applied to every field.
	 * @param array  $field_overwrites Per-field overwrite keyed by field name without the prefix; false omits a field.
	 * @return static
	 */
	public function add_collapse_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self {
		return $this->add_fields( LayoutFields::collapse_group( $prefix, $overwrite, $field_overwrites ) );
	}

	/**
	 * Add the entrance animation fields (animation and delay), in the Animations group.
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_entrance_animation_group( string $prefix = '', array $overwrite = [] ): self {
		$delay_overwrite = $prefix ? array_merge( [ 'element_require' => '[%' . $prefix . 'entrance_animation%]!=""' ], $overwrite ) : $overwrite;

		$this->fields[ $prefix . 'entrance_animation' ] = StyleFields::entrance_animation( $overwrite );
		$this->fields[ $prefix . 'entrance_delay' ]     = StyleFields::entrance_delay( $delay_overwrite );
		return $this;
	}

	/**
	 * Add the icon hover animation field, in the Animations group.
	 *
	 * Without a prefix the class builders put the chosen class on whatever element takes
	 * the block's classes. With a prefix the block adds the saved value to the element that
	 * should react to the hover. Either way the icon needs the animate-target class, which
	 * sd_get_icon_args() adds for an icon printed through aui()->icon_text().
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Field config overrides.
	 * @return static
	 */
	public function add_hover_icon_animation( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'hover_icon_animation' ] = StyleFields::hover_icon_animation( $overwrite );
		return $this;
	}

	/**
	 * Add the image hover effect field (darken, zoom and icon, alone or combined).
	 *
	 * Adds {prefix}hover_effect. sd_get_image_hover_effect() reads the saved value back
	 * as the effects to output.
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Field config overrides.
	 * @return static
	 */
	public function add_image_hover_effect( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'hover_effect' ] = StyleFields::image_hover_effect( $overwrite );
		return $this;
	}

	/**
	 * Add a hidden field that stores a value in block attributes with no UI control.
	 *
	 * @param string $name     The argument name (array key).
	 * @param array  $overwrite Field config overrides merged on top of the hidden defaults.
	 * @return static
	 */
	public function add_hidden_field( string $name, array $overwrite = [] ): self {
		$this->fields[ $name ] = CommonFields::hidden( $overwrite );
		return $this;
	}

	/**
	 * Add the style ID hidden field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return static
	 */
	public function add_style_id( array $overwrite = [] ): self {
		$this->fields['styleid'] = CommonFields::style_id( $overwrite );
		return $this;
	}

	/**
	 * Add the icon class text input (with icon picker).
	 *
	 * @param array $overwrite Field config overrides.
	 * @return static
	 */
	public function add_icon_class( array $overwrite = [] ): self {
		$this->fields['icon_class'] = CommonFields::icon_class( $overwrite );
		return $this;
	}

	/**
	 * Add the icon position select field.
	 *
	 * @param array $overwrite Field config overrides.
	 * @return static
	 */
	public function add_icon_position( array $overwrite = [] ): self {
		$this->fields['icon_position'] = CommonFields::icon_position( $overwrite );
		return $this;
	}

	/**
	 * Add the icon settings: icon, position, size, gap and color.
	 *
	 * Adds {prefix}icon_class, {prefix}icon_position, {prefix}icon_size,
	 * {prefix}icon_gap and {prefix}icon_color. sd_get_icon_args() turns the
	 * saved values into the arguments aui()->icon_text() prints an icon from.
	 *
	 * @param string $prefix           Optional prefix for all field keys (e.g. 'btn_' → btn_icon_class, …).
	 * @param array  $overwrite        Global overwrite applied to every field in the group.
	 * @param array  $field_overwrites Per-field overwrite map merged on top of $overwrite.
	 *                                 Valid keys: 'icon', 'position', 'size', 'gap', 'color'.
	 *                                 Pass false as a value to omit that sub-field entirely.
	 * @return static
	 */
	public function add_icon_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self {
		$fields = [
			'icon'     => [ 'icon_class', 'icon_class' ],
			'position' => [ 'icon_position', 'icon_position' ],
			'size'     => [ 'icon_size', 'icon_size' ],
			'gap'      => [ 'icon_gap', 'icon_gap' ],
			'color'    => [ 'icon_color', 'icon_color' ],
		];

		// The settings beside the icon only show once an icon is chosen.
		$require = '[%' . $prefix . 'icon_class%]!=""';

		foreach ( $fields as $name => $field ) {
			if ( array_key_exists( $name, $field_overwrites ) && false === $field_overwrites[ $name ] ) {
				continue;
			}

			$config = array_merge( $overwrite, (array) ( $field_overwrites[ $name ] ?? [] ) );

			if ( 'icon' !== $name && ! isset( $config['element_require'] ) ) {
				$config['element_require'] = $require;
			}

			$definition = CommonFields::{$field[1]}( $config );

			// An empty require is how a block says the setting does not depend on the icon field.
			if ( isset( $definition['element_require'] ) && '' === $definition['element_require'] ) {
				unset( $definition['element_require'] );
			}

			$this->fields[ $prefix . $field[0] ] = $definition;
		}

		return $this;
	}

	/**
	 * Add the block visibility conditions field.
	 *
	 * @param string $prefix   Optional prefix for the field key.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_visibility_conditions( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'visibility_conditions' ] = CommonFields::visibility_conditions( $overwrite );
		return $this;
	}

	/**
	 * Add the Advanced group: CSS class and custom metadata name.
	 *
	 * Use this as the standard "Advanced" tab fields for any block that
	 * needs to expose a CSS class override and a custom metadata label
	 * without the anchor ID field.
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_advanced_group( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'css_class' ]     = CommonFields::css_class( $overwrite );
		$this->fields[ $prefix . 'metadata_name' ] = CommonFields::metadata_name( $overwrite );
		$this->fields[ $prefix . 'custom_css' ]    = CommonFields::custom_css( $overwrite );
		return $this;
	}

	/**
	 * Add CSS class, anchor ID and custom name fields (common utility fields).
	 *
	 * @param string $prefix   Optional prefix for field keys.
	 * @param array  $overwrite Per-field overwrite config.
	 * @return static
	 */
	public function add_class_and_anchor( string $prefix = '', array $overwrite = [] ): self {
		$this->fields[ $prefix . 'css_class' ]     = CommonFields::css_class( $overwrite );
		$this->fields[ $prefix . 'anchor' ]        = CommonFields::anchor( $overwrite );
		$this->fields[ $prefix . 'metadata_name' ] = CommonFields::metadata_name( $overwrite );
		return $this;
	}
}
