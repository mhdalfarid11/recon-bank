-- ReconBank minimal seed data.
-- Tidak membuat akun pengguna. Gunakan scripts/create_admin.php
-- untuk membuat akun administrator pertama.

INSERT INTO roles (role_name, description) VALUES
    ('Administrator', 'Mengelola pengguna, konfigurasi, dan seluruh fitur sistem'),
    ('Finance Staff', 'Mengimpor data dan menjalankan proses rekonsiliasi'),
    ('Auditor', 'Melihat hasil rekonsiliasi dan audit log tanpa mengubah transaksi')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO currencies (code, currency_name, symbol, decimal_places, is_active) VALUES
    ('IDR', 'Indonesian Rupiah', 'Rp', 2, 1),
    ('USD', 'United States Dollar', '$', 2, 1),
    ('EUR', 'Euro', 'EUR', 2, 1),
    ('SGD', 'Singapore Dollar', 'S$', 2, 1),
    ('MYR', 'Malaysian Ringgit', 'RM', 2, 1)
ON DUPLICATE KEY UPDATE currency_name = VALUES(currency_name);

INSERT INTO accounts (
    currency_code,
    account_name,
    account_number,
    institution_name,
    account_type,
    status
) VALUES (
    'IDR',
    'Rekening Operasional Utama',
    'RECON-0001',
    'Bank Simulasi',
    'CURRENT',
    'ACTIVE'
)
ON DUPLICATE KEY UPDATE account_name = VALUES(account_name);

INSERT INTO system_settings (setting_key, setting_value, description) VALUES
    ('default_date_tolerance', '1', 'Toleransi tanggal default dalam hari'),
    ('auto_match_enabled', '1', 'Mengaktifkan pencocokan otomatis'),
    ('minimum_match_score', '90', 'Skor minimum pencocokan otomatis')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
