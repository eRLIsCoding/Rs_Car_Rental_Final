<?php
/**
 * Loaded first by every page: config, timezone, database, helpers and the PHP session.
 */
if (defined('RS_BOOTSTRAPPED')) {
    return;
}
define('RS_BOOTSTRAPPED', true);

require_once __DIR__ . '/../config/config.php';
date_default_timezone_set(APP_TIMEZONE);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/uploads.php';

// ---- Session ---------------------------------------------------------------
// Own session name so this site never mixes with other projects on localhost (default is PHPSESSID).
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();                 // session.auto_start=1 would otherwise break the settings below
}
session_name('RSCARRENTAL');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', (string) (REMEMBER_DAYS * 86400));

$rsRemember = isset($_COOKIE['rs_remember']) && $_COOKIE['rs_remember'] === '1';
session_set_cookie_params([
    'lifetime' => $rsRemember ? REMEMBER_DAYS * 86400 : 0,   // 0 = until the browser is closed
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
