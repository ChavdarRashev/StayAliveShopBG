<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\Wishlist_CC;

Customer::setConnection($DBconnector);

$customer = Customer::current();
$rows = [];
$products = [];

if ($customer !== null) {
    $wishlist = new Wishlist_CC($DBconnector);
    $found    = $wishlist->loadDefault_CC((int) $customer->getId());

    // Delete button: plain POST, then redirect (works without JavaScript)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($found && csrf_verify($_POST['csrf_token'] ?? null)) {
            $wishlist->remove((int) ($_POST['product_id'] ?? 0));
        }
        header('Location: /wishlist');
        exit();
    }

    if ($found) {
        $rows = $wishlist->getItems();
        $products = (new Item($DBconnector))->getItemsByIds_CC(array_column($rows, 'product_id'));
    }
}

header('Cache-Control: no-store');

$e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$og_title       = 'Любими - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашите запазени продукти.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Любими</li>
            </ol>
        </nav>

        <h1 class="h3 fw-semibold mb-3">Любими</h1>

        <?php if ($customer === null): ?>
        <div class="border rounded-3 p-4 text-center">
            Любимите са само за регистрирани клиенти.
            <div class="mt-2">
                <a href="/login" class="js-open-login">Влезте</a> или <a href="/register">създайте профил</a>.
            </div>
        </div>
        <?php elseif ($rows === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">Любимите ви са празни.</div>
        <?php else: ?>
        <ul class="list-unstyled">
            <?php foreach ($rows as $row): ?>
            <?php
            $p = $products[$row['product_id']] ?? null;
            $name = $p['name'] ?? 'Продуктът вече не се предлага';
            $available = $p !== null && $p['available'];
            ?>
            <li class="border rounded p-3 mb-3 d-flex align-items-center gap-3">
                <div class="flex-shrink-0 text-center" style="width:72px;">
                    <?php if ($p !== null && $p['pic'] !== ''): ?>
                    <img src="<?= $e($p['pic']) ?>" alt="" class="img-fluid rounded" loading="lazy">
                    <?php endif; ?>
                </div>
                <div class="flex-grow-1 d-md-flex align-items-center justify-content-between gap-3">
                    <div>
                        <?php if ($available): ?>
                        <a href="<?= $e($p['url']) ?>" class="item-name-link"><?= $e($name) ?></a>
                        <?php else: ?>
                        <span class="text-secondary"><?= $e($name) ?></span>
                        <div class="small text-danger">Не е наличен</div>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary text-nowrap">Добавено на <?= $row['added_at']->format('d.m.Y') ?></div>
                </div>
                <form method="post" action="/wishlist" class="flex-shrink-0">
                    <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                    <input type="hidden" name="product_id" value="<?= (int) $row['product_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill">Изтрий</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

    </div>

</main>

<?php
if ($customer === null) {
    // Opens the login dropdown of the header after all scripts are bound
    $include_footer_js = <<<'JS'
<script>
window.addEventListener('load', function () {
    var link = document.querySelector('main .js-open-login');
    if (link) { link.click(); }
});
</script>
JS;
}

require_once __DIR__ . '/footer.php';
