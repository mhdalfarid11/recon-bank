<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/services/ExcelReportExporter.php';

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

echo "========================================" . PHP_EOL;
echo " RECONBANK - EXCEL EXPORT TEST" . PHP_EOL;
echo "========================================" . PHP_EOL;

$spreadsheet = null;
$loadedWorkbook = null;

try {
    $service = new ReportService();

    echo "[PASS] Database connection" . PHP_EOL;

    $filters = [
        'account_id' => '1',
        'date_from' => '2026-11-23',
        'date_to' => '2026-11-24',
        'status' => 'COMPLETED'
    ];

    $runs = $service->getReportRuns($filters);

    echo "[PASS] Report data loaded" . PHP_EOL;
    echo "Total runs: " . count($runs) . PHP_EOL;

    $spreadsheet = ExcelReportExporter::createWorkbook(
        $service,
        $runs,
        $filters
    );

    echo "[PASS] Workbook created" . PHP_EOL;

    $filePath = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'ReconBank_Excel_Test_'
        . date('Ymd_His')
        . '_'
        . bin2hex(random_bytes(4))
        . '.xlsx';

    $writer = new Xlsx($spreadsheet);
    $writer->save($filePath);

    echo "[PASS] Workbook saved" . PHP_EOL;

    clearstatcache(true, $filePath);

    echo "File path: " . $filePath . PHP_EOL;
    echo "File size: " . filesize($filePath) . " bytes" . PHP_EOL;

    // Verify XLSX signature.
    $signature = file_get_contents(
        $filePath,
        false,
        null,
        0,
        4
    );

    echo "File signature: "
        . strtoupper(bin2hex($signature))
        . PHP_EOL;

    if ($signature !== "PK\x03\x04") {
        throw new RuntimeException(
            'Invalid XLSX file signature'
        );
    }

    echo "[PASS] Valid XLSX signature" . PHP_EOL;

    // Verify ZIP structure.
    $zip = new ZipArchive();

    $zipResult = $zip->open(
        $filePath,
        ZipArchive::CHECKCONS
    );

    if ($zipResult !== true) {
        throw new RuntimeException(
            'Invalid ZIP archive: ' . $zipResult
        );
    }

    $requiredEntries = [
        '[Content_Types].xml',
        'xl/workbook.xml',
        'xl/worksheets/sheet1.xml',
        'xl/worksheets/sheet2.xml'
    ];

    foreach ($requiredEntries as $entry) {
        if ($zip->locateName($entry) === false) {
            $zip->close();

            throw new RuntimeException(
                'Missing XLSX entry: ' . $entry
            );
        }
    }

    $zip->close();

    echo "[PASS] ZIP structure is valid" . PHP_EOL;

    // Reload workbook.
    $loadedWorkbook = IOFactory::load($filePath);

    if ($loadedWorkbook->getSheetCount() !== 2) {
        throw new RuntimeException(
            'Invalid worksheet count'
        );
    }

    echo "[PASS] Workbook successfully reopened" . PHP_EOL;
    echo "[PASS] Total worksheets = 2" . PHP_EOL;

    foreach ($loadedWorkbook->getSheetNames() as $name) {
        echo "Worksheet: " . $name . PHP_EOL;
    }

    echo PHP_EOL;
    echo "========================================" . PHP_EOL;
    echo " ALL EXCEL GENERATOR TESTS PASSED" . PHP_EOL;
    echo "========================================" . PHP_EOL;
} catch (Throwable $e) {

    echo PHP_EOL;
    echo "[FAIL] " . $e->getMessage() . PHP_EOL;

    exit(1);
} finally {

    if ($spreadsheet !== null) {
        $spreadsheet->disconnectWorksheets();
    }

    if ($loadedWorkbook !== null) {
        $loadedWorkbook->disconnectWorksheets();
    }
}
