<?php
require __DIR__ . '/includes/bootstrap.php';

// Logging out is a POST with a CSRF token (the "Log Out" buttons are small forms), so another
// website cannot log a visitor out by embedding a link or image.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    logout_user();
    session_start();                       // fresh, empty session just to carry the message
    flash_set('good', 'You have been logged out.');
    redirect('login.php');
}
redirect(is_logged_in() ? 'dashboard.php' : 'login.php');
