
<?php

require_once __DIR__ . '/../app/services/Database.php';

try {
    $pdo = Database::connect();

    $newPassword = 'ReconBank@2026';
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        UPDATE users
        SET password_hash = :password_hash
        WHERE username = :username
    ");

    $stmt->execute([
        'password_hash' => $newHash,
        'username' => 'finance_test'
    ]);

    if ($stmt->rowCount() > 0) {
        echo "PASSWORD RESET SUCCESS\n";
        echo "Username: finance_test\n";
    } else {
        echo "Password tidak berubah atau akun tidak ditemukan.\n";
    }
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
