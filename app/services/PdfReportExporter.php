<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/ReportService.php';
require_once __DIR__ . '/AuditService.php';

use Dompdf\Dompdf;
use Dompdf\Options;

final class PdfReportExporter
{
    /**
     * Mengamankan output HTML.
     */
    private static function escape($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * Format nominal tanpa konversi float.
     */
    private static function formatAmount($amount): string
    {
        if ($amount === null) {
            return '-';
        }

        $parts = explode('.', (string) $amount, 2);

        $whole = preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            '.',
            $parts[0]
        );

        $decimal = str_pad(
            substr($parts[1] ?? '00', 0, 2),
            2,
            '0'
        );

        return $whole . ',' . $decimal;
    }

    /**
     * Menentukan warna status.
     */
    private static function statusClass(
        string $status
    ): string {
        switch ($status) {
            case 'COMPLETED':
            case 'MATCHED':
            case 'APPROVED':
                return 'status-success';

            case 'PROCESSING':
            case 'PENDING':
                return 'status-warning';

            case 'FAILED':
            case 'UNMATCHED':
            case 'REJECTED':
                return 'status-danger';

            default:
                return 'status-neutral';
        }
    }

    /**
     * Membuat badge status.
     */
    private static function statusBadge($status): string
    {
        return '<span class="' .
            self::statusClass((string) $status) .
            '">' .
            self::escape($status) .
            '</span>';
    }

    /**
     * Membuat blok informasi transaksi.
     */
    private static function transactionHtml(
        array $detail,
        string $side,
        string $currency
    ): string {
        if ($detail[$side . '_date'] === null) {
            return '<span class="muted">Tidak ditemukan</span>';
        }

        return
            '<strong>' .
            self::escape(
                $detail[$side . '_reference'] ?: '-'
            ) .
            '</strong><br>' .

            self::escape(
                $detail[$side . '_date']
            ) .
            '<br>' .

            self::escape(
                $detail[$side . '_description']
            ) .
            '<br>' .

            '<strong>' .
            self::escape($currency) . ' ' .
            self::escape(
                self::formatAmount(
                    $detail[$side . '_amount']
                )
            ) .
            '</strong><br>' .

            self::escape(
                $detail[$side . '_direction']
            );
    }

    /**
     * Membuat HTML laporan PDF.
     */
    private static function buildHtml(
        ReportService $service,
        array $runs,
        array $filters,
        string $exportedBy
    ): string {

        $totalRuns = count($runs);
        $totalCompleted = 0;
        $totalInternal = 0;
        $totalBank = 0;
        $totalMatched = 0;
        $totalUnmatched = 0;

        foreach ($runs as $run) {
            $totalInternal += (int) $run['total_internal'];
            $totalBank += (int) $run['total_bank'];
            $totalMatched += (int) $run['matched_count'];
            $totalUnmatched += (int) $run['unmatched_count'];

            if ($run['status'] === 'COMPLETED') {
                $totalCompleted++;
            }
        }

        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">

<style>
    @page {
        margin: 32px 36px 48px 36px;
    }

    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 10px;
        color: #1f2937;
        line-height: 1.5;
    }

    h1, h2, h3, p {
        margin: 0;
    }

    .brand {
        font-size: 25px;
        font-weight: bold;
        color: #18354f;
        letter-spacing: 2px;
    }

    .brand-subtitle {
        font-size: 9px;
        color: #64748b;
        letter-spacing: 1px;
    }

    .brand-line {
        border-bottom: 3px solid #18354f;
        margin: 12px 0 20px;
    }

    .report-title {
        font-size: 20px;
        color: #18354f;
    }

    .section-title {
        font-size: 15px;
        color: #18354f;
        margin: 18px 0 10px;
    }

    .muted {
        color: #64748b;
    }

    .metadata {
        width: 100%;
        margin: 12px 0 16px;
        border-collapse: collapse;
    }

    .metadata td {
        padding: 5px 8px;
        border-bottom: 1px solid #e2e8f0;
    }

    .metadata-label {
        width: 16%;
        font-weight: bold;
        color: #475569;
    }

    .summary {
        width: 100%;
        border-collapse: separate;
        border-spacing: 4px;
        margin: 12px 0 18px;
    }

    .summary td {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        padding: 10px;
        width: 16.66%;
    }

    .summary-label {
        font-size: 9px;
        color: #64748b;
    }

    .summary-value {
        font-size: 22px;
        font-weight: bold;
        color: #18354f;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        margin: 10px 0 18px;
    }

    .data-table th {
        background: #245a81;
        color: #ffffff;
        text-align: left;
        padding: 8px 6px;
        border: 1px solid #245a81;
        font-size: 9px;
    }

    .data-table td {
        border: 1px solid #dbe3eb;
        padding: 8px 6px;
        vertical-align: top;
        word-wrap: break-word;
    }

    .data-table tr:nth-child(even) td {
        background: #f8fafc;
    }

    thead {
        display: table-header-group;
    }

    tr {
        page-break-inside: avoid;
    }

    .status-success {
        color: #166534;
        font-weight: bold;
    }

    .status-warning {
        color: #a16207;
        font-weight: bold;
    }

    .status-danger {
        color: #b91c1c;
        font-weight: bold;
    }

    .status-neutral {
        color: #475569;
    }

    .number {
        text-align: center;
    }

    .note {
        background: #f1f5f9;
        border-left: 3px solid #245a81;
        padding: 10px;
        margin-top: 15px;
        font-size: 9px;
    }

    .empty {
        text-align: center;
        padding: 20px;
        color: #64748b;
        border: 1px solid #dbe3eb;
    }

    .detail-section {
        page-break-before: always;
    }

    .detail-meta {
        background: #f1f5f9;
        padding: 12px;
        margin: 10px 0 16px;
    }
</style>

</head>
<body>

<div class="brand">RECONBANK</div>

<div class="brand-subtitle">
    BANK RECONCILIATION MANAGEMENT SYSTEM
</div>

<div class="brand-line"></div>

<h1 class="report-title">
    Laporan Rekonsiliasi Bank
</h1>

<p class="muted">
    Ringkasan dan detail hasil rekonsiliasi transaksi.
</p>
HTML;

        // Informasi filter dan pengguna export.
        $metadata = [
            'Waktu Export' => date('Y-m-d H:i:s'),
            'Diekspor Oleh' => $exportedBy,
            'Filter Account ID' => ($filters['account_id'] ?? '') ?: 'Semua Rekening',
            'Tanggal Mulai' => ($filters['date_from'] ?? '') ?: 'Semua Tanggal',
            'Tanggal Akhir' => ($filters['date_to'] ?? '') ?: 'Semua Tanggal',
            'Status' => ($filters['status'] ?? '') ?: 'Semua Status'
        ];

        $html .= '<table class="metadata">';

        foreach ($metadata as $label => $value) {
            $html .=
                '<tr>' .
                '<td class="metadata-label">' .
                self::escape($label) .
                '</td><td>' .
                self::escape($value) .
                '</td></tr>';
        }

        $html .= '</table>';

        // Summary cards.
        $summary = [
            'Total Proses' => $totalRuns,
            'Proses Selesai' => $totalCompleted,
            'Internal' => $totalInternal,
            'Bank' => $totalBank,
            'Matched' => $totalMatched,
            'Unmatched' => $totalUnmatched
        ];

        $html .= '<table class="summary"><tr>';

        foreach ($summary as $label => $value) {
            $html .=
                '<td>' .
                '<div class="summary-label">' .
                self::escape($label) .
                '</div>' .
                '<div class="summary-value">' .
                number_format($value, 0, ',', '.') .
                '</div></td>';
        }

        $html .= '</tr></table>';

        $html .=
            '<h2 class="section-title">' .
            'Ringkasan Rekonsiliasi' .
            '</h2>';

        if (empty($runs)) {

            $html .=
                '<div class="empty">' .
                'Tidak ditemukan laporan sesuai filter.' .
                '</div>';
        } else {

            $html .= <<<'HTML'
<table class="data-table">
<thead>
<tr>
    <th style="width:6%">Run ID</th>
    <th style="width:23%">Rekening</th>
    <th style="width:20%">Periode</th>
    <th style="width:9%">Internal</th>
    <th style="width:9%">Bank</th>
    <th style="width:10%">Matched</th>
    <th style="width:11%">Unmatched</th>
    <th style="width:12%">Status</th>
</tr>
</thead>
<tbody>
HTML;

            foreach ($runs as $run) {

                $html .=
                    '<tr>' .

                    '<td>#' .
                    self::escape($run['id']) .
                    '</td>' .

                    '<td><strong>' .
                    self::escape($run['account_name']) .
                    '</strong><br>' .
                    self::escape($run['account_number']) .
                    '<br>' .
                    self::escape($run['currency_code']) .
                    '</td>' .

                    '<td>' .
                    self::escape($run['period_start']) .
                    '<br>s.d. ' .
                    self::escape($run['period_end']) .
                    '</td>' .

                    '<td class="number">' .
                    (int) $run['total_internal'] .
                    '</td>' .

                    '<td class="number">' .
                    (int) $run['total_bank'] .
                    '</td>' .

                    '<td class="number status-success">' .
                    (int) $run['matched_count'] .
                    '</td>' .

                    '<td class="number status-danger">' .
                    (int) $run['unmatched_count'] .
                    '</td>' .

                    '<td>' .
                    self::statusBadge($run['status']) .
                    '</td>' .

                    '</tr>';
            }

            $html .= '</tbody></table>';
        }

        $html .=
            '<div class="note">' .
            '<strong>Catatan:</strong> Ringkasan merupakan ' .
            'akumulasi record dari seluruh proses yang sesuai ' .
            'filter, bukan jumlah transaksi unik lintas proses. ' .
            'Filter tanggal menggunakan irisan periode. ' .
            'Laporan menggunakan data simulasi ReconBank.' .
            '</div>';

        // Detail setiap reconciliation run.
        foreach ($runs as $run) {

            $runId = (int) $run['id'];

            $details = $service->getReportDetails($runId);

            $currency = (string) $run['currency_code'];

            $html .=
                '<div class="detail-section">' .

                '<h2 class="report-title">' .
                'Detail Rekonsiliasi #' .
                self::escape($run['id']) .
                '</h2>' .

                '<div class="detail-meta">' .

                '<strong>Rekening:</strong> ' .
                self::escape($run['account_name']) .
                ' - ' .
                self::escape($run['account_number']) .
                '<br>' .

                '<strong>Periode:</strong> ' .
                self::escape($run['period_start']) .
                ' s.d. ' .
                self::escape($run['period_end']) .
                '<br>' .

                '<strong>Pelaksana:</strong> ' .
                self::escape($run['full_name']) .
                '<br>' .

                '<strong>Waktu Eksekusi:</strong> ' .
                self::escape($run['executed_at']) .
                '<br>' .

                '<strong>Toleransi Tanggal:</strong> ' .
                (int) $run['date_tolerance'] .
                ' hari<br>' .

                '<strong>Status:</strong> ' .
                self::statusBadge($run['status']) .
                '<br>' .

                '<strong>Total Detail:</strong> ' .
                count($details) .

                '</div>';

            if (empty($details)) {

                $html .=
                    '<div class="empty">' .
                    'Belum ada detail pencocokan.' .
                    '</div></div>';

                continue;
            }

            $html .= <<<'HTML'
<table class="data-table">
<thead>
<tr>
    <th style="width:6%">ID</th>
    <th style="width:25%">Transaksi Internal</th>
    <th style="width:25%">Mutasi Bank</th>
    <th style="width:13%">Metode</th>
    <th style="width:12%">Hasil</th>
    <th style="width:19%">Pemeriksaan</th>
</tr>
</thead>
<tbody>
HTML;

            foreach ($details as $detail) {

                $html .=
                    '<tr>' .

                    '<td>#' .
                    self::escape($detail['id']) .
                    '</td>' .

                    '<td>' .
                    self::transactionHtml(
                        $detail,
                        'internal',
                        $currency
                    ) .
                    '</td>' .

                    '<td>' .
                    self::transactionHtml(
                        $detail,
                        'bank',
                        $currency
                    ) .
                    '</td>' .

                    '<td>' .
                    self::escape($detail['match_method']);

                if ($detail['confidence_score'] !== null) {
                    $html .=
                        '<br><span class="muted">' .
                        'Confidence: ' .
                        self::escape(
                            $detail['confidence_score']
                        ) .
                        '%</span>';
                }

                $html .=
                    '</td><td>' .
                    self::statusBadge(
                        $detail['match_status']
                    ) .
                    '</td><td>' .
                    self::statusBadge(
                        $detail['review_status']
                    );

                if (!empty($detail['review_reason'])) {
                    $html .=
                        '<br>' .
                        self::escape(
                            $detail['review_reason']
                        );
                }

                $html .= '</td></tr>';
            }

            $html .= '</tbody></table></div>';
        }

        $html .= '</body></html>';

        return $html;
    }

    /**
     * Generate PDF binary.
     */
    public static function createPdf(
        ReportService $service,
        array $runs,
        array $filters,
        string $exportedBy
    ): string {

        $options = new Options();

        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);

        $dompdf = new Dompdf($options);

        $html = self::buildHtml(
            $service,
            $runs,
            $filters,
            $exportedBy
        );

        $dompdf->loadHtml($html, 'UTF-8');

        $dompdf->setPaper('A4', 'landscape');

        $dompdf->render();

        // Footer dan nomor halaman.
        $canvas = $dompdf->getCanvas();

        $font = $dompdf->getFontMetrics()
            ->getFont('DejaVu Sans', 'normal');

        $canvas->page_text(
            27,
            $canvas->get_height() - 25,
            'ReconBank | Data Simulasi',
            $font,
            8,
            [0.35, 0.40, 0.47]
        );

        $canvas->page_text(
            $canvas->get_width() - 125,
            $canvas->get_height() - 25,
            'Halaman {PAGE_NUM} / {PAGE_COUNT}',
            $font,
            8,
            [0.35, 0.40, 0.47]
        );

        $pdf = $dompdf->output();

        if (
            !is_string($pdf) ||
            substr($pdf, 0, 5) !== '%PDF-' ||
            substr(rtrim($pdf), -5) !== '%%EOF'
        ) {
            throw new RuntimeException(
                'PDF yang dihasilkan tidak valid.'
            );
        }

        return $pdf;
    }

    /**
     * Download PDF ke browser.
     */
    public static function download(
        ReportService $service,
        array $runs,
        array $filters,
        string $exportedBy,
        int $userId
    ): void {

        if (headers_sent($file, $line)) {
            throw new RuntimeException(
                'HTTP headers sudah dikirim dari ' .
                    $file . ':' . $line
            );
        }

        $pdf = self::createPdf(
            $service,
            $runs,
            $filters,
            $exportedBy
        );

        // Mencegah kontaminasi binary seperti pada XLSX.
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
                    'ReconBank PDF Export: discarded ' .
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

        if (headers_sent($file, $line)) {
            throw new RuntimeException(
                'HTTP headers sudah dikirim dari ' .
                    $file . ':' . $line
            );
        }


        // =========================================
        // PDF EXPORT AUDIT TRAIL
        // =========================================

        if (!ob_start()) {
            throw new RuntimeException(
                'Gagal menyiapkan output buffer audit.'
            );
        }

        try {
            AuditService::log(
                Database::connect(),
                $userId,
                'EXPORT_PDF',
                'REPORT',
                null,
                [
                    'module' => 'REPORTING',
                    'status' => 'SUCCESS',
                    'format' => 'PDF',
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
                    'file_size_bytes' => strlen($pdf)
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
            date('Ymd_His') . '.pdf';

        header('Content-Type: application/pdf');

        header(
            'Content-Disposition: attachment; filename="' .
                $filename . '"'
        );

        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        echo $pdf;
    }
}
