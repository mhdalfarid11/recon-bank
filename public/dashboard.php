<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/DashboardService.php';
require_once __DIR__ . '/../app/services/TransactionService.php';
require_once __DIR__ . '/../app/services/ReviewService.php';
require_once __DIR__ . '/../app/services/Authorization.php';
require_once __DIR__ . '/../app/services/ReportService.php';
require_once __DIR__ .
    '/../app/services/AuditLogService.php';



require_once __DIR__ .
    '/../app/services/SessionService.php';
require_once __DIR__ .
    '/../app/services/CsrfService.php';
require_once __DIR__ .
    '/../views/components/icons.php';

SessionService::start();

$user = AuthService::currentUser();

if (!$user) {
    header('Location: index.php');
    exit;
}

// Token CSRF terpusat per konteks formulir.
$importToken = CsrfService::token('import');
$reviewToken = CsrfService::token('manual_review');
$logoutToken = CsrfService::token('logout');

$importPreview = $_SESSION['import_preview'] ?? null;
$importError = $_SESSION['import_error'] ?? null;
$importResult = $_SESSION['import_result'] ?? null;

unset(
    $_SESSION['import_error'],
    $_SESSION['import_result']
);

$dashboard = DashboardService::getSummary();

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$views = [
    'overview' => 'Ringkasan',
    'transactions' => 'Transaksi & Import',
    'rules' => 'Aturan Pencocokan',
    'results' => 'Hasil Rekonsiliasi',
    'audit' => 'Riwayat Pemeriksaan',
    'reports' => 'Export Laporan',
    'system_audit' => 'System Audit Trail',
];

$activeView = $_GET['view'] ?? 'overview';

if (!is_string($activeView) || !array_key_exists($activeView, $views)) {
    $activeView = 'overview';
}

$search = $_GET['q'] ?? '';

if (!is_string($search)) {
    $search = '';
}

$accountId = $_GET['account_id'] ?? '';
$direction = $_GET['direction'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$accountId = is_string($accountId) && ctype_digit($accountId)
    ? (int) $accountId
    : 0;

$direction = is_string($direction)
    ? strtoupper($direction)
    : '';

if (!in_array($direction, ['', 'CREDIT', 'DEBIT'], true)) {
    $direction = '';
}

$dateFrom = is_string($dateFrom) ? $dateFrom : '';
$dateTo = is_string($dateTo) ? $dateTo : '';

$filters = [
    'account_id' => $accountId,
    'direction' => $direction,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
];

$perPage = 10;

$internalPage = max(
    1,
    (int) ($_GET['internal_page'] ?? 1)
);

$bankPage = max(
    1,
    (int) ($_GET['bank_page'] ?? 1)
);

$accounts = [];
$internalTransactions = [];
$bankStatements = [];

$totalInternal = 0;
$totalBank = 0;

$internalTotalPages = 1;
$bankTotalPages = 1;

if ($activeView === 'transactions') {
    $accounts = TransactionService::getAccounts();

    $totalInternal = TransactionService::countInternalTransactions(
        $search,
        $filters
    );

    $totalBank = TransactionService::countBankStatements(
        $search,
        $filters
    );

    $internalTotalPages = max(
        1,
        (int) ceil($totalInternal / $perPage)
    );

    $bankTotalPages = max(
        1,
        (int) ceil($totalBank / $perPage)
    );

    $internalPage = min(
        $internalPage,
        $internalTotalPages
    );

    $bankPage = min(
        $bankPage,
        $bankTotalPages
    );

    $internalTransactions =
        TransactionService::getInternalTransactions(
            $search,
            $perPage,
            ($internalPage - 1) * $perPage,
            $filters
        );

    $bankStatements =
        TransactionService::getBankStatements(
            $search,
            $perPage,
            ($bankPage - 1) * $perPage,
            $filters
        );
}


$role = $user['role_name'] ?? 'User';
$fullName = $user['full_name'] ?? 'Pengguna';

$canReview = in_array($role, ['Administrator', 'Auditor'], true);

$summary = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

$pending = [];
$history = [];


if ($activeView === 'audit') {

    // Verifikasi hak akses terbaru dari database.
    $user = Authorization::requireRole([
        'Administrator',
        'Auditor'
    ]);

    // Perbarui informasi pengguna.
    $role = $user['role_name'];
    $fullName = $user['full_name'];

    $canReview = in_array(
        $role,
        ['Administrator', 'Auditor'],
        true
    );

    $summary = ReviewService::getReviewSummary();
    $pending = ReviewService::getPendingReviews(100, 0);
    $history = ReviewService::getReviewHistory(100, 0);
}



/**
 * REPORTING MODULE
 */
$reportAccounts = [];
$reportRuns = [];
$reportDetails = [];
$reportSelectedRun = null;
$reportError = null;

$reportAllowedStatuses = [
    'PROCESSING',
    'COMPLETED'
];

$reportFilters = [
    'account_id' => '',
    'date_from' => '',
    'date_to' => '',
    'status' => ''
];

if ($activeView === 'reports') {

    // Server-side authorization.
    $user = Authorization::requireRole([
        'Administrator',
        'Finance Staff',
        'Auditor'
    ]);

    $role = $user['role_name'];
    $fullName = $user['full_name'];

    try {
        $reportService = new ReportService();
        $reportAccounts = $reportService->getAccounts();

        // Membaca dan memvalidasi parameter GET.
        foreach ($reportFilters as $key => $value) {
            $input = $_GET[$key] ?? '';

            if (!is_string($input)) {
                throw new InvalidArgumentException(
                    'Parameter filter tidak valid.'
                );
            }

            $reportFilters[$key] = trim($input);
        }

        // Validasi account ID.
        if ($reportFilters['account_id'] !== '') {
            $accountId = filter_var(
                $reportFilters['account_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($accountId === false) {
                throw new InvalidArgumentException(
                    'Rekening tidak valid.'
                );
            }

            $activeAccountIds = array_map(
                'strval',
                array_column($reportAccounts, 'id')
            );

            if (!in_array((string) $accountId, $activeAccountIds, true)) {
                throw new InvalidArgumentException(
                    'Rekening tidak ditemukan atau tidak aktif.'
                );
            }

            $reportFilters['account_id'] = (string) $accountId;
        }

        // Validasi format tanggal.
        foreach (['date_from', 'date_to'] as $key) {
            if ($reportFilters[$key] === '') {
                continue;
            }

            $date = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $reportFilters[$key]
            );

            if (
                $date === false ||
                $date->format('Y-m-d') !== $reportFilters[$key] ||
                substr($reportFilters[$key], 0, 4) === '0000'
            ) {
                throw new InvalidArgumentException(
                    'Format tanggal tidak valid.'
                );
            }
        }

        // Validasi rentang tanggal.
        if (
            $reportFilters['date_from'] !== '' &&
            $reportFilters['date_to'] !== '' &&
            $reportFilters['date_from'] > $reportFilters['date_to']
        ) {
            throw new InvalidArgumentException(
                'Tanggal mulai tidak boleh melebihi tanggal akhir.'
            );
        }

        // Whitelist status.
        if (
            $reportFilters['status'] !== '' &&
            !in_array(
                $reportFilters['status'],
                $reportAllowedStatuses,
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Status rekonsiliasi tidak valid.'
            );
        }

        // Mengambil laporan berdasarkan filter.
        $reportRuns = $reportService->getReportRuns(
            $reportFilters
        );



        // Export laporan berdasarkan filter aktif.
        // Export hanya membaca data, sehingga tidak memerlukan CSRF.
        $exportFormat = $_GET['export'] ?? '';

        if ($exportFormat !== '') {
            if (
                !is_string($exportFormat) ||
                !in_array($exportFormat, ['xlsx', 'pdf'], true)
            ) {
                throw new InvalidArgumentException(
                    'Format export tidak valid.'
                );
            }

            if ($exportFormat === 'xlsx') {
                require_once __DIR__ .
                    '/../app/services/ExcelReportExporter.php';

                ExcelReportExporter::download(
                    $reportService,
                    $reportRuns,
                    $reportFilters,
                    (int) $user['id']
                );

                exit;
            }

            require_once __DIR__ .
                '/../app/services/PdfReportExporter.php';

            PdfReportExporter::download(
                $reportService,
                $reportRuns,
                $reportFilters,
                (string) $user['full_name'],
                (int) $user['id']
            );

            exit;
        }

        // Detail hanya dimuat apabila run dipilih.
        $requestedRun = $_GET['run_id'] ?? '';

        if ($requestedRun !== '') {

            if (!is_string($requestedRun)) {
                throw new InvalidArgumentException(
                    'ID rekonsiliasi tidak valid.'
                );
            }

            $runId = filter_var(
                $requestedRun,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($runId === false) {
                throw new InvalidArgumentException(
                    'ID rekonsiliasi tidak valid.'
                );
            }

            // Run harus termasuk dalam hasil filter.
            foreach ($reportRuns as $run) {
                if ((int) $run['id'] === $runId) {
                    $reportSelectedRun = $run;
                    break;
                }
            }

            if ($reportSelectedRun === null) {
                throw new InvalidArgumentException(
                    'Laporan tidak ditemukan dalam hasil filter.'
                );
            }

            $reportDetails =
                $reportService->getReportDetails($runId);
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $reportError = $e->getMessage();
    } catch (Throwable $e) {
        http_response_code(500);

        error_log(
            'ReconBank Report Error: ' .
                get_class($e)
        );

        $reportError =
            'Data laporan gagal dimuat. Silakan coba kembali.';
    }
}

// =========================================
// SYSTEM AUDIT TRAIL
// =========================================

$systemAuditData = [];
$systemAuditError = null;

if ($activeView === 'system_audit') {

    header('Cache-Control: private, no-store');

    try {

        $systemAuditData =
            AuditLogService::getDashboardData($_GET);

        $user = $systemAuditData['user'];

        $role = $user['role_name'];
        $fullName = $user['full_name'];

        $canReview = in_array(
            $role,
            ['Administrator', 'Auditor'],
            true
        );
    } catch (Throwable $e) {

        http_response_code(500);

        error_log(
            '[ReconBank System Audit Debug] ' .
                get_class($e) .
                ' | Code: ' . $e->getCode() .
                ' | Message: ' . $e->getMessage() .
                ' | File: ' . $e->getFile() .
                ' | Line: ' . $e->getLine()
        );

        $systemAuditError =
            'Data audit sistem gagal dimuat. ' .
            'Silakan coba kembali.';
    }
}


$isOverview = $activeView === 'overview';
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($views[$activeView]) ?> | ReconBank</title>

    <script>
        (function () {
            try {
                var saved = localStorage.getItem("reconbank-theme");
                if (saved === "dark" || saved === "light") {
                    document.documentElement.setAttribute("data-theme", saved);
                }
            } catch (error) { }
        })();
    </script>

    <link rel="stylesheet" href="assets/css/tokens.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>

<body>

    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>

    <div class="app-shell" id="appShell">

        <!-- SIDEBAR -->
        <aside class="sidebar" id="sidebar">

            <div class="sidebar-brand">
                <div class="sidebar-logo">
                    <img src="assets/img/reconbank-logo.jpg" alt="ReconBank">
                </div>

                <div class="sidebar-brand-text">
                    <strong>RECONBANK</strong>
                    <small>FINANCIAL OPERATIONS</small>
                </div>
            </div>

            <div class="sidebar-caption">WORKSPACE</div>

            <nav class="sidebar-nav" aria-label="Navigasi utama">

                <a class="nav-item <?= $activeView === 'overview' ? 'active' : '' ?>"
                    href="dashboard.php?view=overview"
                    title="Ringkasan"
                    <?= $activeView === 'overview' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('grid') ?></span>
                    <span class="nav-label">Ringkasan</span>
                </a>

                <a class="nav-item <?= $activeView === 'transactions' ? 'active' : '' ?>"
                    href="dashboard.php?view=transactions"
                    title="Transaksi & Import"
                    <?= $activeView === 'transactions' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('swap') ?></span>
                    <span class="nav-label">Transaksi &amp; Import</span>
                </a>

                <a class="nav-item <?= $activeView === 'rules' ? 'active' : '' ?>"
                    href="dashboard.php?view=rules"
                    title="Aturan Pencocokan"
                    <?= $activeView === 'rules' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('sliders') ?></span>
                    <span class="nav-label">Aturan Pencocokan</span>
                </a>

                <a class="nav-item <?= $activeView === 'results' ? 'active' : '' ?>"
                    href="dashboard.php?view=results"
                    title="Hasil Rekonsiliasi"
                    <?= $activeView === 'results' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('compare') ?></span>
                    <span class="nav-label">Hasil Rekonsiliasi</span>
                </a>

                <a class="nav-item <?= $activeView === 'audit' ? 'active' : '' ?>"
                    href="dashboard.php?view=audit"
                    title="Riwayat Pemeriksaan"
                    <?= $activeView === 'audit' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('clock') ?></span>
                    <span class="nav-label">Riwayat Pemeriksaan</span>
                </a>

                <a class="nav-item <?= $activeView === 'reports' ? 'active' : '' ?>"
                    href="dashboard.php?view=reports"
                    title="Export Laporan"
                    <?= $activeView === 'reports' ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon"><?= rb_icon('download') ?></span>
                    <span class="nav-label">Export Laporan</span>
                </a>


                <?php if ($canReview): ?>

                    <a class="nav-item <?= $activeView === 'system_audit' ? 'active' : '' ?>"
                        href="dashboard.php?view=system_audit"
                        title="System Audit Trail"
                        <?= $activeView === 'system_audit' ? 'aria-current="page"' : '' ?>>

                        <span class="nav-icon"><?= rb_icon('shield-check') ?></span>

                        <span class="nav-label">
                            System Audit Trail
                        </span>

                    </a>

                <?php endif; ?>

            </nav>

            <div class="sidebar-bottom">
                <div class="sidebar-user">
                    <div class="user-avatar">
                        <?= e(strtoupper(substr($fullName, 0, 1))) ?>
                    </div>

                    <div class="sidebar-user-info">
                        <strong><?= e($fullName) ?></strong>
                        <small><?= e($role) ?></small>
                    </div>
                </div>
            </div>

        </aside>


        <!-- MAIN AREA -->
        <div class="main-area">

            <!-- TOPBAR -->
            <header class="topbar">

                <div class="topbar-left">
                    <button
                        type="button"
                        class="sidebar-toggle"
                        id="sidebarToggle"
                        aria-label="Ciutkan atau buka sidebar"
                        aria-controls="sidebar"
                        aria-expanded="true">
                        <?= rb_icon('menu', 'icon icon-lg') ?>
                    </button>

                    <div class="breadcrumb">
                        <span>ReconBank</span>
                        <span class="breadcrumb-separator">/</span>
                        <strong><?= e($views[$activeView]) ?></strong>
                    </div>
                </div>

                <div class="topbar-right">

                    <span class="role-badge">
                        <?= e($role) ?>
                    </span>

                    <span class="session-indicator">
                        <span class="status-dot" aria-hidden="true"></span>
                        Session Active
                    </span>

                    <button
                        type="button"
                        class="theme-toggle"
                        id="themeToggle"
                        aria-label="Ganti tema">
                        <span id="themeIcon" class="icon-slot">
                            <span class="theme-icon theme-icon-moon"><?= rb_icon('moon') ?></span>
                            <span class="theme-icon theme-icon-sun"><?= rb_icon('sun') ?></span>
                        </span>
                    </button>

                    <form method="POST" action="logout.php">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($logoutToken) ?>">

                        <button
                            type="submit"
                            class="logout-button">
                            Keluar
                        </button>

                    </form>

                </div>

            </header>


            <!-- CONTENT -->
            <main class="content-area" id="main-content" tabindex="-1">

                <?php if ($isOverview): ?>

                    <?php
                    $overviewTotal = max(0, (int) $dashboard['total_transactions']);
                    $overviewMatched = max(0, (int) $dashboard['matched']);
                    $overviewPending = max(0, (int) $dashboard['pending_review']);
                    $overviewDiscrepancy = max(0, (int) $dashboard['discrepancy']);
                    $overviewUnmatched = max(0, (int) $dashboard['unmatched']);
                    $overviewBase = max(1, $overviewTotal);

                    $overviewMatchRate = $overviewTotal > 0
                        ? (int) round(($overviewMatched / $overviewTotal) * 100)
                        : 0;

                    $segMatched = round(($overviewMatched / $overviewBase) * 100, 2);
                    $segPending = round(($overviewPending / $overviewBase) * 100, 2);
                    $segDiscrepancy = round(($overviewDiscrepancy / $overviewBase) * 100, 2);
                    $segUnmatched = round(($overviewUnmatched / $overviewBase) * 100, 2);

                    $runStatus = (string) ($dashboard['run_status'] ?? '');
                    $runStatusKey = strtolower($runStatus);
                    $runTone = 'neutral';

                    if ($runStatusKey !== '') {
                        if (
                            strpos($runStatusKey, 'complete') !== false ||
                            strpos($runStatusKey, 'selesai') !== false ||
                            strpos($runStatusKey, 'success') !== false
                        ) {
                            $runTone = 'success';
                        } elseif (
                            strpos($runStatusKey, 'fail') !== false ||
                            strpos($runStatusKey, 'gagal') !== false ||
                            strpos($runStatusKey, 'error') !== false
                        ) {
                            $runTone = 'danger';
                        } elseif (
                            strpos($runStatusKey, 'process') !== false ||
                            strpos($runStatusKey, 'proses') !== false ||
                            strpos($runStatusKey, 'pending') !== false ||
                            strpos($runStatusKey, 'running') !== false
                        ) {
                            $runTone = 'warning';
                        }
                    }
                    ?>

                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">FINANCIAL OVERVIEW</span>
                            <h1>Ringkasan</h1>
                            <p>
                                Pantau aktivitas dan status rekonsiliasi keuangan.
                            </p>
                        </div>

                        <a href="dashboard.php?view=transactions" class="primary-button">
                            <?= rb_icon('swap', 'icon icon-sm') ?>
                            Kelola Transaksi
                        </a>
                    </div>

                    <div class="demo-notice">
                        <strong>DATABASE CONNECTED</strong>
                        <span>
                            Dashboard menampilkan data dari database ReconBank.
                            Data yang digunakan merupakan data simulasi pengujian.
                        </span>
                    </div>


                    <!-- RECONCILIATION STATUS -->
                    <section class="overview-grid" aria-label="Status rekonsiliasi">

                        <article class="panel recon-panel">
                            <div class="panel-heading recon-heading">
                                <div>
                                    <span class="eyebrow">LEDGER STATUS</span>
                                    <h2>Rasio Pencocokan</h2>
                                    <p>
                                        Proporsi transaksi berdasarkan status rekonsiliasi.
                                    </p>
                                </div>

                                <?php if ($dashboard['run_id'] !== null): ?>
                                    <span class="status-badge tone-<?= $runTone ?>">
                                        <?= e($runStatus) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="recon-figure">
                                <strong><?= $overviewMatchRate ?>%</strong>
                                <span>
                                    <b><?= number_format($overviewMatched) ?></b>
                                    dari <?= number_format($overviewTotal) ?>
                                    transaksi telah dicocokkan
                                </span>
                            </div>

                            <div class="recon-bar" aria-hidden="true">
                                <span class="seg seg-matched" style="width: <?= $segMatched ?>%"></span>
                                <span class="seg seg-pending" style="width: <?= $segPending ?>%"></span>
                                <span class="seg seg-discrepancy" style="width: <?= $segDiscrepancy ?>%"></span>
                                <span class="seg seg-unmatched" style="width: <?= $segUnmatched ?>%"></span>
                            </div>

                            <ul class="recon-legend">
                                <li>
                                    <span class="legend-dot dot-matched" aria-hidden="true"></span>
                                    <span>Matched</span>
                                    <strong><?= number_format($overviewMatched) ?></strong>
                                </li>
                                <li>
                                    <span class="legend-dot dot-pending" aria-hidden="true"></span>
                                    <span>Pending Review</span>
                                    <strong><?= number_format($overviewPending) ?></strong>
                                </li>
                                <li>
                                    <span class="legend-dot dot-discrepancy" aria-hidden="true"></span>
                                    <span>Discrepancy</span>
                                    <strong><?= number_format($overviewDiscrepancy) ?></strong>
                                </li>
                                <li>
                                    <span class="legend-dot dot-unmatched" aria-hidden="true"></span>
                                    <span>Unmatched</span>
                                    <strong><?= number_format($overviewUnmatched) ?></strong>
                                </li>
                            </ul>
                        </article>


                        <article class="panel recon-meta">
                            <div class="panel-heading">
                                <div>
                                    <h2>Proses Terbaru</h2>
                                    <p>Informasi proses rekonsiliasi terakhir</p>
                                </div>
                            </div>

                            <?php if ($dashboard['run_id'] !== null): ?>

                                <dl class="meta-list">
                                    <div>
                                        <dt>ID Rekonsiliasi</dt>
                                        <dd class="mono">
                                            #<?= e((string) $dashboard['run_id']) ?>
                                        </dd>
                                    </div>

                                    <div>
                                        <dt>Periode</dt>
                                        <dd>
                                            <?= e((string) $dashboard['period_start']) ?>
                                            <span class="meta-sep">s.d.</span>
                                            <?= e((string) $dashboard['period_end']) ?>
                                        </dd>
                                    </div>

                                    <div>
                                        <dt>Transaksi Internal</dt>
                                        <dd><?= number_format($dashboard['total_internal']) ?></dd>
                                    </div>

                                    <div>
                                        <dt>Mutasi Bank</dt>
                                        <dd><?= number_format($dashboard['total_bank']) ?></dd>
                                    </div>

                                    <div>
                                        <dt>Waktu Eksekusi</dt>
                                        <dd class="mono">
                                            <?= e((string) $dashboard['executed_at']) ?>
                                        </dd>
                                    </div>
                                </dl>

                            <?php else: ?>

                                <div class="panel-empty">
                                    <?= rb_icon('clock', 'icon icon-lg') ?>
                                    <p>
                                        Belum terdapat proses rekonsiliasi.
                                        Silakan lakukan proses rekonsiliasi pertama.
                                    </p>
                                </div>

                            <?php endif; ?>
                        </article>

                    </section>


                    <!-- LEDGER STRIP -->
                    <section class="ledger-strip" aria-label="Ringkasan transaksi">

                        <div class="ledger-cell">
                            <span class="ledger-label">
                                <?= rb_icon('layers', 'icon icon-sm') ?>
                                Total Transaksi
                            </span>
                            <strong><?= number_format($overviewTotal) ?></strong>
                            <small>Internal dan bank statement</small>
                        </div>

                        <div class="ledger-cell tone-success">
                            <span class="ledger-label">
                                <?= rb_icon('check-circle', 'icon icon-sm') ?>
                                Matched
                            </span>
                            <strong><?= number_format($overviewMatched) ?></strong>
                            <small>Berhasil dicocokkan</small>
                        </div>

                        <div class="ledger-cell tone-warning">
                            <span class="ledger-label">
                                <?= rb_icon('alert-triangle', 'icon icon-sm') ?>
                                Pending Review
                            </span>
                            <strong><?= number_format($overviewPending) ?></strong>
                            <small>Menunggu pemeriksaan</small>
                        </div>

                        <div class="ledger-cell tone-danger">
                            <span class="ledger-label">
                                <?= rb_icon('x-circle', 'icon icon-sm') ?>
                                Discrepancy
                            </span>
                            <strong><?= number_format($overviewDiscrepancy) ?></strong>
                            <small>Perbedaan transaksi</small>
                        </div>

                        <div class="ledger-cell tone-danger">
                            <span class="ledger-label">
                                <?= rb_icon('unlink', 'icon icon-sm') ?>
                                Unmatched
                            </span>
                            <strong><?= number_format($overviewUnmatched) ?></strong>
                            <small>Belum memiliki pasangan</small>
                        </div>

                    </section>

                <?php elseif ($activeView === 'transactions'): ?>

                    <?php require __DIR__ . '/../views/pages/transactions.php'; ?>


                <?php elseif ($activeView === 'system_audit'): ?>

                    <?php require __DIR__ .
                        '/../views/pages/system_audit.php'; ?>


                <?php elseif ($activeView === 'audit'): ?>

                    <?php require __DIR__ . '/../views/pages/manual_review.php'; ?>

                <?php elseif ($activeView === 'results'): ?>

                    <?php require __DIR__ . '/../views/pages/reconciliation_results.php'; ?>

                <?php elseif ($activeView === 'reports'): ?>

                    <?php require __DIR__ . '/../views/pages/reports.php'; ?>

                <?php else: ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">RECONBANK WORKSPACE</span>
                            <h1><?= e($views[$activeView]) ?></h1>
                            <p>Modul ini akan dikembangkan pada tahap berikutnya.</p>
                        </div>
                    </div>

                    <section class="panel coming-soon">
                        <span class="coming-soon-icon"><?= rb_icon('compass', 'icon icon-lg') ?></span>
                        <h2>Modul sedang disiapkan</h2>
                        <p>
                            Struktur navigasi sudah tersedia.
                            Fitur dan proses bisnis modul ini belum diimplementasikan.
                        </p>
                        <a href="dashboard.php?view=overview" class="primary-button">
                            Kembali ke Ringkasan
                        </a>
                    </section>

                <?php endif; ?>

            </main>


            <!-- MOBILE BOTTOM NAV -->
            <nav class="bottom-nav" aria-label="Navigasi cepat">

                <a href="dashboard.php?view=overview"
                    class="bottom-nav-item <?= $activeView === 'overview' ? 'active' : '' ?>"
                    <?= $activeView === 'overview' ? 'aria-current="page"' : '' ?>>
                    <?= rb_icon('grid') ?>
                    <small>Ringkasan</small>
                </a>

                <a href="dashboard.php?view=results"
                    class="bottom-nav-item <?= $activeView === 'results' ? 'active' : '' ?>"
                    <?= $activeView === 'results' ? 'aria-current="page"' : '' ?>>
                    <?= rb_icon('compare') ?>
                    <small>Hasil</small>
                </a>

                <?php if ($canReview): ?>

                    <a href="dashboard.php?view=audit"
                        class="bottom-nav-item <?= $activeView === 'audit' ? 'active' : '' ?>"
                        <?= $activeView === 'audit' ? 'aria-current="page"' : '' ?>>
                        <?= rb_icon('clock') ?>
                        <small>Review</small>
                    </a>

                <?php endif; ?>

                <a href="dashboard.php?view=reports"
                    class="bottom-nav-item <?= $activeView === 'reports' ? 'active' : '' ?>"
                    <?= $activeView === 'reports' ? 'aria-current="page"' : '' ?>>
                    <?= rb_icon('download') ?>
                    <small>Export</small>
                </a>

                <?php if ($canReview): ?>

                    <a href="dashboard.php?view=system_audit"
                        class="bottom-nav-item <?= $activeView === 'system_audit' ? 'active' : '' ?>"
                        <?= $activeView === 'system_audit' ? 'aria-current="page"' : '' ?>>
                        <?= rb_icon('shield-check') ?>
                        <small>Audit</small>
                    </a>

                <?php endif; ?>

            </nav>

        </div>

    </div>

    <script src="assets/js/dashboard.js"></script>

</body>

</html>