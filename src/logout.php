<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';

use Rashev\CommercePHP\Model\Customer;

Customer::setConnection($DBconnector);

Customer::logout();
unset($_SESSION['customer_display_name']);

header('Location: /');
exit();
