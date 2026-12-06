<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

define('APP_NAME', env('APP_NAME', 'ReconBank'));
define(
    'APP_FULL_NAME',
    env('APP_FULL_NAME', 'Bank Reconciliation Management System')
);

define('APP_ENV', env('APP_ENV', 'development'));
define(
    'APP_DEBUG',
    env_bool('APP_DEBUG', APP_ENV === 'development')
);

/**
 * Kunci aplikasi digunakan untuk fingerprint session dan token internal.
 * Ganti nilai ini pada production melalui environment.
 */
define(
    'APP_KEY',
    env('APP_KEY', 'reconbank-development-key-change-this-value')
);

define('APP_URL', env('APP_URL', 'http://localhost/ReconBank/public'));

define(
    'APP_TIMEZONE',
    env('APP_TIMEZONE', 'Asia/Jakarta')
);

date_default_timezone_set(APP_TIMEZONE);

require_once __DIR__ . '/errors.php';
