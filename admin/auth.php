<?php
/**
 * admin/auth.php
 * Proteksi Session Halaman Admin + Reusable Layout Shell (Sidebar & Topbar)
 */

require_once dirname(__DIR__) . '/koneksi.php';

if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_id'])) {
    set_flash('warning', 'Silakan login sebagai Admin terlebih dahulu untuk mengakses halaman manajemen.');
    redirect('admin/login.php');
}

function render_admin_header(string $pageTitle, string $activeMenu = 'dashboard'): void
{
    $flash = get_flash();
    $adminName = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? 'Admin';
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= e($pageTitle) ?> — Admin <?= e(APP_BRAND) ?></title>
        <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>">
        <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
    </head>
    <body>
    <div class="admin-shell">
        <div id="sidebarBackdrop" class="sidebar-backdrop"></div>

        <!-- Sidebar Navigasi Admin -->
        <aside id="adminSidebar" class="admin-sidebar">
            <div class="sidebar-brand-box">
                <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="brand-logo">
                    <img src="<?= e(base_url('assets/img/logo-manajemen.svg')) ?>" alt="Logo">
                    <span><?= e(APP_BRAND) ?></span>
                </a>
                <span class="badge badge-blue" style="font-size: 10.5px;">ADMIN</span>
            </div>

            <nav class="sidebar-nav">
                <div class="sidebar-section-label">Ringkasan</div>
                <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>
                    </svg>
                    <span>Dashboard Statistik</span>
                </a>

                <div class="sidebar-section-label">Manajemen Data</div>
                <a href="<?= e(base_url('admin/event.php')) ?>" class="sidebar-link <?= $activeMenu === 'event' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <span>Manajemen Event</span>
                </a>

                <a href="<?= e(base_url('admin/peserta.php')) ?>" class="sidebar-link <?= $activeMenu === 'peserta' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <span>Peserta &amp; Kartu RFID</span>
                </a>

                <a href="<?= e(base_url('admin/daftar_rfid.php')) ?>" class="sidebar-link <?= $activeMenu === 'rfid' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 15h4M15 10a3 3 0 0 1 0 4M17.5 8a6 6 0 0 1 0 8"/>
                    </svg>
                    <span>Registrasi UID RFID</span>
                </a>

                <div class="sidebar-section-label">Kehadiran &amp; Sertifikat</div>
                <a href="<?= e(base_url('admin/verifikasi.php')) ?>" class="sidebar-link <?= $activeMenu === 'verifikasi' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                    </svg>
                    <span>Verifikasi Kehadiran</span>
                </a>

                <a href="<?= e(base_url('admin/sertifikat.php')) ?>" class="sidebar-link <?= $activeMenu === 'sertifikat' ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>
                    </svg>
                    <span>Sertifikat Digital PDF</span>
                </a>
            </nav>

            <div class="sidebar-footer">
                <div style="font-size: 12.5px; font-weight: 700; color: var(--navy-900); margin-bottom: 2px;"><?= e($adminName) ?></div>
                <div style="font-size: 11.5px; color: var(--slate-500); margin-bottom: 10px;">@<?= e($_SESSION['admin_username'] ?? 'admin') ?></div>
                <div style="display: flex; gap: 8px;">
                    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline btn-sm" style="flex: 1;">Web Publik</a>
                    <a href="<?= e(base_url('logout.php?role=admin')) ?>" class="btn btn-danger btn-sm" style="flex: 1;">Logout</a>
                </div>
            </div>
        </aside>

        <!-- Konten Utama Admin -->
        <div class="admin-main">
            <header class="admin-topbar">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="Buka Menu">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>
                    <h1 style="font-size: 18.5px; font-weight: 800; color: var(--navy-900);"><?= e($pageTitle) ?></h1>
                </div>

                <div style="font-size: 13px; color: var(--slate-500); font-weight: 600;">
                    <?= e(format_tanggal_indo(date('Y-m-d'))) ?>
                </div>
            </header>

            <main class="admin-content">
                <?php if ($flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?>">
                        <span><?= e($flash['message']) ?></span>
                    </div>
                <?php endif; ?>
    <?php
}

function render_admin_footer(): void
{
    ?>
            </main>
        </div>
    </div>
    <script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
    </body>
    </html>
    <?php
}
