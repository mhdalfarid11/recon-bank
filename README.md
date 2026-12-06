# ReconBank

**Bank Reconciliation Management System**

ReconBank adalah aplikasi simulasi manajemen rekonsiliasi bank yang mendukung
impor transaksi, pencocokan otomatis, pemeriksaan manual, pelaporan keuangan,
serta audit trail aktivitas pengguna. Aplikasi ini tidak terhubung ke bank atau
core banking system nyata dan seluruh data yang digunakan adalah data simulasi.

---

## Status Pengembangan

| Tahap | Modul | Status |
|---|---|---|
| 01 | Project Planning | Completed |
| 02 | Requirement Analysis | Completed |
| 03 | System Architecture | Completed |
| 04 | Database Design | Completed |
| 05 | Project Environment Setup | Completed |
| 06 | Authentication & Dashboard | Completed |
| 07 | Transaction Management & Import | Implemented |
| 08 | Reconciliation Engine | Implemented |
| 09 | Reconciliation Results | Completed |
| 10 | Reporting & Audit Trail | Security finalization completed |
| 11 | System Testing & Deployment | Planned |
| 12 | Documentation & Portfolio | In progress |
| 13–15 | Advanced Analytics, Scalability & Banking Features | Proposed |

Milestone terakhir: **ReconBank — Reporting, Audit Trail & Security Completed**.

---

## Fitur Utama

- Role-based authentication: Administrator, Finance Staff, dan Auditor.
- Session management terpusat dengan idle timeout, absolute timeout,
  fingerprint, rotasi session ID, dan invalidasi session.
- CSRF protection per konteks formulir untuk login, logout, import,
  dan manual review.
- Import transaksi internal dan bank statement melalui CSV dengan preview,
  validasi, deteksi duplikat, dan konfirmasi token.
- Automated reconciliation engine dengan toleransi tanggal dan confidence score.
- Manual review workflow untuk transaksi yang tidak cocok.
- Hasil rekonsiliasi dan ringkasan proses.
- Laporan rekonsiliasi dengan filter rekening, periode, dan status.
- Export laporan ke Excel (XLSX) dan PDF.
- System audit trail dengan pencarian, filter, pagination, dan metadata sanitasi.
- Audit trail append-only yang dilindungi trigger database.
- Konfigurasi development/production berbasis environment dan `.env`.
- Security headers, proteksi direktori internal, dan error handling production.

---

## Teknologi

- PHP 7.4+ (disarankan PHP 8.2+ untuk production)
- MariaDB 10.4+ / MySQL 8+
- HTML5, CSS3, JavaScript
- Bootstrap-style custom CSS, Chart.js-ready dashboard
- PhpSpreadsheet 1.30 (Excel export)
- Dompdf 3.1 (PDF export)
- Git & GitHub

---

## Struktur Project

```text
ReconBank/
├── app/
│   ├── config/          # environment, aplikasi, database, error handling
│   ├── helpers/         # helper aplikasi
│   └── services/        # service layer (auth, session, CSRF, import, matching, dll.)
├── database/
│   ├── migrations/      # migration SQL
│   ├── security/        # user database dan kebijakan keamanan
│   ├── reconbank_db.sql # schema database
│   └── seed.sql         # seed data minimal
├── docs/                # dokumentasi keamanan, testing, deployment
├── public/              # web root (satu-satunya direktori yang boleh diakses web)
├── scripts/             # script operasional CLI
├── storage/             # file import/export (tidak boleh diakses web)
├── tests/               # test script CLI
└── views/               # halaman tampilan
```

---

## Instalasi Development (XAMPP)

### 1. Persyaratan

- XAMPP dengan PHP 7.4+ dan MariaDB/MySQL.
- Ekstensi PHP: `mbstring`, `fileinfo`, `openssl`, `zip`, `gd`.
- Composer (opsional, dependency sudah tersedia di `vendor/`).

### 2. Konfigurasi Environment

Salin `.env.example` menjadi `.env`, lalu sesuaikan:

```env
APP_ENV=development
APP_DEBUG=true
APP_KEY=random-string-minimal-32-karakter

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=reconbank_db
DB_USERNAME=root
DB_PASSWORD=
```

`APP_KEY` wajib diganti dengan nilai acak pada production. File `.env` dan
`app/config/database.php` tidak boleh di-commit.

### 3. Database

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS reconbank_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
C:\xampp\mysql\bin\mysql.exe -u root reconbank_db < database\reconbank_db.sql
C:\xampp\mysql\bin\mysql.exe -u root reconbank_db < database\seed.sql
```

Jalankan migration:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root reconbank_db < database\migrations\2026_12_06_import_partial_status.sql
C:\xampp\mysql\bin\mysql.exe -u root reconbank_db < database\migrations\2026_12_06_audit_append_only.sql
```

### 4. Akun Administrator Pertama

```powershell
$env:ADMIN_PASSWORD="PasswordKuatMinimal12"
C:\xampp\php\php.exe scripts\create_admin.php admin admin@reconbank.local "Administrator"
```

### 5. Menjalankan Aplikasi

Letakkan project di `C:\xampp\htdocs\ReconBank`, aktifkan Apache dan MySQL,
kemudian buka:

```text
http://localhost/ReconBank/public/
```

Pastikan document root production diarahkan ke folder `public/`, bukan root
project, agar `app/`, `database/`, `tests/`, dan `storage/` tidak dapat diakses.

---

## Pengujian

Seluruh test berjalan melalui CLI:

```powershell
C:\xampp\php\php.exe tests\run_all.php
```

Test individual:

```powershell
C:\xampp\php\php.exe tests\test_session_security.php
C:\xampp\php\php.exe tests\test_csrf_protection.php
C:\xampp\php\php.exe tests\test_audit_service.php
C:\xampp\php\php.exe tests\test_audit_integrity.php
C:\xampp\php\php.exe tests\test_report_service.php
C:\xampp\php\php.exe tests\test_excel_export.php
C:\xampp\php\php.exe tests\test_pdf_export.php
```

### Akun Pengujian Development

Akun berikut hanya untuk environment development/testing dan wajib
dinonaktifkan sebelum production:

| Username | Password | Role |
|---|---|---|
| `finance_test` | `ReconBank@2026` | Finance Staff |
| `admin_test` | `AdminRB#2026!` | Administrator |
| `auditor_test` | `AuditorRB#2026!` | Auditor |

Jika password akun uji berubah, kembalikan dengan:

```powershell
C:\xampp\php\php.exe tests\reset_test_password.php
```

Script tersebut menolak berjalan jika `APP_ENV=production`.

Hasil regression terakhir didokumentasikan pada
`docs/testing/FINAL_REGRESSION_REPORT.md`.

---

## Keamanan

- Session cookie `HttpOnly`, `SameSite=Lax`, dan `Secure` otomatis pada HTTPS.
- Session strict mode dan rotasi ID setelah login serta secara periodik.
- Idle timeout default 30 menit dan absolute lifetime 8 jam (dapat diatur).
- CSRF token 256-bit per konteks formulir dan validasi `hash_equals`.
- Import confirmation token terikat pada pengguna dan kedaluwarsa 15 menit.
- Audit metadata disanitasi sebelum ditampilkan.
- Audit trail append-only melalui trigger database.
- User database production terpisah dan tanpa hak DDL.
- Direktori internal diblokir melalui `.htaccess`.
- Security headers: CSP, X-Frame-Options, X-Content-Type-Options,
  Referrer-Policy, dan Permissions-Policy.
- Error detail hanya tampil ketika `APP_DEBUG=true`.

Dokumentasi lengkap tersedia pada `docs/README.md`, mencakup keamanan session,
CSRF, integritas audit, kesiapan production, test plan, dan deployment guide.

---

## Peran Pengguna

| Role | Hak Akses |
|---|---|
| Administrator | Pengawasan sistem, seluruh modul, manual review, audit trail |
| Finance Staff | Import transaksi, transaksi, rekonsiliasi, laporan |
| Auditor | Manual review, hasil rekonsiliasi, laporan, audit trail |

---

## Peringatan

ReconBank menggunakan data keuangan simulasi. Aplikasi ini bukan produk
perbankan produksi dan tidak boleh digunakan untuk memproses data keuangan
nyata tanpa hardening, audit keamanan independen, dan penyesuaian regulasi.
