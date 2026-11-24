<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/MatchingService.php';

$pdo = Database::connect();

echo "=== RECONBANK REVIEW STATUS TEST ===\n\n";

try {
    // Memeriksa hasil status pada seluruh rekonsiliasi.
    $stmt = $pdo->query("
        SELECT
            match_status,
            review_status,
            COUNT(*) AS total
        FROM reconciliation_matches
        GROUP BY match_status, review_status
        ORDER BY match_status, review_status
    ");

    $results = $stmt->fetchAll();

    foreach ($results as $row) {
        echo $row['match_status']
            . " | "
            . $row['review_status']
            . " | Total: "
            . $row['total']
            . PHP_EOL;
    }

    // Memastikan tidak ada status yang keliru.
    $check = $pdo->query("
        SELECT COUNT(*)
        FROM reconciliation_matches
        WHERE
            (match_status = 'MATCHED'
                AND review_status <> 'NOT_REQUIRED')
            OR
            (match_status = 'UNMATCHED'
                AND review_status NOT IN (
                    'PENDING',
                    'APPROVED',
                    'REJECTED'
                ))
    ");

    $invalid = (int) $check->fetchColumn();

    echo "\n";

    if ($invalid === 0) {
        echo "PASS: Seluruh kombinasi status valid.\n";
    } else {
        echo "FAIL: Ditemukan {$invalid} kombinasi status tidak valid.\n";
    }
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}
