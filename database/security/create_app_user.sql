-- ReconBank production database user.
--
-- Jalankan sebagai root/DBA setelah database dan migrasi dibuat.
-- Ganti CHANGE_ME dengan password kuat dan simpan hanya pada .env.
--
-- Prinsip:
--   * Aplikasi tidak menggunakan user root.
--   * audit_logs hanya boleh SELECT dan INSERT (append-only).
--   * Aplikasi tidak memiliki hak DDL (CREATE, ALTER, DROP).
--
-- Jalankan: mysql -u root < database/security/create_app_user.sql

CREATE USER IF NOT EXISTS 'reconbank_app'@'localhost'
    IDENTIFIED BY 'CHANGE_ME';

-- Tabel operasional: baca dan tulis data.
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.accounts TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.bank_statements TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.currencies TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.import_batches TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.internal_transactions TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.reconciliation_matches TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.reconciliation_runs TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.roles TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.system_settings TO 'reconbank_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON reconbank_db.users TO 'reconbank_app'@'localhost';

-- Audit trail: append-only.
GRANT SELECT, INSERT ON reconbank_db.audit_logs TO 'reconbank_app'@'localhost';

FLUSH PRIVILEGES;
