<?php
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    log_activity($u['id'], 'ออกจากระบบ');
}
$_SESSION = [];
session_destroy();
redirect('/login.php');
