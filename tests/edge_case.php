<?php

/**
 * Helper for tests/run.php: runs one CAPTCHA generation in an isolated process
 * and fails on any PHP warning/notice/deprecation.
 */

error_reporting(E_ALL);

require_once __DIR__ . '/../src/KCaptchaInterface.php';
require_once __DIR__ . '/../src/KCaptcha.php';

use AJUR\Template\KCaptcha;

$diagnostics = [];

set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$diagnostics): bool {
    $diagnostics[] = "{$file}:{$line}: {$message}";
    return true;
});

$config = [];
if (isset($argv[1]) && $argv[1] !== '') {
    $decoded = json_decode($argv[1], true);
    if (is_array($decoded)) {
        $config = $decoded;
    }
}

try {
    $captcha = new KCaptcha($config);
    $bytes = '';

    ob_start();
    try {
        $captcha->display('png');
        $bytes = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }

    if ($diagnostics !== []) {
        echo 'DIAGNOSTICS: ' . implode('; ', $diagnostics), "\n";
        exit(2);
    }

    $info = @getimagesizefromstring($bytes);
    if (!is_array($info) || ($info['mime'] ?? null) !== 'image/png') {
        echo "INVALID_IMAGE\n";
        exit(3);
    }

    echo "OK\n";
    exit(0);
} catch (Throwable $e) {
    if ($diagnostics !== []) {
        echo 'DIAGNOSTICS: ' . implode('; ', $diagnostics), "\n";
        exit(2);
    }

    echo 'EXCEPTION ' . get_class($e) . "\n";
    exit(0);
}
