<?php
require __DIR__ . '/../includes/admin_check.php';
$id = (int) ($_GET['id'] ?? $_POST['user_id'] ?? 0);
$back = 'user-view.php?id=' . $id;
admin_handle_verification_post($pdo, (int) $currentAdmin['id'], $back);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = req_str($_POST, 'action');
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect($back);
    }
    if ($action === 'deactivate' || $action === 'activate') {
        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$action === 'activate' ? 1 : 0, $id]);
        flash_set('good', $action === 'activate' ? 'Account re-activated.' : 'Account deactivated. The customer can no longer log in.');
        redirect($back);
    }
    if ($action === 'edit') {
        $nameRe = '/^[\p{L}][\p{L}\p{M}\s.\'-]*$/u';
        $v = [];
        foreach (['first_name', 'full_name', 'birthday', 'phone', 'email'] as $k) { $v[$k] = trim(preg_replace('/\s+/', ' ', (string) req_str($_POST, $k))); }
        $v['email'] = strtolower($v['email']);
        if (mb_strlen($v['first_name']) < 2 || !preg_match($nameRe, $v['first_name'])) { $errors['first_name'] = 'Enter a valid first name.'; }
        if (mb_strlen($v['full_name']) < 3 || !preg_match($nameRe, $v['full_name'])) { $errors['full_name'] = 'Enter a valid full name.'; }
        $age = null;
        if ($v['birthday'] !== '') {
            if (!parse_ymd($v['birthday']) || parse_ymd($v['birthday']) > new DateTimeImmutable('today')) { $errors['birthday'] = 'Enter a valid birthday.'; }
            else { $age = calc_age($v['birthday']); }
        }
        if ($v['phone'] !== '' && !preg_match('/^[0-9+()\-\s]{7,30}$/', $v['phone'])) { $errors['phone'] = 'Enter a valid phone number.'; }
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) { $errors['email'] = 'Enter a valid email.'; }
        else {
            $d = $pdo->prepare('SELECT (SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?) + (SELECT COUNT(*) FROM admins WHERE email = ?)');
            $d->execute([$v['email'], $id, $v['email']]);
            if ((int) $d->fetchColumn() > 0) { $errors['email'] = 'That email is already used by another account.'; }
        }
        if (!$errors) {
            $pdo->prepare('UPDATE users SET first_name = ?, full_name = ?, birthday = ?, phone = ?, email = ? WHERE id = ?')
                ->execute([$v['first_name'], $v['full_name'], $v['birthday'] !== '' ? $v['birthday'] : null, $v['phone'] !== '' ? $v['phone'] : null, $v['email'], $id]);
            flash_set('good', 'User information updated.');
            redirect($back);
        }
    }
}

$st = $pdo->prepare('SELECT id, first_name, full_name, birthday, email, phone, profile_picture, valid_id, valid_id_type, drivers_license, verification_status, rejection_reason, verified_at, is_active, created_at FROM users WHERE id = ? LIMIT 1');
$st->execute([$id]);
$u = $st->fetch();
if (!$u) {
    flash_set('bad', 'User not found.');
    redirect('users.php');
}
$f = $errors ? $_POST : $u;
$hist = $pdo->prepare('SELECT r.*, a.name AS admin_name FROM verification_records r LEFT JOIN admins a ON a.id = r.admin_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 15');
$hist->execute([$id]);
$history = $hist->fetchAll();
$bk = $pdo->prepare('SELECT b.id, b.start_date, b.end_date, b.total_price, b.booking_status, b.payment_status, b.payment_method, c.car_name FROM bookings b JOIN cars c ON c.id = b.car_id WHERE b.user_id = ? ORDER BY b.id DESC LIMIT 20');
$bk->execute([$id]);
$books = $bk->fetchAll();
$isImg = fn($n) => $n && strtolower(pathinfo($n, PATHINFO_EXTENSION)) !== 'pdf';

admin_header($u['full_name'], 'users');
?>
<p><a class="lnk" href="users.php">← All users</a></p>
<div class="cols-2">
  <div class="panel">
    <div class="who" style="margin-bottom:1rem"><?= avatar_html($u, '../', 'lg') ?><div><b style="font-size:1.2rem"><?= e($u['full_name']) ?></b><small>User #<?= (int) $u['id'] ?> · registered <?= e(fmt_date(substr($u['created_at'], 0, 10))) ?></small>
      <div class="badge-row" style="margin-top:.4rem"><?= verify_badge($u['verification_status']) ?><?= $u['is_active'] ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Deactivated</span>' ?></div></div></div>
    <dl class="kv">
      <div><dt>First name</dt><dd><?= e(first_name_of($u)) ?></dd></div><div><dt>Birthday</dt><dd><?= $u['birthday'] ? e(fmt_date($u['birthday'])) : '—' ?></dd></div>
      <div><dt>Age</dt><dd><?= $u['birthday'] ? (int) calc_age($u['birthday']) : '—' ?></dd></div><div><dt>Phone</dt><dd><?= e($u['phone'] ?: '—') ?></dd></div>
      <div class="full"><dt>Email</dt><dd><?= e($u['email']) ?></dd></div>
      <?php if ($u['verification_status'] === 'Rejected' && $u['rejection_reason']): ?><div class="full"><dt>Rejection reason</dt><dd><?= e($u['rejection_reason']) ?></dd></div><?php endif; ?>
    </dl>
    <div class="act-row"><?= admin_verification_buttons($u) ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $id ?>"><?php if ($u['is_active']): ?>
        <button class="btn btn-ghost btn-xs btn-danger-o" type="submit" name="action" value="deactivate" data-danger data-confirm="Deactivate this account? The customer will not be able to log in." data-confirm-title="Deactivate account" data-confirm-ok="Deactivate">Deactivate Account</button>
        <?php else: ?><button class="btn btn-ghost btn-xs" type="submit" name="action" value="activate">Activate Account</button><?php endif; ?></form></div>
  </div>
  <div class="panel"><h2>Verification documents</h2>
    <div class="docs">
      <div class="doc"><h4>Valid ID<?= $u['valid_id_type'] ? ' · ' . e($u['valid_id_type']) : '' ?></h4>
        <?php if ($isImg($u['valid_id'])): ?><img src="../file.php?t=id&amp;u=<?= $id ?>" alt="Valid ID" loading="lazy"><?php elseif ($u['valid_id']): ?><p class="none">PDF document</p><?php else: ?><p class="none">Not uploaded</p><?php endif; ?>
        <?php if ($u['valid_id']): ?><a class="btn btn-ghost btn-xs" target="_blank" rel="noopener" href="../file.php?t=id&amp;u=<?= $id ?>">Open full size</a><?php endif; ?></div>
      <div class="doc"><h4>Driver's license</h4>
        <?php if ($isImg($u['drivers_license'])): ?><img src="../file.php?t=license&amp;u=<?= $id ?>" alt="Driver's license" loading="lazy"><?php elseif ($u['drivers_license']): ?><p class="none">PDF document</p><?php else: ?><p class="none">Not uploaded</p><?php endif; ?>
        <?php if ($u['drivers_license']): ?><a class="btn btn-ghost btn-xs" target="_blank" rel="noopener" href="../file.php?t=license&amp;u=<?= $id ?>">Open full size</a><?php endif; ?></div>
      <div class="doc"><h4>Profile picture</h4>
        <?php if ($u['profile_picture']): ?><img src="<?= e(profile_pic_url($u, '../')) ?>" alt="Profile picture" loading="lazy"><?php else: ?><p class="none">Not uploaded</p><?php endif; ?></div>
    </div>
  </div>
</div>

<form class="panel" method="post" id="edit" style="margin-top:1.2rem" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="user_id" value="<?= $id ?>">
  <h2>Edit user information</h2>
  <div class="form-grid">
    <?php foreach ([['first_name', 'First name', 'text'], ['full_name', 'Full name', 'text'], ['birthday', 'Birthday', 'date'], ['phone', 'Phone number', 'tel'], ['email', 'Email', 'email']] as [$k, $label, $type]): ?>
      <div class="field<?= isset($errors[$k]) ? ' bad' : '' ?>"><label for="f-<?= $k ?>"><?= $label ?></label><input id="f-<?= $k ?>" name="<?= $k ?>" type="<?= $type ?>" value="<?= e((string) ($f[$k] ?? '')) ?>"><span class="err"><?= e($errors[$k] ?? '') ?></span></div>
    <?php endforeach; ?>
  </div>
  <p class="muted small">Age is calculated from the birthday. Passwords cannot be viewed or changed here.</p>
  <div class="act-row"><button class="btn btn-chrome" type="submit">Save Changes</button></div>
</form>

<div class="cols-2" style="margin-top:1.2rem">
  <div class="panel"><h2>Verification history</h2>
    <?php if (!$history): ?><p class="muted">No records yet.</p><?php else: ?><ul class="notif"><?php foreach ($history as $h): ?><li><b><?= e($h['status']) ?></b><?= $h['reason'] ? ' — ' . e($h['reason']) : '' ?><small><?= e(fmt_datetime($h['created_at'])) ?><?= $h['admin_name'] ? ' · by ' . e($h['admin_name']) : '' ?></small></li><?php endforeach; ?></ul><?php endif; ?></div>
  <div class="panel"><h2>Bookings</h2>
    <?php if (!$books): ?><p class="muted">No bookings.</p><?php else: ?><ul class="notif"><?php foreach ($books as $b): ?><li><a href="booking-view.php?id=<?= (int) $b['id'] ?>">#<?= (int) $b['id'] ?> · <?= e($b['car_name']) ?></a> <?= status_badge($b['booking_status']) ?> <?= payment_badge($b['payment_status'], $b['payment_method']) ?><small><?= e(fmt_date($b['start_date'])) ?> – <?= e(fmt_date($b['end_date'])) ?> · <?= e(peso($b['total_price'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?></div>
</div>
<?php admin_footer(); ?>
