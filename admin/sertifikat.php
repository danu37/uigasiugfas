<?php
require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/export/generate_pdf.php';

$cfgPath = APP_ROOT . '/uploads/template/config.json';
$templateCfg = [
    'instansi'         => APP_BRAND,
    'sub_instansi'     => 'Sistem Manajemen Kegiatan & Sertifikasi Digital',
    'judul_sertifikat' => 'SERTIFIKAT PENGHARGAAN',
];
if (is_file($cfgPath)) {
    $loaded = json_decode((string) file_get_contents($cfgPath), true);
    if (is_array($loaded)) {
        $templateCfg = array_merge($templateCfg, array_filter($loaded));
    }
}

// Simpan konfigurasi teks template sertifikat atau generate massal bagi peserta hadir
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Token keamanan tidak valid.');
        redirect('admin/sertifikat.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_template') {
        $templateCfg['instansi']         = trim((string) ($_POST['instansi'] ?? '')) ?: APP_BRAND;
        $templateCfg['sub_instansi']     = trim((string) ($_POST['sub_instansi'] ?? '')) ?: 'Sistem Manajemen Kegiatan & Sertifikasi Digital';
        $templateCfg['judul_sertifikat'] = trim((string) ($_POST['judul_sertifikat'] ?? '')) ?: 'SERTIFIKAT PENGHARGAAN';

        if (!is_dir(dirname($cfgPath))) {
            mkdir(dirname($cfgPath), 0755, true);
        }
        file_put_contents($cfgPath, json_encode($templateCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        set_flash('success', 'Konfigurasi template Sertifikat Digital berhasil diperbarui.');
        redirect('admin/sertifikat.php');
    }

    if ($action === 'issue_single') {
        $pId = (int) ($_POST['participant_id'] ?? 0);
        try {
            $res = issue_and_render_certificate_pdf($pdo, $pId);
            set_flash('success', 'Sertifikat berhasil diterbitkan dengan nomor ' . $res['nomor_sertifikat'] . '.');
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menerbitkan sertifikat: ' . $e->getMessage());
        }
        redirect('admin/sertifikat.php');
    }

    if ($action === 'issue_all_attended') {
        $eligibleIds = $pdo->query("
            SELECT p.id
            FROM participants p
            LEFT JOIN certificates c ON c.participant_id = p.id
            WHERE p.status_hadir = 1 AND c.id IS NULL
            ORDER BY p.id ASC
        ")->fetchAll(PDO::FETCH_COLUMN);

        $countIssued = 0;
        foreach ($eligibleIds as $eid) {
            try {
                issue_and_render_certificate_pdf($pdo, (int) $eid);
                $countIssued++;
            } catch (Throwable $_) {
            }
        }
        set_flash('success', $countIssued > 0
            ? "Berhasil menerbitkan {$countIssued} sertifikat PDF baru untuk peserta yang sudah hadir."
            : 'Seluruh peserta yang hadir sudah memiliki sertifikat aktif.');
        redirect('admin/sertifikat.php');
    }
}

// Filter, Pencarian & Pagination Peserta Berstatus Hadir
$searchCert  = trim((string) ($_GET['q'] ?? ''));
$filterEvent = (int) ($_GET['event_id'] ?? 0);
$filterTerbit = (string) ($_GET['terbit'] ?? '');
$perPage     = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [5, 10, 25, 50], true)) {
    $perPage = 10;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$eventsList = $pdo->query("SELECT id, nama_event FROM events ORDER BY tanggal DESC, id DESC")->fetchAll();

$where  = ['p.status_hadir = 1'];
$params = [];

if ($filterEvent > 0) {
    $where[]  = 'p.event_id = ?';
    $params[] = $filterEvent;
}
if ($filterTerbit === 'sudah') {
    $where[] = 'c.id IS NOT NULL';
} elseif ($filterTerbit === 'belum') {
    $where[] = 'c.id IS NULL';
}
if ($searchCert !== '') {
    $where[] = '(p.nama LIKE ? OR p.kode_peserta LIKE ? OR p.kelas LIKE ? OR c.nomor_sertifikat LIKE ?)';
    $like    = '%' . $searchCert . '%';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmtCount = $pdo->prepare("
    SELECT COUNT(*)
    FROM participants p
    JOIN events e ON e.id = p.event_id
    LEFT JOIN certificates c ON c.participant_id = p.id
    {$whereSql}
");
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT p.*, e.nama_event, e.tanggal AS tanggal_event, e.penanggung_jawab,
           c.id AS cert_id, c.nomor_sertifikat, c.tanggal_terbit, c.file_pdf
    FROM participants p
    JOIN events e ON e.id = p.event_id
    LEFT JOIN certificates c ON c.participant_id = p.id
    {$whereSql}
    ORDER BY c.id DESC, p.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$eligibleParticipants = $stmt->fetchAll();

render_admin_header('Manajemen Sertifikat Digital PDF', 'sertifikat');
?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 22px; margin-bottom: 24px; align-items: start;">

    <!-- Pengaturan Kop & Judul Template Sertifikat -->
    <section class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">Pengaturan Template Sertifikat</h2>
                <p style="font-size: 12.8px; color: var(--slate-500);">Sesuaikan nama penyelenggara dan judul pada cetakan PDF Dompdf.</p>
            </div>
        </div>

        <form method="POST" action="<?= e(base_url('admin/sertifikat.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_template">

            <div class="form-group">
                <label class="form-label" for="instansi">Nama Penyelenggara / Brand</label>
                <input type="text" id="instansi" name="instansi" class="form-control" maxlength="80"
                       value="<?= e($templateCfg['instansi']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="sub_instansi">Sub-Judul Instansi</label>
                <input type="text" id="sub_instansi" name="sub_instansi" class="form-control" maxlength="120"
                       value="<?= e($templateCfg['sub_instansi']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="judul_sertifikat">Judul Sertifikat</label>
                <input type="text" id="judul_sertifikat" name="judul_sertifikat" class="form-control" maxlength="80"
                       value="<?= e($templateCfg['judul_sertifikat']) ?>" required>
            </div>

            <button type="submit" class="btn btn-primary btn-sm">Simpan Template</button>
        </form>
    </section>

    <!-- Pratinjau Visual Template Sertifikat -->
    <section class="surface-card">
        <div class="card-header-row">
            <h2 class="card-title">Pratinjau Desain Sertifikat</h2>
            <span class="badge badge-blue">A4 Landscape PDF</span>
        </div>

        <div class="cert-preview-frame">
            <div style="font-size: 11.5px; font-weight: 800; letter-spacing: 0.16em; color: var(--frame-cobalt); text-transform: uppercase;">
                <?= e($templateCfg['instansi']) ?>
            </div>
            <div style="font-size: 10.5px; color: var(--slate-500); margin-bottom: 10px;">
                <?= e($templateCfg['sub_instansi']) ?>
            </div>
            <div style="font-size: 20px; font-weight: 800; color: var(--navy-900); letter-spacing: 0.06em; margin-bottom: 4px;">
                <?= e($templateCfg['judul_sertifikat']) ?>
            </div>
            <span class="code-pill" style="font-size: 11px;">Nomor: CERT/001/<?= date('Y') ?></span>

            <div style="font-size: 11.5px; color: var(--slate-500); margin-top: 12px;">Diberikan kepada:</div>
            <div style="font-family: Georgia, serif; font-size: 23px; font-style: italic; font-weight: 700; color: var(--frame-cobalt); border-bottom: 1px solid var(--primary-border); display: inline-block; padding: 2px 24px; margin: 4px 0 8px;">
                Ahmad Fauzi
            </div>
            <div style="font-size: 12px; color: var(--slate-600);">
                Atas kehadiran sebagai Peserta pada <strong>Seminar Teknologi Informasi</strong>
            </div>
            <div style="margin-top: 14px; font-size: 11.5px; color: var(--navy-900);">
                Penanggung Jawab: <strong>Muh Faqihuddin Assholih, S.Kom</strong>
            </div>
        </div>
    </section>
</div>

<!-- Tabel Penerbitan & Unduh Sertifikat (Khusus Peserta Berstatus Hadir) -->
<section class="surface-card">
    <div class="card-header-row">
        <div>
            <h2 class="card-title">Daftar Peserta Berhak Sertifikat (Status: Hadir)</h2>
            <p style="font-size: 13px; color: var(--slate-500);">Sesuai aturan penerbitan, hanya peserta yang telah diverifikasi HADIR yang dapat diterbitkan sertifikatnya.</p>
        </div>

        <form method="POST" action="<?= e(base_url('admin/sertifikat.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="issue_all_attended">
            <button type="submit" class="btn btn-primary btn-sm">Terbitkan Semua Peserta Hadir</button>
        </form>
    </div>

    <!-- Filter & Pencarian Sertifikat -->
    <form method="GET" action="<?= e(base_url('admin/sertifikat.php')) ?>" class="filter-bar">
        <input type="text" name="q" class="form-control filter-search"
               placeholder="Cari nama, kode peserta, atau nomor sertifikat..." value="<?= e($searchCert) ?>">

        <select name="event_id" class="form-control" onchange="this.form.submit()">
            <option value="0">Semua Kegiatan</option>
            <?php foreach ($eventsList as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $filterEvent === (int) $ev['id'] ? 'selected' : '' ?>>
                    <?= e($ev['nama_event']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="terbit" class="form-control" onchange="this.form.submit()">
            <option value="">Semua Status Terbit</option>
            <option value="sudah" <?= $filterTerbit === 'sudah' ? 'selected' : '' ?>>Sudah Terbit</option>
            <option value="belum" <?= $filterTerbit === 'belum' ? 'selected' : '' ?>>Belum Terbit</option>
        </select>

        <select name="per_page" class="form-control" onchange="this.form.submit()" title="Jumlah baris per halaman">
            <?php foreach ([5, 10, 25, 50] as $opt): ?>
                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
        <?php if ($searchCert !== '' || $filterEvent > 0 || $filterTerbit !== '' || $perPage !== 10): ?>
            <a href="<?= e(base_url('admin/sertifikat.php')) ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($eligibleParticipants)): ?>
        <div style="text-align: center; padding: 34px 16px; color: var(--slate-500);">
            <?= ($searchCert !== '' || $filterEvent > 0 || $filterTerbit !== '')
                ? 'Tidak ada data sertifikat yang sesuai dengan filter yang dipilih.'
                : 'Belum ada peserta yang berstatus Hadir. Lakukan verifikasi kehadiran terlebih dahulu di menu <a href="' . e(base_url('admin/verifikasi.php')) . '"><strong>Verifikasi Kehadiran</strong></a>.' ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Peserta</th>
                        <th>Kegiatan</th>
                        <th>Kehadiran</th>
                        <th>Nomor Sertifikat</th>
                        <th>Tanggal Terbit</th>
                        <th>Aksi PDF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($eligibleParticipants as $idx => $ep): ?>
                        <tr>
                            <td><?= $offset + $idx + 1 ?></td>
                            <td>
                                <strong><?= e($ep['nama']) ?></strong>
                                <div style="font-size: 12px; color: var(--slate-500);">
                                    <span class="code-pill" style="font-size: 11px; padding: 1px 7px;"><?= e($ep['kode_peserta']) ?></span>
                                    &bull; <?= e($ep['kelas']) ?>
                                </div>
                            </td>
                            <td><?= e($ep['nama_event']) ?></td>
                            <td><span class="badge badge-success">Hadir</span></td>
                            <td>
                                <?php if (!empty($ep['nomor_sertifikat'])): ?>
                                    <span class="code-pill"><?= e($ep['nomor_sertifikat']) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-slate">Belum Terbit</span>
                                <?php endif; ?>
                            </td>
                            <td><?= !empty($ep['tanggal_terbit']) ? e(format_tanggal_indo($ep['tanggal_terbit'])) : '-' ?></td>
                            <td>
                                <div class="table-actions">
                                    <?php if (empty($ep['cert_id'])): ?>
                                        <form method="POST" action="<?= e(base_url('admin/sertifikat.php')) ?>" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="issue_single">
                                            <input type="hidden" name="participant_id" value="<?= (int) $ep['id'] ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Terbitkan PDF</button>
                                        </form>
                                    <?php else: ?>
                                        <a href="<?= e(base_url('export/generate_pdf.php?participant_id=' . (int) $ep['id'] . '&preview=1')) ?>"
                                           target="_blank" class="btn btn-outline btn-sm">Lihat</a>
                                        <a href="<?= e(base_url('export/generate_pdf.php?participant_id=' . (int) $ep['id'])) ?>"
                                           class="btn btn-primary btn-sm">Unduh PDF</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= render_pagination($page, $totalPages, $totalRows, $perPage, 'admin/sertifikat.php', [
            'q'        => $searchCert,
            'event_id' => $filterEvent > 0 ? $filterEvent : '',
            'terbit'   => $filterTerbit,
            'per_page' => $perPage !== 10 ? $perPage : '',
        ]) ?>
    <?php endif; ?>
</section>

<?php render_admin_footer(); ?>
