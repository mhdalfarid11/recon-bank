<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

ob_start();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../app/services/ReviewService.php';
require_once __DIR__ . '/../app/services/SessionService.php';

if ($argc < 5) {
    exit("Gunakan: php test_review_service.php username match_id decision reason\n");
}

$username = $argv[1];
$matchId = (int) $argv[2];
$decision = $argv[3];
$reason = $argv[4];

$pdo = Database::connect();

$stmt = $pdo->prepare("
    SELECT id
    FROM users
    WHERE username = :username
    LIMIT 1
");

$stmt->execute(['username' => $username]);
$user = $stmt->fetch();

if (!$user) {
    exit("FAIL: Pengguna tidak ditemukan.\n");
}

SessionService::markAuthenticated([
    'id' => (int) $user['id']
]);

try {
    $result = ReviewService::submitDecision(
        $matchId,
        $decision,
        $reason
    );

    echo "PASS: Keputusan berhasil disimpan.\n";
    echo "Match ID: " . $result['match_id'] . "\n";
    echo "Decision: " . $result['decision'] . "\n";
    echo "Reviewed By: " . $result['reviewed_by'] . "\n";
} catch (Throwable $e) {
    echo "FAIL: " . $e->getMessage() . "\n";

    ob_end_flush();
    exit(1);
}

ob_end_flush();
exit(0);
