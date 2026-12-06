<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/services/ReportService.php';

function checkResult(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo "[PASS] " . $message . PHP_EOL;
}

function containsRun(array $runs, int $runId): bool
{
    foreach ($runs as $run) {
        if ((int) $run['id'] === $runId) {
            return true;
        }
    }

    return false;
}

echo "========================================" . PHP_EOL;
echo " RECONBANK - REPORT SERVICE TEST" . PHP_EOL;
echo "========================================" . PHP_EOL;

try {
    $service = new ReportService();

    echo "[PASS] Database connection" . PHP_EOL;

    // TEST 1: Account List
    echo PHP_EOL . "TEST 1 - Account List" . PHP_EOL;

    $accounts = $service->getAccounts();

    checkResult(
        count($accounts) > 0,
        'Active accounts found'
    );

    checkResult(
        in_array(1, array_map('intval', array_column($accounts, 'id')), true),
        'Account ID 1 found'
    );

    print_r($accounts);

    // TEST 2: All Report Runs
    echo PHP_EOL . "TEST 2 - All Report Runs" . PHP_EOL;

    $runs = $service->getReportRuns();

    checkResult(
        count($runs) > 0,
        'Report runs found'
    );

    checkResult(
        containsRun($runs, 3),
        'Run ID 3 found'
    );

    $targetRun = null;

    foreach ($runs as $run) {
        if ((int) $run['id'] === 3) {
            $targetRun = $run;
            break;
        }
    }

    print_r($targetRun);

    // TEST 3: Account Filter
    echo PHP_EOL . "TEST 3 - Account Filter" . PHP_EOL;

    $accountRuns = $service->getReportRuns([
        'account_id' => 1
    ]);

    checkResult(
        containsRun($accountRuns, 3),
        'Run ID 3 found in account filter'
    );

    foreach ($accountRuns as $run) {
        if ((int) $run['account_id'] !== 1) {
            throw new RuntimeException('Invalid account filter result');
        }
    }

    echo "[PASS] All results belong to Account ID 1" . PHP_EOL;

    // TEST 4: Period Filter
    echo PHP_EOL . "TEST 4 - Period Filter" . PHP_EOL;

    $periodRuns = $service->getReportRuns([
        'date_from' => '2026-11-24',
        'date_to' => '2026-11-24'
    ]);

    checkResult(
        containsRun($periodRuns, 3),
        'Overlapping period includes Run ID 3'
    );

    $outsidePeriod = $service->getReportRuns([
        'date_from' => '2026-11-25',
        'date_to' => '2026-11-30'
    ]);

    checkResult(
        !containsRun($outsidePeriod, 3),
        'Non-overlapping period excludes Run ID 3'
    );

    // TEST 5: Status Filter
    echo PHP_EOL . "TEST 5 - Status Filter" . PHP_EOL;

    $statusRuns = $service->getReportRuns([
        'status' => $targetRun['status']
    ]);

    checkResult(
        containsRun($statusRuns, 3),
        'Run ID 3 found in status filter'
    );

    foreach ($statusRuns as $run) {
        if ($run['status'] !== $targetRun['status']) {
            throw new RuntimeException('Invalid status filter result');
        }
    }

    echo "[PASS] Status filter is correct" . PHP_EOL;

    // TEST 6: Combined Filters
    echo PHP_EOL . "TEST 6 - Combined Filters" . PHP_EOL;

    $combinedRuns = $service->getReportRuns([
        'account_id' => 1,
        'date_from' => '2026-11-23',
        'date_to' => '2026-11-24',
        'status' => $targetRun['status']
    ]);

    checkResult(
        containsRun($combinedRuns, 3),
        'Combined filters include Run ID 3'
    );

    foreach ($combinedRuns as $run) {
        if (
            (int) $run['account_id'] !== 1 ||
            $run['status'] !== $targetRun['status'] ||
            $run['period_end'] < '2026-11-23' ||
            $run['period_start'] > '2026-11-24'
        ) {
            throw new RuntimeException('Invalid combined filter result');
        }
    }

    echo "[PASS] Combined filter results are correct" . PHP_EOL;

    // TEST 7: Report Details
    echo PHP_EOL . "TEST 7 - Report Details" . PHP_EOL;

    $details = $service->getReportDetails(3);

    $matched = 0;
    $unmatched = 0;

    foreach ($details as $detail) {
        if ($detail['match_status'] === 'MATCHED') {
            $matched++;
        }

        if ($detail['match_status'] === 'UNMATCHED') {
            $unmatched++;
        }
    }

    checkResult(
        count($details) === 9,
        'Total detail records = 9'
    );

    checkResult(
        $matched === 1,
        'Matched records = 1'
    );

    checkResult(
        $unmatched === 8,
        'Unmatched records = 8'
    );

    checkResult(
        (int) $targetRun['total_matches'] === count($details) &&
            (int) $targetRun['matched_count'] === $matched &&
            (int) $targetRun['unmatched_count'] === $unmatched,
        'Report summary matches detail records'
    );

    foreach ($details as $detail) {
        if ($detail['match_status'] === 'MATCHED') {
            echo PHP_EOL . "Matched Transaction:" . PHP_EOL;
            print_r($detail);
        }
    }

    echo PHP_EOL . "========================================" . PHP_EOL;
    echo " ALL REPORT SERVICE TESTS PASSED" . PHP_EOL;
    echo "========================================" . PHP_EOL;

    exit(0);
} catch (Throwable $e) {
    echo PHP_EOL . "[FAIL] " . $e->getMessage() . PHP_EOL;

    exit(1);
}
