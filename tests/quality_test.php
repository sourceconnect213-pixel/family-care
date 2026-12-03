<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Items carried into the quality sweep (Task 14): the page clock guard, the home services list, the bottom bar's
// landmark and the bare book.php redirect.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

seed_sample_data(db());
$base = start_server();

test('page_now() honours FC_NOW only for a database under the system temp directory', function () {
    $db = getenv('FC_DB_PATH');
    try {
        putenv('FC_NOW=1000000000');
        assert_same(1000000000, page_now(), 'temp database: the fixed clock');
        // The site's own data folder (a real install) must never run on a fixed clock, even if FC_NOW leaks in
        putenv('FC_DB_PATH=' . dirname(__DIR__) . '/data/family_care.sqlite');
        assert_true(abs(page_now() - time()) <= 2, 'database outside the temp directory: the real time');
        putenv('FC_DB_PATH=');
        assert_true(abs(page_now() - time()) <= 2, 'no database path: the real time');
    } finally {
        putenv('FC_NOW');
        putenv('FC_DB_PATH=' . $db);
    }
});

test('the home "medical services" list leaves out the OPD specialty (it has its own link)', function () use ($base) {
    $opd = opd_specialty_id();
    assert_true($opd !== null, 'the sample data has an OPD specialty');
    $body = (new Client($base))->get('index.php')->body;
    assert_true((bool)preg_match('~<h3>' . preg_quote(e(t('home.services_medical')), '~') . '</h3>\s*<ul class="home-links">(.*?)</ul>~s', $body, $m), 'medical services list');
    assert_not_contains($m[1], 'specialty.php?id=' . $opd . '"');
    assert_contains($m[1], 'specialty.php?id=');
});

test('the phone bottom bar is a navigation landmark with a translated name', function () use ($base) {
    foreach (['en' => 'Quick links', 'si' => i18n_catalog('si')['chrome.bottom_bar']] as $lang => $name) {
        $body = (new Client($base))->get("index.php?lang=$lang")->body;
        assert_contains($body, '<nav class="bottom-bar" aria-label="' . e($name) . '">');
    }
    assert_true(i18n_catalog('si')['chrome.bottom_bar'] !== 'Quick links', 'Sinhala name is written');
});

test('a bare book.php goes to the doctors list, keeping the language', function () use ($base) {
    $c = new Client($base);
    assert_same('doctors.php', $c->get('book.php')->location);
    assert_same('doctors.php?lang=si', $c->get('book.php?lang=si')->location);
    assert_same('doctors.php', $c->get('book.php?lang=xx')->location);
});
