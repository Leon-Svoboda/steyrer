/* Wasserschaden-Notfallhelfer. Wurzel: .tool-notfall
   Nichts wird gespeichert; Abhaken gilt nur für diesen Seitenaufruf. */
(function () {
  'use strict';
  var root = document.querySelector('.tool-notfall');
  if (!root) return;

  var boxes = Array.prototype.slice.call(root.querySelectorAll('.nf-list input[type="checkbox"]'));
  if (!boxes.length) return;
  var doneEl = root.querySelector('.nf-done');
  var totalEl = root.querySelector('.nf-total');
  var fill = root.querySelector('.nf-progress__fill');
  var finish = root.querySelector('.nf-finish');
  var anfrage = root.querySelector('.nf-anfrage');
  var printBtn = root.querySelector('.nf-print');

  window.dataLayer = window.dataLayer || [];
  var started = false;
  var completed = false;

  function track(event, extra) {
    var o = { event: event, tool_name: 'notfallhelfer' };
    if (extra) for (var k in extra) o[k] = extra[k];
    window.dataLayer.push(o);
  }

  function titleOf(box) {
    var t = box.closest('.nf-item').querySelector('.nf-check__title');
    return t ? t.textContent.trim() : box.value;
  }

  function update(userAction) {
    var done = boxes.filter(function (b) { return b.checked; });
    var n = done.length;
    var total = boxes.length;
    if (doneEl) doneEl.textContent = String(n);
    if (totalEl) totalEl.textContent = String(total);
    if (fill) fill.style.width = Math.round((n / total) * 100) + '%';

    boxes.forEach(function (b) {
      b.closest('.nf-item').classList.toggle('is-done', b.checked);
    });

    if (finish) finish.hidden = n !== total;

    if (anfrage) {
      var href = '/kontakt/?leistung=wasserschaden';
      if (n) {
        var notiz = 'Notfallhelfer, bereits erledigt: ' + done.map(titleOf).join('; ');
        href += '&notiz=' + encodeURIComponent(notiz);
      }
      anfrage.href = href + '#anfrage';
    }

    if (userAction) {
      if (!started) { started = true; track('tool_start'); }
      if (n === total && !completed) { completed = true; track('tool_complete', { tool_result: 'alle_schritte' }); }
    }
  }

  boxes.forEach(function (b) {
    b.addEventListener('change', function () { update(true); });
  });

  if (printBtn) {
    printBtn.addEventListener('click', function () {
      var html = document.documentElement;
      var sheet = root.querySelector('.nf-sheet');
      if (!sheet) { window.print(); return; }
      var wrap = document.createElement('div');
      wrap.className = 'tool-notfall nf-print-root';
      wrap.appendChild(sheet.cloneNode(true));
      document.body.appendChild(wrap);
      html.classList.add('print-notfall');
      var done = function () {
        html.classList.remove('print-notfall');
        if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
        window.removeEventListener('afterprint', done);
      };
      window.addEventListener('afterprint', done);
      track('tool_print');
      window.print();
    });
  }

  if (anfrage) {
    anfrage.addEventListener('click', function () { track('tool_lead'); });
  }

  update(false);
})();
