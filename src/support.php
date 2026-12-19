<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)
require_once __DIR__ . '/support_init.php';

use Rashev\CommercePHP\Model\Customer;
use Rashev\SupportDesk\Model\Attachment_CC;
use Rashev\SupportDesk\Model\AttachmentProcessor_CC;
use Rashev\SupportDesk\Model\Message;
use Rashev\SupportDesk\Model\RateLimit_CC;
use Rashev\SupportDesk\Model\Ticket;
use Rashev\SystemLog\Logger;

Customer::setConnection($DBconnector);

/**
 * General contact / support form. Every request becomes a ticket in the database.
 * The page accepts ?subject= and ?message= only to pre-fill the fields.
 */

$customer = Customer::current();
$customerName = '';
if ($customer !== null) {
    $customerName = trim(trim((string) $customer->getFirstName() . ' ' . (string) $customer->getLastName()));
    if ($customerName === '') {
        $customerName = $customer->getDisplayName();
    }
}

/** Shortens and cleans a value that only pre-fills a field (it is escaped on output). */
$prefill = static function (string $value, int $max): string {
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

    return mb_substr(trim($value), 0, $max);
};

// A logged-in customer's name is locked to the profile only when the profile HAS a name.
// Registration collects e-mail and password only, so the name can be empty: then the
// field is editable and required, like for a guest. The e-mail is always locked.
$nameLocked = $customerName !== '';

// Files can be attached by logged-in customers only (to the first message of the request).
$canAttach = $customer !== null;
$isAjax = support_is_ajax_CC();

$errors = [];
$values = [
    'subject' => $prefill((string) ($_GET['subject'] ?? ''), Ticket::SUBJECT_MAX_LENGTH),
    'name'    => $customerName,
    'email'   => $customer !== null ? $customer->getEmail() : '',
    'phone'   => $customer !== null ? (string) $customer->getPhone() : '',
    'message' => $prefill((string) ($_GET['message'] ?? ''), 2000),
];

$logger = new Logger(LOG_FILE_PATH, TRUSTED_PROXIES);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $values['subject'] = (string) ($_POST['subject'] ?? '');
    $values['phone'] = (string) ($_POST['phone'] ?? '');
    $values['message'] = (string) ($_POST['message'] ?? '');
    // The e-mail of a logged-in customer always comes from the session, never from the form.
    // The name too, unless the profile has none: then the customer types it (it is required).
    if (!$nameLocked) {
        $values['name'] = (string) ($_POST['name'] ?? '');
    }
    if ($customer === null) {
        $values['email'] = (string) ($_POST['email'] ?? '');
    }

    // Persistent limits: per IP and for the whole site, counted for every attempt.
    $withinLimits = RateLimit_CC::hit_CC($DBconnector, 'form:ip:' . $clientIp, 5, 3600)
        && RateLimit_CC::hit_CC($DBconnector, 'form:all', 200, 3600);

    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // The request was larger than post_max_size: PHP dropped the whole form.
        $errors[] = 'Файловете са твърде големи. Изпратете по-малко или по-малки файлове.';
    } elseif (!$withinLimits) {
        $errors[] = 'Твърде много заявки. Опитайте отново по-късно.';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви е изтекла. Заредете страницата отново и опитайте пак.';
    } else {
        // Honeypot field, minimum fill-in time and (guests only) Cloudflare Turnstile.
        $formRenderedAt = $_SESSION['support_form_rendered_at'] ?? null;
        unset($_SESSION['support_form_rendered_at']);

        $spamDetected = trim((string) ($_POST['website'] ?? '')) !== ''
            || $formRenderedAt === null
            || (time() - (int) $formRenderedAt) < 3
            || ($customer === null
                && !turnstile_verify((string) ($_POST['cf-turnstile-response'] ?? ''), $clientIp));

        if ($spamDetected) {
            $errors[] = 'Не можахме да изпратим запитването ви. Опитайте отново.';
        } elseif (!RateLimit_CC::hit_CC($DBconnector, 'form:email:' . hash('sha256', strtolower(trim($values['email']))), 5, 3600)) {
            $errors[] = 'Твърде много заявки. Опитайте отново по-късно.';
        } else {
            try {
                // Files are checked FIRST: a refused file means that nothing is saved and the
                // typed text stays on the page.
                $files = [];
                $uploads = AttachmentProcessor_CC::fromFilesArray_CC($_FILES['attachments'] ?? null);
                if ($uploads !== []) {
                    if (!$canAttach) {
                        throw new InvalidArgumentException('Само регистрирани клиенти могат да прикачват файлове. Моля, влезте в профила си.');
                    }
                    foreach ($uploads as $unused) {
                        if (!RateLimit_CC::hit_CC($DBconnector, 'att:customer:' . $customer->getId(), 40, 3600)) {
                            throw new InvalidArgumentException('Твърде много файлове. Опитайте отново по-късно.');
                        }
                    }
                    $files = AttachmentProcessor_CC::process_CC($uploads);
                }

                $ticket = Ticket::create($DBconnector, [
                    'site'        => SUPPORT_SITE_CODE,
                    'lang'        => SITE_LANG,
                    'name'        => $values['name'],
                    'email'       => $values['email'],
                    'phone'       => $values['phone'],
                    'subject'     => $values['subject'],
                    'body'        => $values['message'],
                    'customer_id' => $customer?->getId(),
                    'order_id'    => null,
                ]);

                // The files belong to the first message of the new request
                $attachWarning = '';
                if ($files !== []) {
                    try {
                        $firstMessage = Message::getByTicket($DBconnector, (int) $ticket->getId(), false)[0] ?? null;
                        if ($firstMessage === null) {
                            throw new RuntimeException('The first message was not found.');
                        }
                        Attachment_CC::add_CC(
                            $DBconnector,
                            support_attachment_storage_CC($DBconnector),
                            (int) $ticket->getId(),
                            (int) $firstMessage->getId(),
                            $files
                        );
                    } catch (Throwable $e) {
                        $logger->error('support.php: attachments failed for ticket ' . $ticket->getPublicNo() . ': ' . $e->getMessage());
                        $attachWarning = 'Запитването ви е запазено, но файловете не можаха да бъдат прикачени. Изпратете ги в отговор.';
                    }
                }

                // The person who just created the ticket keeps access in this browser session even
                // if the e-mail address was mistyped and the link never arrives. The access token is
                // stored (not a "yes"), so revoking the links also revokes this.
                $accessToken = $ticket->getAccessToken(SUPPORT_TOKEN_SECRET);
                $_SESSION['support_guest_tokens'][(int) $ticket->getId()] = $accessToken;

                // A failing mail server never loses the ticket: it is already saved.
                $mailSent = false;
                try {
                    // How the e-mail is sent, and why it takes several small objects:
                    //
                    // - TicketNotifier_CC (package support-desk-php) knows WHAT to write and to WHOM:
                    //   the texts of the e-mails, the ticket link with its access token, which events
                    //   produce a message. It does NOT know how to deliver a message.
                    // - MailerInterface (package) is the "plug" the notifier needs for delivery: any
                    //   object with a send() method. The package knows only this interface, never a
                    //   concrete mailer, so it can be reused in a project that sends mail differently.
                    // - Mailer_CC (the shop) really sends mail through SMTP, but its method is called
                    //   send_CC(), so it does not fit the "plug".
                    // - SupportMailerAdapter_CC (Adapter design pattern) is the small converter between
                    //   them: it has the shape of MailerInterface and forwards every call to Mailer_CC.
                    //   Neither the package nor Mailer_CC has to be changed to fit the other.
                    //
                    // support_notifier_CC() (support_init.php) assembles the chain
                    // Logger -> Mailer_CC -> SupportMailerAdapter_CC -> TicketNotifier_CC.
                    $notifier = support_notifier_CC();
                    $notifier->notifyStaffNewTicket(
                        $ticket,
                        support_staff_emails_CC($DBconnector),
                        support_staff_url_CC((int) $ticket->getId())
                    );
                    $mailSent = $notifier->notifyCustomerCreated($ticket);
                } catch (Throwable $e) {
                    $logger->error('support.php: notification failed for ticket ' . $ticket->getPublicNo() . ': ' . $e->getMessage());
                }

                // Post/Redirect/Get: prevents duplicate submissions on page reload.
                // Store one-time success data in the session.
                $_SESSION['support_done'] = [
                    'no'  => (string) $ticket->getPublicNo(),
                    'url' => '/support_ticket.php?i=' . $ticket->getId() . '&t=' . $accessToken,
                    'email' => $ticket->getEmail(),
                    'mail_sent' => $mailSent,
                    'warning' => $attachWarning,
                ];
                if ($isAjax) {
                    support_json_exit_CC(['ok' => true, 'redirect' => '/support.php']);
                }
                header('Location: /support.php');
                exit();
            } catch (InvalidArgumentException $e) {
                // Validation messages of the package are safe to show.
                $errors[] = $e->getMessage();
            } catch (Throwable $e) {
                $logger->error('support.php: could not create a ticket: ' . $e->getMessage());
                $errors[] = 'Не можахме да запазим запитването ви. Опитайте отново по-късно.';
            }
        }
    }
}

if ($isAjax && $errors !== []) {
    // The person already passed the time trap once: the retry must not trip it.
    $_SESSION['support_form_rendered_at'] = time() - 10;
    support_json_exit_CC(['ok' => false, 'errors' => $errors]);
}

$done = $_SESSION['support_done'] ?? null;
unset($_SESSION['support_done']);

if ($done === null) {
    // Used by the time-trap check above; reset every time the form is (re)rendered.
    $_SESSION['support_form_rendered_at'] = time();
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/support.php';

$og_title       = 'Контакти и поддръжка - StayAliveShop';
$og_type        = 'website';
$og_url         = $currentUrl;
$og_img         = OG_IMAGE;
$og_description = 'Въпроси за продукт, доставка, гаранция или поръчка? Изпратете ни запитване и ще отговорим.';

$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Контакти и поддръжка</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-9 col-lg-7 col-xl-6">

                <?php if ($done !== null): ?>

                <div class="border rounded-3 p-4 p-md-5 text-center">
                    <h1 class="h3 fw-semibold mb-3">Запитването е получено</h1>
                    <p class="text-secondary fs-md mb-2">
                        Номерът на запитването ви е <strong><?= $e((string) $done['no']) ?></strong>.
                    </p>
                    <?php if (!empty($done['mail_sent'])): ?>
                    <p class="text-secondary fs-md mb-3">
                        Изпратихме потвърждение с лична връзка на
                        <strong><?= $e((string) $done['email']) ?></strong>. Използвайте я, за да
                        следите отговора и да продължите разговора.
                    </p>
                    <?php else: ?>
                    <div class="alert alert-warning text-start" role="alert">
                        Не успяхме да изпратим потвърждението на <strong><?= $e((string) $done['email']) ?></strong>.
                        Запазете връзката по-долу: тя е единственият начин да следите отговора ни.
                    </div>
                    <?php endif; ?>
                    <?php if ($customer === null): ?>
                    <p class="small text-secondary mb-2">
                        Проверете дали имейл адресът по-горе е верен. Ако не е, отговорите ни няма да
                        стигнат до вас, затова запазете тази лична връзка (добавете я в отметките или я копирайте на сигурно място):
                    </p>
                    <input type="text" class="form-control form-control-sm mb-4 text-center" readonly
                           value="<?= $e(SITE_BASE_URL . (string) $done['url']) ?>"
                           onclick="this.select();" aria-label="Лична връзка към запитването ви">
                    <?php endif; ?>
                    <?php if (!empty($done['warning'])): ?>
                    <div class="alert alert-warning" role="alert"><?= $e((string) $done['warning']) ?></div>
                    <?php endif; ?>
                    <a href="<?= $e((string) $done['url']) ?>" class="btn btn-warning rounded-pill me-2">Отвори запитването</a>
                    <a href="/" class="btn btn-outline-secondary rounded-pill">Обратно към StayAliveShop</a>
                </div>

                <?php else: ?>

                <div class="border rounded-3 p-3 p-md-5">

                    <h1 class="h3 fw-semibold mb-1">Контакти и поддръжка</h1>
                    <p class="text-secondary fs-md mb-4">
                        Въпрос за продукт, доставка, гаранция, рекламация или предложение за сътрудничество?
                        Пишете ни. Запитването ви се записва с номер, а отговора ни следите
                        през лична връзка, която изпращаме на имейла ви.
                    </p>

                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                            <li><?= $e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form id="support-form" method="post" action="/support.php" enctype="multipart/form-data"
                          <?= $canAttach ? 'class="js-attach-form"' : '' ?>>

                        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">

                        <div class="d-none" aria-hidden="true">
                            <label for="website">Website</label>
                            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="subject" class="form-label">Тема <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="subject" name="subject"
                                   maxlength="<?= Ticket::SUBJECT_MAX_LENGTH ?>" required
                                   value="<?= $e($values['subject']) ?>">
                        </div>

                        <div class="mb-3">
                            <label for="name" class="form-label">Име <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name"
                                   maxlength="<?= Ticket::NAME_MAX_LENGTH ?>" required autocomplete="name"
                                   <?= $nameLocked ? 'readonly' : '' ?>
                                   value="<?= $e($values['name']) ?>">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Имейл <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email"
                                   maxlength="<?= Ticket::EMAIL_MAX_LENGTH ?>" required autocomplete="email"
                                   <?= $customer !== null ? 'readonly' : '' ?>
                                   value="<?= $e($values['email']) ?>">
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label">Телефон <span class="text-secondary">(по желание)</span></label>
                            <input type="tel" class="form-control" id="phone" name="phone"
                                   maxlength="<?= Ticket::PHONE_MAX_LENGTH ?>" autocomplete="tel"
                                   value="<?= $e($values['phone']) ?>">
                        </div>

                        <div class="mb-3">
                            <label for="message" class="form-label">Съобщение <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="message" name="message" rows="6"
                                      maxlength="<?= \Rashev\SupportDesk\Model\Message::BODY_MAX_LENGTH ?>" required><?= $e($values['message']) ?></textarea>
                        </div>

                        <?php if ($canAttach): ?>
                        <?php require __DIR__ . '/support_attach_field.php'; ?>
                        <?php endif; ?>

                        <?php if ($customer === null): ?>
                        <p class="small text-muted text-center mb-2">
                            Само влезли в профила си (регистрирани) клиенти могат да прикачват снимки или файлове.
                        </p>
                        <div class="mb-3 d-flex justify-content-center">
                            <div class="cf-turnstile" data-sitekey="<?= $e(TURNSTILE_SITE_KEY) ?>"></div>
                        </div>
                        <?php endif; ?>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning rounded-pill">Изпрати запитването</button>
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
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
JS;

if ($canAttach) {
    $include_footer_js .= "\n" . support_upload_texts_script_CC() . '<script src="/js/image-compression.js?v=' . filemtime(__DIR__ . '/js/image-compression.js') . '"></script>'
        . '<script src="/js/support-upload.js?v=' . filemtime(__DIR__ . '/js/support-upload.js') . '"></script>';
}

require_once __DIR__ . '/footer.php';
