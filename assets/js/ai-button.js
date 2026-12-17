/**
 * The AI button on blocks while AyeCode Connect, which does the work, is not active (src/Ai/ConnectButton.php).
 * Opens a pop-up that activates Connect, or hides the button for good.
 */
(function (wp, config) {
	if (!wp || !config) {
		return;
	}

	const { createElement: el, Fragment, useState } = wp.element;
	const { BlockControls } = wp.blockEditor;
	const { Button, Notice, Popover, ToolbarButton, ToolbarGroup } = wp.components;
	const text = config.i18n;

	const icon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true, focusable: false },
		el('path', { d: 'M10.5 3l1.6 4 4 1.6-4 1.6-1.6 4-1.6-4-4-1.6 4-1.6L10.5 3z' }),
		el('path', { d: 'M17.5 13.5l.85 2.15 2.15.85-2.15.85-.85 2.15-.85-2.15-2.15-.85 2.15-.85.85-2.15z' })
	);

	// Shared by every block: hidden or activated once is hidden or activated everywhere until the reload.
	const state = { hidden: false, done: false };

	const AiButton = () => {
		const [isOpen, setIsOpen] = useState(false);
		const [anchor, setAnchor] = useState(null);
		const [isBusy, setIsBusy] = useState(false);
		const [error, setError] = useState('');

		if (state.hidden) {
			return null;
		}

		const send = (action) => {
			setIsBusy(true);
			setError('');
			wp.apiFetch({ path: config.path, method: 'POST', data: { do: action } })
				.then(() => {
					state['hide' === action ? 'hidden' : 'done'] = true;
				})
				.catch((e) => setError((e && e.message) || text.failed))
				.finally(() => setIsBusy(false));
		};

		const buttons = state.done
			? el(Button, { variant: 'primary', onClick: () => window.location.reload() }, text.reload)
			: el(
				Fragment,
				null,
				el(Button, { variant: 'primary', disabled: isBusy, isBusy, onClick: () => send('enable') }, isBusy ? text.working : text.enable),
				el(Button, { variant: 'tertiary', disabled: isBusy, onClick: () => send('hide') }, text.hide)
			);

		return el(
			BlockControls,
			{ group: 'other' },
			el(
				ToolbarGroup,
				null,
				el(ToolbarButton, { ref: setAnchor, icon, label: text.label, isPressed: isOpen, onClick: () => setIsOpen((open) => !open) })
			),
			isOpen && el(
				Popover,
				{
					anchor: anchor || undefined,
					placement: 'bottom-start',
					offset: 8,
					onClose: () => setIsOpen(false),
					// Disabling the buttons moves focus out, which must not close the pop-up halfway.
					onFocusOutside: () => !isBusy && setIsOpen(false),
				},
				el(
					'div',
					{ style: { width: '300px', padding: '16px' } },
					el('strong', null, text.title),
					el('p', null, state.done ? text.done : text.text),
					error && el(Notice, { status: 'error', isDismissible: false }, error),
					el('div', { style: { display: 'flex', flexWrap: 'wrap', gap: '8px', marginTop: '8px' } }, buttons)
				)
			)
		);
	};

	wp.hooks.addFilter(
		'editor.BlockEdit',
		'ayecode/super-duper/ai-button',
		wp.compose.createHigherOrderComponent((BlockEdit) => (props) => {
			const isOurs = props.isSelected && window.sdRegisteredBlocks && window.sdRegisteredBlocks.has(props.name);

			return el(Fragment, null, el(BlockEdit, props), isOurs && el(AiButton));
		}, 'withSuperDuperAiButton')
	);
})(window.wp, window.sdAiButton);
