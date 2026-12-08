<?php
/**
 * Steyrer Bau: E-Mail-Kontakte (Sanierungs-Checkliste, optional Tipps per E-Mail mit Double-Opt-in)
 * POST                 → Kontakt eintragen, Checkliste per Mail senden
 * GET ?bestaetigen=<t> / ?abmelden=<t> → Seite mit Bestätigungsknopf (ändert nichts, Schutz vor Link-Scannern)
 * POST aktion=bestaetigen|abmelden, token → Status ändern → 303 /e-mail-tipps/?status=bestaetigt|abgemeldet|ungueltig
 */
declare(strict_types=1);

// Fehlerdetails (Pfade, SQL) nie an den Browser, nur ins Fehlerprotokoll
ini_set('display_errors', '0');

require __DIR__ . '/lib.php';

const SB_KONTAKT_MIN_MS      = 1000;
const SB_KONTAKT_CHECKLISTE  = '/sanierungs-checkliste/';
const SB_KONTAKT_STATUSSEITE = '/e-mail-tipps/';
const SB_KONTAKT_FIRMA       = 'Steyrer Malerei & Fliesenleger GmbH · Rotheau 2, 3153 Rotheau · FN 353795m · office@steyrer-bau.at';
const SB_KONTAKT_QUELLEN     = ['exit', 'slide', 'seite'];
const SB_KONTAKT_MAILS_JE_STUNDE = 50;   // Obergrenze aller Checklisten-Mails pro Stunde (Schutz vor Missbrauch über viele Aufrufer)

/** POST-Feld als Zeichenkette (Arrays und Fremdtypen → leer, ohne PHP-Warnung). */
function sb_kontakt_post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

function sb_kontakt_redirect(string $status): never
{
    header('Cache-Control: no-store');
    header('Location: ' . SB_KONTAKT_STATUSSEITE . '?status=' . $status, true, 303);
    exit;
}

/** Antwort für POST: JSON bei Accept: application/json, sonst Weiterleitung bzw. kurze Fehlerseite. */
function sb_kontakt_ok(string $tipps): never
{
    if (steyrer_wants_json()) {
        steyrer_json(['ok' => true, 'checkliste' => SB_KONTAKT_CHECKLISTE, 'tipps' => $tipps]);
    }
    header('Cache-Control: no-store');
    header('Location: ' . SB_KONTAKT_CHECKLISTE, true, 303);
    exit;
}

function sb_kontakt_fehler(string $msg, int $status): never
{
    if (steyrer_wants_json()) {
        steyrer_json(['ok' => false, 'error' => $msg], $status);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="de-AT"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Steyrer Bau</title></head>'
        . '<body style="font-family:sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;color:#3A444C;background:#F6F7F5">'
        . '<p>' . steyrer_e($msg) . '</p><p><a href="/" style="color:#C01012">Zur Startseite</a></p></body></html>';
    exit;
}

/**
 * Höchstens $max Mails je Adresse in 24 Stunden (Schlüssel = Hash der Adresse, nicht die Adresse selbst)
 * und höchstens SB_KONTAKT_MAILS_JE_STUNDE Mails insgesamt pro Stunde.
 */
function sb_kontakt_mail_erlaubt(string $email, int $max = 3): bool
{
    $db = steyrer_db();
    $now = time();
    $key = substr(hash('sha256', 'mail|' . $email . '|' . __DIR__), 0, 32);
    $st = $db->prepare('SELECT COUNT(*) FROM rate_limit WHERE bucket = ? AND schluessel = ? AND zeit >= ?');
    $st->execute(['kontakt_mail', $key, $now - 86400]);
    if ((int) $st->fetchColumn() >= $max) {
        return false;
    }
    $st->execute(['kontakt_mail_alle', 'alle', $now - 3600]);
    if ((int) $st->fetchColumn() >= SB_KONTAKT_MAILS_JE_STUNDE) {
        error_log('[kontakt] Stundenlimit für Checklisten-Mails erreicht.');
        return false;
    }
    $ins = $db->prepare('INSERT INTO rate_limit (bucket, schluessel, zeit) VALUES (?, ?, ?)');
    $ins->execute(['kontakt_mail', $key, $now]);
    $ins->execute(['kontakt_mail_alle', 'alle', $now]);
    return true;
}

function sb_kontakt_popup_submit(string $quelle): void
{
    if ($quelle !== 'exit' && $quelle !== 'slide') {
        return;
    }
    try {
        steyrer_db()->prepare('INSERT INTO popup_stats (tag, variante, typ, anzahl) VALUES (?, ?, ?, 1)
            ON CONFLICT(tag, variante, typ) DO UPDATE SET anzahl = anzahl + 1')
            ->execute([date('Y-m-d'), $quelle, 'submit']);
    } catch (Throwable $e) {
        error_log('[kontakt] popup_stats: ' . $e->getMessage());
    }
}

/*
 * Bestätigen / Abmelden in zwei Schritten: Der Link aus der Mail (GET) zeigt nur eine Seite mit Knopf,
 * erst der Klick (POST) ändert den Status. So bestätigen Link-Scanner von Mailprogrammen nichts ungewollt.
 */
function sb_kontakt_token(mixed $t): ?string
{
    if (!is_string($t)) {
        return null;
    }
    $t = strtolower(trim($t));
    return preg_match('/^[a-f0-9]{32}$/', $t) ? $t : '';
}

function sb_kontakt_bestaetigungsseite(string $aktion, string $token): never
{
    $bestaetigen = $aktion === 'bestaetigen';
    $titel = $bestaetigen ? 'Anmeldung bestätigen' : 'Abmeldung bestätigen';
    $text = $bestaetigen
        ? 'Bitte bestätigen Sie mit einem Klick, dass wir Ihnen gelegentlich Tipps zu Sanierung, Förderungen und Pflege per E-Mail schicken dürfen. Abmelden können Sie sich jederzeit über den Link in jeder E-Mail.'
        : 'Sie möchten keine E-Mails mehr von uns bekommen, auch keine Tipps? Dann bestätigen Sie die Abmeldung mit einem Klick.';
    $knopf = $bestaetigen ? 'Ja, Anmeldung bestätigen' : 'Ja, abmelden';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    echo '<!DOCTYPE html><html lang="de-AT"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . steyrer_e($titel) . ' | Steyrer Bau</title>'
        . '<link rel="icon" href="/assets/img/favicon.png" type="image/png"><link rel="stylesheet" href="/assets/css/style.css"></head>'
        . '<body><header class="site-header"><div class="container header__wrap header__inner">'
        . '<a class="brand" href="/"><img src="/assets/img/logo-steyrer-bau.png" alt="Steyrer-bau.at, Maler &amp; Fliesenleger: Sanierung aus einer Hand, seit 2004" width="600" height="175"></a>'
        . '</div></header><main id="inhalt" class="section"><div class="container container--narrow stack">'
        . '<h1>' . steyrer_e($titel) . '</h1><p class="lead">' . steyrer_e($text) . '</p>'
        . '<form method="post" action="/api/kontakt.php" class="btn-row">'
        . '<input type="hidden" name="aktion" value="' . steyrer_e($aktion) . '">'
        . '<input type="hidden" name="token" value="' . steyrer_e($token) . '">'
        . '<button type="submit" class="btn btn--lg">' . steyrer_e($knopf) . '</button></form>'
        . '<p class="small muted">Steyrer Malerei &amp; Fliesenleger GmbH · <a href="/datenschutz/">Datenschutz</a></p>'
        . '</div></main></body></html>';
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
steyrer_config('timezone');

/* ---------------- GET: Seite mit Bestätigungsknopf ---------------- */
if ($method === 'GET' || $method === 'HEAD') {
    header('X-Robots-Tag: noindex');
    $bestaetigen = sb_kontakt_token($_GET['bestaetigen'] ?? null);
    $abmelden = sb_kontakt_token($_GET['abmelden'] ?? null);
    if ($bestaetigen === null && $abmelden === null) {
        header('Location: ' . SB_KONTAKT_CHECKLISTE, true, 303);
        exit;
    }
    if ($method === 'HEAD') {   // Link-Vorschau von Mailprogrammen: nichts verändern
        http_response_code(204);
        exit;
    }
    $aktion = $bestaetigen !== null ? 'bestaetigen' : 'abmelden';
    $token = $bestaetigen ?? $abmelden;
    if ($token === '') {
        sb_kontakt_redirect('ungueltig');
    }
    try {
        $st = steyrer_db()->prepare('SELECT tipps FROM kontakte WHERE token = ?');
        $st->execute([$token]);
        $tipps = $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('[kontakt] GET: ' . $e->getMessage());
        sb_kontakt_redirect('ungueltig');
    }
    if ($tipps === false) {
        sb_kontakt_redirect('ungueltig');
    }
    if ($aktion === 'bestaetigen') {
        if ($tipps === 'bestaetigt') {
            sb_kontakt_redirect('bestaetigt');
        }
        if ($tipps !== 'unbestaetigt') {
            sb_kontakt_redirect('ungueltig');
        }
    } elseif ($tipps === 'abgemeldet') {
        sb_kontakt_redirect('abgemeldet');
    }
    sb_kontakt_bestaetigungsseite($aktion, $token);
}

/* ---------------- POST: Klick auf den Bestätigungsknopf ---------------- */
if ($method === 'POST' && in_array($_POST['aktion'] ?? null, ['bestaetigen', 'abmelden'], true)) {
    header('X-Robots-Tag: noindex');
    $aktion = $_POST['aktion'];
    $token = sb_kontakt_token($_POST['token'] ?? null);
    if (!$token) {
        sb_kontakt_redirect('ungueltig');
    }
    try {
        $db = steyrer_db();
        if ($aktion === 'bestaetigen') {
            $st = $db->prepare("UPDATE kontakte SET tipps = 'bestaetigt', bestaetigt_am = COALESCE(bestaetigt_am, ?)
                WHERE token = ? AND tipps IN ('unbestaetigt', 'bestaetigt')");
            $st->execute([steyrer_now(), $token]);
            sb_kontakt_redirect($st->rowCount() > 0 ? 'bestaetigt' : 'ungueltig');
        }
        // Abmelden: Herkunftsangaben werden nicht mehr gebraucht (Datensparsamkeit); Adresse + Datum bleiben als Sperrvermerk
        $st = $db->prepare("UPDATE kontakte SET tipps = 'abgemeldet', abgemeldet_am = COALESCE(CASE WHEN tipps = 'abgemeldet' THEN abgemeldet_am END, ?),
            seite = '', gclid = NULL, utm_source = NULL, utm_medium = NULL, utm_campaign = NULL
            WHERE token = ?");
        $st->execute([steyrer_now(), $token]);
        sb_kontakt_redirect($st->rowCount() > 0 ? 'abgemeldet' : 'ungueltig');
    } catch (Throwable $e) {
        error_log('[kontakt] POST aktion: ' . $e->getMessage());
        sb_kontakt_redirect('ungueltig');
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    if (steyrer_wants_json()) {
        steyrer_json(['ok' => false, 'error' => 'Diese Anfrageart ist nicht erlaubt.'], 405);
    }
    http_response_code(405);
    exit;
}

/* ---------------- POST: eintragen ---------------- */
$tippsGewuenscht = sb_kontakt_post('tipps') === '1';
$antwortTipps = $tippsGewuenscht ? 'unbestaetigt' : 'nein';

// Spam-Schutz: Honeypot und Mindestzeit → still „ok“ (nichts speichern, nichts senden)
if (isset($_POST['website']) && (!is_string($_POST['website']) || trim($_POST['website']) !== '')) {
    sb_kontakt_ok($antwortTipps);
}
// Zeitstempel kommt von der Uhr des Besuchers: in der Zukunft (Uhr geht vor) → nicht verwerfen
$ts = sb_kontakt_post('ts');
if ($ts !== '' && ctype_digit($ts) && strlen($ts) <= 15) {
    $elapsedMs = microtime(true) * 1000 - (float) $ts;
    if ($elapsedMs >= 0 && $elapsedMs < SB_KONTAKT_MIN_MS) {
        sb_kontakt_ok($antwortTipps);
    }
}

$email = strtolower(steyrer_clean_line($_POST['email'] ?? '', 190));
if (!steyrer_valid_email($email)) {
    sb_kontakt_fehler('Bitte geben Sie eine gültige E-Mail-Adresse ein.', 422);
}
$quelle = sb_kontakt_post('quelle');
$quelle = in_array($quelle, SB_KONTAKT_QUELLEN, true) ? $quelle : 'seite';
// Nur der Pfad (ohne ?Abfrage und #Anker: Datensparsamkeit)
$seite = steyrer_clean_line($_POST['seite'] ?? '', 200);
$seite = preg_replace('/[?#].*$/s', '', $seite) ?? '';
if (!preg_match('#^/(?!/)[^\s]*$#', $seite)) {
    $seite = '';
}
$herkunft = [];
foreach (['gclid', 'utm_source', 'utm_medium', 'utm_campaign'] as $k) {
    $v = steyrer_clean_line($_POST[$k] ?? '', 300);
    $herkunft[$k] = $v !== '' ? $v : null;
}

try {
    $db = steyrer_db();
    if (!steyrer_rate_limit('kontakt', 5, 3600)) {
        sb_kontakt_fehler('Es wurden in kurzer Zeit sehr viele Eintragungen gesendet. Bitte versuchen Sie es später noch einmal.', 429);
    }

    $st = $db->prepare('SELECT id, tipps, token FROM kontakte WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    $bestaetigungSenden = false;

    if (!$row) {
        $token = steyrer_token(16);
        $tipps = $tippsGewuenscht ? 'unbestaetigt' : 'nein';
        $db->prepare('INSERT INTO kontakte (erstellt, email, quelle, seite, tipps, token, mail_ok, gclid, utm_source, utm_medium, utm_campaign)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
            ON CONFLICT(email) DO NOTHING')
            ->execute([steyrer_now(), $email, $quelle, $seite, $tipps, $token,
                $herkunft['gclid'], $herkunft['utm_source'], $herkunft['utm_medium'], $herkunft['utm_campaign']]);
        $st->execute([$email]);
        $row = $st->fetch();
        if (!$row) {
            throw new RuntimeException('Kontakt nicht gespeichert.');
        }
    }
    $id = (int) $row['id'];
    $token = (string) $row['token'];
    $tipps = (string) $row['tipps'];

    if ($tippsGewuenscht && in_array($tipps, ['nein', 'abgemeldet'], true)) {
        // Neue Einwilligung: altes Bestätigungsdatum löschen, damit nur die neue Bestätigung zählt
        $db->prepare("UPDATE kontakte SET tipps = 'unbestaetigt', bestaetigt_am = NULL WHERE id = ?")->execute([$id]);
        $tipps = 'unbestaetigt';
    }
    // Bestätigungslink nur, solange die Einwilligung offen ist und der Kontakt sie jetzt anfordert
    $bestaetigungSenden = $tippsGewuenscht && $tipps === 'unbestaetigt';

    if (sb_kontakt_post('test') !== '1') {   // Testmodus der Popups (?popup=exit|slide) verfälscht die Statistik nicht
        sb_kontakt_popup_submit($quelle);
    }

    if (sb_kontakt_mail_erlaubt($email)) {
        $text = [
            'Guten Tag,',
            '',
            'vielen Dank für Ihr Interesse. Hier ist Ihre Sanierungs-Checkliste:',
            steyrer_site_url(SB_KONTAKT_CHECKLISTE),
            '',
            'Die Checkliste hat zwei Seiten zum Ausdrucken und vier Teile: Vor dem Start, 10 Fragen an jeden Handwerksbetrieb, '
                . 'die richtige Reihenfolge der Arbeiten sowie Übergabe und Abnahme.',
            '',
        ];
        if ($bestaetigungSenden) {
            $text[] = 'Sie möchten außerdem gelegentlich Tipps zu Sanierung, Förderungen und Pflege per E-Mail erhalten.';
            $text[] = 'Bitte öffnen Sie diesen Link und bestätigen Sie dort mit einem Klick:';
            $text[] = steyrer_site_url('/api/kontakt.php?bestaetigen=' . $token);
            $text[] = 'Ohne Bestätigung schicken wir Ihnen keine Tipps. Sie können sich jederzeit wieder abmelden.';
            $text[] = '';
        } elseif ($tippsGewuenscht && $tipps === 'bestaetigt') {
            $text[] = 'Unsere Tipps zu Sanierung, Förderungen und Pflege erhalten Sie bereits.';
            $text[] = '';
        }
        $text[] = 'Bei Fragen zur Checkliste erreichen Sie uns unter 0660 66 12 345 oder per Antwort auf diese E-Mail.';
        $text[] = '';
        $text[] = 'Freundliche Grüße';
        $text[] = 'Steyrer Bau';
        $text[] = '';
        $text[] = '--';
        $text[] = 'Sie erhalten diese E-Mail, weil diese Adresse auf ' . steyrer_site_url('/') . ' eingetragen wurde.';
        $text[] = 'Keine weiteren E-Mails erhalten: ' . steyrer_site_url('/api/kontakt.php?abmelden=' . $token);
        $text[] = SB_KONTAKT_FIRMA;

        $sent = false;
        try {
            $sent = steyrer_send_mail($email, 'Ihre Sanierungs-Checkliste von Steyrer Bau', implode("\n", $text), [
                'reply_to' => (string) steyrer_config('mail_to'),
            ]);
        } catch (Throwable $e) {
            error_log('[kontakt] Mail: ' . $e->getMessage());
        }
        if (!$sent) {
            error_log('[kontakt] Mail an Kontakt ' . $id . ' fehlgeschlagen.');
        }
        $db->prepare('UPDATE kontakte SET mail_ok = ? WHERE id = ?')->execute([$sent ? 1 : 0, $id]);
    }
} catch (Throwable $e) {
    error_log('[kontakt] POST: ' . $e->getMessage());
    sb_kontakt_fehler('Das hat leider nicht geklappt. Bitte versuchen Sie es später noch einmal.', 500);
}

// Gleiche Antwort für neue und bekannte Adressen (nie verraten, ob eine Adresse existiert)
sb_kontakt_ok($antwortTipps);
