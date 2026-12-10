<?php
require_once __DIR__ . '/auth.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT e.*, COUNT(p.id) AS total_peserta
    FROM events e
    LEFT JOIN participants p ON p.event_id = e.id
    WHERE e.id = ?
    GROUP BY e.id
");
$stmt->execute([$id]);
$event = $stmt->fetch();

if (!$event) {
    set_flash('danger', 'Kegiatan tidak ditemukan.');
    redirect('admin/event.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('danger', 'Token keamanan tidak valid.');
        redirect('admin/event.php');
    }

    if (!empty($event['poster'])) {
        $posterFile = APP_ROOT . '/uploads/poster/' . $event['poster'];
        if (is_file($posterFile)) {
            @unlink($posterFile);
        }
    }

    // Hapus file PDF sertifikat terkait peserta event ini jika ada
    $stmtCerts = $pdo->prepare("
        SELECT c.file_pdf
        FROM certificates c
        JOIN participants p ON p.id = c.participant_id
        WHERE p.event_id = ?
    ");
    $stmtCerts->execute([$id]);
    foreach ($stmtCerts->fetchAll() as $certRow) {
        if (!empty($certRow['file_pdf']) && is_file(APP_ROOT . '/certificates/' . $certRow['file_pdf'])) {
            @unlink(APP_ROOT . '/certificates/' . $certRow['file_pdf']);
        }
    }

    $del = $pdo->prepare("DELETE FROM events WHERE id = ?");
    $del->execute([$id]);

    set_flash('success', 'Kegiatan "' . $event['nama_event'] . '" beserta data terkait telah dihapus.');
    redirect('admin/event.php');
}

render_admin_header('Konfirmasi Hapus Event', 'event');
?>

<div class="surface-card" style="max-width: 580px; margin: 0 auto;">
    <h2 class="card-title" style="color: #B91C1C; margin-bottom: 10px;">Hapus Kegiatan Ini?</h2>
    <p style="font-size: 14px; color: var(--slate-600); margin-bottom: 16px;">
        Anda akan menghapus kegiatan <strong><?= e($event['nama_event']) ?></strong> (<?= e(format_tanggal_indo($event['tanggal'])) ?>).
    </p>

    <?php if ((int) $event['total_peserta'] > 0): ?>
        <div class="alert alert-warning">
            <span>Perhatian: Terdapat <strong><?= (int) $event['total_peserta'] ?> peserta</strong> terdaftar pada kegiatan ini yang juga akan ikut terhapus.</span>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= e(base_url('admin/hapus_event.php')) ?>" style="display: flex; justify-content: flex-end; gap: 10px;">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
        <a href="<?= e(base_url('admin/event.php')) ?>" class="btn btn-outline">Batal</a>
        <button type="submit" class="btn btn-danger">Ya, Hapus Permanen</button>
    </form>
</div>

<?php render_admin_footer(); ?>
