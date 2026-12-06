<?php

ob_start();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../app/services/Authorization.php';
require_once __DIR__ . '/../app/services/SessionService.php';

if ($argc < 3) {
    exit("Gunakan: php test_authorization.php username role_yang_diizinkan\n");
}

$username = $argv[1];
$allowedRole = $argv[2];

$pdo = Database::connect();

$stmt = $pdo->prepare("
    SELECT id FROM users
    WHERE username = :username
    LIMIT 1
");

$stmt->execute(['username' => $username]);
$user = $stmt->fetch();

if (!$user) {
    exit("FAIL: Pengguna tidak ditemukan.\n");
}

$_SESSION['user'] = [
    'id' => (int) $user['id']
];

SessionService::markAuthenticated([
    'id' => (int) $user['id']
]);

$authorizedUser = Authorization::requireRole([$allowedRole]);

echo "PASS: {$authorizedUser['username']} memiliki akses {$allowedRole}.\n";

ob_end_flush();
