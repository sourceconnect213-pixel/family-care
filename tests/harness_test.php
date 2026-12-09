<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

test('assert_same passes on equal values', function () {
    assert_same(2, 1 + 1);
});

test('start_server serves the home page', function () {
    $base = start_server();
    assert_same(200, (new Client($base))->get('index.php')->code);
});

test('seed_sample_data creates a doctor that get_doctor finds', function () {
    $out = seed_sample_data(db());
    assert_true(is_int($out['demo_doctor_id']), 'demo_doctor_id should be an int');
    $doc = get_doctor($out['demo_doctor_id']);
    assert_true((bool)$doc, 'get_doctor should find the demo doctor');
    assert_contains((string)$doc['bio'], 'https://');
    $GLOBALS['seed'] = $out;
});

test('sample admin credentials sign in', function () {
    $c = new Client(start_server());
    $cred = $GLOBALS['seed']['admin'];
    assert_same(['admin', 'preview-only'], $cred);
    $login = $c->get('admin/login.php');
    $r = $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    assert_same(302, $r->code);
    assert_contains((string)$r->location, 'index.php');
});

test('a failing test file still stops its server and exits non-zero', function () {
    $db = tempnam(sys_get_temp_dir(), 'fc-fix-') . '.sqlite';
    $p = proc_open([PHP_BINARY, __DIR__ . '/fixtures/failing_server.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv() + ['FC_DB_PATH' => $db]);
    $out = stream_get_contents($pipes[1]);
    $code = proc_close($p);
    @unlink($db);
    assert_same(1, $code, 'exit code');
    assert_true((bool)preg_match('/^PORT (\d+)$/m', $out, $m), 'fixture should print its port');
    $c = @fsockopen('127.0.0.1', (int)$m[1], $e, $s, 1);
    if ($c) fclose($c);
    assert_true(!$c, 'server port should be closed after the test process exits');
});
