<?php
/**
 * One booking row. Expects $b (booking + car columns) and optional $allowCancel (bool).
 */
$allowCancel = $allowCancel ?? false;
?>
<article class="bk glass">
  <a class="bk-photo photo" href="car-details.php?id=<?= (int) $b['car_id'] ?>"><?= car_image_tag($b['image'], $b['car_name']) ?></a>
  <div class="bk-main">
    <div class="bk-top"><h3><?= e($b['car_name']) ?></h3><div class="badge-row"><?= status_badge(booking_display_status($b)) ?><?= payment_badge($b['payment_status'], $b['payment_method']) ?></div></div>
    <p class="muted bk-cat"><?= e($b['category']) ?> · Booking #<?= (int) $b['id'] ?> · <?= e($b['payment_method'] === 'GCash' ? 'GCash down payment' : 'Onsite payment') ?></p>
    <dl class="bk-dl">
      <div><dt>Pick-up</dt><dd><?= e(fmt_date($b['start_date'])) ?></dd></div>
      <div><dt>Return</dt><dd><?= e(fmt_date($b['end_date'])) ?></dd></div>
      <div><dt>Duration</dt><dd><?= (int) $b['total_days'] ?> day<?= (int) $b['total_days'] === 1 ? '' : 's' ?></dd></div>
      <div><dt>Rate</dt><dd><?= e(peso($b['price_per_day'])) ?> / day</dd></div>
      <div><dt>Total</dt><dd class="bk-total"><?= e(peso($b['total_price'])) ?></dd></div>
    </dl>
    <p class="bk-note"><?= e(booking_next_step($b)) ?></p>
    <div class="bk-extra">
      <a class="btn btn-ghost btn-sm" href="booking-confirmation.php?id=<?= (int) $b['id'] ?>">View Details</a>
      <?php if ($b['payment_method'] === 'GCash' && in_array($b['payment_status'], ['Unpaid', 'Rejected'], true) && in_array($b['booking_status'], ['Pending', 'Confirmed'], true)): ?>
        <a class="btn btn-chrome btn-sm" href="booking-confirmation.php?id=<?= (int) $b['id'] ?>#payment">Upload Payment Proof</a>
      <?php endif; ?>
      <?php if ($allowCancel && booking_can_cancel($b)): ?>
        <form method="post" action="bookings.php" class="bk-cancel" style="margin:0">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
          <button class="btn btn-ghost btn-sm btn-danger-o" type="submit" data-confirm="Cancel booking #<?= (int) $b['id'] ?>? This cannot be undone." data-confirm-title="Cancel booking" data-confirm-ok="Cancel Booking" data-confirm-cancel="Keep Booking" data-danger>Cancel Booking</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</article>
