<?php
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
// Not a test file. tests/storage_test.php loads it with `php -d auto_prepend_file=...` so that a test process (or the
// test web server) runs with R2 storage switched on, pointed at the fake S3 server (tests/fixtures/fake_s3.php).
// The real site reads these constants only from includes/config.local.php.
if (getenv('FC_TEST_R2_ENDPOINT')) {
    define('R2_ENDPOINT', getenv('FC_TEST_R2_ENDPOINT'));
    define('R2_ACCOUNT_ID', 'testaccount');
    define('R2_ACCESS_KEY_ID', 'TESTKEYID');
    define('R2_SECRET_ACCESS_KEY', getenv('FC_TEST_R2_SECRET') ?: 'test/secret+key');
    define('R2_BUCKET', getenv('FC_TEST_R2_BUCKET') ?: 'uploads');
    define('R2_PUBLIC_URL', (string)getenv('FC_TEST_R2_PUBLIC_URL'));
    define('R2_PRIVATE_BUCKET', (string)getenv('FC_TEST_R2_PRIVATE_BUCKET'));
}
