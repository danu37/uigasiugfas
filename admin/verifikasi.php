<?php
require_once __DIR__ . '/auth.php';

$metode = ($_GET['metode'] ?? $_POST['metode'] ?? 'kode') === 'rfid' ? 'rfid' : 'kode';
$foundParticipant = null;
$lookupError = '';
$duplicateAttendanceAlert = '';
$confirmSuccessMsg = '';

// TAHAP 1: Pencarian Peserta via Kode Peserta (Metode A) atau Kartu RFID (Metode B)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'lookup') {
    if (!verify_csrf()) {
        $lookupError = 'Sesi formulir kedaluwarsa. Silakan ulangi.';
    } elseif ($metode === 'kode') {
        $kode = strtoupper(trim((string) ($_POST['kode_peserta'] ?? '')));
        if ($kode === '') {
            $lookupError = 'Masukkan Kode Peserta terlebih dahulu.';
        } else {
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event, e.tanggal, e.lokasi
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.kode_peserta = ?
                LIMIT 1
            ");
            $stmt->execute([$kode]);
            $foundParticipant = $stmt->fetch();
            if (!$foundParticipant) {
                $lookupError = 'Verifikasi Ditolak: Kode Peserta "' . $kode . '" tidak terdaftar dalam database.';
            }
        }
    } else {
        $uid = normalize_rfid($_POST['rfid_uid'] ?? '');
        if ($uid === null) {
            $lookupError = 'Silakan tempelkan Kartu RFID pada reader atau masukkan UID.';
        } else {
            $stmt = $pdo->prepare("
                SELECT p.*, e.nama_event, e.tanggal, e.lokasi
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.rfid_uid = ?
                LIMIT 1
            ");
            $stmt->execute([$uid]);
            $foundParticipant = $stmt->fetch();
            if (!$foundParticipant) {
                $lookupError = 'Verifikasi Ditolak: UID Kartu RFID tidak terdaftar pada sistem.';
            }
        }
    }

    // Jika peserta sudah hadir sebelumnya, tampilkan peringatan penolakan pencatatan ganda!
    if ($foundParticipant && (int) $foundParticipant['status_hadir'] === 1) {
        $waktuHadirInfo = !empty($foundParticipant['waktu_hadir'])
            ? date('d/m/Y H:i:s', strtotime($foundParticipant['waktu_hadir']))
            : 'sebelumnya';
        $duplicateAttendanceAlert = 'PENCATATAN KEHADIRAN GANDA DITOLAK: Peserta "' . $foundParticipant['nama'] . '" (' . $foundParticipant['kode_peserta'] . ') SUDAH TERCATAT HADIR pada ' . $waktuHadirInfo . '. Peserta yang sudah hadir tidak dapat dicatat ulang.';
    }
}

// TAHAP 2: Konfirmasi Kehadiran di Sisi Server (Sesuai LKPD F.3 & G.8)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'confirm') {
    if (!verify_csrf()) {
        $lookupError = 'Token keamanan tidak valid.';
    } else {
        $pId = (int) ($_POST['participant_id'] ?? 0);

        $pdo->beginTransaction();
        try {
            $stmtLock = $pdo->prepare("
                SELECT p.*, e.nama_event, e.tanggal, e.lokasi
                FROM participants p
                JOIN events e ON e.id = p.event_id
                WHERE p.id = ?
                FOR UPDATE
            ");
            $stmtLock->execute([$pId]);
            $target = $stmtLock->fetch();

            if (!$target) {
                $pdo->rollBack();
                $lookupError = 'Verifikasi Ditolak: Data peserta tidak ditemukan.';
            } elseif ((int) $target['status_hadir'] === 1) {
                // Pencegahan ganda ketat di sisi server!
                $pdo->rollBack();
                $foundParticipant = $target;
                $duplicateAttendanceAlert = 'PENCATATAN KEHADIRAN GANDA DITOLAK: Peserta "' . $target['nama'] . '" (' . $target['kode_peserta'] . ') sudah berstatus HADIR di database.';
            } else {
                $stmtUpd = $pdo->prepare("UPDATE participants SET status_hadir = 1, waktu_hadir = NOW() WHERE id = ? AND status_hadir = 0");
                $stmtUpd->execute([$pId]);
                $pdo->commit();

                // Ambil data terbaru setelah update
                $stmtRefresh = $pdo->prepare("
                    SELECT p.*, e.nama_event, e.tanggal, e.lokasi
                    FROM participants p
                    JOIN events e ON e.id = p.event_id
                    WHERE p.id = ?
                ");
                $stmtRefresh->execute([$pId]);
                $foundParticipant = $stmtRefresh->fetch();
                $confirmSuccessMsg = 'Kehadiran berhasil dikonfirmasi! Status peserta "' . $target['nama'] . '" kini berubah menjadi HADIR dan berhak mengunduh Sertifikat Digital.';
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $lookupError = 'Terjadi kesalahan server saat mencatat kehadiran: ' . $ex->getMessage();
        }
    }
}

// Riwayat kehadiran terbaru
$recentAttendances = $pdo->query("
    SELECT p.id, p.kode_peserta, p.nama, p.kelas, p.waktu_hadir, e.nama_event
    FROM participants p
    JOIN events e ON e.id = p.event_id
    WHERE p.status_hadir = 1
    ORDER BY COALESCE(p.waktu_hadir, p.created_at) DESC, p.id DESC
    LIMIT 8
")->fetchAll();

render_admin_header('Verifikasi Kehadiran Peserta', 'verifikasi');
?>

<!-- Tab Pemilih Metode A (Kode Peserta) & Metode B (Kartu RFID) -->
<div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
    <a href="<?= e(base_url('admin/verifikasi.php?metode=kode')) ?>"
       class="btn <?= $metode === 'kode' ? 'btn-primary' : 'btn-outline' ?>">
        Metode A &mdash; Input Kode Peserta
    </a>
    <a href="<?= e(base_url('admin/verifikasi.php?metode=rfid')) ?>"
       class="btn <?= $metode === 'rfid' ? 'btn-primary' : 'btn-outline' ?>">
        Metode B &mdash; Scan Kartu RFID
    </a>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 22px; align-items: start;">

    <!-- Panel Pencarian & Konfirmasi Kehadiran -->
    <section class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">
                    <?= $metode === 'rfid' ? 'Metode B: Verifikasi Kartu RFID' : 'Metode A: Verifikasi Kode Peserta' ?>
                </h2>
                <p style="font-size: 13px; color: var(--slate-500);">
                    <?= $metode === 'rfid'
                        ? 'Peserta menempelkan kartu pada RFID Reader, sistem menampilkan nama peserta, lalu panitia mengonfirmasi kehadiran.'
                        : 'Masukkan Kode Peserta unik (misal: EVT002B), periksa identitas peserta, lalu klik Konfirmasi Kehadiran.' ?>
                </p>
            </div>
        </div>

        <?php if ($lookupError !== ''): ?>
            <div class="alert alert-danger">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
                <span><?= e($lookupError) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($duplicateAttendanceAlert !== ''): ?>
            <div class="alert alert-danger">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
                <div><strong><?= e($duplicateAttendanceAlert) ?></strong></div>
            </div>
        <?php endif; ?>

        <?php if ($confirmSuccessMsg !== ''): ?>
            <div class="alert alert-success">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
                <div><strong><?= e($confirmSuccessMsg) ?></strong></div>
            </div>
        <?php endif; ?>

        <!-- Form Pencarian Peserta -->
        <form method="POST" action="<?= e(base_url('admin/verifikasi.php?metode=' . $metode)) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="metode" value="<?= e($metode) ?>">
            <input type="hidden" name="step" value="lookup">

            <?php if ($metode === 'rfid'): ?>
                <div class="rfid-tap-indicator">
                    <div class="rfid-pulse-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 15h4M15 10a3 3 0 0 1 0 4M17.5 8a6 6 0 0 1 0 8"/>
                        </svg>
                    </div>
                    <div class="rfid-tap-text">
                        <strong>Reader RFID Siap Memindai</strong>
                        <span>Tempelkan kartu peserta pada pembaca USB</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="rfid_verify_input">UID Kartu RFID</label>
                    <div style="display: flex; gap: 8px;">
                        <input
                            type="password"
                            id="rfid_verify_input"
                            name="rfid_uid"
                            class="form-control"
                            placeholder="Menunggu kartu RFID..."
                            data-rfid-autofocus="1"
                            required
                        >
                        <button type="button" class="btn btn-outline btn-sm" data-toggle-visibility="rfid_verify_input">Lihat</button>
                    </div>
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label class="form-label" for="kode_verify_input">Masukkan Kode Peserta</label>
                    <input
                        type="text"
                        id="kode_verify_input"
                        name="kode_peserta"
                        class="form-control"
                        placeholder="Contoh: EVT002B"
                        style="text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em;"
                        autofocus
                        required
                    >
                </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary" style="width: 100%;">
                Cari &amp; Periksa Data Peserta
            </button>
        </form>

        <!-- Hasil Pencarian & Tombol Konfirmasi Kehadiran -->
        <?php if ($foundParticipant): ?>
            <div style="margin-top: 22px; padding-top: 20px; border-top: 2px dashed var(--border-card);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                    <strong style="font-size: 15px; color: var(--navy-900);">Data Peserta Ditemukan</strong>
                    <span class="code-pill"><?= e($foundParticipant['kode_peserta']) ?></span>
                </div>

                <table class="data-table" style="margin-bottom: 16px;">
                    <tbody>
                        <tr>
                            <th style="width: 38%;">Nama Peserta</th>
                            <td><strong style="font-size: 15px; color: var(--navy-900);"><?= e($foundParticipant['nama']) ?></strong></td>
                        </tr>
                        <tr>
                            <th>NIS / Kelas</th>
                            <td><?= e($foundParticipant['nis']) ?> &bull; <?= e($foundParticipant['kelas']) ?></td>
                        </tr>
                        <tr>
                            <th>Kegiatan</th>
                            <td><?= e($foundParticipant['nama_event']) ?></td>
                        </tr>
                        <tr>
                            <th>Kartu RFID</th>
                            <td><?= e(mask_rfid($foundParticipant['rfid_uid'])) ?></td>
                        </tr>
                        <tr>
                            <th>Status Saat Ini</th>
                            <td>
                                <?php if ((int) $foundParticipant['status_hadir'] === 1): ?>
                                    <span class="badge badge-success">Sudah Hadir</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Belum Hadir</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php if ((int) $foundParticipant['status_hadir'] === 0): ?>
                    <form method="POST" action="<?= e(base_url('admin/verifikasi.php?metode=' . $metode)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="metode" value="<?= e($metode) ?>">
                        <input type="hidden" name="step" value="confirm">
                        <input type="hidden" name="participant_id" value="<?= (int) $foundParticipant['id'] ?>">
                        <button type="submit" class="btn btn-success btn-lg" style="width: 100%;">
                            KONFIRMASI KEHADIRAN SEKARANG
                        </button>
                    </form>
                <?php else: ?>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-disabled" disabled style="flex: 1;">
                            Kehadiran Sudah Tercatat (Terkunci)
                        </button>
                        <?php if ($confirmSuccessMsg !== ''): ?>
                            <a href="<?= e(base_url('export/generate_pdf.php?participant_id=' . (int) $foundParticipant['id'])) ?>" class="btn btn-primary">
                                Terbitkan Sertifikat PDF
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Panel Log Peserta yang Sudah Diverifikasi Hadir -->
    <section class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">Log Kehadiran Terverifikasi</h2>
                <p style="font-size: 12.8px; color: var(--slate-500);">Peserta di bawah ini berstatus Hadir dan berhak mengunduh E-Certificate.</p>
            </div>
        </div>

        <?php if (empty($recentAttendances)): ?>
            <p style="font-size: 13.5px; color: var(--slate-500);">Belum ada peserta yang dikonfirmasi hadir.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Peserta</th>
                            <th>Waktu Hadir</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentAttendances as $att): ?>
                            <tr>
                                <td><span class="code-pill"><?= e($att['kode_peserta']) ?></span></td>
                                <td>
                                    <strong><?= e($att['nama']) ?></strong>
                                    <div style="font-size: 11.5px; color: var(--slate-500);"><?= e($att['nama_event']) ?></div>
                                </td>
                                <td style="font-size: 12px;">
                                    <?= !empty($att['waktu_hadir']) ? e(date('d/m/Y H:i', strtotime($att['waktu_hadir']))) : '-' ?>
                                </td>
                                <td><span class="badge badge-success">Hadir</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

</div>

<?php render_admin_footer(); ?>
