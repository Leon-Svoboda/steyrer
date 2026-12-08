# Steyrer Bau: Bauanleitung für Seiten (verbindlich)

Grundlage: `../Steyrer-Bau-Website-Plan.md` (Kapitel 3, 4, 6, 7, 10, 15). Dieses Dokument legt fest, **wie** Seiten geschrieben werden, damit alles aus einem Guss ist.

## 1. Aufbau

- Seiten liegen in `website/src/pages/` und spiegeln die URL:
  `index.html` → `/`, `gesamtumbau.html` → `/gesamtumbau/`, `leistungen/index.html` → `/leistungen/`, `leistungen/badsanierung.html` → `/leistungen/badsanierung/`, `referenzen/villa-loosdorf.html` → `/referenzen/villa-loosdorf/`
- Build: `python3 website/build.py` → fertige Seite in `website/site/`. Vorschau: `cd website/site && python3 -m http.server 8080`
- Eine Seitendatei enthält **nur** den Front-Matter-Block und danach die `<section>`-Elemente des Inhalts. **Kein** `<html>`, `<head>`, `<main>`, Header, Footer, Breadcrumb, Kontaktblock. Das ergänzt der Build automatisch.
- Eigenes CSS nur in `website/assets/css/parts/<gruppe>.css`, eigenes JS nur in `website/assets/js/parts/<gruppe>.js` (alle Selektoren mit eigener Wurzelklasse, z. B. `.tool-raumklima …`). JS muss sich selbst starten und nichts tun, wenn sein Wurzelelement fehlt. **Nie** `base.css`, `main.js`, `build.py` oder Dateien anderer Gruppen ändern.

### Front Matter (Pflicht, erste Zeilen der Datei)
```
---
title: Gesamtumbau & Sanierung in Graz | Steyrer Bau
description: Wohnung oder Haus in Graz komplett sanieren: ein Ansprechpartner für alle Gewerke, ein Plan, ein Termin. Meisterbetrieb seit 2004.
nav: gesamtumbau
crumb: Gesamtumbau
---
```
- `title` max. ca. 60 Zeichen, `description` ca. 140 bis 155 Zeichen, beide mit "Graz" (außer St.-Pölten- und Rechtsseiten).
- `nav`: einer von `home, gesamtumbau, leistungen, schaden, referenzen, ueber-uns, kontakt` (markiert den Menüpunkt).
- `crumb`: kurzer Name für die Breadcrumb.
- Optional: `kontaktblock: nein` (nur Kontakt, Danke, Rechtliches), `noindex: ja` (nur /danke/).

## 2. Platzhalter-Variablen (immer verwenden, nie ausschreiben)

| Token | ergibt |
|---|---|
| `{{PHONE}}` | 0660 66 12 345 (Anzeige) |
| `{{PHONE_TEL}}` | +436606612345 (nur in `href="tel:{{PHONE_TEL}}"`) |
| `{{EMAIL}}` | office@steyrer-bau.at |
| `{{HOURS}}` | Telefonisch erreichbar: Mo bis Do 8 bis 16.30 Uhr, Fr 8 bis 13 Uhr |
| `{{GRAZ_ADDRESS}}` | Adresse Graz (noch offen, wird als Markierung angezeigt) |
| `{{STP_ADDRESS}}` | Rotheau 2, 3153 Rotheau |
| `{{CONTACT_NAME}}` | Manfred Steyrer |
| `{{CONTACT_ROLE}}` | Geschäftsführer |

## 3. Bausteine (Includes)

Als HTML-Kommentar in eine Seite schreiben, der Build setzt den Baustein ein:

- `<!-- include:cta -->` Buttonpaar "Anfrage senden" + "0660 66 12 345 anrufen" (in einer `.btn-row`)
- `<!-- include:trust -->` Vertrauenszeile (Meisterbetrieb seit 2004, TÜV-zertifiziert, Fassadenpreis 2016, Standorte Graz und St. Pölten). Als eigene Sektion direkt nach dem Hero.
- `<!-- include:hub -->` die **eine dunkle Sektion** "Ein Ansprechpartner statt sechs Firmen" (Grafik Steyrer in der Mitte, eigene Gewerke + Partner). Komplette `<section>`. Nur Startseite und Gesamtumbau.
- `<!-- include:wege -->` Sektion "Zwei Wege zu Ihrer Anfrage": Anrufen **oder** Formular (komplette `<section>`). Für Seiten, die ihren Abschluss besonders betonen wollen.
- `<!-- include:anfrage-form -->` das mehrstufige Anfrageformular (nur auf /kontakt/).
- Der Kontaktblock (Foto + Name Ansprechpartner, Anrufen oder Formular) kommt automatisch ans Seitenende.

## 4. Layout

```html
<section class="section">              <!-- Kalkweiß (Standard) -->
<section class="section section--white"><!-- Weiß: Flächen abwechseln, keine Schatten -->
<section class="section section--tight"><!-- weniger Abstand -->
  <div class="container">               <!-- max. 1240 px; .container--narrow = 820 px für Text -->
```
Raster, asymmetrisch (nie nur 50/50):
```html
<div class="split split--5-7 split--center">   <!-- auch: split--7-5, split--4-8, split--8-4, split--6-6 -->
  <div class="split__a"> … </div>
  <div class="split__b"> … </div>
</div>
```
Mobil wird gestapelt (a über b). `split--media-first` zeigt mobil b zuerst.

Kopf einer Unterseite (immer so beginnen):
```html
<section class="page-hero">
  <div class="container split split--7-5 split--center">
    <div class="split__a stack">
      <h1>Gesamtumbau in Graz: ein Ansprechpartner für alle Gewerke</h1>
      <p class="lead">…</p>
      <!-- include:cta -->
    </div>
    <div class="split__b"> Bild, Platzhalter oder Vorher-Nachher </div>
  </div>
</section>
```

Text: `.stack` (vertikaler Rhythmus), `.prose` (Fließtext mit Listen, max. 68 Zeichen), `.lead` (Einleitung 21 px), `.small`, `.muted`. Abschnittskopf: `<div class="section-head stack"><h2>…</h2><p class="lead">…</p></div>`.

## 5. Bilder

- **Echte Fotos** (nur diese existieren, alle 640 x 427, Projekt "Villa in Loosdorf", Fassade, 1. Platz Österreichischer Fassadenpreis 2016):
  `/assets/img/projekte/villa-loosdorf-fassade-1.jpg` (Fassade schräg, Balkon, grün-weiß, Bäume)
  `/assets/img/projekte/villa-loosdorf-fassade-2.jpg` (Frontansicht mit Garten und Weg)
  `/assets/img/projekte/villa-loosdorf-fassade-3.jpg` (Frontansicht, ganze Fassade)
  Nur für Fassade, Wärmedämmung/Fassade, Referenz Loosdorf, Auszeichnung. **Nie** als Graz, Bad, Innenraum o. Ä. ausgeben.
  ```html
  <figure class="media"><img src="/assets/img/projekte/villa-loosdorf-fassade-1.jpg" alt="…" width="640" height="427" loading="lazy"><figcaption>Villa in Loosdorf, Fassade: 1. Platz Österreichischer Fassadenpreis 2016</figcaption></figure>
  ```
- **Alles andere = Platzhalter** (Fotos liefert der Kunde nach dem Shooting). Die Beschriftung ist gleichzeitig die Shot-Liste, also konkret:
  ```html
  <div class="ph" data-ratio="3:2" role="img" aria-label="Platzhalter für Projektfoto"><span>Foto folgt: Bad nach Sanierung, bodengleiche Dusche (Querformat)</span></div>
  ```
  `data-ratio`: `3:2` (Projekte), `4:5` (Personen), `16:9`, `1:1`. **Nie** KI-Bilder, Stockfotos, externe Bild-URLs.
- **Vorher-Nachher** (Markenzeichen der Seite):
  ```html
  <figure class="ba" data-ba>
    <div class="ba__frame">
      <div class="ba__after"><div class="ph ph--after" role="img" aria-label="Platzhalter Nachher-Foto"><span>Nachher-Foto folgt: Wohnzimmer, gleicher Standpunkt</span></div></div>
      <div class="ba__before"><div class="ph ph--before" role="img" aria-label="Platzhalter Vorher-Foto"><span>Vorher-Foto folgt: Wohnzimmer vor dem Umbau</span></div></div>
    </div>
    <figcaption>Altbauwohnung in Graz, Gesamtumbau</figcaption>
  </figure>
  ```
  (Mit echten Fotos statt `.ph` einfach `<img>` in `.ba__after` / `.ba__before`.) Regler, Beschriftung "Vorher"/"Nachher" und Umschalter erzeugt `main.js` automatisch. Bildunterschrift = was und wo.

## 6. Komponenten

Buttons (Text sagt, was passiert; kein Pfeil, kein Emoji):
```html
<div class="btn-row">
  <a class="btn" href="/kontakt/?leistung=bad#anfrage">Anfrage senden</a>
  <a class="btn btn--call" href="tel:{{PHONE_TEL}}">{{PHONE}} anrufen</a>
</div>
```
`btn--ghost` (Rahmen), `btn--light` (auf dunklem Grund), `btn--lg`. Telefon-Links bekommen automatisch Tracking.
**Anfragen gehen immer zwei Wege: Anrufen oder Formular.** Jede Seite bietet beides an.
Vorbelegung des Formulars: `/kontakt/?leistung=<wert>#anfrage`, Werte: `gesamtumbau, bad, maler, fliesen, boden, trockenbau, daemmung, schimmel, wasserschaden, diagnose, sonstiges`. Zusätzlich `&notiz=<urlencoded Text>` (z. B. Ergebnis eines Tools) wird in die Beschreibung übernommen.

Listen und Punkte:
```html
<ul class="checks"><li>Möbel und Böden abdecken, besenrein übergeben</li></ul>
<div class="points">            <!-- 3 belegte Punkte, mit feiner Linie oben, KEINE Karten -->
  <div class="point"><h3>Doppelter Meisterbetrieb</h3><p>…</p></div>
</div>
```
Leistungsliste (Liste statt Kartenraster, Trennlinien wie Fliesenfugen):
```html
<div class="svc-list">
  <a class="svc" href="/leistungen/badsanierung/">
    <h3 class="svc__name">Badsanierung</h3>
    <p class="svc__text">Komplettes Bad inklusive Installation über Partnerbetrieb</p>
    <div class="svc__media"><div class="ph" data-ratio="3:2" role="img" aria-label="Platzhalter"><span>Foto folgt: fertiges Bad</span></div></div>
  </a>
</div>
```
Ablauf (einzige Stelle mit Nummern, Zähler automatisch):
```html
<ol class="steps">
  <li class="step"><h3 class="step__title">Erstgespräch</h3><p>…</p></li>
</ol>
```
FAQ (Build erzeugt automatisch FAQ-Strukturdaten):
```html
<div class="faq-list">
  <details class="faq"><summary>Wie lange dauert ein Gesamtumbau?</summary><div class="faq__a"><p>…</p></div></details>
</div>
```
Eckdaten: `<dl class="facts"><div><dt>Ort</dt><dd>Loosdorf, Niederösterreich</dd></div>…</dl>`
Zitat: `<blockquote class="quote"><p>…</p><footer>Manfred Steyrer, Geschäftsführer</footer></blockquote>` (nur echte Zitate; erfundene Kundenstimmen sind verboten → stattdessen Platzhalter-Satz `<p class="todo">[KUNDE: Kundenstimme mit Freigabe]</p>`)
Hinweis: `<aside class="note">…</aside>`, Notfall: `<aside class="note note--alert">…</aside>`
Auftraggeber: `<ul class="clients"><li>WAG</li><li>SGN</li>…</ul>`
Projektkacheln mit Filter:
```html
<div class="filter" data-filter-group="ref">
  <button type="button" class="filter__btn" aria-pressed="true" data-filter="*">Alle</button>
  <button type="button" class="filter__btn" aria-pressed="false" data-filter="fassade">Fassade</button>
</div>
<div class="tiles" data-filter-target="ref">
  <a class="tile" href="/referenzen/villa-loosdorf/" data-tags="fassade haus">
    <div class="tile__media"><img …></div>
    <h3 class="tile__title">Fassade einer Villa in Loosdorf</h3>
    <p class="tile__meta">Loosdorf, NÖ · Fassade · 2016</p>
  </a>
</div>
```
Zwei Standorte: `<div class="locations"><div class="location stack">…</div><div class="location stack">…</div></div>`
Auswahl-Kacheln (Tools): `<div class="choices"><label class="choice"><input type="radio" name="x" value="bad"><span>Bad</span></label></div>` (auch `type="checkbox"`), Eingabefeld: `<div class="field"><label for="id">Beschriftung</label><input id="id" class="input" …></div>`
Werkzeug-Fläche: `<div class="tool tool-<name>" data-tool="<name>">…</div>` (weiße Fläche mit feiner Linie). Ergebnis-Aktionen: "Auswahl drucken" (`window.print()`) und "Mit dieser Auswahl anfragen" (Link auf `/kontakt/?leistung=…&notiz=…#anfrage`).
Offene Kundendaten sichtbar markieren: `<span class="todo">[KUNDE: Preis Haus-Check]</span>` (sparsam!).

## 7. Text- und Designregeln (aus dem Plan, Pflicht)

- Sie-Form, österreichisches Deutsch (ausmalen, Vollwärmeschutz, Stiegenhaus, Jänner, Installateur, Bodenleger).
- Konkret statt Floskel. Verboten: "Ihr Partner für …", "Qualität, die begeistert", "nächstes Level", "höchste Qualität", unbelegte Superlative.
- **Nichts erfinden:** keine Kundenstimmen, Bewertungen, Projektzahlen, Preise, Dauern, Namen, Grazer Projekte. Bekannte Fakten stehen in Kapitel 2 des Plans. Fehlt etwas: allgemein formulieren oder `<span class="todo">[KUNDE: …]</span>`.
- Rechtlich vorsichtig: nicht "Baumeister", nicht "Bauleitung/Planung" als Leistung (stattdessen "Projektkoordination", "Koordination aller Gewerke"); nicht "kostenlos", "Garantie", "Notdienst", "24h"; Sachverständiger ohne "gerichtlich"; Versicherungsmakler nur als Qualifikation. Elektro und Installation erledigen "langjährige, konzessionierte Partnerbetriebe".
- Graz vorne (H1, Title, Text, Bezirke wie Geidorf, St. Leonhard, Jakomini, Lend, Eggenberg; Graz-Umgebung wie Seiersberg-Pirka, Gratkorn, Kalsdorf, Lieboch). Story ehrlich: "Seit 2004 Meisterbetrieb in Niederösterreich, jetzt auch in Graz."
- Eine H1 pro Seite, H2 für Abschnitte, Satzschreibung. **Verboten:** Großbuchstaben-Labels über Überschriften, ein einzelnes Wort farbig/kursiv, 01/02/03 außerhalb des Ablaufs, Emojis, Pfeile in Buttons, Deko-Icon-Reihen, Karten mit Schatten, Verläufe, Inline-Styles mit Farben, Animationen.
- Alle internen Links mit Schrägstrich am Ende (`/leistungen/malerarbeiten/`). Nur Seiten aus der Sitemap (Plan 5.1) verlinken.
