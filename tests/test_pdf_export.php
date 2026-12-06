<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ .
    '/../app/services/PdfReportExporter.php';

function checkPdfResult(
    bool $condition,
    string $message
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo "[PASS] " . $message . PHP_EOL;
}

function saveTestPdf(
    string $pdf,
    string $label
): string {

    $filePath = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'ReconBank_PDF_Test_'
        . $label
        . '_'
        . date('Ymd_His')
        . '_'
        . bin2hex(random_bytes(4))
        . '.pdf';

    $bytesWritten = file_put_contents(
        $filePath,
        $pdf
    );

    checkPdfResult(
        $bytesWritten === strlen($pdf),
        'PDF successfully saved'
    );

    echo "File path: " . $filePath . PHP_EOL;
    echo "File size: " . $bytesWritten .
        " bytes" . PHP_EOL;

    return $filePath;
}

echo "========================================" . PHP_EOL;
echo " RECONBANK - PDF EXPORT TEST" . PHP_EOL;
echo "========================================" . PHP_EOL;

try {

    $service = new ReportService();

    echo "[PASS] Database connection" . PHP_EOL;

    // TEST 1: Filtered report.
    echo PHP_EOL . "TEST 1 - Filtered Report" . PHP_EOL;

    $filters = [
        'account_id' => '1',
        'date_from' => '2026-11-23',
        'date_to' => '2026-11-24',
        'status' => 'COMPLETED'
    ];

    $runs = $service->getReportRuns($filters);

    checkPdfResult(
        count($runs) > 0,
        'Filtered report data found'
    );

    echo "Total runs: " .
        count($runs) . PHP_EOL;

    $pdf = PdfReportExporter::createPdf(
        $service,
        $runs,
        $filters,
        'CLI Test User'
    );

    checkPdfResult(
        substr($pdf, 0, 5) === '%PDF-',
        'Valid PDF signature'
    );

    checkPdfResult(
        substr(rtrim($pdf), -5) === '%%EOF',
        'Valid PDF EOF marker'
    );

    checkPdfResult(
        strlen($pdf) > 0,
        'PDF contains data'
    );

    saveTestPdf($pdf, 'filtered');

    // TEST 2: Empty report.
    echo PHP_EOL . "TEST 2 - Empty Report" . PHP_EOL;

    $emptyFilters = [
        'account_id' => '1',
        'date_from' => '2099-12-01',
        'date_to' => '2099-12-31',
        'status' => 'COMPLETED'
    ];

    $emptyRuns = $service->getReportRuns(
        $emptyFilters
    );

    checkPdfResult(
        count($emptyRuns) === 0,
        'Empty filter returns no runs'
    );

    $emptyPdf = PdfReportExporter::createPdf(
        $service,
        $emptyRuns,
        $emptyFilters,
        'CLI Test User'
    );

    checkPdfResult(
        substr($emptyPdf, 0, 5) === '%PDF-',
        'Empty report has valid PDF signature'
    );

    checkPdfResult(
        substr(rtrim($emptyPdf), -5) === '%%EOF',
        'Empty report has valid EOF marker'
    );

    saveTestPdf($emptyPdf, 'empty');

    echo PHP_EOL;
    echo "========================================" . PHP_EOL;
    echo " ALL PDF GENERATOR TESTS PASSED" . PHP_EOL;
    echo "========================================" . PHP_EOL;

    exit(0);
} catch (Throwable $e) {

    echo PHP_EOL;
    echo "[FAIL] " .
        $e->getMessage() .
        PHP_EOL;

    exit(1);
}
