<?php
/**
 * Small helpers shared by all pages.
 */

// ---- Compatibility: works even when PHP's mbstring extension is not enabled -------
if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $encoding = null) { return preg_match_all('/./su', (string) $s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null, $encoding = null)
    {
        preg_match_all('/./su', (string) $s, $m);
        return implode('', array_slice($m[0], $start, $length));
    }
}

/** Read a request value as a trimmed string. Arrays (e.g. ?from[]=x) become '' instead of crashing. */
function req_str(array $source, string $key, string $default = ''): string
{
    $v = $source[$key] ?? $default;
    return is_scalar($v) ? trim((string) $v) : $default;
}

// ---- Output / formatting -----------------------------------------------------
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function peso($amount): string
{
    $amount = (float) $amount;
    $decimals = (abs($amount - round($amount)) < 0.005) ? 0 : 2;
    return '₱' . number_format($amount, $decimals);
}

function fmt_date(string $ymd): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d ? $d->format('M j, Y') : $ymd;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $forwardedProto = strtolower(
        trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])
    );

    return $forwardedProto === 'https';
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/** Only allow redirects to a local "page.php?query" - never to another website. */
function safe_next(?string $path): string
{
    $path = (string) $path;
    if ($path !== '' && preg_match('/^[a-z0-9_-]+\.php(\?[A-Za-z0-9=&_%.\-]*)?$/', $path)) {
        return $path;
    }
    return '';
}

/** Absolute URL of a page inside this app (works when the site lives in a sub-folder like /rs-car-rental/). */
function app_url(string $page): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/' . ltrim($page, '/');
}

// ---- Flash messages ------------------------------------------------------------
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $cls = $f['type'] === 'good' ? 'good' : 'bad';
    return '<div class="flash ' . $cls . '" role="status">' . e($f['message']) . '</div>';
}

// ---- CSRF ----------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

// ---- Login state / roles -------------------------------------------------------------
// $_SESSION['role'] is 'customer' or 'admin'. Customers keep their id in user_id, admins in admin_id.
function is_logged_in(): bool
{
    return !empty($_SESSION['role']) && (!empty($_SESSION['user_id']) || !empty($_SESSION['admin_id']));
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin' && !empty($_SESSION['admin_id']);
}

function is_customer(): bool
{
    return ($_SESSION['role'] ?? '') === 'customer' && !empty($_SESSION['user_id']);
}

function remember_cookies(bool $remember): void
{
    $secure = is_https();
    if ($remember) {
        $expires = time() + REMEMBER_DAYS * 86400;
        setcookie('rs_remember', '1', ['expires' => $expires, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        setcookie(session_name(), session_id(), ['expires' => $expires, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    } else {
        setcookie('rs_remember', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    }
}

function login_user(array $user, bool $remember): void
{
    session_regenerate_id(true);               // prevents session fixation
    $_SESSION = [];                            // never carry admin data into a customer session
    $_SESSION['role']    = 'customer';
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['name']    = $user['full_name'];
    $_SESSION['email']   = $user['email'];
    remember_cookies($remember);
}

function login_admin(array $admin, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['role']     = 'admin';
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['name']     = $admin['name'];
    $_SESSION['email']    = $admin['email'];
    remember_cookies($remember);
}

function logout_user(): void
{
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    setcookie('rs_remember', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}

// ---- Settings (GCash details etc.) ---------------------------------------------------------
function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $r) {
            $cache[$r['setting_key']] = $r['setting_value'];
        }
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = settings_all();
    return array_key_exists($key, $all) ? (string) $all[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    $st = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $st->execute([$key, $value]);
    settings_all(true);
}

// ---- Notifications (shown on the customer dashboard) ------------------------------------------
function notify(int $userId, string $message, ?string $link = null): void
{
    $st = db()->prepare('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)');
    $st->execute([$userId, mb_substr($message, 0, 255), $link]);
}

// ---- People ----------------------------------------------------------------------------------
function calc_age(?string $birthday): ?int
{
    $b = $birthday ? parse_ymd($birthday) : null;
    if (!$b) {
        return null;
    }
    return (int) $b->diff(new DateTimeImmutable('today'))->y;
}

function fmt_datetime(?string $ts): string
{
    if (!$ts) {
        return '—';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $ts);
    return $d ? $d->format('M j, Y g:i A') : $ts;
}

function first_name_of(array $u): string
{
    $f = trim((string) ($u['first_name'] ?? ''));
    return $f !== '' ? $f : (string) (explode(' ', trim((string) ($u['full_name'] ?? '')))[0] ?? '');
}

/** URL of a user's profile picture (served by file.php, only to that user and admins) or '' when none. $prefix = '../' inside /admin. */
function profile_pic_url(array $u, string $prefix = ''): string
{
    if (empty($u['profile_picture'])) {
        return '';
    }
    return $prefix . 'file.php?t=profile&u=' . (int) $u['id'] . '&v=' . substr(md5((string) $u['profile_picture']), 0, 8);
}

function avatar_html(array $u, string $prefix = '', string $cls = ''): string
{
    $url = profile_pic_url($u, $prefix);
    $cls = trim('avatar ' . $cls);
    if ($url !== '') {
        return '<img class="' . e($cls) . '" src="' . e($url) . '" alt="">';
    }
    $initial = mb_substr(first_name_of($u) !== '' ? first_name_of($u) : '?', 0, 1);
    return '<span class="' . e($cls) . ' avatar-ph" aria-hidden="true">' . e(strtoupper($initial)) . '</span>';
}

const ID_TYPES = ['Passport', 'PhilSys National ID', 'UMID', 'SSS ID', 'PhilHealth ID', 'Postal ID', "Voter's ID", 'PRC ID', 'TIN ID', 'Other government ID'];

// ---- Cars / ratings / badges ----------------------------------------------------------
function render_stars($rating): string
{
    $r   = max(0.0, min(5.0, (float) $rating));
    $pct = round($r / 5 * 100, 1);
    return '<span class="rating" title="' . e(number_format($r, 1)) . ' out of 5">'
         . '<span class="stars" style="--r:' . $pct . '%" aria-hidden="true">★★★★★</span> '
         . '<b>' . e(number_format($r, 1)) . '</b><span class="sr"> out of 5</span></span>';
}

function availability_badge(string $availability): string
{
    $cls = ['Available' => 'ok', 'Reserved' => 'warn', 'Unavailable' => 'off'][$availability] ?? 'off';
    return '<span class="badge badge-' . $cls . '">' . e($availability) . '</span>';
}

function car_image_tag(string $image, string $alt, bool $lazy = true, string $prefix = ''): string
{
    return '<img src="' . e($prefix) . 'images/' . e($image) . '" alt="' . e($alt) . '"' . ($lazy ? ' loading="lazy"' : '')
         . ' onerror="this.onerror=null;this.src=\'' . e($prefix) . 'images/placeholder.svg\'">';
}

function find_car(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM cars WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

// ---- Dates, prices and availability ------------------------------------------------------
function parse_ymd(string $s): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $d : null;
}

/**
 * Server-side validation of a rental period. Returns [errors, days].
 * days = return date minus pick-up date (Nov 20 -> Nov 23 = 3 days), minimum 1.
 */
function validate_rental_dates(string $pickup, string $return): array
{
    $errors = [];
    $days   = 0;
    $p = parse_ymd($pickup);
    $r = parse_ymd($return);
    if (!$p) {
        $errors['pickup_date'] = 'Choose a valid pick-up date.';
    }
    if (!$r) {
        $errors['return_date'] = 'Choose a valid return date.';
    }
    if (!$errors) {
        $today = new DateTimeImmutable('today');
        if ($p < $today) {
            $errors['pickup_date'] = 'The pick-up date cannot be in the past.';
        } elseif ($r <= $p) {
            $errors['return_date'] = 'The return date must be after the pick-up date.';
        } else {
            $days = (int) $p->diff($r)->days;
            if ($days > MAX_RENTAL_DAYS) {
                $errors['return_date'] = 'The longest rental is ' . MAX_RENTAL_DAYS . ' days.';
                $days = 0;
            }
        }
    }
    return [$errors, $days];
}

/** Trip areas the customer can choose; each maps to the car column that holds its minimum charge. */
const TRIP_AREAS = ['Within city' => 'min_price_city', 'Outside city' => 'min_price_outside'];

/** Minimum charge for one rental of this car in the given trip area (0 = no minimum). */
function minimum_charge_for(string $area, array $car): float
{
    $key = TRIP_AREAS[$area] ?? null;
    return $key === null ? 0.0 : max(0.0, (float) ($car[$key] ?? 0));
}

/**
 * Total price of a rental: the daily price x days, but never less than the trip area's minimum charge.
 */
function rental_total($pricePerDay, int $days, float $minimum = 0.0): float
{
    return round(max((float) $pricePerDay * $days, $minimum), 2);
}

/**
 * Is the car already booked (Pending/Confirmed) in a way that overlaps these dates?
 * The return day is also the next pick-up day, so it may be shared. $excludeId ignores one booking (used when an admin confirms it).
 */
function car_has_conflict(PDO $pdo, int $carId, string $start, string $end, int $excludeId = 0): bool
{
    $st = $pdo->prepare(
        "SELECT 1 FROM bookings
          WHERE car_id = ? AND booking_status IN ('Pending','Confirmed') AND id <> ?
            AND start_date < ? AND end_date > ?
          LIMIT 1"
    );
    $st->execute([$carId, $excludeId, $end, $start]);
    return (bool) $st->fetchColumn();
}

/** IDs of cars that are booked during the given period. */
function busy_car_ids(PDO $pdo, string $start, string $end): array
{
    $st = $pdo->prepare(
        "SELECT DISTINCT car_id FROM bookings
          WHERE booking_status IN ('Pending','Confirmed') AND start_date < ? AND end_date > ?"
    );
    $st->execute([$end, $start]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Confirmed bookings whose return date has passed become Completed (throttled to once an hour per session unless forced). */
function auto_complete_bookings(PDO $pdo, bool $force = false): void
{
    $last = (int) ($_SESSION['rs_autocomplete'] ?? 0);
    if (!$force && time() - $last < 3600) {
        return;
    }
    $st = $pdo->prepare("UPDATE bookings SET booking_status = 'Completed' WHERE booking_status = 'Confirmed' AND end_date < ?");
    $st->execute([date('Y-m-d')]);
    $_SESSION['rs_autocomplete'] = time();
}

/** GCash down payment for a booking total (percentage set by the admin in Settings). */
function down_payment_for(float $total): float
{
    $pct = (float) setting('downpayment_percent', '30');
    $pct = max(1.0, min(100.0, $pct));
    return round($total * $pct / 100, 2);
}

/** A rental is complete once it is marked Completed and its return date has passed. Only then may the customer rate the car. */
function rental_is_complete(array $b): bool
{
    return ($b['booking_status'] ?? '') === 'Completed' && ($b['end_date'] ?? '9999-12-31') < date('Y-m-d');
}

/** Recalculate cars.rating from the reviews table. */
function refresh_car_rating(PDO $pdo, int $carId): void
{
    $st = $pdo->prepare('SELECT AVG(rating) FROM reviews WHERE car_id = ?');
    $st->execute([$carId]);
    $avg = $st->fetchColumn();
    if ($avg !== null && $avg !== false) {
        $pdo->prepare('UPDATE cars SET rating = ? WHERE id = ?')->execute([round((float) $avg, 1), $carId]);
    }
}

// ---- Bookings -------------------------------------------------------------------------------
function user_bookings(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare(
        'SELECT b.*, c.car_name, c.brand, c.category, c.image
           FROM bookings b JOIN cars c ON c.id = b.car_id
          WHERE b.user_id = ?
          ORDER BY b.start_date DESC, b.id DESC'
    );
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** Status label shown to people (kept as a function so every page uses the same wording). */
function booking_display_status(array $b): string
{
    return (string) $b['booking_status'];
}

function booking_is_upcoming(array $b): bool
{
    return in_array($b['booking_status'], ['Pending', 'Confirmed'], true) && $b['end_date'] >= date('Y-m-d');
}

function booking_can_cancel(array $b): bool
{
    return in_array($b['booking_status'], ['Pending', 'Confirmed'], true) && $b['start_date'] >= date('Y-m-d');
}

function status_badge(string $status): string
{
    $cls = ['Confirmed' => 'ok', 'Pending' => 'warn', 'Completed' => 'info', 'Cancelled' => 'off'][$status] ?? 'off';
    return '<span class="badge badge-' . $cls . '">' . e($status) . '</span>';
}

/** Payment badge. For Onsite bookings an approved payment simply means "Paid onsite". */
function payment_badge(string $status, string $method = 'GCash'): string
{
    $cls   = ['Approved' => 'ok', 'Pending' => 'warn', 'Rejected' => 'off', 'Unpaid' => 'mute'][$status] ?? 'mute';
    $label = $status;
    if ($status === 'Approved' && $method === 'Onsite') {
        $label = 'Paid onsite';
    } elseif ($status === 'Unpaid' && $method === 'Onsite') {
        $label = 'Unpaid (pay onsite)';
    } elseif ($status === 'Pending') {
        $label = 'Payment pending';
    }
    return '<span class="badge badge-' . $cls . '">' . e($label) . '</span>';
}

/**
 * Verification status. The database stores 'Verified' (kept so existing data stays valid); people see it as 'Approved'.
 * Stored values: Unsubmitted | Pending | Verified | Rejected.
 */
function verify_label(string $status): string
{
    return ['Unsubmitted' => 'Not submitted', 'Pending' => 'Pending', 'Verified' => 'Approved', 'Rejected' => 'Rejected'][$status] ?? $status;
}

function verify_badge(string $status): string
{
    $cls = ['Verified' => 'ok', 'Pending' => 'warn', 'Rejected' => 'off', 'Unsubmitted' => 'mute'][$status] ?? 'mute';
    return '<span class="badge badge-' . $cls . '">' . e(verify_label($status)) . '</span>';
}

/**
 * THE booking rule: only an active account that an administrator has approved may book a car.
 * Used by booking.php (page + submit). Never trust a flag from the browser.
 */
function user_can_book(?array $u): bool
{
    return $u !== null
        && (int) ($u['is_active'] ?? 1) === 1
        && ($u['verification_status'] ?? '') === 'Verified';
}

/** Status message + badge shown on the dashboard, profile and verification pages. */
function verification_status_notice(array $u): string
{
    $vs     = (string) ($u['verification_status'] ?? 'Unsubmitted');
    $reason = trim((string) ($u['rejection_reason'] ?? ''));
    $status = '<b>Verification status:</b> ' . verify_badge($vs) . ' ';
    switch ($vs) {
        case 'Verified':
            return '<div class="notice good">' . $status . 'Your account is approved. You can book any available car.</div>';
        case 'Pending':
            return '<div class="notice warn">' . $status . 'An administrator is reviewing your personal information and documents. You can book as soon as you are approved.</div>';
        case 'Rejected':
            return '<div class="notice bad">' . $status . ($reason !== '' ? 'Reason: ' . e($reason) . ' ' : '')
                 . '<a href="profile.php#verification">Update your details and resubmit your documents</a>.</div>';
        default:
            return '<div class="notice warn">' . $status . 'Your account is not verified yet. <a href="profile.php#verification">Complete your verification</a>. Administrator approval is required before you can book a car.</div>';
    }
}

/** Temporary display name created at sign-up (from the part of the email before the @), replaced when the customer submits their details. */
function placeholder_name_from_email(string $email): string
{
    $local = preg_replace('/[^\p{L}\p{N}]+/u', ' ', explode('@', $email)[0]);
    $local = trim(mb_substr(trim((string) $local), 0, 40));
    return $local !== '' ? ucwords($local) : 'Customer';
}

/** Customer-facing explanation of the booking + payment state. */
function booking_next_step(array $b): string
{
    if ($b['booking_status'] === 'Cancelled') {
        return 'This booking was cancelled.' . (!empty($b['admin_note']) ? ' Reason: ' . $b['admin_note'] : '');
    }
    if ($b['booking_status'] === 'Completed') {
        return 'Rental completed. Thank you for choosing RS Car Rental!';
    }
    if ($b['payment_method'] === 'GCash') {
        switch ($b['payment_status']) {
            case 'Unpaid':   return 'Send the GCash down payment and upload your proof of payment so we can confirm your booking. You will be notified once it is confirmed.';
            case 'Pending':  return 'We received your proof of payment. An admin will verify it shortly, and you will be notified once your booking is confirmed.';
            case 'Rejected': return 'Your payment proof was rejected' . (!empty($b['admin_note']) ? ' (' . $b['admin_note'] . ')' : '') . '. Please upload a new, clear proof.';
            case 'Approved': return $b['booking_status'] === 'Confirmed' ? 'Payment verified and booking confirmed. See you at pick-up!' : 'Payment verified. Waiting for final confirmation.';
        }
    }
    if ($b['booking_status'] === 'Pending') {
        return 'Waiting for admin confirmation. You will be notified once it is confirmed. You will pay at the rental location.';
    }
    return 'Booking confirmed. Please pay at the rental location on pick-up.';
}

/** Flat icon paths (24 x 24) and colours used for notifications. */
const NOTIF_ICON_PATHS = [
    'ok'   => 'M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z',
    'bad'  => 'M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z',
    'pay'  => 'M20 7H4a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zm0 10H4v-6h16zM4 5h16v1H4z',
    'book' => 'M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 15H5V9h14z',
    'star' => 'M12 17.3 18.2 21l-1.6-7 5.4-4.7-7.1-.6L12 2 9.1 8.7l-7.1.6 5.4 4.7-1.6 7z',
    'info' => 'M11 17h2v-6h-2zm1-15C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 18c-4.4 0-8-3.6-8-8s3.6-8 8-8 8 3.6 8 8-3.6 8-8 8zM11 9h2V7h-2z',
];

/** Picks the icon type for a notification from its message. */
function notif_type(string $message): string
{
    $m = strtolower($message);
    if (preg_match('/reject|cancel|declin|revok|not approved/', $m)) { return 'bad'; }
    if (preg_match('/\brate|rating|review/', $m)) { return 'star'; }
    if (preg_match('/payment|proof|gcash|down payment/', $m)) { return 'pay'; }
    if (preg_match('/booking|rental|booked|confirm|return|pick-up/', $m)) { return 'book'; }
    if (preg_match('/approv|verified|accepted|thank you/', $m)) { return 'ok'; }
    return 'info';
}

/** The flat icon badge for one notification. */
function notif_icon(string $message): string
{
    $t = notif_type($message);
    return '<span class="nicon nicon-' . $t . '" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="' . NOTIF_ICON_PATHS[$t] . '"/></svg></span>';
}

