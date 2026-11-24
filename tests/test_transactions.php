<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/TransactionService.php';

try {
    echo "=== TEST INTERNAL TRANSACTIONS ===\n";

    $internal = TransactionService::getInternalTransactions();

    echo "Jumlah data: " . count($internal) . "\n";

    foreach ($internal as $row) {
        echo "ID: " . $row['id'] .
            " | Tanggal: " . $row['transaction_date'] .
            " | Nominal: " . $row['amount'] .
            " | Rekening: " . $row['account_name'] . "\n";
    }

    echo "\n=== TEST BANK STATEMENTS ===\n";

    $bank = TransactionService::getBankStatements();

    echo "Jumlah data: " . count($bank) . "\n";

    foreach ($bank as $row) {
        echo "ID: " . $row['id'] .
            " | Tanggal: " . $row['transaction_date'] .
            " | Nominal: " . $row['amount'] .
            " | Rekening: " . $row['account_name'] . "\n";
    }

    echo "\nTEST SELESAI\n";
} catch (Throwable $e) {
    echo "TEST GAGAL: " . $e->getMessage() . "\n";
}
