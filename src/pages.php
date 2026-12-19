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

// Legal information: give points 7 (payment), 10 (withdrawal) and 12 (legal guarantee) an anchor, so /pravna-informatsiya#legal-guarantee opens
// the page scrolled to it (used by the "Legal warranty" tip on the item page).
$pageText = (string)$pageData['text'];
$pageText = preg_replace(
    '/<h2>(12\.\s)/',
    '<h2 id="legal-guarantee" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;
$pageText = preg_replace(
    '/<h2>(10\.\s)/',
    '<h2 id="right-of-withdrawal" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;
$pageText = preg_replace(
    '/<h2>(7\.\s)/',
    '<h2 id="payment-methods" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;

// The "How to Buy" text holds the marker [[SHIPPING_TABLE]]: it is replaced by the delivery terms of .bg
// (settings17/shipping_config.php, not the price list in the database).
if (str_contains($pageText, '[[SHIPPING_TABLE]]')) {
    $tableHtml = '<div class="table-responsive border rounded my-3"><table class="table table-sm align-middle mb-0 fs-md">'
        . '<thead class="table-light"><tr><th>Държава</th><th>Цена на доставка</th><th>Безплатна доставка над</th></tr></thead>'
        . '<tbody><tr><td>България</td><td>€ ' . SHIPPING_PRICE_EUR . '</td><td>€ ' . FREE_SHIPPING_FROM_EUR . '</td></tr></tbody></table></div>'
        . '<p>' . htmlspecialchars(delivery_time_text_CC(), ENT_QUOTES, 'UTF-8') . '</p>';
    $pageText = str_replace('[[SHIPPING_TABLE]]', $tableHtml, $pageText);
}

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
                <?= $pageText ?>
            </div>

    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>
