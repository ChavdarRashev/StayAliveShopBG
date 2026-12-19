<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Customer;

// The Customer model needs a PDO connection before any lookup/verify call.
Customer::setConnection($DBconnector);

$token = (string)($_GET['token'] ?? '');
$verified = $token !== '' && Customer::verifyEmail($token);

$og_title       = 'Verify Your E-mail - StayAliveShop';
$og_type        = 'website';
$og_url         = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
$og_img         = OG_IMAGE;
$og_description = 'Потвърдете имейл адреса си, за да активирате профила си в StayAliveShop.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Потвърждаване на имейл</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 col-xl-5">

                <div class="border rounded-3 p-4 p-md-5 text-center">

                    <?php if ($verified): ?>

                        <h1 class="h3 fw-semibold mb-3">Имейлът е потвърден</h1>
                        <p class="text-secondary fs-md mb-4">
                            Вашият имейл адрес е потвърден. Вече можете да влезете в профила си
                            в StayAliveShop.
                        </p>
                        <a href="/login" class="btn btn-warning rounded-pill js-open-login">Вход</a>

                    <?php else: ?>

                        <h1 class="h3 fw-semibold mb-3">Невалиден линк</h1>
                        <p class="text-secondary fs-md mb-4">
                            Този линк за потвърждение е невалиден или е изтекъл. Линковете са валидни
                            24 часа след създаването на профила. Регистрирайте се отново или
                            се свържете с нас, ако продължавате да виждате това съобщение.
                        </p>
                        <a href="/register" class="btn btn-warning rounded-pill">Към регистрацията</a>

                    <?php endif; ?>

                </div>

            </div>
        </div>
    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
