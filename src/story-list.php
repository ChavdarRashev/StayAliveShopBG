<?php
// Stories list page — /stories
// Loaded by index.php router when the one-segment URL is /stories.
// $item — Item instance already created in the router.

require_once __DIR__ . '/settings17/incl.php';

$stories = $item->getAllObjectStories_CC();

$og_title       = 'Статии — StayAliveShop';
$og_type        = 'website';
$og_url         = 'https://' . $_SERVER['HTTP_HOST'] . '/stories';
$og_description = 'Articles, guides and stories from StayAliveShop — survival, knives, outdoor and tactical gear.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';

/**
 * Extract the src of the first <img> found in an HTML string.
 */
function extractFirstImage(string $html): string
{
    if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $html, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Return the first $count sentences from a plain-text string.
 */
function firstSentences(string $text, int $count = 5): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    preg_match_all('/[^.!?]*[.!?]+(?:\s+|$)/u', $text, $m);
    $sentences = array_slice($m[0], 0, $count);
    $excerpt   = trim(implode('', $sentences));
    // Fallback: if no sentence-ending punctuation found, cut by characters
    return $excerpt !== '' ? $excerpt : mb_substr($text, 0, 400);
}
?>

<main role="main">
    <div class="container-xl py-4">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Статии</li>
            </ol>
        </nav>

        <h1>Статии</h1>

        <?php if (empty($stories)): ?>
            <p>Няма намерени статии.</p>
        <?php else: ?>

            <?php foreach ($stories as $s):
                $title   = htmlspecialchars($s['title'], ENT_QUOTES, 'UTF-8');
                $href    = '/stories/' . rawurlencode($s['url']);
                $imgSrc  = extractFirstImage($s['text']);
                $excerpt = firstSentences($s['plain_text'], 5);
            ?>
            <div class="row g-0 mb-6 border rounded-3 overflow-hidden">

                <?php if ($imgSrc !== ''): ?>
                <!-- Image column — only rendered when image exists -->
                <div class="col-12 col-md-3 col-lg-2">
                    <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>">
                        <img src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>"
                             alt="<?= $title ?>"
                             class="img-fluid w-100 h-100 object-fit-cover"
                             style="min-height: 160px; max-height: 220px;">
                    </a>
                </div>
                <?php endif; ?>

                <!-- Text column — full width when no image, partial when image present -->
                <div class="<?= $imgSrc !== '' ? 'col-12 col-md-9 col-lg-10' : 'col-12' ?> p-3 d-flex flex-column justify-content-start">
                    <h2 class="h5 mb-1" style="font-size: var(--font_size_header_item);">
                        <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
                           class="text-decoration-none" style="color: var(--link_color);">
                            <?= $title ?>
                        </a>
                    </h2>
                    <p class="fs-sm text-muted mb-2">
                        by <?= htmlspecialchars($s['author'], ENT_QUOTES, 'UTF-8') ?>
                        &nbsp;<?= htmlspecialchars(date('d M Y', strtotime($s['date'])), ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <?php if ($excerpt !== ''): ?>
                        <p class="mb-2 fs-md" style="color: var(--font_color);">
                            <?=$excerpt ?>
                        </p>
                    <?php endif; ?>
                    <div>
                        <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
                           class="btn custom-readmore mt-2 ">
                            Read more
                        </a>
                    </div>
                </div>

            </div>
            <?php endforeach; ?>

        <?php endif; ?>
        <?php include(__DIR__ . '/incl-warning.php'); ?>
    </div>

</main>

<?php require_once __DIR__ . '/footer.php'; ?>
