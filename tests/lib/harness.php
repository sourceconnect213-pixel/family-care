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

/**
 * A second throwaway database for one test, dropped when the test ends: a SQLite file in the temp directory, or a
 * PostgreSQL schema next to this run's own. Returns the environment that points a PHP process at it.
 */
function scratch_database_env(): array
{
    require_once dirname(__DIR__, 2) . '/includes/db.php';
    if (db_is_pgsql()) {
        $schema = DB_SCHEMA . '_' . bin2hex(random_bytes(3));
        on_test_exit(fn() => db()->exec("DROP SCHEMA IF EXISTS $schema CASCADE"));
        return ['FC_DB_SCHEMA' => $schema];
    }
    $base = tempnam(sys_get_temp_dir(), 'fc-mig-');
    $db = $base . '.sqlite';
    on_test_exit(function () use ($base, $db) {
        foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
        @unlink($base);
    });
    return ['FC_DB_PATH' => $db];
}

/** A connection to a database made by scratch_database_env() */
function scratch_database_connect(array $env): PDO
{
    if (isset($env['FC_DB_SCHEMA'])) {
        $pdo = db_connect();
        $pdo->exec('SET search_path TO ' . $env['FC_DB_SCHEMA']);
        return $pdo;
    }
    return new PDO('sqlite:' . $env['FC_DB_PATH'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

