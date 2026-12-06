<?php

declare(strict_types=1);

/**
 * Menjalankan seluruh test script ReconBank.
 *
 * Penggunaan: php tests/run_all.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

$tests = glob(__DIR__ . '/test_*.php');

if ($tests === false || $tests === []) {
    fwrite(STDERR, "Tidak ada test yang ditemukan.\n");
    exit(1);
}

sort($tests);

$failed = [];
$skipped = [];
$passed = 0;
$startedAt = microtime(true);

foreach ($tests as $test) {
    $name = basename($test);

    echo PHP_EOL . ">>> " . $name . PHP_EOL;

    $descriptorSpec = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open(
        [PHP_BINARY, $test],
        $descriptorSpec,
        $pipes,
        dirname(__DIR__)
    );

    if (!is_resource($process)) {
        $failed[] = [$name, 'Unable to start process'];
        continue;
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);

    fclose($pipes[1]);
    fclose($pipes[2]);

    $exitCode = proc_close($process);
    $output = $stdout . $stderr;

    echo $stdout;

    if ($stderr !== '') {
        echo $stderr;
    }

    $requiresArguments = strpos($output, 'Gunakan: php ') !== false;

    if ($requiresArguments) {
        $skipped[] = $name;
        echo '[RUNNER] SKIPPED: requires CLI arguments' . PHP_EOL;
        continue;
    }

    $failureMarkers = [
        '[FAIL]',
        'FAIL:',
        'Fatal error',
        'Uncaught ',
        '401 - Unauthorized',
        '403 - Forbidden',
    ];

    $outputFailed = false;

    foreach ($failureMarkers as $marker) {
        if (strpos($output, $marker) !== false) {
            $outputFailed = true;
            break;
        }
    }

    if ($exitCode === 0 && !$outputFailed) {
        $passed++;
    } else {
        $failed[] = [
            $name,
            'Exit code: ' . $exitCode .
                ($outputFailed ? ' (failure marker in output)' : ''),
        ];
        echo '[RUNNER] FAILED: ' . $name . PHP_EOL;
    }
}

$duration = round(microtime(true) - $startedAt, 2);

echo PHP_EOL . str_repeat('=', 50) . PHP_EOL;
echo 'TOTAL TESTS : ' . count($tests) . PHP_EOL;
echo 'PASSED      : ' . $passed . PHP_EOL;
echo 'SKIPPED     : ' . count($skipped) . PHP_EOL;
echo 'FAILED      : ' . count($failed) . PHP_EOL;
echo 'DURATION    : ' . $duration . 's' . PHP_EOL;
echo str_repeat('=', 50) . PHP_EOL;

if ($skipped !== []) {
    foreach ($skipped as $name) {
        echo 'SKIP ' . $name . PHP_EOL;
    }
}

if ($failed !== []) {
    foreach ($failed as [$name, $reason]) {
        echo 'FAIL ' . $name . ' - ' . $reason . PHP_EOL;
    }

    exit(1);
}

echo 'ALL TEST SUITES PASSED' . PHP_EOL;
exit(0);
