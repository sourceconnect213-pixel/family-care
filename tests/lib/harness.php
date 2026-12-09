<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Tiny test harness: test(), assert_*(), and a shutdown summary that sets the exit code.
 * Each tests/*_test.php file is run in its own process by tests/run.php.
 */

date_default_timezone_set('Asia/Colombo');

final class AssertionFailed extends Exception
{
}

$GLOBALS['fc_tests'] = ['passed' => 0, 'failed' => 0];

function test(string $name, callable $fn): void
{
    try {
        $fn();
        $GLOBALS['fc_tests']['passed']++;
        echo "PASS $name\n";
    } catch (Throwable $e) {
        $GLOBALS['fc_tests']['failed']++;
        echo "FAIL $name: " . str_replace("\n", ' ', $e->getMessage()) . "\n";
    }
}

function assert_same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(($msg !== '' ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assert_true(bool $cond, string $msg = ''): void
{
    if (!$cond) throw new AssertionFailed($msg !== '' ? $msg : 'expected true');
}

function assert_contains(string $haystack, string $needle): void
{
    if (!str_contains($haystack, $needle)) {
        throw new AssertionFailed('expected to find ' . var_export($needle, true) . ' in ' . var_export(mb_substr($haystack, 0, 200), true));
    }
}

function assert_not_contains(string $haystack, string $needle): void
{
    if (str_contains($haystack, $needle)) {
        throw new AssertionFailed('expected not to find ' . var_export($needle, true));
    }
}

/** Register cleanup (stop a server, delete a file) to run before the process exits, even when tests failed */
function on_test_exit(callable $fn): void
{
    $GLOBALS['fc_cleanup'][] = $fn;
}

// exit() inside a shutdown function skips later shutdown functions, so run all cleanup here first
register_shutdown_function(function () {
    foreach ($GLOBALS['fc_cleanup'] ?? [] as $fn) $fn();
    if ($GLOBALS['fc_tests']['failed'] > 0) exit(1);
});

/** The site ships with no phone, email or address; tests that look at those pages fill in test values first. */
function set_test_contact(PDO $pdo): void
{
    $st = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    foreach (['phone' => '+94 11 000 0000', 'emergency_phone' => '+94 11 000 0000', 'email' => 'info@example.test', 'address' => 'Kandy Road, Kelaniya, Sri Lanka'] as $k => $v) $st->execute([$v, $k]);
}
