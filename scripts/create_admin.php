<?php

declare(strict_types=1);

/**
 * Membuat akun Administrator pertama atau menambahkan administrator baru.
 *
 * Penggunaan:
 *   php scripts/create_admin.php <username> <email> [full_name]
 *
 * Password dibaca dari environment ADMIN_PASSWORD. Jika tidak tersedia,
 * script akan meminta input melalui STDIN.
 *
 * Script ini hanya boleh dijalankan melalui CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/Database.php';

if ($argc < 3) {
    fwrite(
        STDERR,
        "Penggunaan: php scripts/create_admin.php <username> <email> [full_name]\n"
    );
    exit(1);
}

$username = trim((string) $argv[1]);
$email = trim((string) $argv[2]);
$fullName = isset($argv[3])
    ? trim((string) $argv[3])
    : 'Administrator';

if (preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username) !== 1) {
    fwrite(STDERR, "Username harus 3-50 karakter alfanumerik/underscore.\n");
    exit(1);
}

if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Format email tidak valid.\n");
    exit(1);
}

$password = getenv('ADMIN_PASSWORD');

if ($password === false || $password === '') {
    fwrite(STDOUT, "Password administrator: ");
    $password = trim((string) fgets(STDIN));
}

if (strlen($password) < 12) {
    fwrite(STDERR, "Password minimal 12 karakter.\n");
    exit(1);
}

try {
    $pdo = Database::connect();

    $roleStmt = $pdo->prepare("
        SELECT id FROM roles WHERE role_name = 'Administrator' LIMIT 1
    ");
    $roleStmt->execute();
    $roleId = (int) $roleStmt->fetchColumn();

    if ($roleId <= 0) {
        throw new RuntimeException(
            'Role Administrator tidak ditemukan. Jalankan database/seed.sql.'
        );
    }

    $check = $pdo->prepare("
        SELECT id FROM users
        WHERE username = :username OR email = :email
        LIMIT 1
    ");
    $check->execute([
        'username' => $username,
        'email' => $email,
    ]);

    if ($check->fetchColumn()) {
        throw new RuntimeException(
            'Username atau email sudah digunakan.'
        );
    }

    $insert = $pdo->prepare("
        INSERT INTO users (
            role_id,
            full_name,
            username,
            email,
            password_hash,
            status
        ) VALUES (
            :role_id,
            :full_name,
            :username,
            :email,
            :password_hash,
            'ACTIVE'
        )
    ");

    $insert->execute([
        'role_id' => $roleId,
        'full_name' => $fullName,
        'username' => $username,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    fwrite(
        STDOUT,
        "Administrator berhasil dibuat: " . $username . PHP_EOL
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal membuat administrator: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
