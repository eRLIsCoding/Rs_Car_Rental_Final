<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_check.php';      // customer login required (returns here after login)
$pdo = db();

$carId = (int) ($_POST['car_id'] ?? $_GET['car'] ?? 0);
$car   = find_car($pdo, $carId);
if (!$car) {
    flash_set('bad', 'Please choose a car first.');
    redirect('gallery.php');
}

// The booking rule: only an admin-approved (Verified) active account can book. Enforced here and again inside the transaction.
$mayBook  = user_can_book($currentUser);
$bookable = $car['availability'] === 'Available';
$pickup   = req_str($_POST, 'pickup_date', req_str($_GET, 'from'));
$return   = req_str($_POST, 'return_date', req_str($_GET, 'to'));
$method   = req_str($_POST, 'payment_method', 'GCash');
$area     = req_str($_POST, 'trip_area', 'Within city');
$area     = isset(TRIP_AREAS[$area]) ? $area : 'Within city';
$errors   = [];
$formError = '';

$approvalMsg = 'Administrator approval is required before you can book a car. Your account is currently '
             . strtolower(verify_label((string) $currentUser['verification_status'])) . '.';

$gcashName   = setting('gcash_name');
$gcashNumber = setting('gcash_number');
$gcashHow    = setting('gcash_instructions');
$dpPercent   = max(1, min(100, (float) setting('downpayment_percent', '30')));

if (post_too_large()) {
    $formError = 'The payment proof is too large (maximum ' . UPLOAD_MAX_MB . ' MB).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $formError = 'Your session expired. Please try again.';
    } elseif (!$mayBook) {
        $formError = $approvalMsg;
    } elseif (!$bookable) {
        $formError = 'Sorry, this car is currently ' . strtolower($car['availability']) . ' and cannot be booked.';
    } else {
        [$errors, $days] = validate_rental_dates($pickup, $return);
        if (!in_array($method, ['GCash', 'Onsite'], true)) {
            $errors['payment_method'] = 'Choose a payment method.';
        }
        if (!isset(TRIP_AREAS[req_str($_POST, 'trip_area')])) {
            $errors['trip_area'] = 'Choose whether the trip is within the city or outside the city.';
        }
        $proofChk = ['ok' => true, 'empty' => true];
        if ($method === 'GCash') {
            $proofChk = check_upload('payment_proof', 'proof', false);     // optional now, can be uploaded later
            if (!$proofChk['ok']) {
                $errors['payment_proof'] = $proofChk['error'];
            }
        }
        if (!$errors) {
            $stored = null;
            try {
                $pdo->beginTransaction();
                // Re-check the account inside the transaction, locked, so a rejection made a moment ago cannot slip through.
                $me = $pdo->prepare('SELECT verification_status, is_active FROM users WHERE id = ? FOR UPDATE');
                $me->execute([(int) $currentUser['id']]);
                $meRow = $me->fetch() ?: null;

                // Lock the car row so two people cannot book the same dates at the same moment.
                $lock = $pdo->prepare('SELECT id, price_per_day, availability, min_price_city, min_price_outside FROM cars WHERE id = ? FOR UPDATE');
                $lock->execute([$carId]);
                $row = $lock->fetch();

                if (!user_can_book($meRow)) {
                    $pdo->rollBack();
                    $formError = $approvalMsg;
                } elseif (!$row || $row['availability'] !== 'Available') {
                    $pdo->rollBack();
                    $formError = 'Sorry, this car just became unavailable.';
                } elseif (car_has_conflict($pdo, $carId, $pickup, $return)) {
                    $pdo->rollBack();
                    $errors['pickup_date'] = 'This car is already booked for some or all of those dates. Please choose different dates.';
                } else {
                    // The price is ALWAYS taken from the database and the total is calculated here.
                    $price = (float) $row['price_per_day'];
                    $minimum = minimum_charge_for($area, $row);
                    $total = rental_total($price, $days, $minimum);      // the greater of price x days and the trip area minimum
                    $down  = $method === 'GCash' ? down_payment_for($total) : 0.0;
                    $hasProof = $method === 'GCash' && !empty($proofChk['ok']) && empty($proofChk['empty']);
                    if ($hasProof) {
                        $stored = store_upload($proofChk, 'proof');
                        if (!$stored) {
                            throw new RuntimeException('Could not save your payment proof. Please try again.');
                        }
                    }
                    $payStatus = $hasProof ? 'Pending' : 'Unpaid';       // never "Approved" here - only an admin can approve
                    $ins = $pdo->prepare(
                        "INSERT INTO bookings (user_id, car_id, start_date, end_date, total_days, price_per_day, total_price,
                                               trip_area, minimum_charge, payment_method, down_payment_amount, payment_status, payment_proof, booking_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
                    );
                    $ins->execute([(int) $currentUser['id'], $carId, $pickup, $return, $days, $price, $total, $area, $minimum, $method, $down, $payStatus, $stored]);
                    $bookingId = (int) $pdo->lastInsertId();
                    if ($hasProof) {
                        $pdo->prepare("INSERT INTO payments (booking_id, method, amount, proof, status) VALUES (?, 'GCash', ?, ?, 'Pending')")
                            ->execute([$bookingId, $down, $stored]);
                    }
                    $pdo->commit();
                    flash_set('good', 'Your booking was submitted and is waiting for admin confirmation. You will be notified on your dashboard once it is confirmed.');
                    redirect('booking-confirmation.php?id=' . $bookingId);
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                delete_upload('proof', $stored);
                $formError = APP_DEBUG ? 'Could not save the booking: ' . $ex->getMessage() : 'Could not save the booking. Please try again.';
            }
        }
    }
}

// Summary shown beside the form (server-side copy of what the JavaScript shows live).
$previewDays = 0;
if ($pickup !== '' && $return !== '') {
    [$pe, $previewDays] = validate_rental_dates($pickup, $return);
    if ($pe) {
        $previewDays = 0;
    }
}
$previewMin   = minimum_charge_for($area, $car);
$previewTotal = $previewDays ? rental_total($car['price_per_day'], $previewDays, $previewMin) : 0;
$today = date('Y-m-d');
if (!in_array($method, ['GCash', 'Onsite'], true)) {
    $method = 'GCash';
}

$pageTitle = 'Book ' . $car['car_name'] . ' | RS CAR RENTAL';
$extraScripts = $mayBook ? ['js/calendar.js', 'js/booking.js', 'js/verify-watch.js'] : ['js/verify-watch.js'];
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container">
  <p class="crumbs"><a href="gallery.php">Our Cars</a> / <a href="car-details.php?id=<?= (int) $car['id'] ?>"><?= e($car['car_name']) ?></a> / Book</p>
  <h1 class="chrome-text page-h1">Book <?= e($car['car_name']) ?></h1>
  <div id="verify-watch" data-status="<?= e($currentUser['verification_status']) ?>" hidden></div>

  <div class="booking-layout">
    <aside class="glass booking-car">
      <div class="photo"><?= car_image_tag($car['image'], $car['car_name'], false) ?></div>
      <div class="info">
        <p class="eyebrow"><?= e($car['category']) ?></p>
        <h3><?= e($car['car_name']) ?></h3>
        <div class="detail-line"><?= render_stars($car['rating']) ?> <?= availability_badge($car['availability']) ?></div>
        <p class="muted car-cat"><?= e($car['transmission']) ?> · <?= e($car['fuel_type']) ?> · <?= (int) $car['seats'] ?> seats · <?= (int) $car['year'] ?></p>
        <div class="car-price"><?= e(peso($car['price_per_day'])) ?> <small>/ day</small></div>
      </div>
    </aside>

<?php if (!$mayBook): ?>
    <div class="glass booking-form approval-required" role="alert">
      <h3>Administrator approval required</h3>
      <p class="form-msg bad"><?= e($formError !== '' ? $formError : $approvalMsg) ?></p>
      <?= verification_status_notice($currentUser) ?>
      <p class="muted small">Booking stays locked until an administrator approves your personal information and documents. You can keep browsing cars in the meantime.</p>
      <div class="btn-row">
        <a class="btn btn-chrome" href="profile.php#verification">Go to Account Verification</a>
        <a class="btn btn-ghost" href="gallery.php">Browse other cars</a>
      </div>
    </div>
<?php else: ?>
    <form class="glass booking-form" id="booking-form" method="post" action="booking.php?car=<?= (int) $car['id'] ?>" enctype="multipart/form-data"
          data-car-id="<?= (int) $car['id'] ?>" data-price="<?= e((string) (float) $car['price_per_day']) ?>" data-min-city="<?= e((string) minimum_charge_for('Within city', $car)) ?>" data-min-outside="<?= e((string) minimum_charge_for('Outside city', $car)) ?>" data-max="<?= (int) MAX_RENTAL_DAYS ?>" data-dp="<?= e((string) $dpPercent) ?>" data-maxmb="<?= (int) UPLOAD_MAX_MB ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="car_id" value="<?= (int) $car['id'] ?>">
      <?php if (!$bookable): ?><p class="form-msg bad">This car is currently <?= e(strtolower($car['availability'])) ?> and cannot be booked. <a href="gallery.php" style="text-decoration:underline">Browse other cars</a>.</p><?php endif; ?>

      <p class="book-step">1 · Choose your rental dates</p>
      <div id="rs-cal" data-from="<?= e($pickup) ?>" data-to="<?= e($return) ?>"></div>
      <div class="two" style="margin-top:1rem">
        <div class="field<?= isset($errors['pickup_date']) ? ' bad' : '' ?>"><label for="pickup_date">Pick-up date</label><input id="pickup_date" name="pickup_date" type="date" min="<?= e($today) ?>" value="<?= e($pickup) ?>" required><span class="err"><?= e($errors['pickup_date'] ?? '') ?></span></div>
        <div class="field<?= isset($errors['return_date']) ? ' bad' : '' ?>"><label for="return_date">Return date</label><input id="return_date" name="return_date" type="date" min="<?= e($today) ?>" value="<?= e($return) ?>" required><span class="err"><?= e($errors['return_date'] ?? '') ?></span></div>
      </div>

      <p class="book-step">2 · Choose trip area</p>
      <div class="pay-opts">
        <label class="pay-card"><input type="radio" name="trip_area" value="Within city"<?= $area === 'Within city' ? ' checked' : '' ?>><span><b>Within the city</b><span><?= minimum_charge_for('Within city', $car) > 0 ? 'Minimum charge ' . e(peso(minimum_charge_for('Within city', $car))) . ' per rental.' : 'No minimum charge.' ?></span></span></label>
        <label class="pay-card"><input type="radio" name="trip_area" value="Outside city"<?= $area === 'Outside city' ? ' checked' : '' ?>><span><b>Outside the city</b><span><?= minimum_charge_for('Outside city', $car) > 0 ? 'Minimum charge ' . e(peso(minimum_charge_for('Outside city', $car))) . ' per rental.' : 'No minimum charge.' ?></span></span></label>
      </div>
      <span class="err"><?= e($errors['trip_area'] ?? '') ?></span>

      <p class="book-step">3 · Review rental details</p>
      <dl class="summary">
        <div><dt>Customer</dt><dd><?= e($currentUser['full_name']) ?></dd></div>
        <div><dt>Car</dt><dd><?= e($car['car_name']) ?></dd></div>
        <div><dt>Price per day</dt><dd><?= e(peso($car['price_per_day'])) ?></dd></div>
        <div><dt>Trip area</dt><dd id="out-area"><?= e($area) ?></dd></div>
        <div><dt>Minimum charge</dt><dd id="out-min"><?= $previewMin > 0 ? e(peso($previewMin)) : 'None' ?></dd></div>
        <div><dt>Rental days</dt><dd id="out-days"><?= $previewDays ?: '—' ?></dd></div>
        <div class="sum-total"><dt>Total price</dt><dd id="out-total"><?= $previewDays ? e(peso($previewTotal)) : '—' ?></dd></div>
        <div id="row-dp"><dt>GCash down payment (<?= e((string) $dpPercent) ?>%)</dt><dd id="out-dp"><?= $previewDays ? e(peso(down_payment_for($previewTotal))) : '—' ?></dd></div>
      </dl>
      <p class="muted small">The total is calculated again by our server when you submit. The return day counts as the hand-over day (e.g. Nov 20 → Nov 23 = 3 days).</p>

      <p class="book-step">4 · Choose payment method</p>
      <div class="pay-opts">
        <label class="pay-card"><input type="radio" name="payment_method" value="GCash"<?= $method === 'GCash' ? ' checked' : '' ?>><span><b>GCash down payment</b><span>Pay part now and upload your receipt.</span></span></label>
        <label class="pay-card"><input type="radio" name="payment_method" value="Onsite"<?= $method === 'Onsite' ? ' checked' : '' ?>><span><b>Onsite payment</b><span>Pay at the rental location.</span></span></label>
      </div>
      <span class="err"><?= e($errors['payment_method'] ?? '') ?></span>

      <div class="pay-box" id="box-gcash"<?= $method === 'GCash' ? '' : ' hidden' ?>>
        <h4>GCash payment details</h4>
        <p>Account name: <b><?= e($gcashName) ?></b></p>
        <p class="gcash-num"><?= e($gcashNumber) ?></p>
        <p>Down payment to send: <b id="out-dp2"><?= $previewDays ? e(peso(down_payment_for($previewTotal))) : 'choose your dates first' ?></b></p>
        <?php if ($gcashHow !== ''): ?><p class="muted"><?= nl2br(e($gcashHow)) ?></p><?php endif; ?>
        <div class="field<?= isset($errors['payment_proof']) ? ' bad' : '' ?>"><label for="payment_proof">Proof of payment (screenshot — <?= e(upload_allowed_text('proof')) ?>, max <?= (int) UPLOAD_MAX_MB ?> MB)</label>
          <input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf"><span class="err" id="err-proof"><?= e($errors['payment_proof'] ?? '') ?></span></div>
        <p class="muted small">Your payment stays <b>Pending</b> until an admin checks the proof. You can also upload it later from your booking page; the booking is not confirmed without an approved payment.</p>
      </div>
      <div class="pay-box" id="box-onsite"<?= $method === 'Onsite' ? '' : ' hidden' ?>>
        <h4>Pay at the rental location</h4>
        <p>No payment is made online. You will pay the full amount at the rental location when you pick up the car. Your booking is confirmed by an admin.</p>
      </div>

      <p class="book-step">5 · Submit your booking</p>
      <p class="form-msg<?= $formError ? ' bad' : '' ?>" id="form-msg" role="alert"><?= e($formError) ?></p>
      <button class="btn btn-chrome btn-block" type="submit" id="btn-book"<?= $bookable ? '' : ' disabled' ?>>Submit Booking</button>
    </form>
<?php endif; ?>
  </div>
</div></main>
<?php $showFooter = false; require __DIR__ . '/includes/footer.php'; ?>
