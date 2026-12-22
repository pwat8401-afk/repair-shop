<?php
// รายการงานซ่อมทั้งหมด กรองตามสถานะ และค้นหาได้
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
$me = require_role('owner');

$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');

$sql = 'SELECT j.*, c.name AS customer_name, c.phone AS customer_phone, u.name AS staff_name
          FROM jobs j
          JOIN customers c ON c.id = j.customer_id
          LEFT JOIN users u ON u.id = j.assigned_to
         WHERE 1';
$params = [];
if (isset(JOB_STATUS[$status])) {
    $sql .= ' AND j.status = ?';
    $params[] = $status;
} else {
    $status = '';
}
if ($q !== '') {
    $sql .= ' AND (j.job_no LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR j.brand_model LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$sql .= ' ORDER BY j.id DESC LIMIT 200';
$st = db()->prepare($sql);
$st->execute($params);
$jobs = $st->fetchAll();

page_header('รายการงานซ่อม', 'jobs');
?>
<div class="page-head">
  <div>
    <h1>รายการงานซ่อม</h1>
    <p>พบ <?= count($jobs) ?> งาน</p>
  </div>
  <a href="<?= BASE_URL ?>/owner/job_new.php" class="btn">+ รับงานใหม่</a>
</div>

<section class="card">
  <form method="get" class="filters">
    <select name="status" aria-label="สถานะ" onchange="this.form.submit()">
      <option value="">ทุกสถานะ</option>
      <?php foreach (JOB_STATUS as $k => $label): ?>
        <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหาเลขงาน ชื่อลูกค้า เบอร์โทร หรือรุ่น" aria-label="ค้นหา">
    <button type="submit" class="btn btn-outline">ค้นหา</button>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>เลขงาน</th><th>ลูกค้า</th><th>อุปกรณ์</th><th>อาการ</th><th>พนักงาน</th><th>สถานะ</th><th>กำหนดเสร็จ</th></tr>
      </thead>
      <tbody>
      <?php foreach ($jobs as $j): ?>
        <tr>
          <td><a href="<?= BASE_URL ?>/owner/job.php?id=<?= (int)$j['id'] ?>" class="strong"><?= e($j['job_no']) ?></a>
            <?= $j['priority'] === 'urgent' ? '<span class="urgent">ด่วน</span>' : '' ?></td>
          <td><?= e($j['customer_name']) ?></td>
          <td><?= e(trim($j['device_type'] . ' ' . $j['brand_model'])) ?></td>
          <td class="muted clip"><?= e($j['problem']) ?></td>
          <td><?= e($j['staff_name'] ?? '-') ?></td>
          <td><?= status_badge($j['status']) ?></td>
          <td><?= e(thai_date($j['due_date'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$jobs): ?>
        <tr><td colspan="7" class="muted">ไม่พบงาน</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
