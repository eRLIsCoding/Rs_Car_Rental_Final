<?php
require __DIR__ . '/../includes/admin_check.php';
$carF = (int) ($_GET['car'] ?? 0);
$showCancelled = !empty($_GET['cancelled']);
admin_handle_booking_post($pdo, (int) $currentAdmin['id'], 'calendar.php?' . http_build_query(array_filter(['m' => req_str($_GET, 'm'), 'car' => $carF ?: null, 'cancelled' => $showCancelled ? 1 : null])));

$m = req_str($_GET, 'm');
$first = DateTimeImmutable::createFromFormat('!Y-m-d', preg_match('/^\d{4}-\d{2}$/', $m) ? $m . '-01' : date('Y-m-01')) ?: new DateTimeImmutable('first day of this month');
$gridStart = $first->modify('-' . (int) $first->format('w') . ' days');
$last      = $first->modify('last day of this month');
$gridEnd   = $last->modify('+' . (6 - (int) $last->format('w')) . ' days');
$prev = $first->modify('-1 month')->format('Y-m');
$next = $first->modify('+1 month')->format('Y-m');

$sql = "SELECT b.id, b.car_id, b.start_date, b.end_date, b.total_days, b.total_price, b.payment_method, b.payment_status, b.booking_status, b.admin_note,
               u.full_name, u.phone, c.car_name
          FROM bookings b JOIN users u ON u.id = b.user_id JOIN cars c ON c.id = b.car_id
         WHERE b.start_date <= ? AND b.end_date >= ?" . ($carF ? ' AND b.car_id = ?' : '') . ($showCancelled ? '' : " AND b.booking_status <> 'Cancelled'") . ' ORDER BY b.start_date, b.id';
$params = [$gridEnd->format('Y-m-d'), $gridStart->format('Y-m-d')];
if ($carF) { $params[] = $carF; }
$st = $pdo->prepare($sql);
$st->execute($params);
$bookings = $st->fetchAll();
$cars = $pdo->query('SELECT id, car_name FROM cars ORDER BY car_name')->fetchAll();

// overlap detection (should never happen because the system blocks it, but legacy data may contain it)
$overlaps = [];
foreach ($bookings as $i => $a) {
    foreach ($bookings as $j => $b2) {
        if ($j <= $i || $a['car_id'] !== $b2['car_id']) { continue; }
        if (in_array($a['booking_status'], ['Pending', 'Confirmed'], true) && in_array($b2['booking_status'], ['Pending', 'Confirmed'], true)
            && $a['start_date'] < $b2['end_date'] && $a['end_date'] > $b2['start_date']) {
            $overlaps[] = '#' . $a['id'] . ' and #' . $b2['id'] . ' (' . $a['car_name'] . ')';
        }
    }
}

$detail = [];
foreach ($bookings as $b) {
    $detail[$b['id']] = [
        'id' => (int) $b['id'], 'customer' => $b['full_name'], 'phone' => $b['phone'] ?: '—', 'car' => $b['car_name'],
        'start' => fmt_date($b['start_date']), 'end' => fmt_date($b['end_date']), 'days' => (int) $b['total_days'], 'total' => peso($b['total_price']),
        'status' => $b['booking_status'], 'method' => $b['payment_method'], 'pay' => $b['payment_status'], 'note' => $b['admin_note'] ?: '',
    ];
}
$byDay = [];
foreach ($bookings as $b) {
    for ($d = new DateTimeImmutable($b['start_date']); $d <= new DateTimeImmutable($b['end_date']); $d = $d->modify('+1 day')) {
        $byDay[$d->format('Y-m-d')][] = $b;
    }
}
$qs = fn(array $x) => http_build_query(array_filter($x + ['car' => $carF ?: null, 'cancelled' => $showCancelled ? 1 : null]));
$today = date('Y-m-d');

admin_header('Booking Calendar', 'calendar');
?>
<form class="toolbar" method="get">
  <input type="hidden" name="m" value="<?= e($first->format('Y-m')) ?>">
  <div class="field"><label for="car">Car</label><select id="car" name="car" onchange="this.form.submit()"><option value="0">All cars</option><?php foreach ($cars as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $carF === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['car_name']) ?></option><?php endforeach; ?></select></div>
  <label class="check-inline" style="margin:0 0 .5rem"><input type="checkbox" name="cancelled" value="1"<?= $showCancelled ? ' checked' : '' ?> onchange="this.form.submit()"> Show cancelled</label>
</form>
<?php if ($overlaps): ?><div class="notice bad"><b>Overlapping bookings found:</b> <?= e(implode('; ', $overlaps)) ?>. Cancel one of each pair.</div><?php endif; ?>
<div class="cal-top">
  <a class="btn btn-ghost btn-sm" href="calendar.php?<?= e($qs(['m' => $prev])) ?>">← Prev</a>
  <h2><?= e($first->format('F Y')) ?></h2>
  <a class="btn btn-ghost btn-sm" href="calendar.php?<?= e($qs(['m' => $next])) ?>">Next →</a>
  <a class="btn btn-ghost btn-sm" href="calendar.php?<?= e($qs(['m' => date('Y-m')])) ?>">Today</a>
</div>
<div class="cal-legend-a"><span class="st-Pending"><i></i>Pending</span><span class="st-Confirmed"><i></i>Confirmed</span><span class="st-Cancelled"><i></i>Cancelled</span><span class="st-Completed"><i></i>Completed</span><span>● = payment awaiting review</span></div>
<div class="acal">
  <div class="acal-dow"><?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d): ?><div><?= $d ?></div><?php endforeach; ?></div>
  <div class="acal-grid">
  <?php for ($d = $gridStart; $d <= $gridEnd; $d = $d->modify('+1 day')): $ds = $d->format('Y-m-d'); ?>
    <div class="acal-cell<?= $d->format('m') !== $first->format('m') ? ' out' : '' ?><?= $ds === $today ? ' today' : '' ?>">
      <span class="dn"><?= $d->format('j') ?></span>
      <?php foreach ($byDay[$ds] ?? [] as $b): $isStart = $b['start_date'] === $ds || $d->format('w') === '0'; ?>
        <button type="button" class="bchip st-<?= e($b['booking_status']) ?><?= $b['start_date'] !== $ds ? ' cont' : '' ?><?= $b['payment_status'] === 'Pending' ? ' pay-pend' : '' ?>" data-b="<?= (int) $b['id'] ?>" title="#<?= (int) $b['id'] ?> <?= e($b['full_name']) ?> · <?= e($b['car_name']) ?> · <?= e($b['booking_status']) ?>"><?= $isStart ? e(explode(' ', $b['full_name'])[0]) . ' · ' . e($b['car_name']) : '&nbsp;' ?></button>
      <?php endforeach; ?>
    </div>
  <?php endfor; ?>
  </div>
</div>
<p class="muted small" style="margin-top:.8rem">Click a booking to see its details. Pending and Confirmed bookings block the car; the system rejects any new booking (or confirmation) that would overlap.</p>

<script type="application/json" id="bk-data"><?= json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
  const data = JSON.parse(document.getElementById("bk-data").textContent || "{}");
  document.querySelectorAll(".bchip").forEach(function (chip) {
    chip.addEventListener("click", function () {
      const b = data[chip.dataset.b]; if (!b) return;
      const box = document.createElement("div"); box.className = "mdl";
      const card = document.createElement("div"); card.className = "mdl-box wide"; box.appendChild(card);
      const h = document.createElement("h3"); h.textContent = "Booking #" + b.id + " · " + b.status; card.appendChild(h);
      const dl = document.createElement("dl"); dl.className = "kv";
      [["Customer", b.customer], ["Phone", b.phone], ["Car", b.car], ["Booking status", b.status], ["Start date", b.start], ["End date", b.end], ["Days", b.days], ["Total", b.total],
       ["Payment method", b.method], ["Payment status", b.pay]].concat(b.note ? [["Note", b.note]] : []).forEach(function (r) {
        const d = document.createElement("div"), dt = document.createElement("dt"), dd = document.createElement("dd"); dt.textContent = r[0]; dd.textContent = r[1]; d.append(dt, dd); dl.appendChild(d);
      });
      card.appendChild(dl);
      const row = document.createElement("div"); row.className = "mdl-actions";
      const view = document.createElement("a"); view.className = "btn btn-chrome"; view.href = "booking-view.php?id=" + b.id; view.textContent = "Open full details";
      const close = document.createElement("button"); close.type = "button"; close.className = "btn btn-ghost"; close.textContent = "Close";
      row.append(close, view); card.appendChild(row); document.body.appendChild(box);
      const done = function () { box.remove(); document.removeEventListener("keydown", esc); }, esc = function (e) { if (e.key === "Escape") done(); };
      close.onclick = done; box.onclick = function (e) { if (e.target === box) done(); }; document.addEventListener("keydown", esc); close.focus();
    });
  });
});
</script>
<?php admin_footer(); ?>
