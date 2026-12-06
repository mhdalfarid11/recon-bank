# Deployment Guide — ReconBank

Panduan deployment production untuk ReconBank. Dokumen ini adalah bagian dari
Tahap 11 (System Testing & Deployment) dan melengkapi
`docs/security/PRODUCTION_READINESS.md`.

> ReconBank menggunakan data simulasi. Jangan gunakan untuk data keuangan nyata
> tanpa hardening tambahan, audit keamanan independen, dan penyesuaian regulasi.

## 1. Prasyarat

| Komponen | Minimum | Disarankan |
|---|---|---|
| PHP | 7.4 | 8.2+ dengan security update |
| Database | MariaDB 10.4 / MySQL 8 | MariaDB 10.6+ / MySQL 8.0+ |
| Web server | Apache 2.4 | Nginx atau Apache dengan HTTPS |
| Ekstensi PHP | `mbstring`, `fileinfo`, `openssl`, `zip`, `gd`, `dom` | Sama |
| Composer | 2.x | 2.x |

## 2. Persiapan Artefak

1. Clone repository pada server.
2. Install dependency production:

```bash
composer install --no-dev --optimize-autoloader
```

3. Pastikan `vendor/` tidak dapat diakses melalui web (`.htaccess` sudah
   disertakan untuk Apache).

## 3. Konfigurasi Environment

Salin template dan isi nilai production:

```bash
cp .env.example .env
```

Nilai wajib:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=<random-64-karakter>
APP_URL=https://reconbank.example.com

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=reconbank_db
DB_USERNAME=reconbank_app
DB_PASSWORD=<password-kuat>

SESSION_COOKIE_PATH=/
SESSION_COOKIE_SECURE=true
SESSION_IDLE_TIMEOUT=1800
SESSION_ABSOLUTE_TIMEOUT=28800
```

Membuat `APP_KEY` acak:

```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Batasi permission file:

```bash
chmod 600 .env
```

## 4. Database

### 4.1 Membuat Database dan Schema

```bash
mysql -u root -p -e "CREATE DATABASE reconbank_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p reconbank_db < database/reconbank_db.sql
mysql -u root -p reconbank_db < database/seed.sql
```

### 4.2 Migration

```bash
mysql -u root -p reconbank_db < database/migrations/2026_12_06_import_partial_status.sql
mysql -u root -p reconbank_db < database/migrations/2026_12_06_audit_append_only.sql
```

Verifikasi trigger append-only:

```sql
SHOW TRIGGERS FROM reconbank_db WHERE `Table` = 'audit_logs';
```

### 4.3 User Database Aplikasi

Edit `database/security/create_app_user.sql` dan ganti placeholder password,
lalu jalankan sebagai root:

```bash
mysql -u root -p < database/security/create_app_user.sql
```

Pastikan aplikasi menggunakan `DB_USERNAME=reconbank_app` dan bukan `root`.

## 5. Administrator Pertama

```bash
ADMIN_PASSWORD='PasswordKuatMinimal12' \
  php scripts/create_admin.php admin admin@reconbank.example "Administrator"
```

Jangan menyimpan password pada shell history production. Gunakan prompt
interaktif jika memungkinkan.

## 6. Web Server

### 6.1 Apache

DocumentRoot **wajib** diarahkan ke folder `public/`, bukan root project.

```apache
<VirtualHost *:443>
    ServerName reconbank.example.com
    DocumentRoot "/var/www/reconbank/public"

    SSLEngine on
    SSLCertificateFile    "/etc/ssl/certs/reconbank.crt"
    SSLCertificateKeyFile "/etc/ssl/private/reconbank.key"

    <Directory "/var/www/reconbank/public">
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog  "/var/log/reconbank/error.log"
    CustomLog "/var/log/reconbank/access.log" combined
</VirtualHost>
```

Aktifkan redirect HTTP ke HTTPS pada `public/.htaccess` dan pertimbangkan HSTS
setelah HTTPS stabil.

### 6.2 Nginx

`.htaccess` tidak berlaku pada Nginx. Tambahkan aturan ekuivalen:

```nginx
root /var/www/reconbank/public;
index index.php;

location ~ /\.(?!well-known) { deny all; }

location ~* \.(env|sql|log|md|ini|bak)$ { deny all; }

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

## 7. Permission Direktori

Aplikasi membutuhkan tulis pada `storage/imports/` dan `storage/exports/`:

```bash
chown -R www-data:www-data storage
chmod -R 750 storage
```

Direktori lain sebaiknya read-only untuk web server.

## 8. Verifikasi Pasca-Deployment

1. Buka `https://reconbank.example.com/` dan pastikan halaman login tampil.
2. Login sebagai administrator.
3. Periksa cookie session: `HttpOnly`, `Secure`, `SameSite=Lax`.
4. Uji import CSV, rekonsiliasi, manual review, laporan, dan export.
5. Buka System Audit Trail dan pastikan aktivitas tercatat.
6. Pastikan URL berikut tidak dapat diakses:
   - `/app/config/database.php`
   - `/database/reconbank_db.sql`
   - `/tests/run_all.php`
   - `/storage/imports/`
   - `/.git/config`
7. Jalankan test yang tidak membutuhkan data production:

```bash
php tests/run_all.php
```

## 9. Backup dan Restore

### Backup

```bash
mysqldump -u root -p --routines --triggers reconbank_db > backup_$(date +%F).sql
```

### Restore (uji pada database terpisah)

```bash
mysql -u root -p -e "CREATE DATABASE reconbank_restore_test;"
mysql -u root -p reconbank_restore_test < backup_2026-12-06.sql
```

Catat hasil uji restore pada laporan operasional.

## 10. Checklist Go-Live

- [ ] `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] `APP_KEY` acak dan unik
- [ ] `.env` tidak dapat diakses publik
- [ ] User database `reconbank_app` aktif, `root` tidak dipakai
- [ ] Trigger append-only terpasang
- [ ] HTTPS aktif dan redirect HTTP berjalan
- [ ] Security headers terverifikasi
- [ ] DocumentRoot menunjuk `public/`
- [ ] Direktori internal tidak dapat diakses
- [ ] Akun `*_test` dinonaktifkan atau dihapus
- [ ] Administrator production dibuat
- [ ] Backup awal dibuat dan restore diuji
- [ ] Smoke test login, import, rekonsiliasi, review, report, audit
- [ ] Log error dan access log dipantau

## 11. Rollback

1. Hentikan traffic atau aktifkan maintenance page.
2. Restore database dari backup terakhir.
3. Checkout tag rilis sebelumnya.
4. Jalankan `composer install --no-dev`.
5. Verifikasi login dan alur utama.
6. Aktifkan kembali traffic.
