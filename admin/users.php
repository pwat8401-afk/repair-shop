<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$me = require_role('admin');

// เปิด/ปิดใช้งานบัญชี
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if ($id === (int)$me['id']) {
        flash('ไม่สามารถปิดใช้งานบัญชีของตัวเองได้', 'error');
    } else {
        $st = db()->prepare('SELECT name, is_active FROM users WHERE id = ?');
        $st->execute([$id]);
        if ($u = $st->fetch()) {
            $new = $u['is_active'] ? 0 : 1;
            db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$new, $id]);
            log_activity($me['id'], ($new ? 'เปิด' : 'ปิด') . 'ใช้งานบัญชี ' . $u['name']);
            flash(($new ? 'เปิด' : 'ปิด') . 'ใช้งานบัญชี ' . $u['name'] . ' แล้ว');
        }
    }
    redirect('/admin/users.php');
}

// กรองตามบทบาท
$role = $_GET['role'] ?? '';
if (isset(ROLE_NAME[$role])) {
    $st = db()->prepare('SELECT * FROM users WHERE role = ? ORDER BY role, name');
    $st->execute([$role]);
} else {
    $role = '';
    $st = db()->query('SELECT * FROM users ORDER BY FIELD(role, \'owner\', \'staff\', \'admin\'), name');
}
$users = $st->fetchAll();

page_header('จัดการผู้ใช้', 'users');
?>
<div class="page-head">
  <div>
    <h1>จัดการผู้ใช้</h1>
    <p>ผู้ใช้ <?= count($users) ?> บัญชี</p>
  </div>
  <a href="<?= BASE_URL ?>/admin/user_form.php" class="btn">+ เพิ่มผู้ใช้</a>
</div>

<section class="card">
  <div class="form-actions" style="margin-bottom:16px">
    <a href="?role=" class="btn btn-sm <?= $role === '' ? '' : 'btn-outline' ?>">ทั้งหมด</a>
    <?php foreach (ROLE_NAME as $key => $label): ?>
      <a href="?role=<?= $key ?>" class="btn btn-sm <?= $role === $key ? '' : 'btn-outline' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>ชื่อ</th><th>อีเมล</th><th>บทบาท</th><th>ความถนัด</th><th>สถานะ</th><th>เข้าใช้ล่าสุด</th><th class="actions">จัดการ</th></tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= e($u['name']) ?></td>
          <td><?= e($u['email']) ?></td>
          <td><span class="badge role-<?= e($u['role']) ?>"><?= e(ROLE_NAME[$u['role']]) ?></span></td>
          <td><?= e($u['skills'] ?: '-') ?></td>
          <td class="<?= $u['is_active'] ? 'on' : 'off' ?>"><?= $u['is_active'] ? 'ใช้งานอยู่' : 'ปิดใช้งาน' ?></td>
          <td><?= $u['last_login_at'] ? e(date('d/m/Y H:i', strtotime($u['last_login_at']))) : '-' ?></td>
          <td class="actions">
            <a href="<?= BASE_URL ?>/admin/user_form.php?id=<?= (int)$u['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
            <?php if ((int)$u['id'] !== (int)$me['id']): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button type="submit" class="btn-link" style="<?= $u['is_active'] ? '' : 'color:var(--green)' ?>">
                  <?= $u['is_active'] ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?>
                </button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
