<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/cart_helpers_CC.php';

use Rashev\CommercePHP\Model\Customer;

// The Customer model needs a PDO connection before any lookup/login call.
Customer::setConnection($DBconnector);

// A logged-in customer does not need the login form.
if (Customer::isLoggedIn()) {
    header('Location: /');
    exit();
}

$errors = [];
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!login_attempt_allowed_CC($DBconnector)) {
        http_response_code(429);
        $errors[] = 'Твърде много опити за вход. Опитайте отново след 15 минути.';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        $emailValue = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $customer = Customer::login($emailValue, $password);

        if ($customer === null) {
            $errors[] = 'Грешен имейл или парола.';
        } else {
            $name = $customer->getDisplayName();

            if ($name === '') {
                $name = $customer->getEmail();
            }

            // Same lightweight display-only cache as login_ajax.php, so
            // header.php can render the name without a DB round trip.
            $_SESSION['customer_display_name'] = $name;

            // Merge the guest cart into the customer's cart (cookie is sent before the redirect).
            cart_merge_after_login_CC($DBconnector, (int) $customer->getId());

            header('Location: /');
            exit();
        }
    }
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

$og_title       = 'Log In - StayAliveShop';
$og_type        = 'website';
$og_url         = $currentUrl;
$og_img         = OG_IMAGE;
$og_description = 'Влезте в профила си в StayAliveShop, за да следите поръчките си, да пазите любими продукти и да поръчвате по-бързо.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Вход</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 col-xl-5">

                <div class="border rounded-3 p-2 p-md-5">

                    <h1 class="h3 fw-semibold mb-1">Вход</h1>
                    <p class="text-secondary fs-md mb-4">
                        Влезте в профила си в StayAliveShop, за да следите поръчките си, да пазите любими
                        продукти и да получавате отстъпки и специални предложения. За да пазарувате,
                        не ви трябва профил — винаги можете да поръчате като гост.
                    </p>

                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form method="post" action="/login">

                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="mb-3">
                            <label for="email" class="form-label">Имейл адрес</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   maxlength="255" required autocomplete="email"
                                   value="<?= htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Парола</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   required autocomplete="current-password">
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning rounded-pill">Вход</button>
                        </div>

                    </form>

                    <div class="text-center fs-md mt-4">
                        <a href="/forgot-password">Забравена парола?</a>
                    </div>

                    <div class="text-center fs-md mt-2">
                        Нямате профил? <a href="/register">Регистрация</a>
                    </div>

                </div>

            </div>
        </div>
    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
