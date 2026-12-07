(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var blockEditor = wp.blockEditor || wp.editor;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var c = wp.components;
	var ServerSideRender = (wp.serverSideRender && (wp.serverSideRender.default || wp.serverSideRender)) || c.ServerSideRender;
	var cfg = window.VSTRBUnitGalleryBlock || { units: [], i18n: {} };
	var t = cfg.i18n || {};

	wp.blocks.registerBlockType('vstrb/unit-gallery', {
		title: t.title + ' – Vachr',
		description: t.description,
		icon: 'format-gallery',
		category: 'widgets',
		attributes: {
			unit: { type: 'number', default: 0 },
			columns: { type: 'number', default: 3 },
			size: { type: 'string', default: 'large' },
			ratio: { type: 'string', default: '4-3' },
			fit: { type: 'string', default: 'cover' },
			imageIds: { type: 'array', default: [] },
			filterImages: { type: 'boolean', default: false },
			link: { type: 'string', default: 'lightbox' },
			captions: { type: 'boolean', default: false },
			language: { type: 'string', default: '' },
			captionPosition: { type: 'string', default: 'below' },
			captionOverlayPosition: { type: 'string', default: 'bottom' },
			captionAlign: { type: 'string', default: 'center' },
			captionColor: { type: 'string', default: '' },
			captionBackground: { type: 'string', default: '' },
			captionFont: { type: 'string', default: 'inherit' },
			captionFontSize: { type: 'number', default: 14 },
			captionOffsetTop: { type: 'number', default: 0 },
			captionOffsetRight: { type: 'number', default: 0 },
			captionOffsetBottom: { type: 'number', default: 0 },
			captionOffsetLeft: { type: 'number', default: 0 },
			desktopLayout: { type: 'string', default: 'gallery' },
			mobileLayout: { type: 'string', default: 'carousel' }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			function pickerColorValue(color) {
				if (!color) return '';
				if (typeof color === 'string') return color;
				if (color.rgb && typeof color.rgb.a === 'number' && color.rgb.a < 1) {
					return 'rgba(' + Math.round(color.rgb.r) + ', ' + Math.round(color.rgb.g) + ', ' + Math.round(color.rgb.b) + ', ' + Math.max(0, Math.min(1, color.rgb.a)) + ')';
				}
				return color.hex || '';
			}
			var unitOptions = [{ label: t.selectUnit, value: 0 }].concat((cfg.units || []).map(function (u) {
				return { label: u.title, value: u.id };
			}));
			var selectedUnit = (cfg.units || []).filter(function (u) { return u.id === a.unit; })[0];
			var galleryImages = selectedUnit ? (selectedUnit.images || []) : [];
			var imageControls = galleryImages.length ? el('div', { className: 'vstrb-unit-gallery-image-control' },
				el('div', { className: 'components-base-control__label' }, t.photosToShow),
				el('div', { className: 'vstrb-unit-gallery-image-list' }, galleryImages.map(function (image) {
					var visibleIds = a.filterImages ? (a.imageIds || []).map(Number) : galleryImages.map(function (item) { return item.id; });
					return el(c.CheckboxControl, {
						key: image.id,
						checked: visibleIds.indexOf(image.id) !== -1,
						label: el('span', { className: 'vstrb-unit-gallery-image-choice' },
							el('img', { src: image.url, alt: '' }),
							el('span', null, image.title)
						),
						onChange: function (checked) {
							var nextIds = visibleIds.slice();
						var index = nextIds.indexOf(image.id);
						if (checked && index === -1) nextIds.push(image.id);
						if (!checked && index !== -1) nextIds.splice(index, 1);
						set({ filterImages: true, imageIds: nextIds });
						}
					});
				})),
				el(c.Button, {
					isSecondary: true,
					onClick: function () { set({ filterImages: false, imageIds: [] }); }
				}, t.showAllPhotos)
			) : null;
			var unitControl = el(c.SelectControl, {
				label: t.apartment,
				value: a.unit,
				options: unitOptions,
				onChange: function (v) { set({ unit: parseInt(v, 10) || 0 }); }
			});
			var settings = el(InspectorControls, null,
				el(c.PanelBody, { title: t.settings, initialOpen: true },
					unitControl,
					imageControls,
					el(c.SelectControl, { label: t.desktopLayout, value: a.desktopLayout || 'gallery', onChange: function (v) { set({ desktopLayout: v }); }, options: [
						{ label: t.layoutGallery, value: 'gallery' }, { label: t.layoutCarousel, value: 'carousel' }
					]}),
					el(c.SelectControl, { label: t.mobileLayout, value: a.mobileLayout || 'carousel', onChange: function (v) { set({ mobileLayout: v }); }, options: [
						{ label: t.layoutGallery, value: 'gallery' }, { label: t.layoutCarousel, value: 'carousel' }
					]}),
					el(c.RangeControl, { label: t.columns, value: a.columns, min: 1, max: 9, onChange: function (v) { set({ columns: v || 3 }); } }),
					el(c.SelectControl, {
						label: t.size,
						value: a.size,
						onChange: function (v) { set({ size: v }); },
						options: [
							{ label: t.sizeThumbnail, value: 'thumbnail' },
							{ label: t.sizeMedium, value: 'medium' },
							{ label: t.sizeMediumLarge, value: 'medium_large' },
							{ label: t.sizeLarge, value: 'large' },
							{ label: t.sizeFull, value: 'full' }
						]
					}),
					el(c.SelectControl, {
						label: t.ratio,
						value: a.ratio || '4-3',
						onChange: function (v) { set({ ratio: v }); },
						options: [
							{ label: t.ratioOriginal, value: 'original' },
							{ label: t.ratioSquare, value: 'square' },
							{ label: t.ratioThreeTwo, value: '3-2' },
							{ label: t.ratioFourThree, value: '4-3' },
							{ label: t.ratioSixteenNine, value: '16-9' }
						]
					}),
					el(c.SelectControl, {
						label: t.fit,
						value: a.fit || 'cover',
						onChange: function (v) { set({ fit: v }); },
						options: [
							{ label: t.fitCover, value: 'cover' },
							{ label: t.fitContain, value: 'contain' }
						]
					}),
					el(c.SelectControl, {
						label: t.link,
						value: a.link,
						onChange: function (v) { set({ link: v }); },
						options: [
							{ label: t.linkLightbox, value: 'lightbox' },
							{ label: t.linkFile, value: 'file' },
							{ label: t.linkNone, value: 'none' }
						]
					}),
					el(c.ToggleControl, { label: t.captions, checked: !!a.captions, onChange: function (v) { set({ captions: !!v }); } }),
					el(c.SelectControl, {
						label: t.captionLanguage,
						value: a.language || '',
						onChange: function (v) { set({ language: v }); },
						options: [{ label: t.captionLanguageAuto, value: '' }].concat(Object.keys(cfg.languages || {}).map(function (code) {
							return { label: cfg.languages[code], value: code };
						}))
					})
				),
				el(c.PanelBody, { title: t.captionStyling, initialOpen: false },
					el(c.SelectControl, {
						label: t.captionPlacement,
						value: a.captionPosition || 'below',
						onChange: function (v) { set({ captionPosition: v }); },
						options: [
							{ label: t.captionBelow, value: 'below' },
							{ label: t.captionInside, value: 'overlay' }
						]
					}),
					a.captionPosition === 'overlay' ? el(c.SelectControl, {
						label: t.captionOverlayPosition,
						value: a.captionOverlayPosition || 'bottom',
						onChange: function (v) { set({ captionOverlayPosition: v }); },
						options: [
							{ label: t.captionTop, value: 'top' },
							{ label: t.captionBottom, value: 'bottom' }
						]
					}) : null,
					a.captionPosition === 'overlay' ? el('div', { className: 'vstrb-unit-gallery-caption-offsets' },
						el(c.RangeControl, { label: t.captionOffsetTop, value: a.captionOffsetTop || 0, min: 0, max: 50, onChange: function (v) { set({ captionOffsetTop: v || 0 }); } }),
						el(c.RangeControl, { label: t.captionOffsetRight, value: a.captionOffsetRight || 0, min: 0, max: 50, onChange: function (v) { set({ captionOffsetRight: v || 0 }); } }),
						el(c.RangeControl, { label: t.captionOffsetBottom, value: a.captionOffsetBottom || 0, min: 0, max: 50, onChange: function (v) { set({ captionOffsetBottom: v || 0 }); } }),
						el(c.RangeControl, { label: t.captionOffsetLeft, value: a.captionOffsetLeft || 0, min: 0, max: 50, onChange: function (v) { set({ captionOffsetLeft: v || 0 }); } })
					) : null,
					el(c.SelectControl, {
						label: t.captionAlignment,
						value: a.captionAlign || 'center',
						onChange: function (v) { set({ captionAlign: v }); },
						options: [
							{ label: t.captionLeft, value: 'left' },
							{ label: t.captionCenter, value: 'center' },
							{ label: t.captionRight, value: 'right' }
						]
					}),
					el(c.SelectControl, {
						label: t.captionFont,
						value: a.captionFont || 'inherit',
						onChange: function (v) { set({ captionFont: v }); },
						options: [
							{ label: t.captionFontInherit, value: 'inherit' },
							{ label: t.captionFontSans, value: 'sans-serif' },
							{ label: t.captionFontSerif, value: 'serif' },
							{ label: t.captionFontMono, value: 'monospace' }
						]
					}),
					el(c.RangeControl, {
						label: t.captionFontSize,
						value: a.captionFontSize || 14,
						min: 12,
						max: 32,
						onChange: function (v) { set({ captionFontSize: v || 14 }); }
					}),
					el('div', { className: 'vstrb-unit-gallery-color-control' },
						el('div', { className: 'components-base-control__label' }, t.captionTextColor),
						el(c.ColorPicker, { color: a.captionColor || '#333333', disableAlpha: true, onChangeComplete: function (color) { set({ captionColor: (color && color.hex) || '' }); } })
					),
					a.captionPosition === 'overlay' ? el('div', { className: 'vstrb-unit-gallery-color-control' },
						el('div', { className: 'components-base-control__label' }, t.captionBackgroundColor),
						el(c.ColorPicker, { color: a.captionBackground || '#000000', disableAlpha: false, onChangeComplete: function (color) { set({ captionBackground: pickerColorValue(color) }); } })
					) : null
				)
			);
			var body = a.unit
				? el(ServerSideRender, { block: 'vstrb/unit-gallery', attributes: a })
				: el(c.Placeholder, { icon: 'format-gallery', label: t.title }, unitControl);
			return el('div', useBlockProps ? useBlockProps() : {}, settings, body);
		},
		save: function () { return null; }
	});
})(window.wp);
