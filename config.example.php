<?php
// ===== ตัวอย่างไฟล์ตั้งค่า =====
// คัดลอกไฟล์นี้เป็น config.php แล้วใส่ค่าจริงของเครื่องคุณ
// (config.php ไม่ถูกเก็บขึ้น GitHub เพราะมีรหัสผ่าน)

// ฐานข้อมูล (ค่าเริ่มต้นของ XAMPP)
define('DB_HOST', 'localhost');
define('DB_NAME', 'repair_shop');
define('DB_USER', 'root');
define('DB_PASS', '');

// อีเมลที่ระบบใช้ส่ง (Gmail + App Password 16 หลัก)
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USER', 'your.shop.email@gmail.com');
define('MAIL_PASS', 'xxxx xxxx xxxx xxxx');
define('MAIL_FROM_NAME', 'ระบบงานซ่อม');

// ที่อยู่เว็บของระบบ (ใช้สร้างลิงก์ในอีเมล)
define('BASE_URL', 'http://localhost/repair-shop');

date_default_timezone_set('Asia/Bangkok');

// เชื่อมต่อฐานข้อมูลด้วย PDO
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}
