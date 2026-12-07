(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.components || (!wp.blockEditor && !wp.editor)) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var blockEditor = wp.blockEditor || wp.editor;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var c = wp.components;
	var cfg = window.VSTRBAIAssistantBlock || { units: [], active: false, i18n: {} };
	var t = cfg.i18n || {};

	wp.blocks.registerBlockType('vstrb/ai-assistant', {
		title: (t.title || 'AI Assistant') + ' – Vachr',
		description: t.description || '',
		icon: 'format-chat',
		category: 'widgets',
		keywords: ['vachr', 'ai', 'chat', 'assistant'],
		attributes: {
			unit: { type: 'number', default: 0 },
			title: { type: 'string', default: '' },
			open: { type: 'string', default: '' }
		},
		supports: { html: false },
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps ? useBlockProps({ className: 'vstrb-ai-assistant-block-preview' }) : { className: 'vstrb-ai-assistant-block-preview' };
			var unitOptions = [{ label: t.pageUnit, value: 0 }].concat((cfg.units || []).map(function (u) {
				return { label: u.title, value: u.id };
			}));
			var heading = a.title || t.defaultHeading;

			return el(Fragment, null,
				el(InspectorControls, null,
					el(c.PanelBody, { title: t.title, initialOpen: true },
						el(c.SelectControl, {
							label: t.apartment,
							value: a.unit,
							options: unitOptions,
							onChange: function (value) { set({ unit: parseInt(value, 10) || 0 }); }
						}),
						el(c.TextControl, {
							label: t.heading,
							value: a.title,
							placeholder: t.defaultHeading,
							onChange: function (value) { set({ title: value }); }
						}),
						el(c.SelectControl, {
							label: t.boxState,
							value: a.open,
							options: [{ label: t.useGlobal, value: '' }, { label: t.stateOpen, value: '1' }, { label: t.stateClosed, value: '0' }],
							onChange: function (value) { set({ open: value }); }
						})
					)
				),
				el('div', blockProps,
					el('div', { style: { border: '1px solid #e2e8f0', borderRadius: '12px', background: '#f8fafc', padding: '14px 18px' } },
						el('strong', null, heading),
						el('span', { style: { color: '#0f766e', marginLeft: '12px' } }, t.askLabel)
					),
					el('p', { style: { fontSize: '12px', color: '#64748b', margin: '8px 0 0' } }, t.preview),
					cfg.active && t.usage ? el('p', { style: { fontSize: '12px', fontWeight: 600, margin: '4px 0 0' } }, t.usage) : null,
					cfg.active ? null : el(c.Notice, { status: 'warning', isDismissible: false }, t.inactive)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
