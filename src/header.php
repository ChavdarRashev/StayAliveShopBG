<?php
// ── Mega-menu: load all menu categories from DB ───────────────────────────
$_hItem = new Item($DBconnector);

// Category IDs in display order; id=1 (Knives) must remain first
$_menuCatIds = [1, 25, 24, 26, 80, 116, 27, 28, 29, 32, 35, 94, 40, 41, 45, 46, 47, 53, 61, 68, 69, 70, 77, 78];
$_menuCats   = [];

foreach ($_menuCatIds as $_mcId) {
    $_mcData = $_hItem->getCategoryById_CC($_mcId);
    if ($_mcData === null) {
        continue;
    }
    $_menuCats[] = [
        'cat'    => $_mcData,
        'groups' => $_hItem->getFilterMenuData_CC($_mcId),
    ];
}

// Knife brands — only for the Knives category (id=1, index 0)
$_knifeBrands = $_hItem->getKnifeMenuBrands_CC();
unset($_hItem);
?>

<!doctype html>
<html class="no-js" lang="">

<head>
    <meta charset="utf-8">
    <!-- ВНИМАНИЕ долния ред е абсолютно необходим.   <meta name="viewport" content="width=device-width, initial-scale=1"> декларацията е абсолютно
    необходима, когато създаваш отзивчив (responsive) уеб сайт с Bootstrap или друг CSS фреймуърк. -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Link to Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/main.css">

    <title>StayAliveShop - online survivor shop</title>

    <meta name="description" content="StayAliveShop - online survivor shop">


    <meta property="og:title" content="<?= htmlspecialchars($og_title ?? OG_TITLE, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:type" content="<?= htmlspecialchars($og_type ?? OG_TYPE, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($og_url ?? OG_URL, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($og_img ?? OG_IMAGE, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:alt" content="<?= htmlspecialchars($og_title ?? OG_IMAGE_ALT, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($og_description ?? OG_DESCRIPTION, ENT_QUOTES, 'UTF-8') ?>">

    <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <link rel="manifest" href="/site.webmanifest" />

    <meta name="theme-color" content="#fafafa">

</head>


<body>

<svg xmlns="http://www.w3.org/2000/svg" style="display:none;">
    <symbol id="icon-arrow-down" viewBox="0 0 16 16" fill="currentColor">
        <path fill-rule="evenodd" d="M1.5 5.5l6.5 6.5 6.5-6.5-1-1L8 10 2.5 4.5l-1 1z"/>
    </symbol>

    <symbol id="icon-arrow-up" viewBox="0 0 16 16" fill="currentColor">
        <path fill-rule="evenodd" d="M1.5 10.5l6.5-6.5 6.5 6.5-1 1L8 6 2.5 11.5l-1-1z"/>
    </symbol>

    <symbol id="icon-arrow-up-up" viewBox="0 0 24 24" fill="currentColor">
        <path d="M5 14l7-7 7 7-1.5 1.5L12 9l-5.5 6.5L5 14z"/>
        <path d="M5 20l7-7 7 7-1.5 1.5L12 15l-5.5 6.5L5 20z"/>
    </symbol>
</svg>

<header>

    <div class="row0">
        <div class="container-fluid">
            <div class="row py-2">

                <div class="d-flex align-items-center header-bar1 flex-wrap">

                    <div class="header-item"><a href="/<?= SITE_LANG === 'en' ? 'about-us' : 'za-nas' ?>">ЗА НАС</a></div>
                    <div class="header-item"><a href="/<?= SITE_LANG === 'en' ? 'how-to-buy' : 'kak-da-kupya' ?>">ДОСТАВЯМЕ В ЧУЖБИНА</a></div>
                    <div class="header-item"><a href="/<?= SITE_LANG === 'en' ? 'contacts' : 'kontakti' ?>">КОНТАКТИ</a></div>
                    <div class="header-item">
                        <svg xmlns="http://www.w3.org/2000/svg" height="1em" viewBox="0 0 122.88 122.27" fill="currentColor" style="vertical-align:middle;"> <path d="M33.84,50.25c4.13,7.45,8.89,14.6,15.07,21.12c6.2,6.56,13.91,12.53,23.89,17.63c0.74,0.36,1.44,0.36,2.07,0.11 c0.95-0.36,1.92-1.15,2.87-2.1c0.74-0.74,1.66-1.92,2.62-3.21c3.84-5.05,8.59-11.32,15.3-8.18c0.15,0.07,0.26,0.15,0.41,0.21 l22.38,12.87c0.07,0.04,0.15,0.11,0.21,0.15c2.95,2.03,4.17,5.16,4.2,8.71c0,3.61-1.33,7.67-3.28,11.1 c-2.58,4.53-6.38,7.53-10.76,9.51c-4.17,1.92-8.81,2.95-13.27,3.61c-7,1.03-13.56,0.37-20.27-1.69 c-6.56-2.03-13.17-5.38-20.39-9.84l-0.53-0.34c-3.31-2.07-6.89-4.28-10.4-6.89C31.12,93.32,18.03,79.31,9.5,63.89 C2.35,50.95-1.55,36.98,0.58,23.67c1.18-7.3,4.31-13.94,9.77-18.32c4.76-3.84,11.17-5.94,19.47-5.2c0.95,0.07,1.8,0.62,2.25,1.44 l14.35,24.26c2.1,2.72,2.36,5.42,1.21,8.12c-0.95,2.21-2.87,4.25-5.49,6.15c-0.77,0.66-1.69,1.33-2.66,2.03 c-3.21,2.33-6.86,5.02-5.61,8.18L33.84,50.25z"/></svg>
                        <a href="tel:+359878205033">+359 878 205 033</a>
                    </div>

                    <div class="header-item ms-auto">
                        <svg xmlns="http://www.w3.org/2000/svg" height="1em" viewBox="0 0 180 120" style="vertical-align:middle; border: 1px solid #ccc; margin: 0 8px 0 0px; font-size: 15px"><rect width="180" height="40" y="0" fill="white"/><rect width="180" height="40" y="40" fill="#00966E"/><rect width="180" height="40" y="80" fill="#D62612"/></svg>
                        <a href="https://stayaliveshop.bg">StayAliveShop.BG</a>
                    </div>

                </div>
            </div>
        </div>
    </div>



    <div class="row1">
        <div class="container-fluid">
            <div class="row py-2 d-flex align-items-center">

                <div class="col col-md-auto d-block d-md-flex justify-content-md-start text-center text-md-start" id="logo">
                    <a href="/index.php">
                    <svg version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 550.29 158.64" style="enable-background:new 0 0 550.29 158.64;  width: 280px; height: auto;" xml:space="preserve"> <style type="text/css"> .st0{fill:#FECB36;} .st1{fill:#E5E0D1;} .st2{opacity:0.98;} .st3{fill:#C6C6C6;stroke:#636268;stroke-width:0.1;stroke-miterlimit:10;} </style> <path class="st0" d="M435.49,24.45c0.84-0.84,2.19-0.84,3.03-0.02l57.54,56.09l14.08-0.32l-68.75-66.33 c-2.44-2.35-6.31-2.32-8.71,0.08l-27.22,27.22l-16.83-16.83c-2.43-2.43-6.36-2.43-8.79,0l-46.39,46.39c-0.45,0.45-1.06,0.7-1.7,0.7 h-21.09c-1.44,0-2.16-1.74-1.14-2.76l22.91-22.91c0.84-0.84,2.21-0.84,3.05,0l9.62,9.62l6.66-6.66l-13.41-13.41 c-2.43-2.43-6.36-2.43-8.79,0l-36.54,36.54c-3.32,3.32-0.97,8.98,3.72,8.98h38.17c1.12,0,2.19-0.44,2.98-1.23l44.83-44.83 c0.84-0.84,2.21-0.84,3.05,0l13.04,13.04l-24.04,24.04c-3.32,3.32-0.97,8.98,3.72,8.98h113.63l-9.56-9.42h-90.14 c-1.44,0-2.16-1.74-1.14-2.76L435.49,24.45z"/> <g> <path class="st1" d="M38.58,131.35c-4.3,0-8.51-0.77-12.65-2.3c-4.14-1.53-7.28-3.37-9.42-5.52c-0.48-0.43-0.51-0.86-0.08-1.29 l7.25-8.54c0.37-0.43,0.75-0.46,1.13-0.08c4.13,3.65,8.78,5.48,13.94,5.48c2.47,0,4.38-0.47,5.72-1.41 c1.34-0.94,2.01-2.19,2.01-3.75c0-1.24-0.51-2.23-1.53-2.98c-1.02-0.75-2.82-1.29-5.4-1.61l-2.9-0.4 c-12.19-1.72-18.29-7.46-18.29-17.24c0-5.16,1.85-9.29,5.56-12.41c3.71-3.11,8.65-4.67,14.82-4.67c7.73,0,14.26,2.01,19.57,6.04 c0.43,0.32,0.48,0.72,0.16,1.21l-6.04,8.78c-0.32,0.43-0.7,0.51-1.13,0.24c-4.08-2.74-8.19-4.11-12.32-4.11 c-1.93,0-3.42,0.42-4.47,1.25c-1.05,0.83-1.57,1.95-1.57,3.34c0,1.24,0.54,2.23,1.61,2.98c1.07,0.75,2.87,1.29,5.4,1.61l2.9,0.4 c6.07,0.86,10.6,2.7,13.61,5.52c3.01,2.82,4.51,6.78,4.51,11.88c0,5.26-1.95,9.51-5.84,12.73 C51.24,129.74,45.72,131.35,38.58,131.35z"/> <path class="st1" d="M87.23,130.87h-4.51c-5.16,0-8.82-1.14-11-3.42c-2.18-2.28-3.26-6.08-3.26-11.4v-14.74 c0-0.32-0.16-0.48-0.48-0.48h-2.26c-0.54,0-0.81-0.27-0.81-0.81v-8.05c0-0.54,0.27-0.81,0.81-0.81h2.26c0.32,0,0.48-0.16,0.48-0.48 V80.44c0-0.54,0.27-0.81,0.81-0.81h11.76c0.54,0,0.81,0.27,0.81,0.81v10.23c0,0.32,0.16,0.48,0.48,0.48h4.91 c0.54,0,0.81,0.27,0.81,0.81v8.05c0,0.54-0.27,0.81-0.81,0.81h-4.91c-0.32,0-0.48,0.16-0.48,0.48v14.18c0,1.56,0.27,2.63,0.81,3.22 c0.54,0.59,1.48,0.89,2.82,0.89h1.77c0.54,0,0.81,0.27,0.81,0.81v9.67C88.04,130.6,87.77,130.87,87.23,130.87z"/> <path class="st1" d="M128.63,130.39h-11.12c-0.54,0-0.81-0.27-0.81-0.81v-2.26h-0.08c-2.31,2.69-5.83,4.03-10.55,4.03 c-3.65,0-6.69-1.02-9.1-3.06c-2.42-2.04-3.62-5.05-3.62-9.02c0-4.24,1.5-7.45,4.51-9.63c3.01-2.18,7.06-3.26,12.16-3.26h6.2 c0.32,0,0.48-0.16,0.48-0.48v-1.05c0-1.5-0.52-2.56-1.57-3.18c-1.05-0.62-3.05-0.93-6-0.93c-3.49,0-6.31,0.75-8.46,2.26 c-0.48,0.27-0.83,0.19-1.05-0.24l-4.19-7.41c-0.22-0.54-0.13-0.97,0.24-1.29c3.76-2.58,8.83-3.87,15.22-3.87 c6.71,0,11.48,1.16,14.3,3.46c2.82,2.31,4.23,6.04,4.23,11.2v24.73C129.44,130.12,129.17,130.39,128.63,130.39z M110.59,121.69 c4.08,0,6.12-1.4,6.12-4.19v-2.42c0-0.32-0.16-0.48-0.48-0.48h-4.75c-3.65,0-5.48,1.24-5.48,3.71 C106,120.56,107.53,121.69,110.59,121.69z"/> <path class="st1" d="M144.99,144.89h-2.98c-0.54,0-0.81-0.27-0.81-0.81v-9.51c0-0.54,0.27-0.81,0.81-0.81h2.01 c2.52,0,4.13-1.1,4.83-3.3l0.89-2.5L135,91.96c-0.22-0.54-0.03-0.81,0.56-0.81h12.65c0.48,0,0.81,0.27,0.97,0.81l6.77,19.65h0.16 l6.28-19.65c0.16-0.54,0.51-0.81,1.05-0.81h12.32c0.59,0,0.78,0.27,0.56,0.81l-17,42.85c-1.5,3.87-3.3,6.51-5.4,7.93 C151.83,144.17,148.85,144.89,144.99,144.89z"/> <path class="st1" d="M174.63,129.58l18.93-53.17c0.16-0.54,0.51-0.81,1.05-0.81h13.13c0.54,0,0.89,0.27,1.05,0.81l18.53,53.17 c0.16,0.54-0.03,0.81-0.56,0.81h-13.29c-0.54,0-0.89-0.27-1.05-0.81l-2.58-8.46h-17.8l-2.58,8.46c-0.16,0.54-0.51,0.81-1.05,0.81 h-13.21C174.65,130.39,174.47,130.12,174.63,129.58z M195.65,109.36h10.63l-5.07-17.08h-0.24L195.65,109.36z"/> <path class="st1" d="M250.35,130.87h-4.91c-4.89,0-8.38-1.06-10.47-3.18c-2.09-2.12-3.14-5.65-3.14-10.59V76.42 c0-0.54,0.27-0.81,0.81-0.81h11.92c0.54,0,0.81,0.27,0.81,0.81v39.31c0,2.58,1.1,3.87,3.3,3.87h1.69c0.54,0,0.81,0.27,0.81,0.81 v9.67C251.15,130.6,250.88,130.87,250.35,130.87z"/> <path class="st1" d="M270.08,86.08h-11.92c-0.54,0-0.81-0.27-0.81-0.81v-8.86c0-0.54,0.27-0.81,0.81-0.81h11.92 c0.54,0,0.81,0.27,0.81,0.81v8.86C270.89,85.81,270.62,86.08,270.08,86.08z M270.08,130.39h-11.92c-0.54,0-0.81-0.27-0.81-0.81 V91.96c0-0.54,0.27-0.81,0.81-0.81h11.92c0.54,0,0.81,0.27,0.81,0.81v37.62C270.89,130.12,270.62,130.39,270.08,130.39z"/> <path class="st1" d="M302.14,130.39h-11.2c-0.48,0-0.81-0.27-0.97-0.81l-14.02-37.62c-0.16-0.54,0.05-0.81,0.64-0.81h12.41 c0.59,0,0.97,0.27,1.13,0.81l6.52,20.94h0.16l6.28-20.94c0.16-0.54,0.54-0.81,1.13-0.81h12.32c0.59,0,0.81,0.27,0.64,0.81 l-14.02,37.62C303.03,130.12,302.68,130.39,302.14,130.39z"/> <path class="st1" d="M338.55,131.35c-4.73,0-8.66-1.01-11.8-3.02c-3.14-2.01-5.3-4.85-6.48-8.5c-0.86-2.47-1.29-5.48-1.29-9.02 c0-3.54,0.4-6.58,1.21-9.1c1.23-3.65,3.37-6.48,6.4-8.5c3.03-2.01,6.75-3.02,11.16-3.02c4.62,0,8.44,0.98,11.48,2.94 c3.03,1.96,5.11,4.77,6.24,8.42c0.86,2.58,1.29,6.66,1.29,12.24c0,0.54-0.3,0.81-0.89,0.81h-23.28c-0.32,0-0.48,0.16-0.48,0.48 c0.11,0.75,0.21,1.29,0.32,1.61c0.91,2.85,3.44,4.27,7.57,4.27c3.28,0,6.2-1.05,8.78-3.14c0.43-0.37,0.83-0.37,1.21,0l5.72,5.88 c0.48,0.38,0.46,0.78-0.08,1.21C351.17,129.21,345.48,131.35,338.55,131.35z M332.59,106.38h10.63c0.32,0,0.48-0.16,0.48-0.48 c0-1.02-0.11-1.82-0.32-2.42c-0.75-2.36-2.58-3.55-5.48-3.55c-2.9,0-4.73,1.18-5.48,3.55c-0.22,0.86-0.32,1.67-0.32,2.42 C332.11,106.22,332.27,106.38,332.59,106.38z"/> </g> <g id="SURVIVAL_EQIPMENT" class="st2"> <g> <path class="st3" d="M392.02,101.49c0,1.36-0.74,2.47-2.22,3.32c-1.48,0.85-3.49,1.28-6.03,1.28c-1.47,0-2.75-0.1-3.84-0.3 c-1.09-0.2-2.11-0.46-3.07-0.77v-3.31h0.5c0.94,0.59,2,1.04,3.17,1.35c1.17,0.32,2.3,0.47,3.38,0.47c0.28,0,0.64-0.02,1.1-0.06 s0.82-0.1,1.11-0.19c0.35-0.11,0.64-0.25,0.86-0.42c0.23-0.17,0.34-0.41,0.34-0.74c0-0.3-0.17-0.56-0.49-0.78 c-0.33-0.22-0.81-0.39-1.45-0.51c-0.67-0.12-1.37-0.24-2.11-0.35c-0.74-0.11-1.44-0.25-2.09-0.41c-1.49-0.38-2.57-0.89-3.22-1.54 c-0.65-0.65-0.98-1.45-0.98-2.41c0-1.29,0.74-2.34,2.22-3.15c1.48-0.81,3.38-1.22,5.71-1.22c1.17,0,2.32,0.09,3.46,0.26 c1.14,0.18,2.12,0.4,2.96,0.66v3.18h-0.49c-0.71-0.45-1.59-0.82-2.62-1.12c-1.04-0.3-2.09-0.45-3.17-0.45 c-0.38,0-0.76,0.02-1.14,0.06c-0.38,0.04-0.74,0.12-1.09,0.23c-0.31,0.09-0.58,0.23-0.8,0.42c-0.22,0.19-0.33,0.4-0.33,0.64 c0,0.37,0.18,0.64,0.54,0.84c0.36,0.19,1.03,0.37,2.02,0.53c0.65,0.11,1.28,0.21,1.88,0.31c0.6,0.1,1.24,0.24,1.93,0.41 c1.36,0.35,2.36,0.82,3.01,1.41C391.7,99.77,392.02,100.54,392.02,101.49z"/> <path class="st3" d="M413.12,100.83c0,1.71-0.67,3.02-2,3.92c-1.33,0.91-3.3,1.36-5.89,1.36c-2.59,0-4.56-0.45-5.89-1.36 s-1.99-2.21-1.99-3.92v-8.82h4.6v8.62c0,0.96,0.26,1.67,0.77,2.14c0.52,0.47,1.35,0.71,2.51,0.71c1.14,0,1.98-0.23,2.51-0.68 c0.53-0.45,0.79-1.17,0.79-2.17v-8.62h4.59V100.83z"/> <path class="st3" d="M436.9,105.83h-5.58l-4.82-5.07h-2.12v5.07h-4.55V92.02h7.67c1.05,0,1.95,0.05,2.7,0.14s1.46,0.29,2.12,0.6 c0.67,0.31,1.2,0.71,1.59,1.2c0.39,0.49,0.59,1.11,0.59,1.85c0,1.02-0.3,1.85-0.91,2.5c-0.61,0.64-1.47,1.18-2.6,1.6L436.9,105.83 z M429.77,96.25c0-0.35-0.09-0.64-0.27-0.89c-0.18-0.25-0.5-0.44-0.94-0.58c-0.31-0.1-0.67-0.16-1.08-0.18 c-0.41-0.02-0.89-0.03-1.44-0.03h-1.65v3.72h1.4c0.73,0,1.34-0.03,1.83-0.08s0.9-0.18,1.24-0.38c0.32-0.19,0.55-0.4,0.7-0.64 C429.7,96.95,429.77,96.64,429.77,96.25z"/> <path class="st3" d="M457.41,92.02l-6.46,13.81h-5.12l-6.46-13.81h4.8l4.28,9.7l4.28-9.7H457.41z"/> <path class="st3" d="M471.98,105.83H461.6v-2.45h2.91v-8.92h-2.91v-2.45h10.38v2.45h-2.9v8.92h2.9V105.83z"/> <path class="st3" d="M494.21,92.02l-6.46,13.81h-5.12l-6.46-13.81h4.8l4.28,9.7l4.28-9.7H494.21z"/> <path class="st3" d="M515.58,105.83h-4.72l-1.23-2.79h-6.56l-1.23,2.79h-4.61l6.55-13.81h5.26L515.58,105.83z M508.53,100.51 l-2.18-4.95l-2.18,4.95H508.53z"/> <path class="st3" d="M533.35,105.83h-12.79V92.02h4.57v11.14h8.21V105.83z"/> <path class="st3" d="M390.65,129.7h-12.82v-13.81h12.82v2.67h-8.27v2.38h7.68v2.67h-7.68v3.41h8.27V129.7z"/> <path class="st3" d="M408.59,129.53c0.03,0.62,0.25,1.06,0.64,1.32c0.4,0.27,1.08,0.4,2.04,0.4c0.33,0,0.71-0.04,1.15-0.13 c0.44-0.09,0.75-0.16,0.93-0.23h0.45v2.44c-0.44,0.08-0.93,0.15-1.45,0.21c-0.52,0.06-1.32,0.09-2.39,0.09 c-0.94,0-1.77-0.09-2.47-0.27c-0.7-0.18-1.29-0.44-1.76-0.77c-0.46-0.33-0.81-0.71-1.04-1.16c-0.23-0.45-0.37-0.94-0.41-1.48 c-2.65-0.12-4.72-0.81-6.2-2.07c-1.48-1.26-2.22-2.96-2.22-5.08c0-2.22,0.81-3.98,2.43-5.26c1.62-1.29,3.85-1.93,6.7-1.93 c2.84,0,5.08,0.64,6.7,1.93c1.63,1.29,2.44,3.04,2.44,5.26c0,1.64-0.48,3.05-1.43,4.24C411.78,128.23,410.4,129.06,408.59,129.53z M408.1,126.29c0.44-0.42,0.77-0.92,0.99-1.49c0.21-0.57,0.32-1.24,0.32-2.02c0-0.83-0.12-1.53-0.37-2.12 c-0.25-0.58-0.57-1.05-0.96-1.41c-0.41-0.37-0.87-0.64-1.4-0.81c-0.53-0.17-1.08-0.25-1.65-0.25c-0.58,0-1.12,0.08-1.64,0.24 c-0.51,0.16-0.98,0.43-1.41,0.8c-0.4,0.35-0.72,0.82-0.97,1.43c-0.25,0.61-0.38,1.32-0.38,2.12c0,0.82,0.12,1.52,0.36,2.1 c0.24,0.58,0.56,1.05,0.96,1.41c0.4,0.37,0.86,0.63,1.39,0.81c0.53,0.17,1.09,0.26,1.68,0.26c0.59,0,1.15-0.09,1.68-0.26 C407.24,126.94,407.71,126.66,408.1,126.29z"/> <path class="st3" d="M429.67,129.7h-10.38v-2.45h2.91v-8.92h-2.91v-2.45h10.38v2.45h-2.9v8.92h2.9V129.7z"/> <path class="st3" d="M450.47,120.24c0,0.62-0.14,1.22-0.42,1.81c-0.28,0.59-0.67,1.09-1.19,1.49c-0.71,0.54-1.49,0.96-2.36,1.23 s-1.95,0.42-3.24,0.42h-2.85v4.5h-4.57v-13.81h7.52c1.13,0,2.08,0.08,2.85,0.23c0.77,0.15,1.46,0.38,2.05,0.68 c0.71,0.37,1.26,0.83,1.64,1.4C450.28,118.76,450.47,119.45,450.47,120.24z M445.74,120.32c0-0.39-0.14-0.72-0.41-1 s-0.58-0.48-0.94-0.59c-0.48-0.15-0.94-0.23-1.39-0.25c-0.45-0.02-1.06-0.02-1.81-0.02h-0.79v4.13h1.31 c0.78,0,1.42-0.04,1.92-0.11c0.5-0.07,0.93-0.22,1.27-0.44c0.29-0.2,0.51-0.43,0.64-0.71 C445.68,121.05,445.74,120.72,445.74,120.32z"/> <path class="st3" d="M474.73,129.7h-4.55v-9.25l-3.29,6h-3.15l-3.29-6v9.25h-4.31v-13.81h5.31l3.99,6.93l3.98-6.93h5.31V129.7z"/> <path class="st3" d="M494.51,129.7h-12.82v-13.81h12.82v2.67h-8.27v2.38h7.68v2.67h-7.68v3.41h8.27V129.7z"/> <path class="st3" d="M516.9,129.7h-4.4l-7.52-9.48v9.48h-4.19v-13.81h5.46l6.46,7.91v-7.91h4.19V129.7z"/> <path class="st3" d="M537.73,118.55h-5.54v11.14h-4.57v-11.14h-5.54v-2.67h15.64V118.55z"/> </g> </g></svg>
                    </a>
                </div>

                <div class="col flex-grow-1 px-5 dx-5" id="search">
                    <div class="search-wrapper">
                    <div class="search-container">
                        <input type="text"
                               class="search-input"
                               id="site-search-input"
                               placeholder="Търсене"
                               autocomplete="off">
                        <div id="site-search-dropdown" class="search-dropdown"></div>

                        <!-- Another variant of search icon
                        <button class="search-button">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" class="bi bi-search" viewBox="0 0 16 16"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg>
                        </button>
                        -->

                        <button class="search-button">
                            <svg version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" height="1.4em" viewBox="0 0 56.4 54" style="enable-background:new 0 0 56.4 54;" xml:space="preserve"><style type="text/css">.search0{fill:none;}.search1{fill:none;stroke:currentColor;stroke-width:4;}.search2{fill:none;stroke:currentColor;stroke-width:4;stroke-linecap:round;}</style><rect id="backgroundrect" x="3.4" y="2.8" class="search0" width="49.4" height="47.5"/><g><circle id="svg_1" class="search1" cx="21.7" cy="21.5" r="16"/><path id="svg_2" class="search1" d="M16,27.5c-3.5-2.8-4-7.8-1.3-11.2c1.1-1.4,2.6-2.3,4.3-2.8"/><line id="svg_3" class="search2" x1="35.2" y1="38.3" x2="44.4" y2="47.6"/><line id="svg_4" class="search2" x1="39.8" y1="33.7" x2="49.4" y2="43.1"/><path id="svg_5" class="search1" d="M44.5,47.7c1.4,1.3,3.5,1.3,4.7,0c1.2-1.3,1.4-3.4,0-4.6"/></g></svg>
                        </button>
                    </div>
                    </div><!-- /.search-wrapper -->
                </div>

                <div class="col-12 col-xl-auto d-flex justify-content-center justify-content-xl-end align-items-center">

                    <div>
                        <svg id="svg" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"  height="1.6rem" viewBox="0, 0, 400,400"><g id="svgg"><path id="path0" d="M191.406 29.149 C 144.520 34.726,111.122 70.167,109.872 115.671 C 107.608 198.048,206.317 240.171,264.453 181.639 C 310.591 135.187,292.685 56.921,230.717 34.180 C 219.771 30.163,202.000 27.889,191.406 29.149 M206.055 49.776 C 239.949 51.423,269.531 83.402,269.531 118.395 C 269.531 170.266,214.917 203.837,168.529 180.480 C 131.528 161.851,118.933 114.835,141.780 80.635 C 154.672 61.336,179.491 48.141,200.391 49.475 C 201.357 49.536,203.906 49.672,206.055 49.776 M134.961 199.476 C 94.698 202.718,58.708 237.907,51.088 281.483 C 49.849 288.571,49.706 332.096,50.906 337.208 C 56.117 359.422,95.920 371.422,172.512 373.869 C 266.162 376.862,331.908 366.160,345.503 345.710 C 349.898 339.099,350.098 337.407,349.889 308.500 C 349.706 283.061,349.669 282.572,347.251 272.935 C 338.028 236.180,308.654 207.902,271.875 200.372 C 260.708 198.086,255.301 199.316,247.656 205.879 C 222.053 227.861,174.838 227.018,150.128 204.139 C 146.965 201.211,145.065 200.230,141.404 199.636 C 138.930 199.235,138.185 199.216,134.961 199.476 M273.047 221.744 C 306.274 232.010,326.685 257.509,329.723 292.547 C 330.446 300.891,330.019 330.176,329.144 332.227 C 325.416 340.962,293.590 349.190,252.148 352.131 C 226.216 353.972,174.694 354.070,149.219 352.326 C 108.766 349.557,75.151 341.016,71.158 332.492 L 70.118 330.273 70.118 311.523 C 70.117 298.003,70.263 291.738,70.638 289.063 C 75.569 253.959,97.609 228.921,130.664 220.874 C 136.431 219.470,137.018 219.538,139.723 221.917 C 170.039 248.579,223.694 249.504,257.452 223.949 C 264.333 218.740,263.641 218.838,273.047 221.744 " stroke="none" fill="#fecb36" fill-rule="evenodd"></path></g></svg>
                    </div>

                    <div class="ms-2 login-text text-nowrap">
                        <a href="login">вход</a> / <a href="register">регистрация</a>
                    </div>

                    <!--
                    <svg class="mx-5 align-middle" version="1.1" xmlns="http://www.w3.org/2000/svg" height="1.5rem" x="0px" y="0px" viewBox="0 0 800 800" style="enable-background:new 0 0 800 800;" xml:space="preserve"><g><g><path fill="#ffffff" fill-rule="evenodd" d="M722,160.91c-18.36,94.09-36.73,188.18-55.09,282.27c-133.64-1.27-267.27-2.55-400.91-3.82c-24-92-48-184-72-276c-7.09-30-14.18-60-21.27-90C115.15,72.49,57.58,71.61,0,70.74v60.25h107.1L205,514.31h0v0h528.77L800,160.65C774,160.74,748,160.82,722,160.91z"/><path fill="#ffffff" fill-rule="evenodd" d="M287.48,768.26c-53.13,0-96.35-43.23-96.35-96.36s43.22-96.35,96.35-96.35H650.5c53.13,0,96.36,43.22,96.36,96.35s-43.22,96.36-96.36,96.36s-96.35-43.23-96.35-96.36c0-12.76,2.5-24.94,7.02-36.1H376.81c4.53,11.16,7.02,23.34,7.02,36.1C383.83,725.04,340.61,768.26,287.48,768.26z M614.4,671.91c0,19.91,16.19,36.1,36.1,36.1s36.1-16.19,36.1-36.1c0-19.91-16.19-36.1-36.1-36.1C630.6,635.81,614.4,652,614.4,671.91z M251.38,671.91c0,19.91,16.19,36.1,36.1,36.1s36.1-16.19,36.1-36.1c0-19.91-16.19-36.1-36.1-36.1S251.38,652,251.38,671.91z"/></g></g></svg>
                    -->
                    <div class="truck-icon">
                        <svg class="ms-5 me-2 align-middle" id="svg" version="1.1"  height="2.4rem" viewBox="0, 0, 400,400" xmlns="http://www.w3.org/2000/svg"><g id="svgg" transform="translate(400,0) scale(-1,1)"><path id="path0" d="M177.282 101.979 C 165.403 102.412,162.890 103.146,158.604 107.432 C 153.182 112.854,152.957 114.075,152.942 138.184 L 152.930 157.813 95.089 157.813 C 30.100 157.812,34.970 157.587,31.817 160.741 C 28.725 163.833,28.877 161.515,28.996 203.542 C 29.114 245.087,28.914 242.123,31.780 244.950 C 34.367 247.501,34.032 247.450,48.856 247.577 L 62.361 247.693 62.805 251.484 C 66.723 284.877,105.484 303.993,135.378 287.276 C 148.979 279.669,159.101 264.797,160.395 250.519 L 160.655 247.656 200.003 247.656 L 239.351 247.656 239.799 251.150 C 243.677 281.392,275.320 300.935,304.567 291.153 C 322.654 285.103,336.512 268.368,338.119 250.636 L 338.386 247.695 351.322 247.578 C 365.935 247.446,365.908 247.451,368.853 244.191 C 371.160 241.638,371.128 242.142,371.008 210.266 L 370.898 181.055 369.430 177.980 C 363.357 165.260,342.563 158.544,307.324 157.923 L 294.922 157.704 273.340 135.667 C 238.807 100.406,241.037 101.519,205.078 101.626 C 194.229 101.658,181.720 101.817,177.282 101.979 M228.906 120.459 C 234.518 122.313,234.064 121.911,262.109 149.830 L 288.477 176.079 303.906 176.321 C 330.451 176.738,342.371 178.633,351.465 183.882 L 353.125 184.840 353.125 206.873 L 353.125 228.906 344.788 228.906 L 336.452 228.906 335.961 227.246 C 334.269 221.519,329.416 213.801,324.219 208.570 C 298.742 182.934,254.507 192.697,241.759 226.770 L 240.959 228.906 200.000 228.906 L 159.041 228.906 158.240 226.767 C 147.928 199.205,117.141 186.501,90.246 198.709 C 78.877 203.870,67.694 216.232,64.431 227.246 L 63.939 228.906 55.798 228.906 L 47.656 228.906 47.656 202.637 L 47.656 176.367 109.277 176.367 L 170.898 176.367 170.973 150.195 C 171.014 135.801,171.058 123.112,171.071 121.999 C 171.100 119.395,168.286 119.620,200.000 119.690 C 224.716 119.744,226.922 119.803,228.906 120.459 M118.980 213.290 C 142.524 219.311,150.436 248.662,133.204 266.050 C 118.041 281.351,92.048 276.645,83.045 256.969 C 72.111 233.076,93.708 206.827,118.980 213.290 M297.070 213.452 C 333.219 223.246,324.547 277.523,287.192 275.274 C 250.114 273.042,247.383 219.810,283.984 212.746 C 286.004 212.356,294.771 212.829,297.070 213.452 " stroke="none" fill="#fecb36" fill-rule="evenodd" /></g></svg>
                    </div>
                    <div class="items-amount me-3 text-nowrap">
                        артикули | сума
                    </div>
                </div>


            </div>

        </div>
        <!-- End of  <div class="container-xl">-->
    </div>


    <div class="row2 px-4 pt-1 tab-wrapper">

        <div class="d-flex align-items-center gap-2 menu-all" data-bs-toggle="offcanvas" data-bs-target="#offcanvasExample" aria-controls="offcanvasExample">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                <rect y="4" width="24" height="3" rx="1.5"/>
                <rect y="11" width="24" height="3" rx="1.5"/>
                <rect y="18" width="24" height="3" rx="1.5"/>
            </svg>

            <span class="fw-bold">Всички</span>
        </div>

        <div class="px-1 fw-bold">

            <ul class="tab-row" id="tab-buttons">
                <?php $_showN = 1; foreach ($_menuCats as $_mc): ?>
                <li class="tab-item show-<?= $_showN ?>">
                    <button class="tab-btn" data-target="#tab-cat-<?= (int)$_mc['cat']['id'] ?>">
                        <?= htmlspecialchars($_mc['cat']['name'], ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </li>
                <?php $_showN++; endforeach; ?>
            </ul>


        </div>
        <!-- Floating Tab Content -->
        <div class="tab-content-box" id="tab-content">
            <?php foreach ($_menuCats as $_mcIdx => $_mc):
                $_catSlugE = htmlspecialchars($_mc['cat']['slug'], ENT_QUOTES, 'UTF-8');
                $_catNameE = htmlspecialchars($_mc['cat']['name'], ENT_QUOTES, 'UTF-8');
                $_catIdE   = (int)$_mc['cat']['id'];
            ?>
            <div class="tab-pane" id="tab-cat-<?= $_catIdE ?>">
                <div class="columns-8">
                    <?php
                    $_firstCol = true;
                    foreach ($_mc['groups'] as $_grp):
                        $_groupSlug = htmlspecialchars($_grp['slug'], ENT_QUOTES, 'UTF-8');
                        $_groupName = htmlspecialchars($_grp['name'], ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="col-column">
                        <?php if ($_firstCol): ?>
                            <div class="hmenu-title">
                                <a href="/<?= $_catSlugE ?>">Всички <?= $_catNameE ?></a>
                            </div>
                            <?php $_firstCol = false; ?>
                        <?php endif; ?>

                        <?php if (!empty($_grp['values'])): ?>
                        <div class="hmenu-title"><?= $_groupName ?></div>
                        <ul>
                            <?php foreach ($_grp['values'] as $_val):
                                $_valSlug = htmlspecialchars($_val['slug'], ENT_QUOTES, 'UTF-8');
                                $_valName = htmlspecialchars($_val['name'], ENT_QUOTES, 'UTF-8');
                                $_href = $_grp['code'] === 'brand'
                                    ? '/' . $_catSlugE . '/brand/' . $_valSlug
                                    : '/' . $_catSlugE . '/' . $_groupSlug . '/' . $_valSlug;
                            ?>
                                <li><a href="<?= $_href ?>"><?= $_valName ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php else: ?>
                        <div class="hmenu-title">
                            <a href="/<?= $_catSlugE ?>/"><?= $_groupName ?></a>
                        </div>
                        <?php endif; ?>

                        <?php if ($_grp['code'] === 'type'): ?>
                        <div class="hmenu-item-box">
                            <a href="/knives/Cold-Steel-Voyager-XL-Vaquero-Plain-29AXV">
                                <img src="/pictures/pic_trans_hmenu.png" alt="Cold Steel Voyager XL Vaquero Plain 29AXV" class="img-fluid w-100">
                                <div class="hmenu-s-name flex-grow-1">
                                    <p>Cold Steel Voyager XL Vaquero Plain 29AXV <span class="badge bg-success">Ново</span></p>
                                </div>
                            </a>
                        </div>
                        <?php endif; ?>

                        <?php if ($_grp['code'] === 'accessories'): ?>
                        <div class="hmenu-item-box">
                            <a href="/knives/sharpeners">
                                <img src="/pictures/pic_trans_hmenu1.png" alt="Sharpener Lansky Tri-Stone Benchstone" class="img-fluid w-100">
                                <div class="hmenu-s-name flex-grow-1">
                                    <p>Sharpener Lansky Tri-Stone Benchstone <span class="badge bg-primary">Хит</span></p>
                                </div>
                            </a>
                        </div>
                        <?php endif; ?>

                    </div>
                    <?php endforeach; ?>

                    <?php if ($_mcIdx === 0 && !empty($_knifeBrands)): ?>
                    <div class="col-column">
                        <div class="hmenu-title">Марки</div>
                        <ul>
                            <?php foreach ($_knifeBrands as $_kb):
                                $_kbSlug = htmlspecialchars($_kb['slug'], ENT_QUOTES, 'UTF-8');
                                $_kbName = htmlspecialchars($_kb['name'], ENT_QUOTES, 'UTF-8');
                            ?>
                                <li><a href="/<?= $_catSlugE ?>/brand/<?= $_kbSlug ?>"><?= $_kbName ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>


    <!-- Вертикално меню -->
    <div class="offcanvas offcanvas-start offcanvas-body-backgr" tabindex="-1" id="offcanvasExample" aria-labelledby="offcanvasExampleLabel">
        <div class="offcanvas-header">
            <svg xmlns="http://www.w3.org/2000/svg" width="120" height="49" viewBox="275 0 250 102" preserveAspectRatio="xMidYMid meet">
                <path fill="#FECB36" d="M435.49,24.45c0.84-0.84,2.19-0.84,3.03-0.02l57.54,56.09l14.08-0.32l-68.75-66.33
                      c-2.44-2.35-6.31-2.32-8.71,0.08l-27.22,27.22l-16.83-16.83c-2.43-2.43-6.36-2.43-8.79,0l-46.39,46.39
                      c-0.45,0.45-1.06,0.7-1.7,0.7h-21.09c-1.44,0-2.16-1.74-1.14-2.76l22.91-22.91c0.84-0.84,2.21-0.84,3.05,0l9.62,9.62l6.66-6.66
                      l-13.41-13.41c-2.43-2.43-6.36-2.43-8.79,0l-36.54,36.54c-3.32,3.32-0.97,8.98,3.72,8.98h38.17c1.12,0,2.19-0.44,2.98-1.23
                      l44.83-44.83c0.84-0.84,2.21-0.84,3.05,0l13.04,13.04l-24.04,24.04c-3.32,3.32-0.97,8.98,3.72,8.98h113.63l-9.56-9.42h-90.14
                      c-1.44,0-2.16-1.74-1.14-2.76L435.49,24.45z"/>
            </svg>



            <h5 class="offcanvas-title" id="offcanvasExampleLabel">Каталог StayAliveShop</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">

            <nav class="menu">
                <ul>
                    <?php foreach ($_menuCats as $_mcIdx => $_mc):
                        $_catSlugV = htmlspecialchars($_mc['cat']['slug'], ENT_QUOTES, 'UTF-8');
                        $_catNameV = htmlspecialchars(strtoupper($_mc['cat']['name']), ENT_QUOTES, 'UTF-8');
                    ?>
                    <li class="vmenu-head-title-link">
                        <div class="menu-title">
                            <a href="/<?= $_catSlugV ?>"><?= $_catNameV ?></a>
                        </div>
                        <?php if (!empty($_mc['groups'])): ?>
                        <ul>
                            <?php foreach ($_mc['groups'] as $_grp):
                                $_groupSlugV = htmlspecialchars($_grp['slug'], ENT_QUOTES, 'UTF-8');
                                $_groupNameV = htmlspecialchars($_grp['name'], ENT_QUOTES, 'UTF-8');
                            ?>
                            <li>
                                <?php if (!empty($_grp['values'])): ?>
                                <div class="d-flex justify-content-between align-items-center vsecond-level">
                                    <?= $_groupNameV ?>
                                    <svg width="16" height="16"><use xlink:href="#icon-arrow-down"></use></svg>
                                </div>
                                <ul class="vthird-level">
                                    <?php foreach ($_grp['values'] as $_val):
                                        $_valSlugV = htmlspecialchars($_val['slug'], ENT_QUOTES, 'UTF-8');
                                        $_valNameV = htmlspecialchars($_val['name'], ENT_QUOTES, 'UTF-8');
                                        $_hrefV = $_grp['code'] === 'brand'
                                            ? '/' . $_catSlugV . '/brand/' . $_valSlugV
                                            : '/' . $_catSlugV . '/' . $_groupSlugV . '/' . $_valSlugV;
                                    ?>
                                        <li><a href="<?= $_hrefV ?>"><?= $_valNameV ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php else: ?>
                                <div class="vsecond-level">
                                    <a href="/<?= $_catSlugV ?>/"><?= $_groupNameV ?></a>
                                </div>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>

                            <?php if ($_mcIdx === 0 && !empty($_knifeBrands)): ?>
                            <li>
                                <div class="d-flex justify-content-between align-items-center vsecond-level">
                                    Марки
                                    <svg width="16" height="16"><use xlink:href="#icon-arrow-down"></use></svg>
                                </div>
                                <ul class="vthird-level">
                                    <?php foreach ($_knifeBrands as $_kb):
                                        $_kbSlugV = htmlspecialchars($_kb['slug'], ENT_QUOTES, 'UTF-8');
                                        $_kbNameV = htmlspecialchars($_kb['name'], ENT_QUOTES, 'UTF-8');
                                    ?>
                                        <li><a href="/<?= $_catSlugV ?>/brand/<?= $_kbSlugV ?>"><?= $_kbNameV ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                            <?php endif; ?>

                        </ul>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <button id="scrollToTopBtn" class="scroll-top-btn" type="button">
                <svg width="25" height="25" class="svg-align">
                    <use xlink:href="#icon-arrow-up-up"></use>
                </svg>
            </button>

        </div>
    </div>

</header>

<script>
(function () {
    'use strict';

    const input    = document.getElementById('site-search-input');
    const dropdown = document.getElementById('site-search-dropdown');

    if (!input || !dropdown) return;

    let debounceTimer = null;
    let lastQuery     = '';

    // ── Render results into dropdown ─────────────────────────────────────────
    function renderResults(items) {
        dropdown.innerHTML = '';

        if (!items.length) {
            dropdown.innerHTML = '<div class="search-dropdown-empty">Няма намерени резултати</div>';
            dropdown.classList.add('is-open');
            return;
        }

        items.forEach(function (r) {
            const a = document.createElement('a');
            a.href  = r.url;
            a.className = 'search-dropdown-item';

            // Left: image or icon
            let leftHtml = '';
            if (r.type === 'item' && r.img) {
                leftHtml = '<img class="search-dropdown-item__img" src="' +
                    escHtml(r.img) + '" alt="" loading="lazy">';
            } else {
                const icon = r.type === 'story' ? '📖' : '📄';
                leftHtml = '<div class="search-dropdown-item__icon">' + icon + '</div>';
            }

            // Right: name + optional badge
            let badgeHtml = '';
            if (r.type === 'story') {
                badgeHtml = '<span class="search-dropdown-item__badge search-dropdown-item__badge--story">статия</span>';
            } else if (r.type === 'page') {
                badgeHtml = '<span class="search-dropdown-item__badge search-dropdown-item__badge--page">страница</span>';
            }

            const scoreHtml = (r.score !== undefined && r.score !== null)
                ? ' <small style="color:#999;font-size:11px;">[' + parseFloat(r.score).toFixed(4) + ']</small>'
                : '';  /* TODO: remove score display after troubleshooting */
            a.innerHTML = leftHtml +
                '<div class="search-dropdown-item__body">' +
                    '<span class="search-dropdown-item__name">' + escHtml(r.name) + '</span>' +
                    scoreHtml +
                    badgeHtml +
                '</div>';

            dropdown.appendChild(a);
        });

        dropdown.classList.add('is-open');
    }

    // ── Hide dropdown ────────────────────────────────────────────────────────
    function hideDropdown() {
        dropdown.classList.remove('is-open');
        dropdown.innerHTML = '';
    }

    // ── Escape HTML ──────────────────────────────────────────────────────────
    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ── Fetch results from AJAX endpoint ─────────────────────────────────────
    function doSearch(q) {
        fetch('/search-ajax?q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (input.value.trim() === q) {
                    renderResults(data);
                }
            })
            .catch(function () { hideDropdown(); });
    }

    // ── Input listener with 300 ms debounce ──────────────────────────────────
    input.addEventListener('input', function () {
        const q = input.value.trim();
        clearTimeout(debounceTimer);

        if (q.length < 4) {
            hideDropdown();
            lastQuery = '';
            return;
        }

        if (q === lastQuery) return;
        lastQuery = q;

        debounceTimer = setTimeout(function () { doSearch(q); }, 300);
    });

    // ── Close on Escape or click outside ─────────────────────────────────────
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') hideDropdown();
    });

    document.addEventListener('click', function (e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            hideDropdown();
        }
    });
}());
</script>
