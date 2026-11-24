<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/Database.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/Authorization.php';
require_once __DIR__ . '/../app/services/ReviewService.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Hanya menerima pengiriman formulir POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('405 - Method Not Allowed.');
}

// Pastikan pengguna sudah login dan memiliki hak pemeriksaan.
Authorization::requireRole(['Administrator', 'Auditor']);

// Validasi token CSRF.
$sessionToken = $_SESSION['csrf_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    $_SESSION['review_flash'] = [
        'type' => 'error',
        'message' => 'Permintaan tidak valid atau sesi formulir telah berakhir. Silakan coba kembali.'
    ];

    header('Location: dashboard.php?view=audit');
    exit;
}

// Ambil data formulir.
$matchId = filter_var(
    $_POST['match_id'] ?? null,
    FILTER_VALIDATE_INT
);

$decision = strtoupper(trim((string) ($_POST['decision'] ?? '')));
$reason = trim((string) ($_POST['reason'] ?? ''));

try {
    if ($matchId === false || $matchId === null || $matchId < 1) {
        throw new InvalidArgumentException('ID pemeriksaan tidak valid.');
    }

    if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
        throw new InvalidArgumentException('Keputusan pemeriksaan tidak valid.');
    }

    if ($reason === '') {
        throw new InvalidArgumentException('Alasan pemeriksaan wajib diisi.');
    }

    ReviewService::submitDecision(
        (int) $matchId,
        $decision,
        $reason
    );

    $_SESSION['review_flash'] = [
        'type' => 'success',
        'message' => 'Keputusan pemeriksaan berhasil disimpan.'
    ];
} catch (Throwable $e) {
    $_SESSION['review_flash'] = [
        'type' => 'error',
        'message' => $e->getMessage()
    ];
}

// Redirect untuk mencegah pengiriman formulir berulang.
header('Location: dashboard.php?view=audit');
exit;
