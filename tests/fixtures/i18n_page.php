<?php
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
// Test page for tests/i18n_test.php: prints the language, a translated string and an unknown key.
// It is requested through the test server (`php -S`, SAPI cli-server), and only answers on a scratch database.
require dirname(__DIR__, 2) . '/includes/db.php';
if (!db_is_scratch()) { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/functions.php';
echo 'lang=', current_lang(), "\n", 'doctors=', t('nav.doctors'), "\n";
if (isset($_GET['missing'])) echo 'unknown=', t('no.such.key'), "\n";
