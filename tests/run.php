<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Runs the tests: php tests/run.php [filter]
 * Every tests/*_test.php whose name contains the filter runs in its own PHP process
 * with FC_DB_PATH pointing at a fresh temporary database (never data/family_care.sqlite).
 */

$filter = $argv[1] ?? '';
$files = array_filter(glob(__DIR__ . '/*_test.php') ?: [], fn($f) => $filter === '' || str_contains(basename($f), $filter));
sort($files);
if (!$files) {
    fwrite(STDERR, "No tests match '$filter'\n");
    exit(1);
}

// FC_DB_DRIVER=pgsql (with FC_DB_HOST on this machine, FC_DB_PORT, FC_DB_NAME, FC_DB_USER) runs every file in its own
// throwaway schema, fc_scratch_…, dropped afterwards.
$pg = getenv('FC_DB_DRIVER') === 'pgsql';
if ($pg && !in_array(getenv('FC_DB_HOST'), ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "Tests run only on a PostgreSQL server on this machine (FC_DB_HOST=127.0.0.1)\n");
    exit(1);
}
$admin = $pg ? new PDO('pgsql:host=' . getenv('FC_DB_HOST') . ';port=' . (getenv('FC_DB_PORT') ?: '5432') . ';dbname=' . getenv('FC_DB_NAME'),
    getenv('FC_DB_USER'), (string)getenv('FC_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) : null;

$passed = $failed = 0;
foreach ($files as $file) {
    $db = tempnam(sys_get_temp_dir(), 'fc-test-') . '.sqlite';
    $env = getenv() + ['FC_DB_PATH' => $db];
    if ($pg) {
        $schema = 'fc_scratch_' . bin2hex(random_bytes(6));
        $env['FC_DB_SCHEMA'] = $schema;
    }
    $proc = proc_open([PHP_BINARY, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $code = proc_close($proc);
    echo '== ' . basename($file) . "\n" . $out;
    if (trim($err) !== '') echo $err;
    $p = preg_match_all('/^PASS /m', $out);
    $f = preg_match_all('/^FAIL /m', $out);
    if ($code !== 0 && $f === 0) {
        echo 'FAIL ' . basename($file) . ": exited with code $code before finishing\n";
        $f = 1;
    }
    $passed += $p;
    $failed += $f;
    foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
    if ($pg) $admin->exec("DROP SCHEMA IF EXISTS $schema CASCADE");
    @unlink(substr($db, 0, -7));
}
echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
