
(function () {
  // Country selectors are also used by the guest-registration form, which
  // must remain functional when WordPress' apiFetch bundle is unavailable.
  // Keep API-dependent booking features isolated instead of aborting the
  // entire frontend module before country-select initialization runs.
  // All frontend endpoints are public. Do not use wp.apiFetch: its REST nonce
  // is baked into the (possibly cached) page and becomes stale after logout,
  // which makes WordPress answer 403 rest_cookie_invalid_nonce.
  async function api({ path, method = 'GET', data }) {
    const restBase = String(window.VSTRB?.restUrl || '').replace(/\/$/, '');
    if (!restBase) throw new Error('api_unavailable');
    const response = await fetch(restBase + String(path).replace(/^\/vstrb\/v1/, ''), {
      method,
      credentials: 'omit',
      cache: 'no-store',
      headers: data === undefined ? { Accept: 'application/json' } : { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: data === undefined ? undefined : JSON.stringify(data)
    });
    let payload = null;
    try { payload = await response.json(); } catch (e) { /* non-JSON response */ }
    if (!response.ok) throw (payload && typeof payload === 'object' ? payload : new Error('api_request_failed'));
    return payload;
  }

  function qs(el, sel) { return el.querySelector(sel); }
  function qsa(el, sel) { return Array.from(el.querySelectorAll(sel)); }
  function getLocale(root) {
    const bookingRoot = root?.closest?.('.vstrb-booking') || root;
    const lang = bookingRoot?.dataset?.language;
    if (lang) return lang;
    const htmlLang = document.documentElement.lang;
    if (htmlLang) return htmlLang.slice(0, 2);
    const nav = navigator.language || navigator.userLanguage;
    return nav ? nav.slice(0, 2) : '';
  }
  function getI18n(root) {
    const scope = root?.closest?.('.vstrb-booking') || root?.closest?.('.vstrb-calendar') || root;
    if (scope?.dataset?.i18n) {
      try {
        return JSON.parse(scope.dataset.i18n);
      } catch (e) {}
    }
    return window.VSTRB?.i18n || {};
  }
  function t(root, key, fallback) {
    const i18n = getI18n(root);
    return i18n?.[key] || fallback;
  }

  function getApiErrorDetails(error) {
    const candidates = [error?.data, error?.data?.data, error?.response?.data, error?.responseJSON, error];
    for (const candidate of candidates) {
      let payload = candidate;
      if (typeof payload === 'string') {
        try { payload = JSON.parse(payload); } catch (e) { continue; }
      }
      if (!payload || typeof payload !== 'object') continue;
      const nested = payload.data && typeof payload.data === 'object' ? payload.data : {};
      const code = payload.error || payload.code || nested.error || nested.code;
      if (code) return { code, limit: payload.limit ?? nested.limit };
    }
    return {};
  }

  // Shrinks an oversized document photo in the browser before upload, since a
  // host's own PHP upload limit (upload_max_filesize/post_max_size) rejects the
  // request before the plugin's server-side resize code ever runs. Falls back
  // to the original file if compression isn't possible (unsupported type,
  // Canvas failure, etc.) so the server-side path can still try.
  function loadImage(file) {
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => resolve({ img, url });
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image_load_failed')); };
      img.src = url;
    });
  }

  function canvasToBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
  }

  async function compressPhotoFile(file, maxBytes) {
    if (!file || !maxBytes || file.size <= maxBytes) return file;
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;

    let loaded;
    try {
      loaded = await loadImage(file);
    } catch (e) {
      return file;
    }

    try {
      let width = loaded.img.naturalWidth;
      let height = loaded.img.naturalHeight;
      // PNG rarely compresses much at unchanged quality; re-encode as JPEG to actually shrink it.
      const outType = file.type === 'image/png' ? 'image/jpeg' : file.type;
      let quality = 0.82;
      let blob = null;

      for (let attempt = 0; attempt < 7; attempt++) {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(loaded.img, 0, 0, width, height);
        blob = await canvasToBlob(canvas, outType, quality);
        if (!blob || blob.size <= maxBytes) break;
        if (quality > 0.4) {
          quality -= 0.12;
        } else {
          width = Math.round(width * 0.7);
          height = Math.round(height * 0.7);
          if (width < 500 || height < 500) break;
        }
      }

      if (!blob) return file;
      const outName = outType === file.type ? file.name : file.name.replace(/\.[^.]+$/, '') + '.jpg';
      return new File([blob], outName, { type: outType, lastModified: Date.now() });
    } catch (e) {
      return file;
    } finally {
      URL.revokeObjectURL(loaded.url);
    }
  }

  function initGuestRegistrationForms() {
    qsa(document, '.vstrb-guest-reg-form').forEach((form) => {
      if (form.dataset.vstrbGuestRegistrationInitialized === '1') return;
      form.dataset.vstrbGuestRegistrationInitialized = '1';

      const thanks = document.getElementById(form.id.replace('vstrb-guest-reg-form-', 'vstrb-guest-reg-thanks-'));
      const confirmation = thanks?.querySelector('.vstrb-ubyport-confirmation');
      const photoUploadNotice = thanks?.querySelector('.vstrb-photo-upload-notice');
      const list = qs(form, '.vstrb-guests-list');
      const template = list?.querySelector('.vstrb-guest-block')?.cloneNode(true);
      const addBillingButton = qs(form, '.vstrb-add-billing');
      const billingBox = qs(form, '.vstrb-billing-box');
      const i18n = getI18n(form);

      if (!list || !template) return;

      const updateNumbers = () => {
        qsa(list, '.vstrb-guest-block').forEach((block, index, blocks) => {
          const number = qs(block, '.vstrb-guest-num');
          if (number) number.textContent = `${i18n.guest || 'Guest'} ${index + 1}`;
          const photo = qs(block, '[data-photo-input], input[type="file"][name^="guest_photos"]');
          if (photo) photo.name = `guest_photos[${index}][]`;
          const remove = qs(block, '.vstrb-remove-guest');
          if (remove) remove.style.display = blocks.length > 1 ? '' : 'none';
        });
      };

      const bindRemove = (block) => {
        qs(block, '.vstrb-remove-guest')?.addEventListener('click', () => {
          block.remove();
          updateNumbers();
        });
      };

      bindRemove(qs(list, '.vstrb-guest-block'));
      updateNumbers();
      initCountrySelect(form);

      addBillingButton?.addEventListener('click', () => {
        const open = billingBox && billingBox.style.display !== 'none';
        if (billingBox) billingBox.style.display = open ? 'none' : 'block';
        addBillingButton.textContent = open
          ? `+ ${i18n.addBilling || 'Add Billing Details'}`
          : i18n.removeBilling || 'Remove Billing Details';
      });

      qs(form, '.vstrb-add-guest')?.addEventListener('click', () => {
        const block = template.cloneNode(true);
        qsa(block, 'input, select').forEach((field) => {
          if (field.type === 'file') field.value = '';
          else if (field.tagName === 'SELECT') field.selectedIndex = 0;
          else field.value = '';
        });
        bindRemove(block);
        list.appendChild(block);
        window.VSTRBFrontend?.initCountrySelect?.(block);
        updateNumbers();
        qs(block, 'input')?.focus();
      });

      const collectGuests = () => qsa(list, '.vstrb-guest-block').map((block) => {
        const photoInput = qs(block, '[data-photo-input], input[type="file"][name^="guest_photos"]');
        return {
          first_name: qs(block, '[data-field="first_name"]').value.trim(),
          last_name: qs(block, '[data-field="last_name"]').value.trim(),
          date_of_birth: qs(block, '[data-field="date_of_birth"]').value,
          nationality: qs(block, '[data-field="nationality"]').value.trim(),
          street: qs(block, '[data-field="street"]').value.trim(),
          city: qs(block, '[data-field="city"]').value.trim(),
          state: qs(block, '[data-field="state"]').value.trim(),
          postal_code: qs(block, '[data-field="postal_code"]').value.trim(),
          document_type: qs(block, '[data-field="document_type"]').value,
          document_number: qs(block, '[data-field="document_number"]').value.trim(),
          photo_count: photoInput ? (photoInput.files ? photoInput.files.length : 0) : 0,
        };
      });

      // Uploads every guest's selected document photos one at a time, in the
      // background, after the registration itself has already succeeded. Photos
      // are never critical enough to hold up or fail the form submission — but a
      // background fetch() is silently cancelled if the guest closes the tab or
      // navigates away mid-upload, so this shows a visible progress notice and
      // guards navigation with beforeunload for as long as uploads are pending.
      const uploadGuestPhotosInBackground = async (ids, photoUploadToken, statusEl) => {
        if (!statusEl) return;
        const blocks = qsa(list, '.vstrb-guest-block');
        const perFileMaxBytes = window.VSTRB?.photoMaxBytes || (1 * 1024 * 1024);
        const restUrl = window.VSTRB?.restUrl || '/wp-json/vstrb/v1';
        const reasons = {
          too_large: i18n.photoTooLarge || 'the file is too large and could not be shrunk enough',
          rejected: i18n.photoRejected || 'unsupported file type',
          invalid_token: i18n.photoUploadFailed || 'the upload failed',
        };

        const jobs = [];
        blocks.forEach((block, guestIndex) => {
          const registrationId = ids[guestIndex];
          if (!registrationId) return;
          const photoInput = qs(block, '[data-photo-input], input[type="file"][name^="guest_photos"]');
          Array.from(photoInput?.files || []).forEach((file) => jobs.push({ guestIndex, registrationId, file }));
        });
        if (!jobs.length) return;

        const beforeUnload = (event) => {
          event.preventDefault();
          event.returnValue = '';
          return '';
        };
        window.addEventListener('beforeunload', beforeUnload);

        const showProgress = (done) => {
          const template = i18n.uploadingPhotos || 'Uploading documents, please keep this page open... (%1$d/%2$d)';
          statusEl.className = 'vstrb-notice vstrb-notice-info vstrb-photo-upload-notice';
          statusEl.style.display = 'block';
          statusEl.textContent = template.replace('%1$d', done).replace('%2$d', jobs.length);
        };

        const warnings = [];
        showProgress(0);
        for (let i = 0; i < jobs.length; i++) {
          const job = jobs[i];
          try {
            const compressed = await compressPhotoFile(job.file, perFileMaxBytes);
            const singleFormData = new FormData();
            singleFormData.append('token', photoUploadToken);
            singleFormData.append('photo', compressed);
            const uploadResponse = await fetch(`${restUrl}/guest-register/${job.registrationId}/photo`, {
              method: 'POST',
              body: singleFormData,
            });
            const uploadResult = await uploadResponse.json().catch(() => ({}));
            if (!uploadResult.ok) {
              warnings.push(`${i18n.guest || 'Guest'} ${job.guestIndex + 1} (${job.file.name}): ${reasons[uploadResult.error] || reasons.invalid_token}`);
            }
          } catch (e) {
            warnings.push(`${i18n.guest || 'Guest'} ${job.guestIndex + 1} (${job.file.name}): ${i18n.photoUploadFailed || 'the upload failed'}`);
          }
          showProgress(i + 1);
        }

        window.removeEventListener('beforeunload', beforeUnload);

        if (warnings.length) {
          statusEl.className = 'vstrb-notice vstrb-notice-warning vstrb-photo-upload-notice';
          statusEl.style.display = 'block';
          statusEl.textContent = `${i18n.photoWarningIntro || 'Some documents could not be uploaded, please send them to us separately:'} ${warnings.join('; ')}`;
        } else {
          statusEl.style.display = 'none';
        }
      };

      form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!form.checkValidity()) {
          form.reportValidity();
          return;
        }

        const notice = qs(form, '.vstrb-guest-reg-notice');
        const button = qs(form, 'button[type="submit"]');
        const captchaRow = qs(form, '.vstrb-captcha-row');
        button.disabled = true;
        notice.style.display = 'none';

        const value = (selector) => qs(form, selector)?.value?.trim() || '';
        const payload = {
          unit_id: parseInt(value('[name="unit_id"]'), 10),
          date_from: value('[name="date_from"]'),
          date_to: value('[name="date_to"]'),
          email: value('[name="email"]'),
          hp: value('[name="hp"]'),
          captcha: value('[name="captcha"]'),
          captcha_token: captchaRow?.dataset.captchaToken || '',
          source: value('[name="source"]'),
          booking_reference: value('[name="booking_reference"]'),
          billing: {
            enabled: !!(billingBox && billingBox.style.display !== 'none'),
            name: value('[name="billing_name"]'),
            company_id: value('[name="billing_ico"], [name="billing_company_id"]'),
            vat_id: value('[name="billing_vat_id"]'),
            street: value('[name="billing_street"]'),
            city: value('[name="billing_city"]'),
            zip: value('[name="billing_zip"]'),
            country: value('[name="billing_country"]'),
          },
          guests: collectGuests(),
        };

        const formData = new FormData();
        formData.append('payload', JSON.stringify(payload));

        fetch(`${window.VSTRB?.restUrl || '/wp-json/vstrb/v1'}/guest-register`, {
          method: 'POST',
          body: formData,
        }).then((response) => response.json()).then((response) => {
          if (response.ok) {
            form.style.display = 'none';
            if (confirmation && response.ubyport_confirmation_url) {
              confirmation.querySelector('a').href = response.ubyport_confirmation_url;
              confirmation.style.display = 'block';
            }
            if (thanks) thanks.style.display = 'block';
            if (response.photo_mode !== 'disabled' && Array.isArray(response.ids) && response.photo_upload_token) {
              // Fire-and-forget: never awaited, so it cannot delay or fail this submission.
              // Uses the notice inside the thanks panel, since the form (and the
              // notice that lives inside it) is hidden right above this line.
              uploadGuestPhotosInBackground(response.ids, response.photo_upload_token, photoUploadNotice);
            }
            return;
          }
          const messages = {
            captcha_invalid: i18n.captchaError || 'Please answer the security question correctly.',
            missing_fields: i18n.missingContact || 'Please fill in all required fields.',
            photos_required: i18n.photosRequired || 'Please upload at least one photo.',
            invalid_date_range: i18n.invalidDateRange || 'Check-out must be after check-in.',
          };
          notice.className = 'vstrb-notice vstrb-notice-error vstrb-guest-reg-notice';
          notice.style.display = 'block';
          notice.textContent = messages[response.error] || i18n.submitError || 'An error occurred. Please try again.';
          button.disabled = false;
        }).catch(() => {
          notice.className = 'vstrb-notice vstrb-notice-error vstrb-guest-reg-notice';
          notice.style.display = 'block';
          notice.textContent = i18n.submitError || 'An error occurred. Please try again.';
          button.disabled = false;
        });
      });
    });
  }

  function initBillingForms() {
    qsa(document, '.vstrb-billing-form[data-billing-values]').forEach((form) => {
      if (form.dataset.vstrbBillingInitialized === '1') return;
      form.dataset.vstrbBillingInitialized = '1';
      try {
        const values = JSON.parse(form.dataset.billingValues || '{}');
        Object.entries(values).forEach(([key, value]) => {
          const field = form.querySelector(`[name="billing_${key === 'ico' ? 'ico' : key}"]`);
          if (field) field.value = value || '';
        });
      } catch (error) {
        console.error('Unable to initialize billing form', error);
      }
    });
  }

  function initStaffTaskCalendars() {
    qsa(document, '.vstrb-task-calendar').forEach((calendar) => {
      if (calendar.dataset.vstrbTaskCalendarInitialized === '1') return;
      calendar.dataset.vstrbTaskCalendarInitialized = '1';
      calendar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-vstrb-task-date]');
        if (!button || !calendar.contains(button)) return;
        const root = button.closest('.vstrb-task-month');
        if (!root) return;
        qsa(root, '[data-vstrb-task-detail]').forEach((detail) => {
          detail.hidden = detail.dataset.vstrbTaskDetail !== button.dataset.vstrbTaskDate;
        });
      });
    });
  }
  function fmtMonthTitle(ym, locale) {
    const [y, m] = ym.split('-').map(x => parseInt(x, 10));
    const d = new Date(y, m - 1, 1);
    const intlLocale = locale ? String(locale).replace('_', '-') : (window.VSTRB?.locale || undefined);
    return d.toLocaleString(intlLocale, { month: 'long', year: 'numeric' });
  }
  function fmtMonthName(date, locale) {
    const intlLocale = locale ? String(locale).replace('_', '-') : (window.VSTRB?.locale || undefined);
    return date.toLocaleString(intlLocale, { month: 'long' });
  }

  async function loadServices(box, unitId, root) {
    try {
      const locale = getLocale(root);
      const currency = box.closest('.vstrb-booking')?.dataset.currency || 'EUR';
      const res = await api({ path: `/vstrb/v1/services?unit_id=${unitId}&locale=${locale}&currency=${currency}` });
      const services = res.services || [];
      if (!services.length) {
        box.innerHTML = `<div style="opacity:.7">${t(root, 'noServices', 'No optional services.')}</div>`;
        return;
      }
      const i18n = getI18n(root);
      box.innerHTML = services.map(s => {
        const typeLabel = i18n?.[s.pricing_type] || s.pricing_type;

        let metaHtml = '';
        if (s.meta_data && s.meta_data.length) {
          const rows = s.meta_data.map(m => `
                <div class="vstrb-svc-meta vstrb-meta-row" style="font-size:0.9em;color:#666">
                    <strong class="vstrb-meta-key">${escapeHtml(m.key)}:</strong> ${escapeHtml(m.value)}
                </div>
             `).join('');
          metaHtml = `<div class="vstrb-meta-container" style="margin-left:24px;margin-top:2px">${rows}</div>`;
        }

        return `
        <div class="vstrb-svc">
          <label style="display:flex;gap:10px;align-items:center">
            <input type="checkbox" class="vstrb-svc-check" value="${s.id}" ${s.is_optional == 0 ? 'checked disabled' : ''}>
            <span>${escapeHtml(s.name)} <small>(${typeLabel}, ${s.pricing_type === 'percent_stay' ? Number(s.percent ?? s.price).toFixed(2) + ' %' : Number(s.price).toFixed(2) + ' ' + escapeHtml(currency)})</small></span>
          </label>
          ${metaHtml}
        </div>
      `;
      }).join('');
    } catch (e) {
      box.innerHTML = `<div style="color:#b00">${t(root, 'errorLoadingServices', 'Error loading services.')}</div>`;
    }
  }

  async function loadContactFields(box, unitId, root) {
    try {
      const locale = getLocale(root);
      const res = await api({ path: `/vstrb/v1/contact-fields?unit_id=${unitId}&locale=${locale}` });
      const fields = res.fields || [];
      if (!fields.length) return;

      const renderField = f => {
        const required = f.required ? ' required' : '';
        const mark = f.required ? ' *' : '';
        if (f.type === 'checkbox') return `<div class="vstrb-row vstrb-custom-field-row vstrb-consent-row" style="margin-bottom:10px"><label class="vstrb-consent-option"><input type="checkbox" class="vstrb-custom-input vstrb-consent-input" data-key="${escapeHtml(f.key)}" data-required="${f.required ? '1' : '0'}" value="1"${required}> <span>${formatConsentLabel(f.label)}${mark}</span></label></div>`;
        return `<div class="vstrb-row vstrb-custom-field-row" style="margin-bottom:10px"><label>${escapeHtml(f.label)}${mark}</label><input type="text" class="vstrb-custom-input" data-key="${escapeHtml(f.key)}" style="width:100%"${required} /></div>`;
      };
      const termsField = fields.find(f => f.key === 'terms_and_conditions' && f.type === 'checkbox');
      const otherFields = fields.filter(f => f !== termsField);
      box.innerHTML = otherFields.map(renderField).join('');

      if (termsField) {
        const submitSection = qs(root, '.vstrb-section-submit');
        if (submitSection) submitSection.insertAdjacentHTML('afterbegin', renderField(termsField));
        else box.insertAdjacentHTML('beforeend', renderField(termsField));
      }
    } catch (e) {
      console.error('Error loading contact fields', e);
    }
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[c]));
  }

  function formatConsentLabel(label) {
    return escapeHtml(label).replace(/\[link\s+url=(?:&quot;([^&]+)&quot;|&#039;([^&]+)&#039;)\]([^\[]*)\[\/link\]/gi, (all, quoted, single, text) => {
      const url = quoted || single || '';
      return /^(https?:|\/)/i.test(url) ? `<a href="${escapeHtml(url)}" target="_blank" rel="noopener">${text}</a>` : text;
    });
  }

  function formatMoney(value, currency) {
    return `${Number(value || 0).toFixed(2)} ${currency}`;
  }

  function formatQty(value) {
    const num = Number(value || 0);
    if (Number.isInteger(num)) return String(num);
    return num.toFixed(2).replace(/\.?0+$/, '');
  }

  function selectedPaymentMethod(root) {
    return qs(root, '.vstrb-payment-method:checked')?.value || '';
  }

  function paymentNeedsBilling(method) {
    return method === 'card' || method === 'card_stripe' || method === 'card_mollie' || method === 'card_paypal' || method === 'bank_transfer';
  }

  function toggleBookingBillingBox(root) {
    const box = qs(root, '.vstrb-booking-billing-box');
    if (!box) return;
    const enabled = qs(root, '.vstrb-book-billing-enabled')?.checked || false;
    const fields = qs(box, '.vstrb-booking-billing-fields');
    if (fields) fields.style.display = enabled ? 'block' : 'none';
    qsa(box, 'input:not(.vstrb-book-billing-enabled)').forEach(input => {
      input.disabled = !enabled;
    });
  }

  function contactFullName(firstName, lastName) {
    return [firstName, lastName].map(v => String(v || '').trim()).filter(Boolean).join(' ');
  }

  function fillBillingNameFromContact(root, firstName, lastName) {
    const billingNameInput = qs(root, '.vstrb-book-billing-name');
    const companyIdInput = qs(root, '.vstrb-book-billing-company-id');
    if (!billingNameInput || billingNameInput.value.trim() || (companyIdInput && companyIdInput.value.trim())) return;
    billingNameInput.value = contactFullName(firstName, lastName);
  }

  function fixCompanyIdAutofill(root, firstName = '', lastName = '') {
    const billingNameInput = qs(root, '.vstrb-book-billing-name');
    const companyIdInput = qs(root, '.vstrb-book-billing-company-id');
    if (!billingNameInput || !companyIdInput) return;

    const companyId = companyIdInput.value.trim();
    if (!companyId || !/[^\d\s]/.test(companyId)) return;

    const contactName = contactFullName(firstName, lastName);
    const billingName = billingNameInput.value.trim();
    if (!billingName || billingName === contactName) {
      billingNameInput.value = companyId;
    }
    companyIdInput.value = '';
  }

  function getPaymentReturnState() {
    try {
      const params = new URLSearchParams(window.location.search || '');
      const status = (params.get('vstrb_payment') || '').trim().toLowerCase();
      if (!status) return null;
      return {
        status,
        bookingId: (params.get('booking_id') || '').trim()
      };
    } catch (e) {
      return null;
    }
  }

  function cleanupPaymentReturnParams() {
    try {
      const url = new URL(window.location.href);
      url.searchParams.delete('vstrb_payment');
      url.searchParams.delete('booking_id');
      window.history.replaceState({}, document.title, url.toString());
    } catch (e) {
      // no-op
    }
  }

  function applyPaymentReturnState(root, state) {
    const i18n = getI18n(root);
    if (!state || !state.status) return false;
    const msg = qs(root, '.vstrb-msg');
    const thanks = root.parentNode?.querySelector?.('.vstrb-thanks');
    const bookingSuffix = state.bookingId ? ` #${state.bookingId}` : '';

    if (state.status === 'success') {
      root.style.display = 'none';
      if (thanks) {
        const p = thanks.querySelector('p');
        if (p && i18n?.paymentSuccessReturn) {
          p.textContent = `${i18n.paymentSuccessReturn}${bookingSuffix}`;
        }
        thanks.style.display = 'block';
        thanks.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } else if (msg) {
        msg.textContent = `${i18n?.paymentSuccessReturn || 'Payment successful. Thank you!'}${bookingSuffix}`;
      }
      return true;
    }

    if (msg) {
      msg.textContent = i18n?.paymentFailedReturn || 'There was a problem processing the payment. Please try again or contact us.';
    }
    if (thanks) {
      thanks.style.display = 'none';
    }
    root.style.display = '';
    root.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return true;
  }

  function resetQuote(root, message = '') {
    const i18n = getI18n(root);
    const out = qs(root, '.vstrb-total');
    const validationMessage = qs(root, '.vstrb-quote-message');
    const quoteRow = qs(root, '.vstrb-quote');
    const breakdown = qs(root, '.vstrb-price-breakdown');
    if (out) out.textContent = '';
    if (quoteRow) quoteRow.hidden = !!message;
    if (validationMessage) {
      validationMessage.textContent = message;
      validationMessage.hidden = !message;
    }
    if (!breakdown) return;

    breakdown.classList.remove('is-visible');

    const nightsEl = qs(breakdown, '.vstrb-price-nights');
    const baseEl = qs(breakdown, '.vstrb-price-base');
    const servicesEl = qs(breakdown, '.vstrb-price-services');
    const servicesRow = qs(breakdown, '.vstrb-price-services-row');
    const serviceLinesEl = qs(breakdown, '.vstrb-price-service-lines');
    const discountEl = qs(breakdown, '.vstrb-price-discount');
    const discountLabelEl = qs(breakdown, '.vstrb-price-discount-label');
    const discountRow = qs(breakdown, '.vstrb-price-discount-row');
    const discountLinesEl = qs(breakdown, '.vstrb-price-discount-lines');
    const surchargeEl = qs(breakdown, '.vstrb-price-surcharge');
    const surchargeLabelEl = qs(breakdown, '.vstrb-price-surcharge-label');
    const surchargeRow = qs(breakdown, '.vstrb-price-surcharge-row');
    const surchargeLinesEl = qs(breakdown, '.vstrb-price-surcharge-lines');
    const depositEl = qs(breakdown, '.vstrb-price-deposit');
    const depositRow = qs(breakdown, '.vstrb-price-deposit-row');
    const finalEl = qs(breakdown, '.vstrb-price-final');

    if (nightsEl) nightsEl.textContent = '-';
    if (baseEl) baseEl.textContent = '-';
    if (servicesEl) servicesEl.textContent = '';
    if (servicesRow) servicesRow.hidden = true;
    if (serviceLinesEl) {
      serviceLinesEl.innerHTML = '';
      serviceLinesEl.hidden = true;
    }
    if (discountEl) discountEl.textContent = '';
    if (surchargeEl) surchargeEl.textContent = '';
    if (depositEl) depositEl.textContent = '';
    if (discountLabelEl) discountLabelEl.textContent = i18n?.discount || 'Discount';
    if (surchargeLabelEl) surchargeLabelEl.textContent = i18n?.surcharge || 'Surcharge';
    if (discountLinesEl) {
      discountLinesEl.innerHTML = '';
      discountLinesEl.hidden = true;
    }
    if (surchargeLinesEl) {
      surchargeLinesEl.innerHTML = '';
      surchargeLinesEl.hidden = true;
    }
    if (finalEl) finalEl.textContent = '-';
    if (discountRow) discountRow.hidden = true;
    if (surchargeRow) surchargeRow.hidden = true;
    if (depositRow) depositRow.hidden = true;
    const discountCodeMessage = qs(root, '.vstrb-discount-code-message');
    if (discountCodeMessage) discountCodeMessage.textContent = '';
  }

  function renderQuoteBreakdown(root, res) {
    const i18n = getI18n(root);
    const out = qs(root, '.vstrb-total');
    const validationMessage = qs(root, '.vstrb-quote-message');
    const quoteRow = qs(root, '.vstrb-quote');
    const breakdown = qs(root, '.vstrb-price-breakdown');
    const currency = root.dataset.currency || 'EUR';
    const nightsLabel = i18n?.nights || 'nights';

    if (out) out.textContent = Number(res.total ?? 0).toFixed(2);
    if (quoteRow) quoteRow.hidden = false;
    if (validationMessage) {
      validationMessage.textContent = '';
      validationMessage.hidden = true;
    }
    if (!breakdown) return;

    breakdown.classList.add('is-visible');

    const nightsEl = qs(breakdown, '.vstrb-price-nights');
    const baseEl = qs(breakdown, '.vstrb-price-base');
    const servicesEl = qs(breakdown, '.vstrb-price-services');
    const servicesRow = qs(breakdown, '.vstrb-price-services-row');
    const serviceLinesEl = qs(breakdown, '.vstrb-price-service-lines');
    const discountEl = qs(breakdown, '.vstrb-price-discount');
    const discountLabelEl = qs(breakdown, '.vstrb-price-discount-label');
    const discountRow = qs(breakdown, '.vstrb-price-discount-row');
    const discountLinesEl = qs(breakdown, '.vstrb-price-discount-lines');
    const surchargeEl = qs(breakdown, '.vstrb-price-surcharge');
    const surchargeLabelEl = qs(breakdown, '.vstrb-price-surcharge-label');
    const surchargeRow = qs(breakdown, '.vstrb-price-surcharge-row');
    const surchargeLinesEl = qs(breakdown, '.vstrb-price-surcharge-lines');
    const depositEl = qs(breakdown, '.vstrb-price-deposit');
    const depositRow = qs(breakdown, '.vstrb-price-deposit-row');
    const finalEl = qs(breakdown, '.vstrb-price-final');

    const nights = Number(res.nights ?? 0);
    const base = Number(res.base ?? 0);
    const discount = Number(res.discount_total ?? 0);
    const discountKind = String(res.discount_kind || 'none');
    const discountAmountNights = Number(res.discount_amount_nights ?? 0);
    const discountAmountStays = Number(res.discount_amount_stays ?? 0);
    const surcharge = Number(res.surcharge_total ?? 0);
    const refundableDeposit = Number(res.refundable_deposit ?? 0);
    const servicesTotal = Number(res.services_total ?? 0);
    const serviceLines = Array.isArray(res.services) ? res.services : [];
    const discountLines = Array.isArray(res.discount_lines) ? res.discount_lines : [];
    const surchargeLines = Array.isArray(res.surcharge_lines) ? res.surcharge_lines : [];

    if (nightsEl) nightsEl.textContent = `${nights} ${nightsLabel}`;
    if (baseEl) baseEl.textContent = formatMoney(base, currency);
    if (servicesRow && servicesEl) {
      if (servicesTotal > 0 || serviceLines.length) {
        servicesRow.hidden = false;
        servicesEl.textContent = formatMoney(servicesTotal, currency);
      } else {
        servicesRow.hidden = true;
        servicesEl.textContent = '';
      }
    }
    if (serviceLinesEl) {
      if (serviceLines.length) {
        serviceLinesEl.hidden = false;
        serviceLinesEl.innerHTML = serviceLines.map((line) => {
          const name = escapeHtml(line.name || '');
          const qty = formatQty(line.qty);
          const unit = formatMoney(line.unit_price ?? 0, currency);
          const total = formatMoney(line.total ?? 0, currency);
          const details = Array.isArray(line.details) ? line.details : [];
          if (details.length) {
            return `
              <div class="vstrb-price-line vstrb-price-service-line">
                <span>${name}</span>
                <span>${total}</span>
              </div>
              ${details.map((d) => {
                const percent = Number(d.percent || 0);
                const note = percent > 0 ? ` &minus;${formatQty(percent)} %` : '';
                const perPerson = formatQty((d.qty || 0) / (d.persons || 1));
                return `
              <div class="vstrb-price-line vstrb-price-service-detail">
                <span><small>${escapeHtml(d.label || '')}: ${formatQty(d.persons)} &times; ${perPerson} x ${formatMoney(d.unit_price ?? 0, currency)}${note}</small></span>
                <span><small>${formatMoney(d.total ?? 0, currency)}</small></span>
              </div>`;
              }).join('')}
            `;
          }
          return `
            <div class="vstrb-price-line vstrb-price-service-line">
              <span>${name} <small class="vstrb-price-service-calc">(${qty} x ${unit})</small></span>
              <span>${total}</span>
            </div>
          `;
        }).join('');
      } else {
        serviceLinesEl.innerHTML = '';
        serviceLinesEl.hidden = true;
      }
    }
    if (finalEl) finalEl.textContent = formatMoney(res.total ?? 0, currency);

    if (discountRow && discountEl) {
      if (discount > 0) {
        discountRow.hidden = false;
        let discountDetail = '';
        if (discountKind === 'amount' && discountAmountNights > 0) {
          const perNightDiscount = discount / discountAmountNights;
          const perNightLabel = i18n?.priceModes?.per_night || 'per night';
          discountDetail = ` (${formatMoney(perNightDiscount, currency)} ${perNightLabel})`;
        } else if (discountKind === 'amount_stay' && discountAmountStays > 0) {
          const perStayLabel = i18n?.priceModes?.per_stay || 'per stay';
          discountDetail = ` (${perStayLabel})`;
        } else if (discountKind === 'percent_stay') {
          const perStayLabel = i18n?.priceModes?.per_stay || 'per stay';
          discountDetail = ` (${perStayLabel})`;
        } else if (discountKind === 'percent') {
          const discountPct = base > 0 ? (discount / base) * 100 : 0;
          if (discountPct > 0) {
            discountDetail = ` (${discountPct.toFixed(1)}%)`;
          }
        }
        if (discountLabelEl) discountLabelEl.textContent = `${i18n?.discount || 'Discount'}${discountDetail}`;
        discountEl.textContent = `-${formatMoney(discount, currency)}`;
        if (discountLinesEl) {
          if (discountLines.length) {
            discountLinesEl.hidden = false;
            discountLinesEl.innerHTML = discountLines.map((line) => {
              const label = escapeHtml(line.label || i18n?.discount || 'Discount');
              return `
                <div class="vstrb-price-line vstrb-price-service-line">
                  <span>${label}</span>
                  <span>-${formatMoney(line.amount ?? 0, currency)}</span>
                </div>
              `;
            }).join('');
          } else {
            discountLinesEl.innerHTML = '';
            discountLinesEl.hidden = true;
          }
        }
      } else {
        discountRow.hidden = true;
        discountEl.textContent = '';
        if (discountLabelEl) discountLabelEl.textContent = i18n?.discount || 'Discount';
        if (discountLinesEl) {
          discountLinesEl.innerHTML = '';
          discountLinesEl.hidden = true;
        }
      }
    }

    if (surchargeRow && surchargeEl) {
      if (surcharge > 0) {
        surchargeRow.hidden = false;
        if (surchargeLabelEl) surchargeLabelEl.textContent = i18n?.surcharge || 'Surcharge';
        surchargeEl.textContent = `+${formatMoney(surcharge, currency)}`;
        if (surchargeLinesEl) {
          if (surchargeLines.length) {
            surchargeLinesEl.hidden = false;
            surchargeLinesEl.innerHTML = surchargeLines.map((line) => {
              const label = escapeHtml(line.label || i18n?.surcharge || 'Surcharge');
              return `
                <div class="vstrb-price-line vstrb-price-service-line">
                  <span>${label}</span>
                  <span>+${formatMoney(line.amount ?? 0, currency)}</span>
                </div>
              `;
            }).join('');
          } else {
            surchargeLinesEl.innerHTML = '';
            surchargeLinesEl.hidden = true;
          }
        }
      } else {
        surchargeRow.hidden = true;
        surchargeEl.textContent = '';
        if (surchargeLabelEl) surchargeLabelEl.textContent = i18n?.surcharge || 'Surcharge';
        if (surchargeLinesEl) {
          surchargeLinesEl.innerHTML = '';
          surchargeLinesEl.hidden = true;
        }
      }
    }

    if (depositRow && depositEl) {
      if (refundableDeposit > 0) {
        depositRow.hidden = false;
        depositEl.textContent = `+${formatMoney(refundableDeposit, currency)}`;
      } else {
        depositRow.hidden = true;
        depositEl.textContent = '';
      }
    }

    const discountCodeMessage = qs(root, '.vstrb-discount-code-message');
    if (discountCodeMessage) {
      if (res.discount_code_valid) {
        discountCodeMessage.textContent = i18n?.discountCodeApplied || 'Discount code applied.';
      } else if (res.discount_code_error === 'expired_discount_code') {
        discountCodeMessage.textContent = i18n?.discountCodeExpired || 'The discount code is not currently valid.';
      } else if (res.discount_code_error === 'invalid_discount_code') {
        discountCodeMessage.textContent = i18n?.discountCodeInvalid || 'The discount code is invalid.';
      } else if (res.discount_code_error === 'discount_code_stay_not_eligible') {
        discountCodeMessage.textContent = i18n?.discountCodeStayNotEligible || 'This discount code does not apply to the selected stay dates or length.';
      } else {
        discountCodeMessage.textContent = '';
      }
    }
  }

  function getDiscountCode(root) {
    const input = qs(root, '.vstrb-discount-code');
    if (input) return (input.value || '').trim();
    if (root.dataset.discountCode) return root.dataset.discountCode;
    try {
      return new URLSearchParams(window.location.search).get('discount_code') || '';
    } catch (e) {
      return '';
    }
  }

  function guestCounts(root) {
    const adultInput = qs(root, '.vstrb-guests');
    const childInput = qs(root, '.vstrb-children');
    const adults = Math.max(1, parseInt(adultInput?.value || '1', 10) || 1);
    const children = Math.max(0, parseInt(childInput?.value || '0', 10) || 0);
    return { adults, children, guests: adults + children };
  }

  function disabledGuestCount(root) {
    const { guests } = guestCounts(root);
    return Math.min(guests, Math.max(0, parseInt(qs(root, '.vstrb-disabled-guests')?.value || '0', 10) || 0));
  }

  function validChildAges(root) {
    const { children } = guestCounts(root);
    const ages = qsa(root, '.vstrb-child-age').map(input => parseInt(input.value, 10));
    return ages.length === children && ages.every(age => Number.isInteger(age) && age >= 0 && age <= 17) ? ages : [];
  }

  function syncChildAgeFields(root) {
    const container = qs(root, '.vstrb-child-ages');
    if (!container) return;
    const count = guestCounts(root).children;
    const oldValues = qsa(container, '.vstrb-child-age').map(input => input.value);
    container.innerHTML = '';
    container.hidden = count === 0;
    for (let index = 0; index < count; index += 1) {
      const row = document.createElement('div');
      row.className = 'vstrb-row vstrb-child-age-row';
      const label = document.createElement('label');
      label.htmlFor = `vstrb-child-age-${index}`;
      label.textContent = `${getI18n(root)?.childAge || 'Child age'} ${index + 1}`;
      const input = document.createElement('input');
      input.type = 'number';
      input.id = label.htmlFor;
      input.className = 'vstrb-child-age';
      input.dataset.index = String(index);
      input.min = '0';
      input.max = '17';
      input.required = true;
      input.value = oldValues[index] ?? '';
      row.append(label, input);
      container.appendChild(row);
    }
  }

  function preselectCountryFromBrowser(root) {
    const select = qs(root, '.vstrb-country');
    if (!select || select.value) return;
    const country = browserCountryCode();
    const options = Array.from(select.options);
    const optionIndex = country ? options.findIndex(option => option.value === country) : -1;
    if (optionIndex >= 0) {
      select.selectedIndex = optionIndex;
    } else if (options.length > 1) {
      // The first option is the placeholder; use the first alphabetical
      // country when the browser does not expose a usable region.
      select.selectedIndex = 1;
    }
  }

  function browserCountryCode() {
    // Use only the browser's primary locale. Do not use document.lang or the
    // WordPress page language, because that describes the translated page,
    // not the guest's browser preference.
    const language = navigator.language || navigator.userLanguage || '';
    const match = String(language).match(/[-_]([A-Za-z]{2})$/);
    return match ? match[1].toUpperCase() : '';
  }

  function preselectPhonePrefixFromBrowser(root) {
    const select = qs(root, '.vstrb-phone-prefix');
    if (select?.querySelector('option[selected]')) return;
    const country = qs(root, '.vstrb-country')?.value?.trim?.() || browserCountryCode();
    if (!select || !country) return;
    const options = Array.from(select.options);
    const optionIndex = options.findIndex(item => (item.dataset.countryCodes || item.dataset.countryCode || '').split(' ').includes(country));
    if (optionIndex >= 0) select.selectedIndex = optionIndex;
  }

  function initPhonePrefix(root) {
    const select = qs(root, '.vstrb-phone-prefix');
    const custom = qs(root, '.vstrb-phone-prefix-custom');
    if (!select || !custom) return;
    const sync = () => {
      const isCustom = select.value === 'custom';
      custom.hidden = !isCustom;
      custom.required = isCustom;
      if (!isCustom) custom.value = '';
    };
    select.addEventListener('change', sync);
    sync();

    if (typeof window.TomSelect !== 'function' || select.tomselect) return;
    const nativeStyle = window.getComputedStyle(select);
    const nativeHeight = select.getBoundingClientRect().height;
    const phoneOptions = Array.from(select.options).map(option => ({
      value: option.value,
      text: option.textContent,
    }));
    new window.TomSelect(select, {
      allowEmptyOption: false,
      closeAfterSelect: true,
      create: false,
      maxItems: 1,
      maxOptions: null,
      options: phoneOptions,
      dropdownClass: 'ts-dropdown vstrb-phone-dropdown',
      plugins: ['dropdown_input'],
      searchField: ['text', 'value'],
      wrapperClass: 'ts-wrapper vstrb-phone-prefix-wrapper',
      onInitialize() {
        const wrapperStyle = this.wrapper.style;
        wrapperStyle.setProperty('--vstrb-phone-background', nativeStyle.backgroundColor);
        wrapperStyle.setProperty('--vstrb-phone-border-color', nativeStyle.borderTopColor);
        wrapperStyle.setProperty('--vstrb-phone-border-radius', nativeStyle.borderTopLeftRadius);
        wrapperStyle.setProperty('--vstrb-phone-color', nativeStyle.color);
        wrapperStyle.setProperty('--vstrb-phone-font-family', nativeStyle.fontFamily);
        wrapperStyle.setProperty('--vstrb-phone-font-size', nativeStyle.fontSize);
        wrapperStyle.setProperty('--vstrb-phone-line-height', nativeStyle.lineHeight);
        wrapperStyle.setProperty('--vstrb-phone-min-height', `${Math.max(42, nativeHeight)}px`);
        if (this.control_input) {
          this.control_input.placeholder = getI18n(root)?.searchCountry || 'Search country...';
        }
      }
    });
  }

  function getPhonePrefix(root) {
    const select = qs(root, '.vstrb-phone-prefix');
    if (!select) return '';
    if (select.value === 'custom') return qs(root, '.vstrb-phone-prefix-custom')?.value?.trim?.() || '';
    return select.value || '';
  }

  function initCountrySelect(root) {
    // Guest registration uses the native select deliberately. It contains
    // the complete server-rendered country list and must not depend on the
    // optional TomSelect UI, which can be altered by a theme/plugin.
    const candidates = root.matches?.('.vstrb-country') ? [root] : Array.from(root.querySelectorAll('.vstrb-country'));
    const selects = candidates;
    if (!selects.length || typeof window.TomSelect !== 'function') return;

    const i18n = getI18n(root);
    selects.forEach((select) => {
      if (select.tomselect) return;
      const nativeStyle = window.getComputedStyle(select);
      const nativeStyles = {
        backgroundColor: nativeStyle.backgroundColor,
        borderColor: nativeStyle.borderTopColor,
        borderRadius: nativeStyle.borderTopLeftRadius,
        color: nativeStyle.color,
        fontFamily: nativeStyle.fontFamily,
        fontSize: nativeStyle.fontSize,
        lineHeight: nativeStyle.lineHeight
      };
      const nativeHeight = select.getBoundingClientRect().height;
      const countryOptions = Array.from(select.options).map((option) => ({
        value: option.value,
        text: option.textContent,
      }));
      new window.TomSelect(select, {
      allowEmptyOption: true,
      closeAfterSelect: true,
      create: false,
      maxItems: 1,
      // TomSelect defaults to 50 rendered results. The country catalogue is
      // larger than that, so keep every country available for scrolling and
      // searching.
      maxOptions: null,
      options: countryOptions,
      dropdownClass: 'ts-dropdown vstrb-country-dropdown',
      plugins: ['dropdown_input'],
      searchField: ['text', 'value'],
      onInitialize() {
        const wrapperStyle = this.wrapper.style;
        wrapperStyle.setProperty('--vstrb-country-background', nativeStyles.backgroundColor);
        wrapperStyle.setProperty('--vstrb-country-border-color', nativeStyles.borderColor);
        wrapperStyle.setProperty('--vstrb-country-border-radius', nativeStyles.borderRadius);
        wrapperStyle.setProperty('--vstrb-country-color', nativeStyles.color);
        wrapperStyle.setProperty('--vstrb-country-font-family', nativeStyles.fontFamily);
        wrapperStyle.setProperty('--vstrb-country-font-size', nativeStyles.fontSize);
        wrapperStyle.setProperty('--vstrb-country-line-height', nativeStyles.lineHeight);
        wrapperStyle.setProperty('--vstrb-country-min-height', `${Math.max(42, nativeHeight)}px`);
        if (this.control_input) {
          this.control_input.placeholder = i18n?.searchCountry || 'Search country...';
        }
      }
      });
    });
  }

  function enforceGuestCapacity(root, changedInput) {
    const adultInput = qs(root, '.vstrb-guests');
    const childInput = qs(root, '.vstrb-children');
    const capacity = parseInt(adultInput?.max || '0', 10);
    if (!adultInput || !childInput || capacity <= 0) return;

    const counts = guestCounts(root);
    if (counts.guests <= capacity) return;

    if (changedInput === childInput) {
      childInput.value = Math.max(0, capacity - counts.adults);
    } else {
      if (counts.children >= capacity) {
        childInput.value = Math.max(0, capacity - 1);
      }
      adultInput.value = Math.max(1, capacity - Math.min(counts.children, capacity - 1));
    }
  }

  async function quote(root) {
    const requestId = (parseInt(root.dataset.quoteRequestId || '0', 10) || 0) + 1;
    root.dataset.quoteRequestId = String(requestId);
    const i18n = getI18n(root);
    const unitId = root.dataset.unit;
    const df = qs(root, '.vstrb-date-from')?.value;
    const dt = qs(root, '.vstrb-date-to')?.value;
    const currency = root.dataset.currency || 'EUR';
    const discountCode = getDiscountCode(root);
    const { adults, children, guests } = guestCounts(root);
    const checks = qsa(root, '.vstrb-svc-check:checked').map(i => parseInt(i.value, 10));
    const childAges = validChildAges(root);
    if (children > 0 && qs(root, '.vstrb-child-ages') && childAges.length !== children) {
      resetQuote(root, i18n?.childAgeQuoteRequired || "Please enter each child's age to calculate your total.");
      return;
    }
    if (!df || !dt) {
      resetQuote(root);
      return;
    }

    try {
      const locale = getLocale(root);
      const res = await api({
        path: '/vstrb/v1/quote',
        method: 'POST',
        data: { unit_id: parseInt(unitId, 10), date_from: df, date_to: dt, guests, adults, children, child_ages: childAges, disabled_guests: disabledGuestCount(root), services: checks, currency, locale, discount_code: discountCode }
      });
      if (requestId !== parseInt(root.dataset.quoteRequestId || '0', 10)) return;
      renderQuoteBreakdown(root, res);
    } catch (e) {
      if (requestId !== parseInt(root.dataset.quoteRequestId || '0', 10)) return;
      const details = getApiErrorDetails(e);
      if (details.code === 'min_stay_violation') resetQuote(root, (i18n?.minStay || 'Minimum stay is %d nights.').replace('%d', details.limit));
      else if (details.code === 'max_stay_violation') resetQuote(root, (i18n?.maxStay || 'Maximum stay is %d nights.').replace('%d', details.limit));
      else if (['changeover_day_violation', 'full_week_violation', 'min_weeks_violation', 'max_weeks_violation'].includes(details.code)) resetQuote(root, i18n?.wholeWeeksInvalid || 'Select a whole-week stay within the configured week limits.');
      else if (details.code === 'guest_capacity_violation') resetQuote(root, (i18n?.maxGuests || 'Maximum number of guests is %d.').replace('%d', details.limit));
      else if (details.code === 'date_conflict' || details.code === 'unit_closed') resetQuote(root, i18n?.occupied || 'Dates are already occupied.');
      else resetQuote(root);
    }
  }

  function setBookingMessage(msg, text, type = '') {
    if (!msg) return;
    msg.textContent = text;
    msg.className = 'vstrb-msg';
    if (type) msg.classList.add('vstrb-notice', 'vstrb-notice-' + type);
  }

  async function book(root) {
    const i18n = getI18n(root);
    const unitId = parseInt(root.dataset.unit, 10);
    const df = qs(root, '.vstrb-date-from')?.value;
    const dt = qs(root, '.vstrb-date-to')?.value;
    const currency = root.dataset.currency || 'EUR';
    const discountCode = getDiscountCode(root);
    const { adults, children, guests } = guestCounts(root);
    const childAges = qsa(root, '.vstrb-child-age').map(input => parseInt(input.value, 10));
    const services = qsa(root, '.vstrb-svc-check:checked').map(i => parseInt(i.value, 10));
    const name = qs(root, '.vstrb-name')?.value || '';
    const lastname = qs(root, '.vstrb-lastname')?.value || '';
    const gender = qs(root, '.vstrb-gender')?.value || '';
    const country = qs(root, '.vstrb-country')?.value?.trim?.() || '';
    const email = qs(root, '.vstrb-email')?.value || '';
    const phonePrefix = getPhonePrefix(root);
    const phoneNum = qs(root, '.vstrb-phone')?.value || '';
    const phone = phonePrefix + phoneNum;
    const note = qs(root, '.vstrb-note')?.value || '';
    const hp = qs(root, '.vstrb-honeypot')?.value || '';
    const captchaRow = qs(root, '.vstrb-captcha-row');
    const captcha = qs(root, '.vstrb-captcha')?.value || '';
    const captchaToken = captchaRow?.dataset?.captchaToken || '';
    const hasPaymentMethods = root.dataset.hasPaymentMethods === '1';
    const paymentMethod = hasPaymentMethods ? (selectedPaymentMethod(root) || 'cash') : 'manual';
    const billingEnabled = hasPaymentMethods && (qs(root, '.vstrb-book-billing-enabled')?.checked || false);
    if (billingEnabled) {
      fixCompanyIdAutofill(root, name, lastname);
      fillBillingNameFromContact(root, name, lastname);
    }
    const billing = {
      enabled: billingEnabled,
      name: qs(root, '.vstrb-book-billing-name')?.value?.trim?.() || '',
      company_id: qs(root, '.vstrb-book-billing-company-id')?.value?.trim?.() || '',
      vat_id: qs(root, '.vstrb-book-billing-vat-id')?.value?.trim?.() || '',
      street: qs(root, '.vstrb-book-billing-street')?.value?.trim?.() || '',
      city: qs(root, '.vstrb-book-billing-city')?.value?.trim?.() || '',
      zip: qs(root, '.vstrb-book-billing-zip')?.value?.trim?.() || '',
      country: qs(root, '.vstrb-book-billing-country')?.value?.trim?.() || ''
    };

    const customFields = {};
    qsa(root, '.vstrb-custom-input').forEach(input => {
      customFields[input.dataset.key] = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
    });
    const shortcodeConsents = (() => {
      try { return JSON.parse(root.dataset.shortcodeConsents || '[]'); } catch (e) { return []; }
    })().map(item => ({ ...item, accepted: qsa(root, '.vstrb-consent-input').find(input => input.dataset.key === item.key)?.checked || false }));

    const msg = qs(root, '.vstrb-msg');
    const confirmBox = qs(root, '.vstrb-confirm-now');
    const confirmNow = confirmBox && confirmBox.checked ? 1 : 0;

    setBookingMessage(msg, i18n?.loading || 'Sending…', 'info');

    const restUrl = window.VSTRB?.restUrl || '/wp-json/vstrb/v1';

    if (!df || !dt) {
      setBookingMessage(msg, i18n?.selectDates || 'Select dates.', 'warning');
      return;
    }

    const guestInput = qs(root, '.vstrb-guests');
    const maxGuests = parseInt(guestInput?.max || '0', 10);
    if (maxGuests > 0 && guests > maxGuests) {
      setBookingMessage(msg, (i18n?.maxGuests || 'Maximum number of guests is %d.').replace('%d', maxGuests), 'warning');
      return;
    }

    if (!name || !lastname || !email || !phonePrefix || !phoneNum || !captcha) {
      setBookingMessage(msg, i18n?.missingContact || 'Fill in all required fields.', 'warning');
      return;
    }
    if (qsa(root, '.vstrb-consent-input[data-required="1"]').some(input => !input.checked)) {
      setBookingMessage(msg, i18n?.requiredConsent || 'Please accept all required consents.', 'warning');
      return;
    }
    if (qs(root, '.vstrb-child-ages') && (childAges.length !== children || childAges.some(age => !Number.isInteger(age) || age < 0 || age > 17))) {
      setBookingMessage(msg, i18n?.childAgeRequired || 'Enter the age of every child (0–17).', 'warning');
      return;
    }
    if (billingEnabled && (!(billing.name || billing.company_id) || !billing.street || !billing.city || !billing.zip || !billing.country)) {
      setBookingMessage(msg, i18n?.missingBilling || 'Fill in billing details for selected payment method.', 'warning');
      return;
    }

    try {
      const res = await api({
        path: '/vstrb/v1/book',
        method: 'POST',
        data: { unit_id: unitId, date_from: df, date_to: dt, guests, adults, children, child_ages: childAges, disabled_guests: disabledGuestCount(root), services, name, lastname, gender, country, email, phone, note, confirm_now: confirmNow, hp, captcha, captcha_token: captchaToken, custom_fields: customFields, shortcode_consents: shortcodeConsents, shortcode_consent_signature: root.dataset.shortcodeConsentSignature || '', available_payment_methods: JSON.parse(root.dataset.availablePaymentMethods || '[]'), available_payment_methods_signature: root.dataset.availablePaymentMethodsSignature || '', auto_charge_balance_consent: root.querySelector('.vstrb-auto-charge-balance-consent')?.checked ? 1 : 0, currency, locale: getLocale(root), discount_code: discountCode, payment_method: paymentMethod, billing }
      });

      if (res?.payment_redirect_url) {
        msg.textContent = i18n?.paymentRedirecting || 'Redirecting to payment gateway...';
        window.location.href = res.payment_redirect_url;
        return;
      }
      if (res?.payment_instructions) {
        showPaymentInstructions(root, res);
        return;
      }
      if (res?.payment_instructions_missing && paymentMethod === 'bank_transfer') {
        msg.textContent = `${i18n?.paymentInstructionsMissing || 'Booking was created, but bank transfer instructions are not configured. Please contact us.'} #${res.booking_id}.`;
        return;
      }
      if (res?.payment_error && paymentNeedsBilling(paymentMethod)) {
        msg.textContent = `${i18n?.paymentLinkFailed || 'Booking was created, but the card payment link could not be created. Please contact us.'} (${res.payment_error})`;
        return;
      }

      // Success: Hide form and show thanks message
      root.style.display = 'none';
      const thanks = root.parentNode.querySelector('.vstrb-booking-thanks');
      if (thanks) {
        thanks.style.display = 'block';
        thanks.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } else {
        msg.textContent = `${i18n?.success || 'Done.'} #${res.booking_id} (${res.status}).`;
      }
    } catch (e) {
      const details = getApiErrorDetails(e);
      if (details.code === 'date_conflict' || details.code === 'unit_closed') msg.textContent = i18n?.occupied || 'Dates are already occupied.';
      else if (details.code === 'missing_contact') msg.textContent = i18n?.missingContact || 'Provide name and email.';
      else if (details.code === 'min_stay_violation') msg.textContent = (i18n?.minStay || 'Minimum stay is %d nights.').replace('%d', details.limit);
      else if (details.code === 'max_stay_violation') msg.textContent = (i18n?.maxStay || 'Maximum stay is %d nights.').replace('%d', details.limit);
      else if (['changeover_day_violation', 'full_week_violation', 'min_weeks_violation', 'max_weeks_violation'].includes(details.code)) msg.textContent = i18n?.wholeWeeksInvalid || 'Select a whole-week stay within the configured week limits.';
      else if (details.code === 'guest_capacity_violation') msg.textContent = (i18n?.maxGuests || 'Maximum number of guests is %d.').replace('%d', details.limit);
      else if (details.code === 'captcha_invalid') msg.textContent = i18n?.captchaError || 'Captcha failed.';
      else if (details.code === 'missing_billing') msg.textContent = i18n?.missingBilling || 'Fill in billing details for selected payment method.';
      else if (details.code === 'invalid_country') msg.textContent = i18n?.invalidCountry || 'Select a valid country.';
      else if (details.code === 'robot_detected') msg.textContent = i18n?.robotError || 'Robot detected.';
      else msg.textContent = i18n?.error || 'Error sending.';

      // Append detailed error if available and not one of the above known ones for better UX/Debugging
      if (details.code && !['date_conflict', 'unit_closed', 'missing_contact', 'missing_billing', 'invalid_country', 'min_stay_violation', 'max_stay_violation', 'changeover_day_violation', 'full_week_violation', 'min_weeks_violation', 'max_weeks_violation', 'guest_capacity_violation', 'captcha_invalid', 'robot_detected'].includes(details.code)) {
        msg.textContent += ' (' + details.code + ')';
      }
      const warningCodes = ['date_conflict', 'unit_closed', 'min_stay_violation', 'max_stay_violation', 'changeover_day_violation', 'full_week_violation', 'min_weeks_violation', 'max_weeks_violation', 'guest_capacity_violation'];
      msg.className = 'vstrb-msg vstrb-notice vstrb-notice-' + (warningCodes.includes(details.code) ? 'warning' : 'error');
    }
  }

  function showPaymentInstructions(root, res) {
    const i18n = getI18n(root);
    const existing = root.parentNode.querySelector('.vstrb-payment-result');
    if (existing) existing.remove();

    const box = document.createElement('div');
    box.className = 'vstrb-payment-result';

    const title = document.createElement('h3');
    title.textContent = i18n?.paymentInstructionsTitle || 'Payment instructions';
    box.appendChild(title);

    const intro = document.createElement('p');
    intro.textContent = `${i18n?.success || 'Done.'} #${res.booking_id}.`;
    box.appendChild(intro);

    const instructions = document.createElement('div');
    instructions.className = 'vstrb-payment-result-text';
    instructions.textContent = res.payment_instructions || '';
    box.appendChild(instructions);

    if (res.payment_qr_payload) {
      const qr = document.createElement('div');
      qr.className = 'vstrb-payment-qr';
      qr.dataset.vstrbPaymentQr = res.payment_qr_payload;

      const qrTitle = document.createElement('strong');
      qrTitle.textContent = `${i18n?.paymentBank || 'Bank transfer'} (QR)`;
      qr.appendChild(qrTitle);

      const qrCode = document.createElement('div');
      qrCode.className = 'vstrb-payment-qr-code';
      qr.appendChild(qrCode);
      box.appendChild(qr);
    }

    root.parentNode.insertBefore(box, root.nextSibling);
    window.VSTRBPaymentQR?.render(box);
    root.style.display = 'none';
    box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function initBooking(scope = document) {
    const paymentReturnState = getPaymentReturnState();
    let paymentReturnHandled = false;

    const roots = scope.matches?.('.vstrb-booking') ? [scope] : scope.querySelectorAll('.vstrb-booking');
    return Promise.all(Array.from(roots, async (root) => {
      const i18n = getI18n(root);
      preselectCountryFromBrowser(root);
      preselectPhonePrefixFromBrowser(root);
      initPhonePrefix(root);
      initCountrySelect(root);
      syncChildAgeFields(root);
      // Admin: Inject Confirm Checkbox
      if (window.VSTRB?.isAdmin) {
        const btnRow = qs(root, '.vstrb-submit')?.parentNode;
        if (btnRow) {
          const div = document.createElement('div');
          div.className = 'vstrb-row';
          div.style.marginBottom = '10px';
          div.innerHTML = `<label style="background:#ffc;padding:5px;display:inline-block;border:1px solid #ee9"><input type="checkbox" class="vstrb-confirm-now" value="1"> ${i18n?.confirmNow || 'Confirm immediately (Admin)'}</label>`;
          btnRow.parentNode.insertBefore(div, btnRow);
        }
      }

      const unitId = parseInt(root.dataset.unit, 10);
      const box = qs(root, '.vstrb-services-box');
      if (box) await loadServices(box, unitId, root);

      const customBox = qs(root, '.vstrb-custom-fields');
      if (customBox) await loadContactFields(customBox, unitId, root);
      toggleBookingBillingBox(root);

      ['change', 'input'].forEach(ev => {
        root.addEventListener(ev, (e) => {
          if (e.target.matches('.vstrb-guests,.vstrb-children')) enforceGuestCapacity(root, e.target);
          if (e.target.matches('.vstrb-children')) syncChildAgeFields(root);
          if (e.target.matches('.vstrb-date-from,.vstrb-date-to,.vstrb-guests,.vstrb-children,.vstrb-child-age,.vstrb-disabled-guests,.vstrb-svc-check,.vstrb-discount-code')) quote(root);
        });
      });
      root.addEventListener('change', (e) => {
        if (e.target.matches('.vstrb-payment-method')) {
          const consentBox = qs(root, '.vstrb-balance-charge-consent');
          if (consentBox) consentBox.style.display = String(e.target.value || '').startsWith('card_') ? '' : 'none';
          setTimeout(() => fixCompanyIdAutofill(root), 300);
        }
        if (e.target.matches('.vstrb-book-billing-enabled')) toggleBookingBillingBox(root);
        if (e.target.matches('.vstrb-book-billing-company-id,.vstrb-book-billing-name')) fixCompanyIdAutofill(root);
      });
      const balanceConsentBox = qs(root, '.vstrb-balance-charge-consent');
      if (balanceConsentBox && !String(selectedPaymentMethod(root) || '').startsWith('card_')) balanceConsentBox.style.display = 'none';
      root.addEventListener('input', (e) => {
        if (e.target.matches('.vstrb-book-billing-company-id')) fixCompanyIdAutofill(root);
      });

      const btn = qs(root, '.vstrb-submit');
      if (btn) btn.addEventListener('click', (e) => { e.preventDefault(); book(root); });

      if (!paymentReturnHandled && paymentReturnState) {
        paymentReturnHandled = applyPaymentReturnState(root, paymentReturnState);
        if (paymentReturnHandled) {
          cleanupPaymentReturnParams();
        }
      }
    }));
  }

  function buildMonthGrid(container, month, occupiedSet, ranges = [], dayPrices = {}, weekPrices = {}, changeoverDay = -1, calPriceMode = 'off', calCurrency = '', dayPriceKinds = {}, closedSet = new Set(), root = null) {
    const i18n = getI18n(root);
    const locale = getLocale(root);
    const [y, m] = month.split('-').map(n => parseInt(n, 10));
    const first = new Date(y, m - 1, 1);
    const startDow = (first.getDay() + 6) % 7; // 0=Mon
    const daysInMonth = new Date(y, m, 0).getDate();

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const weekdays = [
      i18n?.mon || 'Mo',
      i18n?.tue || 'Tu',
      i18n?.wed || 'We',
      i18n?.thu || 'Th',
      i18n?.fri || 'Fr',
      i18n?.sat || 'Sa',
      i18n?.sun || 'Su'
    ];

    const monthBlock = document.createElement('div');
    monthBlock.className = 'vstrb-month-block';
    monthBlock.innerHTML = `
      <div class="vstrb-month-title">${fmtMonthTitle(month, locale)}</div>
      <div class="vstrb-cal-grid"></div>
    `;
    const grid = monthBlock.querySelector('.vstrb-cal-grid');

    const cells = [];
    weekdays.forEach(w => cells.push(`<div class="vstrb-cal-wd">${w}</div>`));
    for (let i = 0; i < startDow; i++) cells.push(`<div></div>`);

    for (let d = 1; d <= daysInMonth; d++) {
      const day = `${month}-${String(d).padStart(2, '0')}`;
      const occ = occupiedSet.has(day);
      const closed = closedSet.has(day);
      const isCheckin = ranges.some(r => r.date_from === day);
      const isCheckout = ranges.some(r => r.date_to === day);

      const parts = day.split('-').map(Number);
      const dObj = new Date(parts[0], parts[1] - 1, parts[2]);
      const isPast = dObj < today;
      const isChangeover = changeoverDay >= 0 && dObj.getDay() === changeoverDay;

      let cls = 'vstrb-cal-day';
      if (occ) cls += ' occ';
      if (closed) cls += ' vstrb-closed';
      if (isPast) cls += ' past';
      if (isChangeover) cls += ' vstrb-changeover';

      if (isCheckin && isCheckout) cls += ' vstrb-checkout-checkin';
      else if (isCheckin) cls += ' vstrb-checkin';
      else if (isCheckout) cls += ' vstrb-checkout';

      if (!occ && !closed && !isPast) cls += ' free';

      let tag = occ ? (i18n?.occupied || 'occupied') : (isPast ? '' : (i18n?.free || 'available'));
      if (isCheckout && !occ && !isPast) tag = i18n?.checkout || 'checkout';
      if (isCheckin && isCheckout) tag = i18n?.transition || 'transition';
      if (closed) tag = i18n?.closed || 'Closed';

      let priceHtml = '';
      let priceTitle = '';
      // With whole-week bookings enabled, only the weekly price (on change-over days) is shown.
      const wholeWeekRule = changeoverDay >= 0;
      const displayPrice = wholeWeekRule ? (isChangeover ? weekPrices[day] : undefined) : dayPrices[day];
      if (calPriceMode !== 'off' && !occ && !closed && !isPast && displayPrice !== undefined) {
        const val = displayPrice;
        if (calPriceMode === 'price') {
          const kindCls = dayPriceKinds[day] === 'disc' ? ' has-disc' : (dayPriceKinds[day] === 'surch' ? ' has-surch' : '');
          const priceValue = Number(val).toFixed(0);
          let formattedPrice = priceValue.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
          let currencyLabel = calCurrency;
          try {
            const currencyParts = new Intl.NumberFormat(getLocale(root) || undefined, {
              style: 'currency',
              currency: calCurrency,
              currencyDisplay: 'narrowSymbol',
              minimumFractionDigits: 0,
              maximumFractionDigits: 0
            }).formatToParts(Number(val));
            formattedPrice = currencyParts
              .filter(part => part.type === 'integer' || part.type === 'group')
              .map(part => part.value)
              .join('')
              .replace(/\s/g, ' ');
            currencyLabel = currencyParts.find(part => part.type === 'currency')?.value || calCurrency;
          } catch (e) {}
          const weekLabel = isChangeover && weekPrices[day] !== undefined ? ` / ${i18n?.week || 'week'}` : '';
          priceTitle = `${formattedPrice} ${currencyLabel}${weekLabel}`;
          priceHtml = `<div class="price${kindCls}"><span class="vstrb-price-value">${escapeHtml(formattedPrice)}</span><span class="vstrb-price-currency">${escapeHtml(currencyLabel)}</span>${weekLabel ? `<span class="vstrb-price-week">${escapeHtml(weekLabel)}</span>` : ''}</div>`;
        } else if (calPriceMode === 'diff') {
          const valNum = Number(val);
          const sign = valNum > 0 ? '+' : '';
          const decimals = Math.abs(valNum % 1) < 0.0001 ? 0 : 1;
          const diffCls = val < 0 ? 'disc' : 'surch';
          priceTitle = `${sign}${valNum.toFixed(decimals)}%`;
          priceHtml = `<div class="price ${diffCls}"><span class="vstrb-price-value">${priceTitle}</span></div>`;
        }
      }

      const priceTitleAttr = priceTitle ? ` data-price="${escapeHtml(priceTitle)}"` : '';

      cells.push(`
        <div class="${cls}" data-day="${day}"${priceTitleAttr}>
          <div class="top-row"><span class="d">${d}</span><span class="tag">${tag}</span></div>
          ${priceHtml}
        </div>
      `);
    }
    grid.innerHTML = cells.join('');
    container.appendChild(monthBlock);
  }

  function initCalendar(scope = document) {
    const roots = scope.matches?.('.vstrb-calendar') ? [scope] : scope.querySelectorAll('.vstrb-calendar');
    roots.forEach(async (root) => {
      const i18n = getI18n(root);
      const unitId = parseInt(root.dataset.unit, 10);
      const monthsCount = parseInt(root.dataset.months || '1', 10);
      const requestedGrid = parseInt(root.dataset.grid || '1', 10);
      const gridContainer = qs(root, '.vstrb-cal-grid-container');
      const safeMonths = Number.isFinite(monthsCount) && monthsCount > 0 ? monthsCount : 1;

      let gridCols = Number.isFinite(requestedGrid) && requestedGrid > 0 ? requestedGrid : safeMonths;
      gridCols = Math.min(gridCols, safeMonths);
      let refreshPriceVisibility = () => {};

      if (gridContainer) {
        gridContainer.style.setProperty('--vstrb-grid', gridCols);

        refreshPriceVisibility = () => {
          qsa(gridContainer, '.vstrb-cal-day[data-price]').forEach(cell => {
            const price = qs(cell, '.price');
            if (!price) return;

            const selectionClasses = ['sel', 'inrange'].filter(className => cell.classList.contains(className));
            selectionClasses.forEach(className => cell.classList.remove(className));

            price.style.setProperty('display', 'block', 'important');
            price.style.setProperty('visibility', 'hidden', 'important');
            const cellStyles = window.getComputedStyle(cell);
            const availableWidth = cell.clientWidth
              - (parseFloat(cellStyles.paddingLeft) || 0)
              - (parseFloat(cellStyles.paddingRight) || 0);
            const fits = price.getBoundingClientRect().width <= availableWidth;
            price.style.removeProperty('display');
            price.style.removeProperty('visibility');
            selectionClasses.forEach(className => cell.classList.add(className));
            cell.classList.toggle('vstrb-price-fits', fits);
          });
        };

        const updateResponsiveGrid = () => {
          const minMonthWidth = 280;
          const columnGap = parseFloat(window.getComputedStyle(gridContainer).columnGap) || 0;
          const rootStyles = window.getComputedStyle(root);
          // Read the parent card's content width. The grid itself can already be
          // overflowing, so measuring it here would keep the invalid column count.
          const availableWidth = root.clientWidth
            - (parseFloat(rootStyles.paddingLeft) || 0)
            - (parseFloat(rootStyles.paddingRight) || 0);
          const fittingColumns = Math.max(1, Math.floor((availableWidth + columnGap) / (minMonthWidth + columnGap)));
          gridContainer.style.setProperty('--vstrb-responsive-grid', Math.min(gridCols, fittingColumns));
          window.requestAnimationFrame(refreshPriceVisibility);
        };

        updateResponsiveGrid();
        if ('ResizeObserver' in window) {
          // React to width changes only. Selecting a date changes the calendar height,
          // and re-measuring on that creates a resize loop (the page jumps up and down).
          let lastObservedWidth = Math.round(root.getBoundingClientRect().width);
          new ResizeObserver(() => {
            const width = Math.round(root.getBoundingClientRect().width);
            if (width === lastObservedWidth) return;
            lastObservedWidth = width;
            updateResponsiveGrid();
          }).observe(root);
        } else {
          window.addEventListener('resize', updateResponsiveGrid);
        }
      }

      if (monthsCount === 1) {
        root.classList.add('vstrb-single-month');
      } else {
        root.classList.remove('vstrb-single-month');
      }

      const selectedLabel = qs(root, '.vstrb-selected-range');
      const bookingRoot = root.closest('.vstrb-booking');
      const prevLabel = qs(root, '.vstrb-prev-label');
      const nextLabel = qs(root, '.vstrb-next-label');

      // Anchor to the 1st: setMonth() on e.g. the 31st overflows into the month after next.
      let cur = new Date();
      cur.setDate(1);
      let selFrom = null;
      let selTo = null;
      let wholeWeekSelectionStep = 'start';
      let calendarOccupied = new Set();
      let calendarClosed = new Set();
      const minimumStays = {};
      let calendarMinimumWeeks = 0;
      const minimumNotice = qs(root, '.vstrb-minimum-stay');
      const clearButton = qs(root, '.vstrb-clear-dates');

      const calCurrency = root.dataset.currency || bookingRoot?.dataset?.currency || '';
      const dateFromInput = bookingRoot ? qs(bookingRoot, '.vstrb-date-from') : null;
      const dateToInput = bookingRoot ? qs(bookingRoot, '.vstrb-date-to') : null;
      const discountInput = bookingRoot ? qs(bookingRoot, '.vstrb-discount-code') : null;
      let calendarLoadTimer = null;
      let calendarRequestId = 0;
      // One click moves by as many months as are visible. A selection is kept while
      // paging, so a stay can still start on one page and end on the next one.
      const stepMonths = (direction) => {
        const target = new Date(cur.getFullYear(), cur.getMonth() + direction * safeMonths, 1);
        if (direction < 0) {
          const now = new Date();
          const earliest = new Date(now.getFullYear(), now.getMonth(), 1);
          if (target < earliest) return earliest;
        }
        return target;
      };
      let repaintSelection = () => {};
      const changeoverDay = Number(bookingRoot?.dataset?.changeoverDay ?? -1);
      const wholeWeekRule = Number.isInteger(changeoverDay) && changeoverDay >= 0 && changeoverDay <= 6;
      const minWeeks = Math.max(1, Number(bookingRoot?.dataset?.minWeeks) || 1);
      const maxWeeks = Math.max(0, Number(bookingRoot?.dataset?.maxWeeks) || 0);
      const localDay = (iso) => new Date(`${iso}T00:00:00`).getDay();
      const weeksBetween = (from, to) => (new Date(`${to}T00:00:00Z`) - new Date(`${from}T00:00:00Z`)) / 604800000;
      const addDays = (iso, days) => {
        const date = new Date(`${iso}T00:00:00`);
        date.setDate(date.getDate() + days);
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
      };
      const rangeHasConflict = (from, to) => {
        const cursor = new Date(`${from}T00:00:00`);
        const end = new Date(`${to}T00:00:00`);
        while (cursor < end) {
          const day = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
          if (calendarOccupied.has(day) || calendarClosed.has(day)) return true;
          cursor.setDate(cursor.getDate() + 1);
        }
        return false;
      };

      const syncSelectionFromDateInputs = () => {
        const from = dateFromInput?.value || '';
        const to = dateToInput?.value || '';
        if (!from) {
          selFrom = null;
          selTo = null;
          wholeWeekSelectionStep = 'start';
          if (dateToInput) dateToInput.removeAttribute('min');
          repaintSelection();
          if (bookingRoot) quote(bookingRoot);
          return;
        }
		if (wholeWeekRule && localDay(from) !== changeoverDay) {
			if (dateFromInput) dateFromInput.value = '';
			if (dateToInput) dateToInput.value = '';
			selFrom = null; selTo = null; wholeWeekSelectionStep = 'start'; repaintSelection();
			if (i18n?.changeoverInvalid) alert(i18n.changeoverInvalid);
			return;
		}
		if (wholeWeekRule && to && to > from) {
			const weeks = weeksBetween(from, to);
			if (localDay(to) !== changeoverDay || !Number.isInteger(weeks) || weeks < minWeeks || (maxWeeks > 0 && weeks > maxWeeks)) {
				if (dateToInput) dateToInput.value = '';
				selFrom = from; selTo = null; repaintSelection();
				wholeWeekSelectionStep = 'end';
				if (i18n?.wholeWeeksInvalid) alert(i18n.wholeWeeksInvalid.replace('%d', String(maxWeeks > 0 ? maxWeeks : minWeeks)));
				return;
			}
		}

        const rangeEnd = to && to > from ? to : from;
        let hasConflict = false;
        const cursor = new Date(`${from}T00:00:00`);
        const end = new Date(`${rangeEnd}T00:00:00`);
        do {
          const day = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
          if (calendarOccupied.has(day) || calendarClosed.has(day)) {
            hasConflict = true;
            break;
          }
          cursor.setDate(cursor.getDate() + 1);
        } while (cursor < end);

        if (hasConflict) {
          if (dateToInput) dateToInput.value = '';
          if (dateFromInput) dateFromInput.value = '';
          selFrom = null;
          selTo = null;
          wholeWeekSelectionStep = 'start';
          repaintSelection();
          quote(bookingRoot);
          if (i18n?.occupied) alert(i18n.occupied);
          return;
        }

        selFrom = from;
        selTo = to && to > from ? to : null;
        if (wholeWeekRule) wholeWeekSelectionStep = selTo ? 'start' : 'end';
        if (dateToInput) dateToInput.min = from;
        repaintSelection();
      };

      dateFromInput?.addEventListener('change', syncSelectionFromDateInputs);
      dateToInput?.addEventListener('change', syncSelectionFromDateInputs);
      discountInput?.addEventListener('change', () => load());
      if (bookingRoot) {
        ['change', 'input'].forEach(eventName => bookingRoot.addEventListener(eventName, (event) => {
          if (!event.target.matches('.vstrb-adults,.vstrb-guests,.vstrb-children,.vstrb-child-age')) return;
          window.clearTimeout(calendarLoadTimer);
          // Let the booking form clamp adult/child counts to apartment capacity
          // before reading the final count for the calendar request.
          calendarLoadTimer = window.setTimeout(() => load(), 150);
        }));
      }

      async function load() {
        const requestId = ++calendarRequestId;
        const startMonth = `${cur.getFullYear()}-${String(cur.getMonth() + 1).padStart(2, '0')}`;
        const locale = getLocale(root);

        if (prevLabel) {
          prevLabel.textContent = fmtMonthName(stepMonths(-1), locale);
        }
        if (nextLabel) {
          nextLabel.textContent = fmtMonthName(stepMonths(1), locale);
        }

        const currencyParam = calCurrency ? `&currency=${encodeURIComponent(calCurrency)}` : '';
        const discountScope = bookingRoot || root;
        const discountCode = getDiscountCode(discountScope);
        const discountCodeParam = discountCode ? `&discount_code=${encodeURIComponent(discountCode)}` : '';
        const guestsParam = bookingRoot ? `&guests=${encodeURIComponent(guestCounts(bookingRoot).guests)}` : '';
        const childAges = bookingRoot ? validChildAges(bookingRoot) : [];
        const childAgesParam = childAges.length ? `&child_ages=${encodeURIComponent(childAges.join(','))}` : '';
        let res;
        try {
          // This endpoint is public. Avoid apiFetch here because its global
          // REST nonce can be stale on a cached page and make WordPress reject
          // the request before the public endpoint runs.
          const restBase = String(window.VSTRB?.restUrl || '').replace(/\/$/, '');
          if (!restBase) throw new Error('rest_url_unavailable');
          const response = await fetch(`${restBase}/calendar?unit_id=${unitId}&month=${startMonth}&months=${monthsCount}${currencyParam}${discountCodeParam}${guestsParam}${childAgesParam}`, {
            credentials: 'omit',
            cache: 'no-store',
            headers: { Accept: 'application/json' }
          });
          if (!response.ok) throw new Error('calendar_request_failed');
          res = await response.json();
        } catch {
          if (requestId !== calendarRequestId) return;
          const loading = qs(root, '.vstrb-cal-loading');
          if (loading) {
            qs(loading, '.vstrb-cal-loading-spinner')?.remove();
            const message = loading.querySelector('span:last-child');
            if (message) message.textContent = i18n?.errorLoadingCalendar || 'The calendar could not be loaded. Please try again.';
          }
          return;
        }
        if (requestId !== calendarRequestId) return;
        const occupied = new Set(res.occupiedDays || []);
        const closed = new Set(res.closedDays || []);

        calendarOccupied = occupied;
        calendarClosed = closed;
        Object.assign(minimumStays, res.minimumStays || {});
        calendarMinimumWeeks = Number(res.changeoverDay) >= 0 ? Math.max(1, Number(res.minWeeks) || 1) : 0;
        const ranges = res.ranges || [];
        const dayPrices = res.dayPrices || {};
        const weekPrices = res.weekPrices || {};
        const changeoverDay = Number.isInteger(Number(res.changeoverDay)) ? Number(res.changeoverDay) : -1;
        const dayPriceKinds = res.dayPriceKinds || {};
        const calPriceMode = res.calPriceMode || 'off';
        const resCurrency = res.currency || calCurrency || 'EUR';
        const minPrice = res.minPrice ?? null;
        const priceModeFull = res.priceMode || '';


        gridContainer.innerHTML = '';
        for (let i = 0; i < monthsCount; i++) {
          const mDate = new Date(cur.getFullYear(), cur.getMonth() + i, 1);
          const monthStr = `${mDate.getFullYear()}-${String(mDate.getMonth() + 1).padStart(2, '0')}`;
          buildMonthGrid(gridContainer, monthStr, occupied, ranges, dayPrices, weekPrices, changeoverDay, calPriceMode, resCurrency, dayPriceKinds, closed, root);
        }
        window.requestAnimationFrame(refreshPriceVisibility);

        // Hide main header title if multi-month
        const mainTitle = qs(root, '.vstrb-cal-title');
        if (monthsCount > 1) {
          mainTitle.style.display = 'none';
        } else {
          mainTitle.textContent = fmtMonthTitle(startMonth, locale);
          mainTitle.style.display = '';
        }

        function clearSel() {
          qsa(gridContainer, '.vstrb-cal-day').forEach(el => el.classList.remove('sel', 'inrange'));
        }
        function paintSel() {
          clearSel();
          if (clearButton) clearButton.disabled = !selFrom;
          if (minimumNotice) {
            const minimum = selFrom ? Math.max(Number(minimumStays[selFrom]) || 0, calendarMinimumWeeks * 7) : 0;
            minimumNotice.textContent = minimum ? (i18n?.minStay || 'Minimum stay is %d nights.').replace('%d', String(minimum)) : '';
            const nights = selFrom && selTo ? (new Date(`${selTo}T00:00:00Z`) - new Date(`${selFrom}T00:00:00Z`)) / 86400000 : 0;
            minimumNotice.classList.toggle('vstrb-minimum-stay-invalid', !!(minimum && nights && nights < minimum));
          }
          if (!selFrom) {
            selectedLabel.textContent = '';
            return;
          }
          const from = selFrom;
          const to = selTo;
          qsa(gridContainer, '.vstrb-cal-day').forEach(el => {
            const day = el.dataset.day;
            if (day === from) el.classList.add('sel');
            if (to && day === to) el.classList.add('sel');
            if (to && day > from && day < to) el.classList.add('inrange');
          });
          selectedLabel.textContent = to ? `${from} → ${to}` : `${from} → …`;

          if (bookingRoot) {
            if (dateFromInput) dateFromInput.value = from || '';
            if (dateToInput) {
              dateToInput.min = from || '';
              dateToInput.value = to || '';
            }
            quote(bookingRoot);
          } else {
            const detail = { unitId, from: from || '', to: to || '' };
            window.VSTRBSelectedDates = detail;
            document.dispatchEvent(new CustomEvent('vstrb:dates-selected', { detail }));
          }

          window.requestAnimationFrame(refreshPriceVisibility);

        }
        repaintSelection = paintSel;

        const legend = qs(root, '.vstrb-cal-legend');

        if (legend) {
          const existingPriceModeLabel = qs(legend, '.vstrb-price-mode-label');
          if (existingPriceModeLabel) existingPriceModeLabel.remove();
          if (calPriceMode !== 'off') {
            let labelText = '';
            if (minPrice !== null) {
              const priceStr = `${Number(minPrice).toFixed(0)}\u00a0${escapeHtml(resCurrency)}`;
              const tpl = i18n?.priceFrom?.[priceModeFull] || `from %s`;
              labelText = tpl.replace('%s', priceStr);
            } else {
              labelText = i18n?.priceModes?.[priceModeFull] || '';
            }
            if (labelText) {
              const span = document.createElement('span');
              span.className = 'vstrb-price-mode-label';
              span.textContent = labelText;
              legend.appendChild(span);
            }
          }
        }

        if (!bookingRoot && legend && root.dataset.standaloneLegend !== '1') legend.style.display = 'none';

        gridContainer.onclick = (e) => {
          const cell = e.target.closest('.vstrb-cal-day');
          if (!cell || cell.classList.contains('past')) return;

          const isOcc = cell.classList.contains('occ');
          const isClosed = cell.classList.contains('vstrb-closed');
          const isCheckin = cell.classList.contains('vstrb-checkin') || cell.classList.contains('vstrb-checkout-checkin');
          const isCheckout = cell.classList.contains('vstrb-checkout') || cell.classList.contains('vstrb-checkout-checkin');
          const day = cell.dataset.day;
          if (isClosed) {
            if (i18n?.occupied) alert(i18n.occupied);
            return;
          }

		  if (wholeWeekRule) {
			if (localDay(day) !== changeoverDay) {
				if (i18n?.changeoverInvalid) alert(i18n.changeoverInvalid);
				return;
			}

			if (!selFrom || wholeWeekSelectionStep === 'start') {
				if (isOcc && (!isCheckout || isCheckin)) return;
				const end = addDays(day, minWeeks * 7);
				if (rangeHasConflict(day, end)) {
					if (i18n?.occupied) alert(i18n.occupied);
					return;
				}
				selFrom = day;
				selTo = end;
				wholeWeekSelectionStep = 'end';
				paintSel();
				return;
			}

			const weeks = weeksBetween(selFrom, day);
			if (!Number.isInteger(weeks) || weeks < minWeeks || (maxWeeks > 0 && weeks > maxWeeks)) {
				if (i18n?.wholeWeeksInvalid) alert(i18n.wholeWeeksInvalid.replace('%d', String(maxWeeks > 0 ? maxWeeks : minWeeks)));
				return;
			}
			if (isOcc && (!isCheckout || isCheckin)) return;
			if (rangeHasConflict(selFrom, day)) {
				if (i18n?.occupied) alert(i18n.occupied);
				return;
			}
			selTo = day;
			wholeWeekSelectionStep = 'start';
			paintSel();
			return;
		  }

          // If selecting start date (or reset)
          if (!selFrom || (selFrom && selTo)) {
            if (isOcc && (!isCheckout || isCheckin)) return;
            selFrom = day; selTo = null; paintSel(); return;
          }

          // Selecting end date: must be after start
          if (day <= selFrom) {
            if (isOcc && (!isCheckout || isCheckin)) return;
            selFrom = day; selTo = null; paintSel(); return;
          }
          // Rule for end date: can be free or a check-in day for someone else
          if (isOcc && !isCheckin) return;

          // check all days between are free and not past
          const days = [];
          const dParts = selFrom.split('-').map(Number);
          let d = new Date(dParts[0], dParts[1] - 1, dParts[2]);
          const eParts = day.split('-').map(Number);
          const end = new Date(eParts[0], eParts[1] - 1, eParts[2]);

          while (d < end) {
            const s = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            days.push(s);
            d.setDate(d.getDate() + 1);
          }
          const conflict = days.some(x => occupied.has(x) || closed.has(x));
          if (conflict) {
            if (i18n?.occupied) alert(i18n.occupied);
            selFrom = null; selTo = null; paintSel(); if (bookingRoot) { dateFromInput.value = ''; if (dateToInput) dateToInput.value = ''; quote(bookingRoot); } return;
          }
          selTo = day; paintSel();
        };

        paintSel();
      }

      clearButton?.addEventListener('click', () => {
        selFrom = null;
        selTo = null;
        wholeWeekSelectionStep = 'start';
        if (dateFromInput) dateFromInput.value = '';
        if (dateToInput) { dateToInput.value = ''; dateToInput.removeAttribute('min'); }
        repaintSelection();
        if (bookingRoot) quote(bookingRoot);
        else {
          const detail = { unitId, from: '', to: '' };
          window.VSTRBSelectedDates = detail;
          document.dispatchEvent(new CustomEvent('vstrb:dates-selected', { detail }));
        }
      });
      qs(root, '.vstrb-prev')?.addEventListener('click', () => { cur = stepMonths(-1); load(); });
      qs(root, '.vstrb-next')?.addEventListener('click', () => { cur = stepMonths(1); load(); });

      // Dates picked in a standalone calendar are handed over to the booking form.
      const applyExternalSelection = async (detail) => {
        if (!bookingRoot || !dateFromInput || !detail || Number(detail.unitId) !== unitId) return;
        const from = detail.from || '';
        dateFromInput.value = from;
        if (dateToInput) dateToInput.value = detail.to || '';
        if (from) {
          const start = new Date(`${from}T00:00:00`);
          const offset = (start.getFullYear() - cur.getFullYear()) * 12 + start.getMonth() - cur.getMonth();
          if (offset < 0 || offset >= safeMonths) {
            cur = new Date(start.getFullYear(), start.getMonth(), 1);
            await load();
          }
        }
        syncSelectionFromDateInputs();
      };
      if (bookingRoot) {
        document.addEventListener('vstrb:dates-selected', (event) => { applyExternalSelection(event.detail); });
      }

      await load();
      if (bookingRoot && window.VSTRBSelectedDates) await applyExternalSelection(window.VSTRBSelectedDates);
    });
  }

  /**
   * Replaces the two native date inputs with one popup range picker: the first click sets
   * check-in and the picker immediately waits for check-out. The original inputs stay as
   * hidden ISO (YYYY-MM-DD) value holders so the rest of the search code is unchanged.
   */
  function initSearchRangePicker(root, fromInput, toInput, locale) {
    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const parse = (s) => (s ? new Date(`${s}T00:00:00`) : null);
    const addDays = (d, n) => { const r = new Date(d); r.setDate(r.getDate() + n); return r; };
    const today = parse(fromInput.min) || parse(iso(new Date()));
    let fmt, monthFmt, dowFmt;
    try {
      fmt = new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
      monthFmt = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' });
      dowFmt = new Intl.DateTimeFormat(locale, { weekday: 'short' });
    } catch (e) {
      fmt = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
      monthFmt = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' });
      dowFmt = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
    }

    const makeDisplay = (hidden) => {
      const shown = document.createElement('input');
      shown.type = 'text';
      shown.readOnly = true;
      shown.autocomplete = 'off';
      shown.className = hidden.className + ' vstrb-search-date-display';
      shown.id = hidden.id;
      shown.setAttribute('aria-haspopup', 'dialog');
      hidden.removeAttribute('id');
      hidden.removeAttribute('required');
      hidden.type = 'hidden';
      hidden.parentNode.insertBefore(shown, hidden);
      return shown;
    };
    const fromShown = makeDisplay(fromInput);
    const toShown = makeDisplay(toInput);
    const wrap = fromShown.closest('.vstrb-row') || fromShown.parentNode;
    wrap.classList.add('vstrb-search-dates');

    const pop = document.createElement('div');
    pop.className = 'vstrb-datepicker';
    pop.setAttribute('role', 'dialog');
    pop.hidden = true;
    wrap.appendChild(pop);

    let step = 'from'; // which date the next click sets
    let view = new Date(today.getFullYear(), today.getMonth(), 1);
    let hover = null;

    const sync = () => {
      fromShown.value = fromInput.value ? fmt.format(parse(fromInput.value)) : '';
      toShown.value = toInput.value ? fmt.format(parse(toInput.value)) : '';
      fromShown.classList.toggle('is-active', !pop.hidden && step === 'from');
      toShown.classList.toggle('is-active', !pop.hidden && step === 'to');
    };

    const monthGrid = (first) => {
      const box = document.createElement('div');
      box.className = 'vstrb-datepicker-month';
      const title = document.createElement('div');
      title.className = 'vstrb-datepicker-title';
      title.textContent = monthFmt.format(first);
      box.appendChild(title);
      const grid = document.createElement('div');
      grid.className = 'vstrb-datepicker-grid';
      const monday = new Date(2024, 0, 1); // a Monday
      for (let i = 0; i < 7; i++) {
        const h = document.createElement('span');
        h.className = 'vstrb-datepicker-dow';
        h.textContent = dowFmt.format(addDays(monday, i));
        grid.appendChild(h);
      }
      const offset = (first.getDay() + 6) % 7;
      for (let i = 0; i < offset; i++) grid.appendChild(document.createElement('span'));
      const from = fromInput.value;
      const to = toInput.value;
      const end = step === 'to' && from && !to ? hover : to;
      const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
      for (let day = 1; day <= days; day++) {
        const date = new Date(first.getFullYear(), first.getMonth(), day);
        const key = iso(date);
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = String(day);
        btn.dataset.date = key;
        btn.className = 'vstrb-datepicker-day';
        const minDate = step === 'to' && from ? addDays(parse(from), 1) : today;
        if (date < minDate) btn.disabled = true;
        if (key === from) btn.classList.add('is-start');
        if (key === to) btn.classList.add('is-end');
        if (from && end && key > from && key < end) btn.classList.add('is-range');
        if (key === iso(today)) btn.classList.add('is-today');
        btn.setAttribute('aria-label', fmt.format(date));
        grid.appendChild(btn);
      }
      box.appendChild(grid);
      return box;
    };

    const render = () => {
      pop.innerHTML = '';
      const head = document.createElement('div');
      head.className = 'vstrb-datepicker-head';
      const prev = document.createElement('button');
      prev.type = 'button';
      prev.className = 'vstrb-datepicker-nav vstrb-datepicker-prev';
      prev.textContent = '‹';
      prev.setAttribute('aria-label', 'Previous month');
      prev.disabled = view <= new Date(today.getFullYear(), today.getMonth(), 1);
      const next = document.createElement('button');
      next.type = 'button';
      next.className = 'vstrb-datepicker-nav vstrb-datepicker-next';
      next.textContent = '›';
      next.setAttribute('aria-label', 'Next month');
      prev.addEventListener('click', () => { view = new Date(view.getFullYear(), view.getMonth() - 1, 1); render(); });
      next.addEventListener('click', () => { view = new Date(view.getFullYear(), view.getMonth() + 1, 1); render(); });
      head.append(prev, next);
      const months = document.createElement('div');
      months.className = 'vstrb-datepicker-months';
      months.appendChild(monthGrid(view));
      months.appendChild(monthGrid(new Date(view.getFullYear(), view.getMonth() + 1, 1)));
      pop.append(head, months);
      sync();
    };

    const open = (which) => {
      step = which;
      const anchor = parse(which === 'to' && fromInput.value ? fromInput.value : fromInput.value || '');
      if (anchor) view = new Date(anchor.getFullYear(), anchor.getMonth(), 1);
      hover = null;
      pop.hidden = false;
      render();
    };
    const close = () => { pop.hidden = true; hover = null; sync(); };

    const pick = (key) => {
      if (step === 'from') {
        fromInput.value = key;
        if (!toInput.value || toInput.value <= key) toInput.value = '';
        step = 'to';
        hover = null;
        render();
      } else {
        toInput.value = key;
        close();
      }
      [fromInput, toInput].forEach((el) => el.dispatchEvent(new Event('change', { bubbles: true })));
    };

    pop.addEventListener('click', (e) => {
      const btn = e.target.closest('.vstrb-datepicker-day');
      if (btn && !btn.disabled) pick(btn.dataset.date);
    });
    pop.addEventListener('mouseover', (e) => {
      const btn = e.target.closest('.vstrb-datepicker-day');
      if (!btn || step !== 'to' || !fromInput.value || toInput.value) return;
      hover = btn.dataset.date;
      pop.querySelectorAll('.vstrb-datepicker-day').forEach((d) => {
        d.classList.toggle('is-range', d.dataset.date > fromInput.value && d.dataset.date < hover);
      });
    });
    fromShown.addEventListener('click', () => {
      // Re-picking the start discards the old end date.
      toInput.value = '';
      sync();
      open('from');
    });
    toShown.addEventListener('click', () => open(fromInput.value ? 'to' : 'from'));
    [fromShown, toShown].forEach((el) => el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); el.click(); }
    }));
    document.addEventListener('click', (e) => {
      // composedPath() is captured at dispatch, so it still works after render() detached the clicked day.
      if (!pop.hidden && !e.composedPath().includes(wrap)) close();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !pop.hidden) close();
    });
    sync();
  }

  function initSearch(scope = document) {
    const roots = scope.matches?.('.vstrb-search') ? [scope] : scope.querySelectorAll('.vstrb-search');
    roots.forEach((root) => {
      if (root.dataset.searchReady === '1') return;
      root.dataset.searchReady = '1';
      let text = {};
      let bookingAttributes = {};
      try { text = JSON.parse(root.dataset.searchI18n || '{}'); } catch (e) {}
      try { bookingAttributes = JSON.parse(root.dataset.bookingAttributes || '{}'); } catch (e) {}
      let cardOptions = { description: 'short', amenities: false, amenitiesLimit: 6, link: true, selectAction: 'detail' };
      try { cardOptions = { ...cardOptions, ...JSON.parse(root.dataset.cardOptions || '{}') }; } catch (e) {}
      const form = qs(root, '.vstrb-search-form');
      const msg = qs(root, '.vstrb-search-msg');
      const list = qs(root, '.vstrb-search-results');
      const bookingBox = qs(root, '.vstrb-search-booking');
      let searchRequestId = 0;
      const fromInput = qs(root, '.vstrb-search-from');
      const toInput = qs(root, '.vstrb-search-to');
      const currency = root.dataset.currency || 'EUR';
      const initialResults = Math.max(0, Math.min(100, parseInt(root.dataset.initialResults || '3', 10) || 0));
      const money = (value) => `${Number(value).toLocaleString(root.dataset.language || undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 })} ${currency}`;

      initSearchRangePicker(root, fromInput, toInput, root.dataset.language || undefined);

      const searchParams = () => ({
        date_from: fromInput.value,
        date_to: toInput.value,
        adults: Math.max(1, parseInt(qs(root, '.vstrb-search-adults').value, 10) || 1),
        children: 0,
        rooms: Math.max(0, parseInt(qs(root, '.vstrb-search-rooms')?.value || '0', 10) || 0),
        area_min: Math.max(0, parseFloat(qs(root, '.vstrb-search-area')?.value || '0') || 0),
        location: (qs(root, '.vstrb-search-location')?.value || '').trim(),
        amenities: Array.from(root.querySelectorAll('.vstrb-search-amenity:checked')).map((box) => parseInt(box.value, 10)).filter(Boolean)
      });

      const moreToggle = qs(root, '.vstrb-search-more-toggle');
      const morePanel = qs(root, '.vstrb-search-more');
      if (moreToggle && morePanel) {
        moreToggle.addEventListener('click', () => {
          const open = morePanel.hidden;
          morePanel.hidden = !open;
          moreToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      }

      const factIcons = {
        capacity: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="3"></circle><path d="M3 21v-2a6 6 0 0 1 12 0v2M17 5.5a3 3 0 0 1 0 5.8M18 14a4 4 0 0 1 3 3.9V21"></path></svg>',
        children: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="6" r="2.5"></circle><path d="m9 11 3-1 3 1 1 4-2 1v5h-4v-5l-2-1zM9 14l-3 2M15 14l3 2"></path></svg>',
        rooms: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v16M3 10h18M9 10v11"></path><path d="M14 6h3v4"></path></svg>',
        bedrooms: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 20V5M3 15h18v5M21 20V9a2 2 0 0 0-2-2h-5a3 3 0 0 0-3 3v5M3 11h5a3 3 0 0 1 3 3v1"></path></svg>',
        bathrooms: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16v3a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM6 12V6a2 2 0 0 1 4 0M4 20v2M20 20v2"></path></svg>',
        beds: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 20V5M3 15h18v5M21 20V9a2 2 0 0 0-2-2h-5a3 3 0 0 0-3 3v5M3 11h5a3 3 0 0 1 3 3v1"></path></svg>',
        area: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 16-16 2 2L6 22zM13 7l2 2M10 10l2 2M7 13l2 2M4 16l2 2"></path></svg>'
      };

      function renderFacts(target, item) {
        const details = item.details && typeof item.details === 'object' ? item.details : {};
        if (!details.capacity && item.capacity) details.capacity = String(item.capacity);
        const keys = ['capacity', 'children', 'rooms', 'bedrooms', 'bathrooms', 'beds', 'area'];
        const present = keys.filter((key) => details[key] !== undefined && details[key] !== null && String(details[key]) !== '');
        if (!present.length) return;
        const labels = text.unitFacts || {};
        const facts = document.createElement('ul');
        facts.className = 'vstrb-search-card-facts';
        present.forEach((key) => {
          const label = labels[key] || key;
          const value = String(details[key]);
          const fact = document.createElement('li');
          fact.className = 'vstrb-search-card-fact vstrb-search-card-fact-' + key;
          fact.title = label;
          fact.setAttribute('aria-label', `${label}: ${value}`);
          fact.innerHTML = factIcons[key] || '';
          const factValue = document.createElement('span');
          factValue.className = 'vstrb-search-card-fact-value';
          factValue.textContent = value;
          fact.appendChild(factValue);
          facts.appendChild(fact);
        });
        target.appendChild(facts);
      }

      function renderResults(items, params, browseOnly = false) {
        list.innerHTML = '';
        if (!items.length) {
          const empty = document.createElement('p');
          empty.className = 'vstrb-search-empty';
          empty.textContent = text.none || 'No accommodation is available.';
          list.appendChild(empty);
          return;
        }
        items.forEach((item) => {
          const card = document.createElement('article');
          card.className = 'vstrb-search-card';
          const images = Array.isArray(item.images) && item.images.length ? item.images : (item.image ? [{ url: item.image, alt: '' }] : []);
          if (images.length) {
            const media = document.createElement('div');
            media.className = 'vstrb-search-card-media';
            const img = document.createElement('img');
            img.className = 'vstrb-search-card-image';
            img.loading = 'lazy';
            let index = 0;
            const show = (next) => {
              index = (next + images.length) % images.length;
              img.src = images[index].url;
              img.alt = images[index].alt || '';
            };
            show(0);
            media.appendChild(img);
            if (images.length > 1) {
              [['prev', '‹', -1], ['next', '›', 1]].forEach(([name, label, step]) => {
                const nav = document.createElement('button');
                nav.type = 'button';
                nav.className = 'vstrb-search-card-nav vstrb-search-card-' + name;
                nav.textContent = label;
                nav.addEventListener('click', () => show(index + step));
                media.appendChild(nav);
              });
            }
            card.appendChild(media);
          }
          const body = document.createElement('div');
          body.className = 'vstrb-search-card-body';
          const title = document.createElement('h3');
          title.className = 'vstrb-search-card-title';
          if (item.url) {
            const link = document.createElement('a');
            link.href = item.url;
            link.textContent = item.title;
            title.appendChild(link);
          } else {
            title.textContent = item.title;
          }
          body.appendChild(title);
          renderFacts(body, item);
          if (cardOptions.description === 'full' && item.description) {
            const full = document.createElement('div');
            full.className = 'vstrb-search-card-description';
            full.innerHTML = item.description; // sanitized with wp_kses_post on the server
            body.appendChild(full);
          } else if (cardOptions.description !== 'none' && item.excerpt) {
            const excerpt = document.createElement('p');
            excerpt.className = 'vstrb-search-card-excerpt';
            excerpt.textContent = item.excerpt;
            body.appendChild(excerpt);
          }
          if (cardOptions.amenities && Array.isArray(item.amenities) && item.amenities.length) {
            const limit = cardOptions.amenitiesLimit > 0 ? cardOptions.amenitiesLimit : item.amenities.length;
            const amenityList = document.createElement('ul');
            amenityList.className = 'vstrb-search-card-amenities';
            amenityList.setAttribute('aria-label', text.amenities || 'Amenities');
            item.amenities.slice(0, limit).forEach((name) => {
              const li = document.createElement('li');
              li.textContent = name;
              amenityList.appendChild(li);
            });
            if (item.amenities.length > limit) {
              const more = document.createElement('li');
              more.className = 'vstrb-search-card-amenities-more';
              more.textContent = `+${item.amenities.length - limit} ${text.moreAmenities || 'more'}`;
              amenityList.appendChild(more);
            }
            body.appendChild(amenityList);
          }
          if (cardOptions.link && item.url) {
            const detail = document.createElement('a');
            detail.className = 'vstrb-search-card-link';
            detail.href = item.url;
            detail.textContent = text.viewDetails || 'View apartment details';
            body.appendChild(detail);
          }
          const meta = document.createElement('p');
          meta.className = 'vstrb-search-card-meta';
          const metaParts = [];
          if (item.nights) metaParts.push(`${item.nights} ${text.nights || 'nights'}`);
          if (metaParts.some(Boolean)) {
            meta.textContent = metaParts.filter(Boolean).join(' · ');
            body.appendChild(meta);
          }
          if (!browseOnly) {
            const footer = document.createElement('div');
            footer.className = 'vstrb-search-card-footer';
            const price = document.createElement('div');
            price.className = 'vstrb-search-card-price';
            price.innerHTML = '<small></small><strong></strong>';
            price.querySelector('small').textContent = text.perStay || 'Total for the stay';
            price.querySelector('strong').textContent = money(item.total);
            footer.appendChild(price);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'vstrb-btn vstrb-btn-primary vstrb-search-select';
            button.textContent = text.select || 'Select';
            button.addEventListener('click', () => {
              if (cardOptions.selectAction === 'booking') openBooking(item, params, button);
              else if (cardOptions.selectAction === 'page' && item.url) window.location.href = item.url;
              else openDetail(item, params);
            });
            footer.appendChild(button);
            body.appendChild(footer);
          }
          card.appendChild(body);
          list.appendChild(card);
        });
      }

      const detailBox = document.createElement('div');
      detailBox.className = 'vstrb-search-detail';
      detailBox.hidden = true;
      root.insertBefore(detailBox, bookingBox);

      function closeDetail() {
        detailBox.hidden = true;
        detailBox.innerHTML = '';
      }

      // Everything filled in for the apartment: photos, description, amenities and the link to its page.
      function openDetail(item, params) {
        detailBox.innerHTML = '';
        const back = document.createElement('button');
        back.type = 'button';
        back.className = 'vstrb-btn vstrb-search-back';
        back.textContent = text.changeSearch || 'Back to search results';
        back.addEventListener('click', () => {
          closeDetail();
          form.hidden = false;
          list.hidden = false;
        });
        detailBox.appendChild(back);

        const heading = document.createElement('h3');
        heading.className = 'vstrb-search-detail-title';
        heading.textContent = item.title;
        detailBox.appendChild(heading);

        const images = Array.isArray(item.images) && item.images.length ? item.images : (item.image ? [{ url: item.image, alt: '' }] : []);
        if (images.length) {
          const gallery = document.createElement('div');
          gallery.className = 'vstrb-search-detail-gallery';
          const main = document.createElement('img');
          main.className = 'vstrb-search-detail-image';
          const showImage = (index) => {
            main.src = images[index].url;
            main.alt = images[index].alt || '';
            gallery.querySelectorAll('.vstrb-search-detail-thumb').forEach((thumb, i) => thumb.classList.toggle('is-active', i === index));
          };
          gallery.appendChild(main);
          if (images.length > 1) {
            const thumbs = document.createElement('div');
            thumbs.className = 'vstrb-search-detail-thumbs';
            images.forEach((image, index) => {
              const thumb = document.createElement('button');
              thumb.type = 'button';
              thumb.className = 'vstrb-search-detail-thumb';
              const thumbImg = document.createElement('img');
              thumbImg.src = image.url;
              thumbImg.alt = image.alt || '';
              thumbImg.loading = 'lazy';
              thumb.appendChild(thumbImg);
              thumb.addEventListener('click', () => showImage(index));
              thumbs.appendChild(thumb);
            });
            gallery.appendChild(thumbs);
          }
          detailBox.appendChild(gallery);
          showImage(0);
        }

        renderFacts(detailBox, item);
        const meta = document.createElement('p');
        meta.className = 'vstrb-search-card-meta';
        meta.textContent = [params.date_from && params.date_to ? `${params.date_from} → ${params.date_to}` : '', item.nights ? `${item.nights} ${text.nights || 'nights'}` : ''].filter(Boolean).join(' · ');
        detailBox.appendChild(meta);

        if (item.description || item.excerpt) {
          const description = document.createElement('div');
          description.className = 'vstrb-search-detail-description';
          if (item.description) description.innerHTML = item.description; // sanitized with wp_kses_post on the server
          else description.textContent = item.excerpt;
          detailBox.appendChild(description);
        }

        if (Array.isArray(item.amenities) && item.amenities.length) {
          const amenityTitle = document.createElement('h4');
          amenityTitle.textContent = text.amenities || 'Amenities';
          const amenityList = document.createElement('ul');
          amenityList.className = 'vstrb-search-card-amenities';
          item.amenities.forEach((name) => {
            const li = document.createElement('li');
            li.textContent = name;
            amenityList.appendChild(li);
          });
          detailBox.append(amenityTitle, amenityList);
        }

        if (item.url) {
          const pageLink = document.createElement('a');
          pageLink.className = 'vstrb-search-card-link';
          pageLink.href = item.url;
          pageLink.textContent = text.viewDetails || 'View apartment details';
          detailBox.appendChild(pageLink);
        }

        const footer = document.createElement('div');
        footer.className = 'vstrb-search-card-footer';
        const price = document.createElement('div');
        price.className = 'vstrb-search-card-price';
        price.innerHTML = '<small></small><strong></strong>';
        price.querySelector('small').textContent = text.perStay || 'Total for the stay';
        price.querySelector('strong').textContent = money(item.total);
        footer.appendChild(price);
        const book = document.createElement('button');
        book.type = 'button';
        book.className = 'vstrb-btn vstrb-btn-primary vstrb-search-select';
        book.textContent = text.bookApartment || 'Book this apartment';
        book.addEventListener('click', () => openBooking(item, params, book));
        footer.appendChild(book);
        detailBox.appendChild(footer);

        form.hidden = true;
        list.hidden = true;
        detailBox.hidden = false;
        detailBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }

      async function openBooking(item, params, button) {
        button.disabled = true;
        try {
          const res = await api({
            path: '/vstrb/v1/booking-form',
            method: 'POST',
            data: { attributes: { ...bookingAttributes, unit: String(item.unit_id) } }
          });
          if (!res?.html) throw new Error('missing_html');
          bookingBox.innerHTML = res.html;
          const bookingRoot = qs(bookingBox, '.vstrb-booking');
          // The stay is already chosen in the search, so the calendar stays hidden and is not initialised;
          // its date inputs still carry the dates and trigger the price quote.
          bookingRoot.classList.add('vstrb-booking-from-search');
          const bookingInit = initBooking(bookingBox);
          const setValue = (selector, value) => {
            const input = qs(bookingRoot, selector);
            if (!input) return;
            input.value = value;
            input.dispatchEvent(new Event('change', { bubbles: true }));
          };
          setValue('.vstrb-guests', params.adults);
          setValue('.vstrb-children', params.children);
          setValue('.vstrb-date-from', params.date_from);
          setValue('.vstrb-date-to', params.date_to);
          // Search already supplies a complete stay. Quote it immediately instead of
          // waiting for a later change event (which can fire before initBooking has
          // attached its listeners while services are loading).
          quote(bookingRoot);
          // Requote after service loading so mandatory services are included too.
          bookingInit.then(() => quote(bookingRoot));

          const back = document.createElement('button');
          back.type = 'button';
          back.className = 'vstrb-btn vstrb-search-back';
          back.textContent = text.changeSearch || 'Back to search results';
          back.addEventListener('click', () => {
            bookingBox.hidden = true;
            bookingBox.innerHTML = '';
            form.hidden = false;
            list.hidden = false;
          });
          const summary = document.createElement('p');
          summary.className = 'vstrb-search-summary';
          const strong = document.createElement('strong');
          strong.textContent = item.title;
          summary.append(strong, ` · ${params.date_from} → ${params.date_to} · ${item.nights} ${text.nights || 'nights'}`);
          bookingBox.insertBefore(summary, bookingBox.firstChild);
          bookingBox.insertBefore(back, bookingBox.firstChild);
          closeDetail();
          form.hidden = true;
          list.hidden = true;
          bookingBox.hidden = false;
          bookingBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (e) {
          msg.textContent = text.error || 'The search failed. Please try again.';
        } finally {
          button.disabled = false;
        }
      }

      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const params = searchParams();
        if (!params.date_from || !params.date_to || params.date_to <= params.date_from) {
          msg.textContent = text.selectDates || 'Select dates.';
          return;
        }
        msg.textContent = text.searching || 'Searching…';
        list.innerHTML = '';
        const requestId = ++searchRequestId;
        try {
          const res = await api({
            path: '/vstrb/v1/search',
            method: 'POST',
            data: { ...params, currency, locale: root.dataset.language || '', units: (root.dataset.units || '').split(',').filter(Boolean).map(Number) }
          });
          if (requestId === searchRequestId) {
            msg.textContent = '';
            renderResults(res?.results || [], params);
          }
        } catch (err) {
          if (requestId === searchRequestId) msg.textContent = text.error || 'The search failed. Please try again.';
        }
      });

      if (initialResults > 0) {
        const browseRequestId = ++searchRequestId;
        api({
          path: '/vstrb/v1/search',
          method: 'POST',
          data: { browse: true, limit: initialResults, currency, locale: root.dataset.language || '', units: (root.dataset.units || '').split(',').filter(Boolean).map(Number) }
        }).then((res) => {
          if (browseRequestId === searchRequestId) renderResults(res?.results || [], null, true);
        }).catch(() => {
          // Keep the search form usable if the initial accommodation list cannot load.
        });
      }
    });
  }

  window.VSTRBFrontend = { initBooking, initCalendar, initCountrySelect, initSearch };

  const init = () => {
    initGuestRegistrationForms();
    initBillingForms();
    initStaffTaskCalendars();
    initCountrySelect(document);
    initBooking();
    initCalendar();
    initSearch();
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
