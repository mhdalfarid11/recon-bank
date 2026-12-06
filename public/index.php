<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/services/AuthService.php';
require_once __DIR__ . '/../app/services/CsrfService.php';

SessionService::start();

// Validasi session yang sudah ada, termasuk idle dan absolute timeout.
if (AuthService::currentUser() !== null) {
    header('Location: dashboard.php');
    exit;
}

$csrfToken = CsrfService::token('login');
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!CsrfService::validate($submittedToken, 'login')) {
        http_response_code(403);

        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if (is_string($username)) {
            $username = trim($username);
        }

        if (
            !is_string($username) ||
            !is_string($password) ||
            $username === '' ||
            $password === ''
        ) {
            $error = 'Username dan password wajib diisi.';
        } else {
            try {
                if (AuthService::login($username, $password)) {
                    header('Location: dashboard.php');
                    exit;
                }

                $error = 'Username atau password tidak valid.';
            } catch (Throwable $e) {
                error_log(
                    'ReconBank login error: ' . get_class($e)
                );

                $error = 'Terjadi kesalahan sistem. Silakan coba kembali.';
            }
        }
    }
}

require __DIR__ . '/../views/pages/login.php';
