<?php

/**
 * Dependency-free test suite for AJUR.KCaptcha.
 *
 * Usage: php tests/run.php
 */

error_reporting(E_ALL);

require_once __DIR__ . '/../src/KCaptchaInterface.php';
require_once __DIR__ . '/../src/KCaptcha.php';

use AJUR\Template\KCaptcha;

$GLOBALS['captcha_test_errors'] = [];

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    $GLOBALS['captcha_test_errors'][] = "{$file}:{$line}: {$message}";
    return true;
});

final class TestFailure extends RuntimeException
{
}

$GLOBALS['captcha_tests'] = 0;
$GLOBALS['captcha_assertions'] = 0;
$GLOBALS['captcha_failed'] = 0;

function check(bool $condition, string $message): void
{
    $GLOBALS['captcha_assertions']++;
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function checkSame($expected, $actual, string $message): void
{
    check(
        $expected === $actual,
        $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
    );
}

function test(string $name, callable $callback): void
{
    $GLOBALS['captcha_tests']++;
    $GLOBALS['captcha_test_errors'] = [];

    try {
        $callback();
    } catch (Throwable $e) {
        $GLOBALS['captcha_failed']++;
        echo "FAIL: {$name}: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        return;
    }

    if ($GLOBALS['captcha_test_errors'] !== []) {
        $GLOBALS['captcha_failed']++;
        echo "FAIL: {$name}: unexpected PHP diagnostics:\n";
        foreach (array_unique($GLOBALS['captcha_test_errors']) as $error) {
            echo "  - {$error}\n";
        }
        return;
    }

    echo "PASS: {$name}\n";
}

function captureDisplay(KCaptcha $captcha, ?string $type = null): string
{
    ob_start();
    try {
        $captcha->display($type);
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
}

function mimeOf(string $bytes): ?string
{
    $info = @getimagesizefromstring($bytes);
    return is_array($info) ? ($info['mime'] ?? null) : null;
}

$expectedMimes = [
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
];

test('key string format', static function (): void {
    $captcha = new KCaptcha();
    $key = $captcha->getKeyString();

    check((bool) preg_match('/^[23456789abcdegikpqsvxyz]{5,7}$/', $key), "Invalid key format: {$key}");
});

foreach ($expectedMimes as $format => $mime) {
    test("display({$format}) outputs valid {$mime}", static function () use ($format, $mime): void {
        $captcha = new KCaptcha();
        $bytes = captureDisplay($captcha, $format);

        check($bytes !== '', 'Output is empty');
        checkSame($mime, mimeOf($bytes), "Wrong MIME type for {$format}");
        check((bool) preg_match('/^[23456789abcdegikpqsvxyz]{5,7}$/', $captcha->getKeyString()), 'Key was not preserved');
    });

    test("imageType={$format} config", static function () use ($format, $mime): void {
        $captcha = new KCaptcha(['imageType' => $format]);
        $bytes = captureDisplay($captcha);

        check($bytes !== '', 'Output is empty');
        checkSame($mime, mimeOf($bytes), "Wrong MIME type for imageType={$format}");
    });
}

test('display() writes a file without sending headers', static function (): void {
    $file = tempnam(sys_get_temp_dir(), 'kcaptcha_');
    check($file !== false, 'tempnam() failed');

    try {
        $captcha = new KCaptcha();
        $captcha->display('png', $file);

        $bytes = file_get_contents($file);
        check($bytes !== false && $bytes !== '', 'File is empty');
        checkSame('image/png', mimeOf($bytes), 'File is not a valid PNG');
        check($captcha->getImageResource() instanceof GdImage, 'Image resource is not GdImage');
    } finally {
        @unlink($file);
    }
});

test('custom dimensions and show_credits', static function (): void {
    $captcha = new KCaptcha([
        'width' => 200,
        'height' => 70,
        'length' => 4,
        'show_credits' => true,
        'credits' => 'test',
    ]);

    $bytes = captureDisplay($captcha, 'png');
    $info = getimagesizefromstring($bytes);

    check(is_array($info), 'Invalid PNG');
    checkSame(200, $info[0], 'Wrong width');
    checkSame(82, $info[1], 'Wrong height with credits');
    checkSame(4, strlen($captcha->getKeyString()), 'Wrong key length');
});

test('no_distortion and noise disabled', static function (): void {
    $captcha = new KCaptcha([
        'use_distortion' => false,
        'white_noise_density' => 0,
        'black_noise_density' => 0,
    ]);

    $bytes = captureDisplay($captcha, 'jpeg');
    checkSame('image/jpeg', mimeOf($bytes), 'Invalid JPEG');
});

test('config values are normalized', static function (): void {
    $captcha = new KCaptcha([
        'width' => '10',
        'height' => '10',
        'length' => '20',
        'fluctuation_amplitude' => '4000',
        'foreground_color' => [-10, 999, '120'],
        'background_color' => [220, 230, 255],
        'jpeg_quality' => 500,
        'png_quality' => 99,
        'unknown_option' => 'ignored',
    ]);

    $key = $captcha->getKeyString();
    check((bool) preg_match('/^[23456789abcdegikpqsvxyz]+$/', $key), "Invalid key after normalization: {$key}");

    $bytes = captureDisplay($captcha, 'png');
    $info = getimagesizefromstring($bytes);
    check(is_array($info), 'Invalid PNG after normalization');
    check($info[0] >= 60 && $info[1] >= 30, 'Dimensions were not clamped to safe minimums');
});

test('invalid color config is rejected', static function (): void {
    foreach (['foreground_color', 'background_color'] as $option) {
        $thrown = false;
        try {
            new KCaptcha([$option => 'invalid']);
        } catch (InvalidArgumentException $e) {
            $thrown = true;
        }
        check($thrown, "{$option} with a non-array value must throw InvalidArgumentException");
    }
});

test('edge configs terminate without warnings', static function (): void {
    $cases = [
        ['config' => ['width' => 10, 'length' => 5]],
        ['config' => ['width' => 40, 'length' => 5]],
        ['config' => ['length' => 20]],
        ['config' => ['length' => -1]],
        ['config' => ['height' => 10]],
        ['config' => ['fluctuation_amplitude' => 4000]],
        ['config' => ['foreground_color' => 'invalid'], 'exception' => InvalidArgumentException::class],
    ];

    $timeoutCommand = trim((string) shell_exec('command -v timeout 2>/dev/null'));
    $edgeScript = __DIR__ . '/edge_case.php';

    foreach ($cases as $case) {
        $config = $case['config'];
        if ($timeoutCommand !== '') {
            $command = escapeshellarg($timeoutCommand)
                . ' 5 '
                . escapeshellarg(PHP_BINARY) . ' '
                . escapeshellarg($edgeScript) . ' '
                . escapeshellarg(json_encode($config)) . ' 2>&1';
        } else {
            $command = escapeshellarg(PHP_BINARY) . ' '
                . escapeshellarg($edgeScript) . ' '
                . escapeshellarg(json_encode($config)) . ' 2>&1';
        }

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $outputString = trim(implode("\n", $output));

        check($exitCode !== 124, 'Process timed out for config: ' . json_encode($config));
        check($exitCode === 0, "Process failed ({$exitCode}) for config " . json_encode($config) . ": {$outputString}");
        check(
            (bool) preg_match('/^(OK|EXCEPTION [A-Za-z0-9_\\\\]+)$/', $outputString),
            'Unexpected output for config ' . json_encode($config) . ": {$outputString}"
        );

        if (isset($case['exception'])) {
            checkSame('EXCEPTION ' . $case['exception'], $outputString, 'Expected controlled exception');
        } else {
            checkSame('OK', $outputString, 'Expected successful generation');
        }
    }
});

test('GD diagnostic check catches deprecations inside subprocess', static function (): void {
    $edgeScript = __DIR__ . '/edge_case.php';
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($edgeScript) . ' ' . escapeshellarg(json_encode([])) . ' 2>&1';
    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);
    checkSame(0, $exitCode, 'Subprocess failed');
    checkSame('OK', trim(implode("\n", $output)), 'Subprocess reported diagnostics');
});

restore_error_handler();

echo "\nTests: {$GLOBALS['captcha_tests']}, assertions: {$GLOBALS['captcha_assertions']}, failed: {$GLOBALS['captcha_failed']}\n";
exit($GLOBALS['captcha_failed'] === 0 ? 0 : 1);
