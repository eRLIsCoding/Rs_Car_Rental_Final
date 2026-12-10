<?php
/**
 * Sign-up asks only for the account credentials (email + password).
 * Personal details and identification documents are submitted later from the customer profile (Account verification)
 * and reviewed by an administrator. Until then the account can browse but cannot book.
 */
require __DIR__ . '/includes/bootstrap.php';

if (is_admin()) {
    redirect('admin/index.php');
}
if (is_customer()) {
    redirect('dashboard.php');
}

$errors = [];
$msg    = '';
$v      = ['email' => '', 'terms' => false];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $msg = 'Your session expired. Please try again.';
    } else {
        $v['email'] = strtolower(req_str($_POST, 'email'));
        $pw         = (string) ($_POST['password'] ?? '');
        $confirm    = (string) ($_POST['confirm_password'] ?? '');
        $v['terms'] = !empty($_POST['terms']);

        if ($v['email'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($pw) < 8 || !preg_match('/[A-Z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
            $errors['password'] = 'Password needs 8+ characters, an uppercase letter and a number.';
        }
        if ($confirm === '' || !hash_equals($pw, $confirm)) {
            $errors['confirm'] = 'Passwords do not match.';
        }
        if (!$v['terms']) {
            $errors['terms'] = 'Please accept the Terms and Conditions.';
        }

        $pdo = db();
        if (!isset($errors['email'])) {
            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chk->execute([$v['email']]);
            $ad = $pdo->prepare('SELECT id FROM admins WHERE email = ? LIMIT 1');
            $ad->execute([$v['email']]);
            if ($chk->fetch() || $ad->fetch()) {
                $errors['email'] = 'An account with this email already exists.';
            }
        }

        if (!$errors) {
            try {
                // Temporary display name until the customer submits their real details in the profile.
                $name = placeholder_name_from_email($v['email']);
                $uid = rs_insert_user($pdo, ['first_name', 'full_name', 'email', 'password', 'verification_status'],
                    [$name, $name, $v['email'], password_hash($pw, PASSWORD_DEFAULT), 'Unsubmitted']);

                login_user(['id' => $uid, 'full_name' => $name, 'email' => $v['email']], true);
                $_SESSION['show_verify_popup'] = true;   // dashboard shows the one-time "verify before booking" pop-up
                redirect('dashboard.php');
            } catch (Throwable $ex) {
                if ($ex instanceof PDOException && $ex->getCode() === '23000') {
                    $errors['email'] = 'An account with this email already exists.';
                } else {
                    $msg = APP_DEBUG ? 'Could not create the account: ' . $ex->getMessage() : 'Could not create the account. Please try again.';
                }
            }
        }
    }
}

/** One text input row. */
function su_field(string $id, string $name, string $label, string $type, string $value, array $errors, string $extra = ''): string
{
    $bad = isset($errors[$id]) ? ' bad' : '';
    return '<div class="field' . $bad . '"><label for="' . e($id) . '">' . e($label) . '</label>'
         . '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '" ' . $extra . '>'
         . '<span class="err" data-err="' . e($id) . '">' . e($errors[$id] ?? '') . '</span></div>';
}

$pageTitle = 'Sign Up | RS CAR RENTAL';
require __DIR__ . '/includes/header.php';
?>
<main class="auth-wrap"><div class="auth-card glass">
  <div class="center"><a class="brand brand-stack" href="index.php"><img class="logo" src="images/logo.png" alt="" width="96" height="96"><span>RS CAR RENTAL</span></a><h1 class="chrome-text">Create Account</h1><p class="muted">Sign up with your email and password. You will verify your identity after you log in.</p></div>

  <form id="signup-form" method="post" action="signup.php" novalidate>
    <?= csrf_field() ?>
    <?= su_field('email', 'email', 'Email address', 'email', $v['email'], $errors, 'autocomplete="email" maxlength="190"') ?>

    <div class="field<?= isset($errors['password']) ? ' bad' : '' ?>"><label for="password">Password</label><div class="pw"><input id="password" name="password" type="password" autocomplete="new-password"><button type="button" class="pw-toggle" data-toggle="password" aria-label="Show password"></button></div>
      <div class="rules" id="rules"><span data-rule="len">8+ characters</span><span data-rule="up">Uppercase letter</span><span data-rule="num">Number</span></div><span class="err" data-err="password"><?= e($errors['password'] ?? '') ?></span></div>

    <div class="field<?= isset($errors['confirm']) ? ' bad' : '' ?>"><label for="confirm">Confirm password</label><div class="pw"><input id="confirm" name="confirm_password" type="password" autocomplete="new-password"><button type="button" class="pw-toggle" data-toggle="confirm" aria-label="Show password"></button></div><span class="err" data-err="confirm"><?= e($errors['confirm'] ?? '') ?></span></div>

    <div class="row" style="margin-bottom:0"><label class="check"><input type="checkbox" id="terms" name="terms" value="1"<?= $v['terms'] ? ' checked' : '' ?>> <span>I agree to the Terms and Conditions.</span></label></div>
    <span class="err" data-err="terms"><?= e($errors['terms'] ?? '') ?></span>

    <p class="form-msg<?= $msg ? ' bad' : '' ?>" id="msg" role="alert"><?= e($msg) ?></p>
    <button class="btn btn-chrome btn-block" type="submit" id="submit">Create Account</button>
  </form>
  <p class="switch">Already have an account? <a href="login.php">Log In</a></p>
</div></main>
<?php $showFooter = false; $extraScripts = ['js/signup.js']; require __DIR__ . '/includes/footer.php'; ?>
