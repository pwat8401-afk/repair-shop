<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
$me = require_role('owner');

$count = fn(string $where) => (int)db()->query("SELECT COUNT(*) FROM jobs WHERE $where")->fetchColumn();
$stats = [
    ['งานรับเข้าวันนี้',     $count('DATE(received_at) = CURDATE()')],
    ['รอแจกจ่าย',          $count("status = 'waiting'")],
    ['รอพนักงานตอบรับ',     $count("status = 'assigned'")],
    ['กำลังซ่อม / รออะไหล่', $count("status IN ('in_progress', 'waiting_parts')")],
];

$latest = db()->query(
    'SELECT j.*, c.name AS customer_name, u.name AS staff_name
       FROM jobs j JOIN customers c ON c.id = j.customer_id LEFT JOIN users u ON u.id = j.assigned_to
      ORDER BY j.id DESC LIMIT 8'
)->fetchAll();

page_header('แดชบอร์ด', 'dashboard');
?>
<div class="page-head">
  <div>
    <h1>แดชบอร์ด</h1>
    <p><?= e(thai_date(date('Y-m-d'))) ?> · สวัสดีคุณ<?= e($me['name']) ?></p>
  </div>
  <a href="<?= BASE_URL ?>/owner/job_new.php" class="btn">+ รับงานใหม่</a>
</div>

<div class="stats">
  <?php foreach ($stats as [$label, $n]): ?>
    <div class="stat"><span><?= e($label) ?></span><strong><?= $n ?></strong></div>
  <?php endforeach; ?>
</div>

<section class="card">
  <div class="page-head" style="margin-bottom:12px">
    <h2 style="margin:0">งานซ่อมล่าสุด</h2>
    <a href="<?= BASE_URL ?>/owner/jobs.php">ดูทั้งหมด</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>เลขงาน</th><th>ลูกค้า</th><th>อุปกรณ์</th><th>พนักงาน</th><th>สถานะ</th><th>กำหนดเสร็จ</th></tr></thead>
      <tbody>
      <?php foreach ($latest as $j): ?>
        <tr>
          <td><a href="<?= BASE_URL ?>/owner/job.php?id=<?= (int)$j['id'] ?>" class="strong"><?= e($j['job_no']) ?></a></td>
          <td><?= e($j['customer_name']) ?></td>
          <td><?= e(trim($j['device_type'] . ' ' . $j['brand_model'])) ?></td>
          <td><?= e($j['staff_name'] ?? '-') ?></td>
          <td><?= status_badge($j['status']) ?></td>
          <td><?= e(thai_date($j['due_date'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$latest): ?>
        <tr><td colspan="6" class="muted">ยังไม่มีงาน กด "+ รับงานใหม่" เพื่อเริ่ม</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
