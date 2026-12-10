<?php
require_once __DIR__ . '/auth.php';

// Ambil 5 Statistik Utama dari Database (Sesuai LKPD Bagian G.5)
$totalEvents       = (int) $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$totalParticipants = (int) $pdo->query("SELECT COUNT(*) FROM participants")->fetchColumn();
$totalHadir        = (int) $pdo->query("SELECT COUNT(*) FROM participants WHERE status_hadir = 1")->fetchColumn();
$totalBelumHadir   = (int) $pdo->query("SELECT COUNT(*) FROM participants WHERE status_hadir = 0")->fetchColumn();
$totalCertificates = (int) $pdo->query("SELECT COUNT(*) FROM certificates")->fetchColumn();
$totalRfidLinked   = (int) $pdo->query("SELECT COUNT(*) FROM participants WHERE rfid_uid IS NOT NULL AND rfid_uid <> ''")->fetchColumn();

$attendancePct = $totalParticipants > 0 ? round(($totalHadir / $totalParticipants) * 100) : 0;
$rfidPct       = $totalParticipants > 0 ? round(($totalRfidLinked / $totalParticipants) * 100) : 0;

// Ringkasan per Event (termasuk jumlah sertifikat terbit untuk Grafik Chart.js)
$eventStats = $pdo->query("
    SELECT e.id, e.nama_event, e.tanggal, e.lokasi,
           COUNT(p.id) AS jml_peserta,
           COALESCE(SUM(CASE WHEN p.status_hadir = 1 THEN 1 ELSE 0 END), 0) AS jml_hadir,
           COUNT(c.id) AS jml_sertifikat
    FROM events e
    LEFT JOIN participants p ON p.event_id = e.id
    LEFT JOIN certificates c ON c.participant_id = p.id
    GROUP BY e.id
    ORDER BY e.tanggal ASC, e.id DESC
")->fetchAll();

// Siapkan data JSON untuk Chart.js
$chartLabels   = [];
$chartPeserta  = [];
$chartHadir    = [];
$chartCerts    = [];

foreach ($eventStats as $es) {
    $shortLabel = mb_strlen($es['nama_event']) > 22
        ? mb_substr($es['nama_event'], 0, 20) . '…'
        : $es['nama_event'];
    $chartLabels[]  = $shortLabel;
    $chartPeserta[] = (int) $es['jml_peserta'];
    $chartHadir[]   = (int) $es['jml_hadir'];
    $chartCerts[]   = (int) $es['jml_sertifikat'];
}

// Peserta terbaru
$recentParticipants = $pdo->query("
    SELECT p.*, e.nama_event, c.nomor_sertifikat
    FROM participants p
    JOIN events e ON e.id = p.event_id
    LEFT JOIN certificates c ON c.participant_id = p.id
    ORDER BY p.id DESC
    LIMIT 6
")->fetchAll();

render_admin_header('Dashboard Statistik', 'dashboard');
?>

<!-- 5 Kartu Statistik Utama Sesuai LKPD G.5 -->
<section class="stats-grid">
    <div class="stat-card" style="--stat-accent: #16599F;">
        <div>
            <div class="stat-label">Total Event</div>
            <div class="stat-value" data-count-to="<?= $totalEvents ?>"><?= $totalEvents ?></div>
            <div class="stat-note">Jumlah kegiatan aktif</div>
        </div>
        <div class="stat-icon cobalt">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
        </div>
    </div>

    <div class="stat-card" style="--stat-accent: #2F7DF6;">
        <div>
            <div class="stat-label">Total Peserta</div>
            <div class="stat-value" data-count-to="<?= $totalParticipants ?>"><?= $totalParticipants ?></div>
            <div class="stat-note"><?= $totalRfidLinked ?> kartu RFID terhubung (<?= $rfidPct ?>%)</div>
        </div>
        <div class="stat-icon blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
        </div>
    </div>

    <div class="stat-card" style="--stat-accent: #059669;">
        <div>
            <div class="stat-label">Sudah Hadir</div>
            <div class="stat-value" style="color: #059669;" data-count-to="<?= $totalHadir ?>"><?= $totalHadir ?></div>
            <div class="stat-note"><?= $attendancePct ?>% dari total peserta</div>
        </div>
        <div class="stat-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
        </div>
    </div>

    <div class="stat-card" style="--stat-accent: #D97706;">
        <div>
            <div class="stat-label">Belum Hadir</div>
            <div class="stat-value" style="color: #D97706;" data-count-to="<?= $totalBelumHadir ?>"><?= $totalBelumHadir ?></div>
            <div class="stat-note">Menunggu verifikasi</div>
        </div>
        <div class="stat-icon amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
            </svg>
        </div>
    </div>

    <div class="stat-card" style="--stat-accent: #4F46E5;">
        <div>
            <div class="stat-label">Sertifikat Terbit</div>
            <div class="stat-value" style="color: var(--primary);" data-count-to="<?= $totalCertificates ?>"><?= $totalCertificates ?></div>
            <div class="stat-note">Dokumen PDF dibuat</div>
        </div>
        <div class="stat-icon indigo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                <circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>
            </svg>
        </div>
    </div>
</section>

<!-- Visualisasi Statistik Interaktif (Chart.js) -->
<section class="dashboard-charts-grid">
    <div class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">Grafik Peserta &amp; Kehadiran per Kegiatan</h2>
                <p style="font-size: 12.5px; color: var(--slate-500);">Perbandingan jumlah pendaftar, terverifikasi hadir, dan sertifikat terbit.</p>
            </div>
            <a href="<?= e(base_url('admin/tambah_event.php')) ?>" class="btn btn-primary btn-sm">+ Event Baru</a>
        </div>
        <div class="chart-canvas-wrap">
            <canvas id="eventBarChart" aria-label="Grafik batang perbandingan peserta per event"></canvas>
        </div>
    </div>

    <div class="surface-card">
        <div class="card-header-row">
            <div>
                <h2 class="card-title">Rasio Kehadiran</h2>
                <p style="font-size: 12.5px; color: var(--slate-500);">Distribusi status kehadiran seluruh peserta.</p>
            </div>
            <a href="<?= e(base_url('admin/verifikasi.php')) ?>" class="btn btn-outline btn-sm">Verifikasi</a>
        </div>

        <div class="donut-chart-wrap">
            <canvas id="attendanceDonutChart" aria-label="Grafik donat rasio kehadiran"></canvas>
            <div class="donut-center-label">
                <span class="donut-center-pct"><?= $attendancePct ?>%</span>
                <span class="donut-center-sub">Sudah Hadir</span>
            </div>
        </div>

        <div class="donut-legend-grid">
            <div class="donut-legend-item">
                <span style="display: inline-flex; align-items: center; gap: 7px; color: var(--slate-600); font-weight: 600;">
                    <span class="legend-dot" style="background: #2F7DF6;"></span> Hadir
                </span>
                <strong style="color: var(--navy-900);"><?= $totalHadir ?></strong>
            </div>
            <div class="donut-legend-item">
                <span style="display: inline-flex; align-items: center; gap: 7px; color: var(--slate-600); font-weight: 600;">
                    <span class="legend-dot" style="background: #CBD5E1;"></span> Belum
                </span>
                <strong style="color: var(--navy-900);"><?= $totalBelumHadir ?></strong>
            </div>
        </div>
    </div>
</section>

<!-- Baris Bawah: Rekapitulasi Progres Kegiatan & Peserta Terbaru -->
<section class="dashboard-bottom-grid">
    <!-- Progres Kehadiran per Kegiatan -->
    <div class="surface-card">
        <div class="card-header-row">
            <h2 class="card-title">Rekapitulasi Kegiatan</h2>
            <a href="<?= e(base_url('admin/event.php')) ?>" class="btn btn-outline btn-sm">Kelola Event</a>
        </div>

        <?php if (empty($eventStats)): ?>
            <p style="font-size: 13.5px; color: var(--slate-500);">Belum ada data kegiatan.</p>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 13px;">
                <?php foreach ($eventStats as $es): ?>
                    <?php
                    $jmlP = (int) $es['jml_peserta'];
                    $jmlH = (int) $es['jml_hadir'];
                    $pct  = $jmlP > 0 ? round(($jmlH / $jmlP) * 100) : 0;
                    ?>
                    <div style="background: #F7FAFF; border: 1px solid var(--border-light); border-radius: 12px; padding: 13px 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 4px;">
                            <strong style="font-size: 13.8px; color: var(--navy-900);"><?= e($es['nama_event']) ?></strong>
                            <span class="badge badge-blue" style="font-size: 11.2px;"><?= $jmlH ?>/<?= $jmlP ?> (<?= $pct ?>%)</span>
                        </div>
                        <div style="font-size: 11.8px; color: var(--slate-500); margin-bottom: 8px;">
                            <?= e(format_tanggal_indo($es['tanggal'])) ?> &bull; <?= e($es['lokasi']) ?>
                        </div>
                        <div style="height: 7px; background: #DCE8FA; border-radius: 999px; overflow: hidden;">
                            <div style="height: 100%; width: <?= $pct ?>%; background: linear-gradient(90deg, #16599F, #2F7DF6); border-radius: 999px; transition: width 0.8s ease;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Daftar Peserta Terbaru (Rapi & Anti-Sempit) -->
    <div class="surface-card">
        <div class="card-header-row">
            <h2 class="card-title">Peserta Terdaftar Terbaru</h2>
            <a href="<?= e(base_url('admin/peserta.php')) ?>" class="btn btn-outline btn-sm">Semua Peserta</a>
        </div>

        <?php if (empty($recentParticipants)): ?>
            <p style="font-size: 13.5px; color: var(--slate-500);">Belum ada peserta terdaftar.</p>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($recentParticipants as $rp): ?>
                    <?php
                    $words = preg_split('/\s+/', trim($rp['nama']));
                    $initials = strtoupper(mb_substr($words[0] ?? 'P', 0, 1) . mb_substr($words[1] ?? ($words[0] ?? ''), 0, 1));
                    if (mb_strlen($initials) > 2) {
                        $initials = mb_substr($initials, 0, 2);
                    }
                    ?>
                    <div class="participant-mini-row">
                        <div style="display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1;">
                            <div class="avatar-initial"><?= e($initials) ?></div>
                            <div style="min-width: 0;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <strong style="font-size: 14px; color: var(--navy-900);"><?= e($rp['nama']) ?></strong>
                                    <span class="code-pill" style="font-size: 11px; padding: 1px 7px;"><?= e($rp['kode_peserta']) ?></span>
                                </div>
                                <div style="font-size: 12px; color: var(--slate-500); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    <?= e($rp['kelas']) ?> &bull; <?= e($rp['nama_event']) ?>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                            <?php if (!empty($rp['rfid_uid'])): ?>
                                <span class="badge badge-slate" title="Kartu RFID Terhubung"><?= e(mask_rfid($rp['rfid_uid'])) ?></span>
                            <?php else: ?>
                                <a href="<?= e(base_url('admin/daftar_rfid.php?id=' . (int) $rp['id'])) ?>" class="badge badge-blue">+ RFID</a>
                            <?php endif; ?>

                            <?php if ((int) $rp['status_hadir'] === 1): ?>
                                <span class="badge badge-success">Hadir</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Belum</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Chart.js & Inisialisasi Grafik Statistik Interaktif -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Animasi angka naik halus (Count-Up) pada 5 Kartu Statistik
    document.querySelectorAll('[data-count-to]').forEach((el) => {
        const target = parseInt(el.getAttribute('data-count-to') || '0', 10);
        if (isNaN(target) || target <= 0) return;
        const duration = 650;
        const start = performance.now();
        const tick = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = Math.round(target * eased);
            if (progress < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    });

    if (typeof Chart === 'undefined') return;

    Chart.defaults.font.family = "'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif";
    Chart.defaults.color = '#64748B';

    // 2. Grouped Bar Chart — Peserta, Hadir, & Sertifikat per Event
    const barCtx = document.getElementById('eventBarChart');
    if (barCtx) {
        new Chart(barCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [
                    {
                        label: 'Terdaftar',
                        data: <?= json_encode($chartPeserta) ?>,
                        backgroundColor: '#9AC2FB',
                        borderRadius: 7,
                        borderSkipped: false,
                        barPercentage: 0.72,
                        categoryPercentage: 0.68
                    },
                    {
                        label: 'Sudah Hadir',
                        data: <?= json_encode($chartHadir) ?>,
                        backgroundColor: '#2F7DF6',
                        borderRadius: 7,
                        borderSkipped: false,
                        barPercentage: 0.72,
                        categoryPercentage: 0.68
                    },
                    {
                        label: 'Sertifikat Terbit',
                        data: <?= json_encode($chartCerts) ?>,
                        backgroundColor: '#16599F',
                        borderRadius: 7,
                        borderSkipped: false,
                        barPercentage: 0.72,
                        categoryPercentage: 0.68
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 16,
                            font: { size: 12, weight: '600' }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0F2342',
                        padding: 11,
                        cornerRadius: 10,
                        titleFont: { weight: '700', size: 12.5 },
                        bodyFont: { size: 12 }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 11.8, weight: '600' } }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0, stepSize: 1 },
                        grid: { color: '#EAF1FC' }
                    }
                }
            }
        });
    }

    // 3. Doughnut Chart — Rasio Kehadiran
    const donutCtx = document.getElementById('attendanceDonutChart');
    if (donutCtx) {
        const hadirVal = <?= $totalHadir ?>;
        const belumVal = <?= $totalBelumHadir ?>;
        const hasData  = (hadirVal + belumVal) > 0;

        new Chart(donutCtx, {
            type: 'doughnut',
            data: {
                labels: hasData ? ['Sudah Hadir', 'Belum Hadir'] : ['Belum Ada Data'],
                datasets: [{
                    data: hasData ? [hadirVal, belumVal] : [1],
                    backgroundColor: hasData ? ['#2F7DF6', '#E2EBF8'] : ['#E2EBF8'],
                    hoverBackgroundColor: hasData ? ['#1C6AE4', '#CBD9F0'] : ['#E2EBF8'],
                    borderWidth: 0,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '73%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        enabled: hasData,
                        backgroundColor: '#0F2342',
                        padding: 10,
                        cornerRadius: 9
                    }
                }
            }
        });
    }
});
</script>

<?php render_admin_footer(); ?>
