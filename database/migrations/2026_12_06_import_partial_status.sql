-- ReconBank migration: izinkan status PARTIAL pada import batch.
-- Status PARTIAL digunakan ketika sebagian baris gagal divalidasi
-- atau terdeteksi sebagai duplikat.
--
-- Jalankan: mysql -u root reconbank_db < database/migrations/2026_12_06_import_partial_status.sql

ALTER TABLE import_batches
    DROP CONSTRAINT IF EXISTS chk_import_status;

ALTER TABLE import_batches
    ADD CONSTRAINT chk_import_status
    CHECK (status IN ('PROCESSING', 'COMPLETED', 'PARTIAL', 'FAILED'));
