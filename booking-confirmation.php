<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_check.php';
$pdo = db();
$bookingId = (int) ($_GET['id'] ?? $_POST['booking_id'] ?? 0);

$load = function () use ($pdo, $bookingId, $currentUser) {
    $st = $pdo->prepare(
        'SELECT b.*, c.car_name, c.brand, c.category, c.image
           FROM bookings b JOIN cars c ON c.id = b.car_id
          WHERE b.id = ? AND b.user_id = ? LIMIT 1'
    );
    $st->execute([$bookingId, (int) $currentUser['id']]);   // customers can only open their OWN bookings
    return $st->fetch() ?: null;
};
$b = $load();
if (!$b) {
    flash_set('bad', 'That booking could not be found.');
    redirect('bookings.php');
}

$proofErr = $reviewErr = '';
if (post_too_large()) {
    $proofErr = 'That file is too large (maximum ' . UPLOAD_MAX_MB . ' MB).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = req_str($_POST, 'action');
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect('booking-confirmation.php?id=' . $bookingId);
    }
    if ($action === 'upload_proof') {
        if ($b['payment_method'] !== 'GCash' || !in_array($b['booking_status'], ['Pending', 'Confirmed'], true)
            || !in_array($b['payment_status'], ['Unpaid', 'Rejected'], true)) {
            $proofErr = 'A payment proof cannot be uploaded for this booking right now.';
        } else {
            $chk = check_upload('payment_proof', 'proof', true);
            if (!$chk['ok']) {
                $proofErr = $chk['error'];
            } else {
                $name = store_upload($chk, 'proof');
                if (!$name) {
                    $proofErr = 'Could not save the file. Please try again.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $up = $pdo->prepare("UPDATE bookings SET payment_proof = ?, payment_status = 'Pending', admin_note = NULL WHERE id = ? AND user_id = ?");
                        $up->execute([$name, $bookingId, (int) $currentUser['id']]);
                        if ($up->rowCount() !== 1) {
                            throw new RuntimeException('This booking could not be updated.');
                        }
                        $pdo->prepare("INSERT INTO payments (booking_id, method, amount, proof, status) VALUES (?, 'GCash', ?, ?, 'Pending')")
                            ->execute([$bookingId, $b['down_payment_amount'], $name]);
                        $pdo->commit();
                    } catch (Throwable $ex) {
                        // all or nothing: undo the booking change and remove the stored file
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        delete_upload('proof', $name);
                        $proofErr = $ex instanceof RuntimeException ? $ex->getMessage() : 'Could not save your proof of payment. Please try again.';
                        $name = null;
                    }
                    if ($name !== null) {
                        flash_set('good', 'Payment proof uploaded. Its status is now Pending until an admin verifies it.');
                        redirect('booking-confirmation.php?id=' . $bookingId);
                    }
                }
            }
        }
    } elseif ($action === 'review') {
        $rating  = (int) ($_POST['rating'] ?? 0);
        $comment = mb_substr(trim((string) ($_POST['comment'] ?? '')), 0, 500);
        $has = $pdo->prepare('SELECT 1 FROM reviews WHERE booking_id = ?');
        $has->execute([$bookingId]);
        if (!rental_is_complete($b)) {
            $reviewErr = 'You can rate the car once the rental is complete (after the return date).';
        } elseif ($has->fetchColumn()) {
            $reviewErr = 'You already rated this booking.';
        } elseif ($rating < 1 || $rating > 5) {
            $reviewErr = 'Choose a rating from 1 to 5.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO reviews (booking_id, user_id, car_id, rating, comment) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$bookingId, (int) $currentUser['id'], (int) $b['car_id'], $rating, $comment !== '' ? $comment : null]);
                refresh_car_rating($pdo, (int) $b['car_id']);     // the average is updated in the same transaction
                $pdo->commit();
                flash_set('good', 'Thank you for your review!');
                redirect('booking-confirmation.php?id=' . $bookingId);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // unique key on reviews.booking_id: a double submit lands here as a duplicate
                $dup = $ex instanceof PDOException && $ex->getCode() === '23000';
                $reviewErr = $dup ? 'You already rated this booking.' : 'Could not save your rating. Please try again.';
            }
        }
    }
    $b = $load();
}

$rv = $pdo->prepare('SELECT rating, comment FROM reviews WHERE booking_id = ?');
$rv->execute([$bookingId]);
$review = $rv->fetch();
$canProof = $b['payment_method'] === 'GCash' && in_array($b['booking_status'], ['Pending', 'Confirmed'], true) && in_array($b['payment_status'], ['Unpaid', 'Rejected'], true);

$pageTitle = 'Booking #' . $b['id'] . ' | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container narrow">
  <?= flash_render() ?>
  <p class="eyebrow">Booking details</p>
  <h1 class="chrome-text page-h1">Booking #<?= (int) $b['id'] ?></h1>
  <p class="muted">Thank you, <?= e(first_name_of($currentUser)) ?>! Here is the live status of your reservation.</p>
  <?php $allowCancel = true; require __DIR__ . '/includes/booking_card.php'; ?>

  <div class="glass booking-form" style="margin-top:1.2rem" id="payment">
    <h3>Payment</h3>
    <dl class="summary">
      <div><dt>Method</dt><dd><?= e($b['payment_method'] === 'GCash' ? 'GCash down payment' : 'Onsite payment') ?></dd></div>
      <div><dt>Payment status</dt><dd><?= payment_badge($b['payment_status'], $b['payment_method']) ?></dd></div>
      <?php if ($b['payment_method'] === 'GCash'): ?><div><dt>Down payment to send</dt><dd><?= e(peso($b['down_payment_amount'])) ?></dd></div><?php endif; ?>
      <div class="sum-total"><dt>Total rental price</dt><dd><?= e(peso($b['total_price'])) ?></dd></div>
    </dl>
    <?php if ($b['payment_method'] === 'Onsite'): ?>
      <p class="muted">Payment will be completed at the rental location when you pick up the car.</p>
    <?php else: ?>
      <?php if ($b['payment_proof']): ?><p><a class="lnk" target="_blank" rel="noopener" href="file.php?t=proof&amp;b=<?= (int) $b['id'] ?>">View my uploaded proof</a></p><?php endif; ?>
      <?php if ($canProof): ?>
        <div class="pay-box">
          <h4>Send the down payment via GCash</h4>
          <p>Account name: <b><?= e(setting('gcash_name')) ?></b></p><p class="gcash-num"><?= e(setting('gcash_number')) ?></p>
          <p>Amount: <b><?= e(peso($b['down_payment_amount'])) ?></b></p>
          <?php if (setting('gcash_instructions') !== ''): ?><p class="muted"><?= nl2br(e(setting('gcash_instructions'))) ?></p><?php endif; ?>
        </div>
        <form method="post" action="booking-confirmation.php?id=<?= (int) $b['id'] ?>" enctype="multipart/form-data" class="proof-form" style="border:0;padding:0;margin:0">
          <?= csrf_field() ?><input type="hidden" name="action" value="upload_proof"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
          <div class="field<?= $proofErr ? ' bad' : '' ?>"><label for="payment_proof">Upload proof of payment (<?= e(upload_allowed_text('proof')) ?>, max <?= (int) UPLOAD_MAX_MB ?> MB)</label>
            <input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required><span class="err"><?= e($proofErr) ?></span></div>
          <button class="btn btn-chrome" type="submit" style="margin-top:1rem">Upload Document</button>
        </form>
      <?php elseif ($b['payment_status'] === 'Pending'): ?>
        <p class="muted">Your proof is waiting for admin verification.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <?php if (rental_is_complete($b) || $review): ?>
    <div class="glass booking-form" style="margin-top:1.2rem">
      <h3>Rate your rental</h3>
      <?php if ($review): ?>
        <p><?= render_stars($review['rating']) ?></p><?php if ($review['comment']): ?><p class="muted"><?= e($review['comment']) ?></p><?php endif; ?>
      <?php else: ?>
        <form method="post" action="booking-confirmation.php?id=<?= (int) $b['id'] ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
          <div class="two"><div class="field"><label for="rating">Rating</label><select id="rating" name="rating"><option value="5">5 – Excellent</option><option value="4">4 – Good</option><option value="3">3 – Okay</option><option value="2">2 – Poor</option><option value="1">1 – Bad</option></select></div></div>
          <div class="field"><label for="comment">Comment (optional)</label><textarea id="comment" name="comment" maxlength="500"></textarea><span class="err"><?= e($reviewErr) ?></span></div>
          <button class="btn btn-chrome" type="submit" style="margin-top:1rem">Submit Rating</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="btn-row">
    <a class="btn btn-chrome" href="bookings.php">View My Bookings</a>
    <a class="btn btn-ghost" href="gallery.php">Browse More Cars</a>
  </div>
</div></main>
<?php $showFooter = false; require __DIR__ . '/includes/footer.php'; ?>
