<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// "Call us / request a callback" strip (v3 Task 11): stored as an enquiry of kind 'callback', rate limited per IP.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
set_test_contact(db());
$base = start_server();
$rows = fn() => db()->query("SELECT * FROM enquiries WHERE kind = 'callback' ORDER BY id")->fetchAll();
$send = function (Client $c, array $f, string $page = 'doctors.php') {
    $csrf = $c->get($page)->csrf();
    return $c->post('callback.php', $f + ['csrf' => $csrf, 'back' => $page]);
};

test('every public page has the strip above the footer', function () use ($base) {
    foreach (['index.php', 'doctors.php', 'contact.php'] as $p) {
        $b = (new Client($base))->get($p)->body;
        assert_contains($b, 'class="callback-strip"');
        assert_true(strpos($b, 'callback-strip') < strpos($b, 'site-footer'), "$p: strip comes before the footer");
    }
});

test('a valid request is stored as kind=callback and goes back to the page with a flash', function () use ($base, $send, $rows) {
    $c = new Client($base);
    $r = $send($c, ['phone' => '+94 77 123 4567', 'name' => 'Nimal']);
    assert_same(302, $r->code);
    assert_same('doctors.php#callback', $r->location);
    $all = $rows();
    assert_same(1, count($all));
    assert_same('0771234567', $all[0]['phone']);
    assert_same('Nimal', $all[0]['name']);
    assert_contains($c->get('doctors.php')->body, '0771234567');
});

test('a bad phone or missing CSRF stores nothing', function () use ($base, $send, $rows) {
    $c = new Client($base);
    $before = count($rows());
    $send($c, ['phone' => '12345']);
    $c->post('callback.php', ['phone' => '0771234567', 'back' => 'index.php']);
    assert_same($before, count($rows()));
    assert_contains($c->get('doctors.php')->body, '10-digit');
});

test('the return path only ever stays on the site', function () use ($base, $send) {
    foreach (['//evil.com', 'https://evil.com/x', '/\\evil.com', 'javascript:alert(1)'] as $bad) {
        $r = $send(new Client($base), ['phone' => '0771234567', 'back' => $bad]);
        assert_same('index.php#callback', $r->location, $bad);
    }
});

test('the sixth request in 15 minutes is blocked, and the inbox shows the first', function () use ($base, $send, $rows, $seed) {
    db()->exec('DELETE FROM login_attempts');
    $c = new Client($base);
    $before = count($rows());
    for ($i = 0; $i < 6; $i++) $send($c, ['phone' => '0712345678']);
    assert_same($before + 5, count($rows()));
    assert_contains($c->get('doctors.php')->body, '15 minutes'); // the blocked submit's flash names the real window
    $admin = new Client($base);
    $login = $admin->get('admin/login.php');
    $admin->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
    $inbox = $admin->get('admin/inbox.php?kind=callback')->body;
    assert_contains($inbox, 'Call back');
    assert_contains($inbox, '0712345678');
});

test('the strip is absent where the page has its own phone field', function () use ($base) {
    foreach (['book.php', 'check.php', 'booking.php'] as $p) assert_not_contains((new Client($base))->get($p)->body, 'callback-strip');
});
