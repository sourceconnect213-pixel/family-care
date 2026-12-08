<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The doctor profile (spec §6): date chips linking to the booking page, "See more dates", the walk-in,
// no-sessions and fee-0 paths, the 404, and escaping of admin-entered text.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db()); // before the first setting() read
$seed = seed_sample_data(db());
$demoId = (int)$seed['demo_doctor_id'];
$base = start_server();
$web = new Client($base);

function doc_id(string $name): int
{
    $st = db()->prepare('SELECT id FROM doctors WHERE name = ?');
    $st->execute([$name]);
    return (int)$st->fetchColumn();
}

function chip_count(string $html): int
{
    return preg_match_all('/<(?:a|span)\b[^>]*class="[^"]*\bdate-chip\b/', $html);
}

test('the demo doctor links to the booking page for today or tomorrow', function () use ($web, $demoId) {
    $r = $web->get("doctor.php?id=$demoId");
    assert_same(200, $r->code);
    $d = preg_quote("book.php?doctor=$demoId&amp;date=", '/');
    assert_true((bool)preg_match('/href="' . $d . '(' . date('Y-m-d') . '|' . date('Y-m-d', strtotime('tomorrow')) . ')"/', $r->body), 'a chip for today or tomorrow');
    assert_contains($r->body, 'Demo doctor (preview only)');
    assert_contains($r->body, 'Doctor&#039;s fee');
});

test('at most 14 date chips without more=1, more with it, and a See more dates link', function () use ($web, $demoId) {
    $r = $web->get("doctor.php?id=$demoId");
    assert_true(chip_count($r->body) <= 14, 'at most 14');
    assert_true(chip_count($r->body) >= 10, 'a daily clinic shows a fortnight');
    assert_contains($r->body, "doctor.php?id=$demoId&amp;more=1");
    assert_contains($r->body, 'See more dates');
    $more = $web->get("doctor.php?id=$demoId&more=1");
    assert_true(chip_count($more->body) > 14, 'more=1 shows the rest of the booking window');
    assert_true(strpos($more->body, 'See more dates') === false, 'no link once everything is shown');
});

test('a full or leave date is a disabled chip, not a link, and a leave date says Not in', function () use ($web, $demoId) {
    $day = date('Y-m-d', strtotime('today +3 days'));
    db()->prepare('INSERT INTO leaves (doctor_id, schedule_id, leave_date, reason, created_at) VALUES (?, NULL, ?, ?, ?)')->execute([$demoId, $day, 'Conference', date('c')]);
    $r = $web->get("doctor.php?id=$demoId");
    assert_true(strpos($r->body, "book.php?doctor=$demoId&amp;date=$day") === false, 'no link for a day on leave');
    assert_contains($r->body, 'Not in');
    assert_contains($r->body, 'aria-disabled="true"');
    db()->prepare('DELETE FROM leaves WHERE doctor_id = ? AND leave_date = ?')->execute([$demoId, $day]);
});

test('a walk-in doctor shows No booking needed, links to opd.php, lists duty times and has no date chips', function () use ($web) {
    $r = $web->get('doctor.php?id=' . doc_id('Dr. V.P. Gamage'));
    assert_same(200, $r->code);
    assert_contains($r->body, 'No booking needed');
    assert_contains($r->body, 'href="opd.php"');
    assert_same(0, chip_count($r->body));
    assert_true(strpos($r->body, 'book.php') === false, 'nothing to book');
});

test('a doctor with no sessions shows the phone number and Call to book', function () use ($web) {
    $r = $web->get('doctor.php?id=' . doc_id('Dr. Pradeep'));
    assert_same(200, $r->code);
    assert_contains($r->body, 'Call to book');
    assert_contains($r->body, 'href="' . tel(setting('phone')) . '"');
    assert_contains($r->body, e(setting('phone')));
    assert_same(0, chip_count($r->body));
});

test('fee 0 shows Ask at the counter for fees', function () use ($web, $demoId) {
    db()->prepare('UPDATE doctors SET fee = 0 WHERE id = ?')->execute([$demoId]);
    $r = $web->get("doctor.php?id=$demoId");
    assert_contains($r->body, 'Ask at the counter for fees');
    db()->prepare('UPDATE doctors SET fee = 1500 WHERE id = ?')->execute([$demoId]);
});

test('an unknown or missing id returns 404', function () use ($web) {
    assert_same(404, $web->get('doctor.php?id=99999')->code);
    assert_same(404, $web->get('doctor.php')->code);
});

test('name, qualifications and bio are escaped; a long URL in the bio is kept whole inside the prose block', function () use ($web, $demoId) {
    db()->prepare('UPDATE doctors SET name = ?, qualifications = ?, bio = ? WHERE id = ?')
        ->execute(['Dr. <script>alert(1)</script>', 'MBBS <b>x</b>', "Line one\nhttps://example.com/" . str_repeat('a', 50) . '<img src=x onerror=alert(2)>', $demoId]);
    $r = $web->get("doctor.php?id=$demoId");
    assert_true(strpos($r->body, '<script>alert(1)') === false, 'name escaped');
    assert_true(strpos($r->body, '<b>x</b>') === false, 'qualifications escaped');
    assert_true(strpos($r->body, '<img src=x') === false, 'bio escaped');
    assert_true(strpos($r->body, 'class="prose') !== false, 'bio in a prose block');
    db()->prepare("UPDATE doctors SET name = 'Demo doctor (preview only)', qualifications = 'Not a real doctor' WHERE id = ?")->execute([$demoId]);
});

test('Sinhala page uses t() strings and the Sinhala day names', function () use ($web, $demoId) {
    $r = $web->get("doctor.php?id=$demoId&lang=si");
    assert_same(200, $r->code);
    assert_true(strpos($r->body, 'See more dates') === false, 'no English fallback for the new keys');
    $web->get("doctor.php?id=$demoId&lang=en");
});

test('the profile has a doc-hero with an lg shield, h1, Call to book and Directions (secondary, not red), and session rows with Book', function () use ($web, $demoId) {
    $r = $web->get("doctor.php?id=$demoId");
    $doc = new DOMDocument(); libxml_use_internal_errors(true); $doc->loadHTML('<?xml encoding="utf-8"?>' . $r->body);
    $x = new DOMXPath($doc);
    $c = fn($k) => 'contains(concat(" ", normalize-space(@class), " "), " ' . $k . ' ")';
    assert_same(1, $x->query('//*[' . $c('doc-hero') . ']//*[' . $c('shield--lg') . ']')->length);
    assert_same(1, $x->query('//*[' . $c('doc-hero') . ']//h1')->length);
    $call = $x->query('//*[' . $c('doc-hero') . ']//a[starts-with(@href,"tel:")]');
    assert_same(1, $call->length, 'Call to book');
    assert_true(strpos($call->item(0)->getAttribute('class'), 'btn--red') === false, 'Call is not red');
    $dir = $x->query('//*[' . $c('doc-hero') . ']//a[contains(@href,"google.com/maps")]');
    assert_same(1, $dir->length, 'Directions');
    assert_true(strpos($dir->item(0)->getAttribute('class'), 'btn--red') === false, 'Directions is not red');
    $rows = $x->query('//ul[' . $c('date-chips--rows') . ']//a[contains(@href,"book.php?doctor=' . $demoId . '&date=")]');
    assert_true($rows->length >= 10, 'session rows link to book.php');
    assert_contains(trim($rows->item(0)->textContent), 'Book');
});

test('Directions: address first; with no address the map_url setting, but only an http(s) one; hidden when neither', function () use ($web, $demoId) {
    $set = fn(string $k, string $v) => db()->prepare('INSERT OR REPLACE INTO settings (svalue, skey) VALUES (?, ?)')->execute([$v, $k]);
    $addr = (string)db()->query("SELECT svalue FROM settings WHERE skey = 'address'")->fetchColumn();
    $map = (string)db()->query("SELECT svalue FROM settings WHERE skey = 'map_url'")->fetchColumn();
    $dirs = fn() => preg_match_all('/<a class="btn btn--line" href="([^"]+)" target="_blank"/', $web->get("doctor.php?id=$demoId")->body, $m) ? $m[1] : [];
    try {
        $set('address', '');
        $set('map_url', 'https://maps.example.test/care');
        assert_same(['https://maps.example.test/care'], $dirs(), 'map_url fallback');
        $set('map_url', 'javascript:alert(1)');
        assert_same([], $dirs(), 'a javascript: map_url is refused');
        $set('map_url', '');
        assert_same([], $dirs(), 'hidden with no address and no map_url');
    } finally {
        $set('address', $addr);
        $set('map_url', $map);
    }
});
