<?php
require __DIR__ . '/../includes/admin_check.php';

$n = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();
$tiles = [
    ['Pending bookings',     $n("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Pending'"), 'bookings.php?status=Pending', true],
    ['Payments to review',   $n("SELECT COUNT(*) FROM bookings WHERE payment_status = 'Pending' AND booking_status IN ('Pending','Confirmed')"), 'bookings.php?payment=Pending', true],
    ['Users to verify',      $n("SELECT COUNT(*) FROM users WHERE verification_status = 'Pending'"), 'verification.php?status=Pending', true],
    ['Registered cars',      $n('SELECT COUNT(*) FROM cars'), 'cars.php', false],
    ['Total users',          $n('SELECT COUNT(*) FROM users'), 'users.php', false],
    ['Total bookings',       $n('SELECT COUNT(*) FROM bookings'), 'bookings.php', false],
];
$recent = $pdo->query(
    'SELECT b.id, b.start_date, b.end_date, b.total_price, b.booking_status, b.payment_status, b.payment_method, c.car_name, u.full_name
       FROM bookings b JOIN cars c ON c.id = b.car_id JOIN users u ON u.id = b.user_id
      ORDER BY b.id DESC LIMIT 8'
)->fetchAll();

admin_header('Admin Dashboard', 'index');
?>
<p class="muted" style="margin-top:-.8rem">Welcome back, <?= e($currentAdmin['name']) ?>. Here is what needs your attention.</p>
<div class="tiles">
  <?php foreach ($tiles as [$label, $count, $href, $hot]): ?>
    <a class="tile-s<?= $hot && $count > 0 ? ' hot' : '' ?>" href="<?= e($href) ?>"><small><?= e($label) ?></small><b><?= $count ?></b></a>
  <?php endforeach; ?>
</div>
<div class="act-row" style="margin:0 0 .5rem">
  <a class="btn btn-chrome" href="car-form.php">Add Car</a><a class="btn btn-ghost" href="bookings.php">Manage Bookings</a>
  <a class="btn btn-ghost" href="calendar.php">Booking Calendar</a><a class="btn btn-ghost" href="analytics.php">View Analytics</a>
</div>
<h2>Latest bookings</h2>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>Customer</th><th>Car</th><th>Dates</th><th>Status</th><th>Payment</th><th class="num">Total</th><th></th></tr></thead><tbody>
<?php foreach ($recent as $b): ?>
  <tr><td><?= (int) $b['id'] ?></td><td><?= e($b['full_name']) ?></td><td><?= e($b['car_name']) ?></td><td class="nowrap"><?= e(fmt_date($b['start_date'])) ?> – <?= e(fmt_date($b['end_date'])) ?></td>
    <td><?= status_badge($b['booking_status']) ?></td><td><?= payment_badge($b['payment_status'], $b['payment_method']) ?></td><td class="num"><?= e(peso($b['total_price'])) ?></td>
    <td class="acts"><a class="btn btn-ghost btn-xs" href="booking-view.php?id=<?= (int) $b['id'] ?>">View</a></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="8" class="empty-row">No bookings yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php admin_footer(); ?>
