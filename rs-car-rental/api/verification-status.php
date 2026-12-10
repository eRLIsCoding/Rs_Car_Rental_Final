<?php
/**
 * Small JSON endpoint used by js/verify-watch.js so pages can show an administrator's decision straight away.
 * Returns only the logged-in customer's own status. Nothing is returned to visitors or admins.
 */
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!is_customer()) {
    http_response_code(401);
    echo json_encode(['error' => 'login_required']);
    exit;
}
$st = db()->prepare('SELECT verification_status, is_active FROM users WHERE id = ? LIMIT 1');
$st->execute([(int) $_SESSION['user_id']]);
$row = $st->fetch();
if (!$row || !(int) $row['is_active']) {
    http_response_code(401);
    echo json_encode(['error' => 'login_required']);
    exit;
}
echo json_encode([
    'status'   => $row['verification_status'],
    'label'    => verify_label($row['verification_status']),
    'can_book' => user_can_book(['is_active' => $row['is_active'], 'verification_status' => $row['verification_status']]),
]);
