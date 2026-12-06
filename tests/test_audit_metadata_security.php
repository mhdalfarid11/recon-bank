<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ .
    '/../app/services/AuditLogService.php';

try {
    echo "========================================\n";
    echo " RECONBANK - METADATA SECURITY TEST\n";
    echo "========================================\n";

    $method = new ReflectionMethod(
        AuditLogService::class,
        'getSafeDetails'
    );

    $method->setAccessible(true);

    // Seluruh nilai berikut merupakan data simulasi.
    $input = [
        'module' => 'REPORTING',
        'status' => 'SUCCESS',
        'format' => 'PDF',
        'total_runs' => 4,

        'password' => 'TEST_SECRET',
        'password_hash' => 'TEST_HASH',
        'token' => 'TEST_TOKEN',
        'csrf_token' => 'TEST_CSRF',
        'session_id' => 'TEST_SESSION',
        'db_password' => 'TEST_DB_PASSWORD',
        'review_reason' => 'TEST_PRIVATE_REASON',
        'message' => 'TEST_PRIVATE_MESSAGE',

        'filters' => [
            'account_id' => 1,
            'date_from' => '2026-11-23',
            'date_to' => '2026-11-24',
            'status' => 'COMPLETED',
            'password' => 'TEST_NESTED_SECRET',
            'token' => 'TEST_NESTED_TOKEN'
        ]
    ];

    $expected = [
        'module' => 'REPORTING',
        'status' => 'SUCCESS',
        'format' => 'PDF',
        'total_runs' => 4,
        'filters' => [
            'account_id' => 1,
            'date_from' => '2026-11-23',
            'date_to' => '2026-11-24',
            'status' => 'COMPLETED'
        ]
    ];

    $safe = $method->invoke(null, $input);

    if ($safe != $expected) {
        throw new RuntimeException(
            'Unexpected metadata fields detected.'
        );
    }

    echo "[PASS] Allowed metadata preserved\n";
    echo "[PASS] Sensitive metadata excluded\n";
    echo "[PASS] Nested filter metadata protected\n";

    // Pastikan field scalar tidak menerima array.
    $invalid = $method->invoke(null, [
        'module' => [
            'password' => 'TEST_SECRET'
        ],
        'filters' => [
            'account_id' => [
                'token' => 'TEST_TOKEN'
            ]
        ]
    ]);

    if (
        isset($invalid['module']) ||
        isset($invalid['filters']['account_id'])
    ) {
        throw new RuntimeException(
            'Unexpected nested value accepted.'
        );
    }

    echo "[PASS] Invalid nested values excluded\n";

    echo "========================================\n";
    echo " ALL METADATA SECURITY TESTS PASSED\n";
    echo "========================================\n";

    exit(0);
} catch (Throwable $e) {
    echo '[FAIL] ' . $e->getMessage() . PHP_EOL;
    exit(1);
}
