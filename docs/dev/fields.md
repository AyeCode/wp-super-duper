# Fields Reference

All field classes live under `AyeCode\SuperDuper\Fields\`.
The options helper lives under `AyeCode\SuperDuper\Helpers\`.

All methods are static factory methods that return field definition arrays.

**Taxonomy rules:**

| Kind | Returns | Method suffix | First param |
|---|---|---|---|
| **Field** | one field definition `array` | none | `$overwrite = []` |
| **Group** | `array<string,array>` keyed field definitions | `_group` | `$prefix = ''`, then `$overwrite = []` |
| **Options helper** | option arrays for `select`/`color` `options` key | — | lives in `src/Helpers/` |
| **Utility** | string or other non-field output | — | lives in `src/Utils.php` |

---

## SpacingFields

### Single-field methods

| Method | Field key | Notes |
|---|---|---|
| `margin( string $side, array $overwrite = [], bool $include_negatives = true )` | `mt` / `mr` / `mb` / `ml` | `$side`: `'top'` `'right'` `'bottom'` `'left'` |
| `padding( string $side, array $overwrite = [] )` | `pt` / `pr` / `pb` / `pl` | `$side`: `'top'` `'right'` `'bottom'` `'left'` |

### Group methods

| Method | Returns | Notes |
|---|---|---|
| `margin_group( array $overwrite = [], bool $include_negatives = true )` | `['mt'=>..., 'mr'=>..., 'mb'=>..., 'ml'=>...]` | |
| `padding_group( array $overwrite = [] )` | `['pt'=>..., 'pr'=>..., 'pb'=>..., 'pl'=>...]` | |

---

## StyleFields

### Border — single-field methods

Each dependent field's `element_require` defaults to `([%border%]&&[%border%]!="0")`.
When using `border_group()` with a prefix, the condition is updated automatically.

| Method | Description |
|---|---|
| `border_show( array $overwrite = [] )` | Border color select |
| `border_style( array $overwrite = [] )` | Border show/sides select (full, top, bottom, …) |
| `border_width( array $overwrite = [] )` | Border width select |
| `border_opacity( array $overwrite = [] )` | Border opacity select |
| `border_radius( array $overwrite = [] )` | Border radius type select |
| `border_radius_size( array $overwrite = [] )` | Border radius size select (0-7, circle, pill). Pass `'device_type' => 'Tablet'` or `'Desktop'` for the md / lg variants |

### Other single-field methods

| Method | Description |
|---|---|
| `shadow( array $overwrite = [] )` | Box shadow select |
| `display( array $overwrite = [] )` | Display select — pass `'device_type'` for responsive variants |
| `background( array $overwrite = [] )` | Single background color select |
| `opacity( array $overwrite = [] )` | Opacity select |
| `hover_animation( array $overwrite = [] )` | Hover animation multi-select |
| `entrance_animation( array $overwrite = [] )` | Entrance animation select (fade, fade up/down/start/end, zoom in) |
| `entrance_delay( array $overwrite = [] )` | Entrance delay select, shown once an animation is chosen |
| `hover_icon_animation( array $overwrite = [] )` | Hover icon animation select |
| `zindex( array $overwrite = [] )` | Z-index select |
| `overflow( array $overwrite = [] )` | Overflow select |
| `scrollbars( array $overwrite = [] )` | Scrollbar style select |
| `color_mode( array $overwrite = [] )` | Bootstrap color mode select (Inherit, Light, Dark). Outputs a `data-bs-theme` attribute, not a class, so the block passes it through its blockProps itself |

### Group methods

| Method | Returns | Notes |
|---|---|---|
| `border_group( string $prefix = '', array $overwrite = [] )` | `['border'=>..., 'border_type'=>..., 'border_width'=>..., 'border_opacity'=>..., 'rounded'=>..., 'rounded_size'=>..., 'rounded_size_md'=>..., 'rounded_size_lg'=>...]` | Prefix is prepended to all keys; the border style fields' `element_require` references the prefixed border key. The radius fields always show. `rounded_size_md` / `rounded_size_lg` (Tablet / Desktop) are only added without a prefix, as a prefixed group is mapped by its block |
| `background_group( string $prefix = 'bg', array $overwrite = [], array $field_overwrites = [], bool $include_button_colors = false )` | Color select + custom color picker + gradient + image fields | `$overwrite` applies to all fields; `$field_overwrites` keys: `'opacity'`, `'blur'`, `'color'`, `'gradient'`, `'image'`. Pass `false` as a key value to omit that sub-field |

---

## TypographyFields

### Single-field methods

| Method | Description |
|---|---|
| `font_size( array $overwrite = [] )` | Font size select (no custom-size option) |
| `font_size_custom( array $overwrite = [] )` | Custom font size number input — wire `element_require` via `$overwrite` |
| `font_weight( array $overwrite = [] )` | Font weight / appearance select |
| `font_case( array $overwrite = [] )` | Letter case (text-transform) select |
| `font_italic( array $overwrite = [] )` | Font italic select |
| `line_height( array $overwrite = [] )` | Line height number input |
| `text_justify( array $overwrite = [] )` | Text justify checkbox |
| `text_align( array $overwrite = [] )` | Text align select — pass `'device_type'` for responsive variants |
| `text_color( array $overwrite = [] )` | Text color select (no custom option) |
| `text_color_custom( array $overwrite = [] )` | Custom color picker — wire `element_require` via `$overwrite` |

### Group methods

| Method | Returns | Notes |
|---|---|---|
| `font_size_group( string $prefix = 'font_size', array $overwrite = [], $overwrite_custom = [] )` | `[$prefix => ..., $prefix.'_custom' => ...]` | Main select includes "Custom size" option; custom field has auto-wired `element_require`. Pass `false` for `$overwrite_custom` to omit the custom field |
| `text_align_group( string $prefix = 'text_align', array $overwrite = [] )` | `[$prefix => ..., $prefix.'_md' => ..., $prefix.'_lg' => ...]` | Mobile / Tablet / Desktop responsive fields |
| `text_color_group( string $prefix = 'text_color', array $overwrite = [], $overwrite_custom = [] )` | `[$prefix => ..., $prefix.'_custom' => ...]` | Main select includes "Custom color" option; picker has auto-wired `element_require`. Pass `false` for `$overwrite_custom` to omit the custom field |

---

## LayoutFields

### Single-field methods

| Method | Description |
|---|---|
| `container( array $overwrite = [] )` | Container width / type select |
| `position( array $overwrite = [] )` | Position class select (static, relative, absolute, fixed, sticky) |
| `sticky_offset( string $side, array $overwrite = [] )` | Sticky offset number, `$side`: `'top'` or `'bottom'`. Pass `'device_type' => 'Tablet'` or `'Desktop'` in `$overwrite` for the `_md` and `_lg` variants |
| `col( array $overwrite = [] )` | Bootstrap column width select |
| `row_cols( array $overwrite = [] )` | Row columns select |
| `absolute_position( array $overwrite = [] )` | Absolute position select |
| `width( array $overwrite = [] )` | Width select — pass `'device_type'` for responsive variants |
| `height( array $overwrite = [] )` | Height select — pass `'device_type'` for responsive variants |
| `max_height( array $overwrite = [] )` | Max-height text input |

---

## CommonFields

### Single-field methods

| Method | Description |
|---|---|
| `css_class( array $overwrite = [] )` | Additional CSS class(es) text input |
| `anchor( array $overwrite = [] )` | HTML anchor ID text input |
| `metadata_name( array $overwrite = [] )` | Custom block name text input |
| `visibility_conditions( array $overwrite = [] )` | Block visibility conditions UI field |
| `hidden( array $overwrite = [] )` | Generic hidden input — no UI rendered, value stored in attributes |
| `style_id( array $overwrite = [] )` | Hidden field for block style identifier (key: `styleid`, group: `advanced`) |
| `icon_class( array $overwrite = [] )` | Icon class text input with icon picker (key: `icon_class`, group: `icon`) |
| `icon_position( array $overwrite = [] )` | Icon position select — Start / End / Remove (key: `icon_position`, group: `icon`) |
| `new_window( array $overwrite = [] )` | Open in new window checkbox |
| `nofollow( array $overwrite = [] )` | Add nofollow checkbox |
| `attributes( array $overwrite = [] )` | Custom HTML attributes text input |
| `title_tag( array $overwrite = [] )` | Title HTML tag select (h1–h6) |
| `html_tag( array $overwrite = [] )` | HTML wrapper element select |

### Group methods

| Method | Returns |
|---|---|
| `title_group()` | Full title configuration set: tag, size, alignment, color, border, margins, padding |

---

## CarouselFields

The standard settings for a block whose slides go on the AyeCode UI carousel, so every carousel reads and behaves the same. Keys are `{prefix}carousel_*`.

| Method | Returns |
|---|---|
| `group( string $prefix = '', array $overwrite = [] )` | Arrows (none, edges, edges on hover, beside the title, below the slides around the dots) with an arrow offset for the edge placements (`arrow_offset`, the margin steps 0 to 12 or -1 to -12 to push them outside the carousel, 2 when empty) and an arrow style (`arrow_style`: default, solid circle, see-through circle or arrow only), dots, autoplay (off, slide every N seconds, scroll left, scroll right, the scroll labels following the site's text direction) with the seconds or the 0.1 to 10 pixels per frame scroll speed gated behind it, loop, move by (one slide, a full page), slide speed, peek with its width as a percent of the carousel (50 when empty) and a peek on both sides switch, fade the edges (`edge_fade`, a mask on the viewport, on any carousel), gap between slides (`gap`: a gutter step 0 to 5, default 3, also the gap inside stacked columns), items per column (`stack`: 1, 2 or 3, see `stack()`), and slides per view as a device trio (`per_view`, `per_view_md`, `per_view_lg` behind the editor's device switcher, auto by default). Scrolling is a marquee, so it hides arrows, dots, loop, move by and slide speed, and `args()` forces them off, looping on, with a negative `auto_scroll` for scroll right. The peek width and both sides fields only show while peek is on. `$overwrite` is merged into every field: pass `group` to put them in your own group and `element_require` to gate them on a carousel toggle (it is wrapped in brackets and joined to each field's own requirement with `&&`). |
| `args( array $instance, string $prefix = '', $per_view = 1 )` | The matching `aui()->carousel()` args. `$per_view` is your desktop column count (or a breakpoint array); on auto, phones get one slide, tablets (md, 768px up) up to two and desktops (lg, 992px up) the count, and each device field overrides its tier. Add `slides`, `aria_label` and `id` and print. Arrows "beside the title" come back as `'arrows' => 'external'`: print `Carousel::arrows( $id )` into your title row with `set_title_actions()`. |
| `stack( array $slides, array $instance, string $prefix = '' )` | Pass your slides through this before `args()` gets them. When items per column is 2 or 3 it groups them into flex columns with the gap setting as the vertical gap, so a slide shows a wall of items; otherwise the slides come back untouched. Give each item a `col` class and the column shares its height between them. |

```php
->add_field( 'with_carousel', [ 'type' => 'checkbox', 'title' => __( 'Carousel', 'my-domain' ), 'value' => '1', 'default' => '', 'group' => 'carousel' ] )
->add_fields( CarouselFields::group( '', [ 'element_require' => '[%with_carousel%:checked]' ] ) )

// output()
$args           = CarouselFields::args( $instance, '', $columns );
$args['id']     = 'my-carousel-' . $this->get_instance_hash();
$args['slides'] = CarouselFields::stack( $slides, $instance );
if ( 'external' === $args['arrows'] ) {
	$this->set_title_actions( \AyeCode\UI\Components\Carousel::arrows( $args['id'] ) );
}
echo aui()->carousel( $args );
```

---

## FlexFields

### Single-field methods

All accept `'device_type'` in `$overwrite` (`'Mobile'` / `'Tablet'` / `'Desktop'`) for responsive variants.

| Method | Description |
|---|---|
| `align_items( array $overwrite = [] )` | Align items select |
| `justify_content( array $overwrite = [] )` | Justify content select |
| `align_self( array $overwrite = [] )` | Align self select |
| `order( array $overwrite = [] )` | Flex order select |
| `flex_wrap( array $overwrite = [] )` | Flex wrap select |
| `float( array $overwrite = [] )` | Float select |

### Group methods (mobile / tablet / desktop)

| Method                                                                                    | Returns  | Keys                                        |
|-------------------------------------------------------------------------------------------|----------|---------------------------------------------|
| `align_items_group( string $prefix = 'flex_align_items', array $overwrite = [] )`         | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |
| `justify_content_group( string $prefix = 'flex_justify_content', array $overwrite = [] )` | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |
| `align_self_group( string $prefix = 'flex_align_self', array $overwrite = [] )`           | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |
| `order_group( string $prefix = 'flex_order', array $overwrite = [] )`                     | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |
| `flex_wrap_group( string $prefix = 'flex_wrap', array $overwrite = [] )`                  | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |
| `float_group( string $prefix = 'float', array $overwrite = [] )`                          | 3 fields | `$prefix`, `$prefix.'_md'`, `$prefix.'_lg'` |

---

## ShapeFields

| Method | Returns |
|---|---|
| `divider_group( string $prefix = 'sd', array $overwrite = [], $overwrite_color = [], $overwrite_width = [], $overwrite_image = [] )` | All shape-divider field definitions keyed by argument name |

---

## Helpers: ColorOptions

`AyeCode\SuperDuper\Helpers\ColorOptions` — returns option arrays for use as a field's `options` key.
Not a field factory; do not call from `add_field()` directly.

| Method | Returns | Notes |
|---|---|---|
| `aui( array $types = [], bool $flatten = false )` | AUI color options | `$types`: `'core'`, `'subtle'`, `'emphasis'`, `'outline'`, `'outline_btn_text'`. Defaults to `['core']`. |
| `branding()` | Social / branding color options | Facebook, Twitter, Instagram, etc. |

Filters: `sd_get_aui_colors` (grouped), `sd_get_aui_colors_flat` (flat).

---

## Utilities: Utils::element_require()

`AyeCode\SuperDuper\Utils::element_require( array $args, string $key, string $type ): string`

Builds a parenthesised OR `element_require` expression over every shape in `$args` that supports `$key`.
Used internally by `ShapeFields::divider_group()`.

```php
$er = Utils::element_require( $requires_map, 'flip', 'sd' );
// → '([%sd%]=="mountains" || [%sd%]=="tilt" || ...)'
```

---

## Deprecated: ColorFields (shim)

`AyeCode\SuperDuper\Fields\ColorFields` — kept only for external backward compatibility.
All methods delegate to `ColorOptions`. Do not use in new code.

| Old method | New equivalent |
|---|---|
| `aui_colors( $include_branding, $include_outlines, ... )` | `ColorOptions::aui( $types, true )` |
| `get_aui_colors( $types, $flatten )` | `ColorOptions::aui( $types, $flatten )` |
| `branding_colors()` | `ColorOptions::branding()` |

---

## Global function wrappers (`includes/functions-deprecated.php`)

All `sd_get_*` global functions are deprecated since 3.1.0. They keep the same external names for backward compatibility but now delegate to the new static methods.

| Global function                                                | New equivalent                                                                  |
|----------------------------------------------------------------|---------------------------------------------------------------------------------|
| `sd_get_margin_input( $type, $overwrite, $include_negatives )` | `SpacingFields::margin( $side, $overwrite, $include_negatives )`                |
| `sd_get_padding_input( $type, $overwrite )`                    | `SpacingFields::padding( $side, $overwrite )`                                   |
| `sd_get_border_input( $type, $overwrite )`                     | `StyleFields::border_show/style/width/opacity/radius/radius_size( $overwrite )` |
| `sd_get_shadow_input( $type, $overwrite )`                     | `StyleFields::shadow( $overwrite )`                                             |
| `sd_get_background_input( $type, $overwrite )`                 | `StyleFields::background( $overwrite )`                                         |
| `sd_get_background_inputs( $type, $overwrite, ... )`           | `StyleFields::background_group( $prefix, $overwrite, ... )`                     |
| `sd_get_opacity_input( $type, $overwrite )`                    | `StyleFields::opacity( $overwrite )`                                            |
| `sd_get_display_input( $type, $overwrite )`                    | `StyleFields::display( $overwrite )`                                            |
| `sd_get_shape_divider_inputs( $type, ... )`                    | `ShapeFields::divider_group( $prefix, ... )`                                    |
| `sd_get_element_require_string( $args, $key, $type )`          | `Utils::element_require( $args, $key, $type )`                                  |
| `sd_get_text_color_input( $type, $overwrite )`                 | `TypographyFields::text_color( $overwrite )`                                    |
| `sd_get_text_color_input_group( $type, $overwrite, $overwrite_custom )` | `TypographyFields::text_color_group( $prefix, $overwrite, $overwrite_custom )` |
| `sd_get_custom_color_input( $type, $overwrite, $parent_type )` | `TypographyFields::text_color_custom( $overwrite )`                             |
| `sd_get_font_size_input( $type, $overwrite )`                  | `TypographyFields::font_size( $overwrite )`                                     |
| `sd_get_font_size_input_group( $type, $overwrite, $overwrite_custom )` | `TypographyFields::font_size_group( $prefix, $overwrite, $overwrite_custom )` |
| `sd_get_font_custom_size_input( $type, $overwrite, $parent )`  | `TypographyFields::font_size_custom( $overwrite )`                              |
| `sd_get_font_weight_input( $type, $overwrite )`                | `TypographyFields::font_weight( $overwrite )`                                   |
| `sd_get_font_case_input( $type, $overwrite )`                  | `TypographyFields::font_case( $overwrite )`                                     |
| `sd_get_font_italic_input( $type, $overwrite )`                | `TypographyFields::font_italic( $overwrite )`                                   |
| `sd_get_font_line_height_input( $type, $overwrite )`           | `TypographyFields::line_height( $overwrite )`                                   |
| `sd_get_text_align_input( $type, $overwrite )`                 | `TypographyFields::text_align( $overwrite )`                                    |
| `sd_get_text_justify_input( $type, $overwrite )`               | `TypographyFields::text_justify( $overwrite )`                                  |
| `sd_get_container_class_input( $type, $overwrite )`            | `LayoutFields::container( $overwrite )`                                         |
| `sd_get_position_class_input( $type, $overwrite )`             | `LayoutFields::position( $overwrite )`                                          |
| `sd_get_sticky_offset_input( $type, $overwrite )`              | `LayoutFields::sticky_offset( $side, $overwrite )`                              |
| `sd_get_col_input( $type, $overwrite )`                        | `LayoutFields::col( $overwrite )`                                               |
| `sd_get_row_cols_input( $type, $overwrite )`                   | `LayoutFields::row_cols( $overwrite )`                                          |
| `sd_get_absolute_position_input( $type, $overwrite )`          | `LayoutFields::absolute_position( $overwrite )`                                 |
| `sd_get_width_input( $type, $overwrite )`                      | `LayoutFields::width( $overwrite )`                                             |
| `sd_get_height_input( $type, $overwrite )`                     | `LayoutFields::height( $overwrite )`                                            |
| `sd_get_max_height_input( $type, $overwrite )`                 | `LayoutFields::max_height( $overwrite )`                                        |
| `sd_get_class_input( $type, $overwrite )`                      | `CommonFields::css_class( $overwrite )`                                         |
| `sd_get_anchor_input( $type, $overwrite )`                     | `CommonFields::anchor( $overwrite )`                                            |
| `sd_get_custom_name_input( $type, $overwrite )`                | `CommonFields::metadata_name( $overwrite )`                                     |
| `sd_get_visibility_conditions_input( $type, $overwrite )`      | `CommonFields::visibility_conditions( $overwrite )`                             |
| `sd_get_new_window_input( $type, $overwrite )`                 | `CommonFields::new_window( $overwrite )`                                        |
| `sd_get_nofollow_input( $type, $overwrite )`                   | `CommonFields::nofollow( $overwrite )`                                          |
| `sd_get_attributes_input( $type, $overwrite )`                 | `CommonFields::attributes( $overwrite )`                                        |
| `sd_get_title_tag_input( $overwrite )`                         | `CommonFields::title_tag( $overwrite )`                                         |
| `sd_get_html_tag_input( $overwrite )`                          | `CommonFields::html_tag( $overwrite )`                                          |
| `sd_get_title_inputs()`                                        | `CommonFields::title_group()`                                                   |
| `sd_get_hover_animations_input( $type, $overwrite )`           | `StyleFields::hover_animation( $overwrite )`                                    |
| `sd_get_hover_icon_animation_input( $type, $overwrite )`       | `StyleFields::hover_icon_animation( $overwrite )`                               |
| `sd_get_zindex_input( $type, $overwrite )`                     | `StyleFields::zindex( $overwrite )`                                             |
| `sd_get_overflow_input( $type, $overwrite )`                   | `StyleFields::overflow( $overwrite )`                                           |
| `sd_get_scrollbars_input( $type, $overwrite )`                 | `StyleFields::scrollbars( $overwrite )`                                         |
| `sd_get_flex_align_items_input( $type, $overwrite )`           | `FlexFields::align_items( $overwrite )`                                         |
| `sd_get_flex_align_items_input_group( $type, $overwrite )`     | `FlexFields::align_items_group( $prefix, $overwrite )`                          |
| `sd_get_flex_justify_content_input( $type, $overwrite )`       | `FlexFields::justify_content( $overwrite )`                                     |
| `sd_get_flex_justify_content_input_group( $type, $overwrite )` | `FlexFields::justify_content_group( $prefix, $overwrite )`                      |
| `sd_get_flex_align_self_input( $type, $overwrite )`            | `FlexFields::align_self( $overwrite )`                                          |
| `sd_get_flex_align_self_input_group( $type, $overwrite )`      | `FlexFields::align_self_group( $prefix, $overwrite )`                           |
| `sd_get_flex_order_input( $type, $overwrite )`                 | `FlexFields::order( $overwrite )`                                               |
| `sd_get_flex_order_input_group( $type, $overwrite )`           | `FlexFields::order_group( $prefix, $overwrite )`                                |
| `sd_get_flex_wrap_input( $type, $overwrite )`                  | `FlexFields::flex_wrap( $overwrite )`                                           |
| `sd_get_flex_wrap_group( $type, $overwrite )`                  | `FlexFields::flex_wrap_group( $prefix, $overwrite )`                            |
| `sd_get_float_input( $type, $overwrite )`                      | `FlexFields::float( $overwrite )`                                               |
| `sd_get_float_group( $type, $overwrite )`                      | `FlexFields::float_group( $prefix, $overwrite )`                                |
| `sd_aui_colors( $include_branding, ... )`                      | `ColorOptions::aui( $types, true )`                                             |
| `sd_get_aui_colors( $types, $flatten )`                        | `ColorOptions::aui( $types, $flatten )`                                         |
| `sd_aui_branding_colors()`                                     | `ColorOptions::branding()`                                                      |

---

## Field Types

The `type` key in a field definition controls how the field renders.

| Type | Widget form | Gutenberg | Notes |
|---|---|---|---|
| `text` | Text input | Text control | |
| `number` | Number input | Number control | Use `min`, `max`, `step` in `custom_attributes` |
| `select` | `<select>` | Dropdown | `options` key required. Supports optgroups (nested arrays) and `multiple` |
| `checkbox` | Checkbox | Toggle | Saved as `'1'` / `''` |
| `textarea` | `<textarea>` | Textarea | |
| `color` | Color input | Color picker | HTML native color input in widget form |
| `range` | — | Range slider | |
| `gradient` | — | Gradient picker | |
| `image` | — | Image picker | Returns attachment URL |
| `image_xy` | — | Position picker | Used alongside an `image` field for background-position |
| `video` | `focal_point_attribute`, `focal_point_unless`, `poster_attribute`, `poster_id_attribute` | URL box with a Media Library button | A YouTube or Vimeo link or a video file URL; optional focal point picker, and an "Import preview image" button that fills the image argument named by `poster_attribute` while it is empty |
| `hidden` | Hidden input | — | |
| `notice` | — | Info panel | Informational text only, no saved value |
| `visibility_conditions` | — | Custom UI | Powers the block visibility conditions feature |
| `rest` | — | Dependent dropdown | Populated via REST API. See `docs/features/dependent-fields.md` |
