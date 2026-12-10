<?php
require_once __DIR__ . '/auth.php';

$searchQ   = trim((string) ($_GET['q'] ?? ''));
$filterTgl = (string) ($_GET['waktu'] ?? '');
$sortBy    = (string) ($_GET['sort'] ?? 'terbaru');
$perPage   = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [5, 10, 25, 50], true)) {
    $perPage = 10;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$where  = [];
$params = [];

if ($searchQ !== '') {
    $where[] = '(e.nama_event LIKE ? OR e.lokasi LIKE ? OR e.penanggung_jawab LIKE ?)';
    $like    = '%' . $searchQ . '%';
    array_push($params, $like, $like, $like);
}
if ($filterTgl === 'akan_datang') {
    $where[] = 'e.tanggal >= CURDATE()';
} elseif ($filterTgl === 'selesai') {
    $where[] = 'e.tanggal < CURDATE()';
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$orderSql = match ($sortBy) {
    'terdekat'   => 'ORDER BY e.tanggal ASC, e.id DESC',
    'terpopuler' => 'ORDER BY total_peserta DESC, e.tanggal DESC',
    'nama_asc'   => 'ORDER BY e.nama_event ASC',
    default      => 'ORDER BY e.tanggal DESC, e.id DESC',
};

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM events e {$whereSql}");
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT e.*,
           COUNT(p.id) AS total_peserta,
           COALESCE(SUM(CASE WHEN p.status_hadir = 1 THEN 1 ELSE 0 END), 0) AS total_hadir
    FROM events e
    LEFT JOIN participants p ON p.event_id = e.id
    {$whereSql}
    GROUP BY e.id
    {$orderSql}
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$events = $stmt->fetchAll();

render_admin_header('Manajemen Event', 'event');
?>

<div class="surface-card">
    <div class="card-header-row">
        <div>
            <h2 class="card-title">Daftar Kegiatan / Event</h2>
            <p style="font-size: 13px; color: var(--slate-500);">Kelola informasi kegiatan, jadwal, lokasi, penanggung jawab sertifikat, dan poster kegiatan.</p>
        </div>
        <a href="<?= e(base_url('admin/tambah_event.php')) ?>" class="btn btn-primary">+ Tambah Event</a>
    </div>

    <!-- Bar Pencarian, Filter, Urutkan & Jumlah per Halaman -->
    <form method="GET" action="<?= e(base_url('admin/event.php')) ?>" class="filter-bar">
        <input type="text" name="q" class="form-control filter-search"
               placeholder="Cari nama kegiatan, lokasi, atau penanggung jawab..." value="<?= e($searchQ) ?>">

        <select name="waktu" class="form-control" onchange="this.form.submit()">
            <option value="">Semua Jadwal</option>
            <option value="akan_datang" <?= $filterTgl === 'akan_datang' ? 'selected' : '' ?>>Akan Datang</option>
            <option value="selesai" <?= $filterTgl === 'selesai' ? 'selected' : '' ?>>Sudah Selesai</option>
        </select>

        <select name="sort" class="form-control" onchange="this.form.submit()">
            <option value="terbaru" <?= $sortBy === 'terbaru' ? 'selected' : '' ?>>Urut: Tanggal Terbaru</option>
            <option value="terdekat" <?= $sortBy === 'terdekat' ? 'selected' : '' ?>>Urut: Jadwal Terdekat</option>
            <option value="terpopuler" <?= $sortBy === 'terpopuler' ? 'selected' : '' ?>>Urut: Peserta Terbanyak</option>
            <option value="nama_asc" <?= $sortBy === 'nama_asc' ? 'selected' : '' ?>>Urut: Nama A-Z</option>
        </select>

        <select name="per_page" class="form-control" onchange="this.form.submit()" title="Jumlah baris per halaman">
            <?php foreach ([5, 10, 25, 50] as $opt): ?>
                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
        <?php if ($searchQ !== '' || $filterTgl !== '' || $sortBy !== 'terbaru' || $perPage !== 10): ?>
            <a href="<?= e(base_url('admin/event.php')) ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($events)): ?>
        <div style="text-align: center; padding: 38px 18px;">
            <p style="color: var(--slate-500); margin-bottom: 14px;">
                <?= ($searchQ !== '' || $filterTgl !== '') ? 'Tidak ada kegiatan yang sesuai filter.' : 'Belum ada data kegiatan tersimpan.' ?>
            </p>
            <a href="<?= e(base_url($searchQ !== '' || $filterTgl !== '' ? 'admin/event.php' : 'admin/tambah_event.php')) ?>" class="btn btn-primary btn-sm">
                <?= ($searchQ !== '' || $filterTgl !== '') ? 'Tampilkan Semua Event' : 'Buat Event Pertama' ?>
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Poster</th>
                        <th>Nama Kegiatan &amp; Penanggung Jawab</th>
                        <th>Tanggal &amp; Waktu</th>
                        <th>Lokasi</th>
                        <th>Peserta</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $idx => $ev): ?>
                        <?php
                        $thumb = base_url('assets/img/poster-default.svg');
                        if (!empty($ev['poster']) && is_file(APP_ROOT . '/uploads/poster/' . $ev['poster'])) {
                            $thumb = base_url('uploads/poster/' . rawurlencode($ev['poster']));
                        }
                        ?>
                        <tr>
                            <td><?= $offset + $idx + 1 ?></td>
                            <td>
                                <img src="<?= e($thumb) ?>" alt="Poster" style="width: 78px; height: 46px; object-fit: cover; border-radius: 7px; border: 1px solid var(--border-card);">
                            </td>
                            <td>
                                <strong style="color: var(--navy-900); font-size: 14px;"><?= e($ev['nama_event']) ?></strong>
                                <div style="font-size: 12px; color: var(--slate-500); max-width: 320px;">
                                    PJ Sertifikat: <?= e($ev['penanggung_jawab'] ?: 'Muh Faqihuddin Assholih, S.Kom') ?>
                                </div>
                            </td>
                            <td>
                                <strong><?= e(format_tanggal_indo($ev['tanggal'])) ?></strong>
                                <div style="font-size: 12px; color: var(--slate-500);"><?= e($ev['waktu']) ?></div>
                            </td>
                            <td><?= e($ev['lokasi']) ?></td>
                            <td>
                                <span class="badge badge-blue"><?= (int) $ev['total_peserta'] ?> Terdaftar</span>
                                <div style="font-size: 11.5px; color: #059669; margin-top: 3px; font-weight: 600;"><?= (int) $ev['total_hadir'] ?> Hadir</div>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('admin/edit_event.php?id=' . (int) $ev['id'])) ?>" class="btn btn-outline btn-sm">Ubah</a>
                                    <a href="<?= e(base_url('admin/hapus_event.php?id=' . (int) $ev['id'])) ?>" class="btn btn-danger btn-sm">Hapus</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= render_pagination($page, $totalPages, $totalRows, $perPage, 'admin/event.php', [
            'q'        => $searchQ,
            'waktu'    => $filterTgl,
            'sort'     => $sortBy !== 'terbaru' ? $sortBy : '',
            'per_page' => $perPage !== 10 ? $perPage : '',
        ]) ?>
    <?php endif; ?>
</div>

<?php render_admin_footer(); ?>
