<?php
/**
 * Created by PhpStorm.
 * User: rashev
 * Date: 4/14/2018
 * Time: 12:24 PM
 */

//
// Main DB parameters
//

define('DB_HOST', 'localhost');
define('DB_NAME', 'stayaliveshopint');
define('DB_USER', 'SAint_admin');
define('DB_PASS', '5tniUsNXfN3iZL7-');

//Project parameters
define('SALT_LENGTH', 7);
define('SESSION_EXPIRED_TIME', 3600); //Секунди на продължителността на сесията



//
// Main system parameters
//

//Time now
$date_now=date("Y-m-d G:i:s");
$date_now_day=date("Y-m-d");


//$upOne = dirname($_SERVER['DOCUMENT_ROOT'], 1); //Едно ниво над root

$upOne = $_SERVER['DOCUMENT_ROOT'];
$upOne = $upOne."";
$file_name=date("Y.m.d");   //Всеки ден има нов log файл с име на датата без файлово разрешение



//Променлива ако сайта е зад Cloudflare или Nginx reverse proxy за да работи правилно определянето IP адреса на посетителя
define('TRUSTED_PROXIES', []); // empty array = no trusted proxies
/*
$GLOBALS['TRUSTED_PROXIES'] = [
    // Example: if your site is behind Cloudflare or another proxy, add them here:
    // '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
    // or single IPs like '192.0.2.10'
];
*/

// Directory where log files are stored
$logDir = dirname(__DIR__, 1) . '/dnevnik13public'; // or any absolute path, e.g. /home/boltltd/www/www/WPS/logs
// Ensure the directory exists (optional)

if (!is_dir($logDir)) {
    mkdir($logDir, 0755, true);
}
// Build file name with current date
$today = date('Y-m-d'); // e.g. 2025-11-03
$logFileName = "$today.php";
// Define the full path
define('LOG_FILE_PATH', $logDir . '/' . $logFileName);

define('APP_ENV', 'dev'); //  'dev' or 'prod'

define('SITE_LANG', 'bg'); // 'bg' or 'en' — controls which language columns are used site-wide


// Pagination — number of items displayed per page across all listing pages
define('ITEMS_PER_PAGE', 24);

define('OG_TITLE', 'StayAliveShop. Online survivor shop - Knives, survival tools, clothing, light, food');
define('OG_TYPE', 'website');
define('OG_URL', 'https://staylaiveshop.eu/');
define('OG_IMAGE', 'https://stayaliveshop.eu/StayAlive.svg');
define('OG_IMAGE_ALT', 'StayAliveShop logo');
define('OG_DESCRIPTION', 'StayAliveShop is an online store for premium knives, survival gear, outdoor equipment and tactical tools, offering carefully selected products for camping, bushcraft, hunting and everyday carry.');




?>