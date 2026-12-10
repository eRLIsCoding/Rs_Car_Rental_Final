<?php
/** Site footer + scripts. Optional: $extraScripts = ['js/gallery.js', ...] */
$extraScripts = $extraScripts ?? [];
$showFooter   = $showFooter ?? true;
?>
<?php if ($showFooter): ?>
<div id="site-footer"><footer class="footer"><div class="container foot-grid">
  <div><a class="brand" href="index.php"><img class="logo" src="images/logo.png" alt="" width="64" height="64"><span>RS CAR RENTAL</span></a><p class="muted">Luxury, comfort and freedom on every journey.</p>
    <div class="social"><a href="https://www.facebook.com/profile.php?id=61583121895734" aria-label="Facebook" data-icon="fb"></a><a href="#" aria-label="X" data-icon="tw"></a></div></div>
  <div><h4>Navigate</h4><a href="index.php">Home</a><a href="gallery.php">Our Cars</a><a href="index.php#about">About Us</a>
    <?php if (is_admin()): ?><a href="admin/index.php">Admin Dashboard</a><?php elseif (is_customer()): ?><a href="calendar.php">Calendar</a><a href="bookings.php">My Bookings</a><?php else: ?><a href="login.php">Log In</a><?php endif; ?></div>
  <div id="contact"><h4>Contact</h4><span><i data-icon="pin"></i> Wellspring 3 Pagsanjan falls St. Catalunan Pequeno, Davao City, Philippines, 8000</span><span><i data-icon="ph"></i> 0995-4208546 / 0936-668-9042</span><span><i data-icon="ml"></i> RS CAR RENTAL SERVICES</span></div></div>
  <div class="copy">© <?= date('Y') ?> RS CAR RENTAL. All rights reserved.</div></footer></div>
<?php endif; ?>
<script src="js/ui.js"></script>
<?php if (is_customer()) { $extraScripts[] = 'js/notifications.js'; } ?>
<?php foreach ($extraScripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
