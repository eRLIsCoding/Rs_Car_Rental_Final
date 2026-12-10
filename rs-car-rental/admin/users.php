<?php
require __DIR__ . '/../includes/admin_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(req_str($_POST, 'action'), ['deactivate', 'activate'], true)) {
    if (!csrf_check()) {
        flash_set('bad', 'Your session expired. Please try again.');
    } else {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $act = req_str($_POST, 'action') === 'activate' ? 1 : 0;
        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$act, $uid]);
        flash_set('good', $act ? 'Account re-activated.' : 'Account deactivated. The customer can no longer log in.');
    }
    redirect('users.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

$q = mb_substr(req_str($_GET, 'q'), 0, 60);
$vs = req_str($_GET, 'verification');
$ac = req_str($_GET, 'active');
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 25;
$where = []; $params = [];
if ($q !== '') {
    $l = '%' . like_escape($q) . '%';
    $where[] = '(u.full_name LIKE ? OR u.first_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.id = ?)';
    array_push($params, $l, $l, $l, $l, ctype_digit($q) ? (int) $q : 0);
}
if (in_array($vs, ['Unsubmitted', 'Pending', 'Verified', 'Rejected'], true)) { $where[] = 'u.verification_status = ?'; $params[] = $vs; } else { $vs = ''; }
if ($ac === '1' || $ac === '0') { $where[] = 'u.is_active = ?'; $params[] = (int) $ac; } else { $ac = ''; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$cnt = $pdo->prepare('SELECT COUNT(*) FROM users u' . $w);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$st = $pdo->prepare('SELECT u.id, u.first_name, u.full_name, u.birthday, u.email, u.phone, u.profile_picture, u.verification_status, u.is_active, u.created_at FROM users u' . $w . ' ORDER BY u.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute($params);
$rows = $st->fetchAll();
$keep = ['q' => $q, 'verification' => $vs, 'active' => $ac];

admin_header('User Records', 'users');
?>
<form class="toolbar" method="get">
  <div class="field grow"><label for="q">Search</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="ID, name, email or phone"></div>
  <div class="field"><label for="verification">Verification</label><select id="verification" name="verification"><option value="">All</option><?php foreach (['Unsubmitted' => 'Not submitted', 'Pending' => 'Pending', 'Verified' => 'Approved', 'Rejected' => 'Rejected'] as $k => $label): ?><option value="<?= $k ?>"<?= $vs === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="active">Account</label><select id="active" name="active"><option value="">All</option><option value="1"<?= $ac === '1' ? ' selected' : '' ?>>Active</option><option value="0"<?= $ac === '0' ? ' selected' : '' ?>>Deactivated</option></select></div>
  <button class="btn btn-chrome btn-sm" type="submit">Filter</button><a class="btn btn-ghost btn-sm" href="users.php">Reset</a>
</form>
<div class="tbl-wrap"><table class="tbl" style="min-width:980px"><thead><tr><th>ID</th><th>Photo</th><th>First name</th><th>Full name</th><th>Birthday</th><th>Age</th><th>Email</th><th>Phone</th><th>Verification</th><th>Registered</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $u): ?>
  <tr<?= $u['is_active'] ? '' : ' style="opacity:.6"' ?>>
    <td><?= (int) $u['id'] ?></td><td><?= avatar_html($u, '../', 'sm') ?></td><td><?= e(first_name_of($u)) ?></td><td><b><?= e($u['full_name']) ?></b><?= $u['is_active'] ? '' : ' <span class="badge badge-off">Deactivated</span>' ?></td>
    <td class="nowrap"><?= $u['birthday'] ? e(fmt_date($u['birthday'])) : '—' ?></td><td><?= $u['birthday'] ? (int) calc_age($u['birthday']) : '—' ?></td>
    <td><?= e($u['email']) ?></td><td class="nowrap"><?= e($u['phone'] ?: '—') ?></td><td><?= verify_badge($u['verification_status']) ?></td><td class="nowrap"><?= e(fmt_date(substr($u['created_at'], 0, 10))) ?></td>
    <td class="acts"><a class="btn btn-ghost btn-xs" href="user-view.php?id=<?= (int) $u['id'] ?>">View</a><a class="btn btn-ghost btn-xs" href="user-view.php?id=<?= (int) $u['id'] ?>#edit">Edit</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><?php if ($u['is_active']): ?>
        <button class="btn btn-ghost btn-xs btn-danger-o" type="submit" name="action" value="deactivate" data-danger data-confirm="Deactivate <?= e($u['full_name']) ?>? They will not be able to log in." data-confirm-title="Deactivate account" data-confirm-ok="Deactivate">Deactivate</button>
        <?php else: ?><button class="btn btn-ghost btn-xs" type="submit" name="action" value="activate">Activate</button><?php endif; ?></form></td>
  </tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="11" class="empty-row">No users found.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="pager"><span><?= $total ?> user<?= $total === 1 ? '' : 's' ?></span>
  <?php for ($p = 1; $p <= $pages; $p++): ?><?= $p === $page ? '<span class="cur">' . $p . '</span>' : '<a href="' . e(admin_url('users.php', $keep + ['page' => $p])) . '">' . $p . '</a>' ?><?php endfor; ?></div>
<?php admin_footer(); ?>
