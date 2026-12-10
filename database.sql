-- ============================================================
-- DATABASE: event_certificate
-- UJIAN PRAKTIK ASAS GANJIL (XII RPL 2)
-- Aplikasi Manajemen Event dan Sertifikat Digital Berbasis Web & RFID
-- Brand: MANAJEMEN
-- ============================================================

CREATE DATABASE IF NOT EXISTS `event_certificate`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `event_certificate`;

-- ------------------------------------------------------------
-- 1. Tabel admins
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `nama_admin` VARCHAR(100) NOT NULL DEFAULT 'Administrator'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Tabel events
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_event` VARCHAR(150) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `tanggal` DATE NOT NULL,
  `waktu` VARCHAR(60) NOT NULL DEFAULT '08:00 - 12:00 WIB',
  `lokasi` VARCHAR(150) NOT NULL,
  `info_pendaftaran` VARCHAR(255) NOT NULL DEFAULT 'Terbuka untuk Siswa & Umum (Gratis + E-Certificate)',
  `penanggung_jawab` VARCHAR(100) NOT NULL DEFAULT 'Muh Faqihuddin Assholih, S.Kom',
  `jabatan_pj` VARCHAR(100) NOT NULL DEFAULT 'Ketua Penyelenggara',
  `poster` VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Tabel participants
-- Ketentuan:
-- * status_hadir: 0 = Belum hadir, 1 = Hadir
-- * kode_peserta: UNIQUE
-- * rfid_uid: UNIQUE mutlak (NULL diperbolehkan jika kartu belum didaftarkan)
-- * Kombinasi (event_id, nis): UNIQUE untuk mencegah pendaftaran ganda pada event yang sama
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `participants` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event_id` INT NOT NULL,
  `kode_peserta` VARCHAR(50) NOT NULL UNIQUE,
  `nama` VARCHAR(100) NOT NULL,
  `nis` VARCHAR(30) NOT NULL,
  `kelas` VARCHAR(50) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `no_wa` VARCHAR(20) NOT NULL,
  `rfid_uid` VARCHAR(100) DEFAULT NULL UNIQUE,
  `status_hadir` TINYINT(1) NOT NULL DEFAULT 0,
  `waktu_hadir` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_event_nis` (`event_id`, `nis`),
  CONSTRAINT `fk_participants_event`
    FOREIGN KEY (`event_id`) REFERENCES `events` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Tabel certificates
-- Ketentuan:
-- * participant_id: UNIQUE (satu peserta satu sertifikat)
-- * nomor_sertifikat: UNIQUE
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `certificates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `participant_id` INT NOT NULL UNIQUE,
  `nomor_sertifikat` VARCHAR(100) NOT NULL UNIQUE,
  `tanggal_terbit` DATE NOT NULL,
  `file_pdf` VARCHAR(255) NOT NULL,
  CONSTRAINT `fk_certificates_participant`
    FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- DATA AWAL (SEED DATA)
-- Password admin default: admin123 (di-hash menggunakan password_hash BCRYPT)
-- ------------------------------------------------------------
INSERT IGNORE INTO `admins` (`id`, `username`, `password`, `nama_admin`) VALUES
(1, 'admin', '$2y$10$mBki0DzDAXyCSNgYjH/ij.d78NQwUrtb4Oh59d7HXSMAIlcBCiJf2', 'Panitia MANAJEMEN');

INSERT IGNORE INTO `events` (`id`, `nama_event`, `deskripsi`, `tanggal`, `waktu`, `lokasi`, `info_pendaftaran`, `penanggung_jawab`, `jabatan_pj`, `poster`) VALUES
(1, 'Seminar Teknologi Informasi', ' Membahas perkembangan arsitektur perangkat lunak modern, keamanan siber, pemanfaatan IoT/RFID dalam sistem informasi sekolah, serta kesiapan karier di industri teknologi.', '2026-12-15', '08:00 - 12:00 WIB', 'Aula Utama Gedung A', 'Terbuka untuk seluruh siswa SMK/SMA — Kuota terbatas, fasilitas E-Certificate resmi.', 'Muh Faqihuddin Assholih, S.Kom', 'Ketua Penyelenggara', NULL),
(2, 'Workshop Desain Grafis & UI/UX', 'Pelatihan praktik merancang antarmuka aplikasi web modern yang bersih, estetis, dan responsif dari wireframe hingga desain siap produksi.', '2026-12-18', '09:00 - 14:30 WIB', 'Laboratorium RPL 1', 'Wajib membawa laptop atau menggunakan PC laboratorium. Gratis E-Certificate.', 'Muh Faqihuddin Assholih, S.Kom', 'Koordinator Kompetensi RPL', NULL),
(3, 'Pelatihan Pemrograman Web & RFID', 'Praktik intensif membangun sistem manajemen kegiatan berbasis PHP 8, MySQL, autentikasi kartu pintar RFID, dan pembuatan dokumen PDF otomatis.', '2026-12-22', '08:30 - 15:00 WIB', 'Laboratorium Komputer Terpadu', 'Khusus siswa jurusan Rekayasa Perangkat Lunak. Sertifikat terbit setelah verifikasi kehadiran.', 'Muh Faqihuddin Assholih, S.Kom', 'Pembina Praktik Web', NULL);

INSERT IGNORE INTO `participants` (`id`, `event_id`, `kode_peserta`, `nama`, `nis`, `kelas`, `email`, `no_wa`, `rfid_uid`, `status_hadir`, `waktu_hadir`, `created_at`) VALUES
(1, 1, 'EVT001A', 'Ahmad Fauzi', '2412001', 'XII RPL 2', 'ahmad.fauzi@siswa.sch.id', '081234567801', 'A1B2C3D4', 1, '2026-12-10 08:15:00', '2026-12-09 09:10:00'),
(2, 1, 'EVT002B', 'Budi Santoso', '2412002', 'XII RPL 2', 'budi.santoso@siswa.sch.id', '081234567802', 'B2C3D4E5', 0, NULL, '2026-12-09 09:25:00'),
(3, 1, 'EVT003C', 'Citra Lestari', '2412003', 'XII RPL 2', 'citra.lestari@siswa.sch.id', '081234567803', 'C3D4E5F6', 1, '2026-12-10 08:22:00', '2026-12-09 10:05:00');
