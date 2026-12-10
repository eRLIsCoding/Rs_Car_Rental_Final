<?php
/** Step 2 of "Continue with Google": Google sends the visitor back here with a one-time code. */
require __DIR__ . '/includes/bootstrap.php';

function google_fail(string $message): void
{
    flash_set('bad', $message);
    redirect('login.php');
}

function google_http(string $url, ?array $post = null, ?string $bearer = null): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if ($bearer !== null) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $bearer]);
    }
    $body = curl_exec($ch);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    return is_array($data) ? $data : null;
}

if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
    google_fail('Google sign-in is not set up yet.');
}
$state = req_str($_GET, 'state');
if (!isset($_SESSION['google_state']) || !is_string($state) || !hash_equals($_SESSION['google_state'], $state)) {
    google_fail('Google sign-in could not be verified. Please try again.');
}
$next = safe_next($_SESSION['google_next'] ?? '');
unset($_SESSION['google_state'], $_SESSION['google_next']);

if (empty($_GET['code']) || !empty($_GET['error'])) {
    google_fail('Google sign-in was cancelled.');
}

$redirectUri = GOOGLE_REDIRECT_URI !== '' ? GOOGLE_REDIRECT_URI : app_url('google-callback.php');
$token = google_http('https://oauth2.googleapis.com/token', [
    'code'          => req_str($_GET, 'code'),
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => $redirectUri,
    'grant_type'    => 'authorization_code',
]);
if (!$token || empty($token['access_token'])) {
    google_fail('Could not complete Google sign-in. Check the Google settings and that PHP cURL can reach Google (see README.md).');
}
$profile = google_http('https://openidconnect.googleapis.com/v1/userinfo', null, $token['access_token']);
if (!$profile || empty($profile['email']) || empty($profile['sub']) || empty($profile['email_verified'])) {
    google_fail('Google did not return a verified email address.');
}

$email    = strtolower(trim($profile['email']));
$googleId = (string) $profile['sub'];
$fullname = trim((string) ($profile['name'] ?? '')) ?: strstr($email, '@', true);

$pdo = db();
$st = $pdo->prepare('SELECT id, full_name, email, google_id, is_active FROM users WHERE email = ? LIMIT 1');
$st->execute([$email]);
$user = $st->fetch();

if ($user) {
    if (!(int) $user['is_active']) {
        google_fail('This account has been deactivated. Please contact RS Car Rental.');
    }
    if (empty($user['google_id'])) {
        $pdo->prepare('UPDATE users SET google_id = ? WHERE id = ?')->execute([$googleId, $user['id']]);
    }
} else {
    // Google accounts start without documents: they upload ID / licence later from the profile page.
    $full  = mb_substr($fullname, 0, 120);
    $first = mb_substr((string) (explode(' ', $full)[0] ?? $full), 0, 60);
    $newId = rs_insert_user($pdo, ['first_name', 'full_name', 'email', 'password', 'google_id', 'verification_status'],
        [$first, $full, $email, null, $googleId, 'Unsubmitted']);
    $user = ['id' => $newId, 'full_name' => $full, 'email' => $email];
}

login_user($user, true);
redirect($next !== '' ? $next : 'dashboard.php');
