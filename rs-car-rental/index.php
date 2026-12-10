<?php
require __DIR__ . '/includes/bootstrap.php';

// Featured cars come from MySQL (cars.featured = 1). Fall back to the top-rated cars if none are flagged.
$pdo = db();
$featured = $pdo->query('SELECT * FROM cars WHERE featured = 1 ORDER BY id LIMIT 4')->fetchAll();
if (!$featured) {
    $featured = $pdo->query('SELECT * FROM cars ORDER BY rating DESC, id LIMIT 4')->fetchAll();
}

$pageTitle = 'RS CAR RENTAL | Drive Your Dream';
$today = date('Y-m-d');
require __DIR__ . '/includes/header.php';
?>
<main>
  <section class="hero" id="home">
    <div class="hero-bg" data-parallax="0.12"></div><div class="hero-overlay"></div>
    <div class="container hero-inner">
      <div class="hero-text">
        <p class="eyebrow">RS Car Rental</p>
        <h1>Drive Your <span class="hl">Dream.</span></h1>
        <p class="sub">Experience luxury, comfort, and freedom with RS Car Rental.</p>
        <div class="actions"><a class="btn btn-chrome" href="gallery.php">Explore Our Cars</a>
          <?php if (is_admin()): ?><a class="btn btn-ghost" href="admin/index.php">Admin Dashboard</a><?php elseif (is_customer()): ?><a class="btn btn-ghost" href="bookings.php">My Bookings</a><?php else: ?><a class="btn btn-ghost" href="signup.php">Create Account</a><?php endif; ?></div>
      </div>
      <form class="search" action="gallery.php" method="get" role="search">
        <label class="sf"><span>Pick-up Location</span><input name="pickup" type="text" placeholder="Your city or airport" autocomplete="off"></label>
        <span class="sdiv" aria-hidden="true"></span>
        <label class="sf"><span>Pick-up Date</span><input name="from" type="date" min="<?= e($today) ?>"></label>
        <span class="sdiv" aria-hidden="true"></span>
        <label class="sf"><span>Drop-off Date</span><input name="to" type="date" min="<?= e($today) ?>"></label>
        <button class="sbtn" type="submit" aria-label="Search cars"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg></button>
      </form>
    </div>
  </section>

  <section class="hiw"><div class="container center">
    <span class="eyebrow">How it works</span>
    <h2 class="section-title">Rent a Ride in 3 Easy Steps</h2>
    <div class="steps">
      <div class="step reveal"><div class="step-ic" data-icon="pin"></div><h3>Choose Location</h3><p>Pick your pick-up point and browse the cars available there.</p></div>
      <div class="step reveal" data-delay="100"><div class="step-ic on" data-icon="cal"></div><h3>Pick Your Dates</h3><p>Select your pick-up and drop-off dates to lock in your car.</p></div>
      <div class="step reveal" data-delay="200"><div class="step-ic" data-icon="key"></div><h3>Book Your Car</h3><p>Confirm your booking and we will have your car ready for you.</p></div>
    </div>
  </div></section>

  <section class="why" id="about"><div class="container">
    <h2 class="section-title center reveal">Why Choose RS Car Rental?</h2>
    <p class="center muted reveal" style="max-width:640px;margin:-1.5rem auto 3rem">Quality you can feel. Service you can trust. We are committed to quality in every vehicle, convenience at every step, and genuine customer satisfaction from first click to final handover.</p>
    <div class="grid g2">
      <div class="reveal"><div class="card card-hi"><div class="ic" data-icon="gem"></div><div><h3>Premium Vehicle Selection</h3><p>Hand-picked, meticulously maintained cars from sport to executive.</p></div></div></div>
      <div class="reveal" data-delay="100"><div class="card"><div class="ic" data-icon="tag"></div><div><h3>Affordable Rental Rates</h3><p>Clear, honest pricing that keeps luxury within reach.</p></div></div></div>
      <div class="reveal" data-delay="200"><div class="card"><div class="ic" data-icon="shield"></div><div><h3>Comfortable and Reliable</h3><p>Every vehicle inspected and detailed before it meets you.</p></div></div></div>
      <div class="reveal" data-delay="300"><div class="card"><div class="ic" data-icon="wrench"></div><div><h3>Easy and Convenient Booking</h3><p>A simple, seamless path from choosing to driving.</p></div></div></div>
    </div>
  </div></section>

  <section><div class="container">
    <div class="row-between reveal"><h2 class="section-title">Featured Cars</h2><a class="btn btn-ghost" href="gallery.php">View Full Gallery</a></div>
    <div class="grid g4">
      <?php foreach ($featured as $i => $car): ?>
      <a class="car-card glass reveal" <?= $i ? 'data-delay="' . ($i * 100) . '"' : '' ?> href="car-details.php?id=<?= (int) $car['id'] ?>">
        <div class="photo"><?= car_image_tag($car['image'], $car['car_name']) ?></div>
        <div class="info"><h3><?= e($car['car_name']) ?></h3><p><?= e($car['description']) ?></p>
          <div class="car-meta"><?= render_stars($car['rating']) ?><div class="car-price"><?= e(peso($car['price_per_day'])) ?> <small>/ day</small></div></div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div></section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
