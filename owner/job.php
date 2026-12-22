<?php
// รายละเอียดงาน + แจกจ่ายงานให้พนักงานผ่านอีเมล
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
require __DIR__ . '/../includes/mailer.php';
$me = require_role('owner');

$id  = (int)($_GET['id'] ?? 0);
$job = find_job($id);
if (!$job) {
    flash('ไม่พบงานนี้', 'error');
    redirect('/owner/jobs.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- แจกจ่ายงาน ----------
    if ($action === 'assign') {
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $due     = trim($_POST['due_date'] ?? '');
        $note    = trim($_POST['note'] ?? '');

        $st = db()->prepare("SELECT * FROM users WHERE id = ? AND role = 'staff' AND is_active = 1");
        $st->execute([$staffId]);
        $staff = $st->fetch();

        if (!in_array($job['status'], ['waiting', 'assigned'], true)) {
            $errors[] = 'งานนี้แจกจ่ายไปแล้ว';
        } elseif (!$staff) {
            $errors[] = 'กรุณาเลือกพนักงาน';
        } else {
            $pdo = db();
            $prev = ['status' => $job['status'], 'assigned_to' => $job['assigned_to'], 'due_date' => $job['due_date']];

            // 1) บันทึกการแจกจ่ายและเปลี่ยนสถานะงาน
            $token = bin2hex(random_bytes(32));
            $pdo->prepare(
                'INSERT INTO job_assignments (job_id, staff_id, token, token_expires, note)
                 VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . TOKEN_DAYS . ' DAY), ?)'
            )->execute([$id, $staffId, $token, $note ?: null]);
            $assignId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE jobs SET status = 'assigned', assigned_to = ?, due_date = COALESCE(NULLIF(?, ''), due_date) WHERE id = ?")
                ->execute([$staffId, $due, $id]);

            // 2) ส่งอีเมลให้พนักงาน
            $job  = array_merge($job, ['due_date' => $due ?: $job['due_date']]);
            $link = BASE_URL . '/respond.php?token=' . $token;
            $body = '<p style="font-size:16px;margin:0 0 8px">สวัสดีคุณ' . e($staff['name']) . '</p>'
                  . '<p style="font-size:15px;color:#374151;margin:0 0 12px">เจ้าของร้านมอบหมายงานซ่อมใหม่ให้คุณ กรุณาตรวจสอบรายละเอียดและตอบรับงาน</p>'
                  . email_job_table($job)
                  . ($note ? '<p style="background:#F4F6F9;border-radius:8px;padding:12px 14px;margin:0 0 20px"><strong>หมายเหตุจากเจ้าของร้าน:</strong><br>' . nl2br(e($note)) . '</p>' : '')
                  . email_button($link . '&action=accept', 'รับงาน')
                  . email_button($link . '&action=reject', 'ปฏิเสธ', false)
                  . '<p style="font-size:13px;color:#4B5563;margin:16px 0 0">ลิงก์นี้ใช้ได้กับงานนี้เท่านั้น และหมดอายุใน ' . TOKEN_DAYS . ' วัน</p>';
            $sent = send_mail($staff['email'], "[งานใหม่] {$job['job_no']} · {$job['device_type']}",
                              email_layout('งานซ่อมใหม่ ' . $job['job_no'], $body));

            if ($sent) {
                // 3) ลิงก์ที่เคยส่งให้คนอื่นก่อนหน้า (ยังไม่ตอบ) ใช้ไม่ได้อีก
                $pdo->prepare("UPDATE job_assignments SET token_expires = NOW() WHERE job_id = ? AND response = 'pending' AND id <> ?")
                    ->execute([$id, $assignId]);
                log_activity($me['id'], "แจกจ่ายงาน {$job['job_no']} ให้ {$staff['name']}");
                flash("ส่งงาน {$job['job_no']} ไปที่อีเมลของ {$staff['name']} แล้ว รอพนักงานตอบรับ");
            } else {
                // ส่งอีเมลไม่ได้ = ยกเลิกการแจกจ่าย คืนค่าเดิม
                $pdo->prepare('DELETE FROM job_assignments WHERE id = ?')->execute([$assignId]);
                $pdo->prepare('UPDATE jobs SET status = ?, assigned_to = ?, due_date = ? WHERE id = ?')
                    ->execute([$prev['status'], $prev['assigned_to'], $prev['due_date'], $id]);
                flash('ส่งอีเมลไม่สำเร็จ งานยังไม่ถูกแจกจ่าย กรุณาลองใหม่ (ดูสาเหตุได้ในตาราง email_logs)', 'error');
            }
            redirect('/owner/job.php?id=' . $id);
        }
    }

    // ---------- ส่งคืนลูกค้า / ยกเลิกงาน ----------
    if ($action === 'returned' && $job['status'] === 'done') {
        db()->prepare("UPDATE jobs SET status = 'returned' WHERE id = ?")->execute([$id]);
        log_activity($me['id'], "ส่งคืนลูกค้า {$job['job_no']}");
        flash('ปิดงานเรียบร้อย');
        redirect('/owner/job.php?id=' . $id);
    }
    if ($action === 'cancel' && !in_array($job['status'], ['returned', 'cancelled'], true)) {
        db()->prepare("UPDATE jobs SET status = 'cancelled' WHERE id = ?")->execute([$id]);
        db()->prepare("UPDATE job_assignments SET token_expires = NOW() WHERE job_id = ? AND response = 'pending'")->execute([$id]);
        log_activity($me['id'], "ยกเลิกงาน {$job['job_no']}");
        flash('ยกเลิกงานแล้ว');
        redirect('/owner/job.php?id=' . $id);
    }
}

// ---------- ข้อมูลสำหรับแสดงผล ----------
$staffList = db()->query(
    "SELECT u.id, u.name, u.skills,
            (SELECT COUNT(*) FROM jobs j WHERE j.assigned_to = u.id AND j.status IN ('assigned','in_progress','waiting_parts')) AS load_count
       FROM users u
      WHERE u.role = 'staff' AND u.is_active = 1
      ORDER BY load_count, u.name"
)->fetchAll();

$st = db()->prepare(
    'SELECT a.*, u.name AS staff_name FROM job_assignments a JOIN users u ON u.id = a.staff_id
      WHERE a.job_id = ? ORDER BY a.id DESC'
);
$st->execute([$id]);
$assignments = $st->fetchAll();

$before = job_photos($id, 'before');
$after  = job_photos($id, 'after');
$st = db()->prepare('SELECT r.*, u.name AS staff_name FROM job_reports r JOIN users u ON u.id = r.staff_id WHERE r.job_id = ? ORDER BY r.id DESC');
$st->execute([$id]);
$reports = $st->fetchAll();

$canAssign = in_array($job['status'], ['waiting', 'assigned'], true);

page_header($job['job_no'], 'jobs');
?>
<div class="page-head">
  <div>
    <a href="<?= BASE_URL ?>/owner/jobs.php">← กลับไปรายการงาน</a>
    <h1 style="margin-top:8px"><?= e($job['job_no']) ?> <?= status_badge($job['status']) ?>
      <?= $job['priority'] === 'urgent' ? '<span class="urgent">ด่วน</span>' : '' ?></h1>
    <p>รับเครื่องเมื่อ <?= e(thai_date($job['received_at'], true)) ?></p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="detail">
  <div class="detail-main">
    <section class="card">
      <h2>ข้อมูลลูกค้าและอุปกรณ์</h2>
      <dl class="info">
        <div><dt>ชื่อลูกค้า</dt><dd><?= e($job['customer_name']) ?></dd></div>
        <div><dt>เบอร์โทร</dt><dd><?= e($job['customer_phone']) ?></dd></div>
        <div><dt>ประเภทอุปกรณ์</dt><dd><?= e($job['device_type']) ?></dd></div>
        <div><dt>ยี่ห้อ / รุ่น</dt><dd><?= e($job['brand_model'] ?: '-') ?></dd></div>
        <div class="wide"><dt>อาการเสีย</dt><dd><?= nl2br(e($job['problem'])) ?></dd></div>
        <div class="wide"><dt>อุปกรณ์ที่ฝากไว้</dt><dd><?= e($job['accessories'] ?: '-') ?></dd></div>
        <div><dt>พนักงานที่รับผิดชอบ</dt><dd><?= e($job['staff_name'] ?? '-') ?></dd></div>
        <div><dt>กำหนดเสร็จ</dt><dd><?= e(thai_date($job['due_date'])) ?></dd></div>
      </dl>
    </section>

    <section class="card">
      <h2>รูปสภาพเครื่องตอนรับ</h2>
      <?php if ($before): ?>
        <div class="photos">
          <?php foreach ($before as $p): ?>
            <a href="<?= BASE_URL . '/' . e($p['file_path']) ?>" target="_blank"><img src="<?= BASE_URL . '/' . e($p['file_path']) ?>" alt="รูปตอนรับเครื่อง"></a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="muted">ไม่มีรูป</p>
      <?php endif; ?>
    </section>

    <?php if ($reports || $after): ?>
    <section class="card">
      <h2>สรุปผลการซ่อม</h2>
      <?php foreach ($reports as $r): ?>
        <dl class="info">
          <div class="wide"><dt>รายละเอียด (<?= e($r['staff_name']) ?> · <?= e(thai_date($r['created_at'], true)) ?>)</dt><dd><?= nl2br(e($r['detail'])) ?></dd></div>
          <div><dt>อะไหล่ที่ใช้</dt><dd><?= e($r['parts_used'] ?: '-') ?></dd></div>
          <div><dt>ค่าใช้จ่าย</dt><dd><?= $r['cost'] !== null ? number_format($r['cost'], 2) . ' บาท' : '-' ?></dd></div>
        </dl>
      <?php endforeach; ?>
      <?php if ($after): ?>
        <div class="photos" style="margin-top:12px">
          <?php foreach ($after as $p): ?>
            <a href="<?= BASE_URL . '/' . e($p['file_path']) ?>" target="_blank"><img src="<?= BASE_URL . '/' . e($p['file_path']) ?>" alt="รูปหลังซ่อม"></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>ประวัติการแจกจ่ายงาน</h2>
      <?php if ($assignments): ?>
        <ul class="timeline">
          <?php foreach ($assignments as $a): ?>
            <li>
              <strong>ส่งให้ <?= e($a['staff_name']) ?></strong>
              — <?php
                if ($a['response'] === 'accepted')      echo 'รับงานแล้ว';
                elseif ($a['response'] === 'rejected')  echo 'ปฏิเสธ';
                elseif (strtotime($a['token_expires']) < time()) echo 'ยกเลิก / ลิงก์หมดอายุ';
                else                                     echo 'รอตอบรับ';
              ?>
              <div class="muted">ส่งเมื่อ <?= e(thai_date($a['sent_at'], true)) ?>
                <?= $a['responded_at'] ? ' · ตอบเมื่อ ' . e(thai_date($a['responded_at'], true)) : '' ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted">ยังไม่ได้แจกจ่าย</p>
      <?php endif; ?>
    </section>
  </div>

  <aside class="card detail-side">
    <?php if ($canAssign): ?>
      <h2><?= $job['status'] === 'assigned' ? 'ส่งงานให้คนอื่นแทน' : 'แจกจ่ายงาน' ?></h2>
      <p class="muted" style="margin-top:-8px">เลือกพนักงาน ระบบจะส่งรายละเอียดงานไปทางอีเมล</p>
      <?php if (!$staffList): ?>
        <div class="alert alert-error">ยังไม่มีพนักงานในระบบ ให้ผู้ดูแลระบบเพิ่มก่อน</div>
      <?php else: ?>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="assign">
        <fieldset class="staff-pick">
          <legend>พนักงาน (เรียงจากงานน้อยไปมาก)</legend>
          <?php foreach ($staffList as $i => $s): ?>
            <label>
              <input type="radio" name="staff_id" value="<?= (int)$s['id'] ?>" <?= $i === 0 ? 'checked' : '' ?>>
              <span class="who"><strong><?= e($s['name']) ?></strong><small><?= e($s['skills'] ?: 'ไม่ระบุความถนัด') ?></small></span>
              <span class="load">ถืออยู่ <?= (int)$s['load_count'] ?> งาน</span>
            </label>
          <?php endforeach; ?>
        </fieldset>
        <div class="field">
          <label for="due_date">กำหนดเสร็จ</label>
          <input id="due_date" name="due_date" type="date" value="<?= e($job['due_date']) ?>">
        </div>
        <div class="field">
          <label for="note">หมายเหตุถึงพนักงาน</label>
          <textarea id="note" name="note" rows="3" placeholder="เช่น ถ้าต้องเปลี่ยนอะไหล่ให้แจ้งราคาก่อน"></textarea>
        </div>
        <button type="submit" class="btn">ส่งงานทางอีเมล</button>
      </form>
      <?php endif; ?>
    <?php else: ?>
      <h2>การจัดการงาน</h2>
      <p>สถานะปัจจุบัน: <?= status_badge($job['status']) ?></p>
      <?php if ($job['status'] === 'done'): ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="returned">
          <button type="submit" class="btn" style="width:100%">ลูกค้ารับเครื่องคืนแล้ว</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (!in_array($job['status'], ['returned', 'cancelled'], true)): ?>
      <form method="post" style="margin-top:16px" onsubmit="return confirm('ยืนยันยกเลิกงานนี้?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <button type="submit" class="btn-link">ยกเลิกงานนี้</button>
      </form>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer(); ?>
