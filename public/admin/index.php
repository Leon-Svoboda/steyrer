<?php
/*
 * Steyrer Bau – Admin-Dashboard (Anfragen, E-Mail-Kontakte, Popup-Statistik).
 * Zugang: admin_user + admin_password_hash in /api/config.php.
 */
declare(strict_types=1);

require __DIR__ . '/../api/lib.php';

const SBA_TIMEOUT = 7200;          // Abmeldung nach 2 h Inaktivität
const SBA_PRO_SEITE = 50;
const SBA_LOGIN_MAX = 5;           // Fehlversuche …
const SBA_LOGIN_FENSTER = 900;     // … je 15 Minuten
const SBA_FOTO_MUSTER = '/^foto-\d+-[a-f0-9]{8}\.(jpg|png|webp|heic|heif)$/';
const SBA_POPUP_KURZ = ['exit' => 'Exit', 'slide' => 'Hinweis'];
const SBA_ANSICHTEN = ['uebersicht' => 'Übersicht', 'anfragen' => 'Anfragen', 'kontakte' => 'E-Mail-Kontakte', 'popups' => 'Popups'];

/* Nur einfache Text-Parameter zulassen (keine Arrays wie ?q[]=…) */
$_GET = array_filter($_GET, 'is_string');
$_POST = array_filter($_POST, 'is_string');

/* ---------------------------------------------------------------- Grundlagen */

function sba_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}

function sba_redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Relative URL ins Dashboard mit erlaubten Parametern. */
function sba_url(array $params = [], string $anker = ''): string
{
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    $q = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    return '/admin/' . ($q !== '' ? '?' . $q : '') . ($anker !== '' ? '#' . $anker : '');
}

function sba_flash(string $text, string $art = 'ok'): void
{
    $_SESSION['flash'][] = ['text' => $text, 'art' => $art];
}

function sba_hash(): string
{
    return (string) steyrer_config('admin_password_hash');
}

/** Fingerabdruck des Passwort-Hashes: ein neues Passwort beendet alle Sitzungen. */
function sba_hash_fp(): string
{
    return substr(hash('sha256', sba_hash() . '|' . (string) steyrer_config('admin_user')), 0, 24);
}

function sba_eingeloggt(): bool
{
    return sba_hash() !== '' && ($_SESSION['admin'] ?? false) === true && ($_SESSION['fp'] ?? '') === sba_hash_fp();
}

/** Anzahl der gezählten Fehlversuche (ohne einen neuen Versuch zu zählen). */
function sba_versuche(string $bucket, int $fenster): int
{
    $st = steyrer_db()->prepare('SELECT COUNT(*) FROM rate_limit WHERE bucket = ? AND schluessel = ? AND zeit >= ?');
    $st->execute([$bucket, steyrer_client_key(), time() - $fenster]);
    return (int) $st->fetchColumn();
}

function sba_datum(?string $v, bool $zeit = true): string
{
    if ($v === null || $v === '') {
        return '';
    }
    $t = strtotime($v);
    return $t === false ? $v : date($zeit ? 'd.m.Y, H:i' : 'd.m.Y', $t);
}

function sba_zahl(int|float $n): string
{
    return number_format((float) $n, 0, ',', '.');
}

function sba_quote(int $teil, int $ganz): string
{
    return $ganz > 0 ? number_format($teil / $ganz * 100, 1, ',', '.') . ' %' : '–';
}

/** Breitenklasse in 5-%-Stufen (keine style-Attribute wegen CSP). */
function sba_balken_klasse(int $teil, int $ganz): string
{
    if ($ganz <= 0 || $teil <= 0) {
        return 'bar__fill--0';
    }
    $p = (int) (round($teil / $ganz * 20) * 5);
    return 'bar__fill--' . max(5, min(100, $p));
}

/** Liste der Leistungs-Beschriftungen aus "bad,fliesen". */
function sba_leistungen(?string $v): array
{
    $out = [];
    foreach (array_filter(explode(',', (string) $v)) as $k) {
        $k = trim($k);
        $out[] = STEYRER_LEISTUNGEN[$k] ?? $k;
    }
    return $out;
}

function sba_fotos(array $a): array
{
    $l = json_decode((string) ($a['fotos'] ?? '[]'), true);
    if (!is_array($l)) {
        return [];
    }
    return array_values(array_filter($l, static fn($f) => is_string($f) && preg_match(SBA_FOTO_MUSTER, $f)));
}

function sba_herkunft(array $a): string
{
    if (trim((string) ($a['gclid'] ?? '')) !== '' || trim((string) ($a['gbraid'] ?? '')) !== '' || trim((string) ($a['wbraid'] ?? '')) !== '') {
        return 'ads';
    }
    return trim((string) ($a['utm_source'] ?? '')) !== '' ? 'kampagne' : 'ohne';
}

function sba_like(string $q): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
}

function sba_csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . steyrer_e(steyrer_csrf_token()) . '">';
}

/** Rücksprung-Adresse aus einem Formular (nur erlaubte Parameter). */
function sba_zurueck(array $extra = [], string $anker = ''): string
{
    parse_str((string) ($_POST['zurueck'] ?? ''), $p);
    $ok = [];
    $ansicht = (string) ($p['ansicht'] ?? '');
    if (isset(SBA_ANSICHTEN[$ansicht])) {
        $ok['ansicht'] = $ansicht;
    }
    if (isset($p['status']) && is_string($p['status']) && (isset(STEYRER_STATUS[$p['status']]) || isset(STEYRER_TIPPS[$p['status']]))) {
        $ok['status'] = $p['status'];
    }
    if (isset($p['q']) && is_string($p['q'])) {
        $ok['q'] = steyrer_clean_line($p['q'], 100);
    }
    if (isset($p['seite']) && is_string($p['seite']) && ctype_digit($p['seite']) && (int) $p['seite'] > 1) {
        $ok['seite'] = (int) $p['seite'];
    }
    if (isset($p['id']) && is_string($p['id']) && ctype_digit($p['id']) && (int) $p['id'] > 0) {
        $ok['id'] = (int) $p['id'];
        if ($anker === '') {
            $anker = 'anfrage-' . (int) $p['id'];
        }
    }
    return sba_url(array_merge($ok, $extra), $anker);
}

/** Fotos einer Anfrage samt Ordner löschen (DSGVO). */
function sba_fotos_loeschen(int $id): void
{
    $basis = realpath(steyrer_data_dir() . '/fotos');
    $dir = realpath(steyrer_data_dir() . '/fotos/' . $id);
    if ($basis === false || $dir === false || !is_dir($dir) || dirname($dir) !== $basis) {
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f !== '.' && $f !== '..' && is_file($dir . '/' . $f)) {
            @unlink($dir . '/' . $f);
        }
    }
    @rmdir($dir);
}

/* ---------------------------------------------------------------- Sitzung */

/* Hinter einem TLS-Proxy des Hosters fehlt $_SERVER['HTTPS']: dann trotzdem Secure-Cookie setzen.
   (Ein gefälschter Header schadet nur dem Fälscher: sein Browser schickt das Cookie über HTTP nicht zurück.) */
function sba_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}
if (!sba_https() && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

ini_set('session.gc_maxlifetime', (string) (SBA_TIMEOUT + 600));
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cache_limiter', '');
sba_headers();
steyrer_session_start();

$abgelaufen = false;
if (!empty($_SESSION['admin'])) {
    if (time() - (int) ($_SESSION['zuletzt'] ?? 0) > SBA_TIMEOUT || ($_SESSION['fp'] ?? '') !== sba_hash_fp()) {
        $_SESSION = [];
        session_regenerate_id(true);
        $abgelaufen = true;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['aktion'] ?? '') === 'logout') {
            sba_redirect('/admin/?abgemeldet=1');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            // Formular nach Ablauf abgeschickt: nicht als CSRF-Fehler melden, sondern zur Anmeldung
            sba_flash('Sie wurden nach längerer Inaktivität abgemeldet. Die letzte Änderung wurde nicht gespeichert. Bitte melden Sie sich erneut an.', 'fehler');
            sba_redirect(sba_zurueck());
        }
    } else {
        $_SESSION['zuletzt'] = time();
    }
}

/* ---------------------------------------------------------------- POST-Aktionen */

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $aktion = (string) ($_POST['aktion'] ?? '');
    if (!steyrer_csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(403);
        sba_seite_kopf('Sicherheitsprüfung', false);
        echo '<main class="adm-main adm-narrow"><h1>Sicherheitsprüfung fehlgeschlagen</h1><p>Das Formular war zu alt oder wurde nicht über das Dashboard abgeschickt. Es wurde nichts geändert.</p><p><a class="btn btn--sm" href="/admin/">Zum Dashboard</a></p></main>';
        sba_seite_fuss();
        exit;
    }

    if ($aktion === 'hash' && sba_hash() === '') {
        if (!steyrer_rate_limit('setup', 10, 900)) {
            sba_flash('Zu viele Versuche. Bitte warten Sie 15 Minuten.', 'fehler');
            sba_redirect('/admin/');
        }
        $p1 = (string) ($_POST['passwort'] ?? '');
        $p2 = (string) ($_POST['passwort2'] ?? '');
        if (mb_strlen($p1, 'UTF-8') < 12) {
            sba_flash('Das Passwort muss mindestens 12 Zeichen lang sein.', 'fehler');
        } elseif (strlen($p1) > 72) {
            sba_flash('Das Passwort darf höchstens 72 Zeichen lang sein.', 'fehler');
        } elseif (!hash_equals($p1, $p2)) {
            sba_flash('Die beiden Passwörter stimmen nicht überein.', 'fehler');
        } else {
            $_SESSION['neuer_hash'] = password_hash($p1, PASSWORD_DEFAULT);
        }
        sba_redirect('/admin/');
    }

    if ($aktion === 'login') {
        if (sba_hash() === '') {
            sba_redirect('/admin/');
        }
        /* Versuch VOR password_verify atomar zählen: sonst kämen parallele Anfragen
           alle an der Prüfung vorbei, bevor der erste Fehlversuch gespeichert ist. */
        $db = steyrer_db();
        $db->exec('BEGIN IMMEDIATE');
        try {
            $erlaubt = steyrer_rate_limit('login', SBA_LOGIN_MAX, SBA_LOGIN_FENSTER);
            $db->exec('COMMIT');
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
        if (!$erlaubt) {
            sba_flash('Zu viele Fehlversuche. Bitte warten Sie 15 Minuten und versuchen Sie es dann erneut.', 'fehler');
            sba_redirect(sba_zurueck());
        }
        $user = (string) ($_POST['benutzer'] ?? '');
        $pass = (string) ($_POST['passwort'] ?? '');
        $userOk = hash_equals((string) steyrer_config('admin_user'), $user);
        $passOk = password_verify($pass, sba_hash());
        if ($userOk && $passOk) {
            session_regenerate_id(true);
            $_SESSION = ['admin' => true, 'fp' => sba_hash_fp(), 'zuletzt' => time(), 'csrf' => steyrer_token(32)];
            $db->prepare('DELETE FROM rate_limit WHERE bucket = ? AND schluessel = ?')->execute(['login', steyrer_client_key()]);
            // Zurück zur ursprünglich aufgerufenen Ansicht (z. B. Link aus der Benachrichtigungs-Mail)
            sba_redirect(sba_zurueck());
        }
        $rest = SBA_LOGIN_MAX - sba_versuche('login', SBA_LOGIN_FENSTER);
        sba_flash($rest > 0
            ? 'Benutzername oder Passwort ist falsch.'
            : 'Benutzername oder Passwort ist falsch. Die Anmeldung ist jetzt für 15 Minuten gesperrt.', 'fehler');
        sba_redirect(sba_zurueck());
    }

    if ($aktion === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        session_destroy();
        sba_redirect('/admin/?abgemeldet=1');
    }

    if (!sba_eingeloggt()) {
        sba_redirect('/admin/');
    }
    $db = steyrer_db();
    $id = (int) ($_POST['id'] ?? 0);

    if ($aktion === 'anfrage_speichern' && $id > 0) {
        $status = (string) ($_POST['status'] ?? '');
        if (!isset(STEYRER_STATUS[$status])) {
            sba_flash('Unbekannter Status, nichts gespeichert.', 'fehler');
            sba_redirect(sba_zurueck(['id' => $id], 'anfrage-' . $id));
        }
        $notiz = steyrer_clean_text($_POST['notiz'] ?? '', 4000);
        $st = $db->prepare('UPDATE anfragen SET status = ?, notiz = ?, geaendert = ? WHERE id = ?');
        $st->execute([$status, $notiz, steyrer_now(), $id]);
        sba_flash($st->rowCount() > 0 ? 'Anfrage #' . $id . ' gespeichert.' : 'Anfrage nicht gefunden.', $st->rowCount() > 0 ? 'ok' : 'fehler');
        sba_redirect(sba_zurueck(['id' => $id], 'anfrage-' . $id));
    }

    if ($aktion === 'anfrage_loeschen' && $id > 0) {
        $st = $db->prepare('DELETE FROM anfragen WHERE id = ?');
        $st->execute([$id]);
        sba_fotos_loeschen($id);
        sba_flash($st->rowCount() > 0 ? 'Anfrage #' . $id . ' samt Fotos gelöscht.' : 'Anfrage nicht gefunden.', $st->rowCount() > 0 ? 'ok' : 'fehler');
        sba_redirect(sba_zurueck());
    }

    if ($aktion === 'kontakt_loeschen' && $id > 0) {
        $st = $db->prepare('DELETE FROM kontakte WHERE id = ?');
        $st->execute([$id]);
        sba_flash($st->rowCount() > 0 ? 'E-Mail-Kontakt gelöscht.' : 'Kontakt nicht gefunden.', $st->rowCount() > 0 ? 'ok' : 'fehler');
        sba_redirect(sba_zurueck());
    }

    sba_redirect('/admin/');
}

/* ---------------------------------------------------------------- CSV-Export */

if (isset($_GET['export'])) {
    if (!sba_eingeloggt()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Bitte zuerst im Dashboard anmelden.';
        exit;
    }
    $art = (string) $_GET['export'];
    if ($art !== 'anfragen' && $art !== 'kontakte') {
        http_response_code(404);
        exit;
    }
    sba_export($art);
}

/* ---------------------------------------------------------------- Seiten */

if (sba_hash() === '') {
    sba_seite_einrichten();
} elseif (!sba_eingeloggt()) {
    sba_seite_login($abgelaufen);
} else {
    $ansicht = (string) ($_GET['ansicht'] ?? 'uebersicht');
    if (!isset(SBA_ANSICHTEN[$ansicht])) {
        $ansicht = 'uebersicht';
    }
    sba_seite_kopf(SBA_ANSICHTEN[$ansicht], true, $ansicht);
    echo '<main class="adm-main" id="inhalt">';
    sba_flash_ausgabe();
    match ($ansicht) {
        'anfragen' => sba_ansicht_anfragen(),
        'kontakte' => sba_ansicht_kontakte(),
        'popups' => sba_ansicht_popups(),
        default => sba_ansicht_uebersicht(),
    };
    echo '</main>';
    sba_seite_fuss();
}
exit;

/* ================================================================ Ausgabe */

function sba_seite_kopf(string $titel, bool $nav, string $aktiv = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="de-AT"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<meta name="referrer" content="no-referrer">'
        . '<title>' . steyrer_e($titel) . ' · Dashboard Steyrer Bau</title>'
        . '<link rel="icon" href="/assets/img/favicon.png">'
        . '<link rel="stylesheet" href="/assets/css/style.css">'
        . '<link rel="stylesheet" href="/admin/admin.css">'
        . '<script src="/admin/admin.js" defer></script>'
        . '</head><body class="adm">';
    echo '<a class="skip" href="#inhalt">Zum Inhalt</a>';
    echo '<header class="adm-head"><div class="adm-head__inner">';
    echo '<a class="adm-brand" href="/admin/"><img src="/assets/img/logo-steyrer-bau.png" alt="Steyrer Bau" width="600" height="175"><span>Dashboard</span></a>';
    if ($nav) {
        echo '<nav class="adm-nav" aria-label="Dashboard">';
        foreach (SBA_ANSICHTEN as $k => $label) {
            $url = $k === 'uebersicht' ? '/admin/' : sba_url(['ansicht' => $k]);
            echo '<a href="' . steyrer_e($url) . '"' . ($k === $aktiv ? ' aria-current="page"' : '') . '>' . steyrer_e($label) . '</a>';
        }
        echo '</nav>';
        echo '<form method="post" action="/admin/" class="adm-out">' . sba_csrf_feld()
            . '<input type="hidden" name="aktion" value="logout"><button type="submit">Abmelden</button></form>';
    }
    echo '</div></header>';
}

function sba_seite_fuss(): void
{
    echo '<footer class="adm-foot"><p>Steyrer Bau · Dashboard · Nur für den internen Gebrauch. Personenbezogene Daten vertraulich behandeln.</p></footer>';
    echo '</body></html>';
}

function sba_flash_ausgabe(): void
{
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $fehler = ($f['art'] ?? '') === 'fehler';
        echo '<p class="adm-msg' . ($fehler ? ' adm-msg--fehler' : '') . '" role="' . ($fehler ? 'alert' : 'status') . '">' . steyrer_e($f['text'] ?? '') . '</p>';
    }
    unset($_SESSION['flash']);
}

function sba_seite_einrichten(): void
{
    sba_seite_kopf('Dashboard einrichten', false);
    echo '<main class="adm-main adm-narrow" id="inhalt">';
    sba_flash_ausgabe();
    echo '<h1>Dashboard einrichten</h1>';
    echo '<p class="adm-lead">Für das Dashboard ist noch kein Passwort hinterlegt. Bis das erledigt ist, bleibt es gesperrt.</p>';
    $hash = $_SESSION['neuer_hash'] ?? null;
    unset($_SESSION['neuer_hash']);
    if (is_string($hash) && $hash !== '') {
        echo '<section class="adm-block" aria-labelledby="h-zeile"><h2 id="h-zeile">Ihre fertige Zeile</h2>';
        echo '<p>Ersetzen Sie in der Datei <code>api/config.php</code> die Zeile mit <code>\'admin_password_hash\'</code> durch diese Zeile:</p>';
        echo '<pre class="adm-code" id="hash-zeile">' . steyrer_e("'admin_password_hash' => '" . $hash . "',") . '</pre>';
        echo '<p><button type="button" class="btn btn--ghost btn--sm" data-copy="hash-zeile">Zeile kopieren</button></p>';
        echo '<p class="adm-hint">Die Zeile wird nur dieses eine Mal angezeigt. Das Passwort selbst wird nirgends gespeichert. Merken Sie es sich gut oder legen Sie es in einem Passwort-Manager ab.</p></section>';
    }
    echo '<section class="adm-block" aria-labelledby="h-anl"><h2 id="h-anl">So geht es</h2><ol class="adm-steps">'
        . '<li>Wählen Sie ein Passwort mit mindestens 12 Zeichen und geben Sie es unten zweimal ein.</li>'
        . '<li>Klicken Sie auf „Passwort-Hash erzeugen“. Sie erhalten eine fertige Zeile.</li>'
        . '<li>Öffnen Sie auf dem Webspace die Datei <code>api/config.php</code> und ersetzen Sie die Zeile <code>\'admin_password_hash\' =&gt; \'\',</code> durch die neue Zeile.</li>'
        . '<li>Datei speichern und diese Seite neu laden. Danach melden Sie sich mit dem Benutzernamen aus derselben Datei (Zeile <code>\'admin_user\'</code>) und Ihrem Passwort an.</li>'
        . '</ol></section>';
    echo '<section class="adm-block" aria-labelledby="h-form"><h2 id="h-form">Passwort-Hash erzeugen</h2>';
    echo '<form method="post" action="/admin/" class="adm-form">' . sba_csrf_feld() . '<input type="hidden" name="aktion" value="hash">';
    echo '<div class="field"><label for="pw1">Neues Passwort</label><input class="input" type="password" id="pw1" name="passwort" minlength="12" maxlength="72" autocomplete="new-password" required><p class="field__hint">Mindestens 12 Zeichen. Gut merkbar ist ein Satz aus mehreren Wörtern.</p></div>';
    echo '<div class="field"><label for="pw2">Passwort wiederholen</label><input class="input" type="password" id="pw2" name="passwort2" minlength="12" maxlength="72" autocomplete="new-password" required></div>';
    echo '<p><button class="btn" type="submit">Passwort-Hash erzeugen</button></p>';
    echo '<p class="adm-hint">Dabei wird niemand angemeldet und nichts gespeichert.</p></form></section>';
    echo '</main>';
    sba_seite_fuss();
}

function sba_seite_login(bool $abgelaufen): void
{
    sba_seite_kopf('Anmelden', false);
    echo '<main class="adm-main adm-login" id="inhalt">';
    echo '<h1>Anmelden</h1>';
    if ($abgelaufen) {
        echo '<p class="adm-msg" role="status">Sie wurden nach längerer Inaktivität abgemeldet. Bitte melden Sie sich erneut an.</p>';
    } elseif (isset($_GET['abgemeldet'])) {
        echo '<p class="adm-msg" role="status">Sie sind abgemeldet.</p>';
    }
    sba_flash_ausgabe();
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $lokal = preg_match('/^(127\.0\.0\.1|localhost|\[::1\])(:\d+)?$/', $host) === 1;
    if (!sba_https() && !$lokal && str_starts_with((string) steyrer_config('site_url'), 'https://')) {
        echo '<p class="adm-msg adm-msg--fehler" role="alert">Diese Verbindung ist nicht verschlüsselt. Bitte melden Sie sich nur über <a href="' . steyrer_e(steyrer_site_url('/admin/')) . '">' . steyrer_e(steyrer_site_url('/admin/')) . '</a> an.</p>';
    }
    $gesperrt = sba_versuche('login', SBA_LOGIN_FENSTER) >= SBA_LOGIN_MAX;
    // Aufgerufene Ansicht merken (wird nach dem Login erneut geprüft, siehe sba_zurueck)
    $weiter = http_build_query(array_intersect_key($_GET, array_flip(['ansicht', 'status', 'q', 'seite', 'id'])));
    echo '<form method="post" action="/admin/" class="adm-form">' . sba_csrf_feld() . '<input type="hidden" name="aktion" value="login">';
    if ($weiter !== '') {
        echo '<input type="hidden" name="zurueck" value="' . steyrer_e($weiter) . '">';
    }
    echo '<div class="field"><label for="benutzer">Benutzername</label><input class="input" type="text" id="benutzer" name="benutzer" autocomplete="username" autocapitalize="none" spellcheck="false" required></div>';
    echo '<div class="field"><label for="passwort">Passwort</label><input class="input" type="password" id="passwort" name="passwort" autocomplete="current-password" required></div>';
    echo '<p><button class="btn adm-wide" type="submit"' . ($gesperrt ? ' disabled' : '') . '>Anmelden</button></p>';
    echo '</form>';
    echo '<p class="adm-hint">Nach 5 Fehlversuchen ist die Anmeldung 15 Minuten gesperrt. Nach 2 Stunden ohne Aktivität werden Sie automatisch abgemeldet.</p>';
    echo '</main>';
    sba_seite_fuss();
}

/* ---------------------------------------------------------------- Übersicht */

function sba_ansicht_uebersicht(): void
{
    $db = steyrer_db();
    $vor7 = date('Y-m-d H:i:s', strtotime('-7 days'));
    $vor30 = date('Y-m-d H:i:s', strtotime('-30 days'));
    $tag30 = date('Y-m-d', strtotime('-29 days'));
    $zahl = static function (string $sql, array $p = []) use ($db): int {
        $st = $db->prepare($sql);
        $st->execute($p);
        return (int) $st->fetchColumn();
    };
    $neu = $zahl("SELECT COUNT(*) FROM anfragen WHERE status = 'neu'");
    $a7 = $zahl('SELECT COUNT(*) FROM anfragen WHERE erstellt >= ?', [$vor7]);
    $a30 = $zahl('SELECT COUNT(*) FROM anfragen WHERE erstellt >= ?', [$vor30]);
    $k7 = $zahl('SELECT COUNT(*) FROM kontakte WHERE erstellt >= ?', [$vor7]);
    $k30 = $zahl('SELECT COUNT(*) FROM kontakte WHERE erstellt >= ?', [$vor30]);
    $kb30 = $zahl("SELECT COUNT(*) FROM kontakte WHERE erstellt >= ? AND tipps = 'bestaetigt'", [$vor30]);
    $kbAlle = $zahl("SELECT COUNT(*) FROM kontakte WHERE tipps = 'bestaetigt'");

    $pop = ['exit' => ['view' => 0, 'submit' => 0], 'slide' => ['view' => 0, 'submit' => 0]];
    $st = $db->prepare('SELECT variante, typ, SUM(anzahl) AS n FROM popup_stats WHERE tag >= ? GROUP BY variante, typ');
    $st->execute([$tag30]);
    foreach ($st as $r) {
        if (isset($pop[$r['variante']]) && isset($pop[$r['variante']][$r['typ']])) {
            $pop[$r['variante']][$r['typ']] = (int) $r['n'];
        }
    }

    echo '<div class="adm-title"><h1>Übersicht</h1><p class="adm-muted">Stand ' . steyrer_e(date('d.m.Y, H:i')) . ' Uhr</p></div>';

    echo '<dl class="kpis">';
    echo '<div class="kpi kpi--lead"><dt>Neue Anfragen</dt><dd><a href="' . steyrer_e(sba_url(['ansicht' => 'anfragen', 'status' => 'neu'])) . '">' . sba_zahl($neu) . '</a></dd><dd class="kpi__sub">noch nicht bearbeitet</dd></div>';
    echo '<div class="kpi"><dt>Anfragen</dt><dd>' . sba_zahl($a7) . ' <span class="kpi__slash">/</span> ' . sba_zahl($a30) . '</dd><dd class="kpi__sub">7 / 30 Tage</dd></div>';
    echo '<div class="kpi"><dt>E-Mail-Kontakte</dt><dd>' . sba_zahl($k7) . ' <span class="kpi__slash">/</span> ' . sba_zahl($k30) . '</dd><dd class="kpi__sub">7 / 30 Tage</dd></div>';
    echo '<div class="kpi"><dt>davon Tipps bestätigt</dt><dd>' . sba_zahl($kb30) . '</dd><dd class="kpi__sub">30 Tage · insgesamt ' . sba_zahl($kbAlle) . '</dd></div>';
    foreach (['exit', 'slide'] as $v) {
        echo '<div class="kpi"><dt>Quote ' . steyrer_e(STEYRER_POPUP_VARIANTEN[$v]) . '</dt><dd>' . steyrer_e(sba_quote($pop[$v]['submit'], $pop[$v]['view'])) . '</dd><dd class="kpi__sub">' . sba_zahl($pop[$v]['submit']) . ' Eintragungen ÷ ' . sba_zahl($pop[$v]['view']) . ' Anzeigen, 30 Tage</dd></div>';
    }
    echo '</dl>';

    // Leistungen und Herkunft der letzten 30 Tage
    $st = $db->prepare('SELECT leistungen, gclid, gbraid, wbraid, utm_source FROM anfragen WHERE erstellt >= ?');
    $st->execute([$vor30]);
    $rows = $st->fetchAll();
    $leist = array_fill_keys(array_keys(STEYRER_LEISTUNGEN), 0);
    $herk = ['ads' => 0, 'kampagne' => 0, 'ohne' => 0];
    foreach ($rows as $r) {
        foreach (array_unique(array_filter(array_map('trim', explode(',', (string) $r['leistungen'])))) as $k) {
            if (isset($leist[$k])) {
                $leist[$k]++;
            }
        }
        $herk[sba_herkunft($r)]++;
    }
    arsort($leist);
    $gesamt = count($rows);

    echo '<div class="adm-cols">';
    echo '<section class="adm-block" aria-labelledby="h-leist"><h2 id="h-leist">Anfragen nach Leistung <span class="adm-muted">(30 Tage)</span></h2>';
    if ($gesamt === 0) {
        echo '<p class="adm-muted">In den letzten 30 Tagen sind keine Anfragen eingegangen.</p>';
    } else {
        echo '<ul class="bars">';
        foreach ($leist as $k => $n) {
            if ($n === 0) {
                continue;
            }
            sba_balken(STEYRER_LEISTUNGEN[$k], $n, $gesamt);
        }
        echo '</ul><p class="adm-hint">Anteil an ' . sba_zahl($gesamt) . ' Anfragen. Eine Anfrage kann mehrere Leistungen enthalten.</p>';
    }
    echo '</section>';

    echo '<section class="adm-block" aria-labelledby="h-herk"><h2 id="h-herk">Herkunft <span class="adm-muted">(30 Tage)</span></h2>';
    if ($gesamt === 0) {
        echo '<p class="adm-muted">Noch keine Daten.</p>';
    } else {
        echo '<ul class="bars">';
        sba_balken('Google Ads', $herk['ads'], $gesamt);
        sba_balken('Andere Kampagne (utm_source)', $herk['kampagne'], $gesamt);
        sba_balken('Ohne Kennung', $herk['ohne'], $gesamt);
        echo '</ul><p class="adm-hint">Google Ads = Anfrage mit gclid, gbraid oder wbraid. „Ohne Kennung“ umfasst Google-Suche ohne Anzeige, direkte Besuche und Empfehlungen.</p>';
    }
    echo '</section></div>';

    // Neueste Anfragen
    $neueste = $db->query('SELECT * FROM anfragen ORDER BY erstellt DESC, id DESC LIMIT 5')->fetchAll();
    echo '<section class="adm-block" aria-labelledby="h-neu"><div class="adm-blockhead"><h2 id="h-neu">Neueste Anfragen</h2><a href="' . steyrer_e(sba_url(['ansicht' => 'anfragen'])) . '">Alle Anfragen</a></div>';
    if (!$neueste) {
        echo '<p class="adm-muted">Noch keine Anfragen.</p>';
    } else {
        echo '<table class="tbl tbl--compact"><thead><tr><th scope="col">Eingang</th><th scope="col">Name</th><th scope="col">Ort</th><th scope="col">Leistungen</th><th scope="col">Status</th></tr></thead><tbody>';
        foreach ($neueste as $a) {
            $link = sba_url(['ansicht' => 'anfragen', 'id' => (int) $a['id']], 'anfrage-' . (int) $a['id']);
            echo '<tr>'
                . '<td data-label="Eingang" class="tbl__date">' . steyrer_e(sba_datum($a['erstellt'])) . '</td>'
                . '<td data-label="Name"><a href="' . steyrer_e($link) . '">' . steyrer_e(($a['name'] ?? '') !== '' ? $a['name'] : 'Anfrage #' . $a['id']) . '</a></td>'
                . '<td data-label="Ort">' . steyrer_e(trim(($a['plz'] ?? '') . ' ' . ($a['ort'] ?? ''))) . '</td>'
                . '<td data-label="Leistungen">' . steyrer_e(implode(', ', sba_leistungen($a['leistungen']))) . '</td>'
                . '<td data-label="Status">' . sba_badge((string) $a['status']) . '</td>'
                . '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';
}

function sba_balken(string $label, int $n, int $gesamt): void
{
    echo '<li class="bar"><span class="bar__label">' . steyrer_e($label) . '</span>'
        . '<span class="bar__track" aria-hidden="true"><span class="bar__fill ' . sba_balken_klasse($n, $gesamt) . '"></span></span>'
        . '<span class="bar__num">' . sba_zahl($n) . ' <span class="adm-muted">(' . steyrer_e(sba_quote($n, $gesamt)) . ')</span></span></li>';
}

function sba_badge(string $status): string
{
    $label = STEYRER_STATUS[$status] ?? $status;
    $k = isset(STEYRER_STATUS[$status]) ? $status : 'unbekannt';
    return '<span class="badge badge--' . steyrer_e($k) . '">' . steyrer_e($label) . '</span>';
}

function sba_tipps_badge(string $t): string
{
    $k = isset(STEYRER_TIPPS[$t]) ? $t : 'nein';
    return '<span class="badge badge--t-' . steyrer_e($k) . '">' . steyrer_e(STEYRER_TIPPS[$t] ?? $t) . '</span>';
}

function sba_blaettern(int $seite, int $seiten, array $params): void
{
    if ($seiten <= 1) {
        return;
    }
    echo '<nav class="pager" aria-label="Seiten">';
    if ($seite > 1) {
        echo '<a class="btn btn--ghost btn--sm" href="' . steyrer_e(sba_url($params + ['seite' => $seite - 1 > 1 ? $seite - 1 : null])) . '">Zurück</a>';
    }
    echo '<span>Seite ' . $seite . ' von ' . $seiten . '</span>';
    if ($seite < $seiten) {
        echo '<a class="btn btn--ghost btn--sm" href="' . steyrer_e(sba_url($params + ['seite' => $seite + 1])) . '">Weiter</a>';
    }
    echo '</nav>';
}

/* ---------------------------------------------------------------- Anfragen */

function sba_ansicht_anfragen(): void
{
    $db = steyrer_db();
    $status = (string) ($_GET['status'] ?? '');
    if (!isset(STEYRER_STATUS[$status])) {
        $status = '';
    }
    $q = steyrer_clean_line($_GET['q'] ?? '', 100);
    $offenId = (int) ($_GET['id'] ?? 0);

    $where = [];
    $p = [];
    if ($status !== '') {
        $where[] = 'status = ?';
        $p[] = $status;
    }
    if ($q !== '') {
        $like = sba_like($q);
        $teile = ["name LIKE ? ESCAPE '\\'", "ort LIKE ? ESCAPE '\\'", "plz LIKE ? ESCAPE '\\'", "telefon LIKE ? ESCAPE '\\'", "email LIKE ? ESCAPE '\\'"];
        array_push($p, $like, $like, $like, $like, $like);
        $ziffern = preg_replace('/\D+/', '', $q) ?? '';
        if (strlen($ziffern) >= 3) {
            $teile[] = "REPLACE(REPLACE(REPLACE(REPLACE(telefon, ' ', ''), '/', ''), '-', ''), '+43', '0') LIKE ?";
            $p[] = '%' . (str_starts_with($ziffern, '43') && strlen($ziffern) > 8 ? '0' . substr($ziffern, 2) : $ziffern) . '%';
        }
        $where[] = '(' . implode(' OR ', $teile) . ')';
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $st = $db->prepare('SELECT COUNT(*) FROM anfragen' . $w);
    $st->execute($p);
    $anzahl = (int) $st->fetchColumn();
    $seiten = max(1, (int) ceil($anzahl / SBA_PRO_SEITE));

    if (isset($_GET['seite'])) {
        $seite = max(1, min($seiten, (int) $_GET['seite']));
    } elseif ($offenId > 0) {
        // Seite finden, auf der die verlinkte Anfrage steht
        $st = $db->prepare('SELECT erstellt FROM anfragen WHERE id = ?');
        $st->execute([$offenId]);
        $erst = $st->fetchColumn();
        $seite = 1;
        if (is_string($erst)) {
            $st = $db->prepare('SELECT COUNT(*) FROM anfragen' . ($w !== '' ? $w . ' AND' : ' WHERE') . ' (erstellt > ? OR (erstellt = ? AND id > ?))');
            $st->execute(array_merge($p, [$erst, $erst, $offenId]));
            $seite = min($seiten, intdiv((int) $st->fetchColumn(), SBA_PRO_SEITE) + 1);
        }
    } else {
        $seite = 1;
    }

    $st = $db->prepare('SELECT * FROM anfragen' . $w . ' ORDER BY erstellt DESC, id DESC LIMIT ' . SBA_PRO_SEITE . ' OFFSET ' . (($seite - 1) * SBA_PRO_SEITE));
    $st->execute($p);
    $liste = $st->fetchAll();

    $zaehler = array_fill_keys(array_keys(STEYRER_STATUS), 0);
    foreach ($db->query('SELECT status, COUNT(*) AS n FROM anfragen GROUP BY status') as $r) {
        $zaehler[$r['status']] = (int) $r['n'];
    }
    $alle = array_sum($zaehler);

    echo '<div class="adm-title"><h1>Anfragen</h1><a class="btn btn--ghost btn--sm" href="' . steyrer_e(sba_url(['export' => 'anfragen'])) . '">CSV exportieren</a></div>';

    echo '<nav class="filter" aria-label="Nach Status filtern">';
    echo '<a href="' . steyrer_e(sba_url(['ansicht' => 'anfragen', 'q' => $q])) . '"' . ($status === '' ? ' aria-current="true"' : '') . '>Alle <span>' . sba_zahl($alle) . '</span></a>';
    foreach (STEYRER_STATUS as $k => $label) {
        echo '<a href="' . steyrer_e(sba_url(['ansicht' => 'anfragen', 'status' => $k, 'q' => $q])) . '"' . ($status === $k ? ' aria-current="true"' : '') . '>' . steyrer_e($label) . ' <span>' . sba_zahl($zaehler[$k] ?? 0) . '</span></a>';
    }
    echo '</nav>';

    echo '<form class="search" method="get" action="/admin/" role="search"><input type="hidden" name="ansicht" value="anfragen">';
    if ($status !== '') {
        echo '<input type="hidden" name="status" value="' . steyrer_e($status) . '">';
    }
    echo '<label class="visually-hidden" for="suche">Anfragen durchsuchen</label>'
        . '<input class="input" type="search" id="suche" name="q" value="' . steyrer_e($q) . '" placeholder="Name, Ort, PLZ, Telefon oder E-Mail">'
        . '<button class="btn btn--sm adm-btn-dark" type="submit">Suchen</button>';
    if ($q !== '') {
        echo '<a class="search__reset" href="' . steyrer_e(sba_url(['ansicht' => 'anfragen', 'status' => $status])) . '">Suche löschen</a>';
    }
    echo '</form>';

    echo '<p class="adm-count">' . ($anzahl === 1 ? '1 Anfrage' : sba_zahl($anzahl) . ' Anfragen') . ($q !== '' ? ' für „' . steyrer_e($q) . '“' : '') . '</p>';

    if (!$liste) {
        echo '<p class="adm-empty">' . ($q !== '' || $status !== '' ? 'Keine Anfragen gefunden.' : 'Noch keine Anfragen eingegangen.') . '</p>';
        return;
    }

    $zurueck = http_build_query(array_filter(['ansicht' => 'anfragen', 'status' => $status, 'q' => $q, 'seite' => $seite > 1 ? (string) $seite : '']));
    echo '<div class="reqs"><div class="reqs__head" aria-hidden="true"><span>Eingang</span><span>Name</span><span>Telefon</span><span>Ort</span><span>Leistungen</span><span>Zeitraum</span><span>Rückruf</span><span>Status</span></div>';
    foreach ($liste as $a) {
        sba_anfrage($a, $a['id'] == $offenId, $zurueck);
    }
    echo '</div>';
    sba_blaettern($seite, $seiten, ['ansicht' => 'anfragen', 'status' => $status, 'q' => $q]);
}

function sba_anfrage(array $a, bool $offen, string $zurueck): void
{
    $id = (int) $a['id'];
    $name = (string) ($a['name'] ?? '');
    $tel = (string) ($a['telefon'] ?? '');
    $telHref = preg_replace('/[^\d+]/', '', $tel) ?? '';
    $ads = sba_herkunft($a) === 'ads';

    echo '<details class="req" id="anfrage-' . $id . '"' . ($offen ? ' open' : '') . '>';
    echo '<summary class="req__row">';
    echo '<span class="req__cell" data-label="Eingang">' . steyrer_e(sba_datum($a['erstellt'])) . '</span>';
    echo '<span class="req__cell req__name" data-label="Name">' . steyrer_e($name !== '' ? $name : 'ohne Namen') . '</span>';
    echo '<span class="req__cell" data-label="Telefon">' . ($tel !== '' ? '<a href="tel:' . steyrer_e($telHref) . '">' . steyrer_e($tel) . '</a>' : '') . '</span>';
    echo '<span class="req__cell" data-label="Ort">' . steyrer_e(trim(($a['plz'] ?? '') . ' ' . ($a['ort'] ?? ''))) . '</span>';
    echo '<span class="req__cell" data-label="Leistungen">' . steyrer_e(implode(', ', sba_leistungen($a['leistungen']))) . '</span>';
    echo '<span class="req__cell" data-label="Zeitraum">' . steyrer_e(STEYRER_ZEITRAEUME[$a['zeitraum'] ?? ''] ?? (string) ($a['zeitraum'] ?? '')) . '</span>';
    echo '<span class="req__cell" data-label="Rückruf">' . steyrer_e(STEYRER_RUECKRUF[$a['rueckruf'] ?? ''] ?? (string) ($a['rueckruf'] ?? '')) . '</span>';
    echo '<span class="req__cell req__status" data-label="Status">' . sba_badge((string) $a['status'])
        . ($ads ? ' <span class="tag">Google Ads</span>' : '')
        . (empty($a['mail_ok']) ? ' <span class="tag tag--warn">Mail fehlgeschlagen</span>' : '') . '</span>';
    echo '</summary>';

    echo '<div class="req__body">';
    if (empty($a['mail_ok'])) {
        echo '<p class="adm-msg adm-msg--fehler">Die Benachrichtigungs-Mail zu dieser Anfrage konnte nicht versendet werden. Die Anfrage ist nur hier im Dashboard gespeichert. Bitte melden Sie sich direkt bei der Person.</p>';
    }
    echo '<div class="req__grid"><div class="req__main">';
    echo '<h3 class="req__h">Beschreibung</h3>';
    $beschr = (string) ($a['beschreibung'] ?? '');
    echo $beschr !== '' ? '<p class="req__text">' . steyrer_e($beschr) . '</p>' : '<p class="adm-muted">Keine Beschreibung angegeben.</p>';

    $fotos = sba_fotos($a);
    if ($fotos) {
        echo '<h3 class="req__h">Fotos (' . count($fotos) . ')</h3><ul class="fotos">';
        foreach ($fotos as $f) {
            $src = '/admin/datei.php?' . http_build_query(['id' => $id, 'f' => $f]);
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            echo '<li><a href="' . steyrer_e($src) . '" target="_blank" rel="noopener">';
            if ($ext === 'heic' || $ext === 'heif') {
                echo '<span class="fotos__heic">' . steyrer_e(strtoupper($ext)) . '-Foto<br>öffnen</span>';
            } else {
                echo '<img src="' . steyrer_e($src) . '" alt="Foto zur Anfrage" loading="lazy">';
            }
            echo '<span class="visually-hidden"> (Original in neuem Tab)</span></a></li>';
        }
        echo '</ul>';
    }
    echo '</div>';

    echo '<dl class="facts">';
    $email = (string) ($a['email'] ?? '');
    sba_fakt('E-Mail', $email !== '' ? '<a href="mailto:' . steyrer_e($email) . '">' . steyrer_e($email) . '</a>' : '');
    sba_fakt('Objekt', steyrer_e(STEYRER_OBJEKTE[$a['objekt'] ?? ''] ?? (string) ($a['objekt'] ?? '')));
    sba_fakt('Anfrage-Nr.', '#' . $id);
    if (!empty($a['geaendert'])) {
        sba_fakt('Zuletzt bearbeitet', steyrer_e(sba_datum($a['geaendert'])));
    }
    sba_fakt('Landingpage', steyrer_e((string) ($a['landingpage'] ?? '')), true);
    sba_fakt('Referrer', steyrer_e((string) ($a['referrer'] ?? '')), true);
    $utm = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $k) {
        if (trim((string) ($a[$k] ?? '')) !== '') {
            $utm[] = substr($k, 4) . ': ' . $a[$k];
        }
    }
    sba_fakt('UTM', steyrer_e(implode(' · ', $utm)), true);
    $klick = [];
    foreach (['gclid', 'gbraid', 'wbraid'] as $k) {
        if (trim((string) ($a[$k] ?? '')) !== '') {
            $klick[] = $k . ': ' . $a[$k];
        }
    }
    sba_fakt('Google-Ads-Kennung', steyrer_e(implode(' · ', $klick)), true);
    echo '</dl></div>';

    echo '<div class="req__actions">';
    echo '<form method="post" action="/admin/" class="req__form">' . sba_csrf_feld()
        . '<input type="hidden" name="aktion" value="anfrage_speichern"><input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="zurueck" value="' . steyrer_e($zurueck) . '">';
    echo '<div class="field"><label for="st-' . $id . '">Status</label><select class="input" id="st-' . $id . '" name="status">';
    foreach (STEYRER_STATUS as $k => $label) {
        echo '<option value="' . steyrer_e($k) . '"' . ($k === $a['status'] ? ' selected' : '') . '>' . steyrer_e($label) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="field"><label for="no-' . $id . '">Notiz</label><textarea class="input" id="no-' . $id . '" name="notiz" rows="3" maxlength="4000">' . steyrer_e((string) ($a['notiz'] ?? '')) . '</textarea></div>';
    echo '<p><button class="btn btn--sm" type="submit">Speichern</button></p></form>';
    echo '<form method="post" action="/admin/" class="req__delete" data-confirm="Anfrage #' . $id . ' von ' . steyrer_e($name !== '' ? $name : 'ohne Namen') . ' samt Fotos endgültig löschen?">' . sba_csrf_feld()
        . '<input type="hidden" name="aktion" value="anfrage_loeschen"><input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="zurueck" value="' . steyrer_e($zurueck) . '">'
        . '<button class="btn-del" type="submit">Anfrage löschen</button></form>';
    echo '</div></div></details>';
}

function sba_fakt(string $label, string $htmlWert, bool $klein = false): void
{
    if ($htmlWert === '') {
        return;
    }
    echo '<div' . ($klein ? ' class="facts--small"' : '') . '><dt>' . steyrer_e($label) . '</dt><dd>' . $htmlWert . '</dd></div>';
}

/* ---------------------------------------------------------------- E-Mail-Kontakte */

function sba_ansicht_kontakte(): void
{
    $db = steyrer_db();
    $status = (string) ($_GET['status'] ?? '');
    if (!isset(STEYRER_TIPPS[$status])) {
        $status = '';
    }
    $w = $status !== '' ? ' WHERE tipps = ?' : '';
    $p = $status !== '' ? [$status] : [];
    $st = $db->prepare('SELECT COUNT(*) FROM kontakte' . $w);
    $st->execute($p);
    $anzahl = (int) $st->fetchColumn();
    $seiten = max(1, (int) ceil($anzahl / SBA_PRO_SEITE));
    $seite = max(1, min($seiten, (int) ($_GET['seite'] ?? 1)));
    $st = $db->prepare('SELECT * FROM kontakte' . $w . ' ORDER BY erstellt DESC, id DESC LIMIT ' . SBA_PRO_SEITE . ' OFFSET ' . (($seite - 1) * SBA_PRO_SEITE));
    $st->execute($p);
    $liste = $st->fetchAll();

    $zaehler = array_fill_keys(array_keys(STEYRER_TIPPS), 0);
    foreach ($db->query('SELECT tipps, COUNT(*) AS n FROM kontakte GROUP BY tipps') as $r) {
        $zaehler[$r['tipps']] = (int) $r['n'];
    }

    echo '<div class="adm-title"><h1>E-Mail-Kontakte</h1><a class="btn btn--ghost btn--sm" href="' . steyrer_e(sba_url(['export' => 'kontakte'])) . '">CSV exportieren</a></div>';
    echo '<p class="adm-note"><strong>Wichtig:</strong> Für Werbe-Mails und Tipps nur Adressen mit Status „Tipps: bestätigt“ verwenden. Alle anderen haben nur die Checkliste angefordert oder ihre Einwilligung nicht bestätigt bzw. widerrufen.</p>';

    echo '<nav class="filter" aria-label="Nach Status filtern">';
    echo '<a href="' . steyrer_e(sba_url(['ansicht' => 'kontakte'])) . '"' . ($status === '' ? ' aria-current="true"' : '') . '>Alle <span>' . sba_zahl(array_sum($zaehler)) . '</span></a>';
    foreach (STEYRER_TIPPS as $k => $label) {
        echo '<a href="' . steyrer_e(sba_url(['ansicht' => 'kontakte', 'status' => $k])) . '"' . ($status === $k ? ' aria-current="true"' : '') . '>' . steyrer_e($label) . ' <span>' . sba_zahl($zaehler[$k] ?? 0) . '</span></a>';
    }
    echo '</nav>';

    if (!$liste) {
        echo '<p class="adm-empty">' . ($status !== '' ? 'Keine Kontakte mit diesem Status.' : 'Noch keine E-Mail-Kontakte.') . '</p>';
        return;
    }
    $zurueck = http_build_query(array_filter(['ansicht' => 'kontakte', 'status' => $status, 'seite' => $seite > 1 ? (string) $seite : '']));
    echo '<table class="tbl tbl--stack"><thead><tr><th scope="col">Eingang</th><th scope="col">E-Mail</th><th scope="col">Quelle</th><th scope="col">Seite</th><th scope="col">Status</th><th scope="col">Bestätigt am</th><th scope="col"><span class="visually-hidden">Aktion</span></th></tr></thead><tbody>';
    foreach ($liste as $k) {
        $quelle = (string) $k['quelle'];
        $quelleLabel = STEYRER_POPUP_VARIANTEN[$quelle] ?? ($quelle === 'seite' ? 'Seite' : $quelle);
        echo '<tr>'
            . '<td data-label="Eingang" class="tbl__date">' . steyrer_e(sba_datum($k['erstellt'])) . '</td>'
            . '<td data-label="E-Mail" class="tbl__strong">' . steyrer_e($k['email']) . '</td>'
            . '<td data-label="Quelle">' . steyrer_e($quelleLabel) . '</td>'
            . '<td data-label="Seite" class="tbl__path">' . steyrer_e($k['seite']) . '</td>'
            . '<td data-label="Status">' . sba_tipps_badge((string) $k['tipps']) . (empty($k['mail_ok']) ? ' <span class="tag tag--warn">Mail fehlgeschlagen</span>' : '') . '</td>'
            . '<td data-label="Bestätigt am">' . steyrer_e(sba_datum($k['bestaetigt_am'])) . (!empty($k['abgemeldet_am']) ? '<br><span class="adm-muted">abgemeldet ' . steyrer_e(sba_datum($k['abgemeldet_am'], false)) . '</span>' : '') . '</td>'
            . '<td class="tbl__action"><form method="post" action="/admin/" data-confirm="E-Mail-Kontakt ' . steyrer_e($k['email']) . ' endgültig löschen?">' . sba_csrf_feld()
            . '<input type="hidden" name="aktion" value="kontakt_loeschen"><input type="hidden" name="id" value="' . (int) $k['id'] . '">'
            . '<input type="hidden" name="zurueck" value="' . steyrer_e($zurueck) . '">'
            . '<button class="btn-del" type="submit">Löschen<span class="visually-hidden"> ' . steyrer_e($k['email']) . '</span></button></form></td>'
            . '</tr>';
    }
    echo '</tbody></table>';
    sba_blaettern($seite, $seiten, ['ansicht' => 'kontakte', 'status' => $status]);
}

/* ---------------------------------------------------------------- Popups */

function sba_ansicht_popups(): void
{
    $db = steyrer_db();
    $tage = [];
    for ($i = 0; $i < 30; $i++) {
        $tage[date('Y-m-d', strtotime('-' . $i . ' days'))] = [];
    }
    $st = $db->prepare('SELECT tag, variante, typ, anzahl FROM popup_stats WHERE tag >= ?');
    $st->execute([array_key_last($tage)]);
    $summe = [];
    foreach ($st as $r) {
        if (!isset($tage[$r['tag']])) {
            continue;
        }
        $tage[$r['tag']][$r['variante']][$r['typ']] = (int) $r['anzahl'];
        $summe[$r['variante']][$r['typ']] = ($summe[$r['variante']][$r['typ']] ?? 0) + (int) $r['anzahl'];
    }
    $var = array_keys(STEYRER_POPUP_VARIANTEN);
    $typ = array_keys(STEYRER_POPUP_TYPEN);

    echo '<div class="adm-title"><h1>Popups</h1><p class="adm-muted">Letzte 30 Tage</p></div>';

    echo '<dl class="kpis kpis--4">';
    foreach ($var as $v) {
        $view = $summe[$v]['view'] ?? 0;
        echo '<div class="kpi"><dt>' . steyrer_e(STEYRER_POPUP_VARIANTEN[$v]) . ': Eintragungen</dt><dd>' . steyrer_e(sba_quote($summe[$v]['submit'] ?? 0, $view)) . '</dd><dd class="kpi__sub">' . sba_zahl($summe[$v]['submit'] ?? 0) . ' von ' . sba_zahl($view) . ' Anzeigen</dd></div>';
        echo '<div class="kpi"><dt>' . steyrer_e(STEYRER_POPUP_VARIANTEN[$v]) . ': geschlossen</dt><dd>' . steyrer_e(sba_quote($summe[$v]['close'] ?? 0, $view)) . '</dd><dd class="kpi__sub">' . sba_zahl($summe[$v]['close'] ?? 0) . ' von ' . sba_zahl($view) . ' Anzeigen</dd></div>';
    }
    echo '</dl>';

    echo '<table class="tbl tbl--num tbl--stack tbl--pop"><thead><tr><th scope="col" rowspan="2">Tag</th>';
    foreach ($var as $v) {
        echo '<th scope="colgroup" colspan="3" class="tbl__group">' . steyrer_e(STEYRER_POPUP_VARIANTEN[$v]) . '</th>';
    }
    echo '</tr><tr>';
    foreach ($var as $v) {
        foreach ($typ as $t) {
            echo '<th scope="col">' . steyrer_e(strtolower(STEYRER_POPUP_TYPEN[$t])) . '</th>';
        }
    }
    echo '</tr></thead><tbody>';
    foreach ($tage as $tag => $d) {
        $leer = !$d;
        echo '<tr' . ($leer ? ' class="tbl__empty"' : '') . '><th scope="row" data-label="Tag">' . steyrer_e(sba_wochentag($tag)) . '</th>';
        foreach ($var as $v) {
            foreach ($typ as $t) {
                $n = $d[$v][$t] ?? 0;
                echo '<td data-label="' . steyrer_e(SBA_POPUP_KURZ[$v] . ' ' . strtolower(STEYRER_POPUP_TYPEN[$t])) . '">' . ($n > 0 ? sba_zahl($n) : '<span class="adm-muted">0</span>') . '</td>';
            }
        }
        echo '</tr>';
    }
    echo '</tbody><tfoot><tr><th scope="row" data-label="">Summe</th>';
    foreach ($var as $v) {
        foreach ($typ as $t) {
            echo '<td data-label="' . steyrer_e(SBA_POPUP_KURZ[$v] . ' ' . strtolower(STEYRER_POPUP_TYPEN[$t])) . '">' . sba_zahl($summe[$v][$t] ?? 0) . '</td>';
        }
    }
    echo '</tr><tr><th scope="row" data-label="">Quote</th>';
    foreach ($var as $v) {
        $view = $summe[$v]['view'] ?? 0;
        echo '<td data-label="' . steyrer_e(SBA_POPUP_KURZ[$v]) . ' angezeigt">' . ($view > 0 ? '100 %' : '–') . '</td>'
            . '<td data-label="' . steyrer_e(SBA_POPUP_KURZ[$v]) . ' geschlossen">' . steyrer_e(sba_quote($summe[$v]['close'] ?? 0, $view)) . '</td>'
            . '<td data-label="' . steyrer_e(SBA_POPUP_KURZ[$v]) . ' eingetragen">' . steyrer_e(sba_quote($summe[$v]['submit'] ?? 0, $view)) . '</td>';
    }
    echo '</tr></tfoot></table>';

    echo '<section class="adm-block" aria-labelledby="h-test"><h2 id="h-test">Popups testen</h2>'
        . '<p>Hängen Sie an eine beliebige Seitenadresse <code>?popup=exit</code> (Exit-Popup) oder <code>?popup=slide</code> (Hinweis während des Besuchs) an, zum Beispiel <code>' . steyrer_e(steyrer_site_url('/gesamtumbau/')) . '?popup=exit</code>. Das Popup erscheint dann sofort.</p>'
        . '<p class="adm-hint">Quote = Eintragungen ÷ Anzeigen. Eigene Testaufrufe werden mitgezählt.</p></section>';
}

function sba_wochentag(string $tag): string
{
    $t = strtotime($tag);
    if ($t === false) {
        return $tag;
    }
    $wt = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', $t)];
    return $wt . ', ' . date('d.m.Y', $t);
}

/* ---------------------------------------------------------------- Export */

function sba_export(string $art): never
{
    $db = steyrer_db();
    if ($art === 'anfragen') {
        $kopf = ['Nr.', 'Eingang', 'Status', 'Name', 'Telefon', 'E-Mail', 'PLZ', 'Ort', 'Objekt', 'Leistungen', 'Zeitraum', 'Rückruf', 'Beschreibung', 'Notiz', 'Fotos', 'Zuletzt bearbeitet', 'Mail versendet', 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'Landingpage', 'Referrer'];
        $rows = $db->query('SELECT * FROM anfragen ORDER BY erstellt DESC, id DESC');
        $map = static fn(array $a): array => [
            $a['id'], sba_datum($a['erstellt']), STEYRER_STATUS[$a['status']] ?? $a['status'], $a['name'], $a['telefon'], $a['email'], $a['plz'], $a['ort'],
            STEYRER_OBJEKTE[$a['objekt'] ?? ''] ?? $a['objekt'], implode(', ', sba_leistungen($a['leistungen'])),
            STEYRER_ZEITRAEUME[$a['zeitraum'] ?? ''] ?? $a['zeitraum'], STEYRER_RUECKRUF[$a['rueckruf'] ?? ''] ?? $a['rueckruf'],
            $a['beschreibung'], $a['notiz'], count(sba_fotos($a)), sba_datum($a['geaendert']), empty($a['mail_ok']) ? 'nein' : 'ja',
            $a['gclid'], $a['gbraid'], $a['wbraid'], $a['utm_source'], $a['utm_medium'], $a['utm_campaign'], $a['utm_term'], $a['utm_content'], $a['landingpage'], $a['referrer'],
        ];
    } else {
        $kopf = ['Nr.', 'Eingang', 'E-Mail', 'Quelle', 'Seite', 'Status', 'Bestätigt am', 'Abgemeldet am', 'Mail versendet', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign'];
        $rows = $db->query('SELECT * FROM kontakte ORDER BY erstellt DESC, id DESC');
        $map = static fn(array $k): array => [
            $k['id'], sba_datum($k['erstellt']), $k['email'], STEYRER_POPUP_VARIANTEN[$k['quelle']] ?? ($k['quelle'] === 'seite' ? 'Seite' : $k['quelle']),
            $k['seite'], STEYRER_TIPPS[$k['tipps']] ?? $k['tipps'], sba_datum($k['bestaetigt_am']), sba_datum($k['abgemeldet_am']),
            empty($k['mail_ok']) ? 'nein' : 'ja', $k['gclid'], $k['utm_source'], $k['utm_medium'], $k['utm_campaign'],
        ];
    }
    $datei = 'steyrer-' . $art . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $datei . '"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $zeile = static function (array $werte) use ($out): void {
        $werte = array_map(static fn($v) => steyrer_csv_safe(str_replace(["\r\n", "\r"], "\n", (string) ($v ?? ''))), $werte);
        fputcsv($out, $werte, ';', '"', '', "\r\n");
    };
    $zeile($kopf);
    foreach ($rows as $r) {
        $zeile($map($r));
    }
    fclose($out);
    exit;
}
