<?php

declare(strict_types=1);

/**
 * Glue between the shop and the support-desk-php package (Vendor/Rashev/support-desk-php).
 * Included by support.php and support_ticket.php after settings17/incl.php.
 *
 * Needs settings17/support_config.php (copy of support_config.example.php, git-ignored) with
 * SUPPORT_TOKEN_SECRET; the value must be identical on both sites and in both WMS.
 * Optional there: SUPPORT_NOTIFY_EMAILS, the fallback for the administrator notices when the
 * setting `support_notify_emails` is empty.
 */

use Rashev\CommercePHP\Model\SystemSetting_CC;
use Rashev\Mail\Mailer_CC;
use Rashev\Mail\SupportMailerAdapter_CC;
use Rashev\SupportDesk\Model\DbAttachmentStorage_CC;
use Rashev\SupportDesk\Model\TicketNotifier_CC;
use Rashev\SystemLog\Logger;

// The secret lives in settings17/support_config.php (git-ignored, see support_config.example.php).
require_once __DIR__ . '/settings17/support_config.php';

/** Code of this site in the support tables: 'bg' or 'eu'. */
const SUPPORT_SITE_CODE = SITE_LANG === 'bg' ? 'bg' : 'eu';

/**
 * Notifier with the shop mailer behind the package interface.
 */
function support_notifier_CC(): TicketNotifier_CC
{
    $logger = new Logger(LOG_FILE_PATH, TRUSTED_PROXIES);
    $mailer = new Mailer_CC($logger);
    $adapter = new SupportMailerAdapter_CC($mailer);

    $siteBaseUrls = [
        'eu' => 'https://stayaliveshop.eu',
        'bg' => 'https://stayaliveshop.bg',
    ];

    return new TicketNotifier_CC($adapter, $siteBaseUrls, SUPPORT_TOKEN_SECRET);
}

/**
 * Bulgarian texts for js/support-upload.js (the script has English defaults and reads
 * window.SUPPORT_UPLOAD_TEXTS). Echo it BEFORE the script tag of support-upload.js.
 */
function support_upload_texts_script_CC(): string
{
    return '<script>window.SUPPORT_UPLOAD_TEXTS = ' . json_encode([
        'tooMany'   => 'Може да прикачите най-много 5 файла.',
        'badType'   => 'не е разрешен. Позволени са JPG, PNG, WEBP, HEIC, HEIF и PDF.',
        'tooLarge'  => 'е твърде голям.',
        'preparing' => 'Подготвям снимките...',
        'uploading' => 'Изпращане...',
        'failed'    => 'Изпращането не успя. Текстът и файловете са запазени: натиснете бутона, за да опитате пак.',
        'remove'    => 'Премахни',
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>';
}

/** Where the bytes of attached files are kept: the shared database (see DbAttachmentStorage_CC). */
function support_attachment_storage_CC(PDO $pdo): DbAttachmentStorage_CC
{
    return new DbAttachmentStorage_CC($pdo);
}

/**
 * True when the request comes from js/support-upload.js (it sends ajax=1 and wants JSON back
 * instead of a redirect, so the typed text and the chosen files stay in the browser on an error).
 */
function support_is_ajax_CC(): bool
{
    // Also in the query string: a request larger than post_max_size arrives with an empty $_POST
    return ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1';
}

/** Ends an AJAX request with a JSON answer. */
function support_json_exit_CC(array $payload): never
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

/**
 * Addresses that get the "new ticket" notice: system_settings.support_notify_emails
 * (comma separated), else the constant SUPPORT_NOTIFY_EMAILS.
 *
 * @return string[]
 */
function support_staff_emails_CC(PDO $pdo): array
{
    $list = SystemSetting_CC::getString_CC($pdo, 'support_notify_emails', '');
    if (trim($list) === '' && defined('SUPPORT_NOTIFY_EMAILS')) {
        $list = (string) SUPPORT_NOTIFY_EMAILS;
    }

    $emails = [];
    foreach (explode(',', $list) as $email) {
        $email = trim($email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $emails[] = $email;
        }
    }

    return array_values(array_unique($emails));
}

/** Link to the ticket in the administration (page comes with the WMS step). */
function support_staff_url_CC(int $ticketId): string
{
    return 'https://stayaliveshop.eu/WMS/support_ticket.php?id=' . $ticketId;
}
