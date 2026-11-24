<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/MatchingService.php';

try {
    $result = MatchingService::runReconciliation(
        1,                  // Account ID
        1,                  // User ID
        '2026-11-23',       // Period start
        '2026-11-24',       // Period end
        1                   // Date tolerance
    );

    echo "RECONCILIATION TEST RESULT\n";
    echo "==========================\n";

    foreach ($result as $key => $value) {
        echo $key . ': ' . (
            is_bool($value)
            ? ($value ? 'true' : 'false')
            : $value
        ) . PHP_EOL;
    }
} catch (Throwable $e) {
    echo "RECONCILIATION FAILED\n";
    echo $e->getMessage() . PHP_EOL;
}
