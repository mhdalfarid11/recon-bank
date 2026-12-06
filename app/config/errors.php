<?php

declare(strict_types=1);

/**
 * Konfigurasi error handling development dan production.
 *
 * Detail exception hanya ditampilkan ketika APP_DEBUG aktif. Pada
 * production, pengguna menerima halaman error generik dan detail
 * dicatat ke error log server.
 */
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

set_exception_handler(static function (Throwable $exception): void {
    error_log(sprintf(
        '[ReconBank] Unhandled %s: %s in %s:%d',
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    if (PHP_SAPI === 'cli') {
        fwrite(
            STDERR,
            'ReconBank error: ' . $exception->getMessage() . PHP_EOL
        );
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }

    if (APP_DEBUG) {
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">';
        echo '<title>ReconBank - Application Error</title></head><body>';
        echo '<h1>Application Error</h1>';
        echo '<p><strong>' . htmlspecialchars(
            get_class($exception),
            ENT_QUOTES,
            'UTF-8'
        ) . '</strong></p>';
        echo '<p>' . htmlspecialchars(
            $exception->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        ) . '</p>';
        echo '<p>' . htmlspecialchars(
            $exception->getFile() . ':' . $exception->getLine(),
            ENT_QUOTES,
            'UTF-8'
        ) . '</p>';
        echo '</body></html>';
    } else {
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">';
        echo '<title>ReconBank - Server Error</title></head><body>';
        echo '<h1>Terjadi kesalahan pada server</h1>';
        echo '<p>Permintaan tidak dapat diproses. Silakan coba kembali.</p>';
        echo '</body></html>';
    }

    exit(1);
});
