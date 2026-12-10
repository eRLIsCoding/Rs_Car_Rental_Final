<?php
require __DIR__ . '/includes/bootstrap.php';
$pdo = db();

$car = find_car($pdo, (int) ($_GET['id'] ?? 0));
if (!$car) {
    http_response_code(404);
    $pageTitle = 'Car not found | RS CAR RENTAL';
    require __DIR__ . '/includes/header.php';
    echo '<main class="dash"><div class="container center"><h1 class="chrome-text">Car not found</h1><p class="muted">That car does not exist or was removed.</p><p style="margin-top:1.5rem"><a class="btn btn-chrome" href="gallery.php">Browse Our Cars</a></p></div></main>';
    $showFooter = false;
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Carry dates picked on the home/gallery page through to the booking form.
$from = req_str($_GET, 'from');
$to   = req_str($_GET, 'to');
[$dateErrors] = ($from !== '' && $to !== '') ? validate_rental_dates($from, $to) : [['x' => 1]];
$dateQuery = $dateErrors ? '' : '&from=' . urlencode($from) . '&to=' . urlencode($to);

$bookable = $car['availability'] === 'Available';

// Upcoming booked periods for this car (no personal data shown).
$st = $pdo->prepare("SELECT start_date, end_date FROM bookings
                      WHERE car_id = ? AND booking_status IN ('Pending','Confirmed') AND end_date >= ?
                      ORDER BY start_date LIMIT 8");
$st->execute([(int) $car['id'], date('Y-m-d')]);
$booked = $st->fetchAll();

$rvs = $pdo->prepare('SELECT r.rating, r.comment, r.created_at, u.first_name, u.full_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.car_id = ? ORDER BY r.id DESC LIMIT 5');
$rvs->execute([(int) $car['id']]);
$reviews = $rvs->fetchAll();

$pageTitle = $car['car_name'] . ' | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container">
  <p class="crumbs"><a href="gallery.php">Our Cars</a> / <?= e($car['category']) ?> / <?= e($car['car_name']) ?></p>
  <div class="detail">
    <div class="photo detail-photo"><?= car_image_tag($car['image'], $car['car_name'], false) ?></div>
    <div class="detail-info">
      <p class="eyebrow"><?= e($car['category']) ?></p>
      <h1 class="chrome-text detail-title"><?= e($car['car_name']) ?></h1>
      <div class="detail-line"><?= render_stars($car['rating']) ?> <?= availability_badge($car['availability']) ?></div>
      <div class="car-price big"><?= e(peso($car['price_per_day'])) ?> <small>/ day</small></div>
      <p class="detail-desc"><?= e($car['description']) ?></p>
      <dl class="specs">
        <div><dt>Brand</dt><dd><?= e($car['brand']) ?></dd></div>
        <div><dt>Model</dt><dd><?= e($car['model']) ?></dd></div>
        <div><dt>Year</dt><dd><?= (int) $car['year'] ?></dd></div>
        <div><dt>Transmission</dt><dd><?= e($car['transmission']) ?></dd></div>
        <div><dt>Fuel type</dt><dd><?= e($car['fuel_type']) ?></dd></div>
        <div><dt>Seats</dt><dd><?= (int) $car['seats'] ?></dd></div>
      </dl>
      <div class="car-actions detail-actions">
        <?php if ($bookable): ?>
          <a class="btn btn-chrome" href="booking.php?car=<?= (int) $car['id'] . $dateQuery ?>">Book Now</a>
        <?php else: ?>
          <button class="btn btn-ghost btn-off" type="button" disabled>Currently <?= e(strtolower($car['availability'])) ?></button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="calendar.php?car=<?= (int) $car['id'] ?>">View Calendar</a>
        <a class="btn btn-ghost" href="gallery.php">Back to Cars</a>
      </div>
      <?php if ($booked): ?>
        <div class="booked-list"><h4>Already booked</h4>
          <ul><?php foreach ($booked as $b): ?><li><?= e(fmt_date($b['start_date'])) ?> – <?= e(fmt_date($b['end_date'])) ?></li><?php endforeach; ?></ul>
          <p class="muted">Choose dates outside these periods.</p></div>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($reviews): ?>
    <h2 class="sub-h">Customer reviews</h2>
    <ul class="notif"><?php foreach ($reviews as $r): ?><li><?= render_stars($r['rating']) ?> <b><?= e(first_name_of($r)) ?></b><?= $r['comment'] ? ' — ' . e($r['comment']) : '' ?><small><?= e(fmt_date(substr($r['created_at'], 0, 10))) ?></small></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div></main>
<?php require __DIR__ . '/includes/footer.php'; ?>
