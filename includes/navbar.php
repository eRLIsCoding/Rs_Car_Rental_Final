<?php
/**
 * Navigation - built on the server from the PHP session, so the correct links show on first paint.
 *   Visitor : Home, Our Cars, About Us, Contact, Log In, Sign Up
 *   Customer: Home, Our Cars, Calendar, Dashboard (hidden on the dashboard itself), My Bookings, Profile, avatar, Log Out
 *   Admin   : Home, Our Cars, Admin Dashboard, Log Out
 */
$navPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
// Sub-pages highlight their parent menu item.
$navParent = [
    'car-details.php'          => 'gallery.php',
    'booking.php'              => 'gallery.php',
    'booking-confirmation.php' => 'bookings.php',
];
$navActive = $navParent[$navPage] ?? $navPage;

$navUser = null;
if (is_customer()) {
    $navUser = $currentUser ?? null;
    if (!$navUser) {
        $st = db()->prepare('SELECT id, first_name, full_name, profile_picture FROM users WHERE id = ? LIMIT 1');
        $st->execute([(int) $_SESSION['user_id']]);
        $navUser = $st->fetch() ?: null;
    }
}

// Notifications for the bell: the latest 8 and how many are unread.
$navNotes = []; $navUnread = 0;
if (is_customer()) {
    $nq = db()->prepare('SELECT message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 8');
    $nq->execute([(int) $_SESSION['user_id']]);
    $navNotes = $nq->fetchAll();
    $uq = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $uq->execute([(int) $_SESSION['user_id']]);
    $navUnread = (int) $uq->fetchColumn();
}

if (is_admin()) {
    $navLinks = [['index.php', 'Home'], ['gallery.php', 'Our Cars'], ['admin/index.php', 'Admin Dashboard']];
} elseif (is_customer()) {
    $navLinks = [['index.php', 'Home'], ['gallery.php', 'Our Cars'], ['calendar.php', 'Calendar']];
    if ($navPage !== 'dashboard.php') {                 // never show "Dashboard" while on the dashboard
        $navLinks[] = ['dashboard.php', 'Dashboard'];
    }
    $navLinks[] = ['bookings.php', 'My Bookings'];
    $navLinks[] = ['profile.php', 'Profile'];
} else {
    $navLinks = [['index.php', 'Home'], ['gallery.php', 'Our Cars'], ['index.php#about', 'About Us'], ['index.php#contact', 'Contact']];
}
?>
<header class="nav"><div class="nav-in container">
  <a class="brand" href="index.php" aria-label="RS CAR RENTAL - home"><img class="logo" src="images/logo.png" alt="" width="50" height="50"><span>RS CAR RENTAL</span></a>
  <nav class="nav-links" id="nav-links">
    <?php foreach ($navLinks as [$href, $label]): ?>
      <a class="nl <?= ($href === $navActive) ? 'on' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <span class="nav-auth" id="nav-auth">
      <?php if (is_logged_in()): ?>
        <?php if ($navUser): ?>
        <div class="bell-wrap">
          <button type="button" class="bell" id="bell" aria-label="Notifications<?= $navUnread ? ', ' . $navUnread . ' new' : '' ?>" aria-haspopup="true" aria-expanded="false">
            <svg viewBox="0 0 512 512" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="30" stroke-linecap="round" stroke-linejoin="round"><path d="M130 215V270C130 330 110 380 45 437H467C402 380 382 330 382 270V215A126 126 0 0 0 130 215Z"/><path d="M226 65V50A30 30 0 0 1 286 50V65"/><path d="M197 437A59 59 0 0 0 315 437"/><path d="M108 62A95 95 0 0 0 46 213"/><path d="M404 62A95 95 0 0 1 466 213"/></svg>
            <?php if ($navUnread): ?><span class="bell-count" id="bell-count"><?= $navUnread > 9 ? '9+' : $navUnread ?></span><?php endif; ?>
          </button>
          <div class="bell-menu" id="bell-menu" role="menu" hidden>
            <div class="bell-head">Notifications</div>
            <?php if (!$navNotes): ?><p class="bell-empty">No notifications yet.</p><?php endif; ?>
            <ul>
              <?php foreach ($navNotes as $n): ?>
                <li class="<?= $n['is_read'] ? '' : 'new' ?>">
                  <?= notif_icon($n['message']) ?>
                  <div class="nbody">
                    <?= $n['link'] ? '<a href="' . e($n['link']) . '">' . e($n['message']) . '</a>' : '<span>' . e($n['message']) . '</span>' ?>
                    <small><?= e(fmt_datetime($n['created_at'])) ?></small>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
            <a class="bell-all" href="dashboard.php">View all on dashboard</a>
            <form id="bell-read" method="post" action="api/notifications.php" hidden><?= csrf_field() ?></form>
          </div>
        </div>
        <a class="nav-avatar" href="profile.php" aria-label="My profile"><?= avatar_html($navUser) ?></a>
        <?php endif; ?>
        <form method="post" action="logout.php" data-confirm="Are you sure you want to log out?" data-confirm-title="Log out" data-confirm-ok="Log Out"><?= csrf_field() ?><button class="btn btn-ghost" type="submit" id="nav-logout">Log Out</button></form>
      <?php else: ?>
        <a class="btn btn-ghost" href="login.php">Log In</a><a class="btn btn-chrome" href="signup.php">Sign Up</a>
      <?php endif; ?>
    </span>
  </nav>
  <button class="nav-toggle" id="nav-toggle" aria-label="Menu" aria-expanded="false" data-icon="menu"></button>
</div></header>
