/* Raumklima-Check (Schimmelsanierung). Wurzel: .tool-raumklima
   Richtwerte laut Plan 15.2, mit Kunde final abstimmen. */
(function () {
  'use strict';
  var root = document.querySelector('.tool-raumklima');
  if (!root) return;

  var form = root.querySelector('.rk-form');
  var rh = root.querySelector('#rk-feuchte');
  var temp = root.querySelector('#rk-temp');
  var result = root.querySelector('.rk-result');
  var label = root.querySelector('.rk-label');
  var text = root.querySelector('.rk-text');
  var tips = root.querySelector('.rk-tips');
  var anfrage = root.querySelector('.rk-anfrage');
  var printBtn = root.querySelector('.rk-print');
  if (!form || !rh || !temp || !result) return;

  var ROOMS = {
    wohnzimmer: 'Wohnzimmer', schlafzimmer: 'Schlafzimmer', bad: 'Bad',
    kueche: 'Küche', kinderzimmer: 'Kinderzimmer', keller: 'Keller'
  };
  var LABELS = { ok: 'Passt', watch: 'Beobachten', risk: 'Schimmelrisiko' };

  window.dataLayer = window.dataLayer || [];
  var started = false;
  var completeTimer = null;
  var lastCompleteKey = '';

  function track(event, extra) {
    var o = { event: event, tool_name: 'raumklima' };
    if (extra) for (var k in extra) o[k] = extra[k];
    window.dataLayer.push(o);
  }

  function num(input) {
    var v = parseFloat(String(input.value).replace(',', '.'));
    return isNaN(v) ? null : v;
  }

  function fmt(v) {
    return String(Math.round(v * 10) / 10).replace('.', ',');
  }

  function room() {
    var r = form.querySelector('input[name="rk-raum"]:checked');
    return r ? r.value : 'wohnzimmer';
  }

  function evaluate(r, h, t) {
    var cool = r === 'schlafzimmer' || r === 'keller' || t < 18;
    if (h > 65 || (h > 60 && t < 16)) {
      return {
        level: 'risk',
        text: h > 65
          ? 'Die Luftfeuchte ist zu hoch. Bleibt sie dauerhaft über 65 Prozent, kann sich an kalten Wandflächen Schimmel bilden.'
          : 'Über 60 Prozent Luftfeuchte bei weniger als 16 °C: An den kalten Wandflächen bildet sich leicht Feuchtigkeit, das begünstigt Schimmel.',
        tips: [
          'Drei- bis viermal täglich für fünf bis zehn Minuten stoßlüften, Fenster ganz öffnen statt kippen.',
          'Gleichmäßig heizen, auch wenig genutzte Räume nicht auskühlen lassen, und Möbel an Außenwänden einige Zentimeter abrücken.'
        ]
      };
    }
    if (h > 60) {
      return {
        level: 'watch',
        text: 'Die Luftfeuchte ist etwas zu hoch. Das ist kurzfristig kein Problem, dauerhaft sollte sie aber unter 60 Prozent liegen.',
        tips: [
          'Stoßlüften statt Kippen: mehrmals täglich für fünf bis zehn Minuten Fenster ganz öffnen, vor allem nach Kochen, Duschen und Schlafen.',
          'Wäsche möglichst nicht in diesem Raum trocknen und Möbel an Außenwänden etwas von der Wand abrücken.'
        ]
      };
    }
    if (h < 40) {
      return {
        level: 'watch',
        text: 'Die Luft ist eher zu trocken. Für Schimmel besteht hier kein Risiko, trockene Luft kann aber Augen und Atemwege reizen.',
        tips: [
          'Kurz und kräftig stoßlüften statt Fenster lange gekippt lassen.',
          'Nicht überheizen: In Wohnräumen reichen meist 20 bis 22 °C.'
        ]
      };
    }
    if (h > 55 && cool) {
      return {
        level: 'watch',
        text: 'Für einen kühleren Raum liegt die Luftfeuchte am oberen Rand. Bei ca. 20 °C gelten dauerhaft höchstens 55 Prozent als strengere Orientierung.',
        tips: [
          'Morgens gleich nach dem Aufstehen stoßlüften, auch im Winter.',
          'Den Raum nicht zu stark auskühlen lassen und die Tür zu wärmeren, feuchteren Räumen geschlossen halten.'
        ]
      };
    }
    return {
      level: 'ok',
      text: 'Ihre Werte liegen im empfohlenen Bereich von 40 bis 60 Prozent.',
      tips: [
        'Weiter wie bisher: zwei- bis dreimal täglich kurz stoßlüften.',
        'Die Werte ab und zu kontrollieren, vor allem in der Heizsaison.'
      ]
    };
  }

  function render(userAction) {
    var h = num(rh);
    var t = num(temp);
    var r = room();
    if (h === null || t === null || h < 0 || h > 100) {
      result.setAttribute('data-level', 'none');
      label.textContent = 'Bitte Werte eingeben';
      text.textContent = 'Geben Sie die relative Luftfeuchte (0 bis 100 Prozent) und die Temperatur ein.';
      tips.innerHTML = '';
      return;
    }
    var res = evaluate(r, h, t);
    var extra = '';
    if (r === 'bad' || r === 'kueche') {
      extra = ' Direkt nach dem Duschen oder Kochen sind hohe Werte normal. Messen Sie am besten etwa eine Stunde danach.';
    }
    result.setAttribute('data-level', res.level);
    label.textContent = LABELS[res.level];
    text.textContent = res.text + extra;
    tips.innerHTML = '';
    res.tips.forEach(function (tip) {
      var li = document.createElement('li');
      li.textContent = tip;
      tips.appendChild(li);
    });

    if (anfrage) {
      var notiz = 'Raumklima-Check: ' + ROOMS[r] + ', ' + fmt(h) + ' % relative Luftfeuchte, ' +
        fmt(t) + ' °C, Ergebnis: ' + LABELS[res.level];
      anfrage.href = '/kontakt/?leistung=schimmel&notiz=' + encodeURIComponent(notiz) + '#anfrage';
    }

    if (userAction) {
      if (!started) { started = true; track('tool_start'); }
      clearTimeout(completeTimer);
      completeTimer = setTimeout(function () {
        var key = r + '|' + h + '|' + t;
        if (key === lastCompleteKey) return;
        lastCompleteKey = key;
        track('tool_complete', { tool_result: res.level, tool_room: r });
      }, 1200);
    }
  }

  function clamp(input, v) {
    var min = parseFloat(input.min);
    var max = parseFloat(input.max);
    if (!isNaN(min) && v < min) v = min;
    if (!isNaN(max) && v > max) v = max;
    return v;
  }

  root.addEventListener('click', function (e) {
    var btn = e.target.closest('.rk-step');
    if (!btn) return;
    var input = root.querySelector('#' + btn.getAttribute('data-target'));
    if (!input) return;
    var cur = num(input);
    var step = parseFloat(input.step) || 1;
    var delta = parseFloat(btn.getAttribute('data-delta')) * step;
    input.value = String(clamp(input, (cur === null ? 0 : cur) + delta));
    render(true);
  });

  form.addEventListener('input', function () { render(true); });
  form.addEventListener('change', function () { render(true); });
  form.addEventListener('submit', function (e) { e.preventDefault(); });

  if (printBtn) {
    printBtn.addEventListener('click', function () {
      var html = document.documentElement;
      var wrap = document.createElement('div');
      wrap.className = 'tool-raumklima rk-print-root';
      var h = document.createElement('h2');
      h.textContent = 'Raumklima-Check, Steyrer Bau';
      var meta = document.createElement('p');
      meta.className = 'rk-print-meta';
      var hv = num(rh), tv = num(temp);
      meta.textContent = 'Raum: ' + ROOMS[room()] +
        (hv !== null ? ' · Luftfeuchte: ' + fmt(hv) + ' %' : '') +
        (tv !== null ? ' · Temperatur: ' + fmt(tv) + ' °C' : '') +
        ' · ' + new Date().toLocaleDateString('de-AT');
      wrap.appendChild(h);
      wrap.appendChild(meta);
      wrap.appendChild(result.cloneNode(true));
      var contact = root.querySelector('.rk-print-contact');
      if (contact) wrap.appendChild(contact.cloneNode(true));
      document.body.appendChild(wrap);
      html.classList.add('print-raumklima');
      var done = function () {
        html.classList.remove('print-raumklima');
        if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
        window.removeEventListener('afterprint', done);
      };
      window.addEventListener('afterprint', done);
      window.print();
    });
  }

  if (anfrage) {
    anfrage.addEventListener('click', function () {
      track('tool_lead', { tool_result: result.getAttribute('data-level') });
    });
  }

  render(false);
})();
