<?php
// Test page for tests/i18n_test.php: prints the language, a translated string and an unknown key.
require dirname(__DIR__, 2) . '/includes/functions.php';
echo 'lang=', current_lang(), "\n", 'doctors=', t('nav.doctors'), "\n";
if (isset($_GET['missing'])) echo 'unknown=', t('no.such.key'), "\n";
