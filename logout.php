<?php
require_once __DIR__ . '/koneksi.php';

$role = $_GET['role'] ?? 'all';

if ($role === 'admin') {
    unset(
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_id'],
        $_SESSION['admin_username'],
        $_SESSION['admin_nama']
    );
    session_regenerate_id(true);
    set_flash('info', 'Anda telah keluar dari sesi Administrator.');
    redirect('admin/login.php');
}

if ($role === 'peserta') {
    unset(
        $_SESSION['participant_id'],
        $_SESSION['participant_kode'],
        $_SESSION['participant_auth']
    );
    session_regenerate_id(true);
    set_flash('info', 'Anda telah keluar dari Portal Peserta.');
    redirect('login.php');
}

// Default: bersihkan seluruh session
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

session_start();
set_flash('info', 'Anda telah berhasil logout.');
redirect('login.php');
