<?php

declare(strict_types=1);

/**
 * The page of one order (/order-result?o=<number>&t=<token>): shown after checkout and linked from the e-mail.
 * The token is calculated from ORDER_LINK_SECRET, so only who has the link can open it.
 */

require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php';
require_once __DIR__ . '/cart_helpers_CC.php';
require_once __DIR__ . '/order_mail_CC.php'; // settings17/order_config.php

use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\Order;
use Rashev\CommercePHP\Model\OrderCheckout_CC;

Customer::setConnection($DBconnector);
$customer   = Customer::current();
$customerId = $customer === null ? null : (int) $customer->getId();

$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$number = (string) ($_GET['o'] ?? '');
$token  = (string) ($_GET['t'] ?? '');
$order  = new OrderCheckout_CC($DBconnector);
$secret = defined('ORDER_LINK_SECRET') ? (string) ORDER_LINK_SECRET : '';
$found  = $number !== '' && mb_strlen($number) <= 20 && preg_match('/^[0-9a-f]{64}$/', $token) === 1
    && $order->loadByNumberAndToken_CC($number, $token, $secret);

$full = null;
if ($found && !$order->isAwaitingPayment()) { // a not finished attempt is not an order
    Order::setConnection($DBconnector);
    $full = Order::findById((int) $order->getId());
}

// The "My Orders" crumb is only for the owner of the order
$isOwner = $full !== null && $customerId !== null && $full->getCustomerId() === $customerId;

$cartSummary = cart_summary_CC($DBconnector, $customerId); // header.php reuses it

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer'); // the URL carries the secret token: never leak it in a Referer header

$og_title       = 'Вашата поръчка - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашата поръчка.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <?php if ($isOwner): ?>
                <li class="breadcrumb-item"><a href="/orders">Моите поръчки</a></li>
                <?php endif; ?>
                <li class="breadcrumb-item active" aria-current="page">Вашата поръчка</li>
            </ol>
        </nav>

        <?php if ($full === null): ?>
        <h1 class="h3 fw-semibold mb-3">Поръчката не е намерена</h1>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Не открихме тази поръчка. Проверете линка.
            <div class="mt-2"><a href="/">Продължете с пазаруването</a></div>
        </div>

        <?php else: ?>
        <?php
        $cancelled = $full->isCancelled_CC();
        $shipped   = $full->isShipped_CC();
        $paid      = $order->getPaymentStatus() === 'paid';
        $tracking  = (string) $full->getTrackingNumber();
        ?>
        <h1 class="h3 fw-semibold mb-3">Поръчка <?= $e($full->getOrderNumber()) ?></h1>
        <div class="alert <?= $cancelled ? 'alert-warning' : ($shipped ? 'alert-primary' : 'alert-success') ?>" role="status">
            <?php if ($cancelled): ?>
            <strong>Поръчката е отказана.</strong>
            <?php elseif ($shipped): ?>
            <strong>Поръчката е изпратена.</strong>
            <?php if ($tracking !== ''): ?>
            <br>Куриер: <?= $e((string) $full->getCarrier() !== '' ? (string) $full->getCarrier() : '-') ?>
            &middot; Номер на товарителницата: <strong><?= $e($tracking) ?></strong>
            <?php endif; ?>
            <?php if ((string) $full->getTrackingUrl_CC() !== ''): ?>
            <br><a href="<?= $e($full->getTrackingUrl_CC()) ?>" target="_blank" rel="noopener noreferrer">Проследете пратката при куриера</a>
            <?php endif; ?>
            <?php else: ?>
            <strong>Благодарим ви! Поръчката е приета.</strong>
            <br><?= $e(delivery_time_text_CC()) ?>
            <?php endif; ?>
            <?php if (!$cancelled): ?>
            <br><?= $paid ? 'Поръчката е платена.' : 'Плащате на куриера при получаването (наложен платеж).' ?>
            <?php endif; ?>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-12 col-lg-7">
                <h2 class="h5 fw-semibold">Продукти</h2>
                <ul class="list-group">
                    <?php foreach ($full->getItems() as $line): ?>
                    <li class="list-group-item d-flex justify-content-between gap-3">
                        <span>
                            <?= (int) $line->getQuantity() ?> &times; <?= $e($line->getProductName()) ?>
                            <?php if ($line->getVariantName() !== null): ?>
                            <span class="text-secondary">(<?= $e($line->getVariantName()) ?>)</span>
                            <?php endif; ?>
                        </span>
                        <span class="text-nowrap"><?= $e($full->formatMoney_CC($line->getLineTotal())) ?></span>
                    </li>
                    <?php endforeach; ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Доставка</span>
                        <span class="text-nowrap"><?= $e($full->formatMoney_CC($full->getShippingAmount())) ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between fw-semibold">
                        <span><?= $paid ? 'Общо платено' : 'Общо за плащане' ?></span>
                        <span class="text-nowrap"><?= $e($full->formatMoney_CC($full->getTotalAmount())) ?></span>
                    </li>
                </ul>
            </div>
            <div class="col-12 col-lg-5">
                <h2 class="h5 fw-semibold">Адрес за доставка</h2>
                <?php $a = $full->getShippingAddress_CC(); ?>
                <address class="mb-0">
                    <?= $e(trim($a['first_name'] . ' ' . $a['last_name'])) ?><br>
                    <?= $e($a['address_line1']) ?><br>
                    <?php if ((string) $a['address_line2'] !== ''): ?><?= $e($a['address_line2']) ?><br><?php endif; ?>
                    <?= $e(trim($a['postcode'] . ' ' . $a['city'])) ?><br>
                    <?= $a['country_code'] === 'BG' ? 'България' : $e($a['country_code']) ?>
                </address>
            </div>
        </div>

        <p class="text-secondary small">Запазете линка на тази страница: по всяко време можете да следите поръчката си от него.</p>
        <a href="/" class="btn btn-warning rounded-pill">Продължете с пазаруването</a>
        <?php endif; ?>

    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
