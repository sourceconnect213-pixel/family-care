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

test('page_now() honours FC_NOW only for a scratch database (temp directory file, or fc_scratch_ schema)', function () {
    $db = getenv('FC_DB_PATH');
    $schema = getenv('FC_DB_SCHEMA');
    try {
        putenv('FC_NOW=1000000000');
        assert_same(1000000000, page_now(), 'temp database: the fixed clock');
        if (db_is_pgsql()) {
            // The live schema (not a throwaway fc_scratch_ one) must never run on a fixed clock
            putenv('FC_DB_SCHEMA=care');
            assert_true(abs(page_now() - time()) <= 2, 'the live schema: the real time');
            putenv('FC_DB_SCHEMA');
            assert_true(abs(page_now() - time()) <= 2, 'no schema named: the real time');
        } else {
            // The site's own data folder (a real install) must never run on a fixed clock, even if FC_NOW leaks in
            putenv('FC_DB_PATH=' . dirname(__DIR__) . '/data/family_care.sqlite');
            assert_true(abs(page_now() - time()) <= 2, 'database outside the temp directory: the real time');
            putenv('FC_DB_PATH=');
            assert_true(abs(page_now() - time()) <= 2, 'no database path: the real time');
        }
    } finally {
        putenv('FC_NOW');
        putenv('FC_DB_PATH=' . $db);
        if ($schema !== false) putenv('FC_DB_SCHEMA=' . $schema);
    }
});

test('the home specialty tiles leave out the OPD specialty (it has its own band)', function () use ($base) {
    $opd = opd_specialty_id();
    assert_true($opd !== null, 'the sample data has an OPD specialty');
    $body = (new Client($base))->get('index.php')->body;
    assert_not_contains($body, 'class="spec-tile" href="specialty.php?id=' . $opd . '"');
    assert_contains($body, 'class="spec-tile" href="specialty.php?id=');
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

test('array query and form values (?q[]=x) are read as empty text, with no PHP warning', function () {
    // A server that shows PHP errors in the page, so an "Array to string conversion" warning would be visible
    putenv('FC_DEBUG=1');
    try {
        $dbg = start_server();
    } finally {
        putenv('FC_DEBUG');
    }
    $c = new Client($dbg);
    foreach (['doctors.php?q[]=x', 'doctors.php?q[a]=x&today[]=1', 'page.php?slug[]=about', 'academy.php?level[]=x', 'check.php?ref[]=x'] as $url) {
        $r = $c->get($url);
        assert_not_contains($r->body, 'Warning');
        assert_not_contains($r->body, 'Array to string');
        assert_true(in_array($r->code, [200, 302, 404], true), "$url answered {$r->code}");
    }
    assert_same(200, $c->get('doctors.php?q[]=x')->code);
    // a form post with array fields (and an array csrf) is refused or shows field errors, without a warning
    $page = $c->get('contact.php');
    foreach ([
        ['csrf[]' => 'x', 'form' => 'contact'],
        ['csrf' => $page->csrf(), 'form' => 'contact', 'name[]' => 'x', 'phone[]' => '0771234567', 'email[]' => 'a', 'subject[]' => 's', 'message[]' => 'm', 'ref[]' => 'r', 'consent' => '1'],
    ] as $fields) {
        $r = $c->post('contact.php', $fields);
        assert_not_contains($r->body, 'Warning');
        assert_not_contains($r->body, 'Array to string');
    }
});

test('no "F Care" in visitor-facing output', function () use ($base) {
    foreach (['index.php', 'doctors.php', 'contact.php', 'academy.php', 'index.php?lang=si'] as $path) {
        $html = (new Client($base))->get($path)->body;
        assert_not_contains($html, 'F Care');
        assert_true(preg_match('~<title>[^<]*Care Hospital~', $html) === 1, "$path title names Care Hospital");
    }
});
