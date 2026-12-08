/* Steyrer Bau: E-Mail-Kontakte sammeln
   (A) Exit-Fenster (modal) und (B) ruhiger Hinweis während des Besuchs (nicht-modal).
   Angebot in beiden: die Sanierungs-Checkliste. Testmodus: ?popup=exit bzw. ?popup=slide */
(function () {
  'use strict';

  var doc = document;
  var body = doc.body;
  if (!body || !window.fetch) return;

  var CHECKLISTE = '/sanierungs-checkliste/';
  var DAY = 24 * 60 * 60 * 1000;
  var K_KONTAKT = 'sb_kontakt';
  var K_EXIT = 'sb_exit_ts';
  var K_EXIT_SESSION = 'sb_exit_sitzung';
  var K_SLIDE = 'sb_slide';
  var K_SLIDE_CLOSED = 'sb_slide_closed';

  var testMode = '';
  try { testMode = new URLSearchParams(window.location.search).get('popup') || ''; } catch (e) { /* alt */ }
  if (testMode !== 'exit' && testMode !== 'slide') testMode = '';

  /* Wer gerade eine Anfrage geschickt hat (Danke-Seite), bekommt danach keine Popups mehr */
  var K_ANFRAGE = 'sb_anfrage_gesendet';
  if (/^\/danke\/?$/.test(window.location.pathname)) {
    try { window.localStorage.setItem(K_ANFRAGE, String(Date.now())); } catch (e) { /* privat-modus */ }
  }

  if (!testMode && body.dataset.popups !== 'ja') return;

  window.dataLayer = window.dataLayer || [];

  /* ---------- Hilfen ---------- */
  function now() { return Date.now(); }
  function elapsed() { return window.performance && performance.now ? performance.now() : now() - startTs; }
  var startTs = now();

  function lsGet(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* privat-modus */ } }
  function ssGet(k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } }
  function ssSet(k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) { /* privat-modus */ } }
  function within(k, ms) { var t = parseInt(lsGet(k) || '', 10); return !!t && now() - t < ms; }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function isLocalPreview() {
    var h = window.location.hostname;
    return window.location.protocol === 'file:' || h === 'localhost' || h === '127.0.0.1' || h === '';
  }

  /* Statische Vorschau ohne PHP (build.py --statisch, z. B. Vercel): kein /api/, also nichts senden */
  var STATISCH = doc.documentElement.hasAttribute('data-statisch');

  function reducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function phone() {
    var a = doc.querySelector('a.header__phone') || doc.querySelector('a[href^="tel:"]');
    if (!a) return null;
    return { href: a.getAttribute('href'), text: (a.textContent || '').replace(/\s+/g, ' ').trim() };
  }

  function phoneHtml(lead) {
    var p = phone();
    if (!p) return '';
    return esc(lead) + ' <a class="sb-phone" href="' + esc(p.href) + '">' + esc(p.text) + '</a>';
  }

  function herkunft() {
    /* Kampagnen-Kennungen nur mit Einwilligung (anfrage.js speichert sie auch nur dann) */
    if (lsGet('steyrer_consent') !== 'granted') return {};
    try {
      var o = JSON.parse(lsGet('sb_herkunft') || 'null');
      if (!o) return {};
      if (o.expires && o.expires < now()) return {};
      return o.data || o;
    } catch (e) { return {}; }
  }

  function track(variante, typ) {
    if (testMode) return;
    try {
      if (!STATISCH && navigator.sendBeacon) navigator.sendBeacon('/api/event.php', new URLSearchParams({ variante: variante, typ: typ }));
    } catch (e) { /* egal */ }
    window.dataLayer.push({ event: typ === 'view' ? 'popup_view' : 'popup_close', popup: variante });
  }

  var X_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5 5 19" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" fill="none"/></svg>';
  var TIPPS_TEXT = 'Ja, schicken Sie mir gelegentlich Tipps zu Sanierung, Förderungen und Pflege per E-Mail. Abmeldung jederzeit möglich.';

  /* Ansage für Bildschirmleser (bleibt im DOM, damit sie zuverlässig gelesen wird) */
  var live = doc.createElement('div');
  live.className = 'sb-live visually-hidden';
  live.setAttribute('aria-live', 'polite');
  live.setAttribute('role', 'status');
  body.appendChild(live);
  function announce(text) {
    live.textContent = '';
    window.setTimeout(function () { live.textContent = text; }, 120);
  }

  /* ---------- Sperren ---------- */
  var formUsed = false;
  function markForm(e) { if (e.target && e.target.closest && e.target.closest('form[data-anfrage]')) formUsed = true; }
  doc.addEventListener('input', markForm, true);
  doc.addEventListener('change', markForm, true);

  var openVariant = '';

  function otherPopupOpen() {
    if (openVariant) return true;
    var m = doc.querySelectorAll('[aria-modal="true"]');
    for (var i = 0; i < m.length; i++) { if (m[i].offsetParent !== null || m[i].getClientRects().length) return true; }
    var c = doc.querySelector('.consent');
    if (c && !c.hidden && c.getClientRects().length) return true;
    return false;
  }

  function baseAllowed() {
    if (body.dataset.popups !== 'ja') return false;
    if (lsGet(K_KONTAKT) === 'eingetragen') return false;
    if (within(K_ANFRAGE, 90 * DAY)) return false;
    if (formUsed) return false;
    if (body.classList.contains('menu-open')) return false;
    if (otherPopupOpen()) return false;
    return true;
  }
  function exitAllowed() { return baseAllowed() && !within(K_EXIT, 7 * DAY); }
  function slideAllowed() {
    /* bei sehr niedriger Fensterhöhe (Handy quer, 200 % Zoom) würde der Hinweis den Großteil der Seite verdecken */
    if (window.innerHeight < 520) return false;
    return baseAllowed() && !ssGet(K_SLIDE) && !ssGet(K_EXIT_SESSION) && !within(K_SLIDE_CLOSED, 3 * DAY);
  }

  /* ---------- Formular (für beide Fenster) ---------- */
  function validEmail(v) { return /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)*\.[^\s@.]{2,}$/.test(v); }

  function wireForm(opts) {
    /* opts: root, form, variante, shownAt(fn), done(fn(email, tipps)) */
    var form = opts.form;
    var input = form.querySelector('input[type="email"]');
    var err = form.querySelector('.sb-error');
    var fail = form.querySelector('.sb-fail');
    var btn = form.querySelector('button[type="submit"]');
    var tipps = form.querySelector('input[name="tipps"]');
    var btnText = btn.textContent;
    var busy = false;

    function setError(msg) {
      err.textContent = msg || '';
      if (msg) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
    }
    input.addEventListener('input', function () { if (input.getAttribute('aria-invalid')) setError(''); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (busy) return;
      fail.textContent = '';
      var email = input.value.trim();
      if (!email) { setError('Bitte geben Sie Ihre E-Mail-Adresse ein.'); input.focus(); return; }
      if (!validEmail(email)) { setError('Diese E-Mail-Adresse scheint unvollständig. Bitte prüfen Sie sie, zum Beispiel: name@beispiel.at'); input.focus(); return; }
      setError('');

      /* Statische Vorschau: Adresse nicht senden, keinen Versand vortäuschen, die Checkliste gleich direkt anbieten */
      if (STATISCH) { opts.done(email, 'nein', CHECKLISTE, true); return; }

      var fd = new FormData();
      var h = herkunft();
      fd.append('email', email);
      fd.append('tipps', tipps && tipps.checked ? '1' : '0');
      fd.append('quelle', opts.variante);
      fd.append('seite', window.location.pathname);
      fd.append('website', (form.querySelector('input[name="website"]') || {}).value || '');
      fd.append('ts', String(opts.shownAt()));
      if (testMode) fd.append('test', '1');
      ['utm_source', 'utm_medium', 'utm_campaign', 'gclid'].forEach(function (k) { if (h[k]) fd.append(k, String(h[k]).slice(0, 300)); });

      busy = true;
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = 'Wird gesendet …';

      function reset() { busy = false; btn.disabled = false; btn.removeAttribute('aria-busy'); btn.textContent = btnText; }
      function success(data) {
        if (!testMode) lsSet(K_KONTAKT, 'eingetragen');
        if (!testMode) window.dataLayer.push({ event: 'generate_lead_email', popup: opts.variante });
        var t = data && data.tipps ? data.tipps : (tipps && tipps.checked ? 'unbestaetigt' : 'nein');
        var link = data && typeof data.checkliste === 'string' && data.checkliste.charAt(0) === '/' ? data.checkliste : CHECKLISTE;
        opts.done(email, t, link);
      }
      function failed(msg) {
        reset();
        fail.innerHTML = esc(msg || 'Das hat leider nicht geklappt. Bitte versuchen Sie es in ein paar Minuten noch einmal.') +
          (phone() ? ' ' + phoneHtml('Oder rufen Sie uns einfach an:') : '');
      }

      fetch('/api/kontakt.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (res) {
          return res.text().then(function (txt) {
            var data = null;
            try { data = JSON.parse(txt); } catch (x) { data = null; }
            return { res: res, data: data };
          });
        })
        .then(function (r) {
          if (r.data && r.data.ok === true) return success(r.data);
          if (r.data && r.data.ok === false) return failed(r.data.error);
          if (isLocalPreview()) return success({ demo: true });
          failed();
        })
        .catch(function () {
          if (isLocalPreview()) return success({ demo: true });
          failed('Die Verbindung hat nicht geklappt. Bitte prüfen Sie Ihre Internetverbindung und versuchen Sie es noch einmal.');
        });
    });
  }

  function formHtml(prefix, o) {
    /* o: label, button, buttonClass, checkClass */
    return '' +
      '<form class="' + prefix + '__form" novalidate>' +
        '<div class="sb-field">' +
          '<label class="sb-label" for="' + prefix + '-email">Ihre E-Mail-Adresse</label>' +
          (o.row ? '<div class="' + prefix + '__row">' : '') +
          '<input class="sb-input" id="' + prefix + '-email" name="email" type="email" autocomplete="email" inputmode="email" ' +
            'autocapitalize="off" spellcheck="false" required aria-describedby="' + prefix + '-email-err">' +
          (o.row ? '<button type="submit" class="btn">' + o.button + '</button></div>' : '') +
          '<p class="sb-error" id="' + prefix + '-email-err"></p>' +
        '</div>' +
        '<div class="sb-hp" aria-hidden="true"><label for="' + prefix + '-website">Website</label>' +
          '<input id="' + prefix + '-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>' +
        '<label class="sb-check"><input type="checkbox" name="tipps" value="1"><span>' + TIPPS_TEXT + '</span></label>' +
        (o.row ? '' : '<button type="submit" class="btn btn--lg ' + prefix + '__submit">' + o.button + '</button>') +
        '<p class="sb-note">Ihre Adresse verwenden wir nur dafür. <a href="/datenschutz/">Datenschutz</a></p>' +
        '<p class="sb-fail" role="alert"></p>' +
      '</form>';
  }

  function doneHtml(prefix, email, tipps, link, statisch) {
    return '' +
      '<div class="sb-done">' +
        '<h2 class="sb-done__title" id="' + prefix + '-title" tabindex="-1">' + (statisch ? 'Ihre Checkliste' : 'Danke!') + '</h2>' +
        (statisch
          ? '<p class="sb-done__mail">Diese Vorschau der Website verschickt noch keine E-Mails. Öffnen Sie die Checkliste einfach gleich hier.</p>'
          : '<p class="sb-done__mail">Die Checkliste ist unterwegs an <strong>' + esc(email) + '</strong>.</p>') +
        '<a class="btn' + (prefix === 'sb-pop' ? ' btn--lg' : '') + '" href="' + esc(link) + '">Checkliste jetzt öffnen</a>' +
        (tipps === 'unbestaetigt' ? '<p class="sb-done__tipps">Bitte bestätigen Sie noch den Link in der E-Mail.</p>' : '') +
        (phone() ? '<p>' + phoneHtml('Lieber gleich persönlich sprechen?') + '</p>' : '') +
      '</div>';
  }

  /* ---------- (A) Exit-Fenster ---------- */
  var exitEl = null;
  var exitShownAt = 0;
  var exitSubmitted = false;
  var lastFocus = null;
  var inertList = [];

  function paperHtml() {
    var parts = [
      ['Vor dem Start', ['86%', '72%', '64%']],
      ['10 Fragen an jeden Handwerksbetrieb', ['90%', '78%', '84%']],
      ['Die richtige Reihenfolge der Arbeiten', ['70%', '88%', '62%']],
      ['Übergabe und Abnahme', ['80%', '66%']]
    ];
    var h = '<div class="sb-paper" aria-hidden="true"><div class="sb-paper__sheet">' +
      '<span class="sb-paper__brand">Steyrer Bau</span>' +
      '<span class="sb-paper__title">Sanierungs-Checkliste</span>' +
      '<span class="sb-paper__sub">Zwei Seiten zum Ausdrucken</span>';
    parts.forEach(function (p) {
      h += '<div class="sb-paper__part"><span class="sb-paper__h">' + esc(p[0]) + '</span><ul class="sb-paper__rows">';
      p[1].forEach(function (w) { h += '<li style="--w:' + w + '"></li>'; });
      h += '</ul></div>';
    });
    return h + '<span class="sb-paper__foot">Seite 1 von 2</span></div></div>';
  }

  function buildExit() {
    var el = doc.createElement('div');
    el.className = 'sb-pop';
    el.hidden = true;
    el.innerHTML = '' +
      '<div class="sb-pop__dialog" role="dialog" aria-modal="true" aria-labelledby="sb-pop-title" aria-describedby="sb-pop-text">' +
        '<button type="button" class="sb-pop__close" aria-label="Schließen" data-sb-close>' + X_ICON + '</button>' +
        '<div class="sb-pop__scroll"><div class="sb-pop__grid">' +
          '<div class="sb-pop__preview">' + paperHtml() + '</div>' +
          '<div class="sb-pop__main">' +
            '<h2 class="sb-pop__title" id="sb-pop-title">Bevor Sie gehen: Ihre Sanierungs-Checkliste</h2>' +
            '<p class="sb-pop__text" id="sb-pop-text">Zwei Seiten zum Ausdrucken: die richtige Reihenfolge der Arbeiten, 10 Fragen an jeden Handwerksbetrieb und worauf Sie bei der Übergabe achten.</p>' +
            formHtml('sb-pop', { button: 'Checkliste zusenden' }) +
            '<div class="sb-pop__actions"><button type="button" class="sb-textbtn" data-sb-close>Nein danke</button></div>' +
            (phone() ? '<p class="sb-pop__call">' + phoneHtml('Lieber gleich persönlich sprechen?') + '</p>' : '') +
          '</div>' +
        '</div></div>' +
      '</div>';
    body.appendChild(el);

    var dialog = el.querySelector('.sb-pop__dialog');
    /* Hintergrund schließt nur, wenn dort gedrückt UND losgelassen wurde
       (sonst schließt z. B. Text markieren im Feld mit Loslassen daneben das Fenster) */
    var downOnBackdrop = false;
    el.addEventListener('pointerdown', function (e) { downOnBackdrop = e.target === el; });
    el.addEventListener('click', function (e) {
      if (e.target === el) { if (downOnBackdrop) closeExit(); }
      else if (e.target.closest('[data-sb-close]')) closeExit();
      downOnBackdrop = false;
    });
    /* auf Dokumentebene: Esc wirkt auch, wenn nach einem Klick auf Text im Fenster der Fokus auf <body> liegt */
    doc.addEventListener('keydown', function (e) {
      if (openVariant !== 'exit') return;
      if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); closeExit(); return; }
      if (e.key !== 'Tab') return;
      var f = focusables(dialog);
      if (!f.length) { e.preventDefault(); return; }
      var first = f[0], last = f[f.length - 1];
      if (e.shiftKey && (doc.activeElement === first || !dialog.contains(doc.activeElement))) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && (doc.activeElement === last || !dialog.contains(doc.activeElement))) { e.preventDefault(); first.focus(); }
    });
    /* Fokus darf den Dialog nicht verlassen (z. B. per Klick neben das Fenster) */
    doc.addEventListener('focusin', function (e) {
      if (openVariant === 'exit' && !dialog.contains(e.target)) {
        var f = focusables(dialog);
        if (f.length) f[0].focus();
      }
    });

    wireForm({
      form: el.querySelector('form'),
      variante: 'exit',
      shownAt: function () { return exitShownAt; },
      done: function (email, tipps, link, statisch) {
        exitSubmitted = true;
        var main = el.querySelector('.sb-pop__main');
        main.innerHTML = doneHtml('sb-pop', email, tipps, link, statisch) +
          '<div class="sb-pop__actions"><button type="button" class="sb-textbtn" data-sb-close>Zurück zur Seite</button></div>';
        dialog.removeAttribute('aria-describedby');
        var t = main.querySelector('.sb-done__title');
        if (t) t.focus();
        announce(statisch ? 'Diese Vorschau verschickt keine E-Mails. Die Checkliste können Sie direkt öffnen.' : 'Danke! Die Checkliste ist unterwegs an ' + email + '.');
      }
    });
    return el;
  }

  function focusables(root) {
    var sel = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]):not([tabindex="-1"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return Array.prototype.filter.call(root.querySelectorAll(sel), function (n) {
      return n.getClientRects().length > 0 && !n.closest('.sb-hp');
    });
  }

  function setInert(on) {
    if (on) {
      inertList = [];
      Array.prototype.forEach.call(body.children, function (c) {
        if (c === exitEl || c === live || c.tagName === 'SCRIPT') return;
        if (!c.hasAttribute('inert')) { c.setAttribute('inert', ''); inertList.push(c); }
      });
    } else {
      inertList.forEach(function (c) { c.removeAttribute('inert'); });
      inertList = [];
    }
  }

  function showExit(force) {
    if (!force && !exitAllowed()) return false;
    if (!exitEl) exitEl = buildExit();
    lastFocus = doc.activeElement;
    openVariant = 'exit';
    exitShownAt = now();
    if (!force) { lsSet(K_EXIT, String(exitShownAt)); ssSet(K_EXIT_SESSION, '1'); }

    var sbw = window.innerWidth - doc.documentElement.clientWidth;
    doc.documentElement.classList.add('sb-pop-offen');
    if (sbw > 0) body.style.paddingRight = sbw + 'px';
    exitEl.hidden = false;
    setInert(true);
    var input = exitEl.querySelector('input[type="email"]');
    if (input) input.focus({ preventScroll: true });
    if (reducedMotion()) exitEl.classList.add('is-in');
    else window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { exitEl.classList.add('is-in'); }); });
    track('exit', 'view');
    stopExitWatch();
    return true;
  }

  function closeExit() {
    if (!exitEl || openVariant !== 'exit') return;
    openVariant = '';
    exitEl.classList.remove('is-in');
    setInert(false);
    var finish = function () {
      exitEl.hidden = true;
      doc.documentElement.classList.remove('sb-pop-offen');
      body.style.paddingRight = '';
    };
    if (reducedMotion()) finish(); else window.setTimeout(finish, 180);
    if (lastFocus && lastFocus !== body && lastFocus.focus && doc.contains(lastFocus)) {
      try { lastFocus.focus({ preventScroll: true }); } catch (e) { lastFocus.focus(); }
    }
    if (!exitSubmitted) track('exit', 'close');
  }

  /* Auslöser Exit: Desktop = Maus verlässt das Fenster nach oben; mobil = schnelles Hochscrollen */
  var exitWatching = false;
  var scrollSamples = [];
  var maxDepth = 0;

  function depth() {
    var de = doc.documentElement;
    var h = Math.max(de.scrollHeight, body.scrollHeight);
    if (!h) return 0;
    return Math.min(1, (window.scrollY + window.innerHeight) / h);
  }

  function onMouseOut(e) {
    if (e.relatedTarget || e.toElement) return;
    if (e.clientY > 0) return;
    if (elapsed() < 8000) return;
    showExit(false);
  }

  /* nur echtes Wischen zählt (kein Sprung über Anker-Links, kein sanftes Scrollen per Skript) */
  var lastSwipe = 0;
  function onTouchMove() { lastSwipe = now(); }

  function onExitScroll() {
    var t = now();
    var y = window.scrollY;
    if (t - lastSwipe > 1200) { scrollSamples = []; return; }
    scrollSamples.push({ t: t, y: y });
    while (scrollSamples.length && t - scrollSamples[0].t > 350) scrollSamples.shift();
    if (maxDepth < 0.4 || elapsed() < 15000) return;
    var top = 0;
    for (var i = 0; i < scrollSamples.length; i++) if (scrollSamples[i].y > top) top = scrollSamples[i].y;
    if (top - y >= 120) { scrollSamples = []; showExit(false); }
  }

  var finePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;
  var coarsePointer = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;

  function startExitWatch() {
    if (exitWatching) return;
    exitWatching = true;
    if (finePointer) doc.addEventListener('mouseout', onMouseOut);
    if (coarsePointer) {
      window.addEventListener('touchmove', onTouchMove, { passive: true });
      window.addEventListener('scroll', onExitScroll, { passive: true });
    }
  }
  function stopExitWatch() {
    exitWatching = false;
    doc.removeEventListener('mouseout', onMouseOut);
    window.removeEventListener('touchmove', onTouchMove);
    window.removeEventListener('scroll', onExitScroll);
  }

  /* ---------- (B) Hinweis während des Besuchs ---------- */
  var slideEl = null;
  var slideShownAt = 0;
  var slideSubmitted = false;

  function buildSlide() {
    var el = doc.createElement('aside');
    el.className = 'sb-slide';
    el.hidden = true;
    el.setAttribute('aria-labelledby', 'sb-slide-title');
    el.innerHTML = '' +
      '<button type="button" class="sb-slide__close" aria-label="Schließen" data-sb-close>' + X_ICON + '</button>' +
      '<h2 class="sb-slide__title" id="sb-slide-title">Umbau geplant?</h2>' +
      '<p class="sb-slide__text"><span class="sb-slide__lang">Unsere Sanierungs-Checkliste zeigt auf zwei Seiten die richtige Reihenfolge der Arbeiten und 10 Fragen an jeden Handwerksbetrieb.</span>' +
        '<span class="sb-slide__kurz">Unsere Sanierungs-Checkliste per E-Mail: zwei Seiten zum Ausdrucken.</span></p>' +
      /* Handy: zuerst nur ein schmaler Hinweis; das Formular öffnet sich erst auf Wunsch */
      '<button type="button" class="btn sb-slide__oeffnen" aria-expanded="false" aria-controls="sb-slide-formbox">Checkliste anfordern</button>' +
      '<div class="sb-slide__formbox" id="sb-slide-formbox">' + formHtml('sb-slide', { button: 'Zusenden', row: true }) + '</div>';
    el.classList.add('is-kompakt');

    var main = doc.querySelector('main');
    if (main && main.parentNode) main.parentNode.insertBefore(el, main.nextSibling);
    else body.appendChild(el);

    el.addEventListener('click', function (e) {
      if (e.target.closest('[data-sb-close]')) { closeSlide(); return; }
      var auf = e.target.closest('.sb-slide__oeffnen');
      if (auf) {
        el.classList.remove('is-kompakt');
        auf.setAttribute('aria-expanded', 'true');
        var f = el.querySelector('input[type="email"]');
        if (f) { try { f.focus({ preventScroll: true }); } catch (err) { f.focus(); } }
      }
    });
    el.addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); closeSlide(); } });

    wireForm({
      form: el.querySelector('form'),
      variante: 'slide',
      shownAt: function () { return slideShownAt; },
      done: function (email, tipps, link, statisch) {
        slideSubmitted = true;
        var keep = el.querySelector('.sb-slide__close');
        el.innerHTML = '';
        el.appendChild(keep);
        el.insertAdjacentHTML('beforeend', doneHtml('sb-slide', email, tipps, link, statisch));
        var t = el.querySelector('.sb-done__title');
        if (t) t.focus({ preventScroll: true });
        announce(statisch ? 'Diese Vorschau verschickt keine E-Mails. Die Checkliste können Sie direkt öffnen.' : 'Danke! Die Checkliste ist unterwegs an ' + email + '.');
      }
    });
    return el;
  }

  function showSlide(force) {
    if (!force && !slideAllowed()) return false;
    if (!slideEl) slideEl = buildSlide();
    openVariant = 'slide';
    slideShownAt = now();
    if (!force) ssSet(K_SLIDE, '1');
    slideEl.hidden = false;
    if (reducedMotion()) slideEl.classList.add('is-in');
    else window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { slideEl.classList.add('is-in'); }); });
    announce('Hinweis unten auf der Seite: Umbau geplant? Sanierungs-Checkliste per E-Mail anfordern.');
    track('slide', 'view');
    return true;
  }

  function closeSlide() {
    if (!slideEl || slideEl.hidden) return;
    var hadFocus = slideEl.contains(doc.activeElement);
    if (openVariant === 'slide') openVariant = '';
    if (!testMode && !slideSubmitted) lsSet(K_SLIDE_CLOSED, String(now()));
    slideEl.classList.remove('is-in');
    var finish = function () { slideEl.hidden = true; };
    if (reducedMotion()) finish(); else window.setTimeout(finish, 180);
    if (hadFocus) {
      var m = doc.getElementById('inhalt') || doc.querySelector('main');
      if (m) { try { m.focus({ preventScroll: true }); } catch (e) { m.focus(); } }
    }
    if (!slideSubmitted) track('slide', 'close');
  }

  /* ---------- Start ---------- */
  if (testMode === 'exit') { showExit(true); return; }
  if (testMode === 'slide') { showSlide(true); return; }

  function trackDepth() { var d = depth(); if (d > maxDepth) maxDepth = d; }
  window.addEventListener('scroll', trackDepth, { passive: true });
  trackDepth();

  if (exitAllowed()) startExitWatch();

  /* Hinweis: nach 40 s ODER bei 55 % Scrolltiefe, frühestens nach 12 s */
  var slideTimer = window.setInterval(function () {
    if (ssGet(K_SLIDE) || ssGet(K_EXIT_SESSION) || lsGet(K_KONTAKT) === 'eingetragen' || within(K_SLIDE_CLOSED, 3 * DAY)) {
      window.clearInterval(slideTimer);
      return;
    }
    if (doc.hidden) return;
    var t = elapsed();
    if (t < 12000) return;
    if (t >= 40000 || maxDepth >= 0.55) {
      if (showSlide(false)) window.clearInterval(slideTimer);
    }
  }, 1000);
})();
