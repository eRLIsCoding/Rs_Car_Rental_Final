<?php
require __DIR__ . '/includes/bootstrap.php';
$pdo  = db();
$cars = $pdo->query("SELECT id, car_name, price_per_day, availability FROM cars ORDER BY car_name")->fetchAll();
$carId = (int) ($_GET['car'] ?? 0);
$car = null;
foreach ($cars as $c) {
    if ((int) $c['id'] === $carId) { $car = $c; }
}
if (!$car && $cars) { $car = $cars[0]; }

$pageTitle = 'Availability Calendar | RS CAR RENTAL';
$extraScripts = ['js/calendar.js'];
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container">
  <p class="eyebrow">Availability</p>
  <h1 class="chrome-text page-h1">Booking Calendar</h1>
  <p class="muted">Pick a car, then click a start date and an end date. Dates in red are already reserved and cannot be selected.</p>
  <?php if (!$car): ?><p class="muted">No cars are listed yet.</p><?php else: ?>
  <div class="cal-page" style="margin-top:1.4rem" id="cal-page" data-price="<?= e((string) (float) $car['price_per_day']) ?>">
    <div>
      <form method="get" action="calendar.php" class="field" style="margin-bottom:1rem"><label for="car">Car</label>
        <select id="car" name="car" onchange="this.form.submit()"><?php foreach ($cars as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $car['id'] ? ' selected' : '' ?>><?= e($c['car_name']) ?><?= $c['availability'] !== 'Available' ? ' (' . e($c['availability']) . ')' : '' ?></option><?php endforeach; ?></select>
        <noscript><button class="btn btn-ghost btn-sm" type="submit">Show</button></noscript></form>
      <div id="rs-cal"></div>
    </div>
    <div class="glass booking-form">
      <h3><?= e($car['car_name']) ?></h3>
      <dl class="summary">
        <div><dt>Pick-up</dt><dd id="s-from">—</dd></div><div><dt>Return</dt><dd id="s-to">—</dd></div>
        <div><dt>Rental days</dt><dd id="s-days">—</dd></div><div><dt>Price per day</dt><dd><?= e(peso($car['price_per_day'])) ?></dd></div>
        <div class="sum-total"><dt>Estimated total</dt><dd id="s-total">—</dd></div>
      </dl>
      <p class="muted small">The final price is confirmed when you book.</p>
      <div class="btn-row" style="justify-content:flex-start">
        <?php if ($car['availability'] === 'Available'): ?><a class="btn btn-chrome" id="go-book" href="booking.php?car=<?= (int) $car['id'] ?>">Book Now</a><?php endif; ?>
        <a class="btn btn-ghost" href="car-details.php?id=<?= (int) $car['id'] ?>">View Details</a>
      </div>
    </div>
  </div>
  <script>
  (function () {
    const page = document.getElementById("cal-page"), price = parseFloat(page.dataset.price), go = document.getElementById("go-book"), base = go ? go.getAttribute("href") : "";
    const fmt = n => "₱" + n.toLocaleString("en-PH", { maximumFractionDigits: 2 }), nice = s => s ? new Date(s + "T00:00:00").toLocaleDateString("en-PH", { month: "short", day: "numeric", year: "numeric" }) : "—";
    document.addEventListener("DOMContentLoaded", () => RSCalendar.mount(document.getElementById("rs-cal"), { carId: <?= (int) $car['id'] ?>, onChange: r => {
      document.getElementById("s-from").textContent = nice(r.from); document.getElementById("s-to").textContent = nice(r.to);
      document.getElementById("s-days").textContent = r.days || "—"; document.getElementById("s-total").textContent = r.days ? fmt(price * r.days) : "—";
      if (go) go.setAttribute("href", base + (r.from && r.to ? "&from=" + r.from + "&to=" + r.to : ""));
    } }));
  })();
  </script>
  <?php endif; ?>
</div></main>
<?php $showFooter = false; require __DIR__ . '/includes/footer.php'; ?>
