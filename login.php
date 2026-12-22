<?php
require __DIR__ . '/includes/bootstrap.php';

// ล็อกอินอยู่แล้ว → ไปหน้าของบทบาทตัวเอง
if ($u = current_user()) {
    redirect(ROLE_HOME[$u['role']]);
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
    } elseif (!$user['is_active']) {
        $error = 'บัญชีนี้ถูกปิดใช้งาน กรุณาติดต่อผู้ดูแลระบบ';
    } else {
        session_regenerate_id(true);          // กันการขโมย session
        $_SESSION['user_id'] = $user['id'];
        db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        log_activity($user['id'], 'เข้าสู่ระบบ');
        redirect(ROLE_HOME[$user['role']]);   // แยกหน้าตามบทบาท
    }
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>เข้าสู่ระบบ · ระบบงานซ่อม</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<div class="login">
  <section class="login-brand">
    <h1>ระบบบริหารจัดการ<br>งานซ่อมร้านคอมพิวเตอร์</h1>
    <p>รับงาน แจกจ่ายงานให้พนักงานผ่านอีเมล และติดตามสถานะงานซ่อมได้ในที่เดียว</p>
  </section>
  <section class="login-main">
    <form class="login-card" method="post" novalidate>
      <?= csrf_field() ?>
      <div>
        <h2>เข้าสู่ระบบ</h2>
        <p style="margin:6px 0 0;color:var(--muted)">กรอกอีเมลและรหัสผ่านที่ได้รับจากผู้ดูแลระบบ</p>
      </div>
      <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>
      <div class="field">
        <label for="email">อีเมล</label>
        <input id="email" name="email" type="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
      </div>
      <div class="field">
        <label for="password">รหัสผ่าน</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn">เข้าสู่ระบบ</button>
    </form>
  </section>
</div>
</body>
</html>
