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

    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>

<body>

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
                    title="Ringkasan">
                    <span class="nav-icon">▦</span>
                    <span class="nav-label">Ringkasan</span>
                </a>

                <a class="nav-item <?= $activeView === 'transactions' ? 'active' : '' ?>"
                    href="dashboard.php?view=transactions"
                    title="Transaksi & Import">
                    <span class="nav-icon">⇄</span>
                    <span class="nav-label">Transaksi & Import</span>
                </a>

                <a class="nav-item <?= $activeView === 'rules' ? 'active' : '' ?>"
                    href="dashboard.php?view=rules"
                    title="Aturan Pencocokan">
                    <span class="nav-icon">≡</span>
                    <span class="nav-label">Aturan Pencocokan</span>
                </a>

                <a class="nav-item <?= $activeView === 'results' ? 'active' : '' ?>"
                    href="dashboard.php?view=results"
                    title="Hasil Rekonsiliasi">
                    <span class="nav-icon">⇄</span>
                    <span class="nav-label">Hasil Rekonsiliasi</span>
                </a>

                <a class="nav-item <?= $activeView === 'audit' ? 'active' : '' ?>"
                    href="dashboard.php?view=audit"
                    title="Riwayat Pemeriksaan">
                    <span class="nav-icon">◷</span>
                    <span class="nav-label">Riwayat Pemeriksaan</span>
                </a>

                <a class="nav-item <?= $activeView === 'reports' ? 'active' : '' ?>"
                    href="dashboard.php?view=reports"
                    title="Export Laporan">
                    <span class="nav-icon">⇩</span>
                    <span class="nav-label">Export Laporan</span>
                </a>


                <?php if ($canReview): ?>

                    <a class="nav-item <?= $activeView === 'system_audit' ? 'active' : '' ?>"
                        href="dashboard.php?view=system_audit"
                        title="System Audit Trail">

                        <span class="nav-icon">◉</span>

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
                        aria-label="Ciutkan atau buka sidebar">
                        ☰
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
                        <span class="status-dot"></span>
                        Session Active
                    </span>

                    <button
                        type="button"
                        class="theme-toggle"
                        id="themeToggle"
                        aria-label="Ganti tema">
                        <span id="themeIcon">☾</span>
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
            <main class="content-area">

                <?php if ($isOverview): ?>

                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">FINANCIAL OVERVIEW</span>
                            <h1>Ringkasan</h1>
                            <p>
                                Pantau aktivitas dan status rekonsiliasi keuangan.
                            </p>
                        </div>

                        <a href="dashboard.php?view=transactions" class="primary-button">
                            + Kelola Transaksi
                        </a>
                    </div>

                    <div class="demo-notice">
                        <strong>DATABASE CONNECTED</strong>
                        <span>
                            Dashboard menampilkan data dari database ReconBank.
                            Data yang digunakan merupakan data simulasi pengujian.
                        </span>
                    </div>


                    <!-- SUMMARY CARDS -->
                    <section class="summary-grid">

                        <article class="summary-card">
                            <div class="summary-card-top">
                                <span>Total Transaksi</span>
                                <span class="summary-icon">▤</span>
                            </div>
                            <strong><?= number_format($dashboard['total_transactions']) ?></strong>
                            <small>Internal dan bank statement</small>
                        </article>

                        <article class="summary-card">
                            <div class="summary-card-top">
                                <span>Matched</span>
                                <span class="summary-icon success">✓</span>
                            </div>
                            <strong><?= number_format($dashboard['matched']) ?></strong>
                            <small>Transaksi berhasil dicocokkan</small>
                        </article>

                        <article class="summary-card">
                            <div class="summary-card-top">
                                <span>Pending Review</span>
                                <span class="summary-icon warning">!</span>
                            </div>
                            <strong><?= number_format($dashboard['pending_review']) ?></strong>
                            <small>Menunggu pemeriksaan manual</small>
                        </article>

                        <article class="summary-card">
                            <div class="summary-card-top">
                                <span>Discrepancy</span>
                                <span class="summary-icon danger">×</span>
                            </div>
                            <strong><?= number_format($dashboard['discrepancy']) ?></strong>
                            <small>Ditemukan perbedaan transaksi</small>
                        </article>

                        <article class="summary-card">
                            <div class="summary-card-top">
                                <span>Unmatched</span>
                                <span class="summary-icon danger">×</span>
                            </div>
                            <strong><?= number_format($dashboard['unmatched']) ?></strong>
                            <small>Belum memiliki pasangan transaksi</small>
                        </article>

                    </section>



                    <!-- LOWER CONTENT -->
                    <section class="dashboard-grid">


                        <article class="panel">
                            <div class="panel-heading">
                                <div>
                                    <h2>Proses Rekonsiliasi Terbaru</h2>
                                    <p>Informasi proses terakhir dari database</p>
                                </div>
                            </div>

                            <?php if ($dashboard['run_id'] !== null): ?>

                                <div class="system-info">
                                    <span>ID Rekonsiliasi</span>
                                    <strong>
                                        #<?= e((string) $dashboard['run_id']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Status Proses</span>
                                    <strong>
                                        <?= e((string) $dashboard['run_status']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Periode Mulai</span>
                                    <strong>
                                        <?= e((string) $dashboard['period_start']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Periode Selesai</span>
                                    <strong>
                                        <?= e((string) $dashboard['period_end']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Transaksi Internal</span>
                                    <strong>
                                        <?= number_format($dashboard['total_internal']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Mutasi Bank</span>
                                    <strong>
                                        <?= number_format($dashboard['total_bank']) ?>
                                    </strong>
                                </div>

                                <div class="system-info">
                                    <span>Waktu Eksekusi</span>
                                    <strong>
                                        <?= e((string) $dashboard['executed_at']) ?>
                                    </strong>
                                </div>

                            <?php else: ?>

                                <p>
                                    Belum terdapat proses rekonsiliasi.
                                    Silakan lakukan proses rekonsiliasi pertama.
                                </p>

                            <?php endif; ?>
                        </article>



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
                        <span class="coming-soon-icon">⌁</span>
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
                    class="<?= $activeView === 'overview' ? 'active' : '' ?>">
                    <span>▦</span>
                    <small>Ringkasan</small>
                </a>

                <a href="dashboard.php?view=results"
                    class="<?= $activeView === 'results' ? 'active' : '' ?>">
                    <span>⇄</span>
                    <small>Hasil</small>
                </a>


                <?php if ($canReview): ?>

                    <a class="nav-item <?= $activeView === 'audit' ? 'active' : '' ?>"
                        href="dashboard.php?view=audit"
                        title="Riwayat Pemeriksaan">

                        <span class="nav-icon">◷</span>
                        <span class="nav-label">Riwayat Pemeriksaan</span>

                    </a>

                <?php endif; ?>


                <a href="dashboard.php?view=reports"
                    class="<?= $activeView === 'reports' ? 'active' : '' ?>">
                    <span>⇩</span>
                    <small>Export</small>
                </a>


                <?php if ($canReview): ?>

                    <a href="dashboard.php?view=system_audit"
                        class="<?= $activeView === 'system_audit' ? 'active' : '' ?>">

                        <span>◉</span>
                        <small>Audit</small>

                    </a>

                <?php endif; ?>


            </nav>

        </div>

    </div>

    <script src="assets/js/dashboard.js"></script>

</body>

</html>