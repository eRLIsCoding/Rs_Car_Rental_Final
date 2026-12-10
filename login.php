<?php
require __DIR__ . '/includes/bootstrap.php';

if (is_admin()) {
    redirect('admin/index.php');
}
if (is_customer()) {
    redirect('dashboard.php');
}

$next     = safe_next(req_str($_GET, 'next', req_str($_POST, 'next')));
$errors   = [];
$msg      = '';
$msgGood  = false;
if (!empty($_SESSION['flash'])) {                       // e.g. "You have been logged out." or a Google sign-in notice
    $msg     = $_SESSION['flash']['message'];
    $msgGood = $_SESSION['flash']['type'] === 'good';
    unset($_SESSION['flash']);
}
$email    = '';
$remember = ($_SERVER['REQUEST_METHOD'] !== 'POST') || !empty($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $msg = ''; $msgGood = false;
    if (!csrf_check()) {
        $msg = 'Your session expired. Please try again.';
    } else {
        $email = strtolower(req_str($_POST, 'email'));
        $pw    = (string) ($_POST['password'] ?? '');

        if ($email === '') {
            $errors['email'] = 'Enter your email address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($pw === '') {
            $errors['password'] = 'Enter your password.';
        }

        if (!$errors) {
            $pdo = db();
            // 1) Admin accounts (back office)
            $ad = $pdo->prepare('SELECT id, name, email, password FROM admins WHERE email = ? LIMIT 1');
            $ad->execute([$email]);
            $admin = $ad->fetch();

            if ($admin) {
                if (!password_verify($pw, $admin['password'])) {
                    $errors['password'] = 'Incorrect password. Please try again.';
                } else {
                    if (password_needs_rehash($admin['password'], PASSWORD_DEFAULT)) {
                        $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $admin['id']]);
                    }
                    $pdo->prepare('UPDATE admins SET last_login_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $admin['id']]);
                    login_admin($admin, $remember);
                    redirect('admin/index.php');                      // Admin -> Admin Dashboard
                }
            } else {
                // 2) Customer accounts
                $st = $pdo->prepare('SELECT id, full_name, email, password, is_active FROM users WHERE email = ? LIMIT 1');
                $st->execute([$email]);
                $user = $st->fetch();

                if (!$user) {
                    $errors['email'] = 'No account was found with that email address.';
                } elseif ($user['password'] === null) {
                    $msg = 'This account was created with Google. Use "Continue with Google" to sign in.';
                } elseif (!password_verify($pw, $user['password'])) {
                    $errors['password'] = 'Incorrect password. Please try again.';
                } elseif (!(int) $user['is_active']) {
                    $msg = 'This account has been deactivated. Please contact RS Car Rental.';
                } else {
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $user['id']]);
                    }
                    login_user($user, $remember);
                    redirect($next !== '' ? $next : 'dashboard.php');   // Customer -> Customer Dashboard
                }
            }
        }
    }
}

$nextQuery = $next !== '' ? '?next=' . urlencode($next) : '';
$pageTitle = 'Log In | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="auth-wrap"><div class="auth-card glass">
  <div class="center"><a class="brand brand-stack" href="index.php"><img class="logo" src="images/logo.png" alt="" width="96" height="96"><span>RS CAR RENTAL</span></a><h1 class="chrome-text">Welcome Back</h1><p class="muted">Log in to your RS CAR RENTAL account</p></div>
  <form id="login-form" method="post" action="login.php<?= e($nextQuery) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <div class="field<?= isset($errors['email']) ? ' bad' : '' ?>"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" value="<?= e($email) ?>"><span class="err" data-err="email"><?= e($errors['email'] ?? '') ?></span></div>
    <div class="field<?= isset($errors['password']) ? ' bad' : '' ?>"><label for="password">Password</label><div class="pw"><input id="password" name="password" type="password" autocomplete="current-password"><button type="button" class="pw-toggle" data-toggle="password" aria-label="Show password"></button></div><span class="err" data-err="password"><?= e($errors['password'] ?? '') ?></span></div>
    <div class="row"><label class="check"><input type="checkbox" id="remember" name="remember" value="1"<?= $remember ? ' checked' : '' ?>> Remember me</label><a href="#" id="forgot">Forgot password?</a></div>
    <p class="form-msg<?= $msg ? ($msgGood ? ' good' : ' bad') : '' ?>" id="msg" role="alert"><?= e($msg) ?></p>
    <button class="btn btn-chrome btn-block" id="submit" type="submit">Log In</button>
  </form>
  <div class="or">OR</div>
  <a class="btn btn-ghost btn-block btn-google" id="google" href="google-login.php<?= e($nextQuery) ?>"><span data-icon="google"></span> Continue with Google</a>
  <p class="switch">Don't have an account? <a href="signup.php<?= e($nextQuery) ?>">Sign Up</a></p>
</div></main>
<?php $showFooter = false; $extraScripts = ['js/forms.js']; require __DIR__ . '/includes/footer.php'; ?>
