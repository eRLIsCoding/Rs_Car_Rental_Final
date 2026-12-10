<?php
require __DIR__ . '/../includes/admin_check.php';
admin_handle_verification_post($pdo, (int) $currentAdmin['id'], 'verification.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));

// Filter values are the stored statuses; the label shown to people is "Approved" for Verified.
$statusLabels = ['Pending' => 'Pending', 'Verified' => 'Approved', 'Rejected' => 'Rejected'];
$q = mb_substr(req_str($_GET, 'q'), 0, 60);
$status = req_str($_GET, 'status');
$where = ["u.verification_status <> 'Unsubmitted'"]; $params = [];
if (isset($statusLabels[$status])) { $where[] = 'u.verification_status = ?'; $params[] = $status; } else { $status = ''; }
if ($q !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l, $l); }
$st = $pdo->prepare('SELECT u.* FROM users u WHERE ' . implode(' AND ', $where) . " ORDER BY FIELD(u.verification_status, 'Pending', 'Rejected', 'Verified'), u.updated_at DESC LIMIT 200");
$st->execute($params);
$rows = $st->fetchAll();

admin_header('User Verification', 'verification');
?>
<form class="toolbar" method="get">
  <div class="field grow"><label for="q">Search</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Name, email or phone"></div>
  <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">All submitted</option><?php foreach ($statusLabels as $s => $label): ?><option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
  <button class="btn btn-chrome btn-sm" type="submit">Filter</button><a class="btn btn-ghost btn-sm" href="verification.php">Reset</a>
</form>
<p class="muted small">Check that the ID and driver's license match the name, birthday and photo of the account holder before you approve. Rejecting asks for a reason that the customer will see.</p>
<div class="tbl-wrap"><table class="tbl" style="min-width:1000px"><thead><tr><th>Customer</th><th>Birthday</th><th>Age</th><th>ID type</th><th>Documents</th><th>Last change</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $u): ?>
  <tr>
    <td><div class="who"><?= avatar_html($u, '../') ?><div><b><?= e($u['full_name']) ?></b><small><?= e($u['email']) ?></small><small><?= e($u['phone'] ?: 'No contact number') ?></small></div></div></td>
    <td class="nowrap"><?= $u['birthday'] ? e(fmt_date($u['birthday'])) : '—' ?></td>
    <td><?= $u['birthday'] ? (int) calc_age($u['birthday']) : '—' ?></td>
    <td><?= e($u['valid_id_type'] ?: '—') ?></td>
    <td class="nowrap"><?= $u['valid_id'] ? '<a class="btn btn-ghost btn-xs" target="_blank" rel="noopener" href="../file.php?t=id&amp;u=' . (int) $u['id'] . '">View ID</a>' : '<small class="muted">no ID</small>' ?>
      <?= $u['drivers_license'] ? '<a class="btn btn-ghost btn-xs" target="_blank" rel="noopener" href="../file.php?t=license&amp;u=' . (int) $u['id'] . '">View license</a>' : '<small class="muted">no license</small>' ?></td>
    <td class="nowrap"><?= e(fmt_datetime($u['updated_at'])) ?></td>
    <td><?= verify_badge($u['verification_status']) ?><?= $u['verification_status'] === 'Rejected' && $u['rejection_reason'] ? '<br><small class="muted">Reason: ' . e($u['rejection_reason']) . '</small>' : '' ?></td>
    <td class="acts"><?= admin_verification_buttons($u) ?><a class="btn btn-ghost btn-xs" href="user-view.php?id=<?= (int) $u['id'] ?>">Details</a></td>
  </tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" class="empty-row">No submissions found.</td></tr><?php endif; ?>
</tbody></table></div>
<?php admin_footer(); ?>
