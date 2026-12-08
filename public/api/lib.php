<?php
/*
 * Steyrer Bau – gemeinsame Funktionen (Datenbank, Mail, Sicherheit).
 * Wird von /anfrage.php, /api/*.php und /admin/*.php eingebunden. Nie direkt aufrufbar.
 */
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'lib.php') { http_response_code(404); exit; }

const STEYRER_SCHEMA = <<<'SQL'
CREATE TABLE IF NOT EXISTS anfragen (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  erstellt      TEXT NOT NULL,
  geaendert     TEXT,
  status        TEXT NOT NULL DEFAULT 'neu',
  leistungen    TEXT NOT NULL DEFAULT '',
  objekt        TEXT, plz TEXT, ort TEXT, zeitraum TEXT, beschreibung TEXT,
  name          TEXT, telefon TEXT, email TEXT, rueckruf TEXT,
  fotos         TEXT NOT NULL DEFAULT '[]',
  gclid TEXT, gbraid TEXT, wbraid TEXT,
  utm_source TEXT, utm_medium TEXT, utm_campaign TEXT, utm_term TEXT, utm_content TEXT,
  landingpage TEXT, referrer TEXT,
  mail_ok       INTEGER NOT NULL DEFAULT 1,
  notiz         TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS anfragen_erstellt ON anfragen (erstellt);
CREATE TABLE IF NOT EXISTS kontakte (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  erstellt      TEXT NOT NULL,
  email         TEXT NOT NULL UNIQUE,
  quelle        TEXT NOT NULL DEFAULT '',
  seite         TEXT NOT NULL DEFAULT '',
  tipps         TEXT NOT NULL DEFAULT 'nein',
  token         TEXT NOT NULL,
  bestaetigt_am TEXT,
  abgemeldet_am TEXT,
  mail_ok       INTEGER NOT NULL DEFAULT 1,
  gclid TEXT, utm_source TEXT, utm_medium TEXT, utm_campaign TEXT
);
CREATE INDEX IF NOT EXISTS kontakte_erstellt ON kontakte (erstellt);
CREATE TABLE IF NOT EXISTS popup_stats (
  tag      TEXT NOT NULL,
  variante TEXT NOT NULL,
  typ      TEXT NOT NULL,
  anzahl   INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (tag, variante, typ)
);
CREATE TABLE IF NOT EXISTS rate_limit (
  bucket TEXT NOT NULL,
  schluessel TEXT NOT NULL,
  zeit   INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS rate_limit_idx ON rate_limit (bucket, schluessel, zeit);
SQL;

/* Werte -> Beschriftungen (gemeinsam für Formular, Mails und Dashboard) */
const STEYRER_LEISTUNGEN = [
    'gesamtumbau' => 'Gesamtumbau', 'bad' => 'Bad', 'maler' => 'Malerarbeiten', 'fliesen' => 'Fliesen',
    'boden' => 'Boden', 'trockenbau' => 'Trockenbau', 'daemmung' => 'Dämmung/Fassade', 'schimmel' => 'Schimmel',
    'wasserschaden' => 'Wasserschaden', 'diagnose' => 'Diagnose', 'sonstiges' => 'Sonstiges',
];
const STEYRER_OBJEKTE = ['haus' => 'Haus', 'wohnung' => 'Wohnung', 'wohnhausanlage' => 'Wohnhausanlage', 'gewerbe' => 'Gewerbe'];
const STEYRER_ZEITRAEUME = [
    'sofort' => 'So bald wie möglich', '1-3-monate' => 'In 1 bis 3 Monaten', '3-6-monate' => 'In 3 bis 6 Monaten',
    'spaeter' => 'Später', 'offen' => 'Noch offen',
];
const STEYRER_RUECKRUF = ['vormittag' => 'Vormittag', 'mittag' => 'Mittag', 'nachmittag' => 'Nachmittag', 'egal' => 'Egal'];
/* Lead-Prozess laut Plan Kapitel 10 */
const STEYRER_STATUS = [
    'neu' => 'Neu', 'kontaktiert' => 'Kontaktiert', 'besichtigung' => 'Besichtigung', 'angebot' => 'Angebot',
    'auftrag' => 'Auftrag', 'abgesagt' => 'Abgesagt',
];
/* E-Mail-Kontakte: Einwilligung für Tipps per E-Mail (Double-Opt-in) */
const STEYRER_TIPPS = ['nein' => 'Nur Checkliste', 'unbestaetigt' => 'Tipps: unbestätigt', 'bestaetigt' => 'Tipps: bestätigt', 'abgemeldet' => 'Abgemeldet'];
const STEYRER_POPUP_VARIANTEN = ['exit' => 'Exit-Popup', 'slide' => 'Hinweis während des Besuchs'];
const STEYRER_POPUP_TYPEN = ['view' => 'Angezeigt', 'close' => 'Geschlossen', 'submit' => 'Eingetragen'];

/** Konfiguration lesen; Umgebungsvariablen überschreiben (nur für lokale Tests gedacht). */
function steyrer_config(string $key): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
        $env = [
            'mail_mode' => 'STEYRER_MAIL_MODE', 'admin_password_hash' => 'STEYRER_ADMIN_HASH',
            'data_dir' => 'STEYRER_DATA_DIR', 'site_url' => 'STEYRER_SITE_URL',
        ];
        foreach ($env as $k => $name) {
            $v = getenv($name);
            if ($v !== false && $v !== '') {
                $cfg[$k] = $v;
            }
        }
        date_default_timezone_set((string) ($cfg['timezone'] ?? 'Europe/Vienna'));
    }
    return $cfg[$key] ?? null;
}

function steyrer_webroot(): string
{
    return dirname(__DIR__);
}

/** Datenverzeichnis: bevorzugt außerhalb des Webroots, sonst gesperrter Ordner im Webroot. */
function steyrer_data_dir(): string
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    steyrer_config('timezone');
    $candidates = [];
    $cfg = (string) steyrer_config('data_dir');
    if ($cfg !== '') {
        $candidates[] = $cfg;
    }
    $candidates[] = dirname(steyrer_webroot()) . '/steyrer-daten';
    $candidates[] = steyrer_webroot() . '/_daten';
    foreach ($candidates as $c) {
        if (!is_dir($c)) {
            @mkdir($c, 0750, true);
        }
        if (is_dir($c) && is_writable($c)) {
            $real = realpath($c) ?: $c;
            $root = realpath(steyrer_webroot()) ?: steyrer_webroot();
            if (str_starts_with($real, $root)) {
                @file_put_contents($real . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
                @file_put_contents($real . '/index.html', '');
            }
            return $dir = rtrim($real, '/');
        }
    }
    throw new RuntimeException('Kein beschreibbares Datenverzeichnis gefunden.');
}

/** Unterordner im Datenverzeichnis (z. B. "fotos/12", "mails"). */
function steyrer_data_path(string $sub): string
{
    $sub = trim(str_replace(['..', '\\'], '', $sub), '/');
    $p = steyrer_data_dir() . '/' . $sub;
    if (!is_dir($p)) {
        @mkdir($p, 0750, true);
    }
    return $p;
}

function steyrer_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . steyrer_data_dir() . '/steyrer.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec(STEYRER_SCHEMA);
    return $pdo;
}

function steyrer_now(): string
{
    steyrer_config('timezone');
    return date('Y-m-d H:i:s');
}

function steyrer_e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function steyrer_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function steyrer_site_url(string $path = '/'): string
{
    return rtrim((string) steyrer_config('site_url'), '/') . '/' . ltrim($path, '/');
}

function steyrer_wants_json(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

/** JSON-Antwort senden und beenden. */
function steyrer_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Einzeilige Eingabe säubern (kein HTML, keine Steuerzeichen, Länge begrenzt). */
function steyrer_clean_line(mixed $v, int $max = 200): string
{
    if (!is_string($v)) {
        return '';
    }
    $v = strip_tags($v);
    $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max, 'UTF-8');
}

/** Mehrzeiliger Text: Zeilenumbrüche bleiben, sonst wie oben. */
function steyrer_clean_text(mixed $v, int $max = 4000): string
{
    if (!is_string($v)) {
        return '';
    }
    $v = strip_tags(str_replace(["\r\n", "\r"], "\n", $v));
    $v = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', ' ', $v) ?? '';
    $v = preg_replace("/\n{3,}/", "\n\n", $v) ?? '';
    return mb_substr(trim($v), 0, $max, 'UTF-8');
}

function steyrer_valid_email(string $email): bool
{
    return $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && !preg_match('/[\r\n,;<>"\'\\\\]/', $email);
}

function steyrer_header_safe(string $v): string
{
    return trim(str_replace(["\r", "\n", '%0a', '%0d', '%0A', '%0D'], '', $v));
}

function steyrer_encode_header(string $v): string
{
    return '=?UTF-8?B?' . base64_encode(steyrer_header_safe($v)) . '?=';
}

/** CSV-Zelle gegen Formel-Einschleusung absichern (Excel). */
function steyrer_csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

/**
 * E-Mail senden (Text, UTF-8, optional Anhänge).
 * $opts: reply_to (string), attachments (list of ['name' => ..., 'mime' => ..., 'path' => ...])
 * mail_mode "datei": nichts versenden, sondern .eml in <Daten>/mails/ ablegen.
 */
function steyrer_send_mail(string $to, string $subject, string $text, array $opts = []): bool
{
    $to = steyrer_header_safe($to);
    if (!steyrer_valid_email($to)) {
        return false;
    }
    $from = steyrer_header_safe((string) steyrer_config('mail_from'));
    $fromName = (string) steyrer_config('mail_from_name');
    $eol = "\r\n";
    $headers = [
        'From: ' . steyrer_encode_header($fromName) . ' <' . $from . '>',
        'MIME-Version: 1.0',
        'X-Mailer: Steyrer-Bau-Website',
    ];
    if (!empty($opts['reply_to']) && steyrer_valid_email((string) $opts['reply_to'])) {
        $headers[] = 'Reply-To: ' . steyrer_header_safe((string) $opts['reply_to']);
    }
    $attachments = array_filter($opts['attachments'] ?? [], static fn($a) => is_file((string) ($a['path'] ?? '')));
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if (!$attachments) {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text), 76, $eol);
    } else {
        $boundary = 'b' . steyrer_token(12);
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
        $body = '--' . $boundary . $eol
            . 'Content-Type: text/plain; charset=UTF-8' . $eol
            . 'Content-Transfer-Encoding: base64' . $eol . $eol
            . chunk_split(base64_encode($text), 76, $eol);
        foreach ($attachments as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($a['name'] ?? 'datei')) ?: 'datei';
            $mime = preg_match('#^[a-z]+/[a-z0-9.+-]+$#i', (string) ($a['mime'] ?? '')) ? $a['mime'] : 'application/octet-stream';
            $body .= '--' . $boundary . $eol
                . 'Content-Type: ' . $mime . '; name="' . $name . '"' . $eol
                . 'Content-Transfer-Encoding: base64' . $eol
                . 'Content-Disposition: attachment; filename="' . $name . '"' . $eol . $eol
                . chunk_split(base64_encode((string) file_get_contents((string) $a['path'])), 76, $eol);
        }
        $body .= '--' . $boundary . '--' . $eol;
    }
    $encSubject = steyrer_encode_header($subject);

    if (steyrer_config('mail_mode') === 'datei') {
        $file = steyrer_data_path('mails') . '/' . date('Ymd-His') . '-' . steyrer_token(4) . '.eml';
        $raw = 'To: ' . $to . $eol . 'Subject: ' . $encSubject . $eol . implode($eol, $headers) . $eol . $eol . $body;
        return file_put_contents($file, $raw) !== false;
    }
    $headerStr = implode($eol, $headers);
    $ok = @mail($to, $encSubject, $body, $headerStr, '-f' . $from);
    if (!$ok) {
        $ok = @mail($to, $encSubject, $body, $headerStr);
    }
    return $ok;
}

/** Anonymer Schlüssel des Aufrufers für Rate-Limits (keine IP-Speicherung, Tagessalz). */
function steyrer_client_key(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return substr(hash('sha256', $ip . '|' . date('Y-m-d') . '|' . __DIR__), 0, 32);
}

/** true = erlaubt; zählt den Versuch mit. */
function steyrer_rate_limit(string $bucket, int $max, int $windowSeconds): bool
{
    $db = steyrer_db();
    $now = time();
    $key = steyrer_client_key();
    $db->prepare('DELETE FROM rate_limit WHERE zeit < ?')->execute([$now - 86400]);
    $st = $db->prepare('SELECT COUNT(*) FROM rate_limit WHERE bucket = ? AND schluessel = ? AND zeit >= ?');
    $st->execute([$bucket, $key, $now - $windowSeconds]);
    if ((int) $st->fetchColumn() >= $max) {
        return false;
    }
    $db->prepare('INSERT INTO rate_limit (bucket, schluessel, zeit) VALUES (?, ?, ?)')->execute([$bucket, $key, $now]);
    return true;
}

/** Sitzung für das Admin-Dashboard (sichere Cookie-Einstellungen). */
function steyrer_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Hinter einem TLS-Proxy des Hosters fehlt $_SERVER['HTTPS'] (gilt auch für /admin/datei.php)
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_name('steyrer_admin');
    /* SameSite=Lax: Der Dashboard-Link aus der Benachrichtigungs-Mail (Webmailer = fremde Seite) öffnet ohne
       neue Anmeldung. Unbedenklich, weil jede Änderung nur per POST mit CSRF-Token läuft; Lax schickt das
       Cookie bei fremden POST-Anfragen ohnehin nicht mit. */
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

function steyrer_csrf_token(): string
{
    steyrer_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = steyrer_token(32);
    }
    return $_SESSION['csrf'];
}

function steyrer_csrf_check(mixed $token): bool
{
    steyrer_session_start();
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}
