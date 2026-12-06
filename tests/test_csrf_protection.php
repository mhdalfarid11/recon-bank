<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/CsrfService.php';

function csrfCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

$exitCode = 0;

try {
    ini_set('session.use_cookies', '0');
    ini_set('session.cache_limiter', '');
    session_save_path(sys_get_temp_dir());

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    SessionService::start();

    echo "========================================\n";
    echo " RECONBANK - CSRF PROTECTION TEST\n";
    echo "========================================\n";

    echo "\nTEST - Token Generation\n";

    $loginToken = CsrfService::token('login');

    csrfCheck(
        strlen($loginToken) === 64 && ctype_xdigit($loginToken),
        'Token is 64 hexadecimal characters'
    );
    csrfCheck(
        CsrfService::token('login') === $loginToken,
        'Token is stable within the same context'
    );

    $importToken = CsrfService::token('import');

    csrfCheck(
        $importToken !== $loginToken,
        'Token is unique per context'
    );

    echo "\nTEST - Valid Token\n";

    csrfCheck(
        CsrfService::validate($loginToken, 'login'),
        'Correct token accepted'
    );
    csrfCheck(
        !CsrfService::validate($importToken, 'login'),
        'Token from another context rejected'
    );

    echo "\nTEST - Invalid Token\n";

    $invalidTokens = [
        'Missing token' => null,
        'Empty token' => '',
        'Too short' => substr($loginToken, 0, 63),
        'Too long' => $loginToken . 'a',
        'Non hexadecimal' => str_repeat('z', 64),
        'Array token' => [$loginToken],
        'Wrong token' => str_repeat('a', 64),
    ];

    foreach ($invalidTokens as $label => $token) {
        csrfCheck(
            !CsrfService::validate($token, 'login'),
            $label . ' rejected'
        );
    }

    echo "\nTEST - Token Rotation\n";

    $rotated = CsrfService::rotate('login');

    csrfCheck($rotated !== $loginToken, 'Token rotated');
    csrfCheck(
        !CsrfService::validate($loginToken, 'login'),
        'Old token rejected after rotation'
    );
    csrfCheck(
        CsrfService::validate($rotated, 'login'),
        'New token accepted after rotation'
    );

    echo "\nTEST - Token Clear\n";

    CsrfService::clear('login');

    $newToken = CsrfService::token('login');

    csrfCheck(
        $newToken !== $rotated,
        'Cleared context generates a fresh token'
    );

    echo "\nTEST - Expected Token Validation\n";

    $expected = CsrfService::generateToken();

    csrfCheck(
        CsrfService::validateExpected($expected, $expected),
        'Matching expected token accepted'
    );
    csrfCheck(
        !CsrfService::validateExpected(substr($expected, 0, 10), $expected),
        'Malformed expected token rejected'
    );
    csrfCheck(
        !CsrfService::validateExpected(null, $expected),
        'Missing expected token rejected'
    );

    echo "\nTEST - Invalid Context\n";

    try {
        CsrfService::token('invalid context!');
        throw new RuntimeException('Invalid context was accepted.');
    } catch (InvalidArgumentException $e) {
        csrfCheck(true, 'Invalid context rejected');
    }

    CsrfService::clear();
    SessionService::destroy();

    echo "\n========================================\n";
    echo " ALL CSRF PROTECTION TESTS PASSED\n";
    echo "========================================\n";
} catch (Throwable $e) {
    $exitCode = 1;
    echo '[FAIL] ' . $e->getMessage() . PHP_EOL;
    echo 'File: ' . $e->getFile() . PHP_EOL;
    echo 'Line: ' . $e->getLine() . PHP_EOL;
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }
}

exit($exitCode);
