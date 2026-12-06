<?php

require_once __DIR__ . '/../../app/services/CsrfService.php';

$canImport = in_array(
    $user['role_name'] ?? '',
    ['Administrator', 'Finance Staff'],
    true
);

if (!isset($importToken) || !is_string($importToken)) {
    $importToken = CsrfService::token('import');
}

$csrfToken = $importToken;
$search = $search ?? '';
$accountId = $accountId ?? null;
$direction = $direction ?? '';
$dateFrom = $dateFrom ?? '';
$dateTo = $dateTo ?? '';
$accounts = isset($accounts) && is_array($accounts) ? $accounts : [];
$internalTransactions = isset($internalTransactions) && is_array($internalTransactions) ? $internalTransactions : [];
$bankStatements = isset($bankStatements) && is_array($bankStatements) ? $bankStatements : [];
$totalInternal = (int) ($totalInternal ?? 0);
$totalBank = (int) ($totalBank ?? 0);
$internalPage = (int) ($internalPage ?? 1);
$bankPage = (int) ($bankPage ?? 1);
$internalTotalPages = max(1, (int) ($internalTotalPages ?? 1));
$bankTotalPages = max(1, (int) ($bankTotalPages ?? 1));
$importPreview = isset($importPreview) && is_array($importPreview)
    ? $importPreview
    : [];

$previewResult = isset($importPreview['result']) && is_array($importPreview['result'])
    ? $importPreview['result']
    : [];

$previewTotal = (int) ($previewResult['total_rows'] ?? 0);
$previewValid = (int) ($previewResult['success_rows'] ?? 0);
$previewInvalid = (int) ($previewResult['failed_rows'] ?? 0);

$paginationParams = [
    'view' => 'transactions',
    'q' => $search,
    'account_id' => $accountId,
    'direction' => $direction,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
];

$paginationUrl = static function (
    string $pageKey,
    int $page
) use ($paginationParams): string {
    $params = $paginationParams;
    $params[$pageKey] = $page;

    return 'dashboard.php?' . http_build_query($params);
};

?>

<div class="page-heading">
    <div>
        <span class="eyebrow">FINANCIAL OPERATIONS</span>
        <h1>Transaksi & Import</h1>
        <p>
            Kelola dan telusuri transaksi internal serta mutasi rekening bank.
        </p>
    </div>
</div>


<?php if ($canImport): ?>

    <section class="panel import-panel">

        <div class="panel-heading">
            <div>
                <h2>Import Transaksi</h2>
                <p>
                    Unggah data transaksi internal atau mutasi rekening
                    melalui file CSV.
                </p>
            </div>
        </div>

        <form
            action="import.php"
            method="POST"
            enctype="multipart/form-data"
            class="transaction-filter-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>">

            <div class="filter-field">
                <label for="sourceType">Sumber Transaksi</label>

                <select id="sourceType" name="source_type" required>
                    <option value="">Pilih sumber</option>
                    <option value="INTERNAL">Internal Transactions</option>
                    <option value="BANK">Bank Statements</option>
                </select>
            </div>

            <div class="filter-field">
                <label for="importAccount">Rekening</label>

                <select
                    id="importAccount"
                    name="account_id"
                    required>
                    <option value="">Pilih rekening</option>

                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= (int) $account['id'] ?>">
                            <?= e($account['account_name']) ?>
                            - <?= e($account['currency_code']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="filter-field filter-search">
                <label for="csvFile">File CSV</label>

                <input
                    type="file"
                    id="csvFile"
                    name="csv_file"
                    accept=".csv,text/csv"
                    required>

                <small>Maksimal 5 MB dan 5.000 baris data.</small>
            </div>

            <div class="filter-actions">
                <button type="submit" class="primary-button">
                    Upload dan Preview
                </button>
            </div>

        </form>

    </section>

<?php endif; ?>

<?php if (!empty($importError)): ?>

    <div class="panel">
        <p><?= e($importError) ?></p>
    </div>

<?php endif; ?>

<?php
$previewIsValid = (
    !empty($importPreview['token']) &&
    !empty($importPreview['created_at']) &&
    (time() - (int) $importPreview['created_at'] >= 0) &&
    (time() - (int) $importPreview['created_at'] <= 900) &&
    is_array($importPreview['result'] ?? null)
);
?>


<?php if ($previewIsValid): ?>

    <section class="panel import-preview-panel">

        <div class="panel-heading">
            <div>
                <h2>Hasil Preview Import</h2>
                <p>
                    File: <?= e($importPreview['original_name']) ?>
                </p>
            </div>
        </div>

        <p>
            Sumber:
            <strong><?= e($importPreview['source_type']) ?></strong>
        </p>

        <p>
            Total data:
            <strong><?= $previewTotal ?></strong>
        </p>

        <p>
            Data valid:
            <strong><?= $previewValid ?></strong>
        </p>

        <p>
            Data tidak valid:
            <strong><?= $previewInvalid ?></strong>
        </p>

        <?php if (!empty($previewResult['invalid_rows'])): ?>

            <h3>Detail Kesalahan</h3>

            <div class="transaction-table-wrapper">
                <table class="transaction-table">
                    <thead>
                        <tr>
                            <th>Baris CSV</th>
                            <th>Referensi</th>
                            <th>Kesalahan</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($previewResult['invalid_rows'] as $invalid): ?>
                            <tr>
                                <td><?= (int) $invalid['row_number'] ?></td>
                                <td>
                                    <?= e($invalid['data']['reference'] ?: '-') ?>
                                </td>
                                <td>
                                    <?= e(implode(', ', $invalid['errors'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <div class="import-confirm-actions">

            <p>
                Data valid akan disimpan ke database setelah konfirmasi.
                Data tidak valid akan dilewati.
            </p>

            <?php if ($previewValid > 0): ?>

                <form action="import.php" method="POST">

                    <input
                        type="hidden"
                        name="action"
                        value="confirm_import">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>">

                    <input
                        type="hidden"
                        name="preview_token"
                        value="<?= e($importPreview['token']) ?>">

                    <button type="submit" class="primary-button">
                        Konfirmasi & Simpan Transaksi
                    </button>

                </form>

            <?php else: ?>

                <p>
                    Tidak ada data valid untuk disimpan.
                </p>

            <?php endif; ?>

        </div>

    </section>

<?php endif; ?>


<!-- FILTER -->
<section class="panel transaction-filter-panel">

    <div class="panel-heading">
        <div>
            <h2>Filter Transaksi</h2>
            <p>Gunakan filter untuk menemukan data tertentu.</p>
        </div>
    </div>

    <form method="GET" action="dashboard.php" class="transaction-filter-form">

        <input type="hidden" name="view" value="transactions">

        <div class="filter-field filter-search">
            <label for="transactionSearch">Pencarian</label>
            <input
                type="search"
                id="transactionSearch"
                name="q"
                placeholder="Referensi, deskripsi, atau ID transaksi"
                value="<?= e($search) ?>">
        </div>

        <div class="filter-field">
            <label for="accountFilter">Rekening</label>
            <select id="accountFilter" name="account_id">
                <option value="">Semua rekening</option>

                <?php foreach ($accounts as $account): ?>
                    <option
                        value="<?= (int) $account['id'] ?>"
                        <?= $accountId === (int) $account['id'] ? 'selected' : '' ?>>
                        <?= e($account['account_name']) ?>
                        -
                        <?= e($account['currency_code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-field">
            <label for="directionFilter">Arah Transaksi</label>
            <select id="directionFilter" name="direction">
                <option value="">Semua arah</option>
                <option value="CREDIT" <?= $direction === 'CREDIT' ? 'selected' : '' ?>>
                    CREDIT
                </option>
                <option value="DEBIT" <?= $direction === 'DEBIT' ? 'selected' : '' ?>>
                    DEBIT
                </option>
            </select>
        </div>

        <div class="filter-field">
            <label for="dateFrom">Tanggal Mulai</label>
            <input
                type="date"
                id="dateFrom"
                name="date_from"
                value="<?= e($dateFrom) ?>">
        </div>

        <div class="filter-field">
            <label for="dateTo">Tanggal Akhir</label>
            <input
                type="date"
                id="dateTo"
                name="date_to"
                value="<?= e($dateTo) ?>">
        </div>

        <div class="filter-actions">
            <button type="submit" class="primary-button">
                Terapkan Filter
            </button>

            <a
                href="dashboard.php?view=transactions"
                class="secondary-button">
                Reset
            </a>
        </div>

    </form>
</section>


<!-- INTERNAL TRANSACTIONS -->
<section class="panel transaction-panel">

    <div class="panel-heading">
        <div>
            <h2>Internal Transactions</h2>
            <p>Data transaksi dari sistem internal.</p>
        </div>

        <span class="role-badge">
            <?= number_format($totalInternal) ?> Data
        </span>
    </div>

    <div class="transaction-table-wrapper">
        <table class="transaction-table">

            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Referensi</th>
                    <th>Deskripsi</th>
                    <th>Rekening</th>
                    <th>Arah</th>
                    <th>Nominal</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($internalTransactions): ?>

                    <?php foreach ($internalTransactions as $transaction): ?>
                        <tr>
                            <td>
                                <?= e($transaction['transaction_date']) ?>
                            </td>

                            <td>
                                <?= e($transaction['reference'] ?? '-') ?>
                            </td>

                            <td>
                                <?= e($transaction['description'] ?? '-') ?>
                            </td>

                            <td>
                                <?= e($transaction['account_name']) ?>
                                <small>
                                    <?= e($transaction['account_number']) ?>
                                </small>
                            </td>

                            <td>
                                <?= e($transaction['direction']) ?>
                            </td>

                            <td>
                                <?= e($transaction['currency_code']) ?>
                                <?= number_format((float) $transaction['amount'], 2, ',', '.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty-table">
                            Tidak ada transaksi internal yang sesuai filter.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>

        </table>
    </div>

    <div class="pagination-container">

        <span class="pagination-info">
            Halaman <?= $internalPage ?> dari <?= $internalTotalPages ?>
            · <?= number_format($totalInternal) ?> data
        </span>

        <div class="pagination">

            <?php if ($internalPage > 1): ?>
                <a href="<?= e($paginationUrl('internal_page', $internalPage - 1)) ?>">
                    Sebelumnya
                </a>
            <?php else: ?>
                <span class="disabled">Sebelumnya</span>
            <?php endif; ?>

            <?php if ($internalPage < $internalTotalPages): ?>
                <a href="<?= e($paginationUrl('internal_page', $internalPage + 1)) ?>">
                    Berikutnya
                </a>
            <?php else: ?>
                <span class="disabled">Berikutnya</span>
            <?php endif; ?>

        </div>
    </div>

</section>


<!-- BANK STATEMENTS -->
<section class="panel transaction-panel">

    <div class="panel-heading">
        <div>
            <h2>Bank Statements</h2>
            <p>Data mutasi dari rekening koran bank.</p>
        </div>

        <span class="role-badge">
            <?= number_format($totalBank) ?> Data
        </span>
    </div>

    <div class="transaction-table-wrapper">
        <table class="transaction-table">

            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Referensi</th>
                    <th>Deskripsi</th>
                    <th>Rekening</th>
                    <th>Arah</th>
                    <th>Nominal</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($bankStatements): ?>

                    <?php foreach ($bankStatements as $transaction): ?>
                        <tr>
                            <td>
                                <?= e($transaction['transaction_date']) ?>
                            </td>

                            <td>
                                <?= e($transaction['reference'] ?? '-') ?>
                            </td>

                            <td>
                                <?= e($transaction['description'] ?? '-') ?>
                            </td>

                            <td>
                                <?= e($transaction['account_name']) ?>
                                <small>
                                    <?= e($transaction['account_number']) ?>
                                </small>
                            </td>

                            <td>
                                <?= e($transaction['direction']) ?>
                            </td>

                            <td>
                                <?= e($transaction['currency_code']) ?>
                                <?= number_format((float) $transaction['amount'], 2, ',', '.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty-table">
                            Tidak ada mutasi bank yang sesuai filter.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>

        </table>
    </div>

    <div class="pagination-container">

        <span class="pagination-info">
            Halaman <?= $bankPage ?> dari <?= $bankTotalPages ?>
            · <?= number_format($totalBank) ?> data
        </span>

        <div class="pagination">

            <?php if ($bankPage > 1): ?>
                <a href="<?= e($paginationUrl('bank_page', $bankPage - 1)) ?>">
                    Sebelumnya
                </a>
            <?php else: ?>
                <span class="disabled">Sebelumnya</span>
            <?php endif; ?>

            <?php if ($bankPage < $bankTotalPages): ?>
                <a href="<?= e($paginationUrl('bank_page', $bankPage + 1)) ?>">
                    Berikutnya
                </a>
            <?php else: ?>
                <span class="disabled">Berikutnya</span>
            <?php endif; ?>

        </div>
    </div>

</section>