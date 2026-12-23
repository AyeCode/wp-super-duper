# Changelog

## [3.0.12-beta] — 2026-TBD
- `Rest\Fragment::assets()` and `AyeCode.load_assets()`: a fragment route can send the scripts and styles its markup enqueued, and the client loads the ones the page does not have before the HTML is inserted - ADDED

## [3.0.11-beta] — 2026-12-17
- Block editor: an AI button in the toolbar of our blocks; while AyeCode Connect, which does the work, is not active it offers to activate it, or to install it from WordPress.org. "Don't show this again" turns it off (option `ayecode_ai_button`), with a switch under Settings > AyeCode UI; filter `ayecode_ai_button_provided` - ADDED
- `Rest\Signature`: signs a value a block prints into the page and checks it when the page sends it back to a REST route, in place of a nonce on a route visitors call; documented in `docs/dev/rest-client.md` - ADDED
- Roadmap: a rate limit helper for public REST routes is recorded as wanted, with what has to be decided first - ADDED

## [3.0.10-beta] — 2026-12-15
- Block editor: the device icon on a row with a `device_type` did nothing and threw a ReferenceError, as the markup still called `sd_show_view_options()` after the inline script that defined it was dropped - FIXED
- `AyeCode.api`: a visitor served a page cached for a logged-in user got a 403 `rest_cookie_invalid_nonce` when the refreshed nonce was the same or was rejected too; the request is now sent once more with no `X-WP-Nonce`, the stored nonce is dropped for the rest of the page, and a nonce header passed in any letter case is left out - FIXED
- Block editor: every block that is also a widget was registered twice and logged "Block ... is already registered", as wp-admin built the class once for the block and again in `register_widget()`; the registry now keeps the widget's instance - FIXED
- Block aliases (`block-aliases` option): the names a block was saved under before it was renamed keep working; in the editor each alias is a hidden copy of the block that turns into the current block when the post is opened, and on the frontend it renders under the current name. See docs/dev/block-building.md - ADDED
- Dynamic data: a tag with a quoted option, such as `{post_meta:price @fallback:'On request'}`, works in a block setting; the quotes reached the block as entities, so the tag was printed as text - FIXED
- Block editor: a setting saved with another type than the block declares (a number v2 saved as a number, a checkbox saved as "1") is put back in the declared type when a template is opened; the block parser dropped it without a word, so a v2 template lost its excerpt length, sticky offset or custom font size the first time it was saved in v3 - FIXED
- Security: a block is rendered by calling its handler with its settings, and is no longer written out as shortcode text and passed to `do_shortcode()`; that pass scanned everything the block wraps, so a shortcode in a comment, a title or a name inside a container ran - FIXED
- Security: the markup of a block with no inner blocks has any bracket that opens a registered shortcode written as an entity, so nothing it prints can run when WordPress scans a post's content afterwards - FIXED
- A `[` or `]` in a block setting is plain text; it used to end the block's shortcode early and print the rest of its settings on the page - FIXED
- A nested block whose tag is stored as a full `[tag ...]` string renders; it was reported as an unregistered shortcode and only its saved wrapper was printed - FIXED
- `sd_neutralize_shortcodes()` makes text someone else wrote inert before a block prints it, and `Utils::is_block_render()` tells a handler whether its content is rendered inner blocks or a typed shortcode's text - ADDED
- Custom attributes field (`sd_parse_custom_attributes()`): `src`, `srcdoc`, `action`, `formaction`, `data`, `ping` and any `x-`, `hx-` or `v-` attribute are refused, and a `style` value is filtered as inline CSS - FIXED
- Dynamic data: `{request_parameter}` reads the query string only, so it can never print a cookie - FIXED
- Dynamic data: `{request_parameter}` prints nothing for a value that starts with `javascript:`, `data:` or `vbscript:`, so a crafted link cannot turn the tag into a script address - FIXED
- Security: a block visibility message is filtered as post HTML before it is printed; a contributor could store script in it, because the message sits in JSON inside the block's JSON where the filter WordPress runs on save cannot see it - FIXED
- Security: a value printed by a dynamic data tag can no longer run a shortcode; a visitor could run any registered shortcode through `{request_parameter}`, and an author through a title or a custom field - FIXED
- Security: the background video script only loads a YouTube or Vimeo player address and an http or https file; any element with the `bg-media-video` class could make it load a `javascript:` address - FIXED
- Security: `Permissions::public_request()` refuses a GET that asks to be run as another method (`?_method=POST` or `X-HTTP-Method-Override`) when it has no `Origin` header; another site could run a visitor route that way without sending a POST - FIXED
- Security: the "show a page" visibility output and `sd_get_page_content()` only show a published page with no password, and a page that shows itself is rendered once; a contributor could print any draft or private post by its ID - FIXED
- Security: dynamic data tags print nothing for a post the viewer may not read, and `{post_content}` and `{post_meta}` print nothing until a post's password is entered - FIXED
- Widget form: a field's `custom_attributes` are escaped as HTML attributes, the shortcode inserter's button labels and nonces are escaped, and the template page list no longer calls `prepare()` on a query with no placeholder, which raised a notice on a site with no front page set - FIXED
- Code formatted to the coding standard, with Yoda conditions, dead code removed and the reason noted wherever output is printed without an escaping function; no change to what any block prints - CHANGED
- Abilities: Super Duper's own routes are offered as abilities through the bridge (`src/Abilities/Map.php`): `super-duper/blocks-list`, `blocks-get`, `ai-catalog`, `ai-schemas`, `ai-vocabulary` and `ai-convert`; filter `ayecode_sd_abilities` removes one - ADDED
- REST: the two routes that return HTML are under `/render/` (`ayecode/v3/render/dynamic-data-preview` and `ayecode/v3/render/ai-blocks`), and every route argument declares its type and description and is validated against it - CHANGED
- AI schema: the block title's styling (size, color, weight, border, spacing) is left out of the catalog and sent with the block's own schema like every other style setting; it was most of a titled block's catalog entry, and the catalog for 113 blocks drops from 245 KB to 124 KB - CHANGED
- Block preview request: a `post_id` is only used when the user can read that post; a contributor could preview a block against another author's draft or private post - FIXED
- Sticky offsets (`add_sticky_offset_group()`) take a value per screen size: `sticky_offset_top_md`, `sticky_offset_top_lg`, `sticky_offset_bottom_md` and `sticky_offset_bottom_lg` join the existing two, which are now the mobile value; the larger ones print as `--aui-sticky-*` custom properties that AyeCode UI applies, and a block saved with one value prints what it did before - ADDED
- Block editor: a settings row can show one help text under it (`row.desc`) - ADDED
- Abilities bridge: a GET ability takes `_fields`, the standard REST field picker, so an agent can ask for a few fields of each item instead of the whole item (10 GeoDirectory places: 61 KB down to 1.6 KB) - ADDED
- Abilities bridge (`src/Abilities/`): a product adds a map on `ayecode_abilities_map` and each entry (route, method, effect, description) becomes one WordPress ability that runs the route with `rest_do_request()`; the input schema is the route's arguments and the permission is the route's own callback, a logged-in user is required, abilities are offered to MCP clients and `wp ability run` and not on core's REST run endpoint, routes under `/render/` are refused, and `Abilities\Bridge::is_dispatching()` tells an internal dispatch from a browser request. Nothing loads until the Abilities API builds its registry. Action `ayecode_abilities_route` fires before a route's arguments are read, for a product that builds them on demand. See docs/dev/abilities.md - ADDED
- Per instance block styles (`get_instance_style()`) were registered but never enqueued, so they did not print on the front end; GD > Single Taxonomies category pills had no category color and showed as blank - FIXED
- AI schema: settings whose label does not explain them send a short `description` for the model (`ai-desc`): colour mode, background opacity and blur, position and sticky offsets, aspect ratio, max height, collapse, image hover effect, shape divider type, and carousel autoplay, scroll speed, peek, edge fade and slides per view - ADDED
- AI schema: the gradient text description is shorter and warns that a background image or video turns the gradient into an overlay and leaves the text see-through - CHANGED
- Sticky offsets (`LayoutFields::sticky_offset()`) only showed for Sticky top: the condition checked for `sticky` where the Position value is `position-sticky`, which also gave the AI schema a `requires` value that does not exist - FIXED
- Block title settings (`CommonFields::title_group()`) have a Font weight setting (`widget_title_weight_class`) - ADDED
- Block editor preview: a setting emptied on purpose, such as a colour select put on None, was dropped from the preview request and drawn with its default; the Button block on None showed as Primary in the editor while the front end was right - FIXED
- `ayecode_get_current_url()` printed the site's folder twice on a subfolder install or a multisite subsite (`/site/site/page/`), which broke the Share block links there - FIXED
- Block visibility: a GD Field rule on `featured` works for a post type that never added the Featured field - FIXED
- Carousel fields (`CarouselFields`): Arrow style setting (`arrow_style`): default, solid circle, see-through circle or arrow only, passed to the carousel as `arrow_style` - ADDED
- Carousel fields (`CarouselFields`): Slides per view offers 1 to 8 on each device, where it stopped at 6, with the limit as `CarouselFields::MAX_PER_VIEW` - CHANGED
- Block title takes the block's entrance animation and delay, on the title row when it has actions and on the heading otherwise; the title stood still while the block played in - FIXED
- Select fields act on `clears_on_change`: changing Background Color away from Custom color or Custom gradient empties the value it leaves behind; the rule was declared on the field but nothing read it - FIXED
- Block editor: the `bg-image-fixed` class was saved on every block with a background group, because the Fixed background switch was compared with an empty string and is false when off; blocks saved with the class need the block recovery step - FIXED
- Custom gradient: choosing it starts on the first preset, so the gradient shows at once; it printed an empty `background-image` until one was picked - FIXED
- Image picker stores the attachment ID as text, matching the attribute type; as a number it was dropped the next time the post was opened, which lost the ID and could leave the block invalid - FIXED
- Title group (`CommonFields::title_group()`): the tag and style settings show once the title has text, where the style settings waited for a title tag; in a block or shortcode they now apply to the default `h2` too - CHANGED
- Block title field: offers the dynamic data picker, limited to tags that give text or a number, on every block that prints its wrapper; pass `'dynamic_data' => false` on the title field to opt out - ADDED
- Block title (`output_title()`): resolves dynamic data tags, no longer prints an empty `class` attribute, prints a heading (`h2`) for a block or shortcode with no title tag set where it printed bare text, uses the Bootstrap 5 start and end classes for the right and left margin and padding settings, accepts 0, auto and negative margins, and is passed through `wp_kses_post()` - FIXED
- Tablet margins: a right, bottom or left tablet margin was stored as the top one, raising an undefined variable warning and printing the desktop margin class without its lg breakpoint - FIXED
- The shared icon class field (`CommonFields::icon_class()`, `add_icon_class()`, `add_icon_group()`) no longer offers dynamic data by default: no tag gives an icon class, and blocks that never resolved tags printed one as the icon's class; pass `'dynamic_data' => true` to opt in - CHANGED
- A saved custom text color or custom font size is no longer output once its setting is changed back to none or default, matching the editor preview - FIXED
- Image hover effect as a shared setting (StyleFields::image_hover_effect(), BlockArguments::add_image_hover_effect() and sd_get_image_hover_effect()), with Zoom + Darken and Zoom + Darken + Icon beside the existing darken, zoom and none - ADDED
- BlockArguments::add_hover_icon_animation() adds the icon hover animation setting like the other groups, and sd_get_icon_args() returns the animate-target icon class when one is chosen, so a block no longer adds either by hand - ADDED
- wp_super_duper_rendered action, fired the first time a block, shortcode or widget prints output on a page, so AyeCode UI can load its assets for shortcodes and widgets in auto mode - ADDED
- add_icon_group(): an empty `element_require` on the size, gap or color sub-field shows it without an icon chosen, for blocks whose icon comes from elsewhere - ADDED
- add_icon_group() adds the full icon settings (icon, position, size from the text font sizes, gap and color), takes a prefix like the other groups, and sd_get_icon_args() reads them back for aui()->icon_text() - CHANGED
- Entrance animation and Entrance delay settings (StyleFields::entrance_animation(), entrance_delay() and BlockArguments::add_entrance_animation_group()), output as the AyeCode UI aui-reveal classes - ADDED
- Animation settings share one Animations group: the hover animation fields move from hover-animations, and the hover animations field gets a real label - CHANGED
- Collapse settings as a group (LayoutFields::collapse_group() and BlockArguments::add_collapse_group()): collapsed until toggled, or read more with its height and link texts - ADDED
- Background opacity and Backdrop blur in the background group (bg_opacity, bg_blur), on by default for the unprefixed group, so a background color can be see-through and frosted while still following light and dark mode - ADDED
- Border radius size for Tablet and Desktop (rounded_size_md, rounded_size_lg) in the border group, and sizes 5 to 7 - ADDED
- Border radius type and size always show, as a rounded background or image needs no border - CHANGED
- Hover animations with three or more choices gave a broken class in the editor preview, as only the first comma was replaced - FIXED
- sd_background_media() and BackgroundMedia: output a block's background image as a real image with a srcset behind its content, in place of the CSS background, with the sd_background_media and sd_background_media_sizes filters - ADDED
- Background video: sd_background_media() reads a `bg_video` argument (YouTube, Vimeo or a video file) and plays it muted and looped over the image, loaded only after the page has and while the block is in view, with the provider's preview image as the fallback and the sd_background_video_poster filter - ADDED
- Background video preview: the provider's preview image is output as WebP with a srcset, and BackgroundVideo::import_poster() with the `ayecode/v3/background-video/poster` endpoint copies it into the media library; a `video` field with `poster_attribute` shows an "Import preview image" button and notice while that image is empty - ADDED
- `video` field type: a URL box with a Media Library button and, with `focal_point_attribute`, a focal point picker over the video or its provider preview image - ADDED
- Block editor: a block with a `bg_video` argument and an inner blocks wrapper shows the video under its blocks (Vimeo and video files play, YouTube shows its preview image) - ADDED
- A background image whose focal point was never moved kept the editor's centered position only in the saved style, so the image layer put it top left; the saved position is now used - FIXED
- Number fields with `dynamic_data` take a number or a dynamic data tag: the picker lists number tags only, the chosen tag replaces the input, and the block receives a numeric value or the field default - ADDED
- `dynamic_data` on a field can name the kinds of tag to offer, such as 'url' or [ 'text', 'url' ] - ADDED
- Dynamic data count tags: {post_count}, {term_count}, {user_count}, {site_comment_count}, {author_post_count} and {user_post_count} - ADDED
- Dynamic data number tags take @round to round down to a step and @thousands for a thousands separator - ADDED
- Dynamic data tags can set `cache` and `vary` so a costly value is resolved once per request and optionally kept between requests, with Renderer::forget() and the sd_dynamic_data_cache_ttl filter - ADDED
- Z-index setting offers Bootstrap's z-n1 to z-3 instead of zindex-0, 1, 5 and 10, which AyeCode UI no longer has - CHANGED
- Font size setting no longer offers fs-xxs, which has no styling; fs-xs is the smallest - REMOVED
- Social brand colors (Facebook, Twitter and the like) are no longer offered in the color settings, as AyeCode UI has no brand color classes; ColorOptions::branding() returns nothing and asking for 'branding' still works - REMOVED
- Margin pickers (and the carousel arrow offset, which uses them) offer negative steps -1 to -5 instead of -1 to -12, as AyeCode UI no longer ships negative margin classes past -5 - REMOVED
- Block editor: an `if_` output key written with its own quotes, such as `if_"data-bs-target"`, was quoted a second time and saved no attribute at all, so the BlockStrap modal and offcanvas buttons had no target and the accordion items no parent - FIXED
- Block `transforms` rules: an `args` target may be an array of `attribute` and `values` to translate the source value on the way in, so a core heading's numeric level can become an `html_tag` of h1 to h6 - ADDED
- Block editor: a block converted from another through a `transforms` rule lost its content, as the `args` map was read as target => source instead of source => target, so a paragraph turned into a BlockStrap text block came out empty - FIXED
- Block editor: a settings group whose every field is hidden by its requirement or the device switcher printed an empty panel with just its title, such as the Carousel group of an images block shown as a grid; the panel is now left out until one of its fields shows - FIXED
- A front end render kept the full argument definitions of every rendered block type (titles, descriptions, option lists, editor wiring) for the rest of the request, 50 to 100 KB per type and 2 to 3 MB on a page built from blocks; argument_values() now keeps only each argument's default and releases the definitions, which get_arguments() rebuilds if the editor, the REST renderer or a builder preview asks for them - FIXED
- A field's `options` may be a callable (a closure or a function name) returning the list; get_arguments() calls it once, only when a settings form can be shown (admin, AJAX, REST, JSON, builder previews, WP-CLI), and gives the field an empty list on a visitor's page, so a block whose option lists come from queries (template parts, pages, terms, custom field keys) no longer runs them on every front end render. Everything downstream, the arguments filter included, still sees an array - ADDED
- On a visitor's page each rendered block type kept its whole constructor options array (edit and save components, output template, tabs, icon, keywords, supports, transforms, example, AI hints) although only output() runs there and it reads nine keys; the array is now reduced to those keys after construction on a plain front end render (not admin, AJAX, REST, JSON, builder previews or WP-CLI), 170 KB on a detail page - CHANGED
- The dynamic data registry built 78 closures for its 53 core tags on every page that renders a tag, about 1 KB of request memory each; the tags are served by static methods, with the normalized definition passed to callback and link callables as a third argument so one method can serve a family of tags by name (two parameter callbacks are unaffected) - CHANGED
- Registry::boot() registered one closure per lazily loaded shortcode, 79 on a typical install; one static handler now serves every tag, reading the tag name WordPress passes as the third shortcode argument - CHANGED
- The editor assets hook and the per instance AJAX preview hook are added only where they can fire (wp-admin and AJAX requests), and the widget form script and style are attached to the admin handles only in wp-admin, instead of two dead hook entries per rendered block type and 4 KB of unprinted inline code on every visitor page - CHANGED
- sd_build_hover_styles() takes an optional inner selector (' .btn') for rules aimed at an element inside the block, and no longer prints an unparseable rule when a block appended that selector to an empty style id (typed shortcodes and widgets) - ADDED
- The style id that scopes the hover <style> rules was written into the selector with only attribute escaping, so a stored value containing braces could end the selector and inject its own CSS rules; the id is now reduced to selector characters first (sanitize_css_selector()) - FIXED
- Sticky offset top and bottom were output as unitless CSS (top:80;), which browsers discard, so the setting never moved the block; the value now renders in px on the frontend and in the editor - FIXED
- sd_build_aui_class_attr(), sd_build_aui_style_attr() and sd_build_aui_wrapper_attrs() (Utils statics with global wrappers) return finished, escaped class and style attributes, or nothing when empty, so blocks no longer stitch the attribute together or pick an escaper themselves - ADDED
- Inline style values from the custom color, gradient, background image, line height and max height settings are validated as CSS values before output, so a stored value can no longer append its own declarations to the style attribute - FIXED
- Hover color and hover gradient settings were written unvalidated into the <style> element the block prints, so a stored value could close the tag and inject markup; they now go through the same CSS value validation - FIXED
- The sd_* global wrappers that block authors call from output() (sd_build_attributes_string_escaped, sd_parse_custom_attributes, sd_replace_variables, sd_build_shortcode, sd_get_shortcode_slug, the template page and part helpers, sd_pagenow_exclude, sd_widget_exclude) are supported public API again and have moved from functions-deprecated.php to functions.php - CHANGED
- Title row actions: a block calls set_title_actions() from output() to put a view all link, pagination or carousel arrows inline on the end side of its title row, on blocks, shortcodes and widgets alike, with the wp_super_duper_title_actions filter for addons - ADDED
- CarouselFields: the standard carousel settings group (arrows on the edges, on hover, beside the title or below the slides, with an offset that can push them outside the carousel, dots, autoplay stepped or scrolling left or right, loop, move by, per view, gap, items per column, peek with an edge fade, speed), the mapping from saved values to aui()->carousel() args and a stack() helper that groups slides into columns - ADDED
- Block editor element_require now evaluates like the shortcode builder: nested brackets, mixed && and || with precedence, ! negation and loose compares, so checkboxes tested with =="1" and groups such as A && (B || C) show and hide correctly instead of being dropped - FIXED
- Blocks from an inactive AyeCode plugin show what they need, with an activate or install link, instead of the generic unsupported block message - ADDED
- Plugin Active visibility rule added: pick an installed plugin from a searchable list, or name a PHP constant, and show or hide the block by whether it is active - ADDED
- GD Field visibility conditions "contains" and "does not contain" were saved by the new editor modal under names the evaluator did not recognise; the modal now saves is_contains and is_not_contains as before, and the evaluator also accepts the short names - FIXED
- GD Field visibility rule was unavailable and never evaluated with GeoDirectory v3, which no longer defines a global GeoDirectory class; detection now uses the GEODIRECTORY_VERSION constant - FIXED
- Visibility conditions rule picker now lists rules added with the sd_visibility_rules_options filter, and keeps a saved rule type that is no longer offered so it survives a resave - FIXED
- Utils::is_preview() is true while the dynamic data picker renders a preview, so tags can fall back to demo content as blocks do - ADDED
- Values the block editor fills in by itself (shortcode tag, styleid, cached preview) no longer mark a post or template changed on open or add undo steps; they are still saved with the next real change - FIXED
- Block settings whose field declared a widget 'value', such as BS Gallery's aspect ratio, stayed stuck on that value in the sidebar even though the change applied - FIXED
- StyleFields::color_mode() field added for pinning a block to Bootstrap light or dark mode via data-bs-theme - ADDED
- block-output props with hyphenated names, such as if_data-bs-theme, produced invalid editor JS; their keys are now quoted - FIXED
- Dynamic data tags rebuilt around a registry: addons register tags, groups and option sources on sd_dynamic_data_register - ADDED
- Dynamic data syntax is now {name:primary @key:'value' @flag}; date formats with colons, spaces, commas and slashes work, and fallback is @fallback:'text' - CHANGED
- {post_meta} tag added; protected and non-scalar meta keys are refused unless allowed with sd_dynamic_data_meta_key_allowed - ADDED
- Text that is not a registered tag, such as inline CSS or JSON, is no longer blanked by dynamic data replacement - FIXED
- {post_content} no longer double escapes its HTML and cannot render itself recursively - FIXED
- REST endpoints ayecode/v3/dynamic-data and ayecode/v3/dynamic-data/options/{source} added for the editor picker - ADDED
- REST endpoint ayecode/v3/render/dynamic-data-preview renders a tag against the post being edited, for users who can edit that post - ADDED
- Dynamic data button on text fields reopens the tag at the caret for editing and replaces it on insert - ADDED
- Dynamic data modal on RichText blocks reopens the tag at the caret, exposed to edit components as dynamicDataInitialTag - ADDED
- {author_meta}, {user_meta} and {term_meta} tags added; user meta is limited to an allowlist (first_name, last_name, nickname, description) extended with sd_dynamic_data_meta_key_allowed - ADDED
- Typing { in a RichText dynamic data block opens the picker, and the chosen tag replaces the brace - ADDED
- Blocks whose plugin is deactivated printed their raw shortcode text on the frontend; they now render nothing, and nested blocks keep their children - FIXED
- docs/dev/roadmap.md added recording deferred work and the measurements behind each decision - ADDED
- Stale minified block editor JS removed; it was referenced by nothing and was missing the dependent-fields subsystem - REMOVED
- Unused icons/placeholder.png removed - REMOVED
- Release archives no longer ship developer tooling (.github, .claude, .aiassistant, CLAUDE.md, docs, phpcs config) or the example files - CHANGED
- sd-plugin.php excluded from release archives; its second plugin header made a phantom "Super Duper - Examples" entry appear in the Plugins list - FIXED
- .gitattributes no longer lists four paths that do not exist (.scrutinizer.yml, phpunit.xml, CONTRIBUTING.md, tests/) - FIXED
- Background field group now participates in the block editor component dedupe, collapsing 298 repeated field configs into 9 shared components - CHANGED
- Admin screens with no use for blocks (Dashboard, Users, Media, Comments, post list and similar) no longer instantiate every registered block, reusing the existing sd_pagenow_exclude list - CHANGED
- admin-ajax requests no longer instantiate every registered block; WooCommerce fragments, Heartbeat and other plugins' AJAX calls save ~14MB and ~37ms each - CHANGED
- ayecode_sd_eager_on_ajax filter added to force eager block loading on AJAX if a handler needs it - ADDED
- $sd_widgets global removed; the block registry is now the single source of truth - REMOVED
- Per-request guard flags moved from globals to static properties on a new State class - CHANGED
- Shortcode picker and widget settings now read from the block registry instead of the $sd_widgets global, so they list every registered block rather than only those already instantiated - FIXED
- Generator meta tag and the two AJAX handlers now register at plugins_loaded instead of from a block constructor, so they no longer depend on a block having rendered - FIXED
- Nested blocks of the same type overwrote each other's instance state, producing a duplicate sdel- style hash - FIXED
- Legacy global-name trait copies in includes/traits/ no longer loaded; ~105KB less PHP parsed per request - CHANGED
- Dead legacy files (includes/loader.php, class-wp-super-duper-base/-widget, bricks element, empty helper) no longer referenced - REMOVED
- Shortcode picker AJAX endpoint now verifies its nonce and checks edit_posts - FIXED
- Widget settings AJAX endpoint now checks edit_posts as well as the nonce - FIXED
- Block preview AJAX proxy now authenticates before instantiating a block class - FIXED
- Deprecation notices for three internal editor-asset helpers named a class that was never created - FIXED
- Common field labels were using the geodirectory text domain instead of ayecode-connect - FIXED
- Request parameter dynamic value now runs wp_unslash() before sanitizing - FIXED
- Template page query now runs through $wpdb->prepare() on both branches - FIXED
- Class build key list is memoised instead of rebuilt and filtered on every block render - CHANGED
- Widget admin JS buffer built once instead of twice per request - CHANGED
- Block editor deprecation notices from the unfinished BlockEditorAssets migration - FIXED
- Added AI schema API endpoints (ayecode/v3/ai): /catalog and /schemas - ADDED
- Added ai-hint, ai-context and ai-nesting block options for AI schema metadata - ADDED
- Added AI HTML-to-blocks endpoint (ayecode/v3/ai/convert) that maps Bootstrap 5.3 HTML to a native block tree with a loss report - ADDED
- Added AI vocabulary endpoint (ayecode/v3/ai/vocabulary) listing authoring rules and custom-element blocks - ADDED
- Added dev-gated AI render endpoint (ayecode/v3/render/ai-blocks) for the conversion fidelity harness - ADDED
- Added class_prefix metadata to token-enum style attributes in the AI schema - ADDED
- Added ai-html block option so blocks can claim native HTML elements for conversion - ADDED
- AI convert depth limit raised to 12 so ordinary nested sections are not truncated - FIXED
- AI render endpoint renders blocks via shortcode output instead of do_blocks, which produced empty HTML - FIXED
- AI convert keeps a class in css_class instead of dropping it when its block condition cannot be met - FIXED
- AI convert keeps spacing shorthand and lg-only responsive classes verbatim so they render as authored - FIXED
- AI convert now maps text-bearing inline elements and unmapped wrappers instead of dropping their content and classes - FIXED
- AI convert decomposes icon+text items into an icon-box, splitting classes across icon/title attributes and forcing link type none - FIXED
- AI render separates sibling blocks with whitespace so adjacent text no longer fuses - FIXED
- AI convert pins neutral values for block styling defaults so conversions no longer inject margins, container widths, or icon-box scale the design never specified - FIXED
- AI convert decomposes button variant classes (btn-*, btn-lg/sm) into the block's link fields instead of doubling the btn class - FIXED
- AI convert expands spacing shorthands (p-4, py-5, px-4) to per-side attributes - CHANGED
- bs_container renders its html_tag (defaulting to div) instead of a hardcoded section - CHANGED
- bs_iconbox no longer forces h-100 or a duplicate physical margin on the icon wrapper - FIXED
- bs_button no longer double-prints css_class - FIXED
- AI convert wraps loose text nodes and keeps empty-but-styled elements (decorative dots) instead of dropping them - FIXED
- AI convert preserves an icon-item's inner text-element classes via the title attributes and css_class - FIXED
- AI convert maps hr to a border-top divider and decomposes span.badge into bs_badge - ADDED
- AI convert decomposes icon chips (a coloured/rounded wrapper around an icon) into a single icon-box - ADDED
- AI convert infers the column role from any col-* breakpoint variant, not only a bare col - FIXED
- Added ai-html-fallback block option and form to bs_contact safety-net claim; bs_contact authoring args promoted to content tier - ADDED
- Added class_prefix bg- to badge_bg and included badge styling defaults in AI convert neutralization - FIXED
- AI convert folds the media-object pattern (icon chip + heading + paragraph) into one bs_iconbox with title and description populated - ADDED
- Promoted the bs_iconbox description argument to content tier in the AI schema - CHANGED
- bs_iconbox output separates its icon, title and description with whitespace so adjacent copy no longer fuses - FIXED
- AI convert maps a media object's text alignment (text-start/center/end) to the icon-box icon/title/desc text-align attributes so left-aligned cards no longer render centered - FIXED
- AI convert maps an icon chip's fs-* to icon_size, and bs_iconbox renders icon_size for filled chips - FIXED
- AI convert maps flex utilities (align-items-*, justify-content-*) to the flex attributes when display is set on the same element, instead of spilling them to css_class - FIXED
- AI convert maps responsive variants (mt-lg-3, text-lg-start, d-lg-flex) to their _md/_lg attributes instead of keeping them verbatim in css_class - CHANGED
- AI convert absorbs an icon chip's p-* into the icon-box per-side padding, maps an explicit mb-0 to mb/title_pb/desc_pb "0", and maps a bare small to the target font-size attribute as fs-sm - FIXED
- Added body-emphasis to the shared AUI emphasis colour options - ADDED
- AI convert folds the media object for any adjacent caption (inline span/small/strong labels and div caption rows, and a bare icon), not only a heading/paragraph stack - CHANGED
- AI convert preserves trailing content (a feature list, a CTA) after a folded caption instead of abandoning the fold, so feature cards no longer strand their copy beside an icon-only box - FIXED
- AI convert decomposes an inline icon+text row whose icon is not the first child (a status pill led by a spinner) into a single titled icon-box - FIXED
- AI convert folds a br inside a text run or caption into the copy (space or line break) and never reports it as dropped - FIXED
- AI convert maps the border border-{token} combo to the container border attribute and absorbs the bare border marker instead of spilling it - FIXED
- AI convert never folds interactive or claimed elements (a.btn, button, img, badges, custom elements) into an icon composite, so a CTA button group converts as separate bs_button blocks instead of one fused icon-box - FIXED
- AI convert no longer folds a multi-run inline row (a trust line of bullet-separated spans) into one fused-title icon-box - FIXED
- AI convert counts a label unit that carries its own icon as a text run, so a two-label justify row is not folded into one icon-box - FIXED
- AI convert strips any stray Font Awesome identity class from css_class, so an icon never leaks into a block's class list - FIXED
- Added a bs-post-content vocabulary element that converts to core/post-content, the first core-block exception, so a single-post template can render the post body - ADDED
- AI convert treats an icon-only a.btn/button as a bs_button with icon_class instead of an icon-box, even with a rounded-circle marker - FIXED
- AI convert splits a bold-lead caption (strong/b prefix) into title and description instead of fusing it into one over-long title - FIXED
- AI convert absorbs a folded icon item's own flex/gap layout classes like chip internals instead of spilling them to css_class - FIXED
- AI convert folds a heading followed by a trailing decorative icon (a verified badge) into one titled icon-box instead of stranding the icon - FIXED
- AI convert keeps a border-radius (rounded/rounded_size) as an attribute on a borderless element instead of spilling it, since the radius renders independent of the border - FIXED
- AI vocabulary marks a container widget (a block that accepts inner blocks) as leaf false with a derived children list, replacing the blanket leaf rule that made the model avoid the navbar and accordion families - CHANGED
- AI convert recurses into container custom elements (navbar, nav, accordion, tabs, modal, offcanvas), converting listed child elements into inner blocks so a nested bs-navbar becomes the proper nested block tree - ADDED
- AI convert maps the bare .small class to the fs-sm font-size attribute universally, not only on badge and composite paths - FIXED
- Added flex_direction, flex_wrap, gap and ratio field families to the container so the flex/gap/aspect-ratio utilities map to attributes instead of spilling - ADDED
- Added the fw-medium token to the shared font_weight enum - ADDED
- Fixed the flex_align_self enum, which listed align-items-* values instead of align-self-*, and mapped it independent of the editor container gate - FIXED
- Enabled the font_size control on the container so container font-size utilities map to an attribute - CHANGED
- AI convert absorbs a chip's align-self-* utility when folding an icon composite - FIXED
- AI convert consumes background declarations from inline style (gradient, custom color, image, and the gradient-text combo) into the bg attribute family instead of dropping them, mapping only where the block declares the field and rejecting unsafe values - ADDED
- AI convert consumes a non-transparent inline color into the text_color custom pair, ordered after the gradient-text combo so a combo's transparent color stays a companion - ADDED
- AI convert repairs invalid flex gap utilities on a row by rewriting them to the gutter family (gap to g, row-gap to gy, column-gap to gx), reported under a repairs key instead of as loss - ADDED
- CarouselFields::args() shows no arrows when the arrows setting is saved as None; an empty value was read as not set and gave edge arrows - FIXED
- Block editor: clicking a link or submitting a form inside a block preview no longer navigates the editor canvas away; a click with Ctrl, Cmd, Shift or Alt held still opens the link - FIXED
- Shared REST client `AyeCode.api` (`assets/js/ayecode-api.js`, script handle `ayecode-api`): one client for every AyeCode product, registered on the front end and in the admin and loaded only where a product script lists it as a dependency; builds the URL from the REST root (plain permalinks included), sends the nonce only for a logged-in user, refreshes an invalid nonce once and retries, and rejects with one error shape (`code`, `message`, `status`, `data`, `transport`). See `docs/dev/rest-client.md` - ADDED
- REST helpers in `AyeCode\SuperDuper\Rest`: `Permissions::public_request()` (the Origin check for routes anonymous visitors call), `Fragment::response()` and `Fragment::capture()` (the `{ "html": ... }` envelope for routes that return HTML) - ADDED

## [3.0.9-beta] — 2026-09-14
- enqueue_scripts() method added so a block loads its assets only when it actually renders - ADDED
- ayecode_sd_registered_blocks filter added to allow any registered block to be disabled globally - ADDED
- ayecode_sd_register() output_types now defaults to block and shortcode, widget support is opt-in - CHANGED
- Standard block settings tab and field-group structure documented in docs/dev/block-building.md - ADDED
- Block building reference moved from .claude/commands to docs/dev/block-building.md - CHANGED
- Documentation moved under docs/dev/ so the AI docs scanner picks it up - CHANGED
- hello-world.php and the doc examples now register via ayecode_sd_register() instead of register_widget()/new - CHANGED
- Additional CSS field added by WP is breaking out of our tabs - FIXED
- Bug with some select items rendering as an array in JSON instead of object - FIXED
- Added API endpoint for discovering blocks and getting block details - ADDED

## [3.0.8-beta] — 2026-05-18
- font_italic field removed from add_typography_group() as it is part for font_weight field - CHANGED
- added helper function ayecode_get_current_url( $with_query_string = true ) - ADDED
- add_responsive_margins() and add_responsive_paddings() functions third param changed to allow individual overrides - CHANGED
- Update the super-duper-block command with new options - CHANGED
- Several improvements for BlockArgument group methods - CHANGED

## [3.0.7-beta] — 2026-05-11
- Added 'is_slug' param for text inputs to force slug format - ADDED
- Package loader is not respecting load order due to AI slop - FIXED
- Added new fields to the block arguments builder - ADDED
- Deprecation notices for deprecated functions - ADDED
- Claude command added for converting blocks to use new BlockArguments() class - ADDED
- New function added for getting colors  ayecode_get_sd_colors() - ADDED

## [3.0.6-beta] — 2026-04-30
- Field builder refactor to new standards - CHANGED
- ayecode_sd_register() function added to register blocks for better efficiency - ADDED
- 
## [3.0.5-beta] — 2026-04-29
- Large refactor to AyeCode Package standards - CHANGED

## [3.0.3] — 2025-TBD
- Huge improvements in all aspects; complete rewrite for speed and efficiency - CHANGED
- Empty params now removed from output - CHANGED
- Blocks no longer contain full shortcode; sizes significantly reduced - CHANGED
- Block now created by JS from JSON config - CHANGED
- Transforms feature added to allow blocks to transform to and from other blocks - ADDED
- Block block_group_tabs settings changed to use a group ID and title to prevent broken arguments when translated - FIXED
- Block arguments "group" should now use the group ID string and not a translatable string - CHANGED

## [1.2.23] — 2025-06-18
- Single quote in setting default attribute causes JS error - FIXED

## [1.2.22] — 2025-04-17
- Extra sanitation for widget titles - ADDED

## [1.2.21] — 2025-03-27
- Added more container class options for creating list groups - ADDED

## [1.2.20] — 2025-03-20
- Advance Search Filters options are not available in Bricks GD > Search element - FIXED
- GD > Map bricks element don't render map zoom control - FIXED

## [1.2.19] — 2025-02-20
- BS > Nav Item hide block condition is not working - FIXED

## [1.2.18] — 2025-02-06
- Fixed processing of rules with missing validators - FIXED

## [1.2.17] — 2025-01-09
- Added extensibility for block visibility field settings via hooks, filters and jQuery triggers - ADDED

## [1.2.16] — 2024-12-12
- Changes for Bricks output class to add AyeCode UI class and show icons as icon picker - ADDED

## [1.2.15] — 2024-11-28
- Class added for Bricks element conversion - ADDED

## [1.2.14] — 2024-11-12
- widget_title_tag param now filtered by allowed tags list - CHANGED

## [1.2.13] — 2024-10-10
- sd_template_page_options() not allowing child page selection - FIXED
- Filter added `sd_template_page_options_limit` to adjust the 500 pages limit - ADDED
- Multiple blocks with taxonomy linking feature can cause ajax query to loop and freeze browser - FIXED
- __experimentalGetPreviewDeviceType is deprecated - FIXED

## [1.2.10] — 2024-10-08
- Selecting multiple similar blocks with different settings can cause editor to freeze - FIXED
- Blocks with content already set will not call a refresh on load - CHANGED
- New shortcode param could cause some blocks to call the render callback twice on each change - FIXED

## [1.2.9] — 2024-09-12
- Template get_pages call changed to custom query for better memory management - CHANGED

## [1.2.7] — 2024-08-29
- Fix conflicts with UpSolution Core plugin - FIXED

## [1.2.6] — 2024-07-18
- render_block hook only had 2 args prior to WP 5.9 which could cause fatal error when running WP < 5.9 - FIXED

## [1.2.5] — 2024-07-17
- Non FSE themes can fail to render templates with blocks - FIXED

## [1.2.4] — 2024-07-16
- Some blocks not being wrapped inside the block wrapper - FIXED
- Issue with blocks with no arguments not adding shortcode argument - FIXED

## [1.2.2] — 2024-07-12
- Blocks with `block-save-return` set should not have a sd_shortcode argument - FIXED

## [1.2.1] — 2024-07-10
- `html` argument not wrapped correctly in shortcode with new system for blocks - FIXED
- Hide advanced border options when border color selected to none - FIXED

## [1.2.0] — 2024-07-09
- Added color options for upcoming dark mode feature - ADDED
- Improvements to blocks to help prevent broken blocks - CHANGED
- Blocks now store shortcodes in block param and not in the content - CHANGED

## [1.1.45] — 2024-06-20
- Yoast SEO conflict causes JS error on post edit pages - FIXED

## [1.1.44] — 2024-06-13
- Width and Height helper functions added - ADDED
- Undefined array key warning - FIXED

## [1.1.43] — 2024-06-05
- example block attribute now works for block previews - ADDED
- Block previews now enabled by default (set example as false to disable) - CHANGED
- viewportWidth can be set in example attribute to set the preview viewport width - ADDED
- example argument can be set on individual arguments to pass as the example - ADDED
- `parent` and `allowedBlocks` block arguments now supported - ADDED

## [1.1.41] — 2024-05-22
- placeholder.png replaced with inline SVG for better block template compatibility - CHANGED

## [1.1.40] — 2024-05-16
- Block Visibility condition not working for CPT non-supported fields - FIXED
- Block label dynamic name not working for containers - FIXED

## [1.1.39] — 2024-04-18
- Better block recovery - CHANGED

## [1.1.38] — 2024-04-16
- Escape shortcode param names - ADDED
- Better block recovery - CHANGED

## [1.1.37] — 2024-04-11
- Font size option as inherit could output a 0 as a class - FIXED
- Block rename functionality removed by default and added back with new function metadata_name = sd_get_custom_name_input() - CHANGED
- Show eye icon in block list view when visibility conditions are set - ADDED

## [1.1.36] — 2024-03-26
- Added helper functions for link attributes - ADDED

## [1.1.35] — 2024-03-13
- Add style multiselect field for Elementor editor - CHANGED

## [1.1.34] — 2024-02-15
- Post Author support added in Block Visibility - ADDED

## [1.1.33] — 2024-01-25
- Escape new line characters from option label - FIXED

## [1.1.32] — 2023-12-14
- Update textdomain - CHANGED
- Escape placeholder to prevent JS error - FIXED
- Site editor sidebar navigation auto closed - FIXED

## [1.1.31] — 2023-11-DD
- Detect Bricks builder preview - ADDED

## [1.1.30] — 2023-10-DD
- element_require condition is not working with checkbox - FIXED

## [1.1.29] — 2023-10-DD
- Show device type name with title for multi-device option setting - CHANGED
- element_require condition is not working with checkbox - FIXED

## [1.1.28] — 2023-09-DD
- Shortcode button added twice in the page content editor - FIXED

## [1.1.27] — 2023-08-DD
- Tablet padding option values are not working properly - FIXED

## [1.1.26] — 2023-07-DD
- Attempt auto recovery block on non edit template mode - CHANGED

## [1.1.25] — 2023-06-DD
- Undefined array key "title" thrown for some blocks when using Avada - FIXED

## [1.1.24] — 2023-05-DD
- Gallery block shows image when requested image size doesn't exist - FIXED
- Gallery block shows JS error when image title contains multiple single quote - FIXED

## [1.1.23] — 2023-04-DD
- Type missing ; causing error - FIXED

## [1.1.22] — 2023-03-DD
- Avada converts checkbox to select dropdown; don't save empty value - CHANGED
- Check preview for Kallyas theme Zion builder editor - ADDED
- PHP notice of argument must be of type array, null given - FIXED

## [1.1.21] — 2023-02-DD
- New line character in translation results in JS error - FIXED
- Background Gradient picker broken after WP update - FIXED

## [1.1.20] — 2023-01-DD
- WP installs less than 5.9 can throw fatal error for render_block filter - FIXED

## [1.1.19] — 2022-12-DD
- Block Visibility feature added - ADDED

## [1.1.18] — 2022-11-DD
- Added helper function for float inputs - ADDED

## [1.1.17] — 2022-10-DD
- Block tab groups mismatch causes JS error - FIXED

## [1.1.16] — 2022-09-DD
- Better block auto-recovery - ADDED
- Functions added to support BS5 changes and new features - ADDED

## [1.1.15] — 2022-08-DD
- Prevent duplicate CPT sort options API requests - FIXED

## [1.1.14] — 2022-07-DD
- Helper functions for BS5 added - ADDED
- Will try to auto-recover blocks in editor - ADDED
- Single apostrophe will break block input settings - FIXED

## [1.1.11] — 2022-06-DD
- Functions added to build CSS for some hover args - ADDED
- Template parts auto recover blocks not working - FIXED
- Multiple taxonomies API requests can cause a loop - FIXED

## [1.1.10] — 2022-05-DD
- styleid argument now auto added to class list - ADDED

## [1.1.9] — 2022-04-DD
- Device type switcher not working on multiline items - FIXED
- Spacing option increased from 5 to 12 - ADDED
- MultiSelect inputs now show a clear button - ADDED

## [1.1.8] — 2022-03-DD
- Prevent JS error that breaks the GD block - FIXED
- Bug with justify content between helper function - FIXED

## [1.1.5] — 2022-02-DD
- Customize > Widgets section don't show advanced settings toggle button - FIXED
- Flex positioning helper functions - ADDED

## [1.1.4] — 2022-01-DD
- Hover animations helper functions - ADDED
- Flex layout helper classes - ADDED
- Constant added for version number SUPER_DUPER_VER - ADDED

## [1.1.3] — 2021-12-DD
- Preview mode can now be changed from block setting icon - ADDED
- text_color_custom now implemented for inline custom colors - ADDED

## [1.1.2] — 2021-11-DD
- BlockStrap theme color pickers will now add custom colors from FSE - ADDED

## [1.1.1] — 2021-10-DD
- props.id deprecated and replaced with props.clientId - FIXED
- Will now attempt to auto-recover all blocks - ADDED
- Nested blocks support - ADDED
- New input types supported for blocks: 'image' and 'images' - ADDED
- Many helper functions added for input arguments - ADDED
- Font Awesome icons for block icons updated to 5.15.4 - CHANGED

## [1.0.30] — 2021-09-DD
- Block icon not loading when WordPress installed on sub-directory - FIXED

## [1.0.29] — 2021-08-DD
- Shortcode button not working in editor on Divi theme builder - FIXED

## [1.0.28] — 2021-07-DD
- Some extra escaping block parameters - CHANGED
- Block editor multi-select dropdown style issue - FIXED
- If tinyMCE is undefined the inserter can fail - FIXED
- block_show_advanced() sometimes has no arguments - FIXED

## [1.0.27] — 2021-06-DD
- Category settings loads only 10 categories on CPT change - FIXED
- Hook added to filter class & attributes for Elementor widget output - ADDED
- Functions file added for individual function calls - ADDED

## [1.0.26] — 2021-05-DD
- Error on setting array option value in block editor - FIXED

## [1.0.25] — 2021-04-DD
- PHP Warning if default field value not set - FIXED

## [1.0.24] — 2021-03-DD
- WP 5.7 Gutenberg widgets screen has JS error which breaks page saving - FIXED
- WP 5.7 Gutenberg widgets screen legacy widgets have no `show advanced` button - FIXED

## [1.0.23] — 2021-02-DD
- Rows argument now available to group arguments to the one row - ADDED

## [1.0.22] — 2021-01-DD
- Sometimes arguments are not set early enough when building block JS - FIXED

## [1.0.21] — 2020-12-DD
- Block Category can now update on post_type change - FIXED
- Non static method 'argument_values' should not be called statically - FIXED

## [1.0.20] — 2020-11-DD
- On change content don't compare the actual content, only attributes - CHANGED
- Call AUI init JS function if defined on each block edit - ADDED
- is_preview() now included block preview - CHANGED
- Empty block previews can show broken class input - FIXED
- color input for block now uses colorPicker - CHANGED

## [1.0.19] — 2020-10-DD
- Put non grouped block settings in to a "settings" group - CHANGED

## [1.0.18] — 2020-09-DD
- Conflicts with fusion builder elements - FIXED
- Oxygen builder preview detection - ADDED
- Elementor editor widget section types have no styling - FIXED

## [1.0.17] — 2020-08-DD
- Title & description in block editor shows escaped special characters - FIXED
- Widget advanced settings button line-height too tall - FIXED

## [1.0.16] — 2020-07-DD
- wp.editor is deprecated, updated to wp.blockEditor - CHANGED
- textarea field type now supported - ADDED
- `html` special field name added that will allow HTML by making it an enclosing shortcode - ADDED
- `no_wrap` special field name added that will prevent the wrapping div being added - ADDED
