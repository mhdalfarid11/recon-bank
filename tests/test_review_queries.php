<?php

ob_start();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../app/services/ReviewService.php';
require_once __DIR__ . '/../app/services/SessionService.php';

if ($argc < 2) {
    exit("Gunakan: php test_review_queries.php username\n");
}

$username = $argv[1];

$pdo = Database::connect();

$stmt = $pdo->prepare("
    SELECT id
    FROM users
    WHERE username = :username
    LIMIT 1
");

$stmt->execute([
    'username' => $username
]);

$user = $stmt->fetch();

if (!$user) {
    exit("FAIL: Pengguna tidak ditemukan.\n");
}

SessionService::markAuthenticated([
    'id' => (int) $user['id']
]);

try {
    echo "=== REVIEW SUMMARY ===\n";

    $summary = ReviewService::getReviewSummary();

    print_r($summary);

    echo "\n=== PENDING REVIEWS ===\n";

    $pending = ReviewService::getPendingReviews(100, 0);

    echo "Total data: " . count($pending) . "\n";

    foreach ($pending as $row) {
        echo "Match ID: " . $row['match_id']
            . " | Status: " . $row['review_status']
            . " | Internal ID: " . ($row['internal_id'] ?? '-')
            . " | Bank ID: " . ($row['bank_id'] ?? '-')
            . "\n";
    }

    echo "\n=== REVIEW HISTORY ===\n";

    $history = ReviewService::getReviewHistory(100, 0);

    echo "Total data: " . count($history) . "\n";

    foreach ($history as $row) {
        echo "Match ID: " . $row['match_id']
            . " | Decision: " . $row['review_status']
            . " | Reviewer: " . ($row['reviewer_name'] ?? '-')
            . "\n";
    }

    echo "\nPASS: Seluruh fungsi pengambilan data berhasil dijalankan.\n";
} catch (Throwable $e) {
    echo "\nFAIL: " . $e->getMessage() . "\n";
}

ob_end_flush();
