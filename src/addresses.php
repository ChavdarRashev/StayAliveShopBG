<?php

declare(strict_types=1);

/**
 * My Delivery Addresses (route /addresses): the delivery addresses of the logged-in customer (table
 * customer_addresses). The default address (light green) is the one that fills the delivery form of a new order.
 * A new address is made only by an order (checkout.php); here an address can be made the default one or hidden
 * (soft delete). Below them, only when there are any, "My Invoice Addresses" (table billing_profiles) with the
 * same two actions.
 */

require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php'; // header.php needs the Item class (the autoloader cannot find it)

use Rashev\CommercePHP\Model\BillingProfile_CC;
use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\CustomerAddress_CC;
use Rashev\CommercePHP\Model\ShippingCountry_CC;

Customer::setConnection($DBconnector);

$customer = Customer::current();
$book     = new CustomerAddress_CC($DBconnector);
$billingBook = new BillingProfile_CC($DBconnector);

// Make default / delete: plain POST, then redirect (works without JavaScript)
if ($customer !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId = (int) $customer->getId();
    $action     = (string) ($_POST['action'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['addresses_flash'] = ['danger', 'Заявката не можа да бъде проверена. Опитайте отново.'];
    } elseif (((string) ($_POST['kind'] ?? '')) === 'billing') {
        // Invoice address
        if ($billingBook->loadById_CC((int) ($_POST['profile_id'] ?? 0), $customerId)) {
            if ($action === 'default') {
                $billingBook->setAsDefault();
                $_SESSION['addresses_flash'] = ['success', 'Адресът по подразбиране за фактура е сменен.'];
            } elseif ($action === 'delete') {
                $billingBook->delete();
                $_SESSION['addresses_flash'] = ['success', 'Адресът за фактура е изтрит.'];
            }
        } else {
            $_SESSION['addresses_flash'] = ['danger', 'Адресът за фактура не е намерен.'];
        }
    } elseif ($book->loadById_CC((int) ($_POST['address_id'] ?? 0), $customerId)) {
        if ($action === 'default') {
            $book->setAsDefaultShipping();
            $_SESSION['addresses_flash'] = ['success', 'Адресът по подразбиране е сменен.'];
        } elseif ($action === 'delete') {
            $book->delete();
            $_SESSION['addresses_flash'] = ['success', 'Адресът е изтрит.'];
        }
    } else {
        $_SESSION['addresses_flash'] = ['danger', 'Адресът не е намерен.'];
    }

    header('Location: /addresses');
    exit();
}

$flash = $_SESSION['addresses_flash'] ?? null;
unset($_SESSION['addresses_flash']);

$addresses = $customer === null ? [] : $book->getByCustomer_CC((int) $customer->getId());
$profiles  = $customer === null ? [] : $billingBook->getByCustomer_CC((int) $customer->getId());

// Country names (only the countries we deliver to; the code is shown for any other)
$countryNames = [];
if ($addresses !== [] || $profiles !== []) {
    foreach ((new ShippingCountry_CC($DBconnector))->getActive_CC() as $country) {
        $countryNames[$country->getCode_CC()] = $country->getNameBg_CC();
    }
}

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$og_title       = 'My Delivery Addresses - StayAliveShop';
$og_type        = 'website';
$og_url         = '';
$og_img         = OG_IMAGE;
$og_description = 'Вашите адреси за доставка.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Моите адреси за доставка</li>
            </ol>
        </nav>

        <h1 class="h3 fw-semibold mb-3">Моите адреси за доставка</h1>

        <?php if ($flash !== null): ?>
        <div class="alert alert-<?= $e($flash[0]) ?>" role="status"><?= $e($flash[1]) ?></div>
        <?php endif; ?>

        <?php if ($customer === null): ?>
        <div class="border rounded-3 p-4 text-center">
            Адресите се виждат само от влезли клиенти.
            <div class="mt-2">
                <a href="/login" class="js-open-login">Влезте</a> или <a href="/register">създайте профил</a>.
            </div>
        </div>

        <?php elseif ($addresses === []): ?>
        <div class="border rounded-3 p-4 text-center text-secondary">
            Все още нямате запазени адреси. Адресът се запазва, когато направите поръчка.
            <div class="mt-2"><a href="/">Продължете с пазаруването</a></div>
        </div>

        <?php else: ?>
        <p class="text-secondary">
            С адреса в зеленото поле се попълва формата за доставка при следващата ви поръчка. Нов адрес се запазва,
            когато смените адреса в поръчка.
        </p>
        <div class="row g-3">
            <?php foreach ($addresses as $a): ?>
            <?php $isDefault = (int) $a['is_default_shipping'] === 1; ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="border rounded-3 p-3 h-100 d-flex flex-column<?= $isDefault ? ' bg-success-subtle border-success-subtle' : '' ?>">
                    <?php if ($isDefault): ?>
                    <div class="mb-2"><span class="badge text-bg-success">Основен адрес</span></div>
                    <?php endif; ?>
                    <address class="mb-3 flex-grow-1">
                        <strong><?= $e(trim($a['first_name'] . ' ' . $a['last_name'])) ?></strong><br>
                        <?= $e($a['address_line1']) ?><br>
                        <?php if ((string) $a['address_line2'] !== ''): ?><?= $e($a['address_line2']) ?><br><?php endif; ?>
                        <?= $e(trim($a['postcode'] . ' ' . $a['city'])) ?><br>
                        <?php if ((string) $a['region'] !== ''): ?><?= $e($a['region']) ?><br><?php endif; ?>
                        <?= $e($countryNames[$a['country_code']] ?? $a['country_code']) ?>
                        <?php if ((string) $a['phone'] !== ''): ?><br><?= $e($a['phone']) ?><?php endif; ?>
                    </address>
                    <form method="post" action="/addresses" class="d-flex flex-wrap gap-2">
                        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                        <input type="hidden" name="kind" value="delivery">
                        <input type="hidden" name="address_id" value="<?= (int) $a['id'] ?>">
                        <?php if (!$isDefault): ?>
                        <button type="submit" name="action" value="default" class="btn btn-sm btn-outline-success rounded-pill">
                            Направи основен
                        </button>
                        <?php endif; ?>
                        <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger rounded-pill js-delete-address">
                            Изтрий
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($customer !== null && $profiles !== []): ?>
        <h2 class="h3 fw-semibold mt-5 mb-3">Моите адреси за фактура</h2>
        <p class="text-secondary">
            С адреса в зеленото поле се попълват данните за фактура при следващата ви поръчка, когато поискате фактура.
            Нов адрес за фактура се запазва, когато смените данните за фактура в поръчка.
        </p>
        <div class="row g-3">
            <?php foreach ($profiles as $p): ?>
            <?php $isDefault = (int) $p['is_default'] === 1; $isCompany = $p['type'] === 'company'; ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="border rounded-3 p-3 h-100 d-flex flex-column<?= $isDefault ? ' bg-success-subtle border-success-subtle' : '' ?>">
                    <div class="mb-2">
                        <span class="badge text-bg-secondary"><?= $isCompany ? 'Фирма' : 'Физическо лице' ?></span>
                        <?php if ($isDefault): ?><span class="badge text-bg-success">Основен адрес за фактура</span><?php endif; ?>
                    </div>
                    <address class="mb-3 flex-grow-1">
                        <strong><?= $e($isCompany ? (string) $p['company_name'] : trim($p['first_name'] . ' ' . $p['last_name'])) ?></strong><br>
                        <?php if ($isCompany && (string) $p['company_id'] !== ''): ?>ЕИК: <?= $e($p['company_id']) ?><br><?php endif; ?>
                        <?php if ($isCompany && (string) $p['vat_number'] !== ''): ?>ДДС №: <?= $e($p['vat_number']) ?><br><?php endif; ?>
                        <?= $e($p['address_line1']) ?><br>
                        <?php if ((string) $p['address_line2'] !== ''): ?><?= $e($p['address_line2']) ?><br><?php endif; ?>
                        <?= $e(trim($p['postcode'] . ' ' . $p['city'])) ?><br>
                        <?php if ((string) $p['region'] !== ''): ?><?= $e($p['region']) ?><br><?php endif; ?>
                        <?= $e($countryNames[$p['country_code']] ?? $p['country_code']) ?>
                    </address>
                    <form method="post" action="/addresses" class="d-flex flex-wrap gap-2">
                        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                        <input type="hidden" name="kind" value="billing">
                        <input type="hidden" name="profile_id" value="<?= (int) $p['id'] ?>">
                        <?php if (!$isDefault): ?>
                        <button type="submit" name="action" value="default" class="btn btn-sm btn-outline-success rounded-pill">
                            Направи основен
                        </button>
                        <?php endif; ?>
                        <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger rounded-pill js-delete-address">
                            Изтрий
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>

</main>

<?php
$include_footer_js = <<<'JS'
<script>
// Ask before an address is deleted (the address is only hidden, but the buyer should not hide it by a mistake)
document.querySelectorAll('.js-delete-address').forEach(function (button) {
    button.addEventListener('click', function (event) {
        if (!window.confirm('Да изтрия ли този адрес?')) { event.preventDefault(); }
    });
});
</script>
JS;
require_once __DIR__ . '/footer.php';
