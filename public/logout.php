<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/CsrfService.php';

// Logout hanya menerima POST request.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('405 - Method Not Allowed');
}

$user = AuthService::currentUser();

// Pengguna yang sudah logout tidak dicatat ulang.
if (!$user) {
    header('Location: index.php', true, 303);
    exit;
}

if (!CsrfService::validate($_POST['csrf_token'] ?? null, 'logout')) {
    http_response_code(403);
    exit('403 - Permintaan logout tidak valid.');
}

try {
    // Explicit manual logout.
    AuthService::logout(true);
} catch (Throwable $e) {
    error_log(
        'ReconBank logout error: ' . get_class($e)
    );

    http_response_code(500);
    exit('Terjadi kesalahan saat mengakhiri session.');
}

header('Location: index.php', true, 303);
exit;
