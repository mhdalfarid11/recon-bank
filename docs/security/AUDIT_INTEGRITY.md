# Audit Log Integrity — ReconBank

Dokumen ini menjelaskan mekanisme audit trail, kebijakan append-only, dan
pengujian integritas data audit.

## Komponen

- `app/services/AuditService.php` — penulisan audit record.
- `app/services/AuditLogService.php` — pembacaan, filter, pagination, sanitasi.
- `database/migrations/2026_12_06_audit_append_only.sql` — trigger append-only.
- `database/security/create_app_user.sql` — hak akses database production.
- `tests/test_audit_service.php`
- `tests/test_audit_integrity.php`
- `tests/test_audit_log_service.php`
- `tests/test_reconciliation_audit.php`

## Struktur Audit Record

Tabel `audit_logs`:

| Kolom | Keterangan |
|---|---|
| `id` | Primary key |
| `user_id` | FK ke `users`, nullable untuk aktivitas sistem |
| `action` | Nama aktivitas (contoh `LOGIN_SUCCESS`) |
| `entity_type` | Jenis entitas (contoh `USER`, `IMPORT_BATCH`) |
| `entity_id` | ID entitas terkait |
| `ip_address` | IP request, tervalidasi sebagai IP |
| `details` | Metadata JSON |
| `created_at` | Timestamp database |

Foreign key `user_id` menggunakan `ON DELETE SET NULL` agar histori tidak
hilang ketika akun dihapus.

## Aktivitas yang Dicatat

- Authentication: `LOGIN_SUCCESS`, `LOGIN_FAILED`, `LOGOUT`,
  `SESSION_TIMEOUT`, `SESSION_INVALIDATED`.
- Import: `IMPORT_INTERNAL`, `IMPORT_BANK`.
- Reconciliation: `RECONCILIATION_STARTED`, `RECONCILIATION_COMPLETED`,
  `RECONCILIATION_FAILED`.
- Manual review: `MANUAL_REVIEW_APPROVED`, `MANUAL_REVIEW_REJECTED`.
- Reporting: `EXPORT_EXCEL`, `EXPORT_PDF`.

Audit ditulis pada koneksi dan transaksi database yang sama dengan proses
bisnis. Jika penulisan audit gagal, transaksi bisnis di-rollback sehingga
tidak ada perubahan data tanpa jejak audit.

## Metadata Security

`AuditLogService::getSafeDetails()` hanya menampilkan field yang diizinkan.
Field sensitif berikut tidak pernah ditampilkan:

- `password`, `password_hash`
- `token`, `csrf_token`
- `session_id`
- `db_password`
- `review_reason`
- `message`
- field lain di luar whitelist

Nilai array bersarang pada field scalar juga ditolak.

## Kebijakan Append-Only

Migration `2026_12_06_audit_append_only.sql` memasang dua trigger:

- `trg_audit_logs_no_update` — menolak `UPDATE` pada `audit_logs`.
- `trg_audit_logs_no_delete` — menolak `DELETE` pada `audit_logs`.

Trigger menggunakan `SIGNAL SQLSTATE '45000'` dengan pesan
`audit_logs is append-only`.

## Hak Akses Database

`database/security/create_app_user.sql` membuat user `reconbank_app` dengan:

- `SELECT`, `INSERT`, `UPDATE`, `DELETE` pada tabel operasional.
- Hanya `SELECT`, `INSERT` pada `audit_logs`.
- Tidak ada hak DDL (`CREATE`, `ALTER`, `DROP`).

Aplikasi production tidak boleh menggunakan user `root`.

## Pengujian Integritas

`tests/test_audit_service.php`:

- penulisan record dan seluruh field;
- field nullable;
- pengambilan IP dan penolakan IP tidak valid;
- validasi input;
- kegagalan JSON encoding;
- foreign key terhadap user yang tidak ada;
- rollback dan preservasi fingerprint audit.

`tests/test_audit_integrity.php`:

- keberadaan trigger;
- penolakan `UPDATE` dan `DELETE`;
- record tetap tidak berubah setelah percobaan penulisan;
- rollback menghapus record sementara;
- jumlah dan fingerprint audit kembali seperti semula.

`tests/test_audit_log_service.php`:

- ringkasan, pagination, filter module/action/user/tanggal;
- pencarian literal dan proteksi wildcard;
- validasi input;
- sanitasi metadata;
- preservasi data.

`tests/test_reconciliation_audit.php`:

- audit `RECONCILIATION_STARTED` dan `COMPLETED` berkorelasi;
- audit kegagalan rekonsiliasi;
- data sumber tidak berubah.

## Catatan Operasional

- Backup database tetap diperlukan. Trigger append-only tidak menggantikan
  backup dan prosedur disaster recovery.
- Penghapusan data audit hanya boleh dilakukan melalui prosedur DBA yang
  terdokumentasi dan disetujui, bukan melalui aplikasi.
- Retensi audit harus ditetapkan sesuai kebijakan organisasi dan regulasi.
