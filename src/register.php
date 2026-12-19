<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Customer;
use Rashev\Mail\Mailer_CC;
use Rashev\SystemLog\Logger;
use ZxcvbnPhp\Zxcvbn;

// The Customer model needs a PDO connection before any lookup/register call.
Customer::setConnection($DBconnector);

// A logged-in customer does not need the registration form.
if (Customer::isLoggedIn()) {
    header('Location: /');
    exit();
}

/**
 * Builds and sends the "confirm your e-mail" message for $customer, using
 * whatever raw verification token is currently in memory on it (set by a
 * prior register()/sendVerificationEmail() call on the same object). No-op
 * if there is no token to send — e.g. sendVerificationEmail() skipped
 * generating a new one because its own resend cooldown hasn't elapsed yet.
 * The caller shows the same "check your inbox" screen either way, so a
 * skipped send is invisible to the visitor.
 */
function sendVerificationMail_CC(Customer $customer, string $email): void
{
    $rawToken = $customer->getEmailVerificationToken();

    if ($rawToken === null) {
        return;
    }

    // Fixed site address, never the request's Host header (see SITE_BASE_URL in incfp.php).
    $verifyUrl = SITE_BASE_URL . '/verify-email?token=' . rawurlencode($rawToken);

    $verifyHtmlBody = '<p>Добре дошли в StayAliveShop!</p>'
        . '<p>Моля, потвърдете имейл адреса си, като натиснете линка по-долу:</p>'
        . '<p><a href="' . htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8') . '">'
        . 'Потвърждавам имейл адреса си</a></p>'
        . '<p>Ако не сте създавали този профил, просто пренебрегнете писмото.</p>';

    $verifyTextBody = "Добре дошли в StayAliveShop!\n\n"
        . "Моля, потвърдете имейл адреса си, като отворите този линк:\n"
        . $verifyUrl . "\n\n"
        . "Ако не сте създавали този профил, просто пренебрегнете писмото.\n";

    // send_CC() never throws and logs its own failures (e.g. SMTP outage) —
    // the visitor always sees the same "check your inbox" screen either way,
    // so a mail-server problem never leaks through the response or blocks
    // registration itself.
    (new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES)))->send_CC(
        $email,
        '',
        'Потвърдете профила си в StayAliveShop',
        $verifyHtmlBody,
        $verifyTextBody
    );
}

/**
 * Tells the owner of an e-mail address that the account was deleted and how to
 * ask for it back. Sent instead of any on-screen message so that the visitor
 * cannot find out whether an e-mail was ever registered.
 */
function sendDeletedAccountMail_CC(string $email): void
{
    $supportUrl = SITE_BASE_URL . '/support.php';

    $htmlBody = '<p>Здравейте,</p>'
        . '<p>Някой опита да се регистрира в StayAliveShop с този имейл адрес, '
        . 'но профилът с него е бил изтрит по-рано.</p>'
        . '<p>Ако сте били вие и искате профилът да бъде възстановен, свържете се с нас '
        . 'чрез <a href="' . htmlspecialchars($supportUrl, ENT_QUOTES, 'UTF-8') . '">формата за запитвания</a>.</p>'
        . '<p>Ако не сте били вие, просто пренебрегнете писмото.</p>';

    $textBody = "Здравейте,\n\n"
        . "Някой опита да се регистрира в StayAliveShop с този имейл адрес, "
        . "но профилът с него е бил изтрит по-рано.\n\n"
        . "Ако сте били вие и искате профилът да бъде възстановен, свържете се с нас "
        . "чрез формата за запитвания:\n" . $supportUrl . "\n\n"
        . "Ако не сте били вие, просто пренебрегнете писмото.\n";

    (new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES)))->send_CC(
        $email,
        '',
        'Вашият профил в StayAliveShop',
        $htmlBody,
        $textBody
    );
}

$errors = [];
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Persistent rate limiting (survives across requests, unlike the
    // honeypot/time-trap/Turnstile checks below): caps attempts per IP per
    // hour, plus a site-wide hourly ceiling across all IPs combined, so a
    // many-IP/botnet attack can't bypass the per-IP cap by staying under it
    // on each individual address. See Customer::isRegistrationAllowed_CC().
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!Customer::isRegistrationAllowed_CC($clientIp)) {
        $errors[] = 'Твърде много опити за регистрация. Опитайте отново по-късно.';
    } else {
        Customer::recordRegistrationAttempt_CC($clientIp);
    }

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        // Anti-spam heuristics: a hidden "sex" field that only an automated bot
        // would fill in, a minimum time between rendering the form and
        // submitting it that only a bot could beat, and a Cloudflare Turnstile
        // challenge. Neither Customer::register() nor the verification e-mail
        // ever run when any one of these trips, so a script that mass-submits
        // different target e-mails here can no longer turn this form into a
        // mail zombie. Same generic wording as every other validation failure,
        // so a bot cannot tell which check caught it.
        $formRenderedAt = $_SESSION['register_form_rendered_at'] ?? null;
        unset($_SESSION['register_form_rendered_at']);

        $spamDetected = trim((string)($_POST['sex'] ?? '')) !== ''
            || $formRenderedAt === null
            || (time() - $formRenderedAt) < 3
            || !turnstile_verify((string)($_POST['cf-turnstile-response'] ?? ''), $_SERVER['REMOTE_ADDR'] ?? '');

        if ($spamDetected) {
            $errors[] = 'Заявката не можа да бъде обработена. Опитайте отново.';
        }

        $emailValue = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
        $termsAccepted = isset($_POST['terms']);

        // Every rule below is already enforced client-side (password-strength.js)
        // via the Constraint Validation API — but client-side JS can be skipped
        // entirely (disabled, or a direct POST request), so all of it is checked
        // again here, independently, before anything touches the database.

        if (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Въведете валиден имейл адрес.';
        }

        if (mb_strlen($password) < 15) {
            $errors[] = 'Паролата трябва да е поне 15 знака.';
        } elseif (mb_strlen($password) > 128) {
            $errors[] = 'Паролата може да е най-много 128 знака.';
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Паролите не съвпадат.';
        }

        if (!$termsAccepted) {
            $errors[] = 'Трябва да приемете Условията за ползване и Политиката за поверителност.';
        }

        // Reject the same two lowest zxcvbn scores ("Very weak" / "Weak") that
        // password-strength.js already blocks in the browser. This is a
        // separate PHP port of the same algorithm (bjeavons/zxcvbn-php), not
        // a call into the browser JS — scores can differ slightly but agree
        // on clearly weak passwords, which is all this gate needs.
        if (empty($errors)) {
            $strength = (new Zxcvbn())->passwordStrength($password, [$emailValue]);

            if ($strength['score'] < 2) {
                $errors[] = 'Тази парола се познава твърде лесно. Изберете по-силна.';
            }
        }

        if (empty($errors)) {
            try {
                $customer = Customer::register($emailValue, $password);

                // Generates + stores the verification token on the customer
                // row, then actually e-mails it via PHPMailer.
                $customer->sendVerificationEmail();
                sendVerificationMail_CC($customer, $emailValue);
            } catch (InvalidArgumentException $e) {
                // Real input problems (bad e-mail format, empty password) —
                // safe to show as-is, they don't reveal anything about
                // whether an account already exists.
                $errors[] = $e->getMessage();
            } catch (RuntimeException $e) {
                // Anti-enumeration: register() throws this only for a
                // duplicate e-mail (display name is never supplied at
                // signup, see project rules). Rather than exposing that the
                // address is already taken, resend a verification e-mail if
                // the existing account is still unverified —
                // sendVerificationEmail() enforces its own cooldown, so this
                // can't be used to e-mail-bomb the address — and fall
                // through to the exact same "check your inbox" screen
                // either way. A visitor cannot tell new signup / resend /
                // already-verified apart from the response they get.
                $existing = Customer::findByEmail($emailValue);

                if ($existing === null) {
                    if (Customer::isDeletedByEmail_CC($emailValue)) {
                        // Soft-deleted account: the visitor sees the same "check your
                        // inbox" screen as always; only the e-mail owner is told, by mail.
                        if (Customer::claimDeletedNotice_CC($emailValue)) {
                            sendDeletedAccountMail_CC($emailValue);
                        }
                    } else {
                        // Should not happen — register() only throws this for a
                        // genuine duplicate. Surface the real error rather than
                        // silently pretending success.
                        $errors[] = $e->getMessage();
                    }
                } else {
                    $customer = $existing;

                    if (!$customer->isEmailVerified()) {
                        $customer->sendVerificationEmail();
                        sendVerificationMail_CC($customer, $emailValue);
                    }
                }
            }

            if (empty($errors)) {
                // Deliberately NOT logging the customer in here. On this site an
                // account is not required to buy anything (guest checkout covers
                // that) — an account only grants extra privileges (reviews, order
                // tracking, order history), and those should only unlock once the
                // e-mail is verified. Customer::login() itself now refuses
                // unverified accounts too, so this stays true everywhere, not
                // just right after signup. $emailValue is stashed as a one-time
                // flash value only so the confirmation screen below can greet
                // the customer by their own e-mail after the redirect.
                $_SESSION['just_registered_email'] = $emailValue;

                header('Location: /register?created=1');
                exit();
            }
        }
    }
}

$registrationSuccess = isset($_GET['created']) && isset($_SESSION['just_registered_email']);
$successEmail = $registrationSuccess ? $_SESSION['just_registered_email'] : '';

if ($registrationSuccess) {
    unset($_SESSION['just_registered_email']); // one-time value, do not survive a second view
}

if (!$registrationSuccess) {
    // Timestamp used by the honeypot/time-trap check above — reset every
    // time the form is (re)rendered, including after a validation error.
    $_SESSION['register_form_rendered_at'] = time();
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

$og_title       = 'Регистрация - StayAliveShop';
$og_type        = 'website';
$og_url         = $currentUrl;
$og_img         = OG_IMAGE;
$og_description = 'Създайте безплатен профил в StayAliveShop, за да следите поръчките си, да пазите любими продукти и да поръчвате по-бързо.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Регистрация</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 col-xl-5">

                <?php if ($registrationSuccess): ?>

                <div class="border rounded-3 p-4 p-md-5 text-center">
                    <h1 class="h3 fw-semibold mb-3">Почти сте готови</h1>
                    <p class="text-secondary fs-md mb-4">
                        Изпратихме линк за потвърждение на
                        <strong><?= htmlspecialchars($successEmail, ENT_QUOTES, 'UTF-8') ?></strong>.
                        Проверете пощата си и натиснете линка, за да активирате профила си,
                        преди да влезете. За да пазарувате, не ви трябва профил —
                        винаги можете да поръчате като гост.
                    </p>
                    <a href="/" class="btn btn-warning rounded-pill">Към StayAliveShop</a>
                </div>

                <?php else: ?>

                <div class="border rounded-3 p-2 p-md-5">

                    <h1 class="h3 fw-semibold mb-1">Създайте профил</h1>
                    <p class="text-secondary fs-md mb-4">
                        Регистрирайте се в StayAliveShop, за да пазарувате по-бързо, да следите поръчките си, да пазите любимите си продукти и да получавате отстъпки и специални предложения само за регистрирани клиенти.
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

                    <!--
                        ToDo: send the verification e-mail. Customer::sendVerificationEmail()
                        only generates and stores the token on the customer row — actual
                        delivery (SMTP/mailer, message template) is still not wired up.
                    -->
                    <form id="register-form" method="post" action="/register">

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

                        <div class="mb-3">
                            <label for="password" class="form-label">Парола</label>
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

                        <div class="mb-3">
                            <label for="password_confirm" class="form-label">Повторете паролата</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                                   minlength="15" required autocomplete="new-password">
                            <div class="valid-feedback">
                                Паролите съвпадат.
                            </div>
                            <div class="invalid-feedback">
                                Паролите не съвпадат.
                            </div>
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" id="terms" name="terms" required>
                            <label class="form-check-label fs-md" for="terms">
                                Съгласен съм с
                                <a href="/<?= SITE_LANG === 'en' ? 'terms-of-use' : 'usloviya-za-polzvane-na-sayta' ?>">Условията за ползване</a>
                                и
                                <a href="/<?= SITE_LANG === 'en' ? 'privacy-policy' : 'politika-za-konfidentsialnost' ?>">Политиката за поверителност</a>
                            </label>
                        </div>

                        <div class="mb-3 d-flex justify-content-center">
                            <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>"></div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning rounded-pill">Създай профил</button>
                        </div>

                    </form>

                    <div class="text-center fs-md mt-4">
                        Вече имате профил? <a href="/login" class="js-open-login">Вход</a>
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
