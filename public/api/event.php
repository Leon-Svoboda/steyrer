<?php
/**
 * Steyrer Bau: Zähler für Popup-Hinweise (per navigator.sendBeacon).
 * POST variante=exit|slide, typ=view|close → 204. Speichert nur Tageszähler, keine personenbezogenen Daten.
 * "submit" zählt /api/kontakt.php selbst.
 */
declare(strict_types=1);

// Fehlerdetails (Pfade, SQL) nie an den Browser, nur ins Fehlerprotokoll
ini_set('display_errors', '0');

require __DIR__ . '/lib.php';

const SB_EVENT_VARIANTEN = ['exit', 'slide'];
const SB_EVENT_TYPEN     = ['view', 'close'];

function sb_event_status(int $status): never
{
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    sb_event_status(405);
}

$variante = $_POST['variante'] ?? '';
$typ = $_POST['typ'] ?? '';
if (!is_string($variante) || !is_string($typ)
    || !in_array($variante, SB_EVENT_VARIANTEN, true) || !in_array($typ, SB_EVENT_TYPEN, true)) {
    sb_event_status(400);
}

try {
    if (!steyrer_rate_limit('event', 120, 3600)) {
        sb_event_status(429);
    }
    steyrer_db()->prepare('INSERT INTO popup_stats (tag, variante, typ, anzahl) VALUES (?, ?, ?, 1)
        ON CONFLICT(tag, variante, typ) DO UPDATE SET anzahl = anzahl + 1')
        ->execute([date('Y-m-d'), $variante, $typ]);
} catch (Throwable $e) {
    error_log('[event] ' . $e->getMessage());
    sb_event_status(503);
}

sb_event_status(204);
