<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$me = require_role('admin');

// จำนวนผู้ใช้แยกตามบทบาท
$counts = ['owner' => 0, 'staff' => 0, 'admin' => 0];
foreach (db()->query('SELECT role, COUNT(*) c FROM users WHERE is_active = 1 GROUP BY role') as $r) {
    $counts[$r['role']] = (int)$r['c'];
}
$jobCount = (int)db()->query('SELECT COUNT(*) FROM jobs')->fetchColumn();

// ประวัติการใช้งานล่าสุด
$logs = db()->query(
    'SELECT l.action, l.created_at, u.name
       FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
      ORDER BY l.id DESC LIMIT 10'
)->fetchAll();

page_header('ภาพรวมระบบ', 'overview');
?>
<div class="page-head">
  <div>
    <h1>ภาพรวมระบบ</h1>
    <p>สวัสดีคุณ<?= e($me['name']) ?></p>
  </div>
  <a href="<?= BASE_URL ?>/admin/user_form.php" class="btn">+ เพิ่มผู้ใช้</a>
</div>

<div class="stats">
  <div class="stat"><span>เจ้าของร้าน</span><strong><?= $counts['owner'] ?></strong></div>
  <div class="stat"><span>พนักงาน</span><strong><?= $counts['staff'] ?></strong></div>
  <div class="stat"><span>ผู้ดูแลระบบ</span><strong><?= $counts['admin'] ?></strong></div>
  <div class="stat"><span>งานซ่อมทั้งหมด</span><strong><?= $jobCount ?></strong></div>
</div>

<section class="card">
  <h2>การใช้งานล่าสุด</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>เวลา</th><th>ผู้ใช้</th><th>การกระทำ</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td><?= e(date('d/m/Y H:i', strtotime($l['created_at']))) ?></td>
          <td><?= e($l['name'] ?? '-') ?></td>
          <td><?= e($l['action']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?>
        <tr><td colspan="3" style="color:var(--muted)">ยังไม่มีข้อมูล</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
