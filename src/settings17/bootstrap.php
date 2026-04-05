<?php
declare(strict_types=1);

/**
 * Bootstrap script — environment, error handling, and logging
 */

use Rashev\SystemLog\Logger;

//Autoload all project classes
//Classes must be in project name folder like APMP
//And register a object: contract = new \APMP\Contract($connector);
//Please read a "technical documentation.txt"
spl_autoload_register(function ($class) {

    // project-specific namespace prefix
    // $prefix = 'Foo\\Bar\\';

    $prefix = '';

    // base directory for the namespace prefix
    $base_dir =  '';
    //$base_dir = __DIR__ ;


    // does the class use the namespace prefix?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // no, move to the next registered autoloader
        return;
    }

    // get the relative class name
    $relative_class = substr($class, $len);

    // replace the namespace prefix with the base directory, replace namespace
    // separators with directory separators in the relative class name, append
    // with .php
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    // if the file exists, require it
    if (file_exists($file)) {
        require $file;
    }
});


//Autoload external classes in Vendor directory
spl_autoload_register(function ($class) {

    // project-specific namespace prefix
    // $prefix = 'Foo\\Bar\\';

    $prefix = '';



    // In this moment this script is in this folder /home/boltltd/www/www/WPS/admin/settings
    // But this script are include from another php script and is execute in "admin" folder
    //If script hierarchy is this:
    // root
    // |__admin/
    //     |__settings/incl.php
    // |__Vendor/
    //     |__Rashev/
    //           |__Common/Common.php

    // base directory for the namespace prefix
    $base_dir =  'Vendor/';


    // does the class use the namespace prefix?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // no, move to the next registered autoloader
        return;
    }

    // get the relative class name
    $relative_class = substr($class, $len);

    // replace the namespace prefix with the base directory, replace namespace
    // separators with directory separators in the relative class name, append
    // with .php
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    // if the file exists, require it
    if (file_exists($file)) {
        require $file;
    }
});



// 1) Manual fallback environment
$manualEnv = null; // e.g. 'dev' or 'prod'; leave null to skip
//$manualEnv = 'prod'; // e.g. 'dev' or 'prod'; leave null to skip


// 2) Determine environment (priority: defined → server → getenv → manual → prod)
if (!defined('APP_ENV')) {
    $env = $_SERVER['APP_ENV']
        ?? getenv('APP_ENV')
        ?? ($manualEnv ?? null)
        ?? 'prod';
    define('APP_ENV', $env);
}



// 3) DEBUG flag

if (!defined('DEBUG')) {
    define('DEBUG', APP_ENV === 'dev'); // DEBUG   become true if the environment (APP_ENV) is 'dev'
}




// 4) PHP error display/log configuration
ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('display_startup_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', '/var/log/php/errors.log');
error_reporting(E_ALL);

// 5) Error, Exception, and Shutdown Handlers
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    $message = "PHP Error [$errno]: $errstr in $errfile on line $errline";

    if (DEBUG) {
        showError('PHP Error', $message);
    }

    // Return true to prevent PHP’s default handler
    return true;
});

set_exception_handler(function (Throwable $e): void {
    $title   = 'Uncaught Exception: ' . get_class($e);
    $message = (string)$e;
    showError($title, $message, true);
});

register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error && ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
        $message = "PHP Fatal Error [{$error['type']}]: {$error['message']} in {$error['file']} on line {$error['line']}";

        showError('PHP Fatal Error', $message, true);
    }
});

// 6) Helper functions
function showError(string $title, string $message, bool $isFatal = false): void {

    http_response_code(500);

    if (DEBUG) {
        echo "<h2 style='color:#c00;'>$title</h2><pre>" .
            htmlspecialchars($message, ENT_QUOTES) .
            "</pre>";
    } else {

        // PROD mode:
        // 1) Log full technical info to file
        //    (adjust path and trusted proxies list as needed)

        $Logger = new Logger(LOG_FILE_PATH,TRUSTED_PROXIES); // or for TRUSTED_PROXIES ['203.0.113.10','203.0.113.11'] if you're behind known reverse proxy

        $log = $Logger ->error($message, "");

        $errorPage = dirname(__DIR__, 1) . '/error.html'; // One directories up from  /settings17

        if (is_file($errorPage)) {
            readfile($errorPage);
        } else {
            echo "<h1>Server Error</h1><p>Please try again later.</p>";
        }
    }

    if ($isFatal) {
        exit;
    }
}

function isDev(): bool  { return APP_ENV === 'dev'; }
function isProd(): bool { return APP_ENV === 'prod'; }
