# Steyrer Bau – Technik im Detail

Kurzfassung und To-do: [README](../README.md).

Umsetzung des Website-Plans (`Steyrer-Bau-Website-Plan.md`, liegt nicht im Repository): 28 Seiten plus Fehlerseite (404), Design-System „Frisch ausgemalt“ in den Farben des neuen Logos (Rot #C01012, Schiefergrau #3A444C).
Statische Seiten (schnell, sicher) plus ein kleines PHP-Backend für Anfragen, E-Mail-Adressen und das Dashboard.

## Ansehen (lokal)
```
python3 build.py                      # erzeugt ./site/ (nur Python-Standardbibliothek)
```
- **Nur ansehen:** `cd site && python3 -m http.server 8080` → http://localhost:8080 (Formular und Popups laufen im Demo-Modus, nichts wird gespeichert).
- **Mit Backend (Formular, Popups, Dashboard):** PHP 8.1+ mit pdo_sqlite (`brew install php`), dann:
  ```
  export STEYRER_MAIL_MODE=datei                 # Mails NICHT versenden, nur als .eml-Datei ablegen
  export STEYRER_DATA_DIR=/tmp/steyrer-vorschau  # Datenbank, Fotos, Mails der Vorschau
  export STEYRER_SITE_URL=http://localhost:8080
  export STEYRER_ADMIN_HASH="$(php -r 'echo password_hash("vorschau-passwort", PASSWORD_DEFAULT);')"
  php -d sendmail_path=/usr/bin/false -S localhost:8080 -t site
  ```
  Dashboard: http://localhost:8080/admin/ (Benutzer `admin`, Passwort wie oben).
  Ohne `STEYRER_ADMIN_HASH` zeigt `/admin/` die Seite „Dashboard einrichten“ (wie beim ersten Aufruf auf dem Server).
- Popups sofort testen: an jede Seitenadresse `?popup=exit` oder `?popup=slide` anhängen (zählt nicht in der Statistik).

## Anfragen: zwei Wege
- **Anrufen:** Telefonnummer im Header, oben auf jeder Seite, im Kontaktblock und in der fixierten Leiste am Handy („Anrufen | Anfrage“).
- **Formular:** `/kontakt/#anfrage`, 4 Schritte (Leistung, Objekt + Ort, Zeitraum + Beschreibung + Fotos, Kontakt + Rückrufzeit).
  Vorbelegung per Link: `/kontakt/?leistung=bad,fliesen&notiz=...#anfrage` (alle Tools nutzen das).
  `public/anfrage.php` speichert jede Anfrage zuerst in der Datenbank (inkl. Fotos), schickt dann eine Mail mit Foto-Anhängen und Dashboard-Link an office@steyrer-bau.at
  und eine kurze Eingangsbestätigung an den Kunden. Fällt die Datenbank aus: CSV + Mail. Honeypot, Zeitsperre, Limits gegen Spam.

## E-Mail-Adressen sammeln
Angebot: die **Sanierungs-Checkliste** (`/sanierungs-checkliste/`, 2 Seiten zum Ausdrucken, 4 Teile, genau 10 Fragen an jeden Handwerksbetrieb).
- **Exit-Popup** (Desktop: Maus verlässt das Fenster nach oben, frühestens nach 8 s; Handy: schnelles Hochscrollen nach 40 % gelesener Seite und 15 s). Höchstens 1 x in 7 Tagen.
- **Hinweis während des Besuchs** (unten rechts, nicht-modal; nach 40 s oder 55 % Scrolltiefe, frühestens nach 12 s). 1 x pro Sitzung, nach Schließen 3 Tage Pause.
  Am Handy zuerst nur ein schmaler Hinweis über der Anruf-Leiste, das Formular öffnet sich erst auf Tippen.
- Nie auf Kontakt, Danke, Recht, Schimmel, Wasserschaden, Checkliste, E-Mail-Tipps; nie nach einer Eintragung oder Anfrage, nie bei benutztem Formular oder offenem Menü.
  Abschalten pro Seite im Front Matter: `popups: nein`.
- Tipps per E-Mail nur mit **Double-Opt-in** (Häkchen nie vorausgewählt; Link in der Mail → Bestätigungsseite mit Knopf, damit Link-Scanner von Mailprogrammen nichts ungewollt bestätigen). Abmeldelink in jeder Mail.
  Für Werbe-Mails nur Kontakte mit Status **„Tipps: bestätigt“** verwenden.
- Statistik: Anzeigen / Schließen / Eintragungen pro Tag, anonym (keine Cookies, keine IP).
- Hinweis: Plan Punkt 7.10 (Website-Plan, nicht im Repository) schloss Popups aus; sie sind auf Wunsch ergänzt, bewusst zurückhaltend (ein Fenster pro Besuch, Schließen immer sichtbar, keine Tricks).

## Dashboard (`/admin/`)
Übersicht (neue Anfragen, Anfragen und Kontakte 7/30 Tage, Popup-Quoten, Leistungen, Herkunft Google Ads / Kampagne / ohne Kennung),
Anfragen (Status neu → kontaktiert → Besichtigung → Angebot → Auftrag / abgesagt, Notiz, Fotos, Suche, Löschen),
E-Mail-Kontakte (Status der Tipps, Löschen), Popups (30 Tage), CSV-Export (Excel-tauglich).
Login mit Passwort-Hash, Sperre nach 5 Fehlversuchen für 15 min, Abmeldung nach 2 h Inaktivität, CSRF-Schutz, strenge Content-Security-Policy.

## Struktur
- Im Repository nur Quellen: `site/` (Build-Ausgabe) und alle Datenordner (Datenbank, Fotos, Mails, CSV) sind in `.gitignore` ausgeschlossen und werden nie eingecheckt.
- `src/pages/` Seiteninhalte (URL = Dateipfad), `src/partials/` wiederverwendbare Blöcke, Regeln in `COMPONENTS.md`
- `assets/css/base.css` Design-System, `assets/css/parts/` seitenspezifisch (u. a. `popup.css`, `checkliste.css`)
- `assets/js/main.js` Header, Menü, Vorher-Nachher-Regler, Filter, Einwilligung; `assets/js/parts/` Formular, Tools, `popup.js`
- `public/` wird 1:1 ins Webroot kopiert: `anfrage.php`, `api/` (lib.php, config.php, kontakt.php, event.php), `admin/`, `.htaccess`, `.user.ini`
  (bei `python3 build.py --statisch` nicht, siehe „Vorschau auf Vercel“)
- `vercel.json` Einstellungen für die Vorschau auf Vercel; `src/pages/404.html` wird zu `site/404.html` (Fehlerseite für Vercel und Apache)
- Logo `assets/img/logo-steyrer-bau.png`: aus „Maler & Fliesenleger.pdf“ (Rasterbild 2172 × 724) freigestellt; Favicon und Apple-Touch-Icon aus dem Bildzeichen.
- Piktogramme `assets/img/piktogramme.svg` (SVG-Sprite, nachgezeichnet nach Briefpapier und Visitenkarte): Leistungsband `src/partials/leistungsband.html`
  (Startseite unter dem Hero, alle anderen Seiten über dem Footer) und Qualifikationen `src/partials/berufe.html` (Startseite, Über uns).
- Schriften lokal in `assets/fonts/`: Archivo und Atkinson Hyperlegible Next (SIL Open Font License 1.1, Lizenztexte daneben)
- `build.py` Header, Footer, Breadcrumbs, Kontaktblock, SEO (Title, Description, Canonical, JSON-LD), sitemap.xml, robots.txt, Linkprüfung
- Telefonnummer, Adressen, Zeiten zentral in `build.py` (TOKENS) ändern, z. B. sobald die Grazer 0316-Nummer da ist
- Tracking: `GTM_ID` in `build.py` eintragen, dann erscheint der Einwilligungs-Banner (Akzeptieren/Ablehnen gleichwertig, Consent Mode v2). Ohne ID wird nichts geladen.
  gclid/UTM werden nur nach Einwilligung im Browser gespeichert (TKG 2021 § 165 Abs. 3).

## Vorschau auf Vercel (ohne PHP)
Vercel baut die Seite bei jedem Push auf `main` selbst: `vercel.json` setzt den Build-Befehl `python3 build.py --statisch` und den Ausgabeordner `site/`
(in den Vercel-Projekteinstellungen muss dafür nichts eingetragen werden; Root Directory leer lassen).
Vercel führt kein PHP aus, deshalb fehlt dort der PHP-Teil (`anfrage.php`, `api/`, `admin/`), sonst läge der Quelltext offen. Das heißt:
- Das Anfrageformular sendet nichts. Nach dem letzten Schritt erklärt es das und bietet Anruf und eine vorbereitete E-Mail mit allen Angaben an.
- Die E-Mail-Fenster (Exit-Popup, Hinweis) speichern keine Adresse, sondern bieten die Checkliste direkt an. Kein Dashboard.
- Alle Seiten tragen „noindex“ (Meta-Tag und `X-Robots-Tag`), damit Google die Vorschau nicht neben der echten Website aufnimmt.

Für den Livebetrieb mit Formular, E-Mail-Kontakten und Dashboard: PHP-Webspace, siehe unten. Lokal ansehen wie auf Vercel:
`python3 build.py --statisch && cd site && python3 -m http.server 8080` (danach `python3 build.py` für den normalen Build).

## Veröffentlichen
1. `python3 build.py`, dann den **Inhalt** von `site/` auf den Webspace laden (PHP 8.1+, pdo_sqlite; Apache mit .htaccess).
2. `api/config.php` auf dem Server anpassen: `mail_to`, `mail_from` (Adresse der eigenen Domain), `site_url`.
3. Passwort setzen: `/admin/` aufrufen → „Dashboard einrichten“ erzeugt den Passwort-Hash → in `api/config.php` bei `admin_password_hash` eintragen.
   Den Hash nur in der Datei **auf dem Server** eintragen: `public/api/config.php` im Repository bleibt ohne Hash und ohne Zugangsdaten.
4. Datenordner: standardmäßig `steyrer-daten/` **neben** dem Webroot (nicht abrufbar). Geht das beim Hoster nicht, wird `_daten/` im Webroot mit Zugriffssperre angelegt;
   besser in `config.php` bei `data_dir` einen Ordner außerhalb des Webroots eintragen. Regelmäßig sichern (enthält Anfragen und Fotos).
5. Mail-Zustellung prüfen: eine Test-Anfrage schicken; SPF/DKIM für die Absenderadresse beim Hoster einrichten. Große Fotos: `.user.ini` setzt die Upload-Grenzen.
6. HTTPS: `.htaccess` leitet auf https um (bei „zu vielen Weiterleitungen“ den Block auskommentieren und HTTPS im Hosting-Panel erzwingen).
7. Weiterleitungen der alten URLs stehen in `public/.htaccess` (aus dem Website-Plan). Vor dem Launch die alte Seite crawlen und fehlende ergänzen.

## Bilder
Echt sind bisher nur das Logo und 3 Fotos der Villa in Loosdorf (Fassadenpreis 2016, von der alten Seite, Metadaten entfernt).
Alle anderen Bildflächen sind beschriftete Platzhalter: **die Beschriftung ist die Shot-Liste fürs Fotoshooting.**
Vorher-Nachher: Platzhalter durch `<img>` in `.ba__before` / `.ba__after` ersetzen.

## Offene Punkte vom Kunden (81, gelb markiert auf der Seite)
Aktuelle Liste jederzeit erzeugen: `grep -rhoE '\[(KUNDE|PRÜFEN):[^]]*\]' src build.py | sort -u`
- [PRÜFEN: AGB aus dem bisherigen PDF übernommen (Stand 2015). Vor Veröffentlichung rechtlich prüfen lassen, insbesondere Regiestundensatz, Verzugszinsen und Klauseln gegenüber Verbrauchern nach KSchG; aktuelles PDF zum Download ergänzen] (agb.html)
- [KUNDE: Regiestundensatz aktuell?] (agb.html)
- [PRÜFEN: im AGB-PDF steht ATU 58011323] (agb.html)
- [KUNDE: Bankverbindung aktuell?] (agb.html)
- [KUNDE: Dauer] (bauwerksdiagnostik.html)
- [KUNDE: Preis Haus-Check, Wohnung und Haus] (bauwerksdiagnostik.html)
- [KUNDE: Lieferzeit Bericht] (bauwerksdiagnostik.html)
- [KUNDE: exakte Bezeichnung Sachverständiger] (bauwerksdiagnostik.html)
- [PRÜFEN: Datenschutzerklärung vor Veröffentlichung rechtlich prüfen lassen, insbesondere Hosting-Anbieter, Formular-Speicherung und eingesetzte Google-Dienste] (datenschutz.html)
- [KUNDE: Speicherdauer mit Hoster klären, z. B. 14 Tage] (datenschutz.html)
- [KUNDE: Name und Sitz des Hosting-Anbieters (Österreich oder EU)] (datenschutz.html)
- [KUNDE: Frist festlegen, z. B. 12 Monate] (datenschutz.html)
- [KUNDE: Aufbewahrungsdauer in GA4 festlegen, z. B. 14 Monate] (datenschutz.html)
- [KUNDE: Frist festlegen] (datenschutz.html)
- [PRÜFEN: Speicherdauer und Nachweis der Einwilligung rechtlich prüfen lassen] (datenschutz.html)
- [PRÜFEN: Einordnung der Speicherung im Browser rechtlich prüfen lassen] (datenschutz.html)
- [KUNDE: Löschfristen für Anfragen, Fotos und Eintragungen festlegen] (datenschutz.html)
- [PRÜFEN: Abschnitt vor Veröffentlichung rechtlich prüfen lassen] (datenschutz.html)
- [KUNDE: Datum der Veröffentlichung] (datenschutz.html)
- [KUNDE: Häufigkeit festlegen, z. B. höchstens einmal im Monat] (e-mail-tipps.html)
- [KUNDE: Optionen abgleichen, nur zeigen, was verlegt wird] (fliesen-planer.html)
- [KUNDE: Prozentwerte für Verschnitt bestätigen] (fliesen-planer.html)
- [KUNDE: Gibt es einen Partner-Schauraum in Graz? Dann hier nennen.] (fliesen-planer.html)
- [KUNDE: eigene Projektfotos je Optik liefern, danach nach Optik filterbar] (fliesen-planer.html)
- [KUNDE: Name Grazer Ansprechpartner] (fuer-hausverwaltungen.html)
- [KUNDE: Reaktionszeiten für Rückmeldung, Besichtigung und Schadensfälle festlegen] (fuer-hausverwaltungen.html)
- [KUNDE: Freigabe für Namen und Logos] (fuer-hausverwaltungen.html, standorte/st-poelten.html)
- [KUNDE: Firmenpräsentation als PDF liefern, dann Download-Link ergänzen] (fuer-hausverwaltungen.html)
- [KUNDE: Ort und Jahr des Projekts] (gesamtumbau.html)
- [KUNDE: Ort, Jahr] (gesamtumbau.html, leistungen/projektkoordination.html)
- [KUNDE: Projekt, Ort, Umfang, Jahr] (gesamtumbau.html)
- [KUNDE: Name Partnerbetrieb Elektro, Freigabe] (gesamtumbau.html)
- [KUNDE: Name Partnerbetrieb Installation, Freigabe] (gesamtumbau.html)
- [PRÜFEN: Impressum vor Veröffentlichung rechtlich prüfen lassen] (impressum.html)
- [KUNDE: Schreibweise Rotheau oder Eschenau laut Firmenbuch festlegen] (impressum.html)
- [KUNDE: Adresse Standort Graz] (impressum.html, index.html, kontakt.html, standorte/graz.html, ueber-uns.html)
- [PRÜFEN: Betriebsstätte Graz gewerberechtlich gemeldet? Erst dann hier anführen] (impressum.html)
- [KUNDE: Titel exakt angeben] (impressum.html)
- [PRÜFEN: Das AGB-PDF nennt ATU 58011323, richtige Nummer bestätigen] (impressum.html)
- [PRÜFEN: zuständige Behörde laut Gewerbeschein bestätigen, bei Sitz im Bezirk Lilienfeld ggf. BH Lilienfeld] (impressum.html)
- [KUNDE: Gesellschafter und Anteile laut Firmenbuch] (impressum.html)
- [KUNDE: Fotograf und Nutzungsrechte für neue Fotos angeben] (impressum.html)
- [KUNDE: kurzes Zitat von Manfred Steyrer, z. B. warum er Sanierungen aus einer Hand anbietet] (index.html)
- [KUNDE: Freigabe für Namen und Logos der Auftraggeber] (index.html, referenzen/index.html)
- [KUNDE: Google-Bewertungen einbinden, sobald das Unternehmensprofil Graz aktiv ist] (index.html)
- [KUNDE: Adresse Graz und Link zu Google Maps ergänzen] (kontakt.html)
- [KUNDE: Paket Badsanierung bestätigen (Umfang, ab-Preis, Badgröße)] (leistungen/badsanierung.html)
- [KUNDE: Gewerbeberechtigung bzw. Partner für Parkett- und Bodenlegerarbeiten bestätigen, Liste der Beläge abgleichen] (leistungen/bodenverlegung.html)
- [KUNDE: Projekt, Ort] (leistungen/bodenverlegung.html, leistungen/fliesenleger.html, leistungen/trockenbau.html)
- [KUNDE: Beistellung erlaubt? Partner-Schauraum in Graz?] (leistungen/fliesenleger.html)
- [KUNDE: Regelung Beistellung und Schauraum bestätigen] (leistungen/fliesenleger.html)
- [KUNDE: Vertragsmodell mit Partnerbetrieben bestätigen] (leistungen/projektkoordination.html)
- [KUNDE: Gewerbliche Deckung für Trockenbau bestätigen (eigene Berechtigung oder Partnerbetrieb)] (leistungen/trockenbau.html)
- [KUNDE: Gewerbliche Deckung für Vollwärmeschutz und Gerüst bestätigen (eigene Berechtigung oder Partnerbetrieb)] (leistungen/waermedaemmung-fassade.html)
- [KUNDE: Vorher-Foto vorhanden?] (leistungen/waermedaemmung-fassade.html)
- [KUNDE: mindestens 5 weitere Projekte mit Fotos und Eckdaten] (referenzen/index.html)
- [KUNDE: Umfang der Arbeiten, z. B. Fassadenfläche, Untergrund, Arbeitsschritte] (referenzen/villa-loosdorf.html)
- [KUNDE: Dauer der Ausführung] (referenzen/villa-loosdorf.html)
- [KUNDE: Jahr der Ausführung] (referenzen/villa-loosdorf.html)
- [KUNDE: Zustand der Fassade vor Beginn, Wünsche der Eigentümer, besondere Anforderungen am Objekt] (referenzen/villa-loosdorf.html)
- [KUNDE: Ausgeführte Arbeitsschritte, z. B. Untergrundprüfung, Ausbesserung, Dämmung ja oder nein, Putz und Anstrichsystem, Farbabstimmung mit den Eigentümern] (referenzen/villa-loosdorf.html)
- [KUNDE: Vorher-Fotos vom gleichen Standpunkt, falls vorhanden, für einen Vorher-Nachher-Vergleich] (referenzen/villa-loosdorf.html)
- [KUNDE: Kundenstimme mit Freigabe] (referenzen/villa-loosdorf.html)
- [KUNDE: Inhalt freigeben] (sanierungs-checkliste.html)
- [KUNDE: Ort und Projekt] (schimmelsanierung.html)
- [KUNDE: exakte Zertifikatsbezeichnung, Stelle, Gültigkeit] (schimmelsanierung.html, wasserschaden.html)
- [KUNDE: Fotos auch per WhatsApp? Wenn ja, Nummer bestätigen] (schimmelsanierung.html)
- [KUNDE: Kosten für Besichtigung und Messung] (schimmelsanierung.html)
- [KUNDE: Grazer Festnetznummer (0316) und eigene E-Mail für Graz, falls vorhanden] (standorte/graz.html)
- [KUNDE: Grazer Adresse liefern, dann Link "Route in Google Maps öffnen" ergänzen] (standorte/graz.html)
- [KUNDE: Name, Funktion und Foto des Grazer Ansprechpartners] (standorte/graz.html)
- [KUNDE: Einsatzradius rund um Graz bestätigen] (standorte/graz.html)
- [KUNDE: Grazer Projekte mit Freigabe, sobald vorhanden] (standorte/graz.html)
- [KUNDE: Schreibweise der Adresse festlegen (Rotheau oder Eschenau laut Firmenbuch) und Bezeichnung "Standort St. Pölten" bestätigen] (standorte/st-poelten.html)
- [KUNDE: Einsatzradius in Niederösterreich bestätigen] (standorte/st-poelten.html)
- [KUNDE: Entwurf, aus 30-Minuten-Interview ersetzen] (ueber-uns.html)
- [KUNDE: exakte Bezeichnung] (ueber-uns.html)
- [KUNDE: Zertifikatsname, Stelle, Gültigkeit] (ueber-uns.html)
- [KUNDE: Name und Funktion Ansprechpartner Graz] (ueber-uns.html)
- [KUNDE: Name und Funktion] (ueber-uns.html)
- [KUNDE: Namen der Partnerbetriebe mit Freigabe] (ueber-uns.html)
