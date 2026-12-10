<?php
require __DIR__ . '/includes/bootstrap.php';
$pdo = db();

// ---- Filters (all answered by MySQL with prepared statements) ----
$q        = mb_substr(req_str($_GET, 'q'), 0, 60);
$fCat     = req_str($_GET, 'category');
$fBrand   = req_str($_GET, 'brand');
$fTrans   = req_str($_GET, 'transmission');
$fSeats   = (int) ($_GET['seats'] ?? 0);
$fAvail   = req_str($_GET, 'availability');
$minPrice = ($_GET['min_price'] ?? '') !== '' ? max(0, (float) $_GET['min_price']) : null;
$maxPrice = ($_GET['max_price'] ?? '') !== '' ? max(0, (float) $_GET['max_price']) : null;
$sorts = [
    ''           => ['Featured', 'c.featured DESC, c.id ASC'],
    'price_asc'  => ['Price: low to high', 'c.price_per_day ASC, c.id ASC'],
    'price_desc' => ['Price: high to low', 'c.price_per_day DESC, c.id ASC'],
    'rating'     => ['Highest rated', 'c.rating DESC, c.id ASC'],
    'newest'     => ['Newest added', 'c.id DESC'],
];
$sort = req_str($_GET, 'sort');
if (!isset($sorts[$sort])) { $sort = ''; }

$where = []; $params = [];
if ($q !== '')       { $where[] = '(c.car_name LIKE ? OR c.brand LIKE ? OR c.model LIKE ?)'; $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; array_push($params, $like, $like, $like); }
if ($fCat !== '')    { $where[] = 'c.category = ?';     $params[] = $fCat; }
if ($fBrand !== '')  { $where[] = 'c.brand = ?';        $params[] = $fBrand; }
if (in_array($fTrans, ['Automatic', 'Manual'], true)) { $where[] = 'c.transmission = ?'; $params[] = $fTrans; } else { $fTrans = ''; }
if ($fSeats > 0)     { $where[] = 'c.seats >= ?';       $params[] = $fSeats; }
if ($minPrice !== null) { $where[] = 'c.price_per_day >= ?'; $params[] = $minPrice; }
if ($maxPrice !== null && $maxPrice > 0) { $where[] = 'c.price_per_day <= ?'; $params[] = $maxPrice; }
if ($fAvail === 'available') { $where[] = "c.availability = 'Available'"; }
$sql = 'SELECT c.* FROM cars c' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY ' . $sorts[$sort][1];
$st = $pdo->prepare($sql);
$st->execute($params);
$cars = $st->fetchAll();

// Dropdown / chip values come from the cars that exist.
$allCars    = $pdo->query('SELECT category, brand FROM cars')->fetchAll();
$preferred  = ['Sports Cars', 'Luxury Sedans', 'SUVs', 'Coupes', 'Supercars', 'Everyday Vehicles'];
$found      = array_values(array_unique(array_column($allCars, 'category')));
$categories = array_merge(array_values(array_intersect($preferred, $found)), array_values(array_diff($found, $preferred)));
$brands     = array_values(array_unique(array_column($allCars, 'brand')));
sort($brands);
$chipUrl = function (string $cat) {
    $p = $_GET; unset($p['category']);
    if ($cat !== '') { $p['category'] = $cat; }
    return 'gallery.php' . ($p ? '?' . http_build_query($p) : '');
};

// Optional date search coming from the home page search bar (?from=YYYY-MM-DD&to=YYYY-MM-DD).
$from = req_str($_GET, 'from');
$to   = req_str($_GET, 'to');
$busy = [];
$dateNote = '';
if ($from !== '' || $to !== '') {
    [$dateErrors] = validate_rental_dates($from, $to);
    if (!$dateErrors) {
        $busy = busy_car_ids($pdo, $from, $to);
        $dateNote = 'Showing availability for ' . fmt_date($from) . ' – ' . fmt_date($to) . '.';
    } else {
        $dateNote = 'Please choose a valid pick-up and drop-off date to check availability (' . reset($dateErrors) . ')';
        $from = $to = '';
    }
}
if ($fAvail === 'available' && $busy) { $cars = array_values(array_filter($cars, fn($c) => !in_array((int) $c['id'], $busy, true))); }
$dateQuery = ($from !== '' && $to !== '') ? '&from=' . urlencode($from) . '&to=' . urlencode($to) : '';

$pageTitle = 'Our Cars | RS CAR RENTAL';
$extraScripts = ['js/gallery.js'];
require __DIR__ . '/includes/header.php';
?>
<main>
  <div class="page-head container">
    <h1 class="chrome-text reflect-text">EXPLORE OUR COLLECTION.</h1>
    <p class="muted" style="max-width:36rem;margin:2.4rem auto 0">From agile sports cars to commanding SUVs and rare supercars, browse the RS Car Rental collection.</p>
    <?php if ($dateNote): ?><p class="date-note"><?= e($dateNote) ?></p><?php endif; ?>
  </div>
  <div class="container">
    <form class="filters glass" method="get" action="gallery.php" id="filters">
      <?php if ($from !== '' && $to !== ''): ?><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>"><?php endif; ?>
      <div class="filter-grid">
        <div class="field wide2"><label for="q">Search car name or model</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="e.g. Civic, Fortuner, Mustang"></div>
        <div class="field"><label for="category">Car type</label><select id="category" name="category"><option value="">All types</option><?php foreach ($categories as $c): ?><option<?= $fCat === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="brand">Brand</label><select id="brand" name="brand"><option value="">All brands</option><?php foreach ($brands as $b): ?><option<?= $fBrand === $b ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="min_price">Min price / day (₱)</label><input id="min_price" name="min_price" type="number" min="0" step="100" value="<?= $minPrice !== null ? e((string) $minPrice) : '' ?>"></div>
        <div class="field"><label for="max_price">Max price / day (₱)</label><input id="max_price" name="max_price" type="number" min="0" step="100" value="<?= $maxPrice !== null ? e((string) $maxPrice) : '' ?>"></div>
        <div class="field"><label for="transmission">Transmission</label><select id="transmission" name="transmission"><option value="">Any</option><option<?= $fTrans === 'Automatic' ? ' selected' : '' ?>>Automatic</option><option<?= $fTrans === 'Manual' ? ' selected' : '' ?>>Manual</option></select></div>
        <div class="field"><label for="seats">Seating capacity</label><select id="seats" name="seats"><option value="0">Any</option><?php foreach ([2, 4, 5, 7, 9] as $n): ?><option value="<?= $n ?>"<?= $fSeats === $n ? ' selected' : '' ?>><?= $n ?>+ seats</option><?php endforeach; ?></select></div>
        <div class="field"><label for="availability">Availability</label><select id="availability" name="availability"><option value="">Show all</option><option value="available"<?= $fAvail === 'available' ? ' selected' : '' ?>>Available only</option></select></div>
        <div class="field"><label for="sort">Sort by</label><select id="sort" name="sort"><?php foreach ($sorts as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $sort === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="filter-actions"><button class="btn btn-chrome btn-sm" type="submit">Apply Filters</button><a class="btn btn-ghost btn-sm" href="gallery.php<?= $from !== '' && $to !== '' ? '?from=' . urlencode($from) . '&amp;to=' . urlencode($to) : '' ?>">Clear</a></div>
    </form>
    <div class="chips" id="chips" style="margin-top:1.4rem">
      <a class="chip<?= $fCat === '' ? ' on' : '' ?>" href="<?= e($chipUrl('')) ?>">All</a>
      <?php foreach ($categories as $cat): ?><a class="chip<?= $fCat === $cat ? ' on' : '' ?>" href="<?= e($chipUrl($cat)) ?>"><?= e($cat) ?></a><?php endforeach; ?>
    </div>
    <p class="result-count"><?= count($cars) ?> car<?= count($cars) === 1 ? '' : 's' ?> found</p>
    <div class="grid g3" id="grid">
      <?php foreach ($cars as $i => $car):
        $isBusy   = in_array((int) $car['id'], $busy, true);
        $bookable = $car['availability'] === 'Available' && !$isBusy;
      ?>
      <article class="car-card glass" style="animation:up .6s <?= $i * 50 ?>ms both" data-cat="<?= e($car['category']) ?>" data-name="<?= e($car['car_name']) ?>" data-desc="<?= e($car['description']) ?>" data-img="images/<?= e($car['image']) ?>">
        <div class="photo tile" tabindex="0" role="button" aria-label="Open <?= e($car['car_name']) ?>">
          <?= car_image_tag($car['image'], $car['car_name']) ?>
          <div class="ov"><small><?= e($car['category']) ?></small><b><?= e($car['car_name']) ?></b></div>
        </div>
        <div class="info">
          <div class="car-top"><h3><a href="car-details.php?id=<?= (int) $car['id'] . $dateQuery ?>"><?= e($car['car_name']) ?></a></h3>
            <?= $isBusy && $car['availability'] === 'Available' ? '<span class="badge badge-warn">Booked for your dates</span>' : availability_badge($car['availability']) ?></div>
          <p class="car-cat"><?= e($car['category']) ?> · <?= e($car['transmission']) ?> · <?= (int) $car['seats'] ?> seats</p>
          <div class="car-meta"><?= render_stars($car['rating']) ?><div class="car-price"><?= e(peso($car['price_per_day'])) ?> <small>/ day</small></div></div>
          <div class="car-actions">
            <a class="btn btn-ghost btn-sm" href="car-details.php?id=<?= (int) $car['id'] . $dateQuery ?>">Details</a>
            <?php if ($bookable): ?>
              <a class="btn btn-chrome btn-sm" href="booking.php?car=<?= (int) $car['id'] . $dateQuery ?>">Book Now</a>
            <?php else: ?>
              <button class="btn btn-ghost btn-sm btn-off" type="button" disabled><?= $car['availability'] === 'Available' ? 'Booked' : e($car['availability']) ?></button>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if (!$cars): ?><p class="muted center">No cars match your filters. Try clearing some of them.</p><?php endif; ?>
  </div>
</main>
<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="Car photo viewer">
  <button class="lb-btn lb-close" id="lb-close" aria-label="Close" data-icon="x"></button>
  <button class="lb-btn lb-prev" id="lb-prev" aria-label="Previous" data-icon="left"></button>
  <button class="lb-btn lb-next" id="lb-next" aria-label="Next" data-icon="right"></button>
  <div class="lb-box" id="lb-box"></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
