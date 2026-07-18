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
            return '<div class="vstrb-cal-day' + stateClass + '">' +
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
            '.vstrb-cal-h{display:block}.vstrb-preview-form{margin-top:18px;padding-top:18px;border-top:1px solid #e5e7eb}' +
            '.vstrb-preview-form .vstrb-btn-primary{width:100%}</style>' +
            '<style id="vstrb-preview-live-css"></style></head><body>' +
            '<div class="vstrb vstrb-preview-shell vstrb-booking">' +
            '<span class="vstrb-cal-h">' + escapeHtml(labels.labelCalendar) + '</span>' +
            '<div class="vstrb vstrb-calendar">' +
            '<div class="vstrb-cal-head"><button class="vstrb-btn" type="button">&lsaquo;</button>' +
            '<div class="vstrb-cal-title">June 2026</div><button class="vstrb-btn" type="button">&rsaquo;</button></div>' +
            '<div class="vstrb-cal-grid"><div class="vstrb-cal-wd">Mo</div><div class="vstrb-cal-wd">Tu</div>' +
            '<div class="vstrb-cal-wd">We</div><div class="vstrb-cal-wd">Th</div><div class="vstrb-cal-wd">Fr</div>' +
            '<div class="vstrb-cal-wd">Sa</div><div class="vstrb-cal-wd">Su</div>' + dayHtml + '</div>' +
            '<div class="vstrb-cal-legend"><span class="vstrb-pill vstrb-pill-free">' + escapeHtml(labels.labelAvailable) + '</span>' +
            '<span class="vstrb-pill vstrb-pill-occ">' + escapeHtml(labels.labelOccupied) + '</span>' +
            '<span class="vstrb-pill vstrb-pill-sel">' + escapeHtml(labels.labelSelected) + '</span>' +
            '<span class="vstrb-price-mode-label">' + escapeHtml(labels.labelPrice) + '</span></div></div>' +
            '<div class="vstrb-preview-form"><button type="button" class="vstrb-btn vstrb-btn-primary">' +
            escapeHtml(labels.labelButton) + '</button></div></div></body></html>');
        doc.close();

        function field(name) {
            return form.elements.namedItem(name);
        }

        function value(name, fallback) {
            var el = field(name);
            return el && el.value !== '' ? el.value : fallback;
        }

        function enabled(name) {
            var el = field('vis_' + name + '_en');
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

        function updatePreview() {
            var css = [];
            var liveStyle = doc.getElementById('vstrb-preview-live-css');
            var heading = doc.querySelector('.vstrb-cal-h');
            var button = doc.querySelector('.vstrb-btn-primary');
            var customCss = doc.getElementById('vstrb-preview-custom-css');
            var checkedMode = form.querySelector('[name="vstrb_styling_mode"]:checked');
            var customUrl = value('vstrb_custom_css_url', '');

            if (checkedMode && checkedMode.value === 'css' && /^https?:\/\//i.test(customUrl)) {
                customCss.href = customUrl;
            } else {
                customCss.removeAttribute('href');
            }

            if (enabled('font_family')) css.push('.vstrb{font-family:' + value('vis_font_family', 'inherit') + '!important}');
            if (enabled('max_width')) css.push('.vstrb-preview-shell{max-width:' + cssNumber('max_width', 400) + value('vis_max_width_unit', 'px') + '!important}');
            if (enabled('font_size')) css.push('.vstrb{font-size:' + cssNumber('font_size', 14) + 'px!important}');
            if (enabled('form_bg')) css.push('.vstrb-booking{background-color:' + cssColor('form_bg', '#ffffff') + '!important;border-radius:8px;padding:15px}');
            if (enabled('cal_bg')) css.push('.vstrb-calendar,.vstrb-cal-grid{background-color:' + cssColor('cal_bg', '#f0f0f0') + '!important}');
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
                css.push('.vstrb-cal-day.vstrb-checkin{background:linear-gradient(135deg,#fff 50%,' + occupied + ' 50%)!important}');
                css.push('.vstrb-cal-day.vstrb-checkout{background:linear-gradient(135deg,' + occupied + ' 50%,#fff 50%)!important}');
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

            liveStyle.textContent = css.join('\n');
        }

        var timer;
        function queueUpdate() {
            window.clearTimeout(timer);
            timer = window.setTimeout(updatePreview, 40);
        }

        form.addEventListener('input', queueUpdate);
        form.addEventListener('change', queueUpdate);
        document.querySelectorAll('[data-vstrb-preview-width]').forEach(function (button) {
            button.addEventListener('click', function () {
                document.querySelectorAll('[data-vstrb-preview-width]').forEach(function (item) {
                    item.classList.toggle('is-active', item === button);
                });
                frame.classList.toggle('is-mobile', button.dataset.vstrbPreviewWidth === 'mobile');
            });
        });
        updatePreview();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStylePreview);
    } else {
        initStylePreview();
    }
})();
