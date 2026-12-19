<?php

declare(strict_types=1);

/**
 * The e-mails about a new order with cash on delivery: the confirmation to the buyer and the notice to the shop
 * administrator. The administrator addresses come from SUPPORT_NOTIFY_EMAILS (settings17/support_config.php,
 * comma separated). Mailer_CC never throws; a failed e-mail is written to the log.
 */

use Rashev\CommercePHP\Model\Order;
use Rashev\CommercePHP\Model\OrderCheckout_CC;
use Rashev\Mail\Mailer_CC;
use Rashev\SystemLog\Logger;

if (is_file(__DIR__ . '/settings17/support_config.php')) {
    require_once __DIR__ . '/settings17/support_config.php';
}
if (is_file(__DIR__ . '/settings17/order_config.php')) {
    require_once __DIR__ . '/settings17/order_config.php';
}
if (is_file(__DIR__ . '/settings17/mail_config.php')) {
    require_once __DIR__ . '/settings17/mail_config.php';
}

/**
 * The address of the public page of an order, for the e-mails to the buyer. The token is calculated from the
 * secret key, nothing is stored. Returns null when the key is missing: the e-mail is then sent without a link.
 */
function order_public_url_CC(PDO $pdo, int $orderId, ?string $siteCode = null): ?string
{
    if (!defined('ORDER_LINK_SECRET') || ORDER_LINK_SECRET === '') {
        error_log('order_public_url_CC: settings17/order_config.php is missing, no link in the e-mail');

        return null;
    }

    $order = new OrderCheckout_CC($pdo);
    if (!$order->loadById_CC($orderId)) {
        return null;
    }

    // With a site code the link leads to the site where the order was placed ("My Orders" lists both sites)
    $base = ['eu' => 'https://stayaliveshop.eu', 'bg' => 'https://stayaliveshop.bg'][$siteCode] ?? SITE_BASE_URL;

    return $base . '/order-result?o=' . rawurlencode($order->getOrderNumber())
        . '&t=' . $order->makeToken_CC(ORDER_LINK_SECRET);
}

/** Sends the same text to every administrator address. */
function order_mail_staff_CC(string $subject, string $text): void
{
    $list = defined('SUPPORT_NOTIFY_EMAILS') ? (string) SUPPORT_NOTIFY_EMAILS : '';
    $to   = array_filter(
        array_map('trim', explode(',', $list)),
        static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
    );

    if ($to === []) {
        error_log('order_mail_staff_CC: SUPPORT_NOTIFY_EMAILS is empty, not sent: ' . $subject);

        return;
    }

    $mailer = new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES));
    $html   = '<pre style="font:14px/1.5 monospace;white-space:pre-wrap">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</pre>';
    foreach ($to as $email) {
        $mailer->send_CC($email, '', $subject, $html, $text);
    }
}

/** A new order with cash on delivery: the confirmation to the buyer and the notice to the administrator. */
function order_mail_cod_CC(Order $order, ?string $orderUrl = null): void
{
    $lines = '';
    foreach ($order->getItems() as $item) {
        $lines .= $item->getQuantity() . ' x ' . $item->getProductName()
            . ($item->getVariantName() !== null ? ' (' . $item->getVariantName() . ')' : '')
            . ' = ' . $order->formatMoney_CC($item->getLineTotal()) . "\n";
    }
    $a       = $order->getShippingAddress_CC();
    $address = implode("\n", array_filter([
        trim($a['first_name'] . ' ' . $a['last_name']),
        $a['address_line1'],
        $a['address_line2'],
        trim($a['postcode'] . ' ' . $a['city']),
        'България',
    ]));
    $summary = $lines
        . 'Доставка: ' . $order->formatMoney_CC($order->getShippingAmount()) . "\n"
        . 'Общо за плащане при доставка: ' . $order->formatMoney_CC($order->getTotalAmount()) . "\n\n"
        . "Адрес за доставка:\n" . $address . "\n";

    $number = $order->getOrderNumber();
    $email  = (string) $order->getCustomerEmail();

    if ($email !== '') {
        $intro = "Получихме вашата поръчка с номер {$number}. Плащате при получаването (наложен платеж).";
        $text  = "Благодарим ви за поръчката!\n\n" . $intro . "\n\n" . $summary . "\n"
            . delivery_time_text_CC() . "\n\n"
            . ($orderUrl !== null ? "Следете поръчката си тук:\n{$orderUrl}\n\n" : '')
            . 'StayAliveShop';
        $html  = '<p>Благодарим ви за поръчката!</p><p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p><p>'
            . nl2br(htmlspecialchars($summary, ENT_QUOTES, 'UTF-8')) . '</p><p>'
            . htmlspecialchars(delivery_time_text_CC(), ENT_QUOTES, 'UTF-8') . '</p>'
            . ($orderUrl !== null
                ? '<p><a href="' . htmlspecialchars($orderUrl, ENT_QUOTES, 'UTF-8') . '">Следете поръчката си</a></p>'
                : '')
            . '<p>StayAliveShop</p>';
        (new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES)))
            ->send_CC($email, '', "Вашата поръчка {$number} - StayAliveShop", $html, $text);
    }

    order_mail_staff_CC(
        "Нова поръчка с наложен платеж {$number} (.bg)",
        "Поръчка {$number}, " . $order->formatMoney_CC($order->getTotalAmount()) . ", наложен платеж\n"
        . 'Клиент: ' . $email . ', ' . $order->getCustomerPhone() . "\n"
        . ((string) $order->getCustomerNote() !== '' ? 'Бележка: ' . $order->getCustomerNote() . "\n" : '')
        . "\n" . $summary . "\n"
        // The administration (WMS) is on the .eu site
        . 'https://stayaliveshop.eu/WMS/orders.php?q=' . rawurlencode($number)
    );
}
