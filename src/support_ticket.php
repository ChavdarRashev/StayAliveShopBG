<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)
require_once __DIR__ . '/support_init.php';

use Rashev\CommercePHP\Model\Customer;
use Rashev\SupportDesk\Base\AbstractTicket;
use Rashev\SupportDesk\Model\Attachment_CC;
use Rashev\SupportDesk\Model\AttachmentProcessor_CC;
use Rashev\SupportDesk\Model\Message;
use Rashev\SupportDesk\Model\RateLimit_CC;
use Rashev\SupportDesk\Model\Ticket;
use Rashev\SystemLog\Logger;

Customer::setConnection($DBconnector);

/**
 * Public ticket page: the conversation and a reply form.
 *
 * Access: the secret token from the e-mail link (?i=<id>&t=<token>) OR the
 * logged-in owner of the ticket. The ticket number alone gives nothing, and a
 * wrong id / wrong token / foreign ticket all show the same "not found" page.
 */

// The link carries a secret: keep it out of search engines and Referer headers.
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$ticketId = filter_var($_GET['i'] ?? $_POST['i'] ?? null, FILTER_VALIDATE_INT);
$token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
// The person who created this ticket in this browser keeps access without the e-mail link
// (set in support.php; useful when the e-mail address was mistyped). Still checked below.
if ($token === '' && $ticketId !== false && $ticketId !== null) {
    $token = (string) ($_SESSION['support_guest_tokens'][$ticketId] ?? '');
}
$customer = Customer::current();

$ticket = $ticketId !== false && $ticketId !== null ? Ticket::findById($DBconnector, $ticketId) : null;
$allowed = $ticket !== null
    && ($ticket->verifyAccessToken($token, SUPPORT_TOKEN_SECRET) || $ticket->isOwnedBy($customer?->getId()));

$logger = new Logger(LOG_FILE_PATH, TRUSTED_PROXIES);
$errors = [];
$replyText = '';

if (!$allowed) {
    http_response_code(404);
    $og_title = 'Запитването не е намерено - StayAliveShop';
    $og_type = 'website';
    $og_url = '';
    $og_img = OG_IMAGE;
    $og_description = '';
    header('Content-Type: text/html; charset=UTF-8');
    require_once __DIR__ . '/header.php';
    ?>
<main role="main">
    <div class="container-xl item-main">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Запитване към поддръжката</li>
            </ol>
        </nav>
        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 text-center border rounded-3 p-4 p-md-5">
                <h1 class="h3 fw-semibold mb-3">Запитването не е намерено</h1>
                <p class="text-secondary fs-md mb-4">
                    Тази връзка не е валидна. Използвайте връзката от имейла, който ви изпратихме,
                    или изпратете ново запитване.
                </p>
                <a href="/support.php" class="btn btn-warning rounded-pill">Контакти и поддръжка</a>
            </div>
        </div>
    </div>
</main>
    <?php
    require_once __DIR__ . '/footer.php';
    exit();
}

// The link used by this page (token kept for guests; owners may come without it).
$selfUrl = '/support_ticket.php?i=' . $ticket->getId() . ($token !== '' ? '&t=' . rawurlencode($token) : '');

// Only the logged-in owner of the ticket may attach files (guests only read the files we send them).
$canAttach = $customer !== null && $ticket->isOwnedBy($customer->getId());
$isAjax = support_is_ajax_CC();
$storage = support_attachment_storage_CC($DBconnector);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $replyText = (string) ($_POST['message'] ?? '');

    $withinLimits = RateLimit_CC::hit_CC($DBconnector, 'reply:ticket:' . $ticket->getId(), 10, 3600)
        && RateLimit_CC::hit_CC($DBconnector, 'reply:ip:' . $clientIp, 30, 3600);

    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // The request was larger than post_max_size: PHP dropped the whole form.
        $errors[] = 'Файловете са твърде големи. Изпратете по-малко или по-малки файлове.';
    } elseif (!$withinLimits) {
        $errors[] = 'Твърде много съобщения. Опитайте отново по-късно.';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Сесията ви е изтекла. Заредете страницата отново и опитайте пак.';
    } else {
        $formRenderedAt = $_SESSION['support_reply_rendered_at'] ?? null;
        unset($_SESSION['support_reply_rendered_at']);

        if (
            trim((string) ($_POST['website'] ?? '')) !== ''
            || $formRenderedAt === null
            || (time() - (int) $formRenderedAt) < 2
        ) {
            $errors[] = 'Не можахме да изпратим съобщението ви. Опитайте отново.';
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

                $messageId = $ticket->addCustomerMessage($replyText);

                if ($files !== []) {
                    try {
                        Attachment_CC::add_CC($DBconnector, $storage, (int) $ticket->getId(), $messageId, $files);
                    } catch (Throwable $ex) {
                        $logger->error('support_ticket.php: attachments failed for ' . $ticket->getPublicNo() . ': ' . $ex->getMessage());
                        $_SESSION['support_reply_warning'] = 'Съобщението ви е изпратено, но файловете не можаха да бъдат прикачени. Изпратете ги отново в ново съобщение.';
                    }
                }

                try {
                    support_notifier_CC()->notifyStaffCustomerReply(
                        $ticket,
                        support_staff_emails_CC($DBconnector),
                        support_staff_url_CC((int) $ticket->getId())
                    );
                } catch (Throwable $ex) {
                    $logger->error('support_ticket.php: staff notice failed for ' . $ticket->getPublicNo() . ': ' . $ex->getMessage());
                }

                $_SESSION['support_reply_done'] = (int) $ticket->getId();
                if ($isAjax) {
                    support_json_exit_CC(['ok' => true, 'redirect' => $selfUrl . '#conversation']);
                }
                header('Location: ' . $selfUrl . '#conversation');
                exit();
            } catch (InvalidArgumentException $ex) {
                $errors[] = $ex->getMessage();
            } catch (Throwable $ex) {
                $logger->error('support_ticket.php: reply failed for ' . $ticket->getPublicNo() . ': ' . $ex->getMessage());
                $errors[] = 'Не можахме да запазим съобщението ви. Опитайте отново по-късно.';
            }
        }
    }
}

if ($isAjax && $errors !== []) {
    // The person already passed the time trap once: the retry must not trip it.
    $_SESSION['support_reply_rendered_at'] = time() - 10;
    support_json_exit_CC(['ok' => false, 'errors' => $errors]);
}

$replySent = ($_SESSION['support_reply_done'] ?? null) === (int) $ticket->getId();
unset($_SESSION['support_reply_done']);
$replyWarning = (string) ($_SESSION['support_reply_warning'] ?? '');
unset($_SESSION['support_reply_warning']);
$_SESSION['support_reply_rendered_at'] = time();

$messages = Message::getByTicket($DBconnector, (int) $ticket->getId(), false);
$attachments = Attachment_CC::getByTicket_CC($DBconnector, (int) $ticket->getId(), false);

/** Address of an attached file (the link of the ticket, with the token for guests). */
$attachmentUrl = static fn (Attachment_CC $a): string => '/support_attachment.php?i=' . $a->getTicketId()
    . '&a=' . $a->getId() . ($token !== '' ? '&t=' . rawurlencode($token) : '');

$statusLabels = [
    AbstractTicket::STATUS_OPEN             => ['Отворено', 'bg-primary'],
    AbstractTicket::STATUS_IN_PROGRESS      => ['В обработка', 'bg-info text-dark'],
    AbstractTicket::STATUS_WAITING_CUSTOMER => ['Очаква ваш отговор', 'bg-warning text-dark'],
    AbstractTicket::STATUS_CLOSED           => ['Приключено', 'bg-secondary'],
];
[$statusText, $statusClass] = $statusLabels[$ticket->getStatus()] ?? ['', 'bg-secondary'];

$og_title       = 'Запитване ' . $ticket->getPublicNo() . ' - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашето запитване към поддръжката.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item"><a href="/support.php">Контакти и поддръжка</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= $e((string) $ticket->getPublicNo()) ?></li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-10 col-lg-8 col-xl-7">

                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="text-secondary fs-md"><?= $e((string) $ticket->getPublicNo()) ?></div>
                        <h1 class="h4 fw-semibold mb-0"><?= $e($ticket->getSubject()) ?></h1>
                    </div>
                    <span class="badge <?= $e($statusClass) ?> fs-sm"><?= $e($statusText) ?></span>
                </div>

                <?php if ($replySent): ?>
                <div class="alert alert-success" role="alert">Съобщението ви е изпратено. Ще отговорим възможно най-бързо.</div>
                <?php endif; ?>
                <?php if ($replyWarning !== ''): ?>
                <div class="alert alert-warning" role="alert"><?= $e($replyWarning) ?></div>
                <?php endif; ?>

                <div id="conversation" class="mb-4">
                    <?php foreach ($messages as $message): ?>
                    <?php $mine = $message->isFromCustomer(); ?>
                    <div class="border rounded-3 p-3 mb-3 <?= $mine ? '' : 'bg-light' ?>">
                        <div class="d-flex justify-content-between fs-sm text-secondary mb-2">
                            <span><?= $mine ? $e($ticket->getName()) : 'Поддръжка на StayAliveShop' ?></span>
                            <span><?= $e($message->getCreatedAt()?->setTimezone(new DateTimeZone('Europe/Sofia'))->format('d.m.Y H:i') ?? '') ?></span>
                        </div>
                        <div style="white-space: pre-wrap; overflow-wrap: anywhere;"><?= $e($message->getBody()) ?></div>
                        <?php foreach ($attachments[(int) $message->getId()] ?? [] as $file): ?>
                            <?php if ($file->isImage()): ?>
                            <a href="<?= $e($attachmentUrl($file)) ?>" target="_blank" rel="noopener" class="d-inline-block mt-2 me-2">
                                <img src="<?= $e($attachmentUrl($file)) ?>" alt="<?= $e($file->getOriginalName()) ?>" loading="lazy"
                                     class="border rounded" style="max-width: 100%; max-height: 220px;">
                            </a>
                            <?php else: ?>
                            <div class="mt-2 fs-sm">
                                <a href="<?= $e($attachmentUrl($file)) ?>" rel="noopener"><?= $e($file->getOriginalName()) ?></a>
                                <span class="text-secondary">(PDF, <?= $e($file->getSizeLabel()) ?>)</span>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="border rounded-3 p-3 p-md-4">
                    <h2 class="h5 fw-semibold mb-3">
                        <?= $ticket->isClosed() ? 'Отговор (запитването ще бъде отворено отново)' : 'Вашият отговор' ?>
                    </h2>

                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                            <li><?= $e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form method="post" action="<?= $e($selfUrl) ?>" enctype="multipart/form-data"
                          <?= $canAttach ? 'class="js-attach-form"' : '' ?>>
                        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                        <input type="hidden" name="i" value="<?= (int) $ticket->getId() ?>">
                        <input type="hidden" name="t" value="<?= $e($token) ?>">

                        <div class="d-none" aria-hidden="true">
                            <label for="website">Website</label>
                            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="message" class="form-label visually-hidden">Съобщение</label>
                            <textarea class="form-control" id="message" name="message" rows="5"
                                      maxlength="<?= Message::BODY_MAX_LENGTH ?>" required><?= $e($replyText) ?></textarea>
                        </div>

                        <?php if ($canAttach): ?>
                        <?php require __DIR__ . '/support_attach_field.php'; ?>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-warning rounded-pill">Изпрати отговор</button>
                    </form>
                </div>

            </div>
        </div>
    </div>

</main>

<?php
if ($canAttach) {
    $include_footer_js = support_upload_texts_script_CC() . '<script src="/js/image-compression.js?v=' . filemtime(__DIR__ . '/js/image-compression.js') . '"></script>'
        . '<script src="/js/support-upload.js?v=' . filemtime(__DIR__ . '/js/support-upload.js') . '"></script>';
}

require_once __DIR__ . '/footer.php';
