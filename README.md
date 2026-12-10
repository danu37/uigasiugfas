# MANAJEMEN — Aplikasi Manajemen Event dan Sertifikat Digital Berbasis Web & RFID

Aplikasi Ujian Praktik Pemrograman Web (XII RPL 2) berbasis **PHP 8, MySQL/MariaDB, Session, Integrasi RFID, dan Dompdf**.

---

## 1. Cara Menjalankan di XAMPP

1. Buka **XAMPP Control Panel**, lalu klik **Start** pada modul **Apache** dan **MySQL**.
2. Buka browser dan akses:
   - `http://localhost/aplikasi-manajement/`
   - *(Catatan: Base URL terdeteksi otomatis. Apabila folder diganti namanya menjadi `event_certificate` atau `NAMA_XIIRPL2_EVENTCERTIFICATE` saat pengumpulan, seluruh halaman tetap berjalan otomatis tanpa perlu mengubah kode).*
3. **Database Otomatis**: Saat halaman pertama kali dibuka dan MySQL aktif, `koneksi.php` akan otomatis membuat database `event_certificate` beserta tabel dan data awal dari `database.sql` apabila belum tersedia. Anda juga tetap dapat mengimpor `database.sql` secara manual melalui **phpMyAdmin**.

---

## 2. Akun & Data Uji Coba (Seed Data)

### Login Admin (`admin/login.php`)
| Komponen | Nilai |
|---|---|
| **Username** | `admin` |
| **Password** | `admin123` *(tersimpan terenkripsi dengan `password_hash`)* |

### Data Simulasi Peserta & Kartu RFID (`login.php` / `login_rfid.php`)
| Nama Peserta | Kelas | Kode Peserta | Simulasi UID RFID | Status Awal | Skenario Uji |
|---|---|---|---|---|---|
| **Ahmad Fauzi** | XII RPL 2 | `EVT001A` | `A1B2C3D4` | **Hadir** | Siap uji unduh Sertifikat PDF & uji penolakan kehadiran ganda |
| **Budi Santoso** | XII RPL 2 | `EVT002B` | `B2C3D4E5` | **Belum Hadir** | Siap uji penolakan unduh sertifikat sebelum hadir & uji verifikasi Kode/RFID |
| **Citra Lestari** | XII RPL 2 | `EVT003C` | `C3D4E5F6` | **Hadir** | Siap uji login RFID & penerbitan nomor sertifikat unik berikutnya |

---

## 3. Struktur Folder Project

```text
aplikasi-manajement/
├── index.php                  # Halaman Informasi Event
├── koneksi.php                # Koneksi PDO & MySQLi, Session, CSRF, Masking UID RFID
├── database.sql               # File SQL Database event_certificate (siap dikumpulkan)
├── login.php                  # Login Peserta (Kode Unik / RFID) - Desain Kartu Biru
├── login_rfid.php             # Login Khusus Scan Kartu RFID
├── logout.php                 # Logout Peserta & Admin
├── daftar.php                 # Formulir Registrasi Peserta & Generate Kode Otomatis
├── admin/
│   ├── auth.php               # Proteksi Session Admin & Layout Responsif
│   ├── login.php              # Login Admin (password_verify) - Desain Kartu Biru
│   ├── dashboard.php          # Statistik Real-Time (Event, Peserta, Hadir, Belum, Sertifikat)
│   ├── event.php              # Daftar Manajemen Event
│   ├── tambah_event.php       # Tambah Event & Upload Poster
│   ├── edit_event.php         # Ubah Event & Poster
│   ├── hapus_event.php        # Hapus Event & Pembersihan File
│   ├── peserta.php            # Manajemen Peserta & Masking UID RFID
│   ├── edit_peserta.php       # Ubah Biodata Peserta
│   ├── daftar_rfid.php        # Pendaftaran / Pengubahan UID RFID (Validasi UNIQUE)
│   ├── verifikasi.php         # Verifikasi Kehadiran Metode A (Kode) & Metode B (RFID)
│   └── sertifikat.php         # Pengaturan Template & Penerbitan Sertifikat Digital PDF
├── peserta/
│   ├── status.php             # Portal Status Pendaftaran & Kehadiran Peserta
│   └── unduh_sertifikat.php   # Validasi Ketat & Unduh Sertifikat PDF Peserta
├── export/
│   └── generate_pdf.php       # Engine Pembuatan PDF A4 Landscape dengan Dompdf
├── assets/
│   ├── css/style.css          # Tema Warna Biru Responsif (Mobile, Tablet, Desktop)
│   ├── js/app.js              # Toggle Mata Password/UID, Auto-Focus RFID, Salin Kode
│   └── img/                   # Ilustrasi Vektor Login, Logo MANAJEMEN, Poster & Tanda Tangan
├── uploads/
│   ├── poster/                # Penyimpanan Unggahan Poster Event
│   └── template/              # Penyimpanan Konfigurasi Template Sertifikat
└── certificates/              # Penyimpanan File PDF Sertifikat yang Terbit
```

---

## 4. Ringkasan Keamanan yang Diterapkan

- **Enkripsi Password Admin**: Menggunakan `password_hash()` (Bcrypt) dan `password_verify()`.
- **Proteksi Session & CSRF**: Seluruh halaman `admin/` dilindungi session `admin/auth.php`, dan seluruh form perubahan data dilindungi token CSRF.
- **Privasi UID RFID**: Kolom scan RFID menggunakan mode tersembunyi (`password` dengan tombol mata untuk simulasi), dan tampilan UID di portal peserta maupun tabel admin disamarkan secara default (`A1••••D4`).
- **Anti-Manipulasi URL**: `peserta/unduh_sertifikat.php` dan `export/generate_pdf.php` memverifikasi `$_SESSION['participant_id']` dan memeriksa `status_hadir = 1` langsung ke database sehingga manipulasi URL ditolak dengan kode `403`.
