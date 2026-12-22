<?php
// เจ้าของร้านรับงานใหม่: บันทึกลูกค้า อุปกรณ์ อาการ และรูปสภาพเครื่องตอนรับ
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/jobs.php';
$me = require_role('owner');

$d = [
    'customer_name' => '', 'customer_phone' => '', 'customer_address' => '',
    'device_type' => DEVICE_TYPES[0], 'brand_model' => '', 'problem' => '',
    'accessories' => '', 'priority' => 'normal', 'due_date' => date('Y-m-d', strtotime('+3 days')),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($d as $k => $_) {
        $d[$k] = trim($_POST[$k] ?? '');
    }

    if ($d['customer_name'] === '')  $errors[] = 'กรุณากรอกชื่อลูกค้า';
    if (!preg_match('/^[0-9\- ]{9,15}$/', $d['customer_phone'])) $errors[] = 'เบอร์โทรไม่ถูกต้อง';
    if (!in_array($d['device_type'], DEVICE_TYPES, true)) $errors[] = 'กรุณาเลือกประเภทอุปกรณ์';
    if ($d['problem'] === '')        $errors[] = 'กรุณากรอกอาการเสีย';
    if (!in_array($d['priority'], ['normal', 'urgent'], true)) $d['priority'] = 'normal';
    if ($d['due_date'] !== '' && !strtotime($d['due_date'])) $errors[] = 'วันที่กำหนดเสร็จไม่ถูกต้อง';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();

        // ลูกค้าเก่า (เบอร์โทรซ้ำ) ใช้ข้อมูลเดิม ลูกค้าใหม่เพิ่มเข้าไป
        $phone = preg_replace('/\D/', '', $d['customer_phone']);
        $st = $pdo->prepare('SELECT id FROM customers WHERE phone = ?');
        $st->execute([$phone]);
        $customerId = $st->fetchColumn();
        if ($customerId) {
            $pdo->prepare("UPDATE customers SET name = ?, address = COALESCE(NULLIF(?, ''), address) WHERE id = ?")
                ->execute([$d['customer_name'], $d['customer_address'], $customerId]);
        } else {
            $pdo->prepare('INSERT INTO customers (name, phone, address) VALUES (?, ?, ?)')
                ->execute([$d['customer_name'], $phone, $d['customer_address'] ?: null]);
            $customerId = $pdo->lastInsertId();
        }

        $jobNo = next_job_no();
        $pdo->prepare(
            'INSERT INTO jobs (job_no, customer_id, device_type, brand_model, problem, accessories, priority, due_date, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $jobNo, $customerId, $d['device_type'], $d['brand_model'] ?: null, $d['problem'],
            $d['accessories'] ?: null, $d['priority'], $d['due_date'] ?: null, $me['id'],
        ]);
        $jobId = (int)$pdo->lastInsertId();
        $pdo->commit();

        $photoErrors = save_uploaded_photos($jobId, 'before', $me['id']);
        log_activity($me['id'], "รับงานใหม่ $jobNo");

        flash("บันทึกงาน $jobNo แล้ว" . ($photoErrors ? ' (แต่มีรูปที่อัปโหลดไม่สำเร็จ: ' . implode(', ', $photoErrors) . ')' : ''),
              $photoErrors ? 'error' : 'success');
        redirect('/owner/job.php?id=' . $jobId);
    }
}

page_header('รับงานใหม่', 'job_new');
?>
<div class="page-head">
  <div>
    <h1>รับงานใหม่</h1>
    <p>บันทึกข้อมูลลูกค้าและอุปกรณ์ที่นำมาซ่อม</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert">
    <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="grid-2" novalidate>
  <?= csrf_field() ?>
  <section class="card form-card">
    <h2>ข้อมูลลูกค้า</h2>
    <div class="field">
      <label for="customer_phone">เบอร์โทร</label>
      <input id="customer_phone" name="customer_phone" type="text" inputmode="tel" value="<?= e($d['customer_phone']) ?>" placeholder="0812345678" required>
      <small>ถ้าเป็นลูกค้าเก่า (เบอร์เดิม) ระบบจะใช้ข้อมูลเดิมให้</small>
    </div>
    <div class="field">
      <label for="customer_name">ชื่อลูกค้า</label>
      <input id="customer_name" name="customer_name" type="text" value="<?= e($d['customer_name']) ?>" required>
    </div>
    <div class="field">
      <label for="customer_address">ที่อยู่ (ไม่บังคับ)</label>
      <textarea id="customer_address" name="customer_address" rows="2"><?= e($d['customer_address']) ?></textarea>
    </div>
  </section>

  <section class="card form-card">
    <h2>อุปกรณ์และอาการ</h2>
    <div class="field">
      <label for="device_type">ประเภทอุปกรณ์</label>
      <select id="device_type" name="device_type">
        <?php foreach (DEVICE_TYPES as $t): ?>
          <option <?= $d['device_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="brand_model">ยี่ห้อ / รุ่น</label>
      <input id="brand_model" name="brand_model" type="text" value="<?= e($d['brand_model']) ?>" placeholder="เช่น ASUS VivoBook 15">
    </div>
    <div class="field">
      <label for="problem">อาการเสีย</label>
      <textarea id="problem" name="problem" rows="3" required><?= e($d['problem']) ?></textarea>
    </div>
    <div class="field">
      <label for="accessories">อุปกรณ์ที่ลูกค้าฝากไว้</label>
      <input id="accessories" name="accessories" type="text" value="<?= e($d['accessories']) ?>" placeholder="เช่น อะแดปเตอร์, กระเป๋า">
    </div>
    <div class="row-2">
      <div class="field">
        <label for="priority">ความเร่งด่วน</label>
        <select id="priority" name="priority">
          <option value="normal" <?= $d['priority'] === 'normal' ? 'selected' : '' ?>>ปกติ</option>
          <option value="urgent" <?= $d['priority'] === 'urgent' ? 'selected' : '' ?>>ด่วน</option>
        </select>
      </div>
      <div class="field">
        <label for="due_date">กำหนดเสร็จ</label>
        <input id="due_date" name="due_date" type="date" value="<?= e($d['due_date']) ?>">
      </div>
    </div>
    <div class="field">
      <label for="photos">รูปสภาพเครื่องตอนรับ (สูงสุด <?= MAX_PHOTOS ?> รูป)</label>
      <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
      <small>JPG, PNG หรือ WEBP ไม่เกินรูปละ <?= MAX_PHOTO_MB ?> MB</small>
    </div>
  </section>

  <div class="form-actions span-2">
    <button type="submit" class="btn">บันทึกงาน</button>
    <a href="<?= BASE_URL ?>/owner/jobs.php" class="btn btn-outline">ยกเลิก</a>
  </div>
</form>
<?php page_footer(); ?>
