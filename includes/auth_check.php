<?php
/**
 * Include on every page that needs a logged-in CUSTOMER (after bootstrap.php):
 *   require __DIR__ . '/includes/bootstrap.php';
 *   require __DIR__ . '/includes/auth_check.php';
 * Sets $currentUser (fresh row from MySQL, never includes the password) or redirects to login.php.
 * Admin accounts are sent to the Admin Dashboard; deactivated accounts are logged out.
 */
require_once __DIR__ . '/bootstrap.php';

if (is_admin()) {
    redirect('admin/index.php');
}

$currentUser = null;
if (is_customer()) {
    $st = db()->prepare(
        'SELECT id, user_code, first_name, full_name, birthday, email, phone, profile_picture, valid_id, valid_id_type,
                drivers_license, verification_status, rejection_reason, is_active, created_at
           FROM users WHERE id = ? LIMIT 1'
    );
    $st->execute([(int) $_SESSION['user_id']]);
    $currentUser = $st->fetch() ?: null;
}

if (!$currentUser || !(int) $currentUser['is_active']) {
    $wasDeactivated = $currentUser && !(int) $currentUser['is_active'];
    if (is_logged_in()) {
        logout_user();
        session_start();
    }
    if ($wasDeactivated) {
        flash_set('bad', 'Your account has been deactivated. Please contact RS Car Rental for help.');
    }
    $qs   = $_SERVER['QUERY_STRING'] ?? '';
    $next = basename($_SERVER['SCRIPT_NAME']) . ($qs !== '' ? '?' . $qs : '');
    $next = safe_next($next);
    redirect('login.php' . ($next !== '' ? '?next=' . urlencode($next) : ''));
}

// Keep the session copy in sync and tidy finished bookings.
$_SESSION['name']  = $currentUser['full_name'];
$_SESSION['email'] = $currentUser['email'];
auto_complete_bookings(db());
