<?php
/*
 * Steyrer Bau – Konfiguration für Formular, E-Mail-Kontakte und Admin-Dashboard.
 * Für lokale Tests können Werte per Umgebungsvariable überschrieben werden (siehe lib.php).
 */
declare(strict_types=1);

return [
    'site_url'            => 'https://www.steyrer-bau.at',   // ohne Schrägstrich am Ende
    'mail_to'             => 'office@steyrer-bau.at',        // Empfänger neuer Anfragen
    'mail_from'           => 'no-reply@steyrer-bau.at',      // Absender (SPF/DKIM für diese Domain einrichten)
    'mail_from_name'      => 'Steyrer Bau',
    // 'mail'  = Versand über PHP mail() (Produktion)
    // 'datei' = nichts versenden, Mails nur als .eml in <Datenverzeichnis>/mails/ ablegen (Test)
    'mail_mode'           => 'mail',
    // Admin-Zugang (/admin/): Hash auf der Admin-Seite unter "Dashboard einrichten" (Knopf "Passwort-Hash erzeugen") erzeugen und hier eintragen.
    // Solange der Hash leer ist, bleibt das Dashboard gesperrt.
    'admin_user'          => 'admin',
    'admin_password_hash' => '',
    // Datenverzeichnis (SQLite-Datenbank, Fotos, Test-Mails). Leer = Ordner "steyrer-daten" NEBEN dem Webroot.
    'data_dir'            => '',
    'timezone'            => 'Europe/Vienna',
];
