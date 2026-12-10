<?php
require_once __DIR__ . '/koneksi.php';

// Ambil semua event untuk pilihan dropdown
$events = $pdo->query("SELECT id, nama_event, tanggal, waktu, lokasi, info_pendaftaran FROM events ORDER BY tanggal ASC, id DESC")->fetchAll();
$eventsById = [];
foreach ($events as $ev) {
    $eventsById[(int) $ev['id']] = $ev;
}

$selectedEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : (isset($events[0]['id']) ? (int) $events[0]['id'] : 0);

$errors = [];
$registeredTicket = null;

$old = [
    'event_id' => $selectedEventId,
    'nama'     => '',
    'nis'      => '',
    'kelas'    => '',
    'email'    => '',
    'no_wa'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['event_id'] = (int) ($_POST['event_id'] ?? 0);
    $old['nama']     = trim((string) ($_POST['nama'] ?? ''));
    $old['nis']      = trim((string) ($_POST['nis'] ?? ''));
    $old['kelas']    = trim((string) ($_POST['kelas'] ?? ''));
    $old['email']    = trim((string) ($_POST['email'] ?? ''));
    $old['no_wa']    = trim((string) ($_POST['no_wa'] ?? ''));

    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    }
    if (!isset($eventsById[$old['event_id']])) {
        $errors[] = 'Silakan pilih kegiatan / event yang valid.';
    }
    if ($old['nama'] === '' || mb_strlen($old['nama']) < 2) {
        $errors[] = 'Nama lengkap wajib diisi (minimal 2 karakter).';
    }
    if ($old['nis'] === '' || !preg_match('/^[A-Za-z0-9.\-\/]+$/', $old['nis'])) {
        $errors[] = 'NIS / Nomor Identitas wajib diisi (hanya huruf, angka, titik, atau tanda hubung).';
    }
    if ($old['kelas'] === '') {
        $errors[] = 'Kelas atau instansi wajib diisi (contoh: XII RPL 2).';
    }
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Alamat email tidak valid.';
    }
    if ($old['no_wa'] === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $old['no_wa'])) {
        $errors[] = 'Nomor WhatsApp wajib diisi dengan format angka yang benar.';
    }

    // Cek duplikasi identitas pada event yang sama (Sesuai LKPD G.2 & H.3)
    if (empty($errors)) {
        $stmtDup = $pdo->prepare("SELECT id FROM participants WHERE event_id = ? AND nis = ? LIMIT 1");
        $stmtDup->execute([$old['event_id'], $old['nis']]);
        if ($stmtDup->fetch()) {
            $errors[] = 'Pendaftaran ditolak: NIS / Nomor Identitas "' . $old['nis'] . '" sudah terdaftar pada kegiatan ini. Satu identitas tidak boleh mendaftar dua kali pada event yang sama.';
        }
    }

    if (empty($errors)) {
        try {
            $kodePeserta = generate_kode_peserta($pdo);
            $stmtIns = $pdo->prepare("
                INSERT INTO participants (event_id, kode_peserta, nama, nis, kelas, email, no_wa, rfid_uid, status_hadir, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 0, NOW())
            ");
            $stmtIns->execute([
                $old['event_id'],
                $kodePeserta,
                $old['nama'],
                $old['nis'],
                $old['kelas'],
                $old['email'],
                preg_replace('/\s+/', '', $old['no_wa']),
            ]);

            $newId = (int) $pdo->lastInsertId();
            $registeredTicket = [
                'id'           => $newId,
                'kode_peserta' => $kodePeserta,
                'nama'         => $old['nama'],
                'nis'          => $old['nis'],
                'kelas'        => $old['kelas'],
                'email'        => $old['email'],
                'no_wa'        => $old['no_wa'],
                'event'        => $eventsById[$old['event_id']],
            ];

            // Reset field form setelah sukses
            $selectedEventId = $old['event_id'];
            $old = [
                'event_id' => $selectedEventId,
                'nama'     => '',
                'nis'      => '',
                'kelas'    => '',
                'email'    => '',
                'no_wa'    => '',
            ];
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'Identitas (NIS) Anda sudah terdaftar pada kegiatan yang dipilih.';
            } else {
                $errors[] = 'Terjadi kesalahan saat menyimpan pendaftaran: ' . $ex->getMessage();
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
    <title>Registrasi Peserta — <?= e(APP_BRAND) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="canvas-blobs">

    <header class="public-navbar">
        <div class="container navbar-inner">
            <a href="<?= e(base_url('index.php')) ?>" class="brand-logo">
                <img src="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>" alt="Logo <?= e(APP_BRAND) ?>">
                <span><?= e(APP_BRAND) ?></span>
            </a>
            <nav class="nav-links">
                <a href="<?= e(base_url('index.php')) ?>" class="nav-link">Event</a>
                <a href="<?= e(base_url('daftar.php')) ?>" class="nav-link active">Registrasi</a>
                <?php if (!empty($_SESSION['admin_logged_in'])): ?>
                    <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="btn btn-primary btn-sm">Dashboard</a>
                <?php elseif (!empty($_SESSION['participant_id'])): ?>
                    <a href="<?= e(base_url('peserta/status.php')) ?>" class="btn btn-primary btn-sm">Status Saya</a>
                <?php else: ?>
                    <a href="<?= e(base_url('login.php')) ?>" class="btn btn-primary btn-sm">Masuk</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container" style="padding-top: 34px; padding-bottom: 56px;">
        <div style="max-width: 820px; margin: 0 auto;">

            <?php if ($registeredTicket): ?>
                <!-- Bukti Pendaftaran & Kode Peserta Unik Otomatis -->
                <div class="framed-panel" style="margin-bottom: 28px;">
                    <div class="alert alert-success" style="margin-bottom: 18px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div>
                            <strong>Registrasi Berhasil Disimpan!</strong><br>
                            Simpan Kode Peserta unik di bawah ini untuk login ke Portal Peserta dan melakukan verifikasi kehadiran.
                        </div>
                    </div>

                    <div class="ticket-box">
                        <span class="badge badge-blue">KODE PESERTA RESMI</span>
                        <div>
                            <span class="ticket-code-big"><?= e($registeredTicket['kode_peserta']) ?></span>
                        </div>
                        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; margin-top: 8px;">
                            <button type="button" class="btn btn-outline btn-sm" data-copy-text="<?= e($registeredTicket['kode_peserta']) ?>">
                                Salin Kode Peserta
                            </button>
                            <a href="<?= e(base_url('login.php?kode=' . urlencode($registeredTicket['kode_peserta']))) ?>" class="btn btn-primary btn-sm">
                                Login dengan Kode Ini &rarr;
                            </a>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Kode Peserta</th>
                                    <th>Nama Lengkap</th>
                                    <th>NIS / Identitas</th>
                                    <th>Kelas / Instansi</th>
                                    <th>Kegiatan</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="code-pill"><?= e($registeredTicket['kode_peserta']) ?></span></td>
                                    <td><strong><?= e($registeredTicket['nama']) ?></strong></td>
                                    <td><?= e($registeredTicket['nis']) ?></td>
                                    <td><?= e($registeredTicket['kelas']) ?></td>
                                    <td><?= e($registeredTicket['event']['nama_event']) ?></td>
                                    <td><span class="badge badge-blue">Terdaftar</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Formulir Registrasi Peserta (Sesuai LKPD G.2) -->
            <div class="framed-panel">
                <div style="margin-bottom: 22px; padding-bottom: 16px; border-bottom: 1.5px solid var(--border-light);">
                    <span class="badge badge-blue" style="margin-bottom: 8px;">FORMULIR REGISTRASI</span>
                    <h1 style="font-size: 26px; font-weight: 800; color: var(--navy-900);">Pendaftaran Peserta Kegiatan</h1>
                    <p style="font-size: 13.5px; color: var(--slate-500);">Isi data diri dengan benar untuk memperoleh Kode Peserta otomatis dan akses E-Certificate.</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <div>
                            <strong>Mohon periksa kembali formulir Anda:</strong>
                            <ul style="margin-left: 18px; margin-top: 4px;">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= e($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (empty($events)): ?>
                    <div class="alert alert-warning">
                        Belum ada kegiatan yang dibuka untuk pendaftaran saat ini.
                    </div>
                <?php else: ?>
                    <form method="POST" action="<?= e(base_url('daftar.php')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <div class="form-grid">
                            <div class="form-group full">
                                <label class="form-label" for="event_id">Pilih Kegiatan / Event <span class="req">*</span></label>
                                <select id="event_id" name="event_id" class="form-control" required>
                                    <?php foreach ($events as $ev): ?>
                                        <option value="<?= (int) $ev['id'] ?>" <?= ((int) $old['event_id'] === (int) $ev['id']) ? 'selected' : '' ?>>
                                            <?= e($ev['nama_event']) ?> — <?= e(format_tanggal_indo($ev['tanggal'])) ?> (<?= e($ev['lokasi']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="nama">Nama Lengkap <span class="req">*</span></label>
                                <input type="text" id="nama" name="nama" class="form-control" maxlength="100"
                                       placeholder="Contoh: Ahmad Fauzi" value="<?= e($old['nama']) ?>" required>
                                <span class="form-hint">Nama ini akan dicetak langsung pada Sertifikat Digital PDF.</span>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="nis">NIS / Nomor Identitas <span class="req">*</span></label>
                                <input type="text" id="nis" name="nis" class="form-control" maxlength="30"
                                       placeholder="Contoh: 2412004" value="<?= e($old['nis']) ?>" required>
                                <span class="form-hint">Satu NIS hanya dapat mendaftar satu kali pada event yang sama.</span>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="kelas">Kelas atau Instansi <span class="req">*</span></label>
                                <input type="text" id="kelas" name="kelas" class="form-control" maxlength="50"
                                       placeholder="Contoh: XII RPL 2" value="<?= e($old['kelas']) ?>" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="no_wa">Nomor WhatsApp <span class="req">*</span></label>
                                <input type="tel" id="no_wa" name="no_wa" class="form-control" maxlength="20"
                                       placeholder="Contoh: 081234567890" value="<?= e($old['no_wa']) ?>" required>
                            </div>

                            <div class="form-group full">
                                <label class="form-label" for="email">Alamat Email Aktif <span class="req">*</span></label>
                                <input type="email" id="email" name="email" class="form-control" maxlength="100"
                                       placeholder="Contoh: nama.siswa@sekolah.sch.id" value="<?= e($old['email']) ?>" required>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; margin-top: 10px; padding-top: 18px; border-top: 1px solid var(--border-light);">
                            <span style="font-size: 12.8px; color: var(--slate-500);">
                                Sudah mendaftar? <a href="<?= e(base_url('login.php')) ?>"><strong>Login Peserta di sini</strong></a>
                            </span>
                            <button type="submit" class="btn btn-primary btn-lg">
                                Simpan Pendaftaran &amp; Buat Kode Peserta
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

        </div>
    </main>

    <footer class="public-footer">
        <div class="container">
            <strong><?= e(APP_BRAND) ?></strong> &mdash; Sistem Pendaftaran Event &amp; E-Certificate RFID.
        </div>
    </footer>

    <script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
</body>
</html>
