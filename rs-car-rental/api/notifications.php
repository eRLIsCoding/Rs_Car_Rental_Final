<?php
/**
 * Marks the logged-in customer's notifications as read. Called when the navbar bell is opened.
 * Only the customer's own notifications are changed.
 */
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!is_customer()) {
    http_response_code(401);
    echo json_encode(['error' => 'login_required']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    http_response_code(403);
    echo json_encode(['error' => 'bad_request']);
    exit;
}
db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
    ->execute([(int) $_SESSION['user_id']]);
echo json_encode(['ok' => true]);
