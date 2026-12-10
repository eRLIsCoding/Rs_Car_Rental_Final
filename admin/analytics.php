<?php
require __DIR__ . '/../includes/admin_check.php';

$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$totalUsers    = (int) $one('SELECT COUNT(*) FROM users');
$totalCars     = (int) $one('SELECT COUNT(*) FROM cars');
$totalBookings = (int) $one('SELECT COUNT(*) FROM bookings');
$byStatus = ['Pending' => 0, 'Confirmed' => 0, 'Cancelled' => 0, 'Completed' => 0];
foreach ($pdo->query('SELECT booking_status, COUNT(*) c FROM bookings GROUP BY booking_status')->fetchAll() as $r) { $byStatus[$r['booking_status']] = (int) $r['c']; }

// Revenue = total price of COMPLETED rentals. Expected = Confirmed (upcoming / running) rentals.
$revenue  = (float) $one("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE booking_status = 'Completed'");
$expected = (float) $one("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE booking_status = 'Confirmed'");
// Pending payments = active bookings whose payment is not approved yet.
$pendRow  = $pdo->query("SELECT COUNT(*) c, COALESCE(SUM(total_price),0) s FROM bookings WHERE booking_status IN ('Pending','Confirmed') AND payment_status <> 'Approved'")->fetch();
$toReview = (int) $one("SELECT COUNT(*) FROM bookings WHERE payment_status = 'Pending' AND booking_status IN ('Pending','Confirmed')");

$topCars = $pdo->query("SELECT c.car_name, COUNT(*) n FROM bookings b JOIN cars c ON c.id = b.car_id WHERE b.booking_status <> 'Cancelled' GROUP BY c.id, c.car_name ORDER BY n DESC, c.car_name LIMIT 6")->fetchAll(PDO::FETCH_KEY_PAIR);
$topUsers = $pdo->query("SELECT u.full_name, COUNT(*) n FROM bookings b JOIN users u ON u.id = b.user_id WHERE b.booking_status <> 'Cancelled' GROUP BY u.id, u.full_name ORDER BY n DESC, u.full_name LIMIT 6")->fetchAll(PDO::FETCH_KEY_PAIR);

// last 6 months (by pick-up month)
$months = [];
for ($i = 5; $i >= 0; $i--) { $months[date('Y-m', strtotime("first day of -$i month"))] = ['n' => 0, 'rev' => 0.0]; }
$mr = $pdo->prepare("SELECT DATE_FORMAT(start_date, '%Y-%m') ym, COUNT(*) n, COALESCE(SUM(CASE WHEN booking_status = 'Completed' THEN total_price ELSE 0 END),0) rev
                       FROM bookings WHERE booking_status <> 'Cancelled' AND start_date >= ? GROUP BY ym");
$mr->execute([array_key_first($months) . '-01']);
foreach ($mr->fetchAll() as $r) { if (isset($months[$r['ym']])) { $months[$r['ym']] = ['n' => (int) $r['n'], 'rev' => (float) $r['rev']]; } }
$maxN = max(1, max(array_column($months, 'n')));
$maxR = max(1, max(array_column($months, 'rev')));

$ver = ['Unsubmitted' => 0, 'Pending' => 0, 'Verified' => 0, 'Rejected' => 0];
foreach ($pdo->query('SELECT verification_status s, COUNT(*) c FROM users GROUP BY verification_status')->fetchAll() as $r) { $ver[$r['s']] = (int) $r['c']; }
$colors = ['Pending' => '#f2a900', 'Confirmed' => '#17703b', 'Cancelled' => '#b42318', 'Completed' => '#0a6fb5'];

admin_header('Analytics', 'analytics');
?>
<div class="tiles">
  <div class="tile-s"><small>Total users</small><b><?= $totalUsers ?></b></div>
  <div class="tile-s"><small>Registered cars</small><b><?= $totalCars ?></b></div>
  <div class="tile-s"><small>Total bookings</small><b><?= $totalBookings ?></b></div>
  <div class="tile-s blue"><small>Total revenue (completed)</small><b><?= e(peso($revenue)) ?></b></div>
  <div class="tile-s"><small>Confirmed, not yet completed</small><b><?= e(peso($expected)) ?></b></div>
  <div class="tile-s hot"><small>Pending payments</small><b><?= e(peso((float) $pendRow['s'])) ?></b><small><?= (int) $pendRow['c'] ?> booking(s) · <?= $toReview ?> proof(s) to review</small></div>
</div>
<div class="tiles">
  <?php foreach ($byStatus as $s => $n): ?><a class="tile-s" href="bookings.php?status=<?= e($s) ?>" style="border-left:5px solid <?= e($colors[$s]) ?>"><small><?= e($s) ?> bookings</small><b><?= $n ?></b></a><?php endforeach; ?>
</div>
<div class="cols-2">
  <div class="panel"><h2>Bookings by status</h2>
    <?php $tot = max(1, array_sum($byStatus)); ?><div class="stack" aria-hidden="true"><?php foreach ($byStatus as $s => $n): ?><i style="width:<?= round($n / $tot * 100, 2) ?>%;background:<?= e($colors[$s]) ?>"></i><?php endforeach; ?></div>
    <?= bar_chart($byStatus) ?>
  </div>
  <div class="panel"><h2>Bookings per month <small class="muted">(by pick-up date, excl. cancelled)</small></h2>
    <div class="vbars"><?php foreach ($months as $ym => $d): ?><div class="vbar"><em><?= $d['n'] ?></em><i style="height:<?= max(2, round($d['n'] / $maxN * 150)) ?>px"></i><span><?= e(date('M', strtotime($ym . '-01'))) ?></span></div><?php endforeach; ?></div>
  </div>
  <div class="panel"><h2>Revenue per month <small class="muted">(completed rentals)</small></h2>
    <div class="vbars"><?php foreach ($months as $ym => $d): ?><div class="vbar alt"><em><?= $d['rev'] > 0 ? e('₱' . number_format($d['rev'] / 1000, 1) . 'k') : '0' ?></em><i style="height:<?= max(2, round($d['rev'] / $maxR * 150)) ?>px"></i><span><?= e(date('M', strtotime($ym . '-01'))) ?></span></div><?php endforeach; ?></div>
  </div>
  <div class="panel"><h2>User verification</h2><?= bar_chart(['Approved' => $ver['Verified'], 'Pending' => $ver['Pending'], 'Rejected' => $ver['Rejected'], 'Not submitted' => $ver['Unsubmitted']]) ?></div>
  <div class="panel"><h2>Most booked cars</h2><?= bar_chart($topCars, fn($v) => $v . ' booking' . ($v == 1 ? '' : 's')) ?></div>
  <div class="panel"><h2>Most active customers</h2><?= bar_chart($topUsers, fn($v) => $v . ' booking' . ($v == 1 ? '' : 's')) ?></div>
</div>
<p class="muted small" style="margin-top:1rem">All numbers are read live from MySQL. Revenue counts the total price of bookings marked <b>Completed</b>. Pending payments are active bookings whose payment is not yet approved.</p>
<?php admin_footer(); ?>
