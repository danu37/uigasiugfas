<?php
require_once __DIR__ . '/auth.php';

// Proses hapus peserta via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_participant') {
    if (!verify_csrf()) {
        set_flash('danger', 'Token keamanan tidak valid.');
        redirect('admin/peserta.php');
    }
    $delId = (int) ($_POST['participant_id'] ?? 0);
    $stmtFind = $pdo->prepare("
        SELECT p.nama, c.file_pdf
        FROM participants p
        LEFT JOIN certificates c ON c.participant_id = p.id
        WHERE p.id = ?
    ");
    $stmtFind->execute([$delId]);
    $row = $stmtFind->fetch();

    if ($row) {
        if (!empty($row['file_pdf']) && is_file(APP_ROOT . '/certificates/' . $row['file_pdf'])) {
            @unlink(APP_ROOT . '/certificates/' . $row['file_pdf']);
        }
        $pdo->prepare("DELETE FROM participants WHERE id = ?")->execute([$delId]);
        set_flash('success', 'Data peserta "' . $row['nama'] . '" berhasil dihapus.');
    }
    redirect('admin/peserta.php');
}

// Parameter Filter, Pencarian, Urutkan, & Pagination
$filterEvent  = (int) ($_GET['event_id'] ?? 0);
$filterStatus = (string) ($_GET['status'] ?? '');
$filterRfid   = (string) ($_GET['rfid'] ?? '');
$searchQuery  = trim((string) ($_GET['q'] ?? ''));
$sortBy       = (string) ($_GET['sort'] ?? 'terbaru');
$perPage      = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [5, 10, 25, 50], true)) {
    $perPage = 10;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$eventsList = $pdo->query("SELECT id, nama_event FROM events ORDER BY tanggal DESC, id DESC")->fetchAll();

$where  = [];
$params = [];

if ($filterEvent > 0) {
    $where[]  = 'p.event_id = ?';
    $params[] = $filterEvent;
}
if ($filterStatus === '1' || $filterStatus === '0') {
    $where[]  = 'p.status_hadir = ?';
    $params[] = (int) $filterStatus;
}
if ($filterRfid === 'ada') {
    $where[] = "(p.rfid_uid IS NOT NULL AND p.rfid_uid <> '')";
} elseif ($filterRfid === 'belum') {
    $where[] = "(p.rfid_uid IS NULL OR p.rfid_uid = '')";
}
if ($searchQuery !== '') {
    $where[] = '(p.nama LIKE ? OR p.kode_peserta LIKE ? OR p.nis LIKE ? OR p.kelas LIKE ? OR p.email LIKE ?)';
    $like    = '%' . $searchQuery . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$orderSql = match ($sortBy) {
    'nama_asc'  => 'ORDER BY p.nama ASC',
    'nama_desc' => 'ORDER BY p.nama DESC',
    'kode_asc'  => 'ORDER BY p.kode_peserta ASC',
    default     => 'ORDER BY p.id DESC',
};

// Fitur Export CSV (mengikuti filter yang sedang aktif, UID RFID tetap disamarkan demi keamanan)
if (($_GET['export'] ?? '') === 'csv') {
    $stmtExp = $pdo->prepare("
        SELECT p.kode_peserta, p.nama, p.nis, p.kelas, p.email, p.no_wa,
               e.nama_event, p.rfid_uid, p.status_hadir, p.waktu_hadir, c.nomor_sertifikat
        FROM participants p
        JOIN events e ON e.id = p.event_id
        LEFT JOIN certificates c ON c.participant_id = p.id
        {$whereSql}
        {$orderSql}
    ");
    $stmtExp->execute($params);
    $exportRows = $stmtExp->fetchAll();

    $fileName = 'data_peserta_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM untuk Excel

    $out = fopen('php://output', 'w');
    fputcsv($out, ['No', 'Kode Peserta', 'Nama Lengkap', 'NIS', 'Kelas / Instansi', 'Email', 'No WhatsApp', 'Kegiatan', 'Status RFID', 'Kehadiran', 'Waktu Hadir', 'Nomor Sertifikat']);
    foreach ($exportRows as $i => $r) {
        fputcsv($out, [
            $i + 1,
            $r['kode_peserta'],
            $r['nama'],
            $r['nis'],
            $r['kelas'],
            $r['email'],
            $r['no_wa'],
            $r['nama_event'],
            !empty($r['rfid_uid']) ? mask_rfid($r['rfid_uid']) : 'Belum Terdaftar',
            (int) $r['status_hadir'] === 1 ? 'Hadir' : 'Belum Hadir',
            $r['waktu_hadir'] ?: '-',
            $r['nomor_sertifikat'] ?: '-',
        ]);
    }
    fclose($out);
    exit;
}

// Hitung total baris untuk Pagination
$stmtCount = $pdo->prepare("
    SELECT COUNT(*)
    FROM participants p
    JOIN events e ON e.id = p.event_id
    {$whereSql}
");
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT p.*, e.nama_event, c.nomor_sertifikat
    FROM participants p
    JOIN events e ON e.id = p.event_id
    LEFT JOIN certificates c ON c.participant_id = p.id
    {$whereSql}
    {$orderSql}
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$participants = $stmt->fetchAll();

$activeQuery = [
    'q'        => $searchQuery,
    'event_id' => $filterEvent > 0 ? $filterEvent : '',
    'status'   => $filterStatus,
    'rfid'     => $filterRfid,
    'sort'     => $sortBy !== 'terbaru' ? $sortBy : '',
    'per_page' => $perPage !== 10 ? $perPage : '',
];
$csvQuery = array_filter(array_merge($activeQuery, ['export' => 'csv']), static fn($v) => $v !== '');
$csvUrl   = base_url('admin/peserta.php') . '?' . http_build_query($csvQuery);

render_admin_header('Manajemen Peserta & RFID', 'peserta');
?>

<div class="surface-card">
    <div class="card-header-row">
        <div>
            <h2 class="card-title">Daftar Peserta &amp; Integrasi Kartu RFID</h2>
            <p style="font-size: 13px; color: var(--slate-500);">
                Kelola data peserta, kode unik, status kehadiran, serta pendaftaran/pengubahan UID RFID (UID disamarkan secara default demi keamanan).
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= e($csvUrl) ?>" class="btn btn-outline btn-sm" download>Export CSV</a>
            <a href="<?= e(base_url('admin/daftar_rfid.php')) ?>" class="btn btn-outline btn-sm">Scan / Daftarkan RFID</a>
            <a href="<?= e(base_url('daftar.php')) ?>" class="btn btn-primary btn-sm">+ Tambah Peserta</a>
        </div>
    </div>

    <!-- Bar Pencarian, Filter Lanjutan, Urutkan & Jumlah per Halaman -->
    <form method="GET" action="<?= e(base_url('admin/peserta.php')) ?>" class="filter-bar">
        <input type="text" name="q" class="form-control filter-search"
               placeholder="Cari nama, kode, NIS, kelas, email..." value="<?= e($searchQuery) ?>">

        <select name="event_id" class="form-control" onchange="this.form.submit()">
            <option value="0">Semua Kegiatan</option>
            <?php foreach ($eventsList as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $filterEvent === (int) $ev['id'] ? 'selected' : '' ?>>
                    <?= e($ev['nama_event']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="status" class="form-control" onchange="this.form.submit()">
            <option value="">Semua Kehadiran</option>
            <option value="1" <?= $filterStatus === '1' ? 'selected' : '' ?>>Sudah Hadir</option>
            <option value="0" <?= $filterStatus === '0' ? 'selected' : '' ?>>Belum Hadir</option>
        </select>

        <select name="rfid" class="form-control" onchange="this.form.submit()">
            <option value="">Semua Status RFID</option>
            <option value="ada" <?= $filterRfid === 'ada' ? 'selected' : '' ?>>Sudah Ada RFID</option>
            <option value="belum" <?= $filterRfid === 'belum' ? 'selected' : '' ?>>Belum Ada RFID</option>
        </select>

        <select name="sort" class="form-control" onchange="this.form.submit()">
            <option value="terbaru" <?= $sortBy === 'terbaru' ? 'selected' : '' ?>>Urut: Terbaru</option>
            <option value="nama_asc" <?= $sortBy === 'nama_asc' ? 'selected' : '' ?>>Urut: Nama A-Z</option>
            <option value="nama_desc" <?= $sortBy === 'nama_desc' ? 'selected' : '' ?>>Urut: Nama Z-A</option>
            <option value="kode_asc" <?= $sortBy === 'kode_asc' ? 'selected' : '' ?>>Urut: Kode Peserta</option>
        </select>

        <select name="per_page" class="form-control" onchange="this.form.submit()" title="Jumlah baris per halaman">
            <?php foreach ([5, 10, 25, 50] as $opt): ?>
                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
        <?php if ($filterEvent > 0 || $filterStatus !== '' || $filterRfid !== '' || $searchQuery !== '' || $sortBy !== 'terbaru' || $perPage !== 10): ?>
            <a href="<?= e(base_url('admin/peserta.php')) ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($participants)): ?>
        <div style="text-align: center; padding: 36px 16px; color: var(--slate-500);">
            Tidak ada data peserta yang sesuai dengan kriteria pencarian.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama &amp; Identitas</th>
                        <th>Kegiatan</th>
                        <th>Kode Peserta</th>
                        <th>UID RFID</th>
                        <th>Kehadiran</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($participants as $idx => $p): ?>
                        <tr>
                            <td><?= $offset + $idx + 1 ?></td>
                            <td>
                                <strong style="color: var(--navy-900);"><?= e($p['nama']) ?></strong>
                                <div style="font-size: 12px; color: var(--slate-500);">
                                    NIS: <?= e($p['nis']) ?> &bull; <?= e($p['kelas']) ?>
                                </div>
                                <div style="font-size: 11.5px; color: var(--slate-400);">
                                    <?= e($p['email']) ?> &bull; <?= e($p['no_wa']) ?>
                                </div>
                            </td>
                            <td><?= e($p['nama_event']) ?></td>
                            <td><span class="code-pill"><?= e($p['kode_peserta']) ?></span></td>
                            <td>
                                <?php if (!empty($p['rfid_uid'])): ?>
                                    <div style="display: inline-flex; align-items: center; gap: 6px;">
                                        <span class="code-pill" style="background: #F1F5F9; color: #334155; border-color: #CBD5E1;"
                                              data-masked="<?= e(mask_rfid($p['rfid_uid'])) ?>"
                                              data-raw="<?= e($p['rfid_uid']) ?>"
                                              data-state="masked"><?= e(mask_rfid($p['rfid_uid'])) ?></span>
                                        <button type="button" class="btn btn-outline btn-sm" style="padding: 3px 8px; font-size: 11px;" data-reveal-uid="1">Lihat</button>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-slate">Belum Ada UID</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $p['status_hadir'] === 1): ?>
                                    <span class="badge badge-success">Hadir</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Belum Hadir</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('admin/daftar_rfid.php?id=' . (int) $p['id'])) ?>" class="btn btn-outline btn-sm" title="Daftarkan atau Ubah UID RFID">
                                        <?= !empty($p['rfid_uid']) ? 'Ubah RFID' : '+ RFID' ?>
                                    </a>
                                    <a href="<?= e(base_url('admin/edit_peserta.php?id=' . (int) $p['id'])) ?>" class="btn btn-outline btn-sm">Ubah</a>
                                    <?php if ((int) $p['status_hadir'] === 1): ?>
                                        <a href="<?= e(base_url('export/generate_pdf.php?participant_id=' . (int) $p['id'])) ?>" class="btn btn-primary btn-sm">PDF</a>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= e(base_url('admin/peserta.php')) ?>" onsubmit="return confirm('Hapus peserta <?= e(addslashes($p['nama'])) ?>?');" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_participant">
                                        <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= render_pagination($page, $totalPages, $totalRows, $perPage, 'admin/peserta.php', $activeQuery) ?>
    <?php endif; ?>
</div>

<?php render_admin_footer(); ?>
