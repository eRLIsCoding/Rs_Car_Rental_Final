<?php
require __DIR__ . '/../includes/admin_check.php';

$id  = (int) ($_GET['id'] ?? $_POST['car_id'] ?? 0);
$car = $id ? find_car($pdo, $id) : null;
if ($id && !$car) {
    flash_set('bad', 'Car not found.');
    redirect('cars.php');
}
$v = $car ?: ['car_name' => '', 'brand' => '', 'model' => '', 'category' => '', 'year' => date('Y'), 'transmission' => 'Automatic', 'fuel_type' => 'Gasoline',
              'seats' => 5, 'price_per_day' => '', 'min_price_city' => 0, 'min_price_outside' => 0, 'description' => '', 'image' => 'placeholder.svg', 'availability' => 'Available', 'featured' => 0, 'rating' => 0];
$errors = [];

if (post_too_large()) {
    $errors['image'] = 'The image is too large (maximum ' . UPLOAD_MAX_MB . ' MB).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect('car-form.php' . ($id ? '?id=' . $id : ''));
    }
    foreach (['car_name', 'brand', 'model', 'category', 'transmission', 'fuel_type', 'availability'] as $k) {
        $v[$k] = trim(preg_replace('/\s+/', ' ', (string) req_str($_POST, $k)));
    }
    $v['year'] = (int) ($_POST['year'] ?? 0);
    $v['seats'] = (int) ($_POST['seats'] ?? 0);
    $v['price_per_day'] = trim((string) ($_POST['price_per_day'] ?? ''));
    $v['min_price_city'] = trim((string) ($_POST['min_price_city'] ?? ''));
    $v['min_price_outside'] = trim((string) ($_POST['min_price_outside'] ?? ''));
    $v['description'] = trim((string) ($_POST['description'] ?? ''));
    $v['featured'] = !empty($_POST['featured']) ? 1 : 0;

    if ($v['car_name'] === '' || mb_strlen($v['car_name']) > 120) { $errors['car_name'] = 'Enter the car name / model (up to 120 characters).'; }
    if ($v['brand'] === '' || mb_strlen($v['brand']) > 60)  { $errors['brand'] = 'Enter the brand.'; }
    if ($v['model'] === '' || mb_strlen($v['model']) > 60)  { $errors['model'] = 'Enter the model.'; }
    if ($v['category'] === '' || mb_strlen($v['category']) > 60) { $errors['category'] = 'Enter the car type / category.'; }
    if ($v['year'] < 1980 || $v['year'] > (int) date('Y') + 1) { $errors['year'] = 'Enter a valid year.'; }
    if (!in_array($v['transmission'], ['Automatic', 'Manual'], true)) { $errors['transmission'] = 'Choose a transmission.'; }
    if ($v['fuel_type'] === '' || mb_strlen($v['fuel_type']) > 30) { $errors['fuel_type'] = 'Enter the fuel type.'; }
    if ($v['seats'] < 1 || $v['seats'] > 60) { $errors['seats'] = 'Enter the seating capacity (1–60).'; }
    if (!is_numeric($v['price_per_day']) || (float) $v['price_per_day'] <= 0 || (float) $v['price_per_day'] > 9999999) { $errors['price_per_day'] = 'Enter a price per day greater than 0.'; }
    foreach (['min_price_city', 'min_price_outside'] as $mk) {
        if ($v[$mk] === '' || !is_numeric($v[$mk]) || (float) $v[$mk] < 0 || (float) $v[$mk] > 9999999) { $errors[$mk] = 'Enter a minimum charge of 0 or more (0 = no minimum).'; }
    }
    if (!in_array($v['availability'], ['Available', 'Reserved', 'Unavailable'], true)) { $errors['availability'] = 'Choose an availability status.'; }
    if ($v['description'] === '' || mb_strlen($v['description']) > 5000) { $errors['description'] = 'Enter a description (up to 5000 characters).'; }

    // unique name
    if (!isset($errors['car_name'])) {
        $u = $pdo->prepare('SELECT id FROM cars WHERE car_name = ? AND id <> ? LIMIT 1');
        $u->execute([$v['car_name'], $id]);
        if ($u->fetch()) { $errors['car_name'] = 'Another car already uses this name.'; }
    }
    $chk = check_upload('image', 'car', !$id);   // required for a new car, optional when editing
    if (!$chk['ok']) { $errors['image'] = $chk['error']; }

    if (!$errors) {
        $imageValue = $car ? $car['image'] : 'placeholder.svg';
        $newName = null;
        if (empty($chk['empty'])) {
            $newName = store_upload($chk, 'car');
            if (!$newName) { $errors['image'] = 'Could not save the image.'; }
            else { $imageValue = 'cars/' . $newName; }
        }
        if (!$errors) {
            $price = round((float) $v['price_per_day'], 2);
            $minCity = round((float) $v['min_price_city'], 2); $minOutside = round((float) $v['min_price_outside'], 2);
            if ($car) {
                $pdo->prepare('UPDATE cars SET car_name=?, brand=?, model=?, category=?, year=?, transmission=?, fuel_type=?, seats=?, price_per_day=?, min_price_city=?, min_price_outside=?, description=?, image=?, availability=?, featured=? WHERE id=?')
                    ->execute([$v['car_name'], $v['brand'], $v['model'], $v['category'], $v['year'], $v['transmission'], $v['fuel_type'], $v['seats'], $price, $minCity, $minOutside, $v['description'], $imageValue, $v['availability'], $v['featured'], $id]);
                if ($newName && strpos((string) $car['image'], 'cars/') === 0) { delete_upload('car', substr($car['image'], 5)); }
                flash_set('good', $v['car_name'] . ' was updated.');
            } else {
                $pdo->prepare('INSERT INTO cars (car_name, brand, model, category, year, transmission, fuel_type, seats, price_per_day, min_price_city, min_price_outside, description, image, availability, featured) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$v['car_name'], $v['brand'], $v['model'], $v['category'], $v['year'], $v['transmission'], $v['fuel_type'], $v['seats'], $price, $minCity, $minOutside, $v['description'], $imageValue, $v['availability'], $v['featured']]);
                flash_set('good', $v['car_name'] . ' was added.');
            }
            redirect('cars.php');
        }
    }
}
$cats = $pdo->query('SELECT DISTINCT category FROM cars ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);

function cf(string $name, string $label, $value, array $errors, string $type = 'text', string $extra = ''): string
{
    return '<div class="field' . (isset($errors[$name]) ? ' bad' : '') . '"><label for="' . e($name) . '">' . e($label) . '</label><input id="' . e($name) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e((string) $value) . '" ' . $extra . '><span class="err">' . e($errors[$name] ?? '') . '</span></div>';
}
admin_header($car ? 'Edit Car' : 'Add Car', 'cars');
?>
<form class="panel" method="post" action="car-form.php<?= $id ? '?id=' . $id : '' ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?><input type="hidden" name="car_id" value="<?= $id ?>">
  <div class="form-grid">
    <div class="full"><?= cf('car_name', 'Car name / model (shown to customers)', $v['car_name'], $errors, 'text', 'maxlength="120" required') ?></div>
    <?= cf('brand', 'Brand', $v['brand'], $errors, 'text', 'maxlength="60" required') ?>
    <?= cf('model', 'Model', $v['model'], $errors, 'text', 'maxlength="60" required') ?>
    <?= cf('year', 'Year', $v['year'], $errors, 'number', 'min="1980" max="' . (date('Y') + 1) . '" required') ?>
    <div class="field<?= isset($errors['category']) ? ' bad' : '' ?>"><label for="category">Car type / category</label><input id="category" name="category" list="cat-list" value="<?= e($v['category']) ?>" maxlength="60" required><datalist id="cat-list"><?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist><span class="err"><?= e($errors['category'] ?? '') ?></span></div>
    <div class="field<?= isset($errors['transmission']) ? ' bad' : '' ?>"><label for="transmission">Transmission</label><select id="transmission" name="transmission"><?php foreach (['Automatic', 'Manual'] as $t): ?><option<?= $v['transmission'] === $t ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select><span class="err"><?= e($errors['transmission'] ?? '') ?></span></div>
    <?= cf('fuel_type', 'Fuel type', $v['fuel_type'], $errors, 'text', 'maxlength="30" required') ?>
    <?= cf('seats', 'Seating capacity', $v['seats'], $errors, 'number', 'min="1" max="60" required') ?>
    <?= cf('price_per_day', 'Price per day (₱)', $v['price_per_day'], $errors, 'number', 'min="1" step="0.01" required') ?>
    <?= cf('min_price_city', 'Minimum charge within the city (₱)', $v['min_price_city'], $errors, 'number', 'min="0" step="0.01"') ?>
    <?= cf('min_price_outside', 'Minimum charge outside the city (₱)', $v['min_price_outside'], $errors, 'number', 'min="0" step="0.01"') ?>
    <div class="field<?= isset($errors['availability']) ? ' bad' : '' ?>"><label for="availability">Availability status</label><select id="availability" name="availability"><?php foreach (['Available', 'Reserved', 'Unavailable'] as $a): ?><option<?= $v['availability'] === $a ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select><span class="err"><?= e($errors['availability'] ?? '') ?></span></div>
    <div class="field full<?= isset($errors['description']) ? ' bad' : '' ?>"><label for="description">Description</label><textarea id="description" name="description" rows="5" maxlength="5000" required><?= e($v['description']) ?></textarea><span class="err"><?= e($errors['description'] ?? '') ?></span></div>
    <div class="field full<?= isset($errors['image']) ? ' bad' : '' ?>"><label for="image">Car image (<?= e(upload_allowed_text('car')) ?>, max <?= (int) UPLOAD_MAX_MB ?> MB)<?= $car ? ' — leave empty to keep the current image' : '' ?></label>
      <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><span class="err"><?= e($errors['image'] ?? '') ?></span>
      <?php if ($car): ?><p class="hint">Current image:</p><img class="car-form-prev" src="../images/<?= e($car['image']) ?>" alt="" onerror="this.onerror=null;this.src='../images/placeholder.svg'"><?php endif; ?></div>
  </div>
  <label class="check-inline"><input type="checkbox" name="featured" value="1"<?= !empty($v['featured']) ? ' checked' : '' ?>> Show in “Featured Cars” on the home page</label>
  <div class="act-row"><button class="btn btn-chrome" type="submit"><?= $car ? 'Save Changes' : 'Add Car' ?></button><a class="btn btn-ghost" href="cars.php">Cancel</a></div>
</form>
<?php admin_footer(); ?>
