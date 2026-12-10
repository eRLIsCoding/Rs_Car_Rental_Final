<?php
/**
 * JSON list of the dates a car is NOT available (used by the booking calendars).
 *   api/availability.php?car=ID
 * Only dates are returned - no customer information.
 */
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$pdo = db();
$car = find_car($pdo, (int) ($_GET['car'] ?? 0));
if (!$car) {
    http_response_code(404);
    echo json_encode(['error' => 'Car not found']);
    exit;
}
$st = $pdo->prepare(
    "SELECT start_date, end_date FROM bookings
      WHERE car_id = ? AND booking_status IN ('Pending','Confirmed') AND end_date >= ?
      ORDER BY start_date"
);
$st->execute([(int) $car['id'], date('Y-m-d')]);
$booked = [];
foreach ($st->fetchAll() as $r) {
    $booked[] = ['start' => $r['start_date'], 'end' => $r['end_date']];
}
echo json_encode([
    'car'          => ['id' => (int) $car['id'], 'name' => $car['car_name'], 'price' => (float) $car['price_per_day'], 'availability' => $car['availability']],
    'bookable'     => $car['availability'] === 'Available',
    'booked'       => $booked,
    'today'        => date('Y-m-d'),
    'maxDays'      => (int) MAX_RENTAL_DAYS,
], JSON_UNESCAPED_UNICODE);
