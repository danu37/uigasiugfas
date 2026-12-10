<?php
/**
 * export/generate_pdf.php
 * Pembuatan & Pengunduhan Sertifikat Digital PDF Otomatis Menggunakan Dompdf
 * Memenuhi Aturan Penerbitan Sertifikat LKPD Bagian G.9, G.10, G.11, & Keamanan Bagian O
 */

require_once dirname(__DIR__) . '/koneksi.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Fungsi inti penerbitan sertifikat & pembuatan file PDF.
 * Dapat dipanggil baik oleh endpoint HTTP maupun pengujian internal.
 */
function issue_and_render_certificate_pdf(PDO $pdo, int $participantId): array
{
    // 1. Periksa identitas peserta, kegiatan, dan status kehadiran langsung dari database
    $stmt = $pdo->prepare("
        SELECT p.*,
               e.nama_event, e.tanggal AS tanggal_event, e.lokasi,
               e.penanggung_jawab, e.jabatan_pj,
               c.id AS cert_id, c.nomor_sertifikat, c.tanggal_terbit, c.file_pdf
        FROM participants p
        JOIN events e ON e.id = p.event_id
        LEFT JOIN certificates c ON c.participant_id = p.id
        WHERE p.id = ?
        LIMIT 1
    ");
    $stmt->execute([$participantId]);
    $data = $stmt->fetch();

    if (!$data) {
        throw new RuntimeException('Data peserta tidak ditemukan atau tidak valid.');
    }

    // 2. Aturan ketat G.10: Peserta yang belum hadir dilarang menerbitkan/mengunduh sertifikat!
    if ((int) $data['status_hadir'] !== 1) {
        throw new RuntimeException('Sertifikat tidak dapat diterbitkan karena status kehadiran peserta masih BELUM HADIR.');
    }

    // 3. Pastikan nomor sertifikat unik tersedia di tabel certificates
    $certDir = APP_ROOT . '/certificates';
    if (!is_dir($certDir)) {
        mkdir($certDir, 0755, true);
    }

    if (empty($data['cert_id']) || empty($data['nomor_sertifikat'])) {
        $year = date('Y', strtotime($data['tanggal_event'] ?: 'now'));
        $nomorSertifikat = generate_nomor_sertifikat($pdo, $year);
        $tanggalTerbit   = date('Y-m-d');
        $safeFileName    = preg_replace('/[^A-Za-z0-9_\-]/', '_', $nomorSertifikat) . '_' . $data['kode_peserta'] . '.pdf';

        $stmtIns = $pdo->prepare("
            INSERT INTO certificates (participant_id, nomor_sertifikat, tanggal_terbit, file_pdf)
            VALUES (?, ?, ?, ?)
        ");
        $stmtIns->execute([$participantId, $nomorSertifikat, $tanggalTerbit, $safeFileName]);

        $data['nomor_sertifikat'] = $nomorSertifikat;
        $data['tanggal_terbit']   = $tanggalTerbit;
        $data['file_pdf']         = $safeFileName;
    } else {
        $safeFileName = basename($data['file_pdf']);
        if ($safeFileName === '' || substr($safeFileName, -4) !== '.pdf') {
            $safeFileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $data['nomor_sertifikat']) . '.pdf';
            $pdo->prepare("UPDATE certificates SET file_pdf = ? WHERE id = ?")->execute([$safeFileName, $data['cert_id']]);
            $data['file_pdf'] = $safeFileName;
        }
    }

    // Muat pengaturan kustom template jika ada di uploads/template/config.json
    $templateCfg = [
        'instansi'        => APP_BRAND,
        'sub_instansi'    => 'Sistem Manajemen Kegiatan & Sertifikasi Digital',
        'judul_sertifikat'=> 'SERTIFIKAT PENGHARGAAN',
    ];
    $cfgPath = APP_ROOT . '/uploads/template/config.json';
    if (is_file($cfgPath)) {
        $decoded = json_decode((string) file_get_contents($cfgPath), true);
        if (is_array($decoded)) {
            $templateCfg = array_merge($templateCfg, array_filter($decoded));
        }
    }

    $namaPeserta      = e($data['nama']);
    $kodePeserta      = e($data['kode_peserta']);
    $kelasPeserta     = e($data['kelas']);
    $namaKegiatan     = e($data['nama_event']);
    $tanggalKegiatan  = e(format_tanggal_indo($data['tanggal_event']));
    $lokasiKegiatan   = e($data['lokasi']);
    $nomorSertifikatH = e($data['nomor_sertifikat']);
    $tanggalTerbitH   = e(format_tanggal_indo($data['tanggal_terbit']));
    $namaPJ           = e($data['penanggung_jawab'] ?: 'Muh Faqihuddin Assholih, S.Kom');
    $jabatanPJ        = e($data['jabatan_pj'] ?: 'Ketua Penyelenggara');
    $instansiH        = e($templateCfg['instansi']);
    $subInstansiH     = e($templateCfg['sub_instansi']);
    $judulSertifikatH = e($templateCfg['judul_sertifikat']);

    // Inline SVG Tanda Tangan Vektor dengan koordinat 1:1 (tanpa penskalaan viewBox agar 100% presisi di Dompdf)
    $sigSvgDataUri = 'data:image/svg+xml;base64,' . base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="110" height="30" viewBox="0 0 110 30">' .
        '<path d="M10 22 C16 6, 24 4, 27 17 C29 24, 36 10, 42 12 C47 13, 44 23, 52 20 C60 17, 68 6, 74 10 C79 13, 71 22, 82 19 C90 17, 97 13, 103 15" fill="none" stroke="#164A8A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>' .
        '<path d="M18 26 C40 23, 70 22, 96 24" fill="none" stroke="#2F7DF6" stroke-width="1.2" stroke-linecap="round"/>' .
        '</svg>'
    );

    // 4. Template HTML Sertifikat A4 Landscape Elegan Bertema Biru Cobalt & Azure (1 Halaman Presisi)
    $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: A4 landscape;
        margin: 10mm 12mm;
    }
    body {
        margin: 0;
        padding: 0;
        font-family: Helvetica, Arial, sans-serif;
        background-color: #FFFFFF;
        color: #0F2342;
    }
    .outer-frame {
        border: 4.5pt solid #16599F;
        padding: 3.5mm;
        background-color: #FFFFFF;
        page-break-inside: avoid;
    }
    .inner-frame {
        border: 1.5pt solid #7FA9EA;
        padding: 6mm 13mm 5.5mm 13mm;
        text-align: center;
        background-color: #FAFDFE;
        page-break-inside: avoid;
    }
    .corner-accent-top {
        height: 3.5pt;
        width: 86mm;
        background-color: #2F7DF6;
        margin: 0 auto 4mm auto;
    }
    .logo-table {
        margin: 0 auto 2.5mm auto;
        border-collapse: collapse;
    }
    .logo-badge {
        width: 32pt;
        height: 32pt;
        background-color: #16599F;
        border: 2pt solid #8AB8F8;
        border-radius: 8pt;
        color: #FFFFFF;
        font-size: 18pt;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
        line-height: 32pt;
    }
    .org-brand {
        font-size: 12.5pt;
        font-weight: bold;
        letter-spacing: 3pt;
        color: #16599F;
        text-transform: uppercase;
        margin-top: 1mm;
    }
    .org-sub {
        font-size: 8.5pt;
        color: #64748B;
        letter-spacing: 0.7pt;
        margin-top: 0.8mm;
    }
    .cert-title {
        font-size: 25pt;
        font-weight: bold;
        color: #0F2342;
        letter-spacing: 2.2pt;
        margin: 3mm 0 1.8mm 0;
        text-transform: uppercase;
    }
    .cert-number {
        display: inline-block;
        background-color: #EBF3FF;
        border: 1pt solid #BFD7FA;
        color: #16599F;
        font-size: 9pt;
        font-weight: bold;
        padding: 2.5pt 13pt;
        border-radius: 10pt;
        letter-spacing: 0.8pt;
        margin-bottom: 3.8mm;
    }
    .given-to {
        font-size: 10pt;
        color: #5B6E88;
        margin-bottom: 1.5mm;
    }
    .participant-name {
        font-family: "Times New Roman", Georgia, serif;
        font-size: 28pt;
        font-weight: bold;
        font-style: italic;
        color: #16599F;
        margin: 0 auto 1.8mm auto;
        padding-bottom: 1.5mm;
        border-bottom: 1.5pt solid #CBDDF8;
        width: 74%;
    }
    .participant-meta {
        font-size: 9.2pt;
        color: #64748B;
        margin-bottom: 3.5mm;
    }
    .role-caption {
        font-size: 10pt;
        color: #334663;
        margin-bottom: 1mm;
    }
    .event-name {
        font-size: 16pt;
        font-weight: bold;
        color: #0F2342;
        margin: 1mm 0 1.5mm 0;
    }
    .event-details {
        font-size: 9.5pt;
        color: #5B6E88;
        margin-bottom: 4.5mm;
    }
    .footer-table {
        width: 100%;
        margin-top: 1.5mm;
        border-collapse: collapse;
    }
    .footer-table td {
        vertical-align: bottom;
    }
    .verify-box {
        text-align: left;
        background-color: #F2F7FF;
        border: 1pt solid #D5E4FA;
        padding: 6pt 10pt;
        border-radius: 6pt;
        width: 66mm;
    }
    .verify-title {
        font-size: 7.5pt;
        font-weight: bold;
        color: #16599F;
        letter-spacing: 0.8pt;
        text-transform: uppercase;
        margin-bottom: 2pt;
    }
    .verify-text {
        font-size: 7.8pt;
        color: #4A5B73;
        line-height: 1.42;
    }
    .seal-circle {
        width: 22mm;
        height: 17mm;
        margin: 0 auto;
        border: 2pt double #2F7DF6;
        border-radius: 11mm;
        background-color: #EFF5FF;
        text-align: center;
        padding-top: 4.5mm;
    }
    .seal-top {
        font-size: 6.2pt;
        font-weight: bold;
        color: #2F7DF6;
        letter-spacing: 0.8pt;
    }
    .seal-main {
        font-size: 8.2pt;
        font-weight: bold;
        color: #0F2342;
        margin-top: 1pt;
    }
    .sign-block {
        text-align: center;
        width: 74mm;
        margin-left: auto;
    }
    .sign-date {
        font-size: 8.5pt;
        color: #5B6E88;
        margin-bottom: 0.8mm;
    }
    .sign-role {
        font-size: 8.8pt;
        font-weight: bold;
        color: #334663;
        margin-bottom: 0.8mm;
    }
    .sign-img-table {
        margin: 3pt auto 3pt auto;
        border-collapse: collapse;
    }
    .sign-img-table td {
        padding: 0;
        text-align: center;
        vertical-align: middle;
        height: 30pt;
    }
    .sign-img {
        display: block;
        width: 110pt;
        height: 30pt;
    }
    .sign-name {
        font-size: 10pt;
        font-weight: bold;
        color: #0F2342;
        border-top: 1.2pt solid #16599F;
        padding-top: 2pt;
        margin-top: 1pt;
    }
</style>
</head>
<body>
    <div class="outer-frame">
        <div class="inner-frame">
            <div class="corner-accent-top"></div>

            <!-- Logo & Nama Penyelenggara (Pakai Tabel Agar Presisi & Tidak Menimpa Teks di Dompdf) -->
            <table class="logo-table">
                <tr>
                    <td class="logo-badge">M</td>
                </tr>
            </table>
            <div class="org-brand">{$instansiH}</div>
            <div class="org-sub">{$subInstansiH}</div>

            <!-- Judul & Nomor Sertifikat Unik -->
            <div class="cert-title">{$judulSertifikatH}</div>
            <div class="cert-number">Nomor: {$nomorSertifikatH}</div>

            <!-- Nama Peserta -->
            <div class="given-to">Diberikan dengan bangga kepada:</div>
            <div class="participant-name">{$namaPeserta}</div>
            <div class="participant-meta">Kode Peserta: <strong>{$kodePeserta}</strong> &nbsp;|&nbsp; Kelas / Instansi: <strong>{$kelasPeserta}</strong></div>

            <!-- Nama & Tanggal Kegiatan -->
            <div class="role-caption">Atas partisipasi dan kehadiran penuh sebagai <strong>PESERTA</strong> dalam kegiatan:</div>
            <div class="event-name">{$namaKegiatan}</div>
            <div class="event-details">Diselenggarakan pada tanggal <strong>{$tanggalKegiatan}</strong> bertempat di <strong>{$lokasiKegiatan}</strong></div>

            <!-- Footer: Validasi, Segel Resmi, & Tanda Tangan Penanggung Jawab -->
            <table class="footer-table">
                <tr>
                    <td style="width: 36%;">
                        <div class="verify-box">
                            <div class="verify-title">Terverifikasi Digital</div>
                            <div class="verify-text">
                                Status Kehadiran: <strong>HADIR</strong><br>
                                No. Sertifikat: {$nomorSertifikatH}<br>
                                Diterbitkan: {$tanggalTerbitH}
                            </div>
                        </div>
                    </td>
                    <td style="width: 24%; text-align: center;">
                        <div class="seal-circle">
                            <div class="seal-top">OFFICIAL</div>
                            <div class="seal-main">VERIFIED</div>
                            <div class="seal-top">E-CERT</div>
                        </div>
                    </td>
                    <td style="width: 40%;">
                        <div class="sign-block">
                            <div class="sign-date">Diterbitkan pada {$tanggalTerbitH}</div>
                            <div class="sign-role">{$jabatanPJ}</div>
                            <table class="sign-img-table">
                                <tr>
                                    <td><img src="{$sigSvgDataUri}" width="110" height="30" class="sign-img" alt="Tanda Tangan"></td>
                                </tr>
                            </table>
                            <div class="sign-name">{$namaPJ}</div>
                        </div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
HTML;

    // 5. Render HTML ke PDF dengan Dompdf
    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();

    $pdfBinary = $dompdf->output();
    $fullPdfPath = $certDir . '/' . $safeFileName;
    file_put_contents($fullPdfPath, $pdfBinary);

    return [
        'pdf_binary'       => $pdfBinary,
        'file_path'        => $fullPdfPath,
        'file_name'        => $safeFileName,
        'nomor_sertifikat' => $data['nomor_sertifikat'],
        'participant'      => $data,
    ];
}

// ============================================================
// EKSEKUSI ENDPOINT HTTP LANGSUNG (JIKA DIAKSES LEWAT BROWSER)
// ============================================================
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $isAdmin       = !empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_id']);
    $isParticipant = !empty($_SESSION['participant_id']);

    if (!$isAdmin && !$isParticipant) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses sertifikat.');
        redirect('login.php');
    }

    $requestedId = isset($_GET['participant_id']) ? (int) $_GET['participant_id'] : 0;

    if ($isAdmin && $requestedId > 0) {
        $targetParticipantId = $requestedId;
    } elseif ($isParticipant) {
        $sessionParticipantId = (int) $_SESSION['participant_id'];
        // Keamanan Bagian O: Tolak manipulasi URL jika peserta mencoba mengakses participant_id orang lain!
        if ($requestedId > 0 && $requestedId !== $sessionParticipantId) {
            http_response_code(403);
            set_flash('danger', 'Akses Ditolak: Anda tidak diizinkan mengakses sertifikat peserta lain.');
            redirect('peserta/status.php');
        }
        $targetParticipantId = $sessionParticipantId;
    } else {
        set_flash('warning', 'Pilih peserta terlebih dahulu.');
        redirect('admin/sertifikat.php');
    }

    try {
        $result = issue_and_render_certificate_pdf($pdo, $targetParticipantId);
        $inlinePreview = isset($_GET['preview']) && $_GET['preview'] === '1';
        $disposition   = $inlinePreview ? 'inline' : 'attachment';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $result['file_name'] . '"');
        header('Content-Length: ' . strlen($result['pdf_binary']));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $result['pdf_binary'];
        exit;
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        if ($isAdmin && !$isParticipant) {
            redirect('admin/sertifikat.php');
        }
        redirect('peserta/status.php');
    }
}
