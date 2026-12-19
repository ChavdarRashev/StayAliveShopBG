<?php

declare(strict_types=1);

/**
 * POST handler of the review form on item.php (registered, logged-in customers only).
 *
 * - rating 1-5 is required, the text is optional;
 * - "only buyers" is decided by the system setting reviews_buyers_only (default: on);
 * - a new or edited review waits for approval in WMS (Стока -> Ревюта);
 * - the customer is sent back to the product page, to the anchor #customer-reviews.
 */

require_once __DIR__ . '/settings17/incl.php'; // sets $DBconnector

use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\Review;
use Rashev\CommercePHP\Model\SystemSetting_CC;

// Only a local path is accepted as the way back (no open redirect)
$back = (string) ($_POST['back'] ?? '/');
if (
    !str_starts_with($back, '/')
    || str_starts_with($back, '//')
    || str_contains($back, '\\')
    || preg_match('/[\x00-\x1F]/', $back) === 1
) {
    $back = '/';
}
$back = explode('#', $back, 2)[0];

$flash = static function (string $type, string $text) use ($back): never {
    $_SESSION['review_flash'] = ['type' => $type, 'text' => $text];
    header('Location: ' . $back . '#customer-reviews');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $back);
    exit;
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $flash('danger', 'Невалидна заявка. Опитайте отново.');
}

Customer::setConnection($DBconnector);
Review::setConnection($DBconnector);

$customer = Customer::current();
if ($customer === null) {
    $flash('danger', 'Моля, влезте в профила си, за да оцените този продукт.');
}

$customerId = (int) $customer->getId();
$productId = (int) ($_POST['product_id'] ?? 0);
$rating = (int) ($_POST['rating'] ?? 0);
$text = (string) ($_POST['text'] ?? '');

if ($productId <= 0) {
    $flash('danger', 'Продуктът не е намерен.');
}
if ($rating < 1 || $rating > 5) {
    $flash('danger', 'Моля, изберете оценка от 1 до 5 звезди.');
}

try {
    // First review: the customer chooses the public name that is shown with it
    if (trim($customer->getDisplayName()) === '') {
        $name = trim((string) ($_POST['display_name'] ?? ''));
        // Same check as the live check in review_name_check.php (format, reserved "Buyer-", taken)
        $nameError = Customer::validatePublicName_CC($name);
        if ($nameError !== null) {
            $flash('danger', $nameError);
        }
        $customer->changeDisplayName($name);
    }

    $buyersOnly = SystemSetting_CC::reviewsBuyersOnly_CC($DBconnector);
    $existing = Review::findByCustomerProduct_CC($customerId, $productId);

    if ($existing !== null) {
        if (!$existing->isVisible()) {
            $flash('danger', 'Това ревю вече не може да се редактира.');
        }
        $existing->update($rating, $text);
        $flash('success', 'Благодарим! Промененото ви ревю ще се покаже след одобрение.');
    }

    Review::create($customerId, $productId, $rating, $text, null, $buyersOnly);
    $flash('success', 'Благодарим! Ревюто ви ще се покаже след одобрение.');
} catch (InvalidArgumentException | RuntimeException $e) {
    $flash('danger', $e->getMessage());
} catch (PDOException $e) {
    error_log('review_save.php: ' . $e->getMessage());
    $flash('danger', 'Ревюто не можа да бъде записано. Опитайте отново по-късно.');
}
