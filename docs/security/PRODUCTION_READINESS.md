# Production Security Readiness — ReconBank

Checklist kesiapan keamanan sebelum deployment production. Status per
6 Desember 2026.

## 1. Web Directory Exposure

| Item | Status | Keterangan |
|---|---|---|
| Document root diarahkan ke `public/` | Wajib | Konfigurasi web server production |
| `app/` diblokir | Selesai | `app/.htaccess` |
| `database/` diblokir | Selesai | `database/.htaccess` |
| `tests/` diblokir | Selesai | `tests/.htaccess` |
| `storage/` diblokir | Selesai | `storage/.htaccess` |
| `vendor/` diblokir | Selesai | `vendor/.htaccess` |
| `scripts/` diblokir | Selesai | `scripts/.htaccess` |
| `docs/` diblokir | Selesai | `docs/.htaccess` |
| `.git` diblokir | Selesai | Root `.htaccess` |
| Directory listing | Dimatikan | `Options -Indexes` |
| File `.env`, SQL, log, markdown | Diblokir | Root `.htaccess` |

Catatan: `.htaccess` hanya berlaku pada Apache dengan `AllowOverride`
yang sesuai. Pada Nginx, aturan ekuivalen harus ditulis pada konfigurasi server.

## 2. Environment & Credentials

| Item | Status | Keterangan |
|---|---|---|
| Konfigurasi berbasis environment | Selesai | `app/config/env.php` |
| Template `.env.example` | Selesai | Root project |
| `.env` diabaikan Git | Selesai | `.gitignore` |
| `app/config/database.php` diabaikan Git | Selesai | `.gitignore` |
| `APP_KEY` untuk fingerprint session | Selesai | Wajib diganti production |
| Tidak ada kredensial hardcoded | Selesai | Default dev hanya fallback |

## 3. Database Security

| Item | Status | Keterangan |
|---|---|---|
| User aplikasi terpisah | Tersedia | `database/security/create_app_user.sql` |
| Aplikasi tidak memakai root | Wajib production | Atur `DB_USERNAME` |
| `audit_logs` append-only | Selesai | Trigger database |
| Hak DDL dicabut | Tersedia | Script grant per tabel |
| Backup & recovery | Belum | Tahap 11.10 |
| Retensi audit | Belum ditetapkan | Kebijakan operasional |

## 4. Error Handling & Logging

| Item | Status | Keterangan |
|---|---|---|
| `display_errors` mengikuti `APP_DEBUG` | Selesai | `app/config/errors.php` |
| Halaman error generik production | Selesai | Exception handler |
| Detail exception ke error log | Selesai | `error_log()` |
| Pesan error internal tidak expose SQL | Selesai | Pesan user generik |
| Log aplikasi terpusat | Belum | Rekomendasi untuk deployment |

## 5. HTTP Security Headers

Diterapkan melalui `public/.htaccess`:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy`
- `Cross-Origin-Opener-Policy`
- `Content-Security-Policy`

Catatan CSP: `unsafe-inline` masih diperlukan karena tampilan menggunakan
style dan script inline. Tahap hardening berikutnya dapat memindahkan script
ke file eksternal dan menerapkan nonce/hash.

## 6. HTTPS

| Item | Status | Keterangan |
|---|---|---|
| Dukungan cookie Secure | Selesai | Otomatis pada HTTPS |
| Redirect HTTP ke HTTPS | Tersedia (komentar) | Aktifkan di `public/.htaccess` |
| HSTS | Belum | Aktifkan setelah HTTPS stabil |
| Sertifikat TLS | Belum | Konfigurasi server production |

## 7. Session & CSRF

| Item | Status |
|---|---|
| Session terpusat | Selesai |
| Session fixation protection | Selesai |
| Idle & absolute timeout | Selesai |
| Session fingerprint | Selesai |
| CSRF per konteks | Selesai |
| Import confirmation token | Selesai |

## 8. Dependency & PHP Version

| Item | Status | Keterangan |
|---|---|---|
| PhpSpreadsheet 1.30.9 | Terpasang | Kompatibel PHP 7.4–8.x |
| Dompdf 3.1.6 | Terpasang | Kompatibel PHP 7.4+ |
| PHP development | 7.4.33 | XAMPP saat ini |
| Target production | PHP 8.2+ | Upgrade disarankan |
| Audit dependency | Manual | Jalankan `composer audit` setelah upgrade Composer |

## 9. Default Account Protection

- Seed database tidak membuat akun default.
- Akun administrator dibuat melalui `scripts/create_admin.php`.
- Akun pengujian `*_test` harus dinonaktifkan atau dihapus sebelum production.
- Password minimal 12 karakter pada pembuatan admin.
- Tidak ada password default yang ditulis di source code aplikasi.

## 10. Outstanding Items Sebelum Production

1. Ganti `APP_KEY` dengan nilai acak unik.
2. Buat user database `reconbank_app` dan gunakan pada `.env`.
3. Aktifkan HTTPS dan redirect HTTP ke HTTPS.
4. Aktifkan HSTS setelah HTTPS stabil.
5. Nonaktifkan `APP_DEBUG`.
6. Hapus atau nonaktifkan akun pengujian.
7. Terapkan backup database dan uji restore.
8. Uji `.htaccess` pada Apache production atau tulis aturan Nginx ekuivalen.
9. Upgrade PHP ke versi yang masih menerima security update.
10. Lakukan penetration test independen sebelum digunakan dengan data nyata.

## Rekomendasi Konfigurasi Apache

```apache
<VirtualHost *:443>
    ServerName reconbank.example.com
    DocumentRoot "C:/path/to/ReconBank/public"

    SSLEngine on
    SSLCertificateFile "path/server.crt"
    SSLCertificateKeyFile "path/server.key"

    <Directory "C:/path/to/ReconBank/public">
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog "logs/reconbank-error.log"
    CustomLog "logs/reconbank-access.log" combined
</VirtualHost>
```

Jangan mengarahkan `DocumentRoot` ke root project.
