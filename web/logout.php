<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(current_user() ? (is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php') : '/login.php');
}

verify_csrf();
logout_user();
redirect('/');
