<?php
/**
 * peserta/unduh_sertifikat.php
 * Validasi ketat identitas session peserta & status_hadir sebelum memanggil engine Dompdf.
 * Kebal terhadap manipulasi parameter URL (Keamanan Bagian O).
 */

require_once dirname(__DIR__) . '/koneksi.php';
require_once dirname(__DIR__) . '/export/generate_pdf.php';

if (empty($_SESSION['participant_id'])) {
    set_flash('warning', 'Silakan login terlebih dahulu untuk mengunduh sertifikat.');
    redirect('login.php');
}

// Tolak tegas jika terdapat upaya manipulasi parameter ID pada URL
if (isset($_GET['id']) || isset($_GET['participant_id']) || isset($_GET['status_hadir'])) {
    http_response_code(403);
    set_flash('danger', 'Peringatan Keamanan: Manipulasi parameter URL tidak diizinkan.');
    redirect('peserta/status.php');
}

$participantId = (int) $_SESSION['participant_id'];

try {
    $result = issue_and_render_certificate_pdf($pdo, $participantId);
    $inline = isset($_GET['preview']) && $_GET['preview'] === '1';

    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $result['file_name'] . '"');
    header('Content-Length: ' . strlen($result['pdf_binary']));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $result['pdf_binary'];
    exit;
} catch (Throwable $e) {
    http_response_code(403);
    set_flash('danger', 'Unduh Sertifikat Ditolak: ' . $e->getMessage());
    redirect('peserta/status.php');
}
