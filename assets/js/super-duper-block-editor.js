/**
 * WP Super Duper Universal Block Editor Script
 *
 * This file contains the universal JavaScript logic for registering and rendering
 * all Super Duper blocks. This script is intended to be loaded only once on
 * the block editor page. It reads a JSON configuration from PHP to build each block.
 *
 * @version 2.2.1 (jQuery Removed, AJAX Fixed)
 */

// Global registry for custom functions accessible by Super Duper blocks.
window.sdBlockFunctions = window.sdBlockFunctions || {};

// Global registries for custom, pre-defined block editor components.
window.sdBlockEditComponents = window.sdBlockEditComponents || {};
window.sdBlockSaveComponents = window.sdBlockSaveComponents || {};
window.sdBlockInputComponents = window.sdBlockInputComponents || {};

// Global cache for dependent field options to prevent duplicate API calls
window.sdDependentFieldCache = window.sdDependentFieldCache || {};

// The device icon on a row with a device_type, called from the onclick the Gutenberg trait prints.
window.sd_show_view_options = window.sd_show_view_options || function(icon) {
	if (!icon) {
		return;
	}
	if (icon.innerHTML.length) {
		icon.innerHTML = '';
		return;
	}
	const devices = [['Desktop', 'desktop'], ['Tablet', 'tablet'], ['Mobile', 'smartphone']];
	const menu = document.createElement('div');
	menu.className = 'position-absolute d-flex flex-column bg-white p-1 rounded border shadow-lg';
	menu.style.top = '-80px';
	menu.style.left = '-5px';
	devices.forEach(function(device, index) {
		const item = document.createElement('div');
		item.className = 'dashicons dashicons-' + device[1] + (index < devices.length - 1 ? ' mb-1' : '');
		item.addEventListener('click', function() {
			window.sd_set_view_type(device[0]);
		});
		menu.appendChild(item);
	});
	icon.appendChild(menu);
};

// Switch the editor preview device. setDeviceType landed in WP 6.5, the experimental calls are the fallback.
window.sd_set_view_type = window.sd_set_view_type || function(device) {
	const editor = window.wp && wp.data ? wp.data.dispatch('core/editor') : null;
	if (editor && typeof editor.setDeviceType === 'function') {
		editor.setDeviceType(device);
		return;
	}
	const legacy = wp.data.dispatch('core/edit-site') || wp.data.dispatch('core/edit-post');
	if (legacy && typeof legacy.__experimentalSetPreviewDeviceType === 'function') {
		legacy.__experimentalSetPreviewDeviceType(device);
	}
};

(function(wp) { // MODIFICATION: Removed jQuery ($) from the function parameters.
	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		console.error('Super Duper: A required WordPress script package is not available.');
		return;
	}

	const { blocks, element, blockEditor, components, i18n } = wp;

	// Documents that already carry the navigation guard (admin page, canvas iframe).
	const guardedDocuments = new WeakSet();

	/**
	 * Stop links and forms inside our blocks from navigating the editor away.
	 *
	 * Only the default action is cancelled, so the click still selects the block and reaches
	 * Bootstrap toggles. A click with a modifier key is left alone.
	 */
	const guardBlockNavigation = (doc) => {
		if (!doc || guardedDocuments.has(doc)) return;
		guardedDocuments.add(doc);

		// The nearest block wrapper decides, so a nested core block keeps core's behavior.
		const inOurBlock = (node) => {
			const block = node && node.closest ? node.closest('[data-block][data-type]') : null;
			return !!block && !!window.sdRegisteredBlocks && window.sdRegisteredBlocks.has(block.getAttribute('data-type'));
		};

		doc.addEventListener('click', (event) => {
			if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
			const link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
			if (link && inOurBlock(link)) event.preventDefault();
		}, true);

		doc.addEventListener('submit', (event) => {
			if (inOurBlock(event.target)) event.preventDefault();
		}, true);
	};
	const lastFocusedInput = {
		element: null,
		name: null,
	};

	/**
	 * The dynamic data tag the caret of a text field sits in or right after, if any,
	 * so the picker can open it for editing and replace it rather than insert.
	 */
	const dynamicTagAtCaret = (name) => {
		const input = lastFocusedInput.element;
		const grammar = window.sdDynamicDataGrammar;
		if (!grammar || !input || lastFocusedInput.name !== name || input.selectionStart !== input.selectionEnd) {
			return null;
		}
		return grammar.findAt(input.value, input.selectionStart);
	};

	/**
	 * Put a tag from the picker into a text field: over the tag at the caret, over the
	 * selection, or at the end when the field was never focused.
	 */
	const insertDynamicTag = (name, dataTag, attributes, setAttributes) => {
		const input = lastFocusedInput.element;
		if (!input || lastFocusedInput.name !== name) {
			const currentValue = attributes[name] || '';
			setAttributes({ [name]: (currentValue ? currentValue + ' ' : '') + dataTag });
			return;
		}
		const match = dynamicTagAtCaret(name);
		const start = match ? match.offset : input.selectionStart;
		const end = match ? match.offset + match.length : input.selectionEnd;
		setAttributes({ [name]: input.value.substring(0, start) + dataTag + input.value.substring(end) });
	};

	// CSS class constants
	const HELP_CLASS = 'components-base-control__help fs-xs text-muted mt-n2';

	const { createElement: el, useState, useEffect, Fragment, useRef, useMemo } = element;
	const { __ } = i18n;
	const { registerBlockType, createBlock } = blocks;
	const { InspectorControls, BlockControls, RichText, useBlockProps, MediaUpload, MediaUploadCheck, InnerBlocks } = blockEditor;
	const { PanelBody, TabPanel, TextControl, InputControl, TextareaControl, SelectControl, RangeControl, CheckboxControl, ToggleControl, Button, ColorPicker, Notice, BaseControl, ResponsiveWrapper, ToolbarGroup, ToolbarButton, FocalPointPicker, GradientPicker } = components;

	/**
	 * What a field's dynamic_data setting limits the picker to: the kinds of value a tag
	 * may give. A number field only takes number tags; any other field may name the kinds
	 * itself, as 'url' or ['text', 'url'], and with a plain true takes every tag.
	 */
	const dynamicDataReturns = (config) => {
		const setting = config.dynamic_data;
		if (Array.isArray(setting)) {
			return setting;
		}
		if (typeof setting === 'string' && ['text', 'html', 'url', 'number'].includes(setting)) {
			return [setting];
		}
		return config.type === 'number' ? ['number'] : null;
	};

	/**
	 * A number field holding a dynamic data tag. The tag stands in for the input, so the
	 * field is only ever a number or a tag: click it to change the tag, clear it to get
	 * the number input back.
	 */
	/**
	 * The focal point picker of a background video. A video file is shown as it is; for
	 * YouTube and Vimeo the picker shows the provider's preview image, which for Vimeo
	 * has to be looked up.
	 */
	/**
	 * Offers to copy a YouTube or Vimeo video's preview image into the media library
	 * and use it as the block's image, which loads faster than the provider's copy.
	 */
	const VideoPosterImport = ({ url, onImport }) => {
		const video = typeof sd_parse_background_video === 'function' ? sd_parse_background_video(url) : null;
		const [busy, setBusy] = useState(false);
		const [error, setError] = useState('');

		if (!video || video.type === 'file') {
			return null;
		}

		const run = () => {
			setBusy(true);
			setError('');
			wp.apiFetch({ path: '/ayecode/v3/background-video/poster', method: 'POST', data: { url: url } })
				.then((image) => onImport(image))
				.catch((failure) => {
					setError((failure && failure.message) || __('The preview image could not be imported.', 'ayecode-connect'));
					setBusy(false);
				});
		};

		return el('div', { style: { marginBottom: '16px' } },
			el(Notice, { status: error ? 'error' : 'info', isDismissible: false },
				error || (video.type === 'youtube'
					? __('The image shown before the video plays is loaded from YouTube. Import it to your media library for a faster page.', 'ayecode-connect')
					: __('The image shown before the video plays is loaded from Vimeo. Import it to your media library for a faster page.', 'ayecode-connect'))
			),
			el(Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: run, style: { marginTop: '8px' } }, __('Import preview image', 'ayecode-connect'))
		);
	};

	const VideoFocalPoint = ({ url, value, onChange }) => {
		const video = typeof sd_parse_background_video === 'function' ? sd_parse_background_video(url) : null;
		const key = video ? video.type + ':' + (video.id || video.url) : '';
		const [preview, setPreview] = useState('');

		useEffect(() => {
			let current = true;
			setPreview('');

			if (!video) {
				return;
			}

			if (video.type === 'file') {
				setPreview(video.url);
			} else if (video.type === 'youtube') {
				// The one size every video has without black bars.
				setPreview('https://i.ytimg.com/vi/' + video.id + '/mqdefault.jpg');
			} else {
				const page = 'https://vimeo.com/' + video.id + (video.hash ? '/' + video.hash : '');
				window.fetch('https://vimeo.com/api/oembed.json?width=640&url=' + encodeURIComponent(page))
					.then((response) => (response.ok ? response.json() : null))
					.then((data) => {
						if (current && data && data.thumbnail_url) {
							setPreview(data.thumbnail_url);
						}
					})
					.catch(() => {});
			}

			return () => {
				current = false;
			};
		}, [key]);

		// The space keeps the field's help text, which pulls itself up, off the picker's inputs.
		return preview ? el('div', { style: { marginBottom: '16px' } }, el(FocalPointPicker, { url: preview, value: value, onChange: onChange })) : null;
	};

	const DynamicNumberTag = ({ tag, returns, onChange, onClear }) => {
		const [isOpen, setOpen] = useState(false);
		const Modal = window.sdBlockTools?.DynamicDataModal;

		return el(Fragment, null,
			el('div', { style: { display: 'flex' } },
				el(Button, {
					variant: 'secondary',
					__next40pxDefaultSize: true,
					onClick: () => setOpen(true),
					title: __('Change dynamic data', 'ayecode-connect'),
					style: { flex: 1, minWidth: 0, justifyContent: 'flex-start', borderTopRightRadius: 0, borderBottomRightRadius: 0 }
				},
					el('i', { className: 'fas fa-database', 'aria-hidden': 'true', style: { marginRight: '8px' } }),
					el('code', { style: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', background: 'none', padding: 0 } }, tag)
				),
				el(Button, {
					variant: 'secondary',
					__next40pxDefaultSize: true,
					icon: 'no-alt',
					label: __('Remove dynamic data', 'ayecode-connect'),
					onClick: onClear,
					style: { marginLeft: '-1px', borderTopLeftRadius: 0, borderBottomLeftRadius: 0 }
				})
			),
			isOpen && Modal ? el(Modal, { isOpen: true, initialTag: tag, returns, onSelect: onChange, onClose: () => setOpen(false) }) : null
		);
	};

	// ++ START: Placeholder for blocks whose AyeCode plugin is not active
	// Only the edit view of core/missing changes; its save output keeps the original markup.
	const { Placeholder } = components;
	const { sprintf } = i18n;

	/**
	 * Match a missing block's original name against the plugin map localized from PHP.
	 * Exact block names win over a namespace match, since some add-on blocks register
	 * under another plugin's namespace. Returns null when no plugin claims the block.
	 */
	const findMissingBlockPlugin = (originalName) => {
		const data = window.sdMissingBlockPlugins;
		if (!data || !data.plugins || typeof originalName !== 'string' || originalName.indexOf('/') === -1) {
			return null;
		}
		const namespace = originalName.split('/')[0];
		let byNamespace = null;
		for (const file of Object.keys(data.plugins)) {
			const plugin = data.plugins[file];
			if (plugin.blocks && Object.prototype.hasOwnProperty.call(plugin.blocks, originalName)) {
				return { plugin, title: plugin.blocks[originalName] };
			}
			if (!byNamespace && (plugin.namespaces || []).indexOf(namespace) !== -1) {
				byNamespace = plugin;
			}
		}
		return byNamespace ? { plugin: byNamespace, title: '' } : null;
	};

	/**
	 * A readable title from a block name such as geodirlocation/geodir-location-widget-locations.
	 */
	const tidyMissingBlockTitle = (originalName, prefixes) => {
		let part = originalName.split('/')[1] || originalName;
		for (const prefix of prefixes || []) {
			if (prefix && part.indexOf(prefix) === 0) {
				part = part.slice(prefix.length);
				break;
			}
		}
		return part.split('-').filter(Boolean).map((word) => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');
	};

	const MissingAyeCodeBlock = ({ clientId, originalName, plugin, title }) => {
		const strings = (window.sdMissingBlockPlugins && window.sdMissingBlockPlugins.i18n) || {};
		const blockProps = useBlockProps({ className: 'sd-missing-block' });
		const blockTitle = title || tidyMissingBlockTitle(originalName, plugin.prefixes);
		const actionLabel = sprintf(strings[plugin.status === 'inactive' ? 'activate' : (plugin.action && plugin.action.indexOf('plugin-install.php') !== -1 ? 'install' : 'get')] || '%s', plugin.name);
		const instructions = sprintf(strings.returns || '', plugin.name)
			+ (plugin.status === 'inactive' && plugin.action ? ' ' + (strings.reload || '') : '');

		// Opened in a new tab so unsaved edits in this one are not lost.
		return el('div', blockProps,
			el(Placeholder, {
				icon: 'admin-plugins',
				label: sprintf(strings.needs || '%1$s needs %2$s.', blockTitle, plugin.name),
				instructions,
			},
				plugin.action ? el(Button, {
					variant: 'primary',
					href: plugin.action,
					target: '_blank',
					rel: 'noopener noreferrer',
				}, actionLabel) : null,
				el(Button, {
					variant: 'link',
					isDestructive: true,
					onClick: () => wp.data.dispatch('core/block-editor').removeBlock(clientId),
				}, strings.remove || 'Remove block')
			)
		);
	};

	// A setting saved with another type than the block declares is thrown away by the
	// block parser, without a word, before the block is ever shown. v2 saved a number
	// setting as a JSON number and a few checkboxes as "1", while v3 declares every
	// number as a string, so opening a v2 template lost its excerpt length, sticky
	// offset, custom font size and the like, and saving it made the loss permanent.
	// The parser hands over the settings as they were saved: any it dropped for its
	// type alone is put back in the declared type.
	if (wp.hooks) {
		wp.hooks.addFilter('blocks.getBlockAttributes', 'ayecode/super-duper/typed-attributes', (blockAttributes, blockType, innerHTML, saved) => {
			const schema = blockType && blockType.attributes;

			if (!schema || !schema.sd_shortcode || !saved || typeof saved !== 'object') {
				return blockAttributes;
			}

			let typedAttributes = null;

			Object.keys(saved).forEach((key) => {
				const definition = schema[key];
				const value = saved[key];
				let typed;

				if (!definition || value === null || value === undefined) {
					return;
				}

				if (definition.type === 'string' && typeof value === 'number') {
					typed = String(value);
				} else if (definition.type === 'string' && typeof value === 'boolean') {
					typed = value ? '1' : '';
				} else if (definition.type === 'boolean' && typeof value !== 'boolean') {
					typed = value === 1 || value === '1' || value === 'true';
				} else if (definition.type === 'array' && typeof value === 'string') {
					typed = value === '' ? [] : value.split(',');
				} else {
					return;
				}

				typedAttributes = typedAttributes || { ...blockAttributes };
				typedAttributes[key] = typed;
			});

			return typedAttributes || blockAttributes;
		});
	}

	if (wp.hooks && wp.data) {
		wp.hooks.addFilter('editor.BlockEdit', 'ayecode/super-duper/missing-block', (BlockEdit) => (props) => {
			if (props.name !== 'core/missing') {
				return el(BlockEdit, props);
			}
			const originalName = props.attributes && props.attributes.originalName;
			const match = findMissingBlockPlugin(originalName);
			if (!match) {
				return el(BlockEdit, props);
			}
			return el(MissingAyeCodeBlock, { clientId: props.clientId, originalName, plugin: match.plugin, title: match.title });
		});
	}
	// ++ END: Placeholder for blocks whose AyeCode plugin is not active

	// Hide WP's BlockInspector "Advanced" PanelBody for SD blocks. We render our own
	// "Additional CSS" textarea inside SD's tabbed inspector that writes to the same
	// attributes.style.css path, so WP's duplicate would otherwise sit at the bottom
	// of the inspector. We can't selectively disable just the UI HOC (the customCSS
	// supports flag also gates the useStyleOverride live-preview HOC), so we keep WP's
	// UI registered (for live preview) and visually hide it.
	window.sdRegisteredBlocks = window.sdRegisteredBlocks || new Set();
	(function setupSDAdvancedHide() {
		if (window.sdAdvancedHideInstalled) return;
		window.sdAdvancedHideInstalled = true;
		const style = document.createElement('style');
		style.setAttribute('data-sd', 'hide-wp-advanced');
		style.textContent = 'body.sd-block-selected .block-editor-block-inspector__advanced{display:none!important;}';
		document.head.appendChild(style);
		if (wp.data && wp.data.subscribe) {
			wp.data.subscribe(() => {
				const sel = wp.data.select('core/block-editor');
				if (!sel) return;
				const block = sel.getSelectedBlock();
				const isSD = !!(block && window.sdRegisteredBlocks.has(block.name));
				document.body.classList.toggle('sd-block-selected', isSD);
			});
		}
	})();

	/**
	 * Utility Functions for Dependent Fields
	 */

	/**
	 * Resolves a path template by replacing {field} placeholders with actual attribute values
	 * @param {string} template - The path template with placeholders (e.g., '/wp/v2/{post_type}/categories')
	 * @param {Object} attributes - The block attributes
	 * @returns {string} - The resolved path
	 */
	const resolvePath = (template, attributes) => {
		if (!template || typeof template !== 'string') {
			return template;
		}
		return template.replace(/\{(\w+)\}/g, (match, fieldName) => {
			const value = attributes[fieldName];
			return value !== undefined && value !== null ? value : '';
		});
	};

	/**
	 * Maps REST API response data to select options format
	 * @param {Array} data - The API response data
	 * @param {string} format - The mapping format ('default', 'custom')
	 * @returns {Array} - Array of {label, value} objects
	 */
	const mapRestResponse = (data, format = 'default') => {
		if (!Array.isArray(data)) {
			return [];
		}

		if (format === 'default') {
			// Handle WordPress REST API standard formats
			return data.map(item => {
				// For taxonomies (categories, tags, etc.)
				if (item.name && item.id) {
					return { label: item.name, value: item.id };
				}
				// For posts with rendered title
				if (item.title && item.title.rendered) {
					return { label: item.title.rendered, value: item.id };
				}
				// Fallback
				return { label: item.name || item.title || item.id, value: item.id };
			});
		}

		return data;
	};

	/**
	 * Sanitizes a value to a URL-safe slug: lowercase, spaces to hyphens, strips non-alphanumeric chars.
	 * Used by text fields with is_slug: true, mirroring WP's HTML anchor input behaviour.
	 * @param {*} val - Raw input value
	 * @returns {string}
	 */
	const sanitizeSlug = (val) => String(val || '').toLowerCase().replace(/\s+/g, '-').replace(/[^a-z0-9-]/g, '');

	/**
	 * Fetches dependent field options based on configuration
	 * @param {Object} config - The depends_on configuration
	 * @param {*} parentValue - The value of the parent field
	 * @param {Object} attributes - All block attributes
	 * @param {Function} setOptions - State setter for options
	 * @param {Function} setLoading - State setter for loading status
	 * @returns {Promise} - Resolves when fetch is complete
	 */
	const fetchDependentOptions = async (config, parentValue, attributes, setOptions, setLoading) => {
		if (!config || !config.fetch_type) {
			return;
		}

		// If parent value is empty, clear options
		if (!parentValue || parentValue === '' || parentValue === '0') {
			setOptions([]);
			return;
		}

		const { fetch_type, rest_path, cache_key, map_response, default_option } = config;

		if (fetch_type === 'rest' && rest_path) {
			const resolvedPath = resolvePath(rest_path, attributes);
			const cacheKey = cache_key ? `${cache_key}:${parentValue}` : `rest:${resolvedPath}`;
			const fetchingKey = `__fetching__${cacheKey}`;

			// Check cache first
			if (window.sdDependentFieldCache[cacheKey]) {
				setOptions(window.sdDependentFieldCache[cacheKey]);
				setLoading(false);
				return;
			}

			// Check if already fetching (prevents race condition double-fetch)
			if (window.sdDependentFieldCache[fetchingKey]) {
				return;
			}

			// Mark as fetching
			window.sdDependentFieldCache[fetchingKey] = true;

			// Set loading state
			setLoading(true);

			try {
				// Fetch from REST API
				const response = await wp.apiFetch({ path: resolvedPath });

				// Map response to options format
				const mappedOptions = mapRestResponse(response, map_response || 'default');

				// Add default option if configured
				const finalOptions = default_option
					? [default_option, ...mappedOptions]
					: mappedOptions;

				// Cache the result
				window.sdDependentFieldCache[cacheKey] = finalOptions;

				// Clear fetching flag
				delete window.sdDependentFieldCache[fetchingKey];

				// Update state
				setOptions(finalOptions);
			} catch (error) {
				console.error('Super Duper: Error fetching dependent field options:', error);
				setOptions([{ label: 'Error loading options', value: '' }]);

				// Clear fetching flag on error too
				delete window.sdDependentFieldCache[fetchingKey];
			} finally {
				setLoading(false);
			}
		}
	};

	const DeviceSwitcherIcon = ({ isInlineRow }) => {
		const [isPopoverVisible, setPopoverVisible] = useState(false);
		const deviceType = wp.data.useSelect(select => select('core/editor')?.getDeviceType() || 'Desktop', []);
		const dashiconMap = { Desktop: 'desktop', Tablet: 'tablet', Mobile: 'smartphone' };
		const icon = dashiconMap[deviceType] || 'desktop';

		const setDeviceType = (type) => {
			wp.data.dispatch('core/editor').setDeviceType(type);
			setPopoverVisible(false);
		};

		const popoverStyle = {
			position: 'absolute',
			right: isInlineRow ? '-8px' : '-6px',
			bottom: isInlineRow ? '20px' : '20px',
			backgroundColor: 'white',
			border: '1px solid #ccc',
			borderRadius: '3px',
			padding: '4px',
			zIndex: 99999,
			display: 'flex',
			flexDirection: 'column',
			gap: '4px',
			boxShadow: '0 3px 6px rgba(0,0,0,0.1)',
		};

		return el('span', {className: 'sd-device-switcher-wrapper'},
			el('span', {className: 'sd-device-switcher', style: {position:  'relative'}},
				el('span', {
					className: `dashicons dashicons-${icon}`,
					style: {cursor: 'pointer', color: 'var(--wp-admin-theme-color)'},
					onClick: (e) => {
						e.stopPropagation();
						setPopoverVisible(!isPopoverVisible);
					},
				}),
				isPopoverVisible && el('div', {style: popoverStyle},
					el(Button, { isSmall: true, icon: 'desktop', style: {color: 'var(--wp-admin-theme-color)'}, onClick: () => setDeviceType('Desktop') }),
					el(Button, { isSmall: true, icon: 'tablet', style: {color: 'var(--wp-admin-theme-color)'}, onClick: () => setDeviceType('Tablet') }),
					el(Button, { isSmall: true, icon: 'smartphone', style: {color: 'var(--wp-admin-theme-color)'}, onClick: () => setDeviceType('Mobile') })
				)
			)
		);
	};

	/**
	 * Parses an element_require string into a structured logic object.
	 *
	 * Accepts what JavaScript would: nested brackets, && binding tighter than ||, and ! before
	 * a term or group. A term is `[%name%]`, `[%name%:checked]` or `[%name%] <op> <value>`.
	 *
	 * @param {string} str - The condition string.
	 * @returns {object|null} The structured logic object, or null when there is nothing to test.
	 */
	function parseLegacyRequireString(str) {
		if (!str || typeof str !== 'string' || !str.trim()) return null;
		const tokenRe = /\s*(\[%([\w-]+)%(:checked)?\]|&&|\|\||===|!==|==|!=|<=|>=|<|>|!|\(|\)|"((?:[^"\\]|\\.)*)"|'((?:[^'\\]|\\.)*)'|-?\d+(?:\.\d+)?|true|false|[^\s()!&|=<>"']+)/gy;
		const tokens = [];
		let m;
		tokenRe.lastIndex = 0;
		while ((m = tokenRe.exec(str)) !== null) {
			if (m[2] !== undefined) {
				tokens.push({ type: 'attr', name: m[2], checked: !!m[3] });
			} else if (m[4] !== undefined || m[5] !== undefined) {
				tokens.push({ type: 'value', value: m[4] !== undefined ? m[4] : m[5] });
			} else if (/^-?\d/.test(m[1])) {
				tokens.push({ type: 'value', value: parseFloat(m[1]) });
			} else if (m[1] === 'true' || m[1] === 'false') {
				tokens.push({ type: 'value', value: m[1] === 'true' });
			} else if (/^(&&|\|\||===|!==|==|!=|<=|>=|<|>|!|\(|\))$/.test(m[1])) {
				tokens.push({ type: 'op', value: m[1] });
			} else {
				tokens.push({ type: 'value', value: m[1] });
			}
			if (tokenRe.lastIndex >= str.length) break;
		}
		if (!tokens.length) return null;

		let pos = 0;
		const peek = () => tokens[pos];
		const take = () => tokens[pos++];
		const isOp = (v) => peek() && peek().type === 'op' && peek().value === v;

		const parseTerm = () => {
			if (isOp('!')) {
				take();
				const inner = parseTerm();
				if (inner) inner.negate = !inner.negate;
				return inner;
			}
			if (isOp('(')) {
				take();
				const inner = parseOr();
				if (isOp(')')) take();
				return inner;
			}
			const tok = peek();
			if (!tok) return null;
			take();
			if (tok.type !== 'attr') {
				// A stray value or operator: skip it rather than hide the field over a typo.
				return null;
			}
			const condition = { attribute: tok.name, compare: 'exists' };
			if (tok.checked) return condition;
			const next = peek();
			if (next && next.type === 'op' && /^(===|!==|==|!=|<=|>=|<|>)$/.test(next.value)) {
				take();
				const val = peek();
				condition.compare = next.value.replace('===', '==').replace('!==', '!=');
				condition.value = val && val.type === 'value' ? take().value : '';
			}
			return condition;
		};

		const parseAnd = () => {
			const conditions = [];
			let term = parseTerm();
			if (term) conditions.push(term);
			while (isOp('&&')) {
				take();
				term = parseTerm();
				if (term) conditions.push(term);
			}
			if (!conditions.length) return null;
			return conditions.length === 1 ? conditions[0] : { operator: 'AND', conditions };
		};

		const parseOr = () => {
			const conditions = [];
			let group = parseAnd();
			if (group) conditions.push(group);
			while (isOp('||')) {
				take();
				group = parseAnd();
				if (group) conditions.push(group);
			}
			if (!conditions.length) return null;
			return conditions.length === 1 ? conditions[0] : { operator: 'OR', conditions };
		};

		const logic = parseOr();
		if (!logic) return null;
		return logic.operator ? logic : { operator: 'AND', conditions: [logic] };
	}

	/**
	 * Executes a pre-parsed logic object against attributes.
	 *
	 * Comparisons are loose, as they are in the shortcode builder: a checkbox is a boolean
	 * here and a "1" input there, and both must pass `=="1"`, `:checked` and `==""`.
	 *
	 * @param {object} logic - The structured logic object.
	 * @param {object} attributes - The block's attributes.
	 * @returns {boolean}
	 */
	function executeLogicObject(logic, attributes) {
		if (!logic || typeof logic !== 'object' || !logic.conditions || !logic.conditions.length) return true;

		const checkCondition = (condition) => {
			const { attribute, value } = condition;
			const compare = (condition.compare || 'exists').replace('===', '==').replace('!==', '!=');
			let actualValue = attributes[attribute];
			if (actualValue == null) actualValue = '';
			if (actualValue === true) actualValue = '1';
			if (actualValue === false) actualValue = '';
			let expected = value;
			if (expected === true) expected = '1';
			if (expected === false) expected = '';

			let result;
			switch (compare) {
				case '==': result = actualValue == expected; break; // eslint-disable-line eqeqeq
				case '!=': result = actualValue != expected; break; // eslint-disable-line eqeqeq
				case '>': result = actualValue > expected; break;
				case '<': result = actualValue < expected; break;
				case '>=': result = actualValue >= expected; break;
				case '<=': result = actualValue <= expected; break;
				case 'exists': result = !!actualValue; break;
				default: result = false;
			}
			return condition.negate ? !result : result;
		};

		const results = logic.conditions.map(condition =>
			condition.operator ? executeLogicObject(condition, attributes) : checkCondition(condition)
		);
		const result = logic.operator === 'OR' ? results.some(res => res === true) : results.every(res => res === true);
		return logic.negate ? !result : result;
	}

	/**
	 * Main dispatcher to handle requirements. Handles legacy strings and new logic objects.
	 * @param {string|object} requirement - The condition to evaluate.
	 * @param {object} attributes - The block's attributes.
	 * @returns {boolean}
	 */
	function evaluateRequirement(requirement, attributes) {
		if (typeof requirement === 'object' && requirement !== null) {
			return executeLogicObject(requirement, attributes);
		}
		if (typeof requirement === 'string') {
			const logicObject = parseLegacyRequireString(requirement);
			return executeLogicObject(logicObject, attributes);
		}
		return true;
	}


	function renderInlineControl(config, props) {
		const { attributes, setAttributes } = props;
		const { type, name, options, default: defaultValue, icon, title, help, desc } = config;
		const value = attributes[name] !== undefined ? attributes[name] : defaultValue;
		const controlHelp = help || desc;

		// SVG icons that can be used for any input type
		const svgIcons = {
			'box-top': `<svg title="${title}" width="20px" height="20px" viewBox="0 0 20 20"><rect x="5.518" y="2.186" width="8.964" height="2.482" fill="#272B2F"></rect><rect x="2.714" y="5.492" width="1.048" height="9.017" fill="#555D66"></rect><rect x="16.265" y="5.498" width="1.023" height="9.003" fill="#555D66"></rect><rect x="5.487" y="16.261" width="9.026" height="1.037" fill="#555D66"></rect></svg>`,
			'box-right': `<svg title="${title}" width="20px" height="20px" viewBox="0 0 20 20"><rect x="15.244" y="5.498" width="2.518" height="9.003" fill="#272B2F"></rect><rect x="2.714" y="5.492" width="1.046" height="9.017" fill="#555D66"></rect><rect x="5.518" y="2.719" width="8.964" height="0.954" fill="#555D66"></rect><rect x="5.487" y="16.308" width="9.026" height="0.99" fill="#555D66"></rect></svg>`,
			'box-bottom': `<svg title="${title}" width="20px" height="20px" viewBox="0 0 20 20"><rect x="5.487" y="15.28" width="9.026" height="2.499" fill="#272B2F"></rect><rect x="2.714" y="5.492" width="1" height="9.017" fill="#555D66"></rect><rect x="16.261" y="5.498" width="1.027" height="9.003" fill="#555D66"></rect><rect x="5.518" y="2.719" width="8.964" height="0.968" fill="#555D66"></rect></svg>`,
			'box-left': `<svg title="${title}" width="20px" height="20px" viewBox="0 0 20 20"><rect x="2.202" y="5.492" width="2.503" height="9.017" fill="#272B2F"></rect><rect x="16.276" y="5.498" width="1.012" height="9.003" fill="#555D66"></rect><rect x="5.518" y="2.719" width="8.964" height="0.966" fill="#555D66"></rect><rect x="5.487" y="16.303" width="9.026" height="0.995" fill="#555D66"></rect></svg>`,
		};
		const customIcon = icon && svgIcons[icon] ? el('span', { dangerouslySetInnerHTML: { __html: svgIcons[icon] } }) : null;

		// Only show label text if there's no icon
		const labelText = !customIcon && title ? title : null;

		switch (type) {
			case 'select':
				let selectOptions = [];
				let hasOptgroups = false;
				let selectChildren = null;

				if (options && typeof options === 'object') {
					// Check if any option value is an object (optgroup) - PHP arrays become objects in JS
					hasOptgroups = Object.keys(options).some(key =>
						typeof options[key] === 'object' && options[key] !== null && !Array.isArray(options[key])
					);

					if (hasOptgroups) {
						// Build children with optgroups for SelectControl
						selectChildren = Object.keys(options).map((key, index) => {
							if (typeof options[key] === 'object' && options[key] !== null && !Array.isArray(options[key])) {
								// This is an optgroup
								const optgroupChildren = Object.keys(options[key]).map((subKey, subIndex) =>
									el('option', { key: `${index}-${subIndex}`, value: subKey }, options[key][subKey])
								);
								return el('optgroup', { key: index, label: key }, optgroupChildren);
							} else {
								// Regular option
								return el('option', { key: index, value: key }, options[key]);
							}
						});
					} else {
						// Regular flat options
						selectOptions = Object.keys(options).map(key => ({ label: options[key], value: key }));
					}
				}

				return el('div', { key: name, className: 'sd-inline-control', style: {  display: 'flex', flexDirection: 'column', flex: 1 } },
					customIcon,
					el(SelectControl, {
						label: labelText,
						help: controlHelp,
						value: String(value || ''),
						options: hasOptgroups ? undefined : selectOptions,
						onChange: (val) => setAttributes({ [name]: val })
					}, selectChildren)
				);
			default:
				return el('div', { key: name, className: 'sd-inline-control', style: {  display: 'flex', flexDirection: 'column', flex: 1 } },
					customIcon,
					el(TextControl, { label: labelText, help: controlHelp, key: name, value: value || '', type: type, onChange: (val) => setAttributes({ [name]: val }) })
				);
		}
	}

	const SDCustomCSSControl = ({ arg, attributes, setAttributes }) => {
		const cssValue = (attributes.style && attributes.style.css) || '';
		const [cssError, setCssError] = useState(null);

		const handleChange = (newCss) => {
			// Block HTML tags: matches WP's validateCSS regex (and the PHP custom-css.php check on save).
			if (typeof newCss === 'string' && /<\/?\w/.test(newCss)) { return; }
			const newStyle = { ...(attributes.style || {}) };
			if (newCss && newCss.trim()) {
				newStyle.css = newCss;
			} else {
				delete newStyle.css;
			}
			setAttributes({ style: Object.keys(newStyle).length ? newStyle : undefined });
			setCssError(null);
		};

		const handleBlur = () => {
			if (!cssValue || !cssValue.trim()) { setCssError(null); return; }
			if (wp.blockEditor.transformStyles) {
				try {
					const [transformed] = wp.blockEditor.transformStyles([{ css: cssValue }], '.sd-css-validation');
					setCssError(transformed === null
						? __('There is an error with your CSS structure.', 'ayecode-connect')
						: null
					);
				} catch (e) {
					setCssError(__('There is an error with your CSS structure.', 'ayecode-connect'));
				}
			}
		};

		return el(BaseControl, { label: arg.title, help: cssError ? null : (arg.desc || null) },
			el(TextareaControl, {
				value: cssValue,
				rows: arg.rows || 6,
				placeholder: arg.placeholder || '',
				onChange: handleChange,
				onBlur: handleBlur,
			}),
			cssError ? el(Notice, { status: 'warning', isDismissible: false }, cssError) : null
		);
	};

	// Gradient presets offered by the gradient field.
	const SD_GRADIENT_PRESETS = [{
		name: 'Vivid cyan blue to vivid purple',
		gradient:
			'linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
		slug: 'vivid-cyan-blue-to-vivid-purple',
	},
		{
			name: 'Light green cyan to vivid green cyan',
			gradient:
				'linear-gradient(135deg,rgb(122,220,180) 0%,rgb(0,208,130) 100%)',
			slug: 'light-green-cyan-to-vivid-green-cyan',
		},
		{
			name: 'Luminous vivid amber to luminous vivid orange',
			gradient:
				'linear-gradient(135deg,rgba(252,185,0,1) 0%,rgba(255,105,0,1) 100%)',
			slug: 'luminous-vivid-amber-to-luminous-vivid-orange',
		},
		{
			name: 'Luminous vivid orange to vivid red',
			gradient:
				'linear-gradient(135deg,rgba(255,105,0,1) 0%,rgb(207,46,46) 100%)',
			slug: 'luminous-vivid-orange-to-vivid-red',
		},
		{
			name: 'Very light gray to cyan bluish gray',
			gradient:
				'linear-gradient(135deg,rgb(238,238,238) 0%,rgb(169,184,195) 100%)',
			slug: 'very-light-gray-to-cyan-bluish-gray',
		},
		{
			name: 'Cool to warm spectrum',
			gradient:
				'linear-gradient(135deg,rgb(74,234,220) 0%,rgb(151,120,209) 20%,rgb(207,42,186) 40%,rgb(238,44,130) 60%,rgb(251,105,98) 80%,rgb(254,248,76) 100%)',
			slug: 'cool-to-warm-spectrum',
		}];

	/**
	 * Gradient field. The field only shows once its type is chosen (Custom gradient), so an
	 * empty one starts on the first preset: the choice then shows at once instead of
	 * printing an empty background until a gradient is picked.
	 */
	function SDGradientControl({ name, label, value, onChange, help, pickerProps }) {
		useEffect(() => {
			if (!value) {
				onChange(SD_GRADIENT_PRESETS[0].gradient);
			}
		}, []);

		return el(BaseControl, { label, id: name },
			el(GradientPicker, {
				value: value || null,
				onChange,
				...pickerProps,
				gradients: SD_GRADIENT_PRESETS,
			}),
			help && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: help } })
		);
	}

	function renderControl(config, props, deviceType, dependentFieldOptions = {}, dependentFieldLoading = {}) {
		if (config.device_type && config.device_type !== deviceType) {
			return null;
		}

		const { attributes, setAttributes, openVisibilityModal } = props;
		// The PHP 'value' key is for the classic widget form; it would pin the control's value.
		const { type, name, label, title, help, desc, options, default: defaultValue, is_slug, value: widgetValue, ...rest } = config;
		const value = attributes[name] !== undefined ? attributes[name] : defaultValue;
		const controlLabel = label || title;
		const controlHelp = help || desc;

		const labelWithIcon = config.device_type ?
			el('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } },
				el('span', {}, controlLabel),
				el(DeviceSwitcherIcon, { isInlineRow: false })
			) : controlLabel;

		if (config.element_require && !evaluateRequirement(config.element_require, attributes)) {
			return null;
		}

		if (config.advanced && !attributes.show_advanced) return null;

		switch (type) {
			case 'hidden':
				return null;
			case 'textarea': {
				let dynamicDataButton = null;

				if (config.dynamic_data && window.sdBlockTools?.DynamicDataButton) {
					const buttonStyle = {
						position: 'absolute',
						top: '0',
						right: '0',
						zIndex: 2,
						zoom: '0.7',
						background: '#fff'
					};

					dynamicDataButton = el(window.sdBlockTools.DynamicDataButton, {
						style: buttonStyle,
						returns: dynamicDataReturns(config),
						getInitialTag: () => dynamicTagAtCaret(name)?.raw,
						onSelect: (dataTag) => insertDynamicTag(name, dataTag, attributes, setAttributes)
					});
				}

				const textareaEventHandlers = {
					onFocus: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					},
					onClick: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					},
					onKeyUp: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					}
				};

				return el(BaseControl, { label: labelWithIcon, id: name, key: name },
					el('div', { style: { position: 'relative' } },
						el(TextareaControl, {
							id: name,
							value: value || '',
							onChange: (val) => setAttributes({ [name]: val }),
							...rest,
							...textareaEventHandlers
						}),
						dynamicDataButton
					),
					controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
				);
			}

			case 'text':
			case 'number':
			case 'email':
			case 'url':
			case 'password':
			{
				const actionButtons = [];
				const isDynamicNumber = type === 'number' && !!config.dynamic_data;

				if (isDynamicNumber && typeof value === 'string' && value.includes('{')) {
					return el(BaseControl, { label: labelWithIcon, id: name, key: name },
						el(DynamicNumberTag, {
							tag: value,
							returns: dynamicDataReturns(config),
							onChange: (dataTag) => setAttributes({ [name]: dataTag }),
							onClear: () => setAttributes({ [name]: defaultValue !== undefined && defaultValue !== null ? String(defaultValue) : '' })
						}),
						controlHelp && el('p', { className: HELP_CLASS + ' mt-1', dangerouslySetInnerHTML: { __html: controlHelp } })
					);
				}

				if (config.icon_picker && window.sdBlockTools?.IconPickerButton) {
					actionButtons.push(
						el(window.sdBlockTools.IconPickerButton, {
							key: 'icon-picker',
							variant: 'tertiary',
							isSmall: true,
							value: value,
							attributeName: name,
							setAttributes: setAttributes,
						})
					);
				}

				if (config.dynamic_data && window.sdBlockTools?.DynamicDataButton) {
					actionButtons.push(
						el(window.sdBlockTools.DynamicDataButton, {
							key: 'dynamic-data',
							variant: 'tertiary',
							isSmall: true,
							returns: dynamicDataReturns(config),
							// A number input cannot hold a tag beside a number, so the tag takes its place.
							getInitialTag: () => (isDynamicNumber ? null : dynamicTagAtCaret(name)?.raw),
							onSelect: (dataTag) => (isDynamicNumber ? setAttributes({ [name]: dataTag }) : insertDynamicTag(name, dataTag, attributes, setAttributes))
						})
					);
				}

				const inputEventHandlers = {
					onFocus: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					},
					onClick: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					},
					onKeyUp: (event) => {
						lastFocusedInput.element = event.target;
						lastFocusedInput.name = name;
					}
				};

				if (InputControl) {
					const suffixContent = actionButtons.length > 0 ? el(Fragment, {}, actionButtons) : null;
					return el(BaseControl, { label: labelWithIcon, id: name, key: name },
						el(InputControl, {
							id: name,
							value: value || '',
							onChange: (val) => setAttributes({ [name]: is_slug ? sanitizeSlug(val) : val }),
							type: type,
							suffix: suffixContent,
							...rest,
							...inputEventHandlers
						}),
						controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
					);
				}
				else {
					const textInputElement = el(TextControl, {
						id: name,
						value: value || '',
						onChange: (val) => setAttributes({ [name]: is_slug ? sanitizeSlug(val) : val }),
						type: type,
						...rest,
						...inputEventHandlers
					});

					if (actionButtons.length > 0) {
						const styledButtons = actionButtons.map(button => el(button.type, {
							...button.props,
							style: {
								borderTopLeftRadius: 0,
								borderBottomLeftRadius: 0,
								marginLeft: '-1px',
								zIndex: 1,
							}
						}));
						const controlElement = el('div', { className: 'mb-2', style: { display: 'flex', alignItems: 'stretch' } },
							el('div', { style: { flex: 1 } }, textInputElement),
							styledButtons
						);
						return el(BaseControl, { label: labelWithIcon, id: name, key: name },
							controlElement,
							controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
						);
					}
					return el(BaseControl, { label: labelWithIcon, id: name, key: name },
						textInputElement,
						controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
					);
				}
			}
			case 'range':
				return el(BaseControl, { key: name, label: labelWithIcon, id: name },
					el(RangeControl, { value: value !== undefined ? Number(value) : undefined, onChange: (val) => setAttributes({ [name]: String(val) }), min: rest.custom_attributes?.min, max: rest.custom_attributes?.max, ...rest }),
					controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
				);
			case 'video': {
				// A link (YouTube, Vimeo) or a file, typed or picked from the media library.
				const focalName = rest.focal_point_attribute;
				// Left to the image's own picker when the block has an image.
				const showFocal = focalName && value && !(rest.focal_point_unless && attributes[rest.focal_point_unless]);
				// The image field the video's preview can be imported into, while it is empty.
				const posterName = rest.poster_attribute;
				const showImport = posterName && value && !attributes[posterName];

				return el(BaseControl, { key: name, label: labelWithIcon, id: name },
					el(TextControl, { id: name, type: 'url', value: value || '', placeholder: rest.placeholder || '', onChange: (val) => setAttributes({ [name]: val }), __nextHasNoMarginBottom: true }),
					el('div', { style: { display: 'flex', gap: '8px', margin: '8px 0' } },
						el(MediaUploadCheck, {},
							el(MediaUpload, { onSelect: (media) => setAttributes({ [name]: media.url }), allowedTypes: ['video'],
								render: ({ open }) => el(Button, { variant: 'secondary', onClick: open }, __('Media Library', 'ayecode-connect'))
							})
						),
						value && el(Button, { variant: 'tertiary', onClick: () => setAttributes({ [name]: '' }) }, __('Clear', 'ayecode-connect'))
					),
					showFocal && el(VideoFocalPoint, { url: value, value: attributes[focalName] || { x: 0.5, y: 0.5 }, onChange: (point) => setAttributes({ [focalName]: point }) }),
					showImport && el(MediaUploadCheck, {},
						el(VideoPosterImport, { url: value, onImport: (image) => setAttributes({ [posterName]: image.url, [rest.poster_id_attribute || posterName + '_id']: image.id }) })
					),
					controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
				);
			}
			case 'image':
				const idName = rest.id_attribute || `${name}_id`;
				const imageId = attributes[idName];
				const onSelectImage = (media) => {
					// The ID attribute is a string; a number would be dropped when the post is next opened.
					const attributesToUpdate = { [name]: media.url, [idName]: String(media.id) };
					const nameParts = name.split('_');
					const baseName = nameParts[0];
					const altAttributeName = `${baseName}_alt`;
					if (attributes.hasOwnProperty(altAttributeName) && !attributes[altAttributeName] && media.alt) {
						attributesToUpdate[altAttributeName] = media.alt;
					}
					setAttributes(attributesToUpdate);
				};
				const onRemoveImage = () => setAttributes({ [name]: '', [idName]: '' });
				return el(BaseControl, { key: name, label: labelWithIcon },
					el(MediaUploadCheck, {},
						el(MediaUpload, { onSelect: onSelectImage, allowedTypes: ['image'], value: imageId,
							render: ({ open }) => {
								const currentImageUrl = attributes[name];
								if (rest.focalpoint) {
									const focalPointAttrName = rest.focal_point_attribute || `${name}_xy`;
									const focalPointValue = attributes[focalPointAttrName] || { x: 0.5, y: 0.5 };
									const onFocalPointChange = (newFocalPoint) => setAttributes({ [focalPointAttrName]: newFocalPoint });
									return el('div', {},
										!currentImageUrl && el(Button, { isPrimary: true, onClick: open }, 'Upload Image'),
										currentImageUrl && el(FocalPointPicker, { url: currentImageUrl, value: focalPointValue, onChange: onFocalPointChange, }),
										currentImageUrl && el(Button, { isSecondary: true, onClick: onRemoveImage, style: { marginTop: '8px' } }, 'Clear')
									);
								}
								return el('div', {},
									!currentImageUrl && el(Button, { isPrimary: true, onClick: open }, 'Upload Image'),
									currentImageUrl && el('img', { src: currentImageUrl, style: { maxWidth: '100%', background: '#ccc', display: 'block', margin: '8px 0' } }),
									currentImageUrl && el(Button, { isSecondary: true, onClick: onRemoveImage }, 'Clear')
								);
							}
						})
					)
				);

			case 'images': {
				const ImagesPreviewControl = ({ value, name, setAttributes }) => {
					const { useState, useEffect, useRef } = wp.element;
					const { __ } = wp.i18n;

					const localImagesRef = useRef([]);
					const dragItem = useRef(null);
					const [localImages, setLocalImages] = useState([]);

					useEffect(() => {
						try {
							const parsedImages = value ? JSON.parse(`[${value}]`) : [];
							setLocalImages(parsedImages);
							localImagesRef.current = parsedImages;
						} catch (e) {
							setLocalImages([]);
							localImagesRef.current = [];
						}
					}, [value]);

					const convertArrayToString = (arr) => {
						const str = JSON.stringify(arr);
						return str.length > 2 ? str.slice(1, -1) : '';
					};

					const handleDragUpdate = (dragOverIndex) => {
						if (dragItem.current === dragOverIndex) return;
						const reorderedImages = [...localImagesRef.current];
						const draggedItemContent = reorderedImages.splice(dragItem.current, 1)[0];
						reorderedImages.splice(dragOverIndex, 0, draggedItemContent);
						dragItem.current = dragOverIndex;
						localImagesRef.current = reorderedImages;
						setLocalImages(reorderedImages);
					};

					const handleDrop = (e) => {
						e.preventDefault();
						const finalString = convertArrayToString(localImagesRef.current);
						setAttributes({ [name]: finalString });
						dragItem.current = null;
					};

					const handleDelete = (indexToDelete) => {
						if (window.confirm(__('Are you sure?'))) {
							const newImages = localImagesRef.current.filter((_, index) => index !== indexToDelete);
							setAttributes({ [name]: convertArrayToString(newImages) });
						}
					};

					return el('div', {
							className: 'row row-cols-3 px-2 sd-sortable',
							'data-field': name,
							onDrop: handleDrop,
							onDragOver: (e) => e.preventDefault(),
						},
						localImages.map((img, index) => el('div', {
								key: img.id ? `${img.id}-${index}` : index,
								className: 'col p-2',
								style: { position: 'relative', cursor: 'move', transition: 'transform 0.2s ease-in-out' },
								draggable: true,
								onDragStart: (e) => (dragItem.current = index),
								onDragEnter: (e) => handleDragUpdate(index),
								onDragEnd: () => (dragItem.current = null),
							},
							el('div', {
									className: 'ratio ratio-1x1',
								},
								el('img', {
									src: img.sizes?.thumbnail?.url || img.url,
									style: { maxWidth: '100%', background: '#ccc', pointerEvents: 'none' },
									className: 'embed-item-cover-xy',
								}),
							),
							el('i', {
								className: 'fas fa-times-circle text-danger position-absolute ml-n2 mt-n1 bg-white rounded-circle c-pointer',
								title: __('Delete'),
								style: { top: '6px', right: '3px' },
								onClick: () => handleDelete(index),
							})
						))
					);
				};

				const onSelectImages = (media) => {
					let existingImages = [];
					if (value && typeof value === 'string') {
						try {
							existingImages = JSON.parse(`[${value}]`);
						} catch (e) {
							existingImages = [];
						}
					}

					const newImages = media.map(img => ({
						id: img.id,
						caption: img.caption,
						description: img.description,
						title: img.title,
						alt: img.alt,
						sizes: img.sizes,
						url: img.url
					}));

					const allImages = [...existingImages, ...newImages];
					const stringValue = JSON.stringify(allImages);

					setAttributes({ [name]: stringValue.length > 2 ? stringValue.slice(1, -1) : '' });
				};

				const onClearImages = () => setAttributes({ [name]: '' });

				return el(BaseControl, { key: name, label: labelWithIcon, help: controlHelp },
					el(MediaUploadCheck, {},
						el(MediaUpload, {
							onSelect: onSelectImages,
							allowedTypes: ['image'],
							multiple: true,
							value: [],
							render: ({ open }) => el('div', {},
								el(Button, { isPrimary: true, onClick: open }, __('Upload Images')),
								el(ImagesPreviewControl, { value, name, setAttributes }),
								value && el(Button, {
									isSecondary: true,
									style: { margin: '8px 0' },
									onClick: onClearImages,
								}, __('Clear All'))
							)
						})
					)
				);
			}

			case 'select':
				let selectOptions = [];
				let hasOptgroups = false;
				let selectChildren = null;
				const isMultiple = rest.multiple || false;
				const controlValue = value !== undefined && value !== null ? value : (isMultiple ? [] : '');

				// Check if this field is dependent on another field
				const isDependentField = config.depends_on && config.depends_on.attribute;
				const isLoadingDependentOptions = isDependentField && dependentFieldLoading[name];
				let dynamicOptions = isDependentField ? dependentFieldOptions[name] : undefined;

				// If state is empty but cache has data, use cache directly
				if (isDependentField && !dynamicOptions && config.depends_on) {
					const parentValue = attributes[config.depends_on.attribute];
					if (parentValue && parentValue !== '' && parentValue !== '0') {
						const { rest_path, cache_key } = config.depends_on;
						const resolvedPath = resolvePath(rest_path, attributes);
						const cacheKey = cache_key ? `${cache_key}:${parentValue}` : `rest:${resolvedPath}`;

						if (window.sdDependentFieldCache[cacheKey]) {
							dynamicOptions = window.sdDependentFieldCache[cacheKey];
						}
					}
				}

				// Use dynamic options if available, otherwise fall back to static options
				const optionsToUse = isDependentField && dynamicOptions ? dynamicOptions : options;

				if (optionsToUse && typeof optionsToUse === 'object') {
					// Check if it's an array (from API) or object (from PHP config)
					if (Array.isArray(optionsToUse)) {
						// API format: [{label, value}]: use directly.
						// PHP sequential arrays (e.g. array_merge with range()) also land here as
						// JS arrays; convert them the same way as the object branch below.
						if (optionsToUse.length > 0 && typeof optionsToUse[0] === 'object' && optionsToUse[0] !== null && 'value' in optionsToUse[0]) {
							selectOptions = optionsToUse;
						} else {
							selectOptions = Object.keys(optionsToUse).map(key => ({ label: String(optionsToUse[key]), value: key }));
						}
					} else {
						// Check if any option value is an object (optgroup) - PHP arrays become objects in JS
						hasOptgroups = Object.keys(optionsToUse).some(key =>
							typeof optionsToUse[key] === 'object' && optionsToUse[key] !== null && !Array.isArray(optionsToUse[key])
						);

						if (hasOptgroups) {
							// Build children with optgroups for SelectControl
							selectChildren = Object.keys(optionsToUse).map((key, index) => {
								if (typeof optionsToUse[key] === 'object' && optionsToUse[key] !== null && !Array.isArray(optionsToUse[key])) {
									// This is an optgroup
									const optgroupChildren = Object.keys(optionsToUse[key]).map((subKey, subIndex) =>
										el('option', { key: `${index}-${subIndex}`, value: subKey }, optionsToUse[key][subKey])
									);
									return el('optgroup', { key: index, label: key }, optgroupChildren);
								} else {
									// Regular option
									return el('option', { key: index, value: key }, optionsToUse[key]);
								}
							});
						} else {
							// Regular flat options
							selectOptions = Object.keys(optionsToUse).map(key => ({ label: optionsToUse[key], value: key }));
						}
					}
				}

				// Handle dependent field states
				if (isDependentField) {
					const parentAttribute = config.depends_on.attribute;
					const parentValue = attributes[parentAttribute];

					// If parent is empty, show placeholder
					if (!parentValue || parentValue === '' || parentValue === '0') {
						selectOptions = [{ label: `Please select ${parentAttribute} first`, value: '' }];
					}
					// If loading, show loading state
					else if (isLoadingDependentOptions) {
						selectOptions = [{ label: 'Loading options...', value: '' }];
					}
					// If options haven't been fetched yet (undefined), show loading
					else if (dynamicOptions === undefined) {
						selectOptions = [{ label: 'Loading options...', value: '' }];
					}
					// If options were fetched but empty array, show no options message
					else if (Array.isArray(dynamicOptions) && dynamicOptions.length === 0) {
						selectOptions = [{ label: 'No options available', value: '' }];
					}
					// If we got here, dynamicOptions should have been used above at line 748
				}

				return el(BaseControl, { key: name, label: labelWithIcon, id: name },
					el(SelectControl, {
						value: controlValue,
						options: hasOptgroups ? undefined : selectOptions,
						onChange: (val) => {
							const update = { [name]: val };

							// clears_on_change: empty the settings listed for the new value, or default_case.
							const clears = config.clears_on_change;
							if (clears && typeof clears === 'object' && !Array.isArray(val)) {
								const toClear = Object.prototype.hasOwnProperty.call(clears, val) ? clears[val] : clears.default_case;
								(Array.isArray(toClear) ? toClear : []).forEach((key) => {
									if (attributes[key]) {
										update[key] = '';
									}
								});
							}

							setAttributes(update);
						},
						multiple: isMultiple,
						disabled: isDependentField && (
							isLoadingDependentOptions ||
							dynamicOptions === undefined ||
							(Array.isArray(dynamicOptions) && dynamicOptions.length === 0)
						),
						...rest
					}, selectChildren),
					controlHelp && el('p', { className: HELP_CLASS, dangerouslySetInnerHTML: { __html: controlHelp } })
				);
			case 'checkbox':
				return el(Fragment, { key: name },
					el(ToggleControl, { label: labelWithIcon, checked: !!value, onChange: (isChecked) => setAttributes({ [name]: isChecked }), ...rest }),
					controlHelp && el('p', { className: HELP_CLASS, style: { marginTop: '-8px' } , dangerouslySetInnerHTML: { __html: controlHelp } })
				);
			case 'color':
				return el(Fragment, { key: name },
					el('p', { className: 'components-base-control__label' }, labelWithIcon),
					el(ColorPicker, { color: value, onChangeComplete: (color) => { const newColor = color.rgb.a < 1 ? `rgba(${color.rgb.r},${color.rgb.g},${color.rgb.b},${color.rgb.a})` : color.hex; setAttributes({ [name]: newColor }); }, disableAlpha: rest.disable_alpha || false }),
					controlHelp && el('p', { className: HELP_CLASS }, controlHelp)
				);
			case 'gradient':
				return el(SDGradientControl, {
					key: name,
					name,
					label: labelWithIcon,
					value,
					onChange: (newGradient) => setAttributes({ [name]: newGradient }),
					help: controlHelp,
					pickerProps: rest,
				});

			case 'notice':
				return el(Notice, { key: name, status: rest.status || 'info', isDismissible: false }, el('div', { dangerouslySetInnerHTML: { __html: controlHelp } }));
			case 'visibility_conditions':
				return el(BaseControl, { label: controlLabel, help: controlHelp, id: name, key: name },
					el(TextControl, { value: value, disabled: true, style: { marginBottom: '8px' } }),
					el(Button, { isPrimary: true, onClick: () => openVisibilityModal() }, rest.button_title || controlLabel)
				);
			case 'custom_css':
				return el(SDCustomCSSControl, {
					key: name,
					arg: config,
					attributes: props.attributes,
					setAttributes: props.setAttributes,
				});
			default:
				return null;
		}
	}

	window.sdBlockFunctions.renderControl = renderControl;

	function hasSelectedInnerBlock(props) {
		// This uses the modern, built-in, and optimized WordPress function.
		return wp.data.select('core/block-editor').hasSelectedInnerBlock(props.clientId, true);
	};

	/**
	 * Register the names a block was saved under before it was renamed (`block-aliases`).
	 *
	 * Each alias is a hidden copy that turns into the current block when the post opens.
	 */
	function registerSuperDuperBlockAliases(name, settings, aliases) {
		if (!Array.isArray(aliases) || !aliases.length) return;

		const { useSelect, useDispatch } = wp.data;

		const AliasEdit = function(props) {
			const { clientId } = props;
			// Hooks, not the global store: a block preview runs in its own registry.
			const block = useSelect((select) => select('core/block-editor').getBlock(clientId), [clientId]);
			const { replaceBlocks, __unstableMarkNextChangeAsNotPersistent: markNotPersistent } = useDispatch('core/block-editor');
			const hasBlock = !!block;

			useEffect(() => {
				if (!block) return;
				const replacement = blocks.switchToBlockType(block, name);
				if (!replacement || !replacement.length) return;
				// No undo step back to a name nothing should save again.
				if (typeof markNotPersistent === 'function') markNotPersistent();
				replaceBlocks(clientId, replacement);
			}, [hasBlock]);

			return el(settings.edit, props);
		};

		// Saves an empty wrapper unless `block-wrap` is ''.
		const legacyWrapperSave = function(props) {
			const attributes = props.attributes || {};
			const align = { left: 'alignleft', center: 'aligncenter', right: 'alignright' }[attributes.alignment] || '';
			return el(attributes.block_wrap || 'div', useBlockProps.save({ className: align }));
		};

		const aliasSettings = {
			...settings,
			supports: { ...(settings.supports || {}), inserter: false },
			example: undefined,
			transforms: {
				to: [{
					type: 'block',
					blocks: [name],
					transform: (attributes, innerBlocks) => createBlock(name, { ...attributes }, innerBlocks),
				}],
			},
			deprecated: [{
				attributes: { alignment: { type: 'string' }, block_wrap: { type: 'string' }, ...settings.attributes },
				supports: settings.supports,
				save: legacyWrapperSave,
			}],
			edit: AliasEdit,
		};

		aliases.forEach((alias) => {
			if (typeof alias !== 'string' || alias === name || blocks.getBlockType(alias)) return;
			window.sdRegisteredBlocks.add(alias);
			registerBlockType(alias, aliasSettings);
		});
	}

	window.registerSuperDuperBlock = function(config, ajaxNonce) {
		if (!config || !config.name) return;
		const { name, title, description, icon: iconString, category, keywords, arguments: argsConfig, options: blockOptions } = config;

		const hydratedArgsConfig = argsConfig.map(arg => {
			if (arg.template && window.sdBlockInputComponents && window.sdBlockInputComponents[arg.template]) {
				const component = window.sdBlockInputComponents[arg.template];
				if (component.config) {
					return { ...component.config, ...arg };
				}
			}
			return arg;
		});

		const blockAttributes = {};
		let hasAdvancedFields = false;

		hydratedArgsConfig.forEach(arg => {
			if (arg.advanced) hasAdvancedFields = true;

			// Custom CSS: register attributes.style as an object so our textarea can write
			// into attributes.style.css, the same path WP's customCSS support reads for
			// its useStyleOverride live preview.
			if (arg.type === 'custom_css') {
				blockAttributes.style = { type: 'object' };
				return;
			}

			let attrType = 'string';
			let attrDefault = arg.default !== undefined ? arg.default : '';

			if (arg.type === 'checkbox' || arg.type === 'toggle') {
				attrType = 'boolean';
				attrDefault = attrDefault === true || attrDefault === '1' || attrDefault === 'true';
			} else if (arg.type === 'number') {
				attrType = 'string';
				attrDefault = attrDefault !== '' && attrDefault !== undefined ? String(attrDefault) : '';
			} else if (arg.type === 'hidden') {
				if (arg.hidden_type === 'number') {
					attrType = 'string';
					attrDefault = arg.default !== undefined && arg.default !== '' ? String(arg.default) : '';
				} else if (arg.hidden_type === 'object') {
					attrType = 'object';
					attrDefault = arg.default || {};
				} else {
					attrType = 'string';
					attrDefault = arg.default !== undefined ? String(arg.default) : '';
				}
			} else if (arg.type === 'image_xy') {
				attrType = 'object';
				attrDefault = arg.default || { x: 0.5, y: 0.5 };
			} else if (arg.type === 'select' && arg.multiple) {
				attrType = 'array';
				attrDefault = attrDefault ? String(attrDefault).split(',') : [];
			}

			blockAttributes[arg.name] = { type: attrType, default: attrDefault };
		});
		blockAttributes.metadata = { type: 'object' };
		blockAttributes.className = { type: 'string' };
		if (!blockOptions['nested-block']) {
			blockAttributes.content = { type: 'string' };
		}
		blockAttributes.sd_shortcode = { type: 'string' };
		blockAttributes.sd_shortcode_close = { type: 'string' };
		blockAttributes.styleid = { type: 'string' };
		if (hasAdvancedFields) blockAttributes.show_advanced = { type: 'boolean', default: false };
		let blockIcon = (iconString && iconString.includes('fa-')) ? el('i', { className: iconString }) : (iconString || 'shield-alt');

		// ++ START: Block Transforms Implementation
		const blockTransforms = {};
		if (blockOptions['block-transforms']) {
			const fromConfig = blockOptions['block-transforms'].from;
			if (fromConfig) {
				// The config can be a single object or an array of objects. Normalize to array.
				const fromRules = Array.isArray(fromConfig) ? fromConfig : [fromConfig];

				blockTransforms.from = fromRules.map(rule => {
					if (!rule.blocks || !rule.args) return null;

					return {
						type: 'block',
						blocks: rule.blocks,
						// The transform function receives the attributes of the source block.
						transform: (sourceAttributes) => {
							const newAttributes = {};
							// 'args' maps a source attribute to ours: [ 'content' => 'text' ]. The target may be
							// { attribute, values } when the value needs translating (heading level 2 to 'h2').
							for (const sourceAttr in rule.args) {
								let sourceValue = sourceAttributes[sourceAttr];
								if (sourceValue === undefined || sourceValue === null) continue;

								// Core rich text attributes arrive as RichTextData, ours are plain strings.
								if (typeof sourceValue.toHTMLString === 'function') {
									sourceValue = sourceValue.toHTMLString();
								}

								const target = rule.args[sourceAttr];
								if (target && typeof target === 'object') {
									if (!target.attribute) continue;
									if (target.values) {
										// A value the map does not know is dropped, leaving our default.
										if (target.values[sourceValue] === undefined) continue;
										sourceValue = target.values[sourceValue];
									}
									newAttributes[target.attribute] = sourceValue;
								} else {
									newAttributes[target] = sourceValue;
								}
							}
							// The transform must return a new block object.
							return createBlock(name, newAttributes);
						}
					};
				}).filter(Boolean); // Filter out any nulls from invalid rule definitions.
			}
			// Note: 'to' transforms could be handled here as well if needed in the future.
		}
		// ++ END: Block Transforms Implementation

		window.sdRegisteredBlocks.add(name);
		const blockSettings = {
			apiVersion: blockOptions['block-api-version'],
			title, description, icon: blockIcon, category, keywords,
			attributes: blockAttributes,
			transforms: blockTransforms,
			example: blockOptions['block-example'],
			supports: { html: false, ...(blockOptions.supports || {}), },
			__experimentalLabel: (attributes) => {
				const visibilityHtml = attributes && attributes.visibility_conditions ? ' \uD83D\uDC41' : '';
				if (attributes?.metadata_name) return attributes.metadata_name + visibilityHtml;
				if (blockOptions['block-label']) {
					let Tpl = blockOptions['block-label'];
					const resolvePlaceholders = (str) => str.replace(/%([a-zA-Z0-9_]+)%/g, (match, attrName) => attributes[attrName] || '');
					const ternaryRegex = /%([a-zA-Z0-9_]+)%\s*\?\s*(.*?)\s*:\s*(.*)/;
					const match = Tpl.match(ternaryRegex);
					if (match) {
						const [ , conditionAttr, truePart, falsePart] = match;
						if (attributes[conditionAttr]) return resolvePlaceholders(truePart) + visibilityHtml;
						else return resolvePlaceholders(falsePart) + visibilityHtml;
					} else {
						return resolvePlaceholders(Tpl) + visibilityHtml;
					}
				}
				return title + visibilityHtml;
			},
			edit: function(props) {

				const { clientId } = props;

				// ✅ Best Practice: Use the useSelect hook
				const { parentBlocks, childBlocks, isSelected } = wp.data.useSelect( ( select ) => {
					const { getBlockParents, getBlocksByClientId, getBlocks, isBlockSelected } = select( 'core/block-editor' );

					const parentClientIds = getBlockParents( clientId );

					return {
						// Gets an array of the full parent block objects
						parentBlocks: getBlocksByClientId( parentClientIds ),
						// Gets an array of the direct child block objects
						childBlocks: getBlocks( clientId ),
						// Check if this block is currently selected
						isSelected: isBlockSelected( clientId ),
					};
				}, [ clientId ] ); // The dependency array ensures this only re-runs when needed



				const { attributes, setAttributes } = props;
				// Auto-filled values (shortcode tag, styleid, preview cache) must not dirty the post.
				const { __unstableMarkNextChangeAsNotPersistent: markNotPersistent = () => {} } = wp.data.useDispatch('core/block-editor');
				const blockProps = useBlockProps();
				const deviceType = wp.data.useSelect(select => select('core/editor')?.getDeviceType() || 'Desktop', []);
				const [activeTab, setActiveTab] = useState(blockOptions.block_group_tabs && Object.keys(blockOptions.block_group_tabs).length ? Object.values(blockOptions.block_group_tabs)[0].tab.key : null);
				const initialFieldTabs = {};
				hydratedArgsConfig.forEach(arg => { if (arg.tab && arg.tab.tabs_open && arg.tab.key) initialFieldTabs[arg.tab.key] = arg.tab.key; });
				const [activeFieldTabs, setActiveFieldTabs] = useState(initialFieldTabs);
				const [isVisibilityModalOpen, setVisibilityModalOpen] = useState(false);
				const [isDynamicDataModalOpen, setDynamicDataModalOpen] = useState(false);
				const [previewHtml, setPreviewHtml] = useState(attributes.content || 'Loading preview...');
				const [dependentFieldOptions, setDependentFieldOptions] = useState({});
				const [dependentFieldLoading, setDependentFieldLoading] = useState({});

				// Initialize dependent field options from cache on mount
				useEffect(() => {
					const dependentFields = hydratedArgsConfig.filter(arg => arg.depends_on && arg.depends_on.attribute);

					if (dependentFields.length === 0) return;

					const initialOptions = {};
					dependentFields.forEach(field => {
						const { depends_on, name } = field;
						const parentValue = attributes[depends_on.attribute];

						if (parentValue && parentValue !== '' && parentValue !== '0') {
							const { rest_path, cache_key } = depends_on;
							const resolvedPath = resolvePath(rest_path, attributes);
							const cacheKey = cache_key ? `${cache_key}:${parentValue}` : `rest:${resolvedPath}`;

							if (window.sdDependentFieldCache[cacheKey]) {
								initialOptions[name] = window.sdDependentFieldCache[cacheKey];
							}
						}
					});

					if (Object.keys(initialOptions).length > 0) {
						setDependentFieldOptions(initialOptions);
					}
				}, []); // Run once on mount

				// A new document each time the canvas iframe is rebuilt.
				useEffect(() => {
					if (!blockProps.id) return;
					let wrapper = document.getElementById(blockProps.id);
					if (!wrapper) {
						const iframe = document.querySelector('iframe[name="editor-canvas"]');
						wrapper = iframe && iframe.contentDocument ? iframe.contentDocument.getElementById(blockProps.id) : null;
					}
					if (wrapper) guardBlockNavigation(wrapper.ownerDocument);
				});

				if (blockOptions.editHook && typeof window.sdBlockFunctions[blockOptions.editHook] === 'function') {
					const HookToUse = window.sdBlockFunctions[blockOptions.editHook];
					HookToUse(previewHtml, blockProps.id);
				}

				const dynamicDataField = blockOptions['block-dynamic-field'];
				const blockWrapperRef = useRef(null);

				let updateCaret = () => {};
				let handleSelect = (dataTag) => {};
				let dynamicDataInitialTag;
				let closeDynamicDataModal = () => setDynamicDataModalOpen(false);
				let setDynamicDataModalOpenFromBlock = setDynamicDataModalOpen;
				let handleTextChange = (newHtmlString) => {
					if (dynamicDataField) {
						setAttributes({ [dynamicDataField]: newHtmlString });
					}
				};

				if (dynamicDataField) {
					const [caretOffset, setCaretOffset] = useState(null);
					// The editable's text when the caret was measured; caretOffset counts into it.
					const caretTextRef = useRef('');
					const caretCollapsedRef = useRef(true);
					// True while the modal is open because "{" was typed; the chosen tag replaces it.
					const braceTypedRef = useRef(false);

					useEffect(() => {
						if (blockProps.id) {
							let element = document.getElementById(blockProps.id);
							if (!element) {
								const iframe = document.querySelector('iframe[name="editor-canvas"]');
								if (iframe && iframe.contentDocument) {
									element = iframe.contentDocument.getElementById(blockProps.id);
								}
							}
							blockWrapperRef.current = element;
						}
					}, [attributes, blockProps.id]);

					updateCaret = (event) => {
						const node = blockWrapperRef.current;
						if (!node) return;
						const sel = node.ownerDocument.defaultView.getSelection();
						if (!sel.rangeCount) return;
						const range = sel.getRangeAt(0);
						const editableEl = node.querySelector('[contenteditable="true"]');
						if (!editableEl || !editableEl.contains(range.startContainer)) return;
						const pre = range.cloneRange();
						pre.selectNodeContents(editableEl);
						pre.setEnd(range.endContainer, range.endOffset);
						caretTextRef.current = editableEl.textContent;
						caretCollapsedRef.current = range.collapsed;
						setCaretOffset(pre.toString().length);

						// Typing "{" opens the picker, as in Bricks. Closing it leaves the brace as typed.
						if (event && event.type === 'keyup' && event.key === '{' && range.collapsed && !isDynamicDataModalOpen) {
							braceTypedRef.current = true;
							setDynamicDataModalOpen(true);
						}
					};

					// Cleared here, not on close, because the picker closes before it selects.
					setDynamicDataModalOpenFromBlock = (open) => {
						if (open) {
							braceTypedRef.current = false;
						}
						setDynamicDataModalOpen(open);
					};

					/**
					 * Offset in the attribute's HTML of the same occurrence of needle that sits at
					 * textOffset in the editable's text, or -1.
					 */
					const htmlOffsetOf = (needle, textOffset, html) => {
						const text = caretTextRef.current;
						let nth = 0;
						for (let i = text.indexOf(needle); i !== -1 && i < textOffset; i = text.indexOf(needle, i + 1)) {
							nth++;
						}
						let at = -1;
						for (let k = 0; k <= nth; k++) {
							at = html.indexOf(needle, at + 1);
							if (at === -1) break;
						}
						return at;
					};

					const replaceInField = (html, at, length, dataTag) => {
						setAttributes({ [dynamicDataField]: html.slice(0, at) + dataTag + html.slice(at + length) });
						braceTypedRef.current = false;
						closeDynamicDataModal();
						setCaretOffset(null);
					};

					// A selection is replaced as before; only a plain caret opens a tag for editing.
					const tagAtCaret = () => (window.sdDynamicDataGrammar && caretOffset !== null && caretCollapsedRef.current && !braceTypedRef.current
						? window.sdDynamicDataGrammar.findAt(caretTextRef.current, caretOffset)
						: null);

					// Read by the modal when it opens, so a tag at the caret opens for editing.
					dynamicDataInitialTag = isDynamicDataModalOpen ? tagAtCaret()?.raw : undefined;

					handleSelect = (dataTag) => {
						const existingText = attributes[dynamicDataField] || '';

						// The "{" that opened the picker sits just before the caret.
						if (braceTypedRef.current && caretOffset > 0 && caretTextRef.current[caretOffset - 1] === '{') {
							const at = htmlOffsetOf('{', caretOffset - 1, existingText);
							if (at !== -1) {
								replaceInField(existingText, at, 1, dataTag);
								return;
							}
						}

						const match = tagAtCaret();
						if (match) {
							const at = htmlOffsetOf(match.raw, match.offset, existingText);
							if (at !== -1) {
								replaceInField(existingText, at, match.raw.length, dataTag);
								return;
							}
						}

						const offset = caretOffset !== null ? caretOffset : existingText.length;
						replaceInField(existingText, offset, 0, dataTag);
					};
				}
				const { content, sd_shortcode, sd_shortcode_close, styleid, ...watchedAttributes } = attributes;
				const isInitialMount = useRef(true);

				useEffect(() => {
					const newAttrs = {};

					// ✅ Reset if missing OR starts with "["
					if (
						!attributes.sd_shortcode ||
						(attributes.sd_shortcode && attributes.sd_shortcode.startsWith('['))
					) {
						newAttrs.sd_shortcode = config.base_id;

						if (blockOptions['nested-block']) {
							newAttrs.sd_shortcode_close = config.base_id;
						}
					}

					if (
						!attributes.sd_shortcode_close ||
						(attributes.sd_shortcode_close && attributes.sd_shortcode_close.startsWith('['))
					) {
						if (blockOptions['nested-block']) {
							newAttrs.sd_shortcode_close = config.base_id;
						}
					}

					if (!attributes.styleid) {
						newAttrs.styleid = 'block-' + (Math.random() + 1).toString(36).substring(2);
					}

					if (Object.keys(newAttrs).length > 0) {
						markNotPersistent();
						setAttributes(newAttrs);
					}
					const wantsAjaxPreview = blockOptions['ajaxPreviewInEditComponent'] === true;
					const hasEditComponent = !!blockOptions['editComponent'];
					if (blockOptions['nested-block'] || (hasEditComponent && !wantsAjaxPreview)) {
						return;
					}

					// --- START: CORRECTED AJAX LOGIC ---
					const fetchPreview = () => {
						// FormData handles nested attribute data, as jQuery's $.post would.
						const formData = new FormData();
						formData.append('action', 'super_duper_output_shortcode');
						formData.append('shortcode', config.base_id);
						formData.append('_ajax_nonce', ajaxNonce);

						// Builds keys like "attributes[key][subkey]=value", which PHP parses into nested arrays.
						const buildFormData = (data, parentKey) => {
							if (data && typeof data === 'object' && !(data instanceof Date) && !(data instanceof File) && !Array.isArray(data)) {
								Object.keys(data).forEach(key => {
									buildFormData(data[key], parentKey ? `${parentKey}[${key}]` : key);
								});
							} else if (Array.isArray(data)) {
								data.forEach((value, index) => {
									buildFormData(value, `${parentKey}[${index}]`);
								});
							} else {
								// Unset settings are omitted so the server uses its default; an emptied select sends ''.
								if (data == null) {
									return;
								}
								formData.append(parentKey, data);
							}
						};

						// To prevent sending large/unused data, clone attributes and remove 'content'.
						const attributesForAjax = { ...attributes };
						delete attributesForAjax.content;

						// Start the recursive build for the attributes object, now without 'content'.
						buildFormData(attributesForAjax, 'attributes');

						fetch(ajaxurl, {
							method: 'POST',
							body: formData // The browser will automatically set the 'Content-Type' to 'multipart/form-data'.
						})
							.then(response => {
								if (!response.ok) {
									throw new Error('Network response was not ok.');
								}
								return response.text();
							})
							.then(newContent => {
								const contentToSet = newContent || `<div class="sd-placeholder">Empty ${title} block.</div>`;
								setPreviewHtml(contentToSet);
								if (contentToSet !== attributes.content) {
									markNotPersistent();
									setAttributes({ content: contentToSet });
								}
							})
							.catch((error) => {
								console.error('Super Duper preview fetch error:', error);
								setPreviewHtml('<div class="sd-placeholder-error">Error loading preview.</div>');
							});
					};
					// --- END: CORRECTED AJAX LOGIC ---

					const handler = setTimeout(() => {
						if (isInitialMount.current) {
							if (!attributes.content) fetchPreview();
							isInitialMount.current = false;
						} else {
							fetchPreview();
						}
					}, 300);
					return () => clearTimeout(handler);
				}, [JSON.stringify(watchedAttributes)]);

				// Fetch dependent fields when the block is selected or loads with a parent value.
				useEffect(() => {
					// Find all fields with depends_on configuration
					const dependentFields = hydratedArgsConfig.filter(arg => arg.depends_on && arg.depends_on.attribute);

					// If no dependent fields, skip
					if (dependentFields.length === 0) {
						return;
					}

					dependentFields.forEach(field => {
						const { depends_on, name } = field;
						const parentAttributeName = depends_on.attribute;
						const parentValue = attributes[parentAttributeName];

						// Create setters for this specific field
						const setOptions = (options) => {
							setDependentFieldOptions(prev => ({
								...prev,
								[name]: options
							}));
						};

						const setLoading = (loading) => {
							setDependentFieldLoading(prev => ({
								...prev,
								[name]: loading
							}));
						};

						// Check if we need to fetch
						const parentHasValue = parentValue && parentValue !== '' && parentValue !== '0';

						if (!parentHasValue) {
							// Parent is empty, clear options
							if (dependentFieldOptions[name]) {
								setOptions([]);
							}
							return;
						}

						// Build cache key to check if data already exists globally
						const { rest_path, cache_key } = depends_on;
						const resolvedPath = resolvePath(rest_path, attributes);
						const cacheKey = cache_key ? `${cache_key}:${parentValue}` : `rest:${resolvedPath}`;

						// Skip the fetch when cached, avoiding duplicate calls across block instances.
						if (!window.sdDependentFieldCache[cacheKey]) {
							fetchDependentOptions(depends_on, parentValue, attributes, setOptions, setLoading);
						} else {
							// Cache hit - update state with cached options
							setOptions(window.sdDependentFieldCache[cacheKey]);
							setLoading(false);
						}
					});
				}, [isSelected, JSON.stringify(hydratedArgsConfig.filter(a => a.depends_on).map(a => ({ name: a.name, parent: attributes[a.depends_on.attribute] })))]);

				const groupedArgs = useMemo(() => {
					const groups = {};
					const slugify = (str) => {
						if (!str) return 'general';
						return String(str)
							.toLowerCase()
							.replace(/\s+/g, '-') // Replace spaces with -
							.replace(/[^a-z0-9-]/g, ''); // Remove all non-alphanumeric chars except dashes
					};

					hydratedArgsConfig.forEach(arg => {
						// Slugify the group name to create a consistent key
						const group = slugify(arg.group || 'General');
						if (!groups[group]) groups[group] = [];
						groups[group].push(arg);
					});
					return groups;
				}, [hydratedArgsConfig]);

				const renderGroupControls = (groupName) => {
					const groupArgs = groupedArgs[groupName] || [];
					const propsWithModal = { ...props, openVisibilityModal: () => setVisibilityModalOpen(true) };

					// Helper: render a single field (row / template / control) from a scoped field list.
					const renderFieldItem = (arg, scopedArgs, renderedRows) => {
						if (arg.row && arg.row.key) {
							if (renderedRows[arg.row.key]) return null;
							const rowKey = arg.row.key;
							const rowTitle = arg.row.title;
							const rowClass = arg.row.class || '';
							const rowElements = scopedArgs
								.filter(rowArg => {
									if (!rowArg.row || rowArg.row.key !== rowKey) return false;
									if (rowArg.device_type && rowArg.device_type !== deviceType) return false;
									if (rowArg.element_require && !evaluateRequirement(rowArg.element_require, attributes)) return false;
									return true;
								})
								.map(rowArg => renderInlineControl(rowArg, props));
							renderedRows[rowKey] = true;
							if (rowElements.length === 0) return null;
							const hasDeviceType = scopedArgs.some(rowArg => rowArg.row && rowArg.row.key === rowKey && rowArg.device_type);
							const labelParts = [el('span', {}, rowTitle)];
							if (hasDeviceType) labelParts.push(el(DeviceSwitcherIcon, { isInlineRow: true }));
							const labelContent = hasDeviceType
								? el('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } }, ...labelParts)
								: rowTitle;
							const rowClassName = rowClass ? `sd-control-row ${rowClass}` : 'sd-control-row';
							return el(BaseControl, { key: rowKey, label: labelContent, help: arg.row.desc || undefined },
								el('div', { className: rowClassName, style: { display: 'flex', gap: '8px', alignItems: 'flex-end' } }, rowElements)
							);
						} else if (arg.template) {
							const component = window.sdBlockInputComponents && window.sdBlockInputComponents[arg.template];
							if (component && typeof component.renderer === 'function') {
								return component.renderer(propsWithModal, arg, deviceType);
							}
							return null;
						} else if (!arg.row) {
							return renderControl(arg, propsWithModal, deviceType, dependentFieldOptions, dependentFieldLoading);
						}
						return null;
					};

					// Pre-process group fields into a layout: plain fields and tab_group items.
					const layout = [];
					let currentTabGroup = null;
					let currentTab = null;

					groupArgs.forEach(arg => {
						const tabInfo = arg.tab || null;
						if (tabInfo) {
							if (tabInfo.tabs_open) {
								currentTabGroup = { key: tabInfo.key, tabs: [] };
								layout.push({ kind: 'tab_group', data: currentTabGroup });
							}
							if (tabInfo.open) {
								currentTab = { name: tabInfo.key, title: tabInfo.title, class: tabInfo.class || '', fields: [] };
								if (currentTabGroup) currentTabGroup.tabs.push(currentTab);
							}
							// Real fields (not pure tab markers) belong to the pane they open or are inside.
							if (arg.type && arg.type !== '_tab_marker') {
								if (currentTab) {
									currentTab.fields.push(arg);
								} else {
									layout.push({ kind: 'field', arg });
								}
							}
							if (tabInfo.close) currentTab = null;
							if (tabInfo.tabs_close) currentTabGroup = null;
						} else {
							if (currentTab) {
								currentTab.fields.push(arg);
							} else {
								layout.push({ kind: 'field', arg });
							}
						}
					});

					// Render the layout.
					const elements = [];
					const renderedRows = {};

					layout.forEach((item, idx) => {
						if (item.kind === 'field') {
							const rendered = renderFieldItem(item.arg, groupArgs, renderedRows);
							if (rendered) elements.push(rendered);
						} else if (item.kind === 'tab_group') {
							const tabGroupKey = item.data.key;
							const tabs = item.data.tabs.map(tab => ({
								name: tab.name,
								title: tab.title,
								className: (tab.class ? tab.class + ' ' : '') + 'text-center flex-fill d-flex justify-content-center',
							}));
							if (!tabs.length) return;
							elements.push(
								el('div', { className: 'bsui', key: `tab-group-${tabGroupKey}-${idx}` },
									el(TabPanel, {
										className: 'sd-inspector-tabs sd-field-tabs',
										activeClass: 'is-active',
										tabs: tabs,
										initialTabName: activeFieldTabs[tabGroupKey] || tabs[0].name,
										onSelect: (name) => setActiveFieldTabs(prev => ({ ...prev, [tabGroupKey]: name })),
										children: (tab) => {
											const tabData = item.data.tabs.find(t => t.name === tab.name);
											if (!tabData) return el(Fragment, {});
											const tabRenderedRows = {};
											return el(Fragment, {},
												tabData.fields
													.map(fieldArg => renderFieldItem(fieldArg, tabData.fields, tabRenderedRows))
													.filter(Boolean)
											);
										}
									})
								)
							);
						}
					});

					return elements;
				};

				const inspectorPanels = useMemo(() => {
					// Define the exact same helper function here to ensure consistency
					const slugify = (str) => {
						if (!str) return 'general';
						return String(str).toLowerCase().replace(/\s+/g, '-').replace(/[^a-z0-9-]/g, '');
					};

					if (blockOptions.block_group_tabs && Object.keys(blockOptions.block_group_tabs).length) {
						const tabs = Object.values(blockOptions.block_group_tabs).map(tabInfo => ({ name: tabInfo.tab.key, title: tabInfo.tab.title, className: tabInfo.tab.class + ' text-center flex-fill d-flex justify-content-center ', groups: tabInfo.groups }));
						return el('div', {className: 'bsui'},
							el('hr', {className: 'm-0'}), el(TabPanel, { className: "sd-inspector-tabs", activeClass: "is-active", tabs: tabs, initialTabName: activeTab, onSelect: setActiveTab,
								children: (tab) => el(Fragment, {},
									(tab.groups || []).map(group => {
										let groupId, groupTitle;

										if (typeof group === 'object' && group !== null && group.id) {
											// New style: The ID is the key, which should already be a slug.
											groupId = group.id;
											groupTitle = group.title;
										} else {
											// Old style: Slugify the string to get the key, use the original for the title.
											groupId = slugify(group);
											groupTitle = group;
										}

										if (!groupedArgs[groupId]) return null;

										// A group whose fields are all hidden has nothing to show, so its panel goes too.
										const hasVisibleField = groupedArgs[groupId].some(arg =>
											(!arg.device_type || arg.device_type === deviceType)
											&& (!arg.element_require || evaluateRequirement(arg.element_require, attributes))
										);
										if (!hasVisibleField) return null;

										return el(PanelBody, {
											title: groupTitle,
											initialOpen: true,
											key: `${tab.name}-${groupId}`
										}, renderGroupControls(groupId));
									})
								)
							}));
					} else {
						return Object.keys(groupedArgs).map((groupName, index) => (el(PanelBody, { title: groupName, initialOpen: index === 0, key: groupName }, renderGroupControls(groupName))));
					}
				}, [deviceType, activeTab, JSON.stringify(attributes), groupedArgs]);

				const advancedToggle = hasAdvancedFields ? el('div', { style: { padding: '0 16px 16px' } }, el(ToggleControl, { label: "Show Advanced Settings", checked: !!attributes.show_advanced, onChange: () => setAttributes({ show_advanced: !attributes.show_advanced }) })) : null;
				const tools = { props, ...props, el, blockProps, blockWrapperRef,parentBlocks, childBlocks, __, Fragment, BlockControls, ToolbarGroup, ToolbarButton, RichText, InnerBlocks, isModalOpen: isDynamicDataModalOpen, setModalOpen: setDynamicDataModalOpenFromBlock, handleTextChange, handleSelect, updateCaret, dynamicDataInitialTag, previewHtml, ...window.sdBlockFunctions, };

				let mainContent;
				const editComponentKey = blockOptions['editComponent'];

				if (editComponentKey && typeof window.sdBlockEditComponents[editComponentKey] === 'function') {
					const EditComponent = window.sdBlockEditComponents[editComponentKey];
					mainContent = el(EditComponent, tools);
				} else {
					const wrapperElement = blockOptions['block-wrap'] || 'div';
					mainContent = el(wrapperElement, {
						...blockProps,
						dangerouslySetInnerHTML: { __html: previewHtml }
					});
				}

				return el(Fragment, {},
					el(InspectorControls, { key: 'inspector' }, advancedToggle, inspectorPanels),
					mainContent,
					isVisibilityModalOpen && window.sdBlockTools?.VisibilityConditionsModal ? el(window.sdBlockTools.VisibilityConditionsModal, { isOpen: isVisibilityModalOpen, onClose: () => setVisibilityModalOpen(false), value: attributes.visibility_conditions, onSave: (newValue) => { setAttributes({ visibility_conditions: newValue }); setVisibilityModalOpen(false); } }) : null,
					isDynamicDataModalOpen && window.sdBlockTools?.DynamicDataModal ? el(window.sdBlockTools.DynamicDataModal, { isOpen: isDynamicDataModalOpen, initialTag: dynamicDataInitialTag, onSelect: handleSelect, onClose: closeDynamicDataModal }) : null
				);
			},
			save: function(props) {
				const saveComponentKey = blockOptions['saveComponent'];
				const { InnerBlocks } = wp.blockEditor;
				const blockProps = useBlockProps.save();
				const tools = { props, ...props, el, blockProps, __, RichText, Fragment, InnerBlocks, ...window.sdBlockFunctions, sd_build_aui_class: (typeof sd_build_aui_class !== 'undefined') ? sd_build_aui_class : () => '', sd_build_aui_styles: (typeof sd_build_aui_styles !== 'undefined') ? sd_build_aui_styles : () => ({}), };
				if (saveComponentKey && typeof window.sdBlockSaveComponents[saveComponentKey] === 'function') {
					const SaveComponent = window.sdBlockSaveComponents[saveComponentKey];
					return el(SaveComponent, tools);
				}
				if (blockOptions['nested-block']) {
					return el(InnerBlocks.Content);
				}
				return null;
			}
		};
		registerBlockType(name, blockSettings);
		// After every block has registered, so an alias never takes another block's name.
		const registerAliases = () => registerSuperDuperBlockAliases(name, blockSettings, blockOptions['block-aliases']);
		if ('loading' === document.readyState) {
			document.addEventListener('DOMContentLoaded', registerAliases);
		} else {
			registerAliases();
		}
	};

})(window.wp); // MODIFICATION: Removed window.jQuery from the call.
