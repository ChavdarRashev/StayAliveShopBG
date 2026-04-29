<?php
// Single story page — /stories/{slug}
// Loaded by index.php router; $storyData is the object table row.

require_once __DIR__ . '/settings17/incl.php';

if (empty($storyData)) {
    header('Location: /stories');
    exit();
}

$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

// Open Graph meta — read by header.php
$og_title       = $storyData['title'];
$og_type        = 'article';
$og_url         = $currentUrl;
$og_description = $storyData['description'];

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">
    <div class="container-xl py-4">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item"><a href="/stories">Статии</a></li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= htmlspecialchars($storyData['title'], ENT_QUOTES, 'UTF-8') ?>
                </li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div>

                <h1 class="mb-3" style="font-size: var(--font_size_header);">
                    <?= htmlspecialchars($storyData['title'], ENT_QUOTES, 'UTF-8') ?>
                </h1>

                <?php if (!empty($storyData['author']) || !empty($storyData['date'])): ?>
                <p class="text-muted fs-md mb-4">
                    <?php if (!empty($storyData['author'])): ?>
                        <span><?= htmlspecialchars($storyData['author'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <?php if (!empty($storyData['date']) && $storyData['date'] !== '1000-01-01 00:00:00'): ?>
                        <span class="ms-2"><?= htmlspecialchars(date('d M Y', strtotime($storyData['date'])), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </p>
                <?php endif; ?>

                <div class="story-content lh-base">
                    <?= $storyData['text'] ?>
                </div>

                <div class="mt-4">
                    <a href="/stories" class="btn custom-readmore mt-2">&larr; Назад към статиите</a>
                </div>

            </div>
        </div>
        <?php include(__DIR__ . '/incl-warning.php'); ?>
    </div>

</main>

<?php require_once __DIR__ . '/footer.php'; ?>
