# CSRF Protection — ReconBank

Dokumen ini menjelaskan implementasi perlindungan Cross-Site Request Forgery
pada seluruh operasi sensitif ReconBank.

## Komponen

- `app/services/CsrfService.php`
- `app/services/SessionService.php`
- `public/index.php`
- `public/logout.php`
- `public/import.php`
- `public/manual_review_action.php`
- `views/pages/login.php`
- `views/pages/transactions.php`
- `views/pages/manual_review.php`

## Model Token

- Token dibuat dengan `random_bytes(32)` dan direpresentasikan sebagai
  64 karakter hexadecimal (256-bit).
- Token disimpan di session pada `_reconbank_csrf` per konteks.
- Validasi menggunakan `hash_equals` untuk mencegah timing attack.
- Token yang hilang, kosong, terlalu pendek/panjang, non-hex, atau berupa array
  selalu ditolak.
- Token dirotasi setelah aksi sensitif berhasil.

## Konteks Token

| Konteks | Digunakan pada |
|---|---|
| `login` | Form login `index.php` |
| `logout` | Form logout `logout.php` |
| `import` | Upload dan konfirmasi import transaksi |
| `manual_review` | Form keputusan manual review |

Token pada satu konteks tidak dapat digunakan pada konteks lain.

## Alur Form

### Login

1. `GET index.php` membuat token konteks `login`.
2. `POST index.php` memvalidasi token sebelum kredensial diproses.
3. Token tidak valid menghasilkan HTTP `403`.
4. Login berhasil membersihkan seluruh session lama dan membuat token baru.

### Logout

1. Endpoint hanya menerima `POST`; metode lain menghasilkan HTTP `405`.
2. Token konteks `logout` wajib valid.
3. Token tidak valid menghasilkan HTTP `403`.

### Import Transaksi

1. Form upload menyertakan token konteks `import`.
2. `import.php` memvalidasi metode `POST`, role pengguna, dan token CSRF.
3. Preview import menyimpan token konfirmasi acak, user ID, dan waktu
   kedaluwarsa 15 menit.
4. Konfirmasi import memerlukan:
   - token CSRF `import` yang valid;
   - token preview yang cocok (`hash_equals`);
   - user ID yang sama dengan pembuat preview;
   - preview yang belum kedaluwarsa;
   - nama file tersimpan yang sesuai pola aman;
   - hash file yang sama dengan saat preview.
5. Token preview dihapus setelah digunakan (single-use).
6. Token CSRF `import` dirotasi setelah import berhasil.

### Manual Review

1. Form menyertakan token konteks `manual_review`.
2. Endpoint hanya menerima `POST`.
3. Role diperiksa ulang dari database melalui `Authorization`.
4. Token divalidasi sebelum keputusan diproses.
5. Token dirotasi setelah keputusan berhasil disimpan.

## Method Validation

| Endpoint | Metode yang diizinkan | Metode lain |
|---|---|---|
| `index.php` | `GET`, `POST` | Tetap menampilkan form atau diproses sesuai konteks |
| `logout.php` | `POST` | `405 Method Not Allowed` |
| `import.php` | `POST` | `405 Method Not Allowed` |
| `manual_review_action.php` | `POST` | `405 Method Not Allowed` |

## Pengujian

`tests/test_csrf_protection.php` memverifikasi:

- panjang dan format token;
- kestabilan token per konteks;
- keunikan token antar-konteks;
- penerimaan token valid;
- penolakan token hilang, kosong, malformed, non-hex, array, dan salah;
- rotasi token;
- penghapusan token;
- validasi token preview;
- penolakan konteks tidak valid.

Pengujian HTTP manual juga dilakukan untuk login tanpa token (`403`),
login dengan token salah (`403`), logout `GET` (`405`), dan import `GET` (`405`).

## Catatan

- Export laporan menggunakan `GET` karena bersifat read-only; export tetap
  memerlukan session dan role yang valid.
- Token disimpan di session, sehingga pencurian session tetap menjadi risiko
  utama. HTTPS dan session hardening wajib pada production.
- Untuk API pada tahap berikutnya, gunakan mekanisme token terpisah
  (misalnya bearer token) dan bukan CSRF cookie-based.
