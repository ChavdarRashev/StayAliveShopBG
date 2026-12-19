<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/cart_helpers_CC.php';

use Rashev\CommercePHP\Model\Customer;

header('Content-Type: application/json; charset=UTF-8');

Customer::setConnection($DBconnector);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Методът не е позволен.']);
    exit();
}

if (!login_attempt_allowed_CC($DBconnector)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Твърде много опити за вход. Опитайте отново след 15 минути.',
    ]);
    exit();
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Сесията ви изтече. Презаредете страницата и опитайте отново.',
    ]);
    exit();
}

$email = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');

// Customer::login() already collapses every failure case (wrong password,
// locked, inactive, unverified email) into the same null return and applies
// timing-equalization internally — anti-enumeration, no extra logic needed here.
$customer = Customer::login($email, $password);

if ($customer === null) {
    echo json_encode(['success' => false, 'message' => 'Грешен имейл или парола.']);
    exit();
}

$name = $customer->getDisplayName();

if ($name === '') {
    $name = $customer->getEmail();
}

// Lightweight display-only cache so header.php can render the name on every
// page without a DB round trip (Customer::isLoggedIn()/current() both hit
// the database on every call). Not used for any authorization decision.
$_SESSION['customer_display_name'] = $name;

// Merge the guest cart into the customer's cart (cookie is sent before any output).
cart_merge_after_login_CC($DBconnector, (int) $customer->getId());

// The page is not reloaded after an AJAX login: the answer carries the numbers for the header counter.
$cartSummary = cart_summary_CC($DBconnector, (int) $customer->getId());

echo json_encode([
    'success'    => true,
    'name'       => $name,
    'cart_count' => $cartSummary['pieces'],
    'cart_total' => $cartSummary['total'],
]);
