<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php';

use Rashev\CommercePHP\Model\Customer;
use Rashev\CommercePHP\Model\Wishlist_CC;

header('Content-Type: application/json; charset=UTF-8');

/** Sends the JSON answer and stops. */
function wishlist_reply_CC(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    wishlist_reply_CC(405, ['success' => false, 'message' => 'Методът не е позволен.']);
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    wishlist_reply_CC(403, [
        'success' => false,
        'message' => 'Сесията ви е изтекла. Заредете страницата отново и опитайте пак.',
    ]);
}

// Checked before setConnection() calls, which change the fetch mode of the shared PDO.
$productId = (int) ($_POST['product_id'] ?? 0);
$visible   = $productId > 0 && (new Item($DBconnector))->isItemVisible_CC($productId);

Customer::setConnection($DBconnector);

$customer = Customer::current();

if ($customer === null) {
    wishlist_reply_CC(401, [
        'success'        => false,
        'login_required' => true,
        'message'        => 'Любимите са само за регистрирани клиенти. Моля, влезте в профила си.',
    ]);
}

if (!$visible) {
    wishlist_reply_CC(404, ['success' => false, 'message' => 'Продуктът не е намерен.']);
}

$customerId = (int) $customer->getId();
$wishlist   = new Wishlist_CC($DBconnector);

// The list is created on the customer's first use.
if (!$wishlist->loadDefault_CC($customerId) && !$wishlist->create_CC($customerId)) {
    wishlist_reply_CC(500, ['success' => false, 'message' => 'Списъкът с любими не можа да бъде отворен.']);
}

$added = $wishlist->add($productId);

wishlist_reply_CC(200, [
    'success' => true,
    'message' => $added ? 'Добавено в Любими.' : 'Този продукт вече е в Любими.',
]);
