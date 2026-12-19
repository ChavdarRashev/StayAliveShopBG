<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)
require_once __DIR__ . '/support_init.php';

use Rashev\CommercePHP\Model\Customer;
use Rashev\SupportDesk\Base\AbstractTicket;
use Rashev\SupportDesk\Model\Ticket;

Customer::setConnection($DBconnector);

/**
 * "Tickets": the support requests sent from the logged-in customer's account.
 * Only tickets with this customer's id are listed. A click on a row opens the existing
 * support_ticket.php (the owner needs no token).
 */

$customer = Customer::current();
if ($customer === null) {
    header('Location: /login');
    exit();
}

header('Cache-Control: no-store');

$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$perPage = 20;
$customerId = (int) $customer->getId();
$total = Ticket::countByCustomer_CC($DBconnector, $customerId);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));
$tickets = Ticket::getByCustomer($DBconnector, $customerId, $perPage, ($page - 1) * $perPage);

$statusLabels = [
    AbstractTicket::STATUS_OPEN             => ['Отворено', 'bg-primary'],
    AbstractTicket::STATUS_IN_PROGRESS      => ['В обработка', 'bg-info text-dark'],
    AbstractTicket::STATUS_WAITING_CUSTOMER => ['Очаква ваш отговор', 'bg-warning text-dark'],
    AbstractTicket::STATUS_CLOSED           => ['Приключено', 'bg-secondary'],
];

$fmt = static fn (?DateTimeImmutable $d): string => $d === null ? '' : $d->setTimezone(new DateTimeZone('Europe/Sofia'))->format('d.m.Y H:i');

$og_title       = 'Моите запитвания - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашите запитвания към поддръжката.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Запитвания</li>
            </ol>
        </nav>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h1 class="h3 fw-semibold mb-0">Моите запитвания</h1>
            <a href="/support.php" class="btn btn-warning rounded-pill">Ново запитване</a>
        </div>

        <?php if ($tickets === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Все още не сте изпращали запитвания от профила си.
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle border">
                <thead>
                    <tr>
                        <th scope="col" class="text-nowrap">Номер</th>
                        <th scope="col">Тема</th>
                        <th scope="col">Статус</th>
                        <th scope="col" class="text-nowrap">Последно съобщение</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tickets as $t): ?>
                    <?php
                    $url = '/support_ticket.php?i=' . $t->getId();
                    [$statusText, $statusClass] = $statusLabels[$t->getStatus()] ?? ['', 'bg-secondary'];
                    ?>
                    <tr class="js-ticket-row" data-href="<?= $e($url) ?>" style="cursor: pointer;">
                        <td class="text-nowrap"><a href="<?= $e($url) ?>"><?= $e((string) $t->getPublicNo()) ?></a></td>
                        <td><?= $e($t->getSubject()) ?></td>
                        <td><span class="badge <?= $e($statusClass) ?>"><?= $e($statusText) ?></span></td>
                        <td class="text-nowrap"><?= $e($fmt($t->getLastMessageAt())) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
        <nav aria-label="Страници">
            <ul class="pagination">
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                    <a class="page-link" href="/my-tickets?page=<?= $p ?>"><?= $p ?></a>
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
document.addEventListener('DOMContentLoaded', function () {
    // A click anywhere on a row opens the ticket
    document.querySelectorAll('.js-ticket-row').forEach(function (row) {
        row.addEventListener('click', function (event) {
            if (event.target.closest('a')) {
                return;
            }
            window.location.href = row.dataset.href;
        });
    });
});
</script>
JS;

require_once __DIR__ . '/footer.php';
