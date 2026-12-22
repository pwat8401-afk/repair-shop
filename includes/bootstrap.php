<?php
// ไฟล์เริ่มต้นที่ทุกหน้าต้อง require: ตั้งค่า, session, ฟังก์ชันช่วย, ตรวจสิทธิ์
require_once __DIR__ . '/../config.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

const ROLE_HOME = [
    'owner' => '/owner/index.php',
    'staff' => '/staff/index.php',
    'admin' => '/admin/index.php',
];
const ROLE_NAME = [
    'owner' => 'เจ้าของร้าน',
    'staff' => 'พนักงาน',
    'admin' => 'ผู้ดูแลระบบ',
];

// ---------- ฟังก์ชันช่วยทั่วไป ----------

// กันโค้ด HTML/JS แทรก (XSS): ใช้ทุกครั้งที่แสดงข้อมูลจากผู้ใช้หรือฐานข้อมูล
function e($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// ข้อความแจ้งเตือนครั้งเดียว (แสดงหลัง redirect)
function flash(?string $msg = null, string $type = 'success'): ?array {
    if ($msg !== null) {
        $_SESSION['flash'] = [$type, $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function log_activity(?int $userId, string $action): void {
    db()->prepare('INSERT INTO activity_logs (user_id, action) VALUES (?, ?)')
        ->execute([$userId, $action]);
}

// ---------- CSRF: กันการส่งฟอร์มปลอมจากเว็บอื่น ----------

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('คำขอไม่ถูกต้อง กรุณากลับไปลองใหม่');
    }
}

// ---------- การเข้าสู่ระบบและสิทธิ์ ----------

function current_user(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
            $st->execute([$_SESSION['user_id']]);
            $user = $st->fetch() ?: null;
            if ($user === null) {           // ถูกปิดใช้งานหรือถูกลบ → ออกจากระบบ
                $_SESSION = [];
                session_destroy();
            }
        }
    }
    return $user;
}

function require_login(): array {
    $u = current_user();
    if ($u === null) {
        redirect('/login.php');
    }
    return $u;
}

// ใช้ที่หัวไฟล์ของทุกหน้า เช่น require_role('admin') หรือ require_role('owner', 'admin')
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('<meta charset="utf-8"><p style="font-family:sans-serif">คุณไม่มีสิทธิ์เข้าถึงหน้านี้ · <a href="'
            . BASE_URL . ROLE_HOME[$u['role']] . '">กลับหน้าหลัก</a></p>');
    }
    return $u;
}
