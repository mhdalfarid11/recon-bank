<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/Authorization.php';
require_once __DIR__ . '/../app/services/ReviewService.php';
require_once __DIR__ . '/../app/services/CsrfService.php';

// Hanya menerima pengiriman formulir POST.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('405 - Method Not Allowed.');
}

// Pastikan pengguna sudah login dan memiliki hak pemeriksaan.
$user = Authorization::requireRole(['Administrator', 'Auditor']);

// Validasi token CSRF terpusat.
if (!CsrfService::validate($_POST['csrf_token'] ?? null, 'manual_review')) {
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
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$decision = strtoupper(trim((string) ($_POST['decision'] ?? '')));
$reason = trim((string) ($_POST['reason'] ?? ''));

try {
    if ($matchId === false || $matchId === null) {
        throw new InvalidArgumentException('ID pemeriksaan tidak valid.');
    }

    if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
        throw new InvalidArgumentException('Keputusan pemeriksaan tidak valid.');
    }

    if ($reason === '') {
        throw new InvalidArgumentException('Alasan pemeriksaan wajib diisi.');
    }

    if (mb_strlen($reason, 'UTF-8') > 2000) {
        throw new InvalidArgumentException(
            'Alasan pemeriksaan maksimal 2000 karakter.'
        );
    }

    ReviewService::submitDecision(
        (int) $matchId,
        $decision,
        $reason
    );

    // Token pemeriksaan dirotasi setelah aksi sensitif berhasil.
    CsrfService::rotate('manual_review');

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
