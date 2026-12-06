<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/ReportService.php';
require_once __DIR__ . '/AuditService.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ExcelReportExporter
{
    /**
     * Menulis data dengan tipe cell yang eksplisit.
     */
    private static function writeRow(
        Worksheet $sheet,
        int $row,
        array $values
    ): void {
        foreach (array_values($values) as $index => $value) {

            $column = Coordinate::stringFromColumnIndex(
                $index + 1
            );

            $cell = $column . $row;

            if (is_int($value)) {
                $sheet->setCellValueExplicit(
                    $cell,
                    $value,
                    DataType::TYPE_NUMERIC
                );
            } else {
                $sheet->setCellValueExplicit(
                    $cell,
                    (string) ($value ?? ''),
                    DataType::TYPE_STRING
                );
            }
        }
    }

    /**
     * Styling judul worksheet.
     */
    private static function styleTitle(
        Worksheet $sheet,
        string $lastColumn
    ): void {
        $range = 'A1:' . $lastColumn . '1';

        $sheet->mergeCells($range);

        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 18,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '18354F']
            ]
        ]);

        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->setShowGridlines(false);
    }

    /**
     * Styling header dan tabel.
     */
    private static function styleTable(
        Worksheet $sheet,
        int $headerRow,
        int $lastRow,
        array $widths
    ): void {
        $lastColumn = Coordinate::stringFromColumnIndex(
            count($widths)
        );

        $headerRange =
            'A' . $headerRow . ':' .
            $lastColumn . $headerRow;

        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '245A81']
            ]
        ]);

        $sheet->getRowDimension($headerRow)
            ->setRowHeight(24);

        foreach ($widths as $index => $width) {
            $column = Coordinate::stringFromColumnIndex(
                $index + 1
            );

            $sheet->getColumnDimension($column)
                ->setWidth($width);
        }

        $sheet->freezePane('A' . ($headerRow + 1));

        if ($lastRow > $headerRow) {
            $sheet->setAutoFilter(
                'A' . $headerRow . ':' .
                    $lastColumn . $lastRow
            );
        }
    }

    /**
     * Membuat worksheet ringkasan laporan.
     */
    private static function buildSummary(
        Worksheet $sheet,
        array $runs,
        array $filters
    ): void {
        $sheet->setTitle('Ringkasan');

        self::writeRow($sheet, 1, [
            'RECONBANK - LAPORAN REKONSILIASI'
        ]);

        self::styleTitle($sheet, 'O');

        self::writeRow($sheet, 2, [
            'Waktu Export',
            date('Y-m-d H:i:s')
        ]);

        self::writeRow($sheet, 3, [
            'Filter Account ID',
            ($filters['account_id'] ?? '') ?: 'Semua Rekening'
        ]);

        self::writeRow($sheet, 4, [
            'Filter Tanggal Mulai',
            ($filters['date_from'] ?? '') ?: 'Semua Tanggal'
        ]);

        self::writeRow($sheet, 5, [
            'Filter Tanggal Akhir',
            ($filters['date_to'] ?? '') ?: 'Semua Tanggal'
        ]);

        self::writeRow($sheet, 6, [
            'Filter Status',
            ($filters['status'] ?? '') ?: 'Semua Status'
        ]);

        self::writeRow($sheet, 7, [
            'Total Laporan',
            count($runs)
        ]);

        $sheet->getStyle('A2:A7')
            ->getFont()->setBold(true);

        // Header tabel.
        self::writeRow($sheet, 8, [
            'Run ID',
            'Nama Rekening',
            'Nomor Rekening',
            'Mata Uang',
            'Periode Mulai',
            'Periode Akhir',
            'Status',
            'Total Internal',
            'Total Bank',
            'Matched',
            'Unmatched',
            'Total Record',
            'Pelaksana',
            'Waktu Eksekusi',
            'Waktu Selesai'
        ]);

        $row = 9;

        foreach ($runs as $run) {
            self::writeRow($sheet, $row, [
                (string) $run['id'],
                $run['account_name'],
                $run['account_number'],
                $run['currency_code'],
                $run['period_start'],
                $run['period_end'],
                $run['status'],
                (int) $run['total_internal'],
                (int) $run['total_bank'],
                (int) $run['matched_count'],
                (int) $run['unmatched_count'],
                (int) $run['total_matches'],
                $run['full_name'],
                $run['executed_at'],
                $run['completed_at']
            ]);

            $row++;
        }

        self::styleTable($sheet, 8, $row - 1, [
            24,
            32,
            25,
            14,
            18,
            18,
            18,
            18,
            16,
            14,
            16,
            18,
            28,
            24,
            24
        ]);
    }

    /**
     * Membuat worksheet detail transaksi.
     */
    private static function buildDetails(
        Worksheet $sheet,
        ReportService $service,
        array $runs
    ): void {
        $sheet->setTitle('Detail Transaksi');

        self::writeRow($sheet, 1, [
            'RECONBANK - DETAIL REKONSILIASI'
        ]);

        self::styleTitle($sheet, 'R');

        $sheet->mergeCells('A2:R2');

        self::writeRow($sheet, 2, [
            'Nominal disimpan sebagai teks desimal untuk menjaga presisi.'
        ]);

        self::writeRow($sheet, 4, [
            'Run ID',
            'Match ID',
            'Mata Uang',

            'Internal Date',
            'Internal Reference',
            'Internal Description',
            'Internal Amount',
            'Internal Direction',

            'Bank Date',
            'Bank Reference',
            'Bank Description',
            'Bank Amount',
            'Bank Direction',

            'Match Method',
            'Match Status',
            'Confidence Score',
            'Review Status',
            'Review Reason'
        ]);

        $row = 5;

        foreach ($runs as $run) {

            $details = $service->getReportDetails(
                (int) $run['id']
            );

            foreach ($details as $detail) {

                self::writeRow($sheet, $row, [
                    (string) $run['id'],
                    (string) $detail['id'],
                    $run['currency_code'],

                    $detail['internal_date'],
                    $detail['internal_reference'],
                    $detail['internal_description'],
                    $detail['internal_amount'],
                    $detail['internal_direction'],

                    $detail['bank_date'],
                    $detail['bank_reference'],
                    $detail['bank_description'],
                    $detail['bank_amount'],
                    $detail['bank_direction'],

                    $detail['match_method'],
                    $detail['match_status'],
                    $detail['confidence_score'],
                    $detail['review_status'],
                    $detail['review_reason']
                ]);

                $row++;
            }
        }

        self::styleTable($sheet, 4, $row - 1, [
            14,
            14,
            14,
            18,
            24,
            42,
            26,
            20,
            18,
            24,
            42,
            26,
            20,
            20,
            20,
            20,
            22,
            48
        ]);
    }

    /**
     * Menghasilkan workbook laporan.
     */
    public static function createWorkbook(
        ReportService $service,
        array $runs,
        array $filters
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet();

        $spreadsheet->getProperties()
            ->setCreator('ReconBank')
            ->setTitle('ReconBank Reconciliation Report')
            ->setSubject('Bank Reconciliation')
            ->setDescription(
                'Laporan hasil rekonsiliasi transaksi.'
            );

        self::buildSummary(
            $spreadsheet->getActiveSheet(),
            $runs,
            $filters
        );

        self::buildDetails(
            $spreadsheet->createSheet(),
            $service,
            $runs
        );

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }


    /**
     * Mengunduh workbook sebagai file XLSX.
     */
    public static function download(
        ReportService $service,
        array $runs,
        array $filters,
        int $userId
    ): void {
        if (headers_sent($file, $line)) {
            throw new RuntimeException(
                'HTTP headers sudah dikirim dari ' .
                    $file . ':' . $line
            );
        }

        $tempFile = tempnam(
            sys_get_temp_dir(),
            'reconbank_'
        );

        if ($tempFile === false) {
            throw new RuntimeException(
                'Gagal membuat file sementara.'
            );
        }

        $spreadsheet = null;

        try {
            // Generate workbook.
            $spreadsheet = self::createWorkbook(
                $service,
                $runs,
                $filters
            );

            // Simpan workbook ke temporary file.
            $writer = new Xlsx($spreadsheet);
            $writer->save($tempFile);

            clearstatcache(true, $tempFile);

            if (!is_readable($tempFile)) {
                throw new RuntimeException(
                    'File laporan tidak dapat dibaca.'
                );
            }

            // Validasi signature XLSX.
            $signature = file_get_contents(
                $tempFile,
                false,
                null,
                0,
                4
            );

            if ($signature !== "PK\x03\x04") {
                throw new RuntimeException(
                    'File XLSX yang dihasilkan tidak valid.'
                );
            }

            $fileSize = filesize($tempFile);

            if ($fileSize === false || $fileSize <= 0) {
                throw new RuntimeException(
                    'Ukuran file laporan tidak valid.'
                );
            }

            /*
         * IMPORTANT:
         * Bersihkan seluruh output buffer agar
         * whitespace, CRLF, BOM, dan output lain
         * tidak ikut masuk ke file XLSX.
         */
            while (ob_get_level() > 0) {

                $bufferStatus = ob_get_status();

                if (
                    ($bufferStatus['flags'] &
                        PHP_OUTPUT_HANDLER_REMOVABLE) === 0
                ) {
                    throw new RuntimeException(
                        'Output buffer tidak dapat dibersihkan.'
                    );
                }

                $bufferLength = ob_get_length();

                if (
                    $bufferLength !== false &&
                    $bufferLength > 0
                ) {

                    error_log(
                        'ReconBank Excel Export: discarded ' .
                            $bufferLength .
                            ' bytes from output buffer.'
                    );
                }

                if (!ob_end_clean()) {
                    throw new RuntimeException(
                        'Gagal membersihkan output buffer.'
                    );
                }
            }

            // Pastikan belum ada output yang terkirim.
            if (headers_sent($file, $line)) {
                throw new RuntimeException(
                    'HTTP headers sudah dikirim dari ' .
                        $file . ':' . $line
                );
            }


            // =========================================
            // EXCEL EXPORT AUDIT TRAIL
            // =========================================

            // Cegah output dari proses audit mencemari
            // binary XLSX yang akan dikirim.
            if (!ob_start()) {
                throw new RuntimeException(
                    'Gagal menyiapkan output buffer audit.'
                );
            }

            try {
                AuditService::log(
                    Database::connect(),
                    $userId,
                    'EXPORT_EXCEL',
                    'REPORT',
                    null,
                    [
                        'module' => 'REPORTING',
                        'status' => 'SUCCESS',
                        'format' => 'XLSX',
                        'delivery_status' => 'READY',
                        'filters' => [
                            'account_id' =>
                            !empty($filters['account_id'])
                                ? (int) $filters['account_id']
                                : null,

                            'date_from' => ($filters['date_from'] ?? '') ?: null,

                            'date_to' => ($filters['date_to'] ?? '') ?: null,

                            'status' => ($filters['status'] ?? '') ?: null
                        ],
                        'total_runs' => count($runs),
                        'file_size_bytes' => $fileSize
                    ]
                );
            } finally {
                ob_end_clean();
            }

            if (headers_sent($file, $line)) {
                throw new RuntimeException(
                    'HTTP headers sudah dikirim dari ' .
                        $file . ':' . $line
                );
            }


            $filename = 'ReconBank_Report_' .
                date('Ymd_His') . '.xlsx';

            // HTTP response headers.
            header(
                'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );

            header(
                'Content-Disposition: attachment; filename="' .
                    $filename . '"'
            );

            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');

            // Kirim file binary ke browser.
            $bytesSent = readfile($tempFile);

            if (
                $bytesSent === false ||
                $bytesSent !== $fileSize
            ) {

                error_log(
                    'ReconBank Excel Export: incomplete download.'
                );
            }
        } finally {

            if ($spreadsheet !== null) {
                $spreadsheet->disconnectWorksheets();
            }

            if (is_file($tempFile)) {
                unlink($tempFile);
            }
        }
    }
}
