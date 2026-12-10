<?php
require __DIR__ . '/../includes/admin_check.php';
admin_handle_booking_post($pdo, (int) $currentAdmin['id'], 'bookings.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));

$q       = mb_substr(req_str($_GET, 'q'), 0, 60);
$status  = req_str($_GET, 'status');
$payment = req_str($_GET, 'payment');
$method  = req_str($_GET, 'method');
$carF    = (int) ($_GET['car'] ?? 0);
$from    = req_str($_GET, 'from');
$to      = req_str($_GET, 'to');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$per     = 20;

$where = []; $params = [];
if ($q !== '') {
    $l = '%' . like_escape($q) . '%';
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR c.car_name LIKE ? OR b.id = ?)';
    array_push($params, $l, $l, $l, $l, ctype_digit($q) ? (int) $q : 0);
}
if (in_array($status, ['Pending', 'Confirmed', 'Cancelled', 'Completed'], true)) { $where[] = 'b.booking_status = ?'; $params[] = $status; } else { $status = ''; }
if (in_array($payment, ['Unpaid', 'Pending', 'Approved', 'Rejected'], true)) { $where[] = 'b.payment_status = ?'; $params[] = $payment; } else { $payment = ''; }
if (in_array($method, ['GCash', 'Onsite'], true)) { $where[] = 'b.payment_method = ?'; $params[] = $method; } else { $method = ''; }
if ($carF > 0) { $where[] = 'b.car_id = ?'; $params[] = $carF; }
// date filter: bookings overlapping the chosen period
if (parse_ymd($from)) { $where[] = 'b.end_date >= ?'; $params[] = $from; } else { $from = ''; }
if (parse_ymd($to))   { $where[] = 'b.start_date <= ?'; $params[] = $to; } else { $to = ''; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$base = ' FROM bookings b JOIN users u ON u.id = b.user_id JOIN cars c ON c.id = b.car_id' . $w;

$cnt = $pdo->prepare('SELECT COUNT(*)' . $base);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page  = min($page, $pages);
$st = $pdo->prepare('SELECT b.*, u.full_name, u.email, u.phone, c.car_name' . $base . ' ORDER BY b.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute($params);
$rows = $st->fetchAll();
$cars = $pdo->query('SELECT id, car_name FROM cars ORDER BY car_name')->fetchAll();
$keep = ['q' => $q, 'status' => $status, 'payment' => $payment, 'method' => $method, 'car' => $carF ?: '', 'from' => $from, 'to' => $to];

admin_header('Manage Bookings', 'bookings');
?>
<form class="toolbar" method="get">
  <div class="field grow"><label for="q">Search</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Customer, email, phone, car or booking #"></div>
  <div class="field"><label for="status">Booking status</label><select id="status" name="status"><option value="">All</option><?php foreach (['Pending', 'Confirmed', 'Cancelled', 'Completed'] as $s): ?><option<?= $status === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="payment">Payment</label><select id="payment" name="payment"><option value="">All</option><?php foreach (['Unpaid', 'Pending', 'Approved', 'Rejected'] as $s): ?><option<?= $payment === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="method">Method</label><select id="method" name="method"><option value="">All</option><option<?= $method === 'GCash' ? ' selected' : '' ?>>GCash</option><option<?= $method === 'Onsite' ? ' selected' : '' ?>>Onsite</option></select></div>
  <div class="field"><label for="car">Car</label><select id="car" name="car"><option value="0">All cars</option><?php foreach ($cars as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $carF === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['car_name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="from">From date</label><input id="from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="to">To date</label><input id="to" name="to" type="date" value="<?= e($to) ?>"></div>
  <button class="btn btn-chrome btn-sm" type="submit">Filter</button><a class="btn btn-ghost btn-sm" href="bookings.php">Reset</a>
</form>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>Customer</th><th>Car</th><th>Dates</th><th class="num">Total</th><th>Booking</th><th>Payment</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $b): ?>
  <tr>
    <td><?= (int) $b['id'] ?></td>
    <td><b><?= e($b['full_name']) ?></b><br><small class="muted"><?= e($b['email']) ?><?= $b['phone'] ? ' · ' . e($b['phone']) : '' ?></small></td>
    <td><?= e($b['car_name']) ?></td>
    <td class="nowrap"><?= e(fmt_date($b['start_date'])) ?> – <?= e(fmt_date($b['end_date'])) ?><br><small class="muted"><?= (int) $b['total_days'] ?> day<?= (int) $b['total_days'] === 1 ? '' : 's' ?></small></td>
    <td class="num"><?= e(peso($b['total_price'])) ?></td>
    <td><?= status_badge($b['booking_status']) ?></td>
    <td><?= payment_badge($b['payment_status'], $b['payment_method']) ?><br><small class="muted"><?= e($b['payment_method']) ?></small></td>
    <td class="acts"><a class="btn btn-ghost btn-xs" href="booking-view.php?id=<?= (int) $b['id'] ?>">View</a><?= admin_booking_buttons($b) ?></td>
  </tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" class="empty-row">No bookings match your filters.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="pager"><span><?= $total ?> booking<?= $total === 1 ? '' : 's' ?></span>
  <?php for ($p = 1; $p <= $pages; $p++): ?><?= $p === $page ? '<span class="cur">' . $p . '</span>' : '<a href="' . e(admin_url('bookings.php', $keep + ['page' => $p])) . '">' . $p . '</a>' ?><?php endfor; ?></div>
<?php admin_footer(); ?>
