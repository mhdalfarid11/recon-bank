<?php

declare(strict_types=1);

// Escape output HTML.
$reportEscape = static function ($value): string {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

// Format nominal tanpa konversi float.
$reportFormatAmount = static function ($amount): string {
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
};

// Status badge.
$reportStatusClass = static function (string $status): string {
    switch ($status) {
        case 'COMPLETED':
        case 'MATCHED':
        case 'APPROVED':
            return 'rb-status-success';

        case 'PROCESSING':
        case 'PENDING':
            return 'rb-status-pending';

        case 'FAILED':
        case 'UNMATCHED':
        case 'REJECTED':
            return 'rb-status-danger';

        default:
            return 'rb-status-neutral';
    }
};

$reportRuns = isset($reportRuns) && is_array($reportRuns) ? $reportRuns : [];
$reportFilters = isset($reportFilters) && is_array($reportFilters)
    ? array_merge(
        [
            'account_id' => '',
            'status' => '',
            'date_from' => '',
            'date_to' => ''
        ],
        $reportFilters
    )
    : [
        'account_id' => '',
        'status' => '',
        'date_from' => '',
        'date_to' => ''
    ];
$reportAccounts = isset($reportAccounts) && is_array($reportAccounts)
    ? $reportAccounts
    : [];
$reportAllowedStatuses = isset($reportAllowedStatuses) && is_array($reportAllowedStatuses)
    ? $reportAllowedStatuses
    : [];
$reportError = isset($reportError) ? $reportError : null;
$reportSelectedRun = isset($reportSelectedRun) && is_array($reportSelectedRun)
    ? $reportSelectedRun
    : null;
$reportDetails = isset($reportDetails) && is_array($reportDetails)
    ? $reportDetails
    : [];

$reportTotalRuns = count($reportRuns);
$reportTotalMatched = 0;
$reportTotalUnmatched = 0;
$reportTotalCompleted = 0;

foreach ($reportRuns as $run) {
    $reportTotalMatched += (int) $run['matched_count'];
    $reportTotalUnmatched += (int) $run['unmatched_count'];

    if ($run['status'] === 'COMPLETED') {
        $reportTotalCompleted++;
    }
}

$reportQuery = array_merge(
    ['view' => 'reports'],
    array_filter(
        $reportFilters,
        static function ($value): bool {
            return $value !== '';
        }
    )
);

?>

<div class="rb-results-page rb-reports-page">

    <!-- PAGE HEADING -->
    <div class="rb-results-heading">
        <div>
            <h2>Export Laporan</h2>
            <p>
                Kelola laporan hasil rekonsiliasi berdasarkan
                rekening, periode, dan status proses.
            </p>
        </div>
    </div>

    <!-- REPORT FILTER -->
    <div class="rb-results-panel">

        <div class="rb-results-panel-header">
            <div>
                <h3>Filter Laporan</h3>
                <p>Tentukan kriteria laporan yang ingin ditampilkan.</p>
            </div>
        </div>

        <form method="GET"
            action="dashboard.php"
            class="rb-report-filter">

            <input type="hidden" name="view" value="reports">

            <div class="rb-report-filter-grid">

                <div class="rb-report-field">
                    <label for="reportAccount">Rekening</label>

                    <select name="account_id" id="reportAccount">
                        <option value="">Semua Rekening</option>

                        <?php foreach ($reportAccounts as $account): ?>
                            <option
                                value="<?= $reportEscape($account['id']) ?>"
                                <?= $reportFilters['account_id'] ===
                                    (string) $account['id']
                                    ? 'selected' : '' ?>>

                                <?= $reportEscape($account['account_name']) ?>
                                -
                                <?= $reportEscape($account['account_number']) ?>

                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="rb-report-field">
                    <label for="reportStatus">Status</label>

                    <select name="status" id="reportStatus">
                        <option value="">Semua Status</option>

                        <?php foreach ($reportAllowedStatuses as $status): ?>
                            <option
                                value="<?= $reportEscape($status) ?>"
                                <?= $reportFilters['status'] === $status
                                    ? 'selected' : '' ?>>

                                <?= $reportEscape($status) ?>

                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="rb-report-field">
                    <label for="reportDateFrom">Tanggal Mulai</label>

                    <input type="date"
                        id="reportDateFrom"
                        name="date_from"
                        value="<?= $reportEscape(
                                    $reportFilters['date_from']
                                ) ?>">
                </div>

                <div class="rb-report-field">
                    <label for="reportDateTo">Tanggal Akhir</label>

                    <input type="date"
                        id="reportDateTo"
                        name="date_to"
                        value="<?= $reportEscape(
                                    $reportFilters['date_to']
                                ) ?>">
                </div>

            </div>

            <div class="rb-report-actions">

                <button type="submit" class="primary-button">
                    Terapkan Filter
                </button>

                <a href="dashboard.php?view=reports"
                    class="rb-results-detail-button">
                    Reset Filter
                </a>

            </div>

        </form>

    </div>

    <?php if ($reportError !== null): ?>

        <div class="rb-results-alert" role="alert">
            <?= $reportEscape($reportError) ?>
        </div>

    <?php else: ?>

        <!-- SUMMARY CARDS -->
        <div class="rb-results-summary">

            <?php
            $reportCards = [
                ['file-text', 'Total Laporan', $reportTotalRuns, 'Sesuai filter'],
                ['check-circle', 'Proses Selesai', $reportTotalCompleted, 'Completed'],
                ['compare', 'Transaksi Cocok', $reportTotalMatched, 'Matched records'],
                ['alert-triangle', 'Belum Cocok', $reportTotalUnmatched, 'Unmatched records']
            ];
            ?>

            <?php foreach ($reportCards as $card): ?>

                <div class="rb-results-card">

                    <div class="rb-results-card-icon">
                        <?= rb_icon((string) $card[0], 'icon icon-lg') ?>
                    </div>

                    <div>
                        <span><?= $reportEscape($card[1]) ?></span>
                        <strong><?= number_format($card[2]) ?></strong>
                        <small><?= $reportEscape($card[3]) ?></small>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- REPORT TABLE -->
        <div class="rb-results-panel">

            <div class="rb-results-panel-header">

                <div>
                    <h3>Laporan Rekonsiliasi</h3>
                    <p>Daftar laporan berdasarkan filter aktif.</p>
                </div>

                <span class="rb-results-total">
                    <?= number_format($reportTotalRuns) ?> laporan
                </span>

            </div>



            <?php

            $excelExportUrl = 'dashboard.php?' .
                http_build_query(
                    array_merge(
                        $reportQuery,
                        ['export' => 'xlsx']
                    )
                );

            $pdfExportUrl = 'dashboard.php?' .
                http_build_query(
                    array_merge(
                        $reportQuery,
                        ['export' => 'pdf']
                    )
                );

            ?>


            <div class="rb-report-export-actions">

                <a href="<?= $reportEscape($excelExportUrl) ?>"
                    class="rb-export-button rb-export-excel">

                    <span aria-hidden="true">&#8681;</span>
                    Export Excel (.xlsx)

                </a>


                <a href="<?= $reportEscape($pdfExportUrl) ?>"
                    class="rb-export-button rb-export-pdf">

                    <span aria-hidden="true">&#8681;</span>
                    Export PDF (.pdf)

                </a>


            </div>


            <?php if (empty($reportRuns)): ?>

                <div class="rb-results-empty">
                    <h4>Tidak Ada Laporan</h4>
                    <p>Tidak ditemukan laporan sesuai kriteria filter.</p>
                </div>

            <?php else: ?>

                <div class="rb-results-table-wrap">

                    <table class="rb-results-table">
                        <thead>
                            <tr>
                                <th>ID Proses</th>
                                <th>Rekening</th>
                                <th>Periode</th>
                                <th>Internal</th>
                                <th>Bank</th>
                                <th>Cocok</th>
                                <th>Belum Cocok</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($reportRuns as $run): ?>

                                <?php
                                $detailUrl = 'dashboard.php?' .
                                    http_build_query(
                                        array_merge(
                                            $reportQuery,
                                            ['run_id' => $run['id']]
                                        )
                                    ) . '#report-detail';
                                ?>

                                <tr>

                                    <td>
                                        <strong>
                                            #<?= (int) $run['id'] ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <div class="rb-results-account">
                                            <strong>
                                                <?= $reportEscape(
                                                    $run['account_name']
                                                ) ?>
                                            </strong>

                                            <small>
                                                <?= $reportEscape(
                                                    $run['account_number']
                                                ) ?>
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="rb-results-period">
                                            <?= $reportEscape(
                                                $run['period_start']
                                            ) ?>
                                            <span>s.d.</span>
                                            <?= $reportEscape(
                                                $run['period_end']
                                            ) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (int) $run['total_internal']
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (int) $run['total_bank']
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="rb-results-number-success">
                                            <?= number_format(
                                                (int) $run['matched_count']
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="rb-results-number-danger">
                                            <?= number_format(
                                                (int) $run['unmatched_count']
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="rb-status <?= $reportStatusClass(
                                                                    (string) $run['status']
                                                                ) ?>">
                                            <?= $reportEscape($run['status']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a href="<?= $reportEscape($detailUrl) ?>"
                                            class="rb-results-detail-button">
                                            Lihat Detail
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- SELECTED REPORT DETAILS -->
        <?php if ($reportSelectedRun !== null): ?>

            <div class="rb-results-panel" id="report-detail">

                <div class="rb-results-panel-header">

                    <div>
                        <h3>
                            Detail Laporan
                            #<?= (int) $reportSelectedRun['id'] ?>
                        </h3>

                        <p>
                            Pelaksana:
                            <?= $reportEscape(
                                $reportSelectedRun['full_name']
                            ) ?>
                            |
                            Mata uang:
                            <?= $reportEscape(
                                $reportSelectedRun['currency_code']
                            ) ?>
                        </p>
                    </div>

                    <a class="rb-results-detail-button"
                        href="<?= $reportEscape(
                                    'dashboard.php?' . http_build_query($reportQuery)
                                ) ?>">
                        Tutup Detail
                    </a>

                </div>

                <?php if (empty($reportDetails)): ?>

                    <div class="rb-results-empty">
                        Belum ada detail pencocokan.
                    </div>

                <?php else: ?>

                    <div class="rb-results-detail-table-wrap">

                        <table class="rb-results-detail-table">

                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Transaksi Internal</th>
                                    <th>Mutasi Bank</th>
                                    <th>Metode</th>
                                    <th>Hasil</th>
                                    <th>Pemeriksaan</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($reportDetails as $detail): ?>

                                    <tr>

                                        <td>
                                            #<?= (int) $detail['id'] ?>
                                        </td>

                                        <?php foreach (['internal', 'bank'] as $side): ?>

                                            <td>

                                                <?php if ($detail[$side . '_date'] !== null): ?>

                                                    <div class="rb-detail-transaction">

                                                        <strong>
                                                            <?= $reportEscape(
                                                                $detail[$side . '_reference'] ?? '-'
                                                            ) ?>
                                                        </strong>

                                                        <span>
                                                            <?= $reportEscape(
                                                                $detail[$side . '_date']
                                                            ) ?>
                                                        </span>

                                                        <span>
                                                            <?= $reportEscape(
                                                                $detail[$side . '_description']
                                                            ) ?>
                                                        </span>

                                                        <b>
                                                            <?= $reportFormatAmount(
                                                                $detail[$side . '_amount']
                                                            ) ?>

                                                            <?= $reportEscape(
                                                                $detail[$side . '_direction']
                                                            ) ?>
                                                        </b>

                                                    </div>

                                                <?php else: ?>

                                                    <span class="rb-detail-empty">
                                                        Tidak ditemukan
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                        <?php endforeach; ?>

                                        <td>
                                            <?= $reportEscape(
                                                $detail['match_method']
                                            ) ?>

                                            <?php if ($detail['confidence_score'] !== null): ?>

                                                <small class="rb-detail-confidence">
                                                    <?= $reportEscape(
                                                        $detail['confidence_score']
                                                    ) ?>%
                                                </small>

                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <span class="rb-status <?= $reportStatusClass(
                                                                        (string) $detail['match_status']
                                                                    ) ?>">
                                                <?= $reportEscape(
                                                    $detail['match_status']
                                                ) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="rb-status <?= $reportStatusClass(
                                                                        (string) $detail['review_status']
                                                                    ) ?>">
                                                <?= $reportEscape(
                                                    $detail['review_status']
                                                ) ?>
                                            </span>

                                            <?php if (!empty($detail['review_reason'])): ?>

                                                <small class="rb-detail-reason">
                                                    <?= $reportEscape(
                                                        $detail['review_reason']
                                                    ) ?>
                                                </small>

                                            <?php endif; ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>
                        </table>

                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>