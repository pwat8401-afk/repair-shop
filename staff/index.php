<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
$me = require_role('staff');

// งานที่ได้รับมอบหมาย พร้อม token ของลิงก์ตอบรับ (ถ้ายังไม่ตอบ)
$st = db()->prepare(
    "SELECT j.*, c.name AS customer_name,
            (SELECT a.token FROM job_assignments a
              WHERE a.job_id = j.id AND a.staff_id = j.assigned_to AND a.response = 'pending' AND a.token_expires > NOW()
              ORDER BY a.id DESC LIMIT 1) AS pending_token
       FROM jobs j JOIN customers c ON c.id = j.customer_id
      WHERE j.assigned_to = ?
      ORDER BY FIELD(j.status, 'assigned', 'in_progress', 'waiting_parts', 'done', 'returned', 'cancelled'), j.due_date"
);
$st->execute([$me['id']]);
$jobs = $st->fetchAll();

$active = array_filter($jobs, fn($j) => in_array($j['status'], ['assigned', 'in_progress', 'waiting_parts'], true));

page_header('งานของฉัน', 'my_jobs');
?>
<div class="page-head">
  <div>
    <h1>งานของฉัน</h1>
    <p>สวัสดีคุณ<?= e($me['name']) ?> · งานที่ต้องทำ <?= count($active) ?> งาน</p>
  </div>
</div>

<?php if (!$jobs): ?>
  <div class="card">
    <h2>ยังไม่มีงาน</h2>
    <p class="muted" style="margin:0">เมื่อเจ้าของร้านแจกจ่ายงาน คุณจะได้รับอีเมล และงานจะแสดงในหน้านี้</p>
  </div>
<?php endif; ?>

<div class="job-cards">
  <?php foreach ($jobs as $j): ?>
    <article class="card job-card">
      <div class="job-card-head">
        <a href="<?= BASE_URL ?>/staff/job.php?id=<?= (int)$j['id'] ?>" class="strong"><?= e($j['job_no']) ?></a>
        <?= status_badge($j['status']) ?>
        <?= $j['priority'] === 'urgent' ? '<span class="urgent">ด่วน</span>' : '' ?>
      </div>
      <div><?= e(trim($j['device_type'] . ' ' . $j['brand_model'])) ?> · <?= e($j['customer_name']) ?></div>
      <div class="muted clip"><?= e($j['problem']) ?></div>
      <div class="muted">กำหนดเสร็จ <?= e(thai_date($j['due_date'])) ?></div>
      <?php if ($j['status'] === 'assigned' && $j['pending_token']): ?>
        <div class="form-actions">
          <a href="<?= BASE_URL ?>/respond.php?token=<?= e($j['pending_token']) ?>&action=accept" class="btn btn-sm">รับงาน</a>
          <a href="<?= BASE_URL ?>/respond.php?token=<?= e($j['pending_token']) ?>&action=reject" class="btn btn-outline btn-sm">ปฏิเสธ</a>
        </div>
      <?php elseif (in_array($j['status'], ['in_progress', 'waiting_parts'], true)): ?>
        <div class="form-actions">
          <a href="<?= BASE_URL ?>/staff/job.php?id=<?= (int)$j['id'] ?>" class="btn btn-sm">อัปเดตงาน / ส่งสรุปงาน</a>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</div>
<?php page_footer(); ?>
