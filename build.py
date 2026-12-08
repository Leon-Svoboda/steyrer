#!/usr/bin/env python3
"""Steyrer Bau – statischer Build.

Aufruf:   python3 build.py              -> erzeugt ./site/ für einen PHP-Webspace (mit Anfrage-Versand, E-Mail-Kontakten, Dashboard)
          python3 build.py --statisch   -> ./site/ ohne PHP-Teil, als Vorschau auf Hosts ohne PHP (Vercel, siehe vercel.json):
                                           Formular und E-Mail-Fenster senden dort nichts, sondern bieten Anruf, vorbereitete
                                           E-Mail bzw. die Checkliste direkt an; alle Seiten bekommen "noindex".
Vorschau: cd site && python3 -m http.server 8080  -> http://localhost:8080
Seiten:   src/pages/**.html  (Front Matter + <section>-Inhalt, siehe COMPONENTS.md); src/pages/404.html wird zu site/404.html
"""
import datetime
import hashlib
import html
import json
import os
import re
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
SRC = ROOT / "src" / "pages"
PARTIALS = ROOT / "src" / "partials"
ASSETS = ROOT / "assets"
PUBLIC = ROOT / "public"
FINAL = ROOT / "site"
OUT = ROOT / f".site-build-{os.getpid()}"  # erst fertig bauen, dann austauschen (parallele Builds sicher)
BASE_URL = "https://www.steyrer-bau.at"
GTM_ID = ""  # z. B. "GTM-XXXXXXX": erst eintragen, wenn Consent-Banner + Datenschutz freigegeben sind

TOKENS = {
    "PHONE": "0660 66 12 345",
    "PHONE_TEL": "+436606612345",
    "EMAIL": "office@steyrer-bau.at",
    "HOURS": "Telefonisch erreichbar: Mo bis Do 8 bis 16.30 Uhr, Fr 8 bis 13 Uhr",
    "HOURS_SHORT": "Mo bis Do 8 bis 16.30 Uhr, Fr 8 bis 13 Uhr",
    "GRAZ_ADDRESS": '<span class="todo">[KUNDE: Adresse Standort Graz]</span>',
    "STP_ADDRESS": "Rotheau 2, 3153 Rotheau",
    "CONTACT_NAME": "Manfred Steyrer",
    "CONTACT_TITEL": "Dipl. Bw. Manfred Steyrer, MBA MSc",  # wie auf der Visitenkarte
    "CONTACT_ROLE": "Geschäftsführer",
    "CONTACT_FACH": "Sachverständiger &amp; Bauleiter",
    "YEAR": str(datetime.date.today().year),
}

# Vorbelegung des Formulars je Seite (Kontaktblock, Header-Button, mobile Leiste)
LEISTUNG_BY_URL = {
    "/gesamtumbau/": "gesamtumbau", "/leistungen/badsanierung/": "bad", "/leistungen/malerarbeiten/": "maler",
    "/leistungen/fliesenleger/": "fliesen", "/leistungen/bodenverlegung/": "boden", "/leistungen/trockenbau/": "trockenbau",
    "/leistungen/waermedaemmung-fassade/": "daemmung", "/leistungen/projektkoordination/": "gesamtumbau",
    "/schimmelsanierung/": "schimmel", "/wasserschaden/": "wasserschaden", "/bauwerksdiagnostik/": "diagnose",
    "/fliesen-planer/": "fliesen",
}

NAV = [
    ("gesamtumbau", "Gesamtumbau", "/gesamtumbau/", None),
    ("leistungen", "Leistungen", "/leistungen/", [
        ("Alle Leistungen im Überblick", "/leistungen/"),
        ("Badsanierung", "/leistungen/badsanierung/"),
        ("Malerarbeiten", "/leistungen/malerarbeiten/"),
        ("Fliesenleger", "/leistungen/fliesenleger/"),
        ("Bodenverlegung", "/leistungen/bodenverlegung/"),
        ("Trockenbau", "/leistungen/trockenbau/"),
        ("Wärmedämmung & Fassade", "/leistungen/waermedaemmung-fassade/"),
        ("Projektkoordination", "/leistungen/projektkoordination/"),
        None,
        ("Fliesen-Planer", "/fliesen-planer/"),
        ("Alle Planungshilfen", "/tools/"),
    ]),
    ("schaden", "Schaden & Diagnose", None, [
        ("Schimmelsanierung", "/schimmelsanierung/"),
        ("Wasserschaden", "/wasserschaden/"),
        ("Bauwerksdiagnostik", "/bauwerksdiagnostik/"),
        None,
        ("Raumklima-Check", "/schimmelsanierung/#raumklima-check"),
        ("Notfallhelfer Wasserschaden", "/wasserschaden/#notfallhelfer"),
    ]),
    ("referenzen", "Referenzen", "/referenzen/", None),
    ("ueber-uns", "Über uns", "/ueber-uns/", [
        ("Über uns", "/ueber-uns/"),
        ("Für Hausverwaltungen", "/fuer-hausverwaltungen/"),
        ("Standort Graz", "/standorte/graz/"),
        ("Standort St. Pölten", "/standorte/st-poelten/"),
    ]),
    ("kontakt", "Kontakt", "/kontakt/", None),
]

# Seiten ohne Popups: Akutfälle, Kontakt, Rechtliches, die Checkliste selbst
NO_POPUPS = {"/kontakt/", "/danke/", "/impressum/", "/datenschutz/", "/agb/", "/wasserschaden/", "/schimmelsanierung/",
             "/sanierungs-checkliste/", "/e-mail-tipps/"}

PARENTS = {"leistungen": ("Leistungen", "/leistungen/"), "referenzen": ("Referenzen", "/referenzen/")}

LOGO = '<img src="/assets/img/logo-steyrer-bau.png" alt="Steyrer-bau.at, Maler &amp; Fliesenleger: Sanierung aus einer Hand, seit 2004" width="600" height="175"{extra}>'


def esc(s):
    return html.escape(s, quote=True)


def parse_page(path):
    text = path.read_text(encoding="utf-8")
    meta = {}
    m = re.match(r"\s*---\s*\n(.*?)\n---\s*\n", text, re.S)
    if m:
        for line in m.group(1).splitlines():
            if ":" in line:
                k, v = line.split(":", 1)
                meta[k.strip().lower()] = v.strip()
        text = text[m.end():]
    return meta, text


def url_for(path):
    rel = path.relative_to(SRC).with_suffix("")
    parts = list(rel.parts)
    if parts[-1] == "index":
        parts = parts[:-1]
    return "/" + "/".join(parts) + ("/" if parts else "")


def include(text, depth=0):
    def rep(m):
        name = m.group(1)
        f = PARTIALS / f"{name}.html"
        if not f.exists():
            WARN.append(f"Include fehlt: {name}")
            return f"<!-- include fehlt: {name} -->"
        return include(f.read_text(encoding="utf-8"), depth + 1) if depth < 3 else f.read_text(encoding="utf-8")
    return re.sub(r"<!--\s*include:([\w\-]+)\s*-->", rep, text)


def nav_html(active, url):
    items = []
    for key, label, href, sub in NAV:
        cls = "nav__link" + (" is-active" if key == active else "")
        cur = ' aria-current="page"' if href == url else ""
        if sub:
            subitems = []
            for s in sub:
                if s is None:
                    subitems.append('<li class="subnav__sep" role="separator"></li>')
                    continue
                sc = ' class="is-active" aria-current="page"' if s[1] == url else ""
                subitems.append(f'<li><a href="{s[1]}"{sc}>{esc(s[0])}</a></li>')
            sid = f"subnav-{key}"
            if href:
                top = (f'<a class="{cls}" href="{href}"{cur}>'
                       f'{esc(label)}<span class="nav__caret" aria-hidden="true"></span></a>')
            else:
                top = (f'<button class="{cls}" type="button" aria-expanded="false" aria-controls="{sid}" data-subnav>'
                       f'{esc(label)}<span class="nav__caret" aria-hidden="true"></span></button>')
            items.append(f'<li class="nav__item">{top}<div class="subnav" id="{sid}"><ul>{"".join(subitems)}</ul></div></li>')
        else:
            items.append(f'<li class="nav__item"><a class="{cls}" href="{href}"{cur}>{esc(label)}</a></li>')
    return f'<nav class="nav" aria-label="Hauptnavigation"><ul class="nav__list">{"".join(items)}</ul></nav>'


def menu_html(active, url, anfrage_href):
    rows = []
    for key, label, href, sub in NAV:
        cls = "menu-panel__link" + (" is-active" if key == active else "")
        head = f'<a class="{cls}" href="{href}">{esc(label)}</a>' if href else f'<p class="{cls}">{esc(label)}</p>'
        subl = ""
        if sub:
            li = []
            for s in sub:
                if s is None or s[1] == href:
                    continue
                sc = ' class="is-active" aria-current="page"' if s[1] == url else ""
                li.append(f'<li><a href="{s[1]}"{sc}>{esc(s[0])}</a></li>')
            subl = f'<ul class="menu-panel__sub">{"".join(li)}</ul>'
        rows.append(f"<li>{head}{subl}</li>")
    return f'''<div class="menu-panel" id="menu-panel" hidden>
  <div class="container">
    <ul class="menu-panel__list">{"".join(rows)}</ul>
    <div class="menu-panel__actions">
      <a class="btn btn--call btn--lg" href="tel:{{{{PHONE_TEL}}}}">{{{{PHONE}}}} anrufen</a>
      <a class="btn btn--lg" href="{anfrage_href}">Anfrage senden</a>
    </div>
    <p class="menu-panel__meta">{{{{HOURS}}}}<br>Standorte: <a href="/standorte/graz/">Graz</a> und <a href="/standorte/st-poelten/">St. Pölten</a></p>
  </div>
</div>'''


def header_html(active, url, anfrage_href):
    return f'''<a class="skip" href="#inhalt">Zum Inhalt springen</a>
<div class="topbar">
  <div class="container header__wrap topbar__inner">
    <p>Standorte: <a href="/standorte/graz/">Graz</a><span class="topbar__sep" aria-hidden="true">|</span><a href="/standorte/st-poelten/">St. Pölten</a></p>
    <p>{{{{HOURS}}}}</p>
  </div>
</div>
<header class="site-header" data-header>
  <div class="container header__wrap header__inner">
    <a class="brand" href="/">{LOGO.format(extra=' fetchpriority="high"')}</a>
    {nav_html(active, url)}
    <div class="header__actions">
      <a class="header__phone" href="tel:{{{{PHONE_TEL}}}}">{{{{PHONE}}}}</a>
      <a class="btn btn--sm header__cta" href="{anfrage_href}">Anfrage senden</a>
      <a class="header__call-m" href="tel:{{{{PHONE_TEL}}}}">Anrufen</a>
      <button class="header__menu" type="button" aria-expanded="false" aria-controls="menu-panel" data-menu-toggle>Menü</button>
    </div>
  </div>
</header>
{menu_html(active, url, anfrage_href)}'''


FOOTER = '''<footer class="site-footer">
  <div class="container">
    <div class="footer__grid">
      <div class="footer__brand">
        <a class="footer__logo" href="/">''' + LOGO.format(extra=' loading="lazy"') + '''</a>
        <p>Sanierung aus einer Hand. Seit 2004.<br>Meisterbetrieb für Maler- und Fliesenlegerarbeiten, mit Standorten in Graz und St. Pölten.</p>
        <div class="btn-row">
          <a class="btn btn--call" href="tel:{{PHONE_TEL}}">{{PHONE}} anrufen</a>
          <a class="btn" href="/kontakt/#anfrage">Anfrage senden</a>
        </div>
      </div>
      <div>
        <h2 class="footer__h">Standort Graz</h2>
        <address>Steyrer Bau Graz<br>{{GRAZ_ADDRESS}}<br>Telefon <a class="footer__phone" href="tel:{{PHONE_TEL}}">{{PHONE}}</a><br><a href="mailto:{{EMAIL}}">{{EMAIL}}</a></address>
        <p>{{HOURS_SHORT}}</p>
        <p><a href="/standorte/graz/">Standortseite Graz</a></p>
      </div>
      <div>
        <h2 class="footer__h">Standort St. Pölten</h2>
        <address>Steyrer Malerei &amp; Fliesenleger GmbH<br>Rotheau 2<br>3153 Rotheau<br>Telefon <a class="footer__phone" href="tel:{{PHONE_TEL}}">{{PHONE}}</a><br><a href="mailto:{{EMAIL}}">{{EMAIL}}</a></address>
        <p>{{HOURS_SHORT}}</p>
        <p><a href="/standorte/st-poelten/">Standortseite St. Pölten</a></p>
      </div>
      <div>
        <h2 class="footer__h">Leistungen</h2>
        <ul class="footer__list">
          <li><a href="/gesamtumbau/">Gesamtumbau</a></li>
          <li><a href="/leistungen/badsanierung/">Badsanierung</a></li>
          <li><a href="/leistungen/malerarbeiten/">Malerarbeiten</a></li>
          <li><a href="/leistungen/fliesenleger/">Fliesenleger</a></li>
          <li><a href="/leistungen/bodenverlegung/">Bodenverlegung</a></li>
          <li><a href="/leistungen/trockenbau/">Trockenbau</a></li>
          <li><a href="/leistungen/waermedaemmung-fassade/">Wärmedämmung &amp; Fassade</a></li>
          <li><a href="/schimmelsanierung/">Schimmelsanierung</a></li>
          <li><a href="/wasserschaden/">Wasserschaden</a></li>
          <li><a href="/bauwerksdiagnostik/">Bauwerksdiagnostik</a></li>
        </ul>
      </div>
      <div>
        <h2 class="footer__h">Unternehmen</h2>
        <ul class="footer__list">
          <li><a href="/ueber-uns/">Über uns</a></li>
          <li><a href="/referenzen/">Referenzen</a></li>
          <li><a href="/fuer-hausverwaltungen/">Für Hausverwaltungen</a></li>
          <li><a href="/leistungen/projektkoordination/">Projektkoordination</a></li>
          <li><a href="/fliesen-planer/">Fliesen-Planer</a></li>
          <li><a href="/tools/">Planungshilfen</a></li>
          <li><a href="/kontakt/">Kontakt</a></li>
        </ul>
      </div>
    </div>
    <div class="footer__certs">
      <span>Meisterbetrieb seit 2004</span>
      <span>TÜV-zertifiziert für Schimmel- und Wasserschadensanierung</span>
      <span>1. Platz Österreichischer Fassadenpreis 2016</span>
    </div>
    <div class="footer__legal">
      <span>© {{YEAR}} Steyrer Malerei &amp; Fliesenleger GmbH</span>
      <span>FN 353795m, LG St. Pölten</span>
      <span>UID ATU66061227</span>
      <a href="/impressum/">Impressum</a>
      <a href="/datenschutz/">Datenschutz</a>
      <a href="/agb/">AGB</a>
    </div>
  </div>
</footer>'''


def callbar_html(anfrage_href):
    return f'''<div class="callbar" role="region" aria-label="Schnellkontakt">
  <a class="callbar__btn callbar__btn--call" href="tel:{{{{PHONE_TEL}}}}">Anrufen</a>
  <a class="callbar__btn callbar__btn--form" href="{anfrage_href}">Anfrage</a>
</div>'''


def org_graph():
    org_id = BASE_URL + "/#organisation"
    return [
        {
            "@type": "Organization", "@id": org_id, "name": "Steyrer Bau",
            "legalName": "Steyrer Malerei & Fliesenleger GmbH", "url": BASE_URL + "/",
            "logo": BASE_URL + "/assets/img/logo-steyrer-bau.png", "foundingDate": "2004",
            "email": TOKENS["EMAIL"], "telephone": TOKENS["PHONE_TEL"],
            "vatID": "ATU66061227", "award": "1. Platz Österreichischer Fassadenpreis 2016",
            "founder": {"@type": "Person", "name": "Manfred Steyrer", "honorificPrefix": "Dipl. Bw.", "honorificSuffix": "MBA MSc",
                        "jobTitle": "Sachverständiger und Bauleiter"},
        },
        {
            "@type": "HomeAndConstructionBusiness", "@id": BASE_URL + "/standorte/st-poelten/#standort",
            "name": "Steyrer Bau St. Pölten", "parentOrganization": {"@id": org_id},
            "url": BASE_URL + "/standorte/st-poelten/", "telephone": TOKENS["PHONE_TEL"], "email": TOKENS["EMAIL"],
            "address": {"@type": "PostalAddress", "streetAddress": "Rotheau 2", "postalCode": "3153",
                        "addressLocality": "Rotheau", "addressRegion": "Niederösterreich", "addressCountry": "AT"},
            "areaServed": ["St. Pölten", "Bezirk Melk", "Bezirk Lilienfeld"],
            "image": BASE_URL + "/assets/img/projekte/villa-loosdorf-fassade-1.jpg",
        },
        {
            # Adresse Graz ergänzen, sobald vorhanden [KUNDE]
            "@type": "HomeAndConstructionBusiness", "@id": BASE_URL + "/standorte/graz/#standort",
            "name": "Steyrer Bau Graz", "parentOrganization": {"@id": org_id},
            "url": BASE_URL + "/standorte/graz/", "telephone": TOKENS["PHONE_TEL"], "email": TOKENS["EMAIL"],
            "areaServed": ["Graz", "Graz-Umgebung"],
            "image": BASE_URL + "/assets/img/projekte/villa-loosdorf-fassade-1.jpg",
        },
    ]


def strip_tags(s):
    s = re.sub(r"<[^>]+>", " ", s)
    return re.sub(r"\s+", " ", html.unescape(s)).strip()


def faq_schema(content):
    items = re.findall(r'<details class="faq"[^>]*>\s*<summary>(.*?)</summary>(.*?)</details>', content, re.S)
    if not items:
        return None
    return {"@type": "FAQPage", "mainEntity": [
        {"@type": "Question", "name": strip_tags(q), "acceptedAnswer": {"@type": "Answer", "text": strip_tags(a)}}
        for q, a in items]}


def tokens(text):
    for k, v in TOKENS.items():
        text = text.replace("{{" + k + "}}", v)
    return text


def nur_fuer_php(rel):
    """Dateien aus public/, die nur auf einem PHP-Server Sinn ergeben: fehlen bei --statisch (sonst läge dort Quelltext offen)."""
    return rel.suffix == ".php" or rel.name in (".htaccess", ".user.ini") or rel.parts[0] in ("admin", "api")


WARN = []


def build(statisch=False):
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir(parents=True)

    # Assets bündeln
    (OUT / "assets" / "css").mkdir(parents=True)
    (OUT / "assets" / "js").mkdir(parents=True)
    css = (ASSETS / "fonts" / "fonts.css").read_text(encoding="utf-8") + "\n" + (ASSETS / "css" / "base.css").read_text(encoding="utf-8")
    for f in sorted((ASSETS / "css" / "parts").glob("*.css")):
        css += f"\n/* ---- parts/{f.name} ---- */\n" + f.read_text(encoding="utf-8")
    js = (ASSETS / "js" / "main.js").read_text(encoding="utf-8") if (ASSETS / "js" / "main.js").exists() else ""
    for f in sorted((ASSETS / "js" / "parts").glob("*.js")):
        js += f"\n/* ---- parts/{f.name} ---- */\n;" + f.read_text(encoding="utf-8")
    (OUT / "assets" / "css" / "style.css").write_text(css, encoding="utf-8")
    (OUT / "assets" / "js" / "site.js").write_text(js, encoding="utf-8")
    ver = hashlib.sha1((css + js).encode()).hexdigest()[:8]
    shutil.copytree(ASSETS / "img", OUT / "assets" / "img")
    shutil.copytree(ASSETS / "fonts", OUT / "assets" / "fonts", ignore=shutil.ignore_patterns("*.css"))
    if PUBLIC.exists():
        for f in PUBLIC.rglob("*"):
            if f.is_file():
                if statisch and nur_fuer_php(f.relative_to(PUBLIC)):
                    continue
                dst = OUT / f.relative_to(PUBLIC)
                dst.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(f, dst)

    pages = []
    for path in sorted(SRC.rglob("*.html")):
        meta, content = parse_page(path)
        url = url_for(path)
        pages.append((path, meta, content, url))

    titles = {url: meta.get("crumb") or meta.get("title", "").split("|")[0].strip() for _, meta, _, url in pages}
    ids_by_url, links = {}, []
    sitemap = []

    for path, meta, content, url in pages:
        rel = path.relative_to(ROOT)
        for key in ("title", "description"):
            if not meta.get(key):
                WARN.append(f"{rel}: '{key}' fehlt im Front Matter")
        title = meta.get("title", "Steyrer Bau")
        desc = meta.get("description", "")
        if len(title) > 65:
            WARN.append(f"{rel}: Title {len(title)} Zeichen (max. ca. 60)")
        if desc and not (110 <= len(desc) <= 170):
            WARN.append(f"{rel}: Description {len(desc)} Zeichen (ca. 150)")
        active = meta.get("nav", "")
        is_404 = url == "/404/"  # Fehlerseite: liegt als /404.html im Webroot, wird unter beliebigen Adressen ausgeliefert
        noindex = meta.get("noindex", "").lower() in ("ja", "yes", "true")
        popups_on = url not in NO_POPUPS and meta.get("popups", "ja").lower() not in ("nein", "no", "false")
        show_cb = meta.get("kontaktblock", "ja").lower() not in ("nein", "no", "false")
        leistung = meta.get("leistung") or LEISTUNG_BY_URL.get(url)
        anfrage_href = f"/kontakt/?leistung={leistung}#anfrage" if leistung else "/kontakt/#anfrage"

        body = include(content)
        h1s = len(re.findall(r"<h1[\s>]", body))
        if h1s != 1:
            WARN.append(f"{rel}: {h1s} x <h1> (genau 1 erwartet)")

        crumbs_html, crumb_ld = "", None
        if url != "/" and not is_404:
            trail = [("Startseite", "/")]
            first = url.strip("/").split("/")[0]
            if first in PARENTS and url != PARENTS[first][1]:
                trail.append(PARENTS[first])
            trail.append((titles.get(url) or title, url))
            lis = "".join(
                f'<li><a href="{u}">{esc(n)}</a></li>' if i < len(trail) - 1 else f'<li aria-current="page">{esc(n)}</li>'
                for i, (n, u) in enumerate(trail))
            crumbs_html = f'<nav class="crumbs" aria-label="Brotkrümelnavigation"><div class="container"><ol>{lis}</ol></div></nav>'
            crumb_ld = {"@type": "BreadcrumbList", "itemListElement": [
                {"@type": "ListItem", "position": i + 1, "name": n, "item": BASE_URL + u} for i, (n, u) in enumerate(trail)]}

        cb = ""
        if show_cb:
            cb = include("<!-- include:kontaktblock -->").replace('href="/kontakt/#anfrage"', f'href="{anfrage_href}"')

        graph = org_graph()
        if not is_404:
            graph.append({"@type": "WebPage", "@id": BASE_URL + url, "url": BASE_URL + url, "name": title,
                          "description": desc, "inLanguage": "de-AT", "isPartOf": {"@id": BASE_URL + "/#organisation"}})
        if crumb_ld:
            graph.append(crumb_ld)
        fq = faq_schema(body)
        if fq:
            graph.append(fq)
        ld = json.dumps({"@context": "https://schema.org", "@graph": graph}, ensure_ascii=False, indent=None)

        gtm = ""
        if GTM_ID:
            gtm = f'<script>window.STEYRER_GTM="{GTM_ID}";</script>'

        doc = f'''<!DOCTYPE html>
<html lang="de-AT"{' data-statisch' if statisch else ''}>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{esc(title)}</title>
<meta name="description" content="{esc(desc)}">
{'' if is_404 else f'<link rel="canonical" href="{BASE_URL}{url}">'}
{'<meta name="robots" content="noindex, follow">' if noindex or statisch else ''}
<meta property="og:type" content="website">
<meta property="og:locale" content="de_AT">
<meta property="og:site_name" content="Steyrer Bau">
<meta property="og:title" content="{esc(title)}">
<meta property="og:description" content="{esc(desc)}">
{'' if is_404 else f'<meta property="og:url" content="{BASE_URL}{url}">'}
<meta property="og:image" content="{BASE_URL}/assets/img/projekte/villa-loosdorf-fassade-1.jpg">
<meta name="theme-color" content="#FFFFFF">
<link rel="icon" href="/assets/img/favicon.png" type="image/png">
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
<link rel="preload" href="/assets/fonts/archivo-normal-500-800-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/atkinson-hyperlegible-next-normal-400-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/style.css?v={ver}">
<script>document.documentElement.classList.add("js");</script>
{gtm}
<script type="application/ld+json">{ld}</script>
</head>
<body class="page-{(url.strip('/').replace('/', '-') or 'home')}" data-popups="{'ja' if popups_on else 'nein'}">
{header_html(active, url, anfrage_href)}
<main id="inhalt" tabindex="-1">
{crumbs_html}
{body}
{cb}
</main>
{'' if url == '/' else include('<!-- include:leistungsband -->')}
{FOOTER}
{callbar_html(anfrage_href)}
<script src="/assets/js/site.js?v={ver}" defer></script>
</body>
</html>
'''
        doc = tokens(doc)
        doc = re.sub(r"\n{3,}", "\n\n", doc)
        left = set(re.findall(r"\{\{[A-Z_]+\}\}", doc)) | set(re.findall(r"<!--\s*include:[\w\-]+\s*-->", doc))
        if left:
            WARN.append(f"{rel}: unaufgelöst {sorted(left)}")
        if is_404:
            target = OUT / "404.html"
        else:
            target = OUT / url.strip("/") / "index.html" if url != "/" else OUT / "index.html"
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(doc, encoding="utf-8")
        ids_by_url[url] = set(re.findall(r'\sid="([^"]+)"', doc))
        links += [(rel, h) for h in re.findall(r'href="(/[^"]*)"', doc)]
        if not noindex:
            sitemap.append(url)

    # Interne Links prüfen
    for rel, href in links:
        path_part, _, frag = href.partition("#")
        path_part = path_part.split("?")[0]
        if path_part.startswith("/assets/") or path_part.endswith(".php") or path_part.startswith(("/admin/", "/api/")):
            if not (OUT / path_part.lstrip("/")).exists():
                WARN.append(f"{rel}: Datei fehlt {href}")
            continue
        if path_part not in ids_by_url:
            WARN.append(f"{rel}: toter Link {href}")
        elif frag and frag not in ids_by_url[path_part]:
            WARN.append(f"{rel}: Anker fehlt {href}")

    today = datetime.date.today().isoformat()
    sm = "".join(f"<url><loc>{BASE_URL}{u}</loc><lastmod>{today}</lastmod></url>" for u in sorted(sitemap))
    (OUT / "sitemap.xml").write_text(
        f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">{sm}</urlset>\n', encoding="utf-8")
    (OUT / "robots.txt").write_text(f"User-agent: *\nDisallow: /danke/\nDisallow: /admin/\nDisallow: /api/\nSitemap: {BASE_URL}/sitemap.xml\n", encoding="utf-8")

    for attempt in range(8):
        try:
            old = ROOT / f".site-old-{os.getpid()}-{attempt}"
            if FINAL.exists():
                FINAL.rename(old)
            OUT.rename(FINAL)
            shutil.rmtree(old, ignore_errors=True)
            break
        except OSError:
            continue
    print(f"Build fertig: {len(pages)} Seiten -> {FINAL}" + (" (statisch, ohne PHP-Teil)" if statisch else ""))
    for w in sorted(set(WARN)):
        print("  WARNUNG:", w)
    return 0


if __name__ == "__main__":
    args = sys.argv[1:]
    unbekannt = [a for a in args if a != "--statisch"]
    if unbekannt:
        sys.exit(f"Unbekannte Option: {' '.join(unbekannt)}  (erlaubt: --statisch)")
    sys.exit(build(statisch="--statisch" in args))
