<?php
require_once __DIR__ . '/auth.php';

$errors = [];
$old = [
    'nama_event'       => '',
    'deskripsi'        => '',
    'tanggal'          => date('Y-m-d'),
    'waktu'            => '08:00 - 12:00 WIB',
    'lokasi'           => '',
    'info_pendaftaran' => 'Terbuka untuk Siswa & Umum (Gratis + E-Certificate)',
    'penanggung_jawab' => 'Muh Faqihuddin Assholih, S.Kom',
    'jabatan_pj'       => 'Ketua Penyelenggara',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Token keamanan tidak valid. Silakan ulangi pengiriman formulir.';
    }

    foreach ($old as $key => $_) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    if ($old['nama_event'] === '') {
        $errors[] = 'Nama kegiatan wajib diisi.';
    }
    if ($old['deskripsi'] === '') {
        $errors[] = 'Deskripsi kegiatan wajib diisi.';
    }
    if ($old['tanggal'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $old['tanggal'])) {
        $errors[] = 'Tanggal kegiatan tidak valid.';
    }
    if ($old['lokasi'] === '') {
        $errors[] = 'Lokasi kegiatan wajib diisi.';
    }

    $posterFilename = null;
    if (!empty($_FILES['poster']['name']) && $_FILES['poster']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['poster']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Gagal mengunggah file poster (kode error: ' . (int) $_FILES['poster']['error'] . ').';
        } elseif ($_FILES['poster']['size'] > 4 * 1024 * 1024) {
            $errors[] = 'Ukuran file poster maksimal 4 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES['poster']['tmp_name']);
            $allowedMimes = [
                'image/jpeg'    => 'jpg',
                'image/png'     => 'png',
                'image/webp'    => 'webp',
                'image/svg+xml' => 'svg',
            ];
            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Format poster harus berupa JPG, PNG, WEBP, atau SVG.';
            } else {
                $uploadDir = APP_ROOT . '/uploads/poster';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $posterFilename = 'poster_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
                if (!move_uploaded_file($_FILES['poster']['tmp_name'], $uploadDir . '/' . $posterFilename)) {
                    $errors[] = 'Gagal menyimpan file poster ke direktori uploads/poster.';
                }
            }
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("
            INSERT INTO events (nama_event, deskripsi, tanggal, waktu, lokasi, info_pendaftaran, penanggung_jawab, jabatan_pj, poster)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $old['nama_event'],
            $old['deskripsi'],
            $old['tanggal'],
            $old['waktu'] !== '' ? $old['waktu'] : '08:00 - 12:00 WIB',
            $old['lokasi'],
            $old['info_pendaftaran'] !== '' ? $old['info_pendaftaran'] : 'Terbuka untuk peserta',
            $old['penanggung_jawab'] !== '' ? $old['penanggung_jawab'] : 'Muh Faqihuddin Assholih, S.Kom',
            $old['jabatan_pj'] !== '' ? $old['jabatan_pj'] : 'Ketua Penyelenggara',
            $posterFilename,
        ]);

        set_flash('success', 'Kegiatan "' . $old['nama_event'] . '" berhasil ditambahkan.');
        redirect('admin/event.php');
    }
}

render_admin_header('Tambah Kegiatan Baru', 'event');
?>

<div class="surface-card" style="max-width: 860px;">
    <div class="card-header-row">
        <div>
            <h2 class="card-title">Formulir Tambah Event</h2>
            <p style="font-size: 13px; color: var(--slate-500);">Tambahkan kegiatan baru untuk ditampilkan pada halaman publik dan sistem pendaftaran.</p>
        </div>
        <a href="<?= e(base_url('admin/event.php')) ?>" class="btn btn-outline btn-sm">&larr; Kembali</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div>
                <strong>Gagal menyimpan event:</strong>
                <ul style="margin-left: 18px; margin-top: 4px;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= e(base_url('admin/tambah_event.php')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-group full">
                <label class="form-label" for="nama_event">Nama Kegiatan / Event <span class="req">*</span></label>
                <input type="text" id="nama_event" name="nama_event" class="form-control" maxlength="150"
                       placeholder="Contoh: Seminar Teknologi Informasi" value="<?= e($old['nama_event']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="tanggal">Tanggal Pelaksanaan <span class="req">*</span></label>
                <input type="date" id="tanggal" name="tanggal" class="form-control" value="<?= e($old['tanggal']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="waktu">Waktu Kegiatan</label>
                <input type="text" id="waktu" name="waktu" class="form-control" maxlength="60"
                       placeholder="Contoh: 08:00 - 12:00 WIB" value="<?= e($old['waktu']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="lokasi">Lokasi Kegiatan <span class="req">*</span></label>
                <input type="text" id="lokasi" name="lokasi" class="form-control" maxlength="150"
                       placeholder="Contoh: Aula Utama Sekolah" value="<?= e($old['lokasi']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="info_pendaftaran">Informasi Pendaftaran</label>
                <input type="text" id="info_pendaftaran" name="info_pendaftaran" class="form-control" maxlength="255"
                       value="<?= e($old['info_pendaftaran']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="penanggung_jawab">Nama Penanggung Jawab (Di Sertifikat)</label>
                <input type="text" id="penanggung_jawab" name="penanggung_jawab" class="form-control" maxlength="100"
                       value="<?= e($old['penanggung_jawab']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="jabatan_pj">Jabatan Penanggung Jawab</label>
                <input type="text" id="jabatan_pj" name="jabatan_pj" class="form-control" maxlength="100"
                       value="<?= e($old['jabatan_pj']) ?>">
            </div>

            <div class="form-group full">
                <label class="form-label" for="deskripsi">Deskripsi Kegiatan <span class="req">*</span></label>
                <textarea id="deskripsi" name="deskripsi" class="form-control" placeholder="Tuliskan penjelasan lengkap kegiatan..." required><?= e($old['deskripsi']) ?></textarea>
            </div>

            <div class="form-group full">
                <label class="form-label" for="poster">Unggah Poster Kegiatan (Opsional)</label>
                <input type="file" id="poster" name="poster" class="form-control" accept=".jpg,.jpeg,.png,.webp,.svg">
                <span class="form-hint">Format JPG, PNG, WEBP, atau SVG (Maks. 4 MB). Jika dikosongkan, sistem menampilkan poster tema biru default.</span>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
            <a href="<?= e(base_url('admin/event.php')) ?>" class="btn btn-outline">Batal</a>
            <button type="submit" class="btn btn-primary">Simpan Event</button>
        </div>
    </form>
</div>

<?php render_admin_footer(); ?>
