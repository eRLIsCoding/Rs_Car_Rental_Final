<?php
require __DIR__ . '/../includes/admin_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect('cars.php');
    }
    $action = req_str($_POST, 'action');
    $id = (int) ($_POST['car_id'] ?? 0);
    $car = find_car($pdo, $id);
    if (!$car) {
        flash_set('bad', 'Car not found.');
    } elseif ($action === 'availability') {
        $new = req_str($_POST, 'availability');
        if (in_array($new, ['Available', 'Reserved', 'Unavailable'], true)) {
            $pdo->prepare('UPDATE cars SET availability = ? WHERE id = ?')->execute([$new, $id]);
            flash_set('good', $car['car_name'] . ' is now ' . $new . '.');
        }
    } elseif ($action === 'delete') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE car_id = ?");
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            flash_set('bad', $car['car_name'] . ' has bookings, so it cannot be deleted (this keeps booking history intact). Set it to Unavailable instead to remove it from rentals.');
        } else {
            $pdo->prepare('DELETE FROM cars WHERE id = ?')->execute([$id]);
            if (strpos((string) $car['image'], 'cars/') === 0) {
                delete_upload('car', substr($car['image'], 5));
            }
            flash_set('good', $car['car_name'] . ' was deleted.');
        }
    }
    redirect('cars.php');
}

$q = mb_substr(req_str($_GET, 'q'), 0, 60);
$fa = req_str($_GET, 'availability');
$where = []; $params = [];
if ($q !== '') { $where[] = '(car_name LIKE ? OR brand LIKE ? OR model LIKE ? OR category LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l, $l, $l); }
if (in_array($fa, ['Available', 'Reserved', 'Unavailable'], true)) { $where[] = 'availability = ?'; $params[] = $fa; } else { $fa = ''; }
$st = $pdo->prepare('SELECT c.*, (SELECT COUNT(*) FROM bookings b WHERE b.car_id = c.id) AS booking_count FROM cars c' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.id DESC');
$st->execute($params);
$cars = $st->fetchAll();

admin_header('Cars', 'cars');
?>
<form class="toolbar" method="get">
  <div class="field grow"><label for="q">Search</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Name, brand, model or type"></div>
  <div class="field"><label for="availability">Availability</label><select id="availability" name="availability"><option value="">All</option><?php foreach (['Available', 'Reserved', 'Unavailable'] as $a): ?><option<?= $fa === $a ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
  <button class="btn btn-ghost btn-sm" type="submit">Filter</button><a class="btn btn-chrome btn-sm" href="car-form.php">Add Car</a>
</form>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Photo</th><th>Car</th><th>Type</th><th>Year</th><th>Trans.</th><th>Seats</th><th class="num">Price / day</th><th>Rating</th><th>Availability</th><th></th></tr></thead><tbody>
<?php foreach ($cars as $c): ?>
  <tr>
    <td><img class="thumb" src="../images/<?= e($c['image']) ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src='../images/placeholder.svg'"></td>
    <td><b><?= e($c['car_name']) ?></b><br><small class="muted"><?= e($c['brand']) ?> <?= e($c['model']) ?></small></td>
    <td><?= e($c['category']) ?></td><td><?= (int) $c['year'] ?></td><td><?= e($c['transmission']) ?></td><td><?= (int) $c['seats'] ?></td>
    <td class="num"><?= e(peso($c['price_per_day'])) ?></td><td><?= number_format((float) $c['rating'], 1) ?></td>
    <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="availability"><input type="hidden" name="car_id" value="<?= (int) $c['id'] ?>">
      <select name="availability" onchange="this.form.submit()" aria-label="Availability of <?= e($c['car_name']) ?>"><?php foreach (['Available', 'Reserved', 'Unavailable'] as $a): ?><option<?= $c['availability'] === $a ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></form></td>
    <td class="acts"><a class="btn btn-ghost btn-xs" href="car-form.php?id=<?= (int) $c['id'] ?>">Edit</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="car_id" value="<?= (int) $c['id'] ?>">
        <button class="btn btn-ghost btn-xs btn-danger-o" type="submit" data-danger data-confirm="Delete <?= e($c['car_name']) ?>? This cannot be undone." data-confirm-title="Delete car" data-confirm-ok="Delete Car">Delete</button></form></td>
  </tr>
<?php endforeach; if (!$cars): ?><tr><td colspan="10" class="empty-row">No cars found.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="muted small" style="margin-top:.8rem"><?= count($cars) ?> car<?= count($cars) === 1 ? '' : 's' ?>. A car that already has bookings cannot be deleted; set it to Unavailable instead.</p>
<?php admin_footer(); ?>
