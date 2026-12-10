/**
 * app.js
 * Interaksi UI: Smooth Page Transitions, Top Progress Bar, Stagger Animations,
 * Ripple Effect, Toggle Password/UID, Auto-Focus RFID Scanner, Copy Kode, & Responsive Sidebar
 */

document.addEventListener('DOMContentLoaded', () => {
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // =========================================================================
  // 0. TOP PROGRESS BAR & SMOOTH PAGE TRANSITION ENGINE
  // =========================================================================
  const progressBar = document.createElement('div');
  progressBar.className = 'page-progress-bar';
  document.body.appendChild(progressBar);

  let progressTimer = null;

  const startProgressBar = () => {
    clearTimeout(progressTimer);
    progressBar.classList.add('active');
    progressBar.style.width = '38%';
    progressTimer = setTimeout(() => {
      progressBar.style.width = '74%';
    }, 110);
  };

  const finishProgressBar = () => {
    clearTimeout(progressTimer);
    progressBar.style.width = '100%';
    setTimeout(() => {
      progressBar.classList.remove('active');
      setTimeout(() => {
        progressBar.style.width = '0%';
      }, 220);
    }, 180);
  };

  // Animasi selesai dimuat saat halaman baru terbuka
  requestAnimationFrame(() => {
    progressBar.classList.add('active');
    progressBar.style.width = '100%';
    setTimeout(() => {
      progressBar.classList.remove('active');
      setTimeout(() => { progressBar.style.width = '0%'; }, 220);
    }, 240);
  });

  // Pulihkan tampilan penuh apabila pengguna menekan tombol Back/Forward browser (bfcache)
  window.addEventListener('pageshow', () => {
    document.body.classList.remove('is-page-leaving', 'is-switching-auth');
    finishProgressBar();
  });

  // Staggered delay otomatis untuk kartu statistik, kartu event, panel, dan baris tabel
  document.querySelectorAll('.stats-grid .stat-card').forEach((card, idx) => {
    card.style.setProperty('--stagger-delay', `${Math.min(idx * 55, 320)}ms`);
  });

  document.querySelectorAll('.events-grid .event-card').forEach((card, idx) => {
    card.style.setProperty('--stagger-delay', `${Math.min(idx * 70, 420)}ms`);
  });

  document.querySelectorAll('.surface-card').forEach((card, idx) => {
    if (idx > 0) {
      card.style.animationDelay = `${Math.min(idx * 65, 260)}ms`;
    }
  });

  document.querySelectorAll('.data-table tbody tr').forEach((row, idx) => {
    row.style.setProperty('--row-delay', `${Math.min(idx * 32, 260)}ms`);
  });

  // Tactile Ripple Effect saat klik tombol atau menu navigasi
  document.querySelectorAll('.btn, .btn-login-primary, .auth-mode-link, .sidebar-link').forEach((el) => {
    el.addEventListener('pointerdown', (ev) => {
      if (prefersReducedMotion || el.disabled || el.classList.contains('btn-disabled')) return;
      const rect = el.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const ripple = document.createElement('span');
      ripple.className = 'click-ripple';
      ripple.style.width = `${size}px`;
      ripple.style.height = `${size}px`;
      ripple.style.left = `${ev.clientX - rect.left - size / 2}px`;
      ripple.style.top = `${ev.clientY - rect.top - size / 2}px`;
      el.appendChild(ripple);
      ripple.addEventListener('animationend', () => ripple.remove());
    });
  });

  // Intersepsi klik link internal untuk efek transisi keluar yang halus
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || prefersReducedMotion) return;
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

    const link = e.target.closest('a[href]');
    if (!link) return;

    const rawHref = link.getAttribute('href') || '';
    if (
      rawHref === '' ||
      rawHref.startsWith('#') ||
      rawHref.startsWith('javascript:') ||
      rawHref.startsWith('mailto:') ||
      rawHref.startsWith('tel:') ||
      link.hasAttribute('download') ||
      (link.target && link.target !== '_self')
    ) {
      return;
    }

    let targetUrl;
    try {
      targetUrl = new URL(link.href, window.location.href);
    } catch (_) {
      return;
    }

    // Hanya proses URL dalam origin yang sama
    if (targetUrl.origin !== window.location.origin) return;

    // Jika hanya berpindah anchor (#) pada halaman yang sama, biarkan smooth scroll bekerja
    if (
      targetUrl.pathname === window.location.pathname &&
      targetUrl.search === window.location.search &&
      targetUrl.hash !== ''
    ) {
      return;
    }

    // Jika mengarah ke halaman yang persis sama tanpa hash
    if (targetUrl.href === window.location.href) return;

    // Endpoint unduh file PDF langsung (attachment) tidak berpindah halaman — tampilkan progress bar saja tanpa menyembunyikan halaman!
    const isDirectPdfDownload =
      targetUrl.pathname.endsWith('/unduh_sertifikat.php') ||
      targetUrl.pathname.endsWith('/generate_pdf.php');

    if (isDirectPdfDownload) {
      startProgressBar();
      setTimeout(finishProgressBar, 950);
      return;
    }

    // Transisi khusus antar-tab halaman Login (Kode Peserta <-> RFID <-> Admin) agar bingkai biru tetap mantap
    const supportsCrossDocVT = ('onpagereveal' in window) && CSS.supports('view-transition-name', 'main-stage');
    const isAuthSwitch = link.classList.contains('auth-mode-link') &&
      (targetUrl.pathname.endsWith('/login.php') || targetUrl.pathname.endsWith('/login_rfid.php'));

    startProgressBar();

    // Jika browser mendukung Cross-Document View Transitions API secara native,
    // biarkan browser menangkap snapshot halaman penuh tanpa delay ganda!
    if (supportsCrossDocVT) {
      return;
    }

    // Fallback animasi transisi keluar yang halus untuk semua browser lainnya
    e.preventDefault();
    if (isAuthSwitch) {
      document.body.classList.add('is-switching-auth');
    } else {
      document.body.classList.add('is-page-leaving');
    }

    setTimeout(() => {
      window.location.href = targetUrl.href;
    }, 175);
  });

  // Efek progress bar saat pengiriman form (Login, Registrasi, Verifikasi, Simpan Event)
  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    startProgressBar();
  });

  // =========================================================================
  // 1. Toggle Visibility untuk Password & Input UID RFID
  // =========================================================================
  document.querySelectorAll('[data-toggle-visibility]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-toggle-visibility');
      const input = document.getElementById(targetId);
      if (!input) return;

      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      btn.setAttribute('aria-label', isHidden ? 'Sembunyikan' : 'Tampilkan');
      btn.classList.toggle('showing', isHidden);
    });
  });

  // =========================================================================
  // 2. Toggle Reveal Masked UID di Tabel Admin
  // =========================================================================
  document.querySelectorAll('[data-reveal-uid]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const span = btn.previousElementSibling;
      if (!span) return;
      const masked = span.getAttribute('data-masked');
      const raw = span.getAttribute('data-raw');
      const isRevealed = span.getAttribute('data-state') === 'raw';

      if (isRevealed) {
        span.textContent = masked;
        span.setAttribute('data-state', 'masked');
        btn.textContent = 'Lihat';
      } else {
        span.textContent = raw;
        span.setAttribute('data-state', 'raw');
        btn.textContent = 'Tutup';
      }
    });
  });

  // =========================================================================
  // 3. Auto-focus & Keep-focus pada kolom input RFID Scanner
  // =========================================================================
  const rfidInput = document.querySelector('[data-rfid-autofocus]');
  if (rfidInput) {
    rfidInput.focus();

    document.querySelectorAll('.rfid-tap-indicator').forEach((box) => {
      box.style.cursor = 'pointer';
      box.addEventListener('click', () => rfidInput.focus());
    });
  }

  // =========================================================================
  // 4. Tombol Salin Kode Peserta
  // =========================================================================
  document.querySelectorAll('[data-copy-text]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const text = btn.getAttribute('data-copy-text');
      if (!text) return;
      const original = btn.innerHTML;
      try {
        await navigator.clipboard.writeText(text);
        btn.textContent = 'Tersalin!';
        setTimeout(() => { btn.innerHTML = original; }, 1800);
      } catch (_) {
        const temp = document.createElement('input');
        temp.value = text;
        document.body.appendChild(temp);
        temp.select();
        document.execCommand('copy');
        temp.remove();
        btn.textContent = 'Tersalin!';
        setTimeout(() => { btn.innerHTML = original; }, 1800);
      }
    });
  });

  // =========================================================================
  // 5. Responsive Sidebar Drawer (Admin Mobile/Tablet)
  // =========================================================================
  const menuBtn = document.getElementById('mobileMenuBtn');
  const sidebar = document.getElementById('adminSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');

  if (menuBtn && sidebar && backdrop) {
    const closeMenu = () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('show');
    };
    menuBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('show');
    });
    backdrop.addEventListener('click', closeMenu);
  }
});
