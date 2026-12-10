<?php
/**
 * api/chat.php
 * Endpoint Backend AI Chatbot menggunakan OpenRouter Free API
 * Menyuntikkan data kegiatan real-time dari database event_certificate agar jawaban akurat.
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/koneksi.php';
require_once dirname(__DIR__) . '/config_ai.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method tidak diizinkan.']);
    exit;
}

// Verifikasi CSRF Token dari header
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($csrfHeader) || !hash_equals($_SESSION['csrf_token'], $csrfHeader)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sesi halaman kedaluwarsa. Silakan muat ulang halaman.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);

$userMessage = trim((string) ($payload['message'] ?? ''));
$history     = is_array($payload['history'] ?? null) ? $payload['history'] : [];

if ($userMessage === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Pesan tidak boleh kosong.']);
    exit;
}

if (mb_strlen($userMessage) > 1000) {
    $userMessage = mb_substr($userMessage, 0, 1000);
}

// Ambil daftar event terbaru dari database agar AI mengetahui info kegiatan secara akurat
$eventsContext = "Daftar Kegiatan Aktif Saat Ini:\n";
try {
    $stmtEvents = $pdo->query("
        SELECT e.nama_event, e.deskripsi, e.tanggal, e.waktu, e.lokasi, e.info_pendaftaran,
               COUNT(p.id) AS total_pendaftar
        FROM events e
        LEFT JOIN participants p ON p.event_id = e.id
        GROUP BY e.id
        ORDER BY e.tanggal ASC
        LIMIT 12
    ");
    $rows = $stmtEvents->fetchAll();
    if (empty($rows)) {
        $eventsContext .= "- Belum ada kegiatan terjadwal saat ini.\n";
    } else {
        foreach ($rows as $i => $ev) {
            $eventsContext .= ($i + 1) . ". {$ev['nama_event']} | Tanggal: " . format_tanggal_indo($ev['tanggal'])
                . " | Waktu: {$ev['waktu']} | Lokasi: {$ev['lokasi']}"
                . " | Info: {$ev['info_pendaftaran']} | Pendaftar: {$ev['total_pendaftar']} orang.\n"
                . "   Deskripsi: " . trim($ev['deskripsi']) . "\n";
        }
    }
} catch (Throwable $_) {
    $eventsContext .= "- Data kegiatan belum dapat dibaca.\n";
}

// Cek apakah API Key OpenRouter sudah diisi
$apiKey = trim((string) OPENROUTER_API_KEY);
if ($apiKey === '' || stripos($apiKey, 'PASTE_') !== false) {
    echo json_encode([
        'ok'    => true,
        'reply' => "Halo! Chatbot AI **MANAJEMEN** sudah siap, namun API Key **OpenRouter Free** belum dimasukkan.\n\n"
                 . "**Cara mengaktifkan AI gratis (1 menit):**\n"
                 . "1. Daftar/login gratis di **https://openrouter.ai/keys** lalu buat API Key.\n"
                 . "2. Buka file **`config_ai.php`** di folder project.\n"
                 . "3. Tempelkan key Anda (`sk-or-v1-...`) pada baris `OPENROUTER_API_KEY`.\n\n"
                 . "Sementara itu, berikut info kegiatan yang sedang dibuka:\n" . $eventsContext,
        'model' => 'setup-notice',
    ]);
    exit;
}

// Susun System Prompt dengan pengetahuan lengkap aplikasi & data event real-time
$systemPrompt = <<<PROMPT
Kamu adalah Asisten AI resmi untuk aplikasi web "MANAJEMEN" (Aplikasi Manajemen Event dan Sertifikat Digital Berbasis Web & RFID).
Jawablah selalu dalam Bahasa Indonesia yang ramah, ringkas, jelas, dan langsung membantu pengguna.

Informasi Alur Sistem Aplikasi MANAJEMEN:
1. Registrasi Peserta: Peserta klik menu "Registrasi" atau tombol "Daftar Sekarang" pada kartu kegiatan, mengisi Nama Lengkap, NIS/Nomor Identitas, Kelas/Instansi, Email, dan Nomor WhatsApp. Sistem otomatis membuat Kode Peserta unik (contoh: EVT001A). Satu NIS hanya boleh mendaftar 1 kali pada kegiatan yang sama.
2. Kartu RFID: Panitia dapat menghubungkan UID Kartu RFID ke data peserta. Kartu RFID digunakan untuk login cepat (tab RFID) dan verifikasi kehadiran di lokasi acara.
3. Login Peserta: Klik tombol "Masuk" di pojok kanan atas, lalu pilih tab "Kode Peserta" atau tab "RFID".
4. Verifikasi Kehadiran: Saat hadir di lokasi, peserta menunjukkan Kode Peserta atau menempelkan Kartu RFID ke reader panitia. Panitia mengonfirmasi kehadiran sehingga status berubah dari "Belum Hadir" menjadi "Hadir". Pencatatan kehadiran ganda otomatis ditolak sistem.
5. Unduh Sertifikat Digital PDF: Hanya peserta dengan status "Hadir" yang dapat mengunduh sertifikat PDF bernomor unik (contoh: CERT/001/2026) di halaman Portal Peserta (Status Saya). Peserta yang "Belum Hadir" belum dapat mengunduh sertifikat.

{$eventsContext}

Aturan Jawaban:
- Fokus hanya pada layanan aplikasi MANAJEMEN (informasi event, registrasi peserta, kode peserta, kartu RFID, verifikasi kehadiran, dan sertifikat digital PDF).
- Jika pengguna mengetik kata acak, typo, tidak jelas, atau bertanya hal di luar konteks aplikasi MANAJEMEN, jawablah dengan sopan dan ramah dalam 1-2 kalimat Bahasa Indonesia bahwa kamu adalah Asisten AI khusus layanan Event & E-Certificate MANAJEMEN, lalu arahkan pengguna untuk bertanya seputar jadwal event, pendaftaran, RFID, atau sertifikat PDF.
- Jangan pernah mengarang nama kegiatan, jadwal, atau lokasi di luar daftar di atas.
- Jangan pernah menyebutkan data sensitif seperti password admin atau UID RFID mentah milik peserta lain.
- Gunakan format yang rapi (poin singkat atau cetak tebal seperlunya) agar nyaman dibaca di jendela chat kecil.
PROMPT;

$messages = [
    ['role' => 'system', 'content' => $systemPrompt],
];

// Sertakan maksimal 6 pesan riwayat terakhir agar percakapan tetap nyambung & hemat token
$recentHistory = array_slice($history, -6);
foreach ($recentHistory as $item) {
    if (!is_array($item)) {
        continue;
    }
    $role    = ($item['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
    $content = trim((string) ($item['content'] ?? ''));
    if ($content !== '') {
        $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 800)];
    }
}
$messages[] = ['role' => 'user', 'content' => $userMessage];

// Deteksi CA Bundle bawaan XAMPP di Windows agar cURL HTTPS berjalan mulus
$caBundleCandidates = [
    'C:/xampp/apache/bin/curl-ca-bundle.crt',
    'C:/xampp/php/extras/ssl/cacert.pem',
];
$caBundlePath = null;
foreach ($caBundleCandidates as $candidate) {
    if (is_file($candidate)) {
        $caBundlePath = $candidate;
        break;
    }
}

$modelsToTry = array_values(array_unique(array_merge([OPENROUTER_MODEL], OPENROUTER_FALLBACK_MODELS)));

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$referer = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_url('index.php');

$lastError = 'Layanan AI sedang sibuk. Silakan coba beberapa saat lagi.';
$replyText = null;
$usedModel = null;

foreach ($modelsToTry as $modelId) {
    $requestBody = json_encode([
        'model'       => $modelId,
        'messages'    => $messages,
        'max_tokens'  => 900,
        'temperature' => 0.6,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
    $curlOpts = [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
            'HTTP-Referer: ' . $referer,
            'X-Title: ' . APP_BRAND . ' AI Chatbot',
        ],
        CURLOPT_POSTFIELDS     => $requestBody,
        CURLOPT_SSL_VERIFYPEER => true,
    ];
    if ($caBundlePath !== null) {
        $curlOpts[CURLOPT_CAINFO] = $caBundlePath;
    }
    curl_setopt_array($ch, $curlOpts);

    $response = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $curlErr   = curl_error($ch);
    $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErrNo !== 0) {
        $lastError = 'Gagal terhubung ke server OpenRouter (' . $curlErr . '). Pastikan koneksi internet aktif.';
        break;
    }

    $decoded = json_decode((string) $response, true);

    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['choices'][0]['message']['content'])) {
        $replyText = trim((string) $decoded['choices'][0]['message']['content']);
        $usedModel = $decoded['model'] ?? $modelId;
        break;
    }

    // Jika API Key salah (401/403), langsung hentikan percobaan fallback
    if ($httpCode === 401 || $httpCode === 403) {
        $lastError = 'Konfigurasi API Key AI belum valid. Silakan hubungi panitia atau periksa file config_ai.php.';
        break;
    }

    // Jangan tampilkan pesan error teknis berbahasa Inggris dari OpenRouter ke pengguna
    $lastError = 'Layanan AI sedang sibuk sementara. Silakan coba kirim ulang pertanyaan Anda beberapa saat lagi.';
}

if ($replyText !== null) {
    echo json_encode([
        'ok'    => true,
        'reply' => $replyText,
        'model' => $usedModel,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Fallback lokal yang ramah berbahasa Indonesia jika semua model gratis sedang penuh/rate-limit
$qLower = mb_strtolower($userMessage);
if (preg_match('/(event|kegiatan|seminar|workshop|jadwal|lokasi|acara)/i', $qLower)) {
    $fallbackReply = "Berikut daftar kegiatan aktif di **MANAJEMEN**:\n\n" . $eventsContext;
} elseif (preg_match('/(daftar|registrasi|kode)/i', $qLower)) {
    $fallbackReply = "Untuk mendaftar kegiatan, klik tombol **Daftar Sekarang** pada event pilihan Anda atau buka menu **Registrasi**, lalu isi biodata lengkap. Sistem akan langsung membuatkan **Kode Peserta** unik secara otomatis.";
} elseif (preg_match('/(sertifikat|pdf|unduh|download)/i', $qLower)) {
    $fallbackReply = "Untuk mengunduh **Sertifikat Digital PDF**, masuk lewat tombol **Masuk** menggunakan Kode Peserta atau Kartu RFID Anda. Pastikan status kehadiran Anda sudah diverifikasi **Hadir** oleh panitia agar tombol **Unduh Sertifikat** aktif.";
} elseif (preg_match('/(rfid|kartu|tap|scan)/i', $qLower)) {
    $fallbackReply = "**Kartu RFID** digunakan untuk login cepat di tab **RFID** serta verifikasi kehadiran di lokasi kegiatan. Hubungi panitia untuk menautkan UID kartu RFID ke pendaftaran Anda.";
} else {
    $fallbackReply = "Halo! Maaf, saya kurang memahami pesan tersebut atau topiknya berada di luar layanan **MANAJEMEN**. Saya siap membantu Anda seputar **daftar event aktif**, **cara registrasi & kode peserta**, **kartu RFID**, serta **unduh sertifikat PDF**.";
}

echo json_encode([
    'ok'    => true,
    'reply' => $fallbackReply,
    'model' => 'local-fallback',
], JSON_UNESCAPED_UNICODE);
