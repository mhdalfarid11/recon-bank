<?php

declare(strict_types=1);

/**
 * Mengembalikan password akun pengujian ke kredensial yang terdokumentasi.
 *
 * Penggunaan:
 *   php tests/reset_test_password.php
 *
 * Script ini hanya untuk environment development/testing. Jangan dijalankan
 * pada database production.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/Database.php';

if (env('APP_ENV') === 'production') {
    fwrite(STDERR, "Ditolak: script ini tidak boleh dijalankan pada production.\n");
    exit(1);
}

$credentials = [
    'finance_test' => 'ReconBank@2026',
    'admin_test' => 'AdminRB#2026!',
    'auditor_test' => 'AuditorRB#2026!',
];

$exitCode = 0;

try {
    $pdo = Database::connect();

    $stmt = $pdo->prepare("
        UPDATE users
        SET password_hash = :password_hash
        WHERE username = :username
    ");

    foreach ($credentials as $username => $password) {
        $stmt->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'username' => $username,
        ]);

        if ($stmt->rowCount() > 0) {
            echo 'PASSWORD RESET: ' . $username . PHP_EOL;
        } else {
            echo 'SKIP (tidak ditemukan/tidak berubah): ' . $username . PHP_EOL;
        }
    }

    echo PHP_EOL . 'Selesai. Gunakan password sesuai tests/create_test_users.php.' . PHP_EOL;
} catch (Throwable $e) {
    $exitCode = 1;
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
}

exit($exitCode);
