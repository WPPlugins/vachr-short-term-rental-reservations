(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.components || (!wp.editor && !wp.blockEditor) || !wp.data) {
		return;
	}

	var blocks = wp.blocks;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var strings = window.VSTRBBookingFormBlockI18n || {};
	var defaultOrder = 'calendar,guests,services,pricing,contact,consents,payment,security,submit';
	var allowedOrder = ['calendar', 'guests', 'services', 'pricing', 'contact', 'consents', 'payment', 'security', 'submit'];
	var designs = {
		classic: text('designClassic', 'Classic'),
		modern: text('designModern', 'Modern'),
		dark: text('designDark', 'Dark mode'),
		compact: text('designCompact', 'Compact'),
		old_fashion: text('designOldFashion', 'Old fashioned'),
		forest: text('designForest', 'Forest'),
		coastal: text('designCoastal', 'Coastal'),
		rose: text('designRose', 'Rose'),
		lavender: text('designLavender', 'Lavender'),
		sunset: text('designSunset', 'Sunset'),
		monochrome: text('designMonochrome', 'Monochrome'),
		high_contrast: text('designHighContrast', 'High contrast'),
		alpine: text('designAlpine', 'Alpine'),
		terracotta: text('designTerracotta', 'Terracotta')
	};
	var attributes = {
		unit: { type: 'number', default: 0 },
		months: { type: 'number', default: 0 },
		grid: { type: 'number', default: 0 },
		currency: { type: 'string', default: '' },
		language: { type: 'string', default: '' },
		enableStripe: { type: 'boolean' },
		enableMollie: { type: 'boolean' },
		enablePaypal: { type: 'boolean' },
		enableBankTransfer: { type: 'boolean' },
		enableCash: { type: 'boolean' },
		showGender: { type: 'boolean' },
		showCountry: { type: 'boolean' },
		showChildren: { type: 'boolean' },
		showChildrenAges: { type: 'boolean' },
		country: { type: 'string', default: '' },
		layout: { type: 'string', default: '' },
		order: { type: 'string', default: '' },
		design: { type: 'string', default: '' },
		fieldOrder: { type: 'string', default: '' },
		discountCode: { type: 'string', default: '' },
		consentKey: { type: 'string', default: '' },
		consentLabel: { type: 'string', default: '' },
		consentRequired: { type: 'boolean', default: false },
		defer: { type: 'string', default: '' }
	};

	function text(key, fallback) {
		return strings[key] || fallback || key;
	}

	function asBool(value, fallback) {
		if (typeof value === 'undefined' || value === null || value === '') {
			return fallback;
		}
		return value !== false && value !== 0 && value !== '0' && value !== 'false' && value !== 'no';
	}

	function cleanOrder(value) {
		var requested = String(value || defaultOrder).split(',').map(function (item) {
			return item.trim();
		}).filter(function (item, index, list) {
			return allowedOrder.indexOf(item) !== -1 && list.indexOf(item) === index;
		});
		return requested.concat(allowedOrder.filter(function (item) {
			return requested.indexOf(item) === -1;
		})).join(',');
	}

	function quoteAttribute(value) {
		var valueText = String(value === null || typeof value === 'undefined' ? '' : value);
		if (valueText.indexOf('"') !== -1 && valueText.indexOf("'") === -1) {
			return "'" + valueText + "'";
		}
		return '"' + valueText.replace(/"/g, '&quot;') + '"';
	}

	function buildShortcode(attrs) {
		var months = Math.max(0, Math.min(12, parseInt(attrs.months, 10) || 0));
		var grid = Math.max(0, Math.min(6, months || 12, parseInt(attrs.grid, 10) || 0));
		var currency = String(attrs.currency || '').toUpperCase().replace(/[^A-Z]/g, '').slice(0, 3);
		var language = String(attrs.language || '').replace(/[^a-zA-Z_]/g, '').slice(0, 8);
		var country = String(attrs.country || '').toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2);
		var discountCode = String(attrs.discountCode || '').toUpperCase().replace(/[^A-Z0-9_-]/g, '').slice(0, 64);
		var consentKey = String(attrs.consentKey || '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
		var layout = ['stacked', 'two-column', 'compact'].indexOf(attrs.layout) !== -1 ? attrs.layout : '';
		var parts = [
			'unit=' + quoteAttribute(Math.max(0, parseInt(attrs.unit, 10) || 0))
		];
		if (language) parts.push('language=' + quoteAttribute(language));
		if (months > 0) parts.push('months=' + quoteAttribute(months));
		if (grid > 0) parts.push('grid=' + quoteAttribute(grid));
		if (currency) parts.push('currency=' + quoteAttribute(currency));
		if (layout) parts.push('layout=' + quoteAttribute(layout));
		if (attrs.order) parts.push('order=' + quoteAttribute(cleanOrder(attrs.order)));
		var design = Object.prototype.hasOwnProperty.call(designs, attrs.design) ? attrs.design : '';
		if (design) parts.push('design=' + quoteAttribute(design));
		if (attrs.fieldOrder) parts.push('field_order=' + quoteAttribute(attrs.fieldOrder));
		[
			['enableStripe', 'enable_stripe'],
			['enableMollie', 'enable_mollie'],
			['enablePaypal', 'enable_paypal'],
			['enableBankTransfer', 'enable_bank_transfer'],
			['enableCash', 'enable_cash']
		].forEach(function (mapping) {
			if (typeof attrs[mapping[0]] === 'boolean') {
				parts.push(mapping[1] + '=' + quoteAttribute(attrs[mapping[0]] ? '1' : '0'));
			}
		});
		[
			['showGender', 'show_gender'],
			['showCountry', 'show_country'],
			['showChildren', 'show_children'],
			['showChildrenAges', 'show_children_ages']
		].forEach(function (mapping) {
			if (typeof attrs[mapping[0]] === 'boolean') {
				parts.push(mapping[1] + '=' + quoteAttribute(attrs[mapping[0]] ? '1' : '0'));
			}
		});
		if (country.length === 2) parts.push('country=' + quoteAttribute(country));
		if (discountCode) parts.push('discount_code=' + quoteAttribute(discountCode));
		if (consentKey) parts.push('consent_key=' + quoteAttribute(consentKey));
		if (attrs.consentLabel) parts.push('consent_label=' + quoteAttribute(attrs.consentLabel));
		if (asBool(attrs.consentRequired, false)) parts.push('consent_required="1"');
		if (attrs.defer === '0' || attrs.defer === '1') parts.push('defer=' + quoteAttribute(attrs.defer));
		return '[vstrb_booking_form ' + parts.join(' ') + ']';
	}

	function parseShortcode(value) {
		var shortcode = String(value || '').match(/^\s*\[vstrb_booking_form\b([\s\S]*)\]\s*$/i);
		if (!shortcode) return null;
		var parsed = {};
		var attributePattern = /([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*=?\s*(?:"([^"]*)"|'([^']*)'|([^\s\]]+))/g;
		var match;
		while ((match = attributePattern.exec(shortcode[1]))) {
			parsed[match[1].toLowerCase()] = typeof match[2] !== 'undefined' ? match[2] : (typeof match[3] !== 'undefined' ? match[3] : match[4]);
		}
		function get(name, fallback) {
			return Object.prototype.hasOwnProperty.call(parsed, name) ? parsed[name] : fallback;
		}
		return {
			unit: parseInt(get('unit', 0), 10) || 0,
			months: parseInt(get('months', 0), 10) || 0,
			grid: parseInt(get('grid', 0), 10) || 0,
			currency: get('currency', ''),
			language: get('language', ''),
			enableStripe: Object.prototype.hasOwnProperty.call(parsed, 'enable_stripe') ? asBool(get('enable_stripe'), false) : undefined,
			enableMollie: Object.prototype.hasOwnProperty.call(parsed, 'enable_mollie') ? asBool(get('enable_mollie'), false) : undefined,
			enablePaypal: Object.prototype.hasOwnProperty.call(parsed, 'enable_paypal') ? asBool(get('enable_paypal'), false) : undefined,
			enableBankTransfer: Object.prototype.hasOwnProperty.call(parsed, 'enable_bank_transfer') ? asBool(get('enable_bank_transfer'), false) : undefined,
			enableCash: Object.prototype.hasOwnProperty.call(parsed, 'enable_cash') ? asBool(get('enable_cash'), false) : undefined,
			showGender: Object.prototype.hasOwnProperty.call(parsed, 'show_gender') ? asBool(get('show_gender'), false) : undefined,
			showCountry: Object.prototype.hasOwnProperty.call(parsed, 'show_country') ? asBool(get('show_country'), false) : undefined,
			showChildren: Object.prototype.hasOwnProperty.call(parsed, 'show_children') ? asBool(get('show_children'), false) : undefined,
			showChildrenAges: Object.prototype.hasOwnProperty.call(parsed, 'show_children_ages') ? asBool(get('show_children_ages'), false) : undefined,
			country: get('country', ''),
			layout: get('layout', ''),
			order: get('order', ''),
			design: get('design', get('template', '')),
			fieldOrder: get('field_order', ''),
			discountCode: get('discount_code', ''),
			consentKey: get('consent_key', ''),
			consentLabel: get('consent_label', ''),
			consentRequired: asBool(get('consent_required', false), false),
			defer: get('defer', '')
		};
	}

	var BlockControls = wp.blockEditor ? wp.blockEditor.BlockControls : wp.editor.BlockControls;
	var ToolbarButton = wp.components.ToolbarButton;
	var Modal = wp.components.Modal;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;

	var EditView = class extends wp.element.Component {
		constructor(props) {
			super(props);
			this.state = { settingsOpen: false };
		}

		render() {
		var component = this;
		var props = this.props;
		var attrs = props.attributes;
		var set = function (name, value) {
			var update = {};
			update[name] = value;
			props.setAttributes(update);
		};
		var apartments = props.apartments || [];
		var apartmentOptions = [{ label: text('selectApartment', 'Select an apartment'), value: '0' }];
		apartments.forEach(function (apartment) {
			var title = apartment.title && apartment.title.rendered ? apartment.title.rendered : (apartment.title || '');
			apartmentOptions.push({ label: title || ('#' + apartment.id), value: String(apartment.id) });
		});
		if (attrs.unit && !apartments.some(function (apartment) { return parseInt(apartment.id, 10) === parseInt(attrs.unit, 10); })) {
			apartmentOptions.push({ label: text('apartment', 'Apartment') + ' #' + attrs.unit, value: String(attrs.unit) });
		}

		function select(label, name, value, options, onChange) {
			return el(SelectControl, {
				label: label,
				value: String(value),
				options: options,
				onChange: onChange || function (nextValue) { set(name, nextValue); }
			});
		}
		function textField(label, name, value, onChange, placeholder) {
			return el(TextControl, { label: label, value: value || '', placeholder: placeholder || '', onChange: onChange || function (nextValue) { set(name, nextValue); } });
		}
		function boolOverride(label, name, globalValue) {
			var value = typeof attrs[name] === 'boolean' ? (attrs[name] ? '1' : '0') : '';
			var globalLabel = globalValue ? text('enabled', 'On') : text('disabled', 'Off');
			return select(label, name, value, [
				{ label: text('useGlobalSetting', 'Use global setting') + ' (' + globalLabel + ')', value: '' },
				{ label: text('enabled', 'On'), value: '1' },
				{ label: text('disabled', 'Off'), value: '0' }
			], function (nextValue) {
				var update = {};
				update[name] = nextValue === '' ? undefined : nextValue === '1';
				props.setAttributes(update);
			});
		}

		var formDefaults = strings.formDefaults || {};
		var globalMonths = Math.max(1, parseInt(formDefaults.months, 10) || 1);
		var globalGrid = Math.max(1, parseInt(formDefaults.grid, 10) || 1);
		var effectiveMonths = parseInt(attrs.months, 10) || globalMonths;
		var monthOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + globalMonths + ')', value: '0' }];
		for (var month = 1; month <= 12; month++) monthOptions.push({ label: String(month), value: String(month) });
		var maxGrid = Math.max(1, Math.min(6, effectiveMonths));
		var gridOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + Math.min(globalGrid, effectiveMonths) + ')', value: '0' }];
		for (var column = 1; column <= maxGrid; column++) gridOptions.push({ label: String(column), value: String(column) });
		var getDefault = function (key) { return !!formDefaults[key]; };
		var paymentNames = [];
		if (typeof attrs.enableStripe === 'boolean' ? attrs.enableStripe : getDefault('enable_stripe')) paymentNames.push(text('stripe', 'Payment card (Stripe)'));
		if (typeof attrs.enableMollie === 'boolean' ? attrs.enableMollie : getDefault('enable_mollie')) paymentNames.push(text('mollie', 'Payment card (Mollie)'));
		if (typeof attrs.enablePaypal === 'boolean' ? attrs.enablePaypal : getDefault('enable_paypal')) paymentNames.push(text('paypal', 'PayPal'));
		if (typeof attrs.enableBankTransfer === 'boolean' ? attrs.enableBankTransfer : getDefault('enable_bank_transfer')) paymentNames.push(text('bankTransfer', 'Bank transfer'));
		if (typeof attrs.enableCash === 'boolean' ? attrs.enableCash : getDefault('enable_cash')) paymentNames.push(text('cash', 'Cash'));
		var summary = attrs.unit ? text('apartment', 'Apartment') + ' #' + attrs.unit : text('missingUnit', 'Unit missing.');
		var layoutLabels = { stacked: text('stacked', 'Stacked'), 'two-column': text('twoColumns', 'Two columns'), compact: text('compact', 'Compact') };
		var globalLayout = strings.defaultLayout || 'stacked';
		var globalDesign = strings.defaultDesign || 'classic';
		var globalLayoutLabel = layoutLabels[globalLayout] || layoutLabels.stacked;
		var globalDesignLabel = designs[globalDesign] || designs.classic;
		var layoutOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + globalLayoutLabel + ')', value: '' }]
			.concat(Object.keys(layoutLabels).map(function (key) { return { label: layoutLabels[key], value: key }; }));
		var designOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + globalDesignLabel + ')', value: '' }]
			.concat(Object.keys(designs).map(function (key) { return { label: designs[key], value: key }; }));

		return el(Fragment, null,
			el(BlockControls, null,
				el(ToolbarButton, {
					icon: 'admin-generic',
					label: text('configure', 'Configure booking form'),
					onClick: function () { component.setState({ settingsOpen: true }); }
				})
			),
			component.props.hidePreview ? null : el('div', { className: 'vstrb-booking-form-block', style: { border: '1px solid #c3c4c7', borderRadius: '4px', padding: '16px', background: '#fff' } },
				el('strong', null, text('bookingForm', 'Booking form')),
				el('p', { style: { margin: '8px 0 4px' } }, summary),
				el('p', { style: { margin: '4px 0' } }, paymentNames.length ? paymentNames.join(', ') : text('paymentMethods', 'Payment methods') + ': —'),
				el('code', { style: { display: 'block', overflowWrap: 'anywhere', marginTop: '8px' } }, buildShortcode(attrs))
			),
			component.state.settingsOpen ? el(Modal, {
				title: text('bookingForm', 'Booking form'),
				onRequestClose: function () { component.setState({ settingsOpen: false }); },
				isDismissible: true,
				className: 'vstrb-booking-form-settings-modal'
			},
				select(text('apartment', 'Apartment'), 'unit', attrs.unit || 0, apartmentOptions, function (nextValue) { set('unit', parseInt(nextValue, 10) || 0); }),
				el('div', { style: { display: 'flex', gap: '16px', flexWrap: 'wrap' } },
					el('div', { style: { flex: '1 1 180px' } }, select(text('monthsOverride', 'Booking calendar months override'), 'months', String(attrs.months || 0), monthOptions, function (nextValue) {
						var nextMonths = parseInt(nextValue, 10) || 0;
						set('months', nextMonths);
						if (nextMonths > 0 && (parseInt(attrs.grid, 10) || 0) > nextMonths) set('grid', nextMonths);
					})),
					el('div', { style: { flex: '1 1 180px' } }, select(text('columnsOverride', 'Booking calendar columns override'), 'grid', String(attrs.grid || 0), gridOptions, function (nextValue) { set('grid', parseInt(nextValue, 10) || 0); }))
				),
				el('div', { style: { display: 'flex', gap: '16px', flexWrap: 'wrap' } },
					el('div', { style: { flex: '1 1 180px' } }, textField(text('currencyOverride', 'Currency override'), 'currency', attrs.currency, null, formDefaults.currency || 'EUR')),
					el('div', { style: { flex: '1 1 180px' } }, textField(text('languageOverride', 'Language override'), 'language', attrs.language, null, formDefaults.language || text('siteLanguage', 'Site language')))
				),
				el('p', { className: 'description' }, text('leaveBlankForGlobal', 'Leave blank to use the global setting.')),
				select(text('layout', 'Booking form layout'), 'layout', attrs.layout || '', layoutOptions),
				select(text('design', 'Design'), 'design', attrs.design || '', designOptions, function (nextValue) {
					props.setAttributes({ design: Object.prototype.hasOwnProperty.call(designs, nextValue) ? nextValue : '' });
				}),
				el('p', { className: 'description' }, text('designHelp', 'A design changes appearance only. Layout and order stay in their own settings.')),
				textField(text('sectionOrder', 'Booking form section order'), 'order', attrs.order, null, strings.defaultSectionOrder || defaultOrder),
				el('p', { className: 'description' }, text('inheritSectionOrderHelp', 'Leave blank to use the global section order.')),
				textField(text('fieldOrder', 'Contact field order'), 'fieldOrder', attrs.fieldOrder, null, strings.defaultFieldOrder || ''),
				el('p', { className: 'description' }, text('fieldOrderHelp', 'Use comma-separated keys: first_name, last_name, gender, country, email, phone, custom_fields, note. Fields not listed are added at the end.')),
				el('p', { className: 'description' }, text('inheritFieldOrderHelp', 'Leave blank to use the global contact field order.')),
				el('fieldset', { style: { border: '1px solid #c3c4c7', padding: '12px 16px', margin: '16px 0' } },
					el('legend', null, text('paymentMethods', 'Payment methods')),
					boolOverride(text('stripe', 'Payment card (Stripe)'), 'enableStripe', getDefault('enable_stripe')),
					boolOverride(text('mollie', 'Payment card (Mollie)'), 'enableMollie', getDefault('enable_mollie')),
					boolOverride(text('paypal', 'PayPal'), 'enablePaypal', getDefault('enable_paypal')),
					boolOverride(text('bankTransfer', 'Bank transfer'), 'enableBankTransfer', getDefault('enable_bank_transfer')),
					boolOverride(text('cash', 'Cash'), 'enableCash', getDefault('enable_cash')),
					strings.paymentSettingsUrl ? el('p', { className: 'description' }, el('a', { href: strings.paymentSettingsUrl }, text('openPaymentSettings', 'Open payment settings'))) : null
				),
				boolOverride(text('gender', 'Gender'), 'showGender', getDefault('show_gender')),
				boolOverride(text('country', 'Country'), 'showCountry', getDefault('show_country')),
				boolOverride(text('children', 'Children'), 'showChildren', getDefault('show_children')),
				boolOverride(text('childrenAges', 'Children ages'), 'showChildrenAges', getDefault('show_children_ages')),
				textField(text('countryOverride', 'Selected country override'), 'country', attrs.country, null, formDefaults.country || text('none', 'None'))
			) : null
		);
		}
	};

	var EditWithApartments = wp.data.withSelect(function (select) {
		return {
			apartments: select('core').getEntityRecords('postType', 'vstrb_unit', { per_page: 100, orderby: 'title', order: 'asc' })
		};
	})(EditView);

	blocks.registerBlockType('vstrb/booking-form', {
		title: text('bookingForm', 'Booking form') + ' – Vachr',
		description: text('configure', 'Configure booking form'),
		icon: 'calendar-alt',
		category: 'widgets',
		attributes: attributes,
		supports: { html: false },
		transforms: {
			from: [{
				type: 'block',
				blocks: ['core/shortcode'],
				isMatch: function (blockAttributes) { return !!parseShortcode(blockAttributes.text); },
				transform: function (blockAttributes) { return blocks.createBlock('vstrb/booking-form', parseShortcode(blockAttributes.text)); }
			}],
			to: [{
				type: 'block',
				blocks: ['core/shortcode'],
				transform: function (blockAttributes) { return blocks.createBlock('core/shortcode', { text: buildShortcode(blockAttributes) }); }
			}]
		},
		edit: EditWithApartments,
		save: function () { return null; }
	});

	var withBookingFormShortcodeSettings = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			if (props.name !== 'core/shortcode') {
				return el(BlockEdit, props);
			}
			var shortcodeAttributes = parseShortcode(props.attributes && props.attributes.text);
			if (!shortcodeAttributes) {
				return el(BlockEdit, props);
			}
			var setShortcodeAttributes = function (updates) {
				var nextAttributes = Object.assign({}, shortcodeAttributes, updates);
				props.setAttributes({ text: buildShortcode(nextAttributes) });
			};
			return el(Fragment, null,
				el(BlockEdit, props),
				el(EditWithApartments, {
					attributes: shortcodeAttributes,
					setAttributes: setShortcodeAttributes,
					hidePreview: true
				})
			);
		};
	}, 'withBookingFormShortcodeSettings');
	wp.hooks.addFilter('editor.BlockEdit', 'vstrb/booking-form-shortcode-settings', withBookingFormShortcodeSettings);
})(window.wp);
