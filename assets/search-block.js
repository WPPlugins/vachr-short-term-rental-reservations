(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.components || (!wp.editor && !wp.blockEditor) || !wp.data) {
		return;
	}

	var blocks = wp.blocks;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var strings = window.VSTRBSearchBlockI18n || {};
	var designs = strings.designs || {};
	var boolMap = [
		['enableStripe', 'enable_stripe'],
		['enableMollie', 'enable_mollie'],
		['enablePaypal', 'enable_paypal'],
		['enableBankTransfer', 'enable_bank_transfer'],
		['enableCash', 'enable_cash'],
		['showGender', 'show_gender'],
		['showCountry', 'show_country'],
		['showChildren', 'show_children'],
		['showChildrenAges', 'show_children_ages'],
		['showAmenities', 'show_amenities'],
		['showLink', 'show_link'],
		['showRooms', 'show_rooms'],
		['showArea', 'show_area'],
		['showLocation', 'show_location'],
		['showAmenityFilter', 'show_amenity_filter']
	];
	var attributes = {
		units: { type: 'string', default: '' },
		initialResults: { type: 'number', default: 3 },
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
		showAmenities: { type: 'boolean' },
		showLink: { type: 'boolean' },
		showRooms: { type: 'boolean' },
		showArea: { type: 'boolean' },
		showLocation: { type: 'boolean' },
		showAmenityFilter: { type: 'boolean' },
		selectAction: { type: 'string', default: '' },
		resultLayout: { type: 'string', default: '' },
		template: { type: 'string', default: '' },
		formLabels: { type: 'string', default: '' },
		showDescription: { type: 'string', default: '' },
		country: { type: 'string', default: '' },
		phonePrefix: { type: 'string', default: '' },
		layout: { type: 'string', default: '' },
		design: { type: 'string', default: '' },
		order: { type: 'string', default: '' },
		fieldOrder: { type: 'string', default: '' },
		consentKey: { type: 'string', default: '' },
		consentLabel: { type: 'string', default: '' },
		consentRequired: { type: 'boolean', default: false }
	};

	function text(key, fallback) {
		return strings[key] || fallback || key;
	}

	function asBool(value, fallback) {
		if (typeof value === 'undefined' || value === null || value === '') return fallback;
		return value !== false && value !== 0 && value !== '0' && value !== 'false' && value !== 'no';
	}

	function quoteAttribute(value) {
		var valueText = String(value === null || typeof value === 'undefined' ? '' : value);
		if (valueText.indexOf('"') !== -1 && valueText.indexOf("'") === -1) return "'" + valueText + "'";
		return '"' + valueText.replace(/"/g, '&quot;') + '"';
	}

	function buildShortcode(attrs) {
		var parts = [];
		var units = String(attrs.units || '').replace(/[^0-9,]/g, '');
		var months = Math.max(0, Math.min(12, parseInt(attrs.months, 10) || 0));
		var grid = Math.max(0, Math.min(6, months || 12, parseInt(attrs.grid, 10) || 0));
		var currency = String(attrs.currency || '').toUpperCase().replace(/[^A-Z]/g, '').slice(0, 3);
		var language = String(attrs.language || '').replace(/[^a-zA-Z_]/g, '').slice(0, 8);
		var initialResults = Math.max(0, Math.min(100, parseInt(attrs.initialResults, 10) || 0));
		var country = String(attrs.country || '').toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2);
		var phonePrefix = String(attrs.phonePrefix || '').replace(/[^+0-9]/g, '').slice(0, 5);
		var consentKey = String(attrs.consentKey || '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
		if (units) parts.push('units=' + quoteAttribute(units));
		parts.push('initial_results=' + quoteAttribute(initialResults));
		if (language) parts.push('language=' + quoteAttribute(language));
		if (months > 0) parts.push('months=' + quoteAttribute(months));
		if (grid > 0) parts.push('grid=' + quoteAttribute(grid));
		if (currency) parts.push('currency=' + quoteAttribute(currency));
		if (['stacked', 'two-column', 'compact'].indexOf(attrs.layout) !== -1) parts.push('layout=' + quoteAttribute(attrs.layout));
		if (Object.prototype.hasOwnProperty.call(designs, attrs.design)) parts.push('design=' + quoteAttribute(attrs.design));
		if (attrs.formLabels === 'icons') parts.push('form_labels="icons"');
		if (Object.prototype.hasOwnProperty.call(strings.templates || {}, attrs.template)) parts.push('template=' + quoteAttribute(attrs.template));
		if (Object.prototype.hasOwnProperty.call(strings.resultLayouts || {}, attrs.resultLayout)) parts.push('result_layout=' + quoteAttribute(attrs.resultLayout));
		if (['detail', 'booking', 'page'].indexOf(attrs.selectAction) !== -1) parts.push('select_action=' + quoteAttribute(attrs.selectAction));
		if (['none', 'short', 'full'].indexOf(attrs.showDescription) !== -1) parts.push('show_description=' + quoteAttribute(attrs.showDescription));
		if (attrs.order) parts.push('order=' + quoteAttribute(attrs.order));
		if (attrs.fieldOrder) parts.push('field_order=' + quoteAttribute(attrs.fieldOrder));
		boolMap.forEach(function (mapping) {
			if (typeof attrs[mapping[0]] === 'boolean') parts.push(mapping[1] + '=' + quoteAttribute(attrs[mapping[0]] ? '1' : '0'));
		});
		if (country.length === 2) parts.push('country=' + quoteAttribute(country));
		if (/^\+[0-9]{1,4}$/.test(phonePrefix)) parts.push('phone_prefix=' + quoteAttribute(phonePrefix));
		if (consentKey) parts.push('consent_key=' + quoteAttribute(consentKey));
		if (attrs.consentLabel) parts.push('consent_label=' + quoteAttribute(attrs.consentLabel));
		if (asBool(attrs.consentRequired, false)) parts.push('consent_required="1"');
		return '[vstrb_search' + (parts.length ? ' ' + parts.join(' ') : '') + ']';
	}

	function parseShortcode(value) {
		var shortcode = String(value || '').match(/^\s*\[vstrb_search\b([\s\S]*)\]\s*$/i);
		if (!shortcode) return null;
		var parsed = {};
		var attributePattern = /([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*=?\s*(?:"([^"]*)"|'([^']*)'|([^\s\]]+))/g;
		var match;
		while ((match = attributePattern.exec(shortcode[1]))) {
			parsed[match[1].toLowerCase()] = typeof match[2] !== 'undefined' ? match[2] : (typeof match[3] !== 'undefined' ? match[3] : match[4]);
		}
		function has(name) { return Object.prototype.hasOwnProperty.call(parsed, name); }
		function get(name, fallback) { return has(name) ? parsed[name] : fallback; }
		var result = {
			units: get('units', ''),
			initialResults: Math.max(0, Math.min(100, parseInt(get('initial_results', 3), 10) || 0)),
			months: parseInt(get('months', 0), 10) || 0,
			grid: parseInt(get('grid', 0), 10) || 0,
			currency: get('currency', ''),
			language: get('language', ''),
			country: get('country', ''),
			phonePrefix: get('phone_prefix', ''),
			layout: get('layout', ''),
			design: get('design', ''),
			resultLayout: get('result_layout', ''),
			template: get('template', ''),
			formLabels: get('form_labels', ''),
			showDescription: get('show_description', ''),
			selectAction: get('select_action', ''),
			order: get('order', ''),
			fieldOrder: get('field_order', ''),
			consentKey: get('consent_key', ''),
			consentLabel: get('consent_label', ''),
			consentRequired: asBool(get('consent_required', false), false)
		};
		boolMap.forEach(function (mapping) {
			result[mapping[0]] = has(mapping[1]) ? asBool(get(mapping[1]), false) : undefined;
		});
		return result;
	}

	var BlockControls = wp.blockEditor ? wp.blockEditor.BlockControls : wp.editor.BlockControls;
	var ToolbarButton = wp.components.ToolbarButton;
	var Modal = wp.components.Modal;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var CheckboxControl = wp.components.CheckboxControl;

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
			var selectedUnits = String(attrs.units || '').split(',').filter(Boolean);

			function select(label, name, value, options, onChange) {
				return el(SelectControl, {
					label: label,
					value: String(value),
					options: options,
					onChange: onChange || function (nextValue) { set(name, nextValue); }
				});
			}
			function textField(label, name, value, placeholder) {
				return el(TextControl, { label: label, value: value || '', placeholder: placeholder || '', onChange: function (nextValue) { set(name, nextValue); } });
			}
			function numberField(label, name, value, min, max) {
				return el(TextControl, { label: label, type: 'number', min: min, max: max, value: String(typeof value === 'number' ? value : 3), onChange: function (nextValue) {
					var parsed = parseInt(nextValue, 10);
					set(name, Math.max(min, Math.min(max, Number.isNaN(parsed) ? min : parsed)));
				} });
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
			function toggleUnit(id, checked) {
				var next = selectedUnits.filter(function (item) { return item !== String(id); });
				if (checked) next.push(String(id));
				set('units', next.join(','));
			}

			var formDefaults = strings.formDefaults || {};
			var getDefault = function (key) { return !!formDefaults[key]; };
			var layoutLabels = { stacked: text('stacked', 'Stacked'), 'two-column': text('twoColumns', 'Two columns'), compact: text('compact', 'Compact') };
			var layoutOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + (layoutLabels[strings.defaultLayout] || layoutLabels.stacked) + ')', value: '' }]
				.concat(Object.keys(layoutLabels).map(function (key) { return { label: layoutLabels[key], value: key }; }));
			var designOptions = [{ label: text('useGlobalSetting', 'Use global setting') + ' (' + (designs[strings.defaultDesign] || designs.classic || '') + ')', value: '' }]
				.concat(Object.keys(designs).map(function (key) { return { label: designs[key], value: key }; }));
			var templates = strings.templates || {};
			var templateOptions = Object.keys(templates).map(function (key) { return { label: templates[key], value: key === 'classic' ? '' : key }; });
			var cardDefaults = strings.searchCardDefaults || {};
			var resultLayouts = strings.resultLayouts || {};
			var globalLabel = text('useGlobalSetting', 'Use global setting');
			var resultLayoutOptions = [{ label: globalLabel + ' (' + (resultLayouts[cardDefaults.layout] || '') + ')', value: '' }]
				.concat(Object.keys(resultLayouts).map(function (key) { return { label: resultLayouts[key], value: key }; }));
			var descriptionLabels = { none: text('descriptionHide', 'Hide'), short: text('descriptionShort', 'Short excerpt'), full: text('descriptionFull', 'Full text') };
			var descriptionOptions = [{ label: globalLabel + ' (' + (descriptionLabels[cardDefaults.description] || '') + ')', value: '' }]
				.concat(Object.keys(descriptionLabels).map(function (key) { return { label: descriptionLabels[key], value: key }; }));
			var selectLabels = { detail: text('selectDetail', 'Show all apartment details, then the booking form'), page: text('selectPage', 'Open the apartment page'), booking: text('selectBooking', 'Open the booking form directly') };
			var selectActionOptions = [{ label: globalLabel + ' (' + (selectLabels[cardDefaults.select_action] || '') + ')', value: '' }]
				.concat(Object.keys(selectLabels).map(function (key) { return { label: selectLabels[key], value: key }; }));
			var summary = selectedUnits.length ? text('apartment', 'Apartment') + ': ' + selectedUnits.map(function (id) { return '#' + id; }).join(', ') : text('allUnits', 'All accommodation');

			return el(Fragment, null,
				el(BlockControls, null,
					el(ToolbarButton, {
						icon: 'admin-generic',
						label: text('configure', 'Configure search form'),
						onClick: function () { component.setState({ settingsOpen: true }); }
					})
				),
				component.props.hidePreview ? null : el('div', { className: 'vstrb-search-block', style: { border: '1px solid #c3c4c7', borderRadius: '4px', padding: '16px', background: '#fff' } },
					el('strong', null, text('searchForm', 'Accommodation search')),
					el('p', { style: { margin: '8px 0 4px' } }, summary),
					el('code', { style: { display: 'block', overflowWrap: 'anywhere', marginTop: '8px' } }, buildShortcode(attrs))
				),
				component.state.settingsOpen ? el(Modal, {
					title: text('searchForm', 'Accommodation search'),
					onRequestClose: function () { component.setState({ settingsOpen: false }); },
					isDismissible: true,
					className: 'vstrb-booking-form-settings-modal'
				},
					el('fieldset', { style: { border: '1px solid #c3c4c7', padding: '12px 16px', margin: '0 0 16px' } },
						el('legend', null, text('searchedUnits', 'Searched accommodation')),
						apartments.map(function (apartment) {
							var title = apartment.title && apartment.title.rendered ? apartment.title.rendered : (apartment.title || '');
							return el(CheckboxControl, {
								key: apartment.id,
								label: title || ('#' + apartment.id),
								checked: selectedUnits.indexOf(String(apartment.id)) !== -1,
								onChange: function (checked) { toggleUnit(apartment.id, checked); }
							});
						}),
						el('p', { className: 'description' }, text('allUnitsHelp', 'Leave all unchecked to search all accommodation.'))
					),
					el('div', { style: { display: 'flex', gap: '16px', flexWrap: 'wrap' } },
						el('div', { style: { flex: '1 1 180px' } }, textField(text('currencyOverride', 'Currency override'), 'currency', attrs.currency, formDefaults.currency || 'EUR')),
						el('div', { style: { flex: '1 1 180px' } }, textField(text('languageOverride', 'Language override'), 'language', attrs.language, formDefaults.language || text('siteLanguage', 'Site language')))
					),
					el('p', { className: 'description' }, text('leaveBlankForGlobal', 'Leave blank to use the global setting.')),
					select(text('template', 'Template'), 'template', attrs.template || '', templateOptions),
					select(text('formLabels', 'Field labels'), 'formLabels', attrs.formLabels || 'text', Object.keys(strings.labelModes || {}).map(function (key) { return { label: strings.labelModes[key], value: key }; })),
					el('p', { className: 'description' }, text('templateHelp', 'A template sets the form look and default result options. Options below override it.')),
					select(text('resultLayout', 'Result layout override'), 'resultLayout', attrs.resultLayout || '', resultLayoutOptions),
					numberField(text('initialResults', 'Initial accommodation results (0 to disable)'), 'initialResults', attrs.initialResults, 0, 100),
					select(text('descriptionOverride', 'Apartment description'), 'showDescription', attrs.showDescription || '', descriptionOptions),
					boolOverride(text('showAmenities', 'Amenities list'), 'showAmenities', cardDefaults.amenities === '1'),
					boolOverride(text('showLink', 'Apartment page link'), 'showLink', cardDefaults.link === '1'),
					boolOverride(text('showRooms', 'Rooms filter'), 'showRooms', true),
					boolOverride(text('showArea', 'Area filter'), 'showArea', false),
					boolOverride(text('showLocation', 'Address filter'), 'showLocation', false),
					boolOverride(text('showAmenityFilter', 'Amenities filter'), 'showAmenityFilter', false),
					select(text('selectAction', 'After clicking Select'), 'selectAction', attrs.selectAction || '', selectActionOptions),
					select(text('layout', 'Booking form layout'), 'layout', attrs.layout || '', layoutOptions),
					select(text('design', 'Design'), 'design', attrs.design || '', designOptions),
					textField(text('sectionOrder', 'Booking form section order'), 'order', attrs.order, strings.defaultSectionOrder || ''),
					textField(text('fieldOrder', 'Contact field order'), 'fieldOrder', attrs.fieldOrder, strings.defaultFieldOrder || ''),
					el('fieldset', { style: { border: '1px solid #c3c4c7', padding: '12px 16px', margin: '16px 0' } },
						el('legend', null, text('paymentMethods', 'Payment methods')),
						boolOverride(text('stripe', 'Payment card (Stripe)'), 'enableStripe', getDefault('enable_stripe')),
						boolOverride(text('mollie', 'Payment card (Mollie)'), 'enableMollie', getDefault('enable_mollie')),
						boolOverride(text('paypal', 'PayPal'), 'enablePaypal', getDefault('enable_paypal')),
						boolOverride(text('bankTransfer', 'Bank transfer'), 'enableBankTransfer', getDefault('enable_bank_transfer')),
						boolOverride(text('cash', 'Cash'), 'enableCash', getDefault('enable_cash'))
					),
					boolOverride(text('gender', 'Gender'), 'showGender', getDefault('show_gender')),
					boolOverride(text('country', 'Country'), 'showCountry', getDefault('show_country')),
					boolOverride(text('children', 'Children'), 'showChildren', getDefault('show_children')),
					boolOverride(text('childrenAges', 'Children ages'), 'showChildrenAges', getDefault('show_children_ages')),
					textField(text('countryOverride', 'Selected country override'), 'country', attrs.country, formDefaults.country || text('none', 'None')),
					textField(text('phonePrefixOverride', 'Default phone prefix'), 'phonePrefix', attrs.phonePrefix, text('phonePrefixHelp', 'Enter a calling code such as +420. Leave blank to use the selected country or browser locale.'))
				) : null
			);
		}
	};

	var EditWithApartments = wp.data.withSelect(function (select) {
		return {
			apartments: select('core').getEntityRecords('postType', 'vstrb_unit', { per_page: 100, orderby: 'title', order: 'asc' })
		};
	})(EditView);

	blocks.registerBlockType('vstrb/search', {
		title: text('searchForm', 'Accommodation search') + ' – Vachr',
		description: text('configure', 'Configure search form'),
		icon: 'search',
		category: 'widgets',
		attributes: attributes,
		supports: { html: false },
		transforms: {
			from: [{
				type: 'block',
				blocks: ['core/shortcode'],
				isMatch: function (blockAttributes) { return !!parseShortcode(blockAttributes.text); },
				transform: function (blockAttributes) { return blocks.createBlock('vstrb/search', parseShortcode(blockAttributes.text)); }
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

	var withSearchShortcodeSettings = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			if (props.name !== 'core/shortcode') return el(BlockEdit, props);
			var shortcodeAttributes = parseShortcode(props.attributes && props.attributes.text);
			if (!shortcodeAttributes) return el(BlockEdit, props);
			return el(Fragment, null,
				el(BlockEdit, props),
				el(EditWithApartments, {
					attributes: shortcodeAttributes,
					setAttributes: function (updates) {
						props.setAttributes({ text: buildShortcode(Object.assign({}, shortcodeAttributes, updates)) });
					},
					hidePreview: true
				})
			);
		};
	}, 'withSearchShortcodeSettings');
	wp.hooks.addFilter('editor.BlockEdit', 'vstrb/search-shortcode-settings', withSearchShortcodeSettings);

	var detailFieldKeys = ['capacity', 'children', 'rooms', 'bedrooms', 'bathrooms', 'beds', 'area', 'floor', 'address'];

	function parseUnitDetailsShortcode(value) {
		var shortcode = String(value || '').match(/^\s*\[vstrb_unit_details\b([\s\S]*)\]\s*$/i);
		if (!shortcode) return null;
		var parsed = {};
		var attributePattern = /([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*=?\s*(?:"([^"]*)"|'([^']*)'|([^\s\]]+))/g;
		var match;
		while ((match = attributePattern.exec(shortcode[1]))) {
			parsed[match[1].toLowerCase()] = typeof match[2] !== 'undefined' ? match[2] : (typeof match[3] !== 'undefined' ? match[3] : match[4]);
		}
		parsed.showFields = Object.prototype.hasOwnProperty.call(parsed, 'show')
			? String(parsed.show).split(',').map(function (key) { return key.trim(); }).filter(function (key) { return detailFieldKeys.indexOf(key) !== -1; })
			: detailFieldKeys.slice();
		parsed.display = parsed.display === 'text' ? 'text' : 'icons';
		return parsed;
	}

	function buildUnitDetailsShortcode(attrs) {
		var parts = [];
		var unit = String(attrs.unit || '').replace(/[^0-9]/g, '');
		var language = String(attrs.language || '').replace(/[^a-zA-Z_]/g, '').slice(0, 8);
		var fields = detailFieldKeys.filter(function (key) { return Array.isArray(attrs.showFields) && attrs.showFields.indexOf(key) !== -1; });
		if (unit && parseInt(unit, 10) > 0) parts.push('unit=' + quoteAttribute(unit));
		if (language) parts.push('language=' + quoteAttribute(language));
		if (fields.length !== detailFieldKeys.length) parts.push('show=' + quoteAttribute(fields.length ? fields.join(',') : 'none'));
		if (['grid', 'table'].indexOf(attrs.layout) !== -1) parts.push('layout=' + quoteAttribute(attrs.layout));
		if (attrs.display === 'text') parts.push('display="text"');
		return '[vstrb_unit_details' + (parts.length ? ' ' + parts.join(' ') : '') + ']';
	}

	var UnitDetailsSettings = class extends wp.element.Component {
		constructor(props) {
			super(props);
			this.state = { settingsOpen: false };
		}

		render() {
			var component = this;
			var props = this.props;
			var attrs = props.attributes;
			var labels = strings.detailFields || {};
			var selectedFields = attrs.showFields || detailFieldKeys;
			var set = function (name, value) {
				var next = Object.assign({}, attrs, { showFields: selectedFields });
				next[name] = value;
				props.setAttributes({ text: buildUnitDetailsShortcode(next) });
			};
			var currentLayout = ['grid', 'compact', 'table'].indexOf(attrs.layout) !== -1 ? attrs.layout : 'compact';

			return el(Fragment, null,
				el(BlockControls, null,
					el(ToolbarButton, {
						icon: 'admin-generic',
						label: text('configureUnitDetails', 'Configure apartment details'),
						onClick: function () { component.setState({ settingsOpen: true }); }
					})
				),
				component.state.settingsOpen ? el(Modal, {
					title: text('unitDetails', 'Apartment details'),
					onRequestClose: function () { component.setState({ settingsOpen: false }); },
					isDismissible: true,
					className: 'vstrb-booking-form-settings-modal'
				},
					el(TextControl, { label: text('apartment', 'Apartment') + ' ID', type: 'number', min: 0, value: attrs.unit || '', onChange: function (value) { set('unit', value); } }),
					el(TextControl, { label: text('languageOverride', 'Language override'), value: attrs.language || '', onChange: function (value) { set('language', value); } }),
					el(SelectControl, {
						label: text('detailsLayout', 'Details layout'),
						value: currentLayout,
						options: [
							{ label: strings.detailsGrid || 'Grid', value: 'grid' },
							{ label: strings.compact || 'Compact', value: 'compact' },
							{ label: strings.detailsTable || 'Table', value: 'table' }
						],
						onChange: function (value) { set('layout', value); }
					}),
					el(SelectControl, {
						label: strings.detailsDisplay || 'Details display',
						value: attrs.display === 'text' ? 'text' : 'icons',
						options: [
							{ label: strings.detailsIcons || 'Icons', value: 'icons' },
							{ label: strings.detailsText || 'Text', value: 'text' }
						],
						onChange: function (value) { set('display', value); }
					}),
					el('fieldset', { style: { border: '1px solid #c3c4c7', padding: '12px 16px', margin: '16px 0' } },
						el('legend', null, text('detailsFields', 'Fields to show')),
						detailFieldKeys.map(function (key) {
							return el(CheckboxControl, {
								key: key,
								label: labels[key] || key,
								checked: selectedFields.indexOf(key) !== -1,
								onChange: function (checked) {
									var nextFields = selectedFields.filter(function (field) { return field !== key; });
									if (checked) nextFields.push(key);
									var nextAttrs = Object.assign({}, attrs, { showFields: nextFields });
									props.setAttributes({ text: buildUnitDetailsShortcode(nextAttrs) });
								}
							});
						})
					)
				) : null
			);
		}
	};

	var withUnitDetailsShortcodeSettings = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			if (props.name !== 'core/shortcode') return el(BlockEdit, props);
			var shortcodeAttributes = parseUnitDetailsShortcode(props.attributes && props.attributes.text);
			if (!shortcodeAttributes) return el(BlockEdit, props);
			return el(Fragment, null,
				el(BlockEdit, props),
				el(UnitDetailsSettings, {
					attributes: shortcodeAttributes,
					setAttributes: function (updates) { props.setAttributes(updates); }
				})
			);
		};
	}, 'withUnitDetailsShortcodeSettings');
	wp.hooks.addFilter('editor.BlockEdit', 'vstrb/unit-details-shortcode-settings', withUnitDetailsShortcodeSettings);

	var genericShortcodeFields = {
		vstrb_guest_portal: [],
		vstrb_billing_form: ['booking_id', 'external_id', 'token', 'booking_id_param', 'external_id_param', 'token_param'],
		vstrb_availability_calendar: ['unit', 'months', 'grid', 'currency', 'language', 'design'],
		vstrb_ai_availability: ['unit', 'days'],
		vstrb_guest_registration: ['unit', 'title', 'language', 'booking_id', 'booking_token', 'guest_count', 'param', 'name', 'match', 'fallback'],
		vstrb_staff_bookings: ['email', 'unit', 'days', 'limit', 'include_registrations', 'status', 'fields', 'allow_status_edit', 'allow_payment_edit', 'include_imported'],
		vstrb_staff_tasks: ['email', 'unit', 'days'],
		vstrb_unit_description: ['unit', 'language'],
		vstrb_unit_gallery: ['unit', 'columns', 'size', 'ratio', 'fit', 'image_ids', 'filter_images', 'link', 'captions', 'language', 'desktop_layout', 'mobile_layout', 'caption_position', 'caption_overlay_position', 'caption_align', 'caption_color', 'caption_background', 'caption_font', 'caption_font_size', 'caption_offset_top', 'caption_offset_right', 'caption_offset_bottom', 'caption_offset_left'],
		vstrb_unit_amenity_list: ['unit', 'language', 'show_descriptions', 'grouped'],
		vstrb_unit_arrival_instructions: ['unit', 'language'],
		vstrb_unit_arrival_instructions_by_name: ['param', 'name', 'language', 'match', 'show_title', 'fallback'],
		vstrb_unit_arrival_instructions_by_code: ['param', 'code', 'language', 'show_title', 'fallback'],
		vstrb_unit_arrival_instructions_by_reservation: ['unit', 'date_from_param', 'date_to_param', 'first_name_param', 'last_name_param', 'date_from', 'date_to', 'first_name', 'last_name', 'language', 'show_title', 'fallback', 'available_days_before', 'unavailable_text'],
		vstrb_unit_bank_transfer_instructions: ['unit', 'language']
	};

	function parseGenericVstrbShortcode(value) {
		var shortcode = String(value || '').match(/^\s*\[(vstrb_[a-z0-9_]+)\b([\s\S]*)\]\s*$/i);
		if (!shortcode || !Object.prototype.hasOwnProperty.call(genericShortcodeFields, shortcode[1].toLowerCase())) return null;
		var attributes = {};
		var attributePattern = /([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*=?\s*(?:"([^"]*)"|'([^']*)'|([^\s\]]+))/g;
		var match;
		while ((match = attributePattern.exec(shortcode[2]))) {
			attributes[match[1].toLowerCase()] = typeof match[2] !== 'undefined' ? match[2] : (typeof match[3] !== 'undefined' ? match[3] : match[4]);
		}
		return { name: shortcode[1].toLowerCase(), attributes: attributes };
	}

	function buildGenericVstrbShortcode(name, values, keys) {
		var parts = [];
		keys.forEach(function (key) {
			if (!Object.prototype.hasOwnProperty.call(values, key)) return;
			var value = String(values[key] === null || typeof values[key] === 'undefined' ? '' : values[key]);
			if (value !== '') parts.push(key + '=' + quoteAttribute(value));
		});
		return '[' + name + (parts.length ? ' ' + parts.join(' ') : '') + ']';
	}

	function humanizeShortcodeAttribute(key) {
		var label = String(key).replace(/_/g, ' ');
		return label.charAt(0).toUpperCase() + label.slice(1);
	}

	var GenericShortcodeSettings = class extends wp.element.Component {
		constructor(props) {
			super(props);
			this.state = { settingsOpen: false };
		}

		render() {
			var component = this;
			var data = this.props.data;
			var keys = genericShortcodeFields[data.name].slice();
			Object.keys(data.attributes).forEach(function (key) { if (keys.indexOf(key) === -1) keys.push(key); });
			return el(Fragment, null,
				el(BlockControls, null,
					el(ToolbarButton, {
						icon: 'admin-generic',
						label: text('configureShortcode', 'Configure shortcode'),
						onClick: function () { component.setState({ settingsOpen: true }); }
					})
				),
				component.state.settingsOpen ? el(Modal, {
					title: text('shortcodeSettings', 'Shortcode settings'),
					onRequestClose: function () { component.setState({ settingsOpen: false }); },
					isDismissible: true,
					className: 'vstrb-booking-form-settings-modal'
				},
					el('p', null, el('code', null, '[' + data.name + ']')),
					keys.length ? el('fieldset', { style: { border: '1px solid #c3c4c7', padding: '12px 16px', margin: '0 0 16px' } },
						el('legend', null, text('shortcodeAttributes', 'Shortcode attributes')),
						keys.map(function (key) {
							var isSensitive = ['token', 'booking_token'].indexOf(key) !== -1;
							var value = data.attributes[key] || '';
							if (['allow_status_edit', 'allow_payment_edit', 'include_imported'].indexOf(key) !== -1) {
								return el(SelectControl, {
									key: key,
									label: humanizeShortcodeAttribute(key),
									value: value === '' ? (key === 'include_imported' ? '0' : '1') : value,
									options: [{ label: 'Yes', value: '1' }, { label: 'No', value: '0' }],
									onChange: function (nextValue) {
										var next = Object.assign({}, data.attributes);
										next[key] = nextValue;
										component.props.setAttributes({ text: buildGenericVstrbShortcode(data.name, next, keys) });
									}
								});
							}
							return el(TextControl, {
								key: key,
								label: humanizeShortcodeAttribute(key),
								type: isSensitive ? 'password' : 'text',
								value: value,
								onChange: function (nextValue) {
									var next = Object.assign({}, data.attributes);
									if (nextValue === '') delete next[key];
									else next[key] = nextValue;
									component.props.setAttributes({ text: buildGenericVstrbShortcode(data.name, next, keys) });
								}
							});
						}),
						el('p', { className: 'description' }, text('shortcodeDefaultsHelp', 'Leave a field blank to use its shortcode default.'))
					) : el('p', { className: 'description' }, text('shortcodeNoAttributes', 'This shortcode has no configurable attributes.'))
				) : null
			);
		}
	};

	var withGenericVstrbShortcodeSettings = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			if (props.name !== 'core/shortcode') return el(BlockEdit, props);
			var data = parseGenericVstrbShortcode(props.attributes && props.attributes.text);
			if (!data) return el(BlockEdit, props);
			return el(Fragment, null,
				el(BlockEdit, props),
				el(GenericShortcodeSettings, { data: data, setAttributes: function (updates) { props.setAttributes(updates); } })
			);
		};
	}, 'withGenericVstrbShortcodeSettings');
	wp.hooks.addFilter('editor.BlockEdit', 'vstrb/generic-shortcode-settings', withGenericVstrbShortcodeSettings);
})(window.wp);
