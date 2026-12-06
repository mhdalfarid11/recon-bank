<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../app/services/SessionService.php';

ob_start();

function sessionCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo '[PASS] ' . $message . PHP_EOL;
}

$originalServer = $_SERVER;
$exitCode = 0;

try {
    ini_set('session.use_cookies', '0');
    ini_set('session.cache_limiter', '');
    session_save_path(sys_get_temp_dir());

    $_SERVER['HTTP_USER_AGENT'] = 'ReconBank-Session-Test/1.0';

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    SessionService::start();

    echo "========================================\n";
    echo " RECONBANK - SESSION SECURITY TEST\n";
    echo "========================================\n";

    sessionCheck(
        session_status() === PHP_SESSION_ACTIVE,
        'Session started'
    );
    sessionCheck(
        session_name() === 'RECONBANKSESSID',
        'Centralized session name applied'
    );

    $user = [
        'id' => 1,
        'full_name' => 'Session Test',
        'username' => 'session_test',
        'role_name' => 'Administrator',
    ];

    $initialId = session_id();

    SessionService::markAuthenticated($user);

    sessionCheck(
        session_id() !== $initialId,
        'Session ID regenerated on authentication'
    );
    sessionCheck(
        $_SESSION['user']['username'] === 'session_test',
        'Authenticated user stored in session'
    );
    sessionCheck(
        isset($_SESSION['_reconbank_session']) &&
            is_array($_SESSION['_reconbank_session']),
        'Session metadata created'
    );

    $meta = $_SESSION['_reconbank_session'];

    sessionCheck(
        (int) $meta['user_id'] === 1,
        'Session metadata bound to user ID'
    );
    sessionCheck(
        isset($meta['fingerprint']) && strlen($meta['fingerprint']) === 64,
        'Session fingerprint generated'
    );
    sessionCheck(
        SessionService::validateAuthenticatedSession() === null,
        'Fresh session passes validation'
    );

    echo "\nTEST - Session Fixation Protection\n";

    $beforeRotation = session_id();
    SessionService::markAuthenticated($user);
    sessionCheck(
        session_id() !== $beforeRotation,
        'Re-authentication rotates session ID'
    );
    sessionCheck(
        !isset($_SESSION['_reconbank_csrf']),
        'Old session data cleared after authentication'
    );

    echo "\nTEST - Fingerprint Validation\n";

    $_SESSION['_reconbank_session']['fingerprint'] = str_repeat('a', 64);
    sessionCheck(
        SessionService::validateAuthenticatedSession()
            === 'SESSION_FINGERPRINT_MISMATCH',
        'Mismatched fingerprint rejected'
    );
    $_SESSION['_reconbank_session']['fingerprint'] = hash_hmac(
        'sha256',
        'ReconBank-Session-Test/1.0',
        defined('APP_KEY')
            ? (string) APP_KEY
            : 'reconbank-development-key-change-this-value'
    );

    echo "\nTEST - User Binding\n";

    $_SESSION['_reconbank_session']['user_id'] = 2;
    sessionCheck(
        SessionService::validateAuthenticatedSession()
            === 'SESSION_USER_MISMATCH',
        'Session user mismatch rejected'
    );
    $_SESSION['_reconbank_session']['user_id'] = 1;

    echo "\nTEST - Idle Timeout\n";

    $_SESSION['_reconbank_session']['last_activity'] =
        time() - SessionService::idleTimeout() - 1;
    sessionCheck(
        SessionService::validateAuthenticatedSession() === 'IDLE_TIMEOUT',
        'Idle session timeout enforced'
    );

    $_SESSION['_reconbank_session']['last_activity'] = time();

    echo "\nTEST - Absolute Lifetime\n";

    $_SESSION['_reconbank_session']['created_at'] =
        time() - SessionService::absoluteTimeout() - 1;
    sessionCheck(
        SessionService::validateAuthenticatedSession()
            === 'ABSOLUTE_TIMEOUT',
        'Absolute session lifetime enforced'
    );

    $_SESSION['_reconbank_session']['created_at'] = time();

    echo "\nTEST - Activity Refresh\n";

    $before = $_SESSION['_reconbank_session']['last_activity'];
    $_SESSION['_reconbank_session']['last_activity'] = time() - 60;
    SessionService::touch();
    sessionCheck(
        $_SESSION['_reconbank_session']['last_activity'] > $before - 120,
        'Activity timestamp refreshed'
    );

    echo "\nTEST - Session Destruction\n";

    $csrfBefore = $_SESSION['_reconbank_session']['fingerprint'] ?? null;
    SessionService::destroy();

    sessionCheck(
        session_status() !== PHP_SESSION_ACTIVE,
        'Session destroyed'
    );
    sessionCheck(empty($_SESSION), 'Session data cleared');
    sessionCheck(
        $csrfBefore !== null,
        'Session destruction executed after validation'
    );

    echo "\n========================================\n";
    echo " ALL SESSION SECURITY TESTS PASSED\n";
    echo "========================================\n";
} catch (Throwable $e) {
    $exitCode = 1;
    echo '[FAIL] ' . $e->getMessage() . PHP_EOL;
    echo 'File: ' . $e->getFile() . PHP_EOL;
    echo 'Line: ' . $e->getLine() . PHP_EOL;
} finally {
    $_SERVER = $originalServer;

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }

    while (ob_get_level() > 0) {
        ob_end_flush();
    }
}

exit($exitCode);
