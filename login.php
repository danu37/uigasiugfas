<?php
require_once __DIR__ . '/koneksi.php';

if (!empty($_SESSION['participant_id'])) {
    redirect('peserta/status.php');
}

$prefillKode = isset($_GET['kode']) ? strtoupper(trim((string) $_GET['kode'])) : '';
$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Sesi login kedaluwarsa. Silakan muat ulang halaman dan coba kembali.';
    } else {
        $kodeInput = strtoupper(trim((string) ($_POST['kode_peserta'] ?? '')));
        $rfidInput = normalize_rfid($_POST['rfid_uid'] ?? '');
        $prefillKode = $kodeInput;

        if ($kodeInput === '' && ($rfidInput === null || $rfidInput === '')) {
            $error = 'Masukkan Kode Peserta unik Anda atau tempelkan Kartu RFID.';
        } elseif ($kodeInput !== '' && $rfidInput !== null) {
            // Jika keduanya diisi, pastikan mengarah ke peserta yang sama
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.kode_peserta = ? AND p.rfid_uid = ?
                LIMIT 1
            ");
            $stmt->execute([$kodeInput, $rfidInput]);
            $participant = $stmt->fetch();
            if (!$participant) {
                $error = 'Kombinasi Kode Peserta dan UID Kartu RFID tidak cocok atau belum terdaftar.';
            }
        } elseif ($kodeInput !== '') {
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.kode_peserta = ?
                LIMIT 1
            ");
            $stmt->execute([$kodeInput]);
            $participant = $stmt->fetch();
            if (!$participant) {
                $error = 'Kode Peserta tidak ditemukan. Pastikan Anda sudah melakukan registrasi.';
            }
        } else {
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.rfid_uid = ?
                LIMIT 1
            ");
            $stmt->execute([$rfidInput]);
            $participant = $stmt->fetch();
            if (!$participant) {
                $error = 'Kartu RFID tidak terdaftar atau belum dihubungkan oleh panitia.';
            }
        }

        if ($error === '' && !empty($participant)) {
            session_regenerate_id(true);
            $_SESSION['participant_id']   = (int) $participant['id'];
            $_SESSION['participant_kode'] = $participant['kode_peserta'];
            $_SESSION['participant_auth'] = ($rfidInput !== null && $kodeInput === '') ? 'RFID' : 'KODE';
            set_flash('success', 'Selamat datang, ' . $participant['nama'] . '! Anda berhasil masuk ke portal peserta.');
            redirect('peserta/status.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Peserta — <?= e(APP_BRAND) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="canvas-blobs">

    <div class="auth-stage">
        <div class="auth-wrapper">
            <div class="auth-frame-card">

                <!-- Top Bar: Brand MANAJEMEN di Kiri Atas & Switch Mode Simpel -->
                <div class="auth-topbar">
                    <a href="<?= e(base_url('index.php')) ?>" class="auth-brand">
                        <?= e(APP_BRAND) ?>
                    </a>
                    <nav class="auth-mode-nav" aria-label="Pilih Mode Login">
                        <a href="<?= e(base_url('login.php')) ?>" class="auth-mode-link active">Kode Peserta</a>
                        <a href="<?= e(base_url('login_rfid.php')) ?>" class="auth-mode-link">RFID</a>
                        <a href="<?= e(base_url('admin/login.php')) ?>" class="auth-mode-link">Admin</a>
                    </nav>
                </div>

                <!-- Main Two-Column Content Matching Reference Image -->
                <div class="auth-grid">
                    <div class="auth-form-col">
                        <h1 class="auth-title">Login</h1>
                        <p class="auth-subtitle">
                            Masukkan Kode Peserta unik Anda untuk melihat status kehadiran dan mengunduh E-Certificate.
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

                        <form method="POST" action="<?= e(base_url('login.php')) ?>" autocomplete="off">
                            <?= csrf_field() ?>

                            <div class="underline-group">
                                <label class="underline-label" for="kode_peserta">Kode Peserta</label>
                                <div class="underline-control">
                                    <input
                                        type="text"
                                        id="kode_peserta"
                                        name="kode_peserta"
                                        class="underline-input"
                                        placeholder="Contoh: EVT001A"
                                        value="<?= e($prefillKode) ?>"
                                        maxlength="50"
                                        style="text-transform: uppercase;"
                                        autofocus
                                        required
                                    >
                                </div>
                            </div>

                            <button type="submit" class="btn-login-primary">LOGIN</button>
                        </form>

                        <div class="auth-helper-links">
                            <span>Belum terdaftar? <a href="<?= e(base_url('daftar.php')) ?>">Daftar Kegiatan</a></span>
                        </div>
                    </div>

                    <div class="auth-art-col">
                        <img src="<?= e(base_url('assets/img/login-illustration.svg')) ?>" alt="Ilustrasi Login Manajemen Event">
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
