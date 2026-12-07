(function () {
  function loadStyles() {
    const urls = window.VSTRBLazyBooking?.styles || [];
    const inlineCss = window.VSTRBLazyBooking?.inlineCss || '';
    if (inlineCss && !document.getElementById('vstrb-lazy-booking-inline-css')) {
      const style = document.createElement('style');
      style.id = 'vstrb-lazy-booking-inline-css';
      style.textContent = inlineCss;
      document.head.appendChild(style);
    }
    return Promise.all(urls.map(url => new Promise(resolve => {
      const existing = Array.from(document.styleSheets).some(sheet => sheet.href === url);
      if (existing) return resolve();
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = url;
      link.onload = link.onerror = resolve;
      document.head.appendChild(link);
    })));
  }

  function load(root) {
    if (root.dataset.loading === '1' || root.dataset.loaded === '1') return;
    root.dataset.loading = '1';
    root.dataset.error = '0';
    const button = root.querySelector('.vstrb-lazy-booking-load');
    const status = root.querySelector('.vstrb-lazy-booking-status');
    if (button) button.disabled = true;
    if (status) status.textContent = window.VSTRBLazyBooking?.loading || 'Loading booking form…';

    let attributes;
    try {
      attributes = JSON.parse(root.dataset.attributes || '{}');
    } catch (e) {
      attributes = {};
    }

    loadStyles().then(() => fetch(window.VSTRBLazyBooking?.endpoint || '', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-cache' },
      body: JSON.stringify({ attributes })
    }))
      .then(response => response.ok ? response.json() : Promise.reject(response))
      .then(data => {
        if (!data.html) throw new Error('Missing booking form HTML');
        root.innerHTML = data.html;
        root.dataset.loading = '0';
        root.dataset.loaded = '1';
        window.VSTRBFrontend?.initBooking(root);
        window.VSTRBFrontend?.initCalendar(root);
      })
      .catch(() => {
        root.dataset.loading = '0';
        root.dataset.error = '1';
        if (button) button.disabled = false;
        if (status) status.textContent = window.VSTRBLazyBooking?.error || 'The booking form could not be loaded. Please try again.';
      });
  }

  function init() {
    document.querySelectorAll('[data-vstrb-lazy-booking]').forEach(root => {
      root.querySelector('.vstrb-lazy-booking-load')?.addEventListener('click', () => load(root));
      if ('IntersectionObserver' in window) {
        new IntersectionObserver((entries, observer) => {
          entries.forEach(entry => {
            if (entry.isIntersecting) {
              observer.unobserve(root);
              load(root);
            }
          });
        }, { rootMargin: '300px 0px' }).observe(root);
      } else {
        load(root);
      }
    });
  }

  // Picking dates in a standalone calendar loads the booking form right away.
  document.addEventListener('vstrb:dates-selected', () => {
    document.querySelectorAll('[data-vstrb-lazy-booking]').forEach(load);
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
