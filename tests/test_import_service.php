<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/ImportService.php';

$filePath = __DIR__ . '/samples/internal_transactions_invalid.csv';

try {
    $result = ImportService::previewCsv(
        $filePath,
        'INTERNAL',
        1
    );

    echo "=== HASIL PENGUJIAN IMPORT SERVICE ===\n\n";

    echo "Sumber transaksi : " . $result['source_type'] . "\n";
    echo "Account ID       : " . $result['account_id'] . "\n";
    echo "Total baris      : " . $result['total_rows'] . "\n";
    echo "Baris valid      : " . $result['success_rows'] . "\n";
    echo "Baris tidak valid: " . $result['failed_rows'] . "\n\n";

    echo "=== DATA VALID ===\n";
    print_r($result['valid_rows']);

    echo "\n=== DATA TIDAK VALID ===\n";
    print_r($result['invalid_rows']);
} catch (Throwable $e) {
    echo "PENGUJIAN GAGAL\n";
    echo "Pesan: " . $e->getMessage() . "\n";
}
