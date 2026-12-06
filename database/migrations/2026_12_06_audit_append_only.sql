-- ReconBank migration: kebijakan append-only pada audit_logs.
--
-- Trigger mencegah UPDATE dan DELETE terhadap audit_logs. Perubahan
-- histori audit hanya dapat dilakukan melalui prosedur operasional
-- yang disetujui (misalnya restore dari backup) oleh DBA.
--
-- Jalankan: mysql -u root reconbank_db < database/migrations/2026_12_06_audit_append_only.sql

DROP TRIGGER IF EXISTS trg_audit_logs_no_update;
DROP TRIGGER IF EXISTS trg_audit_logs_no_delete;

DELIMITER //

CREATE TRIGGER trg_audit_logs_no_update
BEFORE UPDATE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'audit_logs is append-only: update denied';
END//

CREATE TRIGGER trg_audit_logs_no_delete
BEFORE DELETE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'audit_logs is append-only: delete denied';
END//

DELIMITER ;
