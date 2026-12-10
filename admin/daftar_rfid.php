<?php
require_once __DIR__ . '/auth.php';

$selectedId = (int) ($_GET['id'] ?? $_POST['participant_id'] ?? 0);
$errors = [];

// Proses penyimpanan / penghapusan UID RFID
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Token keamanan tidak valid.';
    } else {
        $pId    = (int) ($_POST['participant_id'] ?? 0);
        $action = (string) ($_POST['rfid_action'] ?? 'save');

        $stmtP = $pdo->prepare("SELECT * FROM participants WHERE id = ? LIMIT 1");
        $stmtP->execute([$pId]);
        $targetP = $stmtP->fetch();

        if (!$targetP) {
            $errors[] = 'Silakan pilih peserta yang valid terlebih dahulu.';
        } elseif ($action === 'unlink') {
            $pdo->prepare("UPDATE participants SET rfid_uid = NULL WHERE id = ?")->execute([$pId]);
            set_flash('info', 'Kartu RFID untuk peserta "' . $targetP['nama'] . '" berhasil dilepas.');
            redirect('admin/daftar_rfid.php?id=' . $pId);
        } else {
            $uid = normalize_rfid($_POST['rfid_uid'] ?? '');
            if ($uid === null || strlen($uid) < 4) {
                $errors[] = 'UID RFID tidak boleh kosong (minimal 4 karakter heksadesimal/alfanumerik).';
            } else {
                // Validasi UNIQUE mutlak: satu UID RFID hanya untuk 1 data pendaftaran peserta
                $stmtDup = $pdo->prepare("
                    SELECT p.nama, p.kode_peserta, e.nama_event
                    FROM participants p
                    JOIN events e ON e.id = p.event_id
                    WHERE p.rfid_uid = ? AND p.id <> ?
                    LIMIT 1
                ");
                $stmtDup->execute([$uid, $pId]);
                $owner = $stmtDup->fetch();

                if ($owner) {
                    $errors[] = 'Pendaftaran UID Ditolak: Kartu RFID tersebut sudah terhubung dengan peserta lain (' . $owner['nama'] . ' — ' . $owner['kode_peserta'] . '). Satu UID hanya boleh untuk satu pendaftaran.';
                } else {
                    $pdo->prepare("UPDATE participants SET rfid_uid = ? WHERE id = ?")->execute([$uid, $pId]);
                    set_flash('success', 'UID Kartu RFID berhasil dihubungkan ke peserta "' . $targetP['nama'] . '" (' . $targetP['kode_peserta'] . ').');
                    redirect('admin/peserta.php');
                }
            }
        }
    }
}

// Daftar seluruh peserta untuk dropdown pemilih
$allParticipants = $pdo->query("
    SELECT p.id, p.kode_peserta, p.nama, p.nis, p.kelas, p.rfid_uid, e.nama_event
    FROM participants p
    JOIN events e ON e.id = p.event_id
    ORDER BY p.id DESC
")->fetchAll();

$currentParticipant = null;
foreach ($allParticipants as $row) {
    if ((int) $row['id'] === $selectedId) {
        $currentParticipant = $row;
        break;
    }
}
if (!$currentParticipant && !empty($allParticipants) && $selectedId === 0) {
    $currentParticipant = $allParticipants[0];
    $selectedId = (int) $currentParticipant['id'];
}

render_admin_header('Pendaftaran & Pengubahan UID RFID', 'rfid');
?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(330px, 1fr)); gap: 22px; align-items: start;">

    <!-- Panel Input / Scan RFID Reader -->
    <section class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">Hubungkan Kartu RFID Peserta</h2>
                <p style="font-size: 13px; color: var(--slate-500);">Pilih peserta lalu tempelkan kartu pada RFID Reader USB (atau ketik UID simulasi).</p>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul style="margin-left: 18px;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (empty($allParticipants)): ?>
            <div class="alert alert-warning">
                Belum ada peserta terdaftar. Silakan tambahkan peserta terlebih dahulu.
            </div>
        <?php else: ?>
            <form method="GET" action="<?= e(base_url('admin/daftar_rfid.php')) ?>" style="margin-bottom: 18px;">
                <label class="form-label" for="select_id">1. Pilih Peserta</label>
                <select id="select_id" name="id" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($allParticipants as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $selectedId ? 'selected' : '' ?>>
                            [<?= e($p['kode_peserta']) ?>] <?= e($p['nama']) ?> — <?= e($p['nama_event']) ?> <?= !empty($p['rfid_uid']) ? '(Sudah Ada RFID)' : '(Belum Ada RFID)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($currentParticipant): ?>
                <div class="rfid-tap-indicator" title="Klik agar fokus siap menerima pembacaan kartu RFID">
                    <div class="rfid-pulse-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 15h4M15 10a3 3 0 0 1 0 4M17.5 8a6 6 0 0 1 0 8"/>
                        </svg>
                    </div>
                    <div class="rfid-tap-text">
                        <strong>Mode Pembacaan RFID Aktif</strong>
                        <span>Tempelkan kartu pada USB Reader untuk mengisi kolom UID otomatis</span>
                    </div>
                </div>

                <form method="POST" action="<?= e(base_url('admin/daftar_rfid.php?id=' . (int) $currentParticipant['id'])) ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="participant_id" value="<?= (int) $currentParticipant['id'] ?>">
                    <input type="hidden" name="rfid_action" value="save">

                    <div class="form-group">
                        <label class="form-label" for="rfid_uid_field">2. Scan / Masukkan UID RFID Baru <span class="req">*</span></label>
                        <div style="display: flex; gap: 8px;">
                            <input
                                type="password"
                                id="rfid_uid_field"
                                name="rfid_uid"
                                class="form-control"
                                placeholder="Tempelkan kartu RFID (contoh simulasi: D4E5F6A7)"
                                maxlength="100"
                                data-rfid-autofocus="1"
                                required
                            >
                            <button type="button" class="btn btn-outline btn-sm" data-toggle-visibility="rfid_uid_field">
                                Tampil/Tutup
                            </button>
                        </div>
                        <span class="form-hint">Satu UID RFID bersifat unik dan tidak dapat dipakai oleh pendaftaran lain.</span>
                    </div>

                    <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 18px;">
                        <a href="<?= e(base_url('admin/peserta.php')) ?>" class="btn btn-outline">&larr; Daftar Peserta</a>
                        <button type="submit" class="btn btn-primary">Simpan UID RFID</button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- Panel Informasi Peserta Terpilih -->
    <?php if ($currentParticipant): ?>
        <section class="surface-card">
            <div class="card-header-row">
                <h2 class="card-title">Detail Peserta Terpilih</h2>
                <span class="code-pill"><?= e($currentParticipant['kode_peserta']) ?></span>
            </div>

            <table class="data-table" style="margin-bottom: 18px;">
                <tbody>
                    <tr>
                        <th style="width: 38%;">Nama Peserta</th>
                        <td><strong><?= e($currentParticipant['nama']) ?></strong></td>
                    </tr>
                    <tr>
                        <th>NIS / Identitas</th>
                        <td><?= e($currentParticipant['nis']) ?></td>
                    </tr>
                    <tr>
                        <th>Kelas / Instansi</th>
                        <td><?= e($currentParticipant['kelas']) ?></td>
                    </tr>
                    <tr>
                        <th>Kegiatan</th>
                        <td><?= e($currentParticipant['nama_event']) ?></td>
                    </tr>
                    <tr>
                        <th>Status Kartu RFID</th>
                        <td>
                            <?php if (!empty($currentParticipant['rfid_uid'])): ?>
                                <span class="badge badge-blue">Terhubung (<?= e(mask_rfid($currentParticipant['rfid_uid'])) ?>)</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Belum Terdaftar</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>

            <?php if (!empty($currentParticipant['rfid_uid'])): ?>
                <form method="POST" action="<?= e(base_url('admin/daftar_rfid.php?id=' . (int) $currentParticipant['id'])) ?>"
                      onsubmit="return confirm('Lepaskan tautan kartu RFID dari peserta ini?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="participant_id" value="<?= (int) $currentParticipant['id'] ?>">
                    <input type="hidden" name="rfid_action" value="unlink">
                    <button type="submit" class="btn btn-danger btn-sm">Lepas / Hapus Tautan UID Saat Ini</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

</div>

<?php render_admin_footer(); ?>
