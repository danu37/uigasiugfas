<?php
/**
 * koneksi.php
 * Koneksi Database MySQL (PDO & MySQLi), Session, Security Helpers, & Auto-Bootstrap Schema
 * Aplikasi Manajemen Event dan E-Certificate (MANAJEMEN)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

define('APP_BRAND', 'MANAJEMEN');
define('APP_SUBTITLE', 'Sistem Manajemen Event & E-Certificate RFID');
define('APP_ROOT', __DIR__);

// Deteksi Base URL secara dinamis agar folder project bebas diganti namanya (misal event_certificate atau NAMA_KELAS_EVENTCERTIFICATE)
function base_url(string $path = ''): string
{
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
    $appRoot = str_replace('\\', '/', APP_ROOT);

    $relativeRoot = '';
    if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $relativeRoot = substr($appRoot, strlen($docRoot));
    }

    $relativeRoot = '/' . trim($relativeRoot, '/');
    if ($relativeRoot === '/') {
        $relativeRoot = '';
    }

    $cleanPath = ltrim($path, '/');
    return $relativeRoot . ($cleanPath !== '' ? '/' . $cleanPath : '/');
}

// Konfigurasi Database sesuai LKPD Bagian H
$db_host = '127.0.0.1';
$db_port = 3306;
$db_name = 'event_certificate';
$db_user = 'root';
$db_pass = '';

$pdo  = null;
$conn = null;

try {
    // Koneksi awal ke server MySQL
    $dsnServer = "mysql:host={$db_host};port={$db_port};charset=utf8mb4";
    $pdoOptions = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdoInit = new PDO($dsnServer, $db_user, $db_pass, $pdoOptions);

    // Cek apakah database event_certificate sudah ada; jika belum, inisialisasi otomatis dari database.sql
    $stmtCheck = $pdoInit->query("SHOW DATABASES LIKE " . $pdoInit->quote($db_name));
    $dbExists  = (bool) $stmtCheck->fetchColumn();

    if (!$dbExists) {
        $sqlFile = APP_ROOT . '/database.sql';
        if (is_file($sqlFile)) {
            $sqlContent = file_get_contents($sqlFile);
            $pdoInit->exec($sqlContent);
        } else {
            $pdoInit->exec("CREATE DATABASE IF NOT EXISTS `{$db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
    }

    $pdo = new PDO("mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass, $pdoOptions);

    // Pastikan tabel utama sudah terpasang walaupun database dibuat kosong sebelumnya
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'admins'")->fetchColumn();
    if (!$tableCheck && is_file(APP_ROOT . '/database.sql')) {
        $pdo->exec(file_get_contents(APP_ROOT . '/database.sql'));
    }

    // Sediakan juga variabel $conn (mysqli) untuk kompatibilitas standar modul praktikum PHP
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @mysqli_connect($db_host, $db_user, $db_pass, $db_name, $db_port);
    if ($conn) {
        mysqli_set_charset($conn, 'utf8mb4');
    }
} catch (Throwable $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Koneksi database gagal: " . $e->getMessage() . PHP_EOL);
        return;
    }
    http_response_code(503);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Koneksi Database — <?= htmlspecialchars(APP_BRAND) ?></title>
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif; }
            body { min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #F4F8FE; color: #0F2544; padding: 24px; }
            .card { max-width: 560px; width: 100%; background: #FFFFFF; border: 4px solid #16599F; border-radius: 24px; padding: 36px; box-shadow: 0 20px 50px rgba(22, 89, 159, 0.12); }
            .brand { font-weight: 800; font-size: 14px; letter-spacing: 0.12em; color: #16599F; margin-bottom: 18px; }
            h1 { font-size: 24px; margin-bottom: 10px; color: #0F2544; }
            p { font-size: 14.5px; line-height: 1.65; color: #5B6E88; margin-bottom: 16px; }
            .steps { background: #F3F7FF; border: 1px solid #D5E4FA; border-radius: 14px; padding: 16px 18px; margin-bottom: 20px; font-size: 13.5px; color: #1D3B66; }
            .steps li { margin-left: 18px; margin-bottom: 6px; }
            .err { font-family: Consolas, monospace; font-size: 12px; color: #B42318; background: #FEF3F2; border: 1px solid #FECDCA; padding: 10px 12px; border-radius: 10px; margin-bottom: 20px; word-break: break-word; }
            .btn { display: inline-block; background: #2F7DF6; color: #FFF; text-decoration: none; font-weight: 700; font-size: 13.5px; padding: 12px 24px; border-radius: 8px; box-shadow: 0 8px 18px rgba(47, 125, 246, 0.3); }
        </style>
    </head>
    <body>
        <div class="card">
            <div class="brand"><?= htmlspecialchars(APP_BRAND) ?></div>
            <h1>Layanan Database MySQL Belum Aktif</h1>
            <p>Aplikasi belum dapat terhubung ke server MySQL pada XAMPP. Setelah MySQL dinyalakan, database <strong>event_certificate</strong> akan disiapkan secara otomatis.</p>
            <ul class="steps">
                <li>Buka aplikasi <strong>XAMPP Control Panel</strong>.</li>
                <li>Klik tombol <strong>Start</strong> pada modul <strong>Apache</strong> dan <strong>MySQL</strong>.</li>
                <li>Klik tombol muat ulang di bawah ini.</li>
            </ul>
            <div class="err">Detail teknis: <?= htmlspecialchars($e->getMessage()) ?></div>
            <a href="" class="btn">MUAT ULANG HALAMAN</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ============================================================
// FUNGSI HELPER KEAMANAN, FORMAT, KODE UNIK, & MASKING RFID
// ============================================================

function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function redirect(string $path): never
{
    header('Location: ' . base_url($path));
    exit;
}

/**
 * Normalisasi UID RFID: huruf kapital, hapus spasi/karakter kontrol dari USB reader.
 * Mengembalikan NULL jika kosong agar constraint UNIQUE MySQL mengizinkan peserta tanpa kartu.
 */
function normalize_rfid(?string $uid): ?string
{
    if ($uid === null) {
        return null;
    }
    $cleaned = strtoupper(preg_replace('/[^A-Za-z0-9\-_]/', '', trim($uid)));
    return $cleaned !== '' ? $cleaned : null;
}

/**
 * Masking UID RFID sesuai Catatan Keamanan Bagian O:
 * "Jangan menampilkan UID RFID secara terbuka."
 * Contoh: A1B2C3D4 -> A1••••D4
 */
function mask_rfid(?string $uid): string
{
    if ($uid === null || trim($uid) === '') {
        return 'Belum Terdaftar';
    }
    $uid = trim($uid);
    $len = strlen($uid);
    if ($len <= 4) {
        return str_repeat('•', max(1, $len - 1)) . substr($uid, -1);
    }
    return substr($uid, 0, 2) . str_repeat('•', max(4, $len - 4)) . substr($uid, -2);
}

/**
 * Format tanggal Bahasa Indonesia (contoh: 15 Desember 2026)
 */
function format_tanggal_indo(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) {
        return $dateStr;
    }
    $d = (int) date('j', $ts);
    $m = (int) date('n', $ts);
    $y = date('Y', $ts);
    return $d . ' ' . ($bulan[$m] ?? '') . ' ' . $y;
}

/**
 * Generate Kode Peserta Unik Otomatis sesuai format contoh LKPD: EVT001A, EVT002B, dst.
 */
function generate_kode_peserta(PDO $pdo): string
{
    $maxId = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM participants")->fetchColumn();
    $nextNum = $maxId + 1;

    for ($attempt = 0; $attempt < 50; $attempt++) {
        $seq = str_pad((string) ($nextNum + $attempt), 3, '0', STR_PAD_LEFT);
        $letter = chr(65 + (($nextNum + $attempt - 1) % 26)); // A-Z, atau random jika percobaan ulang
        if ($attempt > 0) {
            $letter = chr(random_int(65, 90));
        }
        $candidate = 'EVT' . $seq . $letter;

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM participants WHERE kode_peserta = ?");
        $stmt->execute([$candidate]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
    }

    return 'EVT' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * Generate Nomor Sertifikat Unik sesuai contoh LKPD: CERT/001/2026
 */
function generate_nomor_sertifikat(PDO $pdo, ?string $year = null): string
{
    $year = $year ?: date('Y');
    $maxId = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM certificates")->fetchColumn();
    $nextNum = $maxId + 1;

    for ($attempt = 0; $attempt < 100; $attempt++) {
        $seq = str_pad((string) ($nextNum + $attempt), 3, '0', STR_PAD_LEFT);
        $candidate = "CERT/{$seq}/{$year}";

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM certificates WHERE nomor_sertifikat = ?");
        $stmt->execute([$candidate]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
    }

    return 'CERT/' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)) . '/' . $year;
}

/**
 * Helper Pagination Reusable — mempertahankan seluruh parameter pencarian, filter, & sort aktif.
 */
function render_pagination(int $currentPage, int $totalPages, int $totalRows, int $perPage, string $basePath, array $extraQuery = []): string
{
    if ($totalRows <= 0) {
        return '';
    }

    $startRow = (($currentPage - 1) * $perPage) + 1;
    $endRow   = min($totalRows, $currentPage * $perPage);

    $buildUrl = static function (int $pageNum) use ($basePath, $extraQuery): string {
        $params = array_filter($extraQuery, static fn($v) => $v !== '' && $v !== null);
        $params['page'] = $pageNum;
        return base_url($basePath) . '?' . http_build_query($params);
    };

    $html = '<div class="pagination-bar">';
    $html .= '<div class="pagination-info">Menampilkan <strong>' . $startRow . '&ndash;' . $endRow . '</strong> dari <strong>' . $totalRows . '</strong> data</div>';

    if ($totalPages > 1) {
        $html .= '<nav class="pagination-controls" aria-label="Navigasi Halaman">';

        // Tombol Sebelumnya
        if ($currentPage > 1) {
            $html .= '<a class="page-btn" href="' . e($buildUrl($currentPage - 1)) . '">&larr; Sebelumnya</a>';
        } else {
            $html .= '<span class="page-btn disabled">&larr; Sebelumnya</span>';
        }

        // Nomor halaman dengan smart ellipsis
        $windowStart = max(1, $currentPage - 2);
        $windowEnd   = min($totalPages, $currentPage + 2);

        if ($windowStart > 1) {
            $html .= '<a class="page-btn" href="' . e($buildUrl(1)) . '">1</a>';
            if ($windowStart > 2) {
                $html .= '<span class="page-ellipsis">&hellip;</span>';
            }
        }

        for ($p = $windowStart; $p <= $windowEnd; $p++) {
            if ($p === $currentPage) {
                $html .= '<span class="page-btn active" aria-current="page">' . $p . '</span>';
            } else {
                $html .= '<a class="page-btn" href="' . e($buildUrl($p)) . '">' . $p . '</a>';
            }
        }

        if ($windowEnd < $totalPages) {
            if ($windowEnd < $totalPages - 1) {
                $html .= '<span class="page-ellipsis">&hellip;</span>';
            }
            $html .= '<a class="page-btn" href="' . e($buildUrl($totalPages)) . '">' . $totalPages . '</a>';
        }

        // Tombol Berikutnya
        if ($currentPage < $totalPages) {
            $html .= '<a class="page-btn" href="' . e($buildUrl($currentPage + 1)) . '">Berikutnya &rarr;</a>';
        } else {
            $html .= '<span class="page-btn disabled">Berikutnya &rarr;</span>';
        }

        $html .= '</nav>';
    }

    $html .= '</div>';
    return $html;
}

