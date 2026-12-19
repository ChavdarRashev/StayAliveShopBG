<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/class/item.php';
require_once __DIR__ . '/cart_helpers_CC.php';

use Rashev\CommercePHP\Model\Cart_CC;
use Rashev\CommercePHP\Model\CartCookie_CC;
use Rashev\CommercePHP\Model\Customer;

header('Content-Type: application/json; charset=UTF-8');

/** Sends the JSON answer and stops. */
function cart_reply_CC(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cart_reply_CC(405, ['success' => false, 'message' => 'Методът не е позволен.']);
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    cart_reply_CC(403, [
        'success' => false,
        'message' => 'Сесията ви изтече. Презаредете страницата и опитайте отново.',
    ]);
}

$action    = (string) ($_POST['action'] ?? '');
$variantId = (int) ($_POST['variant_id'] ?? 0);
$quantity  = (int) ($_POST['quantity'] ?? 1);

if (!in_array($action, ['add', 'buynow', 'update', 'remove', 'clear'], true)) {
    cart_reply_CC(400, ['success' => false, 'message' => 'Непознато действие.']);
}

if ($action !== 'clear' && $variantId < 1) {
    cart_reply_CC(400, ['success' => false, 'message' => 'Продуктът не е намерен.']);
}

// Read before Customer::setConnection(), which changes the fetch mode of the shared PDO.
$variant = null;

if ($action === 'add' || $action === 'buynow') {
    if ($quantity < 1) {
        cart_reply_CC(422, ['success' => false, 'message' => 'Количеството трябва да е поне 1.']);
    }

    $variant = (new Item($DBconnector))->getCartVariants_CC([$variantId])[$variantId] ?? null;

    if ($variant === null) {
        cart_reply_CC(404, ['success' => false, 'message' => 'Този продукт не се предлага.']);
    }

    // An item on pre-order (a date today or later) is never put in the basket: it is bought alone.
    if ($action === 'add' && $variant['preorder_date'] !== null) {
        cart_reply_CC(409, [
            'success' => false,
            'message' => 'Продуктите за предварителна поръчка се купуват отделно. Използвайте бутона „Предварителна поръчка“.',
        ]);
    }

    // Only "in stock or not" is checked: the quantity is never compared with the stock here.
    // An item on pre-order may be ordered without stock.
    if ($variant['in_stock'] < 1 && $variant['preorder_date'] === null) {
        cart_reply_CC(409, ['success' => false, 'message' => 'Продуктът не е в наличност.']);
    }
}

// "Buy Now" / "Pre-order": ONE product goes straight to checkout, the basket is not touched.
// Only the variant and the quantity are kept in the session; checkout reads everything else from the database.
if ($action === 'buynow') {
    $_SESSION['buy_now'] = [
        'variant_id' => $variantId,
        'quantity'   => min($quantity, Cart_CC::MAX_QUANTITY),
    ];

    cart_reply_CC(200, ['success' => true, 'message' => '', 'redirect' => '/checkout?buy=1']);
}

Customer::setConnection($DBconnector);

$customer   = Customer::current();
$customerId = $customer === null ? null : (int) $customer->getId();

$cookie = new CartCookie_CC();
$cart   = new Cart_CC($DBconnector);
$token  = $cookie->readToken();
$loaded = $token !== null && $cart->loadByToken_CC($token);

if ($loaded && $customerId !== null && $cart->getCustomerId() !== $customerId) {
    // A logged-in Customer with a guest (or foreign) cart in the cookie: merge and renew the token.
    $newToken = $cookie->generateToken();

    if (!$cart->attachToCustomer_CC($customerId, $newToken)) {
        cart_reply_CC(500, ['success' => false, 'message' => 'Количката не можа да бъде отворена.']);
    }

    $token = $newToken;
} elseif (!$loaded && $customerId !== null && $cart->loadByCustomer_CC($customerId)) {
    // A logged-in Customer in a browser without the cookie: take his own cart.
    $newToken = $cookie->generateToken();

    if (!$cart->attachToCustomer_CC($customerId, $newToken)) {
        cart_reply_CC(500, ['success' => false, 'message' => 'Количката не можа да бъде отворена.']);
    }

    $token  = $newToken;
    $loaded = true;
}

if (!$loaded && $cart->getId() === null) {
    if ($action !== 'add') {
        cart_reply_CC(404, ['success' => false, 'message' => 'Количката е празна.', 'count' => 0, 'total' => '0.00']);
    }

    $token = $cookie->generateToken();

    if (!$cart->create_CC($token, $customerId)) {
        cart_reply_CC(500, ['success' => false, 'message' => 'Количката не можа да бъде създадена.']);
    }
}

$message = '';
$ok      = true;

switch ($action) {
    case 'add':
        $ok      = $cart->add($variantId, $quantity, $variant['price']);
        $message = $ok ? 'Добавено в количката.' : 'Продуктът не можа да бъде добавен.';
        break;

    case 'update':
        $ok      = $cart->setQuantity($variantId, $quantity);
        $message = $ok ? 'Количката е обновена.' : 'Продуктът не е намерен в количката.';
        break;

    case 'remove':
        $ok      = $cart->remove($variantId);
        $message = $ok ? 'Продуктът е премахнат.' : 'Продуктът не е намерен в количката.';
        break;

    case 'clear':
        $ok      = $cart->clear();
        $message = 'Количката ви е празна.';
        break;
}

// The cookie is sent again after every change: 90 days from the last change.
$cookie->send($token);

// The same numbers as the header counter (pieces and total of the available lines).
$summary = cart_summary_CC($DBconnector, $customerId);

cart_reply_CC($ok ? 200 : 404, [
    'success' => $ok,
    'message' => $message,
    'count'   => $summary['pieces'],
    'total'   => $summary['total'],
]);
