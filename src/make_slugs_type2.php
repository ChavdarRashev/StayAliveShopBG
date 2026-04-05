<?php
/**
 * One-time utility: generate URL slugs from object.title for rows where type = 2.
 * Transliterates Cyrillic to Latin, then builds a clean slug.
 * Writes the result into object.url.
 *
 * Run once from CLI or browser, then delete or restrict access to this file.
 */

require_once __DIR__ . '/settings17/incfp.php';

// ── DB connection ─────────────────────────────────────────────────────────────
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage());
}

// ── Cyrillic → Latin transliteration map ─────────────────────────────────────
$cyrillicMap = [
    'а' => 'a',  'б' => 'b',  'в' => 'v',  'г' => 'g',  'д' => 'd',
    'е' => 'e',  'ж' => 'zh', 'з' => 'z',  'и' => 'i',  'й' => 'y',
    'к' => 'k',  'л' => 'l',  'м' => 'm',  'н' => 'n',  'о' => 'o',
    'п' => 'p',  'р' => 'r',  'с' => 's',  'т' => 't',  'у' => 'u',
    'ф' => 'f',  'х' => 'h',  'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh',
    'щ' => 'sht','ъ' => 'a',  'ь' => 'y',  'ю' => 'yu', 'я' => 'ya',
    'А' => 'A',  'Б' => 'B',  'В' => 'V',  'Г' => 'G',  'Д' => 'D',
    'Е' => 'E',  'Ж' => 'Zh', 'З' => 'Z',  'И' => 'I',  'Й' => 'Y',
    'К' => 'K',  'Л' => 'L',  'М' => 'M',  'Н' => 'N',  'О' => 'O',
    'П' => 'P',  'Р' => 'R',  'С' => 'S',  'Т' => 'T',  'У' => 'U',
    'Ф' => 'F',  'Х' => 'H',  'Ц' => 'Ts', 'Ч' => 'Ch', 'Ш' => 'Sh',
    'Щ' => 'Sht','Ъ' => 'A',  'Ь' => 'Y',  'Ю' => 'Yu', 'Я' => 'Ya',
];

/**
 * Convert a title string into a URL-safe slug.
 */
function makeSlug(string $title, array $cyrillicMap): string
{
    // Transliterate Cyrillic
    $slug = strtr($title, $cyrillicMap);

    // Lowercase
    $slug = mb_strtolower($slug, 'UTF-8');

    // Replace any non-alphanumeric character with a hyphen
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

    // Trim leading/trailing hyphens
    $slug = trim($slug, '-');

    return $slug;
}

// ── Fetch all type=2 rows ─────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT id, title, url FROM object WHERE type = 2");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($rows)) {
    echo "No rows found with type = 2.\n";
    exit();
}

// ── Update each row ───────────────────────────────────────────────────────────
$update = $pdo->prepare("UPDATE object SET url = ? WHERE id = ?");

$updated = 0;
foreach ($rows as $row) {
    $newSlug = makeSlug($row['title'], $cyrillicMap);

    echo "ID {$row['id']}: \"{$row['title']}\"<br>\n";
    echo "&nbsp;&nbsp;old url: <code>{$row['url']}</code><br>\n";
    echo "&nbsp;&nbsp;new url: <code>{$newSlug}</code><br>\n";

    $update->execute([$newSlug, $row['id']]);
    $updated++;
}

echo "<br>\nDone. Updated <strong>{$updated}</strong> rows.\n";
