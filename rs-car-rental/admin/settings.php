<?php
require __DIR__ . '/../includes/admin_check.php';
$errors = []; $pwErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect('settings.php');
    }
    $action = req_str($_POST, 'action');
    if ($action === 'gcash') {
        $name = trim((string) req_str($_POST, 'gcash_name'));
        $num  = trim((string) req_str($_POST, 'gcash_number'));
        $how  = trim((string) ($_POST['gcash_instructions'] ?? ''));
        $pct  = (string) ($_POST['downpayment_percent'] ?? '');
        if ($name === '' || mb_strlen($name) > 100) { $errors['gcash_name'] = 'Enter the GCash account name.'; }
        if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $num)) { $errors['gcash_number'] = 'Enter the GCash number.'; }
        if (mb_strlen($how) > 1000) { $errors['gcash_instructions'] = 'Keep the instructions under 1000 characters.'; }
        if (!is_numeric($pct) || (float) $pct < 1 || (float) $pct > 100) { $errors['downpayment_percent'] = 'Enter a percentage from 1 to 100.'; }
        if (!$errors) {
            set_setting('gcash_name', $name); set_setting('gcash_number', $num); set_setting('gcash_instructions', $how); set_setting('downpayment_percent', (string) (float) $pct);
            flash_set('good', 'GCash payment settings saved.');
            redirect('settings.php');
        }
    } elseif ($action === 'password') {
        $st = $pdo->prepare('SELECT password FROM admins WHERE id = ?');
        $st->execute([(int) $currentAdmin['id']]);
        $hash = (string) $st->fetchColumn();
        $cur = (string) ($_POST['current_password'] ?? ''); $new = (string) ($_POST['new_password'] ?? ''); $conf = (string) ($_POST['confirm_password'] ?? '');
        if (!password_verify($cur, $hash)) { $pwErrors['current_password'] = 'Your current password is incorrect.'; }
        if (strlen($new) < 10 || !preg_match('/[A-Z]/', $new) || !preg_match('/[0-9]/', $new)) { $pwErrors['new_password'] = 'Use 10+ characters with an uppercase letter and a number.'; }
        if (!hash_equals($new, $conf)) { $pwErrors['confirm_password'] = 'Passwords do not match.'; }
        if (!$pwErrors) {
            $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), (int) $currentAdmin['id']]);
            session_regenerate_id(true);
            flash_set('good', 'Your admin password has been changed.');
            redirect('settings.php');
        }
    }
}
$s = settings_all(true);
$val = fn($k, $d = '') => $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k]) ? (string) $_POST[$k] : ($s[$k] ?? $d);

admin_header('Settings', 'settings');
?>
<div class="cols-2">
<form class="panel" method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="gcash">
  <h2>GCash payment details</h2><p class="muted small">Shown to customers who choose “GCash down payment”.</p>
  <div class="field<?= isset($errors['gcash_name']) ? ' bad' : '' ?>"><label for="gcash_name">GCash account name</label><input id="gcash_name" name="gcash_name" value="<?= e($val('gcash_name')) ?>"><span class="err"><?= e($errors['gcash_name'] ?? '') ?></span></div>
  <div class="field<?= isset($errors['gcash_number']) ? ' bad' : '' ?>"><label for="gcash_number">GCash number</label><input id="gcash_number" name="gcash_number" value="<?= e($val('gcash_number')) ?>"><span class="err"><?= e($errors['gcash_number'] ?? '') ?></span></div>
  <div class="field<?= isset($errors['downpayment_percent']) ? ' bad' : '' ?>"><label for="downpayment_percent">Down payment (% of the total price)</label><input id="downpayment_percent" name="downpayment_percent" type="number" min="1" max="100" step="1" value="<?= e($val('downpayment_percent', '30')) ?>"><span class="err"><?= e($errors['downpayment_percent'] ?? '') ?></span></div>
  <div class="field<?= isset($errors['gcash_instructions']) ? ' bad' : '' ?>"><label for="gcash_instructions">Payment instructions</label><textarea id="gcash_instructions" name="gcash_instructions" rows="4"><?= e($val('gcash_instructions')) ?></textarea><span class="err"><?= e($errors['gcash_instructions'] ?? '') ?></span></div>
  <div class="act-row"><button class="btn btn-chrome" type="submit">Save GCash Settings</button></div>
</form>
<form class="panel" method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="password">
  <h2>Change admin password</h2><p class="muted small">Signed in as <?= e($currentAdmin['email']) ?>. Change the default password right away.</p>
  <div class="field<?= isset($pwErrors['current_password']) ? ' bad' : '' ?>"><label for="cp">Current password</label><input id="cp" name="current_password" type="password" autocomplete="current-password"><span class="err"><?= e($pwErrors['current_password'] ?? '') ?></span></div>
  <div class="field<?= isset($pwErrors['new_password']) ? ' bad' : '' ?>"><label for="np">New password</label><input id="np" name="new_password" type="password" autocomplete="new-password"><span class="err"><?= e($pwErrors['new_password'] ?? '') ?></span></div>
  <div class="field<?= isset($pwErrors['confirm_password']) ? ' bad' : '' ?>"><label for="cf">Confirm new password</label><input id="cf" name="confirm_password" type="password" autocomplete="new-password"><span class="err"><?= e($pwErrors['confirm_password'] ?? '') ?></span></div>
  <div class="act-row"><button class="btn btn-chrome" type="submit">Update Password</button></div>
</form>
</div>
<?php admin_footer(); ?>
