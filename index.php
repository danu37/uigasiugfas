<?php
require_once __DIR__ . '/koneksi.php';

// Statistik ringkas global untuk hero banner
$totalEventCount       = (int) $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$totalParticipantCount = (int) $pdo->query("SELECT COUNT(*) FROM participants")->fetchColumn();
$totalCertCount        = (int) $pdo->query("SELECT COUNT(*) FROM certificates")->fetchColumn();

// Parameter pencarian, filter jadwal, pengurutan, & pagination halaman publik
$searchQ   = trim((string) ($_GET['q'] ?? ''));
$filterTgl = (string) ($_GET['waktu'] ?? '');
$sortBy    = (string) ($_GET['sort'] ?? 'terdekat');
$perPage   = 6;
$page      = max(1, (int) ($_GET['page'] ?? 1));

$where  = [];
$params = [];

if ($searchQ !== '') {
    $where[]  = '(e.nama_event LIKE ? OR e.lokasi LIKE ? OR e.deskripsi LIKE ?)';
    $like     = '%' . $searchQ . '%';
    array_push($params, $like, $like, $like);
}
if ($filterTgl === 'akan_datang') {
    $where[] = 'e.tanggal >= CURDATE()';
} elseif ($filterTgl === 'selesai') {
    $where[] = 'e.tanggal < CURDATE()';
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$orderSql = match ($sortBy) {
    'terbaru'    => 'ORDER BY e.tanggal DESC, e.id DESC',
    'terpopuler' => 'ORDER BY total_pendaftar DESC, e.tanggal ASC',
    default      => 'ORDER BY e.tanggal ASC, e.id DESC',
};

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM events e {$whereSql}");
$stmtCount->execute($params);
$totalFiltered = (int) $stmtCount->fetchColumn();
$totalPages    = max(1, (int) ceil($totalFiltered / $perPage));
$page          = min($page, $totalPages);
$offset        = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT e.*,
           COUNT(p.id) AS total_pendaftar,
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

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(APP_BRAND) ?> — Informasi Event &amp; E-Certificate Digital</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="canvas-blobs">

    <!-- Navbar Publik -->
    <header class="public-navbar">
        <div class="container navbar-inner">
            <a href="<?= e(base_url('index.php')) ?>" class="brand-logo">
                <img src="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>" alt="Logo <?= e(APP_BRAND) ?>">
                <span><?= e(APP_BRAND) ?></span>
            </a>
            <nav class="nav-links">
                <a href="<?= e(base_url('index.php')) ?>" class="nav-link active">Event</a>
                <a href="<?= e(base_url('daftar.php')) ?>" class="nav-link">Registrasi</a>
                <?php if (!empty($_SESSION['admin_logged_in'])): ?>
                    <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="btn btn-primary btn-sm">Dashboard</a>
                <?php elseif (!empty($_SESSION['participant_id'])): ?>
                    <a href="<?= e(base_url('peserta/status.php')) ?>" class="btn btn-primary btn-sm">Status Saya</a>
                <?php else: ?>
                    <a href="<?= e(base_url('login.php')) ?>" class="btn btn-primary btn-sm">Masuk</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if ($flash): ?>
            <div style="margin-top: 22px;">
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Hero Section dengan Bingkai Biru Khas Desain Referensi -->
        <section class="hero-section">
            <div class="hero-framed">
                <div>
                    <div class="hero-badge">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
                            <path d="M2 12h4m12 0h4M12 2v4m0 12v4"/><circle cx="12" cy="12" r="5"/>
                        </svg>
                        SISTEM EVENT, VERIFIKASI RFID &amp; E-CERTIFICATE PDF
                    </div>
                    <h1 class="hero-title">
                        Kelola Kegiatan &amp; Terbitkan <span>Sertifikat Digital</span> Secara Otomatis
                    </h1>
                    <p class="hero-desc">
                        Daftar kegiatan sekolah dengan cepat, dapatkan Kode Peserta unik atau gunakan Kartu RFID untuk verifikasi kehadiran di lokasi, dan unduh sertifikat PDF resmi begitu kehadiran terkonfirmasi.
                    </p>
                    <div class="hero-actions">
                        <a href="#daftar-kegiatan" class="btn btn-primary btn-lg">Lihat &amp; Daftar Kegiatan</a>
                        <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline btn-lg">Cek Status / Unduh Sertifikat</a>
                    </div>

                    <div class="hero-steps-strip">
                        <div class="mini-step">
                            <div class="mini-step-num">1</div>
                            <div>
                                <strong>Registrasi Online</strong>
                                <span>Terima kode unik otomatis</span>
                            </div>
                        </div>
                        <div class="mini-step">
                            <div class="mini-step-num">2</div>
                            <div>
                                <strong>Verifikasi RFID / Kode</strong>
                                <span>Validasi hadir di lokasi</span>
                            </div>
                        </div>
                        <div class="mini-step">
                            <div class="mini-step-num">3</div>
                            <div>
                                <strong>Unduh E-Certificate</strong>
                                <span>Sertifikat PDF bernomor unik</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <img src="<?= e(base_url('assets/img/login-illustration.svg')) ?>" alt="Ilustrasi Sistem Manajemen Event & Sertifikat">
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 12px; text-align: center;">
                        <div style="background: #F3F8FF; border: 1px solid #D5E4FA; border-radius: 12px; padding: 10px;">
                            <strong style="display:block; font-size: 20px; color: var(--frame-cobalt);"><?= $totalEventCount ?></strong>
                            <span style="font-size: 11.5px; color: var(--slate-500);">Kegiatan Aktif</span>
                        </div>
                        <div style="background: #F3F8FF; border: 1px solid #D5E4FA; border-radius: 12px; padding: 10px;">
                            <strong style="display:block; font-size: 20px; color: var(--primary);"><?= $totalParticipantCount ?></strong>
                            <span style="font-size: 11.5px; color: var(--slate-500);">Peserta Terdaftar</span>
                        </div>
                        <div style="background: #F3F8FF; border: 1px solid #D5E4FA; border-radius: 12px; padding: 10px;">
                            <strong style="display:block; font-size: 20px; color: #059669;"><?= $totalCertCount ?></strong>
                            <span style="font-size: 11.5px; color: var(--slate-500);">Sertifikat Terbit</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Daftar Informasi Event (Sesuai LKPD G.1) -->
        <section id="daftar-kegiatan" class="section-block">
            <div class="section-header">
                <div>
                    <h2 class="section-title">Daftar Kegiatan</h2>
                    <p class="section-subtitle">Pilih kegiatan di bawah ini untuk melihat jadwal, lokasi, dan mendaftar sebagai peserta.</p>
                </div>
            </div>

            <!-- Filter, Pencarian & Pengurutan Kegiatan -->
            <form method="GET" action="<?= e(base_url('index.php')) ?>#daftar-kegiatan" class="filter-bar">
                <input type="text" name="q" class="form-control filter-search"
                       placeholder="Cari nama kegiatan, topik, atau lokasi..." value="<?= e($searchQ) ?>">

                <select name="waktu" class="form-control" onchange="this.form.submit()">
                    <option value="">Semua Jadwal</option>
                    <option value="akan_datang" <?= $filterTgl === 'akan_datang' ? 'selected' : '' ?>>Akan Datang</option>
                    <option value="selesai" <?= $filterTgl === 'selesai' ? 'selected' : '' ?>>Sudah Selesai</option>
                </select>

                <select name="sort" class="form-control" onchange="this.form.submit()">
                    <option value="terdekat" <?= $sortBy === 'terdekat' ? 'selected' : '' ?>>Urut: Jadwal Terdekat</option>
                    <option value="terbaru" <?= $sortBy === 'terbaru' ? 'selected' : '' ?>>Urut: Terbaru</option>
                    <option value="terpopuler" <?= $sortBy === 'terpopuler' ? 'selected' : '' ?>>Urut: Pendaftar Terbanyak</option>
                </select>

                <button type="submit" class="btn btn-primary btn-sm">Cari</button>
                <?php if ($searchQ !== '' || $filterTgl !== '' || $sortBy !== 'terdekat'): ?>
                    <a href="<?= e(base_url('index.php')) ?>#daftar-kegiatan" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <?php if (empty($events)): ?>
                <div class="surface-card" style="text-align: center; padding: 48px 24px;">
                    <h3 style="margin-bottom: 8px;">Kegiatan Tidak Ditemukan</h3>
                    <p style="color: var(--slate-500); font-size: 14px; margin-bottom: 14px;">
                        <?= ($searchQ !== '' || $filterTgl !== '')
                            ? 'Tidak ada kegiatan yang sesuai dengan kata kunci atau filter yang dipilih.'
                            : 'Panitia belum menambahkan kegiatan baru saat ini.' ?>
                    </p>
                    <?php if ($searchQ !== '' || $filterTgl !== ''): ?>
                        <a href="<?= e(base_url('index.php')) ?>#daftar-kegiatan" class="btn btn-outline btn-sm">Tampilkan Semua Kegiatan</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="events-grid">
                    <?php foreach ($events as $ev): ?>
                        <?php
                        $posterUrl = base_url('assets/img/poster-default.svg');
                        if (!empty($ev['poster']) && is_file(APP_ROOT . '/uploads/poster/' . $ev['poster'])) {
                            $posterUrl = base_url('uploads/poster/' . rawurlencode($ev['poster']));
                        }
                        ?>
                        <article class="event-card">
                            <div class="event-poster-wrap">
                                <img src="<?= e($posterUrl) ?>" alt="Poster <?= e($ev['nama_event']) ?>">
                                <span class="event-date-chip"><?= e(format_tanggal_indo($ev['tanggal'])) ?></span>
                            </div>

                            <div class="event-body">
                                <h3 class="event-title"><?= e($ev['nama_event']) ?></h3>
                                <p class="event-desc"><?= nl2br(e(trim($ev['deskripsi']))) ?></p>

                                <div class="event-meta-list">
                                    <div class="event-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                                        </svg>
                                        <span><strong>Tanggal:</strong> <?= e(format_tanggal_indo($ev['tanggal'])) ?></span>
                                    </div>
                                    <div class="event-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/>
                                        </svg>
                                        <span><strong>Waktu:</strong> <?= e($ev['waktu'] ?: '08:00 - 12:00 WIB') ?></span>
                                    </div>
                                    <div class="event-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/>
                                        </svg>
                                        <span><strong>Lokasi:</strong> <?= e($ev['lokasi']) ?></span>
                                    </div>
                                    <div class="event-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                                        </svg>
                                        <span><strong>Pendaftaran:</strong> <?= e($ev['info_pendaftaran'] ?: 'Terbuka untuk peserta') ?></span>
                                    </div>
                                </div>

                                <div class="event-footer">
                                    <span class="badge badge-blue"><?= (int) $ev['total_pendaftar'] ?> Terdaftar</span>
                                    <a href="<?= e(base_url('daftar.php?event_id=' . (int) $ev['id'])) ?>" class="btn btn-primary">
                                        Daftar Sekarang
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?= render_pagination($page, $totalPages, $totalFiltered, $perPage, 'index.php', [
                    'q'     => $searchQ,
                    'waktu' => $filterTgl,
                    'sort'  => $sortBy !== 'terdekat' ? $sortBy : '',
                ]) ?>
            <?php endif; ?>
        </section>
    </main>

    <footer class="public-footer">
        <div class="container">
            <strong><?= e(APP_BRAND) ?></strong> &mdash; Aplikasi Manajemen Event dan Sertifikat Digital Berbasis Web &amp; RFID.
        </div>
    </footer>

    <!-- Floating AI Chatbot Widget (OpenRouter Free) -->
    <div id="aiChatbotWidget"
         class="ai-chatbot-widget"
         data-endpoint="<?= e(base_url('api/chat.php')) ?>"
         data-csrf="<?= e(csrf_token()) ?>">

        <div id="aiChatPanel" class="ai-chat-panel" role="dialog" aria-label="Asisten AI MANAJEMEN">
            <div class="ai-chat-header">
                <div class="ai-chat-header-info">
                    <div class="ai-chat-avatar" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                            <path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z"/>
                            <path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="ai-chat-title">Asisten AI <?= e(APP_BRAND) ?></div>
                        <div class="ai-chat-status">
                            <span class="ai-status-dot"></span>
                            <span>Online &bull; OpenRouter Free</span>
                        </div>
                    </div>
                </div>
                <div class="ai-chat-header-actions">
                    <button type="button" id="aiChatClear" class="ai-icon-btn" title="Mulai Obrolan Baru" aria-label="Bersihkan Obrolan">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                        </svg>
                    </button>
                    <button type="button" id="aiChatClose" class="ai-icon-btn" title="Tutup" aria-label="Tutup Chat">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
                            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div id="aiChatMessages" class="ai-chat-messages">
                <div class="ai-msg ai-msg-assistant">
                    <div class="ai-msg-bubble">
                        Halo! Saya <strong>Asisten AI <?= e(APP_BRAND) ?></strong>. Tanyakan jadwal kegiatan, cara daftar, penggunaan kartu RFID, atau cara unduh sertifikat PDF.
                    </div>
                </div>
            </div>

            <div id="aiChatSuggestions" class="ai-chat-suggestions">
                <button type="button" class="ai-chip" data-chat-prompt="Event apa saja yang tersedia saat ini?">Event tersedia?</button>
                <button type="button" class="ai-chip" data-chat-prompt="Bagaimana cara mendaftar dan dapat kode peserta?">Cara daftar</button>
                <button type="button" class="ai-chip" data-chat-prompt="Bagaimana cara unduh sertifikat PDF?">Unduh sertifikat</button>
            </div>

            <form id="aiChatForm" class="ai-chat-form" autocomplete="off">
                <input type="text" id="aiChatInput" class="ai-chat-input" placeholder="Tulis pertanyaan Anda..." maxlength="1000" required>
                <button type="submit" id="aiChatSend" class="ai-chat-send" aria-label="Kirim Pesan">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>
                    </svg>
                </button>
            </form>
        </div>

        <button type="button" id="aiChatFab" class="ai-chat-fab" aria-expanded="false" aria-controls="aiChatPanel">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
            </svg>
            <span>Tanya AI</span>
        </button>
    </div>

    <script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
    <script src="<?= e(base_url('assets/js/chatbot.js')) ?>"></script>
</body>
</html>
