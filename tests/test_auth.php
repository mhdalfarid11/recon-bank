
<?php

require_once __DIR__ . '/../app/services/AuthService.php';

$username = 'finance_test';
$password = 'ReconBank@2026';

try {
    $user = AuthService::authenticate($username, $password);

    if ($user !== null) {
        echo "====================================\n";
        echo "       RECONBANK AUTH TEST\n";
        echo "====================================\n";
        echo "Authentication : SUCCESS\n";
        echo "Username     : " . $user['username'] . "\n";
        echo "Full Name    : " . $user['full_name'] . "\n";
        echo "Role         : " . $user['role_name'] . "\n";
        echo "====================================\n";
    } else {
        echo "AUTHENTICATION FAILED\n";
        echo "Username, password, atau status akun tidak valid.\n";
    }
} catch (Throwable $e) {
    echo "AUTHENTICATION ERROR\n";
    echo $e->getMessage() . "\n";
}
