<?php
require_once dirname(__DIR__) . '/koneksi.php';

if (!empty($_SESSION['admin_logged_in'])) {
    redirect('admin/dashboard.php');
}

$usernameVal = '';
$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $usernameVal = trim((string) ($_POST['username'] ?? ''));
        $passwordVal = (string) ($_POST['password'] ?? '');

        if ($usernameVal === '' || $passwordVal === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
            $stmt->execute([$usernameVal]);
            $admin = $stmt->fetch();

            // Validasi menggunakan password_verify() sesuai Catatan Keamanan Bagian O
            if ($admin && password_verify($passwordVal, $admin['password'])) {
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id']        = (int) $admin['id'];
                $_SESSION['admin_username']  = $admin['username'];
                $_SESSION['admin_nama']      = $admin['nama_admin'] ?? $admin['username'];

                set_flash('success', 'Selamat datang kembali, ' . ($_SESSION['admin_nama']) . '!');
                redirect('admin/dashboard.php');
            } else {
                $error = 'Username atau password salah. Silakan periksa kembali.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — <?= e(APP_BRAND) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="canvas-blobs">

    <div class="auth-stage">
        <div class="auth-wrapper">
            <div class="auth-frame-card">

                <!-- Top Bar: Brand MANAJEMEN persis di kiri atas seperti gambar referensi -->
                <div class="auth-topbar">
                    <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
                        <?= e(APP_BRAND) ?>
                    </a>
                    <nav class="auth-mode-nav" aria-label="Pilih Mode Login">
                        <a href="<?= e(base_url('login.php')) ?>" class="auth-mode-link">Kode Peserta</a>
                        <a href="<?= e(base_url('login_rfid.php')) ?>" class="auth-mode-link">RFID</a>
                        <a href="<?= e(base_url('admin/login.php')) ?>" class="auth-mode-link active">Admin</a>
                    </nav>
                </div>

                <!-- Layout 2 Kolom Persis Gambar Referensi -->
                <div class="auth-grid">
                    <div class="auth-form-col">
                        <h1 class="auth-title">Login</h1>
                        <p class="auth-subtitle">
                            Selamat datang, silakan masuk ke sistem manajemen event dan sertifikat digital.
                        </p>

                        <?php if ($flash): ?>
                            <div class="alert alert-<?= e($flash['type']) ?>" style="padding: 10px 13px; font-size: 12.5px;">
                                <span><?= e($flash['message']) ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" style="padding: 10px 13px; font-size: 12.5px;">
                                <span><?= e($error) ?></span>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="<?= e(base_url('admin/login.php')) ?>" autocomplete="off">
                            <?= csrf_field() ?>

                            <div class="underline-group">
                                <label class="underline-label" for="username">Username</label>
                                <div class="underline-control">
                                    <input
                                        type="text"
                                        id="username"
                                        name="username"
                                        class="underline-input"
                                        placeholder="Masukkan username panitia"
                                        value="<?= e($usernameVal) ?>"
                                        maxlength="50"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="underline-group">
                                <label class="underline-label" for="password">Password</label>
                                <div class="underline-control">
                                    <input
                                        type="password"
                                        id="password"
                                        name="password"
                                        class="underline-input"
                                        placeholder="Masukkan password Anda"
                                        required
                                    >
                                    <button type="button" class="eye-toggle-btn" data-toggle-visibility="password" title="Tampilkan / Sembunyikan Password">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12Z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn-login-primary">LOGIN</button>
                        </form>
                    </div>

                    <div class="auth-art-col">
                        <img src="<?= e(base_url('assets/img/login-illustration.svg')) ?>" alt="Ilustrasi Manajemen Sistem">
                    </div>
                </div>

                <div class="auth-footer-note">
                    <a href="<?= e(base_url('index.php')) ?>">&larr; Kembali ke Beranda</a>
                </div>

            </div>
        </div>
    </div>

    <script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
</body>
</html>
