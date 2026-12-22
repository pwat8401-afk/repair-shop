<?php
// ส่วนหัว/เมนูข้าง/ส่วนท้ายที่ใช้ร่วมกันทุกหน้าหลังล็อกอิน
// วิธีใช้: page_header('ชื่อหน้า', 'key ของเมนู');  ...เนื้อหา...  page_footer();

const MENUS = [
    'owner' => [
        ['dashboard', 'แดชบอร์ด',       '/owner/index.php'],
        ['job_new',   'รับงานใหม่',      '/owner/job_new.php'],
        ['jobs',      'รายการงานซ่อม',   '/owner/jobs.php'],
        ['reports',   'รายงานสรุป',      null],
    ],
    'staff' => [
        ['my_jobs',   'งานของฉัน',       '/staff/index.php'],
    ],
    'admin' => [
        ['overview',  'ภาพรวมระบบ',      '/admin/index.php'],
        ['users',     'จัดการผู้ใช้',      '/admin/users.php'],
        ['logs',      'ประวัติการใช้งาน',  null],
    ],
];

function page_header(string $title, string $active = ''): void {
    $u = current_user();
    ?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · ระบบงานซ่อม</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
</head>
<body>
<div class="app">
  <nav class="sidebar" aria-label="เมนูหลัก">
    <div class="brand">
      <strong>งานซ่อม</strong>
      <span><?= e(ROLE_NAME[$u['role']]) ?></span>
    </div>
    <div class="menu">
      <?php foreach (MENUS[$u['role']] as [$key, $label, $href]): ?>
        <?php if ($href): ?>
          <a href="<?= BASE_URL . $href ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php else: ?>
          <span class="soon"><?= e($label) ?> <small>เร็ว ๆ นี้</small></span>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <div class="me">
      <div class="avatar" aria-hidden="true"><?= e(mb_substr($u['name'], 0, 1)) ?></div>
      <div>
        <div class="me-name"><?= e($u['name']) ?></div>
        <a href="<?= BASE_URL ?>/logout.php" class="logout">ออกจากระบบ</a>
      </div>
    </div>
  </nav>
  <main class="content">
    <?php if ($f = flash()): ?>
      <div class="alert alert-<?= e($f[0]) ?>"><?= e($f[1]) ?></div>
    <?php endif; ?>
<?php
}

function page_footer(): void {
    ?>
  </main>
</div>
</body>
</html>
<?php
}
