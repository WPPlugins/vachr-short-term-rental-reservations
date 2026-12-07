(function () {
    'use strict';

    function initStylePreview() {
        var frame = document.getElementById('vstrb-style-preview-frame');
        var form = frame && frame.closest('form');
        if (!frame || !form) return;

        var labels = frame.dataset;
        function escapeHtml(text) {
            return String(text || '').replace(/[&<>"']/g, function (character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                }[character];
            });
        }
        function label(name) {
            return escapeHtml(labels['label' + name]);
        }

        var days = [
            ['1', labels.labelAvailable, '120 EUR', ''],
            ['2', labels.labelAvailable, '110 EUR', 'disc'],
            ['3', labels.labelSelected, '105 EUR', 'sel'],
            ['4', labels.labelSelected, '105 EUR', 'inrange'],
            ['5', labels.labelOccupied, '', 'occ'],
            ['6', labels.labelOccupied, '', 'occ'],
            ['7', labels.labelAvailable, '135 EUR', 'surch'],
            ['8', labels.labelAvailable, '120 EUR', ''],
            ['9', labels.labelAvailable, '120 EUR', ''],
            ['10', labels.labelOccupied, '', 'vstrb-checkin'],
            ['11', labels.labelOccupied, '', 'occ'],
            ['12', labels.labelAvailable, '115 EUR', 'vstrb-checkout'],
            ['13', labels.labelAvailable, '115 EUR', ''],
            ['14', labels.labelAvailable, '115 EUR', '']
        ];
        var dayHtml = days.map(function (day) {
            var priceClass = day[3] === 'disc' || day[3] === 'surch' ? ' ' + day[3] : '';
            var stateClass = day[3] === 'disc' || day[3] === 'surch' ? '' : ' ' + day[3];
            var isFree = day[3] !== 'occ' && day[3] !== 'vstrb-checkin';
            return '<div class="vstrb-cal-day' + stateClass + (isFree ? ' free' : '') + '"' + (day[2] ? ' data-price="' + escapeHtml(day[2]) + '"' : '') + '>' +
                '<div class="top-row"><span class="d">' + day[0] + '</span><span class="tag">' + escapeHtml(day[1]) + '</span></div>' +
                (day[2] ? '<span class="price' + priceClass + '">' + day[2] + '</span>' : '') +
                '</div>';
        }).join('');

        var doc = frame.contentDocument;
        doc.open();
        doc.write('<!doctype html><html><head><meta charset="utf-8">' +
            '<meta name="viewport" content="width=device-width,initial-scale=1">' +
            '<link rel="stylesheet" href="' + frame.dataset.themeCss + '">' +
            '<link rel="stylesheet" href="' + frame.dataset.frontendCss + '">' +
            '<link id="vstrb-preview-custom-css" rel="stylesheet" href="">' +
            '<style>body{margin:0;padding:24px;background:#f6f7f7;font-family:Arial,sans-serif}' +
            '.vstrb-preview-shell{margin:0 auto}.vstrb-booking{box-sizing:border-box}' +
            '.vstrb-cal-h{display:block}.vstrb-preview-shell>.vstrb-frm-h{order:-1}' +
            '.vstrb-preview-service{padding:10px 12px;border:1px solid #d1d5db;border-radius:8px}' +
            '.vstrb-preview-service label{display:flex;align-items:center;gap:8px;width:100%}' +
            '.vstrb-preview-service span{margin-left:auto}.vstrb-section-pricing .vstrb-row{justify-content:space-between}' +
            '.vstrb-preview-shell .vstrb-section-submit .vstrb-btn-primary{width:100%}' +
            '.vstrb-preview-shell .vstrb-section-contact textarea{min-height:72px}' +
            '@media(max-width:440px){body{padding:14px}}@media(max-width:360px){body{padding:8px}}</style>' +
            '<style id="vstrb-preview-live-css"></style></head><body>' +
            '<div id="vstrb-preview-shell" class="vstrb vstrb-preview-shell vstrb-booking vstrb-booking-layout-stacked">' +
            '<h3 class="vstrb-frm-h" style="display:none"></h3>' +
            '<div class="vstrb-form-section vstrb-section-calendar"><div class="vstrb-selection-row">' +
            '<label class="vstrb-label-block vstrb-cal-h">' + label('Calendar') + '</label>' +
            '<div class="vstrb vstrb-calendar">' +
            '<div class="vstrb-cal-head"><button class="vstrb-btn" type="button">&lsaquo;</button>' +
            '<div class="vstrb-cal-title">June 2026</div><button class="vstrb-btn" type="button">&rsaquo;</button></div>' +
            '<div class="vstrb-cal-grid"><div class="vstrb-cal-wd">Mo</div><div class="vstrb-cal-wd">Tu</div>' +
            '<div class="vstrb-cal-wd">We</div><div class="vstrb-cal-wd">Th</div><div class="vstrb-cal-wd">Fr</div>' +
            '<div class="vstrb-cal-wd">Sa</div><div class="vstrb-cal-wd">Su</div>' + dayHtml + '</div>' +
            '<div class="vstrb-cal-legend"><span class="vstrb-pill vstrb-pill-free">' + escapeHtml(labels.labelAvailable) + '</span>' +
            '<span class="vstrb-pill vstrb-pill-occ">' + escapeHtml(labels.labelOccupied) + '</span>' +
            '<span class="vstrb-pill vstrb-pill-sel">' + escapeHtml(labels.labelSelected) + '</span>' +
            '<span class="vstrb-price-mode-label">' + escapeHtml(labels.labelPrice) + '</span></div>' +
            '<div class="vstrb-cal-selected"><span class="vstrb-selected-range"></span>' +
            '<div class="vstrb-cal-date-inputs"><label><span>' + label('CheckIn') + '</span><input type="date" value="2026-06-03"></label>' +
            '<label><span>' + label('CheckOut') + '</span><input type="date" value="2026-06-05"></label>' +
            '<button type="button" class="vstrb-clear-dates" title="' + label('ClearDates') + '" aria-label="' + label('ClearDates') + '"><span class="vstrb-clear-icon" aria-hidden="true"></span></button></div>' +
            '<div class="vstrb-minimum-stay" role="status">' + label('MinimumStay') + '</div></div></div></div></div>' +
            '<div class="vstrb-form-section vstrb-section-guests">' +
            '<div class="vstrb-row vstrb-row-half vstrb-preview-guests-pair">' +
            '<div class="vstrb-field"><label>' + label('Adults') + '</label><input type="number" min="1" value="2"></div>' +
            '<div class="vstrb-field vstrb-preview-child-field"><label>' + label('Children') + '</label><input type="number" min="0" value="0"></div></div>' +
            '<div class="vstrb-row vstrb-preview-guests-single"><label>' + label('Guests') + '</label><input type="number" min="1" value="2"></div></div>' +
            '<div class="vstrb-form-section vstrb-section-services"><div class="vstrb-row"><label class="vstrb-label-block">' + label('Services') + '</label></div>' +
            '<div class="vstrb-row vstrb-preview-service"><label><input type="checkbox">' + label('Breakfast') + '<span>+ 10 EUR</span></label></div></div>' +
            '<div class="vstrb-form-section vstrb-section-pricing"><div class="vstrb-row vstrb-quote">' +
            '<span class="vstrb-total-label">' + label('Total') + ':</span><span class="vstrb-total">250 EUR</span></div>' +
            '<div class="vstrb-quote-message vstrb-notice vstrb-notice-warning">Minimum stay is 2 nights.</div>' +
            '<div class="vstrb-price-breakdown"><div class="vstrb-price-line"><span>' + label('FinalTotal') + '</span><span class="vstrb-price-final">250 EUR</span></div></div></div>' +
            '<div class="vstrb-form-section vstrb-section-contact">' +
            '<div class="vstrb-row vstrb-row-half vstrb-contact-field-name"><div class="vstrb-field vstrb-contact-field-first-name"><label>' + label('FirstName') + ' *</label><input type="text"></div>' +
            '<div class="vstrb-field vstrb-contact-field-last-name"><label>' + label('LastName') + ' *</label><input type="text"></div></div>' +
            '<div class="vstrb-row vstrb-contact-field-gender" style="display:none"><label>' + label('Gender') + '</label><select><option>' + label('Male') + '</option></select></div>' +
            '<div class="vstrb-row vstrb-contact-field-country" style="display:none"><label>' + label('Country') + '</label><select><option>' + label('SelectCountry') + '</option></select></div>' +
            '<div class="vstrb-row vstrb-contact-field-email"><label>' + label('Email') + ' *</label><input type="email"></div>' +
            '<div class="vstrb-row vstrb-contact-field-phone"><label>' + label('Phone') + ' *</label><input type="tel"></div>' +
            '<div class="vstrb-row vstrb-contact-field-note"><label>' + label('Note') + '</label><textarea></textarea></div></div>' +
            '<div class="vstrb-form-section vstrb-section-submit"><div class="vstrb-row"><button type="button" class="vstrb-btn vstrb-btn-primary">' +
            escapeHtml(labels.labelButton) + '</button></div></div></div>' +
            '<div id="vstrb-preview-search" class="vstrb vstrb-preview-shell vstrb-search" style="display:none">' +
            '<form class="vstrb-search-form" onsubmit="return false">' +
            '<div class="vstrb-row vstrb-search-row"><div class="vstrb-field vstrb-search-field-date"><label>' + escapeHtml(labels.labelCheckIn) + '</label><input type="date" value="2026-06-12"></div>' +
            '<div class="vstrb-field vstrb-search-field-date"><label>' + escapeHtml(labels.labelCheckOut) + '</label><input type="date" value="2026-06-15"></div>' +
            '<div class="vstrb-field vstrb-search-field-small"><label>' + label('Guests') + '</label><input type="number" value="2"></div>' +
            '<div class="vstrb-field vstrb-search-field-submit"><label aria-hidden="true">&nbsp;</label><button type="button" class="vstrb-btn vstrb-btn-primary">' + escapeHtml(labels.labelSearch) + '</button></div></div></form>' +
            '<div class="vstrb-search-results"></div></div>' +
            '</body></html>');
        doc.close();

        // Use the same calendar markup in both previews; the standalone calendar has no date inputs.
        var standalone = doc.createElement('div');
        standalone.id = 'vstrb-preview-calendar';
        standalone.className = 'vstrb vstrb-preview-shell';
        standalone.style.display = 'none';
        var standaloneCalendar = doc.querySelector('#vstrb-preview-shell .vstrb-calendar').cloneNode(true);
        standaloneCalendar.querySelector('.vstrb-cal-selected').appendChild(standaloneCalendar.querySelector('.vstrb-clear-dates'));
        standaloneCalendar.querySelector('.vstrb-cal-date-inputs').remove();
        standalone.appendChild(standaloneCalendar);
        doc.body.appendChild(standalone);

        function field(name) {
            return form.elements.namedItem(name);
        }

        var defaultBookingMonths = document.getElementById('vstrb_default_form_months');
        var defaultBookingGrid = document.getElementById('vstrb_default_form_grid');
        function syncDefaultBookingGrid() {
            if (!defaultBookingMonths || !defaultBookingGrid) return;
            var months = parseInt(defaultBookingMonths.value, 10);
            if (!Number.isFinite(months) || months < 1) months = 1;
            Array.prototype.forEach.call(defaultBookingGrid.options, function (option) {
                option.disabled = parseInt(option.value, 10) > months;
            });
            if (parseInt(defaultBookingGrid.value, 10) > months) defaultBookingGrid.value = String(months);
        }
        if (defaultBookingMonths && defaultBookingGrid) {
            defaultBookingMonths.addEventListener('change', syncDefaultBookingGrid);
            syncDefaultBookingGrid();
        }

        function value(name, fallback) {
            var el = field(name);
            return el && el.value !== '' ? el.value : fallback;
        }

        var designPalettes = {
            classic: {font: 'Arial, Helvetica, sans-serif', form: '#ffffff', calendar: '#f0f0f0', free: '#ffffff', text: '#333333', active: '#007cba', occupied: '#ffdddd', occupiedText: '#7f1d1d', selectedText: '#ffffff', button: '#007cba', border: '#d1d5db', radius: 6, width: 480, size: 14, muted: '#666666', heading: '#333333', badge: '#111111'},
            modern: {font: 'Inter, ui-sans-serif, system-ui, sans-serif', form: '#ffffff', calendar: '#f8fffe', free: '#f0fdfa', text: '#134e4a', active: '#0f766e', occupied: '#fee2e2', occupiedText: '#7f1d1d', selectedText: '#ffffff', button: '#0f766e', border: '#99f6e4', radius: 10, width: 560, size: 14, muted: '#4b5563', heading: '#134e4a', badge: '#0f766e'},
            dark: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#0f172a', calendar: '#111c30', free: '#1e293b', text: '#e2e8f0', active: '#0284c7', occupied: '#334155', occupiedText: '#cbd5e1', selectedText: '#ffffff', button: '#0284c7', border: '#475569', radius: 8, width: 520, size: 14, muted: '#cbd5e1', heading: '#e2e8f0', badge: '#0284c7'},
            compact: {font: 'Arial, Helvetica, sans-serif', form: '#ffffff', calendar: '#f8fafc', free: '#ffffff', text: '#334155', active: '#475569', occupied: '#e2e8f0', occupiedText: '#334155', selectedText: '#ffffff', button: '#475569', border: '#cbd5e1', radius: 4, width: 420, size: 13, muted: '#64748b', heading: '#334155', badge: '#475569'},
            old_fashion: {font: "Georgia, 'Times New Roman', serif", form: '#f8f1e3', calendar: '#fffdf5', free: '#fffdf5', text: '#493a2b', active: '#8b5e34', occupied: '#eadfca', occupiedText: '#594b39', selectedText: '#ffffff', button: '#8b5e34', border: '#d6c5a5', radius: 3, width: 520, size: 15, muted: '#705d48', heading: '#493a2b', badge: '#8b5e34'},
            forest: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#f7faf5', free: '#f0f7ef', text: '#263b2d', active: '#15803d', occupied: '#e7ece3', occupiedText: '#3f5140', selectedText: '#ffffff', button: '#166534', border: '#bbd5bd', radius: 10, width: 540, size: 14, muted: '#526653', heading: '#263b2d', badge: '#166534'},
            coastal: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#f8fcff', free: '#f0f9ff', text: '#0c4a6e', active: '#0284c7', occupied: '#fef3c7', occupiedText: '#713f12', selectedText: '#ffffff', button: '#0369a1', border: '#bae6fd', radius: 14, width: 560, size: 14, muted: '#486779', heading: '#0c4a6e', badge: '#0369a1'},
            rose: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#fffafd', free: '#fff7fb', text: '#831843', active: '#be185d', occupied: '#fce7f3', occupiedText: '#831843', selectedText: '#ffffff', button: '#be185d', border: '#fbcfe8', radius: 12, width: 520, size: 14, muted: '#8b536b', heading: '#831843', badge: '#be185d'},
            lavender: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#fcfbff', free: '#faf8ff', text: '#4c1d95', active: '#7c3aed', occupied: '#ede9fe', occupiedText: '#4c1d95', selectedText: '#ffffff', button: '#7c3aed', border: '#ddd6fe', radius: 12, width: 520, size: 14, muted: '#6d5a8e', heading: '#4c1d95', badge: '#7c3aed'},
            sunset: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#fffaf2', free: '#fffaf2', text: '#7c2d12', active: '#ea580c', occupied: '#ffedd5', occupiedText: '#7c2d12', selectedText: '#ffffff', button: '#c2410c', border: '#fed7aa', radius: 8, width: 520, size: 14, muted: '#875b45', heading: '#7c2d12', badge: '#c2410c'},
            monochrome: {font: 'Arial, Helvetica, sans-serif', form: '#ffffff', calendar: '#fafafa', free: '#ffffff', text: '#27272a', active: '#27272a', occupied: '#e4e4e7', occupiedText: '#27272a', selectedText: '#ffffff', button: '#27272a', border: '#d4d4d8', radius: 2, width: 500, size: 14, muted: '#52525b', heading: '#27272a', badge: '#27272a'},
            high_contrast: {font: 'Arial, Helvetica, sans-serif', form: '#ffffff', calendar: '#ffffff', free: '#ffffff', text: '#000000', active: '#000000', occupied: '#e5e7eb', occupiedText: '#000000', selectedText: '#ffffff', button: '#000000', border: '#000000', radius: 0, width: 500, size: 16, muted: '#000000', heading: '#000000', badge: '#000000'},
            alpine: {font: 'system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif', form: '#ffffff', calendar: '#f8fafc', free: '#f0f9ff', text: '#334155', active: '#0369a1', occupied: '#e2e8f0', occupiedText: '#334155', selectedText: '#ffffff', button: '#0369a1', border: '#cbd5e1', radius: 7, width: 540, size: 14, muted: '#64748b', heading: '#334155', badge: '#0369a1'},
            terracotta: {font: 'Georgia, Cambria, serif', form: '#fffaf6', calendar: '#fffaf6', free: '#fff8f3', text: '#6b2d1a', active: '#c2410c', occupied: '#f3e2d8', occupiedText: '#6b2d1a', selectedText: '#ffffff', button: '#9a3412', border: '#e7c6b5', radius: 5, width: 520, size: 14, muted: '#79594b', heading: '#6b2d1a', badge: '#9a3412'}
        };

        function applyDesignPreset(design) {
            var palette = designPalettes[design] || designPalettes.classic;
            var values = {
                font_family: palette.font,
                cal_bg: palette.calendar,
                cal_free: palette.free,
                cal_text: palette.text,
                cal_active: palette.active,
                cal_occupied: palette.occupied,
                form_bg: palette.form,
                max_width: palette.width,
                max_width_unit: 'px',
                font_size: palette.size,
                svc_label: labels.labelOptionalServices || '',
                meta_style: 'list',
                meta_sep: '|',
                cal_h_text: labels.labelCalendar || '',
                cal_h_size: palette.size + 8,
                cal_h_color: palette.heading,
                cal_h_weight: 'bold',
                cal_h_align: 'left',
                frm_h_text: '',
                frm_h_size: palette.size + 8,
                frm_h_color: palette.heading,
                frm_h_weight: 'bold',
                frm_h_align: 'left',
                cal_occ_text: palette.occupiedText,
                cal_sel_text: palette.selectedText,
                cal_outline: palette.text,
                cal_outline_size: 0,
                bs_color: '#000000',
                bs_blur: 2,
                bs_spread: 0,
                bs_x: 0,
                bs_y: 1,
                cal_date_size: palette.size,
                cal_date_color: palette.text,
                cal_date_weight: 'bold',
                cal_lbl_size: 12,
                cal_lbl_color: palette.muted,
                cal_lbl_weight: 'bold',
                btn_text: labels.labelButton || '',
                btn_bg: palette.button,
                btn_color: '#ffffff',
                btn_size: 16,
                btn_radius: palette.radius,
                btn_font: palette.font,
                btn_weight: 'bold',
                cal_price_bg: palette.badge,
                cal_price_color: '#ffffff',
                cal_price_size: 9,
                cal_disc_color: '#16a34a',
                cal_surch_color: '#dc2626',
                cal_price_lbl_color: palette.muted,
                cal_price_lbl_size: 11,
                cal_price_lbl_weight: 'bold',
                cal_price_lbl_italic: 'italic'
            };
            Object.keys(values).forEach(function (name) {
                var control = field('vis_' + name);
                if (control && control.type !== 'checkbox') control.value = String(values[name]);
            });
            queueUpdate();
        }

        function enabled(name) {
            var el = field('vis_' + name + '_en');
            return !!(el && el.checked);
        }

        function bookingDefaultEnabled(name) {
            var el = form.querySelector('input[type="checkbox"][name="vstrb_booking_defaults[' + name + ']"]');
            return !!(el && el.checked);
        }

        function cssColor(name, fallback) {
            var color = value('vis_' + name, fallback);
            return /^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(color) ? color : fallback;
        }

        function cssNumber(name, fallback) {
            var number = parseInt(value('vis_' + name, fallback), 10);
            return Number.isFinite(number) ? number : fallback;
        }

        function updateSearchSample(design) {
            var shell = doc.getElementById('vstrb-preview-search');
            var layout = value('vstrb_search_card_layout', 'side');
            var descriptionMode = value('vstrb_search_card_description', 'short');
            var showAmenities = !!(field('vstrb_search_card_amenities') && field('vstrb_search_card_amenities').checked);
            var limit = Math.max(0, parseInt(value('vstrb_search_card_amenities_limit', '6'), 10) || 0);
            var showLink = !!(field('vstrb_search_card_link') && field('vstrb_search_card_link').checked);
            shell.className = 'vstrb vstrb-preview-shell vstrb-search vstrb-search-layout-' + layout.replace(/[^a-z-]/g, '') + ' vstrb-design-' + design;

            var amenityNames = String(labels.labelAmenities || '').split('|').concat(['TV', 'Dishwasher', 'Washing machine']);
            var sample = function (title, price, tint) {
                var description = escapeHtml(labels.labelSampleDescription);
                var shown = limit > 0 ? amenityNames.slice(0, limit) : amenityNames;
                var amenityHtml = shown.map(function (name) { return '<li>' + escapeHtml(name) + '</li>'; }).join('') +
                    (shown.length < amenityNames.length ? '<li class="vstrb-search-card-amenities-more">+' + (amenityNames.length - shown.length) + ' ' + escapeHtml(labels.labelMore) + '</li>' : '');
                return '<article class="vstrb-search-card"><div class="vstrb-search-card-media">' +
                    '<div class="vstrb-search-card-image" style="background:linear-gradient(135deg,' + tint + ')"></div>' +
                    '<button type="button" class="vstrb-search-card-nav vstrb-search-card-prev">\u2039</button><button type="button" class="vstrb-search-card-nav vstrb-search-card-next">\u203a</button></div>' +
                    '<div class="vstrb-search-card-body"><h3 class="vstrb-search-card-title"><a href="#" onclick="return false">' + title + '</a></h3>' +
                    (descriptionMode === 'full' ? '<div class="vstrb-search-card-description"><p>' + description + '</p><p>' + description + '</p></div>' : '') +
                    (descriptionMode === 'short' ? '<p class="vstrb-search-card-excerpt">' + description + '</p>' : '') +
                    (showAmenities ? '<ul class="vstrb-search-card-amenities">' + amenityHtml + '</ul>' : '') +
                    (showLink ? '<a class="vstrb-search-card-link" href="#" onclick="return false">' + escapeHtml(labels.labelViewDetails) + '</a>' : '') +
                    '<p class="vstrb-search-card-meta">' + escapeHtml(labels.labelGuests) + ': 4 \u00b7 3 ' + escapeHtml(labels.labelNights) + '</p>' +
                    '<div class="vstrb-search-card-footer"><div class="vstrb-search-card-price"><small>' + escapeHtml(labels.labelPerStay) + '</small><strong>' + price + '</strong></div>' +
                    '<button type="button" class="vstrb-btn vstrb-btn-primary vstrb-search-select">' + escapeHtml(labels.labelSelect) + '</button></div></div></article>';
            };
            doc.querySelector('#vstrb-preview-search .vstrb-search-results').innerHTML =
                sample('Blue House', '360 EUR', '#7dd3fc,#2563eb') + sample('Green Cottage', '420 EUR', '#86efac,#15803d');
        }

        var previewMode = 'booking';
        function setPreviewMode(mode) {
            previewMode = ['search', 'calendar'].indexOf(mode) !== -1 ? mode : 'booking';
            doc.getElementById('vstrb-preview-shell').style.display = previewMode === 'booking' ? '' : 'none';
            doc.getElementById('vstrb-preview-search').style.display = previewMode === 'search' ? '' : 'none';
            doc.getElementById('vstrb-preview-calendar').style.display = previewMode === 'calendar' ? '' : 'none';
            document.querySelectorAll('[data-vstrb-preview-mode]').forEach(function (item) {
                item.classList.toggle('is-active', item.dataset.vstrbPreviewMode === previewMode);
            });
        }

        function updatePreview() {
            var css = [];
            var liveStyle = doc.getElementById('vstrb-preview-live-css');
            var previewShell = doc.querySelector('.vstrb-preview-shell');
            var heading = doc.querySelector('.vstrb-cal-h');
            var formHeading = doc.querySelector('.vstrb-frm-h');
            var button = doc.querySelector('.vstrb-btn-primary');
            var customCss = doc.getElementById('vstrb-preview-custom-css');
            var checkedMode = form.querySelector('[name="vstrb_styling_mode"]:checked');
            var customUrl = value('vstrb_custom_css_url', '');
			var selectedDesign = value('vstrb_default_form_design', 'classic');
			var availableDesigns = ['classic', 'modern', 'dark', 'compact', 'old_fashion', 'forest', 'coastal', 'rose', 'lavender', 'sunset', 'monochrome', 'high_contrast', 'alpine', 'terracotta'];
			if (availableDesigns.indexOf(selectedDesign) === -1) selectedDesign = 'classic';
            var selectedLayout = value('vstrb_default_form_layout', 'stacked');
            if (['stacked', 'two-column', 'compact'].indexOf(selectedLayout) === -1) selectedLayout = 'stacked';
			previewShell.className = 'vstrb vstrb-preview-shell vstrb-booking vstrb-design-' + selectedDesign + ' vstrb-booking-layout-' + selectedLayout;
            standalone.className = 'vstrb vstrb-preview-shell vstrb-design-' + selectedDesign;
            ['clear_dates', 'minimum_notice'].forEach(function (key) {
                var option = field('vstrb_calendar_' + key);
                var selector = key === 'clear_dates' ? '.vstrb-clear-dates' : '.vstrb-minimum-stay';
                doc.querySelectorAll(selector).forEach(function (element) {
                    element.style.display = option && option.checked ? '' : 'none';
                });
            });
            var clearOption = field('vstrb_calendar_clear_dates');
            doc.querySelector('#vstrb-preview-shell .vstrb-cal-date-inputs').classList.toggle('vstrb-has-clear', !!(clearOption && clearOption.checked));
            var legendOption = field('vstrb_calendar_standalone_legend');
            standalone.querySelector('.vstrb-cal-legend').style.display = legendOption && legendOption.checked ? '' : 'none';

            var allowedSections = ['calendar', 'guests', 'services', 'pricing', 'contact', 'consents', 'payment', 'security', 'submit'];
            var sectionOrder = value('vstrb_default_form_order', allowedSections.join(','))
                .split(',').map(function (item) { return item.trim(); })
                .filter(function (item, index, items) { return allowedSections.indexOf(item) !== -1 && items.indexOf(item) === index; });
            allowedSections.forEach(function (item) { if (sectionOrder.indexOf(item) === -1) sectionOrder.push(item); });
            sectionOrder.forEach(function (item, index) { previewShell.style.setProperty('--vstrb-order-' + item, index + 1); });

            var allowedContactFields = ['first_name', 'last_name', 'gender', 'country', 'email', 'phone', 'custom_fields', 'note'];
            var contactFieldOrder = value('vstrb_default_field_order', allowedContactFields.join(','))
                .split(',').map(function (item) { return item.trim(); })
                .filter(function (item, index, items) { return allowedContactFields.indexOf(item) !== -1 && items.indexOf(item) === index; });
            allowedContactFields.forEach(function (item) { if (contactFieldOrder.indexOf(item) === -1) contactFieldOrder.push(item); });
            contactFieldOrder.forEach(function (item, index) { previewShell.style.setProperty('--vstrb-field-order-' + item, index); });

            updateSearchSample(selectedDesign);

            var showChildren = bookingDefaultEnabled('show_children');
            doc.querySelector('.vstrb-preview-guests-pair').style.display = showChildren ? '' : 'none';
            doc.querySelector('.vstrb-preview-guests-single').style.display = showChildren ? 'none' : '';
            doc.querySelector('.vstrb-contact-field-gender').style.display = bookingDefaultEnabled('show_gender') ? '' : 'none';
            doc.querySelector('.vstrb-contact-field-country').style.display = bookingDefaultEnabled('show_country') ? '' : 'none';

            if (checkedMode && checkedMode.value === 'css' && /^https?:\/\//i.test(customUrl)) {
                customCss.href = customUrl;
            } else {
                customCss.removeAttribute('href');
            }

            if (enabled('font_family')) css.push('.vstrb{font-family:' + value('vis_font_family', 'inherit') + '!important}');
            if (enabled('max_width')) css.push('.vstrb-preview-shell{max-width:' + cssNumber('max_width', 400) + value('vis_max_width_unit', 'px') + '!important}');
            if (enabled('font_size')) css.push('.vstrb{font-size:' + cssNumber('font_size', 14) + 'px!important}');
            if (enabled('form_bg')) {
                css.push('.vstrb-booking{background-color:' + cssColor('form_bg', '#ffffff') + '!important;border-radius:8px;padding:15px}');
                css.push('.vstrb-search-form{background-color:' + cssColor('form_bg', '#ffffff') + '!important;border-radius:8px;padding:15px}');
            }
            var errorNoticeCss = [];
            if (enabled('err_bg')) errorNoticeCss.push('background-color:' + cssColor('err_bg', '#fef2f2') + '!important');
            if (enabled('err_color')) errorNoticeCss.push('color:' + cssColor('err_color', '#991b1b') + '!important');
            if (enabled('err_border')) errorNoticeCss.push('border-color:' + cssColor('err_border', '#fca5a5') + '!important');
            if (enabled('err_radius')) errorNoticeCss.push('border-radius:' + Math.max(0, Math.min(40, cssNumber('err_radius', 10))) + 'px!important');
            if (errorNoticeCss.length) css.push('.vstrb-notice-error,.vstrb-notice-warning{' + errorNoticeCss.join(';') + '}');

            [
                ['.vstrb-search-card', [['srch_card_bg', 'color', 'background-color'], ['srch_card_border', 'color', 'border-color'], ['srch_card_radius', 'px', 'border-radius']]],
                ['.vstrb-search-card-title,.vstrb-search-card-title a', [['srch_title_color', 'color', 'color'], ['srch_title_size', 'px', 'font-size']]],
                ['.vstrb-search-card-price strong', [['srch_price_color', 'color', 'color'], ['srch_price_size', 'px', 'font-size']]],
                ['.vstrb-search-card-nav', [['srch_nav_bg', 'color', 'background-color'], ['srch_nav_color', 'color', 'color']]]
            ].forEach(function (group) {
                var declarations = group[1].filter(function (prop) { return enabled(prop[0]); }).map(function (prop) {
                    return prop[2] + ':' + (prop[1] === 'color' ? cssColor(prop[0], '#000000') : Math.max(0, cssNumber(prop[0], 0)) + 'px') + '!important';
                });
                if (declarations.length) css.push(group[0] + '{' + declarations.join(';') + '}');
            });
            if (enabled('cal_bg')) css.push('.vstrb-calendar,.vstrb-cal-grid{background-color:' + cssColor('cal_bg', '#f0f0f0') + '!important}');
            if (enabled('cal_free')) css.push('.vstrb-calendar{--vstrb-current-free:' + cssColor('cal_free', '#ffffff') + '}');
            if (enabled('cal_text')) css.push('.vstrb-calendar{color:' + cssColor('cal_text', '#333333') + '!important}');

            var active = cssColor('cal_active', '#007cba');
            var occupied = cssColor('cal_occupied', '#ffdddd');
            var selectedText = cssColor('cal_sel_text', '#ffffff');
            var occupiedText = cssColor('cal_occ_text', '#ffffff');
            if (enabled('cal_active')) {
                css.push('.vstrb-pill-sel,.vstrb-cal-day.sel,.vstrb-cal-day.inrange{background-color:' + active + '!important}');
                css.push('.vstrb-cal-day.sel,.vstrb-cal-day.sel .d,.vstrb-cal-day.inrange,.vstrb-cal-day.inrange .d{color:' + selectedText + '!important}');
            }
            if (enabled('cal_occupied')) {
                css.push('.vstrb-calendar{--vstrb-current-occupied:' + occupied + '}');
                css.push('.vstrb-pill-occ,.vstrb-cal-day.occ{background-color:' + occupied + '!important}');
                css.push('.vstrb-cal-day.occ,.vstrb-cal-day.occ .d,.vstrb-cal-day.occ .tag{color:' + occupiedText + '!important}');
                var free = cssColor('cal_free', '#ffffff');
                css.push('.vstrb-cal-day.vstrb-checkin{background:linear-gradient(135deg,' + free + ' 50%,' + occupied + ' 50%)!important}');
                css.push('.vstrb-cal-day.vstrb-checkout{background:linear-gradient(135deg,' + occupied + ' 50%,' + free + ' 50%)!important}');
            }

            var shadows = [];
            if (enabled('cal_outline')) {
                var outlineSize = cssNumber('cal_outline_size', 1);
                var outlineColor = cssColor('cal_outline', '#000000');
                shadows.push('-' + outlineSize + 'px -' + outlineSize + 'px 0 ' + outlineColor);
                shadows.push(outlineSize + 'px -' + outlineSize + 'px 0 ' + outlineColor);
                shadows.push('-' + outlineSize + 'px ' + outlineSize + 'px 0 ' + outlineColor);
                shadows.push(outlineSize + 'px ' + outlineSize + 'px 0 ' + outlineColor);
            }
            if (enabled('bs_color')) {
                shadows.push(cssNumber('bs_x', 0) + 'px ' + cssNumber('bs_y', 4) + 'px ' +
                    cssNumber('bs_blur', 10) + 'px ' + cssColor('bs_color', '#000000'));
            }
            if (shadows.length) css.push('.vstrb-cal-day{text-shadow:' + shadows.join(',') + '!important}');

            var dateCss = [];
            if (enabled('cal_date_size')) dateCss.push('font-size:' + cssNumber('cal_date_size', 14) + 'px!important');
            if (enabled('cal_date_color')) dateCss.push('color:' + cssColor('cal_date_color', '#333333') + '!important');
            if (enabled('cal_date_weight')) dateCss.push('font-weight:bold!important');
            if (dateCss.length) css.push('.vstrb-cal-day .d{' + dateCss.join(';') + '}');

            var labelCss = [];
            if (enabled('cal_lbl_size')) labelCss.push('font-size:' + cssNumber('cal_lbl_size', 12) + 'px!important');
            if (enabled('cal_lbl_color')) labelCss.push('color:' + cssColor('cal_lbl_color', '#666666') + '!important');
            if (enabled('cal_lbl_weight')) labelCss.push('font-weight:bold!important');
            if (labelCss.length) css.push('.vstrb-cal-day .tag,.vstrb-cal-legend .vstrb-pill{' + labelCss.join(';') + '}');

            heading.textContent = value('vis_cal_h_text', labels.labelCalendar);
            heading.style.display = enabled('cal_h_text') ? '' : 'none';
            var headingCss = [];
            if (enabled('cal_h_size')) headingCss.push('font-size:' + cssNumber('cal_h_size', 24) + 'px!important');
            if (enabled('cal_h_color')) headingCss.push('color:' + cssColor('cal_h_color', '#333333') + '!important');
            if (enabled('cal_h_weight')) headingCss.push('font-weight:bold!important');
            if (enabled('cal_h_align')) headingCss.push('text-align:' + value('vis_cal_h_align', 'left') + '!important');
            if (headingCss.length) css.push('.vstrb-cal-h{' + headingCss.join(';') + ';margin-bottom:15px}');

            formHeading.textContent = value('vis_frm_h_text', '');
            formHeading.style.display = enabled('frm_h_text') && formHeading.textContent !== '' ? '' : 'none';
            var formHeadingCss = [];
            if (enabled('frm_h_size')) formHeadingCss.push('font-size:' + cssNumber('frm_h_size', 24) + 'px!important');
            if (enabled('frm_h_color')) formHeadingCss.push('color:' + cssColor('frm_h_color', '#333333') + '!important');
            if (enabled('frm_h_weight')) formHeadingCss.push('font-weight:bold!important');
            if (enabled('frm_h_align')) formHeadingCss.push('text-align:' + value('vis_frm_h_align', 'left') + '!important');
            if (formHeadingCss.length) css.push('.vstrb-frm-h{' + formHeadingCss.join(';') + ';margin:0 0 15px}');

            button.textContent = enabled('btn_text') ? value('vis_btn_text', labels.labelButton) : labels.labelButton;
            var buttonCss = [];
            if (enabled('btn_bg')) buttonCss.push('background-color:' + cssColor('btn_bg', '#007cba') + '!important;border-color:' + cssColor('btn_bg', '#007cba') + '!important');
            if (enabled('btn_color')) buttonCss.push('color:' + cssColor('btn_color', '#ffffff') + '!important');
            if (enabled('btn_size')) buttonCss.push('font-size:' + cssNumber('btn_size', 16) + 'px!important');
            if (enabled('btn_radius')) buttonCss.push('border-radius:' + cssNumber('btn_radius', 4) + 'px!important');
            if (enabled('btn_font')) buttonCss.push('font-family:' + value('vis_btn_font', 'inherit') + '!important');
            if (enabled('btn_weight')) buttonCss.push('font-weight:bold!important');
            if (buttonCss.length) css.push('.vstrb-btn-primary{' + buttonCss.join(';') + '}');

            if (enabled('cal_price_bg')) css.push('.price:not(.disc):not(.surch){background:' + cssColor('cal_price_bg', '#111111') + '!important}');
            if (enabled('cal_price_color')) css.push('.price:not(.disc):not(.surch){color:' + cssColor('cal_price_color', '#ffffff') + '!important}');
            if (enabled('cal_price_size')) css.push('.price:not(.disc):not(.surch){font-size:' + cssNumber('cal_price_size', 8) + 'px!important}');
            if (enabled('cal_disc_color')) css.push('.price.disc{background:' + cssColor('cal_disc_color', '#16a34a') + '!important}');
            if (enabled('cal_surch_color')) css.push('.price.surch{background:' + cssColor('cal_surch_color', '#dc2626') + '!important}');
            if (enabled('cal_price_lbl_color')) css.push('.vstrb-price-mode-label{color:' + cssColor('cal_price_lbl_color', '#555555') + '!important}');
            if (enabled('cal_price_lbl_size')) css.push('.vstrb-price-mode-label{font-size:' + cssNumber('cal_price_lbl_size', 11) + 'px!important}');
            if (enabled('cal_price_lbl_weight')) css.push('.vstrb-price-mode-label{font-weight:bold!important}');
            if (enabled('cal_price_lbl_italic')) css.push('.vstrb-price-mode-label{font-style:italic!important}');

            liveStyle.textContent = css.map(function (rule) {
                var brace = rule.indexOf('{');
                var selectors = [];
                rule.slice(0, brace).split(',').forEach(function (selector) {
                    selector = selector.trim();
                    ['#vstrb-preview-shell', '#vstrb-preview-search', '#vstrb-preview-calendar'].forEach(function (root) {
                        if (selector === '.vstrb' || selector === '.vstrb-preview-shell') selectors.push(root);
                        else if (selector === '.vstrb-booking') { if (root === '#vstrb-preview-shell') selectors.push(root); }
                        else selectors.push(root + ' ' + selector);
                    });
                });
                return selectors.join(',') + rule.slice(brace);
            }).join('\n') + '\n' + value('vstrb_extra_css', '');
        }

        var timer;
        function queueUpdate() {
            window.clearTimeout(timer);
            timer = window.setTimeout(updatePreview, 40);
        }

        function handleStyleInput(event) {
            var input = event.target;
            var match = input && typeof input.name === 'string' ? input.name.match(/^vis_(.+)$/) : null;
            if (match && !/_en$/.test(match[1])) {
                var fieldName = match[1] === 'max_width_unit' ? 'max_width' : match[1];
                var enableInput = form.elements.namedItem('vis_' + fieldName + '_en');
                if (enableInput && enableInput.type === 'checkbox') enableInput.checked = true;
            }
            queueUpdate();
        }
        form.addEventListener('input', handleStyleInput);
        form.addEventListener('change', handleStyleInput);
        var designSelect = field('vstrb_default_form_design');
        if (designSelect) {
            designSelect.addEventListener('change', function () {
                applyDesignPreset(designSelect.value);
            });
        }
        document.querySelectorAll('[data-vstrb-preview-width]').forEach(function (button) {
            button.addEventListener('click', function () {
                document.querySelectorAll('[data-vstrb-preview-width]').forEach(function (item) {
                    item.classList.toggle('is-active', item === button);
                });
                frame.classList.toggle('is-mobile', button.dataset.vstrbPreviewWidth === 'mobile');
            });
        });
        var previewToggle = form.querySelector('[data-vstrb-preview-toggle]');
        if (previewToggle) {
            var previewPanel = frame.closest('.vstrb-style-preview');
            function setPreviewHidden(hidden) {
                previewPanel.classList.toggle('is-hidden', hidden);
                form.classList.toggle('vstrb-preview-hidden', hidden);
                previewToggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
                var label = hidden ? previewToggle.dataset.labelShow : previewToggle.dataset.labelHide;
                previewToggle.setAttribute('aria-label', label);
                previewToggle.title = label;
                previewToggle.querySelector('.vstrb-style-preview-toggle__label').textContent = label;
                previewToggle.querySelector('.vstrb-style-preview-toggle__arrow').textContent = hidden ? '+' : '\u2212';
            }
            setPreviewHidden(window.matchMedia('(max-width: 782px)').matches);
            previewToggle.addEventListener('click', function () {
                setPreviewHidden(!previewPanel.classList.contains('is-hidden'));
            });
        }
        document.querySelectorAll('[data-vstrb-preview-mode]').forEach(function (button) {
            button.addEventListener('click', function () { setPreviewMode(button.dataset.vstrbPreviewMode); });
        });
        updatePreview();
        initStylingTabs(form, function (tab) {
            if (tab === 'search' || tab === 'visual' || tab === 'booking') setPreviewMode(tab === 'search' ? 'search' : 'booking');
        });
    }

    // Splits the long styling form into tabs; sections are delimited by the data-vstrb-tab attributes.
    function initStylingTabs(form, onChange) {
        var groups = {};
        var order = [];
        var labelsByTab = {};
        var current = null;
        Array.prototype.slice.call(form.children).forEach(function (node) {
            if (node.tagName === 'INPUT' || node.classList.contains('vstrb-style-preview') || node.classList.contains('vstrb-style-preview-toggle') || node.classList.contains('vstrb-styling-save-bar')) return;
            if (node.dataset.vstrbTab) {
                current = node.dataset.vstrbTab;
                if (!groups[current]) { groups[current] = []; order.push(current); }
                if (node.dataset.vstrbTabLabel) labelsByTab[current] = node.dataset.vstrbTabLabel;
            }
            if (current) groups[current].push(node);
        });
        if (order.length < 2) return;
        var nav = document.createElement('h2');
        nav.className = 'nav-tab-wrapper vstrb-styling-tabs';
        form.insertBefore(nav, form.firstChild.nextSibling);
        function show(tab) {
            order.forEach(function (name) {
                groups[name].forEach(function (node) { node.hidden = name !== tab; });
                nav.querySelector('[data-tab="' + name + '"]').classList.toggle('nav-tab-active', name === tab);
            });
            try { window.sessionStorage.setItem('vstrbStylingTab', tab); } catch (e) {}
            if (onChange) onChange(tab);
        }
        order.forEach(function (name) {
            var link = document.createElement('a');
            link.href = '#' + name;
            link.className = 'nav-tab';
            link.dataset.tab = name;
            link.textContent = labelsByTab[name] || name;
            link.addEventListener('click', function (event) { event.preventDefault(); show(name); });
            nav.appendChild(link);
        });
        var saved = '';
        try { saved = window.sessionStorage.getItem('vstrbStylingTab') || ''; } catch (e) {}
        show(order.indexOf(saved) !== -1 ? saved : order[0]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStylePreview);
    } else {
        initStylePreview();
    }
})();

(function () {
    'use strict';

    function initPageWizard() {
        var form = document.querySelector('.vstrb-page-wizard');
        if (!form) return;
        var steps = Array.prototype.slice.call(form.querySelectorAll('[data-vstrb-page-step]'));
        var progress = Array.prototype.slice.call(form.querySelectorAll('[data-vstrb-page-progress]'));
        var previous = form.querySelector('[data-vstrb-page-prev]');
        var next = form.querySelector('[data-vstrb-page-next]');
        var create = form.querySelector('[data-vstrb-page-create]');
        var unit = form.querySelector('[data-vstrb-page-unit]');
        var title = form.querySelector('[data-vstrb-page-title]');
        var editorOptions = Array.prototype.slice.call(form.querySelectorAll('[data-vstrb-page-editor]'));
        var aiProgress = form.querySelector('[data-vstrb-page-ai-progress]');
        var bookingMonths = form.querySelector('[name="booking_form_months"]');
        var bookingGrid = form.querySelector('[name="booking_form_grid"]');
        var current = 0;
        var suggestedTitle = '';

        function usingElementor() {
            var selected = form.querySelector('[data-vstrb-page-editor]:checked');
            return !!selected && selected.value === 'elementor';
        }

        function visibleSteps() {
            return steps.filter(function (step) {
                return !(step.hasAttribute('data-vstrb-page-ai-step') && usingElementor());
            });
        }

        function showStep(index) {
            var visible = visibleSteps();
            current = Math.max(0, Math.min(index, visible.length - 1));
            steps.forEach(function (step) { step.hidden = visible[current] !== step; });
            progress.forEach(function (item, stepIndex) {
                var isAiStep = item.hasAttribute('data-vstrb-page-ai-progress');
                var stepVisible = !isAiStep || !usingElementor();
                item.hidden = !stepVisible;
                item.classList.toggle('is-active', stepVisible && stepIndex === current);
                item.classList.toggle('is-complete', stepVisible && stepIndex < current);
            });
            previous.hidden = current === 0;
            next.hidden = current === visible.length - 1;
            create.hidden = current !== visible.length - 1;
        }

        function validateStep() {
            var invalid = visibleSteps()[current].querySelector(':invalid');
            if (!invalid) return true;
            invalid.reportValidity();
            invalid.focus();
            return false;
        }

        function suggestTitle() {
            if (!unit || !title) return;
            var option = unit.options[unit.selectedIndex];
            var value = option ? (option.dataset.title || '') : '';
            if (!title.value || title.value === suggestedTitle) title.value = value;
            suggestedTitle = value;
        }

        function syncBookingGrid() {
            if (!bookingMonths || !bookingGrid) return;
            var months = parseInt(bookingMonths.value, 10);
            if (!Number.isFinite(months) || months < 1) months = 1;
            Array.prototype.forEach.call(bookingGrid.options, function (option) {
                option.disabled = parseInt(option.value, 10) > months;
            });
            if (parseInt(bookingGrid.value, 10) > months) bookingGrid.value = String(months);
        }

        previous.addEventListener('click', function () { showStep(current - 1); });
        next.addEventListener('click', function () { if (validateStep()) showStep(current + 1); });
        if (unit) unit.addEventListener('change', suggestTitle);
        editorOptions.forEach(function (option) {
            option.addEventListener('change', function () {
                if (aiProgress) aiProgress.hidden = usingElementor();
                showStep(current);
            });
        });
        if (bookingMonths) bookingMonths.addEventListener('change', syncBookingGrid);
        form.addEventListener('submit', function (event) {
            if (validateStep()) return;
            event.preventDefault();
        });
        suggestTitle();
        syncBookingGrid();
        showStep(0);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initPageWizard);
    else initPageWizard();
})();

(function () {
    'use strict';
    function initNotificationBuilder() {
        var builder = document.getElementById('vstrb-notification-builder');
        if (!builder) return;

        function reindexNames(root, oldType, newType, oldRecipient, newRecipient) {
            root.querySelectorAll('[name]').forEach(function (field) {
                var name = field.name.replace('vstrb_notification_types[' + oldType + ']', 'vstrb_notification_types[' + newType + ']');
                if (oldRecipient !== null) name = name.replace('[recipients][' + oldRecipient + ']', '[recipients][' + newRecipient + ']');
                field.name = name;
            });
        }

		function resetRecipient(row) {
            row.querySelectorAll('input').forEach(function (field) {
                if (field.type === 'number') field.value = field.name.indexOf('escalate_after_hours') !== -1 ? '24' : '1';
				else if (field.type === 'checkbox') field.checked = false;
                else field.value = '';
            });
            row.querySelectorAll('option').forEach(function (option) { option.selected = ['unit', 'dates', 'guests'].indexOf(option.value) !== -1; });
        }

		function createBookingPage(row) {
			var email = row.querySelector('input[name$="[email]"]');
			var title = row.querySelector('input[name$="[booking_page_title]"]');
			var password = row.querySelector('input[name$="[booking_page_password]"]');
			var select = row.querySelector('select[name$="[booking_page_id]"]');
			var status = row.querySelector('[data-vstrb-create-booking-page-status]');
			if (!email || !title || !password || !select || !status) return;
			if (!email.reportValidity() || !title.reportValidity() || !password.reportValidity()) return;
			if (typeof VSTRBAdmin === 'undefined') { status.textContent = 'Unable to create the page.'; return; }
			status.textContent = 'Creating page…';
			var body = new URLSearchParams({
				action: 'vstrb_create_staff_booking_page', nonce: VSTRBAdmin.createStaffBookingPageNonce,
				email: email.value, title: title.value, password: password.value
			});
			fetch(VSTRBAdmin.ajaxUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() })
				.then(function (response) { return response.json(); })
				.then(function (response) {
					if (!response.success) throw new Error((response.data || {}).message || 'Unable to create the page.');
					var page = response.data;
					var option = document.createElement('option');
					option.value = String(page.id); option.textContent = page.title; option.dataset.editUrl = page.editUrl || ''; option.selected = true;
					select.appendChild(option); select.value = String(page.id);
					updateBookingPageEditLink(row);
					title.value = ''; password.value = '';
					status.textContent = page.message + ' ';
				})
				.catch(function (error) { status.textContent = error.message || 'Unable to create the page.'; });
		}

		function updateBookingPageEditLink(row) {
			var select = row.querySelector('select[name$="[booking_page_id]"]');
			var edit = row.querySelector('[data-vstrb-edit-booking-page]');
			if (!select || !edit) return;
			var url = (select.options[select.selectedIndex] || {}).dataset.editUrl || '';
			edit.hidden = !url;
			if (url) edit.href = url;
		}

		function updateEscalationSettings(type) {
			var rows = type.querySelectorAll('[data-vstrb-recipient]');
			var confirmation = type.querySelector('[data-vstrb-confirmation-setting]');
			if (confirmation) {
				confirmation.hidden = rows.length < 2;
				var confirmationInput = confirmation.querySelector('input');
				if (confirmationInput) confirmationInput.disabled = rows.length < 2;
			}
			rows.forEach(function (row, index) {
				var delay = row.querySelector('[data-vstrb-escalation-delay]');
				if (delay) {
					delay.hidden = index >= rows.length - 1;
					var delayInput = delay.querySelector('input');
					if (delayInput) delayInput.disabled = index >= rows.length - 1;
				}
			});
		}

		function resetType(type) {
			type.querySelector('input[name$="[label]"]').value = '';
			type.querySelector('input[type="color"]').value = '#2271b1';
			type.style.setProperty('--vstrb-task-color', '#2271b1');
			var confirmation = type.querySelector('input[type="checkbox"]');
			if (confirmation) confirmation.checked = false;
			var rows = type.querySelectorAll('[data-vstrb-recipient]');
			rows.forEach(function (row, index) { if (index > 0) row.remove(); else resetRecipient(row); });
		}

		builder.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button) return;
			if (button.matches('[data-vstrb-create-booking-page]')) {
				createBookingPage(button.closest('[data-vstrb-recipient]'));
			} else if (button.matches('[data-vstrb-move-up]')) {
				var movingUp = button.closest('[data-vstrb-recipient]');
				if (movingUp.previousElementSibling) movingUp.parentNode.insertBefore(movingUp, movingUp.previousElementSibling);
				updateEscalationSettings(button.closest('[data-vstrb-type]'));
			} else if (button.matches('[data-vstrb-move-down]')) {
				var movingDown = button.closest('[data-vstrb-recipient]');
				if (movingDown.nextElementSibling) movingDown.parentNode.insertBefore(movingDown.nextElementSibling, movingDown);
				updateEscalationSettings(button.closest('[data-vstrb-type]'));
			} else if (button.matches('[data-vstrb-remove-recipient]')) {
				var recipient = button.closest('[data-vstrb-recipient]');
				var recipients = recipient.closest('[data-vstrb-recipients]');
				if (recipients.querySelectorAll('[data-vstrb-recipient]').length === 1) resetRecipient(recipient);
				else recipient.remove();
				updateEscalationSettings(button.closest('[data-vstrb-type]'));
            } else if (button.matches('[data-vstrb-remove-type]')) {
				var currentType = button.closest('[data-vstrb-type]');
				if (builder.querySelectorAll('[data-vstrb-type]').length === 1) resetType(currentType);
				else currentType.remove();
            } else if (button.matches('[data-vstrb-add-recipient]')) {
                var type = button.closest('[data-vstrb-type]');
                var list = type.querySelector('[data-vstrb-recipients]');
                var source = list.querySelector('[data-vstrb-recipient]');
                if (!source) return;
                var row = source.cloneNode(true);
                var oldType = type.dataset.typeIndex;
                var oldRecipient = (source.querySelector('[name]') || {}).name.match(/\[recipients\]\[(\d+)\]/)[1];
                var next = parseInt(list.dataset.nextRecipient || '0', 10);
                reindexNames(row, oldType, oldType, oldRecipient, next);
                resetRecipient(row);
                list.dataset.nextRecipient = String(next + 1);
                list.appendChild(row);
				updateEscalationSettings(type);
            } else if (button.matches('[data-vstrb-add-type]')) {
                var sourceType = builder.querySelector('[data-vstrb-type]');
                if (!sourceType) return;
                var type = sourceType.cloneNode(true);
                var oldType = sourceType.dataset.typeIndex;
                var nextType = parseInt(builder.dataset.nextType || '0', 10);
                reindexNames(type, oldType, nextType, null, null);
                type.dataset.typeIndex = String(nextType);
                type.querySelectorAll('[data-vstrb-recipient]').forEach(function (row, index) {
                    if (index > 0) row.remove(); else { resetRecipient(row); reindexNames(row, nextType, nextType, 0, 0); }
                });
                type.querySelector('input[type="hidden"]').value = 'task-' + (nextType + 1);
				resetType(type);
                type.querySelector('[data-vstrb-recipients]').dataset.nextRecipient = '1';
                builder.dataset.nextType = String(nextType + 1);
                builder.querySelector('[data-vstrb-types]').appendChild(type);
				updateEscalationSettings(type);
            }
        });
        builder.addEventListener('input', function (event) {
            if (event.target.type === 'color') event.target.closest('[data-vstrb-type]').style.setProperty('--vstrb-task-color', event.target.value);
        });
		builder.addEventListener('change', function (event) {
			if (event.target.matches('select[name$="[booking_page_id]"]')) {
				updateBookingPageEditLink(event.target.closest('[data-vstrb-recipient]'));
			}
			if (event.target.matches('select[name$="[event]"]')) {
				var type = event.target.closest('[data-vstrb-type]');
				var checkbox = type.querySelector('input[name$="[require_confirmation]"]');
				var scheduled = event.target.value === 'arrival' || event.target.value === 'departure';
				if (checkbox) {
					checkbox.disabled = !scheduled;
					if (!scheduled) checkbox.checked = false;
				}
			}
		});
		builder.querySelectorAll('select[name$="[event]"]').forEach(function (select) {
			select.dispatchEvent(new Event('change', { bubbles: true }));
		});
		builder.querySelectorAll('[data-vstrb-recipient]').forEach(updateBookingPageEditLink);
		builder.querySelectorAll('[data-vstrb-type]').forEach(updateEscalationSettings);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initNotificationBuilder);
    else initNotificationBuilder();
})();

(function () {
    'use strict';

    function initApartmentWizardLink() {
        var link = document.getElementById('vstrb-add-with-wizard');
        var regularButton = document.querySelector('.wrap .page-title-action');
        if (!link || !regularButton || !regularButton.parentNode) return;
        regularButton.replaceWith(link);
        link.hidden = false;
    }

    function initApartmentWizard() {
        var basicBox = document.getElementById('vstrb_unit_basic');
        if (!basicBox) return;
		var basicInside = basicBox.querySelector('.inside');
		var staySection = basicBox.querySelector('[data-vstrb-wizard-section="stay"]');
		var availabilitySection = basicBox.querySelector('[data-vstrb-wizard-section="availability"]');
		if (basicInside && staySection && availabilitySection) {
			basicInside.insertBefore(staySection, availabilitySection);
		}

        var launch = basicBox.querySelector('.vstrb-unit-wizard-launch');
        var wizard = basicBox.querySelector('.vstrb-unit-wizard');
        var actions = basicBox.querySelector('.vstrb-unit-wizard__actions');
        var sections = Array.prototype.slice.call(basicBox.querySelectorAll('[data-vstrb-wizard-section]'));
        var stepButtons = Array.prototype.slice.call(basicBox.querySelectorAll('[data-vstrb-wizard-go]'));
        var advancedBox = document.getElementById('vstrb_unit_advanced');
        var wizardName = document.getElementById('vstrb-wizard-apartment-name');
        var wizardComplete = basicBox.querySelector('[data-vstrb-wizard-complete]');
        if (!launch || !wizard || !actions || !sections.length || !stepButtons.length) return;
		var postForm = document.getElementById('post');
		var originalNoValidate = postForm ? postForm.noValidate : false;

        var stepKeys = stepButtons.map(function (button) { return button.dataset.vstrbWizardGo; });
        var currentStep = 0;
        var wizardValidationPassed = false;
        var advancedDisplay = advancedBox ? advancedBox.style.display : '';
        var advancedWasClosed = advancedBox ? advancedBox.classList.contains('closed') : false;

        function editorTitle() {
            if (wizardName) return wizardName.value;
            var classicTitle = document.getElementById('title');
            if (classicTitle) return classicTitle.value;
            if (window.wp && window.wp.data && window.wp.data.select('core/editor')) {
                return window.wp.data.select('core/editor').getEditedPostAttribute('title') || '';
            }
            return '';
        }

        function updateEditorTitle(value) {
            if (wizardName && wizardName.value !== value) wizardName.value = value;
            var classicTitle = document.getElementById('title');
            if (classicTitle) {
                classicTitle.value = value;
                classicTitle.dispatchEvent(new Event('input', { bubbles: true }));
                classicTitle.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (window.wp && window.wp.data && window.wp.data.dispatch('core/editor')) {
                window.wp.data.dispatch('core/editor').editPost({ title: value });
            }
        }

        function updatePricingMode() {
            var modeSelect = basicBox.querySelector('[name="_vstrb_price_mode"]');
            if (!modeSelect) return;
            basicBox.querySelectorAll('[data-vstrb-price-field]').forEach(function (field) {
                var isActive = field.dataset.vstrbPriceField === modeSelect.value;
                field.hidden = !isActive;
                field.querySelectorAll('input, select, textarea, button').forEach(function (control) {
                    control.disabled = !isActive;
                });
            });
        }

        function initPricingModeChooser() {
            var modeSelect = basicBox.querySelector('[name="_vstrb_price_mode"]');
            if (!modeSelect) return;
            modeSelect.addEventListener('change', updatePricingMode);
            updatePricingMode();
        }

        function initCurrencyAdder() {
            var list = basicBox.querySelector('[data-vstrb-currency-list]');
            var addButton = basicBox.querySelector('[data-vstrb-add-currency]');
            var input = basicBox.querySelector('[data-vstrb-new-currency]');
            var hidden = basicBox.querySelector('[name="vstrb_wizard_currencies"]');
            var baseCurrency = basicBox.querySelector('[name="vstrb_wizard_base_currency"]');
            var error = basicBox.querySelector('[data-vstrb-currency-error]');
            if (!list || !addButton || !input || !hidden) return;

            function replaceServiceCurrency(oldCode, newCode) {
                if (!oldCode || oldCode === newCode) return;
                basicBox.querySelectorAll('[data-vstrb-service-currency-row="' + oldCode + '"]').forEach(function (row) {
                    row.dataset.vstrbServiceCurrencyRow = newCode;
                    var label = row.querySelector('[data-vstrb-service-currency-code]');
                    if (label) label.textContent = newCode;
                    row.querySelectorAll('[name]').forEach(function (field) {
                        field.name = field.name.replace(new RegExp('\\[' + oldCode + '\\]'), '[' + newCode + ']');
                    });
                });
            }

            addButton.addEventListener('click', function () {
                var code = input.value.trim().toUpperCase();
                var currencies = hidden.value.split(',').filter(Boolean);
                if (!/^[A-Z]{3}$/.test(code) || currencies.indexOf(code) !== -1) {
                    if (error) error.hidden = false;
                    input.focus();
                    return;
                }
                var source = list.querySelector('.vstrb-currency-pricing');
                if (!source) return;
                var oldCode = source.dataset.currency;
                var panel = source.cloneNode(true);
                panel.dataset.currency = code;
                var heading = panel.querySelector('h4');
                if (heading) heading.textContent = heading.textContent.replace(oldCode, code);
                panel.querySelectorAll('[name]').forEach(function (field) {
                    field.name = field.name.replace(new RegExp('_' + oldCode + '$'), '_' + code);
                    field.value = '';
                });
                list.appendChild(panel);
                currencies.push(code);
                hidden.value = currencies.join(',');
                list.dataset.currencies = hidden.value;
                if (baseCurrency) {
                    var option = document.createElement('option');
                    option.value = code;
                    option.textContent = code;
                    baseCurrency.appendChild(option);
                }
                input.value = '';
                if (error) error.hidden = true;
                updatePricingMode();
                panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
            if (baseCurrency) {
                var previousBaseCurrency = baseCurrency.value;
                baseCurrency.addEventListener('change', function () {
                    var code = baseCurrency.value;
                    var currencies = hidden.value.split(',').filter(Boolean);
                    if (currencies.indexOf(code) !== -1) {
                        previousBaseCurrency = code;
                        return;
                    }
                    var panel = list.querySelector('.vstrb-currency-pricing[data-currency="' + previousBaseCurrency + '"]');
                    if (!panel) return;
                    var oldCode = panel.dataset.currency;
                    panel.dataset.currency = code;
                    var heading = panel.querySelector('h4');
                    if (heading) heading.textContent = heading.textContent.replace(oldCode, code);
                    panel.querySelectorAll('[name]').forEach(function (field) {
                        field.name = field.name.replace(new RegExp('_' + oldCode + '$'), '_' + code);
                    });
                    currencies = currencies.map(function (currency) { return currency === oldCode ? code : currency; });
                    hidden.value = currencies.join(',');
                    list.dataset.currencies = hidden.value;
                    replaceServiceCurrency(oldCode, code);
                    previousBaseCurrency = code;
                    updatePricingMode();
                });
            }
        }

        function hiddenField(name, value) {
            var field = document.createElement('input');
            field.type = 'hidden';
            field.name = name;
            field.value = value;
            return field;
        }

        function initCatalogAdders() {
            document.querySelectorAll('[data-vstrb-catalog-add]').forEach(function (box) {
                var type = box.dataset.vstrbCatalogAdd;
                var button = box.querySelector('[data-vstrb-add-catalog-item]');
                var nameInput = box.querySelector('[data-vstrb-item-name]');
                var list = box.querySelector('[data-vstrb-new-items]');
                var error = box.querySelector('[data-vstrb-item-error]');
                var index = 0;
                if (!button || !nameInput || !list) return;
                if (type === 'service' || type === 'amenity') box.hidden = true;
                button.addEventListener('click', function () {
                    var name = nameInput.value.trim();
                    if (!name) {
                        if (error) error.hidden = false;
                        nameInput.focus();
                        return;
                    }
                    var prefix = type === 'service' ? 'vstrb_new_services' : (type === 'amenity' ? 'vstrb_new_amenities' : 'vstrb_new_contact_fields');
                    var codeInput = box.querySelector('[data-vstrb-item-code]');
                    var descriptionInput = box.querySelector('[data-vstrb-item-description]');
                    var code = codeInput ? codeInput.value.trim() : '';
                    var description = descriptionInput ? descriptionInput.value.trim() : '';
                    var item = document.createElement(type === 'service' ? 'tr' : 'span');
                    item.className = 'vstrb-wizard-new-item';
                    var hiddenFields = (type === 'service' || type === 'amenity') ? [] : [
                        hiddenField(prefix + '[' + index + '][name]', name),
                        hiddenField(prefix + '[' + index + '][code]', code),
                        hiddenField(prefix + '[' + index + '][description]', description)
                    ];
                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'button-link';
                    remove.textContent = '×';
                    remove.addEventListener('click', function () { item.remove(); });
                    if (type === 'service') {
                        var fieldName = function (key) { return prefix + '[' + index + '][' + key + ']'; };
                        var input = function (value, key, inputType) {
                            var control = document.createElement('input');
                            control.type = inputType || 'text';
                            control.name = fieldName(key);
                            control.value = value;
                            control.style.width = '100%';
                            return control;
                        };
                        var typeSelect = box.querySelector('[data-vstrb-item-type]').cloneNode(true);
                        typeSelect.name = fieldName('pricing_type');
                        typeSelect.removeAttribute('data-vstrb-item-type');
                        typeSelect.style.width = '100%';
                        var optionalSelect = document.createElement('select');
                        optionalSelect.name = fieldName('optional');
                        optionalSelect.style.width = '100%';
                        [['1', 'Optional'], ['0', 'Mandatory']].forEach(function (optionData) {
                            var option = document.createElement('option');
                            option.value = optionData[0];
                            option.textContent = optionData[1];
                            optionalSelect.appendChild(option);
                        });
                        var controls = [
                            '✓',
                            input(name, 'name'),
                            input(code, 'code'),
                            input(description, 'description'),
                            '—',
                            input(box.querySelector('[data-vstrb-item-price]').value || '0', 'price', 'number'),
                            typeSelect,
                            optionalSelect,
                            remove
                        ];
                        controls[5].min = '0';
                        controls[5].step = '0.01';
                        controls.forEach(function (control) {
                            var cell = document.createElement('td');
                            if (typeof control === 'string') cell.textContent = control;
                            else cell.appendChild(control);
                            item.appendChild(cell);
                        });
                        var servicesTable = basicBox.querySelector('[data-vstrb-services-table] tbody');
                        if (servicesTable) servicesTable.appendChild(item);
                        else list.appendChild(item);
                    } else if (type === 'amenity') {
                        var grid = basicBox.querySelector('[data-vstrb-amenities-grid]');
                        var category = box.querySelector('[data-vstrb-item-category]').value;
                        var group = grid && grid.querySelector('[data-vstrb-new-amenity-group="' + category + '"]');
                        if (!group && grid) {
                            group = document.createElement('fieldset');
                            group.className = 'vstrb-admin-amenity-group';
                            group.dataset.vstrbNewAmenityGroup = category;
                            var legend = document.createElement('legend');
                            legend.textContent = box.querySelector('[data-vstrb-item-category]').options[box.querySelector('[data-vstrb-item-category]').selectedIndex].text;
                            group.appendChild(legend);
                            grid.appendChild(group);
                        }
                        var label = document.createElement('label');
                        var amenityFieldName = function (key) { return prefix + '[' + index + '][' + key + ']'; };
                        var amenityInput = function (value, key) {
                            var control = document.createElement('input');
                            control.type = 'text';
                            control.name = amenityFieldName(key);
                            control.value = value;
                            control.style.width = '100%';
                            return control;
                        };
                        var categorySelect = box.querySelector('[data-vstrb-item-category]').cloneNode(true);
                        categorySelect.name = amenityFieldName('category');
                        categorySelect.removeAttribute('data-vstrb-item-category');
                        categorySelect.style.width = '100%';
                        label.appendChild(amenityInput(name, 'name'));
                        label.appendChild(amenityInput(code, 'code'));
                        label.appendChild(amenityInput(description, 'description'));
                        label.appendChild(categorySelect);
                        label.appendChild(remove);
                        label.appendChild(item);
                        remove.onclick = function () { label.remove(); };
                        if (group) group.appendChild(label);
                        else list.appendChild(label);
                    } else {
                        item.appendChild(document.createTextNode(name));
                        item.appendChild(remove);
                        hiddenFields.forEach(function (field) { item.appendChild(field); });
                        list.appendChild(item);
                    }
                    index += 1;
                    nameInput.value = '';
                    if (codeInput) codeInput.value = '';
                    if (descriptionInput) descriptionInput.value = '';
                    if (error) error.hidden = true;
                });
            });
            document.addEventListener('click', function (event) {
                var open = event.target.closest('[data-vstrb-open-template-modal]');
                if (open) {
                    var modal = document.querySelector('[data-vstrb-template-modal="' + open.dataset.vstrbOpenTemplateModal + '"]');
                    if (!modal) return;
                    if (modal.parentNode !== document.body) document.body.appendChild(modal);
                    var catalogBox = document.querySelector('[data-vstrb-catalog-add="' + open.dataset.vstrbOpenTemplateModal + '"]');
                    var dialog = modal.querySelector('.vstrb-admin-modal__dialog');
                    if (catalogBox && dialog && catalogBox.parentNode !== dialog) dialog.appendChild(catalogBox);
                    if (catalogBox) catalogBox.hidden = false;
                    modal.hidden = false;
                    document.body.classList.add('vstrb-modal-open');
                    return;
                }
                var close = event.target.closest('[data-vstrb-close-template-modal]');
                if (close) {
                    var closeModal = close.closest('[data-vstrb-template-modal]');
                    if (closeModal) closeModal.hidden = true;
                    document.body.classList.remove('vstrb-modal-open');
                    return;
                }
                var template = event.target.closest('[data-vstrb-use-template]');
                if (!template) return;
                var target = document.querySelector('[data-vstrb-catalog-add="' + template.dataset.vstrbUseTemplate + '"]');
                if (!target) return;
                target.querySelector('[data-vstrb-item-name]').value = template.dataset.name || '';
                var codeInput = target.querySelector('[data-vstrb-item-code]');
                if (codeInput) codeInput.value = template.dataset.code || '';
                if (template.dataset.pricingType) target.querySelector('[data-vstrb-item-type]').value = template.dataset.pricingType;
                if (template.dataset.category) target.querySelector('[data-vstrb-item-category]').value = template.dataset.category;
                target.querySelector('[data-vstrb-add-catalog-item]').click();
                var templateModal = template.closest('[data-vstrb-template-modal]');
                if (templateModal) templateModal.hidden = true;
                document.body.classList.remove('vstrb-modal-open');
            });
        }

        function validationErrors() {
            var summary = wizard.querySelector('[data-vstrb-validation-summary]');
            var errors = [];
            var value = function (name) {
                var field = basicBox.querySelector('[name="' + name + '"]');
                return field ? field.value.trim() : '';
            };
            if (!editorTitle().trim()) errors.push({ step: 'stay', message: summary.dataset.errorTitle });
            var capacity = Number(value('_vstrb_capacity'));
            if (!Number.isInteger(capacity) || capacity < 1) errors.push({ step: 'stay', message: summary.dataset.errorCapacity });
            if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(value('_vstrb_checkin')) || !/^([01]\d|2[0-3]):[0-5]\d$/.test(value('_vstrb_checkout'))) {
                errors.push({ step: 'stay', message: summary.dataset.errorTimes });
            }
            var minStay = parseInt(value('_vstrb_min_stay'), 10);
            var maxStay = parseInt(value('_vstrb_max_stay'), 10);
            if ((minStay > 0 && maxStay > 0 && maxStay < minStay) || minStay < 0 || maxStay < 0) {
                errors.push({ step: 'stay', message: summary.dataset.errorStay });
            }
            if (!basicBox.querySelector('[name="vstrb_available_months[]"]:checked')) {
                errors.push({ step: 'availability', message: summary.dataset.errorMonths });
            }
            var mode = value('_vstrb_price_mode');
            var prefixes = {
                per_unit_night: '_vstrb_price_per_unit_night_',
                per_person_night: '_vstrb_price_per_person_night_',
                per_stay: '_vstrb_price_per_stay_',
                per_person: '_vstrb_price_per_person_'
            };
            var missingPrice = false;
            basicBox.querySelectorAll('.vstrb-currency-pricing').forEach(function (panel) {
                var price = panel.querySelector('[name="' + prefixes[mode] + panel.dataset.currency + '"]');
                if (!price || !Number.isFinite(Number(price.value)) || Number(price.value) <= 0) missingPrice = true;
            });
            if (missingPrice) errors.push({ step: 'pricing', message: summary.dataset.errorPrice });
            var negative = Array.prototype.some.call(basicBox.querySelectorAll('.vstrb-currency-pricing [data-vstrb-price-field]:not([hidden]) input[type="number"], .vstrb-price-advanced input[type="number"]'), function (field) {
                return field.value !== '' && Number(field.value) < 0;
            });
            negative = negative || Array.prototype.some.call(basicBox.querySelectorAll('[data-vstrb-item-price], [name^="vstrb_new_services"][name$="[price]"]'), function (field) {
                return field.value !== '' && Number(field.value) < 0;
            });
            if (negative) errors.push({ step: 'pricing', message: summary.dataset.errorNegative });
            var discountNights = Number(value('_vstrb_basic_discount_min_nights'));
            var discountPercent = Number(value('_vstrb_basic_discount_percent'));
            var hasBasicDiscount = discountNights !== 0 || discountPercent !== 0;
            if (hasBasicDiscount && (!Number.isInteger(discountNights) || discountNights < 2 || !Number.isFinite(discountPercent) || discountPercent <= 0 || discountPercent > 100)) {
                errors.push({ step: 'pricing', message: summary.dataset.errorDiscount });
            }
            var pendingCurrency = basicBox.querySelector('[data-vstrb-new-currency]');
            if (pendingCurrency && pendingCurrency.value.trim()) errors.push({ step: 'pricing', message: summary.dataset.errorPending });
            document.querySelectorAll('[data-vstrb-catalog-add]').forEach(function (box) {
                var pendingName = box.querySelector('[data-vstrb-item-name]');
                if (pendingName && pendingName.value.trim()) {
                    var catalogStep = { service: 'services', amenity: 'amenities', contact: 'advanced' };
                    errors.push({ step: catalogStep[box.dataset.vstrbCatalogAdd] || 'advanced', message: summary.dataset.errorPending });
                }
            });
            return errors;
        }

        function renderValidation(errors, showSuccess) {
            var summary = wizard.querySelector('[data-vstrb-validation-summary]');
            var list = summary.querySelector('ul');
            var heading = summary.querySelector('strong');
            list.innerHTML = '';
            stepButtons.forEach(function (button) { button.classList.remove('has-error'); });
            errors.forEach(function (error) {
                var item = document.createElement('li');
                item.textContent = error.message;
                list.appendChild(item);
                var button = wizard.querySelector('[data-vstrb-wizard-go="' + error.step + '"]');
                if (button) button.classList.add('has-error');
            });
            summary.classList.toggle('is-valid', !errors.length);
            summary.classList.toggle('is-visible', errors.length > 0 || showSuccess);
            heading.textContent = errors.length ? summary.dataset.errorHeading : summary.dataset.successHeading;
        }

        function scrollToWizard() {
            var top = basicBox.getBoundingClientRect().top + window.pageYOffset - 42;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        }

        function showStep(index, shouldScroll) {
            currentStep = Math.max(0, Math.min(index, stepKeys.length - 1));
            var key = stepKeys[currentStep];
            var currentButton = stepButtons[currentStep];

            sections.forEach(function (section) {
                section.hidden = section.dataset.vstrbWizardSection !== key;
            });
            stepButtons.forEach(function (button, buttonIndex) {
                button.classList.toggle('is-active', buttonIndex === currentStep);
                button.classList.toggle('is-complete', buttonIndex < currentStep);
                if (buttonIndex === currentStep) button.setAttribute('aria-current', 'step');
                else button.removeAttribute('aria-current');
            });

            wizard.querySelector('[data-vstrb-wizard-title]').textContent = currentButton.dataset.title || '';
            wizard.querySelector('[data-vstrb-wizard-description]').textContent = currentButton.dataset.description || '';
            wizard.querySelector('[data-vstrb-wizard-help]').textContent = currentButton.dataset.description || '';
            actions.querySelector('[data-vstrb-wizard-previous]').disabled = currentStep === 0;
            actions.querySelector('[data-vstrb-wizard-next]').hidden = currentStep === stepKeys.length - 1;
            actions.querySelector('[data-vstrb-wizard-save]').hidden = currentStep !== stepKeys.length - 1;

            if (advancedBox) {
                advancedBox.style.display = key === 'advanced' ? '' : 'none';
                advancedBox.classList.toggle('vstrb-wizard-advanced-active', key === 'advanced');
                if (key === 'advanced') {
                    advancedBox.classList.remove('closed');
                    var inside = advancedBox.querySelector('.inside');
                    if (inside) inside.style.display = '';
                }
            }
            if (key === 'advanced') renderValidation(validationErrors(), true);
            if (shouldScroll) scrollToWizard();
        }

        function startWizard() {
            basicBox.classList.add('vstrb-wizard-active');
            if (postForm) postForm.noValidate = true;
            if (wizardName) wizardName.value = editorTitle() || wizardName.value;
            launch.hidden = true;
            wizard.hidden = false;
            actions.hidden = false;
            showStep(0, true);
        }

        function exitWizard() {
            basicBox.classList.remove('vstrb-wizard-active');
            if (postForm) postForm.noValidate = originalNoValidate;
            launch.hidden = false;
            wizard.hidden = true;
            actions.hidden = true;
            sections.forEach(function (section) { section.hidden = false; });
            if (advancedBox) {
                advancedBox.style.display = advancedDisplay;
                advancedBox.classList.remove('vstrb-wizard-advanced-active');
                advancedBox.classList.toggle('closed', advancedWasClosed);
            }
        }

        launch.querySelector('[data-vstrb-wizard-start]').addEventListener('click', startWizard);
        wizard.querySelector('[data-vstrb-wizard-exit]').addEventListener('click', exitWizard);
        var addTermsButton = basicBox.querySelector('[data-vstrb-add-terms]');
        if (addTermsButton) {
            addTermsButton.addEventListener('click', function () {
                var flag = basicBox.querySelector('[data-vstrb-wizard-add-terms]');
                if (flag) flag.value = '1';
                var status = basicBox.querySelector('[data-vstrb-terms-status]');
                if (status) status.textContent = addTermsButton.dataset.addedText || 'Terms checkbox will be added when you save the apartment.';
                addTermsButton.disabled = true;
            });
        }
        actions.querySelector('[data-vstrb-wizard-previous]').addEventListener('click', function () {
            showStep(currentStep - 1, true);
        });
        actions.querySelector('[data-vstrb-wizard-next]').addEventListener('click', function () {
			var currentErrors = validationErrors().filter(function (error) { return error.step === stepKeys[currentStep]; });
			if (currentErrors.length) {
				renderValidation(currentErrors, false);
				return;
			}
            renderValidation([], false);
            showStep(currentStep + 1, true);
        });
        actions.querySelector('[data-vstrb-wizard-save]').addEventListener('click', function () {
			var errors = validationErrors();
			renderValidation(errors, true);
			if (errors.length) {
				var firstStep = stepKeys.indexOf(errors[0].step);
				if (firstStep >= 0) showStep(firstStep, true);
				return;
			}
			wizardValidationPassed = true;
            if (wizardComplete) wizardComplete.value = '1';
            var saveButton = document.getElementById('publish') ||
                document.querySelector('.editor-post-publish-button') ||
                document.querySelector('.editor-post-publish-panel__toggle');
            if (saveButton) saveButton.click();
        });
        stepButtons.forEach(function (button, index) {
            button.addEventListener('click', function () { showStep(index, true); });
        });
        if (wizardName) {
            wizardName.addEventListener('input', function () { updateEditorTitle(wizardName.value); });
        }
		initPricingModeChooser();
		initCurrencyAdder();
		initCatalogAdders();
		if (postForm) {
			postForm.addEventListener('invalid', function (event) {
				if (!basicBox.classList.contains('vstrb-wizard-active')) return;
				var field = event.target;
				var section = field.closest('[data-vstrb-wizard-section]');
				var step = section ? section.dataset.vstrbWizardSection : (advancedBox && advancedBox.contains(field) ? 'advanced' : null);
				if (!step || stepKeys.indexOf(step) < 0) return;
				wizardValidationPassed = false;
				renderValidation([{ step: step, message: field.validationMessage }], false);
				showStep(stepKeys.indexOf(step), true);
			}, true);
			postForm.addEventListener('input', function () { wizardValidationPassed = false; });
			postForm.addEventListener('submit', function (event) {
				if (!basicBox.classList.contains('vstrb-wizard-active') || wizardValidationPassed) return;
				var errors = validationErrors();
				if (!errors.length) {
					if (wizardComplete) wizardComplete.value = '1';
					return;
				}
				event.preventDefault();
				renderValidation(errors, true);
				var firstStep = stepKeys.indexOf(errors[0].step);
				if (firstStep >= 0) showStep(firstStep, true);
			});
		}
		document.addEventListener('click', function (event) {
			var publishButton = event.target.closest('#publish, .editor-post-publish-button, .editor-post-publish-panel__toggle');
			if (!publishButton || !basicBox.classList.contains('vstrb-wizard-active') || wizardValidationPassed) return;
			var errors = validationErrors();
			if (!errors.length) return;
			event.preventDefault();
			event.stopImmediatePropagation();
			renderValidation(errors, true);
			var firstStep = stepKeys.indexOf(errors[0].step);
			if (firstStep >= 0) showStep(firstStep, true);
		}, true);

        if (launch.dataset.vstrbWizardAutostart === '1') {
            window.setTimeout(startWizard, 0);
        }
    }

    function initBankPaymentProfiles() {
        var list = document.querySelector('[data-vstrb-bank-profiles]');
        if (!list || list.dataset.vstrbInitialized === '1') return;
        list.dataset.vstrbInitialized = '1';
        var button = document.querySelector('[data-vstrb-add-bank-profile]');
        var template = document.querySelector('[data-vstrb-bank-profile-template]');
        if (!button || !template) return;
        button.addEventListener('click', function () {
            var index = parseInt(list.dataset.nextIndex || '0', 10);
            var html = template.innerHTML.replace(/__INDEX__/g, String(index));
            var wrapper = document.createElement('div');
            wrapper.innerHTML = html;
            if (wrapper.firstElementChild) list.appendChild(wrapper.firstElementChild);
            list.dataset.nextIndex = String(index + 1);
        });
        list.addEventListener('click', function (event) {
            var remove = event.target.closest('.vstrb-remove-profile');
            if (remove) {
                var profile = remove.closest('.vstrb-bank-profile');
                if (profile) profile.remove();
            }
        });
    }

    function init() {
        initAdminScriptConfigs();
        initBookingActionMenus();
        initAdminModals();
        initInteractiveDetails();
        initApartmentWizardLink();
        initApartmentWizard();
        initInvoiceRateLoader();
        initBankPaymentProfiles();
        initCancellationRefundRules();
        initAmenitySearch();
    }

    function initCancellationRefundRules() {
        var list = document.querySelector('[data-vstrb-refund-rules]');
        var template = document.querySelector('template[data-vstrb-refund-rule-template]');
        var add = document.querySelector('[data-vstrb-add-refund-rule]');
        if (!list || !template || !add || list.dataset.vstrbInitialized === '1') return;
        list.dataset.vstrbInitialized = '1';
        var nextIndex = list.querySelectorAll('[data-vstrb-refund-rule]').length;
        add.addEventListener('click', function () {
            if (list.querySelectorAll('[data-vstrb-refund-rule]').length >= 20) return;
            var html = template.innerHTML.replace(/__index__/g, String(nextIndex++));
            var wrapper = document.createElement('div');
            wrapper.innerHTML = html;
            if (wrapper.firstElementChild) list.appendChild(wrapper.firstElementChild);
        });
        list.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-vstrb-remove-refund-rule]');
            if (remove) remove.closest('[data-vstrb-refund-rule]').remove();
        });
    }

    function initAmenitySearch() {
        var search = document.querySelector('[data-vstrb-amenity-search]');
        var grid = document.querySelector('[data-vstrb-amenities-grid]');
        if (!search || !grid) return;
        var onlyChecked = document.querySelector('[data-vstrb-amenity-only-checked]');
        var empty = document.querySelector('[data-vstrb-amenity-empty]');

        function normalize(text) {
            var value = String(text || '').toLowerCase();
            return value.normalize ? value.normalize('NFD').replace(/[̀-ͯ]/g, '') : value;
        }

        function apply() {
            var query = normalize(search.value).trim();
            var checkedOnly = onlyChecked && onlyChecked.checked;
            var visible = 0;
            grid.querySelectorAll('.vstrb-admin-amenity-group').forEach(function (group) {
                var groupVisible = 0;
                var legend = group.querySelector('legend');
                var groupMatches = query !== '' && legend && normalize(legend.textContent).indexOf(query) !== -1;
                group.querySelectorAll('label').forEach(function (label) {
                    var checkbox = label.querySelector('input[type="checkbox"]');
                    var matches = query === '' || groupMatches || normalize(label.textContent).indexOf(query) !== -1;
                    if (checkedOnly && checkbox && !checkbox.checked) matches = false;
                    label.hidden = !matches;
                    if (matches) groupVisible++;
                });
                group.hidden = groupVisible === 0;
                visible += groupVisible;
            });
            if (empty) empty.hidden = visible !== 0;
        }

        search.addEventListener('input', apply);
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });
        if (onlyChecked) onlyChecked.addEventListener('change', apply);
    }

    function initAdminModals() {
        if (document.documentElement.dataset.vstrbAdminModals === '1') return;
        document.documentElement.dataset.vstrbAdminModals = '1';

        function closeModal(modal) {
            if (!modal) return;
            if (modal.dataset.vstrbIframeModal === '1') modal.remove();
            else modal.hidden = true;
            document.body.classList.remove('vstrb-modal-open');
        }

        document.addEventListener('click', function (event) {
            var openButton = event.target.closest('.vstrb-modal-open[data-modal-target]');
            if (openButton) {
                var modal = document.getElementById(openButton.getAttribute('data-modal-target'));
                if (!modal) return;
                event.preventDefault();
                // Registration modals are rendered inside hidden detail rows.
                // Move them to body before showing so the hidden row cannot
                // suppress the fixed-position overlay.
                if (modal.parentNode !== document.body) document.body.appendChild(modal);
                modal.hidden = false;
                document.body.classList.add('vstrb-modal-open');
                var close = modal.querySelector('.vstrb-modal-close');
                if (close) close.focus();
                return;
            }

            var editLink = event.target.closest('.vstrb-edit-modal-link');
            if (editLink) {
                event.preventDefault();
                var modalUrl = new URL(editLink.href, window.location.href);
                modalUrl.searchParams.set('vstrb_modal', '1');
                if (editLink.dataset.vstrbModalSection) modalUrl.searchParams.set('vstrb_modal_section', editLink.dataset.vstrbModalSection);
                var modal = document.createElement('div');
                modal.className = 'vstrb-admin-modal vstrb-admin-modal--iframe';
                modal.dataset.vstrbIframeModal = '1';
                modal.innerHTML = '<div class="vstrb-admin-modal__dialog" role="dialog" aria-modal="true" aria-label="' + (editLink.dataset.vstrbModalTitle || 'Edit') + '">' +
                    '<button type="button" class="vstrb-admin-modal__close vstrb-modal-close" aria-label="Close">&times;</button>' +
                    '<iframe class="vstrb-admin-modal__iframe" src="' + modalUrl.href.replace(/&/g, '&amp;').replace(/\"/g, '&quot;') + '"></iframe></div>';
                document.body.appendChild(modal);
                document.body.classList.add('vstrb-modal-open');
                modal.querySelector('.vstrb-modal-close').focus();
                return;
            }

            var closeButton = event.target.closest('.vstrb-modal-close');
            if (closeButton) {
                closeModal(closeButton.closest('.vstrb-admin-modal'));
                return;
            }

            var overlay = event.target.closest('.vstrb-admin-modal');
            if (overlay && event.target === overlay) closeModal(overlay);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            var modal = document.querySelector('.vstrb-admin-modal:not([hidden])');
            if (modal) closeModal(modal);
        });
    }

    function initBookingActionMenus() {
        if (document.documentElement.dataset.vstrbBookingActionMenus === '1') return;
        document.documentElement.dataset.vstrbBookingActionMenus = '1';

        function closeMenus(except) {
            document.querySelectorAll('.vstrb-booking-actions__toggle[aria-expanded="true"]').forEach(function (toggle) {
                if (toggle === except) return;
                toggle.setAttribute('aria-expanded', 'false');
                var menu = document.getElementById(toggle.getAttribute('aria-controls'));
                if (menu) menu.hidden = true;
            });
        }

        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('.vstrb-booking-actions__toggle');
            if (toggle) {
                var menu = document.getElementById(toggle.getAttribute('aria-controls'));
                var isOpen = toggle.getAttribute('aria-expanded') === 'true';
                closeMenus(toggle);
                toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                if (menu) menu.hidden = isOpen;
                return;
            }
            if (!event.target.closest('.vstrb-booking-actions')) closeMenus();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closeMenus();
        });
    }

    /*
     * Keep the small expand/edit controls working even when an optimisation
     * plugin runs the inline config after DOMContentLoaded.  The old inline
     * handlers are still supported, but delegation makes their timing
     * irrelevant and also covers rows added by pagination/AJAX.
     */
    function initInteractiveDetails() {
        if (document.documentElement.dataset.vstrbInteractiveDetails === '1') return;
        document.documentElement.dataset.vstrbInteractiveDetails = '1';

        document.addEventListener('click', function (event) {
            var target = event.target.closest('.vstrb-toggle-details, .vstrb-gr-toggle, .vstrb-gr-edit-toggle, .vstrb-gr-edit-guest-toggle');
            if (!target) return;
            // Run before the legacy per-element handlers so the control is
            // toggled exactly once when both mechanisms are present.
            event.stopImmediatePropagation();

            if (target.matches('.vstrb-toggle-details')) {
                event.preventDefault();
                var bookingId = target.getAttribute('data-booking-id');
                var detailsRow = document.getElementById('vstrb-details-' + bookingId);
                if (!detailsRow) return;
                var expanded = detailsRow.style.display !== 'none';
                detailsRow.style.display = expanded ? 'none' : 'table-row';
                target.textContent = expanded ? (target.dataset.showText || 'Show details') : (target.dataset.hideText || 'Hide details');
                return;
            }

            if (target.matches('.vstrb-gr-toggle')) {
                event.preventDefault();
                var groupId = target.getAttribute('data-group-id');
                var groupRow = document.getElementById(groupId);
                if (!groupRow) return;
                var groupExpanded = groupRow.style.display !== 'none';
                groupRow.style.display = groupExpanded ? 'none' : 'table-row';
                target.textContent = groupExpanded ? (target.dataset.showText || 'Show guests') : (target.dataset.hideText || 'Hide guests');
                return;
            }

            var form = document.getElementById(target.getAttribute('data-edit-id'));
            if (!form) return;
            form.style.display = (form.style.display === 'none' || !form.style.display) ? 'block' : 'none';
        }, true);
    }

    function initAdminScriptConfigs() {
        document.querySelectorAll('.vstrb-admin-script-config[data-vstrb-admin-script]').forEach(function (config) {
            if (config.dataset.vstrbExecuted === '1') return;
            config.dataset.vstrbExecuted = '1';
            try {
                var source = atob(config.dataset.vstrbAdminScript);
                Function(source)();
            } catch (error) {
                console.error('Unable to initialize Vachr admin control', error);
            }
        });
    }

    function initInvoiceRateLoader() {
        var button = document.getElementById('vstrb-fetch-invoice-rate');
        if (!button || button.dataset.vstrbInitialized === '1') return;
        button.dataset.vstrbInitialized = '1';
        var currency = document.getElementById('vstrb-invoice-currency');
        var manual = document.getElementById('vstrb-invoice-rate-manual');
        var rate = document.getElementById('vstrb-invoice-rate');
        var status = document.getElementById('vstrb-invoice-rate-status');
        if (!currency || !manual || !rate || !status) return;
        button.addEventListener('click', function () {
            button.disabled = true;
            status.textContent = button.dataset.loadingText || 'Loading…';
            var data = new URLSearchParams({
                action: 'vstrb_fetch_exchange_rate',
                nonce: button.dataset.nonce || '',
                from: button.dataset.fromCurrency || '',
                to: currency.value
            });
            fetch(button.dataset.ajaxUrl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: data
            }).then(function (response) { return response.json(); }).then(function (result) {
                if (!result.success) throw new Error(result.data && result.data.message || '');
                var value = String(result.data.rate);
                manual.value = value;
                rate.value = value;
                status.textContent = button.dataset.successText || 'Rate loaded. Click Update to apply it.';
            }).catch(function (error) {
                status.textContent = error.message || button.dataset.errorText || 'Unable to load rate.';
            }).finally(function () { button.disabled = false; });
        });
        currency.addEventListener('change', function () {
            manual.value = '';
            rate.value = '';
            status.textContent = '';
        });
        manual.addEventListener('input', function () { rate.value = manual.value; });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
