<?php
/*
 * Steyrer Bau – Foto zu einer Anfrage ausliefern (nur für angemeldete Admins).
 * Aufruf: /admin/datei.php?id=<Anfrage-Nr.>&f=<Dateiname>
 */
declare(strict_types=1);

require __DIR__ . '/../api/lib.php';

const SBA_DATEI_TIMEOUT = 7200;
const SBA_DATEI_MUSTER = '/^foto-\d+-[a-f0-9]{8}\.(jpg|png|webp|heic|heif)$/';
const SBA_DATEI_TYPEN = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif'];

function sba_datei_ende(int $code, string $text): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit;
}

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

ini_set('session.gc_maxlifetime', (string) (SBA_DATEI_TIMEOUT + 600));
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cache_limiter', '');
steyrer_session_start();

$hash = (string) steyrer_config('admin_password_hash');
$fp = substr(hash('sha256', $hash . '|' . (string) steyrer_config('admin_user')), 0, 24);
$ok = $hash !== '' && ($_SESSION['admin'] ?? false) === true && ($_SESSION['fp'] ?? '') === $fp
    && time() - (int) ($_SESSION['zuletzt'] ?? 0) <= SBA_DATEI_TIMEOUT;
if (!$ok) {
    sba_datei_ende(403, 'Kein Zugriff. Bitte im Dashboard anmelden.');
}
$_SESSION['zuletzt'] = time();
session_write_close();

$idRoh = $_GET['id'] ?? '';
$f = $_GET['f'] ?? '';
if (!is_string($idRoh) || !ctype_digit($idRoh) || !is_string($f) || !preg_match(SBA_DATEI_MUSTER, $f)) {
    sba_datei_ende(404, 'Datei nicht gefunden.');
}
$id = (int) $idRoh;
if ($id <= 0) {
    sba_datei_ende(404, 'Datei nicht gefunden.');
}

$st = steyrer_db()->prepare('SELECT fotos FROM anfragen WHERE id = ?');
$st->execute([$id]);
$json = $st->fetchColumn();
$liste = is_string($json) ? json_decode($json, true) : null;
if (!is_array($liste) || !in_array($f, $liste, true)) {
    sba_datei_ende(404, 'Datei nicht gefunden.');
}

$ordner = realpath(steyrer_data_dir() . '/fotos/' . $id);
$pfad = $ordner !== false ? realpath($ordner . '/' . $f) : false;
if ($ordner === false || $pfad === false || !str_starts_with($pfad, $ordner . DIRECTORY_SEPARATOR) || !is_file($pfad)) {
    sba_datei_ende(404, 'Datei nicht gefunden.');
}

$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
header('Content-Type: ' . SBA_DATEI_TYPEN[$ext]);
header('Content-Length: ' . (string) filesize($pfad));
header('Content-Disposition: inline; filename="anfrage-' . $id . '-' . $f . '"');
header('Cache-Control: private, max-age=600');
readfile($pfad);
