<?php
if(session_id() == '') {  // session isn't started. session_id() is php function returns the session id for the current session or the empty string ("") if there is no current session (no current session id exists)
    session_start();
}
//echo ("SESSION['id'] 1 - ".$_SESSION['id']."<br />");



//Load all db settings parameters
require_once "settings17/incfp.php"; //All system critical variables
//Load all global parameters
require_once "settings17/bootstrap.php"; //Load classes, Exeption, log and error management



use Rashev\Database\DatabaseConnector;
use Rashev\SystemLog\Logger;


//На дадено време сесията изтича.
//http://stackoverflow.com/questions/520237/how-do-i-expire-a-php-session-after-30-minutes


if (isset($_SESSION['CREATED']) && (time() - $_SESSION['CREATED'] > SESSION_EXPIRED_TIME)) {
    // session started more than 10 minutes ago
    session_regenerate_id(true);    // change session ID for the current session and invalidate old session ID
    session_unset();
    session_destroy();
    setcookie("PHPSESSID", "", 1); // http://stackoverflow.com/questions/8641929/session-destroy-not-unsetting-the-session-id

   // echo ("SESSION['CREATED'] 1 - ".$_SESSION['CREATED']."<br />");
}
else
{
    $_SESSION['CREATED']=time();  // Още време и се удължава сесията

    //DB connect

    $DB = new DatabaseConnector(DB_HOST, DB_NAME, DB_USER, DB_PASS);
    $DBconnector = $DB->getConnector();
    if ($DBconnector === null) {
        showError ("DB connection failed.", $DB->getErrorMessage(), true);
        exit();
    }

    //End of DB connect

}



?>
