<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_check.php';

$all      = user_bookings(db(), (int) $currentUser['id']);
$upcoming = array_values(array_filter($all, 'booking_is_upcoming'));
usort($upcoming, fn($a, $b) => strcmp($a['start_date'], $b['start_date']));
$past     = array_values(array_filter($all, fn($b) => !booking_is_upcoming($b)));

$totalBooked = 0.0;
foreach ($all as $b) {
    if ($b['booking_status'] !== 'Cancelled') {
        $totalBooked += (float) $b['total_price'];
    }
}

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'read_notes' && csrf_check()) {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([(int) $currentUser['id']]);
    redirect('dashboard.php');
}
$nst = $pdo->prepare('SELECT message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 6');
$nst->execute([(int) $currentUser['id']]);
$notes = $nst->fetchAll();
$unread = 0;
foreach ($notes as $n) { $unread += $n['is_read'] ? 0 : 1; }
$vs = $currentUser['verification_status'];

// One-time pop-up right after sign-up (the flag is set in signup.php and cleared here).
$showPopup = !empty($_SESSION['show_verify_popup']);
unset($_SESSION['show_verify_popup']);

$pageTitle = 'Dashboard | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="dash"<?= $showPopup ? ' data-verify-popup="1"' : '' ?>><div class="container">
  <?= flash_render() ?>
  <p class="eyebrow">Member area</p>
  <h1 class="chrome-text dash-title">Welcome, <?= e(first_name_of($currentUser)) ?></h1>
  <p class="muted">Signed in as <?= e($currentUser['email']) ?>.</p>
  <div id="verify-watch" data-status="<?= e($vs) ?>" hidden></div>
  <?= verification_status_notice($currentUser) ?>

  <div class="grid g3" style="margin-top:2.5rem">
    <div class="card glass"><div><h3>My Bookings</h3><p class="stat"><?= count($all) ?></p><p><?= count($upcoming) ?> upcoming · <a class="lnk" href="bookings.php">View all</a></p></div></div>
    <div class="card glass"><div><h3>Total Booked</h3><p class="stat"><?= e(peso($totalBooked)) ?></p><p>Excludes cancelled bookings.</p></div></div>
    <div class="card glass"><div><h3>My Profile</h3>
      <p><?= e($currentUser['full_name']) ?><br><?= e($currentUser['email']) ?><br><?= $currentUser['phone'] ? e($currentUser['phone']) : '<span class="muted">No phone added</span>' ?></p>
      <p>User ID <?= e($currentUser['user_code']) ?> · Member since <?= e(fmt_date(substr($currentUser['created_at'], 0, 10))) ?> · <a class="lnk" href="profile.php">Edit</a></p></div></div>
  </div>

  <?php if ($notes): ?>
    <h2 class="sub-h">Notifications<?= $unread ? ' (' . $unread . ' new)' : '' ?></h2>
    <p class="muted small">You will be notified here when your booking is confirmed.</p>
    <ul class="notif notif-list"><?php foreach ($notes as $n): ?><li class="<?= $n['is_read'] ? '' : 'new' ?>"><?= notif_icon($n['message']) ?><div class="nbody"><?= $n['link'] ? '<a href="' . e($n['link']) . '">' . e($n['message']) . '</a>' : '<span>' . e($n['message']) . '</span>' ?><small><?= e(fmt_datetime($n['created_at'])) ?></small></div></li><?php endforeach; ?></ul>
    <?php if ($unread): ?><form method="post" style="margin-top:.8rem"><?= csrf_field() ?><input type="hidden" name="action" value="read_notes"><button class="btn btn-ghost btn-sm" type="submit">Mark all as read</button></form><?php endif; ?>
  <?php endif; ?>

  <h2 class="sub-h">Upcoming &amp; current bookings</h2>
  <?php if ($upcoming): ?><div class="bk-list"><?php foreach (array_slice($upcoming, 0, 5) as $b): $allowCancel = true; require __DIR__ . '/includes/booking_card.php'; endforeach; ?></div>
  <?php else: ?><div class="card glass empty-card"><div><p>You have no upcoming bookings.</p><p style="margin-top:1rem"><a class="btn btn-chrome" href="gallery.php">Book a Car</a></p></div></div><?php endif; ?>

  <?php if ($past): ?>
    <h2 class="sub-h">Previous bookings</h2>
    <div class="bk-list"><?php foreach (array_slice($past, 0, 5) as $b): $allowCancel = false; require __DIR__ . '/includes/booking_card.php'; endforeach; ?></div>
  <?php endif; ?>
  <?php if (count($upcoming) > 5 || count($past) > 5): ?><p style="margin-top:1.2rem"><a class="lnk" href="bookings.php">See all bookings →</a></p><?php endif; ?>

  <div class="btn-row" style="margin-top:2.5rem">
    <a class="btn btn-chrome" href="gallery.php">Browse Cars</a>
    <a class="btn btn-ghost" href="calendar.php">Calendar</a>
    <form method="post" action="logout.php" data-confirm="Are you sure you want to log out?" data-confirm-title="Log out" data-confirm-ok="Log Out"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Log Out</button></form>
  </div>
</div></main>
<?php $showFooter = false; $extraScripts = ['js/verify-watch.js', 'js/verify-popup.js']; require __DIR__ . '/includes/footer.php'; ?>
