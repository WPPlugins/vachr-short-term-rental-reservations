(function () {
	'use strict';

	var box, img, caption, items = [], index = 0, lastFocus;

	function build() {
		box = document.createElement('div');
		box.className = 'vstrb-lightbox';
		box.hidden = true;
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.innerHTML = '<button type="button" class="vstrb-lightbox__close" aria-label="Close">&times;</button>' +
			'<button type="button" class="vstrb-lightbox__prev" aria-label="Previous">&#8249;</button>' +
			'<img class="vstrb-lightbox__img" alt="">' +
			'<button type="button" class="vstrb-lightbox__next" aria-label="Next">&#8250;</button>' +
			'<p class="vstrb-lightbox__caption"></p>';
		document.body.appendChild(box);
		img = box.querySelector('img');
		caption = box.querySelector('p');
		box.addEventListener('click', function (e) {
			if (e.target.closest('.vstrb-lightbox__prev')) { show(index - 1); }
			else if (e.target.closest('.vstrb-lightbox__next')) { show(index + 1); }
			else if (e.target !== img && e.target !== caption) { close(); }
		});
		document.addEventListener('keydown', function (e) {
			if (box.hidden) { return; }
			if (e.key === 'Escape') { close(); }
			else if (e.key === 'ArrowLeft') { show(index - 1); }
			else if (e.key === 'ArrowRight') { show(index + 1); }
		});
	}

	function show(i) {
		index = (i + items.length) % items.length;
		var a = items[index];
		var thumb = a.querySelector('img');
		img.src = a.getAttribute('href');
		img.alt = thumb ? thumb.alt : '';
		caption.textContent = a.getAttribute('data-caption') || '';
		caption.hidden = !caption.textContent;
		var multi = items.length > 1;
		box.querySelector('.vstrb-lightbox__prev').hidden = !multi;
		box.querySelector('.vstrb-lightbox__next').hidden = !multi;
	}

	function close() {
		box.hidden = true;
		img.removeAttribute('src');
		document.documentElement.style.overflow = '';
		if (lastFocus) { lastFocus.focus(); }
	}

	document.addEventListener('click', function (e) {
		var arrow = e.target.closest('.vstrb-unit-gallery__arrow');
		if (arrow) {
			var carousel = arrow.closest('.vstrb-unit-gallery');
			var track = carousel && carousel.querySelector('.vstrb-unit-gallery__track');
			var firstItem = track && track.querySelector('.vstrb-unit-gallery__item');
			if (track && firstItem) {
				var distance = firstItem.getBoundingClientRect().width + 10;
				track.scrollBy({ left: arrow.classList.contains('vstrb-unit-gallery__arrow--next') ? distance : -distance, behavior: 'smooth' });
			}
			return;
		}
		var a = e.target.closest('.vstrb-unit-gallery__item[data-link="lightbox"] a');
		if (!a) { return; }
		e.preventDefault();
		if (!box) { build(); }
		var gallery = a.closest('.vstrb-unit-gallery');
		items = Array.prototype.slice.call(gallery.querySelectorAll('.vstrb-unit-gallery__item[data-link="lightbox"] a'));
		lastFocus = a;
		show(items.indexOf(a));
		box.hidden = false;
		document.documentElement.style.overflow = 'hidden';
		box.querySelector('.vstrb-lightbox__close').focus();
	});
})();
