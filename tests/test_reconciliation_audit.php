<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ .
    '/../app/services/Database.php';

require_once __DIR__ .
    '/../app/services/MatchingService.php';

function checkReconAudit(
    bool $condition,
    string $message
): void {

    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

function countReconRows(
    PDO $pdo,
    string $table
): int {

    $allowedTables = [
        'reconciliation_runs',
        'reconciliation_matches',
        'audit_logs',
        'internal_transactions',
        'bank_statements'
    ];

    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException(
            'Invalid table name'
        );
    }

    return (int) $pdo->query(
        "SELECT COUNT(*) FROM {$table}"
    )->fetchColumn();
}

echo "========================================" . PHP_EOL;
echo " RECONBANK - RECONCILIATION AUDIT TEST" . PHP_EOL;
echo "========================================" . PHP_EOL;

try {

    $pdo = Database::connect();

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // Gunakan database simulasi saja.
    checkReconAudit(
        $pdo->query("SELECT DATABASE()")
            ->fetchColumn() === 'reconbank_db',
        'Expected test database selected'
    );

    $accountId = 1;
    $userId = 1;

    $periodStart = '2026-11-23';
    $periodEnd = '2026-11-24';
    $dateTolerance = 1;

    $invalidAccountId = 999999;

    // Pastikan rekening valid tersedia.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM accounts
        WHERE id = :id
          AND status = 'ACTIVE'
    ");

    $stmt->execute(['id' => $accountId]);

    checkReconAudit(
        (int) $stmt->fetchColumn() === 1,
        'Active test account exists'
    );

    // Pastikan rekening failure test tidak ada.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM accounts
        WHERE id = :id
    ");

    $stmt->execute(['id' => $invalidAccountId]);

    checkReconAudit(
        (int) $stmt->fetchColumn() === 0,
        'Invalid test account does not exist'
    );

    $beforeRuns = countReconRows(
        $pdo,
        'reconciliation_runs'
    );

    $beforeMatches = countReconRows(
        $pdo,
        'reconciliation_matches'
    );

    $beforeAudit = countReconRows(
        $pdo,
        'audit_logs'
    );

    $beforeInternal = countReconRows(
        $pdo,
        'internal_transactions'
    );

    $beforeBank = countReconRows(
        $pdo,
        'bank_statements'
    );

    $lastAuditId = (string) $pdo->query("
        SELECT COALESCE(MAX(id), 0)
        FROM audit_logs
    ")->fetchColumn();

    // =====================================
    // TEST 1 - SUCCESSFUL RECONCILIATION
    // =====================================

    echo PHP_EOL;
    echo "TEST 1 - Successful Reconciliation";
    echo PHP_EOL;

    $result = MatchingService::runReconciliation(
        $accountId,
        $userId,
        $periodStart,
        $periodEnd,
        $dateTolerance
    );

    checkReconAudit(
        $result['success'] === true,
        'Reconciliation executed successfully'
    );

    checkReconAudit(
        $result['status'] === 'COMPLETED',
        'Run status is COMPLETED'
    );

    $runId = (int) $result['run_id'];

    echo "Run ID: " . $runId . PHP_EOL;

    print_r($result);

    // Ambil event sukses untuk run tersebut.
    $stmt = $pdo->prepare("
        SELECT *
        FROM audit_logs
        WHERE id > :last_id
          AND action = 'RECONCILIATION_COMPLETED'
          AND entity_type = 'RECONCILIATION_RUN'
          AND entity_id = :run_id
    ");

    $stmt->execute([
        'last_id' => $lastAuditId,
        'run_id' => $runId
    ]);

    $completedEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    checkReconAudit(
        count($completedEvents) === 1,
        'Exactly one COMPLETED event found'
    );

    $completed = $completedEvents[0];

    checkReconAudit(
        (int) $completed['user_id'] === $userId,
        'Audit user ID is correct'
    );

    $metadata = json_decode(
        $completed['details'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $expectedRecords =
        $result['matched'] +
        $result['unmatched_internal'] +
        $result['unmatched_bank'];

    checkReconAudit(
        $metadata['status'] === 'SUCCESS' &&
            (int) $metadata['run_id'] === $runId &&
            (int) $metadata['account_id'] === $accountId &&
            $metadata['period_start'] === $periodStart &&
            $metadata['period_end'] === $periodEnd &&
            (int) $metadata['date_tolerance'] === $dateTolerance,
        'Audit context is correct'
    );

    checkReconAudit(
        $metadata['matched_count'] ===
            $result['matched'] &&
            $metadata['unmatched_internal'] ===
            $result['unmatched_internal'] &&
            $metadata['unmatched_bank'] ===
            $result['unmatched_bank'] &&
            $metadata['total_match_records'] ===
            $expectedRecords,
        'Audit result counts are correct'
    );

    // Periksa event STARTED dengan attempt_id sama.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM audit_logs
        WHERE id > :last_id
          AND action = 'RECONCILIATION_STARTED'
          AND user_id = :user_id
          AND JSON_UNQUOTE(
              JSON_EXTRACT(details, '$.attempt_id')
          ) = :attempt_id
    ");

    $stmt->execute([
        'last_id' => $lastAuditId,
        'user_id' => $userId,
        'attempt_id' => $metadata['attempt_id']
    ]);

    checkReconAudit(
        (int) $stmt->fetchColumn() === 1,
        'STARTED and COMPLETED events correlated'
    );

    // Periksa jumlah match record aktual.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_records,
            COALESCE(SUM(
                match_status = 'MATCHED'
            ), 0) AS matched_count,
            COALESCE(SUM(
                match_status = 'UNMATCHED'
            ), 0) AS unmatched_count
        FROM reconciliation_matches
        WHERE run_id = :run_id
    ");

    $stmt->execute([
        'run_id' => $runId
    ]);

    $actual = $stmt->fetch(PDO::FETCH_ASSOC);

    checkReconAudit(
        (int) $actual['total_records'] ===
            $expectedRecords &&
            (int) $actual['matched_count'] ===
            $result['matched'] &&
            (int) $actual['unmatched_count'] ===
            $result['unmatched_internal'] +
            $result['unmatched_bank'],
        'Database match records are consistent'
    );

    // =====================================
    // TEST 2 - FAILED RECONCILIATION
    // =====================================

    echo PHP_EOL;
    echo "TEST 2 - Failed Reconciliation";
    echo PHP_EOL;

    $runsBeforeFailure = countReconRows(
        $pdo,
        'reconciliation_runs'
    );

    $matchesBeforeFailure = countReconRows(
        $pdo,
        'reconciliation_matches'
    );

    $lastFailureAuditId = (string) $pdo->query("
        SELECT COALESCE(MAX(id), 0)
        FROM audit_logs
    ")->fetchColumn();

    $failed = false;

    try {

        MatchingService::runReconciliation(
            $invalidAccountId,
            $userId,
            $periodStart,
            $periodEnd,
            $dateTolerance
        );
    } catch (RuntimeException $e) {

        if (
            $e->getMessage() !==
            'Rekening tidak ditemukan atau tidak aktif.'
        ) {
            throw $e;
        }

        $failed = true;

        echo '[INFO] Expected account error received';
        echo PHP_EOL;
    }

    checkReconAudit(
        $failed,
        'Invalid account reconciliation rejected'
    );

    checkReconAudit(
        countReconRows(
            $pdo,
            'reconciliation_runs'
        ) === $runsBeforeFailure,
        'No reconciliation run created on failure'
    );

    checkReconAudit(
        countReconRows(
            $pdo,
            'reconciliation_matches'
        ) === $matchesBeforeFailure,
        'No match records created on failure'
    );

    $stmt = $pdo->prepare("
        SELECT
            action,
            user_id,
            entity_id,
            details
        FROM audit_logs
        WHERE id > :last_id
          AND user_id = :user_id
          AND action IN (
              'RECONCILIATION_STARTED',
              'RECONCILIATION_COMPLETED',
              'RECONCILIATION_FAILED'
          )
          AND JSON_EXTRACT(
              details, '$.account_id'
          ) = :account_id
        ORDER BY id ASC
    ");

    $stmt->execute([
        'last_id' => $lastFailureAuditId,
        'user_id' => $userId,
        'account_id' => $invalidAccountId
    ]);

    $failureEvents = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    checkReconAudit(
        count($failureEvents) === 2 &&
            $failureEvents[0]['action'] ===
            'RECONCILIATION_STARTED' &&
            $failureEvents[1]['action'] ===
            'RECONCILIATION_FAILED',
        'STARTED and FAILED events recorded'
    );

    $startedMeta = json_decode(
        $failureEvents[0]['details'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $failedMeta = json_decode(
        $failureEvents[1]['details'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    checkReconAudit(
        $failedMeta['status'] === 'FAILED' &&
            $failedMeta['failure_phase'] ===
            'ACCOUNT_VALIDATION' &&
            $failedMeta['attempt_id'] ===
            $startedMeta['attempt_id'] &&
            $failureEvents[1]['entity_id'] === null,
        'Failure audit metadata is correct'
    );

    // =====================================
    // TEST 3 - SOURCE DATA PRESERVATION
    // =====================================

    echo PHP_EOL;
    echo "TEST 3 - Source Data Preservation";
    echo PHP_EOL;

    checkReconAudit(
        countReconRows(
            $pdo,
            'internal_transactions'
        ) === $beforeInternal,
        'Internal transaction count preserved'
    );

    checkReconAudit(
        countReconRows(
            $pdo,
            'bank_statements'
        ) === $beforeBank,
        'Bank statement count preserved'
    );

    // =====================================
    // FINAL SUMMARY
    // =====================================

    echo PHP_EOL;
    echo "DATABASE SUMMARY" . PHP_EOL;

    echo "Runs before: " .
        $beforeRuns . PHP_EOL;

    echo "Runs after: " .
        countReconRows(
            $pdo,
            'reconciliation_runs'
        ) . PHP_EOL;

    echo "Matches before: " .
        $beforeMatches . PHP_EOL;

    echo "Matches after: " .
        countReconRows(
            $pdo,
            'reconciliation_matches'
        ) . PHP_EOL;

    echo "Audit logs before: " .
        $beforeAudit . PHP_EOL;

    echo "Audit logs after: " .
        countReconRows(
            $pdo,
            'audit_logs'
        ) . PHP_EOL;

    echo PHP_EOL;
    echo "========================================" . PHP_EOL;
    echo " ALL RECONCILIATION AUDIT TESTS PASSED" . PHP_EOL;
    echo "========================================" . PHP_EOL;

    exit(0);
} catch (Throwable $e) {

    echo PHP_EOL;

    echo "[FAIL] " .
        $e->getMessage() .
        PHP_EOL;

    exit(1);
}
