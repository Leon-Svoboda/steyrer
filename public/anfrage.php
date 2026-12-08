<?php
/**
 * Steyrer Bau: Empfang des Anfrageformulars (/kontakt/#anfrage)
 * Ablauf: prüfen → Rate-Limit → in SQLite speichern → Fotos ablegen → interne Mail (Fotos als Anhang)
 * → Eingangsbestätigung an den Kunden. Fällt die Datenbank aus, wird wie bisher als CSV gespeichert.
 * Eine Anfrage gilt als angenommen, wenn sie gespeichert ODER per Mail verschickt wurde.
 */
declare(strict_types=1);

// Fehlerdetails (Pfade, SQL) nie an den Browser, nur ins Fehlerprotokoll
ini_set('display_errors', '0');

require __DIR__ . '/api/lib.php';

const SB_ANFRAGE_MIN_SECONDS = 3;                 // Mindestzeit zwischen Anzeige und Absenden
const SB_ANFRAGE_MAX_FILES   = 5;
const SB_ANFRAGE_MAX_BYTES   = 8 * 1024 * 1024;   // 8 MB je Foto
const SB_ANFRAGE_URL_OK      = '/danke/';
const SB_ANFRAGE_URL_FEHLER  = '/kontakt/?fehler=1#anfrage';
const SB_ANFRAGE_TELEFON     = '0660 66 12 345';
const SB_ANFRAGE_FIRMA       = 'Steyrer Malerei & Fliesenleger GmbH · Rotheau 2, 3153 Rotheau · FN 353795m · office@steyrer-bau.at';
const SB_ANFRAGE_MIME_EXT    = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heif',
];
const SB_ANFRAGE_TRACKING = ['gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'landingpage', 'referrer'];
const SB_ANFRAGE_MAIL_ANHANG_MAX = 12 * 1024 * 1024; // Fotos als Anhang je interner Mail (größere Mails lehnen viele Server ab)
const SB_ANFRAGE_BESTAETIGUNG_MAX = 3;              // Eingangsbestätigungen je Adresse in 24 Stunden

/* ---------------- Hilfsfunktionen ---------------- */
/** POST-Feld als Zeichenkette (Arrays und Fremdtypen → leer, ohne PHP-Warnung). */
function sb_anfrage_post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

/** ini-Größe wie "8M" in Bytes. */
function sb_anfrage_ini_bytes(string $key): int
{
    $v = trim((string) ini_get($key));
    if ($v === '' || !preg_match('/^(\d+)\s*([KMG]?)/i', $v, $m)) {
        return 0;
    }
    return (int) $m[1] * match (strtoupper($m[2])) { 'G' => 1073741824, 'M' => 1048576, 'K' => 1024, default => 1 };
}

/** Tatsächliche Höchstgröße je Foto (Server-Einstellung kann kleiner sein als 8 MB). */
function sb_anfrage_max_bytes(): int
{
    $ini = sb_anfrage_ini_bytes('upload_max_filesize');
    return $ini > 0 ? min(SB_ANFRAGE_MAX_BYTES, $ini) : SB_ANFRAGE_MAX_BYTES;
}

/** Text ohne Links/Adressen? (Freitext aus dem Formular landet sonst in Mails an fremde Adressen.) */
function sb_anfrage_harmlos(string $v): bool
{
    return !preg_match('~(://|www\.|@|\b[a-z0-9-]+\.[a-z]{2,}\b)~i', $v);
}

/** Höchstens $max Eingangsbestätigungen je Adresse in 24 Stunden (gespeichert wird nur ein Hash). */
function sb_anfrage_bestaetigung_erlaubt(string $email): bool
{
    $db = steyrer_db();
    $now = time();
    $key = substr(hash('sha256', 'anfrage-mail|' . strtolower($email) . '|' . __DIR__), 0, 32);
    $st = $db->prepare('SELECT COUNT(*) FROM rate_limit WHERE bucket = ? AND schluessel = ? AND zeit >= ?');
    $st->execute(['anfrage_mail', $key, $now - 86400]);
    if ((int) $st->fetchColumn() >= SB_ANFRAGE_BESTAETIGUNG_MAX) {
        return false;
    }
    $db->prepare('INSERT INTO rate_limit (bucket, schluessel, zeit) VALUES (?, ?, ?)')->execute(['anfrage_mail', $key, $now]);
    return true;
}
function sb_anfrage_respond(bool $ok, string $error = '', int $status = 200): never
{
    if (steyrer_wants_json()) {
        steyrer_json($ok ? ['ok' => true] : ['ok' => false, 'error' => $error], $ok ? 200 : ($status >= 400 ? $status : 422));
    }
    header('Cache-Control: no-store');
    header('Location: ' . ($ok ? SB_ANFRAGE_URL_OK : SB_ANFRAGE_URL_FEHLER), true, 303);
    exit;
}

/** CSV-Ersatzspeicher, falls die Datenbank nicht erreichbar ist. */
function sb_anfrage_save_csv(array $row): bool
{
    $dirs = [];
    try {
        $dirs[] = steyrer_data_path('anfragen-csv');
    } catch (Throwable $e) {
        error_log('[anfrage] Datenverzeichnis nicht verfügbar: ' . $e->getMessage());
    }
    $dirs[] = dirname(__DIR__) . '/anfragen';            // außerhalb des Webroots (wie bisher)
    $dirs[] = __DIR__ . '/anfragen-daten';                // letzter Ausweg, per .htaccess gesperrt
    foreach ($dirs as $i => $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            continue;
        }
        if (!is_writable($dir)) {
            continue;
        }
        if ($i === count($dirs) - 1 && !is_file($dir . '/.htaccess')) {
            // Ordner im Webroot nur verwenden, wenn die Sperre wirklich angelegt werden konnte
            if (@file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n") === false) {
                continue;
            }
            @file_put_contents($dir . '/index.html', '');
        }
        $file = $dir . '/anfragen.csv';
        $isNew = !is_file($file);
        $fh = @fopen($file, 'ab');
        if (!$fh) {
            continue;
        }
        $ok = false;
        if (flock($fh, LOCK_EX)) {
            if ($isNew) {
                fwrite($fh, "\xEF\xBB\xBF"); // BOM, damit Excel Umlaute richtig zeigt
                fputcsv($fh, array_keys($row), ';', '"', '\\');
            }
            $ok = fputcsv($fh, array_map(static fn($v) => steyrer_csv_safe((string) $v), array_values($row)), ';', '"', '\\') !== false;
            fflush($fh);
            flock($fh, LOCK_UN);
        }
        fclose($fh);
        if ($ok) {
            return true;
        }
    }
    return false;
}

function sb_anfrage_herkunft(array $t): string
{
    if ($t['gclid'] !== '' || $t['gbraid'] !== '' || $t['wbraid'] !== '') {
        return 'Google Ads';
    }
    if ($t['utm_source'] !== '') {
        return $t['utm_source'] . ($t['utm_medium'] !== '' ? ' / ' . $t['utm_medium'] : '');
    }
    if ($t['referrer'] !== '') {
        $host = parse_url($t['referrer'], PHP_URL_HOST);
        return 'Verweis von ' . (is_string($host) && $host !== '' ? $host : $t['referrer']);
    }
    return 'Direkt oder unbekannt';
}

/* ---------------- Ablauf ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    if (steyrer_wants_json()) {
        sb_anfrage_respond(false, 'Nur POST erlaubt.', 405);
    }
    header('Location: /kontakt/#anfrage', true, 303);
    exit;
}

// Gesamtgröße überschritten: PHP verwirft dann $_POST komplett
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    while (ob_get_level() > 0) {   // gepufferte Start-Warnung von PHP verwerfen
        ob_end_clean();
    }
    sb_anfrage_respond(false, 'Die Fotos sind zusammen zu groß. Bitte senden Sie weniger oder kleinere Fotos.', 413);
}

// Spam-Schutz 1: Honeypot (nur Bots füllen das Feld). Still „erfolgreich“ antworten.
if (isset($_POST['website']) && (!is_string($_POST['website']) || trim($_POST['website']) !== '')) {
    sb_anfrage_respond(true);
}

// Spam-Schutz 2: Mindestzeit (Zeitstempel kommt per JavaScript; ohne JS fehlt er, dann keine Prüfung).
// Der Zeitstempel stammt von der Uhr des Besuchers: Liegt er in der Zukunft (Uhr geht vor), wird nicht verworfen,
// sonst gingen echte Anfragen still verloren.
$ts = sb_anfrage_post('ts');
if ($ts !== '' && ctype_digit($ts) && strlen($ts) <= 15) {
    $elapsed = microtime(true) - ((int) $ts / 1000);
    if ($elapsed >= 0 && $elapsed < SB_ANFRAGE_MIN_SECONDS) {
        sb_anfrage_respond(true);
    }
}

// Werte einlesen
$leistungIn = $_POST['leistung'] ?? [];
if (!is_array($leistungIn)) {
    $leistungIn = [$leistungIn];
}
$leistungKeys = [];
foreach ($leistungIn as $l) {
    if (is_string($l) && isset(STEYRER_LEISTUNGEN[$l]) && !in_array($l, $leistungKeys, true)) {
        $leistungKeys[] = $l;
    }
}
$leistungLabels = array_map(static fn($k) => STEYRER_LEISTUNGEN[$k], $leistungKeys);

$objektKey    = sb_anfrage_post('objekt');
$objektKey    = isset(STEYRER_OBJEKTE[$objektKey]) ? $objektKey : '';
$plz          = steyrer_clean_line($_POST['plz'] ?? '', 10);
$ort          = steyrer_clean_line($_POST['ort'] ?? '', 80);
$zeitKey      = sb_anfrage_post('zeitraum');
$zeitKey      = isset(STEYRER_ZEITRAEUME[$zeitKey]) ? $zeitKey : '';
$beschreibung = steyrer_clean_text($_POST['beschreibung'] ?? '');
$name         = steyrer_clean_line($_POST['name'] ?? '', 120);
$telefon      = steyrer_clean_line($_POST['telefon'] ?? '', 40);
$emailRaw     = steyrer_clean_line($_POST['email'] ?? '', 190);
$rueckKey     = sb_anfrage_post('rueckruf');
$rueckKey     = isset(STEYRER_RUECKRUF[$rueckKey]) ? $rueckKey : 'egal';
$zustimmung   = ($_POST['zustimmung'] ?? '') === 'ja';
$email        = ($emailRaw !== '' && steyrer_valid_email($emailRaw)) ? $emailRaw : '';

$tracking = [];
foreach (SB_ANFRAGE_TRACKING as $k) {
    $tracking[$k] = steyrer_clean_line($_POST[$k] ?? '', 500);
}

// Validierung
$errors = [];
if (!$leistungKeys) {
    $errors[] = 'Bitte wählen Sie mindestens eine Leistung aus.';
}
if ($objektKey === '') {
    $errors[] = 'Bitte wählen Sie das Objekt aus.';
}
if (!preg_match('/^\d{4,5}$/', $plz)) {
    $errors[] = 'Bitte geben Sie eine gültige Postleitzahl ein.';
}
if ($ort === '') {
    $errors[] = 'Bitte geben Sie den Ort ein.';
}
if ($name === '') {
    $errors[] = 'Bitte geben Sie Ihren Namen ein.';
}
if (strlen(preg_replace('/\D/', '', $telefon) ?? '') < 6 || preg_match('/[^\d\s+()\/.\-]/', $telefon)) {
    $errors[] = 'Bitte geben Sie eine gültige Telefonnummer ein.';
}
if ($emailRaw !== '' && $email === '') {
    $errors[] = 'Bitte prüfen Sie die E-Mail-Adresse.';
}
if (!$zustimmung) {
    $errors[] = 'Bitte bestätigen Sie die Zustimmung zur Datenverarbeitung.';
}

// Fotos prüfen (Inhalt per finfo, nicht per Dateiname)
$uploads = [];
$fIn = $_FILES['fotos'] ?? null;
if (is_array($fIn) && isset($fIn['name'], $fIn['error'], $fIn['tmp_name'], $fIn['size'])) {
    // Auch ein einzelnes Feld "fotos" (ohne []) annehmen; verschachtelte Felder (fotos[a][b]) gelten als Fehler
    $f = is_array($fIn['name']) ? $fIn : array_map(static fn($v) => [$v], $fIn);
    $count = 0;
    $maxBytes = sb_anfrage_max_bytes();
    $maxText = rtrim(rtrim(number_format($maxBytes / 1048576, 1, ',', ''), '0'), ',') . ' MB';
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach (array_keys((array) $f['name']) as $i) {
        $errRaw = $f['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        $err = is_int($errRaw) ? $errRaw : UPLOAD_ERR_CANT_WRITE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $count++;
        if ($count > SB_ANFRAGE_MAX_FILES) {
            $errors[] = 'Bitte senden Sie höchstens ' . SB_ANFRAGE_MAX_FILES . ' Fotos.';
            break;
        }
        $size = $f['size'][$i] ?? 0;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (is_int($size) && $size > $maxBytes)) {
            $errors[] = 'Ein Foto ist zu groß. Bitte senden Sie Fotos mit höchstens ' . $maxText . ' je Foto.';
            continue;
        }
        $tmp = $f['tmp_name'][$i] ?? '';
        if ($err !== UPLOAD_ERR_OK || !is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
            $errors[] = 'Ein Foto konnte nicht hochgeladen werden.';
            continue;
        }
        $mime = (string) $finfo->file($tmp);
        if (!isset(SB_ANFRAGE_MIME_EXT[$mime])) {
            $errors[] = 'Bitte senden Sie nur Fotos (JPG, PNG, WEBP oder HEIC).';
            continue;
        }
        $uploads[] = ['tmp' => $tmp, 'mime' => $mime, 'ext' => SB_ANFRAGE_MIME_EXT[$mime]];
    }
}

if ($errors) {
    sb_anfrage_respond(false, implode(' ', array_unique($errors)), 422);
}

// Rate-Limit: höchstens 10 Anfragen pro Stunde je Aufrufer (ohne Datenbank keine Prüfung)
try {
    if (!steyrer_rate_limit('anfrage', 10, 3600)) {
        sb_anfrage_respond(false, 'Es wurden in kurzer Zeit sehr viele Anfragen gesendet. Bitte versuchen Sie es später noch einmal oder rufen Sie uns an: ' . SB_ANFRAGE_TELEFON . '.', 429);
    }
} catch (Throwable $e) {
    error_log('[anfrage] Rate-Limit nicht prüfbar: ' . $e->getMessage());
}

/* ---------------- In der Datenbank speichern ---------------- */
$now = steyrer_now();
$id = 0;
$db = null;
try {
    $db = steyrer_db();
    $st = $db->prepare('INSERT INTO anfragen (erstellt, status, leistungen, objekt, plz, ort, zeitraum, beschreibung, name, telefon, email, rueckruf, fotos,
        gclid, gbraid, wbraid, utm_source, utm_medium, utm_campaign, utm_term, utm_content, landingpage, referrer, mail_ok)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
    $st->execute(array_merge(
        [$now, 'neu', implode(',', $leistungKeys), $objektKey, $plz, $ort, $zeitKey, $beschreibung, $name, $telefon, $email, $rueckKey, '[]'],
        array_values($tracking)
    ));
    $id = (int) $db->lastInsertId();
} catch (Throwable $e) {
    error_log('[anfrage] Datenbank nicht verfügbar: ' . $e->getMessage());
    $db = null;
    $id = 0;
}

/* ---------------- Fotos ablegen ---------------- */
$attachments = [];
$gespeichert = [];
foreach ($uploads as $n => $u) {
    $path = $u['tmp'];
    if ($id > 0) {
        try {
            $dir = steyrer_data_path('fotos/' . $id);
            $file = sprintf('foto-%d-%s.%s', $n + 1, steyrer_token(4), $u['ext']);
            if (is_dir($dir) && @move_uploaded_file($u['tmp'], $dir . '/' . $file)) {
                @chmod($dir . '/' . $file, 0640);
                $gespeichert[] = $file;
                $path = $dir . '/' . $file;
            } else {
                error_log('[anfrage] Foto konnte nicht verschoben werden (Anfrage ' . $id . ').');
            }
        } catch (Throwable $e) {
            error_log('[anfrage] Fotoordner nicht verfügbar: ' . $e->getMessage());
        }
    }
    $attachments[] = [
        'name' => sprintf('foto-%d.%s', $n + 1, $u['ext']), 'mime' => $u['mime'], 'path' => $path,
        'size' => (int) @filesize($path), 'gespeichert' => $path !== $u['tmp'],
    ];
}
if ($db && $id > 0 && $gespeichert) {
    try {
        $db->prepare('UPDATE anfragen SET fotos = ? WHERE id = ?')->execute([json_encode($gespeichert), $id]);
    } catch (Throwable $e) {
        error_log('[anfrage] Fotoliste nicht gespeichert: ' . $e->getMessage());
    }
}

/* ---------------- CSV-Ersatz, wenn die Datenbank nicht ging ---------------- */
$csvOk = false;
if ($id === 0) {
    $csvOk = sb_anfrage_save_csv([
        'datum'        => $now,
        'status'       => 'neu',
        'leistungen'   => implode(', ', $leistungLabels),
        'objekt'       => STEYRER_OBJEKTE[$objektKey],
        'plz'          => $plz,
        'ort'          => $ort,
        'zeitraum'     => $zeitKey !== '' ? STEYRER_ZEITRAEUME[$zeitKey] : 'Keine Angabe',
        'beschreibung' => str_replace("\n", ' / ', $beschreibung),
        'name'         => $name,
        'telefon'      => $telefon,
        'email'        => $email,
        'rueckruf'     => STEYRER_RUECKRUF[$rueckKey],
        'fotos'        => (string) count($uploads),
    ] + $tracking);
    if (!$csvOk) {
        error_log('[anfrage] Auch die CSV-Speicherung ist fehlgeschlagen.');
    }
}

/* ---------------- Interne Mail ---------------- */
$zeit = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $now);
$lines = [
    'Neue Anfrage über die Website (' . ($zeit ? $zeit->format('d.m.Y, H:i') : $now) . ' Uhr)',
    '',
    'Leistung:      ' . implode(', ', $leistungLabels),
    'Objekt:        ' . STEYRER_OBJEKTE[$objektKey],
    'Ort:           ' . $plz . ' ' . $ort,
    'Zeitraum:      ' . ($zeitKey !== '' ? STEYRER_ZEITRAEUME[$zeitKey] : 'Keine Angabe'),
    '',
    'Beschreibung:',
    $beschreibung !== '' ? $beschreibung : '(keine)',
    '',
    'Name:          ' . $name,
    'Telefon:       ' . $telefon,
    'E-Mail:        ' . ($email !== '' ? $email : '(keine)'),
    'Rückruf:       ' . STEYRER_RUECKRUF[$rueckKey],
    'Fotos:         ' . count($uploads) . (count($uploads) ? ' (im Anhang)' : ''),
    '',
    '--- Herkunft ---',
    'Herkunft:      ' . sb_anfrage_herkunft($tracking),
];
foreach ($tracking as $k => $v) {
    if ($v !== '') {
        $lines[] = str_pad($k . ':', 15) . $v;
    }
}
$lines[] = '';
if ($id > 0) {
    $lines[] = 'Im Dashboard öffnen: ' . steyrer_site_url('/admin/?ansicht=anfragen&id=' . $id);
} elseif ($csvOk) {
    $lines[] = 'Achtung: Die Datenbank war nicht erreichbar. Die Anfrage wurde ersatzweise in der CSV-Liste gespeichert.';
} else {
    $lines[] = 'Achtung: Die Anfrage konnte nicht gespeichert werden. Diese E-Mail ist die einzige Kopie.';
}

// Anhänge begrenzen: Gespeicherte Fotos, die die Mail zu groß machen würden, bleiben nur im Dashboard.
// Nicht gespeicherte Fotos (Datenbank ausgefallen) werden immer angehängt, die Mail ist dann die einzige Kopie.
$anhang = [];
$anhangBytes = 0;
$nurDashboard = [];
foreach ($attachments as $a) {
    if ($a['gespeichert'] && $anhangBytes + $a['size'] > SB_ANFRAGE_MAIL_ANHANG_MAX) {
        $nurDashboard[] = $a['name'];
        continue;
    }
    $anhangBytes += $a['size'];
    $anhang[] = ['name' => $a['name'], 'mime' => $a['mime'], 'path' => $a['path']];
}
if ($nurDashboard) {
    $lines = str_replace('Fotos:         ' . count($uploads) . ' (im Anhang)', 'Fotos:         ' . count($uploads) . ' (' . count($anhang) . ' im Anhang)', $lines);
    $lines[] = 'Nicht angehängt (zu groß für eine E-Mail, im Dashboard abrufbar): ' . implode(', ', $nurDashboard);
}

$subject = 'Neue Anfrage: ' . implode(', ', $leistungLabels) . ' – ' . $ort;
$mailOk = false;
try {
    $mailOk = steyrer_send_mail((string) steyrer_config('mail_to'), $subject, implode("\n", $lines), [
        'reply_to'    => $email,
        'attachments' => $anhang,
    ]);
    // Abgelehnt (z. B. wegen der Größe)? Dann wenigstens die Angaben ohne Fotos schicken.
    if (!$mailOk && $anhang) {
        error_log('[anfrage] Interne Mail mit Fotos fehlgeschlagen, neuer Versuch ohne Anhänge.');
        $lines[] = 'Hinweis: Die Fotos konnten nicht angehängt werden'
            . ($gespeichert ? ' und sind nur im Dashboard abrufbar.' : '.');
        $mailOk = steyrer_send_mail((string) steyrer_config('mail_to'), $subject, implode("\n", $lines), ['reply_to' => $email]);
    }
} catch (Throwable $e) {
    error_log('[anfrage] Mailfehler: ' . $e->getMessage());
}
if (!$mailOk) {
    error_log('[anfrage] Interne Mail fehlgeschlagen' . ($id > 0 ? ' (Anfrage ' . $id . ' ist gespeichert).' : '.'));
}
if ($db && $id > 0) {
    try {
        $db->prepare('UPDATE anfragen SET mail_ok = ? WHERE id = ?')->execute([$mailOk ? 1 : 0, $id]);
    } catch (Throwable $e) {
        error_log('[anfrage] mail_ok nicht gespeichert: ' . $e->getMessage());
    }
}

// Nichts hat geklappt: Anfrage ist verloren, Kunde soll anrufen
if ($id === 0 && !$csvOk && !$mailOk) {
    sb_anfrage_respond(false, 'Die Anfrage konnte gerade nicht versendet werden. Bitte rufen Sie uns an unter ' . SB_ANFRAGE_TELEFON . ' oder schreiben Sie an office@steyrer-bau.at.', 500);
}

/* ---------------- Eingangsbestätigung an den Kunden ---------------- */
// Die Bestätigung geht an eine frei eingegebene Adresse: höchstens 3 je Adresse und Tag, ohne Datenbank keine
// (sonst wäre das Formular ein Werkzeug, um fremden Adressen Mails zu schicken), Freitext nur ohne Links.
$bestaetigen = false;
if ($email !== '' && $db) {
    try {
        $bestaetigen = sb_anfrage_bestaetigung_erlaubt($email);
    } catch (Throwable $e) {
        error_log('[anfrage] Limit für Eingangsbestätigung nicht prüfbar: ' . $e->getMessage());
    }
}
if ($bestaetigen) {
    $rueckText = $rueckKey !== 'egal' ? ' (gewünschte Zeit: ' . STEYRER_RUECKRUF[$rueckKey] . ')' : '';
    $anrede = sb_anfrage_harmlos($name) ? 'Guten Tag ' . $name . ',' : 'Guten Tag,';
    $ortText = sb_anfrage_harmlos($ort) ? ', ' . $plz . ' ' . $ort : '';
    $kunde = [
        $anrede,
        '',
        'vielen Dank für Ihre Anfrage (' . implode(', ', $leistungLabels) . $ortText . '). Sie ist bei uns angekommen.',
        '',
        'So geht es jetzt weiter:',
        '',
        '1. Rückruf: Wir sehen uns Ihre Angaben an und rufen Sie unter ' . $telefon . ' an' . $rueckText . '.',
        '   Bitte nehmen Sie auch Anrufe von unbekannten Nummern an, falls wir von einer Baustelle aus anrufen.',
        '2. Termin vor Ort: Wenn es sinnvoll ist, vereinbaren wir einen Termin bei Ihnen und sehen uns alles an.',
        '3. Schriftliches Angebot: Danach bekommen Sie ein Angebot, nach Positionen gegliedert. Sie entscheiden in Ruhe.',
        '',
        'Ist es dringend, etwa bei einem frischen Wasserschaden? Dann rufen Sie uns bitte direkt an: ' . SB_ANFRAGE_TELEFON,
        '',
        'Sie haben etwas vergessen? Antworten Sie einfach auf diese E-Mail.',
        '',
        'Freundliche Grüße',
        'Steyrer Bau',
        '',
        '--',
        SB_ANFRAGE_FIRMA,
        'Telefon ' . SB_ANFRAGE_TELEFON,
    ];
    try {
        if (!steyrer_send_mail($email, 'Ihre Anfrage bei Steyrer Bau ist angekommen', implode("\n", $kunde), [
            'reply_to' => (string) steyrer_config('mail_to'),
        ])) {
            error_log('[anfrage] Eingangsbestätigung an den Kunden fehlgeschlagen' . ($id > 0 ? ' (Anfrage ' . $id . ').' : '.'));
        }
    } catch (Throwable $e) {
        error_log('[anfrage] Eingangsbestätigung: ' . $e->getMessage());
    }
}

sb_anfrage_respond(true);
