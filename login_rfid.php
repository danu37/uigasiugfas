<?php
require_once __DIR__ . '/koneksi.php';

if (!empty($_SESSION['participant_id'])) {
    redirect('peserta/status.php');
}

$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Sesi login kedaluwarsa. Silakan muat ulang halaman dan coba kembali.';
    } else {
        $rfidUid = normalize_rfid($_POST['rfid_uid'] ?? '');

        if ($rfidUid === null) {
            $error = 'Silakan tempelkan Kartu RFID pada reader atau masukkan UID simulasi.';
        } else {
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.rfid_uid = ?
                LIMIT 1
            ");
            $stmt->execute([$rfidUid]);
            $participant = $stmt->fetch();

            if (!$participant) {
                $error = 'Akses ditolak: UID Kartu RFID tidak terdaftar pada sistem.';
            } else {
                session_regenerate_id(true);
                $_SESSION['participant_id']   = (int) $participant['id'];
                $_SESSION['participant_kode'] = $participant['kode_peserta'];
                $_SESSION['participant_auth'] = 'RFID';
                set_flash('success', 'Kartu RFID dikenali! Selamat datang, ' . $participant['nama'] . '.');
                redirect('peserta/status.php');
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
    <title>Login Kartu RFID — <?= e(APP_BRAND) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="canvas-blobs">

    <div class="auth-stage">
        <div class="auth-wrapper">
            <div class="auth-frame-card">

                <div class="auth-topbar">
                    <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
                        <?= e(APP_BRAND) ?>
                    </a>
                    <nav class="auth-mode-nav" aria-label="Pilih Mode Login">
                        <a href="<?= e(base_url('login.php')) ?>" class="auth-mode-link">Kode Peserta</a>
                        <a href="<?= e(base_url('login_rfid.php')) ?>" class="auth-mode-link active">RFID</a>
                        <a href="<?= e(base_url('admin/login.php')) ?>" class="auth-mode-link">Admin</a>
                    </nav>
                </div>

                <div class="auth-grid">
                    <div class="auth-form-col">
                        <h1 class="auth-title">Login RFID</h1>
                        <p class="auth-subtitle">
                            Tempelkan kartu RFID peserta pada USB Reader atau ketik UID untuk simulasi perangkat.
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

                        <div class="rfid-tap-indicator" title="Klik untuk memfokuskan kursor ke pembaca RFID">
                            <div class="rfid-pulse-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                                    <path d="M6 15h4M15 10a3 3 0 0 1 0 4M17.5 8a6 6 0 0 1 0 8"/>
                                </svg>
                            </div>
                            <div class="rfid-tap-text">
                                <strong>Reader Siap Membaca Kartu</strong>
                                <span>Tempelkan kartu pada RFID Reader USB</span>
                            </div>
                        </div>

                        <form method="POST" action="<?= e(base_url('login_rfid.php')) ?>" autocomplete="off">
                            <?= csrf_field() ?>

                            <div class="underline-group">
                                <label class="underline-label" for="rfid_uid_scan">UID Kartu RFID</label>
                                <div class="underline-control">
                                    <input
                                        type="password"
                                        id="rfid_uid_scan"
                                        name="rfid_uid"
                                        class="underline-input"
                                        placeholder="Menunggu pembacaan kartu RFID..."
                                        maxlength="100"
                                        data-rfid-autofocus="1"
                                        required
                                    >
                                    <button type="button" class="eye-toggle-btn" data-toggle-visibility="rfid_uid_scan" title="Tampilkan / Sembunyikan Simulasi UID">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12Z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn-login-primary">MASUK</button>
                        </form>

                        <div class="auth-helper-links">
                            <span>Belum terdaftar? <a href="<?= e(base_url('daftar.php')) ?>">Daftar Kegiatan</a></span>
                        </div>
                    </div>

                    <div class="auth-art-col">
                        <img src="<?= e(base_url('assets/img/login-illustration.svg')) ?>" alt="Ilustrasi Login RFID">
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
