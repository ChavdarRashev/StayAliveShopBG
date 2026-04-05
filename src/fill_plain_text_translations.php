<?php
/**
 * One-time utility: populate item_translations.plain_text from item_translations.text
 * Strips HTML tags, decodes HTML entities, collapses whitespace.
 *
 * Run once from CLI:  php fill_plain_text_translations.php
 * Or from browser, then delete or restrict access to this file.
 *
 * Processes rows in batches of 200 to avoid memory spikes.
 */

require_once __DIR__ . '/settings17/incfp.php';

const BATCH_SIZE = 200;

// ── DB connection ─────────────────────────────────────────────────────────────
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage() . "\n");
}

/**
 * Convert HTML content to clean plain text:
 * 1. Decode HTML entities  (&amp; → &,  &nbsp; → space, etc.)
 * 2. Strip all HTML tags
 * 3. Collapse multiple spaces/newlines into a single space
 * 4. Trim
 */
function htmlToPlainText(string $html): string
{
    // Replace block-level tags with a space so words don't merge
    $html = preg_replace('/<(p|br|div|li|h[1-6]|tr|td|th)[^>]*>/i', ' ', $html) ?? $html;

    // Decode entities (handles &nbsp; &amp; &lt; &gt; etc.)
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // Collapse whitespace
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

    return trim($text);
}

// ── Count total rows ──────────────────────────────────────────────────────────
$total = (int) $pdo->query("SELECT COUNT(*) FROM item_translations")->fetchColumn();

if ($total === 0) {
    echo "No rows found in item_translations.\n";
    exit();
}

echo "Total rows to process: {$total}\n";
echo "Batch size: " . BATCH_SIZE . "\n\n";

// ── Process in batches ────────────────────────────────────────────────────────
$update  = $pdo->prepare("UPDATE item_translations SET plain_text = ? WHERE id = ?");
$select  = $pdo->prepare(
    "SELECT id, text FROM item_translations ORDER BY id ASC LIMIT ? OFFSET ?"
);

$offset  = 0;
$updated = 0;
$skipped = 0; // rows where text was already empty

while ($offset < $total) {
    $select->bindValue(1, BATCH_SIZE, PDO::PARAM_INT);
    $select->bindValue(2, $offset,    PDO::PARAM_INT);
    $select->execute();
    $rows = $select->fetchAll();

    foreach ($rows as $row) {
        $plain = htmlToPlainText((string) $row['text']);

        if ($plain === '') {
            $skipped++;
            $offset++;
            continue;
        }

        $update->execute([$plain, $row['id']]);
        $updated++;
    }

    $offset += BATCH_SIZE;
    $done    = min($offset, $total);
    $pct     = round($done / $total * 100);
    echo "Processed {$done}/{$total} ({$pct}%) — updated: {$updated}, skipped empty: {$skipped}\n";
    flush();
}

echo "\nDone. Updated: {$updated} rows. Skipped (empty text): {$skipped} rows.\n";
