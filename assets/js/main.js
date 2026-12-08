/* Steyrer Bau – Grundfunktionen: Header, Menü, Vorher-Nachher, Filter, Einwilligung */
(function () {
  "use strict";
  var doc = document;
  var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  window.dataLayer = window.dataLayer || [];

  /* Header wird beim Scrollen schmaler, Telefonnummer bleibt sichtbar */
  var header = doc.querySelector("[data-header]");
  if (header) {
    var ticking = false;
    var onScroll = function () {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(function () {
        header.classList.toggle("is-scrolled", window.scrollY > 48);
        ticking = false;
      });
    };
    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();
  }

  /* Untermenüs (Desktop): Hover und Tastatur per CSS, Klick auf Button-Einträge per JS */
  var subToggles = doc.querySelectorAll("button[data-subnav]");
  var closeAllSubs = function (except) {
    doc.querySelectorAll(".nav__item.is-open").forEach(function (li) {
      if (li === except) return;
      li.classList.remove("is-open");
      var b = li.querySelector("[data-subnav]");
      if (b) b.setAttribute("aria-expanded", "false");
    });
  };
  subToggles.forEach(function (btn) {
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      var li = btn.closest(".nav__item");
      var open = !li.classList.contains("is-open");
      closeAllSubs(li);
      li.classList.toggle("is-open", open);
      btn.setAttribute("aria-expanded", open ? "true" : "false");
    });
  });
  doc.addEventListener("click", function (e) { if (!e.target.closest(".nav__item")) closeAllSubs(); });
  doc.addEventListener("keydown", function (e) { if (e.key === "Escape") closeAllSubs(); });

  /* Mobiles Menü: Wort "Menü", große Einträge */
  var menuBtn = doc.querySelector("[data-menu-toggle]");
  var panel = doc.getElementById("menu-panel");
  if (menuBtn && panel) {
    var setMenu = function (open) {
      if (open) {
        var r = header ? header.getBoundingClientRect() : { bottom: 70 };
        panel.style.setProperty("--menu-top", Math.max(0, Math.round(r.bottom)) + "px");
      }
      panel.hidden = !open;
      menuBtn.setAttribute("aria-expanded", open ? "true" : "false");
      menuBtn.textContent = open ? "Schließen" : "Menü";
      doc.body.classList.toggle("menu-open", open);
      if (open) { var first = panel.querySelector("a"); if (first) first.focus({ preventScroll: true }); }
    };
    menuBtn.addEventListener("click", function () { setMenu(panel.hidden); });
    panel.addEventListener("click", function (e) { if (e.target.closest("a")) setMenu(false); });
    doc.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !panel.hidden) { setMenu(false); menuBtn.focus(); }
    });
    window.addEventListener("resize", function () { if (window.innerWidth >= 1440 && !panel.hidden) setMenu(false); });
  }

  /* Vorher-Nachher-Regler: großer Griff, Beschriftung, Tastatur, mobil Umschalter */
  doc.querySelectorAll("[data-ba]").forEach(function (fig, idx) {
    var frame = fig.querySelector(".ba__frame");
    if (!frame || frame.querySelector(".ba__range")) return;
    var cap = fig.querySelector("figcaption");
    var label = cap ? cap.textContent.trim() : "Vorher-Nachher-Vergleich";
    frame.insertAdjacentHTML("beforeend",
      '<span class="ba__line" aria-hidden="true"></span>' +
      '<span class="ba__knob" aria-hidden="true"></span>' +
      '<span class="ba__label ba__label--before" aria-hidden="true">Vorher</span>' +
      '<span class="ba__label ba__label--after" aria-hidden="true">Nachher</span>' +
      '<input class="ba__range" type="range" min="0" max="100" step="1" value="50">');
    var range = frame.querySelector(".ba__range");
    range.setAttribute("aria-label", "Vorher-Nachher-Regler: " + label);
    range.setAttribute("aria-valuetext", "Mitte");
    var toggle = doc.createElement("div");
    toggle.className = "ba__toggle";
    toggle.setAttribute("role", "group");
    toggle.setAttribute("aria-label", "Ansicht wählen");
    toggle.innerHTML = '<button type="button" data-show="100" aria-pressed="false">Vorher zeigen</button>' +
      '<button type="button" data-show="0" aria-pressed="false">Nachher zeigen</button>';
    frame.insertAdjacentElement("afterend", toggle);
    var set = function (v) {
      v = Math.max(0, Math.min(100, Number(v)));
      frame.style.setProperty("--pos", v + "%");
      range.value = v;
      range.setAttribute("aria-valuetext", v >= 95 ? "Vorher" : v <= 5 ? "Nachher" : Math.round(v) + " Prozent Vorher");
      toggle.querySelectorAll("button").forEach(function (b) {
        b.setAttribute("aria-pressed", String(Number(b.dataset.show) === v));
      });
    };
    range.addEventListener("input", function () { set(range.value); });
    toggle.addEventListener("click", function (e) {
      var b = e.target.closest("button");
      if (b) set(b.dataset.show);
    });
    set(50);
    /* Ein einziger inszenierter Moment (nur Hero, nur ohne "Bewegung reduzieren") */
    if (fig.hasAttribute("data-ba-intro") && !reduceMotion) {
      var start = null, from = 100, to = 50, dur = 1000;
      set(from);
      var step = function (t) {
        if (start === null) start = t;
        var p = Math.min(1, (t - start) / dur);
        var e = 1 - Math.pow(1 - p, 3);
        set(from + (to - from) * e);
        if (p < 1) window.requestAnimationFrame(step);
      };
      window.setTimeout(function () { window.requestAnimationFrame(step); }, 350);
    }
  });

  /* Filter für Projektkacheln */
  doc.querySelectorAll("[data-filter-group]").forEach(function (bar) {
    var group = bar.getAttribute("data-filter-group");
    var target = doc.querySelector('[data-filter-target="' + group + '"]');
    if (!target) return;
    var live = doc.createElement("p");
    live.className = "visually-hidden";
    live.setAttribute("aria-live", "polite");
    bar.insertAdjacentElement("afterend", live);
    bar.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-filter]");
      if (!btn) return;
      var f = btn.getAttribute("data-filter");
      bar.querySelectorAll("[data-filter]").forEach(function (b) { b.setAttribute("aria-pressed", String(b === btn)); });
      var shown = 0;
      Array.prototype.forEach.call(target.children, function (tile) {
        var tags = (tile.getAttribute("data-tags") || "").split(/\s+/);
        var show = f === "*" || tags.indexOf(f) !== -1;
        tile.hidden = !show;
        if (show) shown++;
      });
      live.textContent = shown + (shown === 1 ? " Projekt" : " Projekte") + " angezeigt";
    });
  });

  /* Druck-Buttons */
  doc.addEventListener("click", function (e) {
    var p = e.target.closest("[data-print]");
    if (p) { e.preventDefault(); window.print(); }
  });

  /* Einwilligung + Google Tag Manager (nur wenn GTM_ID im Build gesetzt ist).
     Consent Mode v2: Standard "abgelehnt"; "Akzeptieren" und "Ablehnen" gleichwertig. */
  var GTM = window.STEYRER_GTM;
  if (GTM) {
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag("consent", "default", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied", wait_for_update: 500 });
    var loadGtm = function () {
      window.dataLayer.push({ "gtm.start": Date.now(), event: "gtm.js" });
      var s = doc.createElement("script");
      s.async = true;
      s.src = "https://www.googletagmanager.com/gtm.js?id=" + encodeURIComponent(GTM);
      doc.head.appendChild(s);
    };
    var grant = function () {
      window.gtag("consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted", analytics_storage: "granted" });
      loadGtm();
    };
    var choice = null;
    try { choice = window.localStorage.getItem("steyrer_consent"); } catch (err) { /* privat */ }
    var box = null;
    var showBanner = function (focus) {
      if (box) return;
      box = doc.createElement("div");
      box.className = "consent";
      box.setAttribute("role", "region");
      box.setAttribute("aria-label", "Cookie-Einstellungen");
      box.innerHTML = '<div class="container consent__inner"><p>Wir möchten mit Ihrer Zustimmung messen, wie Besucher unsere Seite nutzen und welche Anzeigen zu Anfragen führen (Google Tag Manager, Google Analytics, Google Ads). Mehr in der <a href="/datenschutz/">Datenschutzerklärung</a>.</p>' +
        '<div class="btn-row"><button type="button" class="btn btn--ghost" data-consent="denied">Ablehnen</button><button type="button" class="btn btn--ghost" data-consent="granted">Akzeptieren</button></div></div>';
      doc.body.appendChild(box);
      box.addEventListener("click", function (e) {
        var b = e.target.closest("[data-consent]");
        if (!b) return;
        var v = b.getAttribute("data-consent");
        try { window.localStorage.setItem("steyrer_consent", v); } catch (err) { /* privat */ }
        box.remove();
        box = null;
        if (v === "granted") { if (choice !== "granted") grant(); }
        else if (choice === "granted") {
          /* Widerruf: Google-Dienste stoppen, gemerkte Herkunft löschen; neu laden, damit der Tag Manager nicht mehr läuft */
          window.gtag("consent", "update", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied" });
          try { window.localStorage.removeItem("sb_herkunft"); } catch (err) { /* privat */ }
          window.location.reload();
          return;
        }
        choice = v;
      });
      if (focus) { var f = box.querySelector("button"); if (f) f.focus(); }
    };
    if (choice === "granted") grant();
    else if (choice !== "denied") showBanner(false);
    /* Link "Cookie-Einstellungen" am Seitenende: Entscheidung jederzeit ändern oder widerrufen */
    var legal = doc.querySelector(".footer__legal");
    if (legal) {
      var link = doc.createElement("a");
      link.href = "#cookie-einstellungen";
      link.textContent = "Cookie-Einstellungen";
      link.addEventListener("click", function (e) { e.preventDefault(); showBanner(true); });
      legal.appendChild(link);
    }
  }
})();
