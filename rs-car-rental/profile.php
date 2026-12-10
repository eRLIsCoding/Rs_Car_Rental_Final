<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_check.php';
require __DIR__ . '/includes/verification.php';
$pdo = db();
$uid = (int) $currentUser['id'];

$infoErrors = $pwErrors = $picErrors = [];
$vv = verification_defaults($currentUser);   // verification form values
$vErrs = [];
$vFormError = '';
$v = [
    'first_name' => $currentUser['first_name'], 'full_name' => $currentUser['full_name'],
    'birthday'   => (string) $currentUser['birthday'], 'phone' => (string) $currentUser['phone'],
];
$nameRe = '/^[\p{L}][\p{L}\p{M}\s.\'-]*$/u';

if (post_too_large()) {
    flash_set('bad', 'Those files are too large. Each file must be under ' . UPLOAD_MAX_MB . ' MB.');
    redirect('profile.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = req_str($_POST, 'action');
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
        redirect('profile.php');
    }

    if ($action === 'info') {
        $v['first_name'] = trim(preg_replace('/\s+/', ' ', (string) req_str($_POST, 'first_name')));
        $v['full_name']  = trim(preg_replace('/\s+/', ' ', (string) req_str($_POST, 'full_name')));
        $v['birthday']   = req_str($_POST, 'birthday');
        $v['phone']      = trim((string) req_str($_POST, 'phone'));
        if (mb_strlen($v['first_name']) < 2 || mb_strlen($v['first_name']) > 60 || !preg_match($nameRe, $v['first_name'])) {
            $infoErrors['first_name'] = 'Enter your first name (letters only).';
        }
        if (mb_strlen($v['full_name']) < 3 || mb_strlen($v['full_name']) > 120 || !preg_match($nameRe, $v['full_name'])) {
            $infoErrors['full_name'] = 'Enter your full name.';
        }
        $age = null;
        if (!parse_ymd($v['birthday'])) {
            $infoErrors['birthday'] = 'Choose your birthday.';
        } else {
            $age = calc_age($v['birthday']);
            if ($age < MIN_AGE || $age > 100 || parse_ymd($v['birthday']) > new DateTimeImmutable('today')) {
                $infoErrors['birthday'] = 'You must be at least ' . MIN_AGE . ' years old to rent a car.';
            }
        }
        if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $v['phone'])) {
            $infoErrors['phone'] = 'Enter a valid contact number.';
        }
        if (!$infoErrors) {
            $pdo->prepare('UPDATE users SET first_name = ?, full_name = ?, birthday = ?, phone = ? WHERE id = ?')
                ->execute([$v['first_name'], $v['full_name'], $v['birthday'], $v['phone'], $uid]);
            flash_set('good', 'Your profile has been updated.');
            redirect('profile.php');
        }
    } elseif ($action === 'picture') {
        $chk = check_upload('profile_picture', 'profile', true);
        if (!$chk['ok']) {
            $picErrors['profile_picture'] = $chk['error'];
        } else {
            $name = store_upload($chk, 'profile');
            if (!$name) {
                $picErrors['profile_picture'] = 'Could not save the picture. Please try again.';
            } else {
                $pdo->prepare('UPDATE users SET profile_picture = ? WHERE id = ?')->execute([$name, $uid]);
                delete_upload('profile', $currentUser['profile_picture']);
                flash_set('good', 'Profile picture updated.');
                redirect('profile.php');
            }
        }
    } elseif ($action === 'verification') {
        if ($currentUser['verification_status'] === 'Pending') {
            flash_set('bad', 'Your details are already under review. Please wait for the administrator\'s decision.');
            redirect('profile.php#verification');
        }
        $res = verification_handle_post($pdo, $currentUser, $vv, $vErrs);
        if ($res['ok']) {
            flash_set('good', 'Your details and documents were submitted. An administrator will review them shortly.');
            redirect('profile.php#verification');
        }
        $vFormError = $res['error'];
    } elseif ($action === 'password') {
        $st = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $st->execute([$uid]);
        $hash = $st->fetchColumn();
        $cur  = (string) ($_POST['current_password'] ?? '');
        $new  = (string) ($_POST['new_password'] ?? '');
        $conf = (string) ($_POST['confirm_password'] ?? '');
        if ($hash !== null && $hash !== false && !password_verify($cur, $hash)) {
            $pwErrors['current_password'] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[0-9]/', $new)) {
            $pwErrors['new_password'] = 'Use 8+ characters with an uppercase letter and a number.';
        }
        if (!hash_equals($new, $conf)) {
            $pwErrors['confirm_password'] = 'Passwords do not match.';
        }
        if (!$pwErrors) {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash_set('good', 'Your password has been changed.');
            redirect('profile.php');
        }
    }
}

$vs       = $currentUser['verification_status'];
$maxBirth = (new DateTimeImmutable('today'))->modify('-' . MIN_AGE . ' years')->format('Y-m-d');
$hasOnFile = !empty($currentUser['birthday']) || !empty($currentUser['valid_id']) || !empty($currentUser['drivers_license']);
$bookings = user_bookings($pdo, $uid);
$ageNow   = calc_age($currentUser['birthday']);
$pageTitle = 'Profile | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="dash"><div class="container narrow">
  <?= flash_render() ?>
  <p class="eyebrow">Member area</p>
  <h1 class="chrome-text page-h1">My Profile</h1>

  <div class="profile-head glass booking-form">
    <?= avatar_html($currentUser, '', 'lg') ?>
    <div><h2><?= e($currentUser['full_name']) ?></h2><p class="muted"><?= e($currentUser['email']) ?><?= $ageNow !== null ? ' · ' . $ageNow . ' years old' : '' ?></p>
      <div class="badge-row"><span>Verification:</span> <?= verify_badge($vs) ?></div>
      <div class="badge-row"><span>User ID:</span> <span class="badge badge-mute"><?= e($currentUser['user_code']) ?></span></div></div>
  </div>

  <?= verification_status_notice($currentUser) ?>

  <form class="glass booking-form" method="post" action="profile.php" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="info">
    <h3>Personal information</h3>
    <div class="two">
      <div class="field<?= isset($infoErrors['first_name']) ? ' bad' : '' ?>"><label for="first_name">First name</label><input id="first_name" name="first_name" type="text" value="<?= e($v['first_name']) ?>" maxlength="60"><span class="err"><?= e($infoErrors['first_name'] ?? '') ?></span></div>
      <div class="field<?= isset($infoErrors['full_name']) ? ' bad' : '' ?>"><label for="full_name">Full name</label><input id="full_name" name="full_name" type="text" value="<?= e($v['full_name']) ?>" maxlength="120"><span class="err"><?= e($infoErrors['full_name'] ?? '') ?></span></div>
    </div>
    <div class="two">
      <div class="field<?= isset($infoErrors['birthday']) ? ' bad' : '' ?>"><label for="birthday">Birthday</label><input id="birthday" name="birthday" type="date" max="<?= e(date('Y-m-d')) ?>" value="<?= e($v['birthday']) ?>"><span class="err"><?= e($infoErrors['birthday'] ?? '') ?></span></div>
      <div class="field"><label>Age (automatic)</label><input type="text" value="<?= $ageNow !== null ? (int) $ageNow . ' years old' : '—' ?>" readonly></div>
    </div>
    <div class="two">
      <div class="field"><label for="p-email">Email address</label><input id="p-email" type="email" value="<?= e($currentUser['email']) ?>" readonly></div>
      <div class="field<?= isset($infoErrors['phone']) ? ' bad' : '' ?>"><label for="phone">Contact number</label><input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>" autocomplete="tel"><span class="err"><?= e($infoErrors['phone'] ?? '') ?></span></div>
    </div>
    <button class="btn btn-chrome" type="submit" style="margin-top:1.2rem">Save Changes</button>
  </form>

  <form class="glass booking-form" method="post" action="profile.php" enctype="multipart/form-data" style="margin-top:1.5rem" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="picture">
    <h3>Profile picture</h3>
    <div class="field<?= isset($picErrors['profile_picture']) ? ' bad' : '' ?>"><label for="profile_picture">Upload or change picture (<?= e(upload_allowed_text('profile')) ?>, max <?= (int) UPLOAD_MAX_MB ?> MB)</label>
      <input id="profile_picture" name="profile_picture" type="file" accept="image/jpeg,image/png,image/webp"><span class="err"><?= e($picErrors['profile_picture'] ?? '') ?></span></div>
    <button class="btn btn-chrome" type="submit" style="margin-top:1.2rem">Upload Picture</button>
  </form>

  <div class="glass booking-form" style="margin-top:1.5rem" id="verification">
    <div id="verify-watch" data-status="<?= e($vs) ?>" hidden></div>
    <h3>Account verification</h3>
    <p class="muted small">Submit your personal information, a valid government ID and your driver's license. An administrator must approve them before you can book a car.</p>
    <?php if ($vs === 'Pending'): ?>
      <h4>Submitted information</h4>
      <?= vf_summary($currentUser) ?>
      <p class="muted small">Your details are locked while an administrator reviews them. The result will appear here and on your dashboard.</p>
    <?php else: ?>
      <?php if ($hasOnFile && $vs !== 'Rejected'): ?>
        <h4>Submitted information</h4>
        <?= vf_summary($currentUser) ?>
      <?php endif; ?>
      <?php if ($vFormError !== ''): ?><p class="form-msg bad" role="alert"><?= e($vFormError) ?></p><?php endif; ?>
      <?php if ($vs === 'Verified'): ?>
        <details class="verify-more"<?= ($vErrs || $vFormError !== '') ? ' open' : '' ?>>
          <summary>Update my details or documents</summary>
          <p class="notice warn">Changing your details or documents sends your account back to <b>Pending</b> until an administrator approves them again. You cannot book while it is pending.</p>
          <?= vf_form($vv, $vErrs, $currentUser, $maxBirth) ?>
            <button class="btn btn-chrome" type="submit" style="margin-top:1.2rem">Submit changes for review</button>
          </form>
        </details>
      <?php else: ?>
        <?= vf_form($vv, $vErrs, $currentUser, $maxBirth) ?>
          <button class="btn btn-chrome" type="submit" style="margin-top:1.2rem"><?= $vs === 'Rejected' ? 'Resubmit for Verification' : 'Submit for Verification' ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <form class="glass booking-form" method="post" action="profile.php" novalidate style="margin-top:1.5rem">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <h3>Change password</h3>
    <div class="field<?= isset($pwErrors['current_password']) ? ' bad' : '' ?>"><label for="cp">Current password</label><input id="cp" name="current_password" type="password" autocomplete="current-password"><span class="err"><?= e($pwErrors['current_password'] ?? '') ?></span></div>
    <div class="field<?= isset($pwErrors['new_password']) ? ' bad' : '' ?>"><label for="np">New password</label><input id="np" name="new_password" type="password" autocomplete="new-password"><span class="err"><?= e($pwErrors['new_password'] ?? '') ?></span></div>
    <div class="field<?= isset($pwErrors['confirm_password']) ? ' bad' : '' ?>"><label for="cf">Confirm new password</label><input id="cf" name="confirm_password" type="password" autocomplete="new-password"><span class="err"><?= e($pwErrors['confirm_password'] ?? '') ?></span></div>
    <button class="btn btn-chrome" type="submit" style="margin-top:1.2rem">Update Password</button>
  </form>

  <div class="glass booking-form" style="margin-top:1.5rem">
    <h3>Booking history</h3>
    <?php if (!$bookings): ?><p class="muted">No bookings yet. <a class="lnk" href="gallery.php">Browse our cars</a>.</p>
    <?php else: ?><div class="tbl-scroll"><table class="mini-tbl"><thead><tr><th>#</th><th>Car</th><th>Dates</th><th>Total</th><th>Status</th><th>Payment</th><th></th></tr></thead><tbody>
      <?php foreach ($bookings as $b): ?><tr><td><?= (int) $b['id'] ?></td><td><?= e($b['car_name']) ?></td><td><?= e(fmt_date($b['start_date'])) ?> – <?= e(fmt_date($b['end_date'])) ?></td><td><?= e(peso($b['total_price'])) ?></td><td><?= status_badge($b['booking_status']) ?></td><td><?= payment_badge($b['payment_status'], $b['payment_method']) ?></td><td><a class="lnk" href="booking-confirmation.php?id=<?= (int) $b['id'] ?>">Details</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div>
</div></main>
<?php $showFooter = false; $extraScripts = ['js/verify-watch.js', 'js/verification.js']; require __DIR__ . '/includes/footer.php'; ?>
