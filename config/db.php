<?php

/** Bump this when the database changes so open browser sessions re-check the schema on their next page load. */
define('RS_SCHEMA_VERSION', '3');
/**
 * The ONE place the database connection is created.
 * Every page calls db() - credentials live only in config/config.php.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../includes/schema.php';

/** First-run setup: runs database.sql (creates the database, tables, default admin and sample cars). */
function rs_install_database(): void
{
    $server = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=' . DB_CHARSET,
    DB_USER,
    DB_PASS,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $server->exec('USE `' . str_replace('`', '', DB_NAME) . '`');
    rs_run_schema($server, true);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
   $dsn = 'mysql:host=' . DB_HOST
     . ';port=' . DB_PORT
     . ';dbname=' . DB_NAME
     . ';charset=' . DB_CHARSET;
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements
    ];
    try {
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $first) {
            // Error 1049 = database does not exist yet: import database.sql automatically, then reconnect.
            if ((int) ($first->errorInfo[1] ?? 0) !== 1049) {
                throw $first;
            }
            rs_install_database();
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        }
        // Once per browser session: make sure the tables are the current version (upgrades an old database automatically).
        if (session_status() === PHP_SESSION_ACTIVE && ($_SESSION['rs_schema_ok'] ?? '') !== RS_SCHEMA_VERSION) {
            if (!rs_schema_current($pdo)) {
                rs_run_schema($pdo, true);
            }
            $_SESSION['rs_schema_ok'] = RS_SCHEMA_VERSION;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<!doctype html><meta charset="utf-8"><title>Database error</title>'
           . '<body style="font-family:system-ui,sans-serif;max-width:640px;margin:4rem auto;padding:0 1rem;color:#0f2a40">'
           . '<h1>We could not connect to the database</h1>'
           . '<p>Check that MySQL is running, that you imported <code>database.sql</code>, '
           . 'and that the settings in <code>config/config.php</code> are correct.</p>';
        if (defined('APP_DEBUG') && APP_DEBUG) {
            echo '<pre style="background:#f5f8fb;padding:1rem;border-radius:8px;white-space:pre-wrap">'
               . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>';
        }
        echo '</body>';
        exit;
    }
    return $pdo;
}
