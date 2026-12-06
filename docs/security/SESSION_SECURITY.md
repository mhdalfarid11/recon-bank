# Session Security — ReconBank

Dokumen ini menjelaskan mekanisme session terpusat ReconBank, konfigurasi,
siklus hidup, dan hasil pengujian keamanan.

## Komponen

- `app/services/SessionService.php`
- `app/services/AuthService.php`
- `app/services/Authorization.php`
- `app/config/app.php`
- `app/config/env.php`

## Konfigurasi Cookie

| Parameter | Nilai |
|---|---|
| Nama cookie | `RECONBANKSESSID` |
| Path default | `/ReconBank/public/` |
| HttpOnly | Ya |
| SameSite | `Lax` |
| Secure | Otomatis pada HTTPS atau `SESSION_COOKIE_SECURE=true` |
| `use_strict_mode` | `1` |
| `use_only_cookies` | `1` |
| `use_trans_sid` | `0` |

Untuk production dengan domain root, atur:

```env
SESSION_COOKIE_PATH=/
SESSION_COOKIE_SECURE=true
```

## Siklus Hidup Session

### Login berhasil

1. Kredensial diverifikasi terhadap hash password.
2. Audit `LOGIN_SUCCESS` ditulis lebih dahulu.
3. `SessionService::markAuthenticated()` dipanggil.
4. Session ID lama dihapus dan ID baru dibuat (`session_regenerate_id(true)`).
5. Seluruh data session lama dibersihkan, termasuk token CSRF pra-login.
6. Metadata session dibuat: user ID, waktu dibuat, aktivitas terakhir,
   waktu rotasi terakhir, dan fingerprint.

### Request terautentikasi

`AuthService::currentUser()` menjalankan:

1. Session dimulai dengan konfigurasi terpusat.
2. Keberadaan data pengguna diperiksa.
3. Metadata session divalidasi.
4. Fingerprint dibandingkan dengan `hash_equals`.
5. User ID pada metadata dibandingkan dengan user ID session.
6. Absolute lifetime dan idle timeout diperiksa.
7. Session ID dirotasi jika melewati interval rotasi.
8. Waktu aktivitas terakhir diperbarui.

Jika validasi gagal, session dihancurkan dan audit
`SESSION_TIMEOUT` atau `SESSION_INVALIDATED` dicatat.

### Logout

- Hanya menerima `POST`.
- Token CSRF konteks `logout` wajib valid.
- Audit `LOGOUT` dicatat.
- Seluruh data session dihapus.
- Cookie session dihapus.
- `session_destroy()` dijalankan.
- Akses ke halaman terautentikasi setelah logout diarahkan ke login.

## Timeout

| Pengaturan | Default | Environment |
|---|---:|---|
| Idle timeout | 1800 detik (30 menit) | `SESSION_IDLE_TIMEOUT` |
| Absolute lifetime | 28800 detik (8 jam) | `SESSION_ABSOLUTE_TIMEOUT` |
| Rotasi session ID | 900 detik (15 menit) | `SESSION_REGENERATE_INTERVAL` |

## Perlindungan Session Fixation

- `session.use_strict_mode = 1`.
- Session ID baru dibuat setelah login berhasil.
- Session ID dirotasi ulang secara periodik.
- Session ID dirotasi setelah login gagal.
- Data session lama dibuang setelah autentikasi.

## Pengujian

`tests/test_session_security.php` memverifikasi:

- nama session terpusat;
- regenerasi ID saat autentikasi;
- penyimpanan metadata dan fingerprint;
- penolakan fingerprint yang tidak cocok;
- penolakan user ID yang tidak cocok;
- idle timeout;
- absolute timeout;
- pembaruan waktu aktivitas;
- penghancuran session.

Seluruh pengujian lulus pada regression terakhir.

## Risiko Residual

- Fingerprint menggunakan User-Agent, bukan perangkat fisik. Pencurian cookie
  pada browser dengan User-Agent sama masih mungkin terjadi; HTTPS wajib.
- Session disimpan pada file session PHP. Untuk multi-server, gunakan session
  store terpusat (Redis/database) pada tahap scalability.
- Idle timeout bergantung pada request berikutnya; tidak ada timer server-side
  yang memaksa logout saat browser diam.
