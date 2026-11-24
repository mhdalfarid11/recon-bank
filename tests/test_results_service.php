<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/ResultsService.php';

try {
    echo "=== TEST RESULTS SERVICE ===" . PHP_EOL;

    // Test 1: Ringkasan proses
    $summary = ResultsService::getRunSummary();

    echo PHP_EOL . "[TEST 1] Ringkasan proses" . PHP_EOL;
    print_r($summary);

    // Test 2: Daftar proses rekonsiliasi
    $runs = ResultsService::getRuns(100);

    echo PHP_EOL . "[TEST 2] Daftar proses" . PHP_EOL;
    echo "Total proses ditemukan: " . count($runs) . PHP_EOL;

    if (!empty($runs)) {
        print_r($runs[0]);

        // Test 3: Detail proses pertama
        $runId = (int) $runs[0]['id'];
        $details = ResultsService::getRunDetails($runId);

        echo PHP_EOL . "[TEST 3] Detail proses ID: {$runId}" . PHP_EOL;
        echo "Total detail ditemukan: " . count($details) . PHP_EOL;

        if (!empty($details)) {
            print_r($details[0]);
        }
    } else {
        echo "Belum ada proses rekonsiliasi." . PHP_EOL;
    }

    echo PHP_EOL . "=== TEST SELESAI ===" . PHP_EOL;
} catch (Throwable $e) {
    echo "TEST GAGAL: " . $e->getMessage() . PHP_EOL;
}
