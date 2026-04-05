<?php
/**
 * Live search AJAX endpoint.
 * GET /search-ajax?q=term  → JSON array of results
 */

// Must be before any output (including session_start in incl.php)
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/settings17/incl.php';

// ── Validate input ─────────────────────────────────────────────────────────────
$q = trim((string) ($_GET['q'] ?? ''));

if (mb_strlen($q, 'UTF-8') < 4) {
    echo json_encode([]);
    exit();
}

if (mb_strlen($q, 'UTF-8') > 100) {
    $q = mb_substr($q, 0, 100, 'UTF-8');
}

// ── Guard: DB connection must exist ───────────────────────────────────────────
if (empty($DBconnector)) {
    echo json_encode(['error' => 'db_unavailable']);
    exit();
}

// ── Search ────────────────────────────────────────────────────────────────────
try {
    $searchItem = new Item($DBconnector);
    $results    = $searchItem->searchSite_CC($q, 12);

    $output = [];
    foreach ($results as $r) {
        $output[] = [
            'type'  => $r['type'],
            'name'  => $r['name'],
            'url'   => $r['url'],
            'img'   => $r['img'],
            'score' => $r['score'] ?? null,  // TODO: remove after troubleshooting
        ];
    }

    echo json_encode($output, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    $msg = defined('APP_ENV') && APP_ENV === 'dev'
        ? $e->getMessage()
        : 'search_error';
    echo json_encode(['error' => $msg]);
}
