<?php
/**
 * Include at the top of EVERY page inside /admin (before any output):
 *   require __DIR__ . '/../includes/admin_check.php';
 * Only a logged-in admin gets through. Customers and visitors are redirected, so typing an admin URL does nothing for them.
 * Sets $currentAdmin and $pdo.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/admin_layout.php';
require_once __DIR__ . '/admin_actions.php';

if (!is_admin()) {
    if (is_customer()) {
        flash_set('bad', 'You do not have access to the admin area.');
        redirect('../dashboard.php');
    }
    flash_set('bad', 'Please log in with an admin account.');
    redirect('../login.php');
}

$pdo = db();
$st = $pdo->prepare('SELECT id, name, email FROM admins WHERE id = ? LIMIT 1');
$st->execute([(int) $_SESSION['admin_id']]);
$currentAdmin = $st->fetch() ?: null;
if (!$currentAdmin) {
    logout_user();
    session_start();
    redirect('../login.php');
}
auto_complete_bookings($pdo, true);
