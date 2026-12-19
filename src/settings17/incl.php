<?php
if(session_id() == '') {  // session isn't started. session_id() is php function returns the session id for the current session or the empty string ("") if there is no current session (no current session id exists)
    session_set_cookie_params([
        'lifetime' => 0,                                                          // Cookie expires when browser closes; app timeout is handled via $_SESSION['CREATED']
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',     // HTTPS only in production
        'httponly' => true,                                                        // Not accessible via JavaScript
        'samesite' => 'Lax',                                                       // Not Strict: the buyer returns from a payment page (cross-site redirect) and must keep the session
    ]);
    session_start();
}
//echo ("SESSION['id'] 1 - ".$_SESSION['id']."<br />");



//Load all db settings parameters
require_once __DIR__ . "/incfp.php"; //All system critical variables
require_once __DIR__ . "/shipping_config.php"; //Delivery price, free delivery limit and cut-off hour
//Load all global parameters
require_once __DIR__ . "/bootstrap.php"; //Load classes, Exeption, log and error management



use Rashev\Database\DatabaseConnector;
use Rashev\SystemLog\Logger;


//На дадено време сесията изтича.
//http://stackoverflow.com/questions/520237/how-do-i-expire-a-php-session-after-30-minutes


if (isset($_SESSION['CREATED']) && (time() - $_SESSION['CREATED'] > SESSION_EXPIRED_TIME)) {
    // session started more than SESSION_EXPIRED_TIME ago — reset it
    session_regenerate_id(true);    // change session ID for the current session and invalidate old session ID
    session_unset();
    session_destroy();
    setcookie("PHPSESSID", "", 1); // http://stackoverflow.com/questions/8641929/session-destroy-not-unsetting-the-session-id
}

$_SESSION['CREATED'] = time();  // Още време и се удължава сесията (винаги, дори след reset по-горе)

//DB connect — винаги, независимо дали сесията е била изтекла или не.

$DB = new DatabaseConnector(DB_HOST, DB_NAME, DB_USER, DB_PASS);
$DBconnector = $DB->getConnector();
if ($DBconnector === null) {
    showError ("DB connection failed.", $DB->getErrorMessage(), true);
    exit();
}

//End of DB connect



?>
