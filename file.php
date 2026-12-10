<?php
/**
 * Private file viewer for uploaded documents.
 *   file.php?t=profile&u=USER_ID    profile picture
 *   file.php?t=id&u=USER_ID         valid ID
 *   file.php?t=license&u=USER_ID    driver's license
 *   file.php?t=proof&b=BOOKING_ID   latest payment proof of a booking
 *   file.php?t=proof&p=PAYMENT_ID   one specific payment proof
 * Allowed: admins (everything) and the customer who owns the file. Nobody else.
 * The file name is always read from the database - never from the request.
 */
require __DIR__ . '/includes/bootstrap.php';

function file_deny(int $code = 403): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $code === 404 ? 'File not found.' : 'You do not have access to this file.';
    exit;
}

if (!is_logged_in()) {
    file_deny(403);
}
$admin = is_admin();
$me    = is_customer() ? (int) $_SESSION['user_id'] : 0;
$type  = req_str($_GET, 't');
$pdo   = db();
$kind  = '';
$name  = null;

if (in_array($type, ['profile', 'id', 'license'], true)) {
    $uid = (int) ($_GET['u'] ?? 0);
    if ($uid <= 0) {
        file_deny(404);
    }
    if (!$admin && $uid !== $me) {
        file_deny(403);                      // customers can only open their OWN documents
    }
    $col = ['profile' => 'profile_picture', 'id' => 'valid_id', 'license' => 'drivers_license'][$type];
    $st  = $pdo->prepare("SELECT `$col` FROM users WHERE id = ? LIMIT 1");
    $st->execute([$uid]);
    $name = $st->fetchColumn() ?: null;
    $kind = $type;
} elseif ($type === 'proof') {
    if (!empty($_GET['p'])) {
        $st = $pdo->prepare('SELECT p.proof AS f, b.user_id FROM payments p JOIN bookings b ON b.id = p.booking_id WHERE p.id = ? LIMIT 1');
        $st->execute([(int) $_GET['p']]);
    } else {
        $st = $pdo->prepare('SELECT payment_proof AS f, user_id FROM bookings WHERE id = ? LIMIT 1');
        $st->execute([(int) ($_GET['b'] ?? 0)]);
    }
    $row = $st->fetch();
    if (!$row) {
        file_deny(404);
    }
    if (!$admin && (int) $row['user_id'] !== $me) {
        file_deny(403);
    }
    $name = $row['f'] ?: null;
    $kind = 'proof';
} else {
    file_deny(404);
}

if (!$name || !preg_match('/^[A-Za-z0-9._-]+$/', (string) $name)) {
    file_deny(404);
}
$path = upload_dir($kind) . '/' . $name;
if (!is_file($path)) {
    file_deny(404);
}
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
session_write_close();                       // do not hold the session lock while streaming
header('Content-Type: ' . upload_mime($ext));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="document.' . $ext . '"');
header('Cache-Control: private, max-age=300');
readfile($path);
