<?php

declare(strict_types=1);

/**
 * Checkout (guests and registered customers), .bg: delivery in Bulgaria only, payment with cash on delivery.
 * Card payment is shown, but it is not built yet.
 *
 * Two sources of the lines:
 *   /checkout          the basket (cart_token cookie)
 *   /checkout?buy=1    ONE product from "Buy Now" / "Pre-order" on the item page, kept in $_SESSION['buy_now']
 *
 * Every price and stock number is read from the database again on every request: nothing comes from the browser
 * except the choice of the buyer. The delivery price comes from settings17/shipping_config.php.
 * OrderCheckout_CC writes the order and confirmCod_CC() confirms it. The stock is NOT changed here: it is taken
 * when the order is marked as shipped in the administration.
 */

require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)
require_once __DIR__ . '/cart_helpers_CC.php';
require_once __DIR__ . '/order_mail_CC.php';

use Rashev\CommercePHP\Model\BillingProfile_CC;
use Rashev\CommercePHP\Model\Cart_CC;
use Rashev\CommercePHP\Model\CartCookie_CC;
use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\CustomerAddress_CC;
use Rashev\CommercePHP\Model\Order;
use Rashev\CommercePHP\Model\OrderCheckout_CC;
use Rashev\SupportDesk\Model\RateLimit_CC;

Customer::setConnection($DBconnector);
$customer   = Customer::current();
$customerId = $customer === null ? null : (int) $customer->getId();

$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$toCents = static fn (string $amount): int => (int) round((float) $amount * 100);
$euro = static fn (int $cents): string => '€ ' . number_format($cents / 100, 2, '.', '');

// ---- 1. The lines of the order: "Buy Now" / "Pre-order" (one product) or the basket ----
$changes = [];
$cartId  = null; // the basket the order is made from; stays null for "Buy Now" / "Pre-order"
$buyNow  = isset($_GET['buy']) && isset($_SESSION['buy_now']) && is_array($_SESSION['buy_now'])
    ? $_SESSION['buy_now']
    : null;

if ($buyNow !== null) {
    // One product. The basket is not touched; price and stock come from the database.
    $orderSummary = buynow_summary_CC($DBconnector, $buyNow);
    $orderLine    = $orderSummary['lines'][0] ?? null;

    if ($orderLine === null) {
        unset($_SESSION['buy_now']);
        $changes[] = 'Този продукт вече не се предлага.';
    } elseif ($orderLine['quantity'] < $orderSummary['requested']) {
        // Remember the reduced quantity, otherwise the same message would come back on every request
        $_SESSION['buy_now']['quantity'] = $orderLine['quantity'];
        $v         = $orderLine['data'];
        $changes[] = trim($v['name'] . ' ' . $v['model'] . ' ' . $v['size'])
            . ": количеството е намалено на {$orderLine['quantity']}, останалото не е налично.";
    }
} else {
    // The basket: a "Buy Now" that was not finished is forgotten, a later visit starts from the basket
    unset($_SESSION['buy_now']);

    $cart   = new Cart_CC($DBconnector);
    $token  = (new CartCookie_CC())->readToken();
    $loaded = $token !== null && $cart->loadByToken_CC($token);
    if ($customerId !== null && (!$loaded || $cart->getCustomerId() !== $customerId)) {
        $loaded = $cart->loadByCustomer_CC($customerId);
    }

    $cartId = $loaded ? $cart->getId() : null;

    if ($loaded && $cart->getItems() !== []) {
        $variants = (new Item($DBconnector))->getCartVariants_CC(array_column($cart->getItems(), 'variant_id'));
        $current  = [];
        foreach ($variants as $variantId => $v) {
            // A pre-order product never stays in the basket: stock 0 removes it below
            $current[$variantId] = [
                'price'    => $v['price'],
                'in_stock' => $v['preorder_date'] !== null ? 0 : $v['in_stock'],
            ];
        }

        foreach ($cart->refresh_CC($current) as $change) {
            $v    = $variants[$change['variant_id']] ?? null;
            $name = $v === null ? 'Един продукт' : trim($v['name'] . ' ' . $v['model'] . ' ' . $v['size']);

            $changes[] = match (true) {
                $change['change'] === 'price'    => "{$name}: цената се промени от € {$change['old']} на € {$change['new']}.",
                $change['change'] === 'quantity' => "{$name}: количеството е намалено на {$change['new']}, останалото не е налично.",
                $v !== null && $v['preorder_date'] !== null
                    => "{$name} е за предварителна поръчка. Купува се отделно с бутона „Предварителна поръчка“ и беше махнат от количката.",
                default  => "{$name} вече не е наличен и беше махнат от количката.",
            };
        }
    }
}

// The basket itself (header.php reuses it for the counter, also while a "Buy Now" is open)
$cartSummary  = cart_summary_CC($DBconnector, $customerId);
$orderSummary = $buyNow !== null ? $orderSummary : $cartSummary;

// ---- 2. The shipment: always ONE (pre-order items are never mixed with items in stock) ----
$lines    = [];
$subtotal = 0;
foreach ($orderSummary['lines'] as $line) {
    if ($line['available']) {
        $lines[]   = $line;
        $subtotal += $toCents($line['line_total']);
    }
}
$preorderDate  = $lines !== [] && $lines[0]['preorder_date'] !== null
    ? max(array_column($lines, 'preorder_date'))
    : null;
$shippingCents = $lines === [] ? 0 : shipping_cents_CC($subtotal);

// ---- 3. Form (the country is always Bulgaria) ----
$form = array_fill_keys([
    'first_name', 'last_name', 'email', 'email_confirm', 'phone', 'city', 'postcode',
    'address_line1', 'address_line2', 'note', 'invoice', 'billing_type', 'billing_first_name', 'billing_last_name',
    'billing_company_name', 'billing_company_id', 'billing_vat_number', 'billing_contact_person', 'billing_same',
    'billing_city', 'billing_postcode', 'billing_address_line1', 'billing_address_line2', 'terms', 'payment_method',
], '');
$form['billing_type']   = 'person';
$form['billing_same']   = '1';
$form['payment_method'] = 'cod';

// Only the saved addresses in Bulgaria (the accounts are shared with .eu)
$inBulgaria = static fn (array $row): bool => (string) $row['country_code'] === 'BG';
$addresses  = $customerId === null ? [] : array_values(array_filter(
    (new CustomerAddress_CC($DBconnector))->getByCustomer_CC($customerId),
    $inBulgaria
));
$profiles   = $customerId === null ? [] : array_values(array_filter(
    (new BillingProfile_CC($DBconnector))->getByCustomer_CC($customerId),
    $inBulgaria
));

$errors = [];
$ready  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $name => $default) {
        $value = $_POST[$name] ?? '';
        $form[$name] = is_string($value) ? trim($value) : '';
    }
    if ($customer !== null) {
        $form['email'] = $customer->getEmail();
    }

    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['form'] = 'Сесията ви изтече. Проверете формуляра и го изпратете отново.';
    } elseif (!turnstile_verify((string) ($_POST['cf-turnstile-response'] ?? ''), $clientIp)) {
        // Anti-abuse gate, before any expensive work (DNS lookup, order): the Cloudflare Turnstile (fails closed)
        $errors['form'] = 'Не успяхме да потвърдим, че не сте робот. Опитайте отново.';
    }

    $require = static function (string $name, string $label, int $max) use (&$form, &$errors): void {
        if ($form[$name] === '') {
            $errors[$name] = "Попълнете „{$label}“.";
        } elseif (mb_strlen($form[$name]) > $max) {
            $errors[$name] = "„{$label}“ е твърде дълго.";
        }
    };
    $optional = static function (string $name, string $label, int $max) use (&$form, &$errors): void {
        if (mb_strlen($form[$name]) > $max) {
            $errors[$name] = "„{$label}“ е твърде дълго.";
        }
    };

    $require('first_name', 'Име', 100);
    $require('last_name', 'Фамилия', 100);
    $require('email', 'Имейл', 255);
    $require('phone', 'Телефон', 40);
    $require('city', 'Град', 100);
    $require('postcode', 'Пощенски код', 20);
    $require('address_line1', 'Адрес', 255);
    $optional('address_line2', 'Адрес, ред 2', 255);
    $optional('note', 'Бележка', 1000);

    if (!isset($errors['phone']) && preg_match('/^\+?[0-9 ()\/.-]{6,40}$/', $form['phone']) !== 1) {
        $errors['phone'] = 'Въведете валиден телефонен номер.';
    }
    if ($customer === null && !isset($errors['email']) && !isset($errors['form'])) { // not when Turnstile/CSRF failed
        $domain = substr((string) strrchr($form['email'], '@'), 1);
        if (filter_var($form['email'], FILTER_VALIDATE_EMAIL) === false || !checkdnsrr($domain, 'MX')) {
            $errors['email'] = 'Въведете валиден имейл адрес.';
        } elseif (strcasecmp($form['email'], $form['email_confirm']) !== 0) {
            $errors['email_confirm'] = 'Двата имейл адреса са различни.';
        }
    }

    $invoice = $form['invoice'] === '1';
    if ($invoice) {
        if ($form['billing_type'] === 'company') {
            $require('billing_company_name', 'Име на фирмата', 255);
            $require('billing_company_id', 'ЕИК', 50);
            $optional('billing_vat_number', 'ДДС номер', 50);
            $optional('billing_contact_person', 'МОЛ / лице за контакт', 150);
        } else {
            $form['billing_type'] = 'person';
            $require('billing_first_name', 'Име', 100);
            $require('billing_last_name', 'Фамилия', 100);
        }
        if ($form['billing_same'] !== '1') {
            $require('billing_city', 'Град', 100);
            $require('billing_postcode', 'Пощенски код', 20);
            $require('billing_address_line1', 'Адрес', 255);
            $optional('billing_address_line2', 'Адрес, ред 2', 255);
        }
    }

    if ($form['terms'] !== '1') {
        $errors['terms'] = 'Трябва да приемете Условията и правилата.';
    }
    if ($form['payment_method'] !== 'cod') {
        $form['payment_method']   = 'cod';
        $errors['payment_method'] = 'Плащането с карта все още не е достъпно. Изберете наложен платеж.';
        $errors['form']           = $errors['payment_method'];
    } elseif (!defined('ORDER_LINK_SECRET') || ORDER_LINK_SECRET === '') {
        error_log('checkout.php: ORDER_LINK_SECRET is missing (settings17/order_config.php)');
        $errors['form'] = 'Поръчките временно не се приемат. Опитайте по-късно.';
    }

    // A changed cart must be seen by the buyer before going on
    $ready = $errors === [] && $changes === [] && $lines !== [];

    // Attempt limits: only a form that passed validation and is about to create an order counts.
    // Max 5 per IP in 10 minutes and max 20 from all IPs together in 10 minutes. Validation errors never count.
    if ($ready
        && !(RateLimit_CC::hit_CC($DBconnector, 'checkout:ip:' . $clientIp, 5, 600)
            && RateLimit_CC::hit_CC($DBconnector, 'checkout:all', 20, 600))
    ) {
        $ready = false;
        $errors['form'] = 'Твърде много опити. Изчакайте няколко минути и опитайте отново.';
    }

    $nullable = static fn (string $v): ?string => $v === '' ? null : $v;

    if ($ready) {
        // Invoice data (a guest too: it is written into the order)
        $billing = null;
        if ($invoice) {
            $company = $form['billing_type'] === 'company';
            $prefix  = $form['billing_same'] === '1' ? '' : 'billing_';
            $billing = [
                'type'           => $form['billing_type'],
                'first_name'     => $company ? null : $form['billing_first_name'],
                'last_name'      => $company ? null : $form['billing_last_name'],
                'company_name'   => $company ? $form['billing_company_name'] : null,
                'company_id'     => $company ? $form['billing_company_id'] : null,
                'vat_number'     => $company ? $nullable($form['billing_vat_number']) : null,
                'contact_person' => $company ? $nullable($form['billing_contact_person']) : null,
                'country_code'   => 'BG',
            ];
            foreach (['city', 'postcode', 'address_line1', 'address_line2'] as $field) {
                $billing[$field] = $nullable($form[$prefix . $field]);
            }
        }

        // A customer: remember a new delivery address and new invoice details
        if ($customerId !== null) {
            $address = [];
            foreach (CustomerAddress_CC::FIELDS as $field) {
                $address[$field] = $nullable($form[$field] ?? '');
            }
            $address['country_code'] = 'BG';

            $book = new CustomerAddress_CC($DBconnector);
            if (!$book->exists_CC($customerId, $address)) {
                $book->create_CC($customerId, $address);
            }
            if ($billing !== null) {
                $profile = new BillingProfile_CC($DBconnector);
                if (!$profile->exists_CC($customerId, $billing)) {
                    $profile->create_CC($customerId, $billing);
                }
            }
        }

        $newOrder = new OrderCheckout_CC($DBconnector);
        $created  = $newOrder->createPending_CC([
            'site_code'       => 'bg',
            'cart_id'         => $cartId,
            'customer_id'     => $customerId,
            'email'           => $form['email'],
            'phone'           => $form['phone'],
            'payment_method'  => 'cod',
            'shipping_amount' => sprintf('%d.%02d', intdiv($shippingCents, 100), $shippingCents % 100),
            'note'            => $nullable($form['note']),
            'shipping'        => [
                'first_name'    => $form['first_name'],
                'last_name'     => $form['last_name'],
                'phone'         => $form['phone'],
                'country_code'  => 'BG',
                'city'          => $form['city'],
                'region'        => null,
                'postcode'      => $form['postcode'],
                'address_line1' => $form['address_line1'],
                'address_line2' => $nullable($form['address_line2']),
            ],
            'billing'         => $billing === null ? null : $billing + ['email' => $form['email']],
        ], $lines);

        if ($created && $newOrder->confirmCod_CC()) {
            unset($_SESSION['buy_now']);
            $orderId   = (int) $newOrder->getId();
            $resultUrl = '/order-result?o=' . rawurlencode($newOrder->getOrderNumber())
                . '&t=' . $newOrder->makeToken_CC(ORDER_LINK_SECRET);

            // The buyer gets the page first: sending e-mail can be slow
            header('Location: ' . $resultUrl, true, 303);
            session_write_close();
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            Order::setConnection($DBconnector);
            $saved = Order::findById($orderId);
            if ($saved !== null) {
                order_mail_cod_CC($saved, order_public_url_CC($DBconnector, $orderId));
            }
            exit();
        }

        if ($created) {
            $newOrder->cancelUnpaid_CC(Order::CANCEL_PAYMENT_FAILED);
        }
        $errors['form'] = $newOrder->getProblem_CC() === 'stock'
            ? 'Някой от продуктите вече не е наличен в това количество. Проверете количката.'
            : 'Поръчката не можа да бъде записана. Опитайте отново.';
    }
} elseif ($customer !== null) {
    // Prefill: the default saved address, otherwise the profile
    $form['email'] = $customer->getEmail();
    if ($addresses !== []) {
        foreach (CustomerAddress_CC::FIELDS as $field) {
            if (array_key_exists($field, $form)) {
                $form[$field] = (string) $addresses[0][$field];
            }
        }
    } else {
        $form['first_name'] = (string) $customer->getFirstName();
        $form['last_name']  = (string) $customer->getLastName();
        $form['phone']      = (string) $customer->getPhone();
    }

    // The default invoice profile fills the invoice fields (they are sent only when "I need an invoice" is ticked)
    if ($profiles !== []) {
        $form['billing_type'] = (string) $profiles[0]['type'];
        $form['billing_same'] = '0';
        foreach (['first_name', 'last_name', 'company_name', 'company_id', 'vat_number', 'contact_person', 'city', 'postcode', 'address_line1', 'address_line2'] as $field) {
            $form['billing_' . $field] = (string) $profiles[0][$field];
        }
    }
}

// One input of the form with its label and error message
$input = static function (string $name, string $label, string $col, bool $required, int $max, array $extra = []) use (&$form, &$errors, $e): void {
    $attributes = '';
    foreach ($extra + ['type' => 'text'] as $key => $value) {
        $attributes .= " {$key}=\"{$e($value)}\"";
    }
    echo '<div class="' . $col . '"><label class="form-label small mb-1" for="' . $name . '">' . $e($label)
        . ($required ? ' *' : '') . '</label><input class="form-control' . (isset($errors[$name]) ? ' is-invalid' : '')
        . '" id="' . $name . '" name="' . $name . '" maxlength="' . $max . '" value="' . $e($form[$name]) . '"'
        . ($required ? ' required' : '') . $attributes . '>'
        . '<div class="invalid-feedback">' . $e($errors[$name] ?? '') . '</div></div>';
};

// The same CMS page as the footer link "Условия и правила"
$termsSlug = 'pravna-informatsiya';
$termsPage = (new Item($DBconnector))->getObjectPageBySlug_CC($termsSlug);

header('Cache-Control: no-store');

$og_title       = 'Поръчка - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Завършване на поръчката.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item"><a href="/cart">Количка</a></li>
                <li class="breadcrumb-item active" aria-current="page">Поръчка</li>
            </ol>
        </nav>

        <h1 class="h3 fw-semibold mb-3">Завършване на поръчката</h1>

        <?php if ($changes !== []): ?>
        <div class="alert alert-warning" role="alert">
            <strong><?= $buyNow !== null ? 'Поръчката' : 'Количката' ?> беше обновена. Проверете я, преди да продължите.</strong>
            <ul class="mb-0">
                <?php foreach ($changes as $change): ?><li><?= $e($change) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($lines === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Няма какво да поръчате.
            <div class="mt-2"><a href="/">Продължете с пазаруването</a></div>
        </div>
        <?php else: ?>

        <?php if ($errors !== []): ?>
        <div class="alert alert-danger" role="alert"><?= $e($errors['form'] ?? 'Поправете отбелязаните полета.') ?></div>
        <?php endif; ?>

        <form method="post" action="/checkout<?= $buyNow !== null ? '?buy=1' : '' ?>" id="checkout-form" class="row g-4">
            <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">

            <!-- Order summary: first on phones, right column on large screens -->
            <div class="col-12 col-lg-5 order-lg-2">
                <div class="preorder rounded-3 p-3">
                    <h2 class="h5 fw-semibold">Продукти</h2>
                    <ul class="list-unstyled mb-2">
                        <?php foreach ($lines as $line): ?>
                        <?php $d = $line['data']; ?>
                        <li class="d-flex gap-2 mb-2">
                            <div class="flex-shrink-0" style="width:48px;">
                                <?php if ($d['pic'] !== ''): ?><img src="<?= $e($d['pic']) ?>" alt="" class="img-fluid rounded" loading="lazy"><?php endif; ?>
                            </div>
                            <div class="flex-grow-1 small">
                                <?= $e($d['name']) ?>
                                <div class="text-secondary">
                                    <?= $e($d['model']) ?><?php if ($d['size'] !== null): ?> &middot; Размер: <?= $e($d['size']) ?><?php endif; ?>
                                </div>
                                <div><?= (int) $line['quantity'] ?> &times; &euro; <?= $e($line['price']) ?></div>
                                <?php if ($line['preorder_date'] !== null): ?>
                                <div class="text-success">Изпраща се след <?= $e((new DateTimeImmutable($line['preorder_date']))->format('d.m.Y')) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="small fw-semibold text-nowrap">&euro; <?= $e($line['line_total']) ?></div>
                        </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="d-flex justify-content-between border-top pt-2">
                        <span class="text-secondary">Стоки</span>
                        <span><?= $e($euro($subtotal)) ?></span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Доставка</span>
                        <span><?= $shippingCents === 0 ? 'Безплатна' : $e($euro($shippingCents)) ?></span>
                    </div>
                    <div class="d-flex justify-content-between fs-5 fw-semibold">
                        <span>Общо</span>
                        <span><?= $e($euro($subtotal + $shippingCents)) ?></span>
                    </div>
                    <div class="small text-secondary mt-2">
                        <?= $e(shipping_price_text_CC()) ?>
                        <?= $preorderDate === null ? $e(delivery_time_text_CC()) : '' ?>
                    </div>
                    <a href="/cart" class="small">Промяна на количката</a>

                    <fieldset class="border-top mt-3 pt-4">
                        <legend class="h6 fw-semibold my-3">Начин на плащане *</legend>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="payment_method" id="pay-cod" value="cod" checked required>
                            <label class="form-check-label fw-semibold" for="pay-cod">Наложен платеж</label>
                            <div class="small text-secondary">Плащате на куриера, когато получите пратката.</div>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="payment_method" id="pay-card" value="card" disabled>
                            <label class="form-check-label fw-semibold" for="pay-card">Кредитна / дебитна карта</label>
                            <span class="badge text-bg-secondary ms-1">очаквайте скоро</span>
                            <div class="d-flex gap-1 mt-1 opacity-50">
                                <?php foreach (['mastercard-alt' => 'Mastercard', 'visa-alt' => 'Visa'] as $icon => $title): ?>
                                <img src="/pictures/payments_card/<?= $icon ?>.svg" alt="<?= $e($title) ?>" title="<?= $e($title) ?>" height="24" class="me-2">
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php if (isset($errors['payment_method'])): ?>
                        <div class="small text-danger"><?= $e($errors['payment_method']) ?></div>
                        <?php endif; ?>
                    </fieldset>
                </div>
            </div>

            <div class="col-12 col-lg-7 order-lg-1">

                <h2 class="h5 fw-semibold">Адрес за доставка (само в България)</h2>
                <?php if (count($addresses) > 1): // one saved address only fills the form, the blocks are for two or more ?>
                <?php
                // The saved address that is already in the form (the default one on first load) is the selected one
                $selectedAddress = null;
                foreach ($addresses as $i => $a) {
                    $same = true;
                    foreach (['first_name', 'last_name', 'phone', 'city', 'postcode', 'address_line1', 'address_line2'] as $f) {
                        $same = $same && (string) ($a[$f] ?? '') === $form[$f];
                    }
                    if ($same) {
                        $selectedAddress = $i;
                        break;
                    }
                }
                ?>
                <div class="saved-addresses mb-3">
                    <?php foreach ($addresses as $i => $a): ?>
                    <?php $isSelected = $selectedAddress === $i; ?>
                    <div class="saved-address border rounded-2 p-2 d-flex flex-column<?= $isSelected ? ' bg-success-subtle border-success-subtle' : ' bg-body-secondary' ?>" data-index="<?= $i ?>">
                        <div class="small fw-semibold lh-sm">
                            <?= $e(trim($a['first_name'] . ' ' . $a['last_name'])) ?>
                            <?php if ((int) $a['is_default_shipping'] === 1): ?><span class="badge text-bg-success fw-normal ms-1">Основен</span><?php endif; ?>
                        </div>
                        <div class="saved-address-text text-secondary flex-grow-1 mb-1">
                            <?= $e($a['address_line1']) ?><?= (string) $a['address_line2'] !== '' ? ', ' . $e($a['address_line2']) : '' ?>,
                            <?= $e(trim($a['postcode'] . ' ' . $a['city'])) ?>
                        </div>
                        <a href="#" class="js-use-address small<?= $isSelected ? ' d-none' : '' ?>">Използвай</a>
                        <span class="js-address-selected small text-success<?= $isSelected ? '' : ' d-none' ?>">Избран</span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="row g-2 mb-4">
                    <?php
                    $input('first_name', 'Име', 'col-12 col-sm-6', true, 100, ['autocomplete' => 'given-name']);
                    $input('last_name', 'Фамилия', 'col-12 col-sm-6', true, 100, ['autocomplete' => 'family-name']);
                    if ($customer === null) {
                        $input('email', 'Имейл', 'col-12 col-sm-6', true, 255, ['type' => 'email', 'autocomplete' => 'email']);
                        $input('email_confirm', 'Повторете имейла', 'col-12 col-sm-6', true, 255, ['type' => 'email', 'autocomplete' => 'off']);
                    } else {
                        $input('email', 'Имейл', 'col-12 col-sm-6', true, 255, ['type' => 'email', 'readonly' => 'readonly']);
                    }
                    $input('phone', 'Телефон', 'col-12 col-sm-6', true, 40, ['type' => 'tel', 'autocomplete' => 'tel']);
                    $input('city', 'Град / село', 'col-8', true, 100, ['autocomplete' => 'address-level2']);
                    $input('postcode', 'Пощенски код', 'col-4', true, 20, ['autocomplete' => 'postal-code']);
                    $input('address_line1', 'Адрес (улица и номер) или офис на куриер', 'col-12', true, 255, ['autocomplete' => 'address-line1']);
                    $input('address_line2', 'Блок, вход, етаж, апартамент (по желание)', 'col-12', false, 255, ['autocomplete' => 'address-line2']);
                    ?>
                </div>

                <div class="mb-3">
                    <label class="form-label small mb-1" for="note">Бележка към поръчката (по желание)</label>
                    <textarea class="form-control" id="note" name="note" rows="3" maxlength="1000"><?= $e($form['note']) ?></textarea>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="invoice" name="invoice" value="1" <?= $form['invoice'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="invoice">Искам фактура</label>
                </div>

                <fieldset id="invoice-fields" class="border rounded-3 p-3 mb-3">
                    <?php if (count($profiles) > 1): // one saved profile only fills the fields, the blocks are for two or more ?>
                    <?php
                    $profileFields = ['first_name', 'last_name', 'company_name', 'company_id', 'vat_number', 'contact_person', 'city', 'postcode', 'address_line1', 'address_line2'];
                    $selectedProfile = null;
                    foreach ($profiles as $i => $p) {
                        $same = (string) $p['type'] === $form['billing_type'];
                        foreach ($profileFields as $f) {
                            $same = $same && (string) ($p[$f] ?? '') === $form['billing_' . $f];
                        }
                        if ($same) {
                            $selectedProfile = $i;
                            break;
                        }
                    }
                    ?>
                    <div class="saved-billings mb-3">
                        <?php foreach ($profiles as $i => $p): ?>
                        <?php $isSelected = $selectedProfile === $i; ?>
                        <div class="saved-billing border rounded-2 p-2 d-flex flex-column<?= $isSelected ? ' bg-success-subtle border-success-subtle' : ' bg-body-secondary' ?>" data-index="<?= $i ?>">
                            <div class="small fw-semibold lh-sm">
                                <?= $e($p['type'] === 'company' ? (string) $p['company_name'] : trim($p['first_name'] . ' ' . $p['last_name'])) ?>
                                <?php if ((int) $p['is_default'] === 1): ?><span class="badge text-bg-success fw-normal ms-1">Основен</span><?php endif; ?>
                            </div>
                            <div class="saved-address-text text-secondary flex-grow-1 mb-1">
                                <?php if ($p['type'] === 'company' && (string) $p['company_id'] !== ''): ?>ЕИК <?= $e($p['company_id']) ?>,<?php endif; ?>
                                <?= $e($p['address_line1']) ?><?= (string) $p['address_line2'] !== '' ? ', ' . $e($p['address_line2']) : '' ?>,
                                <?= $e(trim($p['postcode'] . ' ' . $p['city'])) ?>
                            </div>
                            <a href="#" class="js-use-billing small<?= $isSelected ? ' d-none' : '' ?>">Използвай</a>
                            <span class="js-billing-selected small text-success<?= $isSelected ? '' : ' d-none' ?>">Избран</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php foreach (['person' => 'Физическо лице', 'company' => 'Фирма'] as $type => $label): ?>
                    <div class="form-check form-check-inline mb-2">
                        <input class="form-check-input" type="radio" name="billing_type" id="billing-<?= $type ?>" value="<?= $type ?>" <?= $form['billing_type'] === $type ? 'checked' : '' ?>>
                        <label class="form-check-label" for="billing-<?= $type ?>"><?= $label ?></label>
                    </div>
                    <?php endforeach; ?>

                    <fieldset class="row g-2 mb-2" id="billing-person-fields">
                        <?php
                        $input('billing_first_name', 'Име', 'col-12 col-sm-6', true, 100);
                        $input('billing_last_name', 'Фамилия', 'col-12 col-sm-6', true, 100);
                        ?>
                    </fieldset>
                    <fieldset class="row g-2 mb-2" id="billing-company-fields">
                        <?php
                        $input('billing_company_name', 'Име на фирмата', 'col-12', true, 255);
                        $input('billing_company_id', 'ЕИК', 'col-12 col-sm-6', true, 50);
                        $input('billing_vat_number', 'ДДС номер (по желание)', 'col-12 col-sm-6', false, 50);
                        $input('billing_contact_person', 'МОЛ / лице за контакт (по желание)', 'col-12', false, 150);
                        ?>
                    </fieldset>

                    <div class="form-check my-2">
                        <input class="form-check-input" type="checkbox" id="billing_same" name="billing_same" value="1" <?= $form['billing_same'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="billing_same">Адресът за фактура е същият като адреса за доставка</label>
                    </div>
                    <fieldset class="row g-2" id="billing-address-fields">
                        <?php
                        $input('billing_city', 'Град / село', 'col-8', true, 100);
                        $input('billing_postcode', 'Пощенски код', 'col-4', true, 20);
                        $input('billing_address_line1', 'Адрес (улица и номер)', 'col-12', true, 255);
                        $input('billing_address_line2', 'Блок, вход, етаж, апартамент (по желание)', 'col-12', false, 255);
                        ?>
                    </fieldset>
                </fieldset>

                <div class="form-check mb-3">
                    <input class="form-check-input<?= isset($errors['terms']) ? ' is-invalid' : '' ?>" type="checkbox" id="terms" name="terms" value="1" <?= $form['terms'] === '1' ? 'checked' : '' ?> required>
                    <label class="form-check-label" for="terms">Приемам</label>
                    <!-- Outside the label, so a click does not change the checkbox -->
                    <a href="/<?= $e($termsSlug) ?>" target="_blank" data-bs-toggle="offcanvas" data-bs-target="#terms-panel" aria-controls="terms-panel">Условията и правилата</a> *
                    <div class="invalid-feedback"><?= $e($errors['terms'] ?? '') ?></div>
                </div>

                <div class="mb-3">
                    <div class="cf-turnstile" data-sitekey="<?= $e(TURNSTILE_SITE_KEY) ?>" data-appearance="interaction-only"></div>
                </div>

                <button type="submit" class="btn btn-warning rounded-pill px-4" id="checkout-submit">Поръчай с наложен платеж</button>
            </div>
        </form>

        <div class="offcanvas offcanvas-end" tabindex="-1" id="terms-panel" aria-labelledby="terms-title" style="--bs-offcanvas-width:min(100%, 720px);">
            <div class="offcanvas-header border-bottom">
                <h2 class="offcanvas-title h5" id="terms-title"><?= $e($termsPage['title'] ?? 'Условия и правила') ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Затвори"></button>
            </div>
            <div class="offcanvas-body page-text-content lh-base">
                <!-- Trusted HTML written in the WMS, the same as on the CMS page -->
                <?= $termsPage['text'] ?? '<p>Текстът не е достъпен в момента.</p>' ?>
            </div>
        </div>

        <script type="application/json" id="checkout-data"><?= json_encode(
            ['addresses' => $addresses, 'profiles' => $profiles],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT
        ) ?></script>
        <?php endif; ?>

    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<script>
(function () {
    var form = document.getElementById('checkout-form');
    if (!form) { return; }

    var data = JSON.parse(document.getElementById('checkout-data').textContent);
    var byId = function (id) { return document.getElementById(id); };

    // ---- invoice fields: a disabled fieldset is neither required nor sent ----
    function toggle(id, show) {
        byId(id).disabled = !show;
        byId(id).classList.toggle('d-none', !show);
    }
    function showInvoice() {
        var company = byId('billing-company').checked;
        toggle('invoice-fields', byId('invoice').checked);
        toggle('billing-person-fields', !company);
        toggle('billing-company-fields', company);
        toggle('billing-address-fields', !byId('billing_same').checked);
    }
    ['invoice', 'billing-person', 'billing-company', 'billing_same'].forEach(function (id) {
        byId(id).addEventListener('change', showInvoice);
    });

    // ---- saved addresses and invoice details of a customer: "Use this" fills the form ----
    function fill(row, prefix, fields) {
        fields.forEach(function (field) {
            byId(prefix + field).value = row ? (row[field] || '') : '';
        });
    }
    var addressFields = ['first_name', 'last_name', 'phone', 'city', 'postcode', 'address_line1', 'address_line2'];
    var billingFields = ['first_name', 'last_name', 'company_name', 'company_id', 'vat_number',
        'contact_person', 'city', 'postcode', 'address_line1', 'address_line2'];

    // Small blocks: the chosen one is green
    function wireCards(cardClass, useClass, selectedClass, onUse) {
        var cards = document.querySelectorAll(cardClass);
        cards.forEach(function (card) {
            card.querySelector(useClass).addEventListener('click', function (event) {
                event.preventDefault();
                onUse(card.getAttribute('data-index'));
                cards.forEach(function (other) {
                    var on = other === card;
                    other.classList.toggle('bg-success-subtle', on);
                    other.classList.toggle('border-success-subtle', on);
                    other.classList.toggle('bg-body-secondary', !on);
                    other.querySelector(useClass).classList.toggle('d-none', on);
                    other.querySelector(selectedClass).classList.toggle('d-none', !on);
                });
            });
        });
    }
    wireCards('.saved-address', '.js-use-address', '.js-address-selected', function (index) {
        fill(data.addresses[index], '', addressFields);
    });
    wireCards('.saved-billing', '.js-use-billing', '.js-billing-selected', function (index) {
        var row = data.profiles[index];
        fill(row, 'billing_', billingFields);
        byId(row.type === 'company' ? 'billing-company' : 'billing-person').checked = true;
        byId('billing_same').checked = false;
        showInvoice();
    });

    var emailConfirm = byId('email_confirm');
    if (emailConfirm) {
        emailConfirm.addEventListener('paste', function (event) { event.preventDefault(); });
    }

    // A second click must not send a second order
    form.addEventListener('submit', function () { byId('checkout-submit').disabled = true; });
    window.addEventListener('pageshow', function () { byId('checkout-submit').disabled = false; });

    showInvoice();
})();
</script>
JS;

require_once __DIR__ . '/footer.php';
