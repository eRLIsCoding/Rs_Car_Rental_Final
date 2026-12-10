<?php
require __DIR__ . '/../includes/admin_check.php';
$id = (int) ($_GET['id'] ?? $_POST['booking_id'] ?? 0);
admin_handle_booking_post($pdo, (int) $currentAdmin['id'], 'booking-view.php?id=' . $id);

$st = $pdo->prepare(
    'SELECT b.*, c.car_name, c.brand, c.image, c.price_per_day AS car_price, u.id AS uid, u.full_name, u.first_name, u.email, u.phone, u.birthday, u.verification_status, u.profile_picture
       FROM bookings b JOIN cars c ON c.id = b.car_id JOIN users u ON u.id = b.user_id WHERE b.id = ? LIMIT 1'
);
$st->execute([$id]);
$b = $st->fetch();
if (!$b) {
    flash_set('bad', 'Booking not found.');
    redirect('bookings.php');
}
$pay = $pdo->prepare('SELECT p.*, a.name AS admin_name FROM payments p LEFT JOIN admins a ON a.id = p.reviewed_by WHERE p.booking_id = ? ORDER BY p.id DESC');
$pay->execute([$id]);
$payments = $pay->fetchAll();

$cf = $pdo->prepare("SELECT id, start_date, end_date, booking_status FROM bookings WHERE car_id = ? AND id <> ? AND booking_status IN ('Pending','Confirmed') AND start_date < ? AND end_date > ?");
$cf->execute([(int) $b['car_id'], $id, $b['end_date'], $b['start_date']]);
$conflicts = in_array($b['booking_status'], ['Pending', 'Confirmed'], true) ? $cf->fetchAll() : [];

$userRow = ['id' => $b['uid'], 'first_name' => $b['first_name'], 'full_name' => $b['full_name'], 'profile_picture' => $b['profile_picture']];
admin_header('Booking #' . $id, 'bookings');
?>
<p><a class="lnk" href="bookings.php">← All bookings</a></p>
<?php if ($conflicts): ?><div class="notice bad"><b>Double-booking warning:</b> this booking overlaps booking<?php foreach ($conflicts as $c): ?> <a href="booking-view.php?id=<?= (int) $c['id'] ?>">#<?= (int) $c['id'] ?></a> (<?= e(fmt_date($c['start_date'])) ?> – <?= e(fmt_date($c['end_date'])) ?>)<?php endforeach; ?> for the same car. Cancel one of them.</div><?php endif; ?>
<div class="cols-2">
  <div class="panel"><h2>Rental</h2>
    <dl class="kv">
      <div><dt>Car</dt><dd><?= e($b['car_name']) ?></dd></div><div><dt>Booking status</dt><dd><?= status_badge($b['booking_status']) ?></dd></div>
      <div><dt>Pick-up</dt><dd><?= e(fmt_date($b['start_date'])) ?></dd></div><div><dt>Return</dt><dd><?= e(fmt_date($b['end_date'])) ?></dd></div>
      <div><dt>Days</dt><dd><?= (int) $b['total_days'] ?></dd></div><div><dt>Rate</dt><dd><?= e(peso($b['price_per_day'])) ?> / day</dd></div>
      <div><dt>Total price</dt><dd><?= e(peso($b['total_price'])) ?></dd></div><div><dt>Submitted</dt><dd><?= e(fmt_datetime($b['created_at'])) ?></dd></div>
      <?php if ($b['admin_note']): ?><div class="full"><dt>Note / reason</dt><dd><?= e($b['admin_note']) ?></dd></div><?php endif; ?>
    </dl>
  </div>
  <div class="panel"><h2>Customer</h2>
    <div class="who" style="margin-bottom:.8rem"><?= avatar_html($userRow, '../') ?><div><b><?= e($b['full_name']) ?></b></div></div>
    <dl class="kv"><div><dt>Email</dt><dd><?= e($b['email']) ?></dd></div><div><dt>Phone</dt><dd><?= e($b['phone'] ?: '—') ?></dd></div>
      <div><dt>Birthday / age</dt><dd><?= $b['birthday'] ? e(fmt_date($b['birthday'])) . ' (' . (int) calc_age($b['birthday']) . ')' : '—' ?></dd></div><div><dt>Verification</dt><dd><?= verify_badge($b['verification_status']) ?></dd></div></dl>
    <p style="margin-top:1rem"><a class="btn btn-ghost btn-sm" href="user-view.php?id=<?= (int) $b['uid'] ?>">View customer &amp; documents</a></p>
  </div>
</div>
<div class="panel" style="margin-top:1.2rem"><h2>Payment</h2>
  <dl class="kv">
    <div><dt>Method</dt><dd><?= e($b['payment_method'] === 'GCash' ? 'GCash down payment' : 'Onsite payment') ?></dd></div><div><dt>Payment status</dt><dd><?= payment_badge($b['payment_status'], $b['payment_method']) ?></dd></div>
    <?php if ($b['payment_method'] === 'GCash'): ?><div><dt>Down payment due</dt><dd><?= e(peso($b['down_payment_amount'])) ?></dd></div><?php endif; ?>
    <div><dt>Total rental price</dt><dd><?= e(peso($b['total_price'])) ?></dd></div>
  </dl>
  <?php if ($payments): ?>
  <div class="tbl-wrap" style="margin-top:1rem"><table class="tbl" style="min-width:560px"><thead><tr><th>Submitted</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Reviewed by</th><th>Proof</th></tr></thead><tbody>
    <?php foreach ($payments as $p): ?><tr><td class="nowrap"><?= e(fmt_datetime($p['created_at'])) ?></td><td><?= e($p['method']) ?></td><td class="num"><?= e(peso($p['amount'])) ?></td>
      <td><?= payment_badge($p['status'], $p['method']) ?><?= $p['admin_note'] ? '<br><small class="muted">' . e($p['admin_note']) . '</small>' : '' ?></td><td><?= e($p['admin_name'] ?: '—') ?><?= $p['reviewed_at'] ? '<br><small class="muted">' . e(fmt_datetime($p['reviewed_at'])) . '</small>' : '' ?></td>
      <td><?= $p['proof'] ? '<a class="btn btn-ghost btn-xs" target="_blank" rel="noopener" href="../file.php?t=proof&amp;p=' . (int) $p['id'] . '">View proof</a>' : '—' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($b['payment_proof']): $ext = strtolower(pathinfo($b['payment_proof'], PATHINFO_EXTENSION)); if ($ext !== 'pdf'): ?><p class="hint" style="margin-top:1rem">Latest proof:</p><a target="_blank" rel="noopener" href="../file.php?t=proof&amp;b=<?= (int) $b['id'] ?>"><img class="car-form-prev" style="max-width:340px" src="../file.php?t=proof&amp;b=<?= (int) $b['id'] ?>" alt="Payment proof"></a><?php endif; endif; ?>
  <?php else: ?><p class="muted" style="margin-top:1rem"><?= $b['payment_method'] === 'GCash' ? 'No payment proof has been uploaded yet.' : 'Onsite booking: payment is collected at the rental location.' ?></p><?php endif; ?>
</div>
<div class="act-row"><?= admin_booking_buttons($b, false) ?></div>
<?php admin_footer(); ?>
