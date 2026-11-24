<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/DashboardService.php';
require_once __DIR__ . '/../app/services/TransactionService.php';
require_once __DIR__ . '/../app/services/ReviewService.php';
require_once __DIR__ . '/../app/services/Authorization.php';



if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
// Token CSRF untuk formulir pemeriksaan manual.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user = AuthService::currentUser();

if (!$user) {
    header('Location: index.php');
    exit;
}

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
    if (!$canReview) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses ke halaman pemeriksaan.');
    }

    // Verifikasi ulang hak akses berdasarkan data terbaru di database.
    Authorization::requireRole(['Administrator', 'Auditor']);

    $summary = ReviewService::getReviewSummary();
    $pending = ReviewService::getPendingReviews(100, 0);
    $history = ReviewService::getReviewHistory(100, 0);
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

                    <a href="logout.php" class="logout-button">
                        Keluar
                    </a>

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

                <?php elseif ($activeView === 'audit'): ?>

                    <?php require __DIR__ . '/../views/pages/manual_review.php'; ?>

                <?php elseif ($activeView === 'results'): ?>

                    <?php require __DIR__ . '/../views/pages/reconciliation_results.php'; ?>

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

                <a href="dashboard.php?view=audit"
                    class="<?= $activeView === 'audit' ? 'active' : '' ?>">
                    <span>◷</span>
                    <small>Riwayat</small>
                </a>

                <a href="dashboard.php?view=reports"
                    class="<?= $activeView === 'reports' ? 'active' : '' ?>">
                    <span>⇩</span>
                    <small>Export</small>
                </a>

            </nav>

        </div>

    </div>

    <script src="assets/js/dashboard.js"></script>

</body>

</html>