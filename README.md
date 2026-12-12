# Steyrer Bau – Website

Neue Website für **Steyrer Bau** (steyrer-bau.at), Maler & Fliesenleger, Graz und St. Pölten.
Vorschau: https://steyrer.vercel.app/ (nur zum Ansehen, Formulare senden dort nichts).

## Stand

**Fertig**
- 28 Seiten und eine 404-Seite, Design mit neuem Logo, Logofarben und Piktogrammen (wie Briefpapier und Visitenkarte)
- Anfrageformular in 4 Schritten mit Foto-Upload, E-Mail-Popups (Sanierungs-Checkliste), Dashboard unter `/admin/`
- SEO-Grundlagen: Titel, Beschreibungen, Sitemap, strukturierte Daten

**Fehlt noch:** PHP-Hosting (damit Anfragen per Mail ankommen), echte Fotos, Angaben vom Kunden. Siehe To-do.

## To-do

1. **PHP-Hosting einrichten.** Formular, E-Mail-Kontakte und Dashboard brauchen PHP 8.1+ mit pdo_sqlite und Apache (`.htaccess`).
   Vercel kann kein PHP, dort läuft nur die Vorschau.
2. **E-Mail an Manfred bei jeder Anfrage.** Ist schon programmiert (`public/anfrage.php`): Die Anfrage wird gespeichert und per Mail
   an `office@steyrer-bau.at` geschickt, Fotos im Anhang (bis 12 MB pro Mail, alle Fotos zusätzlich im Dashboard).
   Der Kunde bekommt eine Eingangsbestätigung. Einrichten:
   - in `api/config.php` auf dem Server `mail_to` (Empfänger) und `mail_from` (Absender mit eigener Domain) setzen
   - SPF/DKIM für die Absender-Domain beim Hoster aktivieren
   - eine Testanfrage mit Foto schicken und prüfen, ob sie ankommt
3. **Dashboard-Passwort.** `/admin/` aufrufen, „Passwort-Hash erzeugen“ klicken und den Hash in `api/config.php` bei
   `admin_password_hash` eintragen. Nur auf dem Server, nie ins Repository (es ist öffentlich).
4. **Fotos einsetzen.** 92 Platzhalter „Foto folgt: …“, die Beschriftung ist die Shot-Liste: `grep -rn "Foto folgt" src`
   - Foto nach `assets/img/` legen (JPG, lange Seite ca. 1600 px, unter 300 KB)
   - in der Seite `<div class="ph" …>…</div>` ersetzen durch
     `<img src="/assets/img/…" alt="Was ist zu sehen" width="…" height="…" loading="lazy">`
   - Vorher/Nachher: `<img>` in `.ba__before` und `.ba__after` (siehe `COMPONENTS.md`). Keine Stock- oder KI-Bilder.
5. **Angaben vom Kunden.** 80 offene Punkte, auf der Seite gelb markiert:
   `grep -rhoE '\[(KUNDE|PRÜFEN):[^]]*\]' src build.py | sort -u`
   Dazu **Telefonnummer klären:** Visitenkarte 0660/6612344, Website 0660 66 12 345 (ändern in `build.py`, `TOKENS`).
   Und **Bankverbindung in den AGB prüfen** (`src/pages/agb.html`): dort steht Volksbank, auf dem Briefpapier RAIKA.
6. **Recht.** Impressum und Datenschutz prüfen lassen, Hosting-Anbieter in der Datenschutzerklärung eintragen.
7. **Livegang.** Domain auf den neuen Webspace umstellen. Weiterleitungen der alten Adressen stehen in `public/.htaccess`;
   vorher die alte Seite crawlen und fehlende ergänzen.
8. Optional: Google Tag Manager (`GTM_ID` in `build.py`, dann erscheint der Cookie-Banner), Google-Unternehmensprofil, Search Console.

## Bauen und ansehen

```
python3 build.py                          # erzeugt site/ (nur Python 3, keine Pakete)
cd site && python3 -m http.server 8080    # http://localhost:8080
```

Mit PHP-Backend lokal testen: siehe [docs/TECHNIK.md](docs/TECHNIK.md).

## Veröffentlichen

1. `python3 build.py`
2. den **Inhalt** von `site/` auf den Webspace hochladen (FTP/SFTP)
3. `api/config.php` auf dem Server anpassen (To-do 2 und 3)
4. Testanfrage schicken

Änderungen immer in `src/`, `assets/`, `public/` oder `build.py`, nie direkt in `site/` (wird bei jedem Build neu erzeugt).

## Wo ist was

| Was | Wo |
|---|---|
| Seiten (eine Datei = eine Seite) | `src/pages/` |
| Telefon, E-Mail, Adressen, Name | `build.py` → `TOKENS` |
| Wiederkehrende Blöcke (Formular, Kontaktblock, Piktogramm-Leiste) | `src/partials/` |
| Design, Logo, Piktogramme | `assets/css/`, `assets/img/` |
| Formular-Versand, E-Mail-Kontakte, Dashboard | `public/` (`anfrage.php`, `api/`, `admin/`) |
| Bausteine und Regeln für neue Seiten | `COMPONENTS.md` |
| Alle technischen Details | `docs/TECHNIK.md` |
