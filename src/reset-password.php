<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Customer;
use Rashev\SupportDesk\Model\RateLimit_CC;
use Rashev\SystemLog\Logger;
use ZxcvbnPhp\Zxcvbn;

Customer::setConnection($DBconnector);

if (Customer::isLoggedIn()) {
    header('Location: /');
    exit();
}

$errors = [];
$done = false;

// The token comes from the e-mail link (GET) and is carried in a hidden field on POST.
$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    // Limit guessing of tokens and repeated submissions from one address.
    if (!RateLimit_CC::hit_CC($DBconnector, 'pwreset-set:ip:' . $clientIp, 10, 3600)) {
        $errors[] = 'Твърде много заявки. Опитайте отново по-късно.';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        // The same rules as the registration form (also enforced in the browser).
        if (mb_strlen($password) < 15) {
            $errors[] = 'Паролата трябва да е поне 15 знака.';
        } elseif (mb_strlen($password) > 128) {
            $errors[] = 'Паролата може да е най-много 128 знака.';
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Паролите не съвпадат.';
        }

        if (empty($errors)) {
            $strength = (new Zxcvbn())->passwordStrength($password);

            if ($strength['score'] < 2) {
                $errors[] = 'Тази парола се познава твърде лесно. Изберете по-силна.';
            }
        }

        if (empty($errors)) {
            try {
                if (Customer::resetPassword_CC($token, $password)) {
                    $done = true;
                } else {
                    // Unknown, expired or already used link: the page below shows "Link Not Valid".
                    $token = '';
                }
            } catch (Throwable $e) {
                (new Logger(LOG_FILE_PATH, TRUSTED_PROXIES))
                    ->error('reset-password.php: could not reset the password: ' . $e->getMessage());
                $errors[] = 'Паролата не можа да бъде сменена. Опитайте отново по-късно.';
            }
        }
    }
}

$tokenValid = !$done && $token !== '' && Customer::isPasswordResetTokenValid_CC($token);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

$og_title       = 'Reset Password - StayAliveShop';
$og_type        = 'website';
$og_url         = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/reset-password';  // never expose the token in og:url
$og_img         = OG_IMAGE;
$og_description = 'Изберете нова парола за профила си в StayAliveShop.';

header('Content-Type: text/html; charset=UTF-8');
header('Referrer-Policy: no-referrer'); // keep the token out of the Referer of outgoing requests
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Нова парола</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 col-xl-5">

                <?php if ($done): ?>

                <div class="border rounded-3 p-4 p-md-5 text-center">
                    <h1 class="h3 fw-semibold mb-3">Паролата е сменена</h1>
                    <p class="text-secondary fs-md mb-4">
                        Паролата ви е сменена. Вече можете да влезете с новата парола.
                    </p>
                    <a href="/login" class="btn btn-warning rounded-pill js-open-login">Вход</a>
                </div>

                <?php elseif (!$tokenValid): ?>

                <div class="border rounded-3 p-4 p-md-5 text-center">
                    <h1 class="h3 fw-semibold mb-3">Невалиден линк</h1>
                    <p class="text-secondary fs-md mb-4">
                        Този линк за смяна на паролата е невалиден, изтекъл или вече използван.
                        Линковете са валидни 1 час. Заявете нов.
                    </p>
                    <a href="/forgot-password" class="btn btn-warning rounded-pill">Заяви нов линк</a>
                </div>

                <?php else: ?>

                <div class="border rounded-3 p-2 p-md-5">

                    <h1 class="h3 fw-semibold mb-1">Изберете нова парола</h1>
                    <p class="text-secondary fs-md mb-4">
                        Въведете нова парола за профила си.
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

                    <form id="reset-form" method="post" action="/reset-password">

                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="mb-3">
                            <label for="password" class="form-label">Нова парола</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   minlength="15" required autocomplete="new-password"
                                   aria-describedby="password-requirements">

                            <div class="mt-2" id="password-strength-meter" hidden>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar" id="password-strength-bar" role="progressbar"
                                         aria-valuemin="0" aria-valuemax="4" aria-valuenow="0" style="width: 0%"></div>
                                </div>
                                <div class="form-text" id="password-strength-text"></div>
                            </div>

                            <ul class="list-unstyled mt-2 mb-0 fs-sm" id="password-requirements">
                                <li id="password-req-length" class="text-secondary">
                                    <span class="req-icon" aria-hidden="true">&#9675;</span> Поне 15 знака
                                </li>
                                <li id="password-req-strength" class="text-secondary">
                                    <span class="req-icon" aria-hidden="true">&#9675;</span> Паролата не е слаба или много слаба
                                </li>
                            </ul>
                        </div>

                        <div class="mb-4">
                            <label for="password_confirm" class="form-label">Повторете новата парола</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                                   minlength="15" required autocomplete="new-password">
                            <div class="valid-feedback">
                                Паролите съвпадат.
                            </div>
                            <div class="invalid-feedback">
                                Паролите не съвпадат.
                            </div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning rounded-pill">Смени паролата</button>
                        </div>

                    </form>

                </div>

                <?php endif; ?>

            </div>
        </div>
    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script type="module">
    import { initPasswordStrength } from '/js/password-strength.js';

    const passwordInput = document.getElementById('password');
    if (passwordInput) {
        initPasswordStrength({
            passwordInput: passwordInput,
            confirmInput: document.getElementById('password_confirm'),
            minLength: 15,
            meterEl: document.getElementById('password-strength-meter'),
            barEl: document.getElementById('password-strength-bar'),
            textEl: document.getElementById('password-strength-text'),
            lengthReqEl: document.getElementById('password-req-length'),
            strengthReqEl: document.getElementById('password-req-strength'),
        });
    }
</script>
JS;

require_once __DIR__ . '/footer.php';
