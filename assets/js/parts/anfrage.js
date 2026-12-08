/* Steyrer Bau: Anfrage (Herkunft merken, Telefon-Tracking, mehrstufiges Formular, Danke-Seite) */
(function () {
  'use strict';

  var STORE_KEY = 'sb_herkunft';
  var DEMO_KEY = 'sb_anfrage_vorschau';
  var TTL = 90 * 24 * 60 * 60 * 1000;
  var CLICK_KEYS = ['gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
  var LEISTUNGEN = ['gesamtumbau', 'bad', 'maler', 'fliesen', 'boden', 'trockenbau', 'daemmung', 'schimmel', 'wasserschaden', 'diagnose', 'sonstiges'];
  var MAX_FILES = 5;
  var MAX_BYTES = 8 * 1024 * 1024;

  window.dataLayer = window.dataLayer || [];

  function params() {
    try { return new URLSearchParams(window.location.search); } catch (e) { return null; }
  }

  function isLocalPreview() {
    var h = window.location.hostname;
    return window.location.protocol === 'file:' || h === 'localhost' || h === '127.0.0.1' || h === '';
  }

  /* Statische Vorschau ohne PHP (build.py --statisch, z. B. Vercel): dort gibt es kein anfrage.php */
  function isStatic() {
    return document.documentElement.hasAttribute('data-statisch');
  }

  function reducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  /* 1. Herkunft der Besucher merken (auf jeder Seite).
     Gespeichert (localStorage, 90 Tage) wird nur nach Einwilligung im Cookie-Hinweis (TKG 2021 § 165 Abs. 3);
     ohne Einwilligung bleibt die Herkunft nur für die aktuelle Seite im Speicher. */
  var memStore = null;
  function mayStore() {
    try { return window.localStorage.getItem('steyrer_consent') === 'granted'; } catch (e) { return false; }
  }
  if (!mayStore()) { try { window.localStorage.removeItem(STORE_KEY); } catch (e) { /* privat-modus */ } }
  document.addEventListener('click', function (e) {
    /* Einwilligung gerade erteilt (main.js speichert sie vorher, der Banner-Klick läuft zuerst):
       Herkunft dieser Seite jetzt vollständig erfassen (inkl. Klick-IDs und Abfrage der Einstiegsseite) und sichern */
    if (e.target.closest && e.target.closest('[data-consent="granted"]') && mayStore()) {
      memStore = null;
      herkunft = remember();
    }
  });

  function readStore() {
    if (!mayStore()) return memStore;
    try {
      var raw = window.localStorage.getItem(STORE_KEY);
      if (!raw) return null;
      var obj = JSON.parse(raw);
      if (!obj || !obj.expires || obj.expires < Date.now()) {
        window.localStorage.removeItem(STORE_KEY);
        return null;
      }
      return obj;
    } catch (e) { return null; }
  }

  function writeStore(obj) {
    memStore = obj;
    if (!mayStore()) return;
    try { window.localStorage.setItem(STORE_KEY, JSON.stringify(obj)); } catch (e) { /* privat-modus o. ä. */ }
  }

  function remember() {
    var p = params();
    var store = readStore() || { data: {} };
    var data = store.data || {};
    var changed = !store.expires;
    var fresh = {};
    var hasNew = false;
    var consent = mayStore();   /* Kampagnen-Kennungen nur mit Einwilligung (siehe Datenschutzerklärung) */
    if (p && consent) {
      CLICK_KEYS.forEach(function (k) {
        var v = p.get(k);
        if (v) { fresh[k] = v.slice(0, 300); hasNew = true; }
      });
    }
    if (hasNew) {
      /* neue Kampagne: Klick-IDs und UTM vollständig ersetzen (letzter Klick zählt) */
      CLICK_KEYS.forEach(function (k) { if (fresh[k]) { data[k] = fresh[k]; } else { delete data[k]; } });
      changed = true;
    }
    if (!data.landingpage) {
      data.landingpage = (window.location.pathname + (consent ? window.location.search : '')).slice(0, 500);
      changed = true;
    }
    if (!data.referrer && document.referrer) {
      var ref = document.referrer;
      var own = false;
      try { own = new URL(ref).hostname === window.location.hostname; } catch (e) { own = false; }
      if (!own) { data.referrer = ref.slice(0, 500); changed = true; }
    }
    if (changed || hasNew) {
      writeStore({ data: data, expires: Date.now() + TTL });
    }
    return data;
  }

  var herkunft = remember();

  /* 2. Klick auf Telefonnummer messen (global) */
  function phoneLocation(a) {
    var el = a.closest('[data-track-location]');
    if (el) return el.getAttribute('data-track-location');
    if (a.closest('form.anfrage')) return 'formular';
    if (a.closest('header')) return 'header';
    if (a.closest('footer')) return 'footer';
    var sec = a.closest('section[id]');
    if (sec) return sec.id;
    if (a.closest('.page-hero, .hero')) return 'hero';
    return 'inhalt';
  }

  document.addEventListener('click', function (ev) {
    var a = ev.target && ev.target.closest ? ev.target.closest('a[href^="tel:"]') : null;
    if (!a) return;
    window.dataLayer.push({ event: 'phone_click', location: phoneLocation(a), page: window.location.pathname });
  });

  /* 3. Danke-Seite: Hinweis bei lokaler Vorschau */
  function initDanke() {
    var box = document.querySelector('[data-danke-demo]');
    if (!box) return;
    var p = params();
    if (!p || p.get('demo') !== '1') return;
    box.hidden = false;
    var out = box.querySelector('[data-danke-summary]');
    var text = '';
    try { text = window.sessionStorage.getItem(DEMO_KEY) || ''; } catch (e) { text = ''; }
    if (out && text) { out.textContent = text; out.hidden = false; }
  }

  /* 4. Mehrstufiges Formular */
  function initForm(form) {
    var steps = Array.prototype.slice.call(form.querySelectorAll('.anfrage__step'));
    if (!steps.length) return;
    var current = 0;
    var live = form.querySelector('[data-anfrage-live]');
    var bar = form.querySelector('[data-anfrage-bar]');
    var barWrap = form.querySelector('.anfrage__bar');
    var curNum = form.querySelector('[data-anfrage-current]');
    var curName = form.querySelector('[data-anfrage-stepname]');
    var fail = form.querySelector('[data-anfrage-fail]');
    var mailto = form.querySelector('[data-anfrage-mailto]');
    var mailBase = mailto ? mailto.getAttribute('href').split('?')[0] : '';
    var submitBtn = form.querySelector('[data-anfrage-submit]');
    var fileInput = form.querySelector('[data-anfrage-files-input]');
    var fileList = form.querySelector('[data-anfrage-files]');
    var fileActions = form.querySelector('[data-anfrage-files-actions]');
    var sending = false;

    form.classList.add('is-enhanced');
    document.documentElement.classList.add('js');

    function field(name) { return form.elements.namedItem(name); }
    function val(name) {
      var f = field(name);
      if (!f) return '';
      if (f.tagName) return String(f.value || '').trim();
      var c = form.querySelector('input[name="' + name + '"]:checked');
      return c ? String(c.value).trim() : '';
    }
    function checkedValues(name) {
      return Array.prototype.slice.call(form.querySelectorAll('input[name="' + name + '"]:checked')).map(function (i) { return i.value; });
    }
    function labelOf(input) {
      var box = input.parentNode.querySelector('.anfrage__tile-box');
      return box ? box.textContent.trim() : input.value;
    }
    function checkedLabels(name) {
      return Array.prototype.slice.call(form.querySelectorAll('input[name="' + name + '"]:checked')).map(labelOf);
    }

    /* Fehleranzeige */
    function errorEl(name) { return form.querySelector('[data-anfrage-error="' + name + '"]'); }
    function inputsOf(name) { return Array.prototype.slice.call(form.querySelectorAll('[name="' + name + '"]')); }

    function setError(name, msg) {
      var el = errorEl(name);
      if (el) { el.textContent = msg; el.classList.add('is-visible'); }
      inputsOf(name).forEach(function (i) { i.setAttribute('aria-invalid', 'true'); });
      var group = form.querySelector('[data-anfrage-group="' + name + '"]');
      if (group) group.classList.add('is-invalid');
      var fld = inputsOf(name)[0];
      if (fld && fld.closest('.anfrage__field')) fld.closest('.anfrage__field').classList.add('is-invalid');
    }
    function clearError(name) {
      var el = errorEl(name);
      if (el) { el.textContent = ''; el.classList.remove('is-visible'); }
      inputsOf(name).forEach(function (i) { i.removeAttribute('aria-invalid'); });
      var group = form.querySelector('[data-anfrage-group="' + name + '"]');
      if (group) group.classList.remove('is-invalid');
      var fld = inputsOf(name)[0];
      if (fld && fld.closest('.anfrage__field')) fld.closest('.anfrage__field').classList.remove('is-invalid');
    }

    function validateFiles() {
      if (!fileInput || !fileInput.files) return '';
      var files = fileInput.files;
      if (files.length > MAX_FILES) return 'Bitte wählen Sie höchstens ' + MAX_FILES + ' Fotos aus.';
      for (var i = 0; i < files.length; i++) {
        if (files[i].type && files[i].type.indexOf('image/') !== 0) return '„' + files[i].name + '“ ist kein Foto. Bitte wählen Sie nur Bilddateien.';
        if (files[i].size > MAX_BYTES) return '„' + files[i].name + '“ ist größer als 8 MB. Bitte wählen Sie ein kleineres Foto.';
      }
      return '';
    }

    /* gibt Liste [name, meldung] der Fehler eines Schritts zurück */
    function check(stepNo) {
      var errs = [];
      if (stepNo === 1) {
        if (!checkedValues('leistung[]').length) errs.push(['leistung[]', 'Bitte wählen Sie mindestens eine Leistung aus.']);
      } else if (stepNo === 2) {
        if (!checkedValues('objekt').length) errs.push(['objekt', 'Bitte wählen Sie aus, um welches Objekt es geht.']);
        var plz = val('plz');
        if (!plz) errs.push(['plz', 'Bitte geben Sie die Postleitzahl ein.']);
        else if (!/^\d{4,5}$/.test(plz)) errs.push(['plz', 'Die Postleitzahl hat 4 Ziffern, zum Beispiel 8010.']);
        if (!val('ort')) errs.push(['ort', 'Bitte geben Sie den Ort ein.']);
      } else if (stepNo === 3) {
        var fe = validateFiles();
        if (fe) errs.push(['fotos[]', fe]);
      } else if (stepNo === 4) {
        if (!val('name')) errs.push(['name', 'Bitte geben Sie Ihren Namen ein.']);
        var tel = val('telefon');
        if (!tel) errs.push(['telefon', 'Bitte geben Sie Ihre Telefonnummer ein, damit wir Sie zurückrufen können.']);
        else if (tel.replace(/\D/g, '').length < 6 || /[^\d\s+()\/.-]/.test(tel)) errs.push(['telefon', 'Bitte prüfen Sie die Telefonnummer. Sie sollte mindestens 6 Ziffern haben.']);
        var mail = val('email');
        if (mail && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(mail)) errs.push(['email', 'Bitte prüfen Sie die E-Mail-Adresse oder lassen Sie das Feld leer.']);
        var z = field('zustimmung');
        if (!z || !z.checked) errs.push(['zustimmung', 'Bitte bestätigen Sie die Zustimmung, damit wir Ihre Anfrage bearbeiten dürfen.']);
      }
      return errs;
    }

    var FIELDS_BY_STEP = {
      1: ['leistung[]'],
      2: ['objekt', 'plz', 'ort'],
      3: ['fotos[]'],
      4: ['name', 'telefon', 'email', 'zustimmung']
    };

    function validateStep(stepNo, focus) {
      (FIELDS_BY_STEP[stepNo] || []).forEach(clearError);
      var errs = check(stepNo);
      errs.forEach(function (e) { setError(e[0], e[1]); });
      if (errs.length && focus) {
        var first = inputsOf(errs[0][0])[0];
        if (first) {
          try { first.focus({ preventScroll: false }); } catch (e) { first.focus(); }
        }
        if (live) live.textContent = errs.length === 1 ? errs[0][1] : 'Bitte prüfen Sie ' + errs.length + ' Angaben. ' + errs[0][1];
      }
      return errs.length === 0;
    }

    /* Schritte anzeigen */
    function updateProgress() {
      var n = current + 1;
      if (curNum) curNum.textContent = String(n);
      if (curName) curName.textContent = ': ' + (steps[current].getAttribute('data-step-name') || '');
      if (bar) bar.style.width = (n / steps.length * 100) + '%';
      if (barWrap) barWrap.setAttribute('aria-valuenow', String(n));
    }

    function show(index, moveFocus) {
      if (index < 0 || index >= steps.length) return;
      var prev = steps[current];
      var next = steps[index];
      var animate = !reducedMotion() && prev !== next;
      current = index;
      steps.forEach(function (s) { s.classList.remove('is-active', 'is-entering'); });
      next.classList.add('is-active');
      if (animate) {
        next.classList.add('is-entering');
        window.setTimeout(function () { next.classList.remove('is-entering'); }, 220);
      }
      updateProgress();
      if (live) live.textContent = 'Schritt ' + (index + 1) + ' von ' + steps.length + ': ' + (next.getAttribute('data-step-name') || '');
      if (moveFocus) {
        var h = next.querySelector('.anfrage__title');
        var top = form.getBoundingClientRect().top;
        if (top < 0) {
          form.scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth', block: 'start' });
        }
        if (h) { try { h.focus({ preventScroll: true }); } catch (e) { h.focus(); } }
      }
    }

    form.addEventListener('click', function (ev) {
      var t = ev.target;
      if (!t || !t.closest) return;
      if (t.closest('[data-anfrage-next]')) {
        ev.preventDefault();
        if (validateStep(current + 1, true)) show(current + 1, true);
      } else if (t.closest('[data-anfrage-back]')) {
        ev.preventDefault();
        show(current - 1, true);
      } else if (t.closest('[data-anfrage-files-clear]')) {
        ev.preventDefault();
        if (fileInput) { fileInput.value = ''; renderFiles(); fileInput.focus(); }
      }
    });

    /* Enter in Textfeldern: nicht absenden, sondern weiter */
    form.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter') return;
      var t = ev.target;
      if (!t || t.tagName !== 'INPUT') return;
      if (t.type === 'checkbox' || t.type === 'radio' || t.type === 'file') return;
      if (current < steps.length - 1) {
        ev.preventDefault();
        if (validateStep(current + 1, true)) show(current + 1, true);
      }
    });

    /* Fehler beim Ändern wieder entfernen */
    function onChange(ev) {
      var t = ev.target;
      if (!t || !t.name) return;
      if (t.name === 'fotos[]') { renderFiles(); return; }
      var errEl = errorEl(t.name);
      if (errEl && errEl.classList.contains('is-visible')) {
        var stepNo = Number((t.closest('.anfrage__step') || steps[0]).getAttribute('data-step'));
        var still = check(stepNo).filter(function (e) { return e[0] === t.name; });
        if (still.length) { errEl.textContent = still[0][1]; } else { clearError(t.name); }
      }
    }
    form.addEventListener('change', onChange);
    form.addEventListener('input', onChange);

    /* Fotoliste */
    function fmtSize(b) {
      var mb = b / (1024 * 1024);
      return mb >= 1 ? mb.toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
    }
    function renderFiles() {
      if (!fileInput || !fileList) return;
      fileList.innerHTML = '';
      var files = fileInput.files || [];
      for (var i = 0; i < files.length; i++) {
        var li = document.createElement('li');
        li.className = 'anfrage__file-item';
        if (files[i].size > MAX_BYTES || (files[i].type && files[i].type.indexOf('image/') !== 0)) li.classList.add('is-invalid');
        var n = document.createElement('span');
        n.className = 'anfrage__file-name';
        n.textContent = files[i].name;
        var s = document.createElement('span');
        s.className = 'anfrage__file-size';
        s.textContent = fmtSize(files[i].size);
        li.appendChild(n);
        li.appendChild(s);
        fileList.appendChild(li);
      }
      fileList.hidden = files.length === 0;
      if (fileActions) fileActions.hidden = files.length === 0;
      var msg = validateFiles();
      if (msg) { setError('fotos[]', msg); } else { clearError('fotos[]'); }
      if (live && files.length) live.textContent = files.length === 1 ? '1 Foto ausgewählt.' : files.length + ' Fotos ausgewählt.';
    }

    /* Vorbelegung aus der Adresse */
    var p = params();
    if (p) {
      var wanted = [];
      p.getAll('leistung').forEach(function (v) {
        String(v).split(',').forEach(function (x) {
          x = x.trim().toLowerCase();
          if (LEISTUNGEN.indexOf(x) !== -1 && wanted.indexOf(x) === -1) wanted.push(x);
        });
      });
      wanted.forEach(function (w) {
        var box = form.querySelector('input[name="leistung[]"][value="' + w + '"]');
        if (box) box.checked = true;
      });
      var notiz = p.get('notiz');
      var ta = form.querySelector('#anfrage-beschreibung');
      if (notiz && ta && !ta.value) ta.value = notiz.slice(0, 4000);
      if (p.get('fehler') === '1' && fail) {
        fail.hidden = false;
        updateMailto();
      }
    }

    /* Versteckte Felder befüllen */
    function fillHidden() {
      var data = readStore();
      data = data ? data.data : herkunft;
      CLICK_KEYS.concat(['landingpage', 'referrer']).forEach(function (k) {
        var f = form.querySelector('input[type="hidden"][name="' + k + '"]');
        if (f) f.value = data && data[k] ? data[k] : '';
      });
    }
    fillHidden();
    var ts = form.querySelector('input[name="ts"]');
    if (ts) ts.value = String(Date.now());

    /* Zusammenfassung für E-Mail und Vorschau */
    function summary() {
      var lines = [];
      lines.push('Leistung: ' + (checkedLabels('leistung[]').join(', ') || '-'));
      lines.push('Objekt: ' + (checkedLabels('objekt').join(', ') || '-'));
      lines.push('Ort: ' + ((val('plz') + ' ' + val('ort')).trim() || '-'));
      lines.push('Zeitraum: ' + (checkedLabels('zeitraum').join(', ') || '-'));
      lines.push('Beschreibung: ' + (val('beschreibung') || '-'));
      var n = fileInput && fileInput.files ? fileInput.files.length : 0;
      if (n) lines.push('Fotos: ' + n + ' ausgewählt (bitte bei Bedarf an die E-Mail anhängen)');
      lines.push('');
      lines.push('Name: ' + (val('name') || '-'));
      lines.push('Telefon: ' + (val('telefon') || '-'));
      lines.push('E-Mail: ' + (val('email') || '-'));
      lines.push('Rückruf: ' + (checkedLabels('rueckruf').join(', ') || '-'));
      return lines.join('\n');
    }

    function updateMailto() {
      if (!mailto || !mailBase) return;
      var ort = val('ort');
      var subj = 'Anfrage: ' + (checkedLabels('leistung[]').join(', ') || 'Website') + (ort ? ' – ' + ort : '');
      var body = 'Guten Tag,\n\nich möchte folgende Anfrage stellen:\n\n' + summary() + '\n\nMit freundlichen Grüßen';
      mailto.setAttribute('href', mailBase + '?subject=' + encodeURIComponent(subj) + '&body=' + encodeURIComponent(body));
    }

    function showFail(statisch) {
      if (!fail) return;
      Array.prototype.forEach.call(fail.querySelectorAll('[data-anfrage-fail-text]'), function (t) {
        t.hidden = t.getAttribute('data-anfrage-fail-text') !== (statisch ? 'statisch' : 'server');
      });
      updateMailto();
      fail.hidden = false;
      try { fail.focus({ preventScroll: false }); } catch (e) { fail.focus(); }
      fail.scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth', block: 'center' });
    }

    function setSending(on) {
      sending = on;
      if (!submitBtn) return;
      submitBtn.disabled = on;
      submitBtn.setAttribute('aria-busy', on ? 'true' : 'false');
      submitBtn.textContent = on ? 'Wird gesendet …' : 'Anfrage senden';
    }

    function goThanks(url) {
      var done = false;
      function go() { if (!done) { done = true; window.location.href = url; } }
      window.dataLayer.push({
        event: 'generate_lead',
        leistung: checkedValues('leistung[]').join(','),
        eventCallback: go,
        eventTimeout: 1500
      });
      window.setTimeout(go, 1600);
    }

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (sending) return;
      if (fail) fail.hidden = true;
      for (var s = 1; s <= steps.length; s++) {
        if (!validateStep(s, false)) {
          show(s - 1, false);
          validateStep(s, true);
          return;
        }
      }
      fillHidden();

      /* Statische Vorschau: nichts senden und nichts vortäuschen, gleich Anruf und vorbereitete E-Mail anbieten */
      if (isStatic()) { showFail(true); return; }

      /* Lokale Vorschau: echter Versand, wenn ein PHP-Server läuft; sonst Demo-Modus */
      var local = isLocalPreview();
      var demo = function () {
        try { window.sessionStorage.setItem(DEMO_KEY, summary()); } catch (e) { /* egal */ }
        window.location.href = '/danke/?demo=1';
      };
      if (local && window.location.protocol === 'file:') { demo(); return; }

      if (!window.fetch || !window.FormData) { form.submit(); return; }

      setSending(true);
      fetch(form.getAttribute('action') || '/anfrage.php', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
      }).then(function (res) {
        return res.json().catch(function () { return { ok: false }; }).then(function (data) {
          return { status: res.status, data: data };
        });
      }).then(function (r) {
        if (r.data && r.data.ok) {
          goThanks('/danke/');
        } else if (local && (r.status === 404 || r.status === 405 || r.status === 501 || !r.data || r.data.ok === undefined)) {
          demo();
        } else {
          setSending(false);
          showFail();
        }
      }).catch(function () {
        if (local) { demo(); return; }
        setSending(false);
        showFail();
      });
    });

    if (fail) {
      form.addEventListener('change', function () { if (!fail.hidden) updateMailto(); });
    }

    updateProgress();
    steps.forEach(function (s, i) { s.classList.toggle('is-active', i === 0); });
  }

  function start() {
    initDanke();
    var form = document.querySelector('form[data-anfrage]');
    if (form) initForm(form);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
