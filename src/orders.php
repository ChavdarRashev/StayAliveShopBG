<?php

declare(strict_types=1);

/**
 * My Orders (route /orders): the orders of the logged-in customer from BOTH sites (.bg and .eu, the accounts are
 * shared), newest first. A click on a row opens the public order page (/order-result) of that order on the site
 * where it was placed. Guests see a "log in" message.
 */

require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)
require_once __DIR__ . '/order_mail_CC.php'; // order_public_url_CC()

use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\Order;

const ORDERS_PER_PAGE_CC = 15;

Customer::setConnection($DBconnector);
Order::setConnection($DBconnector);

$customer = Customer::current();
$orders   = [];
$total    = 0;
$page     = max(1, (int) ($_GET['page'] ?? 1));
$pages    = 1;

if ($customer !== null) {
    $customerId = (int) $customer->getId();
    $total      = Order::countByCustomer($customerId);
    $pages      = max(1, (int) ceil($total / ORDERS_PER_PAGE_CC));
    $page       = min($page, $pages);
    $orders     = Order::getByCustomer($customerId, ORDERS_PER_PAGE_CC, ($page - 1) * ORDERS_PER_PAGE_CC);
}

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// The status from the Order model is in English
$statusNames = [
    'Cancelled' => 'Отказана', 'Awaiting payment' => 'Чака плащане', 'Delivered' => 'Доставена',
    'Shipped' => 'Изпратена', 'Preparing' => 'Подготвя се', 'Pending' => 'Приета',
];

/** Bootstrap colour of the status badge. */
$badge = static fn (string $label): string => match ($label) {
    'Delivered', 'Shipped' => 'text-bg-success',
    'Cancelled'            => 'text-bg-secondary',
    'Preparing'            => 'text-bg-primary',
    default                => 'text-bg-warning',
};

$og_title       = 'Моите поръчки - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашите поръчки.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Моите поръчки</li>
            </ol>
        </nav>

        <h1 class="h3 fw-semibold mb-3">Моите поръчки</h1>

        <?php if ($customer === null): ?>
        <div class="border rounded-3 p-4 text-center">
            Поръчките се показват на влезли клиенти.
            <div class="mt-2">
                <a href="/login" class="js-open-login">Влезте</a> или <a href="/register">създайте профил</a>.
            </div>
        </div>

        <?php elseif ($orders === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Все още нямате поръчки.
            <div class="mt-2"><a href="/">Продължете с пазаруването</a></div>
        </div>

        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle orders-table">
                <thead>
                    <tr>
                        <th scope="col">Дата</th>
                        <th scope="col">Поръчка</th>
                        <th scope="col">Статус</th>
                        <th scope="col">Платена</th>
                        <th scope="col" class="text-end">Брой</th>
                        <th scope="col" class="text-end">Сума</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                    <?php
                    $url    = order_public_url_CC($DBconnector, (int) $o->getId(), $o->getSiteCode());
                    $status = $o->getCustomerStatusLabel_CC();
                    ?>
                    <tr<?= $url !== null ? ' class="orders-row" data-href="' . $e($url) . '"' : '' ?>>
                        <td class="text-nowrap"><?= $e(Order::formatDate_CC($o->getCreatedAt())) ?></td>
                        <td class="text-nowrap">
                            <?php if ($url !== null): ?>
                            <a href="<?= $e($url) ?>"><?= $e($o->getOrderNumber()) ?></a>
                            <?php else: ?>
                            <?= $e($o->getOrderNumber()) ?>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $badge($status) ?>"><?= $e($statusNames[$status] ?? $status) ?></span></td>
                        <td><?= $o->isPaid_CC() ? 'Да' : 'Не' ?></td>
                        <td class="text-end"><?= $o->getPieceCount_CC() ?></td>
                        <td class="text-end text-nowrap"><?= $e($o->formatMoney_CC($o->getTotalAmount())) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
        <nav aria-label="Страници с поръчки">
            <ul class="pagination justify-content-center flex-wrap">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                    <a class="page-link" href="/orders?page=<?= $i ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>

    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script>
// A click anywhere on an order row opens its page (the order number is also a normal link)
document.querySelectorAll('.orders-row').forEach(function (row) {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (event) {
        if (event.target.closest('a')) { return; }
        window.location.href = row.dataset.href;
    });
});
</script>
JS;
require_once __DIR__ . '/footer.php';
