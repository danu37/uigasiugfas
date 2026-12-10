<?php
require_once dirname(__DIR__) . '/koneksi.php';

if (empty($_SESSION['participant_id'])) {
    set_flash('warning', 'Silakan login menggunakan Kode Peserta atau Kartu RFID terlebih dahulu.');
    redirect('login.php');
}

$participantId = (int) $_SESSION['participant_id'];

// Selalu ambil status terbaru dari database (mencegah manipulasi session/URL)
$stmt = $pdo->prepare("
    SELECT p.*,
           e.nama_event, e.deskripsi, e.tanggal, e.waktu, e.lokasi, e.penanggung_jawab,
           c.nomor_sertifikat, c.tanggal_terbit, c.file_pdf
    FROM participants p
    JOIN events e ON e.id = p.event_id
    LEFT JOIN certificates c ON c.participant_id = p.id
    WHERE p.id = ?
    LIMIT 1
");
$stmt->execute([$participantId]);
$participant = $stmt->fetch();

if (!$participant) {
    unset($_SESSION['participant_id'], $_SESSION['participant_kode'], $_SESSION['participant_auth']);
    set_flash('danger', 'Data pendaftaran tidak ditemukan. Silakan login kembali.');
    redirect('login.php');
}

$isHadir = ((int) $participant['status_hadir'] === 1);
$flash   = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pendaftaran &amp; Sertifikat — <?= e(APP_BRAND) ?></title>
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
                <a href="<?= e(base_url('index.php')) ?>" class="nav-link">Daftar Event</a>
                <a href="<?= e(base_url('peserta/status.php')) ?>" class="nav-link active">Status Saya</a>
                <a href="<?= e(base_url('logout.php?role=peserta')) ?>" class="btn btn-danger btn-sm">Logout</a>
            </nav>
        </div>
    </header>

    <main class="container" style="padding-top: 34px; padding-bottom: 56px;">
        <div style="max-width: 920px; margin: 0 auto;">

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <div class="framed-panel">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding-bottom: 20px; margin-bottom: 24px; border-bottom: 1.5px solid var(--border-light);">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                            <span class="badge badge-blue">PORTAL PESERTA</span>
                            <span class="badge badge-slate">Metode Login: <?= e($_SESSION['participant_auth'] ?? 'KODE') ?></span>
                        </div>
                        <h1 style="font-size: 27px; font-weight: 800; color: var(--navy-900);"><?= e($participant['nama']) ?></h1>
                        <p style="font-size: 13.8px; color: var(--slate-500);">
                            NIS / Identitas: <strong><?= e($participant['nis']) ?></strong> &bull; Kelas / Instansi: <strong><?= e($participant['kelas']) ?></strong>
                        </p>
                    </div>

                    <div style="text-align: right;">
                        <div style="font-size: 11.5px; color: var(--slate-500); margin-bottom: 4px;">KODE PESERTA UNIK</div>
                        <span class="code-pill" style="font-size: 18px; padding: 6px 16px;"><?= e($participant['kode_peserta']) ?></span>
                    </div>
                </div>

                <!-- Ringkasan Status Kehadiran & Sertifikat (Sesuai Contoh Tabel LKPD G.9 & G.11) -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 24px;">
                    <div class="surface-card" style="background: #F8FBFF;">
                        <h2 style="font-size: 15px; font-weight: 800; color: var(--navy-900); margin-bottom: 12px;">Informasi Kegiatan</h2>
                        <div style="font-size: 16.5px; font-weight: 800; color: var(--frame-cobalt); margin-bottom: 10px;">
                            <?= e($participant['nama_event']) ?>
                        </div>
                        <div style="font-size: 13px; color: var(--slate-600); display: flex; flex-direction: column; gap: 6px;">
                            <div><strong>Tanggal:</strong> <?= e(format_tanggal_indo($participant['tanggal'])) ?></div>
                            <div><strong>Waktu:</strong> <?= e($participant['waktu']) ?></div>
                            <div><strong>Lokasi:</strong> <?= e($participant['lokasi']) ?></div>
                            <div><strong>Kartu RFID:</strong> <?= e(mask_rfid($participant['rfid_uid'])) ?></div>
                        </div>
                    </div>

                    <div class="surface-card" style="background: <?= $isHadir ? '#F2FDF8' : '#FFFDF5' ?>; border-color: <?= $isHadir ? '#A7F3D0' : '#FDE68A' ?>;">
                        <h2 style="font-size: 15px; font-weight: 800; color: var(--navy-900); margin-bottom: 12px;">Status Kehadiran &amp; Sertifikat</h2>

                        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 13.5px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="color: var(--slate-600);">Status Kehadiran:</span>
                                <?php if ($isHadir): ?>
                                    <span class="badge badge-success">Hadir</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Belum Hadir</span>
                                <?php endif; ?>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="color: var(--slate-600);">Status Sertifikat:</span>
                                <?php if ($isHadir): ?>
                                    <span class="badge badge-blue">Dapat Diunduh</span>
                                <?php else: ?>
                                    <span class="badge badge-slate">Terkunci</span>
                                <?php endif; ?>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="color: var(--slate-600);">Nomor Sertifikat:</span>
                                <strong><?= !empty($participant['nomor_sertifikat']) ? e($participant['nomor_sertifikat']) : ($isHadir ? 'Otomatis saat diunduh' : '-') ?></strong>
                            </div>
                        </div>

                        <div style="margin-top: 18px; padding-top: 14px; border-top: 1px solid rgba(15, 35, 66, 0.08);">
                            <?php if ($isHadir): ?>
                                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                                    <a href="<?= e(base_url('peserta/unduh_sertifikat.php')) ?>" class="btn btn-primary" style="flex: 1;">
                                        UNDUH SERTIFIKAT
                                    </a>
                                    <a href="<?= e(base_url('peserta/unduh_sertifikat.php?preview=1')) ?>" target="_blank" class="btn btn-outline">
                                        Lihat PDF
                                    </a>
                                </div>
                            <?php else: ?>
                                <button type="button" class="btn btn-disabled" disabled style="width: 100%; margin-bottom: 8px;">
                                    UNDUH SERTIFIKAT (BELUM TERSEDIA)
                                </button>
                                <p style="font-size: 12px; color: #B45309; line-height: 1.45;">
                                    Sertifikat hanya diberikan kepada peserta yang sudah melakukan verifikasi kehadiran di meja panitia menggunakan Kode Peserta atau Kartu RFID.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tabel Ringkasan Resmi -->
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nama Peserta</th>
                                <th>Kegiatan</th>
                                <th>Nomor Sertifikat</th>
                                <th>Status Kehadiran</th>
                                <th>Status Sertifikat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong><?= e($participant['nama']) ?></strong></td>
                                <td><?= e($participant['nama_event']) ?></td>
                                <td><?= !empty($participant['nomor_sertifikat']) ? '<span class="code-pill">' . e($participant['nomor_sertifikat']) . '</span>' : '<em>Terbit otomatis saat diunduh</em>' ?></td>
                                <td><?= $isHadir ? '<span class="badge badge-success">Hadir</span>' : '<span class="badge badge-warning">Belum Hadir</span>' ?></td>
                                <td><?= $isHadir ? '<span class="badge badge-blue">Dapat Diunduh</span>' : '<span class="badge badge-slate">Belum Memenuhi Syarat</span>' ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

            </div>

        </div>
    </main>

    <footer class="public-footer">
        <div class="container">
            <strong><?= e(APP_BRAND) ?></strong> &mdash; Portal Peserta &amp; E-Certificate Digital.
        </div>
    </footer>

    <script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
</body>
</html>
