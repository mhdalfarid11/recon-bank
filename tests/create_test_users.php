<?php

require_once __DIR__ . '/../app/services/Database.php';

$pdo = Database::connect();

$users = [
    [
        'role_id' => 1,
        'full_name' => 'Administrator Test',
        'username' => 'admin_test',
        'email' => 'admin_test@reconbank.local',
        'password' => 'AdminRB#2026!'
    ],
    [
        'role_id' => 3,
        'full_name' => 'Auditor Test',
        'username' => 'auditor_test',
        'email' => 'auditor_test@reconbank.local',
        'password' => 'AuditorRB#2026!'
    ]
];

$sql = "
    INSERT INTO users
        (role_id, full_name, username, email, password_hash, status)
    VALUES
        (:role_id, :full_name, :username, :email, :password_hash, 'ACTIVE')
";

$stmt = $pdo->prepare($sql);

foreach ($users as $user) {
    $check = $pdo->prepare("
        SELECT id FROM users
        WHERE username = :username OR email = :email
        LIMIT 1
    ");

    $check->execute([
        'username' => $user['username'],
        'email' => $user['email']
    ]);

    if ($check->fetch()) {
        echo "SKIP: {$user['username']} sudah tersedia.\n";
        continue;
    }

    $stmt->execute([
        'role_id' => $user['role_id'],
        'full_name' => $user['full_name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'password_hash' => password_hash(
            $user['password'],
            PASSWORD_DEFAULT
        )
    ]);

    echo "CREATED: {$user['username']} berhasil dibuat.\n";
}

echo "\nProses selesai.\n";
