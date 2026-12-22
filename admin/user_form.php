<?php
// เพิ่มผู้ใช้ใหม่ (ไม่มี ?id=) หรือแก้ไขผู้ใช้ (?id=...)
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
$me = require_role('admin');

$id     = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$data   = ['name' => '', 'email' => '', 'role' => 'staff', 'skills' => ''];
$errors = [];

if ($isEdit) {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $found = $st->fetch();
    if (!$found) {
        flash('ไม่พบผู้ใช้นี้', 'error');
        redirect('/admin/users.php');
    }
    $data = array_intersect_key($found, $data);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $data = [
        'name'   => trim($_POST['name'] ?? ''),
        'email'  => trim($_POST['email'] ?? ''),
        'role'   => $_POST['role'] ?? '',
        'skills' => trim($_POST['skills'] ?? ''),
    ];
    $password = $_POST['password'] ?? '';

    // ตรวจข้อมูล
    if ($data['name'] === '') {
        $errors[] = 'กรุณากรอกชื่อ';
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    if (!isset(ROLE_NAME[$data['role']])) {
        $errors[] = 'กรุณาเลือกบทบาท';
    }
    if ($isEdit && $id === (int)$me['id'] && $data['role'] !== 'admin') {
        $errors[] = 'ไม่สามารถเปลี่ยนบทบาทของตัวเองได้';
    }
    if ((!$isEdit || $password !== '') && mb_strlen($password) < 8) {
        $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
    }
    $st = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
    $st->execute([$data['email'], $id]);
    if ($st->fetch()) {
        $errors[] = 'อีเมลนี้ถูกใช้แล้ว';
    }

    if (!$errors) {
        $skills = $data['skills'] !== '' ? $data['skills'] : null;
        if ($isEdit) {
            db()->prepare('UPDATE users SET name = ?, email = ?, role = ?, skills = ? WHERE id = ?')
                ->execute([$data['name'], $data['email'], $data['role'], $skills, $id]);
            if ($password !== '') {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
            log_activity($me['id'], 'แก้ไขข้อมูลผู้ใช้ ' . $data['name']);
            flash('บันทึกข้อมูล ' . $data['name'] . ' แล้ว');
        } else {
            db()->prepare('INSERT INTO users (name, email, password_hash, role, skills) VALUES (?, ?, ?, ?, ?)')
                ->execute([$data['name'], $data['email'], password_hash($password, PASSWORD_DEFAULT), $data['role'], $skills]);
            log_activity($me['id'], 'เพิ่มผู้ใช้ ' . $data['name'] . ' (' . ROLE_NAME[$data['role']] . ')');
            flash('เพิ่มผู้ใช้ ' . $data['name'] . ' แล้ว');
        }
        redirect('/admin/users.php');
    }
}

$title = $isEdit ? 'แก้ไขผู้ใช้' : 'เพิ่มผู้ใช้';
page_header($title, 'users');
?>
<div class="page-head">
  <div>
    <a href="<?= BASE_URL ?>/admin/users.php">← กลับไปรายชื่อผู้ใช้</a>
    <h1 style="margin-top:8px"><?= $title ?></h1>
  </div>
</div>

<section class="card">
  <?php if ($errors): ?>
    <div class="alert alert-error" role="alert" style="margin-bottom:18px">
      <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="name">ชื่อ-นามสกุล</label>
      <input id="name" name="name" type="text" value="<?= e($data['name']) ?>" required>
    </div>
    <div class="field">
      <label for="email">อีเมล</label>
      <input id="email" name="email" type="email" value="<?= e($data['email']) ?>" required>
      <small>พนักงานจะได้รับงานทางอีเมลนี้</small>
    </div>
    <div class="field">
      <label for="role">บทบาท</label>
      <select id="role" name="role">
        <?php foreach (ROLE_NAME as $key => $label): ?>
          <option value="<?= $key ?>" <?= $data['role'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="skills">ความถนัด (สำหรับพนักงาน)</label>
      <input id="skills" name="skills" type="text" value="<?= e($data['skills']) ?>" placeholder="เช่น ฮาร์ดแวร์, ซ่อมบอร์ด">
    </div>
    <div class="field">
      <label for="password">รหัสผ่าน<?= $isEdit ? 'ใหม่' : '' ?></label>
      <input id="password" name="password" type="password" autocomplete="new-password">
      <small><?= $isEdit ? 'เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน · ' : '' ?>อย่างน้อย 8 ตัวอักษร</small>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn">บันทึก</button>
      <a href="<?= BASE_URL ?>/admin/users.php" class="btn btn-outline">ยกเลิก</a>
    </div>
  </form>
</section>
<?php page_footer(); ?>
