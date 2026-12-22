<?php
// หน้าที่พนักงานเปิดจากลิงก์ในอีเมล เพื่อรับหรือปฏิเสธงาน (ไม่ต้องล็อกอิน ใช้ token แทน)
// เปิดลิงก์ (GET) = แสดงหน้ายืนยัน · กดปุ่ม (POST) = บันทึกจริง
// ทำ 2 ขั้นแบบนี้เพราะโปรแกรมสแกนอีเมล/แอนตี้ไวรัสบางตัวเปิดลิงก์เองอัตโนมัติ
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/jobs.php';
require __DIR__ . '/includes/mailer.php';

$token  = $_GET['token'] ?? '';
$action = ($_GET['action'] ?? $_POST['action'] ?? '') === 'reject' ? 'reject' : 'accept';

$a = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $st = db()->prepare(
        'SELECT a.*, u.name AS staff_name FROM job_assignments a JOIN users u ON u.id = a.staff_id WHERE a.token = ?'
    );
    $st->execute([$token]);
    $a = $st->fetch() ?: null;
}
$job = $a ? find_job((int)$a['job_id']) : null;

// ตรวจว่าลิงก์ยังใช้ได้
$problem = '';
if (!$a || !$job) {
    $problem = 'ลิงก์ไม่ถูกต้อง';
} elseif ($a['response'] === 'accepted') {
    $problem = 'คุณรับงานนี้ไปแล้ว';
} elseif ($a['response'] === 'rejected') {
    $problem = 'คุณปฏิเสธงานนี้ไปแล้ว';
} elseif (strtotime($a['token_expires']) < time()) {
    $problem = 'ลิงก์หมดอายุ หรือเจ้าของร้านส่งงานนี้ให้คนอื่นแล้ว';
} elseif ($job['status'] !== 'assigned' || (int)$job['assigned_to'] !== (int)$a['staff_id']) {
    $problem = 'งานนี้ไม่ได้รอคุณตอบรับแล้ว';
}

$done = '';
if (!$problem && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $reason = trim($_POST['reason'] ?? '');
    $pdo = db();

    if ($action === 'accept') {
        $pdo->prepare("UPDATE job_assignments SET response = 'accepted', responded_at = NOW() WHERE id = ?")->execute([$a['id']]);
        $pdo->prepare("UPDATE jobs SET status = 'in_progress' WHERE id = ?")->execute([$job['id']]);
        log_activity((int)$a['staff_id'], "รับงาน {$job['job_no']}");
        notify_owners(
            "[รับงานแล้ว] {$job['job_no']} · {$a['staff_name']}",
            email_layout('พนักงานรับงานแล้ว',
                '<p style="font-size:15px">คุณ' . e($a['staff_name']) . ' รับงาน <strong>' . e($job['job_no']) . '</strong> แล้ว</p>'
                . email_job_table($job)
                . email_button(BASE_URL . '/owner/job.php?id=' . $job['id'], 'ดูรายละเอียดงาน'))
        );
        $done = 'accepted';
    } else {
        $pdo->prepare("UPDATE job_assignments SET response = 'rejected', responded_at = NOW() WHERE id = ?")->execute([$a['id']]);
        $pdo->prepare("UPDATE jobs SET status = 'waiting', assigned_to = NULL WHERE id = ?")->execute([$job['id']]);
        log_activity((int)$a['staff_id'], "ปฏิเสธงาน {$job['job_no']}" . ($reason ? " ($reason)" : ''));
        notify_owners(
            "[ปฏิเสธงาน] {$job['job_no']} · {$a['staff_name']}",
            email_layout('พนักงานปฏิเสธงาน',
                '<p style="font-size:15px">คุณ' . e($a['staff_name']) . ' ปฏิเสธงาน <strong>' . e($job['job_no']) . '</strong> '
                . 'งานกลับไปอยู่สถานะ "รอแจกจ่าย" กรุณาส่งให้พนักงานคนอื่น</p>'
                . ($reason ? '<p style="background:#F4F6F9;border-radius:8px;padding:12px 14px"><strong>เหตุผล:</strong><br>' . nl2br(e($reason)) . '</p>' : '')
                . email_button(BASE_URL . '/owner/job.php?id=' . $job['id'], 'แจกจ่ายงานใหม่'))
        );
        $done = 'rejected';
    }
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>ตอบรับงาน · ระบบงานซ่อม</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<div class="public">
  <header class="public-head">งานซ่อม</header>
  <main class="public-main">
    <section class="card">
    <?php if ($problem): ?>
      <h1>ใช้ลิงก์นี้ไม่ได้</h1>
      <p><?= e($problem) ?></p>
      <a href="<?= BASE_URL ?>/staff/index.php" class="btn btn-outline">ไปหน้างานของฉัน</a>

    <?php elseif ($done === 'accepted'): ?>
      <div class="alert alert-success">รับงาน <?= e($job['job_no']) ?> เรียบร้อย ระบบแจ้งเจ้าของร้านแล้ว</div>
      <p>เริ่มซ่อมได้เลย เมื่อซ่อมเสร็จให้กดปุ่มด้านล่าง (ต้องล็อกอิน) เพื่อส่งสรุปงานพร้อมรูปถ่าย</p>
      <a href="<?= BASE_URL ?>/staff/job.php?id=<?= (int)$job['id'] ?>" class="btn">ส่งสรุปงาน</a>

    <?php elseif ($done === 'rejected'): ?>
      <div class="alert alert-success">ปฏิเสธงาน <?= e($job['job_no']) ?> แล้ว ระบบแจ้งเจ้าของร้านแล้ว</div>

    <?php else: ?>
      <h1><?= $action === 'accept' ? 'ยืนยันรับงาน' : 'ปฏิเสธงาน' ?> <?= e($job['job_no']) ?></h1>
      <p class="muted">สำหรับคุณ<?= e($a['staff_name']) ?></p>
      <dl class="info">
        <div><dt>อุปกรณ์</dt><dd><?= e(trim($job['device_type'] . ' ' . $job['brand_model'])) ?></dd></div>
        <div><dt>กำหนดเสร็จ</dt><dd><?= e(thai_date($job['due_date'])) ?></dd></div>
        <div class="wide"><dt>อาการเสีย</dt><dd><?= nl2br(e($job['problem'])) ?></dd></div>
        <?php if ($a['note']): ?>
          <div class="wide"><dt>หมายเหตุจากเจ้าของร้าน</dt><dd><?= nl2br(e($a['note'])) ?></dd></div>
        <?php endif; ?>
      </dl>
      <form method="post" class="form" style="margin-top:20px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $action ?>">
        <?php if ($action === 'reject'): ?>
          <div class="field">
            <label for="reason">เหตุผล (ไม่บังคับ)</label>
            <textarea id="reason" name="reason" rows="3" placeholder="เช่น งานเต็ม ไม่ถนัดงานประเภทนี้"></textarea>
          </div>
          <div class="form-actions">
            <button type="submit" class="btn btn-danger">ยืนยันปฏิเสธงาน</button>
            <a href="?token=<?= e($token) ?>&action=accept" class="btn btn-outline">รับงานแทน</a>
          </div>
        <?php else: ?>
          <div class="form-actions">
            <button type="submit" class="btn">ยืนยันรับงาน</button>
            <a href="?token=<?= e($token) ?>&action=reject" class="btn btn-outline">ปฏิเสธ</a>
          </div>
        <?php endif; ?>
      </form>
    <?php endif; ?>
    </section>
  </main>
</div>
</body>
</html>
