<?php
/** Step 1 of "Continue with Google": send the visitor to Google's consent screen. */
require __DIR__ . '/includes/bootstrap.php';

if (is_admin()) {
    redirect('admin/index.php');
}
if (is_customer()) {
    redirect('dashboard.php');
}
$next = safe_next(req_str($_GET, 'next'));

if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
    flash_set('bad', 'Google sign-in is not set up yet. Add your Google client ID and secret in config/config.php (see README.md).');
    redirect('login.php' . ($next !== '' ? '?next=' . urlencode($next) : ''));
}

$state = bin2hex(random_bytes(16));
$_SESSION['google_state'] = $state;
$_SESSION['google_next']  = $next;

$redirectUri = GOOGLE_REDIRECT_URI !== '' ? GOOGLE_REDIRECT_URI : app_url('google-callback.php');
redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => $redirectUri,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'prompt'        => 'select_account',
]));
