# WP Super Duper Block Builder

**Complete reference for building Gutenberg blocks using the WP Super Duper framework (AyeCode v3).**

Blocks are PHP classes that extend `WP_Super_Duper` and automatically produce a Gutenberg block, shortcode, and widget from a single definition.

---

## Quick Start

```php
class My_Block extends WP_Super_Duper {
    public function __construct() {
        parent::__construct( array(
            'textdomain'     => 'my-textdomain',
            'base_id'        => 'my_block',
            'name'           => __( 'My Block', 'my-textdomain' ),
            'class_name'     => __CLASS__,
            'block-icon'     => 'fas fa-star',
            'block-category' => 'widgets',
            'widget_ops'     => array(
                'classname'   => 'my-block',
                'description' => __( 'Block description', 'my-textdomain' ),
            ),
        ) );
    }

    public function set_arguments(): array {
        return ( new \AyeCode\SuperDuper\Builder\BlockArguments() )
            ->add_field( 'title', array(
                'type'    => 'text',
                'title'   => __( 'Title', 'my-textdomain' ),
                'group'   => 'content',
                'default' => '',
            ) )
            ->add_typography_group()
            ->add_responsive_margins()
            ->add_border_group()
            ->add_visibility_conditions()
            ->add_advanced_group()
            ->get();
    }

    public function output( $args = array(), $widget_args = array(), $content = '' ): string {
        $args = wp_parse_args( $args, array( 'title' => '' ) );
        if ( empty( $args['title'] ) && ! $this->is_preview() ) return '';

        return '<div ' . sd_build_aui_wrapper_attrs( $args ) . '>' . esc_html( $args['title'] ) . '</div>';
    }
}
```

The class alone does nothing — it has to be registered. See the next section.

---

## Registration

**Every block must be registered with `ayecode_sd_register()`. A class does not register itself, and `new My_Block()` is no longer the way.**

```php
ayecode_sd_register( $base_id, $class_name, $output_types, $file_path );
```

| Parameter | |
|---|---|
| `$base_id` | The shortcode / block base ID. Must match the `base_id` in the class `$options`. |
| `$class_name` | Class name, e.g. `My_Block::class`. |
| `$output_types` | Defaults to `[ 'block', 'shortcode' ]`. Add `'widget'` only if the block belongs in sidebar widget areas. Must match the `output_types` the class declares in its `$options`. |
| `$file_path` | Absolute path to the class file. Required when the class is not PSR-4 autoloadable — use `__DIR__ . '/path/to/class-file.php'`. Omit it and the class is loaded by your autoloader. |

### Why this matters — registration is what makes blocks lazy

`ayecode_sd_register()` stores the registration without loading the class. What happens next depends entirely on `$output_types`:

| Context | Instantiated | When the constructor runs |
|---|---|---|
| Frontend, `[ 'block', 'shortcode' ]` | Only a lightweight `add_shortcode()` closure is registered | When the tag's handler is first called, so **only on pages that contain the block** |
| Frontend, `output_types` includes `'widget'` | `register_widget()` → WordPress's widget factory at `widgets_init:100` | **Every page load** |
| Admin / AJAX / REST | All entries, eagerly, so the block editor and AJAX handlers work | Every request |

Widget support is the only thing that forces a class to be built on every page, which is why it is opt-in. Leave it out unless the block genuinely belongs in a sidebar.

> A WP Super Duper block has no PHP `register_block_type()`: the block carries its shortcode tag in `sd_shortcode`, and on the frontend the tag's handler renders it. That is why the lazy path only needs `add_shortcode()`, and why one asset rule (see [Assets](#assets--scripts-and-styles)) covers blocks, widgets and shortcodes alike.

### How a block renders, and what never runs as a shortcode

A block is rendered by calling its tag's handler with the block's attributes (`Utils::render_shortcode_tag()`). It is **not** written out as `[tag a='1']` text and passed to `do_shortcode()`. Two things follow:

- A `[` or `]` in a setting is plain text. It cannot end the block early and it does not run.
- What a block wraps is never scanned. A shortcode in a comment, a title or a name that an inner block printed does not run because a container is around it.

The values still arrive escaped the way the shortcode text escaped them (`esc_attr()`), so `output()` receives the same thing from a block and from a typed shortcode. That is why a block that prints HTML from a setting decodes it first.

WordPress itself scans a post's content for shortcodes after its blocks have rendered. So:

- The markup of a block with no inner blocks goes through `Utils::neutralize_block_output()`: a bracket that opens a registered shortcode is written as `&#91;`. Scripts and styles are left alone. Nothing a leaf block prints can run.
- A block **with** inner blocks cannot be treated that way, because a shortcode an author typed inside it has to keep working. If such a block prints text someone else wrote, pass it through `sd_neutralize_shortcodes()` last, after escaping and after any `html_entity_decode()`.
- Never call `do_shortcode()` or `do_blocks()` on `$content` that came from a block: it is already rendered. `Utils::is_block_render()` tells a handler whether its content is rendered inner blocks (true) or the text of a typed shortcode (false), for a block that has to support both.

### The plugin-level pattern

Registration belongs in one class per plugin, hooked to `widgets_init` at the default priority — it must run before the registry boots at priority 99. Put the blocks in an array behind a filter so addons can extend it:

```php
class My_Plugin_Register_Blocks {

    public function __construct() {
        add_action( 'widgets_init', array( $this, 'register_blocks' ) );
    }

    public function register_blocks(): void {
        /**
         * Filter the list of blocks to register.
         *
         * Each entry is [ base_id, class_name, output_types ].
         *
         * @param array $blocks
         */
        $blocks = apply_filters(
            'my_plugin_get_blocks',
            array(
                array( 'my_alert', My_Widget_Alert::class, array( 'block', 'shortcode' ) ),
                array( 'my_sidebar_cta', My_Widget_Cta::class, array( 'block', 'shortcode', 'widget' ) ),
            )
        );

        foreach ( $blocks as $block ) {
            list( $base_id, $class_name, $output_types ) = $block;
            ayecode_sd_register( $base_id, $class_name, $output_types );
        }
    }
}
```

An addon adds its own blocks through that filter. It must run before `widgets_init:10`:

```php
add_filter( 'my_plugin_get_blocks', function ( array $blocks ): array {
    $blocks[] = array( 'my_addon_score', ScoreBlock::class, array( 'block', 'shortcode' ) );

    return $blocks;
} );
```

### Disabling blocks

The per-plugin filter above only sees that plugin's blocks. To remove or alter **any** registered block, from any plugin, use `ayecode_sd_registered_blocks`. It runs after every plugin has registered and before anything is instantiated or hooked, so it is the one reliable off switch:

```php
add_filter( 'ayecode_sd_registered_blocks', function ( array $entries ): array {
    // Drop a single block everywhere.
    unset( $entries['my_alert'] );

    // Or gate by context — nothing has been instantiated yet at this point.
    if ( is_admin() ) {
        unset( $entries['my_sidebar_cta'] );
    }

    return $entries;
} );
```

Entries are keyed by `base_id`; each value is `[ 'class_name' => ..., 'output_types' => [...], 'file_path' => ... ]`.

---

### Renaming a block

A block's name is `<textdomain>/<class basename>`, lowercased with underscores as hyphens (`Ai\Catalog::block_name()`). Posts store that name, so changing the textdomain or the class name leaves every saved copy of the block under a name nothing registers: the editor shows "This block is not supported". Super Duper 2 built the name from the full class name, namespace included (`UWP_Aweber\Widgets\UWP_Aweber_Subscribe_Widget` gave `uwp-aweber/uwp-aweberwidgetsuwp-aweber-subscribe-widget`), so a v2 block whose class is now namespaced or renamed has the same problem.

List the old names in `block-aliases`:

```php
parent::__construct(
    [
        'textdomain'    => 'uwp-aweber',
        'class_name'    => __CLASS__, // now uwp-aweber/subscribeblock
        'block-aliases' => [ 'uwp-aweber/uwp-aweberwidgetsuwp-aweber-subscribe-widget' ],
        // ...
    ]
);
```

What that does:

- **Editor:** each alias is registered as a copy of the block, with the same attributes, edit view and save, and `supports.inserter` false. When a post holding it is opened, the block turns itself into the current block (no undo step), so the next save writes the current name. If the editor refuses the swap, as in a locked template, the alias still works like the block and offers the transform from the block toolbar. The alias also accepts the empty `<div>` wrapper Super Duper 2 saved for a block without `'block-wrap' => ''`.
- **Frontend:** a Super Duper block renders from its `sd_shortcode` attribute whatever its name, so old content already prints the same output. A `render_block_data` filter (`BlockAliases::render_block_data()`) also gives an aliased block its current name before it renders, so visibility conditions and any `render_block_{$name}` filter treat it as the current block. Only blocks with an `sd_shortcode` attribute are looked at, and only the one class it names is built.

There is no server-side `register_block_type()` for a Super Duper block, so neither the current name nor an alias appears in `WP_Block_Type_Registry`.

To work out a Super Duper 2 name, apply its formula to the v2 `textdomain` and `class_name` (`__CLASS__`, namespace included): `str_replace( '_', '-', sanitize_title_with_dashes( $textdomain ) . '/' . sanitize_title_with_dashes( $class_name ) )`.

## Standard Block Structure

Blocks should look the same across every AyeCode product, so a site owner who learns one
block already knows the next. This section is the shape to follow. It is **descriptive, not
absolute** — it was derived by surveying the 82 shipped blocks in BlockStrap Page Builder
Blocks (39) and GeoDirectory (43), of which 73 declare tabs and 67 use `BlockArguments`.
Where a block genuinely does not need part of it, leave that part out; do not invent a
different structure for the parts you do need.

### The three tabs

Every block uses the same three top-level tabs, in this order, with these exact keys:

| Tab | Key | Holds |
|---|---|---|
| Content | `bs_tab_content` | What the block shows — the block's own fields |
| Styles | `bs_tab_styles` | How its own elements look — typography, colors, block-specific design |
| Advanced | `bs_tab_advanced` | The wrapper, visibility and escape hatches — near-identical in every block |

Copy this scaffold verbatim and change only the `groups` arrays and the text domain. The
`tab` sub-arrays are identical in all 73 blocks surveyed:

```php
'block_group_tabs' => array(
    'content'  => array(
        'groups' => array(
            array( 'id' => 'general', 'title' => __( 'General', 'my-textdomain' ) ),
        ),
        'tab'    => array(
            'title'     => __( 'Content', 'my-textdomain' ),
            'key'       => 'bs_tab_content',
            'tabs_open' => true,
            'open'      => true,
            'class'     => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
    'styles'   => array(
        'groups' => array(
            array( 'id' => 'typography', 'title' => __( 'Typography', 'my-textdomain' ) ),
        ),
        'tab'    => array(
            'title'     => __( 'Styles', 'my-textdomain' ),
            'key'       => 'bs_tab_styles',
            'tabs_open' => true,
            'open'      => true,
            'class'     => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
    'advanced' => array(
        'groups' => array(
            array( 'id' => 'wrapper-styles',        'title' => __( 'Wrapper Styles', 'my-textdomain' ) ),
            array( 'id' => 'visibility-conditions', 'title' => __( 'Visibility Conditions', 'my-textdomain' ) ),
            array( 'id' => 'advanced',              'title' => __( 'Advanced', 'my-textdomain' ) ),
        ),
        'tab'    => array(
            'title'     => __( 'Advanced', 'my-textdomain' ),
            'key'       => 'bs_tab_advanced',
            'tabs_open' => true,
            'open'      => true,
            'class'     => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
),
```

A block with nothing to configure may drop the Content tab (7 blocks do) or the Styles tab
(3 do). **Never drop the Advanced tab** — 71 of 72 blocks have it.

### Advanced tab — the fixed spine

This is the part that must not vary. The order is `wrapper-styles`, then any block-specific
extras, then `visibility-conditions`, then `advanced` last (44 blocks match exactly; the rest
insert an extra group before `visibility-conditions`).

| Group id | Title | Produced by | Rule |
|---|---|---|---|
| `wrapper-styles` | Wrapper Styles | `add_responsive_margins()`, `add_responsive_paddings()`, `add_border_group()`, `add_shadow_group()`, `add_background_group()`, `add_responsive_display_group()`, `add_position()`, `add_sticky_offset_group()` | Always, unless the block renders no wrapper at all |
| `visibility-conditions` | Visibility Conditions | `add_visibility_conditions()` | Always, unless the block is a structural child that cannot be conditionally hidden on its own |
| `advanced` | Advanced | `add_advanced_group()` | Always — CSS class, block name, custom CSS |

Optional extras that belong in this tab when the block needs them: `animations` (Animations:
`add_entrance_animation_group()` and the hover animation fields, listed after `wrapper-styles`),
`collapse` (Collapse: `add_collapse_group()`), `image-mask`.

### Styles tab

`typography` is the common group (30 blocks) and is produced by `add_typography_group()`.
Everything else here is block-specific — `design`, `background`, `button`, `card-design`,
`grid-visibility` and so on. Name a group for the element it styles, and if the block styles
several elements give each its own group rather than one long list.

### Content tab

Almost entirely block-specific — this is where custom fields live. The recurring names, in
rough order of use, are `general`, `title`, `link`, `output`, `filters`, `image`, `icon` and
`sorting`. Reuse one of those when it fits rather than coining a synonym.

### The canonical `set_arguments()` order

Call the group methods in this order. It is not arbitrary — it is the order the surveyed
blocks already use, and it produces the settings panel reading top to bottom. "Used" is how
many of the 73 builder-based blocks call it.

| Order | Method | Used | Lands in |
|---|---|---|---|
| 1 | your own `add_field()` / `add_fields()` calls | — | Content tab groups |
| 2 | `add_typography_group()` | 19 | `typography` |
| 3 | `add_background_group()` | 48 | `wrapper-styles` |
| 4 | `add_responsive_margins()` | 69 | `wrapper-styles` |
| 5 | `add_responsive_paddings()` | 66 | `wrapper-styles` |
| 6 | `add_border_group()` | 63 | `wrapper-styles` |
| 7 | `add_shadow_group()` | 65 | `wrapper-styles` |
| 8 | `add_position()` | 23 | `wrapper-styles` |
| 9 | `add_sticky_offset_group()` | 21 | `wrapper-styles` |
| 10 | `add_responsive_display_group()` | 44 | `wrapper-styles` |
| 11 | `add_visibility_conditions()` | 55 | `visibility-conditions` |
| 12 | `add_advanced_group()` | 64 | `advanced` |

The most common complete shape, and the one to start from:

```php
public function set_arguments(): array {
    return ( new \AyeCode\SuperDuper\Builder\BlockArguments() )
        ->add_field( 'title', array(
            'type'  => 'text',
            'title' => __( 'Title', 'my-textdomain' ),
            'group' => 'general',
        ) )
        ->add_background_group()
        ->add_responsive_margins()
        ->add_responsive_paddings()
        ->add_border_group()
        ->add_shadow_group()
        ->add_responsive_display_group()
        ->add_visibility_conditions()
        ->add_advanced_group()
        ->get();
}
```

Add `->add_typography_group()` before `->add_background_group()` when the block renders text
it owns. Add `->add_position()` and `->add_sticky_offset_group()` after `->add_shadow_group()`
when the block can be positioned independently.

### Group is set by the method, not by you

Each group method already assigns its fields to the right group, so you do not pass `'group'`
to them — you only pass `'group'` on your own `add_field()` calls, and the value must match an
`id` declared in `block_group_tabs`.

| Method | Group its fields land in |
|---|---|
| `add_typography_group()`, `add_colors_group()` | `typography` |
| `add_responsive_margins()`, `add_responsive_paddings()`, `add_shadow_group()`, `add_background_group()`, `add_display_group()`, `add_responsive_display_group()`, `add_position()`, `add_sticky_offset_group()` | `wrapper-styles` |
| `add_visibility_conditions()` | `visibility-conditions` |
| `add_advanced_group()`, `add_class_and_anchor()`, `add_style_id()` | `advanced` |
| `add_icon_group()`, `add_icon_class()`, `add_icon_position()` | `icon` |
| `add_layout_group()` | `container` + `wrapper-styles` |
| `add_margins()`, `add_padding()`, `add_border_group()` | inherit the group of the preceding `add_field()` |

That last row is the one that catches people: `add_margins()`, `add_padding()` and
`add_border_group()` inherit whatever group was last set, so call them after the design
methods that set it — which the canonical order above already does.

### Markup rules

- **A row of items is a flex container with a gap.** Use `d-flex` and `gap-*` on the row. The items
  inside do not carry their own outer margin, so a row reads the same whatever is in it.
- **A wrapper needs a job.** Print a `div` or `span` only when it has a layout role, a hook other code
  relies on, or a meaning (a list, a link, a heading). An element whose only content is one other
  element is the first thing to remove.
- **An icon beside text is `aui()->icon_text()`.** See `add_icon_group()` below.

### When to deviate

Drop a group when the block genuinely cannot use it, not to save effort:

- **No wrapper** (a structural child rendered inside a parent's markup) → no `wrapper-styles`.
- **Cannot be independently hidden** (a nav item, an accordion item) → no `visibility-conditions`.
- **Renders no text of its own** → no `typography`.

Adding a *new* group is fine and expected on the Content and Styles tabs. Adding one to the
Advanced tab, or renaming any of its three standard groups, is not.

---

## Conversion Rules (When Editing or Converting Existing Blocks)

- **Never remove comments or docblocks.** Preserve all existing `/** ... */` docblocks, `//` line comments, and `/* ... */` block comments exactly as written. Only add new comments if the WHY is non-obvious.
- **Never remove `<script>` tags from `block_global_js()` methods.** The `<script>` / `</script>` wrapper is intentional — it enables IDE syntax highlighting and autocomplete for the JS snippet. The tags are stripped at runtime by `str_replace( [ '<script>', '</script>' ], '', ob_get_clean() )`.
- **Never remove the dead `outputx()` method** or similar alternate/draft output methods without explicit instruction — they may be works-in-progress.
- **Drop `function_exists()` guards around deprecated field functions.** Old code often wrapped `sd_get_new_window_input()`, `sd_get_nofollow_input()`, `sd_get_attributes_input()`, `sd_get_custom_name_input()`, etc. in `if ( function_exists(...) )` checks. In v3+, their replacements (`CommonFields::new_window()`, `CommonFields::nofollow()`, `CommonFields::attributes()`, `CommonFields::metadata_name()`) are always available — remove the guards.
- **Conversions are an upgrade opportunity.** When old code uses only a subset of what a group method provides, always use the full group method — missing fields are an omission in the old code, not an intentional exclusion. The one exception: when `block-output` references a field's value directly as a raw CSS class (e.g. `[%brand_font_size%]` inside an `if_class` expression), adding the `*_custom` companion field would produce `"custom"` as the class string and break the output. In that case, keep individual calls to avoid the custom companion.
- **Prefer group methods when individual fields match.** When old code defines individual `sd_get_*` fields that together produce the same field keys as a group method, replace with the group method — the old code simply wasn't updated yet. The group method's `element_require` wiring is authoritative; do **not** try to replicate the deprecated function's element_require values. Check the "What Each Group Method Creates" section to confirm which group method to use. Example: `sd_get_border_input('border')` + `sd_get_border_input('rounded')` + `sd_get_border_input('rounded_size')` → use `->add_border_group()`. The missing `border_type`, `border_width`, `border_opacity` are a standard upgrade.
- **Never carry a group override when converting `add_background_group()` with no prefix.** Old code such as `sd_get_background_inputs( 'bg', [ 'group' => 'background' ] )` may specify a group, but when there is no prefix the conversion is always plain `->add_background_group()`. Only pass a group override when the call uses a non-empty prefix (e.g. `->add_background_group( 'card_' )`) and those fields genuinely belong in a different group than the default.

---

## Core Principle: Minimize Arguments

**Goal:** Use the fewest arguments necessary to achieve the desired result.

- **Always prefer group methods** over individual fields
- **Omit default parameter values** — only pass parameters when overriding defaults
- **Use prefixes** only when you need multiple instances of the same group (e.g., `title_`, `subtitle_`)

---

## Field Selection Priority Rules

When building `set_arguments()`, follow this strict priority:

### 1. Check if a Group Method Exists First

| If you need... | Use this group method | NOT individual fields |
|----------------|----------------------|----------------------|
| Full typography (size, weight, color, align, etc.) | `add_typography_group()` | ❌ Individual `add_field()` calls |
| Text color only | `add_colors_group()` | ❌ `text_color` + `text_color_custom` |
| Background color/gradient/image | `add_background_group()` | ❌ Individual `bg`, `bg_color`, `bg_gradient` |
| All margins (mt/mr/mb/ml) | `add_margins()` or `add_responsive_margins()` | ❌ Four separate margin fields |
| All paddings (pt/pr/pb/pl) | `add_padding()` or `add_responsive_paddings()` | ❌ Four separate padding fields |
| Border (color/type/width/radius) | `add_border_group()` | ❌ Individual border fields |
| Layout (container + position) | `add_layout_group()` | ❌ Separate container/position fields |

### 2. Only Use Individual Fields When:

- You need a **subset** of a group (e.g., only `text_color` without full typography)
- You need **different `group` values** for different fields within a logical set (rare — `$overwrite` sets group for all; `$field_overwrites` overrides it per sub-field)

### 3. Never Pass Default Parameter Values

**❌ Wrong:**
```php
->add_background_group( '', [ 'group' => 'wrapper-styles' ], true, [] )
```
- `''` is the default prefix
- `'wrapper-styles'` is the default group
- `true` is the default for `$include_image`
- `[]` is the default for `$field_overwrites`

**✅ Correct:**
```php
->add_background_group()
```

**When to pass parameters:**
```php
// Custom prefix for a second background instance
->add_background_group( 'card_' )

// Different group for all fields
->add_background_group( '', [ 'group' => 'hero-styles' ] )

// Disable image picker
->add_background_group( '', [], false )

// Per-field default (new) — set a default color without touching other fields
->add_background_group( '', [], true, [ 'color' => [ 'default' => '#ff0000' ] ] )

// Leave out the background opacity and backdrop blur selects
->add_background_group( '', [], true, [ 'opacity' => false, 'blur' => false ] )

// Add opacity and blur to a prefixed instance (the block must output card_bg_opacity / card_bg_blur itself)
->add_background_group( 'card_', [], true, [ 'opacity' => [], 'blur' => [] ] )
```

The unprefixed group includes **Background opacity** (`bg_opacity`, a `bg-opacity-*` class that works on the core and subtle colors and follows light and dark mode) and **Backdrop blur** (`bg_blur`, a `backdrop-blur-sm|md|lg` class). Both are output by the shared class builder. The blur is switched off while a navbar with Transparent until scroll is at the top of the page.

**For `add_typography_group()`, the same rule applies:**
```php
// ❌ Wrong — repeating defaults
->add_typography_group( '', [ 'group' => 'typography' ], [] )

// ✅ Correct
->add_typography_group()

// ✅ Correct — per-field defaults without abandoning the group
->add_typography_group( 'num_', [ 'group' => 'typography' ], [
    'font_size' => [ 'default' => 'h2' ],
    'color'     => [ 'default' => 'primary' ],
    'text_align'=> [ 'default' => 'text-center' ],
] )
```

### 4. Understanding What Group Methods Include

**`add_background_group()`** includes ALL these fields automatically:
- `bg` — Background color select (with custom-color and custom-gradient options)
- `bg_color` — Custom color picker (shown when bg = "custom-color")
- `bg_gradient` — Gradient picker (shown when bg = "custom-gradient")
- `bg_on_text` — Checkbox for gradient-on-text effect (shown when bg = "custom-gradient")
- `bg_image` — Image picker (unless `$include_image = false`)
- `bg_image_xy` — Background position picker

**Never add these fields individually** — they're already in the group!

**`add_typography_group( $prefix, $overwrite, $field_overwrites )`** includes ALL these fields:
- `{$prefix}text_color` + `{$prefix}text_color_custom` — Text color select + custom picker
- `{$prefix}font_size` + `{$prefix}font_size_custom` — Font size select + custom input
- `{$prefix}font_weight` — Font weight select
- `{$prefix}font_case` — Letter case select
- `{$prefix}font_italic` — Italic select
- `{$prefix}font_line_height` — Line height input
- `{$prefix}text_justify` — Text justify checkbox
- `{$prefix}text_align` + `{$prefix}text_align_md` + `{$prefix}text_align_lg` — Responsive text align

**Example — Replace individual fields with group method:**

**❌ Wrong (individual fields):**
```php
->add_field( 'title_text_color', TypographyFields::text_color( [ 'group' => 'title-typography' ] ) )
->add_fields( TypographyFields::font_size_group( 'title_font_size', [ 'group' => 'title-typography' ] ) )
->add_field( 'title_font_weight', TypographyFields::font_weight( [ 'group' => 'title-typography' ] ) )
->add_field( 'title_text_justify', TypographyFields::text_justify( [ 'group' => 'title-typography' ] ) )
->add_field( 'title_text_align', TypographyFields::text_align( [
    'group'           => 'title-typography',
    'device_type'     => 'Mobile',
    'element_require' => '[%title_text_justify%]==""',
] ) )
->add_field( 'title_text_align_md', TypographyFields::text_align( [
    'group'           => 'title-typography',
    'device_type'     => 'Tablet',
    'element_require' => '[%title_text_justify%]==""',
] ) )
->add_field( 'title_text_align_lg', TypographyFields::text_align( [
    'group'           => 'title-typography',
    'device_type'     => 'Desktop',
    'element_require' => '[%title_text_justify%]==""',
] ) )
```

**✅ Correct (single group method):**
```php
->add_typography_group( 'title_', [ 'group' => 'title-typography' ] )
```

This creates the exact same fields with the exact same `element_require` logic, but in one line.

---

## Title Row Actions

A block's title is printed by the base class, after `output()` has run. To put something inline on the end side of it, a view all link, pagination or carousel arrows, call `set_title_actions()` from `output()` with escaped HTML. The title then prints as one flex row: the heading on the start, the actions on the end, with the title's bottom margin moved to the row. The row prints even when the block has no title. Several calls append in order; keep the order view all, pagination, arrows. Blocks, shortcodes and sidebar widgets all get the same row. The `wp_super_duper_title_actions` filter lets other code add to any block's row.

```php
public function output( $args = [], $widget_args = [], $content = '' ) {
	if ( $args['view_all_position'] === 'title' ) {
		$this->set_title_actions( '<a class="nav-link py-1 px-0" href="' . esc_url( $url ) . '">' . esc_html__( 'View all', 'my-domain' ) . '</a>' );
	}
	// ...
}
```

## Complete Constructor Options Reference

Pass to `parent::__construct()`:

| Option | Type | Required | Description |
|--------|------|----------|-------------|
| `textdomain` | string | **Yes** | Plugin/theme textdomain for translations and block namespacing |
| `base_id` | string | **Yes** | Unique snake_case identifier (used for widget ID and shortcode name) |
| `name` | string | **Yes** | Human-readable block name |
| `class_name` | string | **Yes** | PHP class name (use `__CLASS__`) |
| `block-icon` | string | **Yes** | Font Awesome class (`'fas fa-star'`) or Dashicon (`'dashicons-admin-site'`) |
| `block-category` | string | **Yes** | Block category: `'common'`, `'formatting'`, `'layout'`, `'widgets'`, `'embed'`, `'text'` |
| `widget_ops` | array | **Yes** | Widget configuration: `['classname' => '', 'description' => '']` |
| `block-keywords` | string | No | JSON array of search keywords (max 3): `"['keyword1','keyword2']"` |
| `block-supports` | array | No | Gutenberg block supports: `['customClassName' => false, 'anchor' => false]` |
| `block-wrap` | string | No | Wrapper element for PHP output: `'div'`, `'span'`, or `''` for none |
| `no_wrap` | bool | No | Set `true` with empty `block-wrap` to prevent wrapper div |
| `block_group_tabs` | array | No | Tab structure for block inspector (see below) |
| `output_types` | array | No | Output types (default: `['block', 'shortcode']`). Add `'widget'` only for blocks that belong in sidebar widget areas — it is the only type that forces the class to be built on every page load. Must match the tuple passed to `ayecode_sd_register()`. |
| `block-output` | array | No | **Mode 1**: Auto-compiled static block output (see Output Modes) |
| `block-edit-return` | string | No | **Mode 2**: Custom JS for edit component (see Output Modes) |
| `block-save-return` | string | No | **Mode 2**: Custom JS for save component (see Output Modes) |
| `block-api-version` | int | No | Block API version (default: `3`) |
| `example` | array | No | Preview attributes for block inserter: `['attributes' => ['title' => 'Preview']]`. Use `'viewportWidth'` to control the preview canvas width: `['viewportWidth' => 400]` |
| `nested-block` | bool | No | Set `true` for blocks that contain InnerBlocks |
| `allowed-blocks` | array | No | For nested blocks: restricts which child block types are accepted — `['namespace/child-block']` |
| `parent` | array | No | Restricts this block to only appear as a child of specific blocks — `['namespace/parent-block']` |
| `block-aliases` | array | No | Old names of this block that must keep working, such as the name Super Duper 2 gave it: `['my-domain/my-namespacewidgetsmy-old-widget']`. See [Renaming a block](#renaming-a-block) |

---

## Block Group Tabs Structure

Standard three-tab layout (Content / Styles / Advanced):

```php
'block_group_tabs' => array(
    'content'  => array(
        'groups' => array(
            array( 'id' => 'content', 'title' => __( 'Content', 'textdomain' ) ),
            // Add more content groups as needed
        ),
        'tab' => array(
            'title'     => __( 'Content', 'textdomain' ),
            'key'       => 'bs_tab_content',
            'tabs_open' => true,
            'open'      => true,
            'class'     => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
    'styles'   => array(
        'groups' => array(
            array( 'id' => 'typography', 'title' => __( 'Typography', 'textdomain' ) ),
            array( 'id' => 'wrapper-styles', 'title' => __( 'Wrapper Styles', 'textdomain' ) ),
            // Add more style groups as needed
        ),
        'tab' => array(
            'title' => __( 'Styles', 'textdomain' ),
            'key'   => 'bs_tab_styles',
            'tabs_open' => true,
            'open'  => true,
            'class' => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
    'advanced' => array(
        'groups' => array(
            array( 'id' => 'wrapper-styles', 'title' => __( 'Wrapper Styles', 'textdomain' ) ),
            array( 'id' => 'visibility-conditions', 'title' => __( 'Visibility Conditions', 'textdomain' ) ),
            array( 'id' => 'advanced', 'title' => __( 'Advanced', 'textdomain' ) ),
        ),
        'tab' => array(
            'title' => __( 'Advanced', 'textdomain' ),
            'key'   => 'bs_tab_advanced',
            'tabs_open' => true,
            'open'  => true,
            'class' => 'text-center flex-fill d-flex justify-content-center',
        ),
    ),
),
```

**Important:** The `'id'` value in each group **must match** the `'group'` key in your field definitions.

---

## BlockArguments API — Complete Method Reference

### Core Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_field()` | `add_field( string $name, array $config ): self` | Add a single field definition |
| `add_fields()` | `add_fields( array $fields ): self` | Merge multiple field definitions (key → config pairs) |
| `get()` | `get(): array` | Return the compiled arguments array (always the last call) |

### Spacing Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_margins()` | `add_margins( string $prefix = '', array $overwrite = [], bool $include_negatives = true ): self` | Add mt/mr/mb/ml margin selects. `$prefix` is prepended to all keys (e.g. `'link_'` → `link_mt`, `link_mr`, …) |
| `add_responsive_margins()` | `add_responsive_margins( string $prefix = '', array $overwrite = [], bool $include_negatives = true, array $per_field = [] ): self` | Add margins for mobile/tablet/desktop breakpoints (base + _md + _lg variants). `mb_lg` defaults to `'3'`; pass `array( 'mb_lg' => array( 'default' => '' ) )` to clear it. `$per_field` keys are always unprefixed base keys |
| `add_padding()` | `add_padding( string $prefix = '', array $overwrite = [] ): self` | Add pt/pr/pb/pl padding selects. `$prefix` is prepended to all keys |
| `add_responsive_paddings()` | `add_responsive_paddings( string $prefix = '', array $overwrite = [], array $per_field = [] ): self` | Add paddings for mobile/tablet/desktop breakpoints. `$prefix` is prepended to all keys |

### Style Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_border_group()` | `add_border_group( string $prefix = '', array $overwrite = [] ): self` | Border color, show/type, width, opacity, radius type, radius size |
| `add_shadow_group()` | `add_shadow_group( string $prefix = '', array $overwrite = [] ): self` | Box shadow select |
| `add_entrance_animation_group()` | `add_entrance_animation_group( string $prefix = '', array $overwrite = [] ): self` | Entrance animation and delay selects, played once as the block scrolls into view (Animations group) |
| `add_collapse_group()` | `add_collapse_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self` | Collapse fields: collapsed until toggled, or read more with height and link texts (Collapse group) |
| `add_background_group()` | `add_background_group( string $prefix = '', array $overwrite = [], bool $include_image = true, array $field_overwrites = [] ): self` | Background color, custom color, gradient, and image fields. `$field_overwrites` keys: `'color'`, `'gradient'`, `'image'` (pass `false` as value to omit that sub-field) |
| `add_display_group()` | `add_display_group( string $prefix = '', array $overwrite = [] ): self` | Display select (mobile only: none/flex/block/inline-flex/etc.) |
| `add_responsive_display_group()` | `add_responsive_display_group( string $prefix = '', array $overwrite = [] ): self` | Display selects for mobile/tablet/desktop |

### Typography Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_typography_group()` | `add_typography_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self` | Full typography set: font size+custom, weight, case, italic, line-height, justify, align, text color+custom. `$field_overwrites` keys: `'color'`, `'font_size'`, `'font_weight'`, `'font_case'`, `'font_italic'`, `'line_height'`, `'text_justify'`, `'text_align'` |
| `add_colors_group()` | `add_colors_group( string $prefix = '', array $overwrite = [] ): self` | Text color + custom color picker only (subset of typography group) |

### Layout Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_position()` | `add_position( string $prefix = '', array $overwrite = [] ): self` | Position class select (static/relative/absolute/fixed/sticky) |
| `add_layout_group()` | `add_layout_group( string $prefix = '', array $overwrite = [] ): self` | Container width + position class together |
| `add_sticky_offset_group()` | `add_sticky_offset_group( string $prefix = '', array $overwrite = [] ): self` | Sticky offset top and bottom, each per screen size (shown when position is `position-sticky` or `sticky-top`) |

### Icon Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_icon_class()` | `add_icon_class( array $overwrite = [] ): self` | Icon class text input with icon picker (key: `icon_class`, group: `icon`) |
| `add_icon_position()` | `add_icon_position( array $overwrite = [] ): self` | Icon position select: Start/End/Remove (key: `icon_position`, group: `icon`) |
| `add_icon_group()` | `add_icon_group( string $prefix = '', array $overwrite = [], array $field_overwrites = [] ): self` | Icon, position, size, gap and color. `$field_overwrites` keys: `'icon'`, `'position'`, `'size'`, `'gap'`, `'color'` (pass `false` as value to omit that sub-field) |

### Utility Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_visibility_conditions()` | `add_visibility_conditions( string $prefix = '', array $overwrite = [] ): self` | Block visibility conditions field (key: `visibility_conditions`, group: `visibility-conditions`) |
| `add_advanced_group()` | `add_advanced_group( string $prefix = '', array $overwrite = [] ): self` | CSS class + metadata name (standard Advanced tab fields) |
| `add_class_and_anchor()` | `add_class_and_anchor( string $prefix = '', array $overwrite = [] ): self` | CSS class + anchor ID + metadata name |
| `add_hidden_field()` | `add_hidden_field( string $name, array $overwrite = [] ): self` | Hidden field (no UI, value stored in attributes) |
| `add_style_id()` | `add_style_id( array $overwrite = [] ): self` | Hidden field for block style identifier (key: `styleid`, group: `advanced`) |

### Field-Level Tab Methods

| Method | Signature | Description |
|--------|-----------|-------------|
| `open_tabs()` | `open_tabs( string $key, string $title, string $class = '' ): self` | Open a tab container and its first tab pane |
| `open_tab()` | `open_tab( string $key, string $title, string $class = '' ): self` | Open a subsequent tab pane |
| `close_tab()` | `close_tab(): self` | Close the current tab pane |
| `close_tabs()` | `close_tabs(): self` | Close the current tab pane and the entire tab container |

---

## What Each Group Method Creates

Understanding exactly which fields are created by each group method is critical to avoiding duplicate fields.

### `add_margins( $prefix = '', $overwrite = [], $include_negatives = true )`

Creates 4 fields with default `group: 'wrapper-styles'`. All keys are prefixed when `$prefix` is given:
- `{$prefix}mt` — Margin top select
- `{$prefix}mr` — Margin right select
- `{$prefix}mb` — Margin bottom select
- `{$prefix}ml` — Margin left select

### `add_responsive_margins( $prefix = '', $overwrite = [], $include_negatives = true, $per_field = [] )`

Creates 12 fields (mobile + tablet + desktop). All keys are prefixed when `$prefix` is given. `$per_field` keys are always the unprefixed base key (e.g. `'mb_lg'`):
- `{$prefix}mt`, `{$prefix}mr`, `{$prefix}mb`, `{$prefix}ml` — Mobile (base) with `device_type: 'Mobile'`
- `{$prefix}mt_md`, `{$prefix}mr_md`, `{$prefix}mb_md`, `{$prefix}ml_md` — Tablet with `device_type: 'Tablet'`
- `{$prefix}mt_lg`, `{$prefix}mr_lg`, `{$prefix}mb_lg`, `{$prefix}ml_lg` — Desktop with `device_type: 'Desktop'`, `mb_lg` defaults to `'3'`; pass `array( 'mb_lg' => array( 'default' => '' ) )` to clear it

### `add_padding( $prefix = '', $overwrite = [] )`

Creates 4 fields with default `group: 'wrapper-styles'`. All keys are prefixed when `$prefix` is given:
- `{$prefix}pt` — Padding top select
- `{$prefix}pr` — Padding right select
- `{$prefix}pb` — Padding bottom select
- `{$prefix}pl` — Padding left select

### `add_responsive_paddings( $prefix = '', $overwrite = [], $per_field = [] )`

Creates 12 fields (mobile + tablet + desktop). All keys are prefixed when `$prefix` is given. `$per_field` keys are always the unprefixed base key:
- `{$prefix}pt`, `{$prefix}pr`, `{$prefix}pb`, `{$prefix}pl` — Mobile with `device_type: 'Mobile'`
- `{$prefix}pt_md`, `{$prefix}pr_md`, `{$prefix}pb_md`, `{$prefix}pl_md` — Tablet with `device_type: 'Tablet'`
- `{$prefix}pt_lg`, `{$prefix}pr_lg`, `{$prefix}pb_lg`, `{$prefix}pl_lg` — Desktop with `device_type: 'Desktop'`

### `add_border_group( $prefix = '', $overwrite = [] )`

Creates 6 fields with default `group: 'wrapper-styles'`:
- `{$prefix}border` — Border color select
- `{$prefix}border_type` — Border show/sides select (element_require: `[%border%]` is set)
- `{$prefix}border_width` — Border width select (element_require: `[%border%]` is set)
- `{$prefix}border_opacity` — Border opacity select (element_require: `[%border%]` is set)
- `{$prefix}rounded` — Border radius type select (element_require: `([%border%]&&[%border%]!="0")`)
- `{$prefix}rounded_size` — Border radius size select (element_require: `([%border%]&&[%border%]!="0")`)

All 5 dependent fields (`border_type`, `border_width`, `border_opacity`, `rounded`, `rounded_size`) share the same condition — they are all hidden until a border colour is chosen.

Default prefix is empty string, so fields are: `border`, `border_type`, etc.

### `add_shadow_group( $prefix = '', $overwrite = [] )`

Creates 1 field with default `group: 'wrapper-styles'`:
- `{$prefix}shadow` — Box shadow select

### `add_background_group( $prefix = '', $overwrite = [], $include_image = true, $field_overwrites = [] )`

Creates up to 6 fields with default `group: 'wrapper-styles'`, default prefix `''` (so `bg` becomes the prefix):

**When called with defaults** `add_background_group()`:
- `bg` — Background color select (includes "Custom Color" and "Custom Gradient" options)
- `bg_color` — Custom color picker (element_require: `[%bg%]=="custom-color"`)
- `bg_gradient` — Gradient picker (element_require: `[%bg%]=="custom-gradient"`)
- `bg_on_text` — Background on text checkbox (element_require: `[%bg%]=="custom-gradient"`)
- `bg_image` — Image picker (omitted if `$include_image = false` or `$field_overwrites['image'] = false`)
- `bg_image_xy` — Background position picker (same omit conditions as above)

**`$field_overwrites`** — keyed per sub-component, merged on top of `$overwrite`. Valid keys:

| Key | Targets | Pass `false` to omit |
|---|---|---|
| `'color'` | `bg_color` custom color picker | Yes |
| `'gradient'` | `bg_gradient` + `bg_on_text` | Yes |
| `'image'` | all `bg_image*` fields | Yes |

```php
->add_background_group( '', [ 'group' => 'styles' ], true, [
    'color' => [ 'default' => '#ff0000' ],
    'image' => false,  // omit image picker
] )
```

**Important:** The prefix parameter does NOT include 'bg' — it's added internally. So:
- `add_background_group()` creates fields `bg`, `bg_color`, `bg_gradient`, etc.
- `add_background_group( 'card_' )` creates fields `card_bg`, `card_bg_color`, `card_bg_gradient`, etc.

### `add_display_group( $prefix = '', $overwrite = [] )`

Creates 1 field with default `group: 'wrapper-styles'`:
- `{$prefix}display` — Display select with `device_type: 'Mobile'`

### `add_responsive_display_group( $prefix = '', $overwrite = [] )`

Creates 3 fields with default `group: 'wrapper-styles'`:
- `{$prefix}display` — Mobile with `device_type: 'Mobile'`
- `{$prefix}display_md` — Tablet with `device_type: 'Tablet'`
- `{$prefix}display_lg` — Desktop with `device_type: 'Desktop'`

### `add_typography_group( $prefix = '', $overwrite = [], $field_overwrites = [] )`

Creates 12 fields with default `group: 'typography'`:
- `{$prefix}text_color` — Text color select (includes "Custom color" option)
- `{$prefix}text_color_custom` — Custom color picker (element_require: `[%{$prefix}text_color%]=="custom-color"`)
- `{$prefix}font_size` — Font size select (includes "Custom size" option)
- `{$prefix}font_size_custom` — Custom size number input (element_require: `[%{$prefix}font_size%]=="custom"`)
- `{$prefix}font_weight` — Font weight select
- `{$prefix}font_case` — Letter case select
- `{$prefix}font_italic` — Italic select
- `{$prefix}font_line_height` — Line height number input
- `{$prefix}text_justify` — Text justify checkbox
- `{$prefix}text_align` — Text align select, Mobile (element_require: `[%{$prefix}text_justify%]==""`)
- `{$prefix}text_align_md` — Text align select, Tablet (element_require: `[%{$prefix}text_justify%]==""`)
- `{$prefix}text_align_lg` — Text align select, Desktop (element_require: `[%{$prefix}text_justify%]==""`)

**`$overwrite`** — global baseline applied to every field (use for `group`, `desc_tip`, etc.).

**`$field_overwrites`** — keyed per sub-component, merged on top of `$overwrite`. Pass `false` as the value to omit that sub-field entirely. Valid keys:

| Key | Targets | Pass `false` to omit |
|---|---|---|
| `'color'` | `text_color` + `text_color_custom` | Yes |
| `'font_size'` | `font_size` + `font_size_custom` | Yes |
| `'font_weight'` | `font_weight` | Yes |
| `'font_case'` | `font_case` | Yes |
| `'font_italic'` | `font_italic` | Yes |
| `'line_height'` | `font_line_height` | Yes |
| `'text_justify'` | `text_justify` | Yes — `text_align` fields lose their `element_require` condition |
| `'text_align'` | `text_align`, `text_align_md`, `text_align_lg` | Yes |

```php
// Set defaults
->add_typography_group( 'num_', [ 'group' => 'typography' ], [
    'font_size' => [ 'default' => 'h2' ],
    'color'     => [ 'default' => 'primary' ],
    'text_align'=> [ 'default' => 'text-center' ],
] )

// Omit font size and line height
->add_typography_group( '', [], [
    'font_size'   => false,
    'line_height' => false,
] )
```

**Example:** `add_typography_group( 'title_' )` creates fields: `title_text_color`, `title_text_color_custom`, `title_font_size`, `title_font_size_custom`, etc.

### `add_colors_group( $prefix = '', $overwrite = [] )`

Creates 2 fields with default `group: 'typography'`:
- `{$prefix}text_color` — Text color select
- `{$prefix}text_color_custom` — Custom color picker

### `add_position( $prefix = '', $overwrite = [] )`

Creates 1 field with default `group: 'wrapper-styles'`:
- `{$prefix}position` — Position class select (static/relative/absolute/fixed/sticky)

### `add_layout_group( $prefix = '', $overwrite = [] )`

Creates 2 fields with default `group: 'wrapper-styles'`:
- `{$prefix}container` — Container width select
- `{$prefix}position` — Position class select

### `add_sticky_offset_group( $prefix = '', $overwrite = [] )`

Creates 6 fields with default `group: 'wrapper-styles'`, a top and a bottom offset for each screen size, shown one pair at a time behind the device switcher (element_require: `[%position%]=="position-sticky" || [%position%]=="sticky-top"`):
- `{$prefix}sticky_offset_top`, `{$prefix}sticky_offset_bottom`: mobile and up
- `{$prefix}sticky_offset_top_md`, `{$prefix}sticky_offset_bottom_md`: tablet, 768px and up
- `{$prefix}sticky_offset_top_lg`, `{$prefix}sticky_offset_bottom_lg`: desktop, 992px and up

A screen with no value uses the next smaller one that has a value. The offset is usually the height of a sticky header above, which differs per screen. A value saved before the per-screen fields existed is the mobile value, so it still applies at every width.

`sd_build_aui_styles()` prints the mobile value as a plain `top` or `bottom` and the larger ones as custom properties (`--aui-sticky-top-md`, `--aui-sticky-top-lg`, `--aui-sticky-bottom-md`, `--aui-sticky-bottom-lg`), because an inline style cannot hold a media query. The AyeCode UI stylesheet has the rules that apply them. When a top offset has a tablet or desktop value, the mobile value is also printed as `--aui-sticky-top` and those rules add the admin toolbar height to the top offset from 601px up. A block with only the single mobile value prints exactly what it always did and gets no toolbar correction.

Works with both the standard `add_position()` value (`position-sticky` renders as `sticky`) and blocks that store `sticky-top` directly (e.g. navbars). No element_require override is needed for either case.

### `add_icon_group( $prefix = '', $overwrite = [], $field_overwrites = [] )`

Creates 5 fields with default `group: 'icon'`. Use it for any icon a block prints beside text:
- `{$prefix}icon_class` - Icon class text input with icon picker. It takes no dynamic data tags unless the block asks: pass `'dynamic_data' => true` for the field and call `render_dynamic_fields()` first in `output()`
- `{$prefix}icon_position` - Start or End of the text
- `{$prefix}icon_size` - "Same as text" or one of the text font sizes (`fs-xs` to `fs-1`)
- `{$prefix}icon_gap` - Space between the icon and the text: Default, None, 1 to 5
- `{$prefix}icon_color` - "Same as text" or a theme color

The four settings beside the icon only show once an icon is chosen. Size, gap and color have no
custom value on purpose: an icon is sized and colored the way text is.

```php
// Every setting
->add_icon_group()

// A second icon on the block, in its own panel, with a wider default gap and no color
->add_icon_group( 'btn_', [ 'group' => 'button' ], [ 'gap' => [ 'default' => '2' ], 'color' => false ] )
```

A block whose icon comes from somewhere else (a custom field's own icon) can drop the icon field or
keep it as an override, and pass `'element_require' => ''` on size, gap and color so they show
without it:

```php
->add_icon_group( '', [], [
    'position' => false,
    'size'     => [ 'element_require' => '' ],
    'gap'      => [ 'element_require' => '' ],
    'color'    => [ 'element_require' => '' ],
] )
```

Print it with the AyeCode UI component, never by hand:

```php
$html = aui()->icon_text( sd_get_icon_args( $args ) + [ 'text' => $label ] );
// prefixed copy
$html = aui()->icon_text( sd_get_icon_args( $args, 'btn_' ) + [ 'text' => $label ] );
```

`aui()->icon_text()` returns the icon and the text with one margin class on the icon for the gap
(`me-1` by default, `ms-*` when the icon is at the end) and no wrapper. Do not add `fa-fw`, `fa-lg`,
`me-*` or a color class to the icon name yourself, and do not put the icon in a flex container to
center it: an inline icon sits on the text by its own vertical alignment, a flex item is centered on
the line box and sits low. `text` is escaped for you; pass markup as `content` and escape it yourself.
A size typed into the icon name (`fas fa-heart fa-lg`) still works for content saved that way.

### `add_visibility_conditions( $prefix = '', $overwrite = [] )`

Creates 1 field with default `group: 'visibility-conditions'`:
- `{$prefix}visibility_conditions` — Block visibility conditions UI

### `add_advanced_group( $prefix = '', $overwrite = [] )`

Creates 2 fields with default `group: 'advanced'`:
- `{$prefix}css_class` — Additional CSS class(es) text input
- `{$prefix}metadata_name` — Custom block name text input

### `add_class_and_anchor( $prefix = '', $overwrite = [] )`

Creates 3 fields with default `group: 'advanced'`:
- `{$prefix}css_class` — Additional CSS class(es) text input
- `{$prefix}anchor` — HTML anchor ID text input
- `{$prefix}metadata_name` — Custom block name text input

---

## Complete Field Definition Properties

Every field passed to `add_field()` supports these properties:

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `type` | string | **Yes** | Field type (see Field Types below) |
| `title` | string | **Yes** | Label displayed for the field |
| `group` | string | **Yes** | Must match a group `id` in `block_group_tabs` |
| `default` | mixed | No | Default value |
| `desc` | string | No | Help text / description |
| `desc_tip` | bool | No | Show description as tooltip (`true`) or inline (`false`) |
| `placeholder` | string | No | Input placeholder text |
| `options` | array or callable | No | For `select`/`checkbox`: `value => label` pairs. Supports optgroups (nested arrays). A callable returning the array is called once, only when a settings form can be shown; see **Option lists that cost something** below |
| `rows` | int | No | For `textarea`: number of rows |
| `value` | string | No | For `checkbox`: the checked-value (e.g., `'1'`) |
| `multiple` | bool | No | For `select`: allow multiple selections |
| `custom_attributes` | array | No | HTML attributes: `['min' => 0, 'max' => 100, 'step' => 5]` |
| `element_require` | string | No | Conditional display expression (see below) |
| `depends_on` | array | No | Dependent field configuration for REST API population (see Dependent Fields) |
| `device_type` | string | No | Responsive breakpoint label: `'Mobile'`, `'Tablet'`, `'Desktop'` |
| `dynamic_data` | bool, string or array | No | Allow dynamic data tags. The block must then call `$args = $this->render_dynamic_fields( $args );` as the first line of `output()`, before any other data is put into `$args`, or the tag prints as typed. `true` offers every tag; `'url'` or `[ 'text', 'url' ]` limits the picker to tags that give those kinds of value (`text`, `html`, `url`, `number`). On a `number` field the picker only offers number tags and the tag replaces the input. See `docs/dev/features/dynamic-data.md` |
| `status` | string | No | For `notice` type only: alert colour — `'info'`, `'warning'`, `'error'`, `'success'` |
| `tab` | array | No | Embed a tab pane boundary within a field's config. Open: `['title' => ..., 'key' => ..., 'tabs_open' => true, 'open' => true, 'class' => ...]`. Close pane: `['close' => true]`. Close pane + container: `['close' => true, 'tabs_close' => true]` |
| `advanced` | bool | No | Mark as advanced option (legacy, prefer `group` instead) |

### `element_require` Syntax

Conditional display logic, evaluated the same way in the block editor, the shortcode builder and the classic widget form:

```php
'element_require' => '[%field_name%]=="value"'          // Show when field equals "value"
'element_require' => '[%field_name%]!="value"'          // Show when field does not equal "value"
'element_require' => '[%field_name%]!=""'               // Show when field is set
'element_require' => '[%field_name%]==""'               // Show when field is empty
'element_require' => '[%field_name%]'                   // Show when field is truthy
'element_require' => '[%checkbox_name%:checked]'        // Show when a checkbox is on
'element_require' => '![%checkbox_name%:checked]'       // Show when a checkbox is off
'element_require' => '[%a%]=="x" && ([%b%]=="y" || [%b%]=="z")' // && binds tighter than ||, brackets group
```

- Comparisons are loose, so a checkbox passes `=="1"` and `:checked` whether it arrives as a boolean (block editor) or a `"1"` input (shortcode builder). `:checked` reads best.
- `<`, `>`, `<=` and `>=` compare numbers. Quote strings with either quote style.
- `!` negates the term or bracket group after it.
- A term the parser cannot read is skipped rather than hiding the field, so a typo shows the field instead of losing it.
- When a field group takes an `element_require` override, it is wrapped in brackets and joined to each field's own test with `&&`.

The block editor parser is `parseLegacyRequireString()` in `assets/js/super-duper-block-editor.js`. `src/Ai/RequireExpression.php` is its PHP port for the AI schema, and `tests/ai/test-require-expression.php` holds the parity cases.

### Dependent Fields (`depends_on`)

Populate field options via REST API when a parent field changes:

```php
'parent_field' => array(
    'type'    => 'select',
    'title'   => __( 'Post Type', 'textdomain' ),
    'options' => array( 'post' => 'Posts', 'page' => 'Pages' ),
    'group'   => 'content',
),
'dependent_field' => array(
    'type'  => 'select',
    'title' => __( 'Category', 'textdomain' ),
    'group' => 'content',
    'depends_on' => array(
        'attribute'  => 'parent_field',                                  // Parent field name
        'fetch_type' => 'rest',                                          // Only 'rest' supported
        'rest_path'  => '/wp/v2/{parent_field}category/?per_page=100',  // {field} replaced with parent value
        'cache_key'  => 'taxonomy',                                      // Optional: custom cache key prefix
        'map_response' => 'default',                                     // Optional: response mapping format
        'default_option' => array(                                       // Optional: first option in dropdown
            'label' => __( 'All Categories', 'textdomain' ),
            'value' => '0',
        ),
    ),
),
```

---


### Option lists that cost something

A visitor's page compiles every rendered block's arguments once to read the defaults. It never shows a select, so an option list built from a query (every page on the site, every template part, the terms of a post type, the custom field keys) is wasted work on every page. Give the field a callable instead of the array:

```php
->add_field( 'tmpl_part', [
	'type'    => 'select',
	'title'   => __( 'Template part', 'my-plugin' ),
	'options' => 'my_plugin_template_part_options',          // a function name
	// or a closure, for a method or a bound value:
	// 'options' => fn() => $this->template_part_options(),
	// 'options' => static fn() => my_plugin_category_options( $post_type ),
	'group'   => 'content',
] )
```

The framework calls it once in `get_arguments()`, after `set_arguments()` returns, and only when the request can show a form (wp-admin, AJAX, REST, JSON, a builder preview, WP-CLI). On a visitor's page the field gets an empty array and the callable never runs. Everything that reads the arguments, including the `wp_super_duper_arguments` filter, always sees an array. A plain array keeps working as before and is never treated as a callable, so give a method as a closure, not as a `[ $this, 'method' ]` array. A string is treated as a callable only when a function of that name exists.

## Complete Field Types Reference

| Type | Widget Form | Gutenberg | Notes |
|------|-------------|-----------|-------|
| `text` | Text input | Text control | |
| `number` | Number input | Number control | Use `custom_attributes` for `min`, `max`, `step` |
| `select` | `<select>` | Dropdown | `options` required. Supports optgroups and `multiple` |
| `checkbox` | Checkbox | Toggle | Saved as `'1'` / `''`. Use `value` key for checked value |
| `textarea` | `<textarea>` | Textarea | Use `rows` for height |
| `color` | Color input | Color picker | HTML native color input in widget form |
| `range` | — | Range slider | Gutenberg only |
| `gradient` | — | Gradient picker | Gutenberg only |
| `image` | — | Image picker | Returns attachment URL |
| `image_xy` | — | Position picker | Used alongside an `image` field for background-position |
| `hidden` | Hidden input | — | No UI rendered, value stored in attributes |
| `notice` | — | Info panel | Informational text only, no saved value |
| `visibility_conditions` | — | Custom UI | Powers the block visibility conditions feature |
| `rest` | — | Dependent dropdown | Populated via REST API (use `depends_on` instead) |
| `media` | — | Media library | WordPress media picker |

---

## Static Field Classes — Direct Access

All `BlockArguments` methods delegate to these static classes. Use them directly when you need individual fields:

```php
use AyeCode\SuperDuper\Fields\SpacingFields;
use AyeCode\SuperDuper\Fields\StyleFields;
use AyeCode\SuperDuper\Fields\TypographyFields;
use AyeCode\SuperDuper\Fields\LayoutFields;
use AyeCode\SuperDuper\Fields\CommonFields;
use AyeCode\SuperDuper\Fields\FlexFields;
use AyeCode\SuperDuper\Fields\ShapeFields;
use AyeCode\SuperDuper\Helpers\ColorOptions;

// Example: Single field
$mt_field = SpacingFields::margin( 'top', [ 'group' => 'spacing', 'default' => '3' ] );

// Example: Group of fields
$border_fields = StyleFields::border_group( '', [ 'group' => 'wrapper-styles' ] );

// Add to BlockArguments
return ( new BlockArguments() )
    ->add_field( 'mt', $mt_field )
    ->add_fields( $border_fields )
    ->get();
```

### SpacingFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `margin()` | `margin( string $side, array $overwrite = [], bool $include_negatives = true )` | Single margin field (`mt`/`mr`/`mb`/`ml`) |
| `padding()` | `padding( string $side, array $overwrite = [] )` | Single padding field (`pt`/`pr`/`pb`/`pl`) |
| `margin_group()` | `margin_group( array $overwrite = [], bool $include_negatives = true )` | All four margin fields |
| `padding_group()` | `padding_group( array $overwrite = [] )` | All four padding fields |

`$side`: `'top'`, `'right'`, `'bottom'`, `'left'`

### StyleFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `border_show()` | `border_show( array $overwrite = [] )` | Border color select (no element_require — this is the trigger field) |
| `border_style()` | `border_style( array $overwrite = [] )` | Border show/sides select (full/top/bottom/…) — default element_require: `([%border%]&&[%border%]!="0")` |
| `border_width()` | `border_width( array $overwrite = [] )` | Border width select — default element_require: `([%border%]&&[%border%]!="0")` |
| `border_opacity()` | `border_opacity( array $overwrite = [] )` | Border opacity select — default element_require: `([%border%]&&[%border%]!="0")` |
| `border_radius()` | `border_radius( array $overwrite = [] )` | Border radius type select — default element_require: `([%border%]&&[%border%]!="0")` |
| `border_radius_size()` | `border_radius_size( array $overwrite = [] )` | Border radius size select — default element_require: `([%border%]&&[%border%]!="0")` |
| `border_group()` | `border_group( string $prefix = '', array $overwrite = [] )` | All border fields (color/type/width/opacity/radius) |
| `shadow()` | `shadow( array $overwrite = [] )` | Box shadow select |
| `background()` | `background( array $overwrite = [] )` | Single background color select |
| `background_group()` | `background_group( string $prefix = 'bg', array $overwrite = [], array $field_overwrites = [], bool $include_button_colors = false )` | Background color + custom color + gradient + image. `$field_overwrites` keys: `'color'`, `'gradient'`, `'image'` (pass `false` to omit) |
| `display()` | `display( array $overwrite = [] )` | Display select (pass `'device_type'` for responsive) |
| `opacity()` | `opacity( array $overwrite = [] )` | Opacity select |
| `hover_animation()` | `hover_animation( array $overwrite = [] )` | Hover animation multi-select |
| `entrance_animation()` | `entrance_animation( array $overwrite = [] )` | Entrance animation select (fade, fade up/down/start/end, zoom in) |
| `entrance_delay()` | `entrance_delay( array $overwrite = [] )` | Entrance delay select, shown once an animation is chosen |
| `hover_icon_animation()` | `hover_icon_animation( array $overwrite = [] )` | Hover icon animation select |
| `zindex()` | `zindex( array $overwrite = [] )` | Z-index select |
| `overflow()` | `overflow( array $overwrite = [] )` | Overflow select |
| `scrollbars()` | `scrollbars( array $overwrite = [] )` | Scrollbar style select |
| `color_mode()` | `color_mode( array $overwrite = [] )` | Bootstrap color mode select (Inherit, Light, Dark), output as a `data-bs-theme` attribute |

Pass `false` as a value in `$field_overwrites` to omit that sub-field: `background_group( 'bg', [], [ 'image' => false ] )`.

### TypographyFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `font_size()` | `font_size( array $overwrite = [] )` | Font size select (no custom option) |
| `font_size_custom()` | `font_size_custom( array $overwrite = [] )` | Custom font size number input |
| `font_weight()` | `font_weight( array $overwrite = [] )` | Font weight / appearance select |
| `font_case()` | `font_case( array $overwrite = [] )` | Letter case (text-transform) select |
| `font_italic()` | `font_italic( array $overwrite = [] )` | Font italic select |
| `line_height()` | `line_height( array $overwrite = [] )` | Line height number input |
| `text_justify()` | `text_justify( array $overwrite = [] )` | Text justify checkbox |
| `text_align()` | `text_align( array $overwrite = [] )` | Text align select (pass `'device_type'` for responsive) |
| `text_color()` | `text_color( array $overwrite = [] )` | Text color select (no custom option) |
| `text_color_custom()` | `text_color_custom( array $overwrite = [] )` | Custom color picker |
| `font_size_group()` | `font_size_group( string $prefix = 'font_size', array $overwrite = [], $overwrite_custom = [] )` | Font size + custom size (auto-wired `element_require`). Pass `false` for `$overwrite_custom` to omit the custom field |
| `text_align_group()` | `text_align_group( string $prefix = 'text_align', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive text align |
| `text_color_group()` | `text_color_group( string $prefix = 'text_color', array $overwrite = [], $overwrite_custom = [] )` | Text color + custom color (auto-wired `element_require`). Pass `false` for `$overwrite_custom` to omit the custom field |

### LayoutFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `container()` | `container( array $overwrite = [] )` | Container width / type select |
| `position()` | `position( array $overwrite = [] )` | Position class select. Standard option values: `''`, `'position-static'`, `'position-relative'`, `'position-absolute'`, `'position-fixed'`, `'position-sticky'`, `'fixed-top'`, `'fixed-bottom'`, `'sticky-top'`. Use a custom `add_field('position', ...)` only when the required subset or labels differ from these. |
| `sticky_offset()` | `sticky_offset( string $side, array $overwrite = [] )` | Sticky offset number (`$side`: `'top'` or `'bottom'`) |
| `col()` | `col( array $overwrite = [] )` | Bootstrap column width select |
| `row_cols()` | `row_cols( array $overwrite = [] )` | Row columns select |
| `absolute_position()` | `absolute_position( array $overwrite = [] )` | Absolute position select |
| `width()` | `width( array $overwrite = [] )` | Width select (pass `'device_type'` for responsive) |
| `height()` | `height( array $overwrite = [] )` | Height select (pass `'device_type'` for responsive) |
| `max_height()` | `max_height( array $overwrite = [] )` | Max-height text input |

### CommonFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `css_class()` | `css_class( array $overwrite = [] )` | Additional CSS class(es) text input |
| `anchor()` | `anchor( array $overwrite = [] )` | HTML anchor ID text input |
| `metadata_name()` | `metadata_name( array $overwrite = [] )` | Custom block name text input |
| `visibility_conditions()` | `visibility_conditions( array $overwrite = [] )` | Block visibility conditions UI field |
| `hidden()` | `hidden( array $overwrite = [] )` | Generic hidden input (no UI) |
| `style_id()` | `style_id( array $overwrite = [] )` | Hidden field for block style ID (key: `styleid`) |
| `icon_class()` | `icon_class( array $overwrite = [] )` | Icon class text input with picker (key: `icon_class`) |
| `icon_position()` | `icon_position( array $overwrite = [] )` | Icon position select (key: `icon_position`) |
| `new_window()` | `new_window( array $overwrite = [] )` | Open in new window checkbox |
| `nofollow()` | `nofollow( array $overwrite = [] )` | Add nofollow checkbox |
| `attributes()` | `attributes( array $overwrite = [] )` | Custom HTML attributes text input |
| `title_tag()` | `title_tag( array $overwrite = [] )` | Title HTML tag select (h1–h6) |
| `html_tag()` | `html_tag( array $overwrite = [] )` | HTML wrapper element select |
| `title_group()` | `title_group()` | Full title configuration set |

### FlexFields Methods

All methods accept `'device_type'` in `$overwrite` for responsive variants.

| Method | Signature | Returns |
|--------|-----------|---------|
| `align_items()` | `align_items( array $overwrite = [] )` | Align items select |
| `justify_content()` | `justify_content( array $overwrite = [] )` | Justify content select |
| `align_self()` | `align_self( array $overwrite = [] )` | Align self select |
| `order()` | `order( array $overwrite = [] )` | Flex order select |
| `flex_wrap()` | `flex_wrap( array $overwrite = [] )` | Flex wrap select |
| `float()` | `float( array $overwrite = [] )` | Float select |
| `align_items_group()` | `align_items_group( string $prefix = 'flex_align_items', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |
| `justify_content_group()` | `justify_content_group( string $prefix = 'flex_justify_content', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |
| `align_self_group()` | `align_self_group( string $prefix = 'flex_align_self', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |
| `order_group()` | `order_group( string $prefix = 'flex_order', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |
| `flex_wrap_group()` | `flex_wrap_group( string $prefix = 'flex_wrap', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |
| `float_group()` | `float_group( string $prefix = 'float', array $overwrite = [] )` | Mobile/Tablet/Desktop responsive |

### ShapeFields Methods

| Method | Signature | Returns |
|--------|-----------|---------|
| `divider_group()` | `divider_group( string $prefix = 'sd', array $overwrite = [], $overwrite_color = [], $overwrite_width = [], $overwrite_image = [] )` | All shape-divider field definitions |

### Color Options — `ayecode_get_sd_colors()` (recommended)

Returns a flat or grouped option array for use as a field's `options` key.

```php
// In a field definition:
'options' => ayecode_get_sd_colors( [ 'none', 'core', 'outline', 'outline_btn_text', 'branding' ] ),

// Grouped (for select2 optgroups):
'options' => ayecode_get_sd_colors( [ 'core', 'outline', 'branding' ], false ),
```

**Signature:** `ayecode_get_sd_colors( array $types = ['core'], bool $flatten = true ): array`

**`$types` options:**

| Type slug | What it adds |
|---|---|
| `'none'` | Prepends `'' => 'None'` (empty/reset option) |
| `'transparent'` | Prepends `'transparent'` |
| `'core'` | Standard Bootstrap colors: primary, secondary, success, danger, warning, info, light, dark, black, white |
| `'subtle'` | Subtle variants that adapt to dark mode (primary-subtle, body, etc.) |
| `'emphasis'` | Emphasis text colors that adapt to dark mode |
| `'outline'` | Outline variants (button use only unless combined with `outline_btn_text`) |
| `'outline_btn_text'` | Appends "(button only)" suffix to outline labels |
| `'branding'` | Social/brand colors: Facebook, Twitter, Instagram, LinkedIn, YouTube, etc. |

**Migration from `sd_aui_colors()`:**

| Legacy `sd_aui_colors()` call | Modern `ayecode_get_sd_colors()` |
|---|---|
| `sd_aui_colors()` | `ayecode_get_sd_colors()` |
| `sd_aui_colors( false, true )` | `ayecode_get_sd_colors( ['core', 'outline'] )` |
| `sd_aui_colors( false, true, true )` | `ayecode_get_sd_colors( ['core', 'outline', 'outline_btn_text'] )` |
| `sd_aui_colors( true, true, true )` | `ayecode_get_sd_colors( ['core', 'outline', 'outline_btn_text', 'branding'] )` |
| `sd_aui_colors( true, true, true, true )` | `ayecode_get_sd_colors( ['core', 'outline', 'outline_btn_text', 'subtle', 'branding'] )` |
| `sd_aui_colors( false, false, false, false, true )` | `ayecode_get_sd_colors( ['core', 'subtle'] )` |
| `sd_aui_colors( false, false, false, false, false, true )` | `ayecode_get_sd_colors( ['core', 'emphasis'] )` |

`'core'` is always the baseline. Add `'none'` to prepend a blank option. `$flatten = true` is the default (matches the old function's always-flat output). The underlying class is `ColorOptions::aui()` — use that directly for grouped/unflattened results or to avoid the global function.

Filters: `sd_get_aui_colors` (grouped result), `sd_get_aui_colors_flat` (flat result).

---

### CarouselFields Methods

| Method | Description |
|---|---|
| `CarouselFields::group( $prefix = '', $overwrite = [] )` | The standard carousel settings: arrows with an offset, dots, autoplay, loop, move by, per view per device, gap, items per column, peek, peek on both sides, speed. See `fields.md`. |
| `CarouselFields::args( $instance, $prefix = '', $per_view = 1 )` | Saved values to `aui()->carousel()` args. |
| `CarouselFields::stack( $slides, $instance, $prefix = '' )` | Groups slides into stacked columns when items per column is above one. |

## Block Output Modes

### Mode 1 — `block-output` Array (Auto-Compiled)

Simplest approach for presentational blocks with no rich interactions.

```php
'block-output' => array(
    array(
        'element'       => 'BlocksProps',         // wraps with useBlockProps
        'inner_element' => 'p',                   // inner HTML tag
        'blockProps'    => array(
            'className' => '[%WrapClass%]',       // [%WrapClass%] = full AUI class string
        ),
        'content' => 'Hello: [%title%]',          // [%attr_name%] = attribute value
    ),
),
'block-wrap' => '',
```

**Use when:** Block is purely presentational, no RichText, no InnerBlocks, no custom toolbar.

**Advanced `block-output` attribute syntax**

Every key in an element definition follows these rules:

| Key form | Example | Meaning |
|---|---|---|
| Plain key | `'type' => 'button'` | Literal HTML attribute value |
| `if_` prefix | `'if_className' => 'expr'` | JavaScript expression evaluated at block render time |
| `"quoted-key"` | `'"data-bs-toggle"' => 'collapse'` | Literal attribute whose name contains hyphens |
| `if_"quoted-key"` | `'if_"data-bs-target"' => '"#"+props.attributes.anchor'` | JS expression for a hyphenated attribute name |
| `if_x` | `'if_x' => 'props.setAttributes({foo:"bar"})'` | Execute a JS side-effect expression (no attribute created) |
| `if_content` | `'if_content' => 'props.attributes.text'` | JS expression for the element's text content |

**Nesting:** Child arrays within an element definition become child elements:

```php
array(
    'element'    => 'div',
    'className'  => 'accordion-item',
    array(
        'element'   => 'h2',
        'className' => 'accordion-header',
        array(
            'element'             => 'button',
            'if_className'        => 'props.attributes.state === "closed" ? "accordion-button collapsed" : "accordion-button"',
            '"data-bs-toggle"'    => 'collapse',
            'if_"data-bs-target"' => '"#collapse-"+props.attributes.anchor',
            'if_content'          => 'props.attributes.text',
        ),
    ),
),
```

**`innerBlocksProps` element** (nested block InnerBlocks container):

```php
array(
    'element'          => 'innerBlocksProps',
    'blockProps'       => array(
        'if_className' => '"my-container " + [%WrapClass%]',
        'style'        => '{[%WrapStyle%]}',
    ),
    'innerBlocksProps' => array(
        'orientation' => 'vertical',
        'if_template' => "[
            ['namespace/child-block', {text:'Item 1', anchor:'item-1'}],
            ['namespace/child-block', {text:'Item 2', anchor:'item-2'}],
        ]",
    ),
),
```

### Mode 2 — Custom `block-edit-return` / `block-save-return` JS

Provide raw JavaScript expression strings in constructor options.

```php
'block-edit-return' => "
    wp.element.createElement(
        'div',
        wp.blockEditor.useBlockProps({
            className: sd_build_aui_class(props.attributes),
            style: sd_build_aui_styles(props.attributes)
        }),
        el(wp.blockEditor.RichText, {
            tagName: 'span',
            value: props.attributes.text,
            onChange: (text) => props.setAttributes({ text }),
            placeholder: __('Enter text...')
        })
    )
",
'block-save-return' => "
    wp.element.createElement(
        'div',
        wp.blockEditor.useBlockProps.save({
            className: sd_build_aui_class(props.attributes),
            style: sd_build_aui_styles(props.attributes)
        }),
        el(wp.blockEditor.RichText.Content, {
            tagName: 'span',
            value: props.attributes.text
        })
    )
",
'block-wrap' => '',
```

**Available in `block-edit-return`:**
- `props`, `props.attributes`, `props.setAttributes`
- `el` (alias for `wp.element.createElement`)
- `wp.blockEditor.useBlockProps`, `wp.blockEditor.RichText`, `wp.blockEditor.InnerBlocks`, `wp.blockEditor.BlockControls`, `wp.blockEditor.InspectorControls`
- `__` (`wp.i18n.__`)
- `sd_build_aui_class(attrs)`, `sd_build_aui_styles(attrs)`
- `window.sdBlockFunctions.*` (helpers from `block_global_js()`)

**Available in `block-save-return`:**
Same except no `setAttributes`, use `useBlockProps.save()` and `RichText.Content`.

**Use when:** Block needs RichText, InnerBlocks, or custom toolbar controls.

### Mode 3 — PHP Dynamic Output (Server-Side Render)

**Do not** set `block-output`, `block-edit-return`, or `block-save-return`. The block is rendered entirely by the `output()` PHP method.

```php
'block-wrap' => 'div',   // optional wrapper; '' for none
```

```php
public function output( $args = array(), $widget_args = array(), $content = '' ): string {
    $args = wp_parse_args( $args, array(
        'title'      => '',
        'show_count' => '',
    ) );

    if ( empty( $args['title'] ) && ! $this->is_preview() ) {
        return '';
    }

    return '<div ' . sd_build_aui_wrapper_attrs( $args ) . '><h2>' . esc_html( $args['title'] ) . '</h2></div>';
}
```

**Guidelines:**
- Always `wp_parse_args()` with full defaults
- Use `$this->is_preview()` to detect block editor context
- Never echo — always return a string
- Use `sd_build_aui_wrapper_attrs( $args, $extra_classes )` for the wrapper's class and style attributes (see below)
- Public-facing icons: `ayecode_get_icon( 'fa-name' )` — never raw `<i>` tags (raw `<i>` tags are fine in wp-admin only)
- Escape all output: `esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()`
- `$content` holds InnerBlocks content for nested blocks

**Use when:** Block queries the database, reads user/post context, or generates dynamic markup (most data-driven blocks).

**Output attribute helpers**

The settings a block inherits (margins, colors, display, border, typography, background and so on) are turned into HTML by one family of global functions. Use them instead of assembling the attribute yourself:

| Function | Returns |
|---|---|
| `sd_build_aui_wrapper_attrs( $args, $extra_classes = '' )` | `class="..." style="..." ` for the wrapper element. Either attribute is left out when empty. |
| `sd_build_aui_class_attr( $args, $extra_classes = '' )` | `class="..." ` or nothing. Every token is sanitized. |
| `sd_build_aui_style_attr( $args )` | `style="..." ` or nothing. Validated and escaped. |
| `sd_build_attributes_string_escaped( $args )` | `key="value" ` pairs from the `custom`, `new_window` and `nofollow` settings, for the link or inner element. |
| `sd_build_aui_class( $args )` | The bare class string, when you need to merge it into something else. |
| `sd_build_aui_styles( $args )` | The bare style value, already escaped for a double-quoted attribute. |

All of them share one spacing convention: no leading space, a trailing space when there is output, so they drop straight into an opening tag:

```php
$html  = '<figure ' . sd_build_aui_wrapper_attrs( $args, 'overflow-hidden' ) . '>';
$html .= '<a href="' . esc_url( $url ) . '" ' . sd_build_attributes_string_escaped( $args ) . '>';
```

Rules:

- Never pass the output of `sd_build_aui_styles()` or `sd_build_aui_style_attr()` through `sd_sanitize_html_classes()` or any other sanitizer. The class sanitizer strips `:` and `;`, which turns `font-size:2rem;` into `font-size2rem` and silently kills every style setting on the block.
- Test the style string, not the class string, when deciding whether to print a style attribute. Better still, let `sd_build_aui_style_attr()` decide.
- Free-text style values (`bg_color`, `bg_gradient`, `bg_image`, `text_color_custom`, `font_line_height`, `max_height`) are validated as CSS inside the builder. A value that is not a color, gradient, URL or length is dropped. Do not read those args and print them yourself.
- The PHP and JS builders (`sd_build_aui_class`, `sd_build_aui_styles`) are a matched pair. The `*_attr` helpers exist only in PHP, because the JS side returns props objects, not markup.

Full signatures, the settings each builder reads and the validation rules are in [Global Helper Functions](global-functions.md#output-attributes).


### `block_global_js()` Method

Optional method for injecting global JS helpers for the editor.

**Always wrap the JS in `<script>` tags** — this enables IDE syntax highlighting and autocomplete. The tags are stripped at runtime by `str_replace()`:

```php
public function block_global_js(): string {
    ob_start();
    ?>
    <script>
    function my_helper(attrs) { return attrs.some_field || ''; }
    window.sdBlockFunctions.my_helper = my_helper;
    </script>
    <?php
    return str_replace( [ '<script>', '</script>' ], '', ob_get_clean() );
}
```

---

## Assets — Scripts and Styles

**The plugin registers the handles. The block overrides `enqueue_scripts()`. The framework calls it only when the block has actually rendered.**

That is the whole rule. Assets load on pages where the block appears, and nowhere else.

```php
public function enqueue_scripts() {
    wp_enqueue_script( 'my-plugin-frontend' );

    wp_add_inline_script(
        'my-plugin-frontend',
        'var myBlockL10n = ' . wp_json_encode( $this->l10n() ) . ';',
        'before'
    );

    wp_add_inline_script( 'my-plugin-frontend', $this->my_js() );
}
```

Registering the handle itself is the plugin's job, done once in its own asset bootstrap — not in a block.

### Do not

| | Why |
|---|---|
| Anything asset-related in `__construct()` | In widget mode the class is built on every page load, so constructor assets load site-wide. It also runs in admin, where frontend assets have no business. |
| `add_action( 'wp_enqueue_scripts', … )` of your own | The framework already does this, at the right moment. Yours will fire at the wrong one — see below. |
| `wp_register_script()` inside a block | Handles belong to the plugin. A block that registers its own cannot be deduplicated or reused. |
| Hardcoded `<script>` / `<link>` tags | Standard WordPress rule — always enqueue. |

### Why the framework owns the timing

Blocks, widgets and shortcodes all render at different points, on either side of `wp_enqueue_scripts`, and **both** failure modes are silent — `wp_add_inline_script()` returns `false` on an unregistered handle and logs nothing.

| Render context | `output()` runs | Doing it by hand |
|---|---|---|
| Block theme template | *before* `wp_enqueue_scripts` | A direct `wp_add_inline_script()` finds no registered handle — dropped |
| Classic theme, `the_content` | *after* it | `add_action( 'wp_enqueue_scripts', … )` attaches to a hook that never fires again — dropped |
| Classic theme, sidebar widget | *after* it, later still | Same |

`enqueue_scripts()` sidesteps all of it: the framework checks whether `wp_enqueue_scripts` has already fired and either calls your method immediately or defers it to priority 20. You never have to know which case you are in.

Two further guarantees, so you do not have to code around them:

- **Called once per block**, keyed by `base_id`, even when the block appears several times on a page or as both a block and a widget. No static guard needed in your class.
- **Skipped when the block produced no output**, and skipped in the block editor preview — that renders over AJAX where there is no footer, so nothing would print anyway.

---

## Output Format Decision Guide

```
Block pulls live data or PHP context  →  Mode 3 (PHP dynamic)
Block is purely presentational/static →  Mode 1 (block-output array)
Block needs RichText / InnerBlocks    →  Mode 2 (custom JS)
Shared JS helpers needed in editor    →  add block_global_js()
```

---

## AyeCode Standards Checklist

- [ ] Method names are `snake_case`; class name is `PascalCase`
- [ ] No `die()` or `exit()` — use `wp_die()` if needed
- [ ] All user-facing strings wrapped in `__()` or `esc_html__()` with correct textdomain
- [ ] `wp_unslash()` before sanitizing any `$_POST`/`$_GET` input
- [ ] AJAX handlers verify nonce + `current_user_can()` before processing
- [ ] Registered with `ayecode_sd_register()`; `output_types` omits `'widget'` unless the block belongs in a sidebar
- [ ] Frontend assets enqueued by overriding `enqueue_scripts()` — never from `__construct()`, never a `wp_enqueue_scripts` hook of your own
- [ ] Public-facing icons use `ayecode_get_icon()`, not raw `<i>` tags
- [ ] No version number bumps during development
- [ ] No global PHP functions — all code inside the class
- [ ] Bootstrap 5.3 utility classes for layout/styling; custom CSS only as last resort
- [ ] `$wpdb->prepare()` for any direct SQL

---

## Common Patterns

### Standard Three-Tab Block with Full Styling

```php
public function set_arguments(): array {
    return ( new BlockArguments() )
        // Content tab
        ->add_field( 'title', [ 'type' => 'text', 'title' => __( 'Title', 'td' ), 'group' => 'content' ] )

        // Styles tab
        ->add_typography_group()
        ->add_background_group()
        ->add_responsive_margins()
        ->add_responsive_paddings()
        ->add_border_group()
        ->add_shadow_group()
        ->add_responsive_display_group()

        // Advanced tab
        ->add_position()
        ->add_sticky_offset_group()
        ->add_visibility_conditions()
        ->add_advanced_group()
        ->get();
}
```

### Custom Field with Conditional Display

```php
->add_field( 'show_icon', [
    'type'    => 'checkbox',
    'title'   => __( 'Show Icon', 'td' ),
    'group'   => 'content',
    'default' => '1',
] )
->add_field( 'icon_class', [
    'type'            => 'text',
    'title'           => __( 'Icon Class', 'td' ),
    'group'           => 'content',
    'element_require' => '[%show_icon%]',  // Only show when show_icon is checked
] )
```

### Dependent Field (Post Type → Category)

```php
->add_field( 'post_type', [
    'type'    => 'select',
    'title'   => __( 'Post Type', 'td' ),
    'options' => [ 'post' => 'Posts', 'page' => 'Pages' ],
    'group'   => 'content',
] )
->add_field( 'category', [
    'type'  => 'select',
    'title' => __( 'Category', 'td' ),
    'group' => 'content',
    'depends_on' => [
        'attribute'  => 'post_type',
        'fetch_type' => 'rest',
        'rest_path'  => '/wp/v2/{post_type}category/?per_page=100',
    ],
] )
```

### Nested Block (Parent + Child)

Parent block accepts only its designated children; child block is locked to its parent:

```php
// Parent constructor options
$options = array(
    'nested-block'   => true,
    'allowed-blocks' => array( 'myplugin/child-block' ),
    'block-wrap'     => '',
    'block-output'   => array(
        array(
            'element'          => 'innerBlocksProps',
            'blockProps'       => array(
                'if_className' => '"my-container " + [%WrapClass%]',
                'style'        => '{[%WrapStyle%]}',
            ),
            'innerBlocksProps' => array(
                'orientation' => 'vertical',
                'if_template' => "[
                    ['myplugin/child-block', {text:'Item 1', anchor:'item-1'}],
                    ['myplugin/child-block', {text:'Item 2', anchor:'item-2'}],
                ]",
            ),
        ),
    ),
    // ...
);

// Child constructor options
$options = array(
    'nested-block'   => true,
    'parent'         => array( 'myplugin/parent-block' ),
    'block-supports' => array( 'anchor' => false, 'customClassName' => false ),
    'block-wrap'     => '',
    // ...
);
```

### Inline Tabs within a Field Group (Normal / Hover)

Use the `tab` key in `$overwrite` to embed tab panes directly inside a group's fields — ideal for Normal/Hover variants without adding standalone tab fields:

```php
use AyeCode\SuperDuper\Fields\StyleFields;
use AyeCode\SuperDuper\Fields\TypographyFields;

// Open tab container + first pane on the first group
->add_fields( StyleFields::background_group( 'link_bg', array(
    'group' => 'button',
    'tab'   => array(
        'title'     => __( 'Normal', 'td' ),
        'key'       => 'btn_normal',
        'tabs_open' => true,   // opens the tab container
        'open'      => true,   // this pane is active by default
        'class'     => 'text-center w-50 d-flex justify-content-center',
    ),
) ) )
->add_field( 'text_color', TypographyFields::text_color( array( 'group' => 'button' ) ) )
->add_field( 'text_color_custom', TypographyFields::text_color_custom( array(
    'group' => 'button',
    'tab'   => array( 'close' => true ),  // close this pane
) ) )

// Open second pane
->add_fields( StyleFields::background_group( 'bg_hover', array(
    'group' => 'button',
    'tab'   => array(
        'title' => __( 'Hover', 'td' ),
        'key'   => 'btn_hover',
        'open'  => true,
        'class' => 'text-center w-50 d-flex justify-content-center',
    ),
) ) )
->add_field( 'text_color_hover', TypographyFields::text_color( array( 'group' => 'button' ) ) )
->add_field( 'text_color_hover_custom', TypographyFields::text_color_custom( array(
    'group' => 'button',
    'tab'   => array( 'close' => true, 'tabs_close' => true ),  // close pane + container
) ) )
```

### Using Static Field Classes Directly

```php
use AyeCode\SuperDuper\Fields\StyleFields;
use AyeCode\SuperDuper\Fields\FlexFields;

public function set_arguments(): array {
    return ( new BlockArguments() )
        ->add_field( 'title', [ 'type' => 'text', 'title' => __( 'Title', 'td' ), 'group' => 'content' ] )
        ->add_fields( FlexFields::justify_content_group( 'flex_justify_content', [ 'group' => 'styles' ] ) )
        ->add_field( 'hover_animation', StyleFields::hover_animation( [ 'group' => 'styles' ] ) )
        ->get();
}
```
