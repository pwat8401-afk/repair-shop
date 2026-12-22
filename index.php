<?php
// หน้าแรก: ล็อกอินแล้วไปหน้าของบทบาทตัวเอง ยังไม่ล็อกอินไปหน้าเข้าสู่ระบบ
require __DIR__ . '/includes/bootstrap.php';

$u = current_user();
redirect($u ? ROLE_HOME[$u['role']] : '/login.php');
