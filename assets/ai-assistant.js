(function () {
	'use strict';
	if (typeof VSTRBAIAssistant === 'undefined') return;
	var cfg = VSTRBAIAssistant, t = cfg.i18n;

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text !== undefined) n.textContent = text;
		return n;
	}

	function init(root) {
		var toggle = root.querySelector('.vstrb-aichat__toggle');
		var panel = root.querySelector('.vstrb-aichat__panel');
		var log = root.querySelector('.vstrb-aichat__log');
		var form = root.querySelector('.vstrb-aichat__form');
		var input = form.elements.q;
		var button = form.querySelector('button');
		var history = [];

		toggle.addEventListener('click', function () {
			var open = panel.hidden;
			panel.hidden = !open;
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open) input.focus();
		});

		function add(role, text, cls) {
			var box = el('div', 'vstrb-aichat__msg vstrb-aichat__msg--' + role + (cls ? ' ' + cls : ''));
			box.appendChild(el('div', 'vstrb-aichat__meta', role === 'a' ? t.assistant : t.visitor));
			box.appendChild(el('div', 'vstrb-aichat__body', text));
			log.appendChild(box);
			log.scrollTop = log.scrollHeight;
			return box;
		}

		function fallback(forwarded) {
			var contact = root.dataset.contact || '';
			return t.noAnswer + ' ' + (forwarded ? t.forwarded + ' ' : '') + (contact ? t.contactHostWith.replace('%s', contact) : t.contactHost);
		}

		function askEmail(id, token) {
			var box = el('div', 'vstrb-aichat__msg vstrb-aichat__msg--a');
			box.appendChild(el('div', 'vstrb-aichat__meta', t.assistant));
			var body = el('form', 'vstrb-aichat__body vstrb-aichat__email');
			body.appendChild(el('div', '', t.emailPrompt));
			var field = el('input');
			field.type = 'email';
			field.required = true;
			field.autocomplete = 'email';
			field.placeholder = t.emailPlaceholder;
			var send = el('button', '', t.emailSend);
			send.type = 'submit';
			body.appendChild(field);
			body.appendChild(send);
			body.addEventListener('submit', function (e) {
				e.preventDefault();
				send.disabled = true;
				fetch(cfg.notifyEndpoint, {
					method: 'POST',
					credentials: 'omit',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({ id: id, token: token, email: field.value.trim() })
				})
					.then(function (r) { return r.ok; })
					.then(function (ok) {
						if (ok) { body.textContent = t.emailThanks; return; }
						send.disabled = false;
						field.setCustomValidity(t.emailError);
						field.reportValidity();
						field.setCustomValidity('');
					})
					.catch(function () { send.disabled = false; });
			});
			box.appendChild(body);
			log.appendChild(box);
			log.scrollTop = log.scrollHeight;
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var q = input.value.trim();
			if (!q) return;
			add('v', q);
			input.value = '';
			button.disabled = true;
			var pending = add('a', t.thinking, 'vstrb-aichat__msg--pending');
			fetch(cfg.endpoint, {
				method: 'POST',
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ unit_id: parseInt(root.dataset.unit, 10), lang: root.dataset.lang, message: q, history: history.slice(-6) })
			})
				.then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
				.then(function (res) {
					var text;
					if (!res.ok) text = (res.d && res.d.message) || t.error;
					else text = res.d.ok ? res.d.answer : fallback(!!res.d.forwarded);
					pending.remove();
					add('a', text);
					if (res.ok && !res.d.ok && res.d.forwarded && res.d.question_id) askEmail(res.d.question_id, res.d.token);
					history.push({ r: 'v', t: q });
					history.push({ r: 'a', t: text });
				})
				.catch(function () { pending.remove(); add('a', t.error); })
				.then(function () { button.disabled = false; input.focus(); });
		});
	}

	Array.prototype.forEach.call(document.querySelectorAll('.vstrb-aichat'), init);
})();
