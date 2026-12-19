<?php

declare(strict_types=1);

/**
 * JSON check used by the review form on item.php: is a public name free and valid?
 * Only for a logged-in customer who has no display name yet. Max 30 checks per minute per session.
 * Answer: {"ok": true|false, "message": "..."}
 */

require_once __DIR__ . '/settings17/incl.php'; // sets $DBconnector

use Rashev\CommercePHP\Model\Customer;

$answer = static function (int $status, bool $ok, string $message): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

Customer::setConnection($DBconnector);
$customer = Customer::current();
if ($customer === null) {
    $answer(403, false, 'Моля, влезте в профила си.');
}
if (trim($customer->getDisplayName()) !== '') {
    $answer(400, false, 'Вече имате публично име.');
}

// Simple throttle: 30 checks per minute per session
$now = time();
$window = $_SESSION['name_check_window'] ?? ['start' => $now, 'count' => 0];
if ($now - (int) $window['start'] >= 60) {
    $window = ['start' => $now, 'count' => 0];
}
if ((int) $window['count'] >= 30) {
    $answer(429, false, 'Твърде много проверки. Изчакайте минута.');
}
$window['count'] = (int) $window['count'] + 1;
$_SESSION['name_check_window'] = $window;

$error = Customer::validatePublicName_CC((string) ($_GET['name'] ?? ''));
if ($error !== null) {
    $answer(200, false, $error);
}

$answer(200, true, 'Името е свободно.');
