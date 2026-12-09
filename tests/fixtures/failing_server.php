<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Not a *_test.php file, so the normal suite skips it. Used by harness_test.php:
// starts the test server, prints its port, then fails on purpose.
require dirname(__DIR__) . '/lib/harness.php';
require dirname(__DIR__) . '/lib/http.php';

test('fails on purpose', function () {
    $base = start_server();
    new Client($base);
    echo 'PORT ' . parse_url($base, PHP_URL_PORT) . "\n";
    assert_true(false, 'deliberate');
});
