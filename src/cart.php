<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\Cart_CC;
use Rashev\CommercePHP\Model\Customer;

require_once __DIR__ . '/cart_helpers_CC.php';

Customer::setConnection($DBconnector);

$customer   = Customer::current();
$customerId = $customer === null ? null : (int) $customer->getId();

// The cart is read by the cookie token, never by the PHP session (see cart_summary_CC()).
// header.php reuses $cartSummary for the counter.
$cartSummary = cart_summary_CC($DBconnector, $customerId);
$lines       = $cartSummary['lines'];
$pieces      = $cartSummary['pieces'];
$total       = $cartSummary['total'];

header('Cache-Control: no-store');

$e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$og_title       = 'Количка - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашата количка.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main" id="cart-root" data-csrf="<?= $e(csrf_token()) ?>">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Количка</li>
            </ol>
        </nav>

        <h1 class="h3 fw-semibold mb-3">Количка</h1>

        <div id="cart-message" class="alert d-none" role="status" aria-live="polite"></div>

        <?php if ($lines === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Количката ви е празна.
            <div class="mt-2"><a href="/">Продължете с пазаруването</a></div>
        </div>
        <?php else: ?>
        <div class="row g-4">

            <div class="col-12 col-lg-8">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($lines as $line): ?>
                    <?php $d = $line['data']; ?>
                    <li class="border rounded p-3 mb-3 d-flex align-items-start gap-3">
                        <div class="flex-shrink-0 text-center" style="width:72px;">
                            <?php if ($d !== null && $d['pic'] !== ''): ?>
                            <img src="<?= $e($d['pic']) ?>" alt="" class="img-fluid rounded" loading="lazy">
                            <?php endif; ?>
                        </div>

                        <div class="flex-grow-1">
                            <?php if ($d !== null): ?>
                            <a href="<?= $e($d['url']) ?>" class="item-name-link"><?= $e($d['name']) ?></a>
                            <div class="small text-secondary">
                                <?php if ($d['model'] !== ''): ?><?= $e($d['model']) ?><?php endif; ?>
                                <?php if ($d['size'] !== null): ?> &middot; Размер: <?= $e($d['size']) ?><?php endif; ?>
                                <?php if ($d['code'] !== ''): ?> &middot; Код: <?= $e($d['code']) ?><?php endif; ?>
                            </div>
                            <?php else: ?>
                            <span class="text-secondary">Продуктът вече не се предлага</span>
                            <?php endif; ?>

                            <?php if (!$line['available']): ?>
                            <div class="small text-danger mt-1">Не е наличен. Няма да бъде включен в поръчката.</div>
                            <?php elseif ($line['price_changed']): ?>
                            <div class="small text-warning-emphasis mt-1">
                                Цената се промени от &euro; <?= $e($line['unit_price']) ?> на &euro; <?= $e($line['price']) ?>.
                            </div>
                            <?php endif; ?>

                            <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                                <div class="text-nowrap">&euro; <?= $e($line['price']) ?></div>
                                <div class="d-flex align-items-center gap-1">
                                    <label class="visually-hidden" for="qty-<?= (int) $line['variant_id'] ?>">Количество</label>
                                    <input type="number" id="qty-<?= (int) $line['variant_id'] ?>"
                                           class="form-control form-control-sm js-cart-qty" style="width:5rem;"
                                           min="1" max="<?= Cart_CC::MAX_QUANTITY ?>" value="<?= (int) $line['quantity'] ?>"
                                           data-variant-id="<?= (int) $line['variant_id'] ?>">
                                </div>
                                <div class="fw-semibold text-nowrap ms-auto">&euro; <?= $e($line['line_total']) ?></div>
                            </div>
                        </div>

                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill flex-shrink-0 js-cart-remove"
                                data-variant-id="<?= (int) $line['variant_id'] ?>">Премахни</button>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary">Брой</span>
                        <span><?= (int) $pieces ?></span>
                    </div>
                    <div class="d-flex justify-content-between fs-5 fw-semibold mb-3">
                        <span>Общо за стоките</span>
                        <span>&euro; <?= $e($total) ?></span>
                    </div>

                    <a href="/checkout" class="btn btn-warning rounded-pill w-100 mb-2">Към поръчка</a>
                    <button type="button" id="cart-clear" class="btn btn-outline-secondary rounded-pill w-100">Изпразни количката</button>

                    <p class="small text-secondary mt-3 mb-0">
                        <?= $e(shipping_price_text_CC()) ?> Продуктите не се резервират. Цените и наличността се проверяват отново при поръчката.
                    </p>
                </div>
            </div>

        </div>
        <?php endif; ?>

    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script>
(function () {
    var root = document.getElementById('cart-root');
    var box = document.getElementById('cart-message');
    if (!root) { return; }

    function showError(text) {
        box.className = 'alert alert-danger';
        box.textContent = text;
    }

    // One request to cart_ajax.php; the page is reloaded after a success.
    function send(data) {
        var body = new FormData();
        body.append('csrf_token', root.dataset.csrf);
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });

        fetch('/cart_ajax.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) { window.location.reload(); } else { showError(d.message); }
            })
            .catch(function () { showError('Количката не можа да бъде обновена. Опитайте отново.'); });
    }

    document.querySelectorAll('.js-cart-remove').forEach(function (btn) {
        btn.addEventListener('click', function () {
            send({ action: 'remove', variant_id: btn.dataset.variantId });
        });
    });

    document.querySelectorAll('.js-cart-qty').forEach(function (input) {
        input.addEventListener('change', function () {
            var q = parseInt(input.value, 10);
            if (isNaN(q) || q < 1) { q = 1; }
            send({ action: 'update', variant_id: input.dataset.variantId, quantity: q });
        });
    });

    var clear = document.getElementById('cart-clear');
    if (clear) {
        clear.addEventListener('click', function () { send({ action: 'clear' }); });
    }
})();
</script>
JS;

require_once __DIR__ . '/footer.php';
