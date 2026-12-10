<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_check.php';
$pdo = db();

// Cancel a booking (POST + CSRF, only your own, only before it is over).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
    } else {
        $st = $pdo->prepare(
            "UPDATE bookings SET booking_status = 'Cancelled', admin_note = 'Cancelled by the customer'
              WHERE id = ? AND user_id = ? AND booking_status IN ('Pending','Confirmed') AND start_date >= ?"
        );
        $st->execute([(int) ($_POST['booking_id'] ?? 0), (int) $currentUser['id'], date('Y-m-d')]);
        if ($st->rowCount() > 0) {
            flash_set('good', 'Your booking has been cancelled.');
        } else {
            flash_set('bad', 'That booking can no longer be cancelled.');
        }
    }
    redirect('bookings.php');
}

$all      = user_bookings($pdo, (int) $currentUser['id']);
$upcoming = array_values(array_filter($all, 'booking_is_upcoming'));
usort($upcoming, fn($a, $b) => strcmp($a['start_date'], $b['start_date']));
$past     = array_values(array_filter($all, fn($b) => !booking_is_upcoming($b)));

$pageTitle = 'My Bookings | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container">
  <?= flash_render() ?>
  <p class="eyebrow">Member area</p>
  <h1 class="chrome-text page-h1">My Bookings</h1>

  <?php if (!$all): ?>
    <div class="card glass empty-card"><div><h3>No bookings yet</h3><p>When you book a car it will appear here.</p><p style="margin-top:1rem"><a class="btn btn-chrome" href="gallery.php">Browse Cars</a></p></div></div>
  <?php else: ?>
    <h2 class="sub-h">Upcoming &amp; current</h2>
    <?php if ($upcoming): ?><div class="bk-list"><?php foreach ($upcoming as $b): $allowCancel = true; require __DIR__ . '/includes/booking_card.php'; endforeach; ?></div>
    <?php else: ?><p class="muted">No upcoming bookings.</p><?php endif; ?>

    <h2 class="sub-h">Previous &amp; cancelled</h2>
    <?php if ($past): ?><div class="bk-list"><?php foreach ($past as $b): $allowCancel = false; require __DIR__ . '/includes/booking_card.php'; endforeach; ?></div>
    <?php else: ?><p class="muted">Nothing here yet.</p><?php endif; ?>
  <?php endif; ?>
</div></main>
<?php $showFooter = false; require __DIR__ . '/includes/footer.php'; ?>
