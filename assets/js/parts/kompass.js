/* Sanierungs-Kompass (Gesamtumbau). Vanilla JS, startet nur, wenn .tool-kompass vorhanden ist. */
(function () {
  'use strict';

  function init(root) {
    var form = root.querySelector('.kompass__form');
    var steps = Array.prototype.slice.call(root.querySelectorAll('.kompass__step'));
    var status = root.querySelector('[data-kompass-status]');
    var errorEl = root.querySelector('[data-kompass-error]');
    var backBtn = root.querySelector('[data-kompass-back]');
    var nextBtn = root.querySelector('[data-kompass-next]');
    var result = root.querySelector('[data-kompass-result]');
    var listEl = root.querySelector('[data-kompass-list]');
    var notesEl = root.querySelector('[data-kompass-notes]');
    var summaryEl = root.querySelector('[data-kompass-summary]');
    var anfrage = root.querySelector('[data-kompass-anfrage]');
    var printBtn = root.querySelector('[data-kompass-print]');
    var restartBtn = root.querySelector('[data-kompass-restart]');
    if (!form || !steps.length || !result) return;

    var total = steps.length;
    var current = 0;
    var started = false;

    root.classList.add('is-js');

    function track(eventName) {
      window.dataLayer = window.dataLayer || [];
      window.dataLayer.push({ event: eventName, tool: 'sanierungs-kompass' });
    }

    function checked(name) {
      return Array.prototype.slice.call(form.querySelectorAll('input[name="' + name + '"]:checked'));
    }

    function values(name) {
      return checked(name).map(function (i) { return i.value; });
    }

    function labels(name) {
      return checked(name).map(function (i) { return i.getAttribute('data-label') || i.value; });
    }

    function stepValid(index) {
      var inputs = steps[index].querySelectorAll('input');
      for (var i = 0; i < inputs.length; i++) {
        if (inputs[i].checked) return true;
      }
      return false;
    }

    function show(index, moveFocus) {
      current = index;
      steps.forEach(function (s, i) {
        s.hidden = i !== index;
      });
      errorEl.hidden = true;
      backBtn.hidden = index === 0;
      nextBtn.textContent = index === total - 1 ? 'Ergebnis anzeigen' : 'Weiter';
      var q = steps[index].querySelector('legend');
      status.textContent = 'Frage ' + (index + 1) + ' von ' + total + (q ? ': ' + q.textContent : '');
      if (moveFocus) {
        var first = steps[index].querySelector('input:checked') || steps[index].querySelector('input');
        if (first) first.focus();
      }
    }

    function has(list, v) {
      return list.indexOf(v) !== -1;
    }

    function buildSteps(a) {
      var w = a.arbeiten;
      var out = [];
      var innen = has(w, 'elektro') || has(w, 'installation') || has(w, 'bad') ||
        has(w, 'trockenbau') || has(w, 'fliesen') || has(w, 'boden') || has(w, 'maler');
      var abbruch = has(w, 'bad') || has(w, 'trockenbau') || has(w, 'fliesen') ||
        has(w, 'boden') || has(w, 'elektro') || has(w, 'installation');
      var leitungen = has(w, 'elektro') || has(w, 'installation') || has(w, 'bad');

      var befund = 'Befund und Besichtigung: Zuerst sehen wir uns den Zustand an, prüfen Wände, Böden und Leitungen und messen, wo es nötig ist. Erst dann steht fest, was wirklich zu tun ist.';
      if (a.baujahr === 'vor1945') {
        befund += ' Bei Altbauten achten wir besonders auf Feuchte im Mauerwerk, alten Putz und den Zustand der Decken und Böden.';
      } else if (a.baujahr === '1945-1980') {
        befund += ' Bei Gebäuden dieser Zeit sind Leitungen und Bodenaufbauten oft am Ende ihrer Lebensdauer. Wir klären vor dem Abbruch, welche Materialien verbaut sind.';
      } else if (a.baujahr === 'unbekannt') {
        befund += ' Wenn das Baujahr unklar ist, ist dieser Schritt besonders wichtig.';
      }
      out.push(befund);

      if (has(w, 'feuchte')) {
        out.push('Feuchte und Schimmel: Die Ursache wird vor allen anderen Arbeiten gefunden und behoben. Sonst kommt der Schaden unter neuen Oberflächen wieder.');
      }
      if (abbruch) {
        out.push('Abbruch und Vorbereitung: Alte Fliesen, Böden, Sanitärobjekte oder Wände werden entfernt und entsorgt. Räume, die bleiben, werden geschützt.');
      }
      if (leitungen) {
        var wer = [];
        if (has(w, 'elektro')) wer.push('Strom');
        if (has(w, 'installation') || has(w, 'bad')) wer.push('Wasser und Abfluss');
        if (has(w, 'installation')) wer.push('Heizung');
        out.push('Rohinstallation: Die neuen Leitungen für ' + wer.join(', ').replace(/, ([^,]*)$/, ' und $1') + ' werden verlegt, solange Wände und Böden offen sind. Das übernehmen unsere konzessionierten Partnerbetriebe.');
      }
      if (has(w, 'trockenbau') || has(w, 'boden') || has(w, 'bad')) {
        var t = [];
        if (has(w, 'trockenbau')) t.push('Trockenbauwände, Vorsatzschalen und abgehängte Decken werden montiert');
        if (has(w, 'boden') || has(w, 'bad')) t.push('wo nötig wird der Estrich ausgebessert oder neu eingebracht und muss ausreichend trocknen');
        var txt = t.join(', ');
        out.push('Trockenbau und Untergrund: ' + txt.charAt(0).toUpperCase() + txt.slice(1) + '.');
      }
      if (has(w, 'bad') || has(w, 'fliesen')) {
        out.push('Fliesen: Abdichtung im Nassbereich, dann werden Wand- und Bodenfliesen verlegt und verfugt.');
      }
      if (has(w, 'maler') || has(w, 'trockenbau') || leitungen) {
        out.push('Malerarbeiten: Spachteln, Ausbessern und Ausmalen kommen nach allen staubigen Arbeiten, damit die frischen Wände sauber bleiben.');
      }
      if (has(w, 'boden')) {
        out.push('Böden: Parkett, Vinyl oder Laminat werden möglichst spät verlegt, damit sie während der übrigen Arbeiten nicht beschädigt werden.');
      }
      if (has(w, 'fassade')) {
        out.push('Fassade und Wärmedämmung: Diese Arbeiten finden außen statt und laufen weitgehend unabhängig vom Innenausbau. Sie sind wetterabhängig und werden deshalb in der warmen Jahreszeit eingeplant.');
      }
      if (innen) {
        var e = 'Endmontage und Übergabe: ';
        if (leitungen) e += 'Schalter, Steckdosen, Armaturen und Sanitärobjekte werden montiert. ';
        e += 'Danach Reinigung, gemeinsame Abnahme und besenreine Übergabe.';
        out.push(e);
      } else {
        out.push('Übergabe: gemeinsame Abnahme, offene Punkte werden erledigt.');
      }
      return out;
    }

    function buildNotes(a) {
      var notes = [];
      if (a.bewohnt === 'ja') {
        notes.push('Sie wohnen während des Umbaus im Objekt: Wir arbeiten dann abschnittsweise, trennen die Baustelle mit Staubschutz ab und stimmen ab, wann Bad und Küche nicht nutzbar sind.');
      } else if (a.bewohnt === 'nein') {
        notes.push('Das Objekt ist leer: Die Gewerke können ohne Unterbrechung aufeinander folgen. Das macht den Ablauf meist einfacher und kürzer.');
      }
      if (a.zeitraum === 'bald') {
        notes.push('Sie möchten bald beginnen: Am besten vereinbaren wir rasch eine Besichtigung, damit wir die Termine der Partnerbetriebe früh einplanen können.');
      } else if (a.zeitraum === 'halbjahr') {
        notes.push('Beginn in den nächsten Monaten: Ein guter Zeitpunkt, um Befund, Konzept und Materialauswahl in Ruhe vorzubereiten.');
      } else if (a.zeitraum === 'spaeter' || a.zeitraum === 'offen') {
        notes.push('Sie haben noch Zeit: Eine frühe Besichtigung hilft trotzdem, weil Sie dann wissen, was auf Sie zukommt, und besser planen können.');
      }
      if (a.arbeiten.indexOf('fassade') !== -1 && a.arbeiten.length > 1) {
        notes.push('Fassade und Innenausbau gleichzeitig: Wir planen beides so, dass sich die Arbeiten nicht gegenseitig behindern.');
      }
      return notes;
    }

    function answers() {
      return {
        baujahr: (values('baujahr')[0] || ''),
        arbeiten: values('arbeiten'),
        bewohnt: (values('bewohnt')[0] || ''),
        zeitraum: (values('zeitraum')[0] || '')
      };
    }

    function summaryText() {
      return 'Sanierungs-Kompass: Baujahr ' + (labels('baujahr')[0] || '-') +
        '; Arbeiten: ' + (labels('arbeiten').join(', ') || '-') +
        '; während des Umbaus bewohnt: ' + (labels('bewohnt')[0] || '-') +
        '; Beginn: ' + (labels('zeitraum')[0] || '-') + '.';
    }

    function showResult() {
      var a = answers();
      listEl.innerHTML = '';
      buildSteps(a).forEach(function (t) {
        var li = document.createElement('li');
        li.textContent = t;
        listEl.appendChild(li);
      });
      notesEl.innerHTML = '';
      buildNotes(a).forEach(function (t) {
        var p = document.createElement('p');
        p.textContent = t;
        notesEl.appendChild(p);
      });
      var s = summaryText();
      summaryEl.textContent = 'Ihre Angaben: ' + s.replace(/^Sanierungs-Kompass: /, '');
      anfrage.setAttribute('href', '/kontakt/?leistung=gesamtumbau&notiz=' + encodeURIComponent(s) + '#anfrage');
      form.hidden = true;
      result.hidden = false;
      status.textContent = 'Ergebnis: Ihre empfohlene Reihenfolge';
      result.focus();
      track('tool_complete');
    }

    nextBtn.addEventListener('click', function () {
      if (!stepValid(current)) {
        errorEl.hidden = false;
        var first = steps[current].querySelector('input');
        if (first) first.focus();
        return;
      }
      if (current < total - 1) {
        show(current + 1, true);
      } else {
        showResult();
      }
    });

    backBtn.addEventListener('click', function () {
      if (current > 0) show(current - 1, true);
    });

    form.addEventListener('change', function () {
      errorEl.hidden = true;
      if (!started) {
        started = true;
        track('tool_start');
      }
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      nextBtn.click();
    });

    /* Enter in einer Auswahl führt zur nächsten Frage */
    form.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target && e.target.tagName === 'INPUT') {
        e.preventDefault();
        nextBtn.click();
      }
    });

    if (printBtn) {
      printBtn.addEventListener('click', function () { window.print(); });
    }

    if (restartBtn) {
      restartBtn.addEventListener('click', function () {
        form.reset();
        result.hidden = true;
        form.hidden = false;
        started = false;
        show(0, true);
      });
    }

    var output = root.querySelector('[data-kompass-status]');
    if (output) {
      /* Statuszeile außerhalb des Formulars halten, damit sie auch beim Ergebnis sichtbar bleibt */
      root.insertBefore(output, root.firstChild);
    }

    show(0, false);
  }

  function start() {
    var roots = document.querySelectorAll('.tool-kompass');
    for (var i = 0; i < roots.length; i++) init(roots[i]);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
