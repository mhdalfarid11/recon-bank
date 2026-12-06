<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

return [
    'host'     => env('DB_HOST', '127.0.0.1'),
    'port'     => env_int('DB_PORT', 3306),
    'database' => env('DB_DATABASE', 'reconbank_db'),
    'username' => env('DB_USERNAME', 'reconbank_app'),
    'password' => env('DB_PASSWORD', ''),
    'charset'  => env('DB_CHARSET', 'utf8mb4'),
];
