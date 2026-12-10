<?php
/**
 * Admin page frame: sidebar + content. Usage in every admin page:
 *   require __DIR__ . '/../includes/admin_check.php';
 *   ... handle POST ...
 *   admin_header('Page title', 'cars');       // second argument = highlighted menu item
 *   ... page content ...
 *   admin_footer(['../js/something.js']);
 */
function admin_header(string $title, string $active): void
{
    global $currentAdmin, $pdo;
    $pendingBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Pending'")->fetchColumn();
    $pendingVerify   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE verification_status = 'Pending'")->fetchColumn();
    $items = [
        ['index',        'index.php',        'Dashboard',         'dash',    0],
        ['cars',         'cars.php',         'Cars',              'car',     0],
        ['calendar',     'calendar.php',     'Booking Calendar',  'cal',     0],
        ['bookings',     'bookings.php',     'Manage Bookings',   'list',    $pendingBookings],
        ['verification', 'verification.php', 'User Verification', 'shield',  $pendingVerify],
        ['users',        'users.php',        'User Records',      'users',   0],
        ['analytics',    'analytics.php',    'Analytics',         'chart',   0],
        ['settings',     'settings.php',     'Settings',          'gear',    0],
    ];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= e($title) ?> | RS CAR RENTAL Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="../images/favicon.png">
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin.css">
</head>
<body class="admin">
<div class="adm">
  <aside class="adm-side" id="adm-side">
    <a class="adm-brand" href="index.php"><img class="logo" src="../images/logo.png" alt="" width="42" height="42"><span>RS CAR RENTAL<small>Admin</small></span></a>
    <nav class="adm-nav" aria-label="Admin navigation">
      <?php foreach ($items as [$key, $href, $label, $icon, $badge]): ?>
        <a class="adm-link<?= $key === $active ? ' on' : '' ?>" href="<?= e($href) ?>"><i data-icon="<?= e($icon) ?>"></i><span><?= e($label) ?></span><?php if ($badge > 0): ?><b class="adm-count"><?= $badge ?></b><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="adm-foot">
      <a class="adm-link" href="../index.php"><i data-icon="globe"></i><span>View website</span></a>
      <p class="adm-who"><?= e($currentAdmin['name']) ?><small><?= e($currentAdmin['email']) ?></small></p>
      <form method="post" action="../logout.php" data-confirm="Are you sure you want to log out?" data-confirm-title="Log out" data-confirm-ok="Log Out"><?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-block" type="submit">Log Out</button></form>
    </div>
  </aside>
  <main class="adm-main">
    <h1 class="adm-title"><?= e($title) ?></h1>
    <?= flash_render() ?>
<?php
}

function admin_footer(array $scripts = []): void
{
    ?>
  </main>
</div>
<script src="../js/ui.js"></script>
<?php foreach ($scripts as $src): ?><script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** A GET/POST-safe helper used by admin list pages: current query string with some keys replaced. */
function admin_url(string $page, array $params): string
{
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return $page . ($params ? '?' . http_build_query($params) : '');
}

/** Escape a string for use in a LIKE pattern. */
function like_escape(string $s): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
}

/** Horizontal bar chart (pure HTML/CSS, no external library). $rows = [label => number]. */
function bar_chart(array $rows, ?callable $fmt = null): string
{
    if (!$rows) {
        return '<p class="muted">No data yet.</p>';
    }
    $max = max(array_map('floatval', $rows)) ?: 1;
    $out = '<div class="hbars">';
    foreach ($rows as $label => $value) {
        $pct = max(2, round((float) $value / $max * 100));
        $txt = $fmt ? $fmt($value) : (string) $value;
        $out .= '<div class="hbar"><span class="hbar-l" title="' . e($label) . '">' . e($label) . '</span>'
              . '<span class="hbar-t"><i style="width:' . $pct . '%"></i></span><b>' . e($txt) . '</b></div>';
    }
    return $out . '</div>';
}
