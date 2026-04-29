<?php
require_once __DIR__ . '/settings17/incl.php';

// $pageData is injected by the index.php router (result of getObjectPageBySlug_CC).
if (empty($pageData)) {
    header('Location: /');
    exit();
}

$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

// Open Graph meta — header.php reads these variables
$og_title       = $pageData['title'];
$og_type        = 'website';
$og_url         = $currentUrl;
$og_description = $pageData['description'];

include __DIR__ . '/header.php';
?>

<div class="container-xl py-4 py-md-5">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb fs-md">
            <li class="breadcrumb-item"><a href="/">Начало</a></li>
            <li class="breadcrumb-item active" aria-current="page">
                <?= htmlspecialchars($pageData['title'], ENT_QUOTES, 'UTF-8') ?>
            </li>
        </ol>
    </nav>

    <div class="row justify-content-center">

            <h1 class="mb-4" style="font-size: var(--font_size_header);">
                <?= htmlspecialchars($pageData['title'], ENT_QUOTES, 'UTF-8') ?>
            </h1>

            <div class="page-text-content lh-base">
                <?= $pageData['text'] ?>
            </div>

    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>
