<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/services/ResultsService.php';

if (!function_exists('resultsEscape')) {
    function resultsEscape($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('resultsFormatAmount')) {
    function resultsFormatAmount($amount): string
    {
        $parts = explode('.', (string) ($amount ?? '0'), 2);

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
}

if (!function_exists('resultsStatusClass')) {
    function resultsStatusClass(string $status): string
    {
        switch ($status) {
            case 'MATCHED':
            case 'COMPLETED':
            case 'APPROVED':
                return 'rb-status-success';

            case 'PENDING':
                return 'rb-status-pending';

            case 'REJECTED':
            case 'UNMATCHED':
            case 'FAILED':
                return 'rb-status-danger';

            default:
                return 'rb-status-neutral';
        }
    }
}

$resultRuns = [];
$resultSummary = [];
$resultError = null;

try {
    $resultRuns = ResultsService::getRuns(100);
    $resultSummary = ResultsService::getRunSummary();
} catch (Throwable $e) {
    error_log('ReconBank Results Error: ' . $e->getMessage());
    $resultError = 'Data hasil rekonsiliasi gagal dimuat. Silakan coba kembali.';
}

$totalRuns = count($resultRuns);
$totalMatched = 0;
$totalUnmatched = 0;
$totalInternal = 0;
$totalBank = 0;

foreach ($resultRuns as $run) {
    $totalMatched += (int) ($run['matched_count'] ?? 0);
    $totalUnmatched += (int) ($run['unmatched_count'] ?? 0);
    $totalInternal += (int) ($run['total_internal'] ?? 0);
    $totalBank += (int) ($run['total_bank'] ?? 0);
}
?>

<div class="rb-results-page">

    <div class="rb-results-heading">
        <div>
            <h2>Hasil Rekonsiliasi</h2>
            <p>
                Riwayat proses dan detail pencocokan transaksi internal
                dengan mutasi rekening bank.
            </p>
        </div>
    </div>

    <?php if ($resultError !== null): ?>

        <div class="rb-results-alert">
            <?= resultsEscape($resultError); ?>
        </div>

    <?php else: ?>

        <!-- Ringkasan -->
        <div class="rb-results-summary">

            <div class="rb-results-card">
                <div class="rb-results-card-icon"><?= rb_icon('refresh', 'icon icon-lg') ?></div>
                <div>
                    <span>Total Proses</span>
                    <strong><?= number_format($totalRuns); ?></strong>
                    <small>Riwayat rekonsiliasi</small>
                </div>
            </div>

            <div class="rb-results-card">
                <div class="rb-results-card-icon tone-success"><?= rb_icon('check-circle', 'icon icon-lg') ?></div>
                <div>
                    <span>Transaksi Cocok</span>
                    <strong><?= number_format($totalMatched); ?></strong>
                    <small>Berhasil dicocokkan</small>
                </div>
            </div>

            <div class="rb-results-card">
                <div class="rb-results-card-icon tone-warning"><?= rb_icon('alert-triangle', 'icon icon-lg') ?></div>
                <div>
                    <span>Belum Cocok</span>
                    <strong><?= number_format($totalUnmatched); ?></strong>
                    <small>Memerlukan pemeriksaan</small>
                </div>
            </div>

            <div class="rb-results-card">
                <div class="rb-results-card-icon"><?= rb_icon('file-text', 'icon icon-lg') ?></div>
                <div>
                    <span>Transaksi Internal</span>
                    <strong><?= number_format($totalInternal); ?></strong>
                    <small>Dalam seluruh proses</small>
                </div>
            </div>

        </div>

        <!-- Tabel riwayat -->
        <div class="rb-results-panel">

            <div class="rb-results-panel-header">
                <div>
                    <h3>Riwayat Rekonsiliasi</h3>
                    <p>Daftar proses rekonsiliasi yang pernah dijalankan.</p>
                </div>

                <span class="rb-results-total">
                    <?= number_format($totalRuns); ?> proses
                </span>
            </div>

            <?php if (empty($resultRuns)): ?>

                <div class="rb-results-empty">
                    <div class="rb-results-empty-icon"><?= rb_icon('file-text', 'icon icon-lg') ?></div>
                    <h4>Belum Ada Hasil Rekonsiliasi</h4>
                    <p>
                        Jalankan proses rekonsiliasi terlebih dahulu
                        untuk melihat hasilnya di halaman ini.
                    </p>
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
                            <?php foreach ($resultRuns as $run): ?>

                                <?php
                                $runId = (int) $run['id'];
                                $matched = (int) ($run['matched_count'] ?? 0);
                                $unmatched = (int) ($run['unmatched_count'] ?? 0);

                                try {
                                    $details = ResultsService::getRunDetails($runId);
                                    $detailError = false;
                                } catch (Throwable $e) {
                                    error_log(
                                        'ReconBank Detail Error: ' . $e->getMessage()
                                    );
                                    $details = [];
                                    $detailError = true;
                                }
                                ?>

                                <tr>
                                    <td>
                                        <strong>#<?= $runId; ?></strong>
                                    </td>

                                    <td>
                                        <div class="rb-results-account">
                                            <strong>
                                                <?= resultsEscape($run['account_name']); ?>
                                            </strong>
                                            <small>
                                                Rekening ID:
                                                <?= (int) $run['account_id']; ?>
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="rb-results-period">
                                            <?= resultsEscape($run['period_start']); ?>
                                            <span>s.d.</span>
                                            <?= resultsEscape($run['period_end']); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= number_format((int) $run['total_internal']); ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $run['total_bank']); ?>
                                    </td>

                                    <td>
                                        <span class="rb-results-number-success">
                                            <?= number_format($matched); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="rb-results-number-danger">
                                            <?= number_format($unmatched); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="rb-status <?= resultsStatusClass((string) $run['status']); ?>">
                                            <?= resultsEscape($run['status']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <button
                                            type="button"
                                            class="rb-results-detail-button"
                                            onclick="toggleReconDetail(<?= $runId; ?>, this)"
                                            aria-expanded="false">
                                            Lihat Detail
                                        </button>
                                    </td>
                                </tr>

                                <!-- Detail proses -->
                                <tr
                                    id="recon-detail-<?= $runId; ?>"
                                    class="rb-results-detail-row"
                                    hidden>
                                    <td colspan="9">

                                        <div class="rb-results-detail-container">

                                            <div class="rb-results-detail-heading">
                                                <div>
                                                    <h4>
                                                        Detail Rekonsiliasi #<?= $runId; ?>
                                                    </h4>
                                                    <p>
                                                        Pelaksana:
                                                        <?= resultsEscape($run['full_name']); ?>
                                                        · Toleransi tanggal:
                                                        <?= (int) $run['date_tolerance']; ?>
                                                        hari
                                                    </p>
                                                </div>

                                                <div class="rb-results-execution">
                                                    <span>Waktu Eksekusi</span>
                                                    <strong>
                                                        <?= resultsEscape($run['executed_at']); ?>
                                                    </strong>
                                                </div>
                                            </div>

                                            <?php if ($detailError): ?>

                                                <div class="rb-results-alert">
                                                    Detail proses gagal dimuat.
                                                </div>

                                            <?php elseif (empty($details)): ?>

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
                                                            <?php foreach ($details as $detail): ?>

                                                                <tr>
                                                                    <td>
                                                                        #<?= (int) $detail['id']; ?>
                                                                    </td>

                                                                    <td>
                                                                        <?php if ($detail['internal_transaction_id'] !== null): ?>

                                                                            <div class="rb-detail-transaction">
                                                                                <strong>
                                                                                    <?= resultsEscape($detail['internal_reference'] ?: '-'); ?>
                                                                                </strong>
                                                                                <span>
                                                                                    <?= resultsEscape($detail['internal_date']); ?>
                                                                                </span>
                                                                                <span>
                                                                                    <?= resultsEscape($detail['internal_description']); ?>
                                                                                </span>
                                                                                <b>
                                                                                    <?= resultsFormatAmount($detail['internal_amount']); ?>
                                                                                    <?= resultsEscape($detail['internal_direction']); ?>
                                                                                </b>
                                                                            </div>

                                                                        <?php else: ?>

                                                                            <span class="rb-detail-empty">Tidak ditemukan</span>

                                                                        <?php endif; ?>
                                                                    </td>

                                                                    <td>
                                                                        <?php if ($detail['bank_statement_id'] !== null): ?>

                                                                            <div class="rb-detail-transaction">
                                                                                <strong>
                                                                                    <?= resultsEscape($detail['bank_reference'] ?: '-'); ?>
                                                                                </strong>
                                                                                <span>
                                                                                    <?= resultsEscape($detail['bank_date']); ?>
                                                                                </span>
                                                                                <span>
                                                                                    <?= resultsEscape($detail['bank_description']); ?>
                                                                                </span>
                                                                                <b>
                                                                                    <?= resultsFormatAmount($detail['bank_amount']); ?>
                                                                                    <?= resultsEscape($detail['bank_direction']); ?>
                                                                                </b>
                                                                            </div>

                                                                        <?php else: ?>

                                                                            <span class="rb-detail-empty">Tidak ditemukan</span>

                                                                        <?php endif; ?>
                                                                    </td>

                                                                    <td>
                                                                        <?= resultsEscape($detail['match_method']); ?>
                                                                        <?php if ($detail['confidence_score'] !== null): ?>
                                                                            <small class="rb-detail-confidence">
                                                                                <?= resultsEscape($detail['confidence_score']); ?>%
                                                                            </small>
                                                                        <?php endif; ?>
                                                                    </td>

                                                                    <td>
                                                                        <span class="rb-status <?= resultsStatusClass((string) $detail['match_status']); ?>">
                                                                            <?= resultsEscape($detail['match_status']); ?>
                                                                        </span>
                                                                    </td>

                                                                    <td>
                                                                        <?php
                                                                        $reviewStatus = $detail['review_status'] ?: 'NOT_REQUIRED';
                                                                        ?>
                                                                        <span class="rb-status <?= resultsStatusClass((string) $reviewStatus); ?>">
                                                                            <?= resultsEscape($reviewStatus); ?>
                                                                        </span>

                                                                        <?php if (!empty($detail['review_reason'])): ?>
                                                                            <small class="rb-detail-reason">
                                                                                <?= resultsEscape($detail['review_reason']); ?>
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
                                    </td>
                                </tr>

                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<script>
    function toggleReconDetail(runId, button) {
        const detailRow = document.getElementById('recon-detail-' + runId);

        if (!detailRow) {
            return;
        }

        const isHidden = detailRow.hidden;

        detailRow.hidden = !isHidden;
        button.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
        button.textContent = isHidden ? 'Tutup Detail' : 'Lihat Detail';
    }
</script>