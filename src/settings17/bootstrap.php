<?php

declare(strict_types=1);

/**
 * Bootstrap script — environment, autoload, error handling, and logging
 */

use Rashev\SystemLog\Logger;


/* ============================================================
 * APPLICATION PATHS
 * ============================================================ */

/**
 * Този файл се намира например в:
 *
 * /home/boltltd/www/www/WPS/admin/settings/incl.php
 *
 * Следователно:
 *
 * __DIR__
 * /home/boltltd/www/www/WPS/admin/settings
 *
 * dirname(__DIR__)
 * /home/boltltd/www/www/WPS/admin
 */
if (!defined('ADMIN_ROOT')) {
    define('ADMIN_ROOT', dirname(__DIR__));
}


//echo (dirname(__DIR__));   // /www/domains/stayaliveshop.eu/htdocs/stayaliveshop.eu

/**
 * Основна Vendor директория.
 */
if (!defined('VENDOR_ROOT')) {
    define('VENDOR_ROOT', ADMIN_ROOT . '/Vendor');
}

// Composer is NOT used. All classes are loaded by the map below.
// 'Rashev\CommercePHP\' (the commerce-php package) lives under
// Vendor/Rashev/commerce-php/src/... — same layout on local and production.
// 'Rashev\SupportDesk\' (the support-desk-php package) lives under
// Vendor/Rashev/support-desk-php/src/...
// 'ZxcvbnPhp\' is the bjeavons/zxcvbn-php library, copied in manually
// (requires the PHP mbstring extension).
// 'PHPMailer\PHPMailer\' is phpmailer/phpmailer (v7.1.1), copied in manually.
$autoloadMap = [
    'ZxcvbnPhp\\'            => VENDOR_ROOT . '/bjeavons/zxcvbn-php/src/',
    'PHPMailer\\PHPMailer\\' => VENDOR_ROOT . '/phpmailer/phpmailer/src/',
    'Rashev\\CommercePHP\\'  => VENDOR_ROOT . '/Rashev/commerce-php/src/',
    'Rashev\\SupportDesk\\'  => VENDOR_ROOT . '/Rashev/support-desk-php/src/',
    'Rashev\\'               => VENDOR_ROOT . '/Rashev/',
    ''                        => ADMIN_ROOT . '/',
];

spl_autoload_register(function (string $class) use ($autoloadMap): void {

    foreach ($autoloadMap as $prefix => $baseDir) {

        if ($prefix !== '') {
            $len = strlen($prefix);

            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }

            $relativeClass = substr($class, $len);
        } else {
            $relativeClass = $class;
        }

        $file =
            $baseDir
            . str_replace('\\', '/', $relativeClass)
            . '.php';

        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});


/* ============================================================
 * ENVIRONMENT
 * ============================================================ */

/**
 * Manual fallback environment.
 *
 * Example:
 *
 * 'dev'
 * 'prod'
 *
 * Leave null to skip.
 */
$manualEnv = null;

//$manualEnv = 'dev';
//$manualEnv = 'prod';


/**
 * Determine environment.
 *
 * Priority:
 *
 * 1. Existing APP_ENV constant
 * 2. $_SERVER['APP_ENV']
 * 3. getenv('APP_ENV')
 * 4. manual fallback
 * 5. prod
 */
if (!defined('APP_ENV')) {

    $env =
        $_SERVER['APP_ENV']
        ?? getenv('APP_ENV')
        ?? ($manualEnv ?? null)
        ?? 'prod';

    define('APP_ENV', $env);
}


/* ============================================================
 * DEBUG FLAG
 * ============================================================ */

/**
 * DEBUG става true, когато APP_ENV === 'dev'.
 */
if (!defined('DEBUG')) {
    define('DEBUG', APP_ENV === 'dev');
}


/* ============================================================
 * PHP ERROR DISPLAY / LOG CONFIGURATION
 * ============================================================ */

ini_set(
    'display_errors',
    DEBUG ? '1' : '0'
);

ini_set(
    'display_startup_errors',
    DEBUG ? '1' : '0'
);

ini_set(
    'log_errors',
    '1'
);

ini_set(
    'error_log',
    '/var/log/php/errors.log'
);

error_reporting(E_ALL);


/* ============================================================
 * ERROR HANDLER
 * ============================================================ */

set_error_handler(
    function (
        int $errno,
        string $errstr,
        string $errfile,
        int $errline
    ): bool {

        $message =
            "PHP Error [$errno]: "
            . $errstr
            . " in "
            . $errfile
            . " on line "
            . $errline;

        if (DEBUG) {
            showError(
                'PHP Error',
                $message
            );
        }

        /**
         * Return true to prevent PHP's default handler.
         */
        return true;
    }
);


/* ============================================================
 * EXCEPTION HANDLER
 * ============================================================ */

set_exception_handler(
    function (Throwable $e): void {

        $title =
            'Uncaught Exception: '
            . get_class($e);

        $message = (string)$e;

        showError(
            $title,
            $message,
            true
        );
    }
);


/* ============================================================
 * SHUTDOWN / FATAL ERROR HANDLER
 * ============================================================ */

register_shutdown_function(
    function (): void {

        $error = error_get_last();

        if (
            $error
            && (
                $error['type']
                & (
                    E_ERROR
                    | E_PARSE
                    | E_CORE_ERROR
                    | E_COMPILE_ERROR
                )
            )
        ) {

            $message =
                "PHP Fatal Error [{$error['type']}]: "
                . "{$error['message']} "
                . "in {$error['file']} "
                . "on line {$error['line']}";

            showError(
                'PHP Fatal Error',
                $message,
                true
            );
        }
    }
);


/* ============================================================
 * HELPER FUNCTIONS
 * ============================================================ */

/**
 * Display or log application error.
 */
function showError(
    string $title,
    string $message,
    bool $isFatal = false
): void {

    http_response_code(500);

    /**
     * Development mode:
     *
     * Show technical information.
     */
    if (DEBUG) {

        echo
            "<h2 style='color:#c00;'>"
            . htmlspecialchars(
                $title,
                ENT_QUOTES
            )
            . "</h2><pre>"
            . htmlspecialchars(
                $message,
                ENT_QUOTES
            )
            . "</pre>";

    } else {

        /**
         * Production mode:
         *
         * Log full technical information.
         */
        $Logger = new Logger(
            LOG_FILE_PATH,
            TRUSTED_PROXIES
        );

        $log = $Logger->error(
            $message,
            ""
        );

        /**
         * error.html е в:
         *
         * /admin/error.html
         */
        $errorPage =
            ADMIN_ROOT
            . '/error.html';

        if (is_file($errorPage)) {

            readfile($errorPage);

        } else {

            echo
                "<h1>Server Error</h1>"
                . "<p>Please try again later.</p>";
        }
    }

    if ($isFatal) {
        exit;
    }
}


/**
 * Returns true in development environment.
 */
function isDev(): bool
{
    return APP_ENV === 'dev';
}


/**
 * Returns true in production environment.
 */
function isProd(): bool
{
    return APP_ENV === 'prod';
}


/* ============================================================
 * CSRF PROTECTION
 * ============================================================ */

/**
 * Returns the current session's CSRF token, generating one on first use.
 * Requires an active session (settings17/incl.php starts one before this
 * file is ever reachable from a public page).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}


/**
 * Verifies a submitted CSRF token against the one stored in the session.
 * Constant-time comparison via hash_equals() to avoid timing side-channels.
 */
function csrf_verify(?string $submittedToken): bool
{
    if (!is_string($submittedToken) || $submittedToken === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}


/**
 * Persistent per-IP limit of customer login attempts, shared by login.php and
 * login_ajax.php. Counts every attempt. Returns false when the limit is exceeded.
 */
function login_attempt_allowed_CC(PDO $pdo): bool
{
    $maxAttempts   = 20;
    $windowSeconds = 900; // 15 minutes

    return \Rashev\SupportDesk\Model\RateLimit_CC::hit_CC(
        $pdo,
        'login:ip:' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        $maxAttempts,
        $windowSeconds
    );
}


/* ============================================================
 * CLOUDFLARE TURNSTILE (anti-bot CAPTCHA)
 * ============================================================ */

/**
 * Verifies a Turnstile response token against Cloudflare's siteverify API.
 * Fails closed: any network error, timeout, or missing/empty token is
 * treated as a failed verification (returns false), not a free pass.
 */
function turnstile_verify(string $token, string $remoteIp): bool
{
    if ($token === '') {
        return false;
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'secret'   => TURNSTILE_SECRET_KEY,
            'response' => $token,
            'remoteip' => $remoteIp,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
    ]);

    $response   = curl_exec($ch);
    $curlFailed = $response === false;
    curl_close($ch);

    if ($curlFailed) {
        return false;
    }

    $result = json_decode((string)$response, true);

    return is_array($result) && ($result['success'] ?? false) === true;
}
