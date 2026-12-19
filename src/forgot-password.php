<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Customer;
use Rashev\Mail\Mailer_CC;
use Rashev\SupportDesk\Model\RateLimit_CC;
use Rashev\SystemLog\Logger;

Customer::setConnection($DBconnector);

// A logged-in customer can change the password from the profile instead.
if (Customer::isLoggedIn()) {
    header('Location: /');
    exit();
}

/**
 * Builds and sends the "reset your password" message with the raw one-time token.
 * send_CC() never throws and logs its own failures, so a mail-server problem never
 * changes the response the visitor sees.
 */
function sendPasswordResetMail_CC(string $email, string $rawToken): void
{
    // Fixed site address, never the request's Host header (see SITE_BASE_URL in incfp.php).
    $resetUrl = SITE_BASE_URL . '/reset-password?token=' . rawurlencode($rawToken);

    $htmlBody = '<p>Здравейте,</p>'
        . '<p>Получихме заявка за смяна на паролата на профила ви в StayAliveShop. '
        . 'Натиснете линка по-долу, за да изберете нова парола. Линкът е валиден 1 час.</p>'
        . '<p><a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '">Смяна на паролата</a></p>'
        . '<p>Ако не сте заявявали това, просто пренебрегнете писмото. Паролата ви няма да се промени.</p>';

    $textBody = "Hello,\n\n"
        . "Получихме заявка за смяна на паролата на профила ви в StayAliveShop.\n"
        . "Отворете линка по-долу, за да изберете нова парола. Линкът е валиден 1 час:\n"
        . $resetUrl . "\n\n"
        . "Ако не сте заявявали това, просто пренебрегнете писмото. Паролата ви няма да се промени.\n";

    (new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES)))->send_CC(
        $email,
        '',
        'Смяна на паролата в StayAliveShop',
        $htmlBody,
        $textBody
    );
}

$errors = [];
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $emailValue = trim((string) ($_POST['email'] ?? ''));

    // Persistent limits: per IP and for the whole site, counted for every attempt.
    $withinLimits = RateLimit_CC::hit_CC($DBconnector, 'pwreset:ip:' . $clientIp, 5, 3600)
        && RateLimit_CC::hit_CC($DBconnector, 'pwreset:all', 100, 3600);

    if (!$withinLimits) {
        $errors[] = 'Твърде много заявки. Опитайте отново по-късно.';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        // Honeypot field, minimum fill-in time and Cloudflare Turnstile, as on the registration form.
        $formRenderedAt = $_SESSION['forgot_form_rendered_at'] ?? null;
        unset($_SESSION['forgot_form_rendered_at']);

        $spamDetected = trim((string) ($_POST['sex'] ?? '')) !== ''
            || $formRenderedAt === null
            || (time() - (int) $formRenderedAt) < 5
            || !turnstile_verify((string) ($_POST['cf-turnstile-response'] ?? ''), $clientIp);

        if ($spamDetected) {
            $errors[] = 'Заявката не можа да бъде обработена. Опитайте отново.';
        } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Въведете валиден имейл адрес.';
        } elseif (!RateLimit_CC::hit_CC($DBconnector, 'pwreset:email:' . hash('sha256', strtolower($emailValue)), 3, 3600)) {
            // Same message as the other limits; protects one mailbox from being flooded.
            $errors[] = 'Твърде много заявки. Опитайте отново по-късно.';
        } else {
            // Anti-enumeration: the visitor sees the same screen whether or not the
            // account exists, is verified, or was recently sent a link. Only the owner
            // of the mailbox receives a message.
            try {
                $rawToken = Customer::requestPasswordReset_CC($emailValue);
                if ($rawToken !== null) {
                    sendPasswordResetMail_CC($emailValue, $rawToken);
                }
            } catch (Throwable $e) {
                (new Logger(LOG_FILE_PATH, TRUSTED_PROXIES))
                    ->error('forgot-password.php: reset request failed: ' . $e->getMessage());
            }

            $_SESSION['just_requested_reset_email'] = $emailValue;
            header('Location: /forgot-password?sent=1');
            exit();
        }
    }
}

$requestSent = isset($_GET['sent']) && isset($_SESSION['just_requested_reset_email']);
$sentEmail = $requestSent ? (string) $_SESSION['just_requested_reset_email'] : '';

if ($requestSent) {
    unset($_SESSION['just_requested_reset_email']); // one-time value
} else {
    // Timestamp for the time-trap check above; reset every time the form is rendered.
    $_SESSION['forgot_form_rendered_at'] = time();
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/forgot-password';

$og_title       = 'Forgot Password - StayAliveShop';
$og_type        = 'website';
$og_url         = $currentUrl;
$og_img         = OG_IMAGE;
$og_description = 'Смяна на паролата на профила ви в StayAliveShop.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Забравена парола</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 col-xl-5">

                <?php if ($requestSent): ?>

                <div class="border rounded-3 p-4 p-md-5 text-center">
                    <h1 class="h3 fw-semibold mb-3">Проверете пощата си</h1>
                    <p class="text-secondary fs-md mb-4">
                        Ако има активен профил за
                        <strong><?= htmlspecialchars($sentEmail, ENT_QUOTES, 'UTF-8') ?></strong>,
                        сме изпратили линк за избор на нова парола. Линкът е валиден 1 час.
                        Проверете и папката за нежелана поща.
                    </p>
                    <a href="/" class="btn btn-warning rounded-pill">Към StayAliveShop</a>
                </div>

                <?php else: ?>

                <div class="border rounded-3 p-2 p-md-5">

                    <h1 class="h3 fw-semibold mb-1">Забравена парола?</h1>
                    <p class="text-secondary fs-md mb-4">
                        Въведете имейл адреса на профила си и ще ви изпратим линк за избор на нова парола.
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

                    <form id="forgot-form" method="post" action="/forgot-password">

                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="d-none" aria-hidden="true">
                            <label for="sex">Sex</label>
                            <input type="text" id="sex" name="sex" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Имейл адрес</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   maxlength="255" required autocomplete="email"
                                   value="<?= htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="mb-3 d-flex justify-content-center">
                            <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>"></div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning rounded-pill">Изпрати линк</button>
                        </div>

                    </form>

                    <div class="text-center fs-md mt-4">
                        Сетихте се? <a href="/login" class="js-open-login">Вход</a>
                    </div>

                </div>

                <?php endif; ?>

            </div>
        </div>
    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
JS;

require_once __DIR__ . '/footer.php';
