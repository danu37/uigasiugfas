<?php
require_once __DIR__ . '/auth.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM participants WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$participant = $stmt->fetch();

if (!$participant) {
    set_flash('danger', 'Data peserta tidak ditemukan.');
    redirect('admin/peserta.php');
}

$events = $pdo->query("SELECT id, nama_event, tanggal FROM events ORDER BY tanggal DESC, id DESC")->fetchAll();
$errors = [];

$old = [
    'event_id' => (int) $participant['event_id'],
    'nama'     => $participant['nama'],
    'nis'      => $participant['nis'],
    'kelas'    => $participant['kelas'],
    'email'    => $participant['email'],
    'no_wa'    => $participant['no_wa'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Token keamanan tidak valid.';
    }

    $old['event_id'] = (int) ($_POST['event_id'] ?? 0);
    $old['nama']     = trim((string) ($_POST['nama'] ?? ''));
    $old['nis']      = trim((string) ($_POST['nis'] ?? ''));
    $old['kelas']    = trim((string) ($_POST['kelas'] ?? ''));
    $old['email']    = trim((string) ($_POST['email'] ?? ''));
    $old['no_wa']    = trim((string) ($_POST['no_wa'] ?? ''));

    if ($old['nama'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if ($old['nis'] === '') {
        $errors[] = 'NIS / Nomor Identitas wajib diisi.';
    }
    if ($old['kelas'] === '') {
        $errors[] = 'Kelas / Instansi wajib diisi.';
    }
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($old['no_wa'] === '') {
        $errors[] = 'Nomor WhatsApp wajib diisi.';
    }

    if (empty($errors)) {
        $stmtDup = $pdo->prepare("SELECT id FROM participants WHERE event_id = ? AND nis = ? AND id <> ? LIMIT 1");
        $stmtDup->execute([$old['event_id'], $old['nis'], $id]);
        if ($stmtDup->fetch()) {
            $errors[] = 'NIS "' . $old['nis'] . '" sudah terdaftar pada peserta lain di kegiatan tersebut.';
        }
    }

    if (empty($errors)) {
        $stmtUpd = $pdo->prepare("
            UPDATE participants
            SET event_id = ?, nama = ?, nis = ?, kelas = ?, email = ?, no_wa = ?
            WHERE id = ?
        ");
        $stmtUpd->execute([
            $old['event_id'],
            $old['nama'],
            $old['nis'],
            $old['kelas'],
            $old['email'],
            $old['no_wa'],
            $id,
        ]);

        set_flash('success', 'Data peserta "' . $old['nama'] . '" berhasil diperbarui.');
        redirect('admin/peserta.php');
    }
}

render_admin_header('Ubah Data Peserta', 'peserta');
?>

<div class="surface-card" style="max-width: 780px;">
    <div class="card-header-row">
        <div>
            <h2 class="card-title">Ubah Data Peserta — <span class="code-pill"><?= e($participant['kode_peserta']) ?></span></h2>
            <p style="font-size: 13px; color: var(--slate-500);">Perbarui biodata peserta. Untuk mengubah kartu RFID gunakan menu Ubah RFID.</p>
        </div>
        <a href="<?= e(base_url('admin/peserta.php')) ?>" class="btn btn-outline btn-sm">&larr; Kembali</a>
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

    <form method="POST" action="<?= e(base_url('admin/edit_peserta.php?id=' . (int) $id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <div class="form-grid">
            <div class="form-group full">
                <label class="form-label" for="event_id">Kegiatan / Event</label>
                <select id="event_id" name="event_id" class="form-control" required>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?= (int) $ev['id'] ?>" <?= $old['event_id'] === (int) $ev['id'] ? 'selected' : '' ?>>
                            <?= e($ev['nama_event']) ?> (<?= e(format_tanggal_indo($ev['tanggal'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="nama">Nama Lengkap</label>
                <input type="text" id="nama" name="nama" class="form-control" maxlength="100" value="<?= e($old['nama']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="nis">NIS / Nomor Identitas</label>
                <input type="text" id="nis" name="nis" class="form-control" maxlength="30" value="<?= e($old['nis']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="kelas">Kelas / Instansi</label>
                <input type="text" id="kelas" name="kelas" class="form-control" maxlength="50" value="<?= e($old['kelas']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="no_wa">Nomor WhatsApp</label>
                <input type="text" id="no_wa" name="no_wa" class="form-control" maxlength="20" value="<?= e($old['no_wa']) ?>" required>
            </div>

            <div class="form-group full">
                <label class="form-label" for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control" maxlength="100" value="<?= e($old['email']) ?>" required>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 8px;">
            <a href="<?= e(base_url('admin/daftar_rfid.php?id=' . (int) $id)) ?>" class="btn btn-outline">Kelola UID RFID Peserta Ini</a>
            <div style="display: flex; gap: 10px;">
                <a href="<?= e(base_url('admin/peserta.php')) ?>" class="btn btn-outline">Batal</a>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </div>
    </form>
</div>

<?php render_admin_footer(); ?>
