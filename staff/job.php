<?php
// พนักงานอัปเดตสถานะงาน และส่งสรุปผลการซ่อมพร้อมรูปถ่ายหลังซ่อม
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
require __DIR__ . '/../includes/mailer.php';
$me = require_role('staff');

$id  = (int)($_GET['id'] ?? 0);
$job = find_job($id);
// ดูได้เฉพาะงานของตัวเอง
if (!$job || (int)$job['assigned_to'] !== (int)$me['id']) {
    flash('ไม่พบงานนี้ หรือไม่ใช่งานของคุณ', 'error');
    redirect('/staff/index.php');
}

$editable = in_array($job['status'], ['in_progress', 'waiting_parts'], true);
$d = ['status' => $job['status'] === 'waiting_parts' ? 'waiting_parts' : 'done', 'detail' => '', 'parts_used' => '', 'cost' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $editable) {
    check_csrf();
    $d = [
        'status'     => $_POST['status'] ?? '',
        'detail'     => trim($_POST['detail'] ?? ''),
        'parts_used' => trim($_POST['parts_used'] ?? ''),
        'cost'       => trim(str_replace(',', '', $_POST['cost'] ?? '')),
    ];

    if (!in_array($d['status'], ['in_progress', 'waiting_parts', 'done'], true)) $errors[] = 'กรุณาเลือกสถานะ';
    if ($d['detail'] === '') $errors[] = 'กรุณากรอกรายละเอียด';
    if ($d['cost'] !== '' && (!is_numeric($d['cost']) || $d['cost'] < 0)) $errors[] = 'ค่าใช้จ่ายต้องเป็นตัวเลข';
    $hasNewPhoto = !empty($_FILES['photos']['name'][0]);
    if ($d['status'] === 'done' && !$hasNewPhoto && !job_photos($id, 'after')) {
        $errors[] = 'งานที่ซ่อมเสร็จต้องแนบรูปหลังซ่อมอย่างน้อย 1 รูป';
    }

    if (!$errors) {
        $cost = $d['cost'] === '' ? null : (float)$d['cost'];
        db()->prepare('INSERT INTO job_reports (job_id, staff_id, detail, parts_used, cost) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $me['id'], $d['detail'], $d['parts_used'] ?: null, $cost]);
        $photoErrors = save_uploaded_photos($id, 'after', $me['id']);

        if ($d['status'] === 'done') {
            db()->prepare("UPDATE jobs SET status = 'done', finished_at = NOW(), price = COALESCE(?, price) WHERE id = ?")
                ->execute([$cost, $id]);
        } else {
            db()->prepare('UPDATE jobs SET status = ? WHERE id = ?')->execute([$d['status'], $id]);
        }
        log_activity($me['id'], 'อัปเดตงาน ' . $job['job_no'] . ' เป็น ' . JOB_STATUS[$d['status']]);

        // แจ้งเจ้าของร้านเมื่อซ่อมเสร็จ หรือรออะไหล่ (แนบรูปหลังซ่อมไปด้วย)
        if (in_array($d['status'], ['done', 'waiting_parts'], true)) {
            $files = array_map(fn($p) => __DIR__ . '/../' . $p['file_path'], job_photos($id, 'after'));
            $heading = $d['status'] === 'done' ? 'ซ่อมเสร็จแล้ว' : 'งานรออะไหล่';
            $body = '<p style="font-size:15px">คุณ' . e($me['name']) . ' อัปเดตงาน <strong>' . e($job['job_no']) . '</strong> เป็น "' . e(JOB_STATUS[$d['status']]) . '"</p>'
                  . email_job_table($job)
                  . '<table style="width:100%;border-collapse:collapse;font-size:15px;margin:0 0 20px">'
                  . '<tr><td style="padding:8px 0;color:#4B5563;width:120px;vertical-align:top">รายละเอียด</td><td style="padding:8px 0">' . nl2br(e($d['detail'])) . '</td></tr>'
                  . '<tr><td style="padding:8px 0;color:#4B5563">อะไหล่ที่ใช้</td><td style="padding:8px 0">' . e($d['parts_used'] ?: '-') . '</td></tr>'
                  . '<tr><td style="padding:8px 0;color:#4B5563">ค่าใช้จ่าย</td><td style="padding:8px 0">' . ($cost !== null ? number_format($cost, 2) . ' บาท' : '-') . '</td></tr>'
                  . '</table>'
                  . ($files ? '<p style="font-size:14px;color:#4B5563">แนบรูปหลังซ่อม ' . count($files) . ' รูป</p>' : '')
                  . email_button(BASE_URL . '/owner/job.php?id=' . $id, 'ดูรายละเอียดงาน');
            notify_owners("[$heading] {$job['job_no']} · {$me['name']}", email_layout($heading . ' ' . $job['job_no'], $body), $files);
        }

        flash('บันทึกแล้ว' . ($photoErrors ? ' (มีรูปที่อัปโหลดไม่สำเร็จ: ' . implode(', ', $photoErrors) . ')' : ''),
              $photoErrors ? 'error' : 'success');
        redirect('/staff/job.php?id=' . $id);
    }
}

$after = job_photos($id, 'after');
$before = job_photos($id, 'before');
$st = db()->prepare('SELECT * FROM job_reports WHERE job_id = ? ORDER BY id DESC');
$st->execute([$id]);
$reports = $st->fetchAll();
$st = db()->prepare("SELECT note FROM job_assignments WHERE job_id = ? AND staff_id = ? AND response = 'accepted' ORDER BY id DESC LIMIT 1");
$st->execute([$id, $me['id']]);
$note = $st->fetchColumn();

page_header($job['job_no'], 'my_jobs');
?>
<div class="page-head">
  <div>
    <a href="<?= BASE_URL ?>/staff/index.php">← กลับไปงานของฉัน</a>
    <h1 style="margin-top:8px"><?= e($job['job_no']) ?> <?= status_badge($job['status']) ?>
      <?= $job['priority'] === 'urgent' ? '<span class="urgent">ด่วน</span>' : '' ?></h1>
    <p>กำหนดเสร็จ <?= e(thai_date($job['due_date'])) ?></p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="detail">
  <div class="detail-main">
    <section class="card">
      <h2>รายละเอียดงาน</h2>
      <dl class="info">
        <div><dt>อุปกรณ์</dt><dd><?= e($job['device_type']) ?></dd></div>
        <div><dt>ยี่ห้อ / รุ่น</dt><dd><?= e($job['brand_model'] ?: '-') ?></dd></div>
        <div class="wide"><dt>อาการเสีย</dt><dd><?= nl2br(e($job['problem'])) ?></dd></div>
        <div class="wide"><dt>อุปกรณ์ที่ลูกค้าฝากไว้</dt><dd><?= e($job['accessories'] ?: '-') ?></dd></div>
        <?php if ($note): ?>
          <div class="wide"><dt>หมายเหตุจากเจ้าของร้าน</dt><dd><?= nl2br(e($note)) ?></dd></div>
        <?php endif; ?>
      </dl>
      <?php if ($before): ?>
        <h3 class="sub">รูปตอนรับเครื่อง</h3>
        <div class="photos">
          <?php foreach ($before as $p): ?>
            <a href="<?= BASE_URL . '/' . e($p['file_path']) ?>" target="_blank"><img src="<?= BASE_URL . '/' . e($p['file_path']) ?>" alt="รูปตอนรับเครื่อง"></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($reports || $after): ?>
    <section class="card">
      <h2>บันทึกการซ่อม</h2>
      <ul class="timeline">
        <?php foreach ($reports as $r): ?>
          <li>
            <div><?= nl2br(e($r['detail'])) ?></div>
            <div class="muted">
              <?= e(thai_date($r['created_at'], true)) ?>
              <?= $r['parts_used'] ? ' · อะไหล่: ' . e($r['parts_used']) : '' ?>
              <?= $r['cost'] !== null ? ' · ' . number_format($r['cost'], 2) . ' บาท' : '' ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($after): ?>
        <h3 class="sub">รูปหลังซ่อม</h3>
        <div class="photos">
          <?php foreach ($after as $p): ?>
            <a href="<?= BASE_URL . '/' . e($p['file_path']) ?>" target="_blank"><img src="<?= BASE_URL . '/' . e($p['file_path']) ?>" alt="รูปหลังซ่อม"></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside class="card detail-side">
    <?php if ($editable): ?>
      <h2>อัปเดตงาน / ส่งสรุปงาน</h2>
      <form method="post" enctype="multipart/form-data" class="form" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="status">สถานะงาน</label>
          <select id="status" name="status">
            <option value="done" <?= $d['status'] === 'done' ? 'selected' : '' ?>>ซ่อมเสร็จ</option>
            <option value="in_progress" <?= $d['status'] === 'in_progress' ? 'selected' : '' ?>>กำลังซ่อม</option>
            <option value="waiting_parts" <?= $d['status'] === 'waiting_parts' ? 'selected' : '' ?>>รออะไหล่</option>
          </select>
        </div>
        <div class="field">
          <label for="detail">รายละเอียดการซ่อม</label>
          <textarea id="detail" name="detail" rows="4" placeholder="เช่น พบคราบน้ำที่วงจรชาร์จ ล้างบอร์ดและเปลี่ยน IC ชาร์จ"><?= e($d['detail']) ?></textarea>
        </div>
        <div class="field">
          <label for="parts_used">อะไหล่ที่ใช้</label>
          <input id="parts_used" name="parts_used" type="text" value="<?= e($d['parts_used']) ?>" placeholder="เช่น IC ชาร์จ 1 ตัว">
        </div>
        <div class="field">
          <label for="cost">ค่าใช้จ่าย (บาท)</label>
          <input id="cost" name="cost" type="text" inputmode="decimal" value="<?= e($d['cost']) ?>">
        </div>
        <div class="field">
          <label for="photos">รูปหลังซ่อม (สูงสุด <?= MAX_PHOTOS ?> รูป)</label>
          <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" multiple>
          <small>สถานะ "ซ่อมเสร็จ" ต้องมีรูปอย่างน้อย 1 รูป</small>
        </div>
        <button type="submit" class="btn">บันทึกและส่งสรุปงาน</button>
        <small class="muted">ถ้าเลือก "ซ่อมเสร็จ" หรือ "รออะไหล่" ระบบจะส่งอีเมลแจ้งเจ้าของร้านพร้อมแนบรูป</small>
      </form>
    <?php else: ?>
      <h2>สถานะงาน</h2>
      <p><?= status_badge($job['status']) ?></p>
      <p class="muted"><?= $job['status'] === 'assigned' ? 'กรุณาตอบรับงานก่อนจากหน้า "งานของฉัน" หรือจากลิงก์ในอีเมล' : 'งานนี้ปิดแล้ว แก้ไขไม่ได้' ?></p>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer(); ?>
