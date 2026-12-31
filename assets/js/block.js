(function (blocks, element, blockEditor) {
	'use strict';

	if (!blocks || !element) {
		return;
	}

	var el = element.createElement;
	var useBlockProps = blockEditor && blockEditor.useBlockProps
		? blockEditor.useBlockProps
		: function () { return {}; };

	blocks.registerBlockType('steam-calendar/calendar', {
		apiVersion: 2,
		title: (window.nookscBlock && window.nookscBlock.title) || 'Steam Calendar',
		icon: 'calendar-alt',
		category: 'widgets',
		attributes: {
			month: { type: 'string', default: '' },
			maxPerDay: { type: 'number', default: 0 },
			source: { type: 'string', default: '' }
		},
		edit: function () {
			var props = useBlockProps({
				style: {
					padding: '16px',
					border: '1px dashed #2a475e',
					borderRadius: '8px',
					background: '#1b2838',
					color: '#e5eef5',
					textAlign: 'center'
				}
			});
			return el(
				'div',
				props,
				el('strong', null, (window.nookscBlock && window.nookscBlock.title) || 'Steam Calendar'),
				el('div', { style: { fontSize: '12px', color: '#8f98a0', marginTop: '4px' } }, '[steam_calendar]')
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp && window.wp.blocks, window.wp && window.wp.element, window.wp && window.wp.blockEditor);
