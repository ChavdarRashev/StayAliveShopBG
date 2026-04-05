<?php
// http_response_code(404) is already set by the router before requiring this file.
// This file only renders the HTML — do not redirect.

$_lang = defined('SITE_LANG') ? SITE_LANG : 'en';

if ($_lang === 'bg') {
    $_t = [
        'og_title'    => '404 – Страницата не е намерена',
        'og_desc'     => 'Търсената страница не беше намерена.',
        'heading'     => 'Страницата не е намерена',
        'body'        => 'Страницата, която търсите, не съществува, преместена е или е временно недостъпна.',
        'btn_home'    => 'Начална страница',
        'btn_back'    => 'Назад',
        'footer_text' => 'Ако сте последвали връзка и сте попаднали тук, моля',
        'footer_link' => 'уведомете ни',
    ];
} else {
    $_t = [
        'og_title'    => '404 – Page Not Found',
        'og_desc'     => 'The page you are looking for could not be found.',
        'heading'     => 'Page Not Found',
        'body'        => 'The page you are looking for does not exist, has been moved, or is temporarily unavailable.',
        'btn_home'    => 'Go to Homepage',
        'btn_back'    => 'Go Back',
        'footer_text' => 'If you followed a link and ended up here, please',
        'footer_link' => 'let us know',
    ];
}

$og_title       = $_t['og_title'];
$og_type        = 'website';
$og_url         = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
                  . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
$og_description = $_t['og_desc'];

include __DIR__ . '/header.php';
?>

<div class="container-xl py-5">

    <div class="row justify-content-center text-center">
        <div class="col-md-7 col-lg-6">

            <p class="fw-bold text-secondary mb-0" style="font-size:8rem;line-height:1;">404</p>
            <h1 class="mb-3 mt-2" style="font-size:var(--font_size_header, 1.75rem);">
                <?= htmlspecialchars($_t['heading'], ENT_QUOTES, 'UTF-8') ?>
            </h1>
            <p class="text-muted mb-4">
                <?= htmlspecialchars($_t['body'], ENT_QUOTES, 'UTF-8') ?>
            </p>

            <a href="/" class="btn btn-outline-secondary btn-lg me-2">
                <?= htmlspecialchars($_t['btn_home'], ENT_QUOTES, 'UTF-8') ?>
            </a>
            <a href="javascript:history.back()" class="btn btn-outline-secondary btn-lg">
                <?= htmlspecialchars($_t['btn_back'], ENT_QUOTES, 'UTF-8') ?>
            </a>

            <hr class="my-5">

            <p class="text-muted small">
                <?= htmlspecialchars($_t['footer_text'], ENT_QUOTES, 'UTF-8') ?>
                <a href="/pages/contact/"><?= htmlspecialchars($_t['footer_link'], ENT_QUOTES, 'UTF-8') ?></a>.
            </p>

        </div>
    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>
