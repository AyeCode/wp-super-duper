# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What This Is

WP Super Duper is a PHP framework/library (composer package `ayecode/wp-super-duper`) that lets a developer define a single class and automatically generate a **WordPress Widget**, a **Shortcode**, and a **Gutenberg Block** — all sharing one arguments configuration.

Current version is defined in `wp-super-duper.php` (plugin header) and `package-loader.php` (`$this_version`). When bumping the version, update both those files plus `composer.json` — and `CHANGELOG.md` first.

## Linting / Code Standards

Run PHP_CodeSniffer using the project ruleset:

```bash
# From repo root
vendor/bin/phpcs --standard=phpcs.xml.dist
vendor/bin/phpcbf --standard=phpcs.xml.dist   # auto-fix
```

Standards enforced: `WordPress-Extra`, PHP ≥ 7.4, WordPress ≥ 5.0, text domain `ayecode-connect`.

There are no automated tests or a build step for PHP. The JS at `assets/js/super-duper-block-editor.js` is the file that is actually enqueued. A `*.min.js` companion exists but is stale and referenced by nothing — do not rely on it.

## Architecture

### Entry Point & Loading

`wp-super-duper.php` is the WordPress plugin header file. It simply requires `package-loader.php`.

`package-loader.php` is the **AyeCode Double Negotiation loader** — the real bootstrap. It matches `.github/templates/package-loader.php` exactly below the configuration block, and has three phases, all on `plugins_loaded`:

**Step 1 — Version Registration (priority 1)**
Every installed copy registers its version and path in `$GLOBALS['ayecode_super_duper_registry']`. The highest version wins the subsequent steps; losing copies bail out.

**Step 2 — Autoloader Registration (priority 2)**
Only the winning copy runs this. Registers the PSR-4 SPL autoloader mapping `AyeCode\SuperDuper\` → `src/`.

**Step 3 — Loader Instantiation (priority 10)**
Only the winning copy runs this. Defines `SUPER_DUPER_VER`, `SUPER_DUPER_PLUGIN_URL` and `SUPER_DUPER_INCLUDES_PATH`, then instantiates `AyeCode\SuperDuper\Loader`.

`src/Loader.php` is where the remaining bootstrap happens, in its constructor: it requires the global function files that cannot be autoloaded (`includes/functions.php`, `includes/helpers.php`, `includes/functions-deprecated.php`), sets `class_alias()` so `WP_Super_Duper` resolves to `SuperDuper` (or `SuperDuperWidget` when `SUPER_DUPER_LOAD_WIDGET` is true), and registers `Registry::boot()` on `widgets_init` priority 99 plus `RestApi::register_routes()` on `rest_api_init`.

Because `class_alias()` happens at `plugins_loaded` priority 10, any consuming plugin that declares `class X extends WP_Super_Duper` earlier than that will fatal. Blocks must be registered via `ayecode_sd_register()`, not declared at file scope on an early hook.

### PSR-4 Namespace (`src/`)

All modern classes live under `AyeCode\SuperDuper\` (mapped to `src/` by the SPL autoloader):

| Class | File | Role |
|---|---|---|
| `SuperDuper` | `src/SuperDuper.php` | Base class (global alias: `WP_Super_Duper`) |
| `SuperDuperWidget` | `src/SuperDuperWidget.php` | Widget-mode class (extends `WP_Widget`) |
| `BricksElement` | `src/BricksElement.php` | Bricks Builder adapter |
| `Loader` | `src/Loader.php` | Hook-registration entry point (constructor only) |
| `Utils` | `src/Utils.php` | Static utilities: `is_preview()`, `string_to_bool()`, `encode_shortcodes()`, `decode_shortcodes()`, `replace_variables()`, `element_require()` |
| `Registry` | `src/Registry.php` | Lazy block/shortcode/widget registry — backs `ayecode_sd_register()`, boots on `widgets_init` 99 |
| `RestApi` | `src/RestApi.php` | Read-only block discovery endpoints under `ayecode/v3` |
| `BackgroundMedia` | `src/BackgroundMedia.php` | Moves a wrapper's CSS background image into an `<img>` layer with a srcset; backs `sd_background_media()` |
| `BackgroundVideo` | `src/BackgroundVideo.php` | The video of that layer: parses a YouTube, Vimeo or file URL, finds the provider preview image, outputs the element `assets/js/background-media.js` starts |
| `DynamicData\*` | `src/DynamicData/` | Dynamic data tags: `Grammar`, `Registry`, `CoreTags`, `Renderer`, `Context`, `RestApi`. See `docs/dev/features/dynamic-data.md` |
| `Rest\*` | `src/Rest/` | Shared REST client and helpers, with no reference to block classes: `ClientAssets` registers `assets/js/ayecode-api.js` (the `AyeCode.api` client, handle `ayecode-api`, registered never enqueued), `Permissions::public_request()` is the Origin check for anonymous routes, `Fragment` is the `{ html }` envelope. `Signature` signs a value a page hands back to a route. The surface is a contract products code against. See `docs/dev/rest-client.md`; tests in `tests/rest/` |

**Builder:**

| Class | File | Role |
|---|---|---|
| `Builder\BlockArguments` | `src/Builder/BlockArguments.php` | Fluent field-definition builder (see `docs/dev/builder-pattern.md`) |

**Fields — static factory classes** (replace deprecated `sd_get_*` global functions):

| Class | File | Methods |
|---|---|---|
| `Fields\SpacingFields` | `src/Fields/SpacingFields.php` | `margin( $side, $overwrite, $include_negatives )`, `padding( $side, $overwrite )`, `margin_group()`, `padding_group()` |
| `Fields\StyleFields` | `src/Fields/StyleFields.php` | `border_show()`, `border_style()`, `border_width()`, `border_opacity()`, `border_radius()`, `border_radius_size()`, `border_group( $prefix )`, `shadow()`, `background()`, `background_group( $prefix )`, `display()`, `opacity()`, `hover_animation()`, `hover_icon_animation()`, `zindex()`, `overflow()`, `scrollbars()`, `color_mode()` |
| `Fields\TypographyFields` | `src/Fields/TypographyFields.php` | `font_size()`, `font_size_custom()`, `font_weight()`, `font_case()`, `font_italic()`, `line_height()`, `text_justify()`, `text_align()`, `text_color()`, `text_color_custom()`, `font_size_group( $prefix, $overwrite, $overwrite_custom )`, `text_align_group( $prefix, $overwrite )`, `text_color_group( $prefix, $overwrite, $overwrite_custom )` |
| `Fields\LayoutFields` | `src/Fields/LayoutFields.php` | `container()`, `position()`, `sticky_offset( $side )`, `col()`, `row_cols()`, `absolute_position()`, `width()`, `height()`, `max_height()` |
| `Fields\CommonFields` | `src/Fields/CommonFields.php` | `css_class()`, `anchor()`, `metadata_name()`, `visibility_conditions()`, `new_window()`, `nofollow()`, `attributes()`, `title_tag()`, `html_tag()`, `title_group()` |
| `Fields\ColorFields` | `src/Fields/ColorFields.php` | Deprecated shim — use `Helpers\ColorOptions` instead |
| `Helpers\ColorOptions` | `src/Helpers/ColorOptions.php` | `aui( $types, $flatten )`, `branding()` — returns option arrays for `select`/`color` fields, not field definitions. `$types`: `'none'`, `'transparent'`, `'core'`, `'subtle'`, `'emphasis'`, `'outline'`, `'outline_btn_text'`, `'branding'` |
| `Fields\ShapeFields` | `src/Fields/ShapeFields.php` | `divider_group( $prefix )` |
| `Fields\FlexFields` | `src/Fields/FlexFields.php` | `align_items()`, `align_items_group( $prefix )`, `justify_content()`, `justify_content_group( $prefix )`, `align_self()`, `align_self_group( $prefix )`, `order()`, `order_group( $prefix )`, `flex_wrap()`, `flex_wrap_group( $prefix )`, `float()`, `float_group( $prefix )` |

### Trait Breakdown

All traits live in `src/Traits/` and are PSR-4 autoloaded. There is no second copy — the legacy global-name duplicates in `includes/traits/` were retired in 3.0.9-beta; nothing composed them and they were being loaded on every request. Edit the trait once, in `src/Traits/`.

| Trait | Responsibility |
|---|---|
| `Initializer` | `initialize_super_duper()` — sets properties, filters options, registers hooks; calls `set_arguments()` if defined |
| `GutenbergBlock` | Gutenberg block registration, JS enqueue (`super-duper-block-editor.js`), inline block config data |
| `OutputHandler` | Shortcode registration and AJAX render handler (`wp_ajax_super_duper_output_shortcode`) for block previews |
| `WidgetForm` | Widget admin form rendering |
| `PageBuilders` | Compatibility with Elementor, Divi, Beaver Builder, Bricks, Avada Fusion, Cornerstone, SiteOrigin, Oxygen |
| `ShortcodeInserter` | Shortcode inserter UI in the Classic Editor |
| `Utilities` | Shared utility methods |

### Helper Files (`includes/helpers/`)

- `gutenberg-block-helpers.php` — PHP-generated inline JS for block configuration
- `gutenberg-editor-styles.php` — Inline CSS for the block editor
- `visibility-conditions-js.php` — Inline JS for block visibility conditions

`includes/helpers.php` (top-level) provides standalone functions like `sd_is_preview()` that detect page-builder preview contexts.

`includes/functions.php` — supported global helpers. These are the public contract consuming plugins call; every one is a one-line wrapper over a `Utils::*` static, and a new dev-facing Utils helper gets a wrapper here too. Registration and colors: `ayecode_sd_register()`, `ayecode_get_sd_colors()`. Output attributes: `sd_build_aui_class()`, `sd_build_aui_styles()`, `sd_build_aui_class_attr()`, `sd_build_aui_style_attr()`, `sd_build_aui_wrapper_attrs()`, `sd_build_attributes_string_escaped()`, `sd_parse_custom_attributes()`, `sd_build_hover_styles()`, `sd_get_color_from_var()`, `sd_sanitize_html_classes()`, `sd_background_media()` (a background image as a real `<img>` layer, backed by `BackgroundMedia`). Content: `sd_replace_variables()`, `sd_build_shortcode()`, `sd_get_shortcode_slug()`, `sd_template_page_options()`, `sd_template_part_options()`, `sd_get_template_part_by_slug()`, `sd_get_page_content()`, `sd_get_template_part_content()`, `sd_pagenow_exclude()`, `sd_widget_exclude()`. Never run a style string through `sd_sanitize_html_classes()`; the `*_attr` helpers exist so blocks do not stitch attributes by hand.

`includes/functions-deprecated.php` — soft-deprecated since 3.1.0: the `sd_get_*` field-input wrappers (use the `Fields\*` statics or the builder) and the `sd_*` wrappers over framework plumbing that only SD itself should call (visibility rule evaluation, `sd_render_block`, `sd_get_element_require_string`, `sd_get_class_build_keys`, `sd_user_roles_options`). Use `ayecode_get_sd_colors()` instead of `sd_aui_colors()`. Dev-facing wrappers do not belong here; see `includes/functions.php`.

### JavaScript (`assets/js/super-duper-block-editor.js`)

Single universal block editor script. Key internals:
- `window.sdDependentFieldCache` — global REST response cache shared across block instances
- `resolvePath()`, `mapRestResponse()`, `fetchDependentOptions()` — dependent field utilities

### Page Builder / Bricks Integration

- `src/BricksElement.php` — Bricks Builder element adapter (legacy copy: `includes/class-super-duper-bricks-element.php`)
- Fusion Builder (Avada) and SiteOrigin adapters live inside the `PageBuilders` trait

## How Consuming Code Uses This

**Classic approach** (all versions):
1. Extend `WP_Super_Duper` and call `parent::__construct($options)` from `__construct()`.
2. Pass field definitions in the `'arguments'` key of `$options`.
3. Define `output($args, $widget_args, $content)` — return HTML string.
4. Instantiate the class (no `register_widget()` needed in v2+).

**Modern approach (v3+):**
Override `set_arguments(): array` and return a `BlockArguments::get()` array. This eliminates the raw `arguments` array in `$options`. The `Initializer` trait calls `set_arguments()` and merges its result with any `arguments` already set.

```php
public function set_arguments(): array {
    return ( new \AyeCode\SuperDuper\Builder\BlockArguments() )
        ->add_field( 'title', [ 'type' => 'text', 'title' => __( 'Title', 'ayecode-connect' ) ] )
        ->add_margins()
        ->add_visibility_conditions()
        ->get();
}
```

Every block must then be registered with `ayecode_sd_register( $base_id, $class_name, $output_types )` — classes do not self-register, and `new My_Block()` is no longer the way. `output_types` defaults to `[ 'block', 'shortcode' ]`; adding `'widget'` is what forces the class to be instantiated on every page load.

Frontend assets belong in an `enqueue_scripts()` override, which the framework calls only when the block has actually rendered. Never enqueue or hook `wp_enqueue_scripts` from `__construct()`.

See `hello-world.php` for the canonical working example, `docs/dev/block-building.md` for the complete block-building reference (registration, fields, output modes, assets), `docs/dev/builder-pattern.md` for the full `BlockArguments` API, and `docs/dev/global-functions.md` for every supported global helper.

Developer and AI-facing documentation lives under `docs/dev/` — that is the only path the docs scanner reads.

### Key `$options` keys

`textdomain`, `base_id` (unique slug), `class_name` (`__CLASS__`), `name`, `block-icon`, `block-category`, `block-keywords`, `block-output`, `block-wrap`, `widget_ops`, `arguments`, `no_wrap`, `output_types`, `nested-block`.

Field types in `arguments`: `text`, `select`, `checkbox`, `number`, `textarea`, and more. Fields support `depends_on` for dynamic Gutenberg dropdowns populated via REST API (see `docs/dev/features/dependent-fields.md`).

## AyeCode Standards (from `.aiassistant/rules/ayecode-standards.md`)

These rules apply to all work in this codebase:

- **PHP ≥ 7.4**: use typed properties, arrow functions, modern syntax.
- **Method names**: strict `snake_case`. Class names: `PascalCase`.
- **No `die()`/`exit()`** in handlers — use `wp_die()`.
- **All SQL** through `$wpdb->prepare()`.
- **All assets** via `wp_enqueue_script`/`wp_enqueue_style` — no hardcoded tags.
- **Inputs**: always `wp_unslash()` before sanitizing (e.g., `sanitize_text_field( wp_unslash( $_POST['field'] ) )`).
- **AJAX/forms**: verify nonce + `current_user_can()` before processing.
- **i18n text domain**: `ayecode-connect` everywhere.
- **Icons in public/frontend output**: use `ayecode_get_icon('fa-...')` or `ayecode_icon('fa-...')` — never raw `<i>` tags. Raw `<i>` tags are fine in wp-admin output.
- **Version numbers**: do NOT increment during development. Only bump on a finalized release (bump `CHANGELOG.md` first, then PHP/`composer.json`).
- **No global PHP functions** — all new code in the package namespace or as methods/traits.
- **Bootstrap 5.3 utility classes** for UI; custom CSS only as a last resort.
- **No `languages/` directory** — translations are handled centrally via `ayecode-connect`.
