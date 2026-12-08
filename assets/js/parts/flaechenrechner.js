/* Flächenrechner Ausmalen (Malerarbeiten). Wurzel: .tool-flaechen */
(function () {
  'use strict';
  function init() {
    var root = document.querySelector('.tool-flaechen');
    if (!root) return;
    var FENSTER = 1.5, TUER = 2.0;
    function $(sel) { return root.querySelector(sel); }
    var inL = $('#fr-laenge'), inB = $('#fr-breite'), inH = $('#fr-hoehe'),
        inF = $('#fr-fenster'), inT = $('#fr-tueren'),
        hint = $('[data-fr-hint]'), out = $('[data-fr-out]'),
        wandEl = $('[data-fr-wand]'), deckeEl = $('[data-fr-decke]'),
        link = $('[data-fr-link]'), form = $('.tool-flaechen__form');
    if (!inL || !inB || !inH || !link) return;
    var baseHref = '/kontakt/?leistung=maler#anfrage';

    function num(el) {
      var v = String(el.value || '').trim().replace(/\s/g, '').replace(',', '.');
      var n = parseFloat(v);
      return isFinite(n) && n > 0 ? n : 0;
    }
    function count(el) {
      var n = parseInt(el && el.value, 10);
      return isFinite(n) && n > 0 ? n : 0;
    }
    function fmt(n) {
      return n.toFixed(1).replace('.', ',');
    }
    function update() {
      var l = num(inL), b = num(inB), h = num(inH), f = count(inF), t = count(inT);
      if (!l || !b || !h) {
        hint.hidden = false;
        out.hidden = true;
        link.setAttribute('href', baseHref);
        return;
      }
      var wand = Math.max(0, 2 * (l + b) * h - f * FENSTER - t * TUER);
      var decke = l * b;
      wandEl.textContent = fmt(wand) + ' m²';
      deckeEl.textContent = fmt(decke) + ' m²';
      hint.hidden = true;
      out.hidden = false;
      var notiz = 'Flächenrechner Ausmalen: Raum ' + fmt(l) + ' x ' + fmt(b) + ' m, Höhe ' + fmt(h) +
        ' m, ' + f + ' Fenster, ' + t + ' Türen. Wandfläche ca. ' + fmt(wand) +
        ' m², Deckenfläche ca. ' + fmt(decke) + ' m² (Richtwert).';
      link.setAttribute('href', '/kontakt/?leistung=maler&notiz=' + encodeURIComponent(notiz) + '#anfrage');
    }
    [inL, inB, inH, inF, inT].forEach(function (el) {
      if (el) el.addEventListener('input', update);
    });
    if (form) form.addEventListener('submit', function (e) { e.preventDefault(); update(); });
    update();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
