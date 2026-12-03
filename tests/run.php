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

$passed = $failed = 0;
foreach ($files as $file) {
    $db = tempnam(sys_get_temp_dir(), 'fc-test-') . '.sqlite';
    $proc = proc_open([PHP_BINARY, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv() + ['FC_DB_PATH' => $db]);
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
    @unlink(substr($db, 0, -7));
}
echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
