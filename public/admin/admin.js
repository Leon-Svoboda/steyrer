/* Steyrer Bau – Dashboard: Lösch-Bestätigung, Zeile kopieren, geöffnete Anfrage anspringen. */
(function () {
  'use strict';

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;
    if (!window.confirm(form.getAttribute('data-confirm'))) {
      e.preventDefault();
      return;
    }
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
  });

  document.addEventListener('click', function (e) {
    var btn = e.target instanceof Element ? e.target.closest('[data-copy]') : null;
    if (!btn) return;
    var src = document.getElementById(btn.getAttribute('data-copy'));
    if (!src) return;
    var text = src.textContent || '';
    var done = function () {
      var alt = btn.textContent;
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = alt; }, 2000);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () { selectText(src); });
    } else {
      selectText(src);
    }
  });

  function selectText(el) {
    var range = document.createRange();
    range.selectNodeContents(el);
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  }

  // Per Anker verlinkte Anfrage öffnen (z. B. nach Zurück-Navigation)
  function openFromHash() {
    var m = /^#(anfrage-\d+)$/.exec(location.hash);
    if (!m) return;
    var el = document.getElementById(m[1]);
    if (el && el.tagName === 'DETAILS') el.open = true;
  }
  openFromHash();
  window.addEventListener('hashchange', openFromHash);
})();
